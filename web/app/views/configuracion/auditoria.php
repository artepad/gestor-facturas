<?php
/**
 * Vista de app/Controllers/ConfiguracionController::auditoria().
 * Variables disponibles: $usuario, $filtros, $pagina, $porPag, $total,
 * $paginas, $filas, $modulos, $autores, $negocios.
 *
 * Visor genérico de solo lectura sobre la tabla `auditoria` (todos los
 * módulos que ya registran acciones ahí) -- no reemplaza el historial propio
 * de Productos (historial_productos.php), que sigue intacto.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

/** Clasifica una acción por su prefijo (creación/modificación/eliminación) para
 *  un color sutil, y arma una etiqueta legible a partir del nombre crudo --
 *  no hay una lista fija por módulo: nuevas acciones futuras ya caen en
 *  "neutra" sin romper nada. */
function clasificar_accion(string $accion): array
{
    $eliminacion   = ['eliminar_', 'desactivar_', 'cancelar_', 'descartar_', 'quitar_'];
    $creacion      = ['crear_', 'agregar_', 'activar_', 'abrir_', 'iniciar_', 'asignar_', 'generar_'];
    $modificacion  = ['editar_', 'actualizar_', 'renombrar_', 'cambiar_', 'modificar_', 'corregir_', 'ajustar_', 'reemplazar_', 'confirmar_'];

    $clase = 'b-gris';
    foreach ($eliminacion as $p) { if (str_starts_with($accion, $p)) { $clase = 'b-eliminada'; break 1; } }
    if ($clase === 'b-gris') foreach ($creacion as $p) { if (str_starts_with($accion, $p)) { $clase = 'b-activa'; break; } }
    if ($clase === 'b-gris') foreach ($modificacion as $p) { if (str_starts_with($accion, $p)) { $clase = 'b-naranjo'; break; } }

    $etiqueta = ucfirst(str_replace('_', ' ', $accion));
    $etiqueta = preg_replace('/\bia\b/i', 'IA', $etiqueta);

    return [$etiqueta, $clase];
}

/** Nunca mostrar algo que parezca una clave/token, aunque nada debería llegar así (defensa de más). */
function redactar_sensible(string $texto): string
{
    return preg_replace('/sk-[A-Za-z0-9_-]{8,}/', '[oculto]', $texto);
}

/** ¿El detalle es un diff de "cambios_json()" (campo => [antes, despues])? */
function es_diff_cambios($detalle): ?array
{
    if (!$detalle) return null;
    $d = json_decode($detalle, true);
    if (!is_array($d) || !$d) return null;
    foreach ($d as $c) {
        if (!is_array($c) || !array_key_exists('antes', $c) || !array_key_exists('despues', $c)) return null;
    }
    return $d;
}

function valor_diff($v): string
{
    if ($v === null || $v === '') return '—';
    if (is_bool($v)) return $v ? 'Sí' : 'No';
    return redactar_sensible((string)$v);
}

/** Arma la URL de la página N conservando los filtros. */
function url_pagina_auditoria(int $n): string
{
    $p = $_GET; $p['p'] = $n;
    return 'configuracion_auditoria.php?' . http_build_query($p);
}

