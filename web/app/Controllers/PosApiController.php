<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\Database;
use App\Models\Aviso;
use App\Models\CajaSesion;
use App\Models\CajaTerminalPredeterminada;
use App\Models\Configuracion;
use App\Models\Gasto;
use App\Models\MpPointOrden;
use App\Models\MpPointTerminal;
use App\Models\NegocioMercadoPago;
use App\Models\Promocion;
use App\Models\TransferenciaReserva;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\VentaFueraCierre;
use App\Models\VentaRevision;

/**
 * Endpoints JSON de la pantalla de venta. Corte 2b de la Fase 6 (el más
 * delicado: acá está el dinero), ver web/docs/bitacora-migracion.md.
 *
 * web/pos_api.php sigue intacto y es al que la vista (/public/pos/) le
 * sigue hablando hasta que CADA una de estas 13 acciones se verifique por
 * separado contra el original. Recién ahí se cambia a dónde apunta la
 * vista — no antes.
 *
 * NO extiende BaseController: ese está pensado para pantallas HTML que
 * redirigen (login.php, home.php); acá, igual que el original, cualquier
 * falla de sesión/permiso/CSRF responde JSON con su código HTTP, nunca
 * una redirección (un fetch() no "sigue" un redirect como lo haría un
 * navegador con un formulario).
 */
