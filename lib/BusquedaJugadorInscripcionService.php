<?php

declare(strict_types=1);

/**
 * Criterios unificados de búsqueda para inscripción (individual, equipos y parejas):
 * 1) consulta dinámica: cédula, ID, nombre, email, teléfono
 * 2) base externa de personas (PersonaDatabase), misma que search_persona.php
 * 3) no encontrado → registro manual en cliente
 */
final class BusquedaJugadorInscripcionService
{
    public const RESULTADO_USUARIO = 'usuario';

    public const RESULTADO_PERSONA_EXTERNA = 'persona_externa';

    public const RESULTADO_NO_ENCONTRADO = 'no_encontrado';

    public const RESULTADO_YA_EN_EQUIPO = 'ya_en_equipo';

    public const RESULTADO_MULTIPLE = 'multiple';

    /** Cédula/consulta no existe en tabla usuarios (formulario principal → buscador adicional). */
    public const RESULTADO_NO_EN_USUARIOS = 'no_en_usuarios';

    /** Formulario cédula: usuarios y, si no, auxiliar (sin ingreso manual en este paso). */
    public const RESULTADO_NO_EN_AUXILIAR = 'no_en_auxiliar';

    private const SQL_COLS_USUARIO = 'id, username, nacionalidad, nombre, cedula, sexo, fechnac, celular, email, club_id, entidad, role, status';

    private const SQL_CELULAR_NORM = "REPLACE(REPLACE(REPLACE(REPLACE(TRIM(COALESCE(%s,'')),'-',''),' ',''),'.','')";

    /** Solo dígitos para comparar cédulas. */
    public static function cedulaSoloDigitos(string $raw): string
    {
        return preg_replace('/\D/', '', trim($raw));
    }

    public static function normalizarNacionalidad(string $n): string
    {
        $n = strtoupper(trim($n));

        return in_array($n, ['V', 'E', 'J', 'P'], true) ? $n : 'V';
    }

    /** @return array{nacionalidad: string, digitos: string} */
    public static function separarNacCedula(string $raw): array
    {
        $t = strtoupper(trim($raw));
        if (preg_match('/^([VEJP])(\d+)$/', $t, $m)) {
            return [
                'nacionalidad' => self::normalizarNacionalidad($m[1]),
                'digitos' => $m[2],
            ];
        }

        return [
            'nacionalidad' => 'V',
            'digitos' => self::cedulaSoloDigitos($raw),
        ];
    }

