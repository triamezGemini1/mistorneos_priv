<?php

trait MesaAsignacionRoundsTrait
{
    public function generarAsignacionRonda($torneoId, $numRonda, $totalRondas, $estrategiaRonda2 = 'separar')
    {
        $useClubIrr = $this->esEmparejamientoClubInterclubRR((string) $estrategiaRonda2);
        if ($numRonda === 1) {
            return $this->generarPrimeraRonda($torneoId, (string) $estrategiaRonda2);
        }
        if ($useClubIrr && $numRonda >= 2 && $numRonda < $totalRondas) {
            return $this->generarRondaClubInterclubRR((int) $torneoId, (int) $numRonda);
        }
        if ($numRonda === $totalRondas) {
            return $this->generarUltimaRonda($torneoId, $numRonda);
        }
        if ($numRonda === 2) {
            return $this->generarSegundaRonda($torneoId, (string) $estrategiaRonda2);
        }

        return $this->generarRondaIntermedia($torneoId, $numRonda);
    }

    /**
     * RONDA 1: Dispersión por clubes / asociación (vectores V1–V4).
     * Modo clásico: orden club (id_club) o, sin club, entidad territorial; V1..V4; mesa i: A=V1[i], C=V2[i], B=V3[i], D=V4[i].
     * Sin tope de «máximo 2 del mismo club por mesa» en modo clásico (puede haber 3–4 del mismo club en una mesa).
     * Interclub RR: orden club + número dentro del club; parejas consecutivas del mismo club;
     * R1: mesas por {@see MesaAsignacionClubInterclubTrait::formarMesasR1InterclubAlternanciaPorTamanoClub}
     * (club con más parejas vs el segundo con más resto; avisos si >50% en un club o bajo pareclub; se permite guardar si el tope 2/mesa no es matemáticamente posible).
     * BYE (solo si NO es interclub RR): los sobrantes globales van a BYE en partiresul.
     * Interclub RR (club_interclub_rr): por club se excluyen los últimos (n mod 4) jugadores,
     * se marcan retirados (sin BYE); solo mesas completas.
     * Parejas excedentes por desbalance entre dos clubes: no partiresul, no BYE, no retiro; solo informe.
     */
    private function generarPrimeraRonda($torneoId, string $estrategiaRonda2 = 'separar')
    {
        $esInterclub = $this->esEmparejamientoClubInterclubRR($estrategiaRonda2);

        $inscritos = $this->repo->obtenerClasificacionInscritos($torneoId);
        $totalInicial = count($inscritos);

        if ($totalInicial < self::JUGADORES_POR_MESA) {
            return [
                'success' => false,
                'message' => 'No hay suficientes jugadores inscritos (mínimo 4)'
            ];
        }

        // 1. Orden: interclub = club + número dentro del club; clásico = club + id_usuario
        if ($esInterclub) {
            usort($inscritos, fn ($a, $b) => $this->compararClubYNumeroEnClub($a, $b));
        } else {
            usort($inscritos, fn ($a, $b) => $this->compararOrdenDispersionRonda1($a, $b));
        }

        $sobrantesInterclub = [];
        if ($esInterclub) {
            [$jugadores, $sobrantesInterclub] = $this->separarSobrantesPorClubInterclubR1($inscritos);
            $nQuedan = count($jugadores);
            if ($nQuedan < self::JUGADORES_POR_MESA) {
                return [
                    'success' => false,
                    'message' => 'Torneo interclub: al excluir automáticamente los sobrantes por club (mesa incompleta en cada club: resto al dividir entre 4) quedan menos de 4 jugadores confirmados. Ajuste inscripciones (múltiplos de 4 por club) o use otra estrategia de emparejamiento.',
                ];
            }
            if ($nQuedan % self::JUGADORES_POR_MESA !== 0) {
                return [
                    'success' => false,
                    'message' => 'Torneo interclub: reparto por club no dejó un total múltiplo de 4 (error interno).',
                ];
            }
            if ($sobrantesInterclub !== []) {
                $idsSob = array_map(static function ($j) {
                    return (int) ($j['id_usuario'] ?? 0);
                }, $sobrantesInterclub);
                $this->repo->marcarInscritosRetiradoSobrantesInterclub((int) $torneoId, $idsSob);
                $jugadores = $this->repo->obtenerClasificacionInscritos($torneoId);
                usort($jugadores, fn ($a, $b) => $this->compararClubYNumeroEnClub($a, $b));
            }
        } else {
            $jugadores = $inscritos;
        }

        /** @var list<string> */
        $advertenciasInterclubR1 = [];
        if ($esInterclub) {
            $advertenciasInterclubR1 = $this->recolectarAdvertenciasInterclubR1((int) $torneoId, $jugadores);
        }

        $mesasArray = [];
        $jugadoresBye = [];
        /** @var list<array<string, mixed>> Jugadores en parejas que no entran a mesa (solo dos clubes); no retiro, no partida/BYE. */
        $excedentesParejasFlotantes = [];

        if ($esInterclub) {
            usort($jugadores, fn ($a, $b) => $this->compararClubYNumeroEnClub($a, $b));
            $listaPares = $this->construirListaParesIntraClubConsecutivos($jugadores);
            [$listaPares, $exclPorDosClubes] = $this->recortarParesInterclubSiSoloDosClubes($listaPares);
            if ($exclPorDosClubes !== []) {
                $excedentesParejasFlotantes = $exclPorDosClubes;
            }
            $np = count($listaPares);
            if ($np < 2 || ($np % 2) !== 0) {
                return [
                    'success' => false,
                    'message' => 'Torneo interclub (R1): no se pudieron formar parejas completas por club (orden club + número). Revise inscripciones (múltiplos de 4 por club).',
                ];
            }
            $mesas = (int) ($np / 2);
            $mesasArray = $this->formarMesasR1InterclubAlternanciaPorTamanoClub($listaPares);
            if (count($mesasArray) !== $mesas) {
                $mesasArray = $this->formarMesasGreedyPorParesClub($listaPares, $mesas, []);
            }
            if (count($mesasArray) !== $mesas) {
                return [
                    'success' => false,
                    'message' => 'Torneo interclub (R1): no se pudieron emparejar todas las mesas (parejas intra-club vs otro club).',
                ];
            }
        } else {
            $total = count($jugadores);
            [$numMesas, $numBye] = $this->calcularMesasYBye($total);
            if ($numMesas < 1) {
                return ['success' => false, 'message' => 'No hay suficientes jugadores para formar al menos 1 mesa (mínimo 4)'];
            }

            [$usados, $jugadoresBye] = $this->separarRankingMesasYBye((int) $torneoId, 1, $jugadores);

            $v1 = $v2 = $v3 = $v4 = [];
            foreach ($usados as $index => $j) {
                if ($index < $numMesas) {
                    $v1[] = $j;
                } elseif ($index < $numMesas * 2) {
                    $v2[] = $j;
                } elseif ($index < $numMesas * 3) {
                    $v3[] = $j;
                } else {
                    $v4[] = $j;
                }
            }

            for ($i = 0; $i < $numMesas; $i++) {
                $a = $v1[$i] ?? null;
                $c = $v2[$i] ?? null;
                $b = $v3[$i] ?? null;
                $d = $v4[$i] ?? null;
                if ($a && $c && $b && $d) {
                    $mesasArray[] = [$a, $c, $b, $d];
                }
            }
        }

        if ($esInterclub) {
            $byePool = array_values($jugadoresBye);
            $this->ajustarMesasMaxDosMismoClubSiAplica((int) $torneoId, $mesasArray, $byePool, null);
            if (! $this->mesasCumplenLimiteClubSiAplica((int) $torneoId, $mesasArray)) {
                $advertenciasInterclubR1[] = 'Aviso: alguna mesa supera «2 jugadores del mismo club (id > 0)» por reparto inevitable; se guardó la ronda priorizando mesas completas y alternancia.';
            }
            $jugadoresBye = $byePool;
        }

        $this->repo->guardarAsignacionRonda($torneoId, 1, $mesasArray, $this->registradoPorUsuarioId);
        $this->aplicarByeORetiradoSobrantes((int) $torneoId, 1, $jugadoresBye, $esInterclub);

        $msg = $esInterclub
            ? 'Primera ronda interclub generada: mesas por alternancia de clubes (mayor tamaño primero); sin BYE en partiresul para excedentes de club.'
            : 'Primera ronda generada: dispersión por vectores V1–V4 (orden club/asociación), sin límite de jugadores del mismo club por mesa.';
        if (! $esInterclub && count($jugadoresBye) > 0) {
            $msg .= ' BYE: ' . count($jugadoresBye) . ' jugador(es) (sobrante mod 4, peores clasificados; mesa=0 en partiresul).';
        }
        if ($esInterclub && $advertenciasInterclubR1 !== []) {
            $msg .= ' ' . implode(' ', $advertenciasInterclubR1);
        }
        if ($esInterclub && $sobrantesInterclub !== []) {
            $partes = [];
            foreach ($sobrantesInterclub as $s) {
                $nom = trim((string) ($s['nombre'] ?? ''));
                $club = trim((string) ($s['club_nombre'] ?? ''));
                $partes[] = $nom !== '' ? ($nom . ($club !== '' ? " ({$club})" : '')) : ('ID ' . (int) ($s['id_usuario'] ?? 0));
            }
            $msg .= ' Sobrantes por club (n mod 4 en su club), excluidos y marcados como retirados: ' . implode('; ', $partes) . '.';
        }
        if ($esInterclub && $excedentesParejasFlotantes !== []) {
            $partesExc = [];
            foreach ($excedentesParejasFlotantes as $s) {
                $nom = trim((string) ($s['nombre'] ?? ''));
                $club = trim((string) ($s['club_nombre'] ?? ''));
                $partesExc[] = $nom !== '' ? ($nom . ($club !== '' ? " ({$club})" : '')) : ('ID ' . (int) ($s['id_usuario'] ?? 0));
            }
            $npExc = count($excedentesParejasFlotantes);
            $msg .= ' Excedentes de club (parejas flotantes sin mesa en esta ronda; no BYE, no fila en partiresul, no afectan estadística de partida): '
                . (string) (int) ($npExc / 2) . ' pareja(s), jugadores: ' . implode('; ', $partesExc) . '.';
        }

        return [
            'success' => true,
            'message' => $msg,
            'total_inscritos' => $totalInicial,
            'total_mesas' => count($mesasArray),
            'jugadores_bye' => count($jugadoresBye),
            'sobrantes_interclub' => $esInterclub ? count($sobrantesInterclub) : 0,
            'excedentes_club_interclub_jugadores' => $esInterclub ? count($excedentesParejasFlotantes) : 0,
            'excedentes_club_interclub_parejas' => $esInterclub ? (int) (count($excedentesParejasFlotantes) / 2) : 0,
            'advertencias_interclub_r1' => $esInterclub ? $advertenciasInterclubR1 : [],
            'mesas' => $mesasArray,
        ];
    }

