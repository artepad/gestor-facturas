<?php
declare(strict_types=1);

/**
 * Toda la lógica específica de Mercado Pago, aislada en un solo archivo a
 * propósito (ver web/CLAUDE.md, "Verificación de transferencias (Mercado
 * Pago)"): si el endpoint cambia algún día, el impacto queda acotado acá.
 *
 * Mismo patrón sin curl/Composer que lib/factura_ia.php (file_get_contents +
 * contexto HTTP): no depender de que el hosting (HostGator) tenga ext-curl.
 *
 * El Access Token de cada negocio NUNCA llega a este archivo desde el
 * navegador: siempre lo descifra el servidor (App\Models\NegocioMercadoPago)
 * y se le pasa ya en texto plano, para hacer la llamada y descartarlo.
 *
 * Todas las funciones aceptan un `$transporte` opcional (un callable que
 * recibe la URL + el token y devuelve [códigoHttp, arrayDecodificado|null]):
 * en producción se usa el transporte real (mp_transporte_http, por
 * defecto); en pruebas se le pasa un callable que simula la respuesta de
 * Mercado Pago sin red ni credenciales reales -- ver tests/ (fuera del
 * directorio servido por la web).
 */

/** Transporte real: GET a la API de Mercado Pago, sin curl. */
function mp_transporte_http(string $url, string $token): array
{
    $contexto = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'header'  => "Authorization: Bearer {$token}\r\nAccept: application/json\r\n",
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ]);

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

/**
 * Convierte una fecha ISO-8601 de Mercado Pago (con su propio offset, ej.
 * "...-03:00") a un timestamp absoluto (epoch) -- así cualquier comparación
 * de "¿hace cuánto fue esto?" es correcta sin importar la zona horaria del
 * servidor. Ver web/CLAUDE.md "Zona horaria centralizada en America/Santiago"
 * -- esto NO depende de esa configuración de MySQL/PHP, por diseño: la propia
 * fecha ya trae su offset.
 */
function mp_epoch(?string $fechaIso): ?float
{
    if ($fechaIso === null || $fechaIso === '') return null;
    try {
        return (new DateTime($fechaIso))->getTimestamp() + 0.0;
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Busca, entre los pagos recientes del negocio, los que son candidatos a ser
 * LA transferencia de esta venta: mismo monto exacto (CLP, sin decimales
 * reales), tipo transferencia bancaria directa (no Checkout/QR/tarjeta),
 * aprobada y acreditada, dentro de la ventana de minutos configurada.
 *
 * NO decide cuál usar ni reserva nada -- eso es trabajo de
 * App\Models\TransferenciaReserva, que es quien de verdad evita el doble uso
 * (a nivel de base de datos). Esta función solo consulta y filtra.
 *
 * @return array{ok: bool, error: ?string, candidatos: array<array{id:string, monto:float, fecha_epoch:float}>}
 */
function mp_buscar_transferencia_coincidente(
    string $token,
    float $monto,
    int $ventanaMinutos,
    ?callable $transporte = null
): array {
    $transporte = $transporte ?? 'mp_transporte_http';

    $query = http_build_query(['sort' => 'date_created', 'criteria' => 'desc', 'limit' => 50]);
    $url = 'https://api.mercadopago.com/v1/payments/search?' . $query;

    [$codigoHttp, $datos] = $transporte($url, $token);

    if ($datos === null) {
        return ['ok' => false, 'error' => 'No se pudo conectar con Mercado Pago (código HTTP: '
            . ($codigoHttp ?? '(sin respuesta)') . ').', 'candidatos' => []];
    }
    if ($codigoHttp !== 200) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'error' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg, 'candidatos' => []];
    }

    $ahora = microtime(true);
    $limiteEpoch = $ahora - ($ventanaMinutos * 60);
    $candidatos = [];

    foreach (($datos['results'] ?? []) as $p) {
        $id = isset($p['id']) ? (string)$p['id'] : null;
        if ($id === null) continue;

        $montoPago = isset($p['transaction_amount']) ? (float)$p['transaction_amount'] : null;
        if ($montoPago === null || abs($montoPago - $monto) >= 0.005) continue;

        // Transferencia bancaria directa a la cuenta -- nunca tarjeta,
        // Checkout, QR ni cualquier otro tipo de operación.
        if (($p['operation_type'] ?? '') !== 'account_fund') continue;
        if (($p['payment_type_id'] ?? '') !== 'bank_transfer') continue;
        if (($p['payment_method_id'] ?? '') !== 'tef') continue;
        if (($p['status'] ?? '') !== 'approved') continue;
        if (($p['status_detail'] ?? '') !== 'accredited') continue;

        $fechaEpoch = mp_epoch($p['date_approved'] ?? ($p['date_created'] ?? null));
        if ($fechaEpoch === null || $fechaEpoch < $limiteEpoch) continue; // fuera de la ventana

        $candidatos[] = ['id' => $id, 'monto' => $montoPago, 'fecha_epoch' => $fechaEpoch];
    }

    // Más reciente primero: si hay que elegir una sola, la más probable es
    // la más nueva.
    usort($candidatos, fn($a, $b) => $b['fecha_epoch'] <=> $a['fecha_epoch']);

    return ['ok' => true, 'error' => null, 'candidatos' => $candidatos];
}

/**
 * Prueba mínima de conexión (para el botón "Probar conexión" en la ficha del
 * negocio): un solo pago, de solo lectura, sin filtrar nada. Si el token es
 * inválido, Mercado Pago responde 401 -- se traduce a un mensaje legible.
 */
function mp_probar_conexion(string $token, ?callable $transporte = null): array
{
    $transporte = $transporte ?? 'mp_transporte_http';
    $query = http_build_query(['limit' => 1]);
    $url = 'https://api.mercadopago.com/v1/payments/search?' . $query;

    [$codigoHttp, $datos] = $transporte($url, $token);

    if ($datos === null) {
        return ['ok' => false, 'detalle' => 'No se pudo conectar con Mercado Pago (sin respuesta).'];
    }
    if ($codigoHttp === 401 || $codigoHttp === 403) {
        return ['ok' => false, 'detalle' => 'El Access Token no es válido o no tiene permiso (código ' . $codigoHttp . ').'];
    }
    if ($codigoHttp !== 200) {
        $msg = $datos['message'] ?? ($datos['error'] ?? 'Error desconocido');
        return ['ok' => false, 'detalle' => 'Mercado Pago respondió ' . $codigoHttp . ': ' . $msg];
    }
    $total = $datos['paging']['total'] ?? '?';
    return ['ok' => true, 'detalle' => 'Conexión correcta (la cuenta tiene ' . $total . ' pago(s) registrados en total).'];
}
