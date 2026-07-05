<?php
/**
 * Vista: Inscribir en sitio (modalidad parejas = 2 o equipos = 3)
 * Misma UI de tres columnas; el torneo define integrantes vía pareclub y reglas de parejas vía modalidad.
 */
// Buffer amplio: evita flush por trozos (p. ej. 4KB) que hace ver primero Disponibles y luego el resto.
if (ob_get_level() < 5) {
    ob_start(null, 2 * 1024 * 1024);
}
$torneo = $view_data['torneo'] ?? [];
$contadores_inscripcion = $view_data['contadores_inscripcion'] ?? [];
if ($contadores_inscripcion === [] && !empty($torneo['id'])) {
    require_once __DIR__ . '/../../lib/InscritosHelper.php';
    $contadores_inscripcion = InscritosHelper::contadoresResumenInscripcionTorneo(DB::pdo(), (int) $torneo['id'], (int) ($torneo['modalidad'] ?? 0));
}
$jugadores_disponibles = $view_data['jugadores_disponibles'] ?? [];
$clubes_disponibles = $view_data['clubes_disponibles'] ?? [];
$equipos_registrados = $view_data['equipos_registrados'] ?? [];
$jugadores_por_equipo_servidor = max(2, (int)($view_data['jugadores_por_equipo'] ?? ($torneo['pareclub'] ?? 4)));
$jugadores_formulario = (int)($view_data['jugadores_formulario'] ?? ($es_parejas ? 2 : $jugadores_por_equipo_servidor));
$jugadores_por_equipo = $jugadores_formulario;
$modalidad_torneo = (int)($torneo['modalidad'] ?? 0);
$es_parejas = ($modalidad_torneo === 2);
$jugadores_lista_lazy = !empty($view_data['jugadores_lista_lazy']);
$club_default_id = (int)($view_data['club_default_id'] ?? 0);
if ($club_default_id <= 0 && count($clubes_disponibles) === 1) {
    $club_default_id = (int)($clubes_disponibles[0]['id'] ?? 0);
}
$club_auto_bloqueado = $club_default_id > 0;
$etiqueta_equipo = $es_parejas ? 'Pareja' : 'Equipo';
$etiqueta_equipos = $es_parejas ? 'Parejas' : 'Equipos';

/** Base URL hacia public/api/ — obligatoria para buscar_jugador, obtener_equipo, eliminar_equipo */
$api_base_path = (function_exists('AppHelpers') ? AppHelpers::getPublicPath() : '/mistorneos_priv/public/') . 'api/';
$api_buscar_jugador_url = rtrim($api_base_path, '/') . '/buscar_jugador_inscripcion.php';

// Determinar si el torneo ya inició (tiene rondas)
$torneo_iniciado = false;
if (!empty($torneo['id'])) {
    try {
        $pdo = DB::pdo();
        $stmt = $pdo->prepare("SELECT MAX(CAST(partida AS UNSIGNED)) AS ultima_ronda FROM partiresul WHERE id_torneo = ? AND mesa > 0");
        $stmt->execute([(int)$torneo['id']]);
        $ultima_ronda = (int)($stmt->fetchColumn() ?? 0);
        // Equipos: bloquear desde la primera ronda
        $torneo_iniciado = $ultima_ronda >= 1;
    } catch (Exception $e) {
        $torneo_iniciado = false;
    }
}

$script_actual = basename($_SERVER['PHP_SELF'] ?? '');
$use_standalone = in_array($script_actual, ['admin_torneo.php', 'panel_torneo.php']);
$base_url = $use_standalone ? $script_actual : 'index.php?page=torneo_gestion';

