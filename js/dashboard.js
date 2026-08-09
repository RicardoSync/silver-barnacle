let dashboardInterval;
let trafficRealtimeInterval;
let serverTrafficInterval;
let clockInterval;
let mikrotikDialsInterval;
let previousNodeStates = {};
let currentDashboardFilter = 'all';
let currentDashboardSearch = '';
let lastFetchedNodes = [];
let chartPingRealtime = null;
let chartServerTrafficRealtime = null;
let lastServerTrafficSample = null;
let selectedServerIface = 'total';

let pingChartData = {
    labels: [],
    google: [],
    cloudflare: []
};

let serverTrafficChartData = {
    labels: [],
    rx: [],
    tx: []
};

function initDashboardModule() {
    // 1. Iniciar reloj digital
    startDigitalClock();

    // 2. Inicializar gráfica real-time de pings
    initRealtimePingCharts();

    // 3. Inicializar gráfica real-time de tráfico servidor local
    initServerTrafficChart();
    fetchServerTraffic();

    // 4. Cargar datos generales
    loadDashboardData();

    if (dashboardInterval) clearInterval(dashboardInterval);
    // Refresh general cada 2 segundos por AJAX
    dashboardInterval = setInterval(loadDashboardData, 2000);

    if (trafficRealtimeInterval) clearInterval(trafficRealtimeInterval);
    // Refresh pings 8.8.8.8 & 1.1.1.1 cada 1 segundo por AJAX
    trafficRealtimeInterval = setInterval(fetchRealtimePings, 1000);

    if (serverTrafficInterval) clearInterval(serverTrafficInterval);
    // Refresh tráfico de servidor local cada 2 segundos por AJAX
    serverTrafficInterval = setInterval(fetchServerTraffic, 2000);

    // 5. Inicializar clima
    initDashboardWeather();
}

window.initDashboardModule = initDashboardModule;
window.loadDashboardData = loadDashboardData;

// Lógica de clima del Dashboard
function initDashboardWeather() {
    const cached = localStorage.getItem('weather_cache');
    if (cached) {
        try {
            const data = JSON.parse(cached);
            window.updateDashboardWeatherCard(data.weather, data.location);
            return;
        } catch (e) {}
    }
    
    // Si no hay caché, intentamos disparar la detección global del clima
    if (typeof window.initWeatherSystem === 'function') {
        window.initWeatherSystem();
    }
}

window.updateDashboardWeatherCard = function(weatherData, locationName) {
    const cardEl = document.getElementById('dashboard-weather-card-element');
    if (!cardEl) return;

    const current = weatherData.current;
    if (!current) return;

    // Mostrar la tarjeta
    cardEl.style.display = 'block';

    // Obtener traducción del código WMO
    const meta = typeof window.getWeatherMeta === 'function'
        ? window.getWeatherMeta(current.weather_code, current.is_day)
        : { icon: 'bi-cloud-fill', desc: 'nublado', color: 'text-secondary' };

    const tempEl = document.getElementById('dash-weather-temp');
    const descEl = document.getElementById('dash-weather-desc');
    const locEl = document.getElementById('dash-weather-location');
    const iconEl = document.getElementById('dash-weather-icon');
    const humEl = document.getElementById('dash-weather-humidity');
    const windEl = document.getElementById('dash-weather-wind');

    if (tempEl) tempEl.innerText = `${Math.round(current.temperature_2m)}°C`;
    if (descEl) descEl.innerText = meta.desc;
    if (locEl) locEl.innerText = locationName;
    if (iconEl) {
        iconEl.className = `bi ${meta.icon} ${meta.color} fs-1 me-3`;
    }
    if (humEl) humEl.innerText = `${current.relative_humidity_2m}%`;
    if (windEl) windEl.innerText = `${current.wind_speed_10m.toFixed(1)} km/h`;
};

// Reloj Digital Header
function startDigitalClock() {
    if (clockInterval) clearInterval(clockInterval);
    const updateClock = () => {
        const now = new Date();
        const clockEl = document.getElementById('noc-digital-clock');
        const dateEl = document.getElementById('noc-date-string');

        if (clockEl) {
            clockEl.innerText = now.toLocaleTimeString('es-MX', { hour12: true });
        }
        if (dateEl) {
            const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
            dateEl.innerText = now.toLocaleDateString('es-MX', options);
        }
    };
    updateClock();
    clockInterval = setInterval(updateClock, 1000);
}

// Pantalla completa
window.toggleFullScreen = function () {
    if (!document.fullscreenElement) {
        document.documentElement.requestFullscreen().catch(err => {
            console.log(`Error attempting to enable fullscreen: ${err.message}`);
        });
    } else {
        document.exitFullscreen();
    }
};

