<?php
/**
 * Vista de app/Controllers/GastosController::formulario().
 * Variables disponibles: $usuario, $negocios, $id, $gasto, $categorias, $error,
 * $aviso, $titulo, $puedeGestionar (false = vendedora con permiso limitado,
 * solo puede crear), $volverA (gastos.php o home.php según $puedeGestionar),
 * $cajaInfo (null = gasto manual; array = caja/turno de origen, ver
 * lib/pos.php::caja_de_gasto()), $cajaAbierta (bool).
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
$fmtFH = fn($v) => $v ? date('d-m-Y H:i', strtotime($v)) : '—';
?>
<?php cabecera_dashboard($usuario, 'gastos', $titulo); ?>
    <div class="contenido">
        <div class="form-pagina form-pagina-ancha">
            <div class="cab-modulo modulo-rojo">
                <div class="cab-modulo-tit">
                    <span class="modulo-badge"><?= icono('gastos') ?></span>
                    <h2><?= $titulo ?></h2>
                </div>
                <a class="btn gris" href="<?= h($volverA) ?>">Volver</a>
            </div>
            <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>
            <?php if ($aviso): ?><div class="aviso-flash flash-ok"><?= e($aviso) ?></div><?php endif; ?>

            <?php if ($cajaInfo): ?>
            <div class="panel">
                <h2 class="panel-titulo">Caja y turno de origen</h2>
                <p class="texto-ayuda">
                    Este gasto se generó desde una salida de efectivo en el POS — no es un gasto manual.<br>
                    Caja: <strong><?= e($cajaInfo['caja'] ?: 'Sin nombre') ?></strong>
                    · Cajero: <strong><?= e($cajaInfo['cajero'] ?? '—') ?></strong><br>
                    <?php if ($cajaAbierta): ?>
                        Turno <span class="badge-origen b-caja">Abierto</span> desde <?= e($fmtFH($cajaInfo['abierto_en'])) ?>.
                    <?php else: ?>
                        Turno <span class="badge-origen b-manual">Cerrado</span> el <?= e($fmtFH($cajaInfo['cerrado_en'])) ?>
                        <?php if ($cajaInfo['corte_id']): ?>
                            · <a href="corte.php?id=<?= (int)$cajaInfo['corte_id'] ?>">Ver corte</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </p>
            </div>
            <?php endif; ?>

            <div class="panel">
            <form method="post">
                <?= campo_csrf() ?>
                <?php if (!$id && count($negocios) > 1): ?>
                <div class="campo">
                    <label>Negocio *</label>
                    <select name="negocio_id">
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>"
                                <?= (int)$gasto['negocio_id'] === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php else: ?>
                    <input type="hidden" name="negocio_id" value="<?= (int)$gasto['negocio_id'] ?>">
                <?php endif; ?>
                <div class="campo">
                    <label>Categoría *</label>
                    <select name="categoria_id">
                        <?php foreach ($categorias as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"
                                <?= (int)$gasto['categoria_id'] === (int)$c['id'] ? 'selected' : '' ?>>
                                <?= e($c['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$categorias && $puedeGestionar): ?>
                        <p class="texto-ayuda">No hay categorías activas. Crea una en
                           <a href="categorias_gasto.php">Categorías</a>.</p>
                    <?php elseif (!$categorias): ?>
                        <p class="texto-ayuda">No hay categorías activas. Pídele a un administrador que cree una.</p>
                    <?php endif; ?>
                </div>
                <div class="campo">
                    <label>Fecha *</label>
                    <input type="date" name="fecha" value="<?= e($gasto['fecha']) ?>" required
                           <?= $cajaInfo ? 'disabled' : '' ?>>
                    <?php if ($cajaInfo): ?>
                        <p class="texto-ayuda">La fecha de un gasto de caja es siempre la del turno que lo generó.</p>
                    <?php endif; ?>
                </div>
                <div class="campo">
                    <label>Monto *</label>
                    <input type="text" name="monto" inputmode="numeric" placeholder="Ej: 45.000"
                           value="<?= e($gasto['monto']) ?>" required
                           <?= $cajaInfo ? 'readonly' : '' ?>>
                    <?php if ($cajaInfo): ?>
                        <p class="texto-ayuda">
                            El monto viene de una salida de caja y no se edita acá
                            <?= $cajaAbierta ? '(usa "Sincronizar monto" más abajo).' : '(la caja ya está cerrada).' ?>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="campo">
                    <label>Descripción</label>
                    <input type="text" name="descripcion" value="<?= e($gasto['descripcion']) ?>"
                           placeholder="Detalle del gasto (opcional)">
                </div>
                <div class="form-acciones">
                    <button class="btn" type="submit">Guardar</button>
                    <a class="btn gris" href="<?= h($volverA) ?>">Cancelar</a>
                    <?php if ($id && $puedeGestionar && !$cajaInfo): ?>
                    <button class="btn rojo" type="submit" form="form-eliminar" style="margin-left:auto"
                            onclick="return confirm('¿Eliminar este gasto? Esta acción no se puede deshacer.')">Eliminar</button>
                    <?php endif; ?>
                </div>
            </form>
            <?php if ($id && $puedeGestionar && !$cajaInfo): ?>
            <form method="post" id="form-eliminar">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="eliminar">
            </form>
            <?php endif; ?>
            </div>

            <?php if ($id && $puedeGestionar && $cajaInfo && $cajaAbierta): ?>
            <div class="panel zona-peligro">
                <h2 class="panel-titulo">Monto o eliminación (caja abierta)</h2>
                <p class="texto-ayuda">
                    Este gasto está vinculado a una caja todavía abierta: cambiar el monto o eliminarlo
                    también cambia el efectivo de esa caja. Marca la casilla para habilitar las acciones.
                </p>
                <label class="campo-check">
                    <input type="checkbox" id="confirmarCaja">
                    Entiendo que esto también cambia el efectivo de la caja abierta.
                </label>

                <form method="post" class="campo-fila" style="margin-top:10px">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="sincronizar_monto_caja">
                    <input type="hidden" name="confirmar_caja" value="1">
                    <div class="campo">
                        <label>Nuevo monto</label>
                        <input type="text" name="nuevo_monto" inputmode="numeric" placeholder="Ej: 45.000" required>
                    </div>
                    <button class="btn confirmarCajaBtn" type="submit" disabled style="align-self:flex-end">
                        Sincronizar monto
                    </button>
                </form>

                <form method="post" onsubmit="return confirm('¿Anular este gasto y revertir el efectivo de la caja? Esta acción no se puede deshacer.')"
                      style="margin-top:10px">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="eliminar">
                    <input type="hidden" name="confirmar_caja" value="1">
                    <button class="btn peligro confirmarCajaBtn" type="submit" disabled>Anular gasto y revertir caja</button>
                </form>
            </div>
            <script>
              (function () {
                var chk = document.getElementById('confirmarCaja');
                var btns = document.querySelectorAll('.confirmarCajaBtn');
                if (!chk) return;
                chk.addEventListener('change', function () {
                  btns.forEach(function (b) { b.disabled = !chk.checked; });
                });
              })();
            </script>
            <?php elseif ($id && $puedeGestionar && $cajaInfo && !$cajaAbierta): ?>
            <div class="panel">
                <p class="texto-ayuda">
                    Esta caja ya está cerrada: el monto y la eliminación de este gasto quedan bloqueados
                    para no desalinear el corte ya generado. Si hay un error, pide a un administrador que
                    lo revise manualmente.
                </p>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php pie_dashboard(); ?>
