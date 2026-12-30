<?php
/**
 * Vista de app/Controllers/ConfiguracionController::auditoria().
 * Dos pestañas (ver $tab, 2026-12-20):
 *  - "actividad": visor genérico de solo lectura sobre la tabla `auditoria`
 *    (todos los módulos que ya registran acciones ahí) -- no reemplaza el
 *    historial propio de Productos (historial_productos.php).
 *    Variables: $usuario, $filtros, $pagina, $porPag, $total, $paginas,
 *    $filas, $modulos, $autores, $negocios, $tab, $pendientesCount.
 *  - "pendientes": gestión de ventas_revision -- ver web/CLAUDE.md
 *    "Protección de las ventas pendientes". Dos tipos de fila: "bloqueada"
 *    (cobrada pero sin registrar: reintentar, regularizar o descartar) y "diferencia"
 *    (registrada, con un precio/promoción/producto que cambió: revisar).
 *    Variables: $usuario, $tab, $pendientesCount, $filtrosVr, $paginaVr,
 *    $porPagVr, $totalVr, $paginasVr, $filasVr, $negociosVr, $detalleVr,
 *    $descartarVr, $errorDescarte, $reintentarVr, $regularizarVr,
 *    $regularizarInfo (VentaFueraCierre::preparar(), o null).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

/** Clasifica una acción por su prefijo (creación/modificación/eliminación) para
 *  un color sutil, y arma una etiqueta legible a partir del nombre crudo --
 *  no hay una lista fija por módulo: nuevas acciones futuras ya caen en
 *  "neutra" sin romper nada. */
function clasificar_accion(string $accion): array
{
    $eliminacion   = ['eliminar_', 'desactivar_', 'cancelar_', 'descartar_', 'quitar_'];
    $creacion      = ['crear_', 'agregar_', 'activar_', 'abrir_', 'iniciar_', 'asignar_', 'generar_'];
    $modificacion  = ['editar_', 'actualizar_', 'renombrar_', 'cambiar_', 'modificar_', 'corregir_', 'ajustar_', 'reemplazar_', 'confirmar_'];

    $clase = 'b-gris';
    foreach ($eliminacion as $p) { if (str_starts_with($accion, $p)) { $clase = 'b-eliminada'; break 1; } }
    if ($clase === 'b-gris') foreach ($creacion as $p) { if (str_starts_with($accion, $p)) { $clase = 'b-activa'; break; } }
    if ($clase === 'b-gris') foreach ($modificacion as $p) { if (str_starts_with($accion, $p)) { $clase = 'b-naranjo'; break; } }

    $etiqueta = ucfirst(str_replace('_', ' ', $accion));
    $etiqueta = preg_replace('/\bia\b/i', 'IA', $etiqueta);

    return [$etiqueta, $clase];
}

/** Nunca mostrar algo que parezca una clave/token, aunque nada debería llegar así (defensa de más). */
function redactar_sensible(string $texto): string
{
    return preg_replace('/sk-[A-Za-z0-9_-]{8,}/', '[oculto]', $texto);
}

/** ¿El detalle es un diff de "cambios_json()" (campo => [antes, despues])? */
function es_diff_cambios($detalle): ?array
{
    if (!$detalle) return null;
    $d = json_decode($detalle, true);
    if (!is_array($d) || !$d) return null;
    foreach ($d as $c) {
        if (!is_array($c) || !array_key_exists('antes', $c) || !array_key_exists('despues', $c)) return null;
    }
    return $d;
}

function valor_diff($v): string
{
    if ($v === null || $v === '') return '—';
    if (is_bool($v)) return $v ? 'Sí' : 'No';
    return redactar_sensible((string)$v);
}

/** Arma la URL de la página N conservando los filtros. */
function url_pagina_auditoria(int $n): string
{
    $p = $_GET; $p['p'] = $n;
    return 'configuracion_auditoria.php?' . http_build_query($p);
}

if ($tab === 'actividad') {
    $q = $filtros['q']; $modulo = $filtros['modulo']; $usuId = $filtros['usuario'];
    $negocio = $filtros['negocio']; $desde = $filtros['desde']; $hasta = $filtros['hasta'];
    $filtrosActivos = $q !== '' || $modulo !== '' || $usuId !== 0 || $negocio !== '' || $desde !== '' || $hasta !== '';
}

/** Motivos sugeridos para descartar una venta pendiente (ver "Descartar"). */
$vrMotivos = ['Ya se registró a mano', 'Venta duplicada', 'Venta de prueba', 'Instalación anterior', 'Error de registro', 'Otro'];

/** Lee el payload JSON de una fila de ventas_revision (nunca recalcula precios). */
function payload_vr(array $f): array
{
    $d = json_decode((string)($f['payload'] ?? ''), true);
    return is_array($d) ? $d : [];
}

