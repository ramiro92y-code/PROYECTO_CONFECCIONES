<?php
// controllers/DashboardController.php
header("Content-Type: application/json; charset=UTF-8");
// Política de mismo origen: no se expone Access-Control-Allow-Origin.
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once __DIR__ . '/../config/Acceso.php';

// Preflight (OPTIONS -> 204 + Allow), sesión revalidada contra la BD, CSRF,
// resolución de ruta y permiso de ruta. Debe ser la primera línea ejecutable.
Acceso::autorizarRuta('dashboard');

require_once __DIR__ . '/../config/Database.php';

$metodo = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$accion = $_GET['action'] ?? '';

// El mapa solo declara GET sin acción. Acceso ya lo garantiza; esta guarda
// explícita queda como defensa en profundidad.
if ($metodo !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(["error" => "Método no permitido."]);
    exit;
}
if ($accion !== '') {
    http_response_code(404);
    echo json_encode(["error" => "Ruta no encontrada."]);
    exit;
}

try {
    $db = Database::getConnection();

    // 1. Contadores clave
    $total_mp = (int)$db->query("SELECT COUNT(*) FROM materia_prima")->fetchColumn();
    $stock_critico = (int)$db->query("SELECT COUNT(*) FROM materia_prima WHERE stock_actual <= stock_minimo")->fetchColumn();
    $stock_normal = $total_mp - $stock_critico;
    $total_productos = (int)$db->query("SELECT COUNT(*) FROM productos")->fetchColumn();
    $total_empleados = (int)$db->query("SELECT COUNT(*) FROM empleados WHERE estado = 1")->fetchColumn();
    $total_proveedores = (int)$db->query("SELECT COUNT(*) FROM proveedores WHERE estado = 1")->fetchColumn();

    // Órdenes activas
    $ordenes_activas = (int)$db->query("SELECT COUNT(*) FROM ordenes_produccion WHERE estado IN ('pendiente', 'en_corte', 'en_costura', 'en_acabados')")->fetchColumn();
    $ordenes_terminadas = (int)$db->query("SELECT COUNT(*) FROM ordenes_produccion WHERE estado = 'terminado'")->fetchColumn();

    // 2. Datos para gráfico: Estado de órdenes de producción (barras)
    $stmtEstados = $db->query("
        SELECT 
            COALESCE(SUM(IF(estado = 'pendiente', 1, 0)), 0) AS pendiente,
            COALESCE(SUM(IF(estado = 'en_corte', 1, 0)), 0) AS en_corte,
            COALESCE(SUM(IF(estado = 'en_costura', 1, 0)), 0) AS en_costura,
            COALESCE(SUM(IF(estado = 'en_acabados', 1, 0)), 0) AS en_acabados,
            COALESCE(SUM(IF(estado = 'terminado', 1, 0)), 0) AS terminado,
            COALESCE(SUM(IF(estado = 'cancelado', 1, 0)), 0) AS cancelado
        FROM ordenes_produccion
    ");
    $grafico_ordenes = $stmtEstados->fetch(PDO::FETCH_ASSOC);

    // 3. Datos para gráfico: Distribución de costos (dona)
    $stmtCostos = $db->query("
        SELECT 
            COALESCE(SUM(total_mpd), 0) AS total_mpd,
            COALESCE(SUM(total_mod), 0) AS total_mod,
            COALESCE(SUM(total_cif), 0) AS total_cif
        FROM costos_produccion
    ");
    $grafico_costos = $stmtCostos->fetch(PDO::FETCH_ASSOC);

    // 4. Datos para gráfico: Top 5 insumos más valorizados en almacén
    $stmtTop = $db->query("
        SELECT 
            SUBSTRING(mp.nombre, 1, 20) AS nombre,
            ROUND(mp.stock_actual * mp.precio_unitario, 2) AS valor
        FROM materia_prima mp
        WHERE mp.estado = 1
        ORDER BY valor DESC
        LIMIT 5
    ");
    $top_insumos = $stmtTop->fetchAll(PDO::FETCH_ASSOC);

    // 5. Últimas órdenes de producción
    $stmt = $db->query("SELECT 
                            op.id,
                            op.numero_orden,
                            p.nombre AS prenda,
                            p.talla,
                            op.cantidad_a_producir AS cantidad,
                            op.fecha_inicio,
                            op.estado
                        FROM ordenes_produccion op
                        JOIN productos p ON op.producto_id = p.id
                        ORDER BY op.id DESC 
                        LIMIT 5");
    $ultimas_ordenes = $stmt->fetchAll();

    echo json_encode([
        "success"            => true,
        "total_mp"           => $total_mp,
        "stock_critico"      => $stock_critico,
        "stock_normal"       => $stock_normal,
        "total_productos"    => $total_productos,
        "total_empleados"    => $total_empleados,
        "total_proveedores"  => $total_proveedores,
        "ordenes_activas"    => $ordenes_activas,
        "ordenes_terminadas" => $ordenes_terminadas,
        "grafico_ordenes"    => $grafico_ordenes,
        "grafico_costos"     => $grafico_costos,
        "top_insumos"        => $top_insumos,
        "ultimas_ordenes"    => $ultimas_ordenes
    ]);

} catch (Exception $e) {
    error_log('[DashboardController] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["error" => "Error interno del servidor."]);
}
