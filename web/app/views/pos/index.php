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
<link rel="stylesheet" href="assets/reportes.css?v=<?= @filemtime($rutaWeb . '/assets/reportes.css') ?>">
<link rel="stylesheet" href="assets/pos-cobrar.css?v=<?= @filemtime($rutaWeb . '/assets/pos-cobrar.css') ?>">
<!-- La caja se puede "instalar" como aplicación: abre en su propia ventana,
     sin barra de direcciones. Ver docs/INSTALAR_POS.md -->
<link rel="manifest" href="manifest.webmanifest">
<meta name="theme-color" content="#0d9488">
<link rel="icon" type="image/svg+xml" href="assets/pos-icono.svg">
<script>window.AVISO_SALIDA = <?= json_encode($estadoSalida) ?>;</script>
<script src="assets/aviso_salida.js?v=<?= @filemtime($rutaWeb . '/assets/aviso_salida.js') ?>"></script>
<!-- Cola de ventas sin subir + comunicación con el servidor (compartido con
     caja.php). Va DENTRO de la página, no como archivo aparte: así la copia que
     se abre sin internet nunca puede quedar sin esta pieza. -->
<script>
<?php readfile($rutaWeb . '/assets/pos-pendientes.js'); ?>
</script>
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
                <?php /* Oculto hasta que cargue assets/reportes.js: si ese archivo falla, el POS sigue igual. */ ?>
                <?php if (puede($usuario, 'reportes_crear')): ?>
                <button type="button" class="menu-item" id="btnReportes" hidden><?= icono('reportes') ?> Reportes y sugerencias</button>
                <?php endif; ?>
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
        <!-- Los tres indicadores: el catálogo y las ventas pendientes solo existen
             en pantalla cuando hay algo que atender; ocultos no ocupan espacio.
             Ver web/CLAUDE.md "Indicadores del POS". -->
        <button type="button" class="pos-aviso-est" id="avisoCatalogo" hidden></button>
        <button type="button" class="pos-aviso-est" id="posPendientes" hidden></button>
        <span class="pos-estado-sync pes-ok" id="posEstadoSync" role="status">
            <span class="pes-punto"></span>
            <span id="posSyncTxt">Conectado</span><span class="pes-largo" id="posSyncLargo"></span>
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

<!-- Cobrar (ver CLAUDE.md, "Ventana Cobrar"): la dibuja assets/pos-cobrar.js. No usa
     la clase .pos-modal a propósito: tiene su propio estilo, el de Reportes. -->
<section class="cob rp-dialogo" id="modalCobrar" role="dialog" aria-modal="true" aria-labelledby="cobTitulo" hidden>
    <div class="rp-dialogo-cab"><h2 id="cobTitulo">Cobrar</h2><button type="button" class="cob-x" id="cobX" aria-label="Cerrar la ventana de cobro" title="Cerrar">×</button></div>
    <div class="cob-total" id="cobTotal"></div>
    <div class="cob-medios" id="cobMedios" role="radiogroup" aria-label="Forma de pago"></div>
    <div class="cob-cuerpo">
        <div class="cob-iva" id="cobIva" role="radiogroup" aria-label="Condición de la venta"></div>

        <div class="cob-dos" id="cobBEfectivo">
            <div class="rp-campo"><label class="rp-lbl" for="cobPago">Pagó con</label><span class="cob-monto"><span>$</span><input id="cobPago" type="text" inputmode="numeric" autocomplete="off"></span></div>
            <div class="rp-campo" id="cobCajaCambio"><span class="rp-lbl" id="cobLblCambio">Su cambio</span><output class="cob-cambio" id="cobCambio" for="cobPago"></output></div>
        </div>

        <div id="cobBMixto" class="cob-cuerpo">
            <div class="cob-dos">
                <div class="rp-campo" data-m="efectivo"><label class="rp-lbl cob-lbl-ic" for="cobMxE"><i data-ic="efectivo"></i>Efectivo</label><span class="cob-monto"><span>$</span><input id="cobMxE" type="text" inputmode="numeric" autocomplete="off" placeholder="0"></span></div>
                <div class="rp-campo" data-m="tarjeta"><label class="rp-lbl cob-lbl-ic" for="cobMxT"><i data-ic="tarjeta"></i>Tarjeta</label><span class="cob-monto"><span>$</span><input id="cobMxT" type="text" inputmode="numeric" autocomplete="off" placeholder="0"></span></div>
            </div>
            <div class="cob-reparto"><div class="cob-barra" aria-hidden="true"><i id="cobBaE"></i><i id="cobBaT"></i></div><div class="cob-resto" id="cobResto" aria-live="polite"></div></div>
        </div>

        <div id="cobBFiado" class="cob-cuerpo">
            <div class="rp-campo" id="cobBuscador"><label class="rp-lbl" for="cobBusca">¿A quién se le fía?</label><span class="cob-buscar"><i data-ic="buscar"></i><input id="cobBusca" type="text" autocomplete="off" placeholder="Escribe el nombre"></span></div>
            <div class="cob-clientes" id="cobClientes"></div>
            <div class="cob-cliente" id="cobElegido"></div>
        </div>

        <div id="cobBMaquina" class="cob-maq-fila">
            <div class="rp-campo"><label class="rp-lbl" for="cobMaq" id="cobLblMaq">Máquina</label><select id="cobMaq"></select></div>
            <button type="button" class="rp-btn cob-verificar" id="cobEnviarMx"></button>
        </div>

        <div id="cobInfo" class="cob-cuerpo" aria-live="polite"></div>
        <div class="aviso-err" id="cobErr" role="alert"></div>
    </div>
    <div class="cob-pie" id="cobPie"></div>
</section>

<!-- Producto común -->
<section class="pos-modal pos-modal-comun" id="modalComun" hidden aria-label="Producto común">
    <h2>Producto común</h2>
    <p class="pos-modal-ayuda">Para productos sin código de barras.</p>
    <label for="comunNombre">Descripción (opcional)</label>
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
<!-- Ventas pendientes de sincronización o que requieren revisión -->
<section class="pos-modal pos-modal-pendientes" id="modalPendientesSync" hidden aria-label="Ventas pendientes">
    <h2>Ventas pendientes</h2>
    <p class="pv-intro" id="pvIntro"></p>
    <div class="pv-lista" id="pvLista"></div>
    <div class="pos-modal-btns">
        <button type="button" class="btn gris" data-cerrar>Cerrar (Esc)</button>
        <a class="btn gris" id="pvAuditoria" href="configuracion_auditoria.php?tab=pendientes" hidden>Revisar en Auditoría</a>
        <button type="button" class="btn verde" id="pvReintentar">Reintentar ahora</button>
    </div>
</section>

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

<!-- Confirmaciones de Cobrar: una capa propia ENCIMA de esa ventana, que sigue
     actualizándose detrás (si el pago se resuelve, esta se cierra sola). -->
