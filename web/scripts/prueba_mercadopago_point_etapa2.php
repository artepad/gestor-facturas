<?php
/**
 * Prueba de la Etapa 2 de Mercado Pago Point (efectivo + IVA seleccionable,
 * ver web/CLAUDE.md "Mercado Pago Point") -- ejercita directamente
 * lib/mercadopago_point.php, App\Models\MpPointOrden, App\Models\
 * NegocioMercadoPago y lib/pos.php::registrar_venta()/anular_venta(), SIN
 * red ni credenciales reales (transporte simulado, mismo patrón que las
 * pruebas anteriores de este módulo).
 *
 * Todo corre dentro de una transacción que SIEMPRE se revierte al final
 * (haya fallado una prueba o no): no deja órdenes/ventas de prueba ni
 * modifica nada real, mismo espíritu que scripts/prueba_avisos.php.
 *
 * Uso (contra el XAMPP local, con MySQL corriendo):
 *   php web/scripts/prueba_mercadopago_point_etapa2.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script es solo de consola.');
}

// Igual que prueba_avisos.php: fuerza el ambiente LOCAL, nunca producción.
$_SERVER['HTTP_HOST'] = 'localhost';

require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../lib/mercadopago_point.php';

use App\Core\Database;
use App\Models\MpPointOrden;
use App\Models\NegocioMercadoPago;

$pdo = Database::pdo();

$baseActual = (string)Database::valor('SELECT DATABASE()');
if ($baseActual !== 'minimark_local') {
    fwrite(STDERR, "Esto no apunta a la base local de pruebas (conectado a '$baseActual'). Se cancela.\n");
    exit(1);
}

$fallas = 0;
$total = 0;

function afirmar(string $nombre, bool $ok, int &$total, int &$fallas): void
{
    $total++;
    if (!$ok) $fallas++;
    printf("  %-70s %s\n", $nombre, $ok ? 'OK' : 'FALLA');
}

/** Transporte simulado para mpp_crear_orden()/mpp_consultar_orden(): captura
 * el cuerpo enviado y devuelve la respuesta fabricada que se le indique. */
function transporteFijo(int $codigoHttp, ?array $respuesta, ?array &$cuerpoCapturado = null): callable
{
    return function (string $metodo, string $url, string $token, ?array $body = null, array $headers = []) use ($codigoHttp, $respuesta, &$cuerpoCapturado) {
        if ($body !== null) $cuerpoCapturado = $body;
        return [$codigoHttp, $respuesta];
    };
}

