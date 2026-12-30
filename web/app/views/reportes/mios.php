<?php
/** Vista de ReportesController::index() para vendedoras. Variables: $usuario, $panel. */
require_once __DIR__ . '/_comun.php';
?>
<?php cabecera_dashboard($usuario, 'herramientas', 'Reportes y sugerencias'); ?>
    <?= rp_css() ?>
    <div class="contenido">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reportes') ?></span>
                <h2>Reportes y sugerencias</h2>
            </div>
            <div class="cab-modulo-der"><a class="btn gris" href="herramientas.php">Volver</a></div>
        </div>
        <div class="rp-tarjeta rp-angosta"><?php App\Core\View::render('reportes/_panel', $panel); ?></div>
    </div>
    <?= rp_js() ?>
    <?php pie_dashboard(); ?>
