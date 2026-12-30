<?php
/**
 * Vista de app/Controllers/CajaController::index().
 *
 * Fase 9 (despliegue): esta pantalla ya es la real (web/caja.php la puentea
 * directo a este Controlador), así que usa el layout completo del panel
 * (cabecera_dashboard/pie_dashboard), igual que el resto del sitio. Único
 * agregado respecto al archivo original: el campo CSRF en los 3 formularios
 * (hallazgo H3).
 *
 * Variables disponibles (ver CajaController): $usuario, $negocios, $esAdmin,
 * $sesion, $error, $aviso, $corteNuevo, $resumen, $movimientos,
 * $enEspera, $otrasAbiertas, $historial, $avisoLarga, $sesionesAbiertas.
 */
require_once dirname(__DIR__, 3) . '/lib/ui.php';
?>
<?php cabecera_dashboard($usuario, 'ventas', 'Caja', $temaPos); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-verde">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('caja') ?></span>
                <h2>Caja</h2>
            </div>
            <div class="cab-modulo-der">
                <?php if ($tieneFichaAsistencia): ?>
                    <!-- Sin jornada activa (ficha activa, $debeMarcarEntrada):
                         el botón palpita suave para llamar la atención en vez
                         del recuadro rojo + "Marcar mi entrada" de antes --
                         ver CajaController::index(). El botón en sí se queda
                         siempre plomo (como antes); el verde/gris de la
                         pelotita (#asisDotExterno, debajo) es lo que indica
                         si la jornada está activa. -->
                    <button type="button"
                            class="btn gris js-abrir-asistencia<?= $debeMarcarEntrada ? ' btn-asistencia-pulso' : '' ?>"
                            id="btnAsistencia">
                        <span class="punto-venta <?= $jornadaAbiertaPropia ? 'punto-venta-verde' : 'punto-venta-gris' ?>" id="asisDotExterno" style="margin-right:4px"></span>
                        Asistencia
                    </button>
                <?php endif; ?>
                <?php if ($sesion): ?>
                <a class="btn-pastilla btn-pastilla-verde" href="pos.php"><?= icono('ventas') ?> Ir a vender</a>
                <button type="button" class="btn-pastilla btn-pastilla-rojo btn-pastilla-sm" id="btnAbrirCerrarCaja"
                        <?= $enEspera > 0 ? 'disabled title="Tienes ventas en espera: cóbralas o descártalas antes de cerrar la caja."' : '' ?>>
                    <?= icono('caja') ?> Cerrar caja
                </button>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($tieneFichaAsistencia): ?>
        <!-- Un solo modal de Asistencia para toda la pantalla (ver
             CajaController::index()): normalmente es OPCIONAL (lo abre el
             botón de la cabecera, se puede cerrar como cualquier modal) pero
             cuando $debeDecidirJornada es true (Integración Caja <->
             Asistencia, Fase 7: se acaba de cerrar la última caja bajo tu
             responsabilidad y tu jornada sigue activa) se abre solo, pierde
             el botón "Cerrar" y el cierre por click afuera/Escape -- hay que
             elegir "Finalizar jornada" o "Continuar trabajando" sí o sí. El
             botón "Marcar mi entrada" del panel de abrir caja (más abajo)
             también reutiliza este mismo modal. -->
        <div class="modal-fondo" id="asisFondo" hidden></div>
        <section class="modal-confirmar" id="asisModal" hidden aria-label="Asistencia">
            <div class="modal-confirmar-icono"><?= icono('candado') ?></div>
            <h2>Asistencia</h2>
            <?php if ($debeDecidirJornada): ?>
                <p class="modal-confirmar-ayuda">
                    Ya no tienes ninguna caja abierta. Marca tu salida para finalizar tu jornada
                    laboral, o elige "Continuar trabajando" si vas a seguir en otra tarea sin
                    cerrarla todavía (nunca se cierra sola).
                </p>
            <?php endif; ?>
            <?php require __DIR__ . '/../partials/asistencia_marcar.php'; ?>
            <div class="modal-confirmar-btns">
                <?php if ($debeDecidirJornada): ?>
                    <button type="button" class="btn gris" id="btnContinuarTrabajando">Continuar trabajando</button>
                <?php else: ?>
                    <button type="button" class="btn gris" id="btnCerrarAsistencia">Cerrar</button>
                <?php endif; ?>
            </div>
        </section>
        <script>
        (function () {
            var fondo = document.getElementById('asisFondo'), modal = document.getElementById('asisModal'),
                btnCerrar = document.getElementById('btnCerrarAsistencia'),
                btnContinuar = document.getElementById('btnContinuarTrabajando'),
                obligatorio = <?= $debeDecidirJornada ? 'true' : 'false' ?>;
            if (!fondo || !modal) return;
            function abrir() { fondo.hidden = false; modal.hidden = false; }
            function cerrar() { fondo.hidden = true; modal.hidden = true; }
            // Todo botón marcado con esta clase abre el mismo modal: el de la
            // cabecera ("Asistencia") y, cuando corresponda, el de "Marcar mi
            // entrada" del panel de abrir caja. Delegado en document porque
            // este script corre ANTES de que el HTML de más abajo (el botón
            // "Marcar mi entrada") exista todavía en el DOM.
            document.addEventListener('click', function (e) {
                if (e.target.closest('.js-abrir-asistencia')) abrir();
            });
            if (btnCerrar) btnCerrar.addEventListener('click', cerrar);
            if (btnContinuar) btnContinuar.addEventListener('click', cerrar);
            if (!obligatorio) {
                fondo.addEventListener('click', cerrar);
                document.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Escape' && !modal.hidden) cerrar();
                });
            }
            // Tras marcar entrada o salida desde adentro de este modal,
            // recargar: el servidor vuelve a decidir si ya puede abrir caja
            // o si ya no hace falta seguir preguntando por la jornada.
            document.addEventListener('asistenciaMarcada', function () { location.reload(); });
            if (obligatorio) abrir();
        })();
        </script>
        <?php endif; ?>

        <?php if ($avisoJornadaLarga): ?>
            <p class="aviso-caja-larga"><?= icono('reloj') ?> <?= h($avisoJornadaLarga) ?></p>
        <?php endif; ?>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= h($error) ?></div><?php endif; ?>
        <?php if ($aviso): ?>
            <div class="aviso-flash flash-ok">
                <?= h($aviso) ?>
                <?php if ($corteNuevo): ?>
                    <a href="corte.php?id=<?= $corteNuevo ?>">Ver el corte</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!$sesion): ?>
            <!-- ================= Abrir caja ================= -->
            <div class="panel">
                <h2 class="panel-titulo"><?= icono('caja') ?> Abrir caja</h2>
                <p class="ec-intro">
                    Declara con cuánto efectivo parte la caja (el sencillo para dar vuelto).
                    Al cerrar el turno se comparará con lo que cuentes.
                </p>
                <!-- Ventas de un turno anterior que siguen en este equipo (script del final). -->
                <div class="aviso-flash flash-aviso aviso-pendientes" id="avisoPendientesSinCaja" hidden></div>

                <?php if ($sesionesAbiertas): ?>
                <div class="aviso-cajas-abiertas">
                    <p>
                        <strong>Cajas abiertas ahora mismo:</strong>
                        <?php foreach ($sesionesAbiertas as $s): ?>
                            <span class="chip-caja-abierta">
                                <?= h($s['caja'] ?: 'Caja') ?> · <?= h($s['negocio_nombre']) ?>
                                <small>(<?= h($s['cajero'] ?: '—') ?>, desde <?= h(substr((string)$s['abierto_en'], 11, 5)) ?>)</small>
                            </span>
                        <?php endforeach; ?>
                    </p>
                </div>
                <?php endif; ?>

                <?php if (!$negocios): ?>
                    <p class="vacio">No tienes negocios asignados.</p>
                <?php else: ?>
                <!-- Integración Caja <-> Asistencia (Fase 7): con ficha de
                     trabajador activa, no se puede abrir ninguna caja sin
                     antes marcar la entrada -- revalidado en el servidor
                     (CajaController::abrir()); esto solo evita el viaje en
                     vano. Ya no hay recuadro ni botón propios acá: el botón
                     "Asistencia" de la cabecera palpita para llamar la
                     atención (ver btn-asistencia-pulso en estilo.css) y abre
                     el mismo modal único de Asistencia. -->
                <form method="post" class="filtros" id="formAbrirCaja">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="abrir">
                    <?php if ($debeMarcarEntrada && $esAdmin): ?>
                    <!-- Excepción administrativa de emergencia (solo admin):
                         requiere motivo obligatorio, queda en Auditoría
                         aparte (ver CajaController::abrir()). -->
                    <details class="bloque" id="bloqueExcepcionEmergencia">
                        <summary>¿No puedes marcar? Abrir con excepción administrativa de emergencia</summary>
                        <div class="bloque-cuerpo">
                            <p class="campo-ayuda">
                                Esto abre la caja sin marcar tu entrada. Queda registrado en Auditoría
                                con el motivo que escribas -- úsalo solo si de verdad no puedes marcar
                                (ej. PIN olvidado, dispositivo revocado, falla del sistema).
                            </p>
                            <div class="campo">
                                <label>Motivo de la excepción (obligatorio)</label>
                                <textarea name="excepcion_motivo" id="txtExcepcionMotivo" rows="2" style="width:100%"
                                          placeholder="Ej: el dispositivo autorizado quedó revocado y todavía no hay uno nuevo"></textarea>
                            </div>
                            <label style="display:flex;align-items:center;gap:8px;font-weight:400">
                                <input type="checkbox" name="excepcion_emergencia" value="1" id="chkExcepcionEmergencia" style="width:auto">
                                Usar esta excepción para abrir la caja ahora
                            </label>
                        </div>
                    </details>
                    <?php endif; ?>
                    <?php if (count($negocios) > 1): ?>
                    <div class="campo">
                        <label>Negocio</label>
                        <select name="negocio_id" id="abrirNegocioId">
                            <?php foreach ($negocios as $n): ?>
                                <option value="<?= (int)$n['id'] ?>"><?= h($n['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="campo-ayuda">El local donde abrirás el turno</small>
                    </div>
                    <?php else: ?>
                        <input type="hidden" name="negocio_id" value="<?= (int)$negocios[0]['id'] ?>">
                    <?php endif; ?>
                    <input type="hidden" name="tipo" id="abrirCajaTipo" value="fisica">
                    <div class="campo">
                        <label>Caja</label>
                        <select name="caja" id="abrirCajaNombre" style="min-width:180px">
                            <option value="Principal" data-tipo="fisica">Principal</option>
                            <option value="Secundaria" data-tipo="fisica">Secundaria</option>
                            <option value="Express" data-tipo="express">Express (celular, sin efectivo)</option>
                        </select>
                        <small class="campo-ayuda">Cuál vas a usar hoy</small>
                    </div>
                    <div class="campo" id="campoFondoInicial">
                        <label>Fondo inicial</label>
                        <input type="text" name="fondo_inicial" id="abrirCajaFondo" placeholder="0" inputmode="numeric" maxlength="7">
                        <small class="campo-ayuda">Máximo $300.000</small>
                    </div>
                    <div class="campo">
                        <label>&nbsp;</label>
                        <button class="btn verde" type="submit" id="btnAbrirCaja">Abrir caja</button>
                    </div>
                </form>
                <p class="aviso-caja-larga" id="avisoCajaDuplicada" hidden></p>

                <!-- ====== Confirmación antes de abrir (pop-up propio) ====== -->
                <div class="modal-fondo" id="confirmarAbrirFondo" hidden></div>
                <section class="modal-confirmar" id="confirmarAbrirCaja" hidden aria-label="Confirmar apertura de caja">
                    <div class="modal-confirmar-icono"><?= icono('caja') ?></div>
                    <h2>¿Estás segura de iniciar esta caja?</h2>
                    <p class="modal-confirmar-ayuda">Revisa los datos: una vez abierta, todas las ventas de este turno quedarán registradas aquí.</p>
                    <dl class="modal-confirmar-datos">
                        <div><dt>Negocio</dt><dd id="confNegocio">—</dd></div>
                        <div><dt>Caja</dt><dd id="confCaja">—</dd></div>
                        <div><dt>Monto inicial</dt><dd id="confFondo">—</dd></div>
                    </dl>
                    <p class="modal-confirmar-aviso" id="confAviso" hidden></p>
                    <p class="modal-confirmar-aviso" id="confExcepcion" hidden></p>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCancelarAbrir">Cancelar</button>
                        <button type="button" class="btn verde" id="btnConfirmarAbrir">Iniciar caja</button>
                    </div>
                </section>

                <script>
                // Sesiones hoy abiertas en los negocios visibles (ver CajaController):
                // sirve solo para avisar si el nombre elegido ya está en uso en ESE
                // negocio — no bloquea nada, la vendedora decide igual (ver el
                // análisis sobre "combo con aviso, no ocultar").
                var SESIONES_ABIERTAS = <?= json_encode(array_map(fn($s) => [
                    'negocio_id' => (int)$s['negocio_id'],
                    'caja'       => (string)($s['caja'] ?? ''),
                    'cajero'     => (string)($s['cajero'] ?? ''),
                    'abierto_en' => (string)($s['abierto_en'] ?? ''),
                ], $sesionesAbiertas), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

                // Pop-up propio (no confirm() nativo) para revisar negocio/caja/monto
                // antes de abrir: evita que una vendedora deje el turno entero
                // (ventas, stock, corte) pegado al negocio equivocado por apretar
                // mal el selector o no fijarse en el monto. También avisa (sin
                // bloquear) si ese nombre de caja ya está abierto en ese negocio.
                (function () {
                    var form   = document.getElementById('formAbrirCaja'),
                        selNeg = document.getElementById('abrirNegocioId'),
                        selCaja = document.getElementById('abrirCajaNombre'),
                        txtFondo = document.getElementById('abrirCajaFondo'),
                        campoFondo = document.getElementById('campoFondoInicial'),
                        inputTipo = document.getElementById('abrirCajaTipo'),
                        avisoInline = document.getElementById('avisoCajaDuplicada'),
                        fondoModal = document.getElementById('confirmarAbrirFondo'),
                        modal  = document.getElementById('confirmarAbrirCaja'),
                        confNegocio = document.getElementById('confNegocio'),
                        confCaja = document.getElementById('confCaja'),
                        confFondo = document.getElementById('confFondo'),
                        confAviso = document.getElementById('confAviso'),
                        confExcepcion = document.getElementById('confExcepcion'),
                        btnOk  = document.getElementById('btnConfirmarAbrir'),
                        btnCancelar = document.getElementById('btnCancelarAbrir'),
                        btnAbrirCaja = document.getElementById('btnAbrirCaja'),
                        chkExcepcion = document.getElementById('chkExcepcionEmergencia'),
                        txtMotivoExcepcion = document.getElementById('txtExcepcionMotivo');
                    if (!form || !modal || !fondoModal) return;

                    // Integración Caja <-> Asistencia (Fase 7): con
                    // $debeMarcarEntrada, el botón de abrir caja empieza
                    // deshabilitado -- solo se habilita si un admin activa la
                    // excepción de emergencia con un motivo real. El servidor
                    // vuelve a exigir exactamente esto mismo (nunca confía en
                    // que el botón ya estaba habilitado).
                    var debeMarcarEntrada = <?= $debeMarcarEntrada ? 'true' : 'false' ?>;
                    function actualizarBotonAbrir() {
                        if (!debeMarcarEntrada) { return; }
                        var excepcionOk = !!(chkExcepcion && chkExcepcion.checked
                            && txtMotivoExcepcion && txtMotivoExcepcion.value.trim().length >= 5);
                        btnAbrirCaja.disabled = !excepcionOk;
                    }
                    if (debeMarcarEntrada) {
                        btnAbrirCaja.disabled = true;
                        if (chkExcepcion) chkExcepcion.addEventListener('change', actualizarBotonAbrir);
                        if (txtMotivoExcepcion) txtMotivoExcepcion.addEventListener('input', actualizarBotonAbrir);
                    }

                    function negocioIdElegido() {
                        if (selNeg) return parseInt(selNeg.value, 10);
                        var hidden = form.querySelector('input[name=negocio_id]');
                        return hidden ? parseInt(hidden.value, 10) : 0;
                    }
                    function nombreNegocio() {
                        if (selNeg) return selNeg.options[selNeg.selectedIndex].text;
                        return '<?= count($negocios) === 1 ? h($negocios[0]['nombre']) : '' ?>';
                    }
                    function formatoFondo() {
                        var v = (txtFondo.value || '').replace(/[^0-9]/g, '');
                        if (v === '') return '$0';
                        return '$' + v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                    }
                    // Caja Express no maneja efectivo: no tiene sentido pedir un
                    // fondo inicial. Se oculta el campo y se guarda el tipo
                    // elegido en un input aparte (no se adivina del nombre).
                    function actualizarTipo() {
                        var tipo = selCaja.options[selCaja.selectedIndex].dataset.tipo || 'fisica';
                        inputTipo.value = tipo;
                        campoFondo.hidden = (tipo === 'express');
                        if (tipo === 'express') txtFondo.value = '';
                    }
                    // Busca si YA hay una caja abierta con ese mismo nombre en ese
                    // mismo negocio (cada negocio se evalúa por separado).
                    function sesionDuplicada() {
                        var negId = negocioIdElegido(), caja = selCaja.value;
                        for (var i = 0; i < SESIONES_ABIERTAS.length; i++) {
                            var s = SESIONES_ABIERTAS[i];
                            if (s.negocio_id === negId && s.caja === caja) return s;
                        }
                        return null;
                    }
                    function textoDuplicada(s) {
                        var hora = (s.abierto_en || '').substr(11, 5);
                        return 'Ya hay una caja "' + s.caja + '" abierta en este negocio' +
                               (s.cajero ? ', abierta por ' + s.cajero : '') +
                               (hora ? ' desde las ' + hora : '') +
                               '. Puedes continuar igual o elegir otro nombre.';
                    }
                    function revisarDuplicada() {
                        var s = sesionDuplicada();
                        if (s) {
                            avisoInline.textContent = textoDuplicada(s);
                            avisoInline.hidden = false;
                        } else {
                            avisoInline.hidden = true;
                        }
                        return s;
                    }
                    function abrirModal() {
                        confNegocio.textContent = nombreNegocio();
                        confCaja.textContent = selCaja.options[selCaja.selectedIndex].text;
                        confFondo.textContent = inputTipo.value === 'express'
                            ? 'No aplica (sin efectivo)' : formatoFondo();
                        var s = revisarDuplicada();
                        if (s) {
                            confAviso.textContent = textoDuplicada(s);
                            confAviso.hidden = false;
                        } else {
                            confAviso.hidden = true;
                        }
                        if (debeMarcarEntrada && chkExcepcion && chkExcepcion.checked) {
                            confExcepcion.textContent = 'Se abrirá sin marcar tu entrada (excepción administrativa de emergencia). Motivo: "'
                                + (txtMotivoExcepcion.value.trim() || '—') + '".';
                            confExcepcion.hidden = false;
                        } else {
                            confExcepcion.hidden = true;
                        }
                        fondoModal.hidden = false;
                        modal.hidden = false;
                        btnOk.focus();
                    }
                    function cerrarModal() {
                        fondoModal.hidden = true;
                        modal.hidden = true;
                    }

                    if (selNeg) selNeg.addEventListener('change', revisarDuplicada);
                    selCaja.addEventListener('change', function () { actualizarTipo(); revisarDuplicada(); });
                    actualizarTipo();
                    revisarDuplicada();

                    // Separador de miles en vivo (formato chileno: "." cada 3
                    // dígitos), mismo patrón que "Agregar factura" — parsear_monto()
                    // en lib/ui.php ya sabe leer "20.000" tal cual se ve en pantalla.
                    // Tope de $300.000 (y de paso, nunca más de 6 dígitos): el
                    // servidor vuelve a validar esto mismo en CajaController::abrir().
                    var FONDO_MAXIMO = 300000;
                    function formatoMiles(v) {
                        v = String(v || '').replace(/[^0-9]/g, '').slice(0, 6);
                        if (v === '') return '';
                        if (parseInt(v, 10) > FONDO_MAXIMO) v = String(FONDO_MAXIMO);
                        return v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                    }
                    txtFondo.addEventListener('input', function () {
                        var pos = txtFondo.selectionStart, antes = txtFondo.value.length;
                        txtFondo.value = formatoMiles(txtFondo.value);
                        txtFondo.selectionStart = txtFondo.selectionEnd = pos + (txtFondo.value.length - antes);
                    });

                    form.addEventListener('submit', function (ev) {
                        if (modal.dataset.confirmado === '1') return;
                        ev.preventDefault();
                        if (debeMarcarEntrada) { actualizarBotonAbrir(); if (btnAbrirCaja.disabled) return; }
                        abrirModal();
                    });
                    btnCancelar.addEventListener('click', cerrarModal);
                    fondoModal.addEventListener('click', cerrarModal);
                    document.addEventListener('keydown', function (ev) {
                        if (ev.key === 'Escape' && !modal.hidden) cerrarModal();
                    });
                    btnOk.addEventListener('click', function () {
                        modal.dataset.confirmado = '1';
                        form.requestSubmit ? form.requestSubmit() : form.submit();
                    });
                })();
                </script>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- ================= Turno abierto ================= -->
            <div class="panel panel-turno">
                <div class="turno-cab">
                    <div class="turno-cab-ic"><?= icono('caja') ?></div>
                    <div class="turno-cab-tit">
                        <h2>
                            <?= h($sesion['caja'] ?: 'Caja') ?> · <?= h($sesion['negocio_nombre']) ?>
                            <?php if ($esExpress): ?><span class="badge-express">Sin efectivo</span><?php endif; ?>
                        </h2>
                        <p class="ec-intro">Turno abierto desde <?= h($sesion['abierto_en']) ?>.</p>
                    </div>
                </div>
                <?php if ($avisoLarga): ?>
                    <p class="aviso-caja-larga"><?= icono('reloj') ?> <?= h($avisoLarga) ?></p>
                <?php endif; ?>
                <!-- Ventas que NO están sumadas en este turno (ver assets/pos-pendientes.js
                     y CajaController::avisoVentasSinRegistrar()). Lo llena el script
                     del final de la página; queda oculto si no hay ninguna. -->
                <div class="aviso-flash flash-aviso aviso-pendientes" id="avisoPendientes" hidden></div>
                <?php if ($enEspera > 0): ?>
                    <div class="aviso-flash flash-error">
                        Tienes <?= (int)$enEspera ?> venta<?= $enEspera > 1 ? 's' : '' ?>
                        en espera sin terminar. Cóbralas o descártalas antes de cerrar la caja.
                    </div>
                <?php endif; ?>

                <div class="stat-destacado-solo t-verde">
                    <span class="stat-label">Efectivo esperado en el cajón</span>
                    <span class="stat-valor"><?= clp($resumen['efectivo_esperado']) ?: '$0' ?></span>
                </div>

                <div class="ingresos-stats stats-compactas">
                    <div class="stat-card">
                        <span class="stat-label">Fondo inicial</span>
                        <span class="stat-valor"><?= clp($resumen['fondo_inicial']) ?></span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-label">Ventas del turno</span>
                        <span class="stat-valor"><?= clp($resumen['ventas_total']) ?: '$0' ?></span>
                        <span class="stat-comp texto-tenue"><?= (int)$resumen['numero_ventas'] ?> venta(s)</span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-label">Ventas en efectivo</span>
                        <span class="stat-valor valor-verde"><?= clp($resumen['ventas_efectivo']) ?: '$0' ?></span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-label">Entradas de efectivo</span>
                        <span class="stat-valor"><?= clp($resumen['entradas']) ?: '$0' ?></span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-label">Salidas de efectivo</span>
                        <span class="stat-valor valor-rojo"><?= $resumen['salidas'] > 0 ? '− ' . clp($resumen['salidas']) : '$0' ?></span>
                    </div>
                </div>
            </div>

            <!-- ================= Entradas / salidas ================= -->
            <?php if (!$esExpress): ?>
            <?php
                $totalEntradas = array_sum(array_map(
                    fn($m) => $m['tipo'] === 'entrada' ? (float)$m['monto'] : 0, $movimientos
                ));
                $totalSalidas = array_sum(array_map(
                    fn($m) => $m['tipo'] === 'salida' ? (float)$m['monto'] : 0, $movimientos
                ));
            ?>
            <div class="panel panel-filtros<?= $movimientos ? '' : ' colapsado' ?>" id="panelMovimientos">
                <button type="button" class="panel-filtros-cab" id="btnToggleMovimientos"
                        aria-expanded="<?= $movimientos ? 'true' : 'false' ?>">
                    <span class="panel-filtros-cab-izq">
                        <h2>Entradas y salidas de efectivo</h2>
                        <?php if ($movimientos): ?>
                            <span class="panel-filtros-resumen">
                                <?= count($movimientos) ?> movimiento<?= count($movimientos) > 1 ? 's' : '' ?>
                                · +<?= clp($totalEntradas) ?> / −<?= clp($totalSalidas) ?>
                            </span>
                        <?php endif; ?>
                    </span>
                    <span class="chevron"><?= icono('chevron') ?></span>
                </button>
                <div class="panel-colapsable-cuerpo">
                <p class="ec-intro">
                    Una <strong>salida</strong> es plata que sale del cajón (pagar el pan al
                    proveedor, un retiro). Una <strong>entrada</strong> es plata que se agrega
                    (por ejemplo, el abono de un fiado que se pagó en efectivo).
                </p>

                <button type="button" class="btn" id="btnMostrarMov">Registrar movimiento</button>

                <form method="post" class="filtros mov-form" id="movForm" hidden>
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="movimiento">
                    <div class="campo">
                        <label>Tipo</label>
                        <select name="tipo" id="movTipo">
                            <option value="salida">Salida</option>
                            <option value="entrada">Entrada</option>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Monto</label>
                        <div class="campo-peso">
                            <span class="campo-peso-signo">$</span>
                            <input type="text" name="monto" inputmode="numeric" required>
                        </div>
                    </div>
                    <div class="campo" style="flex:1 1 220px">
                        <label id="movMotivoLbl">Motivo *</label>
                        <input type="text" name="motivo" id="movMotivo" required
                               style="width:100%">
                    </div>
                    <div class="campo">
                        <label>&nbsp;</label>
                        <button class="btn" type="submit">Registrar</button>
                        <button class="btn gris" type="button" id="btnCancelarMov">Cancelar</button>
                    </div>
                </form>
                <script>
                (function () {
                    var btnMostrar = document.getElementById('btnMostrarMov'),
                        form = document.getElementById('movForm'),
                        btnCancelar = document.getElementById('btnCancelarMov'),
                        tipo = document.getElementById('movTipo'),
                        campo = document.getElementById('movMotivo'),
                        lbl = document.getElementById('movMotivoLbl');
                    if (!tipo || !campo || !lbl) return;

                    // El motivo es obligatorio solo al sacar plata (el backend lo
                    // vuelve a validar; esto es para avisar antes de enviar).
                    tipo.addEventListener('change', function () {
                        var salida = tipo.value === 'salida';
                        campo.required = salida;
                        lbl.textContent = salida ? 'Motivo *' : 'Motivo (opcional)';
                    });

                    // El formulario parte oculto: solo el botón. Se despliega al
                    // pedirlo, para que la pantalla muestre primero lo importante
                    // (el historial de movimientos), no un formulario vacío.
                    if (btnMostrar && form) {
                        btnMostrar.addEventListener('click', function () {
                            form.hidden = false;
                            btnMostrar.hidden = true;
                            tipo.focus();
                        });
                    }
                    if (btnCancelar) {
                        btnCancelar.addEventListener('click', function () {
                            form.hidden = true;
                            form.reset();
                            lbl.textContent = 'Motivo *';
                            campo.required = true;
                            btnMostrar.hidden = false;
                        });
                    }
                })();
                </script>

                <?php if ($movimientos): ?>
                    <div class="tabla-wrap">
                        <table>
                            <thead><tr>
                                <th>Hora</th><th>Tipo</th><th>Motivo</th><th>Quién</th><th class="monto-col">Monto</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($movimientos as $m): ?>
                                <?php $esSalida = $m['tipo'] === 'salida'; ?>
                                <tr>
                                    <td><?= h(substr((string)$m['creado_en'], 11, 5)) ?></td>
                                    <td>
                                        <span class="badge-mov <?= $esSalida ? 'b-salida' : 'b-entrada' ?>">
                                            <?= $esSalida ? 'Salida' : 'Entrada' ?>
                                        </span>
                                    </td>
                                    <td><?= h($m['motivo'] ?: '—') ?></td>
                                    <td><?= h($m['usuario'] ?: '—') ?></td>
                                    <td class="monto-col <?= $esSalida ? 'valor-rojo' : 'valor-verde' ?>">
                                        <?= ($esSalida ? '− ' : '+ ') . clp($m['monto']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="vacio">Sin movimientos de efectivo en este turno.</p>
                <?php endif; ?>
                </div>
            </div>
            <script>
              (function () {
                var panel = document.getElementById('panelMovimientos');
                var btn = document.getElementById('btnToggleMovimientos');
                if (!panel || !btn) return;
                btn.addEventListener('click', function () {
                  var abierto = !panel.classList.contains('colapsado');
                  panel.classList.toggle('colapsado', abierto);
                  btn.setAttribute('aria-expanded', abierto ? 'false' : 'true');
                });
              })();
            </script>
            <?php endif; ?>

            <!-- ================= Cerrar caja: ya no es un panel en la página,
                 vive en el botón de la cabecera + el modal de abajo. El
                 bloqueo por ventas en espera se avisa arriba, junto al
                 resumen del turno (ver "$enEspera" más arriba). ===== -->
            <?php if ($enEspera <= 0 && $esExpress): ?>
            <!-- ====== Cerrar caja Express (pop-up liviano: sin contador) ====== -->
            <div class="modal-fondo" id="cerrarCajaExpressFondo" hidden></div>
            <section class="modal-confirmar" id="modalCerrarCajaExpress" hidden aria-label="Cerrar caja">
                <div class="modal-confirmar-icono"><?= icono('caja') ?></div>
                <h2>Cerrar caja</h2>
                <p class="modal-confirmar-ayuda">
                    Esta caja no maneja efectivo, así que no hay nada que contar — se cierra directo.
                </p>
                <form method="post" id="formCerrarCajaExpress">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="cerrar">
                    <input type="hidden" name="efectivo_contado" value="0">
                    <div class="campo">
                        <label>Nota (opcional)</label>
                        <input type="text" name="nota" placeholder="Observaciones del turno">
                    </div>
                    <input type="hidden" name="pendientes_n" class="js-pend-n" value="0">
                    <input type="hidden" name="pendientes_total" class="js-pend-total" value="0">
                    <label class="cierre-acepta js-pend-acepta" hidden>
                        <input type="checkbox">
                        <span class="js-pend-texto"></span>
                    </label>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCancelarCerrarCajaExpress">Cancelar</button>
                        <button type="submit" class="btn rojo" id="btnConfirmarCerrarCajaExpress">Cerrar caja</button>
                    </div>
                </form>
            </section>
            <script>
            (function () {
                var fondoModal = document.getElementById('cerrarCajaExpressFondo'),
                    modal = document.getElementById('modalCerrarCajaExpress'),
                    btnAbrir = document.getElementById('btnAbrirCerrarCaja'),
                    btnCancelar = document.getElementById('btnCancelarCerrarCajaExpress'),
                    form = document.getElementById('formCerrarCajaExpress'),
                    btnConfirmar = document.getElementById('btnConfirmarCerrarCajaExpress');
                if (!modal || !fondoModal || !form) return;

                function abrir() {
                    form.reset();
                    btnConfirmar.disabled = false;
                    fondoModal.hidden = false;
                    modal.hidden = false;
                }
                function cerrar() {
                    fondoModal.hidden = true;
                    modal.hidden = true;
                }
                if (btnAbrir) btnAbrir.addEventListener('click', abrir);
                btnCancelar.addEventListener('click', cerrar);
                fondoModal.addEventListener('click', cerrar);
                document.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Escape' && !modal.hidden) cerrar();
                });
                form.addEventListener('submit', function (ev) {
                    if (!confirm('¿Cerrar la caja? No podrás seguir vendiendo en este turno.')) {
                        ev.preventDefault();
                        return;
                    }
                    btnConfirmar.disabled = true;
                });
            })();
            </script>
            <?php elseif ($enEspera <= 0): ?>
            <!-- ====== Cerrar caja física (pop-up amplio: dos métodos de
                 ingreso de efectivo — contador de billetes/monedas (por
                 defecto) o monto manual — con diferencia en vivo en los
                 dos. 2026-12-05: se quitó "Usar este total" (el contador
                 ahora sincroniza solo el campo oculto "Efectivo contado",
                 ver recontarCierreCaja() en el partial) y "Efectivo
                 esperado" se movió a quedar junto al "Total general en
                 caja", los dos en el mismo azul. ====== -->
            <div class="modal-fondo" id="cerrarCajaFondo" hidden></div>
            <section class="modal-confirmar modal-confirmar-xl" id="modalCerrarCaja" hidden aria-label="Cerrar caja">
                <div class="modal-confirmar-icono"><?= icono('caja') ?></div>
                <h2>Cerrar caja</h2>
                <p class="modal-confirmar-ayuda">
                    Cuenta el efectivo que hay en el cajón y escríbelo. El sistema lo comparará
                    con lo esperado y te mostrará si falta o sobra.
                </p>

                <div class="metodo-cierre">
                    <button type="button" class="btn-metodo activo" id="btnMetodoContador">Contar billetes y monedas</button>
                    <button type="button" class="btn-metodo" id="btnMetodoManual">Ingresar monto manualmente</button>
                </div>

                <div id="bloqueContador">
                    <div class="contador-en-cierre">
                        <?php
                            $contadorParaCierre = true;
                            $contadorDespuesTotal =
                                '<div class="stat-destacado-solo stat-destacado-solo-xl t-verde tras-total">'
                                . '<span class="stat-label">Efectivo esperado en el cajón</span>'
                                . '<span class="stat-valor">' . (clp($resumen['efectivo_esperado']) ?: '$0') . '</span>'
                                . '</div>';
                            require __DIR__ . '/../partials/contador_caja.php';
                        ?>
                    </div>
                </div>

                <div class="cierre-manual" id="bloqueManual" hidden>
                    <div class="stat-destacado-solo stat-destacado-solo-xl t-verde">
                        <span class="stat-label">Efectivo esperado en el cajón</span>
                        <span class="stat-valor"><?= clp($resumen['efectivo_esperado']) ?: '$0' ?></span>
                    </div>
                </div>

                <form method="post" class="cerrar-form" id="formCerrarCaja">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="cerrar">
                    <div class="filtros">
                        <div class="campo" id="campoEfectivoContado" hidden>
                            <label>Efectivo contado</label>
                            <input type="text" name="efectivo_contado" id="efectivoContado" placeholder="0"
                                   inputmode="numeric" required>
                        </div>
                        <div class="campo" style="flex:1 1 220px">
                            <label>Nota (opcional)</label>
                            <input type="text" name="nota" placeholder="Observaciones del turno" style="width:100%">
                        </div>
                    </div>
                    <input type="hidden" name="pendientes_n" class="js-pend-n" value="0">
                    <input type="hidden" name="pendientes_total" class="js-pend-total" value="0">
                    <label class="cierre-acepta js-pend-acepta" hidden>
                        <input type="checkbox">
                        <span class="js-pend-texto"></span>
                    </label>
                    <p class="dif-preview-linea" id="difPreviewLinea" hidden>
                        Diferencia: <span class="dif" id="difPreviewValor">—</span>
                    </p>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCancelarCerrarCaja">Cancelar</button>
                        <button type="submit" class="btn rojo btn-grande" id="btnConfirmarCerrarCaja">Cerrar caja</button>
                    </div>
                </form>
            </section>

            <!-- ====== Confirmación final (pop-up propio, reemplaza el
                 confirm() nativo del navegador, 2026-12-05): mismo lenguaje
                 visual que "Confirmar apertura de caja", con el resumen de
                 lo que se va a cerrar. Cancelar vuelve al modal de arriba
                 sin tocar nada de lo ya ingresado (ni el contador ni el
                 monto manual se resetean). ====== -->
            <div class="modal-fondo" id="confirmarCerrarCajaFondo" hidden></div>
            <section class="modal-confirmar" id="confirmarCerrarCaja" hidden aria-label="Confirmar cierre de caja">
                <div class="modal-confirmar-icono rojo"><?= icono('caja') ?></div>
                <h2>¿CONFIRMAR CIERRE DE CAJA?</h2>
                <p class="modal-confirmar-ayuda">
                    Una vez cerrada la caja, el turno termina y no podrás seguir vendiendo en él.
                </p>
                <dl class="modal-confirmar-datos">
                    <div><dt>Efectivo contado</dt><dd id="confCierreContado">—</dd></div>
                    <div><dt>Efectivo esperado</dt><dd id="confCierreEsperado">—</dd></div>
                    <div><dt>Diferencia</dt><dd><span class="dif" id="confCierreDiferencia">—</span></dd></div>
                    <div class="js-pend-fila" hidden><dt>Ventas no incluidas</dt><dd class="js-pend-resumen">—</dd></div>
                </dl>
                <div class="modal-confirmar-btns">
                    <button type="button" class="btn gris" id="btnCancelarConfirmarCierre">Cancelar</button>
                    <button type="button" class="btn rojo" id="btnConfirmarConfirmarCierre">Confirmar cierre</button>
                </div>
            </section>
            <script>
            (function () {
                var fondoModal = document.getElementById('cerrarCajaFondo'),
                    modal = document.getElementById('modalCerrarCaja'),
                    btnAbrir = document.getElementById('btnAbrirCerrarCaja'),
                    btnCancelar = document.getElementById('btnCancelarCerrarCaja'),
                    form = document.getElementById('formCerrarCaja'),
                    campoContado = document.getElementById('efectivoContado'),
                    campoContadoWrap = document.getElementById('campoEfectivoContado'),
                    bloqueContador = document.getElementById('bloqueContador'),
                    bloqueManual = document.getElementById('bloqueManual'),
                    btnMetodoContador = document.getElementById('btnMetodoContador'),
                    btnMetodoManual = document.getElementById('btnMetodoManual'),
                    difLinea = document.getElementById('difPreviewLinea'),
                    difValor = document.getElementById('difPreviewValor'),
                    btnConfirmar = document.getElementById('btnConfirmarCerrarCaja'),
                    confFondo = document.getElementById('confirmarCerrarCajaFondo'),
                    confModal = document.getElementById('confirmarCerrarCaja'),
                    confContado = document.getElementById('confCierreContado'),
                    confEsperado = document.getElementById('confCierreEsperado'),
                    confDiferencia = document.getElementById('confCierreDiferencia'),
                    btnCancelarConfirmacion = document.getElementById('btnCancelarConfirmarCierre'),
                    btnConfirmarConfirmacion = document.getElementById('btnConfirmarConfirmarCierre');
                if (!modal || !fondoModal || !form) return;

                // Solo para la previsualización en vivo: el servidor vuelve a
                // calcular esperado y diferencia desde cero al confirmar
                // (resumen_caja() fresco en lib/pos.php), nunca confía en esto.
                var efectivoEsperado = <?= json_encode((float)($resumen['efectivo_esperado'] ?? 0)) ?>;

                function numero(v) {
                    var n = parseInt(String(v).replace(/[^\d]/g, ''), 10);
                    return isNaN(n) ? 0 : n;
                }
                function fmt(n) {
                    n = Math.round(Math.abs(n));
                    return n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                }
                function actualizarDiferencia() {
                    if (campoContado.value === '') { difLinea.hidden = true; return; }
                    var diferencia = numero(campoContado.value) - efectivoEsperado;
                    difValor.className = 'dif ' + (diferencia === 0 ? 'dif-ok' : (diferencia > 0 ? 'dif-sobra' : 'dif-falta'));
                    difValor.textContent = diferencia === 0 ? 'Cuadró'
                        : ((diferencia > 0 ? 'Sobra $' : 'Falta $') + fmt(diferencia));
                    difLinea.hidden = false;
                }
                campoContado.addEventListener('input', actualizarDiferencia);

                // Dos métodos, el contador es el predeterminado. El campo real
                // "efectivo_contado" que viaja al servidor es el mismo en los
                // dos casos (nunca hay dos campos pidiendo lo mismo): en el
                // contador queda oculto y de solo lectura, sincronizado solo
                // por el partial (ver recontarCierreCaja()); en manual se
                // muestra vacío para que la vendedora lo escriba — nunca se
                // copia el efectivo esperado ahí.
                function activarMetodo(manual) {
                    campoContado.readOnly = !manual;
                    campoContadoWrap.hidden = !manual;
                    bloqueManual.hidden = !manual;
                    bloqueContador.hidden = manual;
                    btnMetodoManual.classList.toggle('activo', manual);
                    btnMetodoContador.classList.toggle('activo', !manual);
                    if (manual) {
                        campoContado.value = '';
                        actualizarDiferencia();
                        campoContado.focus();
                    } else {
                        if (window.recontarCierreCaja) window.recontarCierreCaja();
                        var primerBillete = document.getElementById('b20000');
                        if (primerBillete) primerBillete.focus();
                    }
                }
                btnMetodoContador.addEventListener('click', function () { activarMetodo(false); });
                btnMetodoManual.addEventListener('click', function () { activarMetodo(true); });

                function abrir() {
                    form.reset();
                    form.dataset.confirmado = '';
                    btnConfirmar.disabled = false;
                    activarMetodo(false);
                    fondoModal.hidden = false;
                    modal.hidden = false;
                }
                function cerrar() {
                    fondoModal.hidden = true;
                    modal.hidden = true;
                }
                if (btnAbrir) btnAbrir.addEventListener('click', abrir);
                btnCancelar.addEventListener('click', cerrar);
                fondoModal.addEventListener('click', cerrar);
                document.addEventListener('keydown', function (ev) {
                    if (ev.key !== 'Escape') return;
                    if (!confModal.hidden) { cerrarConfirmacion(); return; }
                    if (!modal.hidden) cerrar();
                });

                // Pop-up propio en vez del confirm() nativo: muestra el
                // resumen de lo que se va a cerrar (mismo lenguaje visual que
                // "Confirmar apertura de caja"). Al cancelar, vuelve al modal
                // de arriba sin tocar nada de lo ya ingresado — ni el
                // contador ni el campo manual se resetean.
                function abrirConfirmacion() {
                    confContado.textContent = '$' + fmt(numero(campoContado.value));
                    confEsperado.textContent = '$' + fmt(efectivoEsperado);
                    var diferencia = numero(campoContado.value) - efectivoEsperado;
                    confDiferencia.className = 'dif ' + (diferencia === 0 ? 'dif-ok' : (diferencia > 0 ? 'dif-sobra' : 'dif-falta'));
                    confDiferencia.textContent = diferencia === 0 ? 'Cuadró'
                        : ((diferencia > 0 ? 'Sobra $' : 'Falta $') + fmt(diferencia));
                    confFondo.hidden = false;
                    confModal.hidden = false;
                }
                function cerrarConfirmacion() {
                    confFondo.hidden = true;
                    confModal.hidden = true;
                }
                btnCancelarConfirmacion.addEventListener('click', cerrarConfirmacion);
                confFondo.addEventListener('click', cerrarConfirmacion);
                btnConfirmarConfirmacion.addEventListener('click', function () {
                    form.dataset.confirmado = '1';
                    btnConfirmar.disabled = true;
                    cerrarConfirmacion();
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                });

                form.addEventListener('submit', function (ev) {
                    if (form.dataset.confirmado === '1') return;
                    ev.preventDefault();
                    abrirConfirmacion();
                });
            })();
            </script>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($esAdmin && count($otrasAbiertas) > ($sesion ? 1 : 0)): ?>
            <!-- ================= Otras cajas abiertas (admin) ================= -->
            <div class="panel">
                <h2>Otras cajas abiertas</h2>
                <p class="ec-intro">
                    Si una caja quedó abierta por error, sin internet o la persona ya no está
                    disponible, puedes cerrarla tú — pídele por teléfono cuánto efectivo hay
                    realmente en el cajón antes de hacerlo.
                </p>
                <div class="tabla-wrap tabla-otras-cajas">
                    <table>
                        <thead><tr>
                            <th>Negocio</th><th>Caja</th><th>Cajero</th><th>Abierta desde</th>
                            <th class="monto-col">Fondo</th><th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($otrasAbiertas as $s): ?>
                            <?php if ($sesion && (int)$s['id'] === (int)$sesion['id']) continue; ?>
                            <tr>
                                <td><?= h($s['negocio_nombre']) ?></td>
                                <td><?= h($s['caja'] ?: '—') ?></td>
                                <td><?= h($s['cajero'] ?: '—') ?></td>
                                <td><?= h($s['abierto_en']) ?></td>
                                <td class="monto-col"><?= clp($s['fondo_inicial']) ?></td>
                                <td>
                                    <button type="button" class="btn gris btn-cerrar-ajena"
                                            data-sesion-id="<?= (int)$s['id'] ?>"
                                            data-negocio="<?= h($s['negocio_nombre']) ?>"
                                            data-caja="<?= h($s['caja'] ?: 'Caja') ?>"
                                            data-cajero="<?= h($s['cajero'] ?: 'esa persona') ?>"
                                            data-esperado="<?= (float)$s['esperado'] ?>">
                                        Cerrar
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ====== Cerrar caja ajena (pop-up propio, admin) ====== -->
            <div class="modal-fondo" id="cerrarAjenaFondo" hidden></div>
            <section class="modal-confirmar" id="modalCerrarAjena" hidden aria-label="Cerrar la caja de otra persona">
                <div class="modal-confirmar-icono"><?= icono('caja') ?></div>
                <h2>Cerrar la caja de <span id="cajAjenaCajero">—</span></h2>
                <p class="modal-confirmar-ayuda">
                    Esto cierra el turno igual que si lo cerrara ella misma. Necesitas saber
                    cuánto efectivo hay <strong>de verdad</strong> en el cajón — pregúntale por
                    teléfono o ve a mirar; el sistema no inventa el cuadre.
                </p>
                <dl class="modal-confirmar-datos">
                    <div><dt>Negocio</dt><dd id="cajAjenaNegocio">—</dd></div>
                    <div><dt>Caja</dt><dd id="cajAjenaCaja">—</dd></div>
                    <div><dt>Efectivo esperado</dt><dd id="cajAjenaEsperado">—</dd></div>
                </dl>
                <form method="post" id="formCerrarAjena" class="form-angosto">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="cerrar_ajena">
                    <input type="hidden" name="sesion_id" id="cajAjenaSesionId" value="">
                    <div class="campo">
                        <label>Efectivo contado</label>
                        <input type="text" name="efectivo_contado" id="cajAjenaContado"
                               inputmode="numeric" placeholder="0" required>
                    </div>
                    <div class="campo">
                        <label>Nota (opcional)</label>
                        <input type="text" name="nota" placeholder="Por qué se cerró a distancia">
                    </div>
                    <div class="modal-confirmar-btns">
                        <button type="button" class="btn gris" id="btnCancelarCerrarAjena">Cancelar</button>
                        <button type="submit" class="btn rojo">Cerrar esta caja</button>
                    </div>
                </form>
            </section>
            <script>
            (function () {
                var fondoModal = document.getElementById('cerrarAjenaFondo'),
                    modal = document.getElementById('modalCerrarAjena'),
                    form = document.getElementById('formCerrarAjena'),
                    btnCancelar = document.getElementById('btnCancelarCerrarAjena'),
                    campoContado = document.getElementById('cajAjenaContado');
                if (!modal || !fondoModal || !form) return;

                function abrir(btn) {
                    document.getElementById('cajAjenaCajero').textContent = btn.dataset.cajero;
                    document.getElementById('cajAjenaNegocio').textContent = btn.dataset.negocio;
                    document.getElementById('cajAjenaCaja').textContent = btn.dataset.caja;
                    document.getElementById('cajAjenaEsperado').textContent =
                        '$' + Math.round(parseFloat(btn.dataset.esperado) || 0).toString()
                            .replace(/\B(?=(\d{3})+(?!\d))/g, '.');
                    document.getElementById('cajAjenaSesionId').value = btn.dataset.sesionId;
                    campoContado.value = '';
                    fondoModal.hidden = false;
                    modal.hidden = false;
                    campoContado.focus();
                }
                function cerrar() {
                    fondoModal.hidden = true;
                    modal.hidden = true;
                }

                document.querySelectorAll('.btn-cerrar-ajena').forEach(function (btn) {
                    btn.addEventListener('click', function () { abrir(btn); });
                });
                btnCancelar.addEventListener('click', cerrar);
                fondoModal.addEventListener('click', cerrar);
                document.addEventListener('keydown', function (ev) {
                    if (ev.key === 'Escape' && !modal.hidden) cerrar();
                });
                form.addEventListener('submit', function (ev) {
                    if (!confirm('¿Seguro que quieres cerrar esta caja? No podrás deshacerlo.')) {
                        ev.preventDefault();
                    }
                });
            })();
            </script>
        <?php endif; ?>

        <!-- ================= Historial de turnos ================= -->
        <!-- Contraído por defecto: no es información prioritaria para el día
             a día (ver análisis con el dueño). -->
        <details class="bloque">
            <summary>
                <?= $esAdmin ? 'Últimos turnos cerrados' : 'Tus últimos turnos cerrados' ?>
                <?php if ($historial): ?><span class="chip-cuenta"><?= count($historial) ?></span><?php endif; ?>
            </summary>
            <div class="bloque-cuerpo">
                <?php if (!$historial): ?>
                    <p class="vacio">Aún no hay turnos cerrados.</p>
                <?php else: ?>
                    <div class="tabla-wrap tabla-turnos">
                        <table>
                            <thead><tr>
                                <th>Cerrado</th><th>Negocio</th><th>Caja</th><th>Cajero</th>
                                <th class="monto-col">Esperado</th><th class="monto-col">Contado</th>
                                <th class="monto-col">Diferencia</th><th>Corte</th>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($historial as $s): ?>
                                <?php $d = (float)$s['diferencia']; ?>
                                <tr>
                                    <td class="nowrap hist-fecha">
                                        <span class="hf-dia"><?= e(date('d-m-Y', strtotime($s['cerrado_en']))) ?></span>
                                        <span class="hf-hora"><?= e(date('H:i', strtotime($s['cerrado_en']))) ?></span>
                                    </td>
                                    <td><?= chip_negocio((int)$s['negocio_id'], $s['negocio_nombre'], false) ?></td>
                                    <td><?= h($s['caja'] ?: '—') ?></td>
                                    <td>
                                        <?php if ($s['cajero']): ?>
                                            <?= chip_usuario($s['cajero'], color_por_id((int)$s['usuario_apertura'])) ?>
                                        <?php else: ?>—<?php endif; ?>
                                    </td>
                                    <td class="monto-col"><?= clp($s['efectivo_esperado']) ?></td>
                                    <td class="monto-col"><?= clp($s['efectivo_contado']) ?></td>
                                    <td class="monto-col">
                                        <span class="dif <?= $d < 0 ? 'dif-falta' : ($d > 0 ? 'dif-sobra' : 'dif-ok') ?>">
                                            <?= $d == 0 ? 'Cuadró' : (($d > 0 ? 'Sobra ' : 'Falta ') . clp(abs($d))) ?>
                                        </span>
                                        <?php if ($s['fuera_cierre'] > 0): ?>
                                            <br><small class="texto-tenue" title="Efectivo de ventas de este turno que se registraron después de cerrar">+<?= clp($s['fuera_cierre']) ?> fuera de cierre</small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($s['corte_id']): ?>
                                            <a class="btn-ver-corte" href="corte.php?id=<?= (int)$s['corte_id'] ?>">
                                                <?= icono('documento') ?> Ver
                                            </a>
                                        <?php else: ?>—<?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </details>
    </div>
    <script src="assets/pos-pendientes.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/assets/pos-pendientes.js') ?>"></script>
    <script>
    // ================= Ventas sin subir antes de cerrar =================
    // La cola de ventas vive en ESTE equipo (la comparte con pos.php). Al entrar
    // a Caja se intenta subir lo que falte -- la caja todavía está abierta, así
    // que entran en el turno correcto -- y, si algo queda, se avisa sin impedir
    // el cierre: la vendedora lo confirma y queda anotado en el turno.
    (function () {
        var P = window.MMPendientes;
        var SESION = <?= $sesion ? (int)$sesion['id'] : 0 ?>;
        var REVISION = <?= json_encode($enRevision, JSON_UNESCAPED_UNICODE) ?>;
        var caja = document.getElementById('avisoPendientes');
        var btnCerrar = document.getElementById('btnAbrirCerrarCaja');
        function clp(n) { return '$' + Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); }
        function ventas(n) { return n + (n === 1 ? ' venta' : ' ventas'); }

        // Sin caja abierta no se puede subir nada (el servidor la exige): solo se
        // avisa, para que nadie crea que se perdieron ni borre el navegador.
        var sinCaja = document.getElementById('avisoPendientesSinCaja');
        if (P && !SESION && sinCaja) {
            P.leer().then(function (cola) {
                var r = P.resumen(cola);
                if (!r.total) return;
                sinCaja.textContent = 'Este equipo tiene ' + ventas(r.total) + ' por ' + clp(r.monto) + ' de un turno anterior sin subir. ' +
                    'No se ' + (r.total === 1 ? 'ha' : 'han') + ' perdido: al abrir caja y entrar a Ventas ' +
                    (r.total === 1 ? 'se enviará' : 'se enviarán') + ' a un administrador para su revisión, sin sumarse a la caja nueva.';
                sinCaja.hidden = false;
            }).catch(function () {});
        }
        if (!P || !SESION || !caja) return;

        function todos(sel, fn) { Array.prototype.forEach.call(document.querySelectorAll(sel), fn); }

        function pintar(cola, res) {
            var r = P.resumen(cola);
            var nRev = REVISION.length, mRev = REVISION.reduce(function (s, v) { return s + v.total; }, 0);
            var n = r.total + nRev, monto = r.monto + mRev;
            caja.hidden = n === 0;
            caja.innerHTML = '';
            if (n > 0) {
                var titulo = document.createElement('strong');
                titulo.textContent = 'Este turno tiene ' + ventas(n) + ' por ' + clp(monto) + ' que no ' +
                    (n === 1 ? 'está incluida' : 'están incluidas') + ' en el efectivo ni en los totales de esta página.';
                caja.appendChild(titulo);
                var detalle = [];
                if (r.total) {
                    var causa = !res ? '' : res.corte === 'conexion' ? ' Falta conexión con el servidor.'
                        : res.corte ? ' ' + res.mensaje : '';
                    detalle.push((r.total === 1 ? '1 sigue guardada' : r.total + ' siguen guardadas') + ' en este equipo y se ' +
                        (r.total === 1 ? 'subirá' : 'subirán') + ' sola' + (r.total === 1 ? '' : 's') + '.' + causa +
                        ' Conviene esperar antes de cerrar.');
                }
                if (nRev) {
                    detalle.push((nRev === 1 ? '1 está guardada' : nRev + ' están guardadas') +
                        ' en revisión. Avisa a un administrador antes de cerrar, para que ' +
                        (nRev === 1 ? 'la resuelva' : 'las resuelva') + ' dentro de este turno.');
                }
                detalle.forEach(function (t) {
                    var p = document.createElement('p');
                    p.textContent = t;
                    caja.appendChild(p);
                });
                if (r.total) {
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'btn gris sm'; b.textContent = 'Intentar subirlas ahora';
                    b.addEventListener('click', function () { subir(true); });
                    caja.appendChild(b);
                }
            }
            todos('.js-pend-n', function (i) { i.value = r.total; });
            todos('.js-pend-total', function (i) { i.value = Math.round(r.monto); });
            todos('.js-pend-acepta', function (l) {
                l.hidden = n === 0;
                var c = l.querySelector('input');
                c.required = n > 0;
                l.querySelector('.js-pend-texto').textContent =
                    'Entiendo que ' + ventas(n) + ' por ' + clp(monto) + ' no ' +
                    (n === 1 ? 'quedará incluida' : 'quedarán incluidas') + ' en este cierre.';
            });
            todos('.js-pend-fila', function (f) { f.hidden = n === 0; });
            todos('.js-pend-resumen', function (d) { d.textContent = n + ' por ' + clp(monto); });
        }

        function subir(forzar) {
            var bloqueado = btnCerrar && !btnCerrar.disabled;
            return P.leer().then(function (cola) {
                if (!cola.length) { pintar([], null); return; }
                // Mientras se intenta, no se cierra: el turno podría cambiar.
                if (bloqueado) { btnCerrar.disabled = true; btnCerrar.title = 'Subiendo las ventas pendientes...'; }
                caja.hidden = false;
                caja.textContent = 'Subiendo ' + ventas(cola.length) + ' que ' + (cola.length === 1 ? 'estaba guardada' : 'estaban guardadas') + ' en este equipo...';
                return P.sincronizar(function (payload) {
                    return P.pedir('pos_api.php?accion=cobrar', { metodo: 'POST', espera: 15000,
                        cuerpo: Object.assign({}, payload, { _token: <?= json_encode($csrfToken) ?> }) })
                        .then(function (r) { return r.datos; });
                }, { forzar: forzar }).then(function (res) {
                    // Algo entró: los totales de esta página ya no son los reales.
                    if (res.subidas || res.revision) { window.location.reload(); return; }
                    return P.leer().then(function (c) { pintar(c, res); });
                });
            }).catch(function () {
                caja.hidden = false;
                caja.textContent = 'No se pudo revisar si quedan ventas guardadas en este equipo. Vuelve a cargar la página antes de cerrar la caja.';
            }).then(function () {
                if (bloqueado) { btnCerrar.disabled = false; btnCerrar.title = ''; }
            });
        }
        subir(true);
        window.addEventListener('online', function () { subir(true); });
    })();
    </script>
    <script>
    // Campos de dinero: solo números (dígitos y el punto de los miles). Va al
    // final y fuera de todo if, para que alcance tanto al fondo de apertura
    // como al monto contado del cierre. El backend igual rechaza montos <= 0.
    Array.prototype.forEach.call(
        document.querySelectorAll('input[inputmode=numeric]'),
        function (el) {
            el.addEventListener('input', function () {
                var v = el.value.replace(/[^0-9.]/g, '');
                if (v !== el.value) el.value = v;
            });
        }
    );
    </script>
    <?php pie_dashboard(); ?>
