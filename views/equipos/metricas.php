<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
?>

<!-- Header de la vista Metricas -->
<div class="app-content-header">
  <div class="container-fluid">
    <div class="row align-items-center">
      <div class="col-md-6 col-12">
        <h3 class="mb-0 fw-bold d-flex align-items-center">
          <i class="bi bi-bar-chart-line text-warning me-2"></i> Métricas SNMP
        </h3>
        <p class="text-muted small mb-0" id="metricas-equipo-nombre">Cargando información del equipo...</p>
      </div>
      <div class="col-md-6 col-12 text-md-end mt-2 mt-md-0">
        <button class="btn btn-secondary btn-sm shadow-sm" onclick="loadView('equipos/lista')">
          <i class="bi bi-arrow-left me-1"></i> Volver a Equipos
        </button>
      </div>
    </div>
  </div>
</div>

<div class="app-content mt-3">
  <div class="container-fluid">
    <input type="hidden" id="metricas-equipo-id" value="<?php echo $id; ?>">
    
    <div class="card card-outline card-warning shadow-sm">
      <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap">
        <h3 class="card-title fs-6 fw-bold m-0"><i class="bi bi-graph-up me-2"></i> Histórico de Métricas</h3>
        <div class="d-flex align-items-center mt-2 mt-md-0">
          <label class="me-2 small fw-bold text-nowrap">Filtrar por:</label>
          <select class="form-select form-select-sm shadow-sm" id="selectMetricasHoras" style="width: auto;">
            <option value="1">Última Hora (1H)</option>
            <option value="3">Últimas 3 Horas (3H)</option>
            <option value="5">Últimas 5 Horas (5H)</option>
            <option value="8">Últimas 8 Horas (8H)</option>
            <option value="24" selected>Último Día (1D)</option>
            <option value="48">Últimos 2 Días (2D)</option>
            <option value="72">Últimos 3 Días (3D)</option>
            <option value="96">Últimos 4 Días (4D)</option>
            <option value="120">Últimos 5 Días (5D)</option>
            <option value="144">Últimos 6 Días (6D)</option>
            <option value="168">Últimos 7 Días (7D)</option>
          </select>
        </div>
      </div>
      <div class="card-body">
         <div class="row mb-4">
             <div class="col-12">
                 <h5 class="fw-bold text-center text-secondary">Tasas de Transferencia (Mbps)</h5>
                 <div style="position: relative; height: 350px; width: 100%;">
                    <canvas id="chartMetricasTrafico"></canvas>
                 </div>
             </div>
         </div>
         <hr class="text-muted">
         <div class="row mt-4">
             <div class="col-12 col-md-6 mb-4">
                 <h5 class="fw-bold text-center text-secondary">Nivel de Señal RSSI (dBm)</h5>
                 <div style="position: relative; height: 280px; width: 100%;">
                    <canvas id="chartMetricasRssi"></canvas>
                 </div>
             </div>
             <div class="col-12 col-md-6 mb-4">
                 <h5 class="fw-bold text-center text-secondary">Calidad de Enlace CCQ (%)</h5>
                 <div style="position: relative; height: 280px; width: 100%;">
                    <canvas id="chartMetricasCcq"></canvas>
                 </div>
             </div>
         </div>
      </div>
    </div>
  </div>
</div>
