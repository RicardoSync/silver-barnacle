<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../DAO/ClienteMonitorDAO.php';
require_once __DIR__ . '/../DTO/ClienteMonitorDTO.php';
require_once __DIR__ . '/../DAO/MikrotikDAO.php';
require_once __DIR__ . '/../includes/MikroTIkApi.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';
$controller = new ClienteMonitorController();

switch ($action) {
    case 'listar':
        $controller->listar();
        break;
    case 'obtener':
        $controller->obtener();
        break;
    case 'guardar':
        $controller->guardar();
        break;
    case 'eliminar':
        $controller->eliminar();
        break;
    case 'historico':
        $controller->historico();
        break;
    case 'top_consumo':
        $controller->topConsumo();
        break;
    case 'trafico_tiempo_real':
        $controller->traficoTiempoReal();
        break;
    case 'sincronizar_queues':
        $controller->sincronizarQueues();
        break;
    default:
        echo json_encode(["status" => "error", "message" => "Acción no válida"]);
        break;
}

class ClienteMonitorController {
    private $dao;
    private $mkDao;

    public function __construct() {
        $this->dao = new ClienteMonitorDAO();
        $this->mkDao = new MikrotikDAO();
    }

    public function listar() {
        $clientes = $this->dao->listar();
        $array = [];

        foreach ($clientes as $row) {
            $id = intval($row['id']);
            $tipoLabel = ($row['tipo_conexion'] === 'pppoe') 
                ? '<span class="badge bg-primary"><i class="bi bi-shield-lock me-1"></i>PPPoE</span>'
                : '<span class="badge bg-info text-dark"><i class="bi bi-diagram-2 me-1"></i>Estática (Queue)</span>';

            $targetStr = ($row['tipo_conexion'] === 'pppoe')
                ? 'User: <strong>' . htmlspecialchars($row['pppoe_usuario'] ?? 'N/A') . '</strong>'
                : 'IP: <strong>' . htmlspecialchars($row['ip_cliente'] ?? 'N/A') . '</strong>';

            $estadoBadge = ($row['estado'] == 1)
                ? '<span class="badge bg-success">Monitoreando</span>'
                : '<span class="badge bg-secondary">Inactivo</span>';

            $rxBps = intval($row['ultimo_rx'] ?? 0);
            $txBps = intval($row['ultimo_tx'] ?? 0);
            $rxMbps = round($rxBps / 1000000, 2);
            $txMbps = round($txBps / 1000000, 2);

            $lecturaHtml = '
                <div class="small">
                    <span class="text-success me-2"><i class="bi bi-arrow-down-short"></i>' . $rxMbps . ' Mbps</span>
                    <span class="text-primary"><i class="bi bi-arrow-up-short"></i>' . $txMbps . ' Mbps</span>
                </div>
            ';

            $acciones = '
                <button class="btn btn-sm btn-info text-white" onclick="verDetallesCliente(' . $id . ')" title="Ver consumo y gráfica">
                    <i class="bi bi-graph-up"></i>
                </button>
                <button class="btn btn-sm btn-warning text-white" onclick="editarCliente(' . $id . ')" title="Editar">
                    <i class="bi bi-pencil-square"></i>
                </button>
                <button class="btn btn-sm btn-danger btn-delete" onclick="eliminarCliente(' . $id . ')" title="Eliminar">
                    <i class="bi bi-trash"></i>
                </button>
            ';

            $array[] = [
                "id" => $id,
                "nombre_cliente" => htmlspecialchars($row['nombre_cliente']),
                "tipo_conexion" => $tipoLabel,
                "target" => $targetStr,
                "mikrotik_nombre" => htmlspecialchars($row['mikrotik_nombre']),
                "ultimo_consumo" => $lecturaHtml,
                "estado" => $estadoBadge,
                "acciones" => $acciones
            ];
        }

        echo json_encode(["status" => "success", "data" => $array]);
    }

    public function obtener() {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        if ($id > 0) {
            $cliente = $this->dao->obtenerPorId($id);
            if ($cliente) {
                echo json_encode(["status" => "success", "data" => $cliente]);
            } else {
                echo json_encode(["status" => "error", "message" => "Cliente no encontrado"]);
            }
        } else {
            echo json_encode(["status" => "error", "message" => "ID no válido"]);
        }
    }

    public function guardar() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = isset($_POST['id']) && !empty($_POST['id']) ? intval($_POST['id']) : 0;
            $nombre = isset($_POST['nombre_cliente']) ? trim($_POST['nombre_cliente']) : '';
            $tipo = isset($_POST['tipo_conexion']) ? trim($_POST['tipo_conexion']) : 'estatica';
            $ip = isset($_POST['ip_cliente']) ? trim($_POST['ip_cliente']) : null;
            $pppoe = isset($_POST['pppoe_usuario']) ? trim($_POST['pppoe_usuario']) : null;
            $mikrotik_id = isset($_POST['mikrotik_id']) ? intval($_POST['mikrotik_id']) : 0;
            $estado = isset($_POST['estado']) ? intval($_POST['estado']) : 1;

