<?php

class ClienteMonitorDTO {
    private $id;
    private $nombre_cliente;
    private $tipo_conexion;
    private $ip_cliente;
    private $pppoe_usuario;
    private $mikrotik_id;
    private $estado;

    public function getId() {
        return $this->id;
    }

    public function setId($id) {
        $this->id = $id;
    }

    public function getNombreCliente() {
        return $this->nombre_cliente;
    }

    public function setNombreCliente($nombre_cliente) {
        $this->nombre_cliente = $nombre_cliente;
    }

    public function getTipoConexion() {
        return $this->tipo_conexion;
    }

    public function setTipoConexion($tipo_conexion) {
        $this->tipo_conexion = $tipo_conexion;
    }

    public function getIpCliente() {
        return $this->ip_cliente;
    }

    public function setIpCliente($ip_cliente) {
        $this->ip_cliente = $ip_cliente;
    }

    public function getPppoeUsuario() {
        return $this->pppoe_usuario;
    }

    public function setPppoeUsuario($pppoe_usuario) {
        $this->pppoe_usuario = $pppoe_usuario;
    }

    public function getMikrotikId() {
        return $this->mikrotik_id;
    }

    public function setMikrotikId($mikrotik_id) {
        $this->mikrotik_id = $mikrotik_id;
    }

    public function getEstado() {
        return $this->estado;
    }

    public function setEstado($estado) {
        $this->estado = $estado;
    }
}
