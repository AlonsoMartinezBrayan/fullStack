<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$correo = trim((string) ($data['correo'] ?? $data['usuario'] ?? $data['correo_usuario'] ?? ''));
$password = (string) ($data['password'] ?? '');
$tipoAcceso = strtolower(trim((string) ($data['tipo_acceso'] ?? '')));

if ($correo === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Ingresa tu usuario y contraseña']);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=db;dbname=appdb;charset=utf8mb4",
        "appuser",
        "appsecret",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $stmt = $pdo->prepare("
        SELECT id_usuario, id_rol, id_comunidad, nombre_completo, correo_usuario, password_hash
        FROM usuarios
        WHERE correo_usuario = :correo
        LIMIT 1
    ");
    $stmt->execute([':correo' => $correo]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Usuario o contraseña incorrectos']);
        exit;
    }

    $idRol = (int) ($user['id_rol'] ?? 2);

    // Validar que el rol corresponda al portal seleccionado
    if ($tipoAcceso === 'admin' && $idRol !== 1) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'message' => 'Esta cuenta corresponde a un habitante. Selecciona "Soy Usuario / Habitante" para ingresar.'
        ]);
        exit;
    }

    if ($tipoAcceso === 'usuario' && $idRol === 1) {
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'message' => 'Esta cuenta es de Administrador. Selecciona "Soy Administrador" para ingresar.'
        ]);
        exit;
    }

    $sessionUser = [
        'id' => (int) $user['id_usuario'],
        'id_rol' => $idRol,
        'rol' => $idRol === 1 ? 'admin' : 'habitante',
        'id_comunidad' => (int) ($user['id_comunidad'] ?? 1),
        'nombre' => $user['nombre_completo'],
        'correo' => $user['correo_usuario']
    ];

    $_SESSION['user'] = $sessionUser;

    echo json_encode([
        'ok' => true,
        'message' => 'Inicio de sesión exitoso',
        'user' => $sessionUser
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error de conexión con la base de datos']);
}