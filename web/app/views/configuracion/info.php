<?php
/**
 * Vista de app/Controllers/ConfiguracionController::info().
 * Variables disponibles: $usuario, $general, $servicios, $almacenamiento, $estadisticas.
 * Pantalla puramente informativa: ningún formulario, ningún POST.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Información del sistema · Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('documento') ?></span>
                <h2>Información del sistema</h2>
            </div>
            <a class="btn gris" href="configuracion.php">Volver</a>
        </div>
        <p class="saludo-sub">Datos reales del estado actual del sistema, obtenidos automáticamente.</p>

        <div class="info-bloques">
            <div class="panel">
                <h3><?= icono('documento') ?> Información general</h3>
                <div class="info-grid">
                    <div>
                        <span class="info-label">Sistema</span>
                        <span class="info-valor">Minimark · Plataforma de gestión</span>
                    </div>
                    <div>
                        <span class="info-label">Versión</span>
                        <span class="info-valor">v<?= e($general['version']) ?></span>
                    </div>
                    <div>
                        <span class="info-label">Fecha de la versión</span>
                        <span class="info-valor"><?= e(fecha_dmy($general['fecha'])) ?></span>
                    </div>
                    <div>
                        <span class="info-label">Entorno</span>
                        <span class="info-valor"><?= e($general['entorno']) ?></span>
                    </div>
                    <div>
                        <span class="info-label">Zona horaria</span>
                        <span class="info-valor"><?= e($general['zona_horaria']) ?></span>
                    </div>
                    <div>
                        <span class="info-label">Versión de PHP</span>
                        <span class="info-valor"><?= e($general['php']) ?></span>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h3><?= icono('escudo') ?> Estado de los servicios</h3>
                <div class="info-grid">
                    <div>
                        <span class="info-label">Base de datos</span>
                        <span class="info-valor">
                            <span class="badge-inactivo badge-aplicada">Conectada</span>
                        </span>
                    </div>
                    <div>
                        <span class="info-label">Motor</span>
                        <span class="info-valor"><?= e($servicios['bd_motor']) ?></span>
                    </div>
                    <div>
                        <span class="info-label">Carpeta de facturas</span>
                        <span class="info-valor">
                            <?php if ($servicios['carpeta_facturas_escribe']): ?>
                                <span class="badge-inactivo badge-aplicada">OK</span>
                            <?php elseif ($servicios['carpeta_facturas_existe']): ?>
                                <span class="badge-inactivo badge-revisando">Sin permiso de escritura</span>
                            <?php else: ?>
                                <span class="badge-inactivo badge-error">No existe</span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div>
                        <span class="info-label">Carpeta de respaldos</span>
                        <span class="info-valor">
                            <?php if ($servicios['carpeta_respaldos_escribe']): ?>
                                <span class="badge-inactivo badge-aplicada">OK</span>
                            <?php elseif ($servicios['carpeta_respaldos_existe']): ?>
                                <span class="badge-inactivo badge-revisando">Sin permiso de escritura</span>
                            <?php else: ?>
                                <span class="badge-inactivo badge-error">No existe</span>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="panel">
                <h3><?= icono('escudo') ?> Almacenamiento y respaldos</h3>
                <div class="info-grid">
                    <div>
                        <span class="info-label">Tamaño de la base de datos</span>
                        <span class="info-valor"><?= e(formato_bytes($almacenamiento['bd_tamano'])) ?></span>
                    </div>
                    <div>
                        <span class="info-label">PDFs de facturas</span>
                        <span class="info-valor"><?= e(formato_bytes($almacenamiento['facturas_tamano'])) ?></span>
                    </div>
                    <div>
                        <span class="info-label">Respaldos guardados</span>
                        <span class="info-valor"><?= e(formato_bytes($almacenamiento['respaldos_tamano'])) ?></span>
                    </div>
                    <?php if ($almacenamiento['espacio_libre'] !== null): ?>
                    <div>
                        <span class="info-label">Espacio libre en el alojamiento</span>
                        <span class="info-valor"><?= e(formato_bytes($almacenamiento['espacio_libre'])) ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="panel">
                <h3><?= icono('historial') ?> Estadísticas de la base de datos</h3>
                <div class="info-grid">
                    <div>
                        <span class="info-label">Negocios</span>
                        <span class="info-valor"><?= number_format($estadisticas['negocios'], 0, ',', '.') ?></span>
                    </div>
                    <div>
                        <span class="info-label">Usuarios</span>
                        <span class="info-valor"><?= number_format($estadisticas['usuarios'], 0, ',', '.') ?></span>
                    </div>
                    <div>
                        <span class="info-label">Productos en el catálogo</span>
                        <span class="info-valor"><?= number_format($estadisticas['productos'], 0, ',', '.') ?></span>
                    </div>
                    <div>
                        <span class="info-label">Facturas registradas</span>
                        <span class="info-valor"><?= number_format($estadisticas['facturas'], 0, ',', '.') ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php pie_dashboard(); ?>
