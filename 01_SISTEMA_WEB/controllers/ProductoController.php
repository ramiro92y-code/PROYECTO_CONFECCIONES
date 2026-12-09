<?php
// controllers/ProductoController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: no se expone Access-Control-Allow-Origin.
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('productos');

require_once __DIR__ . '/../models/Producto.php';

$modelo = new Producto();
$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

/**
 * Devuelve el id como entero > 0, o null si el valor no es un entero positivo.
 */
$idPositivo = static function ($valor): ?int {
    if (is_int($valor) && $valor > 0) {
        return $valor;
    }
    if (is_string($valor) && ctype_digit(trim($valor)) && (int)$valor > 0) {
        return (int)$valor;
    }
    return null;
};

try {
    if ($metodo === 'GET' && ($accion === 'listar' || $accion === '')) {
        echo json_encode($modelo->listar());
        exit;
    }

    if ($metodo === 'POST' && $accion === '') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;

        // id: ausente/null/vacío = creación; cualquier otro valor debe ser entero > 0.
        $id = null;
        if (array_key_exists('id', $input) && $input['id'] !== null && $input['id'] !== '') {
            $id = $idPositivo($input['id']);
            if ($id === null) {
                http_response_code(400);
                echo json_encode(["error" => "ID de producto no válido."]);
                exit;
            }
        }

        // Crear sin id, editar con id.
        Acceso::autorizarOperacion($id === null ? 'productos.crear' : 'productos.editar');

        $codigo = trim($input['codigo'] ?? '');
        $nombre = trim($input['nombre'] ?? '');
        $talla = trim($input['talla'] ?? '');
        $color = trim($input['color'] ?? '');

        if (empty($codigo) || empty($nombre) || empty($talla) || empty($color)) {
            http_response_code(400);
            echo json_encode(["error" => "Código, Nombre, Talla y Color son obligatorios."]);
            exit;
        }

        if ($modelo->existeCodigo($codigo, $id)) {
            http_response_code(400);
            echo json_encode(["error" => "El código de producto '$codigo' ya existe."]);
            exit;
        }

        $datos = [
            'codigo'      => $codigo,
            'nombre'      => $nombre,
            'descripcion' => $input['descripcion'] ?? '',
            'talla'       => $talla,
            'color'       => $color,
            'precio'      => (float)($input['precio'] ?? 0),
            'estado'      => $input['estado'] ?? 'Activo'
        ];

        if ($id !== null) {
            $modelo->actualizar($id, $datos);
            echo json_encode(["mensaje" => "Prenda/Producto actualizado con éxito."]);
        } else {
            $modelo->crear($datos);
            echo json_encode(["mensaje" => "Prenda/Producto registrado con éxito."]);
        }
        exit;
    }

    // DELETE solo sin acción o POST action=eliminar.
    if (
        ($metodo === 'DELETE' && $accion === '')
        || ($metodo === 'POST' && $accion === 'eliminar')
    ) {
        $id = $idPositivo($_GET['id'] ?? null);
        if ($id === null) {
            $input = json_decode(file_get_contents("php://input"), true);
            $id = $idPositivo($input['id'] ?? null);
        }

        if ($id === null) {
            http_response_code(400);
            echo json_encode(["error" => "ID de producto no válido."]);
            exit;
        }

        if ($modelo->eliminar($id)) {
            echo json_encode(["mensaje" => "Prenda/Producto eliminado con éxito."]);
        } else {
            http_response_code(400);
            echo json_encode(["error" => "No se pudo eliminar el producto. Puede tener órdenes de producción asociadas."]);
        }
        exit;
    }

    // Default deny: una combinación no despachada no debe responder 200 vacío.
    http_response_code(404);
    echo json_encode(["error" => "Ruta no encontrada."]);

} catch (PDOException $e) {
    // Clave foránea: el producto tiene órdenes de producción asociadas.
    if ((string)$e->getCode() === '23000') {
        http_response_code(409);
        echo json_encode(["error" => "No se puede eliminar: el producto tiene órdenes de producción asociadas."]);
    } else {
        error_log('[ProductoController] ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(["error" => "Error interno del servidor."]);
    }
} catch (Exception $e) {
    error_log('[ProductoController] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Error interno del servidor."]);
}
