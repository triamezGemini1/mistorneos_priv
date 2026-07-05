<?php

trait MesaAsignacionQueueTrait
{
    /**
     * Asigna mesas para rondas intermedias (3+):
     * 1. Mejor clasificado libre elige compañero (recorre ranking hasta uno sin historial).
     * 2. Siguiente libre elige compañero con la misma regla.
     * 3. Solo repite compañero si no existe alternativa en todo el torneo/ronda.
     */
    private function asignarMesasRondaIntermedia($jugadores, $matrizCompañeros, $matrizEnfrentamientos)
    {
        $disponibles = array_values($jugadores);
        $mesas = $this->construirMesasConBacktracking($disponibles, $matrizCompañeros, false);

        if ($mesas === null) {
            $mesas = $this->construirMesasConBacktracking($disponibles, $matrizCompañeros, true);
        }

        if ($mesas === null) {
            $mesas = [];
        }

        $mesas = $this->limpiarMesasDuplicados($mesas);

        return $this->resolverConflictosUltimasMesas($mesas, $jugadores, $matrizCompañeros);
    }

    /**
     * Backtracking: forma mesas [j1,c1,j2,c2] sin repetir compañeros salvo $permitirRepeticion.
     *
     * @param list<array<string, mixed>> $disponibles
     * @return list<list<array<string, mixed>>>|null
     */
    private function construirMesasConBacktracking(array $disponibles, array $matrizCompañeros, bool $permitirRepeticion): ?array
    {
        $n = count($disponibles);
        if ($n === 0) {
            return [];
        }
        if ($n % self::JUGADORES_POR_MESA !== 0) {
            return null;
        }

        $asignados = array_fill(0, $n, false);
        $mesas = [];

        if ($this->backtrackFormarMesas($disponibles, $asignados, $mesas, $matrizCompañeros, $permitirRepeticion)) {
            return $mesas;
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $disponibles
     * @param list<bool> $asignados
     * @param list<list<array<string, mixed>>> $mesas
     */
    private function backtrackFormarMesas(
        array $disponibles,
        array &$asignados,
        array &$mesas,
        array $matrizCompañeros,
        bool $permitirRepeticion
    ): bool {
        $i1 = $this->indicePrimerJugadorLibre($disponibles, $asignados, 0);
        if ($i1 === null) {
            return true;
        }

        $id1 = (int) ($disponibles[$i1]['id_usuario'] ?? 0);

        foreach ($this->indicesCandidatosCompañero($id1, $disponibles, $asignados, $matrizCompañeros, $permitirRepeticion, $i1 + 1) as $iC1) {
            $asignados[$i1] = true;
            $asignados[$iC1] = true;

            $i2 = $this->indicePrimerJugadorLibre($disponibles, $asignados, $i1 + 1);
            if ($i2 === null) {
                $asignados[$i1] = false;
                $asignados[$iC1] = false;
                continue;
            }

            $id2 = (int) ($disponibles[$i2]['id_usuario'] ?? 0);

            foreach ($this->indicesCandidatosCompañero($id2, $disponibles, $asignados, $matrizCompañeros, $permitirRepeticion, $i2 + 1) as $iC2) {
                $asignados[$i2] = true;
                $asignados[$iC2] = true;

                $mesas[] = [
                    $disponibles[$i1],
                    $disponibles[$iC1],
                    $disponibles[$i2],
                    $disponibles[$iC2],
                ];

                if ($this->backtrackFormarMesas($disponibles, $asignados, $mesas, $matrizCompañeros, $permitirRepeticion)) {
                    return true;
                }

                array_pop($mesas);
                $asignados[$i2] = false;
                $asignados[$iC2] = false;
            }

            $asignados[$i1] = false;
            $asignados[$iC1] = false;
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $disponibles
     * @param list<bool> $asignados
     * @return list<int>
     */
    private function indicesCandidatosCompañero(
        int $idJugador,
        array $disponibles,
        array $asignados,
        array $matrizCompañeros,
        bool $permitirRepeticion,
        int $desdeIndice = 0
    ): array {
        $sinHistorial = [];
        $conHistorial = [];

        for ($i = max(0, $desdeIndice); $i < count($disponibles); $i++) {
            if ($asignados[$i]) {
                continue;
            }
            $idC = (int) ($disponibles[$i]['id_usuario'] ?? 0);
            if ($idC <= 0 || $idC === $idJugador) {
                continue;
            }
            if ($this->yaFueronCompañeros($idJugador, $idC, $matrizCompañeros)) {
                $conHistorial[] = $i;
            } else {
                $sinHistorial[] = $i;
            }
        }

        if ($sinHistorial !== []) {
            return $sinHistorial;
        }

        return $permitirRepeticion ? $conHistorial : [];
    }

    /**
     * @param list<array<string, mixed>> $disponibles
     * @param list<bool> $asignados
     */
    private function indicePrimerJugadorLibre(array $disponibles, array $asignados, int $desde): ?int
    {
        for ($i = max(0, $desde); $i < count($disponibles); $i++) {
            if (empty($asignados[$i])) {
                return $i;
            }
        }

        return null;
    }

    private function buscarCompañero($jugador, $disponibles, $asignados, $matrizCompañeros, $inicioDesde = 0)
    {
        $idJugador = (int) ($jugador['id_usuario'] ?? 0);
        if ($idJugador <= 0) {
            return null;
        }

        for ($i = max(0, (int) $inicioDesde); $i < count($disponibles); $i++) {
            $candidato = $disponibles[$i];
            if (in_array($candidato['id_usuario'], $asignados, true)) {
                continue;
            }
            $idC = (int) ($candidato['id_usuario'] ?? 0);
            if ($idC > 0 && ! $this->yaFueronCompañeros($idJugador, $idC, $matrizCompañeros)) {
                return $candidato;
            }
        }

        return null;
    }

    /**
     * Compañero con historial solo si no existe ningún candidato libre sin historial.
     *
     * @param list<array<string, mixed>> $disponibles
     * @param list<int|string> $asignados
     */
    private function buscarCompañeroUltimoRecurso($jugador, $disponibles, $asignados, $matrizCompañeros)
    {
        $preferido = $this->buscarCompañero($jugador, $disponibles, $asignados, $matrizCompañeros, 0);
        if ($preferido !== null) {
            return $preferido;
        }

        $idJugador = (int) ($jugador['id_usuario'] ?? 0);
        for ($i = 0; $i < count($disponibles); $i++) {
            $candidato = $disponibles[$i];
            if (in_array($candidato['id_usuario'], $asignados, true)) {
                continue;
            }
            $idC = (int) ($candidato['id_usuario'] ?? 0);
            if ($idC > 0 && $idC !== $idJugador) {
                return $candidato;
            }
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $disponibles
     * @param list<int|string> $asignados
     */
    private function obtenerSiguienteDisponible($disponibles, $asignados, $inicioDesde = 0)
    {
        for ($i = $inicioDesde; $i < count($disponibles); $i++) {
            if (! in_array($disponibles[$i]['id_usuario'], $asignados, true)) {
                return $disponibles[$i];
            }
        }

        return null;
    }

    /**
     * Limpia mesas eliminando duplicados y redistribuyendo jugadores de mesas inválidas
     */
    private function limpiarMesasDuplicados($mesas)
    {
        $mesasLimpias = [];
        $idsAsignados = [];
        $jugadoresMesasInvalidas = [];

        foreach ($mesas as $mesa) {
            $mesaLimpia = [];
            $idsEnMesa = [];

            foreach ($mesa as $jugador) {
                $idUsuario = $jugador['id_usuario'];

                if (in_array($idUsuario, $idsAsignados, true)) {
                    continue;
                }

                if (in_array($idUsuario, $idsEnMesa, true)) {
                    continue;
                }

                $mesaLimpia[] = $jugador;
                $idsEnMesa[] = $idUsuario;
                $idsAsignados[] = $idUsuario;
            }

            if (count($mesaLimpia) >= 2) {
                $mesasLimpias[] = $mesaLimpia;
            } else {
                $jugadoresMesasInvalidas = array_merge($jugadoresMesasInvalidas, $mesaLimpia);
            }
        }

        foreach ($jugadoresMesasInvalidas as $jugador) {
            $agregado = false;
            foreach ($mesasLimpias as &$mesa) {
                if (count($mesa) < self::JUGADORES_POR_MESA) {
                    $yaEnMesa = false;
                    foreach ($mesa as $m) {
                        if ($m['id_usuario'] == $jugador['id_usuario']) {
                            $yaEnMesa = true;
                            break;
                        }
                    }
                    if (! $yaEnMesa) {
                        $mesa[] = $jugador;
                        $agregado = true;
                        break;
                    }
                }
            }
            unset($mesa);
        }

        return $mesasLimpias;
    }
}
