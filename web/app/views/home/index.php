<?php
/**
 * Vista de app/Controllers/HomeController::index() — tablero de administrador
 * (rediseño 2026-12-17, tercera revisión — ver web/CLAUDE.md «Rediseño del
 * Home de administrador»).
 * Variables disponibles: $usuario, $saludoHora, $verFacturas, $verFiados,
 * $verIngresos, $verGastos, $negocios, $nNegocios, $anio, $aniosDisponibles,
 * $ventasNeg, $comprasNeg, $gastosNeg, $conteoNeg, $graficoVentas,
 * $resumenBarras, $personal, $kpis, $herramientas, $alertas, $multiNeg.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'home', 'Inicio'); ?>
    <div class="contenido">
        <div class="saludo-cab saludo-cab-anio">
            <div>
                <h2 class="saludo"><?= e($saludoHora) ?>, <?= e($usuario['nombre'] ?: 'usuario') ?> 👋</h2>
                <p class="saludo-sub">Resumen de <?= $anio ?></p>
            </div>
            <form method="get" class="selector-anio">
                <label for="selAnio">Año</label>
                <select name="anio" id="selAnio" onchange="this.form.submit()">
                    <?php foreach ($aniosDisponibles as $a): ?>
                        <option value="<?= $a ?>" <?= $anio === $a ? 'selected' : '' ?>><?= $a ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if ($kpis): ?>
        <div class="actividad-grid">
            <?php foreach ($kpis as $k):
                $tag = !empty($k['link']) ? 'a' : 'div';
                $href = !empty($k['link']) ? ' href="' . e($k['link']) . '"' : '';
            ?>
            <<?= $tag . $href ?> class="act-card <?= e($k['clase']) ?>">
                <span class="act-card-ic"><?= icono($k['icono']) ?></span>
                <span class="act-label"><?= e($k['titulo']) ?></span>
                <span class="act-valor"><?= e($k['valor']) ?></span>
                <?php if (array_key_exists('comp', $k) && $k['comp'] !== null): ?>
                    <span class="act-comp"><?= ($k['comp'] >= 0 ? '▲ +' : '▼ ') . number_format($k['comp'], 1, ',', '.') ?>% vs. <?= e($k['compLabel']) ?></span>
                <?php elseif (!empty($k['sub'])): ?>
                    <span class="act-comp"><?= e($k['sub']) ?></span>
                <?php endif; ?>
            </<?= $tag ?>>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="dash-cols">
            <?php if ($verIngresos && array_filter($graficoVentas)): ?>
            <div class="panel">
                <div class="panel-titulo-fila">
                    <h2 class="panel-titulo">Evolución de ventas</h2>
                    <div class="periodo-selector" id="periodoSelector">
                        <button type="button" class="tipo-btn t-azul" data-periodo="semana">Semana</button>
                        <button type="button" class="tipo-btn t-azul activo" data-periodo="mes">Mes</button>
                        <button type="button" class="tipo-btn t-azul" data-periodo="anio">Año</button>
                    </div>
                </div>
                <div class="grafico-leyenda">
                    <span class="leyenda-item"><span class="leyenda-linea"></span> Este período</span>
                    <span class="leyenda-item"><span class="leyenda-linea leyenda-anterior"></span> Período anterior</span>
                </div>
                <div class="grafico-ventas-wrap">
                    <svg id="graficoVentas" class="grafico-curvas" viewBox="0 0 640 150"
                         preserveAspectRatio="none" role="img" aria-label="Evolución de ventas"></svg>
                    <div id="graficoTooltip" class="grafico-tooltip"></div>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($verIngresos && ($resumenBarras['ventas'] || $resumenBarras['compras'] || $resumenBarras['gastos'] || $resumenBarras['balance'])): ?>
            <div class="panel">
                <h2 class="panel-titulo">Resumen financiero</h2>
                <?php
                    // Candidatas en orden fijo; el balance usa celeste si es
                    // positivo o rojo si es negativo (mismo criterio que la
                    // tarjeta KPI). El máximo de la escala solo considera los
                    // valores que de verdad se van a dibujar.
                    $candidatas = [
                        ['Ventas', $resumenBarras['ventas'], 'barra-verde'],
                        ['Compras', $resumenBarras['compras'], 'barra-naranjo'],
                        ['Gastos', $resumenBarras['gastos'], 'barra-rojo'],
                        ['Balance', $resumenBarras['balance'], $resumenBarras['balance'] >= 0 ? 'barra-celeste' : 'barra-rojo'],
                    ];
                    $maxR = max(1, ...array_map(fn($f) => abs($f[1]), $candidatas));
                ?>
                <div class="resumen-barras">
                    <?php foreach ($candidatas as [$lbl, $val, $cls]): ?>
                    <div class="resumen-barra-fila">
                        <span class="resumen-barra-label"><?= $lbl ?></span>
                        <?php if ((float)$val == 0.0): ?>
                            <span class="resumen-barra-vacia">Sin movimiento</span>
                        <?php else: ?>
                        <div class="resumen-barra-pista">
                            <div class="resumen-barra-relleno <?= $cls ?>" style="width: <?= max(2, round(abs($val) / $maxR * 100)) ?>%"></div>
                        </div>
                        <span class="resumen-barra-valor"><?= clp($val) ?: '$0' ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($nNegocios > 1): ?>
        <h3 class="dash-titulo">Estado por negocio</h3>
        <div class="negocios-resumen">
            <?php foreach ($negocios as $n): $nid = (int)$n['id'];
                $tickets = $conteoNeg[$nid]['n'] ?? 0;
                $ticketProm = $tickets > 0 ? ($conteoNeg[$nid]['total'] / $tickets) : 0;
            ?>
            <a class="nr-card" href="negocio_panel.php?id=<?= $nid ?>">
                <h3><?= icono('negocios') ?> <?= e($n['nombre']) ?> <span class="nr-flecha">→</span></h3>
                <div class="nr-metricas">
                    <?php if ($verIngresos): ?>
                    <div>
                        <span class="nr-m-label">Ventas</span>
                        <span class="nr-m-valor"><?= clp($ventasNeg[$nid] ?? 0) ?: '$0' ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($verFacturas): ?>
                    <div>
                        <span class="nr-m-label">Compras</span>
                        <span class="nr-m-valor"><?= clp($comprasNeg[$nid]['m'] ?? 0) ?: '$0' ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($verGastos): ?>
                    <div>
                        <span class="nr-m-label">Gastos</span>
                        <span class="nr-m-valor valor-rojo"><?= clp($gastosNeg[$nid] ?? 0) ?: '$0' ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($verIngresos && $verGastos): $balNeg = ($ventasNeg[$nid] ?? 0) - ($comprasNeg[$nid]['m'] ?? 0) - ($gastosNeg[$nid] ?? 0); ?>
                    <div>
                        <span class="nr-m-label">Balance</span>
                        <span class="nr-m-valor <?= $balNeg >= 0 ? 'valor-verde' : 'valor-rojo' ?>"><?= clp($balNeg) ?: '$0' ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($verIngresos && $tickets > 0): ?>
                    <div>
                        <span class="nr-m-label">Tickets</span>
                        <span class="nr-m-valor"><?= $tickets ?></span>
                    </div>
                    <div>
                        <span class="nr-m-label">Ticket prom.</span>
                        <span class="nr-m-valor"><?= clp($ticketProm) ?: '$0' ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="dash-cols">
            <div class="panel">
                <h2 class="panel-titulo">Personal y asistencia</h2>
                <?php if (!$personal): ?>
                    <div class="atencion-ok"><?= icono('mi_asistencia') ?> No hay vendedoras activas registradas.</div>
                <?php else: ?>
                    <div class="personal-lista">
                        <?php foreach ($personal as $p):
                            $activa = !empty($p['abierta_en']);
                        ?>
                        <div class="personal-item">
                            <span class="punto-venta <?= $activa ? 'punto-venta-verde' : 'punto-venta-gris' ?>"
                                  title="<?= $activa ? 'Jornada activa' : 'Jornada inactiva' ?>"></span>
                            <?= chip_usuario($p['nombre'], $p['color']) ?>
                            <?php if ($activa): ?>
                                <span class="personal-detalle"><?= e($p['negocio_nombre']) ?> · desde <?= date('H:i', strtotime($p['abierta_en'])) ?></span>
                            <?php else: ?>
                                <span class="personal-detalle texto-tenue">Sin jornada activa</span>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($verFacturas || $verIngresos || $verFiados): ?>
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
            <?php endif; ?>
        </div>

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
    </div>
    <script>
        window.GRAFICO_VENTAS = <?= json_encode($graficoVentas, JSON_UNESCAPED_UNICODE) ?>;
    </script>
    <script src="assets/grafico_ventas.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/assets/grafico_ventas.js') ?>"></script>
    <?php pie_dashboard(); ?>
