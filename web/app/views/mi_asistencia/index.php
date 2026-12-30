<?php
/**
 * Vista de app/Controllers/MiAsistenciaController::index() -- Fase 9: una
 * sola página con 3 apartados, en este orden: "Mi asistencia" (tabla, con
 * los filtros ocultos por defecto), "Reportes" (enlaces a los mismos
 * asistencia_reporte_imprimir.php/asistencia_reporte_excel.php que usa el
 * admin) y "Solicitar corrección".
 *
 * "Registrar asistencia" (2026-12-17): botón en la cabecera que abre el
 * widget de marcación (app/views/partials/asistencia_marcar.php) dentro de un
 * modal -- mismo componente, mismo asistencia_api.php y misma validación
 * que ya usa el botón "Asistencia" de caja.php/pos.php (Fase 6); se
 * reutiliza tal cual, sin lógica nueva. Al marcar, el propio partial
 * dispara el evento 'asistenciaMarcada' y esta página se recarga sola
 * (mismo patrón que caja/index.php) -- conserva los filtros de la URL
 * porque `location.reload()` recarga la misma dirección, query string
 * incluido. Al abrir el modal se llama `window.asisRefrescar()` (expuesto
 * por el propio partial) para no mostrar un estado que haya quedado
 * desactualizado si se marcó algo desde otra pestaña/el POS mientras esta
 * página seguía abierta.
 * Variables disponibles: $usuario, $trabajador, $periodo, $desde, $hasta,
 * $usaRango, $calculo, $semanas, $csrfToken, $negociosPropios, $solicitud,
 * $mostrarFormSolicitud, $error, $exito, $misCorrecciones, $urlFiltros,
 * $vistaDias, $qsReporte.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$estadoLabel = [
    'trabajado' => 'Trabajado', 'ausente' => 'Ausente', 'jornada_incompleta' => 'Incompleta',
    'sin_turno_sin_marcar' => '—', 'futuro' => '—', 'en_curso' => 'En curso',
];
$tipoSolicitudLabel = ['ajuste_hora' => 'Corrección de hora', 'agregar_jornada' => 'Marcación olvidada'];
$estadoSolicitudLabel = ['pendiente' => 'Pendiente', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada'];
$vistaDiasLabel = ['todos' => 'Todos los días', 'semana' => 'Solo lunes a viernes',
                   'finde' => 'Solo fines de semana', 'contractual' => 'Solo días contractuales'];
?>
<?php cabecera_dashboard($usuario, 'mi_asistencia', 'Asistencia'); ?>

    <div class="contenido contenido-mi-asistencia">
        <div class="cab-modulo modulo-celeste">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('mi_asistencia') ?></span>
                <h2>Asistencia</h2>
            </div>
            <?php if ($trabajador): ?>
            <div class="cab-modulo-der">
                <button type="button" class="btn-pastilla btn-pastilla-celeste" id="btnAbrirAsistencia">
                    <?= icono('reloj') ?> Registrar asistencia
                </button>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($trabajador): ?>
        <div class="modal-fondo" id="asisFondo" hidden></div>
        <section class="modal-confirmar" id="asisModal" hidden aria-label="Asistencia">
            <div class="modal-confirmar-icono"><?= icono('candado') ?></div>
            <h2>Asistencia</h2>
            <?php require dirname(__DIR__) . '/partials/asistencia_marcar.php'; ?>
            <div class="modal-confirmar-btns">
                <button type="button" class="btn gris" id="btnCerrarAsistencia">Cerrar</button>
            </div>
        </section>
        <script>
        (function () {
            var fondo = document.getElementById('asisFondo'), modal = document.getElementById('asisModal'),
                btnAbrir = document.getElementById('btnAbrirAsistencia'),
                btnCerrar = document.getElementById('btnCerrarAsistencia');
            if (!fondo || !modal) return;
            function abrir() {
                // Refresca el estado cada vez que se abre -- evita mostrar una
                // jornada ya desactualizada si se marcó algo desde otra
                // pestaña/el POS mientras esta página estaba abierta.
                if (window.asisRefrescar) window.asisRefrescar();
                fondo.hidden = false; modal.hidden = false;
            }
            function cerrar() { fondo.hidden = true; modal.hidden = true; }
            if (btnAbrir) btnAbrir.addEventListener('click', abrir);
            if (btnCerrar) btnCerrar.addEventListener('click', cerrar);
            fondo.addEventListener('click', cerrar);
            document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !modal.hidden) cerrar(); });
            // Mismo patrón que caja/index.php: tras marcar, recargar sola --
            // nunca hace falta que el usuario refresque a mano. Recarga la
            // misma URL (con sus filtros de ?periodo=/desde=/hasta=/vista_dias=
            // intactos), así que no se pierden al volver a cargar la página.
            document.addEventListener('asistenciaMarcada', function () { location.reload(); });
        })();
        </script>
        <?php endif; ?>

        <?php if ($exito): ?><div class="aviso-flash flash-ok"><?= e($exito) ?></div><?php endif; ?>

        <?php if (!$trabajador): ?>
            <div class="panel"><p class="vacio">Tu usuario no tiene una ficha de trabajador asociada -- no hay nada que mostrar.</p></div>
        <?php else: ?>

            <!-- ================= 1. Mi asistencia ================= -->
            <h3 class="dash-titulo"><?= icono('reloj') ?> Mi asistencia</h3>

            <div class="panel panel-filtros colapsado" id="panelFiltrosAsis">
                <button type="button" class="panel-filtros-cab" id="btnToggleFiltrosAsis" aria-expanded="false">
                    <h2>Filtros</h2>
                    <span class="chevron"><?= icono('chevron') ?></span>
                </button>
                <form method="get" class="filtros">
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
                    <input type="hidden" name="vista_dias" value="<?= e($vistaDias) ?>">
                    <div class="filtros-botones">
                        <button class="btn" type="submit">Filtrar</button>
                        <a class="btn gris" href="mi_asistencia.php">Limpiar</a>
                    </div>
                </form>
            </div>
            <script>
              (function () {
                var panel = document.getElementById('panelFiltrosAsis');
                var btn = document.getElementById('btnToggleFiltrosAsis');
                if (!panel || !btn) return;
                btn.addEventListener('click', function () {
                  var abierto = !panel.classList.contains('colapsado');
                  panel.classList.toggle('colapsado', abierto);
                  btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
                });
              })();
            </script>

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
                <h2 style="margin:0 0 10px"><?= $usaRango ? (\fecha_dmy($desde) . ' al ' . \fecha_dmy($hasta)) : e($periodo) ?></h2>

                <?php if (!$semanas): ?>
                    <p class="vacio">No hay días que mostrar con los filtros actuales.</p>
                <?php endif; ?>

                <?php foreach ($semanas as $semana): $lunes = new DateTime($semana['desde']); $domingo = (clone $lunes)->modify('+6 days'); ?>
                <div class="tabla-wrap" style="margin-top:16px">
                    <table class="tabla-turnos">
                        <thead><tr>
                            <th>Fecha</th><th>Entrada</th><th>Salida</th><th>Trabajadas</th>
                            <th>Reemplazo</th><th>Adicionales</th><th>Estado</th>
                        </tr></thead>
                        <tbody>
                            <tr style="background:#2c3e50;color:#fff">
                                <td colspan="7"><strong>Semana · <?= $lunes->format('d-m') ?> al <?= $domingo->format('d-m') ?></strong></td>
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
                                </tr>
                            <?php endforeach; ?>
                            <tr style="background:#f4f4f4">
                                <td colspan="3"><strong>Subtotal semana</strong></td>
                                <td><strong><?= horas_colon($semana['subtotal']['total']) ?></strong></td>
                                <td><?= horas_decimal($semana['subtotal']['reemplazo']) ?></td>
                                <td><?= horas_decimal($semana['subtotal']['adicional']) ?></td>
                                <td class="texto-tenue"><?= $semana['subtotal']['ausencias'] ?> ausencia(s)</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- ================= 2. Reportes ================= -->
            <h3 class="dash-titulo"><?= icono('historial') ?> Reportes</h3>
            <div class="panel">
                <p class="campo-ayuda" style="margin-top:0">
                    Usa el mismo período de "Mi asistencia" de arriba. Elige una modalidad y genera tu reporte.
                </p>
                <form method="get" action="mi_asistencia.php" class="filtros">
                    <input type="hidden" name="periodo" value="<?= $usaRango ? '' : e($periodo) ?>">
                    <input type="hidden" name="desde" value="<?= $usaRango ? e($desde) : '' ?>">
                    <input type="hidden" name="hasta" value="<?= $usaRango ? e($hasta) : '' ?>">
                    <div class="campo">
                        <label>Modalidad</label>
                        <select name="vista_dias" onchange="this.form.submit()">
                            <?php foreach ($vistaDiasLabel as $v => $txt): ?>
                                <option value="<?= $v ?>" <?= $vistaDias === $v ? 'selected' : '' ?>><?= $txt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
                <div class="filtros-botones" style="margin-top:12px">
                    <a class="btn" target="_blank" href="asistencia_reporte_imprimir.php?<?= $qsReporte ?>">Ver / Imprimir (PDF)</a>
                    <a class="btn gris" href="asistencia_reporte_excel.php?<?= $qsReporte ?>">Descargar Excel</a>
                </div>
            </div>

            <!-- ================= 3. Solicitar corrección ================= -->
            <h3 class="dash-titulo"><?= icono('lapiz') ?> Solicitar corrección</h3>
            <div class="panel">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px">
                    <h2 class="panel-titulo" style="margin:0">Mis solicitudes</h2>
                    <button class="btn" type="button" id="btnNuevaSolicitud">+ Solicitar corrección</button>
                </div>
                <?php if (!$misCorrecciones): ?>
                    <p class="vacio" style="margin-top:12px">Todavía no has solicitado ninguna corrección.</p>
                <?php else: ?>
                    <div class="tabla-wrap" style="margin-top:12px">
                        <table class="tabla-turnos">
                            <thead><tr><th>Fecha</th><th>Tipo</th><th>Motivo</th><th>Estado</th><th>Comentario</th></tr></thead>
                            <tbody>
                                <?php foreach ($misCorrecciones as $c): ?>
                                    <tr>
                                        <td><?= \fecha_dmy($c['fecha']) ?></td>
                                        <td><?= e($tipoSolicitudLabel[$c['tipo_solicitud']] ?? $c['tipo_solicitud']) ?></td>
                                        <td><?= e($c['motivo']) ?></td>
                                        <td class="texto-tenue"><?= e($estadoSolicitudLabel[$c['estado']] ?? $c['estado']) ?></td>
                                        <td class="texto-tenue"><?= e($c['comentario_revision'] ?? '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ================= Modal: solicitar corrección ================= -->
            <div class="modal-fondo" id="corrFondo" <?= $mostrarFormSolicitud ? '' : 'hidden' ?>></div>
            <section class="modal-confirmar" id="corrModal" <?= $mostrarFormSolicitud ? '' : 'hidden' ?>
                     aria-label="Solicitar corrección de asistencia">
                <h2>Solicitar corrección</h2>
                <p class="campo-ayuda">
                    Si ese día ya tienes una marcación registrada, esto pide corregir su hora. Si no tienes
                    ninguna (se te olvidó marcar), esto pide agregarla. Un administrador revisa la solicitud
                    antes de que se aplique -- tu marcación original nunca se borra ni se modifica directo.
                </p>
                <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
                <form method="post" action="<?= e('mi_asistencia.php?' . $urlFiltros) ?>">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="solicitar_correccion">
                    <div class="factura-campos">
                        <div class="campo">
                            <label>Fecha *</label>
                            <input type="date" name="fecha" id="corrFecha" max="<?= date('Y-m-d') ?>"
                                   value="<?= e($solicitud['fecha']) ?>" required>
                        </div>
                        <?php if (count($negociosPropios) > 1): ?>
                        <div class="campo">
                            <label>Negocio (solo si ese día no marcaste nada)</label>
                            <select name="negocio_id">
                                <?php foreach ($negociosPropios as $n): ?>
                                    <option value="<?= (int)$n['id'] ?>" <?= (string)$solicitud['negocio_id'] === (string)$n['id'] ? 'selected' : '' ?>>
                                        <?= e($n['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php else: ?>
                            <input type="hidden" name="negocio_id" value="<?= e((string)$solicitud['negocio_id']) ?>">
                        <?php endif; ?>
                        <div class="campo">
                            <label>Hora de entrada correcta *</label>
                            <input type="time" name="hora_entrada" value="<?= e($solicitud['hora_entrada']) ?>" required>
                        </div>
                        <div class="campo">
                            <label>Hora de salida correcta *</label>
                            <input type="time" name="hora_salida" value="<?= e($solicitud['hora_salida']) ?>" required>
                        </div>
                    </div>
                    <div class="campo">
                        <label>Motivo *</label>
                        <input type="text" name="motivo" maxlength="200" placeholder='Ej. "Se me olvidó marcar la salida"'
                               value="<?= e($solicitud['motivo']) ?>" required>
                    </div>
                    <div class="modal-confirmar-btns">
                        <button class="btn gris" type="button" id="btnCancelarSolicitud">Cancelar</button>
                        <button class="btn" type="submit">Enviar solicitud</button>
                    </div>
                </form>
            </section>
            <script>
              (function () {
                var fondo = document.getElementById('corrFondo');
                var modal = document.getElementById('corrModal');
                var btnNuevo = document.getElementById('btnNuevaSolicitud');
                if (!fondo || !modal) return;
                function abrir() { fondo.hidden = false; modal.hidden = false; }
                function cerrar() { fondo.hidden = true; modal.hidden = true; }
                if (btnNuevo) btnNuevo.addEventListener('click', abrir);
                var btnCancelar = document.getElementById('btnCancelarSolicitud');
                if (btnCancelar) btnCancelar.addEventListener('click', cerrar);
                fondo.addEventListener('click', cerrar);
              })();
            </script>

        <?php endif; ?>
    </div>
<?php pie_dashboard(); ?>
