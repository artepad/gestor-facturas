<?php
/**
 * Home del vendedor (ver web/CLAUDE.md y
 * app/Controllers/HomeController::homeVendedor()).
 * Variables disponibles: $usuario, $uid, $saludoHora, $frase, $alertas,
 * $herramientas, $graficoVentas, $actividad, $miMejorDia, $podio,
 * $reconocimientos, $meta.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'home', 'Inicio'); ?>
    <div class="contenido home-vendedor">
        <div class="saludo-cab">
            <h2 class="saludo"><?= e($saludoHora) ?>, <?= e($usuario['nombre'] ?: 'usuario') ?> 👋</h2>
            <p class="saludo-sub"><?= e($frase) ?></p>
        </div>

        <h3 class="dash-titulo">Mi actividad</h3>
        <div class="actividad-grid">
            <div class="act-card act-verde">
                <span class="act-card-ic"><?= icono('trofeo') ?></span>
                <span class="act-label">Mi mejor día</span>
                <?php if ($miMejorDia): ?>
                    <span class="act-valor"><?= clp($miMejorDia['valor']) ?></span>
                    <span class="act-comp"><?= e(fecha_dmy($miMejorDia['fecha'])) ?></span>
                <?php else: ?>
                    <span class="act-valor act-valor-vacio">—</span>
                <?php endif; ?>
            </div>
            <div class="act-card act-naranjo">
                <span class="act-card-ic"><?= icono('facturas') ?></span>
                <span class="act-label">Facturas registradas</span>
                <span class="act-valor" id="actFacturas">0</span>
            </div>
            <div class="act-card act-celeste">
                <span class="act-card-ic"><?= icono('productos') ?></span>
                <span class="act-label">Productos agregados</span>
                <span class="act-valor" id="actProductos">0</span>
            </div>
            <div class="act-card act-amarillo">
                <span class="act-card-ic"><?= icono('precios') ?></span>
                <span class="act-label">Precios actualizados</span>
                <span class="act-valor" id="actPrecios">0</span>
            </div>
        </div>

        <?php if ($meta): ?>
        <div class="panel<?= $meta['cumplida'] ? ' meta-cumplida' : '' ?>">
            <h2 class="panel-titulo"><?= icono('meta') ?> Meta mensual de ventas</h2>
            <?php if ($meta['cumplida']): ?>
            <div class="meta-felicitacion">
                <?= icono('trofeo') ?> ¡Meta de <?= clp($meta['objetivo']) ?> cumplida este mes! Sigue así.
            </div>
            <?php endif; ?>
            <div class="meta-barra-wrap">
                <div class="meta-barra">
                    <div class="meta-barra-fill" style="width: <?= min(100, $meta['porcentaje']) ?>%"></div>
                </div>
                <span class="meta-porcentaje"><?= number_format($meta['porcentaje'], 1, ',', '.') ?>%</span>
            </div>
            <div class="meta-detalle">
                <div>
                    <span class="meta-detalle-label">Objetivo</span>
                    <span class="meta-detalle-valor"><?= clp($meta['objetivo']) ?></span>
                </div>
                <div>
                    <span class="meta-detalle-label">Vendido</span>
                    <span class="meta-detalle-valor"><?= clp($meta['vendido']) ?></span>
                </div>
                <div>
                    <span class="meta-detalle-label"><?= $meta['cumplida'] ? 'Superado por' : 'Falta' ?></span>
                    <span class="meta-detalle-valor"><?= clp($meta['cumplida'] ? $meta['superado'] : $meta['restante']) ?></span>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($reconocimientos): ?>
        <div class="reconocimientos">
            <?php foreach ($reconocimientos as $r): ?>
            <div class="reconocimiento">
                <?= icono($r['icono']) ?>
                <span><?= e($r['texto']) ?></span>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="panel-titulo-fila">
            <h3 class="dash-titulo">Evolución de mis ventas</h3>
            <div class="periodo-selector" id="periodoSelector">
                <button type="button" class="tipo-btn t-azul" data-periodo="semana">Semana</button>
                <button type="button" class="tipo-btn t-azul activo" data-periodo="mes">Mes</button>
                <button type="button" class="tipo-btn t-azul" data-periodo="anio">Año</button>
            </div>
        </div>

        <div class="panel">
            <div class="grafico-leyenda">
                <span class="leyenda-item"><span class="leyenda-linea"></span> Este período</span>
                <span class="leyenda-item"><span class="leyenda-linea leyenda-anterior"></span> Período anterior</span>
            </div>
            <div class="grafico-ventas-wrap">
                <svg id="graficoVentas" class="grafico-curvas" viewBox="0 0 640 150"
                     preserveAspectRatio="none" role="img" aria-label="Evolución de mis ventas"></svg>
                <div id="graficoTooltip" class="grafico-tooltip"></div>
            </div>
        </div>

        <?php
        // Oculto temporalmente a pedido del dueño (se va a rediseñar en la
        // próxima actualización) -- código y datos intactos, incluidos
        // $podio/window.PODIO_VENDEDORES más abajo: basta con volver esto a
        // true para que reaparezca tal cual estaba.
        $mostrarPodio = false;
        ?>
        <?php if ($mostrarPodio): ?>
        <div class="panel-titulo-fila">
            <h3 class="dash-titulo"><?= icono('trofeo') ?> Podio de vendedores</h3>
            <div class="periodo-selector" id="periodoPodio">
                <button type="button" class="tipo-btn t-azul" data-periodo="semana">Semana</button>
                <button type="button" class="tipo-btn t-azul activo" data-periodo="mes">Mes</button>
                <button type="button" class="tipo-btn t-azul" data-periodo="anio">Año</button>
            </div>
        </div>

        <div class="panel">
            <div class="podio" id="podioVendedores"></div>
        </div>
        <?php endif; ?>

        <?php if ($herramientas): ?>
        <h3 class="dash-titulo">Herramientas</h3>
        <div class="home-tools">
            <?php foreach ($herramientas as $t): ?>
            <a class="home-tool" href="<?= e($t[2]) ?>">
                <span class="home-tool-ic"><?= icono($t[0]) ?></span>
                <span class="home-tool-txt"><?= e($t[1]) ?></span>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="panel">
            <h2 class="panel-titulo">Requiere atención</h2>
            <?php if (!$alertas): ?>
                <div class="atencion-ok"><?= icono('reloj') ?> Todo al día, sin pendientes.</div>
            <?php else: foreach ($alertas as $a): ?>
                <a class="atencion-item <?= e($a['color']) ?>" href="<?= e($a['link']) ?>">
                    <span class="atencion-ic"><?= icono($a['modulo']) ?></span>
                    <span class="atencion-txt">
                        <span class="atencion-tit"><?= e($a['titulo']) ?></span>
                        <span class="atencion-desc"><?= e($a['desc']) ?></span>
                    </span>
                    <span class="atencion-flecha">→</span>
                </a>
            <?php endforeach; endif; ?>
        </div>
    </div>
    <script>
        window.GRAFICO_VENTAS = <?= json_encode($graficoVentas, JSON_UNESCAPED_UNICODE) ?>;
        window.MI_ACTIVIDAD = <?= json_encode($actividad, JSON_UNESCAPED_UNICODE) ?>;
        window.PODIO_VENDEDORES = <?= json_encode($podio, JSON_UNESCAPED_UNICODE) ?>;
        window.MI_USUARIO_ID = <?= (int)$uid ?>;
    </script>
    <script src="assets/grafico_ventas.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/assets/grafico_ventas.js') ?>"></script>
    <script src="assets/podio_vendedores.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/assets/podio_vendedores.js') ?>"></script>
    <?php pie_dashboard(); ?>
