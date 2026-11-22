<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido']);
    exit;
}

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesión no iniciada']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

$nombre = trim((string) ($data['nombre_completo'] ?? ''));
$correo = trim((string) ($data['correo_usuario'] ?? ''));
$telefono = trim((string) ($data['telefono'] ?? ''));
$direccion = trim((string) ($data['direccion_domicilio'] ?? ''));
$idComunidad = (int) ($data['id_comunidad'] ?? 1);
$password = (string) ($data['password'] ?? '');
$mesesInicial = max(0, min(12, (int) ($data['meses_adeudo_inicial'] ?? 0)));

if ($nombre === '' || $correo === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Nombre, correo/usuario y contraseña son obligatorios']);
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

    // Verificar que el correo/usuario no exista
    $stmtDup = $pdo->prepare("SELECT id_usuario FROM usuarios WHERE correo_usuario = :correo LIMIT 1");
    $stmtDup->execute([':correo' => $correo]);
    if ($stmtDup->fetch()) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'message' => 'Ese correo o usuario ya está registrado']);
        exit;
    }

// Obtener tarifa base activa (detecta el nombre real de la tabla)
    $idTarifa = 1;
    $cuota = 50.00;
    $tablaTarifa = $pdo->query("SHOW TABLES LIKE '%tarifa%'")->fetchColumn();
    if ($tablaTarifa) {
        $tarifa = $pdo->query("SELECT * FROM `{$tablaTarifa}` LIMIT 1")->fetch();
        if ($tarifa) {
            $idTarifa = (int) ($tarifa['id_tarifa'] ?? 1);
            $cuotaDetectada = (float) ($tarifa['cuota_mensual'] ?? $tarifa['cuota_fija'] ?? $tarifa['monto_mensual'] ?? $tarifa['monto'] ?? $tarifa['precio'] ?? 50.00);
            if ($cuotaDetectada > 0) {
                $cuota = $cuotaDetectada;
            }
        }
    }

    // Obtener nombre de la comunidad para dirección por defecto si viene vacía
    $stmtCom = $pdo->prepare("SELECT * FROM comunidades WHERE id_comunidad = :id LIMIT 1");
    $stmtCom->execute([':id' => $idComunidad]);
    $comRow = $stmtCom->fetch();
    $nombreComunidad = $comRow['nombre_comunidad'] ?? $comRow['nombre'] ?? 'Ejido El Lobo y Anexas';

    if ($direccion === '') {
        $direccion = 'Domicilio conocido, ' . $nombreComunidad;
    }

    $pdo->beginTransaction();

    // 1. Insertar usuario con rol habitante (id_rol = 2) y contraseña cifrada
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
    $stmtUser = $pdo->prepare("
        INSERT INTO usuarios (id_rol, id_comunidad, nombre_completo, correo_usuario, telefono, password_hash)
        VALUES (2, :id_comunidad, :nombre, :correo, :telefono, :hash)
    ");
    $stmtUser->execute([
        ':id_comunidad' => $idComunidad,
        ':nombre' => $nombre,
        ':correo' => $correo,
        ':telefono' => $telefono !== '' ? $telefono : null,
        ':hash' => $passwordHash
    ]);
    $idUsuario = (int) $pdo->lastInsertId();

    // 2. Generar número de cuenta único (TOMA-XXX)
    $nextNum = ((int) $pdo->query("SELECT COALESCE(MAX(id_contrato), 0) FROM contratos_tomas")->fetchColumn()) + 1;
    do {
        $numeroCuenta = 'TOMA-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
        $chk = $pdo->prepare("SELECT 1 FROM contratos_tomas WHERE numero_cuenta = :num LIMIT 1");
        $chk->execute([':num' => $numeroCuenta]);
        $existe = (bool) $chk->fetchColumn();
        if ($existe) {
            $nextNum++;
        }
    } while ($existe);

    // 3. Crear contrato / toma de agua
    $stmtContrato = $pdo->prepare("
        INSERT INTO contratos_tomas (numero_cuenta, id_usuario, id_tarifa, direccion_domicilio, estado_toma)
        VALUES (:cuenta, :id_usuario, :id_tarifa, :direccion, 'Activa')
    ");
    $stmtContrato->execute([
        ':cuenta' => $numeroCuenta,
        ':id_usuario' => $idUsuario,
        ':id_tarifa' => $idTarifa,
        ':direccion' => $direccion
    ]);
    $idContrato = (int) $pdo->lastInsertId();

    // 4. Crear registro inicial en adeudos_mensuales
    $mesesEs = [
        1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
        5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
        9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
    ];
    $anioActual = (int) date('Y');
    $mesActualNum = (int) date('n');

    if ($mesesInicial === 0) {
        $periodoMes = $mesesEs[$mesActualNum] . ' ' . $anioActual;
        $totalAdeudado = 0.00;
        $estadoAdeudo = 'Al corriente';
    } else {
        $listaMeses = [];
        for ($i = $mesesInicial - 1; $i >= 0; $i--) {
            $totalIdx = ($anioActual * 12 + ($mesActualNum - 1)) - $i;
            $y = intdiv($totalIdx, 12);
            $m = ($totalIdx % 12) + 1;
            $listaMeses[] = $mesesEs[$m] . ' ' . $y;
        }
        $periodoMes = implode(', ', $listaMeses);
        $totalAdeudado = round($mesesInicial * $cuota, 2);
        $estadoAdeudo = 'Debe';
    }

    $stmtAdeudo = $pdo->prepare("
        INSERT INTO adeudos_mensuales (id_contrato, periodo_mes, meses_acumulados, cuota_fija_aplicada, total_adeudado, fecha_vencimiento, estado_adeudo)
        VALUES (:id_contrato, :periodo, :meses, :cuota, :total, :vencimiento, :estado)
    ");
    $stmtAdeudo->execute([
        ':id_contrato' => $idContrato,
        ':periodo' => $periodoMes,
        ':meses' => $mesesInicial,
        ':cuota' => $cuota,
        ':total' => $totalAdeudado,
        ':vencimiento' => date('Y-m-t'),
        ':estado' => $estadoAdeudo
    ]);

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'message' => 'Cliente registrado correctamente',
        'numero_cuenta' => $numeroCuenta,
        'id_usuario' => $idUsuario,
        'id_contrato' => $idContrato
    ]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al registrar cliente: ' . $e->getMessage()]);
}