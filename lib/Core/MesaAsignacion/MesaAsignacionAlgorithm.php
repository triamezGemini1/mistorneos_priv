<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/mn_require_mesa_repository.php';
mn_require_mesa_repository();
require_once __DIR__ . '/MesaAsignacionRoundsTrait.php';
require_once __DIR__ . '/MesaAsignacionQueueTrait.php';
require_once __DIR__ . '/MesaAsignacionConflictos1Trait.php';
require_once __DIR__ . '/MesaAsignacionConflictos2Trait.php';
require_once __DIR__ . '/MesaAsignacionClubInterclubTrait.php';
require_once __DIR__ . '/MesaAsignacionLimiteClubMesaTrait.php';
require_once __DIR__ . '/MesaAsignacionReglasTrait.php';
require_once __DIR__ . '/MesaAsignacionByeTrait.php';

/**
 * Algoritmo de asignación de jugadores a mesas (sin HTML; persistencia vía MesaRepository).
 */
class MesaAsignacionAlgorithm
{
    use MesaAsignacionRoundsTrait;
    use MesaAsignacionQueueTrait;
    use MesaAsignacionConflictos1Trait;
    use MesaAsignacionConflictos2Trait;
    use MesaAsignacionClubInterclubTrait;
    use MesaAsignacionLimiteClubMesaTrait;
    use MesaAsignacionReglasTrait;
    use MesaAsignacionByeTrait;

    public const JUGADORES_POR_MESA = 4;

    protected MesaRepository $repo;

    /** Id del admin que genera la ronda (prioridad sobre sesión en partiresul.registrado_por). */
    private ?int $registradoPorUsuarioId = null;

    /**
     * Ronda 2: matriz de parejas ganadoras (solo esas cuentan como ex-parejas rivales prohibidas).
     *
     * @var array<int, array<int, true>>|null
     */
    private ?array $matrizExParejasRivalesR2 = null;

    public function __construct(MesaRepository $repo)
    {
        $this->repo = $repo;
    }

    public function setRegistradoPorUsuarioId(?int $id): void
    {
        $this->registradoPorUsuarioId = ($id !== null && $id > 0) ? $id : null;
    }

    /**
     * @return array<int, array<int, true>>
     */
    private function obtenerMatrizCompañerosParaRonda(int $torneoId, int $hastaRonda): array
    {
        $matriz = $this->repo->obtenerMatrizCompañerosDesdeHistorial($torneoId, $hastaRonda);
        if ($matriz !== []) {
            return $matriz;
        }
        $parejas = $this->repo->obtenerParejasRondasAnteriores($torneoId, $hastaRonda);

        return MesaAsignacionMatriz::crearMatrizCompañeros($parejas);
    }

    /**
     * Parejas ganadoras (ambos integrantes ganaron la mesa) hasta una ronda inclusive.
     *
     * @return array<int, array<int, true>>
     */
    private function obtenerMatrizParejasGanadorasHastaRonda(int $torneoId, int $hastaRonda): array
    {
        return MesaAsignacionMatriz::crearMatrizCompañeros(
            $this->repo->obtenerParejasGanadorasHastaRonda($torneoId, $hastaRonda)
        );
    }

    /**
     * @param array<int, array<int, true>> $matrizCompañeros
     * @return array<int, array<int, true>>
     */
    protected function matrizExParejasParaRivales(array $matrizCompañeros): array
    {
        return $this->matrizExParejasRivalesR2 ?? $matrizCompañeros;
    }

    protected function activarMatrizExParejasGanadorasR2(int $torneoId): void
    {
        $this->matrizExParejasRivalesR2 = $this->obtenerMatrizParejasGanadorasHastaRonda($torneoId, 1);
    }

    protected function limpiarMatrizExParejasGanadorasR2(): void
    {
        $this->matrizExParejasRivalesR2 = null;
    }
}
