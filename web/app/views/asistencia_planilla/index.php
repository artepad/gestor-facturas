<?php
/**
 * Vista de app/Controllers/AsistenciaPlanillaController::index().
 * Variables disponibles: $usuario, $negociosTodos, $trabajadores, $trabajador,
 * $trabajadorId, $negocioId, $periodo, $desde, $hasta, $usaRango, $vistaDias,
 * $calculo, $semanas, $urlFiltros, $negociosAsignados, $registroManual,
 * $mostrarFormManual, $error.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$estadoLabel = [
    'trabajado' => 'Trabajado', 'ausente' => 'Ausente', 'jornada_incompleta' => 'Incompleta',
    'sin_turno_sin_marcar' => '—', 'futuro' => '—', 'en_curso' => 'En curso',
];
$vistaDiasLabel = ['todos' => 'Todos los días', 'semana' => 'Solo lunes a viernes', 'finde' => 'Solo fines de semana'];
?>
<?php cabecera_dashboard($usuario, 'asistencia_planilla', 'Planilla de asistencia'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-celeste">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('inventario') ?></span>
                <h2>Planilla de asistencia</h2>
            </div>
            <a class="btn gris" href="trabajadores.php">Volver a Trabajadores</a>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>

        <div class="panel">
            <form method="get" class="filtros">
                <div class="campo">
                    <label>Trabajador</label>
                    <select name="trabajador_id" onchange="this.form.submit()">
                        <option value="">Selecciona...</option>
                        <?php foreach ($trabajadores as $t): ?>
                            <option value="<?= (int)$t['id'] ?>" <?= $trabajadorId === (int)$t['id'] ? 'selected' : '' ?>>
                                <?= e($t['usuario_nombre']) ?><?= $t['activo'] ? '' : ' (inactivo)' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio_id" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        <?php foreach ($negociosTodos as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $negocioId === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Período</label>
                    <input type="month" name="periodo" value="<?= e($periodo) ?>">
                </div>
                <div class="campo">
                    <label>Desde (rango)</label>
                    <input type="date" name="desde" value="<?= $usaRango ? e($desde) : '' ?>">
                </div>
                <div class="campo">
                    <label>Hasta (rango)</label>
                    <input type="date" name="hasta" value="<?= $usaRango ? e($hasta) : '' ?>">
                </div>
                <div class="campo">
                    <label>Ver</label>
                    <select name="vista_dias">
                        <?php foreach ($vistaDiasLabel as $v => $txt): ?>
                            <option value="<?= $v ?>" <?= $vistaDias === $v ? 'selected' : '' ?>><?= $txt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Filtrar</button>
                    <a class="btn gris" href="asistencia_planilla.php">Limpiar</a>
                </div>
            </form>
        </div>

        <?php if (!$trabajador): ?>
            <div class="panel"><p class="vacio">Selecciona un trabajador para ver su planilla de asistencia.</p></div>
        <?php else: ?>

            <div class="ingresos-stats">
                <div class="stat-card">
                    <span class="stat-tit">Lunes a viernes</span>
                    <span class="stat-val"><?= horas_colon($calculo['totales']['semana']) ?></span>
                </div>
                <div class="stat-card">
                    <span class="stat-tit">Fin de semana</span>
                    <span class="stat-val"><?= horas_colon($calculo['totales']['fin_de_semana']) ?></span>
                </div>
                <div class="stat-card">
                    <span class="stat-tit">Total trabajado</span>
                    <span class="stat-val"><?= horas_colon($calculo['totales']['total']) ?></span>
                </div>
            </div>

            <div class="panel">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
                    <h2 style="margin:0"><?= e($trabajador['usuario_nombre']) ?> — <?= $usaRango ? (\fecha_dmy($desde) . ' al ' . \fecha_dmy($hasta)) : e($periodo) ?></h2>
                    <?php if ($negociosAsignados): ?>
                        <button class="btn" type="button" id="btnNuevoRegistroManual">+ Registrar jornada manual</button>
                    <?php endif; ?>
                </div>

                <?php if (!$semanas): ?>
                    <p class="vacio" style="margin-top:12px">No hay días que mostrar con los filtros actuales.</p>
                <?php endif; ?>

                <?php foreach ($semanas as $semana): $lunes = new DateTime($semana['desde']); $domingo = (clone $lunes)->modify('+6 days'); ?>
                <div class="tabla-wrap" style="margin-top:16px">
                    <table class="tabla-turnos">
                        <thead><tr>
                            <th>Fecha</th><th>Entrada</th><th>Salida</th><th>Trabajadas</th>
                            <th>Reemplazo</th><th>Adicionales</th><th>Estado</th><th>Acciones</th>
                        </tr></thead>
                        <tbody>
                            <tr style="background:#2c3e50;color:#fff">
                                <td colspan="8"><strong>Semana · <?= $lunes->format('d-m') ?> al <?= $domingo->format('d-m') ?></strong></td>
                            </tr>
                            <?php foreach ($semana['dias'] as $fecha => $d): ?>
                                <?php $clase = $d['estado'] === 'ausente' ? 'fila-ausente' : ($d['reemplazo'] > 0 ? 'fila-reemplazo' : ''); ?>
                                <tr class="<?= $clase ?>">
                                    <td><?= \fecha_dmy($fecha) ?><?= $d['es_fin_de_semana'] ? ' <span class="texto-tenue">(f.s.)</span>' : '' ?></td>
                                    <td><?= e($d['entrada'] ?? '—') ?></td>
                                    <td><?= e($d['salida'] ?? '—') ?></td>
                                    <td><strong><?= horas_colon($d['total']) ?></strong></td>
                                    <td><?= horas_decimal($d['reemplazo']) ?></td>
                                    <td><?= horas_decimal($d['adicional']) ?></td>
                                    <td class="texto-tenue"><?= e($estadoLabel[$d['estado']] ?? $d['estado']) ?></td>
                                    <td>
                                        <?php if ($negociosAsignados && $fecha <= date('Y-m-d')): ?>
                                        <button type="button" class="btn-icono btn-registro-manual" data-fecha="<?= e($fecha) ?>" title="Registrar jornada manual ese día">
                                            <?= icono('lapiz') ?>
                                        </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr style="background:#f4f4f4">
                                <td colspan="3"><strong>Subtotal semana</strong></td>
                                <td><strong><?= horas_colon($semana['subtotal']['total']) ?></strong></td>
                                <td><?= horas_decimal($semana['subtotal']['reemplazo']) ?></td>
                                <td><?= horas_decimal($semana['subtotal']['adicional']) ?></td>
                                <td class="texto-tenue"><?= $semana['subtotal']['ausencias'] ?> ausencia(s)</td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>

                <?php if ($semanas): ?>
                <div class="tabla-wrap" style="margin-top:4px">
                    <table class="tabla-turnos">
                        <tfoot>
                            <tr style="background:#2c3e50;color:#fff">
                                <td colspan="3"><strong>Total del período</strong></td>
                                <td><strong><?= horas_colon($calculo['totales']['total']) ?></strong></td>
                                <td><?= horas_decimal($calculo['totales']['reemplazo']) ?></td>
                                <td><?= horas_decimal($calculo['totales']['adicional']) ?></td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <!-- ================= Modal: registro manual de jornada ================= -->
            <div class="modal-fondo" id="manualFondo" <?= $mostrarFormManual ? '' : 'hidden' ?>></div>
            <section class="modal-confirmar" id="manualModal" <?= $mostrarFormManual ? '' : 'hidden' ?>
                     aria-label="Registrar jornada manual">
                <h2>Registrar jornada manual</h2>
                <p class="campo-ayuda">Solo para completar una marcación que no se hizo en su momento. No reemplaza ninguna marcación ya existente.</p>
                <form method="post" action="<?= e('asistencia_planilla.php?' . $urlFiltros) ?>">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="registrar_manual">
                    <div class="factura-campos">
                        <div class="campo">
                            <label>Fecha *</label>
                            <input type="date" name="fecha" id="manualFecha" max="<?= date('Y-m-d') ?>"
                                   value="<?= e($registroManual['fecha']) ?>" required>
                        </div>
                        <div class="campo">
                            <label>Negocio *</label>
                            <select name="negocio_id" required>
                                <?php foreach ($negociosAsignados as $n): ?>
                                    <option value="<?= (int)$n['id'] ?>" <?= (string)$registroManual['negocio_id'] === (string)$n['id'] ? 'selected' : '' ?>>
                                        <?= e($n['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Hora de entrada *</label>
                            <input type="time" name="hora_entrada" value="<?= e($registroManual['hora_entrada']) ?>" required>
                        </div>
                        <div class="campo">
                            <label>Hora de salida *</label>
                            <input type="time" name="hora_salida" value="<?= e($registroManual['hora_salida']) ?>" required>
                        </div>
                    </div>
                    <div class="campo">
                        <label>Motivo *</label>
                        <input type="text" name="motivo" maxlength="200" placeholder='Ej. "Se olvidó marcar la entrada"'
                               value="<?= e($registroManual['motivo']) ?>" required>
                    </div>
                    <div class="modal-confirmar-btns">
                        <button class="btn gris" type="button" id="btnCancelarManual">Cancelar</button>
                        <button class="btn" type="submit">Guardar</button>
                    </div>
                </form>
            </section>
            <script>
              (function () {
                var fondo = document.getElementById('manualFondo');
                var modal = document.getElementById('manualModal');
                var btnNuevo = document.getElementById('btnNuevoRegistroManual');
                var campoFecha = document.getElementById('manualFecha');
                if (!fondo || !modal) return;

                function abrir(fecha) {
                  if (fecha) campoFecha.value = fecha;
                  fondo.hidden = false;
                  modal.hidden = false;
                }
                function cerrar() {
                  fondo.hidden = true;
                  modal.hidden = true;
                }
                if (btnNuevo) btnNuevo.addEventListener('click', function () { abrir(null); });
                document.querySelectorAll('.btn-registro-manual').forEach(function (b) {
                  b.addEventListener('click', function () { abrir(b.getAttribute('data-fecha')); });
                });
                var btnCancelar = document.getElementById('btnCancelarManual');
                if (btnCancelar) btnCancelar.addEventListener('click', cerrar);
                fondo.addEventListener('click', cerrar);

                // Enter/Tab entre entrada->salida->motivo->guardar: orden natural del
                // formulario (atributos "time"/"text" nativos) ya cumple esto sin JS
                // adicional -- Enter en un <input> de un <form> con un solo submit
                // visible ya envía el formulario, y Tab sigue el orden del DOM.
              })();
            </script>

        <?php endif; ?>
    </div>
<?php pie_dashboard(); ?>
