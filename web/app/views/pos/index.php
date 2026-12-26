<?php
/**
 * Vista de app/Controllers/PosController::index().
 *
 * Fase 9 (despliegue): esta vista ya es la real (web/pos.php la puentea
 * directo a PosController) — mismo HTML, CSS y JavaScript ya probado en el
 * negocio real, con rutas relativas normales otra vez ("assets/...",
 * "caja.php", "pos_api.php"), igual que el archivo original.
 *
 * Variables disponibles (ver PosController): $usuario, $sesion, $pinHash,
 * $temaPos, $espera, $ultima, $resumen, $avisoLarga, $promos, $csrfToken,
 * $esExpress.
 *
 * Se usa h() en vez de e() a proposito, para que el resto del archivo quede
 * IDENTICO al original y minimizar el riesgo de un copy-paste de 1700 lineas.
 */
require_once dirname(__DIR__, 3) . '/lib/ui.php';
$rutaWeb = dirname(__DIR__, 3);
// Integración Caja <-> Asistencia <-> Cierre de sesión: mismo aviso de
// salida (beforeunload) que cabecera_dashboard() usa en el resto del panel
// -- acá se repite porque esta pantalla arma su propio <head>, sin pasar
// por ese layout. Ver lib/ui.php::estado_pendiente_salida().
$estadoSalida = estado_pendiente_salida($usuario);
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Venta · <?= h($sesion['negocio_nombre']) ?></title>
<link rel="stylesheet" href="assets/estilo.css?v=<?= @filemtime($rutaWeb . '/assets/estilo.css') ?>">
<!-- Temas visuales del POS (menú Opciones -> Temas). Hoja aparte para no
     mezclar colores por tema con la estructura base de estilo.css. -->
<link rel="stylesheet" href="assets/pos-temas.css?v=<?= @filemtime($rutaWeb . '/assets/pos-temas.css') ?>">
<!-- La caja se puede "instalar" como aplicación: abre en su propia ventana,
     sin barra de direcciones. Ver docs/INSTALAR_POS.md -->
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#0d9488">
<link rel="icon" type="image/svg+xml" href="assets/pos-icono.svg">
<script>window.AVISO_SALIDA = <?= json_encode($estadoSalida) ?>;</script>
<script src="assets/aviso_salida.js?v=<?= @filemtime($rutaWeb . '/assets/aviso_salida.js') ?>"></script>
</head>
<body class="pos-body" data-tema="<?= h($temaPos) ?>" data-caja="<?= $esExpress ? 'express' : 'normal' ?>">

<!-- Franja verde superior, identidad visual de Minimark (igual que en el dashboard) -->
<div class="franja"></div>

<!-- Cerrojo de la caja: tapa todo hasta que se escriba el PIN -->
<div class="pos-cerrojo" id="cerrojo" hidden>
    <div class="cerrojo-caja">
        <div class="cerrojo-icono"><?= icono('caja') ?></div>
        <h2>Caja bloqueada</h2>
        <p><?= h($sesion['negocio_nombre']) ?> · <?= h($sesion['caja'] ?: 'Caja') ?></p>
        <p class="cerrojo-quien"><?= h($usuario['nombre'] ?? '') ?></p>
        <input type="password" id="cerrojoPin" inputmode="numeric" maxlength="6"
               autocomplete="off" placeholder="PIN">
        <div class="cerrojo-err" id="cerrojoErr" hidden></div>
        <button type="button" class="btn verde grande" id="btnDesbloquear">Entrar</button>
        <p class="cerrojo-ayuda">
            ¿Olvidaste el PIN? Cierra sesión y vuelve a entrar con tu contraseña
            (necesita internet).
        </p>
        <a class="cerrojo-salir" href="home.php">Salir de la caja</a>
    </div>
</div>

