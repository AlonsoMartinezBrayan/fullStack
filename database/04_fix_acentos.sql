SET NAMES utf8mb4;
USE appdb;

UPDATE usuarios SET nombre_completo = 'Administrador del Comité' WHERE correo_usuario = 'admin';
UPDATE usuarios SET nombre_completo = 'María Guadalupe Hernández' WHERE correo_usuario = 'maria.hernandez@ejido.local';
UPDATE usuarios SET nombre_completo = 'Juan Carlos Martínez López' WHERE correo_usuario = 'juan.martinez@ejido.local';
UPDATE usuarios SET nombre_completo = 'Rosa Elena Ramírez Cruz' WHERE correo_usuario = 'rosa.ramirez@ejido.local';
UPDATE contratos_tomas SET direccion_domicilio = 'Calle Juárez #45, Ejido El Lobo' WHERE numero_cuenta = 'TOMA-002';