var dataTableClientesMonitor = null;
var chartClienteConsumo = null;
var activeClienteId = null;
var activeHorasGrafica = 24;
var clienteMonitorLiveInterval = null;
var importItemsDisponibles = [];

function initClientesMonitorModule() {
    limpiarIntervalosMonitorCliente();
    cargarMikrotiksDropdown();
    inicializarTablaClientes();
    cargarRankingConsumo();

    // Event listener al cerrar modal de detalles para detener polling en vivo
    var modalDetalles = document.getElementById('modalDetalleCliente');
    if (modalDetalles) {
        modalDetalles.addEventListener('hidden.bs.modal', function () {
            detenerTraficoTiempoReal();
        });
    }
}

function limpiarIntervalosMonitorCliente() {
    if (clienteMonitorLiveInterval) {
        clearInterval(clienteMonitorLiveInterval);
        clienteMonitorLiveInterval = null;
    }
}

function cargarMikrotiksDropdown() {
    $.ajax({
        url: 'controllers/MikrotikController.php?action=listar',
        type: 'GET',
        dataType: 'json',
        success: function (response) {
            var selectModal = $('#mikrotik_id');
            var selectImport = $('#import_mikrotik_id');
            selectModal.empty().append('<option value="">Seleccione un MikroTik...</option>');
            selectImport.empty().append('<option value="">Seleccione un MikroTik...</option>');

            if (response && response.data && response.data.length > 0) {
                response.data.forEach(function (m) {
                    selectModal.append('<option value="' + m.id + '">' + m.nombre + ' (' + m.ip_address + ')</option>');
                    selectImport.append('<option value="' + m.id + '">' + m.nombre + ' (' + m.ip_address + ')</option>');
                });
            } else {
                selectModal.append('<option value="">No hay MikroTiks registrados</option>');
                selectImport.append('<option value="">No hay MikroTiks registrados</option>');
            }
        }
    });
}

function inicializarTablaClientes() {
    if ($.fn.DataTable.isDataTable('#tablaClientesMonitor')) {
        $('#tablaClientesMonitor').DataTable().destroy();
    }

    dataTableClientesMonitor = $('#tablaClientesMonitor').DataTable({
        ajax: {
            url: 'controllers/ClienteMonitorController.php?action=listar',
            dataSrc: function (json) {
                if (json.status === 'success') {
                    actualizarKpisClientes(json.data);
                    return json.data;
                }
                return [];
            }
        },
        columns: [
            { data: 'id' },
            { data: 'nombre_cliente' },
            { data: 'tipo_conexion' },
            { data: 'target' },
            { data: 'mikrotik_nombre' },
            { data: 'ultimo_consumo' },
            { data: 'estado' },
            { data: 'acciones', className: 'text-end', orderable: false }
        ],
        language: {
            url: 'https:https://cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json'
        },
        responsive: true,
        order: [[0, 'desc']]
    });
}

var chartTopClientesSummary = null;
var chartTipoClientesSummary = null;

function actualizarKpisClientes(data) {
    var total = data.length;
    var estaticos = 0;
    var pppoe = 0;

    data.forEach(function (c) {
        if (c.tipo_conexion.indexOf('PPPoE') !== -1) {
            pppoe++;
        } else {
            estaticos++;
        }
    });

    renderizarGraficaTipoClientes(estaticos, pppoe);
}

function renderizarGraficaTipoClientes(estaticos, pppoe) {
    var container = document.querySelector("#chart-tipo-clientes-summary");
    if (!container) return;
    container.innerHTML = "";

    if (estaticos === 0 && pppoe === 0) {
        container.innerHTML = '<div class="text-center py-4 text-muted small">No hay clientes registrados aún.</div>';
        return;
    }

    var options = {
        series: [estaticos, pppoe],
        labels: ['Simple Queue (Estáticas)', 'PPPoE'],
        chart: {
            type: 'donut',
            height: 180
        },
        colors: ['#0dcaf0', '#0d6efd'],
        legend: {
            position: 'right',
            fontSize: '12px'
        },
        dataLabels: {
            enabled: true,
            formatter: function (val, opts) {
                return opts.w.config.series[opts.seriesIndex];
            }
        },
        plotOptions: {
            pie: {
                donut: {
                    size: '60%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            label: 'Total',
                            formatter: function (w) {
                                return w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                            }
                        }
                    }
                }
            }
        }
    };

    if (chartTipoClientesSummary) {
        chartTipoClientesSummary.destroy();
    }
    chartTipoClientesSummary = new ApexCharts(container, options);
    chartTipoClientesSummary.render();
}

