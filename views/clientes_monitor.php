<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    exit('Acceso denegado');
}
?>

<div class="container-fluid px-2 px-md-4 py-3">
    <!-- Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
            <h3 class="fw-bold text-dark mb-1">
                <i class="bi bi-activity text-primary me-2"></i>Monitor de Clientes
            </h3>
            <p class="text-muted small mb-0">Monitoreo de consumo de ancho de banda para Simple Queues y usuarios PPPoE (Historial de 7 días)</p>
        </div>
        <div class="mt-3 mt-md-0 d-flex gap-2">
            <button class="btn btn-outline-primary" onclick="abrirModalImportar()">
                <i class="bi bi-download me-1"></i>Importar de MikroTik
            </button>
            <button class="btn btn-primary" onclick="abrirModalCliente()">
                <i class="bi bi-plus-lg me-1"></i>Agregar Cliente
            </button>
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4" id="kpi-clientes-summary">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3 text-primary fs-3">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <div>
                        <span class="text-muted small fw-semibold">Clientes Monitoreados</span>
                        <h4 class="fw-bold mb-0 text-dark" id="kpi-total-clientes">0</h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-info bg-opacity-10 p-3 me-3 text-info fs-3">
                        <i class="bi bi-diagram-2-fill"></i>
                    </div>
                    <div>
                        <span class="text-muted small fw-semibold">Simple Queues (Estáticas)</span>
                        <h4 class="fw-bold mb-0 text-dark" id="kpi-estaticos-clientes">0</h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-warning bg-opacity-10 p-3 me-3 text-warning fs-3">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <div>
                        <span class="text-muted small fw-semibold">Usuarios PPPoE</span>
                        <h4 class="fw-bold mb-0 text-dark" id="kpi-pppoe-clientes">0</h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-3 h-100 bg-white">
                <div class="card-body d-flex align-items-center">
                    <div class="rounded-circle bg-success bg-opacity-10 p-3 me-3 text-success fs-3">
                        <i class="bi bi-arrow-down-up"></i>
                    </div>
                    <div>
                        <span class="text-muted small fw-semibold">Mayor Consumidor (24h)</span>
                        <h6 class="fw-bold mb-0 text-dark text-truncate" style="max-width: 150px;" id="kpi-top-consumer">--</h6>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <ul class="nav nav-tabs nav-tabs-bordered mb-4" id="clientesTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-semibold" id="tab-crud-link" data-bs-toggle="tab" data-bs-target="#tab-crud" type="button" role="tab" aria-controls="tab-crud" aria-selected="true">
                <i class="bi bi-list-task me-1"></i>Listado de Clientes
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-semibold" id="tab-ranking-link" data-bs-toggle="tab" data-bs-target="#tab-ranking" type="button" role="tab" aria-controls="tab-ranking" aria-selected="false">
                <i class="bi bi-sort-numeric-down-alt me-1"></i>Top Consumo (Ranking)
            </button>
        </li>
    </ul>

    <div class="tab-content" id="clientesTabContent">
        <!-- Tab 1: CRUD Listado -->
        <div class="tab-pane fade show active" id="tab-crud" role="tabpanel" aria-labelledby="tab-crud-link">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body p-3 p-md-4">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle w-100" id="tablaClientesMonitor">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 50px;">ID</th>
                                    <th>Cliente</th>
                                    <th>Tipo</th>
                                    <th>IP / Usuario PPPoE</th>
                                    <th>MikroTik Nodo</th>
                                    <th>Última Velocidad</th>
                                    <th>Estado</th>
                                    <th style="width: 120px;" class="text-end">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Se carga dinámicamente con AJAX -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Ranking de Consumo -->
        <div class="tab-pane fade" id="tab-ranking" role="tabpanel" aria-labelledby="tab-ranking-link">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
                    <h5 class="fw-bold mb-2 mb-md-0 text-dark">
                        <i class="bi bi-trophy text-warning me-2"></i>Ranking de Clientes de Mayor a Menor Consumo
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <label class="form-label mb-0 small fw-bold text-muted">Período:</label>
                        <select class="form-select form-select-sm" id="selectPeriodoRanking" style="width: 180px;" onchange="cargarRankingConsumo()">
                            <option value="24" selected>Últimas 24 Horas</option>
                            <option value="72">Últimos 3 Días</option>
                            <option value="168">Últimos 7 Días (Máx)</option>
                        </select>
                        <button class="btn btn-sm btn-outline-secondary" onclick="cargarRankingConsumo()" title="Recargar">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    <div id="loading-ranking" class="text-center py-5" style="display: none;">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="text-muted mt-2 small">Calculando ranking de consumo...</p>
                    </div>

                    <div id="contenedor-ranking">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle w-100" id="tablaRankingConsumo">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 60px;" class="text-center">Pos</th>
                                        <th>Cliente</th>
                                        <th>Tipo / Target</th>
                                        <th>Nodo MikroTik</th>
                                        <th style="min-width: 180px;">Intensidad de Uso</th>
                                        <th>Descarga (RX)</th>
                                        <th>Subida (TX)</th>
                                        <th>Total Transferido</th>
                                        <th>Vel. Promedio</th>
                                        <th>Vel. Pico</th>
                                        <th style="width: 80px;" class="text-end">Detalles</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyRankingConsumo">
                                    <!-- Se llena con JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal 1: Crear / Editar Cliente -->
