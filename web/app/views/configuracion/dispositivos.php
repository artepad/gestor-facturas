<?php
/**
 * Vista de app/Controllers/ConfiguracionController::dispositivos().
 * Variables disponibles: $usuario, $dispositivos, $negociosTodos,
 * $tokenNuevo (string|null, se ve UNA sola vez), $nombreNuevo, $msg, $detalleMsg.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Dispositivos autorizados · Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('candado') ?></span>
                <h2>Dispositivos autorizados</h2>
            </div>
            <a class="btn gris" href="configuracion.php">Volver</a>
        </div>
        <p class="saludo-sub">
            Solo los dispositivos autorizados aquí pueden <strong>marcar</strong> entrada/salida
            (desde el POS o "Mi asistencia"). Consultar la propia asistencia funciona desde cualquier dispositivo.
        </p>

        <?php if ($msg === 'error'): ?>
            <div class="aviso-flash flash-error"><?= e($detalleMsg) ?></div>
        <?php elseif ($msg === 'ok'): ?>
            <div class="aviso-flash flash-ok">Listo.</div>
        <?php endif; ?>

        <?php if ($tokenNuevo): ?>
        <div class="panel exito">
            <h2 class="panel-titulo">Dispositivo "<?= e($nombreNuevo) ?>" autorizado</h2>
            <p>
                Copia este código y pégalo en el dispositivo que quieras autorizar
                (Ventas → Opciones → "Activar este dispositivo", o en "Mi asistencia").
                <strong>Solo se muestra esta vez</strong> — si recargas la página, ya no se puede volver a ver
                (tendrías que revocar este dispositivo y crear uno nuevo).
            </p>
            <div class="campo-fila" style="align-items:center;">
                <input type="text" readonly value="<?= e($tokenNuevo) ?>" id="tokenNuevoInput"
                       style="font-family:monospace;flex:1 1 320px;min-width:260px">
                <button type="button" class="btn" onclick="navigator.clipboard.writeText(document.getElementById('tokenNuevoInput').value)">Copiar</button>
            </div>
        </div>
        <?php endif; ?>

        <div class="panel">
            <h2 class="panel-titulo"><?= icono('candado') ?> Autorizar un dispositivo nuevo</h2>
            <form method="post" action="configuracion_dispositivos.php" class="campo-fila" style="align-items:flex-end;">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="crear">
                <div class="campo">
                    <label>Nombre (ej. "Caja Minimark Prueba")</label>
                    <input type="text" name="nombre" maxlength="80" required>
                </div>
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio_id" required>
                        <?php foreach ($negociosTodos as $n): ?>
                            <option value="<?= (int)$n['id'] ?>"><?= e($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn">Autorizar</button>
            </form>
        </div>

        <div class="panel">
            <h2 class="panel-titulo"><?= icono('historial') ?> Dispositivos</h2>
            <?php if (!$dispositivos): ?>
                <p class="vacio">Todavía no hay ningún dispositivo autorizado.</p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead>
                            <tr><th>Nombre</th><th>Negocio</th><th>Estado</th><th>Creado</th><th>Último uso</th><th></th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dispositivos as $d): ?>
                            <tr>
                                <td><strong><?= e($d['nombre']) ?></strong></td>
                                <td><?= e($d['negocio_nombre']) ?></td>
                                <td><?php if ($d['activo']): ?>Activo<?php else: ?><span class="badge-inactivo">Revocado</span><?php endif; ?></td>
                                <td><?= e(fecha_dmy(substr((string)$d['creado_en'], 0, 10))) ?></td>
                                <td><?= $d['ultimo_uso_en'] ? e(fecha_dmy(substr((string)$d['ultimo_uso_en'], 0, 10))) . ' ' . e(substr((string)$d['ultimo_uso_en'], 11, 5)) : '—' ?></td>
                                <td style="white-space:nowrap; text-align:right;">
                                    <form method="post" action="configuracion_dispositivos.php" style="display:inline;">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                                        <?php if ($d['activo']): ?>
                                            <input type="hidden" name="accion" value="revocar">
                                            <button class="btn-icono peligro" type="submit" title="Revocar"
                                                    onclick="return confirm('¿Revocar este dispositivo? Dejará de poder marcar asistencia de inmediato.')">
                                                <?= icono('candado') ?>
                                            </button>
                                        <?php else: ?>
                                            <input type="hidden" name="accion" value="reactivar">
                                            <button class="btn-icono" type="submit" title="Reactivar"><?= icono('activar') ?></button>
                                        <?php endif; ?>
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
