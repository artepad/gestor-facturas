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
if (!function_exists('repo_etiqueta_unidad')) {
    /** Mismo texto que Reposicion::ETIQUETAS_UNIDAD (duplicado a propósito: PHP y JS no comparten código). */
    function repo_etiqueta_unidad(string $u): string
    {
        return Reposicion::ETIQUETAS_UNIDAD[$u] ?? $u;
    }
}
if (!function_exists('repo_resumen_texto')) {
    /** "3 producto(s) distinto(s) · 5 unidad(es) · 2,5 kg". Omite las unidades en 0. */
    function repo_resumen_texto(array $resumen): string
    {
        $partes = [(int)($resumen['n_productos'] ?? 0) . ' producto(s) distinto(s)'];
        foreach (($resumen['por_unidad'] ?? []) as $unidad => $total) {
            if ((float)$total <= 0) continue;
            $partes[] = n3rp($total) . ' ' . repo_etiqueta_unidad($unidad);
        }
        return implode(' · ', $partes);
    }
}
if (!function_exists('repo_fila_item')) {
    /**
     * Una fila de la tabla de "Pedido actual". Mismo markup que arma
     * reposicion.js al agregar un producto por AJAX (función filaItemHtml),
     * para que una fila ya renderizada por PHP y una agregada en vivo se
     * vean idénticas — si se toca una, hay que tocar la otra.
     */
    function repo_fila_item(array $it): string
    {
        $esKilo = $it['unidad_medida'] === 'kilo';
        return '<tr data-item-id="' . (int)$it['id'] . '" data-producto-id="' . (int)$it['producto_id'] . '" '
                . 'data-unidad="' . e($it['unidad_medida']) . '">'
            . '<td class="texto-tenue">' . e($it['codigo'] ?: '—') . '</td>'
            . '<td class="repo-col-nombre">' . e($it['nombre']) . '</td>'
            . '<td class="col-num"><span class="repo-cant-grupo">'
                . '<input type="text" inputmode="' . ($esKilo ? 'decimal' : 'numeric') . '" class="repo-cant-input" '
                . 'value="' . e(n3rp($it['cantidad_solicitada'])) . '" data-base="' . e((string)$it['cantidad_solicitada']) . '">'
                . '<span class="repo-cant-unidad">' . e(repo_etiqueta_unidad($it['unidad_medida'])) . '</span>'
                . '</span></td>'
            . '<td class="col-ocultar-movil texto-tenue">' . e($it['usuario_nombre'] ?: '—') . '</td>'
            . '<td><button type="button" class="btn-icono peligro repo-btn-eliminar" title="Quitar producto" aria-label="Quitar producto">'
                . icono('basurero') . '</button></td>'
            . '</tr>';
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

/** Arma la URL de una pestaña/filtro conservando negocio_id (y opcionalmente los filtros ya puestos).
 *  Embebido (Fase 5): el negocio_id nunca se manda -- el servidor lo deriva
 *  siempre de la caja abierta (ver ReposicionController::index()) -- y se
 *  preserva &embebido=1 para que el enlace se siga abriendo sin el layout
 *  de administración. */
$urlTab = function (string $t) use ($negocioId, $embebido) {
    $q = $embebido ? ['tab' => $t, 'embebido' => '1'] : ['negocio_id' => $negocioId, 'tab' => $t];
    return 'reposicion.php?' . http_build_query($q);
};
?>
<?php if ($embebido): ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Solicitar productos</title>
    <?php $cssV = @filemtime(__DIR__ . '/../../../assets/estilo.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/estilo.css?v=<?= $cssV ?>">
    <?php $temaCssV = @filemtime(__DIR__ . '/../../../assets/pos-temas.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/pos-temas.css?v=<?= $temaCssV ?>">
</head>
<body data-tema="<?= e($temaPos) ?>" class="repo-embebido">
    <script>window.REPO_EMBEBIDO = true;</script>
<?php else: ?>
<?php cabecera_dashboard($usuario, 'reposicion', 'Solicitar productos'); ?>
<?php if ($negocioId): ?>
<script>
  // Fase 6A: acá SÍ hay un negocio concreto elegido (a diferencia del resto
  // del panel, que agrega todos los visibles) -- se aplica antes de que el
  // motor de sondeo arranque (ver assets/reposicion_notificaciones.js).
  if (window.REPO_NOTIF) window.REPO_NOTIF.negocioId = <?= (int)$negocioId ?>;
</script>
<?php endif; ?>
<?php endif; ?>

    <div class="contenido">
        <?php if (!$embebido): ?>
        <div class="cab-modulo modulo-turquesa">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reposicion') ?></span>
                <h2>Solicitar productos</h2>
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
        <?php endif; ?>

        <?php if (!$negocioId): ?>
            <div class="panel"><p class="vacio">No tienes ningún negocio asignado todavía.</p></div>
        <?php else: ?>

        <?php if (!$embebido): ?>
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

        <!-- ================= Pestañas =================
             Embebido: las pestañas ya las da el modal del POS (ver
             app/views/pos/index.php) -- no se duplican acá. -->
        <nav class="repo-tabs">
            <?php foreach ($TABS_TIT as $t => $titulo): ?>
                <a class="repo-tab <?= $tab === $t ? 'activo' : '' ?>" href="<?= e($urlTab($t)) ?>">
                    <?= e($titulo) ?>
                    <?php if ($t === 'recibidas' || $t === 'realizadas'): ?>
                        <span class="repo-tab-contador" data-contador="<?= e($t) ?>"
                              <?= ($contadorAccion[$t] ?? 0) > 0 ? '' : 'hidden' ?>><?= (int)($contadorAccion[$t] ?? 0) ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if ($tab === 'actual'): ?>
            <!-- ================= Pedido actual (borrador compartido) ================= -->
            <?php if (!$negocioEntrega): ?>
                <div class="panel">
                    <p class="vacio">No hay otro negocio activo para recibir este pedido.</p>
                </div>
            <?php else: ?>
                <div class="panel aviso-compartido">
                    <p>
                        Este pedido es un <strong>borrador compartido</strong>: cualquier usuario de
                        <?= e($negocioActual['nombre'] ?? '') ?> puede seguir agregándole productos durante
                        el día. Mientras no lo envíes, <strong><?= e($negocioEntrega['nombre']) ?></strong> no lo ve.
                    </p>
                </div>
                <div class="panel repo-armar">
                    <div class="repo-armar-cab">
                        <div class="repo-flujo">
                            <span class="repo-negocio"><?= e($negocioActual['nombre'] ?? '') ?></span>
                            <?= icono('reposicion') ?>
                            <span class="repo-negocio"><?= e($negocioEntrega['nombre']) ?></span>
                        </div>
                        <span class="repo-guardado" id="repoGuardado" aria-live="polite"></span>
                    </div>

                    <div class="repo-buscador-fila">
                        <div class="repo-buscador" id="repoBuscador">
                            <input type="text" id="repoBuscarQ" autocomplete="off"
                                   placeholder="Escanea o escribe el código o nombre del producto" autofocus>
                            <div class="repo-buscador-lista" id="repoBuscarLista" hidden></div>
                        </div>
                        <button type="button" class="btn gris repo-btn-sin-codigo" id="btnAgregarSinCodigo">
                            <?= icono('sin-codigo') ?> Agregar sin código
                        </button>
                    </div>

                    <p class="vacio" id="repoVacio" <?= $borradorItems ? 'hidden' : '' ?>>
                        Todavía no tiene productos agregados. Escanea o busca el primero arriba.
                    </p>
                    <div class="tabla-wrap" id="repoTablaWrap" <?= $borradorItems ? '' : 'hidden' ?>>
                        <table id="repoTabla">
                            <thead><tr>
                                <th>Código</th><th>Producto</th><th class="col-num">Cantidad</th>
                                <th class="col-ocultar-movil">Agregado por</th><th></th>
                            </tr></thead>
                            <tbody id="repoTablaBody">
                                <?php foreach ($borradorItems as $it): ?>
                                    <?= repo_fila_item($it) ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="repo-totales" id="repoTotales"><?= e(repo_resumen_texto($resumenBorrador)) ?></div>

                    <div class="campo">
                        <label>Observación general (opcional)</label>
                        <textarea id="repoObservacion" rows="2" maxlength="255"
                                  placeholder="Ej: enviar solo si hay stock suficiente"
                                  <?= $borrador ? '' : 'disabled title="Agrega un producto primero"' ?>
                        ><?= e($borrador['observacion_general'] ?? '') ?></textarea>
                    </div>

                    <div class="form-acciones">
                        <button type="button" class="btn verde" id="btnEnviarSolicitud"
                                <?= $resumenBorrador['n_productos'] ? '' : 'disabled' ?>>
                            Enviar solicitud
                        </button>
                    </div>
                </div>

                <!-- ====== Confirmar envío (modal) ====== -->
                <div class="modal-fondo" id="enviarFondo" hidden></div>
                <section class="modal-confirmar" id="enviarModal" hidden aria-label="Enviar solicitud">
                    <div class="modal-confirmar-icono"><?= icono('reposicion') ?></div>
                    <h2>Enviar solicitud</h2>
                    <p class="modal-confirmar-ayuda">
                        Se enviará a <strong><?= e($negocioEntrega['nombre']) ?></strong> con
                        <strong id="enviarResumenTxt"></strong>.
                    </p>
                    <p class="modal-confirmar-aviso">
                        Una vez enviada, ya no vas a poder modificar los productos ni las cantidades desde este pedido.
                    </p>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCancelarEnvio">Cancelar</button>
                        <button type="button" class="btn verde" id="btnConfirmarEnvio">Enviar solicitud</button>
                    </div>
                </section>

                <!-- ====== Agregar sin código (modal) ====== -->
                <div class="modal-fondo" id="sinCodigoFondo" hidden></div>
                <section class="modal-confirmar" id="sinCodigoModal" hidden aria-label="Agregar sin código">
                    <div class="modal-confirmar-icono"><?= icono('sin-codigo') ?></div>
                    <h2>Agregar sin código</h2>
                    <p class="modal-confirmar-ayuda">
                        Para productos que no tienen código de barras (frutas, verduras, cecinas, quesos u otros).
                        No se crea nada en el catálogo general: queda solo dentro de este pedido.
                    </p>
                    <div class="campo">
                        <label for="scNombre">Nombre del producto</label>
                        <input type="text" id="scNombre" maxlength="200" autocomplete="off">
                    </div>
                    <div class="campo-fila">
                        <div class="campo">
                            <label for="scCantidad">Cantidad</label>
                            <input type="text" id="scCantidad" inputmode="numeric" autocomplete="off">
                        </div>
                        <div class="campo">
                            <label for="scUnidad">Unidad de medida</label>
                            <select id="scUnidad">
                                <option value="unidad">Unidades</option>
                                <option value="kilo">Kilogramos</option>
                                <option value="caja">Cajas</option>
                                <option value="paquete">Paquetes</option>
                            </select>
                        </div>
                    </div>
                    <p class="campo-error" id="scError" hidden></p>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCancelarSinCodigo">Cancelar</button>
                        <button type="button" class="btn verde" id="btnConfirmarSinCodigo">Agregar al pedido</button>
                    </div>
                </section>

                <script type="application/json" id="repoDatos"><?= json_encode([
                    'negocioId' => $negocioId,
                    'negocioEntregaId' => (int)$negocioEntrega['id'],
                    'negocioEntregaNombre' => $negocioEntrega['nombre'],
                    'solicitudId' => (int)($borrador['id'] ?? 0),
                    'version' => (int)($borrador['version'] ?? 0),
                    'csrfToken' => $csrfToken,
                    'nProductos' => (int)$resumenBorrador['n_productos'],
                    'etiquetasUnidad' => Reposicion::ETIQUETAS_UNIDAD,
                    'embebido' => $embebido,
                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
                <script src="assets/reposicion.js"></script>
                <?php if ($embebido): ?><script src="assets/reposicion_embebido.js"></script><?php endif; ?>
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
                    <?php if ($embebido): ?>
                        <input type="hidden" name="embebido" value="1">
                    <?php else: ?>
                        <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                    <?php endif; ?>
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
                            <tbody id="repoListaBody">
                            <?php foreach ($lista as $s): ?>
                                <tr data-solicitud-id="<?= (int)$s['id'] ?>">
                                    <td class="texto-tenue">#<?= (int)$s['id'] ?></td>
                                    <td><?= e($s['negocio_solicitante_nombre']) ?></td>
                                    <td><?= e($s['negocio_entrega_nombre']) ?></td>
                                    <td class="col-ocultar-movil texto-tenue"><?= e($s['usuario_solicitante_nombre'] ?: '—') ?></td>
                                    <td class="col-ocultar-movil texto-tenue nowrap"><?= e(date('d-m-Y H:i', strtotime($s['creado_en']))) ?></td>
                                    <td class="col-num"><?= (int)$s['n_productos'] ?></td>
                                    <td><?= rp_badge($s['estado']) ?></td>
                                    <td>
                                        <a class="btn sm gris"
                                           href="reposicion_solicitud.php?id=<?= (int)$s['id'] ?>&<?= $embebido ? 'embebido=1' : 'negocio_id=' . $negocioId ?>&tab=<?= e($tab) ?>">Ver</a>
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
                    $urlPagina = fn(int $n) => 'reposicion.php?' . http_build_query(
                        ($embebido ? ['embebido' => '1'] : ['negocio_id' => $negocioId]) + $pBase + ['p' => $n]
                    );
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
            <script type="application/json" id="repoListaDatos"><?= json_encode([
                'tab' => $tab,
                'negocioId' => $negocioId,
                'negocioFiltro' => $negocioFiltro,
                'estado' => $estado,
                'desde' => $desde,
                'hasta' => $hasta,
                'buscar' => $buscar,
                'pagina' => $pagina,
                'embebido' => $embebido,
                'etiquetasEstado' => Reposicion::ETIQUETAS_ESTADO,
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
            <script src="assets/reposicion_lista.js"></script>
            <?php if ($embebido): ?><script src="assets/reposicion_embebido.js"></script><?php endif; ?>
        <?php endif; ?>

        <?php endif; ?>
    </div>
    <?php if ($embebido): ?>
</body>
</html>
    <?php else: ?>
    <?php pie_dashboard(); ?>
    <?php endif; ?>
