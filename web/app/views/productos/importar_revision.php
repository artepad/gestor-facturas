<?php
/**
 * Vista de app/Controllers/ProductosController::panel() cuando hay ?id=N —
 * vista previa de una importación de catálogo (2026-12-02). Variables
 * disponibles: $usuario, $importacion, $items (nuevo|actualizado|sin_cambios
 * => filas), $error.
 *
 * $importacion['estado'] puede ser 'revisando' (todavía no se aplicó nada),
 * 'aplicada' (ya se escribió en el catálogo real) o 'descartada'.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$revisando = $importacion['estado'] === 'revisando';
$categoriasNuevas = json_decode($importacion['categorias_nuevas'] ?? '[]', true) ?: [];
$proveedoresNuevos = json_decode($importacion['proveedores_nuevos'] ?? '[]', true) ?: [];
$cambiosEstado = array_values(array_filter($items['actualizado'], fn($it) => $it['cambia_estado']));

/** Texto legible de lo que cambia en un ítem "actualizado" (core + categoría/proveedores/estado). */
$resumenCambios = function (array $it): string {
    $partes = [];
    $detalle = $it['detalle'] ? json_decode($it['detalle'], true) : null;
    if ($detalle) {
        foreach ($detalle as $campo => $d) {
            $etiqueta = ['nombre' => 'Nombre', 'precio_costo' => 'Precio costo neto',
                         'precio_venta' => 'Precio venta', 'tipo_venta' => 'Tipo de venta',
                         'precio_mayoreo' => 'Precio mayoreo'][$campo] ?? $campo;
            $antes = $d['antes'] ?? '—';
            $despues = $d['despues'] ?? '—';
            if (in_array($campo, ['precio_costo', 'precio_venta', 'precio_mayoreo'], true)) {
                $fmt = $campo === 'precio_costo' ? 'clp_costo' : 'clp';
                $antes = $antes !== null && $antes !== '—' ? $fmt($antes) : '—';
                $despues = $despues !== null && $despues !== '—' ? $fmt($despues) : '—';
            }
            $partes[] = "$etiqueta: " . e((string)$antes) . ' → ' . e((string)$despues);
        }
    }
    if ($it['cambia_categoria']) $partes[] = 'Categoría → ' . e($it['categoria'] ?: '—');
    if ($it['cambia_proveedores']) $partes[] = 'Proveedores → ' . e($it['proveedores'] ?: '—');
    if ($it['cambia_estado']) $partes[] = 'Estado → ' . ((int)$it['activo'] === 1 ? 'Activo' : 'Inactivo');
    return $partes ? implode(' · ', $partes) : '—';
};
?>
<?php cabecera_dashboard($usuario, 'productos', 'Importar catálogo'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('subir') ?></span>
                <h2>Importar catálogo</h2>
            </div>
            <div class="cab-modulo-der">
                <a class="btn gris" href="herramienta_productos.php">Volver</a>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="aviso-flash flash-error"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($importacion['estado'] === 'aplicada'): ?>
            <div class="aviso-flash flash-ok">
                <strong>Importación aplicada</strong> el <?= e(date('d-m-Y H:i', strtotime($importacion['aplicado_en']))) ?>
                <?php if ($importacion['aplicado_por_nombre']): ?>por <?= e($importacion['aplicado_por_nombre']) ?><?php endif; ?>:
                <?= (int)$importacion['total_nuevos'] ?> producto(s) nuevo(s), <?= (int)$importacion['total_actualizados'] ?> actualizado(s)
                en el catálogo compartido.
                <a href="producto_exportar.php" style="white-space:nowrap">Descargar catálogo completo (Excel)</a>
            </div>
        <?php elseif ($importacion['estado'] === 'descartada'): ?>
            <div class="aviso-flash flash-aviso">Esta importación fue descartada: no se aplicó ningún cambio al catálogo.</div>
        <?php else: ?>
            <p class="texto-ayuda">
                Archivo <strong><?= e($importacion['archivo_nombre'] ?: '—') ?></strong>. Revisa cada sección de
                abajo (se despliegan al hacer clic); el catálogo real no cambia hasta que aprietes
                "Confirmar e importar".
            </p>
            <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="aplicar_importacion">
                <button class="btn" type="submit">Confirmar e importar</button>
            </form>
            <form method="post" onsubmit="return confirm('¿Descartar esta importación? No se aplicará ningún cambio.')" style="margin-top:-12px;margin-bottom:20px">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="descartar_importacion">
                <button class="btn gris" type="submit">Descartar</button>
            </form>
        <?php endif; ?>

        <div class="ingresos-stats">
            <a href="#g-nuevo" class="stat-card stat-link t-verde">
                <span class="stat-label">Productos nuevos</span>
                <span class="stat-valor"><?= (int)$importacion['total_nuevos'] ?></span>
            </a>
            <a href="#g-actualizado" class="stat-card stat-link t-azul">
                <span class="stat-label">Actualizados</span>
                <span class="stat-valor"><?= (int)$importacion['total_actualizados'] ?></span>
            </a>
            <a href="#g-sin-cambios" class="stat-card stat-link">
                <span class="stat-label">Sin cambios</span>
                <span class="stat-valor"><?= (int)$importacion['total_sin_cambios'] ?></span>
            </a>
            <a href="#g-categorias" class="stat-card stat-link t-morado">
                <span class="stat-label">Categorías nuevas</span>
                <span class="stat-valor"><?= count($categoriasNuevas) ?></span>
            </a>
            <a href="#g-proveedores" class="stat-card stat-link t-naranjo">
                <span class="stat-label">Proveedores nuevos</span>
                <span class="stat-valor"><?= count($proveedoresNuevos) ?></span>
            </a>
            <a href="#g-estado" class="stat-card stat-link t-amarillo">
                <span class="stat-label">Cambios de estado</span>
                <span class="stat-valor"><?= count($cambiosEstado) ?></span>
            </a>
            <a href="#g-errores" class="stat-card stat-link t-rojo">
                <span class="stat-label">Filas omitidas</span>
                <span class="stat-valor"><?= (int)$importacion['total_omitidos'] ?></span>
            </a>
        </div>

        <!-- Productos nuevos -->
        <details class="panel acordeon" id="g-nuevo">
            <summary class="acordeon-titulo">
                <span>Productos nuevos (<?= count($items['nuevo']) ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($items['nuevo']): ?>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Código</th><th>Nombre</th><th class="col-num">Costo</th><th class="col-num">Venta</th>
                        <th>Categoría</th><th>Proveedores</th><th>Tipo de venta</th><th>Estado</th></tr></thead>
                    <tbody>
                    <?php foreach ($items['nuevo'] as $it): ?>
                        <tr>
                            <td class="texto-tenue"><?= e($it['codigo']) ?></td>
                            <td><?= e($it['nombre']) ?></td>
                            <td class="col-num"><?= $it['precio_costo'] !== null ? clp($it['precio_costo']) : '—' ?></td>
                            <td class="col-num"><?= $it['precio_venta'] !== null ? clp($it['precio_venta']) : '—' ?></td>
                            <td class="texto-tenue"><?= e($it['categoria'] ?: '—') ?><?= $it['categoria_nueva'] ? ' <span class="mov-badge mov-abono">nueva</span>' : '' ?></td>
                            <td class="texto-tenue"><?= e($it['proveedores'] ?: '—') ?></td>
                            <td class="texto-tenue"><?= e($it['tipo_venta'] ?: '—') ?></td>
                            <td class="texto-tenue"><?= $it['activo'] === null ? '—' : ((int)$it['activo'] === 1 ? 'Activo' : 'Inactivo') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?><p class="vacio">Ningún producto nuevo en este archivo.</p><?php endif; ?>
        </details>

        <!-- Actualizados -->
        <details class="panel acordeon" id="g-actualizado">
            <summary class="acordeon-titulo">
                <span>Productos actualizados (<?= count($items['actualizado']) ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($items['actualizado']): ?>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Código</th><th>Nombre</th><th>Qué cambia</th></tr></thead>
                    <tbody>
                    <?php foreach ($items['actualizado'] as $it): ?>
                        <tr>
                            <td class="texto-tenue"><?= e($it['codigo']) ?></td>
                            <td><?= e($it['nombre']) ?></td>
                            <td class="texto-tenue"><?= $resumenCambios($it) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?><p class="vacio">Ningún producto cambia.</p><?php endif; ?>
        </details>

        <!-- Sin cambios -->
        <details class="panel acordeon" id="g-sin-cambios">
            <summary class="acordeon-titulo">
                <span>Sin cambios (<?= count($items['sin_cambios']) ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($items['sin_cambios']): ?>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Código</th><th>Nombre</th></tr></thead>
                    <tbody>
                    <?php foreach ($items['sin_cambios'] as $it): ?>
                        <tr><td class="texto-tenue"><?= e($it['codigo']) ?></td><td><?= e($it['nombre']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?><p class="vacio">Ningún producto quedó igual.</p><?php endif; ?>
        </details>

        <!-- Categorías nuevas -->
        <details class="panel acordeon" id="g-categorias">
            <summary class="acordeon-titulo">
                <span>Categorías nuevas (<?= count($categoriasNuevas) ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($categoriasNuevas): ?>
                <p class="texto-ayuda">Se crearán al confirmar (quedan disponibles después en
                    <a href="categorias_productos.php" target="_blank" rel="noopener">Categorías de producto</a>):</p>
                <p><?php foreach ($categoriasNuevas as $c): ?><span class="mov-badge mov-abono" style="margin:0 6px 6px 0;display:inline-block"><?= e($c) ?></span><?php endforeach; ?></p>
            <?php else: ?><p class="vacio">Ninguna categoría nueva en este archivo.</p><?php endif; ?>
        </details>

        <!-- Proveedores nuevos -->
        <details class="panel acordeon" id="g-proveedores">
            <summary class="acordeon-titulo">
                <span>Proveedores nuevos (<?= count($proveedoresNuevos) ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($proveedoresNuevos): ?>
                <p class="texto-ayuda">Se crearán al confirmar, sin teléfono ni correo (se completan después
                    desde <a href="proveedores.php" target="_blank" rel="noopener">su ficha</a>):</p>
                <p><?php foreach ($proveedoresNuevos as $p): ?><span class="mov-badge mov-abono" style="margin:0 6px 6px 0;display:inline-block"><?= e($p) ?></span><?php endforeach; ?></p>
            <?php else: ?><p class="vacio">Ningún proveedor nuevo en este archivo.</p><?php endif; ?>
        </details>

        <!-- Cambios de estado -->
        <details class="panel acordeon" id="g-estado">
            <summary class="acordeon-titulo">
                <span>Cambios de estado (<?= count($cambiosEstado) ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($cambiosEstado): ?>
            <div class="tabla-wrap">
                <table>
                    <thead><tr><th>Código</th><th>Nombre</th><th>Estado nuevo</th></tr></thead>
                    <tbody>
                    <?php foreach ($cambiosEstado as $it): ?>
                        <tr>
                            <td class="texto-tenue"><?= e($it['codigo']) ?></td>
                            <td><?= e($it['nombre']) ?></td>
                            <td><span class="mov-badge badge-estado <?= (int)$it['activo'] === 1 ? 'mov-abono' : '' ?>">
                                <?= (int)$it['activo'] === 1 ? 'Activo' : 'Inactivo' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?><p class="vacio">Ningún cambio de estado en este archivo.</p><?php endif; ?>
        </details>

        <!-- Errores / omitidos -->
        <details class="panel acordeon" id="g-errores">
            <summary class="acordeon-titulo">
                <span>Filas omitidas (<?= (int)$importacion['total_omitidos'] ?>)</span>
                <span class="acordeon-chevron"><?= icono('chevron') ?></span>
            </summary>
            <?php if ($importacion['total_omitidos'] > 0): ?>
                <p class="texto-ayuda"><?= (int)$importacion['total_omitidos'] ?> fila(s) del Excel no tenían
                    código de barras y/o nombre, así que no se pueden importar — se omitieron sin afectar
                    el resto del archivo.</p>
            <?php else: ?><p class="vacio">Ninguna fila con problemas.</p><?php endif; ?>
        </details>
    </div>
    <?php pie_dashboard(); ?>
