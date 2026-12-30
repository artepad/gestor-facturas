<?php
/**
 * Vista de app/Controllers/NegociosController::formulario() -- "Crear/Editar
 * negocio": un único formulario con secciones plegables (ver web/CLAUDE.md,
 * "Ficha Editar negocio"). Estilos en assets/negocio-form.css (prefijo .nf-,
 * cargado solo acá) y comportamiento en assets/negocio-form.js.
 *
 * Variables: $usuario, $id, $negocio, $titulo, $mp, $point, $terminales,
 * $cajas (clave => [caja, terminal_id]), $flashExito, $flashError.
 *
 * [data-region]: trozos que el JS reemplaza por su versión fresca después de
 * guardar o ejecutar una acción, sin recargar la página.
 */

use App\Models\MpPointTerminal;
use App\Models\Negocio;

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$plural = fn(int $n, string $uno, string $varios) => $n . ' ' . ($n === 1 ? $uno : $varios);

/** Encabezado de una sección: ícono, título, resumen, estado y flecha. */
$cabecera = function (string $clave, string $icono, string $tituloSec, string $resumen, string $tono, string $estado): void { ?>
    <summary class="nf-cab">
        <span class="nf-cab-ic"><?= icono($icono) ?></span>
        <span class="nf-cab-txt">
            <span class="nf-cab-tit"><?= e($tituloSec) ?> <span class="nf-pendiente" hidden>Sin guardar</span></span>
            <span class="nf-cab-res" data-region="res-<?= h($clave) ?>"><?= e($resumen) ?></span>
        </span>
        <span class="nf-cab-estado" data-region="est-<?= h($clave) ?>">
            <span class="nf-pill nf-<?= h($tono) ?>"><?= e($estado) ?></span>
        </span>
        <span class="nf-flecha"><?= icono('chevron') ?></span>
    </summary>
<?php };

/** Interruptor con título, frase corta y ayuda opcional que se despliega con "?". */
$interruptor = function (string $nombre, string $tituloAj, string $frase, bool $activo, bool $disponible = true, string $ayuda = ''): void {
    $idc = 'nf_' . preg_replace('/[^a-z0-9]+/i', '_', $nombre); ?>
    <div class="nf-ajuste">
        <div class="nf-ajuste-txt">
            <span class="nf-ajuste-tit">
                <label for="<?= h($idc) ?>"><?= e($tituloAj) ?></label>
                <?php if ($ayuda !== ''): ?>
                    <button type="button" class="nf-ayuda" aria-expanded="false" aria-controls="<?= h($idc) ?>_ayuda"
                            aria-label="Más información sobre <?= h($tituloAj) ?>">?</button>
                <?php endif; ?>
            </span>
            <span class="nf-ajuste-desc" data-region="desc-<?= h($idc) ?>"><?= e($disponible || $activo ? $frase : 'Primero conecta la cuenta de Mercado Pago.') ?></span>
            <?php if ($ayuda !== ''): ?>
                <p class="nf-ayuda-txt" id="<?= h($idc) ?>_ayuda" hidden><?= e($ayuda) ?></p>
            <?php endif; ?>
        </div>
        <span class="nf-switch">
            <input type="hidden" name="<?= h($nombre) ?>" value="0" data-apagado>
            <input type="checkbox" role="switch" id="<?= h($idc) ?>" name="<?= h($nombre) ?>" value="1"
                   <?= $activo ? 'checked' : '' ?> <?= $disponible || $activo ? '' : 'disabled' ?>>
            <span class="nf-switch-si" aria-hidden="true">Activado</span>
            <span class="nf-switch-no" aria-hidden="true">Desactivado</span>
        </span>
    </div>
<?php };

$cssV = @filemtime(dirname(__DIR__, 3) . '/assets/negocio-form.css') ?: time();
$jsV = @filemtime(dirname(__DIR__, 3) . '/assets/negocio-form.js') ?: time();
?>
<?php cabecera_dashboard($usuario, 'negocios', $titulo); ?>
<link rel="stylesheet" href="assets/negocio-form.css?v=<?= $cssV ?>">