// Inicializar Chart.js para Ping a Google y Cloudflare unificado
function initRealtimePingCharts() {
    const ctx = document.getElementById('chart-ping-realtime');
    if (!ctx) return;

    let canvasCtx = ctx.getContext('2d');
    
    // Gradients for area fills
    let gradientGoogle = canvasCtx.createLinearGradient(0, 0, 0, 250);
    gradientGoogle.addColorStop(0, 'rgba(239, 68, 68, 0.15)');
    gradientGoogle.addColorStop(1, 'rgba(239, 68, 68, 0.0)');

    let gradientCloudflare = canvasCtx.createLinearGradient(0, 0, 0, 250);
    gradientCloudflare.addColorStop(0, 'rgba(245, 158, 11, 0.15)');
    gradientCloudflare.addColorStop(1, 'rgba(245, 158, 11, 0.0)');

    if (chartPingRealtime) chartPingRealtime.destroy();
    
    chartPingRealtime = new Chart(canvasCtx, {
        type: 'line',
        data: {
            labels: pingChartData.labels,
            datasets: [
                {
                    label: 'Google (8.8.8.8)',
                    data: pingChartData.google,
                    borderColor: '#ef4444',
                    backgroundColor: gradientGoogle,
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 1,
                    pointHoverRadius: 4,
                    pointBackgroundColor: '#ef4444'
                },
                {
                    label: 'Cloudflare (1.1.1.1)',
                    data: pingChartData.cloudflare,
                    borderColor: '#f59e0b',
                    backgroundColor: gradientCloudflare,
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4,
                    pointRadius: 1,
                    pointHoverRadius: 4,
                    pointBackgroundColor: '#f59e0b'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    labels: {
                        color: '#475569',
                        boxWidth: 12,
                        font: { size: 10 }
                    }
                },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    backgroundColor: 'rgba(15, 23, 42, 0.9)',
                    titleColor: '#f8fafc',
                    bodyColor: '#f8fafc',
                    borderColor: 'rgba(255,255,255,0.1)',
                    borderWidth: 1
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { color: '#94a3b8', font: { size: 9 }, maxTicksLimit: 10 }
                },
                y: {
                    grid: { color: 'rgba(0,0,0,0.04)' },
                    ticks: { color: '#94a3b8', font: { size: 9 } },
                    beginAtZero: true
                }
            }
        }
    });
}

function initHistoricoCharts() {
    const ctxCpu = document.getElementById('chart-historico-cpu');
    const ctxRam = document.getElementById('chart-historico-ram');

    if (ctxCpu) {
        if (chartHistCpu) chartHistCpu.destroy();
        chartHistCpu = new Chart(ctxCpu.getContext('2d'), {
            type: 'line',
            data: { labels: [], datasets: [{ label: 'CPU %', data: [], borderColor: '#3b82f6', backgroundColor: 'rgba(59, 130, 246, 0.1)', borderWidth: 2, fill: true, tension: 0.3, pointRadius: 1 }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#64748b', font: { size: 9 }, maxRotation: 0 } },
                    y: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#64748b', font: { size: 9 } }, beginAtZero: true, suggestedMax: 100 }
                }
            }
        });
    }

    if (ctxRam) {
        if (chartHistRam) chartHistRam.destroy();
        chartHistRam = new Chart(ctxRam.getContext('2d'), {
            type: 'line',
            data: { labels: [], datasets: [{ label: 'RAM %', data: [], borderColor: '#10b981', backgroundColor: 'rgba(16, 185, 129, 0.1)', borderWidth: 2, fill: true, tension: 0.3, pointRadius: 1 }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#64748b', font: { size: 9 }, maxRotation: 0 } },
                    y: { grid: { color: 'rgba(0,0,0,0.05)' }, ticks: { color: '#64748b', font: { size: 9 } }, beginAtZero: true, suggestedMax: 100 }
                }
            }
        });
    }
}

// Consultar Pings cada 1.2s
async function fetchRealtimePings() {
    const timeStr = new Date().toLocaleTimeString('es-MX', { hour12: false });

    try {
        const [resGoogle, resCloudflare] = await Promise.all([
            fetch('controllers/MikrotikController.php?action=api_ping_google'),
            fetch('controllers/MikrotikController.php?action=api_ping_cloudflare')
        ]);

        const dataGoogle = await resGoogle.json();
        const dataCloudflare = await resCloudflare.json();

        const pingGoogle = (dataGoogle.status === 'success') ? dataGoogle.ms : 0;
        const pingCloudflare = (dataCloudflare.status === 'success') ? dataCloudflare.ms : 0;

        const valGoogleEl = document.getElementById('live-ping-google-val');
        const valCloudflareEl = document.getElementById('live-ping-cloudflare-val');

        if (valGoogleEl) valGoogleEl.innerText = `${pingGoogle} ms`;
        if (valCloudflareEl) valCloudflareEl.innerText = `${pingCloudflare} ms`;

        if (chartPingRealtime) {
            pingChartData.labels.push(timeStr);
            pingChartData.google.push(pingGoogle);
            pingChartData.cloudflare.push(pingCloudflare);

            if (pingChartData.labels.length > 30) {
                pingChartData.labels.shift();
                pingChartData.google.shift();
                pingChartData.cloudflare.shift();
            }

            chartPingRealtime.update();
        }
    } catch (e) {
        console.error("Error fetching live pings", e);
    }
}

