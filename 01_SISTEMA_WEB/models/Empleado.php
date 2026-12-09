<?php
// models/Empleado.php
require_once __DIR__ . '/../config/Database.php';

class Empleado {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listar() {
        $sql = "SELECT id, ci, nombres, apellidos, 
                       CONCAT(nombres, ' ', apellidos) AS nombre_completo,
                       cargo, telefono, tipo_pago, costo_base_hora, 
                       IF(estado = 1, 'Activo', 'Inactivo') AS estado 
                FROM empleados 
                ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function existeCi($ci, $idExcluir = null) {
        $sql = "SELECT id FROM empleados WHERE ci = :ci";
        if ($idExcluir) {
            $sql .= " AND id != :id";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':ci', trim($ci));
        if ($idExcluir) {
            $stmt->bindValue(':id', $idExcluir, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetch() !== false;
    }

    public function crear($datos) {
        $sql = "INSERT INTO empleados (ci, nombres, apellidos, cargo, telefono, tipo_pago, costo_base_hora, estado) 
                VALUES (:ci, :nombres, :apellidos, :cargo, :telefono, :tipo_pago, :costo_base_hora, :estado)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':ci'              => trim($datos['ci']),
            ':nombres'         => trim($datos['nombres']),
            ':apellidos'       => trim($datos['apellidos']),
            ':cargo'           => trim($datos['cargo']),
            ':telefono'        => trim($datos['telefono'] ?? ''),
            ':tipo_pago'       => $datos['tipo_pago'] ?? 'destajo',
            ':costo_base_hora' => (float)($datos['costo_base_hora'] ?? 0),
            ':estado'          => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    public function actualizar($id, $datos) {
        $sql = "UPDATE empleados SET 
                    ci = :ci,
                    nombres = :nombres,
                    apellidos = :apellidos,
                    cargo = :cargo,
                    telefono = :telefono,
                    tipo_pago = :tipo_pago,
                    costo_base_hora = :costo_base_hora,
                    estado = :estado
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id'              => $id,
            ':ci'              => trim($datos['ci']),
            ':nombres'         => trim($datos['nombres']),
            ':apellidos'       => trim($datos['apellidos']),
            ':cargo'           => trim($datos['cargo']),
            ':telefono'        => trim($datos['telefono'] ?? ''),
            ':tipo_pago'       => $datos['tipo_pago'] ?? 'destajo',
            ':costo_base_hora' => (float)($datos['costo_base_hora'] ?? 0),
            ':estado'          => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    public function eliminar($id) {
        $sql = "DELETE FROM empleados WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->rowCount() > 0;
    }
}

