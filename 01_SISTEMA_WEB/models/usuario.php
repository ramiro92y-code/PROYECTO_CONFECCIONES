<?php
// models/usuario.php
require_once __DIR__ . '/../config/Database.php';

class Usuario {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    // Listar todos los usuarios con sus roles
    public function listar() {
        $sql = "SELECT 
                    u.id,
                    u.rol_id,
                    u.nombre_completo,
                    u.email,
                    r.nombre AS nombre_rol,
                    r.descripcion AS descripcion_rol,
                    IF(u.estado = 1, 'Activo', 'Inactivo') AS estado,
                    DATE_FORMAT(u.created_at, '%d/%m/%Y %H:%i') AS fecha_registro
                FROM usuarios u
                JOIN roles r ON u.rol_id = r.id
                ORDER BY u.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Listar roles disponibles
    public function listarRoles() {
        $sql = "SELECT id, nombre, descripcion FROM roles WHERE estado = 1 ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId($id) {
        $sql = "SELECT u.id, u.rol_id, u.nombre_completo, u.email, u.estado, r.nombre AS nombre_rol 
                FROM usuarios u 
                JOIN roles r ON u.rol_id = r.id 
                WHERE u.id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function existeEmail($email, $idExcluir = null) {
        $sql = "SELECT id FROM usuarios WHERE LOWER(email) = LOWER(:email)";
        if ($idExcluir) {
            $sql .= " AND id != :id";
        }
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':email', trim($email));
        if ($idExcluir) {
            $stmt->bindValue(':id', (int)$idExcluir, PDO::PARAM_INT);
        }
        $stmt->execute();
        return $stmt->fetch() !== false;
    }

    public function crear($datos) {
        $sql = "INSERT INTO usuarios (rol_id, nombre_completo, email, password_hash, estado) 
                VALUES (:rol_id, :nombre, :email, :password_hash, :estado)";
        
        $hash = password_hash($datos['password'], PASSWORD_BCRYPT);
        $estado = ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0;

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':rol_id'        => (int)$datos['rol_id'],
            ':nombre'        => trim($datos['nombre_completo']),
            ':email'         => strtolower(trim($datos['email'])),
            ':password_hash' => $hash,
            ':estado'        => $estado
        ]);
    }

    public function actualizar($id, $datos) {
        $estado = ($datos['estado'] === 'Activo' || $datos['estado'] == 1) ? 1 : 0;
        
        // Si se envió una nueva contraseña, actualizarla también
        if (!empty($datos['password'])) {
            $sql = "UPDATE usuarios SET 
                        rol_id = :rol_id,
                        nombre_completo = :nombre,
                        email = :email,
                        password_hash = :hash,
                        estado = :estado
                    WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id'      => (int)$id,
                ':rol_id'  => (int)$datos['rol_id'],
                ':nombre'  => trim($datos['nombre_completo']),
                ':email'   => strtolower(trim($datos['email'])),
                ':hash'    => password_hash($datos['password'], PASSWORD_BCRYPT),
                ':estado'  => $estado
            ]);
        } else {
            $sql = "UPDATE usuarios SET 
                        rol_id = :rol_id,
                        nombre_completo = :nombre,
                        email = :email,
                        estado = :estado
                    WHERE id = :id";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':id'      => (int)$id,
                ':rol_id'  => (int)$datos['rol_id'],
                ':nombre'  => trim($datos['nombre_completo']),
                ':email'   => strtolower(trim($datos['email'])),
                ':estado'  => $estado
            ]);
        }
    }

    public function cambiarEstado($id, $nuevoEstado) {
        $sql = "UPDATE usuarios SET estado = :estado WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':id'     => (int)$id,
            ':estado' => $nuevoEstado ? 1 : 0
        ]);
    }

    public function eliminar($id) {
        // Evitar eliminar el último administrador o el usuario id=1
        if ((int)$id === 1) {
            throw new InvalidArgumentException("No es posible eliminar al Administrador Principal del sistema.");
        }
        $sql = "DELETE FROM usuarios WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);
        return $stmt->rowCount() > 0;
    }
}
