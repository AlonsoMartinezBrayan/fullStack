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


    // Mapa de comunidades
    $comunidadesMap = [];
    foreach ($pdo->query("SELECT * FROM comunidades")->fetchAll() as $com) {
        $comunidadesMap[$com['id_comunidad']] = $com['nombre_comunidad'] ?? $com['nombre'] ?? 'Ejido El Lobo y Anexas';
    }


    // Verificar si existe la tabla de lecturas IoT para mostrar excesos en Adeudos
    $tieneMedidores = (bool) $pdo->query("SHOW TABLES LIKE 'lecturas_consumo'")->fetchColumn();
    $periodoActual = date('Y-m');
    $consumosMap = [];
    if ($tieneMedidores) {
        $stmtCons = $pdo->prepare("
            SELECT id_contrato, litros_acumulados, limite_aplicado, litros_excedente, cargo_extra_total
            FROM lecturas_consumo
            WHERE periodo_ym = :periodo
        ");
        $stmtCons->execute([':periodo' => $periodoActual]);
        foreach ($stmtCons->fetchAll() as $cRow) {
            $consumosMap[(int) $cRow['id_contrato']] = $cRow;
        }
    }


    $sql = "
        SELECT 
            c.id_contrato,
            c.numero_cuenta,
            c.direccion_domicilio,
            c.estado_toma,
            u.id_usuario,
            u.id_comunidad,
            u.nombre_completo,
            u.telefono,
            a.id_adeudo,
            COALESCE(a.periodo_mes, 'Sin periodo') AS periodo_mes,
            COALESCE(a.meses_acumulados, 0) AS meses_acumulados,
            COALESCE(a.cuota_fija_aplicada, 50.00) AS cuota_fija_aplicada,
            COALESCE(a.total_adeudado, 0.00) AS total_adeudado,
            COALESCE(a.estado_adeudo, 'Al corriente') AS estado_adeudo,
            (
                SELECT DATE_FORMAT(MAX(p.fecha_pago), '%d/%m/%Y')
                FROM pagos p
                INNER JOIN adeudos_mensuales a2 ON p.id_adeudo = a2.id_adeudo
                WHERE a2.id_contrato = c.id_contrato
            ) AS ultimo_pago,
            COALESCE((
                SELECT SUM(p3.monto_pagado)
                FROM pagos p3
                WHERE p3.id_adeudo = a.id_adeudo
            ), 0.00) AS total_abonado
        FROM contratos_tomas c
        INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
        LEFT JOIN adeudos_mensuales a ON a.id_contrato = c.id_contrato
        ORDER BY c.numero_cuenta ASC
    ";


    $padron = $pdo->query($sql)->fetchAll();


    $totalTomas = count($padron);
    $alCorriente = 0;
    $conAdeudo = 0;
    $abonosParciales = 0;
    $montoPendiente = 0.0;


    foreach ($padron as &$fila) {
        $idCont = (int) $fila['id_contrato'];
        $fila['comunidad'] = $comunidadesMap[$fila['id_comunidad']] ?? 'Ejido El Lobo y Anexas';
        $fila['ultimo_pago'] = $fila['ultimo_pago'] ?: 'Sin pagos';
        $fila['total_abonado'] = (float) ($fila['total_abonado'] ?? 0);


        $cons = $consumosMap[$idCont] ?? null;
        $fila['litros_acumulados'] = $cons ? (float) $cons['litros_acumulados'] : 0.0;
        $fila['litros_excedente'] = $cons ? (float) $cons['litros_excedente'] : 0.0;
        $fila['cargo_extra_consumo'] = $cons ? (float) $cons['cargo_extra_total'] : 0.0;


        $deuda = (float) ($fila['total_adeudado'] ?? 0);
        $esAbonoParcial = ($fila['estado_adeudo'] !== 'Al corriente' && $deuda > 0 && $fila['total_abonado'] > 0);
        $fila['es_abono_parcial'] = $esAbonoParcial;


        if ($fila['estado_adeudo'] === 'Al corriente' || $deuda <= 0) {
            $alCorriente++;
        } else {
            $conAdeudo++;
            $montoPendiente += $deuda;
            if ($esAbonoParcial) {
                $abonosParciales++;
            }
        }
    }
    unset($fila);


    // Métricas de pagos y recibos del mes actual
    $stmtMes = $pdo->query("
        SELECT 
            COALESCE(SUM(monto_pagado), 0) AS pagos_mes,
            COUNT(*) AS recibos_mes
        FROM pagos
        WHERE MONTH(fecha_pago) = MONTH(CURRENT_DATE())
          AND YEAR(fecha_pago) = YEAR(CURRENT_DATE())
    ");
    $mes = $stmtMes->fetch();


    echo json_encode([
        'ok' => true,
        'usuario' => $_SESSION['user'],
        'resumen' => [
            'total_tomas' => $totalTomas,
            'al_corriente' => $alCorriente,
            'con_adeudo' => $conAdeudo,
            'abonos_parciales' => $abonosParciales,
            'monto_pendiente' => $montoPendiente,
            'pagos_mes' => (float) ($mes['pagos_mes'] ?? 0),
            'recibos_mes' => (int) ($mes['recibos_mes'] ?? 0)
        ],
        'padron' => $padron
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al consultar el padrón: ' . $e->getMessage()]);
}