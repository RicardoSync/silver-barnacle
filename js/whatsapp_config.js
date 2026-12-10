function initWhatsappConfigModule() {
    cargarConfiguracion();

    // Eliminar el event listener anterior si existe (para evitar doble submit si se navega de un lado a otro)
    $('#formWhatsappConfig').off('submit').on('submit', function(e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const originalText = btn.html();
        btn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Guardando...').prop('disabled', true);

        $.ajax({
            url: 'controllers/WhatsappConfigController.php?action=guardar',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                if(response.status === 'success') {
                    Swal.fire('Guardado', response.message, 'success');
                    verificarEstadoWhatsapp();
                } else {
                    Swal.fire('Error', response.message || 'Error desconocido', 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'No se pudo conectar con el servidor', 'error');
            },
            complete: function() {
                btn.html(originalText).prop('disabled', false);
            }
        });
    });
    // Listener para enviar mensaje de prueba
    $('#formTestWhatsapp').off('submit').on('submit', function(e) {
        e.preventDefault();
        const btn = $(this).find('button[type="submit"]');
        const originalText = btn.html();
        btn.html('<span class="spinner-border spinner-border-sm"></span> Enviando...').prop('disabled', true);

        $.ajax({
            url: 'controllers/WhatsappConfigController.php?action=enviar_prueba',
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    $('#modalTestWhatsapp').modal('hide');
                    Swal.fire('¡Enviado!', response.message, 'success');
                } else {
                    Swal.fire('Error al Enviar', response.message || 'No se pudo enviar el mensaje', 'error');
                }
            },
            error: function() {
                Swal.fire('Error', 'No se pudo conectar con el controlador de WhatsApp', 'error');
            },
            complete: function() {
                btn.html(originalText).prop('disabled', false);
            }
        });
    });
}

const WA_CTRL = 'controllers/WhatsappConfigController.php';
let waQrTimer = null;

function cargarConfiguracion() {
    $.ajax({
        url: WA_CTRL + '?action=obtener',
        type: 'GET',
        dataType: 'json',
        success: function(response) {
            if(response.status === 'success' && response.data) {
                const data = response.data;
                $('#waha_url').val(data.waha_url);
                $('#waha_api_key').val(data.waha_api_key);
                $('#api_secret').val(data.api_secret);
                $('#wa_activo').prop('checked', data.activo == '1');
                if (data.waha_url && data.api_secret) {
                    verificarEstadoWhatsapp();
                }
            }
        }
    });
}

function openModalTestWhatsapp() {
    $('#test-telefono').val('');
    $('#modalTestWhatsapp').modal('show');
}

function toggleApiKeyVisibility() {
    const input = $('#waha_api_key');
    const visible = input.attr('type') === 'text';
    input.attr('type', visible ? 'password' : 'text');
    $('#icon-toggle-apikey').toggleClass('bi-eye', visible).toggleClass('bi-eye-slash', !visible);
}

function pintarEstadoWhatsapp(state, instancia, textoError) {
    const mapa = {
        open:       { badge: 'bg-success',            icono: 'bi-check-circle-fill text-success', label: 'Conectado',     texto: 'La cuenta de WhatsApp está vinculada y lista para enviar notificaciones.' },
        connecting: { badge: 'bg-warning text-dark',  icono: 'bi-hourglass-split text-warning',   label: 'Esperando QR',  texto: 'La instancia está esperando que escanees el código QR.' },
        close:      { badge: 'bg-danger',             icono: 'bi-x-circle-fill text-danger',      label: 'Desconectado',  texto: 'No hay ninguna cuenta vinculada. Usa "Vincular con QR".' },
        not_found:  { badge: 'bg-secondary',          icono: 'bi-question-circle text-secondary', label: 'No existe',     texto: 'La instancia no existe en Evolution API. Al vincular con QR se te ofrecerá crearla.' },
        error:      { badge: 'bg-danger',             icono: 'bi-exclamation-triangle-fill text-danger', label: 'Error', texto: textoError || 'No se pudo consultar el estado.' }
    };
    const e = mapa[state] || { badge: 'bg-secondary', icono: 'bi-phone text-secondary', label: state, texto: 'Estado desconocido.' };
    $('#wa-estado-badge').attr('class', 'badge px-2 py-1 ' + e.badge).text(e.label);
    $('#wa-estado-icono').attr('class', 'bi ' + e.icono).css('font-size', '3.5rem');
    $('#wa-estado-instancia').text(instancia || '—');
    $('#wa-estado-texto').text(e.texto);
    $('#btn-wa-logout').toggleClass('d-none', state !== 'open');
    $('#btn-wa-qr').toggleClass('d-none', state === 'open');
}

function verificarEstadoWhatsapp(callback) {
    $('#wa-estado-badge').attr('class', 'badge bg-secondary px-2 py-1').text('Consultando...');
    $.ajax({
        url: WA_CTRL + '?action=estado',
        type: 'GET',
        dataType: 'json',
        success: function(r) {
            if (r.status === 'success') {
                pintarEstadoWhatsapp(r.state, r.instance);
            } else {
                pintarEstadoWhatsapp('error', $('#api_secret').val(), r.message);
            }
            if (callback) callback(r);
        },
        error: function() {
            pintarEstadoWhatsapp('error', $('#api_secret').val(), 'No se pudo conectar con el controlador.');
        }
    });
}

