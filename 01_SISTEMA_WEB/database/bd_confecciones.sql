-- SISTEMA DE GESTION DE PRODUCCION Y COSTOS PARA TALLERES DE CONFECCION/MANUFACTURA
-- BASE DE DATOS: bd_confecciones (16 TABLAS NORMALIZADAS + TRIGGERS)
-- Motor: InnoDB | Cotejamiento: utf8mb4_unicode_ci
-- MODO: SEGURO Y NO DESTRUCTIVO (No elimina la base de datos existente)


CREATE DATABASE IF NOT EXISTS bd_confecciones CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bd_confecciones;

-- 1. SEGURIDAD Y ACCESO

CREATE TABLE IF NOT EXISTS roles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,       -- Administrador, Encargado Producción, Almacén, Costos
    descripcion VARCHAR(200) NULL,
    estado BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    rol_id INT NOT NULL,
    nombre_completo VARCHAR(120) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,     -- Hash Bcrypt
    estado BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (rol_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;


-- 1.b CONTROL DE ACCESO BASADO EN PERMISOS (RBAC)

CREATE TABLE IF NOT EXISTS permisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(80) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    descripcion VARCHAR(255) NULL,
    modulo VARCHAR(50) NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_permisos_codigo (codigo),
    KEY idx_permisos_modulo (modulo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rol_permiso (
    rol_id INT NOT NULL,
    permiso_id INT NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (rol_id, permiso_id),
    KEY idx_rol_permiso_permiso (permiso_id),
    CONSTRAINT fk_rol_permiso_rol FOREIGN KEY (rol_id) REFERENCES roles(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_rol_permiso_permiso FOREIGN KEY (permiso_id) REFERENCES permisos(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2. CATALOGOS BASE DE ALMACEN Y PRODUCTOS

CREATE TABLE IF NOT EXISTS unidades_medida (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,             -- Metros, Conos, Rollos, Unidades, Docenas, Kilos
    abreviatura VARCHAR(10) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS categorias_mp (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(80) NOT NULL UNIQUE,      -- Telas, Hilos, Avíos (botones/cierres), Empaque
    descripcion VARCHAR(200) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    razon_social VARCHAR(150) NOT NULL,
    nit_ci VARCHAR(30) NOT NULL UNIQUE,
    telefono VARCHAR(30) NULL,
    email VARCHAR(100) NULL,
    direccion VARCHAR(200) NULL,
    estado BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS materia_prima (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    categoria_id INT NOT NULL,
    unidad_medida_id INT NOT NULL,
    proveedor_id INT NULL,
    stock_actual DECIMAL(12,2) DEFAULT 0.00 CHECK (stock_actual >= 0),
    stock_minimo DECIMAL(12,2) DEFAULT 0.00 CHECK (stock_minimo >= 0),
    precio_unitario DECIMAL(10,2) NOT NULL CHECK (precio_unitario >= 0),
    estado BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (categoria_id) REFERENCES categorias_mp(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (unidad_medida_id) REFERENCES unidades_medida(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS productos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,            -- Ej: Polera Polo Piqué, Buzo Deportivo
    descripcion TEXT NULL,
    talla VARCHAR(10) NOT NULL,              -- S, M, L, XL, Estándar
    color VARCHAR(50) NOT NULL,
    precio_venta_sugerido DECIMAL(10,2) DEFAULT 0.00 CHECK (precio_venta_sugerido >= 0),
    estado BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS empleados (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ci VARCHAR(20) NOT NULL UNIQUE,
    nombres VARCHAR(80) NOT NULL,
    apellidos VARCHAR(80) NOT NULL,
    cargo VARCHAR(60) NOT NULL,              -- Cortador, Costurero, Acabados
    telefono VARCHAR(30) NULL,
    tipo_pago ENUM('destajo', 'por_hora', 'fijo') DEFAULT 'destajo',
    costo_base_hora DECIMAL(10,2) DEFAULT 0.00 CHECK (costo_base_hora >= 0),
    estado BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;


-- 3. GESTION DE PRODUCCION Y COSTOS (MPD, MOD, CIF)

CREATE TABLE IF NOT EXISTS ordenes_produccion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero_orden VARCHAR(30) NOT NULL UNIQUE,
    producto_id INT NOT NULL,
    usuario_id INT NOT NULL,
    cantidad_a_producir INT NOT NULL CHECK (cantidad_a_producir > 0),
    fecha_inicio DATE NOT NULL,
    fecha_entrega_estimada DATE NULL,
    fecha_cierre DATE NULL,
    estado ENUM('pendiente', 'en_corte', 'en_costura', 'en_acabados', 'terminado', 'cancelado') DEFAULT 'pendiente',
    observaciones TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Materia Prima Directa (MPD) consumida en la orden
CREATE TABLE IF NOT EXISTS detalle_orden_mp (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    materia_prima_id INT NOT NULL,
    cantidad_usada DECIMAL(12,2) NOT NULL CHECK (cantidad_usada > 0),
    costo_unitario_aplicado DECIMAL(10,2) NOT NULL CHECK (costo_unitario_aplicado >= 0),
    subtotal DECIMAL(12,2) AS (cantidad_usada * costo_unitario_aplicado) STORED,
    FOREIGN KEY (orden_id) REFERENCES ordenes_produccion(id) ON DELETE CASCADE,
    FOREIGN KEY (materia_prima_id) REFERENCES materia_prima(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Mano de Obra Directa (MOD) registrada por operario/actividad
CREATE TABLE IF NOT EXISTS registro_mano_obra (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    empleado_id INT NOT NULL,
    operacion_realizada VARCHAR(100) NOT NULL, -- Tendido y corte, costura overlock, ojalado, planchado
    horas_trabajadas DECIMAL(8,2) DEFAULT 0.00 CHECK (horas_trabajadas >= 0),
    piezas_completadas INT DEFAULT 0 CHECK (piezas_completadas >= 0),
    costo_aplicado DECIMAL(10,2) NOT NULL CHECK (costo_aplicado >= 0),
    fecha_registro DATE NOT NULL,
    FOREIGN KEY (orden_id) REFERENCES ordenes_produccion(id) ON DELETE CASCADE,
    FOREIGN KEY (empleado_id) REFERENCES empleados(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Costos Indirectos de Fabricación (CIF)
CREATE TABLE IF NOT EXISTS costos_indirectos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    concepto VARCHAR(120) NOT NULL,           -- Bolsas de empaque, lubricante, energía eléctrica prorrateada
    monto DECIMAL(10,2) NOT NULL CHECK (monto >= 0),
    FOREIGN KEY (orden_id) REFERENCES ordenes_produccion(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Consolidación y Liquidación de Costos de Producción
CREATE TABLE IF NOT EXISTS costos_produccion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL UNIQUE,
    total_mpd DECIMAL(12,2) NOT NULL DEFAULT 0.00 CHECK (total_mpd >= 0),
    total_mod DECIMAL(12,2) NOT NULL DEFAULT 0.00 CHECK (total_mod >= 0),
    total_cif DECIMAL(12,2) NOT NULL DEFAULT 0.00 CHECK (total_cif >= 0),
    costo_total_fabricacion DECIMAL(12,2) AS (total_mpd + total_mod + total_cif) STORED,
    costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (costo_unitario >= 0),
    margen_utilidad_pct DECIMAL(5,2) DEFAULT 30.00 CHECK (margen_utilidad_pct >= 0),
    precio_venta_calculado DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (precio_venta_calculado >= 0),
    fecha_calculo TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (orden_id) REFERENCES ordenes_produccion(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- 4. CONTROL DE KARDEX / INVENTARIO

CREATE TABLE IF NOT EXISTS movimientos_inventario (
    id INT AUTO_INCREMENT PRIMARY KEY,
    materia_prima_id INT NOT NULL,
    usuario_id INT NOT NULL,
    tipo_movimiento ENUM('entrada_compra', 'salida_produccion', 'ajuste_positivo', 'ajuste_negativo', 'devolucion') NOT NULL,
    cantidad DECIMAL(12,2) NOT NULL CHECK (cantidad > 0),
    costo_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00 CHECK (costo_unitario >= 0),
    fecha_movimiento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    motivo VARCHAR(200) NULL,
    FOREIGN KEY (materia_prima_id) REFERENCES materia_prima(id) ON UPDATE CASCADE ON DELETE RESTRICT,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;


-- 5. TRIGGERS DE INTEGRIDAD Y REGLAS DE NEGOCIO (CREACIÓN CONDICIONAL SEGURA)

DELIMITER $$

DROP TRIGGER IF EXISTS trg_actualizar_stock_kardex$$
CREATE TRIGGER trg_actualizar_stock_kardex
AFTER INSERT ON movimientos_inventario
FOR EACH ROW
BEGIN
    DECLARE stock_previo DECIMAL(12,2);
    
    SELECT stock_actual INTO stock_previo 
    FROM materia_prima 
    WHERE id = NEW.materia_prima_id;

    -- Entradas suman
    IF NEW.tipo_movimiento IN ('entrada_compra', 'ajuste_positivo', 'devolucion') THEN
        UPDATE materia_prima 
        SET stock_actual = stock_actual + NEW.cantidad 
        WHERE id = NEW.materia_prima_id;
        
    -- Salidas restan (verificando que haya suficiente existencia)
    ELSEIF NEW.tipo_movimiento IN ('salida_produccion', 'ajuste_negativo') THEN
        IF stock_previo < NEW.cantidad THEN
            SIGNAL SQLSTATE '45000' 
            SET MESSAGE_TEXT = 'Error: Stock insuficiente para realizar la salida de inventario.';
        ELSE
            UPDATE materia_prima 
            SET stock_actual = stock_actual - NEW.cantidad 
            WHERE id = NEW.materia_prima_id;
        END IF;
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_calcular_costo_unitario$$
CREATE TRIGGER trg_calcular_costo_unitario
BEFORE INSERT ON costos_produccion
FOR EACH ROW
BEGIN
    DECLARE v_cantidad INT DEFAULT 1;
    DECLARE v_costo_total DECIMAL(12,2);

    SELECT cantidad_a_producir INTO v_cantidad 
    FROM ordenes_produccion 
    WHERE id = NEW.orden_id;

    IF v_cantidad IS NULL OR v_cantidad <= 0 THEN
        SET v_cantidad = 1;
    END IF;

    SET v_costo_total = NEW.total_mpd + NEW.total_mod + NEW.total_cif;
    SET NEW.costo_unitario = ROUND(v_costo_total / v_cantidad, 2);
    SET NEW.precio_venta_calculado = ROUND(NEW.costo_unitario * (1 + (NEW.margen_utilidad_pct / 100)), 2);
END$$

DROP TRIGGER IF EXISTS trg_actualizar_costo_unitario$$
CREATE TRIGGER trg_actualizar_costo_unitario
BEFORE UPDATE ON costos_produccion
FOR EACH ROW
BEGIN
    DECLARE v_cantidad INT DEFAULT 1;
    DECLARE v_costo_total DECIMAL(12,2);

    SELECT cantidad_a_producir INTO v_cantidad 
    FROM ordenes_produccion 
    WHERE id = NEW.orden_id;

    IF v_cantidad IS NULL OR v_cantidad <= 0 THEN
        SET v_cantidad = 1;
    END IF;

    SET v_costo_total = NEW.total_mpd + NEW.total_mod + NEW.total_cif;
    SET NEW.costo_unitario = ROUND(v_costo_total / v_cantidad, 2);
    SET NEW.precio_venta_calculado = ROUND(NEW.costo_unitario * (1 + (NEW.margen_utilidad_pct / 100)), 2);
END$$

DELIMITER ;


-- 6. DATOS SEMILLA (INSERT IGNORE: NO DUPLICA NI SOBREESCRIBE REGISTROS)


-- Roles base
INSERT IGNORE INTO roles (id, nombre, descripcion) VALUES
(1, 'Administrador', 'Control total del sistema, configuración y usuarios'),
(2, 'Encargado de Producción', 'Gestión de órdenes y seguimiento en taller'),
(3, 'Encargado de Almacén', 'Control de stock e insumos'),
(4, 'Encargado de Costos', 'Monitoreo de costos y márgenes de ganancia');

-- Usuario Administrador inicial (usuario: 10945168 / password: 22-01-2005)
INSERT IGNORE INTO usuarios (id, rol_id, nombre_completo, email, password_hash) VALUES
(1, 1, 'Administrador del Taller', '10945168', '$2y$10$OFnwC4UiDasqQUsouU4WhezfaAYRx0dHiTIi08ftsCr7Kg8kZJWJC');

-- Catálogo de los 42 permisos aprobados
INSERT IGNORE INTO permisos (codigo, nombre, descripcion, modulo) VALUES
('dashboard.ver', 'Ver dashboard', 'Ver metricas y graficos', 'dashboard'),
('materia_prima.ver', 'Ver materia prima', 'Listar y consultar materia prima', 'materia_prima'),
('materia_prima.crear', 'Crear materia prima', 'Registrar materia prima', 'materia_prima'),
('materia_prima.editar', 'Editar materia prima', 'Modificar materia prima', 'materia_prima'),
('materia_prima.eliminar', 'Eliminar materia prima', 'Borrar materia prima', 'materia_prima'),
('kardex.ver', 'Ver kardex', 'Listar movimientos y resumen', 'kardex'),
('kardex.registrar', 'Registrar kardex', 'Registrar movimiento', 'kardex'),
('proveedores.ver', 'Ver proveedores', 'Listar y consultar proveedores', 'proveedores'),
('proveedores.crear', 'Crear proveedores', 'Registrar proveedor', 'proveedores'),
('proveedores.editar', 'Editar proveedores', 'Modificar proveedor', 'proveedores'),
('proveedores.eliminar', 'Eliminar proveedores', 'Borrar proveedor', 'proveedores'),
('productos.ver', 'Ver productos', 'Listar y consultar prendas', 'productos'),
('productos.crear', 'Crear productos', 'Registrar prenda', 'productos'),
('productos.editar', 'Editar productos', 'Modificar prenda', 'productos'),
('productos.eliminar', 'Eliminar productos', 'Borrar prenda', 'productos'),
('produccion.ver', 'Ver produccion', 'Listar y consultar ordenes', 'produccion'),
('produccion.crear', 'Crear produccion', 'Crear orden', 'produccion'),
('produccion.editar', 'Editar produccion', 'Modificar orden y avanzar estados', 'produccion'),
('produccion.cancelar', 'Cancelar produccion', 'Pasar a cancelado (solo Admin)', 'produccion'),
('produccion.eliminar', 'Eliminar produccion', 'Borrar orden (solo Admin)', 'produccion'),
('produccion.insumos.ver', 'Ver insumos de produccion', 'Consultar MPD', 'produccion'),
('produccion.insumos.agregar', 'Agregar insumos', 'Asignar insumo y descontar stock', 'produccion'),
('produccion.insumos.quitar', 'Quitar insumos', 'Retirar insumo y reintegrar stock', 'produccion'),
('produccion.mano_obra.ver', 'Ver mano de obra', 'Consultar MOD', 'produccion'),
('produccion.mano_obra.agregar', 'Agregar mano de obra', 'Registrar MOD', 'produccion'),
('produccion.mano_obra.quitar', 'Quitar mano de obra', 'Eliminar MOD', 'produccion'),
('empleados.ver', 'Ver empleados', 'Listar y consultar empleados', 'empleados'),
('empleados.crear', 'Crear empleados', 'Registrar empleado', 'empleados'),
('empleados.editar', 'Editar empleados', 'Modificar empleado', 'empleados'),
('empleados.eliminar', 'Eliminar empleados', 'Borrar empleado', 'empleados'),
('costos.ver', 'Ver costos', 'Listar, calcular y ver ficha', 'costos'),
('costos.liquidar', 'Liquidar costos', 'Crear hoja de costos', 'costos'),
('costos.editar', 'Editar costos', 'Modificar hoja existente', 'costos'),
('costos.eliminar', 'Eliminar costos', 'Borrar hoja', 'costos'),
('costos.cif.ver', 'Ver CIF', 'Consultar CIF', 'costos'),
('costos.cif.agregar', 'Agregar CIF', 'Registrar CIF', 'costos'),
('costos.cif.eliminar', 'Eliminar CIF', 'Eliminar CIF', 'costos'),
('usuarios.ver', 'Ver usuarios', 'Listar y consultar usuarios y roles', 'usuarios'),
('usuarios.crear', 'Crear usuarios', 'Registrar usuario', 'usuarios'),
('usuarios.editar', 'Editar usuarios', 'Modificar usuario y su rol', 'usuarios'),
('usuarios.eliminar', 'Eliminar usuarios', 'Borrar usuario', 'usuarios'),
('usuarios.cambiar_estado', 'Cambiar estado de usuarios', 'Activar o bloquear usuario', 'usuarios');

-- Asignación rol-permiso (42 Admin / 16 Producción / 12 Almacén / 14 Costos = 84)
INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
SELECT 1, id FROM permisos WHERE codigo IN ('costos.cif.agregar', 'costos.cif.eliminar', 'costos.cif.ver', 'costos.editar', 'costos.eliminar', 'costos.liquidar', 'costos.ver', 'dashboard.ver', 'empleados.crear', 'empleados.editar', 'empleados.eliminar', 'empleados.ver', 'kardex.registrar', 'kardex.ver', 'materia_prima.crear', 'materia_prima.editar', 'materia_prima.eliminar', 'materia_prima.ver', 'produccion.cancelar', 'produccion.crear', 'produccion.editar', 'produccion.eliminar', 'produccion.insumos.agregar', 'produccion.insumos.quitar', 'produccion.insumos.ver', 'produccion.mano_obra.agregar', 'produccion.mano_obra.quitar', 'produccion.mano_obra.ver', 'produccion.ver', 'productos.crear', 'productos.editar', 'productos.eliminar', 'productos.ver', 'proveedores.crear', 'proveedores.editar', 'proveedores.eliminar', 'proveedores.ver', 'usuarios.cambiar_estado', 'usuarios.crear', 'usuarios.editar', 'usuarios.eliminar', 'usuarios.ver');
INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
SELECT 2, id FROM permisos WHERE codigo IN ('costos.cif.ver', 'costos.ver', 'dashboard.ver', 'empleados.ver', 'kardex.ver', 'materia_prima.ver', 'produccion.crear', 'produccion.editar', 'produccion.insumos.agregar', 'produccion.insumos.quitar', 'produccion.insumos.ver', 'produccion.mano_obra.agregar', 'produccion.mano_obra.quitar', 'produccion.mano_obra.ver', 'produccion.ver', 'productos.ver');
INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
SELECT 3, id FROM permisos WHERE codigo IN ('dashboard.ver', 'kardex.registrar', 'kardex.ver', 'materia_prima.crear', 'materia_prima.editar', 'materia_prima.ver', 'produccion.insumos.ver', 'produccion.ver', 'productos.ver', 'proveedores.crear', 'proveedores.editar', 'proveedores.ver');
INSERT IGNORE INTO rol_permiso (rol_id, permiso_id)
SELECT 4, id FROM permisos WHERE codigo IN ('costos.cif.agregar', 'costos.cif.eliminar', 'costos.cif.ver', 'costos.editar', 'costos.liquidar', 'costos.ver', 'dashboard.ver', 'empleados.ver', 'kardex.ver', 'materia_prima.ver', 'produccion.insumos.ver', 'produccion.mano_obra.ver', 'produccion.ver', 'productos.ver');

-- Catálogo de Unidades y Categorías
INSERT IGNORE INTO unidades_medida (id, nombre, abreviatura) VALUES
(1, 'Metro', 'm'),
(2, 'Rollo', 'rll'),
(3, 'Cono', 'con'),
(4, 'Unidad', 'und'),
(5, 'Kilogramo', 'kg'),
(6, 'Docena', 'doc');

INSERT IGNORE INTO categorias_mp (id, nombre, descripcion) VALUES
(1, 'Tela', 'Telas principales de algodón, poliéster, mezclilla, etc.'),
(2, 'Hilo', 'Hilos para costura recta, remalle y bordado'),
(3, 'Accesorio', 'Botones, cremalleras, remaches y elásticos'),
(4, 'Empaque', 'Bolsas protectoras, etiquetas y cajas');

-- Proveedores iniciales
INSERT IGNORE INTO proveedores (id, razon_social, nit_ci, telefono, email, direccion) VALUES
(1, 'Textiles La Paz S.R.L.', '1029384756', '71234567', 'ventas@textileslapaz.com', 'Av. Buenos Aires #1200'),
(2, 'Distribuidora de Hilos y Avíos', '8472910382', '76543210', 'contacto@hilosyavios.bo', 'Zona Gran Poder, C. Eloy Salmón #450'),
(3, 'Importadora Comercial Andina', '9182736450', '79812345', 'andina.import@gmail.com', 'C. Illampu #890');


-- 7. DATOS DE DEMOSTRACIÓN PARA LA PRESENTACIÓN
-- El stock inicial NO se escribe directamente: se carga como movimiento de
-- Kardex y el trigger trg_actualizar_stock_kardex lo refleja en materia_prima.

-- Materia prima (stock inicial en 0; el Kardex lo actualiza)
INSERT IGNORE INTO materia_prima
(id, codigo, nombre, categoria_id, unidad_medida_id, proveedor_id, stock_actual, stock_minimo, precio_unitario, estado) VALUES
(1, 'MP001', 'Tela Algodón Piqué 24/1 Blanco', 1, 1, 1, 0.00, 30.00, 28.50, 1),
(2, 'MP002', 'Tela Jean Denim 12 Oz Azul', 1, 1, 1, 0.00, 20.00, 42.00, 1),
(3, 'MP003', 'Hilo Poliéster 40/2 Blanco (5000m)', 2, 3, 2, 0.00, 5.00, 15.00, 1),
(4, 'MP004', 'Botón 4 Agujeros Nácar 18L', 3, 4, 2, 0.00, 100.00, 0.35, 1),
(5, 'MP005', 'Cierre Metálico N° 5 de 15cm', 3, 4, 3, 0.00, 25.00, 3.50, 1);

-- Movimientos de Kardex que originan el stock inicial
INSERT IGNORE INTO movimientos_inventario
(id, materia_prima_id, usuario_id, tipo_movimiento, cantidad, costo_unitario, fecha_movimiento, motivo) VALUES
(1, 1, 1, 'entrada_compra', 150.00, 28.50, '2026-11-20 10:04:36', 'Inventario Inicial de Apertura de Taller'),
(2, 2, 1, 'entrada_compra',  80.00, 42.00, '2026-11-20 10:04:36', 'Inventario Inicial de Apertura de Taller'),
(3, 3, 1, 'entrada_compra',  25.00, 15.00, '2026-11-20 10:04:36', 'Inventario Inicial de Apertura de Taller'),
(4, 4, 1, 'entrada_compra', 500.00,  0.35, '2026-11-20 10:04:36', 'Inventario Inicial de Apertura de Taller'),
(5, 5, 1, 'entrada_compra', 120.00,  3.50, '2026-11-20 10:04:36', 'Inventario Inicial de Apertura de Taller'),
(6, 1, 1, 'salida_produccion', 10.00, 28.50, '2026-11-25 10:11:29', 'Corte para ORD-2026-001 (100 poleras polo)'),
(7, 1, 1, 'salida_produccion', 50.00, 28.50, '2026-11-25 10:11:29', 'Consumo MPD ORD-2026-001 (complemento hasta 60)'),
(8, 3, 1, 'salida_produccion',  3.00, 15.00, '2026-11-25 10:11:29', 'Consumo MPD ORD-2026-001 (hilo)'),
(9, 4, 1, 'salida_produccion', 300.00,  0.35, '2026-11-25 10:11:29', 'Consumo MPD ORD-2026-001 (botones)');

-- Catálogo de prendas
INSERT IGNORE INTO productos
(id, codigo, nombre, descripcion, talla, color, precio_venta_sugerido, estado) VALUES
(1, 'PRD-01', 'Polera Polo Piqué Clásica', 'Polera cuello camisero 100% algodón', 'M', 'Blanco', 75.00, 1),
(2, 'PRD-02', 'Pantalón Jean Clásico', 'Pantalón jean corte recto 5 bolsillos', '32', 'Azul Índigo', 140.00, 1),
(3, 'PRD-03', 'Camisa Manga Larga Slim Fit', 'Camisa formal con puño clásico', 'L', 'Celeste', 110.00, 1);

-- Personal operario
INSERT IGNORE INTO empleados
(id, ci, nombres, apellidos, cargo, telefono, tipo_pago, costo_base_hora, estado) VALUES
(1, '6789123', 'Juan Carlos', 'Mamani Condori', 'Cortador', '77112233', 'por_hora', 18.00, 1),
(2, '7890234', 'María Elena', 'Quispe Flores', 'Costurera Especialista', '78223344', 'destajo', 22.00, 1),
(3, '8901345', 'Pedro Luis', 'Choque Gutiérrez', 'Acabados y Planchado', '79334455', 'por_hora', 15.00, 1);

-- Orden de producción de ejemplo
INSERT IGNORE INTO ordenes_produccion
(id, numero_orden, producto_id, usuario_id, cantidad_a_producir, fecha_inicio, fecha_entrega_estimada, estado, observaciones) VALUES
(1, 'ORD-2026-001', 1, 1, 100, '2026-10-21', '2026-11-05', 'en_costura', 'Lote de 100 poleras polo blancas para colegio');

-- Consumo de materia prima directa (MPD)
INSERT IGNORE INTO detalle_orden_mp
(id, orden_id, materia_prima_id, cantidad_usada, costo_unitario_aplicado) VALUES
(1, 1, 1, 60.00, 28.50),
(2, 1, 3,  3.00, 15.00),
(3, 1, 4, 300.00, 0.35);

-- Mano de obra directa (MOD)
INSERT IGNORE INTO registro_mano_obra
(id, orden_id, empleado_id, operacion_realizada, horas_trabajadas, piezas_completadas, costo_aplicado, fecha_registro) VALUES
(1, 1, 1, 'Tendido y corte de tela', 10.00, 100, 180.00, '2026-10-21'),
(2, 1, 2, 'Armado de cuello y costura general', 25.00, 100, 500.00, '2026-10-21'),
(3, 1, 3, 'Ojalado, pegado de botones y planchado', 8.00, 100, 120.00, '2026-10-21');

-- Costos indirectos de fabricación (CIF)
INSERT IGNORE INTO costos_indirectos
(id, orden_id, concepto, monto) VALUES
(1, 1, 'Bolsas individuales de empaque y etiquetas', 65.00),
(2, 1, 'Consumo proporcional de energía eléctrica y lubricantes', 75.00);

-- Liquidación de costos (costo unitario y precio los calcula el trigger)
INSERT IGNORE INTO costos_produccion
(id, orden_id, total_mpd, total_mod, total_cif, margen_utilidad_pct) VALUES
(1, 1, 1860.00, 800.00, 140.00, 30.00);
