<?php

/*
 * Evolution API — mapeo de columnas de whatsapp_config:
 *   waha_url     => URL del servidor Evolution (ej. https://evo.midominio.com)
 *   waha_api_key => API Key (header "apikey")
 *   api_secret   => Nombre de la instancia
 */

// Devuelve la URL base del servidor Evolution. Acepta también valores antiguos
// que incluyan el endpoint completo (ej. https://evo.com/message/sendText).
function evolutionBaseUrl($url) {
    $url = trim((string)$url);
    $url = preg_replace('#/(message|instance|chat)/.*$#i', '', $url);
    return rtrim($url, '/');
}

// Petición genérica a Evolution API. Devuelve [httpCode, bodyDecodificado, bodyCrudo, curlError]
function evolutionRequest($baseUrl, $apiKey, $method, $path, $payload = null, $timeout = 10) {
    $ch = curl_init(evolutionBaseUrl($baseUrl) . $path);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json', 'apikey: ' . $apiKey]);
    if ($payload !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, json_decode((string)$raw, true), $raw, $err];
}

// mejora 1 de septiembre 2025.
function generarLinkReciboPublico($conn, $id_recibo) {
    // 1. Validar si los enlaces están activos globalmente
    $sql = "SELECT url_sistema, api_secret, enlaces_publicos_activos FROM whatsapp_config WHERE id = 1 LIMIT 1";
    $res = $conn->query($sql);
    $conf = $res->fetch_assoc();
    
    // Si la configuración dice que están desactivados, retorno null de inmediato
    if (!$conf || $conf['enlaces_publicos_activos'] == 0 || empty($conf['url_sistema'])) {
        return null;
    }

    $baseUrl = rtrim($conf['url_sistema'], '/') . '/';
    return $baseUrl . "controllers/GenerarTicket.php?id=" . $id_recibo . "&auth_token=" . $conf['api_secret'];
}
// mejora 24 de marzo 2026.
function enviarNotificacionWhatsApp($conn, $telefono, $slug, $variables = [], $urlPdf = null) {
    
    // 1. OBTENER CONFIGURACIÓN DESDE LA BASE DE DATOS
    // Ya no usamos variables fijas, leemos de la tabla whatsapp_config
    $sqlConfig = "SELECT * FROM whatsapp_config WHERE id = 1 LIMIT 1";
    $resConfig = $conn->query($sqlConfig);
    $config = $resConfig->fetch_assoc();

    // Validaciones
    if (!$config || $config['activo'] == 0) {
        return ["success" => false, "error" => "WhatsApp desactivado en BD"];
    }
    
    // Asignamos variables desde la BD
    $wahaApiKey = $config['waha_api_key']; 
    $wahaUrl    = $config['waha_url'];

    // 2. OBTENER PLANTILLA
    $stmt = $conn->prepare("SELECT mensaje FROM whatsapp_plantillas WHERE slug = ? LIMIT 1");
    $stmt->bind_param("s", $slug);
    $stmt->execute();
    $plantilla = $stmt->get_result()->fetch_assoc();

    if (!$plantilla) {
        return ["success" => false, "error" => "No existe plantilla: $slug"];
    }

    // 3. REEMPLAZAR VARIABLES
    $mensajeFinal = $plantilla['mensaje'];
    foreach ($variables as $clave => $valor) {
        $mensajeFinal = str_replace($clave, $valor, $mensajeFinal);
    }
    
    if ($urlPdf) {
        $mensajeFinal .= "\n\n📄 Descarga tu comprobante aquí:\n" . $urlPdf;
    }

    // 4. LIMPIEZA DE NÚMERO
    $telefono = preg_replace('/[^0-9]/', '', $telefono); 
    
    if (strlen($telefono) == 10) {
        $telefono = "521" . $telefono;
    } elseif (strlen($telefono) == 12 && substr($telefono, 0, 2) == "52") {
         $numero = substr($telefono, 2);
         $telefono = "521" . $numero;
    }

    // 5. ENVIAR A EVOLUTION API
    $payload = [
        "number" => $telefono,
        "text" => $mensajeFinal
    ];

    $url = evolutionBaseUrl($wahaUrl) . "/message/sendText/" . rawurlencode(trim($config['api_secret']));

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5); 
    
    $headers = [
        'Content-Type: application/json',
        'apikey: ' . $wahaApiKey
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $respuesta = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode == 201 || $httpCode == 200) {
        return ["success" => true, "msg" => "Enviado por Evolution API"];
    } else {
        return ["success" => false, "error" => "Error Evolution API ($httpCode): " . $respuesta . " " . $curlError];
    }
}

// mejora 8 de marzo 2026.
function enviarNotificacionCustomWhatsApp($conn, $telefono, $mensaje) {
    // 1. OBTENER CONFIGURACIÓN DESDE LA BASE DE DATOS
    $sqlConfig = "SELECT * FROM whatsapp_config WHERE id = 1 LIMIT 1";
    if ($conn instanceof PDO) {
        $resConfig = $conn->query($sqlConfig);
        $config = $resConfig->fetch(PDO::FETCH_ASSOC);
    } else {
        $resConfig = $conn->query($sqlConfig);
        $config = $resConfig->fetch_assoc();
    }

    if (!$config || $config['activo'] == 0) {
        return ["success" => false, "error" => "WhatsApp desactivado en BD"];
    }
    
    $wahaApiKey = $config['waha_api_key']; 
    $wahaUrl    = $config['waha_url'];

    // 2. LIMPIEZA DE NÚMERO
    $telefono = preg_replace('/[^0-9]/', '', $telefono); 
    if (strlen($telefono) == 10) {
        $telefono = "521" . $telefono;
    } elseif (strlen($telefono) == 12 && substr($telefono, 0, 2) == "52") {
         $numero = substr($telefono, 2);
         $telefono = "521" . $numero;
    }
    // 3. ENVIAR A EVOLUTION API
    $payload = [
        "number" => $telefono,
        "text" => $mensaje
    ];

    $url = evolutionBaseUrl($wahaUrl) . "/message/sendText/" . rawurlencode(trim($config['api_secret']));

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5); 
    
    $headers = [
        'Content-Type: application/json',
        'apikey: ' . $wahaApiKey
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    $respuesta = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($httpCode == 201 || $httpCode == 200) {
        return ["success" => true, "msg" => "Enviado por Evolution API"];
    } else {
        return ["success" => false, "error" => "Error Evolution API ($httpCode): " . $respuesta . " " . $curlError];
    }
}
?>