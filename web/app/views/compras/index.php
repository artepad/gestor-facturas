<?php
/**
 * Vista de app/Controllers/ComprasController::index().
 *
 * Fase 9 (despliegue): esta pantalla ya es la real (web/compras.php la
 * puentea directo a este Controlador), así que usa el layout completo del
 * panel (cabecera_dashboard/pie_dashboard), igual que el resto del sitio.
 *
 * Variables disponibles: $usuario, $negocios, $negocioId, $error, $aviso,
 * $controla, $proveedores (solo para el combo de abajo), $compras, $verId,
 * $detalle, $facturas. El directorio de proveedores (crear, ver sus
 * productos, sus representantes) vive en su propio módulo — ver
 * proveedores/index.php.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

function n3c_vista($v) { return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ','); }
?>
<?php cabecera_dashboard($usuario, 'compras', 'Compras'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-turquesa">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('inventario') ?></span>
                <h2>Compras</h2>
            </div>
            <div class="cab-botones">
                <a class="btn gris" href="inventario.php?negocio_id=<?= $negocioId ?>">Inventario</a>
                <?php if (count($negocios) > 1): ?>
                <form method="get">
                    <select name="negocio_id" onchange="this.form.submit()">
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $negocioId === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($aviso): ?><div class="panel exito"><p><?= e($aviso) ?></p></div><?php endif; ?>

        <?php if (!$controla): ?>
            <div class="panel aviso-compartido">
                <p>
                    El <strong>inventario está apagado</strong> en este negocio: las compras se
                    guardan como registro de lo que llegó, pero <strong>no suman stock</strong>.
                    <a href="inventario.php?negocio_id=<?= $negocioId ?>">Encenderlo</a> si quieres
                    llevar existencias.
                </p>
            </div>
        <?php endif; ?>

        <!-- ================= Registrar lo que llegó ================= -->
        <div class="panel">
            <h2 class="panel-titulo">Registrar mercadería recibida</h2>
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
                    <div class="campo">
                        <label>Proveedor</label>
                        <select name="proveedor_id">
                            <option value="">— Sin especificar —</option>
                            <?php foreach ($proveedores as $p): ?>
                                <option value="<?= (int)$p['id'] ?>"><?= e($p['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Fecha</label>
                        <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>">
                    </div>
                    <?php if ($facturas): ?>
                    <div class="campo" style="flex:1 1 260px">
                        <label>Enlazar con una factura escaneada (opcional)</label>
                        <select name="factura_id" style="width:100%">
                            <option value="">— Ninguna —</option>
                            <?php foreach ($facturas as $f): ?>
                                <option value="<?= (int)$f['id'] ?>">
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
                    <textarea name="detalle" rows="8" required style="width:100%;font-family:monospace"
placeholder="7801234567890 24 850
1100000100 10 1200
7802820331530 6"></textarea>
                    <small class="texto-tenue">El costo es opcional; sirve para saber cuánto vale tu inventario.</small>
                </div>
                <div class="campo">
                    <label>Nota (opcional)</label>
                    <input type="text" name="nota" placeholder="Pedido del martes">
                </div>
                <div class="form-acciones">
                    <button class="btn verde" type="submit">Registrar y sumar al stock</button>
                </div>
            </form>
        </div>

        <!-- ================= Historial ================= -->
        <div class="panel">
            <h2 class="panel-titulo">Últimas compras</h2>
            <?php if (!$compras): ?>
                <p class="vacio">Todavía no hay compras registradas.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr>
                            <th>Fecha</th><th>Proveedor</th><th class="col-num">Productos</th>
                            <th class="col-num">Total</th><th>Nota</th><th>Quién</th><th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($compras as $c): ?>
                            <tr>
                                <td><?= e(fecha_dmy($c['fecha'])) ?></td>
                                <td><?= e($c['proveedor'] ?: '—') ?></td>
                                <td class="col-num"><?= (int)$c['n_items'] ?></td>
                                <td class="col-num"><?= $c['total'] !== null ? clp($c['total']) : '—' ?></td>
                                <td class="texto-tenue"><?= e($c['nota'] ?: '—') ?></td>
                                <td class="texto-tenue"><?= e($c['usuario'] ?: '—') ?></td>
                                <td><a class="btn sm gris" href="compras.php?negocio_id=<?= $negocioId ?>&ver=<?= (int)$c['id'] ?>">Ver</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($detalle): ?>
        <div class="panel">
            <h2 class="panel-titulo">Detalle de la compra</h2>
            <div class="tabla-wrap">
                <table>
                    <thead><tr>
                        <th>Código</th><th>Producto</th>
                        <th class="col-num">Cantidad</th><th class="col-num">Costo</th><th class="col-num">Total</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($detalle as $d): ?>
                        <tr>
                            <td class="texto-tenue"><?= e($d['codigo']) ?></td>
                            <td><?= e($d['nombre']) ?></td>
                            <td class="col-num"><?= n3c_vista($d['cantidad']) ?></td>
                            <td class="col-num"><?= $d['costo_unitario'] !== null ? clp($d['costo_unitario']) : '—' ?></td>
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
