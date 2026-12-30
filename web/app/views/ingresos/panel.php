<?php
/**
 * Vista de app/Controllers/IngresosController::panel().
 * Variables disponibles: $usuario, $negocios, $mismoNegocio, $fNegocio, $fDesde,
 * $fHasta, $fCajero, $cortes, $cajerosFiltro, $viendo, $fueraCierre.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'ingresos', 'Ingresos'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('ingresos') ?></span>
                <h2>Ingresos</h2>
            </div>
            <div class="cab-modulo-der">
                <span class="badge-negocio">
                    <?= icono('negocios') ?>
                    Viendo: <strong><?= e($viendo) ?></strong>
                </span>
            </div>
        </div>

        <!-- Filtros (plegable: mismo patrón que Facturas/Fiados/Gastos) -->
        <?php // $fDesde/$fHasta siempre vienen con un valor por defecto (mes actual) desde el
        // Controlador, así que para saber si el usuario realmente filtró hay que mirar el GET crudo.
        $filtrosActivos = (isset($_GET['desde']) || isset($_GET['hasta']) || $fNegocio !== 0 || $fCajero !== 0); ?>
        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form class="filtros" method="get">
                <?php if (!$mismoNegocio): ?>
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio">
                        <option value="0">Todos los negocios</option>
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $fNegocio === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="campo">
                    <label>Desde</label>
                    <input type="date" name="desde" value="<?= e($fDesde) ?>">
                </div>
                <div class="campo">
                    <label>Hasta</label>
                    <input type="date" name="hasta" value="<?= e($fHasta) ?>">
                </div>
                <div class="campo">
                    <label>Cajero</label>
                    <select name="cajero">
                        <option value="0">Todos los cajeros</option>
                        <?php foreach ($cajerosFiltro as $cj): ?>
                            <option value="<?= (int)$cj['id'] ?>" <?= $fCajero === (int)$cj['id'] ? 'selected' : '' ?>>
                                <?= e($cj['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Filtrar</button>
                    <a class="btn gris" href="ingresos.php">Limpiar</a>
                </div>
            </form>
        </div>
        <script>
          // Panel de Filtros plegable: mismo patrón que panel_facturas.php / fiados.php / gastos.php.
          (function () {
            var panel = document.getElementById('panelFiltros');
            var btn = document.getElementById('btnToggleFiltros');
            if (!panel || !btn) return;
            btn.addEventListener('click', function () {
              var abierto = !panel.classList.contains('colapsado');
              panel.classList.toggle('colapsado', abierto);
              btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
            });
          })();
        </script>

        <h2 class="panel-titulo"><?= count($cortes) ?> corte<?= count($cortes) === 1 ? '' : 's' ?></h2>

        <?php if (!$cortes): ?>
            <p class="vacio">No hay cortes en el período seleccionado.<br>
                El corte se genera solo al cerrar la caja en el POS.</p>
        <?php else: ?>
            <div class="tabla-wrap tabla-cortes">
                    <table>
                        <thead><tr>
                            <th>Cierre</th>
                            <?php if (!$mismoNegocio): ?><th>Negocio</th><?php endif; ?>
                            <th>Caja</th><th class="col-cajero">Cajero</th>
                            <th class="col-num col-ventas">Ventas</th><th class="col-num">Efectivo</th>
                            <th class="col-num">Tarjeta</th><th class="col-num">Salidas</th>
                            <th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($cortes as $c): ?>
                            <tr>
                                <td class="hist-fecha">
                                    <span class="hf-dia"><?= e(date('d-m-Y', strtotime($c['cerrado_en']))) ?></span>
                                    <span class="hf-hora"><?= e(date('H:i', strtotime($c['cerrado_en']))) ?></span>
                                </td>
                                <?php if (!$mismoNegocio): ?>
                                    <td><?= chip_negocio((int)$c['negocio_id'], $c['negocio'], false) ?></td>
                                <?php endif; ?>
                                <td><?= e($c['caja'] ?: '—') ?></td>
                                <td class="col-cajero">
                                    <?php if ($c['cajero']): ?>
                                        <?= chip_usuario($c['cajero'], color_por_id((int)$c['cajero_id'])) ?>
                                    <?php else: ?><span class="texto-tenue">—</span><?php endif; ?>
                                </td>
                                <td class="col-num col-ventas"><?= clp($c['ventas_totales']) ?></td>
                                <td class="col-num col-efectivo"><?= clp($c['ventas_efectivo']) ?></td>
                                <td class="col-num col-tarjeta"><?= clp($c['ventas_tarjeta']) ?></td>
                                <td class="col-num col-salidas"><?= clp($c['salidas_caja']) ?></td>
                                <td>
                                    <a class="btn-ver-corte" href="corte.php?id=<?= (int)$c['id'] ?>">
                                        <?= icono('documento') ?> Ver
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
        <?php endif; ?>

        <?php if ($fueraCierre): ?>
        <!-- Ventas de cajas ya cerradas que un administrador registró después. No
             están en ningún corte: se listan aparte y se suman en los informes. -->
        <h2 class="panel-titulo" style="margin-top:26px;" id="fuera-cierre">
            <?= count($fueraCierre) ?> venta<?= count($fueraCierre) === 1 ? '' : 's' ?> fuera de cierre
            <span class="texto-tenue">· <?= clp(array_sum(array_column($fueraCierre, 'total'))) ?></span>
        </h2>
        <p class="saludo-sub">Se registraron después de cerrar su caja. No están incluidas en los cortes de arriba.</p>
        <div class="tabla-wrap tabla-cortes">
            <table>
                <thead><tr>
                    <th>Venta</th>
                    <?php if (!$mismoNegocio): ?><th>Negocio</th><?php endif; ?>
                    <th>Caja</th><th class="col-cajero">Vendedora</th>
                    <th class="col-num col-ventas">Total</th><th class="col-num">Efectivo</th>
                    <th>Registrada por</th><th>Efectivo en el arqueo</th><th></th>
                </tr></thead>
                <tbody>
                <?php foreach ($fueraCierre as $v): ?>
                    <tr>
                        <td class="hist-fecha">
                            <span class="hf-dia"><?= e(date('d-m-Y', strtotime($v['fecha']))) ?></span>
                            <span class="hf-hora"><?= e(date('H:i', strtotime($v['fecha']))) ?> · N° <?= (int)$v['folio'] ?></span>
                        </td>
                        <?php if (!$mismoNegocio): ?><td><?= chip_negocio((int)$v['negocio_id'], $v['negocio'], false) ?></td><?php endif; ?>
                        <td><?= e($v['caja'] ?: '—') ?></td>
                        <td class="col-cajero"><?= e($v['vendedora'] ?: '—') ?></td>
                        <td class="col-num col-ventas"><?= clp($v['total']) ?></td>
                        <td class="col-num col-efectivo"><?= clp($v['efectivo']) ?: '$0' ?></td>
                        <td class="hist-fecha">
                            <span class="hf-dia"><?= e($v['regularizada_nombre']) ?></span>
                            <span class="hf-hora"><?= e(date('d-m-Y H:i', strtotime($v['regularizada_en']))) ?></span>
                        </td>
                        <td><?php [$txtC, $claseC] = conciliacion_vfc($v); ?><span class="badge-carga <?= $claseC ?>"><?= e($txtC) ?></span></td>
                        <td><?php if ($v['corte_id']): ?>
                            <a class="btn-ver-corte" href="corte.php?id=<?= (int)$v['corte_id'] ?>#fuera-cierre"><?= icono('documento') ?> Ver</a>
                        <?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
