<?php

/**
 * BYE (individual / modalidad 1 vía MesaAsignacionAlgorithm).
 *
 * Procedimiento (docs/PROCEDIMIENTO_BYE.md):
 * - Contar inscritos no retirados; total mod 4 → 0–3 sobrantes BYE por ronda.
 * - Sobrantes = peores clasificados; priorizar quien menos BYE lleva (máx. 2 BYE/jugador en el torneo).
 * - Quienes tuvieron BYE siguen en el ranking para mesas; los peores del resto reciben BYE.
 *
 * No aplica a torneos por equipos (modalidad 3) ni a interclub RR (sobrantes → retirado, sin mesa 0).
 * Torneos de parejas (2/4) usan MesaAsignacionParejasFijasService.
 */
trait MesaAsignacionByeTrait
{
    /** Máximo jugadores BYE por ronda (= resto de n/4). */
    private function maxJugadoresByePorRonda(): int
    {
        return 3;
    }

    /** BYE permitido: torneo individual (modalidad 1 o legacy 0). */
    private function torneoUsaByeIndividual(int $torneoId): bool
    {
        $modalidad = $this->repo->obtenerModalidadTorneo($torneoId);

        return $modalidad === 0 || $modalidad === 1;
    }

    /**
     * @return array{0:int,1:int} [numMesas, numBye]
     */
    private function calcularMesasYBye(int $totalInscritos): array
    {
        $numMesas = (int) floor($totalInscritos / self::JUGADORES_POR_MESA);
        $numBye = $totalInscritos - ($numMesas * self::JUGADORES_POR_MESA);

        return [$numMesas, $numBye];
    }

    /**
     * Parte el ranking en jugadores de mesa y sobrantes BYE (reordenarParaLimitarBye).
     *
     * @param list<array<string, mixed>> $ranking Orden de clasificación (mejor → peor).
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    private function separarRankingMesasYBye(int $torneoId, int $numRonda, array $ranking): array
    {
        $total = count($ranking);
        [$numMesas, $numBye] = $this->calcularMesasYBye($total);
        $capMesas = $numMesas * self::JUGADORES_POR_MESA;

        if ($numBye <= 0) {
            return [array_slice($ranking, 0, $capMesas), []];
        }

        $conteoBye = $this->repo->obtenerConteoByePorJugador($torneoId, $numRonda);

        return $this->reordenarParaLimitarBye($ranking, $conteoBye, $numBye, $numMesas);
    }

    /**
     * @return array{0:list<array<string,mixed>>,1:list<array<string,mixed>>}
     */
    private function reordenarParaLimitarBye(array $ranking, array $conteoBye, int $numBye, int $numMesas): array
    {
        $maxByeHistorico = 2;
        $posicionKey = 0;
        $conClasif = [];
        foreach ($ranking as $j) {
            $id = (int) ($j['id_usuario'] ?? 0);
            $byeCount = $conteoBye[$id] ?? 0;
            $pos = (int) ($j['posicion'] ?? 0);
            if ($pos <= 0) {
                $pos = $posicionKey + 1;
            }
            $conClasif[] = ['bye_count' => $byeCount, 'posicion' => $pos, 'id_usuario' => $id, 'jugador' => $j];
            $posicionKey++;
        }
        usort($conClasif, function ($a, $b) {
            if ($a['bye_count'] !== $b['bye_count']) {
                return $a['bye_count'] - $b['bye_count'];
            }

            return $b['posicion'] - $a['posicion'];
        });

        $jugadoresBye = [];
        $poolMesa = [];
        foreach ($conClasif as $item) {
            if (count($jugadoresBye) < $numBye && (int) ($item['bye_count'] ?? 0) < $maxByeHistorico) {
                $jugadoresBye[] = $item['jugador'];
            } else {
                $poolMesa[] = $item;
            }
        }
        while (count($jugadoresBye) < $numBye && $poolMesa !== []) {
            usort($poolMesa, function ($a, $b) {
                if ($a['bye_count'] !== $b['bye_count']) {
                    return $b['bye_count'] - $a['bye_count'];
                }

                return $b['posicion'] - $a['posicion'];
            });
            $jugadoresBye[] = $poolMesa[0]['jugador'];
            array_shift($poolMesa);
        }

        $resto = array_column($poolMesa, 'jugador');
        usort($resto, function ($a, $b) {
            $pa = (int) ($a['posicion'] ?? 0);
            $pb = (int) ($b['posicion'] ?? 0);
            if ($pa !== $pb) {
                return $pa - $pb;
            }

            return ((int) ($a['id_usuario'] ?? 0)) <=> ((int) ($b['id_usuario'] ?? 0));
        });
        $totalParaMesas = $numMesas * self::JUGADORES_POR_MESA;

        return [array_slice($resto, 0, $totalParaMesas), array_slice($jugadoresBye, 0, $numBye)];
    }

    /**
     * Interclub RR: sobrantes retirados. Individual/parejas clásico: BYE en partiresul (mesa=0).
     *
     * @param list<array<string, mixed>> $jugadoresBye
     */
    private function aplicarByeRezagadosClasico(int $torneoId, int $numRonda, array $jugadoresBye): void
    {
        if ($jugadoresBye === []) {
            return;
        }
        if (! $this->torneoUsaByeIndividual($torneoId)) {
            return;
        }
        $this->repo->aplicarBye(
            $torneoId,
            $numRonda,
            $jugadoresBye,
            $this->maxJugadoresByePorRonda(),
            $this->registradoPorUsuarioId
        );
    }

    /**
     * @param list<array<string, mixed>> $jugadoresBye
     */
    private function aplicarByeORetiradoSobrantes(int $torneoId, int $numRonda, array $jugadoresBye, bool $esInterclub): void
    {
        if ($jugadoresBye === []) {
            return;
        }
        if ($esInterclub) {
            $this->marcarRezagadosSinMesaComoRetirados($torneoId, $jugadoresBye);

            return;
        }
        $this->aplicarByeRezagadosClasico($torneoId, $numRonda, $jugadoresBye);
    }
}
