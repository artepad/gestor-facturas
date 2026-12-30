/* Nuevo/Editar producto (producto_form.php): calculadora de precios, proveedores, categorías y
   avisos. Adaptado de la maqueta aprobada. Ver CLAUDE.md, "Formulario de producto y calculadora". */

// ---------- Cálculo (sin pantalla: lo prueba scripts/prueba_producto_form.php con Node) ----------
// Los costos van en centésimos de peso y el margen en centésimos de punto. La división entera evita
// subir otro tramo por imprecisiones cuando el precio ya es un múltiplo exacto.
function sugerirPrecio(costo100, margen100, compraConIVA, ventaConIVA, paso, maximo) {
  if (!Number.isSafeInteger(costo100) || costo100 <= 0 || !Number.isInteger(margen100) ||
      margen100 < 0 || margen100 >= 10000 || !Number.isSafeInteger(paso) || paso <= 0) return null;
  // Un costo neto con decimales suele venir de quitarle el IVA a un costo en pesos, y se guardó al
  // centésimo: se recupera ese costo exacto para sugerir lo mismo que cuando se ingresó. En los demás
  // casos se descuenta lo que pudo sumar ese redondeo: medio centésimo.
  let redondeo = 0n;
  if (!compraConIVA && costo100 % 100) {
    const conIVA = Math.round(costo100 * 1.19 / 100);
    if (Math.round(conIVA * 100 / 1.19) === costo100) { costo100 = conIVA * 100; compraConIVA = true; } else redondeo = 1n;
  }
  const a = compraConIVA ? 119 : 100, b = ventaConIVA ? 119 : 100;
  const num = BigInt(costo100) * BigInt(b) * 100n;
  const den = BigInt(a) * BigInt(10000 - margen100);
  const n = num * 2n - redondeo * BigInt(b) * 100n, tramo = den * 2n * BigInt(paso);
  const exacto = n <= 0n ? BigInt(paso) : ((n + tramo - 1n) / tramo) * BigInt(paso);
  if (exacto > BigInt(maximo || 999999999999)) return null;
  const costoNeto = costo100 / a, ventaNeta = costoNeto * 10000 / (10000 - margen100);
  const precio = Number(exacto), sinRedondear = Number(num) / Number(den);
  return { precio, costoNeto, ventaNeta, iva: ventaConIVA ? ventaNeta * 0.19 : 0,
           sinRedondear, ajuste: Math.max(0, precio - sinRedondear), margen: margen100 / 100, paso,
           detalle: resultadoPrecio(precio, costo100, compraConIVA, ventaConIVA) };
}
// Margen real: siempre sobre la venta neta.
function resultadoPrecio(precio, costo100, compraConIVA, ventaConIVA) {
  if (!Number.isSafeInteger(precio) || precio <= 0 || !Number.isSafeInteger(costo100) || costo100 <= 0) return null;
  const a = compraConIVA ? 119 : 100, b = ventaConIVA ? 119 : 100, neto = precio * 100 / b;
  const venta = BigInt(precio) * 100n * BigInt(a), diferencia = venta - BigInt(costo100) * BigInt(b);
  return { neto, ganancia: Number(diferencia) / (a * b), margen: Number(diferencia) * 100 / Number(venta) };
}
// "1.000,50" -> 1000.5 (o 100050 en centésimos). null si está vacío, NaN si no se entiende.
function numeroCL(texto, fracciones) {
  const t = texto.trim().replace(/^\$\s*/, '').replace(/\s/g, '');
  if (!t) return null;
  if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/.test(t) || (!fracciones && t.includes(','))) return NaN;
  const [ent, fr = ''] = t.replaceAll('.', '').split(',');
  if (Number(ent) > 999999999999) return NaN;
  return fracciones ? Number(ent) * 100 + Number(fr.padEnd(2, '0')) : Number(ent);
}
if (typeof module !== 'undefined') module.exports = { sugerirPrecio, resultadoPrecio, numeroCL };

