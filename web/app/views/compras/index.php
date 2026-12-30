<?php
/**
 * Vista de app/Controllers/ComprasController::index().
 *
 * Fase 9 (despliegue): esta pantalla ya es la real (web/compras.php la
 * puentea directo a este Controlador), así que usa el layout completo del
 * panel (cabecera_dashboard/pie_dashboard), igual que el resto del sitio.
 *
 * Variables disponibles: $usuario, $negocios, $negocioId, $error, $aviso,
 * $controla, $proveedores (combo de "Registrar mercadería" y filtro del
 * historial), $compras, $verId, $detalle, $facturas, $fDesde, $fHasta,
 * $fProveedor, $pagina, $porPag, $total, $paginas. El directorio de
 * proveedores (crear, ver sus productos, sus representantes) vive en su
 * propio módulo — ver proveedores/index.php.
 *
 * Rediseño visual (a pedido del dueño, etapa "Compras" de la mejora de
 * Compras/Inventario): cabecera con el mismo patrón cab-modulo-der que
 * Gastos/Fiados/Proveedores, ícono propio (antes compartía el de
 * Inventario), el formulario de registro plegado por defecto (mismo patrón
 * "Nuevo proveedor"), el proveedor se busca igual que en Nuevo/Editar
 * producto (filtra en el navegador sobre la misma lista ya acotada al
 * negocio — no agrega ninguna llamada nueva al servidor ni cambia a qué
 * proveedores se puede elegir), y el historial gana filtros plegables +
 * paginación (mismo patrón que Gastos). Nada de esto cambia cómo se
 * registra o calcula una compra.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

function n3c_vista($v) { return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ','); }

$negocioActual = null;
foreach ($negocios as $n) { if ((int)$n['id'] === $negocioId) { $negocioActual = $n; break; } }

$registrarAbierto = $error !== '';
// Si algo no se entendió, lo escrito vuelve a la pantalla para corregirlo.
$previo = $error !== '' && ($_POST['accion'] ?? '') === 'compra' ? $_POST : [];
$previoProv = '';
foreach ($proveedores as $p) if ((int)$p['id'] === (int)($previo['proveedor_id'] ?? 0)) $previoProv = $p['nombre'];
$filtrosActivos = (isset($_GET['desde']) || isset($_GET['hasta']) || $fProveedor !== 0);
?>
<?php cabecera_dashboard($usuario, 'compras', 'Compras'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-turquesa">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('compras') ?></span>
                <h2>Compras</h2>
            </div>
            <div class="cab-modulo-der">
                <?php if (count($negocios) > 1): ?>
                    <form method="get" class="selector-negocio-cab">
                        <label for="selectNegocioCompras">Negocio:</label>
                        <select name="negocio_id" id="selectNegocioCompras" onchange="this.form.submit()">
                            <?php foreach ($negocios as $n): ?>
                                <option value="<?= (int)$n['id'] ?>" <?= $negocioId === (int)$n['id'] ? 'selected' : '' ?>>
                                    <?= e($n['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php elseif ($negocioActual): ?>
                    <span class="badge-negocio">
                        <?= icono('negocios') ?>
                        Viendo: <strong><?= e($negocioActual['nombre']) ?></strong>
                    </span>
                <?php endif; ?>
                <a class="btn-pastilla btn-pastilla-gris" href="inventario.php?negocio_id=<?= $negocioId ?>">
                    <?= icono('inventario') ?> Inventario
                </a>
            </div>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($aviso): ?><div class="aviso-flash flash-ok"><?= e($aviso) ?></div><?php endif; ?>

        <?php if (!$controla): ?>
            <div class="aviso-flash flash-info">
                El <strong>inventario está apagado</strong> en este negocio: las compras se
                guardan como registro de lo que llegó, pero <strong>no suman stock</strong>.
                <a href="inventario.php?negocio_id=<?= $negocioId ?>">Encenderlo</a> si quieres
                llevar existencias.
            </div>
        <?php endif; ?>

        <!-- ================= Registrar lo que llegó (plegado por defecto) ================= -->
        <div class="panel panel-filtros<?= $registrarAbierto ? '' : ' colapsado' ?>" id="panelRegistrarCompra">
            <button type="button" class="panel-filtros-cab" id="btnToggleRegistrarCompra"
                    aria-expanded="<?= $registrarAbierto ? 'true' : 'false' ?>">
                <h2>Registrar mercadería recibida</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <div class="panel-colapsable-cuerpo">
                <p class="texto-ayuda">
                    Pega una línea por producto: <strong>código, cantidad</strong> y, si quieres,
                    el <strong>costo unitario</strong>. Los códigos que no estén en el catálogo se
                    informan y no se cargan (no se inventan productos solos).
                </p>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="compra">
                    <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                    <div class="filtros">
                        <div class="campo campo-proveedor-combo" style="flex:1 1 220px">
                            <label>Proveedor</label>
                            <div class="combo-proveedor" id="comboProveedorCompra">
                                <input type="text" id="inputProveedorCompra" autocomplete="off"
                                       value="<?= e($previoProv) ?>" placeholder="Buscar proveedor (opcional)" style="width:100%">
                                <div class="combo-proveedor-lista" id="listaComboProveedorCompra" hidden>
                                    <p class="combo-proveedor-vacio" hidden>Ningún proveedor coincide.</p>
                                </div>
                            </div>
                            <input type="hidden" name="proveedor_id" id="proveedorIdCompra" value="<?= $previoProv !== '' ? (int)$previo['proveedor_id'] : '' ?>">
                        </div>
                        <div class="campo">
                            <label>Fecha</label>
                            <input type="date" name="fecha" value="<?= e($previo['fecha'] ?? date('Y-m-d')) ?>" max="<?= date('Y-m-d') ?>">
                        </div>
                        <?php if ($facturas): ?>
                        <div class="campo" style="flex:1 1 260px">
                            <label>Enlazar con una factura escaneada (opcional)</label>
                            <select name="factura_id" style="width:100%">
                                <option value="">— Ninguna —</option>
                                <?php foreach ($facturas as $f): ?>
                                    <option value="<?= (int)$f['id'] ?>"<?= (int)($previo['factura_id'] ?? 0) === (int)$f['id'] ? ' selected' : '' ?>>
                                        <?= e($f['proveedor'] ?: 'Sin proveedor') ?>
                                        <?= $f['numero_factura'] ? '· N° ' . e($f['numero_factura']) : '' ?>
                                        · <?= e(fecha_dmy($f['fecha'])) ?> · <?= clp($f['total']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="campo">
                        <label>Lo que llegó (código, cantidad y costo por línea)</label>
                        <textarea name="detalle" rows="8" required style="width:100%;font-family:monospace" placeholder="7801234567890 24 850
1100000100 10 1200
7802820331530 6"><?= e($previo['detalle'] ?? '') ?></textarea>
                        <small class="texto-tenue">Para decimales puedes usar coma o punto: 1,5 kilos. El costo es opcional: queda en
                            el historial de la compra y no cambia el costo del producto.</small>
                    </div>
                    <div class="campo">
                        <label>Los costos que escribí son</label>
                        <?php foreach (['neto' => 'Netos (sin IVA)', 'iva' => 'Con IVA incluido'] as $v => $t): ?>
                            <label style="display:inline-flex;align-items:center;gap:6px;margin-right:18px;font-weight:400">
                                <input type="radio" name="costo_base" value="<?= $v ?>" style="min-width:0"<?= ($previo['costo_base'] ?? '') === $v ? ' checked' : '' ?>> <?= $t ?>
                            </label>
                        <?php endforeach; ?>
                        <small class="texto-tenue" style="display:block">Siempre se guardan netos.</small>
                    </div>
                    <div class="campo">
                        <label>Nota (opcional)</label>
                        <input type="text" name="nota" value="<?= e($previo['nota'] ?? '') ?>" placeholder="Pedido del martes">
                    </div>
                    <div class="form-acciones">
                        <button class="btn verde" type="submit">Registrar y sumar al stock</button>
                    </div>
                </form>
            </div>
        </div>
        <script type="application/json" id="datosProveedoresCompra"><?= json_encode(
            array_map(fn($p) => ['id' => (int)$p['id'], 'nombre' => $p['nombre']], $proveedores),
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
        ) ?></script>
        <script>
          (function () {
            // Plegado de "Registrar mercadería recibida": mismo patrón que
            // "Filtros" (panel_facturas.php) y "Nuevo proveedor" (proveedores/index.php).
            var panel = document.getElementById('panelRegistrarCompra');
            var btn = document.getElementById('btnToggleRegistrarCompra');
            if (panel && btn) {
              btn.addEventListener('click', function () {
                var abierto = !panel.classList.contains('colapsado');
                panel.classList.toggle('colapsado', abierto);
                btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
              });
            }

            // Buscador de proveedor: mismo patrón que .combo-proveedor en
            // Nuevo/Editar producto, pero de una sola selección (no chips) y
            // filtrando en el navegador sobre la lista ya acotada al negocio
            // que la propia página entrega (sin pedirle nada nuevo al servidor).
            var input = document.getElementById('inputProveedorCompra');
            var lista = document.getElementById('listaComboProveedorCompra');
            var hidden = document.getElementById('proveedorIdCompra');
            var caja = document.getElementById('comboProveedorCompra');
            if (!input || !lista || !hidden || !caja) return;
            var avisoVacio = lista.querySelector('.combo-proveedor-vacio');
            var datos = [];
            try {
              datos = JSON.parse(document.getElementById('datosProveedoresCompra').textContent || '[]');
            } catch (e) { datos = []; }
            var seleccionNombre = input.value;

            function cerrar() { lista.hidden = true; }

            function pintar(filtro) {
              lista.querySelectorAll('.combo-proveedor-opcion').forEach(function (n) { n.remove(); });
              var q = filtro.trim().toLowerCase();
              var coincidencias = (q === '' ? datos : datos.filter(function (p) {
                return p.nombre.toLowerCase().indexOf(q) !== -1;
              })).slice(0, 30);
              coincidencias.forEach(function (p) {
                var op = document.createElement('div');
                op.className = 'combo-proveedor-opcion';
                op.textContent = p.nombre;
                op.addEventListener('mousedown', function (e) {
                  e.preventDefault(); // no perder el foco antes del click
                  input.value = p.nombre;
                  seleccionNombre = p.nombre;
                  hidden.value = p.id;
                  cerrar();
                });
                lista.insertBefore(op, avisoVacio);
              });
              avisoVacio.hidden = coincidencias.length > 0;
              lista.hidden = false;
            }

            input.addEventListener('focus', function () { pintar(input.value); });
            input.addEventListener('input', function () {
              if (input.value !== seleccionNombre) hidden.value = '';
              pintar(input.value);
            });
            input.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
            document.addEventListener('click', function (e) { if (!caja.contains(e.target)) cerrar(); });
          })();
        </script>

        <!-- ================= Filtros del historial ================= -->
        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltrosCompras">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltrosCompras"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form class="filtros" method="get">
                <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                <div class="campo">
                    <label>Desde</label>
                    <input type="date" name="desde" value="<?= e($fDesde) ?>">
                </div>
                <div class="campo">
                    <label>Hasta</label>
                    <input type="date" name="hasta" value="<?= e($fHasta) ?>">
                </div>
                <div class="campo">
                    <label>Proveedor</label>
                    <select name="proveedor">
                        <option value="0">Todos</option>
                        <?php foreach ($proveedores as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= $fProveedor === (int)$p['id'] ? 'selected' : '' ?>>
                                <?= e($p['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Filtrar</button>
                    <a class="btn gris" href="compras.php?negocio_id=<?= $negocioId ?>">Limpiar</a>
                </div>
            </form>
        </div>
        <script>
          (function () {
            var panel = document.getElementById('panelFiltrosCompras');
            var btn = document.getElementById('btnToggleFiltrosCompras');
            if (!panel || !btn) return;
            btn.addEventListener('click', function () {
              var abierto = !panel.classList.contains('colapsado');
              panel.classList.toggle('colapsado', abierto);
              btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
            });
          })();
        </script>

        <!-- ================= Historial ================= -->
        <div class="resumen">
            <?= $total ?> compra(s)<?= $paginas > 1 ? " · página $pagina de $paginas" : '' ?>
        </div>
        <div class="panel">
            <?php if (!$compras): ?>
                <p class="vacio">No hay compras que coincidan. Registra la primera con "Registrar mercadería recibida".</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr>
                            <th>Fecha</th><th>Proveedor</th><th class="col-num">Productos</th>
                            <th class="col-num">Total neto</th><th class="col-ocultar-movil">Nota</th>
                            <th class="col-ocultar-movil">Quién</th><th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($compras as $c): ?>
                            <tr>
                                <td class="nowrap"><?= e(fecha_dmy($c['fecha'])) ?></td>
                                <td><?= e($c['proveedor'] ?: '—') ?></td>
                                <td class="col-num"><?= (int)$c['n_items'] ?></td>
                                <td class="col-num"><?= $c['total'] !== null ? clp($c['total']) : '—' ?></td>
                                <td class="col-ocultar-movil texto-tenue"><?= e($c['nota'] ?: '—') ?></td>
                                <td class="col-ocultar-movil texto-tenue"><?= e($c['usuario'] ?: '—') ?></td>
                                <td><a class="btn sm gris" href="compras.php?negocio_id=<?= $negocioId ?>&ver=<?= (int)$c['id'] ?>">Ver</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($paginas > 1): ?>
            <div class="paginacion">
                <?php
                $pBase = $_GET; unset($pBase['p']);
                $urlPagina = fn(int $n) => 'compras.php?' . http_build_query(['negocio_id' => $negocioId] + $pBase + ['p' => $n]);
                ?>
                <?php if ($pagina > 1): ?>
                    <a class="btn gris sm" href="<?= e($urlPagina($pagina - 1)) ?>">← Anteriores</a>
                <?php endif; ?>
                <span class="texto-tenue">Página <?= $pagina ?> de <?= $paginas ?></span>
                <?php if ($pagina < $paginas): ?>
                    <a class="btn gris sm" href="<?= e($urlPagina($pagina + 1)) ?>">Siguientes →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($detalle): ?>
        <div class="panel">
            <h2 class="panel-titulo">Detalle de la compra</h2>
            <div class="tabla-wrap">
                <table>
                    <thead><tr>
                        <th>Código</th><th>Producto</th>
                        <th class="col-num">Cantidad</th><th class="col-num">Costo neto</th><th class="col-num">Total neto</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($detalle as $d): ?>
                        <tr>
                            <td class="texto-tenue"><?= e($d['codigo']) ?></td>
                            <td><?= e($d['nombre']) ?></td>
                            <td class="col-num"><?= n3c_vista($d['cantidad']) ?></td>
                            <td class="col-num"><?= $d['costo_unitario'] !== null ? clp_costo($d['costo_unitario']) : '—' ?></td>
                            <td class="col-num"><?= $d['total'] !== null ? clp($d['total']) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