/** Etiqueta y color del estado de una fila. */
function estado_vr(array $f): array
{
    return match ($f['estado']) {
        'registrada' => [!empty($f['regularizada_en']) ? 'Fuera de cierre' : 'Registrada', 'b-activa'],
        'revisada'   => ['Revisada', 'b-activa'],
        'descartada' => ['Descartada', 'b-gris'],
        default      => $f['tipo'] === 'diferencia' ? ['Registrada con diferencias', 'b-naranjo'] : ['Sin registrar', 'b-eliminada'],
    };
}

function monto_total_vr(array $p): float
{
    if (!empty($p['pagos']) && is_array($p['pagos'])) {
        $s = 0.0;
        foreach ($p['pagos'] as $pg) { $s += (float)($pg['monto'] ?? 0); }
        return $s;
    }
    if (!empty($p['items']) && is_array($p['items'])) {
        $s = 0.0;
        foreach ($p['items'] as $it) { $s += (float)($it['cantidad'] ?? 0) * (float)($it['precio_unitario'] ?? 0); }
        return $s;
    }
    return 0.0;
}
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Auditoría · Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('historial') ?></span>
                <h2>Auditoría</h2>
            </div>
            <a class="btn gris" href="configuracion.php">Volver</a>
        </div>

        <div class="aud-tabs">
            <a href="configuracion_auditoria.php" class="aud-tab<?= $tab === 'actividad' ? ' activa' : '' ?>">Registro de actividad</a>
            <a href="configuracion_auditoria.php?tab=pendientes" class="aud-tab<?= $tab === 'pendientes' ? ' activa' : '' ?>">
                Ventas por revisar
                <?php if ($pendientesCount > 0): ?><span class="badge-contador"><?= $pendientesCount ?></span><?php endif; ?>
            </a>
        </div>
        <?php if ($tab === 'actividad'): ?>
        <p class="saludo-sub">Historial de acciones sensibles de todo el sistema, de solo lectura.</p>

        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form method="get" class="filtros">
                <div class="campo" style="flex:1 1 200px">
                    <label>Buscar</label>
                    <input type="text" name="q" value="<?= h($q) ?>" autocomplete="off"
                           placeholder="Descripción, detalle o persona" style="width:100%">
                </div>
                <div class="campo">
                    <label>Módulo</label>
                    <select name="modulo">
                        <option value="">Todos</option>
                        <?php foreach ($modulos as $m): ?>
                            <option value="<?= h($m) ?>" <?= $modulo === $m ? 'selected' : '' ?>><?= h(ucfirst($m)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Persona</label>
                    <select name="usuario">
                        <option value="0">Todas</option>
                        <?php foreach ($autores as $a): ?>
                            <option value="<?= (int)$a['usuario_id'] ?>" <?= $usuId === (int)$a['usuario_id'] ? 'selected' : '' ?>>
                                <?= h($a['usuario_nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio">
                        <option value="">Todos</option>
                        <option value="global" <?= $negocio === 'global' ? 'selected' : '' ?>>Global</option>
                        <option value="sin_especificar" <?= $negocio === 'sin_especificar' ? 'selected' : '' ?>>Sin especificar</option>
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $negocio === (string)$n['id'] ? 'selected' : '' ?>>
                                <?= h($n['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Desde</label>
                    <input type="date" name="desde" value="<?= h($desde) ?>">
                </div>
                <div class="campo">
                    <label>Hasta</label>
                    <input type="date" name="hasta" value="<?= h($hasta) ?>">
                </div>
                <div class="campo">
                    <label>&nbsp;</label>
                    <button class="btn" type="submit">Filtrar</button>
                </div>
                <?php if ($filtrosActivos): ?>
                <div class="campo">
                    <label>&nbsp;</label>
                    <a class="btn gris" href="configuracion_auditoria.php">Limpiar</a>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="panel">
            <h2 class="panel-titulo">
                <?= number_format($total, 0, ',', '.') ?> registro<?= $total === 1 ? '' : 's' ?>
                <?php if ($paginas > 1): ?><span class="texto-tenue">· página <?= $pagina ?> de <?= $paginas ?></span><?php endif; ?>
            </h2>

            <?php if (!$filas): ?>
                <p class="vacio">
                    <?= $total === 0 && !$filtrosActivos ? 'Todavía no hay registros de auditoría.' : 'No hay registros que coincidan con el filtro.' ?>
                </p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Cuándo</th><th>Quién</th><th>Negocio</th><th>Módulo</th><th>Acción</th><th class="col-detalle">Detalle</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($filas as $i => $f): ?>
                            <?php
                            [$etiqueta, $clase] = clasificar_accion($f['accion']);
                            $diff = es_diff_cambios($f['detalle']);
                            ?>
                            <tr>
                                <td class="hist-fecha">
                                    <span class="hf-dia"><?= h(date('d-m-Y', strtotime($f['creado_en']))) ?></span>
                                    <span class="hf-hora"><?= h(date('H:i', strtotime($f['creado_en']))) ?></span>
                                </td>
                                <td>
                                    <?php if ($f['usuario_nombre']): ?>
                                        <?= chip_usuario($f['usuario_nombre'], $f['usuario_color'], $f['usuario_nombre']) ?>
                                    <?php else: ?><span class="texto-tenue">—</span><?php endif; ?>
                                </td>
                                <td><?= chip_negocio($f['negocio_id'] ? (int)$f['negocio_id'] : null, $f['negocio_nombre'], (bool)$f['alcance_global']) ?></td>
                                <td><?= h(ucfirst($f['modulo'])) ?></td>
                                <td><span class="badge-carga <?= $clase ?>"><?= h($etiqueta) ?></span></td>
                                <td class="col-detalle">
                                    <div class="detalle-fila">
                                        <span class="detalle-resumen" title="<?= h($f['descripcion'] ?? '') ?>">
                                            <?= h($f['descripcion'] ?: '—') ?>
                                        </span>
                                        <button type="button" class="btn-ver-corte" data-detalle="detalle-<?= $i ?>">
                                            <?= icono('documento') ?> Ver
                                        </button>
                                    </div>
                                    <template id="detalle-<?= $i ?>">
                                        <dl class="modal-confirmar-datos">
                                            <div><dt>Fecha y hora</dt><dd><?= h(date('d-m-Y H:i', strtotime($f['creado_en']))) ?></dd></div>
                                            <div><dt>Usuario</dt><dd><?= h($f['usuario_nombre'] ?: '—') ?></dd></div>
                                            <div><dt>Negocio</dt><dd><?= chip_negocio($f['negocio_id'] ? (int)$f['negocio_id'] : null, $f['negocio_nombre'], (bool)$f['alcance_global']) ?></dd></div>
                                            <div><dt>Módulo</dt><dd><?= h(ucfirst($f['modulo'])) ?></dd></div>
                                            <div><dt>Acción</dt><dd><span class="badge-carga <?= $clase ?>"><?= h($etiqueta) ?></span></dd></div>
                                        </dl>
                                        <?php if ($diff): ?>
                                            <p style="margin:14px 0 4px; font-size:13.5px;"><strong>Valores anteriores y nuevos:</strong></p>
                                            <ul class="lista-cambios">
                                            <?php foreach ($diff as $campo => $c): ?>
                                                <li>
                                                    <span class="lc-campo"><?= h(ucfirst(str_replace('_', ' ', (string)$campo))) ?>:</span>
                                                    <span class="lc-antes"><?= h(valor_diff($c['antes'] ?? null)) ?></span>
                                                    <span class="lc-flecha">→</span>
                                                    <span class="lc-despues"><?= h(valor_diff($c['despues'] ?? null)) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                            </ul>
                                        <?php elseif (($f['detalle'] ?? '') !== ''): ?>
                                            <p style="margin:14px 0 0; font-size:13px; white-space:pre-wrap; color:var(--texto-sec);">
                                                <?= h(redactar_sensible((string)$f['detalle'])) ?>
                                            </p>
                                        <?php endif; ?>
                                        <p class="aud-detalle-destacado"><?= h($f['descripcion'] ?: 'Sin descripción') ?></p>
                                    </template>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($paginas > 1): ?>
                    <div class="paginacion">
                        <?php if ($pagina > 1): ?><a class="btn gris sm" href="<?= h(url_pagina_auditoria($pagina - 1)) ?>">← Anteriores</a><?php endif; ?>
                        <span class="texto-tenue">Página <?= $pagina ?> de <?= $paginas ?></span>
                        <?php if ($pagina < $paginas): ?><a class="btn gris sm" href="<?= h(url_pagina_auditoria($pagina + 1)) ?>">Siguientes →</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; // tab === 'actividad' ?>

        <?php if ($tab === 'pendientes'): ?>
        <p class="saludo-sub">Ventas ya cobradas que necesitan una mirada tuya. «Sin registrar»: quedaron guardadas completas, pero todavía no suman en caja ni en Ingresos. «Registrada con diferencias»: están bien registradas, pero un precio, promoción o producto cambió desde que se cobraron.</p>

        <div class="panel panel-filtros<?= ($filtrosVr['negocio'] || $filtrosVr['estado'] || $filtrosVr['desde'] || $filtrosVr['hasta']) ? '' : ' colapsado' ?>" id="panelFiltrosVr">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltrosVr"
                    aria-expanded="<?= ($filtrosVr['negocio'] || $filtrosVr['estado'] || $filtrosVr['desde'] || $filtrosVr['hasta']) ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form method="get" class="filtros">
                <input type="hidden" name="tab" value="pendientes">
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio_vr">
                        <option value="0">Todos</option>
                        <?php foreach ($negociosVr as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $filtrosVr['negocio'] === (int)$n['id'] ? 'selected' : '' ?>><?= h($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Estado</label>
                    <select name="estado_vr">
                        <option value="">Todos</option>
                        <?php foreach (['pendiente' => 'Por revisar', 'registrada' => 'Registrada', 'fuera_cierre' => 'Registrada fuera de cierre', 'revisada' => 'Revisada', 'descartada' => 'Descartada'] as $v => $t): ?>
                            <option value="<?= $v ?>" <?= $filtrosVr['estado'] === $v ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Desde</label>
                    <input type="date" name="desde" value="<?= h($filtrosVr['desde']) ?>">
                </div>
                <div class="campo">
                    <label>Hasta</label>
                    <input type="date" name="hasta" value="<?= h($filtrosVr['hasta']) ?>">
                </div>
                <div class="campo">
                    <label>&nbsp;</label>
                    <button class="btn" type="submit">Filtrar</button>
                </div>
                <?php if ($filtrosVr['negocio'] || $filtrosVr['estado'] || $filtrosVr['desde'] || $filtrosVr['hasta']): ?>
                <div class="campo">
                    <label>&nbsp;</label>
                    <a class="btn gris" href="configuracion_auditoria.php?tab=pendientes">Limpiar</a>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="panel">
            <h2 class="panel-titulo">
                <?= number_format($totalVr, 0, ',', '.') ?> venta<?= $totalVr === 1 ? '' : 's' ?>
                <?php if ($paginasVr > 1): ?><span class="texto-tenue">· página <?= $paginaVr ?> de <?= $paginasVr ?></span><?php endif; ?>
            </h2>

            <?php if (($_GET['msg'] ?? '') === 'error'): ?>
                <p class="aviso-flash flash-error">Esa venta ya no estaba pendiente (puede que ya se haya resuelto).</p>
            <?php elseif (($_GET['msg'] ?? '') === 'registrada'): ?>
                <p class="aviso-flash flash-ok">La venta quedó registrada como N° <?= (int)($_GET['folio'] ?? 0) ?>, con su fecha, vendedora, caja y precios originales.</p>
            <?php elseif (($_GET['msg'] ?? '') === 'regularizada'): ?>
                <p class="aviso-flash flash-ok">La venta quedó registrada fuera de cierre como N° <?= (int)($_GET['folio'] ?? 0) ?>. El cierre original no cambió.
                    <?php if ((int)($_GET['corte'] ?? 0)): ?><a href="corte.php?id=<?= (int)$_GET['corte'] ?>">Ver ese corte</a><?php endif; ?></p>
            <?php elseif (($_GET['msg'] ?? '') === 'no_registrada'): ?>
                <p class="aviso-flash flash-error">No se pudo registrar: <?= h((string)($_GET['detalle'] ?? '')) ?> La venta sigue guardada.</p>
            <?php elseif (($_GET['msg'] ?? '') === 'revisada'): ?>
                <p class="aviso-flash flash-ok">Listo, esa diferencia quedó revisada.</p>
            <?php elseif (($_GET['msg'] ?? '') === 'descartada'): ?>
                <p class="aviso-flash flash-ok">Venta descartada. Queda en el historial con su motivo y tu nombre (filtro «Descartada»).</p>
            <?php endif; ?>

            <?php if (!$filasVr): ?>
                <p class="vacio">No hay ventas por revisar que coincidan con el filtro.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha original</th><th>Negocio</th><th>Vendedor</th><th>Caja</th>
                                <th>Monto</th><th>Motivo</th><th>Estado</th><th class="col-detalle">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($filasVr as $i => $f): ?>
                            <?php
                            $p = payload_vr($f);
                            $fechaOriginal = $p['creado_en'] ?? null;
                            $monto = monto_total_vr($p);
                            ?>
                            <tr>
                                <td class="hist-fecha">
                                    <?php if ($fechaOriginal && strtotime($fechaOriginal)): ?>
                                        <span class="hf-dia"><?= h(date('d-m-Y', strtotime($fechaOriginal))) ?></span>
                                        <span class="hf-hora"><?= h(date('H:i', strtotime($fechaOriginal))) ?></span>
                                    <?php else: ?>
                                        <span class="texto-tenue" title="Sin fecha original en el payload; se muestra cuándo llegó al servidor">
                                            <?= h(date('d-m-Y H:i', strtotime($f['creado_en']))) ?> *
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td><?= chip_negocio($f['negocio_id'] ? (int)$f['negocio_id'] : null, $f['negocio_nombre'], false) ?></td>
                                <td><?= $f['usuario_nombre'] ? h($f['usuario_nombre']) : '<span class="texto-tenue">—</span>' ?></td>
                                <td><?= $f['caja_nombre'] ? h($f['caja_nombre']) : '<span class="texto-tenue">—</span>' ?></td>
                                <td><?= h(clp($monto)) ?></td>
                                <td><span title="<?= h($f['motivo']) ?>"><?= h(mb_strimwidth($f['motivo'], 0, 40, '…')) ?></span></td>
                                <td>
                                    <?php [$txtEstado, $claseEstado] = estado_vr($f); ?>
                                    <span class="badge-carga <?= $claseEstado ?>"><?= h($txtEstado) ?></span>
                                </td>
                                <td class="col-detalle">
                                    <div class="detalle-fila">
                                        <button type="button" class="btn-ver-corte" data-detalle="detalle-vr-<?= $i ?>">
                                            <?= icono('documento') ?> Ver
                                        </button>
                                        <?php if ($f['estado'] === 'pendiente' && $f['tipo'] === 'diferencia'): ?>
                                            <form method="post" action="configuracion_auditoria.php?tab=pendientes" style="display:inline">
                                                <?= campo_csrf() ?>
                                                <input type="hidden" name="accion" value="revisada">
                                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                                <button type="submit" class="btn-ver-corte">Está bien</button>
                                            </form>
                                        <?php elseif ($f['estado'] === 'pendiente'): ?>
                                            <?php if ($f['caja_estado'] === 'cerrada'): ?>
                                            <a href="configuracion_auditoria.php?tab=pendientes&regularizar=<?= (int)$f['id'] ?>#modalRegularizarVr" class="btn-ver-corte"
                                               title="Su caja ya se cerró: registrar fuera de cierre">Regularizar</a>
                                            <?php else: ?>
                                            <a href="configuracion_auditoria.php?tab=pendientes&reintentar=<?= (int)$f['id'] ?>#modalReintentarVr" class="btn-ver-corte">Reintentar</a>
                                            <?php endif; ?>
                                            <a href="configuracion_auditoria.php?tab=pendientes&descartar=<?= (int)$f['id'] ?>#modalDescartarVr" class="btn-ver-corte">Descartar</a>
                                        <?php endif; ?>
                                    </div>
                                    <template id="detalle-vr-<?= $i ?>">
                                        <dl class="modal-confirmar-datos">
                                            <div><dt>Fecha original de la venta</dt><dd>
                                                <?= h($fechaOriginal && strtotime($fechaOriginal) ? date('d-m-Y H:i', strtotime($fechaOriginal)) : 'Sin dato') ?>
                                            </dd></div>
                                            <div><dt>Recibida por el servidor</dt><dd><?= h(date('d-m-Y H:i', strtotime($f['creado_en']))) ?></dd></div>
                                            <div><dt>Negocio</dt><dd><?= chip_negocio($f['negocio_id'] ? (int)$f['negocio_id'] : null, $f['negocio_nombre'], false) ?></dd></div>
                                            <div><dt>Vendedor original</dt><dd><?= h($f['usuario_nombre'] ?: '—') ?></dd></div>
                                            <div><dt>Caja original</dt><dd><?= h($f['caja_nombre'] ?: '—') ?><?= $f['caja_estado'] ? ' (' . h($f['caja_estado']) . ')' : '' ?></dd></div>
                                            <div><dt>Estado</dt><dd><span class="badge-carga <?= $claseEstado ?>"><?= h($txtEstado) ?></span></dd></div>
                                            <?php if ($f['venta_folio']): ?><div><dt>Venta registrada</dt><dd>N° <?= (int)$f['venta_folio'] ?></dd></div><?php endif; ?>
                                            <div><dt>UUID de la venta</dt><dd style="font-size:12px;"><?= h($p['uuid'] ?? '—') ?></dd></div>
                                            <div><dt>Motivo de la incidencia</dt><dd><?= h($f['motivo']) ?></dd></div>
                                            <div><dt>Total</dt><dd><?= h(clp($monto)) ?></dd></div>
                                        </dl>
                                        <?php if (!empty($p['items']) && is_array($p['items'])): ?>
                                            <p style="margin:14px 0 4px; font-size:13.5px;"><strong>Productos vendidos:</strong></p>
                                            <ul class="lista-cambios">
                                            <?php foreach ($p['items'] as $it): ?>
                                                <li>
                                                    <span class="lc-campo"><?= h($it['nombre'] ?? $it['codigo'] ?? '?') ?></span>
                                                    <span class="texto-tenue">
                                                        <?= h($it['cantidad'] ?? '?') ?> ×
                                                        <?= h(clp((float)($it['precio_unitario'] ?? 0))) ?>
                                                        <?php
                                                        // Descuento original de la línea (promoción aplicada en la caja).
                                                        $normalIt = (float)($it['cantidad'] ?? 0) * (float)($it['precio_unitario'] ?? 0);
                                                        $descIt = isset($it['total_linea']) ? $normalIt - (float)$it['total_linea'] : (float)($it['descuento'] ?? 0);
                                                        ?>
                                                        <?php if ($descIt > 0.5): ?> − <?= h(clp($descIt)) ?> de descuento = <?= h(clp($normalIt - $descIt)) ?><?php endif; ?>
                                                    </span>
                                                </li>
                                            <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                        <?php if (!empty($p['pagos']) && is_array($p['pagos'])): ?>
                                            <p style="margin:14px 0 4px; font-size:13.5px;"><strong>Medios de pago:</strong></p>
                                            <ul class="lista-cambios">
                                            <?php foreach ($p['pagos'] as $pg): ?>
                                                <li>
                                                    <span class="lc-campo"><?= h($pg['medio'] ?? '?') ?></span>
                                                    <span class="texto-tenue"><?= h(clp((float)($pg['monto'] ?? 0))) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                        <?php if (isset($p['pago_con']) && is_numeric($p['pago_con'])): ?>
                                            <p style="margin:8px 0 0; font-size:13px; color:var(--texto-sec);">Pagó con <?= h(clp((float)$p['pago_con'])) ?>.</p>
                                        <?php endif; ?>
                                        <?php if ((int)$f['intentos'] > 0): ?>
                                            <p style="margin:14px 0 0; font-size:13px; color:var(--texto-sec);">
                                                Se ha reintentado <?= (int)$f['intentos'] ?> <?= (int)$f['intentos'] === 1 ? 'vez' : 'veces' ?>, la última el
                                                <?= h(date('d-m-Y H:i', strtotime((string)$f['ultimo_intento_en']))) ?>.
                                                <?php if ($f['ultimo_error']): ?><br>Resultado: <?= h($f['ultimo_error']) ?><?php endif; ?>
                                            </p>
                                        <?php endif; ?>
                                        <?php if (in_array($f['estado'], ['registrada', 'revisada'], true)): ?>
                                            <p style="margin:14px 0 0; font-size:13px; color:var(--texto-sec);">
                                                <?= !empty($f['regularizada_en']) ? 'Registrada fuera de cierre' : 'Resuelta' ?> el <?= h(date('d-m-Y H:i', strtotime((string)$f['resuelto_en']))) ?>
                                                por <?= h($f['resuelto_por_nombre'] ?: '—') ?>.
                                                <?php if (!empty($f['regularizada_en'])): ?>
                                                    <br>Efectivo: <?= h(\App\Models\VentaFueraCierre::CONCILIACIONES[$f['conciliacion']] ?? '—') ?>.
                                                    <?php if ($f['inventario_omitido']): ?><br>No se descontó del inventario (contado después): <?= h($f['inventario_omitido']) ?>.<?php endif; ?>
                                                    <?php if ($f['fc_corte_id']): ?><br><a href="corte.php?id=<?= (int)$f['fc_corte_id'] ?>">Ver el corte y la conciliación</a><?php endif; ?>
                                                <?php endif; ?>
                                            </p>
                                        <?php endif; ?>
                                        <?php if ($f['estado'] === 'descartada'): ?>
                                            <p style="margin:14px 0 0; font-size:13px; color:var(--texto-sec);">
                                                Descartada el <?= h(date('d-m-Y H:i', strtotime($f['resuelto_en']))) ?>
                                                por <?= h($f['resuelto_por_nombre'] ?: '—') ?>: <?= h($f['motivo_descarte'] ?? '') ?>
                                                <?php if ($f['observaciones']): ?><br><em><?= h($f['observaciones']) ?></em><?php endif; ?>
                                            </p>
                                        <?php endif; ?>
                                    </template>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($paginasVr > 1): ?>
                    <div class="paginacion">
                        <?php
                        $urlPaginaVr = function (int $n): string { $p = $_GET; $p['p'] = $n; return 'configuracion_auditoria.php?' . http_build_query($p); };
                        ?>
                        <?php if ($paginaVr > 1): ?><a class="btn gris sm" href="<?= h($urlPaginaVr($paginaVr - 1)) ?>">← Anteriores</a><?php endif; ?>
                        <span class="texto-tenue">Página <?= $paginaVr ?> de <?= $paginasVr ?></span>
                        <?php if ($paginaVr < $paginasVr): ?><a class="btn gris sm" href="<?= h($urlPaginaVr($paginaVr + 1)) ?>">Siguientes →</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php endif; // tab === 'pendientes' ?>
    </div>

    <?php if (!empty($reintentarVr) && $reintentarVr['estado'] === 'pendiente'): ?>
    <?php $pR = payload_vr($reintentarVr); $cajaAbierta = $reintentarVr['caja_estado'] === 'abierta'; ?>
    <div class="modal-fondo" id="modalReintentarVr">
        <div class="modal-confirmar" style="text-align:left; width:min(460px, 92vw);">
            <h2 style="margin-bottom:14px;">Reintentar el registro</h2>
            <dl class="modal-confirmar-datos">
                <div><dt>Vendedora</dt><dd><?= h($reintentarVr['usuario_nombre'] ?: '—') ?></dd></div>
                <div><dt>Caja</dt><dd><?= h($reintentarVr['caja_nombre'] ?: '—') ?><?= $reintentarVr['caja_estado'] ? ' (' . h($reintentarVr['caja_estado']) . ')' : '' ?></dd></div>
                <div><dt>Total</dt><dd><?= h(clp(monto_total_vr($pR))) ?></dd></div>
            </dl>
            <?php if ($cajaAbierta): ?>
                <p class="texto-tenue" style="margin:14px 0;">
                    Se registrará con su fecha, caja, vendedora y precios originales, y se sumará a ese turno.
                    Si ya estaba registrada, no se duplica. No se hace ningún cobro nuevo.
                </p>
            <?php else: ?>
                <p class="aviso-flash flash-aviso" style="margin:14px 0;">
                    La caja de esta venta ya está cerrada (o no se conoce), así que no se puede sumar a ese turno sin
                    descuadrar su corte. La venta sigue guardada aquí con todos sus datos.
                </p>
            <?php endif; ?>
            <form method="post" action="configuracion_auditoria.php?tab=pendientes">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="reintentar">
                <input type="hidden" name="id" value="<?= (int)$reintentarVr['id'] ?>">
                <div class="modal-confirmar-btns">
                    <a class="btn gris" style="flex:1; justify-content:center; text-align:center;" href="configuracion_auditoria.php?tab=pendientes"><?= $cajaAbierta ? 'Cancelar' : 'Cerrar' ?></a>
                    <?php if ($cajaAbierta): ?><button type="submit" class="btn" style="flex:1;">Registrar la venta</button><?php endif; ?>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($tab === 'pendientes' && !empty($regularizarInfo)): ?>
    <?php
    $ri = $regularizarInfo;
    $fh = fn($v) => $v ? date('d-m-Y H:i', strtotime((string)$v)) : '—';
    $arqueo = fn(float $d) => abs($d) < 0.5 ? 'Cuadra' : (($d > 0 ? 'Sobra ' : 'Falta ') . clp(abs($d)));
    ?>
    <div class="modal-fondo" id="modalRegularizarVr">
        <div class="modal-confirmar" style="text-align:left; width:min(500px, 92vw);">
            <h2 style="margin-bottom:14px;">Registrar fuera de cierre</h2>
            <dl class="modal-confirmar-datos">
                <div><dt>Fecha de la venta</dt><dd><?= h($fh($ri['fecha'] ?? (payload_vr($regularizarVr)['creado_en'] ?? null))) ?></dd></div>
                <div><dt>Vendedora</dt><dd><?= h($regularizarVr['usuario_nombre'] ?: '—') ?></dd></div>
                <div><dt>Caja</dt><dd><?= h($regularizarVr['caja_nombre'] ?: '—') ?><?= $ri['cerrado_en'] ? ' (cerrada el ' . h($fh($ri['cerrado_en'])) . ')' : '' ?></dd></div>
                <div><dt>Total</dt><dd><?= h(clp(monto_total_vr(payload_vr($regularizarVr)))) ?></dd></div>
                <?php if (!$ri['error'] && $ri['efectivo'] > 0): ?><div><dt>En efectivo</dt><dd><?= h(clp($ri['efectivo'])) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($ri['error']): ?>
                <p class="aviso-flash flash-error" style="margin:14px 0;">No se puede registrar: <?= h($ri['error']) ?> La venta sigue guardada aquí.</p>
                <div class="modal-confirmar-btns">
                    <a class="btn gris" style="flex:1; justify-content:center; text-align:center;" href="configuracion_auditoria.php?tab=pendientes">Cerrar</a>
                </div>
            <?php else: ?>
            <p class="texto-tenue" style="margin:14px 0;">
                Suma en Ingresos con su fecha original y descuenta el inventario. No cambia el cierre de esa caja ni la
                caja abierta hoy, y no genera cobros ni boletas.
            </p>
            <?php if ($ri['parecidas']): ?>
                <p class="aviso-flash flash-aviso">
                    ¿Alguien la digitó de nuevo? Hay <?= count($ri['parecidas']) === 1 ? 'una venta' : 'ventas' ?> con los mismos productos y total:
                    <?= h(implode('; ', array_map(fn($v) => 'N° ' . $v['folio'] . ' del ' . $fh($v['fecha']), $ri['parecidas']))) ?>.
                    Si es la misma, cancela y descártala.
                </p>
            <?php endif; ?>
            <form method="post" action="configuracion_auditoria.php?tab=pendientes" id="formRegularizar">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="regularizar">
                <input type="hidden" name="id" value="<?= (int)$regularizarVr['id'] ?>">
                <?php if ($ri['conteos']): ?>
                    <div class="campo">
                        <label>Estos productos se contaron o ajustaron después de la venta. Marca los que ya quedaron con su cantidad real, para no descontarlos dos veces:</label>
                        <?php foreach ($ri['conteos'] as $ct): ?>
                            <label style="display:flex; gap:8px; align-items:center; font-weight:400; margin-top:6px;">
                                <input type="checkbox" name="omitir_stock[]" value="<?= (int)$ct['producto_id'] ?>" <?= $ct['es_conteo'] ? 'checked' : '' ?>>
                                <span><?= h($ct['nombre']) ?> <span class="texto-tenue">(<?= $ct['es_conteo'] ? 'conteo' : 'ajuste' ?> del <?= h($fh($ct['cuando'])) ?>)</span></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($ri['efectivo'] > 0): ?>
                    <?php if ($ri['posterior']): ?>
                        <p class="aviso-flash flash-info">Se vendió después de cerrar la caja: su efectivo no pudo entrar en ese arqueo.</p>
                    <?php elseif ($ri['diferencia'] !== null): ?>
                        <?php $antes = $ri['diferencia'] - $ri['efectivo_previo']; ?>
                        <p class="aviso-flash flash-info">
                            Arqueo de ese cierre<?= $ri['efectivo_previo'] > 0 ? ' (con las ventas ya regularizadas)' : '' ?>: <strong><?= h($arqueo($antes)) ?></strong>.
                            Contando esta venta: <strong><?= h($arqueo($antes - $ri['efectivo'])) ?></strong>.
                        </p>
                    <?php endif; ?>
                    <div class="campo">
                        <label>¿Qué pasó con el efectivo?</label>
                        <select name="conciliacion" style="width:100%">
                            <option value="pendiente">Lo reviso después</option>
                            <option value="en_caja">Estaba en esa caja al cerrar</option>
                            <option value="no_en_caja">No estaba en esa caja (explicar en la nota)</option>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Nota</label>
                        <input type="text" name="nota" maxlength="255" style="width:100%" autocomplete="off">
                    </div>
                <?php endif; ?>
                <div class="modal-confirmar-btns">
                    <a class="btn gris" style="flex:1; justify-content:center; text-align:center;" href="configuracion_auditoria.php?tab=pendientes">Cancelar</a>
                    <button type="submit" class="btn" style="flex:1;">Registrar venta</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($descartarVr)): ?>
    <div class="modal-fondo" id="modalDescartarVr">
        <div class="modal-confirmar" style="text-align:left; width:min(460px, 92vw);">
            <h2 style="margin-bottom:14px;">Descartar venta sin registrar</h2>
            <p class="texto-tenue" style="margin-bottom:14px;">
                Esta venta NO se sumará a ninguna caja, inventario ni fiado: solo se marca como resuelta.
                No se borra: queda en el historial con todos sus datos, el motivo y tu nombre. No se puede deshacer desde aquí.
            </p>
            <form method="post" action="configuracion_auditoria.php?tab=pendientes">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="descartar">
                <input type="hidden" name="id" value="<?= (int)$descartarVr['id'] ?>">
                <div class="campo">
                    <label>Motivo del descarte <span style="color:var(--rojo)">*</span></label>
                    <select name="motivo_descarte" id="selMotivoDescarte" required style="width:100%">
                        <option value="">Selecciona un motivo</option>
                        <?php foreach ($vrMotivos as $m): ?>
                            <option value="<?= h($m) ?>"><?= h($m) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo" id="campoMotivoOtro" hidden>
                    <label>Especificar</label>
                    <input type="text" name="motivo_otro" maxlength="200" style="width:100%">
                </div>
                <div class="campo">
                    <label>Observaciones adicionales</label>
                    <textarea name="observaciones" rows="3" maxlength="500" style="width:100%"></textarea>
                </div>
                <?php if ($errorDescarte): ?><p class="campo-error"><?= h($errorDescarte) ?></p><?php endif; ?>
                <div class="modal-confirmar-btns">
                    <a class="btn gris" style="flex:1;" href="configuracion_auditoria.php?tab=pendientes">Cancelar</a>
                    <button type="submit" class="btn rojo" style="flex:1;">Descartar venta</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="modal-fondo" id="modalDetalleAud" hidden>
        <div class="modal-confirmar" style="text-align:left; width:min(460px, 92vw);">
            <h2 style="margin-bottom:14px;">Detalle del registro</h2>
            <div id="modalDetalleAudCuerpo"></div>
            <div class="modal-confirmar-btns">
                <button type="button" class="btn gris" id="btnCerrarDetalleAud" style="flex:1;">Cerrar</button>
            </div>
        </div>
    </div>

    <script>
      (function () {
        [['panelFiltros', 'btnToggleFiltros'], ['panelFiltrosVr', 'btnToggleFiltrosVr']].forEach(function (par) {
          var panel = document.getElementById(par[0]);
          var btn = document.getElementById(par[1]);
          if (!panel || !btn) return;
          btn.addEventListener('click', function () {
            var abierto = !panel.classList.contains('colapsado');
            panel.classList.toggle('colapsado');
            btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
          });
        });

        var selMotivo = document.getElementById('selMotivoDescarte');
        var campoOtro = document.getElementById('campoMotivoOtro');
        if (selMotivo && campoOtro) {
          var actualizarOtro = function () { campoOtro.hidden = selMotivo.value !== 'Otro'; };
          selMotivo.addEventListener('change', actualizarOtro);
          actualizarOtro();
        }

        // La nota es obligatoria solo si el efectivo no estaba; y un solo envío.
        var fReg = document.getElementById('formRegularizar');
        if (fReg) {
          var selC = fReg.querySelector('[name=conciliacion]'), nota = fReg.querySelector('[name=nota]');
          if (selC) selC.addEventListener('change', function () { nota.required = selC.value === 'no_en_caja'; });
          fReg.addEventListener('submit', function () { fReg.querySelector('[type=submit]').disabled = true; });
        }

        var modal = document.getElementById('modalDetalleAud');
        var cuerpo = document.getElementById('modalDetalleAudCuerpo');
        document.querySelectorAll('.btn-ver-corte[data-detalle]').forEach(function (b) {
          b.addEventListener('click', function () {
            var tpl = document.getElementById(b.dataset.detalle);
            cuerpo.innerHTML = '';
            cuerpo.appendChild(tpl.content.cloneNode(true));
            modal.hidden = false;
          });
        });
        var cerrar = document.getElementById('btnCerrarDetalleAud');
        if (cerrar) cerrar.addEventListener('click', function () { modal.hidden = true; });
        if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) modal.hidden = true; });
      })();
    </script>
    <?php pie_dashboard(); ?>