    /**
     * Por cada club (id efectivo), deja solo los primeros n - (n mod 4) jugadores (orden club + número dentro del club).
     * Los últimos (resto) son sobrantes de ese club.
     *
     * @param list<array<string, mixed>> $ordenadosPorClubYUsuario
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    private function separarSobrantesPorClubInterclubR1(array $ordenadosPorClubYUsuario): array
    {
        $porClub = [];
        foreach ($ordenadosPorClubYUsuario as $j) {
            $cid = (int) ($j['club_id'] ?? 0);
            if ($cid < 0) {
                $cid = 0;
            }
            $porClub[$cid][] = $j;
        }
        ksort($porClub, SORT_NUMERIC);
        $sobrantes = [];
        $quedan = [];
        foreach ($porClub as $lista) {
            usort($lista, fn ($a, $b) => $this->compararClubYNumeroEnClub($a, $b));
            $c = count($lista);
            $r = $c % 4;
            if ($r > 0) {
                $sobrantes = array_merge($sobrantes, array_slice($lista, -$r));
                if ($c > $r) {
                    $quedan = array_merge($quedan, array_slice($lista, 0, $c - $r));
                }
            } else {
                $quedan = array_merge($quedan, $lista);
            }
        }
        usort($quedan, fn ($a, $b) => $this->compararClubYNumeroEnClub($a, $b));

        return [$quedan, $sobrantes];
    }

    /**
     * Clave de agrupación R1 clásico: club de inscripción; si no hay, entidad/asociación territorial.
     */
    private function grupoClubOAsociacionRonda1(array $j): int
    {
        $club = (int) ($j['club_id'] ?? 0);
        if ($club > 0) {
            return $club;
        }
        $ent = (int) ($j['entidad_usuario'] ?? $j['entidad'] ?? 0);

        return $ent > 0 ? $ent : -1;
    }

