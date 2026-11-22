<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
session_start();

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Sesión no iniciada']);
    exit;
}

function asegurarTablasMedidores(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS config_medidores (
            id_config INT PRIMARY KEY DEFAULT 1,
            limite_litros_mes DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
            tarifa_por_mil_litros DECIMAL(10,2) NOT NULL DEFAULT 5.00,
            actualizado_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        INSERT IGNORE INTO config_medidores (id_config, limite_litros_mes, tarifa_por_mil_litros)
        VALUES (1, 10000.00, 5.00)
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lecturas_consumo (
            id_lectura INT AUTO_INCREMENT PRIMARY KEY,
            id_contrato INT NOT NULL,
            periodo_ym VARCHAR(7) NOT NULL,
            litros_acumulados DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            limite_aplicado DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
            litros_excedente DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            cargo_extra_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            cargo_extra_aplicado DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            ultimo_origen VARCHAR(60) NOT NULL DEFAULT 'Simulador IoT',
            ultima_lectura DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_contrato_periodo (id_contrato, periodo_ym),
            CONSTRAINT fk_lecturas_contrato
                FOREIGN KEY (id_contrato) REFERENCES contratos_tomas(id_contrato)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS historial_telemetria (
            id_evento INT AUTO_INCREMENT PRIMARY KEY,
            id_contrato INT NOT NULL,
            litros_reportados DECIMAL(10,2) NOT NULL,
            origen VARCHAR(60) NOT NULL DEFAULT 'Simulador IoT',
            fecha_evento DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_telemetria_fecha (fecha_evento),
            CONSTRAINT fk_telemetria_contrato
                FOREIGN KEY (id_contrato) REFERENCES contratos_tomas(id_contrato)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

try {
    $pdo = new PDO(
        "mysql:host=db;dbname=appdb;charset=utf8mb4",
        "appuser",
        "appsecret",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    asegurarTablasMedidores($pdo);

    $periodoActual = date('Y-m');
    $config = $pdo->query("SELECT limite_litros_mes, tarifa_por_mil_litros FROM config_medidores WHERE id_config = 1")->fetch();
    $limiteMes = (float) ($config['limite_litros_mes'] ?? 10000.00);
    $tarifaMil = (float) ($config['tarifa_por_mil_litros'] ?? 5.00);

    $comunidadesMap = [];
    foreach ($pdo->query("SELECT * FROM comunidades")->fetchAll() as $com) {
        $comunidadesMap[(int) $com['id_comunidad']] = $com['nombre_comunidad'] ?? $com['nombre'] ?? 'Ejido El Lobo y Anexas';
    }

    $stmt = $pdo->prepare("
        SELECT
            c.id_contrato,
            c.numero_cuenta,
            c.direccion_domicilio,
            c.estado_toma,
            u.id_usuario,
            u.id_comunidad,
            u.nombre_completo,
            COALESCE(a.total_adeudado, 0.00) AS total_adeudado,
            COALESCE(a.estado_adeudo, 'Al corriente') AS estado_adeudo,
            COALESCE(l.litros_acumulados, 0.00) AS litros_acumulados,
            COALESCE(l.litros_excedente, 0.00) AS litros_excedente,
            COALESCE(l.cargo_extra_total, 0.00) AS cargo_extra_total,
            COALESCE(l.cargo_extra_aplicado, 0.00) AS cargo_extra_aplicado,
            COALESCE(l.ultimo_origen, 'Sin lecturas') AS ultimo_origen,
            DATE_FORMAT(l.ultima_lectura, '%d/%m/%Y %H:%i:%s') AS ultima_lectura
        FROM contratos_tomas c
        INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
        LEFT JOIN adeudos_mensuales a ON a.id_contrato = c.id_contrato
        LEFT JOIN lecturas_consumo l ON l.id_contrato = c.id_contrato AND l.periodo_ym = :periodo
        ORDER BY c.numero_cuenta ASC
    ");
    $stmt->execute([':periodo' => $periodoActual]);
    $rows = $stmt->fetchAll();

    $medidores = [];
    $consumoTotal = 0.0;
    $tomasExcedidas = 0;
    $recargosTotales = 0.0;

    foreach ($rows as $row) {
        $litros = (float) ($row['litros_acumulados'] ?? 0);
        $excedente = max(0.0, $litros - $limiteMes);
        $cargoExtra = (float) ($row['cargo_extra_total'] ?? 0);
        $porcentaje = $limiteMes > 0 ? round(($litros / $limiteMes) * 100, 1) : 0.0;

        if ($litros > $limiteMes) {
            $estadoConsumo = 'Excedido';
            $tomasExcedidas++;
        } elseif ($porcentaje >= 80.0) {
            $estadoConsumo = 'Cerca del límite';
        } else {
            $estadoConsumo = 'Normal';
        }

        $consumoTotal += $litros;
        $recargosTotales += $cargoExtra;

        $medidores[] = [
            'id_contrato' => (int) $row['id_contrato'],
            'numero_cuenta' => $row['numero_cuenta'],
            'nombre_completo' => $row['nombre_completo'],
            'comunidad' => $comunidadesMap[(int) ($row['id_comunidad'] ?? 1)] ?? 'Ejido El Lobo y Anexas',
            'direccion_domicilio' => $row['direccion_domicilio'] ?: 'Domicilio conocido',
            'estado_toma' => $row['estado_toma'] ?: 'Activa',
            'total_adeudado' => (float) ($row['total_adeudado'] ?? 0),
            'estado_adeudo' => $row['estado_adeudo'] ?: 'Al corriente',
            'litros_acumulados' => round($litros, 2),
            'limite_litros_mes' => $limiteMes,
            'porcentaje' => $porcentaje,
            'litros_excedente' => round($excedente, 2),
            'cargo_extra_total' => round($cargoExtra, 2),
            'estado_consumo' => $estadoConsumo,
            'ultimo_origen' => $row['ultimo_origen'] ?: 'Sin lecturas',
            'ultima_lectura' => $row['ultima_lectura'] ?: 'Sin transmisión'
        ];
    }

    // Últimos 12 eventos de telemetría IoT
    $eventos = $pdo->query("
        SELECT
            h.id_evento,
            c.numero_cuenta,
            u.nombre_completo,
            h.litros_reportados,
            h.origen,
            DATE_FORMAT(h.fecha_evento, '%H:%i:%s') AS hora_evento,
            DATE_FORMAT(h.fecha_evento, '%d/%m/%Y') AS fecha_evento
        FROM historial_telemetria h
        INNER JOIN contratos_tomas c ON h.id_contrato = c.id_contrato
        INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
        ORDER BY h.id_evento DESC
        LIMIT 12
    ")->fetchAll();

    echo json_encode([
        'ok' => true,
        'periodo' => $periodoActual,
        'config' => [
            'limite_litros_mes' => $limiteMes,
            'tarifa_por_mil_litros' => $tarifaMil
        ],
        'resumen' => [
            'consumo_total_litros' => round($consumoTotal, 2),
            'tomas_excedidas' => $tomasExcedidas,
            'recargos_totales' => round($recargosTotales, 2),
            'total_medidores' => count($medidores)
        ],
        'medidores' => $medidores,
        'eventos' => $eventos
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al consultar medidores: ' . $e->getMessage()]);
}