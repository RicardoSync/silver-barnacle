<?php
require_once __DIR__ . '/../vendor/autoload.php';
use RouterOS\Client;
use RouterOS\Config;
use RouterOS\Query;

class MikroTikApi {

    /**
     * Obtiene la instancia del cliente API
     */
    // mejora 20 de abril 2026.
    private static function getClient($host, $user, $pass, $port, $timeout = 5) {
        $config = new Config([
            'host' => $host,
            'user' => $user,
            'pass' => $pass,
            'port' => intval($port),
            'timeout' => $timeout,
        ]);
        return new Client($config);
    }

    // mejora 7 de mayo 2026.
    public static function ejecutarAccion($host, $user, $pass, $port, $ip_cliente, $nombre, $accion, $tipo_conexion = 'estatica', $pppoe_usuario = null) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos de acceso al Router (Host o Usuario vacíos)'];
        }
        if ($tipo_conexion == 'estatica' && empty($ip_cliente)) {
            return ['success' => false, 'msg' => 'Falta la IP del cliente para conexión Estática'];
        }
        if ($tipo_conexion == 'pppoe' && empty($pppoe_usuario)) {
            return ['success' => false, 'msg' => 'Falta el Usuario PPPoE para ejecutar la acción'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port);

            if ($tipo_conexion == 'pppoe') {
                // Suspender o Activar secreto
                $secreto = $client->query((new Query('/ppp/secret/print'))->where('name', $pppoe_usuario))->read();
                if (!empty($secreto)) {
                    $disabled = ($accion == 'suspender') ? 'yes' : 'no';
                    $client->query((new Query('/ppp/secret/set'))->equal('.id', $secreto[0]['.id'])->equal('disabled', $disabled))->read();
                } else {
                    return ['success' => false, 'msg' => 'El secreto PPPoE no existe en el router'];
                }

                if ($accion == 'suspender') {
                    // Remover sesión activa
                    $activas = $client->query((new Query('/ppp/active/print'))->where('name', $pppoe_usuario))->read();
                    foreach ($activas as $activa) {
                        $client->query((new Query('/ppp/active/remove'))->equal('.id', $activa['.id']))->read();
                    }
                }
            } else {
                if ($accion == 'suspender') {
                    // Agregar a address-list
                    $existe = $client->query((new Query('/ip/firewall/address-list/print'))->where('address', $ip_cliente)->where('list', 'corte'))->read();
                    if (empty($existe)) {
                        $client->query((new Query('/ip/firewall/address-list/add'))
                            ->equal('address', $ip_cliente)
                            ->equal('list', 'corte')
                            ->equal('comment', $nombre))->read();
                    }
                } else {
                    // Remover de address-list
                    $listas = $client->query((new Query('/ip/firewall/address-list/print'))->where('address', $ip_cliente)->where('list', 'corte'))->read();
                    foreach ($listas as $item) {
                        $client->query((new Query('/ip/firewall/address-list/remove'))->equal('.id', $item['.id']))->read();
                    }
                }
            }

            return ['success' => true, 'msg' => 'Comando ejecutado correctamente'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión: ' . $e->getMessage()];
        }
    }

    // mejora 1 de marzo 2026.
    public static function probarConexion($host, $user, $pass, $port) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos (IP o Usuario)'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            $identity = $client->query(new Query('/system/identity/print'))->read();
            if (!empty($identity)) {
                return ['success' => true, 'msg' => '¡Conexión API Exitosa! Identidad: ' . $identity[0]['name']];
            }
            return ['success' => false, 'msg' => 'Conexión realizada, pero no se pudo leer la identidad.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Fallo de Red/Puerto: ' . $e->getMessage()];
        }
    }

    // mejora 5 de marzo 2026.
    public static function instalarReglasFirewall($host, $user, $pass, $port) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos (IP o Usuario)'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port);
            
            $checkCorte = $client->query((new Query('/ip/firewall/filter/print'))->where('comment', 'corteDeInternet'))->read();
            
            if (empty($checkCorte)) {
                $client->query((new Query('/ip/firewall/filter/add'))
                    ->equal('chain', 'forward')
                    ->equal('action', 'drop')
                    ->equal('src-address-list', 'corte')
                    ->equal('comment', 'corteDeInternet'))->read();
                    
                $client->query((new Query('/ip/firewall/filter/add'))
                    ->equal('chain', 'forward')
                    ->equal('action', 'drop')
                    ->equal('dst-address-list', 'corte')
                    ->equal('comment', 'corteDeInternet'))->read();

                return ['success' => true, 'msg' => 'Las reglas de Corte han sido instaladas con éxito.'];
            }

            return ['success' => true, 'msg' => 'Las reglas de Corte ya existían previamente en este router.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Fallo de Red/API: ' . $e->getMessage()];
        }
    }

    // NUEVO MÉTODO: Sincronizar Cliente (Reemplaza a ejecutarComandoPersonalizado)
    // mejora 20 de abril 2026.
    public static function sincronizarCliente($host, $user, $pass, $port, $cliente) {
        if (empty($host) || empty($user) || empty($cliente)) {
            return ['success' => false, 'msg' => 'Faltan datos (Host, Usuario o Cliente vacíos)'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 10);
            
            if ($cliente->tipo_conexion == 'pppoe') {
                if (empty($cliente->pppoe_usuario) || empty($cliente->pppoe_password)) {
                    return ['success' => false, 'msg' => 'Faltan credenciales PPPoE (Usuario/Contraseña).'];
                }
                
                $secreto = $client->query((new Query('/ppp/secret/print'))->where('name', $cliente->pppoe_usuario))->read();
                
                if (!empty($secreto) && !isset($secreto[0]['!trap'])) {
                    $q = (new Query('/ppp/secret/set'))
                        ->equal('.id', $secreto[0]['.id'])
                        ->equal('password', $cliente->pppoe_password)
                        ->equal('profile', $cliente->nombre_paquete)
                        ->equal('comment', $cliente->nombre_completo)
                        ->equal('service', 'pppoe');
                    $res = $client->query($q)->read();
                    if (isset($res[0]['!trap'])) {
                        return ['success' => false, 'msg' => 'Error API (PPPoE Set): ' . $res[0]['message']];
                    }
                } else {
                    $q = (new Query('/ppp/secret/add'))
                        ->equal('name', $cliente->pppoe_usuario)
                        ->equal('password', $cliente->pppoe_password)
                        ->equal('profile', $cliente->nombre_paquete)
                        ->equal('comment', $cliente->nombre_completo)
                        ->equal('service', 'pppoe')
                        ->equal('disabled', 'no');
                    $res = $client->query($q)->read();
                    if (isset($res[0]['!trap'])) {
                        return ['success' => false, 'msg' => 'Error API (PPPoE Add): ' . $res[0]['message']];
                    }
                }
                
                // Remover sesión activa si existe
                $activas = $client->query((new Query('/ppp/active/print'))->where('name', $cliente->pppoe_usuario))->read();
                if (!empty($activas) && !isset($activas[0]['!trap'])) {
                    foreach ($activas as $activa) {
                        $client->query((new Query('/ppp/active/remove'))->equal('.id', $activa['.id']))->read();
                    }
                }
                
            } else {
                // Estática - Simple Queue
                $ipTarget = $cliente->ip_cliente . "/32";
                $maxLimit = $cliente->velocidad_subida . "/" . $cliente->velocidad_bajada;
                $comentario = $cliente->nombre_completo;
                
                $queryQueue = (new Query('/queue/simple/print'))
                    ->where('target', $ipTarget)
                    ->equal('.proplist', '.id');
                $queue = $client->query($queryQueue)->read();
                
                if (!empty($queue) && !isset($queue[0]['!trap'])) {
                    $q = (new Query('/queue/simple/set'))
                        ->equal('.id', $queue[0]['.id'])
                        ->equal('name', $comentario)
                        ->equal('max-limit', $maxLimit);
                        
                    if (!empty($cliente->burst_limit)) $q->equal('burst-limit', $cliente->burst_limit);
                    if (!empty($cliente->burst_threshold)) $q->equal('burst-threshold', $cliente->burst_threshold);
                    if (!empty($cliente->burst_time)) $q->equal('burst-time', $cliente->burst_time);
                    if (!empty($cliente->limit_at)) $q->equal('limit-at', $cliente->limit_at);

                    $res = $client->query($q)->read();
                    if (isset($res[0]['!trap'])) {
                        return ['success' => false, 'msg' => 'Error API (Queue Set): ' . $res[0]['message']];
                    }
                } else {
                    $q = (new Query('/queue/simple/add'))
                        ->equal('name', $comentario)
                        ->equal('target', $ipTarget)
                        ->equal('max-limit', $maxLimit);
                        
                    if (!empty($cliente->burst_limit)) $q->equal('burst-limit', $cliente->burst_limit);
                    if (!empty($cliente->burst_threshold)) $q->equal('burst-threshold', $cliente->burst_threshold);
                    if (!empty($cliente->burst_time)) $q->equal('burst-time', $cliente->burst_time);
                    if (!empty($cliente->limit_at)) $q->equal('limit-at', $cliente->limit_at);

                    $res = $client->query($q)->read();
                    if (isset($res[0]['!trap'])) {
                        return ['success' => false, 'msg' => 'Error API (Queue Add): ' . $res[0]['message']];
                    }
                }
            }

            return ['success' => true, 'msg' => 'Sincronización exitosa'];

        } catch (Exception $e) {
            $errorMsg = $e->getMessage();
            if (strpos(strtolower($errorMsg), 'already have') !== false || strpos(strtolower($errorMsg), 'already exists') !== false) {
                return ['success' => false, 'msg' => 'El cliente ya tiene una cola con ese nombre o IP en el router.'];
            }
            return ['success' => false, 'msg' => 'Fallo crítico de conexión: ' . $errorMsg];
        }
    }

    // NUEVO MÉTODO: Procesar Masivo (Reemplaza a ejecutarComandoPersonalizado para red masiva)
    // mejora 23 de noviembre 2025.
    public static function procesarRedMasiva($host, $user, $pass, $port, $listaClientes, $nuevo_estado) {
        if (empty($host) || empty($user) || empty($listaClientes)) {
            return ['success' => false, 'msg' => 'Faltan datos para proceso masivo'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 30);
            
            foreach ($listaClientes as $c) {
                if ($c['tipo_conexion'] == 'pppoe') {
                    $u = $c['pppoe_usuario'];
                    if (!empty($u)) {
                        $secretos = $client->query((new Query('/ppp/secret/print'))->where('name', $u))->read();
                        if (!empty($secretos)) {
                            if ($nuevo_estado == 3) {
                                // Suspender
                                $client->query((new Query('/ppp/secret/set'))->equal('.id', $secretos[0]['.id'])->equal('disabled', 'yes'))->read();
                                $activas = $client->query((new Query('/ppp/active/print'))->where('name', $u))->read();
                                foreach ($activas as $activa) {
                                    $client->query((new Query('/ppp/active/remove'))->equal('.id', $activa['.id']))->read();
                                }
                            } else {
                                // Activar
                                $client->query((new Query('/ppp/secret/set'))->equal('.id', $secretos[0]['.id'])->equal('disabled', 'no'))->read();
                            }
                        }
                    }
                } else {
                    $ip = $c['ip_cliente'];
                    if (!empty($ip)) {
                        if ($nuevo_estado == 3) {
                            $existe = $client->query((new Query('/ip/firewall/address-list/print'))->where('address', $ip)->where('list', 'corte'))->read();
                            if (empty($existe)) {
                                $client->query((new Query('/ip/firewall/address-list/add'))
                                    ->equal('address', $ip)
                                    ->equal('list', 'corte')
                                    ->equal('comment', $c['nombre_completo']))->read();
                            }
                        } else {
                            $listas = $client->query((new Query('/ip/firewall/address-list/print'))->where('address', $ip)->where('list', 'corte'))->read();
                            foreach ($listas as $item) {
                                $client->query((new Query('/ip/firewall/address-list/remove'))->equal('.id', $item['.id']))->read();
                            }
                        }
                    }
                }
            }

            return ['success' => true, 'msg' => 'Proceso masivo completado'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Fallo crítico en proceso masivo: ' . $e->getMessage()];
        }
    }


    // mejora 23 de abril 2026.
    public static function listarSimpleQueues($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 15);
            
            // Optimización vital: Solicitamos únicamente los campos requeridos (.proplist)
            // incluyendo comment para preservar los comentarios de cada cola.
            $query = new Query('/queue/simple/print');
            $query->equal('.proplist', '.id,name,target,comment,disabled,dynamic');
            $salida = $client->query($query)->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'msg' => 'El router no tiene Simple Queues configuradas'];
            }

            $queues = [];
            foreach ($salida as $item) {
                if (isset($item['!trap'])) continue;

                // Omitir colas dinámicas (p.ej. generadas por Hotspot o PPPoE) y colas deshabilitadas
                if (isset($item['dynamic']) && $item['dynamic'] === 'true') continue;
                if (isset($item['disabled']) && $item['disabled'] === 'true') continue;

                if (isset($item['name']) && isset($item['target'])) {
                    $rawNombre = trim($item['name']);
                    $rawTarget = trim($item['target']);
                    $rawComment = isset($item['comment']) ? trim($item['comment']) : '';
                    $ipLimpia = explode('/', $rawTarget)[0]; 

                    if (strtoupper($rawNombre) === 'PARENT' || empty($rawNombre) || empty($ipLimpia)) continue;

                    // Convertir explícitamente cadenas a UTF-8 válido para evitar fallos silenciosos de json_encode
                    $nombre = mb_convert_encoding($rawNombre, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
                    $comentario = mb_convert_encoding($rawComment, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');

                    $queues[] = [
                        'nombre' => $nombre,
                        'ip' => $ipLimpia,
                        'comentario' => $comentario
                    ];
                }
            }
            
            return [
                'success' => true, 
                'data' => $queues,
                'total' => count($queues)
            ];

        } catch (\Throwable $e) {
            return ['success' => false, 'msg' => 'Fallo crítico de conexión API: ' . $e->getMessage()];
        }
    }

    // mejora 25 de enero 2026.
    public static function verificarPuerto($host, $port, $timeout = 3) {
        $connection = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (is_resource($connection)) {
            fclose($connection);
            return true;
        }
        return false;
    }    

    // mejora 13 de abril 2026.
    public static function obtenerRecursos($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 10);
            $salida = $client->query(new Query('/system/resource/print'))->read();

            $data = [
                'cpu' => 0,
                'free_mem' => '0MiB',
                'total_mem' => '0MiB',
                'raw_free_mem' => 0,
                'raw_total_mem' => 0,
                'uptime' => '0h0m0s',
                'version' => 'N/A',
                'board_name' => 'N/A',
                'architecture' => 'N/A',
                'cpu_count' => '1',
                'free_hdd' => '0MiB',
                'total_hdd' => '0MiB'
            ];

            if (empty($salida)) return ['success' => false, 'msg' => 'Salida vacía del router'];

            $res = $salida[0];
            if (isset($res['cpu-load'])) $data['cpu'] = intval($res['cpu-load']);
            if (isset($res['free-memory'])) {
                $data['free_mem'] = round($res['free-memory'] / 1048576, 1) . 'MiB';
                $data['raw_free_mem'] = intval($res['free-memory']);
            }
            if (isset($res['total-memory'])) {
                $data['total_mem'] = round($res['total-memory'] / 1048576, 1) . 'MiB';
                $data['raw_total_mem'] = intval($res['total-memory']);
            }
            if (isset($res['uptime'])) $data['uptime'] = $res['uptime'];
            if (isset($res['version'])) $data['version'] = $res['version'];
            if (isset($res['board-name'])) $data['board_name'] = $res['board-name'];
            if (isset($res['architecture-name'])) $data['architecture'] = $res['architecture-name'];
            if (isset($res['cpu-count'])) $data['cpu_count'] = $res['cpu-count'];
            if (isset($res['free-hdd-space'])) $data['free_hdd'] = round($res['free-hdd-space'] / 1048576, 1) . 'MiB';
            if (isset($res['total-hdd-space'])) $data['total_hdd'] = round($res['total-hdd-space'] / 1048576, 1) . 'MiB';

            return ['success' => true, 'data' => $data];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        }
    }

    // mejora 4 de enero 2026.
    public static function toggleFiltroAdultos($host, $user, $pass, $port, $ip_cliente, $nombre, $activo) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 10);

            if ($activo == 1) {
                $existe = $client->query((new Query('/ip/firewall/address-list/print'))->where('address', $ip_cliente)->where('list', 'filtro_adultos'))->read();
                if (empty($existe)) {
                    $client->query((new Query('/ip/firewall/address-list/add'))
                        ->equal('address', $ip_cliente)
                        ->equal('list', 'filtro_adultos')
                        ->equal('comment', "Filtro: {$nombre}"))->read();
                }
            } else {
                $listas = $client->query((new Query('/ip/firewall/address-list/print'))->where('address', $ip_cliente)->where('list', 'filtro_adultos'))->read();
                foreach ($listas as $item) {
                    $client->query((new Query('/ip/firewall/address-list/remove'))->equal('.id', $item['.id']))->read();
                }
            }

            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        }
    }

    // mejora 11 de noviembre 2025.
    public static function instalarReglasContenidoAdulto($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 10);
            
            $client->query((new Query('/ip/firewall/nat/add'))
                ->equal('chain', 'dstnat')
                ->equal('protocol', 'udp')
                ->equal('dst-port', '53')
                ->equal('src-address-list', 'filtro_adultos')
                ->equal('action', 'dst-nat')
                ->equal('to-addresses', '208.67.222.123')
                ->equal('to-ports', '53')
                ->equal('comment', 'MiWISPro - Filtro Adultos UDP'))->read();

            $client->query((new Query('/ip/firewall/nat/add'))
                ->equal('chain', 'dstnat')
                ->equal('protocol', 'tcp')
                ->equal('dst-port', '53')
                ->equal('src-address-list', 'filtro_adultos')
                ->equal('action', 'dst-nat')
                ->equal('to-addresses', '208.67.222.123')
                ->equal('to-ports', '53')
                ->equal('comment', 'MiWISPro - Filtro Adultos TCP'))->read();

            $client->query((new Query('/ip/firewall/filter/add'))
                ->equal('chain', 'forward')
                ->equal('protocol', 'tcp')
                ->equal('dst-port', '853')
                ->equal('src-address-list', 'filtro_adultos')
                ->equal('action', 'drop')
                ->equal('comment', 'MiWISPro - Bloquear DNS over TLS'))->read();

            return ['success' => true, 'msg' => 'Reglas de filtrado DNS instaladas con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión: ' . $e->getMessage()];
        }
    }

    // mejora 30 de noviembre 2025.
    public static function listarSesionesActivasPPPoE($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 60);
            $salida = $client->query(new Query('/ppp/active/print'))->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'msg' => 'No hay sesiones PPPoE activas'];
            }

            $sesiones = [];
            foreach ($salida as $item) {
                if (isset($item['name'])) {
                    $sesiones[] = [
                        'nombre' => $item['name'] ?? '',
                        'caller_id' => $item['caller-id'] ?? '',
                        'address' => $item['address'] ?? '',
                        'uptime' => $item['uptime'] ?? ''
                    ];
                }
            }
            
            return ['success' => true, 'data' => $sesiones];

        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Fallo de conexión o Timeout: ' . $e->getMessage()];
        }
    }

    // mejora 1 de mayo 2026.
    public static function removerSesionPPPoE($host, $user, $pass, $port, $pppoe_usuario) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            $activas = $client->query((new Query('/ppp/active/print'))->where('name', $pppoe_usuario))->read();
            foreach ($activas as $activa) {
                $client->query((new Query('/ppp/active/remove'))->equal('.id', $activa['.id']))->read();
            }
            
            return ['success' => true, 'msg' => 'Sesión removida correctamente.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión: ' . $e->getMessage()];
        }
    }

    // mejora 25 de diciembre 2025.
    public static function listarPPPoESecretsActivos($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 30); 
            // Optimización: traemos todos los secretos y filtramos en PHP para evitar Timeouts de la API
            $query = new Query('/ppp/secret/print');
            $query->equal('.proplist', '.id,name,password,profile,comment,disabled');
            $salida = $client->query($query)->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'msg' => 'El router no tiene secretos PPPoE configurados'];
            }

            $secrets = [];
            foreach ($salida as $item) {
                if (isset($item['name'])) {
                    if (isset($item['disabled']) && $item['disabled'] === 'true') {
                        continue;
                    }
                    $usuario = mb_convert_encoding($item['name'], 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
                    $password = mb_convert_encoding($item['password'] ?? '', 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
                    $profile = mb_convert_encoding($item['profile'] ?? 'default', 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
                    $comment = mb_convert_encoding($item['comment'] ?? '', 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');

                    $nombreCliente = !empty($comment) ? $comment : $usuario;

                    $secrets[] = [
                        'nombre' => $nombreCliente,
                        'usuario' => $usuario,
                        'password' => $password,
                        'profile' => $profile
                    ];
                }
            }
            
            return [
                'success' => true, 
                'data' => $secrets,
                'total' => count($secrets)
            ];

        } catch (\Throwable $e) {
            return ['success' => false, 'msg' => 'Fallo crítico de conexión API: ' . $e->getMessage()];
        }
    }

    // mejora 23 de febrero 2026.
    public static function crearProfilePPPoE($host, $user, $pass, $port, $name, $localAddress, $remoteAddress, $rateLimit) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            
            // Check if profile exists
            $existe = $client->query((new Query('/ppp/profile/print'))->where('name', $name))->read();
            if (!empty($existe)) {
                return ['success' => false, 'msg' => 'El profile ya existe en MikroTik.'];
            }

            $client->query((new Query('/ppp/profile/add'))
                ->equal('name', $name)
                ->equal('local-address', $localAddress)
                ->equal('remote-address', $remoteAddress)
                ->equal('rate-limit', $rateLimit)
            )->read();

            return ['success' => true, 'msg' => 'Profile creado con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión a MikroTik: ' . $e->getMessage()];
        }
    }

    // mejora 20 de mayo 2026.
    public static function editarProfilePPPoE($host, $user, $pass, $port, $oldName, $name, $localAddress, $remoteAddress, $rateLimit) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            
            // Check if profile exists
            $existe = $client->query((new Query('/ppp/profile/print'))->where('name', $oldName))->read();
            if (empty($existe)) {
                return ['success' => false, 'msg' => 'El profile a editar no existe en MikroTik.'];
            }

            $client->query((new Query('/ppp/profile/set'))
                ->equal('.id', $existe[0]['.id'])
                ->equal('name', $name)
                ->equal('local-address', $localAddress)
                ->equal('remote-address', $remoteAddress)
                ->equal('rate-limit', $rateLimit)
            )->read();

            return ['success' => true, 'msg' => 'Profile editado con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión a MikroTik: ' . $e->getMessage()];
        }
    }

    // mejora 26 de diciembre 2025.
    public static function eliminarProfilePPPoE($host, $user, $pass, $port, $name) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            
            // Check if profile exists
            $existe = $client->query((new Query('/ppp/profile/print'))->where('name', $name))->read();
            if (empty($existe)) {
                return ['success' => true, 'msg' => 'El profile no existía en MikroTik.'];
            }

            $client->query((new Query('/ppp/profile/remove'))
                ->equal('.id', $existe[0]['.id'])
            )->read();

            return ['success' => true, 'msg' => 'Profile eliminado con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión a MikroTik: ' . $e->getMessage()];
        }
    }

    // mejora 16 de febrero 2026.
    public static function crearPool($host, $user, $pass, $port, $name, $ranges) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            $existe = $client->query((new Query('/ip/pool/print'))->where('name', $name))->read();
            if (!empty($existe)) {
                return ['success' => false, 'msg' => 'Ya existe un pool con ese nombre en MikroTik.'];
            }

            $client->query((new Query('/ip/pool/add'))
                ->equal('name', $name)
                ->equal('ranges', $ranges)
            )->read();

            return ['success' => true, 'msg' => 'Pool creado con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión a MikroTik: ' . $e->getMessage()];
        }
    }

    // mejora 13 de noviembre 2025.
    public static function editarPool($host, $user, $pass, $port, $oldName, $name, $ranges) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            
            $existe = $client->query((new Query('/ip/pool/print'))->where('name', $oldName))->read();
            if (empty($existe)) {
                return ['success' => false, 'msg' => 'El pool original no se encontró en MikroTik.'];
            }

            $client->query((new Query('/ip/pool/set'))
                ->equal('.id', $existe[0]['.id'])
                ->equal('name', $name)
                ->equal('ranges', $ranges)
            )->read();

            return ['success' => true, 'msg' => 'Pool actualizado con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión a MikroTik: ' . $e->getMessage()];
        }
    }

    // mejora 7 de diciembre 2025.
    public static function eliminarPool($host, $user, $pass, $port, $name) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 5);
            
            $existe = $client->query((new Query('/ip/pool/print'))->where('name', $name))->read();
            if (empty($existe)) {
                return ['success' => true, 'msg' => 'El pool no existía en MikroTik.'];
            }

            $client->query((new Query('/ip/pool/remove'))
                ->equal('.id', $existe[0]['.id'])
            )->read();

            return ['success' => true, 'msg' => 'Pool eliminado con éxito.'];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error de conexión a MikroTik: ' . $e->getMessage()];
        }
    }

    // mejora 4 de septiembre 2025.
    public static function listarPools($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 15);
            $salida = $client->query(new Query('/ip/pool/print'))->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'msg' => 'El router no tiene Pools configurados'];
            }

            $pools = [];
            foreach ($salida as $item) {
                if (isset($item['name'])) {
                    $pools[] = [
                        'nombre' => $item['name'],
                        'rangos' => $item['ranges'] ?? ''
                    ];
                }
            }
            return ['success' => true, 'data' => $pools];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Fallo crítico de conexión API: ' . $e->getMessage()];
        }
    }

    // mejora 5 de enero 2026.
    public static function listarProfilesPPPoE($host, $user, $pass, $port) {
        try {
            $client = self::getClient($host, $user, $pass, $port, 15);
            $salida = $client->query(new Query('/ppp/profile/print'))->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'msg' => 'El router no tiene Profiles configurados'];
            }

            $profiles = [];
            foreach ($salida as $item) {
                if (isset($item['name']) && $item['name'] !== 'default' && $item['name'] !== 'default-encryption') {
                    $profiles[] = [
                        'nombre' => $item['name'],
                        'local_address' => $item['local-address'] ?? '',
                        'remote_address' => $item['remote-address'] ?? '',
                        'rate_limit' => $item['rate-limit'] ?? ''
                    ];
                }
            }
            return ['success' => true, 'data' => $profiles];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Fallo crítico de conexión API: ' . $e->getMessage()];
        }
    }

    /**
     * Reinicia el router MikroTik (comando /system/reboot).
     */
    // mejora 29 de marzo 2026.
    public static function reiniciarRouter($host, $user, $pass, $port) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos de acceso al router (IP o usuario)'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 8);
            $client->query(new Query('/system/reboot'))->read();
            return [
                'success' => true,
                'msg' => 'Comando de reinicio enviado. El router quedará fuera de línea unos minutos.'
            ];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error al reiniciar: ' . $e->getMessage()];
        }
    }

    /**
     * Tráfico en tiempo real de una interfaz (WAN, ether1, etc.).
     */
    // mejora 9 de mayo 2026.
    public static function obtenerTraficoInterfaz($host, $user, $pass, $port, $interfaz = 'ether1') {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos de acceso al router (IP o usuario)'];
        }

        $interfaz = trim($interfaz);
        if ($interfaz === '') {
            return ['success' => false, 'msg' => 'El nombre de la interfaz es requerido'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 15);

            $ifaces = $client->query((new Query('/interface/print'))->where('name', $interfaz))->read();
            if (empty($ifaces) || isset($ifaces[0]['!trap'])) {
                return ['success' => false, 'msg' => "La interfaz '{$interfaz}' no existe en este router"];
            }

            $salida = $client->query((new Query('/interface/monitor-traffic'))
                ->equal('interface', $interfaz)
                ->equal('once', ''))->read();

            if (empty($salida) || isset($salida[0]['!trap'])) {
                $trap = $salida[0]['message'] ?? 'No se pudo leer el tráfico de la interfaz';
                return ['success' => false, 'msg' => $trap];
            }

            $m = $salida[0];
            $rxBps = intval($m['rx-bits-per-second'] ?? 0);
            $txBps = intval($m['tx-bits-per-second'] ?? 0);
            $rxPps = intval($m['rx-packets-per-second'] ?? 0);
            $txPps = intval($m['tx-packets-per-second'] ?? 0);

            return [
                'success' => true,
                'data' => [
                    'interfaz' => $interfaz,
                    'rx_bits_per_second' => $rxBps,
                    'tx_bits_per_second' => $txBps,
                    'rx_packets_per_second' => $rxPps,
                    'tx_packets_per_second' => $txPps,
                    'rx_human' => self::formatearBits($rxBps),
                    'tx_human' => self::formatearBits($txBps),
                    'interface_running' => ($ifaces[0]['running'] ?? 'false') === 'true',
                    'interface_disabled' => ($ifaces[0]['disabled'] ?? 'false') === 'true',
                ]
            ];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error al consultar tráfico: ' . $e->getMessage()];
        }
    }

    /**
     * Lista interfaces físicas/lógicas del router.
     */
    // mejora 10 de abril 2026.
    public static function listarInterfaces($host, $user, $pass, $port) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos de acceso al router (IP o usuario)'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 15);
            $salida = $client->query(new Query('/interface/print'))->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'msg' => 'No se encontraron interfaces'];
            }

            $lista = [];
            foreach ($salida as $item) {
                if (!isset($item['name']) || isset($item['!trap'])) {
                    continue;
                }
                $lista[] = [
                    'name' => $item['name'],
                    'type' => $item['type'] ?? '',
                    'mac_address' => $item['mac-address'] ?? ($item['mac'] ?? 'N/A'),
                    'actual_mtu' => $item['actual-mtu'] ?? ($item['mtu'] ?? 'N/A'),
                    'l2mtu' => $item['l2mtu'] ?? 'N/A',
                    'max_l2mtu' => $item['max-l2mtu'] ?? 'N/A',
                    'running' => ($item['running'] ?? 'false') === 'true',
                    'disabled' => ($item['disabled'] ?? 'false') === 'true',
                    'comment' => $item['comment'] ?? '',
                ];
            }

            return ['success' => true, 'data' => $lista, 'total' => count($lista)];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error al listar interfaces: ' . $e->getMessage()];
        }
    }

    /**
     * Lista leases DHCP del router.
     */
    // mejora 1 de enero 2026.
    public static function listarDhcpLeases($host, $user, $pass, $port) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos de acceso al router (IP o usuario)'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 20);
            $salida = $client->query(new Query('/ip/dhcp-server/lease/print'))->read();

            if (empty($salida)) {
                return ['success' => true, 'data' => [], 'total' => 0, 'msg' => 'No se encontraron leases DHCP'];
            }

            $leases = [];
            foreach ($salida as $item) {
                if (isset($item['!trap']) || !isset($item['address'])) {
                    continue;
                }

                $leases[] = [
                    'id' => $item['.id'] ?? '',
                    'address' => $item['address'] ?? '',
                    'mac_address' => $item['mac-address'] ?? '',
                    'host_name' => $item['host-name'] ?? '',
                    'server' => $item['server'] ?? '',
                    'status' => $item['status'] ?? '',
                    'last_seen' => $item['last-seen'] ?? '',
                    'dynamic' => ($item['dynamic'] ?? 'false') === 'true',
                    'disabled' => ($item['disabled'] ?? 'false') === 'true',
                ];
            }

            return ['success' => true, 'data' => $leases, 'total' => count($leases)];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error al listar leases DHCP: ' . $e->getMessage()];
        }
    }

    /**
     * Convierte a estático un lease DHCP buscando por IP.
     */
    // mejora 29 de septiembre 2025.
    public static function convertirDhcpLeaseEstaticoPorIp($host, $user, $pass, $port, $ip) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan datos de acceso al router (IP o usuario)'];
        }

        $ip = trim($ip);
        if ($ip === '') {
            return ['success' => false, 'msg' => "El parámetro 'ip' es requerido"];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 15);

            $leases = $client->query((new Query('/ip/dhcp-server/lease/print'))->where('address', $ip))->read();
            if (empty($leases) || isset($leases[0]['!trap'])) {
                return ['success' => false, 'msg' => "No se encontró un lease DHCP para la IP {$ip}"];
            }

            $lease = $leases[0];
            $leaseId = $lease['.id'] ?? null;
            if (empty($leaseId)) {
                return ['success' => false, 'msg' => "No se pudo obtener el ID interno del lease para la IP {$ip}"];
            }

            $res = $client->query((new Query('/ip/dhcp-server/lease/make-static'))->equal('numbers', $leaseId))->read();
            if (!empty($res) && isset($res[0]['!trap'])) {
                $trap = $res[0]['message'] ?? 'Error MikroTik al ejecutar make-static';
                return ['success' => false, 'msg' => $trap];
            }

            $actualizado = $client->query((new Query('/ip/dhcp-server/lease/print'))->where('.id', $leaseId))->read();
            $leaseOut = [];
            if (!empty($actualizado) && !isset($actualizado[0]['!trap'])) {
                $a = $actualizado[0];
                $leaseOut = [
                    'id' => $a['.id'] ?? '',
                    'address' => $a['address'] ?? $ip,
                    'mac_address' => $a['mac-address'] ?? '',
                    'host_name' => $a['host-name'] ?? '',
                    'server' => $a['server'] ?? '',
                    'status' => $a['status'] ?? '',
                    'last_seen' => $a['last-seen'] ?? '',
                    'dynamic' => ($a['dynamic'] ?? 'false') === 'true',
                    'disabled' => ($a['disabled'] ?? 'false') === 'true',
                ];
            }

            return [
                'success' => true,
                'msg' => "La IP {$ip} fue convertida a lease estático correctamente",
                'data' => $leaseOut
            ];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error al convertir lease DHCP a estático: ' . $e->getMessage()];
        }
    }

    /**
     * Reinicia una AP/antena vía SSH desde el MikroTik (salto/jump host).
     * Equivalente a: /system ssh address=X user=Y command=reboot
     */
    // mejora 1 de mayo 2026.
    public static function reiniciarApViaMikrotik($host, $user, $pass, $port, $apIp, $apUser, $apPass, $apPort = 22, $comando = 'reboot') {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan credenciales del MikroTik (IP o usuario API)'];
        }

        $apIp = trim($apIp);
        $apUser = trim($apUser);
        $apPass = (string) $apPass;
        $apPort = intval($apPort) > 0 ? intval($apPort) : 22;
        $comando = trim($comando) !== '' ? trim($comando) : 'reboot';

        if ($apIp === '' || $apUser === '') {
            return ['success' => false, 'msg' => "Los parámetros de la AP (ip y usuario) son requeridos"];
        }

        if ($apPass === '') {
            return ['success' => false, 'msg' => "La contraseña de la AP es requerida"];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 45);

            $q = (new Query('/system/ssh'))
                ->equal('address', $apIp)
                ->equal('user', $apUser)
                ->equal('password', $apPass)
                ->equal('port', (string) $apPort)
                ->equal('command', $comando);

            $res = $client->query($q)->read();

            if (!empty($res) && isset($res[0]['!trap'])) {
                $trap = $res[0]['message'] ?? 'El MikroTik no pudo ejecutar SSH hacia la AP';
                return ['success' => false, 'msg' => $trap, 'data' => ['ap_ip' => $apIp, 'comando' => $comando]];
            }

            $salida = '';
            if (!empty($res) && is_array($res)) {
                foreach ($res as $row) {
                    if (isset($row['after']) || isset($row['ret'])) {
                        $salida .= ($row['after'] ?? $row['ret'] ?? '') . "\n";
                    }
                }
                $salida = trim($salida);
            }

            return [
                'success' => true,
                'msg' => "Comando '{$comando}' enviado a la AP {$apIp} vía MikroTik {$host}. La antena debería reiniciarse en breve.",
                'data' => [
                    'mikrotik' => $host,
                    'ap_ip' => $apIp,
                    'ap_user' => $apUser,
                    'ap_port' => $apPort,
                    'comando' => $comando,
                    'salida_ssh' => $salida,
                ],
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'msg' => 'Error al reiniciar AP vía MikroTik: ' . $e->getMessage(),
                'data' => ['ap_ip' => $apIp, 'comando' => $comando],
            ];
        }
    }

    /**
     * Obtiene el estado físico de la conexión (Sesión PPPoE o Entrada en ARP).
     */
    public static function obtenerEstadoFisicoCliente($host, $user, $pass, $port, $tipo_conexion, $ip_cliente, $pppoe_usuario) {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan credenciales del MikroTik'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 15);

            if ($tipo_conexion == 'pppoe') {
                if (empty($pppoe_usuario)) {
                    return ['success' => false, 'msg' => 'Usuario PPPoE no proporcionado'];
                }
                $activas = $client->query((new Query('/ppp/active/print'))->where('name', $pppoe_usuario))->read();
                if (!empty($activas) && !isset($activas[0]['!trap'])) {
                    $a = $activas[0];
                    return [
                        'success' => true,
                        'conectado' => true,
                        'mac' => $a['caller-id'] ?? '',
                        'uptime' => $a['uptime'] ?? '',
                        'ip' => $a['address'] ?? '',
                        'interfaz' => 'PPPoE',
                        'msg' => 'Conectado (PPPoE)'
                    ];
                }
                return ['success' => true, 'conectado' => false, 'msg' => 'Desconectado'];
            } else {
                if (empty($ip_cliente)) {
                    return ['success' => false, 'msg' => 'IP de cliente no proporcionada'];
                }
                // Buscar en ARP
                $arps = $client->query((new Query('/ip/arp/print'))->where('address', $ip_cliente))->read();
                if (!empty($arps) && !isset($arps[0]['!trap'])) {
                    $a = $arps[0];
                    return [
                        'success' => true,
                        'conectado' => true,
                        'mac' => $a['mac-address'] ?? '',
                        'interfaz' => $a['interface'] ?? '',
                        'ip' => $a['address'] ?? '',
                        'status' => (isset($a['dynamic']) && $a['dynamic'] == 'true') ? 'Dinámico' : 'Estático',
                        'msg' => 'Conectado (ARP)'
                    ];
                }
                return ['success' => true, 'conectado' => false, 'msg' => 'Desconectado'];
            }
        } catch (Exception $e) {
            return [
                'success' => false,
                'msg' => 'Error al consultar estado físico: ' . $e->getMessage()
            ];
        }
    }

    // mejora 6 de diciembre 2025.
    private static function formatearBits($bps) {
        $bps = intval($bps);
        if ($bps >= 1000000000) {
            return round($bps / 1000000000, 2) . ' Gbps';
        }
        if ($bps >= 1000000) {
            return round($bps / 1000000, 2) . ' Mbps';
        }
        if ($bps >= 1000) {
            return round($bps / 1000, 2) . ' Kbps';
        }
        return $bps . ' bps';
    }

    public static function obtenerTraficoRealtimeCliente($host, $user, $pass, $port, $tipo_conexion, $ip_cliente, $pppoe_usuario, $nombre_cliente = '') {
        if (empty($host) || empty($user)) {
            return ['success' => false, 'msg' => 'Faltan credenciales del Router MikroTik'];
        }

        try {
            $client = self::getClient($host, $user, $pass, $port, 3);

            $rxBps = 0; // Download / Bajada
            $txBps = 0; // Upload / Subida
            $tipo = strtolower($tipo_conexion ?? 'estatica');
            $targetInfo = '';
            $online = false;

            if ($tipo === 'pppoe') {
                $userPppoe = trim($pppoe_usuario ?? '');
                if (empty($userPppoe)) {
                    return ['success' => false, 'msg' => 'Usuario PPPoE no especificado'];
                }

                // 1. Consultar si está activo en /ppp/active
                $activas = $client->query((new Query('/ppp/active/print'))->where('name', $userPppoe))->read();
                $ipPppoe = '';

                if (!empty($activas) && !isset($activas[0]['!trap'])) {
                    $online = true;
                    $ipPppoe = $activas[0]['address'] ?? '';
                }

                // Candidatos de nombre de interfaz en MikroTik:
                // a) <pppoe-usuario>  (formato estándar de interfaz dinámica en RouterOS)
                // b) usuario
                // c) pppoe-usuario
                $ifaceCandidates = [
                    "<pppoe-{$userPppoe}>",
                    $userPppoe,
                    "pppoe-{$userPppoe}"
                ];

                $gotTraffic = false;

                // Probar monitoreo de tráfico en los candidatos de interfaz
                foreach ($ifaceCandidates as $iface) {
                    try {
                        $salida = $client->query((new Query('/interface/monitor-traffic'))
                            ->equal('interface', $iface)
                            ->equal('once', ''))->read();

                        if (!empty($salida) && !isset($salida[0]['!trap']) && (isset($salida[0]['rx-bits-per-second']) || isset($salida[0]['tx-bits-per-second']))) {
                            $m = $salida[0];
                            $rxBps = intval($m['rx-bits-per-second'] ?? 0);
                            $txBps = intval($m['tx-bits-per-second'] ?? 0);
                            $targetInfo = "PPPoE Interface: {$iface}";
                            $gotTraffic = true;
                            $online = true;
                            break;
                        }
                    } catch (Exception $ex) {
                        // Continuar probando
                    }
                }

                // 2. Si el monitor de interfaz no devolvió datos, probar buscando en /queue/simple
                if (!$gotTraffic) {
                    $queueCandidates = [
                        "<pppoe-{$userPppoe}>",
                        $userPppoe,
                        "pppoe-{$userPppoe}"
                    ];

                    foreach ($queueCandidates as $qName) {
                        $queues = $client->query((new Query('/queue/simple/print'))->where('name', $qName))->read();
                        if (!empty($queues) && !isset($queues[0]['!trap'])) {
                            $q = $queues[0];
                            $online = true;
                            $targetInfo = "PPPoE Queue: {$qName}";
                            if (isset($q['rate']) && !empty($q['rate'])) {
                                $rates = explode('/', $q['rate']);
                                $txBps = intval($rates[0] ?? 0);
                                $rxBps = intval($rates[1] ?? 0);
                            }
                            $gotTraffic = true;
                            break;
                        }
                    }
                }

                // 3. Si aún no hay datos pero tenemos IP (asignada o de la sesión), buscar queue por IP
                if (!$gotTraffic) {
                    $ipToSearch = !empty($ipPppoe) ? $ipPppoe : $ip_cliente;
                    if (!empty($ipToSearch)) {
                        $queues = $client->query((new Query('/queue/simple/print'))->where('target', $ipToSearch . '/32'))->read();
                        if (empty($queues) || isset($queues[0]['!trap'])) {
                            $queues = $client->query((new Query('/queue/simple/print'))->where('target', $ipToSearch))->read();
                        }
                        if (!empty($queues) && !isset($queues[0]['!trap'])) {
                            $q = $queues[0];
                            $online = true;
                            $targetInfo = "PPPoE Queue IP: {$ipToSearch}";
                            if (isset($q['rate']) && !empty($q['rate'])) {
                                $rates = explode('/', $q['rate']);
                                $txBps = intval($rates[0] ?? 0);
                                $rxBps = intval($rates[1] ?? 0);
                            }
                            $gotTraffic = true;
                        }
                    }
                }

                if (!$online && !$gotTraffic) {
                    return [
                        'success' => true,
                        'online' => false,
                        'msg' => 'Sesión PPPoE Desconectada u Offline',
                        'rx_bps' => 0,
                        'tx_bps' => 0,
                        'rx_human' => '0 bps',
                        'tx_human' => '0 bps',
                        'rx_mbps' => 0,
                        'tx_mbps' => 0,
                        'target_info' => 'PPPoE: ' . $userPppoe
                    ];
                }
            } else {
                // Estática / Simple Queue
                if (empty($ip_cliente) && empty($nombre_cliente)) {
                    return ['success' => false, 'msg' => 'IP de cliente o nombre no especificado'];
                }

                $queryQ = new Query('/queue/simple/print');
                if (!empty($ip_cliente)) {
                    $queryQ->where('target', $ip_cliente . '/32');
                } else {
                    $queryQ->where('name', $nombre_cliente);
                }
                
                $queues = $client->query($queryQ)->read();
                
                if (empty($queues) || isset($queues[0]['!trap'])) {
                    if (!empty($ip_cliente)) {
                        $queues = $client->query((new Query('/queue/simple/print'))->where('target', $ip_cliente))->read();
                    }
                }

                if (!empty($queues) && !isset($queues[0]['!trap'])) {
                    $q = $queues[0];
                    $online = true;
                    $targetInfo = "Queue: " . ($q['name'] ?? $ip_cliente);
                    
                    if (isset($q['rate']) && !empty($q['rate'])) {
                        $rates = explode('/', $q['rate']);
                        $txBps = intval($rates[0] ?? 0); // Upload
                        $rxBps = intval($rates[1] ?? 0); // Download
                    }
                } else {
                    return [
                        'success' => true,
                        'online' => false,
                        'msg' => 'Queue no encontrada en MikroTik',
                        'rx_bps' => 0,
                        'tx_bps' => 0,
                        'rx_human' => '0 bps',
                        'tx_human' => '0 bps',
                        'rx_mbps' => 0,
                        'tx_mbps' => 0,
                        'target_info' => 'IP: ' . $ip_cliente
                    ];
                }
            }

            return [
                'success' => true,
                'online' => $online,
                'rx_bps' => $rxBps,
                'tx_bps' => $txBps,
                'rx_human' => self::formatearBits($rxBps),
                'tx_human' => self::formatearBits($txBps),
                'rx_mbps' => round(($rxBps / 1000000), 2),
                'tx_mbps' => round(($txBps / 1000000), 2),
                'target_info' => $targetInfo,
                'tipo' => $tipo
            ];
        } catch (Exception $e) {
            return ['success' => false, 'msg' => 'Error al consultar MikroTik: ' . $e->getMessage()];
        }
    }

}
?>