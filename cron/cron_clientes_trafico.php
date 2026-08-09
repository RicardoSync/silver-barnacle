<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/MikroTIkApi.php';
require_once __DIR__ . '/../DAO/MikrotikDAO.php';

try {
    $con = (new Conexion())->conectar();
    $mkDao = new MikrotikDAO();

    // Obtener todos los clientes activos para monitoreo
    $stmtClients = $con->query("
        SELECT c.id, c.nombre_cliente, c.tipo_conexion, c.ip_cliente, c.pppoe_usuario, c.mikrotik_id,
               m.ip_address, m.usuario, m.password, m.puerto_api, m.estado_actual as m_estado
        FROM clientes_monitor c
        INNER JOIN mikrotiks m ON c.mikrotik_id = m.id
        WHERE c.estado = 1 AND m.estado_actual = 1
        ORDER BY c.mikrotik_id ASC
    ");
    $clientes = $stmtClients->fetchAll(PDO::FETCH_ASSOC);

    if (empty($clientes)) {
        echo "No hay clientes activos registrados para monitoreo.\n";
        exit;
    }

    $stmtInsert = $con->prepare("
        INSERT INTO historico_trafico_clientes (cliente_id, rx_bits, tx_bits) 
        VALUES (:cliente_id, :rx_bits, :tx_bits)
    ");

    $count = 0;
    foreach ($clientes as $c) {
        $res = MikroTikApi::obtenerTraficoRealtimeCliente(
            $c['ip_address'],
            $c['usuario'],
            $c['password'],
            $c['puerto_api'],
            $c['tipo_conexion'],
            $c['ip_cliente'],
            $c['pppoe_usuario'],
            $c['nombre_cliente']
        );

        $rx = 0;
        $tx = 0;

        if (!empty($res) && isset($res['success']) && $res['success']) {
            $rx = intval($res['rx_bps'] ?? 0);
            $tx = intval($res['tx_bps'] ?? 0);
        }

        $stmtInsert->execute([
            ':cliente_id' => $c['id'],
            ':rx_bits' => $rx,
            ':tx_bits' => $tx
        ]);
        $count++;
    }

    echo "Cron Clientes Tráfico completado: {$count} cliente(s) monitoreado(s).\n";

} catch (Exception $e) {
    echo "Error en Cron Clientes Tráfico: " . $e->getMessage() . "\n";
}