function initServerTrafficChart() {
    const ctx = document.getElementById('chart-server-traffic-realtime');
    if (!ctx) return;
    const canvasCtx = ctx.getContext('2d');

    let gradientRx = canvasCtx.createLinearGradient(0, 0, 0, 180);
    gradientRx.addColorStop(0, 'rgba(25, 135, 84, 0.25)');
    gradientRx.addColorStop(1, 'rgba(25, 135, 84, 0.0)');

    let gradientTx = canvasCtx.createLinearGradient(0, 0, 0, 180);
    gradientTx.addColorStop(0, 'rgba(13, 202, 240, 0.25)');
    gradientTx.addColorStop(1, 'rgba(13, 202, 240, 0.0)');

    if (chartServerTrafficRealtime) chartServerTrafficRealtime.destroy();

    chartServerTrafficRealtime = new Chart(canvasCtx, {
        type: 'line',
        data: {
            labels: serverTrafficChartData.labels,
            datasets: [
                {
                    label: 'Descarga (RX)',
                    data: serverTrafficChartData.rx,
                    borderColor: '#198754',
                    backgroundColor: gradientRx,
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointRadius: 1,
                    pointHoverRadius: 4
                },
                {
                    label: 'Carga (TX)',
                    data: serverTrafficChartData.tx,
                    borderColor: '#0dcaf0',
                    backgroundColor: gradientTx,
                    borderWidth: 2,
                    fill: true,
                    tension: 0.3,
                    pointRadius: 1,
                    pointHoverRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            plugins: {
                legend: { display: true, position: 'top', labels: { font: { size: 11 } } },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) label += ': ';
                            if (context.parsed.y !== null) {
                                const val = context.parsed.y;
                                label += val >= 1000 ? (val / 1000).toFixed(2) + ' Mbps' : val.toFixed(1) + ' Kbps';
                            }
                            return label;
                        }
                    }
                }
            },
            scales: {
                x: { grid: { display: false }, ticks: { font: { size: 9 }, maxTicksLimit: 12 } },
                y: {
                    grid: { color: 'rgba(0,0,0,0.05)' },
                    ticks: {
                        font: { size: 9 },
                        callback: function(value) {
                            return value >= 1000 ? (value / 1000).toFixed(1) + ' M' : value + ' K';
                        }
                    },
                    beginAtZero: true
                }
            }
        }
    });
}

async function fetchServerTraffic() {
    try {
        const res = await fetch('api.php?action=trafico_servidor_local');
        const json = await res.json();
        if (json.status !== 'success' || !Array.isArray(json.interfaces)) return;

        const timeStr = new Date().toLocaleTimeString('es-MX', { hour12: false });
        const nowTs = json.timestamp;

        // Poblar selector de interfaces si aún no tiene las opciones
        const select = document.getElementById('select-server-iface');
        if (select && select.options.length <= 1) {
            json.interfaces.forEach(ifaceObj => {
                const opt = document.createElement('option');
                opt.value = ifaceObj.interface;
                opt.textContent = ifaceObj.interface;
                select.appendChild(opt);
            });
        }

        if (lastServerTrafficSample) {
            const timeDiff = nowTs - lastServerTrafficSample.timestamp;
            if (timeDiff > 0) {
                let currentRxRateKbps = 0;
                let currentTxRateKbps = 0;

                const selected = selectedServerIface;

                json.interfaces.forEach(currIface => {
                    const prevIface = lastServerTrafficSample.interfaces.find(i => i.interface === currIface.interface);
                    if (prevIface) {
                        if (selected === 'total' || selected === currIface.interface) {
                            const rxDiff = Math.max(0, currIface.rx_bytes - prevIface.rx_bytes);
                            const txDiff = Math.max(0, currIface.tx_bytes - prevIface.tx_bytes);

                            currentRxRateKbps += (rxDiff * 8 / 1024) / timeDiff;
                            currentTxRateKbps += (txDiff * 8 / 1024) / timeDiff;
                        }
                    }
                });

                currentRxRateKbps = Math.round(currentRxRateKbps * 10) / 10;
                currentTxRateKbps = Math.round(currentTxRateKbps * 10) / 10;

                const rxValEl = document.getElementById('server-traffic-rx-val');
                const txValEl = document.getElementById('server-traffic-tx-val');

                if (rxValEl) {
                    const rxTxt = currentRxRateKbps >= 1000
                        ? (currentRxRateKbps / 1000).toFixed(2) + ' Mbps'
                        : currentRxRateKbps + ' Kbps';
                    rxValEl.innerHTML = `<i class="bi bi-download me-1"></i>RX: ${rxTxt}`;
                }

                if (txValEl) {
                    const txTxt = currentTxRateKbps >= 1000
                        ? (currentTxRateKbps / 1000).toFixed(2) + ' Mbps'
                        : currentTxRateKbps + ' Kbps';
                    txValEl.innerHTML = `<i class="bi bi-upload me-1"></i>TX: ${txTxt}`;
                }

                if (chartServerTrafficRealtime) {
                    serverTrafficChartData.labels.push(timeStr);
                    serverTrafficChartData.rx.push(currentRxRateKbps);
                    serverTrafficChartData.tx.push(currentTxRateKbps);

                    if (serverTrafficChartData.labels.length > 30) {
                        serverTrafficChartData.labels.shift();
                        serverTrafficChartData.rx.shift();
                        serverTrafficChartData.tx.shift();
                    }

                    chartServerTrafficRealtime.update();
                }
            }
        }

        lastServerTrafficSample = {
            timestamp: nowTs,
            interfaces: json.interfaces
        };
    } catch (e) {
        console.error('Error fetching server traffic:', e);
    }
}

