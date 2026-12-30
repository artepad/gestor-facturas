<?php
/**
 * Vista de app/Controllers/HerramientasController::tablero().
 * Variables disponibles: $usuario.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'herramientas', 'Herramientas'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('herramientas') ?></span>
                <h2>Herramientas</h2>
            </div>
        </div>

        <div class="herramientas-grid">
            <a class="herramienta-card" href="herramienta_catalogo.php">
                <span class="h-ic"><?= icono('codigo-barras') ?></span>
                <h3>Consultar Catálogo</h3>
                <p>Busca productos por nombre o código y ve su precio al instante.
                   Escanea el código de barras con la cámara del celular.</p>
            </a>

            <a class="herramienta-card" href="herramienta_caja.php">
                <span class="h-ic"><?= icono('calculadora') ?></span>
                <h3>Contador de Caja</h3>
                <p>Cuenta billetes y monedas para cuadrar la caja en minutos.
                   Las monedas se cuentan por peso.</p>
            </a>

            <a class="herramienta-card" href="herramienta_etiquetas.php">
                <span class="h-ic"><?= icono('etiqueta') ?></span>
                <h3>Gestor de Etiquetas</h3>
                <p>Crea etiquetas de precio para los productos, listas para imprimir o guardar en PDF.</p>
            </a>

            <a class="herramienta-card" href="herramienta_ofertas.php">
                <span class="h-ic"><?= icono('oferta') ?></span>
                <h3>Etiquetas de Ofertas</h3>
                <p>Crea etiquetas de oferta llamativas: descuentos, %, 3x y producto del día.</p>
            </a>
            <?php if (puede($usuario, 'reportes_crear') && !puede($usuario, 'reportes')): // el admin tiene su bandeja en el menú ?>

            <a class="herramienta-card" href="reportes.php">
                <span class="h-ic"><?= icono('reportes') ?></span>
                <h3>Reportes y sugerencias</h3>
                <p>Avisa si algo no funciona o cuéntanos qué te gustaría mejorar, y revisa la respuesta.</p>
            </a>
            <?php endif; ?>
        </div>
    </div>
    <?php pie_dashboard(); ?>
