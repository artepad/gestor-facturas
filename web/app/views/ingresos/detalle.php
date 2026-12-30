<?php
/**
 * Vista de app/Controllers/IngresosController::detalle().
 * Variables disponibles: $usuario, $esAdmin, $corte, $movimientos, $departamentos, $proveedores, $correo,
 * $fueraCierre (ventas registradas después de este cierre), $sinRegistrar (las que siguen en revisión, solo admin).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$fmtFH = fn($v) => $v ? date('d-m-Y H:i', strtotime($v)) : '—';
// Una vendedora no tiene el módulo Ingresos: "Volver" la manda a Caja (de
// donde en la práctica siempre llega), no al dashboard de Ingresos que no
// puede abrir.
$volverA = $esAdmin ? 'ingresos.php' : 'caja.php';
// Cantidad sin ceros de más: entera si no trae decimales, 3 decimales si
// es un producto por kilo (mismo criterio que la tabla del carrito del POS).
$fmtCant = fn($c) => ((float)$c == (int)$c)
    ? number_format((float)$c, 0, ',', '.')
    : number_format((float)$c, 3, ',', '.');
?>
<?php
$difCab = ($corte['diferencia'] ?? null) !== null ? (float)$corte['diferencia'] : null;
?>
<?php cabecera_dashboard($usuario, $esAdmin ? 'ingresos' : 'ventas', 'Detalle del corte'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('ingresos') ?></span>
                <h2>Corte del <?= e($fmtFH($corte['cerrado_en'])) ?></h2>
            </div>
            <div class="cab-modulo-der">
                <a class="btn gris" href="<?= h($volverA) ?>">Volver</a>
            </div>
        </div>

        <div class="ingresos-stats bloque-sep">
            <div class="stat-card t-azul stat-destacado stat-centro">
                <span class="fs-icono"><?= icono('ventas') ?></span>
                <span class="stat-label">Ventas totales</span>
                <span class="stat-valor"><?= clp($corte['ventas_totales']) ?: '—' ?></span>
            </div>
            <div class="stat-card stat-centro">
                <span class="fs-icono"><?= icono('codigo-barras') ?></span>
                <span class="stat-label">N° de ventas</span>
                <span class="stat-valor stat-fecha"><?= $corte['numero_ventas'] !== null ? (int)$corte['numero_ventas'] : '—' ?></span>
            </div>
            <?php if ($difCab !== null): ?>
            <div class="stat-card stat-centro">
                <span class="fs-icono"><?= icono('caja') ?></span>
                <span class="stat-label">Resultado del arqueo</span>
                <span class="stat-valor stat-fecha dif <?= $difCab < 0 ? 'dif-falta' : ($difCab > 0 ? 'dif-sobra' : 'dif-ok') ?>">
                    <?= $difCab == 0 ? 'Cuadró' : (($difCab > 0 ? 'Sobra ' : 'Falta ') . clp(abs($difCab))) ?>
                </span>
            </div>
            <?php endif; ?>
        </div>

        <?php if (($_GET['msg'] ?? '') === 'conciliada'): ?><p class="aviso-flash flash-ok">Listo, quedó anotado. El corte no cambió.</p>
        <?php elseif (!empty($_GET['error'])): ?><p class="aviso-flash flash-error"><?= h((string)$_GET['error']) ?></p><?php endif; ?>

        <?php if ($sinRegistrar): ?>
            <p class="aviso-flash flash-aviso">
                <?= count($sinRegistrar) === 1 ? 'Hay 1 venta de este turno sin registrar' : 'Hay ' . count($sinRegistrar) . ' ventas de este turno sin registrar' ?>
                por <?= clp(array_sum(array_column($sinRegistrar, 'total'))) ?>.
                <a href="configuracion_auditoria.php?tab=pendientes&estado_vr=pendiente">Revisar</a>
            </p>
        <?php endif; ?>

        <?php if ($fueraCierre): ?>
        <?php
        // El corte no se toca: acá solo se muestra cómo quedaría el arqueo si se
        // cuentan estas ventas. Las hechas después de cerrar no pasaron por él.
        $efDentro = 0.0;
        foreach ($fueraCierre as $v) if (!$v['posterior_cierre'] && $v['venta_estado'] === 'completada') $efDentro += (float)$v['efectivo'];
        $txtDif = fn(float $d) => abs($d) < 0.5 ? 'Cuadra' : (($d > 0 ? 'Sobra ' : 'Falta ') . clp(abs($d)));
        $claseDif = fn(float $d) => abs($d) < 0.5 ? 'dif-ok' : ($d < 0 ? 'dif-falta' : 'dif-sobra');
        ?>
        <div class="panel bloque-sep" id="fuera-cierre">
            <h2 class="panel-titulo"><?= icono('historial') ?> Ventas registradas después de este cierre</h2>
            <p class="texto-tenue" style="margin:0 0 12px;">El corte se conserva tal como se cerró. Estas ventas se suman aparte en Ingresos.</p>
            <?php foreach ($fueraCierre as $v): ?>
                <?php [$txtC, $claseC] = conciliacion_vfc($v); ?>
                <table class="tabla-corte" style="margin-bottom:6px;">
                    <tr><td><strong>Venta N° <?= (int)$v['folio'] ?></strong> · <?= e($fmtFH($v['fecha'])) ?> · <?= e($v['vendedora'] ?: '—') ?>
                            <?php if ($v['posterior_cierre']): ?><br><small class="texto-tenue">Vendida después de cerrar: no pudo entrar en este arqueo.</small><?php endif; ?>
                            <br><small class="texto-tenue">Registrada el <?= e($fmtFH($v['regularizada_en'])) ?> por <?= e($v['regularizada_nombre']) ?></small>
                            <?php if ($v['conciliada_en']): ?><br><small class="texto-tenue">Efectivo revisado el <?= e($fmtFH($v['conciliada_en'])) ?> por <?= e($v['conciliada_nombre']) ?><?= $v['conciliacion_nota'] ? ': ' . e($v['conciliacion_nota']) : '' ?></small><?php endif; ?></td>
                        <td><strong><?= clp($v['total']) ?></strong><br><small class="texto-tenue"><?= (float)$v['efectivo'] > 0 ? clp($v['efectivo']) . ' en efectivo' : 'Sin efectivo' ?></small>
                            <br><span class="badge-carga <?= $claseC ?>"><?= e($txtC) ?></span></td></tr>
                </table>
                <?php if ($esAdmin && (float)$v['efectivo'] > 0): ?>
                    <details<?= $v['conciliacion'] === 'pendiente' ? ' open' : '' ?> style="margin-bottom:14px;">
                        <summary style="cursor:pointer; font-size:13.5px;"><?= $v['conciliacion'] === 'pendiente' ? '¿Qué pasó con el efectivo?' : 'Corregir' ?></summary>
                        <form method="post" action="corte.php?id=<?= (int)$corte['id'] ?>" class="filtros" style="margin-top:8px;">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="accion" value="conciliar">
                            <input type="hidden" name="venta_id" value="<?= (int)$v['venta_id'] ?>">
                            <div class="campo"><label>Resultado</label>
                                <select name="conciliacion" required>
                                    <option value="">Elige una opción</option>
                                    <option value="en_caja" <?= $v['conciliacion'] === 'en_caja' ? 'selected' : '' ?>>Estaba en esa caja al cerrar</option>
                                    <option value="no_en_caja" <?= $v['conciliacion'] === 'no_en_caja' ? 'selected' : '' ?>>No estaba en esa caja (explicar)</option>
                                </select></div>
                            <div class="campo" style="flex:1 1 220px;"><label>Nota</label>
                                <input type="text" name="nota" maxlength="255" value="<?= h((string)$v['conciliacion_nota']) ?>" style="width:100%" autocomplete="off"></div>
                            <button class="btn" type="submit">Guardar</button>
                        </form>
                    </details>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($difCab !== null): ?>
            <table class="tabla-corte">
                <tr><td>Arqueo al cerrar (no cambia)</td><td><span class="dif <?= $claseDif($difCab) ?>"><?= $txtDif($difCab) ?></span></td></tr>
                <tr><td>Efectivo de estas ventas</td><td><?= clp($efDentro) ?: '$0' ?></td></tr>
                <tr class="fila-total"><td>Diferencia contando estas ventas</td><td><span class="dif <?= $claseDif($difCab - $efDentro) ?>"><?= $txtDif($difCab - $efDentro) ?></span></td></tr>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="cortes-detalle-grid bloque-sep">
            <div class="panel">
                <h2 class="panel-titulo"><?= icono('negocios') ?> Datos del corte</h2>
                <table class="tabla-corte">
                    <tr><td>Negocio</td><td><?= e($corte['negocio']) ?></td></tr>
                    <tr><td>Caja</td><td><?= e($corte['caja'] ?: '—') ?></td></tr>
                    <tr><td>Cajero</td><td><?= e($corte['cajero'] ?: '—') ?></td></tr>
                    <tr><td>Inicio del turno</td><td><?= e($fmtFH($corte['abierto_en'])) ?></td></tr>
                    <tr><td>Fin del turno</td><td><?= e($fmtFH($corte['cerrado_en'])) ?></td></tr>
                </table>
            </div>
            <div class="panel">
                <h2 class="panel-titulo"><?= icono('caja') ?> Dinero en caja</h2>
                <table class="tabla-corte">
                    <tr><td>Fondo de caja</td><td><?= clp($corte['fondo_caja']) ?: '—' ?></td></tr>
                    <tr><td>Ventas en efectivo</td><td class="tc-mas">+ <?= clp($corte['ventas_efectivo']) ?: '$0' ?></td></tr>
                    <tr><td>Abonos en efectivo</td><td class="tc-mas">+ <?= clp($corte['abonos_efectivo']) ?: '$0' ?></td></tr>
                    <?php if ((float)($corte['recaudado_efectivo'] ?? 0) > 0): ?>
                        <!-- Solo aparece en cortes viejos de cuando el negocio todavía
                             recaudaba cuentas de terceros (Klap, retirado 2026-11-14 — ver
                             web/CLAUDE.md, módulo Servicios). Entraba al cajón pero no era
                             venta del negocio; ya no se genera en cortes nuevos. -->
                        <tr><td>Pagos de cuentas <small class="texto-tenue">(no es venta)</small></td>
                            <td class="tc-mas">+ <?= clp($corte['recaudado_efectivo']) ?></td></tr>
                    <?php endif; ?>
                    <tr><td>Entradas</td><td class="tc-mas">+ <?= clp($corte['entradas_caja']) ?: '$0' ?></td></tr>
                    <tr><td>Salidas</td><td class="tc-menos">− <?= clp($corte['salidas_caja']) ?: '$0' ?></td></tr>
                    <tr class="fila-total"><td>Esperado en caja</td><td><?= clp($corte['efectivo_esperado']) ?: '—' ?></td></tr>
                    <?php if ($difCab !== null): ?>
                        <tr><td>Resultado del arqueo</td>
                            <td><span class="dif <?= $difCab < 0 ? 'dif-falta' : ($difCab > 0 ? 'dif-sobra' : 'dif-ok') ?>">
                                <?= $difCab == 0 ? 'Cuadró' : (($difCab > 0 ? 'Sobra ' : 'Falta ') . clp(abs($difCab))) ?>
                            </span></td></tr>
                    <?php endif; ?>
                </table>
            </div>
            <div class="panel">
                <h2 class="panel-titulo"><?= icono('ventas') ?> Ventas por medio de pago</h2>
                <table class="tabla-corte">
                    <tr><td>Efectivo</td><td><?= clp($corte['ventas_efectivo']) ?: '$0' ?></td></tr>
                    <tr><td>Tarjeta</td><td><?= clp($corte['ventas_tarjeta']) ?: '$0' ?></td></tr>
                    <tr><td>Transferencia</td><td><?= clp($corte['ventas_transferencia']) ?: '$0' ?></td></tr>
                    <tr><td>A crédito</td><td><?= clp($corte['ventas_credito']) ?: '$0' ?></td></tr>
                    <tr><td>Vales</td><td><?= clp($corte['ventas_vales']) ?: '$0' ?></td></tr>
                    <tr class="fila-total"><td>Total</td><td><?= clp($corte['ventas_totales']) ?: '—' ?></td></tr>
                </table>
            </div>
        </div>

        <?php if ($movimientos): ?>
        <div class="panel bloque-sep">
            <h2 class="panel-titulo"><?= icono('documento') ?> Movimientos de caja</h2>
            <div class="tabla-wrap tabla-plana tabla-movimientos-caja">
                <table>
                    <thead><tr><th>Tipo</th><th>Hora</th><th>Descripción</th><th>Monto</th></tr></thead>
                    <tbody>
                    <?php foreach ($movimientos as $m): ?>
                        <tr>
                            <td><span class="mov-badge <?= $m['tipo'] === 'salida' ? 'mov-fiado' : 'mov-abono' ?>">
                                <?= $m['tipo'] === 'salida' ? 'Salida' : 'Entrada' ?></span></td>
                            <td><?= e($m['hora'] ?: '—') ?></td>
                            <td><?= e($m['descripcion']) ?></td>
                            <td><?= clp($m['monto']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($proveedores): ?>
        <?php $totalProveedores = array_sum(array_column($proveedores, 'monto')); ?>
        <details class="bloque bloque-sep">
            <summary>Ventas por proveedor (<?= count($proveedores) ?>)</summary>
            <div class="tabla-wrap tabla-plana">
                <table>
                    <thead><tr><th>Proveedor</th><th>Cantidad vendida</th><th>Monto total vendido</th><th>% participación</th></tr></thead>
                    <tbody>
                    <?php foreach ($proveedores as $pv): ?>
                        <tr>
                            <td><?= e($pv['proveedor']) ?></td>
                            <td><?= e($fmtCant($pv['cantidad'])) ?></td>
                            <td><?= clp($pv['monto']) ?></td>
                            <td><?= $totalProveedores > 0 ? number_format((float)$pv['monto'] / $totalProveedores * 100, 1, ',', '.') . '%' : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($departamentos): ?>
        <details class="bloque bloque-sep">
            <summary>Ventas por categoría (<?= count($departamentos) ?>)</summary>
            <div class="tabla-wrap tabla-plana">
                <table>
                    <thead><tr><th>Categoría</th><th>Monto</th></tr></thead>
                    <tbody>
                    <?php foreach ($departamentos as $d): ?>
                        <tr><td><?= e($d['departamento']) ?></td><td><?= clp($d['monto']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($correo): ?>
        <details class="bloque bloque-sep">
            <summary>Correo original
                (<?= $correo['origen'] === 'manual' ? 'pegado a mano' : 'recibido ' . e($fmtFH($correo['recibido_en'])) ?>)
            </summary>
            <?php if ($correo['asunto']): ?><p><strong>Asunto:</strong> <?= e($correo['asunto']) ?></p><?php endif; ?>
            <pre class="correo-crudo"><?= e($correo['cuerpo']) ?></pre>
        </details>
        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
