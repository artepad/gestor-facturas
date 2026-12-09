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
if (!function_exists('n3rp_det')) {
    function n3rp_det($v) { return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ','); }
}
if (!function_exists('repo_fila_prep')) {
    /** Fila editable de la checklist de preparación (Fase 4). */
    function repo_fila_prep(array $it): string
    {
        $esKilo = ($it['unidad_medida'] ?? 'unidad') === 'kilo';
        $enviada = $it['cantidad_enviada'] ?? $it['cantidad_solicitada'];
        $clase = '';
        if ($it['preparado']) {
            $env = (float)$enviada;
            $sol = (float)$it['cantidad_solicitada'];
            $clase = $env <= 0 ? 'repo-fila-sin-disp' : ($env >= $sol ? 'repo-fila-completo' : 'repo-fila-parcial');
        }
        return '<tr data-item-id="' . (int)$it['id'] . '" class="' . $clase . '">'
            . '<td class="texto-tenue">' . e($it['codigo'] ?: '—') . '</td>'
            . '<td class="repo-col-nombre">' . e($it['nombre']) . '</td>'
            . '<td class="col-num">' . e(n3rp_det($it['cantidad_solicitada'])) . ' <span class="texto-tenue">' . e(repo_etiqueta_unidad($it['unidad_medida'] ?? 'unidad')) . '</span></td>'
            . '<td class="col-num"><span class="repo-cant-grupo">'
                . '<input type="text" inputmode="' . ($esKilo ? 'decimal' : 'numeric') . '" class="repo-cant-input repo-prep-cantidad" '
                . 'value="' . e(n3rp_det($enviada)) . '" data-base="' . e((string)$enviada) . '">'
                . '<span class="repo-cant-unidad">' . e(repo_etiqueta_unidad($it['unidad_medida'] ?? 'unidad')) . '</span>'
                . '</span></td>'
            . '<td class="repo-check-col"><input type="checkbox" class="repo-prep-check" ' . ($it['preparado'] ? 'checked' : '') . '></td>'
            . '</tr>';
    }
}
if (!function_exists('repo_fila_recepcion')) {
    /** Fila editable de la tabla de recepción (Fase 4). */
    function repo_fila_recepcion(array $it, bool $esAdmin): string
    {
        $esKilo = ($it['unidad_medida'] ?? 'unidad') === 'kilo';
        $enviada = (float)($it['cantidad_enviada'] ?? 0);
        $recibida = $it['cantidad_recibida'] ?? $it['cantidad_enviada'];
        $diff = abs((float)$recibida - $enviada) > 0.0005;
        $unidadTxt = repo_etiqueta_unidad($it['unidad_medida'] ?? 'unidad');
        $pencilEnviada = $esAdmin
            ? ' <button type="button" class="repo-corregir" data-item-id="' . (int)$it['id'] . '" data-campo="enviada" '
                . 'data-cantidad="' . e((string)$it['cantidad_enviada']) . '" data-nombre="' . e($it['nombre']) . '" title="Corrección excepcional">' . icono('lapiz') . '</button>'
            : '';
        return '<tr data-item-id="' . (int)$it['id'] . '" class="' . ($diff ? 'repo-fila-diferencia' : '') . '">'
            . '<td class="texto-tenue">' . e($it['codigo'] ?: '—') . '</td>'
            . '<td class="repo-col-nombre">' . e($it['nombre']) . '</td>'
            . '<td class="col-num">' . e(n3rp_det($it['cantidad_solicitada'])) . ' <span class="texto-tenue">' . e($unidadTxt) . '</span></td>'
            . '<td class="col-num">' . e(n3rp_det($enviada)) . ' <span class="texto-tenue">' . e($unidadTxt) . '</span>' . $pencilEnviada . '</td>'
            . '<td class="col-num"><span class="repo-cant-grupo">'
                . '<input type="text" inputmode="' . ($esKilo ? 'decimal' : 'numeric') . '" class="repo-cant-input repo-rec-cantidad" '
                . 'value="' . e(n3rp_det($recibida)) . '" data-base="' . e((string)$recibida) . '">'
                . '<span class="repo-cant-unidad">' . e($unidadTxt) . '</span>'
                . '</span></td>'
            . '</tr>';
    }
}

