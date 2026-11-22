-- =========================================================
-- UNIKA - Bloque 5: Medidores Automáticos / Telemetría IoT
-- Límite base por defecto: 10,000 litros/mes
-- Tarifa de excedente por defecto: $5.00 MXN por cada 1,000 litros extra
-- =========================================================

CREATE TABLE IF NOT EXISTS config_medidores (
    id_config INT PRIMARY KEY DEFAULT 1,
    limite_litros_mes DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
    tarifa_por_mil_litros DECIMAL(10,2) NOT NULL DEFAULT 5.00,
    actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO config_medidores (id_config, limite_litros_mes, tarifa_por_mil_litros)
VALUES (1, 10000.00, 5.00);

CREATE TABLE IF NOT EXISTS lecturas_consumo (
    id_lectura INT AUTO_INCREMENT PRIMARY KEY,
    id_contrato INT NOT NULL,
    periodo_ym VARCHAR(7) NOT NULL,
    litros_acumulados DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    limite_aplicado DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
    litros_excedente DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    cargo_extra_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    cargo_extra_aplicado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ultimo_origen VARCHAR(60) NOT NULL DEFAULT 'Simulador IoT',
    ultima_lectura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_contrato_periodo (id_contrato, periodo_ym),
    CONSTRAINT fk_lecturas_contrato
        FOREIGN KEY (id_contrato) REFERENCES contratos_tomas(id_contrato)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS historial_telemetria (
    id_evento INT AUTO_INCREMENT PRIMARY KEY,
    id_contrato INT NOT NULL,
    litros_reportados DECIMAL(10,2) NOT NULL,
    origen VARCHAR(60) NOT NULL DEFAULT 'Simulador IoT',
    fecha_evento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_telemetria_fecha (fecha_evento),
    CONSTRAINT fk_telemetria_contrato
        FOREIGN KEY (id_contrato) REFERENCES contratos_tomas(id_contrato)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;