$q = $filtros['q']; $modulo = $filtros['modulo']; $usuId = $filtros['usuario'];
$negocio = $filtros['negocio']; $desde = $filtros['desde']; $hasta = $filtros['hasta'];
$filtrosActivos = $q !== '' || $modulo !== '' || $usuId !== 0 || $negocio !== '' || $desde !== '' || $hasta !== '';
?>
<?php cabecera_dashboard($usuario, 'configuracion', 'Auditoría · Configuración'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-rojo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('historial') ?></span>
                <h2>Auditoría</h2>
            </div>
            <a class="btn gris" href="configuracion.php">Volver</a>
        </div>
        <p class="saludo-sub">Historial de acciones sensibles de todo el sistema, de solo lectura.</p>

        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form method="get" class="filtros">
                <div class="campo" style="flex:1 1 200px">
                    <label>Buscar</label>
                    <input type="text" name="q" value="<?= h($q) ?>" autocomplete="off"
                           placeholder="Descripción, detalle o persona" style="width:100%">
                </div>
                <div class="campo">
                    <label>Módulo</label>
                    <select name="modulo">
                        <option value="">Todos</option>
                        <?php foreach ($modulos as $m): ?>
                            <option value="<?= h($m) ?>" <?= $modulo === $m ? 'selected' : '' ?>><?= h(ucfirst($m)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Persona</label>
                    <select name="usuario">
                        <option value="0">Todas</option>
                        <?php foreach ($autores as $a): ?>
                            <option value="<?= (int)$a['usuario_id'] ?>" <?= $usuId === (int)$a['usuario_id'] ? 'selected' : '' ?>>
                                <?= h($a['usuario_nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Negocio</label>
                    <select name="negocio">
                        <option value="">Todos</option>
                        <option value="global" <?= $negocio === 'global' ? 'selected' : '' ?>>Global</option>
                        <option value="sin_especificar" <?= $negocio === 'sin_especificar' ? 'selected' : '' ?>>Sin especificar</option>
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $negocio === (string)$n['id'] ? 'selected' : '' ?>>
                                <?= h($n['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label>Desde</label>
                    <input type="date" name="desde" value="<?= h($desde) ?>">
                </div>
                <div class="campo">
                    <label>Hasta</label>
                    <input type="date" name="hasta" value="<?= h($hasta) ?>">
                </div>
                <div class="campo">
                    <label>&nbsp;</label>
                    <button class="btn" type="submit">Filtrar</button>
                </div>
                <?php if ($filtrosActivos): ?>
                <div class="campo">
                    <label>&nbsp;</label>
                    <a class="btn gris" href="configuracion_auditoria.php">Limpiar</a>
                </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="panel">
            <h2 class="panel-titulo">
                <?= number_format($total, 0, ',', '.') ?> registro<?= $total === 1 ? '' : 's' ?>
                <?php if ($paginas > 1): ?><span class="texto-tenue">· página <?= $pagina ?> de <?= $paginas ?></span><?php endif; ?>
            </h2>

            <?php if (!$filas): ?>
                <p class="vacio">
                    <?= $total === 0 && !$filtrosActivos ? 'Todavía no hay registros de auditoría.' : 'No hay registros que coincidan con el filtro.' ?>
                </p>
            <?php else: ?>
                <div class="tabla-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Cuándo</th><th>Quién</th><th>Negocio</th><th>Módulo</th><th>Acción</th><th class="col-detalle">Detalle</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($filas as $i => $f): ?>
                            <?php
                            [$etiqueta, $clase] = clasificar_accion($f['accion']);
                            $diff = es_diff_cambios($f['detalle']);
                            ?>
                            <tr>
                                <td class="hist-fecha">
                                    <span class="hf-dia"><?= h(date('d-m-Y', strtotime($f['creado_en']))) ?></span>
                                    <span class="hf-hora"><?= h(date('H:i', strtotime($f['creado_en']))) ?></span>
                                </td>
                                <td>
                                    <?php if ($f['usuario_nombre']): ?>
                                        <?= chip_usuario($f['usuario_nombre'], $f['usuario_color'], $f['usuario_nombre']) ?>
                                    <?php else: ?><span class="texto-tenue">—</span><?php endif; ?>
                                </td>
                                <td><?= chip_negocio($f['negocio_id'] ? (int)$f['negocio_id'] : null, $f['negocio_nombre'], (bool)$f['alcance_global']) ?></td>
                                <td><?= h(ucfirst($f['modulo'])) ?></td>
                                <td><span class="badge-carga <?= $clase ?>"><?= h($etiqueta) ?></span></td>
                                <td class="col-detalle">
                                    <div class="detalle-fila">
                                        <span class="detalle-resumen" title="<?= h($f['descripcion'] ?? '') ?>">
                                            <?= h($f['descripcion'] ?: '—') ?>
                                        </span>
                                        <button type="button" class="btn-ver-corte" data-detalle="detalle-<?= $i ?>">
                                            <?= icono('documento') ?> Ver
                                        </button>
                                    </div>
                                    <template id="detalle-<?= $i ?>">
                                        <dl class="modal-confirmar-datos">
                                            <div><dt>Fecha y hora</dt><dd><?= h(date('d-m-Y H:i', strtotime($f['creado_en']))) ?></dd></div>
                                            <div><dt>Usuario</dt><dd><?= h($f['usuario_nombre'] ?: '—') ?></dd></div>
                                            <div><dt>Negocio</dt><dd><?= chip_negocio($f['negocio_id'] ? (int)$f['negocio_id'] : null, $f['negocio_nombre'], (bool)$f['alcance_global']) ?></dd></div>
                                            <div><dt>Módulo</dt><dd><?= h(ucfirst($f['modulo'])) ?></dd></div>
                                            <div><dt>Acción</dt><dd><span class="badge-carga <?= $clase ?>"><?= h($etiqueta) ?></span></dd></div>
                                        </dl>
                                        <?php if ($diff): ?>
                                            <p style="margin:14px 0 4px; font-size:13.5px;"><strong>Valores anteriores y nuevos:</strong></p>
                                            <ul class="lista-cambios">
                                            <?php foreach ($diff as $campo => $c): ?>
                                                <li>
                                                    <span class="lc-campo"><?= h(ucfirst(str_replace('_', ' ', (string)$campo))) ?>:</span>
                                                    <span class="lc-antes"><?= h(valor_diff($c['antes'] ?? null)) ?></span>
                                                    <span class="lc-flecha">→</span>
                                                    <span class="lc-despues"><?= h(valor_diff($c['despues'] ?? null)) ?></span>
                                                </li>
                                            <?php endforeach; ?>
                                            </ul>
                                        <?php elseif (($f['detalle'] ?? '') !== ''): ?>
                                            <p style="margin:14px 0 0; font-size:13px; white-space:pre-wrap; color:var(--texto-sec);">
                                                <?= h(redactar_sensible((string)$f['detalle'])) ?>
                                            </p>
                                        <?php endif; ?>
                                        <p class="aud-detalle-destacado"><?= h($f['descripcion'] ?: 'Sin descripción') ?></p>
                                    </template>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($paginas > 1): ?>
                    <div class="paginacion">
                        <?php if ($pagina > 1): ?><a class="btn gris sm" href="<?= h(url_pagina_auditoria($pagina - 1)) ?>">← Anteriores</a><?php endif; ?>
                        <span class="texto-tenue">Página <?= $pagina ?> de <?= $paginas ?></span>
                        <?php if ($pagina < $paginas): ?><a class="btn gris sm" href="<?= h(url_pagina_auditoria($pagina + 1)) ?>">Siguientes →</a><?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="modal-fondo" id="modalDetalleAud" hidden>
        <div class="modal-confirmar" style="text-align:left; width:min(460px, 92vw);">
            <h2 style="margin-bottom:14px;">Detalle del registro</h2>
            <div id="modalDetalleAudCuerpo"></div>
            <div class="modal-confirmar-btns">
                <button type="button" class="btn gris" id="btnCerrarDetalleAud" style="flex:1;">Cerrar</button>
            </div>
        </div>
    </div>

    <script>
      (function () {
        var panel = document.getElementById('panelFiltros');
        var btn = document.getElementById('btnToggleFiltros');
        if (panel && btn) {
          btn.addEventListener('click', function () {
            var abierto = !panel.classList.contains('colapsado');
            panel.classList.toggle('colapsado');
            btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
          });
        }

        var modal = document.getElementById('modalDetalleAud');
        var cuerpo = document.getElementById('modalDetalleAudCuerpo');
        document.querySelectorAll('.btn-ver-corte[data-detalle]').forEach(function (b) {
          b.addEventListener('click', function () {
            var tpl = document.getElementById(b.dataset.detalle);
            cuerpo.innerHTML = '';
            cuerpo.appendChild(tpl.content.cloneNode(true));
            modal.hidden = false;
          });
        });
        var cerrar = document.getElementById('btnCerrarDetalleAud');
        if (cerrar) cerrar.addEventListener('click', function () { modal.hidden = true; });
        if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) modal.hidden = true; });
      })();
    </script>
    <?php pie_dashboard(); ?>
