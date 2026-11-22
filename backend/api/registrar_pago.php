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
$idAdeudo = (int) ($data['id_adeudo'] ?? 0);
$montoPagado = round((float) ($data['monto_pagado'] ?? 0), 2);
$mesesPagados = (int) ($data['meses_pagados'] ?? 0);
$conceptoPago = trim((string) ($data['concepto_pago'] ?? 'Pago de servicio'));
$periodoRestante = trim((string) ($data['periodo_restante'] ?? ''));
$metodoPago = trim((string) ($data['metodo_pago'] ?? 'Efectivo'));

if ($idAdeudo <= 0 || $montoPagado <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'message' => 'Datos de cobro inválidos']);
    exit;
}

try {
    $pdo = new PDO(
        "mysql:host=db;dbname=appdb;charset=utf8mb4",
        "appuser",
        "appsecret",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_adeudo, periodo_mes, meses_acumulados, cuota_fija_aplicada, total_adeudado, estado_adeudo
        FROM adeudos_mensuales
        WHERE id_adeudo = :id
        FOR UPDATE
    ");
    $stmt->execute([':id' => $idAdeudo]);
    $adeudo = $stmt->fetch();

    if (!$adeudo) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'No se encontró el adeudo']);
        exit;
    }

    $totalActual = round((float) $adeudo['total_adeudado'], 2);

    if ($adeudo['estado_adeudo'] === 'Al corriente' || $totalActual <= 0) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Esta cuenta ya está al corriente']);
        exit;
    }

    if ($montoPagado > ($totalActual + 0.01)) {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'El abono no puede ser mayor al total adeudado']);
        exit;
    }

    if ($montoPagado > $totalActual) {
        $montoPagado = $totalActual;
    }

    $idCajero = (int) $_SESSION['user']['id'];

    // 1. Insertar el pago o abono en caja
    $stmtPago = $pdo->prepare("
        INSERT INTO pagos (id_adeudo, id_cajero_comite, monto_pagado, metodo_pago, concepto_pago, meses_pagados)
        VALUES (:id_adeudo, :id_cajero, :monto, :metodo, :concepto, :meses)
    ");
    $stmtPago->execute([
        ':id_adeudo' => $idAdeudo,
        ':id_cajero' => $idCajero,
        ':monto' => $montoPagado,
        ':metodo' => $metodoPago,
        ':concepto' => $conceptoPago !== '' ? $conceptoPago : 'Pago de servicio',
        ':meses' => max(0, $mesesPagados)
    ]);
    $idPago = (int) $pdo->lastInsertId();

    // 2. Calcular saldo restante y actualizar adeudo
    $nuevoTotal = round($totalActual - $montoPagado, 2);

    if ($nuevoTotal <= 0.00) {
        $nuevoTotal = 0.00;
        $nuevosMeses = 0;
        $nuevoEstado = 'Al corriente';
        $nuevoPeriodo = 'Al corriente';
    } else {
        $cuota = (float) ($adeudo['cuota_fija_aplicada'] > 0 ? $adeudo['cuota_fija_aplicada'] : 50.00);
        if ($mesesPagados > 0) {
            $nuevosMeses = max(1, (int) $adeudo['meses_acumulados'] - $mesesPagados);
        } else {
            $nuevosMeses = max(1, (int) ceil($nuevoTotal / $cuota));
        }
        $nuevoEstado = 'Debe';
        $nuevoPeriodo = $periodoRestante !== '' ? $periodoRestante : $adeudo['periodo_mes'];
    }

    $stmtUpd = $pdo->prepare("
        UPDATE adeudos_mensuales
        SET periodo_mes = :periodo,
            meses_acumulados = :meses,
            total_adeudado = :total,
            estado_adeudo = :estado
        WHERE id_adeudo = :id
    ");
    $stmtUpd->execute([
        ':periodo' => $nuevoPeriodo,
        ':meses' => $nuevosMeses,
        ':total' => $nuevoTotal,
        ':estado' => $nuevoEstado,
        ':id' => $idAdeudo
    ]);

    // 3. Generar folio automático de recibo
    $folio = 'REC-' . date('Y') . '-' . str_pad((string) $idPago, 4, '0', STR_PAD_LEFT);
    $stmtRecibo = $pdo->prepare("INSERT INTO recibos (id_pago, folio_recibo) VALUES (:id_pago, :folio)");
    $stmtRecibo->execute([
        ':id_pago' => $idPago,
        ':folio' => $folio
    ]);

    $pdo->commit();

    echo json_encode([
        'ok' => true,
        'message' => 'Pago registrado correctamente',
        'folio' => $folio,
        'monto_pagado' => $montoPagado,
        'saldo_restante' => $nuevoTotal,
        'estado_adeudo' => $nuevoEstado
    ]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al registrar el pago: ' . $e->getMessage()]);
}