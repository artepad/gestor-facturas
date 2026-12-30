<?php
/**
 * Bandeja del administrador (ReportesController::index()). Variables: $usuario, $f (filtros),
 * $reportes, $total, $pagina, $paginas, $cantidades, $negocios, $autores.
 */
use App\Models\Reporte;

require_once __DIR__ . '/_comun.php';

/** URL de la bandeja con los filtros actuales más los cambios pedidos ('' quita uno). */
$url = function (array $cambios) use ($f): string {
    $p = ['estado' => $f['estado'], 'prioridad' => $f['prioridad'], 'negocio' => $f['negocio_id'], 'vendedora' => $f['usuario_id'],
        'modulo' => $f['modulo'], 'tipo' => $f['tipo'], 'desde' => $f['desde'], 'hasta' => $f['hasta'], 'q' => $f['q'],
        'orden' => $f['orden'] === 'fecha' ? 'fecha' : ''];
    $p = array_filter($cambios + $p);
    return 'reportes.php' . ($p ? '?' . http_build_query($p) : '');
};
$opciones = function (array $lista, $elegido): string {
    $h = '';
    foreach ($lista as $k => $v) $h .= '<option value="' . e((string)$k) . '"' . ((string)$k === (string)$elegido ? ' selected' : '') . '>' . e($v) . '</option>';
    return $h;
};
$abierto = $f['prioridad'] || $f['negocio_id'] || $f['usuario_id'] || $f['modulo'] || $f['tipo'] || $f['desde'] || $f['hasta'] || $f['q'] !== ''
    || in_array($f['estado'], ['descartado', 'abiertos'], true);
