<?php
/**
 * Vista de app/Controllers/FiadosController::ficha().
 * Variables disponibles: $usuario, $esAdmin, $id, $cliente, $error, $totalFiado,
 * $totalAbono, $saldo, $movs, $nombreCompleto, $hoy, $claseSaldo, $inicioSemana,
 * $inicioMes, $editFiado, $editAbono, $abrirFiado, $abrirAbono.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'fiados', $nombreCompleto); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-morado cc-cabecera">
            <a class="cc-volver" href="fiados.php" aria-label="Volver" title="Volver"><?= icono('volver') ?></a>
            <div class="cab-modulo-tit">
                <span class="modulo-badge cc-badge-desktop"><?= icono('fiados') ?></span>
                <div class="cc-nombre-saldo">
                    <h2><?= e($nombreCompleto) ?></h2>
                    <span class="cc-saldo-movil saldo-monto <?= $claseSaldo ?>" id="saldoMovil"><?= clp($saldo) ?></span>
                </div>
            </div>
            <div class="cab-modulo-der">
                <span class="badge-negocio cc-badge-desktop">
                    Saldo: <strong class="<?= $claseSaldo ?>" id="saldoDesktop"><?= clp($saldo) ?></strong>
                </span>
                <a class="btn gris cc-btn-desktop" href="cliente_form.php?id=<?= (int)$id ?>">Datos del cliente</a>
                <button type="button" class="btn gris cc-btn-desktop js-compartir-saldo"><?= icono('compartir') ?> Compartir saldo</button>
                <a class="btn gris cc-btn-desktop" href="fiados.php">Volver</a>

                <details class="menu-acciones cc-opciones-movil">
                    <summary class="btn gris"><?= icono('menu') ?> Opciones <?= icono('chevron', 'chevron-opciones') ?></summary>
                    <div class="menu-pop">
                        <a class="menu-item" href="cliente_form.php?id=<?= (int)$id ?>"><?= icono('usuarios') ?> Ver ficha</a>
                        <button type="button" class="menu-item js-compartir-saldo"><?= icono('compartir') ?> Compartir saldo</button>
                    </div>
                </details>
            </div>
        </div>

        <!-- Registrar fiado / abono -->
        <div class="panel fd-panel">
            <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>

            <div class="acciones-cc acciones-cc-cliente" id="registrar">
                <details class="accion-cc" <?= $abrirFiado ? 'open' : '' ?>>
                    <summary class="btn"><?= icono('agregar') ?> <?= $editFiado ? 'Editar fiado' : 'Registrar fiado' ?></summary>
                    <form class="form-cc" method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="<?= $editFiado ? 'editar_fiado' : 'nuevo_fiado' ?>">
                        <?php if ($editFiado): ?><input type="hidden" name="ref_id" value="<?= (int)$editFiado['id'] ?>"><?php endif; ?>
                        <div class="campo" style="margin-bottom:10px"><label>Fecha</label>
                            <input type="date" name="fecha" value="<?= e($editFiado['fecha'] ?? $hoy) ?>" required></div>
                        <div class="campo" style="margin-bottom:10px"><label>Monto *</label>
                            <input type="text" name="monto" inputmode="numeric" placeholder="Ej: 5.000"
                                   value="<?= e($editFiado['monto'] ?? '') ?>" required></div>
                        <div class="campo" style="margin-bottom:10px"><label>Descripción</label>
                            <input type="text" name="texto" placeholder="Qué se fió (opcional)"
                                   value="<?= e($editFiado['texto'] ?? '') ?>"></div>
                        <button class="btn" type="submit"><?= $editFiado ? 'Guardar cambios' : 'Agregar fiado' ?></button>
                        <?php if ($editFiado): ?><a class="btn gris" href="cliente.php?id=<?= (int)$id ?>">Cancelar</a><?php endif; ?>
                    </form>
                </details>
                <details class="accion-cc" <?= $abrirAbono ? 'open' : '' ?>>
                    <summary class="btn verde"><?= icono('efectivo') ?> <?= $editAbono ? 'Editar abono' : 'Registrar abono' ?></summary>
                    <form class="form-cc" method="post">
                        <?= campo_csrf() ?>
                        <input type="hidden" name="accion" value="<?= $editAbono ? 'editar_abono' : 'nuevo_abono' ?>">
                        <?php if ($editAbono): ?><input type="hidden" name="ref_id" value="<?= (int)$editAbono['id'] ?>"><?php endif; ?>
                        <div class="campo" style="margin-bottom:10px"><label>Fecha</label>
                            <input type="date" name="fecha" value="<?= e($editAbono['fecha'] ?? $hoy) ?>" required></div>
                        <div class="campo" style="margin-bottom:10px"><label>Monto *</label>
                            <input type="text" name="monto" inputmode="numeric" placeholder="Ej: 2.000"
                                   value="<?= e($editAbono['monto'] ?? '') ?>" required></div>
                        <div class="campo" style="margin-bottom:10px"><label>Nota</label>
                            <input type="text" name="texto" placeholder="Observación (opcional)"
                                   value="<?= e($editAbono['texto'] ?? '') ?>"></div>
                        <button class="btn verde" type="submit"><?= $editAbono ? 'Guardar cambios' : 'Agregar abono' ?></button>
                        <?php if ($editAbono): ?><a class="btn gris" href="cliente.php?id=<?= (int)$id ?>">Cancelar</a><?php endif; ?>
                    </form>
                </details>
            </div>
        </div>

        <!-- Estado de cuenta (PDF): distintos períodos, se abre en pestaña aparte -->
        <details class="bloque">
            <summary>Estado de cuenta (PDF)</summary>
            <div class="bloque-cuerpo">
                <p class="ec-intro">Documento imprimible para entregar o enviar por WhatsApp o correo.</p>
                <div class="ec-opciones">
                    <a class="ec-opcion" target="_blank"
                       href="estado_cuenta_imprimir.php?id=<?= (int)$id ?>&amp;desde=<?= $inicioSemana ?>&amp;hasta=<?= $hoy ?>">
                        <span class="ec-tit">Semana</span><span class="ec-sub">Últimos 7 días</span>
                    </a>
                    <a class="ec-opcion" target="_blank"
                       href="estado_cuenta_imprimir.php?id=<?= (int)$id ?>&amp;desde=<?= $inicioMes ?>&amp;hasta=<?= $hoy ?>">
                        <span class="ec-tit">Mes actual</span><span class="ec-sub">Desde el día 1</span>
                    </a>
                    <a class="ec-opcion ec-destacada" target="_blank"
                       href="estado_cuenta_imprimir.php?id=<?= (int)$id ?>">
                        <span class="ec-tit">Historial completo</span><span class="ec-sub">Todos los movimientos</span>
                    </a>
                </div>
                <details class="ec-rango">
                    <summary>Otro rango de fechas</summary>
                    <form method="get" action="estado_cuenta_imprimir.php" target="_blank" class="form-rango">
                        <input type="hidden" name="id" value="<?= (int)$id ?>">
                        <div class="campo"><label>Desde</label>
                            <input type="date" name="desde" value="<?= $inicioMes ?>" required></div>
                        <div class="campo"><label>Hasta</label>
                            <input type="date" name="hasta" value="<?= $hoy ?>" required></div>
                        <button class="btn gris" type="submit">Generar</button>
                    </form>
                </details>
            </div>
        </details>

        <!-- Movimientos: fiados y abonos en una sola línea de tiempo (solo la tabla) -->
        <div class="tabla-wrap">
                <table class="tabla-mov">
                    <thead><tr>
                        <th>Fecha</th><th>Tipo</th><th class="col-detalle">Detalle</th>
                        <th class="monto-col">Monto</th>
                        <?php if ($esAdmin): ?><th class="col-accion">Acción</th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php if (!$movs): ?>
                        <tr><td class="vacio" colspan="<?= $esAdmin ? 5 : 4 ?>">Sin movimientos. Registra un fiado o un abono arriba.</td></tr>
                    <?php else: foreach ($movs as $m): $esFiado = $m['tipo'] === 'fiado'; ?>
                        <?php $anio = substr($m['fecha'], 0, 4); $diaMes = substr(fecha_dmy($m['fecha']), 0, 5); ?>
                        <tr>
                            <td class="fecha-col"><span class="fc-dm"><?= e($diaMes) ?></span><span class="fc-anio"><?= e($anio) ?></span></td>
                            <td><span class="mov-badge <?= $esFiado ? 'mov-fiado' : 'mov-abono' ?>"><?= $esFiado ? 'Fiado' : 'Abono' ?></span></td>
                            <td class="col-detalle"><?= e($m['texto']) ?: '—' ?></td>
                            <td class="monto-col <?= $esFiado ? 'saldo-deuda' : 'saldo-ok' ?>"><?= ($esFiado ? '+' : '−') . clp($m['monto']) ?></td>
                            <?php if ($esAdmin): ?>
                            <td class="col-accion">
                                <span class="acciones-fila">
                                    <a class="btn-icono" title="Editar" aria-label="Editar"
                                       href="cliente.php?id=<?= (int)$id ?>&amp;<?= $esFiado ? 'editar_fiado' : 'editar_abono' ?>=<?= (int)$m['id'] ?>#registrar"><?= icono('lapiz') ?></a>
                                    <form method="post" class="inline-form" onsubmit="return confirm('¿Eliminar este movimiento?')">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="accion" value="<?= $esFiado ? 'eliminar_fiado' : 'eliminar_abono' ?>">
                                        <input type="hidden" name="ref_id" value="<?= (int)$m['id'] ?>">
                                        <button class="btn-icono peligro" type="submit" title="Eliminar" aria-label="Eliminar"><?= icono('basurero') ?></button>
                                    </form>
                                </span>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
        </div>
    </div>

    <script>
    // Menú "Opciones" de esta ficha: se cierra solo al hacer clic afuera
    // (mismo patrón ya usado en productos.php/pos/index.php).
    (function () {
        var menu = document.querySelector('.cc-opciones-movil');
        if (!menu) return;
        document.addEventListener('click', function (e) {
            if (!menu.contains(e.target)) menu.removeAttribute('open');
        });
    })();

    // Compartir saldo como imagen (Fiados, 2026-12-22): se dibuja a mano en un
    // <canvas> (sin librerías externas) y se comparte con la Web Share API, o
    // se descarga si el navegador/dispositivo no la soporta. El saldo SIEMPRE
    // se vuelve a consultar al servidor justo al presionar el botón (nunca el
    // que ya tenía la página cargado) -- ver FiadosController::saldoJson().
    (function () {
        var clienteId = <?= (int)$id ?>;
        // Valores de respaldo (negocio/color/nombre no cambian) por si la
        // consulta de saldo fallara antes de tener nada mejor; el saldo de
        // acá NUNCA se usa para compartir, solo re-calculado se comparte.
        var datos = <?= json_encode([
            'negocio'   => $cliente['negocio_nombre'],
            'color'     => $cliente['negocio_color'] ?: '#8e44ad',
            'cliente'   => $nombreCompleto,
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

        function envolverTexto(ctx, texto, maxAncho) {
            var palabras = texto.split(' '), lineas = [], actual = '';
            for (var i = 0; i < palabras.length; i++) {
                var prueba = actual ? actual + ' ' + palabras[i] : palabras[i];
                if (ctx.measureText(prueba).width > maxAncho && actual) {
                    lineas.push(actual);
                    actual = palabras[i];
                } else {
                    actual = prueba;
                }
            }
            if (actual) lineas.push(actual);
            return lineas;
        }

        function ajustarFuente(ctx, texto, maxAncho, tamInicial, peso) {
            var tam = tamInicial;
            while (tam > 22) {
                ctx.font = peso + ' ' + tam + 'px "Segoe UI", system-ui, sans-serif';
                if (ctx.measureText(texto).width <= maxAncho) break;
                tam -= 2;
            }
            return tam;
        }

        function generarCanvas(saldo, esDeuda) {
            var ancho = 600, alto = 800, escala = 3;
            var cv = document.createElement('canvas');
            cv.width = ancho * escala; cv.height = alto * escala;
            var ctx = cv.getContext('2d');
            ctx.scale(escala, escala);

            // Tarjeta blanca con bordes redondeados.
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, ancho, alto);

            // Banda superior con el color del negocio (o morado de Fiados).
            var altoBanda = 140;
            ctx.fillStyle = datos.color;
            ctx.fillRect(0, 0, ancho, altoBanda);
            ctx.fillStyle = '#ffffff';
            ctx.font = '700 22px "Segoe UI", system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(datos.negocio.toUpperCase(), ancho / 2, altoBanda / 2 + 8);

            var y = altoBanda + 90;

            // Nombre del cliente (ajustable a 1-2 líneas).
            ctx.fillStyle = '#2c3e50';
            ctx.font = '700 30px "Segoe UI", system-ui, sans-serif';
            var lineasNombre = envolverTexto(ctx, datos.cliente, ancho - 80);
            lineasNombre.slice(0, 2).forEach(function (linea) {
                ctx.fillText(linea, ancho / 2, y);
                y += 38;
            });

            y += 36;
            ctx.fillStyle = '#6c757d';
            ctx.font = '600 15px "Segoe UI", system-ui, sans-serif';
            ctx.fillText('SALDO PENDIENTE', ancho / 2, y);

            y += 66;
            var montoTexto = '$' + Math.round(Math.abs(saldo)).toLocaleString('es-CL');
            var tamMonto = ajustarFuente(ctx, montoTexto, ancho - 80, 64, '700');
            ctx.fillStyle = esDeuda ? '#dc3545' : '#27ae60';
            ctx.font = '700 ' + tamMonto + 'px "Segoe UI", system-ui, sans-serif';
            ctx.fillText(montoTexto, ancho / 2, y);

            y += 70;
            ctx.strokeStyle = '#dde1e6';
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(ancho / 2 - 90, y);
            ctx.lineTo(ancho / 2 + 90, y);
            ctx.stroke();

            y += 46;
            var fecha = new Intl.DateTimeFormat('es-CL', {
                timeZone: 'America/Santiago', day: 'numeric', month: 'long', year: 'numeric'
            }).format(new Date());
            ctx.fillStyle = '#6c757d';
            ctx.font = '400 15px "Segoe UI", system-ui, sans-serif';
            ctx.fillText('Actualizado al ' + fecha, ancho / 2, y);

            return cv;
        }

        function nombreArchivo() {
            var slug = datos.cliente.toLowerCase()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
            return 'saldo_' + (slug || 'cliente') + '.png';
        }

        function descargar(blob) {
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url; a.download = nombreArchivo();
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
        }

        // Vuelve a consultar el saldo al servidor (nunca el que ya tenía la
        // página) justo al presionar "Compartir saldo" -- cliente_saldo.php
        // (FiadosController::saldoJson()).
        function obtenerSaldoFresco() {
            return fetch('cliente_saldo.php?id=' + clienteId, { credentials: 'same-origin' })
                .then(function (resp) {
                    if (!resp.ok) throw new Error('http ' + resp.status);
                    return resp.json();
                })
                .then(function (json) {
                    if (json.error) throw new Error(json.error);
                    return json;
                });
        }

        // Refleja el saldo recién consultado también en la ficha, sin recargar
        // la página (encabezado de escritorio y de móvil).
        function actualizarSaldoEnPantalla(json) {
            [document.getElementById('saldoDesktop'), document.getElementById('saldoMovil')].forEach(function (el) {
                if (!el) return;
                el.textContent = json.saldo_texto;
                el.classList.toggle('saldo-deuda', json.es_deuda);
                el.classList.toggle('saldo-ok', !json.es_deuda);
            });
        }

        var botones = document.querySelectorAll('.js-compartir-saldo');
        var solicitudEnCurso = false; // evita dos solicitudes si se presiona repetido

        function alternarCarga(activo) {
            botones.forEach(function (btn) { btn.disabled = activo; });
        }

        function compartirSaldo() {
            if (solicitudEnCurso) return;
            solicitudEnCurso = true;
            alternarCarga(true);

            obtenerSaldoFresco().then(function (json) {
                actualizarSaldoEnPantalla(json);
                datos.cliente = json.cliente || datos.cliente;
                datos.negocio = json.negocio || datos.negocio;
                datos.color = json.negocio_color || datos.color;

                var canvas = generarCanvas(json.saldo, json.es_deuda);
                canvas.toBlob(function (blob) {
                    if (!blob) { alert('No se pudo generar la imagen.'); return; }
                    var archivo;
                    try { archivo = new File([blob], nombreArchivo(), { type: 'image/png' }); } catch (e) { archivo = null; }
                    if (archivo && navigator.canShare && navigator.canShare({ files: [archivo] })) {
                        navigator.share({ files: [archivo], title: 'Saldo de ' + datos.cliente })
                            .catch(function () { /* el usuario cancelo el compartir, no hacer nada */ });
                    } else {
                        descargar(blob);
                    }
                }, 'image/png');
            }).catch(function () {
                alert('No se pudo actualizar el saldo. Revisa tu conexión e inténtalo de nuevo.');
            }).finally(function () {
                solicitudEnCurso = false;
                alternarCarga(false);
            });
        }

        botones.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var menuAbierto = btn.closest('.menu-acciones');
                if (menuAbierto) menuAbierto.removeAttribute('open');
                compartirSaldo();
            });
        });
    })();
    </script>
    <?php pie_dashboard(); ?>