<div class="cob-conf-fondo" id="cobConfFondo" hidden></div>
<div class="cob cob-conf rp-dialogo" id="cobConf" role="alertdialog" aria-modal="true" aria-labelledby="cobConfT" hidden>
    <div class="cob-seg-ic c-ambar" data-ic="alerta"></div>
    <h3 id="cobConfT"></h3><p><b id="cobConfDatos"></b></p><p id="cobConfTexto"></p>
    <div class="cob-dos"><button type="button" class="rp-btn" id="cobConfNo"></button><button type="button" class="rp-btn si" id="cobConfSi"></button></div>
</div>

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
var ticketNum = 1;         // número del ticket en curso (solo visual, como Eleventa)
var ticketEtiqueta = '';   // nombre del ticket en curso, si vino de "F6 Pendiente" o de retomar uno con nombre
var cambiandoTicket = false;  // true mientras se aparca el carrito activo y se abre otro (evita doble clic)
var clientes = null;       // clientes de fiado (se cargan al elegir Fiado o Mixto)
// Identidad de la venta en curso: nace con el primer producto y se conserva en
// todos los reintentos de cobrarla, así el servidor nunca la registra dos veces.
// No es la referencia del cobro en la máquina: cada envío usa la suya.
var ventaUuidActual = null;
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

var P = window.MMPendientes;   // cola de ventas + red (assets/pos-pendientes.js)
var abrirDB = P.abrirDB;
var catalogo = [];          // productos en memoria (búsqueda instantánea)
var porCodigo = {};         // índice código -> producto
var porId = {};             // índice producto_id -> producto
var catalogoFecha = null;   // cuándo se bajó esta copia

/** Abre la base local, ejecuta `fn(transacción)` y la cierra. Se resuelve con lo
 *  que deje `fn` en el objeto que recibe, cuando todo quedó escrito. */
function enBase(almacenes, modo, fn) {
    return abrirDB().then(function (db) {
        return new Promise(function (ok, err) {
            var t = db.transaction(almacenes, modo), res = {};
            t.oncomplete = function () { db.close(); ok(res); };
            t.onerror = t.onabort = function () { db.close(); err(t.error || new Error('Base local')); };
            fn(t, res);
        });
    });
}

/** Lee un valor suelto del almacén 'meta'. */
function leerMeta(clave) {
    return enBase('meta', 'readonly', function (t, res) {
        var p = t.objectStore('meta').get(clave);
        p.onsuccess = function () { res.v = p.result ? p.result.v : null; };
    }).then(function (r) { return r.v; }).catch(function () { return null; });
}

function guardarMeta(clave, valor) {
    return enBase('meta', 'readwrite', function (t) {
        t.objectStore('meta').put({ k: clave, v: valor });
    }).then(function () { return true; }).catch(function () { return false; });
}

// ---------- La copia del catálogo en este equipo ----------
// 'cat_estado' = { firma, fecha, instalacion }: describe EXACTAMENTE los productos
// guardados, porque los dos se escriben en la misma transacción (o todo o nada).
// 'cat_promos_<negocio>' = { promos, ts }: ts es la última comprobación válida
// con el servidor hecha por cualquier pestaña de ese negocio.
var firmaCatalogo = null;                       // firma de lo que ESTA pestaña tiene en memoria
var catalogoUltimaComprobacion = null;          // Date de la última comprobación válida
var catalogoCargado = false;                    // ya se leyó la copia local (haya o no productos)
var CLAVE_PROMOS = 'cat_promos_<?= (int)$sesion['negocio_id'] ?>';
var CATALOGO_CADA = 60000;                      // comprobación periódica
var CATALOGO_VIGENCIA = 900000;                 // 15 min sin verificar = avisar
var CATALOGO_REINTENTOS = [10000, 30000, 60000];

/** Milisegundos desde la última comprobación válida. */
function edadCatalogo() {
    var e = catalogoUltimaComprobacion ? Date.now() - catalogoUltimaComprobacion.getTime() : Infinity;
    return e < 0 ? Infinity : e;      // atrasaron el reloj del equipo: no se confía en esa hora
}

/** Reemplaza productos y su descripción de una sola vez. */
function guardarCatalogo(productos, estado) {
    return enBase(['productos', 'meta'], 'readwrite', function (t) {
        var st = t.objectStore('productos');
        st.clear();
        productos.forEach(function (p) { st.put(p); });
        t.objectStore('meta').put({ k: 'cat_estado', v: estado });
    });
}

/** Lee productos + descripción, consistentes entre sí. `soloSi(estado)` permite
 *  no cargar los miles de productos si no hace falta. */
function leerCatalogoLocal(soloSi) {
    return enBase(['productos', 'meta'], 'readonly', function (t, res) {
        var m = t.objectStore('meta'), e = m.get('cat_estado'), pr = m.get(CLAVE_PROMOS);
        pr.onsuccess = function () { res.promos = pr.result ? pr.result.v : null; };
        e.onsuccess = function () {
            res.estado = e.result ? e.result.v : null;
            if (soloSi && !soloSi(res.estado)) return;
            var p = t.objectStore('productos').getAll();
            p.onsuccess = function () { res.productos = p.result || []; };
        };
    }).catch(function () { return {}; });
}

function claveCodigo(c) { return String(c).trim().toLowerCase(); }

function indexarCatalogo(lista) {
    catalogo = lista || [];
    porCodigo = {};
    porId = {};
    catalogo.forEach(function (p) {
        delete p.costo_unitario;      // copias de versiones anteriores lo traían
        delete p.proveedor;
        porCodigo[claveCodigo(p.codigo)] = p;
        porId[p.producto_id] = p;
    });
}

/** Lo que respondió el buscador del servidor es más nuevo que la copia local:
 *  se incorpora al toque, así escanear y F10 muestran siempre lo mismo. */
function incorporarProductos(lista) {
    var cambio = false;
    lista.forEach(function (p) {
        var v = porId[p.producto_id];
        if (v && v.precio_unitario === p.precio_unitario && v.nombre === p.nombre
            && String(v.codigo) === String(p.codigo) && v.departamento === p.departamento) return;
        cambio = true;
        if (v) {
            delete porCodigo[claveCodigo(v.codigo)];
            catalogo[catalogo.indexOf(v)] = p;
        } else {
            catalogo.push(p);
        }
        porId[p.producto_id] = p;
        porCodigo[claveCodigo(p.codigo)] = p;
    });
    if (cambio) { alCambiarCatalogo(); sincronizarCatalogo(true); }
}

/** Los precios o promociones cambiaron: el ticket NO se toca, solo se vuelve a
 *  pintar para mostrar el aviso en las líneas afectadas (ver avisoDeLinea()). */
function alCambiarCatalogo() {
    if (!carrito.length) return;
    var antes = carrito.filter(function (l) { return l._aviso; }).length;
    pintarCarrito();
    var ahora = carrito.filter(function (l) { return l._aviso; }).length;
    if (ahora > antes) pintarEstado('Cambió un producto de este ticket. Se mantiene su precio.', 'warn');
}

function aplicarPromos(nuevas) {
    if (!nuevas || JSON.stringify(nuevas) === JSON.stringify(promos)) return false;
    promos = nuevas;
    return true;
}