    /** Orden R1 clásico: club o asociación, luego id_usuario (base de vectores V1–V4). */
    private function compararOrdenDispersionRonda1(array $a, array $b): int
    {
        $ga = $this->grupoClubOAsociacionRonda1($a);
        $gb = $this->grupoClubOAsociacionRonda1($b);
        if ($ga !== $gb) {
            return $ga <=> $gb;
        }

        return (int) ($a['id_usuario'] ?? 0) <=> (int) ($b['id_usuario'] ?? 0);
    }

    /**
     * RONDA 2: Separación de Líderes - Patrón 1-5-3-7 (clásico) o 1-3-5-7 (caso especial impares/pares).
     * Clásico mesa 1: (1,5) vs (3,7) → [A,C,B,D] = [1,5,3,7]
     * Especial mesa 1: (1,3) vs (5,7) → [A,C,B,D] = [1,3,5,7]
     * Si el patrón clásico deja ex-parejas enfrentados, se prueba automáticamente el especial.
     * Estrategia forzada: estrategiaRonda2 = r2_impar_par
     */
    private function generarSegundaRonda($torneoId, string $estrategiaRonda2 = 'separar')
    {
        $ranking = $this->repo->obtenerClasificacionInscritosParaRonda2($torneoId);
        $totalInscritos = count($ranking);

        if ($totalInscritos < self::JUGADORES_POR_MESA) {
            return [
                'success' => false,
                'message' => 'No hay suficientes jugadores inscritos (mínimo 4)'
            ];
        }

        [$jugadoresParaMesas, $jugadoresBye] = $this->separarRankingMesasYBye((int) $torneoId, 2, $ranking);

        $matrizCompañeros = $this->obtenerMatrizCompañerosParaRonda($torneoId, 1);
        $this->activarMatrizExParejasGanadorasR2((int) $torneoId);

        $forzarImparPar = ($estrategiaRonda2 === 'r2_impar_par');
        $patrones = $forzarImparPar ? ['impar_par'] : ['separar', 'impar_par'];
        $mejorIntento = null;

        try {
            foreach ($patrones as $patron) {
                $intento = $this->intentarSegundaRondaConPatron($jugadoresParaMesas, $matrizCompañeros, $patron);
                if ($intento['ok']) {
                    $mejorIntento = $intento;
                    break;
                }
                $mejorIntento = $intento;
            }
        } finally {
            $this->limpiarMatrizExParejasGanadorasR2();
        }

        $mesasArray = (array) ($mejorIntento['mesas'] ?? []);
        if ($mesasArray === []) {
            return [
                'success' => false,
                'message' => 'No se pudo formar ninguna mesa para la ronda 2.',
            ];
        }

        $this->repo->guardarAsignacionRonda($torneoId, 2, $mesasArray, $this->registradoPorUsuarioId);
        if ($jugadoresBye !== []) {
            $this->aplicarByeRezagadosClasico((int) $torneoId, 2, $jugadoresBye);
        }

        $patronUsado = (string) ($mejorIntento['patron'] ?? 'separar');
        $sinConflictos = (bool) ($mejorIntento['ok'] ?? false);
        [$avisosConflictos, $textoAvisos] = $this->recolectarAvisosConflictosMesas($mesasArray, $matrizCompañeros, true, 2);

        if ($patronUsado === 'impar_par') {
            $msg = $forzarImparPar
                ? 'Segunda ronda generada con patrón especial impares/pares (1-3-5-7).'
                : 'Segunda ronda generada con patrón alternativo impares/pares (1-3-5-7) tras conflicto en separación de líderes.';
        } else {
            $msg = 'Segunda ronda generada (patrón separar líderes).';
        }
        if ($sinConflictos) {
            $msg .= ' Sin compañeros repetidos ni ex-parejas ganadoras enfrentados.';
        }
        $msg .= $textoAvisos;

        return [
            'success' => true,
            'message' => $msg,
            'total_mesas' => count($mesasArray),
            'jugadores_bye' => count($jugadoresBye),
            'patron_ronda2' => $patronUsado,
            'advertencias_conflictos' => $avisosConflictos,
            'tiene_conflictos' => $avisosConflictos !== [],
            'mesas' => $mesasArray,
        ];
    }