$volver = 'reposicion.php?' . http_build_query(
    $embebido ? ['embebido' => '1', 'tab' => $tabVolver] : ['negocio_id' => $negocioVolver, 'tab' => $tabVolver]
);

// Fase 4: estados que dan paso a una tabla EDITABLE en vez de la de solo
// lectura (ver comentario de permisos en ReposicionApiController — el
// negocio que entrega prepara/envía, el que solicita recibe).
$prepEditable = $solicitud['estado'] === 'en_preparacion' && $puedeEntrega;
$recEditable = $solicitud['estado'] === 'enviado' && $puedeSolicitante;
$resumenPrep = $prepEditable ? Reposicion::resumenPreparacion((int)$solicitud['id']) : null;
$mostrarScript = !in_array($solicitud['estado'], ['borrador', 'cancelada'], true);
?>
<?php if ($embebido): ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Solicitud #<?= (int)$solicitud['id'] ?></title>
    <?php $cssV = @filemtime(__DIR__ . '/../../../assets/estilo.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/estilo.css?v=<?= $cssV ?>">
    <?php $temaCssV = @filemtime(__DIR__ . '/../../../assets/pos-temas.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/pos-temas.css?v=<?= $temaCssV ?>">
</head>
<body data-tema="<?= e($temaPos) ?>" class="repo-embebido">
    <script>window.REPO_EMBEBIDO = true;</script>
<?php else: ?>
<?php cabecera_dashboard($usuario, 'reposicion', 'Solicitud #' . (int)$solicitud['id']); ?>
<?php endif; ?>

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
            <?php if (!empty($solicitud['observacion_recepcion'])): ?>
                <p class="texto-ayuda"><strong>Observación de recepción:</strong> <?= e($solicitud['observacion_recepcion']) ?></p>
            <?php endif; ?>
        </div>

        <!-- ================= Acciones de estado (Fase 4) ================= -->
        <?php if ($solicitud['estado'] === 'pendiente' && ($puedeEntrega || $puedeSolicitante)): ?>
            <div class="panel">
                <div class="form-acciones" style="justify-content:flex-start">
                    <?php if ($puedeEntrega): ?>
                        <button type="button" class="btn verde" id="btnIniciarPreparacion">
                            <?= icono('caja') ?> Iniciar preparación
                        </button>
                    <?php endif; ?>
                    <?php if ($puedeSolicitante): ?>
                        <button type="button" class="btn gris" id="btnAbrirCancelar" data-sugerido="">Cancelar solicitud</button>
                    <?php endif; ?>
                </div>
                <p class="campo-error" id="accionesError" hidden></p>
            </div>
        <?php endif; ?>

        <!-- ================= Productos ================= -->
        <?php if (!$items): ?>
            <div class="panel">
                <h2 class="panel-titulo">Productos</h2>
                <p class="vacio">Esta solicitud no tiene productos.</p>
            </div>

        <?php elseif ($prepEditable): ?>
            <!-- ========== Preparación (checklist editable) — Fase 4 ========== -->
            <div class="panel" id="panelPreparacion">
                <h2 class="panel-titulo">Preparar pedido</h2>
                <p class="texto-ayuda">
                    La cantidad a enviar nace igual a la solicitada. Ajústala si no tienes
                    disponibilidad completa y marca <strong>revisado (✓)</strong> en cada
                    producto antes de confirmar el envío.
                </p>
                <div class="repo-progreso">
                    <span class="repo-progreso-txt" id="prepProgresoTxt">
                        <?= (int)$resumenPrep['n_revisados'] ?> de <?= (int)$resumenPrep['n_total'] ?> revisados
                    </span>
                    <div class="repo-progreso-barra">
                        <span class="repo-progreso-relleno" id="prepProgresoRelleno"
                              style="width:<?= $resumenPrep['n_total'] ? round($resumenPrep['n_revisados'] / $resumenPrep['n_total'] * 100) : 0 ?>%"></span>
                    </div>
                </div>
                <div class="tabla-wrap">
                    <table id="tablaPreparacion">
                        <thead><tr>
                            <th>Código</th><th>Producto</th>
                            <th class="col-num">Solicitada</th>
                            <th class="col-num">A enviar</th>
                            <th class="repo-check-col">✓</th>
                        </tr></thead>
                        <tbody id="tablaPreparacionBody">
                            <?php foreach ($items as $it): ?>
                                <?= repo_fila_prep($it) ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <span class="repo-guardado" id="prepGuardado" aria-live="polite"></span>
                <div class="form-acciones">
                    <button type="button" class="btn gris" id="btnCancelarSinDisp" hidden>
                        Cancelar (sin disponibilidad)
                    </button>
                    <button type="button" class="btn verde" id="btnAbrirConfirmarEnvio"
                            <?= $resumenPrep['n_revisados'] < $resumenPrep['n_total'] ? 'disabled' : '' ?>>
                        Confirmar envío
                    </button>
                </div>
            </div>

        <?php elseif ($recEditable): ?>
            <!-- ========== Recepción (editable) — Fase 4 ========== -->
            <div class="panel" id="panelRecepcion">
                <h2 class="panel-titulo">Confirmar recepción</h2>
                <p class="texto-ayuda">
                    La cantidad recibida nace igual a la enviada. Ajústala solo si hubo diferencias.
                </p>
                <div class="tabla-wrap">
                    <table id="tablaRecepcion">
                        <thead><tr>
                            <th>Código</th><th>Producto</th>
                            <th class="col-num">Solicitada</th>
                            <th class="col-num">Enviada</th>
                            <th class="col-num">Recibida</th>
                        </tr></thead>
                        <tbody id="tablaRecepcionBody">
                            <?php foreach ($items as $it): ?>
                                <?= repo_fila_recepcion($it, $esAdmin) ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <span class="repo-guardado" id="recGuardado" aria-live="polite"></span>
                <div class="campo">
                    <label for="recObservacion">Observación de recepción (opcional)</label>
                    <textarea id="recObservacion" rows="2" maxlength="255"
                              placeholder="Ej: llegó una caja de menos"><?= e($solicitud['observacion_recepcion'] ?? '') ?></textarea>
                </div>
                <div class="form-acciones">
                    <button type="button" class="btn verde" id="btnConfirmarRecepcion">Confirmar recepción</button>
                </div>
            </div>

        <?php else: ?>
            <!-- ========== Solo lectura (pendiente / en curso visto desde el otro negocio / recibido / cancelada) ========== -->
            <div class="panel">
                <h2 class="panel-titulo">Productos</h2>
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
                            <?php
                            $unidadTxt = repo_etiqueta_unidad($it['unidad_medida'] ?? 'unidad');
                            $puedeCorregir = $esAdmin && $solicitud['estado'] === 'recibido';
                            ?>
                            <tr>
                                <td class="texto-tenue"><?= e($it['codigo'] ?: '—') ?></td>
                                <td><?= e($it['nombre']) ?></td>
                                <td class="col-num"><?= n3rp($it['cantidad_solicitada']) ?> <span class="texto-tenue"><?= e($unidadTxt) ?></span></td>
                                <td class="col-num <?= $it['cantidad_enviada'] === null ? 'texto-tenue' : '' ?>">
                                    <?= $it['cantidad_enviada'] !== null ? n3rp($it['cantidad_enviada']) . ' <span class="texto-tenue">' . e($unidadTxt) . '</span>' : '—' ?>
                                    <?php if ($puedeCorregir && $it['cantidad_enviada'] !== null): ?>
                                        <button type="button" class="repo-corregir" data-item-id="<?= (int)$it['id'] ?>" data-campo="enviada"
                                                data-cantidad="<?= e((string)$it['cantidad_enviada']) ?>" data-nombre="<?= e($it['nombre']) ?>"
                                                title="Corrección excepcional"><?= icono('lapiz') ?></button>
                                    <?php endif; ?>
                                </td>
                                <td class="col-num <?= $it['cantidad_recibida'] === null ? 'texto-tenue' : '' ?>">
                                    <?= $it['cantidad_recibida'] !== null ? n3rp($it['cantidad_recibida']) . ' <span class="texto-tenue">' . e($unidadTxt) . '</span>' : '—' ?>
                                    <?php if ($puedeCorregir && $it['cantidad_recibida'] !== null): ?>
                                        <button type="button" class="repo-corregir" data-item-id="<?= (int)$it['id'] ?>" data-campo="recibida"
                                                data-cantidad="<?= e((string)$it['cantidad_recibida']) ?>" data-nombre="<?= e($it['nombre']) ?>"
                                                title="Corrección excepcional"><?= icono('lapiz') ?></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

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

        <?php if ($mostrarScript): ?>
            <!-- ====== Confirmar envío (modal) — Fase 4 ====== -->
            <div class="modal-fondo" id="confEnvioFondo" hidden></div>
            <section class="modal-confirmar" id="confEnvioModal" hidden aria-label="Confirmar envío">
                <div class="modal-confirmar-icono"><?= icono('reposicion') ?></div>
                <h2>Confirmar envío</h2>
                <p class="modal-confirmar-ayuda" id="confEnvioResumenTxt"></p>
                <p class="modal-confirmar-aviso">
                    Una vez confirmado, ya no vas a poder modificar las cantidades a enviar desde este pedido.
                </p>
                <p class="campo-error" id="confEnvioError" hidden></p>
                <div class="modal-confirmar-btns">
                    <button type="button" class="btn gris" id="btnCancelarConfirmarEnvio">Cancelar</button>
                    <button type="button" class="btn verde" id="btnConfirmarEnvioDef">Confirmar envío</button>
                </div>
            </section>

            <!-- ====== Cancelar solicitud (modal) — Fase 4 ====== -->
            <div class="modal-fondo" id="cancelarFondo" hidden></div>
            <section class="modal-confirmar" id="cancelarModal" hidden aria-label="Cancelar solicitud">
                <div class="modal-confirmar-icono"><?= icono('basurero') ?></div>
                <h2>Cancelar solicitud</h2>
                <p class="modal-confirmar-ayuda">Esta acción no se puede deshacer. Indica el motivo:</p>
                <div class="campo">
                    <label for="cancelarMotivo">Motivo</label>
                    <textarea id="cancelarMotivo" rows="2" maxlength="255" autocomplete="off"></textarea>
                </div>
                <p class="campo-error" id="cancelarError" hidden></p>
                <div class="modal-confirmar-btns">
                    <button type="button" class="btn gris" id="btnCerrarCancelar">Volver</button>
                    <button type="button" class="btn rojo" id="btnConfirmarCancelar">Cancelar solicitud</button>
                </div>
            </section>

            <!-- ====== Corrección excepcional (modal, solo admin) — Fase 4 ====== -->
            <div class="modal-fondo" id="corregirFondo" hidden></div>
            <section class="modal-confirmar" id="corregirModal" hidden aria-label="Corrección excepcional">
                <div class="modal-confirmar-icono"><?= icono('lapiz') ?></div>
                <h2>Corrección excepcional</h2>
                <p class="modal-confirmar-ayuda" id="corregirAyudaTxt"></p>
                <div class="campo">
                    <label for="corregirCantidad">Cantidad correcta</label>
                    <input type="text" id="corregirCantidad" inputmode="decimal" autocomplete="off">
                </div>
                <div class="campo">
                    <label for="corregirMotivo">Motivo de la corrección</label>
                    <textarea id="corregirMotivo" rows="2" maxlength="255" autocomplete="off"></textarea>
                </div>
                <p class="campo-error" id="corregirError" hidden></p>
                <div class="modal-confirmar-btns">
                    <button type="button" class="btn gris" id="btnCerrarCorregir">Volver</button>
                    <button type="button" class="btn verde" id="btnConfirmarCorregir">Guardar corrección</button>
                </div>
            </section>

            <script type="application/json" id="repoDetalleDatos"><?= json_encode([
                'solicitudId' => (int)$solicitud['id'],
                'estado' => $solicitud['estado'],
                'version' => (int)($solicitud['version'] ?? 0),
                'csrfToken' => $csrfToken,
                'prepEditable' => $prepEditable,
                'recEditable' => $recEditable,
                'esAdmin' => $esAdmin,
                'resumenPrep' => $resumenPrep,
                'embebido' => $embebido,
            ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
            <script src="assets/reposicion_detalle.js"></script>
        <?php endif; ?>
        <?php if ($embebido): ?><script src="assets/reposicion_embebido.js"></script><?php endif; ?>
    </div>
    <?php if ($embebido): ?>
</body>
</html>
    <?php else: ?>
    <?php pie_dashboard(); ?>
    <?php endif; ?>