/** Toma de la base local lo que haya dejado otra pestaña, si es más nuevo. */
function tomarDeOtraPestana() {
    return leerCatalogoLocal(function (e) {
        return e && e.firma !== firmaCatalogo && (!catalogoFecha || new Date(e.fecha) > catalogoFecha);
    }).then(function (r) {
        var cambio = false;
        if (r.productos && r.productos.length) {
            indexarCatalogo(r.productos);
            firmaCatalogo = r.estado.firma;
            catalogoFecha = new Date(r.estado.fecha);
            cambio = true;
        }
        // Las promociones y la hora valen solo si describen el catálogo que
        // esta pestaña tiene en memoria.
        if (r.promos && r.estado && r.estado.firma === firmaCatalogo
            && (!catalogoUltimaComprobacion || r.promos.ts > catalogoUltimaComprobacion.getTime())) {
            cambio = aplicarPromos(r.promos.promos) || cambio;
            catalogoUltimaComprobacion = new Date(r.promos.ts);
        }
        if (cambio) alCambiarCatalogo();
        return cambio;
    });
}

/** ¿La descarga llegó entera y tiene sentido? */
function descargaValida(j, aceptarVacia) {
    if (!Array.isArray(j.productos) || !j.firma) return false;
    if (typeof j.total === 'number' && j.total !== j.productos.length) return false;
    if (!j.productos.length) return aceptarVacia || !catalogo.length;
    return j.productos.every(function (p) {
        return p && p.codigo !== undefined && p.codigo !== null && p.nombre && typeof p.precio_unitario === 'number';
    });
}

var consultandoCatalogo = false;   // candado: nunca dos consultas en vuelo
var catalogoFallos = 0;            // comprobaciones fallidas seguidas
var relojCatalogo = null;          // reintento programado
var canalCatalogo = 'BroadcastChannel' in window ? new BroadcastChannel('minimark-catalogo') : null;
if (canalCatalogo) canalCatalogo.onmessage = function () { tomarDeOtraPestana().then(pintarEstadoCatalogo); };

/**
 * Comprueba si el catálogo cambió y lo baja solo si corresponde: manda la firma
 * de lo que tiene en memoria y, si no cambió nada, no viaja ningún producto.
 * Corre en segundo plano y nunca interrumpe la venta: si falla, se sigue con la
 * última copia válida. Entre varias pestañas consulta una sola; las demás toman
 * el resultado. `forzar`: comprobar aunque se haya hecho recién.
 */
function sincronizarCatalogo(forzar) {
    if (consultandoCatalogo || !servidorDisponible()) return Promise.resolve(false);
    consultandoCatalogo = true;
    clearTimeout(relojCatalogo); relojCatalogo = null;
    var hace = edadCatalogo();
    // Si otra pestaña lleva mucho rato con el turno (quedó congelada), no se espera más.
    var trabajo = hace > 180000
        ? comprobarCatalogo(forzar)
        : P.conCandado('minimark-catalogo', function () { return comprobarCatalogo(forzar); }, true);
    return trabajo.then(function (cambio) {
        if (cambio !== null) catalogoFallos = 0;   // null = lo está haciendo otra pestaña
        return !!cambio;
    }).catch(function () {
        relojCatalogo = setTimeout(function () { relojCatalogo = null; sincronizarCatalogo(true); },
            CATALOGO_REINTENTOS[Math.min(catalogoFallos, CATALOGO_REINTENTOS.length - 1)]);
        catalogoFallos++;
        return false;
    }).then(function (cambio) {
        consultandoCatalogo = false;
        pintarEstadoCatalogo();
        return cambio;
    });
}

function comprobarCatalogo(forzar) {
    return tomarDeOtraPestana().then(function (cambio) {
        // Otra pestaña acaba de comprobar: su resultado vale también acá.
        if (!forzar && edadCatalogo() < CATALOGO_CADA) return cambio;
        return api('catalogo' + (firmaCatalogo ? '&firma=' + encodeURIComponent(firmaCatalogo) : ''), null, 'GET')
            .then(function (j) {
                return leerMeta('instalacion_id').then(function (guardada) {
                    // Servidor de otra instalación (otra base de datos): esta copia
                    // no sirve y se reemplaza entera, nunca se mezclan. Ver
                    // web/CLAUDE.md "Identificador de instalación".
                    var renovado = !!(guardada && j.instalacion_id && guardada !== j.instalacion_id);
                    if (!j.sin_cambios && !descargaValida(j, renovado)) {
                        throw P.crearError('servidor', 'La lista de productos llegó incompleta.', 200, j);
                    }
                    if (j.instalacion_id && guardada !== j.instalacion_id) guardarMeta('instalacion_id', j.instalacion_id);
                    if (renovado) pintarEstado('Se detectó una instalación distinta: se renovó el catálogo.', 'warn');
                    return aplicarCatalogo(j);
                });
            });
    });
}

function aplicarCatalogo(j) {
    var ahora = new Date(), cambio = false, guardado = Promise.resolve();
    if (!j.sin_cambios) {
        indexarCatalogo(j.productos);
        firmaCatalogo = j.firma;
        catalogoFecha = ahora;
        cambio = true;
        // Si no se puede guardar, igual se vende con lo que está en memoria y la
        // copia anterior del equipo queda intacta.
        guardado = guardarCatalogo(j.productos, { firma: j.firma, fecha: ahora.toISOString(), instalacion: j.instalacion_id })
            .catch(function () {});
    }
    cambio = aplicarPromos(j.promos) || cambio;
    catalogoUltimaComprobacion = ahora;
    if (typeof j.en_revision === 'number') { enRevision = j.en_revision; pintarPendientes(); }
    if (cambio) alCambiarCatalogo();
    return guardado.then(function () {
        return guardarMeta(CLAVE_PROMOS, { promos: promos, ts: ahora.getTime() });
    }).then(function () {
        if (canalCatalogo) canalCatalogo.postMessage('listo');
        return cambio;
    });
}

/** Busca en la copia local: por código exacto, o por nombre/código parcial. */
function buscarLocal(q) {
    q = String(q || '').trim();
    if (!q) return [];
    var t = q.toLowerCase(), out = [];
    if (porCodigo[t]) return [porCodigo[t]];
    for (var i = 0; i < catalogo.length && out.length < 20; i++) {
        var p = catalogo[i];
        if (claveCodigo(p.codigo).indexOf(t) === 0 || p.nombre.toLowerCase().indexOf(t) >= 0) {
            out.push(p);
        }
    }
    return out;
}

/** "14:30", o "ayer 14:30" / "27/12 14:30" si no es de hoy. */
function horaCorta(fecha) {
    function dos(n) { return (n < 10 ? '0' : '') + n; }
    var hoy = new Date(), h = dos(fecha.getHours()) + ':' + dos(fecha.getMinutes());
    if (fecha.toDateString() === hoy.toDateString()) return h;
    if (fecha.toDateString() === new Date(hoy.getTime() - 86400000).toDateString()) return 'ayer ' + h;
    return dos(fecha.getDate()) + '/' + dos(fecha.getMonth() + 1) + ' ' + h;
}