    /**
     * Patrón clásico R2: (N,N+4) vs (N+2,N+6) y (N+1,N+5) vs (N+3,N+7). Orden mesa [A,C,B,D].
     *
     * @param list<array<string, mixed>> $jugadoresParaMesas
     * @return list<list<array<string, mixed>>>
     */
    private function formarMesasPatronRonda2SepararLideres(array $jugadoresParaMesas): array
    {
        $mesasArray = [];
        $totalParaMesas = count($jugadoresParaMesas);
        $idx = 0;

        while ($idx + 7 < $totalParaMesas) {
            $mesasArray[] = [
                $jugadoresParaMesas[$idx],     $jugadoresParaMesas[$idx + 4],
                $jugadoresParaMesas[$idx + 2], $jugadoresParaMesas[$idx + 6],
            ];
            $mesasArray[] = [
                $jugadoresParaMesas[$idx + 1], $jugadoresParaMesas[$idx + 5],
                $jugadoresParaMesas[$idx + 3], $jugadoresParaMesas[$idx + 7],
            ];
            $idx += 8;
        }
        while ($idx + 3 < $totalParaMesas) {
            $mesasArray[] = [
                $jugadoresParaMesas[$idx],     $jugadoresParaMesas[$idx + 2],
                $jugadoresParaMesas[$idx + 1], $jugadoresParaMesas[$idx + 3],
            ];
            $idx += 4;
        }

        return $mesasArray;
    }

