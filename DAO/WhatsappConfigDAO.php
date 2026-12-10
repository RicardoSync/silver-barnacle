<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../DTO/WhatsappConfigDTO.php';

class WhatsappConfigDAO {
    private $conexion;

    public function __construct() {
        $con = new Conexion();
        $this->conexion = $con->conectar();
    }

    public function obtener() {
        $stmt = $this->conexion->prepare("SELECT * FROM whatsapp_config WHERE id = 1");
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function actualizar(WhatsappConfigDTO $dto) {
        try {
            // url_sistema / enlaces_publicos_activos no se tocan (no se usan con Evolution API)
            $stmt = $this->conexion->prepare("
                UPDATE whatsapp_config 
                SET waha_api_key = :waha_api_key, 
                    waha_url = :waha_url, 
                    api_secret = :api_secret, 
                    activo = :activo 
                WHERE id = 1
            ");

            $stmt->bindValue(":waha_api_key", $dto->getWahaApiKey());
            $stmt->bindValue(":waha_url", $dto->getWahaUrl());
            $stmt->bindValue(":api_secret", $dto->getApiSecret());
            $stmt->bindValue(":activo", (int)$dto->getActivo(), PDO::PARAM_INT);

            return $stmt->execute();
        } catch (PDOException $e) {
            return false;
        }
    }
}
?>
