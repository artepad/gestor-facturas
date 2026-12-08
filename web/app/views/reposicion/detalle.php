<?php
/**
 * Vista de app/Controllers/ReposicionController::detalle().
 *
 * Fase 2: vista de detalle de una solicitud, solo lectura (datos generales,
 * productos con las tres cantidades y el historial de movimientos). Las
 * acciones de cambiar de estado/preparar llegan en las fases siguientes.
 *
 * Variables: $usuario, $solicitud, $items, $eventos, $negocioVolver, $tabVolver.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

use App\Models\Reposicion;

if (!function_exists('n3rp')) {
    function n3rp($v) { return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ','); }
}
if (!function_exists('rp_badge')) {
    function rp_badge(string $estado): string
    {
        $txt = Reposicion::ETIQUETAS_ESTADO[$estado] ?? $estado;
        return '<span class="badge-reposicion b-' . e($estado) . '">' . e($txt) . '</span>';
    }
}
if (!function_exists('repo_etiqueta_unidad')) {
    function repo_etiqueta_unidad(string $u): string { return Reposicion::ETIQUETAS_UNIDAD[$u] ?? $u; }
}

$volver = 'reposicion.php?' . http_build_query(['negocio_id' => $negocioVolver, 'tab' => $tabVolver]);
?>
<?php cabecera_dashboard($usuario, 'reposicion', 'Solicitud #' . (int)$solicitud['id']); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-turquesa">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reposicion') ?></span>
                <h2>Solicitud #<?= (int)$solicitud['id'] ?></h2>
                <?= rp_badge($solicitud['estado']) ?>
            </div>
            <div class="cab-modulo-der">
                <a class="btn-pastilla btn-pastilla-gris" href="<?= e($volver) ?>">
                    <?= icono('flecha-izq') ?> Volver
                </a>
            </div>
        </div>

        <div class="panel">
            <div class="repo-flujo">
                <span class="repo-negocio"><?= e($solicitud['negocio_solicitante_nombre']) ?></span>
                <?= icono('reposicion') ?>
                <span class="repo-negocio"><?= e($solicitud['negocio_entrega_nombre']) ?></span>
            </div>
            <div class="repo-dato-grid">
                <div>
                    <span class="repo-dato-label">Solicitado por</span>
                    <span class="repo-dato-valor"><?= e($solicitud['usuario_solicitante_nombre'] ?: '—') ?></span>
                </div>
                <div>
                    <span class="repo-dato-label">Creada</span>
                    <span class="repo-dato-valor"><?= e(date('d-m-Y H:i', strtotime($solicitud['creado_en']))) ?></span>
                </div>
                <div>
                    <span class="repo-dato-label">Última actividad</span>
                    <span class="repo-dato-valor">
                        <?= $solicitud['actualizado_en'] ? e(date('d-m-Y H:i', strtotime($solicitud['actualizado_en']))) : '—' ?>
                    </span>
                </div>
                <div>
                    <span class="repo-dato-label">Productos distintos</span>
                    <span class="repo-dato-valor"><?= (int)$solicitud['n_productos'] ?></span>
                </div>
            </div>
            <?php if ($solicitud['observacion_general']): ?>
                <p class="texto-ayuda"><strong>Observación:</strong> <?= e($solicitud['observacion_general']) ?></p>
            <?php endif; ?>
        </div>

        <!-- ================= Productos ================= -->
        <div class="panel">
            <h2 class="panel-titulo">Productos</h2>
            <?php if (!$items): ?>
                <p class="vacio">Esta solicitud no tiene productos.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr>
                            <th>Código</th><th>Producto</th>
                            <th class="col-num">Solicitada</th>
                            <th class="col-num">Enviada</th>
                            <th class="col-num">Recibida</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($items as $it): ?>
                            <?php $unidadTxt = repo_etiqueta_unidad($it['unidad_medida'] ?? 'unidad'); ?>
                            <tr>
                                <td class="texto-tenue"><?= e($it['codigo'] ?: '—') ?></td>
                                <td><?= e($it['nombre']) ?></td>
                                <td class="col-num"><?= n3rp($it['cantidad_solicitada']) ?> <span class="texto-tenue"><?= e($unidadTxt) ?></span></td>
                                <td class="col-num <?= $it['cantidad_enviada'] === null ? 'texto-tenue' : '' ?>">
                                    <?= $it['cantidad_enviada'] !== null ? n3rp($it['cantidad_enviada']) . ' <span class="texto-tenue">' . e($unidadTxt) . '</span>' : '—' ?>
                                </td>
                                <td class="col-num <?= $it['cantidad_recibida'] === null ? 'texto-tenue' : '' ?>">
                                    <?= $it['cantidad_recibida'] !== null ? n3rp($it['cantidad_recibida']) . ' <span class="texto-tenue">' . e($unidadTxt) . '</span>' : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- ================= Historial de movimientos ================= -->
        <div class="panel">
            <h2 class="panel-titulo">Historial</h2>
            <?php if (!$eventos): ?>
                <p class="vacio">Todavía no hay movimientos registrados.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr>
                            <th>Cuándo</th><th>Cambio</th><th class="col-ocultar-movil">Negocio</th>
                            <th class="col-ocultar-movil">Usuario</th><th>Nota</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($eventos as $ev): ?>
                            <tr>
                                <td class="texto-tenue nowrap"><?= e(date('d-m-Y H:i', strtotime($ev['creado_en']))) ?></td>
                                <td>
                                    <?= $ev['estado_anterior'] ? rp_badge($ev['estado_anterior']) : '<span class="texto-tenue">—</span>' ?>
                                    →
                                    <?= rp_badge($ev['estado_nuevo']) ?>
                                    <?php if ($ev['es_correccion']): ?>
                                        <span class="badge-reposicion b-cancelada">Corrección</span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-ocultar-movil texto-tenue"><?= e($ev['negocio_nombre'] ?: '—') ?></td>
                                <td class="col-ocultar-movil texto-tenue"><?= e($ev['usuario_nombre'] ?: '—') ?></td>
                                <td class="texto-tenue"><?= e($ev['nota'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php pie_dashboard(); ?>
