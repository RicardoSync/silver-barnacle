<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["status" => "error", "message" => "Sesión expirada"]);
    exit;
}

require_once __DIR__ . '/../DAO/WhatsappConfigDAO.php';
require_once __DIR__ . '/../DTO/WhatsappConfigDTO.php';
require_once __DIR__ . '/../includes/whatsapp_helper.php';

$action = isset($_GET['action']) ? $_GET['action'] : '';
$controller = new WhatsappConfigController();

switch ($action) {
    case 'obtener':
        $controller->obtener();
        break;
    case 'guardar':
        $controller->guardar();
        break;
    case 'enviar_prueba':
        $controller->enviarPrueba();
        break;
    case 'estado':
        $controller->estado();
        break;
    case 'qr':
        $controller->qr();
        break;
    case 'crear_instancia':
        $controller->crearInstancia();
        break;
    case 'desconectar':
        $controller->desconectar();
        break;
    default:
        echo json_encode(["status" => "error", "message" => "Acción no válida"]);
}

class WhatsappConfigController {
    private $dao;

    public function __construct() {
        $this->dao = new WhatsappConfigDAO();
    }

    public function obtener() {
        $config = $this->dao->obtener();
        if ($config) {
            echo json_encode(["status" => "success", "data" => $config]);
        } else {
            echo json_encode(["status" => "error", "message" => "No se pudo obtener la configuración"]);
        }
    }

    public function guardar() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;

        $url = evolutionBaseUrl($_POST['waha_url'] ?? '');
        $instancia = trim($_POST['api_secret'] ?? '');
        if ($url === '' || $instancia === '') {
            echo json_encode(["status" => "error", "message" => "La URL del servidor y el nombre de la instancia son obligatorios"]);
            return;
        }

        $dto = new WhatsappConfigDTO();
        $dto->setWahaApiKey(trim($_POST['waha_api_key'] ?? ''));
        $dto->setWahaUrl($url);
        $dto->setApiSecret($instancia);
        $dto->setActivo(isset($_POST['activo']) && $_POST['activo'] == '1' ? 1 : 0);

        if ($this->dao->actualizar($dto)) {
            echo json_encode(["status" => "success", "message" => "Configuración actualizada correctamente"]);
        } else {
            echo json_encode(["status" => "error", "message" => "Error al actualizar la configuración"]);
        }
    }

    // Lee la configuración guardada y valida que esté completa
    private function cfg() {
        $c = $this->dao->obtener();
        if (!$c || empty($c['waha_url']) || empty($c['api_secret'])) {
            echo json_encode(["status" => "error", "message" => "Primero guarda la URL del servidor y el nombre de la instancia"]);
            exit;
        }
        return $c;
    }

    private function errorEvolution($code, $body, $raw, $err) {
        if ($code == 0) return "No se pudo conectar con Evolution API: " . $err;
        if ($code == 401 || $code == 403) return "API Key inválida (HTTP $code)";
        $msg = $body['response']['message'] ?? $body['message'] ?? $raw;
        if (is_array($msg)) $msg = implode(' ', array_map(fn($m) => is_array($m) ? json_encode($m) : $m, $msg));
        return "Evolution API (HTTP $code): " . $msg;
    }

    public function estado() {
        $c = $this->cfg();
        $inst = rawurlencode($c['api_secret']);
        [$code, $body, $raw, $err] = evolutionRequest($c['waha_url'], $c['waha_api_key'], 'GET', "/instance/connectionState/$inst");

        if ($code == 404) {
            echo json_encode(["status" => "success", "state" => "not_found", "instance" => $c['api_secret']]);
            return;
        }
        if ($code != 200) {
            echo json_encode(["status" => "error", "message" => $this->errorEvolution($code, $body, $raw, $err)]);
            return;
        }
        $state = $body['instance']['state'] ?? $body['state'] ?? 'unknown';
        echo json_encode(["status" => "success", "state" => $state, "instance" => $c['api_secret']]);
    }

    public function qr() {
        $c = $this->cfg();
        $inst = rawurlencode($c['api_secret']);
        [$code, $body, $raw, $err] = evolutionRequest($c['waha_url'], $c['waha_api_key'], 'GET', "/instance/connect/$inst", null, 20);

        if ($code == 404) {
            echo json_encode(["status" => "not_found", "message" => "La instancia '{$c['api_secret']}' no existe en Evolution API"]);
            return;
        }
        if ($code != 200) {
            echo json_encode(["status" => "error", "message" => $this->errorEvolution($code, $body, $raw, $err)]);
            return;
        }
        // Si ya está conectada Evolution devuelve {instance:{state:'open'}} sin QR
        if (($body['instance']['state'] ?? '') === 'open') {
            echo json_encode(["status" => "success", "state" => "open"]);
            return;
        }
        $base64 = $body['base64'] ?? ($body['qrcode']['base64'] ?? null);
        if ($base64 && strpos($base64, 'data:image') !== 0) {
            $base64 = 'data:image/png;base64,' . $base64;
        }
        echo json_encode([
            "status" => "success",
            "state" => "connecting",
            "qr" => $base64,
            "pairingCode" => $body['pairingCode'] ?? null,
        ]);
    }

    public function crearInstancia() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $c = $this->cfg();
        [$code, $body, $raw, $err] = evolutionRequest($c['waha_url'], $c['waha_api_key'], 'POST', "/instance/create", [
            "instanceName" => $c['api_secret'],
            "qrcode" => true,
            "integration" => "WHATSAPP-BAILEYS",
        ], 20);

        if ($code != 200 && $code != 201) {
            echo json_encode(["status" => "error", "message" => $this->errorEvolution($code, $body, $raw, $err)]);
            return;
        }
        $base64 = $body['qrcode']['base64'] ?? null;
        echo json_encode([
            "status" => "success",
            "message" => "Instancia creada",
            "qr" => $base64,
            "pairingCode" => $body['qrcode']['pairingCode'] ?? null,
        ]);
    }

    public function desconectar() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $c = $this->cfg();
        $inst = rawurlencode($c['api_secret']);
        [$code, $body, $raw, $err] = evolutionRequest($c['waha_url'], $c['waha_api_key'], 'DELETE', "/instance/logout/$inst");

        if ($code == 200 || $code == 201) {
            echo json_encode(["status" => "success", "message" => "Sesión de WhatsApp cerrada"]);
        } else {
            echo json_encode(["status" => "error", "message" => $this->errorEvolution($code, $body, $raw, $err)]);
        }
    }

    public function enviarPrueba() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        $telefono = $_POST['telefono'] ?? '';
        if (empty($telefono)) {
            echo json_encode(["status" => "error", "message" => "El número de teléfono es requerido"]);
            return;
        }

        try {
            $con = (new Conexion())->conectar();
            $mensaje = "¡Hola! Este es un mensaje de prueba desde tu sistema de Monitoreo WISP. Si recibes esto, tu conexión con Evolution API está funcionando correctamente. ✅";
            $res = enviarNotificacionCustomWhatsApp($con, $telefono, $mensaje);

            if ($res['success']) {
                echo json_encode(["status" => "success", "message" => "Mensaje enviado exitosamente a $telefono"]);
            } else {
                echo json_encode(["status" => "error", "message" => $res['error']]);
            }
        } catch (\Exception $e) {
            echo json_encode(["status" => "error", "message" => "Excepción: " . $e->getMessage()]);
        }
    }
}
?>