final class PosApiController
{
    public function index(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/db.php';        // responder_json()
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/permisos.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php';        // clp(), parsear_monto()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $usuario = \usuario_actual();
        if (!$usuario || !\puede($usuario, 'ventas')) {
            \responder_json(['error' => 'Sin permiso para vender.'], 403);
        }

        // Toda acción necesita un turno abierto (caja obligatoria por diseño).
        // El negocio sale SIEMPRE del turno, nunca del navegador.
        $sesion = CajaSesion::abiertaDe((int)$usuario['id']);
        if (!$sesion) {
            \responder_json(['error' => 'No tienes una caja abierta.', 'sin_caja' => true], 409);
        }
        $negocioId = (int)$sesion['negocio_id'];
        if (!\puede_ver_negocio($usuario, $negocioId)) {
            \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
        }
        // Caja Express: celular/tablet sin efectivo (ver CLAUDE.md, módulo
        // Ventas/POS). No se confía en lo que oculte el navegador: estas
        // acciones se rechazan acá, en el servidor, para cualquier sesión
        // marcada 'express', la haya abierto quien la haya abierto.
        $esExpress = ($sesion['tipo'] ?? 'fisica') === 'express';

        $accion = Request::get('accion');
        $esPost = Request::metodo() === 'POST';

        try {
            // Las consultas de solo lectura sueltan la sesión al tiro: una lenta (el
            // catálogo) no deja esperando a un cobro que venga detrás.
            if (!$esPost && session_status() === PHP_SESSION_ACTIVE) session_write_close();

            // Solo dice "el servidor responde y tu caja sigue abierta": lo usa
            // el indicador de conexión del POS (ver web/CLAUDE.md).
            if ($accion === 'ping') {
                \responder_json(['ok' => true]);
            }

            // ---------- Catálogo completo (la caja lo guarda en el PC) ----------
            // Las promociones y el aviso de ventas por revisar van SIEMPRE,
            // haya cambiado o no el catálogo: pesan muy poco y así la caja se
            // entera de una promoción nueva, editada, apagada o vencida en la
            // misma consulta periódica.
            if ($accion === 'catalogo') {
                $firma = Venta::firmaCatalogo();
                $esAdmin = ($usuario['rol'] ?? '') === 'admin';
                $base = [
                    'ok' => true,
                    'sin_cambios' => ($_GET['firma'] ?? '') === $firma,
                    'firma' => $firma,
                    'instalacion_id' => Configuracion::instalacionId(),
                    'negocio_id' => $negocioId,
                    'promos' => Promocion::paraCaja($negocioId),
                    'en_revision' => VentaRevision::contarBloqueadas($negocioId, $esAdmin ? null : (int)$usuario['id']),
                ];
                if (!$base['sin_cambios']) {
                    $productos = Venta::catalogoParaPos();
                    // `total` le permite a la caja comprobar que llegó completo.
                    $base += ['total' => count($productos), 'productos' => $productos];
                }
                \responder_json($base);
            }

            // Detalle del indicador "N ventas requieren revisión": la vendedora
            // ve solo las suyas; el administrador, las del negocio.
            if ($accion === 'ventas_revision') {
                $esAdmin = ($usuario['rol'] ?? '') === 'admin';
                \responder_json(['ok' => true, 'es_admin' => $esAdmin,
                    'ventas' => VentaRevision::bloqueadasDe($negocioId, $esAdmin ? null : (int)$usuario['id'])]);
            }

            if ($accion === 'buscar') {
                $q = Request::get('q');
                $filas = Venta::buscarProducto($q);
                $out = array_map(fn($p) => [
                    'producto_id'     => (int)$p['id'],
                    'codigo'          => $p['codigo'],
                    'nombre'          => $p['nombre'],
                    'precio_unitario' => (float)$p['precio_venta'],
                    'departamento'    => $p['departamento'],
                    'afecto_iva'      => (int)$p['afecto_iva'],
                ], $filas);
                \responder_json([
                    'ok' => true,
                    'exacto' => (count($out) === 1 && strcasecmp((string)$out[0]['codigo'], trim($q)) === 0),
                    'resultados' => $out,
                ]);
            }

            // ---------- Ventas del día (todas las cajas, todas las vendedoras) ----------
            if ($accion === 'ventas_dia') {
                $fecha = (string)Request::get('fecha');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                    $fecha = date('Y-m-d');
                }
                // "YYYY-MM-DD HH:MM:SS" (DATETIME) -> "DD/MM HH:MM", para la
                // columna "Fecha y hora" de la tabla (incluye anuladas). Sin
                // año: el selector "Día" de arriba ya muestra la fecha completa.
                $fechaHora = function (string $f): string {
                    $p = explode('-', substr($f, 0, 10));
                    $d = count($p) === 3 ? "$p[2]/$p[1]" : substr($f, 0, 10);
                    return $d . ' ' . substr($f, 11, 5);
                };
                $out = array_map(fn($v) => [
                    'id'           => (int)$v['id'],
                    'folio'        => (int)$v['folio'],
                    'vendedor'     => $v['vendedor'] ?: '—',
                    'n_items'      => (int)$v['n_items'],
                    'total'        => (float)$v['total'],
                    'hora'         => substr((string)$v['fecha'], 11, 5),
                    'fecha_hora'   => $fechaHora((string)$v['fecha']),
                    'estado'       => $v['estado'],
                    'motivo'       => $v['motivo_anulacion'],
                    'caja_abierta' => ($v['estado_caja'] ?? '') === 'abierta',
                ], Venta::delDia($negocioId, $fecha));
                \responder_json(['ok' => true, 'fecha' => $fecha, 'ventas' => $out]);
            }

            // ---------- Detalle de una venta (panel derecho) ----------
            if ($accion === 'venta_detalle') {
                $v = Venta::detalle($negocioId, (int)Request::get('id'));
                if (!$v) \responder_json(['error' => 'Esa venta ya no existe.'], 404);
                \responder_json(['ok' => true, 'venta' => [
                    'id'           => (int)$v['id'],
                    'folio'        => (int)$v['folio'],
                    'vendedor'     => $v['vendedor'] ?: '—',
                    'total'        => (float)$v['total'],
                    'pago_con'     => $v['pago_con'] !== null ? (float)$v['pago_con'] : null,
                    'estado'       => $v['estado'],
                    'motivo'       => $v['motivo_anulacion'],
                    'cliente'      => $v['cliente_nombre'] ?? null,
                    'caja_abierta' => ($v['estado_caja'] ?? '') === 'abierta',
                    'fuera_cierre' => VentaFueraCierre::esDe((int)$v['id']),
                    'items'        => array_map(fn($i) => [
                        'id'        => (int)$i['id'],
                        'nombre'    => $i['nombre'],
                        'cantidad'  => (float)$i['cantidad'],
                        'precio'    => (float)$i['precio_unitario'],
                        'total'     => (float)$i['total'],
                        'devuelto'  => $i['devuelto_en'] !== null,
                    ], $v['items']),
                    'pagos' => array_map(fn($p) => [
                        'medio' => $p['medio'], 'monto' => (float)$p['monto'],
                    ], $v['pagos']),
                ]]);
            }

            if ($accion === 'clientes') {
                \responder_json(['ok' => true, 'clientes' => Venta::clientesParaFiar($negocioId)]);
            }

            // ---------- Avisos (Recordatorios y avisos, Etapa 2) ----------
            if ($accion === 'avisos') {
                $enCola = array_values(array_filter(array_map('intval',
                    explode(',', (string)Request::get('en_cola')))));
                $avisos = array_map(fn($a) => [
                    'id'             => (int)$a['id'],
                    'titulo'         => $a['titulo'],
                    'mensaje'        => $a['mensaje'],
                    'color'          => $a['color'],
                    'duracion_min'   => (int)$a['duracion_min'],
                    'ventana_inicio' => $a['ventana_inicio'],
                ], Aviso::vigentesParaNegocio($negocioId));
                \responder_json([
                    'ok' => true,
                    'avisos' => $avisos,
                    'retirar' => $enCola ? Aviso::retirarDeCola($enCola) : [],
                ]);
            }

            if (!$esPost) {
                \responder_json(['error' => 'Método no permitido.'], 405);
            }
            $datos = $this->cuerpoJson();

            // CSRF: solo acá, porque de este punto en adelante todo ESCRIBE.
            // Las lecturas de arriba son GET y no necesitan token.
            if (!Session::csrfValido($datos['_token'] ?? null)) {
                \responder_json(['error' => 'La sesión del navegador se venció. Recarga la página.'], 403);
            }

            // ---------- Verificar transferencia (Mercado Pago, ver web/CLAUDE.md) ----------
            // Busca, entre las transferencias recientes del negocio, una que
            // coincida con el monto pedido; si la encuentra la RESERVA de
            // inmediato (tabla transferencia_reservas, UNIQUE por
            // negocio+pago) para que ninguna otra caja pueda usarla mientras
            // tanto. Reintenta cada 3s hasta 12s, cortando apenas aparece
            // algo -- nunca bloquea el cobro: el botón Cobrar sigue
            // funcionando igual, se haya verificado o no.
            if ($accion === 'verificar_transferencia') {
                require_once dirname(__DIR__, 2) . '/lib/mercadopago.php';

                $monto = round((float)($datos['monto'] ?? 0), 2);
                if ($monto <= 0) {
                    \responder_json(['error' => 'Monto inválido.'], 400);
                }
                if (!NegocioMercadoPago::activadoPara($negocioId)) {
                    \responder_json(['estado' => 'error', 'mensaje' => 'La verificación de transferencias no está activada para este negocio.']);
                }

                $config = \cargar_config();
                $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
                if (!$token) {
                    \responder_json(['estado' => 'error', 'mensaje' => 'No hay un Access Token configurado para este negocio.']);
                }
                $ventanaMinutos = NegocioMercadoPago::ventanaMinutos($negocioId);

                $pdo = Database::pdo();
                $inicio = microtime(true);
                $limiteSegundos = 12;
                $intervaloSegundos = 3;
                $reservados = [];
                $huboOcupadas = false;

                while (true) {
                    $resultado = \mp_buscar_transferencia_coincidente($token, $monto, $ventanaMinutos);
                    if (!$resultado['ok']) {
                        \responder_json(['estado' => 'error', 'mensaje' => $resultado['error']]);
                    }
                    foreach ($resultado['candidatos'] as $c) {
                        $reservaId = TransferenciaReserva::intentarReservar(
                            $pdo, $negocioId, $c['id'], $c['monto'], (int)$sesion['id'], (int)$usuario['id']
                        );
                        if ($reservaId !== null) {
                            $reservados[] = ['reserva_token' => $reservaId, 'monto' => $c['monto'], 'fecha_epoch' => $c['fecha_epoch']];
                        } else {
                            $huboOcupadas = true; // ya reservada/consumida por otra caja justo ahora
                        }
                    }
                    if ($reservados) break; // encontrada: se corta de inmediato, sin esperar el resto del tiempo
                    if ((microtime(true) - $inicio) >= $limiteSegundos) break;
                    sleep($intervaloSegundos);
                }

                if (count($reservados) === 0) {
                    \responder_json([
                        'estado' => $huboOcupadas ? 'ocupada' : 'no_encontrada',
                        'mensaje' => $huboOcupadas
                            ? 'Esa transferencia ya está reservada en otra caja.'
                            : 'Todavía no aparece ninguna transferencia de ese monto.',
                    ]);
                }

                if (count($reservados) === 1) {
                    $r = $reservados[0];
                    \responder_json([
                        'estado' => 'verificada',
                        'reserva_token' => $r['reserva_token'],
                        'monto' => $r['monto'],
                        'hora' => date('H:i:s', (int)$r['fecha_epoch']),
                    ]);
                }

                // Varias coincidencias del mismo monto: nunca se elige sola.
                // Las que no se usen quedan igual reservadas por esta caja
                // hasta que venzan solas (ver TransferenciaReserva) -- no
                // hace falta liberarlas a mano, es una ventana corta (15 min).
                \responder_json([
                    'estado' => 'ambiguo',
                    'candidatos' => array_map(fn($r) => [
                        'reserva_token' => $r['reserva_token'], 'hora' => date('H:i:s', (int)$r['fecha_epoch']),
                    ], $reservados),
                ]);
            }

            // ---------- Mercado Pago Point: cobro con tarjeta (ver web/CLAUDE.md) ----------
            // Terminales habilitadas de este negocio + la predeterminada de esta
            // caja, para llenar el selector apenas se elige "Tarjeta" en Cobrar.
            if ($accion === 'punto_terminales') {
                if (!NegocioMercadoPago::activadoPointPara($negocioId)) {
                    \responder_json(['ok' => true, 'activado' => false, 'terminales' => []]);
                }
                $terminales = array_map(fn($t) => [
                    'terminal_id' => $t['terminal_id'],
                    'nombre'      => MpPointTerminal::nombreMostrar($t),
                ], MpPointTerminal::habilitadas($negocioId));
                \responder_json([
                    'ok' => true, 'activado' => true, 'terminales' => $terminales,
                    'predeterminada' => CajaTerminalPredeterminada::obtener($negocioId, (string)($sesion['caja'] ?? '')),
                ]);
            }

            // Recuperación de cobros huérfanos (2026-12-28, ver web/CLAUDE.md
            // "Mercado Pago Point"): el POS llama a esto al elegir "Tarjeta" en
            // Cobrar, ANTES de ofrecer el selector de máquina normal -- si esta
            // caja tiene algún cobro que todavía necesita atención (sigue
            // pendiente de verdad, o se aprobó pero nunca se registró), se
            // refresca contra la API real y se informa con el monto/máquina
            // originales para que la ventana de seguimiento lo muestre en vez
            // del selector vacío de siempre.
            if ($accion === 'punto_pendiente') {
                session_write_close();
                \responder_json(['ok' => true, 'pendiente' => $this->cobroPendiente($sesion, $usuario, $negocioId)]);
            }

            // ¿Esta venta ya quedó guardada? Se pregunta ANTES de reintentar un
            // registro: la caja pudo perder solo la respuesta (2026-12-30).
            if ($accion === 'venta_estado') {
                $uuidVenta = trim((string)($datos['uuid'] ?? Request::get('uuid', '')));
                $v = $uuidVenta !== '' ? Venta::porUuid($uuidVenta) : null;
                \responder_json(['ok' => true, 'registrada' => $v !== null,
                    'folio' => $v ? (int)$v['folio'] : null, 'total' => $v ? (float)$v['total'] : null,
                    'revision' => $uuidVenta !== '' && VentaRevision::porUuid($uuidVenta) !== null]);
            }

            // Crea la orden de cobro y la envía a la terminal elegida. Idempotente
            // por diseño: external_reference es el identificador de ESTE intento
            // de envío en particular (`intento_id`, 2026-12-28 -- ANTES era la
            // misma uuid de la venta, ver corrección más abajo) -- un doble clic
            // antes de que el botón se oculte, o un reintento de la misma
            // solicitud HTTP, encuentra la orden ya creada en vez de mandar una
            // segunda de verdad (ver App\Models\MpPointOrden::crearPendiente()).
            // `intento_id` NUNCA es la identidad de la venta (ventaUuidActual,
            // que sigue intacta para cobrar() y para la recuperación por caja) --
            // antes sí lo era, y por eso cancelar un cobro y reintentar
            // encontraba siempre la misma orden ya cancelada (crearPendiente()
            // la devolvía tal cual por el UNIQUE) en vez de mandar un cobro
            // nuevo de verdad. Cada intento (enviar, cancelar, reintentar,
            // volver a enviar) usa su propio `intento_id`, generado en el
            // navegador -- el historial de intentos anteriores de esa misma
            // venta queda completo en la tabla, nunca se pierde ni se reemplaza.
            if ($accion === 'punto_enviar_cobro') {
                require_once dirname(__DIR__, 2) . '/lib/mercadopago_point.php';

                $intentoId = trim((string)($datos['intento_id'] ?? ''));
                $terminalId = trim((string)($datos['terminal_id'] ?? ''));
                $monto = round((float)($datos['monto'] ?? 0), 2);
                // Etapa 2 (efectivo + IVA seleccionable, ver web/CLAUDE.md
                // "Mercado Pago Point"): 'medio_pago' distingue tarjeta/efectivo
                // -- sin este dato (llamadas de antes de esta etapa) se asume
                // 'tarjeta', el único medio que existía.
                $medioPago = (string)($datos['medio_pago'] ?? 'tarjeta');
                if (!in_array($medioPago, ['tarjeta', 'efectivo'], true)) $medioPago = 'tarjeta';
                if ($intentoId === '' || $terminalId === '' || $monto <= 0) {
                    \responder_json(['error' => 'Faltan datos para enviar el cobro.'], 400);
                }
                $activadoParaEsteMedio = $medioPago === 'efectivo'
                    ? NegocioMercadoPago::activadoPointCashPara($negocioId)
                    : NegocioMercadoPago::activadoPointPara($negocioId);
                if (!$activadoParaEsteMedio) {
                    \responder_json(['estado' => 'error_conexion', 'mensaje' => 'El cobro '
                        . ($medioPago === 'efectivo' ? 'en efectivo' : 'con tarjeta')
                        . ' por Mercado Pago Point no está activado para este negocio.']);
                }
                if (!MpPointTerminal::habilitadaPara($negocioId, $terminalId)) {
                    \responder_json(['estado' => 'error_conexion', 'mensaje' => 'Esa máquina no está habilitada para este negocio.']);
                }
                // Condición tributaria: solo se confía en lo que mande el
                // navegador si el negocio tiene el selector activado -- si no,
                // SIEMPRE se fuerza 'afecta' (nunca se confía en el cliente
                // para auto-restringirse, ver web/CLAUDE.md).
                $condicionTributaria = NegocioMercadoPago::ivaSeleccionablePara($negocioId)
                    ? (string)($datos['condicion_tributaria'] ?? 'afecta')
                    : 'afecta';
                if (!in_array($condicionTributaria, ['afecta', 'exenta'], true)) $condicionTributaria = 'afecta';
                $printOnTerminal = NegocioMercadoPago::printAutomaticoPara($negocioId) ? 'seller_ticket' : 'no_ticket';
                // La venta completa viaja junto al cobro y queda guardada ANTES de
                // llamar a Mercado Pago (2026-12-30, ver CLAUDE.md "Ventana
                // Cobrar"): si el pago se aprueba y la página se cierra, se
                // registra ESA venta, no lo que haya en el carrito después.
                $ventaCobro = is_array($datos['venta'] ?? null) ? $datos['venta'] : null;
                $ventaUuid = null;
                $ventaJson = null;
                if ($ventaCobro !== null) {
                    $ventaUuid = trim((string)($ventaCobro['uuid'] ?? ''));
                    $montoVenta = 0.0;
                    foreach ((array)($ventaCobro['pagos'] ?? []) as $p) {
                        if (($p['medio'] ?? '') === $medioPago) $montoVenta += (float)($p['monto'] ?? 0);
                    }
                    if (!preg_match('/^[0-9a-f-]{36}$/i', $ventaUuid) || empty($ventaCobro['items'])
                        || abs($montoVenta - $monto) >= 1) {
                        \responder_json(['error' => 'El monto del cobro no coincide con la venta. Cierra la ventana y vuelve a presionar Cobrar.'], 400);
                    }
                    unset($ventaCobro['_token'], $ventaCobro['diferida'], $ventaCobro['resguardar']);
                    $ventaJson = json_encode($ventaCobro, JSON_UNESCAPED_UNICODE);
                }

                // Nada de acá en adelante usa la sesión: se suelta para que otra
                // petición de la misma caja no quede esperando a Mercado Pago.
                session_write_close();

                // Dos pestañas de la misma caja enviando a la vez: el candado
                // hace que la segunda vea la orden de la primera.
                $candado = 'mpp_caja_' . (int)$sesion['id'];
                if (!(int)Database::valor('SELECT GET_LOCK(?, 25)', [$candado])) {
                    \responder_json(['error' => 'Hay otro cobro enviándose en esta caja. Espera un momento.'], 409);
                }

                if ($ventaUuid !== null) {
                    // La venta ya existe: no hay nada que cobrar.
                    if ($previa = Venta::porUuid($ventaUuid)) {
                        \responder_json(['error' => 'Este ticket ya se cobró como la venta N° ' . $previa['folio'] . ' por '
                            . \clp($previa['total']) . '. No se envió ningún cobro a la máquina.', 'uuid_usado' => true], 409);
                    }
                    if (VentaRevision::porUuid($ventaUuid)) {
                        \responder_json(['error' => 'Esta venta ya se cobró y está pendiente de revisión. No se envió ningún cobro a la máquina.',
                            'uuid_usado' => true], 409);
                    }
                }

                $propia = MpPointOrden::porExternalReference($negocioId, $intentoId);
                // Ya hay un cobro en curso en ESTA caja: nunca se manda un segundo
                // mientras el primero no termine (aprobado/rechazado/cancelado/etc).
                // Antes de bloquear, se refresca contra la API real -- el navegador
                // que mandó esa orden pudo haberse cerrado/recargado sin alcanzar a
                // ver que ya se resolvió sola (expiró, se canceló en la máquina,
                // etc.), y nunca hay que confiar en que el dato guardado siga
                // vigente (ver web/CLAUDE.md "Mercado Pago Point" -- recuperación de
                // cobros huérfanos, 2026-12-28).
                $activa = MpPointOrden::activaParaCaja((int)$sesion['id']);
                if ($activa && $activa['external_reference'] !== $intentoId) {
                    MpPointOrden::refrescar($activa);
                    $this->cobroPendiente($sesion, $usuario, $negocioId); // une las que ya tienen venta
                    $activa = MpPointOrden::activaParaCaja((int)$sesion['id']);
                }
                if ($activa && $activa['external_reference'] !== $intentoId) {
                    \responder_json(['estado' => 'conflicto_pendiente', 'estado_orden' => $activa['estado'],
                        'mensaje' => 'Hay un cobro anterior sin terminar en esta caja.']
                        + $this->describirOrden($activa, $negocioId));
                }

                if ($ventaUuid !== null) {
                    // El cliente ya pagó esta venta: se devuelve ese pago. Va DESPUÉS de
                    // refrescar: pudo aprobarse recién, mientras se comprobaba arriba.
                    if ($conTarjeta = MpPointOrden::aprobadaSinRegistrar($negocioId, $ventaUuid, 'tarjeta')) {
                        \responder_json(['ya_pagado' => true] + $this->describirOrden($conTarjeta, $negocioId));
                    }
                    $pagada = MpPointOrden::aprobadaSinRegistrar($negocioId, $ventaUuid, 'efectivo');
                    if ($pagada && ($medioPago === 'efectivo'
                            && (abs((float)$pagada['monto'] - $monto) < 1 && $pagada['condicion_tributaria'] === $condicionTributaria))) {
                        \responder_json(['ya_pagado' => true] + $this->describirOrden($pagada, $negocioId));
                    }
                }

                $reenviando = false;
                if ($propia) {
                    // Este MISMO intento ya se había enviado (doble clic, respuesta
                    // perdida): nunca se crea otra orden. Solo se repite el envío si
                    // la persona lo pidió y la anterior quedó sin respuesta; va con la
                    // misma clave de idempotencia y los datos GUARDADOS, así Mercado
                    // Pago devuelve la misma orden en vez de crear una segunda.
                    $orden = MpPointOrden::refrescar($propia);
                    if ($orden['estado'] !== 'envio_incierto' || empty($datos['reenviar'])) {
                        \responder_json($this->describirOrden($orden, $negocioId));
                    }
                    // Mercado Pago recuerda la clave 24 horas. Después, repetir el
                    // envío podría crear un cobro nuevo: ya no se intenta.
                    if (MpPointOrden::horasDesdeCreada((int)$orden['id']) >= 23) {
                        \responder_json(['mensaje' => 'Pasó demasiado tiempo para consultar este cobro desde aquí. Pide al administrador que lo revise en Mercado Pago.']
                            + $this->describirOrden($orden, $negocioId));
                    }
                    $reenviando = true;
                    $terminalId = (string)$orden['terminal_id'];
                    $monto = (float)$orden['monto'];
                    $medioPago = (string)$orden['medio'];
                    $condicionTributaria = $orden['condicion_tributaria'] ?? 'afecta';
                } else {
                    [$orden] = MpPointOrden::crearPendiente(
                        $negocioId, (int)$sesion['id'], (int)$usuario['id'], $terminalId, $intentoId, $monto,
                        \mpp_idempotency_key($intentoId), $medioPago, $condicionTributaria, $ventaUuid, $ventaJson
                    );
                }

                $config = \cargar_config();
                $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
                if (!$token) {
                    if (!$reenviando) MpPointOrden::marcarError((int)$orden['id'], 'Sin Access Token configurado.');
                    \responder_json(['error' => 'No hay un Access Token configurado para este negocio.'], 409);
                }

                // expiration_time explícito (ver lib/mercadopago_point.php):
                // 3 minutos (el máximo documentado) para darle tiempo real al
                // cliente de sacar y acercar su tarjeta, en vez de confiar en
                // el default de Mercado Pago (documentación contradictoria
                // entre 15 segundos y 15 minutos según el país -- ver
                // web/CLAUDE.md "Mercado Pago Point").
                $r = \mpp_crear_orden($token, $terminalId, (int)round($monto), $intentoId, 'PT3M', null,
                    $medioPago, $condicionTributaria, $printOnTerminal);
                if (!$r['ok'] || !$r['order_id']) {
                    // Un 4xx es un "no" claro: la máquina no recibió nada. Sin
                    // respuesta, o con un error interno de Mercado Pago, NO se
                    // sabe: tratarlo como error dejaría cobrar dos veces. Al
                    // consultar (repetir el envío) solo cuenta como "no" que los
                    // datos sean inválidos: lo demás no dice qué pasó con el primero.
                    $http = (int)($r['http'] ?? 0);
                    $rechazoClaro = !$r['ok'] && ($reenviando ? in_array($http, [400, 422], true)
                        : $http >= 400 && $http < 500 && $http !== 408);
                    if ($rechazoClaro) {
                        MpPointOrden::marcarError((int)$orden['id'], (string)$r['error']);
                    } else {
                        MpPointOrden::marcarIncierta((int)$orden['id'],
                            'No recibimos la respuesta de Mercado Pago. Puede que la máquina sí tenga el cobro.');
                    }
                    \responder_json($this->describirOrden(MpPointOrden::porId((int)$orden['id']), $negocioId));
                }
                MpPointOrden::marcarEnviada(
                    (int)$orden['id'], (string)$r['order_id'], $r['payment_id'], (string)$r['status'], $r['status_detail'],
                    $r['payment_method_tipo'], $r['payment_method_id'], $r['payment_monto'], $monto,
                    $medioPago, $condicionTributaria, $r['taxes_payer_condition']
                );
                // Al consultar, lo que devuelve el envío repetido puede ser la foto del
                // comienzo: se pregunta por el estado actual de esa orden.
                if ($reenviando) MpPointOrden::refrescar(MpPointOrden::porId((int)$orden['id']));
                // Se responde al tiro (antes se quedaba 9 segundos preguntando): la
                // caja necesita conocer cuanto antes el número de esta orden, y el
                // seguimiento ya lo hace ella con 'punto_estado'.
                \responder_json($this->describirOrden(MpPointOrden::porId((int)$orden['id']), $negocioId));
            }

            // Sondeo liviano: el navegador lo llama cada pocos segundos mientras
            // espera. Primero lee la fila local (barata); si no llegó Webhook hace
            // rato Y la orden sigue sin estado final, vuelve a consultar la API UNA
            // vez (nunca en bucle acá -- el bucle lo hace el navegador).
            if ($accion === 'punto_estado') {
                $ordenId = (int)($datos['orden_id'] ?? 0);
                $orden = $ordenId ? MpPointOrden::porId($ordenId) : null;
                if (!$orden || (int)$orden['negocio_id'] !== $negocioId) {
                    \responder_json(['error' => 'Esa orden no existe.'], 404);
                }
                session_write_close();
                if (MpPointOrden::creandoVencida($orden)) $orden = MpPointOrden::refrescar($orden);
                $finales = ['aprobada', 'rechazada', 'cancelada', 'expirada', 'reembolsada', 'revisar_medio'];
                $estaViejita = $orden['actualizado_en'] === null
                    || (time() - strtotime($orden['actualizado_en'])) >= 4;
                if (!in_array($orden['estado'], $finales, true) && $estaViejita && $orden['order_id']) {
                    require_once dirname(__DIR__, 2) . '/lib/mercadopago_point.php';
                    $config = \cargar_config();
                    $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
                    if ($token) {
                        $c = \mpp_consultar_orden($token, (string)$orden['order_id']);
                        if ($c['ok']) {
                            MpPointOrden::actualizarDesdeApi(
                                $ordenId, (string)$c['status'], $c['status_detail'], $c['payment_id'],
                                $c['payment_method_tipo'], $c['payment_method_id'], $c['payment_monto'], (float)$orden['monto'],
                                (string)($orden['medio'] ?? 'tarjeta'), $orden['condicion_tributaria'] ?? null, $c['taxes_payer_condition']
                            );
                            $orden = MpPointOrden::porId($ordenId);
                        }
                    }
                }
                // Se cobró sin conexión y la venta subió antes de que Mercado Pago
                // confirmara: el pago se une a esa venta apenas aparece.
                if ($orden['estado'] === 'aprobada' && !$orden['venta_id'] && !empty($orden['venta_uuid'])
                        && ($ya = Venta::porUuid((string)$orden['venta_uuid'])) && ($ya['estado'] ?? '') !== 'anulada') {
                    $this->unirConVenta($orden, $ya, $usuario, $negocioId);
                }
                \responder_json(['ok' => true, 'estado' => $orden['estado'], 'mensaje' => $orden['mensaje_error']]);
            }

            // Cancela una orden en curso (botón "Cancelar" mientras se espera, o al
            // cambiar de máquina/medio de pago). Nunca dispara un reembolso: solo
            // aplica a órdenes que todavía no están aprobadas.
            if ($accion === 'punto_cancelar') {
                require_once dirname(__DIR__, 2) . '/lib/mercadopago_point.php';
                $ordenId = (int)($datos['orden_id'] ?? 0);
                $orden = $ordenId ? MpPointOrden::porId($ordenId) : null;
                if (!$orden || (int)$orden['negocio_id'] !== $negocioId) {
                    \responder_json(['error' => 'Esa orden no existe.'], 404);
                }
                if ($orden['estado'] === 'aprobada') {
                    \responder_json(['error' => 'Ese cobro ya fue aprobado, no se puede cancelar.'], 409);
                }
                $config = \cargar_config();
                $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
                if (in_array($orden['estado'], ['rechazada', 'cancelada', 'expirada', 'error_conexion'], true)) {
                    \responder_json(['ok' => true, 'estado' => $orden['estado']]);
                }
                if (!$token || !$orden['order_id']) {
                    // Sin número de orden no hay cómo pedirle a Mercado Pago que la
                    // cancele, y la máquina podría tenerla: no se da por cancelada.
                    \responder_json(['error' => 'No se pudo confirmar la cancelación. Revisa la máquina antes de cobrar de nuevo.',
                        'estado' => $orden['estado']], 409);
                }
                session_write_close();
                $r = \mpp_cancelar_orden($token, (string)$orden['order_id'], $orden['estado'] === 'esperando');
                if (!$r['ok']) {
                    \responder_json(['error' => $r['error']], 409);
                }
                if (!$r['asincrono']) {
                    MpPointOrden::marcarCancelada($ordenId);
                }
                \responder_json(['ok' => true, 'estado' => $r['asincrono'] ? 'cancelando' : 'cancelada']);
            }

            // ---------- Tema visual (preferencia personal, sin auditoría) ----------
            if ($accion === 'tema') {
                $tema = (string)($datos['tema'] ?? '');
                if (!in_array($tema, ['clasico', 'oscuro', 'alta_visibilidad'], true)) {
                    \responder_json(['error' => 'Tema inválido.'], 400);
                }
                $marcaMs = $datos['marca'] ?? null;
                if (!is_numeric($marcaMs) || (int)$marcaMs <= 0) {
                    \responder_json(['error' => 'Falta la marca de tiempo del cambio.'], 400);
                }
                $marcaMs = (int)$marcaMs;
                // DATETIME(3) como texto ("AAAA-MM-DD HH:MM:SS.mmm"), el mismo
                // formato que devuelve MySQL — así Usuario::actualizarTema()
                // puede comparar la marca entrante contra la ya guardada como
                // simples strings. La marca la manda el POS ya corregida
                // contra el reloj del servidor (ver pos/index.php, api()),
                // nunca la hora cruda del equipo.
                $marca = date('Y-m-d H:i:s', intdiv($marcaMs, 1000))
                    . '.' . str_pad((string)($marcaMs % 1000), 3, '0', STR_PAD_LEFT);
                $resultado = Usuario::actualizarTema((int)$usuario['id'], $tema, $marca);
                \responder_json(['ok' => true] + $resultado);
            }

            // ---------- Cobrar ----------
            if ($accion === 'cobrar') {
                $this->cobrar($datos, $usuario, $sesion);
            }

            // ---------- Anular una venta del turno ----------
            if ($accion === 'anular') {
                $r = Venta::anular($usuario, (int)($datos['id'] ?? 0), (string)($datos['motivo'] ?? ''));
                $v = $r['venta'];
                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'anular_venta', null,
                    'Anuló la venta N° ' . $v['folio'] . ' de ' . \clp($v['total']) .
                    ' · Motivo: ' . trim((string)$datos['motivo']),
                    json_encode(['total' => $v['total'], 'fiado_revertido' => $r['fiado_revertido']]),
                    'venta', (int)$v['id'], $negocioId);
                \responder_json([
                    'ok' => true,
                    'folio' => (int)$v['folio'],
                    'fiado_revertido' => $r['fiado_revertido'],
                    // Sin costo ni ganancia: no le corresponden a la vendedora.
                    'resumen' => array_diff_key(CajaSesion::resumen((int)$sesion['id']),
                        ['costo_total' => 0, 'ganancia' => 0, 'ganancia_parcial' => 0, 'ventas_sin_costo' => 0]),
                ]);
            }