function abrirQRWhatsapp() {
    $('#qr-wa-contenido').html('<div class="spinner-border text-success" role="status"></div><div class="small text-muted mt-2">Solicitando código QR...</div>');
    $('#modalQRWhatsapp').modal('show');
    cargarQRWhatsapp();
}

function mostrarQRWhatsapp(qr, pairingCode) {
    if (!qr) {
        $('#qr-wa-contenido').html('<div class="spinner-border text-success" role="status"></div><div class="small text-muted mt-2">Generando QR, espera un momento...</div>');
        return;
    }
    let html = '<img src="' + qr + '" alt="QR WhatsApp" class="img-fluid border rounded p-2 bg-white" style="max-width: 280px;">';
    if (pairingCode) {
        html += '<div class="small text-muted mt-2">Código de vinculación: <b class="font-monospace">' + $('<div>').text(pairingCode).html() + '</b></div>';
    }
    $('#qr-wa-contenido').html(html);
}

function cargarQRWhatsapp() {
    clearTimeout(waQrTimer);
    $.ajax({
        url: WA_CTRL + '?action=qr',
        type: 'GET',
        dataType: 'json',
        success: function(r) {
            if (r.status === 'success' && r.state === 'open') {
                conexionWhatsappExitosa();
                return;
            }
            if (r.status === 'success') {
                mostrarQRWhatsapp(r.qr, r.pairingCode);
                programarSondeoWhatsapp();
            } else if (r.status === 'not_found') {
                $('#modalQRWhatsapp').modal('hide');
                Swal.fire({
                    title: 'Instancia no encontrada',
                    text: r.message + '. ¿Deseas crearla ahora? (requiere la API Key global)',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, crear instancia',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#198754'
                }).then(function(res) {
                    if (res.isConfirmed) crearInstanciaWhatsapp();
                });
            } else {
                $('#qr-wa-contenido').html('<i class="bi bi-exclamation-triangle-fill text-danger fs-1"></i><div class="small text-danger mt-2">' + $('<div>').text(r.message).html() + '</div>');
            }
        },
        error: function() {
            $('#qr-wa-contenido').html('<i class="bi bi-exclamation-triangle-fill text-danger fs-1"></i><div class="small text-danger mt-2">No se pudo conectar con el controlador.</div>');
        }
    });
}

// Revisa el estado cada 3s; regenera el QR cada ~30s (los QR de WhatsApp expiran)
function programarSondeoWhatsapp() {
    let ticks = 0;
    const sondear = function() {
        if (!$('#modalQRWhatsapp').hasClass('show')) return;
        $.getJSON(WA_CTRL + '?action=estado', function(r) {
            if (r.status === 'success' && r.state === 'open') {
                conexionWhatsappExitosa();
                return;
            }
            ticks++;
            if (ticks >= 10) {
                cargarQRWhatsapp();
            } else {
                waQrTimer = setTimeout(sondear, 3000);
            }
        });
    };
    waQrTimer = setTimeout(sondear, 3000);
}

function conexionWhatsappExitosa() {
    clearTimeout(waQrTimer);
    $('#modalQRWhatsapp').modal('hide');
    verificarEstadoWhatsapp();
    Swal.fire('¡Conectado!', 'La cuenta de WhatsApp quedó vinculada correctamente.', 'success');
}

function crearInstanciaWhatsapp() {
    Swal.fire({ title: 'Creando instancia...', allowOutsideClick: false, didOpen: function() { Swal.showLoading(); } });
    $.ajax({
        url: WA_CTRL + '?action=crear_instancia',
        type: 'POST',
        dataType: 'json',
        success: function(r) {
            if (r.status === 'success') {
                Swal.close();
                $('#modalQRWhatsapp').modal('show');
                if (r.qr) {
                    mostrarQRWhatsapp(r.qr, r.pairingCode);
                    programarSondeoWhatsapp();
                } else {
                    cargarQRWhatsapp();
                }
            } else {
                Swal.fire('Error', r.message, 'error');
            }
        },
        error: function() {
            Swal.fire('Error', 'No se pudo conectar con el controlador.', 'error');
        }
    });
}

function desconectarWhatsapp() {
    Swal.fire({
        title: '¿Desconectar WhatsApp?',
        text: 'Se cerrará la sesión de la cuenta vinculada y dejarán de enviarse notificaciones hasta volver a escanear el QR.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, desconectar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#dc3545'
    }).then(function(res) {
        if (!res.isConfirmed) return;
        $.ajax({
            url: WA_CTRL + '?action=desconectar',
            type: 'POST',
            dataType: 'json',
            success: function(r) {
                Swal.fire(r.status === 'success' ? 'Listo' : 'Error', r.message, r.status === 'success' ? 'success' : 'error');
                verificarEstadoWhatsapp();
            }
        });
    });
}

$(document).on('hidden.bs.modal', '#modalQRWhatsapp', function() {
    clearTimeout(waQrTimer);
});