<!-- ===================== Barra superior ===================== -->
<header class="pos-top">
    <div class="pos-top-izq">
        <span class="pos-sistema">Minimark</span>
        <span class="pos-marca"><?= icono('ventas') ?> Venta</span>
        <div class="pos-identidad">
            <span class="pos-id-negocio"><?= icono('negocios') ?> <?= h($sesion['negocio_nombre']) ?></span>
            <span class="pos-id-caja"><?= icono('caja') ?> <?= h($sesion['caja'] ?: 'Caja') ?></span>
        </div>
        <span class="pos-cajero"><?= icono('usuarios') ?> Atiende: <b><?= h($usuario['nombre'] ?? '') ?></b></span>
    </div>
    <div class="pos-top-der">
        <?php if ($avisoLarga = aviso_caja_larga($sesion)): ?>
            <a class="pos-aviso-larga" href="caja.php" title="<?= h($avisoLarga) ?>">
                <?= icono('reloj') ?> Caja sin cerrar
            </a>
        <?php endif; ?>
        <span class="pos-conexion" id="posConexion" hidden>Sin conexión</span>
        <button type="button" class="pos-pendientes" id="posPendientes" hidden></button>
        <details class="menu-acciones pos-opciones">
            <summary class="pos-btn-top">
                <?= icono('herramientas') ?> Opciones <?= icono('chevron', 'chevron-opciones') ?>
            </summary>
            <div class="menu-pop">
                <?php if ($esExpress): ?>
                    <!-- Caja Express en celular: estos dos accesos ya existen como botones
                         propios en .pos-acciones (#btnFV/#btnReposicion); acá son solo un
                         acceso alternativo para cuando esa fila se simplifica a 3 pastillas
                         (ver web/CLAUDE.md, rediseño POS celular) -- ocultos por CSS salvo en
                         esa combinación exacta, y su JS solo reenvía el clic al botón real. -->
                    <button type="button" class="menu-item menu-item-express" id="btnFVOpciones"><?= icono('etiqueta') ?> Consultar precios</button>
                    <button type="button" class="menu-item menu-item-express" id="btnReposicionOpciones"><?= icono('reposicion') ?> Solicitar productos</button>
                <?php endif; ?>
                <?php if ($pinHash !== ''): ?>
                    <button type="button" class="menu-item" id="btnBloquear"><?= icono('candado') ?> Bloquear</button>
                <?php endif; ?>
                <button type="button" class="menu-item" id="btnTemas"><?= icono('tema') ?> Temas</button>
                <a class="menu-item" id="btnIrCaja" href="caja.php"><?= icono('caja') ?> Caja</a>
                <a class="menu-item" id="btnSalir" href="home.php"><?= icono('salir') ?> Salir</a>
            </div>
        </details>
    </div>
</header>

<!-- ===================== Entrada de código + acciones ===================== -->
<div class="pos-barra">
    <div class="pos-cod-grupo">
        <label class="pos-cod-lbl" for="codigo" id="posCodLbl"><?= icono('codigo-barras') ?> <span id="posCodLblTxt"><?= $temaPos === 'alta_visibilidad' ? 'Código producto:' : 'Código del producto:' ?></span></label>
        <input type="text" id="codigo" class="pos-cod" autocomplete="off"
               placeholder="<?= $esExpress ? 'Escanea o escribe el código' : ($temaPos === 'alta_visibilidad' ? 'Escanea o ingresa el código' : 'Escanea o escribe el código y presiona Enter') ?>">
    </div>
    <!-- Botón de escanear con cámara (Caja Express en celular, ver web/CLAUDE.md
         "Escáner de cámara"): abre el panel #posScanner de abajo. -->
    <button type="button" class="pos-cod-camara" id="btnEscanearCamara"
            aria-label="Escanear con la cámara" title="Escanear con la cámara">
        <?= icono('camara') ?>
    </button>
    <button type="button" class="btn" id="btnAgregar">
        <?= icono('agregar', 'btn-agregar-ic') ?><span class="btn-agregar-tecla">Enter · </span><span id="btnAgregarTxt"><?= $temaPos === 'alta_visibilidad' ? 'Agregar' : 'Agregar producto' ?></span>
    </button>
</div>

<!-- Escáner de código de barras por cámara (Caja Express celular vertical,
     ver web/CLAUDE.md "Escáner de cámara"). Oculto por defecto; al abrirse
     el <body> gana la clase "scanner-activo" (ver assets/estilo.css), que
     reorganiza temporalmente la pantalla en ~45% cámara / ~40% tabla del
     carrito / ~15% pie de cobro y oculta lo que no hace falta mientras se
     escanea. Al cerrarse se quita la clase y todo vuelve exactamente a
     como estaba -- no se mueve ni se recrea ningún otro elemento del DOM. -->
<div class="pos-scanner" id="posScanner" hidden>
    <div class="pos-scanner-cab">
        <span id="posScannerEstado">Iniciando cámara…</span>
        <button type="button" class="pos-scanner-cerrar" id="btnCerrarScanner" aria-label="Cerrar escáner">&times;</button>
    </div>
    <div class="pos-scanner-video">
        <video id="posScannerVideo" playsinline muted></video>
        <canvas id="posScannerCanvas" hidden></canvas>
        <div class="pos-scanner-marco" id="posScannerMarco"></div>
    </div>
</div>

<div class="pos-acciones">
    <div class="pos-acciones-grupo">
        <button type="button" class="pos-tecla" data-accion="comun"><?= icono('caja', 'pos-tecla-ic pos-tecla-ic-azul') ?><b>Ctrl+P</b> <span class="pt-txt-larga">Producto común</span><span class="pt-txt-corta">Prod. común</span></button>
        <button type="button" class="pos-tecla" data-accion="buscar"><?= icono('lupa', 'pos-tecla-ic pos-tecla-ic-azul') ?><b>F10</b> Buscar</button>
        <button type="button" class="pos-tecla" data-accion="borrar"><?= icono('basurero', 'pos-tecla-ic pos-tecla-ic-rojo') ?><b>Supr</b> <span class="pt-txt-larga">Borrar art.</span><span class="pt-txt-corta">Borrar</span></button>
        <button type="button" class="pos-tecla" id="btnFV"><?= icono('etiqueta') ?> Consultar precios</button>
        <button type="button" class="pos-tecla" id="btnReposicion">
            <?= icono('reposicion') ?> Solicitar productos <span class="badge-contador" data-contador="general" hidden></span>
        </button>
    </div>
    <?php if (!$esExpress): ?>
    <div class="pos-acciones-grupo">
        <button type="button" class="pos-tecla" data-accion="entrada"><b>F7</b> Entradas</button>
        <button type="button" class="pos-tecla" data-accion="salida"><b>F8</b> Salidas</button>
    </div>
    <?php endif; ?>
</div>

<!-- Franja de avisos configurados desde Administración (Recordatorios y
     avisos, Etapa 2) -- cola de a uno, ver el bloque de JS "Avisos" más abajo -->
<div class="pos-aviso-top" id="avisoFranja" hidden>
    <span><strong id="avisoTitulo"></strong> <span id="avisoMensaje"></span></span>
    <span>
        <span class="pat-contador" id="avisoContador"></span>
        <button type="button" class="pat-cerrar" id="avisoCerrar" title="Cerrar" aria-label="Cerrar aviso">×</button>
    </span>
</div>

<!-- Pestañas de tickets: el activo + los que quedaron en espera -->
<div class="pos-tabs" id="posTabs"></div>

<!-- ===================== Carrito ===================== -->
<main class="pos-main">
    <table class="pos-tabla" id="tablaCarrito">
        <thead>
            <tr>
                <th class="c-cod">Código de barras</th>
                <th><span class="th-txt-larga">Descripción del producto</span><span class="th-txt-corta">Producto</span></th>
                <th class="c-num"><span class="th-txt-larga">Precio venta</span><span class="th-txt-corta">Precio</span></th>
                <th class="c-num">Cant.</th>
                <th class="c-num c-imp">Subtotal</th>
                <th class="c-x"></th>
            </tr>
        </thead>
        <tbody id="cuerpoCarrito"></tbody>
    </table>
    <p class="pos-vacio" id="carritoVacio">
        <span class="vacio-txt-larga">Escanea un producto para empezar. También puedes buscarlo con <b>F10</b>
        o usar <b>Ctrl+P</b> para un producto común.</span>
        <span class="vacio-txt-corta">Escanea o busca un producto para comenzar.</span>
    </p>
</main>

<!-- ===================== Pie (distribución tipo Eleventa) =====================
     Fila 1: cuántos productos lleva la venta · total grande · Cobrar
     Fila 2: acciones de la venta · última venta · ventas del día
-->
<footer class="pos-pie">
    <div class="pos-pie-fila1">
        <span class="pos-cuenta">
            <span class="pos-cuenta-ic"><?= icono('ventas') ?></span>
            <b class="pos-cuenta-n" id="nItemsN">0</b>
            <span class="pos-cuenta-txt">
                <b id="nItems">Productos</b>
                <small>en la venta actual</small>
            </span>
        </span>
        <button type="button" class="pos-cobrar" id="btnCobrar">
            <span class="pc-tecla">F12</span> Cobrar
        </button>
        <div class="pos-total-caja">
            <span class="pos-total-lbl">Total</span>
            <span class="pos-total" id="totalVenta">$0</span>
        </div>
    </div>
    <div class="pos-pie-fila2">
        <div class="pos-pie-acciones">
            <button type="button" class="pos-tecla" data-accion="pendiente"><b>F6</b> Pendiente</button>
            <button type="button" class="pos-tecla pos-tecla-rojo" data-accion="eliminar">Eliminar</button>
        </div>
        <div class="pos-ultima" id="bloqueUltima">
            <span class="pos-ultima-tit" id="uTitulo">Última venta<?= $ultima ? ' N° ' . (int)$ultima['folio'] : '' ?></span>
            <span class="pu-dato"><i>Total:</i><b id="uTotal"><?= $ultima ? clp($ultima['total']) : '$0' ?></b></span>
            <span class="pu-dato"><i>Pagó con:</i><b id="uPago"><?= $ultima && $ultima['pago_con'] !== null ? clp($ultima['pago_con']) : '$0' ?></b></span>
            <span class="pu-dato"><i>Cambio:</i><b id="uVuelto"><?= $ultima ? clp($ultima['vuelto']) : '$0' ?></b></span>
        </div>
        <button type="button" class="pos-btn-pie pos-btn-historial" id="btnVentas"><?= icono('historial') ?> Historial de ventas</button>
    </div>
</footer>

<!-- Barra de estado: último evento de la venta + conexión/sincronización + hora -->
<div class="pos-estado">
    <span class="pos-estado-msg pem-info" id="posEstadoMsg">
        <span class="pem-punto"></span>
        <span class="pem-txt" id="posEstadoTxt">Listo para vender.</span>
    </span>
    <span class="pos-estado-der">
        <span class="pos-estado-catalogo" id="avisoCatalogo" hidden>
            <span class="pec-punto"></span>
            <span id="avisoCatalogoTxt"></span>
        </span>
        <span class="pos-estado-sync pes-ok" id="posEstadoSync">
            <span class="pes-punto"></span>
            <span id="posSyncTxt">Conectado</span>
        </span>
        <span class="pos-estado-reloj">
            <?= icono('reloj') ?>
            <span id="posReloj"></span>
        </span>
    </span>
</div>

<!-- Franja azul inferior, identidad visual de Minimark (igual que en el dashboard) -->
<div class="franja-azul"></div>

<!-- ===================== Modales ===================== -->
<div class="pos-modal-fondo" id="modalFondo" hidden></div>

<!-- Cobrar -->
<section class="pos-modal pos-modal-cobrar" id="modalCobrar" hidden aria-label="Cobrar">
    <h2>Cobrar</h2>
    <div class="cobrar-total" id="cobrarTotal">$0</div>
    <!-- Forma de pago: ícono arriba + nombre debajo, las 5 en una sola fila
         (en Caja Express solo se ofrecen las permitidas — ver $esExpress). -->
    <div class="cobrar-medios">
        <?php if (!$esExpress): ?>
        <button type="button" class="medio medio-efectivo activo" data-medio="efectivo">
            <?= icono('efectivo') ?><span>Efectivo</span>
        </button>
        <?php endif; ?>
        <button type="button" class="medio medio-tarjeta<?= $esExpress ? ' activo' : '' ?>" data-medio="tarjeta">
            <?= icono('tarjeta') ?><span>Tarjeta</span>
        </button>
        <button type="button" class="medio medio-transferencia" data-medio="transferencia">
            <?= icono('transferencia') ?><span>Transferencia</span>
        </button>
        <?php if ($hayClientesFiado): ?>
        <button type="button" class="medio medio-credito" data-medio="credito">
            <?= icono('fiados') ?><span>Fiado</span>
        </button>
        <?php endif; ?>
        <?php if (!$esExpress): ?>
        <button type="button" class="medio medio-mixto" data-medio="mixto">
            <?= icono('mixto') ?><span>Mixto</span>
        </button>
        <?php endif; ?>
    </div>

    <!-- Contenido que cambia según la forma de pago elegida: el bloque ocupa
         siempre el mismo alto (ver .cobrar-dinamico en estilo.css), así el
         total, las formas de pago y los botones de abajo no se mueven. -->
    <div class="cobrar-dinamico" id="cobrarDinamico">
        <div class="cobrar-efectivo" id="bloqueEfectivo" <?= $esExpress ? 'hidden' : '' ?>>
            <label for="pagoCon">Pagó con</label>
            <input type="text" id="pagoCon" inputmode="numeric" autocomplete="off" placeholder="0">
            <div class="cobrar-vuelto">Su cambio: <b id="vuelto">$0</b></div>
        </div>

        <!-- Pago mixto: solo efectivo + tarjeta; cada campo completa el otro solo -->
        <div class="cobrar-mixto" id="bloqueMixto" hidden>
            <p class="pos-modal-ayuda">Reparte el total entre efectivo y tarjeta.</p>
            <div class="mixto-fila">
                <label for="mxEfectivo"><?= icono('efectivo') ?> Efectivo</label>
                <input type="text" id="mxEfectivo" class="mx" data-medio="efectivo" inputmode="numeric" placeholder="0">
            </div>
            <div class="mixto-fila">
                <label for="mxTarjeta"><?= icono('tarjeta') ?> Tarjeta</label>
                <input type="text" id="mxTarjeta" class="mx" data-medio="tarjeta" inputmode="numeric" placeholder="0">
            </div>
            <div class="mixto-resto" id="mixtoResto"></div>
        </div>

        <!-- A quién se le fía (fiado completo, no en mixto) -->
        <div class="cobrar-cliente" id="bloqueCliente" hidden>
            <label for="clienteFiado">¿A quién se le fía?</label>
            <select id="clienteFiado"><option value="">— Elige un cliente —</option></select>
            <div class="cliente-saldo" id="clienteSaldo"></div>
        </div>

        <!-- Tarjeta / Transferencia: se cobra el total completo, sin pasos extra
             (si el negocio no tiene Mercado Pago activado, Transferencia usa
             este mismo texto -- cero cambio para quien no usa la verificación). -->
        <p class="cobrar-vacio" id="cobrarVacio" hidden>Confirma el pago con el cliente y presiona Cobrar.</p>

        <?php if ($mpActivo): ?>
        <!-- Transferencia con verificación automática (Mercado Pago, ver
             web/CLAUDE.md "Verificación de transferencias"). Opcional: nunca
             reemplaza la confirmación manual -- el botón Cobrar de abajo
             siempre funciona igual, se haya verificado o no. -->
        <div class="cobrar-transferencia-mp" id="bloqueTransferenciaMp" hidden>
            <p class="cobrar-vacio" style="margin-bottom:10px;">Confirma el pago con el cliente y presiona Cobrar.</p>
            <button type="button" class="btn mp-verif-btn" id="btnVerificarMp">
                <?= icono('transferencia') ?><span id="btnVerificarMpTxt">Verificar transferencia</span>
            </button>
            <div class="mp-verif-estado" id="mpVerifEstado" hidden>
                <span class="mp-verif-punto"></span>
                <span class="mp-verif-txt" id="mpVerifTxt"></span>
            </div>
            <div class="mp-verif-candidatos" id="mpVerifCandidatos" hidden></div>
        </div>
        <?php endif; ?>
    </div>

    <div class="pos-modal-err" id="cobrarErr" hidden></div>
    <div class="pos-modal-btns cobrar-btns">
        <button type="button" class="btn verde grande" id="btnCobrarOk">Cobrar <span>F2</span></button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Producto común -->
<section class="pos-modal pos-modal-comun" id="modalComun" hidden aria-label="Producto común">
    <h2>Producto común</h2>
    <p class="pos-modal-ayuda">Para lo que no tiene código: pan, verduras, granel…</p>
    <label for="comunNombre">Descripción</label>
    <input type="text" id="comunNombre" autocomplete="off">
    <label for="comunPrecio">Precio</label>
    <input type="text" id="comunPrecio" inputmode="numeric" autocomplete="off">
    <div class="pos-modal-err" id="comunErr" hidden></div>
    <div class="pos-modal-btns pos-modal-btns-centrado">
        <button type="button" class="btn verde" id="btnComunOk">Agregar</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Modificar cantidad (toque en una fila del carrito, Caja Express celular
     vertical -- ver abrirModalCantidad() en el JS). Reusa el marco genérico
     .pos-modal/.pos-modal-fondo/.pos-modal-btns, ya compatible con los 3
     temas; solo se agregan las clases propias del selector "mc-*". -->
<section class="pos-modal pos-modal-cantidad" id="modalCantidad" hidden aria-label="Modificar cantidad">
    <h2>Modificar cantidad</h2>
    <p class="mc-nombre" id="mcNombre"></p>
    <p class="mc-precio" id="mcPrecio"></p>
    <div class="mc-stepper">
        <button type="button" class="btn mc-paso" id="mcMenos" aria-label="Disminuir cantidad">&minus;</button>
        <input type="text" id="mcCantidad" class="mc-cantidad" inputmode="decimal" autocomplete="off">
        <button type="button" class="btn mc-paso" id="mcMas" aria-label="Aumentar cantidad">+</button>
    </div>
    <p class="mc-subtotal">Subtotal: <b id="mcSubtotal"></b></p>
    <div class="pos-modal-err" id="mcErr" hidden></div>
    <div class="pos-modal-btns pos-modal-btns-centrado">
        <button type="button" class="btn verde" id="btnCantidadOk">Confirmar</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar</button>
    </div>
</section>

<!-- Buscar -->
<section class="pos-modal pos-modal-ancho" id="modalBuscar" hidden aria-label="Buscar producto">
    <h2>Buscar producto</h2>
    <input type="text" id="buscarQ" autocomplete="off" placeholder="Escribe parte del nombre o del código">
    <div class="buscar-res" id="buscarRes"></div>
    <div class="pos-modal-btns">
        <button type="button" class="btn gris" data-cerrar>Cerrar (Esc)</button>
    </div>
</section>

<!-- Dejar pendiente -->
<section class="pos-modal" id="modalPendiente" hidden aria-label="Dejar en espera">
    <h2>Dejar esta venta en espera</h2>
    <p class="pos-modal-ayuda">Ponle un nombre para reconocerla después (opcional).</p>
    <label for="pendEtiqueta">Nombre del ticket</label>
    <input type="text" id="pendEtiqueta" autocomplete="off" placeholder="Sra. María">
    <div class="pos-modal-btns">
        <button type="button" class="btn verde" id="btnPendOk">Dejar en espera</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Descartar un ticket en espera (reemplaza el confirm() nativo del navegador) -->
<section class="pos-modal" id="modalDescartarTicket" hidden aria-label="Descartar venta en espera">
    <h2>Descartar venta en espera</h2>
    <p class="pos-modal-ayuda" id="descartarQue"></p>
    <div class="anular-aviso">
        Se perderán los productos de este ticket. Esta acción no se puede deshacer.
    </div>
    <div class="pos-modal-btns">
        <button type="button" class="btn rojo" id="btnDescartarOk">Descartar</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Entrada / salida de efectivo -->
<section class="pos-modal pos-modal-mov" id="modalMov" hidden aria-label="Movimiento de efectivo">
    <h2>
        <span class="mov-icono mov-icono-entrada"><?= icono('bajar') ?></span>
        <span class="mov-icono mov-icono-salida"><?= icono('subir') ?></span>
        <span id="movTitulo">Salida de efectivo</span>
    </h2>
    <label for="movMonto">Monto</label>
    <div class="campo-peso campo-peso-mov">
        <span class="campo-peso-signo">$</span>
        <input type="text" id="movMonto" inputmode="numeric" autocomplete="off">
    </div>
    <?php if ($puedeGasto): ?>
    <div id="movTipoSalida" hidden>
        <p class="mov-tipo-titulo">Tipo de salida</p>
        <label class="mov-opcion-radio">
            <input type="radio" name="movTipoSalida" id="movOpGasto" value="gasto" checked>
            <span class="mov-opcion-radio-tit">Gasto del negocio</span>
            <span class="mov-opcion-radio-desc">Descuenta dinero y registra el gasto.</span>
        </label>
        <label class="mov-opcion-radio">
            <input type="radio" name="movTipoSalida" id="movOpRetiro" value="retiro">
            <span class="mov-opcion-radio-tit">Retiro de efectivo</span>
            <span class="mov-opcion-radio-desc">Solo descuenta dinero de caja.</span>
        </label>
    </div>
    <?php endif; ?>
    <label for="movMotivo" id="movMotivoLbl">Motivo *</label>
    <input type="text" id="movMotivo" autocomplete="off">
    <div class="pos-modal-err" id="movErr" hidden></div>
    <div class="pos-modal-btns pos-modal-btns-centrado">
        <button type="button" class="btn rojo" id="btnMovOk">Registrar</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Anular una venta -->
<section class="pos-modal" id="modalAnular" hidden aria-label="Anular venta">
    <h2>Anular venta</h2>
    <p class="pos-modal-ayuda" id="anularQue"></p>
    <div class="anular-aviso">
        La venta deja de contar en la caja y en los reportes. Si fue fiada, se le
        quita la deuda al cliente. Queda registrado con tu nombre.
    </div>
    <label for="anularMotivo">Motivo *</label>
    <input type="text" id="anularMotivo" autocomplete="off"
           placeholder="Se equivocó de producto / el cliente se arrepintió">
    <div class="pos-modal-err" id="anularErr" hidden></div>
    <div class="pos-modal-btns">
        <button type="button" class="btn rojo" id="btnAnularOk">Anular venta</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Ventas del día: todas las cajas y vendedoras del negocio, un día a la vez -->
<section class="pos-modal pos-modal-ventasdia" id="modalVentas" hidden aria-label="Ventas del día">
    <div class="ventasdia-cabecera">
        <div class="ventasdia-titulo">
            <h2>Ventas del día</h2>
            <span class="ventasdia-cuenta" id="ventasDiaCuenta"></span>
        </div>
        <div class="ventasdia-fecha">
            <label for="ventasDiaFecha">Día</label>
            <input type="date" id="ventasDiaFecha">
        </div>
    </div>
    <div class="ventasdia-layout">
        <div class="ventasdia-izq">
            <div class="tabla-wrap ventasdia-tabla-wrap">
                <table class="pos-tabla">
                    <thead><tr>
                        <th class="vd-c-folio">Folio</th><th class="vd-c-fecha">Fecha y hora</th><th class="vd-c-vend">Vendedor</th><th class="c-num vd-c-art">Art.</th><th class="c-num vd-c-tot">Total</th>
                    </tr></thead>
                    <tbody id="ventasDiaTbody"></tbody>
                </table>
            </div>
        </div>
        <div class="ventasdia-der-wrap">
            <div class="ventasdia-der" id="ventasDiaDetalle">
                <p class="pos-vacio">Selecciona una venta para ver el detalle.</p>
            </div>
        </div>
    </div>
    <div class="pos-modal-btns ventasdia-pie">
        <button type="button" class="btn gris" data-cerrar>Cerrar (Esc)</button>
    </div>
</section>

<!-- Consultar precios: Frutas y verduras / Cecinas y quesos / Productos sin código -->
<section class="pos-modal pos-modal-ancho" id="modalFV" hidden aria-label="Consultar precios">
    <div class="fv-cab">
        <h2>Consultar precios</h2>
        <div class="pos-modal-btns" style="margin:0">
            <button type="button" class="btn sm verde" id="btnFVNuevo">+ Nuevo producto</button>
            <a class="btn sm gris" href="precios_fv_imprimir.php" target="_blank" rel="noopener" id="fvImprimir">Imprimir lista</a>
        </div>
    </div>
    <div class="fv-tabs" id="fvTabs">
        <?php foreach (\App\Models\PrecioFV::CATEGORIAS as $cat => $etiqueta): ?>
            <button type="button" class="fv-tab" data-cat="<?= h($cat) ?>">
                <?= icono($cat === 'frutas_verduras' ? 'precios' : ($cat === 'cecinas_quesos' ? 'quesos' : 'etiqueta')) ?>
                <?= h($etiqueta) ?>
            </button>
        <?php endforeach; ?>
    </div>
    <input type="text" id="fvBuscar" autocomplete="off" placeholder="Buscar por nombre…" style="margin-top:10px">
    <div class="fv-grid" id="fvGrid"></div>
    <div class="pos-modal-btns">
        <button type="button" class="btn gris" data-cerrar>Cerrar (Esc)</button>
    </div>
</section>

<!-- Consultar precios: crear / editar producto -->
<section class="pos-modal" id="modalFVForm" hidden aria-label="Producto de consulta de precios">
    <h2 id="fvFormTitulo">Nuevo producto</h2>
    <form id="fvForm">
        <input type="hidden" id="fvId" value="">
        <label for="fvNombre">Producto *</label>
        <input type="text" id="fvNombre" autocomplete="off" placeholder="Ej: Tomate" required>
        <label for="fvPrecio">Precio *</label>
        <input type="text" id="fvPrecio" inputmode="numeric" placeholder="Ej: 1.200" required>
        <label for="fvCategoria">Categoría</label>
        <select id="fvCategoria">
            <?php foreach (\App\Models\PrecioFV::CATEGORIAS as $cat => $etiqueta): ?>
                <option value="<?= h($cat) ?>"><?= h($etiqueta) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="fvUnidad">Unidad</label>
        <select id="fvUnidad">
            <?php foreach (['kilo', '½ kilo', 'unidad', 'bandeja', 'malla', 'atado', 'docena', 'caja', 'paquete'] as $u): ?>
                <option value="<?= h($u) ?>"><?= h($u) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="fvObservacion">Observación</label>
        <input type="text" id="fvObservacion" autocomplete="off" placeholder="Ej: de la feria (opcional)">
        <label>Foto (opcional)</label>
        <div class="fv-form-imagen">
            <img id="fvPreview" class="fv-form-preview" alt="" hidden>
            <div id="fvPreviewVacia" class="fv-form-preview fv-img-vacia"><?= icono('precios', 'ic') ?></div>
            <input type="file" id="fvImagen" accept="image/jpeg,image/png,image/webp">
        </div>
        <label class="check-inline" style="margin-top:12px">
            <input type="checkbox" id="fvQuitarImagen"> Quitar la foto actual
        </label>
        <label class="check-inline">
            <input type="checkbox" id="fvActivo" checked> Visible en la lista
        </label>
    </form>
    <div class="pos-modal-err" id="fvFormErr" hidden></div>
    <div class="pos-modal-btns">
        <button type="button" class="btn verde" id="btnFVGuardar">Guardar</button>
        <button type="button" class="btn gris" id="btnFVCancelar">Cancelar (Esc)</button>
        <button type="button" class="btn rojo" id="btnFVEliminar" style="margin-left:auto" hidden>Eliminar</button>
    </div>
</section>

<!-- Temas visuales del POS -->
<section class="pos-modal pos-modal-ancho" id="modalTemas" hidden aria-label="Personalizar apariencia">
    <h2>Personalizar apariencia</h2>
    <div class="tema-grid" id="temaGrid" role="radiogroup" aria-label="Tema visual">
        <?php foreach ([
            ['id' => 'clasico', 'nombre' => 'Clásico', 'desc' => 'El diseño de siempre, sin cambios.'],
            ['id' => 'oscuro', 'nombre' => 'Oscuro', 'desc' => 'Fondo oscuro para ambientes con poca luz.'],
            ['id' => 'alta_visibilidad', 'nombre' => 'Alta visibilidad', 'desc' => 'Textos más grandes y mayor contraste.'],
        ] as $t): ?>
            <button type="button" class="tema-card" data-tema="<?= h($t['id']) ?>"
                    role="radio" aria-checked="false" tabindex="-1">
                <span class="tema-mini" data-tema-preview="<?= h($t['id']) ?>" aria-hidden="true">
                    <span class="tm-barra"></span>
                    <span class="tm-fila tm-fila-sel"></span>
                    <span class="tm-fila"></span>
                    <span class="tm-boton"></span>
                </span>
                <span class="tema-card-ic"><?= icono('tema') ?></span>
                <span class="tema-card-nombre"><?= h($t['nombre']) ?></span>
                <span class="tema-card-desc"><?= h($t['desc']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="pos-modal-btns pos-modal-btns-centrado">
        <button type="button" class="btn verde" id="btnTemaGuardar">Guardar</button>
        <button type="button" class="btn gris" data-cerrar>Cancelar (Esc)</button>
    </div>
</section>

<!-- Reposición de productos entre sucursales (Fase 5): la misma pantalla de
     reposicion.php/reposicion_solicitud.php, en "modo embebido" dentro de un
     iframe -- cero HTML/JS propio para el pedido/preparación/envío/recepción,
     reutiliza 100% esa lógica (ver app/Controllers/ReposicionController.php
     y assets/reposicion_embebido.js). Las pestañas son del MODAL, no se
     repiten dentro del iframe (ver "embebido" en reposicion/index.php). -->
<section class="pos-modal pos-modal-reposicion" id="modalReposicion" hidden aria-label="Solicitar productos">
    <div class="repo-modal-cab">
        <h2><?= icono('reposicion') ?> Solicitar productos</h2>
    </div>
    <div class="repo-modal-tabs" id="repoModalTabs">
        <button type="button" class="repo-modal-tab activo" data-tab="actual">Pedido actual</button>
        <button type="button" class="repo-modal-tab" data-tab="recibidas">Solicitudes recibidas
            <span class="repo-tab-contador" data-contador="recibidas" <?= ($contadorReposicion['recibidas'] ?? 0) > 0 ? '' : 'hidden' ?>><?= (int)($contadorReposicion['recibidas'] ?? 0) ?></span>
        </button>
        <button type="button" class="repo-modal-tab" data-tab="realizadas">Solicitudes realizadas
            <span class="repo-tab-contador" data-contador="realizadas" <?= ($contadorReposicion['realizadas'] ?? 0) > 0 ? '' : 'hidden' ?>><?= (int)($contadorReposicion['realizadas'] ?? 0) ?></span>
        </button>
    </div>
    <div class="repo-modal-cuerpo">
        <iframe id="repoFrame" title="Solicitar productos"></iframe>
    </div>
    <div class="pos-modal-btns">
        <button type="button" class="btn gris" data-cerrar>Cerrar (Esc)</button>
    </div>
</section>

<div class="pos-toast" id="toast" hidden></div>

<script>
(function () {
'use strict';

// ---------- Estado ----------
// Caja Express: celular/tablet sin efectivo. El servidor rechaza igual
// cualquier intento (PosApiController/lib/pos.php); esto solo evita
// ofrecer algo que de todas formas se va a rechazar.
var ES_EXPRESS = <?= $esExpress ? 'true' : 'false' ?>;
var ICONO_BASURERO = <?= json_encode(icono('basurero'), JSON_UNESCAPED_SLASHES) ?>;   // papelera del botón de quitar línea
var carrito = [];          // líneas de la venta actual
var sel = -1;              // índice de la línea seleccionada (para Supr)
var medio = ES_EXPRESS ? 'tarjeta' : 'efectivo';
var cobrando = false;      // evita cobrar dos veces con doble clic/tecla
var ticketNum = 1;         // número del ticket en curso (solo visual, como Eleventa)
var ticketEtiqueta = '';   // nombre del ticket en curso, si vino de "F6 Pendiente" o de retomar uno con nombre
var cambiandoTicket = false;  // true mientras se aparca el carrito activo y se abre otro (evita doble clic)
var clientes = null;       // clientes de fiado (se cargan al elegir Fiado o Mixto)
var espera = <?= json_encode($espera, JSON_UNESCAPED_UNICODE) ?>;
// Posición fija de la pestaña activa, igual que una pestaña de navegador: no
// cambia al pasar de activa a pendiente ni al revés. La posición 0 es
// siempre el "ticket nuevo sin nombre" (como en Eleventa); las ventas
// pendientes se acumulan desde la 1 hacia la derecha. restaurarCarrito() la
// reemplaza si había un carrito a medio llenar con su propio lugar guardado.
var ticketOrden = 0;
// Cuando el ticket activo NO es el de la posición 0 (porque se retomó un
// pendiente), acá queda guardado el número del ticket en blanco que sigue
// visible, inactivo, en esa posición -- para poder volver a él sin perderlo
// y sin que genere ningún registro en el servidor mientras esté vacío.
// null cuando el activo ya es ese mismo blanco (no hace falta nada más).
var blanco = null;
// Promociones vigentes, embebidas para que el carrito las muestre al instante.
// El servidor las RECALCULA al cobrar: esto es solo para que la vendedora vea
// el precio correcto mientras arma la venta.
var promos = <?= json_encode($promos, JSON_UNESCAPED_UNICODE) ?>;

// ---------- Temas visuales (menú Opciones -> Temas) ----------
var TEMAS_VALIDOS = ['clasico', 'oscuro', 'alta_visibilidad'];
var temaActual = document.body.getAttribute('data-tema') || 'clasico';  // lo que se ve ahora
var temaElegido = temaActual;          // tarjeta marcada dentro del selector (antes de Guardar)
var temaAlAbrirSelector = temaActual;  // para revertir si el selector se cierra sin guardar
var temaGuardadoEnModal = true;        // false mientras el selector está abierto y aún no se guardó
var temaFocoIdx = 0;                   // índice de tarjeta con foco (navegación por flechas)
var temaIntentoId = 0;                 // descarta la respuesta de un guardado ya superado por uno más nuevo
var sincronizandoTema = false;         // candado: nunca dos guardados de tema en vuelo a la vez
// Desfase (servidor - local), para no confiar en el reloj de cada equipo al
// ordenar guardados entre dispositivos (ver guardarTema()/api()). Arranca en
// 0 (reloj local tal cual) y se corrige con cada respuesta REAL de red -
// nunca con un valor embebido en el HTML, que si la página se sirvió desde
// la caché del Service Worker sin conexión podría estar desactualizado.
var desfaseReloj = 0;

var $ = function (id) { return document.getElementById(id); };

// ---------- Campo de código: foco sin tapar el teclado virtual (Caja Express
// celular vertical) ----------
// El campo necesita el foco SIEMPRE (así el lector físico USB/Bluetooth
// "teclea" ahí sin que la vendedora toque nada), pero el teclado en pantalla
// no debería aparecer solo porque el campo tiene el foco -- ocupa media
// pantalla sin que lo haya pedido nadie. inputmode="none" oculta el teclado
// sin usar readonly/disabled (eso sí rompería al lector físico, que necesita
// un campo editable de verdad): se activa para cualquier foco "automático"
// (abrir la caja, cerrar un modal, cerrar el escáner, terminar una venta) y
// se desactiva solo cuando la vendedora toca el campo con el dedo a
// propósito, que es cuando sí quiere escribir un código a mano. Fuera de
// Caja Express celular vertical no se toca nada: el campo se enfoca igual
// que siempre, sin tocar inputmode.
function esExpressMovilVertical() {
    return ES_EXPRESS && window.matchMedia('(max-width:700px) and (orientation:portrait)').matches;
}
function focoCodigoSinTeclado() {
    if (esExpressMovilVertical()) $('codigo').setAttribute('inputmode', 'none');
    $('codigo').focus();
}
function focoCodigoConTeclado() {
    var c = $('codigo');
    if (c.getAttribute('inputmode') !== 'none') return;   // ya estaba en modo teclado, nada que hacer
    c.removeAttribute('inputmode');
    // Si ya tenía el foco (puesto por focoCodigoSinTeclado), cambiar el
    // inputmode solo no siempre reabre el teclado -- se repite el foco
    // dentro del mismo toque para forzarlo.
    c.blur();
    c.focus();
}

// ---------- Formato chileno ----------
// ---------- Campos de dinero: solo números ----------
// El servidor ya rechaza montos <= 0, pero conviene que ni siquiera se puedan
// escribir: una vendedora apurada no debería llegar al mensaje de error.
// Se aplica a TODO input marcado como numérico, así los campos que se agreguen
// en el futuro quedan protegidos sin acordarse de esto.
//   numeric -> solo dígitos y el punto de los miles ("16.500")
//   decimal -> además la coma, para cantidades por peso ("8,5" kilos)
// El signo menos nunca pasa: en una caja no existen los montos negativos.
function limpiarNumerico(el) {
    var permitido = el.inputMode === 'decimal' ? /[^0-9.,]/g : /[^0-9.]/g;
    var antes = el.value, pos = el.selectionStart;
    var luego = antes.replace(permitido, '');
    if (luego === antes) return;
    el.value = luego;
    // Se recoloca el cursor donde estaba, descontando lo que se quitó.
    try { el.setSelectionRange(pos - (antes.length - luego.length), pos - (antes.length - luego.length)); } catch (_) {}
}
Array.prototype.forEach.call(
    document.querySelectorAll('input[inputmode=numeric], input[inputmode=decimal]'),
    function (el) {
        if (el.id === 'cerrojoPin') return;      // el PIN tiene su propia validación
        el.addEventListener('input', function () { limpiarNumerico(el); });
    }
);

function clp(n) {
    n = Math.round(Number(n) || 0);
    return '$' + n.toLocaleString('es-CL');
}
// "5.000" / "$5.000" -> 5000  (en CLP el punto separa miles)
function num(txt) {
    var s = String(txt == null ? '' : txt).replace(/[$\s.]/g, '').replace(',', '.');
    var v = parseFloat(s);
    return isNaN(v) ? null : v;
}
// Separador de miles en vivo para los montos de la ventana de Cobrar (mismo
// patrón que formatoMiles() en facturas/panel.php y producto_form.php).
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
function uuid4() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
        var r = Math.random() * 16 | 0;
        return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });
}

function toast(msg, malo) {
    var t = $('toast');
    t.textContent = msg;
    t.className = 'pos-toast' + (malo ? ' malo' : '');
    t.hidden = false;
    clearTimeout(t._t);
    t._t = setTimeout(function () { t.hidden = true; }, 2600);
}

/**
 * Barra de estado inferior: a diferencia del toast (que se esconde solo),
 * el último evento se queda a la vista hasta que ocurra el próximo. Una
 * advertencia o error se asegura al menos 5s en pantalla para que un evento
 * normal inmediatamente después (ej. escanear el siguiente producto) no la
 * tape antes de que la vendedora llegue a leerla.
 */
var ESTADO_PESO = { info: 0, ok: 1, warn: 2, error: 3 };
var estadoTipoActual = 'info';
var estadoVigenteHasta = 0;
function pintarEstado(texto, tipo) {
    tipo = tipo || 'info';
    var ahora = Date.now();
    if (ESTADO_PESO[tipo] < ESTADO_PESO[estadoTipoActual] && ahora < estadoVigenteHasta) return;
    estadoTipoActual = tipo;
    estadoVigenteHasta = (tipo === 'warn' || tipo === 'error') ? ahora + 5000 : ahora;
    $('posEstadoMsg').className = 'pos-estado-msg pem-' + tipo;
    $('posEstadoTxt').textContent = texto;
}

// ================= Copia local del catálogo =================
// La caja guarda todo el catálogo en el propio PC (IndexedDB) para que
// escanear sea instantáneo y para poder vender aunque se caiga internet.
// Ver docs/POS_DISENO.md (Etapa 3).

var DB_NOMBRE = 'minimark-pos', DB_VERSION = 2;
var catalogo = [];          // productos en memoria (búsqueda instantánea)
var porCodigo = {};         // índice código -> producto
var catalogoFecha = null;   // cuándo se bajó esta copia

function abrirDB() {
    return new Promise(function (ok, err) {
        var r = indexedDB.open(DB_NOMBRE, DB_VERSION);
        r.onupgradeneeded = function (e) {
            var db = e.target.result;
            if (!db.objectStoreNames.contains('productos')) {
                db.createObjectStore('productos', { keyPath: 'codigo' });
            }
            if (!db.objectStoreNames.contains('meta')) {
                db.createObjectStore('meta', { keyPath: 'k' });
            }
            // Cola de ventas hechas sin internet, esperando subir.
            if (!db.objectStoreNames.contains('cola')) {
                db.createObjectStore('cola', { keyPath: 'uuid' });
            }
        };
        r.onsuccess = function () { ok(r.result); };
        r.onerror = function () { err(r.error); };
    });
}

/** Lee un valor suelto del almacén 'meta'. */
function leerMeta(clave) {
    return abrirDB().then(function (db) {
        return new Promise(function (ok) {
            var p = db.transaction('meta', 'readonly').objectStore('meta').get(clave);
            p.onsuccess = function () { ok(p.result ? p.result.v : null); };
            p.onerror = function () { ok(null); };
        });
    }).catch(function () { return null; });
}

function guardarMeta(clave, valor) {
    return abrirDB().then(function (db) {
        return new Promise(function (ok) {
            var t = db.transaction('meta', 'readwrite');
            t.objectStore('meta').put({ k: clave, v: valor });
            t.oncomplete = function () { ok(true); };
            t.onerror = function () { ok(false); };
        });
    }).catch(function () { return false; });
}

/** Guarda el catálogo completo (reemplaza el anterior). */
function guardarCatalogo(productos) {
    return abrirDB().then(function (db) {
        return new Promise(function (ok, err) {
            var t = db.transaction('productos', 'readwrite');
            var st = t.objectStore('productos');
            st.clear();
            productos.forEach(function (p) { st.put(p); });
            t.oncomplete = function () { ok(true); };
            t.onerror = function () { err(t.error); };
        });
    });
}

/** Lee el catálogo guardado a memoria. */
function cargarCatalogoLocal() {
    return abrirDB().then(function (db) {
        return new Promise(function (ok) {
            var p = db.transaction('productos', 'readonly').objectStore('productos').getAll();
            p.onsuccess = function () { ok(p.result || []); };
            p.onerror = function () { ok([]); };
        });
    }).catch(function () { return []; });
}

function indexarCatalogo(lista) {
    catalogo = lista || [];
    porCodigo = {};
    catalogo.forEach(function (p) { porCodigo[String(p.codigo)] = p; });
}

/** Detecta si el servidor es de una instalación distinta a la que este
 *  navegador tenía guardada (ver web/CLAUDE.md "Identificador de
 *  instalación"): si es así, el catálogo local ya no sirve de verdad (es de
 *  otra base de datos), así que se vacía y se borra la firma guardada --
 *  la próxima comprobación baja el catálogo completo de cero. Nunca mezcla
 *  catálogos de dos instalaciones distintas. */
function compararInstalacion(idServidor) {
    if (!idServidor) return Promise.resolve(false);
    return leerMeta('instalacion_id').then(function (idGuardado) {
        if (!idGuardado) return guardarMeta('instalacion_id', idServidor).then(function () { return false; });
        if (idGuardado === idServidor) return false;
        return guardarCatalogo([])
            .then(function () { return guardarMeta('firma', null); })
            .then(function () { return guardarMeta('instalacion_id', idServidor); })
            .then(function () { indexarCatalogo([]); return true; });
    }).catch(function () { return false; });
}

var consultandoCatalogo = false;   // candado: nunca dos consultas en vuelo
var catalogoUltimaComprobacion = null;  // Date de la última consulta exitosa (hubo o no cambios)
var catalogoUltimoError = false;        // la última consulta intentada falló de verdad (no por estar offline)

/**
 * Comprueba si el catálogo cambió y lo baja solo si corresponde. Manda la
 * firma que ya tenemos: si el servidor responde "sin cambios", no viaja ni
 * un producto. Nunca interrumpe la venta: corre en segundo plano y, si
 * falla, el POS sigue con la última copia local válida.
 */
function sincronizarCatalogo() {
    if (consultandoCatalogo) return Promise.resolve(false);
    if (!navigator.onLine) { pintarEstadoCatalogo(); return Promise.resolve(false); }
    consultandoCatalogo = true;
    pintarEstadoCatalogo();
    return leerMeta('firma').then(function (firma) {
        return api('catalogo' + (firma ? '&firma=' + encodeURIComponent(firma) : ''), null, 'GET');
    }).then(function (j) {
        return compararInstalacion(j.instalacion_id).then(function (renovado) {
            catalogoUltimoError = false;
            catalogoUltimaComprobacion = new Date();
            return guardarMeta('ultima_comprobacion', catalogoUltimaComprobacion.toISOString()).then(function () {
                if (renovado) {
                    pintarEstado('Se detectó una instalación distinta: se renovó el catálogo.', 'warn');
                }
                if (j.sin_cambios) return false;
                return guardarCatalogo(j.productos)
                    .then(function () { return guardarMeta('firma', j.firma); })
                    .then(function () { return guardarMeta('fecha', new Date().toISOString()); })
                    .then(function () {
                        indexarCatalogo(j.productos);
                        if (j.promos) promos = j.promos;
                        catalogoFecha = new Date();
                        return true;
                    });
            });
        });
    }).catch(function () {
        catalogoUltimoError = true;    // hubo conexión pero el servidor falló (o respuesta inválida)
        return false;
    }).then(function (cambio) {
        consultandoCatalogo = false;
        pintarEstadoCatalogo();
        return cambio;
    });
}

/** Busca en la copia local: por código exacto, o por nombre/código parcial. */
function buscarLocal(q) {
    q = String(q || '').trim();
    if (!q) return [];
    if (porCodigo[q]) return [porCodigo[q]];
    var t = q.toLowerCase(), out = [];
    for (var i = 0; i < catalogo.length && out.length < 20; i++) {
        var p = catalogo[i];
        if (String(p.codigo).indexOf(q) === 0 || p.nombre.toLowerCase().indexOf(t) >= 0) {
            out.push(p);
        }
    }
    return out;
}

/** "hace N min/horas/días", o la fecha si ya pasó más de una semana. */
function formatoRelativo(fecha) {
    var seg = Math.floor((Date.now() - fecha.getTime()) / 1000);
    if (seg < 60) return 'recién';
    var min = Math.floor(seg / 60);
    if (min < 60) return 'hace ' + min + (min === 1 ? ' minuto' : ' minutos');
    var horas = Math.floor(min / 60);
    if (horas < 24) return 'hace ' + horas + (horas === 1 ? ' hora' : ' horas');
    var dias = Math.floor(horas / 24);
    if (dias < 7) return 'hace ' + dias + (dias === 1 ? ' día' : ' días');
    return fecha.toLocaleDateString('es-CL', { day: 'numeric', month: 'long' });
}

function tituloCatalogo() {
    return 'Última comprobación: ' + (catalogoUltimaComprobacion ? formatoRelativo(catalogoUltimaComprobacion) : 'nunca')
        + ' · Última descarga: ' + (catalogoFecha ? formatoRelativo(catalogoFecha) : 'nunca');
}

/** Indicador permanente (barra de estado inferior) de si el catálogo está al
 *  día -- antes era una franja arriba, que ahora ocupa la cola de avisos (ver
 *  más abajo). Representa la última COMPROBACIÓN real con el servidor, no
 *  solo la conexión ni la antigüedad de la descarga (esas fechas quedan en
 *  el tooltip). Precedencia: verificando > error > sin verificar/offline >
 *  actualizado. */
function pintarEstadoCatalogo() {
    var el = $('avisoCatalogo'), clase, texto;
    var pasaronMasDe10Min = !catalogoUltimaComprobacion
        || (Date.now() - catalogoUltimaComprobacion.getTime()) > 600000;
    if (consultandoCatalogo) {
        clase = 'pec-sync'; texto = 'Actualizando catálogo...';
    } else if (catalogoUltimoError) {
        clase = 'pec-error'; texto = 'Error al actualizar catálogo';
    } else if (!navigator.onLine || pasaronMasDe10Min) {
        clase = 'pec-stale'; texto = 'Catálogo sin verificar';
    } else {
        clase = 'pec-ok'; texto = 'Catálogo actualizado';
    }
    el.className = 'pos-estado-catalogo ' + clase;
    $('avisoCatalogoTxt').textContent = texto;
    el.title = tituloCatalogo();
    el.hidden = false;
}

// ================= Avisos (Recordatorios y avisos, Etapa 2) =================
// Franja superior (#avisoFranja): cola de avisos vigentes para este negocio,
// configurados desde Administración -- inmediatos, programados o
// recurrentes. El servidor decide SIEMPRE si un aviso corresponde ahora
// (Aviso::vigentesParaNegocio); el navegador solo hace de cola y de
// cronómetro. Ver el diseño completo en el plan de la Etapa 2.
//
// sessionStorage (no localStorage): cada pestaña/caja es independiente --
// cerrar un aviso en una caja no lo oculta en otra abierta en el mismo
// navegador (ver CLAUDE.md / plan, "Decisiones de diseño").

var NEGOCIO_ID = <?= (int)$sesion['negocio_id'] ?>;
var SESION_ID = <?= (int)$sesion['id'] ?>;
// Verificación de transferencias (Mercado Pago, ver web/CLAUDE.md): si este
// negocio no la activó, MP_ACTIVO queda en false y el bloque #bloqueTransferenciaMp
// ni siquiera existe en el HTML (ver arriba) -- todo lo que sigue queda inerte.
var MP_ACTIVO = <?= $mpActivo ? 'true' : 'false' ?>;
// Identificador fijo de ESTA instalación (ver web/CLAUDE.md "Identificador de
// instalación" / App\Models\Configuracion::instalacionId()): viaja en cada
// venta para que el servidor nunca confunda una venta offline con la de otra
// instalación, y acá mismo se compara contra el que ya tenía guardado este
// navegador para detectar ese caso y renovar el catálogo local -- ver más
// abajo, justo después de abrirDB().
var INSTALACION_ID = <?= json_encode($instalacionId) ?>;
var CLAVE_COLA_AVISOS = 'cola_avisos:' + NEGOCIO_ID + ':' + SESION_ID;

var colaAvisos = [];
var avisoTimeoutId = null;
var consultandoAvisos = false;

function claveAvisoCerrado(ocurrencia) {
    return 'aviso:' + NEGOCIO_ID + ':' + SESION_ID + ':' + ocurrencia;
}
function avisoCerrado(ocurrencia) {
    try { return sessionStorage.getItem(claveAvisoCerrado(ocurrencia)) !== null; }
    catch (e) { return false; }
}
function marcarAvisoCerrado(ocurrencia) {
    try { sessionStorage.setItem(claveAvisoCerrado(ocurrencia), '1'); } catch (e) {}
}

/** Persiste la cola completa (lo que falta mostrar + lo que se está
 *  mostrando), no solo los cierres -- así un aviso que esperaba turno
 *  sobrevive a recargar esta misma pestaña. */
function guardarColaAvisos() {
    try { sessionStorage.setItem(CLAVE_COLA_AVISOS, JSON.stringify(colaAvisos)); } catch (e) {}
}
function restaurarColaAvisos() {
    try {
        var g = sessionStorage.getItem(CLAVE_COLA_AVISOS);
        return g ? JSON.parse(g) : [];
    } catch (e) { return []; }
}

function pintarAviso() {
    var el = $('avisoFranja');
    if (!colaAvisos.length) { el.hidden = true; return; }
    var a = colaAvisos[0];
    el.className = 'pos-aviso-top pat-' + a.color;
    $('avisoTitulo').textContent = a.titulo;
    $('avisoMensaje').textContent = a.mensaje;
    $('avisoContador').textContent = colaAvisos.length > 1 ? ('1 de ' + colaAvisos.length) : '';
    el.hidden = false;
}

/** Muestra el primero de la cola y arranca SU PROPIO cronómetro completo
 *  (la vigencia del servidor solo sirvió para dejarlo entrar a la cola; la
 *  duración en pantalla cuenta recién desde que le toca turno). Si ya hay
 *  uno mostrándose, solo repinta (por si cambió el contador "1 de N"). */
function mostrarSiguienteAviso() {
    pintarAviso();
    if (avisoTimeoutId !== null || !colaAvisos.length) return;
    avisoTimeoutId = setTimeout(function () { cerrarAvisoActual(false); }, colaAvisos[0].duracion_min * 60000);
}

/** Cierra el aviso que se está mostrando (manual, con la "×", o automático,
 *  al agotarse su duración) y pasa al siguiente. SIEMPRE limpia el
 *  cronómetro primero: si no, el del aviso que se cierra a mano dispararía
 *  más tarde y cortaría de golpe al que venga después. */
function cerrarAvisoActual(manual) {
    if (!colaAvisos.length) return;
    clearTimeout(avisoTimeoutId);
    avisoTimeoutId = null;
    var a = colaAvisos.shift();
    marcarAvisoCerrado(a._ocurrencia);
    guardarColaAvisos();
    mostrarSiguienteAviso();
}

/** Consulta cada 30s qué avisos corresponden ahora. Manda los ids que ya
 *  tiene en cola para que el servidor le avise cuáles retirar (porque un
 *  admin los desactivó o eliminó) antes de agregar los nuevos vigentes. */
function consultarAvisos() {
    if (consultandoAvisos || !navigator.onLine) return;
    consultandoAvisos = true;
    var ids = colaAvisos.map(function (a) { return a.id; }).join(',');
    api('avisos' + (ids ? '&en_cola=' + ids : ''), null, 'GET').then(function (j) {
        (j.retirar || []).forEach(function (id) {
            var eraElVisible = colaAvisos.length && colaAvisos[0].id === id;
            colaAvisos = colaAvisos.filter(function (a) { return a.id !== id; });
            if (eraElVisible) { clearTimeout(avisoTimeoutId); avisoTimeoutId = null; }
        });
        (j.avisos || []).forEach(function (a) {
            var ocurrencia = a.id + ':' + a.ventana_inicio;
            if (avisoCerrado(ocurrencia)) return;
            if (colaAvisos.some(function (x) { return x._ocurrencia === ocurrencia; })) return;
            a._ocurrencia = ocurrencia;
            colaAvisos.push(a);
        });
        guardarColaAvisos();
        mostrarSiguienteAviso();
    }).catch(function () { /* se reintenta en el próximo ciclo de 30s */ })
      .then(function () { consultandoAvisos = false; });
}

$('avisoCerrar').addEventListener('click', function () { cerrarAvisoActual(true); });

colaAvisos = restaurarColaAvisos();
mostrarSiguienteAviso();
setInterval(consultarAvisos, 30000);

// ================= Carrito a prueba de cortes =================
// El carrito se guarda en el PC en cada cambio. Si se cierra el navegador o
// se corta la luz, al volver a abrir está tal cual quedó.

var restaurando = false;    // evita guardar mientras se está restaurando

function guardarCarrito() {
    if (restaurando) return;
    guardarMeta('carrito', { items: carrito, ticket: ticketNum, orden: ticketOrden, blanco: blanco, ts: Date.now() });
}

function restaurarCarrito() {
    return leerMeta('carrito').then(function (g) {
        if (!g || !g.items || !g.items.length) return false;
        restaurando = true;
        carrito = g.items;
        ticketNum = g.ticket || 1;
        // Si el respaldo es de antes de este cambio, no trae "orden"/"blanco":
        // se dejan los que ya se calcularon por defecto al cargar la página.
        if (g.orden != null) ticketOrden = g.orden;
        if (g.blanco !== undefined) blanco = g.blanco;
        sel = carrito.length - 1;
        restaurando = false;
        pintarCarrito();
        toast('Se recuperó la venta que había quedado a medias.');
        return true;
    }).catch(function () { return false; });
}

// ================= Ventas sin internet =================
// Al cobrar sin conexión, la venta se guarda en una cola local y sube sola
// cuando vuelve internet. Cada una lleva su uuid: el servidor la registra una
// sola vez aunque se reenvíe (misma idempotencia que las facturas).

var pendientes = 0;
var sincronizando = false;

function guardarEnCola(venta) {
    return abrirDB().then(function (db) {
        return new Promise(function (ok, err) {
            var t = db.transaction('cola', 'readwrite');
            t.objectStore('cola').put(venta);
            t.oncomplete = function () { ok(true); };
            t.onerror = function () { err(t.error); };
        });
    });
}

function leerCola() {
    return abrirDB().then(function (db) {
        return new Promise(function (ok) {
            var p = db.transaction('cola', 'readonly').objectStore('cola').getAll();
            p.onsuccess = function () { ok(p.result || []); };
            p.onerror = function () { ok([]); };
        });
    }).catch(function () { return []; });
}

function borrarDeCola(uuid) {
    return abrirDB().then(function (db) {
        return new Promise(function (ok) {
            var t = db.transaction('cola', 'readwrite');
            t.objectStore('cola').delete(uuid);
            t.oncomplete = function () { ok(true); };
            t.onerror = function () { ok(false); };
        });
    }).catch(function () { return false; });
}

function pintarPendientes() {
    var b = $('posPendientes');
    b.hidden = pendientes === 0;
    b.textContent = pendientes === 1
        ? '1 venta por subir'
        : pendientes + ' ventas por subir';
    pintarEstadoSync();
}

function contarPendientes() {
    return leerCola().then(function (c) {
        pendientes = c.length;
        pintarPendientes();
        return pendientes;
    });
}

// Cerrar la caja o salir con ventas sin subir daría un corte incompleto: se
// avisa ANTES de salir de la pantalla de venta -- registrado primero (antes
// que el resto de los listeners de estos mismos botones: aparcar el carrito,
// guardar Reposición, cerrar el escáner) y con stopImmediatePropagation()
// para que de verdad corte la navegación, no solo avisar mientras otro
// listener igual la deja pasar. (Arreglado 2026-12-20: esto antes apuntaba a
// la clase "pos-btn-top", que ya no existe en ningún enlace real -- los
// botones son #btnIrCaja/#btnSalir -- así que nunca se disparaba. Ver
// web/CLAUDE.md "Ventas pendientes de sincronización".)
['btnIrCaja', 'btnSalir'].forEach(function (id) {
    var a = $(id);
    if (!a) return;
    a.addEventListener('click', function (e) {
        if (pendientes > 0) {
            e.preventDefault();
            e.stopImmediatePropagation();
            toast('Tienes ' + pendientes + ' venta(s) sin subir. Espera a que haya internet ' +
                  'antes de cerrar la caja, o el corte quedará incompleto.', true);
        }
    });
});

/**
 * Vacía la cola. Cada venta se manda con su uuid; si el servidor responde que
 * ya la tenía ("duplicada"), igual se saca de la cola: ya está registrada.
 * Si falla por falta de internet, se deja para el próximo intento.
 */
function sincronizarCola() {
    if (sincronizando || !navigator.onLine) return Promise.resolve(0);
    sincronizando = true;
    pintarEstadoSync();
    var subidas = 0;
    var paraRevision = 0;
    return leerCola().then(function (cola) {
        // De a una y en orden, para que los folios salgan en el orden real.
        return cola.reduce(function (cadena, v) {
            return cadena.then(function () {
                return api('cobrar', v.payload).then(function (j) {
                    // El servidor guardó la venta pero no pudo confirmar que
                    // de verdad era de esta sesión/caja/instalación (ver
                    // web/CLAUDE.md "Atribución de ventas offline") -- no se
                    // perdió nada (un administrador la revisa), pero NO es
                    // una venta subida normal: se avisa aparte, distinto del
                    // toast de éxito de abajo.
                    if (j && j.revision) paraRevision++;
                    else subidas++;
                    return borrarDeCola(v.uuid);
                }).catch(function (e) {
                    // Un error de datos (no de red) no se puede reintentar
                    // eternamente: se saca de la cola y se avisa.
                    if (navigator.onLine && /pago|total|producto|medio|cliente/i.test(e.message)) {
                        toast('Una venta guardada no se pudo subir: ' + e.message, true);
                        return borrarDeCola(v.uuid);
                    }
                    throw e;   // corta la cadena: se reintenta después
                });
            });
        }, Promise.resolve());
    }).catch(function () { /* se reintenta al próximo evento */ })
      .then(function () {
        sincronizando = false;
        return contarPendientes().then(function () {
            if (subidas > 0) {
                toast(subidas === 1 ? 'Se subió 1 venta pendiente.'
                                    : 'Se subieron ' + subidas + ' ventas pendientes.');
                cargarVentas();
            }
            if (paraRevision > 0) {
                toast((paraRevision === 1
                    ? 'Una venta pendiente no se pudo atribuir automáticamente'
                    : paraRevision + ' ventas pendientes no se pudieron atribuir automáticamente')
                    + ' y quedaron guardadas para revisión administrativa.', true);
            }
            return subidas;
        });
    });
}

$('posPendientes').addEventListener('click', function () {
    if (!navigator.onLine) { toast('Sin internet todavía. Se subirán solas al volver.', true); return; }
    toast('Subiendo las ventas pendientes...');
    sincronizarCola();
});

// ---------- Promociones (espejo del calculo del servidor) ----------
function precioConPromo(p, cant, precio) {
    var n = Number(p.cantidad || 0), v = Number(p.valor);
    if (p.tipo === 'pack') {
        if (n <= 0) return cant * precio;
        var g = Math.floor(cant / n);
        return (g * v) + ((cant - g * n) * precio);
    }
    if (p.tipo === 'nxm') {
        if (n <= 0 || v <= 0 || v >= n) return cant * precio;
        var gr = Math.floor(cant / n);
        return ((gr * v) + (cant - gr * n)) * precio;
    }
    if (p.tipo === 'precio')     return cant * v;
    if (p.tipo === 'porcentaje') return cant * precio * (1 - v / 100);
    return cant * precio;
}

// Devuelve {promo, total, descuento} para una línea. Gana la que más le
// conviene al cliente; las de producto mandan sobre las de departamento.
function promoDeLinea(l) {
    var normal = Math.round(l.cantidad * l.precio_unitario * 100) / 100;
    var cands = [];
    if (l.producto_id && promos.producto && promos.producto[l.producto_id]) {
        cands = promos.producto[l.producto_id];
    } else if (l.departamento && promos.departamento && promos.departamento[l.departamento]) {
        cands = promos.departamento[l.departamento];
    }
    var mejor = null, mejorTotal = normal;
    cands.forEach(function (p) {
        var t = Math.round(precioConPromo(p, l.cantidad, l.precio_unitario) * 100) / 100;
        if (t < mejorTotal - 0.001) { mejorTotal = t; mejor = p; }
    });
    return { promo: mejor, total: mejorTotal, descuento: Math.round((normal - mejorTotal) * 100) / 100 };
}

// Etiqueta corta de la promo, igual que en el servidor.
function textoPromo(p) {
    var n = String(Number(p.cantidad || 0));
    if (p.tipo === 'pack')       return n + ' x ' + clp(p.valor);
    if (p.tipo === 'nxm')        return 'Lleve ' + n + ' pague ' + Number(p.valor);
    if (p.tipo === 'precio')     return 'Oferta ' + clp(p.valor);
    if (p.tipo === 'porcentaje') return Number(p.valor) + '% dcto.';
    return p.nombre;
}

// ---------- Carrito ----------
function totalCarrito() {
    return carrito.reduce(function (s, l) { return s + promoDeLinea(l).total; }, 0);
}

function pintarCarrito() {
    var tb = $('cuerpoCarrito');
    tb.innerHTML = '';
    carrito.forEach(function (l, i) {
        var tr = document.createElement('tr');
        if (i === sel) tr.className = 'sel';
        tr.tabIndex = 0;
        // En Caja Express celular vertical, tocar la fila abre además el
        // modal de "Modificar cantidad" (ver abrirModalCantidad() más abajo)
        // -- en cualquier otro caso (escritorio, Caja Principal/Secundaria)
        // el toque solo selecciona la fila, exactamente igual que siempre.
        tr.addEventListener('click', function () {
            sel = i;
            pintarCarrito();
            if (esExpressMovilVertical()) abrirModalCantidad(i);
        });
        var ap = promoDeLinea(l);
        [[l.codigo || '—', 'c-cod'], [l.nombre, 'c-desc'], [clp(l.precio_unitario), 'c-num'],
         [(l.cantidad % 1 === 0 ? l.cantidad : l.cantidad.toFixed(3)), 'c-num'],
         [clp(ap.total), 'c-num c-imp']].forEach(function (par) {
            var td = document.createElement('td');
            td.className = par[1];
            td.textContent = par[0];
            // Si hay promo, se avisa bajo el nombre y se tacha el precio de lista.
            if (par[1] === 'c-desc' && ap.promo) {
                var b = document.createElement('span');
                b.className = 'linea-promo';
                b.textContent = textoPromo(ap.promo) + ' · ahorra ' + clp(ap.descuento);
                td.appendChild(b);
            }
            if (par[1] === 'c-num c-imp' && ap.promo) {
                var v = document.createElement('span');
                v.className = 'imp-antes';
                v.textContent = clp(l.cantidad * l.precio_unitario);
                td.insertBefore(v, td.firstChild);
            }
            tr.appendChild(td);
        });
        var tdx = document.createElement('td');
        tdx.className = 'c-x';
        var bx = document.createElement('button');
        bx.type = 'button'; bx.className = 'pos-x'; bx.innerHTML = ICONO_BASURERO;
        bx.title = 'Quitar'; bx.setAttribute('aria-label', 'Quitar');
        bx.addEventListener('click', function (e) { e.stopPropagation(); quitar(i); });
        tdx.appendChild(bx); tr.appendChild(tdx);
        tb.appendChild(tr);
    });
    $('carritoVacio').hidden = carrito.length > 0;
    $('totalVenta').textContent = clp(totalCarrito());
    var n = carrito.reduce(function (s, l) { return s + l.cantidad; }, 0);
    $('nItemsN').textContent = (n % 1 === 0 ? n : n.toFixed(3));
    $('nItems').textContent = (n === 1 ? 'Producto' : 'Productos');
    pintarTabs();
    guardarCarrito();     // que sobreviva a un cierre o corte de luz
}

// ---------- Pestañas de tickets (el activo + los que están en espera) ----------
function pintarTabs() {
    var c = $('posTabs');
    c.classList.toggle('bloqueadas', cambiandoTicket);
    c.innerHTML = '';

    // Una sola lista ordenada por posición fija: cambiar de pestaña activa
    // nunca reordena, solo cambia cuál lleva el estilo "activa" -- igual que
    // las pestañas de un navegador. La posición 0 es siempre el ticket en
    // blanco (activo, o conservado inactivo en "blanco" si se retomó otro).
    var todas = espera.map(function (t) { return { pendiente: true, t: t, orden: t.orden }; });
    todas.push({ pendiente: false, orden: ticketOrden });
    if (ticketOrden !== 0 && blanco !== null) {
        todas.push({ pendiente: true, vacio: true, numero: blanco.numero, orden: 0 });
    }
    todas.sort(function (a, b) { return a.orden - b.orden; });

    todas.forEach(function (x) {
        var tab = document.createElement('div');
        if (!x.pendiente) {
            tab.className = 'pos-tab activa';
            tab.innerHTML = '<span class="pt-nom"></span><span class="pt-tot"></span>';
            tab.querySelector('.pt-nom').textContent = ticketEtiqueta || ('Ticket ' + ticketNum);
            tab.querySelector('.pt-tot').textContent = carrito.length ? clp(totalCarrito()) : 'vacío';
        } else if (x.vacio) {
            // El ticket en blanco de la posición 0 cuando no es el activo:
            // sigue visible para volver a él, pero no tiene nada que
            // descartar (no existe como registro en el servidor).
            tab.className = 'pos-tab';
            tab.title = 'Clic para volver a este ticket';
            tab.innerHTML = '<span class="pt-nom"></span><span class="pt-tot"></span>';
            tab.querySelector('.pt-nom').textContent = 'Ticket ' + x.numero;
            tab.querySelector('.pt-tot').textContent = 'vacío';
            tab.addEventListener('click', function () { activarBlanco(); });
        } else {
            var t = x.t;
            tab.className = 'pos-tab';
            tab.title = 'Clic para retomar esta venta';
            tab.innerHTML = '<span class="pt-nom"></span><span class="pt-tot"></span>' +
                            '<button type="button" class="pt-x" title="Descartar">×</button>';
            tab.querySelector('.pt-nom').textContent = t.etiqueta || ('Ticket ' + t.numero);
            tab.querySelector('.pt-tot').textContent = clp(t.total_estimado);
            tab.addEventListener('click', function () { retomar(t); });
            tab.querySelector('.pt-x').addEventListener('click', function (e) {
                e.stopPropagation();
                abrirDescartar(t);
            });
        }
        c.appendChild(tab);
    });
}

/**
 * Deja el ticket activo listo para "el siguiente", después de terminarlo
 * (se cobró o se dejó pendiente): si ya había un ticket en blanco guardado
 * aparte (porque se había estado viendo un pendiente retomado) lo reactiva
 * tal cual estaba; si no, nace uno nuevo.
 */
function volverAlBlanco() {
    if (ticketOrden === 0) {
        ticketNum++;
    } else if (blanco !== null) {
        ticketNum = blanco.numero;
    }
    blanco = null;
    ticketEtiqueta = '';
    ticketOrden = 0;
}

/** Clic en la pestaña del ticket en blanco cuando no es la activa: vuelve a él. */
function activarBlanco() {
    if (cambiandoTicket || ticketOrden === 0) return;
    cambiandoTicket = true;
    pintarTabs();

    var habiaCarrito = carrito.length > 0;
    // El que estaba activo ya tenía su propio lugar (no es el blanco): lo
    // conserva al aparcarlo, igual que al cambiar entre dos pendientes.
    var resguardo = habiaCarrito
        ? api('espera_guardar', { items: carrito, etiqueta: ticketEtiqueta, orden: ticketOrden, uuid: uuid4() })
            .then(function (j) { espera = j.espera; })
        : Promise.resolve();

    resguardo.then(function () {
        carrito = []; sel = -1;
        ticketNum = blanco.numero;
        ticketEtiqueta = '';
        ticketOrden = 0;
        blanco = null;
        pintarEstado('Listo para vender.', 'info');
    }).catch(function (e) {
        toast('No se pudo guardar tu venta antes de cambiar de ticket: ' + e.message, true);
        pintarEstado('No se pudo guardar el ticket anterior.', 'error');
    }).then(function () {
        cambiandoTicket = false;
        pintarCarrito();
    });
}

/**
 * Cambia de pestaña al estilo de un navegador: si hay algo en el carrito
 * activo, primero lo aparca solo (mismo mecanismo de "F6 Pendiente", con un
 * uuid propio para que un reintento por corte de conexión nunca lo deje
 * duplicado — ver guardar_espera() en lib/pos.php) y RECIÉN AHÍ, confirmado
 * ese guardado, trae el ticket elegido. Si el paso de guardar falla, no se
 * toca nada: el carrito sigue intacto en pantalla y se avisa el error.
 */
function retomar(t) {
    if (cambiandoTicket || !t) return;
    cambiandoTicket = true;
    pintarTabs();

    var eraElBlanco = (ticketOrden === 0);
    var numAnterior = ticketNum;
    var habiaCarrito = carrito.length > 0;
    // El ticket en blanco (posición 0) que tiene productos se "gradúa" a un
    // pendiente de verdad: se acumula al final (a la derecha) -- la
    // posición 0 es solo para el ticket nuevo sin nombre. Uno que ya estaba
    // en otra posición (un pendiente que se había retomado) conserva su lugar.
    var ordenParking = eraElBlanco ? null : ticketOrden;
    var resguardo = habiaCarrito
        ? api('espera_guardar', { items: carrito, etiqueta: ticketEtiqueta, orden: ordenParking, uuid: uuid4() })
            .then(function (j) { espera = j.espera; })
        : Promise.resolve();

    resguardo.then(function () {
        return api('espera_tomar', { id: t.id }).then(function (j) {
            carrito = j.ticket.items || [];
            sel = carrito.length - 1;
            // El ticket en blanco sigue disponible para volver a él: si el
            // que estaba activo era ese blanco, acá nace el que lo
            // reemplaza (o se conserva igual si no tenía productos); si el
            // activo era otro pendiente, el blanco que ya existía no cambia.
            if (eraElBlanco) {
                blanco = { numero: habiaCarrito ? numAnterior + 1 : numAnterior };
            }
            ticketNum = j.ticket.numero;
            ticketEtiqueta = j.ticket.etiqueta || '';
            ticketOrden = j.ticket.orden;    // conserva el lugar que ya tenía esa pestaña
            espera = j.espera;
            toast('Ticket retomado.');
            pintarEstado('Ticket retomado.', 'info');
        }).catch(function (e) {
            // Lo que falló fue abrir ESTE ticket (el anterior, si había, ya
            // quedó a salvo arriba, en su propio lugar). Se refresca la lista
            // real desde el servidor y se vuelve al ticket en blanco, en vez
            // de quedar en un estado a medias.
            carrito = []; sel = -1;
            if (eraElBlanco) {
                ticketNum = habiaCarrito ? numAnterior + 1 : numAnterior;
            } else if (blanco !== null) {
                ticketNum = blanco.numero;
            }
            ticketEtiqueta = '';
            ticketOrden = 0;
            blanco = null;
            toast('No se pudo abrir ese ticket' +
                  (habiaCarrito ? ' (tu venta anterior sí quedó guardada)' : '') +
                  ': ' + e.message, true);
            pintarEstado('No se pudo abrir ese ticket.', 'error');
            return api('espera_listar').then(function (j2) { espera = j2.espera; });
        });
    }).catch(function (e) {
        // Falló el propio guardado: no se cambia nada, el carrito sigue como estaba.
        toast('No se pudo guardar tu venta antes de cambiar de ticket: ' + e.message, true);
        pintarEstado('No se pudo guardar el ticket anterior.', 'error');
    }).then(function () {
        cambiandoTicket = false;
        pintarCarrito();
    });
}

// ---------- Descartar un ticket en espera (modal propio, no confirm() nativo) ----------
var ticketADescartar = null;
function abrirDescartar(t) {
    ticketADescartar = t;
    $('descartarQue').textContent = '"' + (t.etiqueta || ('Ticket ' + t.numero)) + '" · ' + clp(t.total_estimado);
    abrirModal('modalDescartarTicket');
}
$('btnDescartarOk').addEventListener('click', function () {
    var t = ticketADescartar;
    if (!t) return;
    api('espera_descartar', { id: t.id }).then(function (j) {
        espera = j.espera;
        cerrarModal();
        pintarCarrito();
        toast('Ticket descartado.');
        pintarEstado('Ticket descartado.', 'warn');
    }).catch(function (e) {
        toast(e.message, true);
        pintarEstado('No se pudo descartar el ticket.', 'error');
    });
});

// ---------- Ir a Caja: aparca el carrito activo antes de salir del POS ----------
// Sin esto, un carrito a medio llenar que nunca pasó por F6 no queda
// registrado en ningún lado y el cierre de caja no tiene forma de detectarlo
// (el bloqueo de "ventas en espera sin terminar" en lib/pos.php solo conoce
// lo que está guardado en la base de datos). Aparcándolo primero, ese mismo
// bloqueo ya existente también cubre este caso, sin lógica nueva en el cierre.
$('btnIrCaja').addEventListener('click', function (e) {
    if (cambiandoTicket) { e.preventDefault(); return; }
    if (!carrito.length) return;   // nada que resguardar: navega normal
    e.preventDefault();
    cambiandoTicket = true;
    var ordenParking = (ticketOrden === 0) ? null : ticketOrden;
    api('espera_guardar', { items: carrito, etiqueta: ticketEtiqueta, orden: ordenParking, uuid: uuid4() })
        .then(function () {
            // Limpia el carrito (y su respaldo en IndexedDB) ANTES de salir:
            // si no, al volver a pos.php restaurarCarrito() repone esta misma
            // venta como si fuera nueva, duplicándola junto al ticket recién
            // aparcado.
            volverAlBlanco();
            carrito = []; sel = -1;
            pintarCarrito();
            window.location.href = 'caja.php';
        })
        .catch(function (err) {
            cambiandoTicket = false;
            toast('No se pudo guardar tu venta antes de ir a Caja: ' + err.message, true);
        });
});

function agregarLinea(p) {
    // Si ya está el mismo producto con el mismo precio, suma la cantidad.
    var iguales = carrito.findIndex(function (l) {
        return l.producto_id && p.producto_id && l.producto_id === p.producto_id
            && l.precio_unitario === p.precio_unitario;
    });
    if (iguales >= 0) {
        carrito[iguales].cantidad += (p.cantidad || 1);
        sel = iguales;
        pintarEstado('Cantidad actualizada: ' + p.nombre + ' ×' + carrito[iguales].cantidad + '.', 'ok');
    } else {
        carrito.push({
            producto_id: p.producto_id || null,
            codigo: p.codigo || null,
            nombre: p.nombre,
            departamento: p.departamento || null,
            cantidad: p.cantidad || 1,
            precio_unitario: p.precio_unitario,
            descuento: 0,
            costo_unitario: (p.costo_unitario == null ? null : p.costo_unitario),
            afecto_iva: p.afecto_iva == null ? 1 : p.afecto_iva
        });
        sel = carrito.length - 1;
        pintarEstado('Agregado: ' + p.nombre + '.', 'ok');
    }
    pintarCarrito();
    mostrarFilaSel();     // que la fila recién agregada / sumada quede a la vista
}

// Desplaza SOLO la tabla (.pos-main) hasta que la fila seleccionada se vea
// completa. La cabecera es sticky y tapa el borde superior del área, así que
// se descuenta su alto. Si la fila ya se ve, no se mueve nada; el desplazamiento
// manual de la vendedora sigue funcionando igual.
// `suave` = animar el movimiento (se usa con las flechas del teclado). La
// animación es propia (no scroll-behavior:smooth) porque la tabla se vuelve a
// pintar en cada flecha y eso cancela el desplazamiento suave nativo.
var scrollDestino = null, scrollAnim = 0;
function pararScrollSuave() {
    scrollDestino = null;
    if (scrollAnim) { cancelAnimationFrame(scrollAnim); scrollAnim = 0; }
}
function mostrarFilaSel(suave) {
    var cont = document.querySelector('.pos-main');
    var tr = $('cuerpoCarrito').children[sel];
    if (!cont || !tr) return;
    var cab = $('tablaCarrito').tHead ? $('tablaCarrito').tHead.offsetHeight : 0;
    var c = cont.getBoundingClientRect(), r = tr.getBoundingClientRect();
    // Posición de la fila dentro del contenido (independiente del scroll actual)
    var filaTop = r.top - c.top + cont.scrollTop, filaAlto = r.height;
    // Punto de partida: hacia dónde ya iba la animación, si hay una en curso
    var base = (suave && scrollDestino !== null) ? scrollDestino : cont.scrollTop;
    var destino = base;
    if (filaTop - cab < base) destino = filaTop - cab;
    else if (filaTop + filaAlto > base + cont.clientHeight - 6) destino = filaTop + filaAlto - cont.clientHeight + 6;
    if (destino === base) return;
    destino = Math.max(0, Math.min(destino, cont.scrollHeight - cont.clientHeight));
    if (!suave || document.hidden) { pararScrollSuave(); cont.scrollTop = destino; return; }
    scrollDestino = destino;
    if (scrollAnim) return;               // el bucle ya corre y toma el nuevo destino
    var t0 = performance.now();
    (function paso(t) {
        var dt = Math.max(1, Math.min(50, t - t0)); t0 = t;   // el 1er cuadro puede traer t < t0
        var falta = scrollDestino - cont.scrollTop;
        if (Math.abs(falta) <= 1) { cont.scrollTop = scrollDestino; pararScrollSuave(); return; }
        var avance = falta * (1 - Math.exp(-dt / 40));
        // El navegador redondea scrollTop a píxeles: mínimo 1px por cuadro para no quedarse a medias
        if (Math.abs(avance) < 1) avance = falta > 0 ? 1 : -1;
        cont.scrollTop += avance;
        scrollAnim = requestAnimationFrame(paso);
    })(t0);
}
// Si la vendedora usa la rueda o toca la tabla, manda ella: se corta la animación.
(function () {
    var cont = document.querySelector('.pos-main');
    if (!cont) return;
    ['wheel', 'touchstart', 'mousedown'].forEach(function (ev) {
        cont.addEventListener(ev, pararScrollSuave, { passive: true });
    });
})();

function quitar(i) {
    var nombre = carrito[i] ? carrito[i].nombre : '';
    carrito.splice(i, 1);
    if (sel >= carrito.length) sel = carrito.length - 1;
    pintarCarrito();
    pintarEstado('Eliminado: ' + nombre + '.', 'ok');
}

// Teclas + y −: suma o resta `delta` a la cantidad de la línea seleccionada.
// Mismo tratamiento que agregarLinea() al sumar un producto repetido (se cambia
// l.cantidad y se repinta; subtotal, total, contador y promos salen de
// pintarCarrito). Nunca baja de 1: no quita la línea (para eso están Supr y la ×).
function cambiarCantidad(delta) {
    var l = carrito[sel];
    if (!l) return;
    var nueva = Math.round((l.cantidad + delta) * 1000) / 1000;   // sin arrastre de decimales
    if (nueva < 1) {
        toast('La cantidad mínima es 1. Para quitar el producto usa Supr.', true);
        pintarEstado('Cantidad mínima alcanzada.', 'warn');
        return;
    }
    l.cantidad = nueva;
    pintarCarrito();          // la fila sigue seleccionada: `sel` no cambia
    mostrarFilaSel();
    pintarEstado('Cantidad actualizada: ' + l.nombre + ' ×' + nueva + '.', 'ok');
}

function vaciar() { carrito = []; sel = -1; pintarCarrito(); }

// ---------- Modificar cantidad por ventana emergente (Caja Express celular
// vertical): toque en una fila del carrito -- ver pintarCarrito() más arriba.
// Opera sobre un borrador (`cantidadModalValor`) que NO toca `carrito` hasta
// Confirmar -- así Cancelar deja la cantidad original intacta sin tener que
// revertir nada. El cálculo del subtotal en vivo reusa promoDeLinea() tal
// cual (mismo motor de precios/promociones que ya usa toda la pantalla, sin
// duplicar nada); Confirmar aplica el valor final y reusa pintarCarrito()
// para recalcular carrito/total/promos -- la misma función de siempre. ----
var cantidadModalIdx = -1;      // índice en `carrito` que se está editando (-1 = ninguno)
var cantidadModalValor = 0;     // cantidad en edición, todavía sin confirmar
var scanPausado = false;        // true mientras este modal está abierto (ver posScanTick)

// "2.5" o "2,5" -> 2.5 (a diferencia de num(), acá el punto SIEMPRE es
// decimal -- una cantidad nunca lleva separador de miles). null si no es un
// número válido o es <= 0 (nunca cantidades negativas ni en cero).
function numCantidad(txt) {
    var v = parseFloat(String(txt == null ? '' : txt).trim().replace(',', '.'));
    return (isNaN(v) || v <= 0) ? null : v;
}

function cantidadModalPintar() {
    var l = carrito[cantidadModalIdx];
    if (!l) return;
    $('mcCantidad').value = (cantidadModalValor % 1 === 0 ? cantidadModalValor : cantidadModalValor.toFixed(3));
    var ap = promoDeLinea({ producto_id: l.producto_id, departamento: l.departamento,
        precio_unitario: l.precio_unitario, cantidad: cantidadModalValor });
    $('mcSubtotal').textContent = clp(ap.total);
}

function abrirModalCantidad(i) {
    var l = carrito[i];
    if (!l) return;
    cantidadModalIdx = i;
    cantidadModalValor = l.cantidad;
    $('mcNombre').textContent = l.nombre;
    $('mcPrecio').textContent = clp(l.precio_unitario) + ' c/u';
    $('mcErr').hidden = true;
    cantidadModalPintar();
    // Si la cámara está activa, se pausa el reconocimiento mientras el modal
    // esté abierto (se reanuda en cerrarModal()) -- evita que se confirme una
    // lectura y se agregue un producto mientras la vendedora está corrigiendo
    // la cantidad de otro.
    if (sc.activo) scanPausado = true;
    abrirModal('modalCantidad');   // sin "foco": el teclado no se abre solo
}

function cantidadModalPaso(delta) {
    var nuevo = Math.round((cantidadModalValor + delta) * 1000) / 1000;
    if (nuevo <= 0) return;         // nunca negativo ni cero
    cantidadModalValor = nuevo;
    cantidadModalPintar();
}
$('mcMenos').addEventListener('click', function () { cantidadModalPaso(-1); });
$('mcMas').addEventListener('click', function () { cantidadModalPaso(1); });
// Tocar el número lo selecciona completo, listo para reemplazarlo de un tirón.
$('mcCantidad').addEventListener('focus', function () { $('mcCantidad').select(); });
$('mcCantidad').addEventListener('input', function () {
    var v = numCantidad($('mcCantidad').value);
    if (v !== null) { cantidadModalValor = v; $('mcErr').hidden = true; }
    var l = carrito[cantidadModalIdx];
    if (l) {
        var ap = promoDeLinea({ producto_id: l.producto_id, departamento: l.departamento,
            precio_unitario: l.precio_unitario, cantidad: (v !== null ? v : cantidadModalValor) });
        $('mcSubtotal').textContent = clp(ap.total);
    }
});

$('btnCantidadOk').addEventListener('click', function () {
    var l = carrito[cantidadModalIdx];
    if (!l) return cerrarModal();
    var v = numCantidad($('mcCantidad').value);
    if (v === null) {
        $('mcErr').textContent = 'Ingresa una cantidad válida, mayor a 0.';
        $('mcErr').hidden = false;
        return;
    }
    l.cantidad = Math.round(v * 1000) / 1000;
    sel = cantidadModalIdx;
    pintarCarrito();                // recalcula promos/subtotal/total con la lógica existente
    mostrarFilaSel();
    pintarEstado('Cantidad actualizada: ' + l.nombre + ' ×' + l.cantidad + '.', 'ok');
    cerrarModal();
});

// ---------- Comunicación con el servidor ----------
// `opciones.señal` (AbortSignal, opcional): lo usa el escáner de cámara para
// cancelar de verdad una búsqueda en curso si se cierra la cámara o se
// presiona Cobrar antes de que el servidor responda (ver más abajo) -- nadie
// más lo pasa hoy, así que no cambia nada del comportamiento existente.
function api(accion, datos, metodo, opciones) {
    // OJO: `accion` puede traer parametros ya codificados (ej. "buscar&q=..."),
    // asi que NO se vuelve a codificar entera: eso convertiria el & y el = en
    // texto y el servidor no reconoceria la accion.
    var url = 'pos_api.php?accion=' + accion;
    var op = { method: metodo || 'POST', headers: { 'Content-Type': 'application/json' } };
    if (opciones && opciones.señal) op.signal = opciones.señal;
    if (op.method === 'POST') {
        // _token: CSRF (corte 2b). El endpoint viejo lo ignoraba sin problema;
        // el nuevo lo exige en toda escritura (H3 de la auditoria).
        var cuerpo = datos || {};
        cuerpo._token = CSRF_TOKEN;
        op.body = JSON.stringify(cuerpo);
    }
    return fetch(url, op).then(function (r) {
        // Corrige el desfase de reloj contra el servidor con CADA respuesta
        // real de red (ver "Temas visuales" arriba): nunca con un valor
        // embebido en el HTML, que podría venir de una página servida sin
        // conexión desde la caché del Service Worker.
        var fechaServidor = r.headers.get('Date');
        if (fechaServidor) desfaseReloj = new Date(fechaServidor).getTime() - Date.now();
        return r.json().catch(function () { return { error: 'Respuesta inesperada del servidor.' }; })
            .then(function (j) {
                if (!r.ok || j.error) throw new Error(j.error || ('Error ' + r.status));
                return j;
            });
    });
}

// ---------- Escanear / agregar por código ----------
// Devuelve una Promise con el resultado REAL de la operación:
// { ok:true, producto } si quedó agregado al carrito, o
// { ok:false, motivo:'vacio'|'no_encontrado'|'ambiguo'|'error' } si no.
// Nada de los efectos existentes cambió (mismos toast/pintarEstado/
// agregarLinea/abrirBuscar, mismo orden) -- es la misma función de
// siempre, solo que ahora además avisa qué pasó. Los dos usos de toda la
// vida (clic en "Agregar producto" y Enter en el campo) no leen ese
// resultado, así que no notan ninguna diferencia. `opciones.señal`
// (opcional) lo usa el escáner de cámara para poder cancelar la consulta
// al servidor si cierra la cámara o se presiona Cobrar antes de que
// responda (ver más abajo, "Escáner de código de barras").
function agregarPorCodigo(opciones) {
    var q = $('codigo').value.trim();
    if (!q) return Promise.resolve({ ok: false, motivo: 'vacio' });
    // "3*1200" o "2x1200" = cantidad por precio, sin producto del catálogo.
    var m = q.match(/^(\d+(?:[.,]\d+)?)\s*[*xX]\s*(\d+(?:[.,]\d+)?)$/);
    if (m) {
        var c = parseFloat(m[1].replace(',', '.')), pr = num(m[2]);
        if (c > 0 && pr !== null) {
            var lineaVarios = { nombre: 'Varios', precio_unitario: pr, cantidad: c };
            agregarLinea(lineaVarios);
            $('codigo').value = '';
            return Promise.resolve({ ok: true, producto: lineaVarios });
        }
    }
    // Primero la copia local: es instantánea y funciona sin internet.
    var local = buscarLocal(q);
    if (local.length === 1 && String(local[0].codigo) === q) {
        agregarLinea(local[0]);
        $('codigo').value = '';
        return Promise.resolve({ ok: true, producto: local[0] });
    }
    if (!navigator.onLine) {
        // Sin internet solo existe lo local.
        if (!local.length) {
            toast('No está en la lista guardada. Usa Ctrl+P para cobrarlo a mano.', true);
            pintarEstado('Producto no encontrado.', 'warn');
            $('codigo').select();
            return Promise.resolve({ ok: false, motivo: 'no_encontrado' });
        } else {
            $('codigo').value = '';
            abrirBuscar(q);
            return Promise.resolve({ ok: false, motivo: 'ambiguo' });
        }
    }
    return api('buscar&q=' + encodeURIComponent(q), null, 'GET', opciones).then(function (j) {
        if (!j.resultados.length) {
            toast('No se encontró "' + q + '". Usa F10 para buscar o Ctrl+P.', true);
            pintarEstado('Producto no encontrado.', 'warn');
            $('codigo').select();
            return { ok: false, motivo: 'no_encontrado' };
        }
        if (j.exacto) {
            agregarLinea(j.resultados[0]);
            $('codigo').value = '';
            return { ok: true, producto: j.resultados[0] };
        } else {
            $('codigo').value = '';
            abrirBuscar(q);
            return { ok: false, motivo: 'ambiguo' };
        }
    }).catch(function (e) {
        if (e && e.name === 'AbortError') return { ok: false, motivo: 'cancelado' };
        toast(e.message, true);
        return { ok: false, motivo: 'error', error: e };
    });
}

// ---------- Modales ----------
var modalActivo = null;
function abrirModal(id, foco) {
    cerrarModal();
    modalActivo = id;
    $('modalFondo').hidden = false;
    $(id).hidden = false;
    if (foco) setTimeout(function () { var f = $(foco); if (f) { f.focus(); f.select && f.select(); } }, 30);
}
function cerrarModal() {
    if (!modalActivo) return;
    // Temas: cerrar sin guardar (Esc, clic en el fondo, [data-cerrar] o el
    // propio botón Cancelar, que también pasa por acá) revierte la vista
    // previa en vivo al tema que había antes de abrir el selector.
    if (modalActivo === 'modalTemas' && !temaGuardadoEnModal) {
        aplicarTema(temaAlAbrirSelector);
    }
    // Reposición: el iframe sigue vivo oculto (ver abrirReposicion()), así
    // que esto no necesita esperar -- es solo una garantía extra de que
    // cualquier cambio a medio escribir se mande a guardar ya mismo, en vez
    // de depender únicamente del debounce que ya corre adentro del iframe.
    if (modalActivo === 'modalReposicion') repoFlush();
    // Modificar cantidad: no toca `carrito` acá -- si se confirmó, ya se
    // aplicó antes de llamar a cerrarModal() (ver btnCantidadOk más arriba);
    // si se cancela, el borrador simplemente se descarta. Reanuda el
    // reconocimiento de la cámara si se había pausado al abrir el modal.
    if (modalActivo === 'modalCantidad') { cantidadModalIdx = -1; scanPausado = false; }
    $(modalActivo).hidden = true;
    $('modalFondo').hidden = true;
    modalActivo = null;
    focoCodigoSinTeclado();
}
Array.prototype.forEach.call(document.querySelectorAll('[data-cerrar]'), function (b) {
    b.addEventListener('click', cerrarModal);
});
$('modalFondo').addEventListener('click', cerrarModal);

// ---------- Temas visuales ----------
// Textos del campo de código: Alta visibilidad los usa más cortos (pistola
// lectora, no tipeo manual) — ver CLAUDE.md. El servidor ya precarga el
// texto correcto en el primer render (vía $temaPos); esto solo los
// mantiene en sincro cuando el tema cambia en vivo (vista previa del
// selector) o se restaura un tema guardado localmente sin conexión.
var POS_COD_TEXTOS = {
    alta_visibilidad: { lbl: 'Código producto:', placeholder: 'Escanea o ingresa el código', btn: 'Enter · Agregar' },
    normal: { lbl: 'Código del producto:', placeholder: 'Escanea o escribe el código y presiona Enter', btn: 'Enter · Agregar producto' }
};

// Aplica un tema a la pantalla (vista previa en vivo o definitiva): nunca
// recarga la página ni toca el DOM del carrito/ticket, es solo un atributo.
function aplicarTema(id) {
    document.body.setAttribute('data-tema', id);
    var t = POS_COD_TEXTOS[id === 'alta_visibilidad' ? 'alta_visibilidad' : 'normal'];
    $('posCodLblTxt').textContent = t.lbl;
    // Caja Express en celular: campo de código y botón "Agregar producto" con
    // su propio texto corto (ver web/CLAUDE.md) -- $('btnAgregarTxt') guarda
    // solo la parte de texto, sin tocar el ícono ni el atajo "Enter ·" que
    // viven en sus propios <span> (ver app/views/pos/index.php).
    $('codigo').placeholder = ES_EXPRESS ? 'Escanea o escribe el código' : t.placeholder;
    $('btnAgregarTxt').textContent = id === 'alta_visibilidad' ? 'Agregar' : 'Agregar producto';
}

function pintarSelectorTemas() {
    Array.prototype.forEach.call(document.querySelectorAll('#temaGrid .tema-card'), function (b, idx) {
        var elegida = b.dataset.tema === temaElegido;
        b.classList.toggle('elegida', elegida);
        b.setAttribute('aria-checked', elegida ? 'true' : 'false');
        b.tabIndex = idx === temaFocoIdx ? 0 : -1;
    });
}

function elegirTemaEnSelector(id, idx) {
    temaElegido = id;
    temaFocoIdx = idx;
    temaGuardadoEnModal = false;
    aplicarTema(id);   // vista previa en vivo
    pintarSelectorTemas();
}

function abrirSelectorTemas() {
    temaAlAbrirSelector = temaActual;
    temaElegido = temaActual;
    temaGuardadoEnModal = true;    // nada que revertir mientras no se toque una tarjeta
    temaFocoIdx = Math.max(0, TEMAS_VALIDOS.indexOf(temaActual));
    pintarSelectorTemas();
    abrirModal('modalTemas', null);
    setTimeout(function () {
        var cards = document.querySelectorAll('#temaGrid .tema-card');
        if (cards[temaFocoIdx]) cards[temaFocoIdx].focus();
    }, 30);
}

Array.prototype.forEach.call(document.querySelectorAll('#temaGrid .tema-card'), function (b, idx) {
    b.addEventListener('click', function () { elegirTemaEnSelector(b.dataset.tema, idx); });
});
$('temaGrid').addEventListener('keydown', function (e) {
    var cards = document.querySelectorAll('#temaGrid .tema-card');
    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
        e.preventDefault();
        var i = Math.min(cards.length - 1, temaFocoIdx + 1);
        elegirTemaEnSelector(cards[i].dataset.tema, i);
        cards[i].focus();
    } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
        e.preventDefault();
        var j = Math.max(0, temaFocoIdx - 1);
        elegirTemaEnSelector(cards[j].dataset.tema, j);
        cards[j].focus();
    } else if (e.key === 'Enter' || e.key === ' ') {
        e.preventDefault();
        elegirTemaEnSelector(cards[temaFocoIdx].dataset.tema, temaFocoIdx);
    }
});
$('btnTemas').addEventListener('click', abrirSelectorTemas);
$('btnTemaGuardar').addEventListener('click', function () {
    temaGuardadoEnModal = true;   // ya no hay que revertir al cerrar
    guardarTema(temaElegido);
    cerrarModal();
});

