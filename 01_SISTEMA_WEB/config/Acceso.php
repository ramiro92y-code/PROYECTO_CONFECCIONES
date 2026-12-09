<?php
// config/Acceso.php

// Guarda central de autorización RBAC para el backend PHP.

// Orden de comprobaciones:
//   1. OPTIONS (preflight)
//   2. Sesión
//   3. Revalidación del usuario y su rol contra la base de datos
//   4. CSRF en métodos mutadores
//   5. Resolución de (recurso, método, action)
//   6. Permiso de ruta
//   7. Permiso de operación (refinamientos del controlador)

// La autorización se resuelve exclusivamente con datos de la base de datos:
// usuarios.rol_id -> roles.id -> rol_permiso.rol_id -> permisos.codigo.
// No se autoriza por nombre de rol, por slug ni por datos enviados por el cliente.


require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/security.php';

final class Acceso
{
    private static ?array $rutas = null;
    private static ?array $rutaActual = null;

    /** @var int|null Usuario cuyos permisos están cacheados en esta petición. */
    private static ?int $permisosCacheId = null;

    /** @var string[] */
    private static array $permisosCache = [];

    /**
     * Autoriza la petición completa para un recurso.
     * Debe ser la primera línea ejecutable del controlador protegido.
     */
    public static function autorizarRuta(string $recurso): void
    {
        self::manejarPreflight($recurso);

        $usuario = self::exigirSesionValida();

        // CSRF antes de resolver la ruta para conservar la regresión aprobada:
        // un PUT/PATCH/DELETE sin token responde 403, nunca 405.
        validarCsrfToken();

        $metodo = self::metodoActual();
        $accion = self::accionActual();
        $resolucion = self::resolverRuta($recurso, $metodo, $accion);

        if (!$resolucion['ok']) {
            if ($resolucion['status'] === 405) {
                self::responder405($resolucion['metodos']);
            }
            self::error($resolucion['status'], $resolucion['codigo']);
        }

        $regla = $resolucion['regla'];
        $permisos = self::obtenerPermisos((int)$usuario['id']);

        self::$rutaActual = [
            'recurso' => $recurso,
            'metodo'  => $metodo,
            'accion'  => $accion,
            'regla'   => $regla,
        ];
        self::$permisosCacheId = (int)$usuario['id'];
        self::$permisosCache = $permisos;

        self::verificarPermisoDeRuta($regla, $permisos);
    }

    /**
     * Exige un permiso concreto para la operación que el controlador va a ejecutar.
     * Solo se aceptan permisos declarados para la ruta actual (permiso, cualquiera
     * o condicionales). Un permiso no declarado es un error de configuración.
     */
    public static function autorizarOperacion(string $permiso): void
    {
        if (self::$rutaActual === null) {
            self::error(
                500,
                'CONFIGURACION_RBAC_INCOMPLETA',
                'autorizarOperacion() se invocó antes de autorizarRuta().'
            );
        }

        $regla = self::$rutaActual['regla'];
        $declarados = [];

        if (isset($regla['permiso'])) {
            $declarados[] = (string)$regla['permiso'];
        }
        if (isset($regla['cualquiera']) && is_array($regla['cualquiera'])) {
            $declarados = array_merge($declarados, $regla['cualquiera']);
        }
        if (isset($regla['condicionales']) && is_array($regla['condicionales'])) {
            $declarados = array_merge($declarados, $regla['condicionales']);
        }

        if (!in_array($permiso, $declarados, true)) {
            self::error(
                500,
                'CONFIGURACION_RBAC_INCOMPLETA',
                'El permiso ' . $permiso . ' no está declarado para la ruta actual.'
            );
        }

        if (!in_array($permiso, self::$permisosCache, true)) {
            self::error(
                403,
                'SIN_PERMISO',
                'No tiene el permiso requerido para esta operación.'
            );
        }
    }