$hayFiltro = $abierto || $f['estado'];
?>
<?php cabecera_dashboard($usuario, 'reportes', 'Reportes y sugerencias'); ?>
    <?= rp_css() ?>
    <div class="contenido rp-admin">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reportes') ?></span>
                <h2>Reportes y sugerencias</h2>
            </div>
        </div>
        <?php if ($error = App\Core\Session::flash('error')): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>

        <div class="rp-indicadores">
            <?php foreach (['pendiente' => 'Pendientes', 'revision' => 'En revisión', 'desarrollo' => 'En desarrollo', 'solucionado' => 'Solucionados'] as $k => $nombre):
                $activo = $f['estado'] === $k; ?>
                <a class="rp-ind rp-e-<?= $k ?><?= $activo ? ' activo' : '' ?>" href="<?= e($url(['estado' => $activo ? '' : $k])) ?>"
                   <?= $activo ? 'aria-current="true" title="Quitar este filtro"' : '' ?>>
                    <strong><?= $cantidades[$k] ?></strong><span><?= $nombre ?></span></a>
            <?php endforeach; ?>
        </div>

        <details class="rp-tarjeta rp-filtros" <?= $abierto ? 'open' : '' ?>>
            <summary>Buscar y filtrar <?= icono('chevron') ?></summary>
            <form method="get">
                <label class="rp-campo rp-ancho"><span class="rp-lbl">Buscar</span>
                    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Número o palabras de la descripción"></label>
                <label class="rp-campo"><span class="rp-lbl">Estado</span>
                    <select name="estado"><?= $opciones(['' => 'Todos', 'abiertos' => 'Sin resolver'] + Reporte::ESTADOS, $f['estado']) ?></select></label>
                <label class="rp-campo"><span class="rp-lbl">Prioridad</span>
                    <select name="prioridad"><?= $opciones(['' => 'Todas'] + Reporte::PRIORIDADES, $f['prioridad'] ?: '') ?></select></label>
                <label class="rp-campo"><span class="rp-lbl">Tipo</span>
                    <select name="tipo"><?= $opciones(['' => 'Todos'] + Reporte::TIPOS, $f['tipo']) ?></select></label>
                <label class="rp-campo"><span class="rp-lbl">Módulo</span>
                    <select name="modulo"><?= $opciones(['' => 'Todos'] + ['otro' => 'Otro'] + Reporte::modulos(), $f['modulo']) ?></select></label>
                <label class="rp-campo"><span class="rp-lbl">Negocio</span>
                    <select name="negocio"><?= $opciones(['' => 'Todos'] + array_column($negocios, 'nombre', 'id'), $f['negocio_id'] ?: '') ?></select></label>
                <label class="rp-campo"><span class="rp-lbl">Vendedora</span>
                    <select name="vendedora"><?= $opciones(['' => 'Todas'] + array_column($autores, 'nombre', 'id'), $f['usuario_id'] ?: '') ?></select></label>
                <label class="rp-campo"><span class="rp-lbl">Desde</span><input type="date" name="desde" value="<?= e($f['desde']) ?>"></label>
                <label class="rp-campo"><span class="rp-lbl">Hasta</span><input type="date" name="hasta" value="<?= e($f['hasta']) ?>"></label>
                <?php if ($f['orden'] === 'fecha'): ?><input type="hidden" name="orden" value="fecha"><?php endif; ?>
                <div class="rp-filtros-btns">
                    <button class="rp-enviar">Filtrar</button>
                    <a class="rp-btn" href="reportes.php">Limpiar</a>
                </div>
            </form>
        </details>

        <div class="rp-barra">
            <span><?= $total === 1 ? '1 reporte' : "$total reportes" ?><?= $paginas > 1 ? " · página $pagina de $paginas" : '' ?></span>
            <span class="rp-orden">Ordenar:
                <a href="<?= e($url(['orden' => ''])) ?>" <?= $f['orden'] === 'prioridad' ? 'aria-current="true"' : '' ?>>Más importantes</a>
                <a href="<?= e($url(['orden' => 'fecha'])) ?>" <?= $f['orden'] === 'fecha' ? 'aria-current="true"' : '' ?>>Más recientes</a>
            </span>
        </div>

        <?php if (!$reportes): ?>
            <div class="rp-tarjeta rp-vacio"><?= icono('reportes') ?><strong><?= $hayFiltro ? 'No hay reportes con esos filtros' : 'Todavía no hay reportes' ?></strong>
                <span><?= $hayFiltro ? 'Prueba con otra búsqueda o limpia los filtros.' : 'Aquí llegarán los avisos y sugerencias del equipo.' ?></span></div>
        <?php else: ?>
        <div class="rp-tarjeta rp-lista">
            <table>
                <thead><tr><th>N.º</th><th>Fecha</th><th>Tipo</th><th>Descripción</th><th>Módulo</th><th>Negocio</th><th>Vendedora</th><th>Prioridad</th><th>Estado</th></tr></thead>
                <tbody>
                <?php foreach ($reportes as $r): ?>
                    <tr class="<?= in_array($r['estado'], Reporte::ABIERTOS, true) ? '' : 'rp-cerrado' ?>">
                        <td class="rp-c-num"><?= Reporte::numero((int)$r['id']) ?></td>
                        <td class="rp-c-fecha"><?= e(date('d-m-Y', strtotime($r['creado_en']))) ?> <small><?= e(date('H:i', strtotime($r['creado_en']))) ?></small></td>
                        <td class="rp-c-tipo"><?= rp_tipo($r['tipo']) ?></td>
                        <td class="rp-c-desc"><a href="reporte.php?id=<?= (int)$r['id'] ?>"><?= e(mb_strimwidth($r['descripcion'], 0, 160, '…')) ?></a>
                            <?php if ($r['imagenes']): ?><small title="Imágenes adjuntas"><?= icono('imagen') ?><?= (int)$r['imagenes'] ?></small><?php endif; ?></td>
                        <td class="rp-c-mod"><?= e(Reporte::nombreModulo($r['modulo'])) ?></td>
                        <td class="rp-c-neg"><?= $r['negocio_id'] ? chip_negocio((int)$r['negocio_id'], $r['negocio_nombre'], false) : e($r['negocio_nombre'] ?? '—') ?></td>
                        <td class="rp-c-quien"><?= e($r['usuario_nombre']) ?></td>
                        <td class="rp-c-pri"><?= rp_prioridad((int)$r['prioridad']) ?></td>
                        <td class="rp-c-est"><?= rp_estado($r['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if ($paginas > 1): ?>
            <div class="paginacion">
                <?php if ($pagina > 1): ?><a class="btn gris sm" href="<?= e($url(['p' => $pagina - 1])) ?>">← Anteriores</a><?php endif; ?>
                <span class="texto-tenue">Página <?= $pagina ?> de <?= $paginas ?></span>
                <?php if ($pagina < $paginas): ?><a class="btn gris sm" href="<?= e($url(['p' => $pagina + 1])) ?>">Siguientes →</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
