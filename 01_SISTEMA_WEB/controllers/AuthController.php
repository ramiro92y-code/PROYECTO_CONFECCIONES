<?php
// controllers/AuthController.php
header("Content-Type: application/json; charset=UTF-8");
ini_set('display_errors', 0); // Evitar que advertencias HTML rompan el JSON
error_reporting(E_ALL);

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../config/Acceso.php';

iniciarSesionSegura();

$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$action = trim($_GET['action'] ?? '');


// LISTA BLANCA DE ACCIONES

$accionesPublicas   = ['', 'login', 'estado'];
$accionesProtegidas = ['check_session', 'csrf_token', 'logout'];

// Despacho 1: Si no hay acción y es POST, se asume login
if (empty($action) && $metodo === 'POST') {
    $action = 'login';
}

if (!in_array($action, array_merge($accionesPublicas, $accionesProtegidas), true)) {
    responderError(400, "Acción no reconocida o no permitida.");
}


// ACCIONES PÚBLICAS


// 1. Endpoint público de salud del sistema (estado)
// Agnóstico: jamás revela estado interno de la base de datos ni infraestructura
if ($action === 'estado') {
    if ($metodo !== 'GET' && $metodo !== 'HEAD') {
        responderError(405, "Método no permitido.");
    }

    try {
        $db = Database::getConnection();
        $db->query("SELECT 1");
        http_response_code(200);
        echo json_encode(["status" => "UP"], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        http_response_code(503);
        echo json_encode(["status" => "UNAVAILABLE"], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 2. Endpoint público de Login
if ($action === 'login') {
    if ($metodo !== 'POST') {
        responderError(405, "Método no permitido para login.");
    }

    // El login no puede exigir token CSRF (aún no existe sesión), pero sí exige
    // que la solicitud provenga del mismo origen. Bloquea login CSRF.
    if (!validarOrigenEstricto()) {
        responderError(403, "Origen no autorizado.");
    }

    $raw = file_get_contents("php://input");
    $input = json_decode($raw, true) ?? $_POST;

    $usuario = trim($input['usuario'] ?? '');
    $password = trim($input['password'] ?? '');

    if (empty($usuario) || empty($password)) {
        responderError(400, "Debe ingresar usuario y contraseña.");
    }

    try {
        $db = Database::getConnection();

        // Buscar al usuario exclusivamente mediante coincidencia exacta de correo electrónico
        $stmt = $db->prepare("SELECT u.id, u.nombre_completo, u.email, u.password_hash, u.estado, r.nombre AS rol 
                              FROM usuarios u
                              JOIN roles r ON u.rol_id = r.id
                              WHERE u.email = :email
                                AND u.estado = 1
                                AND r.estado = 1
                              LIMIT 1");
        $stmt->execute([':email' => $usuario]);
        $user = $stmt->fetch();

        // Autenticación estricta contra la base de datos mediante password_verify()
        if ($user && password_verify($password, $user['password_hash'])) {
            // Evita la fijación de sesión: se genera un ID nuevo y se destruye físicamente el anterior
            session_regenerate_id(true);

            $_SESSION['usuario_id']     = (int)$user['id'];
            $_SESSION['usuario_nombre'] = $user['nombre_completo'];
            $_SESSION['usuario_rol']    = $user['rol'];
            
            // Asignación de token CSRF ligado a la nueva sesión
            $csrfToken = bin2hex(random_bytes(32));
            $_SESSION['csrf_token'] = $csrfToken;

            echo json_encode([
                "success"    => true,
                "usuario"    => $user['nombre_completo'],
                "rol"        => $user['rol'],
                "csrf_token" => $csrfToken
            ], JSON_UNESCAPED_UNICODE);
        } else {
            http_response_code(401);
            echo json_encode([
                "success" => false,
                "error"   => "Usuario o contraseña incorrectos."
            ], JSON_UNESCAPED_UNICODE);
        }

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["error" => "Error interno en el servidor."]);
    }
    exit;
}


// ACCIONES PROTEGIDAS (Exigen sesión autenticada activa)

requiereAutenticacion();

// 3. Consulta protegida de datos de sesión activa (check_session)
if ($action === 'check_session') {
    if ($metodo !== 'GET') {
        responderError(405, "Método no permitido.");
    }

    // Revalidar usuario y rol contra la BD antes de confirmar la sesión.
    // Acceso destruye la sesión y responde 401 si ya no están activos.
    Acceso::exigirSesionValida();

    echo json_encode([
        "autenticado" => true,
        "usuario"     => usuarioEnSesion(),
        "csrf_token"  => obtenerCsrfToken()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 4. Obtención / Sincronización idempotente de token CSRF
if ($action === 'csrf_token') {
    if ($metodo !== 'GET') {
        responderError(405, "Método no permitido.");
    }

    // Validar origen estricto
    if (!validarOrigenEstricto()) {
        responderError(403, "Origen no autorizado.");
    }

    // Revalidar usuario y rol contra la BD antes de entregar el token.
    Acceso::exigirSesionValida();

    echo json_encode([
        "success"    => true,
        "csrf_token" => obtenerCsrfToken()
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// 5. Cierre de sesión seguro (logout)
if ($action === 'logout') {
    // El cierre de sesión solo se acepta por POST y exige token CSRF.
    // GET (u otro método) responde 405 antes de validar el token.
    if ($metodo !== 'POST') {
        header('Allow: POST');
        responderError(405, "Método no permitido. El cierre de sesión requiere POST.");
    }

    validarCsrfToken();

    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $params['path'],
            'domain'   => $params['domain'],
            'secure'   => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    echo json_encode(["success" => true, "mensaje" => "Sesión cerrada correctamente."]);
    exit;
}
