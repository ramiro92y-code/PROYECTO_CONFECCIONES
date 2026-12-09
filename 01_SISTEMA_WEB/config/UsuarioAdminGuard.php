<?php
// config/UsuarioAdminGuard.php
// 
// Protección de cardinalidad mínima para administradores activos.
//
// Un administrador activo es un usuario activo cuyo rol está activo y posee
// exactamente los 42 permisos del catálogo (igualdad de conjuntos).
// El catálogo debe contener exactamente 42 permisos; ante cualquier discrepancia
// la guarda falla cerrada y no autoriza operaciones destructivas.
//
// La guarda NO abre conexiones: recibe la misma conexión PDO del controlador y
// exige una transacción ya iniciada. Todas las lecturas usadas para decidir se
// hacen con bloqueo (FOR UPDATE) dentro de esa transacción.


class UltimoAdminException extends RuntimeException
{
}

class ConfiguracionRbacIncompletaException extends RuntimeException
{
}

final class UsuarioAdminGuard
{
    public const PERMISOS_CATALOGO = 42;

    /**
     * Verifica que la operación no deje el sistema sin administradores activos.
     * Debe invocarse dentro de la transacción que ejecutará el cambio.
     *
     * @param PDO      $db          Conexión compartida con el modelo.
     * @param int      $objetivoId  Usuario que se va a eliminar, desactivar o degradar.
     * @param int|null $nuevoRolId  Rol destino, o null si no cambia.
     * @param int|null $nuevoEstado Estado destino (1/0), o null si no cambia.
     * @param bool     $eliminar    true si la operación es un DELETE.
     *
     * @throws LogicException                         Si no hay transacción activa.
     * @throws ConfiguracionRbacIncompletaException   Si el catálogo/roles no son verificables.
     * @throws UltimoAdminException                   Si la operación dejaría 0 administradores.
     */
    public static function proteger(
        PDO $db,
        int $objetivoId,
        ?int $nuevoRolId,
        ?int $nuevoEstado,
        bool $eliminar = false
    ): void {
        if (!$db->inTransaction()) {
            throw new LogicException(
                'UsuarioAdminGuard::proteger requiere una transacción activa en la misma conexión PDO.'
            );
        }

        if ($objetivoId <= 0) {
            throw new InvalidArgumentException('El id del usuario objetivo debe ser mayor que cero.');
        }

        // 1. Catálogo exacto y bloqueado.
        $stmt = $db->query('SELECT id FROM permisos ORDER BY id FOR UPDATE');
        $totalPermisos = count($stmt->fetchAll(PDO::FETCH_COLUMN));

        if ($totalPermisos !== self::PERMISOS_CATALOGO) {
            throw new ConfiguracionRbacIncompletaException(
                'El catálogo de permisos debe contener exactamente '
                . self::PERMISOS_CATALOGO . ' filas; se encontraron ' . $totalPermisos . '.'
            );
        }

        // 2. Roles activos con el catálogo completo (igualdad exacta de conjuntos).
        $roles = self::rolesAdministradores($db);
        if ($roles === []) {
            throw new ConfiguracionRbacIncompletaException(
                'No existe un rol activo con los 42 permisos del catálogo.'
            );
        }

        // 3. Serializar los cambios de cardinalidad bloqueando los roles.
        self::bloquearRoles($db, $roles);

        // 4. Contar administradores activos con lectura bloqueante.
        $conteo = self::contarAdministradoresActivos($db, $roles);

        // 5. Bloquear y leer el usuario objetivo.
        $objetivo = self::bloquearUsuario($db, $objetivoId);
        if ($objetivo === null) {
            return; // El modelo decidirá el resultado (200/400 según la etapa).
        }

        $estadoActual = (int)$objetivo['estado'];
        $rolActual = (int)$objetivo['rol_id'];

        $eraAdmin = ($estadoActual === 1 && in_array($rolActual, $roles, true));

        $estadoFuturo = $nuevoEstado ?? $estadoActual;
        $rolFuturo = $nuevoRolId ?? $rolActual;

        $seraAdmin = (
            !$eliminar
            && (int)$estadoFuturo === 1
            && in_array((int)$rolFuturo, $roles, true)
        );

        if ($eraAdmin && !$seraAdmin && ($conteo - 1) < 1) {
            throw new UltimoAdminException(
                'No es posible dejar el sistema sin administradores activos.'
            );
        }
    }

    /**
     * @return int[]
     */
    private static function rolesAdministradores(PDO $db): array
    {
        $sql = 'SELECT r.id
                FROM roles r
                WHERE r.estado = 1
                  AND (
                        SELECT COUNT(*)
                        FROM rol_permiso rp
                        WHERE rp.rol_id = r.id
                      ) = :total
                  AND NOT EXISTS (
                        SELECT 1
                        FROM permisos p
                        WHERE NOT EXISTS (
                            SELECT 1
                            FROM rol_permiso rp2
                            WHERE rp2.rol_id = r.id
                              AND rp2.permiso_id = p.id
                        )
                      )
                ORDER BY r.id';

        $stmt = $db->prepare($sql);
        $stmt->bindValue(':total', self::PERMISOS_CATALOGO, PDO::PARAM_INT);
        $stmt->execute();

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param int[] $roles
     */
    private static function bloquearRoles(PDO $db, array $roles): void
    {
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $stmt = $db->prepare(
            'SELECT id FROM roles WHERE id IN (' . $placeholders . ') ORDER BY id FOR UPDATE'
        );
        $stmt->execute($roles);
    }

    /**
     * @param int[] $roles
     */
    private static function contarAdministradoresActivos(PDO $db, array $roles): int
    {
        $placeholders = implode(',', array_fill(0, count($roles), '?'));
        $stmt = $db->prepare(
            'SELECT id FROM usuarios
             WHERE estado = 1 AND rol_id IN (' . $placeholders . ')
             ORDER BY id FOR UPDATE'
        );
        $stmt->execute($roles);

        return count($stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return array{rol_id:int,estado:int}|null
     */
    private static function bloquearUsuario(PDO $db, int $objetivoId): ?array
    {
        $stmt = $db->prepare(
            'SELECT rol_id, estado FROM usuarios WHERE id = :id FOR UPDATE'
        );
        $stmt->bindValue(':id', $objetivoId, PDO::PARAM_INT);
        $stmt->execute();
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        return $fila === false ? null : $fila;
    }
}