$pdo->beginTransaction();
try {
    $negocioId = (int)Database::valor('SELECT id FROM negocios WHERE activo = 1 ORDER BY id LIMIT 1');
    if (!$negocioId) {
        throw new RuntimeException('No hay negocios activos para probar (crea al menos uno).');
    }

    echo "=== lib/mercadopago_point.php: mpp_payer_condition() ===\n";
    afirmar('afecta -> payment_taxable_iva', mpp_payer_condition('afecta') === 'payment_taxable_iva', $total, $fallas);
    afirmar('exenta -> payment_exempt_iva', mpp_payer_condition('exenta') === 'payment_exempt_iva', $total, $fallas);
    afirmar('valor desconocido -> payment_taxable_iva (fail-safe)', mpp_payer_condition('otra_cosa') === 'payment_taxable_iva', $total, $fallas);

    echo "\n=== mpp_crear_orden(): cuerpo de la orden (efectivo, exenta, impresión automática) ===\n";
    $cuerpo = null;
    $r = mpp_crear_orden('token-falso', 'TERM-1', 3500, 'intento-1', 'PT3M',
        transporteFijo(201, ['id' => 'ORD-1', 'status' => 'created', 'status_detail' => null,
            'transactions' => ['payments' => [['id' => 'PAY-1', 'amount' => '3500']]],
            'taxes' => [['payer_condition' => 'payment_exempt_iva']]], $cuerpo),
        'efectivo', 'exenta', 'seller_ticket');
    afirmar('ok=true', $r['ok'] === true, $total, $fallas);
    afirmar('taxes en la RAÍZ del cuerpo (nunca dentro de payments)', isset($cuerpo['taxes'][0]['payer_condition']), $total, $fallas);
    afirmar('taxes.payer_condition = payment_exempt_iva', ($cuerpo['taxes'][0]['payer_condition'] ?? null) === 'payment_exempt_iva', $total, $fallas);
    afirmar('taxes NUNCA queda dentro de transactions.payments[0]', !array_key_exists('taxes', $cuerpo['transactions']['payments'][0]), $total, $fallas);
    afirmar('config.payment_method.default_type = cash (medio efectivo)', ($cuerpo['config']['payment_method']['default_type'] ?? null) === 'cash', $total, $fallas);
    afirmar('config.point.print_on_terminal = seller_ticket (impresión automática activada)', ($cuerpo['config']['point']['print_on_terminal'] ?? null) === 'seller_ticket', $total, $fallas);
    afirmar('taxes_payer_condition leído de la respuesta', $r['taxes_payer_condition'] === 'payment_exempt_iva', $total, $fallas);

    echo "\n=== mpp_crear_orden(): tarjeta, afecta, sin impresión (valores por defecto) ===\n";
    $cuerpo2 = null;
    mpp_crear_orden('token-falso', 'TERM-1', 3500, 'intento-2', 'PT3M',
        transporteFijo(201, ['id' => 'ORD-2', 'status' => 'created',
            'transactions' => ['payments' => [['id' => 'PAY-2', 'amount' => '3500']]],
            'taxes' => [['payer_condition' => 'payment_taxable_iva']]], $cuerpo2),
        'tarjeta', 'afecta', 'no_ticket');
    afirmar('config.payment_method NUNCA se manda para tarjeta (conserva débito/crédito/prepago)', !array_key_exists('payment_method', $cuerpo2['config']), $total, $fallas);
    afirmar('taxes = payment_taxable_iva (afecta)', ($cuerpo2['taxes'][0]['payer_condition'] ?? null) === 'payment_taxable_iva', $total, $fallas);
    afirmar('print_on_terminal = no_ticket (default)', ($cuerpo2['config']['point']['print_on_terminal'] ?? null) === 'no_ticket', $total, $fallas);

    echo "\n=== MpPointOrden::mapearEstadoLocal(): validación de medio por tipo ===\n";
    afirmar('tarjeta + credit_card + monto exacto -> aprobada',
        MpPointOrden::mapearEstadoLocal('processed', null, 'credit_card', 3500.0, 3500.0, 'tarjeta') === 'aprobada', $total, $fallas);
    afirmar('tarjeta + cash -> revisar_medio (el cliente pagó efectivo, no tarjeta)',
        MpPointOrden::mapearEstadoLocal('processed', null, 'cash', 3500.0, 3500.0, 'tarjeta') === 'revisar_medio', $total, $fallas);
    afirmar('efectivo + cash + monto exacto -> aprobada',
        MpPointOrden::mapearEstadoLocal('processed', null, 'cash', 3500.0, 3500.0, 'efectivo') === 'aprobada', $total, $fallas);
    afirmar('efectivo + credit_card -> revisar_medio (pagó con tarjeta, no efectivo)',
        MpPointOrden::mapearEstadoLocal('processed', null, 'credit_card', 3500.0, 3500.0, 'efectivo') === 'revisar_medio', $total, $fallas);
    afirmar('efectivo + cash + monto distinto -> revisar_medio',
        MpPointOrden::mapearEstadoLocal('processed', null, 'cash', 1000.0, 3500.0, 'efectivo') === 'revisar_medio', $total, $fallas);
    afirmar('medioPago por defecto sigue siendo tarjeta (compatibilidad hacia atrás)',
        MpPointOrden::mapearEstadoLocal('processed', null, 'debit_card', 3500.0, 3500.0) === 'aprobada', $total, $fallas);

    echo "\n=== MpPointOrden::crearPendiente()/marcarEnviada(): medio + condición tributaria + advertencia ===\n";
    [$ordenEf, $yaExistia1] = MpPointOrden::crearPendiente(
        $negocioId, null, null, 'TERM-TEST', 'etapa2-efectivo-' . uniqid(), 3500.0, 'idem-' . uniqid(),
        'efectivo', 'exenta'
    );
    afirmar('crearPendiente() guarda medio=efectivo', $ordenEf['medio'] === 'efectivo', $total, $fallas);
    afirmar('crearPendiente() guarda condicion_tributaria=exenta', $ordenEf['condicion_tributaria'] === 'exenta', $total, $fallas);
    afirmar('no existía antes (yaExistia=false)', $yaExistia1 === false, $total, $fallas);

    MpPointOrden::marcarEnviada(
        (int)$ordenEf['id'], 'ORD-EF-1', 'PAY-EF-1', 'processed', null,
        'cash', 'cash', 3500.0, 3500.0, 'efectivo', 'exenta', 'payment_exempt_iva'
    );
    $ordenEf = MpPointOrden::porId((int)$ordenEf['id']);
    afirmar('efectivo + cash + taxes coincide -> aprobada, sin advertencia', $ordenEf['estado'] === 'aprobada' && $ordenEf['mensaje_error'] === null, $total, $fallas);

    // Misma orden, pero simulando que Mercado Pago confirma una condición
    // tributaria DISTINTA a la pedida -- nunca se da por buena en silencio.
    [$ordenEf2, ] = MpPointOrden::crearPendiente(
        $negocioId, null, null, 'TERM-TEST', 'etapa2-efectivo2-' . uniqid(), 3500.0, 'idem-' . uniqid(),
        'efectivo', 'afecta'
    );
    MpPointOrden::marcarEnviada(
        (int)$ordenEf2['id'], 'ORD-EF-2', 'PAY-EF-2', 'processed', null,
        'cash', 'cash', 3500.0, 3500.0, 'efectivo', 'afecta', 'payment_exempt_iva'
    );
    $ordenEf2 = MpPointOrden::porId((int)$ordenEf2['id']);
    afirmar('aprobada igual (el medio/monto sí coincide)', $ordenEf2['estado'] === 'aprobada', $total, $fallas);
    afirmar('advertencia explícita si taxes devuelto != solicitado', $ordenEf2['mensaje_error'] !== null && str_contains($ordenEf2['mensaje_error'], 'distinta'), $total, $fallas);

    // Mercado Pago no informa taxes en absoluto.
    [$ordenEf3, ] = MpPointOrden::crearPendiente(
        $negocioId, null, null, 'TERM-TEST', 'etapa2-efectivo3-' . uniqid(), 3500.0, 'idem-' . uniqid(),
        'efectivo', 'afecta'
    );
    MpPointOrden::marcarEnviada(
        (int)$ordenEf3['id'], 'ORD-EF-3', 'PAY-EF-3', 'processed', null,
        'cash', 'cash', 3500.0, 3500.0, 'efectivo', 'afecta', null
    );
    $ordenEf3 = MpPointOrden::porId((int)$ordenEf3['id']);
    afirmar('advertencia si Mercado Pago no informó taxes', $ordenEf3['mensaje_error'] !== null && str_contains($ordenEf3['mensaje_error'], 'no informó'), $total, $fallas);

    echo "\n=== MpPointOrden: efectivo rechazado/revisar_medio -- la venta se registra igual ===\n";
    [$ordenEfFallida, ] = MpPointOrden::crearPendiente(
        $negocioId, null, null, 'TERM-TEST', 'etapa2-efectivo-fallo-' . uniqid(), 2000.0, 'idem-' . uniqid(),
        'efectivo', 'afecta'
    );
    MpPointOrden::marcarEnviada(
        (int)$ordenEfFallida['id'], 'ORD-EF-4', null, 'processed', null,
        'account_money', null, 2000.0, 2000.0, 'efectivo', 'afecta', 'payment_taxable_iva'
    );
    $ordenEfFallida = MpPointOrden::porId((int)$ordenEfFallida['id']);
    afirmar('pagó con dinero en cuenta MP, no efectivo -> revisar_medio', $ordenEfFallida['estado'] === 'revisar_medio', $total, $fallas);

    require_once __DIR__ . '/../lib/pos.php';
    $usuarioFalso = ['id' => null, 'rol' => 'admin'];
    // Sesión de caja de prueba, real (registrar_venta()/anular_venta() exigen
    // una fila válida y abierta en caja_sesiones) -- se revierte con todo lo
    // demás al final, nunca queda guardada.
    $pdo->prepare(
        "INSERT INTO caja_sesiones (uuid, negocio_id, caja, tipo, usuario_apertura, fondo_inicial, abierto_en, estado)
         VALUES (?, ?, 'Prueba Etapa 2', 'fisica', NULL, 0, NOW(), 'abierta')"
    )->execute(['sesion-prueba-' . uniqid(), $negocioId]);
    $cajaSesionId = (int)$pdo->lastInsertId();
    $sesionFalsa = ['id' => $cajaSesionId, 'negocio_id' => $negocioId, 'caja' => 'Prueba Etapa 2', 'tipo' => 'fisica'];
    $lineas = [[
        'producto_id' => null, 'codigo' => 'TEST', 'nombre' => 'Producto de prueba',
        'departamento' => null, 'proveedor' => null, 'cantidad' => 1,
        'precio_unitario' => 2000, 'descuento' => 0, 'total' => 2000,
        'costo_unitario' => null, 'afecto_iva' => 1, 'promocion_id' => null,
    ]];
    $resultado = registrar_venta($pdo, $usuarioFalso, $sesionFalsa, 'uuid-' . uniqid(),
        $lineas, [['medio' => 'efectivo', 'monto' => 2000, 'orden_id' => (int)$ordenEfFallida['id'],
                   'condicion_tributaria' => 'afecta']],
        null, 'online', '', null, null);
    $ventaId = (int)$resultado['venta']['id'];
    $pagoGuardado = Database::uno('SELECT * FROM venta_pagos WHERE venta_id = ?', [$ventaId]);
    afirmar('la venta se registró aunque la orden no fue aprobada (nunca bloquea)', $ventaId > 0, $total, $fallas);
    afirmar('verificado_automaticamente = 0 (nunca se inventa una verificación)', (int)$pagoGuardado['verificado_automaticamente'] === 0, $total, $fallas);
    afirmar('condicion_tributaria quedó registrada igual (afecta)', $pagoGuardado['condicion_tributaria'] === 'afecta', $total, $fallas);
    $ordenEfFallidaDespues = MpPointOrden::porId((int)$ordenEfFallida['id']);
    afirmar('vincularSinConsumir() dejó la orden ligada a la venta (trazable para un admin)', (int)$ordenEfFallidaDespues['venta_id'] === $ventaId, $total, $fallas);
    afirmar('pero el ESTADO real de la orden nunca se fuerza a aprobada', $ordenEfFallidaDespues['estado'] === 'revisar_medio', $total, $fallas);

    echo "\n=== MpPointOrden: efectivo aprobado -- se consume (verificado automáticamente) ===\n";
    [$ordenEfOk, ] = MpPointOrden::crearPendiente(
        $negocioId, null, null, 'TERM-TEST', 'etapa2-efectivo-ok-' . uniqid(), 2000.0, 'idem-' . uniqid(),
        'efectivo', 'exenta'
    );
    MpPointOrden::marcarEnviada(
        (int)$ordenEfOk['id'], 'ORD-EF-5', 'PAY-EF-5', 'processed', null,
        'cash', 'cash', 2000.0, 2000.0, 'efectivo', 'exenta', 'payment_exempt_iva'
    );
    $resultado2 = registrar_venta($pdo, $usuarioFalso, $sesionFalsa, 'uuid-' . uniqid(),
        $lineas, [['medio' => 'efectivo', 'monto' => 2000, 'orden_id' => (int)$ordenEfOk['id'],
                   'condicion_tributaria' => 'exenta']],
        null, 'online', '', null, null);
    $venta2Id = (int)$resultado2['venta']['id'];
    $pagoGuardado2 = Database::uno('SELECT * FROM venta_pagos WHERE venta_id = ?', [$venta2Id]);
    afirmar('verificado_automaticamente = 1 (orden aprobada + monto exacto)', (int)$pagoGuardado2['verificado_automaticamente'] === 1, $total, $fallas);
    afirmar('condicion_tributaria = exenta', $pagoGuardado2['condicion_tributaria'] === 'exenta', $total, $fallas);
    afirmar('mp_terminal_id quedó guardado', $pagoGuardado2['mp_terminal_id'] === 'TERM-TEST', $total, $fallas);

    // Anular esa venta debe liberar el vínculo (mismo criterio ya probado
    // para tarjeta), sin tocar el estado real de la orden ni reembolsar nada.
    anular_venta($pdo, $usuarioFalso, $venta2Id, 'Prueba automática');
    $ordenEfOkDespues = MpPointOrden::porId((int)$ordenEfOk['id']);
    afirmar('anular_venta() libera venta_id (nunca reembolsa)', $ordenEfOkDespues['venta_id'] === null, $total, $fallas);
    afirmar('estado de la orden sigue "aprobada" (el dinero ya se cobró de verdad)', $ordenEfOkDespues['estado'] === 'aprobada', $total, $fallas);

    echo "\n=== Regresión: tarjeta sigue exactamente igual (nunca se vincula sin confirmar) ===\n";
    [$ordenTj, ] = MpPointOrden::crearPendiente(
        $negocioId, null, null, 'TERM-TEST', 'etapa2-tarjeta-fallo-' . uniqid(), 2000.0, 'idem-' . uniqid(),
        'tarjeta', 'afecta'
    );
    MpPointOrden::marcarEnviada(
        (int)$ordenTj['id'], 'ORD-TJ-1', null, 'failed', 'cc_rejected_other_reason',
        null, null, null, 2000.0, 'tarjeta', 'afecta', null
    );
    $resultado3 = registrar_venta($pdo, $usuarioFalso, $sesionFalsa, 'uuid-' . uniqid(),
        $lineas, [['medio' => 'tarjeta', 'monto' => 2000, 'orden_id' => (int)$ordenTj['id'],
                   'condicion_tributaria' => 'afecta']],
        null, 'online', '', null, null);
    $venta3Id = (int)$resultado3['venta']['id'];
    $pagoGuardado3 = Database::uno('SELECT * FROM venta_pagos WHERE venta_id = ?', [$venta3Id]);
    afirmar('tarjeta rechazada: la venta igual se registra (tarjeta manual)', $venta3Id > 0, $total, $fallas);
    afirmar('tarjeta rechazada: verificado_automaticamente = 0', (int)$pagoGuardado3['verificado_automaticamente'] === 0, $total, $fallas);
    $ordenTjDespues = MpPointOrden::porId((int)$ordenTj['id']);
    afirmar('tarjeta rechazada: la orden NUNCA se vincula a la venta (a diferencia de efectivo)', $ordenTjDespues['venta_id'] === null, $total, $fallas);

    echo "\n=== App\\Models\\NegocioMercadoPago: 3 interruptores nuevos ===\n";
    // Token falso solo para que activadoPointCashPara() pueda devolver true
    // (no hace falta descifrarlo para esta prueba).
    $pdo->prepare("INSERT INTO negocio_mercadopago (negocio_id, access_token_cifrado)
                   VALUES (?, 'x') ON DUPLICATE KEY UPDATE access_token_cifrado = 'x'")->execute([$negocioId]);
    // actualizado_por exige un usuario real que exista (FK) -- se usa el
    // primer admin que haya, nunca un id inventado.
    $usuarioIdReal = (int)Database::valor("SELECT id FROM usuarios WHERE rol = 'admin' ORDER BY id LIMIT 1");

    afirmar('cash_activado arranca en false', NegocioMercadoPago::estadoPoint($negocioId)['cash_activado'] === false, $total, $fallas);
    NegocioMercadoPago::setActivadoPointCash($negocioId, true, $usuarioIdReal);
    afirmar('setActivadoPointCash(true) + token -> activadoPointCashPara() = true',
        NegocioMercadoPago::activadoPointCashPara($negocioId) === true, $total, $fallas);
    NegocioMercadoPago::setActivadoPointCash($negocioId, false, $usuarioIdReal);
    afirmar('setActivadoPointCash(false) -> activadoPointCashPara() = false',
        NegocioMercadoPago::activadoPointCashPara($negocioId) === false, $total, $fallas);

    afirmar('ivaSeleccionablePara() arranca en false', NegocioMercadoPago::ivaSeleccionablePara($negocioId) === false, $total, $fallas);
    NegocioMercadoPago::setIvaSeleccionable($negocioId, true, $usuarioIdReal);
    afirmar('setIvaSeleccionable(true) -> ivaSeleccionablePara() = true', NegocioMercadoPago::ivaSeleccionablePara($negocioId) === true, $total, $fallas);

    afirmar('printAutomaticoPara() arranca en false (no_ticket por defecto)', NegocioMercadoPago::printAutomaticoPara($negocioId) === false, $total, $fallas);
    NegocioMercadoPago::setPrintAutomatico($negocioId, true, $usuarioIdReal);
    afirmar('setPrintAutomatico(true) -> printAutomaticoPara() = true', NegocioMercadoPago::printAutomaticoPara($negocioId) === true, $total, $fallas);

    echo "\nResumen: $total pruebas, " . ($total - $fallas) . " correctas, $fallas falla(s).\n";
} finally {
    $pdo->rollBack();
    echo "(Transacción revertida: ninguna fila de prueba quedó guardada.)\n";
}

if ($fallas > 0) {
    fwrite(STDERR, "HAY FALLAS.\n");
    exit(1);
}
echo "Todo correcto.\n";
