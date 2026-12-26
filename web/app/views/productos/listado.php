<?php
/**
 * Vista de app/Controllers/ProductosController::listado() — puerta de
 * entrada del módulo Productos (productos.php).
 * Variables disponibles: $usuario, $negocios, $filtros, $porPag,
 * $total, $filas, $hayMas, $deptos, $error, $msg.
 *
 * Cada fila trae, además de los campos de siempre, "editor" (quién la editó
 * por última vez), "unidades_vendidas" y "ultima_venta" (resumen de ventas
 * ya filtrado por negocio si corresponde) — todo calculado en
 * App\Models\Producto::listado(), sin tocar ninguna tabla del POS.
 *
 * Scroll infinito (2026-12-22): ya no hay paginación con "p" en la URL —
 * esta vista siempre pinta la página 1 (porPag filas) y el <script> de más
 * abajo pide el resto con fetch() a medida que se llega al final del
 * contenido, reusando las mismas filas (app/views/productos/_filas.php).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$q            = $filtros['q'] ?? '';
$fDepto       = $filtros['departamento'] ?? '';
$fEstado      = $filtros['estado'] ?? '';
$fMovimiento  = $filtros['movimiento'] ?? '';
$fNegocio     = (int)($filtros['negocio'] ?? 0);
$ordenActual  = $filtros['orden'] ?: 'nombre';
$dirActual    = strtoupper($filtros['dir'] ?: 'ASC') === 'ASC' ? 'ASC' : 'DESC';

$filtrosActivos = $q !== '' || $fDepto !== '' || $fEstado !== '' || $fMovimiento !== '' || $fNegocio !== 0;

/** Arma la URL para ordenar por una columna (invierte la dirección si ya estaba activa). */
$urlOrden = function (string $campo) use ($ordenActual, $dirActual): string {
    $nuevaDir = ($ordenActual === $campo && $dirActual === 'ASC') ? 'DESC' : 'ASC';
    $p = $_GET; $p['orden'] = $campo; $p['dir'] = $nuevaDir; unset($p['p']);
    return 'productos.php?' . http_build_query($p);
};
/** Flechita que indica la columna y dirección de orden activas. */
$flecha = function (string $campo) use ($ordenActual, $dirActual): string {
    if ($ordenActual !== $campo) return '';
    return $dirActual === 'ASC' ? ' ▲' : ' ▼';
};

