<?php
/**
 * Vista de app/Controllers/InventarioController::index().
 *
 * Fase 9 (despliegue): esta pantalla ya es la real (web/inventario.php la
 * puentea directo a este Controlador), así que usa el layout completo del
 * panel (cabecera_dashboard/pie_dashboard), igual que el resto del sitio.
 *
 * Variables disponibles: $usuario, $negocios, $negocioId, $esAdmin, $error,
 * $aviso, $controla, $resumen, $q, $solo, $lista, $verKardex, $kardex,
 * $prodKardex.
 *
 * Rediseño visual (a pedido del dueño, etapa "Inventario" de la mejora de
 * Compras/Inventario): mismo patrón cab-modulo-der + pastilla de negocio que
 * Compras, ícono propio (antes compartía el path de 'productos'), el panel
 * "Buscar productos" se pliega por defecto (mismo patrón que los demás
 * paneles de filtro del sitio), y los dos <details> de abajo (cargar conteo /
 * apagar inventario) pasan a usar el patrón estándar de .bloque +
 * .bloque-cuerpo (tenían la única combinación "bloque panel" del sitio, que
 * duplicaba el padding, y un <h2> metido dentro de <summary> que ningún otro
 * <details> del sistema usa). Nada de esto cambia las reglas de negocio del
 * inventario ni la base de datos.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

// Si algo no se entendió, lo escrito vuelve a la pantalla para corregirlo.
$previo = $error !== '' ? $_POST : [];
$previoDe = fn(string $accion, int $pid) => ($previo['accion'] ?? '') === $accion && (int)($previo['producto_id'] ?? 0) === $pid ? $previo : [];

function n3inv($v) { return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ','); }

const KARDEX_ETIQUETAS_VISTA = [
    'inicial'    => 'Conteo',      'venta'      => 'Venta',
    'compra'     => 'Compra',      'ajuste'     => 'Ajuste',
    'merma'      => 'Merma',       'devolucion' => 'Devolución',
];

$negocioActual = null;
foreach ($negocios as $n) { if ((int)$n['id'] === $negocioId) { $negocioActual = $n; break; } }
?>
<?php cabecera_dashboard($usuario, 'inventario', 'Inventario'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('inventario') ?></span>
                <h2>Inventario</h2>
            </div>
            <div class="cab-modulo-der">
                <?php if (count($negocios) > 1): ?>
                    <form method="get" class="selector-negocio-cab">
                        <label for="selectNegocioInventario">Negocio:</label>
                        <select name="negocio_id" id="selectNegocioInventario" onchange="this.form.submit()">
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
                <a class="btn-pastilla btn-pastilla-gris" href="compras.php?negocio_id=<?= $negocioId ?>">
                    <?= icono('compras') ?> Compras
                </a>
                <a class="btn-pastilla btn-pastilla-gris" href="productos.php">
                    <?= icono('productos') ?> Catálogo
                </a>
            </div>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($aviso): ?><div class="aviso-flash flash-ok"><?= e($aviso) ?></div><?php endif; ?>

        <?php if (!$controla): ?>
            <!-- ================= Apagado ================= -->
            <div class="panel aviso-compartido">
                <h2 class="panel-titulo">El inventario está apagado en este negocio</h2>
                <p>
                    Puedes vender perfectamente sin llevar existencias: el POS no menciona el
                    stock en ninguna parte. Enciéndelo solo cuando estés listo para
                    <strong>contar los productos y mantener el conteo al día</strong> — un stock
                    mal mantenido es peor que no tener stock, porque da números falsos: si
                    recibes mercadería y no la cargas, el sistema va a decir que tienes menos de
                    lo que tienes.
                </p>
            </div>
            <div class="panel">
                <?php if ($esAdmin): ?>
                    <form method="post" onsubmit="return confirm('¿Encender el control de inventario en este negocio? Desde ahora las ventas van a descontar stock.')">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="control">
                        <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                        <input type="hidden" name="encender" value="1">
                        <button class="btn verde" type="submit">Encender el inventario aquí</button>
                    </form>
                <?php else: ?>
                    <p class="vacio">Pídele a un administrador que lo encienda.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- ================= Resumen ================= -->
            <div class="ingresos-stats stats-compactas">
                <div class="stat-card">
                    <span class="stat-label">Productos con existencias</span>
                    <span class="stat-valor"><?= (int)$resumen['con_stock'] ?></span>
                    <span class="stat-comp texto-tenue">de <?= (int)$resumen['total_catalogo'] ?> del catálogo</span>
                </div>
                <div class="stat-card t-verde">
                    <span class="stat-label">Valor a costo neto</span>
                    <span class="stat-valor"><?= clp($resumen['valor_costo']) ?: '$0' ?></span>
                    <span class="stat-comp texto-tenue">sin IVA<?= (int)$resumen['sin_costo'] ? ' · faltan ' . (int)$resumen['sin_costo'] . ' sin costo' : '' ?></span>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Valor a precio de venta</span>
                    <span class="stat-valor"><?= clp($resumen['valor_venta']) ?: '$0' ?></span>
                    <span class="stat-comp texto-tenue">con IVA: no se compara directo con el costo</span>
                </div>
                <a class="stat-card <?= (int)$resumen['bajos'] ? 't-naranjo' : '' ?>"
                   href="inventario.php?negocio_id=<?= $negocioId ?>&solo=bajos">
                    <span class="stat-label">Bajo el mínimo</span>
                    <span class="stat-valor <?= (int)$resumen['bajos'] ? 'valor-naranjo' : '' ?>">
                        <?= (int)$resumen['bajos'] ?>
                    </span>
                    <span class="stat-comp texto-tenue">hay que reponer</span>
                </a>
                <a class="stat-card <?= (int)$resumen['negativos'] ? 't-rojo' : '' ?>"
                   href="inventario.php?negocio_id=<?= $negocioId ?>&solo=negativos">
                    <span class="stat-label">En negativo</span>
                    <span class="stat-valor <?= (int)$resumen['negativos'] ? 'valor-rojo' : '' ?>">
                        <?= (int)$resumen['negativos'] ?>
                    </span>
                    <span class="stat-comp texto-tenue">revisar el conteo</span>
                </a>
            </div>

            <!-- ================= Buscar (plegable, mismo patrón que Compras) ================= -->
            <?php $filtrosActivos = ($q !== '' || $solo !== ''); ?>
            <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltrosInventario">
                <button type="button" class="panel-filtros-cab" id="btnToggleFiltrosInventario"
                        aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                    <h2>Buscar productos</h2>
                    <span class="chevron"><?= icono('chevron') ?></span>
                </button>
                <form method="get" class="filtros">
                    <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                    <div class="campo" style="flex:1 1 240px">
                        <label>Código o nombre</label>
                        <input type="text" name="q" value="<?= e($q) ?>" autocomplete="off"
                               placeholder="Coca Cola o 7801234567890" style="width:100%">
                    </div>
                    <div class="campo">
                        <label>Mostrar</label>
                        <select name="solo">
                            <option value="">Todos</option>
                            <option value="con_stock" <?= $solo === 'con_stock' ? 'selected' : '' ?>>Con existencias</option>
                            <option value="bajos"     <?= $solo === 'bajos' ? 'selected' : '' ?>>Bajo el mínimo</option>
                            <option value="negativos" <?= $solo === 'negativos' ? 'selected' : '' ?>>En negativo</option>
                        </select>
                    </div>
                    <div class="filtros-botones">
                        <button class="btn" type="submit">Buscar</button>
                        <a class="btn gris" href="inventario.php?negocio_id=<?= $negocioId ?>">Limpiar</a>
                    </div>
                </form>
            </div>
            <script>
              (function () {
                var panel = document.getElementById('panelFiltrosInventario');
                var btn = document.getElementById('btnToggleFiltrosInventario');
                if (!panel || !btn) return;
                btn.addEventListener('click', function () {
                  var abierto = !panel.classList.contains('colapsado');
                  panel.classList.toggle('colapsado', abierto);
                  btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
                });
              })();
            </script>

            <!-- ================= Resultados ================= -->
            <div class="panel">
                <?php if ($q === '' && $solo === ''): ?>
                    <p class="vacio">Busca un producto o elige un filtro para ver las existencias.</p>
                <?php elseif (!$lista): ?>
                    <p class="vacio">No hay productos que coincidan.</p>
                <?php else: ?>
                    <div class="resumen"><?= count($lista) ?> producto(s)</div>
                    <div class="tabla-wrap">
                        <table>
                            <thead><tr>
                                <th>Código</th><th>Producto</th><th class="col-ocultar-movil">Categoría</th>
                                <th class="col-num">Stock</th><th class="col-num col-ocultar-movil">Mínimo</th>
                                <th class="col-num col-ocultar-movil">Valor a costo neto</th><th></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($lista as $p): ?>
                                <?php
                                $neg0 = (float)$p['stock'] < 0;
                                $bajo = !$neg0 && $p['stock_minimo'] !== null && (float)$p['stock'] <= (float)$p['stock_minimo'];
                                ?>
                                <tr>
                                    <td class="texto-tenue"><?= e($p['codigo']) ?></td>
                                    <td><?= e($p['nombre']) ?></td>
                                    <td class="texto-tenue col-ocultar-movil"><?= e($p['departamento'] ?: '—') ?></td>
                                    <td class="col-num">
                                        <span class="stock-val <?= $neg0 ? 'st-neg' : ($bajo ? 'st-bajo' : '') ?>">
                                            <?= n3inv($p['stock']) ?>
                                        </span>
                                    </td>
                                    <td class="col-num texto-tenue col-ocultar-movil"><?= $p['stock_minimo'] !== null ? n3inv($p['stock_minimo']) : '—' ?></td>
                                    <td class="col-num texto-tenue col-ocultar-movil"><?= (float)$p['precio_costo'] > 0 ? clp((float)$p['stock'] * (float)$p['precio_costo']) : '—' ?></td>
                                    <td>
                                        <a class="btn sm gris" href="inventario.php?negocio_id=<?= $negocioId ?>&q=<?= urlencode($q) ?>&kardex=<?= (int)$p['id'] ?>">Movimientos</a>
                                    </td>
                                </tr>
                                <tr class="fila-acciones">
                                    <td colspan="7">
                                        <?php $ant = $previoDe('ajuste', (int)$p['id']); $antMin = $previoDe('minimo', (int)$p['id']); ?>
                                        <div class="fila-acciones-grupo">
                                            <span class="fila-acciones-etiqueta">Ajustar stock</span>
                                            <form method="post" class="filtros filtros-compacto">
                                                <?= campo_csrf() ?>
                                                <input type="hidden" name="accion" value="ajuste">
                                                <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                                                <input type="hidden" name="producto_id" value="<?= (int)$p['id'] ?>">
                                                <div class="campo">
                                                    <select name="tipo">
                                                        <option value="ajuste">Ajuste</option>
                                                        <option value="merma"<?= ($ant['tipo'] ?? '') === 'merma' ? ' selected' : '' ?>>Merma (se perdió)</option>
                                                    </select>
                                                </div>
                                                <div class="campo">
                                                    <select name="modo">
                                                        <option value="sumar">Sumar/restar</option>
                                                        <option value="dejar_en"<?= ($ant['modo'] ?? '') === 'dejar_en' ? ' selected' : '' ?>>Dejar en</option>
                                                    </select>
                                                </div>
                                                <div class="campo">
                                                    <input type="text" name="cantidad" inputmode="decimal" value="<?= e($ant['cantidad'] ?? '') ?>"
                                                           placeholder="cantidad" required style="width:100px">
                                                </div>
                                                <div class="campo" style="flex:1 1 180px">
                                                    <input type="text" name="motivo" value="<?= e($ant['motivo'] ?? '') ?>" placeholder="Motivo *" required style="width:100%">
                                                </div>
                                                <div class="campo">
                                                    <button class="btn sm" type="submit">Aplicar</button>
                                                </div>
                                            </form>
                                        </div>
                                        <div class="fila-acciones-grupo">
                                            <span class="fila-acciones-etiqueta">Aviso de stock bajo</span>
                                            <form method="post" class="filtros filtros-compacto">
                                                <?= campo_csrf() ?>
                                                <input type="hidden" name="accion" value="minimo">
                                                <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                                                <input type="hidden" name="producto_id" value="<?= (int)$p['id'] ?>">
                                                <input type="hidden" name="q" value="<?= e($q) ?>">
                                                <div class="campo">
                                                    <input type="text" name="minimo" inputmode="decimal" style="width:110px"
                                                           value="<?= e($antMin['minimo'] ?? ($p['stock_minimo'] !== null ? str_replace('.', '', n3inv($p['stock_minimo'])) : '')) ?>"
                                                           placeholder="avisar bajo">
                                                </div>
                                                <div class="campo">
                                                    <button class="btn sm gris" type="submit">Guardar aviso</button>
                                                </div>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($prodKardex): ?>
            <!-- ================= Kardex ================= -->
            <div class="panel">
                <h2 class="panel-titulo">
                    Movimientos de <?= e($prodKardex['nombre']) ?>
                    <span class="texto-tenue"><?= e($prodKardex['codigo']) ?></span>
                </h2>
                <?php if (!$kardex): ?>
                    <p class="vacio">Este producto todavía no tiene movimientos.</p>
                <?php else: ?>
                    <div class="tabla-wrap">
                        <table>
                            <thead><tr>
                                <th>Cuándo</th><th>Qué</th><th class="col-num">Cantidad</th>
                                <th class="col-num">Quedaron</th><th class="col-ocultar-movil">Motivo</th>
                                <th class="col-ocultar-movil">Quién</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($kardex as $m): ?>
                                <tr>
                                    <td class="texto-tenue nowrap"><?= e(date('d-m-Y H:i', strtotime($m['creado_en']))) ?></td>
                                    <td><?= e(KARDEX_ETIQUETAS_VISTA[$m['tipo']] ?? $m['tipo']) ?></td>
                                    <td class="col-num">
                                        <span class="<?= (float)$m['cantidad'] < 0 ? 'valor-rojo' : 'valor-verde' ?>">
                                            <?= ((float)$m['cantidad'] > 0 ? '+' : '') . n3inv($m['cantidad']) ?>
                                        </span>
                                    </td>
                                    <td class="col-num"><?= n3inv($m['stock_resultante']) ?></td>
                                    <td class="texto-tenue col-ocultar-movil"><?= e($m['motivo'] ?: '—') ?></td>
                                    <td class="texto-tenue col-ocultar-movil"><?= e($m['usuario'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- ================= Conteo inicial ================= -->
            <details class="bloque"<?= ($previo['accion'] ?? '') === 'conteo' ? ' open' : '' ?>>
                <summary><?= icono('subir') ?> Cargar un conteo</summary>
                <div class="bloque-cuerpo">
                    <p class="texto-ayuda">
                        Para la toma de inventario: pega una línea por producto con el
                        <strong>código y la cantidad contada</strong>. El sistema deja el stock
                        exactamente en esa cantidad. Para decimales puedes usar coma o punto: 1,5 kilos.
                    </p>
                    <form method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="conteo">
                        <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                        <div class="campo">
                            <label>Conteo (código y cantidad por línea)</label>
                            <textarea name="conteo" rows="8" style="width:100%;font-family:monospace" placeholder="7801234567890 24
1100000100 8,5
7802820331530 12"><?= e($previo['conteo'] ?? '') ?></textarea>
                        </div>
                        <div class="form-acciones">
                            <button class="btn" type="submit">Cargar conteo</button>
                        </div>
                    </form>
                </div>
            </details>

            <?php if ($esAdmin): ?>
            <details class="bloque">
                <summary>Apagar el inventario</summary>
                <div class="bloque-cuerpo">
                    <p class="texto-ayuda">
                        El POS deja de hablar de stock y las ventas dejan de descontar. Las
                        existencias y el historial <strong>no se borran</strong>: quedan tal cual
                        por si lo vuelves a encender.
                    </p>
                    <form method="post" onsubmit="return confirm('¿Apagar el control de inventario en este negocio?')">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="control">
                        <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                        <button class="btn rojo" type="submit">Apagar el inventario aquí</button>
                    </form>
                </div>
            </details>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <script>
    Array.prototype.forEach.call(document.querySelectorAll('input[inputmode=numeric]'), function (el) {
        el.addEventListener('input', function () {
            var v = el.value.replace(/[^0-9.]/g, '');
            if (v !== el.value) el.value = v;
        });
    });
    </script>
    <?php pie_dashboard(); ?>
