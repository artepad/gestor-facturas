/**
 * Fase 6B: refresco en vivo de las pestañas Recibidas/Realizadas/Todas
 * (listados paginados de solicitudes, a diferencia de reposicion.js que es
 * el "Pedido actual" y reposicion_detalle.js que es UNA solicitud). Mismo
 * sondeo compartido de Fase 6A/6B (assets/reposicion_notificaciones.js,
 * relevado al iframe del POS por assets/reposicion_embebido.js cuando
 * corresponde) -- esta pantalla nunca sondea por su cuenta.
 *
 * Variable que llega desde PHP: #repoListaDatos (JSON con tab, negocioId,
 * negocioFiltro, estado, desde, hasta, buscar, pagina, embebido,
 * etiquetasEstado).
 *
 * Solo repinta cuando el sondeo avisa (vía el evento 'repo-novedades') que
 * algo cambió en una solicitud de este negocio -- nunca en cada vuelta del
 * sondeo, y siempre reemplazando de una sola vez el <tbody> con la misma
 * página/filtros que el usuario ya tiene (nunca cambia de página sola ni
 * toca el formulario de Filtros/el scroll de la ventana).
 */
(function () {
    'use strict';

    var cajaDatos = document.getElementById('repoListaDatos');
    if (!cajaDatos) return; // "Pedido actual" u otra pantalla sin listado
    var datos = JSON.parse(cajaDatos.textContent || '{}');

    window.REPO_SYNC_LISTA = true;

    var ETIQUETAS_ESTADO = datos.etiquetasEstado || {};

    function badge(estado) {
        var txt = ETIQUETAS_ESTADO[estado] || estado;
        var span = document.createElement('span');
        span.className = 'badge-reposicion b-' + estado;
        span.textContent = txt;
        return span;
    }

    // Mismo formato que date('d-m-Y H:i', strtotime(...)) en index.php.
    function fechaTxt(mysqlDatetime) {
        var m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec(mysqlDatetime || '');
        if (!m) return mysqlDatetime || '';
        return m[3] + '-' + m[2] + '-' + m[1] + ' ' + m[4] + ':' + m[5];
    }

    // Mismo markup que el <tr> de index.php (si se toca uno, hay que tocar el otro).
    function filaHtml(s) {
        var tr = document.createElement('tr');
        tr.dataset.solicitudId = s.id;
        var verHref = 'reposicion_solicitud.php?id=' + s.id + '&'
            + (datos.embebido ? 'embebido=1' : 'negocio_id=' + datos.negocioId) + '&tab=' + encodeURIComponent(datos.tab);
        tr.innerHTML =
            '<td class="texto-tenue">#' + s.id + '</td>' +
            '<td></td><td></td>' +
            '<td class="col-ocultar-movil texto-tenue"></td>' +
            '<td class="col-ocultar-movil texto-tenue nowrap"></td>' +
            '<td class="col-num">' + (s.n_productos || 0) + '</td>' +
            '<td></td>' +
            '<td><a class="btn sm gris" href="' + verHref + '">Ver</a></td>';
        tr.children[1].textContent = s.negocio_solicitante_nombre || '';
        tr.children[2].textContent = s.negocio_entrega_nombre || '';
        tr.children[3].textContent = s.usuario_solicitante_nombre || '—';
        tr.children[4].textContent = fechaTxt(s.creado_en);
        tr.children[6].appendChild(badge(s.estado));
        return tr;
    }

    var consultando = false;
    function refrescar() {
        if (consultando) return;
        consultando = true;
        var qs = 'accion=tabla_lista&tab=' + encodeURIComponent(datos.tab)
            + '&p=' + (datos.pagina || 1)
            + (datos.negocioId ? '&negocio_id=' + datos.negocioId : '')
            + (datos.negocioFiltro ? '&negocio_filtro=' + datos.negocioFiltro : '')
            + (datos.estado ? '&estado=' + encodeURIComponent(datos.estado) : '')
            + (datos.desde ? '&desde=' + encodeURIComponent(datos.desde) : '')
            + (datos.hasta ? '&hasta=' + encodeURIComponent(datos.hasta) : '')
            + (datos.buscar ? '&buscar=' + encodeURIComponent(datos.buscar) : '');
        fetch('reposicion_api.php?' + qs, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j || !j.ok) return;
                var tbody = document.getElementById('repoListaBody');
                if (!tbody) return; // la página pasó a estar vacía (0 resultados): se deja como está, sin reconstruir la tabla entera
                tbody.innerHTML = '';
                (j.filas || []).forEach(function (s) { tbody.appendChild(filaHtml(s)); });
            })
            .catch(function () { /* se reintenta solo en el próximo aviso del sondeo */ })
            .then(function () { consultando = false; });
    }

    document.addEventListener('repo-novedades', function (e) {
        var j = e.detail;
        if (j && j.eventos_lista && j.eventos_lista.length) refrescar();
    });
})();
