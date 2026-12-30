<?php
/**
 * Vista de app/Controllers/ProductosController::categorias().
 * Variables disponibles: $usuario, $esAdmin, $categorias, $usos, $editId, $error.
 *
 * Reemplaza el texto libre de "Departamento" (ver web/CLAUDE.md, Categorías
 * de producto) — mismo patrón que "Categorías de gasto"
 * (gastos/categorias.php), adaptado: acá se busca el uso por NOMBRE, no por
 * id (productos.departamento sigue siendo texto, no categoria_id). Admin y
 * vendedor ven/crean/renombran por igual; activar/desactivar/eliminar es
 * solo admin ($esAdmin), validado también en el servidor.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'productos', 'Categorías de producto'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('categorias') ?></span>
                <h2>Categorías de producto</h2>
            </div>
            <a class="btn gris" href="productos.php">Volver</a>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= h($error) ?></div><?php endif; ?>

        <div class="panel panel-filtros colapsado" id="panelNuevaCategoria">
            <button type="button" class="panel-filtros-cab" id="btnToggleNuevaCategoria" aria-expanded="false">
                <h2>Nueva categoría</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form method="post" class="filtros">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="crear">
                <div class="campo campo-busqueda">
                    <label>Nombre</label>
                    <input type="text" name="nombre" placeholder="Ej: Bebidas" required>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Agregar</button>
                </div>
            </form>
        </div>
        <script>
          // Panel "Nueva categoría" plegable: mismo patrón que el de Filtros.
          (function () {
            var panel = document.getElementById('panelNuevaCategoria');
            var btn = document.getElementById('btnToggleNuevaCategoria');
            if (!panel || !btn) return;
            btn.addEventListener('click', function () {
              var abierto = !panel.classList.contains('colapsado');
              panel.classList.toggle('colapsado', abierto);
              btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
            });
          })();
        </script>

        <div class="tabla-wrap">
            <table class="tabla-categorias">
                <thead><tr>
                    <th>Categoría</th>
                    <th class="col-ocultar-movil">Productos</th>
                    <th>Estado</th>
                    <th class="col-accion">Acciones</th>
                </tr></thead>
                <tbody>
                <?php if (!$categorias): ?>
                    <tr><td class="vacio" colspan="4">No hay categorías. Crea la primera arriba.</td></tr>
                <?php else: foreach ($categorias as $c): $cid = (int)$c['id']; $n = $usos[$c['nombre']] ?? 0; ?>
                    <tr>
                        <td>
                            <?php if ($editId === $cid): ?>
                            <form method="post" class="inline-form" style="gap:6px">
                                <?= campo_csrf() ?>
                                <input type="hidden" name="accion" value="renombrar">
                                <input type="hidden" name="id" value="<?= $cid ?>">
                                <input type="text" name="nombre" value="<?= h($c['nombre']) ?>" required>
                                <button class="btn sm" type="submit">Guardar</button>
                                <a class="btn sm gris" href="categorias_productos.php">Cancelar</a>
                            </form>
                            <?php else: ?>
                                <?= h($c['nombre']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="col-ocultar-movil"><?= $n ?></td>
                        <td>
                            <span class="mov-badge badge-estado <?= $c['activo'] ? 'mov-abono' : '' ?>">
                                <?= $c['activo'] ? 'Activa' : 'Inactiva' ?></span>
                        </td>
                        <td class="col-accion">
                            <span class="acciones-fila">
                                <a class="btn-icono" title="Renombrar" aria-label="Renombrar"
                                   href="categorias_productos.php?editar=<?= $cid ?>"><?= icono('lapiz') ?></a>
                                <?php if ($esAdmin): ?>
                                <form method="post" class="inline-form">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="accion" value="toggle">
                                    <input type="hidden" name="id" value="<?= $cid ?>">
                                    <button class="btn-icono" type="submit"
                                            title="<?= $c['activo'] ? 'Desactivar' : 'Activar' ?>"
                                            aria-label="<?= $c['activo'] ? 'Desactivar' : 'Activar' ?>"><?= icono('activar') ?></button>
                                </form>
                                <?php if ($n === 0): ?>
                                <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar esta categoría?')">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="accion" value="eliminar">
                                    <input type="hidden" name="id" value="<?= $cid ?>">
                                    <button class="btn-icono peligro" type="submit" title="Eliminar" aria-label="Eliminar"><?= icono('basurero') ?></button>
                                </form>
                                <?php else: ?>
                                <span class="btn-icono deshabilitado"
                                      title="Tiene productos asociados; desactívala en vez de borrarla"><?= icono('basurero') ?></span>
                                <?php endif; ?>
                                <?php endif; ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php pie_dashboard(); ?>