            if (empty($nombre) || $mikrotik_id <= 0) {
                echo json_encode(["status" => "error", "message" => "El nombre del cliente y el MikroTik son obligatorios."]);
                return;
            }

            if ($tipo === 'estatica' && empty($ip)) {
                echo json_encode(["status" => "error", "message" => "Para conexión estática, la IP es obligatoria."]);
                return;
            }

            if ($tipo === 'pppoe' && empty($pppoe)) {
                echo json_encode(["status" => "error", "message" => "Para conexión PPPoE, el usuario es obligatorio."]);
                return;
            }

            $dto = new ClienteMonitorDTO();
            $dto->setNombreCliente($nombre);
            $dto->setTipoConexion($tipo);
            $dto->setIpCliente($ip);
            $dto->setPppoeUsuario($pppoe);
            $dto->setMikrotikId($mikrotik_id);
            $dto->setEstado($estado);

            if ($id > 0) {
                $dto->setId($id);
                $res = $this->dao->actualizar($dto);
                $msg = "Cliente actualizado correctamente";
            } else {
                $res = $this->dao->insertar($dto);
                $msg = "Cliente registrado para monitoreo correctamente";
            }

            if ($res) {
                echo json_encode(["status" => "success", "message" => $msg]);
            } else {
                echo json_encode(["status" => "error", "message" => "Error al guardar el cliente"]);
            }
        }
    }

    public function eliminar() {
        $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
        if ($id > 0) {
            $res = $this->dao->eliminar($id);
            if ($res) {
                echo json_encode(["status" => "success", "message" => "Cliente eliminado del monitoreo correctamente"]);
            } else {
                echo json_encode(["status" => "error", "message" => "Error al eliminar el cliente"]);
            }
        } else {
            echo json_encode(["status" => "error", "message" => "ID no válido"]);
        }
    }

    public function historico() {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        $horas = isset($_GET['horas']) ? floatval($_GET['horas']) : 168; // 7 días max
        if ($horas <= 0) $horas = 168;
        if ($horas > 168) $horas = 168; // Forzar máximo 7 días

        if ($id > 0) {
            $historico = $this->dao->obtenerHistoricoTrafico($id, $horas);
            $cliente = $this->dao->obtenerPorId($id);

            echo json_encode([
                "status" => "success",
                "cliente" => $cliente,
                "horas" => $horas,
                "data" => $historico
            ]);
        } else {
            echo json_encode(["status" => "error", "message" => "ID de cliente inválido"]);
        }
    }

    public function topConsumo() {
        $horas = isset($_GET['horas']) ? floatval($_GET['horas']) : 24;
        if ($horas <= 0) $horas = 24;
        if ($horas > 168) $horas = 168; // Máximo 7 días

        $limit = isset($_GET['limite']) ? intval($_GET['limite']) : 50;
        if ($limit <= 0) $limit = 50;

        $top = $this->dao->obtenerTopConsumoClientes($horas, $limit);
        echo json_encode([
            "status" => "success",
            "horas" => $horas,
            "total" => count($top),
            "data" => $top
        ]);
    }

    public function traficoTiempoReal() {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        if ($id <= 0) {
            echo json_encode(["status" => "error", "message" => "ID de cliente requerido"]);
            return;
        }

        $cliente = $this->dao->obtenerPorId($id);
        if (!$cliente) {
            echo json_encode(["status" => "error", "message" => "Cliente no encontrado"]);
            return;
        }

        $mk = $this->mkDao->obtenerPorId($cliente['mikrotik_id']);
        if (!$mk) {
            echo json_encode(["status" => "error", "message" => "MikroTik no encontrado"]);
            return;
        }

        $res = MikroTikApi::obtenerTraficoRealtimeCliente(
            $mk['ip_address'],
            $mk['usuario'],
            $mk['password'],
            $mk['puerto_api'],
            $cliente['tipo_conexion'],
            $cliente['ip_cliente'],
            $cliente['pppoe_usuario'],
            $cliente['nombre_cliente']
        );

        echo json_encode([
            "status" => "success",
            "cliente_id" => $id,
            "nombre" => $cliente['nombre_cliente'],
            "data" => $res
        ]);
    }

    public function sincronizarQueues() {
        $mikrotik_id = isset($_GET['mikrotik_id']) ? intval($_GET['mikrotik_id']) : 0;
        $tipo = isset($_GET['tipo']) ? trim($_GET['tipo']) : 'estatica';

        if ($mikrotik_id <= 0) {
            echo json_encode(["status" => "error", "message" => "ID de MikroTik inválido"]);
            return;
        }

        $mk = $this->mkDao->obtenerPorId($mikrotik_id);
        if (!$mk) {
            echo json_encode(["status" => "error", "message" => "MikroTik no encontrado"]);
            return;
        }

        if ($tipo === 'pppoe') {
            $res = MikroTikApi::listarPPPoESecretsActivos($mk['ip_address'], $mk['usuario'], $mk['password'], $mk['puerto_api']);
        } else {
            $res = MikroTikApi::listarSimpleQueues($mk['ip_address'], $mk['usuario'], $mk['password'], $mk['puerto_api']);
        }

        echo json_encode($res);
    }
}
