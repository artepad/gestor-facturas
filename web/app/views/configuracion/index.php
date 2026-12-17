<?php
/**
 * Vista de app/Controllers/ConfiguracionController::index().
 * Variables disponibles: $usuario.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('configuracion') ?></span>
                <h2>Configuración</h2>
            </div>
        </div>
        <p class="saludo-sub">Configuraciones técnicas y administrativas de Minimark, en un solo lugar.</p>

        <div class="herramientas-grid">
            <a class="herramienta-card" href="configuracion_ia.php">
                <span class="h-ic"><?= icono('ia') ?></span>
                <h3>Inteligencia artificial</h3>
                <p>Administra la clave de la API de Claude, el modelo y el procesamiento
                   automático de facturas. Prueba la conexión cuando quieras.</p>
            </a>

            <a class="herramienta-card" href="configuracion_respaldos.php">
                <span class="h-ic"><?= icono('escudo') ?></span>
                <h3>Respaldos de seguridad</h3>
                <p>Genera respaldos manuales de la base de datos, revisa los existentes
                   y descárgalos cuando los necesites.</p>
            </a>

            <a class="herramienta-card" href="configuracion_auditoria.php">
                <span class="h-ic"><?= icono('historial') ?></span>
                <h3>Auditoría</h3>
                <p>Consulta el historial de acciones importantes del sistema: quién
                   hizo qué, cuándo y sobre qué.</p>
            </a>

            <a class="herramienta-card" href="configuracion_info.php">
                <span class="h-ic"><?= icono('documento') ?></span>
                <h3>Información del sistema</h3>
                <p>Datos reales del estado del sistema: versión, base de datos,
                   almacenamiento y conteos generales.</p>
            </a>

            <a class="herramienta-card" href="configuracion_dispositivos.php">
                <span class="h-ic"><?= icono('candado') ?></span>
                <h3>Dispositivos autorizados</h3>
                <p>Autoriza o revoca qué dispositivos pueden marcar asistencia
                   (consultar la propia asistencia no requiere esto).</p>
            </a>
        </div>
    </div>
    <?php pie_dashboard(); ?>