function claveTemaLocal() { return 'tema_usuario_' + USUARIO_ID; }

/**
 * Persiste el tema elegido: se aplicó al toque en la vista previa, acá se
 * guarda un espejo local por usuario (sobrevive sin conexión, ver
 * iniciarTema()) y se avisa al servidor. La marca de tiempo se calcula UNA
 * sola vez acá y se reutiliza íntegra en todos los reintentos de este mismo
 * cambio (ver enviarTema()) — nunca se genera una marca nueva al reintentar.
 */
function guardarTema(tema) {
    temaActual = tema;
    var marca = Date.now() + desfaseReloj;
    guardarMeta(claveTemaLocal(), { tema: tema, marca: marca });
    guardarMeta(claveTemaLocal() + '_pendiente', true);
    enviarTema(tema, marca);
}

/** Manda (o reenvía) un cambio de tema ya decidido, con su marca de tiempo. */
function enviarTema(tema, marca) {
    var miIntento = ++temaIntentoId;
    sincronizandoTema = true;
    api('tema', { tema: tema, marca: marca }).then(function (j) {
        sincronizandoTema = false;
        if (miIntento !== temaIntentoId) return;   // ya hay un cambio más nuevo en curso
        if (j.vigente) {
            guardarMeta(claveTemaLocal() + '_pendiente', false);
        } else if (j.actual) {
            // Alguien más (otro dispositivo con la misma cuenta) guardó algo
            // más nuevo mientras este guardado estaba en camino: se adopta
            // ese valor y se deja de insistir con el propio.
            temaActual = j.actual;
            aplicarTema(j.actual);
            guardarMeta(claveTemaLocal(), { tema: j.actual, marca: marca });
            guardarMeta(claveTemaLocal() + '_pendiente', false);
        }
    }).catch(function () {
        sincronizandoTema = false;
        // Sin conexión o error de red: el valor ya quedó aplicado en pantalla
        // y marcado pendiente; lo retoma solo el reintento periódico de abajo.
    });
}