/** Indicador del catálogo: OCULTO mientras todo funcione (actualizado,
 *  comprobando o con un tropiezo momentáneo). Solo aparece si no hay lista de
 *  productos, o si pasaron más de 15 minutos sin poder verificarla estando
 *  conectados. Sin conexión lo cuenta el indicador de conexión, no este. */
function pintarEstadoCatalogo() {
    var el = $('avisoCatalogo'), clase = '', texto = '';
    var edad = edadCatalogo();
    if (catalogoCargado && !catalogo.length && (catalogoFallos > 0 || !servidorDisponible())) {
        clase = 'pae-rojo'; texto = 'Sin lista de productos';
    } else if (catalogoCargado && servidorDisponible() && edad > CATALOGO_VIGENCIA && catalogoFallos > 0) {
        clase = 'pae-amarillo'; texto = 'Precios sin verificar';
    }
    el.hidden = !texto;
    if (texto) {
        el.className = 'pos-aviso-est ' + clase;
        el.innerHTML = '<span class="pae-punto"></span><span>' + texto + '</span><span class="pae-accion">Reintentar</span>';
        el.title = catalogoUltimaComprobacion ? 'Última comprobación: ' + horaCorta(catalogoUltimaComprobacion) : 'Todavía no se ha podido descargar.';
    }
    pintarEstadoSync();
}
$('avisoCatalogo').addEventListener('click', function () {
    var b = $('avisoCatalogo');
    b.querySelector('.pae-accion').textContent = 'Comprobando...';
    comprobarServidor().then(function () { return sincronizarCatalogo(true); }).then(pintarEstadoCatalogo);
});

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
// Cobro con tarjeta por Mercado Pago Point (ver web/CLAUDE.md, "Mercado Pago
// Point"): si no está activo o no hay máquinas habilitadas, POINT_ACTIVO
// queda en false y Tarjeta sigue siendo cobro manual, sin nada de la máquina.
var HAY_CLIENTES_FIADO = <?= $hayClientesFiado ? 'true' : 'false' ?>;
var POINT_ACTIVO = <?= $pointActivo ? 'true' : 'false' ?>;
var POINT_TERMINALES = <?= json_encode($pointTerminales, JSON_UNESCAPED_UNICODE) ?>;
var POINT_PREDETERMINADA = <?= $pointPredeterminada !== null ? json_encode($pointPredeterminada) : 'null' ?>;
// Etapa 2 (efectivo + IVA seleccionable, ver web/CLAUDE.md "Mercado Pago
// Point"): interruptores independientes de POINT_ACTIVO (tarjeta) -- un
// negocio puede tener uno sin el otro. Comparten POINT_TERMINALES/
// POINT_PREDETERMINADA de arriba (las mismas máquinas).
var POINT_CASH_ACTIVO = <?= $pointCashActivo ? 'true' : 'false' ?>;
var IVA_SELECCIONABLE = <?= $pointIvaSeleccionable ? 'true' : 'false' ?>;
// Nombre de la caja (ver pantalla de seguimiento del cobro Point): mismo
// texto que ya muestra la cabecera del POS -- "Caja" como respaldo si no hay
// un nombre guardado para esta sesión.
var CAJA_NOMBRE = <?= json_encode($sesion['caja'] ?: 'Caja') ?>;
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
    if (consultandoAvisos || !servidorDisponible()) return;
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

// Dónde guarda su carrito ESTA pestaña. La primera usa 'carrito'; si se abre
// otra pestaña del POS a la vez, usa 'carrito2' y parte vacía. Antes las dos
// recuperaban el mismo ticket con la misma identidad: al cobrarlo en ambas, la
// segunda venta se confundía con un reintento de la primera y se perdía.
// null = todavía no se sabe (o es una tercera pestaña): no se guarda.
var claveCarrito = null;

/** Toma un lugar y lo conserva mientras la pestaña siga abierta. */
function tomarLugar(nombre) {
    return new Promise(function (ok) {
        navigator.locks.request(nombre, { ifAvailable: true }, function (candado) {
            ok(!!candado);
            return candado ? new Promise(function () {}) : null;   // no se suelta nunca
        }).catch(function () { ok(false); });
    });
}
function elegirClaveCarrito() {
    if (!navigator.locks) return Promise.resolve('carrito');
    return tomarLugar('minimark-pos-1').then(function (si) {
        if (si) return true;
        // Al recargar, la página anterior puede tardar un instante en soltarlo.
        return new Promise(function (ok) { setTimeout(ok, 400); })
            .then(function () { return tomarLugar('minimark-pos-1'); });
    }).then(function (si) {
        if (si) return 'carrito';
        return tomarLugar('minimark-pos-2').then(function (dos) { return dos ? 'carrito2' : null; });
    });
}

function guardarCarrito() {
    if (restaurando || !claveCarrito) return;
    // "uuid": la MISMA identidad de venta que ya usa Mercado Pago Point (ver
    // ventaUuidActual más abajo) -- sin esto, recargar la página mientras hay
    // un cobro con tarjeta pendiente en la máquina generaba una uuid nueva al
    // reabrir Cobrar, perdiendo el vínculo con ese cobro (quedaba "huérfano",
    // ver web/CLAUDE.md "Mercado Pago Point" -- recuperación de cobros
    // huérfanos, 2026-12-28).
    guardarMeta(claveCarrito, { items: carrito, ticket: ticketNum, orden: ticketOrden, blanco: blanco, uuid: ventaUuidActual, ts: Date.now() });
}

/** Deja una línea recuperada (de este PC o de un ticket en espera) como las de
 *  ahora: sin costo, y con la promoción que tenía cuando se agregó. */
function normalizarLinea(l) {
    delete l.costo_unitario;
    delete l.total_linea;
    if (l.promos === undefined) l.promos = candidatasPromo(l);
    return l;
}

function restaurarCarrito() {
    return elegirClaveCarrito().then(function (clave) {
        claveCarrito = clave;
        if (clave !== 'carrito') {
            if (carrito.length) guardarCarrito();
            return null;
        }
        return leerMeta('carrito').then(function (g) {
            if (g && g.items && g.items.length) return g;
            // Quedó algo de una segunda pestaña que ya se cerró: se rescata.
            return navigator.locks ? navigator.locks.query().then(function (q) {
                if ((q.held || []).some(function (l) { return l.name === 'minimark-pos-2'; })) return null;
                return leerMeta('carrito2').then(function (g2) {
                    return guardarMeta('carrito2', null).then(function () { return g2; });
                });
            }) : null;
        });
    }).then(function (g) {
        if (!g || !g.items || !g.items.length) { if (carrito.length) guardarCarrito(); return false; }
        // ¿Ese ticket ya se cobró sin conexión y está en la cola? (el navegador
        // se cerró justo después de cobrar): no se vuelve a ofrecer.
        return P.leer().catch(function () { return []; }).then(function (cola) {
            if (g.uuid && cola.some(function (v) { return v.uuid === g.uuid; })) {
                guardarCarrito();
                return false;
            }
            if (carrito.length) { guardarCarrito(); return false; }   // ya empezó a vender: no se le pisa el ticket
            restaurando = true;
            carrito = g.items.map(normalizarLinea);
            ticketNum = g.ticket || 1;
            // Si el respaldo es de antes de este cambio, no trae "orden"/"blanco":
            // se dejan los que ya se calcularon por defecto al cargar la página.
            if (g.orden != null) ticketOrden = g.orden;
            if (g.blanco !== undefined) blanco = g.blanco;
            ventaUuidActual = g.uuid || null;
            sel = carrito.length - 1;
            restaurando = false;
            pintarCarrito();
            toast('Se recuperó la venta que había quedado a medias.');
            return true;
        });
    }).catch(function () { restaurando = false; if (!claveCarrito) claveCarrito = 'carrito'; return false; });
}