<div class="modal fade" id="modalClienteMonitor" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header text-white bg-primary">
                <h5 class="modal-title fw-bold" id="modalClienteTitle"><i class="bi bi-person-plus me-2"></i>Monitorear Cliente</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formClienteMonitor" onsubmit="guardarCliente(event)">
                <div class="modal-body p-4">
                    <input type="hidden" id="cliente_id" name="id">

                    <div class="mb-3">
                        <label for="nombre_cliente" class="form-label fw-semibold">Nombre del Cliente <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="nombre_cliente" name="nombre_cliente" placeholder="Ej. Juan Pérez - Plan 20M" required>
                    </div>

                    <div class="mb-3">
                        <label for="mikrotik_id" class="form-label fw-semibold">MikroTik Ligado <span class="text-danger">*</span></label>
                        <select class="form-select" id="mikrotik_id" name="mikrotik_id" required>
                            <option value="">Cargando MikroTiks...</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Tipo de Conexión <span class="text-danger">*</span></label>
                        <div class="d-flex gap-4 p-2 bg-light rounded border">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tipo_conexion" id="tipo_estatica" value="estatica" checked onchange="toggleCamposTipoConexion()">
                                <label class="form-check-label fw-semibold" for="tipo_estatica">
                                    Simple Queue (IP)
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="tipo_conexion" id="tipo_pppoe" value="pppoe" onchange="toggleCamposTipoConexion()">
                                <label class="form-check-label fw-semibold" for="tipo_pppoe">
                                    Usuario PPPoE
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3" id="group_ip_cliente">
                        <label for="ip_cliente" class="form-label fw-semibold">Dirección IP del Cliente <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="ip_cliente" name="ip_cliente" placeholder="Ej. 192.168.10.50">
                    </div>

                    <div class="mb-3 d-none" id="group_pppoe_usuario">
                        <label for="pppoe_usuario" class="form-label fw-semibold">Usuario PPPoE <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="pppoe_usuario" name="pppoe_usuario" placeholder="Ej. cliente_juan123">
                    </div>

                    <div class="mb-3">
                        <label for="estado" class="form-label fw-semibold">Estado de Monitoreo</label>
                        <select class="form-select" id="estado" name="estado">
                            <option value="1">Activo (Habilitado)</option>
                            <option value="0">Inactivo (Pausado)</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary fw-bold" id="btnGuardarCliente">
                        <i class="bi bi-save me-1"></i>Guardar Cliente
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 2: Detalle de Consumo y Gráfica del Cliente (Hasta 7 Días) -->
<div class="modal fade" id="modalDetalleCliente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white py-3">
                <div class="d-flex align-items-center">
                    <div class="bg-primary text-white rounded-circle p-2 me-3 fs-4">
                        <i class="bi bi-person-lines-fill"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="detalleClienteNombre">Cargando...</h5>
                        <small class="text-white-50" id="detalleClienteSub">--</small>
                    </div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4 bg-light">

                <!-- Real-time Live Bandwidth Gauge Header -->
                <div class="row g-3 mb-4">
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card border-0 shadow-sm rounded-3 text-center py-2 border-start border-4 border-success">
                            <div class="card-body py-2">
                                <span class="text-muted small fw-bold"><i class="bi bi-arrow-down-circle text-success me-1"></i>Bajada Realtime</span>
                                <h3 class="fw-bold text-success mb-0 mt-1" id="live-rx-val">0 Mbps</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card border-0 shadow-sm rounded-3 text-center py-2 border-start border-4 border-primary">
                            <div class="card-body py-2">
                                <span class="text-muted small fw-bold"><i class="bi bi-arrow-up-circle text-primary me-1"></i>Subida Realtime</span>
                                <h3 class="fw-bold text-primary mb-0 mt-1" id="live-tx-val">0 Mbps</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card border-0 shadow-sm rounded-3 text-center py-2 border-start border-4 border-info">
                            <div class="card-body py-2">
                                <span class="text-muted small fw-bold"><i class="bi bi-hdd-network text-info me-1"></i>Total Acumulado (Período)</span>
                                <h3 class="fw-bold text-dark mb-0 mt-1" id="stat-total-periodo">0 MB</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-md-6 col-lg-3">
                        <div class="card border-0 shadow-sm rounded-3 text-center py-2 border-start border-4 border-warning">
                            <div class="card-body py-2">
                                <span class="text-muted small fw-bold"><i class="bi bi-speedometer text-warning me-1"></i>Velocidad Máxima Pico</span>
                                <h3 class="fw-bold text-dark mb-0 mt-1" id="stat-pico-periodo">0 Mbps</h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Graph Filter Bar -->
                <div class="card border-0 shadow-sm rounded-3 mb-3">
                    <div class="card-header bg-white py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-graph-up-arrow text-primary fs-5 me-2"></i>
                            <h6 class="fw-bold text-dark mb-0">Gráfica de Consumo de Ancho de Banda</h6>
                        </div>
                        <div class="btn-group mt-2 mt-md-0" role="group" id="btnGroupHorasHistorico">
                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="cargarGraficaCliente(4)">4 Horas</button>
                            <button type="button" class="btn btn-outline-primary btn-sm active" onclick="cargarGraficaCliente(24)">24 Horas</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="cargarGraficaCliente(72)">3 Días</button>
                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="cargarGraficaCliente(168)">7 Días (Máx)</button>
                        </div>
                    </div>
                    <div class="card-body p-3">
                        <div id="chart-cliente-container" style="min-height: 350px;">
                            <div id="chart-cliente-consumo"></div>
                        </div>
                    </div>
                </div>

            </div>
            <div class="modal-footer bg-white">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal 3: Importar Clientes de MikroTik -->