/** Reintenta un cambio de tema que haya quedado pendiente de este usuario. */
function reintentarTemaPendiente() {
    if (sincronizandoTema) return;
    leerMeta(claveTemaLocal() + '_pendiente').then(function (pendiente) {
        if (!pendiente) return;
        return leerMeta(claveTemaLocal()).then(function (v) {
            if (v && v.tema) enviarTema(v.tema, v.marca);
        });
    });
}

// Al cargar: con conexión y sin cambio pendiente, manda el valor del
// servidor (ya en data-tema, fresco en ese caso) — no se toca. Sin conexión
// (la página pudo venir de la caché del Service Worker con un data-tema
// desactualizado) o con un cambio pendiente de este equipo, se aplica el
// último valor local por encima, y de paso se reintenta sincronizarlo si ya
// hay conexión.
function iniciarTema() {
    leerMeta(claveTemaLocal() + '_pendiente').then(function (pendiente) {
        if (!navigator.onLine || pendiente) {
            return leerMeta(claveTemaLocal()).then(function (v) {
                if (v && v.tema) { temaActual = v.tema; aplicarTema(v.tema); }
            });
        }
    }).then(function () {
        if (navigator.onLine) reintentarTemaPendiente();
    }).catch(function () { /* el POS sigue con lo que ya haya en el body */ });
}

