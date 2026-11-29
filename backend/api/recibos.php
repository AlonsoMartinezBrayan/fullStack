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

    // Catálogo seguro de comunidades
    $comunidadesMap = [];
    foreach ($pdo->query("SELECT * FROM comunidades")->fetchAll() as $com) {
        $comunidadesMap[(int) $com['id_comunidad']] = $com['nombre_comunidad'] ?? $com['nombre'] ?? 'Ejido El Lobo y Anexas';
    }

    // Años disponibles en el historial + año actual
    $anioActual = (int) date('Y');
    $mesActualNum = (int) date('n');
    $aniosRows = $pdo->query("
        SELECT DISTINCT YEAR(p.fecha_pago) AS anio
        FROM recibos r
        INNER JOIN pagos p ON r.id_pago = p.id_pago
        WHERE p.fecha_pago IS NOT NULL
        ORDER BY anio DESC
    ")->fetchAll();

    $aniosDisponibles = [];
    foreach ($aniosRows as $ar) {
        $y = (int) ($ar['anio'] ?? 0);
        if ($y > 0) {
            $aniosDisponibles[] = $y;
        }
    }
    if (!in_array($anioActual, $aniosDisponibles, true)) {
        array_unshift($aniosDisponibles, $anioActual);
        rsort($aniosDisponibles);
    }

    // Total histórico general de recibos (para contexto en las tarjetas KPI)
    $totalHistorico = (int) $pdo->query("SELECT COUNT(*) FROM recibos")->fetchColumn();

    // Resolver parámetros de filtro mes / anio
    $mesParam = strtolower(trim((string) ($_GET['mes'] ?? 'auto')));
    $anioParam = strtolower(trim((string) ($_GET['anio'] ?? 'auto')));

    $mesFiltrado = 'todos';
    $anioFiltrado = 'todos';

    if ($mesParam === 'auto' && $anioParam === 'auto') {
        // Primero revisamos si el mes y año actuales ya tienen recibos
        $stmtHayActual = $pdo->prepare("
            SELECT COUNT(*)
            FROM recibos r
            INNER JOIN pagos p ON r.id_pago = p.id_pago
            WHERE MONTH(p.fecha_pago) = :mes AND YEAR(p.fecha_pago) = :anio
        ");
        $stmtHayActual->execute([':mes' => $mesActualNum, ':anio' => $anioActual]);

        if ((int) $stmtHayActual->fetchColumn() > 0) {
            $mesFiltrado = $mesActualNum;
            $anioFiltrado = $anioActual;
        } else {
            // Si aún no hay pagos en el mes en curso, mostramos automáticamente el último mes con registros
            $ultimoPeriodo = $pdo->query("
                SELECT MONTH(p.fecha_pago) AS mes, YEAR(p.fecha_pago) AS anio
                FROM recibos r
                INNER JOIN pagos p ON r.id_pago = p.id_pago
                WHERE p.fecha_pago IS NOT NULL
                ORDER BY p.fecha_pago DESC, r.id_recibo DESC
                LIMIT 1
            ")->fetch();

            if ($ultimoPeriodo) {
                $mesFiltrado = (int) $ultimoPeriodo['mes'];
                $anioFiltrado = (int) $ultimoPeriodo['anio'];
            } else {
                $mesFiltrado = $mesActualNum;
                $anioFiltrado = $anioActual;
            }
        }
    } else {
        if ($mesParam !== '' && $mesParam !== 'todos' && $mesParam !== 'all' && $mesParam !== 'auto') {
            $m = (int) $mesParam;
            if ($m >= 1 && $m <= 12) {
                $mesFiltrado = $m;
            }
        } elseif ($mesParam === 'auto') {
            $mesFiltrado = $mesActualNum;
        }

        if ($anioParam !== '' && $anioParam !== 'todos' && $anioParam !== 'all' && $anioParam !== 'auto') {
            $y = (int) $anioParam;
            if ($y >= 2000 && $y <= 2100) {
                $anioFiltrado = $y;
            }
        } elseif ($anioParam === 'auto') {
            $anioFiltrado = $anioActual;
        }
    }

    // Verificar columnas opcionales en pagos para máxima compatibilidad
    $colConcepto = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'concepto_pago'")->fetch();
    $selectConcepto = $colConcepto
        ? "COALESCE(p.concepto_pago, 'Pago de servicio de agua') AS concepto_pago"
        : "'Pago de servicio de agua' AS concepto_pago";

    $colMeses = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'meses_pagados'")->fetch();
    $selectMeses = $colMeses
        ? "COALESCE(p.meses_pagados, 1) AS meses_pagados"
        : "1 AS meses_pagados";

    // Construir filtro SQL dinámico para no saturar la consulta con todo el historial
    $whereClauses = [];
    $params = [];

    if (is_int($mesFiltrado)) {
        $whereClauses[] = "MONTH(p.fecha_pago) = :mes";
        $params[':mes'] = $mesFiltrado;
    }
    if (is_int($anioFiltrado)) {
        $whereClauses[] = "YEAR(p.fecha_pago) = :anio";
        $params[':anio'] = $anioFiltrado;
    }

    $whereSql = count($whereClauses) > 0 ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

    $sql = "
        SELECT
            r.id_recibo,
            r.folio_recibo,
            DATE_FORMAT(r.fecha_emision, '%d/%m/%Y %H:%i') AS fecha_emision,
            p.id_pago,
            p.monto_pagado,
            p.metodo_pago,
            {$selectConcepto},
            {$selectMeses},
            DATE_FORMAT(p.fecha_pago, '%d/%m/%Y') AS fecha_pago,
            DATE_FORMAT(p.fecha_pago, '%H:%i') AS hora_pago,
            DATE_FORMAT(p.fecha_pago, '%Y-%m') AS ym_pago,
            MONTH(p.fecha_pago) AS mes_pago,
            YEAR(p.fecha_pago) AS anio_pago,
            c.numero_cuenta,
            c.direccion_domicilio,
            u.id_comunidad,
            u.nombre_completo,
            u.telefono,
            u.correo_usuario,
            COALESCE(a.total_adeudado, 0.00) AS saldo_actual_cuenta,
            COALESCE(a.estado_adeudo, 'Al corriente') AS estado_actual_cuenta,
            COALESCE(uc.nombre_completo, 'Administrador del Comité') AS cajero_nombre
        FROM recibos r
        INNER JOIN pagos p ON r.id_pago = p.id_pago
        INNER JOIN adeudos_mensuales a ON p.id_adeudo = a.id_adeudo
        INNER JOIN contratos_tomas c ON a.id_contrato = c.id_contrato
        INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
        LEFT JOIN usuarios uc ON p.id_cajero_comite = uc.id_usuario
        {$whereSql}
        ORDER BY r.id_recibo DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $recibos = [];
    $comunidadesUsadas = [];
    $montoTotal = 0.0;
    $recibosMesActual = 0;
    $ymActual = date('Y-m');

    foreach ($rows as $row) {
        $idCom = (int) ($row['id_comunidad'] ?? 1);
        $comunidadesUsadas[$idCom] = true;
        $monto = (float) ($row['monto_pagado'] ?? 0);
        $montoTotal += $monto;

        if (($row['ym_pago'] ?? '') === $ymActual) {
            $recibosMesActual++;
        }

        $recibos[] = [
            'id_recibo' => (int) $row['id_recibo'],
            'id_pago' => (int) $row['id_pago'],
            'folio_recibo' => $row['folio_recibo'],
            'fecha_pago' => $row['fecha_pago'],
            'hora_pago' => $row['hora_pago'],
            'mes_pago' => (int) ($row['mes_pago'] ?? $mesActualNum),
            'anio_pago' => (int) ($row['anio_pago'] ?? $anioActual),
            'fecha_emision' => $row['fecha_emision'],
            'monto_pagado' => $monto,
            'metodo_pago' => $row['metodo_pago'] ?: 'Efectivo',
            'concepto_pago' => $row['concepto_pago'] ?: 'Pago de servicio de agua',
            'meses_pagados' => (int) ($row['meses_pagados'] ?? 0),
            'numero_cuenta' => $row['numero_cuenta'],
            'nombre_completo' => $row['nombre_completo'],
            'direccion_domicilio' => $row['direccion_domicilio'] ?: 'Domicilio conocido',
            'telefono' => $row['telefono'] ?: 'Sin teléfono',
            'correo_usuario' => $row['correo_usuario'] ?: '',
            'comunidad' => $comunidadesMap[$idCom] ?? 'Ejido El Lobo y Anexas',
            'saldo_actual_cuenta' => (float) ($row['saldo_actual_cuenta'] ?? 0),
            'estado_actual_cuenta' => $row['estado_actual_cuenta'] ?: 'Al corriente',
            'cajero_nombre' => $row['cajero_nombre']
        ];
    }

    echo json_encode([
        'ok' => true,
        'filtros' => [
            'mes' => $mesFiltrado,
            'anio' => $anioFiltrado,
            'anios_disponibles' => $aniosDisponibles
        ],
        'resumen' => [
            'total_recibos' => count($recibos),
            'total_recibos_historico' => $totalHistorico,
            'total_comunidades' => max(count($comunidadesUsadas), count($comunidadesMap), 1),
            'monto_total_recaudado' => round($montoTotal, 2),
            'recibos_mes' => $recibosMesActual
        ],
        'recibos' => $recibos
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al consultar recibos: ' . $e->getMessage()]);
}