function toggleCamposTipoConexion() {
    var tipo = $('input[name="tipo_conexion"]:checked').val();
    if (tipo === 'pppoe') {
        $('#group_ip_cliente').addClass('d-none');
        $('#group_pppoe_usuario').removeClass('d-none');
        $('#ip_cliente').prop('required', false);
        $('#pppoe_usuario').prop('required', true);
    } else {
        $('#group_pppoe_usuario').addClass('d-none');
        $('#group_ip_cliente').removeClass('d-none');
        $('#pppoe_usuario').prop('required', false);
        $('#ip_cliente').prop('required', true);
    }
}

function abrirModalCliente(id = 0) {
    $('#formClienteMonitor')[0].reset();
    $('#cliente_id').val('');
    $('#tipo_estatica').prop('checked', true).trigger('change');

    if (id > 0) {
        $('#modalClienteTitle').html('<i class="bi bi-pencil-square me-2"></i>Editar Cliente');
        $.ajax({
            url: 'controllers/ClienteMonitorController.php?action=obtener&id=' + id,
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success' && res.data) {
                    var d = res.data;
                    $('#cliente_id').val(d.id);
                    $('#nombre_cliente').val(d.nombre_cliente);
                    $('#mikrotik_id').val(d.mikrotik_id);
                    $('#estado').val(d.estado);

                    if (d.tipo_conexion === 'pppoe') {
                        $('#tipo_pppoe').prop('checked', true).trigger('change');
                        $('#pppoe_usuario').val(d.pppoe_usuario);
                    } else {
                        $('#tipo_estatica').prop('checked', true).trigger('change');
                        $('#ip_cliente').val(d.ip_cliente);
                    }

                    var modal = new bootstrap.Modal(document.getElementById('modalClienteMonitor'));
                    modal.show();
                }
            }
        });
    } else {
        $('#modalClienteTitle').html('<i class="bi bi-person-plus me-2"></i>Monitorear Cliente');
        var modal = new bootstrap.Modal(document.getElementById('modalClienteMonitor'));
        modal.show();
    }
}

function editarCliente(id) {
    abrirModalCliente(id);
}

function guardarCliente(e) {
    e.preventDefault();
    var formData = $('#formClienteMonitor').serialize();

    $('#btnGuardarCliente').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Guardando...');

    $.ajax({
        url: 'controllers/ClienteMonitorController.php?action=guardar',
        type: 'POST',
        data: formData,
        dataType: 'json',
        success: function (res) {
            $('#btnGuardarCliente').prop('disabled', false).html('<i class="bi bi-save me-1"></i>Guardar Cliente');
            if (res.status === 'success') {
                Swal.fire({
                    icon: 'success',
                    title: 'Éxito',
                    text: res.message,
                    timer: 1800,
                    showConfirmButton: false
                });
                bootstrap.Modal.getInstance(document.getElementById('modalClienteMonitor')).hide();
                if (dataTableClientesMonitor) dataTableClientesMonitor.ajax.reload();
                cargarRankingConsumo();
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        },
        error: function () {
            $('#btnGuardarCliente').prop('disabled', false).html('<i class="bi bi-save me-1"></i>Guardar Cliente');
            Swal.fire('Error', 'Ocurrió un error al procesar la solicitud.', 'error');
        }
    });
}

function eliminarCliente(id) {
    Swal.fire({
        title: '¿Eliminar cliente?',
        text: 'Se eliminará el monitoreo y todo el historial registrado de este cliente.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            $.ajax({
                url: 'controllers/ClienteMonitorController.php?action=eliminar',
                type: 'POST',
                data: { id: id },
                dataType: 'json',
                success: function (res) {
                    if (res.status === 'success') {
                        Swal.fire('Eliminado', res.message, 'success');
                        if (dataTableClientesMonitor) dataTableClientesMonitor.ajax.reload();
                        cargarRankingConsumo();
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                }
            });
        }
    });
}

