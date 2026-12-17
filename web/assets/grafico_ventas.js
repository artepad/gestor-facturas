/**
 * Home del vendedor (Fase 2, ver web/CLAUDE.md): gráfico de curvas de
 * "Mis ventas" (actual vs. período anterior) + el selector de período
 * (Semana/Mes/Año) que también alterna los números de "Mi actividad".
 * Los datos ya vienen calculados del servidor en window.GRAFICO_VENTAS /
 * window.MI_ACTIVIDAD (ver HomeController::homeVendedor()) -- acá solo se
 * dibuja y se atiende el cursor. Sin librerías externas, a propósito
 * (mismo criterio de "sin build, sin npm" del resto del sitio).
 */
(function () {
    'use strict';

    var datos = window.GRAFICO_VENTAS || {};
    var actividad = window.MI_ACTIVIDAD || {};
    var svg = document.getElementById('graficoVentas');
    var tooltip = document.getElementById('graficoTooltip');
    var wrap = svg ? svg.closest('.grafico-ventas-wrap') : null;
    var botones = document.querySelectorAll('#periodoSelector [data-periodo]');
    if (!svg || !wrap) return;

    var SVG_NS = 'http://www.w3.org/2000/svg';
    // Alto reducido (antes 220) para aprovechar mejor el espacio de la
    // pantalla -- debe calzar siempre con el viewBox de home/vendedor.php.
    var VB_W = 640, VB_H = 150, PAD_IZQ = 10, PAD_DER = 10, PAD_ARR = 14, PAD_AB = 26;

    function clp(v) {
        return '$' + Math.round(v).toLocaleString('es-CL');
    }

    // Agrupa los valores en segmentos contiguos sin "huecos" (null = ese
    // punto no se dibuja: un día futuro que no ha pasado, o un día que no
    // existe en un mes más corto que el otro).
    function segmentosXY(valores, escalaY) {
        var n = valores.length;
        var anchoUtil = VB_W - PAD_IZQ - PAD_DER;
        var segmentos = [];
        var actual = [];
        for (var i = 0; i < n; i++) {
            var v = valores[i];
            if (v === null || v === undefined) {
                if (actual.length) { segmentos.push(actual); actual = []; }
                continue;
            }
            var x = n > 1 ? PAD_IZQ + (anchoUtil * i / (n - 1)) : PAD_IZQ + anchoUtil / 2;
            actual.push({ x: x, y: escalaY(v), i: i });
        }
        if (actual.length) segmentos.push(actual);
        return segmentos;
    }

    // Catmull-Rom -> Bézier cúbico: una curva suave que pasa por cada punto.
    function pathSuave(pts) {
        if (!pts.length) return '';
        if (pts.length === 1) return 'M' + pts[0].x + ',' + pts[0].y;
        var d = 'M' + pts[0].x + ',' + pts[0].y;
        for (var i = 0; i < pts.length - 1; i++) {
            var p0 = pts[i - 1] || pts[i];
            var p1 = pts[i];
            var p2 = pts[i + 1];
            var p3 = pts[i + 2] || p2;
            var c1x = p1.x + (p2.x - p0.x) / 6;
            var c1y = p1.y + (p2.y - p0.y) / 6;
            var c2x = p2.x - (p3.x - p1.x) / 6;
            var c2y = p2.y - (p3.y - p1.y) / 6;
            d += ' C' + c1x + ',' + c1y + ' ' + c2x + ',' + c2y + ' ' + p2.x + ',' + p2.y;
        }
        return d;
    }

    function crear(tag, attrs) {
        var el = document.createElementNS(SVG_NS, tag);
        for (var k in attrs) el.setAttribute(k, attrs[k]);
        return el;
    }

    function renderGrafico(periodo) {
        var d = datos[periodo];
        if (!d) return;

        var vistos = d.actual.concat(d.anterior).filter(function (v) { return v !== null && v !== undefined; });
        var max = vistos.length ? Math.max.apply(null, vistos) : 0;
        if (max <= 0) max = 1;
        var alto = VB_H - PAD_ARR - PAD_AB;
        var baseY = PAD_ARR + alto;
        function escalaY(v) { return baseY - (v / max * alto); }

        while (svg.firstChild) svg.removeChild(svg.firstChild);

        var defs = crear('defs', {});
        var grad = crear('linearGradient', { id: 'gradVentasVendedor', x1: '0', y1: '0', x2: '0', y2: '1' });
        grad.appendChild(crear('stop', { offset: '0%', 'stop-color': '#1565c0', 'stop-opacity': '0.22' }));
        grad.appendChild(crear('stop', { offset: '100%', 'stop-color': '#1565c0', 'stop-opacity': '0' }));
        defs.appendChild(grad);
        svg.appendChild(defs);

        var segAnt = segmentosXY(d.anterior, escalaY);
        var segAct = segmentosXY(d.actual, escalaY);

        // Área sombreada bajo la curva actual (debajo de las líneas).
        segAct.forEach(function (seg) {
            if (seg.length < 2) return;
            var dCurva = pathSuave(seg);
            var dArea = dCurva + ' L' + seg[seg.length - 1].x + ',' + baseY + ' L' + seg[0].x + ',' + baseY + ' Z';
            svg.appendChild(crear('path', { d: dArea, fill: 'url(#gradVentasVendedor)', stroke: 'none' }));
        });

        segAnt.forEach(function (seg) {
            svg.appendChild(crear('path', { d: pathSuave(seg), class: 'grafico-linea grafico-linea-anterior' }));
        });
        segAct.forEach(function (seg) {
            svg.appendChild(crear('path', { d: pathSuave(seg), class: 'grafico-linea grafico-linea-actual' }));
        });

        // Etiquetas del eje X (si hay muchas, se muestra una de cada tanto).
        var n = d.etiquetas.length;
        var anchoUtil = VB_W - PAD_IZQ - PAD_DER;
        var paso = n > 16 ? Math.ceil(n / 8) : (n > 8 ? 2 : 1);
        for (var i = 0; i < n; i += paso) {
            var x = n > 1 ? PAD_IZQ + (anchoUtil * i / (n - 1)) : PAD_IZQ + anchoUtil / 2;
            var t = crear('text', { x: x, y: VB_H - 8, 'text-anchor': 'middle', class: 'grafico-eje-texto' });
            t.textContent = d.etiquetas[i];
            svg.appendChild(t);
        }

        // Overlay invisible: detecta la posición del cursor sobre todo el gráfico.
        var overlay = crear('rect', { x: 0, y: 0, width: VB_W, height: VB_H, fill: 'transparent' });
        svg.appendChild(overlay);

        function indiceDesdeX(clientX) {
            var rect = svg.getBoundingClientRect();
            var xSvg = (clientX - rect.left) / rect.width * VB_W;
            var i = n > 1 ? Math.round((xSvg - PAD_IZQ) / anchoUtil * (n - 1)) : 0;
            return Math.max(0, Math.min(n - 1, i));
        }

        overlay.addEventListener('mousemove', function (ev) {
            var i = indiceDesdeX(ev.clientX);
            var vAct = d.actual[i], vAnt = d.anterior[i];
            if (vAct === null && vAnt === null) { tooltip.style.opacity = 0; return; }
            // Cada línea lleva SU PROPIA fecha -- "este período" y "período
            // anterior" caen en días distintos (ej. 10-dic vs. 10-nov), así
            // que nunca se debe mostrar una sola fecha compartida (se
            // confirmó un caso real donde eso mostraba la fecha de
            // diciembre junto al monto de noviembre).
            var html = '';
            if (vAct !== null && vAct !== undefined) {
                html += '<strong>' + (d.fechasActual[i] || '') + '</strong><br>Este período: ' + clp(vAct);
            }
            if (vAnt !== null && vAnt !== undefined) {
                if (html) html += '<br><br>';
                html += '<strong>' + (d.fechasAnterior[i] || '') + '</strong><br>Período anterior: ' + clp(vAnt);
            }
            tooltip.innerHTML = html;
            tooltip.style.opacity = 1;
            var wrapRect = wrap.getBoundingClientRect();
            var left = ev.clientX - wrapRect.left + 14;
            var top = ev.clientY - wrapRect.top - 12;
            if (left > wrapRect.width - 150) left = ev.clientX - wrapRect.left - 160;
            if (top < 0) top = 0;
            tooltip.style.left = left + 'px';
            tooltip.style.top = top + 'px';
        });
        overlay.addEventListener('mouseleave', function () { tooltip.style.opacity = 0; });
    }

    function actualizarActividad(periodo) {
        var a = actividad[periodo] || { productos: 0, precios: 0, facturas: 0 };
        var elP = document.getElementById('actProductos');
        var elPr = document.getElementById('actPrecios');
        var elF = document.getElementById('actFacturas');
        if (elP) elP.textContent = a.productos;
        if (elPr) elPr.textContent = a.precios;
        if (elF) elF.textContent = a.facturas;
    }

    botones.forEach(function (btn) {
        btn.addEventListener('click', function () {
            botones.forEach(function (b) { b.classList.remove('activo'); });
            btn.classList.add('activo');
            var p = btn.getAttribute('data-periodo');
            renderGrafico(p);
            actualizarActividad(p);
        });
    });

    renderGrafico('mes');
    actualizarActividad('mes');
})();
