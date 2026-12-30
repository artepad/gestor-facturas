/* Reportes y sugerencias (ver web/CLAUDE.md). Un solo archivo para el formulario (página de
   vendedoras y ventana del POS), la ampliación de imágenes y el botón "Copiar para Claude".
   No depende de ningún otro script y no deja variables globales: si algo falla aquí, el POS
   sigue funcionando. */
(function () {
  'use strict';
  const API = 'reportes_api.php';
  const LADO = 4000, PIXELES = 4000000, CALIDAD = 0.88, MAX_ORIGEN = 64000000, ESPERA = 60000;
  const esIpad = /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1;
  const esMovil = /Android|iPhone|iPad|iPod/.test(navigator.userAgent) || esIpad;
  const nuevaSolicitud = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
  /* Windows 10 y 11 se presentan igual; los navegadores modernos lo dicen aparte. */
  let windows = '';
  if (navigator.userAgentData && navigator.userAgentData.platform === 'Windows') {
    navigator.userAgentData.getHighEntropyValues(['platformVersion'])
      .then(v => { const n = parseInt(v.platformVersion, 10); windows = n >= 13 ? '11' : n > 0 ? '10' : ''; }).catch(() => {});
  }

  /* ---------- Imágenes ---------- */
  /** Comprueba que sea JPG o PNG de verdad y la deja en JPG, a tamaño legible. */
  function preparar(archivo) {
    return new Promise((listo, falla) => {
      const nombre = archivo.name ? '«' + archivo.name + '»' : 'La imagen';
      if (!/^image\/(jpeg|png)$/.test(archivo.type)) { falla(new Error(nombre + ' no es una imagen JPG o PNG.')); return; }
      const url = URL.createObjectURL(archivo), img = new Image();
      img.onerror = () => { URL.revokeObjectURL(url); falla(new Error('No se pudo abrir ' + nombre + '. Prueba con otra imagen.')); };
      img.onload = () => {
        const w = img.naturalWidth, h = img.naturalHeight;
        URL.revokeObjectURL(url);
        if (w * h > MAX_ORIGEN) { falla(new Error(nombre + ' es demasiado grande.')); return; }
        if (Math.max(w, h) < 30) { falla(new Error(nombre + ' es demasiado pequeña.')); return; }
        const e = Math.min(1, LADO / Math.max(w, h), Math.sqrt(PIXELES / (w * h)));
        const c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(w * e)); c.height = Math.max(1, Math.round(h * e));
        const x = c.getContext('2d');
        x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
        x.imageSmoothingQuality = 'high';
        x.drawImage(img, 0, 0, c.width, c.height);
        c.toBlob(b => {
          c.width = c.height = 0;   // el iPhone no libera la memoria del lienzo por su cuenta
          if (b && b.type === 'image/jpeg') listo({ blob: b, url: URL.createObjectURL(b) });
          else falla(new Error('No se pudo preparar ' + nombre + '.'));
        }, 'image/jpeg', CALIDAD);
      };
      img.src = url;
    });
  }

  /* ---------- Ampliar una imagen ---------- */
  let visor = null, fotos = [], cual = 0;
  function mostrarFoto(n) {
    cual = (n + fotos.length) % fotos.length;
    visor.querySelector('img').src = fotos[cual];
    visor.querySelectorAll('.rp-visor-ir').forEach(b => { b.hidden = fotos.length < 2; });
  }
  function ampliar(urls, n) {
    if (!visor) {
      visor = document.createElement('dialog');
      visor.className = 'rp-visor'; visor.setAttribute('aria-label', 'Imagen ampliada');
      visor.innerHTML = '<button type="button" class="rp-visor-x" aria-label="Cerrar">×</button><button type="button" class="rp-visor-ir" data-d="-1" aria-label="Anterior">‹</button>'
        + '<img alt="Imagen ampliada"><button type="button" class="rp-visor-ir" data-d="1" aria-label="Siguiente">›</button>';
      visor.addEventListener('click', e => {
        e.stopPropagation();
        const ir = e.target.closest('.rp-visor-ir');
        if (ir) mostrarFoto(cual + Number(ir.dataset.d)); else if (e.target.tagName !== 'IMG') visor.close();
      });
      visor.addEventListener('keydown', e => {
        e.stopPropagation();
        if (e.key === 'ArrowLeft') mostrarFoto(cual - 1); else if (e.key === 'ArrowRight') mostrarFoto(cual + 1);
      });
      document.body.appendChild(visor);
    }
    fotos = urls; mostrarFoto(n); visor.showModal();
  }
  /** Clic en una miniatura ya guardada: Mis reportes y detalle del administrador. */
  function verGuardada(e) {
    const a = e.target.closest('[data-rp-ver]');
    if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    const todas = Array.from(a.closest('[data-rp-galeria]').querySelectorAll('[data-rp-ver]'));
    ampliar(todas.map(x => x.href), todas.indexOf(a));
  }

  /* ---------- Formulario y Mis reportes ---------- */
  function iniciar(raiz, cerrar) {
    const $ = s => raiz.querySelector(s);
    const form = $('form'), minis = $('[data-rp-minis]'), error = $('[data-rp-error]'), mios = $('[data-rp-panel="mios"]');
    const enviar = form.querySelector('[type=submit]'), archivos = $('[data-rp-archivos]'), camara = $('[data-rp-camara]');
    const max = Number(raiz.dataset.max), enPos = raiz.dataset.pos === '1';
    const icono = n => $('[data-rp-iconos]').content.querySelector(`[data-i="${n}"]`).innerHTML;
    let token = raiz.dataset.token, solicitud = nuevaSolicitud(), imagenes = [], reemplaza = null, preparando = 0, enviando = false;

    function avisar(texto, enlace) {
      error.textContent = texto || ''; error.hidden = !texto;
      if (enlace) {
        const a = document.createElement('a');
        a.href = 'login.php'; a.target = '_blank'; a.textContent = 'Iniciar sesión en otra pestaña';
        error.append(' ', a);
      }
      if (texto) error.scrollIntoView({ block: 'nearest' });
    }
    function ver(panel) {
      raiz.querySelectorAll('[data-rp-panel]').forEach(p => { p.hidden = p.dataset.rpPanel !== panel; });
      raiz.querySelectorAll('[data-rp-tab]').forEach(t => t.setAttribute('aria-selected', String((t.dataset.rpTab === 'mios') === (panel === 'mios'))));
      if (panel === 'mios') cargarMios(1);
    }
    function pintarTipo() {
      const problema = form.tipo.value === 'problema';
      $('[data-rp-pregunta]').textContent = problema ? '¿Qué pasó?' : '¿Qué te gustaría mejorar?';
      form.descripcion.placeholder = problema ? 'Cuenta qué estabas haciendo y qué apareció en la pantalla.' : 'Cuenta tu idea y cómo te ayudaría.';
    }
    function pintarBoton() {
      enviar.disabled = enviando || preparando > 0;
      enviar.textContent = enviando ? 'Enviando…' : preparando ? 'Preparando imágenes…' : 'Enviar reporte';
    }
    function pintarImagenes() {
      minis.replaceChildren(...imagenes.map((im, n) => {
        const f = document.createElement('div');
        f.className = 'rp-mini';
        f.innerHTML = `<button type="button" data-rp-a="ampliar" data-n="${n}" title="Ampliar" aria-label="Ampliar imagen ${n + 1}"><img src="${im.url}" alt=""></button>`
          + `<span><button type="button" data-rp-a="cambiar" data-n="${n}" title="Reemplazar" aria-label="Reemplazar imagen ${n + 1}">${icono('cambiar')}</button>`
          + `<button type="button" data-rp-a="quitar" data-n="${n}" title="Quitar" aria-label="Quitar imagen ${n + 1}">${icono('quitar')}</button></span>`;
        return f;
      }));
      const lleno = imagenes.length >= max;
      $('[data-rp-a="subir"]').disabled = $('[data-rp-a="foto"]').disabled = lleno;
    }
    async function agregar(lista) {
      if (enviando) return;
      const cambia = reemplaza; reemplaza = null;
      lista = Array.from(lista);
      if (!lista.length) return;
      avisar('');
      const quedan = cambia ? 1 : max - imagenes.length - preparando;
      let problema = lista.length > quedan ? `Puedes adjuntar hasta ${max} imágenes.` + (quedan > 0 ? ' Se agregaron las primeras.' : '') : '';
      lista = lista.slice(0, Math.max(0, quedan));
      preparando += lista.length; pintarBoton();
      for (const a of lista) {
        try {
          const nueva = await preparar(a), i = cambia ? imagenes.indexOf(cambia) : -1;
          if (i >= 0) { URL.revokeObjectURL(cambia.url); imagenes[i] = nueva; } else imagenes.push(nueva);
        } catch (e) { problema = e.message; }
        preparando--; pintarImagenes(); pintarBoton();
      }
      if (problema) avisar(problema);
    }
    function limpiar() {
      imagenes.forEach(i => URL.revokeObjectURL(i.url));
      imagenes = []; solicitud = nuevaSolicitud();
      form.descripcion.value = ''; form.tipo.value = 'problema';
      pintarTipo(); pintarImagenes(); avisar('');
    }
    async function pedir(url, opciones) {
      const c = new AbortController(), t = setTimeout(() => c.abort(), ESPERA);
      try { return await fetch(url, Object.assign({ credentials: 'same-origin', cache: 'no-store', signal: c.signal }, opciones)); }
      finally { clearTimeout(t); }
    }
    function datos() {
      const d = new FormData();
      const antes = (document.referrer.split(/[?#]/)[0].match(/[a-z0-9_]+\.php$/) || [''])[0];
      const pagina = enPos ? 'pos.php' : /^(herramientas|reportes|login)\.php$/.test(antes) ? '' : antes;
      const p = window.devicePixelRatio || 1;
      for (const [k, v] of Object.entries({ _token: token, solicitud, tipo: form.tipo.value, modulo: form.modulo.value, descripcion: form.descripcion.value.trim(),
        pagina, windows, tactil: navigator.maxTouchPoints > 1 ? '1' : '0', resolucion: Math.round(screen.width * p) + ' × ' + Math.round(screen.height * p) })) d.append(k, v);
      imagenes.forEach((im, n) => d.append('imagenes[]', im.blob, 'imagen-' + (n + 1) + '.jpg'));
      return d;
    }
    async function mandar(reintento) {
      const r = await pedir(API, { method: 'POST', body: datos() });
      const j = await r.json().catch(() => ({}));
      if (r.ok && j.numero) return j;
      if (j.codigo === 'token' && !reintento) {   // la página estuvo abierta mucho rato: se renueva solo
        const t = await pedir(API + '?accion=token').then(x => x.json()).catch(() => ({}));
        if (t.token) { token = t.token; return mandar(true); }
      }
      throw Object.assign(new Error(j.error || 'No se pudo enviar el reporte.'), { sesion: r.status === 401 });
    }

    form.addEventListener('submit', async e => {
      e.preventDefault();
      if (enviando || preparando) return;   // doble clic
      const falta = !form.modulo.value ? ['Elige la sección de Minimark.', form.modulo] : !form.descripcion.value.trim() ? [form.tipo.value === 'problema' ? 'Cuéntanos qué pasó.' : 'Cuéntanos tu idea.', form.descripcion] : null;
      if (falta) { avisar(falta[0]); falta[1].focus(); return; }
      avisar(''); enviando = true; pintarBoton(); form.inert = true;
      try {
        const r = await mandar();
        $('[data-rp-listo]').textContent = 'Reporte ' + r.numero + (r.repetido ? ' ya estaba enviado' : ' enviado');
        limpiar(); ver('listo'); $('[data-rp-listo]').focus({ preventScroll: true });
      } catch (x) {
        /* Lo escrito y las imágenes siguen aquí. La solicitud es la misma: si el envío anterior sí llegó, no se duplica. */
        const red = x.name === 'AbortError' || x instanceof TypeError;
        avisar(red ? (navigator.onLine ? 'El servidor no respondió.' : 'No hay conexión a internet.') + ' Tu reporte sigue aquí: vuelve a presionar «Enviar reporte».'
          : x.sesion ? 'Tu sesión se cerró, pero tu reporte sigue aquí.' : x.message, x.sesion);
      }
      enviando = false; form.inert = false; pintarBoton();
    });

    async function cargarMios(p, boton) {
      if (p === 1) mios.innerHTML = '<div class="rp-vacio">Cargando…</div>'; else boton.disabled = true;
      try {
        const r = await pedir(API + '?accion=mios&p=' + p);
        if (!r.ok) throw Object.assign(new Error(), { sesion: r.status === 401 });
        const h = await r.text();
        if (p === 1) mios.innerHTML = h; else boton.outerHTML = h;
      } catch (x) {
        if (boton) { boton.disabled = false; boton.textContent = 'No se pudo cargar. Reintentar'; return; }
        mios.innerHTML = '<div class="rp-vacio"><strong>No se pudieron cargar tus reportes</strong>'
          + (x.sesion ? '<span>Tu sesión se cerró. <a href="login.php" target="_blank">Iniciar sesión</a></span>' : '<span>Revisa la conexión a internet.</span>') + '<button type="button" class="rp-btn" data-rp-a="mios">Reintentar</button></div>';
      }
    }

    raiz.addEventListener('click', e => {
      verGuardada(e);
      const tab = e.target.closest('[data-rp-tab]');
      if (tab) { ver(tab.dataset.rpTab); return; }
      const b = e.target.closest('[data-rp-a]');
      if (!b) return;
      const n = Number(b.dataset.n);
      switch (b.dataset.rpA) {
        case 'subir': reemplaza = null; archivos.multiple = true; archivos.click(); break;
        case 'foto': reemplaza = null; camara.click(); break;
        case 'cambiar': reemplaza = imagenes[n]; archivos.multiple = false; archivos.click(); break;
        case 'quitar': URL.revokeObjectURL(imagenes[n].url); imagenes.splice(n, 1); pintarImagenes(); avisar(''); break;
        case 'ampliar': ampliar(imagenes.map(i => i.url), n); break;
        case 'otro': ver('nuevo'); form.descripcion.focus(); break;
        case 'mios': ver('mios'); break;
        case 'mas': cargarMios(Number(b.dataset.p), b); break;
        case 'cerrar': cerrar(); break;
      }
    });
    [archivos, camara].forEach(i => i.addEventListener('change', () => { const l = Array.from(i.files); i.value = ''; agregar(l); }));
    form.addEventListener('change', e => { if (e.target.name === 'tipo') pintarTipo(); });

    const zona = $('[data-rp-soltar]'), traeArchivos = e => e.dataTransfer && Array.from(e.dataTransfer.types).includes('Files');
    raiz.addEventListener('dragover', e => { if (traeArchivos(e)) { e.preventDefault(); zona.classList.toggle('encima', !form.hidden); } });
    raiz.addEventListener('dragleave', e => { if (!raiz.contains(e.relatedTarget)) zona.classList.remove('encima'); });
    raiz.addEventListener('drop', e => { if (traeArchivos(e)) { e.preventDefault(); zona.classList.remove('encima'); if (!form.hidden) { reemplaza = null; agregar(e.dataTransfer.files); } } });
    document.addEventListener('paste', e => {
      if (form.hidden || !raiz.offsetParent || !e.clipboardData) return;
      const l = Array.from(e.clipboardData.files).filter(a => a.type.startsWith('image/'));
      /* Word y Excel copian el texto y además una imagen de ese texto: en el cuadro se pega el texto. */
      if (!l.length || (e.target === form.descripcion && e.clipboardData.types.includes('text/plain'))) return;
      e.preventDefault(); reemplaza = null; agregar(l);
    });

    if (esMovil) { $('[data-rp-a="foto"]').hidden = false; $('[data-rp-ayuda]').hidden = true; }
    if (enPos) form.modulo.value = 'ventas';
    pintarTipo(); pintarImagenes();
    return { enfocar() { if (!form.hidden && !esMovil) form.descripcion.focus(); }, reiniciar() { if (form.hidden) ver('nuevo'); } };
  }

  /* ---------- Ventana del POS ---------- */
  function prepararPos(boton) {
    let d = null, panel = null, cargando = false;
    const abierta = () => !!(d && d.open);
    const cuerpo = () => d.querySelector('[data-rp-cuerpo]');
    function crear() {
      d = document.createElement('dialog');
      d.className = 'rp-dialogo'; d.setAttribute('aria-label', 'Reportes y sugerencias');
      d.innerHTML = '<div class="rp-dialogo-cab"><h2 tabindex="-1" autofocus>Reportes y sugerencias</h2><button type="button" data-rp-cerrar aria-label="Cerrar">×</button></div><div data-rp-cuerpo></div>';
      d.addEventListener('click', e => { e.stopPropagation(); if (e.target === d || e.target.closest('[data-rp-cerrar]')) d.close(); });
      /* Las teclas de la caja (F2, F10, Supr, +, flechas…) no deben actuar sobre la venta que quedó detrás. */
      d.addEventListener('keydown', e => e.stopPropagation());
      d.addEventListener('close', () => { const c = document.getElementById('codigo'); if (c) c.focus(); });
      document.body.appendChild(d);
    }
    async function cargar() {
      if (panel || cargando) return;
      cargando = true;
      cuerpo().innerHTML = '<div class="rp-vacio">Cargando…</div>';
      const c = new AbortController(), t = setTimeout(() => c.abort(), 15000);
      try {
        const r = await fetch(API + '?accion=ventana', { credentials: 'same-origin', cache: 'no-store', signal: c.signal });
        if (!r.ok) throw Object.assign(new Error(), { sesion: r.status === 401 });
        cuerpo().innerHTML = await r.text();
        panel = iniciar(cuerpo().querySelector('[data-rp]'), () => d.close());
        if (abierta()) panel.enfocar();
      } catch (x) {
        cuerpo().innerHTML = '<div class="rp-vacio"><strong>No se pudo abrir</strong><span>' + (x.sesion ? 'Tu sesión se cerró. <a href="login.php" target="_blank">Iniciar sesión</a>' : 'Para enviar un reporte se necesita internet. La venta sigue igual.')
          + '</span><button type="button" class="rp-btn">Reintentar</button></div>';
        cuerpo().querySelector('.rp-btn').addEventListener('click', cargar);
      }
      clearTimeout(t); cargando = false;
    }
    /* Con el foco fuera de la ventana (clic en un espacio vacío) la tecla llegaría igual a la caja. */
    window.addEventListener('keydown', e => {
      if (!abierta()) return;
      if (/^F([1-9]|10)$/.test(e.key)) e.preventDefault();   // F5 recargaría la caja
      if (!(e.target.closest && e.target.closest('dialog'))) e.stopImmediatePropagation();
    }, true);
    boton.addEventListener('click', () => {
      const menu = boton.closest('details');
      if (menu) menu.open = false;
      if (!d) crear();
      d.showModal();   // al cerrar no se borra nada: lo escrito sigue ahí al volver a abrir
      if (panel) { panel.reiniciar(); panel.enfocar(); } else cargar();
    });
    boton.hidden = false;
  }

  /* ---------- Detalle del administrador ---------- */
  function prepararFicha(boton) {
    const d = document.querySelector('[data-rp-dialogo]'), texto = d.querySelector('textarea'), listo = document.querySelector('[data-rp-copiado]');
    function mostrar(manual) { d.querySelector('[data-rp-manual]').hidden = !manual; d.showModal(); texto.focus(); texto.select(); texto.scrollTop = 0; }
    boton.addEventListener('click', async () => {
      let ok = true;
      try { await navigator.clipboard.writeText(texto.value); } catch (e) { ok = false; }
      if (!ok) { mostrar(true); return; }
      listo.hidden = false;
      const t = boton.querySelector('span'); t.textContent = 'Copiado';
      setTimeout(() => { t.textContent = 'Copiar para Claude'; }, 2500);
    });
    document.querySelector('[data-rp-vertexto]').addEventListener('click', e => { e.preventDefault(); mostrar(false); });
    d.addEventListener('click', e => { if (e.target === d || e.target.closest('[data-rp-cerrar]')) d.close(); });
    document.querySelector('.rp-admin').addEventListener('click', verGuardada);
    /* "Volver" conserva los filtros de la bandeja, si se vino de ahí. */
    const clave = 'mm_reportes_bandeja', volver = document.querySelector('[data-rp-volver]');
    try {
      const antes = document.referrer && new URL(document.referrer);
      if (antes && antes.origin === location.origin && /\/reportes\.php$/.test(antes.pathname)) sessionStorage.setItem(clave, antes.search);
      volver.href = 'reportes.php' + (sessionStorage.getItem(clave) || '');
    } catch (e) { /* sin almacenamiento: vuelve a la bandeja completa */ }
  }

  if (!window.HTMLDialogElement || !window.fetch || !window.crypto) return;
  const pos = document.getElementById('btnReportes'), suelto = document.querySelector('[data-rp]'), copiar = document.querySelector('[data-rp-copiar]');
  if (pos) prepararPos(pos);
  if (suelto) iniciar(suelto);
  if (copiar) prepararFicha(copiar);
})();