// Detalle y Gráfica
function verDetallesCliente(id) {
    activeClienteId = id;
    activeHorasGrafica = 24;

    $('#live-rx-val').text('0 Mbps');
    $('#live-tx-val').text('0 Mbps');
    $('#stat-total-periodo').text('0 MB');
    $('#stat-pico-periodo').text('0 Mbps');

    var modal = new bootstrap.Modal(document.getElementById('modalDetalleCliente'));
    modal.show();

    cargarGraficaCliente(24);
    iniciarTraficoTiempoReal(id);
}

function cargarGraficaCliente(horas) {
    activeHorasGrafica = horas;
    if (!activeClienteId) return;

    $('#btnGroupHorasHistorico button').removeClass('active');
    $('#btnGroupHorasHistorico button').each(function () {
        if ($(this).text().indexOf(horas + ' ') !== -1 || (horas == 168 && $(this).text().indexOf('7 Días') !== -1)) {
            $(this).addClass('active');
        }
    });

    $.ajax({
        url: 'controllers/ClienteMonitorController.php?action=historico&id=' + activeClienteId + '&horas=' + horas,
        type: 'GET',
        dataType: 'json',
        success: function (res) {
            if (res.status === 'success') {
                if (res.cliente) {
                    $('#detalleClienteNombre').text(res.cliente.nombre_cliente);
                    var targetInfo = (res.cliente.tipo_conexion === 'pppoe')
                        ? 'PPPoE: ' + res.cliente.pppoe_usuario
                        : 'IP: ' + res.cliente.ip_cliente;
                    $('#detalleClienteSub').text(targetInfo + ' | Router: ' + res.cliente.mikrotik_nombre);
                }

                renderizarGraficaConsumo(res.data);
            }
        }
    });
}

function renderizarGraficaConsumo(data) {
    var categories = [];
    var seriesRx = [];
    var seriesTx = [];

    var maxPico = 0;
    var sumRxBits = 0;
    var sumTxBits = 0;

    if (data && data.length > 0) {
        data.forEach(function (row) {
            categories.push(row.fecha_hora || row.hora);
            var rx = parseFloat(row.rx_mbps);
            var tx = parseFloat(row.tx_mbps);
            seriesRx.push(rx);
            seriesTx.push(tx);

            if (rx > maxPico) maxPico = rx;
            if (tx > maxPico) maxPico = tx;

            sumRxBits += parseFloat(row.rx_bits);
            sumTxBits += parseFloat(row.tx_bits);
        });

        // Estimar consumo total transferido durante el periodo (muestras a 60s)
        var totalBytes = (sumRxBits + sumTxBits) * 7.5;
        $('#stat-total-periodo').text(formatearBytesJS(totalBytes));
        $('#stat-pico-periodo').text(maxPico.toFixed(2) + ' Mbps');
    } else {
        $('#stat-total-periodo').text('0 MB');
        $('#stat-pico-periodo').text('0 Mbps');
    }

    var options = {
        series: [{
            name: 'Descarga (RX)',
            data: seriesRx
        }, {
            name: 'Subida (TX)',
            data: seriesTx
        }],
        chart: {
            type: 'area',
            height: 360,
            toolbar: { show: true },
            animations: { enabled: true }
        },
        colors: ['#198754', '#0d6efd'],
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.45,
                opacityTo: 0.05,
                stops: [0, 90, 100]
            }
        },
        dataLabels: { enabled: false },
        stroke: { curve: 'smooth', width: 2 },
        xaxis: { categories: categories },
        yaxis: {
            title: { text: 'Velocidad (Mbps)' },
            min: 0
        },
        tooltip: {
            shared: true,
            y: {
                formatter: function (val) {
                    return val + " Mbps";
                }
            }
        }
    };

    if (chartClienteConsumo) {
        chartClienteConsumo.destroy();
    }

    var chartContainer = document.querySelector("#chart-cliente-consumo");
    chartContainer.innerHTML = "";
    chartClienteConsumo = new ApexCharts(chartContainer, options);
    chartClienteConsumo.render();
}