<div class="modal fade" id="modalImportarCliente" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold"><i class="bi bi-download me-2"></i>Importar Clientes desde MikroTik</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3 mb-3 align-items-end">
                    <div class="col-12 col-md-5">
                        <label for="import_mikrotik_id" class="form-label fw-semibold">Seleccionar MikroTik</label>
                        <select class="form-select" id="import_mikrotik_id">
                            <option value="">Cargando MikroTiks...</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="import_tipo" class="form-label fw-semibold">Origen de Clientes</label>
                        <select class="form-select" id="import_tipo">
                            <option value="estatica">Simple Queues (Colas Simples)</option>
                            <option value="pppoe">Usuarios PPPoE Secrets</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <button class="btn btn-primary w-100" onclick="escanearMikrotikImportar()">
                            <i class="bi bi-search me-1"></i>Escanear
                        </button>
                    </div>
                </div>

                <div id="loading-import" class="text-center py-4" style="display: none;">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="text-muted mt-2 small">Conectando al router y leyendo registros...</p>
                </div>

                <div id="contenedor-resultados-import" style="display: none;">
                    <hr>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="fw-bold text-dark" id="import-count-msg">0 elementos encontrados</span>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="checkSeleccionarTodosImport" onchange="toggleSeleccionarTodosImport(this)">
                            <label class="form-check-label fw-semibold small" for="checkSeleccionarTodosImport">Seleccionar Todos</label>
                        </div>
                    </div>
                    <div class="table-responsive style-scrollbar" style="max-height: 300px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width: 40px;"></th>
                                    <th>Nombre en Router</th>
                                    <th>IP / Usuario</th>
                                    <th>Comentario</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyImportar">
                                <!-- Se llena dinámicamente -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-success fw-bold" id="btnEjecutarImport" onclick="ejecutarImportacionMasiva()" disabled>
                    <i class="bi bi-check-circle me-1"></i>Importar Seleccionados
                </button>
            </div>
        </div>
    </div>
</div>
