let chartMetricasTrafico = null;
let chartMetricasRssi = null;
let chartMetricasCcq = null;

function initEquiposMetricasModule() {
    const idEquipo = document.getElementById('metricas-equipo-id').value;
    if (!idEquipo || idEquipo == '0') {
        Swal.fire('Error', 'No se ha proporcionado un equipo válido', 'error');
        return;
    }

    // Cargar nombre del equipo
    fetch(`controllers/EquipoController.php?action=obtener&id=${idEquipo}`)
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success' && data.data) {
                document.getElementById('metricas-equipo-nombre').innerText = `${data.data.nombre} (${data.data.ip_address})`;
            }
        }).catch(err => console.error(err));

    document.getElementById('selectMetricasHoras').addEventListener('change', () => {
        cargarMetricasEquipo(idEquipo);
    });

    cargarMetricasEquipo(idEquipo);
}

function cargarMetricasEquipo(id) {
    const horas = document.getElementById('selectMetricasHoras').value;
    
    // Obtener los datos del backend
    fetch(`controllers/EquipoController.php?action=obtener_metricas&id=${id}&horas=${horas}`)
        .then(res => res.json())
        .then(res => {
            if (res.status === 'success') {
                renderizarGraficos(res.data);
            } else {
                Swal.fire('Atención', res.message || 'No se pudieron cargar las métricas', 'warning');
                renderizarGraficos([]);
            }
        }).catch(err => {
            console.error(err);
            Swal.fire('Error', 'Fallo al obtener las métricas del servidor', 'error');
        });
}

function renderizarGraficos(data) {
    if (chartMetricasTrafico) chartMetricasTrafico.destroy();
    if (chartMetricasRssi) chartMetricasRssi.destroy();
    if (chartMetricasCcq) chartMetricasCcq.destroy();

    const timeLabels = data.map(d => new Date(d.fecha_hora.replace(' ', 'T')));
    
    const txData = data.map(d => parseFloat(d.tx_rate_mbps) || 0);
    const rxData = data.map(d => parseFloat(d.rx_rate_mbps) || 0);
    const rssiData = data.map(d => parseInt(d.rssi_dbm) || 0);
    const ccqData = data.map(d => parseInt(d.ccq_porcentaje) || 0);

    const commonOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'top' },
            tooltip: { mode: 'index', intersect: false }
        },
        scales: {
            x: {
                type: 'time',
                time: { tooltipFormat: 'dd MMM yyyy HH:mm' },
                grid: { display: false }
            }
        }
    };

    // Gráfico de Tráfico (Tx/Rx)
    const ctxTrafico = document.getElementById('chartMetricasTrafico').getContext('2d');
    chartMetricasTrafico = new Chart(ctxTrafico, {
        type: 'line',
        data: {
            labels: timeLabels,
            datasets: [
                {
                    label: 'TX Rate (Mbps)',
                    data: txData,
                    borderColor: '#0dcaf0',
                    backgroundColor: 'rgba(13, 202, 240, 0.1)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                    borderWidth: 2
                },
                {
                    label: 'RX Rate (Mbps)',
                    data: rxData,
                    borderColor: '#20c997',
                    backgroundColor: 'rgba(32, 201, 151, 0.1)',
                    fill: true,
                    tension: 0.3,
                    pointRadius: 0,
                    borderWidth: 2
                }
            ]
        },
        options: {
            ...commonOptions,
            scales: {
                ...commonOptions.scales,
                y: { beginAtZero: true, title: { display: true, text: 'Mbps' } }
            }
        }
    });

    // Gráfico RSSI
    const ctxRssi = document.getElementById('chartMetricasRssi').getContext('2d');
    chartMetricasRssi = new Chart(ctxRssi, {
        type: 'line',
        data: {
            labels: timeLabels,
            datasets: [{
                label: 'RSSI (dBm)',
                data: rssiData,
                borderColor: '#dc3545',
                backgroundColor: 'rgba(220, 53, 69, 0.1)',
                fill: true,
                tension: 0.3,
                pointRadius: 0,
                borderWidth: 2
            }]
        },
        options: {
            ...commonOptions,
            scales: {
                ...commonOptions.scales,
                y: { title: { display: true, text: 'dBm' } }
            }
        }
    });

    // Gráfico CCQ
    const ctxCcq = document.getElementById('chartMetricasCcq').getContext('2d');
    chartMetricasCcq = new Chart(ctxCcq, {
        type: 'line',
        data: {
            labels: timeLabels,
            datasets: [{
                label: 'CCQ (%)',
                data: ccqData,
                borderColor: '#ffc107',
                backgroundColor: 'rgba(255, 193, 7, 0.1)',
                fill: true,
                tension: 0.3,
                pointRadius: 0,
                borderWidth: 2
            }]
        },
        options: {
            ...commonOptions,
            scales: {
                ...commonOptions.scales,
                y: { min: 0, max: 100, title: { display: true, text: 'Porcentaje (%)' } }
            }
        }
    });
}

window.initEquiposMetricasModule = initEquiposMetricasModule;
