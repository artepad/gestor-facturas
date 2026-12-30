/* Inicio de administradores (home.php). Dibuja el tablero con los datos de
   App\Models\InicioAdmin y lo mantiene al día sin recargar la página.
   Período, negocio e indicador se calculan aquí, sin volver a consultar al servidor;
   solo cambiar de año o actualizar pide datos nuevos (home_datos.php).
   Ver web/CLAUDE.md, «Inicio del administrador». */
(function () {
'use strict';

const CADA = 5 * 60 * 1000;      // actualización automática
const AL_VOLVER = 60 * 1000;     // al volver a la pestaña, solo si pasó al menos este tiempo
const ESPERA = 25 * 1000;        // máximo que se espera al servidor

/* ---------- Utilidades ---------- */
const $ = s => document.querySelector(s);
const sum = (a, f = x => x) => a.reduce((x, y, i) => x + f(y, i), 0);
const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const I = (n, w = 19) => `<svg class="ic" style="width:${w}px;height:${w}px" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><use href="#ini-${n}"></use></svg>`;
const ent = n => Math.round(n).toLocaleString('es-CL', { useGrouping: 'always' });
const money = n => (Math.round(n) < 0 ? '−' : '') + '$' + ent(Math.abs(n));
const dec = n => n.toLocaleString('es-CL', { maximumFractionDigits: 1, minimumFractionDigits: 1 });
const pct = (v, d) => d ? dec(100 * v / d) + ' %' : '—';
const short = n => Math.abs(n) >= 1e6 ? String(+(n / 1e6).toFixed(2)).replace('.', ',') + ' M'
  : Math.abs(n) >= 1000 ? String(+(n / 1000).toFixed(1)).replace('.', ',') + ' mil' : ent(n);
const plural = (n, uno, varios) => n + ' ' + (n === 1 ? uno : varios);

const metrics = ['Ventas', 'Compras', 'Gastos', 'Balance'], permiso = ['ventas', 'compras', 'gastos', 'balance'];
const mic = ['ShoppingBag', 'ShoppingCart', 'Wallet', 'ChartNoAxesCombined'];
const periods = ['Hoy', '7 días', 'Mes', 'Año'];
const month = 'Ene Feb Mar Abr May Jun Jul Ago Sep Oct Nov Dic'.split(' ');
const mesLargo = 'enero febrero marzo abril mayo junio julio agosto septiembre octubre noviembre diciembre'.split(' ');
const dow = 'Dom Lun Mar Mié Jue Vie Sáb'.split(' ');
const largo = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

/* Los días se manejan como número correlativo, en UTC: así el cambio de hora no salta ninguno. */
const num = iso => Date.parse(iso + 'T00:00:00Z') / 864e5;
const fecha = n => new Date(n * 864e5);
const iso = n => fecha(n).toISOString().slice(0, 10);
const dt = (y, m, d) => Date.UTC(y, m, d) / 864e5;
const anioDe = n => fecha(n).getUTCFullYear(), mesDe = n => fecha(n).getUTCMonth(), diaDe = n => fecha(n).getUTCDate(), semDe = n => fecha(n).getUTCDay();
const dateStr = n => diaDe(n) + ' ' + month[mesDe(n)].toLowerCase() + '.';
const conAnio = n => dateStr(n) + ' ' + anioDe(n);
const tramoTxt = (a, b) => a === b ? conAnio(a)
  : anioDe(a) !== anioDe(b) ? conAnio(a) + ' – ' + conAnio(b)
  : (mesDe(a) === mesDe(b) ? diaDe(a) : dateStr(a)) + ' – ' + conAnio(b);

/* ---------- Datos ---------- */
const inicial = JSON.parse($('#datosInicio').textContent);
const NOMBRE = inicial.nombre;
let D, hoy, ref, activos, inactivos, desfase = 0;
const st = { year: 0, period: 1, metric: 0, scope: -1, prev: true };

function recibir(datos) {
  D = datos;
  desfase = D.ts * 1000 - Date.now();
  hoy = num(D.hoy); ref = num(D.ref);
  D.ve.balance = D.ve.ventas && D.ve.compras && D.ve.gastos;
  activos = D.negocios.filter(n => n.activo); inactivos = D.negocios.filter(n => !n.activo);
  st.year = D.anio;
  if (!activos.some(n => n.id === st.scope)) st.scope = -1;
  if (!D.ve[permiso[st.metric]]) st.metric = Math.max(0, permiso.findIndex(p => D.ve[p]));
}

const neg = i => D.negocios.find(n => n.id === i) || { nombre: 'Sin negocio asociado', color: '#94a2b6', cajas: [], equipo: [], activo: true };
const nombre = i => neg(i).nombre, color = i => neg(i).color, cajas = i => neg(i).cajas, personas = i => neg(i).equipo;
const campos = () => st.scope < 0 ? activos.map(n => n.id) : [st.scope];
const pendientes = (set = campos(), todos = st.scope < 0) => D.avisos.filter(a => set.includes(a.negocio) || (todos && !a.negocio));

/* Un día es [ventas, compras, gastos, tickets]. */
const CERO = [0, 0, 0, 0];
const resumen = a => [0, 1, 2, 3].map(k => sum(a, r => r[k]));
const met = (r, k = st.metric) => k === 3 ? r[0] - r[1] - r[2] : r[k];
const ticket = r => r[3] ? money(r[0] / r[3]) : '—';
/* Con «hastaAhora», las ventas de un día anterior llegan solo hasta esta misma hora. */
function dia(i, n, hastaAhora = false) {
  const r = (D.dias[i] || {})[iso(n)] || CERO, p = hastaAhora && D.parcial[iso(n)];
  return p ? [(p[i] || CERO)[0], r[1], r[2], (p[i] || CERO)[1]] : r;
}
const total = (set, n, hastaAhora) => resumen(set.map(i => dia(i, n, hastaAhora)));
const actual = set => total(set, hoy), anterior = set => total(set, hoy - 7, true);

/* Todo lo de un período: la serie del gráfico, los totales y los del período anterior. */
function rango(p = st.period, set = campos(), k = st.metric, presente = false) {
  const to = presente ? hoy : ref, vivo = to === hoy, y = anioDe(to), m = mesDe(to), d = diaDe(to);
  const ultimo = (yy, mm) => diaDe(dt(yy, mm + 1, 0));
  const from = [to, to - 6, dt(y, m, 1), dt(y, 0, 1)][p];
  const aux = [to - 7, to - 7, dt(y, m - 1, Math.min(d, ultimo(y, m - 1))), dt(y - 1, m, Math.min(d, ultimo(y - 1, m)))][p];
  const antes = [to - 7, to - 13, dt(y, m - 1, 1), dt(y - 1, 0, 1)][p];
  const r = { p, k, vivo, forma: p ? 'linea' : k ? 'barras' : 'horas', labels: [], desc: [], prevDesc: [], range: tramoTxt(from, to), prior: tramoTxt(antes, aux) };

  function seq(a, b, previa) {
    const arr = [], pos = {};
    for (let n = a; n <= b; n++) {
      const v = total(set, n, previa && vivo && n === b), mes = mesDe(n);
      if (p === 3 && pos[mes] !== undefined) { arr[pos[mes]] = resumen([arr[pos[mes]], v]); continue; }
      pos[mes] = arr.length; arr.push(v);
      if (!previa) r.labels.push(p === 3 ? month[mes] : (p === 1 ? dow[semDe(n)] + ' ' : '') + diaDe(n));
      (previa ? r.prevDesc : r.desc).push(p === 3 ? month[mes] + ' ' + anioDe(n) : dateStr(n));
    }
    return arr;
  }
  if (p) {
    r.data = seq(from, to, false); r.ant = seq(antes, aux, true);
    r.now = resumen(r.data); r.old = resumen(r.ant);
  } else {
    r.now = total(set, to); r.old = total(set, to - 7, vivo);
  }
  if (r.forma === 'horas') {
    const porHora = n => { const h = {}; set.forEach(i => Object.entries((D.horas[iso(n)] || {})[i] || {}).forEach(([x, v]) => { h[x] = (h[x] || 0) + v[0]; })); return h; };
    const a = porHora(to), b = porHora(to - 7), usadas = Object.keys({ ...a, ...(vivo ? {} : b) }).map(Number), ahora = +D.hora.slice(0, 2);
    const fin = vivo ? ahora : Math.max(21, ...usadas), ini = Math.min(8, fin, ...usadas);
    r.vals = []; r.antes = [];
    for (let h = ini, x = 0, z = sum(Object.keys(b).filter(q => q < ini), q => b[q]); h <= fin; h++) {
      const ult = vivo && h === fin, hh = String(h).padStart(2, '0');
      x += a[h] || 0; z += b[h] || 0;
      r.labels.push(ult ? D.hora : hh + ' h');
      r.desc.push(dateStr(to) + ' · ' + (ult ? D.hora : hh + ':59')); r.prevDesc.push(dateStr(to - 7) + ' · ' + (ult ? D.hora : hh + ':59'));
      r.vals.push(ult ? r.now[0] : x); r.antes.push(ult ? r.old[0] : z);
    }
  } else if (r.forma === 'barras') {
    /* Compras y gastos se registran por día, sin hora: hoy contra el mismo día de la semana pasada. */
    const filas = k === 3 ? [0, 1, 2, 3].map(q => [metrics[q], met(r.now, q), met(r.old, q)])
      : (set.length > 1 ? set : []).map(i => [nombre(i), dia(i, to)[k], dia(i, to - 7)[k]]).concat([[set.length > 1 ? 'Total' : nombre(set[0]), r.now[k], r.old[k]]]);
    r.desc = filas.map(f => f[0]); r.vals = filas.map(f => f[1]); r.antes = filas.map(f => f[2]);
  } else {
    r.vals = r.data.map(v => met(v, k)); r.antes = r.ant.map(v => met(v, k));
  }
  r.hayAntes = r.antes.some(v => v);
  return r;
}

/* ---------- Piezas ---------- */
function delta(v, old, cost = false) {
  if (!old) return '<span class="delta neutral">Sin comparación</span>';
  const n = Math.round(1000 * (v - old) / old) / 10;
  if (old < 0 || v < 0 || n >= 1000) return `<span class="delta neutral antes">Antes<br>${money(old)}</span>`;
  const c = n === 0 ? 'neutral' : (cost ? n < 0 : n > 0) ? 'pos' : 'neg';
  return `<span class="delta ${c}">${I(n > 0 ? 'TrendingUp' : n < 0 ? 'TrendingDown' : 'Minus', 15)} ${n > 0 ? '+' : n < 0 ? '−' : ''}${dec(Math.abs(n))} %</span>`;
}
const cajasTxt = n => n ? plural(n, 'caja abierta', 'cajas abiertas') : 'Sin cajas abiertas';
const badge = i => D.ve.caja ? `<span class="status ${cajas(i).length ? '' : 'closed'}"><b></b>${cajas(i).length ? 'Abierto desde ' + esc(neg(i).desde) : 'Sin cajas abiertas'}</span>` : '';
const flag = i => `<span class="flag" style="--flag:${color(i)}">${I('Store', 23)}</span>`;
const tag = i => `<span class="tag"><i style="background:${color(i)}"></i>${esc(nombre(i))}</span>`;
const iniciales = s => s.trim().split(/\s+/).slice(0, 2).map(v => v[0]).join('').toUpperCase();
const av = u => `<span class="av propio" style="--av:${u.color}">${u.avatar ? `<img src="assets/avatares/${u.avatar}.svg" alt="">` : esc(iniciales(u.nombre))}</span>`;
const sel = (caption, act, icon, arr, n) => `<label class="sel">${I(icon, 17)}<select aria-label="${caption}" data-s="${act}">${arr.map(([k, v]) => `<option ${k === n ? 'selected' : ''} value="${k}">${esc(v)}</option>`).join('')}</select>${I('ChevronDown', 15)}</label>`;
const selector = () => activos.length > 1 ? sel('Filtrar por negocio', 'scope', 'Store', [[-1, 'Todos los negocios'], ...activos.map(n => [n.id, n.nombre])], st.scope) : '';
const yearSel = () => sel('Año de referencia', 'year', 'CalendarDays', D.anios.map(y => [y, y]), st.year);
const segments = () => '<div class="segments" role="group" aria-label="Período">' + periods.map((s, k) => `<button type="button" data-a="period:${k}" aria-pressed="${st.period === k}">${ref !== hoy && !k ? 'Día' : s}</button>`).join('') + '</div>';
const lineas = rows => '<div class="rows">' + rows.map(([t, v]) => `<div><span>${esc(t)}</span><strong>${esc(v)}</strong></div>`).join('') + '</div>';
const campana = () => { const n = pendientes().length; return `<button type="button" class="bell iconbtn" data-a="pendientes" aria-label="Pendientes (${n})">${I('Bell', 20)}${n ? '<b>' + n + '</b>' : ''}</button>`; };
const filaAviso = a => `<${a.directo ? `a class="issue" href="${esc(a.url)}"` : `button type="button" class="issue" data-a="aviso:${a.id}"`}><span class="warnic">${I(a.icono, 20)}</span><span class="grow"><strong>${esc(a.nombre)}</strong><small>${esc(nombre(a.negocio))} · ${esc(a.sub)}</small></span>${I('ChevronRight', 17)}</${a.directo ? 'a' : 'button'}>`;
const listaAvisos = (l, max = 999) => l.length ? l.slice(0, max).map(filaAviso).join('') : `<div class="empty">${I('CircleCheck', 27)}<strong>Todo al día</strong><small>No hay pendientes.</small></div>`;
const teamList = (set = campos(), max = 999) => set.flatMap(i => personas(i).map(u => [i, u])).slice(0, max).map(([i, u]) => `<button type="button" class="person" data-a="local:${i}">${av(u)}<span class="grow"><strong>${esc(u.nombre)}</strong><small>${esc(nombre(i))}${u.caja ? ' · Caja ' + esc(u.caja.replace(/^caja\s+/i, '')) : ''}</small></span><small class="fijo">Desde ${esc(u.desde)}</small></button>`).join('')
  || `<div class="empty" style="color:var(--dim)">${I('Users', 27)}<strong>Sin personal en turno</strong><small>Nadie ha marcado su entrada.</small></div>`;
const tools = [['ScanBarcode', 'Consultar catálogo', 'herramienta_catalogo.php'], ['Calculator', 'Contador de caja', 'herramienta_caja.php'], ['Tags', 'Gestor de etiquetas', 'herramienta_etiquetas.php'], ['BadgePercent', 'Etiquetas de ofertas', 'herramienta_ofertas.php']];

/* ---------- Gráfico ---------- */
const curva = pts => pts.map(([x, y], k) => { if (!k) return 'M ' + x + ' ' + y; const [a, b] = pts[k - 1], m = (a + x) / 2; return `C ${m} ${b}, ${m} ${y}, ${x} ${y}`; }).join(' ');
function plot(r) {
  const n = r.labels.length, ver = st.prev && r.hayAntes, prev = r.antes.slice(0, n);
  const values = ver ? [...r.vals, ...prev] : r.vals, hi = Math.max(...values, 0), lo = Math.min(...values, 0);
  const rough = (hi - lo || 400000) / 4, u = 10 ** Math.floor(Math.log10(rough)), paso = [1, 1.25, 1.5, 2, 2.5, 3, 4, 5, 6, 7.5, 8, 10].map(v => v * u).find(v => v >= rough * .999);
  const max = hi || lo ? Math.ceil(hi / paso) * paso : 4 * paso, min = Math.floor(lo / paso) * paso, niv = Math.max(1, Math.round((max - min) / paso)), ran = max - min || paso;
  const px = k => n > 1 ? 100 * k / (n - 1) : 50, py = v => 100 * (1 - (v - min) / ran);
  const path = arr => curva(arr.map((v, k) => [+(px(k) * 8).toFixed(2), +(py(v) * 2.2).toFixed(2)]));
  const trazo = (arr, c) => `<path class="${c}" d="${path(arr)}" fill="none" vector-effect="non-scaling-stroke" stroke-linecap="round"/>`;
  let grilla = ''; for (let j = 0; j <= niv; j++) grilla += `<div class="gridline" style="top:${100 * j / niv}%"><span>${short(max - j * paso)}</span></div>`;
  const pts = r.labels.map((l, k) => `<button type="button" class="hit" data-point="${k}" tabindex="${k === n - 1 ? 0 : -1}" aria-label="${r.desc[k]} · ${money(r.vals[k])}" style="left:${px(k)}%;width:${n > 1 ? 100 / (n - 1) : 15}%;--y:${py(r.vals[k])}%;--z:${py(prev[k] ?? 0)}%"><span class="pt"></span>${ver && prev[k] !== undefined ? '<span class="pt ghost"></span>' : ''}</button>`).join('');
  const mes = r.p === 2 && n > 10, cada = n > 16 ? 2 : 1;
  const x = r.labels.map((l, k) => mes ? (k && (k + 1) % 5 || k > 29 ? '' : [l, 0]) : (n - 1 - k) % cada ? '' : [l, (n - 1 - k) / cada % 2]).map((e, k) => e && `<span class="xlabel ${e[1] ? 'odd' : ''}" style="left:${px(k)}%">${e[0]}</span>`).join('');
  return `<div class="charthold"><div class="graph" role="group" aria-label="${metrics[r.k]} en pesos chilenos. Usa las flechas para recorrer el gráfico.">${grilla}
 <svg preserveAspectRatio="none" viewBox="0 0 800 220" aria-hidden="true"><defs><linearGradient id="area" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="var(--line)" stop-opacity=".27"/><stop offset="100%" stop-color="var(--line)" stop-opacity=".01"/></linearGradient></defs>
 ${n > 1 ? `<path d="${path(r.vals)} L800 ${py(0) * 2.2} L0 ${py(0) * 2.2} Z" fill="url(#area)"/>${ver ? trazo(prev, 'previous') : ''}${trazo(r.vals, 'current')}` : ''}</svg>${x}${pts}<span class="tip" hidden></span></div></div>`;
}
function barras(r) {
  const ver = st.prev && r.hayAntes, todos = ver ? [...r.vals, ...r.antes] : r.vals, hi = Math.max(...todos, 0), lo = Math.min(...todos, 0), ran = hi - lo || 1;
  const riel = v => `<div class="riel">${v ? `<i style="left:${100 * (Math.min(v, 0) - lo) / ran}%;width:max(3px,${100 * Math.abs(v) / ran}%)"></i>` : ''}</div>`;
  return `<div class="barras" role="group" aria-label="${metrics[r.k]} de ${r.range}">${r.desc.map((d, k) => `<div class="barra"><span class="nom">${esc(d)}</span><div class="tramo">${riel(r.vals[k])}<b>${money(r.vals[k])}</b></div>${ver ? `<div class="tramo antiguo">${riel(r.antes[k])}<span>${money(r.antes[k])}</span></div>` : ''}</div>`).join('')}</div>`;
}
function grafico(r) {
  const b = r.forma === 'barras', cual = r.vivo ? 'hoy' : 'del día';
  const titulo = r.forma === 'horas' ? 'Ventas por hora' : b ? (r.k === 3 ? 'Balance ' + (r.vivo ? 'de hoy' : 'del día') : metrics[r.k] + ' ' + (r.vivo ? 'de ' : '') + cual) : r.k === 3 ? 'Evolución del balance' : 'Evolución de ' + metrics[r.k].toLowerCase();
  const pie = b ? 'Total del día, sin detalle por hora' : r.forma === 'horas' ? 'Acumulado por hora' : r.p === 3 ? 'Totales mensuales' : 'Totales diarios', cl = b ? ' class="cuadro"' : '';
  return `<section class="card chart"><div class="sectionhead"><h3>${titulo}</h3><button type="button" class="iconbtn" data-a="csv" title="Descargar cifras" aria-label="Descargar cifras">${I('Download', 18)}</button></div>
 <div class="leg"><span${cl}><b></b>${r.range}</span>${r.hayAntes ? `<button type="button"${cl} aria-pressed="${st.prev}" data-a="prev" title="Mostrar u ocultar la comparación"><b></b>${r.prior}</button>` : '<span>Sin datos anteriores para comparar</span>'}</div>
 ${b ? barras(r) : plot(r)}<div class="chartfoot"><span>${pie} · CLP</span><button type="button" class="textbtn" data-a="data">${I('TableProperties', 16)} Ver cifras</button></div></section>`;
}
function destaca(b) {
  const k = +b.dataset.point, r = rango(), g = b.closest('.graph'), t = g.querySelector('.tip'), ver = st.prev && r.hayAntes && r.antes[k] !== undefined;
  g.querySelectorAll('.hover').forEach(o => o.classList.remove('hover')); b.classList.add('hover');
  t.innerHTML = `<div>${r.desc[k]}<b>${money(r.vals[k])}</b></div>${ver ? `<div>${r.prevDesc[k]}<b>${money(r.antes[k])}</b></div>` : ''}`;
  t.hidden = false;
  t.style.left = Math.max(-35, Math.min(g.clientWidth - t.offsetWidth + 4, parseFloat(b.style.left) / 100 * g.clientWidth - t.offsetWidth / 2)) + 'px';
  t.style.top = parseFloat(b.style.getPropertyValue('--y')) < 47 ? '54%' : '-6px';
}
const apaga = g => { g.querySelector('.tip').hidden = true; g.querySelectorAll('.hover').forEach(b => b.classList.remove('hover')); };

/* ---------- Bloques ---------- */
const ONDAS = Array.from({ length: 26 }, (_, j) => `<path d="M-20 ${170 + 4 * j}C280 ${60 + j * 15} 315 ${290 + j * 2} 483 ${145 + j * 4} S740 ${-170 + j * 9} 885 ${-35 + j * 3} S1130 ${210 + j * 4} 1250 ${14 + j * 6}" fill="none" stroke="white" stroke-width="1"/>`).join('');
const diaAnterior = () => largo[semDe(hoy)] + ' anterior';
function hero(set) {
  const h = actual(set), v = h[0], old = anterior(set)[0], partes = set.map(i => actual([i])[0]);
  const txt = !v ? 'Aún no hay ventas registradas hoy' : (old ? 'vs. ' : 'Sin ventas el ') + diaAnterior() + ' hasta las ' + D.hora;
  return `<section class="hero" aria-label="Ventas de hoy"><svg class="ripples" viewBox="0 0 1200 200" preserveAspectRatio="none" aria-hidden="true">${ONDAS}</svg>
 <div class="heroTotal"><span class="heroLabel">${I('ShoppingBag', 19)} Ventas de hoy</span><b class="num">${money(v)}</b><div class="comparison">${v && old ? delta(v, old) : ''}<span>${txt}</span></div></div>
 <div class="share"><div class="line"><strong>Participación en ventas</strong><span>${plural(ent(h[3]), 'ticket', 'tickets').replace(/^1 tickets$/, '1 ticket')}</span></div>
 <div class="split">${v ? set.map((i, k) => partes[k] ? `<span style="width:${100 * partes[k] / v}%;background:${color(i)}"></span>` : '').join('') : ''}</div>
 <div class="shareInfo ${set.length > 2 ? 'varios' : ''}">${set.map((i, k) => `<button type="button" data-a="local:${i}"><i style="background:${color(i)}"></i><span>${esc(nombre(i))}</span><b>${v ? pct(partes[k], v) : '—'}</b></button>`).join('')}</div></div></section>`;
}
function semana(i) {
  const nums = Array.from({ length: 7 }, (_, k) => dia(i, hoy - 6 + k)[0]), max = Math.max(...nums, 1);
  return `<div class="semana" role="group" aria-label="Ventas de los últimos 7 días">${nums.map((v, k) => { const d = hoy - 6 + k; return `<button type="button" data-a="dia:${i}:${d}" aria-label="${dateStr(d)}, ventas ${money(v)}"><span class="rail"><span style="height:${Math.max(3, 100 * v / max)}%"></span></span><small>${dow[semDe(d)].slice(0, 2)}</small><span class="pop">${dateStr(d)} · ${money(v)}</span></button>`; }).join('')}</div>`;
}
const nombres = ps => { const n = ps.map(u => esc(u.nombre.trim().split(/\s+/)[0])); return n.length > 2 ? n[0] + ' y ' + (n.length - 1) + ' más' : n.join(' y ') || 'Sin personal en turno'; };
function tarjeta(i) {
  const r = actual([i]), v = anterior([i])[0], ps = personas(i), n = pendientes([i], false).length;
  const ventas = !D.ve.ventas ? '' : `<div class="venta"><div class="hoy"><small>Ventas de hoy</small><b class="num">${money(r[0])}</b><div class="vcomp">${!r[0] ? '<small>Sin ventas todavía</small>' : v ? delta(r[0], v) + ' <small>vs. hace 7 días</small>' : '<small>Sin ventas hace 7 días</small>'}</div></div>${semana(i)}</div>
 <div class="details">${[['Tickets', ent(r[3])], ['Ticket promedio', ticket(r)], ['Ventas del mes', money(rango(2, [i], 0, true).now[0])]].map(([k, t]) => `<div><small>${k}</small><strong>${t}</strong></div>`).join('')}</div>`;
  return `<article class="card shop" style="--shop:${color(i)}"><div class="storeline">${flag(i)}<div class="grow"><h3>${esc(nombre(i))}</h3>${badge(i)}</div><a class="outline" href="negocio_panel.php?id=${i}" aria-label="Ver panel de ${esc(nombre(i))}">Ver panel</a></div>
 ${ventas}
 <div class="shopfoot"><button type="button" class="shift" data-a="local:${i}"><span class="crew">${ps.slice(0, 2).map(av).join('')}</span><span>${D.ve.personal ? nombres(ps) : 'Ver detalle'}<small>${D.ve.caja ? cajasTxt(cajas(i).length) : ''}</small></span></button>
 ${n ? `<button type="button" class="incidencia" data-a="pendientes:${i}">${I('CircleAlert', 15)} ${plural(n, 'pendiente', 'pendientes')}</button>` : `<span class="ok">${I('CheckCheck', 17)} Al día</span>`}</div></article>`;
}
const compara = (r, k) => r.p === 0 && k ? (r.old[1] || r.old[2] || r.old[0] ? `<span class="neutral antes">Hace 7 días<br>${money(met(r.old, k))}</span>` : '') : delta(met(r.now, k), met(r.old, k), k === 1 || k === 2);

/* La página, por partes: al actualizar solo se reemplaza lo que de verdad cambió. */
function partes() {
  const set = campos(), t = set.length, av = pendientes(), n = av.length, tur = sum(set, i => personas(i).length), ms = [0, 1, 2, 3].filter(k => D.ve[permiso[k]]);
  const p = {
    cabeza: `<div class="greet line"><div><h1><span id="iniSaludo"></span>, ${esc(NOMBRE)}</h1><div class="cuando"><span class="muted" id="iniFecha"></span><span id="iniFresco" class="fresco"></span></div></div><div class="actions">${selector()}${campana()}</div></div>`,
    hero: t > 1 && D.ve.ventas ? hero(set) : '',
    negocios: !activos.length ? `<section class="card" style="padding:22px"><div class="empty" style="color:var(--dim)">${I('Store', 27)}<strong>No hay negocios activos</strong><small>Crea o activa uno para ver aquí sus ventas.</small><a class="textbtn" href="negocios.php">Ir a Negocios</a></div></section>`
      : `<div class="sectionhead"><h2>${activos.length + inactivos.length > 1 ? 'Mis negocios' : 'Mi negocio'}</h2>${D.ve.personal ? `<button type="button" data-a="equipo" class="textbtn">${I('Users', 17)} ${tur} en turno</button>` : ''}</div>
 <div class="duo ${t === 1 ? 'one' : ''}">${set.map((i, k) => t > 1 && t % 2 && k === t - 1 ? `<div class="one ancho">${tarjeta(i)}</div>` : tarjeta(i)).join('')}</div>`,
    inactivos: st.scope < 0 ? inactivos.map(x => `<a class="ficha" href="negocio_panel.php?id=${x.id}" style="margin-top:14px">${flag(x.id)}<span class="grow"><strong>${esc(x.nombre)}</strong><small>Inactivo · Consultar historial</small></span>${I('ChevronRight', 18)}</a>`).join('') : '',
    finanzas: '', equipo: '',
    herramientas: D.ve.herramientas ? `<div class="sectionhead"><h2>Herramientas</h2></div><div class="quick">${tools.map(([ic, x, u]) => `<a href="${u}">${I(ic, 20)}${x}</a>`).join('')}</div>` : ''
  };
  if (activos.length && ms.length) {
    const r = rango();
    p.finanzas = `<div class="sectionhead yearhead"><h2>Resumen financiero</h2><div class="line yrctrl">${segments()}${yearSel()}</div></div>
 <div class="finance">${grafico(r)}<section class="card sums"><div class="sectionhead"><h3>Resultados del período</h3><button type="button" class="iconbtn" data-a="finanzas" title="Detalle y qué incluye" aria-label="Ver detalle y qué incluye cada cifra">${I('ChartPie', 19)}</button></div>
 <small>${r.range} · CLP</small><div class="opts">${ms.map(k => `<button type="button" class="sumline sl${k}" data-a="metric:${k}" aria-pressed="${k === st.metric}"><span class="metricIcon">${I(mic[k], 18)}</span><span class="grow">${metrics[k]}<strong>${money(met(r.now, k))}</strong></span>${compara(r, k)}</button>`).join('')}</div></section></div>`;
  }
  if (activos.length) p.equipo = `<div class="duo team">${D.ve.personal ? `<section class="card staff"><div class="sectionhead"><h3>Personal en turno</h3><a href="asistencia_planilla.php" class="textbtn">Ver turnos</a></div>${teamList(set, 5)}</section>` : ''}
 <section class="card todo"><div class="sectionhead"><h3>Requiere atención ${n ? `<span class="count">${n}</span>` : ''}</h3>${n ? '<button type="button" data-a="pendientes" class="textbtn">Ver todo</button>' : ''}</div>${listaAvisos(av, 4)}</section></div>`;
  return p;
}

const tablero = $('#tablero'), puesto = {};
const caja = $('.main-scroll') || document.scrollingElement;
/* Cómo volver a encontrar un control después de redibujar su bloque, para no perder el foco. */
const senal = e => ['data-a', 'data-s', 'data-point', 'href'].filter(a => e.hasAttribute(a)).map(a => `[${a}="${CSS.escape(e.getAttribute(a))}"]`)[0];
function render() {
  const p = partes(), y = caja.scrollTop, foco = tablero.contains(document.activeElement) ? document.activeElement : null, punto = tablero.querySelector('.hit.hover');
  const clave = foco && senal(foco), marcado = punto && punto.dataset.point;
  if (!tablero.querySelector('[data-b]')) tablero.innerHTML = Object.keys(p).map(b => `<div data-b="${b}"></div>`).join('');
  let cambio = false;
  for (const b in p) if (puesto[b] !== p[b]) { tablero.querySelector(`[data-b="${b}"]`).innerHTML = puesto[b] = p[b]; cambio = true; }
  reloj(); frescura();
  if (!cambio) return;
  caja.scrollTop = y;
  if (foco && !foco.isConnected && clave) { const e = tablero.querySelector(clave); if (e) e.focus({ preventScroll: true }); }
  if (punto && !punto.isConnected) { const e = tablero.querySelector(`.hit[data-point="${marcado}"]`); if (e) destaca(e); }
}

/* ---------- Ventanas ---------- */
const infoFin = r => lineas([
  ...(D.ve.ventas ? [['Ventas', money(r.now[0])]] : []), ...(D.ve.compras ? [['Compras', '− ' + money(r.now[1])]] : []), ...(D.ve.gastos ? [['Gastos', '− ' + money(r.now[2])]] : []),
  ...(D.ve.balance ? [['Balance', money(met(r.now, 3))]] : []), ...(D.ve.ventas ? [['Tickets', ent(r.now[3])], ['Ticket promedio', ticket(r.now)]] : [])]);
function contenidoFin() {
  const r = rango(), c = campos();
  return `<p class="muted">${r.range}${r.vivo ? ' · Hasta las ' + D.hora : ''} · CLP</p>${infoFin(r)}
 <p class="hint"><strong>Ventas:</strong> por la fecha y hora en que se hizo cada una. Incluye las cajas que siguen abiertas y las ventas ya regularizadas. No incluye las anuladas ni las que faltan por regularizar. Ingresos suma por cierre de caja, así que puede mostrar otra cifra.</p>
 <p class="hint"><strong>Compras:</strong> facturas registradas, por su fecha. La transferencia con que se pagan no se suma otra vez. No registres ese pago como gasto: quedaría contado dos veces.</p>
 <p class="hint"><strong>Gastos:</strong> los registrados en Gastos, por su fecha. <strong>Balance:</strong> ventas menos compras y gastos; no es la ganancia.</p>
 <p class="hint"><strong>Comparación:</strong> las ventas del período en curso se comparan hasta esta misma hora; las compras y los gastos, por día completo.${inactivos.length ? ' No se incluyen los negocios inactivos.' : ''}</p>
 ${c.length > 1 ? `<h4>Detalle por negocio</h4>${c.map(i => `<details><summary>${tag(i)}</summary>${infoFin(rango(st.period, [i]))}</details>`).join('')}` : ''}`;
}
function detalle(i) {
  const h = actual([i]), hoyTxt = [];
  if (D.ve.ventas) hoyTxt.push(['Ventas de hoy', money(h[0])], [diaAnterior().replace(/^./, c => c.toUpperCase()) + ' a esta hora', money(anterior([i])[0])], ['Tickets', ent(h[3])], ['Ticket promedio', ticket(h)]);
  if (D.ve.caja) hoyTxt.push(['Cajas abiertas', cajas(i).join(', ') || 'Ninguna']);
  return `<div class="line">${tag(i)} ${badge(i)}</div><h4>Hoy · ${D.hora}</h4>${lineas(hoyTxt)}
 ${D.ve.personal ? `<h4>Personal en turno</h4>${teamList([i])}` : ''}<h4>${mesLargo[mesDe(hoy)].replace(/^./, c => c.toUpperCase())} de ${anioDe(hoy)}</h4>${infoFin(rango(2, [i], 0, true))}<h4>Pendientes</h4>${listaAvisos(pendientes([i], false))}<a class="prim full" href="negocio_panel.php?id=${i}">Abrir panel del negocio</a>`;
}
const tabla = r => `<p class="muted">${r.forma === 'horas' ? 'Importes acumulados' : r.forma === 'barras' ? 'Totales del día' : 'Importes'} en pesos chilenos.</p><div class="tablewrap"><table><thead><tr><th>${r.forma === 'barras' ? 'Detalle' : 'Fecha'}</th><th>${r.forma === 'barras' ? r.range : 'Actual'}</th>${r.hayAntes ? `<th>${r.forma === 'barras' ? r.prior : 'Anterior'}</th>` : ''}</tr></thead><tbody>${r.desc.map((d, k) => `<tr><th>${esc(d)}</th><td>${money(r.vals[k])}</td>${r.hayAntes ? `<td>${r.antes[k] !== undefined ? money(r.antes[k]) : '—'}</td>` : ''}</tr>`).join('')}</tbody></table></div>`;
function descargar() {
  const r = rango(), b = r.forma === 'barras', donde = st.scope < 0 ? 'Todos' : nombre(st.scope);
  const filas = [['Negocio', b ? 'Detalle' : 'Fecha', metrics[st.metric] + ' (CLP)', 'Comparación', 'Anterior (CLP)'],
    ...r.desc.map((d, k) => [donde, d + (b ? ' · ' + r.range : ''), Math.round(r.vals[k]), r.hayAntes ? (b ? r.prior : r.prevDesc[k] || '') : '', r.hayAntes && r.antes[k] !== undefined ? Math.round(r.antes[k]) : ''])];
  const celda = v => /[;"\n]/.test(v) ? '"' + String(v).replace(/"/g, '""') + '"' : v;
  const url = URL.createObjectURL(new Blob(['\ufeff' + filas.map(f => f.map(celda).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' })), a = document.createElement('a');
  a.href = url; a.download = 'Minimark-' + metrics[st.metric] + '-' + D.ref + '.csv'; a.click(); setTimeout(() => URL.revokeObjectURL(url), 1500);
}
const d = $('#panel'), inside = $('#inside'); let pila = [], origen = null;
function hide() {
  if (d.open) d.close();
  inside.innerHTML = ''; pila = [];
  if (origen) { const b = tablero.querySelector(`[data-a="${origen}"]`); if (b) b.focus({ preventScroll: true }); origen = null; }
}
function modal(titulo, html, act) {
  if (!d.open) { pila = []; origen = act; }
  if (pila[pila.length - 1] !== act) pila.push(act);
  $('#heading').textContent = titulo; $('#back').hidden = pila.length === 1; inside.innerHTML = html;
  if (!d.open) d.showModal();
  inside.scrollTop = 0; $('#exit').focus({ preventScroll: true });
}
function action(value) {
  const [act, arg, z] = value.split(':'), i = Number(arg), pop = (n, h) => modal(n, h, value);
  switch (act) {
    case 'year': if (i !== st.year) actualizar(i); return;
    case 'metric': case 'period': case 'scope': st[act] = i; recordar(); render(); return;
    case 'prev': st.prev = !st.prev; recordar(); render(); return;
    case 'refrescar': actualizar(); return;
    case 'cerrar': hide(); return;
    case 'back': pila.pop(); action(pila[pila.length - 1] || 'cerrar'); return;
    case 'local': pop(nombre(i), detalle(i)); return;
    case 'finanzas': pop('Resumen financiero', contenidoFin()); return;
    case 'data': pop(metrics[st.metric] + ' en detalle', tabla(rango())); return;
    case 'csv': descargar(); return;
    case 'equipo': pop('Personal en turno', teamList()); return;
    case 'pendientes': pop('Requiere atención', listaAvisos(arg === undefined ? pendientes() : pendientes([i], false))); return;
    case 'aviso': {
      const a = D.avisos.find(k => k.id === arg);
      if (a) pop(a.nombre, tag(a.negocio) + '<p class="muted">' + esc(a.detalle) + '</p>' + lineas(a.datos) + `<a class="prim full" href="${esc(a.url)}">Ir a ${esc(a.area)}</a>`);
      else modal('Pendiente resuelto', '<p class="muted">Este pendiente ya no está en la lista.</p>', value);
      return;
    }
    case 'dia': {
      const n = +z, r = dia(i, n);
      pop(dow[semDe(n)] + ' ' + dateStr(n) + ' · ' + nombre(i), lineas([['Ventas', money(r[0])], ['Tickets', ent(r[3])], ['Ticket promedio', ticket(r)]]) + '<p class="hint">' + (n === hoy ? 'Hoy, hasta las ' + D.hora + '.' : 'Día completo.') + '</p>');
    }
  }
}

/* ---------- Actualización sin recargar ---------- */
let enCurso = null, intento = Date.now(), problema = '';
const partesHora = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Santiago', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
const texto = (id, v) => { const e = $(id); if (e && e.textContent !== v) e.textContent = v; };
/* La hora es la del servidor (Chile), aunque el reloj del equipo esté corrido. */
function reloj() {
  const o = {}; partesHora.formatToParts(Date.now() + desfase).forEach(x => { o[x.type] = x.value; });
  const n = num(`${o.year}-${o.month}-${o.day}`), h = +o.hour, dd = largo[semDe(n)];
  texto('#iniSaludo', h < 12 ? 'Buenos días' : h < 20 ? 'Buenas tardes' : 'Buenas noches');
  texto('#iniFecha', `${dd[0].toUpperCase() + dd.slice(1)} ${diaDe(n)} de ${mesLargo[mesDe(n)]} de ${anioDe(n)} · ${o.hour}:${o.minute}`);
  return n;
}
function frescura() {
  const e = $('#iniFresco'); if (!e) return;
  const cuando = (reloj() === hoy ? '' : dateStr(hoy) + ' ') + D.hora;
  const html = (problema === 'sesion' ? `Tu sesión se cerró. Datos de las ${cuando}. <a href="login.php">Iniciar sesión</a>`
    : problema ? `${navigator.onLine ? 'No se pudo actualizar' : 'Sin conexión'}. Datos de las ${cuando}` : `Actualizado a las ${cuando}`);
  const foco = e.contains(document.activeElement) && document.activeElement.dataset.a;
  e.className = 'fresco' + (problema ? ' aviso' : '');
  e.innerHTML = `<span role="status">${html}</span><button type="button" data-a="refrescar" class="${enCurso ? 'girando' : ''}" title="Actualizar ahora" aria-label="Actualizar ahora">${I('RotateCcw', 14)}</button>`;
  if (foco) e.querySelector('button').focus({ preventScroll: true });
}
async function actualizar(anio) {
  const cambiaAnio = anio !== undefined;
  if (enCurso) { if (!cambiaAnio) return; enCurso.abort(); }
  const c = enCurso = new AbortController(), reloj = setTimeout(() => c.abort(), ESPERA);
  intento = Date.now();
  const fin = tablero.querySelector('.finance'); if (cambiaAnio && fin) fin.classList.add('espera');
  frescura();
  let error = '';
  try {
    /* Sin año pedido: el mismo que se mira; si es el actual, 0, para que pase solo al nuevo en Año Nuevo. */
    const pide = cambiaAnio ? anio : st.year === anioDe(hoy) ? 0 : st.year;
    const r = await fetch('home_datos.php?anio=' + pide, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' }, signal: c.signal });
    if (r.status === 403) { location.reload(); return; }   // cambió el tipo de cuenta
    if (r.status === 401) error = 'sesion';
    else if (!r.ok) error = 'servidor';
    else { const datos = await r.json(); if (enCurso === c) recibir(datos); }
  } catch (e) { error = 'red'; }
  clearTimeout(reloj);
  if (enCurso !== c) return;                               // otra petición más nueva tomó su lugar
  enCurso = null; problema = error;
  if (cambiaAnio) { delete puesto.finanzas; recordar(); }  // quita la espera y, si falló, vuelve al año anterior
  render();
}
let pulso = null;
function latido() {
  const eraHoy = reloj();
  if (eraHoy !== hoy && !problema && Date.now() - intento > AL_VOLVER || Date.now() - intento >= CADA) actualizar();
}
function visible() {
  clearInterval(pulso); pulso = null;
  if (document.hidden) return;                             // pestaña inactiva: no consulta nada
  pulso = setInterval(latido, 10000);
  reloj();
  if (problema || Date.now() - intento >= AL_VOLVER) actualizar();
}
document.addEventListener('visibilitychange', visible);
window.addEventListener('pageshow', e => { if (e.persisted) visible(); });
window.addEventListener('online', () => { if (problema && !document.hidden) actualizar(); });

/* Filtros: se conservan en esta pestaña al ir a otra pantalla y volver (el año no). */
const LLAVE = 'inicio-admin-' + inicial.usuario;
function recordar() { try { sessionStorage.setItem(LLAVE, JSON.stringify({ period: st.period, metric: st.metric, scope: st.scope, prev: st.prev })); } catch (e) { /* sin almacenamiento */ } }
try {
  const g = JSON.parse(sessionStorage.getItem(LLAVE)) || {};
  if ([0, 1, 2, 3].includes(g.period)) st.period = g.period;
  if ([0, 1, 2, 3].includes(g.metric)) st.metric = g.metric;
  if (Number.isInteger(g.scope)) st.scope = g.scope;
  if (typeof g.prev === 'boolean') st.prev = g.prev;
} catch (e) { /* sin almacenamiento */ }

/* ---------- Eventos ---------- */
const zona = $('.inicio');
zona.addEventListener('click', ev => {
  const el = ev.target.closest('[data-a]'); if (el) { action(el.dataset.a); return; }
  if (ev.target === d) { const b = d.getBoundingClientRect(); if (ev.clientX < b.left || ev.clientX > b.right || ev.clientY < b.top || ev.clientY > b.bottom) hide(); }
  const o = ev.target.closest('[data-point]'); if (o) destaca(o);
});
zona.addEventListener('change', e => { if (e.target.dataset.s) action(e.target.dataset.s + ':' + e.target.value); });
zona.addEventListener('keydown', e => {
  const b = e.target.closest('[data-point]'); if (!b) return;
  const l = [...b.parentNode.querySelectorAll('.hit')], k = +b.dataset.point, j = { ArrowLeft: k - 1, ArrowRight: k + 1, Home: 0, End: l.length - 1 }[e.key];
  if (j === undefined) return;
  e.preventDefault(); const s = l[Math.max(0, Math.min(l.length - 1, j))]; b.tabIndex = -1; s.tabIndex = 0; s.focus();
});
for (const t of ['pointerover', 'focusin']) zona.addEventListener(t, e => { const b = e.target.closest('[data-point]'); if (b) destaca(b); });
for (const t of ['pointerout', 'focusout']) zona.addEventListener(t, e => { const g = e.target.closest('.graph'); if (g && !g.contains(e.relatedTarget) && e.pointerType !== 'touch') apaga(g); });
d.addEventListener('cancel', e => { e.preventDefault(); hide(); });

recibir(inicial);
render();
visible();
})();
