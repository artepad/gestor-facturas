/**
 * "Agregar factura" (panel_facturas.php): elegir un PDF, imágenes o tomar fotos,
 * revisar las páginas, leerlas con la IA y verificar los datos antes de guardar.
 * La calidad de cada foto se mira aquí mismo con factura-calidad.js, sin IA.
 * Las ventanas están en app/views/facturas/panel.php; el servidor, en
 * FacturaIaController. Ver web/CLAUDE.md, "Facturas: subir imágenes".
 *
 * Las imágenes y los datos viven en memoria hasta que se guarda o se descarta:
 * si algo falla se reintenta sin volver a elegir nada. Las páginas quedan además
 * en un borrador dentro del equipo, por si el celular cierra el navegador al
 * abrir la cámara. Cada juego de páginas
 * lleva una `solicitud`: mientras no cambie, reintentar no vuelve a pagar la
 * lectura ni duplica la factura.
 */
(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var raiz = $('facturaNueva'), botonAbrir = $('btnAbrirAgregar');
  if (!raiz || !botonAbrir) return;

  var MAX_PAGINAS = Number(raiz.dataset.maxPaginas), MAX_BYTES = Number(raiz.dataset.maxBytes);
  // La foto completa se conserva a LADO_ORIGINAL; a la IA va ya recortada, de hasta LADO.
  var LADO = 2000, LADO_ORIGINAL = 2600, CALIDAD = 0.85, MIN_LADO = 300, MAX_PIXELES = 64e6;
  var VIDA_BORRADOR = 24 * 3600 * 1000, ESPERA_LECTURA = 240000, ESPERA_GUARDAR = 60000;
  var VENTANAS = ['ffElegir', 'ffPrevia', 'ffLeyendo', 'ffRevisar'];
  var token = raiz.dataset.token;

  var ventana = null;          // la que está a la vista
  // {foto, ancho, alto, base, giro, corte, auto, aclarar, origen, mini, problema, aceptado}
  // `foto` es la imagen completa (JPG) y no se toca; `base`, su lienzo: solo lo tiene la página a la vista.
  var paginas = [];
  var actual = null;           // página a la vista
  var final = null;            // esa página ya girada, recortada y aclarada
  var pdf = null;              // archivo PDF elegido (si no son imágenes)
  var envio = null;            // {solicitud, archivos, urls, enviado, leido, rojo}
  var turno = 0;               // sube al cancelar: lo que venga de antes se ignora
  var peticion = null, ocupado = false, saliendo = false;
  var zoom = 1, corte = null, confirmarDuplicada = false;
  var confirmados = {};        // campo dudoso -> valor que la persona dio por bueno
  var aMano = false;           // la lectura no fue segura y se completa mirando el papel
  var repetir = null;          // página que reemplaza la próxima foto de la cámara
  var editando = false;
  // Los datos de la factura: [nombre en el servidor, campo en la pantalla, tipo].
  var DATOS = [['proveedor', 'ffProveedor'], ['razon_social', 'ffRazon'], ['rut_emisor', 'ffRut'], ['numero_factura', 'ffNumero'],
    ['fecha', 'ffFecha'], ['total', 'ffTotal', 'monto'], ['razon_social_receptor', 'ffReceptor'], ['rut_receptor', 'ffRutReceptor'],
    ['fecha_vencimiento', 'ffVence'], ['neto', 'ffNeto', 'monto'], ['iva', 'ffIva', 'monto'], ['exento', 'ffExento', 'monto'],
    ['impuestos_adicionales', 'ffImpuestos', 'monto'], ['descuento', 'ffDescuento', 'monto']];
  // Los que hay que confirmar si están en duda (FACTURA_CAMPOS_CRITICOS en el servidor, que es quien manda).
  var CRITICOS = ['proveedor', 'rut_emisor', 'numero_factura', 'fecha', 'total'];
  var PROBLEMAS = {
    borrosa: 'La foto está borrosa. Sujeta firme el celular y enfoca la hoja.',
    oscura: 'Falta luz. Busca un lugar más iluminado.',
    clara: 'La foto está muy clara y no se distinguen los datos.',
    reflejo: 'Hay un reflejo que puede tapar datos.',
    chica: 'La imagen es muy pequeña y puede no leerse bien.',
    lejos: 'La factura se ve lejos o con sombra. Acércate más.',
    cortada: 'Parece que falta una parte de la factura.'
  };
  // Por el sistema y no por la pantalla táctil: hay cajas con computador táctil. El iPad se presenta como Mac.
  var esMovil = /Android|iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);

  // ---------- Ventanas ----------
  function ver(id) {
    ventana = id;
    VENTANAS.forEach(function (v) { $(v).hidden = v !== id; });
    $('ffFondo').hidden = !id;
    if (!id) { botonAbrir.focus({ preventScroll: true }); return; }
    enfocar($(id).querySelector('.ff-principal:not(:disabled), .ff-opcion:not(:disabled)') || $(id));
  }
  function enfocar(el) { if (el && el.offsetParent !== null) el.focus({ preventScroll: true }); }
  function avisar(id, texto) {
    $(id).textContent = texto || '';
    $(id).hidden = !texto;
    if (texto) $(id).scrollIntoView({ block: 'nearest' });
  }
  function hayTrabajo() { return !saliendo && !!(paginas.length || pdf); }

  function pedirCierre() {
    if (!hayTrabajo()) { cerrar(); return; }
    $('ffDescartarFondo').hidden = $('ffDescartar').hidden = false;
    $('ffDescartarNo').focus();
  }
  function seguir() {
    $('ffDescartarFondo').hidden = $('ffDescartar').hidden = true;
    enfocar($(ventana).querySelector('.ff-x'));
  }
  function cerrar() {
    turno++;
    if (peticion) peticion.abort();
    olvidarEnvio();
    borrarBorrador();
    paginas.forEach(function (p) { soltar(p.base); });
    soltar(final);
    paginas = []; actual = final = pdf = corte = repetir = null;
    editando = false;
    ocupar(false);
    $('ffDescartarFondo').hidden = $('ffDescartar').hidden = true;
    ver(null);
  }

  // ---------- Imágenes ----------
  function lienzo(ancho, alto) {
    var c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(ancho)); c.height = Math.max(1, Math.round(alto));
    return c;
  }
  // El iPhone tiene un tope de memoria para lienzos y no los libera solo.
  function soltar(c) { if (c) c.width = c.height = 0; }

  /** Abre la foto derecha, sin sus datos ocultos (ubicación) y a un tamaño razonable. */
  function abrirImagen(archivo) {
    return new Promise(function (listo, falla) {
      var url = URL.createObjectURL(archivo), img = new Image();
      img.onload = function () {
        var w = img.naturalWidth, h = img.naturalHeight;
        if (Math.max(w, h) < MIN_LADO) {
          URL.revokeObjectURL(url);
          falla(new Error('«' + archivo.name + '» es demasiado pequeña para leerla.'));
          return;
        }
        // Se sabe la medida antes de abrirla entera: una foto gigante puede cerrar el navegador.
        if (w * h > MAX_PIXELES) {
          URL.revokeObjectURL(url);
          falla(new Error('La foto es demasiado grande. Usa la cámara en su modo normal.'));
          return;
        }
        var e = Math.min(1, LADO_ORIGINAL / Math.max(w, h)), c = lienzo(w * e, h * e), x = c.getContext('2d');
        x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height);
        x.imageSmoothingQuality = 'high';
        x.drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        img.src = '';
        listo(c);
      };
      img.onerror = function () {
        if (!img.src || img.src === location.href) return;   // la vaciamos nosotros
        URL.revokeObjectURL(url);
        falla(new Error('No se pudo abrir «' + archivo.name + '». Usa una foto JPG o PNG.'));
      };
      img.src = url;
    });
  }
  function girada(c, vueltas) {
    if (!vueltas) return c;
    var deLado = vueltas % 2, r = lienzo(deLado ? c.height : c.width, deLado ? c.width : c.height), x = r.getContext('2d');
    x.translate(r.width / 2, r.height / 2);
    x.rotate(vueltas * Math.PI / 2);
    x.drawImage(c, -c.width / 2, -c.height / 2);
    return r;
  }
  /** Recorte propuesto: solo el papel. null si no hay seguridad. */
  function recorteAutomatico(c) {
    var m = reducida(c, 700), r = FacturaCalidad.hoja(pixeles(m));
    soltar(m);
    return r && ajustarCorte([r[0] * c.width, r[1] * c.height, (r[2] - r[0]) * c.width, (r[3] - r[1]) * c.height], c.width, c.height);
  }
  function reducida(c, lado) {
    var e = Math.min(1, lado / Math.max(c.width, c.height)), m = lienzo(c.width * e, c.height * e), x = m.getContext('2d', { willReadFrequently: true });
    x.imageSmoothingQuality = 'high';
    x.drawImage(c, 0, 0, m.width, m.height);
    return m;
  }
  function pixeles(c) { return c.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, c.width, c.height); }
  /** Deja el recorte en números enteros y dentro de la foto. */
  function ajustarCorte(r, ancho, alto) {
    var x = Math.max(0, Math.round(r[0])), y = Math.max(0, Math.round(r[1]));
    return [x, y, Math.min(ancho - x, Math.round(r[2])), Math.min(alto - y, Math.round(r[3]))];
  }
  /** Empareja la luz: divide cada punto por el brillo del papel a su alrededor. */
  function aclarada(c) {
    var w = c.width, h = c.height, pw = Math.max(8, w / 28 | 0), ph = Math.max(8, h / 28 | 0), i, k;
    var chico = lienzo(pw, ph), q = chico.getContext('2d', { willReadFrequently: true });
    q.drawImage(c, 0, 0, pw, ph);
    var s = q.getImageData(0, 0, pw, ph), o = s.data.slice();
    for (i = 0; i < pw * ph; i++) {
      var X = i % pw, Y = i / pw | 0, n = 0;
      for (var dy = -2; dy < 3; dy++) for (var dx = -2; dx < 3; dx++) {
        var u = X + dx, v = Y + dy;
        if (u < 0 || v < 0 || u >= pw || v >= ph) continue;
        k = (v * pw + u) * 4;
        n = Math.max(n, (o[k] + o[k + 1] + o[k + 2]) / 3);
      }
      s.data[i * 4] = s.data[i * 4 + 1] = s.data[i * 4 + 2] = n;
    }
    q.putImageData(s, 0, 0);
    var r = lienzo(w, h), x = r.getContext('2d', { willReadFrequently: true });
    x.imageSmoothingQuality = 'high';
    x.drawImage(chico, 0, 0, w, h);
    var brillo = x.getImageData(0, 0, w, h).data;
    x.drawImage(c, 0, 0);
    var foto = x.getImageData(0, 0, w, h);
    for (i = 0; i < foto.data.length; i += 4) {
      var g = 250 / Math.max(70, brillo[i]);
      for (k = 0; k < 3; k++) foto.data[i + k] = Math.min(255, foto.data[i + k] * g);
    }
    x.putImageData(foto, 0, 0);
    return r;
  }
  /** La página como va a quedar. Siempre un lienzo nuevo: quien lo pide lo suelta. */
  function componer(p) {
    var g = girada(p.base, p.giro), r = p.corte || [0, 0, g.width, g.height], e = Math.min(1, LADO / Math.max(r[2], r[3]));
    var c = lienzo(r[2] * e, r[3] * e), x = c.getContext('2d', { willReadFrequently: true });
    x.imageSmoothingQuality = 'high';
    x.drawImage(g, r[0], r[1], r[2], r[3], 0, 0, c.width, c.height);
    if (g !== p.base) soltar(g);
    if (p.aclarar) { var a = aclarada(c); soltar(c); c = a; }
    return c;
  }
  /** Asegura que la página tenga su lienzo a mano. */
  function conBase(p) {
    return p.base ? Promise.resolve(p) : abrirImagen(p.foto).then(function (c) { soltar(p.base); p.base = c; return p; });
  }
  function soltarBase(p) { soltar(p.base); p.base = null; }
  function pendiente(p) { return !!p.problema && p.problema !== p.aceptado; }
  function miniatura(c) {
    var m = lienzo(100, 100 * c.height / c.width);
    m.getContext('2d').drawImage(c, 0, 0, m.width, m.height);
    var url = m.toDataURL('image/jpeg', 0.7);
    soltar(m);
    return url;
  }
  /** Lienzo a JPG. Con toDataURL: toBlob espera a que el navegador esté libre y tarda 1 segundo por página. */
  function aJpg(c, calidad) {
    var partes = c.toDataURL('image/jpeg', calidad).split(',');
    if (partes[0].indexOf('image/jpeg') < 0) throw new Error('No se pudo preparar la imagen. Prueba con menos páginas.');
    return new Blob([Uint8Array.from(atob(partes[1]), function (l) { return l.charCodeAt(0); })], { type: 'image/jpeg' });
  }
  /** La página como se envía. */
  function aArchivo(p) {
    return new Promise(function (listo) { setTimeout(listo, 20); }).then(function () { return conBase(p); }).then(function () { // deja girar el indicador
      var c = componer(p), blob = aJpg(c, CALIDAD);
      soltar(c);
      if (p !== actual) soltarBase(p);
      return blob;
    });
  }

  // ---------- Borrador en el equipo ----------
  // Abrir la cámara puede hacer que el celular cierre el navegador para liberar
  // memoria. El borrador es de esta pestaña y de este usuario; se borra al guardar
  // o descartar y, si quedó abandonado, a las 24 horas.
  var clave = null, porGuardar = null;
  try {
    clave = sessionStorage.getItem('ffBorrador') || nuevaSolicitud();
    sessionStorage.setItem('ffBorrador', clave);
  } catch (e) { /* sin almacenamiento: no hay borrador, lo demás funciona */ }

  function almacen(modo, hacer) {
    return new Promise(function (listo) {
      if (!clave) { listo(null); return; }
      try {
        var a = indexedDB.open('minimark-factura', 1);
        a.onupgradeneeded = function () { a.result.createObjectStore('borradores'); };
        a.onerror = a.onblocked = function () { listo(null); };
        a.onsuccess = function () {
          var t = a.result.transaction('borradores', modo), r = hacer(t.objectStore('borradores'));
          t.oncomplete = function () { a.result.close(); listo(r && r.result); };
          t.onabort = function () { a.result.close(); listo(null); };
        };
      } catch (e) { listo(null); }
    });
  }
  function guardarBorrador(ya) {
    clearTimeout(porGuardar);
    if (!paginas.length || saliendo) return;
    if (!ya) { porGuardar = setTimeout(guardarBorrador, 300, true); return; }
    var copia = { usuario: raiz.dataset.usuario, negocio: $('ffNegocio').value, cuando: Date.now(), actual: paginas.indexOf(actual),
      paginas: paginas.map(function (p) { return Object.assign({}, p, { base: null }); }) };
    almacen('readwrite', function (o) { return o.put(copia, clave); });
  }
  function borrarBorrador() {
    clearTimeout(porGuardar);
    $('ffPendiente').hidden = true;
    return almacen('readwrite', function (o) { return o.delete(clave); });
  }
  function buscarBorrador() {
    var mio = null;
    almacen('readwrite', function (o) {
      o.openCursor().onsuccess = function (e) {
        var c = e.target.result;
        if (!c) return;
        var b = c.value;
        if (b.usuario !== raiz.dataset.usuario || Date.now() - b.cuando > VIDA_BORRADOR) c.delete();
        else if (c.key === clave && b.paginas.length) mio = b;
        c.continue();
      };
    }).then(function () {
      if (!mio || ventana) return;
      $('ffPendiente').hidden = false;
      $('ffPendienteNo').onclick = borrarBorrador;
      $('ffPendienteSi').onclick = function () {
        $('ffPendiente').hidden = true;
        $('ffNegocio').value = mio.negocio;
        paginas = mio.paginas;
        ver('ffPrevia');
        limpiarVisor();
        mostrar(paginas[Math.max(0, mio.actual)] || paginas[0]);
      };
    });
  }

  // ---------- Recibir archivos ----------
  function ocupar(si) {
    ocupado = si;
    $('ffPreparando').hidden = !si;
    $('ffPrevia').querySelectorAll('#ffPiePagina button, #ffEditar, #ffDeshacer').forEach(function (b) { b.disabled = si; });
    if (!si && actual) pintarBotones();
  }
  function esPdf(a) { return a.type === 'application/pdf' || /\.pdf$/i.test(a.name); }
  function esImagen(a) { return /^image\//.test(a.type) || /\.(jpe?g|png|heic|heif|webp)$/i.test(a.name); }

  function recibir(lista) {
    var archivos = Array.prototype.slice.call(lista);
    if (!archivos.length || ocupado) return;
    if (ventana === 'ffLeyendo' && paginas.length && !$('ffFalloDoc').hidden) irAPagina(false); // agrega la página que faltaba
    var donde = ventana === 'ffPrevia' ? 'ffPreviaError' : 'ffElegirError';
    if (ventana !== 'ffPrevia' && ventana !== 'ffElegir') return;
    avisar(donde, '');
    if (!Number($('ffNegocio').value)) { avisar(donde, 'Elige un negocio.'); return; }
    if (archivos.every(esImagen)) { agregarImagenes(archivos, null, 'archivo'); return; }
    if (!archivos.every(function (a) { return esPdf(a) || esImagen(a); })) { avisar(donde, 'Formato no compatible. Usa un PDF o imágenes JPG, JPEG o PNG.'); return; }
    if (ventana === 'ffPrevia') { avisar(donde, 'Aquí solo puedes agregar imágenes.'); return; }
    if (!archivos.every(esPdf)) { avisar(donde, 'No se puede mezclar un PDF con imágenes. Elige un PDF o hasta ' + MAX_PAGINAS + ' imágenes.'); return; }
    if (archivos.length > 1) { avisar(donde, 'Sube un solo PDF por factura.'); return; }
    if (!archivos[0].size) { avisar(donde, 'Ese archivo está vacío.'); return; }
    if (archivos[0].size > MAX_BYTES) { avisar(donde, 'El PDF es demasiado grande (máximo 15 MB).'); return; }
    olvidarEnvio();
    pdf = archivos[0];
    leer();
  }

  /** Agrega las imágenes al final o, si se indica, en el lugar de `reemplaza`. */
  function agregarImagenes(archivos, reemplaza, origen) {
    // Si sobran, no entra ninguna: tomar solo las primeras dejaría una factura incompleta sin que se note.
    if (!reemplaza && paginas.length + archivos.length > MAX_PAGINAS) {
      avisar(ventana === 'ffPrevia' ? 'ffPreviaError' : 'ffElegirError', paginas.length
        ? 'Ya tienes ' + paginas.length + (paginas.length > 1 ? ' páginas' : ' página') + ' y el máximo es ' + MAX_PAGINAS + '. No se agregó ninguna imagen.'
        : 'Elegiste ' + archivos.length + ' imágenes y el máximo es ' + MAX_PAGINAS + ' por factura. No se cargó ninguna: elige solo las páginas de una misma factura.');
      return;
    }
    var yo = ++turno, primera = null, problema = '', varias = archivos.length > 1;
    ver('ffPrevia');
    if (!paginas.length) limpiarVisor();
    ocupar(true);
    archivos.reduce(function (cadena, archivo) {
      return cadena.then(function () { return yo === turno ? abrirImagen(archivo) : null; }).then(function (base) {
        if (!base) return;
        if (yo !== turno) { soltar(base); return; }
        var auto = recorteAutomatico(base);
        var p = { ancho: base.width, alto: base.height, base: base, giro: 0, corte: auto, auto: String(auto), aclarar: false, origen: origen };
        try { p.foto = aJpg(base, 0.92); completar(p); } catch (e) { soltar(base); throw e; }
        if (reemplaza) { paginas[paginas.indexOf(reemplaza)] = p; soltarBase(reemplaza); } else paginas.push(p);
        olvidarEnvio();
        if (primera) soltarBase(p); else primera = p;
      }).catch(function (e) { problema = e.message + (varias ? ' Falta esa página: agrégala antes de continuar.' : ''); });
    }, Promise.resolve()).then(function () {
      if (yo !== turno) return;
      ocupar(false);
      if (!paginas.length) { ver('ffElegir'); avisar('ffElegirError', problema); return; }
      return mostrar(primera || actual || paginas[0]).then(function () {
        if (yo !== turno) return;
        guardarBorrador(true);
        avisar('ffPreviaError', problema);
        enfocar($(pendiente(actual) ? 'ffRetomar' : 'ffUsar'));
      });
    });
  }
  /** Miniatura y calidad de la página tal como quedó. Devuelve su lienzo si se va a mostrar. */
  function completar(p, conservar) {
    var c = componer(p);
    p.mini = miniatura(c);
    p.problema = FacturaCalidad.revisar(pixeles(c));
    if (conservar) return c;
    soltar(c);
  }

  // ---------- Cámara ----------
  // Se usa la cámara del propio teléfono: enfoca y expone mejor que una dentro de
  // la página, da la resolución completa y no necesita permisos del sitio.
  function abrirCamara(reemplaza) {
    if (ocupado) return;
    if (!Number($('ffNegocio').value)) { avisar('ffElegirError', 'Elige un negocio.'); return; }
    repetir = reemplaza || null;
    guardarBorrador(true);
    $('ffArchivoCamara').click();
  }
  /** Otra página, o la misma de nuevo, por el mismo camino por el que llegó la que se ve. */
  function pedirPagina(reemplaza) {
    if (ocupado || !actual) return;
    avisar('ffPreviaInfo', '');
    if (actual.origen === 'camara' && esMovil) abrirCamara(reemplaza);
    else $(reemplaza ? 'ffArchivoReemplazo' : 'ffArchivoImagenes').click();
  }

  // ---------- Revisar las páginas ----------
  function limpiarVisor() {
    var l = $('ffLienzo');
    l.width = l.height = 1;
    l.style.width = l.style.height = '1px';
    $('ffVarias').hidden = true;
    $('ffUna').hidden = $('ffProblema').hidden = $('ffAutomatico').hidden = $('ffHerramientas').hidden = $('ffEditar').hidden = true;
    ['ffPreviaError', 'ffPreviaInfo', 'ffCalidad'].forEach(function (id) { avisar(id, ''); });
    terminarRecorte();
  }
  function mostrar(p) {
    var yo = turno;
    ocupar(true);
    return conBase(p).then(function () {
      if (yo !== turno) { if (paginas.indexOf(p) < 0) soltarBase(p); return; }
      paginas.forEach(function (otra) { if (otra !== p) soltarBase(otra); });
      actual = p;
      zoom = 1;
      soltar(final);
      final = completar(p, true);
      dibujar(final);
      ocupar(false);
    }).catch(function (e) {
      if (yo !== turno) return;
      ocupar(false);
      avisar('ffPreviaError', e.message);
    });
  }
  function dibujar(c) {
    var l = $('ffLienzo');
    l.width = c.width; l.height = c.height;
    l.getContext('2d').drawImage(c, 0, 0);
    escalar();
  }
  function escalar() {
    var v = $('ffVisor'), l = $('ffLienzo');
    var e = Math.min((v.clientWidth - 16) / l.width, (v.clientHeight - 16) / l.height) * zoom;
    var cx = (v.scrollLeft + v.clientWidth / 2) / v.scrollWidth, cy = (v.scrollTop + v.clientHeight / 2) / v.scrollHeight;
    l.style.width = l.width * e + 'px'; l.style.height = l.height * e + 'px';
    v.scrollLeft = cx * v.scrollWidth - v.clientWidth / 2;
    v.scrollTop = cy * v.scrollHeight - v.clientHeight / 2;
    $('ffAlejar').disabled = zoom <= 1; $('ffAcercar').disabled = zoom >= 5;
    if (corte) pintarMarco();
  }
  function pintarBotones() {
    var n = paginas.length, i = paginas.indexOf(actual);
    var camara = actual.origen === 'camara', mal = pendiente(actual), otra = camara ? 'Volver a tomar fotografía' : 'Elegir otra imagen';
    $('ffPreviaTit').textContent = n > 1 ? 'Página ' + (i + 1) + ' de ' + n : '¿Se lee bien?';
    avisar('ffCalidad', mal ? PROBLEMAS[actual.problema] : '');
    $('ffProblema').hidden = !mal;
    $('ffUsar').hidden = mal;
    $('ffRetomar').textContent = $('ffOtra').textContent = otra;
    $('ffReemplazar').textContent = camara ? 'Repetir foto' : 'Reemplazar';
    $('ffReemplazar').hidden = mal;   // ya está como botón principal
    $('ffAutomatico').hidden = !actual.corte || String(actual.corte) !== actual.auto;
    $('ffEditar').hidden = false;
    $('ffEditar').setAttribute('aria-expanded', editando);
    $('ffHerramientas').hidden = !editando;
    $('ffRestaurar').disabled = !(actual.giro || actual.corte || actual.aclarar);
    $('ffRecortar').setAttribute('aria-pressed', !!actual.corte);
    $('ffAclarar').setAttribute('aria-pressed', actual.aclarar);
    $('ffUna').hidden = n > 1 || mal;
    $('ffVarias').hidden = n < 2;
    $('ffUsar').textContent = n > 1 ? 'Usar las ' + n + ' páginas' : 'Usar esta imagen';
    $('ffAntes').disabled = i === 0;
    $('ffDespues').disabled = i === n - 1;
    $('ffMinis').replaceChildren.apply($('ffMinis'), paginas.map(function (p, k) {
      var b = document.createElement('button'), img = new Image(), num = document.createElement('span');
      b.type = 'button'; b.className = 'ff-mini' + (pendiente(p) ? ' ff-mini-ojo' : '');
      b.setAttribute('aria-label', 'Página ' + (k + 1) + (pendiente(p) ? ', revisar' : ''));
      b.setAttribute('aria-current', p === actual);
      img.src = p.mini; img.alt = ''; num.textContent = k + 1;
      b.append(img, num);
      b.onclick = function () { if (!ocupado && p !== actual) mostrar(p); };
      return b;
    }));
    if (n < MAX_PAGINAS) {
      var mas = document.createElement('button');
      mas.type = 'button'; mas.className = 'ff-mini ff-mini-mas'; mas.textContent = '+';
      mas.setAttribute('aria-label', 'Agregar otra página');
      mas.onclick = function () { pedirPagina(); };
      $('ffMinis').append(mas);
    }
    var activa = $('ffMinis').querySelector('[aria-current=true]');
    if (activa && n > 1) activa.scrollIntoView({ block: 'nearest', inline: 'nearest' });
  }
  /** Cambia la página a la vista. Deja respirar a la pantalla: aclarar tarda en celulares lentos. */
  function cambiar(hacer) {
    if (ocupado || !actual) return;
    ocupar(true);
    var yo = turno;
    setTimeout(function () {
      if (yo !== turno) return;
      hacer(actual);
      olvidarEnvio();
      mostrar(actual).then(guardarBorrador.bind(null, false));
    }, 30);
  }
  function mover(paso) {
    var i = paginas.indexOf(actual), j = i + paso;
    if (ocupado || j < 0 || j >= paginas.length) return;
    paginas[i] = paginas[j]; paginas[j] = actual;
    olvidarEnvio();
    pintarBotones();
    guardarBorrador();
  }
  function eliminar() {
    if (ocupado || paginas.length < 2) return;
    var i = paginas.indexOf(actual);
    paginas.splice(i, 1);
    soltarBase(actual);
    olvidarEnvio();
    mostrar(paginas[Math.min(i, paginas.length - 1)]).then(guardarBorrador.bind(null, false));
  }
  function acercar(factor) {
    if (corte) return;
    zoom = Math.max(1, Math.min(5, zoom * factor));
    escalar();
  }

  // ---------- Recortar ----------
  function empezarRecorte() {
    if (ocupado) return;
    var g = girada(actual.base, actual.giro);
    zoom = 1;
    corte = actual.corte ? actual.corte.slice() : [0, 0, g.width, g.height];
    $('ffPrevia').classList.add('ff-recortando');
    $('ffPieRecorte').hidden = false; $('ffPiePagina').hidden = true;
    $('ffZoom').hidden = $('ffEditar').hidden = $('ffAutomatico').hidden = true; $('ffMarco').hidden = false;
    dibujar(g);
    if (g !== actual.base) soltar(g);
    enfocar($('ffRecorteListo'));
  }
  function terminarRecorte() {
    corte = null;
    $('ffPrevia').classList.remove('ff-recortando');
    $('ffPieRecorte').hidden = true; $('ffPiePagina').hidden = false;
    $('ffZoom').hidden = false; $('ffMarco').hidden = true;
  }
  function aplicarRecorte(nuevo) {
    var l = $('ffLienzo');
    if (nuevo) {
      nuevo = ajustarCorte(nuevo, l.width, l.height);
      if (nuevo[2] > l.width * 0.99 && nuevo[3] > l.height * 0.99) nuevo = null;
    }
    var igual = String(nuevo) === String(actual.corte);
    terminarRecorte();
    if (igual) { mostrar(actual); return; }
    cambiar(function (p) { p.corte = nuevo; });
  }
  function pintarMarco() {
    var e = $('ffLienzo').clientWidth / $('ffLienzo').width, m = $('ffMarco').style;
    m.left = corte[0] * e + 'px'; m.top = corte[1] * e + 'px';
    m.width = corte[2] * e + 'px'; m.height = corte[3] * e + 'px';
  }
  (function () {
    var marco = $('ffMarco'), inicio = null;
    marco.addEventListener('pointerdown', function (e) {
      if (!corte) return;
      e.preventDefault();
      marco.setPointerCapture(e.pointerId);
      inicio = { id: e.pointerId, x: e.clientX, y: e.clientY, corte: corte.slice(), esquina: e.target.dataset.esquina || '' };
    });
    marco.addEventListener('pointermove', function (e) {
      if (!inicio || !corte || e.pointerId !== inicio.id) return;
      var l = $('ffLienzo'), W = l.width, H = l.height, esc = W / l.clientWidth, min = Math.min(W, H) * 0.12;
      var dx = (e.clientX - inicio.x) * esc, dy = (e.clientY - inicio.y) * esc, r = inicio.corte, q = inicio.esquina;
      function entre(v, a, b) { return Math.max(a, Math.min(b, v)); }
      if (!q) {
        corte = [entre(r[0] + dx, 0, W - r[2]), entre(r[1] + dy, 0, H - r[3]), r[2], r[3]];
      } else {
        var x0 = r[0], y0 = r[1], x1 = r[0] + r[2], y1 = r[1] + r[3];
        if (q[1] === 'o') x0 = entre(x0 + dx, 0, x1 - min); else x1 = entre(x1 + dx, x0 + min, W);
        if (q[0] === 'n') y0 = entre(y0 + dy, 0, y1 - min); else y1 = entre(y1 + dy, y0 + min, H);
        corte = [x0, y0, x1 - x0, y1 - y0];
      }
      pintarMarco();
    });
    ['pointerup', 'pointercancel'].forEach(function (t) { marco.addEventListener(t, function () { inicio = null; }); });
  })();

  // ---------- Hablar con el servidor ----------
  function nuevaSolicitud() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
  }
  function formulario(accion, solicitud) {
    var f = new FormData();
    f.append('_token', token);
    f.append('accion', accion);
    f.append('negocio_id', $('ffNegocio').value);
    f.append('solicitud', solicitud);
    return f;
  }
  /** Siempre termina bien, con lo que respondió el servidor o con {error, codigo: 'red'}. */
  function enviar(datos, espera, alSubir) {
    return new Promise(function (listo) {
      var x = peticion = new XMLHttpRequest();
      function fin(r) { if (peticion === x) peticion = null; listo(r); }
      x.open('POST', 'factura_ia.php');
      x.timeout = espera;
      if (alSubir) x.upload.onload = alSubir;
      x.onload = function () {
        var r = null;
        try { r = JSON.parse(x.responseText); } catch (e) { /* respondió algo que no es de Minimark */ }
        fin(r && typeof r === 'object' ? r : { error: 'El servidor no respondió como se esperaba. Intenta de nuevo.' });
      };
      x.onerror = x.ontimeout = x.onabort = function () { fin({ error: 'No hay conexión.', codigo: 'red' }); };
      x.send(datos);
    });
  }
  /** Lo leído ya no corresponde a lo que hay en pantalla: se borra también en el servidor. */
  function olvidarEnvio() {
    if (!envio) return;
    envio.urls.forEach(function (u) { URL.revokeObjectURL(u); });
    if (envio.enviado && !saliendo) {
      fetch('factura_ia.php', { method: 'POST', body: formulario('descartar', envio.solicitud), keepalive: true }).catch(function () {});
    }
    envio = null;
  }
  /** Tras volver a iniciar sesión en otra pestaña, esta página sigue con la clave vieja. */
  function renovarToken() {
    return fetch('panel_facturas.php', { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
      var nueva = new DOMParser().parseFromString(html, 'text/html').getElementById('facturaNueva');
      if (nueva) token = nueva.dataset.token;
    }).catch(function () {});
  }

  // ---------- Leer ----------
  function pasoActual(n) {
    Array.prototype.forEach.call($('ffPasos').children, function (li, i) { li.className = i < n ? 'ff-ya' : i === n ? 'ff-va' : ''; });
  }
  /** Antes de leer, cada página con problemas se repite o se acepta. */
  function usar() {
    if (ocupado || ventana !== 'ffPrevia') return;
    var mala = paginas.find(pendiente);
    if (mala) mostrar(mala); else leer();
  }
  function leer() {
    // Nada cambió desde la lectura: se muestra la misma, sin volver a pagarla.
    if (envio && envio.leido) { if (envio.rojo) noSirve(envio.leido); else ver('ffRevisar'); return; }
    var yo = ++turno;
    ver('ffLeyendo');
    $('ffEnCurso').hidden = false; $('ffFallo').hidden = true;
    enfocar($('ffCancelarLectura'));
    pasoActual(0);
    prepararEnvio(yo).then(function (listo) {
      if (!listo || yo !== turno) return;
      var datos = formulario('analizar', envio.solicitud);
      envio.archivos.forEach(function (a, i) {
        if (pdf) datos.append('pdf', a, 'factura.pdf'); else datos.append('imagenes[]', a, 'pagina' + (i + 1) + '.jpg');
      });
      envio.enviado = true;
      pasoActual(1);
      return enviar(datos, ESPERA_LECTURA, function () { if (yo === turno) pasoActual(2); }).then(function (r) {
        if (yo !== turno) return;
        if (r.codigo === 'repetida') { noSirve({ lectura: { motivo: 'repetida', titulo: 'Hay una página repetida', mensaje: r.error, pagina: r.pagina } }); return; }
        if (!r.ok) { fallo(r); return; }
        envio.leido = r;
        envio.rojo = r.lectura.estado === 'ilegible' || r.lectura.estado === 'no_factura';
        if (envio.rojo) noSirve(r); else revisar(r);
      });
    }).catch(function (e) { if (yo === turno) fallo({ error: e.message }); });
  }
  function prepararEnvio(yo) {
    if (envio) return Promise.resolve(true);
    var archivos = [], trabajo = pdf
      ? Promise.resolve(archivos.push(pdf.type === 'application/pdf' ? pdf : new Blob([pdf], { type: 'application/pdf' })))
      : paginas.reduce(function (cadena, p) {
          return cadena.then(function () { return yo === turno ? aArchivo(p) : null; }).then(function (b) { if (b) archivos.push(b); });
        }, Promise.resolve());
    return trabajo.then(function () {
      if (yo !== turno) return false;
      envio = { solicitud: nuevaSolicitud(), archivos: archivos, urls: archivos.map(function (a) { return URL.createObjectURL(a); }) };
      return true;
    });
  }
  /** El documento no se puede leer con seguridad, o no es una factura. No es un error: hay que decidir qué hacer con él. */
  function noSirve(r) {
    var l = r.lectura, i = Math.min(l.pagina || 1, paginas.length || 1) - 1, p = pdf ? null : paginas[i];
    var varias = l.motivo === 'varias' || l.motivo === 'repetida', falta = l.motivo === 'falta_pagina', camara = !!p && p.origen === 'camara' && esMovil;
    ver('ffLeyendo');
    $('ffEnCurso').hidden = $('ffFalloRed').hidden = $('ffFalloSesion').hidden = true;
    $('ffFallo').hidden = $('ffFalloDoc').hidden = false;
    $('ffFalloTit').textContent = l.titulo;
    $('ffFalloTexto').textContent = l.mensaje;
    $('ffFalloMini').hidden = !p;
    if (p) { $('ffFalloMini').src = p.mini; $('ffFalloMini').alt = 'Página ' + (i + 1); }
    var revisarPaginas = varias && paginas.length > 1;
    $('ffOtraFoto').textContent = pdf ? 'Elegir otro archivo' : revisarPaginas ? 'Revisar las páginas' : falta ? 'Agregar la página que falta'
      : camara ? 'Volver a tomar fotografía' : 'Reemplazar imagen';
    $('ffOtraFoto').onclick = function () {
      if (pdf) { volver(); return; }
      actual = p;
      if (revisarPaginas) irAPagina(false);
      else if (falta && paginas.length < MAX_PAGINAS) pedirPagina();
      else pedirPagina(p);
    };
    $('ffOtroArchivo').hidden = !camara || varias || falta;
    $('ffOtroArchivo').onclick = function () { actual = p; $('ffArchivoReemplazo').click(); };
    $('ffEditarFoto').hidden = !p || varias || l.motivo === 'no_factura';
    $('ffEditarFoto').onclick = function () { actual = p; irAPagina(true); };
    $('ffAMano').hidden = !r.datos || l.motivo === 'varias';
    $('ffAMano').onclick = function () { envio.rojo = false; revisar(r, true); };
    enfocar($('ffOtraFoto'));
  }
  function irAPagina(editar) {
    editando = editar;
    ver('ffPrevia');
    mostrar(actual);
  }
  function fallo(r) {
    $('ffFalloRed').hidden = false; $('ffFalloDoc').hidden = true;
    var red = r.codigo === 'red', sesion = r.codigo === 'sesion';
    $('ffFalloTit').textContent = red ? 'No hay conexión' : sesion ? 'Tu sesión se cerró' : 'No se pudo leer la factura';
    $('ffFalloTexto').textContent = red ? 'Tu factura sigue aquí. Reintenta cuando vuelva la conexión.'
      : sesion ? 'Tu factura sigue aquí. Inicia sesión y vuelve a esta pestaña para reintentar.' : r.error || 'Intenta de nuevo.';
    $('ffFalloSesion').hidden = !sesion;
    $('ffReintentar').onclick = function () {
      if (!sesion) { leer(); return; }
      this.disabled = true;
      renovarToken().then(function () { $('ffReintentar').disabled = false; if (ventana === 'ffLeyendo') leer(); });
    };
    $('ffEnCurso').hidden = true; $('ffFallo').hidden = false;
    enfocar($('ffReintentar'));
  }
  /** Vuelve a las imágenes, o a elegir archivo si era un PDF. */
  function volver() {
    if (!pdf) { ver('ffPrevia'); if (actual) mostrar(actual); return; }
    olvidarEnvio();
    pdf = null;
    ver('ffElegir');
  }
  function cancelarLectura() {
    turno++;
    if (peticion) peticion.abort();
    olvidarEnvio();
    volver();
  }

  // ---------- Verificar y guardar ----------
  function miles(v) { return String(v || '').replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
  function pesos(v) { return miles(String(Math.round(Number(v) || 0))); }

  function avisarDuplicada(d) {
    confirmarDuplicada = !!d;
    avisar('ffDuplicada', d ? 'Esta factura ya está registrada: del ' + String(d.fecha || '').split('-').reverse().join('-')
      + ', por $' + pesos(d.total) + '. Si la guardas, quedará dos veces.' : '');
    $('ffGuardar').textContent = d ? 'Guardar de todas formas' : 'Guardar factura';
  }
  function mostrarDocumento() {
    var caja = $('ffDoc');
    caja.className = 'ff-doc' + (pdf ? ' ff-doc-pdf' : '');
    if (!pdf) {
      caja.replaceChildren.apply(caja, envio.urls.map(function (u, i) {
        var img = new Image(); img.src = u; img.alt = 'Página ' + (i + 1) + ' de la factura';
        return img;
      }));
      return;
    }
    // Los celulares no muestran un PDF dentro de la página: ahí se abre aparte.
    var adentro = navigator.pdfViewerEnabled !== false && !window.matchMedia('(max-width: 768px)').matches;
    var el = document.createElement(adentro ? 'iframe' : 'a');
    if (adentro) { el.src = envio.urls[0] + '#toolbar=0&view=FitH'; el.title = 'Documento de la factura'; }
    else { el.href = envio.urls[0]; el.target = '_blank'; el.rel = 'noopener'; el.textContent = 'Ver documento'; }
    caja.replaceChildren(el);
  }
  /**
   * Destaca los campos por comprobar, con su motivo. Los principales se confirman
   * ahí mismo o se corrigen; lo corregido lo vuelve a comprobar el servidor al guardar.
   */
  function pintarAvisos(avisos) {
    DATOS.forEach(function (c) {
      var campo = $(c[1]).parentNode, motivo = avisos[c[0]], visto = motivo && confirmados[c[0]] === $(c[1]).value.trim();
      campo.querySelectorAll('.ff-motivo, .ff-confirmar').forEach(function (e) { e.remove(); });
      campo.classList.toggle('ff-dudoso', !!motivo);
      campo.classList.toggle('ff-visto', !!visto);
      $(c[1]).removeAttribute('aria-describedby');
      if (!motivo) return;
      var texto = document.createElement('p');
      texto.className = 'ff-motivo'; texto.id = c[1] + 'Motivo';
      texto.textContent = visto ? '✓ Comprobado' : motivo;
      $(c[1]).setAttribute('aria-describedby', texto.id);
      campo.append(texto);
      if (visto || CRITICOS.indexOf(c[0]) < 0) return;
      var boton = document.createElement('button');
      boton.type = 'button'; boton.className = 'ff-btn ff-confirmar';
      boton.textContent = $(c[1]).value.trim() ? 'Está correcto' : 'No aparece en la factura';
      boton.hidden = !$(c[1]).value.trim() && ['rut_emisor', 'numero_factura'].indexOf(c[0]) < 0; // los demás no pueden quedar vacíos
      boton.onclick = function () { confirmados[c[0]] = $(c[1]).value.trim(); pintarAvisos(avisos); };
      campo.append(boton);
    });
    if (DATOS.slice(6).some(function (c) { return avisos[c[0]]; }) && avisos.total) $('ffMas').open = true;
  }
  function revisar(r, completar) {
    var d = r.datos, l = r.lectura, negocio = $('ffNegocio');
    aMano = !!completar;
    confirmados = {};
    DATOS.forEach(function (c) {
      var v = d[c[0]];
      $(c[1]).value = v === null || v === undefined ? '' : c[2] === 'monto' ? (v < 0 ? '-' : '') + pesos(Math.abs(v)) : v;
    });
    $('ffNotas').value = '';
    $('ffMas').open = false;
    pintarAvisos(l.campos);
    $('ffRevisa').hidden = l.estado === 'correcta';
    $('ffRevisa').firstChild.textContent = aMano ? 'Completa los datos mirando la factura' : l.titulo;
    $('ffRevisa').lastChild.textContent = (aMano ? 'No se pudieron leer con seguridad. Quedará marcada «Revisar».' : [l.mensaje].concat(l.generales).join(' ')).trim();
    var sugerencia = l.sugerencia && l.sugerencia !== d.proveedor ? l.sugerencia : '';
    $('ffSugerencia').hidden = !sugerencia;
    $('ffSugerencia').querySelector('b').textContent = '«' + sugerencia + '»';
    $('ffSugerencia').querySelector('button').onclick = function () {
      $('ffProveedor').value = sugerencia;
      $('ffProveedor').dispatchEvent(new Event('input'));
      $('ffSugerencia').hidden = true;
    };
    if ($('ffNegocioNombre')) $('ffNegocioNombre').textContent = negocio.options[negocio.selectedIndex].text;
    $('ffCambiarFotos').textContent = pdf ? 'Elegir otro archivo' : 'Volver a las imágenes';
    mostrarDocumento();
    ver('ffRevisar');
    $('ffRevisarCuerpo').scrollTop = 0;
    avisar('ffError', '');
    avisarDuplicada(r.duplicada);
  }
  function guardar() {
    var falta = !$('ffProveedor').value.trim() ? ['Escribe el proveedor.', 'ffProveedor']
      : !$('ffFecha').value ? ['Elige la fecha de emisión.', 'ffFecha']
      : !Number($('ffTotal').value.replace(/\D/g, '')) ? ['Escribe el total.', 'ffTotal'] : null;
    avisar('ffError', falta ? falta[0] : '');
    if (falta) { $(falta[1]).focus({ preventScroll: true }); return; }

    var yo = turno, boton = $('ffGuardar'), texto = boton.textContent;
    boton.disabled = true; boton.textContent = 'Guardando…';
    (function intentar(yaRenovo) {
      var datos = formulario('guardar', envio.solicitud);
      datos.append('confirmar_duplicada', confirmarDuplicada ? '1' : '0');
      datos.append('confirmados', JSON.stringify(confirmados));
      datos.append('a_mano', aMano ? '1' : '0');
      DATOS.concat([['notas', 'ffNotas']]).forEach(function (c) { datos.append(c[0], $(c[1]).value.trim()); });
      enviar(datos, ESPERA_GUARDAR).then(function (r) {
        if (yo !== turno) return;
        if (r.ok) { terminar(r.factura_id); return; }
        if (r.codigo === 'sesion' && !yaRenovo) { renovarToken().then(function () { if (yo === turno) intentar(true); }); return; }
        boton.disabled = false; boton.textContent = texto;
        if (r.duplicada) { avisarDuplicada(r.duplicada); return; }
        if (r.codigo === 'revisar') {
          pintarAvisos(r.avisos);
          avisar('ffError', r.mensaje);
          var primero = $(DATOS.find(function (c) { return c[0] === r.pendientes[0]; })[1]);
          primero.parentNode.scrollIntoView({ block: 'center' });
          primero.focus({ preventScroll: true });
          return;
        }
        if (r.codigo === 'vencida') olvidarEnvio();
        avisar('ffError', r.codigo === 'red' ? 'No hay conexión. Tus datos siguen aquí: vuelve a guardar en un momento.'
          : r.codigo === 'sesion' ? 'Tu sesión se cerró. Inicia sesión en otra pestaña y vuelve a guardar aquí.'
          : r.codigo === 'vencida' ? 'Pasó demasiado tiempo desde la lectura. Usa «' + $('ffCambiarFotos').textContent + '» para leerla de nuevo.'
          : r.error || 'No se pudo guardar. Intenta de nuevo.');
      });
    })(false);
  }
  /** Recarga el listado conservando los filtros. Con un enlace, para que no salte el aviso de caja abierta. */
  function terminar(id) {
    saliendo = true;
    borrarBorrador();
    try { sessionStorage.setItem('ffGuardada', id); } catch (e) { /* sin aviso, pero guardada */ }
    var a = document.createElement('a');
    a.href = location.pathname + location.search;
    document.body.append(a);
    a.click();
  }

  // ---------- Botones ----------
  botonAbrir.onclick = function () { avisar('ffElegirError', ''); avisar('ffElegirInfo', ''); ver('ffElegir'); };
  raiz.querySelectorAll('[data-ff-cerrar]').forEach(function (b) { b.onclick = pedirCierre; });
  $('ffDescartarSi').onclick = cerrar;
  $('ffDescartarNo').onclick = seguir;
  $('ffOpcionArchivo').onclick = function () { $('ffArchivo').click(); };
  $('ffOpcionCamara').onclick = function () { avisar('ffElegirError', ''); avisar('ffElegirInfo', ''); abrirCamara(); };
  $('ffOtraPagina').onclick = function () { pedirPagina(); };
  $('ffOtra').onclick = $('ffReemplazar').onclick = $('ffRetomar').onclick = function () { pedirPagina(actual); };
  $('ffUsarIgual').onclick = function () {
    if (ocupado || !actual) return;
    actual.aceptado = actual.problema;
    guardarBorrador();
    if (paginas.length > 1) pintarBotones(); else leer();
  };
  $('ffArchivoCamara').onchange = function () {
    var a = Array.prototype.slice.call(this.files, 0, 1), cual = repetir;
    this.value = ''; repetir = null;
    if (!a.length || ocupado) return;
    agregarImagenes(a, cual && paginas.indexOf(cual) >= 0 ? cual : null, 'camara');
  };
  // Volvió sin foto: se arrepintió, o el teléfono no dejó usar la cámara.
  $('ffArchivoCamara').addEventListener('cancel', function () {
    repetir = null;
    avisar(ventana === 'ffPrevia' ? 'ffPreviaInfo' : 'ffElegirInfo', ventana === 'ffPrevia' ? 'No se tomó la foto. Tus páginas siguen aquí.'
      : 'No se tomó la foto. Si la cámara no se abre, permite su uso en los ajustes del teléfono o elige «Subir archivo».');
  });
  // Se vacían siempre: si no, elegir otra vez el mismo archivo no haría nada.
  ['ffArchivo', 'ffArchivoImagenes'].forEach(function (id) {
    $(id).onchange = function () { var a = Array.prototype.slice.call(this.files); this.value = ''; recibir(a); };
  });
  $('ffArchivoReemplazo').onchange = function () {
    var a = Array.prototype.slice.call(this.files);
    this.value = '';
    if (!a.length || ocupado || !actual) return;
    if (!esImagen(a[0])) {
      if (ventana === 'ffLeyendo') irAPagina(false);
      avisar('ffPreviaError', 'Usa una foto JPG o PNG.');
      return;
    }
    agregarImagenes(a, actual, 'archivo');
  };
  $('ffGirar').onclick = function () {
    cambiar(function (p) {
      var alto = p.giro % 2 ? p.ancho : p.alto, r = p.corte, auto = String(r) === p.auto;
      if (r) p.corte = [alto - r[1] - r[3], r[0], r[3], r[2]];
      if (r && auto) p.auto = String(p.corte);
      p.giro = (p.giro + 1) % 4;
    });
  };
  $('ffAclarar').onclick = function () { cambiar(function (p) { p.aclarar = !p.aclarar; }); };
  $('ffEditar').onclick = function () { if (!ocupado && actual) { editando = !editando; pintarBotones(); } };
  $('ffDeshacer').onclick = function () { cambiar(function (p) { p.corte = null; }); };
  $('ffRestaurar').onclick = function () { cambiar(function (p) { p.giro = 0; p.corte = null; p.aclarar = false; }); };
  $('ffRecortar').onclick = empezarRecorte;
  $('ffRecorteListo').onclick = function () { aplicarRecorte(corte); };
  $('ffFotoCompleta').onclick = function () { aplicarRecorte(null); };
  $('ffAntes').onclick = function () { mover(-1); };
  $('ffDespues').onclick = function () { mover(1); };
  $('ffEliminar').onclick = eliminar;
  $('ffUsar').onclick = usar;
  $('ffCancelarLectura').onclick = cancelarLectura;
  $('ffVolver').onclick = $('ffCambiarFotos').onclick = volver;
  $('ffGuardar').onclick = guardar;
  DATOS.forEach(function (c) {
    $(c[1]).addEventListener('input', function () {
      if (c[2] === 'monto') {
        var alFinal = this.value.length - this.selectionStart;
        this.value = (c[1] === 'ffImpuestos' && /^\s*-/.test(this.value) ? '-' : '') + miles(this.value);
        this.selectionStart = this.selectionEnd = Math.max(0, this.value.length - alFinal);
      }
      if (c[0] === 'numero_factura' || c[0] === 'rut_emisor') avisarDuplicada(null);
      // Al corregirlo deja de estar en duda: si sigue sin calzar, el servidor lo dirá al guardar.
      delete confirmados[c[0]];
      this.parentNode.classList.remove('ff-dudoso', 'ff-visto');
      this.parentNode.querySelectorAll('.ff-motivo, .ff-confirmar').forEach(function (e) { e.remove(); });
    });
  });
  $('ffDoc').onclick = function () { if (!pdf) this.classList.toggle('ff-doc-abierto'); };

  // Acercar: botones, doble clic y pellizco
  $('ffAcercar').onclick = function () { acercar(1.6); };
  $('ffAlejar').onclick = function () { acercar(1 / 1.6); };
  $('ffVisor').ondblclick = function () { if (!corte) { zoom = zoom > 1 ? 1 : 2.5; escalar(); } };
  var separacion = 0;
  function entreDedos(t) { return Math.hypot(t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY); }
  $('ffVisor').addEventListener('touchstart', function (e) { separacion = e.touches.length === 2 ? entreDedos(e.touches) : 0; }, { passive: true });
  $('ffVisor').addEventListener('touchmove', function (e) {
    if (e.touches.length !== 2 || !separacion) return;
    e.preventDefault();
    var ahora = entreDedos(e.touches);
    acercar(ahora / separacion);
    separacion = ahora;
  }, { passive: false });
  // Cambia con la ventana, y también cuando aparece un aviso o las miniaturas.
  new ResizeObserver(function () { if (ventana === 'ffPrevia' && actual) escalar(); }).observe($('ffVisor'));

  // Arrastrar archivos. Con una ventana abierta, soltarlos en otro lado no abandona la página.
  ['dragover', 'dragleave', 'drop'].forEach(function (tipo) {
    document.addEventListener(tipo, function (e) {
      if (!ventana) return;
      e.preventDefault();
      var destino = e.target.closest && e.target.closest('#ffElegir, #ffPrevia');
      VENTANAS.forEach(function (v) { $(v).classList.toggle('ff-sobrevolando', tipo === 'dragover' && !!destino && destino.id === v); });
      if (tipo === 'drop' && destino && !corte) recibir(e.dataTransfer.files);
    });
  });

  document.addEventListener('keydown', function (e) {
    if (!ventana) return;
    var preguntando = !$('ffDescartar').hidden;
    if (e.key === 'Escape') {
      e.preventDefault();
      if (preguntando) seguir();
      else if (corte) { terminarRecorte(); mostrar(actual); }
      else if (ventana === 'ffLeyendo') ($('ffFallo').hidden ? cancelarLectura : volver)();
      else if (!$('ffGuardar').disabled) pedirCierre();
    } else if (e.key === 'Tab') {
      // El teclado no se sale de la ventana.
      var focos = Array.prototype.filter.call($(preguntando ? 'ffDescartar' : ventana).querySelectorAll('button, input, select, textarea, a[href], [tabindex="0"]'),
        function (el) { return !el.disabled && el.offsetParent !== null; });
      if (!focos.length) return;
      var primero = focos[0], ultimo = focos[focos.length - 1], dentro = focos.indexOf(document.activeElement) >= 0;
      if (e.shiftKey ? !dentro || document.activeElement === primero : !dentro || document.activeElement === ultimo) {
        e.preventDefault();
        (e.shiftKey ? ultimo : primero).focus();
      }
    }
  });
  window.addEventListener('beforeunload', function (e) { if (hayTrabajo()) { e.preventDefault(); e.returnValue = ''; } });

  $('ffOpcionCamara').hidden = !esMovil;
  buscarBorrador();

  // Recién guardada: aviso y fila destacada.
  try {
    var guardada = sessionStorage.getItem('ffGuardada');
    if (guardada) {
      sessionStorage.removeItem('ffGuardada');
      $('ffGuardada').hidden = false;
      var fila = document.querySelector('tr[data-factura="' + Number(guardada) + '"]');
      if (fila) fila.classList.add('ff-nueva');
      setTimeout(function () { $('ffGuardada').hidden = true; if (fila) fila.classList.remove('ff-nueva'); }, 6000);
    }
  } catch (e) { /* sin almacenamiento: solo se pierde el aviso */ }
})();
