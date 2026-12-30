<?php
/**
 * Vista de app/Controllers/PortalProveedorController::clave().
 * Variables disponibles: $usuario, $error, $aviso.
 *
 * Mismo layout propio que portal_proveedor/index.php (sin dashboard/sidebar):
 * pantalla chica, pensada primero para celular.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cambiar mi contraseña · Minimark</title>
    <?php $cssV = @filemtime(__DIR__ . '/../../../assets/estilo.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/estilo.css?v=<?= $cssV ?>">
</head>
<body>
    <div class="franja"></div>
    <header class="topbar topbar-portal">
        <h1>Cambiar mi contraseña<span class="topbar-sub">Portal de proveedor · Minimark</span></h1>
        <div class="topbar-acciones">
            <a class="btn sm gris" href="portal_proveedor.php">Volver al catálogo</a>
            <a class="btn sm gris" href="logout.php">Cerrar sesión</a>
        </div>
    </header>
    <div class="main">
      <div class="main-scroll">
        <div class="contenido">
            <div class="panel panel-angosto">
                <h2 class="panel-titulo">Tu contraseña</h2>
                <p class="texto-tenue">
                    Si la olvidas, pídele a Minimark que te la cambien desde Proveedores —
                    por ahora no hay recuperación por correo.
                </p>

                <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
                <?php if ($aviso): ?><div class="aviso-flash flash-ok"><?= e($aviso) ?></div><?php endif; ?>

                <form method="post" autocomplete="off">
                    <?= campo_csrf() ?>
                    <div class="campo">
                        <label>Contraseña actual</label>
                        <input type="password" name="clave_actual" class="campo-clave" required autocomplete="current-password" autofocus>
                    </div>
                    <div class="campo">
                        <label>Nueva contraseña</label>
                        <input type="password" name="clave_nueva" class="campo-clave" required minlength="6" autocomplete="new-password">
                    </div>
                    <div class="campo">
                        <label>Confirmar nueva contraseña</label>
                        <input type="password" name="clave_confirmar" class="campo-clave" required minlength="6" autocomplete="new-password">
                    </div>
                    <div class="campo campo-check">
                        <label>
                            <input type="checkbox" id="chkMostrarClaves">
                            Mostrar contraseñas
                        </label>
                    </div>
                    <p class="campo-ayuda">Mínimo 6 caracteres.</p>
                    <button class="btn" type="submit">Actualizar contraseña</button>
                </form>
            </div>
        </div>
        <div class="footer-texto">Minimark · Plataforma de gestión</div>
      </div>
    </div>
    <div class="franja-azul"></div>
    <script>
      // Un solo interruptor para las 3 contraseñas a la vez (más simple en
      // celular que un ícono por campo).
      (function () {
        var chk = document.getElementById('chkMostrarClaves');
        var campos = document.querySelectorAll('.campo-clave');
        chk.addEventListener('change', function () {
          campos.forEach(function (c) { c.type = chk.checked ? 'text' : 'password'; });
        });
      })();
    </script>
</body>
</html>
