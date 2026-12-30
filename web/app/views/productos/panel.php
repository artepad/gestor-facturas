<?php
/**
 * Vista de app/Controllers/ProductosController::panel().
 * Variables disponibles: $usuario, $negocios, $negocioId, $mensaje, $ultima,
 * $totalP, $historial, $nombreNegocio.
 *
 * Esta pantalla es el sub-panel de "Cargar Excel / Vaciar catálogo" del
 * módulo Productos (se llega acá desde productos.php, que es la puerta de
 * entrada del módulo desde 2026-11-18). El buscador "Buscar y editar" que
 * vivía acá se sacó: productos.php ya lo hace mejor (con ventas, auditoría,
 * filtros y paginación).
 *
 * Muestra cantidad de productos y fecha de la última importación de Excel,
 * en texto neutral (sin aviso de "desactualizado": el catálogo se mantiene
 * al día editando productos uno a uno, no solo con cargas de Excel) e
 * incluye salvaguardas contra el borrado accidental.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'productos', 'Cargar / actualizar catálogo'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('subir') ?></span>
                <h2>Cargar / actualizar catálogo</h2>
            </div>
            <div class="cab-modulo-der">
                <a class="btn gris" href="productos.php">Volver</a>
            </div>
        </div>

        <?php if (!$negocios): ?>
            <div class="panel"><p class="texto-ayuda">No tienes negocios asignados. Pídele a un administrador que te asigne uno.</p></div>
        <?php else: ?>

        <?php if ($mensaje): ?>
            <div class="aviso-flash <?= $mensaje['tipo'] === 'ok' ? 'flash-ok' : 'flash-error' ?>">
                <?= h($mensaje['texto']) ?>
            </div>
        <?php endif; ?>

        <!-- Selector de negocio -->
        <?php if (count($negocios) > 1): ?>
        <form method="get" class="selector-negocio">
            <label for="negocio">Negocio:</label>
            <select name="negocio" id="negocio" onchange="this.form.submit()">
                <?php foreach ($negocios as $n): ?>
                    <option value="<?= (int)$n['id'] ?>" <?= (int)$n['id'] === $negocioId ? 'selected' : '' ?>>
                        <?= h($n['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
        <?php endif; ?>

        <!-- Estado de la base de datos (informativo, sin aviso de antigüedad) -->
        <div class="panel">
            <div class="bd-estado">
                <div class="bd-estado-txt">
                    <strong><?= (int)$totalP ?> producto<?= $totalP === 1 ? '' : 's' ?> en el catálogo</strong>
                    <span class="bd-sub">
                        <?php if ($totalP > 0 && !empty($ultima['cargado_en'])): ?>
                            Última importación de Excel: <?= h(date('d-m-Y H:i', strtotime($ultima['cargado_en']))) ?>
                            <?php if (!empty($ultima['usuario_nombre'])): ?> por <?= h($ultima['usuario_nombre']) ?><?php endif; ?>
                        <?php elseif ($totalP > 0): ?>
                            Todavía no se ha hecho ninguna importación de Excel.
                        <?php else: ?>
                            Sube un Excel de Eleventa para crear el catálogo de <?= h($nombreNegocio) ?>.
                        <?php endif; ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Cargar nuevo Excel -->
        <div class="panel">
            <h2 class="panel-titulo">Cargar / actualizar base de datos</h2>
            <p class="texto-ayuda">Sube el archivo Excel (<strong>.xlsx</strong>, el formato propio del sistema
                o uno viejo de Eleventa). Antes de tocar la base de datos vas a ver una
                <strong>vista previa</strong> con lo que va a pasar (productos nuevos, actualizados, sin
                cambios, categorías/proveedores nuevos, cambios de estado) — recién ahí confirmas o
                descartas. Nunca borra productos que falten en el archivo. Si el mismo código ya tiene
                datos distintos en el otro negocio, usa "Unificar catálogos" en vez de subir el Excel
                directo, para decidir cuál dato dejar.
                <strong>Los costos deben venir netos (sin IVA)</strong>: si tu archivo los trae con IVA,
                deja vacía esa columna.</p>

            <form method="post" enctype="multipart/form-data">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="cargar">
                <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                <div class="bd-carga">
                    <input type="file" name="archivo" id="archivo" accept=".xlsx" required>
                    <button class="btn" type="submit">Subir y revisar</button>
                </div>
            </form>
        </div>

        <!-- Historial (oculto por defecto, en acordeón) -->
        <?php if ($historial): ?>
        <details class="panel acordeon">
            <summary class="acordeon-titulo">
                <span>Historial de importaciones</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <div class="tabla-wrap">
                <table>
                    <thead><tr>
                        <th>Fecha</th><th>Archivo</th><th class="col-num">Filas</th>
                        <th class="col-num">Nuevos</th><th class="col-num">Actualizados</th>
                        <th class="col-num">Sin cambios</th><th>Estado</th><th>Subido por</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($historial as $c): ?>
                        <tr>
                            <td><?= h(date('d-m-Y H:i', strtotime($c['creado_en']))) ?></td>
                            <td><?= h($c['archivo_nombre'] ?: '—') ?></td>
                            <td class="col-num"><?= (int)$c['total_filas'] ?></td>
                            <td class="col-num"><?= (int)$c['total_nuevos'] ?></td>
                            <td class="col-num"><?= (int)$c['total_actualizados'] ?></td>
                            <td class="col-num"><?= (int)$c['total_sin_cambios'] ?></td>
                            <td>
                                <span class="mov-badge badge-estado <?= $c['estado'] === 'aplicada' ? 'mov-abono' : '' ?>">
                                    <?= ['revisando' => 'En revisión', 'aplicada' => 'Aplicada', 'descartada' => 'Descartada'][$c['estado']] ?? $c['estado'] ?>
                                </span>
                            </td>
                            <td><?= h($c['creado_por_nombre'] ?: '—') ?></td>
                            <td><a class="btn sm gris" href="herramienta_productos.php?id=<?= (int)$c['id'] ?>">Ver</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <?php endif; ?>

        <!-- Zona de peligro -->
        <?php if ($totalP > 0): ?>
        <div class="panel zona-peligro">
            <h2 class="panel-titulo">Zona de peligro</h2>
            <p class="texto-ayuda">Vaciar el catálogo de <strong><?= h($nombreNegocio) ?></strong> elimina sus
                <?= (int)$totalP ?> productos. El Gestor de Etiquetas dejará de encontrarlos hasta que vuelvas a
                cargar un Excel. Para confirmar, escribe <strong>ELIMINAR</strong>.</p>
            <form method="post" onsubmit="return confirm('¿Seguro que quieres vaciar el catálogo de este negocio?')">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="vaciar">
                <input type="hidden" name="negocio_id" value="<?= $negocioId ?>">
                <div class="bd-carga">
                    <input type="text" name="confirmar" id="confirmar" placeholder="Escribe ELIMINAR"
                           autocomplete="off">
                    <button class="btn peligro" type="submit" id="btnVaciar" disabled>Vaciar catálogo</button>
                </div>
            </form>
        </div>
        <script>
          (function () {
            var c = document.getElementById('confirmar');
            var b = document.getElementById('btnVaciar');
            if (c && b) c.addEventListener('input', function () { b.disabled = c.value.trim() !== 'ELIMINAR'; });
          })();
        </script>
        <?php endif; ?>

        <?php endif; /* hay negocios */ ?>
    </div>
    <?php pie_dashboard(); ?>
