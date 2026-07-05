<?php
/**
 * Genera parche ZIP focalizado para producción (mistorneos_priv).
 * Ejecutar tras cada entrega: php scripts/crear_parche_zip.php
 * Salida: storage/backups/parche_mistorneos_priv_YYYYMMDD_HHMMSS.zip
 */
declare(strict_types=1);

$base = dirname(__DIR__);
$stamp = date('Ymd_His');
$zipPath = $base . '/storage/backups/parche_mistorneos_priv_' . $stamp . '.zip';

$files = [
    // Config / deploy / URLs producción
    'config/env.production.mistorneos_priv.example',
    'config/env.production.example',
    'config/config.production.php',
    'config/config.development.php',
    'config/app.example.php',
    'config/bootstrap.php',
    'config/segments/asoc.php',
    'config/auth.php',
    '.env.example',
    'index.php',
    '.htaccess',
    'robots.txt',
    'lib/FvdConfig.php',
    'lib/app_helpers.php',
    'lib/AsociacionHubNavigation.php',
    'lib/InvitationJoinResolver.php',
    'lib/image_helper.php',
    'lib/whatsapp_sender.php',
    'includes/header.php',
    'deploy/mistorneos_legacy_redirect/.htaccess',
    'deploy/mistorneos_priv/.htaccess.root',
    'deploy/mistorneos_priv/.htaccess.public',
    'public/.htaccess',
    'public/api/.htaccess',
    'public/assets/app-config.js',
    'DEPLOY_MISTORNEOS_PRIV.md',
    // Auth / asociación
    'lib/AsociacionAuth.php',
    'lib/ClubHelper.php',
    'modules/clubes_asociados/list.php',
    'public/access_denied.php',
    // Afiliación y admin
    'public/landing-spa.php',
    'public/assets/landing-spa.js',
    'public/login.php',
    'public/affiliate_request.php',
    'public/api/landing_data.php',
    'modules/affiliate_requests/list.php',
    'modules/affiliate_requests/send_whatsapp.php',
    'modules/notificaciones_masivas/list.php',
    'modules/notificaciones_masivas/send.php',
    'modules/users/list.php',
    'modules/admin_general/views/_panel_operativo.php',
    // CSS home + panel torneo
    'public/assets/css/admin-general-header-nav.css',
    'public/assets/css/admin-general-home.css',
    'public/assets/css/modern-panel.css',
    'public/assets/css/modern-registro-resultados.css',
    // Inscripción: alcance org + búsqueda dinámica
    'lib/BusquedaJugadorInscripcionService.php',
    'public/api/search_persona.php',
    'public/api/buscar_jugador_inscripcion.php',
    'api/search_usuario_inscripcion_sitio.php',
    'public/js/busqueda_inscripcion.js',
    'public/js/inscripciones.js',
    'modules/torneo_gestion.php',
    'modules/gestion_torneos/inscribir-sitio.php',
    'modules/gestion_torneos/inscribir_equipo_sitio.php',
    'modules/gestion_torneos/inscribir_pareja_sitio.php',
    'resources/views/tournament/parts/inscribir_equipo_sitio.php',
    'resources/views/tournament/parts/inscribir_pareja_sitio.php',
    'modules/equipos/js/validar_jugador_equipo.js',
    'modules/generar_pdf_invitacion_simple.php',
    'manuales_web/admin_club_resumido.html',
    'public/diagnostico_db.php',
    'public/verificar_produccion.php',
    'public/switch_role.php',
    'public/check_env.php',
    'public/procesar_envio.php',
    'public/instalar_notifications_queue.php',
    'modules/gestion_torneos/sustituir-jugador.php',
    'modules/tournament_admin/inscribir_sitio.php',
    'lib/Core/MesaAsignacion/MesaAsignacionRoundsTrait.php',
    'lib/Core/MesaAsignacion/MesaAsignacionReglasTrait.php',
    'lib/Core/MesaAsignacion/MesaAsignacionConflictos1Trait.php',
    'lib/Core/MesaAsignacion/MesaAsignacionAlgorithm.php',
    'lib/Core/MesaRepository.php',
    'modules/gestion_torneos/panel-moderno.php',
    'resources/views/tournament/parts/panel-moderno.php',
    'resources/views/tournament/parts/panel.php',
    // Premiaciones / ruleta
    'lib/Sorteo/SorteoService.php',
    'lib/Tournament/Handlers/TournamentStatusHandler.php',
    'modules/gestion_torneos/sorteos_ruleta.php',
    'public/index.php',
    'public/panel_torneo.php',
    'sql/create_sorteos_module.sql',
    'upload/sorteos_premios/.gitkeep',
    'public/ranking_atletas.php',
    'public/includes/ranking_atletas_context.php',
    'modules/op_especiales.php',
    'scripts/crear_parche_zip.php',
];

$readme = <<<TXT
PARCHE mistorneos_priv
Generado: %s

Incluye:
- URLs produccion: /mistorneos_priv/ (FvdConfig, htaccess, app-config, migrateLegacyInstallPath)
- Retornos hub admin asoc (AsociacionHubNavigation) sin rutas /mistorneos/ legacy
- Redirect legacy deploy/mistorneos_legacy_redirect para carpeta antigua /mistorneos/
- Ranking atletas desde panel torneo: retorno al panel (no landing)
- Afiliacion (landing, login, affiliate_request) y crear administradores
- CSS home admin general (-20%%)
- Panel torneo: tipografia -25%% (titulo, auditoria, cronometro, estadisticas, tarjetas)
- Registro resultados: nombres, IDs y titulos de columna -25%%
- Ronda 2: patron especial impares/pares (1-3-5-7) y fallback automatico
- Ronda 2: ex-parejas rivales solo entre parejas ganadoras de ronda 1
- Generacion de rondas: si no se cumplen reglas, guarda igual e informa mesas/jugadores en conflicto
- Acceso admin general al hub de asociacion (auth, clubes)
- Inscripcion en sitio: atletas por organizacion del torneo (no solo entidad)
- Busqueda dinamica en inscripciones: cedula, ID, nombre, email, telefono
- Pagina access_denied mejorada
- Modulo Premiaciones / Ruleta (sorteos independientes del flujo de rondas)
- Panel: boton ruleta activo mientras haya premios por rifar (incl. torneo cerrado)
- SQL: sql/create_sorteos_module.sql (ejecutar una vez en phpMyAdmin si no existen tablas)
- Carpeta upload/sorteos_premios/ debe ser escribible en el servidor

NO sobrescribir .env del servidor.
Completar .env con APP_SEGMENT, BASE_PATH, APP_FOLDER (ver env.production.mistorneos_priv.example).

htaccess:
  deploy/mistorneos_priv/.htaccess.root -> raiz/.htaccess
  deploy/mistorneos_priv/.htaccess.public -> public/.htaccess
  deploy/mistorneos_legacy_redirect/.htaccess -> carpeta vieja mistorneos/.htaccess
TXT;

$readme = sprintf($readme, date('c'));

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