    /**
     * Exige una sesión autenticada y revalida usuario y rol contra la base de datos.
     * Devuelve los datos mínimos del usuario vigente.
     *
     * @return array{id:int,nombre_completo:string,rol_id:int,rol:string}
     */
    public static function exigirSesionValida(): array
    {
        iniciarSesionSegura();

        if (empty($_SESSION['usuario_id'])) {
            self::error(401, 'SESION_INVALIDA', 'Sesión no iniciada o expirada.');
        }

        $usuarioId = (int)$_SESSION['usuario_id'];

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'SELECT u.id, u.nombre_completo, u.estado, u.rol_id,
                        r.nombre AS rol, r.estado AS rol_estado
                 FROM usuarios u
                 JOIN roles r ON r.id = u.rol_id
                 WHERE u.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $usuarioId]);
            $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[RBAC] Error al revalidar la sesión: ' . $e->getMessage());
            self::error(500, 'ERROR_INTERNO', 'No fue posible validar la sesión.');
        }

        if (
            !$usuario
            || (int)$usuario['estado'] !== 1
            || (int)$usuario['rol_estado'] !== 1
        ) {
            self::destruirSesion();
            self::error(
                401,
                'SESION_INVALIDA',
                'El usuario o su rol ya no están activos. Inicie sesión nuevamente.'
            );
        }

        // Solo para presentación. La autorización nunca lee estas claves.
        $_SESSION['usuario_nombre'] = $usuario['nombre_completo'];
        $_SESSION['usuario_rol'] = $usuario['rol'];

        return [
            'id'              => (int)$usuario['id'],
            'nombre_completo' => (string)$usuario['nombre_completo'],
            'rol_id'          => (int)$usuario['rol_id'],
            'rol'             => (string)$usuario['rol'],
        ];
    }

    /**
     * Datos del usuario vigente. Revalida contra la base de datos.
     *
     * @return array{id:int,nombre_completo:string,rol_id:int,rol:string}
     */
    public static function usuarioActual(): array
    {
        return self::exigirSesionValida();
    }

    /**
     * Permisos efectivos del usuario vigente, recalculados desde la base de datos.
     *
     * @return string[]
     */
    public static function permisosActuales(): array
    {
        $usuario = self::exigirSesionValida();
        return self::obtenerPermisos((int)$usuario['id']);
    }

    /**
     * Preflight uniforme. Solo actúa para OPTIONS; en cualquier otro método retorna.
     * No exige sesión: el navegador aún no envió credenciales.
     */
    public static function manejarPreflight(string $recurso): void
    {
        if (self::metodoActual() !== 'OPTIONS') {
            return;
        }

        if (!validarOrigenEstricto()) {
            self::error(403, 'ORIGEN_NO_AUTORIZADO', 'Origen no autorizado.');
        }

        $rutas = self::cargarRutas();
        if (!isset($rutas[$recurso]['metodos']) || !is_array($rutas[$recurso]['metodos'])) {
            self::error(500, 'CONFIGURACION_RBAC_INCOMPLETA', 'Recurso no declarado: ' . $recurso);
        }

        $metodos = $rutas[$recurso]['metodos'];
        $metodos[] = 'OPTIONS';

        if (!headers_sent()) {
            header('Allow: ' . implode(', ', $metodos));
        }

        http_response_code(204);
        exit;
    }

    /**
     * Resolución pura de (recurso, método, action). No autoriza ni emite respuesta.
     * Se expone para las pruebas de la matriz de rutas.
     *
     * @return array{ok:bool,status?:int,codigo?:string,metodos?:string[],regla?:array}
     */
    public static function resolverRuta(string $recurso, string $metodo, string $accion): array
    {
        $rutas = self::cargarRutas();

        if (!isset($rutas[$recurso]) || !is_array($rutas[$recurso])) {
            return [
                'ok'     => false,
                'status' => 500,
                'codigo' => 'CONFIGURACION_RBAC_INCOMPLETA',
            ];
        }

        $acciones = $rutas[$recurso]['acciones'] ?? null;
        if (!is_array($acciones)) {
            return [
                'ok'     => false,
                'status' => 500,
                'codigo' => 'CONFIGURACION_RBAC_INCOMPLETA',
            ];
        }

        $metodosRecurso = $rutas[$recurso]['metodos'] ?? null;
        if (!is_array($metodosRecurso) || $metodosRecurso === []) {
            return [
                'ok'     => false,
                'status' => 500,
                'codigo' => 'CONFIGURACION_RBAC_INCOMPLETA',
            ];
        }

        $metodo = strtoupper($metodo);

        // Método ajeno al recurso: 405 con el Allow del recurso, sin importar
        // la acción (así se conserva, por ejemplo, el 405 de Kardex con DELETE).
        if (!in_array($metodo, $metodosRecurso, true)) {
            return [
                'ok'      => false,
                'status'  => 405,
                'codigo'  => 'METODO_NO_PERMITIDO',
                'metodos' => array_values($metodosRecurso),
            ];
        }

        if (!array_key_exists($accion, $acciones)) {
            return [
                'ok'     => false,
                'status' => 404,
                'codigo' => 'RUTA_NO_ENCONTRADA',
            ];
        }

        $metodosAccion = $acciones[$accion];
        if (!is_array($metodosAccion)) {
            return [
                'ok'     => false,
                'status' => 500,
                'codigo' => 'CONFIGURACION_RBAC_INCOMPLETA',
            ];
        }

        if (!array_key_exists($metodo, $metodosAccion)) {
            return [
                'ok'      => false,
                'status'  => 405,
                'codigo'  => 'METODO_NO_PERMITIDO',
                'metodos' => array_keys($metodosAccion),
            ];
        }

        $regla = $metodosAccion[$metodo];
        if (!is_array($regla)) {
            return [
                'ok'     => false,
                'status' => 500,
                'codigo' => 'CONFIGURACION_RBAC_INCOMPLETA',
            ];
        }

        // Acción reconocida solo para conservar un 405 coherente en otro método.
        if (!empty($regla['no_operacion'])) {
            return [
                'ok'     => false,
                'status' => 404,
                'codigo' => 'RUTA_NO_ENCONTRADA',
            ];
        }

        return [
            'ok'      => true,
            'metodos' => array_keys($metodosAccion),
            'regla'   => $regla,
        ];
    }

    
    // Internos
    

    private static function cargarRutas(): array
    {
        if (self::$rutas === null) {
            $archivo = __DIR__ . '/rutas_rbac.php';
            if (!is_file($archivo)) {
                self::error(500, 'CONFIGURACION_RBAC_INCOMPLETA', 'No existe el mapa de rutas.');
            }

            $rutas = require $archivo;
            if (!is_array($rutas)) {
                self::error(500, 'CONFIGURACION_RBAC_INCOMPLETA', 'El mapa de rutas no es válido.');
            }

            self::$rutas = $rutas;
        }

        return self::$rutas;
    }

    private static function metodoActual(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    private static function accionActual(): string
    {
        $accion = $_GET['action'] ?? '';

        if (!is_string($accion)) {
            self::error(400, 'SOLICITUD_INVALIDA', 'El parámetro action debe ser texto.');
        }

        // Sin trim: los controladores comparan el valor crudo. Una acción con
        // espacios no debe resolver a una ruta válida que el controlador no
        // reconoce (default deny).
        return $accion;
    }

    /**
     * @return string[]
     */
    private static function obtenerPermisos(int $usuarioId): array
    {
        if (self::$permisosCacheId === $usuarioId) {
            return self::$permisosCache;
        }

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'SELECT p.codigo
                 FROM usuarios u
                 JOIN roles r        ON r.id = u.rol_id
                 JOIN rol_permiso rp ON rp.rol_id = r.id
                 JOIN permisos p     ON p.id = rp.permiso_id
                 WHERE u.id = :id
                   AND u.estado = 1
                   AND r.estado = 1'
            );
            $stmt->execute([':id' => $usuarioId]);
            $permisos = $stmt->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            error_log('[RBAC] Error al consultar permisos: ' . $e->getMessage());
            self::error(500, 'ERROR_INTERNO', 'No fue posible consultar los permisos.');
        }

        $permisos = array_values(array_unique(array_map('strval', $permisos)));
        sort($permisos, SORT_STRING);

        self::$permisosCacheId = $usuarioId;
        self::$permisosCache = $permisos;

        return $permisos;
    }

    /**
     * @param array<string,mixed> $regla
     * @param string[]            $permisos
     */
    private static function verificarPermisoDeRuta(array $regla, array $permisos): void
    {
        if (isset($regla['permiso'])) {
            if (!in_array((string)$regla['permiso'], $permisos, true)) {
                self::error(403, 'SIN_PERMISO', 'No tiene permisos para esta ruta.');
            }
            return;
        }

        if (isset($regla['cualquiera'])) {
            if (!is_array($regla['cualquiera']) || $regla['cualquiera'] === []) {
                self::error(500, 'CONFIGURACION_RBAC_INCOMPLETA', 'Regla cualquiera vacía.');
            }

            if (array_intersect($regla['cualquiera'], $permisos) === []) {
                self::error(403, 'SIN_PERMISO', 'No tiene permisos para esta ruta.');
            }
            return;
        }

        self::error(500, 'CONFIGURACION_RBAC_INCOMPLETA', 'La ruta no declara permisos.');
    }

    private static function responder405(array $metodos): void
    {
        if (!headers_sent()) {
            header('Allow: ' . implode(', ', $metodos));
        }

        self::error(405, 'METODO_NO_PERMITIDO', 'Método HTTP no permitido para esta acción.');
    }

    private static function destruirSesion(): void
    {
        $_SESSION = [];

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    private static function error(int $status, string $codigo, string $detalle = ''): void
    {
        $mensaje = $detalle === '' ? $codigo : $codigo . ': ' . $detalle;
        responderError($status, $mensaje);
    }
}