window.onServerIfaceChange = function() {
    const select = document.getElementById('select-server-iface');
    if (select) {
        selectedServerIface = select.value;
        serverTrafficChartData.labels = [];
        serverTrafficChartData.rx = [];
        serverTrafficChartData.tx = [];
        if (chartServerTrafficRealtime) {
            chartServerTrafficRealtime.update();
        }
    }
};

window.setDashboardFilter = function (filter) {
    currentDashboardFilter = filter;

    const buttons = document.querySelectorAll('#wisp-filter-buttons button');
    buttons.forEach(btn => {
        if (btn.dataset.filter === filter) {
            btn.classList.add('active', 'btn-light');
            btn.classList.remove('btn-outline-light');
        } else {
            btn.classList.remove('active', 'btn-light');
            btn.classList.add('btn-outline-light');
        }
    });

    renderFilteredNodes();
};

window.onDashboardSearchChange = function (query) {
    currentDashboardSearch = (query || '').toLowerCase().trim();
    renderFilteredNodes();
};

function loadMikrotikResourceDials() {
    // Función obsoleta en el nuevo diseño
}

// Cargar Datos NOC
function loadDashboardData() {
    fetch('controllers/MikrotikController.php?action=api_dashboard_noc')
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                const kpis = data.data.kpis;
                const nodos = data.data.nodos;

                // Actualizar Banners de disponibilidad
                const availEl = document.getElementById('kpi-available-count');
                const unavailEl = document.getElementById('kpi-unavailable-count');
                const warnEl = document.getElementById('kpi-warning-count');
                const totalEl = document.getElementById('kpi-total-count');

                if (availEl) availEl.innerText = kpis.online;
                if (unavailEl) unavailEl.innerText = kpis.offline;
                if (warnEl) warnEl.innerText = kpis.alertas;
                if (totalEl) totalEl.innerText = kpis.total;

                // Bordes de alerta si hay caídas/alertas (Estilo simple Bootstrap)
                const offlineCard = document.getElementById('kpi-offline-card-wrapper');
                if (offlineCard) {
                    if (kpis.offline > 0) {
                        offlineCard.classList.add('border', 'border-danger');
                    } else {
                        offlineCard.classList.remove('border', 'border-danger');
                    }
                }
                const warningCard = document.getElementById('kpi-warning-card-wrapper');
                if (warningCard) {
                    if (kpis.alertas > 0) {
                        warningCard.classList.add('border', 'border-warning');
                    } else {
                        warningCard.classList.remove('border', 'border-warning');
                    }
                }

                // Barras de Progreso CPU y RAM del Servidor Local
                const cpuVal = (!kpis.server_cpu || isNaN(parseInt(kpis.server_cpu))) ? 0 : Math.max(0, Math.min(100, parseInt(kpis.server_cpu)));
                const ramVal = (!kpis.server_ram || isNaN(parseInt(kpis.server_ram))) ? 0 : Math.max(0, Math.min(100, parseInt(kpis.server_ram)));

                const cpuText = document.getElementById('gauge-cpu-val');
                const cpuProgress = document.getElementById('progress-cpu-local');
                if (cpuText && cpuProgress) {
                    cpuText.innerText = `${cpuVal}%`;
                    cpuProgress.style.width = `${cpuVal}%`;
                    cpuProgress.className = `progress-bar ${cpuVal > 80 ? 'bg-danger' : (cpuVal > 50 ? 'bg-warning' : 'bg-success')}`;
                }

                const ramText = document.getElementById('gauge-ram-val');
                const ramProgress = document.getElementById('progress-ram-local');
                if (ramText && ramProgress) {
                    ramText.innerText = `${ramVal}%`;
                    ramProgress.style.width = `${ramVal}%`;
                    ramProgress.className = `progress-bar ${ramVal > 80 ? 'bg-danger' : (ramVal > 50 ? 'bg-warning' : 'bg-primary')}`;
                }

                // Calcular Top 3 MikroTiks por Carga CPU
                const topCpuContainer = document.getElementById('dashboard-top-cpu-container');
                if (topCpuContainer) {
                    const mikrotiksOnly = nodos.filter(n => n.tipo === 'mikrotik');
                    mikrotiksOnly.sort((a, b) => {
                        const cpuA = a.cpu_uso !== null ? parseInt(a.cpu_uso) : 0;
                        const cpuB = b.cpu_uso !== null ? parseInt(b.cpu_uso) : 0;
                        return cpuB - cpuA;
                    });
                    const sortedMikrotiks = mikrotiksOnly;
                    if (sortedMikrotiks.length === 0) {
                        topCpuContainer.innerHTML = '<div class="text-center py-3 text-muted small">No hay nodos MikroTik registrados.</div>';
                    } else {
                        let topHtml = '';
                        sortedMikrotiks.forEach(mk => {
                            const cpu = mk.cpu_uso || 0;
                            const barColor = cpu > 80 ? 'bg-danger' : (cpu > 50 ? 'bg-warning' : 'bg-success');
                            topHtml += `
                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-semibold text-dark text-truncate" style="max-width: 170px;" title="${mk.nombre}"><i class="bi bi-router text-muted me-1"></i>${mk.nombre}</span>
                                    <span class="badge bg-light text-dark fw-bold" style="font-size: 10px;">${cpu}%</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar ${barColor}" role="progressbar" style="width: ${cpu}%" aria-valuenow="${cpu}" aria-valuemin="0" aria-valuemax="100"></div>
                                </div>
                            </div>
                            `;
                        });
                        topCpuContainer.innerHTML = topHtml;
                    }
                }

                // Ordenar nodos (Caídos y Alertas primero)
                nodos.sort((a, b) => {
                    let getPriority = (node) => {
                        if (node.estado_noc === 'offline') return 3;
                        if (node.estado_noc === 'alerta') return 2;
                        return 1;
                    };
                    let pA = getPriority(a);
                    let pB = getPriority(b);
                    if (pA !== pB) return pB - pA;
                    return a.nombre.localeCompare(b.nombre);
                });

                // Detectar caídas nuevas
                let newlyOfflineNodes = [];
                nodos.forEach(n => {
                    let prev = previousNodeStates[n.id];
                    if (prev && prev !== 'offline' && n.estado_noc === 'offline') {
                        newlyOfflineNodes.push(n.nombre);
                    }
                    previousNodeStates[n.id] = n.estado_noc;
                });

                lastFetchedNodes = nodos;

                // Renderizar la lista de problemas activos
                renderActiveProblemsTable(nodos);

                const updateEl = document.getElementById('dashboard-last-update');
                if (updateEl) updateEl.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i> Actualizado: ' + new Date().toLocaleTimeString();

                // Cargar estado del widget de servicios web y DNS
                loadDashboardServicesStatus();

                // Cargar widget de monitoreo de clientes
                loadDashboardClientesWidget();
            }
        }).catch(e => console.error("Error al cargar NOC:", e));
}