function iniciarTraficoTiempoReal(id) {
    detenerTraficoTiempoReal();

    var polling = function () {
        if (!activeClienteId || activeClienteId !== id) return;
        $.ajax({
            url: 'controllers/ClienteMonitorController.php?action=trafico_tiempo_real&id=' + id,
            type: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.status === 'success' && res.data && res.data.success) {
                    var rxBps = res.data.rx_bps || 0;
                    var txBps = res.data.tx_bps || 0;
                    var rxMbps = (rxBps / 1000000).toFixed(2);
                    var txMbps = (txBps / 1000000).toFixed(2);

                    $('#live-rx-val').text(rxMbps + ' Mbps');
                    $('#live-tx-val').text(txMbps + ' Mbps');
                }
            }
        });
    };

    polling();
    clienteMonitorLiveInterval = setInterval(polling, 3000);
}

function detenerTraficoTiempoReal() {
    if (clienteMonitorLiveInterval) {
        clearInterval(clienteMonitorLiveInterval);
        clienteMonitorLiveInterval = null;
    }
}

// Ranking de Consumo
function cargarRankingConsumo() {
    var horas = $('#selectPeriodoRanking').val() || 24;
    $('#loading-ranking').show();
    $('#contenedor-ranking').hide();

    $.ajax({
        url: 'controllers/ClienteMonitorController.php?action=top_consumo&horas=' + horas,
        type: 'GET',
        dataType: 'json',
        success: function (res) {
            $('#loading-ranking').hide();
            $('#contenedor-ranking').show();

            if (res.status === 'success' && res.data) {
                renderizarTablaRanking(res.data);
            }
        },
        error: function () {
            $('#loading-ranking').hide();
            $('#contenedor-ranking').show();
        }
    });
}

function renderizarGraficaTopConsumoSummary(topData) {
    var container = document.querySelector("#chart-top-clientes-summary");
    if (!container) return;
    container.innerHTML = "";

    if (!topData || topData.length === 0) {
        container.innerHTML = '<div class="text-center py-4 text-muted small">No hay tráfico registrado para el Top 5.</div>';
        return;
    }

    var top5 = topData.slice(0, 5);
    var names = [];
    var valuesMB = [];

    top5.forEach(function (c) {
        names.push(c.nombre_cliente);
        valuesMB.push(parseFloat(c.total_mb) || 0);
    });

    var options = {
        series: [{
            name: 'MB Transferidos',
            data: valuesMB
        }],
        chart: {
            type: 'bar',
            height: 180,
            toolbar: { show: false }
        },
        plotOptions: {
            bar: {
                borderRadius: 4,
                horizontal: true,
                barHeight: '55%'
            }
        },
        colors: ['#0d6efd'],
        dataLabels: {
            enabled: true,
            formatter: function (val) {
                return val >= 1024 ? (val / 1024).toFixed(2) + ' GB' : val.toFixed(0) + ' MB';
            },
            style: { fontSize: '11px', colors: ['#fff'] }
        },
        xaxis: {
            categories: names,
            labels: {
                formatter: function (val) {
                    return val >= 1024 ? (val / 1024).toFixed(1) + ' GB' : val + ' MB';
                }
            }
        },
        yaxis: {
            labels: {
                maxWidth: 160
            }
        },
        tooltip: {
            y: {
                formatter: function (val) {
                    return val >= 1024 ? (val / 1024).toFixed(2) + ' GB' : val.toFixed(2) + ' MB';
                }
            }
        }
    };

    if (chartTopClientesSummary) {
        chartTopClientesSummary.destroy();
    }
    chartTopClientesSummary = new ApexCharts(container, options);
    chartTopClientesSummary.render();
}

