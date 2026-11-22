SET NAMES utf8mb4;
USE appdb;

-- Más espacio para listar los meses restantes y guardar qué se pagó en cada recibo
ALTER TABLE adeudos_mensuales MODIFY periodo_mes VARCHAR(150) NOT NULL;
ALTER TABLE pagos ADD COLUMN concepto_pago VARCHAR(150) NOT NULL DEFAULT 'Pago de servicio' AFTER metodo_pago;
ALTER TABLE pagos ADD COLUMN meses_pagados INT NOT NULL DEFAULT 1 AFTER concepto_pago;