// Renderizar Tabla de Problemas Activos
function renderActiveProblemsTable(nodes) {
    const tbody = document.getElementById('problems-tbody');
    const badge = document.getElementById('problem-count-badge');
    if (!tbody) return;

    const problemNodes = nodes.filter(n => n.estado_noc === 'offline' || n.estado_noc === 'alerta');

        if (badge) {
            if (problemNodes.length === 0) {
                badge.innerText = 'Red Operativa';
                badge.className = 'badge bg-success';
            } else {
                badge.innerText = `${problemNodes.length} Incidentes`;
                badge.className = 'badge bg-danger';
            }
        }

    if (problemNodes.length === 0) {
        tbody.innerHTML = `
            <tr>
                <td colspan="5" class="text-center py-5 text-muted">
                    <i class="bi bi-shield-fill-check text-success fs-2 d-block mb-2"></i>
                    <span class="fw-semibold">No hay incidentes activos en la red.</span>
                </td>
            </tr>
        `;
        return;
    }

    tbody.innerHTML = '';

    problemNodes.forEach(n => {
        const isOffline = n.estado_noc === 'offline';
        const trClass = isOffline ? 'problem-row-down' : 'problem-row-alert';

        let severityBadge = isOffline
            ? '<span class="badge bg-danger text-white"><i class="bi bi-x-circle-fill me-1"></i>Caído (DOWN)</span>'
            : '<span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle-fill me-1"></i>Alerta / Latencia</span>';

        const pingText = n.ultimo_ping !== null ? `${n.ultimo_ping} ms` : 'OFFLINE';

        const clickAction = n.tipo === 'equipo'
            ? `loadView('equipos/detalles', {id: ${n.id}})`
            : `loadView('mikrotik/detalles', {id: ${n.id}})`;

        tbody.innerHTML += `
            <tr class="${trClass}">
                <td class="fw-bold text-dark">
                    <i class="bi ${n.tipo === 'mikrotik' ? 'bi-router' : 'bi-broadcast-pin'} me-1 text-primary"></i>
                    ${n.nombre}
                </td>
                <td class="font-monospace text-muted">${n.ip_address}</td>
                <td>${severityBadge}</td>
                <td class="font-monospace fw-bold ${isOffline ? 'text-danger' : 'text-warning'}">${pingText}</td>
                <td class="text-end pe-3">
                    <button class="btn btn-xs btn-outline-primary" onclick="${clickAction}" title="Ver Detalles">
                        <i class="bi bi-eye-fill me-1"></i> Ver
                    </button>
                </td>
            </tr>
        `;
    });
}

