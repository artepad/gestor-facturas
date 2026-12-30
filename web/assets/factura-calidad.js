/**
 * Mira la foto de una factura en el mismo equipo, sin enviarla a ningún lado ni
 * usar IA: dónde está el papel y si se va a poder leer. Solo cuentas sobre los
 * píxeles; las ventanas están en factura-foto.js. Los límites se ajustaron con
 * fotos simuladas a partir de escaneos reales. Ver web/CLAUDE.md, "Facturas:
 * subir imágenes".
 */
window.FacturaCalidad = (function () {
  'use strict';

  function mediana(v) { return v.length ? v.sort(function (a, b) { return a - b; })[v.length >> 1] : 0; }

  function grises(img) {
    var d = img.data, g = new Uint8Array(img.width * img.height);
    for (var i = 0, k = 0; i < g.length; i++, k += 4) g[i] = (d[k] * 77 + d[k + 1] * 150 + d[k + 2] * 29) >> 8;
    return g;
  }

  /** Recorre la foto en cuadros de `lado` píxeles: brillo, contraste y qué tan marcados son los bordes. */
  function cuadros(g, w, h, lado) {
    var r = [];
    for (var y = 0; y + lado <= h; y += lado) for (var x = 0; x + lado <= w; x += lado) {
      var min = 255, max = 0, bx = 0, by = 0;
      for (var j = y; j < y + lado; j++) for (var i = x, k = j * w + x; i < x + lado; i++, k++) {
        var v = g[k];
        if (v < min) min = v;
        if (v > max) max = v;
        if (i < x + lado - 2) bx = Math.max(bx, Math.abs(g[k + 2] - v));
        if (j < y + lado - 2) by = Math.max(by, Math.abs(g[k + 2 * w] - v));
      }
      r.push({ x: x, y: y, min: min, max: max, dif: max - min, bx: bx, by: by });
    }
    return r;
  }

  /**
   * Busca el papel: una zona clara y grande sobre un fondo más oscuro. Recibe la
   * foto reducida y devuelve [x0, y0, x1, y1] entre 0 y 1, o null si duda. Ante
   * la duda no recorta: perder un pedazo de factura es peor que ver la mesa.
   */
  function hoja(img) {
    var w = img.width, h = img.height, d = img.data, total = w * h, luz = new Uint8Array(total), histo = new Array(256).fill(0), i, t;
    for (i = 0; i < total; i++) { luz[i] = Math.min(d[i * 4], d[i * 4 + 1], d[i * 4 + 2]); histo[luz[i]]++; }
    // Umbral de Otsu: el que mejor separa claro de oscuro.
    var suma = 0, sumaB = 0, pesoB = 0, mejor = 0, umbral = 128;
    for (t = 0; t < 256; t++) suma += t * histo[t];
    for (t = 0; t < 256; t++) {
      pesoB += histo[t];
      if (!pesoB || pesoB === total) continue;
      sumaB += t * histo[t];
      var dif = sumaB / pesoB - (suma - sumaB) / (total - pesoB), v = pesoB * (total - pesoB) * dif * dif;
      if (v > mejor) { mejor = v; umbral = t; }
    }
    var filas = new Array(h).fill(0), cols = new Array(w).fill(0);
    for (i = 0; i < total; i++) if (luz[i] > umbral) { filas[i / w | 0]++; cols[i % w]++; }
    function rango(cuenta, largo) {
      var a = cuenta.findIndex(function (n) { return n > largo * 0.22; }), b = cuenta.length - 1;
      while (b > a && cuenta[b] <= largo * 0.22) b--;
      return [a, b];
    }
    var f = rango(filas, w), k = rango(cols, h), area = (f[1] - f[0]) * (k[1] - k[0]) / total;
    if (f[0] < 0 || k[0] < 0 || area < 0.2 || area > 0.93) return null;
    var mx = w * 0.025, my = h * 0.025;
    var x0 = Math.max(0, k[0] - mx), y0 = Math.max(0, f[0] - my), x1 = Math.min(w, k[1] + mx), y1 = Math.min(h, f[1] + my);
    // Si afuera quedan letras (un pedazo de la hoja en sombra, por ejemplo), el recorte no es de fiar.
    var lado = 12, afuera = cuadros(grises(img), w, h, lado).filter(function (c) {
      return (c.x + lado < x0 || c.x > x1 || c.y + lado < y0 || c.y > y1) && conLetras(c, 0.3);
    }).length;
    if (afuera > total / lado / lado * 0.01) return null;
    return [x0 / w, y0 / h, x1 / w, y1 / h];
  }
  function conLetras(c, contraste) { return c.dif > 24 && c.dif > c.max * contraste && Math.min(c.bx, c.by) > c.dif * 0.12; }

  /** Lo que se midió de la página ya recortada; `revisar` decide con esto. */
  function medir(img) {
    var w = img.width, h = img.height, g = grises(img), c = cuadros(g, w, h, 32), papel = mediana(c.map(function (q) { return q.max; }));
    var letras = c.filter(function (q) { return q.dif > 24 && q.dif > q.max * 0.25; });
    var fuertes = letras.slice().sort(function (a, b) { return b.dif - a.dif; }).slice(0, Math.max(12, letras.length >> 1));
    var maximos = c.map(function (q) { return q.max; }).sort(function (a, b) { return a - b; }), claro = maximos[Math.floor(maximos.length * 0.95)];
    return {
      ancho: w, alto: h, papel: papel, ocupa: maximos.filter(function (v) { return v > claro * 0.7; }).length / Math.max(1, c.length), letras: letras.length / Math.max(1, c.length),
      nitidez: Math.min(mediana(fuertes.map(function (q) { return q.bx / q.dif; })), mediana(fuertes.map(function (q) { return q.by / q.dif; }))),
      contraste: mediana(letras.map(function (q) { return q.dif / q.max; })),
      quemado: c.filter(function (q) { return q.min >= 250; }).length / Math.max(1, c.length),
      cortes: cortes(g, w, h, papel)
    };
  }
  /** Cuántos lados tienen letras tocando el borde de la foto: la hoja sigue más allá. */
  function cortes(g, w, h, papel) {
    var ancho = Math.max(3, Math.round(Math.max(w, h) * 0.003));
    // Letras: muchas manchas cortas y separadas. Una sola mancha larga es el borde de la hoja o la mesa.
    function lado(largo, leer) {
      var manchas = 0, mancha = 0, claros = 0;
      for (var i = 0; i < largo; i++) {
        var min = 255;
        for (var j = 0; j < ancho; j++) min = Math.min(min, leer(i, j));
        if (min < papel * 0.6) { mancha++; continue; }
        if (mancha && mancha < largo * 0.03) manchas++;
        mancha = 0;
        if (min > papel * 0.8) claros++;
      }
      return claros > largo * 0.4 && manchas >= 9;
    }
    return [
      lado(w, function (i, j) { return g[j * w + i]; }), lado(w, function (i, j) { return g[(h - 1 - j) * w + i]; }),
      lado(h, function (i, j) { return g[i * w + j]; }), lado(h, function (i, j) { return g[i * w + w - 1 - j]; })
    ].filter(Boolean).length;
  }

  /** El problema más importante de la página, o '' si se ve bien. */
  function revisar(img) {
    var m = medir(img);
    if (Math.max(m.ancho, m.alto) < 1000 || Math.min(m.ancho, m.alto) < 400) return 'chica';
    if (m.ocupa < 0.3) return 'lejos';
    if (m.papel < 105) return 'oscura';
    if (m.letras < 0.015) return m.papel >= 240 ? 'clara' : 'borrosa';
    if (m.nitidez < 0.25) return 'borrosa';
    if (m.papel >= 250 && m.contraste < 0.35) return 'clara';
    if (m.quemado > 0.04 && m.papel < 235) return 'reflejo';
    if (m.cortes) return 'cortada';
    return '';
  }

  return { hoja: hoja, medir: medir, revisar: revisar };
})();
