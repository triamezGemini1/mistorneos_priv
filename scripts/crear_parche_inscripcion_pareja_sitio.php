<?php
/**
 * Parche focalizado: inscripción pareja en sitio (dinámica, 2 jugadores).
 * php scripts/crear_parche_inscripcion_pareja_sitio.php
 */
declare(strict_types=1);

$base = dirname(__DIR__);
$stamp = date('Ymd_His');
$zipPath = $base . '/storage/backups/parche_inscripcion_pareja_sitio_' . $stamp . '.zip';

$files = [
    'modules/gestion_torneos/inscribir_equipo_sitio.php',
    'modules/torneo_gestion.php',
    'lib/BusquedaJugadorInscripcionService.php',
    'lib/GuardarEquipoSitioService.php',
    'lib/UsuarioInscripcionSitioHelper.php',
    'public/api/buscar_jugador_inscripcion.php',
];

$readme = sprintf(
    <<<'TXT'
PARCHE: Inscripcion pareja en sitio (dinamica)
Generado: %s

Cambios:
- Formulario: busqueda SOLO en usuarios registrados (modo=usuarios)
- Si no esta en usuarios: remite al buscador adicional (nacionalidad + cedula)
- Buscador adicional: usuarios -> auxiliar -> ingreso manual -> registro e inscripcion
- Formulario limitado a UNA pareja (2 jugadores)
- Campos del formulario mas altos

Archivos incluidos:
- modules/gestion_torneos/inscribir_equipo_sitio.php
- modules/torneo_gestion.php
- lib/BusquedaJugadorInscripcionService.php
- lib/GuardarEquipoSitioService.php
- lib/UsuarioInscripcionSitioHelper.php
- public/api/buscar_jugador_inscripcion.php

Instalacion:
1. Descomprimir en la raiz de mistorneos_priv/ (mantener estructura de carpetas)
2. NO sobrescribir .env del servidor
3. Probar inscripcion en sitio con torneo modalidad parejas

Flujo:
1. Club + cedula en formulario (solo usuarios)
2. Si no existe -> buscador adicional con Nac. + cedula + Buscar
3. Guardar pareja
TXT,
    date('c')
);

if (! is_dir($base . '/storage/backups')) {
    mkdir($base . '/storage/backups', 0755, true);
}

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "No se pudo crear ZIP\n");
    exit(1);
}

$n = 0;
foreach ($files as $f) {
    $full = $base . '/' . str_replace('/', DIRECTORY_SEPARATOR, $f);
    if (is_file($full)) {
        $zip->addFile($full, $f);
        $n++;
    } else {
        fwrite(STDERR, "AVISO: no existe {$f}\n");
    }
}

$zip->addFromString('PATCH_README.txt', $readme);
$zip->close();

echo "ZIP: {$zipPath}\n";
echo "Archivos: {$n}\n";
echo 'Tamano: ' . round(filesize($zipPath) / 1024, 1) . " KB\n";
