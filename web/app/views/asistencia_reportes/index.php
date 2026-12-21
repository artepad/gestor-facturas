<?php
/**
 * Vista de app/Controllers/AsistenciaReportesController::index().
 * Variables disponibles: $usuario, $esAdmin, $negociosTodos, $trabajadoresTodos,
 * $miTrabajador, $periodo, $desde, $hasta, $usaRango, $negocioId, $trabajadorId,
 * $vistaDias, $tipo.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
$vistaDiasLabel = ['todos' => 'Todos los días', 'semana' => 'Solo lunes a viernes',
                    'finde' => 'Solo fines de semana', 'contractual' => 'Solo días contractuales'];
?>
<?php cabecera_dashboard($usuario, 'asistencia_reportes', 'Reportes de asistencia'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-celeste">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('inventario') ?></span>
                <h2>Reportes de asistencia</h2>
            </div>
            <?php if ($esAdmin): ?>
                <a class="btn gris" href="asistencia_planilla.php">Ver planilla</a>
            <?php endif; ?>
        </div>

        <div class="panel">
            <form method="get" class="filtros" id="formReporte">
                <?php if ($esAdmin): ?>
                    <div class="campo">
                        <label>Tipo de informe</label>
                        <select name="tipo" onchange="this.form.submit()">
                            <option value="individual" <?= $tipo === 'individual' ? 'selected' : '' ?>>Por trabajador</option>
                            <option value="negocio" <?= $tipo === 'negocio' ? 'selected' : '' ?>>General por negocio</option>
                        </select>
                    </div>
                    <?php if ($tipo === 'individual'): ?>
                        <div class="campo">
                            <label>Trabajador</label>
                            <select name="trabajador_id" required>
                                <option value="">Selecciona...</option>
                                <?php foreach ($trabajadoresTodos as $t): ?>
                                    <option value="<?= (int)$t['id'] ?>" <?= $trabajadorId === (int)$t['id'] ? 'selected' : '' ?>>
                                        <?= e($t['usuario_nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="campo">
                            <label>Negocio (opcional)</label>
                            <select name="negocio_id">
                                <option value="">Todos sus negocios</option>
                                <?php foreach ($negociosTodos as $n): ?>
                                    <option value="<?= (int)$n['id'] ?>" <?= $negocioId === (int)$n['id'] ? 'selected' : '' ?>>
                                        <?= e($n['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php else: ?>
                        <div class="campo">
                            <label>Negocio *</label>
                            <select name="negocio_id" required>
                                <option value="">Selecciona...</option>
                                <?php foreach ($negociosTodos as $n): ?>
                                    <option value="<?= (int)$n['id'] ?>" <?= $negocioId === (int)$n['id'] ? 'selected' : '' ?>>
                                        <?= e($n['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <input type="hidden" name="tipo" value="individual">
                <?php endif; ?>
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
                    <label>Modalidad</label>
                    <select name="vista_dias">
                        <?php foreach ($vistaDiasLabel as $v => $txt): ?>
                            <option value="<?= $v ?>" <?= $vistaDias === $v ? 'selected' : '' ?>><?= $txt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Actualizar</button>
                </div>
            </form>
        </div>

        <?php
        $puedeGenerar = $esAdmin
            ? ($tipo === 'negocio' ? (bool)$negocioId : (bool)$trabajadorId)
            : (bool)$miTrabajador;
        ?>
        <?php if (!$puedeGenerar): ?>
            <div class="panel"><p class="vacio">
                <?= $esAdmin ? 'Elige un trabajador o un negocio para generar el informe.' : 'Todavía no tienes una ficha de trabajador asociada.' ?>
            </p></div>
        <?php else: ?>
            <?php
            $qs = http_build_query(array_filter([
                'tipo' => $tipo, 'trabajador_id' => $trabajadorId, 'negocio_id' => $negocioId,
                'periodo' => $usaRango ? null : $periodo, 'desde' => $usaRango ? $desde : null,
                'hasta' => $usaRango ? $hasta : null, 'vista_dias' => $vistaDias,
            ], fn($v) => $v !== null && $v !== ''));
            ?>
            <div class="panel">
                <p>Informe listo para generar con los filtros de arriba.</p>
                <div class="filtros-botones">
                    <a class="btn" target="_blank" href="asistencia_reporte_imprimir.php?<?= $qs ?>">Ver / Imprimir (PDF)</a>
                    <a class="btn gris" href="asistencia_reporte_excel.php?<?= $qs ?>">Descargar Excel</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
<?php pie_dashboard(); ?>
