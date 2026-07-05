<?php

declare(strict_types=1);

/**
 * Alta de usuario jugador al inscribir en sitio (usuarios → auxiliar → manual).
 * Usa Security::createUser para replicar el registro completo en `usuarios`.
 */
final class UsuarioInscripcionSitioHelper
{
    /**
     * Inserta fila en usuarios y devuelve el id. Si ya existe (por cédula+nacionalidad), devuelve ese id.
     *
     * @throws RuntimeException
     */
    public static function obtenerOCrearUsuarioJugador(
        PDO $pdo,
        string $cedulaRaw,
        string $nombre,
        int $clubId,
        int $entidadClub,
        string $telefono = '',
        string $email = '',
        string $nacionalidad = '',
        string $sexo = '',
        ?string $fechnac = null
    ): int {
        require_once __DIR__ . '/BusquedaJugadorInscripcionService.php';
        require_once __DIR__ . '/security.php';

        $nombre = trim($nombre);
        if ($nombre === '') {
            throw new RuntimeException('El nombre es obligatorio para registrar un nuevo atleta.');
        }

        $parsed = BusquedaJugadorInscripcionService::separarNacCedula($cedulaRaw);
        $nac = BusquedaJugadorInscripcionService::normalizarNacionalidad(
            $nacionalidad !== '' ? $nacionalidad : $parsed['nacionalidad']
        );
        $dig = $parsed['digitos'];
        if ($dig === '') {
            throw new RuntimeException('Cédula inválida.');
        }

        $u = BusquedaJugadorInscripcionService::buscarUsuarioPorCedulaEstricta($pdo, $nac, $dig);
        if ($u === null) {
            $uFlex = BusquedaJugadorInscripcionService::buscarUsuarioPorCedula($pdo, $nac, $dig);
            if ($uFlex !== null) {
                $uNac = BusquedaJugadorInscripcionService::normalizarNacionalidad((string) ($uFlex['nacionalidad'] ?? 'V'));
                $nacFlex = trim((string) ($uFlex['nacionalidad'] ?? ''));
                if ($uNac === $nac || $nacFlex === '') {
                    $u = $uFlex;
                }
            }
        }

        if ($u !== null) {
            return self::actualizarUsuarioExistente($pdo, $u, $clubId, $entidadClub, $telefono, $email, $nombre);
        }

        if ($clubId <= 0) {
            throw new RuntimeException('Debe seleccionar un club válido para registrar al atleta.');
        }

        $username = self::generarUsernameUnico($pdo, $nac, $dig);
        $password = strlen($dig) >= 6 ? $dig : bin2hex(random_bytes(8));
        $sexoNorm = self::normalizarSexo($sexo);
        $fechnacNorm = self::normalizarFechnac($fechnac);
        $emailNorm = self::normalizarEmail($email, $username);

        $userData = [
            'username' => $username,
            'password' => $password,
            'nombre' => $nombre,
            'cedula' => $dig,
            'nacionalidad' => $nac,
            'sexo' => $sexoNorm,
            'fechnac' => $fechnacNorm,
            'email' => $emailNorm,
            'celular' => trim($telefono) !== '' ? trim($telefono) : null,
            'role' => 'usuario',
            'status' => 'approved',
            'club_id' => $clubId,
            'entidad' => $entidadClub,
            '_allow_club_for_usuario' => true,
        ];

        $result = Security::createUser($userData);
        if (empty($result['success']) || empty($result['user_id'])) {
            $msg = !empty($result['errors'][0]) ? $result['errors'][0] : 'No se pudo crear el usuario.';
            throw new RuntimeException($msg);
        }

        $id = (int) $result['user_id'];
        self::completarCamposOpcionales($pdo, $id, $dig);

        return $id;
    }

    /** @param array<string, mixed> $u */
    private static function actualizarUsuarioExistente(
        PDO $pdo,
        array $u,
        int $clubId,
        int $entidadClub,
        string $telefono,
        string $email,
        string $nombre
    ): int {
        $id = (int) ($u['id'] ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('Usuario inconsistente en base de datos.');
        }

        $sets = ['club_id = ?', 'entidad = ?'];
        $vals = [$clubId, $entidadClub];

        if ($nombre !== '' && trim((string) ($u['nombre'] ?? '')) === '') {
            $sets[] = 'nombre = ?';
            $vals[] = $nombre;
        }
        if (trim($telefono) !== '') {
            $sets[] = 'celular = ?';
            $vals[] = trim($telefono);
        }
        $emailNorm = trim($email);
        if ($emailNorm !== '' && filter_var($emailNorm, FILTER_VALIDATE_EMAIL)) {
            $sets[] = 'email = ?';
            $vals[] = $emailNorm;
        }

        $vals[] = $id;
        $pdo->prepare('UPDATE usuarios SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);

        return $id;
    }

    private static function generarUsernameUnico(PDO $pdo, string $nac, string $dig): string
    {
        $base = $nac . $dig;
        $username = $base;
        $idx = 0;
        while (true) {
            $st = $pdo->prepare('SELECT id FROM usuarios WHERE username = ? LIMIT 1');
            $st->execute([$username]);
            if (!$st->fetch()) {
                return $username;
            }
            $idx++;
            $username = $base . '_' . $idx;
        }
    }

    private static function normalizarSexo(string $sexo): string
    {
        $s = strtoupper(trim($sexo));

        return in_array($s, ['M', 'F'], true) ? $s : 'M';
    }

    private static function normalizarFechnac(?string $fechnac): ?string
    {
        $f = trim((string) $fechnac);
        if ($f === '') {
            return null;
        }
        $ts = strtotime($f);

        return $ts !== false ? date('Y-m-d', $ts) : null;
    }

    private static function normalizarEmail(string $email, string $username): string
    {
        $email = trim($email);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }

        return $username . '@inscripcion-sitio.local';
    }

    private static function completarCamposOpcionales(PDO $pdo, int $id, string $dig): void
    {
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM usuarios LIKE 'numfvd'")->fetch(PDO::FETCH_ASSOC);
            if ($cols) {
                $pdo->prepare('UPDATE usuarios SET numfvd = ? WHERE id = ? AND (numfvd IS NULL OR numfvd = \'\')')->execute([$dig, $id]);
            }
        } catch (Throwable $e) {
            // Columna opcional según instalación
        }
    }
}
