<?php
/**
 * Vista de app/Controllers/AvisosController::index().
 * Variables disponibles: $usuario, $avisos, $negocios, $filtros, $msg.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$TIPO_LABEL = ['inmediato' => 'Inmediato', 'programado' => 'Programado', 'recurrente' => 'Recurrente'];
$COLOR_LABEL = [
    'amarillo' => 'Amarillo', 'azul' => 'Azul', 'verde' => 'Verde',
    'naranjo' => 'Naranjo', 'rojo' => 'Rojo', 'morado' => 'Morado',
];
?>
<?php cabecera_dashboard($usuario, 'avisos', 'Avisos'); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('avisos') ?></span>
                <h2>Recordatorios y avisos</h2>
            </div>
            <div class="cab-modulo-der">
                <a class="btn-pastilla btn-pastilla-verde" href="aviso_form.php">
                    <?= icono('avisos') ?> Nuevo aviso
                </a>
            </div>
        </div>

        <?php if ($msg === 'guardado'): ?>
            <div class="aviso-flash flash-ok">Aviso guardado.</div>
        <?php endif; ?>

        <?php $filtrosActivos = ($filtros['texto'] !== '' || $filtros['negocio_id'] !== 0
                                  || $filtros['tipo_envio'] !== '' || $filtros['estado'] !== ''); ?>
        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form class="filtros" method="get">
                <div class="campo campo-busqueda">
                    <label>Buscar</label>
                    <input type="text" name="q" value="<?= e($filtros['texto']) ?>"
                           placeholder="Título o mensaje">
                </div>
                <div class="campo campo-medio">
                    <label>Negocio</label>
                    <select name="negocio">
                        <option value="0">Todos</option>
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>" <?= $filtros['negocio_id'] === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo campo-medio">
                    <label>Tipo de envío</label>
                    <select name="tipo">
                        <option value="">Todos</option>
                        <?php foreach ($TIPO_LABEL as $clave => $txt): ?>
                            <option value="<?= $clave ?>" <?= $filtros['tipo_envio'] === $clave ? 'selected' : '' ?>><?= $txt ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="campo campo-medio">
                    <label>Estado</label>
                    <select name="estado">
                        <option value="">Todos</option>
                        <option value="activo" <?= $filtros['estado'] === 'activo' ? 'selected' : '' ?>>Activos</option>
                        <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
                    </select>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Buscar</button>
                    <a class="btn gris" href="avisos.php">Limpiar</a>
                </div>
            </form>
        </div>
        <script>
          (function () {
            var panel = document.getElementById('panelFiltros');
            var btn = document.getElementById('btnToggleFiltros');
            if (!panel || !btn) return;
            btn.addEventListener('click', function () {
              var abierto = !panel.classList.contains('colapsado');
              panel.classList.toggle('colapsado', abierto);
              btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
            });
          })();
        </script>

        <div class="resumen"><span><?= count($avisos) ?> aviso(s)</span></div>

        <div class="tabla-wrap tabla-avisos">
            <table>
                <thead>
                    <tr>
                        <th>Título</th>
                        <th class="col-ocultar-movil">Tipo de envío</th>
                        <th class="col-ocultar-movil">Negocios</th>
                        <th class="col-ocultar-movil">Días y horarios programados</th>
                        <th class="col-nowrap">Duración</th>
                        <th>Estado</th>
                        <th class="col-ocultar-movil col-nowrap">Última modificación</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$avisos): ?>
                    <tr><td class="vacio" colspan="8">No hay avisos con esos filtros. Crea el primero con "+ Nuevo aviso".</td></tr>
                <?php else: foreach ($avisos as $a): ?>
                    <tr<?= $a['activo'] ? '' : ' class="fila-inactiva"' ?>>
                        <td>
                            <span class="chip-color-aviso pat-<?= e($a['color']) ?>" title="<?= $COLOR_LABEL[$a['color']] ?? $a['color'] ?>"></span>
                            <?= e($a['titulo']) ?>
                            <?php if (!$a['activo']): ?><span class="badge-inactivo">Inactivo</span><?php endif; ?>
                        </td>
                        <td class="col-ocultar-movil"><?= $TIPO_LABEL[$a['tipo_envio']] ?? $a['tipo_envio'] ?></td>
                        <td class="col-ocultar-movil"><?= e($a['negocios_texto']) ?></td>
                        <td class="col-ocultar-movil"><?= e($a['horarios_texto']) ?></td>
                        <td class="col-nowrap"><?= (int)$a['duracion_min'] ?> min</td>
                        <td><?= $a['activo'] ? 'Activo' : 'Inactivo' ?></td>
                        <td class="col-ocultar-movil col-nowrap"><?= hace_tiempo($a['actualizado_en']) ?></td>
                        <td>
                            <span class="acciones-fila">
                                <a class="btn-icono" href="aviso_form.php?id=<?= (int)$a['id'] ?>"
                                   title="Editar" aria-label="Editar"><?= icono('lapiz') ?></a>
                                <form method="post" class="inline-form">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="accion" value="toggle_activo">
                                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                    <input type="hidden" name="nuevo" value="<?= $a['activo'] ? '0' : '1' ?>">
                                    <button class="btn-icono" type="submit"
                                            title="<?= $a['activo'] ? 'Desactivar' : 'Activar' ?>"
                                            aria-label="<?= $a['activo'] ? 'Desactivar' : 'Activar' ?>"><?= icono('activar') ?></button>
                                </form>
                                <button type="button" class="btn-icono" title="Eliminar" aria-label="Eliminar"
                                        onclick="pedirEliminarAviso(<?= (int)$a['id'] ?>, '<?= e(addslashes($a['titulo'])) ?>')">
                                    <?= icono('basurero') ?>
                                </button>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Confirmación de borrado personalizada (mismo molde que los modales de caja.php) -->
        <div class="modal-fondo" id="eliminarAvisoFondo" hidden></div>
        <section class="modal-confirmar" id="modalEliminarAviso" hidden aria-label="Eliminar aviso">
            <div class="modal-confirmar-icono rojo"><?= icono('basurero') ?></div>
            <h2>Eliminar aviso</h2>
            <p class="modal-confirmar-ayuda">
                ¿Eliminar el aviso "<strong id="eliminarAvisoTitulo"></strong>"? Esta acción no se puede deshacer.
            </p>
            <form method="post" id="formEliminarAviso">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="eliminar">
                <input type="hidden" name="id" id="eliminarAvisoId" value="">
                <div class="modal-confirmar-btns">
                    <button type="button" class="btn gris" id="btnCancelarEliminarAviso">Cancelar</button>
                    <button type="submit" class="btn peligro">Eliminar</button>
                </div>
            </form>
        </section>
        <script>
          (function () {
            var fondo = document.getElementById('eliminarAvisoFondo');
            var modal = document.getElementById('modalEliminarAviso');
            var campoId = document.getElementById('eliminarAvisoId');
            var campoTitulo = document.getElementById('eliminarAvisoTitulo');

            window.pedirEliminarAviso = function (id, titulo) {
              campoId.value = id;
              campoTitulo.textContent = titulo;
              fondo.hidden = false;
              modal.hidden = false;
            };
            function cerrar() { fondo.hidden = true; modal.hidden = true; }
            document.getElementById('btnCancelarEliminarAviso').addEventListener('click', cerrar);
            fondo.addEventListener('click', cerrar);
            document.addEventListener('keydown', function (ev) {
              if (ev.key === 'Escape' && !modal.hidden) cerrar();
            });
          })();
        </script>
    </div>
    <?php pie_dashboard(); ?>
