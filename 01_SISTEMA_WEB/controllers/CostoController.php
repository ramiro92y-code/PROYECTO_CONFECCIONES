<?php
// controllers/CostoController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: se retiró Access-Control-Allow-Origin: *.
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('costos');

require_once __DIR__ . '/../models/Costo.php';

$modelo = new Costo();
$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

try {
    // 1. LISTAR LIQUIDACIONES
    if ($metodo === 'GET' && ($accion === 'listar' || $accion === '')) {
        echo json_encode(["exito" => true, "data" => $modelo->listar()]);
        exit;
    }

    // 2. CALCULAR COSTOS REALES EN VIVO DESDE INSUMOS Y MANO DE OBRA
    if ($metodo === 'GET' && $accion === 'calcular_reales') {
        $orden_id = (int)($_GET['orden_id'] ?? 0);
        if ($orden_id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID de orden no válido."]);
            exit;
        }

        $calculo = $modelo->calcularCostosRealesOrden($orden_id);
        echo json_encode(["exito" => true, "data" => $calculo]);
        exit;
    }

    // 3. GESTIÓN DE COSTOS INDIRECTOS (CIF)
    if ($metodo === 'GET' && $accion === 'cif') {
        $orden_id = (int)($_GET['orden_id'] ?? 0);
        echo json_encode(["exito" => true, "data" => $modelo->listarCIF($orden_id)]);
        exit;
    }

    if ($metodo === 'POST' && $accion === 'agregar_cif') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $orden_id = (int)($input['orden_id'] ?? 0);
        $concepto = trim($input['concepto'] ?? '');
        $monto    = (float)($input['monto'] ?? 0);

        if ($orden_id <= 0 || empty($concepto) || $monto <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "Concepto y Monto (> 0) son obligatorios."]);
            exit;
        }

        $modelo->agregarCIF($orden_id, $concepto, $monto);
        echo json_encode(["exito" => true, "mensaje" => "Costo indirecto registrado correctamente."]);
        exit;
    }

    if (($metodo === 'POST' || $metodo === 'DELETE') && $accion === 'eliminar_cif') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $id = (int)($input['id'] ?? ($_GET['id'] ?? 0));

        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID no válido."]);
            exit;
        }

        $modelo->eliminarCIF($id);
        echo json_encode(["exito" => true, "mensaje" => "Costo indirecto eliminado."]);
        exit;
    }

    // 4. OBTENER FICHA TÉCNICA COMPLETA DE COSTOS
    if ($metodo === 'GET' && $accion === 'ficha') {
        $orden_id = (int)($_GET['orden_id'] ?? 0);
        if ($orden_id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID de orden no válido."]);
            exit;
        }

        $ficha = $modelo->obtenerFichaCompleta($orden_id);
        echo json_encode(["exito" => true, "data" => $ficha]);
        exit;
    }

    // 5. REGISTRAR O ACTUALIZAR LIQUIDACIÓN FINAL
    if ($metodo === 'POST' && $accion === '') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $orden_id = (int)($input['orden_id'] ?? 0);

        if ($orden_id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "Debe seleccionar una orden de producción."]);
            exit;
        }

        // E2-A: la ruta es POST sin acción. El permiso se decide por la
        // existencia de la hoja de costos: P32 si no existe, P33 si ya existe.
        $db = Database::getConnection();
        $stmtHoja = $db->prepare('SELECT 1 FROM costos_produccion WHERE orden_id = :orden_id LIMIT 1');
        $stmtHoja->execute([':orden_id' => $orden_id]);
        $existeHoja = $stmtHoja->fetchColumn() !== false;

        Acceso::autorizarOperacion($existeHoja ? 'costos.editar' : 'costos.liquidar');

        $datos = [
            'orden_id'            => $orden_id,
            'total_mpd'           => (float)($input['total_mpd'] ?? 0),
            'total_mod'           => (float)($input['total_mod'] ?? 0),
            'total_cif'           => (float)($input['total_cif'] ?? 0),
            'margen_utilidad_pct' => (float)($input['margen_utilidad_pct'] ?? 30.00)
        ];

        $modelo->registrarOActualizar($datos);
        echo json_encode(["exito" => true, "mensaje" => "Costos consolidados y liquidados correctamente."]);
        exit;
    }

    // La ruta ya garantiza que solo llega aquí DELETE sin acción o POST ?action=eliminar.
    if ($metodo === 'DELETE' || ($metodo === 'POST' && $accion === 'eliminar')) {
        $id = $_GET['id'] ?? null;
        if (!$id) {
            $input = json_decode(file_get_contents("php://input"), true);
            $id = $input['id'] ?? null;
        }

        if ($id && $modelo->eliminar((int)$id)) {
            echo json_encode(["exito" => true, "mensaje" => "Hoja de costos eliminada."]);
        } else {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "No se pudo eliminar la hoja de costos."]);
        }
        exit;
    }

    // Default deny: una combinación no despachada no debe responder 200 vacío.
    http_response_code(404);
    echo json_encode(["exito" => false, "error" => "Ruta no encontrada."]);

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(["exito" => false, "error" => $e->getMessage()]);
} catch (Exception $e) {
    error_log('[CostoController] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["exito" => false, "error" => "Error interno del servidor."]);
}
