<?php
/**
 * Vista de app/Controllers/ProductosController::formulario().
 * Variables disponibles: $usuario, $id, $prod, $deptos (categorías, ver
 * Producto::categorias()), $error, $errores (array campo => mensaje),
 * $autor, $titulo, $maxCodigo, $maxNombre, $maxMonto, $proveedoresProducto.
 *
 * El catálogo es COMPARTIDO por los dos negocios: lo que se cambie acá se
 * ve en ambos locales al instante.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

/** Mensaje de error de un campo puntual, si lo hay (ver ProductosController::formulario()). */
function error_campo(array $errores, string $campo): string
{
    return !empty($errores[$campo]) ? '<small class="campo-error">' . h($errores[$campo]) . '</small>' : '';
}
/** Clase para marcar en rojo el borde de un campo con error. */
function clase_campo(array $errores, string $campo): string
{
    return !empty($errores[$campo]) ? ' input-error' : '';
}
?>
<?php cabecera_dashboard($usuario, 'productos', $titulo); ?>

    <div class="contenido">
        <div class="form-pagina form-pagina-ancha">
            <div class="cab-modulo modulo-verde">
                <div class="cab-modulo-tit">
                    <span class="modulo-badge"><?= icono('codigo-barras') ?></span>
                    <h2><?= h($titulo) ?></h2>
                </div>
                <a class="btn gris" href="productos.php">Volver</a>
            </div>

            <?php if ($error): ?><div class="error"><?= h($error) ?></div><?php endif; ?>

            <div class="panel">
            <form method="post">
                <?= campo_csrf() ?>
                <div class="campo">
                    <label>Código de barras *</label>
                    <input type="text" name="codigo" id="inputCodigo" required autocomplete="off"
                           inputmode="numeric" maxlength="<?= (int)$maxCodigo ?>"
                           class="<?= clase_campo($errores, 'codigo') ?>"
                           value="<?= h($prod['codigo']) ?>">
                    <small class="texto-tenue">Es lo que lee el escáner. No se puede repetir, y solo admite números.</small>
                    <?= error_campo($errores, 'codigo') ?>
                </div>
                <div class="campo">
                    <label>Nombre del producto *</label>
                    <input type="text" name="nombre" required autocomplete="off"
                           maxlength="<?= (int)$maxNombre ?>"
                           class="<?= clase_campo($errores, 'nombre') ?>"
                           value="<?= h($prod['nombre']) ?>">
                    <?= error_campo($errores, 'nombre') ?>
                </div>

                <div class="campo-fila">
                    <div class="campo">
                        <label>Precio de venta *</label>
                        <input type="text" name="precio_venta" id="inputPrecioVenta" required inputmode="numeric"
                               class="campo-monto<?= clase_campo($errores, 'precio_venta') ?>"
                               value="<?= h($prod['precio_venta']) ?>">
                        <?= error_campo($errores, 'precio_venta') ?>
                    </div>
                    <div class="campo">
                        <label>Precio de costo</label>
                        <input type="text" name="precio_costo" id="inputPrecioCosto" inputmode="numeric"
                               class="campo-monto<?= clase_campo($errores, 'precio_costo') ?>"
                               value="<?= h($prod['precio_costo']) ?>">
                        <small class="texto-tenue">Opcional. Sirve para calcular tu ganancia real.</small>
                        <?= error_campo($errores, 'precio_costo') ?>
                    </div>
                </div>

                <?php
                $principalInicial = 0;
                foreach ($proveedoresProducto as $pv) {
                    if (!empty($pv['principal'])) { $principalInicial = (int)$pv['id']; break; }
                }
                ?>
                <div class="campo campo-proveedores">
                    <label>Proveedores</label>
                    <p class="campo-ayuda">La estrella marca el <strong>proveedor principal</strong>
                        (el que se usa para "Ventas por proveedor" en Ingresos). Con uno solo, queda
                        principal solo; si quitas el principal, el siguiente pasa a serlo.</p>
                    <div class="lista-chips" id="listaChipsProveedor">
                        <?php foreach ($proveedoresProducto as $pv): ?>
                            <span class="chip-proveedor<?= !empty($pv['principal']) ? ' chip-proveedor-principal' : '' ?>" data-id="<?= (int)$pv['id'] ?>">
                                <button type="button" class="chip-proveedor-estrella-btn" aria-label="Marcar como proveedor principal">
                                    <?= icono('estrella', 'chip-proveedor-estrella' . (!empty($pv['principal']) ? ' activa' : '')) ?>
                                </button>
                                <?= h($pv['nombre']) ?>
                                <button type="button" class="chip-proveedor-quitar" aria-label="Quitar">&times;</button>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="proveedor_principal" id="inputPrincipal" value="<?= $principalInicial ?: '' ?>">
                    <div class="combo-proveedor" id="comboProveedor">
                        <input type="text" id="inputProveedor" autocomplete="off"
                               placeholder="Buscar un proveedor para agregarlo...">
                        <div class="combo-proveedor-lista" id="listaComboProveedor" hidden>
                            <p class="combo-proveedor-vacio" hidden>Ningún proveedor coincide.</p>
                        </div>
                    </div>
                    <button type="button" class="btn sm gris" id="btnProveedorNuevo" style="margin-top:8px">+ Proveedor nuevo</button>
                    <small class="texto-tenue">También se puede gestionar desde Compras → Proveedores.</small>
                    <div id="proveedoresHiddenInputs"></div>
                </div>

                <div class="campo">
                    <label>Categoría</label>
                    <select name="departamento" id="selectCategoria" class="<?= clase_campo($errores, 'departamento') ?>">
                        <option value="">— Sin categoría —</option>
                        <?php foreach ($deptos as $d): ?>
                            <option value="<?= h($d['nombre']) ?>" <?= $prod['departamento'] === $d['nombre'] ? 'selected' : '' ?>>
                                <?= h($d['nombre']) ?><?= !$d['activo'] ? ' (desactivada)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn sm gris" id="btnCategoriaNueva" style="margin-top:8px">+ Categoría nueva</button>
                    <?= error_campo($errores, 'departamento') ?>
                </div>

                <div class="modal-fondo" id="categoriaNuevaFondo" hidden></div>
                <section class="modal-confirmar" id="categoriaNuevaModal" hidden aria-label="Crear categoría nueva">
                    <h2>Categoría nueva</h2>
                    <p class="modal-confirmar-ayuda" id="categoriaNuevaError" hidden></p>
                    <div class="campo">
                        <label>Nombre *</label>
                        <input type="text" id="cnNombre" autocomplete="off">
                    </div>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCnCancelar">Cancelar</button>
                        <button type="button" class="btn" id="btnCnCrear">Crear</button>
                    </div>
                </section>

                <div class="campo">
                    <label>Opciones</label>
                    <div class="opciones-producto">
                        <label class="opcion-check">
                            <input type="checkbox" name="activo" value="1"
                                   <?= !empty($prod['activo']) ? 'checked' : '' ?>>
                            <span class="oc-texto">
                                <strong>Disponible para la venta</strong>
                                <small>Desmárcalo para ocultarlo del POS sin borrarlo.</small>
                            </span>
                        </label>
                    </div>
                </div>

                <div class="modal-fondo" id="proveedorNuevoFondo" hidden></div>
                <section class="modal-confirmar" id="proveedorNuevoModal" hidden aria-label="Crear proveedor nuevo">
                    <h2>Proveedor nuevo</h2>
                    <p class="modal-confirmar-ayuda" id="proveedorNuevoError" hidden></p>
                    <div class="campo">
                        <label>Nombre *</label>
                        <input type="text" id="pnNombre" autocomplete="off">
                    </div>
                    <div class="campo">
                        <label>RUT</label>
                        <input type="text" id="pnRut" autocomplete="off" placeholder="Opcional">
                    </div>
                    <p class="campo-ayuda">El teléfono y el correo comercial se completan después,
                        desde la ficha del proveedor (Productos → Proveedores).</p>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnPnCancelar">Cancelar</button>
                        <button type="button" class="btn" id="btnPnCrear">Crear</button>
                    </div>
                </section>

                <?php if ($autor): ?>
                    <p class="texto-tenue firma-cambio">
                        <?php if ($autor['editor']): ?>
                            Última edición: <strong><?= h($autor['editor']) ?></strong>
                            <?= $autor['actualizado_en'] ? ' el ' . h(date('d-m-Y H:i', strtotime($autor['actualizado_en']))) : '' ?>.
                        <?php endif; ?>
                        <?php if ($autor['creador']): ?>
                            Creado por <strong><?= h($autor['creador']) ?></strong>.
                        <?php endif; ?>
                    </p>
                <?php endif; ?>

                <div class="form-acciones form-acciones-centro">
                    <button class="btn" type="submit" name="accion" value="guardar">Guardar</button>
                    <a class="btn gris" href="productos.php">Cancelar</a>
                    <?php if ($id): ?>
                        <button class="btn rojo" type="submit" name="accion" value="eliminar"
                                onclick="return confirm('¿Eliminar este producto del catálogo de los DOS negocios? Las ventas ya hechas no se alteran.')">
                            Eliminar
                        </button>
                    <?php endif; ?>
                </div>
            </form>
            </div>
        </div>
    </div>
    <script>
      // Modal "+ Categoría nueva": mismo patrón que el de "+ Proveedor
      // nuevo" más abajo (.modal-fondo/.modal-confirmar, igual que "Agregar
      // factura" en facturas/panel.php). Al crear, se agrega como <option>
      // al <select> y queda seleccionada, sin recargar la página.
      (function () {
        var select = document.getElementById('selectCategoria');
        var btnNuevo = document.getElementById('btnCategoriaNueva');
        var fondo = document.getElementById('categoriaNuevaFondo');
        var modal = document.getElementById('categoriaNuevaModal');
        var errorEl = document.getElementById('categoriaNuevaError');
        var nombreEl = document.getElementById('cnNombre');
        if (!select || !btnNuevo || !fondo || !modal) return;

        function abrirModal() {
          errorEl.hidden = true;
          nombreEl.value = '';
          fondo.hidden = false;
          modal.hidden = false;
          nombreEl.focus();
        }
        function cerrarModal() { fondo.hidden = true; modal.hidden = true; }

        btnNuevo.addEventListener('click', abrirModal);
        document.getElementById('btnCnCancelar').addEventListener('click', cerrarModal);
        fondo.addEventListener('click', cerrarModal);

        document.getElementById('btnCnCrear').addEventListener('click', function () {
          var nombre = nombreEl.value.trim();
          if (nombre === '') {
            errorEl.textContent = 'Escribe el nombre de la categoría.';
            errorEl.hidden = false;
            return;
          }
          var token = document.querySelector('input[name="_token"]').value;
          var datos = new URLSearchParams();
          datos.set('_token', token);
          datos.set('nombre', nombre);
          fetch('producto_categoria_crear.php', { method: 'POST', body: datos })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, datos: d }; }); })
            .then(function (res) {
              if (!res.ok || res.datos.error) {
                errorEl.textContent = res.datos.error || 'No se pudo crear la categoría.';
                errorEl.hidden = false;
                return;
              }
              var op = document.createElement('option');
              op.value = res.datos.nombre;
              op.textContent = res.datos.nombre;
              op.selected = true;
              select.appendChild(op);
              cerrarModal();
            })
            .catch(function () {
              errorEl.textContent = 'No se pudo conectar. Inténtalo de nuevo.';
              errorEl.hidden = false;
            });
        });
      })();
    </script>
    <script>
      // Código de barras: solo números mientras se escribe — mismo límite que
      // valida el servidor (un producto viejo con letras no se toca si no se
      // edita este campo, ver ProductosController::formulario()).
      (function () {
        var input = document.getElementById('inputCodigo');
        if (!input) return;
        input.addEventListener('input', function () {
          this.value = this.value.replace(/\D/g, '');
        });
      })();

      // Precios: separador de miles en vivo mientras se escribe (mismo patrón
      // que "Agregar factura"/"Editar factura" — ver formatoMiles() en
      // app/views/facturas/panel.php y detalle.php).
      (function () {
        var MAX_DIGITOS = <?= (int)strlen((string)$maxMonto) ?>;
        function formatoMiles(v) {
          v = String(v || '').replace(/[^0-9]/g, '').slice(0, MAX_DIGITOS);
          return v === '' ? '' : v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }
        ['inputPrecioVenta', 'inputPrecioCosto'].forEach(function (idCampo) {
          var campo = document.getElementById(idCampo);
          if (!campo) return;
          campo.addEventListener('input', function () {
            var pos = campo.selectionStart, antes = campo.value.length;
            campo.value = formatoMiles(campo.value);
            campo.selectionStart = campo.selectionEnd = pos + (campo.value.length - antes);
          });
        });
      })();
    </script>
    <script>
      // Selector de Proveedores: chips editables + buscador por AJAX (mismo
      // patrón que .combo-producto en compras/index.php, pero buscando
      // proveedores) + modal para crear uno nuevo sin salir de la página.
      // Todo es un borrador en el navegador: nada se guarda hasta que se
      // presiona el botón "Guardar" general del formulario (los ids viajan
      // como <input type="hidden" name="proveedores[]">, reconciliados en
      // ProductosController::formulario()).
      (function () {
        var listaChips = document.getElementById('listaChipsProveedor');
        var hiddenWrap = document.getElementById('proveedoresHiddenInputs');
        var inputPrincipal = document.getElementById('inputPrincipal');
        var caja = document.getElementById('comboProveedor');
        var input = document.getElementById('inputProveedor');
        var lista = document.getElementById('listaComboProveedor');
        if (!listaChips || !hiddenWrap || !caja || !input || !lista) return;
        var avisoVacio = lista.querySelector('.combo-proveedor-vacio');
        var timer = null;
        var SVG_ESTRELLA = <?= json_encode(icono('estrella', 'chip-proveedor-estrella')) ?>;
        var principalId = inputPrincipal ? (parseInt(inputPrincipal.value, 10) || 0) : 0;

        function idsActuales() {
          return Array.prototype.map.call(listaChips.querySelectorAll('.chip-proveedor'), function (el) {
            return parseInt(el.dataset.id, 10);
          });
        }

        function regenerarHidden() {
          hiddenWrap.innerHTML = '';
          idsActuales().forEach(function (id) {
            var inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'proveedores[]';
            inp.value = id;
            hiddenWrap.appendChild(inp);
          });
        }

        // Estrella de "proveedor principal": un solo producto a lo sumo (ver
        // Compra::fijarProveedorPrincipal(), que revalida esto igual al
        // guardar -- esto es solo la vista previa en el navegador).
        function marcarPrincipal(id) {
          principalId = id || 0;
          if (inputPrincipal) inputPrincipal.value = principalId || '';
          Array.prototype.forEach.call(listaChips.querySelectorAll('.chip-proveedor'), function (span) {
            var esPrincipal = parseInt(span.dataset.id, 10) === principalId;
            span.classList.toggle('chip-proveedor-principal', esPrincipal);
            var estrella = span.querySelector('.chip-proveedor-estrella');
            if (estrella) estrella.classList.toggle('activa', esPrincipal);
          });
        }

        function wireEstrella(span) {
          var btn = span.querySelector('.chip-proveedor-estrella-btn');
          if (btn) btn.addEventListener('click', function () { marcarPrincipal(parseInt(span.dataset.id, 10)); });
        }

        function quitarChip(span) {
          var eraPrincipal = parseInt(span.dataset.id, 10) === principalId;
          span.remove();
          regenerarHidden();
          // Si se quitó el principal, el siguiente disponible pasa a serlo
          // (mismo criterio que aplica de verdad fijarProveedorPrincipal()).
          if (eraPrincipal) {
            var restantes = idsActuales();
            marcarPrincipal(restantes.length ? restantes[0] : 0);
          }
        }

        function agregarChip(id, nombre) {
          if (idsActuales().indexOf(id) !== -1) return;
          var eraVacio = idsActuales().length === 0;
          var span = document.createElement('span');
          span.className = 'chip-proveedor';
          span.dataset.id = id;
          var estrellaBtn = document.createElement('button');
          estrellaBtn.type = 'button';
          estrellaBtn.className = 'chip-proveedor-estrella-btn';
          estrellaBtn.setAttribute('aria-label', 'Marcar como proveedor principal');
          estrellaBtn.innerHTML = SVG_ESTRELLA;
          span.appendChild(estrellaBtn);
          span.appendChild(document.createTextNode(nombre + ' '));
          var btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'chip-proveedor-quitar';
          btn.setAttribute('aria-label', 'Quitar');
          btn.textContent = '×';
          btn.addEventListener('click', function () { quitarChip(span); });
          span.appendChild(btn);
          listaChips.appendChild(span);
          wireEstrella(span);
          regenerarHidden();
          // Único proveedor: queda principal automáticamente.
          if (eraVacio) marcarPrincipal(id);
        }

        listaChips.querySelectorAll('.chip-proveedor-quitar').forEach(function (btn) {
          btn.addEventListener('click', function () { quitarChip(btn.closest('.chip-proveedor')); });
        });
        listaChips.querySelectorAll('.chip-proveedor').forEach(wireEstrella);
        regenerarHidden();

        function cerrar() { lista.hidden = true; }

        function pintar(proveedores) {
          lista.querySelectorAll('.combo-proveedor-opcion').forEach(function (n) { n.remove(); });
          var actuales = idsActuales();
          var mostrados = 0;
          proveedores.forEach(function (p) {
            if (actuales.indexOf(p.id) !== -1) return; // ya agregado
            mostrados++;
            var op = document.createElement('div');
            op.className = 'combo-proveedor-opcion';
            op.textContent = p.nombre;
            op.addEventListener('mousedown', function (e) {
              e.preventDefault(); // no perder el foco antes del click
              agregarChip(p.id, p.nombre);
              input.value = '';
              cerrar();
            });
            lista.insertBefore(op, avisoVacio);
          });
          avisoVacio.hidden = mostrados > 0;
          lista.hidden = false;
        }

        function buscar(q) {
          fetch('productos_proveedor_buscar.php?q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (d) { pintar(d.proveedores || []); })
            .catch(function () { /* sin conexión: no se rompe el formulario */ });
        }

        input.addEventListener('input', function () {
          var q = input.value.trim();
          if (timer) clearTimeout(timer);
          if (q.length < 2) { cerrar(); return; }
          timer = setTimeout(function () { buscar(q); }, 250);
        });
        input.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
        document.addEventListener('click', function (e) {
          if (!caja.contains(e.target)) cerrar();
        });

        // Modal "Proveedor nuevo" (mismo patrón que .modal-fondo/.modal-confirmar
        // de "Agregar factura" en facturas/panel.php).
        var btnNuevo = document.getElementById('btnProveedorNuevo');
        var fondo = document.getElementById('proveedorNuevoFondo');
        var modal = document.getElementById('proveedorNuevoModal');
        var errorEl = document.getElementById('proveedorNuevoError');
        var nombreEl = document.getElementById('pnNombre');
        var rutEl = document.getElementById('pnRut');

        function abrirModal() {
          errorEl.hidden = true;
          nombreEl.value = ''; rutEl.value = '';
          fondo.hidden = false;
          modal.hidden = false;
          nombreEl.focus();
        }
        function cerrarModal() { fondo.hidden = true; modal.hidden = true; }

        btnNuevo.addEventListener('click', abrirModal);
        document.getElementById('btnPnCancelar').addEventListener('click', cerrarModal);
        fondo.addEventListener('click', cerrarModal);

        document.getElementById('btnPnCrear').addEventListener('click', function () {
          var nombre = nombreEl.value.trim();
          if (nombre === '') {
            errorEl.textContent = 'Escribe el nombre del proveedor.';
            errorEl.hidden = false;
            return;
          }
          var token = document.querySelector('input[name="_token"]').value;
          var datos = new URLSearchParams();
          datos.set('_token', token);
          datos.set('nombre', nombre);
          datos.set('rut', rutEl.value.trim());
          fetch('producto_proveedor_crear.php', { method: 'POST', body: datos })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, datos: d }; }); })
            .then(function (res) {
              if (!res.ok || res.datos.error) {
                errorEl.textContent = res.datos.error || 'No se pudo crear el proveedor.';
                errorEl.hidden = false;
                return;
              }
              agregarChip(res.datos.id, res.datos.nombre);
              cerrarModal();
            })
            .catch(function () {
              errorEl.textContent = 'No se pudo conectar. Inténtalo de nuevo.';
              errorEl.hidden = false;
            });
        });
      })();
    </script>
    <?php pie_dashboard(); ?>
