<?php
/**
 * Vista de app/Controllers/ProductosController::formulario() (Nuevo/Editar producto).
 * Variables: $usuario, $id, $prod, $deptos (ver Producto::categorias()), $error,
 * $errores (campo => mensaje), $autor, $titulo, $codigoOriginal, $maxCodigo, $maxNombre,
 * $maxMonto, $proveedoresProducto (el principal viene con 'principal' = 1).
 *
 * Diseño aprobado por el dueño (2026-12-30). La calculadora vive en
 * assets/producto-form.js: solo sugiere, nunca cambia el precio de venta por su cuenta.
 * El catálogo es COMPARTIDO por los dos negocios.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$v = fn(string $f): string => '?v=' . (@filemtime(dirname(__DIR__, 3) . '/' . $f) ?: 1);
$ic = fn(string $n, int $t = 17): string =>
    '<svg class="pf-icon" width="' . $t . '" height="' . $t . '" aria-hidden="true"><use href="#pf-i-' . $n . '"></use></svg>';
$msg = fn(string $campo, string $idMsg): string =>
    '<span id="pf-' . $idMsg . 'Msg" class="pf-error"' . (empty($errores[$campo]) ? ' hidden' : '') . '>' . h($errores[$campo] ?? '') . '</span>';
$mal = fn(string $campo): string => empty($errores[$campo]) ? '' : ' aria-invalid="true"';

$conIva  = ($prod['costo_base'] ?? 'neto') === 'iva';
// Opciones de la calculadora: no se guardan; solo se conservan si el servidor devuelve el formulario.
$margen  = (string)($prod['calc_margen'] ?? '35');
$paso    = (string)($prod['calc_paso'] ?? '50');
$ivaVenta = !isset($prod['calc_margen']) || !empty($prod['calc_iva']);
?>
<?php cabecera_dashboard($usuario, 'productos', $titulo); ?>
    <link rel="stylesheet" href="assets/producto-form.css<?= $v('assets/producto-form.css') ?>">
    <svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <symbol id="pf-i-Star" viewBox="0 0 24 24"><path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/></symbol>
    <symbol id="pf-i-X" viewBox="0 0 24 24"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></symbol>
    <symbol id="pf-i-Plus" viewBox="0 0 24 24"><path d="M5 12h14"/><path d="M12 5v14"/></symbol>
    <symbol id="pf-i-Check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
    <symbol id="pf-i-ArrowDown" viewBox="0 0 24 24"><path d="M12 5v14"/><path d="m19 12-7 7-7-7"/></symbol>
    <symbol id="pf-i-ChevronRight" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
    <symbol id="pf-i-ChevronDown" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
    <symbol id="pf-i-CircleAlert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></symbol>
    <symbol id="pf-i-CircleCheck" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></symbol>
    <symbol id="pf-i-Search" viewBox="0 0 24 24"><path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/></symbol>
    <symbol id="pf-i-ScanBarcode" viewBox="0 0 24 24"><path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M8 7v10"/><path d="M12 7v10"/><path d="M17 7v10"/></symbol>
    <symbol id="pf-i-Barcode" viewBox="0 0 24 24"><path d="M3 5v14"/><path d="M8 5v14"/><path d="M12 5v14"/><path d="M17 5v14"/><path d="M21 5v14"/></symbol>
    <symbol id="pf-i-Calculator" viewBox="0 0 24 24"><rect width="16" height="20" x="4" y="2" rx="2"/><line x1="8" x2="16" y1="6" y2="6"/><line x1="16" x2="16" y1="14" y2="18"/><path d="M16 10h.01"/><path d="M12 10h.01"/><path d="M8 10h.01"/><path d="M12 14h.01"/><path d="M8 14h.01"/><path d="M12 18h.01"/><path d="M8 18h.01"/></symbol>
    <symbol id="pf-i-CircleHelp" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></symbol>
    <symbol id="pf-i-Package" viewBox="0 0 24 24"><path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><polyline points="3.29 7 12 12 20.71 7"/><path d="m7.5 4.27 9 5.15"/></symbol>
    <symbol id="pf-i-Trash2" viewBox="0 0 24 24"><path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></symbol>
    </defs></svg>
    <div class="contenido"><div class="pf">
      <div class="pf-marco">
        <div class="aviso-flash flash-error" id="pf-aviso" role="alert"<?= $error ? '' : ' hidden' ?>><?= h($error) ?></div>
        <section class="pf-box" aria-labelledby="pf-title">
          <div class="pf-head">
            <div class="pf-brand"><?= $ic('ScanBarcode', 24) ?></div>
            <h1 id="pf-title"><?= h($titulo) ?></h1>
            <a class="pf-quiet pf-close" href="productos.php" data-pf-salir aria-label="Cerrar y volver a productos" title="Volver a productos"><?= $ic('X', 21) ?></a>
          </div>
          <form method="post" novalidate autocomplete="off" id="pf-product" data-max="<?= (int)$maxMonto ?>"
                data-codigo="<?= h($codigoOriginal) ?>">
            <?= campo_csrf() ?>
            <div class="pf-cols">
              <section class="pf-left" aria-labelledby="pf-title-data">
                <h2 id="pf-title-data"><?= $ic('Package', 20) ?> Datos del producto</h2>
                <div class="pf-field">
                  <label for="pf-code">Código de barras <span class="pf-req">*</span></label>
                  <div class="pf-control pf-barcode"><input required type="text" name="codigo" id="pf-code" maxlength="<?= (int)$maxCodigo ?>" inputmode="numeric"
                    placeholder="Escanea o escribe el código" value="<?= h($prod['codigo']) ?>"<?= $mal('codigo') ?>><?= $ic('Barcode', 23) ?></div>
                  <?= $msg('codigo', 'code') ?>
                </div>
                <div class="pf-field">
                  <label for="pf-name">Nombre del producto <span class="pf-req">*</span></label>
                  <input type="text" name="nombre" id="pf-name" required maxlength="<?= (int)$maxNombre ?>" placeholder="Ej. Arroz grano largo 1 kg"
                    value="<?= h($prod['nombre']) ?>"<?= $mal('nombre') ?>>
                  <?= $msg('nombre', 'name') ?>
                </div>
                <div class="pf-field">
                  <label for="pf-category">Categoría</label>
                  <div class="pf-addon">
                    <div class="pf-select"><select name="departamento" id="pf-category">
                      <option value="">Sin categoría</option>
                      <?php foreach ($deptos as $d): ?>
                      <option value="<?= h($d['nombre']) ?>"<?= $prod['departamento'] === $d['nombre'] ? ' selected' : '' ?>><?= h($d['nombre']) ?><?= !$d['activo'] ? ' (desactivada)' : '' ?></option>
                      <?php endforeach; ?>
                    </select><?= $ic('ChevronDown') ?></div>
                    <button type="button" class="pf-square" id="pf-newCategory" aria-label="Nueva categoría" title="Nueva categoría"><?= $ic('Plus', 19) ?></button>
                  </div>
                  <?= $msg('departamento', 'category') ?>
                </div>
                <div class="pf-field">
                  <label for="pf-find">Proveedores</label>
                  <div class="pf-addon">
                    <div class="pf-control pf-search">
                      <?= $ic('Search') ?><input type="text" id="pf-find" placeholder="Buscar proveedor" maxlength="100" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="pf-matches">
                      <div id="pf-matches" class="pf-matches" role="listbox" hidden></div>
                    </div>
                    <button type="button" class="pf-square" id="pf-newProvider" title="Nuevo proveedor" aria-label="Nuevo proveedor"><?= $ic('Plus', 19) ?></button>
                  </div>
                  <?php $principal = 0; foreach ($proveedoresProducto as $p) if (!empty($p['principal'])) $principal = (int)$p['id']; ?>
                  <input type="hidden" name="proveedor_principal" id="pf-principal" value="<?= $principal ?: '' ?>">
                  <div id="pf-chips" class="pf-chips"><?php foreach ($proveedoresProducto as $p): $es = (int)$p['id'] === $principal; ?><div class="pf-chip" data-id="<?= (int)$p['id'] ?>"><input type="hidden" name="proveedores[]" value="<?= (int)$p['id'] ?>"><button type="button" class="pf-star" aria-pressed="<?= $es ? 'true' : 'false' ?>" aria-label="Proveedor principal <?= h($p['nombre']) ?>" title="<?= $es ? 'Proveedor principal' : 'Hacer principal' ?>"><?= $ic('Star', 15) ?></button><span><?= h($p['nombre']) ?></span><button type="button" class="pf-remove" aria-label="Quitar <?= h($p['nombre']) ?>"><?= $ic('X', 15) ?></button></div><?php endforeach; ?></div>
                  <small id="pf-tipProvider"<?= count($proveedoresProducto) < 2 ? ' hidden' : '' ?>>Selecciona la estrella para cambiar el proveedor principal.</small>
                </div>
                <div class="pf-availability">
                  <label class="pf-toggleRow" for="pf-active"><span>Disponible para la venta<small id="pf-activeInfo"><?= !empty($prod['activo']) ? 'Se mostrará en el punto de venta.' : 'Quedará oculto en el punto de venta.' ?></small></span>
                  <input role="switch" type="checkbox" name="activo" value="1" id="pf-active"<?= !empty($prod['activo']) ? ' checked' : '' ?>></label>
                </div>
              </section>
              <section class="pf-right" aria-labelledby="pf-title-price">
                <h2 id="pf-title-price"><?= $ic('Calculator', 20) ?> Precios y margen
                  <button class="pf-quiet pf-more" type="button" title="Cómo se calcula" aria-label="Cómo se calcula" id="pf-help"><?= $ic('CircleHelp') ?></button>
                </h2>
                <fieldset class="pf-basis">
                  <legend class="pf-sr">¿El precio de costo incluye IVA?</legend>
                  <label><input type="radio" name="costo_base" value="neto"<?= $conIva ? '' : ' checked' ?>><span><i></i>Costo neto</span></label>
                  <label><input type="radio" name="costo_base" value="iva"<?= $conIva ? ' checked' : '' ?>><span><i></i>Costo con IVA</span></label>
                </fieldset>
                <div class="pf-price-grid">
                  <div>
                    <label for="pf-cost">Precio de costo <em>Opcional</em></label>
                    <div class="pf-control pf-money"><span>$</span><input type="text" inputmode="decimal" name="precio_costo" id="pf-cost" placeholder="0" maxlength="18" aria-describedby="pf-costMsg pf-costInfo"
                      value="<?= h($prod['precio_costo']) ?>"<?= $mal('precio_costo') ?>></div>
                    <?= $msg('precio_costo', 'cost') ?>
                    <small id="pf-costInfo" hidden></small>
                  </div>
                  <div>
                    <label for="pf-margin">Margen deseado</label>
                    <div class="pf-select"><select id="pf-margin" name="calc_margen">
                      <?php foreach ([15, 20, 25, 30, 35, 40, 45, 50, 60] as $m): ?><option value="<?= $m ?>"<?= $margen === (string)$m ? ' selected' : '' ?>><?= $m ?> %</option><?php endforeach; ?>
                      <option value="otro"<?= $margen === 'otro' ? ' selected' : '' ?>>Otro porcentaje…</option>
                    </select><?= $ic('ChevronDown') ?></div>
                  </div>
                </div>
                <div id="pf-customWrap" class="pf-custom"<?= $margen === 'otro' ? '' : ' hidden' ?>>
                  <label for="pf-custom">Margen personalizado</label><div class="pf-control pf-pct"><input type="text" id="pf-custom" name="calc_otro" inputmode="decimal" maxlength="6" placeholder="37,5" value="<?= h($prod['calc_otro'] ?? '') ?>"><span>%</span></div>
                </div>
                <span id="pf-customMsg" class="pf-error" hidden></span>
                <div class="pf-taxrow">
                  <label class="pf-check"><input type="checkbox" id="pf-vat" name="calc_iva" value="1"<?= $ivaVenta ? ' checked' : '' ?>>Incluir IVA (19 %) en la venta</label>
                  <div class="pf-step"><label for="pf-step">Redondear a</label><div class="pf-select"><select id="pf-step" name="calc_paso" title="Hacia arriba al múltiplo elegido">
                    <?php foreach ([1, 10, 50, 100, 500] as $m): ?><option value="<?= $m ?>"<?= $paso === (string)$m ? ' selected' : '' ?>>$<?= $m ?></option><?php endforeach; ?>
                  </select><?= $ic('ChevronDown', 14) ?></div></div>
                </div>
                <div class="pf-result pf-empty" id="pf-card">
                  <div class="pf-waiting" id="pf-waiting"><?= $ic('Calculator', 21) ?><span id="pf-hintcalc">Ingresa un costo mayor que cero para ver la sugerencia. También puedes escribir el precio de venta directamente.</span></div>
                  <div id="pf-quote" hidden>
                    <div class="pf-suggest">
                      <div class="pf-figure"><span class="pf-price-label">Precio sugerido</span><output id="pf-suggested" for="pf-cost pf-margin pf-step pf-vat" aria-live="polite"></output></div>
                      <button type="button" id="pf-apply" class="pf-btn pf-apply"></button>
                    </div>
                    <div class="pf-benefits">
                      <div><span>Ganancia bruta</span><b id="pf-profit"></b></div>
                      <div><span>Margen real</span><b id="pf-actual"></b></div>
                      <button type="button" class="pf-link" id="pf-breakdown">Ver cálculo <?= $ic('ChevronRight', 15) ?></button>
                    </div>
                  </div>
                </div>
                <div class="pf-final">
                  <label for="pf-price">Precio de venta <span class="pf-req">*</span></label>
                  <div class="pf-control pf-money"><span>$</span><input type="text" inputmode="numeric" required name="precio_venta" id="pf-price" maxlength="16" placeholder="Ingresa o usa el sugerido" aria-describedby="pf-manual pf-priceMsg"
                    value="<?= h($prod['precio_venta']) ?>"<?= $mal('precio_venta') ?>></div>
                  <?= $msg('precio_venta', 'price') ?>
                  <div id="pf-manual" class="pf-manual" aria-live="polite"></div>
                </div>
              </section>
            </div>
            <div class="pf-actions">
              <?php if ($id): ?><button type="submit" form="pf-eliminar" class="pf-btn pf-outline pf-peligro"><?= $ic('Trash2', 16) ?> Eliminar</button><?php endif; ?>
              <span class="pf-hint"><span class="pf-req">*</span> Campos obligatorios</span>
              <a class="pf-btn pf-outline" href="productos.php" data-pf-salir>Cancelar</a>
              <button type="submit" class="pf-btn pf-primary" id="pf-save"><?= $ic('Check', 18) ?> <?= $id ? 'Guardar cambios' : 'Guardar producto' ?></button>
            </div>
          </form>
          <?php if ($id): ?><form method="post" id="pf-eliminar" hidden><?= campo_csrf() ?><input type="hidden" name="accion" value="eliminar"></form><?php endif; ?>
        </section>
        <?php if ($autor && ($autor['editor'] || $autor['creador'])): ?>
        <p class="pf-firma">
          <?php if ($autor['editor']): ?>Última edición: <b><?= h($autor['editor']) ?></b><?= $autor['actualizado_en'] ? ' el ' . h(date('d-m-Y H:i', strtotime($autor['actualizado_en']))) : '' ?>.<?php endif; ?>
          <?php if ($autor['creador']): ?>Creado por <b><?= h($autor['creador']) ?></b>.<?php endif; ?>
        </p>
        <?php endif; ?>
      </div>
      <dialog id="pf-dialog" aria-labelledby="pf-dtitle">
        <div class="pf-head"><h2 id="pf-dtitle"></h2><button type="button" id="pf-dx" class="pf-quiet pf-close" aria-label="Cerrar"><?= $ic('X', 20) ?></button></div>
        <div class="pf-inner" id="pf-dbody"></div>
        <div class="pf-actions" id="pf-dactions"></div>
      </dialog>
    </div></div>
    <script src="assets/producto-form.js<?= $v('assets/producto-form.js') ?>"></script>
    <?php pie_dashboard(); ?>
