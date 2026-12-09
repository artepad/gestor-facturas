/**
 * Detalle de una solicitud de Reposición (Fase 4): iniciar preparación,
 * checklist de preparación con guardado automático, confirmar envío,
 * recepción con guardado automático, cancelación y corrección excepcional
 * de un admin. Mismo criterio "JS mínimo e inline, sin build" del resto
 * del sitio -- archivo aparte porque reposicion.js está acotado a propósito
 * al "Pedido actual" (ver su propio comentario de cabecera).
 *
 * Variables que llegan desde PHP: #repoDetalleDatos (JSON con solicitudId,
 * estado, csrfToken, prepEditable, recEditable, esAdmin, resumenPrep).
 */
(function () {
    'use strict';

    var cajaDatos = document.getElementById('repoDetalleDatos');
    if (!cajaDatos) return; // estado final sin nada interactivo (ver $mostrarScript en la vista)
    var datos = JSON.parse(cajaDatos.textContent || '{}');
    var solicitudId = datos.solicitudId || 0;

    // Fase 6B: mismo mecanismo que reposicion.js -- le dice al sondeo
    // compartido (assets/reposicion_notificaciones.js) qué solicitud mirar y
    // en qué versión la conoce esta pantalla.
    window.REPO_SYNC_VIGILAR = { solicitudId: solicitudId, version: datos.version || 0 };
    function fijarVigilancia(version) {
        if (version != null) window.REPO_SYNC_VIGILAR.version = version;
    }

    function $(id) { return document.getElementById(id); }

    function api(accion, cuerpo) {
        var c = cuerpo || {};
        c._token = datos.csrfToken;
        return fetch('reposicion_api.php?accion=' + accion, {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(c)
        }).then(function (r) {
            return r.json().catch(function () { return { error: 'Respuesta inesperada del servidor.' }; })
                .then(function (j) {
                    if (!r.ok || j.error) {
                        var e = new Error(j.error || ('Error ' + r.status));
                        e.payload = j;
                        throw e;
                    }
                    return j;
                });
        });
    }

    function numTxt(v) {
        v = parseFloat(v);
        if (isNaN(v)) v = 0;
        var s = v.toFixed(3).replace(/0+$/, '').replace(/\.$/, '');
        return s.replace('.', ',');
    }

    function mostrarEn(id, msg, esError) {
        var el = $(id);
        if (!el) return;
        el.textContent = msg || '';
        el.className = 'repo-guardado' + (esError ? ' error' : '');
        if (msg && !esError) {
            setTimeout(function () { if (el.textContent === msg) el.textContent = ''; }, 2500);
        }
    }

    function filaDe(input) { return input.closest('tr'); }

    // cerrarConfEnvio/cerrarCorregir se definen más abajo, dentro de bloques
    // `if` -- en modo estricto una function declarada dentro de un bloque no
    // es visible afuera de él. Se declaran acá (con var, visible en toda la
    // función) para que el manejador de Escape de más abajo pueda llamarlas.
    var cerrarConfEnvio, cerrarCorregir;

    // ================= Iniciar preparación / Cancelar (pendiente) =================
    var btnIniciar = $('btnIniciarPreparacion');
    if (btnIniciar) {
        btnIniciar.addEventListener('click', function () {
            btnIniciar.disabled = true;
            $('accionesError') && (($('accionesError')).hidden = true);
            api('iniciar_preparacion', { solicitud_id: solicitudId })
                .then(function () { window.location.reload(); })
                .catch(function (e) {
                    btnIniciar.disabled = false;
                    var err = $('accionesError');
                    if (err) { err.textContent = e.message; err.hidden = false; }
                });
        });
    }

    var cancelFondo = $('cancelarFondo'), cancelModal = $('cancelarModal'), cancelMotivo = $('cancelarMotivo'), cancelError = $('cancelarError');
    function abrirCancelar(sugerido) {
        if (!cancelModal) return;
        cancelMotivo.value = sugerido || '';
        cancelError.hidden = true;
        cancelFondo.hidden = false; cancelModal.hidden = false;
        cancelMotivo.focus();
    }
    function cerrarCancelar() { cancelFondo.hidden = true; cancelModal.hidden = true; }
    $('btnAbrirCancelar') && $('btnAbrirCancelar').addEventListener('click', function () { abrirCancelar(''); });
    $('btnCancelarSinDisp') && $('btnCancelarSinDisp').addEventListener('click', function () {
        abrirCancelar('Sin disponibilidad de productos');
    });
    $('btnCerrarCancelar') && $('btnCerrarCancelar').addEventListener('click', cerrarCancelar);
    cancelFondo && cancelFondo.addEventListener('click', cerrarCancelar);
    $('btnConfirmarCancelar') && $('btnConfirmarCancelar').addEventListener('click', function () {
        var motivo = cancelMotivo.value.trim();
        if (!motivo) {
            cancelError.textContent = 'Indica el motivo.';
            cancelError.hidden = false;
            return;
        }
        var btn = $('btnConfirmarCancelar');
        btn.disabled = true;
        api('cancelar', { solicitud_id: solicitudId, motivo: motivo })
            .then(function () { window.location.reload(); })
            .catch(function (e) {
                btn.disabled = false;
                cancelError.textContent = e.message;
                cancelError.hidden = false;
            });
    });

    // ================= Preparación (checklist) =================
    if (datos.prepEditable) {
        var resumen = datos.resumenPrep || { n_total: 0, n_revisados: 0, n_completos: 0, n_parciales: 0, n_sin_disponibilidad: 0 };
        var timersPrep = {}; // itemId -> {timer, fn}

        // Fase 6B: var+function (no "function actualizarProgreso() {}") a
        // propósito -- en modo estricto una función declarada dentro de un
        // bloque `if` queda acotada a ese bloque; con var queda visible para
        // aplicarSincronizacion() más abajo, declarada fuera de este `if`.
        var actualizarProgreso = function () {
            var txt = $('prepProgresoTxt');
            if (txt) txt.textContent = resumen.n_revisados + ' de ' + resumen.n_total + ' revisados';
            var relleno = $('prepProgresoRelleno');
            if (relleno) relleno.style.width = (resumen.n_total ? Math.round(resumen.n_revisados / resumen.n_total * 100) : 0) + '%';
            var btnConfirmar = $('btnAbrirConfirmarEnvio');
            if (btnConfirmar) btnConfirmar.disabled = resumen.n_revisados < resumen.n_total;
            var btnSinDisp = $('btnCancelarSinDisp');
            if (btnSinDisp) btnSinDisp.hidden = !(resumen.n_total > 0 && resumen.n_sin_disponibilidad === resumen.n_total);
        };
        actualizarProgreso();

        // Fase 6B: var+function, mismo motivo que actualizarProgreso() arriba.
        var pintarFilaPrep = function (tr, item) {
            tr.className = '';
            if (item.preparado) {
                var env = parseFloat(item.cantidad_enviada || 0);
                var sol = parseFloat(tr.querySelector('.repo-prep-cantidad').dataset.solicitada || 0);
                tr.className = env <= 0 ? 'repo-fila-sin-disp' : (env >= sol ? 'repo-fila-completo' : 'repo-fila-parcial');
            }
            var chk = tr.querySelector('.repo-prep-check');
            if (chk) chk.checked = !!item.preparado;
        };

        // Guarda la cantidad solicitada en cada fila para poder clasificar completo/parcial sin pedirla al servidor.
        document.querySelectorAll('#tablaPreparacionBody tr').forEach(function (tr) {
            var celdaSolicitada = tr.children[2];
            var input = tr.querySelector('.repo-prep-cantidad');
            if (celdaSolicitada && input) {
                input.dataset.solicitada = parseFloat(celdaSolicitada.textContent.replace(',', '.')) || 0;
            }
        });

        function guardarCantidadPrep(input) {
            var tr = filaDe(input);
            var itemId = tr.dataset.itemId;
            var cantidad = parseFloat((input.value || '0').replace(',', '.'));
            if (isNaN(cantidad) || cantidad < 0) cantidad = 0;
            var base = input.dataset.base;
            tr.dataset.guardando = '1'; // Fase 6B: el sondeo no toca esta fila mientras esto está en vuelo
            return api('cantidad_enviada', { item_id: itemId, cantidad: cantidad, cantidad_base: base })
                .then(function (j) {
                    input.dataset.base = j.item.cantidad_enviada;
                    input.value = numTxt(j.item.cantidad_enviada);
                    pintarFilaPrep(tr, j.item);
                    resumen = j.resumen;
                    actualizarProgreso();
                    mostrarEn('prepGuardado', 'Guardado.');
                    fijarVigilancia(j.version);
                })
                .catch(function (e) {
                    if (e.payload && e.payload.item) {
                        input.dataset.base = e.payload.item.cantidad_enviada;
                        input.value = numTxt(e.payload.item.cantidad_enviada);
                        pintarFilaPrep(tr, e.payload.item);
                        resumen = e.payload.resumen;
                        actualizarProgreso();
                    }
                    mostrarEn('prepGuardado', e.message, true);
                })
                .then(function () { delete tr.dataset.guardando; });
        }

        document.getElementById('tablaPreparacionBody').addEventListener('input', function (e) {
            if (!e.target.classList.contains('repo-prep-cantidad')) return;
            var input = e.target;
            var itemId = filaDe(input).dataset.itemId;
            if (timersPrep[itemId]) clearTimeout(timersPrep[itemId].timer);
            timersPrep[itemId] = { fn: function () { return guardarCantidadPrep(input); } };
            timersPrep[itemId].timer = setTimeout(function () {
                var t = timersPrep[itemId];
                delete timersPrep[itemId];
                if (t) t.fn();
            }, 600);
        });

        document.getElementById('tablaPreparacionBody').addEventListener('change', function (e) {
            if (!e.target.classList.contains('repo-prep-check')) return;
            var chk = e.target;
            var tr = filaDe(chk);
            api('revisado', { item_id: tr.dataset.itemId, revisado: chk.checked })
                .then(function (j) {
                    pintarFilaPrep(tr, j.item);
                    resumen = j.resumen;
                    actualizarProgreso();
                    mostrarEn('prepGuardado', 'Guardado.');
                    fijarVigilancia(j.version);
                })
                .catch(function (e2) {
                    chk.checked = !chk.checked;
                    mostrarEn('prepGuardado', e2.message, true);
                });
        });

        function flushPendientesPrep() {
            var pendientes = Object.keys(timersPrep).map(function (itemId) {
                var t = timersPrep[itemId];
                clearTimeout(t.timer);
                delete timersPrep[itemId];
                return t.fn();
            });
            return Promise.all(pendientes);
        }
        // Fase 5: lo consume assets/reposicion_embebido.js antes de cambiar
        // de pestaña/cerrar/navegar afuera del iframe del POS.
        if (window.REPO_EMBEBIDO) window.REPO_FLUSH = flushPendientesPrep;

        // Si se cierra la pestaña (o, embebido, el iframe se destruye por un
        // cambio de pestaña que no pasó por el flush de arriba) con alguna
        // cantidad recién tipeada que el debounce de 600ms todavía no
        // alcanzó a guardar, un último intento con sendBeacon -- mismo
        // criterio ya probado para la observación de recepción más abajo.
        window.addEventListener('pagehide', function () {
            if (!navigator.sendBeacon) return;
            Object.keys(timersPrep).forEach(function (itemId) {
                var input = document.querySelector('#tablaPreparacionBody tr[data-item-id="' + itemId + '"] .repo-prep-cantidad');
                if (!input) return;
                var cantidad = parseFloat((input.value || '0').replace(',', '.'));
                if (isNaN(cantidad) || cantidad < 0) return;
                var cuerpo = JSON.stringify({
                    _token: datos.csrfToken, item_id: itemId, cantidad: cantidad, cantidad_base: input.dataset.base
                });
                navigator.sendBeacon('reposicion_api.php?accion=cantidad_enviada', new Blob([cuerpo], { type: 'application/json' }));
            });
        });

        var confFondo = $('confEnvioFondo'), confModal = $('confEnvioModal'), confError = $('confEnvioError');
        $('btnAbrirConfirmarEnvio') && $('btnAbrirConfirmarEnvio').addEventListener('click', function () {
            flushPendientesPrep().then(function () {
                $('confEnvioResumenTxt').textContent = resumen.n_completos + ' completo(s), ' + resumen.n_parciales
                    + ' parcial(es), ' + resumen.n_sin_disponibilidad + ' sin disponibilidad, de ' + resumen.n_total + ' producto(s).';
                confError.hidden = true;
                confFondo.hidden = false; confModal.hidden = false;
            });
        });
        cerrarConfEnvio = function () { confFondo.hidden = true; confModal.hidden = true; };
        $('btnCancelarConfirmarEnvio') && $('btnCancelarConfirmarEnvio').addEventListener('click', cerrarConfEnvio);
        confFondo && confFondo.addEventListener('click', cerrarConfEnvio);
        $('btnConfirmarEnvioDef') && $('btnConfirmarEnvioDef').addEventListener('click', function () {
            var btn = $('btnConfirmarEnvioDef');
            btn.disabled = true;
            flushPendientesPrep().then(function () {
                return api('confirmar_envio', { solicitud_id: solicitudId });
            }).then(function () {
                window.location.reload();
            }).catch(function (e) {
                btn.disabled = false;
                confError.textContent = e.message;
                confError.hidden = false;
            });
        });
    }

    // ================= Recepción =================
    if (datos.recEditable) {
        var timersRec = {};

        // Fase 6B: var+function, mismo motivo que pintarFilaPrep() más arriba.
        var pintarFilaRec = function (tr, item) {
            var enviada = parseFloat(tr.dataset.enviada || 0);
            var recibida = parseFloat(item.cantidad_recibida);
            tr.className = Math.abs(recibida - enviada) > 0.0005 ? 'repo-fila-diferencia' : '';
        };
        document.querySelectorAll('#tablaRecepcionBody tr').forEach(function (tr) {
            var celdaEnviada = tr.children[3];
            if (celdaEnviada) tr.dataset.enviada = parseFloat(celdaEnviada.textContent.replace(',', '.')) || 0;
        });

        function guardarCantidadRec(input) {
            var tr = filaDe(input);
            var itemId = tr.dataset.itemId;
            var cantidad = parseFloat((input.value || '0').replace(',', '.'));
            if (isNaN(cantidad) || cantidad < 0) cantidad = 0;
            var base = input.dataset.base;
            tr.dataset.guardando = '1'; // Fase 6B: el sondeo no toca esta fila mientras esto está en vuelo
            return api('cantidad_recibida', { item_id: itemId, cantidad: cantidad, cantidad_base: base })
                .then(function (j) {
                    input.dataset.base = j.item.cantidad_recibida;
                    input.value = numTxt(j.item.cantidad_recibida);
                    pintarFilaRec(tr, j.item);
                    mostrarEn('recGuardado', 'Guardado.');
                    fijarVigilancia(j.version);
                })
                .catch(function (e) {
                    if (e.payload && e.payload.item) {
                        input.dataset.base = e.payload.item.cantidad_recibida;
                        input.value = numTxt(e.payload.item.cantidad_recibida);
                        pintarFilaRec(tr, e.payload.item);
                    }
                    mostrarEn('recGuardado', e.message, true);
                })
                .then(function () { delete tr.dataset.guardando; });
        }

        var tbodyRec = document.getElementById('tablaRecepcionBody');
        tbodyRec && tbodyRec.addEventListener('input', function (e) {
            if (!e.target.classList.contains('repo-rec-cantidad')) return;
            var input = e.target;
            var itemId = filaDe(input).dataset.itemId;
            if (timersRec[itemId]) clearTimeout(timersRec[itemId].timer);
            timersRec[itemId] = { fn: function () { return guardarCantidadRec(input); } };
            timersRec[itemId].timer = setTimeout(function () {
                var t = timersRec[itemId];
                delete timersRec[itemId];
                if (t) t.fn();
            }, 600);
        });

        // Observación de recepción: mismo patrón de flush-antes-de-confirmar/cerrar
        // que ya se probó (y se corrigió) en reposicion.js para la observación general.
        var obsInput = $('recObservacion'), tObs = null, obsPendiente = false;
        if (obsInput) {
            obsInput.addEventListener('input', function () {
                obsPendiente = true;
                clearTimeout(tObs);
                tObs = setTimeout(guardarObservacionRecAhora, 600);
            });
        }
        function guardarObservacionRecAhora() {
            clearTimeout(tObs);
            if (!obsInput || !obsPendiente) return Promise.resolve();
            return api('observacion_recepcion', { solicitud_id: solicitudId, texto: obsInput.value })
                .then(function (j) { obsPendiente = false; mostrarEn('recGuardado', 'Observación guardada.'); fijarVigilancia(j.version); })
                .catch(function (e) { mostrarEn('recGuardado', e.message, true); });
        }
        window.addEventListener('pagehide', function () {
            if (navigator.sendBeacon) {
                // Mismo criterio que la observación: cantidades recibidas
                // recién tipeadas que el debounce todavía no guardó.
                Object.keys(timersRec).forEach(function (itemId) {
                    var input = document.querySelector('#tablaRecepcionBody tr[data-item-id="' + itemId + '"] .repo-rec-cantidad');
                    if (!input) return;
                    var cantidad = parseFloat((input.value || '0').replace(',', '.'));
                    if (isNaN(cantidad) || cantidad < 0) return;
                    var cuerpo = JSON.stringify({
                        _token: datos.csrfToken, item_id: itemId, cantidad: cantidad, cantidad_base: input.dataset.base
                    });
                    navigator.sendBeacon('reposicion_api.php?accion=cantidad_recibida', new Blob([cuerpo], { type: 'application/json' }));
                });
            }
            if (!obsPendiente || !obsInput || !navigator.sendBeacon) return;
            var cuerpo = JSON.stringify({ _token: datos.csrfToken, solicitud_id: solicitudId, texto: obsInput.value });
            navigator.sendBeacon('reposicion_api.php?accion=observacion_recepcion', new Blob([cuerpo], { type: 'application/json' }));
        });

        function flushPendientesRec() {
            var pendientes = Object.keys(timersRec).map(function (itemId) {
                var t = timersRec[itemId];
                clearTimeout(t.timer);
                delete timersRec[itemId];
                return t.fn();
            });
            pendientes.push(guardarObservacionRecAhora());
            return Promise.all(pendientes);
        }
        // Fase 5: ver el mismo comentario en el bloque de preparación de arriba.
        if (window.REPO_EMBEBIDO) window.REPO_FLUSH = flushPendientesRec;

        $('btnConfirmarRecepcion') && $('btnConfirmarRecepcion').addEventListener('click', function () {
            var btn = $('btnConfirmarRecepcion');
            btn.disabled = true;
            flushPendientesRec().then(function () {
                return api('confirmar_recepcion', { solicitud_id: solicitudId });
            }).then(function () {
                window.location.reload();
            }).catch(function (e) {
                btn.disabled = false;
                mostrarEn('recGuardado', e.message, true);
            });
        });
    }

    // ================= Corrección excepcional (admin) =================
    if (datos.esAdmin) {
        var corrFondo = $('corregirFondo'), corrModal = $('corregirModal'), corrError = $('corregirError');
        var corrItemId = 0, corrCampo = '';
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.repo-corregir');
            if (!btn) return;
            corrItemId = btn.dataset.itemId;
            corrCampo = btn.dataset.campo;
            $('corregirAyudaTxt').textContent = 'Cantidad ' + (corrCampo === 'enviada' ? 'enviada' : 'recibida')
                + ' de "' + btn.dataset.nombre + '".';
            $('corregirCantidad').value = numTxt(btn.dataset.cantidad);
            $('corregirMotivo').value = '';
            corrError.hidden = true;
            corrFondo.hidden = false; corrModal.hidden = false;
        });
        cerrarCorregir = function () { corrFondo.hidden = true; corrModal.hidden = true; };
        $('btnCerrarCorregir') && $('btnCerrarCorregir').addEventListener('click', cerrarCorregir);
        corrFondo && corrFondo.addEventListener('click', cerrarCorregir);
        $('btnConfirmarCorregir') && $('btnConfirmarCorregir').addEventListener('click', function () {
            var cantidad = parseFloat(($('corregirCantidad').value || '').replace(',', '.'));
            var motivo = $('corregirMotivo').value.trim();
            if (isNaN(cantidad) || cantidad < 0) {
                corrError.textContent = 'Indica una cantidad válida.';
                corrError.hidden = false;
                return;
            }
            if (!motivo) {
                corrError.textContent = 'Indica el motivo de la corrección.';
                corrError.hidden = false;
                return;
            }
            var btn = $('btnConfirmarCorregir');
            btn.disabled = true;
            api('corregir', { item_id: corrItemId, campo: corrCampo, cantidad: cantidad, motivo: motivo })
                .then(function () { window.location.reload(); })
                .catch(function (e) {
                    btn.disabled = false;
                    corrError.textContent = e.message;
                    corrError.hidden = false;
                });
        });
    }

    // ---------- Fase 6B: sincronización automática de esta solicitud ----------
    var bannerCambioEstado = null;
    function avisoCambioEstado(estadoNuevo) {
        if (bannerCambioEstado) return;
        bannerCambioEstado = document.createElement('div');
        bannerCambioEstado.className = 'repo-toast';
        bannerCambioEstado.style.position = 'static';
        bannerCambioEstado.style.margin = '0 0 14px';
        var etiquetas = { pendiente: 'Pendiente', en_preparacion: 'En preparación', enviado: 'Enviado', recibido: 'Recibido', cancelada: 'Cancelada' };
        bannerCambioEstado.innerHTML =
            '<span class="badge-reposicion b-' + estadoNuevo + '">' + (etiquetas[estadoNuevo] || estadoNuevo) + '</span>' +
            '<div class="repo-toast-cuerpo"><strong>Esta solicitud cambió de estado en otro equipo.</strong>' +
            '<div class="texto-tenue">Actualiza la página para ver los datos más recientes.</div></div>' +
            '<button type="button" class="btn">Actualizar</button>';
        bannerCambioEstado.querySelector('button').addEventListener('click', function () { window.location.reload(); });
        var cab = document.querySelector('.cab-modulo');
        if (cab && cab.parentNode) cab.parentNode.insertBefore(bannerCambioEstado, cab.nextSibling);
    }

    function aplicarSincronizacion(patch) {
        if (!patch || patch.id !== solicitudId) return;
        if (patch.version === window.REPO_SYNC_VIGILAR.version) return;
        window.REPO_SYNC_VIGILAR.version = patch.version;
        if (patch.estado !== datos.estado) { avisoCambioEstado(patch.estado); return; }

        var itemsPorId = {};
        (patch.items || []).forEach(function (it) { itemsPorId[it.id] = it; });

        if (datos.prepEditable) {
            Array.prototype.forEach.call(document.querySelectorAll('#tablaPreparacionBody tr[data-item-id]'), function (tr) {
                var it = itemsPorId[tr.dataset.itemId];
                var input = tr.querySelector('.repo-prep-cantidad');
                if (!it || tr.dataset.guardando || document.activeElement === input) return;
                input.dataset.base = it.cantidad_enviada;
                input.value = numTxt(it.cantidad_enviada);
                pintarFilaPrep(tr, it);
            });
            if (patch.resumen_preparacion) { resumen = patch.resumen_preparacion; actualizarProgreso(); }
        }
        if (datos.recEditable) {
            Array.prototype.forEach.call(document.querySelectorAll('#tablaRecepcionBody tr[data-item-id]'), function (tr) {
                var it = itemsPorId[tr.dataset.itemId];
                var input = tr.querySelector('.repo-rec-cantidad');
                if (!it || tr.dataset.guardando || document.activeElement === input) return;
                input.dataset.base = it.cantidad_recibida;
                input.value = numTxt(it.cantidad_recibida);
                pintarFilaRec(tr, it);
            });
            var obsRec = $('recObservacion');
            if (obsRec && document.activeElement !== obsRec && !obsPendiente) {
                obsRec.value = patch.observacion_recepcion || '';
            }
        }
    }

    document.addEventListener('repo-novedades', function (e) {
        var j = e.detail;
        if (j && j.solicitud) aplicarSincronizacion(j.solicitud);
    });

    // ---------- Fase 5: embebido en el POS ----------
    // Si no hay ninguna ventana secundaria propia abierta (Cancelar,
    // Confirmar envío, Corrección excepcional), Escape le pide al POS que
    // cierre el modal principal (ver assets/reposicion_embebido.js).
    // stopImmediatePropagation() evita que ese puente también reaccione al
    // mismo Escape cuando SÍ cerramos una ventana nuestra primero. Los
    // nombres de variable existen siempre (declarados con var, aunque el
    // bloque que las asigna no haya corrido) gracias al hoisting de JS.
    if (window.REPO_EMBEBIDO) {
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (typeof cancelModal !== 'undefined' && cancelModal && !cancelModal.hidden) {
                e.preventDefault(); e.stopImmediatePropagation(); cerrarCancelar(); return;
            }
            if (typeof confModal !== 'undefined' && confModal && !confModal.hidden) {
                e.preventDefault(); e.stopImmediatePropagation(); cerrarConfEnvio(); return;
            }
            if (typeof corrModal !== 'undefined' && corrModal && !corrModal.hidden) {
                e.preventDefault(); e.stopImmediatePropagation(); cerrarCorregir(); return;
            }
        });
    }
})();
