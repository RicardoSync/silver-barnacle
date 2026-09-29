<?php
require_once __DIR__ . '/../vendor/autoload.php';

use FreeDSx\Snmp\SnmpClient;

class UbiquitiSnmpService {

    /**
     * Extrae información completa de una antena Ubiquiti vía SNMP v1.
     *
     * @param string $ip Dirección IP de la antena
     * @param string $community Comunidad SNMP (ej. 'public')
     * @param int $version Versión SNMP (1 por defecto para Ubiquiti)
     * @param int $timeout Tiempo de espera en segundos
     * @return array Resumen con datos generales y lista de clientes/asociaciones
     */
    public static function consultarAntena(string $ip, string $community = 'public', int $version = 1, int $timeout = 4): array {
        $resultado = [
            'exito' => false,
            'mensaje' => '',
            'antena' => [],
            'estaciones' => []
        ];

        try {
            $snmp = new SnmpClient([
                'host' => $ip,
                'community' => $community,
                'version' => $version,
                'timeout_connect' => $timeout,
                'timeout_read' => $timeout,
            ]);

            // 1. OIDs Generales MIB-II
            $sysName     = self::getOidValue($snmp, '1.3.6.1.2.1.1.5.0', 'Desconocido');
            $sysDescr    = self::getOidValue($snmp, '1.3.6.1.2.1.1.1.0', '');
            $sysUpTime   = self::getOidValue($snmp, '1.3.6.1.2.1.1.3.0', '0');
            $sysContact  = self::getOidValue($snmp, '1.3.6.1.2.1.1.4.0', 'N/A');
            $sysLocation = self::getOidValue($snmp, '1.3.6.1.2.1.1.6.0', 'N/A');

            // Formatear Uptime
            $ticks = (int)$sysUpTime;
            $seconds = floor($ticks / 100);
            $days = floor($seconds / 86400);
            $hours = floor(($seconds % 86400) / 3600);
            $mins = floor(($seconds % 3600) / 60);
            $uptimeFormatted = "{$days}d {$hours}h {$mins}m";

            // 2. OIDs de Configuración / Radio Ubiquiti
            $fwVersion = self::getOidValue($snmp, '1.3.6.1.4.1.41112.1.4.1.1.4.1', 'N/A');
            $freqMHz   = self::getOidValue($snmp, '1.3.6.1.4.1.41112.1.4.1.1.1.1', 'N/A');
            $ssid      = self::getOidValue($snmp, '1.3.6.1.4.1.41112.1.4.5.1.2.1', 'N/A');
            $distancia = self::getOidValue($snmp, '1.3.6.1.4.1.41112.1.4.5.1.13.1', 'N/A');

            // 2.1 RAM / CPU (UCD-SNMP-MIB / Frogfoot)
            $ramTotalKb = self::getOidValue($snmp, '1.3.6.1.4.1.2021.4.5.0', 0);
            $ramFreeKb  = self::getOidValue($snmp, '1.3.6.1.4.1.2021.4.6.0', 0);
            $cpuLoad1   = self::getOidValue($snmp, '1.3.6.1.4.1.2021.10.1.3.1', 'N/A');

            $resultado['antena'] = [
                'ip'             => $ip,
                'nombre'         => trim($sysName),
                'descripcion'    => trim($sysDescr),
                'uptime'         => $uptimeFormatted,
                'contacto'       => trim($sysContact),
                'ubicacion'      => trim($sysLocation),
                'firmware'       => trim($fwVersion),
                'frecuencia_mhz' => (int)$freqMHz,
                'ssid'           => trim($ssid),
                'distancia'      => $distancia,
                'ram_total_kb'   => (int)$ramTotalKb,
                'ram_libre_kb'   => (int)$ramFreeKb,
                'cpu_load_1m'    => $cpuLoad1,
            ];

            // 2.2 Consultar Tabla de Interfaces (IF-MIB) para LAN/WLAN estado y trafico
            $interfaces = [];
            try {
                $walkIfDescr = $snmp->walk('1.3.6.1.2.1.2.2.1.2');
                while ($walkIfDescr->hasOids()) {
                    $item = $walkIfDescr->next();
                    $oidStr = (string)$item->getOid();
                    $ifName = (string)$item->getValue();
                    
                    $parts = explode('.', $oidStr);
                    $ifIndex = end($parts);

                    $operStatus = self::getOidValue($snmp, "1.3.6.1.2.1.2.2.1.8.{$ifIndex}", '2'); // 1=UP, 2=DOWN
                    $inOctets   = self::getOidValue($snmp, "1.3.6.1.2.1.2.2.1.10.{$ifIndex}", '0');
                    $outOctets  = self::getOidValue($snmp, "1.3.6.1.2.1.2.2.1.16.{$ifIndex}", '0');
                    $macRaw     = self::getOidValue($snmp, "1.3.6.1.2.1.2.2.1.6.{$ifIndex}", '');
                    
                    $mac = 'N/A';
                    if ($macRaw) {
                        $macHex = bin2hex((string)$macRaw);
                        if (strlen($macHex) == 12) {
                            $mac = implode(':', str_split($macHex, 2));
                        }
                    }

                    $interfaces[] = [
                        'index'       => (int)$ifIndex,
                        'nombre'      => trim($ifName),
                        'mac'         => strtoupper($mac),
                        'estado'      => ((string)$operStatus === '1') ? 'UP' : 'DOWN',
                        'bytes_in'    => (int)$inOctets,
                        'bytes_out'   => (int)$outOctets,
                    ];
                }
            } catch (\Throwable $eIf) {
                // Si falla IF-MIB ignoramos
            }
            $resultado['interfaces'] = $interfaces;

            // 3. Consultar Tabla de Estaciones/Clientes Asociados (UBNT STA Table: 1.3.6.1.4.1.41112.1.4.7.1)
            $estaciones = [];
            try {
                $walkSta = $snmp->walk('1.3.6.1.4.1.41112.1.4.7.1');
                while ($walkSta->hasOids()) {
                    $item = $walkSta->next();
                    $oidStr = (string)$item->getOid();
                    $val = (string)$item->getValue();

                    // Matching OID: 1.3.6.1.4.1.41112.1.4.7.1.[col].[ifIndex].[m1].[m2].[m3].[m4].[m5].[m6]
                    if (preg_match('/41112\.1\.4\.7\.1\.(\d+)\.(\d+)\.(\d+)\.(\d+)\.(\d+)\.(\d+)\.(\d+)\.(\d+)$/', $oidStr, $m)) {
                        $col = (int)$m[1];
                        $ifIndex = (int)$m[2];
                        $macParts = [(int)$m[3], (int)$m[4], (int)$m[5], (int)$m[6], (int)$m[7], (int)$m[8]];
                        $macHex = implode(':', array_map(function($b) { return sprintf('%02X', $b); }, $macParts));

                        if (!isset($estaciones[$macHex])) {
                            $estaciones[$macHex] = [
                                'mac'            => $macHex,
                                'nombre_equipo'  => 'Estación (' . $macHex . ')',
                                'rssi_dbm'       => null,
                                'noise_dbm'      => null,
                                'ccq_porcentaje' => null,
                                'tx_rate_mbps'   => null,
                                'rx_rate_mbps'   => null,
                                'bytes_tx'       => 0,
                                'bytes_rx'       => 0,
                            ];
                        }

                        switch ($col) {
                            case 2: // ubntStaName
                                if (!empty(trim($val))) {
                                    $estaciones[$macHex]['nombre_equipo'] = trim($val);
                                }
                                break;
                            case 3: // ubntStaSignal
                                $estaciones[$macHex]['rssi_dbm'] = (int)$val;
                                break;
                            case 4: // ubntStaNoise
                                $estaciones[$macHex]['noise_dbm'] = (int)$val;
                                break;
                            case 6: // ubntStaCcq
                                $estaciones[$macHex]['ccq_porcentaje'] = (int)$val;
                                break;
                            case 11: // ubntStaTxRate
                                $estaciones[$macHex]['tx_rate_mbps'] = round((int)$val / 1000000, 1);
                                break;
                            case 12: // ubntStaRxRate
                                $estaciones[$macHex]['rx_rate_mbps'] = round((int)$val / 1000000, 1);
                                break;
                            case 13: // ubntStaBytesTx
                                $estaciones[$macHex]['bytes_tx'] = (int)$val;
                                break;
                            case 14: // ubntStaBytesRx
                                $estaciones[$macHex]['bytes_rx'] = (int)$val;
                                break;
                        }
                    }
                }
            } catch (\Throwable $eSta) {
                // Silencioso si no hay tabla de estaciones
            }

            $resultado['estaciones'] = array_values($estaciones);
            $resultado['exito'] = true;
            $resultado['mensaje'] = 'Consulta SNMP realizada con éxito.';

        } catch (\Throwable $e) {
            $resultado['mensaje'] = 'Error de conexión SNMP: ' . $e->getMessage();
        }

        return $resultado;
    }

    private static function getOidValue($snmp, string $oid, $default = null) {
        try {
            $val = $snmp->getValue($oid);
            return (string)$val;
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
