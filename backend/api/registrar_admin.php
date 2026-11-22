<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido']);
    exit;
}

// Clave secreta de autorización del Comité de Agua (cámbiala cuando gustes)
const CODIGO_AUTORIZACION_COMITE = 'UNIKA-2026';

$data = json_decode(file_get_contents('php://input'), true);
$nombre = trim((string) ($data['nombre_completo'] ?? $data['nombre'] ?? ''));
$comunidadTexto = trim((string) ($data['comunidad'] ?? 'Ejido El Lobo y Anexas'));
$correo = trim((string) ($data['correo_usuario'] ?? $data['correo'] ?? ''));
$password = (string) ($data['password'] ?? '');
$codigo = trim((string) ($data['codigo_autorizacion'] ?? ''));

if ($nombre === '' || $correo === '' || $password === '' || $codigo === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Completa todos los campos obligatorios']);
    exit;
}

// Verificación estricta del código de autorización en el servidor
if (!hash_equals(CODIGO_AUTORIZACION_COMITE, $codigo)) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'message' => 'Código de autorización incorrecto. Solo personal autorizado del Comité puede crear cuentas de administrador.'
    ]);
    exit;
}

if (strlen($password) < 4) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'La contraseña debe tener al menos 4 caracteres']);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=db;dbname=appdb;charset=utf8mb4",
        "appuser",
        "appsecret",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    // Verificar si el usuario o correo ya existe
    $stmtDup = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE correo_usuario = :correo LIMIT 1");
    $stmtDup->execute([':correo' => $correo]);
    if ($stmtDup->fetch()) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => 'Ese correo o usuario ya está registrado']);
        exit;
    }

    // Buscar o crear comunidad de manera segura según el esquema actual
    $idComunidad = 1;
    $comunidades = $pdo->query("SELECT * FROM comunidades ORDER BY id_comunidad ASC")->fetchAll();
    $encontrada = false;

    if ($comunidadTexto !== '') {
        foreach ($comunidades as $com) {
            $nombreCom = trim((string) ($com['nombre_comunidad'] ?? $com['nombre'] ?? ''));
            if ($nombreCom !== '' && mb_strtolower($nombreCom, 'UTF-8') === mb_strtolower($comunidadTexto, 'UTF-8')) {
                $idComunidad = (int) $com['id_comunidad'];
                $encontrada = true;
                break;
            }
        }

        if (!$encontrada) {
            $cols = $pdo->query("SHOW COLUMNS FROM comunidades")->fetchAll();
            $colNombre = null;
            foreach ($cols as $c) {
                if (in_array($c['Field'], ['nombre_comunidad', 'nombre'], true)) {
                    $colNombre = $c['Field'];
                    break;
                }
            }
            if ($colNombre !== null) {
                try {
                    $stmtNewCom = $pdo->prepare("INSERT INTO comunidades (`{$colNombre}`) VALUES (:nom)");
                    $stmtNewCom->execute([':nom' => $comunidadTexto]);
                    $idComunidad = (int) $pdo->lastInsertId();
                } catch (PDOException $e) {
                    $idComunidad = isset($comunidades[0]['id_comunidad']) ? (int) $comunidades[0]['id_comunidad'] : 1;
                }
            }
        }
    }

    $passwordHash = password_hash($password, PASSWORD_BCRYPT);

    $stmtIns = $pdo->prepare("
        INSERT INTO usuarios (id_rol, id_comunidad, nombre_completo, correo_usuario, password_hash)
        VALUES (1, :id_comunidad, :nombre, :correo, :hash)
    ");
    $stmtIns->execute([
        ':id_comunidad' => $idComunidad,
        ':nombre' => $nombre,
        ':correo' => $correo,
        ':hash' => $passwordHash
    ]);

    echo json_encode([
        'ok' => true,
        'message' => 'Cuenta de administrador autorizada y creada correctamente. Ya puedes iniciar sesión.'
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al crear la cuenta: ' . $e->getMessage()]);
}