// Guardado vía index.php / admin_torneo (misma sesión; no depender de guardar_equipo.php en /api/)
$api_guardar_equipo = $base_url . ($use_standalone ? '?' : '&') . 'action=guardar_equipo_sitio&torneo_id=' . (int)($torneo['id'] ?? 0);
?>
<!-- inscribir_equipo_sitio: POST interno action=guardar_equipo_sitio (no public/api) -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
    body {
        background-color: #f8f9fa;
    }
    /* Formulario en columna izquierda; lista disponibles debajo */
    .page-inscripcion-sitio {
        --fs-scale: 1.05;
        box-sizing: border-box;
        padding: 0.35rem 0.5rem !important;
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
        font-size: calc(0.9375rem * var(--fs-scale));
        line-height: 1.45;
        color: #1a1a1a;
        font-weight: 400;
        -webkit-font-smoothing: antialiased;
    }
    .page-inscripcion-sitio label,
    .page-inscripcion-sitio .form-label {
        color: #1a1a1a;
        font-weight: 600;
    }
    .page-inscripcion-sitio .small,
    .page-inscripcion-sitio small {
        color: #333;
        font-weight: 500;
    }
    .page-inscripcion-sitio .equipo-sidebar-header {
        color: #1a1a1a;
        font-weight: 600;
    }
    .page-inscripcion-sitio .equipo-sidebar-integrantes,
    .page-inscripcion-sitio .equipo-sidebar-integrantes .integrante-fila {
        color: #1a1a1a;
        font-weight: 500;
    }
    .page-inscripcion-sitio .breadcrumb { margin-bottom: 0.25rem !important; padding: 0.25rem 0; font-size: calc(0.8rem * var(--fs-scale)); }
    .page-inscripcion-sitio .card.mb-4:first-of-type { margin-bottom: 0.35rem !important; }
    .page-inscripcion-sitio .card.mb-4:first-of-type .card-body { padding: 0.5rem 0.75rem !important; }
    .page-inscripcion-sitio .card.mb-4:first-of-type h2 { font-size: calc(1.125rem * var(--fs-scale)) !important; margin-bottom: 0 !important; font-weight: 700 !important; color: #1a1a1a !important; letter-spacing: -0.01em; }
    .page-inscripcion-sitio .row.row-inscripcion-dos-columnas {
        margin-left: 0;
        margin-right: 0;
        align-items: stretch;
        min-height: 280px;
    }
    .page-inscripcion-sitio .row.row-inscripcion-dos-columnas > [class^="col-"] {
        display: flex;
        flex-direction: column;
        min-height: 0;
    }
    .page-inscripcion-sitio .col-disponibles #bloqueFormularioInscripcion {
        flex-shrink: 0;
        min-width: 0;
    }
    .page-inscripcion-sitio .col-disponibles > .card-panel-disponibles,
    .page-inscripcion-sitio .col-insc-equipos > .card {
        flex: 1 1 auto;
        min-height: 200px;
        max-height: min(50vh, 560px);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    .page-inscripcion-sitio .col-disponibles .card-body.p-0,
    .page-inscripcion-sitio .equipo-sidebar-card .card-body {
        flex: 1 1 0;
        min-height: 0;
        overflow-y: auto;
        max-height: none !important;
    }
    .jugador-item {
        padding: 8px 12px;
        border-bottom: 1px solid #e9ecef;
        transition: background-color 0.2s;
        cursor: pointer;
    }
    .jugador-item:hover {
        background-color: #e9ecef;
    }
    .jugador-item.selected {
        background-color: #cfe2ff;
        border-left: 3px solid #0d6efd;
    }
    .page-inscripcion-sitio .search-box {
        position: sticky;
        top: 0;
        background: white;
        padding: 0.35rem 0.5rem;
        border-bottom: 1px solid #e9ecef;
        z-index: 10;
        flex-shrink: 0;
    }
    .row-inscripcion-superior {
        align-items: stretch;
        margin-bottom: 0;
    }
    .col-bloque-club-nombre {
        border-right: 1px dashed rgba(0, 105, 120, 0.35);
        padding-right: 0.65rem;
    }
    .col-bloque-form-jugadores {
        padding-left: 0.15rem;
    }
    @media (max-width: 991px) {
        .col-bloque-club-nombre {
            border-right: none;
            border-bottom: 1px dashed rgba(0, 105, 120, 0.35);
            padding-right: 0;
            padding-bottom: 0.65rem;
            margin-bottom: 0.35rem;
        }
        .col-bloque-form-jugadores {
            padding-left: 0;
        }
    }
    .card-formulario-inscripcion .card-formulario-inscripcion-body {
        max-height: none;
        overflow: visible;
    }
    .page-inscripcion-sitio .separador-jugador,
    .card-formulario-inscripcion .separador-jugador {
        border-top: 1px dashed #0d6efd;
        margin: 2px 0 !important;
        opacity: 0.45;
    }
    .equipo-registrado-item {
        border: 1px solid #dee2e6;
        border-radius: 6px;
        background: white;
        transition: all 0.2s;
    }
    .equipo-registrado-item:hover {
        background-color: #f8f9fa;
        border-color: #0d6efd;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }
    .equipo-registrado-item.selected {
        background-color: #e7f3ff;
        border-color: #0d6efd;
        border-width: 2px;
    }
    .equipo-registrado-item > div:first-child:hover {
        color: #0d6efd;
    }
    /* Disponibles ~52% | Inscritos ~46% (izquierda +20% frente a 43%; formulario arriba en columna izquierda) */
    .page-inscripcion-sitio .row-inscripcion-dos-columnas {
        display: flex;
        flex-direction: row;
        flex-wrap: nowrap;
        gap: 0.75rem;
        align-items: stretch;
    }
    @media (max-width: 991px) {
        .page-inscripcion-sitio .row-inscripcion-dos-columnas {
            flex-wrap: wrap;
        }
        .page-inscripcion-sitio .row-inscripcion-dos-columnas .col-disponibles,
        .page-inscripcion-sitio .row-inscripcion-dos-columnas .col-insc-equipos {
            flex: 0 0 100% !important;
            max-width: 100% !important;
        }
    }
    @media (min-width: 992px) {
        .page-inscripcion-sitio .row-inscripcion-dos-columnas .col-disponibles {
            flex: 0 0 calc(51.6% - 0.375rem) !important;
            max-width: calc(51.6% - 0.375rem) !important;
        }
        .page-inscripcion-sitio .row-inscripcion-dos-columnas .col-insc-equipos {
            flex: 0 0 calc(46.4% - 0.375rem) !important;
            max-width: calc(46.4% - 0.375rem) !important;
        }
    }
    .page-inscripcion-sitio .row-inscripcion-dos-columnas .col-disponibles {
        background: linear-gradient(180deg, #e8f4fc 0%, #f0f7ff 100%);
        border-radius: 0.5rem;
        padding: 0.5rem;
        min-width: 0;
    }
    .page-inscripcion-sitio .row-inscripcion-dos-columnas .col-insc-equipos {
        background: linear-gradient(180deg, #e8f5e9 0%, #f1faf1 100%);
        border-radius: 0.5rem;
        padding: 0.5rem;
        min-width: 0;
    }
    .page-inscripcion-sitio .inscripcion-stats-sobre-inscritos {
        padding-bottom: 0.4rem;
        margin-bottom: 0.35rem;
        border-bottom: 1px solid rgba(25, 135, 84, 0.22);
    }
    .card-formulario-inscripcion {
        background: linear-gradient(180deg, #e0f7fa 0%, #b2ebf2 55%, #e0f7fa 100%);
        border-color: #4dd0e1 !important;
        border-width: 2px !important;
    }
    .card-formulario-inscripcion .card-formulario-inscripcion-body {
        max-height: min(48vh, 520px);
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0.45rem 0.55rem !important;
        display: flex;
        flex-direction: column;
    }
    .card-formulario-inscripcion #formEquipo {
        display: flex;
        flex-direction: column;
        min-height: 0;
        flex: 1 1 auto;
        overflow: hidden;
    }
    .card-formulario-inscripcion .formulario-equipo-dos-filas {
        flex-shrink: 0;
        margin-bottom: 0.35rem !important;
    }
    .card-formulario-inscripcion #jugadores-container {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
    }
    /* Disponibles: texto negro legible */
    .col-disponibles .card-panel-disponibles,
    .col-disponibles .card-panel-disponibles .card-body,
    .col-disponibles .search-box,
    .col-disponibles .search-box label,
    .col-disponibles .search-box small,
    .col-disponibles .jugador-item,
    .col-disponibles .jugador-item .small,
    .col-disponibles .jugador-item span,
    .col-disponibles .lista-jugadores-encabezado,
    .col-disponibles .lista-jugadores-encabezado span,
    .col-disponibles .jugador-col-id,
    .col-disponibles .jugador-col-cedula,
    .col-disponibles .jugador-col-nombre {
        color: #000 !important;
    }
    .col-disponibles .jugador-item,
    .col-disponibles .jugador-item span { font-weight: 500 !important; }
    .col-disponibles .search-box small { font-weight: 500; }
    .col-disponibles .lista-jugadores-encabezado { font-weight: 600 !important; }
    /* Columnas alineadas: ID | Cédula | Nombre */
    .lista-jugadores-grid {
        display: grid;
        grid-template-columns: minmax(3.25rem, 4.5rem) minmax(6.75rem, 9.5rem) minmax(0, 1fr);
        gap: 0.25rem 0.65rem;
        align-items: center;
        padding: 0.4rem 0.75rem;
        width: 100%;
        box-sizing: border-box;
    }
    .lista-jugadores-encabezado {
        border-bottom: 2px solid #dee2e6;
        background: #f1f3f5;
        font-weight: 600;
        color: #1a1a1a;
        font-size: calc(0.8125rem * var(--fs-scale));
        letter-spacing: 0.02em;
        text-transform: uppercase;
        position: sticky;
        top: 0;
        z-index: 5;
    }
    .lista-jugadores-encabezado span:nth-child(1) { text-align: right; }
    .lista-jugadores-encabezado span:nth-child(2) { text-align: left; }
    .lista-jugadores-encabezado span:nth-child(3) { text-align: left; }
    .jugador-item .jugador-item-fila { padding: 0.35rem 0.75rem; }
    .jugador-col-id,
    .jugador-col-cedula,
    .jugador-col-nombre {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: calc(0.875rem * var(--fs-scale));
        line-height: 1.35;
    }
    .jugador-col-id {
        text-align: right;
        font-variant-numeric: tabular-nums;
        font-weight: 600;
        color: #000;
    }
    .jugador-col-cedula {
        text-align: left;
        font-variant-numeric: tabular-nums;
        font-weight: 500;
        color: #000;
    }
    .jugador-col-nombre {
        text-align: left;
        font-weight: 500;
        color: #000;
    }
    .col-disponibles .jugador-col-id,
    .col-disponibles .jugador-col-cedula,
    .col-disponibles .jugador-col-nombre {
        color: #000 !important;
    }
    /* Club + nombre equipo: misma línea, mismo alto */
    .fila-club-nombre-equipo {
        display: flex;
        flex-wrap: nowrap;
        align-items: flex-end;
        gap: 0.5rem;
        width: 100%;
        margin-bottom: 0.75rem;
    }
    .fila-club-nombre-equipo .campo-club,
    .fila-club-nombre-equipo .campo-nombre-equipo {
        flex: 1 1 50%;
        min-width: 0;
    }
    .fila-club-nombre-equipo .form-label { margin-bottom: 0.15rem; }
    /* Dos filas: (1) club + código + Guardar · (2) nombre + Nueva */
    .formulario-equipo-dos-filas .fila-form-equipo-1 .btn,
    .formulario-equipo-dos-filas .fila-form-equipo-2 .btn {
        white-space: nowrap;
        padding: 0.2rem 0.45rem;
        font-size: calc(0.75rem * var(--fs-scale));
    }
    .formulario-equipo-dos-filas #wrap_codigo_equipo_barra {
        margin-bottom: 0.15rem;
    }
    .formulario-equipo-dos-filas #wrap_codigo_equipo_barra .badge {
        font-size: calc(0.7rem * var(--fs-scale)) !important;
        padding: 0.2rem 0.35rem !important;
    }
    @media (max-width: 576px) {
        .formulario-equipo-dos-filas .fila-form-equipo-1 .campo-club,
        .formulario-equipo-dos-filas .fila-form-equipo-2 .campo-nombre-equipo {
            flex: 1 1 100%;
        }
        .formulario-equipo-dos-filas .fila-form-equipo-1,
        .formulario-equipo-dos-filas .fila-form-equipo-2 {
            justify-content: flex-end;
        }
    }
    .card-formulario-inscripcion #club_id.form-select,
    .card-formulario-inscripcion #nombre_equipo.form-control {
        min-height: 2.35rem !important;
        height: 2.35rem !important;
        padding: 0.4rem 0.5rem !important;
        font-size: calc(0.875rem * var(--fs-scale)) !important;
        line-height: 1.3 !important;
        box-sizing: border-box !important;
        font-weight: 500 !important;
        color: #1a1a1a !important;
    }
    .jugador-item { padding: 2px 0 !important; font-size: calc(0.875rem * var(--fs-scale)); line-height: 1.35; }
    .fila-jugador-compacta {
        margin-bottom: 0.35rem !important;
        align-items: center !important;
        min-height: 0;
    }
    /* Controles compactos (no club/nombre ni filas jugador: tienen reglas propias) */
    .card-formulario-inscripcion .form-control-sm:not(.jugador-id-usuario):not(.jugador-cedula):not(.jugador-nombre),
    .card-formulario-inscripcion .form-select-sm:not(#club_id) {
        padding: 0.08rem 0.28rem !important;
        font-size: calc(0.8125rem * var(--fs-scale)) !important;
        line-height: 1.15 !important;
        min-height: calc(0.72em + 0.16rem) !important;
        font-weight: 500 !important;
        color: #1a1a1a !important;
    }
    /* Filas jugador compactas para caber en viewport sin scroll global */
    .card-formulario-inscripcion .fila-jugador-compacta {
        margin-bottom: 0.15rem !important;
    }
    .card-formulario-inscripcion .fila-jugador-compacta .jugador-id-usuario,
    .card-formulario-inscripcion .fila-jugador-compacta .jugador-cedula,
    .card-formulario-inscripcion .fila-jugador-compacta .jugador-nombre {
        padding: 0.4rem 0.5rem !important;
        font-size: calc(0.9375rem * var(--fs-scale)) !important;
        line-height: 1.35 !important;
        min-height: 2.45rem !important;
        height: 2.45rem !important;
        box-sizing: border-box !important;
        font-weight: 500 !important;
        color: #1a1a1a !important;
    }
    .card-formulario-inscripcion .fila-jugador-compacta .jugador-id-usuario {
        flex: 0 0 4.75rem !important;
        width: 4.75rem !important;
        min-width: 4.75rem !important;
        max-width: 5.1rem !important;
        padding: 0.35rem 0.2rem !important;
        font-size: calc(0.8125rem * var(--fs-scale)) !important;
        text-align: center;
        font-weight: 700 !important;
    }
    .fila-jugador-compacta .wrap-inputs-jugador {
        display: flex !important;
        flex: 0 0 80% !important;
        width: 80% !important;
        max-width: 80% !important;
        min-width: 0;
        align-items: center;
        gap: 0.12rem;
    }
    .fila-jugador-compacta.row {
        flex-wrap: nowrap;
    }
    @media (max-width: 576px) {
        .fila-jugador-compacta.row { flex-wrap: wrap; }
        .fila-jugador-compacta .wrap-inputs-jugador {
            flex: 0 0 100% !important;
            width: 100% !important;
            max-width: 100% !important;
        }
    }
    .fila-jugador-compacta .input-id-usuario {
        flex: 0 0 4.75rem !important;
        min-width: 4.75rem;
        max-width: 5.1rem;
    }
    .fila-jugador-compacta .input-nacionalidad {
        flex: 0 0 4.75rem;
        min-width: 4.75rem;
        max-width: 5.25rem;
        padding: 0.4rem 0.35rem !important;
        text-align: center;
        font-weight: 700;
    }
    .fila-jugador-compacta .input-cedula {
        flex: 6.656 1 0;
        min-width: 0;
        max-width: none;
    }
    .card-formulario-inscripcion .fila-jugador-compacta .jugador-nacionalidad {
        min-height: 2.45rem !important;
        height: 2.45rem !important;
        font-size: calc(0.9375rem * var(--fs-scale)) !important;
        font-weight: 700 !important;
    }
    .jugador-cedula.cedula-lista-nac {
        border-color: #ffc107 !important;
        box-shadow: 0 0 0 0.1rem rgba(255, 193, 7, 0.35);
    }
    .jugador-nacionalidad.nac-disparar-busqueda {
        border-color: #0d6efd !important;
        box-shadow: 0 0 0 0.15rem rgba(13, 110, 253, 0.35);
    }
    .jugador-cedula.is-buscando {
        background-image: linear-gradient(90deg, rgba(13,110,253,0.08) 0%, rgba(13,110,253,0.2) 50%, rgba(13,110,253,0.08) 100%);
        background-size: 200% 100%;
        animation: cedula-buscando 0.9s linear infinite;
    }
    .jugador-cedula.border-success {
        border-color: #198754 !important;
        box-shadow: 0 0 0 0.1rem rgba(25, 135, 84, 0.25);
    }
    @keyframes cedula-buscando {
        0% { background-position: 100% 0; }
        100% { background-position: -100% 0; }
    }
    .fila-jugador-compacta .input-nombre-jug {
        flex: 15.616 1 0;
        min-width: 0;
        max-width: none;
    }
    .fila-jugador-datos-extra {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        margin-top: 0.35rem;
        width: 100%;
    }
    .fila-jugador-datos-extra .jugador-telefono,
    .fila-jugador-datos-extra .jugador-email {
        flex: 1 1 calc(50% - 0.2rem);
        min-width: 7rem;
        min-height: 2.45rem !important;
        height: 2.45rem !important;
        padding: 0.4rem 0.5rem !important;
        font-size: calc(0.9375rem * var(--fs-scale)) !important;
        box-sizing: border-box !important;
    }
    .pareja-jugadores-stack .pareja-integrante-card {
        margin-bottom: 0.5rem;
    }
    .pareja-jugadores-stack .pareja-integrante-card:last-child {
        margin-bottom: 0;
    }
    /* Parejas: una fila visual por pareja de mesa (2 integrantes); sin línea separadora entre ellos dentro del bloque */
    .fila-pareja-bloque {
        margin-bottom: 0.35rem;
        padding-bottom: 0.25rem;
        border-bottom: 1px dashed rgba(25, 135, 84, 0.28);
    }
    .fila-pareja-bloque:last-of-type {
        border-bottom: none;
        margin-bottom: 0;
        padding-bottom: 0;
    }
    .fila-pareja-bloque .pareja-integrante-card {
        background: rgba(255, 255, 255, 0.6);
        border: 1px solid rgba(25, 135, 84, 0.2);
        border-radius: 0.4rem;
        padding: 0.35rem 0.45rem;
        height: 100%;
    }
    .fila-pareja-bloque .fila-jugador-compacta .wrap-inputs-jugador {
        flex: 1 1 auto !important;
        width: auto !important;
        max-width: none !important;
    }
    .fila-pareja-bloque .fila-jugador-compacta.row,
    .fila-pareja-bloque .fila-jugador-compacta.d-flex {
        flex-wrap: nowrap;
    }
    @media (max-width: 767px) {
        .fila-pareja-bloque .fila-jugador-compacta.d-flex {
            flex-wrap: wrap;
        }
    }
    .equipo-sidebar-item {
        border: 1px solid #dee2e6;
        border-radius: 6px;
        margin-bottom: 0.5rem;
        background: #fff;
    }
    .equipo-sidebar-header {
        padding: 0.4rem 0.5rem;
        cursor: pointer;
        font-size: calc(0.875rem * var(--fs-scale));
        font-weight: 600;
        color: #1a1a1a;
    }
    .equipo-sidebar-header:hover { background: #f8f9fa; }
    .equipo-sidebar-header .btn { cursor: pointer; font-weight: 700; }
    .equipo-sidebar-integrantes {
        font-size: calc(0.8125rem * var(--fs-scale));
        font-weight: 500;
        color: #1a1a1a;
        padding: 0.35rem 0.35rem 0.5rem;
        border-top: 1px dashed #e9ecef;
    }
    .equipo-sidebar-integrantes .lista-integrantes-encabezado {
        position: static;
        font-size: calc(0.6875rem * var(--fs-scale));
        padding: 0.3rem 0.75rem;
        margin-bottom: 0;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }
    .equipo-sidebar-integrantes .integrante-fila {
        padding: 0.3rem 0.75rem;
        border-bottom: 1px solid #f0f0f0;
    }
    .equipo-sidebar-integrantes .integrante-fila:last-child { border-bottom: none; }
    .equipo-sidebar-integrantes .integrantes-vacio {
        padding: 0.35rem 0.75rem;
        color: #555;
    }
    #wrap_codigo_equipo_barra { min-height: 1.5rem; }
    .btn-editar-equipo-form { font-size: calc(0.7rem * var(--fs-scale)); padding: 0.1rem 0.35rem; font-weight: 700; }
    .page-inscripcion-sitio .card-panel-disponibles .card-header h6 {
        font-size: calc(0.9375rem * var(--fs-scale)) !important;
        font-weight: 600 !important;
        letter-spacing: 0.01em;
    }
    .page-inscripcion-sitio .col-insc-equipos .card-header h6,
    .page-inscripcion-sitio .col-insc-equipos .card-header small {
        font-size: calc(0.875rem * var(--fs-scale)) !important;
        font-weight: 600 !important;
        color: #fff !important;
    }
</style>

<div class="container-fluid py-4 page-inscripcion-sitio">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?php echo $base_url; ?>">Gestión de Torneos</a></li>
            <li class="breadcrumb-item"><a href="<?php echo $base_url . ($use_standalone ? '?' : '&'); ?>action=panel&torneo_id=<?php echo $torneo['id']; ?>"><?php echo htmlspecialchars($torneo['nombre']); ?></a></li>
            <li class="breadcrumb-item active">Inscribir en Sitio</li>
        </ol>
    </nav>

    <!-- Header -->
    <div class="card mb-4 border-0 shadow-sm">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap">
                <div>
                    <h2 class="h4 mb-0">
                        <i class="fas fa-user-plus text-warning me-2"></i>Inscribir <?php echo $etiqueta_equipo; ?> en Sitio
                    </h2>
                </div>
                <div class="mt-2 mt-md-0 d-flex flex-wrap gap-2 align-items-center justify-content-end">
                    <button type="button" class="btn btn-warning text-dark" id="btnAbrirFormularioInscripcion"
                            aria-controls="collapseFormInscripcion"
                            title="Abrir el formulario de inscripción">
                        <i class="fas fa-edit me-1"></i>Inscribir <?php echo htmlspecialchars($etiqueta_equipo); ?>
                    </button>
                    <a href="<?php echo $base_url . ($use_standalone ? '?' : '&'); ?>action=panel&torneo_id=<?php echo $torneo['id']; ?>" 
                       class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Retornar al Panel
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Bloque superior: izquierda club+nombre | derecha formulario jugadores -->
    <div id="bloqueFormularioInscripcion" class="mb-2">
        <div class="card border-info shadow-sm card-formulario-inscripcion" role="region" aria-label="Inscripción de <?php echo htmlspecialchars($etiqueta_equipo, ENT_QUOTES, 'UTF-8'); ?> en sitio">
            <div id="collapseFormInscripcion" class="collapse show">
                <div class="card-body card-formulario-inscripcion-body">
                <?php if ($torneo_iniciado): ?>
                    <div class="alert alert-warning py-1 px-2 mb-2 small">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        El torneo ya inició (hay rondas generadas). No se permiten nuevas inscripciones de <?php echo strtolower($etiqueta_equipos); ?>.
                    </div>
                <?php endif; ?>
                <form id="formEquipo">
                    <?php require_once __DIR__ . '/../../config/csrf.php'; ?>
                    <input type="hidden" name="csrf_token" value="<?php echo CSRF::token(); ?>">
                    <input type="hidden" id="equipo_id" name="equipo_id" value="">
                    <input type="hidden" id="torneo_id" name="torneo_id" value="<?php echo $torneo['id']; ?>">
                    <input type="hidden" id="codigo_club_prefijo" name="codigo_club_prefijo" value="">
                    <input type="hidden" id="codigo_equipo" name="codigo_equipo" value="">

                    <div class="row row-inscripcion-superior g-2 g-lg-3">
                        <!-- Izquierda: club y nombre de la pareja -->
                        <div class="col-12 col-lg-4 col-bloque-club-nombre">
                            <div class="campo-club mb-2">
                                <div class="d-flex align-items-center justify-content-between gap-1 mb-0">
                                    <label class="form-label small mb-0" for="club_id">Club *</label>
                                    <button type="button"
                                            class="btn btn-link btn-sm py-0 px-1 text-decoration-none d-none"
                                            id="btn_cambiar_club"
                                            onclick="desbloquearSelectorClub()">
                                        Cambiar club
                                    </button>
                                </div>
                                <div id="club_nombre_fijo"
                                     class="form-control form-control-sm bg-light fw-semibold d-none"
                                     aria-hidden="true"></div>
                                <select id="club_id" name="club_id" class="form-select form-select-sm w-100" required>
                                    <option value="">Seleccionar club *</option>
                                    <?php if (!empty($clubes_disponibles)): ?>
                                        <?php foreach ($clubes_disponibles as $club): ?>
                                            <option value="<?php echo $club['id']; ?>"
                                                    data-codigo-prefijo="<?php echo htmlspecialchars((string)($club['codigo_prefijo'] ?? $club['id']), ENT_QUOTES, 'UTF-8'); ?>"
                                                    <?php echo ((int)($club['id'] ?? 0) === $club_default_id) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($club['nombre']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="" disabled>No hay clubes disponibles</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="campo-nombre-equipo mb-2">
                                <label class="form-label small mb-0" for="nombre_equipo">Nombre de la <?php echo strtolower($etiqueta_equipo); ?><?php echo $es_parejas ? ' (opcional)' : ' *'; ?></label>
                                <input type="text"
                                       id="nombre_equipo"
                                       name="nombre_equipo"
                                       class="form-control form-control-sm w-100"
                                       <?php echo $es_parejas ? '' : 'required '; ?>
                                       placeholder="<?php echo $es_parejas ? 'Opcional' : 'Nombre del ' . $etiqueta_equipo . ' *'; ?>">
                            </div>
                            <div id="wrap_codigo_equipo_barra" class="d-flex align-items-center gap-2 mb-2" style="visibility:hidden;" aria-hidden="true">
                                <span class="small fw-bold mb-0" style="color:#006064;">Código</span>
                                <span id="codigo_equipo_visible" class="badge bg-secondary fs-6 px-2 py-1"></span>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="submit" class="btn btn-success btn-sm" id="btnGuardarEquipo" <?= $torneo_iniciado ? 'disabled' : '' ?>>
                                    <i class="fas fa-save me-1"></i>Guardar <?php echo $etiqueta_equipo; ?>
                                </button>
                                <button type="button" class="btn btn-secondary btn-sm" onclick="limpiarFormulario()" <?= $torneo_iniciado ? 'disabled' : '' ?>>
                                    <i class="fas fa-redo me-1"></i>Nueva <?php echo $etiqueta_equipo; ?>
                                </button>
                            </div>
                            <?php if (empty($clubes_disponibles) && !empty($is_admin_club ?? false)): ?>
                                <small class="text-muted d-block mt-2">
                                    <a href="<?php echo htmlspecialchars(function_exists('AppHelpers') ? AppHelpers::dashboard('home') : 'index.php?page=home'); ?>">Registrar asociación</a>
                                </small>
                            <?php endif; ?>
                        </div>

                        <!-- Derecha: formulario de inscripción (jugadores) -->
                        <div class="col-12 col-lg-8 col-bloque-form-jugadores">
                            <div id="jugadores-container">
                                <?php if ($es_parejas): ?>
                                <p class="small text-muted mb-2"><i class="fas fa-info-circle me-1 text-success"></i>Escriba <strong>cédula</strong> (mín. 6 dígitos) y luego seleccione <strong>Nac.</strong> — la búsqueda se dispara al elegir nacionalidad (usuarios → auxiliar → registro manual).</p>
                                <div class="pareja-jugadores-stack">
                                    <div class="col-12 d-flex align-items-center gap-2 flex-wrap pb-1 mb-1">
                                        <span class="badge bg-success">Pareja</span>
                                        <span class="small text-muted mb-0">Jugador 1 arriba · Jugador 2 abajo</span>
                                    </div>
                                    <?php for ($i = 1; $i <= 2; $i++) : ?>
                                    <div class="col-12">
                                        <div class="pareja-integrante-card">
                                            <div class="d-flex align-items-center justify-content-between mb-1 flex-wrap gap-1">
                                                <span class="small fw-bold text-success mb-0">Jugador <?php echo $i; ?></span>
                                                <?php if ($i === 1) : ?>
                                                <span class="badge bg-warning text-dark" style="font-size:0.65rem;">Capitán</span>
                                                <?php endif; ?>
                                            </div>
                                            <input type="hidden"
                                                   id="es_capitan_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][es_capitan]"
                                                   value="<?php echo $i == 1 ? '1' : '0'; ?>">
                                            <div class="fila-jugador-compacta w-100" data-posicion="<?php echo $i; ?>" data-jugador-asignado="">
                                                <div class="d-flex align-items-center flex-nowrap gap-1 w-100">
                                                    <div class="wrap-inputs-jugador flex-grow-1 min-w-0 d-flex flex-nowrap align-items-center">
                                                        <input type="text"
                                                               class="form-control form-control-sm jugador-id-usuario input-id-usuario"
                                                               id="jugador_id_usuario_<?php echo $i; ?>"
                                                               placeholder="ID"
                                                               readonly
                                                               style="background-color: #e9ecef; font-weight: bold;">
                                                        <input type="hidden"
                                                               id="jugador_id_usuario_h_<?php echo $i; ?>"
                                                               name="jugadores[<?php echo $i; ?>][id_usuario]">
                                                        <input type="hidden"
                                                               id="jugador_sexo_<?php echo $i; ?>"
                                                               name="jugadores[<?php echo $i; ?>][sexo]">
                                                        <input type="hidden"
                                                               id="jugador_fechnac_<?php echo $i; ?>"
                                                               name="jugadores[<?php echo $i; ?>][fechnac]">
                                                        <input type="text"
                                                               class="form-control form-control-sm jugador-cedula input-cedula"
                                                               id="jugador_cedula_<?php echo $i; ?>"
                                                               name="jugadores[<?php echo $i; ?>][cedula]"
                                                               placeholder="Cédula"
                                                               inputmode="numeric"
                                                               autocomplete="off"
                                                               maxlength="12"
                                                               data-posicion="<?php echo $i; ?>"
                                                               onfocus="limpiarDatosFilaAlEntrarCedula(<?php echo $i; ?>)"
                                                               oninput="programarEntradaCedulaFormulario(this)"
                                                               onkeydown="if(event.key==='Enter'){event.preventDefault();ejecutarBusquedaCedulaEnter(this);}"
                                                               style="background-color: #fff;">
                                                    <select class="form-select form-select-sm jugador-nacionalidad input-nacionalidad"
                                                            id="jugador_nacionalidad_<?php echo $i; ?>"
                                                            data-posicion="<?php echo $i; ?>"
                                                            title="Nacionalidad — dispara la búsqueda"
                                                            aria-label="Nacionalidad jugador <?php echo $i; ?>"
                                                            onchange="ejecutarBusquedaPorNacionalidad(<?php echo $i; ?>)">
                                                            <option value="" selected disabled>Nac.</option>
                                                            <option value="V">V</option>
                                                            <option value="E">E</option>
                                                            <option value="J">J</option>
                                                            <option value="P">P</option>
                                                        </select>
                                                        <input type="hidden"
                                                               class="jugador-id-inscrito"
                                                               id="jugador_id_inscrito_<?php echo $i; ?>"
                                                               name="jugadores[<?php echo $i; ?>][id_inscrito]">
                                                        <input type="text"
                                                               class="form-control form-control-sm jugador-nombre input-nombre-jug"
                                                               id="jugador_nombre_<?php echo $i; ?>"
                                                               name="jugadores[<?php echo $i; ?>][nombre]"
                                                               placeholder="Nombre (auto o manual)"
                                                               readonly
                                                               style="background-color: #e9ecef;"
                                                               oninput="validarFormulario()">
                                                    </div>
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-danger py-0 px-1 flex-shrink-0"
                                                            onclick="limpiarJugadorYDevolver(<?php echo $i; ?>)"
                                                            title="Quitar"
                                                            id="btn_limpiar_<?php echo $i; ?>"
                                                            style="display: none; font-size:0.7rem;"
                                                            disabled>
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                                <div class="fila-jugador-datos-extra">
                                                    <input type="text"
                                                           class="form-control form-control-sm jugador-telefono"
                                                           id="jugador_telefono_<?php echo $i; ?>"
                                                           name="jugadores[<?php echo $i; ?>][telefono]"
                                                           placeholder="Teléfono"
                                                           inputmode="tel"
                                                           autocomplete="off"
                                                           readonly
                                                           style="background-color: #e9ecef;"
                                                           oninput="validarFormulario()">
                                                    <input type="email"
                                                           class="form-control form-control-sm jugador-email"
                                                           id="jugador_email_<?php echo $i; ?>"
                                                           name="jugadores[<?php echo $i; ?>][email]"
                                                           placeholder="Email"
                                                           autocomplete="off"
                                                           readonly
                                                           style="background-color: #e9ecef;"
                                                           oninput="validarFormulario()">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endfor; ?>
                                </div>
                                <?php else: ?>
                                <?php for ($i = 1; $i <= $jugadores_por_equipo; $i++): ?>
                                    <div class="row g-1 align-items-center fila-jugador-compacta" data-posicion="<?php echo $i; ?>" data-jugador-asignado="">
                                        <div class="col-auto text-center pe-0" style="width:1.5rem;">
                                            <?php if ($i == 1): ?>
                                                <span class="badge bg-warning text-dark" style="font-size:0.65rem;">★</span>
                                            <?php else: ?>
                                                <span class="small"><?php echo $i; ?></span>
                                            <?php endif; ?>
                                            <input type="hidden"
                                                   id="es_capitan_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][es_capitan]"
                                                   value="<?php echo $i == 1 ? '1' : '0'; ?>">
                                        </div>
                                        <div class="col px-1 min-w-0 wrap-inputs-jugador flex-shrink-0">
                                            <input type="text"
                                                   class="form-control form-control-sm jugador-id-usuario input-id-usuario"
                                                   id="jugador_id_usuario_<?php echo $i; ?>"
                                                   placeholder="ID"
                                                   readonly
                                                   style="background-color: #e9ecef; font-weight: bold;">
                                            <input type="hidden"
                                                   id="jugador_id_usuario_h_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][id_usuario]">
                                            <input type="hidden"
                                                   id="jugador_sexo_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][sexo]">
                                            <input type="hidden"
                                                   id="jugador_fechnac_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][fechnac]">
                                            <input type="text"
                                                   class="form-control form-control-sm jugador-cedula input-cedula"
                                                   id="jugador_cedula_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][cedula]"
                                                   placeholder="Cédula"
                                                   inputmode="numeric"
                                                   autocomplete="off"
                                                   maxlength="12"
                                                   data-posicion="<?php echo $i; ?>"
                                                   onfocus="limpiarDatosFilaAlEntrarCedula(<?php echo $i; ?>)"
                                                   oninput="programarEntradaCedulaFormulario(this)"
                                                   onkeydown="if(event.key==='Enter'){event.preventDefault();ejecutarBusquedaCedulaEnter(this);}"
                                                   style="background-color: #fff;">
                                            <select class="form-select form-select-sm jugador-nacionalidad input-nacionalidad"
                                                    id="jugador_nacionalidad_<?php echo $i; ?>"
                                                    data-posicion="<?php echo $i; ?>"
                                                    title="Nacionalidad — dispara la búsqueda"
                                                    aria-label="Nacionalidad"
                                                    onchange="ejecutarBusquedaPorNacionalidad(<?php echo $i; ?>)">
                                                <option value="" selected disabled>Nac.</option>
                                                <option value="V">V</option>
                                                <option value="E">E</option>
                                                <option value="J">J</option>
                                                <option value="P">P</option>
                                            </select>
                                            <input type="hidden"
                                                   class="jugador-id-inscrito"
                                                   id="jugador_id_inscrito_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][id_inscrito]">
                                            <input type="text"
                                                   class="form-control form-control-sm jugador-nombre input-nombre-jug"
                                                   id="jugador_nombre_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][nombre]"
                                                   placeholder="Nombre"
                                                   readonly
                                                   style="background-color: #e9ecef;"
                                                   oninput="validarFormulario()">
                                        </div>
                                        <div class="col-12 px-1 fila-jugador-datos-extra">
                                            <input type="text"
                                                   class="form-control form-control-sm jugador-telefono"
                                                   id="jugador_telefono_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][telefono]"
                                                   placeholder="Teléfono"
                                                   inputmode="tel"
                                                   autocomplete="off"
                                                   readonly
                                                   style="background-color: #e9ecef;"
                                                   oninput="validarFormulario()">
                                            <input type="email"
                                                   class="form-control form-control-sm jugador-email"
                                                   id="jugador_email_<?php echo $i; ?>"
                                                   name="jugadores[<?php echo $i; ?>][email]"
                                                   placeholder="Email"
                                                   autocomplete="off"
                                                   readonly
                                                   style="background-color: #e9ecef;"
                                                   oninput="validarFormulario()">
                                        </div>
                                        <div class="col-auto ps-0">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger py-0 px-1"
                                                    onclick="limpiarJugadorYDevolver(<?php echo $i; ?>)"
                                                    title="Quitar"
                                                    id="btn_limpiar_<?php echo $i; ?>"
                                                    style="display: none; font-size:0.7rem;"
                                                    disabled>
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <?php if ($i < $jugadores_por_equipo): ?>
                                        <div class="separador-jugador mb-1" style="margin-top:0;"></div>
                                    <?php endif; ?>
                                <?php endfor; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Dos columnas: disponibles | inscritos -->
    <div class="row g-2 g-lg-3 row-inscripcion-dos-columnas">
        <div class="col-12 col-disponibles">
            <div class="card border-0 shadow-sm h-100 d-flex flex-column overflow-hidden card-panel-disponibles">
                <div class="card-header bg-primary text-white py-2">
                    <h6 class="mb-0">
                        <i class="fas fa-user-friends me-1"></i>Atletas disponibles
                    </h6>
                </div>
                <div class="search-box py-2">
                    <input type="text" id="searchJugadores" class="form-control form-control-sm <?php echo $es_parejas ? 'd-none' : ''; ?>" placeholder="Filtrar lista por ID, cédula o nombre..." disabled aria-hidden="<?php echo $es_parejas ? 'true' : 'false'; ?>">
                    <?php if (!$es_parejas): ?>
                    <small class="text-muted d-block mt-1">Filtro de la lista (la inscripción principal es por cédula en el formulario).</small>
                    <?php endif; ?>
                </div>

                <!-- Lista de Jugadores: parejas = siempre lista de entidad; equipos = lista o lazy -->
                <div class="card-body p-0" style="flex:1;min-height:0;overflow-y:auto;">
                    <?php if (!$es_parejas && $jugadores_lista_lazy): ?>
                        <div class="lista-jugadores-grid lista-jugadores-encabezado">
                            <span>ID</span><span>Céd.</span><span>Nombre</span>
                        </div>
                        <div id="listaJugadores"></div>
                    <?php elseif (empty($jugadores_disponibles)): ?>
                        <div class="text-center py-3 small">
                            <i class="fas fa-user-slash fa-2x mb-2 opacity-50"></i>
                            <p class="mb-0">Sin atletas disponibles</p>
                        </div>
                    <?php else: ?>
                        <div class="lista-jugadores-grid lista-jugadores-encabezado">
                            <span>ID</span><span>Céd.</span><span>Nombre</span>
                        </div>
                        <div id="listaJugadores">
                            <?php foreach ($jugadores_disponibles as $jugador): ?>
                                <div class="jugador-item <?= $torneo_iniciado ? 'disabled' : '' ?>" 
                                     data-nombre="<?php echo strtolower(htmlspecialchars($jugador['nombre'] ?? '')); ?>"
                                     data-cedula="<?php echo htmlspecialchars($jugador['cedula'] ?? ''); ?>"
                                     data-id-usuario="<?php echo $jugador['id_usuario'] ?? ''; ?>"
                                     data-id="<?php echo $jugador['id'] ?? ''; ?>"
                                     data-jugador='<?php echo htmlspecialchars(json_encode($jugador, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'
                                     <?php if (!$torneo_iniciado): ?>
                                     onclick="seleccionarJugador(this)"
                                     <?php endif; ?>
                                     style="cursor: <?= $torneo_iniciado ? 'not-allowed' : 'pointer' ?>;">
                                    <div class="lista-jugadores-grid jugador-item-fila">
                                        <span class="jugador-col-id"><?php echo htmlspecialchars($jugador['id_usuario'] ?? '-'); ?></span>
                                        <span class="jugador-col-cedula"><?php echo htmlspecialchars($jugador['cedula'] ?? 'Sin cédula'); ?></span>
                                        <span class="jugador-col-nombre"><?php echo htmlspecialchars($jugador['nombre'] ?? 'Sin nombre'); ?></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Inscritos -->
        <div class="col-12 col-insc-equipos">
            <div class="inscripcion-stats-sobre-inscritos">
                <?php
                $torneo_inscripcion_badges_group_class = 'mb-0';
                require __DIR__ . '/../../resources/views/partials/torneo_inscripcion_badges_bs5.php';
                unset($torneo_inscripcion_badges_group_class);
                ?>
            </div>
            <div class="card border-0 shadow-sm equipo-sidebar-card h-100">
                <div class="card-header bg-success text-white py-2">
                    <h6 class="mb-0">
                        <i class="fas fa-users me-1"></i><?php echo $etiqueta_equipos; ?> inscritos (<?php echo count($equipos_registrados); ?>)
                    </h6>
                    <small class="opacity-75 fw-bold">Clic en la fila: mostrar / ocultar integrantes · «Editar» carga el formulario</small>
                </div>
                <div class="card-body p-2">
                    <?php if (empty($equipos_registrados)): ?>
                        <div class="text-center py-3 text-muted small">
                            <i class="fas fa-users-slash fa-2x mb-2 opacity-50"></i>
                            <p class="mb-0">Aún no hay <?php echo strtolower($etiqueta_equipos); ?></p>
                        </div>
                    <?php else: ?>
                        <div id="listaEquiposRegistrados">
                            <?php foreach ($equipos_registrados as $equipo):
                                $eid = (int)$equipo['id'];
                                $jugEq = $equipo['jugadores'] ?? [];
                                $collapseId = 'int-equipo-' . $eid;
                            ?>
                            <div class="equipo-sidebar-item equipo-registrado-item" data-equipo-id="<?php echo $eid; ?>">
                                <div class="equipo-sidebar-header d-flex align-items-center justify-content-between gap-1 flex-wrap"
                                     role="button" tabindex="0"
                                     data-collapse-target="<?php echo htmlspecialchars($collapseId, ENT_QUOTES, 'UTF-8'); ?>"
                                     aria-expanded="false" aria-controls="<?php echo $collapseId; ?>">
                                    <div class="flex-grow-1 min-w-0">
                                        <span class="badge bg-secondary"><?php echo htmlspecialchars($equipo['codigo_equipo']); ?></span>
                                        <span class="fw-semibold text-primary"><?php echo htmlspecialchars($equipo['nombre_equipo']); ?></span>
                                        <div style="font-size:calc(0.72rem * var(--fs-scale, 1.3));"><?php echo htmlspecialchars($equipo['nombre_club'] ?? ''); ?></div>
                                    </div>
                                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-editar-equipo-form"
                                                onclick="event.stopPropagation(); cargarEquipo(<?php echo $eid; ?>); window.enfocarPanelFormularioFlotante();"
                                                title="Cargar en formulario para editar">Editar</button>
                                        <span class="btn btn-sm btn-outline-secondary py-0 px-1 mb-0 integrantes-chevron" title="Mostrar/ocultar integrantes">
                                            <i class="fas fa-chevron-down small"></i>
                                        </span>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1"
                                                onclick="event.stopPropagation(); eliminarEquipo(<?php echo $eid; ?>, '<?php echo htmlspecialchars($equipo['nombre_equipo'], ENT_QUOTES); ?>')">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="collapse integrantes-collapse" id="<?php echo $collapseId; ?>">
                                    <div class="equipo-sidebar-integrantes">
                                        <?php if (empty($jugEq)): ?>
                                            <div class="integrantes-vacio">Sin jugadores en lista</div>
                                        <?php else: ?>
                                            <div class="lista-jugadores-grid lista-jugadores-encabezado lista-integrantes-encabezado">
                                                <span>ID</span><span>Céd.</span><span>Nombre</span>
                                            </div>
                                            <?php foreach ($jugEq as $j): ?>
                                                <div class="lista-jugadores-grid integrante-fila">
                                                    <span class="jugador-col-id"><?php $uid = (int)($j['id_usuario'] ?? 0); echo $uid > 0 ? $uid : '-'; ?></span>
                                                    <span class="jugador-col-cedula"><?php echo htmlspecialchars($j['cedula'] ?? '-'); ?></span>
                                                    <span class="jugador-col-nombre"><?php echo htmlspecialchars($j['nombre'] ?? 'Sin nombre'); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
<script>
window.enfocarPanelFormularioFlotante = function () {
    var col = document.getElementById('collapseFormInscripcion');
    var bloque = document.getElementById('bloqueFormularioInscripcion');
    if (col && typeof bootstrap !== 'undefined') {
        try {
            bootstrap.Collapse.getOrCreateInstance(col, { toggle: false }).show();
        } catch (e0) {}
    }
    if (bloque) {
        try {
            bloque.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (e) {}
    }
    requestAnimationFrame(function () {
        try {
            if (tieneClubSeleccionado()) {
                var ced = document.getElementById('jugador_cedula_1');
                if (ced && !ced.readOnly) {
                    ced.focus({ preventScroll: true });
                    return;
                }
            }
            var club = document.getElementById('club_id');
            if (club && !club.classList.contains('d-none') && !club.disabled) {
                club.focus({ preventScroll: true });
            }
        } catch (e2) {}
    });
};
const CLUB_DEFAULT_ID = <?php echo (int) $club_default_id; ?>;
const CLUB_AUTO_BLOQUEAR = <?php echo $club_auto_bloqueado ? 'true' : 'false'; ?>;
const JUGADORES_POR_EQUIPO = <?php echo $jugadores_por_equipo; ?>;
const ES_PAREJAS = <?php echo $es_parejas ? 'true' : 'false'; ?>;
const TORNEO_ID = <?php echo $torneo['id']; ?>;
const JUGADORES_LISTA_LAZY = <?php echo $jugadores_lista_lazy ? 'true' : 'false'; ?>;
const CEDULA_MIN_DIGITOS_BUSQUEDA = 6;
const debounceCedulaTimers = {};
const busquedaCedulaAbort = {};
const ultimoAvisoManualCedula = {};

function bloquearSelectorClub() {
    var sel = document.getElementById('club_id');
    var fijo = document.getElementById('club_nombre_fijo');
    var btn = document.getElementById('btn_cambiar_club');
    if (!sel || !sel.value) return;
    var opt = sel.options[sel.selectedIndex];
    if (fijo) {
        fijo.textContent = opt ? opt.textContent.trim() : '';
        fijo.classList.remove('d-none');
        fijo.setAttribute('aria-hidden', 'false');
    }
    sel.classList.add('d-none');
    sel.setAttribute('aria-hidden', 'true');
    if (btn) btn.classList.remove('d-none');
}

function desbloquearSelectorClub() {
    var sel = document.getElementById('club_id');
    var fijo = document.getElementById('club_nombre_fijo');
    var btn = document.getElementById('btn_cambiar_club');
    if (fijo) {
        fijo.classList.add('d-none');
        fijo.setAttribute('aria-hidden', 'true');
    }
    if (sel) {
        sel.classList.remove('d-none');
        sel.removeAttribute('aria-hidden');
        try { sel.focus(); } catch (e) {}
    }
    if (btn) btn.classList.add('d-none');
}

function aplicarClubPredeterminado() {
    var sel = document.getElementById('club_id');
    if (!sel) return;
    if (!sel.value) {
        if (CLUB_DEFAULT_ID > 0 && sel.querySelector('option[value="' + String(CLUB_DEFAULT_ID) + '"]')) {
            sel.value = String(CLUB_DEFAULT_ID);
        } else if (sel.options.length === 2) {
            sel.selectedIndex = 1;
        }
    }
    if (typeof syncCodigoClubPrefijo === 'function') {
        syncCodigoClubPrefijo();
    } else {
        var sel0 = document.getElementById('club_id');
        var hid0 = document.getElementById('codigo_club_prefijo');
        if (sel0 && hid0) {
            var opt0 = sel0.options[sel0.selectedIndex];
            hid0.value = opt0 ? (opt0.getAttribute('data-codigo-prefijo') || '') : '';
        }
    }
    if (CLUB_AUTO_BLOQUEAR && sel.value) {
        bloquearSelectorClub();
    }
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
}

window.desbloquearSelectorClub = desbloquearSelectorClub;

function nacionalidadFilaJugador(posicion) {
    const el = document.getElementById('jugador_nacionalidad_' + posicion);
    const v = (el && el.value) ? el.value.trim().toUpperCase() : '';
    return ['V', 'E', 'J', 'P'].indexOf(v) >= 0 ? v : '';
}

function cedulaSoloDigitos(raw) {
    return String(raw || '').replace(/\D/g, '');
}

function separarNacCedula(raw, nacDefault) {
    const t = String(raw || '').trim().toUpperCase();
    const m = t.match(/^([VEJP])(\d+)$/);
    if (m) {
        return { nacionalidad: m[1], digitos: m[2] };
    }
    return { nacionalidad: nacDefault || 'V', digitos: cedulaSoloDigitos(t) };
}

function limpiarDatosAsignacionFila(posicion, limpiarCedula) {
    const pos = String(posicion);
    const cedulaEl = document.getElementById('jugador_cedula_' + pos);
    clearTimeout(debounceCedulaTimers[pos]);
    delete debounceCedulaTimers[pos];
    if (busquedaCedulaAbort[pos]) {
        try { busquedaCedulaAbort[pos].abort(); } catch (e) {}
        delete busquedaCedulaAbort[pos];
    }
    const idInscritoEl = document.getElementById('jugador_id_inscrito_' + pos);
    const idUsuarioEl = document.getElementById('jugador_id_usuario_' + pos);
    const idUsuarioHEl = document.getElementById('jugador_id_usuario_h_' + pos);
    const nombreEl = document.getElementById('jugador_nombre_' + pos);
    const telEl = document.getElementById('jugador_telefono_' + pos);
    const emailEl = document.getElementById('jugador_email_' + pos);
    const sexoEl = document.getElementById('jugador_sexo_' + pos);
    const fechnacEl = document.getElementById('jugador_fechnac_' + pos);
    const btnLimpiar = document.getElementById('btn_limpiar_' + pos);
    const nacEl = document.getElementById('jugador_nacionalidad_' + pos);
    const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + pos + '"]');
    if (idInscritoEl) idInscritoEl.value = '';
    if (idUsuarioEl) idUsuarioEl.value = '';
    if (idUsuarioHEl) idUsuarioHEl.value = '';
    if (sexoEl) sexoEl.value = '';
    if (fechnacEl) fechnacEl.value = '';
    if (nombreEl) {
        nombreEl.value = '';
        nombreEl.readOnly = true;
        nombreEl.style.backgroundColor = '#e9ecef';
    }
    if (telEl) {
        telEl.value = '';
        telEl.readOnly = true;
        telEl.disabled = false;
        telEl.style.backgroundColor = '#e9ecef';
    }
    if (emailEl) {
        emailEl.value = '';
        emailEl.readOnly = true;
        emailEl.disabled = false;
        emailEl.style.backgroundColor = '#e9ecef';
    }
    if (btnLimpiar) {
        btnLimpiar.style.display = 'none';
        btnLimpiar.disabled = true;
    }
    if (fila) {
        fila.setAttribute('data-jugador-asignado', '');
        fila.removeAttribute('data-manual');
        fila.removeAttribute('data-ultimos-digitos');
    }
    if (limpiarCedula && nacEl) {
        nacEl.value = '';
    }
    if (cedulaEl) {
        cedulaEl.classList.remove('is-buscando', 'border-danger', 'border-success', 'cedula-lista-nac');
    }
    if (nacEl) {
        nacEl.classList.remove('nac-disparar-busqueda');
    }
    if (limpiarCedula && cedulaEl) {
        cedulaEl.value = '';
    }
    marcarEstadoBusquedaPorNac(pos);
    validarFormulario();
}

/** Al entrar al campo cédula no se borra lo escrito; solo se evita limpiar al pasar al siguiente jugador. */
function limpiarDatosFilaAlEntrarCedula(posicion) {
    const cedulaEl = document.getElementById('jugador_cedula_' + String(posicion));
    if (cedulaEl && cedulaEl.dataset.skipFocusClear === '1') {
        delete cedulaEl.dataset.skipFocusClear;
    }
}

function marcarEstadoBusquedaPorNac(posicion) {
    const pos = String(posicion);
    const ced = document.getElementById('jugador_cedula_' + pos);
    const nac = document.getElementById('jugador_nacionalidad_' + pos);
    if (!ced || !nac) return;
    const digitos = cedulaSoloDigitos(ced.value);
    const lista = digitos.length >= CEDULA_MIN_DIGITOS_BUSQUEDA;
    ced.classList.toggle('cedula-lista-nac', lista && !nac.value);
    nac.classList.toggle('nac-disparar-busqueda', lista && !nac.value);
}

/** Solo normaliza cédula y prepara fila; la búsqueda se dispara al seleccionar Nac. */
function programarEntradaCedulaFormulario(input) {
    const pos = String(input.getAttribute('data-posicion') || '');
    if (!pos) return;
    clearTimeout(debounceCedulaTimers[pos]);
    const digitos = cedulaSoloDigitos(input.value);
    if (input.value !== digitos) {
        input.value = digitos;
    }
    const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + pos + '"]');
    const nacEl = document.getElementById('jugador_nacionalidad_' + pos);
    if (fila) {
        const assigned = fila.getAttribute('data-jugador-asignado');
        const ultimosDigitos = fila.getAttribute('data-ultimos-digitos') || '';
        if (assigned || ultimosDigitos) {
            try {
                const prevDig = ultimosDigitos || cedulaSoloDigitos((assigned && JSON.parse(assigned).cedula) || '');
                if (prevDig && prevDig !== digitos) {
                    limpiarDatosAsignacionFila(pos, false);
                    if (nacEl) nacEl.value = '';
                }
            } catch (e) {
                if (ultimosDigitos && ultimosDigitos !== digitos) {
                    limpiarDatosAsignacionFila(pos, false);
                    if (nacEl) nacEl.value = '';
                }
            }
        }
        fila.setAttribute('data-ultimos-digitos', digitos);
    }
    validarFormulario();
    marcarEstadoBusquedaPorNac(pos);
    const prevLen = parseInt(fila?.getAttribute('data-ultima-long-ced') || '0', 10);
    if (fila) {
        fila.setAttribute('data-ultima-long-ced', String(digitos.length));
    }
    if (prevLen < CEDULA_MIN_DIGITOS_BUSQUEDA && digitos.length >= CEDULA_MIN_DIGITOS_BUSQUEDA && nacEl && !nacEl.value) {
        try { nacEl.focus({ preventScroll: true }); } catch (e) {}
    }
}

function programarBusquedaCedulaFormulario(input) {
    programarEntradaCedulaFormulario(input);
}

function ejecutarBusquedaCedulaEnter(input) {
    if (!input) return;
    const pos = String(input.getAttribute('data-posicion') || '');
    clearTimeout(debounceCedulaTimers[pos]);
    const nac = document.getElementById('jugador_nacionalidad_' + pos);
    const digitos = cedulaSoloDigitos(input.value);
    if (digitos.length < CEDULA_MIN_DIGITOS_BUSQUEDA) {
        return;
    }
    if (!nac || !nac.value) {
        marcarEstadoBusquedaPorNac(pos);
        try { nac.focus({ preventScroll: true }); } catch (e) {}
        return;
    }
    ejecutarBusquedaPorNacionalidad(pos);
}

/** Disparador único: seleccionar Nac. con cédula válida → usuarios → auxiliar → manual. */
function ejecutarBusquedaPorNacionalidad(posicion) {
    const pos = String(posicion);
    if (!tieneClubSeleccionado()) {
        Swal.fire({
            icon: 'warning',
            title: 'Atención',
            text: 'Primero seleccione el Club.',
            confirmButtonColor: '#3b82f6'
        });
        return;
    }
    const ced = document.getElementById('jugador_cedula_' + pos);
    const nacEl = document.getElementById('jugador_nacionalidad_' + pos);
    if (!ced || !nacEl) return;
    clearTimeout(debounceCedulaTimers[pos]);
    const digitos = cedulaSoloDigitos(ced.value);
    if (digitos.length < CEDULA_MIN_DIGITOS_BUSQUEDA) {
        Swal.fire({
            icon: 'info',
            title: 'Cédula incompleta',
            text: 'Escriba al menos ' + CEDULA_MIN_DIGITOS_BUSQUEDA + ' dígitos de cédula antes de seleccionar Nac.',
            confirmButtonColor: '#3b82f6'
        });
        try { ced.focus({ preventScroll: true }); } catch (e) {}
        return;
    }
    const nac = (nacEl.value || '').trim().toUpperCase();
    if (!nac || ['V', 'E', 'J', 'P'].indexOf(nac) < 0) {
        marcarEstadoBusquedaPorNac(pos);
        return;
    }
    delete ultimoAvisoManualCedula[pos];
    limpiarDatosAsignacionFila(pos, false);
    ced.value = digitos;
    nacEl.classList.remove('nac-disparar-busqueda');
    ced.classList.remove('cedula-lista-nac');
    const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + pos + '"]');
    if (fila) {
        fila.setAttribute('data-ultimos-digitos', digitos);
    }
    buscarJugadorPorCedula(ced, false);
}

