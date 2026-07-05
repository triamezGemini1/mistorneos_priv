<?php
/**
 * Respaldo + paquete ZIP para producción mistorneos_priv.
 *
 * Uso: php scripts/respaldo_deploy_mistorneos_priv.php
 */
declare(strict_types=1);

$base = dirname(__DIR__);
$stamp = date('Ymd_His');
$backupDir = $base . '/storage/backups';
if (! is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

require_once $base . '/lib/Env.php';
Env::load($base . '/.env');

echo "=== RESPALDO Y PAQUETE mistorneos_priv ===\n\n";

// 1) Dump BD local
$sqlFile = $backupDir . '/mistorneos_local_' . $stamp . '.sql';
$dbName = (string) Env::get('DB_DATABASE', 'mistorneos_priv');
$dbUser = (string) Env::get('DB_USERNAME', 'root');
$dbPass = (string) Env::get('DB_PASSWORD', '');
$dbHost = (string) Env::get('DB_HOST', 'localhost');

$mysqldump = 'C:/wamp64/bin/mysql/mysql8.3.0/bin/mysqldump.exe';
if (! is_file($mysqldump)) {
    $mysqldump = trim((string) shell_exec('where mysqldump 2>nul'));
}
if ($mysqldump === '' || ! is_file($mysqldump)) {
    echo "AVISO: mysqldump no encontrado.\n";
    $sqlFile = null;
} else {
    $cmd = escapeshellarg($mysqldump)
        . ' -h ' . escapeshellarg($dbHost)
        . ' -u ' . escapeshellarg($dbUser)
        . ($dbPass !== '' ? ' -p' . escapeshellarg($dbPass) : '')
        . ' --single-transaction --routines --triggers '
        . escapeshellarg($dbName);
    echo "Exportando BD local `{$dbName}`...\n";
    $output = [];
    exec($cmd . ' 2>&1', $output, $code);
    $dump = implode("\n", $output);
    if ($code === 0 && strlen($dump) > 1000 && stripos($dump, 'CREATE TABLE') !== false) {
        file_put_contents($sqlFile, $dump);
        echo '  OK: ' . basename($sqlFile) . ' (' . round(filesize($sqlFile) / 1048576, 2) . " MB)\n";
    } else {
        echo "  AVISO: dump falló o vacío.\n";
        $sqlFile = null;
    }
}

// 2) ZIP de código
echo "\nGenerando ZIP de código...\n";
passthru('php ' . escapeshellarg($base . '/scripts/crear_paquete_produccion.php'), $zipCode);
$zipPath = $backupDir . '/mistorneos_priv_codigo_' . $stamp . '.zip';
$generated = glob($backupDir . '/mistorneos_priv_codigo_*.zip') ?: [];
if ($generated !== []) {
    usort($generated, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
    $latest = $generated[0];
    if ($latest !== $zipPath) {
        if (is_file($zipPath)) {
            unlink($zipPath);
        }
        rename($latest, $zipPath);
    }
    echo 'ZIP: ' . $zipPath . ' (' . round(filesize($zipPath) / 1048576, 2) . " MB)\n";
} else {
    echo "AVISO: no se encontró ZIP generado.\n";
    $zipPath = null;
}

// 3) Manifest
$manifest = $backupDir . '/MANIFEST_MISTORNEOS_PRIV_' . $stamp . '.txt';
$lines = [
    'Destino: laestaciondeldominohoy.com / html_public/mistorneos_priv',
    'BD producción: laestaci1_mistorneos_priv',
    'URL: https://laestaciondeldominohoy.com/mistorneos_priv',
    'Generado: ' . date('c'),
    '',
    'Archivos:',
    $zipPath ? basename($zipPath) : '(sin ZIP)',
    ($sqlFile && is_file($sqlFile)) ? basename($sqlFile) : '(sin SQL local)',
    '',
    'Documentación: DEPLOY_MISTORNEOS_PRIV.md',
];
file_put_contents($manifest, implode(PHP_EOL, $lines) . PHP_EOL);
echo "\nManifest: {$manifest}\n";
echo "=== FIN ===\n";
