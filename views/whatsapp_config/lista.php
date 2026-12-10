<div class="app-content-header mb-3">
  <div class="container-fluid">
    <div class="row align-items-center">
      <div class="col-sm-6">
        <h3 class="mb-0 fw-bold d-flex align-items-center">
          <i class="bi bi-whatsapp text-success me-2 fs-3"></i>
          <span>Configuración WhatsApp (Evolution API)</span>
        </h3>
        <small class="text-muted">Conexión con Evolution API, vinculación por QR y envío de notificaciones automáticas de red</small>
      </div>
      <div class="col-sm-6 text-end">
        <button type="button" class="btn btn-outline-success shadow-sm me-2" onclick="openModalTestWhatsapp()">
          <i class="bi bi-send-fill me-1"></i> Probar Envío
        </button>
        <button type="button" class="btn btn-success shadow-sm" onclick="cargarConfiguracion()">
          <i class="bi bi-arrow-clockwise me-1"></i> Recargar
        </button>
      </div>
    </div>
  </div>
</div>

<div class="app-content">
  <div class="container-fluid">
    <div class="row g-3">
      <!-- Parámetros -->
      <div class="col-lg-7 col-12">
        <div class="card card-outline card-success shadow-sm rounded-3 h-100">
          <div class="card-header bg-white py-3">
            <h3 class="card-title fs-6 fw-bold m-0 text-dark">
              <i class="bi bi-gear-wide-connected text-success me-2"></i>Parámetros de Evolution API
            </h3>
          </div>

          <form id="formWhatsappConfig">
            <div class="card-body p-4">
              <!-- URL servidor Evolution -->
              <div class="mb-3">
                <label for="waha_url" class="form-label fw-semibold small text-muted">
                  URL del Servidor Evolution API <span class="text-danger">*</span>
                </label>
                <div class="input-group input-group-sm">
                  <span class="input-group-text bg-light"><i class="bi bi-link-45deg"></i></span>
                  <input type="text" class="form-control" id="waha_url" name="waha_url" placeholder="https://evo.midominio.com" required>
                </div>
                <small class="form-text text-muted">Solo la URL base del servidor, ej. <code>http://192.168.1.50:8080</code>. Las rutas <code>/message/sendText</code> e <code>/instance/connect</code> se agregan automáticamente.</small>
              </div>

              <!-- Instancia -->
              <div class="mb-3">
                <label for="api_secret" class="form-label fw-semibold small text-muted">
                  Nombre de la Instancia <span class="text-danger">*</span>
                </label>
                <div class="input-group input-group-sm">
                  <span class="input-group-text bg-light"><i class="bi bi-phone"></i></span>
                  <input type="text" class="form-control" id="api_secret" name="api_secret" placeholder="monitoreo" required>
                </div>
                <small class="form-text text-muted">Nombre de la instancia en Evolution API. Si no existe, puedes crearla desde el panel de conexión.</small>
              </div>

              <!-- API Key -->
              <div class="mb-3">
                <label for="waha_api_key" class="form-label fw-semibold small text-muted">
                  API Key <span class="text-danger">*</span>
                </label>
                <div class="input-group input-group-sm">
                  <span class="input-group-text bg-light"><i class="bi bi-key-fill"></i></span>
                  <input type="password" class="form-control" id="waha_api_key" name="waha_api_key" placeholder="Token / API Key de Evolution" required>
                  <button class="btn btn-outline-secondary" type="button" onclick="toggleApiKeyVisibility()" title="Mostrar/Ocultar">
                    <i class="bi bi-eye" id="icon-toggle-apikey"></i>
                  </button>
                </div>
                <small class="form-text text-muted">Se envía en el header <code>apikey</code>. Puede ser la API Key global (necesaria para crear instancias) o el token de la instancia.</small>
              </div>

              <!-- Activo -->
              <div class="form-check form-switch mt-4">
                <input class="form-check-input" type="checkbox" id="wa_activo" name="activo" value="1" checked>
                <label class="form-check-label fw-semibold small text-dark" for="wa_activo">
                  Notificaciones por WhatsApp activas
                </label>
              </div>
            </div>

            <div class="card-footer bg-light py-3 d-flex justify-content-between align-items-center">
              <button type="button" class="btn btn-sm btn-outline-success" onclick="openModalTestWhatsapp()">
                <i class="bi bi-chat-left-dots-fill me-1"></i> Probar Envío de Alerta
              </button>
              <button type="submit" class="btn btn-sm btn-success px-4 fw-bold">
                <i class="bi bi-check-circle-fill me-1"></i> Guardar Configuración
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Estado de conexión -->
      <div class="col-lg-5 col-12">
        <div class="card shadow-sm rounded-3 h-100">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h3 class="card-title fs-6 fw-bold m-0 text-dark">
              <i class="bi bi-qr-code text-success me-2"></i>Conexión de WhatsApp
            </h3>
            <span id="wa-estado-badge" class="badge bg-secondary px-2 py-1">Sin verificar</span>
          </div>
          <div class="card-body p-4 text-center d-flex flex-column justify-content-center">
            <i id="wa-estado-icono" class="bi bi-phone text-secondary" style="font-size: 3.5rem;"></i>
            <div class="fw-semibold mt-2" id="wa-estado-instancia">—</div>
            <p class="text-muted small mt-2 mb-0" id="wa-estado-texto">Guarda la configuración y verifica el estado de la instancia.</p>
          </div>
          <div class="card-footer bg-light py-3 d-flex flex-wrap gap-2 justify-content-center">
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="verificarEstadoWhatsapp()">
              <i class="bi bi-arrow-repeat me-1"></i> Verificar Estado
            </button>
            <button type="button" class="btn btn-sm btn-success" id="btn-wa-qr" onclick="abrirQRWhatsapp()">
              <i class="bi bi-qr-code-scan me-1"></i> Vincular con QR
            </button>
            <button type="button" class="btn btn-sm btn-outline-danger d-none" id="btn-wa-logout" onclick="desconectarWhatsapp()">
              <i class="bi bi-box-arrow-right me-1"></i> Desconectar
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>
