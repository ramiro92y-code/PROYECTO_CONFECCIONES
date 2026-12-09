<?php
// models/Kardex.php
require_once __DIR__ . '/../config/Database.php';

class Kardex {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // Listar movimientos de inventario con datos de materia prima y usuario
    public function listar($materiaPrimaId = null, $tipoMovimiento = null) {
        $sql = "SELECT 
                    m.id,
                    m.materia_prima_id,
                    mp.codigo AS codigo_mp,
                    mp.nombre AS nombre_mp,
                    c.nombre AS categoria,
                    u.nombre AS unidad,
                    m.tipo_movimiento,
                    m.cantidad,
                    m.costo_unitario,
                    ROUND(m.cantidad * m.costo_unitario, 2) AS subtotal,
                    m.motivo,
                    m.fecha_movimiento,
                    COALESCE(usr.nombre_completo, usr.email, 'Sistema') AS usuario_nombre,
                    mp.stock_actual
                FROM movimientos_inventario m
                INNER JOIN materia_prima mp ON m.materia_prima_id = mp.id
                LEFT JOIN categorias_mp c ON mp.categoria_id = c.id
                LEFT JOIN unidades_medida u ON mp.unidad_medida_id = u.id
                LEFT JOIN usuarios usr ON m.usuario_id = usr.id
                WHERE 1=1";

        $params = [];

        if (!empty($materiaPrimaId)) {
            $sql .= " AND m.materia_prima_id = :mp_id";
            $params[':mp_id'] = (int)$materiaPrimaId;
        }

        if (!empty($tipoMovimiento) && $tipoMovimiento !== 'todos') {
            $sql .= " AND m.tipo_movimiento = :tipo";
            $params[':tipo'] = $tipoMovimiento;
        }

        $sql .= " ORDER BY m.id ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Registrar un nuevo movimiento de inventario (el trigger de MySQL actualiza el stock automáticamente)
    public function registrar($datos) {
        $materiaPrimaId = (int)($datos['materia_prima_id'] ?? 0);
        $tipoMovimiento = trim((string)($datos['tipo_movimiento'] ?? ''));
        $cantidad = (float)($datos['cantidad'] ?? 0);
        $costoUnitario = (float)($datos['costo_unitario'] ?? 0);
        $usuarioId = (int)($datos['usuario_id'] ?? 0);
        $motivo = trim((string)($datos['motivo'] ?? ''));

        // Validaciones básicas
        if ($materiaPrimaId <= 0) {
            throw new InvalidArgumentException("Debe seleccionar una materia prima válida.");
        }
        if ($cantidad <= 0) {
            throw new InvalidArgumentException("La cantidad debe ser mayor a cero.");
        }
        if ($usuarioId <= 0) {
            throw new InvalidArgumentException("No se pudo identificar al usuario que registra el movimiento.");
        }

        $tiposPermitidos = ['entrada_compra', 'salida_produccion', 'ajuste_positivo', 'ajuste_negativo', 'devolucion'];
        if (!in_array($tipoMovimiento, $tiposPermitidos, true)) {
            throw new InvalidArgumentException("El tipo de movimiento '$tipoMovimiento' no es válido.");
        }

        // La validación de stock y el INSERT deben ser atómicos. Si el llamador
        // ya abrió una transacción (p. ej. MateriaprimaController), se reutiliza.
        $propiaTransaccion = !$this->db->inTransaction();
        if ($propiaTransaccion) {
            $this->db->beginTransaction();
        }

        try {
            // Bloqueo pesimista del insumo para evitar carreras de stock.
            $stmtStock = $this->db->prepare(
                "SELECT stock_actual, nombre, precio_unitario
                 FROM materia_prima
                 WHERE id = :id
                 FOR UPDATE"
            );
            $stmtStock->execute([':id' => $materiaPrimaId]);
            $mpInfo = $stmtStock->fetch(PDO::FETCH_ASSOC);

            if (!$mpInfo) {
                throw new InvalidArgumentException("Materia prima no encontrada.");
            }

            // Si no se proporcionó costo unitario, usar el precio actual del insumo.
            if ($costoUnitario <= 0) {
                $costoUnitario = (float)($mpInfo['precio_unitario'] ?? 0.00);
            }

            // Las salidas y ajustes negativos no pueden dejar stock negativo.
            if (in_array($tipoMovimiento, ['salida_produccion', 'ajuste_negativo'], true)) {
                $stockActual = (float)$mpInfo['stock_actual'];
                if ($stockActual < $cantidad) {
                    throw new InvalidArgumentException(
                        "Stock insuficiente para '{$mpInfo['nombre']}'. Disponible: {$stockActual}, Requerido: {$cantidad}"
                    );
                }
            }

            $sql = "INSERT INTO movimientos_inventario
                    (materia_prima_id, usuario_id, tipo_movimiento, cantidad, costo_unitario, motivo, fecha_movimiento)
                    VALUES (:mp_id, :usr_id, :tipo, :cantidad, :costo, :motivo, NOW())";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':mp_id'    => $materiaPrimaId,
                ':usr_id'   => $usuarioId,
                ':tipo'     => $tipoMovimiento,
                ':cantidad' => $cantidad,
                ':costo'    => $costoUnitario,
                ':motivo'   => $motivo
            ]);

            $idInsertado = (int)$this->db->lastInsertId();

            if ($propiaTransaccion) {
                $this->db->commit();
            }

            return $idInsertado;
        } catch (Throwable $e) {
            if ($propiaTransaccion && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // Resumen de métricas generales de inventario y Kardex
    public function obtenerResumen() {
        // Total movimientos
        $totalMovimientos = (int)$this->db->query("SELECT COUNT(*) FROM movimientos_inventario")->fetchColumn();

        // Total valorizado en inventario actual
        $sqlValor = "SELECT ROUND(COALESCE(SUM(stock_actual * precio_unitario), 0), 2) FROM materia_prima WHERE estado = 1";
        $valorInventario = (float)$this->db->query($sqlValor)->fetchColumn();

        // Total entradas registradas
        $sqlEntradas = "SELECT ROUND(COALESCE(SUM(cantidad * costo_unitario), 0), 2) 
                        FROM movimientos_inventario 
                        WHERE tipo_movimiento IN ('entrada_compra', 'ajuste_positivo', 'devolucion')";
        $totalEntradasBs = (float)$this->db->query($sqlEntradas)->fetchColumn();

        // Total salidas en cantidad
        $sqlSalidas = "SELECT ROUND(COALESCE(SUM(cantidad), 0), 2) 
                       FROM movimientos_inventario 
                       WHERE tipo_movimiento IN ('salida_produccion', 'ajuste_negativo')";
        $totalSalidasCant = (float)$this->db->query($sqlSalidas)->fetchColumn();

        // Insumos en alerta de stock
        $sqlAlerta = "SELECT COUNT(*) FROM materia_prima WHERE stock_actual <= stock_minimo AND estado = 1";
        $stockCritico = (int)$this->db->query($sqlAlerta)->fetchColumn();

        return [
            'total_movimientos'       => $totalMovimientos,
            'valor_inventario_bs'     => $valorInventario,
            'total_entradas_bs'       => $totalEntradasBs,
            'total_salidas_cant'      => $totalSalidasCant,
            'insumos_stock_critico'   => $stockCritico
        ];
    }
}
