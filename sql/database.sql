CREATE DATABASE IF NOT EXISTS gestor_reparaciones
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE gestor_reparaciones;

CREATE TABLE clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    cedula_identificacion VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(100) NOT NULL,
    telefono VARCHAR(20) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE tecnicos (
    id_tecnico INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    especialidad VARCHAR(80) DEFAULT 'General'
) ENGINE=InnoDB;

CREATE TABLE productos (
    id_producto INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    categoria ENUM('Repuesto', 'Telefono') NOT NULL,
    subcategoria VARCHAR(50) NOT NULL,
    modelo_compatible VARCHAR(80) NOT NULL,
    stock INT NOT NULL DEFAULT 0,
    precio DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE movimientos_inventario (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    id_producto INT NOT NULL,
    tipo_movimiento ENUM('Entrada_Lunes', 'Salida_Reparacion', 'Salida_Trueque') NOT NULL,
    cantidad INT NOT NULL,
    fecha_movimiento DATE NOT NULL,
    CONSTRAINT fk_mov_producto FOREIGN KEY (id_producto)
        REFERENCES productos(id_producto) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE reparaciones (
    id_reparacion INT AUTO_INCREMENT PRIMARY KEY,
    id_cliente INT NOT NULL,
    id_tecnico INT NOT NULL,
    modelo_telefono_cliente VARCHAR(80) NOT NULL,
    falla_reportada VARCHAR(255) NOT NULL,
    nota_tecnica VARCHAR(255) NULL,
    costo_reparacion DECIMAL(10,2) NOT NULL,
    aplica_trueque TINYINT(1) NOT NULL DEFAULT 0,
    decision_cliente ENUM('Pendiente', 'Acepto_Reparacion', 'Acepto_Trueque', 'Cancelado') NOT NULL DEFAULT 'Pendiente',
    id_telefono_trueque INT NULL,
    estado ENUM('Sin inventario', 'Inicio diferido por stock', 'En reparacion', 'Reparado', 'Entregado') NOT NULL DEFAULT 'En reparacion',
    recepcion_confirmada TINYINT(1) NOT NULL DEFAULT 0,
    fecha_ingreso DATE NOT NULL,
    fecha_llegada_repuesto DATE NULL,
    duracion_dias INT NOT NULL,
    fecha_inicio_real DATE NOT NULL,
    fecha_fin_reparacion DATE NOT NULL,
    fecha_entrega DATE NOT NULL,
    CONSTRAINT fk_rep_cliente FOREIGN KEY (id_cliente)
        REFERENCES clientes(id_cliente) ON DELETE RESTRICT,
    CONSTRAINT fk_rep_tecnico FOREIGN KEY (id_tecnico)
        REFERENCES tecnicos(id_tecnico) ON DELETE RESTRICT,
    CONSTRAINT fk_rep_trueque FOREIGN KEY (id_telefono_trueque)
        REFERENCES productos(id_producto) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE detalle_reparacion_repuestos (
    id_detalle INT AUTO_INCREMENT PRIMARY KEY,
    id_reparacion INT NOT NULL,
    id_producto INT NOT NULL,
    cantidad_usada INT NOT NULL DEFAULT 1,
    precio_unitario_momento DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_det_reparacion FOREIGN KEY (id_reparacion)
        REFERENCES reparaciones(id_reparacion) ON DELETE CASCADE,
    CONSTRAINT fk_det_producto FOREIGN KEY (id_producto)
        REFERENCES productos(id_producto) ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO tecnicos (nombre, especialidad) VALUES
('Carlos Mendoza', 'Pantallas y Carcasas'),
('Laura Gómez', 'Baterías y Pines de carga'),
('Andrés Silva', 'Cámaras y Botones físicos');

INSERT INTO productos (nombre, categoria, subcategoria, modelo_compatible, stock, precio) VALUES
('Redmi Note 12', 'Telefono', 'Redmi', 'Redmi Note 12', 3, 180.00),
('Samsung Galaxy A54', 'Telefono', 'Samsung', 'Samsung Galaxy A54', 2, 320.00),
('iPhone 13', 'Telefono', 'Apple', 'iPhone 13', 2, 550.00),
('Xiaomi 13 Lite', 'Telefono', 'Xiaomi', 'Xiaomi 13 Lite', 2, 340.00),
('Pantalla OLED Redmi Note 12', 'Repuesto', 'Pantallas', 'Redmi Note 12', 4, 95.00),
('Batería Samsung Galaxy A54', 'Repuesto', 'Baterías', 'Samsung Galaxy A54', 5, 45.00),
('Pin de carga Xiaomi 13 Lite', 'Repuesto', 'Pines de carga', 'Xiaomi 13 Lite', 0, 25.00),
('Cámara trasera iPhone 13', 'Repuesto', 'Cámaras/Flash', 'iPhone 13', 2, 130.00);