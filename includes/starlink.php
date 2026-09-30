<?php
require_once __DIR__ . '/config.php';

// Endpoint gRPC de la antena Starlink
$starlinkTarget = '192.168.2.1:9200';

// Llamada gRPC a la antena solicitando get_status
$cmd = sprintf(
    'grpcurl -plaintext -max-time 10 -d %s %s SpaceX.API.Device.Device/Handle 2>/dev/null',
    escapeshellarg('{"get_status":{}}'),
    escapeshellarg($starlinkTarget)
);

$rawJson = shell_exec($cmd);

if (!$rawJson) {
    // Si la antena no responde o la ruta estática falló
    registrarFallo("UNREACHABLE");
    exit(1);
}

$data = json_decode($rawJson, true);
$dish = $data['dishGetStatus'] ?? [];
$deviceState = $dish['deviceState'] ?? [];
$obstruction = $dish['obstructionStats'] ?? [];

// Mapeo y cálculo de métricas
$state              = $dish['state'] ?? 'UNKNOWN';
$isConnected        = ($dish['state'] ?? '') === 'CONNECTED' ? 1 : 0;
$uptimeSeconds      = (int)($deviceState['uptimeS'] ?? 0);
$pingLatencyMs      = (float)($dish['popPingLatencyMs'] ?? 0.0);
$pingDropRate       = (float)($dish['popPingDropRate'] ?? 0.0);
$downlinkMbps       = round(((float)($dish['downlinkThroughputBps'] ?? 0.0)) / 1_000_000, 2);
$uplinkMbps         = round(((float)($dish['uplinkThroughputBps'] ?? 0.0)) / 1_000_000, 2);
$snr                = (float)($dish['snr'] ?? 0.0);
$fractionObstructed = (float)($obstruction['fractionObstructed'] ?? 0.0);

// Guardado en Base de Datos vía PDO
try {
    $conexion = new Conexion();
    $pdo = $conexion->conectar();

    $sql = "INSERT INTO dish_metrics 
            (state, is_connected, uptime_seconds, ping_latency_ms, ping_drop_rate, downlink_mbps, uplink_mbps, snr, fraction_obstructed) 
            VALUES (:state, :connected, :uptime, :latency, :drop_rate, :downlink, :uplink, :snr, :obstructed)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':state'       => $state,
        ':connected'   => $isConnected,
        ':uptime'      => $uptimeSeconds,
        ':latency'     => $pingLatencyMs,
        ':drop_rate'   => $pingDropRate,
        ':downlink'    => $downlinkMbps,
        ':uplink'      => $uplinkMbps,
        ':snr'         => $snr,
        ':obstructed'  => $fractionObstructed,
    ]);

    echo "[OK] Métricas insertadas correctamente: {$state} | Latencia: {$pingLatencyMs}ms | Caída: " . ($pingDropRate * 100) . "%\n";

} catch (PDOException $e) {
    echo "[ERROR DB] " . $e->getMessage() . "\n";
    exit(1);
}

function registrarFallo($motivo) {
    try {
        $conexion = new Conexion();
        $pdo = $conexion->conectar();
        $stmt = $pdo->prepare("INSERT INTO dish_metrics (state, is_connected) VALUES (:state, 0)");
        $stmt->execute([':state' => $motivo]);
        echo "[WARN] Antena no responde. Registro guardado como {$motivo}.\n";
    } catch (\Throwable $t) {
        echo "[FATAL] Antena y DB inaccesibles: " . $t->getMessage() . "\n";
    }
}