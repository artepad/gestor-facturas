<?php
declare(strict_types=1);

/**
 * Toda la lógica específica de Mercado Pago Point (cobro con tarjeta en
 * terminales físicas), aislada en un solo archivo a propósito -- mismo
 * criterio que lib/mercadopago.php (transferencias): si la API cambia algún
 * día, el impacto queda acotado acá. Ver web/CLAUDE.md, "Mercado Pago Point".
 *
 * Reutiliza el MISMO Access Token que ya guarda App\Models\NegocioMercadoPago
 * para transferencias -- confirmado en la documentación oficial
 * (developers/es/docs/mp-point/create-application): una aplicación ya
 * existente sirve para Point, solo hay que activar sus credenciales de
 * prueba. Nunca se pide ni se guarda un token separado para esto.
 *
 * Mismo patrón sin curl/Composer que lib/factura_ia.php y lib/mercadopago.php
 * (file_get_contents + contexto HTTP): no depender de que el hosting
 * (HostGator) tenga ext-curl.
 *
 * Todas las funciones aceptan un `$transporte` opcional (un callable que
 * recibe método+URL+token+body y devuelve [códigoHttp, arrayDecodificado|null]):
 * en producción se usa el transporte real (mpp_transporte_http); en pruebas
 * se le pasa un callable que simula la respuesta de Mercado Pago sin red ni
 * credenciales reales.
 */

const MPP_BASE_URL = 'https://api.mercadopago.com';

/** Transporte real: GET/POST/PATCH a la API de Mercado Pago, sin curl. */
function mpp_transporte_http(string $metodo, string $url, string $token, ?array $body = null, array $headersExtra = []): array
{
    $headers = "Authorization: Bearer {$token}\r\nAccept: application/json\r\nContent-Type: application/json\r\n";
    foreach ($headersExtra as $nombre => $valor) {
        $headers .= "{$nombre}: {$valor}\r\n";
    }
    $opciones = [
        'method'        => $metodo,
        'header'        => $headers,
        'timeout'       => 15,
        'ignore_errors' => true,
    ];
    if ($body !== null) {
        $opciones['content'] = json_encode($body);
    }
    $contexto = stream_context_create(['http' => $opciones]);

    $respuesta = @file_get_contents($url, false, $contexto);
    $codigoHttp = null;
    foreach ($http_response_header ?? [] as $linea) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $linea, $m)) {
            $codigoHttp = (int)$m[1];
        }
    }
    if ($respuesta === false) {
        return [null, null];
    }
    $datos = json_decode($respuesta, true);
    if (!is_array($datos)) {
        return [$codigoHttp, null];
    }
    return [$codigoHttp, $datos];
}

/** Clave de idempotencia estable para una venta: la MISMA uuid de la venta,
 * nunca una generada al azar en cada intento -- así un doble clic/doble F12
 * que reintenta la misma solicitud HTTP la trata Mercado Pago como una sola
 * (ver "X-Idempotency-Key" en la documentación oficial). */
function mpp_idempotency_key(string $externalReference): string
{
    return 'pos-' . $externalReference;
}

/**
 * GET /terminals/v1/list -- terminales Point asociadas a la cuenta.
 * @return array{ok: bool, error: ?string, terminales: array<array{id:string, pos_id:?string, store_id:?string, external_pos_id:?string, operating_mode:?string}>}
 */
function mpp_listar_terminales(string $token, ?callable $transporte = null): array
{
    $transporte = $transporte ?? 'mpp_transporte_http';
    $url = MPP_BASE_URL . '/terminals/v1/list?' . http_build_query(['limit' => 50, 'offset' => 0]);
    [$codigoHttp, $datos] = $transporte('GET', $url, $token, null, []);

    if ($datos === null) {
        return ['ok' => false, 'error' => 'No se pudo conectar con Mercado Pago (código HTTP: '
            . ($codigoHttp ?? '(sin respuesta)') . ').', 'terminales' => []];
    }
    if ($codigoHttp !== 200) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'error' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg, 'terminales' => []];
    }
    $terminales = [];
    foreach (($datos['data']['terminals'] ?? []) as $t) {
        if (empty($t['id'])) continue;
        $terminales[] = [
            'id'              => (string)$t['id'],
            'pos_id'          => isset($t['pos_id']) ? (string)$t['pos_id'] : null,
            'store_id'        => isset($t['store_id']) ? (string)$t['store_id'] : null,
            'external_pos_id' => isset($t['external_pos_id']) ? (string)$t['external_pos_id'] : null,
            'operating_mode'  => isset($t['operating_mode']) ? (string)$t['operating_mode'] : null,
        ];
    }
    return ['ok' => true, 'error' => null, 'terminales' => $terminales];
}

