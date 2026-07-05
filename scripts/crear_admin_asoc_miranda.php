<?php
/**
 * Crea o actualiza admin de asociación (role admin_club) para ASOC.
 * Uso: php scripts/crear_admin_asoc_miranda.php
 */
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Ejecutar solo por CLI.\n");
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/config/bootstrap.php';
require_once $root . '/config/db_config.php';
require_once $root . '/lib/security.php';

$cedula = '5608138';
$username = 'Miranda';
$password = 'Miranda04';
$nombre = 'Administrador Miranda';
$email = 'miranda.admin@mistorneos.local';

$pdo = DB::pdo();
$hash = Security::hashPassword($password);

/** Entidad Miranda */
$entidadId = 0;
try {
    $st = $pdo->prepare("SELECT id FROM entidad WHERE nombre LIKE ? OR nombre LIKE ? ORDER BY id ASC LIMIT 1");
    $st->execute(['%Miranda%', '%MIRANDA%']);
    $entidadId = (int) $st->fetchColumn();
} catch (Throwable $e) {
    try {
        $st = $pdo->prepare("SELECT codigo FROM entidad WHERE nombre LIKE ? ORDER BY codigo ASC LIMIT 1");
        $st->execute(['%Miranda%']);
        $entidadId = (int) $st->fetchColumn();
    } catch (Throwable $ignored) {
    }
}

/** Organización afiliada Miranda */
$orgId = 0;
$orgNombre = '';
try {
    $sql = "SELECT o.id, o.nombre FROM organizaciones o WHERE o.estatus = 1";
    if ($entidadId > 0) {
        $sql .= ' AND o.entidad = ?';
        $st = $pdo->prepare($sql . ' ORDER BY o.id ASC LIMIT 1');
        $st->execute([$entidadId]);
    } else {
        $st = $pdo->prepare($sql . " AND o.nombre LIKE ? ORDER BY o.id ASC LIMIT 1");
        $st->execute(['%Miranda%']);
    }
    $org = $st->fetch(PDO::FETCH_ASSOC);
    if ($org) {
        $orgId = (int) $org['id'];
        $orgNombre = (string) $org['nombre'];
    }
} catch (Throwable $e) {
    echo 'WARN org: ' . $e->getMessage() . "\n";
}

/** Club de la asociación (opcional, para fallback de org) */
$clubId = null;
if ($orgId > 0) {
    try {
        $hasCodOrg = (bool) $pdo->query("SHOW COLUMNS FROM clubes LIKE 'cod_org'")->fetch(PDO::FETCH_ASSOC);
        if ($hasCodOrg) {
            $st = $pdo->prepare('SELECT id FROM clubes WHERE estatus = 1 AND cod_org = ? ORDER BY id ASC LIMIT 1');
            $st->execute([$orgId]);
        } else {
            $st = $pdo->prepare('SELECT id FROM clubes WHERE estatus = 1 AND cod_org = ? ORDER BY id ASC LIMIT 1');
            $st->execute([$orgId]);
        }
        $cid = (int) $st->fetchColumn();
        if ($cid > 0) {
            $clubId = $cid;
        }
    } catch (Throwable $ignored) {
    }
}

$cols = $pdo->query('SHOW COLUMNS FROM usuarios')->fetchAll(PDO::FETCH_COLUMN);

$st = $pdo->prepare('SELECT id, username FROM usuarios WHERE cedula = ? OR username = ? ORDER BY id ASC LIMIT 1');
$st->execute([$cedula, $username]);
$existing = $st->fetch(PDO::FETCH_ASSOC);

if ($existing) {
    $userId = (int) $existing['id'];
    $sql = 'UPDATE usuarios SET username = ?, password_hash = ?, role = ?, status = 0, nombre = ?, email = ?, cedula = ?, entidad = ?';
    $params = [$username, $hash, 'admin_club', $nombre, $email, $cedula, $entidadId];
    if ($clubId !== null) {
        $sql .= ', club_id = ?';
        $params[] = $clubId;
    }
    $sql .= ' WHERE id = ?';
    $params[] = $userId;
    $pdo->prepare($sql)->execute($params);
    echo "OK: Usuario actualizado id={$userId}\n";
} else {
    $fields = ['username', 'password_hash', 'role', 'status', 'nombre', 'email', 'cedula', 'nacionalidad', 'sexo', 'entidad'];
    $values = [$username, $hash, 'admin_club', 0, $nombre, $email, $cedula, 'V', 'M', $entidadId];
    if ($clubId !== null) {
        $fields[] = 'club_id';
        $values[] = $clubId;
    }
    if (in_array('uuid', $cols, true)) {
        $fields[] = 'uuid';
        $values[] = Security::uuidV4();
    }
    if (in_array('is_active', $cols, true)) {
        $fields[] = 'is_active';
        $values[] = 1;
    }
    $ph = implode(',', array_fill(0, count($fields), '?'));
    $pdo->prepare('INSERT INTO usuarios (' . implode(',', $fields) . ') VALUES (' . $ph . ')')->execute($values);
    $userId = (int) $pdo->lastInsertId();
    echo "OK: Usuario creado id={$userId}\n";
}

if ($orgId > 0) {
    $pdo->prepare('UPDATE organizaciones SET admin_user_id = ?, estatus = 1 WHERE id = ?')->execute([$userId, $orgId]);
    echo "OK: Vinculado a organización #{$orgId} ({$orgNombre})\n";
} else {
    echo "WARN: No se encontró organización Miranda; revise entidad/asociación manualmente.\n";
}

echo "\n--- Credenciales ---\n";
echo "Usuario: {$username}\n";
echo "Clave:   {$password}\n";
echo "Cédula:  {$cedula}\n";
echo "Rol:     admin_club (admin asociación ASOC)\n";
if ($orgId > 0) {
    echo "Org ID:  {$orgId}\n";
}
echo "Login:   " . (class_exists('AppHelpers') ? rtrim(AppHelpers::getPublicUrl(), '/') . '/login.php' : '/public/login.php') . "\n";