    /**
     * Patrón especial R2 (pocos jugadores / conflictos ex-parejas): impares y pares por bloques de 8.
     * Mesa impar: (N,N+2) vs (N+4,N+6); mesa par: (N+1,N+3) vs (N+5,N+7). Cola de 4: (N,N+2) vs (N+1,N+3).
     *
     * @param list<array<string, mixed>> $jugadoresParaMesas
     * @return list<list<array<string, mixed>>>
     */
    private function formarMesasPatronRonda2ImparPar(array $jugadoresParaMesas): array
    {
        $mesasArray = [];
        $totalParaMesas = count($jugadoresParaMesas);
        $idx = 0;

        while ($idx + 7 < $totalParaMesas) {
            $mesasArray[] = [
                $jugadoresParaMesas[$idx],     $jugadoresParaMesas[$idx + 2],
                $jugadoresParaMesas[$idx + 4], $jugadoresParaMesas[$idx + 6],
            ];
            $mesasArray[] = [
                $jugadoresParaMesas[$idx + 1], $jugadoresParaMesas[$idx + 3],
                $jugadoresParaMesas[$idx + 5], $jugadoresParaMesas[$idx + 7],
            ];
            $idx += 8;
        }
        while ($idx + 3 < $totalParaMesas) {
            $mesasArray[] = [
                $jugadoresParaMesas[$idx],     $jugadoresParaMesas[$idx + 2],
                $jugadoresParaMesas[$idx + 1], $jugadoresParaMesas[$idx + 3],
            ];
            $idx += 4;
        }

        return $mesasArray;
    }

