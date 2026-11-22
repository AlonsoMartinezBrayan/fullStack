CREATE DATABASE IF NOT EXISTS appdb;
USE appdb;

-- 1. Tabla de Roles (Administrador = 1, Habitante = 2)
CREATE TABLE IF NOT EXISTS roles (
    id_rol INT AUTO_INCREMENT PRIMARY KEY,
    nombre_rol VARCHAR(40) NOT NULL
);

INSERT INTO roles (nombre_rol) VALUES ('ADMINISTRADOR'), ('HABITANTE');

-- 2. Tabla de Comunidades
CREATE TABLE IF NOT EXISTS comunidades (
    id_comunidad INT AUTO_INCREMENT PRIMARY KEY,
    nombre_comunidad VARCHAR(80) NOT NULL
);

INSERT INTO comunidades (nombre_comunidad) VALUES ('Ejido El Lobo y Anexas');

-- 3. Padrón de Usuarios 
CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    id_rol INT NOT NULL DEFAULT 2,
    id_comunidad INT NOT NULL DEFAULT 1,
    nombre_completo VARCHAR(120) NOT NULL,
    correo_usuario VARCHAR(100) NOT NULL UNIQUE,
    telefono VARCHAR(15) NULL,
    password_hash VARCHAR(255) NOT NULL,
    fecha_alta DATE DEFAULT (CURRENT_DATE),
    activo TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_usuario_rol FOREIGN KEY (id_rol) REFERENCES roles(id_rol),
    CONSTRAINT fk_usuario_comunidad FOREIGN KEY (id_comunidad) REFERENCES comunidades(id_comunidad)
);

-- Insertar el Administrador por defecto para pruebas
INSERT INTO usuarios (id_rol, id_comunidad, nombre_completo, correo_usuario, password_hash) 
VALUES (1, 1, 'Administrador del Comité', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'); -- El password es '123456'

-- 4. Tabla de Tarifas
CREATE TABLE IF NOT EXISTS tarifas_cuota_fija (
    id_tarifa INT AUTO_INCREMENT PRIMARY KEY,
    concepto_servicio VARCHAR(60) NOT NULL,
    cuota_fija_mensual DECIMAL(10,2) NOT NULL,
    vigencia_anio YEAR NOT NULL DEFAULT (YEAR(CURRENT_DATE)),
    estatus_tarifa ENUM('Activa', 'Inactiva') NOT NULL DEFAULT 'Activa'
);

INSERT INTO tarifas_cuota_fija (concepto_servicio, cuota_fija_mensual) 
VALUES ('Cuota Fija Mensual Toma Doméstica', 50.00);

-- 5. Contratos / Tomas
CREATE TABLE IF NOT EXISTS contratos_tomas (
    id_contrato INT AUTO_INCREMENT PRIMARY KEY,
    numero_cuenta VARCHAR(20) NOT NULL UNIQUE,
    id_usuario INT NOT NULL,
    id_tarifa INT NOT NULL DEFAULT 1,
    direccion_domicilio VARCHAR(150) NULL,
    estado_toma ENUM('Activa', 'Suspendida') NOT NULL DEFAULT 'Activa',
    fecha_registro DATE DEFAULT (CURRENT_DATE),
    CONSTRAINT fk_contrato_usuario FOREIGN KEY (id_usuario) REFERENCES usuarios(id_usuario),
    CONSTRAINT fk_contrato_tarifa FOREIGN KEY (id_tarifa) REFERENCES tarifas_cuota_fija(id_tarifa)
);

-- 6. Adeudos Mensuales
CREATE TABLE IF NOT EXISTS adeudos_mensuales (
    id_adeudo INT AUTO_INCREMENT PRIMARY KEY,
    id_contrato INT NOT NULL,
    periodo_mes VARCHAR(25) NOT NULL,
    meses_acumulados INT NOT NULL DEFAULT 1,
    cuota_fija_aplicada DECIMAL(10,2) NOT NULL,
    total_adeudado DECIMAL(10,2) NOT NULL,
    fecha_vencimiento DATE NULL,
    estado_adeudo ENUM('Debe', 'Al corriente', 'Por confirmar') NOT NULL DEFAULT 'Debe',
    CONSTRAINT fk_adeudo_contrato FOREIGN KEY (id_contrato) REFERENCES contratos_tomas(id_contrato)
);

-- 7. Registro de Pagos en Caja 
CREATE TABLE IF NOT EXISTS pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_adeudo INT NOT NULL,
    id_cajero_comite INT NOT NULL,
    fecha_pago DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    monto_pagado DECIMAL(10,2) NOT NULL,
    metodo_pago ENUM('Efectivo', 'Transferencia') NOT NULL DEFAULT 'Efectivo',
    estatus_caja ENUM('Confirmado', 'Cancelado') NOT NULL DEFAULT 'Confirmado',
    CONSTRAINT fk_pago_adeudo FOREIGN KEY (id_adeudo) REFERENCES adeudos_mensuales(id_adeudo),
    CONSTRAINT fk_pago_cajero FOREIGN KEY (id_cajero_comite) REFERENCES usuarios(id_usuario)
);

-- 8. Recibos Digitales para exportación a PDF
CREATE TABLE IF NOT EXISTS recibos_digitales (
    id_recibo INT AUTO_INCREMENT PRIMARY KEY,
    id_pago INT NOT NULL UNIQUE,
    folio_recibo VARCHAR(30) NOT NULL UNIQUE,
    fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    hash_verificacion VARCHAR(64) NULL,
    url_impresion VARCHAR(255) NULL,
    CONSTRAINT fk_recibo_pago FOREIGN KEY (id_pago) REFERENCES pagos(id_pago)
);