/**
 * Traduce la condición tributaria interna de Minimark ('afecta'/'exenta') al
 * valor que espera Mercado Pago Chile para "taxes[0].payer_condition"
 * (confirmado con una prueba física real, fuera de este repo, con la
 * documentación oficial de Mercado Pago Chile -- ver web/CLAUDE.md "Mercado
 * Pago Point", Etapa 2). Cualquier valor que no sea exactamente 'exenta' cae
 * en 'afecta' (fail-safe: nunca se manda una operación exenta por error de
 * tipeo/dato corrupto).
 */
function mpp_payer_condition(string $condicionTributaria): string
{
    return $condicionTributaria === 'exenta' ? 'payment_exempt_iva' : 'payment_taxable_iva';
}

/**
 * POST /v1/orders -- crea la orden de cobro y se la envía a la terminal.
 * $montoEntero: pesos chilenos, sin decimales (la API los exige como
 * entero -- ver documentación oficial, transactions.payments.amount).
 *
 * $expirationTime en formato ISO-8601 (ej. "PT3M" = 3 minutos). Si se omite,
 * NO se manda el parámetro y Mercado Pago aplica su propio valor por
 * defecto -- la documentación encontrada es contradictoria entre países
 * (15 segundos / 15 minutos) y el rango permitido documentado es de 30
 * segundos a 3 minutos (PT30S a PT3M). `PosApiController::punto_enviar_cobro`
 * manda explícitamente 'PT3M' (el máximo permitido) para darle tiempo real
 * al cliente de sacar y acercar su tarjeta, en vez de confiar en un default
 * no confirmado -- ver web/CLAUDE.md "Mercado Pago Point".
 *
 * $medioPago ('tarjeta'|'efectivo', Etapa 2): solo cuando es 'efectivo' se
 * agrega 'config.payment_method.default_type' = 'cash' -- confirmado con una
 * prueba física real que este parámetro SÍ existe y funciona en Chile (una
 * ronda anterior de investigación, basada en documentación de otros países,
 * había concluido erróneamente que "cash" no era válido). Para tarjeta nunca
 * se fuerza un sub-tipo (débito/crédito/prepago): se omite el parámetro por
 * completo para que la terminal siga ofreciendo las 3 opciones normalmente.
 *
 * $condicionTributaria ('afecta'/'exenta', Etapa 2): SIEMPRE se manda
 * 'taxes' en la RAÍZ del cuerpo de la orden (confirmado por la misma prueba
 * física -- nunca anidado dentro de transactions.payments[]), incluso
 * cuando el negocio no tiene el selector de IVA activado (ahí
 * PosApiController fuerza 'afecta' antes de llamar a esta función) -- nunca
 * se omite el campo por completo, para no depender de un comportamiento por
 * defecto de Mercado Pago que no está confirmado.
 *
 * $printOnTerminal ('no_ticket'|'seller_ticket', Etapa 2): antes estaba fijo
 * en 'no_ticket' sin ningún interruptor -- ahora lo decide
 * NegocioMercadoPago::printAutomaticoPara() por negocio.
 *
 * @return array{ok: bool, error: ?string, http: ?int, order_id: ?string, payment_id: ?string, status: ?string, status_detail: ?string, payment_method_tipo: ?string, payment_method_id: ?string, payment_monto: ?float}
 */