// ================= Ventas sin internet =================
// Al cobrar sin conexión, la venta se guarda en una cola local y sube sola
// cuando vuelve internet. Cada una lleva su uuid: el servidor la registra una
// sola vez aunque se reenvíe (misma idempotencia que las facturas).

//
// La cola y sus reglas viven en assets/pos-pendientes.js (la comparte Caja): una
// venta sale de ahí solo cuando el servidor confirma que quedó registrada o
// resguardada, y una con problemas nunca detiene a las demás.

var pendientes = 0;          // ventas en este equipo que solo esperan subir
var pendientesRevisar = 0;   // ventas en este equipo que el servidor no pudo recibir
var enRevision = 0;          // ventas propias resguardadas en el servidor
var sincronizando = false;
var corteCola = '';          // por qué se detuvo la última subida (sesión vencida, caja cerrada)

/** Indicador de ventas pendientes: independiente de la conexión y del catálogo,
 *  visible solo cuando existe alguna. Rojo manda sobre amarillo. */
function pintarPendientes() {
    var b = $('posPendientes'), rev = pendientesRevisar + enRevision, texto = '';
    if (rev) texto = rev + (rev === 1 ? ' venta requiere revisión' : ' ventas requieren revisión');
    else if (pendientes) texto = pendientes + (pendientes === 1 ? ' venta pendiente' : ' ventas pendientes')
        + '<span class="pae-largo"> de sincronización</span>';
    b.hidden = !texto;
    if (texto) {
        b.className = 'pos-aviso-est ' + (rev ? 'pae-rojo' : 'pae-amarillo');
        b.innerHTML = '<span class="pae-punto"></span><span>' + texto + '</span>';
        b.title = 'Ver detalle';
    }
    if (modalActivo === 'modalPendientesSync') pintarDetallePendientes();
}

function contarPendientes() {
    return P.leer().then(function (c) {
        var r = P.resumen(c);
        pendientes = r.pendientes;
        pendientesRevisar = r.revisar;
        pintarPendientes();
        return r.total;
    }).catch(function () { return pendientes + pendientesRevisar; });   // no se pudo leer: se conserva lo último sabido
}

// Con ventas sin subir se puede ir igual a Caja: esa pantalla intenta subirlas
// y avisa antes de cerrar (ver caja/index.php). Lo que no se puede es salir del
// POS sin conexión, porque la otra página no abriría. Registrado primero (antes
// que los demás listeners de estos botones) y con stopImmediatePropagation()
// para que de verdad corte la navegación.
['btnIrCaja', 'btnSalir'].forEach(function (id) {
    var a = $(id);
    if (!a) return;
    a.addEventListener('click', function (e) {
        if (servidorDisponible()) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        toast('Sin conexión: por ahora solo se puede vender. Lo demás se abre al volver la conexión.', true);
    });
});

/** Sube las ventas guardadas. `forzar`: sin esperar el plazo de las que ya fallaron. */
function sincronizarCola(forzar) {
    if (sincronizando || !servidorDisponible()) return Promise.resolve(0);
    sincronizando = true;
    corteCola = '';
    return P.sincronizar(function (payload) { return api('cobrar', payload); }, { forzar: forzar === true })
        .catch(function () { return { subidas: 0, revision: 0 }; })
        .then(function (r) {
            sincronizando = false;
            if (r.corte === 'sesion' || r.corte === 'caja') corteCola = r.mensaje;
            return contarPendientes().then(function () {
                if (r.subidas > 0) {
                    pintarEstado(r.subidas === 1 ? 'Se sincronizó 1 venta pendiente.'
                                                 : 'Se sincronizaron ' + r.subidas + ' ventas pendientes.', 'ok');
                }
                if (r.revision > 0) contarRevision();
                return r.subidas;
            });
        });
}

// ---------- Detalle de las ventas pendientes ----------
var revisionServidor = [];   // las resguardadas en el servidor que esta persona puede ver

function filaPendiente(cuando, productos, total, estado, rojo) {
    var d = document.createElement('div');
    d.className = 'pv-fila';
    d.innerHTML = '<span class="pv-cuando"></span><span class="pv-total"></span><span class="pv-estado"></span>';
    d.children[0].textContent = cuando + ' · ' + productos + (productos === 1 ? ' producto' : ' productos');
    d.children[1].textContent = clp(total);
    d.children[2].textContent = estado;
    if (rojo) d.children[2].className += ' rojo';
    return d;
}

function pintarDetallePendientes() {
    return P.leer().then(function (cola) {
        var cont = $('pvLista'), n = cola.length + revisionServidor.length;
        cont.innerHTML = '';
        $('pvIntro').textContent = !n ? 'No quedan ventas pendientes: todas están registradas.'
            : corteCola ? corteCola + ' Recarga la pantalla o vuelve a entrar para que se suban.'
            : 'Están guardadas y no se pierden. No hace falta volver a cobrarlas.';
        cola.forEach(function (v) {
            var rev = P.requiereRevision(v);
            cont.appendChild(filaPendiente(horaCorta(new Date(v.creado)), ((v.payload || {}).items || []).length, P.totalDe(v),
                v.error ? (rev ? 'Requiere revisión: ' : 'Se volverá a intentar: ') + v.error
                        : servidorDisponible() ? 'Se está subiendo sola.' : 'Se subirá sola al volver la conexión.', rev));
        });
        revisionServidor.forEach(function (v) {
            cont.appendChild(filaPendiente(v.cuando, v.productos, v.total,
                'La revisará un administrador: ' + v.motivo, true));
        });
        $('pvReintentar').hidden = !cola.length;
    }).catch(function () { $('pvIntro').textContent = 'No se pudo leer la lista guardada en este equipo.'; });
}

/** Pregunta al servidor cuáles están en revisión (nunca se suma a mano: la
 *  comprobación periódica puede haberlas contado ya). */
function contarRevision() {
    if (!servidorDisponible()) return Promise.resolve();
    return api('ventas_revision', null, 'GET').then(function (j) {
        revisionServidor = j.ventas || [];
        enRevision = revisionServidor.length;
        $('pvAuditoria').hidden = !(j.es_admin && revisionServidor.length);
        pintarPendientes();
    }).catch(function () { /* se muestra lo de este equipo */ });
}

