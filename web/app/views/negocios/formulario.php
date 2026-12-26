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

            <?php if ($id && $mp): ?>
            <div class="info-bloques" style="margin-top:20px;">
            <div class="panel">
                <h3><?= icono('transferencia') ?> Verificación de transferencias (Mercado Pago)</h3>
                <p class="campo-ayuda">Permite que, al cobrar con Transferencia en Ventas, aparezca el botón
                   "Verificar transferencia" para confirmar contra la API de Mercado Pago si ya llegó. Opcional
                   y desactivado por defecto: mientras no se active acá, Ventas funciona exactamente igual que hoy.</p>

                <?php if ($msgMp === 'ok'): ?>
                    <div class="panel exito"><p>Guardado correctamente.</p></div>
                <?php elseif ($msgMp === 'token_ok'): ?>
                    <div class="panel exito"><p>Access Token reemplazado y validado.</p></div>
                <?php elseif ($msgMp === 'prueba_ok'): ?>
                    <div class="panel exito"><p><?= e($detalleMp) ?></p></div>
                <?php elseif ($msgMp === 'token_error'): ?>
                    <div class="error"><p><strong>Token no guardado:</strong> la prueba falló, el anterior sigue activo. <?= e($detalleMp) ?></p></div>
                <?php elseif ($msgMp === 'prueba_error'): ?>
                    <div class="error"><p><?= e($detalleMp) ?></p></div>
                <?php elseif ($msgMp === 'error'): ?>
                    <div class="error"><p><?= e($detalleMp) ?></p></div>
                <?php endif; ?>

                <p style="margin:0 0 12px; display:flex; gap:8px; flex-wrap:wrap;">
                    <?php if ($mp['ultima_prueba_en'] && $mp['ultima_prueba_ok']): ?>
                        <span class="ia-estado-pill on"><span class="dot"></span> Conectado</span>
                    <?php else: ?>
                        <span class="ia-estado-pill off"><span class="dot"></span> No conectado</span>
                    <?php endif; ?>
                    <?php if ($mp['activado']): ?>
                        <span class="ia-estado-pill on"><span class="dot"></span> Activado</span>
                    <?php else: ?>
                        <span class="ia-estado-pill off"><span class="dot"></span> Desactivado</span>
                    <?php endif; ?>
                </p>
                <div class="info-grid" style="margin-bottom:14px;">
                    <div>
                        <span class="info-label">Access Token</span>
                        <span class="info-valor"><?= $mp['tiene_token'] ? 'Configurado (oculto)' : 'Sin configurar' ?></span>
                    </div>
                    <div>
                        <span class="info-label">Última prueba</span>
                        <span class="info-valor">
                            <?php if ($mp['ultima_prueba_en']): ?>
                                <?= e(fecha_dmy(substr($mp['ultima_prueba_en'], 0, 10))) ?>
                                <?= e(substr($mp['ultima_prueba_en'], 11, 5)) ?>
                                <?php if ($mp['ultima_prueba_ok']): ?>
                                    <span class="badge-inactivo badge-aplicada">OK</span>
                                <?php else: ?>
                                    <span class="badge-inactivo badge-error">Falló</span>
                                <?php endif; ?>
                            <?php else: ?>
                                Nunca
                            <?php endif; ?>
                        </span>
                    </div>
                </div>

                <div class="ia-acciones" style="margin-bottom:16px;">
                    <form method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="probar_mp">
                        <button type="submit" class="btn gris ia-chico">Probar conexión</button>
                    </form>
                    <form method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="<?= $mp['activado'] ? 'desactivar_mp' : 'activar_mp' ?>">
                        <button type="submit" class="btn ia-chico <?= $mp['activado'] ? 'peligro' : '' ?>">
                            <?= $mp['activado'] ? 'Desactivar' : 'Activar' ?>
                        </button>
                    </form>
                </div>

                <div class="campo-fila">
                    <form method="post" style="flex:1;">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="guardar_mp_token">
                        <div class="campo" style="margin-bottom:10px;">
                            <label>Access Token nuevo (producción, empieza con "APP_USR-")</label>
                            <input type="password" name="mp_token_nuevo" placeholder="APP_USR-..." autocomplete="off">
                        </div>
                        <button type="submit" class="btn">Probar y guardar</button>
                    </form>
                    <form method="post" style="flex:1;">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="guardar_mp_ventana">
                        <div class="campo" style="margin-bottom:10px;">
                            <label>Ventana de búsqueda (minutos hacia atrás)</label>
                            <input type="number" name="ventana_minutos" min="1" max="60"
                                   value="<?= (int)$mp['ventana_minutos'] ?>" style="max-width:120px;">
                            <p class="campo-ayuda">Qué tan atrás se buscan transferencias recientes al verificar.</p>
                        </div>
                        <button type="submit" class="btn ia-acento">Guardar ventana</button>
                    </form>
                </div>
            </div>
            </div>
            <?php endif; ?>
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
