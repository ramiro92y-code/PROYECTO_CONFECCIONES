# Sistema de Gestión de Producción y Costos para Talleres de Confección/Manufactura

Proyecto académico de Análisis y Diseño II — Universidad Pública de El Alto (UPEA), Sede Viacha.

## Arquitectura real

- **Backend:** PHP 8 nativo (sin frameworks), patrón Modelo-Vista-Controlador (MVC).
- **Acceso a datos:** PDO con consultas preparadas y parametrizadas.
- **Base de datos:** MySQL 8.0, motor InnoDB, 16 tablas normalizadas (incluye el control de acceso RBAC: `permisos` y `rol_permiso`) y disparadores (*triggers*) para stock y costos.
- **Frontend:** HTML5, CSS3 y JavaScript nativo (fetch API).
- **Servidor local:** Laragon (Apache + PHP + MySQL) o el servidor embebido de PHP.

## Requisitos

- PHP 8.0 o superior con extensiones `pdo_mysql` y `mbstring`.
- MySQL 8.0 o superior.
- Navegador web moderno.

## Instalación

1. Copiar la carpeta del proyecto dentro del directorio web de Laragon:
   `C:\laragon\www\`
2. Crear el archivo de configuración local a partir del ejemplo:
   - Copiar `01_SISTEMA_WEB/config/database_local.php.example`
   - Renombrarlo como `01_SISTEMA_WEB/config/database_local.php`
   - La plantilla ya apunta a `bd_confecciones`. Solo ajuste `username` y `password` si su MySQL local los requiere (en Laragon el usuario por defecto es `root` y la contraseña va vacía).
3. Importar la base de datos (crea la base, las 16 tablas, los 42 permisos RBAC, los triggers y los datos de demostración):
   - Abrir MySQL Workbench o phpMyAdmin.
   - Ejecutar el archivo `01_SISTEMA_WEB/database/bd_confecciones.sql`.
   - El script es **no destructivo**: usa `CREATE DATABASE IF NOT EXISTS`, `CREATE TABLE IF NOT EXISTS` e `INSERT IGNORE`.
   - El script es no destructivo y conserva los datos existentes.
4. Abrir en el navegador:
   `http://localhost/<carpeta-del-proyecto>/`
   (el `index.php` de la raíz redirige al login).

## Acceso inicial

| Campo | Valor |
|---|---|
| Usuario | `10945168` |
| Contraseña | `22-01-2005` |

> Puede cambiar la contraseña desde la gestión de usuarios. El sistema almacena las contraseñas con `password_hash()` (bcrypt).

## Módulos

- Dashboard con indicadores y gráficos.
- Materia prima, categorías y unidades de medida.
- Kardex transaccional (el stock solo cambia por movimientos).
- Proveedores.
- Catálogo de prendas.
- Órdenes de producción (MPD, MOD y CIF).
- Mano de obra.
- Liquidación de costos y ficha técnica.
- Usuarios y roles.

## Seguridad implementada

- Autenticación mediante coincidencia exacta del identificador (campo `email`) y verificación con `password_verify()`.
- Sesiones con cookies `HttpOnly` y `SameSite=Lax`.
- Regeneración del ID de sesión al iniciar sesión.
- Guardas de autenticación en todas las APIs y de rol para usuarios.
- Consultas parametrizadas con PDO.
- Escape de datos dinámicos antes de insertarlos con `innerHTML` (mitigación de XSS).

## Estructura

```
PROYECTO_CONFECCIONES_UPEA/
  index.php                    Redirige al login del sistema
  README_INSTALACION.md        Este documento
  01_SISTEMA_WEB/
    index.html                 Panel principal (dashboard)
    login.html                 Pantalla de acceso
    config/                    Conexión PDO y utilidades de seguridad
    controllers/               APIs y lógica de flujo
    models/                    Acceso a datos y reglas de negocio
    pagina/                    Vistas de los módulos
    css/                       Estilos
    js/                        Lógica del cliente
    database/                  Script SQL de instalación (bd_confecciones.sql)
  02_DOCUMENTACION/
    Documentacion_tecnica_sistema.docx
    Documentacion_tecnica_sistema.pdf
