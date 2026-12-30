<?php
/**
 * Vista de app/Controllers/NegociosController::index(): la configuración de
 * cada negocio en modo de consulta (los cambios se hacen en negocio_form.php).
 * Estilos en assets/negocios-lista.css (prefijo .ng-, cargado solo acá) y el
 * desplegable «Ver detalles» en assets/negocios-lista.js.
 *
 * Variables: $usuario, $negocios (ver NegociosController::resumenDe()).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$pildora = fn(string $tono, string $texto): string =>
    '<span class="ng-pill ng-' . h($tono) . '">' . h($texto) . '</span>';
$contacto = [
    'direccion' => ['ubicacion', 'Sin dirección'],
    'telefono'  => ['telefono', 'Sin teléfono'],
    'correo'    => ['correo', 'Sin correo'],
];
$marcas = [
    'si'  => '<path d="M2.5 6.3 5 8.7l4.5-5"/>',
    'no'  => '<path d="M3.2 6h5.6"/>',
    'ojo' => '<path d="M6 2.6v4M6 9.3v.1"/>',
];
$cssV = @filemtime(dirname(__DIR__, 3) . '/assets/negocios-lista.css') ?: time();
$jsV = @filemtime(dirname(__DIR__, 3) . '/assets/negocios-lista.js') ?: time();
?>
<?php cabecera_dashboard($usuario, 'negocios', 'Negocios'); ?>
<link rel="stylesheet" href="assets/negocios-lista.css?v=<?= $cssV ?>">
<noscript><style>.ng-plegado { grid-template-rows: 1fr; visibility: visible; } .ng-det { display: none !important; }</style></noscript>

    <div class="contenido">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('tienda') ?></span>
                <h2>Negocios</h2>
            </div>
            <a class="btn-pastilla btn-pastilla-azul" href="negocio_form.php">
                <?= icono('agregar') ?> Crear negocio
            </a>
        </div>

        <?php if (!$negocios): ?>
            <div class="panel"><p class="vacio">
                Aún no hay negocios. Crea el primero con el botón de arriba.
            </p></div>
        <?php else: ?>
        <div class="ng-lista">
            <div class="ng-grid<?= count($negocios) === 1 ? ' ng-uno' : '' ?>" id="ngGrid">
            <?php foreach ($negocios as $n): $det = 'ngDet' . $n['id']; ?>
                <article class="ng-neg<?= $n['activo'] ? '' : ' ng-off' ?>" style="--c:<?= h($n['color']) ?>">
                    <header class="ng-cab">
                        <span class="ng-ic"><?= icono('tienda') ?></span>
                        <div class="ng-tit">
                            <h3 title="<?= h($n['nombre']) ?>"><?= e($n['nombre']) ?></h3>
                            <p><?= $n['rut'] !== '' ? 'RUT ' . e($n['rut']) : 'Sin RUT' ?></p>
                        </div>
                        <?= $n['activo'] ? $pildora('ok', 'Activo') : $pildora('gris', 'Inactivo') ?>
                    </header>

                    <div class="ng-cuerpo">
                        <ul class="ng-contacto">
                            <?php foreach ($contacto as $campo => [$ic, $falta]): $v = $n['contacto'][$campo]; ?>
                            <li<?= $v === '' ? ' class="ng-falta"' : '' ?>><?= icono($ic) ?><span<?= $v !== '' ? ' title="' . h($v) . '"' : '' ?>><?= e($v !== '' ? $v : $falta) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                        <div>
                            <dl class="ng-cifras">
                                <div><dt><?= $n['facturas'] === 1 ? 'Factura' : 'Facturas' ?></dt><dd><?= number_format($n['facturas'], 0, ',', '.') ?></dd></div>
                                <div><dt>Cajas abiertas</dt><dd><?= $n['cajas_abiertas'] ?> <small>de <?= count($n['cajas']) ?></small></dd></div>
                                <div><dt>Máquinas en PDV</dt><dd><?= $n['en_pdv'] ?><?php if ($n['maquinas']): ?> <small>de <?= count($n['maquinas']) ?></small><?php endif; ?></dd></div>
                            </dl>
                            <div class="ng-fila">
                                <?= icono('transferencia') ?>
                                <div>Verificación de transferencias</div>
                                <?= $n['transferencias'] ? $pildora('ok', 'Activada') : $pildora('gris', 'Desactivada') ?>
                            </div>
                        </div>
                    </div>

                    <footer class="ng-pie">
                        <a class="ng-bt ng-pri" href="panel_facturas.php?negocio=<?= $n['id'] ?>"><?= icono('documento') ?>Ver facturas</a>
                        <a class="ng-bt ng-sec" href="negocio_form.php?id=<?= $n['id'] ?>"><?= icono('lapiz') ?>Editar</a>
                        <button type="button" class="ng-bt ng-det" aria-expanded="false" aria-controls="<?= $det ?>">
                            <span>Ver detalles</span>
                            <?php if ($n['por_revisar']):
                                $aviso = $n['por_revisar'] === 1 ? 'Hay 1 punto por revisar' : 'Hay ' . $n['por_revisar'] . ' puntos por revisar'; ?>
                                <b role="img" title="<?= h($aviso) ?>" aria-label="<?= h($aviso) ?>"><?= $n['por_revisar'] ?></b>
                            <?php endif; ?>
                            <?= icono('chevron') ?>
                        </button>
                    </footer>

                    <div class="ng-plegado" id="<?= $det ?>"><div><div class="ng-mas">
                        <div class="ng-fila ng-todo">
                            <?= icono('llave') ?>
                            <div>Conexión con Mercado Pago<small><?= e($n['conexion'][2]) ?></small></div>
                            <?= $pildora($n['conexion'][0], $n['conexion'][1]) ?>
                        </div>
                        <dl class="ng-cobros ng-todo">
                            <?php foreach ($n['cobros'] as $nombre => [$marca, $texto]): ?>
                            <div class="ng-<?= $marca ?>"><span class="ng-m" aria-hidden="true"><svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $marcas[$marca] ?></svg></span><dt><?= e($nombre) ?></dt><dd><?= e($texto) ?></dd></div>
                            <?php endforeach; ?>
                        </dl>
                        <section>
                            <h4>Máquinas de pago<?php if ($n['maquinas']): ?> <small><?= $n['habilitadas'] ?> de <?= count($n['maquinas']) ?> habilitadas</small><?php endif; ?></h4>
                            <?php if (!$n['maquinas']): ?>
                                <p>No hay máquinas registradas.</p>
                            <?php else: ?>
                            <ul>
                                <?php foreach ($n['maquinas'] as $m): ?>
                                <li><span><?= e($m['nombre']) ?><small><?= e($m['detalle']) ?></small></span><?= $pildora($m['tono'], $m['modo']) ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </section>
                        <section>
                            <h4>Cajas</h4>
                            <ul>
                                <?php foreach ($n['cajas'] as $c): ?>
                                <li><span><?= e($c['nombre']) ?><small><?= e($c['maquina']) ?></small></span><?= $c['abierta'] ? $pildora('ok', 'Abierta') : $pildora('gris', 'Cerrada') ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </section>
                        <section class="ng-todo">
                            <h4>Otros datos</h4>
                            <dl class="ng-otros">
                                <?php foreach ($n['otros'] as $nombre => $texto): ?>
                                <div><dt><?= e($nombre) ?></dt><dd><?= e($texto) ?></dd></div>
                                <?php endforeach; ?>
                            </dl>
                        </section>
                    </div></div></div>
                </article>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <script src="assets/negocios-lista.js?v=<?= $jsV ?>"></script>
    <?php pie_dashboard(); ?>
