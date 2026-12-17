/**
 * Home del vendedor (ver web/CLAUDE.md): "Podio de vendedores" -- ranking
 * por monto vendido entre compañeras del mismo negocio, con su propio
 * selector de período (Semana/Mes/Año, por defecto Mes). Los datos ya
 * vienen calculados del servidor en window.PODIO_VENDEDORES (ver
 * HomeController::homeVendedor() / Home::podioVendedores(), que ya excluye
 * ventas anuladas y cualquier rol que no sea vendedor) -- acá solo se
 * ordena visualmente (2do a la izquierda, 1ro al centro, 3ro a la derecha)
 * y se resalta el propio puesto. Sin librerías externas, mismo criterio
 * que grafico_ventas.js.
 */
(function () {
    'use strict';

    var datos = window.PODIO_VENDEDORES || {};
    var miId = window.MI_USUARIO_ID || 0;
    var cont = document.getElementById('podioVendedores');
    var botones = document.querySelectorAll('#periodoPodio [data-periodo]');
    if (!cont) return;

    var MEDALLAS = { 1: '🥇', 2: '🥈', 3: '🥉' };
    var CLASES = { 1: 'podio-oro', 2: 'podio-plata', 3: 'podio-bronce' };

    function clp(v) {
        return '$' + Math.round(v).toLocaleString('es-CL');
    }

    function escapeHtml(s) {
        var d = document.createElement('div');
        d.textContent = s == null ? '' : s;
        return d.innerHTML;
    }

    function columna(fila, puesto) {
        var esMio = Number(fila.usuario_id) === Number(miId);
        var div = document.createElement('div');
        div.className = 'podio-puesto ' + CLASES[puesto] + (esMio ? ' podio-mio' : '');
        div.innerHTML =
            '<div class="podio-medalla">' + MEDALLAS[puesto] + '</div>' +
            '<div class="podio-nombre">' + escapeHtml(fila.nombre) + (esMio ? ' <span class="podio-tu">Tú</span>' : '') + '</div>' +
            '<div class="podio-monto">' + clp(parseFloat(fila.v)) + '</div>' +
            '<div class="podio-bloque podio-bloque-' + puesto + '"><span class="podio-num">' + puesto + '</span></div>';
        return div;
    }

    function render(periodo) {
        var filas = datos[periodo] || [];
        cont.innerHTML = '';
        if (!filas.length) {
            var vacio = document.createElement('div');
            vacio.className = 'sin-records';
            vacio.textContent = 'Todavía no hay ventas suficientes en este período para armar el podio.';
            cont.appendChild(vacio);
            return;
        }
        // Solo se agregan los puestos que de verdad existen -- "si hay
        // menos de tres vendedores con ventas, mostrar únicamente las
        // posiciones reales" (nunca un podio con un puesto de relleno).
        var orden = [];
        if (filas[1]) orden.push([filas[1], 2]);
        orden.push([filas[0], 1]);
        if (filas[2]) orden.push([filas[2], 3]);
        orden.forEach(function (par) { cont.appendChild(columna(par[0], par[1])); });
    }

    botones.forEach(function (btn) {
        btn.addEventListener('click', function () {
            botones.forEach(function (b) { b.classList.remove('activo'); });
            btn.classList.add('activo');
            render(btn.getAttribute('data-periodo'));
        });
    });

    render('mes');
})();
