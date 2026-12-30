<?php
/** Una página de "Mis reportes". Variables: $reportes, $pagina, $hayMas. */
require_once __DIR__ . '/_comun.php';
use App\Models\Reporte;
?>
<?php if (!$reportes && $pagina === 1): ?>
    <div class="rp-vacio"><?= icono('reportes') ?><strong>Aún no has enviado reportes</strong>
        <span>Cuando envíes uno, aquí verás su estado y la respuesta.</span></div>
<?php endif; ?>
<?php foreach ($reportes as $r): ?>
    <details class="rp-item">
        <summary>
            <span class="rp-item-txt">
                <strong><?= e($r['descripcion']) ?></strong>
                <small><?= Reporte::numero((int)$r['id']) ?> · <?= e(Reporte::nombreModulo($r['modulo'])) ?> · <?= rp_fecha($r['creado_en']) ?></small>
            </span>
            <span class="rp-item-der"><?= rp_estado($r['estado']) ?>
                <?php if ($r['respuesta']): ?><small class="rp-respondido">Con respuesta</small><?php endif; ?></span>
        </summary>
        <div class="rp-item-cuerpo">
            <?= rp_tipo($r['tipo']) ?>
            <p class="rp-texto"><?= e($r['descripcion']) ?></p>
            <?= rp_galeria($r['imagenes']) ?>
            <?php if ($r['respuesta']): ?>
                <div class="rp-respuesta"><strong>Respuesta del administrador</strong><p class="rp-texto"><?= e($r['respuesta']) ?></p></div>
            <?php endif; ?>
        </div>
    </details>
<?php endforeach; ?>
<?php if ($hayMas): ?><button type="button" class="rp-btn rp-mas" data-rp-a="mas" data-p="<?= $pagina + 1 ?>">Ver anteriores</button><?php endif; ?>
