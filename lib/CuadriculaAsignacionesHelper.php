<?php
/**
 * Lista completa de jugadores para la cuadrícula: todos los inscritos no retirados
 * (cualquier estatus salvo retirado, incl. pendiente y NULL), con mesa/letra desde
 * partiresul o BYE si no hay fila o mesa = 0.
 */
require_once __DIR__ . '/InscritosHelper.php';

class CuadriculaAsignacionesHelper
{
    private static function sqlWhereInscritosCuadricula(string $alias = 'i'): string
    {
        return InscritosHelper::sqlWhereElegibleParaMesaConAlias($alias);
    }

    /**
     * @param int|null $entidad_id Si > 0, filtra partiresul por entidad (desktop multi-entidad).
     * @return list<array<string, mixed>>
     */
    public static function listarPorRonda(PDO $pdo, int $torneo_id, int $ronda, ?int $entidad_id = null): array
    {
        $whereInsc = self::sqlWhereInscritosCuadricula('i');
        $entPr = '';
        $paramsPr = [$torneo_id, $ronda];
        if ($entidad_id !== null && $entidad_id > 0) {
            $entPr = ' AND pr.entidad_id = ?';
            $paramsPr[] = $entidad_id;
        }

        $sqlInsc = "SELECT
                i.id_usuario,
                COALESCE(u.numfvd, 0) AS numfvd,
                u.nombre AS nombre_completo,
                u.username
            FROM inscritos i
            INNER JOIN usuarios u ON u.id = i.id_usuario
            WHERE i.torneo_id = ? AND {$whereInsc}
            ORDER BY i.id_usuario ASC";
        $stInsc = $pdo->prepare($sqlInsc);
        $stInsc->execute([$torneo_id]);
        $inscritos = $stInsc->fetchAll(PDO::FETCH_ASSOC);

        $sqlPr = "SELECT
                pr.id_usuario,
                pr.mesa,
                pr.secuencia,
                u.id AS usuario_id_real,
                COALESCE(u.numfvd, 0) AS numfvd,
                u.nombre AS nombre_completo,
                u.username
            FROM partiresul pr
            INNER JOIN usuarios u ON (
                u.id = pr.id_usuario
                OR (
                    u.numfvd = pr.id_usuario
                    AND u.numfvd > 0
                    AND NOT EXISTS (SELECT 1 FROM usuarios u_pr_id WHERE u_pr_id.id = pr.id_usuario)
                )
            )
            WHERE pr.id_torneo = ? AND pr.partida = ?{$entPr}
            ORDER BY pr.id_usuario ASC";
        $stPr = $pdo->prepare($sqlPr);
        $stPr->execute($paramsPr);
        $filasPr = $stPr->fetchAll(PDO::FETCH_ASSOC);

        $prPorInscrito = [];
        foreach ($filasPr as $filaPr) {
            $uidReal = (int) ($filaPr['usuario_id_real'] ?? 0);
            if ($uidReal <= 0) {
                $uidReal = (int) ($filaPr['id_usuario'] ?? 0);
            }
            if ($uidReal <= 0) {
                continue;
            }
            $mesaNueva = (int) ($filaPr['mesa'] ?? 0);
            if (!isset($prPorInscrito[$uidReal])) {
                $prPorInscrito[$uidReal] = $filaPr;
                continue;
            }
            $mesaActual = (int) ($prPorInscrito[$uidReal]['mesa'] ?? 0);
            if ($mesaNueva > 0 && $mesaActual <= 0) {
                $prPorInscrito[$uidReal] = $filaPr;
            }
        }

        $resultado = [];
        $inscritosIds = [];

        foreach ($inscritos as $insc) {
            $uid = (int) ($insc['id_usuario'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $inscritosIds[$uid] = true;
            $pr = $prPorInscrito[$uid] ?? null;
            $resultado[] = self::filaCuadricula($uid, $insc, $pr);
        }

        foreach ($prPorInscrito as $uidReal => $pr) {
            if (isset($inscritosIds[$uidReal])) {
                continue;
            }
            $resultado[] = self::filaCuadricula($uidReal, $pr, $pr);
        }

        usort($resultado, static function (array $a, array $b): int {
            return ((int) $a['id_usuario']) <=> ((int) $b['id_usuario']);
        });

        return $resultado;
    }

    /**
     * @param array<string, mixed> $datosUsuario
     * @param array<string, mixed>|null $pr
     * @return array<string, mixed>
     */
    private static function filaCuadricula(int $idUsuario, array $datosUsuario, ?array $pr): array
    {
        $mesa = $pr !== null ? (int) ($pr['mesa'] ?? 0) : 0;
        $secuencia = $pr !== null ? (int) ($pr['secuencia'] ?? 0) : 0;
        if ($secuencia <= 0) {
            $secuencia = 1;
        }

        return [
            'id_usuario' => $idUsuario,
            'mesa' => $mesa,
            'secuencia' => $secuencia,
            'usuario_id_real' => $idUsuario,
            'numfvd' => (int) ($datosUsuario['numfvd'] ?? ($pr['numfvd'] ?? 0)),
            'nombre_completo' => (string) ($datosUsuario['nombre_completo'] ?? ($pr['nombre_completo'] ?? '')),
            'username' => (string) ($datosUsuario['username'] ?? ($pr['username'] ?? '')),
        ];
    }

    public static function contarInscritosNoRetirados(PDO $pdo, int $torneo_id): int
    {
        $whereInsc = self::sqlWhereInscritosCuadricula('i');
        $st = $pdo->prepare("SELECT COUNT(*) FROM inscritos i WHERE i.torneo_id = ? AND {$whereInsc}");
        $st->execute([$torneo_id]);

        return (int) $st->fetchColumn();
    }

    public static function contarTotalInscritos(PDO $pdo, int $torneo_id): int
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM inscritos WHERE torneo_id = ?');
        $st->execute([$torneo_id]);

        return (int) $st->fetchColumn();
    }

    public static function contarRetirados(PDO $pdo, int $torneo_id): int
    {
        $st = $pdo->prepare("
            SELECT COUNT(*) FROM inscritos i
            WHERE i.torneo_id = ?
              AND (CAST(i.estatus AS CHAR) IN ('4', 'retirado'))
        ");
        $st->execute([$torneo_id]);

        return (int) $st->fetchColumn();
    }

    /**
     * Inscritos excluidos de la cuadrícula (retirados).
     *
     * @return list<array<string, mixed>>
     */
    public static function listarRetiradosExcluidos(PDO $pdo, int $torneo_id, int $limite = 50): array
    {
        $limite = max(1, min(200, $limite));
        $st = $pdo->prepare("
            SELECT i.id_usuario, CAST(i.estatus AS CHAR) AS estatus_raw,
                   u.nombre AS nombre_completo, COALESCE(u.numfvd, 0) AS numfvd
            FROM inscritos i
            LEFT JOIN usuarios u ON u.id = i.id_usuario
            WHERE i.torneo_id = ?
              AND (CAST(i.estatus AS CHAR) IN ('4', 'retirado'))
            ORDER BY i.id_usuario ASC
            LIMIT {$limite}
        ");
        $st->execute([$torneo_id]);

        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