// ---------- Pantalla ----------
if (typeof document !== 'undefined') (function () {
  const $ = id => document.getElementById('pf-' + id), form = $('product');
  if (!form) return;
  const MAX = Number(form.dataset.max), CODIGO_ORIGINAL = form.dataset.codigo;
  const nf = o => new Intl.NumberFormat('es-CL', o);
  const fmt = nf({ maximumFractionDigits: 0, useGrouping: 'always' });
  const dec = nf({ maximumFractionDigits: 2, minimumFractionDigits: 2, useGrouping: 'always' });
  const perc = nf({ maximumFractionDigits: 2, useGrouping: 'always' });
  const pesos = n => (n < 0 ? '−$' : '$') + fmt.format(Math.abs(n)), detalle = n => '$' + dec.format(n);
  const percent = n => perc.format(n) + ' %';
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const icon = (n, t = 16) => '<svg class="pf-icon" width="' + t + '" height="' + t + '" aria-hidden="true"><use href="#pf-i-' + n + '"></use></svg>';

  function invalido(id, msg) {
    $(id + 'Msg').textContent = msg; $(id + 'Msg').hidden = !msg;
    $(id).setAttribute('aria-invalid', String(!!msg));
    if (msg) $(id).setAttribute('aria-errormessage', 'pf-' + id + 'Msg'); else $(id).removeAttribute('aria-errormessage');
  }
  function formatear(i) {
    const costo = i === $('cost'), v = numeroCL(i.value, costo);
    if (v === null || !Number.isFinite(v)) return;
    i.value = costo ? perc.format(v / 100) : fmt.format(v);
  }
  function margenElegido() {
    const t = $('margin').value === 'otro' ? $('custom').value.trim() : $('margin').value;
    return /^\d{1,2}([.,]\d{1,2})?$/.test(t) ? Math.round(Number(t.replace(',', '.')) * 100) : NaN;
  }
  const precio = () => numeroCL($('price').value), compra = () => numeroCL($('cost').value, true);
  const bruto = () => form.elements.costo_base.value === 'iva';

  let q = null;
  function refrescar() {
    const costo = compra(), margen = margenElegido(), conIVA = $('vat').checked, paso = Number($('step').value), valor = precio();
    const ok = Number.isFinite(costo) && costo > 0, errMargin = !Number.isFinite(margen);
    $('customWrap').hidden = $('margin').value !== 'otro';
    invalido('cost', Number.isNaN(costo) ? 'Usa un costo positivo en pesos. Para decimales, usa coma.'
      : costo > MAX * 100 ? 'El precio de costo es demasiado alto.' : '');
    invalido('custom', errMargin ? 'Ingresa un margen de 0 a 99,99 %.' : '');
    invalido('price', Number.isNaN(valor) || valor === 0 ? 'Escribe un precio mayor que cero en pesos enteros.'
      : valor > MAX ? 'El precio de venta es demasiado alto.' : '');
    $('costInfo').hidden = !(ok && bruto());
    if (ok) $('costInfo').textContent = 'Se guardará sin IVA: $' + perc.format(costo / 119);
    q = sugerirPrecio(costo, margen, bruto(), conIVA, paso, MAX);
    $('quote').hidden = !q; $('waiting').hidden = !!q; $('card').classList.toggle('pf-empty', !q);
    if (q) {
      $('suggested').textContent = pesos(q.precio);
      $('profit').textContent = pesos(q.detalle.ganancia);
      $('actual').textContent = percent(q.detalle.margen);
      const puesto = valor === q.precio;
      $('apply').innerHTML = puesto ? icon('Check') + ' Aplicado' : icon('ArrowDown') + ' Usar precio';
      $('apply').disabled = puesto;
    } else {
      $('apply').disabled = true;
      $('hintcalc').textContent = !ok ? 'Ingresa un costo mayor que cero para ver la sugerencia. También puedes escribir el precio de venta directamente.'
        : errMargin ? 'Revisa el margen para calcular el precio.' : 'El precio calculado supera el límite. Revisa el costo y el margen.';
    }
    const manual = $('manual'), m = resultadoPrecio(valor, costo, bruto(), conIVA);
    manual.className = 'pf-manual'; manual.textContent = '';
    if (m) {
      const a = m.ganancia < 0 ? 'bad' : (q && valor < q.precio ? 'warn' : 'ok');
      const t = q && q.precio === valor ? 'Coincide con el precio sugerido.'
        : 'Margen ' + percent(m.margen) + ' · ' + (m.ganancia < 0 ? 'Pérdida ' : 'Ganancia ') + pesos(Math.abs(m.ganancia)) + ' por unidad';
      manual.classList.add('pf-' + a); manual.innerHTML = icon(a === 'ok' ? 'CircleCheck' : 'CircleAlert', 15) + esc(t);
    } else if (valor === null) manual.textContent = 'Puedes escribir un precio distinto al sugerido.';
  }
  // Único camino por el que la calculadora escribe en el precio de venta.
  $('apply').onclick = () => { if (!q) return; $('price').value = fmt.format(q.precio); refrescar(); $('price').focus(); $('price').select(); };
  ['cost', 'price'].forEach(id => {
    const i = $(id);
    i.oninput = refrescar; i.onblur = () => { formatear(i); refrescar(); };
    i.onfocus = () => { if (Number.isFinite(numeroCL(i.value, id === 'cost')) && i.value) { i.value = i.value.replaceAll('.', '').replace('$', ''); i.select(); } };
  });
  $('margin').onchange = () => { refrescar(); if ($('margin').value === 'otro') $('custom').focus(); };
  $('custom').oninput = refrescar;
  ['step', 'vat'].forEach(id => $(id).onchange = refrescar);
  form.elements.costo_base.forEach(el => el.onchange = refrescar);

  // ---------- Ventanas ----------
  const dlg = $('dialog');
  function dialogo(t, html, ok = 'Entendido', cb = null, no = 'Cancelar') {
    $('dtitle').textContent = t; $('dbody').innerHTML = html;
    $('dactions').innerHTML = (cb ? '<button type="button" class="pf-btn pf-outline" id="pf-dno">' + esc(no) + '</button>' : '') +
      '<button type="button" class="pf-btn pf-primary" id="pf-dyes">' + esc(ok) + '</button>';
    if (cb) $('dno').onclick = () => dlg.close();
    $('dyes').onclick = () => cb ? cb() : dlg.close();
    dlg.showModal();
  }
  $('dx').onclick = () => dlg.close();
  $('help').onclick = () => dialogo('Cómo se calcula el precio',
    '<p><b>Costo neto</b> es el valor de compra sin IVA. Si la cifra que ingresas ya incluye el 19 %, elige <b>Costo con IVA</b> para descontarlo del cálculo. El costo siempre se guarda sin IVA.</p>' +
    '<p>Para que un 35 % de la venta neta sea ganancia bruta, dividimos el costo neto por 0,65.</p>' +
    '<p>Con <b>Incluir IVA</b> se suma el 19 % a la venta neta. Después se redondea hacia arriba al múltiplo elegido. Si ya es exacto, se mantiene.</p>' +
    '<p>El margen real usa el precio final sin IVA. La ganancia bruta por unidad se muestra al peso más cercano y no descuenta otros gastos.</p>' +
    '<p class="pf-note">Estas opciones solo afectan la sugerencia. El precio de venta cambia cuando escribes uno o pulsas «Usar precio».</p>');
  $('breakdown').onclick = () => {
    if (!q) return;
    const row = (k, v, c = '') => '<div class="pf-drow ' + c + '"><span>' + esc(k) + '</span><b>' + esc(v) + '</b></div>';
    dialogo('Cálculo del precio',
      (bruto() ? row('Costo con IVA', detalle(compra() / 100)) : '') +
      row('Costo neto', detalle(q.costoNeto)) +
      row('Venta neta con margen del ' + percent(q.margen), detalle(q.ventaNeta)) +
      row($('vat').checked ? 'IVA de la venta (19 %)' : 'Sin IVA de venta', detalle(q.iva)) +
      row('Precio sin redondear', detalle(q.sinRedondear)) +
      row('Ajuste al múltiplo de ' + pesos(q.paso), '+' + detalle(q.ajuste)) +
      row('Precio sugerido', pesos(q.precio), 'pf-main') +
      row('Venta neta tras redondear', detalle(q.detalle.neto)) +
      row('Ganancia bruta por unidad', detalle(q.detalle.ganancia)) +
      row('Margen real', percent(q.detalle.margen)) +
      '<p class="pf-note">Dividimos el costo neto por ' + nf({ maximumFractionDigits: 4 }).format((100 - q.margen) / 100) +
      ' para obtener la venta neta objetivo. El redondeo se aplica una sola vez al final.</p>');
  };

  // ---------- Proveedores: borrador en la página, se guardan junto con el producto ----------
  const norm = s => s.trim().toLocaleLowerCase('es').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const chips = () => Array.from($('chips').children), ids = () => chips().map(c => Number(c.dataset.id));
  function principal(id) {
    if (!ids().includes(id)) id = ids()[0] || 0;
    $('principal').value = id || '';
    chips().forEach(c => {
      const es = Number(c.dataset.id) === id, b = c.querySelector('.pf-star');
      b.setAttribute('aria-pressed', String(es)); b.title = es ? 'Proveedor principal' : 'Hacer principal';
    });
    $('tipProvider').hidden = chips().length < 2;
  }
  $('chips').onclick = e => {
    const b = e.target.closest('button'); if (!b) return;
    const c = b.closest('.pf-chip'), id = Number(c.dataset.id);
    if (b.classList.contains('pf-star')) return principal(id);
    c.remove(); principal(Number($('principal').value));
  };
  function sumar(p) {
    if (!ids().includes(Number(p.id))) {
      const c = document.createElement('div'); c.className = 'pf-chip'; c.dataset.id = p.id;
      c.innerHTML = '<input type="hidden" name="proveedores[]" value="' + Number(p.id) + '"><button type="button" class="pf-star" aria-label="Proveedor principal ' + esc(p.nombre) + '">' + icon('Star', 15) +
        '</button><span>' + esc(p.nombre) + '</span><button type="button" class="pf-remove" aria-label="Quitar ' + esc(p.nombre) + '">' + icon('X', 15) + '</button>';
      $('chips').append(c);
    }
    $('find').value = ''; cerrarLista(); principal(Number($('principal').value));
  }
  let marca = -1, res = [], pedido = 0, espera, cierre;
  function cerrarLista() {
    pedido++; clearTimeout(espera); marca = -1; $('matches').hidden = true;
    $('find').setAttribute('aria-expanded', 'false'); $('find').removeAttribute('aria-activedescendant');
  }
  function buscar() {
    const n = ++pedido; clearTimeout(espera);
    fetch('productos_proveedor_buscar.php?q=' + encodeURIComponent($('find').value.trim())).then(r => r.json()).then(d => {
      if (n !== pedido) return;
      marca = -1; res = (d.proveedores || []).filter(p => !ids().includes(Number(p.id)));
      $('matches').innerHTML = res.map((p, i) => '<button type="button" id="pf-opt-' + i + '" tabindex="-1" role="option" aria-selected="false" data-v="' + i + '">' + esc(p.nombre) + '</button>').join('') ||
        '<p>Sin resultados. Usa + para crear un proveedor.</p>';
      $('find').setAttribute('aria-expanded', 'true'); $('matches').hidden = false;
    }).catch(() => { /* sin conexión: el resto del formulario sigue funcionando */ });
  }
  $('find').oninput = () => { pedido++; clearTimeout(espera); espera = setTimeout(buscar, 200); };
  $('find').onfocus = () => { clearTimeout(cierre); buscar(); }; $('find').onclick = () => { if ($('matches').hidden) buscar(); };
  $('find').onblur = () => { cierre = setTimeout(cerrarLista, 130); };
  $('matches').onmousedown = e => e.preventDefault();
  $('matches').onclick = e => { const b = e.target.closest('button'); if (b) sumar(res[Number(b.dataset.v)]); };
  $('find').onkeydown = e => {
    const abierta = !$('matches').hidden;
    if (e.key === 'Escape') { cerrarLista(); e.preventDefault(); }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault(); if (!abierta) return buscar(); if (!res.length) return;
      marca = marca < 0 && e.key === 'ArrowUp' ? res.length - 1 : (marca + (e.key === 'ArrowDown' ? 1 : -1) + res.length) % res.length;
      $('matches').querySelectorAll('button').forEach((b, i) => b.setAttribute('aria-selected', String(i === marca)));
      $('find').setAttribute('aria-activedescendant', 'pf-opt-' + marca); $('opt-' + marca).scrollIntoView({ block: 'nearest' });
    }
    if (e.key === 'Enter') { e.preventDefault(); if (abierta && res.length && (marca >= 0 || $('find').value.trim())) sumar(res[Math.max(0, marca)]); }
  };

  // ---------- Crear categoría o proveedor sin salir ----------
  function nuevo(cat) {
    let enviando = false;
    dialogo(cat ? 'Nueva categoría' : 'Nuevo proveedor',
      '<label for="pf-newName">Nombre</label><input type="text" id="pf-newName" maxlength="' + (cat ? 60 : 90) + '" autocomplete="off">' +
      (cat ? '' : '<label for="pf-newRut">RUT <em>Opcional</em></label><input type="text" id="pf-newRut" maxlength="20" autocomplete="off">') +
      '<span class="pf-error" id="pf-newNameMsg" hidden></span>', 'Agregar', () => {
        const nombre = $('newName').value.trim();
        if (enviando) return;
        if (!nombre) return invalido('newName', 'Escribe un nombre.');
        const ya = cat && Array.from($('category').options).find(o => o.value && norm(o.value) === norm(nombre));
        if (ya) { $('category').value = ya.value; dlg.close(); return; }
        const d = new URLSearchParams({ _token: form.elements._token.value, nombre });
        if (!cat) d.set('rut', $('newRut').value.trim());
        enviando = true; $('dyes').disabled = true;
        fetch(cat ? 'producto_categoria_crear.php' : 'producto_proveedor_crear.php', { method: 'POST', body: d })
          .then(r => r.json()).then(j => {
            if (j.error) return invalido('newName', j.error);
            if (cat) { $('category').add(new Option(j.nombre, j.nombre)); $('category').value = j.nombre; } else sumar(j);
            dlg.close();
          }).catch(() => invalido('newName', 'No se pudo conectar. Inténtalo de nuevo.'))
          .finally(() => { enviando = false; if ($('dyes')) $('dyes').disabled = false; });
      });
    if (!cat) $('newName').value = $('find').value;
    $('newName').focus();
    $('dbody').querySelectorAll('input').forEach(i => i.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); $('dyes').click(); } });
  }
  $('newProvider').onclick = () => nuevo(false); $('newCategory').onclick = () => nuevo(true);
  $('active').onchange = () => { $('activeInfo').textContent = $('active').checked ? 'Se mostrará en el punto de venta.' : 'Quedará oculto en el punto de venta.'; };

  // ---------- Salir con cambios sin guardar ----------
  // Mismo criterio que negocio_form.php: se compara contra lo guardado, así que deshacer un cambio
  // a mano también cuenta. Las opciones de la calculadora no cuentan: no se guardan.
  const costoNeto = () => {
    const c = compra();
    if (Number.isNaN(c)) return $('cost').value.trim();
    return c ? (bruto() ? Math.round(c / 1.19) : c) : null;
  };
  const venta = () => { const v = precio(); return Number.isNaN(v) ? $('price').value.trim() : v; };
  const foto = () => JSON.stringify([$('code').value.trim(), $('name').value.trim(), $('category').value, $('active').checked,
    ids().sort((x, y) => x - y), $('principal').value, costoNeto(), venta()]);
  let inicial = null, saliendo = false;
  const hayCambios = () => inicial !== null && !saliendo && foto() !== inicial;
  // Salida ya decidida: tampoco debe aparecer el aviso de "caja abierta" (assets/aviso_salida.js).
  function salir() {
    saliendo = true;
    if (window.AVISO_SALIDA) window.AVISO_SALIDA.caja_abierta = window.AVISO_SALIDA.jornada_activa = false;
  }
  function preguntarSalir(seguir) {
    dialogo('¿Salir sin guardar?', '<p>Tienes cambios sin guardar. Si sales ahora, perderás la información ingresada.</p>',
      'Salir sin guardar', () => { salir(); dlg.close(); seguir(); }, 'Seguir editando');
    $('dno').focus();
  }
  // X, Cancelar, el menú y cualquier otro enlace del panel.
  document.addEventListener('click', e => {
    const a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || a.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey ||
        a.getAttribute('href').charAt(0) === '#' || !hayCambios()) return;
    e.preventDefault();
    preguntarSalir(() => { location.href = a.href; });
  });
  // "Cerrar sesión" ya tiene su propia ventana (lib/ui.php): se pregunta recién al confirmarla.
  document.addEventListener('click', e => {
    if (!e.target.closest('#logoutBtnOk') || !hayCambios()) return;
    e.stopPropagation();
    document.getElementById('logoutBtnCancelar').click();
    preguntarSalir(() => { location.href = 'logout.php'; });
  }, true);
  // Botón Atrás: con el primer cambio se agrega un paso al historial; Atrás vuelve de ese paso al
  // formulario, que sigue abierto, y ahí se pregunta.
  let paso = !!(history.state && history.state.pf);
  const ponerPaso = () => { if (!paso) { history.pushState({ pf: 1 }, ''); paso = true; } };
  ['input', 'change', 'click', 'keyup'].forEach(t => form.addEventListener(t, () => { if (hayCambios()) ponerPaso(); }));
  dlg.addEventListener('close', () => { if (hayCambios()) ponerPaso(); }); // categoría o proveedor recién creados
  const hayAnterior = history.length > (paso ? 2 : 1); // abierto en una pestaña nueva: no hay a dónde volver
  function volver(n) { if (hayAnterior) history.go(n); else location.href = 'productos.php'; }
  window.addEventListener('popstate', e => {
    if (!paso || (e.state && e.state.pf)) return;
    paso = false;
    if (!hayCambios()) { salir(); return volver(-1); }
    ponerPaso();
    if (!dlg.open || $('dtitle').textContent !== '¿Salir sin guardar?') preguntarSalir(() => volver(-2));
  });
  // Recargar o cerrar: solo se puede con el aviso del navegador (uno solo, aunque haya caja abierta).
  window.addEventListener('beforeunload', e => { if (hayCambios()) { e.preventDefault(); e.returnValue = ''; } });

  // ---------- Eliminar y guardar ----------
  if ($('eliminar')) $('eliminar').onsubmit = e => {
    e.preventDefault();
    dialogo('¿Eliminar este producto?', '<p>Se eliminará del catálogo de <b>los dos negocios</b>. Las ventas ya hechas no se alteran.</p>', 'Eliminar', () => { $('dyes').disabled = true; salir(); $('eliminar').onsubmit = null; $('eliminar').requestSubmit(); });
  };
  // Un código antiguo con letras se conserva mientras no se toque el campo.
  $('code').oninput = () => { $('code').value = $('code').value.replace(/\D/g, ''); invalido('code', ''); };
  $('name').oninput = () => invalido('name', '');
  // El lector de códigos termina con Enter: pasa al campo siguiente en vez de guardar.
  form.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.target.type !== 'text' || e.defaultPrevented) return;
    e.preventDefault();
    const sig = { code: 'name', name: 'cost', custom: 'cost', cost: 'price', price: 'save' }[e.target.id.slice(3)];
    if (sig) $(sig).focus();
  });
  form.onsubmit = e => {
    refrescar();
    const c = $('code').value.trim();
    ['code', 'name', 'category'].forEach(i => invalido(i, '')); // los avisos del intento anterior
    if (!/^\d+$/.test(c) && !(CODIGO_ORIGINAL && c === CODIGO_ORIGINAL)) invalido('code', 'Ingresa el código usando solo números.');
    if (!$('name').value.trim()) invalido('name', 'Escribe el nombre del producto.');
    if (precio() === null) invalido('price', 'Ingresa el precio de venta o pulsa «Usar precio».');
    // Un margen a medio escribir no impide guardar: la calculadora es opcional.
    const mal = Array.from(form.querySelectorAll('[aria-invalid=true]')).find(i => i !== $('custom'));
    e.preventDefault();
    if (mal || $('save').disabled) { if (mal) mal.focus(); return; }
    guardar();
  };
  function avisar(t) { $('aviso').textContent = t; $('aviso').hidden = !t; if (t) $('aviso').scrollIntoView({ block: 'nearest' }); }
  // Se guarda sin recargar: si falla (sin internet, sesión cerrada, un dato rechazado), todo lo
  // escrito sigue en la pantalla y el aviso de salida sigue activo.
  async function guardar() {
    avisar(''); $('save').disabled = true;
    try {
      let r, j;
      for (let i = 0; i < 2; i++) {
        r = await fetch(location.href, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
        j = await r.json().catch(() => null);
        if (!j || !j.token) break;
        form.elements._token.value = j.token; // sesión renovada en otra pestaña: se reintenta una vez
      }
      if (j && j.ok) { salir(); location.href = j.ir; return; }
      if (j && j.errores) {
        const campos = { codigo: 'code', nombre: 'name', departamento: 'category', precio_costo: 'cost', precio_venta: 'price' };
        Object.keys(j.errores).forEach(c => { if (campos[c]) invalido(campos[c], j.errores[c]); });
        avisar(j.error);
        const mal = form.querySelector('[aria-invalid=true]'); if (mal) mal.focus();
      } else avisar(r.redirected ? 'Tu sesión se cerró. Inicia sesión en otra pestaña y vuelve a guardar: no se perdió nada.'
        : 'No se pudo guardar. Inténtalo de nuevo: no se perdió nada.');
    } catch (e) { avisar('No hay conexión. Revisa tu internet y vuelve a guardar: no se perdió nada.'); }
    $('save').disabled = false;
  }
  // El navegador puede reponer la página tal como quedó al salir: se parte de lo guardado.
  window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });

  formatear($('cost')); formatear($('price'));
  refrescar();
  inicial = foto();
})();
