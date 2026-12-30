/**
 * Ficha "Crear/Editar negocio" (app/views/negocios/formulario.php).
 *
 * "Cambio pendiente" = el valor actual de un campo es distinto a su valor por
 * defecto del HTML (defaultValue/defaultChecked/defaultSelected), que siempre
 * es lo que está guardado en el servidor. Después de guardar o de ejecutar una
 * acción se pide la página de nuevo, se reemplazan los trozos [data-region] y
 * se actualizan esos valores por defecto -- así una acción (probar conexión,
 * actualizar máquinas...) nunca borra lo que se estaba editando en otra
 * sección, ni mueve la página.
 */
(function () {
    'use strict';
    var form = document.getElementById('formNegocio');
    var $ = function (id) { return document.getElementById(id); };
    var todos = function (sel, raiz) { return Array.prototype.slice.call((raiz || document).querySelectorAll(sel)); };

    // ---------- Vista previa del color ----------
    function pintarColor() {
        var radio = form.querySelector('[name=color]:checked');
        var chip = $('nfVistaColor');
        chip.textContent = $('nfNombre').value.trim() || 'Nombre del negocio';
        if (!radio) return;
        chip.style.color = radio.value;
        // Mismo aclarado que color_mas_claro() de lib/ui.php (85% hacia blanco).
        chip.style.background = 'rgb(' + [1, 3, 5].map(function (i) {
            var c = parseInt(radio.value.substr(i, 2), 16);
            return Math.round(c + (255 - c) * 0.85);
        }).join(',') + ')';
    }
    form.addEventListener('input', pintarColor);

    // ---------- Ayudas "?" ----------
    form.addEventListener('click', function (e) {
        var b = e.target.closest('.nf-ayuda');
        if (!b) return;
        var abrir = b.getAttribute('aria-expanded') !== 'true';
        b.setAttribute('aria-expanded', String(abrir));
        $(b.getAttribute('aria-controls')).hidden = !abrir;
    });

    var id = form.dataset.id;
    if (id === '0') return;   // creando: es un formulario normal, nada más que hacer

    // ---------- Secciones: recuerda cuáles quedaron abiertas ----------
    var CLAVE = 'nf-abiertas-' + id;
    var secciones = todos('.nf-sec');
    try {
        var abiertas = JSON.parse(localStorage.getItem(CLAVE) || '[]');
        secciones.forEach(function (s) { s.open = abiertas.indexOf(s.dataset.sec) >= 0; });
    } catch (e) { /* sin almacenamiento: parten cerradas */ }
    secciones.forEach(function (s) {
        s.addEventListener('toggle', function () {
            try {
                localStorage.setItem(CLAVE, JSON.stringify(
                    secciones.filter(function (x) { return x.open; }).map(function (x) { return x.dataset.sec; })));
            } catch (e) { /* solo se pierde el recuerdo */ }
        });
    });

    // ---------- Campos y cambios pendientes ----------
    // El hidden "0" de cada interruptor solo sirve si no hay JavaScript.
    function controles(raiz) {
        return todos('[name]', raiz || form).filter(function (c) { return c.type !== 'hidden'; });
    }
    function porNombre(raiz) {
        var mapa = {};
        controles(raiz).forEach(function (c) { (mapa[c.name] = mapa[c.name] || []).push(c); });
        return mapa;
    }
    function leer(grupo, guardado) {
        var c = grupo[0];
        if (c.type === 'radio') {
            var r = grupo.filter(function (x) { return guardado ? x.defaultChecked : x.checked; })[0];
            return r ? r.value : '';
        }
        if (c.type === 'checkbox') return (guardado ? c.defaultChecked : c.checked) ? '1' : '0';
        if (c.tagName === 'SELECT') {
            if (!guardado) return c.value;
            var o = Array.prototype.filter.call(c.options, function (x) { return x.defaultSelected; })[0] || c.options[0];
            return o ? o.value : '';
        }
        return guardado ? c.defaultValue : c.value;
    }
    function escribir(grupo, valor, guardado) {
        var c = grupo[0];
        if (c.type === 'radio') {
            grupo.forEach(function (x) { x[guardado ? 'defaultChecked' : 'checked'] = x.value === valor; });
        } else if (c.type === 'checkbox') {
            c[guardado ? 'defaultChecked' : 'checked'] = valor === '1';
        } else if (c.tagName === 'SELECT' && guardado) {
            Array.prototype.forEach.call(c.options, function (x) { x.defaultSelected = x.value === valor; });
        } else {
            c[guardado ? 'defaultValue' : 'value'] = valor;
        }
    }
    function pendientes() {
        var mapa = porNombre(), out = {};
        Object.keys(mapa).forEach(function (n) {
            var v = leer(mapa[n], false);
            if (v !== leer(mapa[n], true)) out[n] = v;
        });
        return out;
    }

    var ocupado = false, saliendo = false;
    function pintarEstado() {
        var p = pendientes(), n = Object.keys(p).length;
        $('nfEstado').textContent = n ? (n === 1 ? '1 cambio sin guardar' : n + ' cambios sin guardar') : 'Todo guardado';
        $('nfEstado').classList.toggle('nf-con-cambios', n > 0);
        form.querySelector('.nf-barra').classList.toggle('nf-quieta', !n && !ocupado);
        $('nfDescartar').hidden = !n;
        $('nfDescartar').disabled = ocupado;
        $('nfGuardar').disabled = !n || ocupado;
        secciones.forEach(function (s) {
            s.querySelector('.nf-pendiente').hidden = !controles(s).some(function (c) { return c.name in p; });
        });
    }
    form.addEventListener('input', function (e) {
        e.target.classList.remove('nf-malo');
        pintarEstado();
    });
    form.addEventListener('change', pintarEstado);   // select/radio en navegadores que no lanzan "input"

    $('nfDescartar').addEventListener('click', function () {
        var mapa = porNombre();
        Object.keys(mapa).forEach(function (n) { escribir(mapa[n], leer(mapa[n], true), false); });
        todos('.nf-malo', form).forEach(function (c) { c.classList.remove('nf-malo'); });
        avisar('general');
        pintarColor();
        pintarEstado();
    });

    // ---------- Mensajes ----------
    var relojes = {};
    function avisar(donde, tipo, texto) {
        var caja = document.querySelector('[data-aviso="' + donde + '"]');
        clearTimeout(relojes[donde]);
        caja.textContent = '';
        if (!texto) return;
        var div = document.createElement('div');
        div.className = 'aviso-flash flash-' + tipo;
        div.textContent = texto;
        caja.appendChild(div);
        if (tipo === 'ok') relojes[donde] = setTimeout(function () { caja.textContent = ''; }, 6000);
    }
    function marcarMalo(campo) {
        if (!campo) return;
        for (var d = campo.closest('details'); d; d = d.parentElement.closest('details')) d.open = true;
        campo.classList.add('nf-malo');
        campo.focus();
    }

    // ---------- Servidor ----------
    function enviar(datos) {
        var fd = new FormData();
        fd.append('_token', form.elements._token.value);
        Object.keys(datos).forEach(function (k) { fd.append(k, datos[k]); });
        return fetch('negocio_form.php?id=' + id, {
            method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' }
        }).catch(function () {
            throw new Error('No hay conexión con el servidor. Tus cambios siguen en pantalla: inténtalo de nuevo.');
        }).then(function (r) {
            if ((r.headers.get('Content-Type') || '').indexOf('json') < 0) {
                throw new Error(r.redirected
                    ? 'Tu sesión terminó. Inicia sesión en otra pestaña y vuelve a intentarlo aquí.'
                    : 'El servidor tuvo un problema y no se completó la acción. Inténtalo de nuevo.');
            }
            return r.json();
        });
    }

    function refrescar() {
        return fetch('negocio_form.php?id=' + id, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { return r.text(); })
            .then(function (html) {
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var fresco = doc.getElementById('formNegocio');
                if (!fresco) return;
                var p = pendientes();
                var maqAbiertas = todos('.nf-maq[open]').map(function (m) { return m.dataset.maq; });
                todos('[data-region]').forEach(function (viejo) {
                    var nuevo = doc.querySelector('[data-region="' + viejo.dataset.region + '"]');
                    if (nuevo && nuevo.innerHTML !== viejo.innerHTML) viejo.innerHTML = nuevo.innerHTML;
                });
                todos('.nf-maq').forEach(function (m) { m.open = maqAbiertas.indexOf(m.dataset.maq) >= 0; });

                var aca = porNombre(), alla = porNombre(fresco);
                Object.keys(aca).forEach(function (n) {
                    if (!alla[n]) return;
                    var guardado = leer(alla[n], true);
                    escribir(aca[n], guardado, true);
                    escribir(aca[n], n in p ? p[n] : guardado, false);
                    aca[n].forEach(function (c, i) { c.disabled = alla[n][i].disabled; });
                });
                var sinToken = fresco.querySelector('[data-exige-token]').disabled;
                todos('[data-exige-token]').forEach(function (b) { b.disabled = sinToken; });
                pintarColor();
            });
    }

    /** Ejecuta una acción mostrando el avance en su botón. Devuelve si resultó. */
    function ejecutar(boton, cargando, datos, donde) {
        if (ocupado) return Promise.resolve(false);
        ocupado = true;
        var texto = boton.textContent, resulto = false;
        boton.disabled = true;
        boton.setAttribute('aria-busy', 'true');
        boton.textContent = cargando;
        avisar(donde);
        pintarEstado();
        return enviar(datos).then(function (j) {
            resulto = j.ok;
            avisar(donde, j.tipo, j.mensaje);
            if (j.campo) {
                marcarMalo(form.querySelector('[data-suelto="' + j.campo + '"]')
                    || controles().filter(function (c) { return c.name === j.campo; })[0]);
            }
            // Probar la conexión deja constancia del resultado aunque falle.
            if (j.ok || datos.accion === 'probar_conexion') return refrescar().catch(function () {});
        }).catch(function (e) {
            avisar(donde, 'error', e.message);
        }).then(function () {
            ocupado = false;
            // Una acción sobre una máquina reemplaza su tarjeta: el botón viejo ya no está en la página.
            boton.disabled = false;
            boton.removeAttribute('aria-busy');
            boton.textContent = texto;
            pintarEstado();
            return resulto;
        });
    }

    // La validación nativa bloquearía el envío sin decir nada si el campo malo
    // está en una sección cerrada: se valida acá, que además la abre.
    form.noValidate = true;
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var p = pendientes();
        if (!Object.keys(p).length) return;
        var malo = controles().filter(function (c) {
            if (c.name === 'nombre') c.value = c.value.trim();
            return c.name in p && !c.checkValidity();
        })[0];
        if (malo) {
            marcarMalo(malo);
            avisar('general', 'error', malo.name === 'nombre' ? 'El nombre del negocio es obligatorio.'
                : malo.name === 'correo' ? 'El correo electrónico no es válido.'
                : malo.name === 'ventana_minutos' ? 'La ventana de búsqueda debe ser entre 1 y 60 minutos.'
                : 'Revisa el campo marcado.');
            return;
        }
        // El servidor recorta los espacios: se recortan también acá para que
        // lo guardado y lo que se ve en pantalla coincidan.
        controles().forEach(function (c) {
            if (c.name in p && /^(text|tel|email)$/.test(c.type)) { c.value = c.value.trim(); p[c.name] = c.value; }
        });
        p.accion = 'guardar_cambios';
        ejecutar($('nfGuardar'), 'Guardando…', p, 'general');
    });

    // ---------- Acciones con botón propio ----------
    form.addEventListener('click', function (e) {
        var b = e.target.closest('[data-accion]');
        if (!b) return;
        var datos = { accion: b.dataset.accion };
        var campo = b.dataset.campo ? $(b.dataset.campo) : null;
        if (campo) {
            if (!campo.value.trim()) { marcarMalo(campo); return; }
            datos[campo.dataset.suelto] = campo.value.trim();
        }
        ejecutar(b, b.dataset.cargando, datos, b.dataset.en).then(function (ok) {
            if (ok && campo) { campo.value = ''; campo.classList.remove('nf-malo'); }
        });
    });
    // Enter en una credencial ejecuta SU botón, no "Guardar cambios".
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !e.target.dataset.suelto) return;
        e.preventDefault();
        form.querySelector('[data-campo="' + e.target.id + '"]').click();
    });

    // ---------- Pop-up de confirmación ----------
    var modal = $('nfModal'), fondo = $('nfFondo'), casilla = $('nfModalCasilla');
    var alConfirmar = null, volverFoco = null;
    function confirmar(o) {
        $('nfModalTit').textContent = o.titulo;
        $('nfModalTxt').textContent = o.texto;
        $('nfModalNo').textContent = o.no;
        $('nfModalSi').textContent = o.si;
        casilla.hidden = !o.casilla;
        casilla.querySelector('span').textContent = o.casilla || '';
        casilla.querySelector('input').checked = false;
        $('nfModalSi').disabled = !!o.casilla;
        alConfirmar = o.alConfirmar;
        volverFoco = document.activeElement;
        modal.hidden = fondo.hidden = false;
        $('nfModalNo').focus();
    }
    function cerrarModal() {
        modal.hidden = fondo.hidden = true;
        if (volverFoco) volverFoco.focus();
    }
    casilla.querySelector('input').addEventListener('change', function () { $('nfModalSi').disabled = !this.checked; });
    $('nfModalNo').addEventListener('click', cerrarModal);
    fondo.addEventListener('click', cerrarModal);
    $('nfModalSi').addEventListener('click', function () { cerrarModal(); alConfirmar(); });
    modal.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { cerrarModal(); return; }
        if (e.key !== 'Tab') return;
        var f = todos('button:not(:disabled), input', modal).filter(function (x) { return x.offsetParent; });
        var i = f.indexOf(document.activeElement);
        e.preventDefault();
        f[(i + (e.shiftKey ? -1 : 1) + f.length) % f.length].focus();
    });

    // ---------- Cambiar el modo de una máquina física ----------
    form.addEventListener('change', function (e) {
        if (!('modoActual' in e.target.dataset)) return;
        form.querySelector('[data-cambiar-modo="' + e.target.id + '"]').disabled = e.target.value === e.target.dataset.modoActual;
    });
    form.addEventListener('click', function (e) {
        var b = e.target.closest('[data-cambiar-modo]');
        if (!b) return;
        var modo = $(b.dataset.cambiarModo).value;
        confirmar({
            titulo: '¿Cambiar el modo de esta máquina?',
            texto: '"' + b.dataset.nombre + '" pasará a modo ' + modo + '. '
                + (modo === 'SELF_SERVICE' ? 'En este modo no se puede cobrar a mano desde la máquina.' : 'Podrá recibir los cobros enviados desde Ventas.'),
            casilla: 'Entiendo que esto cambia la máquina física, no solo Minimark.',
            no: 'Cancelar', si: 'Cambiar modo',
            alConfirmar: function () {
                ejecutar(b, 'Cambiando…', {
                    accion: 'cambiar_modo_terminal', terminal_id: b.dataset.terminal, modo: modo, confirmar_cambio_modo: '1'
                }, 'maquinas');
            }
        });
    });

    // ---------- Salir con cambios pendientes ----------
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a || a.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey || e.defaultPrevented) return;
        if (a.getAttribute('href').charAt(0) === '#' || !Object.keys(pendientes()).length) return;
        e.preventDefault();
        confirmar({
            titulo: 'Tienes cambios sin guardar', texto: 'Si sales ahora, se perderán.', no: 'Seguir editando', si: 'Salir sin guardar',
            alConfirmar: function () { saliendo = true; window.location.href = a.href; }
        });
    });
    window.addEventListener('beforeunload', function (e) {
        if (saliendo || !Object.keys(pendientes()).length) return;
        e.preventDefault();
        e.returnValue = '';
    });

    // Al recargar, algunos navegadores reponen lo que había escrito: se parte
    // siempre desde lo guardado.
    form.reset();
    pintarColor();
    pintarEstado();
})();
