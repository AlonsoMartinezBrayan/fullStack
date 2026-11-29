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

    $idUsuario = (int) $_SESSION['user']['id'];

    // Catálogo de comunidades
    $comunidadesMap = [];
    foreach ($pdo->query("SELECT * FROM comunidades")->fetchAll() as $com) {
        $comunidadesMap[(int) $com['id_comunidad']] = $com['nombre_comunidad'] ?? $com['nombre'] ?? 'Ejido El Lobo y Anexas';
    }

    // Datos del usuario + su contrato y estado de adeudo
    $stmtPerfil = $pdo->prepare("
        SELECT
            u.id_usuario,
            u.id_rol,
            u.id_comunidad,
            u.nombre_completo,
            u.correo_usuario,
            u.telefono,
            c.id_contrato,
            c.numero_cuenta,
            c.direccion_domicilio,
            c.estado_toma,
            a.id_adeudo,
            COALESCE(a.periodo_mes, 'Sin periodo') AS periodo_mes,
            COALESCE(a.meses_acumulados, 0) AS meses_acumulados,
            COALESCE(a.cuota_fija_aplicada, 50.00) AS cuota_fija_aplicada,
            COALESCE(a.total_adeudado, 0.00) AS total_adeudado,
            COALESCE(a.estado_adeudo, 'Al corriente') AS estado_adeudo,
            COALESCE((
                SELECT SUM(p3.monto_pagado)
                FROM pagos p3
                WHERE p3.id_adeudo = a.id_adeudo
            ), 0.00) AS total_abonado
        FROM usuarios u
        LEFT JOIN contratos_tomas c ON c.id_usuario = u.id_usuario
        LEFT JOIN adeudos_mensuales a ON a.id_contrato = c.id_contrato
        WHERE u.id_usuario = :id
        LIMIT 1
    ");
    $stmtPerfil->execute([':id' => $idUsuario]);
    $perfil = $stmtPerfil->fetch();

    if (!$perfil) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Usuario no encontrado']);
        exit;
    }

    $comunidadNombre = $comunidadesMap[(int) ($perfil['id_comunidad'] ?? 1)] ?? 'Ejido El Lobo y Anexas';
    $deuda = (float) ($perfil['total_adeudado'] ?? 0);
    $totalAbonado = (float) ($perfil['total_abonado'] ?? 0);
    $esAbonoParcial = ($perfil['estado_adeudo'] !== 'Al corriente' && $deuda > 0 && $totalAbonado > 0);

    // Consumo IoT del mes actual (si ya existen las tablas de medidores)
    $consumoInfo = [
        'litros_acumulados' => 0.0,
        'limite_litros_mes' => 10000.0,
        'tarifa_por_mil_litros' => 5.0,
        'porcentaje' => 0.0,
        'litros_excedente' => 0.0,
        'cargo_extra_total' => 0.0,
        'estado_consumo' => 'Normal',
        'ultima_lectura' => 'Sin lecturas registradas'
    ];

    $tieneMedidores = (bool) $pdo->query("SHOW TABLES LIKE 'lecturas_consumo'")->fetchColumn();
    if ($tieneMedidores && !empty($perfil['id_contrato'])) {
        $cfg = $pdo->query("SELECT limite_litros_mes, tarifa_por_mil_litros FROM config_medidores WHERE id_config = 1")->fetch();
        $limiteMes = (float) ($cfg['limite_litros_mes'] ?? 10000.0);
        $tarifaMil = (float) ($cfg['tarifa_por_mil_litros'] ?? 5.0);

        $stmtLec = $pdo->prepare("
            SELECT litros_acumulados, litros_excedente, cargo_extra_total,
                   DATE_FORMAT(ultima_lectura, '%d/%m/%Y %H:%i') AS ultima_lectura
            FROM lecturas_consumo
            WHERE id_contrato = :id_contrato AND periodo_ym = :periodo
            LIMIT 1
        ");
        $stmtLec->execute([
            ':id_contrato' => (int) $perfil['id_contrato'],
            ':periodo' => date('Y-m')
        ]);
        $lec = $stmtLec->fetch();

        $litros = $lec ? (float) $lec['litros_acumulados'] : 0.0;
        $excedente = max(0.0, $litros - $limiteMes);
        $cargoExtra = $lec ? (float) $lec['cargo_extra_total'] : 0.0;
        $pct = $limiteMes > 0 ? round(($litros / $limiteMes) * 100, 1) : 0.0;

        $estadoConsumo = 'Normal';
        if ($litros > $limiteMes) {
            $estadoConsumo = 'Excedido';
        } elseif ($pct >= 80.0) {
            $estadoConsumo = 'Cerca del límite';
        }

        $consumoInfo = [
            'litros_acumulados' => round($litros, 2),
            'limite_litros_mes' => $limiteMes,
            'tarifa_por_mil_litros' => $tarifaMil,
            'porcentaje' => $pct,
            'litros_excedente' => round($excedente, 2),
            'cargo_extra_total' => round($cargoExtra, 2),
            'estado_consumo' => $estadoConsumo,
            'ultima_lectura' => $lec && $lec['ultima_lectura'] ? $lec['ultima_lectura'] : 'Sin lecturas registradas'
        ];
    }

    // Verificar columnas opcionales en pagos
    $colConcepto = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'concepto_pago'")->fetch();
    $selectConcepto = $colConcepto
        ? "COALESCE(p.concepto_pago, 'Pago de servicio de agua') AS concepto_pago"
        : "'Pago de servicio de agua' AS concepto_pago";

    $pagos = [];
    $totalPagadoHistorico = 0.0;

    if (!empty($perfil['id_contrato'])) {
        $stmtPagos = $pdo->prepare("
            SELECT
                r.id_recibo,
                r.folio_recibo,
                DATE_FORMAT(r.fecha_emision, '%d/%m/%Y %H:%i') AS fecha_emision,
                p.id_pago,
                p.monto_pagado,
                p.metodo_pago,
                {$selectConcepto},
                DATE_FORMAT(p.fecha_pago, '%d/%m/%Y') AS fecha_pago,
                DATE_FORMAT(p.fecha_pago, '%H:%i') AS hora_pago,
                MONTH(p.fecha_pago) AS mes_pago,
                YEAR(p.fecha_pago) AS anio_pago,
                COALESCE(uc.nombre_completo, 'Administrador del Comité') AS cajero_nombre
            FROM pagos p
            INNER JOIN adeudos_mensuales a ON p.id_adeudo = a.id_adeudo
            LEFT JOIN recibos r ON r.id_pago = p.id_pago
            LEFT JOIN usuarios uc ON p.id_cajero_comite = uc.id_usuario
            WHERE a.id_contrato = :id_contrato
            ORDER BY p.id_pago DESC
        ");
        $stmtPagos->execute([':id_contrato' => (int) $perfil['id_contrato']]);

        foreach ($stmtPagos->fetchAll() as $row) {
            $monto = (float) ($row['monto_pagado'] ?? 0);
            $totalPagadoHistorico += $monto;

            $pagos[] = [
                'id_pago' => (int) $row['id_pago'],
                'id_recibo' => (int) ($row['id_recibo'] ?? 0),
                'folio_recibo' => $row['folio_recibo'] ?: ('REC-' . $row['id_pago']),
                'fecha_pago' => $row['fecha_pago'],
                'hora_pago' => $row['hora_pago'],
                'mes_pago' => (int) ($row['mes_pago'] ?? date('n')),
                'anio_pago' => (int) ($row['anio_pago'] ?? date('Y')),
                'fecha_emision' => $row['fecha_emision'] ?: ($row['fecha_pago'] . ' ' . $row['hora_pago']),
                'monto_pagado' => $monto,
                'metodo_pago' => $row['metodo_pago'] ?: 'Efectivo',
                'concepto_pago' => $row['concepto_pago'] ?: 'Pago de servicio de agua',
                'cajero_nombre' => $row['cajero_nombre'],
                'nombre_completo' => $perfil['nombre_completo'],
                'numero_cuenta' => $perfil['numero_cuenta'] ?: 'Sin asignar',
                'comunidad' => $comunidadNombre,
                'telefono' => $perfil['telefono'] ?: 'Sin teléfono',
                'direccion_domicilio' => $perfil['direccion_domicilio'] ?: 'Domicilio conocido',
                'saldo_actual_cuenta' => $deuda
            ];
        }
    }

    echo json_encode([
        'ok' => true,
        'perfil' => [
            'id_usuario' => (int) $perfil['id_usuario'],
            'id_rol' => (int) $perfil['id_rol'],
            'nombre_completo' => $perfil['nombre_completo'],
            'correo_usuario' => $perfil['correo_usuario'],
            'telefono' => $perfil['telefono'] ?: 'Sin teléfono',
            'comunidad' => $comunidadNombre,
            'numero_cuenta' => $perfil['numero_cuenta'] ?: 'Sin toma asignada',
            'direccion_domicilio' => $perfil['direccion_domicilio'] ?: 'Domicilio conocido',
            'estado_toma' => $perfil['estado_toma'] ?: 'Activa',
            'periodo_mes' => $perfil['periodo_mes'],
            'meses_acumulados' => (int) ($perfil['meses_acumulados'] ?? 0),
            'cuota_fija_aplicada' => (float) ($perfil['cuota_fija_aplicada'] ?? 50),
            'total_adeudado' => $deuda,
            'total_abonado' => $totalAbonado,
            'es_abono_parcial' => $esAbonoParcial,
            'estado_adeudo' => ($perfil['estado_adeudo'] === 'Al corriente' || $deuda <= 0)
                ? 'Al corriente'
                : ($esAbonoParcial ? 'Abono parcial' : 'Debe'),
            'total_pagos' => count($pagos),
            'total_pagado_historico' => round($totalPagadoHistorico, 2)
        ],
        'consumo' => $consumoInfo,
        'pagos' => $pagos
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al consultar tu cuenta: ' . $e->getMessage()]);
}
