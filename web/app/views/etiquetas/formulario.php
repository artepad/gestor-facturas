<?php
/**
 * Vista de app/Controllers/EtiquetasController::formulario().
 * Variables disponibles: $usuario, $totalP, $preNombre, $prePrecio, $FILAS.
 *
 * El buscador autocompleta desde el catálogo de productos (compartido entre
 * negocios): se escribe o escanea el código y se llena la primera fila libre.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'herramientas', 'Gestor de Etiquetas'); ?>
    <div class="contenido">
        <div class="cab-acciones">
            <h2>Gestor de Etiquetas</h2>
            <a class="btn gris" href="herramientas.php">Volver</a>
        </div>

        <form method="post" action="etiquetas_imprimir.php" target="_blank" class="panel et-panel">

            <!-- Buscador del catálogo (compartido: sin selector de negocio) -->
            <?php if ($totalP > 0): ?>
            <div class="et-buscar-fila">
                <div class="et-buscar">
                    <span class="et-buscar-ic"><?= icono('lupa') ?></span>
                    <input type="text" id="etBuscar" placeholder="Buscar producto por nombre o código…" autocomplete="off">
                    <div class="et-resultados" id="etResultados" hidden></div>
                </div>
            </div>
            <?php else: ?>
                <p class="et-hint">Todavía no hay productos en el catálogo.</p>
            <?php endif; ?>

            <!-- 14 etiquetas en dos columnas (espejo de la hoja A4) -->
            <div class="et-grid">
                <?php for ($i = 1; $i <= $FILAS; $i++): ?>
                    <?php $vN = $i === 1 ? $preNombre : ''; $vP = $i === 1 ? $prePrecio : ''; ?>
                    <div class="et-fila<?= $i === 1 && $preNombre !== '' ? ' et-fila-nueva' : '' ?>">
                        <span class="et-n"><?= sprintf('%02d', $i) ?></span>
                        <input type="text" name="nombre[]" class="et-nombre" maxlength="120"
                               placeholder="Producto" autocomplete="off" value="<?= h($vN) ?>">
                        <span class="et-precio-wrap"><span class="et-peso">$</span><input type="text"
                               name="precio[]" class="et-precio" inputmode="numeric" placeholder="0"
                               autocomplete="off" value="<?= h($vP) ?>"></span>
                    </div>
                <?php endfor; ?>
            </div>

            <div class="form-acciones et-acciones form-acciones-centro">
                <button class="btn turquesa" type="submit">Generar etiquetas</button>
                <button class="btn gris" type="button" id="etMayus">Mayúsculas</button>
                <button class="btn gris" type="reset">Limpiar</button>
            </div>
        </form>
    </div>

    <script>
      (function () {
        // Formato de miles (igual al usado en el POS): solo dígitos, puntos cada 3 cifras.
        function formatoMiles(v) {
          v = String(v || '').replace(/[^0-9]/g, '');
          return v === '' ? '' : v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }
        function formatearCampoMonto(el) {
          var pos = el.selectionStart, antes = el.value.length;
          el.value = formatoMiles(el.value);
          var delta = el.value.length - antes;
          try { el.selectionStart = el.selectionEnd = pos + delta; } catch (_) {}
        }
        document.querySelectorAll('.et-precio').forEach(function (el) {
          if (el.value) el.value = formatoMiles(el.value);
          el.addEventListener('input', function () { formatearCampoMonto(el); });
        });

        // Convierte todos los nombres de producto cargados a mayúsculas.
        var btnMayus = document.getElementById('etMayus');
        if (btnMayus) {
          btnMayus.addEventListener('click', function () {
            document.querySelectorAll('.et-nombre').forEach(function (el) {
              el.value = el.value.toUpperCase();
            });
          });
        }

        var box = document.querySelector('.et-buscar');
        if (!box) return;                          // sin catálogo no hay buscador
        var input = document.getElementById('etBuscar');
        var caja  = document.getElementById('etResultados');
        var ultimos = [];
        var timer = null;

        function fmt(n) { return Number(n || 0).toLocaleString('es-CL'); }

        // Coloca un producto en la primera fila vacía.
        function agregar(p) {
          var filas = document.querySelectorAll('.et-fila');
          for (var i = 0; i < filas.length; i++) {
            var nom = filas[i].querySelector('.et-nombre');
            var pre = filas[i].querySelector('.et-precio');
            if (!nom.value.trim() && !pre.value.trim()) {
              nom.value = p.nombre;
              pre.value = p.precio_venta ? formatoMiles(Math.round(p.precio_venta)) : '';
              filas[i].classList.add('et-fila-nueva');
              setTimeout(function (f) { return function () { f.classList.remove('et-fila-nueva'); }; }(filas[i]), 900);
              return;
            }
          }
          alert('La hoja ya tiene las 14 etiquetas llenas.');
        }

        function pintar(lista) {
          ultimos = lista;
          caja.innerHTML = '';
          if (!lista.length) { caja.innerHTML = '<div class="et-res-vacio">Sin coincidencias</div>'; caja.hidden = false; return; }
          lista.forEach(function (p) {
            var d = document.createElement('div');
            d.className = 'et-res';
            d.innerHTML = '<span class="er-cod"></span><span class="er-nom"></span><span class="er-precio"></span>';
            d.querySelector('.er-cod').textContent = p.codigo;
            d.querySelector('.er-nom').textContent = p.nombre;
            d.querySelector('.er-precio').textContent = p.precio_venta ? '$' + fmt(Math.round(p.precio_venta)) : '—';
            d.addEventListener('click', function () { agregar(p); input.value = ''; caja.hidden = true; input.focus(); });
            caja.appendChild(d);
          });
          caja.hidden = false;
        }

        function buscar() {
          var q = input.value.trim();
          if (q.length < 2) { caja.hidden = true; ultimos = []; return; }
          fetch('productos_buscar.php?q=' + encodeURIComponent(q))
            .then(function (r) { return r.json(); })
            .then(function (d) { pintar(d.productos || []); })
            .catch(function () { caja.hidden = true; });
        }

        input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(buscar, 180); });
        input.addEventListener('keydown', function (e) {
          if (e.key === 'Enter') {
            e.preventDefault();
            if (ultimos.length) { agregar(ultimos[0]); input.value = ''; caja.hidden = true; ultimos = []; }
          } else if (e.key === 'Escape') { caja.hidden = true; }
        });
        document.addEventListener('click', function (e) { if (!box.contains(e.target)) caja.hidden = true; });
      })();
    </script>
    <?php pie_dashboard(); ?>
