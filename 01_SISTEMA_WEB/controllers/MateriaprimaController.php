<?php
// controllers/MateriaPrimaController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: no se expone Access-Control-Allow-Origin.
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('materia_prima');

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/MateriaPrima.php';
require_once __DIR__ . '/../models/Kardex.php';

$db = Database::getConnection();
$modelo = new MateriaPrima();
$kardex = new Kardex();
$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

// Identidad exclusivamente de la sesión autenticada y revalidada contra la BD.
$usuario = Acceso::usuarioActual();
$usuarioId = (int)$usuario['id'];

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

/**
 * Consulta el ID real de la categoría en la tabla 'categorias_mp' por nombre o ID.
 * Si no existe, retorna null (no usa valores predeterminados ni mapas fijos).
 */
function resolverCategoriaId(PDO $db, $valor): ?int {
    if (empty($valor) && $valor !== '0' && $valor !== 0) {
        return null;
    }

    if (is_numeric($valor) && (int)$valor > 0) {
        $stmt = $db->prepare("SELECT id FROM categorias_mp WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$valor]);
        $res = $stmt->fetch();
        return $res ? (int)$res['id'] : null;
    }

    $stmt = $db->prepare("SELECT id FROM categorias_mp WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(:nombre)) LIMIT 1");
    $stmt->execute([':nombre' => (string)$valor]);
    $res = $stmt->fetch();
    return $res ? (int)$res['id'] : null;
}

/**
 * Consulta el ID real de la unidad de medida en la tabla 'unidades_medida' por nombre o ID.
 * Si no existe, retorna null (no usa valores predeterminados ni mapas fijos).
 */
function resolverUnidadId(PDO $db, $valor): ?int {
    if (empty($valor) && $valor !== '0' && $valor !== 0) {
        return null;
    }

    if (is_numeric($valor) && (int)$valor > 0) {
        $stmt = $db->prepare("SELECT id FROM unidades_medida WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$valor]);
        $res = $stmt->fetch();
        return $res ? (int)$res['id'] : null;
    }

    $stmt = $db->prepare("SELECT id FROM unidades_medida WHERE LOWER(TRIM(nombre)) = LOWER(TRIM(:val1)) OR LOWER(TRIM(abreviatura)) = LOWER(TRIM(:val2)) LIMIT 1");
    $stmt->execute([':val1' => (string)$valor, ':val2' => (string)$valor]);
    $res = $stmt->fetch();
    return $res ? (int)$res['id'] : null;
}

try {
    // 1. LISTAR TODOS
    if ($metodo === 'GET' && ($accion === 'listar' || $accion === '')) {
        echo json_encode($modelo->listar(), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // 2. CREAR O EDITAR (POST)
    if ($metodo === 'POST' && $accion === '') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;

        // id: ausente/null/vacío = creación; cualquier otro valor debe ser entero > 0.
        $id = null;
        if (array_key_exists('id', $input) && $input['id'] !== null && $input['id'] !== '') {
            $id = $idPositivo($input['id']);
            if ($id === null) {
                http_response_code(400);
                echo json_encode(["error" => "ID de materia prima no válido."], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        // P17/P18 equivalentes: crear sin id, editar con id.
        Acceso::autorizarOperacion($id === null ? 'materia_prima.crear' : 'materia_prima.editar');

        $codigo = trim($input['codigo'] ?? '');
        $nombre = trim($input['nombre'] ?? '');

        if (empty($codigo) || empty($nombre)) {
            http_response_code(400);
            echo json_encode(["error" => "Código y Nombre son obligatorios."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($modelo->existeCodigo($codigo, $id)) {
            http_response_code(400);
            echo json_encode(["error" => "El código '$codigo' ya está registrado."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Obtener ID real de categoría consultando la base de datos
        $tipoInput = trim((string)($input['tipo'] ?? ($input['categoria'] ?? '')));
        if ($tipoInput === '') {
            http_response_code(400);
            echo json_encode(["error" => "Debe especificar la categoría o tipo de materia prima."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $categoriaId = resolverCategoriaId($db, $tipoInput);
        if ($categoriaId === null) {
            http_response_code(400);
            echo json_encode(["error" => "La categoría '$tipoInput' no existe en la base de datos."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Obtener ID real de unidad de medida consultando la base de datos
        $unidadInput = trim((string)($input['unidad'] ?? ($input['unidad_medida'] ?? '')));
        if ($unidadInput === '') {
            http_response_code(400);
            echo json_encode(["error" => "Debe especificar la unidad de medida."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $unidadId = resolverUnidadId($db, $unidadInput);
        if ($unidadId === null) {
            http_response_code(400);
            echo json_encode(["error" => "La unidad de medida '$unidadInput' no existe en la base de datos."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $datos = [
            'codigo'           => $codigo,
            'nombre'           => $nombre,
            'categoria_id'     => $categoriaId,
            'unidad_medida_id' => $unidadId,
            'proveedor_id'     => !empty($input['proveedorId']) ? (int)$input['proveedorId'] : null,
            'stock'            => array_key_exists('stock', $input) ? (float)$input['stock'] : null,
            'stock_minimo'     => (float)($input['stockMinimo'] ?? 0),
            'precio'           => (float)($input['precio'] ?? 0),
            'estado'           => $input['estado'] ?? 'Activo'
        ];

        // El stock nunca se escribe directamente: se registra como movimiento de Kardex.
        try {
            $db->beginTransaction();

            if ($id !== null) {
                // Bloqueo pesimista: el stock anterior debe leerse dentro de la
                // transacción para que dos ediciones concurrentes no se pisen.
                $stmtStock = $db->prepare(
                    "SELECT stock_actual FROM materia_prima WHERE id = :id FOR UPDATE"
                );
                $stmtStock->execute([':id' => $id]);
                $filaStock = $stmtStock->fetch(PDO::FETCH_ASSOC);
                if ($filaStock === false) {
                    $db->rollBack();
                    http_response_code(404);
                    echo json_encode(["error" => "La materia prima indicada no existe."], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $stockAnterior = (float)$filaStock['stock_actual'];

                // Si el cliente omite "stock", se conserva el actual y no se
                // genera ningún movimiento de Kardex (evita vaciados accidentales).
                if ($datos['stock'] === null) {
                    $datos['stock'] = $stockAnterior;
                    $diferencia = 0.0;
                } else {
                    $diferencia = (float)$datos['stock'] - $stockAnterior;
                }

                $modelo->actualizar($id, $datos);

                if (abs($diferencia) > 0.0001) {
                    $kardex->registrar([
                        'materia_prima_id' => $id,
                        'tipo_movimiento'  => $diferencia > 0 ? 'ajuste_positivo' : 'ajuste_negativo',
                        'cantidad'         => abs($diferencia),
                        'costo_unitario'   => (float)$datos['precio'],
                        'usuario_id'       => $usuarioId,
                        'motivo'           => 'Ajuste por edición de materia prima'
                    ]);
                }

                $db->commit();
                echo json_encode(["mensaje" => "Materia prima actualizada correctamente."], JSON_UNESCAPED_UNICODE);
            } else {
                if ($datos['stock'] === null) {
                    $datos['stock'] = 0.0;
                }
                $nuevoId = $modelo->crear($datos);

                if ((float)$datos['stock'] > 0) {
                    $kardex->registrar([
                        'materia_prima_id' => $nuevoId,
                        'tipo_movimiento'  => 'entrada_compra',
                        'cantidad'         => (float)$datos['stock'],
                        'costo_unitario'   => (float)$datos['precio'],
                        'usuario_id'       => $usuarioId,
                        'motivo'           => 'Stock inicial'
                    ]);
                }

                $db->commit();
                echo json_encode(["mensaje" => "Materia prima registrada con éxito."], JSON_UNESCAPED_UNICODE);
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        exit;
    }

    // 3. ELIMINAR (DELETE sin acción o POST action=eliminar)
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
            echo json_encode(["error" => "ID de materia prima no válido."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            $eliminado = $modelo->eliminar($id);
        } catch (PDOException $e) {
            // Clave foránea: el insumo tiene movimientos de Kardex o está en uso.
            if ((string)$e->getCode() === '23000') {
                http_response_code(409);
                echo json_encode([
                    "error" => "No se puede eliminar: el insumo tiene movimientos de Kardex o está asociado a una orden de producción."
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            throw $e;
        }

        if ($eliminado) {
            echo json_encode(["mensaje" => "Registro eliminado correctamente."], JSON_UNESCAPED_UNICODE);
        } else {
            http_response_code(400);
            echo json_encode(["error" => "No se pudo eliminar el registro."], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    // Default deny: una combinación no despachada no debe responder 200 vacío.
    http_response_code(404);
    echo json_encode(["error" => "Ruta no encontrada."], JSON_UNESCAPED_UNICODE);

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(["error" => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    error_log('[MateriaprimaController] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Error interno del servidor."], JSON_UNESCAPED_UNICODE);
}
