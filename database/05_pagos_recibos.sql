SET NAMES utf8mb4;
USE appdb;

-- Permitir los estados del maquetado: Debe, Al corriente, Por confirmar
ALTER TABLE adeudos_mensuales MODIFY estado_adeudo VARCHAR(30) NOT NULL DEFAULT 'Debe';

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS recibos_digitales;
DROP TABLE IF EXISTS recibos;
DROP TABLE IF EXISTS pagos;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_adeudo INT NOT NULL,
    id_cajero_comite INT NOT NULL,
    monto_pagado DECIMAL(10,2) NOT NULL,
    metodo_pago VARCHAR(30) NOT NULL DEFAULT 'Efectivo',
    fecha_pago DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_adeudo) REFERENCES adeudos_mensuales(id_adeudo),
    FOREIGN KEY (id_cajero_comite) REFERENCES usuarios(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE recibos (
    id_recibo INT AUTO_INCREMENT PRIMARY KEY,
    id_pago INT NOT NULL,
    folio_recibo VARCHAR(30) NOT NULL UNIQUE,
    fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_pago) REFERENCES pagos(id_pago)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;