function renderFilteredNodes() {
    const grid = document.getElementById('noc-grid');
    if (!grid) return;

    let filtered = lastFetchedNodes.filter(n => {
        if (currentDashboardFilter === 'offline' && n.estado_noc !== 'offline') return false;
        if (currentDashboardFilter === 'alerta' && n.estado_noc !== 'alerta') return false;
        if (currentDashboardFilter === 'online' && n.estado_noc !== 'online') return false;

        if (currentDashboardSearch) {
            const nom = (n.nombre || '').toLowerCase();
            const ip = (n.ip_address || '').toLowerCase();
            if (!nom.includes(currentDashboardSearch) && !ip.includes(currentDashboardSearch)) {
                return false;
            }
        }

        return true;
    });

    if (filtered.length === 0) {
        grid.innerHTML = `
            <div class="text-center text-muted py-5 w-100">
                <i class="bi bi-search fs-3 text-muted d-block mb-1"></i>
                Sin coincidencias en los filtros.
            </div>
        `;
        return;
    }

    renderColmenaView(grid, filtered);
}

// Renderizado de Matriz Colmena Hexagonal (Estilo Zabbix Light)
function renderColmenaView(grid, nodes) {
    grid.className = 'wisp-colmena-container';

    const containerWidth = grid.clientWidth || 500;
    const hexWidth = 100;
    const itemsPerRow = Math.max(2, Math.floor(containerWidth / hexWidth));

    let html = '<div class="hex-grid-wrapper">';
    let currentRowNodes = [];
    let rowIdx = 0;

    nodes.forEach((n, index) => {
        currentRowNodes.push(n);
        if (currentRowNodes.length === itemsPerRow || index === nodes.length - 1) {
            const isOddRow = (rowIdx % 2 !== 0);
            const rowStyle = isOddRow ? 'style="padding-left: 52px;"' : '';

            html += `<div class="hex-row" ${rowStyle}>`;
            currentRowNodes.forEach(node => {
                html += createHexNodeHtml(node);
            });
            html += `</div>`;

            currentRowNodes = [];
            rowIdx++;
        }
    });

    html += '</div>';
    grid.innerHTML = html;
}

