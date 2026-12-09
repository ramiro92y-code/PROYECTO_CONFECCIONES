<?php
// models/Proveedor.php
require_once __DIR__ . '/../config/Database.php';

class Proveedor {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listar() {
        $sql = "SELECT id, razon_social, nit_ci, telefono, email, direccion, 
                       IF(estado = 1, 'Activo', 'Inactivo') AS estado 
                FROM proveedores 
                ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function existeNitCi($nit_ci, $idExcluir = null) {
        $sql = "SELECT id FROM proveedores WHERE nit_ci = :nit_ci";
        if ($idExcluir) {
            $sql .= " AND id != :id";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':nit_ci', trim($nit_ci));
        if ($idExcluir) {
            $stmt->bindValue(':id', $idExcluir, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetch() !== false;
    }

    public function crear($datos) {
        $sql = "INSERT INTO proveedores (razon_social, nit_ci, telefono, email, direccion, estado) 
                VALUES (:razon_social, :nit_ci, :telefono, :email, :direccion, :estado)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':razon_social' => trim($datos['razon_social']),
            ':nit_ci'       => trim($datos['nit_ci']),
            ':telefono'     => trim($datos['telefono'] ?? ''),
            ':email'        => trim($datos['email'] ?? ''),
            ':direccion'    => trim($datos['direccion'] ?? ''),
            ':estado'       => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    public function actualizar($id, $datos) {
        $sql = "UPDATE proveedores SET 
                    razon_social = :razon_social,
                    nit_ci = :nit_ci,
                    telefono = :telefono,
                    email = :email,
                    direccion = :direccion,
                    estado = :estado
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id'           => $id,
            ':razon_social' => trim($datos['razon_social']),
            ':nit_ci'       => trim($datos['nit_ci']),
            ':telefono'     => trim($datos['telefono'] ?? ''),
            ':email'        => trim($datos['email'] ?? ''),
            ':direccion'    => trim($datos['direccion'] ?? ''),
            ':estado'       => ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0
        ]);
    }

    public function eliminar($id) {
        $sql = "DELETE FROM proveedores WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->rowCount() > 0;
    }
}