function initBusquedaCedulaFormulario() {
    document.querySelectorAll('.jugador-cedula').forEach(function (el) {
        const pos = el.getAttribute('data-posicion');
        if (pos) marcarEstadoBusquedaPorNac(pos);
    });
}

window.limpiarDatosFilaAlEntrarCedula = limpiarDatosFilaAlEntrarCedula;
window.programarEntradaCedulaFormulario = programarEntradaCedulaFormulario;
window.programarBusquedaCedulaFormulario = programarBusquedaCedulaFormulario;
window.ejecutarBusquedaCedulaEnter = ejecutarBusquedaCedulaEnter;
window.ejecutarBusquedaPorNacionalidad = ejecutarBusquedaPorNacionalidad;

function fetchJsonBuscarJugador(url) {
    return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json, text/plain, */*' } });
}
/** Parsea JSON y lanza si HTTP error (evita asumir 200 con body HTML). */
async function fetchJsonBuscarJugadorParse(url) {
    const response = await fetchJsonBuscarJugador(url);
    const text = await response.text();
    let data = {};
    try {
        data = text ? JSON.parse(text) : {};
    } catch (e) {
        if (!response.ok) {
            throw new Error('Error del servidor (' + response.status + ')');
        }
        throw new Error('Respuesta no válida');
    }
    if (!response.ok) {
        throw new Error(data.message || ('Error HTTP ' + response.status));
    }
    return data;
}
/** Datos para editar: todo viene del servidor al cargar la página — sin fetch a obtener_equipo */
const EQUIPOS_EDITAR = <?php
$map = [];
foreach ($equipos_registrados as $eq) {
    $id = (int)($eq['id'] ?? 0);
    if ($id <= 0) {
        continue;
    }
    $map[(string)$id] = [
        'id' => $id,
        'codigo_equipo' => $eq['codigo_equipo'] ?? '',
        'nombre_equipo' => $eq['nombre_equipo'] ?? '',
        'id_club' => (int)($eq['id_club'] ?? 0),
        'club_nombre' => $eq['nombre_club'] ?? 'Sin Club',
        'jugadores' => array_values(array_map(static function ($j) {
            return [
                'id_inscrito' => (int)($j['id_inscrito'] ?? 0),
                'id_usuario' => (int)($j['id_usuario'] ?? 0),
                'cedula' => (string)($j['cedula'] ?? ''),
                'nombre' => (string)($j['nombre'] ?? ''),
            ];
        }, $eq['jugadores'] ?? [])),
    ];
}
echo json_encode($map, JSON_UNESCAPED_UNICODE);
?>;

// Validar formulario al cargar
function bootInscripcionSitioFormulario() {
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
    initBusquedaCedulaFormulario();
    var cedulaBuscarParejas = document.getElementById('cedula_buscar_parejas');
    if (cedulaBuscarParejas) {
        cedulaBuscarParejas.addEventListener('blur', buscarCedulaParejasGlobal);
    }
    /* Integrantes: despliegue/repliegue manual (evita fallos del toggle en cabecera con botones) */
    (function initToggleIntegrantes() {
        var lista = document.getElementById('listaEquiposRegistrados');
        if (!lista || typeof bootstrap === 'undefined') return;
        function chevron(header, abajo) {
            var i = header && header.querySelector('.integrantes-chevron i');
            if (!i) return;
            i.classList.remove('fa-chevron-down', 'fa-chevron-up');
            i.classList.add(abajo ? 'fa-chevron-down' : 'fa-chevron-up');
        }
        function syncAria(header, collapseEl) {
            var open = collapseEl.classList.contains('show');
            header.setAttribute('aria-expanded', open ? 'true' : 'false');
            chevron(header, !open);
        }
        lista.querySelectorAll('.integrantes-collapse').forEach(function (collapseEl) {
            var header = collapseEl.previousElementSibling;
            if (!header || !header.classList.contains('equipo-sidebar-header')) return;
            collapseEl.addEventListener('shown.bs.collapse', function () { syncAria(header, collapseEl); });
            collapseEl.addEventListener('hidden.bs.collapse', function () { syncAria(header, collapseEl); });
        });
        lista.addEventListener('click', function (e) {
            if (e.target.closest('.btn-editar-equipo-form')) return;
            if (e.target.closest('button.btn-outline-danger')) return;
            var header = e.target.closest('.equipo-sidebar-header');
            if (!header || !lista.contains(header)) return;
            var id = header.getAttribute('data-collapse-target');
            if (!id) return;
            var collapseEl = document.getElementById(id);
            if (!collapseEl) return;
            var inst = bootstrap.Collapse.getOrCreateInstance(collapseEl, { toggle: false });
            inst.toggle();
        });
        lista.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            var header = e.target.closest('.equipo-sidebar-header');
            if (!header || e.target.closest('button')) return;
            e.preventDefault();
            var id = header.getAttribute('data-collapse-target');
            var collapseEl = id && document.getElementById(id);
            if (collapseEl) bootstrap.Collapse.getOrCreateInstance(collapseEl, { toggle: false }).toggle();
        });
    })();
    document.getElementById('nombre_equipo').addEventListener('input', () => {
        validarFormulario();
        actualizarBloqueoSeleccionJugadores();
    });
    function syncCodigoClubPrefijo() {
        var sel = document.getElementById('club_id');
        var hid = document.getElementById('codigo_club_prefijo');
        if (!sel || !hid) return;
        var opt = sel.options[sel.selectedIndex];
        hid.value = opt ? (opt.getAttribute('data-codigo-prefijo') || '') : '';
    }
    syncCodigoClubPrefijo();
    aplicarClubPredeterminado();
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
    document.getElementById('club_id').addEventListener('change', () => {
        syncCodigoClubPrefijo();
        validarFormulario();
        actualizarBloqueoSeleccionJugadores();
        if (CLUB_AUTO_BLOQUEAR && document.getElementById('club_id').value) {
            bloquearSelectorClub();
        }
    });
    var collapseForm = document.getElementById('collapseFormInscripcion');
    var btnToggleForm = document.getElementById('btnToggleFormFlotante');
    if (collapseForm && btnToggleForm) {
        collapseForm.addEventListener('shown.bs.collapse', function () {
            btnToggleForm.setAttribute('aria-expanded', 'true');
            var ic = btnToggleForm.querySelector('i');
            if (ic) ic.className = 'fas fa-chevron-up';
        });
        collapseForm.addEventListener('hidden.bs.collapse', function () {
            btnToggleForm.setAttribute('aria-expanded', 'false');
            var ic = btnToggleForm.querySelector('i');
            if (ic) ic.className = 'fas fa-chevron-down';
        });
    }
    var btnAbrirForm = document.getElementById('btnAbrirFormularioInscripcion');
    if (btnAbrirForm) {
        btnAbrirForm.addEventListener('click', function (ev) {
            ev.preventDefault();
            window.enfocarPanelFormularioFlotante();
        });
    }
    try {
        var params = new URLSearchParams(window.location.search);
        if (params.get('abrir_form') === '1' || params.get('abrir_form') === 'true') {
            window.enfocarPanelFormularioFlotante();
        }
    } catch (e3) {}
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootInscripcionSitioFormulario);
} else {
    bootInscripcionSitioFormulario();
}

