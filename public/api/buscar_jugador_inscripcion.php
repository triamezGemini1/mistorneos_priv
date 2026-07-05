<?php
/**
 * API: Buscar jugador para inscripción equipo/pareja.
 * Criterios unificados (lib/BusquedaJugadorInscripcionService): 1) usuarios 2) afiliados 3) no encontrado (manual).
 */
require_once __DIR__ . '/../../config/bootstrap.php';
require_once __DIR__ . '/../../config/db_config.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../lib/BusquedaJugadorInscripcionService.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $consulta = trim((string) ($_GET['busqueda'] ?? $_GET['cedula'] ?? $_POST['busqueda'] ?? $_POST['cedula'] ?? ''));
    $torneo_id = (int) ($_GET['torneo_id'] ?? $_POST['torneo_id'] ?? 0);
    $nacionalidad = BusquedaJugadorInscripcionService::normalizarNacionalidad((string) ($_GET['nacionalidad'] ?? $_POST['nacionalidad'] ?? 'V'));

    if ($consulta === '' || $torneo_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Consulta y torneo_id son requeridos']);
        exit;
    }

    Auth::requireRole(['admin_general', 'admin_torneo', 'admin_club']);
    if (!Auth::canAccessTournament($torneo_id)) {
        echo json_encode(['success' => false, 'message' => 'Sin permiso para este torneo.']);
        exit;
    }

    $modo = strtolower(trim((string) ($_GET['modo'] ?? $_POST['modo'] ?? 'completo')));
    $pdo = DB::pdo();
    if ($modo === 'usuarios') {
        $out = BusquedaJugadorInscripcionService::buscarSoloUsuarioRegistrado($pdo, $torneo_id, $consulta, $nacionalidad);
    } elseif ($modo === 'usuarios_auxiliar') {
        $out = BusquedaJugadorInscripcionService::buscarUsuarioYAuxiliarPorCedula($pdo, $torneo_id, $consulta, $nacionalidad);
    } else {
        $out = BusquedaJugadorInscripcionService::buscarParaInscripcionEquipoDesdeConsulta($pdo, $torneo_id, $consulta, $nacionalidad);
    }

    if (empty($out['success']) && empty($out['jugador'])) {
        echo json_encode([
            'success' => false,
            'resultado' => $out['resultado'] ?? 'error',
            'message' => $out['message'] ?? 'Solicitud inválida.',
        ]);
        exit;
    }

    if (($out['resultado'] ?? '') === BusquedaJugadorInscripcionService::RESULTADO_YA_EN_EQUIPO) {
        echo json_encode([
            'success' => false,
            'resultado' => $out['resultado'],
            'message' => $out['message'] ?? '',
            'jugador' => $out['jugador'] ?? null,
        ]);
        exit;
    }

    if (($out['resultado'] ?? '') === BusquedaJugadorInscripcionService::RESULTADO_MULTIPLE) {
        echo json_encode([
            'success' => false,
            'resultado' => $out['resultado'],
            'message' => $out['message'] ?? 'Hay varios jugadores con ese criterio.',
            'jugador' => null,
        ]);
        exit;
    }

    if (!empty($out['success']) && !empty($out['jugador'])) {
        $j = $out['jugador'];
        $j['id'] = $j['id_inscrito'] ?? null;
        echo json_encode([
            'success' => true,
            'resultado' => $out['resultado'] ?? BusquedaJugadorInscripcionService::RESULTADO_USUARIO,
            'message' => $out['message'] ?? '',
            'jugador' => $j,
        ]);
        exit;
    }

    if (!empty($out['success']) && in_array($out['resultado'] ?? '', [
        BusquedaJugadorInscripcionService::RESULTADO_NO_ENCONTRADO,
        BusquedaJugadorInscripcionService::RESULTADO_NO_EN_USUARIOS,
        BusquedaJugadorInscripcionService::RESULTADO_NO_EN_AUXILIAR,
    ], true)) {
        echo json_encode([
            'success' => true,
            'resultado' => $out['resultado'],
            'message' => $out['message'] ?? '',
            'jugador' => null,
        ]);
        exit;
    }

    echo json_encode([
        'success' => false,
        'message' => $out['message'] ?? 'Error en la búsqueda.',
    ]);
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage(),
    ]);
}
