<?php
/**
 * Vista de app/Controllers/TrabajadoresController::formulario().
 * Variables disponibles: $usuario, $id, $trabajador, $ficha, $jornada,
 * $usuariosElegibles, $error, $titulo, $diasLabel, $diasClaves.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'trabajadores', $titulo); ?>

    <div class="contenido">
        <div class="form-pagina">
            <div class="cab-modulo modulo-morado">
                <div class="cab-modulo-tit">
                    <span class="modulo-badge"><?= icono('reloj') ?></span>
                    <h2><?= e($titulo) ?></h2>
                </div>
                <a class="btn gris" href="<?= $id ? 'trabajador.php?id=' . $id : 'trabajadores.php' ?>">Volver</a>
            </div>

            <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>

            <div class="panel">
            <form method="post" autocomplete="off">
                <?= campo_csrf() ?>

                <?php if (!$id): ?>
                <div class="campo">
                    <label>Usuario *</label>
                    <?php if (!$usuariosElegibles): ?>
                        <p class="campo-ayuda">
                            No hay usuarios disponibles. Todos los usuarios activos ya tienen ficha de
                            trabajador, o no existe ninguno con rol Administrador/Vendedor/Trabajador.
                            Crea primero el usuario desde <a href="usuarios.php?editar=0">Usuarios</a>.
                        </p>
                    <?php else: ?>
                        <select name="usuario_id" required>
                            <option value="">— Selecciona —</option>
                            <?php foreach ($usuariosElegibles as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)$ficha['usuario_id'] === (int)$u['id'] ? 'selected' : '' ?>>
                                    <?= e($u['nombre'] ?: $u['email']) ?> — <?= e(\nombre_rol($u['rol'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="campo-ayuda">
                            El trabajador reutiliza el login y el PIN que ese usuario ya tiene — no se crea
                            una cuenta nueva aquí. Si necesitas una persona sin acceso al POS, créala primero
                            en <a href="usuarios.php?editar=0">Usuarios</a> con el rol "Trabajador".
                        </p>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                <div class="campo">
                    <label>Usuario</label>
                    <p class="campo-ayuda"><?= chip_usuario($trabajador['usuario_nombre'], $trabajador['color']) ?>
                        (<?= e(\nombre_rol($trabajador['rol'])) ?>) — se cambia desde
                        <a href="usuarios.php?editar=<?= (int)$trabajador['usuario_id'] ?>">Usuarios</a>.</p>
                </div>
                <?php endif; ?>

                <div class="campo">
                    <label>RUT (opcional)</label>
                    <input type="text" name="rut_legal" value="<?= e($ficha['rut_legal']) ?>" placeholder="Ej. 12.345.678-9">
                </div>
                <div class="campo">
                    <label>Fecha de ingreso</label>
                    <input type="date" name="fecha_ingreso" value="<?= e($ficha['fecha_ingreso']) ?>">
                </div>
                <div class="campo">
                    <label>Fecha de término (opcional)</label>
                    <input type="date" name="fecha_termino" value="<?= e($ficha['fecha_termino']) ?>">
                </div>
                <div class="campo">
                    <label><input type="checkbox" name="activo" value="1" <?= $ficha['activo'] ? 'checked' : '' ?>> Activo</label>
                </div>

                <?php if (!$id && $usuariosElegibles): ?>
                <hr>
                <h3>Primera jornada contractual</h3>
                <p class="campo-ayuda">
                    Más adelante se pueden agregar nuevas jornadas desde la ficha del trabajador, sin
                    perder el historial de ésta.
                </p>
                <div class="campo">
                    <label>Vigente desde *</label>
                    <input type="date" name="vigente_desde" value="<?= e($jornada['vigente_desde']) ?>" required>
                </div>
                <div class="campo">
                    <label>Horas semanales *</label>
                    <input type="text" name="horas_semanales" inputmode="decimal" value="<?= e($jornada['horas_semanales']) ?>" required>
                </div>
                <div class="campo">
                    <label>Días laborales *</label>
                    <div class="lista-check">
                        <?php foreach ($diasClaves as $i => $clave): ?>
                            <label>
                                <input type="checkbox" name="dias[]" value="<?= $clave ?>"
                                    <?= in_array($clave, $jornada['dias'], true) ? 'checked' : '' ?>>
                                <span><?= e($diasLabel[$i]) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="campo-fila">
                    <div class="campo">
                        <label>Hora de entrada</label>
                        <input type="time" name="hora_entrada" value="<?= e($jornada['hora_entrada']) ?>">
                    </div>
                    <div class="campo">
                        <label>Hora de salida</label>
                        <input type="time" name="hora_salida" value="<?= e($jornada['hora_salida']) ?>">
                    </div>
                </div>
                <div class="campo">
                    <label>Notas (opcional)</label>
                    <textarea name="notas" rows="2"><?= e($jornada['notas']) ?></textarea>
                </div>
                <?php endif; ?>

                <div class="form-acciones">
                    <?php if ($id || $usuariosElegibles): ?>
                        <button class="btn" type="submit">Guardar</button>
                    <?php endif; ?>
                    <a class="btn gris" href="<?= $id ? 'trabajador.php?id=' . $id : 'trabajadores.php' ?>">Cancelar</a>
                </div>
            </form>
            </div>
        </div>
    </div>
<?php pie_dashboard(); ?>
