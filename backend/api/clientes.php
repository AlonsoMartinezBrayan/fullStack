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

    // Catálogo de comunidades
    $comunidades = [];
    $comunidadesMap = [];
    foreach ($pdo->query("SELECT * FROM comunidades ORDER BY id_comunidad ASC")->fetchAll() as $com) {
        $nombre = $com['nombre_comunidad'] ?? $com['nombre'] ?? 'Ejido El Lobo y Anexas';
        $idCom = (int) $com['id_comunidad'];
        $comunidades[] = [
            'id_comunidad' => $idCom,
            'nombre' => $nombre
        ];
        $comunidadesMap[$idCom] = $nombre;
    }

    // Padrón completo de clientes registrados con su toma
    $sql = "
        SELECT
            u.*,
            c.id_contrato,
            c.numero_cuenta,
            c.direccion_domicilio,
            c.estado_toma,
            COALESCE(a.total_adeudado, 0.00) AS total_adeudado,
            COALESCE(a.estado_adeudo, 'Al corriente') AS estado_adeudo
        FROM contratos_tomas c
        INNER JOIN usuarios u ON c.id_usuario = u.id_usuario
        LEFT JOIN adeudos_mensuales a ON a.id_contrato = c.id_contrato
        ORDER BY c.id_contrato DESC
    ";

    $rows = $pdo->query($sql)->fetchAll();

    $clientes = [];
    $comunidadesUsadas = [];
    $altasMes = 0;
    $mesActual = date('Y-m');

    foreach ($rows as $row) {
        $idCom = (int) ($row['id_comunidad'] ?? 1);
        $comunidadesUsadas[$idCom] = true;

        $fechaRaw = $row['fecha_registro'] ?? $row['fecha_alta'] ?? $row['created_at'] ?? null;
        $fechaFormateada = 'Noviembre 2026';

        if ($fechaRaw) {
            $ts = strtotime((string) $fechaRaw);
            if ($ts !== false) {
                $fechaFormateada = date('d/m/Y', $ts);
                if (date('Y-m', $ts) === $mesActual) {
                    $altasMes++;
                }
            }
        } else {
            // Si la tabla no tiene columna de fecha, se contabilizan como registros del ciclo actual
            $altasMes++;
        }

        $clientes[] = [
            'id_usuario' => (int) $row['id_usuario'],
            'id_contrato' => (int) $row['id_contrato'],
            'nombre_completo' => $row['nombre_completo'],
            'correo_usuario' => $row['correo_usuario'],
            'telefono' => $row['telefono'] ?: 'Sin teléfono',
            'numero_cuenta' => $row['numero_cuenta'],
            'direccion_domicilio' => $row['direccion_domicilio'] ?: 'Sin domicilio',
            'comunidad' => $comunidadesMap[$idCom] ?? 'Ejido El Lobo y Anexas',
            'estado_toma' => $row['estado_toma'] ?? 'Activa',
            'estado_adeudo' => $row['estado_adeudo'] ?? 'Al corriente',
            'total_adeudado' => (float) ($row['total_adeudado'] ?? 0),
            'fecha_alta' => $fechaFormateada
        ];
    }

    // Calcular sugerencia del siguiente número de cuenta (TOMA-XXX)
    $maxId = (int) $pdo->query("SELECT COALESCE(MAX(id_contrato), 0) FROM contratos_tomas")->fetchColumn();
    $siguienteCuenta = 'TOMA-' . str_pad((string) ($maxId + 1), 3, '0', STR_PAD_LEFT);

    echo json_encode([
        'ok' => true,
        'resumen' => [
            'total_clientes' => count($clientes),
            'total_comunidades' => max(count($comunidadesUsadas), count($comunidades)),
            'altas_mes' => $altasMes,
            'siguiente_cuenta' => $siguienteCuenta
        ],
        'comunidades' => $comunidades,
        'clientes' => $clientes
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Error al consultar clientes: ' . $e->getMessage()]);
}