    /**
     * @param list<array<string, mixed>> $jugadoresParaMesas
     * @return array{ok: bool, mesas: list<list<array<string, mixed>>>, patron: string}
     */
    private function intentarSegundaRondaConPatron(array $jugadoresParaMesas, array $matrizCompañeros, string $patron): array
    {
        $mesasArray = $patron === 'impar_par'
            ? $this->formarMesasPatronRonda2ImparPar($jugadoresParaMesas)
            : $this->formarMesasPatronRonda2SepararLideres($jugadoresParaMesas);

        $mesasArray = $this->resolverConflictosRonda2Completo($mesasArray, $matrizCompañeros);

        return [
            'ok' => $this->indicesMesasConConflictos($mesasArray, $matrizCompañeros, true) === [],
            'mesas' => $mesasArray,
            'patron' => $patron,
        ];
    }

    /**
     * Valida y rota conflictos en Ronda 2: si AC o BD ya fueron compañeros,
     * intercambiar C con B (rotación interna) o con mesa anterior
     */
    private function validarYRotarRonda2(array $mesasArray, array $matrizCompañeros): array
    {
        if (empty($matrizCompañeros) || count($mesasArray) < 1) {
            return $mesasArray;
        }

        for ($i = count($mesasArray) - 1; $i >= 0; $i--) {
            $mesa = $mesasArray[$i];
            if (count($mesa) < 4) continue;

            $ids = array_column($mesa, 'id_usuario');
            $conflictoAC = $this->yaFueronCompañeros((int)$ids[0], (int)$ids[1], $matrizCompañeros);
            $conflictoBD = $this->yaFueronCompañeros((int)$ids[2], (int)$ids[3], $matrizCompañeros);

            if (!$conflictoAC && !$conflictoBD) continue;

            // Rotación interna: intercambiar C con B
            $mesaNueva = $mesa;
            $temp = $mesaNueva[1];
            $mesaNueva[1] = $mesaNueva[2];
            $mesaNueva[2] = $temp;
            $idsN = array_column($mesaNueva, 'id_usuario');
            if (!$this->yaFueronCompañeros((int)$idsN[0], (int)$idsN[1], $matrizCompañeros) &&
                !$this->yaFueronCompañeros((int)$idsN[2], (int)$idsN[3], $matrizCompañeros)) {
                $mesasArray[$i] = $mesaNueva;
                continue;
            }

            // Intercambio con mesa anterior (D de anterior por C de actual)
            if ($i > 0) {
                $mesaAnt = $mesasArray[$i - 1];
                if (count($mesaAnt) >= 4) {
                    $mesaActualPrueba = $mesa;
                    $mesaActualPrueba[1] = $mesaAnt[3];
                    $mesaAnteriorPrueba = $mesaAnt;
                    $mesaAnteriorPrueba[3] = $mesa[1];
                    $idsA = array_column($mesaActualPrueba, 'id_usuario');
                    $idsAnt = array_column($mesaAnteriorPrueba, 'id_usuario');
                    if (!$this->yaFueronCompañeros((int)$idsA[0], (int)$idsA[1], $matrizCompañeros) &&
                        !$this->yaFueronCompañeros((int)$idsA[2], (int)$idsA[3], $matrizCompañeros) &&
                        !$this->yaFueronCompañeros((int)$idsAnt[0], (int)$idsAnt[1], $matrizCompañeros) &&
                        !$this->yaFueronCompañeros((int)$idsAnt[2], (int)$idsAnt[3], $matrizCompañeros)) {
                        $mesasArray[$i] = $mesaActualPrueba;
                        $mesasArray[$i - 1] = $mesaAnteriorPrueba;
                    }
                }
            }
        }

        return $mesasArray;
    }

