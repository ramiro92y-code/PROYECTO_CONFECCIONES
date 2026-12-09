<?php
// config/security.php
//
// Utilidades de sesión, autenticación, autorización y protección CSRF/Origen.
// Centraliza el control de acceso para los controladores del sistema.


/**
 * Inicia la sesión con parámetros de cookie endurecidos.
 * - HttpOnly: la cookie no es accesible desde JavaScript.
 * - SameSite=Lax: mitiga CSRF en peticiones cruzadas.
 * - Secure: activo cuando el sitio se sirve por HTTPS.
 */
function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $secure,
        ]);
        session_start();
    }
}

/**
 * Devuelve una respuesta JSON de error y termina la ejecución.
 */
function responderError(int $codigoHttp, string $mensaje): void
{
    if (!headers_sent()) {
        http_response_code($codigoHttp);
        header('Content-Type: application/json; charset=UTF-8');
    }
    echo json_encode([
        'success' => false,
        'exito'   => false,
        'error'   => $mensaje,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Exige una sesión autenticada. Responde 401 si no hay usuario en sesión.
 */
function requiereAutenticacion(): void
{
    iniciarSesionSegura();

    if (empty($_SESSION['usuario_id'])) {
        responderError(401, 'Sesión no iniciada o expirada. Inicie sesión nuevamente.');
    }
}

/**
 * Exige que el usuario autenticado tenga uno de los roles indicados.
 * Responde 403 si el rol no está autorizado.
 *
 * @param string[] $rolesPermitidos
 */
function requiereRol(array $rolesPermitidos): void
{
    requiereAutenticacion();

    $rolActual = $_SESSION['usuario_rol'] ?? '';
    if (!in_array($rolActual, $rolesPermitidos, true)) {
        responderError(403, 'No tiene permisos para realizar esta operación.');
    }
}

/**
 * Obtiene o inicializa de forma perezosa el token CSRF para una sesión activa.
 * Es idempotente: si ya existe, lo retorna sin regenerarlo para no romper
 * otras pestañas abiertas.
 */
function obtenerCsrfToken(): string
{
    iniciarSesionSegura();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Valida de forma estricta el origen de la solicitud contra el host local/actual.
 * Protege contra peticiones de origen cruzado (Cross-Site Requests).
 */
function validarOrigenEstricto(): bool
{
    $hostActual = $_SERVER['HTTP_HOST'] ?? '';
    if (empty($hostActual)) {
        return true; // Entorno CLI o consola
    }

    // Prioridad 1: Encabezado Origin
    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $originParts = parse_url($_SERVER['HTTP_ORIGIN']);
        $originHost = $originParts['host'] ?? '';
        if (!empty($originParts['port'])) {
            $originHost .= ':' . $originParts['port'];
        }
        return (strcasecmp($originHost, $hostActual) === 0);
    }

    // Prioridad 2: Encabezado Sec-Fetch-Site (Navegadores modernos)
    if (!empty($_SERVER['HTTP_SEC_FETCH_SITE'])) {
        $site = strtolower(trim($_SERVER['HTTP_SEC_FETCH_SITE']));
        if ($site === 'cross-site') {
            return false;
        }
        if ($site === 'same-origin' || $site === 'none') {
            return true;
        }
    }

    // Prioridad 3: Encabezado Referer con extracción canónica
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $refererParts = parse_url($_SERVER['HTTP_REFERER']);
        $refererHost = $refererParts['host'] ?? '';
        if (!empty($refererParts['port'])) {
            $refererHost .= ':' . $refererParts['port'];
        }
        return (strcasecmp($refererHost, $hostActual) === 0);
    }

    // Si es mutación y no hay ningún encabezado de origen -> rechazar
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($metodo, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
        return false;
    }

    return true;
}

/**
 * Valida el token CSRF en peticiones mutadoras (POST/PUT/DELETE).
 * Aborta inmediatamente con HTTP 403 si el token es inválido o no coincide.
 */
function validarCsrfToken(): void
{
    $metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($metodo, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
        return; // Petición de lectura segura
    }

    // 1. Validar origen
    if (!validarOrigenEstricto()) {
        responderError(403, 'Solicitud rechazada: origen no autorizado o desconocido.');
    }

    // 2. Extraer token de encabezados o cuerpo
    $tokenRecibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;

    if (empty($tokenRecibido)) {
        if (!empty($_POST['csrf_token'])) {
            $tokenRecibido = $_POST['csrf_token'];
        } else {
            $raw = file_get_contents('php://input');
            $data = json_decode($raw, true);
            if (!empty($data['csrf_token'])) {
                $tokenRecibido = $data['csrf_token'];
            }
        }
    }

    $tokenSesion = $_SESSION['csrf_token'] ?? '';

    if (empty($tokenRecibido) || empty($tokenSesion) || !hash_equals($tokenSesion, $tokenRecibido)) {
        responderError(403, 'Token CSRF ausente o inválido. Operación cancelada.');
    }
}

/**
 * Datos públicos del usuario en sesión (para respuestas de la API).
 */
function usuarioEnSesion(): array
{
    return [
        'id'     => $_SESSION['usuario_id'] ?? null,
        'nombre' => $_SESSION['usuario_nombre'] ?? null,
        'rol'    => $_SESSION['usuario_rol'] ?? null,
    ];
}