// ---------- Reposición de productos (Fase 5: embebida en el POS) ----------
// El iframe se crea sin "src" hasta el primer "Reposición" del menú y, desde
// ahí, se deja VIVO (oculto, nunca se destruye) para que un guardado
// automático en curso dentro de él (ver reposicion.js/reposicion_detalle.js)
// nunca se interrumpa solo por cerrar esta ventana -- el pedido del dueño
// era justamente que cerrar la ventana no pueda perder nada. Cambiar de
// pestaña SÍ cambia el "src" (es otra página), así que antes de hacerlo se
// pide un guardado y se espera su resultado (ver repoFlush()).
var repoFrame = null;
var repoTabActual = 'actual';
var REPO_TABS_URL = {
    actual: 'reposicion.php?embebido=1&tab=actual',
    recibidas: 'reposicion.php?embebido=1&tab=recibidas',
    realizadas: 'reposicion.php?embebido=1&tab=realizadas'
};

/**
 * Pide a la página embebida que guarde cualquier cambio pendiente (debounce
 * de cantidad/observación todavía sin confirmar) y espera su respuesta antes
 * de seguir. Mismo origen siempre (el iframe apunta a este mismo sitio), así
 * que se valida origin + source en el mensaje de vuelta. Nunca deja
 * esperando para siempre: si el iframe no existe, no respondió a tiempo, o
 * nunca llegó a cargar nada, se resuelve igual.
 */
function repoFlush(timeoutMs) {
    if (!repoFrame || !repoFrame.contentWindow || !repoFrame.src) return Promise.resolve({ ok: true });
    return new Promise(function (resolve) {
        var listo = false;
        function listener(e) {
            if (e.origin !== window.location.origin || e.source !== repoFrame.contentWindow) return;
            if (!e.data || e.data.tipo !== 'reposicion-flush-resultado') return;
            listo = true;
            window.removeEventListener('message', listener);
            resolve(e.data);
        }
        window.addEventListener('message', listener);
        repoFrame.contentWindow.postMessage({ tipo: 'reposicion-flush' }, window.location.origin);
        setTimeout(function () {
            if (listo) return;
            window.removeEventListener('message', listener);
            resolve({ ok: false, error: 'No se pudo confirmar el guardado a tiempo.' });
        }, timeoutMs || 4000);
    });
}

function pintarRepoTabs() {
    Array.prototype.forEach.call(document.querySelectorAll('#repoModalTabs .repo-modal-tab'), function (b) {
        b.classList.toggle('activo', b.dataset.tab === repoTabActual);
    });
}

function abrirReposicion() {
    if (!repoFrame) repoFrame = $('repoFrame');
    abrirModal('modalReposicion', null);
    // El código de barras es compartido con la venta: si #codigo se queda
    // con el foco (lo tiene casi siempre, ver autofocus), un escaneo dentro
    // de Reposición terminaría agregándose también al carrito. abrirModal()
    // no lo saca por su cuenta (solo mueve el foco cuando se le pasa un
    // "foco"; acá el campo útil vive adentro del iframe y se enfoca solo al
    // cargar, ver el "load" de más abajo) -- así que se saca a mano.
    $('codigo').blur();
    if (!repoFrame.src) {
        repoTabActual = 'actual';
        pintarRepoTabs();
        repoFrame.src = REPO_TABS_URL.actual;
    } else {
        // Ya se había abierto antes en esta sesión: refresca la pestaña que
        // estaba viendo para traer cambios hechos desde el módulo
        // independiente o desde otro equipo (sin perder nada propio todavía
        // sin guardar -- se guarda primero, recién ahí se recarga).
        repoFlush().then(function () {
            if (repoFrame.contentWindow) repoFrame.contentWindow.location.reload();
        });
    }
}

function repoCambiarPestana(tab) {
    if (tab === repoTabActual) return;
    repoFlush().then(function (r) {
        if (!r.ok) {
            toast(r.error || 'No se pudo guardar un cambio pendiente. Intenta de nuevo.', true);
            return;
        }
        repoTabActual = tab;
        pintarRepoTabs();
        repoFrame.src = REPO_TABS_URL[tab];
    });
}

Array.prototype.forEach.call(document.querySelectorAll('#repoModalTabs .repo-modal-tab'), function (b) {
    b.addEventListener('click', function () { repoCambiarPestana(b.dataset.tab); });
});
$('btnReposicion').addEventListener('click', abrirReposicion);
// Caja Express en celular: "Consultar precios"/"Solicitar productos" también
// quedan accesibles desde el menú Opciones (ver el botón real, oculto en ese
// modo) -- el menú solo reenvía el clic, sin duplicar ninguna lógica.
if ($('btnFVOpciones')) $('btnFVOpciones').addEventListener('click', function () { $('btnFV').click(); });
if ($('btnReposicionOpciones')) $('btnReposicionOpciones').addEventListener('click', function () { $('btnReposicion').click(); });
$('repoFrame').addEventListener('load', function () {
    // Mismo criterio que abrirModal(foco): el foco va al primer campo útil de
    // la pantalla embebida -- nunca se queda en el código de barras del POS
    // mientras este modal está abierto (ver también el blur en abrirModal()).
    try {
        var doc = repoFrame.contentDocument;
        var campo = doc && (doc.getElementById('repoBuscarQ') || doc.querySelector('input,button'));
        if (campo) campo.focus();
    } catch (e) { /* no debería pasar: siempre mismo origen */ }
});

// El iframe pide cerrar el modal cuando Escape no cerró antes una ventana
// secundaria PROPIA suya (ver reposicion.js/reposicion_detalle.js/
// reposicion_embebido.js) -- un Escape con el foco adentro del iframe nunca
// llega al manejador de teclado de esta página, por eso hace falta este
// puente.
window.addEventListener('message', function (e) {
    if (e.origin !== window.location.origin || !repoFrame || e.source !== repoFrame.contentWindow) return;
    if (e.data && e.data.tipo === 'reposicion-cerrar' && modalActivo === 'modalReposicion') {
        cerrarModal();
    }
    // Fase 6B: la pantalla de adentro del iframe avisa qué solicitud/pestaña
    // tiene abierta (ver assets/reposicion_embebido.js) -- el sondeo de este
    // mismo POS (más abajo) los lee frescos en cada vuelta, así el iframe
    // nunca necesita un sondeo propio (una sola consulta, como pidió el dueño).
    if (e.data && e.data.tipo === 'reposicion-vigilar') {
        window.REPO_SYNC_VIGILAR = e.data.solicitudId > 0
            ? { solicitudId: e.data.solicitudId, version: e.data.version || 0 } : null;
        window.REPO_SYNC_LISTA = !!e.data.lista;
    }
});

/** Guarda lo pendiente de Reposición (si se llegó a abrir) antes de dejar esta página. */
function repoFlushAntesDeSalir(href) {
    if (!repoFrame || !repoFrame.src) { window.location.href = href; return; }
    repoFlush(2500).finally(function () { window.location.href = href; });
}
Array.prototype.forEach.call([$('btnIrCaja'), $('btnSalir'), document.querySelector('.pos-aviso-larga')], function (a) {
    if (!a) return;
    a.addEventListener('click', function (e) {
        if (!repoFrame || !repoFrame.src) return;   // nunca se abrió: nada que guardar
        e.preventDefault();
        repoFlushAntesDeSalir(a.href);
    });
});

// ---------- Notificaciones de Reposición (Fase 6A) ----------
// El POS es la "ventana principal": sondea él solo (nunca el iframe
// mientras está embebido -- ver assets/reposicion_embebido.js/Fase 5) y
// usa SIEMPRE el negocio de la caja activa, nunca uno elegido a mano.
window.REPO_NOTIF = {
    usuarioId: <?= (int)$usuario['id'] ?>,
    csrfToken: <?= json_encode($csrfToken) ?>,
    negocioId: <?= (int)$sesion['negocio_id'] ?>,
    ultimoEventoId: <?= (int)\App\Models\Reposicion::maxEventoId() ?>,
    alAbrirSolicitud: function (ev) {
        var tab = (ev.estado_nuevo === 'enviado') ? 'realizadas' : 'recibidas';
        if (!repoFrame) repoFrame = $('repoFrame');
        abrirModal('modalReposicion', null);
        $('codigo').blur();
        repoFlush().then(function () {
            repoTabActual = tab;
            pintarRepoTabs();
            repoFrame.src = 'reposicion_solicitud.php?id=' + ev.solicitud_id + '&embebido=1&tab=' + tab;
        });
    }
};

// ---------- Cobrar ----------
function abrirCobrar() {
    if (!carrito.length) { toast('No hay productos en la venta.', true); return; }
    var t = totalCarrito();
    $('cobrarTotal').textContent = clp(t);
    // "Pagó con" parte con el monto exacto (lo de siempre es que el cliente
    // pague justo) y queda seleccionado para reemplazarlo sin borrar primero
    // — elegirMedio() lo deja así cada vez que el medio activo es Efectivo,
    // sea al abrir la ventana o al cambiar de medio con el mouse/teclado.
    elegirMedio(ES_EXPRESS ? 'tarjeta' : 'efectivo');
    $('clienteFiado').value = '';
    $('clienteSaldo').textContent = '';
    Array.prototype.forEach.call(document.querySelectorAll('.mx'), function (i) { i.value = ''; });
    $('cobrarErr').hidden = true;
    pintarVuelto();
    abrirModal('modalCobrar', 'pagoCon');
}

// Deja visible solo lo que corresponde al medio elegido.
function elegirMedio(m) {
    medio = m;
    Array.prototype.forEach.call(document.querySelectorAll('.medio'), function (b) {
        b.classList.toggle('activo', b.dataset.medio === m);
    });
    $('bloqueEfectivo').hidden = (m !== 'efectivo');
    $('bloqueMixto').hidden    = (m !== 'mixto');
    // El cliente solo hace falta al fiar completo: el mixto ya no incluye Fiado.
    var necesitaCliente = (m === 'credito');
    $('bloqueCliente').hidden = !necesitaCliente;
    if (necesitaCliente) cargarClientes();
    // Tarjeta/Transferencia no piden ningún dato más: se cobra el total tal
    // cual -- salvo Transferencia con Mercado Pago activado, que además
    // ofrece el botón de verificación (ver bloqueTransferenciaMp abajo).
    var mostrarMp = (m === 'transferencia' && MP_ACTIVO);
    $('cobrarVacio').hidden = !(m === 'tarjeta' || (m === 'transferencia' && !MP_ACTIVO));
    if ($('bloqueTransferenciaMp')) {
        $('bloqueTransferenciaMp').hidden = !mostrarMp;
        if (!mostrarMp) resetMpVerif(); // cambiar de medio invalida cualquier verificación en curso
    }
    if (m === 'mixto') {
        pintarResto();
        setTimeout(function () { $('mxEfectivo').focus(); $('mxEfectivo').select(); }, 30);
    }
    if (m === 'efectivo') {
        // Siempre que Efectivo queda activo (al abrir la ventana o al volver a
        // elegirlo después de probar otro medio) el campo parte con el monto
        // exacto y queda seleccionado, listo para reemplazarlo con el teclado.
        $('pagoCon').value = formatoMiles(String(Math.round(totalCarrito())));
        pintarVuelto();
        setTimeout(function () { $('pagoCon').focus(); $('pagoCon').select(); }, 30);
    }
    $('cobrarErr').hidden = true;
}

// Flechas izquierda/derecha del teclado, dentro de Cobrar: recorren las
// formas de pago (igual que hacerlo con el mouse). Mueve el foco al botón
// elegido para poder seguir navegando sin soltar el teclado.
function cambiarMedioRelativo(delta) {
    var botones = document.querySelectorAll('.cobrar-medios .medio');
    var ids = Array.prototype.map.call(botones, function (b) { return b.dataset.medio; });
    var i = ids.indexOf(medio);
    if (i < 0) i = 0;
    var siguiente = ids[(i + delta + ids.length) % ids.length];
    elegirMedio(siguiente);
    var btn = document.querySelector('.cobrar-medios .medio[data-medio="' + siguiente + '"]');
    if (btn) btn.focus();
}

// ---------- Clientes para fiar ----------
function cargarClientes() {
    if (clientes !== null) return;                 // se piden una sola vez
    api('clientes', null, 'GET').then(function (j) {
        clientes = j.clientes || [];
        var sel = $('clienteFiado');
        clientes.forEach(function (c) {
            var o = document.createElement('option');
            o.value = c.id;
            o.textContent = c.nombre + (Number(c.saldo) > 0 ? '  (debe ' + clp(c.saldo) + ')' : '');
            sel.appendChild(o);
        });
        if (!clientes.length) {
            $('clienteSaldo').textContent = 'Este negocio todavía no tiene clientes de fiado.';
        }
    }).catch(function (e) { toast(e.message, true); });
}
$('clienteFiado').addEventListener('change', function () {
    var c = (clientes || []).filter(function (x) { return String(x.id) === this.value; }.bind(this))[0];
    $('clienteSaldo').textContent = c && Number(c.saldo) > 0
        ? 'Deuda actual: ' + clp(c.saldo)
        : (c ? 'Sin deuda pendiente.' : '');
});

// ---------- Pago mixto ----------
function pagosMixtos() {
    var out = [];
    Array.prototype.forEach.call(document.querySelectorAll('.mx'), function (i) {
        var v = num(i.value);
        if (v !== null && v > 0) out.push({ medio: i.dataset.medio, monto: v });
    });
    return out;
}
function pintarResto() {
    var t = totalCarrito(), suma = 0;
    pagosMixtos().forEach(function (p) { suma += p.monto; });
    var resto = Math.round(t - suma), el = $('mixtoResto');
    if (resto > 0) {
        el.className = 'mixto-resto falta';
        el.textContent = 'Faltan ' + clp(resto);
    } else if (resto < 0) {
        el.className = 'mixto-resto sobra';
        el.textContent = 'Te pasaste por ' + clp(-resto);
    } else {
        el.className = 'mixto-resto listo';
        el.textContent = suma > 0 ? 'Cuadra ✓' : '';
    }
}
// Al escribir en un campo del mixto, el otro se completa solo con el resto
// del total (y viceversa) — así la vendedora casi nunca necesita calcular a
// mano. Se escribe el valor directo (sin disparar 'input' en el otro campo),
// para no entrar en un ciclo entre los dos listeners.
function autocompletarMixto(origen, destino) {
    return function () {
        formatearCampoMonto(origen);
        var t = totalCarrito(), v = num(origen.value);
        if (v === null) {
            destino.value = '';
        } else {
            var resto = Math.round(t - v);
            destino.value = resto > 0 ? formatoMiles(String(resto)) : '0';
        }
        pintarResto();
    };
}
$('mxEfectivo').addEventListener('input', autocompletarMixto($('mxEfectivo'), $('mxTarjeta')));
$('mxTarjeta').addEventListener('input', autocompletarMixto($('mxTarjeta'), $('mxEfectivo')));
Array.prototype.forEach.call(document.querySelectorAll('.mx'), function (i) {
    i.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); cobrar(); }
    });
});