    /**
     * Consulta rápida: ¿fueron compañeros? (usa matriz en memoria)
     */
    protected function yaFueronCompañeros(int $id1, int $id2, array $matrizCompañeros): bool
    {
        if ($id1 <= 0 || $id2 <= 0) return false;
        return isset($matrizCompañeros[$id1][$id2]) || isset($matrizCompañeros[$id2][$id1]);
    }

    /**
     * RONDAS INTERMEDIAS: Respetar clasificación, evitar compañeros
     * Para rondas 3 y subsiguientes: orden por clasificación y resolver conflictos con intercambios
     */
    private function generarRondaIntermedia($torneoId, $numRonda)
    {
        $inscritos = $this->repo->obtenerClasificacionInscritos($torneoId);
        $totalInscritos = count($inscritos);

        if ($totalInscritos < self::JUGADORES_POR_MESA) {
            return [
                'success' => false,
                'message' => 'No hay suficientes jugadores inscritos (mínimo 4)'
            ];
        }

        // floor(n/4) mesas; sobrantes → BYE (peores clasificados, límite histórico de BYE por jugador).
        [$jugadoresParaMesas, $jugadoresBye] = $this->separarRankingMesasYBye((int) $torneoId, (int) $numRonda, $inscritos);
        [$numMesas] = $this->calcularMesasYBye($totalInscritos);

        $matrizCompañeros = $this->obtenerMatrizCompañerosParaRonda($torneoId, $numRonda - 1);
        $matrizEnfrentamientos = [];
        for ($r = 1; $r < $numRonda; $r++) {
            $enfrentamientos = $this->repo->obtenerMatrizEnfrentamientos($torneoId, $r);
            foreach ($enfrentamientos as $id1 => $jugadores) {
                foreach ($jugadores as $id2 => $val) {
                    $matrizEnfrentamientos[$id1][$id2] = true;
                    $matrizEnfrentamientos[$id2][$id1] = true;
                }
            }
        }

        // Asignar solo los que juegan; no se crean mesas adicionales
        $mesas = $this->asignarMesasRondaIntermedia($jugadoresParaMesas, $matrizCompañeros, $matrizEnfrentamientos);
        $mesas = $this->limpiarMesasDuplicados($mesas);

        $sobrantes = $this->obtenerJugadoresSobrantes($jugadoresParaMesas, $mesas);
        if (! empty($sobrantes)) {
            $mesas = $this->completarMesasIncompletas($mesas, $sobrantes, $matrizCompañeros);
            $sobrantes = $this->obtenerJugadoresSobrantes($jugadoresParaMesas, $mesas);
        }
        if (! empty($sobrantes)) {
            $reconstruidas = $this->construirMesasConBacktracking($jugadoresParaMesas, $matrizCompañeros, false);
            if ($reconstruidas === null) {
                $reconstruidas = $this->construirMesasConBacktracking($jugadoresParaMesas, $matrizCompañeros, true);
            }
            if ($reconstruidas !== null) {
                $mesas = $reconstruidas;
            }
        }
        $mesas = $this->ajustarMesasExactas($mesas, $numMesas, $jugadoresParaMesas, $matrizCompañeros);

        $mesas = $this->resolverMesasIntermediasCompleto($mesas, $jugadoresParaMesas, $matrizCompañeros, $numRonda);

        [$avisosConflictos, $textoAvisos] = $this->recolectarAvisosConflictosMesas($mesas, $matrizCompañeros, false, $numRonda);

        $this->repo->guardarAsignacionRonda($torneoId, $numRonda, $mesas, $this->registradoPorUsuarioId);
        if ($jugadoresBye !== []) {
            $this->aplicarByeRezagadosClasico((int) $torneoId, (int) $numRonda, $jugadoresBye);
        }

        $msg = "Ronda {$numRonda} generada por clasificación, con rotación de asientos; sin límite de club por mesa.";
        if ($avisosConflictos === []) {
            $msg .= ' Sin compañeros repetidos.';
        }
        $msg .= $textoAvisos;

        return [
            'success' => true,
            'message' => $msg,
            'total_mesas' => count($mesas),
            'jugadores_bye' => count($jugadoresBye),
            'advertencias_conflictos' => $avisosConflictos,
            'tiene_conflictos' => $avisosConflictos !== [],
            'mesas' => $mesas
        ];
    }