/** Selector "Ordenar por": URL con una combinación fija de columna+dirección (no invierte, a diferencia de $urlOrden). */
$urlOrdenFijo = function (string $campo, string $dir): string {
    $p = $_GET; $p['orden'] = $campo; $p['dir'] = $dir;
    return 'productos.php?' . http_build_query($p);
};
$ordenSeleccionado = $ordenActual . '_' . $dirActual;
?>
<?php cabecera_dashboard($usuario, 'productos', 'Productos'); ?>

    <div class="contenido contenido-productos">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('productos') ?></span>
                <h2>Productos</h2>
            </div>
            <div class="cab-modulo-der">
                <details class="menu-acciones">
                    <summary class="btn gris">
                        <?= icono('herramientas') ?> Opciones <?= icono('chevron', 'chevron-opciones') ?>
                    </summary>
                    <div class="menu-pop">
                        <button type="button" class="menu-item" id="btnModificarProducto"><?= icono('camara') ?> Modificar producto</button>
                        <a class="menu-item" href="historial_productos.php"><?= icono('reloj') ?> Historial</a>
                        <a class="menu-item" href="categorias_productos.php"><?= icono('categorias') ?> Categorías</a>
                        <div class="menu-sep"></div>
                        <?php if (puede($usuario, 'usuarios')): ?>
                            <a class="menu-item" href="herramienta_productos.php"><?= icono('subir') ?> Cargar Excel</a>
                        <?php endif; ?>
                        <a class="menu-item" href="producto_exportar.php"><?= icono('bajar') ?> Descargar Excel</a>
                    </div>
                </details>
                <!-- "Unificar catálogos" (herramienta_unificar_productos.php) sigue activa y accesible por su
                     URL directa: se saca del menú visible a pedido del dueño porque no es de uso habitual,
                     pero no se toca ni su ruta ni su funcionalidad. -->
                <a class="btn-pastilla btn-pastilla-verde" href="producto_form.php">
                    <?= icono('productos') ?> Nuevo producto
                </a>
            </div>
        </div>

        <p class="texto-ayuda">
            El catálogo es <strong>compartido por los dos negocios</strong>: lo que cambies acá se ve
            en ambos, y cada cambio queda registrado con tu nombre.
        </p>

        <?php if ($error): ?>
            <div class="aviso-flash flash-error"><?= h($error) ?></div>
        <?php endif; ?>
        <?php if ($msg === 'guardado'): ?>
            <div class="aviso-flash flash-ok">Producto guardado. El cambio ya está en los dos negocios.</div>
        <?php elseif ($msg === 'eliminado'): ?>
            <div class="aviso-flash flash-ok">Producto eliminado del catálogo.</div>
        <?php endif; ?>

        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form class="filtros" method="get">
                <div class="campo campo-busqueda">
                    <label>Buscar</label>
                    <input type="text" name="q" value="<?= h($q) ?>" autocomplete="off"
                           placeholder="Nombre o código de barras">
                </div>
                <div class="campo">
                    <label>Categoría</label>
                    <select name="departamento" onchange="this.form.submit()">
                        <option value="">Todas</option>
                        <?php foreach ($deptos as $d): ?>
                            <option value="<?= h($d) ?>" <?= $fDepto === $d ? 'selected' : '' ?>><?= h($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Estado</label>
                    <select name="estado" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        <option value="activo"   <?= $fEstado === 'activo'   ? 'selected' : '' ?>>Activos</option>
                        <option value="inactivo" <?= $fEstado === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
                    </select>
                </div>
                <div class="campo">
                    <label>Sin movimiento</label>
                    <select name="movimiento" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        <option value="30"    <?= $fMovimiento === '30'    ? 'selected' : '' ?>>30+ días sin vender</option>
                        <option value="90"    <?= $fMovimiento === '90'    ? 'selected' : '' ?>>90+ días sin vender</option>
                        <option value="180"   <?= $fMovimiento === '180'   ? 'selected' : '' ?>>180+ días sin vender</option>
                        <option value="nunca" <?= $fMovimiento === 'nunca' ? 'selected' : '' ?>>Nunca registradas</option>
                    </select>
                </div>
                <?php if (count($negocios) > 1): ?>
                <div class="campo">
                    <label>Ventas de</label>
                    <select name="negocio" onchange="this.form.submit()">
                        <option value="0">Los dos negocios</option>
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $fNegocio === (int)$n['id'] ? 'selected' : '' ?>>
                                Solo <?= h($n['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Filtrar</button>
                    <a class="btn gris" href="productos.php">Limpiar</a>
                </div>
            </form>
        </div>

        <?php if ($fMovimiento === '90' || $fMovimiento === '180'): ?>
            <p class="campo-ayuda">
                El sistema recién empezó a registrar ventas por este medio: es normal que esta franja
                muestre pocos resultados (o ninguno) por ahora — se va a ir llenando con el tiempo.
            </p>
        <?php endif; ?>

        <div class="resumen resumen-con-orden">
            <span><?= $total ?> producto(s)</span>
            <label class="orden-select">
                Ordenar por
                <select onchange="location.href=this.value">
                    <option value="<?= h($urlOrdenFijo('nombre', 'ASC')) ?>" <?= $ordenSeleccionado === 'nombre_ASC' ? 'selected' : '' ?>>Nombre (A-Z)</option>
                    <option value="<?= h($urlOrdenFijo('actualizado_en', 'DESC')) ?>" <?= $ordenSeleccionado === 'actualizado_en_DESC' ? 'selected' : '' ?>>Últimos modificados primero</option>
                </select>
            </label>
        </div>

        <div class="tabla-wrap tabla-productos" id="tablaProductosWrap">
            <table>
                <thead>
                    <tr>
                        <th><a href="<?= h($urlOrden('codigo')) ?>">Código<?= $flecha('codigo') ?></a></th>
                        <th><a href="<?= h($urlOrden('nombre')) ?>">Producto<?= $flecha('nombre') ?></a></th>
                        <th class="col-ocultar-movil col-nowrap col-centro">Categoría</th>
                        <th class="col-num col-precio"><a href="<?= h($urlOrden('precio_venta')) ?>">Venta<?= $flecha('precio_venta') ?></a></th>
                        <th class="col-nowrap"><a href="<?= h($urlOrden('actualizado_en')) ?>">Últ. cambio<?= $flecha('actualizado_en') ?></a></th>
                        <th class="col-ocultar-movil col-nowrap">Modificado por</th>
                        <th class="col-num"><a href="<?= h($urlOrden('unidades')) ?>">Vendidos<?= $flecha('unidades') ?></a></th>
                        <th class="col-nowrap"><a href="<?= h($urlOrden('ultima_venta')) ?>">Últ. venta<?= $flecha('ultima_venta') ?></a></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="tbodyProductos">
                <?php if (!$filas): ?>
                    <tr><td class="vacio" colspan="9">No hay productos con esos filtros.</td></tr>
                <?php else: include __DIR__ . '/_filas.php';
                endif; ?>
                </tbody>
            </table>
            <p class="cargando-mas" id="cargandoMas" <?= $hayMas ? '' : 'hidden' ?>>Cargando más productos…</p>
        </div>
    </div>

    <!-- "Modificar producto": código manual / lector físico / cámara (reusa el mismo
         hibrido BarcodeDetector+ZXing de Caja Express -- ver app/views/pos/index.php). -->
    <div class="modal-fondo" id="mpFondo" hidden></div>
    <div class="modal-confirmar mp-modal" id="mpModal" hidden>
        <button type="button" class="mp-cerrar-x" id="btnMpCerrarX" aria-label="Cerrar">&times;</button>
        <h2>Modificar producto</h2>
        <p class="modal-confirmar-ayuda">Ingresa el código con el lector, escríbelo o usa la cámara.</p>
        <form id="mpForm">
            <div class="mp-campo-fila">
                <div class="mp-input-wrap">
                    <?= icono('codigo_barras') ?>
                    <input type="text" id="mpCodigo" inputmode="numeric" autocomplete="off"
                           placeholder="Código de barras" autofocus>
                </div>
                <button type="button" class="mp-btn-camara" id="btnMpCamara" title="Usar cámara" aria-label="Usar cámara">
                    <?= icono('camara') ?>
                </button>
            </div>
            <p class="mp-error" id="mpError" hidden></p>
            <div class="mp-scanner" id="mpScanner" hidden>
                <video id="mpVideo" playsinline muted></video>
                <canvas id="mpCanvas" hidden></canvas>
                <div class="mp-marco" id="mpMarco"></div>
                <span class="mp-estado" id="mpEstado">Iniciando cámara…</span>
            </div>
            <div class="modal-confirmar-btns">
                <button type="button" class="btn gris" id="btnMpCerrar">Cancelar</button>
                <button type="submit" class="btn verde">Buscar</button>
            </div>
        </form>
    </div>
    <script>
      // Panel de Filtros: plegable para aprovechar espacio (mismo patrón que Facturas/Gastos/Ingresos).
      (function () {
        var panel = document.getElementById('panelFiltros');
        var btn = document.getElementById('btnToggleFiltros');
        if (!panel || !btn) return;
        btn.addEventListener('click', function () {
          var abierto = !panel.classList.contains('colapsado');
          panel.classList.toggle('colapsado');
          btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
        });
      })();
      // Menú "Opciones": se cierra solo al hacer clic afuera (un <details> no lo hace por su cuenta).
      (function () {
        var menu = document.querySelector('.cab-modulo-der > .menu-acciones');
        if (!menu) return;
        document.addEventListener('click', function (e) {
          if (menu.open && !menu.contains(e.target)) menu.open = false;
        });
      })();

      // Scroll infinito (2026-12-22): agrega la página siguiente al llegar
      // cerca del final de #tablaProductosWrap -- este contenedor es el que
      // scrollea (no la página completa: encabezado/filtros/orden quedan
      // fijos, ver .contenido-productos en assets/estilo.css).
      (function () {
        var tbody = document.getElementById('tbodyProductos');
        var indicador = document.getElementById('cargandoMas');
        var scrollEl = document.getElementById('tablaProductosWrap');
        if (!tbody || !scrollEl) return;

        var hayMas = <?= $hayMas ? 'true' : 'false' ?>;
        var pagina = 1, cargando = false;
        if (!hayMas) return;

        function urlSiguiente() {
          var params = new URLSearchParams(window.location.search);
          params.set('ajax', '1');
          params.set('pagina', String(pagina));
          return 'productos.php?' + params.toString();
        }

        function cargarSiguiente() {
          if (cargando || !hayMas) return;
          cargando = true;
          pagina += 1;
          fetch(urlSiguiente(), { credentials: 'same-origin' })
            .then(function (resp) {
              hayMas = resp.headers.get('X-Hay-Mas') === '1';
              return resp.text();
            })
            .then(function (html) { tbody.insertAdjacentHTML('beforeend', html); })
            .catch(function () { pagina -= 1; })
            .finally(function () {
              cargando = false;
              if (indicador) indicador.hidden = !hayMas;
            });
        }

        scrollEl.addEventListener('scroll', function () {
          var faltan = scrollEl.scrollHeight - scrollEl.scrollTop - scrollEl.clientHeight;
          if (faltan < 400) cargarSiguiente();
        });
      })();

      // Click/tap en cualquier parte de la fila abre "Editar" (2026-12-22) --
      // delegado en el tbody, así funciona igual en las filas agregadas por
      // el scroll infinito. Ignora clics sobre un link/botón/form real de la
      // fila (historial, activar/desactivar) para no competir con ellos.
      (function () {
        var tbody = document.getElementById('tbodyProductos');
        if (!tbody) return;
        tbody.addEventListener('click', function (e) {
          if (e.target.closest('a, button, form')) return;
          var fila = e.target.closest('tr[data-href]');
          if (fila) window.location.href = fila.dataset.href;
        });
      })();

      // "Modificar producto" (menú Opciones): código manual/lector físico (el
      // mismo input, el lector es un teclado que escribe y presiona Enter) o
      // cámara -- mismo patrón híbrido BarcodeDetector/ZXing que Caja Express
      // (app/views/pos/index.php), simplificado: se detiene en la primera
      // lectura válida y va directo a editar ese producto.
      (function () {
        var btnAbrir = document.getElementById('btnModificarProducto');
        var fondo = document.getElementById('mpFondo'), modal = document.getElementById('mpModal');
        var form = document.getElementById('mpForm'), input = document.getElementById('mpCodigo');
        var error = document.getElementById('mpError');
        var btnCamara = document.getElementById('btnMpCamara'), btnCerrar = document.getElementById('btnMpCerrar');
        var btnCerrarX = document.getElementById('btnMpCerrarX');
        var panel = document.getElementById('mpScanner'), video = document.getElementById('mpVideo'),
            marco = document.getElementById('mpMarco'), estado = document.getElementById('mpEstado'),
            canvas = document.getElementById('mpCanvas');
        if (!btnAbrir || !modal) return;

        var FORMATOS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'itf'];
        var sc = { stream: null, reader: null, detector: null, activo: false, ctx: null };
        var buscando = false;

        function mostrarError(msg) { error.textContent = msg; error.hidden = false; }
        function limpiarError() { error.hidden = true; }

        function abrirModal() {
          fondo.hidden = false; modal.hidden = false;
          limpiarError();
          input.value = '';
          setTimeout(function () { input.focus(); }, 50);
        }

        function detenerCamara() {
          sc.activo = false;
          if (sc.reader) { try { sc.reader.reset(); } catch (e) {} sc.reader = null; }
          if (sc.stream) { sc.stream.getTracks().forEach(function (t) { t.stop(); }); sc.stream = null; }
          panel.hidden = true;
          video.srcObject = null;
        }

        function cerrarModal() {
          detenerCamara();
          fondo.hidden = true; modal.hidden = true;
        }

        function buscarCodigo(codigo) {
          codigo = (codigo || '').trim();
          if (!codigo || buscando) return;
          buscando = true;
          limpiarError();
          fetch('producto_buscar_codigo.php?codigo=' + encodeURIComponent(codigo), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (json) {
              if (json.encontrado) {
                window.location.href = 'producto_form.php?id=' + json.id;
              } else {
                buscando = false;
                mostrarError('No se encontró ningún producto con ese código.');
                input.value = ''; input.focus();
              }
            })
            .catch(function () {
              buscando = false;
              mostrarError('No se pudo consultar el catálogo. Revisa tu conexión.');
            });
        }

        function dibujarRecorte() {
          var vw = video.videoWidth, vh = video.videoHeight;
          var cw = Math.round(vw * 0.78), ch = Math.round(vh * 0.32);
          var cx = Math.round((vw - cw) / 2), cy = Math.round((vh - ch) / 2);
          canvas.width = cw; canvas.height = ch;
          if (!sc.ctx) sc.ctx = canvas.getContext('2d');
          sc.ctx.drawImage(video, cx, cy, cw, ch, 0, 0, cw, ch);
        }

        function elegirBackend() {
          if (!('BarcodeDetector' in window)) return Promise.resolve(false);
          return BarcodeDetector.getSupportedFormats().then(function (soportados) {
            var utiles = FORMATOS.filter(function (f) { return soportados.indexOf(f) >= 0; });
            if (!utiles.length) return false;
            sc.detector = new BarcodeDetector({ formats: utiles });
            return true;
          }).catch(function () { return false; });
        }

        function loopNativo() {
          if (!sc.activo) return;
          if (video.videoWidth > 0) {
            dibujarRecorte();
            sc.detector.detect(canvas).then(function (codigos) {
              if (codigos && codigos.length) { sc.activo = false; buscarCodigo(codigos[0].rawValue); detenerCamara(); }
            }).catch(function () {});
          }
          if (sc.activo) requestAnimationFrame(loopNativo);
        }

        function iniciarNativo() {
          return navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
            sc.stream = stream; video.srcObject = stream;
            return video.play();
          }).then(function () {
            sc.activo = true;
            estado.textContent = 'Apunta al código de barras';
            loopNativo();
          });
        }

        function cargarZxing() {
          if (window.ZXing) return Promise.resolve();
          return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = 'assets/zxing.min.js';
            s.onload = resolve;
            s.onerror = function () { reject(new Error('No se pudo cargar el lector.')); };
            document.head.appendChild(s);
          });
        }

        function iniciarZxing() {
          return cargarZxing().then(function () {
            sc.reader = new ZXing.BrowserMultiFormatReader();
            return sc.reader.listVideoInputDevices();
          }).then(function (devs) {
            var trasera = devs.filter(function (d) { return /back|rear|environ|tras/i.test(d.label); })[0]
                        || devs[devs.length - 1];
            return sc.reader.decodeFromVideoDevice(trasera ? trasera.deviceId : undefined, video, function (resultado) {
              if (resultado && sc.activo) { sc.activo = false; buscarCodigo(resultado.getText()); detenerCamara(); }
            }).then(function () {
              sc.activo = true;
              estado.textContent = 'Apunta al código de barras';
            });
          });
        }

        function abrirCamara() {
          if (!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
            mostrarError('Este navegador no permite usar la cámara.');
            return;
          }
          panel.hidden = false;
          marco.classList.remove('mp-error');
          estado.textContent = 'Iniciando cámara…';
          elegirBackend().then(function (usarNativo) {
            return usarNativo ? iniciarNativo() : iniciarZxing();
          }).catch(function () {
            mostrarError('No se pudo abrir la cámara (revisa el permiso del navegador).');
            detenerCamara();
          });
        }

        btnAbrir.addEventListener('click', function () {
          var menu = btnAbrir.closest('.menu-acciones');
          if (menu) menu.open = false;
          abrirModal();
        });
        form.addEventListener('submit', function (e) { e.preventDefault(); buscarCodigo(input.value); });
        btnCamara.addEventListener('click', abrirCamara);
        btnCerrar.addEventListener('click', cerrarModal);
        btnCerrarX.addEventListener('click', cerrarModal);
        fondo.addEventListener('click', cerrarModal);
        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape' && !modal.hidden) cerrarModal();
        });
      })();
    </script>
    <?php pie_dashboard(); ?>