// Búsqueda en tiempo real
document.getElementById('searchJugadores')?.addEventListener('input', function(e) {
    if (!puedeSeleccionarJugadores()) {
        e.target.value = '';
        return;
    }
    const searchTerm = e.target.value.toLowerCase();
    const items = document.querySelectorAll('.jugador-item');
    
    items.forEach(item => {
        const nombre = item.getAttribute('data-nombre') || '';
        const cedula = item.getAttribute('data-cedula') || '';
        const idUsuario = (item.getAttribute('data-id-usuario') || '').toString();
        
        if (nombre.includes(searchTerm) || cedula.includes(searchTerm) || idUsuario.includes(searchTerm)) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
});

// Seleccionar jugador desde la lista
function seleccionarJugador(element) {
    if (!puedeSeleccionarJugadores()) {
        Swal.fire({
            icon: 'warning',
            title: 'Atención',
            text: ES_PAREJAS ? 'Primero seleccione el Club.' : 'Primero seleccione el Club y el Nombre del Equipo.',
            confirmButtonColor: '#3b82f6'
        });
        return;
    }
    const jugadorData = JSON.parse(element.getAttribute('data-jugador'));
    
    // Verificar que no esté jugando (ya tiene codigo_equipo)
    if (jugadorData.codigo_equipo) {
        Swal.fire({
            icon: 'warning',
            title: 'Jugador no disponible',
            text: 'Este jugador ya está asignado a un ' + (ES_PAREJAS ? 'pareja' : 'equipo') + ' (código: ' + jugadorData.codigo_equipo + ')',
            confirmButtonColor: '#3b82f6'
        });
        return;
    }
    
    // Buscar primera posición vacía
    for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        const cedula = document.getElementById(`jugador_cedula_${i}`).value.trim();
        if (!cedula) {
            asignarJugadorAPosicion(i, jugadorData);
            element.remove();
            actualizarContadorDisponibles();
            return;
        }
    }
    
    Swal.fire({
        icon: 'info',
        title: 'Posiciones completas',
        text: 'Todas las posiciones están ocupadas. Use el botón X para quitar un jugador.',
        confirmButtonColor: '#3b82f6'
    });
}

// Asignar jugador a una posición
function asignarJugadorAPosicion(posicion, jugador) {
    const pos = String(posicion);
    const parsed = separarNacCedula(jugador.cedula || '', nacionalidadFilaJugador(pos));
    const nacEl = document.getElementById('jugador_nacionalidad_' + pos);
    if (nacEl && parsed.nacionalidad) {
        nacEl.value = parsed.nacionalidad;
    }
    const idInscritoEl = document.getElementById(`jugador_id_inscrito_${pos}`);
    if (idInscritoEl) idInscritoEl.value = jugador.id_inscrito || jugador.id || '';
    
    const idUsuarioEl = document.getElementById(`jugador_id_usuario_${pos}`);
    const idUsuarioHEl = document.getElementById(`jugador_id_usuario_h_${pos}`);
    const idUsuario = jugador.id_usuario || '';
    if (idUsuarioEl) idUsuarioEl.value = idUsuario;
    if (idUsuarioHEl) idUsuarioHEl.value = idUsuario;
    
    const cedulaEl = document.getElementById(`jugador_cedula_${pos}`);
    if (cedulaEl) cedulaEl.value = parsed.digitos || cedulaSoloDigitos(jugador.cedula || '');
    const nombreEl = document.getElementById(`jugador_nombre_${pos}`);
    if (nombreEl) {
        nombreEl.value = jugador.nombre || '';
        const esRegistrado = jugador.id_usuario && parseInt(jugador.id_usuario, 10) > 0;
        bloquearDatosContactoFila(pos, esRegistrado);
    }
    const telEl = document.getElementById('jugador_telefono_' + pos);
    const emailEl = document.getElementById('jugador_email_' + pos);
    if (telEl) telEl.value = jugador.telefono || jugador.celular || '';
    if (emailEl) emailEl.value = jugador.email || '';
    const sexoEl = document.getElementById('jugador_sexo_' + pos);
    const fechnacEl = document.getElementById('jugador_fechnac_' + pos);
    if (sexoEl) sexoEl.value = jugador.sexo || '';
    if (fechnacEl) fechnacEl.value = jugador.fechnac || '';
    
    const fila = document.querySelector(`.fila-jugador-compacta[data-posicion="${pos}"]`);
    if (fila) {
        fila.setAttribute('data-jugador-asignado', JSON.stringify(jugador));
        if (jugador.id_usuario && parseInt(jugador.id_usuario, 10) > 0) {
            fila.removeAttribute('data-manual');
        }
        const btnLimpiar = document.getElementById(`btn_limpiar_${pos}`);
        if (btnLimpiar) btnLimpiar.style.display = 'inline-block';
    }
    
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
}

// Limpiar jugador y devolverlo al listado
async function limpiarJugadorYDevolver(posicion) {
    const fila = document.querySelector(`[data-posicion="${posicion}"]`);
    const jugadorDataStr = fila ? fila.getAttribute('data-jugador-asignado') : null;
    
    // Obtener nombre del jugador para mostrar en la confirmación
    const nombreJugador = document.getElementById(`jugador_nombre_${posicion}`)?.value || '';
    const cedulaJugador = document.getElementById(`jugador_cedula_${posicion}`)?.value || '';
    const jugadorTexto = nombreJugador ? `"${nombreJugador}"` : (cedulaJugador ? `con cédula ${cedulaJugador}` : 'este jugador');
    
    // Confirmar antes de retirar
    const result = await Swal.fire({
        icon: 'question',
        title: '¿Retirar jugador?',
        html: ES_PAREJAS
            ? `¿Retirar ${jugadorTexto} de esta pareja?<br><br>Podrá asignarlo de nuevo desde disponibles.`
            : `¿Está seguro de retirar ${jugadorTexto} del equipo?<br><br>El jugador quedará disponible para asignarlo a otra posición.`,
        showCancelButton: true,
        confirmButtonText: 'Sí, retirar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#6c757d',
        reverseButtons: true
    });
    
    // Si el usuario cancela, no hacer nada
    if (!result.isConfirmed) {
        return;
    }
    
    // Ejecutar la acción de retirar
    limpiarJugador(posicion);
    
    if (jugadorDataStr) {
        try {
            const jugador = JSON.parse(jugadorDataStr);
            devolverJugadorAListado(jugador);
            fila.setAttribute('data-jugador-asignado', '');
        } catch (e) {
            console.error('Error al parsear jugador:', e);
        }
    }
    
    const btnLimpiar = document.getElementById(`btn_limpiar_${posicion}`);
    if (btnLimpiar) btnLimpiar.style.display = 'none';
    
    // Mostrar mensaje de confirmación de éxito
    Swal.fire({
        icon: 'success',
        title: 'Jugador retirado',
        text: 'El jugador ha sido retirado del equipo y está disponible para asignación.',
        confirmButtonColor: '#10b981',
        timer: 2000,
        timerProgressBar: true
    });
}

// Devolver jugador al listado
function devolverJugadorAListado(jugador) {
    const listaJugadores = document.getElementById('listaJugadores');
    if (!listaJugadores) return;
    
    const ready = puedeSeleccionarJugadores();
    const jugadorHtml = `
        <div class="jugador-item" 
             data-nombre="${(jugador.nombre || '').toLowerCase()}"
             data-cedula="${jugador.cedula || ''}"
             data-id-usuario="${jugador.id_usuario || ''}"
             data-id="${jugador.id || ''}"
             data-jugador='${JSON.stringify(jugador).replace(/'/g, "&#39;")}'
             onclick="seleccionarJugador(this)"
             style="cursor: ${ready ? 'pointer' : 'not-allowed'}; pointer-events: ${ready ? 'auto' : 'none'}; opacity: ${ready ? '1' : '0.6'};">
            <div class="lista-jugadores-grid jugador-item-fila">
                <span class="jugador-col-id">${jugador.id_usuario || '-'}</span>
                <span class="jugador-col-cedula">${jugador.cedula || 'Sin cédula'}</span>
                <span class="jugador-col-nombre">${jugador.nombre || 'Sin nombre'}</span>
            </div>
        </div>
    `;
    
    listaJugadores.insertAdjacentHTML('beforeend', jugadorHtml);
    actualizarContadorDisponibles();
    // Asegurar que el bloqueo se actualice después de agregar
    actualizarBloqueoSeleccionJugadores();
}

// Actualizar contador
function actualizarContadorDisponibles() {
    const numItems = document.querySelectorAll('#listaJugadores .jugador-item').length;
}

/** API búsqueda: modo=usuarios | usuarios_auxiliar | completo */
function urlBuscarJugadorEquipoApi(consulta, opciones) {
    opciones = opciones || {};
    const modo = opciones.modo || 'completo';
    const nac = opciones.nacionalidad || 'V';
    const url = new URL(<?php echo json_encode($api_buscar_jugador_url); ?>, window.location.href);
    url.searchParams.set('busqueda', consulta);
    url.searchParams.set('torneo_id', String(TORNEO_ID));
    url.searchParams.set('nacionalidad', nac);
    url.searchParams.set('modo', modo);
    return url.toString();
}

async function fetchJsonBuscarJugadorParseAbort(url, signal) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json, text/plain, */*' },
        signal: signal
    });
    const text = await response.text();
    let data = {};
    try {
        data = text ? JSON.parse(text) : {};
    } catch (e) {
        if (!response.ok) {
            throw new Error('Error del servidor (' + response.status + ')');
        }
        throw new Error('Respuesta no válida del servidor');
    }
    if (!response.ok) {
        throw new Error(data.message || ('Error HTTP ' + response.status));
    }
    return data;
}

function obtenerPrimeraPosicionVaciaOrden() {
    for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        const c = document.getElementById('jugador_cedula_' + i);
        if (c && !c.value.trim()) {
            return String(i);
        }
    }
    return '1';
}

function rellenarCamposFilaDesdeJugador(posicion, jugador, cedulaFallback) {
    const pos = String(posicion);
    const parsed = separarNacCedula(jugador.cedula || cedulaFallback || '', nacionalidadFilaJugador(pos));
    const cedulaEl = document.getElementById('jugador_cedula_' + pos);
    const nacEl = document.getElementById('jugador_nacionalidad_' + pos);
    const nombreEl = document.getElementById('jugador_nombre_' + pos);
    const telEl = document.getElementById('jugador_telefono_' + pos);
    const emailEl = document.getElementById('jugador_email_' + pos);
    if (nacEl && (jugador.nacionalidad || parsed.nacionalidad)) {
        nacEl.value = jugador.nacionalidad || parsed.nacionalidad;
    }
    if (cedulaEl) {
        cedulaEl.value = parsed.digitos || cedulaSoloDigitos(jugador.cedula || cedulaFallback || '');
    }
    if (nombreEl) nombreEl.value = jugador.nombre || '';
    if (telEl) telEl.value = jugador.telefono || jugador.celular || '';
    if (emailEl) emailEl.value = jugador.email || '';
    const sexoEl = document.getElementById('jugador_sexo_' + pos);
    const fechnacEl = document.getElementById('jugador_fechnac_' + pos);
    if (sexoEl) sexoEl.value = jugador.sexo || '';
    if (fechnacEl) fechnacEl.value = jugador.fechnac || '';
}

function bloquearDatosContactoFila(posicion, bloquear) {
    ['nombre', 'telefono', 'email'].forEach(function (campo) {
        const el = document.getElementById('jugador_' + campo + '_' + posicion);
        if (!el) return;
        el.readOnly = !!bloquear;
        el.disabled = false;
        el.style.backgroundColor = bloquear ? '#e9ecef' : '#fff';
    });
    const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + posicion + '"]');
    if (fila) {
        if (bloquear) {
            fila.removeAttribute('data-manual');
        }
    }
}

function desbloquearDatosManualFila(posicion) {
    bloquearDatosContactoFila(posicion, false);
    const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + String(posicion) + '"]');
    if (fila) fila.setAttribute('data-manual', '1');
}

function habilitarIngresoManualFila(posicion, cedulaDigitos, silencioso) {
    const pos = String(posicion);
    const cedulaEl = document.getElementById('jugador_cedula_' + pos);
    if (cedulaEl && cedulaDigitos) {
        cedulaEl.value = cedulaSoloDigitos(cedulaDigitos);
    }
    const idUsuarioEl = document.getElementById('jugador_id_usuario_' + pos);
    const idUsuarioHEl = document.getElementById('jugador_id_usuario_h_' + pos);
    const idInscritoEl = document.getElementById('jugador_id_inscrito_' + pos);
    if (idUsuarioEl) idUsuarioEl.value = '';
    if (idUsuarioHEl) idUsuarioHEl.value = '';
    if (idInscritoEl) idInscritoEl.value = '';
    desbloquearDatosManualFila(pos);
    const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + pos + '"]');
    if (fila) {
        fila.setAttribute('data-jugador-asignado', JSON.stringify({
            id_usuario: 0,
            cedula: (nacionalidadFilaJugador(pos) + cedulaSoloDigitos(cedulaDigitos || (cedulaEl ? cedulaEl.value : ''))),
            nombre: '',
            manual: true
        }));
    }
    const btnLimpiar = document.getElementById('btn_limpiar_' + pos);
    if (btnLimpiar && cedulaEl && cedulaEl.value.trim()) {
        btnLimpiar.style.display = 'inline-block';
        btnLimpiar.disabled = false;
    }
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
    const claveAviso = nacionalidadFilaJugador(pos) + cedulaSoloDigitos(cedulaDigitos || (cedulaEl ? cedulaEl.value : ''));
    const debeAvisar = !silencioso || ultimoAvisoManualCedula[pos] !== claveAviso;
    if (debeAvisar) {
        ultimoAvisoManualCedula[pos] = claveAviso;
        Swal.fire({
            icon: 'info',
            title: 'Cédula no registrada',
            html: 'No existe <strong>' + claveAviso + '</strong> en <strong>usuarios</strong> ni en <strong>auxiliar</strong>.<br>Complete <strong>nombre, teléfono y email</strong> en el jugador ' + pos + ' y pulse <strong>Guardar ' + (ES_PAREJAS ? 'Pareja' : 'Equipo') + '</strong> (se creará el usuario e inscribirá en el torneo).',
            confirmButtonColor: '#3b82f6'
        });
    }
    const nombreEl = document.getElementById('jugador_nombre_' + pos);
    if (nombreEl) {
        try { nombreEl.focus(); } catch (e) {}
    }
}

/** Aplica resultado de búsqueda completa (modo completo) a la fila del formulario. */
async function aplicarResultadoBusquedaCompleta(posicion, data, consulta) {
    if (data.success && data.jugador) {
        if (data.jugador.codigo_equipo) {
            Swal.fire({
                icon: 'warning',
                title: 'Jugador no disponible',
                text: 'Este jugador ya está asignado a un equipo (código: ' + data.jugador.codigo_equipo + ')',
                confirmButtonColor: '#3b82f6'
            });
            return false;
        }
        if (data.resultado === 'persona_externa') {
            Swal.fire({ icon: 'info', title: 'Auxiliar / afiliados', text: data.message || 'Datos desde base auxiliar. Revise antes de guardar.', confirmButtonColor: '#3b82f6' });
            desbloquearDatosManualFila(posicion);
        }
        asignarJugadorAPosicion(posicion, data.jugador);
        document.querySelectorAll('.jugador-item').forEach(function (item) {
            const cedulaJug = (data.jugador.cedula || consulta || '').trim();
            const itemCedula = item.getAttribute('data-cedula');
            if (itemCedula === cedulaJug || itemCedula === consulta) {
                item.remove();
            }
        });
        enfocarSiguienteCedulaVacia(posicion);
        return true;
    }
    if (data.success && (data.resultado === 'no_encontrado' || data.resultado === 'no_en_auxiliar')) {
        rellenarCamposFilaDesdeJugador(posicion, { cedula: consulta }, consulta);
        habilitarIngresoManualFila(posicion, consulta, data.resultado !== 'no_en_auxiliar');
        return true;
    }
    if (data.resultado === 'multiple') {
        Swal.fire({ icon: 'warning', title: 'Varios resultados', text: data.message || 'Use cédula más específica.', confirmButtonColor: '#3b82f6' });
        return false;
    }
    Swal.fire({ icon: 'error', title: 'No disponible', text: data.message || 'No se pudo completar la búsqueda.', confirmButtonColor: '#3b82f6' });
    return false;
}

async function buscarCedulaLazyAnadir() {
    const lazyCed = document.getElementById('buscarCedulaLazy');
    if (!lazyCed || !lazyCed.value.trim()) return;
    if (!tieneClubSeleccionado()) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Primero seleccione el Club.', confirmButtonColor: '#3b82f6' });
        return;
    }
    const posicion = obtenerPrimeraPosicionVaciaOrden();
    const cedulaEl = document.getElementById('jugador_cedula_' + posicion);
    if (!cedulaEl) return;
    cedulaEl.value = cedulaSoloDigitos(lazyCed.value);
    lazyCed.value = '';
    await buscarJugadorPorCedula(cedulaEl, false);
}

