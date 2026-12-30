<?php
/**
 * Vista de app/Controllers/ConfiguracionController::respaldos().
 * Variables disponibles: $usuario, $items (historial, más reciente primero),
 * $resumen (cantidad/bytes_total/ultimo), $msg, $detalleMsg.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Respaldos de seguridad · Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('escudo') ?></span>
                <h2>Respaldos de seguridad</h2>
            </div>
            <a class="btn gris" href="configuracion.php">Volver</a>
        </div>
        <p class="saludo-sub">Respaldo manual de la base de datos, con los PDFs de facturas como opción.</p>

        <?php if ($msg === 'ok'): ?>
            <div class="aviso-flash flash-ok">Respaldo generado correctamente.</div>
        <?php elseif ($msg === 'eliminado'): ?>
            <div class="aviso-flash flash-ok">Respaldo eliminado.</div>
        <?php elseif ($msg === 'error'): ?>
            <div class="aviso-flash flash-error"><?= e($detalleMsg) ?></div>
        <?php endif; ?>

        <div class="panel">
            <h2 class="panel-titulo"><?= icono('escudo') ?> Generar respaldo</h2>
            <div class="info-grid" style="margin-bottom:14px;">
                <div>
                    <span class="info-label">Último respaldo</span>
                    <span class="info-valor">
                        <?php if ($resumen['ultimo']): ?>
                            <?= e(fecha_dmy($resumen['ultimo']['fecha'])) ?> <?= e($resumen['ultimo']['hora']) ?>
                            (<?= e(formato_bytes($resumen['ultimo']['bytes'])) ?>)
                        <?php else: ?>
                            Nunca
                        <?php endif; ?>
                    </span>
                </div>
                <div>
                    <span class="info-label">Respaldos guardados</span>
                    <span class="info-valor"><?= number_format($resumen['cantidad'], 0, ',', '.') ?></span>
                </div>
                <div>
                    <span class="info-label">Espacio ocupado</span>
                    <span class="info-valor"><?= e(formato_bytes($resumen['bytes_total'])) ?></span>
                </div>
            </div>
            <form method="post" action="configuracion_respaldo_generar.php" class="campo-fila" style="align-items:center;">
                <?= campo_csrf() ?>
                <label style="display:flex; align-items:center; gap:6px; font-weight:400;">
                    <input type="checkbox" name="incluir_pdfs" value="1"> Incluir PDFs de facturas
                </label>
                <button type="submit" class="btn">Generar respaldo</button>
            </form>
        </div>

        <div class="panel">
            <h2 class="panel-titulo"><?= icono('historial') ?> Historial</h2>
            <?php if (!$items): ?>
                <p class="vacio">Aún no se ha generado ningún respaldo.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Hora</th>
                                <th>Tipo</th>
                                <th>Tamaño</th>
                                <th>Usuario</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $it): ?>
                            <tr>
                                <td><?= e(fecha_dmy($it['fecha'])) ?></td>
                                <td><?= e($it['hora']) ?></td>
                                <td><?= e($it['tipo']) ?></td>
                                <td><?= e(formato_bytes($it['bytes'])) ?></td>
                                <td><?= e($it['usuario_nombre']) ?></td>
                                <td style="white-space:nowrap; text-align:right;">
                                    <a class="btn-icono" title="Descargar" aria-label="Descargar"
                                       href="configuracion_respaldo_descargar.php?archivo=<?= urlencode($it['archivo']) ?>"><?= icono('bajar') ?></a>
                                    <form method="post" action="configuracion_respaldo_eliminar.php" style="display:inline;"
                                          onsubmit="return confirm('¿Eliminar este respaldo? No se puede deshacer.')">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="archivo" value="<?= e($it['archivo']) ?>">
                                        <button class="btn-icono peligro" type="submit" title="Eliminar" aria-label="Eliminar"><?= icono('basurero') ?></button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php pie_dashboard(); ?>