<div class="contenido nf-contenido">
    <div class="cab-modulo modulo-azul">
        <div class="cab-modulo-tit">
            <span class="modulo-badge"><?= icono('negocios') ?></span>
            <h2><?= e($titulo) ?><?php if ($id): ?><span class="nf-nombre" data-region="nombre"><?= e($negocio['nombre']) ?></span><?php endif; ?></h2>
        </div>
        <a class="btn gris" href="negocios.php">Volver</a>
    </div>

    <?php if ($flashExito): ?><div class="aviso-flash flash-ok"><?= e($flashExito) ?></div><?php endif; ?>
    <?php if ($flashError): ?><div class="aviso-flash flash-error"><?= e($flashError) ?></div><?php endif; ?>

    <form method="post" id="formNegocio" class="nf-form" data-id="<?= (int)$id ?>" autocomplete="off">
        <?= campo_csrf() ?>
        <?php if ($id): ?><input type="hidden" name="accion" value="guardar_cambios"><?php endif; ?>

        <!-- ================= Información del negocio ================= -->
        <details class="nf-sec" data-sec="info" <?= $id ? '' : 'open' ?>>
            <?php
            $resumenInfo = implode(' · ', array_filter([$negocio['rut'], $negocio['telefono'], $negocio['direccion']]));
            $cabecera('info', 'negocios', 'Información del negocio',
                $id ? ($resumenInfo ?: 'Sin datos de contacto') : 'Datos básicos para identificarlo',
                $negocio['activo'] ? 'ok' : 'gris', $negocio['activo'] ? 'Activo' : 'Inactivo');
            ?>
            <div class="nf-cuerpo">
                <div class="nf-grilla">
                    <div class="nf-campo nf-ancho-2">
                        <label for="nfNombre">Nombre del negocio *</label>
                        <input type="text" name="nombre" id="nfNombre" required maxlength="150" value="<?= h($negocio['nombre']) ?>">
                    </div>
                    <div class="nf-campo">
                        <label for="nfRut">RUT</label>
                        <input type="text" name="rut" id="nfRut" maxlength="20" placeholder="76.123.456-7" value="<?= h($negocio['rut']) ?>">
                    </div>
                    <div class="nf-campo">
                        <label for="nfTelefono">Teléfono</label>
                        <input type="tel" name="telefono" id="nfTelefono" maxlength="40" placeholder="+56 9 1234 5678" value="<?= h($negocio['telefono']) ?>">
                    </div>
                    <div class="nf-campo">
                        <label for="nfDireccion">Dirección</label>
                        <input type="text" name="direccion" id="nfDireccion" maxlength="255" value="<?= h($negocio['direccion']) ?>">
                    </div>
                    <div class="nf-campo">
                        <label for="nfCorreo">Correo electrónico</label>
                        <input type="email" name="correo" id="nfCorreo" maxlength="150" value="<?= h($negocio['correo']) ?>">
                    </div>
                </div>

                <div class="nf-ajustes">
                    <div class="nf-ajuste">
                        <div class="nf-ajuste-txt">
                            <span class="nf-ajuste-tit">Color identificativo</span>
                            <span class="nf-ajuste-desc">Así se verá en las tablas:
                                <span class="chip-usuario" id="nfVistaColor"
                                      style="color:<?= h($negocio['color']) ?>;background:<?= h(\color_mas_claro($negocio['color'])) ?>"><?= e($negocio['nombre'] ?: 'Nombre del negocio') ?></span>
                            </span>
                        </div>
                        <div class="nf-colores" role="radiogroup" aria-label="Color identificativo">
                            <?php foreach (Negocio::PALETA as $c): ?>
                                <input type="radio" name="color" value="<?= h($c) ?>" aria-label="Color <?= h($c) ?>"
                                       style="--c:<?= h($c) ?>" <?= $negocio['color'] === $c ? 'checked' : '' ?>>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php $interruptor('activo', 'Negocio activo', 'Al desactivarlo no se borra nada de su historial.', (bool)$negocio['activo']); ?>
                </div>
            </div>
        </details>

        <?php if ($id):
            $conToken = $mp['tiene_token'];
            if (!$conToken) { [$tonoCon, $estadoCon] = ['gris', 'Sin conectar']; }
            elseif ($mp['ultima_prueba_ok'] === false) { [$tonoCon, $estadoCon] = ['mal', 'Con problemas']; }
            elseif ($mp['ultima_prueba_ok'] === null) { [$tonoCon, $estadoCon] = ['aviso', 'Sin verificar']; }
            else { [$tonoCon, $estadoCon] = ['ok', 'Conectado']; }
            $ultima = $mp['ultima_prueba_en']
                ? fecha_dmy(substr($mp['ultima_prueba_en'], 0, 10)) . ', ' . substr($mp['ultima_prueba_en'], 11, 5) : null;
        ?>
        <!-- ================= Conexión con Mercado Pago ================= -->
        <details class="nf-sec" data-sec="conexion">
            <?php $cabecera('conexion', 'llave', 'Conexión con Mercado Pago',
                $conToken ? ($ultima ? 'Verificada el ' . $ultima : 'Aún no se ha verificado') : 'Agrega un Access Token para usar transferencias y máquinas',
                $tonoCon, $estadoCon); ?>
            <div class="nf-cuerpo">
                <div class="nf-msj" data-aviso="conexion" role="status"></div>
                <div class="nf-conexion">
                    <dl class="nf-datos" data-region="conexion">
                        <div><dt>Access Token</dt><dd><?= $conToken ? 'Guardado y cifrado' : 'Sin configurar' ?></dd></div>
                        <div><dt>Cuenta</dt><dd><?= !$conToken || $mp['ultima_prueba_ok'] === null ? 'Sin verificar' : ($mp['ultima_prueba_ok'] ? 'Responde correctamente' : 'Falló la última prueba') ?></dd></div>
                        <div><dt>Máquinas Point</dt><dd><?= !$conToken || $point['ultima_prueba_ok'] === null ? 'Sin verificar' : ($point['ultima_prueba_ok'] ? 'Responden correctamente' : 'Falló la última prueba') ?></dd></div>
                    </dl>
                    <button type="button" class="btn gris nf-btn" data-accion="probar_conexion" data-en="conexion"
                            data-cargando="Probando…" data-exige-token <?= $conToken ? '' : 'disabled' ?>>Probar conexión</button>
                </div>
                <details class="nf-sub" <?= $conToken ? '' : 'open' ?>>
                    <summary><?= icono('chevron') ?> <span data-region="tit-token"><?= $conToken ? 'Actualizar credenciales' : 'Agregar credenciales' ?></span></summary>
                    <div class="nf-sub-cuerpo">
                        <div class="nf-campo">
                            <label for="nfToken">Access Token de producción</label>
                            <div class="nf-junto">
                                <input type="password" id="nfToken" data-suelto="mp_token_nuevo" placeholder="APP_USR-…" autocomplete="new-password" spellcheck="false">
                                <button type="button" class="btn nf-btn" data-accion="guardar_mp_token" data-en="conexion"
                                        data-campo="nfToken" data-cargando="Validando…">Validar y guardar</button>
                            </div>
                            <p class="nf-nota" data-region="nota-token">Se prueba antes de guardarse.<?= $conToken ? ' Si falla, el actual sigue funcionando.' : '' ?></p>
                        </div>
                    </div>
                </details>
            </div>
        </details>

        <!-- ================= Verificación de transferencias ================= -->
        <details class="nf-sec" data-sec="transferencias">
            <?php $cabecera('transferencias', 'transferencia', 'Verificación de transferencias',
                $mp['activado'] ? 'Busca en los últimos ' . $plural($mp['ventana_minutos'], 'minuto', 'minutos') : 'Las transferencias se confirman a mano',
                $mp['activado'] ? 'ok' : 'gris', $mp['activado'] ? 'Activada' : 'Desactivada'); ?>
            <div class="nf-cuerpo">
                <div class="nf-ajustes">
                    <?php $interruptor('mp_activado', 'Verificar transferencias desde Ventas',
                        'Muestra un botón que confirma si el dinero ya llegó.', $mp['activado'], $conToken,
                        'Consulta en Mercado Pago si la transferencia fue acreditada. Es una ayuda opcional: el cobro manual sigue disponible siempre.'); ?>
                    <div class="nf-ajuste">
                        <div class="nf-ajuste-txt">
                            <span class="nf-ajuste-tit"><label for="nfVentana">Ventana de búsqueda</label></span>
                            <span class="nf-ajuste-desc">Qué tan atrás se buscan transferencias recientes.</span>
                        </div>
                        <span class="nf-unidad">
                            <input type="number" name="ventana_minutos" id="nfVentana" min="1" max="60" required
                                   inputmode="numeric" value="<?= (int)$mp['ventana_minutos'] ?>"> minutos
                        </span>
                    </div>
                </div>
            </div>
        </details>

        <!-- ================= Máquinas de pago ================= -->
        <?php
            $habilitadas = array_filter($terminales, fn($t) => (bool)$t['habilitada']);
            $sinPdv = array_filter($habilitadas, fn($t) => ($t['operating_mode'] ?? '') !== 'PDV');
            $resumenMaq = !$terminales ? 'Aún no hay máquinas en la lista'
                : $plural(count($terminales), 'máquina', 'máquinas')
                    . (count($habilitadas) !== count($terminales) ? ' · ' . $plural(count($habilitadas), 'habilitada', 'habilitadas') : '')
                    . ($sinPdv ? ' · ' . count($sinPdv) . ' fuera de modo PDV' : '');
        ?>
        <details class="nf-sec" data-sec="maquinas">
            <?php $cabecera('maquinas', 'tarjeta', 'Máquinas de pago', $resumenMaq,
                $point['activado'] ? 'ok' : 'gris', $point['activado'] ? 'Activadas' : 'Desactivadas'); ?>
            <div class="nf-cuerpo">
                <div class="nf-ajustes">
                    <?php $interruptor('point_activado', 'Cobros con tarjeta desde Ventas',
                        'El monto se envía directo a la máquina.', $point['activado'], $conToken,
                        'La cajera ya no escribe el monto en la máquina. Si está desactivado, el cobro con tarjeta se confirma a mano como siempre.'); ?>
                </div>

                <div class="nf-msj" data-aviso="maquinas" role="status"></div>
                <div class="nf-bloque-cab">
                    <h3>Máquinas</h3>
                    <button type="button" class="btn gris nf-btn" data-accion="sincronizar_terminales" data-en="maquinas"
                            data-cargando="Actualizando…" data-exige-token <?= $conToken ? '' : 'disabled' ?>>Actualizar lista</button>
                </div>
                <div class="nf-maquinas" data-region="maquinas">
                    <?php if (!$terminales): ?>
                        <p class="nf-vacio">Presiona "Actualizar lista" para traer las máquinas de tu cuenta.</p>
                    <?php endif; ?>
                    <?php foreach ($terminales as $t):
                        $pk = (int)$t['id'];
                        [$modeloCrudo, $serie] = array_pad(explode('__', (string)$t['terminal_id'], 2), 2, '');
                        $modelo = ucwords(strtolower(str_replace('_', ' ', $modeloCrudo)));
                        $modo = (string)($t['operating_mode'] ?? '');
                    ?>
                    <details class="nf-maq" data-maq="<?= $pk ?>">
                        <summary>
                            <span class="nf-maq-ic"><?= icono('tarjeta') ?></span>
                            <span class="nf-maq-txt">
                                <strong><?= e(MpPointTerminal::nombreMostrar($t)) ?></strong>
                                <span><?= e($modelo) ?><?= $serie !== '' ? ' · <span class="nf-junta">serie …' . e(substr($serie, -6)) . '</span>' : '' ?></span>
                                <span class="nf-maq-pills">
                                    <span class="nf-pill nf-<?= $modo === 'PDV' ? 'azul' : 'aviso' ?>"><?= e($modo !== '' ? $modo : 'Modo desconocido') ?></span>
                                    <span class="nf-pill nf-<?= $t['habilitada'] ? 'ok' : 'gris' ?>"><?= $t['habilitada'] ? 'Habilitada' : 'Deshabilitada' ?></span>
                                </span>
                            </span>
                            <span class="nf-maq-conf"><span>Configurar</span> <?= icono('chevron') ?></span>
                        </summary>
                        <div class="nf-maq-cuerpo">
                            <div class="nf-campo">
                                <label for="nfMaq<?= $pk ?>">Nombre en Minimark</label>
                                <input type="text" id="nfMaq<?= $pk ?>" name="terminales[<?= $pk ?>][nombre]" maxlength="60"
                                       placeholder="Ej: Máquina 1" value="<?= h((string)($t['nombre_personalizado'] ?? '')) ?>">
                            </div>
                            <?php $interruptor('terminales[' . $pk . '][habilitada]', 'Disponible para cobrar',
                                'Al desactivarla se oculta en Ventas; no apaga la máquina.', (bool)$t['habilitada']); ?>
                            <div class="nf-modo">
                                <div class="nf-campo">
                                    <label for="nfModo<?= $pk ?>">Modo de funcionamiento</label>
                                    <div class="nf-junto">
                                        <select id="nfModo<?= $pk ?>" data-modo-actual="<?= h($modo) ?>">
                                            <option value="PDV">PDV — recibe cobros de Ventas</option>
                                            <option value="SELF_SERVICE" <?= $modo === 'SELF_SERVICE' ? 'selected' : '' ?>>SELF_SERVICE — autoservicio</option>
                                        </select>
                                        <button type="button" class="btn nf-btn nf-delicado" data-cambiar-modo="nfModo<?= $pk ?>"
                                                data-terminal="<?= h($t['terminal_id']) ?>" data-nombre="<?= h(MpPointTerminal::nombreMostrar($t)) ?>"
                                                <?= in_array($modo, ['PDV', 'SELF_SERVICE'], true) ? 'disabled' : '' ?>>Cambiar modo</button>
                                    </div>
                                </div>
                                <?php if ($modo !== 'PDV'): ?>
                                    <p class="nf-nota nf-nota-aviso">Para recibir cobros enviados desde Ventas debe estar en modo PDV.</p>
                                <?php endif; ?>
                            </div>
                            <p class="nf-nota nf-serie"><?= e($t['terminal_id']) ?></p>
                        </div>
                    </details>
                    <?php endforeach; ?>
                </div>

                <div class="nf-bloque-cab">
                    <h3>Máquina predeterminada por caja</h3>
                </div>
                <div class="nf-grilla" data-region="cajas">
                    <?php foreach ($cajas as $clave => $c): ?>
                    <div class="nf-campo">
                        <label for="nf_<?= h($clave) ?>">Caja <?= e($c['caja']) ?></label>
                        <select id="nf_<?= h($clave) ?>" name="cajas[<?= h($clave) ?>]">
                            <option value="">Elegir al cobrar</option>
                            <?php foreach ($terminales as $t): ?>
                                <option value="<?= h($t['terminal_id']) ?>" <?= $c['terminal_id'] === $t['terminal_id'] ? 'selected' : '' ?>><?= e(MpPointTerminal::nombreMostrar($t)) ?><?= $t['habilitada'] ? '' : ' (deshabilitada)' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="nf-nota">Es la que aparece elegida al cobrar. La cajera puede cambiarla en cada venta con tarjeta.</p>
            </div>
        </details>

        <!-- ================= Configuración de cobros ================= -->
        <?php $activos = (int)$point['cash_activado'] + (int)$point['iva_seleccionable'] + (int)$point['print_automatico']; ?>
        <details class="nf-sec" data-sec="cobros">
            <?php $cabecera('cobros', 'efectivo', 'Configuración de cobros',
                'Efectivo ' . ($point['cash_activado'] ? 'activo' : 'inactivo') . ' · IVA ' . ($point['iva_seleccionable'] ? 'activo' : 'inactivo')
                    . ' · Impresión ' . ($point['print_automatico'] ? 'activa' : 'inactiva'),
                $activos ? 'ok' : 'gris', $activos . ' de 3 activas'); ?>
            <div class="nf-cuerpo">
                <div class="nf-ajustes">
                    <?php $interruptor('point_cash', 'Cobros en efectivo por la máquina',
                        'Al presionar Cobrar, la venta en efectivo también se envía a la máquina.', $point['cash_activado'], $conToken,
                        'Usa la máquina predeterminada de la caja. Si la máquina no responde, la venta se registra igual.'); ?>
                    <?php $interruptor('point_iva', 'Elegir Afecta o Exenta',
                        'La vendedora elige la condición de IVA antes de cobrar.', $point['iva_seleccionable'], true,
                        'Aparece al cobrar con Efectivo o Tarjeta por máquina. Si está desactivado, todas las ventas se envían como Afecta (IVA 19%).'); ?>
                    <?php $interruptor('point_print', 'Imprimir comprobante del vendedor',
                        'La máquina lo imprime sola después de cada cobro.', $point['print_automatico'], true,
                        'Si está desactivado, igual se puede imprimir la boleta o el comprobante desde la máquina.'); ?>
                </div>
            </div>
        </details>

        <!-- ================= Configuración avanzada ================= -->
        <?php $conWebhook = $point['tiene_webhook_secret']; ?>
        <details class="nf-sec" data-sec="avanzada">
            <?php $cabecera('avanzada', 'configuracion', 'Configuración avanzada',
                $conWebhook ? 'Webhooks configurados' : 'Webhooks sin configurar',
                $conWebhook ? 'ok' : 'gris', $conWebhook ? 'Configurada' : 'Opcional'); ?>
            <div class="nf-cuerpo">
                <div class="nf-msj" data-aviso="avanzada" role="status"></div>
                <div class="nf-campo">
                    <label for="nfWebhook">Clave secreta de Webhooks</label>
                    <div class="nf-junto">
                        <input type="password" id="nfWebhook" data-suelto="point_webhook_secret_nuevo" autocomplete="new-password" spellcheck="false"
                               placeholder="<?= $conWebhook ? 'Pega una nueva para reemplazar la actual' : 'Pega la clave secreta' ?>">
                        <button type="button" class="btn nf-btn" data-accion="guardar_point_webhook_secret" data-en="avanzada"
                                data-campo="nfWebhook" data-cargando="Guardando…">Guardar clave</button>
                    </div>
                    <p class="nf-nota">Está en Mercado Pago, en Tus integraciones → Webhooks. Confirma que cada aviso de pago es auténtico.</p>
                </div>
            </div>
        </details>
        <?php endif; ?>

        <div class="nf-barra">
            <div class="nf-msj" data-aviso="general" role="status"></div>
            <div class="nf-barra-fila">
                <?php if ($id): ?>
                    <span class="nf-barra-estado" id="nfEstado">Todo guardado</span>
                    <button type="button" class="btn gris nf-btn" id="nfDescartar" hidden>Descartar</button>
                    <button type="submit" class="btn nf-btn" id="nfGuardar">Guardar cambios</button>
                <?php else: ?>
                    <span class="nf-barra-estado">Podrás conectar Mercado Pago después de crearlo.</span>
                    <a class="btn gris nf-btn" href="negocios.php">Cancelar</a>
                    <button type="submit" class="btn nf-btn">Crear negocio</button>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<div class="modal-fondo" id="nfFondo" hidden></div>
<section class="modal-confirmar" id="nfModal" role="alertdialog" aria-modal="true" aria-labelledby="nfModalTit" aria-describedby="nfModalTxt" hidden>
    <div class="modal-confirmar-icono rojo"><?= icono('alerta') ?></div>
    <h2 id="nfModalTit"></h2>
    <p class="modal-confirmar-ayuda" id="nfModalTxt"></p>
    <label class="nf-confirmo" id="nfModalCasilla"><input type="checkbox"> <span></span></label>
    <div class="modal-confirmar-btns">
        <button type="button" class="btn gris" id="nfModalNo"></button>
        <button type="button" class="btn rojo" id="nfModalSi"></button>
    </div>
</section>

<script src="assets/negocio-form.js?v=<?= $jsV ?>"></script>
<?php pie_dashboard(); ?>