function renderizarTablaRanking(data) {
    var tbody = $('#tbodyRankingConsumo');
    tbody.empty();

    if (!data || data.length === 0) {
        tbody.append('<tr><td colspan="11" class="text-center py-4 text-muted"><i class="bi bi-info-circle me-1"></i>No hay registros de tráfico acumulado para este período. Por favor asegúrese de que el script cron esté ejecutándose.</td></tr>');
        renderizarGraficaTopConsumoSummary([]);
        return;
    }

    renderizarGraficaTopConsumoSummary(data);

    var maxTotalMb = parseFloat(data[0].total_mb) || 1;

    data.forEach(function (item, idx) {
        var pos = idx + 1;
        var badgePos = '<span class="badge bg-secondary rounded-pill">' + pos + '</span>';
        if (pos === 1) badgePos = '<span class="badge bg-warning text-dark rounded-pill fs-6"><i class="bi bi-trophy-fill me-1"></i>1</span>';
        if (pos === 2) badgePos = '<span class="badge bg-light text-dark border rounded-pill fs-6"><i class="bi bi-award-fill text-secondary me-1"></i>2</span>';
        if (pos === 3) badgePos = '<span class="badge bg-danger rounded-pill fs-6"><i class="bi bi-award-fill me-1"></i>3</span>';

        var porcentaje = Math.min(100, Math.round((item.total_mb / maxTotalMb) * 100));

        var targetStr = (item.tipo_conexion === 'pppoe')
            ? '<span class="badge bg-primary me-1">PPPoE</span>' + htmlspecialcharsJS(item.pppoe_usuario || '')
            : '<span class="badge bg-info text-dark me-1">Estática</span>' + htmlspecialcharsJS(item.ip_cliente || '');

        var tr = '<tr>' +
            '<td class="text-center fw-bold">' + badgePos + '</td>' +
            '<td><strong class="text-dark">' + htmlspecialcharsJS(item.nombre_cliente) + '</strong></td>' +
            '<td><small>' + targetStr + '</small></td>' +
            '<td><small class="text-muted"><i class="bi bi-router me-1"></i>' + htmlspecialcharsJS(item.mikrotik_nombre) + '</small></td>' +
            '<td>' +
                '<div class="d-flex align-items-center gap-2">' +
                    '<div class="progress flex-grow-1" style="height: 8px;">' +
                        '<div class="progress-bar bg-primary" role="progressbar" style="width: ' + porcentaje + '%;"></div>' +
                    '</div>' +
                    '<span class="small fw-semibold text-muted" style="min-width: 35px;">' + porcentaje + '%</span>' +
                '</div>' +
            '</td>' +
            '<td><span class="text-success font-monospace fw-semibold"><i class="bi bi-arrow-down-short"></i>' + item.total_rx_mb + ' MB</span></td>' +
            '<td><span class="text-primary font-monospace fw-semibold"><i class="bi bi-arrow-up-short"></i>' + item.total_tx_mb + ' MB</span></td>' +
            '<td><span class="badge bg-dark fs-6 font-monospace">' + item.total_human + '</span></td>' +
            '<td><small class="text-muted">' + item.avg_rx_mbps + ' Mbps</small></td>' +
            '<td><small class="fw-bold text-dark">' + item.max_rx_mbps + ' Mbps</small></td>' +
            '<td class="text-end">' +
                '<button class="btn btn-sm btn-outline-info" onclick="verDetallesCliente(' + item.id + ')" title="Ver gráfica">' +
                    '<i class="bi bi-graph-up"></i>' +
                '</button>' +
            '</td>' +
            '</tr>';

        tbody.append(tr);
    });
}

// Importador desde MikroTik
function abrirModalImportar() {
    $('#import_mikrotik_id').val('');
    $('#contenedor-resultados-import').hide();
    $('#tbodyImportar').empty();
    $('#btnEjecutarImport').prop('disabled', true);
    var modal = new bootstrap.Modal(document.getElementById('modalImportarCliente'));
    modal.show();
}

