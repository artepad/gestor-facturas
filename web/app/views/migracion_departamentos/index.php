<?php
/**
 * Vista de app/Controllers/MigracionDepartamentosController::index().
 * Variables disponibles: $usuario, $error, $resultado, $previa (ver
 * Compra::vistaPreviaMigracionDepartamentos()).
 *
 * Herramienta de UNA SOLA VEZ (ver web/CLAUDE.md, decisión del dueño
 * 2026-11-22): no es una pantalla de uso recurrente, arregla datos ya
 * existentes. Mismo criterio de "solo admin" + confirmación explícita que
 * "Vaciar catálogo" (app/views/productos/panel.php, .zona-peligro).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'productos', 'Migrar departamentos a proveedores'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-turquesa">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('productos') ?></span>
                <h2>Migrar departamentos a proveedores</h2>
            </div>
            <a class="btn gris" href="compras.php">Volver</a>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>

        <?php if ($resultado): ?>
            <div class="panel exito">
                <h2 class="panel-titulo">Migración aplicada</h2>
                <ul>
                    <li>Proveedores nuevos creados: <strong><?= (int)$resultado['proveedoresCreados'] ?></strong></li>
                    <li>Proveedores ya existentes que se reutilizaron (sin duplicar): <strong><?= (int)$resultado['proveedoresReutilizados'] ?></strong></li>
                    <li>Productos asociados a un proveedor: <strong><?= (int)$resultado['productosAsociados'] ?></strong></li>
                    <li>Productos con el departamento limpiado (sin proveedor): <strong><?= (int)$resultado['productosLimpiados'] ?></strong></li>
                    <li>Productos eliminados (Frutas/Verduras): <strong><?= (int)$resultado['productosEliminados'] ?></strong></li>
                </ul>
                <p class="texto-ayuda">Puedes revisar los proveedores nuevos en
                   <a href="compras.php">Compras → Proveedores</a>, o abrir cualquier producto migrado en
                   <a href="productos.php">Productos</a> para confirmar que conservó su código, nombre y precios.</p>
            </div>
        <?php elseif (!$previa['hayAlgoQueMigrar']): ?>
            <div class="panel exito">
                <h2 class="panel-titulo">No hay nada pendiente por migrar</h2>
                <p class="texto-ayuda">Ya no quedan departamentos que correspondan a esta migración. Si esto es
                   justo después de confirmarla, es la señal de que se aplicó correctamente.</p>
            </div>
        <?php else: ?>

            <div class="panel">
                <h2 class="panel-titulo">Qué haría esta migración ahora mismo</h2>
                <p class="texto-ayuda">Se recalcula en vivo contra el catálogo actual cada vez que abres esta
                   página — no son números guardados de antes.</p>
                <div class="resumen-migracion">
                    <div><strong><?= count($previa['crear']) ?></strong><span>proveedores a crear</span></div>
                    <div><strong><?= (int)$previa['totalCrear'] ?></strong><span>productos a asociar</span></div>
                    <div><strong><?= (int)$previa['totalLimpiar'] ?></strong><span>productos sin proveedor (se limpia su departamento)</span></div>
                    <div><strong class="valor-rojo"><?= (int)$previa['totalEliminar'] ?></strong><span>productos a eliminar</span></div>
                </div>
                <p class="texto-ayuda">
                    Catálogo hoy: <strong><?= (int)$previa['totalCatalogoAntes'] ?></strong> productos.
                    Catálogo después de migrar: <strong><?= (int)$previa['totalCatalogoDespues'] ?></strong> productos.
                </p>
            </div>

            <div class="panel">
                <h2 class="panel-titulo">Se crearán estos <?= count($previa['crear']) ?> proveedores</h2>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr><th>Nombre (el texto que hoy aparece como departamento)</th><th class="col-num">Productos</th></tr></thead>
                        <tbody>
                        <?php foreach ($previa['crear'] as $d): ?>
                            <tr><td><?= e($d['departamento']) ?></td><td class="col-num"><?= (int)$d['n'] ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($previa['limpiar']): ?>
            <div class="panel">
                <h2 class="panel-titulo">Estos NO se convierten en proveedor (solo se limpia el departamento)</h2>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr><th>Departamento actual</th><th class="col-num">Productos</th></tr></thead>
                        <tbody>
                        <?php foreach ($previa['limpiar'] as $d): ?>
                            <tr><td><?= e($d['departamento']) ?></td><td class="col-num"><?= (int)$d['n'] ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($previa['eliminar']): ?>
            <div class="panel zona-peligro">
                <h2 class="panel-titulo">Zona de peligro: productos que se eliminan</h2>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr><th>Departamento</th><th class="col-num">Productos a eliminar</th></tr></thead>
                        <tbody>
                        <?php foreach ($previa['eliminar'] as $d): ?>
                            <tr><td><?= e($d['departamento']) ?></td><td class="col-num"><?= (int)$d['n'] ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="texto-ayuda">Ya se comprobó que ninguno de estos productos aparece en ventas, compras,
                   stock ni promociones — eliminarlos no deja nada huérfano. Las ventas ya hechas conservan su
                   nombre y precio igual, solo pierden el enlace al producto vivo.</p>
            </div>
            <?php endif; ?>

            <div class="panel">
                <h2 class="panel-titulo">Antes de confirmar: haz un respaldo</h2>
                <p class="texto-ayuda">Esto no se puede deshacer con un botón después de aplicado — la única forma
                   de volver atrás es restaurando un respaldo. En el ambiente local, corre esto en PowerShell antes
                   de continuar:</p>
                <pre class="token-box">&amp; "C:\xampp\mysql\bin\mysqldump.exe" -u root minimark_local &gt; respaldo_antes_de_migrar.sql</pre>
                <p class="texto-ayuda">(Cuando se vaya a aplicar esto en el sitio real, se usa el respaldo habitual
                   de cPanel en su lugar — no en esta ronda.)</p>
            </div>

            <div class="panel zona-peligro">
                <h2 class="panel-titulo">Confirmar y migrar</h2>
                <form method="post" onsubmit="return confirm('¿Confirmas aplicar la migración? No se puede deshacer sin un respaldo.')">
                    <?= campo_csrf() ?>
                    <label class="campo-check" style="display:flex;gap:8px;align-items:flex-start;margin-bottom:12px">
                        <input type="checkbox" name="confirmo_respaldo" id="confirmoRespaldo" value="1">
                        <span>Ya hice un respaldo de la base de datos y entiendo que esta acción no se puede deshacer sola.</span>
                    </label>
                    <div class="bd-carga">
                        <input type="text" id="confirmarTexto" placeholder="Escribe MIGRAR" autocomplete="off">
                        <button class="btn peligro" type="submit" id="btnMigrar" disabled>Confirmar y migrar</button>
                    </div>
                </form>
            </div>
            <script>
              (function () {
                var chk = document.getElementById('confirmoRespaldo');
                var txt = document.getElementById('confirmarTexto');
                var btn = document.getElementById('btnMigrar');
                function actualizar() { btn.disabled = !chk.checked || txt.value.trim() !== 'MIGRAR'; }
                chk.addEventListener('change', actualizar);
                txt.addEventListener('input', actualizar);
              })();
            </script>

        <?php endif; ?>
    </div>
    <?php pie_dashboard(); ?>
