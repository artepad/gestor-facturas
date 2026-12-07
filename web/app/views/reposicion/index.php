<?php
/**
 * Vista de app/Controllers/ReposicionController::index().
 *
 * Fase 2: módulo independiente de Reposición de productos — solo
 * estructura visual y de consulta (4 pestañas, contadores, buscador,
 * filtros, listado paginado). Nada de esto escribe en la base de datos:
 * la creación de pedidos, el guardado del borrador y los cambios de
 * estado llegan en las fases siguientes.
 *
 * Variables disponibles: $usuario, $negocios, $negocioId, $tab,
 * $contadores, $borrador, $borradorItems, $buscar, $estado, $desde,
 * $hasta, $negocioFiltro, $lista, $total, $paginas, $pagina.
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

$negocioActual = null;
foreach ($negocios as $n) { if ((int)$n['id'] === $negocioId) { $negocioActual = $n; break; } }

$TABS_TIT = [
    'actual'     => 'Pedido actual',
    'recibidas'  => 'Solicitudes recibidas',
    'realizadas' => 'Solicitudes realizadas',
    'todas'      => 'Todas las solicitudes',
];

/** Arma la URL de una pestaña/filtro conservando negocio_id (y opcionalmente los filtros ya puestos). */
$urlTab = function (string $t) use ($negocioId) {
    return 'reposicion.php?' . http_build_query(['negocio_id' => $negocioId, 'tab' => $t]);
};
?>
<?php cabecera_dashboard($usuario, 'reposicion', 'Reposición de productos'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-turquesa">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reposicion') ?></span>
                <h2>Reposición de productos</h2>
            </div>
            <div class="cab-modulo-der">
                <?php if (count($negocios) > 1): ?>
                    <form method="get" class="selector-negocio-cab">
                        <input type="hidden" name="tab" value="<?= e($tab) ?>">
                        <label for="selectNegocioReposicion">Negocio:</label>
                        <select name="negocio_id" id="selectNegocioReposicion" onchange="this.form.submit()">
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
            </div>
        </div>

        <?php if (!$negocioId): ?>
            <div class="panel"><p class="vacio">No tienes ningún negocio asignado todavía.</p></div>
        <?php else: ?>

        <!-- ================= Contadores por estado ================= -->
        <div class="ingresos-stats stats-compactas repo-contadores">
            <a class="stat-card rp-pendiente" href="<?= e($urlTab('todas')) ?>&estado=pendiente">
                <span class="stat-label">Pendientes</span>
                <span class="stat-valor"><?= (int)$contadores['pendiente'] ?></span>
            </a>
            <a class="stat-card rp-en_preparacion" href="<?= e($urlTab('todas')) ?>&estado=en_preparacion">
                <span class="stat-label">En preparación</span>
                <span class="stat-valor"><?= (int)$contadores['en_preparacion'] ?></span>
            </a>
            <a class="stat-card rp-enviado" href="<?= e($urlTab('todas')) ?>&estado=enviado">
                <span class="stat-label">Enviadas</span>
                <span class="stat-valor"><?= (int)$contadores['enviado'] ?></span>
            </a>
            <a class="stat-card rp-recibido" href="<?= e($urlTab('todas')) ?>&estado=recibido">
                <span class="stat-label">Recibidas</span>
                <span class="stat-valor"><?= (int)$contadores['recibido'] ?></span>
            </a>
        </div>

        <!-- ================= Pestañas ================= -->
        <nav class="repo-tabs">
            <?php foreach ($TABS_TIT as $t => $titulo): ?>
                <a class="repo-tab <?= $tab === $t ? 'activo' : '' ?>" href="<?= e($urlTab($t)) ?>"><?= e($titulo) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($tab === 'actual'): ?>
            <!-- ================= Pedido actual (borrador) ================= -->
            <?php if (!$borrador): ?>
                <div class="panel">
                    <p class="vacio">
                        No hay un pedido en borrador para <strong><?= e($negocioActual['nombre'] ?? '') ?></strong>.
                        La creación de un pedido nuevo se habilita en la Fase 3.
                    </p>
                </div>
            <?php else: ?>
                <div class="panel aviso-compartido">
                    <p>
                        Este pedido todavía es un <strong>borrador</strong>: solo lo ve
                        <?= e($negocioActual['nombre'] ?? '') ?>, no se ha enviado a
                        <strong><?= e($borrador['negocio_entrega_nombre']) ?></strong> todavía.
                        Agregar o editar productos aquí se habilita en la Fase 3.
                    </p>
                </div>
                <div class="panel">
                    <h2 class="panel-titulo">
                        Solicitud #<?= (int)$borrador['id'] ?>
                        <?= rp_badge($borrador['estado']) ?>
                    </h2>
                    <div class="repo-flujo">
                        <span class="repo-negocio"><?= e($borrador['negocio_solicitante_nombre']) ?></span>
                        <?= icono('reposicion') ?>
                        <span class="repo-negocio"><?= e($borrador['negocio_entrega_nombre']) ?></span>
                    </div>
                    <?php if (!$borradorItems): ?>
                        <p class="vacio">Todavía no tiene productos agregados.</p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                            <table>
                                <thead><tr><th>Código</th><th>Producto</th><th class="col-num">Cantidad</th></tr></thead>
                                <tbody>
                                <?php foreach ($borradorItems as $it): ?>
                                    <tr>
                                        <td class="texto-tenue"><?= e($it['codigo'] ?: '—') ?></td>
                                        <td><?= e($it['nombre']) ?></td>
                                        <td class="col-num"><?= n3rp($it['cantidad_solicitada']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                    <?php if ($borrador['observacion_general']): ?>
                        <p class="texto-ayuda"><strong>Observación:</strong> <?= e($borrador['observacion_general']) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

        <?php else: ?>
            <!-- ================= Buscador + filtros (Recibidas/Realizadas/Todas) ================= -->
            <?php $filtrosActivos = ($buscar !== '' || $estado !== '' || $desde !== '' || $hasta !== '' || $negocioFiltro > 0); ?>
            <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltrosReposicion">
                <button type="button" class="panel-filtros-cab" id="btnToggleFiltrosReposicion"
                        aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                    <h2>Buscar y filtrar</h2>
                    <span class="chevron"><?= icono('chevron') ?></span>
                </button>
                <form method="get" class="filtros">
                    <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <div class="campo" style="flex:1 1 220px">
                        <label>Folio o producto</label>
                        <input type="text" name="buscar" value="<?= e($buscar) ?>" autocomplete="off"
                               placeholder="N° de solicitud o nombre del producto" style="width:100%">
                    </div>
                    <div class="campo">
                        <label>Estado</label>
                        <select name="estado">
                            <option value="">Todos</option>
                            <?php foreach (Reposicion::ETIQUETAS_ESTADO as $cod => $txt): ?>
                                <?php if ($cod === 'borrador') continue; ?>
                                <option value="<?= e($cod) ?>" <?= $estado === $cod ? 'selected' : '' ?>><?= e($txt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Desde</label>
                        <input type="date" name="desde" value="<?= e($desde) ?>">
                    </div>
                    <div class="campo">
                        <label>Hasta</label>
                        <input type="date" name="hasta" value="<?= e($hasta) ?>">
                    </div>
                    <?php if ($tab === 'todas' && count($negocios) > 0): ?>
                        <div class="campo">
                            <label>Negocio</label>
                            <select name="negocio_filtro">
                                <option value="0">Cualquiera</option>
                                <?php
                                // "Todas las solicitudes" es universal: lista los dos negocios
                                // del par, no solo los que el usuario tiene asignados.
                                $negTodos = \App\Core\Database::todos('SELECT id, nombre FROM negocios ORDER BY nombre');
                                foreach ($negTodos as $n): ?>
                                    <option value="<?= (int)$n['id'] ?>" <?= $negocioFiltro === (int)$n['id'] ? 'selected' : '' ?>>
                                        <?= e($n['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="filtros-botones">
                        <button class="btn" type="submit">Filtrar</button>
                        <a class="btn gris" href="<?= e($urlTab($tab)) ?>">Limpiar</a>
                    </div>
                </form>
            </div>
            <script>
              (function () {
                var panel = document.getElementById('panelFiltrosReposicion');
                var btn = document.getElementById('btnToggleFiltrosReposicion');
                if (!panel || !btn) return;
                btn.addEventListener('click', function () {
                  var abierto = !panel.classList.contains('colapsado');
                  panel.classList.toggle('colapsado', abierto);
                  btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
                });
              })();
            </script>

            <!-- ================= Listado ================= -->
            <div class="resumen">
                <?= $total ?> solicitud(es)<?= $paginas > 1 ? " · página $pagina de $paginas" : '' ?>
            </div>
            <div class="panel">
                <?php if (!$lista): ?>
                    <p class="vacio">No hay solicitudes que coincidan.</p>
                <?php else: ?>
                    <div class="tabla-wrap">
                        <table>
                            <thead><tr>
                                <th>Folio</th><th>Solicitante</th><th>Entrega</th>
                                <th class="col-ocultar-movil">Usuario</th>
                                <th class="col-ocultar-movil">Fecha</th>
                                <th class="col-num">Productos</th><th>Estado</th><th></th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($lista as $s): ?>
                                <tr>
                                    <td class="texto-tenue">#<?= (int)$s['id'] ?></td>
                                    <td><?= e($s['negocio_solicitante_nombre']) ?></td>
                                    <td><?= e($s['negocio_entrega_nombre']) ?></td>
                                    <td class="col-ocultar-movil texto-tenue"><?= e($s['usuario_solicitante_nombre'] ?: '—') ?></td>
                                    <td class="col-ocultar-movil texto-tenue nowrap"><?= e(date('d-m-Y H:i', strtotime($s['creado_en']))) ?></td>
                                    <td class="col-num"><?= (int)$s['n_productos'] ?></td>
                                    <td><?= rp_badge($s['estado']) ?></td>
                                    <td>
                                        <a class="btn sm gris"
                                           href="reposicion_solicitud.php?id=<?= (int)$s['id'] ?>&negocio_id=<?= $negocioId ?>&tab=<?= e($tab) ?>">Ver</a>
                                    </td>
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
                    $urlPagina = fn(int $n) => 'reposicion.php?' . http_build_query(['negocio_id' => $negocioId] + $pBase + ['p' => $n]);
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
        <?php endif; ?>

        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