function escanearMikrotikImportar() {
    var mkId = $('#import_mikrotik_id').val();
    var tipo = $('#import_tipo').val();

    if (!mkId) {
        Swal.fire('Atención', 'Por favor seleccione un router MikroTik.', 'warning');
        return;
    }

    $('#loading-import').show();
    $('#contenedor-resultados-import').hide();
    $('#tbodyImportar').empty();
    $('#btnEjecutarImport').prop('disabled', true);

    $.ajax({
        url: 'controllers/ClienteMonitorController.php?action=sincronizar_queues&mikrotik_id=' + mkId + '&tipo=' + tipo,
        type: 'GET',
        dataType: 'json',
        success: function (res) {
            $('#loading-import').hide();
            $('#contenedor-resultados-import').show();

            importItemsDisponibles = [];
            var items = res.data || res.queues || res.secrets || [];

            if (res.success && items.length > 0) {
                $('#import-count-msg').text(items.length + ' elemento(s) escaneado(s)');
                var tbody = $('#tbodyImportar');

                items.forEach(function (it, idx) {
                    var displayNombre = it.nombre || it.name || it['.id'] || 'Item ' + idx;
                    var realTarget = it.ip || it.usuario || it.target || it.address || it.remote_address || '--';
                    var displayComment = it.comentario || it.comment || '--';
                    
                    // Ajustar display para raw PPPoE (donde .name es el usuario y .comment es el nombre real)
                    if (tipo === 'pppoe' && it.name && !it.usuario) {
                        realTarget = it.name;
                        displayNombre = it.comment || it.name;
                    }

                    importItemsDisponibles.push({
                        idx: idx,
                        name: displayNombre,
                        target: realTarget,
                        comment: displayComment,
                        tipo: tipo,
                        mikrotik_id: mkId
                    });

                    var tr = '<tr>' +
                        '<td><input class="form-check-input check-import-item" type="checkbox" data-idx="' + idx + '" onchange="actualizarEstadoBotonImport()"></td>' +
                        '<td><strong>' + htmlspecialcharsJS(displayNombre) + '</strong></td>' +
                        '<td><code>' + htmlspecialcharsJS(realTarget) + '</code></td>' +
                        '<td><small class="text-muted">' + htmlspecialcharsJS(displayComment) + '</small></td>' +
                        '</tr>';
                    tbody.append(tr);
                });
            } else {
                $('#import-count-msg').text('No se encontraron registros activos en el router.');
            }
        },
        error: function () {
            $('#loading-import').hide();
            Swal.fire('Error', 'No se pudo consultar el MikroTik seleccionado.', 'error');
        }
    });
}

function toggleSeleccionarTodosImport(checkbox) {
    var checked = $(checkbox).is(':checked');
    $('.check-import-item').prop('checked', checked);
    actualizarEstadoBotonImport();
}

function actualizarEstadoBotonImport() {
    var count = $('.check-import-item:checked').length;
    $('#btnEjecutarImport').prop('disabled', count === 0);
}

function ejecutarImportacionMasiva() {
    var seleccionados = [];
    $('.check-import-item:checked').each(function () {
        var idx = $(this).data('idx');
        if (importItemsDisponibles[idx]) {
            seleccionados.push(importItemsDisponibles[idx]);
        }
    });

    if (seleccionados.length === 0) return;

    $('#btnEjecutarImport').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Importando...');

    var procesados = 0;
    var total = seleccionados.length;

    seleccionados.forEach(function (item) {
        var nombre = item.name + (item.comment && item.comment !== '--' ? ' (' + item.comment + ')' : '');
        var postData = {
            id: '',
            nombre_cliente: nombre,
            tipo_conexion: item.tipo,
            ip_cliente: item.tipo === 'estatica' ? String(item.target).split('/')[0] : '',
            pppoe_usuario: item.tipo === 'pppoe' ? item.target : '',
            mikrotik_id: item.mikrotik_id,
            estado: 1
        };

        $.ajax({
            url: 'controllers/ClienteMonitorController.php?action=guardar',
            type: 'POST',
            data: postData,
            dataType: 'json',
            complete: function () {
                procesados++;
                if (procesados >= total) {
                    $('#btnEjecutarImport').prop('disabled', false).html('<i class="bi bi-check-circle me-1"></i>Importar Seleccionados');
                    bootstrap.Modal.getInstance(document.getElementById('modalImportarCliente')).hide();
                    Swal.fire('Importación Completada', total + ' cliente(s) importado(s) para monitoreo.', 'success');
                    if (dataTableClientesMonitor) dataTableClientesMonitor.ajax.reload();
                    cargarRankingConsumo();
                }
            }
        });
    });
}

// Helpers
function formatearBytesJS(bytes) {
    if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes / 1024).toFixed(2) + ' KB';
    return bytes.toFixed(2) + ' B';
}

function htmlspecialcharsJS(str) {
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}
