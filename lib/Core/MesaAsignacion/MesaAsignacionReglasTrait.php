<?php

/**
 * Reglas de asignación: no repetir compañeros, ex-parejas ganadoras como rivales (R2), rotación de asientos.
 */
trait MesaAsignacionReglasTrait
{
    /**
     * Ex-pareja en lados opuestos: uno en {0,1} y otro en {2,3} (layout [A,C,B,D]).
     */
    private function mesaTieneExParejasComoRivales(array $mesa, array $matrizCompañeros): bool
    {
        if (count($mesa) < 4) {
            return false;
        }
        $ids = array_map(static fn ($j) => (int) ($j['id_usuario'] ?? 0), $mesa);
        foreach ([0, 1] as $i) {
            foreach ([2, 3] as $j) {
                if ($this->yaFueronCompañeros($ids[$i], $ids[$j], $matrizCompañeros)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function mesaTieneConflictoCompañeros(array $mesa, array $matrizCompañeros): bool
    {
        return ! empty($this->detectarConflictosMesaRonda2($mesa, $matrizCompañeros));
    }

    private function mesaCumpleReglasAsignacion(array $mesa, array $matrizCompañeros, bool $exigirSinExParejasRivales = true): bool
    {
        if (count($mesa) < 4) {
            return false;
        }
        if ($this->mesaTieneConflictoCompañeros($mesa, $matrizCompañeros)) {
            return false;
        }
        if ($exigirSinExParejasRivales && $this->mesaTieneExParejasComoRivales($mesa, $this->matrizExParejasParaRivales($matrizCompañeros))) {
            return false;
        }

        return true;
    }

    /**
     * @return list<int> índices de mesas con conflicto
     */
    private function indicesMesasConConflictos(array $mesasArray, array $matrizCompañeros, bool $exigirSinExParejasRivales = true): array
    {
        $conflictos = [];
        foreach ($mesasArray as $idx => $mesa) {
            if (count($mesa) < 4) {
                continue;
            }
            if (! $this->mesaCumpleReglasAsignacion($mesa, $matrizCompañeros, $exigirSinExParejasRivales)) {
                $conflictos[] = (int) $idx;
            }
        }

        return $conflictos;
    }

    /**
     * Rotación cíclica de asientos en mesa de 4 (1-2 vs 3-4) → (1-3 vs 2-4) → (1-4 vs 2-3).
     *
     * @param list<array<string, mixed>> $mesa cuatro jugadores en orden de formación de parejas
     */
    private function rotarAsientosMesaPorRonda(array $mesa, int $numRonda): array
    {
        if (count($mesa) < 4) {
            return $mesa;
        }
        $p = array_values(array_slice($mesa, 0, 4));
        $mod = (($numRonda - 2) % 3 + 3) % 3;

        if ($mod === 1) {
            return [$p[0], $p[2], $p[1], $p[3]];
        }
        if ($mod === 2) {
            return [$p[0], $p[3], $p[1], $p[2]];
        }

        return [$p[0], $p[1], $p[2], $p[3]];
    }

    /**
     * @param list<array<string, mixed>> $mesa
     *
     * @return list<array<string, mixed>>
     */
    private function intentarMejorarMesaIndividual(array $mesa, array $matrizCompañeros, bool $exigirSinExParejasRivales): array
    {
        if (count($mesa) < 4) {
            return $mesa;
        }
        if ($this->mesaCumpleReglasAsignacion($mesa, $matrizCompañeros, $exigirSinExParejasRivales)) {
            return $mesa;
        }

        $candidatas = [$mesa];
        $swapBc = $mesa;
        [$swapBc[1], $swapBc[2]] = [$mesa[2], $mesa[1]];
        $candidatas[] = $swapBc;

        $p = array_values(array_slice($mesa, 0, 4));
        $candidatas[] = [$p[0], $p[2], $p[1], $p[3]];
        $candidatas[] = [$p[0], $p[3], $p[1], $p[2]];
        $candidatas[] = [$p[0], $p[1], $p[3], $p[2]];
        $candidatas[] = [$p[1], $p[0], $p[2], $p[3]];

        $resuelta = $this->resolverConflictosEnMismaMesaRonda2($mesa, $matrizCompañeros);
        $candidatas[] = $resuelta;

        foreach ($candidatas as $c) {
            if ($this->mesaCumpleReglasAsignacion($c, $matrizCompañeros, $exigirSinExParejasRivales)) {
                return $c;
            }
        }

        return $mesa;
    }

    /**
     * @param list<list<array<string, mixed>>> $mesasArray
     *
     * @return list<list<array<string, mixed>>>
     */
    private function probarIntercambioEntreMesas(array $m1, array $m2, array $matrizCompañeros, bool $exigirSinExParejasRivales): array
    {
        if (count($m1) < 4 || count($m2) < 4) {
            return [$m1, $m2];
        }
        for ($a = 0; $a < 4; $a++) {
            for ($b = 0; $b < 4; $b++) {
                $p1 = $m1;
                $p2 = $m2;
                [$p1[$a], $p2[$b]] = [$p2[$b], $p1[$a]];
                if ($this->mesaCumpleReglasAsignacion($p1, $matrizCompañeros, $exigirSinExParejasRivales)
                    && $this->mesaCumpleReglasAsignacion($p2, $matrizCompañeros, $exigirSinExParejasRivales)) {
                    return [$p1, $p2];
                }
            }
        }

        return [$m1, $m2];
    }

    /**
     * Ronda 2: evitar compañeros repetidos y ex-parejas como rivales; rotar asientos si hace falta.
     *
     * @param list<list<array<string, mixed>>> $mesasArray
     *
     * @return list<list<array<string, mixed>>>
     */
    private function resolverConflictosRonda2Completo(array $mesasArray, array $matrizCompañeros): array
    {
        if ($mesasArray === []) {
            return $mesasArray;
        }

        $mesasArray = $this->validarYRotarRonda2($mesasArray, $matrizCompañeros);
        $mesasArray = $this->resolverConflictosUltimasMesasRonda2($mesasArray, [], $matrizCompañeros);

        for ($i = 0; $i < count($mesasArray); $i++) {
            if (count($mesasArray[$i]) >= 4) {
                $mesasArray[$i] = $this->intentarMejorarMesaIndividual($mesasArray[$i], $matrizCompañeros, true);
            }
        }

        for ($pasada = 0; $pasada < 2; $pasada++) {
            $conflictos = $this->indicesMesasConConflictos($mesasArray, $matrizCompañeros, true);
            if ($conflictos === []) {
                break;
            }
            foreach ($conflictos as $i) {
                for ($j = 0; $j < count($mesasArray); $j++) {
                    if ($i === $j || count($mesasArray[$j]) < 4) {
                        continue;
                    }
                    [$mi, $mj] = $this->probarIntercambioEntreMesas(
                        $mesasArray[$i],
                        $mesasArray[$j],
                        $matrizCompañeros,
                        true
                    );
                    if ($this->mesaCumpleReglasAsignacion($mi, $matrizCompañeros, true)) {
                        $mesasArray[$i] = $mi;
                        $mesasArray[$j] = $mj;
                        break;
                    }
                }
            }
        }

        return $mesasArray;
    }

    /**
     * Rondas 3..N-1: rotación de asientos, sin repetir compañeros; sin restricción de club.
     *
     * @param list<list<array<string, mixed>>> $mesas
     * @param list<array<string, mixed>> $jugadoresOrdenados
     *
     * @return list<list<array<string, mixed>>>
     */
    private function resolverMesasIntermediasCompleto(array $mesas, array $jugadoresOrdenados, array $matrizCompañeros, int $numRonda): array
    {
        foreach ($mesas as $i => $mesa) {
            if (count($mesa) >= 4) {
                $mesas[$i] = $this->rotarAsientosMesaPorRonda($mesa, $numRonda);
            }
        }

        $mesas = $this->optimizarUltimasMesas($mesas, $jugadoresOrdenados, $matrizCompañeros);
        $mesas = $this->resolverConflictosUltimasMesas($mesas, $jugadoresOrdenados, $matrizCompañeros);

        for ($pasada = 0; $pasada < 5; $pasada++) {
            foreach ($mesas as $i => $mesa) {
                if (count($mesa) >= 4) {
                    $mesas[$i] = $this->intentarMejorarMesaIndividual($mesa, $matrizCompañeros, false);
                }
            }
            $conflictos = $this->indicesMesasConConflictos($mesas, $matrizCompañeros, false);
            if ($conflictos === []) {
                break;
            }
            foreach ($conflictos as $i) {
                for ($j = 0; $j < count($mesas); $j++) {
                    if ($i === $j || count($mesas[$j]) < 4) {
                        continue;
                    }
                    [$mi, $mj] = $this->probarIntercambioEntreMesas(
                        $mesas[$i],
                        $mesas[$j],
                        $matrizCompañeros,
                        false
                    );
                    if ($this->mesaCumpleReglasAsignacion($mi, $matrizCompañeros, false)) {
                        $mesas[$i] = $mi;
                        $mesas[$j] = $mj;
                        break;
                    }
                }
            }
        }

        return $mesas;
    }

    private function mensajeConflictosMesasAsignacion(array $mesasArray, array $matrizCompañeros, bool $exigirSinExParejasRivales, int $numRonda): string
    {
        [, $texto] = $this->recolectarAvisosConflictosMesas($mesasArray, $matrizCompañeros, $exigirSinExParejasRivales, $numRonda);
        if ($texto !== '') {
            return trim($texto);
        }

        return "No se pudo generar la ronda {$numRonda} cumpliendo las reglas de emparejamiento.";
    }

    /**
     * @return array{0: list<string>, 1: string}
     */
    protected function recolectarAvisosConflictosMesas(array $mesasArray, array $matrizCompañeros, bool $exigirSinExParejasRivales, int $numRonda): array
    {
        $lineas = [];
        foreach ($this->indicesMesasConConflictos($mesasArray, $matrizCompañeros, $exigirSinExParejasRivales) as $idx) {
            $mesa = $mesasArray[$idx] ?? [];
            $detalle = $this->detallarConflictosMesa($mesa, $matrizCompañeros, $exigirSinExParejasRivales);
            if ($detalle === []) {
                $lineas[] = 'Mesa ' . ((int) $idx + 1) . ': conflicto de emparejamiento';
            } else {
                $lineas[] = 'Mesa ' . ((int) $idx + 1) . ': ' . implode('; ', $detalle);
            }
        }
        $texto = $lineas === []
            ? ''
            : ' Aviso — no se cumplieron todas las reglas en ronda ' . $numRonda . ': ' . implode(' | ', $lineas) . '.';

        return [$lineas, $texto];
    }

    /**
     * @param list<array<string, mixed>> $mesa
     * @return list<string>
     */
    protected function detallarConflictosMesa(array $mesa, array $matrizCompañeros, bool $exigirSinExParejasRivales): array
    {
        $avisos = [];
        if (count($mesa) < 4) {
            return $avisos;
        }

        foreach ($this->detectarConflictosMesaRonda2($mesa, $matrizCompañeros) as $c) {
            $j1 = $mesa[$c['idx1']] ?? [];
            $j2 = $mesa[$c['idx2']] ?? [];
            $avisos[] = 'compañeros repetidos: ' . $this->etiquetaJugadorMesa($j1) . ' y ' . $this->etiquetaJugadorMesa($j2);
        }

        if ($exigirSinExParejasRivales) {
            $matrizExParejas = $this->matrizExParejasParaRivales($matrizCompañeros);
            $posLabels = ['A', 'C', 'B', 'D'];
            $ids = array_map(static fn ($j) => (int) ($j['id_usuario'] ?? 0), $mesa);
            foreach ([0, 1] as $i) {
                foreach ([2, 3] as $j) {
                    if ($this->yaFueronCompañeros($ids[$i], $ids[$j], $matrizExParejas)) {
                        $avisos[] = 'ex-parejas ganadoras enfrentados: '
                            . $this->etiquetaJugadorMesa($mesa[$i]) . ' (' . $posLabels[$i] . ') y '
                            . $this->etiquetaJugadorMesa($mesa[$j]) . ' (' . $posLabels[$j] . ')';
                    }
                }
            }
        }

        return $avisos;
    }

    /**
     * @param array<string, mixed> $jugador
     */
    protected function etiquetaJugadorMesa(array $jugador): string
    {
        $nom = trim((string) ($jugador['nombre'] ?? ''));
        $id = (int) ($jugador['id_usuario'] ?? 0);

        return $nom !== '' ? $nom : ('ID ' . $id);
    }
}
