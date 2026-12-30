<?php
/**
 * Vista de app/Controllers/ProveedoresController::ficha().
 * Variables disponibles: $usuario, $error, $aviso, $proveedor,
 * $productosProveedor, $representantes, $editarRep, $negociosTodos.
 *
 * Ficha individual de UN proveedor (separada del directorio, proveedores/index.php,
 * 2026-11-29): sus datos (editables), sus productos asociados y sus
 * representantes. Antes vivía todo junto en proveedores/index.php.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$pid = (int)$proveedor['id'];
$activo = (bool)$proveedor['activo'];
?>
<?php cabecera_dashboard($usuario, 'proveedores', $proveedor['nombre']); ?>
    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('proveedores') ?></span>
                <h2><?= e($proveedor['nombre']) ?></h2>
                <span class="mov-badge badge-estado <?= $activo ? 'mov-abono' : '' ?>">
                    <?= $activo ? 'Activo' : 'Inactivo' ?></span>
            </div>
            <div class="cab-modulo-der">
                <form method="post" onsubmit="return confirm('<?= $activo
                        ? '¿Desactivar este proveedor? Sus productos, representantes e historial se conservan, pero no podrá recibir nuevas asignaciones y sus representantes no podrán entrar a su portal mientras esté inactivo.'
                        : '¿Reactivar este proveedor?' ?>')">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="toggle_proveedor">
                    <button class="btn <?= $activo ? 'gris' : 'verde' ?>" type="submit">
                        <?= $activo ? 'Desactivar' : 'Activar' ?></button>
                </form>
                <a class="btn gris" href="proveedores.php">Volver</a>
            </div>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($aviso): ?><div class="aviso-flash flash-ok"><?= e($aviso) ?></div><?php endif; ?>

        <!-- ================= Datos del proveedor (contraída por defecto) ================= -->
        <div class="panel panel-filtros colapsado" id="panelDatosProveedor">
            <button type="button" class="panel-filtros-cab" id="btnToggleDatosProveedor" aria-expanded="false">
                <h2>Datos del proveedor</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <div class="panel-colapsable-cuerpo">
                <div class="modal-confirmar-datos" style="margin-bottom:0">
                    <div><dt>RUT</dt><dd><?= e($proveedor['rut'] ?: '—') ?></dd></div>
                    <div><dt>Teléfono</dt><dd><?= e($proveedor['telefono'] ?: '—') ?></dd></div>
                    <div><dt>Correo</dt><dd><?= e($proveedor['correo'] ?: '—') ?></dd></div>
                    <div><dt>Alcance</dt><dd><?= $proveedor['negocio_id'] === null
                            ? 'Los dos negocios' : e($proveedor['negocio_nombre'] ?? '—') ?></dd></div>
                </div>

                <div class="acciones-cc">
                    <details class="accion-cc">
                        <summary class="btn gris">Editar datos</summary>
                        <form method="post" class="form-cc filtros">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="accion" value="actualizar_proveedor">
                            <div class="campo">
                                <label>Nombre *</label>
                                <input type="text" name="nombre" required value="<?= e($proveedor['nombre']) ?>">
                            </div>
                            <div class="campo">
                                <label>RUT</label>
                                <input type="text" name="rut" value="<?= e($proveedor['rut']) ?>" placeholder="76.123.456-7">
                            </div>
                            <div class="campo">
                                <label>Teléfono</label>
                                <input type="text" name="telefono" value="<?= e($proveedor['telefono']) ?>">
                            </div>
                            <div class="campo">
                                <label>Correo</label>
                                <input type="email" name="correo" value="<?= e($proveedor['correo']) ?>">
                            </div>
                            <div class="campo campo-check">
                                <label><input type="checkbox" name="ambos" value="1" id="chkAmbosEditar"
                                        <?= $proveedor['negocio_id'] === null ? 'checked' : '' ?>> Sirve para los dos negocios</label>
                            </div>
                            <div class="campo" id="campoNegocioEditar">
                                <label>¿Para qué negocio?</label>
                                <select name="negocio_id">
                                    <?php foreach ($negociosTodos as $n): ?>
                                        <option value="<?= (int)$n['id'] ?>"
                                            <?= (int)$n['id'] === (int)$proveedor['negocio_id'] ? 'selected' : '' ?>><?= e($n['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="filtros-botones">
                                <button class="btn" type="submit">Guardar cambios</button>
                            </div>
                        </form>
                    </details>
                </div>
            </div>
        </div>
        <script>
          (function () {
            var panel = document.getElementById('panelDatosProveedor');
            var btn = document.getElementById('btnToggleDatosProveedor');
            if (panel && btn) {
              btn.addEventListener('click', function () {
                var abierto = !panel.classList.contains('colapsado');
                panel.classList.toggle('colapsado', abierto);
                btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
              });
            }
            var chk = document.getElementById('chkAmbosEditar');
            var campoNegocio = document.getElementById('campoNegocioEditar');
            if (chk && campoNegocio) {
              var sincronizar = function () { campoNegocio.style.display = chk.checked ? 'none' : ''; };
              chk.addEventListener('change', sincronizar);
              sincronizar();
            }
          })();
        </script>

        <!-- ================= Representantes (contraída por defecto) ================= -->
        <div class="panel panel-filtros<?= $editarRep ? '' : ' colapsado' ?>" id="panelRepresentantes">
            <div class="panel-filtros-cab-fila">
                <button type="button" class="panel-filtros-cab" id="btnToggleRepresentantes"
                        aria-expanded="<?= $editarRep ? 'true' : 'false' ?>">
                    <h2>Representantes</h2>
                    <span class="chevron"><?= icono('chevron') ?></span>
                </button>
                <button class="btn" type="button" id="btnNuevoRepresentante">+ Nuevo representante</button>
            </div>
            <div class="panel-colapsable-cuerpo">
            <p class="texto-tenue">
                Cuentas para que el vendedor de este proveedor entre desde su celular a ver
                (solo ver, nunca editar) los productos que distribuye. Ver
                <a href="portal_proveedor.php" target="_blank" rel="noopener">cómo se ve su portal</a>.
            </p>
            <?php if ($representantes): ?>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr><th>Nombre</th><th>Correo</th><th>Teléfono</th><th>Sucursales</th><th>Estado</th><th>Último ingreso</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($representantes as $r): ?>
                            <tr>
                                <td><?= e($r['nombre']) ?></td>
                                <td class="texto-tenue"><?= e($r['email']) ?></td>
                                <td class="texto-tenue"><?= e($r['telefono'] ?: '—') ?></td>
                                <td class="texto-tenue"><?= e($r['negocios'] ?: '—') ?></td>
                                <td>
                                    <span class="mov-badge badge-estado <?= $r['activo'] ? 'mov-abono' : '' ?>">
                                        <?= $r['activo'] ? 'Activo' : 'Inactivo' ?></span>
                                </td>
                                <td class="texto-tenue"
                                    <?= $r['ultimo_ingreso'] ? ' title="' . e(date('d-m-Y H:i', strtotime($r['ultimo_ingreso']))) . '"' : '' ?>>
                                    <?= e(ultimo_ingreso_texto($r['ultimo_ingreso'])) ?>
                                </td>
                                <td class="nowrap">
                                    <button type="button" class="btn sm gris btn-editar-rep"
                                        data-id="<?= (int)$r['id'] ?>" data-nombre="<?= e($r['nombre']) ?>"
                                        data-email="<?= e($r['email']) ?>" data-telefono="<?= e($r['telefono'] ?? '') ?>"
                                        data-negocios="<?= e(implode(',', $r['negocios_ids'] ?? [])) ?>">Editar</button>
                                    <form method="post" class="inline-form">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="accion" value="toggle_representante">
                                        <input type="hidden" name="id_rep" value="<?= (int)$r['id'] ?>">
                                        <button class="btn sm <?= $r['activo'] ? 'gris' : 'verde' ?>" type="submit">
                                            <?= $r['activo'] ? 'Desactivar' : 'Activar' ?></button>
                                    </form>
                                    <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar el acceso de este representante? Esto borra la cuenta por completo, a diferencia de Desactivar.')">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="accion" value="eliminar_representante">
                                        <input type="hidden" name="id_rep" value="<?= (int)$r['id'] ?>">
                                        <button class="btn sm rojo" type="submit">Eliminar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="vacio">Todavía no tiene representantes con acceso.</p>
            <?php endif; ?>
            </div>
        </div>
        <script>
          (function () {
            var panel = document.getElementById('panelRepresentantes');
            var btn = document.getElementById('btnToggleRepresentantes');
            if (panel && btn) {
              btn.addEventListener('click', function () {
                var abierto = !panel.classList.contains('colapsado');
                panel.classList.toggle('colapsado', abierto);
                btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
              });
            }
          })();
        </script>

        <!-- ================= Productos asociados (visible por defecto) ================= -->
        <div class="panel">
            <h2 class="panel-titulo">Productos asociados</h2>
            <?php if ($productosProveedor): ?>
                <div class="tabla-wrap">
                    <table>
                        <thead><tr><th>Código</th><th>Producto</th><th>Código del proveedor</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($productosProveedor as $pp): ?>
                            <tr>
                                <td class="texto-tenue"><?= e($pp['codigo']) ?></td>
                                <td><?= e($pp['nombre']) ?></td>
                                <td class="texto-tenue"><?= e($pp['codigo_proveedor'] ?: '—') ?></td>
                                <td>
                                    <form method="post" onsubmit="return confirm('¿Quitar este producto del proveedor?')">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="accion" value="quitar_producto">
                                        <input type="hidden" name="producto_id" value="<?= (int)$pp['id'] ?>">
                                        <button class="btn sm rojo" type="submit">Quitar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="vacio">Todavía no tiene productos asignados.</p>
            <?php endif; ?>

            <?php if ($activo): ?>
            <form method="post" class="filtros">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="asignar_producto">
                <input type="hidden" name="producto_id" id="comboProductoId">
                <div class="campo" style="flex:1 1 260px">
                    <label>Agregar producto</label>
                    <div class="combo-producto" id="comboProducto">
                        <input type="text" id="inputProducto" autocomplete="off"
                               placeholder="Escribe el código o el nombre...">
                        <div class="combo-producto-lista" id="listaComboProducto" hidden>
                            <p class="combo-producto-vacio" hidden>Ningún producto coincide.</p>
                        </div>
                    </div>
                </div>
                <div class="campo">
                    <label>Código del proveedor</label>
                    <input type="text" name="codigo_proveedor" placeholder="Opcional" style="width:150px">
                </div>
                <div class="campo">
                    <label>&nbsp;</label>
                    <button class="btn" type="submit" id="btnAsignarProducto" disabled>Agregar</button>
                </div>
            </form>
            <?php else: ?>
                <p class="campo-ayuda">Este proveedor está inactivo: reactívalo para poder asociarle productos nuevos.</p>
            <?php endif; ?>
        </div>
        <?php if ($activo): ?>
        <script>
          // Buscador de productos para asignarlos al proveedor: mismo patrón que
          // el combo de Categoría (Nuevo/Editar producto), pero busca por AJAX
          // contra proveedores_producto_buscar.php (el catálogo es demasiado
          // grande para filtrar una lista fija en el cliente).
          (function () {
            var caja = document.getElementById('comboProducto');
            var input = document.getElementById('inputProducto');
            var lista = document.getElementById('listaComboProducto');
            var hiddenId = document.getElementById('comboProductoId');
            var btn = document.getElementById('btnAsignarProducto');
            if (!caja || !input || !lista || !hiddenId || !btn) return;
            var avisoVacio = lista.querySelector('.combo-producto-vacio');
            var timer = null;

            function cerrar() { lista.hidden = true; }

            function pintar(productos) {
              lista.querySelectorAll('.combo-producto-opcion').forEach(function (n) { n.remove(); });
              productos.forEach(function (p) {
                var op = document.createElement('div');
                op.className = 'combo-producto-opcion';
                op.textContent = p.nombre + ' (' + p.codigo + ')';
                op.addEventListener('mousedown', function (e) {
                  e.preventDefault(); // no perder el foco antes del click
                  input.value = p.nombre + ' (' + p.codigo + ')';
                  hiddenId.value = p.id;
                  btn.disabled = false;
                  cerrar();
                });
                lista.insertBefore(op, avisoVacio);
              });
              avisoVacio.hidden = productos.length > 0;
              lista.hidden = false;
            }

            function buscar(q) {
              fetch('proveedores_producto_buscar.php?q=' + encodeURIComponent(q))
                .then(function (r) { return r.json(); })
                .then(function (d) { pintar(d.productos || []); })
                .catch(function () { /* sin conexión: no se rompe el formulario */ });
            }

            input.addEventListener('input', function () {
              hiddenId.value = '';
              btn.disabled = true;
              var q = input.value.trim();
              if (timer) clearTimeout(timer);
              if (q.length < 2) { cerrar(); return; }
              timer = setTimeout(function () { buscar(q); }, 250);
            });
            input.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
            document.addEventListener('click', function (e) {
              if (!caja.contains(e.target)) cerrar();
            });
          })();
        </script>
        <?php endif; ?>

        <!-- ================= Modal: crear/editar representante ================= -->
        <?php $rep = $editarRep ?: ['id' => 0, 'email' => '', 'nombre' => '', 'telefono' => '', 'negocios_ids' => []]; ?>
        <div class="modal-fondo" id="repFondo" <?= $editarRep ? '' : 'hidden' ?>></div>
        <section class="modal-confirmar modal-confirmar-ancho" id="repModal" <?= $editarRep ? '' : 'hidden' ?>
                 aria-label="<?= $rep['id'] ? 'Editar representante' : 'Nuevo representante' ?>">
            <h2 id="repModalTitulo"><?= $rep['id'] ? 'Editar representante' : 'Nuevo representante' ?></h2>
            <form method="post" id="formRepresentante">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="guardar_representante">
                <input type="hidden" name="id_rep" id="repId" value="<?= (int)$rep['id'] ?>">
                <div class="factura-campos">
                    <div class="campo">
                        <label>Nombre *</label>
                        <input type="text" name="nombre" id="repNombre" value="<?= e($rep['nombre']) ?>" required>
                    </div>
                    <div class="campo">
                        <label>Correo *</label>
                        <input type="email" name="email" id="repEmail" value="<?= e($rep['email']) ?>" required>
                    </div>
                    <div class="campo">
                        <label>Teléfono / WhatsApp</label>
                        <input type="text" name="telefono" id="repTelefono" value="<?= e($rep['telefono'] ?? '') ?>" placeholder="Opcional">
                    </div>
                    <div class="campo">
                        <label id="repClaveLabel"><?= $rep['id'] ? 'Contraseña (en blanco = no cambiarla)' : 'Contraseña *' ?></label>
                        <input type="password" name="clave" id="repClave" autocomplete="new-password">
                    </div>
                </div>
                <!-- Fuera de .factura-campos a propósito: anidar .lista-check (flex)
                     dentro de ese grid colapsaba el ancho del texto de cada casilla. -->
                <div class="campo" style="margin-top:14px">
                    <label>Sucursales asignadas</label>
                    <?php if ($negociosTodos): ?>
                        <div class="lista-check" id="repNegocios">
                            <?php foreach ($negociosTodos as $n): ?>
                                <label>
                                    <input type="checkbox" name="negocios[]" value="<?= (int)$n['id'] ?>"
                                        <?= in_array((int)$n['id'], $rep['negocios_ids'] ?? [], true) ? 'checked' : '' ?>>
                                    <span><?= e($n['nombre']) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p class="campo-ayuda">Esto es solo informativo por ahora: el catálogo que ve el
                            representante es el mismo sin importar qué marques aquí.</p>
                    <?php else: ?>
                        <p class="campo-ayuda">Aún no hay sucursales creadas.</p>
                    <?php endif; ?>
                </div>
                <div class="modal-confirmar-btns">
                    <button class="btn gris" type="button" id="btnCancelarRep">Cancelar</button>
                    <button class="btn" type="submit" id="repBtnGuardar"><?= $rep['id'] ? 'Guardar cambios' : 'Crear acceso' ?></button>
                </div>
            </form>
        </section>
        <script>
          (function () {
            var fondo = document.getElementById('repFondo');
            var modal = document.getElementById('repModal');
            var btnNuevo = document.getElementById('btnNuevoRepresentante');
            var titulo = document.getElementById('repModalTitulo');
            var claveLabel = document.getElementById('repClaveLabel');
            var btnGuardar = document.getElementById('repBtnGuardar');
            var campoId = document.getElementById('repId');
            var campoNombre = document.getElementById('repNombre');
            var campoEmail = document.getElementById('repEmail');
            var campoTelefono = document.getElementById('repTelefono');
            var campoClave = document.getElementById('repClave');
            var checks = document.querySelectorAll('#repNegocios input[type=checkbox]');

            function abrir(datos) {
              var editando = !!(datos && datos.id);
              campoId.value = editando ? datos.id : 0;
              campoNombre.value = editando ? datos.nombre : '';
              campoEmail.value = editando ? datos.email : '';
              campoTelefono.value = editando ? datos.telefono : '';
              campoClave.value = '';
              var negociosIds = (editando && datos.negocios) ? datos.negocios.split(',') : [];
              checks.forEach(function (c) { c.checked = negociosIds.indexOf(c.value) !== -1; });
              titulo.textContent = editando ? 'Editar representante' : 'Nuevo representante';
              claveLabel.textContent = editando ? 'Contraseña (en blanco = no cambiarla)' : 'Contraseña *';
              btnGuardar.textContent = editando ? 'Guardar cambios' : 'Crear acceso';
              fondo.hidden = false;
              modal.hidden = false;
              campoNombre.focus();
            }
            function cerrar() {
              fondo.hidden = true;
              modal.hidden = true;
            }

            if (btnNuevo) btnNuevo.addEventListener('click', function () { abrir(null); });
            document.getElementById('btnCancelarRep').addEventListener('click', cerrar);
            fondo.addEventListener('click', cerrar);
            document.querySelectorAll('.btn-editar-rep').forEach(function (btn) {
              btn.addEventListener('click', function () {
                abrir({
                  id: btn.dataset.id, nombre: btn.dataset.nombre, email: btn.dataset.email,
                  telefono: btn.dataset.telefono, negocios: btn.dataset.negocios,
                });
              });
            });
          })();
        </script>
    </div>
    <?php pie_dashboard(); ?>
