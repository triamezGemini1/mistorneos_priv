<?php
/**
 * Wrapper tournament_admin: reporte flujo de asignaciones.
 */
require_once __DIR__ . '/../../lib/ReporteFlujoAsignacionesHelper.php';

$reporte_flujo = ReporteFlujoAsignacionesHelper::construir($pdo, (int) $torneo_id);
$base_url = 'index.php?page=tournament_admin';
$use_standalone = false;

require __DIR__ . '/../gestion_torneos/reporte-flujo-asignaciones.php';