// Generador HTML de Hexágono Light estilo Zabbix
function createHexNodeHtml(n) {
    let statusClass = 'online';
    let statusText = 'UP';

    if (n.estado_noc === 'offline') {
        statusClass = 'offline';
        statusText = 'DOWN';
    } else if (n.estado_noc === 'alerta') {
        statusClass = 'alerta';
        statusText = 'ALERTA';
    }

    const pingMs = n.ultimo_ping !== null ? n.ultimo_ping : null;
    let badgeText = pingMs !== null ? `${pingMs}ms` : 'OFF';

    const clickAction = n.tipo === 'equipo'
        ? `loadView('equipos/detalles', {id: ${n.id}})`
        : `loadView('mikrotik/detalles', {id: ${n.id}})`;

    const safeName = (n.nombre || '').replace(/"/g, '&quot;');
    const pingHistJson = JSON.stringify(n.ping_history || []).replace(/"/g, '&quot;');

    return `
        <div class="hex-node ${statusClass}" 
             onclick="${clickAction}"
             onmouseenter="showHexTooltip(event, this)" 
             onmouseleave="hideHexTooltip()"
             data-nombre="${safeName}"
             data-ip="${n.ip_address}"
             data-estado="${statusText}"
             data-ping="${badgeText}"
             data-cpu="${n.cpu_uso || 0}%"
             data-ram="${n.ram_uso || 0}%"
             data-trafico="${n.trafico_mbps || 'N/A'} Mbps"
             data-tipo="${n.tipo}"
             data-history="${pingHistJson}">
             
            <div class="hex-inner">
                <div class="hex-title" title="${safeName}">${safeName}</div>
                <div class="hex-status">${statusText}</div>
                <div class="hex-ping">${badgeText}</div>
            </div>
        </div>
    `;
}

// Función para limpiar todos los intervalos del Dashboard NOC
window.clearDashboardIntervals = function () {
    if (dashboardInterval) clearInterval(dashboardInterval);
    if (trafficRealtimeInterval) clearInterval(trafficRealtimeInterval);
    if (serverTrafficInterval) clearInterval(serverTrafficInterval);
    if (clockInterval) clearInterval(clockInterval);
    if (mikrotikDialsInterval) clearInterval(mikrotikDialsInterval);
    hideHexTooltip();
};

// Tooltip flotante Zabbix Style
let hexTooltipChart = null;

window.showHexTooltip = function (e, element) {
    const tt = document.getElementById('hex-tooltip');
    if (!tt) return;

    const ds = element.dataset;
    const isOffline = ds.estado === 'DOWN';
    const isAlerta = ds.estado === 'ALERTA';
    const statusColor = isOffline ? 'text-danger' : (isAlerta ? 'text-warning' : 'text-success');

    let extraHtml = '';
    if (ds.tipo !== 'equipo') {
        extraHtml = `
            <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">CPU:</span> 
                <span class="fw-bold text-dark">${ds.cpu}</span>
            </div>
            <div class="d-flex justify-content-between mb-1">
                <span class="text-muted">RAM:</span> 
                <span class="fw-bold text-dark">${ds.ram}</span>
            </div>
            <div class="d-flex justify-content-between mb-2">
                <span class="text-muted">Tráfico:</span> 
                <span class="text-primary fw-bold">${ds.trafico}</span>
            </div>
        `;
    }

    tt.innerHTML = `
        <div class="fw-bold border-bottom border-secondary border-opacity-25 pb-1 mb-2 text-primary">
            <i class="bi bi-router me-1"></i> ${ds.nombre}
        </div>
        <div class="d-flex justify-content-between mb-1">
            <span class="text-muted">Estado:</span> 
            <span class="fw-bold ${statusColor}">${ds.estado}</span>
        </div>
        <div class="d-flex justify-content-between mb-1">
            <span class="text-muted">IP:</span> 
            <span class="font-monospace text-dark">${ds.ip}</span>
        </div>
        <div class="d-flex justify-content-between mb-1">
            <span class="text-muted">Ping:</span> 
            <span class="fw-bold font-monospace text-dark">${ds.ping}</span>
        </div>
        ${extraHtml}
        <div style="height: 50px; width: 100%; margin-top: 6px;">
            <canvas id="hex-tooltip-chart"></canvas>
        </div>
    `;

    tt.style.display = 'block';

    const rect = element.getBoundingClientRect();
    tt.style.left = (rect.left + rect.width / 2 + window.scrollX) + 'px';
    tt.style.top = (rect.top + window.scrollY - 10) + 'px';

    let history = [];
    try { history = JSON.parse(ds.history || '[]'); } catch (e) { }

    const ctx = document.getElementById('hex-tooltip-chart').getContext('2d');
    if (hexTooltipChart) hexTooltipChart.destroy();

    const chartColor = isOffline ? '#dc3545' : (isAlerta ? '#f59e0b' : '#10b981');

    hexTooltipChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: history.map((_, i) => ''),
            datasets: [{
                data: history,
                borderColor: chartColor,
                backgroundColor: chartColor + '33',
                borderWidth: 2,
                pointRadius: 0,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false }, tooltip: { enabled: false } },
            scales: {
                x: { display: false },
                y: { display: false, min: 0 }
            }
        }
    });
};

window.hideHexTooltip = function () {
    const tt = document.getElementById('hex-tooltip');
    if (tt) tt.classList.remove('active');
};

