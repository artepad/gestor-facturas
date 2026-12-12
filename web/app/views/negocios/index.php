<?php
/**
 * Vista de app/Controllers/NegociosController::index().
 * Variables disponibles: $usuario, $negocios.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'negocios', 'Negocios'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('negocios') ?></span>
                <h2>Negocios</h2>
            </div>
            <a class="btn-pastilla btn-pastilla-azul" href="negocio_form.php">
                <?= icono('negocios') ?> Crear negocio
            </a>
        </div>

        <?php if (!$negocios): ?>
            <div class="panel"><p class="vacio">
                Aún no hay negocios. Crea el primero con el botón de arriba.
            </p></div>
        <?php else: ?>
            <div class="grid-negocios">
            <?php foreach ($negocios as $n): ?>
                <div class="negocio-card <?= $n['activo'] ? '' : 'inactivo' ?>">
                    <div class="nc-cabecera">
                        <span class="h-ic"><?= icono('negocios') ?></span>
                        <div>
                            <h3><?= e($n['nombre']) ?><?php if (!$n['activo']): ?> <span class="badge-inactivo">inactivo</span><?php endif; ?></h3>
                            <div class="rut"><?= $n['rut'] ? 'RUT ' . e($n['rut']) : e($n['slug']) ?></div>
                        </div>
                    </div>

                    <?php if ($n['telefono'] || $n['direccion'] || $n['correo']): ?>
                    <div class="nc-datos">
                        <?php if ($n['telefono']): ?><div class="dato"><?= icono('telefono') ?><span><?= e($n['telefono']) ?></span></div><?php endif; ?>
                        <?php if ($n['direccion']): ?><div class="dato"><?= icono('ubicacion') ?><span><?= e($n['direccion']) ?></span></div><?php endif; ?>
                        <?php if ($n['correo']): ?><div class="dato"><?= icono('correo') ?><span><?= e($n['correo']) ?></span></div><?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="nfact">
                        <?= (int)$n['n_facturas'] ?> factura(s)
                    </div>

                    <div class="acciones">
                        <a class="btn sm" href="panel_facturas.php?negocio=<?= (int)$n['id'] ?>">Ver facturas</a>
                        <a class="btn sm gris" href="negocio_form.php?id=<?= (int)$n['id'] ?>">Editar</a>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