function abrirPendientes() {
    revisionServidor = [];
    pintarDetallePendientes();
    abrirModal('modalPendientesSync');
    contarRevision();
}
$('posPendientes').addEventListener('click', abrirPendientes);
$('pvReintentar').addEventListener('click', function () {
    var b = $('pvReintentar');
    b.disabled = true; b.textContent = 'Subiendo...';
    comprobarServidor().then(function () { return sincronizarCola(true); }).then(function () {
        b.disabled = false; b.textContent = 'Reintentar ahora';
        if (modalActivo === 'modalPendientesSync') abrirPendientes();
    });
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

/** Fecha de hoy "AAAA-MM-DD" según el reloj del servidor (ver desfaseReloj). */
function hoyISO() {
    var d = new Date(Date.now() + desfaseReloj);
    function dos(n) { return (n < 10 ? '0' : '') + n; }
    return d.getFullYear() + '-' + dos(d.getMonth() + 1) + '-' + dos(d.getDate());
}

/** Promociones que le corresponden HOY a un producto. Las de producto mandan
 *  sobre las de departamento. El servidor manda también las que empiezan pronto
 *  y sus fechas, así comienzan y vencen a tiempo aunque no haya internet. */
function candidatasPromo(p) {
    var hoy = hoyISO();
    function vigente(x) { return (!x.desde || x.desde <= hoy) && (!x.hasta || x.hasta >= hoy); }
    var de = ((p.producto_id && promos.producto && promos.producto[p.producto_id]) || []).filter(vigente);
    if (!de.length) de = ((p.departamento && promos.departamento && promos.departamento[p.departamento]) || []).filter(vigente);
    return de;
}

// Devuelve {promo, total, descuento} para una línea. Gana la que más le
// conviene al cliente. Una línea del carrito usa SUS promociones (l.promos, las
// que había al agregarla): si después cambian, su importe no se mueve solo.
function promoDeLinea(l) {
    var normal = Math.round(l.cantidad * l.precio_unitario * 100) / 100;
    var cands = l.promos || candidatasPromo(l);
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

/** Aviso discreto si el producto cambió desde que se agregó al ticket. El
 *  importe NO se mueve: para usar el precio nuevo hay que quitarlo y agregarlo. */
function avisoDeLinea(l) {
    if (!l.producto_id || !catalogo.length) return '';
    var p = porId[l.producto_id];
    if (!p) return 'Ya no está disponible';
    if (Math.abs(p.precio_unitario - l.precio_unitario) > 0.5) return 'Precio actual: ' + clp(p.precio_unitario);
    var hoy = promoDeLinea({ producto_id: l.producto_id, departamento: l.departamento, cantidad: l.cantidad,
                             precio_unitario: l.precio_unitario });
    if (Math.abs(hoy.total - promoDeLinea(l).total) <= 0.5) return '';
    return hoy.promo ? 'La promoción cambió' : 'La promoción terminó';
}

/** El carrito tal como se le manda al servidor: con el importe de cada línea que
 *  se ve en pantalla, que es el que paga el cliente (calcular_lineas_venta()). */
function lineasParaServidor(conPromos) {
    return carrito.map(function (l) {
        var ap = promoDeLinea(l);
        var o = { producto_id: l.producto_id || null, codigo: l.codigo || null, nombre: l.nombre,
                  departamento: l.departamento || null, cantidad: l.cantidad,
                  precio_unitario: l.precio_unitario, afecto_iva: l.afecto_iva == null ? 1 : l.afecto_iva,
                  total_linea: ap.total, promocion_id: ap.promo ? Number(ap.promo.id) : null };
        if (conPromos) o.promos = l.promos || [];   // un ticket en espera vuelve con las mismas
        return o;
    });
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
            if (par[1] === 'c-desc' && (l._aviso = avisoDeLinea(l))) {
                var av = document.createElement('span');
                av.className = 'linea-aviso';
                av.textContent = l._aviso;
                av.title = 'Se cobrará como estaba al agregarlo. Para usar lo actual, quítalo y vuelve a agregarlo.';
                td.appendChild(av);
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
    // La identidad de esta venta (ventaUuidActual) nace con el primer
    // producto y muere al vaciar el carrito -- entre medio se mantiene fija
    // (no una nueva cada vez que se abre Cobrar) para que un cobro con
    // tarjeta por Mercado Pago Point enviado bajo esta uuid siga
    // encontrándose a sí mismo si la ventana se recarga o se vuelve a abrir
    // Cobrar para el mismo carrito (ver guardarCarrito()/restaurarCarrito()
    // y abrirCobrar() más abajo).
    if (carrito.length === 0) {
        ventaUuidActual = null;
    } else if (!ventaUuidActual) {
        ventaUuidActual = uuid4();
    }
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
        ? api('espera_guardar', { items: lineasParaServidor(true), etiqueta: ticketEtiqueta, orden: ticketOrden, uuid: uuid4() })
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
        ? api('espera_guardar', { items: lineasParaServidor(true), etiqueta: ticketEtiqueta, orden: ordenParking, uuid: uuid4() })
            .then(function (j) { espera = j.espera; })
        : Promise.resolve();

    resguardo.then(function () {
        return api('espera_tomar', { id: t.id }).then(function (j) {
            carrito = (j.ticket.items || []).map(normalizarLinea);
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
    api('espera_guardar', { items: lineasParaServidor(true), etiqueta: ticketEtiqueta, orden: ordenParking, uuid: uuid4() })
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
    // Si ya está el mismo producto con el mismo precio y promoción, suma la
    // cantidad. Si alguno cambió mientras tanto, lo nuevo va en su propia línea:
    // lo que ya estaba en el ticket conserva sus condiciones.
    var susPromos = candidatasPromo(p), clavePromos = JSON.stringify(susPromos);
    var iguales = carrito.findIndex(function (l) {
        return l.producto_id && p.producto_id && l.producto_id === p.producto_id
            && l.precio_unitario === p.precio_unitario
            && JSON.stringify(l.promos || []) === clavePromos;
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
            promos: susPromos,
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
        precio_unitario: l.precio_unitario, promos: l.promos, cantidad: cantidadModalValor });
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
            precio_unitario: l.precio_unitario, promos: l.promos, cantidad: (v !== null ? v : cantidadModalValor) });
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
//
// Plazos máximos (ms): una consulta que se queda colgada nunca deja a la caja
// esperando ni bloquea las siguientes. Los de la máquina son más largos que lo que
// el servidor espera a Mercado Pago; si se cumplen, el cobro queda "sin confirmar",
// nunca como fallido. Verificar una transferencia no tiene plazo: espera al banco.
var ESPERA_API = { ping: 6000, buscar: 8000, avisos: 10000, catalogo: 25000, cobrar: 10000,
                   punto_enviar_cobro: 45000, punto_cancelar: 25000, punto_estado: 20000, punto_pendiente: 20000 };
var ESPERA_API_NORMAL = 20000;
function api(accion, datos, metodo, opciones) {
    // OJO: `accion` puede traer parametros ya codificados (ej. "buscar&q=..."),
    // asi que NO se vuelve a codificar entera: eso convertiria el & y el = en
    // texto y el servidor no reconoceria la accion.
    var nombre = accion.split('&')[0];
    var op = { metodo: metodo || 'POST', senal: opciones && opciones.señal,
               espera: /^verificar_/.test(nombre) ? 0 : (ESPERA_API[nombre] || ESPERA_API_NORMAL) };
    // _token: CSRF, exigido en toda escritura. Va en una COPIA: antes quedaba
    // escrito dentro de la venta que se guardaba en la cola.
    if (op.metodo === 'POST') op.cuerpo = Object.assign({}, datos || {}, { _token: CSRF_TOKEN });
    if (!op.espera) llamadasLargas++;
    function termino() { if (!op.espera) llamadasLargas--; }
    return P.pedir('pos_api.php?accion=' + accion, op).then(function (r) {
        termino();
        servidorRespondio();
        // Corrige el desfase de reloj contra el servidor con CADA respuesta
        // real de red (ver "Temas visuales" arriba): nunca con un valor
        // embebido en el HTML, que podría venir de una página servida sin
        // conexión desde la caché del Service Worker.
        var fechaServidor = r.respuesta.headers.get('Date');
        if (fechaServidor) desfaseReloj = new Date(fechaServidor).getTime() - Date.now();
        return r.datos;
    }, function (e) {
        termino();
        // Un error CON respuesta de Minimark (dato inválido, sin caja...) también
        // prueba que hay comunicación.
        if (P.sinRespuesta(e)) servidorFallo();
        else if (e.tipo !== 'cancelado') servidorRespondio();
        throw e;
    });
}

// ---------- ¿Hay comunicación con Minimark? ----------
// Tener wifi no basta: lo que importa es si el servidor contesta.
//   ok            el servidor responde
//   sin_internet  el equipo no tiene red
//   sin_servidor  hay red, pero Minimark no contesta
// Un tropiezo aislado no cambia nada: tras la primera falla se vuelve a
// preguntar a los 3 segundos y solo si falla de nuevo se da por caído. Desde
// ahí se pregunta cada 15 segundos hasta que vuelva.
var conexion = navigator.onLine ? 'ok' : 'sin_internet';
var fallosServidor = 0, relojPing = null, llamadasLargas = 0;
var recuperadaHasta = 0;

/** ¿Se puede hablar con Minimark ahora? */
function servidorDisponible() { return conexion === 'ok'; }

function programarPing(ms) {
    clearTimeout(relojPing);
    relojPing = setTimeout(comprobarServidor, ms);
}
/** Pregunta al servidor si está. Nunca falla: el resultado queda en `conexion`. */
function comprobarServidor() {
    clearTimeout(relojPing);
    if (!navigator.onLine) { servidorFallo(); return Promise.resolve(false); }
    return api('ping', null, 'GET').then(function () { return true; }, function () { return servidorDisponible(); });
}
function servidorRespondio() {
    fallosServidor = 0;
    if (conexion === 'ok') return;
    conexion = 'ok';
    clearTimeout(relojPing);
    recuperadaHasta = Date.now() + 4000;
    setTimeout(pintarEstadoCatalogo, 4100);
    pintarEstadoCatalogo();
    // Fuera de esta respuesta: primero termina lo que se estaba haciendo.
    setTimeout(function () {
        sincronizarCola(true);
        sincronizarCatalogo(true);
        consultarAvisos();
        reintentarTemaPendiente();
    }, 0);
}
function servidorFallo() {
    // Mientras se espera a Mercado Pago el servidor atiende de a una las
    // consultas de esta caja: una demora ahí no significa que esté caído.
    if (llamadasLargas > 0 && navigator.onLine) { if (conexion === 'ok') programarPing(15000); return; }
    fallosServidor++;
    if (!navigator.onLine) conexion = 'sin_internet';
    else if (conexion !== 'ok' || fallosServidor >= 2) conexion = 'sin_servidor';
    programarPing(conexion === 'ok' ? 3000 : 15000);
    pintarEstadoCatalogo();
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
    if (local.length === 1 && claveCodigo(local[0].codigo) === q.toLowerCase()) {
        agregarLinea(local[0]);
        $('codigo').value = '';
        return Promise.resolve({ ok: true, producto: local[0] });
    }
    // Sin comunicación solo existe lo local.
    function soloLocal() {
        if (!local.length) {
            toast('No está en la lista guardada. Usa Ctrl+P para cobrarlo a mano.', true);
            pintarEstado('Producto no encontrado.', 'warn');
            $('codigo').select();
            return { ok: false, motivo: 'no_encontrado' };
        }
        $('codigo').value = '';
        abrirBuscar(q);
        return { ok: false, motivo: 'ambiguo' };
    }
    if (!servidorDisponible()) return Promise.resolve(soloLocal());
    return api('buscar&q=' + encodeURIComponent(q), null, 'GET', opciones).then(function (j) {
        if (!j.resultados.length) {
            toast('No se encontró "' + q + '". Usa F10 para buscar o Ctrl+P.', true);
            pintarEstado('Producto no encontrado.', 'warn');
            $('codigo').select();
            return { ok: false, motivo: 'no_encontrado' };
        }
        incorporarProductos(j.resultados);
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
        if (P.sinRespuesta(e)) return soloLocal();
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
    // Cobrar decide por su cuenta: puede haber un cobro en la máquina.
    if (modalActivo === 'modalCobrar') return cobPedirCierre();
    cerrarModalDeVerdad();
}
// El cierre de verdad, separado de cerrarModal() para que Cobrar pueda pedir
// confirmación antes (ver pos-cobrar.js) sin duplicar el resto de esta lógica (temas, Reposición, Modificar cantidad).
function cerrarModalDeVerdad() {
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
$('modalFondo').addEventListener('click', function () {
    if (modalActivo === 'modalCobrar') cobAvisaX(); else cerrarModal();
});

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
        if (!servidorDisponible() || pendiente) {
            return leerMeta(claveTemaLocal()).then(function (v) {
                if (v && v.tema) { temaActual = v.tema; aplicarTema(v.tema); }
            });
        }
    }).then(function () {
        if (servidorDisponible()) reintentarTemaPendiente();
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

<?php readfile($rutaWeb . '/assets/pos-cobrar.js'); ?>

// ---------- Producto común ----------
// Flujo sin mouse: Ctrl+P → (descripción) Enter → precio Enter. La descripción es opcional:
// vacía (o solo espacios) la línea se llama "Producto común", y ese nombre es el
// que queda en la venta y su historial (el servidor rechaza nombres vacíos).
function abrirComun() {
    $('comunNombre').value = ''; $('comunPrecio').value = '';
    $('comunErr').hidden = true;
    abrirModal('modalComun', 'comunNombre');
}
function agregarComun() {
    var n = $('comunNombre').value.trim() || 'Producto común', p = num($('comunPrecio').value);
    if (p === null || p < 0) { $('comunErr').textContent = 'Escribe un precio válido.'; $('comunErr').hidden = false; return; }
    agregarLinea({ nombre: n, precio_unitario: p, cantidad: 1 });
    cerrarModal();
}
$('btnComunOk').addEventListener('click', agregarComun);
$('comunPrecio').addEventListener('input', function () { formatearCampoMonto($('comunPrecio')); });
$('comunNombre').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); $('comunPrecio').focus(); }
});
$('comunPrecio').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); agregarComun(); }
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

var turnoBuscar = 0;
function buscar() {
    var q = $('buscarQ').value.trim();
    if (q.length < 2) { $('buscarRes').innerHTML = '<p class="pos-vacio">Escribe al menos 2 letras.</p>'; return; }
    // La copia local responde al instante; sin conexión es la única fuente.
    var local = buscarLocal(q), turno = ++turnoBuscar;
    pintarResultados(local);
    if (!servidorDisponible()) return;
    api('buscar&q=' + encodeURIComponent(q), null, 'GET').then(function (j) {
        incorporarProductos(j.resultados);
        // Una respuesta atrasada de lo que se había escrito antes no pisa la actual.
        if (turno === turnoBuscar) pintarResultados(j.resultados);
    }).catch(function (e) { if (turno === turnoBuscar && !P.sinRespuesta(e)) toast(e.message, true); });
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
    api('espera_guardar', { items: lineasParaServidor(true), etiqueta: $('pendEtiqueta').value.trim(), orden: ordenParking, uuid: uuid4() })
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

    if (v.fuera_cierre) {
        var pFuera = document.createElement('p');
        pFuera.className = 'ventasdia-motivo';
        pFuera.textContent = 'Registrada después de cerrar su caja.';
        encabezado.appendChild(pFuera);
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
    if (modalActivo === 'modalCobrar') return cobTecla(e);
    if (e.key === 'Escape') {
        if (modalActivo) { e.preventDefault(); cerrarModal(); }
        return;
    }

    if (modalActivo) return;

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

/** Indicador de conexión: es el ÚNICO lugar que cuenta que falta conexión. Sin
 *  ella muestra de cuándo son los precios (última comprobación válida). */
function pintarEstadoSync() {
    var el = $('posEstadoSync'), clase = 'pes-ok', texto = 'Conectado', largo = '';
    if (conexion !== 'ok') {
        clase = 'pes-off';
        texto = conexion === 'sin_internet' ? 'Sin conexión' : 'Sin respuesta del servidor';
        if (catalogo.length && catalogoUltimaComprobacion) largo = ' · Precios de las ' + horaCorta(catalogoUltimaComprobacion);
        largo = largo.replace('de las ayer', 'de ayer').replace(/de las (\d+\/)/, 'del $1');
    } else if (Date.now() < recuperadaHasta) {
        texto = 'Conexión recuperada';
        clase = 'pes-ok pes-vuelta';
    }
    el.className = 'pos-estado-sync ' + clase;
    $('posSyncTxt').textContent = texto;
    $('posSyncLargo').textContent = largo;
    el.title = conexion === 'ok' ? '' : 'Se puede seguir vendiendo: las ventas quedan guardadas en este equipo y se suben solas.';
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
var PAGINA_GENERADA = <?= time() ?> * 1000;   // de cuándo son las promociones que trae la página
function iniciarCatalogo() {
    leerCatalogoLocal().then(function (r) {
        indexarCatalogo(r.productos || []);
        if (r.estado) {
            firmaCatalogo = r.estado.firma;
            catalogoFecha = new Date(r.estado.fecha);
        }
        // La página pudo salir de la copia sin internet: valen las promociones
        // más nuevas de las dos.
        if (r.promos) {
            if (r.estado) catalogoUltimaComprobacion = new Date(r.promos.ts);
            if (r.promos.ts > PAGINA_GENERADA) aplicarPromos(r.promos.promos);
        }
        catalogoCargado = true;
        pintarEstadoCatalogo();
        return sincronizarCatalogo(true);
    }).catch(function () { catalogoCargado = true; });
}
iniciarCatalogo();

/** Con la pantalla a la vista, comprueba si ya toca (varias señales pueden
 *  llegar juntas: solo la primera consulta). */
function ponerseAlDia() {
    pintarEstadoCatalogo();
    if (document.hidden) return;
    if (!servidorDisponible()) { comprobarServidor(); return; }
    if (edadCatalogo() > 10000) sincronizarCatalogo(true);
    if (pendientes + pendientesRevisar > 0) sincronizarCola();
}
// Comprobación periódica: solo pregunta si hubo cambios (menos de 1 KB). Una
// pestaña que no se está viendo no consulta: se pone al día al volver a ella.
// Se mira seguido la edad de la última comprobación (propia o de otra pestaña)
// y se pregunta al cumplirse el minuto.
setInterval(function () {
    if (!document.hidden && edadCatalogo() >= CATALOGO_CADA && !relojCatalogo) sincronizarCatalogo();
    pintarEstadoCatalogo();
}, 5000);

// Volver a la pestaña, desbloquear el celular, volver atrás en el navegador...
document.addEventListener('visibilitychange', function () { if (!document.hidden) ponerseAlDia(); });
window.addEventListener('focus', ponerseAlDia);
window.addEventListener('pageshow', function (e) { if (e.persisted) ponerseAlDia(); });
// ...y despertar de una suspensión, que no siempre avisa: se nota porque el
// reloj saltó. Se esperan 2 segundos a que la red del equipo se reconecte.
var ultimoLatido = Date.now();
setInterval(function () {
    var salto = Date.now() - ultimoLatido;
    ultimoLatido = Date.now();
    if (salto > 90000) setTimeout(ponerseAlDia, 2000);
}, 5000);

consultarAvisos();
iniciarTema();
// Tener red de nuevo no garantiza que Minimark responda: se pregunta, y es esa
// respuesta la que declara la conexión recuperada (ver servidorRespondio()).
window.addEventListener('online', function () { comprobarServidor(); });
window.addEventListener('offline', function () { servidorFallo(); });
if (conexion !== 'ok') programarPing(15000);
pintarEstadoCatalogo();

// Pide al navegador que no borre los datos de esta caja si falta espacio en el
// disco. (Firefox lo preguntaría con una ventana: ahí se omite.)
if (navigator.storage && navigator.storage.persist && !/firefox/i.test(navigator.userAgent)) {
    navigator.storage.persist().catch(function () {});
}

// Recupera lo que hubiera quedado a medias y sube la cola pendiente.
// Después del carrito: un cobro en la máquina que quedó a medias aparece solo.
restaurarCarrito().then(cobAlCargar);
contarPendientes().then(function (n) { if (n > 0) sincronizarCola(true); });
// Reintento periódico: si internet vuelve sin disparar el evento 'online'
// (pasa con wifi inestable), igual se sube la cola.
setInterval(function () { if (pendientes + pendientesRevisar > 0) sincronizarCola(); }, 30000);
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
<script src="assets/reportes.js?v=<?= @filemtime(dirname(__DIR__, 3) . '/assets/reportes.js') ?>"></script>
</body>
</html>