function loadDashboardServicesStatus() {
    const container = document.getElementById('dashboard-services-container');
    if (!container) return;

    fetch('api.php?action=servicios_resumen_dashboard')
        .then(res => res.json())
        .then(res => {
            if (res.status === 'success' && res.data) {
                if (res.data.length === 0) {
                    container.innerHTML = '<div class="text-center py-4 text-muted small">No hay servicios configurados.</div>';
                    return;
                }
                
                let html = '';
                res.data.forEach(s => {
                    let icon = 'bi-globe text-primary';
                    if (s.tipo === 'dns') icon = 'bi-diagram-2 text-info';
                    else if (s.tipo === 'puerto') icon = 'bi-ethernet text-secondary';

                    let ledClass = 'led-success';
                    let stateText = s.ultimo_ms ? `${s.ultimo_ms} ms` : 'UP';
                    if (s.estado_check === 'lento') {
                        ledClass = 'led-warning';
                        stateText = `${s.ultimo_ms} ms`;
                    } else if (s.estado_check === 'offline') {
                        ledClass = 'led-danger';
                        stateText = 'DOWN';
                    }

                    html += `
                    <div class="service-item-row d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center text-truncate me-2">
                            <i class="bi ${icon} me-2 fs-6"></i>
                            <span class="fw-semibold text-dark text-truncate" style="font-size: 13px;" title="${s.nombre}">${s.nombre}</span>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <span class="font-monospace text-muted" style="font-size: 12px;">${stateText}</span>
                            <span class="led-indicator ${ledClass}" title="Estado: ${s.estado_check}"></span>
                        </div>
                    </div>
                    `;
                });

                container.innerHTML = html;
            }
        })
        .catch(e => console.error("Error al cargar resumen de servicios en dashboard:", e));
}

function loadDashboardClientesWidget() {
    const container = document.getElementById('dash-top-clientes-container');
    if (!container) return;

    fetch('controllers/ClienteMonitorController.php?action=top_consumo&horas=24')
        .then(res => res.json())
        .then(res => {
            if (res.status === 'success' && res.data) {
                const data = res.data;
                const totalMonitoreados = res.total || data.length;

                let totalSumMb = 0;
                data.forEach(item => { totalSumMb += parseFloat(item.total_mb) || 0; });
                const totalGbStr = (totalSumMb >= 1024) ? (totalSumMb / 1024).toFixed(2) + ' GB' : totalSumMb.toFixed(0) + ' MB';

                const totalMonEl = document.getElementById('dash-stat-total-monitoreados');
                const totalTrafEl = document.getElementById('dash-stat-trafico-total-24h');
                const topNameEl = document.getElementById('dash-stat-top-client-name');
                const topVolEl = document.getElementById('dash-stat-top-client-vol');

                if (totalMonEl) totalMonEl.innerText = totalMonitoreados;
                if (totalTrafEl) totalTrafEl.innerText = totalGbStr;

                if (data.length > 0) {
                    if (topNameEl) topNameEl.innerText = data[0].nombre_cliente;
                    if (topVolEl) topVolEl.innerText = data[0].total_human;
                } else {
                    if (topNameEl) topNameEl.innerText = 'Sin registros';
                    if (topVolEl) topVolEl.innerText = '0 MB';
                }

                if (data.length === 0) {
                    container.innerHTML = '<div class="text-center py-4 text-muted small"><i class="bi bi-info-circle me-1"></i>No hay consumos registrados en las últimas 24 horas.</div>';
                    return;
                }

                const maxMb = parseFloat(data[0].total_mb) || 1;
                const top5 = data.slice(0, 5);
                let html = '';

                top5.forEach((item, idx) => {
                    const pos = idx + 1;
                    let badgeClass = 'bg-secondary text-white';
                    if (pos === 1) badgeClass = 'bg-warning text-dark';
                    if (pos === 2) badgeClass = 'bg-light text-dark border';
                    if (pos === 3) badgeClass = 'bg-danger text-white';

                    const pct = Math.min(100, Math.round((item.total_mb / maxMb) * 100));

                    html += `
                    <div class="mb-2 pb-2 border-bottom">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="d-flex align-items-center text-truncate me-2">
                                <span class="badge ${badgeClass} rounded-circle me-2" style="width:22px; height:22px; display:inline-flex; align-items:center; justify-content:center; font-size:10px;">${pos}</span>
                                <span class="fw-bold text-dark text-truncate small" style="max-width: 170px;" title="${item.nombre_cliente}">${item.nombre_cliente}</span>
                            </div>
                            <div class="text-end">
                                <span class="badge bg-dark font-monospace">${item.total_human}</span>
                                <small class="text-muted ms-1" style="font-size:11px;">(${item.max_rx_mbps} Mbps pico)</small>
                            </div>
                        </div>
                        <div class="progress" style="height: 6px;">
                            <div class="progress-bar bg-primary" role="progressbar" style="width: ${pct}%;"></div>
                        </div>
                    </div>
                    `;
                });

                container.innerHTML = html;
            }
        })
        .catch(e => console.error("Error al cargar widget de clientes en dashboard:", e));
}
