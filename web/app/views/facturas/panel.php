<?php
/**
 * Vista de app/Controllers/FacturasController::panel().
 * Variables disponibles: $usuario, $negocios, $fNegocio, $fProveedor, $fDesde,
 * $fHasta, $fTexto, $facturas, $proveedores, $viendo, $csrfToken, $pagina,
 * $porPag, $total, $paginas.
 *
 * "Agregar factura" (botón de la cabecera) pasa todo dentro de esta misma
 * pantalla, en ventanas emergentes: elegir PDF, imágenes o cámara, revisar las
 * páginas, leer y verificar los datos. Esta vista solo arma las ventanas; el
 * comportamiento está en assets/factura-foto.js, los estilos (prefijo .ff-) en
 * assets/factura-foto.css y el trabajo del servidor en FacturaIaController
 * (factura_ia.php). Ver web/CLAUDE.md, "Facturas: subir imágenes".
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
require_once dirname(__DIR__, 3) . '/lib/factura_ia.php'; // topes de tamaño
require_once dirname(__DIR__, 3) . '/lib/imagen_pdf.php';

/** Arma la URL de la página N conservando los filtros activos. */
function url_pagina_factura(int $n): string
{
    $p = $_GET; $p['p'] = $n;
    return 'panel_facturas.php?' . http_build_query($p);
}
?>
<?php
$cssV = @filemtime(dirname(__DIR__, 3) . '/assets/factura-foto.css') ?: time();
$jsV = @filemtime(dirname(__DIR__, 3) . '/assets/factura-foto.js') ?: time();
$jsCalidadV = @filemtime(dirname(__DIR__, 3) . '/assets/factura-calidad.js') ?: time();
cabecera_dashboard($usuario, 'facturas', 'Facturas');
?>
<link rel="stylesheet" href="assets/factura-foto.css?v=<?= $cssV ?>">

    <div class="contenido">
        <div class="cab-modulo modulo-naranjo">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('facturas') ?></span>
                <h2>Facturas</h2>
            </div>
            <div class="cab-modulo-der">
                <span class="badge-negocio">
                    <?= icono('negocios') ?>
                    Viendo: <strong><?= e($viendo) ?></strong>
                </span>
                <?php if ($iaActivada): ?>
                <button type="button" class="btn-agregar-factura" id="btnAbrirAgregar">
                    <?= icono('subir') ?> Agregar factura
                </button>
                <?php else: ?>
                <span class="btn-agregar-factura deshabilitado"
                      title="La lectura de facturas con IA está desactivada. Un administrador puede activarla en Configuración → Inteligencia artificial.">
                    <?= icono('subir') ?> Agregar factura
                </span>
                <?php endif; ?>
            </div>
        </div>

        <p class="aviso-flash flash-ok" id="ffGuardada" role="status" hidden>Factura guardada.</p>
        <div class="aviso-flash flash-info" id="ffPendiente" role="status" hidden>
            <span>Tienes una factura sin terminar.</span>
            <button type="button" class="ff-btn" id="ffPendienteNo">Descartar</button>
            <button type="button" class="ff-btn ff-principal" id="ffPendienteSi">Continuar</button>
        </div>

        <?php if ($iaActivada): ?>
        <!-- ====== Agregar factura: ventanas emergentes ====== -->
        <div id="facturaNueva" data-token="<?= e($csrfToken) ?>" data-usuario="<?= (int)$usuario['id'] ?>" data-max-paginas="<?= FACTURA_IMG_MAX_PAGINAS ?>"
             data-max-bytes="<?= FACTURA_IA_MAX_BYTES ?>">
            <div class="modal-fondo" id="ffFondo" hidden></div>

            <!-- 1. Elegir de dónde viene la factura -->
            <section class="ff-ventana" id="ffElegir" role="dialog" aria-modal="true" aria-labelledby="ffElegirTit" hidden>
                <div class="ff-cab">
                    <h2 id="ffElegirTit">Agregar factura</h2>
                    <button type="button" class="ff-x" data-ff-cerrar aria-label="Cerrar">&times;</button>
                </div>
                <div class="ff-cuerpo">
                    <?php if (count($negocios) > 1): ?>
                        <label class="ff-campo"><span>Negocio</span>
                            <select id="ffNegocio">
                                <?php foreach ($negocios as $n): ?>
                                    <option value="<?= (int)$n['id'] ?>" <?= $fNegocio === (int)$n['id'] ? 'selected' : '' ?>><?= e($n['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    <?php else: ?>
                        <input type="hidden" id="ffNegocio" value="<?= (int)($negocios[0]['id'] ?? 0) ?>">
                    <?php endif; ?>
                    <p class="aviso-flash flash-error" id="ffElegirError" role="alert" hidden></p>
                    <p class="aviso-flash flash-info" id="ffElegirInfo" role="status" hidden></p>
                    <div class="ff-opciones">
                        <!-- Solo en celulares y tabletas: la muestra factura-foto.js. -->
                        <button type="button" class="ff-opcion" id="ffOpcionCamara" hidden>
                            <span class="ff-opcion-ic"><?= icono('camara') ?></span>
                            <span><b>Tomar fotografía</b><small>Hoja completa y con buena luz</small></span>
                        </button>
                        <button type="button" class="ff-opcion" id="ffOpcionArchivo">
                            <span class="ff-opcion-ic"><?= icono('documento') ?></span>
                            <span><b>Subir archivo</b><small>PDF o imágenes JPG, JPEG y PNG</small></span>
                        </button>
                    </div>
                    <p class="ff-arrastrar">También puedes arrastrar los archivos hasta aquí</p>
                </div>
            </section>
            <input type="file" id="ffArchivo" accept="application/pdf,.pdf,image/jpeg,image/png" multiple hidden>
            <!-- Más páginas de una factura con imágenes. Solo JPG y PNG: así el iPhone entrega sus fotos HEIC ya convertidas a JPG. -->
            <input type="file" id="ffArchivoImagenes" accept="image/jpeg,image/png" multiple hidden>
            <input type="file" id="ffArchivoReemplazo" accept="image/jpeg,image/png" hidden>
            <!-- Abre la cámara del teléfono, con preferencia por la trasera. -->
            <input type="file" id="ffArchivoCamara" accept="image/*" capture="environment" hidden>

            <!-- 2. Revisar las páginas -->
            <section class="ff-ventana ff-previa" id="ffPrevia" role="dialog" aria-modal="true" aria-labelledby="ffPreviaTit" hidden>
                <div class="ff-cab">
                    <h2 id="ffPreviaTit">¿Se lee bien?</h2>
                    <button type="button" class="ff-x" data-ff-cerrar aria-label="Cancelar">&times;</button>
                </div>
                <p class="aviso-flash flash-error ff-aviso-previa" id="ffPreviaError" role="alert" hidden></p>
                <p class="aviso-flash flash-info ff-aviso-previa" id="ffPreviaInfo" role="status" hidden></p>
                <p class="aviso-flash flash-aviso ff-aviso-previa" id="ffCalidad" role="alert" hidden></p>
                <div class="ff-automatico" id="ffAutomatico" hidden>Recorte automático <button type="button" id="ffDeshacer">Deshacer</button></div>
                <div class="ff-zona">
                    <div class="ff-visor" id="ffVisor" tabindex="0" aria-label="Página de la factura">
                        <div class="ff-hoja" id="ffHoja">
                            <canvas id="ffLienzo"></canvas>
                            <div class="ff-marco" id="ffMarco" hidden>
                                <i data-esquina="no"></i><i data-esquina="ne"></i><i data-esquina="so"></i><i data-esquina="se"></i>
                            </div>
                        </div>
                    </div>
                    <div class="ff-preparando" id="ffPreparando" role="status" hidden><span class="spinner"></span> Preparando…</div>
                    <button type="button" class="ff-editar" id="ffEditar" aria-expanded="false" aria-controls="ffHerramientas" hidden><?= icono('lapiz') ?>Editar</button>
                    <div class="ff-zoom" id="ffZoom">
                        <button type="button" id="ffAlejar" aria-label="Alejar">−</button>
                        <button type="button" id="ffAcercar" aria-label="Acercar">+</button>
                    </div>
                </div>
                <div class="ff-pie" id="ffPieRecorte" hidden>
                    <p class="ff-ayuda">Mueve las esquinas hasta dejar solo la factura.</p>
                    <div class="ff-dos">
                        <button type="button" class="ff-btn" id="ffFotoCompleta">Foto completa</button>
                        <button type="button" class="ff-btn ff-principal" id="ffRecorteListo">Listo</button>
                    </div>
                </div>
                <div class="ff-pie" id="ffPiePagina">
                    <div class="ff-herramientas" id="ffHerramientas" hidden>
                        <button type="button" class="ff-btn" id="ffGirar"><?= icono('girar') ?>Girar</button>
                        <button type="button" class="ff-btn" id="ffRecortar" aria-pressed="false"><?= icono('recortar') ?>Recortar</button>
                        <button type="button" class="ff-btn" id="ffAclarar" aria-pressed="false"><?= icono('aclarar') ?>Aclarar</button>
                        <button type="button" class="ff-enlace" id="ffRestaurar">Restaurar original</button>
                    </div>
                    <div id="ffVarias" hidden>
                        <div class="ff-minis" id="ffMinis" role="group" aria-label="Páginas de la factura"></div>
                        <div class="ff-mover">
                            <button type="button" class="ff-btn ff-flecha-izq" id="ffAntes" aria-label="Mover la página antes" title="Mover antes"><?= icono('chevron') ?></button>
                            <button type="button" class="ff-btn ff-flecha-der" id="ffDespues" aria-label="Mover la página después" title="Mover después"><?= icono('chevron') ?></button>
                            <button type="button" class="ff-btn" id="ffReemplazar">Reemplazar</button>
                            <button type="button" class="ff-btn ff-eliminar" id="ffEliminar">Eliminar</button>
                        </div>
                    </div>
                    <div class="ff-problema" id="ffProblema" hidden>
                        <button type="button" class="ff-btn ff-principal" id="ffRetomar">Volver a tomar fotografía</button>
                        <button type="button" class="ff-btn" id="ffUsarIgual">Usar de todas formas</button>
                    </div>
                    <button type="button" class="ff-btn ff-principal" id="ffUsar">Usar esta imagen</button>
                    <div id="ffUna">
                        <button type="button" class="ff-btn ff-ancho" id="ffOtra">Elegir otra</button>
                        <button type="button" class="ff-enlace" id="ffOtraPagina">+ La factura tiene otra página</button>
                    </div>
                </div>
            </section>

            <!-- 3. Leyendo -->
            <section class="ff-ventana" id="ffLeyendo" role="dialog" aria-modal="true" aria-labelledby="ffLeyendoTit" hidden>
                <div class="ff-centro" id="ffEnCurso">
                    <div class="ff-giro"></div>
                    <h2 id="ffLeyendoTit">Leyendo la factura</h2>
                    <p>Tarda unos segundos.</p>
                    <ul class="ff-pasos" id="ffPasos" aria-live="polite">
                        <li>Preparar el documento</li><li>Subirlo</li><li>Leer los datos</li>
                    </ul>
                    <button type="button" class="ff-enlace" id="ffCancelarLectura">Cancelar</button>
                </div>
                <div class="ff-centro" id="ffFallo" role="alert" hidden>
                    <h2 id="ffFalloTit"></h2>
                    <p id="ffFalloTexto"></p>
                    <p id="ffFalloSesion" hidden><a href="login.php" target="_blank" rel="noopener">Iniciar sesión en otra pestaña</a></p>
                    <div class="ff-dos" id="ffFalloRed">
                        <button type="button" class="ff-btn" id="ffVolver">Volver</button>
                        <button type="button" class="ff-btn ff-principal" id="ffReintentar">Reintentar</button>
                    </div>
                    <!-- El documento no se puede leer, o no es una factura: qué hacer con él. -->
                    <div class="ff-salidas" id="ffFalloDoc" hidden>
                        <img id="ffFalloMini" alt="">
                        <button type="button" class="ff-btn ff-principal" id="ffOtraFoto"></button>
                        <button type="button" class="ff-btn" id="ffOtroArchivo">Reemplazar imagen</button>
                        <button type="button" class="ff-btn" id="ffEditarFoto">Editar fotografía</button>
                        <button type="button" class="ff-enlace" id="ffAMano">Completar los datos a mano</button>
                        <button type="button" class="ff-enlace" data-ff-cerrar>Cancelar</button>
                    </div>
                </div>
            </section>

            <!-- 4. Verificar los datos -->
            <section class="ff-ventana ff-revisar" id="ffRevisar" role="dialog" aria-modal="true" aria-labelledby="ffRevisarTit" hidden>
                <div class="ff-cab">
                    <h2 id="ffRevisarTit">Revisa los datos</h2>
                    <button type="button" class="ff-x" data-ff-cerrar aria-label="Cancelar">&times;</button>
                </div>
                <div class="ff-cuerpo" id="ffRevisarCuerpo">
                    <p class="aviso-flash flash-error" id="ffError" role="alert" hidden></p>
                    <div class="aviso-flash flash-aviso" id="ffRevisa" hidden><strong></strong><span></span></div>
                    <p class="aviso-flash flash-aviso" id="ffDuplicada" hidden></p>
                    <div class="ff-rev">
                        <div>
                            <div class="ff-doc" id="ffDoc"></div>
                            <button type="button" class="ff-enlace ff-ancho" id="ffCambiarFotos">Volver a las imágenes</button>
                        </div>
                        <div class="ff-datos">
                            <?php if (count($negocios) > 1): ?>
                                <p class="ff-ancho-total ff-negocio">Negocio: <strong id="ffNegocioNombre"></strong></p>
                            <?php endif; ?>
                            <div class="ff-campo ff-ancho-total"><label for="ffProveedor">Proveedor (marca)</label><input type="text" maxlength="255" id="ffProveedor"></div>
                            <p class="ff-sugerencia ff-ancho-total" id="ffSugerencia" hidden>Antes lo registraste como <b></b>. <button type="button" class="ff-enlace">Usar ese nombre</button></p>
                            <div class="ff-campo ff-ancho-total"><label for="ffRazon">Razón social</label><input type="text" maxlength="255" id="ffRazon"></div>
                            <div class="ff-campo"><label for="ffRut">RUT emisor</label><input type="text" maxlength="20" placeholder="XX.XXX.XXX-X" id="ffRut"></div>
                            <div class="ff-campo"><label for="ffNumero">N° factura</label><input type="text" maxlength="50" id="ffNumero"></div>
                            <div class="ff-campo"><label for="ffFecha">Fecha de emisión</label><input type="date" id="ffFecha"></div>
                            <div class="ff-campo"><label for="ffTotal">Total</label><input type="text" inputmode="numeric" placeholder="0" id="ffTotal"></div>
                            <label class="ff-campo ff-ancho-total"><span>Notas</span><textarea id="ffNotas" rows="2" placeholder="Observaciones (opcional)"></textarea></label>
                            <!-- Con estos montos se comprueba el total. No hace falta completarlos. -->
                            <details class="ff-mas ff-ancho-total" id="ffMas">
                                <summary>Neto, IVA y otros datos</summary>
                                <div class="ff-datos">
                                <div class="ff-campo ff-ancho-total"><label for="ffReceptor">A nombre de</label><input type="text" maxlength="255" id="ffReceptor"></div>
                                <div class="ff-campo"><label for="ffRutReceptor">RUT del cliente</label><input type="text" maxlength="20" id="ffRutReceptor"></div>
                                <div class="ff-campo"><label for="ffVence">Vencimiento</label><input type="date" id="ffVence"></div>
                                <div class="ff-campo"><label for="ffNeto">Neto</label><input type="text" inputmode="numeric" id="ffNeto"></div>
                                <div class="ff-campo"><label for="ffIva">IVA</label><input type="text" inputmode="numeric" id="ffIva"></div>
                                <div class="ff-campo"><label for="ffExento">Exento</label><input type="text" inputmode="numeric" id="ffExento"></div>
                                <div class="ff-campo"><label for="ffImpuestos">Otros impuestos</label><input type="text" inputmode="text" id="ffImpuestos"></div>
                                <div class="ff-campo"><label for="ffDescuento">Descuento</label><input type="text" inputmode="numeric" id="ffDescuento"></div>
                                </div>
                            </details>
                        </div>
                    </div>
                </div>
                <div class="ff-botones">
                    <button type="button" class="ff-btn" data-ff-cerrar>Cancelar</button>
                    <button type="button" class="ff-btn ff-guardar" id="ffGuardar">Guardar factura</button>
                </div>
            </section>

            <!-- Confirmar antes de perder lo hecho -->
            <div class="modal-fondo ff-sobre" id="ffDescartarFondo" hidden></div>
            <section class="modal-confirmar ff-sobre" id="ffDescartar" role="alertdialog" aria-modal="true" aria-labelledby="ffDescartarTit" hidden>
                <h2 id="ffDescartarTit">¿Descartar esta factura?</h2>
                <p class="modal-confirmar-ayuda">Todavía no se ha guardado.</p>
                <div class="ff-dos">
                    <button type="button" class="ff-btn" id="ffDescartarSi">Descartar</button>
                    <button type="button" class="ff-btn ff-principal" id="ffDescartarNo">Seguir</button>
                </div>
            </section>
        </div>
        <?php endif; ?>

        <?php
        $fechasActivas = ($fDesde !== '' || $fHasta !== '');
        // Si hay algún filtro activo (texto, negocio, proveedor o fechas), el
        // panel arranca expandido para que se vea por qué el listado está
        // filtrado; si no, arranca colapsado para dejar la ventana más limpia.
        $filtrosActivos = $fechasActivas || $fTexto !== '' || $fNegocio !== 0 || $fProveedor !== '';
        ?>
        <div class="panel panel-filtros<?= $filtrosActivos ? '' : ' colapsado' ?>" id="panelFiltros">
            <button type="button" class="panel-filtros-cab" id="btnToggleFiltros"
                    aria-expanded="<?= $filtrosActivos ? 'true' : 'false' ?>">
                <h2>Filtros</h2>
                <span class="chevron"><?= icono('chevron') ?></span>
            </button>
            <form class="filtros<?= $fechasActivas ? ' mostrar-fechas' : '' ?>" method="get">
                <div class="campo campo-busqueda">
                    <label>Búsqueda</label>
                    <input type="text" name="q" value="<?= e($fTexto) ?>"
                           placeholder="N° Factura, proveedor, razón social" autofocus>
                    <!-- Interruptor de fechas: queda justo debajo de la búsqueda. -->
                    <label class="toggle-fechas">
                        <input type="checkbox" id="toggleFechas" <?= $fechasActivas ? 'checked' : '' ?>>
                        Filtrar por fechas
                    </label>
                </div>
                <?php if (count($negocios) > 1): ?>
                <div class="campo campo-medio">
                    <label>Negocio</label>
                    <!-- Al elegir un negocio se busca solo, sin tocar "Buscar". -->
                    <select name="negocio" onchange="this.form.submit()">
                        <option value="0">Todos</option>
                        <?php foreach ($negocios as $n): ?>
                            <option value="<?= (int)$n['id'] ?>"
                                <?= $fNegocio === (int)$n['id'] ? 'selected' : '' ?>>
                                <?= e($n['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="campo campo-medio">
                    <label>Proveedor</label>
                    <!-- Combo con los proveedores existentes; busca solo al elegir. -->
                    <select name="proveedor" onchange="this.form.submit()">
                        <option value="">Todos</option>
                        <?php foreach ($proveedores as $prov): ?>
                            <option value="<?= e($prov) ?>"
                                <?= $fProveedor === $prov ? 'selected' : '' ?>>
                                <?= e($prov) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <!-- Desde/Hasta: ocultos por defecto; aparecen al marcar el interruptor.
                     En móvil quedan ocultos (junto con el interruptor) por CSS. -->
                <div class="campo campo-fecha">
                    <label>Desde</label>
                    <input type="date" name="desde" value="<?= e($fDesde) ?>">
                </div>
                <div class="campo campo-fecha">
                    <label>Hasta</label>
                    <input type="date" name="hasta" value="<?= e($fHasta) ?>">
                </div>
                <div class="filtros-botones">
                    <button class="btn" type="submit">Buscar</button>
                    <a class="btn gris" href="panel_facturas.php">Limpiar</a>
                </div>
            </form>
        </div>

        <div class="resumen">
            <?= $total ?> factura(s)<?= $paginas > 1 ? " · página $pagina de $paginas" : '' ?>
        </div>

        <div class="tabla-wrap tabla-facturas">
            <table>
                <thead>
                    <tr>
                        <th class="nowrap">Fecha</th>
                        <th>Proveedor</th>
                        <th class="col-centro">Factura</th>
                        <th class="total col-centro">Total</th>
                        <th class="col-ocultar-movil">Razón Social</th>
                        <?php if (count($negocios) > 1): ?><th class="col-ocultar-movil">Negocio</th><?php endif; ?>
                        <th class="celda-estado col-centro">Estado</th>
                        <th class="col-documento col-centro">Documento</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$facturas): ?>
                    <tr><td class="vacio" colspan="8">No hay facturas con esos filtros.</td></tr>
                <?php else: foreach ($facturas as $f):
                    [$color, $txtEstado] = estado_factura($f); ?>
                    <tr class="fila-click" data-factura="<?= (int)$f['id'] ?>" onclick="location.href='factura.php?id=<?= (int)$f['id'] ?>'">
                        <td class="nowrap hist-fecha">
                            <span class="hf-dia"><?= e(fecha_dmy($f['fecha'])) ?></span>
                            <?php if ($f['creada_en']): ?><span class="hf-hora"><?= e(date('H:i', strtotime($f['creada_en']))) ?></span><?php endif; ?>
                        </td>
                        <td><?= e($f['proveedor']) ?></td>
                        <td class="col-centro"><?= e($f['numero_factura'] ?? '') ?></td>
                        <td class="total col-centro"><?= clp($f['total']) ?></td>
                        <td class="col-ocultar-movil"><?= e($f['razon_social'] ?? '') ?></td>
                        <?php if (count($negocios) > 1): ?>
                            <td class="col-ocultar-movil"><?= chip_negocio((int)$f['negocio_id'], $f['negocio_nombre'], false) ?></td>
                        <?php endif; ?>
                        <td class="celda-estado col-centro"><span class="estado"><span class="punto <?= $color ?>"></span><span class="estado-txt"><?= $txtEstado ?></span></span></td>
                        <td class="col-documento col-centro">
                            <?php if ($f['ruta_pdf']): ?>
                                <a class="btn-ver-corte" href="ver_pdf.php?id=<?= (int)$f['id'] ?>" target="_blank"
                                   title="Ver documento" onclick="event.stopPropagation()"><?= icono('documento') ?> <span>Ver</span></a>
                            <?php else: ?>
                                <span style="color:#aaa">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($paginas > 1): ?>
            <div class="paginacion">
                <?php if ($pagina > 1): ?>
                    <a class="btn gris sm" href="<?= e(url_pagina_factura($pagina - 1)) ?>">← Anteriores</a>
                <?php endif; ?>
                <span class="texto-tenue">Página <?= $pagina ?> de <?= $paginas ?></span>
                <?php if ($pagina < $paginas): ?>
                    <a class="btn gris sm" href="<?= e(url_pagina_factura($pagina + 1)) ?>">Siguientes →</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <script>
      // Panel de Filtros: plegable para aprovechar espacio. Arranca colapsado
      // salvo que ya haya un filtro activo (ver $filtrosActivos en panel.php).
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

      // El interruptor "Filtrar por fechas" muestra/oculta los campos Desde/Hasta.
      (function () {
        var chk = document.getElementById('toggleFechas');
        if (!chk) return;
        var form = chk.closest('form');
        chk.addEventListener('change', function () {
          form.classList.toggle('mostrar-fechas', chk.checked);
          if (!chk.checked) {  // al desactivar, limpiar las fechas elegidas
            form.querySelector('input[name="desde"]').value = '';
            form.querySelector('input[name="hasta"]').value = '';
          }
        });
      })();
    </script>
    <?php if ($iaActivada): ?>
        <script src="assets/factura-calidad.js?v=<?= $jsCalidadV ?>"></script>
        <script src="assets/factura-foto.js?v=<?= $jsV ?>"></script>
    <?php endif; ?>
    <?php pie_dashboard(); ?>
