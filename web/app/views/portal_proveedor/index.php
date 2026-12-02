<?php
/**
 * Vista de app/Controllers/PortalProveedorController::index().
 * Variables disponibles: $usuario, $proveedor, $negocios, $productos.
 *
 * Layout PROPIO (no cabecera_dashboard/pie_dashboard — ver el controlador):
 * esta es la única pantalla que ve una cuenta externa (rol='representante'),
 * así que no comparte el menú ni el resto del dashboard de la casa. Reusa
 * .franja/.topbar/.main/.main-scroll de assets/estilo.css (genéricas, no
 * dependen de .app/.sidebar) para que se vea igual de prolijo.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Catálogo de <?= e($proveedor['nombre']) ?> · Minimark</title>
    <?php $cssV = @filemtime(__DIR__ . '/../../../assets/estilo.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/estilo.css?v=<?= $cssV ?>">
</head>
<body>
    <div class="franja"></div>
    <header class="topbar topbar-portal">
        <h1><?= e($proveedor['nombre']) ?><span class="topbar-sub">Portal de proveedor · Minimark</span></h1>
        <div class="topbar-acciones">
            <a class="btn sm gris" href="portal_proveedor_clave.php">Cambiar mi contraseña</a>
            <a class="btn sm gris" href="logout.php">Cerrar sesión</a>
        </div>
    </header>
    <div class="main">
      <div class="main-scroll">
        <div class="contenido">
            <div class="panel">
                <h2 class="panel-titulo">Tu catálogo</h2>
                <p class="texto-tenue">
                    Hola <?= e($usuario['nombre'] ?: $proveedor['nombre']) ?>. Acá ves los productos
                    de <?= e($proveedor['nombre']) ?> que Minimark tiene registrados<?= $negocios
                        ? ' en ' . e(implode(' y ', array_column($negocios, 'nombre'))) . '.'
                        : '.' ?>
                </p>

                <?php if ($productos): ?>
                <div class="campo campo-busqueda">
                    <input type="text" id="buscarProducto" autocomplete="off"
                           placeholder="Buscar por nombre o código...">
                </div>
                <div class="productos-grid" id="tablaProductosProveedor">
                    <?php foreach ($productos as $p): ?>
                        <div class="producto-card">
                            <div class="producto-nombre"><?= e($p['nombre']) ?></div>
                            <div class="producto-chips">
                                <span class="producto-chip">Cód. <?= e($p['codigo']) ?></span>
                                <?php if ($p['codigo_proveedor']): ?>
                                    <span class="producto-chip chip-propio">Tu código: <?= e($p['codigo_proveedor']) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                    <p class="vacio">Todavía no tienes productos asignados. Habla con Minimark para que te los asignen.</p>
                <?php endif; ?>
            </div>
        </div>
        <div class="footer-texto">Minimark · Plataforma de gestión</div>
      </div>
    </div>
    <div class="franja-azul"></div>
    <?php if ($productos): ?>
    <script>
      // Buscador simple en el cliente: la lista de un proveedor es acotada,
      // no hace falta ir al servidor (a diferencia del buscador de Compras,
      // que filtra todo el catálogo).
      (function () {
        var input = document.getElementById('buscarProducto');
        var tarjetas = document.querySelectorAll('#tablaProductosProveedor .producto-card');
        input.addEventListener('input', function () {
          var q = input.value.trim().toLowerCase();
          tarjetas.forEach(function (tarjeta) {
            tarjeta.hidden = q !== '' && tarjeta.textContent.toLowerCase().indexOf(q) === -1;
          });
        });
      })();
    </script>
    <?php endif; ?>
</body>
</html>