function enfocarSiguienteCedulaVacia(posicionActual) {
    const nextPos = parseInt(String(posicionActual), 10) + 1;
    if (nextPos > JUGADORES_POR_EQUIPO) return;
    const nextCedula = document.getElementById('jugador_cedula_' + nextPos);
    if (nextCedula && !nextCedula.value.trim() && !nextCedula.readOnly) {
        nextCedula.dataset.skipFocusClear = '1';
        nextCedula.focus();
    }
}

async function procesarResultadoBusquedaCedula(posicion, data, digitos, nacionalidad, silencioso, input) {
    const pos = String(posicion);

    if (data.jugador && data.jugador.codigo_equipo && (data.resultado === 'ya_en_equipo' || !data.success)) {
        if (!silencioso) {
            Swal.fire({
                icon: 'warning',
                title: 'Jugador no disponible',
                text: 'Este jugador ya está asignado a un equipo (código: ' + data.jugador.codigo_equipo + ')',
                confirmButtonColor: '#3b82f6'
            });
        }
        limpiarJugador(pos);
        return;
    }

    if (data.success && data.resultado === 'no_en_auxiliar') {
        habilitarIngresoManualFila(pos, digitos, !silencioso);
        return;
    }

    if (data.success && data.jugador) {
        if (data.resultado === 'persona_externa') {
            if (!silencioso) {
                Swal.fire({
                    icon: 'info',
                    title: 'Base auxiliar',
                    text: data.message || 'Datos desde auxiliar. Revise nombre, teléfono y email antes de guardar.',
                    confirmButtonColor: '#3b82f6'
                });
            }
            desbloquearDatosManualFila(pos);
        } else if (data.resultado === 'usuario') {
            bloquearDatosContactoFila(pos, true);
        }
        asignarJugadorAPosicion(pos, data.jugador);
        document.querySelectorAll('.jugador-item').forEach(function (item) {
            const cedulaJug = cedulaSoloDigitos(data.jugador.cedula || digitos);
            const itemCedula = cedulaSoloDigitos(item.getAttribute('data-cedula') || '');
            if (itemCedula === cedulaJug) {
                item.remove();
            }
        });
        if (!silencioso) {
            enfocarSiguienteCedulaVacia(pos);
        } else if (input) {
            input.classList.add('border-success');
            setTimeout(function () { input.classList.remove('border-success'); }, 1200);
        }
        return;
    }

    if (data.resultado === 'multiple') {
        if (!silencioso) {
            Swal.fire({
                icon: 'warning',
                title: 'Varios resultados',
                text: data.message || 'Verifique nacionalidad y cédula.',
                confirmButtonColor: '#3b82f6'
            });
        }
        return;
    }

    if (!silencioso) {
        Swal.fire({
            icon: 'error',
            title: 'No disponible',
            text: data.message || ('No se encontró con ' + nacionalidad + digitos + '.'),
            confirmButtonColor: '#3b82f6'
        });
    }
}

