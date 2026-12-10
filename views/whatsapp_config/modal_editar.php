<!-- Modal Probar WhatsApp -->
<div class="modal fade" id="modalTestWhatsapp" tabindex="-1" aria-labelledby="modalTestWhatsappLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-success text-white py-3">
        <h5 class="modal-title fs-6 fw-bold" id="modalTestWhatsappLabel">
          <i class="bi bi-whatsapp me-2"></i>Probar Envío de WhatsApp (Evolution API)
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <form id="formTestWhatsapp">
        <div class="modal-body p-4">
          <p class="text-muted small mb-3">
            Envía un mensaje de prueba a un número telefónico para verificar que tu servidor, instancia y API Key de Evolution estén funcionando correctamente.
          </p>

          <div class="mb-3">
            <label for="test-telefono" class="form-label fw-semibold small text-muted">Número Telefónico (con código de país) <span class="text-danger">*</span></label>
            <div class="input-group input-group-sm">
              <span class="input-group-text bg-light"><i class="bi bi-telephone-fill"></i></span>
              <input type="text" class="form-control" id="test-telefono" name="telefono" placeholder="Ej. 5215512345678" required>
            </div>
            <small class="form-text text-muted">Incluye código de país sin espacios ni guiones (ej. 521... para México).</small>
          </div>
        </div>

        <div class="modal-footer bg-light py-2">
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-sm btn-success px-4 fw-semibold">
            <i class="bi bi-send-fill me-1"></i> Enviar Mensaje de Prueba
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal QR WhatsApp -->
<div class="modal fade" id="modalQRWhatsapp" tabindex="-1" aria-labelledby="modalQRWhatsappLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header bg-success text-white py-3">
        <h5 class="modal-title fs-6 fw-bold" id="modalQRWhatsappLabel">
          <i class="bi bi-qr-code-scan me-2"></i>Vincular cuenta de WhatsApp
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4 text-center">
        <div id="qr-wa-contenido" style="min-height: 280px;" class="d-flex flex-column align-items-center justify-content-center"></div>
        <ol class="text-start text-muted small mt-3 mb-0">
          <li>Abre WhatsApp en tu teléfono.</li>
          <li>Ve a <b>Ajustes &gt; Dispositivos vinculados &gt; Vincular un dispositivo</b>.</li>
          <li>Escanea este código. Se actualiza automáticamente cada pocos segundos.</li>
        </ol>
      </div>
      <div class="modal-footer bg-light py-2">
        <button type="button" class="btn btn-sm btn-outline-success" onclick="cargarQRWhatsapp()">
          <i class="bi bi-arrow-clockwise me-1"></i> Regenerar QR
        </button>
        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>
