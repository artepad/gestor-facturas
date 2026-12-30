<?php
/**
 * Vista de app/Controllers/AsistenciaCierreController::index().
 * Variables disponibles: $usuario, $negociosTodos, $negocioId, $periodo,
 * $anio, $mes, $resumen, $cierres, $error, $exito.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'asistencia_cierre', 'Cierre mensual de asistencia'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('configuracion') ?></span>
                <h2>Cierre mensual de asistencia</h2>
            </div>
            <a class="btn gris" href="asistencia_planilla.php">Volver a Planilla</a>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($exito): ?><div class="aviso-flash flash-ok"><?= e($exito) ?></div><?php endif; ?>

        <div class="panel">
            <form method="get" class="filtros">
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio_id" onchange="this.form.submit()">
                        <option value="">General (todos los negocios)</option>
                        <?php foreach ($negociosTodos as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $negocioId === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Período</label>
                    <input type="month" name="periodo" value="<?= e($periodo) ?>" onchange="this.form.submit()">
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Actualizar</button>
                </div>
            </form>
        </div>

        <div class="panel">
            <h2 style="margin:0 0 12px"><?= e($periodo) ?> — <?= $negocioId ? e($negociosTodos[array_search($negocioId, array_column($negociosTodos, 'id'))]['nombre'] ?? '') : 'General (todos los negocios)' ?></h2>

            <?php if ($resumen['ya_cerrado']): ?>
                <p class="vacio">Este período ya está cerrado (o incluido en un cierre general). No se puede volver a cerrar.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table class="tabla-turnos">
                        <thead><tr>
                            <th>Trabajador</th><th>Normal</th><th>Cambio turno</th><th>Reemplazo</th>
                            <th>Adicional</th><th>Total</th><th>Inasistencias</th>
                        </tr></thead>
                        <tbody>
                        <?php if (!$resumen['trabajadores']): ?>
                            <tr><td class="vacio" colspan="7">No hay trabajadores asignados a este alcance.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($resumen['trabajadores'] as $t): ?>
                            <tr>
                                <td><?= e($t['nombre']) ?></td>
                                <td><?= horas_decimal($t['normal']) ?></td>
                                <td><?= horas_decimal($t['cambio_turno']) ?></td>
                                <td><?= horas_decimal($t['reemplazo']) ?></td>
                                <td><?= horas_decimal($t['adicional']) ?></td>
                                <td><strong><?= horas_colon($t['total']) ?></strong></td>
                                <td class="texto-tenue"><?= (int)$t['ausencias'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <?php if ($resumen['trabajadores']): ?>
                        <tfoot>
                            <tr style="background:#2c3e50;color:#fff">
                                <td><strong>Total</strong></td>
                                <td><?= horas_decimal($resumen['totales']['normal']) ?></td>
                                <td><?= horas_decimal($resumen['totales']['cambio_turno']) ?></td>
                                <td><?= horas_decimal($resumen['totales']['reemplazo']) ?></td>
                                <td><?= horas_decimal($resumen['totales']['adicional']) ?></td>
                                <td><strong><?= horas_colon($resumen['totales']['total']) ?></strong></td>
                                <td><?= (int)$resumen['totales']['ausencias'] ?></td>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>

                <?php if ($resumen['jornadas_incompletas']): ?>
                    <div class="aviso-flash flash-error" style="margin-top:14px">
                        <strong>No se puede cerrar todavía:</strong> hay <?= count($resumen['jornadas_incompletas']) ?> jornada(s) sin cerrar (entrada sin salida) dentro de este período:
                        <ul>
                            <?php foreach (array_slice($resumen['jornadas_incompletas'], 0, 10) as $j): ?>
                                <li><?= e($j['trabajador_nombre']) ?> — abierta el <?= e(fecha_dmy(substr($j['abierta_en'], 0, 10))) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php elseif ($resumen['incidencias_pendientes']): ?>
                    <div class="aviso-flash flash-error" style="margin-top:14px">
                        <strong>No se puede cerrar todavía:</strong> hay <?= count($resumen['incidencias_pendientes']) ?> solicitud(es) de corrección pendiente(s) dentro de este período:
                        <ul>
                            <?php foreach (array_slice($resumen['incidencias_pendientes'], 0, 10) as $i): ?>
                                <li><?= e($i['trabajador_nombre']) ?> — <?= e(fecha_dmy($i['fecha'])) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php else: ?>
                    <div class="panel" style="margin-top:14px;background:#fff8f8;border:1px solid #f3c6c6">
                        <p>Al confirmar, este período queda <strong>cerrado y protegido</strong>: no se podrán agregar ni modificar marcaciones, turnos ni registros manuales dentro de él. Los resultados quedan congelados para que los informes de este período no cambien aunque después se editen contratos o turnos.</p>
                        <form method="post" action="asistencia_cierre_confirmar.php" style="margin-top:10px">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="periodo" value="<?= e($periodo) ?>">
                            <input type="hidden" name="negocio_id" value="<?= $negocioId ? (int)$negocioId : '' ?>">
                            <div class="campo">
                                <label>Escribe CERRAR para confirmar</label>
                                <input type="text" id="confirmaCierre" autocomplete="off" placeholder="CERRAR">
                            </div>
                            <button class="btn rojo" type="submit" id="btnConfirmarCierre" disabled>
                                Cerrar este período
                            </button>
                        </form>
                        <script>
                            document.getElementById('confirmaCierre').addEventListener('input', function () {
                                document.getElementById('btnConfirmarCierre').disabled = this.value.trim().toUpperCase() !== 'CERRAR';
                            });
                        </script>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h2 style="margin:0 0 12px">Historial de cierres</h2>
            <div class="tabla-wrap">
                <table class="tabla-turnos">
                    <thead><tr>
                        <th>Período</th><th>Alcance</th><th>Trabajadores</th><th>Cerrado por</th><th>Cerrado el</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$cierres): ?>
                        <tr><td class="vacio" colspan="6">Todavía no se ha cerrado ningún período.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($cierres as $c): ?>
                        <tr>
                            <td><?= sprintf('%04d-%02d', $c['anio'], $c['mes']) ?></td>
                            <td><?= $c['negocio_id'] ? e($c['negocio_nombre']) : 'General (todos)' ?></td>
                            <td><?= (int)$c['n_trabajadores'] ?></td>
                            <td><?= e($c['cerrado_por_nombre'] ?? '—') ?></td>
                            <td><?= e(fecha_dmy(substr($c['cerrado_en'], 0, 10))) ?></td>
                            <td>
                                <?php if ($c['negocio_id']): ?>
                                <a class="btn gris" style="padding:4px 10px" target="_blank"
                                   href="asistencia_reportes.php?tipo=negocio&negocio_id=<?= (int)$c['negocio_id'] ?>&periodo=<?= sprintf('%04d-%02d', $c['anio'], $c['mes']) ?>">Ver informes</a>
                                <?php else: ?>
                                <a class="btn gris" style="padding:4px 10px" target="_blank"
                                   href="asistencia_reportes.php?periodo=<?= sprintf('%04d-%02d', $c['anio'], $c['mes']) ?>">Elegir trabajador</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php pie_dashboard(); ?>
