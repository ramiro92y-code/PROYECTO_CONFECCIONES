<?php
// models/MateriaPrima.php
require_once __DIR__ . '/../config/Database.php';

class MateriaPrima {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // Listar todos los registros (con nombre de proveedor)
    public function listar() {
        $sql = "SELECT 
                    mp.id,
                    mp.codigo,
                    mp.nombre,
                    c.nombre AS tipo,
                    u.nombre AS unidad,
                    mp.stock_actual AS stock,
                    mp.stock_minimo AS stockMinimo,
                    mp.precio_unitario AS precio,
                    mp.proveedor_id AS proveedorId,
                    COALESCE(p.razon_social, 'Sin Proveedor') AS proveedorNombre,
                    IF(mp.estado = 1, 'Activo', 'Inactivo') AS estado
                FROM materia_prima mp
                LEFT JOIN categorias_mp c ON mp.categoria_id = c.id
                LEFT JOIN unidades_medida u ON mp.unidad_medida_id = u.id
                LEFT JOIN proveedores p ON mp.proveedor_id = p.id
                ORDER BY mp.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // Validar si un código ya existe
    public function existeCodigo($codigo, $idExcluir = null) {
        $sql = "SELECT id FROM materia_prima WHERE UPPER(codigo) = UPPER(:codigo)";
        if ($idExcluir) {
            $sql .= " AND id != :id";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':codigo', trim($codigo));
        if ($idExcluir) {
            $stmt->bindValue(':id', $idExcluir, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetch() !== false;
    }

    // Crear nueva materia prima (el stock inicial se registra como movimiento de Kardex)
    public function crear($datos) {
        $sql = "INSERT INTO materia_prima 
                (codigo, nombre, categoria_id, unidad_medida_id, proveedor_id, stock_actual, stock_minimo, precio_unitario, estado)
                VALUES (:codigo, :nombre, :categoria_id, :unidad_medida_id, :proveedor_id, 0.00, :stock_minimo, :precio, :estado)";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':codigo'           => strtoupper(trim($datos['codigo'])),
            ':nombre'           => trim($datos['nombre']),
            ':categoria_id'     => $datos['categoria_id'],
            ':unidad_medida_id' => $datos['unidad_medida_id'],
            ':proveedor_id'     => !empty($datos['proveedor_id']) ? $datos['proveedor_id'] : null,
            ':stock_minimo'     => $datos['stock_minimo'],
            ':precio'           => $datos['precio'],
            ':estado'           => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
        return (int)$this->db->lastInsertId();
    }

    // Actualizar datos descriptivos (NO modifica stock_actual; el stock se mueve por Kardex)
    public function actualizar($id, $datos) {
        $sql = "UPDATE materia_prima SET 
                    codigo = :codigo,
                    nombre = :nombre,
                    categoria_id = :categoria_id,
                    unidad_medida_id = :unidad_medida_id,
                    proveedor_id = :proveedor_id,
                    stock_minimo = :stock_minimo,
                    precio_unitario = :precio,
                    estado = :estado
                WHERE id = :id";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id'               => $id,
            ':codigo'           => strtoupper(trim($datos['codigo'])),
            ':nombre'           => trim($datos['nombre']),
            ':categoria_id'     => $datos['categoria_id'],
            ':unidad_medida_id' => $datos['unidad_medida_id'],
            ':proveedor_id'     => !empty($datos['proveedor_id']) ? $datos['proveedor_id'] : null,
            ':stock_minimo'     => $datos['stock_minimo'],
            ':precio'           => $datos['precio'],
            ':estado'           => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    // Obtener el stock actual de un insumo
    public function obtenerStock($id) {
        $stmt = $this->db->prepare("SELECT stock_actual FROM materia_prima WHERE id = :id");
        $stmt->execute([':id' => (int)$id]);
        $valor = $stmt->fetchColumn();
        return $valor === false ? null : (float)$valor;
    }

    // Eliminar registro
    public function eliminar($id) {
        $sql = "DELETE FROM materia_prima WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->rowCount() > 0;
    }
}