            // ---------- Devolver UN artículo de una venta (no la venta completa) ----------
            if ($accion === 'devolver_articulo') {
                $r = Venta::devolverArticulo($usuario, (int)($datos['item_id'] ?? 0));
                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'devolver_articulo', null,
                    'Devolvió "' . $r['nombre'] . '" de la venta N° ' . $r['folio']
                    . ' (' . \clp($r['monto']) . ')', null, null, null, $negocioId);
                \responder_json(['ok' => true, 'folio' => $r['folio'], 'monto' => $r['monto']]);
            }

            // ---------- Tickets en espera ----------
            if ($accion === 'espera_guardar') {
                $items = $datos['items'] ?? [];
                $total = Promocion::totalDelCarrito($negocioId, $items);
                // uuid opcional (lo manda el cambio de pestaña, que aparca el
                // carrito activo solo): si la conexión se cae y el navegador
                // reintenta con el MISMO uuid, guardar_espera() detecta que ya
                // existe y devuelve ese mismo ticket en vez de duplicarlo.
                $uuid = isset($datos['uuid']) && $datos['uuid'] !== '' ? (string)$datos['uuid'] : null;
                // orden: la posición de pestaña que el navegador ya le tenía a
                // este ticket (ver pos/index.php, ticketOrden) -- se mantiene
                // fija aunque pase de activo a pendiente.
                $orden = isset($datos['orden']) ? (int)$datos['orden'] : null;
                $t = Venta::guardarEspera($usuario, $sesion, $items,
                    trim((string)($datos['etiqueta'] ?? '')), round($total, 2), $uuid, $orden);
                \responder_json(['ok' => true, 'ticket' => $t, 'espera' => Venta::listarEspera((int)$sesion['id'])]);
            }

            if ($accion === 'espera_listar') {
                \responder_json(['ok' => true, 'espera' => Venta::listarEspera((int)$sesion['id'])]);
            }

            if ($accion === 'espera_tomar') {
                $t = Venta::tomarEspera((int)$sesion['id'], (int)($datos['id'] ?? 0));
                // Tickets guardados por versiones anteriores: traían el costo.
                foreach ($t['items'] ?? [] as $i => $_) unset($t['items'][$i]['costo_unitario']);
                \responder_json(['ok' => true, 'ticket' => $t,
                    'espera' => Venta::listarEspera((int)$sesion['id'])]);
            }

            if ($accion === 'espera_descartar') {
                $desc = Venta::descartarEspera((int)$sesion['id'], (int)($datos['id'] ?? 0));
                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'descartar_espera', null,
                    'Descartó un ticket en espera: ' . $desc, null, null, null, $negocioId);
                \responder_json(['ok' => true, 'espera' => Venta::listarEspera((int)$sesion['id'])]);
            }

            // ---------- Entrada / salida de efectivo (F7 / F8) ----------
            if ($accion === 'movimiento') {
                if ($esExpress) {
                    \responder_json(['error' => 'La Caja Express no maneja efectivo: no hay movimientos que registrar.'], 400);
                }
                $tipo = ($datos['tipo'] ?? '') === 'entrada' ? 'entrada' : 'salida';
                $monto = \parsear_monto((string)($datos['monto'] ?? ''));
                if ($monto === null || $monto <= 0) {
                    \responder_json(['error' => 'Indica un monto válido mayor que cero.'], 400);
                }
                $motivo = trim((string)($datos['motivo'] ?? ''));
                if ($tipo === 'salida' && $motivo === '') {
                    \responder_json(['error' => 'Escribe el motivo de la salida.'], 400);
                }
                // Integración Salidas de Caja <-> Gastos, Fase 2 (2026-12-11):
                // el uuid es obligatorio desde esta acción (lo genera el
                // navegador una sola vez por envío y lo reutiliza en cada
                // reintento, ver guardarMov() en pos/index.php) — protege
                // contra doble clic, reintento de red y solicitudes
                // simultáneas para CUALQUIER movimiento, no solo los gastos.
                $uuid = trim((string)($datos['uuid'] ?? ''));
                if ($uuid === '') {
                    \responder_json(['error' => 'Falta el identificador de la operación.'], 400);
                }

                $gastoDatos = null;
                if ($tipo === 'salida' && !empty($datos['es_gasto'])) {
                    // Mismo permiso que ya existía para registrar un gasto
                    // (gastos_registrar, vendedor) o el completo (gastos,
                    // admin) — nadie gana un permiso nuevo acá.
                    if (!\puede($usuario, 'gastos') && !\puede($usuario, 'gastos_registrar')) {
                        \responder_json(['error' => 'Sin permiso para registrar gastos.'], 403);
                    }
                    // Ya no se elige categoría desde la caja (rediseño del
                    // modal, 2026-12-11): toda salida marcada "Gasto del
                    // negocio" cae siempre en "Gastos de caja" — el admin la
                    // reclasifica después desde el módulo Gastos si corresponde.
                    $gastoDatos = ['categoria_id' => Gasto::categoriaGastosDeCaja()];
                }

                $r = CajaSesion::registrarMovimiento($usuario, (int)$sesion['id'], $tipo, $monto, $motivo, $uuid, $gastoDatos);
                // La auditoría de este movimiento (con o sin gasto vinculado)
                // ya la escribe registrar_movimiento_caja() dentro de su
                // propia transacción (Fase 1) — no se duplica acá, y un
                // reintento (uuid repetido) tampoco vuelve a auditar.
                \responder_json([
                    'ok' => true,
                    'mensaje' => ucfirst($tipo) . ' registrada: ' . \clp($monto)
                        . ($r['gasto_id'] !== null ? ' (gasto del negocio)' : ''),
                ]);
            }

            \responder_json(['error' => 'Acción desconocida.'], 400);
        } catch (\PDOException $e) {
            // Va antes que RuntimeException (PDOException la extiende): un error
            // de base de datos es una falla interna, no un dato mal ingresado, y
            // su texto técnico nunca se le muestra a la vendedora.
            error_log('pos_api (base de datos): ' . $e->getMessage());
            \responder_json(['error' => 'Ocurrió un error al procesar la operación.'], 500);
        } catch (\RuntimeException $e) {
            \responder_json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            error_log('pos_api (nuevo, corte 2b): ' . $e->getMessage());
            \responder_json(['error' => 'Ocurrió un error al procesar la operación.'], 500);
        }
    }

    /**
     * Cobrar. Ver web/CLAUDE.md "Protección de las ventas pendientes".
     *
     * `diferida` = la venta YA se cobró (cola sin conexión) y recién ahora llega.
     * Para esas la respuesta es siempre definitiva -- registrada, ya estaba
     * registrada, o resguardada para revisión --, porque la caja borra su copia
     * al recibirla. Un rechazo sin resguardo solo existe para un cobro en vivo,
     * donde la vendedora está mirando la pantalla y puede corregirlo.
     */
    private function cobrar(array $datos, array $usuario, array $sesion): void
    {
        $pdo = Database::pdo();
        $negocioId = (int)$sesion['negocio_id'];
        $uuid = trim((string)($datos['uuid'] ?? ''));
        if ($uuid === '') \responder_json(['error' => 'Falta el identificador de la venta.'], 400);
        $diferida = !empty($datos['diferida']);

        // 1) ¿Ya está? Primero que todo: si la venta quedó registrada pero la
        // respuesta no alcanzó a llegar a la caja, el reintento debe enterarse
        // aunque entretanto se haya cerrado esa caja o cambiado un precio.
        if ($previa = Venta::porUuid($uuid)) {
            $sumaPagos = array_sum(array_map(fn($p) => (float)($p['monto'] ?? 0), (array)($datos['pagos'] ?? [])));
            if ($sumaPagos <= 0 || abs($sumaPagos - Venta::totalOriginal((int)$previa['id'])) <= 1) {
                $this->responderVenta($uuid, $previa, true, (array)($datos['pagos'] ?? []));
            }
            // Mismo identificador pero OTRO importe: no es un reintento, es otra
            // venta (ej. el mismo ticket abierto en dos pestañas).
            if (!$diferida) {
                \responder_json(['error' => 'Este ticket ya se cobró como la venta N° ' . $previa['folio'] . ' por '
                    . \clp($previa['total']) . '. Revisa los productos y vuelve a presionar Cobrar solo si es otra venta.',
                    'uuid_usado' => true], 409);
            }
            $this->resguardar($this->uuidDerivado($uuid, $datos), $uuid, $datos, $usuario, $negocioId,
                'Tiene el mismo identificador que la venta N° ' . $previa['folio'] . ', pero otro importe.');
        }
        if ($enRevision = VentaRevision::porUuid($uuid)) {
            \responder_json(['ok' => true, 'uuid' => $uuid, 'revision' => true, 'motivo' => $enRevision['motivo']]);
        }

        // El cliente ya pagó ESTA venta con la máquina (o no se sabe) y ese pago no
        // viene incluido: registrarla con otro medio sería cobrarle dos veces.
        if (!$diferida && ($pagada = MpPointOrden::tarjetaSinResolver($negocioId, $uuid))) {
            $incluida = false;
            foreach ((array)($datos['pagos'] ?? []) as $p) $incluida = $incluida || (int)($p['orden_id'] ?? 0) === (int)$pagada['id'];
            if (!$incluida) {
                \responder_json(['error' => $pagada['estado'] === 'aprobada'
                        ? 'El cliente ya pagó esta venta con tarjeta en la máquina. No vuelvas a cobrarle.'
                        : 'Esta venta tiene un cobro con tarjeta sin resolver. Consulta el estado del pago antes de cobrar.',
                    'ya_pagado' => $this->describirOrden($pagada, $negocioId)], 409);
            }
        }

        // 2) ¿De quién es? Una venta puede llegar mucho después, desde otra
        // sesión: nunca se reasigna en silencio a quien esté sincronizando.
        $instalacion = trim((string)($datos['instalacion_id'] ?? ''));
        $usuarioId   = (int)($datos['usuario_id'] ?? 0);
        $sesionId    = (int)($datos['caja_sesion_id'] ?? 0);
        $esDeEstaSesion = ($instalacion === '' || $instalacion === Configuracion::instalacionId())
            && ($usuarioId === 0 || $usuarioId === (int)$usuario['id'])
            && ($sesionId === 0 || $sesionId === (int)$sesion['id']);
        if (!empty($datos['resguardar'])) {
            // La caja ya lo intentó varias veces y el servidor falló siempre.
            $this->resguardar($uuid, $uuid, $datos, $usuario, $negocioId,
                'No se pudo registrar tras varios intentos: ' . trim((string)($datos['motivo_caja'] ?? 'error interno.')));
        }
        // Venta en cola de una versión antigua, sin identificar la caja: no hay
        // cómo saber de qué turno es.
        if ($esDeEstaSesion && $diferida && ($usuarioId === 0 || $sesionId === 0)) $esDeEstaSesion = false;
        if (!$esDeEstaSesion) {
            $a = Venta::atribuir($datos);
            if ($a['motivo'] !== null) {
                $this->resguardar($uuid, $uuid, $datos, $usuario, $negocioId, $a['motivo']);
            }
            [$sesion, $vendedora] = [$a['sesion'], $a['usuario']];
        } else {
            $vendedora = $usuario;
        }

        // 3) Registrar.
        try {
            $c = Venta::prepararCobro($datos, $sesion, $diferida);
            $r = Venta::registrar($vendedora, $sesion, $uuid, $c['items'], $c['pagos'], $c['pago_con'],
                $diferida || !$esDeEstaSesion ? 'offline' : 'online', '', $c['cliente_id'],
                trim((string)($datos['creado_en'] ?? '')) ?: null, $diferida);
        } catch (\PDOException $e) {
            throw $e;                       // falla interna: la caja lo reintenta
        } catch (\RuntimeException $e) {
            if (!$diferida) throw $e;       // cobro en vivo: la vendedora corrige
            $this->resguardar($uuid, $uuid, $datos, $usuario, $negocioId, $e->getMessage());
        }

        $v = $r['venta'];
        if (!$r['duplicada']) {
            $desc = [];
            foreach ($c['pagos'] as $p) $desc[] = $p['medio'] . ' ' . \clp($p['monto']);
            \registrar_auditoria($pdo, $usuario, 'ventas', 'venta', $c['cliente_id'],
                'Venta N° ' . $v['folio'] . ' por ' . \clp($v['total']) . ' (' . implode(' + ', $desc) . ')'
                . ($diferida ? ' · cobrada sin conexión el ' . date('d-m-Y H:i', strtotime($v['fecha'])) : ''),
                null, 'venta', (int)$v['id'], (int)$v['negocio_id']);
        }
        $this->responderVenta($uuid, $v, $r['duplicada'], $c['pagos']);
    }

    /** Responde una venta registrada (y termina). */
    private function responderVenta(string $uuid, array $v, bool $duplicada, array $pagos): void
    {
        \responder_json([
            'ok' => true,
            'uuid' => $uuid,
            'duplicada' => $duplicada,
            'venta' => [
                'id' => (int)$v['id'], 'folio' => (int)$v['folio'],
                'total' => (float)$v['total'],
                'pago_con' => $v['pago_con'] !== null ? (float)$v['pago_con'] : null,
                'vuelto' => (float)$v['vuelto'],
                'fiado'  => array_sum(array_map(
                    fn($p) => ($p['medio'] ?? '') === 'credito' ? (float)$p['monto'] : 0, $pagos)),
                'medios' => implode('+', array_map(fn($p) => (string)($p['medio'] ?? ''), $pagos)),
            ],
        ]);
    }

    /**
     * Guarda la venta completa para que un administrador la resuelva (Auditoría)
     * y responde que quedó resguardada. $uuidCaja es el que espera la caja.
     */
    private function resguardar(string $uuid, string $uuidCaja, array $datos, array $usuario,
                                int $negocioId, string $motivo): void
    {
        // El negocio de la caja original, no el de quien esté sincronizando.
        $original = CajaSesion::porId((int)($datos['caja_sesion_id'] ?? 0));
        if ($original) $negocioId = (int)$original['negocio_id'];

        $nueva = VentaRevision::porUuid($uuid) === null;
        VentaRevision::guardar($uuid, $datos, $motivo, $negocioId);
        if ($nueva) {
            \registrar_auditoria(Database::pdo(), $usuario, 'ventas', 'venta_pendiente_revision',
                null, 'Venta ' . $uuid . ' quedó pendiente de revisión: ' . $motivo,
                null, 'venta_revision', null, $negocioId);
        }
        \responder_json(['ok' => true, 'uuid' => $uuidCaja, 'revision' => true, 'motivo' => $motivo]);
    }

    /** uuid estable para una venta que llegó con el identificador de otra: el
     *  mismo contenido da siempre el mismo uuid, así reintentar no la repite. */
    private function uuidDerivado(string $uuid, array $datos): string
    {
        $h = md5($uuid . json_encode([$datos['items'] ?? [], $datos['pagos'] ?? []]));
        return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-'
             . substr($h, 16, 4) . '-' . substr($h, 20, 12);
    }

    /** Lee el cuerpo JSON de la petición (igual que pos_api.php). */
    private function cuerpoJson(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    /** Lo que la caja necesita saber de una orden, siempre con la misma forma. */
    private function describirOrden(array $orden, int $negocioId): array
    {
        $terminal = MpPointTerminal::porId($negocioId, (string)$orden['terminal_id']);
        return [
            'estado' => $orden['estado'],
            'orden_id' => (int)$orden['id'],
            'intento_id' => $orden['external_reference'],
            'monto' => (float)$orden['monto'],
            'medio' => (string)($orden['medio'] ?? 'tarjeta'),
            'condicion_tributaria' => $orden['condicion_tributaria'] ?? null,
            'terminal_id' => $orden['terminal_id'],
            'terminal_nombre' => $terminal ? MpPointTerminal::nombreMostrar($terminal) : $orden['terminal_id'],
            'mensaje' => $orden['mensaje_error'],
            'venta_uuid' => $orden['venta_uuid'] ?? null,
            'venta' => !empty($orden['venta_datos']) ? json_decode((string)$orden['venta_datos'], true) : null,
        ];
    }

    /**
     * El cobro de esta caja que todavía necesita a la vendedora: sigue en la
     * máquina, quedó sin respuesta, o se aprobó y su venta no está registrada.
     * Si la venta de esa orden YA existe, no hay nada pendiente: se unen. Un
     * pago aprobado que esa venta no refleja queda en Auditoría, porque el
     * cliente pudo pagar dos veces.
     */
    private function cobroPendiente(array $sesion, array $usuario, int $negocioId): ?array
    {
        foreach (MpPointOrden::necesitanAtencion((int)$sesion['id']) as $orden) {
            $orden = MpPointOrden::refrescar($orden);
            if (in_array($orden['estado'], ['rechazada', 'cancelada', 'expirada', 'error_conexion', 'reembolsada'], true)) continue;
            $uuid = (string)($orden['venta_uuid'] ?? '');
            if ($uuid !== '' && in_array($orden['estado'], ['aprobada', 'revisar_medio', 'envio_incierto'], true)) {
                if ($venta = Venta::porUuid($uuid)) {
                    if (($venta['estado'] ?? '') === 'anulada') {
                        if ($orden['estado'] === 'aprobada') continue; // al anular se libera a propósito
                    }
                    $this->unirConVenta($orden, $venta, $usuario, $negocioId);
                    continue;
                }
                if (VentaRevision::porUuid($uuid)) {               // la resuelve un administrador
                    if ($orden['estado'] === 'envio_incierto') MpPointOrden::marcarError((int)$orden['id'], 'Su venta quedó en revisión.');
                    continue;
                }
            }
            return $this->describirOrden($orden, $negocioId);
        }
        return null;
    }

    private function unirConVenta(array $orden, array $venta, array $usuario, int $negocioId): void
    {
        $reflejado = $orden['estado'] !== 'aprobada' || (int)Database::valor(
            'SELECT COUNT(*) FROM venta_pagos WHERE venta_id = ? AND medio = ? AND ABS(monto - ?) < 1',
            [(int)$venta['id'], (string)$orden['medio'], (float)$orden['monto']]
        ) > 0;
        if (!MpPointOrden::vincularAVenta((int)$orden['id'], (int)$venta['id'])) return;
        if (!$reflejado) {
            \registrar_auditoria(Database::pdo(), $usuario, 'ventas', 'posible_cobro_repetido', null,
                'La máquina aprobó ' . \clp($orden['monto']) . ' para la venta N° ' . $venta['folio']
                . ', que ya estaba registrada con otro medio de pago. El cliente pudo pagar dos veces: revísalo en Mercado Pago.',
                null, 'venta', (int)$venta['id'], $negocioId);
        }
    }
}