// Buscar jugador por cédula (formulario: NAC + dígitos → usuarios → auxiliar → manual en fila)
async function buscarJugadorPorCedula(input, silencioso) {
    if (!input) return;
    const posicion = String(input.getAttribute('data-posicion') || '');
    if (!posicion) return;

    if (!tieneClubSeleccionado()) {
        if (!silencioso) {
            Swal.fire({
                icon: 'warning',
                title: 'Atención',
                text: 'Primero seleccione el Club.',
                confirmButtonColor: '#3b82f6'
            });
        }
        return;
    }

    const digitos = cedulaSoloDigitos(input.value);
    if (input.value !== digitos) {
        input.value = digitos;
    }
    if (!digitos || digitos.length < CEDULA_MIN_DIGITOS_BUSQUEDA) {
        return;
    }

    const nacionalidad = nacionalidadFilaJugador(posicion);
    if (!nacionalidad) {
        return;
    }

    if (busquedaCedulaAbort[posicion]) {
        try { busquedaCedulaAbort[posicion].abort(); } catch (e) {}
    }
    const ac = new AbortController();
    busquedaCedulaAbort[posicion] = ac;
    input.classList.add('is-buscando');
    input.classList.remove('border-danger', 'border-success');

    try {
        const data = await fetchJsonBuscarJugadorParseAbort(
            urlBuscarJugadorEquipoApi(digitos, { modo: 'usuarios_auxiliar', nacionalidad: nacionalidad }),
            ac.signal
        );
        await procesarResultadoBusquedaCedula(posicion, data, digitos, nacionalidad, silencioso, input);
    } catch (error) {
        if (error && error.name === 'AbortError') {
            return;
        }
        console.error('[Inscribir] Error buscar cédula fila', posicion, error);
        input.classList.add('border-danger');
        setTimeout(function () { input.classList.remove('border-danger'); }, 2500);
        if (!silencioso) {
            Swal.fire({
                icon: 'error',
                title: 'Error de búsqueda',
                text: (error && error.message) ? error.message : 'No se pudo consultar la cédula. Verifique conexión y que la API esté desplegada.',
                confirmButtonColor: '#3b82f6'
            });
        }
    } finally {
        if (busquedaCedulaAbort[posicion] === ac) {
            delete busquedaCedulaAbort[posicion];
        }
        input.classList.remove('is-buscando');
    }
}