function mpp_crear_orden(
    string $token, string $terminalId, int $montoEntero, string $externalReference,
    ?string $expirationTime = null, ?callable $transporte = null,
    string $medioPago = 'tarjeta', string $condicionTributaria = 'afecta', string $printOnTerminal = 'no_ticket'
): array {
    $transporte = $transporte ?? 'mpp_transporte_http';
    $url = MPP_BASE_URL . '/v1/orders';
    $configPoint = ['terminal_id' => $terminalId, 'print_on_terminal' => $printOnTerminal];
    $config = ['point' => $configPoint];
    if ($medioPago === 'efectivo') {
        $config['payment_method'] = ['default_type' => 'cash'];
    }
    $body = [
        'type'               => 'point',
        'external_reference' => $externalReference,
        'transactions'       => ['payments' => [['amount' => (string)$montoEntero]]],
        'config'             => $config,
        'taxes'              => [['payer_condition' => mpp_payer_condition($condicionTributaria)]],
        'description'        => 'Minimark',
    ];
    if ($expirationTime !== null) {
        $body['expiration_time'] = $expirationTime;
    }
    $headers = ['X-Idempotency-Key' => mpp_idempotency_key($externalReference)];
    [$codigoHttp, $datos] = $transporte('POST', $url, $token, $body, $headers);

    $vacio = ['order_id' => null, 'payment_id' => null, 'status' => null, 'status_detail' => null,
              'payment_method_tipo' => null, 'payment_method_id' => null, 'payment_monto' => null,
              'taxes_payer_condition' => null];
    if ($datos === null) {
        return ['ok' => false, 'error' => 'No se pudo conectar con Mercado Pago.', 'http' => $codigoHttp] + $vacio;
    }
    if (!in_array($codigoHttp, [200, 201], true)) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'error' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg, 'http' => $codigoHttp] + $vacio;
    }
    $pago = $datos['transactions']['payments'][0] ?? [];
    return [
        'ok' => true, 'error' => null, 'http' => $codigoHttp,
        'order_id' => isset($datos['id']) ? (string)$datos['id'] : null,
        'payment_id' => isset($pago['id']) ? (string)$pago['id'] : null,
        'status' => (string)($datos['status'] ?? ''),
        'status_detail' => (string)($datos['status_detail'] ?? ''),
        // Medio de pago REAL de la transacción (ver web/CLAUDE.md "Mercado
        // Pago Point", validación del medio de pago): nunca confiar en
        // status/status_detail de la ORDEN para decidir si fue tarjeta --
        // esos solo dicen si la transacción se completó, sin importar el
        // medio (efectivo y QR también la dejan en "processed"). El medio
        // real vive anidado en payment_method.{type,id}.
        'payment_method_tipo' => isset($pago['payment_method']['type']) ? (string)$pago['payment_method']['type'] : null,
        'payment_method_id'   => isset($pago['payment_method']['id']) ? (string)$pago['payment_method']['id'] : null,
        'payment_monto'       => isset($pago['amount']) && is_numeric($pago['amount']) ? (float)$pago['amount'] : null,
        // Condición tributaria que Mercado Pago confirma haber aplicado --
        // vive en la RAÍZ de la respuesta (taxes[0].payer_condition, nunca
        // dentro de payments[]), confirmado por la prueba física real. Se
        // compara contra lo pedido en App\Models\MpPointOrden para avisar si
        // no coincide (nunca se da por buena en silencio).
        'taxes_payer_condition' => isset($datos['taxes'][0]['payer_condition'])
            ? (string)$datos['taxes'][0]['payer_condition'] : null,
    ];
}

/**
 * GET /v1/orders/{id} -- consulta el estado actual (usar con moderación: la
 * documentación oficial desaconseja el uso recurrente vía API, recomienda
 * Webhooks -- ver mpp_validar_firma_webhook()).
 */
function mpp_consultar_orden(string $token, string $orderId, ?callable $transporte = null): array
{
    $transporte = $transporte ?? 'mpp_transporte_http';
    $url = MPP_BASE_URL . '/v1/orders/' . rawurlencode($orderId);
    [$codigoHttp, $datos] = $transporte('GET', $url, $token, null, []);

    $vacio = ['status' => null, 'status_detail' => null, 'payment_id' => null,
              'payment_method_tipo' => null, 'payment_method_id' => null, 'payment_monto' => null,
              'taxes_payer_condition' => null];
    if ($datos === null) {
        return ['ok' => false, 'error' => 'No se pudo conectar con Mercado Pago.'] + $vacio;
    }
    if ($codigoHttp !== 200) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'error' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg] + $vacio;
    }
    $pago = $datos['transactions']['payments'][0] ?? [];
    return [
        'ok' => true, 'error' => null,
        'status' => (string)($datos['status'] ?? ''),
        'status_detail' => (string)($datos['status_detail'] ?? ''),
        'payment_id' => isset($pago['id']) ? (string)$pago['id'] : null,
        // Ver el comentario del mismo campo en mpp_crear_orden().
        'payment_method_tipo' => isset($pago['payment_method']['type']) ? (string)$pago['payment_method']['type'] : null,
        'payment_method_id'   => isset($pago['payment_method']['id']) ? (string)$pago['payment_method']['id'] : null,
        'payment_monto'       => isset($pago['amount']) && is_numeric($pago['amount']) ? (float)$pago['amount'] : null,
        'taxes_payer_condition' => isset($datos['taxes'][0]['payer_condition'])
            ? (string)$datos['taxes'][0]['payer_condition'] : null,
    ];
}

/**
 * POST /v1/orders/{id}/cancel. $permitirEnTerminal: si la orden ya está
 * en estado at_terminal, hay que mandar el header x-allow-cancelable-status
 * a propósito (ver documentación oficial) -- sin eso, Mercado Pago rechaza
 * con 409. Cuando la orden está "at_terminal" la cancelación es asíncrona
 * (HTTP 202): la confirmación real llega después, por Webhook o consultando
 * de nuevo -- esta función solo refleja la respuesta inmediata.
 */