function pintarVuelto() {
    formatearCampoMonto($('pagoCon'));
    var t = totalCarrito(), p = num($('pagoCon').value);
    var v = (p === null) ? 0 : p - t;
    $('vuelto').textContent = clp(v > 0 ? v : 0);
    $('vuelto').className = (p !== null && p + 1 < t) ? 'falta' : '';
}
$('pagoCon').addEventListener('input', pintarVuelto);

Array.prototype.forEach.call(document.querySelectorAll('.medio'), function (b) {
    b.addEventListener('click', function () { elegirMedio(b.dataset.medio); });
});

function errCobro(msg) {
    $('cobrarErr').textContent = msg;
    $('cobrarErr').hidden = false;
}

function cobrar() {
    if (cobrando || !carrito.length) return;
    var t = totalCarrito();
    var pagos, pago = null, cliente = null;

    if (medio === 'mixto') {
        pagos = pagosMixtos();
        if (!pagos.length) return errCobro('Escribe cuánto paga con cada medio.');
        var suma = 0;
        pagos.forEach(function (p) { suma += p.monto; });
        var resto = Math.round(t - suma);
        if (resto > 0)  return errCobro('Faltan ' + clp(resto) + ' por cubrir.');
        if (resto < 0)  return errCobro('Los pagos superan el total en ' + clp(-resto) + '.');
        var ef = pagos.filter(function (p) { return p.medio === 'efectivo'; })[0];
        if (ef) pago = ef.monto;
    } else {
        pagos = [{ medio: medio, monto: t }];
        if (medio === 'efectivo') {
            pago = num($('pagoCon').value);
            if (pago !== null && pago + 1 < t) {
                return errCobro('El monto recibido es menor que el total.');
            }
        }
        // Verificación de transferencias (Mercado Pago): solo se adjunta la
        // reserva si el monto sigue siendo EXACTAMENTE el que se verificó --
        // si el carrito cambió después de verificar, se avisa y la venta
        // sigue igual, solo que sin la marca de verificada automáticamente
        // (nunca bloquea el cobro).
        if (medio === 'transferencia' && mpVerif) {
            // La reserva del servidor vence a los 15 minutos (ver
            // web/CLAUDE.md "Verificación de transferencias") -- se avisa
            // con margen (13 min) para no sorprender a la vendedora recién
            // al intentar cobrar sin que nada lo explicara.
            var minutosDesdeVerificar = (Date.now() - mpVerif.verificadoEn) / 60000;
            if (minutosDesdeVerificar > 13) {
                toast('Pasó mucho rato desde que se verificó: la transferencia se registrará sin verificar automáticamente.', true);
                resetMpVerif();
            } else if (Math.round(mpVerif.monto) === Math.round(t)) {
                pagos[0].reserva_token = mpVerif.reservaToken;
            } else {
                toast('El monto cambió desde que se verificó: la transferencia se registrará sin verificar automáticamente.', true);
                resetMpVerif();
            }
        }
    }

    // Si alguna parte va fiada hay que decir a quién.
    var hayFiado = pagos.some(function (p) { return p.medio === 'credito'; });
    if (hayFiado) {
        cliente = $('clienteFiado').value;
        if (!cliente) return errCobro('Elige a quién se le fía.');
    }

    cobrando = true;
    $('btnCobrarOk').disabled = true;
    // instalacion_id/negocio_id/usuario_id/caja_sesion_id/creado_en: quién,
    // dónde y cuándo fue la venta DE VERDAD -- se guardan siempre, aunque la
    // venta suba al toque, para que si queda en cola y sincroniza mucho
    // después (desde otra sesión, otro dispositivo o inclusive otra
    // instalación) el servidor nunca la reasigne en silencio a quien esté
    // sincronizando en ese momento (ver web/CLAUDE.md "Atribución de ventas
    // offline").
    var payload = { uuid: uuid4(), items: carrito, pagos: pagos,
                    pago_con: pago, cliente_id: cliente,
                    instalacion_id: INSTALACION_ID, negocio_id: NEGOCIO_ID,
                    usuario_id: USUARIO_ID, caja_sesion_id: SESION_ID,
                    creado_en: new Date().toISOString() };

    // Sin internet: la venta se guarda en la cola y se cobra igual. El cliente
    // se va con su vuelto; la venta sube sola cuando vuelva la conexión.
    if (!navigator.onLine) {
        var vueltoLocal = (pago !== null && pago > (payload.pagos.filter(function (x) {
            return x.medio === 'efectivo'; })[0] || { monto: 0 }).monto)
            ? pago - (payload.pagos.filter(function (x) { return x.medio === 'efectivo'; })[0].monto)
            : 0;
        guardarEnCola({ uuid: payload.uuid, payload: payload, creado: new Date().toISOString() })
            .then(function () {
                $('uTotal').textContent = clp(t);
                $('uPago').textContent = clp(pago || 0);
                $('uVuelto').textContent = clp(vueltoLocal);
                $('uTitulo').textContent = 'Última venta (sin subir):';
                volverAlBlanco();
                vaciar();
                cerrarModal();
                contarPendientes();
                toast('Venta cobrada sin internet' +
                      (vueltoLocal > 0 ? ' · Cambio ' + clp(vueltoLocal) : '') +
                      ' · se subirá sola al volver la conexión.');
                pintarEstado('Venta cobrada sin internet, se subirá sola.', 'ok');
            })
            .catch(function () {
                errCobro('No se pudo guardar la venta en este equipo. Anótala en papel.');
                pintarEstado('Error al registrar la venta.', 'error');
            })
            .then(function () { cobrando = false; $('btnCobrarOk').disabled = false; });
        return;
    }

    api('cobrar', payload)
        .then(function (j) {
            var v = j.venta;
            $('uTotal').textContent = clp(v.total);
            $('uPago').textContent = clp(v.pago_con || 0);
            $('uVuelto').textContent = clp(v.vuelto || 0);
            $('uTitulo').textContent = 'Última venta · N° ' + v.folio + ':';
            volverAlBlanco();             // el siguiente cliente parte con un ticket nuevo
            vaciar();
            cerrarModal();
            resetMpVerif();
            toast('Venta N° ' + v.folio + ' cobrada' +
                  (v.vuelto > 0 ? ' · Cambio ' + clp(v.vuelto) : '') +
                  (v.fiado > 0 ? ' · Fiado ' + clp(v.fiado) : ''));
            pintarEstado('Venta N° ' + v.folio + ' registrada correctamente.', 'ok');
        })
        .catch(function (e) {
            // "Failed to fetch" = no llegó al servidor (internet intermitente).
            // La venta se guarda en la cola en vez de perderse.
            if (/failed to fetch|networkerror|load failed/i.test(e.message)) {
                guardarEnCola({ uuid: payload.uuid, payload: payload,
                                creado: new Date().toISOString() }).then(function () {
                    vaciar(); cerrarModal(); contarPendientes();
                    toast('No se pudo conectar: la venta quedó guardada y subirá sola.', true);
                    pintarEstado('Venta guardada sin conexión, se subirá sola.', 'warn');
                });
                return;
            }
            $('cobrarErr').textContent = e.message;
            $('cobrarErr').hidden = false;
            pintarEstado('Error al registrar la venta.', 'error');
        })
        .then(function () { cobrando = false; $('btnCobrarOk').disabled = false; });
}
// ---------- Verificación de transferencias (Mercado Pago) ----------
// Estado de la verificación EN CURSO para la venta actual (null = nada
// verificado todavía). Se invalida solo: al cambiar de medio de pago
// (elegirMedio), al cambiar el monto del carrito respecto al verificado
// (cobrar()), y al terminar de cobrar (ok u offline). Nunca bloquea el
// cobro -- es un dato de apoyo para la vendedora, no un candado.
var mpVerif = null; // { reservaToken, monto, hora }

function resetMpVerif() {
    mpVerif = null;
    if ($('mpVerifEstado')) {
        $('mpVerifEstado').hidden = true;
        $('mpVerifEstado').className = 'mp-verif-estado';
    }
    if ($('mpVerifCandidatos')) {
        $('mpVerifCandidatos').hidden = true;
        $('mpVerifCandidatos').innerHTML = '';
    }
    if ($('btnVerificarMp')) {
        $('btnVerificarMp').disabled = false;
        $('btnVerificarMpTxt').textContent = 'Verificar transferencia';
    }
}

function pintarEstadoMp(clase, texto) {
    var el = $('mpVerifEstado');
    el.hidden = false;
    el.className = 'mp-verif-estado ' + clase;
    $('mpVerifTxt').textContent = texto;
}

function pintarCandidatosMp(candidatos, monto) {
    var cont = $('mpVerifCandidatos');
    cont.hidden = false;
    cont.innerHTML = '';
    candidatos.forEach(function (c) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn gris mp-verif-candidato';
        b.textContent = 'Esta: transferencia de las ' + c.hora;
        b.addEventListener('click', function () {
            mpVerif = { reservaToken: c.reserva_token, monto: monto, hora: c.hora, verificadoEn: Date.now() };
            pintarEstadoMp('mp-ok', '✓ Transferencia verificada: ' + clp(monto) + ' a las ' + c.hora + '.');
            $('btnVerificarMpTxt').textContent = 'Verificado ✓';
            $('btnVerificarMp').disabled = true;
            cont.hidden = true;
            cont.innerHTML = '';
        });
        cont.appendChild(b);
    });
}

// Un clic dispara, del lado del servidor, hasta ~12s de reintentos cada 3s
// (se corta apenas encuentra algo) -- ver PosApiController::index(), acción
// 'verificar_transferencia'. Por eso este único fetch puede tardar varios
// segundos: el botón queda deshabilitado con "Verificando…" mientras tanto.
function iniciarVerificacionMp() {
    if (!MP_ACTIVO || medio !== 'transferencia') return;
    var monto = totalCarrito();
    resetMpVerif();
    $('btnVerificarMp').disabled = true;
    $('btnVerificarMpTxt').textContent = 'Verificando…';
    pintarEstadoMp('mp-info', 'Buscando la transferencia en Mercado Pago (puede tardar unos segundos)…');
    api('verificar_transferencia', { monto: monto }).then(function (j) {
        if (j.estado === 'verificada') {
            mpVerif = { reservaToken: j.reserva_token, monto: monto, hora: j.hora, verificadoEn: Date.now() };
            pintarEstadoMp('mp-ok', '✓ Transferencia verificada: ' + clp(j.monto) + ' a las ' + j.hora + '.');
            $('btnVerificarMpTxt').textContent = 'Verificado ✓';
            $('btnVerificarMp').disabled = true;
        } else if (j.estado === 'ambiguo') {
            pintarEstadoMp('mp-ambiguo', 'Hay ' + j.candidatos.length + ' transferencias de ese monto. Elige la que coincide con la hora que te muestra el cliente:');
            $('btnVerificarMpTxt').textContent = 'Reintentar';
            $('btnVerificarMp').disabled = false;
            pintarCandidatosMp(j.candidatos, monto);
        } else if (j.estado === 'no_encontrada' || j.estado === 'ocupada') {
            pintarEstadoMp('mp-warn', j.mensaje || 'Todavía no aparece. Si el cliente ya transfirió, espera unos segundos y vuelve a intentar.');
            $('btnVerificarMpTxt').textContent = 'Reintentar';
            $('btnVerificarMp').disabled = false;
        } else {
            pintarEstadoMp('mp-error', j.mensaje || 'No se pudo verificar. Puedes seguir y confirmar manualmente.');
            $('btnVerificarMpTxt').textContent = 'Reintentar';
            $('btnVerificarMp').disabled = false;
        }
    }).catch(function () {
        pintarEstadoMp('mp-error', 'No se pudo conectar con Mercado Pago. Puedes seguir y confirmar manualmente.');
        $('btnVerificarMpTxt').textContent = 'Reintentar';
        $('btnVerificarMp').disabled = false;
    });
}
if ($('btnVerificarMp')) $('btnVerificarMp').addEventListener('click', iniciarVerificacionMp);

$('btnCobrarOk').addEventListener('click', cobrar);
// Si el escáner de cámara estuviera activo, se cierra ANTES de abrir el
// modal de Cobrar (ver "Escáner de código de barras" más abajo) -- nunca
// deben competir por la pantalla.
$('btnCobrar').addEventListener('click', function () { cerrarScanner(); abrirCobrar(); });
$('pagoCon').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); cobrar(); }
});

// ---------- Producto común ----------
function abrirComun() {
    $('comunNombre').value = ''; $('comunPrecio').value = '';
    $('comunErr').hidden = true;
    abrirModal('modalComun', 'comunNombre');
}
function agregarComun() {
    var n = $('comunNombre').value.trim(), p = num($('comunPrecio').value);
    if (!n) { $('comunErr').textContent = 'Escribe una descripción.'; $('comunErr').hidden = false; return; }
    if (p === null || p < 0) { $('comunErr').textContent = 'Escribe un precio válido.'; $('comunErr').hidden = false; return; }
    agregarLinea({ nombre: n, precio_unitario: p, cantidad: 1 });
    cerrarModal();
}
$('btnComunOk').addEventListener('click', agregarComun);
$('comunPrecio').addEventListener('input', function () { formatearCampoMonto($('comunPrecio')); });
['comunNombre', 'comunPrecio'].forEach(function (id) {
    $(id).addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); agregarComun(); }
    });
});

// ---------- Buscar ----------
var tBuscar = null;
var buscarSel = 0;   // índice resaltado de .buscar-item, para navegar con ↑/↓
function abrirBuscar(q) {
    $('buscarQ').value = q || '';
    $('buscarRes').innerHTML = '';
    abrirModal('modalBuscar', 'buscarQ');
    if (q) buscar();
}
function pintarResultados(lista) {
    var c = $('buscarRes');
    c.innerHTML = '';
    if (!lista.length) { c.innerHTML = '<p class="pos-vacio">Sin resultados.</p>'; return; }
    lista.forEach(function (p, i) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'buscar-item';
        b.innerHTML = '<span class="bi-nom"></span><span class="bi-cod"></span><span class="bi-pre"></span>';
        b.querySelector('.bi-nom').textContent = p.nombre;
        b.querySelector('.bi-cod').textContent = p.codigo || '';
        b.querySelector('.bi-pre').textContent = clp(p.precio_unitario);
        b.addEventListener('click', function () { agregarLinea(p); cerrarModal(); });
        // El mouse también puede resaltar una fila (sin agregarla todavía),
        // así ↑/↓ y Enter siguen funcionando después de pasar el cursor por ahí.
        b.addEventListener('mouseenter', function () { marcarBuscarSel(i); });
        c.appendChild(b);
    });
    marcarBuscarSel(0);   // el primer resultado queda seleccionado de entrada
}
// Resalta la fila `i` de los resultados actuales y la deja visible si la
// lista se desplazó (lista larga + selección cerca del borde).
function marcarBuscarSel(i) {
    var items = $('buscarRes').querySelectorAll('.buscar-item');
    if (!items.length) return;
    buscarSel = Math.max(0, Math.min(items.length - 1, i));
    Array.prototype.forEach.call(items, function (b, idx) {
        b.classList.toggle('sel', idx === buscarSel);
    });
    items[buscarSel].scrollIntoView({ block: 'nearest' });
}

function buscar() {
    var q = $('buscarQ').value.trim();
    if (q.length < 2) { $('buscarRes').innerHTML = '<p class="pos-vacio">Escribe al menos 2 letras.</p>'; return; }
    // La copia local responde al instante; sin internet es la única fuente.
    pintarResultados(buscarLocal(q));
    if (!navigator.onLine) return;
    api('buscar&q=' + encodeURIComponent(q), null, 'GET').then(function (j) {
        pintarResultados(j.resultados);
    }).catch(function (e) { toast(e.message, true); });
}
$('buscarQ').addEventListener('input', function () {
    clearTimeout(tBuscar); tBuscar = setTimeout(buscar, 220);
});
$('buscarQ').addEventListener('keydown', function (e) {
    var hayItems = $('buscarRes').querySelectorAll('.buscar-item').length > 0;
    if (e.key === 'ArrowDown') { if (hayItems) { e.preventDefault(); marcarBuscarSel(buscarSel + 1); } return; }
    if (e.key === 'ArrowUp') { if (hayItems) { e.preventDefault(); marcarBuscarSel(buscarSel - 1); } return; }
    if (e.key === 'Enter') {
        e.preventDefault();
        var items = $('buscarRes').querySelectorAll('.buscar-item');
        var p = items[buscarSel] || items[0];
        if (p) p.click();
    }
});

// ---------- Dejar la venta en espera ----------
function abrirPendiente() {
    if (!carrito.length) { toast('No hay productos que dejar en espera.', true); return; }
    $('pendEtiqueta').value = ticketEtiqueta;   // conserva el nombre si el ticket ya tenía uno
    abrirModal('modalPendiente', 'pendEtiqueta');
}
function dejarPendiente() {
    var ordenParking = (ticketOrden === 0) ? null : ticketOrden;
    api('espera_guardar', { items: carrito, etiqueta: $('pendEtiqueta').value.trim(), orden: ordenParking, uuid: uuid4() })
        .then(function (j) {
            espera = j.espera;
            volverAlBlanco();
            vaciar(); cerrarModal();
            toast('Venta en espera guardada.');
            pintarEstado('Ticket guardado como pendiente.', 'ok');
        }).catch(function (e) {
            toast(e.message, true);
            pintarEstado('No se pudo guardar el ticket pendiente.', 'error');
        });
}
$('btnPendOk').addEventListener('click', dejarPendiente);
$('pendEtiqueta').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); dejarPendiente(); }
});

// ---------- Entrada / salida de efectivo ----------
var movTipo = 'salida';
var movEsGasto = false;
var movUuid = null;   // generado una sola vez por envío (abrirMov), reutilizado en cada reintento
function abrirMov(tipo) {
    movTipo = tipo;
    movUuid = uuid4();
    $('movTitulo').textContent = (tipo === 'entrada' ? 'Entrada de efectivo' : 'Salida de efectivo');
    $('movMotivoLbl').textContent = (tipo === 'salida' ? 'Motivo *' : 'Motivo (opcional)');
    $('modalMov').classList.toggle('mov-entrada', tipo === 'entrada');
    $('modalMov').classList.toggle('mov-salida', tipo !== 'entrada');
    $('btnMovOk').classList.toggle('verde', tipo === 'entrada');
    $('btnMovOk').classList.toggle('rojo', tipo !== 'entrada');
    $('movMonto').value = ''; $('movMotivo').value = ''; $('movErr').hidden = true;
    if ($('movTipoSalida')) {
        $('movTipoSalida').hidden = (tipo !== 'salida');
        // "Gasto del negocio" por defecto: es la opción más usada.
        $('movOpGasto').checked = true;
        seleccionarMovOpcion('gasto');
    }
    abrirModal('modalMov', 'movMonto');
}
// "Gasto del negocio" (crea un gasto vinculado, con categoría asignada sola
// en el servidor — ver Gasto::categoriaGastosDeCaja()) vs. "Retiro de
// efectivo" (de siempre) — solo aparece en una salida, y solo si el usuario
// tiene permiso para registrar gastos (PosController::index()).
function seleccionarMovOpcion(op) {
    movEsGasto = (op === 'gasto');
}
if ($('movOpRetiro')) {
    $('movOpRetiro').addEventListener('change', function () { seleccionarMovOpcion('retiro'); });
    $('movOpGasto').addEventListener('change', function () { seleccionarMovOpcion('gasto'); });
}
function guardarMov() {
    if (movTipo === 'salida' && !$('movMotivo').value.trim()) {
        $('movErr').textContent = 'Escribe el motivo de la salida.';
        $('movErr').hidden = false;
        return;
    }
    $('btnMovOk').disabled = true;
    var payload = { uuid: movUuid, tipo: movTipo, monto: $('movMonto').value, motivo: $('movMotivo').value };
    if (movEsGasto) {
        payload.es_gasto = true;
    }
    api('movimiento', payload)
        .then(function (j) { cerrarModal(); toast(j.mensaje); })
        .catch(function (e) { $('movErr').textContent = e.message; $('movErr').hidden = false; })
        .then(function () { $('btnMovOk').disabled = false; });
}
$('btnMovOk').addEventListener('click', guardarMov);
$('movMonto').addEventListener('input', function () { formatearCampoMonto($('movMonto')); });
['movMonto', 'movMotivo'].forEach(function (id) {
    $(id).addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); guardarMov(); }
    });
});

// ---------- Ventas del día ----------
// A diferencia del resto de la pantalla (acotada SIEMPRE al turno actual),
// este panel muestra TODO el negocio: cualquier caja, cualquier vendedora,
// un día a la vez (por defecto, hoy). "Cancelar venta" reutiliza el mismo
// anular_venta() de siempre (abrirAnular/confirmarAnular, más abajo); lo
// único nuevo es "Devolver artículo", que resta un producto suelto sin
// anular el ticket completo — ver devolver_articulo_venta() en lib/pos.php
// para las reglas (un solo medio de pago, caja todavía abierta).
var ventasDiaLista = [];     // filas de la izquierda, para el día elegido
var ventaDiaId = null;       // venta seleccionada (resalta su fila)
var ventaDiaItemSel = null;  // artículo marcado para devolver

function hoyISO() {
    var d = new Date(), p = function (n) { return String(n).padStart(2, '0'); };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
}
function textoMedio(m) {
    return { efectivo: 'Efectivo', tarjeta: 'Tarjeta', transferencia: 'Transferencia', credito: 'Fiado' }[m] || m;
}

function pintarVentasDia() {
    var tbody = $('ventasDiaTbody');
    tbody.innerHTML = '';
    $('ventasDiaCuenta').textContent = ventasDiaLista.length
        ? ventasDiaLista.length + (ventasDiaLista.length === 1 ? ' venta' : ' ventas') : '';
    if (!ventasDiaLista.length) {
        var tr0 = document.createElement('tr'), td0 = document.createElement('td');
        td0.colSpan = 5; td0.className = 'pos-vacio'; td0.textContent = 'No hay ventas ese día.';
        tr0.appendChild(td0); tbody.appendChild(tr0);
        return;
    }
    ventasDiaLista.forEach(function (v) {
        var anulada = v.estado === 'anulada';
        var tr = document.createElement('tr');
        tr.className = (anulada ? 'fila-anulada' : '') + (v.id === ventaDiaId ? ' sel' : '');
        var tdFolio = document.createElement('td');
        tdFolio.className = 'vd-c-folio';
        tdFolio.textContent = 'N° ' + v.folio + (anulada ? ' (anulada)' : '');
        var tdFecha = document.createElement('td');
        tdFecha.className = 'vd-c-fecha';
        tdFecha.textContent = v.fecha_hora || '';
        var tdVendedor = document.createElement('td');
        tdVendedor.className = 'vd-c-vend';
        tdVendedor.textContent = v.vendedor;
        tdVendedor.title = v.vendedor;
        var tdArts = document.createElement('td');
        tdArts.className = 'c-num vd-c-art'; tdArts.textContent = v.n_items;
        var tdTotal = document.createElement('td');
        tdTotal.className = 'c-num vd-c-tot'; tdTotal.textContent = clp(v.total);
        tr.appendChild(tdFolio); tr.appendChild(tdFecha); tr.appendChild(tdVendedor); tr.appendChild(tdArts); tr.appendChild(tdTotal);
        tr.addEventListener('click', function () { seleccionarVentaDia(v.id); });
        tbody.appendChild(tr);
    });
}

