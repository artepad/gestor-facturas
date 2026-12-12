<?php
/**
 * Vista de app/Controllers/NegociosController::formulario().
 * Variables disponibles: $usuario, $id, $negocio, $error, $titulo.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'negocios', $titulo); ?>

    <div class="contenido">
        <div class="form-pagina form-pagina-ancha">
            <div class="cab-modulo modulo-azul">
                <div class="cab-modulo-tit">
                    <span class="modulo-badge"><?= icono('negocios') ?></span>
                    <h2><?= $titulo ?></h2>
                </div>
                <a class="btn gris" href="negocios.php">Volver</a>
            </div>
            <?php if ($error): ?>
                <div class="error"><?= e($error) ?></div>
            <?php endif; ?>
            <div class="panel">
            <form method="post">
                <?= campo_csrf() ?>
                <div class="campo">
                    <label>Nombre del negocio *</label>
                    <input type="text" name="nombre" id="campoNombreNegocio" required
                           value="<?= e($negocio['nombre']) ?>">
                </div>
                <div class="campo">
                    <label>RUT</label>
                    <input type="text" name="rut"
                           value="<?= e($negocio['rut']) ?>" placeholder="76.123.456-7">
                </div>
                <div class="campo">
                    <label>Teléfono</label>
                    <input type="text" name="telefono"
                           value="<?= e($negocio['telefono']) ?>" placeholder="+56 9 1234 5678">
                </div>
                <div class="campo">
                    <label>Dirección</label>
                    <input type="text" name="direccion"
                           value="<?= e($negocio['direccion']) ?>">
                </div>
                <div class="campo">
                    <label>Correo electrónico</label>
                    <input type="email" name="correo"
                           value="<?= e($negocio['correo']) ?>">
                </div>
                <label class="check-inline">
                    <input type="checkbox" name="activo" <?= $negocio['activo'] ? 'checked' : '' ?>>
                    Negocio activo
                </label>
                <div class="campo">
                    <label>Color identificativo</label>
                    <p class="campo-ayuda">Se usa para reconocer este negocio en las tablas del sistema.</p>
                    <input type="hidden" name="color" id="campoColorNegocio" value="<?= e($negocio['color']) ?>">
                    <div class="color-paleta">
                        <?php foreach (\App\Models\Negocio::PALETA as $c): ?>
                            <button type="button" class="color-chip<?= $negocio['color'] === $c ? ' seleccionado' : '' ?>"
                                    data-color="<?= h($c) ?>" style="background:<?= h($c) ?>"
                                    title="<?= h($c) ?>" aria-label="Usar color <?= h($c) ?>"></button>
                        <?php endforeach; ?>
                    </div>
                    <p class="campo-ayuda">Vista previa:</p>
                    <span class="chip-usuario" id="vistaPreviaColorNegocio"
                          style="color:<?= h($negocio['color']) ?>;background:<?= h(\color_mas_claro($negocio['color'])) ?>">
                        <?= e($negocio['nombre'] ?: 'Vista previa') ?>
                    </span>
                </div>
                <div class="form-acciones">
                    <button class="btn" type="submit">Guardar</button>
                    <a class="btn gris" href="negocios.php">Cancelar</a>
                </div>
            </form>
            </div>
        </div>
    </div>
    <script>
      (function () {
        var campoColor = document.getElementById('campoColorNegocio');
        var vista = document.getElementById('vistaPreviaColorNegocio');
        function colorMasClaro(hex, mezcla) {
          hex = hex.replace('#', '');
          var r = parseInt(hex.substr(0, 2), 16), g = parseInt(hex.substr(2, 2), 16), b = parseInt(hex.substr(4, 2), 16);
          var clarear = function (c) { return Math.round(c + (255 - c) * mezcla); };
          return 'rgb(' + clarear(r) + ',' + clarear(g) + ',' + clarear(b) + ')';
        }
        document.querySelectorAll('.color-chip').forEach(function (chip) {
          chip.addEventListener('click', function () {
            document.querySelectorAll('.color-chip').forEach(function (c) { c.classList.remove('seleccionado'); });
            this.classList.add('seleccionado');
            campoColor.value = this.dataset.color;
            vista.style.color = this.dataset.color;
            vista.style.background = colorMasClaro(this.dataset.color, 0.85);
          });
        });
        var campoNombre = document.getElementById('campoNombreNegocio');
        if (campoNombre) {
          campoNombre.addEventListener('input', function () {
            vista.textContent = this.value.trim() || 'Vista previa';
          });
        }
      })();
    </script>
    <?php pie_dashboard(); ?>
