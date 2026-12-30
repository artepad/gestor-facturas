<?php
/**
 * Widget de marcación de asistencia (Fase 6): hora actual, última
 * marcación, horas trabajadas hoy (incluye tramos anteriores + el tramo
 * abierto, en vivo) y el PIN para marcar entrada/salida. Compartido entre el
 * botón "Asistencia" del POS, el de Caja y "Mi asistencia" -- un `require`
 * directo, igual patrón que contador_caja.php (sin Modelo/Controlador
 * propio). Todo el estado real (jornada abierta, PIN configurado,
 * dispositivo autorizado) se resuelve en vivo contra asistencia_api.php --
 * este partial no recibe nada de eso por variable, solo $csrfToken.
 *
 * Si la página tiene un botón disparador con un punto de estado propio
 * (ej. el ítem "Asistencia" del menú Opciones del POS), dale el id
 * "asisDotExterno" a ese punto: este script lo sincroniza con el de adentro.
 */
?>
<div id="asisWidget" data-csrf="<?= e($csrfToken) ?>">
    <p id="asisCargando" class="vacio">Cargando...</p>
    <p id="asisSinFicha" class="vacio" hidden>Tu usuario no tiene una ficha de trabajador asociada.</p>
    <div id="asisContenido" hidden>
        <div class="asis-estado">
            <span class="punto-venta" id="asisPunto"></span>
            <span id="asisEstadoTexto">—</span>
        </div>
        <dl class="asis-datos">
            <div><dt>Hora actual</dt><dd id="asisHoraActual">—</dd></div>
            <div><dt>Última marcación</dt><dd id="asisUltima">—</dd></div>
            <div><dt>Trabajado hoy</dt><dd id="asisTrabajadoHoy">—</dd></div>
        </dl>

        <div id="asisSinDispositivo" hidden>
            <p class="campo-ayuda">Este dispositivo no está autorizado para marcar asistencia.</p>
            <button type="button" class="btn gris" id="asisBtnActivar">Activar este dispositivo</button>
            <div id="asisActivarForm" hidden style="margin-top:8px;display:flex;gap:8px">
                <input type="text" id="asisTokenInput" placeholder="Pega aquí el código del dispositivo" style="flex:1">
                <button type="button" class="btn" id="asisBtnConfirmarActivar">Confirmar</button>
            </div>
        </div>

        <p id="asisSinPin" class="campo-ayuda" hidden>Todavía no tienes un PIN configurado. Pídele a un administrador que te lo configure.</p>

        <form id="asisForm" hidden>
            <div class="campo">
                <label>PIN</label>
                <input type="password" inputmode="numeric" id="asisPin" autocomplete="off" maxlength="12">
            </div>
            <button type="submit" class="btn" id="asisBtnMarcar">Marcar entrada</button>
        </form>
        <p class="aviso-flash flash-error" id="asisError" hidden></p>
    </div>