    /**
     * ÚLTIMA RONDA: Asignación especial
     * Mesa 1: Posición 1+3 vs Posición 2+4
     * Mesa 2: Posición 5+7 vs Posición 6+8
     * Mesa 3: Posición 9+11 vs Posición 10+12
     * Y así sucesivamente
     */
    private function generarUltimaRonda($torneoId, $numRonda)
    {
        $inscritos = $this->repo->obtenerClasificacionInscritos($torneoId);
        $totalInscritos = count($inscritos);

        if ($totalInscritos < self::JUGADORES_POR_MESA) {
            return [
                'success' => false,
                'message' => 'No hay suficientes jugadores inscritos (mínimo 4)'
            ];
        }

        [$jugadoresParaMesas, $jugadoresBye] = $this->separarRankingMesasYBye((int) $torneoId, (int) $numRonda, $inscritos);
        $totalParaMesas = count($jugadoresParaMesas);

        $mesas = [];
        $indice = 0;

        // Asignar solo num_mesas mesas (patrón 1+3 vs 2+4)
        while ($indice + 3 < $totalParaMesas) {
            $mesa = [
                $jugadoresParaMesas[$indice],
                $jugadoresParaMesas[$indice + 2],
                $jugadoresParaMesas[$indice + 1],
                $jugadoresParaMesas[$indice + 3]
            ];
            $mesas[] = $mesa;
            $indice += 4;
        }

        $matrizCompañeros = $this->obtenerMatrizCompañerosParaRonda($torneoId, $numRonda - 1);
        $mesas = $this->resolverMesasIntermediasCompleto($mesas, $jugadoresParaMesas, $matrizCompañeros, $numRonda);

        [$avisosConflictos, $textoAvisos] = $this->recolectarAvisosConflictosMesas($mesas, $matrizCompañeros, false, $numRonda);

        // Última ronda: patrón 1+3 vs 2+4 fijo; solo intentar ≤2 del mismo club por mesa (sin bloquear si es inevitable).
        $this->ajustarMesasMaxDosMismoClubSiAplica((int) $torneoId, $mesas, $jugadoresBye, null);

        $msg = 'Última ronda generada (patrón 1+3 vs 2+4 por clasificación).';
        if ($avisosConflictos === []) {
            $msg .= ' Sin compañeros repetidos.';
        }
        $msg .= $textoAvisos;
        if ($this->aplicaLimiteClubPorMesa((int) $torneoId) && ! $this->mesasCumplenLimiteClubSiAplica((int) $torneoId, $mesas)) {
            $msg .= ' Aviso: alguna mesa tiene más de 2 jugadores del mismo club/asociación por reparto inevitable.';
        }

        $this->repo->guardarAsignacionRonda($torneoId, $numRonda, $mesas, $this->registradoPorUsuarioId);
        if ($jugadoresBye !== []) {
            $this->aplicarByeRezagadosClasico((int) $torneoId, (int) $numRonda, $jugadoresBye);
        }

        return [
            'success' => true,
            'message' => $msg,
            'total_mesas' => count($mesas),
            'jugadores_bye' => count($jugadoresBye),
            'advertencias_conflictos' => $avisosConflictos,
            'tiene_conflictos' => $avisosConflictos !== [],
            'mesas' => $mesas
        ];
    }
}