function pintarDetalleVentaDia(v) {
    var c = $('ventasDiaDetalle');
    // Como el detalle se vuelve a pintar entero al marcar un artículo, se
    // recuerda el scroll de la tabla para que no salte arriba (misma venta).
    var itemsPrevio = c.querySelector('.vd-items');
    var mismaVenta = !!(v && itemsPrevio && c.dataset.ventaId === String(v.id));
    var scrollPrevio = mismaVenta ? itemsPrevio.scrollTop : 0;
    c.dataset.ventaId = v ? String(v.id) : '';
    c.innerHTML = '';
    if (!v) {
        var vacio = document.createElement('p');
        vacio.className = 'pos-vacio'; vacio.textContent = 'Selecciona una venta para ver el detalle.';
        c.appendChild(vacio);
        return;
    }
    var anulada = v.estado === 'anulada';

    // Cabecera fija (folio, vendedor y forma de pago): no scrollea.
    var encabezado = document.createElement('div');
    encabezado.className = 'vd-fijo-arriba';
    c.appendChild(encabezado);

    var cab = document.createElement('div');
    cab.className = 'ventasdia-cab';
    var h3 = document.createElement('h3');
    h3.textContent = 'Venta N° ' + v.folio;
    cab.appendChild(h3);
    if (anulada) {
        var badge = document.createElement('span');
        badge.className = 'ventasdia-estado-anulada';
        badge.textContent = 'ANULADA';
        cab.appendChild(badge);
    }
    encabezado.appendChild(cab);

    if (anulada && v.motivo) {
        var pMotivo = document.createElement('p');
        pMotivo.className = 'ventasdia-motivo';
        pMotivo.textContent = 'Motivo: ' + v.motivo;
        encabezado.appendChild(pMotivo);
    }

    // Vendedor y forma de pago: lo primero que hay que poder leer de un
    // vistazo — la forma de pago lleva además su propio color por medio.
    var chips = document.createElement('div');
    chips.className = 'ventasdia-chips';
    var chipVend = document.createElement('div');
    chipVend.className = 'vd-chip';
    chipVend.innerHTML = '<span class="vd-chip-lbl">Vendedor</span><span class="vd-chip-val"></span>';
    chipVend.querySelector('.vd-chip-val').textContent = v.vendedor;
    var medios = v.pagos.map(function (p) { return p.medio; });
    var claseMedio = medios.length > 1 ? 'medio-mixto' : 'medio-' + (medios[0] || '');
    var chipMedio = document.createElement('div');
    chipMedio.className = 'vd-chip vd-chip-medio ' + claseMedio;
    chipMedio.innerHTML = '<span class="vd-chip-lbl">Forma de pago</span><span class="vd-chip-val"></span>';
    var valMedio = chipMedio.querySelector('.vd-chip-val');
    var textosPago = v.pagos.map(function (p) {
        var t = textoMedio(p.medio);
        // Fiado: junto al medio, a quién se le registró la deuda
        if (p.medio === 'credito' && v.cliente) t += ' (' + v.cliente + ')';
        return t;
    });
    if (v.pagos.length) {
        // Cada medio en su propio <span class="medio-X">: así un pago mixto
        // ("Efectivo + Tarjeta") puede colorear cada parte por separado
        // (ver pos-temas.css, tema oscuro).
        v.pagos.forEach(function (p, i) {
            if (i > 0) {
                var sep = document.createElement('span');
                sep.className = 'vd-chip-medio-sep';
                sep.textContent = ' + ';
                valMedio.appendChild(sep);
            }
            var parte = document.createElement('span');
            parte.className = 'vd-chip-medio-parte medio-' + p.medio;
            parte.textContent = textosPago[i];
            valMedio.appendChild(parte);
        });
    } else {
        valMedio.textContent = '—';
    }
    chipMedio.title = textosPago.join(' + ') || '—';
    chips.appendChild(chipVend); chips.appendChild(chipMedio);
    encabezado.appendChild(chips);

    // Única zona con scroll propio: la tabla de artículos (su cabecera queda
    // pegada arriba gracias al sticky de .pos-tabla thead th).
    var tablaWrap = document.createElement('div');
    tablaWrap.className = 'tabla-wrap vd-items';
    var tabla = document.createElement('table');
    tabla.className = 'pos-tabla';
    var thead = document.createElement('thead');
    thead.innerHTML = '<tr><th>Descripción</th><th class="c-num">Cant.</th><th class="c-num">Subtotal</th></tr>';
    tabla.appendChild(thead);
    var tbody = document.createElement('tbody');
    v.items.forEach(function (i) {
        var tr = document.createElement('tr');
        tr.className = (i.devuelto ? 'fila-anulada' : '') + (ventaDiaItemSel === i.id ? ' sel' : '');
        var tdN = document.createElement('td');
        tdN.textContent = i.nombre + (i.devuelto ? ' (devuelto)' : '');
        var tdC = document.createElement('td'); tdC.className = 'c-num';
        tdC.textContent = (i.cantidad % 1 === 0 ? i.cantidad : i.cantidad.toFixed(3));
        var tdI = document.createElement('td'); tdI.className = 'c-num'; tdI.textContent = clp(i.total);
        tr.appendChild(tdN); tr.appendChild(tdC); tr.appendChild(tdI);
        if (!i.devuelto && !anulada) {
            tr.addEventListener('click', function () {
                ventaDiaItemSel = (ventaDiaItemSel === i.id ? null : i.id);
                pintarDetalleVentaDia(v);
            });
        }
        tbody.appendChild(tr);
    });
    tabla.appendChild(tbody);
    tablaWrap.appendChild(tabla);
    c.appendChild(tablaWrap);
    if (mismaVenta) tablaWrap.scrollTop = scrollPrevio;

    // Pie fijo: total, acciones y avisos siempre visibles, sin importar
    // cuántos artículos tenga la venta.
    var pie = document.createElement('div');
    pie.className = 'vd-fijo-abajo';

    var pago = document.createElement('div');
    pago.className = 'ventasdia-pago';
    var filaTotal = document.createElement('div');
    filaTotal.className = 'ventasdia-total';
    var izqTotal = document.createElement('div');
    izqTotal.className = 'ventasdia-total-izq';
    var lblTotal = document.createElement('span'); lblTotal.textContent = 'Total';
    izqTotal.appendChild(lblTotal);
    if (v.pago_con !== null) {
        var pagaCon = document.createElement('small');
        pagaCon.textContent = 'Pagó con ' + clp(v.pago_con);
        izqTotal.appendChild(pagaCon);
    }
    var valTotal = document.createElement('b'); valTotal.textContent = clp(v.total);
    filaTotal.appendChild(izqTotal); filaTotal.appendChild(valTotal);
    pago.appendChild(filaTotal);
    pie.appendChild(pago);

    // Las acciones que no corresponden a esta venta no se muestran (antes
    // quedaban deshabilitadas). Las reglas reales siguen en el servidor.
    var accionesDisponibles = !anulada && v.caja_abierta;
    if (accionesDisponibles) {
        var acciones = document.createElement('div');
        acciones.className = 'ventasdia-acciones';

        var btnDevolver = document.createElement('button');
        btnDevolver.type = 'button';
        btnDevolver.className = 'btn gris ventasdia-btn-devolver';
        btnDevolver.textContent = 'Devolver artículo seleccionado';
        btnDevolver.disabled = !ventaDiaItemSel;
        btnDevolver.addEventListener('click', function () { confirmarDevolverArticulo(v); });
        acciones.appendChild(btnDevolver);

        var btnCancelar = document.createElement('button');
        btnCancelar.type = 'button';
        btnCancelar.className = 'btn rojo ventasdia-btn-cancelar';
        btnCancelar.textContent = 'Cancelar venta';
        btnCancelar.addEventListener('click', function () {
            abrirAnular({ id: v.id, folio: v.folio, total: v.total });
        });
        acciones.appendChild(btnCancelar);
        pie.appendChild(acciones);
    }
    if (!v.caja_abierta && !anulada) {
        var avisoCerrada = document.createElement('div');
        avisoCerrada.className = 'ventasdia-aviso-cerrada';
        avisoCerrada.innerHTML = '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
            + 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
            + '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>'
            + '<div><b></b><span></span></div>';
        avisoCerrada.querySelector('b').textContent = 'Caja cerrada';
        avisoCerrada.querySelector('span').textContent = 'La caja de esta venta ya está cerrada: su corte ya quedó '
            + 'registrado en Ingresos, así que no se puede devolver ni cancelar desde acá.';
        pie.appendChild(avisoCerrada);
    }
    c.appendChild(pie);
}

function cargarVentasDia() {
    var fecha = $('ventasDiaFecha').value || hoyISO();
    return api('ventas_dia&fecha=' + encodeURIComponent(fecha), null, 'GET').then(function (j) {
        ventasDiaLista = j.ventas || [];
        if (ventasDiaLista.length) {
            // La más reciente (primera de la lista, que viene de más nueva a
            // más vieja) queda seleccionada sola, con su detalle ya a la vista.
            seleccionarVentaDia(ventasDiaLista[0].id);
        } else {
            ventaDiaId = null;
            pintarVentasDia();
            pintarDetalleVentaDia(null);
        }
    }).catch(function (e) { toast(e.message, true); });
}

function seleccionarVentaDia(id) {
    ventaDiaId = id;
    ventaDiaItemSel = null;
    pintarVentasDia();
    api('venta_detalle&id=' + encodeURIComponent(id), null, 'GET').then(function (j) {
        pintarDetalleVentaDia(j.venta);
    }).catch(function (e) { toast(e.message, true); });
}

function confirmarDevolverArticulo(v) {
    if (!ventaDiaItemSel) return;
    var item = v.items.filter(function (i) { return i.id === ventaDiaItemSel; })[0];
    if (!item) return;
    if (!confirm('¿Devolver "' + item.nombre + '" (' + clp(item.total) + ')?')) return;
    api('devolver_articulo', { item_id: ventaDiaItemSel }).then(function () {
        toast('Artículo devuelto.');
        seleccionarVentaDia(v.id);   // refresca el detalle con el nuevo total
        cargarVentasDia();           // y la fila de la izquierda (arts./total)
    }).catch(function (e) { toast(e.message, true); });
}

$('ventasDiaFecha').addEventListener('change', cargarVentasDia);

$('btnVentas').addEventListener('click', function () {
    ventaDiaId = null;
    ventaDiaItemSel = null;
    $('ventasDiaFecha').value = hoyISO();
    pintarVentasDia();
    pintarDetalleVentaDia(null);
    abrirModal('modalVentas');
    cargarVentasDia();
});

// ---------- Consultar precios (Frutas y verduras / Cecinas y quesos / Productos sin código) ----------
// Endpoint propio (precios_fv.php), no pos_api.php: no tiene nada que ver con
// vender, es su propia pantalla metida en un popup. Mismo _token CSRF.
// Las 3 categorías son la misma tabla/módulo (precios_fv.categoria), filtradas
// por pestaña — ver App\Models\PrecioFV::CATEGORIAS.
function apiFV(url, opciones) {
    return fetch(url, opciones).then(function (r) {
        return r.json().then(function (j) {
            if (!r.ok || j.error) throw new Error(j.error || 'Error de conexión.');
            return j;
        });
    });
}

var fvProductos = [];
var fvCategoria = 'frutas_verduras';   // pestaña activa
function pintarFV(lista) {
    var g = $('fvGrid');
    g.innerHTML = '';
    if (!lista.length) { g.innerHTML = '<p class="pos-vacio">Sin productos.</p>'; return; }
    lista.forEach(function (p) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = 'fv-card';
        var img = p.imagen
            ? '<img class="fv-img" src="' + p.imagen + '" alt="">'
            : '<div class="fv-img-vacia">🥦</div>';
        b.innerHTML = img +
            '<div class="fv-info"><div class="fv-nombre"></div>' +
            '<div class="fv-precio"></div></div>';
        b.querySelector('.fv-nombre').textContent = p.nombre;
        b.querySelector('.fv-precio').textContent = clp(p.precio) + ' ';
        b.querySelector('.fv-precio').appendChild(Object.assign(document.createElement('span'),
            { className: 'fv-unidad', textContent: '/ ' + p.unidad }));
        b.addEventListener('click', function () { abrirFVForm(p); });
        g.appendChild(b);
    });
}

var tFV = null;
function cargarFV(q) {
    apiFV('precios_fv.php?accion=listar&categoria=' + fvCategoria + '&q=' + encodeURIComponent(q || ''), { method: 'GET' })
        .then(function (j) { fvProductos = j.productos; pintarFV(fvProductos); })
        .catch(function (e) { toast(e.message, true); });
}
// Cambia de pestaña sin cerrar el popup: resalta la elegida, limpia la
// búsqueda (cada categoría parte con su lista completa) y actualiza el link
// de "Imprimir lista" para que imprima justo lo que se está mirando.
function elegirCategoriaFV(cat) {
    fvCategoria = cat;
    Array.prototype.forEach.call(document.querySelectorAll('.fv-tab'), function (b) {
        b.classList.toggle('activo', b.dataset.cat === cat);
    });
    $('fvImprimir').href = 'precios_fv_imprimir.php?categoria=' + cat;
    $('fvBuscar').value = '';
    cargarFV('');
}
Array.prototype.forEach.call(document.querySelectorAll('.fv-tab'), function (b) {
    b.addEventListener('click', function () { elegirCategoriaFV(b.dataset.cat); });
});
$('btnFV').addEventListener('click', function () {
    abrirModal('modalFV');
    elegirCategoriaFV('frutas_verduras');
});
$('fvBuscar').addEventListener('input', function () {
    clearTimeout(tFV); tFV = setTimeout(function () { cargarFV($('fvBuscar').value); }, 220);
});

function abrirFVForm(p) {
    $('fvFormTitulo').textContent = p ? 'Editar producto' : 'Nuevo producto';
    $('fvId').value = p ? p.id : '';
    $('fvNombre').value = p ? p.nombre : '';
    $('fvPrecio').value = p ? String(Math.round(p.precio)) : '';
    $('fvCategoria').value = p ? p.categoria : fvCategoria;
    $('fvUnidad').value = p ? p.unidad : 'kilo';
    $('fvObservacion').value = p && p.observacion ? p.observacion : '';
    $('fvActivo').checked = !p || p.activo;
    $('fvQuitarImagen').checked = false;
    $('fvImagen').value = '';
    if (p && p.imagen) {
        $('fvPreview').src = p.imagen; $('fvPreview').hidden = false;
        $('fvPreviewVacia').hidden = true;
    } else {
        $('fvPreview').hidden = true; $('fvPreviewVacia').hidden = false;
    }
    $('fvFormErr').hidden = true;
    $('btnFVEliminar').hidden = !p;
    abrirModal('modalFVForm', 'fvNombre');
}
$('btnFVNuevo').addEventListener('click', function () { abrirFVForm(null); });

$('fvImagen').addEventListener('change', function () {
    var f = this.files[0];
    if (!f) return;
    $('fvQuitarImagen').checked = false;
    var lector = new FileReader();
    lector.onload = function (e) {
        $('fvPreview').src = e.target.result; $('fvPreview').hidden = false;
        $('fvPreviewVacia').hidden = true;
    };
    lector.readAsDataURL(f);
});

function errFV(msg) { $('fvFormErr').textContent = msg; $('fvFormErr').hidden = false; }

// El formulario es un paso adentro de la lista: cancelar/guardar/eliminar
// vuelven a mostrarla, no cierran todo el popup.
function volverFV() { abrirModal('modalFV'); cargarFV($('fvBuscar').value); }
$('btnFVCancelar').addEventListener('click', volverFV);

$('btnFVGuardar').addEventListener('click', function () {
    var nombre = $('fvNombre').value.trim(), precio = num($('fvPrecio').value);
    if (!nombre) return errFV('Escribe el nombre del producto.');
    if (precio === null || precio <= 0) return errFV('Escribe un precio válido.');

    var fd = new FormData();
    fd.append('_token', CSRF_TOKEN);
    fd.append('accion', 'guardar');
    fd.append('id', $('fvId').value);
    fd.append('nombre', nombre);
    fd.append('precio', $('fvPrecio').value);
    fd.append('categoria', $('fvCategoria').value);
    fd.append('unidad', $('fvUnidad').value);
    fd.append('observacion', $('fvObservacion').value.trim());
    fd.append('activo', $('fvActivo').checked ? '1' : '0');
    fd.append('quitar_imagen', $('fvQuitarImagen').checked ? '1' : '0');
    if ($('fvImagen').files[0]) fd.append('imagen', $('fvImagen').files[0]);

    $('btnFVGuardar').disabled = true;
    apiFV('precios_fv.php', { method: 'POST', body: fd })
        .then(function () { volverFV(); toast('Producto guardado.'); })
        .catch(function (e) { errFV(e.message); })
        .then(function () { $('btnFVGuardar').disabled = false; });
});

$('btnFVEliminar').addEventListener('click', function () {
    if (!confirm('¿Eliminar este producto de la lista?')) return;
    var fd = new FormData();
    fd.append('_token', CSRF_TOKEN);
    fd.append('accion', 'eliminar');
    fd.append('id', $('fvId').value);
    apiFV('precios_fv.php', { method: 'POST', body: fd })
        .then(function () { volverFV(); toast('Producto eliminado.'); })
        .catch(function (e) { errFV(e.message); });
});

// ---------- Anular una venta ----------
var ventaAnular = null;
function abrirAnular(v) {
    ventaAnular = v;
    $('anularQue').textContent = 'Venta N° ' + v.folio + ' de ' + clp(v.total) +
        (v.hora ? ' (' + v.hora + ').' : '.');
    $('anularMotivo').value = '';
    $('anularErr').hidden = true;
    abrirModal('modalAnular', 'anularMotivo');
}
function confirmarAnular() {
    if (!ventaAnular) return;
    var motivo = $('anularMotivo').value.trim();
    if (!motivo) {
        $('anularErr').textContent = 'Escribe el motivo de la anulación.';
        $('anularErr').hidden = false;
        return;
    }
    var b = $('btnAnularOk');
    if (b.disabled) return;
    b.disabled = true;
    api('anular', { id: ventaAnular.id, motivo: motivo }).then(function (j) {
        cerrarModal();
        toast('Venta N° ' + j.folio + ' anulada' +
              (j.fiado_revertido > 0
                 ? ' · se le quitó ' + clp(j.fiado_revertido) + ' de deuda al cliente' : ''));
    }).catch(function (e) {
        $('anularErr').textContent = e.message;
        $('anularErr').hidden = false;
    }).then(function () { b.disabled = false; });
}
$('btnAnularOk').addEventListener('click', confirmarAnular);
$('anularMotivo').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); confirmarAnular(); }
});

// ---------- Botones de la barra de acciones ----------
Array.prototype.forEach.call(document.querySelectorAll('[data-accion]'), function (b) {
    b.addEventListener('click', function () { accion(b.dataset.accion); });
});
$('btnAgregar').addEventListener('click', agregarPorCodigo);
$('codigo').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); agregarPorCodigo(); }
});

function accion(a) {
    if (ES_EXPRESS && (a === 'entrada' || a === 'salida')) {
        toast('La Caja Express no maneja efectivo.', true);
        return;
    }
    if (a === 'comun')     return abrirComun();
    if (a === 'buscar')    return abrirBuscar($('codigo').value.trim());
    if (a === 'entrada')   return abrirMov('entrada');
    if (a === 'salida')    return abrirMov('salida');
    if (a === 'pendiente') return abrirPendiente();
    if (a === 'borrar') {
        if (sel >= 0 && sel < carrito.length) quitar(sel);
        else toast('Selecciona una línea primero.', true);
        return;
    }
    if (a === 'eliminar') {
        if (!carrito.length) return;
        if (confirm('¿Eliminar toda la venta en curso?')) {
            vaciar(); toast('Venta eliminada.'); pintarEstado('Venta eliminada.', 'warn');
        }
    }
}

// ---------- Teclado (el corazón de la velocidad) ----------
// F12 y F1 los reserva el navegador y NO se pueden interceptar desde una
// página normal: por eso el POS se abre en modo kiosco/app (ver docs/POS_DISENO.md).
// (El + del numérico fue alternativa a F12 hasta que pasó a sumar cantidad.)
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { if (modalActivo) { e.preventDefault(); cerrarModal(); } return; }

    // Dentro de un modal actúan Esc y F2 (cobrar); en Cobrar, además, las
    // flechas para elegir la forma de pago y moverse entre campos sin mouse.
    if (modalActivo) {
        if (e.key === 'F2' && modalActivo === 'modalCobrar') { e.preventDefault(); cobrar(); return; }
        if (modalActivo === 'modalCobrar') {
            var activo = document.activeElement;
            var enCampo = activo && /^(INPUT|SELECT|TEXTAREA)$/.test(activo.tagName);
            // Un campo de texto recién enfocado (todo su contenido
            // seleccionado, como deja abrirModal()/elegirMedio() con "Pagó
            // con") todavía no se está "editando" — ahí las flechas siguen
            // cambiando la forma de pago. Apenas la vendedora escribe algo,
            // la selección se cierra y las flechas pasan a mover el cursor,
            // sin pisarle la edición del monto.
            var campoIntacto = enCampo && activo.selectionStart === 0 &&
                activo.selectionEnd === activo.value.length;
            if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && (!enCampo || campoIntacto)) {
                e.preventDefault();
                return cambiarMedioRelativo(e.key === 'ArrowRight' ? 1 : -1);
            }
            // Arriba/abajo recorren los campos del formulario cuando hay más
            // de uno (hoy solo el mixto: Efectivo ↔ Tarjeta). En los demás
            // casos (un solo campo, o el <select> de Fiado) se dejan las
            // flechas con su comportamiento normal del navegador.
            if ((e.key === 'ArrowUp' || e.key === 'ArrowDown') && medio === 'mixto' &&
                    (activo === $('mxEfectivo') || activo === $('mxTarjeta'))) {
                e.preventDefault();
                var otro = activo === $('mxEfectivo') ? $('mxTarjeta') : $('mxEfectivo');
                otro.focus(); otro.select();
            }
        }
        return;
    }

    if (e.key === 'F5') { e.preventDefault(); return; }   // no perder el carrito por error
    if (e.ctrlKey && (e.key === 'p' || e.key === 'P')) { e.preventDefault(); return accion('comun'); }

    switch (e.key) {
        case 'F10': e.preventDefault(); return accion('buscar');
        case 'F7':  e.preventDefault(); return accion('entrada');
        case 'F8':  e.preventDefault(); return accion('salida');
        case 'F6':  e.preventDefault(); return accion('pendiente');
        case 'F12': e.preventDefault(); return abrirCobrar();
        case 'Delete': e.preventDefault(); return accion('borrar');
        case 'ArrowUp':
            if (carrito.length) { e.preventDefault(); sel = Math.max(0, sel - 1); pintarCarrito(); mostrarFilaSel(true); }
            return;
        case 'ArrowDown':
            if (carrito.length) { e.preventDefault(); sel = Math.min(carrito.length - 1, sel + 1); pintarCarrito(); mostrarFilaSel(true); }
            return;
    }
    // "+" / "−" (teclado principal y numérico): cantidad de la línea seleccionada.
    // Solo con la pantalla "libre": sin Ctrl/Alt/Meta (Ctrl + / Ctrl − son el zoom
    // del navegador), sin el bloqueo por PIN y sin escribir en ningún campo. La
    // única excepción es el campo del código cuando está VACÍO (ahí vive el foco
    // siempre); si ya hay algo escrito/escaneado el +/− se escribe normal.
    // OJO: el + del numérico ya no cobra; se cobra con F12 o el botón Cobrar.
    if ((e.key === '+' || e.key === '-') && !e.ctrlKey && !e.altKey && !e.metaKey
            && !e.isComposing && carrito[sel] && $('cerrojo').hidden) {
        var t = e.target, ae = document.activeElement;
        var enCampo = function (el) {
            return el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName)) && el.id !== 'codigo';
        };
        var codigoVacio = !t || t.id !== 'codigo' || t.value === '';
        if (!enCampo(t) && !enCampo(ae) && codigoVacio) {
            e.preventDefault();
            return cambiarCantidad(e.key === '+' ? 1 : -1);
        }
    }
});

