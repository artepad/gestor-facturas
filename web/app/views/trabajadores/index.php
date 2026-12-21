<?php
/**
 * Vista de app/Controllers/TrabajadoresController::index().
 * Variables disponibles: $usuario, $trabajadores.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'trabajadores', 'Trabajadores'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-celeste">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reloj') ?></span>
                <h2>Trabajadores</h2>
            </div>
            <a class="btn-pastilla btn-pastilla-celeste" href="trabajador_form.php">
                <?= icono('usuarios') ?> Nuevo trabajador
            </a>
        </div>

        <div class="tabla-wrap">
            <table class="tabla-trabajadores">
                <thead><tr>
                    <th>Nombre</th><th>Rol</th><th>Jornada vigente</th><th>Negocios</th><th>Estado</th><th></th>
                </tr></thead>
                <tbody>
                <?php if (!$trabajadores): ?>
                    <tr><td class="vacio" colspan="6">
                        Aún no hay trabajadores con ficha. Crea el primero con el botón de arriba.
                    </td></tr>
                <?php else: foreach ($trabajadores as $t): ?>
                    <tr>
                        <td class="col-nowrap"><?= chip_usuario($t['usuario_nombre'], $t['color']) ?></td>
                        <td><?= e(\nombre_rol($t['rol'])) ?></td>
                        <td>
                            <?php if ($t['horas_semanales']): ?>
                                <?= rtrim(rtrim(number_format((float)$t['horas_semanales'], 1, ',', '.'), '0'), ',') ?> hrs/sem
                                · <span class="texto-tenue"><?= \dias_laborales_resumen($t['dias_laborales']) ?></span>
                            <?php else: ?>
                                <span class="texto-tenue">Sin jornada configurada</span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$t['n_negocios'] ?: '—' ?></td>
                        <td><?php if (!$t['activo']): ?><span class="badge-inactivo">Inactivo</span><?php else: ?>Activo<?php endif; ?></td>
                        <td class="nowrap">
                            <a class="btn sm gris" href="trabajador.php?id=<?= (int)$t['id'] ?>">Ver</a>
                            <a class="btn sm gris" href="trabajador_form.php?id=<?= (int)$t['id'] ?>">Editar</a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php pie_dashboard(); ?>
