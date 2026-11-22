<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
session_start();

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesión no iniciada']);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=db;dbname=appdb;charset=utf8mb4",
        "appuser",
        "appsecret",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $sql = "
        SELECT 
            c.id_contrato,
            c.numero_cuenta,
            u.nombre_completo,
            u.telefono,
            c.direccion_domicilio,
            c.estado_toma,
            a.id_adeudo,
            COALESCE(a.periodo_mes, 'Sin periodo') AS periodo_mes,
            COALESCE(a.meses_acumulados, 0) AS meses_acumulados,
            COALESCE(a.total_adeudado, 0.00) AS total_adeudado,
            COALESCE(a.estado_adeudo, 'Al corriente') AS estado_adeudo
        FROM contratos_tomas c
        INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
        LEFT JOIN adeudos_mensuales a ON a.id_contrato = c.id_contrato
        ORDER BY c.numero_cuenta ASC
    ";

    $padron = $pdo->query($sql)->fetchAll();

    $totalTomas = count($padron);
    $alCorriente = 0;
    $conAdeudo = 0;
    $montoPendiente = 0.0;

    foreach ($padron as $fila) {
        if ($fila['estado_adeudo'] === 'Al corriente') {
            $alCorriente++;
        } else {
            $conAdeudo++;
            $montoPendiente += (float) $fila['total_adeudado'];
        }
    }

    echo json_encode([
        'ok' => true,
        'usuario' => $_SESSION['user'],
        'resumen' => [
            'total_tomas' => $totalTomas,
            'al_corriente' => $alCorriente,
            'con_adeudo' => $conAdeudo,
            'monto_pendiente' => $montoPendiente
        ],
        'padron' => $padron
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al consultar el padrón']);
}