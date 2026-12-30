<?php
/**
 * Vista de app/Controllers/ProveedoresController::index().
 * Variables disponibles: $usuario, $error, $aviso, $q, $estado, $proveedores,
 * $negociosTodos.
 *
 * Solo el directorio (buscar, filtrar, crear) — la ficha de un proveedor
 * (sus datos, productos y representantes) vive aparte en proveedor.php /
 * proveedores/ficha.php (separación 2026-11-29, ver web/CLAUDE.md).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$filtrosActivos = $q !== '' || $estado !== '';
?>
<?php cabecera_dashboard($usuario, 'proveedores', 'Proveedores'); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('proveedores') ?></span>
                <h2>Proveedores</h2>
            </div>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($aviso): ?><div class="aviso-flash flash-ok"><?= e($aviso) ?></div><?php endif; ?>

        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Buscar</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form class="filtros" method="get">
                <div class="campo campo-busqueda">
                    <label>Nombre del proveedor</label>
                    <input type="text" name="q" value="<?= e($q) ?>" autocomplete="off"
                           placeholder="Ej: Distribuidora Los Andes">
                </div>
                <div class="campo">
                    <label>Estado</label>
                    <select name="estado" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        <option value="activos"   <?= $estado === 'activos'   ? 'selected' : '' ?>>Activos</option>
                        <option value="inactivos" <?= $estado === 'inactivos' ? 'selected' : '' ?>>Inactivos</option>
                    </select>
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Filtrar</button>
                    <a class="btn gris" href="proveedores.php">Limpiar</a>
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

        <!-- ================= Directorio ================= -->
        <h2 class="panel-titulo">Directorio (<?= count($proveedores) ?>)</h2>
        <?php if (!$proveedores): ?>
            <p class="vacio">Ningún proveedor coincide con la búsqueda.</p>
        <?php else: ?>
            <div class="tabla-wrap tabla-proveedores">
                <table>
                    <thead><tr>
                        <th>Nombre</th><th>Alcance</th><th>Contacto</th>
                        <th class="col-centro">Productos</th><th class="col-centro">Representantes</th>
                        <th class="col-centro">Estado</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($proveedores as $p): ?>
                        <tr>
                            <td><?= e($p['nombre']) ?><?= $p['rut'] ? ' <span class="texto-tenue">· ' . e($p['rut']) . '</span>' : '' ?></td>
                            <td><?= chip_negocio($p['negocio_id'] !== null ? (int)$p['negocio_id'] : null, $p['negocio_nombre'] ?? null, $p['negocio_id'] === null) ?></td>
                            <td class="texto-tenue">
                                <?= e($p['telefono'] ?: '—') ?>
                                <?= $p['correo'] ? '<br>' . e($p['correo']) : '' ?>
                            </td>
                            <td class="col-centro"><?= (int)$p['total_productos'] ?></td>
                            <td class="col-centro"><?= (int)$p['total_representantes'] ?></td>
                            <td class="col-centro">
                                <span class="mov-badge badge-estado <?= $p['activo'] ? 'mov-abono' : '' ?>">
                                    <?= $p['activo'] ? 'Activo' : 'Inactivo' ?></span>
                            </td>
                            <td><a class="btn-ver-corte" href="proveedor.php?id=<?= (int)$p['id'] ?>"><?= icono('documento') ?> Ver</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- ================= Agregar proveedor ================= -->
        <div class="panel panel-filtros colapsado" id="panelNuevoProveedor">
            <button type="button" class="panel-filtros-cab" id="btnToggleNuevoProveedor" aria-expanded="false">
                <h2>Nuevo proveedor</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form method="post" class="filtros" id="formNuevoProveedor">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="proveedor">
                <div class="campo">
                    <label>Nombre *</label>
                    <input type="text" name="nombre" required placeholder="Distribuidora Los Andes">
                </div>
                <div class="campo">
                    <label>RUT</label>
                    <input type="text" name="rut" placeholder="76.123.456-7" style="width:130px">
                </div>
                <div class="campo campo-check">
                    <label><input type="checkbox" name="ambos" value="1" id="chkAmbosProveedor"> Sirve para los dos negocios</label>
                </div>
                <div class="campo" id="campoNegocioProveedor">
                    <label>¿Para qué negocio?</label>
                    <select name="negocio_id">
                        <?php foreach ($negociosTodos as $n): ?>
                            <option value="<?= (int)$n['id'] ?>"><?= e($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="campo-ayuda" style="flex-basis:100%">El teléfono y el correo comercial se completan
                    después, desde la ficha del proveedor.</p>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Agregar</button>
                </div>
            </form>
        </div>
        <script>
          (function () {
            var panel = document.getElementById('panelNuevoProveedor');
            var btn = document.getElementById('btnToggleNuevoProveedor');
            if (panel && btn) {
              btn.addEventListener('click', function () {
                var abierto = !panel.classList.contains('colapsado');
                panel.classList.toggle('colapsado', abierto);
                btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
              });
            }
            // El negocio solo tiene sentido si NO sirve para los dos a la vez.
            var chk = document.getElementById('chkAmbosProveedor');
            var campoNegocio = document.getElementById('campoNegocioProveedor');
            if (chk && campoNegocio) {
              var sincronizar = function () { campoNegocio.style.display = chk.checked ? 'none' : ''; };
              chk.addEventListener('change', sincronizar);
              sincronizar();
            }
          })();
        </script>
    </div>
    <?php pie_dashboard(); ?>
