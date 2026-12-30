<?php
/**
 * Formulario + "Mis reportes". Lo usan reportes.php (vendedoras) y la ventana del POS,
 * que lo pide por reportes_api.php?accion=ventana. El comportamiento está en assets/reportes.js.
 * Variables: $modulos, $token, $enPos.
 */
use App\Models\Reporte;

require_once __DIR__ . '/_comun.php';
?>
<div class="rp" data-rp data-token="<?= e($token) ?>" data-max="<?= Reporte::MAX_IMAGENES ?>" data-pos="<?= $enPos ? 1 : 0 ?>">
    <div class="rp-tabs" role="tablist">
        <button type="button" role="tab" aria-selected="true" data-rp-tab="nuevo">Nuevo reporte</button>
        <button type="button" role="tab" aria-selected="false" data-rp-tab="mios">Mis reportes</button>
    </div>

    <form class="rp-form" data-rp-panel="nuevo" novalidate>
        <div class="rp-tipos" role="radiogroup" aria-label="Tipo de reporte">
            <label><input type="radio" name="tipo" value="problema" checked>
                <span><?= icono('alerta') ?> Reportar problema</span></label>
            <label><input type="radio" name="tipo" value="sugerencia">
                <span><?= icono('idea') ?> Sugerir mejora</span></label>
        </div>

        <label class="rp-campo">
            <span class="rp-lbl">¿En qué parte de Minimark?</span>
            <select name="modulo">
                <?php if (!$enPos): ?><option value="">Elige una sección…</option><?php endif; ?>
                <?php foreach ($modulos as $clave => $nombre): ?>
                    <option value="<?= e($clave) ?>"><?= e($nombre) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="rp-campo">
            <span class="rp-lbl" data-rp-pregunta>¿Qué pasó?</span>
            <textarea name="descripcion" rows="4" maxlength="<?= Reporte::MAX_TEXTO ?>"></textarea>
        </label>

        <div class="rp-campo">
            <span class="rp-lbl">Imágenes <small>(opcional, hasta <?= Reporte::MAX_IMAGENES ?>)</small></span>
            <div class="rp-soltar" data-rp-soltar>
                <div class="rp-minis" data-rp-minis></div>
                <div class="rp-agregar">
                    <button type="button" class="rp-btn" data-rp-a="subir"><?= icono('imagen') ?> Subir imágenes</button>
                    <button type="button" class="rp-btn" data-rp-a="foto" hidden><?= icono('camara') ?> Tomar foto</button>
                    <small data-rp-ayuda>También puedes arrastrarlas o pegarlas con Ctrl + V.</small>
                </div>
            </div>
            <input type="file" accept="image/jpeg,image/png" multiple hidden data-rp-archivos>
            <input type="file" accept="image/jpeg,image/png" capture="environment" hidden data-rp-camara>
        </div>

        <div class="aviso-flash flash-error rp-error" role="alert" data-rp-error hidden></div>
        <button type="submit" class="rp-enviar">Enviar reporte</button>
    </form>

    <div class="rp-listo" data-rp-panel="listo" hidden>
        <span class="rp-listo-ic"><?= icono('escudo') ?></span>
        <h3 data-rp-listo tabindex="-1"></h3>
        <p>Gracias por avisar. Podrás ver el avance y la respuesta en «Mis reportes».</p>
        <div class="rp-listo-btns">
            <button type="button" class="rp-btn" data-rp-a="otro">Enviar otro</button>
            <?php if ($enPos): ?>
                <button type="button" class="rp-enviar" data-rp-a="cerrar">Volver a la venta</button>
            <?php else: ?>
                <button type="button" class="rp-enviar" data-rp-a="mios">Ver mis reportes</button>
            <?php endif; ?>
        </div>
    </div>

    <div data-rp-panel="mios" hidden></div>

    <template data-rp-iconos>
        <span data-i="cambiar"><?= icono('girar') ?></span><span data-i="quitar"><?= icono('basurero') ?></span>
    </template>
</div>
