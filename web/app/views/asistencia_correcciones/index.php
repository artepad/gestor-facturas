<?php
/**
 * Vista de app/Controllers/AsistenciaCorreccionController::index().
 * Variables disponibles: $usuario, $negociosTodos, $negocioId, $estado,
 * $solicitudes, $error, $exito.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$tipoSolicitudLabel = ['ajuste_hora' => 'Corrección de hora', 'agregar_jornada' => 'Marcación olvidada'];
$estadoLabel = ['pendiente' => 'Pendiente', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada'];
?>
<?php cabecera_dashboard($usuario, 'asistencia_correcciones', 'Correcciones de asistencia'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-celeste">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('lapiz') ?></span>
                <h2>Correcciones de asistencia</h2>
            </div>
            <a class="btn gris" href="trabajadores.php">Volver a Trabajadores</a>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($exito): ?><div class="aviso-flash flash-ok"><?= e($exito) ?></div><?php endif; ?>

        <div class="panel">
            <form method="get" class="filtros">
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
                    <label>Estado</label>
                    <select name="estado" onchange="this.form.submit()">
                        <?php foreach ($estadoLabel + ['todas' => 'Todas'] as $v => $txt): ?>
                            <option value="<?= $v ?>" <?= $estado === $v ? 'selected' : '' ?>><?= $txt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </form>
        </div>

        <div class="panel">
            <?php if (!$solicitudes): ?>
                <p class="vacio">No hay solicitudes con estos filtros.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table class="tabla-turnos">
                        <thead><tr>
                            <th>Trabajador</th><th>Fecha</th><th>Tipo</th><th>Propone</th><th>Motivo</th>
                            <th>Solicitada</th><th>Estado</th><th>Revisor</th><th>Acciones</th>
                        </tr></thead>
                        <tbody>
                            <?php foreach ($solicitudes as $c): $vp = json_decode($c['valor_propuesto'], true) ?: []; ?>
                                <tr>
                                    <td><strong><?= e($c['trabajador_nombre']) ?></strong></td>
                                    <td><?= \fecha_dmy($c['fecha']) ?></td>
                                    <td><?= e($tipoSolicitudLabel[$c['tipo_solicitud']] ?? $c['tipo_solicitud']) ?></td>
                                    <td><?= e(($vp['hora_entrada'] ?? '—') . ' - ' . ($vp['hora_salida'] ?? '—')) ?></td>
                                    <td><?= e($c['motivo']) ?></td>
                                    <td class="texto-tenue"><?= \fecha_dmy(substr($c['creado_en'], 0, 10)) ?></td>
                                    <td class="texto-tenue"><?= e($estadoLabel[$c['estado']] ?? $c['estado']) ?></td>
                                    <td class="texto-tenue"><?= e($c['revisado_por_nombre'] ?? '—') ?></td>
                                    <td>
                                        <?php if ($c['estado'] === 'pendiente'): ?>
                                            <button type="button" class="btn verde btn-resolver" style="padding:4px 10px"
                                                    data-id="<?= (int)$c['id'] ?>" data-accion="aprobar">Aprobar</button>
                                            <button type="button" class="btn rojo btn-resolver" style="padding:4px 10px"
                                                    data-id="<?= (int)$c['id'] ?>" data-accion="rechazar">Rechazar</button>
                                        <?php else: ?>
                                            <span class="texto-tenue"><?= e($c['comentario_revision'] ?? '—') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- ================= Modal: aprobar/rechazar con comentario opcional ================= -->
        <div class="modal-fondo" id="resFondo" hidden></div>
        <section class="modal-confirmar" id="resModal" hidden aria-label="Resolver solicitud">
            <h2 id="resTitulo">Resolver solicitud</h2>
            <form method="post" action="asistencia_correccion_resolver.php<?= $_SERVER['QUERY_STRING'] ? ('?' . e($_SERVER['QUERY_STRING'])) : '' ?>">
                <?= campo_csrf() ?>
                <input type="hidden" name="id" id="resId">
                <input type="hidden" name="accion" id="resAccion">
                <div class="campo">
                    <label>Comentario (opcional)</label>
                    <input type="text" name="comentario" maxlength="255">
                </div>
                <div class="modal-confirmar-btns">
                    <button class="btn gris" type="button" id="btnCancelarRes">Cancelar</button>
                    <button class="btn" type="submit" id="btnConfirmarRes">Confirmar</button>
                </div>
            </form>
        </section>
        <script>
          (function () {
            var fondo = document.getElementById('resFondo');
            var modal = document.getElementById('resModal');
            var titulo = document.getElementById('resTitulo');
            var campoId = document.getElementById('resId');
            var campoAccion = document.getElementById('resAccion');
            var btnConfirmar = document.getElementById('btnConfirmarRes');
            if (!fondo || !modal) return;

            document.querySelectorAll('.btn-resolver').forEach(function (b) {
              b.addEventListener('click', function () {
                campoId.value = b.getAttribute('data-id');
                campoAccion.value = b.getAttribute('data-accion');
                var aprobar = campoAccion.value === 'aprobar';
                titulo.textContent = aprobar ? 'Aprobar solicitud' : 'Rechazar solicitud';
                btnConfirmar.className = 'btn' + (aprobar ? '' : ' rojo');
                btnConfirmar.textContent = aprobar ? 'Aprobar' : 'Rechazar';
                fondo.hidden = false;
                modal.hidden = false;
              });
            });
            function cerrar() { fondo.hidden = true; modal.hidden = true; }
            document.getElementById('btnCancelarRes').addEventListener('click', cerrar);
            fondo.addEventListener('click', cerrar);
          })();
        </script>
    </div>
<?php pie_dashboard(); ?>
