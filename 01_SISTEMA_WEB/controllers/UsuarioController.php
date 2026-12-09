<?php
// controllers/UsuarioController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: se retiró Access-Control-Allow-Origin: *.
header("Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';
require_once __DIR__ . '/../config/UsuarioAdminGuard.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('usuarios');

require_once __DIR__ . '/../models/usuario.php';

$modelo = new Usuario();
$db = Database::getConnection();
$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

/**
 * Normaliza el estado de usuario a 1/0 de forma estricta.
 * Acepta true/false, 1/0 y '1'/'0', 'Activo'/'Inactivo' (sin ambigüedades).
 */
$normalizarEstado = static function ($valor): ?int {
    if (is_bool($valor)) {
        return $valor ? 1 : 0;
    }
    if (is_int($valor)) {
        return ($valor === 1 || $valor === 0) ? $valor : null;
    }
    if (is_string($valor)) {
        $texto = strtolower(trim($valor));
        if ($texto === '1' || $texto === 'activo') {
            return 1;
        }
        if ($texto === '0' || $texto === 'inactivo') {
            return 0;
        }
    }
    return null;
};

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
    // 1. LISTAR USUARIOS
    if ($metodo === 'GET' && ($accion === 'listar' || $accion === '')) {
        echo json_encode(["exito" => true, "data" => $modelo->listar()]);
        exit;
    }

    // 2. LISTAR ROLES (cualquiera de P38/P39/P40; ya validado por la ruta)
    if ($metodo === 'GET' && $accion === 'roles') {
        echo json_encode(["exito" => true, "data" => $modelo->listarRoles()]);
        exit;
    }

    // 3. OBTENER USUARIO POR ID
    if ($metodo === 'GET' && $accion === 'obtener') {
        $id = (int)($_GET['id'] ?? 0);
        $usuario = $modelo->obtenerPorId($id);
        if ($usuario) {
            echo json_encode(["exito" => true, "data" => $usuario]);
        } else {
            http_response_code(404);
            echo json_encode(["exito" => false, "error" => "Usuario no encontrado."]);
        }
        exit;
    }

    // 4. CREAR O EDITAR (POST)
    if ($metodo === 'POST' && $accion === '') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;

        // id: ausente/null/vacío = creación; cualquier otro valor debe ser entero > 0.
        $id = null;
        if (array_key_exists('id', $input) && $input['id'] !== null && $input['id'] !== '') {
            $id = $idPositivo($input['id']);
            if ($id === null) {
                http_response_code(400);
                echo json_encode(["exito" => false, "error" => "ID de usuario no válido."]);
                exit;
            }
        }

        // P39 si crea, P40 si edita. Se decide antes de validar el resto del cuerpo.
        Acceso::autorizarOperacion($id === null ? 'usuarios.crear' : 'usuarios.editar');

        $nombre = trim($input['nombre_completo'] ?? '');
        $email = trim($input['email'] ?? '');
        $rol_id = (int)($input['rol_id'] ?? 0);
        $password = trim($input['password'] ?? '');

        if (empty($nombre) || empty($email) || $rol_id <= 0) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "Nombre, Email y Rol son obligatorios."]);
            exit;
        }

        if (!$id && empty($password)) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "La contraseña es obligatoria para nuevos usuarios."]);
            exit;
        }

        // El rol debe existir y estar activo antes de crear o editar.
        $stmtRol = $db->prepare('SELECT id FROM roles WHERE id = :id AND estado = 1 LIMIT 1');
        $stmtRol->execute([':id' => $rol_id]);
        if ($stmtRol->fetchColumn() === false) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "El rol seleccionado no existe o está inactivo."]);
            exit;
        }

        // Estado estricto: se rechaza cualquier valor ambiguo.
        $estadoValor = array_key_exists('estado', $input) ? $input['estado'] : 'Activo';
        $estadoInt = $normalizarEstado($estadoValor);
        if ($estadoInt === null) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "El estado del usuario no es válido."]);
            exit;
        }

        if ($modelo->existeEmail($email, $id)) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "El correo electrónico '$email' ya se encuentra registrado."]);
            exit;
        }

        $datos = [
            'nombre_completo' => $nombre,
            'email'           => $email,
            'rol_id'          => $rol_id,
            'password'        => $password,
            'estado'          => $estadoInt
        ];

        if ($id !== null) {
            // Editar puede degradar (rol) o desactivar (estado) al último admin.
            $db->beginTransaction();
            try {
                UsuarioAdminGuard::proteger($db, $id, $rol_id, $estadoInt, false);
                $modelo->actualizar($id, $datos);
                $db->commit();
            } catch (UltimoAdminException $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                responderError(409, 'ULTIMO_ADMINISTRADOR: ' . $e->getMessage());
            } catch (ConfiguracionRbacIncompletaException $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('[RBAC] ' . $e->getMessage());
                responderError(500, 'CONFIGURACION_RBAC_INCOMPLETA: No fue posible verificar la configuración de administradores.');
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('[UsuarioController] Error al actualizar usuario: ' . $e->getMessage());
                responderError(500, 'No fue posible actualizar el usuario.');
            }

            echo json_encode(["exito" => true, "mensaje" => "Usuario actualizado correctamente."]);
        } else {
            // Crear no reduce administradores; no requiere guard.
            $modelo->crear($datos);
            echo json_encode(["exito" => true, "mensaje" => "Usuario registrado con éxito."]);
        }
        exit;
    }

    // 5. CAMBIAR ESTADO
    if ($metodo === 'POST' && $accion === 'cambiar_estado') {
        $input = json_decode(file_get_contents("php://input"), true) ?? $_POST;
        $id = $idPositivo($input['id'] ?? null);
        $estadoInt = $normalizarEstado($input['estado'] ?? null);

        if ($id === null || $estadoInt === null) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID o estado no válido."]);
            exit;
        }

        $db->beginTransaction();
        try {
            UsuarioAdminGuard::proteger($db, $id, null, $estadoInt, false);
            $modelo->cambiarEstado($id, $estadoInt === 1);
            $db->commit();
        } catch (UltimoAdminException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            responderError(409, 'ULTIMO_ADMINISTRADOR: ' . $e->getMessage());
        } catch (ConfiguracionRbacIncompletaException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[RBAC] ' . $e->getMessage());
            responderError(500, 'CONFIGURACION_RBAC_INCOMPLETA: No fue posible verificar la configuración de administradores.');
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[UsuarioController] Error al cambiar estado: ' . $e->getMessage());
            responderError(500, 'No fue posible cambiar el estado del usuario.');
        }

        echo json_encode(["exito" => true, "mensaje" => "Estado de usuario actualizado."]);
        exit;
    }

    // 6. ELIMINAR (POST ?action=eliminar o DELETE sin acción)
    if ($metodo === 'DELETE' || ($metodo === 'POST' && $accion === 'eliminar')) {
        $id = $idPositivo($_GET['id'] ?? null);
        if ($id === null) {
            $input = json_decode(file_get_contents("php://input"), true);
            $id = $idPositivo($input['id'] ?? null);
        }

        if ($id === null) {
            http_response_code(400);
            echo json_encode(["exito" => false, "error" => "ID no válido."]);
            exit;
        }

        $db->beginTransaction();
        try {
            UsuarioAdminGuard::proteger($db, $id, null, 0, true);
            $eliminado = $modelo->eliminar($id);
            if (!$eliminado) {
                $db->rollBack();
                responderError(400, 'No fue posible eliminar el usuario.');
            }
            $db->commit();
        } catch (UltimoAdminException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            responderError(409, 'ULTIMO_ADMINISTRADOR: ' . $e->getMessage());
        } catch (ConfiguracionRbacIncompletaException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[RBAC] ' . $e->getMessage());
            responderError(500, 'CONFIGURACION_RBAC_INCOMPLETA: No fue posible verificar la configuración de administradores.');
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // Clave foránea: el usuario tiene movimientos u órdenes asociadas.
            if ((string)$e->getCode() === '23000') {
                responderError(409, 'No se puede eliminar: el usuario tiene movimientos de inventario u órdenes de producción asociadas.');
            }
            error_log('[UsuarioController] Error al eliminar usuario: ' . $e->getMessage());
            responderError(500, 'No fue posible eliminar el usuario.');
        } catch (InvalidArgumentException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            responderError(400, $e->getMessage());
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('[UsuarioController] Error al eliminar usuario: ' . $e->getMessage());
            responderError(500, 'No fue posible eliminar el usuario.');
        }

        echo json_encode(["exito" => true, "mensaje" => "Usuario eliminado correctamente."]);
        exit;
    }

    // Default deny: una combinación no despachada no debe responder 200 vacío.
    http_response_code(404);
    echo json_encode(["exito" => false, "error" => "Ruta no encontrada."]);

} catch (Throwable $e) {
    error_log('[UsuarioController] Error no controlado: ' . $e->getMessage());
    responderError(500, 'Error interno del servidor.');
}
