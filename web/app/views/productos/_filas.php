<?php
/**
 * Filas de la tabla de Productos: compartidas por el render completo
 * (incluida directamente desde productos/listado.php) y la respuesta AJAX
 * del scroll infinito (ProductosController::listado(), ?ajax=1&pagina=N).
 * Variable: $filas. Autocontenida (no depende de closures de listado.php)
 * para poder incluirse en cualquiera de los dos contextos.
 */
require_once dirname(__DIR__, 3) . '/lib/ui.php';

/** Unidades vendidas, sin ceros decimales de sobra (los productos a granel venden fracciones de kilo). */
$fmtUnidades = function ($v): string {
    $n = (float)$v;
    if ($n == 0) return '0';
    $txt = number_format($n, 2, ',', '.');
    return rtrim(rtrim($txt, '0'), ',');
};
/** Solo el primer nombre, para que "Modificado por" ocupe menos espacio en esta tabla. */
$primerNombre = function (string $nombre): string {
    $partes = preg_split('/\s+/', trim($nombre));
    return $partes[0] !== '' ? $partes[0] : $nombre;
};
/** El Excel de Eleventa deja literalmente "- Sin Departamento -" en vez de vacío; acá se achica a un simple "-". */
$fmtDepto = function (?string $d): string {
    $d = trim((string)$d);
    return ($d === '' || $d === '- Sin Departamento -') ? '—' : $d;
};
?>
<?php foreach ($filas as $p): ?>
    <tr class="fila-clickeable<?= $p['activo'] ? '' : ' fila-inactiva' ?>" data-href="producto_form.php?id=<?= (int)$p['id'] ?>">
        <td><?= h($p['codigo']) ?></td>
        <td>
            <?= h($p['nombre']) ?>
            <?php if (!$p['activo']): ?><span class="badge-inactivo">Inactivo</span><?php endif; ?>
        </td>
        <td class="col-ocultar-movil col-nowrap col-centro"><?= h($fmtDepto($p['departamento'])) ?></td>
        <td class="col-num col-precio"><?= clp($p['precio_venta']) ?></td>
        <td class="col-nowrap hist-fecha">
            <?php if ($p['actualizado_en']): ?>
                <span class="hf-dia"><?= h(date('d-m-Y', strtotime($p['actualizado_en']))) ?></span>
                <span class="hf-hora"><?= h(date('H:i', strtotime($p['actualizado_en']))) ?> hrs</span>
            <?php else: ?>—<?php endif; ?>
        </td>
        <td class="col-ocultar-movil col-nowrap">
            <?php if ($p['editor']): ?>
                <?= chip_usuario($primerNombre($p['editor']), $p['editor_color'], $p['editor']) ?>
            <?php else: ?><span class="texto-tenue">—</span><?php endif; ?>
        </td>
        <td class="col-num"><span class="chip-vendidos"><?= h($fmtUnidades($p['unidades_vendidas'])) ?></span></td>
        <td class="col-nowrap col-venta"><?= punto_venta($p['ultima_venta']) ?></td>
        <td>
            <span class="acciones-fila">
                <a class="btn-icono" href="historial_productos.php?q=<?= urlencode($p['codigo']) ?>"
                   title="Historial de cambios" aria-label="Historial de cambios"><?= icono('reloj') ?></a>
                <form method="post" class="inline-form">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="toggle_activo">
                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                    <input type="hidden" name="nuevo" value="<?= $p['activo'] ? '0' : '1' ?>">
                    <button class="btn-icono" type="submit"
                            title="<?= $p['activo'] ? 'Marcar inactivo' : 'Reactivar' ?>"
                            aria-label="<?= $p['activo'] ? 'Marcar inactivo' : 'Reactivar' ?>"><?= icono('activar') ?></button>
                </form>
            </span>
        </td>
    </tr>
<?php endforeach; ?>
