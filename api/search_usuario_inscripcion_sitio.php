<?php
/**
 * API: Búsqueda dinámica para inscripción (sustitución, etc.).
 * Cédula, ID, nombre, email o teléfono.
 */

require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/BusquedaJugadorInscripcionService.php';

header('Content-Type: application/json; charset=utf-8');

$consulta = trim((string) ($_GET['busqueda'] ?? $_GET['cedula'] ?? ''));
$user_id = isset($_GET['user_id']) ? (int) $_GET['user_id'] : 0;

$emitirUsuario = static function (?array $row): void {
    if (! $row) {
        echo json_encode([
            'success' => true,
            'data' => [
                'existe_usuario' => false,
                'usuario_existente' => null,
                'mensaje' => 'No encontrado.',
            ],
        ]);
        exit;
    }
    echo json_encode([
        'success' => true,
        'data' => [
            'existe_usuario' => true,
            'usuario_existente' => [
                'id' => (int) ($row['id'] ?? 0),
                'username' => $row['username'] ?? '',
                'nombre' => $row['nombre'] ?? '',
                'cedula' => $row['cedula'] ?? '',
                'email' => $row['email'] ?? '',
                'celular' => $row['celular'] ?? '',
                'club_id' => ! empty($row['club_id']) ? (int) $row['club_id'] : null,
            ],
        ],
    ]);
    exit;
};

try {
    $pdo = DB::pdo();

    if ($user_id > 0) {
        $emitirUsuario(BusquedaJugadorInscripcionService::buscarUsuarioPorId($pdo, $user_id));
    }

    if ($consulta === '') {
        echo json_encode(['success' => false, 'error' => 'Indique cédula, ID, nombre, email o teléfono']);
        exit;
    }

    $tipo = BusquedaJugadorInscripcionService::clasificarConsulta($consulta);
    if ($tipo === 'cedula' || $tipo === 'id_o_cedula_corta') {
        if ($tipo === 'id_o_cedula_corta') {
            $id = (int) preg_replace('/\D/', '', $consulta);
            $u = BusquedaJugadorInscripcionService::buscarUsuarioPorId($pdo, $id);
            if ($u !== null) {
                $emitirUsuario($u);
            }
        }
        $nac = BusquedaJugadorInscripcionService::normalizarNacionalidad((string) ($_GET['nacionalidad'] ?? 'V'));
        $dig = BusquedaJugadorInscripcionService::cedulaSoloDigitos($consulta);
        $emitirUsuario(BusquedaJugadorInscripcionService::buscarUsuarioPorCedula($pdo, $nac, $dig));
    }

    if (in_array($tipo, ['email', 'nombre', 'telefono'], true)) {
        $rows = BusquedaJugadorInscripcionService::buscarUsuariosPorConsulta($pdo, $consulta, 2);
        if (count($rows) > 1) {
            echo json_encode([
                'success' => false,
                'error' => 'Hay varios jugadores con ese criterio. Use cédula o ID.',
            ]);
            exit;
        }
        $emitirUsuario($rows[0] ?? null);
    }

    $emitirUsuario(null);
} catch (Throwable $e) {
    error_log('search_usuario_inscripcion_sitio.php - Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Error al buscar']);
}