function mpp_cancelar_orden(string $token, string $orderId, bool $permitirEnTerminal, ?callable $transporte = null): array
{
    $transporte = $transporte ?? 'mpp_transporte_http';
    $url = MPP_BASE_URL . '/v1/orders/' . rawurlencode($orderId) . '/cancel';
    $headers = ['X-Idempotency-Key' => 'cancel-' . $orderId];
    if ($permitirEnTerminal) {
        $headers['x-allow-cancelable-status'] = 'at_terminal';
    }
    [$codigoHttp, $datos] = $transporte('POST', $url, $token, [], $headers);

    if ($datos === null) {
        return ['ok' => false, 'error' => 'No se pudo conectar con Mercado Pago.', 'status' => null, 'asincrono' => false];
    }
    if ($codigoHttp === 409) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'La orden no se puede cancelar en su estado actual.');
        return ['ok' => false, 'error' => $msg, 'status' => null, 'asincrono' => false];
    }
    if (!in_array($codigoHttp, [200, 202], true)) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'error' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg, 'status' => null, 'asincrono' => false];
    }
    return [
        'ok' => true, 'error' => null,
        'status' => (string)($datos['status'] ?? ''),
        'asincrono' => $codigoHttp === 202, // 202 = pedido aceptado, falta confirmación (Webhook)
    ];
}

/**
 * PATCH /terminals/v1/setup -- cambia el modo de operación de una terminal
 * FÍSICA real (PDV/SELF_SERVICE). Acción administrativa explícita a
 * propósito (ver web/CLAUDE.md): nunca se llama automáticamente, solo
 * cuando un admin la confirma a mano en la pantalla de configuración.
 */
function mpp_configurar_modo_terminal(string $token, string $terminalId, string $modo, ?callable $transporte = null): array
{
    $transporte = $transporte ?? 'mpp_transporte_http';
    if (!in_array($modo, ['PDV', 'SELF_SERVICE'], true)) {
        return ['ok' => false, 'error' => 'Modo inválido.'];
    }
    $url = MPP_BASE_URL . '/terminals/v1/setup';
    $body = ['terminals' => [['id' => $terminalId, 'operating_mode' => $modo]]];
    [$codigoHttp, $datos] = $transporte('PATCH', $url, $token, $body, []);

    if ($datos === null) {
        return ['ok' => false, 'error' => 'No se pudo conectar con Mercado Pago.'];
    }
    if ($codigoHttp !== 200) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'error' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg];
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Prueba mínima de conexión para el botón "Probar conexión" de Point (ficha
 * del negocio): reutiliza GET /terminals/v1/list -- de solo lectura, no
 * crea ni toca ninguna orden real.
 */
function mpp_probar_conexion(string $token, ?callable $transporte = null): array
{
    $r = mpp_listar_terminales($token, $transporte);
    if (!$r['ok']) {
        return ['ok' => false, 'detalle' => $r['error']];
    }
    $n = count($r['terminales']);
    return ['ok' => true, 'detalle' => $n === 0
        ? 'Conexión correcta, pero no se encontró ninguna terminal Point asociada a esta cuenta todavía.'
        : 'Conexión correcta: se encontraron ' . $n . ' terminal(es) Point.'];
}

/**
 * Valida la firma x-signature de una notificación Webhook (ver
 * documentación oficial, "Validar origen de la notificación"):
 * header = "ts=...,v1=..."; manifest = "id:{dataId};request-id:{xRequestId};ts:{ts};"
 * (dataId en minúsculas; el segmento request-id se omite si no vino el
 * header). HMAC-SHA256 del manifest con el secreto de la aplicación debe
 * coincidir con v1 -- comparación en tiempo constante (hash_equals).
 */
function mpp_validar_firma_webhook(string $xSignature, ?string $xRequestId, string $dataId, string $secreto): bool
{
    $ts = null;
    $v1 = null;
    foreach (explode(',', $xSignature) as $parte) {
        [$clave, $valor] = array_pad(explode('=', trim($parte), 2), 2, null);
        if ($clave === 'ts') $ts = $valor;
        if ($clave === 'v1') $v1 = $valor;
    }
    if ($ts === null || $v1 === null) return false;

    $manifest = 'id:' . strtolower($dataId) . ';';
    if ($xRequestId !== null && $xRequestId !== '') {
        $manifest .= 'request-id:' . $xRequestId . ';';
    }
    $manifest .= 'ts:' . $ts . ';';

    $calculada = hash_hmac('sha256', $manifest, $secreto);
    return hash_equals($calculada, (string)$v1);
}
