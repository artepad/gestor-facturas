<?php
/**
 * Detalle de un reporte (ReportesController::ficha(), solo admin). Variables: $usuario, $r,
 * $imagenes, $historial, $texto (el que se copia para Claude), $errorForm, $flashOk.
 */
use App\Models\Reporte;

require_once __DIR__ . '/_comun.php';
$id = (int)$r['id'];
$acciones = ['creado' => ['agregar', 'Reporte recibido'], 'estado' => ['reloj', 'Cambió el estado'], 'reabierto' => ['volver', 'Reabrió el reporte'],
    'solucionado' => ['escudo', 'Marcó como solucionado'], 'descartado' => ['basurero', 'Descartó el reporte'],
    'prioridad' => ['meta', 'Cambió la prioridad'], 'respuesta' => ['correo', 'Respondió'], 'nota' => ['candado', 'Actualizó las anotaciones privadas']];
$datosTecnicos = array_filter(['Página' => $r['pagina'], 'Dispositivo' => $r['dispositivo'], 'Sistema operativo' => $r['sistema'],
    'Navegador' => $r['navegador'], 'Resolución' => $r['resolucion'], 'Versión de Minimark' => $r['version']]);
?>
<?php cabecera_dashboard($usuario, 'reportes', 'Reporte ' . Reporte::numero($id)); ?>
    <?= rp_css() ?>
    <div class="contenido rp-admin">
        <div class="cab-modulo modulo-azul">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reportes') ?></span>
                <h2>Reporte <?= Reporte::numero($id) ?></h2>
            </div>
            <div class="cab-modulo-der">
                <a class="btn gris" href="reportes.php" data-rp-volver>Volver</a>
                <button type="button" class="btn-pastilla btn-pastilla-azul" data-rp-copiar><?= icono('ia') ?> <span>Copiar para Claude</span></button>
            </div>
        </div>
        <?php if ($flashOk): ?><div class="aviso-flash flash-ok"><?= e($flashOk) ?></div><?php endif; ?>
        <?php if ($errorForm): ?><div class="aviso-flash flash-error"><?= e($errorForm) ?></div><?php endif; ?>
        <div class="aviso-flash flash-ok" role="status" data-rp-copiado hidden>Texto copiado: pégalo en Claude.<?= $imagenes ? ' Las imágenes se descargan y adjuntan aparte.' : '' ?>
            <a href="#" data-rp-vertexto>Ver el texto</a></div>

        <div class="rp-ficha">
            <div class="rp-col">
                <section class="rp-tarjeta rp-sec">
                    <div class="rp-ficha-cab"><?= rp_tipo($r['tipo']) ?> <?= rp_prioridad((int)$r['prioridad']) ?> <?= rp_estado($r['estado']) ?></div>
                    <p class="rp-texto rp-original"><?= e($r['descripcion']) ?></p>
                    <dl class="rp-datos">
                        <div><dt>Módulo</dt><dd><?= e(Reporte::nombreModulo($r['modulo'])) ?></dd></div>
                        <div><dt>Enviado por</dt><dd><?= e($r['usuario_nombre']) ?></dd></div>
                        <div><dt>Fecha</dt><dd><?= rp_fecha($r['creado_en']) ?></dd></div>
                        <div><dt>Negocio</dt><dd><?= e($r['negocio_nombre'] ?? '—') ?></dd></div>
                        <?php if ($r['caja']): ?><div><dt>Caja</dt><dd><?= e($r['caja']) ?></dd></div><?php endif; ?>
                    </dl>
                </section>

                <?php if ($imagenes): ?>
                <section class="rp-tarjeta rp-sec">
                    <h3>Imágenes</h3>
                    <div class="rp-galeria" data-rp-galeria>
                        <?php foreach ($imagenes as $n => $i): $u = 'reporte_imagen.php?id=' . (int)$i['id']; ?>
                            <figure>
                                <a class="rp-mini" href="<?= $u ?>" target="_blank" data-rp-ver title="Ampliar"><img src="<?= $u ?>" alt="Imagen <?= $n + 1 ?>" loading="lazy"></a>
                                <a class="rp-descargar" href="<?= $u ?>&descargar=1"><?= icono('bajar') ?> Descargar</a>
                            </figure>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <?php if ($datosTecnicos): ?>
                <section class="rp-tarjeta rp-sec">
                    <h3>Datos técnicos</h3>
                    <dl class="rp-datos"><?php foreach ($datosTecnicos as $k => $v): ?><div><dt><?= e($k) ?></dt><dd><?= e($v) ?></dd></div><?php endforeach; ?></dl>
                </section>
                <?php endif; ?>

                <section class="rp-tarjeta rp-sec">
                    <h3>Historial</h3>
                    <ol class="rp-historial">
                        <?php foreach ($historial as $h): [$ic, $que] = $acciones[$h['accion']] ?? ['reloj', $h['accion']]; ?>
                            <li><span class="rp-h-ic"><?= icono($ic) ?></span>
                                <div><strong><?= e($que) ?></strong><?php if ($h['detalle']): ?><p class="rp-texto"><?= e($h['detalle']) ?></p><?php endif; ?>
                                <small><?= e($h['usuario_nombre']) ?> · <?= rp_fecha($h['creado_en']) ?></small></div></li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            </div>

            <form class="rp-tarjeta rp-sec rp-gestion" method="post" action="reporte.php?id=<?= $id ?>">
                <?= campo_csrf() ?>
                <h3>Gestión</h3>
                <div class="rp-dos">
                    <label class="rp-campo"><span class="rp-lbl">Estado</span>
                        <select name="estado"><?php foreach (Reporte::ESTADOS as $k => $v): ?><option value="<?= $k ?>" <?= $r['estado'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
                    <label class="rp-campo"><span class="rp-lbl">Prioridad</span>
                        <select name="prioridad"><?php foreach (Reporte::PRIORIDADES as $k => $v): ?><option value="<?= $k ?>" <?= (int)$r['prioridad'] === $k ? 'selected' : '' ?>><?= ['', '🔴', '🟠', '🔵', '⚪'][$k] . ' ' . e($v) ?></option><?php endforeach; ?></select></label>
                </div>
                <label class="rp-campo"><span class="rp-lbl">Respuesta para la vendedora</span>
                    <textarea name="respuesta" rows="4" maxlength="<?= Reporte::MAX_TEXTO ?>" placeholder="La verá en «Mis reportes»."><?= e($r['respuesta'] ?? '') ?></textarea></label>
                <label class="rp-campo rp-privado"><span class="rp-lbl"><?= icono('candado') ?> Anotaciones privadas</span>
                    <textarea name="notas" rows="4" maxlength="<?= Reporte::MAX_TEXTO ?>"><?= e($r['notas_privadas'] ?? '') ?></textarea>
                    <small>Solo las ven los administradores. No se copian para Claude.</small></label>
                <button class="rp-enviar">Guardar cambios</button>
            </form>
        </div>
    </div>

    <dialog class="rp-dialogo rp-dialogo-texto" data-rp-dialogo>
        <div class="rp-dialogo-cab"><h2>Texto para Claude</h2><button type="button" data-rp-cerrar aria-label="Cerrar">×</button></div>
        <p data-rp-manual hidden>Tu navegador no permitió copiar solo. Presiona Ctrl + C para copiar el texto seleccionado.</p>
        <textarea readonly data-rp-prompt rows="18"><?= e($texto) ?></textarea>
    </dialog>
    <?= rp_js() ?>
    <?php pie_dashboard(); ?>
