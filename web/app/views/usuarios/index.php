<?php
/**
 * Vista de app/Controllers/UsuariosController::index().
 * Variables disponibles: $usuario, $error, $exito, $usuarios, $negociosTodos,
 * $editar, $modoFormulario.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
require_once dirname(__DIR__, 3) . '/lib/permisos.php'; // roles_disponibles(), nombre_rol()
?>
<?php cabecera_dashboard($usuario, 'usuarios', 'Usuarios'); ?>
    <div class="contenido">
        <?php if ($modoFormulario):
            $e = $editar ?: ['id'=>0,'email'=>'','nombre'=>'','rol'=>'vendedor','negocios_ids'=>[],'color'=>$colorSugerido]; ?>
        <div class="form-pagina form-pagina-ancha">
            <div class="cab-modulo modulo-morado">
                <div class="cab-modulo-tit">
                    <span class="modulo-badge"><?= icono('usuarios') ?></span>
                    <h2><?= $e['id'] ? 'Editar usuario' : 'Crear usuario' ?></h2>
                </div>
                <a class="btn gris" href="usuarios.php">Volver</a>
            </div>
            <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
            <?php if ($exito): ?><div class="aviso-flash flash-ok"><?= e($exito) ?></div><?php endif; ?>
            <div class="panel">
            <form method="post" autocomplete="off">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="guardar">
                <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                <div class="campo">
                    <label>Correo *</label>
                    <input type="email" name="email" required value="<?= e($e['email']) ?>" autocomplete="off">
                </div>
                <div class="campo">
                    <label>Nombre</label>
                    <input type="text" name="nombre" value="<?= e($e['nombre']) ?>" autocomplete="off">
                </div>
                <div class="campo">
                    <label>Contraseña <?= $e['id'] ? '(dejar vacío para no cambiarla)' : '(mín. 6)' ?></label>
                    <input type="password" name="clave" <?= $e['id'] ? '' : 'required' ?> autocomplete="new-password">
                </div>
                <div class="campo">
                    <label>PIN de la caja (4 a 6 números)</label>
                    <input type="text" name="pin" inputmode="numeric" maxlength="6"
                           autocomplete="off" placeholder="<?= $e['id'] && !empty($e['pin_hash']) ? 'Ya tiene PIN — escribe uno nuevo para cambiarlo' : 'Opcional' ?>">
                    <small class="texto-tenue">
                        Sirve para desbloquear la caja en el PC, incluso sin internet.
                        Es un cerrojo local: no reemplaza la contraseña.
                    </small>
                </div>
                <div class="campo">
                    <label>Color de identificación</label>
                    <p class="campo-ayuda">Se usa para reconocer a este usuario en las tablas (ej. "Modificado por").</p>
                    <div class="color-elige">
                        <input type="color" name="color" id="selColor"
                               value="<?= h($e['color'] ?: '#1565c0') ?>">
                        <span class="chip-usuario" id="colorVistaPrevia"
                              style="color:<?= h($e['color'] ?: '#1565c0') ?>;background:<?= h(\color_mas_claro($e['color'] ?: '#1565c0')) ?>">
                            <?= e($e['nombre'] ?: 'Vista previa') ?>
                        </span>
                    </div>
                    <div class="color-paleta">
                        <?php foreach (\App\Models\Usuario::PALETA as $c): ?>
                            <button type="button" class="color-chip" data-color="<?= h($c) ?>"
                                    style="background:<?= h($c) ?>" title="<?= h($c) ?>" aria-label="Usar color <?= h($c) ?>"></button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="campo">
                    <label>Rol</label>
                    <select name="rol" id="selRol">
                        <?php foreach (\roles_disponibles() as $rolClave => $rolNombre): ?>
                            <option value="<?= e($rolClave) ?>" <?= $e['rol']===$rolClave?'selected':'' ?>><?= e($rolNombre) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo" id="boxMeta">
                    <label>Meta mensual de ventas</label>
                    <input type="text" name="meta_mensual" id="inputMeta" inputmode="numeric" autocomplete="off"
                           placeholder="Sin meta asignada"
                           value="<?= isset($e['meta_mensual']) && $e['meta_mensual'] !== null ? e(number_format((float)$e['meta_mensual'], 0, ',', '.')) : '' ?>">
                    <small class="texto-tenue">
                        Se compara contra las ventas reales del vendedor cada mes, en su Home.
                        Déjala vacía para no asignarle ninguna meta (o para quitársela).
                    </small>
                </div>
                <div class="campo" id="boxNegocios">
                    <label>Negocios asignados</label>
                    <p class="campo-ayuda">El usuario solo verá los negocios que marques.</p>
                    <?php if ($negociosTodos): ?>
                    <div class="lista-check">
                        <?php foreach ($negociosTodos as $n): ?>
                            <label>
                                <input type="checkbox" name="negocios[]" value="<?= (int)$n['id'] ?>"
                                    <?= in_array((int)$n['id'], $e['negocios_ids'] ?? [], true) ? 'checked':'' ?>>
                                <span><?= e($n['nombre']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <p class="campo-ayuda">Aún no hay negocios creados.</p>
                    <?php endif; ?>
                </div>
                <div class="form-acciones">
                    <button class="btn" type="submit">Guardar</button>
                    <a class="btn gris" href="usuarios.php">Cancelar</a>
                </div>
            </form>
            </div>
        </div>
        <?php else: ?>
        <div class="cab-modulo modulo-morado">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('usuarios') ?></span>
                <h2>Usuarios</h2>
            </div>
            <a class="btn-pastilla btn-pastilla-morado" href="usuarios.php?editar=0">
                <?= icono('usuarios') ?> Crear usuario
            </a>
        </div>
        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($exito): ?><div class="aviso-flash flash-ok"><?= e($exito) ?></div><?php endif; ?>
        <div class="tabla-wrap">
            <table>
                <thead><tr>
                    <th>Nombre</th><th>Correo</th><th>Rol</th><th>Negocios</th><th></th>
                </tr></thead>
                <tbody>
                <?php if (!$usuarios): ?>
                    <tr><td class="vacio" colspan="5">No hay usuarios.</td></tr>
                <?php else: foreach ($usuarios as $u): ?>
                    <tr>
                        <td class="col-nowrap"><?= chip_usuario($u['nombre'], $u['color']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><?= e(\nombre_rol($u['rol'])) ?></td>
                        <td><?= $u['rol']==='admin' ? '<em style="color:#aaa">todos</em>' : e($u['negocios'] ?: '—') ?></td>
                        <td class="nowrap">
                            <a class="btn sm gris" href="usuarios.php?editar=<?= (int)$u['id'] ?>">Editar</a>
                            <?php if ((int)$u['id'] !== (int)$usuario['id']): ?>
                            <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar este usuario?')">
                                <?= campo_csrf() ?>
                                <input type="hidden" name="accion" value="eliminar">
                                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <button class="btn sm rojo" type="submit">Eliminar</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <script>
      // Mostrar/ocultar negocios según el rol
      var sel = document.getElementById('selRol');
      var box = document.getElementById('boxNegocios');
      function actualizar() { if (sel && box) box.style.display = sel.value !== 'admin' ? '' : 'none'; }
      if (sel) { sel.addEventListener('change', actualizar); actualizar(); }

      // Meta mensual de ventas: solo tiene sentido para rol=vendedor (ver
      // web/CLAUDE.md, Home del vendedor Fase 4) -- se oculta para los demás
      // roles. El servidor igual la fuerza a null si el rol final no es
      // vendedor, aunque este campo quedara con algo tipeado.
      var boxMeta = document.getElementById('boxMeta');
      function actualizarMeta() { if (sel && boxMeta) boxMeta.style.display = sel.value === 'vendedor' ? '' : 'none'; }
      if (sel) { sel.addEventListener('change', actualizarMeta); actualizarMeta(); }

      var inputMeta = document.getElementById('inputMeta');
      if (inputMeta) {
        inputMeta.addEventListener('input', function () {
          var pos = inputMeta.selectionStart, antes = inputMeta.value.length;
          var v = inputMeta.value.replace(/[^0-9]/g, '').slice(0, 9);
          inputMeta.value = v === '' ? '' : v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
          inputMeta.selectionStart = inputMeta.selectionEnd = pos + (inputMeta.value.length - antes);
        });
      }

      // Vista previa del chip (selector de color o paleta sugerida), mismo
      // cálculo de fondo claro que lib/ui.php::color_mas_claro()
      var inputColor = document.getElementById('selColor');
      var vista = document.getElementById('colorVistaPrevia');
      var inputNombre = document.querySelector('input[name="nombre"]');
      function colorMasClaro(hex, mezcla) {
        var n = parseInt(hex.slice(1), 16);
        var r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
        var clarear = function (c) { return Math.round(c + (255 - c) * mezcla); };
        return '#' + [clarear(r), clarear(g), clarear(b)].map(function (c) {
          return c.toString(16).padStart(2, '0');
        }).join('');
      }
      function pintar(color) {
        if (inputColor) inputColor.value = color;
        if (vista) { vista.style.color = color; vista.style.background = colorMasClaro(color, 0.85); }
      }
      if (inputColor) inputColor.addEventListener('input', function () { pintar(this.value); });
      document.querySelectorAll('.color-chip').forEach(function (chip) {
        chip.addEventListener('click', function () { pintar(this.dataset.color); });
      });
      if (inputNombre) {
        inputNombre.addEventListener('input', function () {
          if (vista) vista.textContent = this.value || 'Vista previa';
        });
      }
    </script>
    <?php pie_dashboard(); ?>
