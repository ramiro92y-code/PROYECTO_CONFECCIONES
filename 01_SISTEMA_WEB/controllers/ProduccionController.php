<?php
// controllers/ProduccionController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: se retiró Access-Control-Allow-Origin: *.
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('produccion');

require_once __DIR__ . '/../models/Produccion.php';

$modelo = new Produccion();
$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

// Identidad exclusivamente de la sesión autenticada y revalidada contra la BD.
$usuario = Acceso::usuarioActual();
$usuarioId = (int)$usuario['id'];

try {
    // 1. GESTIÓN DE CABECERA DE ÓRDENES
    if ($metodo === 'GET' && ($accion === 'listar' || $accion === '')) {
        echo json_encode(["exito" => true, "data" => $modelo->listar()]);
        exit;
    }

    if ($metodo === 'GET' && $accion === 'obtener') {
        $id = (int)($_GET['id'] ?? 0);
        $orden = $modelo->obtenerPorId($id);
        if ($orden) {
            echo json_encode(["exito" => true, "data" => $orden]);
        } else {
            http_response_code(404);
            echo json_encode(["exito" => false, "error" => "Orden no encontrada."]);
        }
        exit;
    }


    // 2. GESTIÓN DE INSUMOS (MPD)

    if ($metodo === 'GET' && $accion === 'insumos') {
        $orden_id = (int)($_GET['orden_id'] ?? 0);
        $insumos = $modelo->listarInsumos($orden_id);
        echo json_encode(["exito" => true, "data" => $insumos]);
        exit;
    }

    if ($metodo === 'POST' && $accion === 'agregar_insumo') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $input['usuario_id'] = $usuarioId;

        $idInsertado = $modelo->agregarInsumo($input);
        echo json_encode([
            "exito"   => true,
            "mensaje" => "Insumo asignado a la orden y descontado de almacén.",
            "id"      => $idInsertado
        ]);
        exit;
    }

    if (($metodo === 'POST' || $metodo === 'DELETE') && $accion === 'eliminar_insumo') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $detalle_id = (int)($input['detalle_id'] ?? ($_GET['detalle_id'] ?? 0));

        if ($detalle_id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID de detalle no válido."]);
            exit;
        }

        $modelo->eliminarInsumo($detalle_id, $usuarioId);
        echo json_encode([
            "exito"   => true,
            "mensaje" => "Insumo retirado de la orden y reintegrado a almacén."
        ]);
        exit;
    }

    
    // 3. GESTIÓN DE MANO DE OBRA (MOD)

    if ($metodo === 'GET' && $accion === 'mano_obra') {
        $orden_id = (int)($_GET['orden_id'] ?? 0);
        $manoObra = $modelo->listarManoObra($orden_id);
        echo json_encode(["exito" => true, "data" => $manoObra]);
        exit;
    }

    if ($metodo === 'POST' && $accion === 'agregar_mano_obra') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $idInsertado = $modelo->agregarManoObra($input);
        echo json_encode([
            "exito"   => true,
            "mensaje" => "Mano de obra registrada para la orden.",
            "id"      => $idInsertado
        ]);
        exit;
    }

    if (($metodo === 'POST' || $metodo === 'DELETE') && $accion === 'eliminar_mano_obra') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $mo_id = (int)($input['mo_id'] ?? ($_GET['mo_id'] ?? 0));

        if ($mo_id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID de mano de obra no válido."]);
            exit;
        }

        $modelo->eliminarManoObra($mo_id);
        echo json_encode([
            "exito"   => true,
            "mensaje" => "Registro de mano de obra eliminado."
        ]);
        exit;
    }

    
    // 4. CREAR, EDITAR O CANCELAR ORDEN (CABECERA)
    
    if ($metodo === 'POST' && $accion === '') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;

        // id: ausente/null/vacío = creación; cualquier otro valor debe ser entero > 0.
        $id = null;
        if (array_key_exists('id', $input) && $input['id'] !== null && $input['id'] !== '') {
            $idCrudo = $input['id'];
            $idValido = (is_int($idCrudo) && $idCrudo > 0)
                || (is_string($idCrudo) && ctype_digit(trim($idCrudo)) && (int)$idCrudo > 0);

            if (!$idValido) {
                http_response_code(400);
                echo json_encode(["exito" => false, "error" => "ID de orden no válido."]);
                exit;
            }
            $id = (int)$idCrudo;
        }

        // estado: debe ser texto; se normaliza a minúsculas para comparar con el ENUM.
        $estado = null;
        if (array_key_exists('estado', $input) && $input['estado'] !== null) {
            if (!is_string($input['estado'])) {
                http_response_code(400);
                echo json_encode(["exito" => false, "error" => "El estado debe ser texto."]);
                exit;
            }
            $estado = strtolower(trim($input['estado']));
        }

        // El ENUM de la BD no debe convertirse en un error 500: se valida aquí.
        $estadosValidos = ['pendiente', 'en_corte', 'en_costura', 'en_acabados', 'terminado', 'cancelado'];
        if ($estado !== null && $estado !== '' && !in_array($estado, $estadosValidos, true)) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "Estado de orden no válido."]);
            exit;
        }

        // P17 si crea, P18 si edita. Toda vía que deje la orden en "cancelado"
        // exige además P19, sin importar si la orden se crea o se actualiza.
        Acceso::autorizarOperacion($id === null ? 'produccion.crear' : 'produccion.editar');
        if ($estado === 'cancelado') {
            Acceso::autorizarOperacion('produccion.cancelar');
        }

        $numero_orden = trim($input['numero_orden'] ?? '');
        $producto_id = (int)($input['producto_id'] ?? 0);
        $cantidad = (int)($input['cantidad'] ?? 0);

        if (empty($numero_orden) || $producto_id <= 0 || $cantidad <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "N° Orden, Prenda y Cantidad (> 0) son obligatorios."]);
            exit;
        }

        if ($modelo->existeNumeroOrden($numero_orden, $id)) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "El N° de orden '$numero_orden' ya existe."]);
            exit;
        }

        $datos = [
            'numero_orden'   => $numero_orden,
            'producto_id'    => $producto_id,
            'usuario_id'     => $usuarioId,
            'cantidad'       => $cantidad,
            'fecha_inicio'   => array_key_exists('fecha_inicio', $input) ? $input['fecha_inicio'] : null,
            'fecha_entrega'  => $input['fecha_entrega'] ?? null,
            'estado'         => $estado !== null && $estado !== '' ? $estado : ($id === null ? 'pendiente' : ''),
            'observaciones'  => $input['observaciones'] ?? ''
        ];

        if ($id !== null) {
            $modelo->actualizar($id, $datos);
            echo json_encode(["exito" => true, "mensaje" => "Orden de producción actualizada con éxito."]);
        } else {
            $nuevoId = $modelo->crear($datos);
            echo json_encode(["exito" => true, "mensaje" => "Orden de producción registrada con éxito.", "id" => $nuevoId]);
        }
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
            echo json_encode(["exito" => true, "mensaje" => "Orden de producción eliminada con éxito."]);
        } else {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "No se pudo eliminar la orden de producción."]);
        }
        exit;
    }

    // Default deny: una combinación no despachada no debe responder 200 vacío.
    http_response_code(404);
    echo json_encode(["exito" => false, "error" => "Ruta no encontrada."]);

} catch (PDOException $e) {
    // Los triggers de integridad usan SQLSTATE 45000 para reglas de negocio
    // (p. ej. stock insuficiente). No son errores internos: responden 400.
    if ((string)$e->getCode() === '45000') {
        $mensaje = $e->getMessage();
        if (preg_match('/Error:\s*(.+)$/s', $mensaje, $m)) {
            $mensaje = trim($m[1]);
        }
        http_response_code(400);
        echo json_encode(["exito" => false, "error" => $mensaje]);
    } else {
        http_response_code(500);
        echo json_encode(["exito" => false, "error" => "Error interno en el servidor."]);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(["exito" => false, "error" => $e->getMessage()]);
} catch (Exception $e) {
    error_log('[ProduccionController] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["exito" => false, "error" => "Error interno del servidor."]);
}
