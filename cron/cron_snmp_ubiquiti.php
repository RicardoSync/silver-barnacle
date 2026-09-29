<?php
/**
 * CRON - Monitoreo de Antenas CPE (SNMP)
 * Ejecución esperada: Cada 5 minutos
 */

$ignorar_die_config = true;
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/UbiquitiSnmpService.php';

$conexion = (new Conexion())->conectar();

if (!$conexion) {
    echo "Error: Conexión a BD no disponible.\n";
    exit(1);
}

// Limpieza de métricas antiguas (mayores a 7 días)
$sql_clean = "DELETE FROM antenas_metricas WHERE fecha_hora < DATE_SUB(NOW(), INTERVAL 7 DAY)";
$conexion->query($sql_clean);

// Obtener todas las antenas activas
$stmt = $conexion->query("SELECT * FROM equipos WHERE estado = 1");
$antenas = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!empty($antenas)) {
    $stmt_insert = $conexion->prepare("INSERT INTO antenas_metricas 
        (id_antena, rssi_dbm, ccq_porcentaje, tx_rate_mbps, rx_rate_mbps, eth0_in_bytes, eth0_out_bytes, ath0_in_bytes, ath0_out_bytes, uptime_segundos) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    foreach ($antenas as $antena) {
        $id_antena = $antena['id'];
        $ip = $antena['ip_address'];
        $comunidad = !empty($antena['comunidad_snmp']) ? $antena['comunidad_snmp'] : 'public';

        // Extraer métricas (timeout 3 segundos para no bloquear el cron)
        $snmpData = UbiquitiSnmpService::consultarAntena($ip, $comunidad, 1, 3);
        
        if ($snmpData['exito']) {
            $datos = $snmpData['antena'];
            
            // Buscar RSSI/CCQ (usualmente en la primera estación asociada si es CPE)
            $rssi = null;
            $ccq = null;
            $tx = null;
            $rx = null;
            
            if (!empty($snmpData['estaciones'])) {
                $enlace = $snmpData['estaciones'][0];
                $rssi = $enlace['rssi_dbm'] ?? null;
                $ccq = $enlace['ccq_porcentaje'] ?? null;
                $tx = $enlace['tx_rate_mbps'] ?? null;
                $rx = $enlace['rx_rate_mbps'] ?? null;
            }

            // Buscar interfaces (eth0 y ath0)
            $eth0_in = 0; $eth0_out = 0;
            $ath0_in = 0; $ath0_out = 0;
            
            if (!empty($snmpData['interfaces'])) {
                foreach ($snmpData['interfaces'] as $iface) {
                    $nombre = strtolower($iface['nombre']);
                    // Identificamos las interfaces principales
                    if (strpos($nombre, 'eth0') !== false || strpos($nombre, 'lan') !== false) {
                        $eth0_in = $iface['bytes_in'];
                        $eth0_out = $iface['bytes_out'];
                    }
                    if (strpos($nombre, 'ath0') !== false || strpos($nombre, 'wlan') !== false) {
                        $ath0_in = $iface['bytes_in'];
                        $ath0_out = $iface['bytes_out'];
                    }
                }
            }
            
            // Convertir '3d 2h 15m' a segundos aproximados
            $uptimeStr = $datos['uptime'] ?? '';
            $uptime_seg = 0;
            if (preg_match('/(?:(\d+)d\s*)?(?:(\d+)h\s*)?(?:(\d+)m)?/', $uptimeStr, $matches)) {
                $d = !empty($matches[1]) ? (int)$matches[1] : 0;
                $h = !empty($matches[2]) ? (int)$matches[2] : 0;
                $m = !empty($matches[3]) ? (int)$matches[3] : 0;
                $uptime_seg = ($d * 86400) + ($h * 3600) + ($m * 60);
            }

            // Guardar métrica en base de datos
            $stmt_insert->execute([
                $id_antena, $rssi, $ccq, $tx, $rx,
                $eth0_in, $eth0_out, $ath0_in, $ath0_out,
                $uptime_seg
            ]);
        }
    }
}
?>
