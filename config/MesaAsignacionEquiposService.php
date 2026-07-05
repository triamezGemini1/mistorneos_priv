<?php

/**
 * Servicio de Asignación de Mesas para Torneos de Equipos de Dominó — V4
 *
 * Tabla equipos (referencia): id, id_torneo, id_club, nombre_equipo, codigo_equipo, consecutivo_club,
 * estatus (0=activo, 1=inactivo), ganados, perdidos, efectividad, puntos, gff, posicion, sancion,
 * creado_por, fechas. Los jugadores se resuelven vía inscritos: mismo torneo y codigo_equipo que equipos.
 *
 * PRIORIDADES DE ASIGNACIÓN:
 * Ronda 1: equipos por asociación/equipo; 4 vectores homólogos V1..V4; mesa k = [V1[k], V2[k], V3[k], V4[k]].
 * Rondas 2+: bloques de 4 equipos (homólogo m → mesa m). Si el total no es múltiplo de 4,
 * se forman (⌊N/4⌋−1) bloques de 4 y el resto (5–7 equipos) en un bloque final: todos los
 * homólogos 1, luego los 2, etc., llenando mesas sin repetir equipo en la misma mesa.
 *
 * Clasificación equipos/jugadores (rondas 2+): una sola consulta SQL con CTE + ROW_NUMBER (MySQL 8+ / MariaDB 10.2+).
 */

require_once __DIR__ . '/../lib/InscritosHelper.php';
require_once __DIR__ . '/../lib/PartiresulEstatusSql.php';

class MesaAsignacionEquiposService
{
    private $pdo;
    private $proxima_ronda_cache;
    /** @var int Torneo en curso (generación de ronda) para consultar historial partiresul. */
    private $torneo_id_cache = 0;

