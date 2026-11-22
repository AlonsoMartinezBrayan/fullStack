USE appdb;

-- Ampliar el tamaño permitido para el texto del periodo
ALTER TABLE adeudos_mensuales MODIFY periodo_mes VARCHAR(50) NOT NULL;

-- 3 habitantes de ejemplo
INSERT IGNORE INTO usuarios (id_rol, id_comunidad, nombre_completo, correo_usuario, telefono, password_hash) VALUES
(2, 1, 'María Guadalupe Hernández', 'maria.hernandez@ejido.local', '4811023344', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2, 1, 'Juan Carlos Martínez López', 'juan.martinez@ejido.local', '4811056677', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'),
(2, 1, 'Rosa Elena Ramírez Cruz', 'rosa.ramirez@ejido.local', '4811089900', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- Sus contratos/tomas de agua
INSERT IGNORE INTO contratos_tomas (numero_cuenta, id_usuario, id_tarifa, direccion_domicilio, estado_toma) VALUES
('TOMA-001', (SELECT id_usuario FROM usuarios WHERE correo_usuario = 'maria.hernandez@ejido.local'), 1, 'Calle Hidalgo #12, Ejido El Lobo', 'Activa'),
('TOMA-002', (SELECT id_usuario FROM usuarios WHERE correo_usuario = 'juan.martinez@ejido.local'), 1, 'Calle Juárez #45, Ejido El Lobo', 'Activa'),
('TOMA-003', (SELECT id_usuario FROM usuarios WHERE correo_usuario = 'rosa.ramirez@ejido.local'), 1, 'Av. Principal #8, Ejido El Lobo', 'Activa');

-- Limpiar adeudos previos de prueba e insertar los 3 registros
DELETE FROM adeudos_mensuales;

INSERT INTO adeudos_mensuales (id_contrato, periodo_mes, meses_acumulados, cuota_fija_aplicada, total_adeudado, fecha_vencimiento, estado_adeudo) VALUES
((SELECT id_contrato FROM contratos_tomas WHERE numero_cuenta = 'TOMA-001'), 'Noviembre 2026', 0, 50.00, 0.00, '2026-11-30', 'Al corriente'),
((SELECT id_contrato FROM contratos_tomas WHERE numero_cuenta = 'TOMA-002'), 'Octubre - Noviembre 2026', 2, 50.00, 100.00, '2026-11-30', 'Debe'),
((SELECT id_contrato FROM contratos_tomas WHERE numero_cuenta = 'TOMA-003'), 'Septiembre - Noviembre 2026', 3, 50.00, 150.00, '2026-11-30', 'Debe');