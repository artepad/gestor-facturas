<?php
/**
 * Vista de app/Controllers/AvisosController::formulario().
 * Variables disponibles: $usuario, $id, $aviso, $negocios, $negociosSel,
 * $horarios, $error, $titulo.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$COLOR_HEX = [
    'amarillo' => '#f1c40f', 'azul' => '#1565c0', 'verde' => '#27ae60',
    'naranjo' => '#e67e22', 'rojo' => '#dc3545', 'morado' => '#8e44ad',
];
$DIAS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

$diasExistentes = array_values(array_unique(array_map(fn($h) => (int)$h['dia_semana'], $horarios)));
$horasExistentes = array_values(array_unique(array_map(fn($h) => substr((string)$h['hora_inicio'], 0, 5), $horarios)));
if (!$horasExistentes) $horasExistentes = [''];
?>
<?php cabecera_dashboard($usuario, 'avisos', $titulo); ?>

    <div class="contenido">
        <div class="form-pagina form-pagina-ancha">
            <div class="cab-modulo modulo-verde">
                <div class="cab-modulo-tit">
                    <span class="modulo-badge"><?= icono('avisos') ?></span>
                    <h2><?= e($titulo) ?></h2>
                </div>
                <a class="btn gris" href="avisos.php">Volver</a>
            </div>

            <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>

            <div class="panel">
            <form method="post" id="formAviso">
                <?= campo_csrf() ?>

            <div class="campo">
                <label>Título</label>
                <input type="text" name="titulo" id="campoTitulo" maxlength="120" required
                       value="<?= e($aviso['titulo']) ?>" placeholder="Ej: Cierre de caja">
            </div>

            <div class="campo">
                <label>Mensaje</label>
                <textarea name="mensaje" id="campoMensaje" maxlength="500" rows="3" required
                          placeholder="Ej: Recuerda contar la caja antes de las 21:00."><?= e($aviso['mensaje']) ?></textarea>
                <p class="campo-ayuda"><span id="contadorMensaje">0</span>/500 caracteres</p>
            </div>

            <div class="campo">
                <label>Color</label>
                <input type="hidden" name="color" id="campoColor" value="<?= e($aviso['color']) ?>">
                <div class="color-paleta">
                    <?php foreach ($COLOR_HEX as $clave => $hex): ?>
                        <button type="button" class="color-chip<?= $aviso['color'] === $clave ? ' seleccionado' : '' ?>"
                                data-color="<?= $clave ?>" style="background:<?= $hex ?>"
                                title="<?= ucfirst($clave) ?>" aria-label="Usar color <?= ucfirst($clave) ?>"></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="campo" id="boxNegocios">
                <label>Negocios destinatarios</label>
                <?php if ($negocios): ?>
                <p class="campo-ayuda">
                    <button type="button" class="btn sm gris" id="btnMarcarTodos">Marcar todos</button>
                </p>
                <div class="lista-check">
                    <?php foreach ($negocios as $n): ?>
                        <label>
                            <input type="checkbox" name="negocios[]" value="<?= (int)$n['id'] ?>"
                                <?= in_array((int)$n['id'], $negociosSel, true) ? 'checked' : '' ?>>
                            <span><?= e($n['nombre']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                    <p class="campo-ayuda">Aún no hay negocios creados.</p>
                <?php endif; ?>
            </div>

            <div class="campo">
                <label>Duración visible</label>
                <select name="duracion_min" id="selDuracion">
                    <?php $duracionActual = (int)$aviso['duracion_min']; $esPersonalizada = !in_array($duracionActual, \App\Models\Aviso::DURACIONES, true); ?>
                    <?php foreach (\App\Models\Aviso::DURACIONES as $min): ?>
                        <option value="<?= $min ?>" <?= (!$esPersonalizada && $duracionActual === $min) ? 'selected' : '' ?>><?= $min ?> minuto<?= $min === 1 ? '' : 's' ?></option>
                    <?php endforeach; ?>
                    <option value="personalizado" <?= $esPersonalizada ? 'selected' : '' ?>>Personalizada...</option>
                </select>
                <input type="number" name="duracion_personalizada" id="campoDuracionPersonalizada" min="1"
                       value="<?= $esPersonalizada ? $duracionActual : '' ?>" placeholder="Minutos"
                       <?= $esPersonalizada ? '' : 'hidden' ?>>
            </div>

            <div class="campo">
                <label>Tipo de envío</label>
                <select name="tipo_envio" id="selTipoEnvio">
                    <option value="inmediato" <?= $aviso['tipo_envio'] === 'inmediato' ? 'selected' : '' ?>>Inmediato (se envía ahora)</option>
                    <option value="programado" <?= $aviso['tipo_envio'] === 'programado' ? 'selected' : '' ?>>Programado (fecha y hora exactas)</option>
                    <option value="recurrente" <?= $aviso['tipo_envio'] === 'recurrente' ? 'selected' : '' ?>>Recurrente (días y horarios fijos)</option>
                </select>
            </div>

            <div class="campo" id="bloqueProgramado" hidden>
                <label>Fecha y hora de envío</label>
                <input type="datetime-local" name="fecha_hora" id="campoFechaHora" value="<?= e($aviso['fecha_hora']) ?>">
            </div>

            <div class="campo" id="bloqueRecurrente" hidden>
                <label>Días de la semana</label>
                <div class="dias-semana" id="diasSemana">
                    <?php foreach ($DIAS as $num => $txt): ?>
                        <label class="<?= in_array($num, $diasExistentes, true) ? 'marcado' : '' ?>">
                            <input type="checkbox" name="dias[]" value="<?= $num ?>"
                                <?= in_array($num, $diasExistentes, true) ? 'checked' : '' ?>> <?= $txt ?>
                        </label>
                    <?php endforeach; ?>
                </div>

                <label>Horarios</label>
                <div class="horarios-lista" id="horariosLista">
                    <?php foreach ($horasExistentes as $hora): ?>
                        <div class="horario-fila">
                            <input type="time" name="horas[]" value="<?= e($hora) ?>">
                            <button type="button" class="btn-icono btn-quitar-horario" title="Quitar horario">✕</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="campo-ayuda">
                    <button type="button" class="btn sm gris" id="btnAgregarHorario">+ Agregar horario</button>
                </p>

                <label>Vigencia (opcional)</label>
                <div class="campo">
                    <label>Desde</label>
                    <input type="date" name="fecha_desde" value="<?= e($aviso['fecha_desde']) ?>">
                </div>
                <div class="campo">
                    <label>Hasta</label>
                    <input type="date" name="fecha_hasta" value="<?= e($aviso['fecha_hasta']) ?>">
                </div>
            </div>

            <div class="campo">
                <label class="check-inline"><input type="checkbox" name="activo" <?= $aviso['activo'] ? 'checked' : '' ?>> Aviso activo</label>
            </div>

            <div class="campo">
                <label>Vista previa (así se verá en el POS)</label>
                <div class="pos-aviso-top pat-<?= e($aviso['color']) ?>" id="vistaPreviaAviso">
                    <span><strong id="vpTitulo"><?= e($aviso['titulo']) ?: 'Título del aviso' ?></strong> <span id="vpMensaje"><?= e($aviso['mensaje']) ?: 'Mensaje del aviso.' ?></span></span>
                    <span>
                        <span class="pat-contador">1 de 1</span>
                        <button type="button" class="pat-cerrar" tabindex="-1">×</button>
                    </span>
                </div>
            </div>

            <div class="form-acciones">
                <button class="btn" type="submit"><?= $id ? 'Guardar cambios' : 'Crear aviso' ?></button>
                <a class="btn gris" href="avisos.php">Cancelar</a>
            </div>
            </form>
            </div>
        </div>
    </div>
    <script>
      (function () {
        // ---- Color ----
        var campoColor = document.getElementById('campoColor');
        var vistaPrevia = document.getElementById('vistaPreviaAviso');
        document.querySelectorAll('.color-chip').forEach(function (chip) {
          chip.addEventListener('click', function () {
            document.querySelectorAll('.color-chip').forEach(function (c) { c.classList.remove('seleccionado'); });
            this.classList.add('seleccionado');
            campoColor.value = this.dataset.color;
            vistaPrevia.className = 'pos-aviso-top pat-' + this.dataset.color;
          });
        });

        // ---- Título / mensaje en la vista previa ----
        var campoTitulo = document.getElementById('campoTitulo');
        var campoMensaje = document.getElementById('campoMensaje');
        var vpTitulo = document.getElementById('vpTitulo');
        var vpMensaje = document.getElementById('vpMensaje');
        var contadorMensaje = document.getElementById('contadorMensaje');
        function actualizarContador() { contadorMensaje.textContent = campoMensaje.value.length; }
        campoTitulo.addEventListener('input', function () { vpTitulo.textContent = this.value || 'Título del aviso'; });
        campoMensaje.addEventListener('input', function () { vpMensaje.textContent = this.value || 'Mensaje del aviso.'; actualizarContador(); });
        actualizarContador();

        // ---- Negocios: marcar todos ----
        var btnMarcarTodos = document.getElementById('btnMarcarTodos');
        if (btnMarcarTodos) {
          btnMarcarTodos.addEventListener('click', function () {
            var casillas = document.querySelectorAll('#boxNegocios input[type=checkbox]');
            var faltanAlgunas = Array.prototype.some.call(casillas, function (c) { return !c.checked; });
            casillas.forEach(function (c) { c.checked = faltanAlgunas; });
            this.textContent = faltanAlgunas ? 'Desmarcar todos' : 'Marcar todos';
          });
        }

        // ---- Duración personalizada ----
        var selDuracion = document.getElementById('selDuracion');
        var campoDuracionPersonalizada = document.getElementById('campoDuracionPersonalizada');
        selDuracion.addEventListener('change', function () {
          campoDuracionPersonalizada.hidden = this.value !== 'personalizado';
        });

        // ---- Tipo de envío: muestra/oculta programado y recurrente ----
        var selTipoEnvio = document.getElementById('selTipoEnvio');
        var bloqueProgramado = document.getElementById('bloqueProgramado');
        var bloqueRecurrente = document.getElementById('bloqueRecurrente');
        function pintarTipoEnvio() {
          bloqueProgramado.hidden = selTipoEnvio.value !== 'programado';
          bloqueRecurrente.hidden = selTipoEnvio.value !== 'recurrente';
        }
        selTipoEnvio.addEventListener('change', pintarTipoEnvio);
        pintarTipoEnvio();

        // ---- Días de la semana: resalta el chip marcado ----
        document.querySelectorAll('#diasSemana input[type=checkbox]').forEach(function (c) {
          c.addEventListener('change', function () {
            this.closest('label').classList.toggle('marcado', this.checked);
          });
        });

        // ---- Horarios: agregar / quitar filas ----
        var horariosLista = document.getElementById('horariosLista');
        document.getElementById('btnAgregarHorario').addEventListener('click', function () {
          var fila = document.createElement('div');
          fila.className = 'horario-fila';
          fila.innerHTML = '<input type="time" name="horas[]">'
            + '<button type="button" class="btn-icono btn-quitar-horario" title="Quitar horario">✕</button>';
          horariosLista.appendChild(fila);
          fila.querySelector('.btn-quitar-horario').addEventListener('click', function () { fila.remove(); });
        });
        document.querySelectorAll('.btn-quitar-horario').forEach(function (b) {
          b.addEventListener('click', function () { b.closest('.horario-fila').remove(); });
        });
      })();
    </script>
    <?php pie_dashboard(); ?>
