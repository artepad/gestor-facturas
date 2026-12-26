<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\Database;
use App\Models\Aviso;
use App\Models\CajaSesion;
use App\Models\Configuracion;
use App\Models\Gasto;
use App\Models\NegocioMercadoPago;
use App\Models\Promocion;
use App\Models\TransferenciaReserva;
use App\Models\Usuario;
use App\Models\Venta;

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
            // ---------- Catálogo completo (la caja lo guarda en el PC) ----------
            if ($accion === 'catalogo') {
                $firma = Venta::firmaCatalogo();
                if (($_GET['firma'] ?? '') === $firma) {
                    \responder_json(['ok' => true, 'sin_cambios' => true, 'firma' => $firma,
                                      'instalacion_id' => Configuracion::instalacionId()]);
                }
                \responder_json([
                    'ok' => true,
                    'sin_cambios' => false,
                    'firma' => $firma,
                    'instalacion_id' => Configuracion::instalacionId(),
                    'productos' => Venta::catalogoParaPos(),
                    'promos' => Promocion::vigentes($negocioId),
                ]);
            }

            if ($accion === 'promos') {
                \responder_json(['ok' => true, 'promos' => Promocion::vigentes($negocioId)]);
            }

            if ($accion === 'buscar') {
                $q = Request::get('q');
                $filas = Venta::buscarProducto($q);
                $out = array_map(fn($p) => [
                    'producto_id'     => (int)$p['id'],
                    'codigo'          => $p['codigo'],
                    'nombre'          => $p['nombre'],
                    'precio_unitario' => (float)$p['precio_venta'],
                    'costo_unitario'  => $p['precio_costo'] !== null ? (float)$p['precio_costo'] : null,
                    'departamento'    => $p['departamento'],
                    'proveedor'       => $p['proveedor'],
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
                $uuid = trim((string)($datos['uuid'] ?? ''));
                if ($uuid === '') \responder_json(['error' => 'Falta el identificador de la venta.'], 400);

                $items = $datos['items'] ?? [];
                // Sin "efectivo" en la lista, cualquier intento de pagar en
                // efectivo cae solo en el "Medio de pago desconocido" de más
                // abajo — mismo mensaje, sin duplicar la validación.
                $MEDIOS = $esExpress
                        ? ['tarjeta', 'transferencia', 'credito']
                        : ['efectivo', 'tarjeta', 'transferencia', 'credito'];

                // Total CON promociones, igual que registrar_venta(): si se usara
                // el precio de lista, los pagos no cuadrarían con lo que el
                // cliente realmente debe pagar.
                $total = round(Promocion::totalDelCarrito($negocioId, $items), 2);

                $pagos = [];
                if (!empty($datos['pagos']) && is_array($datos['pagos'])) {
                    foreach ($datos['pagos'] as $p) {
                        $m = (string)($p['medio'] ?? '');
                        $mo = round((float)($p['monto'] ?? 0), 2);
                        if (!in_array($m, $MEDIOS, true)) {
                            \responder_json(['error' => $esExpress && $m === 'efectivo'
                                ? 'La Caja Express no acepta efectivo.'
                                : 'Medio de pago desconocido: ' . $m], 400);
                        }
                        if ($mo <= 0) continue;
                        // reserva_token: id de la reserva de transferencia_reservas que
                        // dejó 'verificar_transferencia' (ver más arriba) -- opcional,
                        // solo cuando esa transferencia se verificó antes de cobrar.
                        // Se revalida de nuevo acá abajo, dentro de la transacción de
                        // la venta (Venta::registrar -> registrar_venta(), lib/pos.php):
                        // nunca se confía en que sigue vigente solo porque el navegador
                        // lo mande.
                        $pagos[] = ['medio' => $m, 'monto' => $mo,
                                    'referencia' => trim((string)($p['referencia'] ?? '')),
                                    'reserva_token' => isset($p['reserva_token']) && $p['reserva_token']
                                        ? (int)$p['reserva_token'] : null];
                    }
                } else {
                    $medio = (string)($datos['medio'] ?? ($esExpress ? 'tarjeta' : 'efectivo'));
                    if (!in_array($medio, $MEDIOS, true)) {
                        \responder_json(['error' => $esExpress && $medio === 'efectivo'
                            ? 'La Caja Express no acepta efectivo.'
                            : 'Medio de pago desconocido: ' . $medio], 400);
                    }
                    $pagos = [['medio' => $medio, 'monto' => $total]];
                }
                if (!$pagos) \responder_json(['error' => 'Indica cómo paga el cliente.'], 400);

                $sumaPagos = 0.0;
                $efectivo = 0.0;
                foreach ($pagos as $p) {
                    $sumaPagos += $p['monto'];
                    if ($p['medio'] === 'efectivo') $efectivo += $p['monto'];
                }
                if (abs($sumaPagos - $total) > 1) {
                    $falta = $total - $sumaPagos;
                    \responder_json(['error' => $falta > 0
                        ? 'Faltan ' . \clp($falta) . ' por cubrir.'
                        : 'Los pagos superan el total en ' . \clp(-$falta) . '.'], 400);
                }

                $pagoCon = isset($datos['pago_con']) && $datos['pago_con'] !== ''
                         ? (float)$datos['pago_con'] : null;
                if ($pagoCon !== null && $efectivo > 0 && $pagoCon + 1 < $efectivo) {
                    \responder_json(['error' => 'El efectivo recibido es menor que la parte en efectivo.'], 400);
                }
                if ($efectivo <= 0) $pagoCon = null;

                $clienteId = isset($datos['cliente_id']) && $datos['cliente_id']
                           ? (int)$datos['cliente_id'] : null;

                // ---------- Atribución de ventas offline (ver web/CLAUDE.md
                // "Atribución de ventas offline"): una venta encolada sin
                // conexión puede llegar a sincronizar mucho después, desde
                // OTRO dispositivo/sesión (ej. una vendedora vendió sin
                // señal, cerró sesión, y otra persona abrió su propia caja en
                // el mismo celular antes de que esa venta lograra subir). El
                // navegador manda quién/dónde fue la venta REALMENTE
                // (instalacion_id/usuario_id/caja_sesion_id/creado_en, además
                // del uuid de siempre) -- nunca se reasigna en silencio a
                // quien esté sincronizando ahora. Campos opcionales: un
                // navegador viejo que no los mande sigue funcionando igual
                // que antes (camino normal, sesión actual). ----------
                $instalacionIdServidor = Configuracion::instalacionId();
                $instalacionIdPayload  = trim((string)($datos['instalacion_id'] ?? ''));
                $usuarioIdPayload      = (int)($datos['usuario_id'] ?? 0);
                $cajaSesionIdPayload   = (int)($datos['caja_sesion_id'] ?? 0);
                $creadoEnPayload       = trim((string)($datos['creado_en'] ?? '')) ?: null;

                $pareceSesionActual =
                    ($instalacionIdPayload === '' || $instalacionIdPayload === $instalacionIdServidor)
                    && ($usuarioIdPayload === 0 || $usuarioIdPayload === (int)$usuario['id'])
                    && ($cajaSesionIdPayload === 0 || $cajaSesionIdPayload === (int)$sesion['id']);

                $sesionReg = $sesion;
                $usuarioReg = $usuario;
                $origenReg = 'online';
                $motivoRevision = null;

                if (!$pareceSesionActual) {
                    $origenReg = 'offline';
                    if ($instalacionIdPayload !== '' && $instalacionIdPayload !== $instalacionIdServidor) {
                        $motivoRevision = 'Instalación distinta a esta (el dispositivo tenía datos de otra base de datos/instalación).';
                    } elseif ($instalacionIdPayload === '') {
                        $motivoRevision = 'Venta sin identificador de instalación (quedó en cola antes de este control).';
                    } elseif (!$cajaSesionIdPayload) {
                        $motivoRevision = 'Faltan los datos de la caja/usuario original de la venta.';
                    } else {
                        $sesionOriginal = CajaSesion::porId($cajaSesionIdPayload);
                        if (!$sesionOriginal) {
                            $motivoRevision = 'La sesión de caja original ya no existe.';
                        } elseif (($sesionOriginal['estado'] ?? '') !== 'abierta') {
                            $motivoRevision = 'La caja original ya está cerrada; su corte ya pudo haberse generado.';
                        } else {
                            $usuarioOriginal = $usuarioIdPayload ? Usuario::porId($usuarioIdPayload) : null;
                            if (!$usuarioOriginal) {
                                $motivoRevision = 'El usuario original de la venta ya no existe.';
                            } elseif ((int)$sesionOriginal['usuario_apertura'] !== $usuarioIdPayload) {
                                $motivoRevision = 'La caja original no pertenece a ese usuario.';
                            } elseif (!\puede_ver_negocio($usuarioOriginal, (int)$sesionOriginal['negocio_id'])) {
                                $motivoRevision = 'El usuario original ya no tiene acceso a ese negocio.';
                            } else {
                                // Todo coherente y la caja original SIGUE abierta:
                                // se registra con la identidad ORIGINAL (nunca con
                                // la de quien está sincronizando ahora).
                                $sesionReg = $sesionOriginal;
                                $usuarioReg = $usuarioOriginal;
                                $motivoRevision = null;
                            }
                        }
                    }
                }

                if ($motivoRevision !== null) {
                    // Nunca se pierde ni se reasigna en silencio: queda guardada
                    // completa para que un administrador la revise (Auditoría).
                    Venta::registrarParaRevision([
                        'uuid' => $uuid, 'negocio_id' => $negocioId,
                        'usuario_id' => $usuarioIdPayload ?: null,
                        'caja_sesion_id' => $cajaSesionIdPayload ?: null,
                        'instalacion_id' => $instalacionIdPayload ?: null,
                        'motivo' => $motivoRevision,
                        'payload' => json_encode($datos, JSON_UNESCAPED_UNICODE),
                    ]);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'venta_pendiente_revision',
                        null, 'Venta ' . $uuid . ' quedó pendiente de revisión: ' . $motivoRevision,
                        null, 'venta_revision', null, $negocioId);
                    \responder_json(['ok' => true, 'revision' => true, 'motivo' => $motivoRevision]);
                }

                $r = Venta::registrar($usuarioReg, $sesionReg, $uuid, $items, $pagos, $pagoCon, $origenReg,
                    '', $clienteId, $creadoEnPayload);
                $v = $r['venta'];
                if (!$r['duplicada']) {
                    $desc = [];
                    foreach ($pagos as $p) $desc[] = $p['medio'] . ' ' . \clp($p['monto']);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'venta', $clienteId,
                        'Venta N° ' . $v['folio'] . ' por ' . \clp($v['total']) .
                        ' (' . implode(' + ', $desc) . ')', null, 'venta', (int)$v['id'], $negocioId);
                }
                \responder_json([
                    'ok' => true,
                    'duplicada' => $r['duplicada'],
                    'venta' => [
                        'id' => (int)$v['id'], 'folio' => (int)$v['folio'],
                        'total' => (float)$v['total'],
                        'pago_con' => $v['pago_con'] !== null ? (float)$v['pago_con'] : null,
                        'vuelto' => (float)$v['vuelto'],
                        'fiado'  => array_sum(array_map(
                            fn($p) => $p['medio'] === 'credito' ? $p['monto'] : 0, $pagos)),
                        'medios' => implode('+', array_map(fn($p) => $p['medio'], $pagos)),
                    ],
                ]);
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
                    'resumen' => CajaSesion::resumen((int)$sesion['id']),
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
        } catch (\RuntimeException $e) {
            \responder_json(['error' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            error_log('pos_api (nuevo, corte 2b): ' . $e->getMessage());
            \responder_json(['error' => 'Ocurrió un error al procesar la operación.'], 500);
        }
    }

    /** Lee el cuerpo JSON de la petición (igual que pos_api.php). */
    private function cuerpoJson(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }
}
