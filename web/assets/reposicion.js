/**
 * "Pedido actual" de Reposición de productos (Fase 3): buscar/escanear,
 * agregar, modificar cantidad, eliminar, observación con guardado
 * automático y envío de la solicitud. Sin build/sin dependencias, mismo
 * criterio "JS mínimo e inline" del resto del sitio — este archivo solo
 * existe aparte (en vez de ir inline en la vista) porque es el primer
 * módulo con lógica de autosave/concurrencia, más largo que lo habitual.
 *
 * Variables que llegan desde PHP: #repoDatos (JSON con negocioId,
 * negocioEntregaId, negocioEntregaNombre, solicitudId, csrfToken,
 * nProductos, etiquetasUnidad).
 *
 * Fase 3b: productos SIN código de barras (frutas/verduras, cecinas/quesos,
 * "Consultar precios" en general, o escritos a mano en "Agregar sin
 * código") conviven con los de catálogo en la misma tabla/mismo buscador.
 * Se distinguen por `tipo` ('catalogo'|'sin_codigo') en los resultados del
 * buscador, y por `producto_id` (null en las líneas sin código) en las
 * filas ya agregadas.
 */
(function () {
    'use strict';

    var cajaDatos = document.getElementById('repoDatos');
    if (!cajaDatos) return; // "Pedido actual" sin negocio de entrega: no hay nada que montar
    var datos = JSON.parse(cajaDatos.textContent || '{}');
    var solicitudId = datos.solicitudId || 0;

    // Fase 6B: le dice al sondeo de assets/reposicion_notificaciones.js (el
    // mismo de Fase 6A, reutilizado -- nunca uno aparte) qué solicitud
    // mirar y en qué version la conoce esta pantalla. Se actualiza solo con
    // cada guardado propio exitoso (ver fijarVigilancia() más abajo), para
    // no disparar un parchado innecesario de algo que ya se sabe.
    window.REPO_SYNC_VIGILAR = { solicitudId: solicitudId, version: datos.version || 0 };
    function fijarVigilancia(id, version) {
        solicitudId = id;
        window.REPO_SYNC_VIGILAR.solicitudId = id;
        if (version != null) window.REPO_SYNC_VIGILAR.version = version;
    }

    function $(id) { return document.getElementById(id); }

    // ---------- Llamada al servidor ----------
    function api(accion, cuerpo, metodo) {
        var url = 'reposicion_api.php?accion=' + accion;
        var op = { method: metodo || 'POST', headers: { 'Content-Type': 'application/json' } };
        if (op.method === 'POST') {
            var c = cuerpo || {};
            c._token = datos.csrfToken;
            op.body = JSON.stringify(c);
        }
        return fetch(url, op).then(function (r) {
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

    // ---------- Indicador discreto de guardado ----------
    var tGuardado = null;
    function mostrarGuardado(texto, esError, persistente) {
        var el = $('repoGuardado');
        if (!el) return;
        el.textContent = texto;
        el.classList.toggle('error', !!esError);
        clearTimeout(tGuardado);
        if (!persistente) {
            tGuardado = setTimeout(function () { el.textContent = ''; }, 2800);
        }
    }

    var ETIQUETAS_UNIDAD = datos.etiquetasUnidad || { unidad: 'unidad(es)', kilo: 'kg', caja: 'caja(s)', paquete: 'paquete(s)' };

    // ---------- Totales ----------
    // "N producto(s) distinto(s) · X unidad(es) · Y kg · ..." -- mismo
    // criterio que repo_resumen_texto() en reposicion/index.php (si se
    // toca uno, hay que tocar el otro): se omite cualquier unidad en 0.
    function textoResumen(r) {
        var partes = [(r.n_productos || 0) + ' producto(s) distinto(s)'];
        var porUnidad = r.por_unidad || {};
        Object.keys(porUnidad).forEach(function (u) {
            if (parseFloat(porUnidad[u]) > 0) {
                partes.push(numTxt(porUnidad[u]) + ' ' + (ETIQUETAS_UNIDAD[u] || u));
            }
        });
        return partes.join(' · ');
    }

    function pintarResumen(r) {
        if (!r) return;
        var el = $('repoTotales');
        if (el) el.textContent = textoResumen(r);
        var btn = $('btnEnviarSolicitud');
        if (btn) btn.disabled = !(r.n_productos > 0);
        $('repoVacio') && ($('repoVacio').hidden = r.n_productos > 0);
        $('repoTablaWrap') && ($('repoTablaWrap').hidden = r.n_productos === 0);
    }

    // ---------- Fila de la tabla ----------
    // Mismo markup que repo_fila_item() en reposicion/index.php — si se
    // toca uno, hay que tocar el otro.
    function filaItemHtml(it) {
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td class="texto-tenue"></td>' +
            '<td class="repo-col-nombre"></td>' +
            '<td class="col-num"><span class="repo-cant-grupo">'
                + '<input type="text" class="repo-cant-input">'
                + '<span class="repo-cant-unidad"></span></span></td>' +
            '<td class="col-ocultar-movil texto-tenue"></td>' +
            '<td><button type="button" class="btn-icono peligro repo-btn-eliminar" title="Quitar producto" aria-label="Quitar producto">'
                + '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
                + '<path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/>'
                + '<path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg></button></td>';
        actualizarFila(tr, it);
        enlazarFila(tr);
        return tr;
    }

    function actualizarFila(tr, it) {
        tr.dataset.itemId = it.id;
        tr.dataset.productoId = it.producto_id == null ? '' : it.producto_id;
        tr.dataset.unidad = it.unidad_medida || 'unidad';
        tr.querySelector('.texto-tenue').textContent = it.codigo || '—';
        tr.querySelector('.repo-col-nombre').textContent = it.nombre;
        var input = tr.querySelector('.repo-cant-input');
        input.value = numTxt(it.cantidad_solicitada);
        input.dataset.base = it.cantidad_solicitada;
        input.setAttribute('inputmode', it.unidad_medida === 'kilo' ? 'decimal' : 'numeric');
        tr.querySelector('.repo-cant-unidad').textContent = ETIQUETAS_UNIDAD[it.unidad_medida] || it.unidad_medida;
        tr.querySelectorAll('.texto-tenue')[1].textContent = it.usuario_nombre || '—';
    }

    /** Agrega la fila si es nueva, o actualiza la que ya existe (mismo item.id) si el servidor sumó cantidad a una línea repetida. */
    function insertarOActualizarFila(it) {
        var tbody = $('repoTablaBody');
        var fila = tbody.querySelector('tr[data-item-id="' + it.id + '"]');
        if (fila) {
            actualizarFila(fila, it);
        } else {
            tbody.appendChild(filaItemHtml(it));
        }
    }

    // Fase 5: última promesa de guardado de cantidad en vuelo (blur guarda
    // de inmediato, sin debounce) -- la usa window.REPO_FLUSH más abajo para
    // no destruir el iframe del POS con un blur() recién disparado todavía
    // sin confirmar por el servidor.
    var ultimoGuardadoCantidad = null;

    function enlazarFila(tr) {
        var input = tr.querySelector('.repo-cant-input');
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); input.blur(); }
        });
        input.addEventListener('blur', function () { ultimoGuardadoCantidad = guardarCantidad(tr, input); });
        tr.querySelector('.repo-btn-eliminar').addEventListener('click', function () { eliminarFila(tr); });
    }

    function guardarCantidad(tr, input) {
        var base = input.dataset.base;
        var nueva = parseFloat((input.value || '').replace(',', '.'));
        if (isNaN(nueva) || nueva <= 0) {
            input.value = numTxt(base);
            mostrarGuardado('Cantidad inválida: se mantuvo el valor anterior.', true);
            return;
        }
        if (tr.dataset.unidad !== 'kilo' && nueva !== Math.floor(nueva)) {
            input.value = numTxt(base);
            mostrarGuardado('Para unidades, cajas o paquetes la cantidad debe ser un número entero.', true);
            return;
        }
        if (nueva === parseFloat(base)) return; // no cambió nada, no hay nada que guardar
        tr.dataset.guardando = '1'; // Fase 6B: mientras esto está en vuelo, el sondeo no toca esta fila
        return api('cantidad', { item_id: tr.dataset.itemId, cantidad: nueva, cantidad_base: base })
            .then(function (j) {
                actualizarFila(tr, j.item);
                pintarResumen(j.resumen);
                mostrarGuardado('Guardado.');
                fijarVigilancia(solicitudId, j.version);
            })
            .catch(function (e) {
                if (e.payload && e.payload.conflicto && e.payload.item) {
                    actualizarFila(tr, e.payload.item);
                    pintarResumen(e.payload.resumen);
                }
                mostrarGuardado(e.message, true, true);
            })
            .then(function () { delete tr.dataset.guardando; });
    }

    function eliminarFila(tr) {
        api('eliminar', { item_id: tr.dataset.itemId })
            .then(function (j) {
                tr.remove();
                pintarResumen(j.resumen);
                mostrarGuardado('Producto quitado.');
                fijarVigilancia(solicitudId, j.version);
            })
            .catch(function (e) { mostrarGuardado(e.message, true, true); });
    }

    // Filas ya renderizadas por PHP: les enganchamos los mismos listeners.
    document.querySelectorAll('#repoTablaBody tr').forEach(function (tr) { enlazarFila(tr); });

    // ---------- Buscar / escanear ----------
    var q = $('repoBuscarQ'), lista = $('repoBuscarLista');
    var tBuscar = null, sel = 0, ultimaLista = [];

    function pintarLista(resultados) {
        ultimaLista = resultados || [];
        lista.innerHTML = '';
        if (!ultimaLista.length) {
            lista.hidden = true;
            return;
        }
        ultimaLista.forEach(function (p, i) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'repo-buscador-opcion';
            b.innerHTML = '<span class="rb-nom"></span><span class="rb-cod"></span>';
            b.querySelector('.rb-nom').textContent = p.nombre;
            var cod = b.querySelector('.rb-cod');
            if (p.tipo === 'sin_codigo') {
                var sec = ['— sin código', p.categoria_etiqueta, ETIQUETAS_UNIDAD[p.unidad_medida] || p.unidad_medida]
                    .filter(Boolean).join(' · ');
                cod.className = 'rb-sin-codigo';
                cod.textContent = sec;
            } else {
                cod.textContent = p.codigo || '';
            }
            b.addEventListener('mousedown', function (e) { e.preventDefault(); elegirResultado(p); });
            b.addEventListener('mouseenter', function () { marcarSel(i); });
            lista.appendChild(b);
        });
        marcarSel(0);
        lista.hidden = false;
    }

    /** Despacha según de dónde vino el resultado elegido (catálogo o "Consultar precios"). */
    function elegirResultado(p) {
        if (p.tipo === 'sin_codigo') {
            agregarSinCodigo(p.nombre, 1, p.unidad_medida);
        } else {
            agregarProducto(p);
        }
    }

    function marcarSel(i) {
        var items = lista.querySelectorAll('.repo-buscador-opcion');
        if (!items.length) return;
        sel = Math.max(0, Math.min(items.length - 1, i));
        Array.prototype.forEach.call(items, function (b, idx) { b.classList.toggle('sel', idx === sel); });
        items[sel].scrollIntoView({ block: 'nearest' });
    }

    function buscar(cb) {
        var texto = q.value.trim();
        if (texto.length < 2) { pintarLista([]); if (cb) cb([]); return; }
        fetch('reposicion_api.php?accion=buscar&q=' + encodeURIComponent(texto))
            .then(function (r) { return r.json(); })
            .then(function (j) { pintarLista(j.resultados); if (cb) cb(j.resultados || []); })
            .catch(function () { if (cb) cb([]); });
    }

    q.addEventListener('input', function () { clearTimeout(tBuscar); tBuscar = setTimeout(buscar, 180); });
    q.addEventListener('keydown', function (e) {
        var items = lista.querySelectorAll('.repo-buscador-opcion');
        if (e.key === 'ArrowDown') { if (items.length) { e.preventDefault(); marcarSel(sel + 1); } return; }
        if (e.key === 'ArrowUp') { if (items.length) { e.preventDefault(); marcarSel(sel - 1); } return; }
        if (e.key === 'Escape') { lista.hidden = true; return; }
        if (e.key !== 'Enter') return;
        e.preventDefault();
        clearTimeout(tBuscar);
        var texto = q.value.trim();
        if (!texto) return;
        if (items.length) {
            var p = ultimaLista[sel] || ultimaLista[0];
            if (p) elegirResultado(p);
            return;
        }
        // Escaneo rápido: Enter llegó antes de que corriera el debounce.
        buscar(function (resultados) {
            if (!resultados.length) { mostrarGuardado('No se encontró "' + texto + '".', true); return; }
            var exacto = resultados.filter(function (p) { return String(p.codigo) === texto; })[0];
            if (resultados.length === 1 || exacto) { elegirResultado(exacto || resultados[0]); return; }
            marcarSel(0); // ambiguo: queda la lista abierta, un segundo Enter confirma el resaltado
        });
    });
    document.addEventListener('click', function (e) {
        if (!$('repoBuscador').contains(e.target)) lista.hidden = true;
    });

    /** Después de agregar cualquier cosa (con o sin código): refresca fila/totales/observación y vuelve el foco al buscador. */
    function trasAgregar(j, nombre) {
        fijarVigilancia(j.solicitud_id, j.version);
        insertarOActualizarFila(j.item);
        pintarResumen(j.resumen);
        var obs = $('repoObservacion');
        if (obs && obs.disabled) { obs.disabled = false; obs.removeAttribute('title'); }
        mostrarGuardado('"' + nombre + '" agregado.');
        q.value = '';
        lista.hidden = true;
        q.focus();
    }

    function agregarProducto(p) {
        api('agregar', { negocio_id: datos.negocioId, producto_id: p.producto_id, cantidad: 1 })
            .then(function (j) { trasAgregar(j, j.item.nombre); })
            .catch(function (e) { mostrarGuardado(e.message, true, true); });
    }

    function agregarSinCodigo(nombre, cantidad, unidadMedida) {
        return api('agregar_sin_codigo', {
            negocio_id: datos.negocioId, nombre: nombre, cantidad: cantidad, unidad_medida: unidadMedida
        }).then(function (j) { trasAgregar(j, j.item.nombre); return j; });
    }

    // ---------- Observación general ----------
    // `obsPendiente` queda en true desde que se escribe hasta que el
    // guardado (por debounce o forzado) termina con éxito -- así
    // guardarObservacionAhora() sabe si hay algo nuevo que todavía no llegó
    // al servidor, sin volver a mandar lo mismo de nuevo innecesariamente.
    var obsInput = $('repoObservacion'), tObs = null, obsPendiente = false;
    if (obsInput) {
        obsInput.addEventListener('input', function () {
            obsPendiente = true;
            clearTimeout(tObs);
            tObs = setTimeout(guardarObservacionAhora, 600);
        });
    }

    /** Guarda la observación ya mismo, sin esperar el debounce -- se usa
     * antes de enviar la solicitud, para no perder lo que se acaba de
     * escribir si el usuario confirma el envío a los pocos milisegundos. */
    function guardarObservacionAhora() {
        clearTimeout(tObs);
        if (!obsInput || !solicitudId || !obsPendiente) return Promise.resolve();
        return api('observacion', { solicitud_id: solicitudId, texto: obsInput.value })
            .then(function (j) { obsPendiente = false; mostrarGuardado('Observación guardada.'); fijarVigilancia(solicitudId, j.version); })
            .catch(function (e) { mostrarGuardado(e.message, true, true); });
    }

    // Si se cierra la pestaña o se navega a otra página con una
    // observación recién escrita que el debounce de 600ms todavía no
    // alcanzó a guardar, se intenta un último guardado con sendBeacon: es
    // la única forma de seguir mandando algo una vez que la página ya
    // empezó a descargarse (un fetch normal puede quedar cancelado a
    // mitad de camino).
    window.addEventListener('pagehide', function () {
        if (!obsPendiente || !obsInput || !solicitudId || !navigator.sendBeacon) return;
        var cuerpo = JSON.stringify({ _token: datos.csrfToken, solicitud_id: solicitudId, texto: obsInput.value });
        navigator.sendBeacon('reposicion_api.php?accion=observacion', new Blob([cuerpo], { type: 'application/json' }));
    });

    // ---------- Agregar sin código (modal) ----------
    var scFondo = $('sinCodigoFondo'), scModal = $('sinCodigoModal');
    var scNombre = $('scNombre'), scCantidad = $('scCantidad'), scUnidad = $('scUnidad'), scError = $('scError');
    $('btnAgregarSinCodigo') && $('btnAgregarSinCodigo').addEventListener('click', function () {
        scNombre.value = '';
        scCantidad.value = '';
        scUnidad.value = 'unidad';
        scError.hidden = true;
        scFondo.hidden = false; scModal.hidden = false;
        scNombre.focus();
    });
    function cerrarSinCodigo() { scFondo.hidden = true; scModal.hidden = true; }
    $('btnCancelarSinCodigo') && $('btnCancelarSinCodigo').addEventListener('click', cerrarSinCodigo);
    scFondo && scFondo.addEventListener('click', cerrarSinCodigo);
    function errorSinCodigo(msg) { scError.textContent = msg; scError.hidden = false; }
    $('btnConfirmarSinCodigo') && $('btnConfirmarSinCodigo').addEventListener('click', function () {
        var nombre = scNombre.value.trim();
        if (!nombre) { errorSinCodigo('Escribe el nombre del producto.'); return; }
        var cantidad = parseFloat((scCantidad.value || '').replace(',', '.'));
        if (isNaN(cantidad) || cantidad <= 0) { errorSinCodigo('Indica una cantidad mayor que cero.'); return; }
        var unidad = scUnidad.value;
        if (unidad !== 'kilo' && cantidad !== Math.floor(cantidad)) {
            errorSinCodigo('Para unidades, cajas o paquetes la cantidad debe ser un número entero.');
            return;
        }
        scError.hidden = true;
        var btn = $('btnConfirmarSinCodigo');
        btn.disabled = true;
        agregarSinCodigo(nombre, cantidad, unidad)
            .then(function () { btn.disabled = false; cerrarSinCodigo(); })
            .catch(function (e) { btn.disabled = false; errorSinCodigo(e.message); });
    });

    // ---------- Enviar solicitud ----------
    var fondo = $('enviarFondo'), modal = $('enviarModal');
    $('btnEnviarSolicitud') && $('btnEnviarSolicitud').addEventListener('click', function () {
        if (!solicitudId) return;
        var resumenEl = $('repoTotales');
        $('enviarResumenTxt').textContent = resumenEl ? resumenEl.textContent : '';
        fondo.hidden = false; modal.hidden = false;
    });
    function cerrarEnvio() { fondo.hidden = true; modal.hidden = true; }
    $('btnCancelarEnvio') && $('btnCancelarEnvio').addEventListener('click', cerrarEnvio);
    fondo && fondo.addEventListener('click', cerrarEnvio);
    $('btnConfirmarEnvio') && $('btnConfirmarEnvio').addEventListener('click', function () {
        var btn = $('btnConfirmarEnvio');
        btn.disabled = true;
        // Si quedó una observación sin guardar (el debounce no alcanzó a
        // correr), se guarda primero y recién después se envía -- así la
        // solicitud siempre viaja con el texto más reciente que se escribió.
        guardarObservacionAhora().then(function () {
            return api('enviar', { solicitud_id: solicitudId });
        })
            .then(function (j) {
                cerrarEnvio();
                mostrarGuardado('Solicitud #' + j.solicitud_id + ' enviada a ' + j.negocio_entrega_nombre + '.', false, true);
                setTimeout(function () { window.location.reload(); }, 900);
            })
            .catch(function (e) {
                btn.disabled = false;
                mostrarGuardado(e.message, true, true);
                cerrarEnvio();
            });
    });

    // ---------- Fase 6B: sincronización automática del borrador ----------
    // Reacciona a 'repo-novedades' (lo dispara reposicion_notificaciones.js
    // en cada sondeo, sea el de esta misma página o el relevado desde el
    // POS vía assets/reposicion_embebido.js) con el "parche" de esta
    // solicitud, solo cuando su version cambió respecto a lo que ya se
    // tenía (ver Reposicion::snapshotDetalle() / ReposicionApiController).
    var bannerEnviadoOtro = null;
    function avisoEnviadoPorOtro() {
        if (bannerEnviadoOtro) return;
        bannerEnviadoOtro = document.createElement('div');
        bannerEnviadoOtro.className = 'repo-toast';
        bannerEnviadoOtro.style.position = 'static';
        bannerEnviadoOtro.style.margin = '0 0 14px';
        bannerEnviadoOtro.innerHTML =
            '<span class="badge-reposicion b-enviado">Enviado</span>' +
            '<div class="repo-toast-cuerpo"><strong>Este pedido ya fue enviado desde otro equipo.</strong>' +
            '<div class="texto-tenue">Si tenías productos o cantidades sin guardar, revísalos: no se trasladaron automáticamente al nuevo pedido.</div></div>' +
            '<button type="button" class="btn">Actualizar</button>';
        bannerEnviadoOtro.querySelector('button').addEventListener('click', function () { window.location.reload(); });
        var cab = document.querySelector('.repo-armar-cab');
        if (cab && cab.parentNode) cab.parentNode.insertBefore(bannerEnviadoOtro, cab.nextSibling);
        // Deja de ofrecer edición sobre un borrador que ya no existe como tal.
        q.disabled = true;
        $('btnAgregarSinCodigo') && ($('btnAgregarSinCodigo').disabled = true);
        $('btnEnviarSolicitud') && ($('btnEnviarSolicitud').disabled = true);
        document.querySelectorAll('#repoTablaBody .repo-cant-input, #repoTablaBody .repo-btn-eliminar')
            .forEach(function (el) { el.disabled = true; });
        if (obsInput) obsInput.disabled = true;
    }

    function aplicarSincronizacion(patch) {
        if (!patch || patch.id !== solicitudId) return;
        if (patch.version === window.REPO_SYNC_VIGILAR.version) return;
        window.REPO_SYNC_VIGILAR.version = patch.version;
        if (patch.estado !== 'borrador') { avisoEnviadoPorOtro(); return; }

        var tbody = $('repoTablaBody');
        var idsNuevos = {};
        (patch.items || []).forEach(function (it) { idsNuevos[it.id] = true; });
        Array.prototype.forEach.call(tbody.querySelectorAll('tr[data-item-id]'), function (tr) {
            var enEdicion = tr.dataset.guardando || document.activeElement === tr.querySelector('.repo-cant-input');
            if (enEdicion) return; // se resuelve solo al guardar (ver guardarCantidad(): conflicto 409 ya conocido)
            if (!idsNuevos[tr.dataset.itemId]) tr.remove();
        });
        (patch.items || []).forEach(function (it) {
            var fila = tbody.querySelector('tr[data-item-id="' + it.id + '"]');
            if (fila && (fila.dataset.guardando || document.activeElement === fila.querySelector('.repo-cant-input'))) return;
            insertarOActualizarFila(it);
        });
        pintarResumen(patch.resumen_borrador);
        if (obsInput && document.activeElement !== obsInput && !obsPendiente) {
            obsInput.value = patch.observacion_general || '';
        }
    }

    document.addEventListener('repo-novedades', function (e) {
        var j = e.detail;
        if (j && j.solicitud) aplicarSincronizacion(j.solicitud);
    });

    // ---------- Fase 5: embebido en el POS ----------
    // window.REPO_FLUSH lo consume assets/reposicion_embebido.js (puente con
    // la ventana del POS) antes de cambiar de pestaña, cerrar o navegar
    // afuera del iframe: fuerza el guardado de cualquier cambio pendiente
    // (cantidad recién tipeada sin perder el foco todavía, observación con
    // el debounce sin correr) y recién ahí resuelve.
    if (window.REPO_EMBEBIDO) {
        window.REPO_FLUSH = function () {
            var activo = document.activeElement;
            if (activo && activo.classList && activo.classList.contains('repo-cant-input')) {
                activo.blur(); // dispara guardarCantidad() vía el listener de blur de más arriba
            }
            return Promise.all([ultimoGuardadoCantidad || Promise.resolve(), guardarObservacionAhora()]).then(function () {});
        };
        // Si no hay ninguna ventana secundaria propia abierta, Escape le pide
        // al POS que cierre el modal principal (ver assets/reposicion_embebido.js).
        // stopImmediatePropagation() evita que ese puente también reaccione
        // al mismo Escape cuando SÍ cerramos una ventana nuestra primero.
        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (scModal && !scModal.hidden) { e.preventDefault(); e.stopImmediatePropagation(); cerrarSinCodigo(); return; }
            if (modal && !modal.hidden) { e.preventDefault(); e.stopImmediatePropagation(); cerrarEnvio(); return; }
        });
    }
})();