</div>
<script>
(function () {
    var CLAVE_TOKEN = 'asistencia_dispositivo_token';
    var widget = document.getElementById('asisWidget');
    if (!widget) return;
    var csrf = widget.getAttribute('data-csrf');

    var elCargando = document.getElementById('asisCargando'),
        elSinFicha = document.getElementById('asisSinFicha'),
        elContenido = document.getElementById('asisContenido'),
        elPunto = document.getElementById('asisPunto'),
        elPuntoExterno = document.getElementById('asisDotExterno'),
        elEstadoTexto = document.getElementById('asisEstadoTexto'),
        elHoraActual = document.getElementById('asisHoraActual'),
        elUltima = document.getElementById('asisUltima'),
        elTrabajadoHoy = document.getElementById('asisTrabajadoHoy'),
        elSinDispositivo = document.getElementById('asisSinDispositivo'),
        elBtnActivar = document.getElementById('asisBtnActivar'),
        elActivarForm = document.getElementById('asisActivarForm'),
        elTokenInput = document.getElementById('asisTokenInput'),
        elBtnConfirmarActivar = document.getElementById('asisBtnConfirmarActivar'),
        elSinPin = document.getElementById('asisSinPin'),
        elForm = document.getElementById('asisForm'),
        elPin = document.getElementById('asisPin'),
        elBtnMarcar = document.getElementById('asisBtnMarcar'),
        elError = document.getElementById('asisError');

    var estadoActual = null; // última respuesta de accion=estado
    var relojInterval = null;

    function minutosAHoras(min) {
        if (min <= 0) return '0 min';
        var h = Math.floor(min / 60), m = min % 60;
        return h > 0 ? (h + 'h ' + m + 'min') : (m + ' min');
    }

    function pintarPunto(activo) {
        [elPunto, elPuntoExterno].forEach(function (el) {
            if (!el) return;
            el.className = el.className.replace(/punto-venta-\S+/g, '').trim();
            el.classList.add('punto-venta', activo ? 'punto-venta-verde' : 'punto-venta-gris');
        });
    }

    function actualizarReloj() {
        var ahora = new Date();
        elHoraActual.textContent = ahora.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        if (estadoActual && estadoActual.jornada_abierta) {
            var abiertaEn = new Date(estadoActual.jornada_abierta.abierta_en.replace(' ', 'T'));
            var minAbierta = Math.max(0, Math.floor((ahora - abiertaEn) / 60000));
            elTrabajadoHoy.textContent = minutosAHoras((estadoActual.minutos_hoy_cerrados || 0) + minAbierta);
        }
    }

    function pintarEstado(data) {
        estadoActual = data;
        elCargando.hidden = true;
        if (!data.tiene_ficha) {
            elSinFicha.hidden = false;
            return;
        }
        elContenido.hidden = false;

        var abierta = !!data.jornada_abierta;
        pintarPunto(abierta);
        elEstadoTexto.textContent = abierta
            ? ('Jornada activa en ' + data.jornada_abierta.negocio_nombre)
            : 'Jornada inactiva';
        elBtnMarcar.textContent = abierta ? 'Marcar salida' : 'Marcar entrada';

        elUltima.textContent = data.ultima_marcacion
            ? ((data.ultima_marcacion.tipo === 'entrada' ? 'Entrada' : 'Salida') + ' ' + data.ultima_marcacion.hora)
            : '—';
        elTrabajadoHoy.textContent = minutosAHoras(data.minutos_hoy_cerrados || 0);

        elSinPin.hidden = !!data.tiene_pin;
        var tieneDispositivo = !!localStorage.getItem(CLAVE_TOKEN);
        elSinDispositivo.hidden = tieneDispositivo;
        elForm.hidden = !data.tiene_pin || !tieneDispositivo;

        if (!relojInterval) {
            actualizarReloj();
            relojInterval = setInterval(actualizarReloj, 1000);
        }
    }

    function mostrarError(msg) {
        elError.textContent = msg;
        elError.hidden = false;
    }

    function cargarEstado() {
        elError.hidden = true;
        fetch('asistencia_api.php?accion=estado')
            .then(function (r) { return r.json(); })
            .then(pintarEstado)
            .catch(function () { mostrarError('No se pudo consultar el estado de asistencia.'); });
    }

    elBtnActivar.addEventListener('click', function () {
        elActivarForm.hidden = false;
        elTokenInput.focus();
    });

    elBtnConfirmarActivar.addEventListener('click', function () {
        var token = elTokenInput.value.trim();
        if (!token) return;
        elBtnConfirmarActivar.disabled = true;
        fetch('asistencia_api.php?accion=activar_dispositivo', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ _token: csrf, token: token }),
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, datos: d }; }); })
          .then(function (res) {
              elBtnConfirmarActivar.disabled = false;
              if (!res.ok) { mostrarError(res.datos.error || 'No se pudo activar el dispositivo.'); return; }
              localStorage.setItem(CLAVE_TOKEN, token);
              elTokenInput.value = '';
              cargarEstado();
          }).catch(function () { elBtnConfirmarActivar.disabled = false; mostrarError('No se pudo activar el dispositivo.'); });
    });

    elForm.addEventListener('submit', function (ev) {
        ev.preventDefault();
        elError.hidden = true;
        var tipo = (estadoActual && estadoActual.jornada_abierta) ? 'salida' : 'entrada';
        var pin = elPin.value;
        if (!pin) return;
        elBtnMarcar.disabled = true;
        fetch('asistencia_api.php?accion=marcar', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ _token: csrf, tipo: tipo, pin: pin, dispositivo_token: localStorage.getItem(CLAVE_TOKEN) || '' }),
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, datos: d }; }); })
          .then(function (res) {
              elBtnMarcar.disabled = false;
              elPin.value = '';
              if (!res.ok) { mostrarError(res.datos.error || 'No se pudo registrar la marcación.'); return; }
              pintarEstado(res.datos);
              // Evento genérico (Integración Caja <-> Asistencia): cualquier
              // página que embeba este partial puede escucharlo para
              // reaccionar a que la jornada recién cambió de estado (ej.
              // caja.php recarga para re-evaluar si ya puede abrir caja o si
              // ya no necesita seguir preguntando "¿finalizas tu jornada?").
              document.dispatchEvent(new CustomEvent('asistenciaMarcada', { detail: res.datos }));
          }).catch(function () { elBtnMarcar.disabled = false; mostrarError('No se pudo registrar la marcación.'); });
    });

    // Permite a la página que embebe este partial forzar un refresco (ej. al
    // reabrir un modal, para no mostrar un estado que quedó desactualizado
    // mientras el modal estaba cerrado) -- nadie lo llama por defecto, así
    // que no cambia nada para quien no lo use (ver mi_asistencia/index.php).
    window.asisRefrescar = cargarEstado;

    cargarEstado();
})();
</script>