window.buscarJugadorPorCedula = buscarJugadorPorCedula;

// Cédula a buscar (campo global parejas): blur = buscar y asignar a primera posición vacía
async function buscarCedulaParejasGlobal() {
    const input = document.getElementById('cedula_buscar_parejas');
    if (!input) return;
    const consulta = input.value.trim();
    if (!consulta) return;
    if (!puedeSeleccionarJugadores()) {
        Swal.fire({ icon: 'warning', title: 'Atención', text: 'Primero seleccione el Club.', confirmButtonColor: '#3b82f6' });
        return;
    }
    try {
        const data = await fetchJsonBuscarJugadorParse(urlBuscarJugadorEquipoApi(consulta));
        if (data.success && data.resultado === 'no_encontrado') {
            Swal.fire({ icon: 'info', title: 'Sin registro', text: data.message || 'Use cédula con datos en sistema o complete manualmente.', confirmButtonColor: '#3b82f6' });
            input.value = '';
            return;
        }
        if (data.success && data.jugador) {
            if (data.jugador.codigo_equipo) {
                Swal.fire({ icon: 'warning', title: 'No disponible', text: 'Ya está asignado (código: ' + data.jugador.codigo_equipo + ')', confirmButtonColor: '#3b82f6' });
                input.value = '';
                return;
            }
            if (data.resultado === 'persona_externa') {
                Swal.fire({ icon: 'info', title: 'Afiliados', text: data.message || 'Datos desde base de afiliados.', confirmButtonColor: '#3b82f6' });
            }
            for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
                const cedulaEl = document.getElementById('jugador_cedula_' + i);
                if (cedulaEl && !cedulaEl.value.trim()) {
                    asignarJugadorAPosicion(String(i), data.jugador);
                    input.value = '';
                    validarFormulario();
                    return;
                }
            }
            Swal.fire({ icon: 'info', title: 'Completo', text: 'Todas las posiciones ya tienen jugador.', confirmButtonColor: '#3b82f6' });
        } else {
            Swal.fire({ icon: 'error', title: 'No disponible', text: data.message || 'Verifique la cédula.', confirmButtonColor: '#3b82f6' });
        }
        input.value = '';
    } catch (e) {
        console.error(e);
        Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo buscar.', confirmButtonColor: '#3b82f6' });
        input.value = '';
    }
}

// Limpiar jugador
function limpiarJugador(posicion) {
    const idInscritoEl = document.getElementById(`jugador_id_inscrito_${posicion}`);
    const idUsuarioEl = document.getElementById(`jugador_id_usuario_${posicion}`);
    const idUsuarioHEl = document.getElementById(`jugador_id_usuario_h_${posicion}`);
    const cedulaEl = document.getElementById(`jugador_cedula_${posicion}`);
    const nombreEl = document.getElementById(`jugador_nombre_${posicion}`);
    const btnLimpiar = document.getElementById(`btn_limpiar_${posicion}`);
    
    if (idInscritoEl) idInscritoEl.value = '';
    if (idUsuarioEl) idUsuarioEl.value = '';
    if (idUsuarioHEl) idUsuarioHEl.value = '';
    if (cedulaEl) cedulaEl.value = '';
    const nacEl = document.getElementById(`jugador_nacionalidad_${posicion}`);
    if (nacEl) {
        nacEl.value = '';
        nacEl.classList.remove('nac-disparar-busqueda');
    }
    if (cedulaEl) {
        cedulaEl.classList.remove('cedula-lista-nac', 'is-buscando', 'border-danger', 'border-success');
    }
    if (nombreEl) {
        nombreEl.value = '';
        nombreEl.readOnly = true;
        nombreEl.style.backgroundColor = '#e9ecef';
    }
    const telEl = document.getElementById(`jugador_telefono_${posicion}`);
    const emailEl = document.getElementById(`jugador_email_${posicion}`);
    if (telEl) {
        telEl.value = '';
        telEl.readOnly = true;
        telEl.disabled = false;
        telEl.style.backgroundColor = '#e9ecef';
    }
    if (emailEl) {
        emailEl.value = '';
        emailEl.readOnly = true;
        emailEl.disabled = false;
        emailEl.style.backgroundColor = '#e9ecef';
    }
    const sexoEl = document.getElementById(`jugador_sexo_${posicion}`);
    const fechnacEl = document.getElementById(`jugador_fechnac_${posicion}`);
    if (sexoEl) sexoEl.value = '';
    if (fechnacEl) fechnacEl.value = '';
    if (btnLimpiar) btnLimpiar.style.display = 'none';
    
    const fila = document.querySelector(`.fila-jugador-compacta[data-posicion="${posicion}"]`);
    if (fila) {
        fila.setAttribute('data-jugador-asignado', '');
        fila.removeAttribute('data-manual');
    }
    
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
}

// Validar formulario
function validarFormulario() {
    let jugadoresCompletos = 0;
    
    for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        const cedula = document.getElementById(`jugador_cedula_${i}`).value.trim();
        const nombre = document.getElementById(`jugador_nombre_${i}`).value.trim();
        
        if (cedula && nombre) {
            jugadoresCompletos++;
        }
    }
    
    const nombreEquipo = document.getElementById('nombre_equipo').value.trim();
    const clubId = document.getElementById('club_id').value;
    const nombreOk = ES_PAREJAS ? true : nombreEquipo;
    
    const btnGuardar = document.getElementById('btnGuardarEquipo');
    
    if (jugadoresCompletos === JUGADORES_POR_EQUIPO && nombreOk && clubId) {
        btnGuardar.disabled = false;
        btnGuardar.classList.remove('btn-secondary');
        btnGuardar.classList.add('btn-success');
    } else {
        btnGuardar.disabled = true;
        btnGuardar.classList.remove('btn-success');
        btnGuardar.classList.add('btn-secondary');
    }
}

// Bloqueo/Desbloqueo
function puedeSeleccionarJugadores() {
    const nombreEquipo = document.getElementById('nombre_equipo').value.trim();
    const clubId = document.getElementById('club_id').value;
    return !!(clubId && (ES_PAREJAS || nombreEquipo));
}

/** Solo club: permite escribir cédula y llamar a la API (nombre del equipo sigue siendo obligatorio al guardar en modalidad equipos). */
function tieneClubSeleccionado() {
    return !!document.getElementById('club_id').value;
}

function actualizarBloqueoSeleccionJugadores() {
    const ready = puedeSeleccionarJugadores();
    const editandoEquipo = parseInt(document.getElementById('equipo_id').value || '0', 10) > 0;
    const puedeEditarCedula = tieneClubSeleccionado() || editandoEquipo;

    const searchInput = document.getElementById('searchJugadores');
    if (searchInput && !searchInput.classList.contains('d-none')) {
        searchInput.disabled = !ready;
        if (!ready) searchInput.value = '';
    }
    const lazyCed = document.getElementById('buscarCedulaLazy');
    const lazyBtn = document.getElementById('btnBuscarCedulaLazy');
    if (lazyCed) {
        lazyCed.disabled = !ready;
        if (!ready) lazyCed.value = '';
    }
    if (lazyBtn) lazyBtn.disabled = !ready;
    
    // Actualizar contenedor y cada item individual
    const lista = document.getElementById('listaJugadores');
    if (lista) {
        lista.style.pointerEvents = ready ? 'auto' : 'none';
        lista.style.opacity = ready ? '1' : '0.6';
    }
    
    // Actualizar cada item de jugador individual
    const items = document.querySelectorAll('.jugador-item');
    items.forEach(item => {
        if (ready) {
            item.style.pointerEvents = 'auto';
            item.style.opacity = '1';
            item.style.cursor = 'pointer';
        } else {
            item.style.pointerEvents = 'none';
            item.style.opacity = '0.6';
            item.style.cursor = 'not-allowed';
        }
    });
    
    for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        const cedulaEl = document.getElementById(`jugador_cedula_${i}`);
        const nacEl = document.getElementById(`jugador_nacionalidad_${i}`);
        const telEl = document.getElementById(`jugador_telefono_${i}`);
        const emailEl = document.getElementById(`jugador_email_${i}`);
        const nombreEl = document.getElementById(`jugador_nombre_${i}`);
        const limpiarBtn = document.getElementById(`btn_limpiar_${i}`);
        const fila = document.querySelector('.fila-jugador-compacta[data-posicion="' + i + '"]');
        const esManual = fila && fila.getAttribute('data-manual') === '1';
        const filaTieneJugador = cedulaEl && cedulaEl.value.trim() !== '';
        if (cedulaEl) {
            cedulaEl.readOnly = !puedeEditarCedula;
            cedulaEl.style.backgroundColor = puedeEditarCedula ? '#fff' : '#f1f1f1';
        }
        if (nacEl) {
            nacEl.disabled = !puedeEditarCedula;
        }
        [telEl, emailEl, nombreEl].forEach(function (el) {
            if (!el) return;
            if (!puedeEditarCedula) {
                el.disabled = true;
                return;
            }
            el.disabled = false;
            if (esManual) {
                el.readOnly = false;
                el.style.backgroundColor = '#fff';
            }
        });
        if (limpiarBtn) {
            limpiarBtn.disabled = !filaTieneJugador;
        }
    }
}