    /**
     * Fila de inscritos del jugador en el torneo (si existe).
     *
     * @return array{id: int, codigo_equipo: ?string, estatus: mixed}|null
     */
    public static function inscritoTorneoPorUsuario(PDO $pdo, int $torneoId, int $idUsuario): ?array
    {
        $st = $pdo->prepare('SELECT id, codigo_equipo, estatus FROM inscritos WHERE torneo_id = ? AND id_usuario = ? LIMIT 1');
        $st->execute([$torneoId, $idUsuario]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        return $row ? [
            'id' => (int) ($row['id'] ?? 0),
            'codigo_equipo' => isset($row['codigo_equipo']) ? trim((string) $row['codigo_equipo']) : '',
            'estatus' => $row['estatus'] ?? null,
        ] : null;
    }

    /**
     * Busca en usuarios por cédula (mismas variantes que search_persona.php bloque 2 + normalizado).
     *
     * @return array<string, mixed>|null
     */
    public static function buscarUsuarioPorCedula(PDO $pdo, string $nacionalidad, string $cedulaDigitos): ?array
    {
        if ($cedulaDigitos === '') {
            return null;
        }
        $nac = self::normalizarNacionalidad($nacionalidad);
        $variantes = array_unique([
            $cedulaDigitos,
            $nac . $cedulaDigitos,
            'V' . $cedulaDigitos,
            'E' . $cedulaDigitos,
            'J' . $cedulaDigitos,
            'P' . $cedulaDigitos,
        ]);
        foreach ($variantes as $c) {
            if ($c === '') {
                continue;
            }
            $stmt = $pdo->prepare('SELECT id, username, nacionalidad, nombre, cedula, sexo, fechnac, celular, email, club_id, role, status FROM usuarios WHERE cedula = ? LIMIT 1');
            $stmt->execute([$c]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        }
        $stmt = $pdo->prepare('
            SELECT id, username, nacionalidad, nombre, cedula, sexo, fechnac, celular, email, club_id, role, status
            FROM usuarios
            WHERE REPLACE(REPLACE(REPLACE(REPLACE(TRIM(CAST(cedula AS CHAR)), \'-\', \'\'), \'.\', \'\'), \' \', \'\'), \'/\', \'\') = ?
            LIMIT 1
        ');
        $stmt->execute([$cedulaDigitos]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Búsqueda estricta: solo coincide con la nacionalidad indicada + dígitos de cédula.
     *
     * @return array<string, mixed>|null
     */
    public static function buscarUsuarioPorCedulaEstricta(PDO $pdo, string $nacionalidad, string $cedulaDigitos): ?array
    {
        if ($cedulaDigitos === '') {
            return null;
        }
        $nac = self::normalizarNacionalidad($nacionalidad);
        $cols = 'id, username, nacionalidad, nombre, cedula, sexo, fechnac, celular, email, club_id, role, status';
        $variantes = array_unique([$nac . $cedulaDigitos, $cedulaDigitos]);
        foreach ($variantes as $c) {
            if ($c === '') {
                continue;
            }
            $stmt = $pdo->prepare("SELECT {$cols} FROM usuarios WHERE cedula = ? LIMIT 1");
            $stmt->execute([$c]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && self::normalizarNacionalidad((string) ($row['nacionalidad'] ?? 'V')) === $nac) {
                return $row;
            }
        }
        $stmt = $pdo->prepare("
            SELECT {$cols}
            FROM usuarios
            WHERE REPLACE(REPLACE(REPLACE(REPLACE(TRIM(CAST(cedula AS CHAR)), '-', ''), '.', ''), ' ', ''), '/', '') = ?
              AND UPPER(TRIM(COALESCE(nacionalidad, 'V'))) = ?
            LIMIT 1
        ");
        $stmt->execute([$cedulaDigitos, $nac]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }

        $stmt = $pdo->prepare("
            SELECT {$cols}
            FROM usuarios
            WHERE REPLACE(REPLACE(REPLACE(REPLACE(TRIM(CAST(cedula AS CHAR)), '-', ''), '.', ''), ' ', ''), '/', '') = ?
              AND (TRIM(COALESCE(nacionalidad, '')) = '' OR nacionalidad IS NULL)
            LIMIT 1
        ");
        $stmt->execute([$cedulaDigitos]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Clasifica la consulta libre del operador.
     *
     * @return 'vacio'|'email'|'nombre'|'telefono'|'cedula'|'id_o_cedula_corta'
     */
    public static function clasificarConsulta(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return 'vacio';
        }
        if (str_contains($raw, '@')) {
            return 'email';
        }
        if (preg_match('/^[VEJP]/i', $raw) && preg_match('/\d/', $raw)) {
            return 'cedula';
        }
        $soloDig = preg_replace('/\D/', '', $raw);
        $rawSinEsp = preg_replace('/\s+/', '', $raw);
        $lenRaw = function_exists('mb_strlen') ? mb_strlen($raw, 'UTF-8') : strlen($raw);
        if ($soloDig !== '' && $soloDig === $rawSinEsp && strlen($soloDig) <= 6) {
            return 'id_o_cedula_corta';
        }
        if ($soloDig !== '' && $soloDig === $rawSinEsp) {
            if (strlen($soloDig) >= 10) {
                return 'telefono';
            }
            if (strlen($soloDig) >= 4) {
                return 'cedula';
            }
        }
        if ($lenRaw >= 3 && preg_match('/[a-zA-Z\x{00C0}-\x{024F}]/u', $raw)) {
            return 'nombre';
        }
        if ($soloDig !== '' && strlen($soloDig) >= 7) {
            return 'telefono';
        }

        return 'cedula';
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private static function filtroAmbitoUsuarios(PDO $pdo): array
    {
        if (! class_exists('AsociacionAdminHelper', false)) {
            require_once __DIR__ . '/AsociacionAdminHelper.php';
        }

        return AsociacionAdminHelper::filtroSqlUsuariosAsociacion($pdo, 'u');
    }

    /**
     * Busca en usuarios por cédula, nombre, email o teléfono.
     *
     * @return list<array<string, mixed>>
     */
    public static function buscarUsuariosPorConsulta(PDO $pdo, string $consulta, int $limit = 2): array
    {
        $consulta = trim($consulta);
        if ($consulta === '' || $limit <= 0) {
            return [];
        }
        [$sqlAmbito, $paramsAmbito] = self::filtroAmbitoUsuarios($pdo);
        $tipo = self::clasificarConsulta($consulta);
        $lim = (int) $limit;
        $cols = self::SQL_COLS_USUARIO;

        try {
            if ($tipo === 'email') {
                $email = strtolower($consulta);
                $like = '%' . addcslashes($email, '%_\\') . '%';
                $stmt = $pdo->prepare("
                    SELECT {$cols} FROM usuarios u
                    WHERE LOWER(TRIM(COALESCE(u.email, ''))) = ?
                       OR LOWER(TRIM(COALESCE(u.email, ''))) LIKE ?
                    {$sqlAmbito}
                    LIMIT {$lim}
                ");
                $stmt->execute(array_merge([$email, $like], $paramsAmbito));

                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            if ($tipo === 'nombre') {
                $like = '%' . addcslashes($consulta, '%_\\') . '%';
                $stmt = $pdo->prepare("
                    SELECT {$cols} FROM usuarios u
                    WHERE (u.nombre LIKE ? OR u.username LIKE ?)
                    {$sqlAmbito}
                    LIMIT {$lim}
                ");
                $stmt->execute(array_merge([$like, $like], $paramsAmbito));

                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            if ($tipo === 'telefono') {
                $dig = preg_replace('/\D/', '', $consulta);
                if ($dig === '') {
                    return [];
                }
                $celNorm = sprintf(self::SQL_CELULAR_NORM, 'u.celular');
                $like = '%' . $dig . '%';
                $stmt = $pdo->prepare("
                    SELECT {$cols} FROM usuarios u
                    WHERE ({$celNorm} LIKE ? OR {$celNorm} = ?)
                    {$sqlAmbito}
                    LIMIT {$lim}
                ");
                $stmt->execute(array_merge([$like, $dig], $paramsAmbito));

                return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
            if ($tipo === 'id_o_cedula_corta') {
                $id = (int) preg_replace('/\D/', '', $consulta);
                if ($id <= 0) {
                    return [];
                }
                $stmt = $pdo->prepare("SELECT {$cols} FROM usuarios u WHERE u.id = ? {$sqlAmbito} LIMIT 1");
                $stmt->execute(array_merge([$id], $paramsAmbito));
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                return $row ? [$row] : [];
            }
        } catch (Throwable $e) {
            error_log('BusquedaJugadorInscripcionService::buscarUsuariosPorConsulta: ' . $e->getMessage());

            return [];
        }

        return [];
    }

    public static function buscarUsuarioPorId(PDO $pdo, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT ' . self::SQL_COLS_USUARIO . ' FROM usuarios WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * @return array{success: bool, resultado: string, message?: string, jugador?: array<string, mixed>|null}
     */
    private static function respuestaEquipoDesdeUsuario(PDO $pdo, int $torneoId, array $u): array
    {
        $uid = (int) ($u['id'] ?? 0);
        $ins = self::inscritoTorneoPorUsuario($pdo, $torneoId, $uid);
        $codigo = $ins['codigo_equipo'] ?? '';
        $stClub = null;
        if (! empty($u['club_id'])) {
            $st = $pdo->prepare('SELECT nombre FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([(int) $u['club_id']]);
            $stClub = ['nombre' => $st->fetchColumn()];
        }
        $jugador = self::mapearJugadorEquipoDesdeUsuario($pdo, $u, $ins, $stClub);
        if ($codigo !== '') {
            return [
                'success' => false,
                'resultado' => self::RESULTADO_YA_EN_EQUIPO,
                'message' => 'Este jugador ya está asignado (código: ' . $codigo . ')',
                'jugador' => $jugador,
            ];
        }

        return [
            'success' => true,
            'resultado' => self::RESULTADO_USUARIO,
            'jugador' => $jugador,
        ];
    }

    /**
     * Formulario principal: solo usuarios registrados (sin auxiliar ni manual).
     *
     * @return array{success: bool, resultado: string, message?: string, jugador?: array<string, mixed>|null}
     */
    public static function buscarSoloUsuarioRegistrado(PDO $pdo, int $torneoId, string $consulta, string $nacionalidad = 'V'): array
    {
        $consulta = trim($consulta);
        if ($consulta === '' || $torneoId <= 0) {
            return ['success' => false, 'resultado' => 'error', 'message' => 'Consulta y torneo_id son requeridos'];
        }

        $tipo = self::clasificarConsulta($consulta);
        if ($tipo === 'id_o_cedula_corta') {
            $id = (int) preg_replace('/\D/', '', $consulta);
            $u = self::buscarUsuarioPorId($pdo, $id);
            if ($u !== null) {
                return self::respuestaEquipoDesdeUsuario($pdo, $torneoId, $u);
            }
        }

        if (in_array($tipo, ['email', 'nombre', 'telefono'], true)) {
            $rows = self::buscarUsuariosPorConsulta($pdo, $consulta, 2);
            if (count($rows) === 0) {
                return [
                    'success' => true,
                    'resultado' => self::RESULTADO_NO_EN_USUARIOS,
                    'message' => 'No consta como usuario registrado. Use el buscador adicional (nacionalidad + cédula).',
                    'jugador' => null,
                ];
            }
            if (count($rows) > 1) {
                return [
                    'success' => false,
                    'resultado' => self::RESULTADO_MULTIPLE,
                    'message' => 'Hay varios jugadores con ese criterio. Use cédula o ID de usuario.',
                    'jugador' => null,
                ];
            }

            return self::respuestaEquipoDesdeUsuario($pdo, $torneoId, $rows[0]);
        }

        $dig = self::cedulaSoloDigitos($consulta);
        if ($dig === '') {
            return ['success' => false, 'resultado' => 'error', 'message' => 'Cédula inválida'];
        }

        $u = self::buscarUsuarioPorCedula($pdo, self::normalizarNacionalidad($nacionalidad), $dig);
        if ($u !== null) {
            return self::respuestaEquipoDesdeUsuario($pdo, $torneoId, $u);
        }

        return [
            'success' => true,
            'resultado' => self::RESULTADO_NO_EN_USUARIOS,
            'message' => 'No consta como usuario registrado. Use el buscador adicional (nacionalidad + cédula).',
            'jugador' => null,
        ];
    }

    /**
     * Textbox cédula del formulario: usuarios → auxiliar (sin manual).
     *
     * @return array{success: bool, resultado: string, message?: string, jugador?: array<string, mixed>|null}
     */
    public static function buscarUsuarioYAuxiliarPorCedula(PDO $pdo, int $torneoId, string $cedulaRaw, string $nacionalidad = 'V'): array
    {
        $dig = self::cedulaSoloDigitos($cedulaRaw);
        if ($dig === '') {
            return ['success' => false, 'resultado' => 'error', 'message' => 'Cédula inválida'];
        }
        $nac = self::normalizarNacionalidad($nacionalidad);

        $u = self::buscarUsuarioPorCedulaEstricta($pdo, $nac, $dig);
        if ($u === null) {
            $uFlex = self::buscarUsuarioPorCedula($pdo, $nac, $dig);
            if ($uFlex !== null) {
                $uNac = self::normalizarNacionalidad((string) ($uFlex['nacionalidad'] ?? 'V'));
                $nacFlex = trim((string) ($uFlex['nacionalidad'] ?? ''));
                if ($uNac === $nac || $nacFlex === '') {
                    $u = $uFlex;
                }
            }
        }
        if ($u !== null) {
            return self::respuestaEquipoDesdeUsuario($pdo, $torneoId, $u);
        }

        $ext = self::buscarPersonaExternaPorCedula($nac, $dig);
        if ($ext !== null) {
            $p = $ext['persona'];
            $jugador = self::mapearJugadorDesdePersonaExterna($p, $dig, $nac);

            return [
                'success' => true,
                'resultado' => self::RESULTADO_PERSONA_EXTERNA,
                'message' => 'Datos obtenidos de la base auxiliar. Revise antes de guardar.',
                'jugador' => $jugador,
            ];
        }

        return [
            'success' => true,
            'resultado' => self::RESULTADO_NO_EN_AUXILIAR,
            'message' => 'No consta en usuarios ni en auxiliar. Complete nombre, teléfono y email para registrar e inscribir.',
            'jugador' => null,
        ];
    }

    /**
     * Equipos/parejas: cédula, nombre, email, teléfono o ID.
     *
     * @return array{success: bool, resultado: string, message?: string, jugador?: array<string, mixed>|null}
     */
    public static function buscarParaInscripcionEquipoDesdeConsulta(PDO $pdo, int $torneoId, string $consulta, string $nacionalidad = 'V'): array
    {
        $consulta = trim($consulta);
        if ($consulta === '' || $torneoId <= 0) {
            return ['success' => false, 'resultado' => 'error', 'message' => 'Consulta y torneo_id son requeridos'];
        }
        $tipo = self::clasificarConsulta($consulta);
        if ($tipo === 'cedula') {
            return self::buscarParaInscripcionEquipo($pdo, $torneoId, $nacionalidad, $consulta);
        }
        if ($tipo === 'id_o_cedula_corta') {
            $id = (int) preg_replace('/\D/', '', $consulta);
            $u = self::buscarUsuarioPorId($pdo, $id);
            if ($u !== null) {
                return self::respuestaEquipoDesdeUsuario($pdo, $torneoId, $u);
            }

            return self::buscarParaInscripcionEquipo($pdo, $torneoId, $nacionalidad, $consulta);
        }
        if (in_array($tipo, ['email', 'nombre', 'telefono'], true)) {
            $rows = self::buscarUsuariosPorConsulta($pdo, $consulta, 2);
            if (count($rows) === 0) {
                return [
                    'success' => true,
                    'resultado' => self::RESULTADO_NO_ENCONTRADO,
                    'message' => 'No consta en la plataforma con ese criterio. Escriba el nombre manualmente o verifique la cédula.',
                    'jugador' => null,
                ];
            }
            if (count($rows) > 1) {
                return [
                    'success' => false,
                    'resultado' => self::RESULTADO_MULTIPLE,
                    'message' => 'Hay varios jugadores con ese criterio. Use cédula o ID de usuario.',
                    'jugador' => null,
                ];
            }

            return self::respuestaEquipoDesdeUsuario($pdo, $torneoId, $rows[0]);
        }

        return self::buscarParaInscripcionEquipo($pdo, $torneoId, $nacionalidad, $consulta);
    }

    /**
     * Persona en BD externa (misma API que search_persona bloque 3).
     *
     * @return array{persona: array<string, mixed>}|null
     */
    public static function buscarPersonaExternaPorCedula(string $nacionalidad, string $cedulaDigitos): ?array
    {
        $path = dirname(__DIR__) . '/config/persona_database.php';
        if (!is_file($path)) {
            return null;
        }
        require_once $path;
        $nac = self::normalizarNacionalidad($nacionalidad);
        try {
            $database = new PersonaDatabase();
            $result = $database->searchPersonaById($nac, $cedulaDigitos);
            if (!empty($result['encontrado']) && !empty($result['persona'])) {
                return ['persona' => $result['persona']];
            }
            if (!empty($result['success']) && !empty($result['data'])) {
                return ['persona' => $result['data']];
            }
        } catch (Throwable $e) {
            error_log('BusquedaJugadorInscripcionService externa: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Construye el array "jugador" esperado por inscribir_equipo_sitio (API JSON).
     *
     * @param array<string, mixed> $clubRow clubes join opcional
     */
    public static function mapearJugadorEquipoDesdeUsuario(PDO $pdo, array $u, ?array $inscrito, ?array $clubRow = null): array
    {
        $idUsuario = (int) ($u['id'] ?? 0);
        $clubNombre = $clubRow['nombre'] ?? null;
        if ($clubNombre === null && !empty($u['club_id'])) {
            $st = $pdo->prepare('SELECT nombre FROM clubes WHERE id = ? LIMIT 1');
            $st->execute([(int) $u['club_id']]);
            $clubNombre = $st->fetchColumn() ?: null;
        }

        return [
            'id_usuario' => $idUsuario,
            'nombre' => $u['nombre'] ?? '',
            'cedula' => $u['cedula'] ?? '',
            'nacionalidad' => self::normalizarNacionalidad((string) ($u['nacionalidad'] ?? 'V')),
            'telefono' => (string) ($u['celular'] ?? ''),
            'celular' => (string) ($u['celular'] ?? ''),
            'email' => (string) ($u['email'] ?? ''),
            'sexo' => $u['sexo'] ?? '',
            'fechnac' => $u['fechnac'] ?? '',
            'club_id' => (int) ($u['club_id'] ?? 0),
            'club_nombre' => $clubNombre !== null ? (string) $clubNombre : '',
            'id_inscrito' => $inscrito ? (int) $inscrito['id'] : null,
            'codigo_equipo' => $inscrito && $inscrito['codigo_equipo'] !== '' ? $inscrito['codigo_equipo'] : null,
        ];
    }

    /**
     * Pseudo-jugador desde afiliación externa (sin id_usuario hasta guardar equipo).
     *
     * @param array<string, mixed> $p Persona externa
     */
    public static function mapearJugadorDesdePersonaExterna(array $p, string $cedulaDigitos, string $nacionalidad): array
    {
        $cel = $p['celular'] ?? $p['telefono'] ?? '';

        return [
            'id_usuario' => 0,
            'nombre' => $p['nombre'] ?? '',
            'cedula' => $p['cedula'] ?? $cedulaDigitos,
            'sexo' => $p['sexo'] ?? '',
            'club_id' => 0,
            'club_nombre' => '',
            'id_inscrito' => null,
            'codigo_equipo' => null,
            'fuente' => 'externa',
            'nacionalidad' => $p['nacionalidad'] ?? $nacionalidad,
            'fechnac' => $p['fechnac'] ?? '',
            'telefono' => $cel,
            'email' => $p['email'] ?? '',
        ];
    }

    /**
     * Flujo equipos: usuarios → externa → no encontrado.
     *
     * @return array{success: bool, resultado: string, message?: string, jugador?: array<string, mixed>|null}
     */
    public static function buscarParaInscripcionEquipo(PDO $pdo, int $torneoId, string $nacionalidad, string $cedulaRaw): array
    {
        $dig = self::cedulaSoloDigitos($cedulaRaw);
        if ($dig === '') {
            return ['success' => false, 'resultado' => 'error', 'message' => 'Cédula inválida'];
        }
        $nac = self::normalizarNacionalidad($nacionalidad);

        $u = self::buscarUsuarioPorCedula($pdo, $nac, $dig);
        if ($u !== null) {
            $uid = (int) ($u['id'] ?? 0);
            $ins = self::inscritoTorneoPorUsuario($pdo, $torneoId, $uid);
            $codigo = $ins['codigo_equipo'] ?? '';
            if ($codigo !== '') {
                $clubRow = null;
                if (!empty($u['club_id'])) {
                    $st = $pdo->prepare('SELECT nombre FROM clubes WHERE id = ? LIMIT 1');
                    $st->execute([(int) $u['club_id']]);
                    $clubRow = ['nombre' => $st->fetchColumn()];
                }
                $jugador = self::mapearJugadorEquipoDesdeUsuario($pdo, $u, $ins, $clubRow);

                return [
                    'success' => false,
                    'resultado' => self::RESULTADO_YA_EN_EQUIPO,
                    'message' => 'Este jugador ya está asignado (código: ' . $codigo . ')',
                    'jugador' => $jugador,
                ];
            }
            $stClub = null;
            if (!empty($u['club_id'])) {
                $st = $pdo->prepare('SELECT nombre FROM clubes WHERE id = ? LIMIT 1');
                $st->execute([(int) $u['club_id']]);
                $stClub = ['nombre' => $st->fetchColumn()];
            }
            $jugador = self::mapearJugadorEquipoDesdeUsuario($pdo, $u, $ins, $stClub);

            return [
                'success' => true,
                'resultado' => self::RESULTADO_USUARIO,
                'jugador' => $jugador,
            ];
        }

        $ext = self::buscarPersonaExternaPorCedula($nac, $dig);
        if ($ext !== null) {
            $p = $ext['persona'];
            $jugador = self::mapearJugadorDesdePersonaExterna($p, $dig, $nac);

            return [
                'success' => true,
                'resultado' => self::RESULTADO_PERSONA_EXTERNA,
                'message' => 'Datos obtenidos de la base de afiliados. Revise antes de guardar.',
                'jugador' => $jugador,
            ];
        }

        return [
            'success' => true,
            'resultado' => self::RESULTADO_NO_ENCONTRADO,
            'message' => 'No consta en la plataforma ni en afiliados. Escriba el nombre manualmente en la fila.',
            'jugador' => null,
        ];
    }
}
