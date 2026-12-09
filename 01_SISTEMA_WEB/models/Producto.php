<?php
// models/Producto.php
require_once __DIR__ . '/../config/Database.php';

class Producto {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listar() {
        $sql = "SELECT id, codigo, nombre, descripcion, talla, color, 
                       precio_venta_sugerido AS precio,
                       IF(estado = 1, 'Activo', 'Inactivo') AS estado 
                FROM productos 
                ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function existeCodigo($codigo, $idExcluir = null) {
        $sql = "SELECT id FROM productos WHERE UPPER(codigo) = UPPER(:codigo)";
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

    public function crear($datos) {
        $sql = "INSERT INTO productos (codigo, nombre, descripcion, talla, color, precio_venta_sugerido, estado) 
                VALUES (:codigo, :nombre, :descripcion, :talla, :color, :precio, :estado)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':codigo'      => strtoupper(trim($datos['codigo'])),
            ':nombre'      => trim($datos['nombre']),
            ':descripcion' => trim($datos['descripcion'] ?? ''),
            ':talla'       => trim($datos['talla']),
            ':color'       => trim($datos['color']),
            ':precio'      => (float)($datos['precio'] ?? 0),
            ':estado'      => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    public function actualizar($id, $datos) {
        $sql = "UPDATE productos SET 
                    codigo = :codigo,
                    nombre = :nombre,
                    descripcion = :descripcion,
                    talla = :talla,
                    color = :color,
                    precio_venta_sugerido = :precio,
                    estado = :estado
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id'          => $id,
            ':codigo'      => strtoupper(trim($datos['codigo'])),
            ':nombre'      => trim($datos['nombre']),
            ':descripcion' => trim($datos['descripcion'] ?? ''),
            ':talla'       => trim($datos['talla']),
            ':color'       => trim($datos['color']),
            ':precio'      => (float)($datos['precio'] ?? 0),
            ':estado'      => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    public function eliminar($id) {
        $sql = "DELETE FROM productos WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->rowCount() > 0;
    }
}