// El foco vuelve siempre al campo de código: el lector "teclea" ahí.
// (summary/.menu-pop quedan afuera: son el menú "Opciones", ver más abajo)
document.addEventListener('click', function (e) {
    if (modalActivo) return;
    if (e.target.closest('button, a, input, .pos-tabla, summary, .menu-pop')) return;
    focoCodigoSinTeclado();
});

// La vendedora tocó el campo de código a propósito (con el dedo): ahí sí se
// quiere el teclado en pantalla para escribir un código a mano. Fuera de
// Caja Express celular vertical, focoCodigoConTeclado() no hace nada (ver
// su propio comentario) porque el campo nunca estuvo en inputmode="none".
$('codigo').addEventListener('touchstart', focoCodigoConTeclado, { passive: true });
$('codigo').addEventListener('mousedown', focoCodigoConTeclado);

// Menú "Opciones" (Bloquear/Caja/Salir): se cierra solo al hacer clic afuera,
// mismo patrón ya usado en productos.php (un <details> no lo hace por su cuenta).
(function () {
    var menu = document.querySelector('.pos-opciones');
    if (!menu) return;
    document.addEventListener('click', function (e) {
        if (menu.open && !menu.contains(e.target)) menu.open = false;
    });
})();

// Aviso al salir con una venta a medias o tickets sin cobrar.
window.addEventListener('beforeunload', function (e) {
    if (carrito.length || espera.length || pendientes > 0) { e.preventDefault(); e.returnValue = ''; }
});


// ================= Cerrojo de la caja =================
// Valida el PIN en el propio equipo (SHA-256 de "pin:usuario_id"), igual que
// lo calcula PHP, para que funcione SIN INTERNET. Es un cerrojo local — el
// equivalente al bloqueo de pantalla del celular — no seguridad fuerte.

var PIN_HASH = <?= json_encode($pinHash) ?>;
var USUARIO_ID = <?= (int)$usuario['id'] ?>;
var CSRF_TOKEN = <?= json_encode($csrfToken) ?>;

function huellaPin(pin) {
    var datos = new TextEncoder().encode(pin + ':' + USUARIO_ID);
    return crypto.subtle.digest('SHA-256', datos).then(function (buf) {
        return Array.prototype.map.call(new Uint8Array(buf), function (b) {
            return b.toString(16).padStart(2, '0');
        }).join('');
    });
}

function bloquear() {
    if (!PIN_HASH) return;
    $('cerrojo').hidden = false;
    $('cerrojoPin').value = '';
    $('cerrojoErr').hidden = true;
    setTimeout(function () { $('cerrojoPin').focus(); }, 50);
}

function desbloquear() {
    var pin = $('cerrojoPin').value.trim();
    if (!pin) return;
    huellaPin(pin).then(function (h) {
        if (h === PIN_HASH) {
            $('cerrojo').hidden = true;
            focoCodigoSinTeclado();
        } else {
            $('cerrojoErr').textContent = 'PIN incorrecto.';
            $('cerrojoErr').hidden = false;
            $('cerrojoPin').value = '';
            $('cerrojoPin').focus();
        }
    }).catch(function () {
        // Si el navegador no puede calcular la huella, no se deja a la
        // vendedora encerrada: se abre la caja igual.
        $('cerrojo').hidden = true;
    });
}

$('btnDesbloquear').addEventListener('click', desbloquear);
$('cerrojoPin').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); desbloquear(); }
});
if ($('btnBloquear')) $('btnBloquear').addEventListener('click', bloquear);
if (PIN_HASH) bloquear();      // arranca bloqueada

// ---------- Instalable y aviso de conexión ----------
// El service worker guarda la pantalla y el CSS para que la caja abra aunque
// no haya internet. Vender sin conexión llega en el paso 3C.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', function () {
        navigator.serviceWorker.register('sw.js').catch(function () {
            // Sin service worker la caja funciona igual, solo que necesita
            // internet para abrir. No vale la pena molestar al vendedor.
        });
    });
}

function pintarConexion() {
    var el = $('posConexion');
    el.hidden = navigator.onLine;
    pintarEstadoCatalogo();
    pintarEstadoSync();
}

/** Indicador de conexión/sincronización del lado derecho de la barra de estado.
 *  Reutiliza las mismas señales que ya maneja el POS (navigator.onLine, la
 *  cola de ventas sin subir y la bandera de sincronización en curso) — no
 *  agrega ningún llamado nuevo al servidor. */
function pintarEstadoSync() {
    var el = $('posEstadoSync'), clase, texto;
    if (sincronizando) {
        clase = 'pes-sync'; texto = 'Sincronizando ventas...';
    } else if (!navigator.onLine) {
        clase = 'pes-off'; texto = 'Sin conexión';
    } else if (pendientes > 0) {
        clase = 'pes-pend';
        texto = pendientes === 1 ? '1 venta pendiente' : pendientes + ' ventas pendientes';
    } else {
        clase = 'pes-ok'; texto = 'Conectado';
    }
    el.className = 'pos-estado-sync ' + clase;
    $('posSyncTxt').textContent = texto;
}

/** Reloj digital de la barra de estado (24 horas, HH:MM:SS). */
function pintarReloj() {
    var d = new Date();
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    $('posReloj').textContent = pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
}
pintarReloj();
setInterval(pintarReloj, 1000);

// Al arrancar: primero lo guardado (instantáneo), y en paralelo se busca si
// hay algo nuevo. Así la caja abre al toque incluso sin internet.
function iniciarCatalogo() {
    cargarCatalogoLocal().then(function (lista) {
        indexarCatalogo(lista);
        return leerMeta('fecha');
    }).then(function (f) {
        if (f) catalogoFecha = new Date(f);
        return leerMeta('ultima_comprobacion');
    }).then(function (u) {
        if (u) catalogoUltimaComprobacion = new Date(u);
        pintarEstadoCatalogo();
        return sincronizarCatalogo();
    }).then(function (cambio) {
        if (cambio) pintarCarrito();   // los precios pueden haber cambiado
    }).catch(function () { /* la caja funciona igual con lo que tenga */ });
}
iniciarCatalogo();
// Comprobación periódica cada 5 minutos, en segundo plano -- no descarga
// nada si el servidor dice que no hubo cambios (ver sincronizarCatalogo).
setInterval(sincronizarCatalogo, 300000);
consultarAvisos();
iniciarTema();
window.addEventListener('online', function () {
    pintarConexion();
    toast('Conexión restablecida.');
    sincronizarCola();          // sube lo que haya quedado pendiente
    sincronizarCatalogo().then(function (c) { if (c) pintarCarrito(); });
    consultarAvisos();
    reintentarTemaPendiente();
});
window.addEventListener('offline', function () { pintarConexion(); toast('Se cayó internet.', true); });
pintarConexion();

// Recupera lo que hubiera quedado a medias y sube la cola pendiente.
restaurarCarrito();
contarPendientes().then(function (n) { if (n > 0) sincronizarCola(); });
// Reintento periódico: si internet vuelve sin disparar el evento 'online'
// (pasa con wifi inestable), igual se sube la cola.
setInterval(function () { if (pendientes > 0) sincronizarCola(); }, 45000);
// Mismo criterio para un cambio de tema que haya quedado sin confirmar.
setInterval(reintentarTemaPendiente, 45000);

pintarCarrito();   // pinta también las pestañas y el título del ticket

// ================= Escáner de código de barras por cámara =================
// Caja Express en celular vertical únicamente (#btnEscanearCamara es
// invisible/inalcanzable en cualquier otro caso -- ver assets/estilo.css).
// Híbrido BarcodeDetector nativo / ZXing de respaldo, mismo patrón ya
// probado en app/views/catalogo/index.php ("Consultar Catálogo"), pero acá
// la cámara queda ABIERTA para escanear varios productos seguidos (ahí se
// cierra apenas lee uno). Etapa 2: solo detecta y muestra el código en
// pantalla -- todavía no toca el carrito (eso es la Etapa 3).
var posScannerPanel = $('posScanner'), posScannerVideo = $('posScannerVideo'),
    posScannerMarco = $('posScannerMarco'), posScannerEstado = $('posScannerEstado'),
    posScannerCanvas = $('posScannerCanvas');
var FORMATOS_BARRAS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'itf'];
var sc = { stream: null, reader: null, raf: null, detector: null, activo: false, ctx: null };

function posScanSetEstado(t) { posScannerEstado.textContent = t; }

function posScanRecorteDisponible() {
    return posScannerVideo.videoWidth > 0 && posScannerVideo.videoHeight > 0;
}
/** Recorta el frame a la zona del recuadro guía (mismo 78% x 32% centrado
 *  que dibuja .pos-scanner-marco en estilo.css -- si se ajusta uno, ajustar
 *  el otro) -- más preciso que pasarle el video completo al detector. */
function posScanDibujarRecorte() {
    var vw = posScannerVideo.videoWidth, vh = posScannerVideo.videoHeight;
    var cw = Math.round(vw * 0.78), ch = Math.round(vh * 0.32);
    var cx = Math.round((vw - cw) / 2), cy = Math.round((vh - ch) / 2);
    posScannerCanvas.width = cw; posScannerCanvas.height = ch;
    if (!sc.ctx) sc.ctx = posScannerCanvas.getContext('2d');
    sc.ctx.drawImage(posScannerVideo, cx, cy, cw, ch, 0, 0, cw, ch);
}

function posScanElegirBackend() {
    if (!('BarcodeDetector' in window)) return Promise.resolve(false);
    return BarcodeDetector.getSupportedFormats().then(function (soportados) {
        var utiles = FORMATOS_BARRAS.filter(function (f) { return soportados.indexOf(f) >= 0; });
        if (!utiles.length) return false;   // el navegador no soporta ninguno de los que usamos
        sc.detector = new BarcodeDetector({ formats: utiles });
        return true;
    }).catch(function () { return false; });
}

function posScanLoopNativo() {
    if (!sc.activo) return;
    if (posScanRecorteDisponible()) {
        posScanDibujarRecorte();
        sc.detector.detect(posScannerCanvas).then(function (codigos) {
            if (codigos && codigos.length) posScanOnLectura(codigos[0].rawValue);
            else posScanOnSinLectura();
        }).catch(function () { posScanOnSinLectura(); });
    }
    sc.raf = requestAnimationFrame(posScanLoopNativo);
}

function posScanIniciarNativo() {
    return navigator.mediaDevices.getUserMedia({
        video: { facingMode: 'environment', focusMode: 'continuous' }
    }).then(function (stream) {
        sc.stream = stream;
        posScannerVideo.srcObject = stream;
        return Promise.resolve(posScannerVideo.play());
    }).then(function () {
        sc.activo = true;
        posScanSetEstado('Apunta al código de barras');
        posScanLoopNativo();
    });
}

function posScanCargarZxing() {
    if (window.ZXing) return Promise.resolve();
    return new Promise(function (resolve, reject) {
        var s = document.createElement('script');
        s.src = 'assets/zxing.min.js';
        s.onload = resolve;
        s.onerror = function () { reject(new Error('No se pudo cargar el lector.')); };
        document.head.appendChild(s);
    });
}

function posScanIniciarZxing() {
    return posScanCargarZxing().then(function () {
        sc.reader = new ZXing.BrowserMultiFormatReader();
        return sc.reader.listVideoInputDevices();
    }).then(function (devs) {
        var trasera = devs.filter(function (d) { return /back|rear|environ|tras/i.test(d.label); })[0]
                    || devs[devs.length - 1];
        // "return" es importante: así, si getUserMedia falla acá adentro (ej.
        // permiso denegado), el rechazo llega al .catch() de abrirScanner()
        // en vez de quedar como una promesa sin capturar.
        return sc.reader.decodeFromVideoDevice(trasera ? trasera.deviceId : undefined, posScannerVideo, function (resultado) {
            if (!sc.activo) return;
            if (resultado) posScanOnLectura(resultado.getText());
            else posScanOnSinLectura();   // ZXing llama el callback en cada intento, acierte o no
        }).then(function () {
            sc.activo = true;
            posScanSetEstado('Apunta al código de barras');
        });
    });
}

function posScanIniciarCamara() {
    if (!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) {
        return Promise.reject(new Error('Este navegador no permite usar la cámara.'));
    }
    return posScanElegirBackend().then(function (usarNativo) {
        return usarNativo ? posScanIniciarNativo() : posScanIniciarZxing();
    });
}

// --- Anti-duplicados: confirmar con 2 lecturas iguales seguidas, bloquear
//     el código ya agregado mientras siga realmente presente (combinando
//     "no coincide" + un mínimo de tiempo real sin verlo, no un timer ciego
//     -- ver el plan), e integrar con el carrito real (agregarPorCodigo). ---
var UMBRAL_AUSENCIA_MS = 850;   // 700-1000ms acordado; ajustable según pruebas reales
var CONFIRMAR_LECTURAS = 2;     // 2 lecturas consecutivas iguales para confirmar
var dup = {
    candidato: null, candidatoCuenta: 0,
    bloqueado: null, bloqueadoUltimaVista: 0,
    procesando: false
};
var scanController = null;   // AbortController de la sesión de cámara actual
var scanAudio = null;        // AudioContext de la sesión de cámara actual (ver abrirScanner)

/** Un solo punto de entrada para cada intento de lectura, haya código o no
 *  (lo llaman tanto posScanOnLectura como posScanOnSinLectura) -- así el
 *  colchón de ausencia de "bloqueado" se calcula siempre igual, venga la
 *  lectura del detector nativo o de ZXing. */
function posScanTick(codigo) {
    // El modal "Modificar cantidad" pausa el reconocimiento mientras está
    // abierto (ver abrirModalCantidad()/cerrarModal()) -- sin este corte, una
    // lectura confirmada ahí abajo podría agregar un producto mientras la
    // vendedora está corrigiendo la cantidad de otro.
    if (scanPausado) { dup.candidato = null; dup.candidatoCuenta = 0; return; }
    if (dup.bloqueado) {
        if (codigo === dup.bloqueado) {
            dup.bloqueadoUltimaVista = Date.now();   // sigue ahí: refresca el colchón
        } else if (Date.now() - dup.bloqueadoUltimaVista >= UMBRAL_AUSENCIA_MS) {
            dup.bloqueado = null;                    // de verdad dejó de verse: libera
        }
    }
    if (!codigo || dup.procesando || codigo === dup.bloqueado) {
        dup.candidato = null; dup.candidatoCuenta = 0;
        return;
    }
    if (codigo === dup.candidato) dup.candidatoCuenta++;
    else { dup.candidato = codigo; dup.candidatoCuenta = 1; }
    if (dup.candidatoCuenta >= CONFIRMAR_LECTURAS) posScanConfirmar(codigo);
}
function posScanOnLectura(codigo) { posScanTick(String(codigo || '').trim() || null); }
function posScanOnSinLectura() { posScanTick(null); }

/** Confirmado (2 lecturas iguales): agrega de verdad al carrito reutilizando
 *  agregarPorCodigo() tal cual -- ninguna lógica de carrito/precios/promos
 *  se duplica acá. El éxito (sonido/vibración/recuadro verde, Etapa 4) solo
 *  se dispara si `res.ok` es real, nunca antes. */
function posScanConfirmar(codigo) {
    dup.procesando = true;
    dup.candidato = null; dup.candidatoCuenta = 0;
    $('codigo').value = codigo;
    agregarPorCodigo({ señal: scanController ? scanController.signal : undefined }).then(function (res) {
        dup.procesando = false;
        if (res.motivo === 'cancelado') return;   // la cámara ya se cerró / se iba a cobrar: no hacer nada más
        dup.bloqueado = codigo;
        dup.bloqueadoUltimaVista = Date.now();
        if (res.ok) posScanConfirmarExito(res.producto);
        else if (res.motivo === 'no_encontrado' || res.motivo === 'ambiguo') posScanConfirmarNoEncontrado(codigo);
        // 'error': ya se mostró su propio toast desde agregarPorCodigo(); acá no se repite nada más.
    });
}

/** Beep corto con Web Audio (sin pedir permiso de micrófono) -- mismo
 *  recurso que ya usa el escáner de Catálogo, con distinta frecuencia/
 *  duración según el resultado para que se distingan de oído. Reusa el
 *  AudioContext creado en abrirScanner() (dentro del clic real del
 *  vendedor): uno nuevo creado fuera de ese gesto puede quedar
 *  "suspendido" por el navegador y no sonar -- eso era lo que fallaba. */
function posScanBeep(frecuencia, duracionMs) {
    try {
        if (!scanAudio) return;
        if (scanAudio.state === 'suspended') scanAudio.resume();
        var o = scanAudio.createOscillator(), g = scanAudio.createGain();
        o.frequency.value = frecuencia; o.connect(g); g.connect(scanAudio.destination); g.gain.value = 0.08;
        o.start(); setTimeout(function () { try { o.stop(); } catch (e) {} }, duracionMs);
    } catch (e) {}
}

function posScanConfirmarExito(producto) {
    if (navigator.vibrate) navigator.vibrate(80);
    posScanBeep(880, 120);   // tono agudo corto: éxito (sin cambios)
    posScannerMarco.classList.remove('pos-scanner-error');
    posScannerMarco.classList.add('pos-scanner-ok');
    posScanSetEstado('Agregado: ' + producto.nombre + (producto.precio_unitario != null ? ' · ' + clp(producto.precio_unitario) : ''));
    setTimeout(function () {
        posScannerMarco.classList.remove('pos-scanner-ok');
        if (sc.activo) posScanSetEstado('Apunta al código de barras');
    }, 900);
}
function posScanConfirmarNoEncontrado(codigo) {
    // Dos pitidos cortos y graves (distintos del tono agudo de éxito) para
    // que se note incluso sin mirar la pantalla. No se repite en bucle: el
    // mismo bloqueo anti-duplicados (dup.bloqueado) que ya existía impide
    // volver a confirmar este código mientras siga frente a la cámara.
    posScanBeep(330, 90);
    setTimeout(function () { posScanBeep(330, 90); }, 150);
    posScannerMarco.classList.remove('pos-scanner-ok');
    posScannerMarco.classList.add('pos-scanner-error');
    posScanSetEstado('Producto no encontrado · ' + codigo);
    setTimeout(function () {
        posScannerMarco.classList.remove('pos-scanner-error');
        if (sc.activo) posScanSetEstado('Apunta al código de barras');
    }, 1200);
}

/** Traduce los errores típicos de getUserMedia a un mensaje claro en
 *  español -- el navegador los entrega en inglés (DOMException.message). */
function posScanMensajeError(e) {
    var nombre = e && e.name;
    if (nombre === 'NotAllowedError') return 'Permiso de cámara denegado. Habilita el acceso a la cámara desde tu navegador.';
    if (nombre === 'NotFoundError') return 'No se encontró ninguna cámara en este dispositivo.';
    if (nombre === 'NotReadableError') return 'La cámara está siendo usada por otra aplicación.';
    if (nombre === 'OverconstrainedError') return 'No se pudo configurar la cámara trasera de este dispositivo.';
    if (nombre === 'SecurityError') return 'El acceso a la cámara requiere una conexión segura (HTTPS).';
    return (e && e.message) ? e.message : 'Error desconocido.';
}

function abrirScanner() {
    scanController = (typeof AbortController !== 'undefined') ? new AbortController() : null;
    dup.candidato = null; dup.candidatoCuenta = 0; dup.bloqueado = null; dup.procesando = false;
    // Contexto de audio creado AQUÍ (dentro del clic real del vendedor) y
    // reutilizado para todos los pitidos de esta sesión de cámara: creado
    // fuera de un gesto de usuario, el navegador puede dejarlo "suspendido"
    // y el pitido no suena -- es lo que reportó el dueño con "no encontrado".
    try { scanAudio = new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { scanAudio = null; }
    document.body.classList.add('scanner-activo');
    posScannerPanel.hidden = false;
    posScanSetEstado('Iniciando cámara…');
    posScanIniciarCamara().catch(function (e) {
        posScanSetEstado('No se pudo abrir la cámara. ' + posScanMensajeError(e));
    });
}

function cerrarScanner() {
    if (!sc.activo && posScannerPanel.hidden) return;
    sc.activo = false;
    if (sc.raf) { cancelAnimationFrame(sc.raf); sc.raf = null; }
    if (sc.reader) { try { sc.reader.reset(); } catch (e) {} sc.reader = null; }
    if (sc.stream) { sc.stream.getTracks().forEach(function (t) { t.stop(); }); sc.stream = null; }
    sc.detector = null;
    // Cancela de verdad cualquier búsqueda al servidor que hubiera quedado
    // pendiente (ver agregarPorCodigo()/api() más arriba) -- así es imposible
    // que algo se agregue al carrito después de cerrar la cámara o de
    // presionar Cobrar.
    if (scanController) { scanController.abort(); scanController = null; }
    if (scanAudio) { try { scanAudio.close(); } catch (e) {} scanAudio = null; }
    dup.candidato = null; dup.candidatoCuenta = 0; dup.bloqueado = null; dup.procesando = false;
    // El escáner usa este mismo campo para reutilizar agregarPorCodigo() --
    // si quedó un código a medio procesar (cancelado o con error), se limpia
    // acá para no dejarlo pegado al siguiente tecleo manual o lectura física.
    $('codigo').value = '';
    posScannerPanel.hidden = true;
    document.body.classList.remove('scanner-activo');
    posScannerMarco.classList.remove('pos-scanner-ok', 'pos-scanner-error');
    // El campo de código estaba oculto (dentro de .pos-barra, display:none
    // mientras "scanner-activo") y por lo tanto sin foco -- se lo devolvemos
    // ahora que ya es visible de nuevo, sin abrir el teclado.
    focoCodigoSinTeclado();
}

$('btnEscanearCamara').addEventListener('click', abrirScanner);
$('btnCerrarScanner').addEventListener('click', cerrarScanner);
$('btnIrCaja').addEventListener('click', cerrarScanner);
$('btnSalir').addEventListener('click', cerrarScanner);
document.addEventListener('visibilitychange', function () { if (document.hidden) cerrarScanner(); });
window.addEventListener('pagehide', cerrarScanner);
var posScanMQLandscape = window.matchMedia('(orientation: landscape)');
(posScanMQLandscape.addEventListener ? posScanMQLandscape.addEventListener.bind(posScanMQLandscape)
    : posScanMQLandscape.addListener.bind(posScanMQLandscape))('change', function (e) {
    if (e.matches) cerrarScanner();
});

// Foco inicial del campo de código (reemplaza el atributo "autofocus" que
// tenía el <input>, retirado para que este mismo camino -- con inputmode
// dinámico en Caja Express celular vertical -- decida si corresponde abrir
// el teclado o no; fuera de ese caso se enfoca igual que antes).
focoCodigoSinTeclado();
})();
</script>
<?php $jsRepoV = @filemtime(dirname(__DIR__, 3) . '/assets/reposicion_notificaciones.js') ?: time(); ?>
<script src="assets/reposicion_notificaciones.js?v=<?= $jsRepoV ?>"></script>
</body>
</html>
