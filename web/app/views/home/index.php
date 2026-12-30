<?php
/**
 * Vista de app/Controllers/HomeController::index() — Inicio de administradores.
 * El tablero lo dibuja assets/inicio-admin.js con $inicio (App\Models\InicioAdmin), el
 * mismo contenido que después entrega home_datos.php para actualizarlo sin recargar.
 * Variables disponibles: $usuario, $inicio. Ver web/CLAUDE.md «Inicio del administrador».
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
$assets = dirname(__DIR__, 3) . '/assets/';
$inicial = ['nombre' => trim((string)$usuario['nombre']) ?: 'usuario', 'usuario' => (int)$usuario['id']] + $inicio;
?>
<?php cabecera_dashboard($usuario, 'home', 'Inicio'); ?>
<link rel="stylesheet" href="assets/inicio-admin.css?v=<?= @filemtime($assets . 'inicio-admin.css') ?>">
<div class="inicio">
<?php require __DIR__ . '/_iconos.php'; ?>
    <div id="tablero" class="lienzo"><noscript><p style="padding:24px 0">El Inicio necesita JavaScript. Actívalo en el navegador y vuelve a cargar la página.</p></noscript></div>
    <dialog class="dialog" id="panel" aria-labelledby="heading">
        <div class="dh">
            <button type="button" class="iconbtn" data-a="back" id="back" aria-label="Volver"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><use href="#ini-ArrowLeft"/></svg></button>
            <h2 id="heading"></h2>
            <button type="button" class="iconbtn" data-a="cerrar" id="exit" aria-label="Cerrar"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><use href="#ini-X"/></svg></button>
        </div>
        <div id="inside"></div>
    </dialog>
</div>
<script type="application/json" id="datosInicio"><?= json_encode($inicial, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="assets/inicio-admin.js?v=<?= @filemtime($assets . 'inicio-admin.js') ?>"></script>
<?php pie_dashboard(); ?>