    const JUGADORES_POR_MESA = 4;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Punto de entrada principal
     */
    public function generarAsignacionRonda($torneo_id, $proxima_ronda, $total_rondas, $estrategia)
    {
        $this->proxima_ronda_cache = $proxima_ronda;
        $this->torneo_id_cache = (int) $torneo_id;

        if ($proxima_ronda == 1) {
            return $this->generarRonda1($torneo_id, $estrategia);
        }

        // Obtener equipos ordenados por clasificación (G/E/P)
        $equipos = $this->obtenerEquiposConJugadoresYClasificacion($torneo_id, $proxima_ronda - 1);
        
        if (empty($equipos)) {
            return ['success' => false, 'message' => 'No hay equipos con datos para procesar.'];
        }

        // Rondas 2+: clasificación → lotes (4 o 5–7) → mesas por homólogo → anti-repetición
        try {
            $lotes = $this->partirEquiposEnLotes($equipos);
            $mesasArray = $this->construirMesasDesdeLotesHomologos($lotes);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if (empty($mesasArray)) {
            return ['success' => false, 'message' => 'Error al generar la distribución de mesas.'];
        }

        try {
            $this->guardarAsignacionRonda($torneo_id, $proxima_ronda, $mesasArray);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        return [
            'success' => true, 
            'message' => "Ronda {$proxima_ronda} generada (equipos: bloques de 4 u homólogos 1–4 en cola 5–7).",
            'total_mesas' => count($mesasArray)
        ];
    }

    /**
     * Generación de Ronda 1:
     * 1) Ordenar equipos por asociación (club) y equipo.
     * 2) Cuatro vectores V1..V4: en cada uno, el jugador homólogo 1..4 de cada equipo (orden del equipo).
     * 3) Mesa k = V1[k], V2[k], V3[k], V4[k] → rotación de parejas según ronda.
     */
    private function generarRonda1($torneo_id, $estrategia)
    {
        $equipos = $this->obtenerEquiposJugadoresOrdenadosR1($torneo_id);
        if ($equipos === []) {
            return ['success' => false, 'message' => 'No hay equipos con jugadores para la ronda 1.'];
        }

        $numEquipos = count($equipos);
        foreach ($equipos as $eq) {
            if (count($eq['jugadores']) !== self::JUGADORES_POR_MESA) {
                return [
                    'success' => false,
                    'message' => 'Cada equipo debe tener exactamente ' . self::JUGADORES_POR_MESA
                        . ' jugadores. Revise: ' . ($eq['nombre'] ?? 'equipo'),
                ];
            }
        }

        $totalJugadores = $numEquipos * self::JUGADORES_POR_MESA;
        if ($totalJugadores % self::JUGADORES_POR_MESA !== 0) {
            return [
                'success' => false,
                'message' => 'En torneos por equipos el número de jugadores debe ser múltiplo de 4. Hay '
                    . $totalJugadores . ' jugadores.',
            ];
        }

        $numMesas = (int) ($totalJugadores / self::JUGADORES_POR_MESA);
        if ($numMesas < 1) {
            return ['success' => false, 'message' => 'No hay suficientes jugadores para formar al menos 1 mesa (mínimo 4).'];
        }

        $vectores = [[], [], [], []];
        foreach ($equipos as $equipo) {
            $jugadores = array_values($equipo['jugadores']);
            for ($h = 0; $h < self::JUGADORES_POR_MESA; $h++) {
                $vectores[$h][] = $jugadores[$h];
            }
        }

        $mesas = [];
        for ($m = 0; $m < $numMesas; $m++) {
            $cruda = [
                $vectores[0][$m],
                $vectores[1][$m],
                $vectores[2][$m],
                $vectores[3][$m],
            ];
            $mesas[] = $this->rotarParejas($cruda, 1);
        }

        try {
            $this->guardarAsignacionRonda($torneo_id, 1, $mesas);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        return [
            'success' => true,
            'message' => 'Primera ronda: 4 vectores homólogos por asociación/equipo (V1..V4 → mesas 1..N).',
            'total_mesas' => count($mesas),
        ];
    }

    /**
     * Equipos R1: asociación ↑, equipo ↑; jugadores por id_usuario ↑ dentro del equipo.
     *
     * @return list<array{id:int, nombre:string, id_asociacion:int, jugadores:list<array<string,mixed>>}>
     */
    private function obtenerEquiposJugadoresOrdenadosR1(int $torneoId): array
    {
        $sql = "SELECT
                    u.id AS id_usuario,
                    e.id AS id_equipo,
                    e.id_club AS id_asociacion,
                    e.nombre_equipo AS nombre,
                    e.codigo_equipo
                FROM equipos e
                INNER JOIN inscritos i ON i.torneo_id = e.id_torneo
                    AND i.codigo_equipo = e.codigo_equipo
                    AND i.estatus != 4
                INNER JOIN usuarios u ON u.id = i.id_usuario
                WHERE e.id_torneo = ?
                  AND e.estatus = 0
                  AND e.codigo_equipo IS NOT NULL AND e.codigo_equipo != ''
                ORDER BY
                    COALESCE(e.id_club, 0) ASC,
                    e.codigo_equipo ASC,
                    e.id ASC,
                    u.id ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneoId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $equipos = [];
        foreach ($rows as $row) {
            $eid = (int) ($row['id_equipo'] ?? 0);
            if ($eid <= 0) {
                continue;
            }
            if (! isset($equipos[$eid])) {
                $equipos[$eid] = [
                    'id' => $eid,
                    'nombre' => (string) ($row['nombre'] ?? ''),
                    'id_asociacion' => (int) ($row['id_asociacion'] ?? 0),
                    'codigo_equipo' => (string) ($row['codigo_equipo'] ?? ''),
                    'jugadores' => [],
                ];
            }
            $equipos[$eid]['jugadores'][] = [
                'id_usuario' => (int) ($row['id_usuario'] ?? 0),
                'id_equipo' => $eid,
                'id_asociacion' => (int) ($row['id_asociacion'] ?? 0),
                'nombre_equipo' => (string) ($row['nombre'] ?? ''),
                'codigo_equipo' => (string) ($row['codigo_equipo'] ?? ''),
                'posicion_equipo' => count($equipos[$eid]['jugadores']) + 1,
            ];
        }

        return array_values($equipos);
    }

    /**
     * Rondas 2+: bloques de 4 (homólogos) o bloque final 5–7 (lista maestra por homólogo).
     */
    private function construirMesasDesdeLotesHomologos(array $lotes): array
    {
        $mesas = [];
        $ronda = $this->proxima_ronda_cache;
        $torneoId = (int) $this->torneo_id_cache;
        $histCompanero = ($ronda > 1 && $torneoId > 0)
            ? $this->obtenerHistorialParesCompanero($torneoId, $ronda)
            : [];

        foreach ($lotes as $lote) {
            $lote = array_values($lote);
            $mesasBloque = $this->construirMesasBloquePorHomologos($lote, $ronda, $histCompanero);
            foreach ($mesasBloque as $mesaFinal) {
                $mesas[] = $mesaFinal;
            }
        }

        return $mesas;
    }

    /**
     * @param array<int, array<string, mixed>> $lote Equipos del bloque (ya ordenados por ranking)
     * @return list<array<int, array<string, mixed>>>
     */
    private function construirMesasBloquePorHomologos(array $lote, int $ronda, array $histCompanero): array
    {
        $k = count($lote);
        if ($k < 1) {
            return [];
        }

        if ($k === 4) {
            return $this->construirMesasBloqueCuatroHomologos($lote, $ronda, $histCompanero);
        }

        if ($k >= 5 && $k <= 7) {
            return $this->construirMesasBloqueCincoASietePorHomologos($lote, $ronda, $histCompanero);
        }

        throw new RuntimeException(
            'Bloque inválido con ' . $k . ' equipos. Se requieren bloques de 4 o entre 5 y 7 equipos.'
        );
    }

    /**
     * Bloque de 5–7 equipos: homólogos 1..4 en orden (lista maestra) → llenado secuencial de mesas.
     *
     * @param array<int, array<string, mixed>> $lote
     * @return list<array<int, array<string, mixed>>>
     */
    private function construirMesasBloqueCincoASietePorHomologos(array $lote, int $ronda, array $histCompanero): array
    {
        $k = count($lote);
        $numMesas = $k;
        $lista = $this->construirListaMaestraBloque($lote);
        $esperados = $numMesas * self::JUGADORES_POR_MESA;
        if (count($lista) !== $esperados) {
            throw new RuntimeException(
                'Bloque de ' . $k . ' equipos: se esperaban ' . $esperados . ' jugadores, hay ' . count($lista) . '.'
            );
        }
        $mesasCrudas = $this->asignarAtletasMesasSecuencial($lista, $numMesas);

        return $this->resolverRepeticionesBloqueHomologos($mesasCrudas, $ronda, $histCompanero);
    }

    /**
     * Bloque exacto de 4 equipos: 4 mesas, mesa m = homólogo m (1..4) de cada equipo.
     *
     * @param array<int, array<string, mixed>> $lote
     * @return list<array<int, array<string, mixed>>>
     */
    private function construirMesasBloqueCuatroHomologos(array $lote, int $ronda, array $histCompanero): array
    {
        $mesasCrudas = [];
        for ($m = 0; $m < 4; $m++) {
            $homologo = $m + 1;
            $mesa = [];
            for ($t = 0; $t < 4; $t++) {
                $jug = $this->obtenerJugadorHomologo($lote[$t], $homologo);
                if ($jug === null) {
                    throw new RuntimeException(
                        'Falta homólogo ' . $homologo . ' en el equipo ' . ($lote[$t]['nombre'] ?? '')
                    );
                }
                $mesa[] = $jug;
            }
            if ($this->mesaTieneEquipoDuplicado($mesa)) {
                throw new RuntimeException('Homólogos generaron dos jugadores del mismo equipo en una mesa.');
            }
            $mesasCrudas[] = $mesa;
        }

        return $this->resolverRepeticionesBloqueHomologos($mesasCrudas, $ronda, $histCompanero);
    }

    /**
     * @param array<string, mixed> $equipo
     * @return array<string, mixed>|null
     */
    private function obtenerJugadorHomologo(array $equipo, int $homologo): ?array
    {
        $homologo = max(1, min(self::JUGADORES_POR_MESA, $homologo));
        foreach ($equipo['jugadores'] ?? [] as $j) {
            if ((int) ($j['posicion_equipo'] ?? 0) === $homologo) {
                return $j;
            }
        }
        $lista = array_values($equipo['jugadores'] ?? []);
        $idx = $homologo - 1;

        return $lista[$idx] ?? null;
    }

    /**
     * Parejas de compañero según secuencia guardada en partiresul: (1–2) y (3–4).
     *
     * @param array<int, array<string, mixed>> $mesaOrdenada Cuatro jugadores en orden de secuencia
     * @return array{0: array{0:int,1:int}, 1: array{0:int,1:int}}
     */
    private function parejasCompaneroDesdeOrdenMesa(array $mesaOrdenada): array
    {
        $uids = [];
        foreach ($mesaOrdenada as $j) {
            $uids[] = (int) ($j['id_usuario'] ?? 0);
        }
        if (count($uids) !== 4) {
            return [[0, 0], [0, 0]];
        }

        return [[$uids[0], $uids[1]], [$uids[2], $uids[3]]];
    }

    /**
     * @return array{0:int,1:int} par normalizado a &lt; b
     */
    private function normalizarParIds(int $a, int $b): array
    {
        if ($a > $b) {
            return [$b, $a];
        }

        return [$a, $b];
    }

    private function parCompaneroEnHistorial(int $a, int $b, array $histCompanero): bool
    {
        if ($a <= 0 || $b <= 0 || $a === $b) {
            return false;
        }
        [$a, $b] = $this->normalizarParIds($a, $b);

        return isset($histCompanero["{$a}-{$b}"]);
    }

    /**
     * @param list<array<int, array<string, mixed>>> $mesasCrudas
     * @return list<array<int, array<string, mixed>>>
     */
    private function resolverRepeticionesBloqueHomologos(array $mesasCrudas, int $ronda, array $histCompanero): array
    {
        $n = count($mesasCrudas);
        if ($n === 0) {
            return [];
        }

        if ($histCompanero === []) {
            return $mesasCrudas;
        }

        for ($i = 0; $i < $n; $i++) {
            $mesasCrudas[$i] = $this->elegirOrdenIntraMesaMenosCompaneroRepetido($mesasCrudas[$i], $histCompanero);
        }

        for ($pasada = 0; $pasada < 3; $pasada++) {
            $huboCambio = false;
            for ($i = 0; $i < $n; $i++) {
                $cnt = $this->contarCompanerosRepetidosVsHistorial($mesasCrudas[$i], $histCompanero);
                if ($cnt === 0) {
                    continue;
                }

                $mesaAntes = $mesasCrudas[$i];
                $mesasCrudas[$i] = $this->elegirOrdenIntraMesaMenosCompaneroRepetido($mesasCrudas[$i], $histCompanero);
                if ($this->contarCompanerosRepetidosVsHistorial($mesasCrudas[$i], $histCompanero) === 0) {
                    if ($mesasCrudas[$i] !== $mesaAntes) {
                        $huboCambio = true;
                    }
                    continue;
                }

                if ($i + 1 >= $n) {
                    continue;
                }

                $scoreAntes = $this->contarCompanerosRepetidosVsHistorial($mesasCrudas[$i], $histCompanero)
                    + $this->contarCompanerosRepetidosVsHistorial($mesasCrudas[$i + 1], $histCompanero);

                [$mesaMejor, $mesaSigMejor] = $this->intercambiarEquipoEntreMesasVecinas(
                    $mesasCrudas[$i],
                    $mesasCrudas[$i + 1],
                    $histCompanero
                );
                $mesaMejor = $this->elegirOrdenIntraMesaMenosCompaneroRepetido($mesaMejor, $histCompanero);
                $mesaSigMejor = $this->elegirOrdenIntraMesaMenosCompaneroRepetido($mesaSigMejor, $histCompanero);

                $scoreDespues = $this->contarCompanerosRepetidosVsHistorial($mesaMejor, $histCompanero)
                    + $this->contarCompanerosRepetidosVsHistorial($mesaSigMejor, $histCompanero);

                if ($scoreDespues < $scoreAntes) {
                    $mesasCrudas[$i] = $mesaMejor;
                    $mesasCrudas[$i + 1] = $mesaSigMejor;
                    $huboCambio = true;
                }
            }
            if (! $huboCambio) {
                break;
            }
        }

        foreach ($mesasCrudas as $mesa) {
            if ($this->mesaTieneEquipoDuplicado($mesa)) {
                throw new RuntimeException('Resolución de parejas dejó duplicado de equipo en mesa.');
            }
        }

        return $mesasCrudas;
    }

    /**
     * Intercambia el jugador de un equipo en mesa A con el de la misma equipo en mesa B
     * (siguiente homólogo/asignación del bloque), si reduce compañeros repetidos.
     *
     * @param array<int, array<string, mixed>> $mesaA
     * @param array<int, array<string, mixed>> $mesaB
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>}
     */
    private function intercambiarEquipoEntreMesasVecinas(
        array $mesaA,
        array $mesaB,
        array $histCompanero
    ): array {
        $mejorA = $mesaA;
        $mejorB = $mesaB;
        $mejorScore = $this->contarCompanerosRepetidosVsHistorial($mejorA, $histCompanero)
            + $this->contarCompanerosRepetidosVsHistorial($mejorB, $histCompanero);

        $equiposEnA = [];
        foreach ($mesaA as $idx => $j) {
            $eid = (int) ($j['id_equipo'] ?? 0);
            if ($eid > 0) {
                $equiposEnA[$eid] = $idx;
            }
        }

        foreach ($mesaB as $idxB => $jB) {
            $eid = (int) ($jB['id_equipo'] ?? 0);
            if ($eid <= 0 || ! isset($equiposEnA[$eid])) {
                continue;
            }
            $idxA = $equiposEnA[$eid];
            $pruebaA = $mesaA;
            $pruebaB = $mesaB;
            $pruebaA[$idxA] = $jB;
            $pruebaB[$idxB] = $mesaA[$idxA];
            if ($this->mesaTieneEquipoDuplicado($pruebaA) || $this->mesaTieneEquipoDuplicado($pruebaB)) {
                continue;
            }
            $score = $this->contarCompanerosRepetidosVsHistorial($pruebaA, $histCompanero)
                + $this->contarCompanerosRepetidosVsHistorial($pruebaB, $histCompanero);
            if ($score < $mejorScore) {
                $mejorScore = $score;
                $mejorA = $pruebaA;
                $mejorB = $pruebaB;
            }
        }

        return [$mejorA, $mejorB];
    }

    /**
     * Pares de compañeros (misma pareja de dominó) ya usados en partidas anteriores (mesa &gt; 0).
     * Pareja = secuencias 1–2 y 3–4 (coherente con registro de resultados y hojas de anotación).
     *
     * @return array<string, true> clave "a-b" con a &lt; b
     */
    private function obtenerHistorialParesCompanero(int $torneoId, int $partidaNueva): array
    {
        if ($torneoId <= 0 || $partidaNueva <= 1) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT partida, mesa, id_usuario FROM partiresul
             WHERE id_torneo = ? AND partida < ? AND mesa > 0
             ORDER BY partida ASC, mesa ASC, secuencia ASC'
        );
        $stmt->execute([$torneoId, $partidaNueva]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($rows === []) {
            return [];
        }
        $porGrupo = [];
        foreach ($rows as $row) {
            $k = (int) $row['partida'] . ':' . (int) $row['mesa'];
            if (!isset($porGrupo[$k])) {
                $porGrupo[$k] = ['uids' => []];
            }
            $porGrupo[$k]['uids'][] = (int) $row['id_usuario'];
        }
        $pares = [];
        foreach ($porGrupo as $grupo) {
            $uids = $grupo['uids'];
            if (count($uids) !== 4) {
                continue;
            }
            foreach ($this->parejasCompaneroDesdeOrdenMesa(array_map(
                static fn (int $uid): array => ['id_usuario' => $uid],
                $uids
            )) as $par) {
                [$a, $b] = $this->normalizarParIds((int) $par[0], (int) $par[1]);
                if ($a <= 0 || $b <= 0) {
                    continue;
                }
                $pares["{$a}-{$b}"] = true;
            }
        }

        return $pares;
    }

    /**
     * @return array<int, array{0:int,1:int,2:int,3:int}>
     */
    private function permutacionesIndices4(): array
    {
        $out = [];
        for ($a = 0; $a < 4; $a++) {
            for ($b = 0; $b < 4; $b++) {
                if ($b === $a) {
                    continue;
                }
                for ($c = 0; $c < 4; $c++) {
                    if ($c === $a || $c === $b) {
                        continue;
                    }
                    for ($d = 0; $d < 4; $d++) {
                        if ($d === $a || $d === $b || $d === $c) {
                            continue;
                        }
                        $out[] = [$a, $b, $c, $d];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Cuenta cuántas de las dos parejas (secuencias 1–2 y 3–4) ya jugaron juntas antes.
     */
    private function contarCompanerosRepetidosVsHistorial(array $mesaOrdenGuardado, array $histCompanero): int
    {
        if ($histCompanero === []) {
            return 0;
        }
        $cnt = 0;
        foreach ($this->parejasCompaneroDesdeOrdenMesa($mesaOrdenGuardado) as $par) {
            if ($this->parCompaneroEnHistorial((int) $par[0], (int) $par[1], $histCompanero)) {
                ++$cnt;
            }
        }

        return $cnt;
    }

    /**
     * Prueba permutaciones del orden de asientos; elige la que evita compañeros repetidos.
     * Pareja en mesa = secuencias 1–2 y 3–4 (sin rotarParejas adicional).
     *
     * @param array<int, array<string, mixed>> $jugadoresMesa
     * @return array<int, array<string, mixed>>
     */
    private function elegirOrdenIntraMesaMenosCompaneroRepetido(array $jugadoresMesa, array $histCompanero): array
    {
        $jugadoresMesa = array_values($jugadoresMesa);
        if (count($jugadoresMesa) !== 4) {
            return $jugadoresMesa;
        }

        if ($histCompanero === []) {
            return $jugadoresMesa;
        }

        $mejor = $jugadoresMesa;
        $mejorCnt = $this->contarCompanerosRepetidosVsHistorial($mejor, $histCompanero);
        if ($mejorCnt === 0) {
            return $mejor;
        }

        foreach ($this->permutacionesIndices4() as $perm) {
            $reorden = [
                $jugadoresMesa[$perm[0]],
                $jugadoresMesa[$perm[1]],
                $jugadoresMesa[$perm[2]],
                $jugadoresMesa[$perm[3]],
            ];
            if ($this->mesaTieneEquipoDuplicado($reorden)) {
                continue;
            }
            $c = $this->contarCompanerosRepetidosVsHistorial($reorden, $histCompanero);
            if ($c < $mejorCnt) {
                $mejorCnt = $c;
                $mejor = $reorden;
                if ($mejorCnt === 0) {
                    break;
                }
            }
        }

        return $mejor;
    }

    /**
     * Aplana atletas del bloque: orden rango interno ascendente (1,1,…, 2,2,…, 3,…, 4,…);
     * dentro de cada rango, por ranking del equipo (mejor equipo primero).
     *
     * @param array<int, array<string, mixed>> $lote
     * @return array<int, array<string, mixed>>
     */
    private function construirListaMaestraBloque(array $lote): array
    {
        $lista = [];
        foreach ($lote as $equipo) {
            foreach ($equipo['jugadores'] as $jugador) {
                $lista[] = $jugador;
            }
        }
        usort($lista, function ($a, $b) {
            $ra = (int)($a['posicion_equipo'] ?? 0);
            $rb = (int)($b['posicion_equipo'] ?? 0);
            if ($ra !== $rb) {
                return $ra <=> $rb;
            }
            return ((int)($a['ranking_equipo'] ?? 0)) <=> ((int)($b['ranking_equipo'] ?? 0));
        });

        return $lista;
    }

    /**
     * N mesas (índice 0..N-1); para cada atleta en orden de lista maestra, primera mesa con &lt; 4 plazas
     * que no contenga ya a su equipo.
     *
     * @param array<int, array<string, mixed>> $listaMaestra
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function asignarAtletasMesasSecuencial(array $listaMaestra, int $numMesas): array
    {
        $mesas = [];
        for ($i = 0; $i < $numMesas; $i++) {
            $mesas[$i] = [];
        }

        foreach ($listaMaestra as $atleta) {
            $idEquipo = (int)($atleta['id_equipo'] ?? 0);
            $colocado = false;
            for ($m = 0; $m < $numMesas; $m++) {
                if (count($mesas[$m]) >= self::JUGADORES_POR_MESA) {
                    continue;
                }
                if ($this->mesaContieneEquipoId($mesas[$m], $idEquipo)) {
                    continue;
                }
                $mesas[$m][] = $atleta;
                $colocado = true;
                break;
            }
            if (!$colocado) {
                throw new RuntimeException(
                    'No se pudo asignar un atleta: ninguna mesa admite su equipo sin duplicar (bloque demasiado restringido).'
                );
            }
        }

        return $mesas;
    }

    /**
     * @param array<int, array<string, mixed>> $jugadoresMesa
     */
    private function mesaContieneEquipoId(array $jugadoresMesa, int $idEquipo): bool
    {
        if ($idEquipo <= 0) {
            return false;
        }
        foreach ($jugadoresMesa as $j) {
            if ((int)($j['id_equipo'] ?? 0) === $idEquipo) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<int, array<string, mixed>> $jugadoresMesa
     */
    private function mesaTieneEquipoDuplicado(array $jugadoresMesa): bool
    {
        $vistos = [];
        foreach ($jugadoresMesa as $j) {
            $e = (int)($j['id_equipo'] ?? 0);
            if ($e <= 0) {
                continue;
            }
            if (isset($vistos[$e])) {
                return true;
            }
            $vistos[$e] = true;
        }
        return false;
    }

    /**
     * Alterna quién es pareja de quién para evitar repeticiones de compañeros
     */
    private function rotarParejas(array $j, $ronda)
    {
        // j[0]=Rango1, j[1]=Rango2, j[2]=Rango3, j[3]=Rango4
        // En dominó usualmente Pareja 1: (Eje 1-3) y Pareja 2: (Eje 2-4) 
        // o según tu guardado (1-2 vs 3-4).
        
        if ($ronda % 2 == 0) {
            // Compañeros: (0 con 1) y (2 con 3)
            return [$j[0], $j[1], $j[2], $j[3]]; 
        } else {
            // Compañeros: (0 con 2) y (1 con 3) -> Cambió la pareja
            return [$j[0], $j[2], $j[1], $j[3]];
        }
    }

    /**
     * Partición en bloques para ronda 2+:
     * - Si N es múltiplo de 4: bloques de 4 consecutivos.
     * - Si N no es múltiplo de 4: (⌊N/4⌋−1) bloques de 4 y un bloque final de 5–7 equipos
     *   (los que sobran tras reservar un cuarteto menos que el máximo posible).
     */
    private function partirEquiposEnLotes(array $equipos): array
    {
        $total = count($equipos);
        if ($total <= 0) {
            return [];
        }

        if ($total % 4 === 0) {
            return array_map(
                static fn (int $idx) => array_slice($equipos, $idx, 4),
                range(0, $total - 1, 4)
            );
        }

        $bloquesDeCuatro = max(0, intdiv($total, 4) - 1);
        $corte = $bloquesDeCuatro * 4;
        $lotes = [];

        if ($bloquesDeCuatro > 0) {
            for ($i = 0; $i < $corte; $i += 4) {
                $lotes[] = array_slice($equipos, $i, 4);
            }
        }

        $lotes[] = array_slice($equipos, $corte);

        return $lotes;
    }

    /**
     * Clasificación desde partiresul hasta la ronda $rondaActual (inclusive):
     * equipos por SUM(JG), SUM(efectividad), SUM(PF); jugadores por JG, efectividad, PF con ROW_NUMBER 1–4.
     * Misma lógica de partida ganada / registrado que {@see InscritosPartiresulHelper::obtenerEstadisticas}.
     *
     * @return array<int, array{id:int, nombre:string, jugadores:array<int, array<string, mixed>>}>
     */
    private function obtenerEquiposConJugadoresYClasificacion($torneo_id, $rondaActual)
    {
        $sql = $this->sqlClasificacionEquiposJugadoresPartiresul();
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneo_id, $torneo_id, (int)$rondaActual]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return [];
        }

        $equipos = [];
        foreach ($rows as $row) {
            $eid = (int)$row['id_equipo'];
            if (!isset($equipos[$eid])) {
                $equipos[$eid] = [
                    'id' => $eid,
                    'nombre' => $row['nombre'],
                    'jugadores' => [],
                    '_rn' => (int)$row['rn_equipo'],
                ];
            }
            $equipos[$eid]['jugadores'][] = [
                'id_usuario' => (int)$row['id_usuario'],
                'nombre_usuario' => $row['nombre_usuario'],
                'posicion_equipo' => (int)$row['posicion_equipo'],
                'ranking_equipo' => (int)$row['rn_equipo'],
                'id_equipo' => $eid,
                'id_asociacion' => (int)($row['id_asociacion'] ?? 0),
                'nombre_equipo' => $row['nombre'],
            ];
        }

        uasort($equipos, function ($a, $b) {
            return $a['_rn'] <=> $b['_rn'];
        });
        foreach ($equipos as &$eq) {
            unset($eq['_rn']);
        }
        unset($eq);

        return array_values($equipos);
    }

    /**
     * Una única consulta: CTE + ROW_NUMBER() sobre agregados de partiresul (JG, efectividad, PF).
     */
    private function sqlClasificacionEquiposJugadoresPartiresul(): string
    {
        $r1 = InscritosHelper::sqlExprColumnaNumerica('pr.resultado1');
        $r2 = InscritosHelper::sqlExprColumnaNumerica('pr.resultado2');
        $sn = InscritosHelper::sqlExprColumnaNumerica('pr.sancion');
        $reg = PartiresulEstatusSql::whereRegistradoUno('pr');
        $ff = PartiresulEstatusSql::whereFfCero('pr');
        $sumEf = InscritosHelper::sqlExprColumnaNumerica('pr.efectividad');
        $sumR1 = InscritosHelper::sqlExprColumnaNumerica('pr.resultado1');
        $br1 = InscritosHelper::sqlExprColumnaNumerica('pr.resultado1');
        $br2 = InscritosHelper::sqlExprColumnaNumerica('pr.resultado2');

        $winNormal = "pr.mesa > 0 AND {$reg} AND {$ff} AND ((({$sn}) = 0 AND ({$r1}) > ({$r2})) OR (({$sn}) > 0 AND (({$r1}) - ({$sn})) > ({$r2})))";
        $winBye = "pr.mesa = 0 AND {$reg} AND (({$br1}) > ({$br2}))";
        $ganoFila = "pr.id IS NOT NULL AND (({$winNormal}) OR ({$winBye}))";

        return "
WITH eu_base AS (
  SELECT e.id AS id_equipo, e.nombre_equipo AS nombre, i.id_usuario
  FROM equipos e
  INNER JOIN inscritos i ON i.torneo_id = e.id_torneo
    AND i.codigo_equipo = e.codigo_equipo
    AND i.estatus != 4
  WHERE e.id_torneo = ? AND e.estatus = 0
    AND e.codigo_equipo IS NOT NULL AND e.codigo_equipo != ''
),
jugador_agg AS (
  SELECT
    eu.id_equipo,
    eu.id_usuario,
    COALESCE(SUM(CASE WHEN {$ganoFila} THEN 1 ELSE 0 END), 0) AS jg,
    COALESCE(SUM(CASE WHEN pr.id IS NOT NULL AND {$reg} THEN {$sumEf} ELSE 0 END), 0) AS ef,
    COALESCE(SUM(CASE WHEN pr.id IS NOT NULL AND {$reg} THEN {$sumR1} ELSE 0 END), 0) AS pf
  FROM eu_base eu
  LEFT JOIN partiresul pr ON pr.id_usuario = eu.id_usuario
    AND pr.id_torneo = ?
    AND pr.partida <= ?
  GROUP BY eu.id_equipo, eu.id_usuario
),
jugador_ranked AS (
  SELECT
    ja.id_equipo,
    ja.id_usuario,
    u.nombre AS nombre_usuario,
    ROW_NUMBER() OVER (
      PARTITION BY ja.id_equipo
      ORDER BY ja.jg DESC, ja.ef DESC, ja.pf DESC, ja.id_usuario ASC
    ) AS posicion_equipo
  FROM jugador_agg ja
  INNER JOIN usuarios u ON u.id = ja.id_usuario
),
equipo_agg AS (
  SELECT
    id_equipo,
    SUM(jg) AS jg_eq,
    SUM(ef) AS ef_eq,
    SUM(pf) AS pf_eq
  FROM jugador_agg
  GROUP BY id_equipo
),
equipo_ranked AS (
  SELECT
    id_equipo,
    ROW_NUMBER() OVER (
      ORDER BY jg_eq DESC, ef_eq DESC, pf_eq DESC, id_equipo ASC
    ) AS rn_equipo
  FROM equipo_agg
)
SELECT
  jr.id_equipo,
  e.nombre_equipo AS nombre,
  e.id_club AS id_asociacion,
  jr.id_usuario,
  jr.nombre_usuario,
  jr.posicion_equipo,
  er.rn_equipo
FROM jugador_ranked jr
INNER JOIN equipo_ranked er ON er.id_equipo = jr.id_equipo
INNER JOIN equipos e ON e.id = jr.id_equipo
WHERE jr.posicion_equipo <= 4
ORDER BY er.rn_equipo ASC, jr.posicion_equipo ASC
";
    }

    /**
     * Usuario que registra la asignación (misma lógica que MesaRepository / legacy).
     */
    private function resolveRegistradoPorUsuarioId(): int
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $admin = $_SESSION['admin_user'] ?? null;
            if (is_array($admin) && !empty($admin['id'])) {
                return max(1, (int) $admin['id']);
            }
            $user = $_SESSION['user'] ?? null;
            if (is_array($user) && !empty($user['id'])) {
                return max(1, (int) $user['id']);
            }
        }
        if (class_exists('Auth', false) && method_exists('Auth', 'id')) {
            $id = (int) Auth::id();
            return $id > 0 ? $id : 1;
        }
        return 1;
    }

    /**
     * Esquema estándar partiresul (sin id_equipo / fecha_registro; igual que MesaRepositoryPersistTrait).
     */
    private function guardarAsignacionRonda($torneo_id, $ronda, $mesas)
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("DELETE FROM partiresul WHERE id_torneo = ? AND partida = ?");
            $stmt->execute([$torneo_id, $ronda]);

            $registradoPor = $this->resolveRegistradoPorUsuarioId();
            $sql = "INSERT INTO partiresul
                    (id_torneo, id_usuario, partida, mesa, secuencia, fecha_partida, registrado, registrado_por,
                     resultado1, resultado2, efectividad, ff)
                    VALUES (?, ?, ?, ?, ?, NOW(), 0, ?, 0, 0, 0, 0)";
            $stmt = $this->pdo->prepare($sql);

            foreach ($mesas as $indexMesa => $jugadores) {
                $numMesa = $indexMesa + 1;
                foreach ($jugadores as $indexJugador => $j) {
                    $secuencia = $indexJugador + 1;
                    $stmt->execute([
                        $torneo_id,
                        (int) ($j['id_usuario'] ?? 0),
                        $ronda,
                        $numMesa,
                        $secuencia,
                        $registradoPor,
                    ]);
                }
            }
            $this->pdo->commit();
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function obtenerUltimaRonda($torneoId)
    {
        $sql = "SELECT MAX(partida) as ultima_ronda FROM partiresul WHERE id_torneo = ?";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneoId]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($result['ultima_ronda'] ?? 0);
    }

    /**
     * Próxima ronda a generar (misma firma que otros servicios de mesa).
     */
    public function obtenerProximaRonda($torneoId)
    {
        return $this->obtenerUltimaRonda($torneoId) + 1;
    }

    /**
     * Todas las mesas de juego (mesa &gt; 0) tienen resultados registrados.
     * Misma lógica que {@see MesaAsignacionService::todasLasMesasCompletas} (registrado VARCHAR-safe).
     */
    public function todasLasMesasCompletas($torneoId, $ronda)
    {
        $noReg = PartiresulEstatusSql::whereRegistradoNoCompleto();
        $sql = "SELECT COUNT(DISTINCT mesa) as mesas_incompletas
                FROM partiresul
                WHERE id_torneo = ? AND partida = ? AND mesa > 0
                AND {$noReg}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$torneoId, $ronda]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return (int) ($result['mesas_incompletas'] ?? 0) === 0;
    }

    /**
     * Mesas sin registrar (misma consulta que {@see RoundManagerHandler::contarMesasIncompletas}).
     */
    public function contarMesasIncompletas($torneoId, $ronda)
    {
        return PartiresulEstatusSql::contarMesasIncompletas($this->pdo, (int) $torneoId, (int) $ronda);
    }
}