<?php
/**
 * Vista de app/Controllers/ConfiguracionController::ia().
 * Variables disponibles: $usuario, $cfgIa (sin la clave completa -- solo
 * $cfgIa['api_key_mascara']), $contadorIa, $msg, $detalleMsg.
 * Mismos componentes que el resto de Configuración (ver configuracion/info.php);
 * únicos acentos propios de esta pantalla: botones secundarios más chicos
 * (.btn.ia-chico) y "Guardar modelo" en naranjo (.btn.ia-acento).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Inteligencia artificial · Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('ia') ?></span>
                <h2>Inteligencia artificial</h2>
            </div>
            <a class="btn gris" href="configuracion.php">Volver</a>
        </div>
        <p class="saludo-sub">Clave de la API, modelo y activación del procesamiento con IA.</p>

        <?php if ($msg === 'ok'): ?>
            <div class="aviso-flash flash-ok">Guardado correctamente.</div>
        <?php elseif ($msg === 'clave_ok'): ?>
            <div class="aviso-flash flash-ok">Clave reemplazada y validada.</div>
        <?php elseif ($msg === 'prueba_ok'): ?>
            <div class="aviso-flash flash-ok"><?= e($detalleMsg) ?></div>
        <?php elseif ($msg === 'clave_error'): ?>
            <div class="aviso-flash flash-error"><strong>Clave no guardada:</strong> la prueba falló, la anterior sigue activa. <?= e($detalleMsg) ?></div>
        <?php elseif ($msg === 'prueba_error'): ?>
            <div class="aviso-flash flash-error"><?= e($detalleMsg) ?></div>
        <?php elseif ($msg === 'error'): ?>
            <div class="aviso-flash flash-error"><?= e($detalleMsg) ?></div>
        <?php endif; ?>

        <div class="info-bloques">
            <div class="panel">
                <h3><?= icono('activar') ?> Estado del servicio</h3>
                <p style="margin:0 0 12px; display:flex; gap:8px; flex-wrap:wrap;">
                    <?php if ($cfgIa['ultima_prueba_en'] && $cfgIa['ultima_prueba_ok']): ?>
                        <span class="ia-estado-pill on"><span class="dot"></span> Conectada</span>
                    <?php else: ?>
                        <span class="ia-estado-pill off"><span class="dot"></span> No conectada</span>
                    <?php endif; ?>
                    <?php if ($cfgIa['activada']): ?>
                        <span class="ia-estado-pill on"><span class="dot"></span> Activado</span>
                    <?php else: ?>
                        <span class="ia-estado-pill off"><span class="dot"></span> Desactivado</span>
                    <?php endif; ?>
                </p>
                <div class="info-grid">
                    <div>
                        <span class="info-label">Origen de la clave</span>
                        <span class="info-valor"><?= $cfgIa['usa_clave_propia'] ? 'Esta pantalla' : 'config.php' ?></span>
                    </div>
                    <div>
                        <span class="info-label">Facturas procesadas</span>
                        <span class="info-valor"><?= number_format($contadorIa, 0, ',', '.') ?></span>
                    </div>
                    <div>
                        <span class="info-label">Última prueba</span>
                        <span class="info-valor">
                            <?php if ($cfgIa['ultima_prueba_en']): ?>
                                <?= e(fecha_dmy(substr($cfgIa['ultima_prueba_en'], 0, 10))) ?>
                                <?php if ($cfgIa['ultima_prueba_ok']): ?>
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
                <div class="ia-acciones">
                    <form method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="probar_actual">
                        <button type="submit" class="btn gris ia-chico">Probar conexión</button>
                    </form>
                    <form method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="<?= $cfgIa['activada'] ? 'desactivar' : 'activar' ?>">
                        <button type="submit" class="btn ia-chico <?= $cfgIa['activada'] ? 'peligro' : '' ?>">
                            <?= $cfgIa['activada'] ? 'Desactivar IA' : 'Activar IA' ?>
                        </button>
                    </form>
                </div>
            </div>

            <div class="panel">
                <h3><?= icono('llave') ?> Clave API</h3>
                <p style="margin:0 0 14px;"><span class="ia-clave-actual"><?= e($cfgIa['api_key_mascara']) ?></span></p>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="guardar_clave">
                    <div class="campo" style="margin-bottom:10px;">
                        <label>Clave nueva</label>
                        <input type="password" name="api_key_nueva" placeholder="sk-ant-..." autocomplete="off">
                    </div>
                    <button type="submit" class="btn">Probar y guardar</button>
                </form>
            </div>

            <div class="panel">
                <h3><?= icono('ia') ?> Modelo</h3>
                <form method="post">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="guardar_modelo">
                    <div class="campo" style="margin-bottom:10px;">
                        <label for="iaModelo">Modelo que lee las facturas</label>
                        <select name="modelo" id="iaModelo" required>
                            <?php if (!isset(IA_MODELOS[$cfgIa['modelo']])): ?>
                                <option value="" selected>Otro: <?= e($cfgIa['modelo']) ?></option>
                            <?php endif; ?>
                            <?php foreach (IA_MODELOS as $id => $m): ?>
                                <option value="<?= e($id) ?>"<?= $id === $cfgIa['modelo'] ? ' selected' : '' ?>><?= e($m['nombre']) ?><?= $id === IA_MODELO_PREDETERMINADO ? ' (predeterminado)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset(IA_MODELOS[$cfgIa['modelo']])): ?>
                            <p class="campo-ayuda">Costo aproximado: US$ <?= number_format(factura_ia_costo($cfgIa['modelo']), 4, ',', '.') ?> por factura de una página.</p>
                        <?php endif; ?>
                    </div>
                    <button type="submit" class="btn ia-acento">Guardar modelo</button>
                </form>
            </div>
        </div>
    </div>
    <?php pie_dashboard(); ?>
