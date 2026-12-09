<?php
// controllers/KardexController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: se retiró Access-Control-Allow-Origin: *.
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('kardex');

require_once __DIR__ . '/../models/Kardex.php';

$kardex = new Kardex();
$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

// Identidad exclusivamente de la sesión autenticada y revalidada contra la BD.
$usuario = Acceso::usuarioActual();
$usuarioId = (int)$usuario['id'];

// Solo GET (consulta) y POST (escritura) están permitidos en este recurso.
// Acceso ya resuelve esta matriz; las guardas se conservan como defensa.
if (!in_array($metodo, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    echo json_encode([
        "exito" => false,
        "error" => "Método no permitido. Use GET para consultar o POST para registrar."
    ]);
    exit;
}

// Las operaciones que modifican datos solo se aceptan por POST.
if ($metodo === 'GET' && in_array($accion, ['registrar', 'actualizar', 'eliminar'], true)) {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode([
        "exito" => false,
        "error" => "Método no permitido: la acción '{$accion}' requiere POST."
    ]);
    exit;
}

// Las consultas no se atienden por POST.
if ($metodo === 'POST' && in_array($accion, ['listar', 'resumen'], true)) {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode([
        "exito" => false,
        "error" => "Método no permitido: la acción '{$accion}' es de consulta y requiere GET."
    ]);
    exit;
}

try {
    // 1. LISTAR MOVIMIENTOS
    if ($metodo === 'GET' && ($accion === 'listar' || $accion === '')) {
        $mpId = !empty($_GET['materia_prima_id']) ? (int)$_GET['materia_prima_id'] : null;
        $tipo = !empty($_GET['tipo']) ? trim($_GET['tipo']) : null;

        $movimientos = $kardex->listar($mpId, $tipo);
        echo json_encode([
            "exito" => true,
            "total" => count($movimientos),
            "data"  => $movimientos
        ]);
        exit;
    }

    // 2. RESUMEN DE KARDEX Y VALUACIÓN
    if ($metodo === 'GET' && $accion === 'resumen') {
        $resumen = $kardex->obtenerResumen();
        echo json_encode([
            "exito" => true,
            "data"  => $resumen
        ]);
        exit;
    }

    // 3. REGISTRAR NUEVO MOVIMIENTO (únicamente por POST)
    if ($metodo === 'POST' && ($accion === '' || $accion === 'registrar')) {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;

        $materiaPrimaId = $input['materia_prima_id'] ?? null;
        $tipoMovimiento = $input['tipo_movimiento'] ?? null;
        $cantidad       = $input['cantidad'] ?? null;
        $costoUnitario  = $input['costo_unitario'] ?? null;
        $motivo         = $input['motivo'] ?? '';

        if (empty($materiaPrimaId) || empty($tipoMovimiento) || empty($cantidad)) {
            http_response_code(400);
            echo json_encode([
                "exito" => false,
                "error" => "Los campos 'materia_prima_id', 'tipo_movimiento' y 'cantidad' son obligatorios."
            ]);
            exit;
        }

        $datos = [
            'materia_prima_id' => (int)$materiaPrimaId,
            'tipo_movimiento'  => trim($tipoMovimiento),
            'cantidad'         => (float)$cantidad,
            'costo_unitario'   => (float)$costoUnitario,
            'usuario_id'       => $usuarioId,
            'motivo'           => trim($motivo)
        ];

        $idInsertado = $kardex->registrar($datos);

        echo json_encode([
            "exito"   => true,
            "mensaje" => "Movimiento de Kardex registrado correctamente.",
            "id"      => $idInsertado
        ]);
        exit;
    }

    // Si no coincide ninguna acción
    http_response_code(404);
    echo json_encode(["exito" => false, "error" => "Ruta o acción no encontrada."]);

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(["exito" => false, "error" => $e->getMessage()]);
} catch (Exception $e) {
    error_log('[KardexController] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["exito" => false, "error" => "Error interno del servidor."]);
}
