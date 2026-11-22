<?php
declare(strict_types=1);


header('Content-Type: application/json; charset=utf-8');
session_start();


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'message' => 'Método no permitido']);
    exit;
}


// Clave de API para sensores IoT externos (Python / ESP32)
const IOT_API_KEY = 'UNIKA-IOT-2026';


$data = json_decode(file_get_contents('php://input'), true) ?? [];
$headerKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
$bodyKey = (string) ($data['api_key'] ?? '');
$esAdminSesion = isset($_SESSION['user']) && (int) ($_SESSION['user']['id_rol'] ?? 0) === 1;
$esDispositivoAutorizado = ($headerKey !== '' && hash_equals(IOT_API_KEY, $headerKey))
    || ($bodyKey !== '' && hash_equals(IOT_API_KEY, $bodyKey));


if (!$esAdminSesion && !$esDispositivoAutorizado) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'No autorizado. Inicia sesión como administrador o envía una API Key válida.']);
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


$accion = strtolower(trim((string) ($data['accion'] ?? 'agregar')));


try {
    $pdo = new PDO(
        "mysql:host=db;dbname=appdb;charset=utf8mb4",
        "appuser",
        "appsecret",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );


    asegurarTablasMedidores($pdo);
    $periodoActual = date('Y-m');


    // ACCIÓN 1: Actualizar límite mensual y tarifa de excedente (solo admin)
    if ($accion === 'actualizar_config') {
        if (!$esAdminSesion) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Solo el administrador puede cambiar las tarifas']);
            exit;
        }


        $nuevoLimite = (float) ($data['limite_litros_mes'] ?? 10000);
        $nuevaTarifa = (float) ($data['tarifa_por_mil_litros'] ?? 5);


        if ($nuevoLimite < 10 || $nuevaTarifa < 0.5) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'message' => 'Ingresa valores válidos (límite mínimo 10 L y tarifa mínima $0.50)']);
            exit;
        }


        $stmtCfg = $pdo->prepare("
            UPDATE config_medidores
            SET limite_litros_mes = :limite, tarifa_por_mil_litros = :tarifa
            WHERE id_config = 1
        ");
        $stmtCfg->execute([':limite' => $nuevoLimite, ':tarifa' => $nuevaTarifa]);


        echo json_encode([
            'ok' => true,
            'message' => 'Configuración de medidores actualizada correctamente',
            'config' => [
                'limite_litros_mes' => $nuevoLimite,
                'tarifa_por_mil_litros' => $nuevaTarifa
            ]
        ]);
        exit;
    }


    // Buscar contrato por numero_cuenta o id_contrato
    $numeroCuenta = trim((string) ($data['numero_cuenta'] ?? ''));
    $idContratoInput = (int) ($data['id_contrato'] ?? 0);


    if ($idContratoInput > 0) {
        $stmtC = $pdo->prepare("
            SELECT c.id_contrato, c.numero_cuenta, u.nombre_completo
            FROM contratos_tomas c
            INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
            WHERE c.id_contrato = :id
            LIMIT 1
        ");
        $stmtC->execute([':id' => $idContratoInput]);
    } elseif ($numeroCuenta !== '') {
        $stmtC = $pdo->prepare("
            SELECT c.id_contrato, c.numero_cuenta, u.nombre_completo
            FROM contratos_tomas c
            INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
            WHERE UPPER(c.numero_cuenta) = UPPER(:cuenta)
            LIMIT 1
        ");
        $stmtC->execute([':cuenta' => $numeroCuenta]);
    } else {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Debes indicar numero_cuenta o id_contrato']);
        exit;
    }


    $contrato = $stmtC->fetch();
    if (!$contrato) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Toma de agua no encontrada']);
        exit;
    }


    $idContrato = (int) $contrato['id_contrato'];
    $config = $pdo->query("SELECT limite_litros_mes, tarifa_por_mil_litros FROM config_medidores WHERE id_config = 1")->fetch();
    $limiteMes = (float) ($config['limite_litros_mes'] ?? 10000.00);
    $tarifaMil = (float) ($config['tarifa_por_mil_litros'] ?? 5.00);


    // ACCIÓN 2: Reiniciar medidor del mes (útil para demostraciones)
    if ($accion === 'reiniciar') {
        if (!$esAdminSesion) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'message' => 'Solo el administrador puede reiniciar un medidor']);
            exit;
        }


        $pdo->beginTransaction();


        $stmtLec = $pdo->prepare("
            SELECT * FROM lecturas_consumo
            WHERE id_contrato = :id_contrato AND periodo_ym = :periodo
            FOR UPDATE
        ");
        $stmtLec->execute([':id_contrato' => $idContrato, ':periodo' => $periodoActual]);
        $lectura = $stmtLec->fetch();


        if ($lectura) {
            $cargoPrevio = (float) ($lectura['cargo_extra_aplicado'] ?? 0);
            $origenReinicio = trim((string) ($data['origen'] ?? 'Reinicio manual'));
            if ($origenReinicio === '') {
                $origenReinicio = 'Reinicio manual';
            }
            $origenReinicio = mb_substr($origenReinicio, 0, 60, 'UTF-8');
            $descontarAdeudo = array_key_exists('descontar_adeudo', $data)
                ? (bool) $data['descontar_adeudo']
                : true;


            $stmtReset = $pdo->prepare("
                UPDATE lecturas_consumo
                SET litros_acumulados = 0.00,
                    limite_aplicado = :limite,
                    litros_excedente = 0.00,
                    cargo_extra_total = 0.00,
                    cargo_extra_aplicado = 0.00,
                    ultimo_origen = :origen,
                    ultima_lectura = NOW()
                WHERE id_lectura = :id_lectura
            ");
            $stmtReset->execute([
                ':limite' => $limiteMes,
                ':origen' => $origenReinicio,
                ':id_lectura' => $lectura['id_lectura']
            ]);


            if ($descontarAdeudo && $cargoPrevio > 0) {
                $stmtAd = $pdo->prepare("
                    SELECT id_adeudo, total_adeudado FROM adeudos_mensuales
                    WHERE id_contrato = :id_contrato
                    ORDER BY id_adeudo DESC LIMIT 1
                    FOR UPDATE
                ");
                $stmtAd->execute([':id_contrato' => $idContrato]);
                $adeudo = $stmtAd->fetch();
                if ($adeudo) {
                    $nuevoSaldo = round(max(0.0, (float) $adeudo['total_adeudado'] - $cargoPrevio), 2);
                    $nuevoEstado = $nuevoSaldo <= 0 ? 'Al corriente' : 'Debe';
                    $stmtUpdAd = $pdo->prepare("
                        UPDATE adeudos_mensuales
                        SET total_adeudado = :saldo, estado_adeudo = :estado
                        WHERE id_adeudo = :id_adeudo
                    ");
                    $stmtUpdAd->execute([
                        ':saldo' => $nuevoSaldo,
                        ':estado' => $nuevoEstado,
                        ':id_adeudo' => $adeudo['id_adeudo']
                    ]);
                }
            }
        }


        $pdo->commit();
        echo json_encode([
            'ok' => true,
            'message' => "Medidor de {$contrato['numero_cuenta']} reiniciado a 0 L."
        ]);
        exit;
    }


    // ACCIÓN 3 (Por defecto): Registrar lectura de litros y aplicar tarifa extra si rebasa el límite
    $litrosNuevos = (float) ($data['litros_nuevos'] ?? $data['litros'] ?? 0);
    $origen = trim((string) ($data['origen'] ?? ($esDispositivoAutorizado ? 'Sensor IoT Externo' : 'Simulador Web')));
    if ($origen === '') {
        $origen = 'Simulador IoT';
    }
    $origen = mb_substr($origen, 0, 60, 'UTF-8');


    if ($litrosNuevos <= 0 || $litrosNuevos > 500000) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'La cantidad de litros debe ser mayor a 0']);
        exit;
    }


    $pdo->beginTransaction();


    $stmtLec = $pdo->prepare("
        SELECT * FROM lecturas_consumo
        WHERE id_contrato = :id_contrato AND periodo_ym = :periodo
        FOR UPDATE
    ");
    $stmtLec->execute([':id_contrato' => $idContrato, ':periodo' => $periodoActual]);
    $lectura = $stmtLec->fetch();


    $litrosPrevios = $lectura ? (float) $lectura['litros_acumulados'] : 0.0;
    $cargoAplicadoPrevio = $lectura ? (float) $lectura['cargo_extra_aplicado'] : 0.0;


    $litrosAcumulados = round($litrosPrevios + $litrosNuevos, 2);
    $litrosExcedente = round(max(0.0, $litrosAcumulados - $limiteMes), 2);
    $cargoExtraTotal = round(($litrosExcedente / 1000.0) * $tarifaMil, 2);
    $diferenciaCargo = round(max(0.0, $cargoExtraTotal - $cargoAplicadoPrevio), 2);
    $nuevoCargoAplicado = round($cargoAplicadoPrevio + $diferenciaCargo, 2);


    if ($lectura) {
        $stmtUpd = $pdo->prepare("
            UPDATE lecturas_consumo
            SET litros_acumulados = :litros,
                limite_aplicado = :limite,
                litros_excedente = :excedente,
                cargo_extra_total = :cargo_total,
                cargo_extra_aplicado = :cargo_aplicado,
                ultimo_origen = :origen,
                ultima_lectura = NOW()
            WHERE id_lectura = :id_lectura
        ");
        $stmtUpd->execute([
            ':litros' => $litrosAcumulados,
            ':limite' => $limiteMes,
            ':excedente' => $litrosExcedente,
            ':cargo_total' => $cargoExtraTotal,
            ':cargo_aplicado' => $nuevoCargoAplicado,
            ':origen' => $origen,
            ':id_lectura' => $lectura['id_lectura']
        ]);
    } else {
        $stmtIns = $pdo->prepare("
            INSERT INTO lecturas_consumo
                (id_contrato, periodo_ym, litros_acumulados, limite_aplicado, litros_excedente, cargo_extra_total, cargo_extra_aplicado, ultimo_origen, ultima_lectura)
            VALUES
                (:id_contrato, :periodo, :litros, :limite, :excedente, :cargo_total, :cargo_aplicado, :origen, NOW())
        ");
        $stmtIns->execute([
            ':id_contrato' => $idContrato,
            ':periodo' => $periodoActual,
            ':litros' => $litrosAcumulados,
            ':limite' => $limiteMes,
            ':excedente' => $litrosExcedente,
            ':cargo_total' => $cargoExtraTotal,
            ':cargo_aplicado' => $nuevoCargoAplicado,
            ':origen' => $origen
        ]);
    }


    // Guardar en historial de telemetría
    $stmtEv = $pdo->prepare("
        INSERT INTO historial_telemetria (id_contrato, litros_reportados, origen, fecha_evento)
        VALUES (:id_contrato, :litros, :origen, NOW())
    ");
    $stmtEv->execute([
        ':id_contrato' => $idContrato,
        ':litros' => $litrosNuevos,
        ':origen' => $origen
    ]);


    // Si se generó nuevo recargo por exceso, sumarlo al adeudo del contrato sin duplicar
    $nuevoSaldoCuenta = null;
    if ($diferenciaCargo > 0) {
        $stmtAd = $pdo->prepare("
            SELECT id_adeudo, total_adeudado, meses_acumulados
            FROM adeudos_mensuales
            WHERE id_contrato = :id_contrato
            ORDER BY id_adeudo DESC
            LIMIT 1
            FOR UPDATE
        ");
        $stmtAd->execute([':id_contrato' => $idContrato]);
        $adeudo = $stmtAd->fetch();


        if ($adeudo) {
            $nuevoSaldoCuenta = round((float) $adeudo['total_adeudado'] + $diferenciaCargo, 2);
            $mesesAc = max(1, (int) ($adeudo['meses_acumulados'] ?? 0));
            $stmtUpdAd = $pdo->prepare("
                UPDATE adeudos_mensuales
                SET total_adeudado = :saldo,
                    meses_acumulados = :meses,
                    estado_adeudo = 'Debe'
                WHERE id_adeudo = :id_adeudo
            ");
            $stmtUpdAd->execute([
                ':saldo' => $nuevoSaldoCuenta,
                ':meses' => $mesesAc,
                ':id_adeudo' => $adeudo['id_adeudo']
            ]);
        } else {
            $mesesEs = [
                1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
                5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
                9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
            ];
            $periodoTexto = $mesesEs[(int) date('n')] . ' ' . date('Y');
            $nuevoSaldoCuenta = $diferenciaCargo;
            $stmtInsAd = $pdo->prepare("
                INSERT INTO adeudos_mensuales (id_contrato, periodo_mes, meses_acumulados, cuota_fija_aplicada, total_adeudado, fecha_vencimiento, estado_adeudo)
                VALUES (:id_contrato, :periodo, 1, 50.00, :saldo, :venc, 'Debe')
            ");
            $stmtInsAd->execute([
                ':id_contrato' => $idContrato,
                ':periodo' => $periodoTexto,
                ':saldo' => $nuevoSaldoCuenta,
                ':venc' => date('Y-m-t')
            ]);
        }
    }


    $pdo->commit();


    $mensaje = $diferenciaCargo > 0
        ? "Lectura +{$litrosNuevos} L registrada para {$contrato['numero_cuenta']}. ¡Límite excedido! Se sumaron \${$diferenciaCargo} MXN de recargo."
        : "Lectura +{$litrosNuevos} L registrada para {$contrato['numero_cuenta']} (acumulado: {$litrosAcumulados} L).";


    echo json_encode([
        'ok' => true,
        'message' => $mensaje,
        'numero_cuenta' => $contrato['numero_cuenta'],
        'nombre_completo' => $contrato['nombre_completo'],
        'litros_acumulados' => $litrosAcumulados,
        'limite_litros_mes' => $limiteMes,
        'litros_excedente' => $litrosExcedente,
        'cargo_extra_total' => $cargoExtraTotal,
        'recargo_nuevo_aplicado' => $diferenciaCargo,
        'saldo_actualizado' => $nuevoSaldoCuenta
    ]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al registrar lectura: ' . $e->getMessage()]);
}