<?php
/**
 * Prueba rápida del módulo de premiaciones / sorteos (CLI).
 * Uso: php scripts/test_sorteos_module.php [torneo_id]
 */
declare(strict_types=1);

$phpSelf = basename(__FILE__);
$root = dirname(__DIR__);
chdir($root);

require_once $root . '/config/bootstrap.php';
require_once $root . '/config/db.php';
require_once $root . '/lib/Sorteo/SorteoService.php';

$pdo = DB::pdo();
SorteoService::ensureSchema($pdo);

$torneoId = isset($argv[1]) ? (int) $argv[1] : 0;
if ($torneoId <= 0) {
    $row = $pdo->query('SELECT id, nombre FROM tournaments ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
    if (! $row) {
        fwrite(STDERR, "No hay torneos en la BD.\n");
        exit(1);
    }
    $torneoId = (int) $row['id'];
    echo "Torneo auto-seleccionado: #{$torneoId} — {$row['nombre']}\n\n";
}

$stT = $pdo->prepare('SELECT id, nombre FROM tournaments WHERE id = ?');
$stT->execute([$torneoId]);
$torneo = $stT->fetch(PDO::FETCH_ASSOC);
if (! $torneo) {
    fwrite(STDERR, "Torneo #{$torneoId} no encontrado.\n");
    exit(1);
}

echo "=== Prueba módulo sorteos — torneo #{$torneoId} ===\n";
echo "Nombre: {$torneo['nombre']}\n\n";

$sorteos = SorteoService::listarSorteosPorTorneo($pdo, $torneoId);
$sorteoId = 0;
if ($sorteos === []) {
    $sorteoId = SorteoService::crearSorteo($pdo, $torneoId);
    echo "[OK] Sorteo creado id={$sorteoId}\n";
} else {
    $sorteoId = (int) $sorteos[0]['id'];
    echo "[OK] Sorteo existente id={$sorteoId}\n";
}

$premios = SorteoService::listarPremios($pdo, $sorteoId);
$premioId = 0;
if ($premios === []) {
    $premioId = SorteoService::guardarPremio($pdo, $sorteoId, 'Premio de prueba — Tablet');
    echo "[OK] Premio de prueba creado id={$premioId}\n";
} else {
    $premioId = (int) $premios[0]['id'];
    foreach ($premios as $p) {
        if (empty($p['ganador_id'])) {
            $premioId = (int) $p['id'];
            break;
        }
    }
    echo "[OK] Premio id={$premioId} (sin ganador si disponible)\n";
}

$elegibles = SorteoService::participantesElegibles($pdo, $torneoId, $sorteoId);
echo '[INFO] Participantes elegibles: ' . count($elegibles) . "\n";
if ($elegibles !== []) {
    echo '       Códigos: ' . implode(', ', array_column($elegibles, 'id_usuario')) . "\n";
}

$premios = SorteoService::listarPremios($pdo, $sorteoId);
$tieneGanador = false;
foreach ($premios as $p) {
    if ((int) ($p['id'] ?? 0) === $premioId && ! empty($p['ganador_id'])) {
        $tieneGanador = true;
        break;
    }
}

if (count($elegibles) > 0 && ! $tieneGanador) {
    $res = SorteoService::ejecutarSorteo($pdo, $torneoId, $sorteoId, $premioId);
    if ($res['ok'] ?? false) {
        $g = $res['ganador'] ?? [];
        echo "\n[OK] Sorteo ejecutado\n";
        echo '     Ganador código: #' . ($g['codigo'] ?? '?') . "\n";
        echo '     Nombre: ' . ($g['nombre'] ?? '?') . "\n";
        echo '     Premio: ' . ($res['premio']['descripcion'] ?? '?') . "\n";
    } else {
        echo "\n[ERR] " . ($res['message'] ?? 'Error desconocido') . "\n";
        exit(1);
    }
} elseif ($tieneGanador) {
    echo "\n[INFO] El premio #{$premioId} ya tiene ganador (idempotente OK)\n";
    $res = SorteoService::ejecutarSorteo($pdo, $torneoId, $sorteoId, $premioId);
    if ($res['ok'] ?? false) {
        $g = $res['ganador'] ?? [];
        echo '     Ganador registrado: #' . ($g['codigo'] ?? '?') . ' — ' . ($g['nombre'] ?? '') . "\n";
    }
} else {
    echo "\n[WARN] No hay inscritos confirmados — agregue inscritos para probar la ruleta en UI.\n";
}

$ganadores = SorteoService::listarGanadores($pdo, $sorteoId);
echo "\n=== Ganadores del sorteo #{$sorteoId} ===\n";
if ($ganadores === []) {
    echo "(ninguno)\n";
} else {
    foreach ($ganadores as $g) {
        $ent = ((int) ($g['entregado'] ?? 0)) === 1 ? 'entregado' : 'pendiente';
        echo "  #{$g['codigo']} {$g['ganador_nombre']} — {$g['premio_descripcion']} ({$ent})\n";
    }
}

$base = 'http://localhost/mistorneos_priv/public';
echo "\n=== URLs para probar en navegador (requiere login) ===\n";
echo "Panel torneo:\n  {$base}/index.php?page=torneo_gestion&action=panel&torneo_id={$torneoId}\n";
echo "Ruleta (pantalla completa):\n  {$base}/index.php?page=torneo_gestion&action=sorteos_ruleta&torneo_id={$torneoId}&sorteo_id={$sorteoId}\n";
echo "\nPrueba CLI completada.\n";
