<?php
// config/Database.php
// SISTEMA DE GESTIÓN DE PRODUCCION Y COSTOS PARA TALLERES DE CONFECCIÓN/MANUFACTURA
// Conexión centralizada PDO a MySQL (Arquitectura MVC Modular)


class Database {
    private static ?PDO $conn = null;

    /**
     * Obtiene una instancia única y reutilizable de la conexión PDO.
     * Carga parámetros desde variables de entorno o archivo opcional 'config/database_local.php'.
     *
     * @return PDO
     */
    public static function getConnection(): PDO {
        if (self::$conn !== null) {
            return self::$conn;
        }

        // Cargar configuración local desacoplada si existe
        $localConfigPath = __DIR__ . '/database_local.php';
        $local = file_exists($localConfigPath) ? require $localConfigPath : [];

        // Definición única de parámetros con precedencia: getenv > localConfig > valores por defecto
        $host     = getenv('DB_HOST')     ?: ($local['host']     ?? '127.0.0.1');
        $port     = getenv('DB_PORT')     ?: ($local['port']     ?? 3306);
        $db_name  = getenv('DB_NAME')     ?: ($local['dbname']   ?? 'bd_confecciones');
        $username = getenv('DB_USER')     ?: ($local['username'] ?? 'root');
        $password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($local['password'] ?? '');

        $dsn = "mysql:host={$host};port={$port};dbname={$db_name};charset=utf8mb4";

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 3
        ];

        try {
            self::$conn = new PDO($dsn, $username, $password, $options);
            return self::$conn;
        } catch (PDOException $e) {
            // Registro seguro de errores sin exponer credenciales a la salida del navegador
            error_log("[Database Connection Error] " . $e->getMessage());

            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }

            echo json_encode([
                "success" => false,
                "error"   => "Error de conexión a la base de datos MySQL. Verifique los parámetros en config/Database.php o config/database_local.php."
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
