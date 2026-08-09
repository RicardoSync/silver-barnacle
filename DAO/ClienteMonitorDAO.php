<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../DTO/ClienteMonitorDTO.php';

class ClienteMonitorDAO {
    private $con;

    public function __construct() {
        $this->con = (new Conexion())->conectar();
    }

    public function listar() {
        $sql = "
            SELECT c.*, m.nombre as mikrotik_nombre, m.ip_address as mikrotik_ip,
                   h.rx_bits as ultimo_rx, h.tx_bits as ultimo_tx, h.fecha_registro as ultima_lectura
            FROM clientes_monitor c
            INNER JOIN mikrotiks m ON c.mikrotik_id = m.id
            LEFT JOIN (
                SELECT ht1.*
                FROM historico_trafico_clientes ht1
                INNER JOIN (
                    SELECT cliente_id, MAX(fecha_registro) as max_f
                    FROM historico_trafico_clientes
                    GROUP BY cliente_id
                ) ht2 ON ht1.cliente_id = ht2.cliente_id AND ht1.fecha_registro = ht2.max_f
            ) h ON c.id = h.cliente_id
            ORDER BY c.id DESC
        ";
        $stmt = $this->con->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId($id) {
        $sql = "
            SELECT c.*, m.nombre as mikrotik_nombre, m.ip_address as mikrotik_ip
            FROM clientes_monitor c
            INNER JOIN mikrotiks m ON c.mikrotik_id = m.id
            WHERE c.id = :id
        ";
        $stmt = $this->con->prepare($sql);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function insertar(ClienteMonitorDTO $dto) {
        $sql = "
            INSERT INTO clientes_monitor (nombre_cliente, tipo_conexion, ip_cliente, pppoe_usuario, mikrotik_id, estado)
            VALUES (:nombre, :tipo, :ip, :pppoe, :mikrotik_id, :estado)
        ";
        $stmt = $this->con->prepare($sql);
        $stmt->bindValue(':nombre', $dto->getNombreCliente());
        $stmt->bindValue(':tipo', $dto->getTipoConexion());
        $stmt->bindValue(':ip', $dto->getIpCliente());
        $stmt->bindValue(':pppoe', $dto->getPppoeUsuario());
        $stmt->bindValue(':mikrotik_id', $dto->getMikrotikId(), PDO::PARAM_INT);
        $stmt->bindValue(':estado', $dto->getEstado(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function actualizar(ClienteMonitorDTO $dto) {
        $sql = "
            UPDATE clientes_monitor 
            SET nombre_cliente = :nombre,
                tipo_conexion = :tipo,
                ip_cliente = :ip,
                pppoe_usuario = :pppoe,
                mikrotik_id = :mikrotik_id,
                estado = :estado
            WHERE id = :id
        ";
        $stmt = $this->con->prepare($sql);
        $stmt->bindValue(':id', $dto->getId(), PDO::PARAM_INT);
        $stmt->bindValue(':nombre', $dto->getNombreCliente());
        $stmt->bindValue(':tipo', $dto->getTipoConexion());
        $stmt->bindValue(':ip', $dto->getIpCliente());
        $stmt->bindValue(':pppoe', $dto->getPppoeUsuario());
        $stmt->bindValue(':mikrotik_id', $dto->getMikrotikId(), PDO::PARAM_INT);
        $stmt->bindValue(':estado', $dto->getEstado(), PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function eliminar($id) {
        $sql = "DELETE FROM clientes_monitor WHERE id = :id";
        $stmt = $this->con->prepare($sql);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function obtenerHistoricoTrafico($cliente_id, $horas = 168) {
        $minutos = round(floatval($horas) * 60);
        if ($minutos <= 0) $minutos = 10080; // 7 días max

        $query = "
            SELECT rx_bits, tx_bits, fecha_registro
            FROM historico_trafico_clientes
            WHERE cliente_id = :cliente_id
              AND fecha_registro >= DATE_SUB(NOW(), INTERVAL :minutos MINUTE)
            ORDER BY fecha_registro ASC
        ";
        $stmt = $this->con->prepare($query);
        $stmt->bindParam(':cliente_id', $cliente_id, PDO::PARAM_INT);
        $stmt->bindParam(':minutos', $minutos, PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $interval = $this->getIntervalForHours($horas);
        return $this->downsamplePHP($data, $interval);
    }

    public function obtenerTopConsumoClientes($horas = 24, $limit = 50) {
        $minutos = round(floatval($horas) * 60);
        if ($minutos <= 0) $minutos = 1440;

        $sql = "
            SELECT c.id, c.nombre_cliente, c.tipo_conexion, c.ip_cliente, c.pppoe_usuario,
                   m.nombre as mikrotik_nombre,
                   COUNT(h.id) as total_muestras,
                   AVG(h.rx_bits) as avg_rx_bits,
                   MAX(h.rx_bits) as max_rx_bits,
                   SUM(h.rx_bits) as sum_rx_bits,
                   AVG(h.tx_bits) as avg_tx_bits,
                   MAX(h.tx_bits) as max_tx_bits,
                   SUM(h.tx_bits) as sum_tx_bits
            FROM clientes_monitor c
            INNER JOIN mikrotiks m ON c.mikrotik_id = m.id
            INNER JOIN historico_trafico_clientes h ON c.id = h.cliente_id
            WHERE h.fecha_registro >= DATE_SUB(NOW(), INTERVAL :minutos MINUTE)
            GROUP BY c.id, c.nombre_cliente, c.tipo_conexion, c.ip_cliente, c.pppoe_usuario, m.nombre
            ORDER BY (SUM(h.rx_bits) + SUM(h.tx_bits)) DESC
            LIMIT :limite
        ";
        $stmt = $this->con->prepare($sql);
        $stmt->bindParam(':minutos', $minutos, PDO::PARAM_INT);
        $stmt->bindParam(':limite', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $resultado = [];
        foreach ($rows as $r) {
            // Asumiendo que cada muestra representa ~60 segundos de consumo a esa tasa de bps:
            // consumo_bytes = (bps / 8) * 60 = bps * 7.5
            $totalRxBytes = floatval($r['sum_rx_bits']) * 7.5;
            $totalTxBytes = floatval($r['sum_tx_bits']) * 7.5;
            $totalBytes = $totalRxBytes + $totalTxBytes;

            $resultado[] = [
                'id' => $r['id'],
                'nombre_cliente' => $r['nombre_cliente'],
                'tipo_conexion' => $r['tipo_conexion'],
                'ip_cliente' => $r['ip_cliente'],
                'pppoe_usuario' => $r['pppoe_usuario'],
                'mikrotik_nombre' => $r['mikrotik_nombre'],
                'total_muestras' => intval($r['total_muestras']),
                'avg_rx_mbps' => round(floatval($r['avg_rx_bits']) / 1000000, 2),
                'max_rx_mbps' => round(floatval($r['max_rx_bits']) / 1000000, 2),
                'avg_tx_mbps' => round(floatval($r['avg_tx_bits']) / 1000000, 2),
                'max_tx_mbps' => round(floatval($r['max_tx_bits']) / 1000000, 2),
                'total_rx_mb' => round($totalRxBytes / 1048576, 2),
                'total_tx_mb' => round($totalTxBytes / 1048576, 2),
                'total_mb' => round($totalBytes / 1048576, 2),
                'total_gb' => round($totalBytes / 1073741824, 2),
                'total_human' => $this->formatearBytes($totalBytes)
            ];
        }

        return $resultado;
    }

    private function getIntervalForHours($horas) {
        if ($horas <= 4) return 0;
        if ($horas <= 24) return 5;
        if ($horas <= 72) return 30;
        return 60;
    }

    private function downsamplePHP($data, $intervalMinutes) {
        if (empty($data) || $intervalMinutes <= 1) {
            $formatted = [];
            foreach ($data as $row) {
                $rx = floatval($row['rx_bits']);
                $tx = floatval($row['tx_bits']);
                $formatted[] = [
                    'fecha_registro' => $row['fecha_registro'],
                    'hora' => date('H:i', strtotime($row['fecha_registro'])),
                    'fecha_hora' => date('d/m H:i', strtotime($row['fecha_registro'])),
                    'rx_bits' => $rx,
                    'tx_bits' => $tx,
                    'rx_mbps' => round($rx / 1000000, 2),
                    'tx_mbps' => round($tx / 1000000, 2)
                ];
            }
            return $formatted;
        }

        $grouped = [];
        $intervalSeconds = $intervalMinutes * 60;

        foreach ($data as $row) {
            $timestamp = strtotime($row['fecha_registro']);
            $bucket = floor($timestamp / $intervalSeconds) * $intervalSeconds;
            $groupKey = (string)$bucket;

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [
                    'count' => 0,
                    'sum_rx' => 0,
                    'sum_tx' => 0,
                    'fecha_registro' => date('Y-m-d H:i:s', $bucket)
                ];
            }

            $grouped[$groupKey]['count']++;
            $grouped[$groupKey]['sum_rx'] += floatval($row['rx_bits']);
            $grouped[$groupKey]['sum_tx'] += floatval($row['tx_bits']);
        }

        $result = [];
        foreach ($grouped as $g) {
            $avgRx = round($g['sum_rx'] / $g['count'], 2);
            $avgTx = round($g['sum_tx'] / $g['count'], 2);
            $result[] = [
                'fecha_registro' => $g['fecha_registro'],
                'hora' => date('H:i', strtotime($g['fecha_registro'])),
                'fecha_hora' => date('d/m H:i', strtotime($g['fecha_registro'])),
                'rx_bits' => $avgRx,
                'tx_bits' => $avgTx,
                'rx_mbps' => round($avgRx / 1000000, 2),
                'tx_mbps' => round($avgTx / 1000000, 2)
            ];
        }

        usort($result, function($a, $b) {
            return strtotime($a['fecha_registro']) - strtotime($b['fecha_registro']);
        });

        return $result;
    }

    private function formatearBytes($bytes) {
        if ($bytes >= 1073741824) {
            return round($bytes / 1073741824, 2) . ' GB';
        }
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024, 2) . ' KB';
        }
        return round($bytes, 2) . ' B';
    }
}
