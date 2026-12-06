DROP DATABASE IF EXISTS gestor_reparaciones;
CREATE DATABASE gestor_reparaciones CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestor_reparaciones;
 
 
CREATE TABLE clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    cedula VARCHAR(10) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    apellido VARCHAR(80) NOT NULL,
    telefono VARCHAR(10) NOT NULL,
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
 
 
CREATE TABLE tecnicos (
    id_tecnico INT AUTO_INCREMENT PRIMARY KEY,
    cedula VARCHAR(10) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    apellido VARCHAR(80) NOT NULL,
    telefono VARCHAR(10) NOT NULL,
    especialidad VARCHAR(100) NOT NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;
 
 

CREATE TABLE productos (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    categoria ENUM('Repuesto', 'Telefono') NOT NULL,
    subcategoria VARCHAR(80) NOT NULL,
    color VARCHAR(40) NOT NULL,
    marca VARCHAR(60) NOT NULL,
    modelo VARCHAR(100) NOT NULL,        
    ubicacion_fisica VARCHAR(100) NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    precio DECIMAL(10, 2) NOT NULL
) ENGINE=InnoDB;
 
 
CREATE TABLE movimientos_inventario (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    id_producto INT NOT NULL,
    tipo_movimiento ENUM('Reabastecido', 'Reparación', 'Venta Teléfono') NOT NULL,
    cantidad INT NOT NULL,
    fecha_movimiento DATE NOT NULL,
    observacion VARCHAR(200) NULL,
    CONSTRAINT fk_mov_producto FOREIGN KEY (id_producto) REFERENCES productos(id_producto)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
 
 
CREATE TABLE reparaciones (
    id_reparacion INT AUTO_INCREMENT PRIMARY KEY,
    id_cliente INT NOT NULL,
    id_tecnico INT NULL,                      
    marca_telefono VARCHAR(60) NOT NULL,
    modelo_telefono_cliente VARCHAR(100) NOT NULL,
    color_telefono VARCHAR(40) NOT NULL,
    accesorios_incluidos VARCHAR(150) NULL,
    falla_reportada TEXT NOT NULL,
    nota_tecnica TEXT NULL,
    costo_reparacion DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    aplica_oferta_telefono TINYINT(1) NOT NULL DEFAULT 0, 
    id_telefono_ofrecido INT NULL,                 
    decision_cliente ENUM('Pendiente', 'Reparar', 'Telefono Nuevo') NOT NULL DEFAULT 'Pendiente',
    estado ENUM(
        'Solicitada',
        'Asignada',
        'Sin Stock',
        'Cotizada',
        'En Reparación',
        'Teléfono Aceptado',
        'Cancelada',
        'Reparado',
        'Entregado'
    ) NOT NULL DEFAULT 'Solicitada',
    recepcion_confirmada TINYINT(1) NOT NULL DEFAULT 0,
    fecha_creacion_solicitud DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fecha_ingreso DATE NOT NULL,                 
    fecha_llegada_repuesto DATE NULL,
    duracion_dias INT NOT NULL DEFAULT 1,
    fecha_inicio_real DATE NULL,
    fecha_fin_reparacion DATE NULL,
    fecha_entrega DATE NULL,
    CONSTRAINT fk_rep_cliente FOREIGN KEY (id_cliente) REFERENCES clientes(id_cliente)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rep_tecnico FOREIGN KEY (id_tecnico) REFERENCES tecnicos(id_tecnico)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rep_tel_ofrecido FOREIGN KEY (id_telefono_ofrecido) REFERENCES productos(id_producto)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
 
 
CREATE TABLE detalle_reparacion_repuestos (
    id_detalle INT AUTO_INCREMENT PRIMARY KEY,
    id_reparacion INT NOT NULL,
    id_producto INT NOT NULL,
    cantidad INT NOT NULL DEFAULT 1,
    precio_unitario DECIMAL(10, 2) NOT NULL,
    subtotal DECIMAL(10, 2) GENERATED ALWAYS AS (cantidad * precio_unitario) STORED,
    CONSTRAINT fk_det_reparacion FOREIGN KEY (id_reparacion) REFERENCES reparaciones(id_reparacion)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_det_producto FOREIGN KEY (id_producto) REFERENCES productos(id_producto)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;
 
 
 

 
INSERT INTO tecnicos (cedula, nombre, apellido, telefono, especialidad) VALUES
('0923456781', 'Carlos Roberto', 'Mendoza Espinoza', '0998112233', 'Pantallas y Microsoldadura'),
('0934567892', 'Leandro Carlos', 'Paredes Talvo', '0998223344', 'Baterías, Pines y Software'),
('0945678903', 'Andrea Maria', 'Silva Gonzales', '0998334455', 'Placas y Diagnóstico General');
 
 
INSERT INTO productos (nombre, categoria, subcategoria, color, marca, modelo, ubicacion_fisica, stock, precio) VALUES
('Pantalla OLED iPhone 13', 'Repuesto', 'Pantalla', 'Negro', 'Apple', 'iPhone 13', 'Vitrina A1', 3, 145.00),
('Batería Original iPhone 13', 'Repuesto', 'Batería', 'Negro', 'Apple', 'iPhone 13', 'Vitrina A2', 3, 45.00),
('Pantalla AMOLED Samsung A54', 'Repuesto', 'Pantalla', 'Blanco', 'Samsung', 'Galaxy A54', 'Vitrina B1', 3, 95.00),
('Pin de Carga Samsung A54', 'Repuesto', 'Conector', 'Blanco', 'Samsung', 'Galaxy A54', 'Vitrina B2', 3, 25.00),
('iPhone 13 128GB Reacondicionado', 'Telefono', 'Smartphone', 'Negro', 'Apple', 'iPhone 13', 'Caja Fuerte 1', 3, 260.00),
('Samsung Galaxy A54 128GB', 'Telefono', 'Smartphone', 'Blanco', 'Samsung', 'Galaxy A54', 'Caja Fuerte 2', 3, 180.00);
 
 
INSERT INTO clientes (cedula, nombre, apellido, telefono) VALUES
('0912345678', 'María Fernanda', 'López', '0991122334'),
('0987654321', 'Jorge Luis', 'Castro', '0984455667'),
('0987654322', 'Sebastian Carlos', 'Castro', '0984455667');
 
 

INSERT INTO reparaciones
(id_cliente, id_tecnico, marca_telefono, modelo_telefono_cliente, color_telefono, accesorios_incluidos,
 falla_reportada, costo_reparacion, aplica_oferta_telefono, id_telefono_ofrecido, estado, fecha_ingreso) VALUES
(2, NULL, 'Apple',   'iPhone 13',  'Negro',  NULL,    'La batería se descarga muy rápido', 0.00, 0, NULL, 'Solicitada', CURDATE());