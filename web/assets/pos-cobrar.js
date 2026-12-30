// Ventana Cobrar (ver CLAUDE.md, "Ventana Cobrar"). Se incrusta con readfile()
// DENTRO del script de app/views/pos/index.php: usa sus funciones y variables
// (carrito, api, P, toast, clp...) y así funciona sin conexión.
//
// Todo el estado vive en `cob` y todo se dibuja en cobPintar(). Reglas que no
// se pueden romper:
//   1. Una venta que se cobra con la máquina viaja COMPLETA junto al cobro: lo que
//      se registra al aprobarse es esa venta, nunca lo que haya en el carrito.
//   2. Mientras no se sepa qué pasó con un cobro no se ofrece cobrar otra vez.
//   3. Un pago aprobado solo admite registrar SU venta, con el mismo uuid.
//   4. F2 presiona el botón principal que se ve; no tiene camino propio.

var COB_P = {
    efectivo: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 10h.01M18 14h.01"/>',
    tarjeta: '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/>',
    transferencia: '<path d="M7 7h12l-3-3"/><path d="M19 7v3"/><path d="M17 17H5l3 3"/><path d="M5 17v-3"/>',
    credito: '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.6 2.6-5.5 6-5.5 1.3 0 2.4.3 3.4.8"/><path d="M15 18h6M18 15v6"/>',
    mixto: '<rect x="3" y="3" width="12" height="12" rx="2"/><path d="M9 9h12v12H9z"/>',
    afecta: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9.5 13.5l5-5"/><path d="M9.6 8.6h.01M14.4 13.4h.01"/>',
    exenta: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 11h6"/>',
    buscar: '<circle cx="11" cy="11" r="7"/><path d="M20.5 20.5L16 16"/>',
    reloj: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', ok: '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.5 2.5L16 9.5"/>',
    no: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5l5 5M14.5 9.5l-5 5"/>', gira: '<path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/>',
    alto: '<circle cx="12" cy="12" r="9"/><path d="M6 6l12 12"/>', alerta: '<path d="M12 3.5l9.5 16.5H2.5L12 3.5z"/><path d="M12 9.5v4"/><path d="M12 17h.01"/>',
    maquina: '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M9 6h6v4H9z"/><path d="M9 14h.01M12 14h.01M15 14h.01M9 17.5h.01M12 17.5h.01M15 17.5h.01"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8h.01"/>'
};
function cobIc(n, c) {
    return '<svg class="ic ' + (c || '') + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + COB_P[n] + '</svg>';
}
function cobH(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
Array.prototype.forEach.call(document.querySelectorAll('#modalCobrar [data-ic], #cobConf [data-ic]'), function (e) {
    if (e.tagName === 'I') e.outerHTML = cobIc(e.dataset.ic); else e.innerHTML = cobIc(e.dataset.ic);
});

var COB_MEDIOS = [['efectivo', 'Efectivo'], ['tarjeta', 'Tarjeta'], ['transferencia', 'Transferencia'], ['credito', 'Fiado'], ['mixto', 'Mixto']]
    .filter(function (x) {
        if (ES_EXPRESS && (x[0] === 'efectivo' || x[0] === 'mixto')) return false;
        return x[0] !== 'credito' || HAY_CLIENTES_FIADO;
    });
// Estados en los que Mercado Pago ya no va a cambiar nada por su cuenta.
var COB_FINALES = ['aprobada', 'rechazada', 'cancelada', 'expirada', 'error_conexion', 'reembolsada', 'revisar_medio'];
var CLAVE_COBRO = 'cobro_en_curso', CLAVE_COBROS_VISTOS = 'cobros_vistos';

/*  cob: { medio, iva, maq, orden, verif, manual, cliente, ocupado, efe, err, sel, revisando }
 *  orden: { ordenId, intento, monto, medio, terminalId, nombre, estado, mensaje, uuid, venta,
 *           recup, fallo, enCola, aprobadaEn, cancelarAlLlegar }  */
var cob = null;
var cobReloj = null;           // sondeo del estado del cobro
var cobMarca = null;           // copia de lo guardado en este equipo (CLAVE_COBRO)
var cobVistos = [];            // cobros antiguos ya avisados, para no repetirlos
var cobEfectivoPrevio = null;  // respuesta de la máquina para el efectivo de ESTA venta
var cobAlConfirmar = null;

function cobNuevo() {
    cob = { medio: ES_EXPRESS ? 'tarjeta' : 'efectivo', iva: 'afecta', maq: cobMaqInicial(), orden: null, verif: null,
            manual: false, cliente: null, ocupado: false, efe: null, err: '', sel: 0, revisando: false };
}
function cobMaqInicial() {
    if (POINT_TERMINALES.some(function (t) { return t.terminal_id === POINT_PREDETERMINADA; })) return POINT_PREDETERMINADA;
    return POINT_TERMINALES.length ? POINT_TERMINALES[0].terminal_id : null;
}
function cobHayPredeterminada() { return !!cob.maq && cobMaqInicial() === POINT_PREDETERMINADA; }
function cobNombreMaq(id) {
    var t = POINT_TERMINALES.filter(function (x) { return x.terminal_id === id; })[0];
    return t ? t.nombre : 'la máquina';
}
function cobSerie(id) {
    var p = String(id || '').split('__');
    return (p.length > 1 ? p[1] : p[0]).slice(-6);
}
function cobAbierta() { return modalActivo === 'modalCobrar'; }
function cobFinal(o) { return COB_FINALES.indexOf(o.estado) >= 0; }
/** ¿Hay un cobro en la máquina sin resultado conocido? */
function cobPendiente() { return !!cob && !!cob.orden && !cobFinal(cob.orden); }
/** El cliente ya pagó con la máquina y su venta todavía no está registrada. */
function cobPagado() { return !!cob && !!cob.orden && cob.orden.estado === 'aprobada'; }
/** La pantalla de seguimiento reemplaza al resto de la ventana. */
function cobSeguimiento() {
    var o = cob.orden;
    return !!o && (o.recup || o.fallo || cob.medio === 'tarjeta');
}
function cobTotalVenta(v) { return ((v && v.pagos) || []).reduce(function (s, p) { return s + Number(p.monto || 0); }, 0); }
function cobEfectivoDe(v) { return ((v && v.pagos) || []).reduce(function (s, p) { return s + (p.medio === 'efectivo' ? Number(p.monto) : 0); }, 0); }

// ---------- El cobro en curso queda anotado en este equipo ----------
// Para que un reinicio del computador, incluso sin internet, no deje cobrar de
// nuevo a ciegas. Se borra apenas se conoce el final.
function cobAnotar(o) {
    cobMarca = { ordenId: o.ordenId, intento: o.intento, monto: o.monto, medio: o.medio, terminalId: o.terminalId, nombre: o.nombre,
                 condicion: o.condicion, estado: o.estado, uuid: o.uuid, venta: o.venta, sesion: SESION_ID, ts: Date.now() };
    return guardarMeta(CLAVE_COBRO, cobMarca);
}
function cobOlvidar() {
    if (!cobMarca) return Promise.resolve();
    cobMarca = null;
    return guardarMeta(CLAVE_COBRO, null);
}
function cobMarcarVisto(o) {
    if (!o.ordenId || cobVistos.indexOf(o.ordenId) >= 0) return;
    cobVistos = cobVistos.concat([o.ordenId]).slice(-50);
    guardarMeta(CLAVE_COBROS_VISTOS, cobVistos);
}

// ---------- Abrir y cerrar ----------
function abrirCobrar() {
    if (!carrito.length) {
        if (!cobMarca) { toast('No hay productos en la venta.', true); return; }
    }
    if (carrito.length && !ventaUuidActual) ventaUuidActual = uuid4();
    cobMostrar();
    if (cobMarca) {
        // Quedó un cobro sin aclarar en este equipo: primero se averigua.
        cob.revisando = true;
        cobPintar();
        cobConsultar().then(function (hallado) {
            if (!cobAbierta() || !cob.revisando) return;
            cob.revisando = false;
            if (!hallado && !carrito.length) { cobCerrar(); return toast('No quedó ningún cobro pendiente.'); }
            cobPintar();
        });
    } else if (POINT_ACTIVO || POINT_CASH_ACTIVO) {
        cobConsultar();
    }
}
function cobMostrar() {
    clearInterval(cobReloj);
    cobNuevo();
    $('cobMxE').value = $('cobMxT').value = $('cobBusca').value = '';
    abrirModal('modalCobrar');
    cobElegir(cob.medio);
}
function cobCerrar() {
    clearInterval(cobReloj);
    cobConfCerrar(true);
    if (cobAbierta()) cerrarModalDeVerdad();
    cobNuevo();
}
/** La X. Escape y el clic fuera no cierran: solo la iluminan. */
function cobPedirCierre() {
    if (cob.ocupado) return;
    var o = cob.orden;
    if (cobPendiente() && o.estado !== 'cancelando') {
        if (o.estado === 'envio_incierto') {
            return cobConfirmar({ titulo: '¿Cerrar sin aclarar el cobro?', texto: 'Queda guardado en este equipo. Al volver a presionar Cobrar se preguntará otra vez antes de permitir uno nuevo.',
                no: 'Seguir aquí', si: 'Sí, cerrar' }, cobCerrar);
        }
        return cobConfirmar(null, function () {
            var esperando = cob.orden;
            cobCancelar();
            cobCerrar();
            toast(esperando.ordenId ? 'Se pidió cancelar el cobro en la máquina.' : 'Se cancelará apenas la máquina responda.');
        });
    }
    if (cobPagado()) {
        if (o.enCola) {
            // La venta ya está en la cola de este equipo: se registra sola.
            cobQuitarDelCarrito(o.venta);
            cobOlvidar();
            contarPendientes();
            cobCerrar();
            toast('El pago está guardado: la venta se registrará sola. No vuelvas a cobrarla.');
            return;
        }
        cobCerrar();
        toast('El cliente ya pagó ' + clp(o.monto) + ' en la máquina. Presiona Cobrar para terminar la venta.', true);
        return;
    }
    cobCerrar();
}
function cobAvisaX() {
    var x = $('cobX');
    x.classList.remove('avisa');
    void x.offsetWidth;
    x.classList.add('avisa');
    setTimeout(function () { x.classList.remove('avisa'); }, 1100);
}
/** Confirmación propia. Sin `t`, es la de cancelar el cobro en la máquina. */
function cobConfirmar(t, accion) {
    t = t || { titulo: '¿Cancelar este cobro?', texto: 'Se pedirá la cancelación a la máquina. Los productos siguen en el carrito.', no: 'Seguir esperando', si: 'Sí, cancelar', cancela: true };
    cobAlConfirmar = accion;
    cobAlConfirmar.cancela = !!t.cancela;
    $('cobConfT').textContent = t.titulo;
    $('cobConfTexto').textContent = t.texto;
    $('cobConfNo').textContent = t.no;
    $('cobConfSi').textContent = t.si;
    $('cobConfDatos').textContent = clp(cob.orden.monto) + ' · ' + cob.orden.nombre;
    $('cobConf').hidden = $('cobConfFondo').hidden = false;
    $('cobConfNo').focus();
}
function cobConfAbierta() { return !$('cobConf').hidden; }
function cobConfCerrar(sinFoco) {
    if (!cobConfAbierta()) return;
    $('cobConf').hidden = $('cobConfFondo').hidden = true;
    cobAlConfirmar = null;
    if (!sinFoco && cobAbierta()) ($('cobPie').querySelector('button:not(:disabled)') || $('cobX')).focus();
}

// ---------- Elegir ----------
function cobElegir(m, foco) {
    if (cob.ocupado || cob.revisando || cobSeguimiento()) return;
    if (cob.orden && m !== cob.medio && (cobPendiente() || cobPagado())) {
        cob.err = 'Hay un cobro con tarjeta en curso: termínalo o cancélalo antes de cambiar.';
        return cobPintar();
    }
    cob.medio = m; cob.orden = null; cob.verif = null; cob.err = ''; cob.efe = null; cob.cliente = null; cob.sel = 0; cob.manual = false;
    $('cobBusca').value = '';
    if (m === 'efectivo') $('cobPago').value = formatoMiles(String(Math.round(totalCarrito())));
    if (m === 'mixto') $('cobMxE').value = $('cobMxT').value = '';
    if (m === 'credito') cargarClientes();
    cobPintar();
    var campo = m === 'efectivo' ? 'cobPago' : m === 'mixto' ? 'cobMxE' : m === 'credito' ? 'cobBusca' : null;
    var boton = document.querySelector('.cob-medio[data-m=' + m + ']');
    if (!foco && campo && !matchMedia('(max-width:600px)').matches) { $(campo).focus(); $(campo).select(); }
    else if (boton) boton.focus();
}
function cobMaquinaTarjeta() { return POINT_ACTIVO && !!cob.maq && !cob.manual; }

function cargarClientes() {
    if (clientes !== null) return;                 // se piden una sola vez
    api('clientes', null, 'GET').then(function (j) {
        clientes = j.clientes || [];
        if (cobAbierta()) cobPintar();
    }).catch(function (e) { if (cobAbierta() && cob.medio === 'credito') { cob.err = e.message; cobPintar(); } });
}
function cobNorm(s) { return String(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }
function cobHallados() {
    var q = cobNorm($('cobBusca').value.trim());
    return (clientes || []).filter(function (c) { return cobNorm(c.nombre).indexOf(q) >= 0; }).slice(0, 60);
}
function cobElegirCliente(c) {
    if (!c) return;
    cob.cliente = c; cob.err = '';
    cobPintar();
    var b = $('cobPie').querySelector('.cob-ok');
    if (b) b.focus();
}

// ---------- Dibujar ----------
function cobFranja(color, icono, titulo, texto, extra, anim) {
    return '<div class="cob-franja ' + (color ? 'c-' + color : '') + (extra ? ' con-boton' : '') + '">' + cobIc(icono, anim) + '<div>' +
        (titulo ? '<strong>' + titulo + '</strong>' : '') + (texto ? '<small>' + texto + '</small>' : '') + '</div>' + (extra || '') + '</div>';
}
/** [color, ícono, título, texto, animación] de un cobro en la máquina. */
function cobEstado(o) {
    var n = cobH(o.nombre), ef = cobEfectivoDe(o.venta);
    if (o.fallo) return ['verde', 'ok', 'Pago aprobado · Registro pendiente',
        'El pago del cliente fue aprobado correctamente, pero no se pudo registrar la venta. <b>No vuelvas a cobrar al cliente.</b>'];
    return {
        enviando: ['azul', 'maquina', 'Enviando el cobro', 'Conectando con ' + n + '…', 'pulsa'],
        creando: ['azul', 'maquina', 'Enviando el cobro', 'Conectando con ' + n + '…', 'pulsa'],
        enviada: ['ambar', 'tarjeta', 'Esperando la tarjeta', 'Pídele al cliente que acerque o inserte su tarjeta.', 'pulsa'],
        esperando: ['ambar', 'tarjeta', 'Esperando la tarjeta', 'Pídele al cliente que acerque o inserte su tarjeta.', 'pulsa'],
        verificar_terminal: ['ambar', 'alerta', 'Revisa la máquina', 'La máquina pide completar un paso para seguir.'],
        aprobada: !o.venta ? ['ambar', 'alerta', 'Hay un pago aprobado sin venta', 'La máquina aprobó este pago, pero no quedó anotado a qué venta corresponde. Avísale al administrador.']
            : o.recup && ef > 0 && o.medio === 'tarjeta' ? ['verde', 'ok', 'Pago aprobado: ' + clp(o.monto), 'El cliente ya pagó con tarjeta. Recibe <b>' + clp(ef) + ' en efectivo</b> y registra la venta.']
            : o.recup && o.medio === 'efectivo' ? ['verde', 'ok', 'Efectivo registrado en la máquina', 'Falta registrar la venta. Si no alcanzaste a recibir el dinero, regístrala igual y anúlala después.']
            : ['verde', 'ok', 'Pago aprobado', 'Registrando la venta…'],
        rechazada: ['rojo', 'no', 'Pago rechazado', 'El cliente puede intentar con otra tarjeta.'],
        cancelando: ['ambar', 'gira', 'Cancelando el cobro', 'Esperando que la máquina confirme la cancelación.', 'gira'],
        cancelada: ['gris', 'alto', 'Cobro cancelado', 'No se cobró nada. Los productos siguen en el carrito.'],
        expirada: ['gris', 'reloj', 'El cobro venció', 'Nadie pagó a tiempo. No se cobró nada.'],
        reembolsada: ['gris', 'alto', 'El pago fue devuelto', 'Mercado Pago devolvió este pago al cliente.'],
        error_conexion: ['rojo', 'no', 'El cobro no llegó a la máquina', cobH(o.mensaje || 'Mercado Pago no lo aceptó.') + ' No se cobró nada.'],
        envio_incierto: ['ambar', 'alerta', 'No pudimos confirmar el pago', 'No sabemos si ' + n + ' recibió el cobro. <b>No vuelvas a cobrar.</b> Consulta el estado: si el cobro no había llegado, aparecerá ahora en la máquina.'],
        revisar_medio: ['ambar', 'alerta', 'Revisa el medio de pago', cobH(o.mensaje || 'El pago se procesó, pero no se confirmó como tarjeta. No se registró ninguna venta.') + ' Verifícalo en Mercado Pago antes de continuar.']
    }[o.estado] || ['ambar', 'alerta', 'Revisa la máquina', 'El cobro sigue en curso.'];
}
function cobPoner(id, html) { if ($(id).innerHTML !== html) { $(id).innerHTML = html; return true; } return false; }

function cobPintar() {
    if (!cobAbierta()) return;
    var m = cob.medio, o = cob.orden, seg = cobSeguimiento(), pend = cobPendiente(), pagado = cobPagado(),
        quieto = cob.ocupado || cob.revisando, ajena = seg && (!carrito.length || o.uuid === ventaUuidActual) && o.venta,
        t = ajena ? cobTotalVenta(o.venta) : totalCarrito(), activo = document.activeElement;
    $('cobTitulo').textContent = seg ? 'Cobro con ' + (o.medio === 'efectivo' ? 'efectivo' : 'tarjeta') + ' · ' + CAJA_NOMBRE : 'Cobrar';
    $('cobTotal').textContent = clp(t);
    $('cobX').disabled = cob.ocupado;

    // Formas de pago
    var focoM = activo && activo.dataset ? activo.dataset.m : null;
    $('cobMedios').hidden = seg;
    $('cobMedios').className = 'cob-medios ' + ({ 5: 'cinco', 2: 'dos' }[COB_MEDIOS.length] || '');
    if (cobPoner('cobMedios', COB_MEDIOS.map(function (x) {
        var a = x[0] === m;
        return '<button type="button" class="cob-medio" role="radio" data-m="' + x[0] + '" aria-checked="' + a + '" tabindex="' + (a ? 0 : -1) + '"' +
            (quieto || pend || pagado ? ' disabled' : '') + '>' + cobIc(x[0]) + '<span>' + x[1] + '</span></button>';
    }).join('')) && focoM && !seg) { var f = document.querySelector('.cob-medio[data-m=' + focoM + ']'); if (f) f.focus(); }

    // Condición tributaria
    var focoI = activo && activo.dataset ? activo.dataset.iva : null;
    $('cobIva').hidden = !IVA_SELECCIONABLE || seg || (m !== 'efectivo' && m !== 'tarjeta');
    if (cobPoner('cobIva', [['afecta', 'Afecta · IVA 19%'], ['exenta', 'Exenta · IVA 0%']].map(function (x) {
        return '<button type="button" role="radio" data-iva="' + x[0] + '" aria-checked="' + (cob.iva === x[0]) + '"' + (quieto ? ' disabled' : '') + '>' + cobIc(x[0]) + '<span>' + x[1] + '</span></button>';
    }).join('')) && focoI) { var q = document.querySelector('[data-iva=' + focoI + ']'); if (q) q.focus(); }

    // Bloques de cada forma de pago
    $('cobBEfectivo').hidden = seg || m !== 'efectivo';
    $('cobBMixto').hidden = seg || m !== 'mixto';
    $('cobBFiado').hidden = seg || m !== 'credito';
    $('cobPago').disabled = $('cobBusca').disabled = quieto;
    // Mixto: con un cobro en la máquina (pendiente, incierto o aprobado) los
    // montos ya no se tocan. Se liberan solo si terminó sin cobrar.
    $('cobMxE').disabled = $('cobMxT').disabled = quieto || pend || pagado;
    var conMaq = cobMaquinaTarjeta();
    $('cobBMaquina').hidden = seg || cob.revisando || !(
        (m === 'efectivo' && POINT_CASH_ACTIVO && !!cob.maq && !cobHayPredeterminada() && !cob.efe && !cob.ocupado) ||
        (m === 'tarjeta' && conMaq) || (m === 'mixto' && conMaq && !o));
    $('cobBMaquina').style.gridTemplateColumns = m === 'mixto' ? '' : '1fr';
    $('cobEnviarMx').hidden = m !== 'mixto';
    $('cobLblMaq').textContent = m === 'mixto' ? 'Máquina para la tarjeta' : m === 'efectivo' ? 'Máquina donde se registra el efectivo' : 'Máquina';
    if (cob.maq) $('cobMaq').value = cob.maq;
    $('cobMaq').disabled = quieto;
    var maqN = cobH(cobNombreMaq(cob.maq));
    cobPoner('cobEnviarMx', cobIc('tarjeta') + 'Enviar a ' + maqN);
    $('cobEnviarMx').disabled = !num($('cobMxT').value) || quieto;
    cobPintarVuelto(); cobPintarResto();
    if (m === 'credito') cobPintarFiado();

    // Información
    var h = '';
    if (cob.revisando) h = cobFranja('azul', 'gira', 'Revisando el cobro anterior…', 'Un momento, antes de permitir otro.', '', 'gira');
    else if (seg) {
        var e = cobEstado(o), otra = o.recup && carrito.length && o.uuid !== ventaUuidActual;
        h = (otra ? cobFranja('ambar', 'info', 'Quedó un cobro sin terminar por ' + clp(o.monto), 'Es de un intento anterior. Resuélvelo antes de cobrar esta venta.') : '') +
            (pend && !servidorDisponible() ? cobFranja('ambar', 'alerta', 'Sin conexión con Minimark', 'La máquina puede seguir funcionando: mira ahí si el pago fue aprobado.') : '') +
            '<div class="cob-seg c-' + e[0] + '"><div class="cob-seg-ic">' + cobIc(e[1], e[4]) + '</div><h3>' + e[2] + '</h3><p>' + e[3] + '</p><small>' +
            cobH(o.nombre) + ' · N° …' + cobH(cobSerie(o.terminalId)) +
            (IVA_SELECCIONABLE && o.condicion && !cobEsMixta(o) ? ' · ' + (o.condicion === 'exenta' ? 'Exenta, IVA 0%' : 'Afecta, IVA 19%') : '') + '</small></div>';
    } else if (m === 'efectivo' && POINT_CASH_ACTIVO && cob.maq) {
        if (cob.efe === 'enviando') h = cobFranja('azul', 'maquina', 'Registrando el cobro en ' + maqN + '…', '', '', 'pulsa');
        else if (cob.efe === 'ok') h = cobFranja('verde', 'ok', 'Confirmado en ' + maqN, '');
        else if (cob.efe === 'no') h = cobFranja('ambar', 'alerta', 'La máquina no confirmó', 'La venta se registra en efectivo igual.');
        else if (cobHayPredeterminada()) h = cobFranja('', 'maquina', '', 'Al cobrar, el pago se registra en la máquina <b>' + maqN + '</b>.');
    } else if (m === 'tarjeta' && !conMaq) {
        h = cobFranja('', 'tarjeta', '', 'Cobra <b>' + clp(t) + '</b> en la máquina y presiona el botón cuando el pago esté aprobado.');
    } else if (m === 'mixto' && o) {
        var g = cobEstado(o);
        h = cobFranja(g[0], g[1], pagado ? 'Tarjeta aprobada: ' + clp(o.monto) : g[2] + ' · ' + clp(o.monto), pagado ? 'Recibe el efectivo y presiona Cobrar.' : g[3],
            pagado || ['enviando', 'creando', 'cancelando', 'envio_incierto'].indexOf(o.estado) >= 0 ? ''
                : cobFinal(o) ? '<button type="button" class="rp-btn" data-a="reintentar">Volver a intentar</button>'
                : '<button type="button" class="rp-btn cob-cancelar cob-cancelar-corto" data-a="cancelar">Cancelar cobro</button>', g[4]);
    } else if (m === 'mixto' && POINT_ACTIVO && cob.maq && cob.manual) {
        h = cobFranja('', 'tarjeta', '', 'Cobra la parte de la tarjeta en la máquina y presiona el botón cuando esté aprobada.');
    } else if (m === 'transferencia') {
        h = MP_ACTIVO ? cobTransferencia(t) : cobFranja('', 'transferencia', '', 'Confirma con el cliente que la transferencia llegó y presiona el botón.');
    }
    cobPoner('cobInfo', h);
    $('cobInfo').hidden = !h;
    var err = cob.err || (o && o.fallo) || '';
    $('cobErr').hidden = !err;
    $('cobErr').textContent = err;

    // Una sola acción principal a la vista
    var focoPie = $('cobPie').contains(document.activeElement);
    if (cobPoner('cobPie', cobPie(m, o, seg, pend, conMaq)) && focoPie) cobFocoSeguro();
    if (!activo || activo === document.body || activo.disabled || !activo.isConnected) {
        if (!cobConfAbierta() && !focoM && !focoI) cobFocoSeguro();
    }
}
function cobFocoSeguro() { ($('cobPie').querySelector('button:not(:disabled)') || $('cobX')).focus(); }
function cobEsMixta(o) { return !!o.venta && (o.venta.pagos || []).length > 1; }

function cobPie(m, o, seg, pend, conMaq) {
    function ok(color, accion, texto, icono, quieto) {
        return '<button type="button" class="rp-enviar cob-ok ' + color + '" data-a="' + accion + '"' + (quieto ? ' disabled' : '') + '>' +
            (icono ? cobIc(icono, icono === 'gira' ? 'gira' : '') : '') + '<span>' + texto + '</span>' + (quieto ? '' : '<kbd>F2</kbd>') + '</button>';
    }
    function sec(accion, texto, clase) { return '<button type="button" class="rp-btn cob-sec ' + (clase || '') + '" data-a="' + accion + '">' + texto + '</button>'; }
    function enlace(accion, texto) { return '<button type="button" class="cob-enlace" data-a="' + accion + '">' + texto + '</button>'; }
    if (cob.ocupado) return ok('verde', '', 'Registrando la venta…', 'gira', true);
    if (cob.revisando) return ok('', '', 'Revisando el cobro anterior…', 'gira', true);
    // Sin conexión con Minimark no hay cómo preguntar: manda lo que muestra la
    // máquina, y la vendedora lo confirma.
    var consulta = 'Consultar estado del pago', incierto = o && o.estado === 'envio_incierto';
    var aCiegas = o && pend && !servidorDisponible() ? sec('dice_pagado', 'La máquina muestra el pago aprobado') + (o.ordenId && !incierto ? sec('consultar', consulta) : '') : '';
    if (incierto) return ok('', 'comprobar', consulta) + aCiegas;
    if (seg) {
        if (o.estado === 'aprobada') {
            if (!o.venta) return sec('visto', 'Entendido');
            if (o.fallo) return ok('verde', 'registrar', 'Reintentar registro');
            return o.recup ? ok('verde', 'registrar', 'Registrar la venta') : '';
        }
        if (o.estado === 'revisar_medio') return sec('reintentar', 'Volver a intentar');   // pudo pagar con otro medio: sin F2 ni color
        if (cobFinal(o)) return ok('', 'reintentar', o.recup ? 'Continuar' : 'Volver a intentar');
        if (aCiegas) return aCiegas;
        if (o.estado === 'enviando' || o.estado === 'creando') return '';
        return (o.recup && o.estado !== 'cancelando' ? '<button type="button" class="rp-enviar cob-ok" data-a="consultar"><span>' + consulta + '</span><kbd>F2</kbd></button>' : '') +
            '<button type="button" class="rp-btn cob-cancelar" data-a="cancelar"' + (o.estado === 'cancelando' ? ' disabled' : '') + '>' + (o.recup ? 'Cancelar cobro anterior' : 'Cancelar cobro') + '</button>';
    }
    if (m === 'tarjeta' && conMaq) return ok('', 'enviar', 'Enviar a ' + cobH(cobNombreMaq(cob.maq)), 'tarjeta') + enlace('manual', 'Cobrar manualmente');
    if (m === 'mixto' && pend) return ok('verde', '', 'Esperando la tarjeta…', '', true) + aCiegas;
    var textos = { efectivo: 'Cobrar en efectivo', tarjeta: 'Cobrar con tarjeta', transferencia: 'Cobrar con transferencia', credito: 'Cobrar como fiado', mixto: 'Cobrar pago mixto' };
    var puede = (m === 'tarjeta' || m === 'mixto') && POINT_ACTIVO && cob.maq && !cobPagado();
    return ok('verde', 'cobrar', textos[m]) + (!puede ? '' : cob.manual ? enlace('usarmaq', 'Volver a usar la máquina') : m === 'mixto' ? enlace('manual', 'Cobrar manualmente') : '');
}

function cobTransferencia(t) {
    var v = cob.verif;
    function b(tx, dis) { return '<button type="button" class="rp-btn cob-verificar" data-a="verificar"' + (dis || cob.ocupado ? ' disabled' : '') + '>' + cobIc(v ? 'gira' : 'buscar', dis ? 'gira' : '') + tx + '</button>'; }
    var nota = '<p class="cob-nota">Verificar es opcional y no registra la venta. La venta se registra con el botón verde.</p>';
    if (!v) return cobFranja('', 'transferencia', '¿Ya llegó el dinero?', 'Se busca ' + clp(t) + ' en Mercado Pago.', b('Verificar transferencia')) + nota;
    if (v.e === 'buscando') return cobFranja('azul', 'transferencia', 'Buscando la transferencia…', 'Puede tardar unos segundos.', b('Verificando…', true)) + nota;
    if (v.e === 'verificada') return cobFranja('verde', 'ok', 'Transferencia verificada', clp(v.monto) + ' recibidos a las ' + cobH(v.hora) + '. Ya puedes registrar la venta.');
    if (v.e === 'ambiguo') return cobFranja('ambar', 'alerta', 'Hay ' + v.candidatos.length + ' transferencias de ' + clp(v.monto), 'Elige la hora que aparece en el comprobante del cliente.') +
        '<div class="cob-horas">' + v.candidatos.map(function (c, i) { return '<button type="button" class="rp-btn" data-hora="' + i + '">' + cobIc('reloj') + cobH(c.hora) + '</button>'; }).join('') + '</div>';
    if (v.e === 'no_encontrada') return cobFranja('ambar', 'reloj', 'Todavía no aparece', cobH(v.mensaje || 'Si el cliente ya transfirió, espera unos segundos.'), b('Reintentar')) + nota;
    return cobFranja('rojo', 'no', 'No se pudo verificar', cobH(v.mensaje || 'Puedes confirmar el pago con el cliente y cobrar.'), b('Reintentar')) + nota;
}
function cobPintarVuelto() {
    var t = totalCarrito(), p = num($('cobPago').value), d = Math.round((p || 0) - t), f = p !== null && d < 0;
    $('cobCajaCambio').classList.toggle('cob-falta', f);
    $('cobLblCambio').textContent = f ? 'Falta' : 'Su cambio';
    $('cobCambio').textContent = clp(p === null ? 0 : Math.abs(d));
}
function cobPintarResto() {
    var total = Math.round(totalCarrito()), e = num($('cobMxE').value) || 0, t = num($('cobMxT').value) || 0, r = total - e - t, k = Math.max(total, e + t, 1), el = $('cobResto');
    $('cobBaE').style.width = e / k * 100 + '%';
    $('cobBaT').style.width = t / k * 100 + '%';
    el.className = 'cob-resto ' + (r === 0 ? 'c-verde' : r > 0 ? 'c-ambar' : 'c-rojo');
    cobPoner('cobResto', r === 0 ? cobIc('ok') + 'Completo: suma ' + clp(total) : r > 0 ? cobIc('info') + 'Faltan ' + clp(r) + ' por completar' : cobIc('alerta') + 'Te pasaste por ' + clp(-r));
}
function cobPintarFiado() {
    var c = cob.cliente, t = totalCarrito();
    $('cobBuscador').hidden = $('cobClientes').hidden = !!c;
    $('cobElegido').hidden = !c;
    if (c) {
        var ini = String(c.nombre).trim().split(/\s+/).slice(0, 2).map(function (x) { return x.charAt(0).toUpperCase(); }).join('');
        cobPoner('cobElegido', '<div class="cob-cliente-cab"><span class="cob-ini">' + cobH(ini) + '</span><strong>' + cobH(c.nombre) + '</strong><button type="button" class="rp-btn" data-a="otro"' + (cob.ocupado ? ' disabled' : '') + '>Cambiar</button></div><dl><div><dt>Deuda actual</dt><dd>' +
            clp(c.saldo) + '</dd></div><div><dt>Esta venta</dt><dd>' + clp(t) + '</dd></div><div><dt>Quedará debiendo</dt><dd>' + clp(Number(c.saldo || 0) + t) + '</dd></div></dl>');
        return;
    }
    var l = cobHallados();
    cob.sel = Math.min(cob.sel, Math.max(0, l.length - 1));
    cobPoner('cobClientes', l.map(function (x, i) {
        var debe = Number(x.saldo) > 0;
        return '<button type="button" tabindex="-1" data-cli="' + Number(x.id) + '" class="' + (i === cob.sel ? 'sel' : '') + '"><b>' + cobH(x.nombre) + '</b><span class="' + (debe ? 'debe' : '') + '">' + (debe ? 'Debe ' + clp(x.saldo) : 'Sin deuda') + '</span></button>';
    }).join('') || '<p>' + (clientes === null ? (cob.err ? 'No se pudo cargar la lista.' : 'Cargando clientes…') : clientes.length ? 'No hay clientes con ese nombre.' : 'Este negocio todavía no tiene clientes de fiado.') + '</p>');
}

// ---------- Armar la venta ----------
/** La venta tal como la recibe el servidor. Quién, dónde y cuándo se guardan
 *  siempre: si sube mucho después, nunca se le asigna a otra persona. */
function cobArmarVenta(pagos, pago, cliente) {
    return { uuid: ventaUuidActual, items: lineasParaServidor(), pagos: pagos, pago_con: pago, cliente_id: cliente,
             instalacion_id: INSTALACION_ID, negocio_id: NEGOCIO_ID, usuario_id: USUARIO_ID, caja_sesion_id: SESION_ID,
             // Con la hora del servidor: el reloj del PC puede estar corrido.
             creado_en: new Date(Date.now() + desfaseReloj).toISOString() };
}
function cobError(msg, campo) {
    cob.err = msg;
    cobPintar();
    if (campo) $(campo).focus();
    return null;
}
/** Revisa lo que hay en pantalla y devuelve la venta, o null con el aviso puesto. */
function cobRevisar() {
    var t = totalCarrito(), m = cob.medio, pago = null, cliente = null, pagos;
    cob.err = '';
    if (m === 'mixto') {
        var e = num($('cobMxE').value) || 0, tj = num($('cobMxT').value) || 0, resto = Math.round(t - e - tj);
        if (!e && !tj) return cobError('Escribe cuánto paga con cada medio.', 'cobMxE');
        if (resto > 0) return cobError('Faltan ' + clp(resto) + ' por cubrir.');
        if (resto < 0) return cobError('Los pagos superan el total en ' + clp(-resto) + '.');
        pagos = [];
        if (e > 0) { pagos.push({ medio: 'efectivo', monto: e }); pago = e; }
        if (tj > 0) pagos.push({ medio: 'tarjeta', monto: tj });
    } else {
        pagos = [{ medio: m, monto: t }];
        if (m === 'efectivo') {
            pago = num($('cobPago').value);
            if (pago !== null && pago + 1 < t) return cobError('El monto recibido es menor que el total.', 'cobPago');
        }
        if (m === 'credito') {
            if (!cob.cliente) return cobError('Elige a quién se le fía.', 'cobBusca');
            cliente = cob.cliente.id;
        }
        if (m === 'transferencia' && cob.verif && cob.verif.e === 'verificada') {
            // La reserva del servidor vence a los 15 minutos: se avisa con margen.
            if ((Date.now() - cob.verif.en) / 60000 > 13) toast('Pasó mucho rato desde que se verificó: la transferencia se registrará sin verificar automáticamente.', true);
            else if (Math.round(cob.verif.monto) === Math.round(t)) pagos[0].reserva_token = cob.verif.token;
        }
        if (IVA_SELECCIONABLE) pagos[0].condicion_tributaria = cob.iva;
    }
    return cobArmarVenta(pagos, pago, cliente);
}

// ---------- La acción principal ----------
function cobCobrar() {
    if (cob.ocupado || cob.revisando || !carrito.length) return;
    if (cobPendiente()) return cobError('Hay un cobro con tarjeta pendiente: espera el resultado o cancélalo.');
    if (cobPagado()) return cobRegistrarPagado();
    var venta = cobRevisar();
    if (!venta) return;
    // Con una máquina disponible, la tarjeta se cobra en ella: registrar sin
    // enviarla exige elegir «Cobrar manualmente».
    if (cobMaquinaTarjeta() && venta.pagos.some(function (p) { return p.medio === 'tarjeta'; })) return cobEnviar(venta);
    if (cob.medio === 'efectivo' && POINT_CASH_ACTIVO && servidorDisponible()) return cobEfectivoEnMaquina(venta);
    cobRegistrar(venta, {});
}

// ---------- Cobro en la máquina ----------
function cobEnviar(venta) {
    if (cob.orden && !cobFinal(cob.orden) || cobPagado()) return;
    venta = venta || cobRevisar();
    if (!venta) return;
    var tj = venta.pagos.filter(function (p) { return p.medio === 'tarjeta'; })[0];
    if (!tj) return cobError('Escribe cuánto se paga con tarjeta.', 'cobMxT');
    if (!servidorDisponible()) return cobError('Sin conexión no se puede enviar a la máquina desde aquí. Usa «Cobrar manualmente».');
    var o = cob.orden = { ordenId: null, intento: uuid4(), monto: Math.round(tj.monto), medio: 'tarjeta', terminalId: cob.maq, nombre: cobNombreMaq(cob.maq),
        condicion: tj.condicion_tributaria || 'afecta', estado: 'enviando', mensaje: null, uuid: venta.uuid, venta: venta, recup: false, fallo: '', enCola: false };
    cobPintar();
    // Primero se anota en este equipo y recién después sale hacia la máquina.
    cobAnotar(o).then(function () { cobMandar(o, false); });
}
function cobMandar(o, reenviar) {
    api('punto_enviar_cobro', { intento_id: o.intento, terminal_id: o.terminalId, monto: o.monto, medio_pago: o.medio,
        condicion_tributaria: o.condicion, venta: o.venta, reenviar: reenviar }).then(function (j) {
        if (cob.orden !== o) {
            // Se cerró la ventana mientras se enviaba y se había pedido cancelar.
            if (o.cancelarAlLlegar && j.orden_id && j.intento_id === o.intento) api('punto_cancelar', { orden_id: j.orden_id }).catch(function () {});
            return;
        }
        if (j.ya_pagado || j.estado === 'conflicto_pendiente') {
            if (j.estado === 'conflicto_pendiente') j.estado = j.estado_orden;
            return cobRecuperar(j, true);
        }
        o.ordenId = j.orden_id || o.ordenId;
        cobAplicar(o, j.estado, j.mensaje);
        if (reenviar && o.estado === 'envio_incierto') { cob.err = j.mensaje || ''; cobPintar(); }
    }).catch(function (e) {
        if (cob.orden !== o) return;
        var usado = e.datos && e.datos.uuid_usado;
        if (P.sinRespuesta(e) || e.tipo === 'servidor' || e.tipo === 'cancelado' || (reenviar && !usado)) {
            cobAplicar(o, 'envio_incierto');
            if (reenviar) { cob.err = 'Todavía no hay respuesta. No vuelvas a cobrar: consulta de nuevo en un momento.'; cobPintar(); }
            return;
        }
        // Minimark entendió y dijo que no: a la máquina no se envió nada.
        cob.orden = null;
        cobOlvidar();
        cobUuidUsado(e);
        cobError(e.message);
    });
}
/** El ticket ya se había cobrado (ej. abierto en dos pestañas): pasa a ser otra
 *  venta solo si la vendedora, después de leer el aviso, vuelve a cobrar. */
function cobUuidUsado(e) {
    if (!(e.datos && e.datos.uuid_usado)) return;
    ventaUuidActual = uuid4();
    guardarCarrito();
}
function cobAplicar(o, estado, mensaje) {
    if (cob.orden !== o || o.fallo) return;
    var antes = o.estado;
    o.estado = estado || o.estado;
    o.mensaje = mensaje || null;
    if (o.estado !== antes && !(o.estado === 'cancelando')) cob.err = '';
    if (o.estado !== antes && cobConfAbierta() && (cobFinal(o) || o.estado === 'envio_incierto')) cobConfCerrar();
    if (o.estado === 'aprobada') {
        clearInterval(cobReloj);
        if (antes !== 'aprobada') { cobAnotar(o); if (mensaje) toast(mensaje, true); }
        o.aprobadaEn = Date.now();
        cobPintar();
        // Tarjeta sola: el cliente ya pagó todo, se registra al instante.
        if (o.venta && o.medio === 'tarjeta' && !cobEsMixta(o)) cobRegistrarPagado();
        return;
    }
    if (cobFinal(o)) {
        clearInterval(cobReloj);
        cobOlvidar();
    } else if (o.estado === 'envio_incierto') {
        clearInterval(cobReloj);
        // La primera consulta se hace sola. Al recuperar un cobro de antes no: el
        // cliente puede haberse ido y no debe aparecerle un cobro a otro.
        if (!o.recup && !o.consultado) {
            o.consultado = true;
            setTimeout(function () { if (cob.orden === o && o.estado === 'envio_incierto') cobComprobar(); }, 3000);
        }
    } else {
        if (antes !== o.estado || !cobMarca || cobMarca.ordenId !== o.ordenId) cobAnotar(o);
        cobSondear(o);
    }
    cobPintar();
}
function cobSondear(o) {
    clearInterval(cobReloj);
    if (!o.ordenId) return;
    var preguntando = false;
    cobReloj = setInterval(function () {
        if (cob.orden !== o) return clearInterval(cobReloj);
        if (preguntando) return;
        preguntando = true;
        cobPreguntar(o).then(function () { preguntando = false; });
    }, 3000);
}
/** Pregunta cómo va. Una falla de red no cambia nada: se sigue sin saber. */
function cobPreguntar(o) {
    return api('punto_estado', { orden_id: o.ordenId }).then(function (j) { cobAplicar(o, j.estado, j.mensaje); return true; },
        function () { if (cob.orden === o) cobPintar(); return false; });
}
function cobCancelar() {
    var o = cob.orden;
    if (!o || cobFinal(o)) return;
    if (!o.ordenId) { o.cancelarAlLlegar = true; return; }
    o.estado = 'cancelando';
    cobPintar();
    api('punto_cancelar', { orden_id: o.ordenId }).then(function (j) { cobAplicar(o, j.estado); }).catch(function (e) {
        if (cob.orden !== o) return;
        // No se pudo cancelar: puede que el cliente alcanzara a pagar.
        o.estado = 'esperando';
        cob.err = e.message;
        cobPreguntar(o).then(function () { if (cob.orden === o && !cobFinal(o)) { cob.err = e.message; cobSondear(o); cobPintar(); } });
    });
}
/** Aclara un envío sin respuesta. Repite el MISMO intento: si la máquina ya lo
 *  tenía, Mercado Pago devuelve ese mismo cobro en vez de crear otro. */
function cobComprobar() {
    var o = cob.orden;
    cob.err = '';
    o.estado = 'enviando';
    cobPintar();
    cobMandar(o, true);
}
/** Sin conexión con Minimark, pero la máquina (que tiene su propia red) aprobó. */
function cobDicePagado() {
    var o = cob.orden;
    cobConfirmar({ titulo: '¿El pago está aprobado?', texto: 'Confírmalo mirando la máquina. La venta se guarda en este equipo y sube sola al volver la conexión.', no: 'Volver a revisar', si: 'Sí, está aprobado' }, function () {
        if (cob.orden !== o || !o.venta) return;
        clearInterval(cobReloj);
        o.estado = 'aprobada';
        cobRegistrarPagado();
    });
}

// ---------- Efectivo que además se registra en la máquina ----------
// El dinero ya está en la caja: pase lo que pase con la máquina, la venta se
// registra. Se le da un momento para confirmar y se sigue.
function cobEfectivoEnMaquina(venta) {
    var t = Math.round(venta.pagos[0].monto), previo = cobEfectivoPrevio;
    cob.ocupado = true; cob.err = '';
    function terminar(ordenId, ok) {
        cobEfectivoPrevio = { uuid: venta.uuid, monto: t, iva: cob.iva, ordenId: ordenId, ok: ok };
        if (ordenId) venta.pagos[0].orden_id = ordenId;
        cob.efe = ok ? 'ok' : 'no';
        cobPintar();
        cobRegistrar(venta, { avisoMaquina: !ok });
    }
    // Ya se envió por ESTA venta y lo que falló fue registrarla: no se repite.
    if (previo && previo.uuid === venta.uuid && previo.monto === t && previo.iva === cob.iva) return terminar(previo.ordenId, previo.ok);
    if (!cob.maq) return terminar(null, false);
    cob.efe = 'enviando';
    cobPintar();
    var hasta = Date.now() + 10000;
    api('punto_enviar_cobro', { intento_id: uuid4(), terminal_id: cob.maq, monto: t, medio_pago: 'efectivo', condicion_tributaria: cob.iva, venta: venta }).then(function seguir(j) {
        // Esta misma venta ya está pagada (o pagándose) con tarjeta: no se cobra en efectivo.
        if (j.medio === 'tarjeta' && (j.ya_pagado || (j.estado === 'conflicto_pendiente' && j.venta_uuid === venta.uuid))) {
            cob.ocupado = false; cob.efe = null;
            if (j.estado === 'conflicto_pendiente') j.estado = j.estado_orden;
            return cobRecuperar(j, true);
        }
        if (j.estado === 'conflicto_pendiente') return terminar(null, false);
        var id = j.orden_id || null;
        if (j.estado === 'aprobada') { if (j.mensaje) toast(j.mensaje, true); return terminar(id, true); }
        if (!id || COB_FINALES.indexOf(j.estado) >= 0 || j.estado === 'envio_incierto' || Date.now() > hasta) return terminar(id, false);
        setTimeout(function () {
            api('punto_estado', { orden_id: id }).then(function (k) { seguir({ orden_id: id, estado: k.estado, mensaje: k.mensaje }); }, function () { terminar(id, false); });
        }, 2000);
    }, function (e) {
        if (e.datos && e.datos.uuid_usado) {
            // Ya estaba registrada: el servidor responde con esa misma venta.
            cob.efe = null;
            return cobRegistrar(venta, {});
        }
        terminar(null, false);
    });
}

// ---------- Registrar la venta ----------
/** El cliente ya pagó en la máquina: se registra SU venta. Antes de llamar al
 *  servidor queda en la cola de este equipo, así que no se puede perder. */
function cobRegistrarPagado() {
    var o = cob.orden;
    if (cob.ocupado || !o || !o.venta) return;
    var venta = JSON.parse(JSON.stringify(o.venta)), reintento = !!o.fallo;
    venta.pagos.forEach(function (p) { if (p.medio === o.medio && o.ordenId) p.orden_id = o.ordenId; });
    cob.ocupado = true; cob.err = '';
    cobPintar();
    P.guardar({ uuid: venta.uuid, payload: venta, creado: venta.creado_en }).then(function () { o.enCola = true; }, function () {}).then(function () {
        // Antes de reintentar se pregunta: pudo registrarse y perderse la respuesta.
        if (!reintento || !servidorDisponible()) return null;
        return api('venta_estado', { uuid: venta.uuid }).catch(function () { return null; });
    }).then(function (e) {
        if (e && e.registrada) return cobExito(venta, { venta: { folio: e.folio, total: e.total, pago_con: venta.pago_con, vuelto: vueltoDe(venta), fiado: 0 } }, { orden: o });
        if (e && e.revision) return cobExito(venta, { revision: true }, { orden: o });
        cob.ocupado = false;
        cobRegistrar(venta, { orden: o, diferida: reintento });
    });
}
function cobRegistrar(venta, ctx) {
    cob.ocupado = true;
    cobPintar();
    // Sin conexión: se guarda en este equipo y el cliente se va. Sube sola.
    if (!servidorDisponible()) return cobEnCola(venta, ctx);
    api('cobrar', ctx.diferida ? Object.assign({}, venta, { diferida: true }) : venta).then(function (j) { cobExito(venta, j, ctx); }, function (e) {
        var o = ctx.orden;
        if (o) {
            // Sin internet de verdad: ya quedó en la cola, se termina como
            // cualquier venta sin conexión. Si Minimark contesta pero no la
            // registra, se muestra que el cliente ya pagó y se reintenta.
            if (!P.sinRespuesta(e)) return cobRegistroPendiente(o, e.message);
            return comprobarServidor().then(function (vive) {
                if (vive || !o.enCola) return cobRegistroPendiente(o, e.message);
                cobEnCola(venta, ctx);
            });
        }
        // No llegó, o llegó y se perdió la respuesta: va a la cola con SU MISMO
        // uuid, así que nunca se registra ni se descuenta dos veces.
        if (P.sinRespuesta(e) || e.tipo === 'servidor') return cobEnCola(venta, ctx);
        cob.ocupado = false;
        if (e.datos && e.datos.ya_pagado) return cobRecuperar(e.datos.ya_pagado, true);
        cobUuidUsado(e);
        cob.efe = null;
        cob.err = e.message;
        pintarEstado('Error al registrar la venta.', 'error');
        cobPintar();
    });
}
function cobRegistroPendiente(o, motivo) {
    cob.ocupado = false;
    o.fallo = motivo || 'No se pudo registrar la venta.';
    pintarEstado('Pago aprobado: falta registrar la venta.', 'error');
    cobPintar();
}
function cobExito(venta, j, ctx) {
    var t = cobTotalVenta(venta);
    if (ctx.orden) P.borrar(venta.uuid).catch(function () {}).then(contarPendientes);
    if (venta.cliente_id) clientes = null;          // su deuda cambió: se vuelve a pedir
    if (j.revision) {
        // Llegó, pero no se pudo poner en este turno: la ve un administrador.
        contarRevision();
        mostrarUltimaVenta('Última venta (en revisión):', t, venta.pago_con, vueltoDe(venta));
        cobQuitarDelCarrito(venta);
        pintarEstado('Venta guardada para revisión de un administrador.', 'warn');
        return cobTerminar(ctx);
    }
    var v = j.venta;
    mostrarUltimaVenta('Última venta · N° ' + v.folio + ':', v.total, v.pago_con, v.vuelto || 0);
    cobQuitarDelCarrito(venta);
    toast('Venta N° ' + v.folio + ' cobrada' + (v.vuelto > 0 ? ' · Cambio ' + clp(v.vuelto) : '') + (v.fiado > 0 ? ' · Fiado ' + clp(v.fiado) : ''));
    pintarEstado('Venta N° ' + v.folio + ' registrada correctamente.', 'ok');
    if (ctx.avisoMaquina) toast('No se pudo confirmar el cobro en la máquina: la venta quedó registrada en efectivo. Revisa la operación pendiente cuando puedas.', true);
    cobTerminar(ctx);
}
function cobEnCola(venta, ctx) {
    return P.guardar({ uuid: venta.uuid, payload: venta, creado: venta.creado_en }).then(function () {
        var vuelto = vueltoDe(venta);
        mostrarUltimaVenta('Última venta (sin subir):', cobTotalVenta(venta), venta.pago_con, vuelto);
        cobQuitarDelCarrito(venta);
        contarPendientes();
        toast('Venta cobrada' + (vuelto > 0 ? ' · Cambio ' + clp(vuelto) : '') + ' · guardada en este equipo.');
        pintarEstado('Venta guardada en este equipo: se subirá sola.', 'ok');
        cobTerminar(ctx);
    }).catch(function () {
        if (ctx.orden) return cobRegistroPendiente(ctx.orden, 'No se pudo guardar la venta en este equipo.');
        cob.ocupado = false; cob.efe = null;
        cob.err = 'No se pudo guardar la venta en este equipo. Anótala en papel.';
        pintarEstado('Error al registrar la venta.', 'error');
        cobPintar();
    });
}
/** Cierra sola. El «Pago aprobado» se alcanza a ver un instante. */
function cobTerminar(ctx) {
    var o = ctx.orden, espera = o && o.aprobadaEn ? Math.max(0, 1100 - (Date.now() - o.aprobadaEn)) : 0;
    cobOlvidar();
    cobEfectivoPrevio = null;
    // Se recuperó una venta anterior y hay otra en el carrito: se sigue con ella.
    var seguir = o && o.recup && carrito.length;
    setTimeout(function () { if (seguir && cobAbierta()) cobMostrar(); else cobCerrar(); }, espera);
}
/** Saca del carrito lo que ya se pagó. Si entretanto se agregó algo, eso queda
 *  como una venta nueva; si el carrito es de otra venta, no se toca. */
function cobQuitarDelCarrito(venta) {
    if (!carrito.length || venta.uuid !== ventaUuidActual) return;
    var resto = carrito.map(function (l) { return Object.assign({}, l); });
    venta.items.forEach(function (it) {
        var falta = Number(it.cantidad);
        resto.forEach(function (l) {
            if (falta <= 0 || (l.producto_id || null) !== it.producto_id || l.nombre !== it.nombre || Number(l.precio_unitario) !== Number(it.precio_unitario)) return;
            var q = Math.min(falta, l.cantidad);
            l.cantidad = Math.round((l.cantidad - q) * 1000) / 1000;
            falta = Math.round((falta - q) * 1000) / 1000;
        });
    });
    resto = resto.filter(function (l) { return l.cantidad > 0; });
    volverAlBlanco();                 // el siguiente cliente parte con un ticket nuevo
    vaciar();
    if (!resto.length) return;
    carrito = resto;
    sel = carrito.length - 1;
    ventaUuidActual = uuid4();
    pintarCarrito();
    toast('Quedan en el carrito los productos agregados después del pago.');
}
function vueltoDe(venta) {
    var ef = cobEfectivoDe(venta);
    return ef > 0 && venta.pago_con > ef ? venta.pago_con - ef : 0;
}
function mostrarUltimaVenta(titulo, total, pago, vuelto) {
    $('uTotal').textContent = clp(total);
    $('uPago').textContent = clp(pago || 0);
    $('uVuelto').textContent = clp(vuelto);
    $('uTitulo').textContent = titulo;
}

// ---------- Recuperar un cobro anterior ----------
/** Pregunta si esta caja tiene un cobro sin resolver y lo muestra. Se resuelve
 *  con true si había uno. */
function cobConsultar() {
    var marca = cobMarca;
    return api('punto_pendiente', {}).then(function (j) {
        var p = j.pendiente;
        if (p && (p.estado === 'revisar_medio' || (p.estado === 'aprobada' && !p.venta)) && cobVistos.indexOf(p.orden_id) >= 0) p = null;
        if (!p) {
            if (cobMarca !== marca || !marca) return false;
            cobOlvidar();
            // ¿Se alcanzó a registrar justo antes de cerrarse? Entonces ese
            // ticket ya está pagado: no se vuelve a ofrecer.
            return api('venta_estado', { uuid: marca.uuid }).then(function (e) {
                if ((e.registrada || e.revision) && marca.venta && marca.uuid === ventaUuidActual) {
                    cobQuitarDelCarrito(marca.venta);
                    toast(e.registrada ? 'Esa venta ya había quedado registrada: N° ' + e.folio + '.' : 'Esa venta ya había quedado guardada para revisión.');
                }
                return false;
            }, function () { return false; });
        }
        // Su venta ya está en la cola de este equipo: sube sola, no hay nada que pedir.
        return P.leer().catch(function () { return []; }).then(function (cola) {
            if (p.venta_uuid && cola.some(function (v) { return v.uuid === p.venta_uuid; })) { sincronizarCola(); return false; }
            return cobRecuperar(p, false);
        });
    }, function () {
        // Sin respuesta: manda lo anotado en este equipo.
        if (!marca) return false;
        return cobRecuperar({ estado: marca.ordenId && marca.estado !== 'enviando' ? marca.estado : 'envio_incierto', orden_id: marca.ordenId, intento_id: marca.intento, monto: marca.monto,
            medio: marca.medio, terminal_id: marca.terminalId, terminal_nombre: marca.nombre, condicion_tributaria: marca.condicion,
            venta_uuid: marca.uuid, venta: marca.venta }, false);
    });
}
/** Pone en pantalla un cobro que no nació en esta ventana. `forzar`: aunque ya
 *  hubiera algo a medias (lo acaba de informar el servidor). */
function cobRecuperar(p, forzar) {
    if (!cob || !cobAbierta()) {
        if (modalActivo) return false;              // no se interrumpe otra ventana: aparece al presionar Cobrar
        cobMostrar();
    }
    if (!forzar && (cob.ocupado || cob.orden)) return false;
    clearInterval(cobReloj);
    var o = { ordenId: p.orden_id, intento: p.intento_id, monto: Number(p.monto), medio: p.medio || 'tarjeta', terminalId: p.terminal_id, nombre: p.terminal_nombre || cobNombreMaq(p.terminal_id),
        condicion: p.condicion_tributaria, estado: 'enviando', mensaje: p.mensaje, uuid: p.venta_uuid, venta: p.venta || null, recup: true, fallo: '', enCola: false };
    // Cobros de antes de guardar la venta: solo se asocian si el monto calza justo.
    if (!o.venta && !o.uuid && o.medio === 'tarjeta' && carrito.length && Math.round(totalCarrito()) === Math.round(o.monto)) {
        o.venta = cobArmarVenta([{ medio: 'tarjeta', monto: totalCarrito() }], null, null);
        o.uuid = o.venta.uuid;
    }
    cob.orden = o; cob.err = ''; cob.revisando = false; cob.efe = null;
    if (o.uuid) cobAnotar(o);
    cobAplicar(o, p.estado, p.mensaje);
    return true;
}
/** Al abrir el POS: si quedó un cobro a medias, aparece solo. */
function cobAlCargar() {
    cobNuevo();
    return Promise.all([leerMeta(CLAVE_COBRO), leerMeta(CLAVE_COBROS_VISTOS), P.leer().catch(function () { return []; })]).then(function (r) {
        cobVistos = Array.isArray(r[1]) ? r[1] : [];
        if (r[0]) {
            cobMarca = r[0];
            // De otro turno, o su venta ya está en la cola: no hay nada que aclarar aquí.
            if (r[0].sesion !== SESION_ID || r[2].some(function (v) { return v.uuid === r[0].uuid; })) cobOlvidar();
        }
        if (cobMarca || ((POINT_ACTIVO || POINT_CASH_ACTIVO) && servidorDisponible())) return cobConsultar();
    });
}

// ---------- Verificar una transferencia ----------
function cobVerificar() {
    if (!MP_ACTIVO || cob.medio !== 'transferencia' || cob.ocupado) return;
    var monto = totalCarrito(), v = cob.verif = { e: 'buscando' }, c = cob;
    cob.err = '';
    cobPintar();
    function poner(n) { if (cob === c && cob.verif === v) { cob.verif = n; cobPintar(); } }
    api('verificar_transferencia', { monto: monto }).then(function (j) {
        if (j.estado === 'verificada') poner({ e: 'verificada', token: j.reserva_token, monto: monto, hora: j.hora, en: Date.now() });
        else if (j.estado === 'ambiguo') poner({ e: 'ambiguo', candidatos: j.candidatos, monto: monto });
        else if (j.estado === 'no_encontrada' || j.estado === 'ocupada') poner({ e: 'no_encontrada', mensaje: j.mensaje });
        else poner({ e: 'error', mensaje: j.mensaje });
    }).catch(function () { poner({ e: 'error' }); });
}

// ---------- Botones ----------
var COB_ACCIONES = {
    cobrar: cobCobrar,
    enviar: function () { cobEnviar(); },
    registrar: cobRegistrarPagado,
    comprobar: cobComprobar,
    dice_pagado: cobDicePagado,
    verificar: cobVerificar,
    cancelar: function () { if (cobPendiente()) cobConfirmar(null, cobCancelar); },
    consultar: function () {
        var o = cob.orden, antes = o.estado;
        cobPreguntar(o).then(function (ok) {
            if (cob.orden === o && o.estado === antes) toast(ok ? 'Sigue pendiente en la máquina.' : 'No se pudo consultar. Intenta de nuevo.', !ok);
        });
    },
    reintentar: function () {
        var o = cob.orden;
        if (!cobFinal(o) || o.estado === 'aprobada') return;
        cob.orden = null; cob.err = '';
        if (o.estado === 'revisar_medio') { cobMarcarVisto(o); cob.manual = true; }
        if (!carrito.length) return cobCerrar();
        if (o.recup) return cobElegir(cob.medio);
        cobPintar();
    },
    visto: function () { cobMarcarVisto(cob.orden); cob.orden = null; cobOlvidar(); if (!carrito.length) return cobCerrar(); cobElegir(cob.medio); },
    manual: function () { if (!cob.orden || (cobFinal(cob.orden) && !cobPagado())) { cob.orden = null; cob.manual = true; cob.err = ''; cobPintar(); } },
    usarmaq: function () { if (!cob.orden) { cob.manual = false; cob.err = ''; cobPintar(); } },
    otro: function () { cob.cliente = null; cobPintar(); $('cobBusca').focus(); }
};
$('modalCobrar').addEventListener('click', function (ev) {
    var b = ev.target.closest('button');
    if (!b || b.disabled) return;
    var d = b.dataset;
    if (b.id === 'cobX') return cobPedirCierre();
    if (cob.ocupado || cob.revisando) return;
    if (b.id === 'cobEnviarMx') cobEnviar();
    else if (d.m) cobElegir(d.m);
    else if (d.iva) { cob.iva = d.iva; cobPintar(); }
    else if (d.cli) cobElegirCliente((clientes || []).filter(function (c) { return String(c.id) === d.cli; })[0]);
    else if (d.hora) {
        var c = cob.verif.candidatos[+d.hora];
        cob.verif = { e: 'verificada', token: c.reserva_token, monto: cob.verif.monto, hora: c.hora, en: Date.now() };
        cobPintar();
        cobFocoSeguro();
    } else if (COB_ACCIONES[d.a]) COB_ACCIONES[d.a]();
});
$('cobConfNo').addEventListener('click', function () { cobConfCerrar(); });
$('cobConfFondo').addEventListener('click', function () { cobConfCerrar(); });
$('cobConfSi').addEventListener('click', function () { var f = cobAlConfirmar; cobConfCerrar(); if (f) f(); });
POINT_TERMINALES.forEach(function (t) { $('cobMaq').add(new Option(t.nombre, t.terminal_id)); });
$('cobMaq').addEventListener('change', function () { if (!cob.orden) cob.maq = this.value; cobPintar(); });
function cobCampo(id, otro) {
    $(id).addEventListener('input', function () {
        formatearCampoMonto(this);
        if (this.value.length > 11) this.value = this.value.slice(0, 11), formatearCampoMonto(this);
        cob.err = '';
        // En el mixto, el otro campo se completa solo con lo que falta.
        if (otro) { var v = num(this.value); $(otro).value = v === null ? '' : formatoMiles(String(Math.max(0, Math.round(totalCarrito() - v)))); }
        cobPintar();
    });
}
cobCampo('cobPago'); cobCampo('cobMxE', 'cobMxT'); cobCampo('cobMxT', 'cobMxE');
$('cobBusca').addEventListener('input', function () { cob.sel = 0; cob.err = ''; cobPintar(); });
$('btnCobrar').addEventListener('click', function () { cerrarScanner(); abrirCobrar(); });

/** Teclado de la ventana: lo llama el manejador general del POS. */
function cobTecla(e) {
    var a = document.activeElement, conf = cobConfAbierta();
    if (e.key === 'Escape') { e.preventDefault(); if (conf) cobConfCerrar(); else cobAvisaX(); return; }
    if (e.key === 'Tab') {
        var zona = conf ? $('cobConf') : $('modalCobrar'), l = Array.prototype.filter.call(zona.querySelectorAll('button,input,select'), function (b) { return !b.disabled && b.tabIndex >= 0 && b.offsetParent; });
        var p = l[0], u = l[l.length - 1];
        if (p && (l.indexOf(a) < 0 || (e.shiftKey && a === p) || (!e.shiftKey && a === u))) { e.preventDefault(); (e.shiftKey ? u : p).focus(); }
        return;
    }
    if (/^F\d+$/.test(e.key)) e.preventDefault();       // ni F5 ni los atajos de la venta
    // Mantener apretada una tecla nunca repite un cobro.
    if (e.repeat && (e.key === 'F2' || e.key === 'Enter' || e.key === ' ')) return e.preventDefault();
    if (conf) return;
    if (e.key === 'F2') {
        var b = $('cobPie').querySelector('.cob-ok');
        if (b && !b.disabled) b.click();
        else if (cobPendiente() && !cob.ocupado) cobError('Hay un cobro con tarjeta pendiente: espera el resultado o cancélalo.');
        return;
    }
    // Un monto recién enfocado (todo seleccionado) todavía no se está editando:
    // ahí las flechas siguen cambiando la forma de pago.
    var campo = a && a.tagName === 'INPUT', intacto = campo && a.selectionStart === 0 && a.selectionEnd === a.value.length;
    if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && !cobSeguimiento() && a && a.tagName !== 'SELECT' && (!campo || intacto)) {
        e.preventDefault();
        var ids = COB_MEDIOS.map(function (x) { return x[0]; });
        return cobElegir(ids[(ids.indexOf(cob.medio) + (e.key === 'ArrowRight' ? 1 : -1) + ids.length) % ids.length], true);
    }
    if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
        if (a === $('cobMxE') || a === $('cobMxT')) {
            e.preventDefault();
            var o = a === $('cobMxE') ? $('cobMxT') : $('cobMxE');
            o.focus(); o.select();
        } else if (a === $('cobBusca')) {
            e.preventDefault();
            var n = cobHallados().length;
            if (n) {
                cob.sel = (cob.sel + (e.key === 'ArrowDown' ? 1 : -1) + n) % n;
                cobPintarFiado();
                var s = document.querySelector('#cobClientes .sel');
                if (s) s.scrollIntoView({ block: 'nearest' });
            }
        }
        return;
    }
    if (e.key === 'Enter' && campo) {
        e.preventDefault();
        if (a === $('cobBusca')) return cobElegirCliente(cobHallados()[cob.sel]);
        var ok = $('cobPie').querySelector('.cob-ok');   // igual que F2: el botón que se ve
        if (ok && !ok.disabled) ok.click();
    }
}
