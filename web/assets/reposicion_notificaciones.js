/**
 * Notificaciones de Reposición entre sucursales (Fase 6A).
 *
 * Un solo motor de sondeo compartido por tres contextos distintos, cada uno
 * con su propio window.REPO_NOTIF antes de que este archivo se ejecute:
 *   - El layout compartido (lib/ui.php::cabecera_dashboard()) lo agrega en
 *     TODAS las páginas del panel con permiso 'reposicion', en modo
 *     "agregado" (negocioId=null: suma todos los negocios visibles).
 *   - El módulo independiente (reposicion/index.php, cuando NO está
 *     embebido) sobreescribe negocioId con el negocio actualmente elegido.
 *   - El POS (pos/index.php) tiene su propia copia, con negocioId = el
 *     negocio de la caja activa y alAbrirSolicitud para abrir la solicitud
 *     DENTRO del modal en vez de navegar la página.
 *
 * Cuando Reposición está embebida en un iframe del POS, este archivo NO se
 * carga ahí (la vista embebida no pasa por cabecera_dashboard()) — solo la
 * ventana principal del POS sondea, tal como lo pidió el dueño.
 */
(function () {
    'use strict';

    function iniciar() {
        var cfg = window.REPO_NOTIF;
        if (!cfg || !cfg.usuarioId) return;

        var ULTIMO_ID_CLAVE = 'repoNotifUltimoId_' + cfg.usuarioId;
        var MOSTRADOS_CLAVE = 'repoNotifMostrados_' + cfg.usuarioId;
        var INTERVALO_VISIBLE = 5000;
        var INTERVALO_OCULTO = 30000;
        var INTERVALO_MAX_ERROR = 60000;

        // Si este navegador ya tenía un cursor guardado para este usuario, se
        // respeta (así sigue viendo lo que se perdió desde su última visita).
        // Si es la primera vez (instalación nueva de la función, o usuario/
        // navegador nuevo), arranca desde "ahora" -- nunca desde cero, para no
        // inundar con avisos de todo el historial ya existente.
        var guardado = localStorage.getItem(ULTIMO_ID_CLAVE);
        var ultimoId = guardado !== null ? (parseInt(guardado, 10) || 0) : (cfg.ultimoEventoId || 0);
        var mostrados = cargarMostrados();
        var consultando = false;
        var intervaloActual = INTERVALO_VISIBLE;
        var temporizador = null;

        function cargarMostrados() {
            try { return JSON.parse(localStorage.getItem(MOSTRADOS_CLAVE) || '[]'); }
            catch (e) { return []; }
        }
        function recordarMostrado(id) {
            mostrados.push(id);
            if (mostrados.length > 300) mostrados = mostrados.slice(-300);
            try { localStorage.setItem(MOSTRADOS_CLAVE, JSON.stringify(mostrados)); } catch (e) { /* cuota llena: no es crítico */ }
        }
        function recordarUltimoId(id) {
            if (id <= ultimoId) return;
            ultimoId = id;
            try { localStorage.setItem(ULTIMO_ID_CLAVE, String(id)); } catch (e) { /* no es crítico */ }
        }

        var TITULOS = {
            pendiente: 'Nueva solicitud de reposición',
            en_preparacion: 'Comenzó la preparación',
            enviado: 'Pedido enviado',
            recibido: 'Recepción confirmada',
            cancelada: 'Solicitud cancelada'
        };
        // Mismas etiquetas que Reposicion::ETIQUETAS_ESTADO (app/Models/Reposicion.php).
        var ETIQUETAS_ESTADO = {
            pendiente: 'Pendiente',
            en_preparacion: 'En preparación',
            enviado: 'Enviado',
            recibido: 'Recibido',
            cancelada: 'Cancelada'
        };

        function contenedorToasts() {
            var c = document.getElementById('repoToasts');
            if (!c) {
                c = document.createElement('div');
                c.id = 'repoToasts';
                c.className = 'repo-toasts';
                document.body.appendChild(c);
            }
            return c;
        }

        function marcarVisto(eventoId) {
            var fd = new FormData();
            fd.append('_token', cfg.csrfToken);
            fd.append('accion', 'marcar_visto');
            fd.append('evento_id', eventoId);
            fetch('reposicion_api.php', { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
        }

        function mostrarToast(ev) {
            var cont = contenedorToasts();
            var div = document.createElement('div');
            div.className = 'repo-toast';
            var etiqueta = ETIQUETAS_ESTADO[ev.estado_nuevo] || ev.estado_nuevo;
            div.innerHTML =
                '<span class="badge-reposicion b-' + ev.estado_nuevo + '">' + etiqueta + '</span>' +
                '<div class="repo-toast-cuerpo">' +
                    '<strong></strong>' +
                    '<div class="texto-tenue"></div>' +
                '</div>' +
                '<button type="button" class="repo-toast-ver">Ver solicitud</button>' +
                '<button type="button" class="repo-toast-cerrar" aria-label="Cerrar">&times;</button>';
            div.querySelector('strong').textContent = TITULOS[ev.estado_nuevo] || 'Novedad en Reposición';
            var origen = ev.negocio_origen_nombre ? (ev.negocio_origen_nombre + ' · ') : '';
            div.querySelector('.texto-tenue').textContent = origen + '#' + ev.solicitud_id + ' · ' + ev.n_productos + ' producto(s)';
            function cerrar(marcarLeido) {
                if (marcarLeido) marcarVisto(ev.id);
                div.remove();
            }
            div.querySelector('.repo-toast-cerrar').addEventListener('click', function () { cerrar(true); });
            div.querySelector('.repo-toast-ver').addEventListener('click', function () {
                marcarVisto(ev.id);
                if (typeof cfg.alAbrirSolicitud === 'function') {
                    cfg.alAbrirSolicitud(ev);
                } else {
                    window.location.href = 'reposicion_solicitud.php?id=' + ev.solicitud_id;
                }
                div.remove();
            });
            cont.appendChild(div);
            // Cierre automático: nunca marca como visto (puede seguir sin
            // revisarse) — solo lo saca de la pantalla.
            setTimeout(function () { if (div.parentNode) div.remove(); }, 12000);
        }

        function actualizarBadges(valores) {
            Object.keys(valores).forEach(function (clave) {
                var n = valores[clave] || 0;
                var nodos = document.querySelectorAll('[data-contador="' + clave + '"]');
                for (var i = 0; i < nodos.length; i++) {
                    nodos[i].textContent = n > 99 ? '99+' : String(n);
                    nodos[i].hidden = n <= 0;
                }
            });
        }

        function avisarIframe(datos) {
            var frame = document.getElementById('repoFrame');
            if (frame && frame.contentWindow && frame.src) {
                frame.contentWindow.postMessage({ tipo: 'reposicion-novedades', datos: datos }, window.location.origin);
            }
        }

        function consultar() {
            if (consultando) { return; }
            if (!navigator.onLine) { programarSiguiente(); return; }
            consultando = true;
            var qs = 'accion=novedades&desde_id=' + ultimoId + (cfg.negocioId ? '&negocio_id=' + cfg.negocioId : '');
            // Fase 6B: se leen FRESCOS en cada sondeo (no se cachean al
            // iniciar) porque pueden cambiar en caliente -- la página
            // "actual" los fija una sola vez, pero el POS los va actualizando
            // según qué solicitud/pestaña tenga abierta el iframe en cada
            // momento (ver el mensaje 'reposicion-vigilar' más abajo).
            if (window.REPO_SYNC_VIGILAR && window.REPO_SYNC_VIGILAR.solicitudId > 0) {
                qs += '&vigilar_solicitud=' + window.REPO_SYNC_VIGILAR.solicitudId +
                      '&version_conocida=' + (window.REPO_SYNC_VIGILAR.version || 0);
            }
            if (window.REPO_SYNC_LISTA) {
                qs += '&vigilar_lista=1';
            }
            fetch('reposicion_api.php?' + qs, { credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.json(); })
                .then(function (j) {
                    if (!j || !j.ok) throw new Error('respuesta invalida');
                    intervaloActual = document.hidden ? INTERVALO_OCULTO : INTERVALO_VISIBLE;
                    if (j.servidor_max_id) recordarUltimoId(j.servidor_max_id);
                    var nuevos = (j.eventos || []).filter(function (ev) { return mostrados.indexOf(ev.id) === -1; });
                    nuevos.forEach(function (ev) { mostrarToast(ev); recordarMostrado(ev.id); });
                    actualizarBadges(j.contadores || {});
                    avisarIframe(j);
                    document.dispatchEvent(new CustomEvent('repo-novedades', { detail: j }));
                })
                .catch(function () {
                    intervaloActual = Math.min(intervaloActual * 2, INTERVALO_MAX_ERROR);
                })
                .then(function () {
                    consultando = false;
                    programarSiguiente();
                });
        }

        function programarSiguiente() {
            clearTimeout(temporizador);
            temporizador = setTimeout(consultar, intervaloActual);
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden) {
                intervaloActual = INTERVALO_VISIBLE;
                clearTimeout(temporizador);
                consultar();
            }
        });
        window.addEventListener('online', function () {
            intervaloActual = INTERVALO_VISIBLE;
            clearTimeout(temporizador);
            consultar();
        });

        consultar();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})();