// Limpiar formulario
function limpiarFormulario() {
    // Devolver todos los jugadores asignados a la lista
    for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        const fila = document.querySelector(`[data-posicion="${i}"]`);
        const jugadorDataStr = fila ? fila.getAttribute('data-jugador-asignado') : null;
        if (jugadorDataStr) {
            try {
                const jugador = JSON.parse(jugadorDataStr);
                devolverJugadorAListado(jugador);
            } catch (e) {}
        }
        limpiarJugador(i);
    }
    
    document.getElementById('formEquipo').reset();
    document.getElementById('equipo_id').value = '';
    document.getElementById('codigo_equipo').value = '';
    var barraCod = document.getElementById('wrap_codigo_equipo_barra');
    var codVis = document.getElementById('codigo_equipo_visible');
    if (barraCod) { barraCod.style.visibility = 'hidden'; barraCod.setAttribute('aria-hidden', 'true'); }
    if (codVis) { codVis.textContent = ''; }
    
    // Limpiar selección visual de equipo
    document.querySelectorAll('.equipo-registrado-item').forEach(item => {
        item.classList.remove('selected');
    });
    
    validarFormulario();
    actualizarBloqueoSeleccionJugadores();
}

// Guardar equipo
document.getElementById('formEquipo').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    console.log('=== INICIO GUARDAR EQUIPO (JavaScript) ===');
    
    if (!puedeSeleccionarJugadores()) {
        console.log('ERROR: Validación falló - falta Club' + (ES_PAREJAS ? '' : ' o Nombre del Equipo'));
        Swal.fire({
            icon: 'warning',
            title: 'Atención',
            text: ES_PAREJAS ? 'Primero seleccione el Club.' : 'Primero seleccione el Club y el Nombre del Equipo.',
            confirmButtonColor: '#3b82f6'
        });
        return;
    }
    
    const form = this;
    const formData = new FormData();
    
    const equipo_id = document.getElementById('equipo_id').value || '';
    const torneo_id = document.getElementById('torneo_id').value || '';
    const nombre_equipo = document.getElementById('nombre_equipo').value || '';
    const club_id = document.getElementById('club_id').value || '';
    
    console.log('Datos del equipo:', { equipo_id, torneo_id, nombre_equipo, club_id });
    
    formData.append('csrf_token', form.querySelector('input[name="csrf_token"]')?.value || '');
    formData.append('equipo_id', equipo_id);
    formData.append('torneo_id', torneo_id);
    formData.append('nombre_equipo', nombre_equipo);
    formData.append('club_id', club_id);
    formData.append('codigo_club_prefijo', (document.getElementById('codigo_club_prefijo') && document.getElementById('codigo_club_prefijo').value) || '');
    
    let posicionJugador = 1;
    const jugadoresEnviados = [];
    for (let i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        const cedulaDig = cedulaSoloDigitos(document.getElementById(`jugador_cedula_${i}`).value.trim());
        const nombre = document.getElementById(`jugador_nombre_${i}`).value.trim();
        
        if (cedulaDig && nombre) {
            const nac = nacionalidadFilaJugador(i);
            const cedula = nac + cedulaDig;
            const id_inscritoEl = document.getElementById(`jugador_id_inscrito_${i}`);
            const id_inscrito = id_inscritoEl ? id_inscritoEl.value : '';
            const id_usuario_hel = document.getElementById(`jugador_id_usuario_h_${i}`);
            const id_usuario = id_usuario_hel ? id_usuario_hel.value : '';
            const es_capitan = document.getElementById(`es_capitan_${i}`)?.value == '1' ? 1 : 0;
            const telefono = (document.getElementById(`jugador_telefono_${i}`)?.value || '').trim();
            const email = (document.getElementById(`jugador_email_${i}`)?.value || '').trim();
            const sexo = (document.getElementById(`jugador_sexo_${i}`)?.value || '').trim();
            const fechnac = (document.getElementById(`jugador_fechnac_${i}`)?.value || '').trim();
            
            const jugadorData = { cedula, nombre, id_inscrito, id_usuario, es_capitan, posicion: i, telefono, email, nacionalidad: nac, sexo, fechnac };
            jugadoresEnviados.push(jugadorData);
            console.log(`Jugador ${posicionJugador} (posición ${i}):`, jugadorData);
            
            formData.append(`jugadores[${posicionJugador}][cedula]`, cedula);
            formData.append(`jugadores[${posicionJugador}][nombre]`, nombre);
            formData.append(`jugadores[${posicionJugador}][telefono]`, telefono);
            formData.append(`jugadores[${posicionJugador}][email]`, email);
            formData.append(`jugadores[${posicionJugador}][nacionalidad]`, nac);
            formData.append(`jugadores[${posicionJugador}][sexo]`, sexo);
            formData.append(`jugadores[${posicionJugador}][fechnac]`, fechnac);
            formData.append(`jugadores[${posicionJugador}][id_inscrito]`, id_inscrito || '');
            formData.append(`jugadores[${posicionJugador}][id_usuario]`, id_usuario || '');
            formData.append(`jugadores[${posicionJugador}][es_capitan]`, es_capitan);
            posicionJugador++;
        }
    }
    
    console.log('Total de jugadores a enviar:', jugadoresEnviados.length);
    var _urlGuardar = <?php echo json_encode($api_guardar_equipo); ?>;
    console.log('[Inscribir equipo] POST a:', _urlGuardar);
    if (_urlGuardar.indexOf('guardar_equipo_sitio') === -1) {
        console.error('ERROR: Debe usar action=guardar_equipo_sitio (index/admin). Sube inscribir_equipo_sitio.php y torneo_gestion.php.');
    }
    try {
        const response = await fetch(_urlGuardar, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        });
        
        console.log('Respuesta recibida, status:', response.status);
        console.log('Content-Type:', response.headers.get('content-type'));
        
        // Obtener el texto de la respuesta primero
        const responseText = await response.text();
        console.log('Respuesta completa (primeros 500 caracteres):', responseText.substring(0, 500));
        
        // Intentar parsear como JSON
        let data;
        try {
            data = JSON.parse(responseText);
            console.log('Datos de respuesta (JSON parseado):', data);
        } catch (parseError) {
            console.error('=== ERROR: La respuesta no es JSON válido ===');
            console.error('Error de parseo:', parseError);
            console.error('Respuesta completa:', responseText);
            
            // Si la respuesta contiene HTML (página de error), intentar extraer el mensaje
            if (responseText.includes('<!DOCTYPE') || responseText.includes('<html')) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error del servidor',
                    html: 'El servidor devolvió una página de error HTML. Revisa la consola para más detalles.<br><br>Verifica los logs de PHP en el servidor.',
                    confirmButtonColor: '#3b82f6'
                });
                console.error('HTML recibido en lugar de JSON - probablemente un error de PHP');
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Error de respuesta',
                    html: 'Respuesta del servidor no válida. Revisa la consola para más detalles.<br><br>' + responseText.substring(0, 200),
                    confirmButtonColor: '#3b82f6'
                });
            }
            return;
        }
        
        if (data.success) {
            console.log('=== ÉXITO: Equipo guardado correctamente ===');
            Swal.fire({
                icon: 'success',
                title: '¡Éxito!',
                text: data.message || 'Equipo guardado exitosamente',
                confirmButtonColor: '#10b981',
                timer: 2000,
                timerProgressBar: true
            }).then(() => {
                location.reload();
            });
        } else {
            console.error('=== ERROR: ' + (data.message || 'Error al guardar el equipo') + ' ===');
            console.error('Detalles del error:', data);
            var isCsrf = (data.error_type === 'CSRF_INVALID');
            Swal.fire({
                icon: 'error',
                title: isCsrf ? 'Token de seguridad expirado' : 'Error al guardar',
                text: data.message || 'Error al guardar el equipo',
                confirmButtonColor: '#3b82f6',
                showCancelButton: isCsrf,
                cancelButtonText: 'Cerrar',
                confirmButtonText: isCsrf ? 'Recargar página' : 'Entendido'
            }).then(function(result) {
                if (isCsrf && result.isConfirmed) {
                    location.reload();
                }
            });
        }
    } catch (error) {
        console.error('=== ERROR en fetch: ===', error);
        console.error('Stack trace:', error.stack);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            html: 'Error al guardar el equipo: ' + error.message + '<br><br>Revisa la consola para más detalles.',
            confirmButtonColor: '#3b82f6'
        });
    }
});

// Editar equipo: solo lectura de EQUIPOS_EDITAR (misma carga de página — cero APIs)
function cargarEquipo(equipoId) {
    const equipo = EQUIPOS_EDITAR[String(equipoId)] || EQUIPOS_EDITAR[equipoId];
    if (!equipo) {
        Swal.fire({ icon: 'info', title: 'Recargar', text: 'No hay datos en memoria para este equipo. Recarga la página (F5).', confirmButtonColor: '#3b82f6' });
        return;
    }
    document.querySelectorAll('.equipo-registrado-item').forEach(function (item) { item.classList.remove('selected'); });
    var el = document.querySelector('[data-equipo-id="' + equipoId + '"]');
    if (el) {
        el.classList.add('selected');
    }
    document.getElementById('equipo_id').value = equipo.id;
    document.getElementById('codigo_equipo').value = equipo.codigo_equipo || '';
    var barraCod = document.getElementById('wrap_codigo_equipo_barra');
    var codVis = document.getElementById('codigo_equipo_visible');
    if (barraCod && codVis) {
        barraCod.style.visibility = 'visible';
        barraCod.setAttribute('aria-hidden', 'false');
        codVis.textContent = equipo.codigo_equipo || '—';
    }
    document.getElementById('nombre_equipo').value = equipo.nombre_equipo || '';
    var selClub = document.getElementById('club_id');
    var idClub = (equipo.id_club !== undefined && equipo.id_club !== null) ? String(equipo.id_club) : '';
    if (idClub && selClub) {
        var opt = selClub.querySelector('option[value="' + idClub.replace(/"/g, '\\"') + '"]');
        if (!opt) {
            opt = document.createElement('option');
            opt.value = idClub;
            opt.textContent = equipo.club_nombre || ('Club #' + idClub);
            selClub.appendChild(opt);
        }
        selClub.value = idClub;
    } else if (selClub) {
        selClub.value = '';
    }
    if (CLUB_AUTO_BLOQUEAR && selClub && selClub.value) {
        bloquearSelectorClub();
    } else if (selClub && selClub.value) {
        desbloquearSelectorClub();
    }

    for (var i = 1; i <= JUGADORES_POR_EQUIPO; i++) {
        var fila = document.querySelector('[data-posicion="' + i + '"]');
        var jugadorDataStr = fila ? fila.getAttribute('data-jugador-asignado') : null;
        if (jugadorDataStr) {
            try {
                devolverJugadorAListado(JSON.parse(jugadorDataStr));
            } catch (e) {}
        }
        limpiarJugador(i);
    }

    (equipo.jugadores || []).forEach(function (jugador, index) {
        var posicion = index + 1;
        if (posicion > JUGADORES_POR_EQUIPO) {
            return;
        }
        asignarJugadorAPosicion(posicion, {
            id: jugador.id_inscrito,
            id_inscrito: jugador.id_inscrito,
            id_usuario: jugador.id_usuario,
            cedula: jugador.cedula || '',
            nombre: jugador.nombre || '',
            club_nombre: equipo.club_nombre || 'Sin Club'
        });
        document.querySelectorAll('.jugador-item').forEach(function (item) {
            if (item.getAttribute('data-id-usuario') == jugador.id_usuario) {
                item.remove();
            }
        });
    });

    actualizarBloqueoSeleccionJugadores();
    validarFormulario();
    initBusquedaCedulaFormulario();
}

// Eliminar equipo
async function eliminarEquipo(equipoId, nombreEquipo) {
    const result = await Swal.fire({
        icon: 'warning',
        title: '¿Eliminar equipo?',
        html: `¿Está seguro de eliminar el equipo <strong>"${nombreEquipo}"</strong>?<br><br>Se eliminarán el equipo y los <strong>inscritos</strong> de sus integrantes en este torneo (no se borran usuarios del sistema).`,
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#6c757d',
        reverseButtons: true
    });
    
    if (!result.isConfirmed) {
        return;
    }
    
    try {
        const formData = new FormData();
        formData.append('equipo_id', equipoId);
        formData.append('csrf_token', '<?php echo CSRF::token(); ?>');
        
        const response = await fetch('<?php echo $api_base_path; ?>eliminar_equipo.php', {
            method: 'POST',
            body: formData
        });
        
        const data = await response.json();
        
        if (data.success) {
            Swal.fire({
                icon: 'success',
                title: '¡Eliminado!',
                text: data.message || 'Equipo eliminado exitosamente',
                confirmButtonColor: '#10b981',
                timer: 2000,
                timerProgressBar: true
            }).then(() => {
                location.reload();
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: data.message || 'Error al eliminar el equipo',
                confirmButtonColor: '#3b82f6'
            });
        }
    } catch (error) {
        console.error('Error:', error);
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: 'Error al eliminar el equipo: ' + error.message,
            confirmButtonColor: '#3b82f6'
        });
    }
}
</script>

