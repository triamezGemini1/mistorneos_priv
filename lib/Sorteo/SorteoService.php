<?php

declare(strict_types=1);

require_once __DIR__ . '/../InscritosHelper.php';
require_once __DIR__ . '/../app_helpers.php';

/**
 * Servicio de premiaciones / sorteos por torneo.
 */
final class SorteoService
{
    public const ESTATUS_INACTIVO = 0;
    public const ESTATUS_ACTIVO = 1;
    public const ESTATUS_CERRADO = 2;

    private static bool $schemaChecked = false;

    public static function ensureSchema(PDO $pdo): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        $sqlFile = dirname(__DIR__, 2) . '/sql/create_sorteos_module.sql';
        if (! is_readable($sqlFile)) {
            return;
        }

        $raw = (string) file_get_contents($sqlFile);
        // Quitar comentarios de línea (-- ...) para no omitir CREATE TABLE tras cabecera del .sql
        $raw = preg_replace('/^\s*--[^\n]*\n/m', '', $raw) ?? $raw;
        foreach (preg_split('/;\s*\n/', $raw) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') {
                continue;
            }
            try {
                $pdo->exec($stmt);
            } catch (Throwable $e) {
                error_log('SorteoService::ensureSchema: ' . $e->getMessage());
                throw $e;
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listarSorteosPorTorneo(PDO $pdo, int $torneoId): array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare(
            'SELECT s.*,
                    (SELECT COUNT(*) FROM sorteo_premios p WHERE p.sorteo_id = s.id) AS total_premios,
                    (SELECT COUNT(*) FROM sorteo_ganadores g
                        INNER JOIN sorteo_premios p ON p.id = g.id_premio
                     WHERE p.sorteo_id = s.id) AS total_ganadores
             FROM sorteos s
             WHERE s.id_torneo = ?
             ORDER BY s.id DESC'
        );
        $st->execute([$torneoId]);

        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function obtenerSorteo(PDO $pdo, int $sorteoId, int $torneoId): ?array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare('SELECT * FROM sorteos WHERE id = ? AND id_torneo = ? LIMIT 1');
        $st->execute([$sorteoId, $torneoId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public static function crearSorteo(PDO $pdo, int $torneoId): int
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare('INSERT INTO sorteos (id_torneo, estatus) VALUES (?, ?)');
        $st->execute([$torneoId, self::ESTATUS_ACTIVO]);

        return (int) $pdo->lastInsertId();
    }

    public static function cambiarEstatusSorteo(PDO $pdo, int $sorteoId, int $torneoId, int $estatus): bool
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare('UPDATE sorteos SET estatus = ? WHERE id = ? AND id_torneo = ?');

        return $st->execute([$estatus, $sorteoId, $torneoId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listarPremios(PDO $pdo, int $sorteoId): array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare(
            "SELECT p.*,
                    g.id AS ganador_id,
                    g.usuario_id AS ganador_usuario_id,
                    g.entregado AS ganador_entregado,
                    g.imagen AS ganador_imagen,
                    u.nombre AS ganador_nombre,
                    u.photo_path AS ganador_photo
             FROM sorteo_premios p
             LEFT JOIN sorteo_ganadores g ON g.id_premio = p.id
             LEFT JOIN usuarios u ON u.id = g.usuario_id
             WHERE p.sorteo_id = ?
             ORDER BY p.orden ASC, p.id ASC"
        );
        $st->execute([$sorteoId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['ganador_codigo'] = ! empty($r['ganador_usuario_id']) ? (int) $r['ganador_usuario_id'] : null;
        }
        unset($r);

        return $rows;
    }

    public static function guardarPremio(
        PDO $pdo,
        int $sorteoId,
        string $descripcion,
        ?string $imagenPath = null,
        ?int $premioId = null
    ): int {
        self::ensureSchema($pdo);
        $descripcion = trim($descripcion);
        if ($descripcion === '') {
            throw new InvalidArgumentException('Indique la descripción del premio.');
        }

        if ($premioId !== null && $premioId > 0) {
            if ($imagenPath !== null) {
                $st = $pdo->prepare('UPDATE sorteo_premios SET descripcion = ?, imagen = ? WHERE id = ? AND sorteo_id = ?');
                $st->execute([$descripcion, $imagenPath, $premioId, $sorteoId]);
            } else {
                $st = $pdo->prepare('UPDATE sorteo_premios SET descripcion = ? WHERE id = ? AND sorteo_id = ?');
                $st->execute([$descripcion, $premioId, $sorteoId]);
            }

            return $premioId;
        }

        $stOrd = $pdo->prepare('SELECT COALESCE(MAX(orden), 0) + 1 FROM sorteo_premios WHERE sorteo_id = ?');
        $stOrd->execute([$sorteoId]);
        $orden = (int) $stOrd->fetchColumn();

        $st = $pdo->prepare('INSERT INTO sorteo_premios (sorteo_id, descripcion, imagen, orden) VALUES (?, ?, ?, ?)');
        $st->execute([$sorteoId, $descripcion, $imagenPath, $orden]);

        return (int) $pdo->lastInsertId();
    }

    public static function eliminarPremio(PDO $pdo, int $premioId, int $sorteoId): bool
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare('DELETE FROM sorteo_premios WHERE id = ? AND sorteo_id = ?');

        return $st->execute([$premioId, $sorteoId]);
    }

    /**
     * Participantes elegibles: inscritos al torneo (no retirados), sin premio previo en el torneo.
     *
     * @return list<array{id_usuario:int, nombre:string, photo_url:?string, club_nombre:?string}>
     */
    public static function participantesElegibles(PDO $pdo, int $torneoId, int $sorteoId = 0): array
    {
        self::ensureSchema($pdo);
        $wInscrito = InscritosHelper::sqlWhereElegibleParaMesaConAlias('i');

        $sql = "
            SELECT i.id_usuario,
                   COALESCE(NULLIF(TRIM(u.nombre), ''), u.username, CONCAT('Jugador #', i.id_usuario)) AS nombre,
                   u.photo_path,
                   c.nombre AS club_nombre
            FROM inscritos i
            INNER JOIN usuarios u ON u.id = i.id_usuario
            LEFT JOIN clubes c ON c.id = COALESCE(NULLIF(i.id_club, 0), NULLIF(u.club_id, 0))
            WHERE i.torneo_id = ?
              AND {$wInscrito}
              AND i.id_usuario NOT IN (
                  SELECT g.usuario_id
                  FROM sorteo_ganadores g
                  INNER JOIN sorteo_premios p ON p.id = g.id_premio
                  INNER JOIN sorteos s ON s.id = p.sorteo_id
                  WHERE s.id_torneo = ?
              )
            ORDER BY i.id_usuario ASC
        ";
        $st = $pdo->prepare($sql);
        $st->execute([$torneoId, $torneoId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($rows as &$row) {
            $row['id_usuario'] = (int) $row['id_usuario'];
            $row['photo_url'] = self::photoUrl($row['photo_path'] ?? null);
            unset($row['photo_path']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Premios del torneo que aún no tienen ganador asignado.
     *
     * @return list<array{id:int, descripcion:string, imagen_url:?string, sorteo_id:int}>
     */
    public static function listarPremiosPendientesTorneo(PDO $pdo, int $torneoId): array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare(
            'SELECT p.id, p.descripcion, p.imagen, p.sorteo_id
             FROM sorteo_premios p
             INNER JOIN sorteos s ON s.id = p.sorteo_id
             LEFT JOIN sorteo_ganadores g ON g.id_premio = p.id
             WHERE s.id_torneo = ?
               AND s.estatus <> ?
               AND g.id IS NULL
             ORDER BY s.id ASC, p.orden ASC, p.id ASC'
        );
        $st->execute([$torneoId, self::ESTATUS_CERRADO]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id'] = (int) ($r['id'] ?? 0);
            $r['sorteo_id'] = (int) ($r['sorteo_id'] ?? 0);
            $r['imagen_url'] = self::photoUrl($r['imagen'] ?? null);
            unset($r['imagen']);
        }
        unset($r);

        return $rows;
    }

    /**
     * Total de premios configurados en sorteos no cerrados del torneo.
     */
    public static function contarPremiosTorneo(PDO $pdo, int $torneoId): int
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare(
            'SELECT COUNT(*)
             FROM sorteo_premios p
             INNER JOIN sorteos s ON s.id = p.sorteo_id
             WHERE s.id_torneo = ?
               AND s.estatus <> ?'
        );
        $st->execute([$torneoId, self::ESTATUS_CERRADO]);

        return (int) $st->fetchColumn();
    }

    /**
     * Estado del acceso a la ruleta desde el panel del torneo.
     *
     * @return array{premios_pendientes:int, premios_total:int, ruleta_activa:bool, ruleta_mensaje:string}
     */
    public static function estadoAccesoRuleta(PDO $pdo, int $torneoId): array
    {
        self::ensureSchema($pdo);
        $pendientes = self::listarPremiosPendientesTorneo($pdo, $torneoId);
        $nPendientes = count($pendientes);
        $nTotal = self::contarPremiosTorneo($pdo, $torneoId);

        if ($nPendientes > 0) {
            $mensaje = $nPendientes === 1
                ? '1 premio pendiente por rifar'
                : $nPendientes . ' premios pendientes por rifar';

            return [
                'premios_pendientes' => $nPendientes,
                'premios_total' => $nTotal,
                'ruleta_activa' => true,
                'ruleta_mensaje' => $mensaje,
            ];
        }

        if ($nTotal === 0) {
            return [
                'premios_pendientes' => 0,
                'premios_total' => 0,
                'ruleta_activa' => true,
                'ruleta_mensaje' => 'Configure los premios y abra la ruleta',
            ];
        }

        return [
            'premios_pendientes' => 0,
            'premios_total' => $nTotal,
            'ruleta_activa' => false,
            'ruleta_mensaje' => 'Todos los premios de este torneo ya fueron sorteados',
        ];
    }

    /**
     * @param list<array{descripcion:string}> $pendientes
     */
    public static function mensajePremiosPendientes(array $pendientes): string
    {
        if ($pendientes === []) {
            return '¡Todos los premios de este torneo han sido sorteados!';
        }

        $n = count($pendientes);
        $nombres = array_map(
            static fn (array $p): string => (string) ($p['descripcion'] ?? 'Premio'),
            $pendientes
        );

        return 'Quedan ' . $n . ' premio' . ($n === 1 ? '' : 's') . ' por sortear en este torneo: '
            . implode(' · ', $nombres);
    }

    /**
     * @return array{premios_pendientes:list<array>, premios_pendientes_total:int, premios_pendientes_mensaje:string, elegibles_restantes:int}
     */
    public static function resumenEstadoTorneo(PDO $pdo, int $torneoId, int $sorteoId): array
    {
        $pendientes = self::listarPremiosPendientesTorneo($pdo, $torneoId);
        $elegibles = self::participantesElegibles($pdo, $torneoId, $sorteoId);

        return [
            'premios_pendientes' => $pendientes,
            'premios_pendientes_total' => count($pendientes),
            'premios_pendientes_mensaje' => self::mensajePremiosPendientes($pendientes),
            'elegibles_restantes' => count($elegibles),
            'codigos_elegibles' => array_map(static fn ($p) => (int) $p['id_usuario'], $elegibles),
        ];
    }

    /**
     * Ejecuta el sorteo para un premio (server-side). Idempotente si ya hay ganador.
     *
     * @return array{ok:bool, message?:string, already?:bool, ganador?:array, premio?:array, codigos?:list<int>}
     */
    public static function ejecutarSorteo(PDO $pdo, int $torneoId, int $sorteoId, int $premioId): array
    {
        self::ensureSchema($pdo);

        $sorteo = self::obtenerSorteo($pdo, $sorteoId, $torneoId);
        if ($sorteo === null) {
            return ['ok' => false, 'message' => 'Sorteo no encontrado.'];
        }
        if ((int) ($sorteo['estatus'] ?? 0) === self::ESTATUS_CERRADO) {
            return ['ok' => false, 'message' => 'Este sorteo está cerrado.'];
        }

        $stPrem = $pdo->prepare('SELECT * FROM sorteo_premios WHERE id = ? AND sorteo_id = ? LIMIT 1');
        $stPrem->execute([$premioId, $sorteoId]);
        $premio = $stPrem->fetch(PDO::FETCH_ASSOC);
        if (! $premio) {
            return ['ok' => false, 'message' => 'Premio no encontrado.'];
        }

        $stGan = $pdo->prepare(
            'SELECT g.*, u.nombre, u.photo_path
             FROM sorteo_ganadores g
             INNER JOIN usuarios u ON u.id = g.usuario_id
             WHERE g.id_premio = ? LIMIT 1'
        );
        $stGan->execute([$premioId]);
        $existente = $stGan->fetch(PDO::FETCH_ASSOC);
        if ($existente) {
            $codigoGanador = (int) $existente['usuario_id'];
            $codigosReplay = self::codigosElegibles($pdo, $torneoId, $sorteoId);
            if (! in_array($codigoGanador, $codigosReplay, true)) {
                $codigosReplay[] = $codigoGanador;
            }
            sort($codigosReplay);

            $resumen = self::resumenEstadoTorneo($pdo, $torneoId, $sorteoId);

            return array_merge([
                'ok' => true,
                'already' => true,
                'ganador' => self::formatearGanador($existente),
                'premio' => self::formatearPremio($premio),
                'codigos' => $codigosReplay,
            ], $resumen);
        }

        $elegibles = self::participantesElegibles($pdo, $torneoId, $sorteoId);
        if ($elegibles === []) {
            return ['ok' => false, 'message' => 'No hay participantes elegibles para este premio.'];
        }

        $idx = random_int(0, count($elegibles) - 1);
        $elegido = $elegibles[$idx];

        $pdo->beginTransaction();
        try {
            $stIns = $pdo->prepare(
                'INSERT INTO sorteo_ganadores (usuario_id, id_premio, entregado) VALUES (?, ?, 0)'
            );
            $stIns->execute([(int) $elegido['id_usuario'], $premioId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            if (str_contains($e->getMessage(), 'Duplicate') || str_contains($e->getMessage(), '1062')) {
                $stGan->execute([$premioId]);
                $existente = $stGan->fetch(PDO::FETCH_ASSOC);
                if ($existente) {
                    $resumen = self::resumenEstadoTorneo($pdo, $torneoId, $sorteoId);

                    return array_merge([
                        'ok' => true,
                        'already' => true,
                        'ganador' => self::formatearGanador($existente),
                        'premio' => self::formatearPremio($premio),
                        'codigos' => self::codigosElegibles($pdo, $torneoId, $sorteoId),
                    ], $resumen);
                }
            }

            return ['ok' => false, 'message' => 'Error al registrar ganador: ' . $e->getMessage()];
        }

        $ganadorRow = [
            'usuario_id' => (int) $elegido['id_usuario'],
            'nombre' => $elegido['nombre'],
            'photo_url' => $elegido['photo_url'] ?? null,
            'club_nombre' => $elegido['club_nombre'] ?? null,
        ];

        $resumen = self::resumenEstadoTorneo($pdo, $torneoId, $sorteoId);

        return array_merge([
            'ok' => true,
            'already' => false,
            'ganador' => self::formatearGanador($ganadorRow),
            'premio' => self::formatearPremio($premio),
            'codigos' => array_map(static fn ($p) => (int) $p['id_usuario'], $elegibles),
        ], $resumen);
    }

    public static function marcarEntregado(PDO $pdo, int $ganadorId, int $sorteoId, bool $entregado): bool
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare(
            'UPDATE sorteo_ganadores g
             INNER JOIN sorteo_premios p ON p.id = g.id_premio
             SET g.entregado = ?
             WHERE g.id = ? AND p.sorteo_id = ?'
        );

        return $st->execute([$entregado ? 1 : 0, $ganadorId, $sorteoId]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function listarGanadores(PDO $pdo, int $sorteoId): array
    {
        self::ensureSchema($pdo);
        $st = $pdo->prepare(
            'SELECT g.*, p.descripcion AS premio_descripcion, p.imagen AS premio_imagen,
                    u.nombre AS ganador_nombre, u.photo_path
             FROM sorteo_ganadores g
             INNER JOIN sorteo_premios p ON p.id = g.id_premio
             INNER JOIN usuarios u ON u.id = g.usuario_id
             WHERE p.sorteo_id = ?
             ORDER BY g.created_at ASC'
        );
        $st->execute([$sorteoId]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['codigo'] = (int) $r['usuario_id'];
            $r['photo_url'] = self::photoUrl($r['photo_path'] ?? null);
            $r['premio_imagen_url'] = self::photoUrl($r['premio_imagen'] ?? null);
        }
        unset($r);

        return $rows;
    }

    public static function subirImagenPremio(array $file): string
    {
        if (! isset($file['tmp_name']) || ! is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('Seleccione una imagen válida.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Error al subir la imagen.');
        }
        if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new RuntimeException('La imagen supera 5 MB.');
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            throw new RuntimeException('Formato no permitido. Use JPG, PNG, GIF o WEBP.');
        }

        $dir = dirname(__DIR__, 2) . '/upload/sorteos_premios/';
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $name = 'premio_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (! move_uploaded_file($file['tmp_name'], $dir . $name)) {
            throw new RuntimeException('No se pudo guardar la imagen.');
        }

        return 'upload/sorteos_premios/' . $name;
    }

    /**
     * @return list<int>
     */
    private static function codigosElegibles(PDO $pdo, int $torneoId, int $sorteoId): array
    {
        return array_map(
            static fn ($p) => (int) $p['id_usuario'],
            self::participantesElegibles($pdo, $torneoId, $sorteoId)
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function formatearGanador(array $row): array
    {
        $uid = (int) ($row['usuario_id'] ?? 0);

        $photoUrl = $row['photo_url'] ?? null;
        if (! is_string($photoUrl) || $photoUrl === '') {
            $photoUrl = self::photoUrl($row['photo_path'] ?? null);
        }

        return [
            'id' => (int) ($row['id'] ?? 0),
            'usuario_id' => $uid,
            'codigo' => $uid,
            'nombre' => (string) ($row['nombre'] ?? 'Ganador'),
            'photo_url' => $photoUrl,
            'club_nombre' => $row['club_nombre'] ?? null,
            'entregado' => (int) ($row['entregado'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function formatearPremio(array $row): array
    {
        return [
            'id' => (int) ($row['id'] ?? 0),
            'descripcion' => (string) ($row['descripcion'] ?? ''),
            'imagen_url' => self::photoUrl($row['imagen'] ?? null),
        ];
    }

    private static function photoUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }
        if (! class_exists('AppHelpers', false)) {
            require_once __DIR__ . '/../app_helpers.php';
        }

        return AppHelpers::imageUrl($path);
    }
}
