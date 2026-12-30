<?php
/**
 * Comprobaciones de una factura leída con IA que NO dependen de la IA: dígito
 * verificador del RUT, fechas, folio y que los montos calcen entre sí. Con eso y
 * lo que la propia IA declaró dudoso se decide el estado de la lectura:
 *   correcta   | sigue el camino de siempre
 *   revisar    | se destacan los campos y hay que confirmarlos
 *   ilegible   | no se puede guardar como leída: repetir la foto (o completar a mano)
 *   no_factura | guía, nota de crédito, comprobante...
 * Nunca se corrige un valor: solo se avisa. Las mismas reglas corren al leer y al
 * guardar. Funciones puras, sin base de datos. Ver web/CLAUDE.md, "Facturas:
 * lectura con IA en tres estados".
 */

require_once __DIR__ . '/factura_ia.php'; // parsear_monto_clp(), fecha_factura_a_iso()

/** Sin estos una factura no sirve: si hay dudas, la persona los confirma antes de guardar. */
const FACTURA_CAMPOS_CRITICOS = ['proveedor', 'rut_emisor', 'numero_factura', 'fecha', 'total'];
/** Lo demás que se lee. Se muestra plegado y no detiene el guardado. */
const FACTURA_CAMPOS_OTROS = ['razon_social_receptor', 'rut_receptor', 'fecha_vencimiento', 'neto', 'exento', 'iva', 'impuestos_adicionales', 'descuento'];
const FACTURA_CAMPOS_MONTO = ['neto', 'exento', 'iva', 'impuestos_adicionales', 'descuento', 'total'];
const FACTURA_IVA = 0.19;
/** Diferencia que se perdona por redondeos, en pesos. */
const FACTURA_TOLERANCIA = 2;
/** Una factura recién llegada no puede ser tan antigua: casi siempre es el año mal leído. */
const FACTURA_DIAS_ANTIGUA = 330;

const FACTURA_NOMBRE_CAMPO = [
    'proveedor' => 'el proveedor', 'razon_social' => 'la razón social', 'rut_emisor' => 'el RUT del proveedor',
    'numero_factura' => 'el número de factura', 'fecha' => 'la fecha de emisión', 'total' => 'el monto total',
];
const FACTURA_NOMBRE_TIPO = [
    'nota_credito' => 'una nota de crédito', 'nota_debito' => 'una nota de débito', 'guia_despacho' => 'una guía de despacho',
    'boleta' => 'una boleta', 'cotizacion' => 'una cotización', 'orden_compra' => 'una orden de compra',
    'comprobante_pago' => 'un comprobante de pago', 'estado_cuenta' => 'un estado de cuenta',
];

// ---------- RUT ----------

/** "01.234.567-4" → "1234567-4". Null si no tiene forma de RUT. No comprueba el dígito. */
function rut_normalizar(?string $rut): ?string
{
    $limpio = ltrim(preg_replace('/[^0-9K]/', '', strtoupper((string)$rut)), '0');
    return preg_match('/^\d{6,8}[0-9K]$/', $limpio) ? substr($limpio, 0, -1) . '-' . substr($limpio, -1) : null;
}

function rut_valido(?string $rut): bool
{
    $rut = rut_normalizar($rut);
    if ($rut === null) return false;
    [$numero, $digito] = explode('-', $rut);
    $suma = 0;
    foreach (str_split(strrev($numero)) as $i => $n) $suma += (int)$n * (2 + $i % 6);
    $resto = 11 - $suma % 11;
    return $digito === ([11 => '0', 10 => 'K'][$resto] ?? (string)$resto);
}

// ---------- Montos ----------

/** ¿Los puntos o comas separan de a tres cifras, como en un monto en pesos? "12.80" o "1.106.92" no. */
function monto_bien_escrito(string $texto): bool
{
    $t = preg_replace('/[^\d.,]/', '', $texto);
    $t = preg_replace('/[.,]+$/', '', $t);      // "$ 12.800.-"
    $t = preg_replace('/,00?$|(?<=,\d{3})\.00?$/', '', $t); // "12.800,00" y "12,800.00"
    return (bool)preg_match('/^(\d+|\d{1,3}(\.\d{3})+|\d{1,3}(,\d{3})+)$/', $t);
}

/** "CIENTO DIECINUEVE MIL SESENTA Y OCHO PESOS" → 119068. Null si hay una palabra que no se entiende. */
function palabras_a_monto(?string $texto): ?int
{
    static $valores = ['UN' => 1, 'UNO' => 1, 'UNA' => 1, 'DOS' => 2, 'TRES' => 3, 'CUATRO' => 4, 'CINCO' => 5, 'SEIS' => 6, 'SIETE' => 7,
        'OCHO' => 8, 'NUEVE' => 9, 'DIEZ' => 10, 'ONCE' => 11, 'DOCE' => 12, 'TRECE' => 13, 'CATORCE' => 14, 'QUINCE' => 15,
        'DIECISEIS' => 16, 'DIECISIETE' => 17, 'DIECIOCHO' => 18, 'DIECINUEVE' => 19, 'VEINTE' => 20, 'VEINTI' => 20, 'VEINTIUN' => 21, 'VEINTIUNO' => 21,
        'VEINTIDOS' => 22, 'VEINTITRES' => 23, 'VEINTICUATRO' => 24, 'VEINTICINCO' => 25, 'VEINTISEIS' => 26, 'VEINTISIETE' => 27,
        'VEINTIOCHO' => 28, 'VEINTINUEVE' => 29, 'TREINTA' => 30, 'CUARENTA' => 40, 'CINCUENTA' => 50, 'SESENTA' => 60,
        'SETENTA' => 70, 'OCHENTA' => 80, 'NOVENTA' => 90, 'CIEN' => 100, 'CIENTO' => 100, 'DOSCIENTOS' => 200, 'TRESCIENTOS' => 300,
        'CUATROCIENTOS' => 400, 'QUINIENTOS' => 500, 'SEISCIENTOS' => 600, 'SETECIENTOS' => 700, 'OCHOCIENTOS' => 800, 'NOVECIENTOS' => 900];
    $texto = strtr(mb_strtoupper((string)$texto), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    $texto = preg_split('/\bPESOS?\b/', $texto)[0];
    $total = $parte = 0;
    $hubo = false;
    foreach (preg_split('/[^A-ZÑ]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) as $p) {
        if (in_array($p, ['SON', 'Y', 'DE'], true)) continue;
        if ($p === 'MIL') { $total += ($parte ?: 1) * 1000; $parte = 0; }
        elseif ($p === 'MILLON' || $p === 'MILLONES') { $total = ($total + ($parte ?: 1)) * 1000000; $parte = 0; }
        elseif (isset($valores[$p])) $parte += $valores[$p];
        else return null;
        $hubo = true;
    }
    return $hubo ? $total + $parte : null;
}

/** Lo que deberían sumar el neto y los impuestos. Null si no se leyó el neto ni el exento. */
function total_esperado(array $c): ?float
{
    if ($c['neto'] === null && $c['exento'] === null) return null;
    if ($c['neto'] && $c['iva'] === null) return null; // sin el IVA no se puede comprobar
    $suma = (float)$c['neto'] + (float)$c['exento'] + (float)$c['iva'] + (float)$c['impuestos_adicionales'];
    // El neto casi siempre viene ya descontado; en algunas facturas, no.
    $descontado = $suma - (float)$c['descuento'];
    return $c['descuento'] && $c['total'] !== null && !total_calza((float)$c['total'], $suma)
        && total_calza((float)$c['total'], $descontado) ? $descontado : $suma;
}

function total_calza(float $total, float $esperado): bool
{
    $dif = abs($total - $esperado);
    // El pago en efectivo redondea el total a la decena.
    return $dif <= FACTURA_TOLERANCIA || ($dif <= 5 && fmod($total, 10) == 0.0);
}

// ---------- Lo que devolvió la IA, en limpio ----------

/**
 * La respuesta de la IA no es de fiar: puede faltar un campo, venir con otro tipo
 * o con un valor en un campo que ella misma declaró ilegible. Sale siempre con
 * la misma forma: campos (null = no hay valor), dudas, problemas y páginas.
 */
function factura_ordenar_lectura(array $b): array
{
    $texto = static function ($v, int $max = 255): ?string {
        if (!is_string($v) && !is_int($v) && !is_float($v)) return null;
        $v = trim(preg_replace('/\s+/u', ' ', (string)$v) ?? '');
        return $v === '' || in_array(mb_strtolower($v), ['null', 'ilegible', 'n/a', '-'], true) ? null : mb_substr($v, 0, $max);
    };
    $lista = static fn($v): array => is_array($v) ? array_values(array_filter($v, 'is_array')) : [];

    $c = [
        'proveedor' => $texto($b['proveedor'] ?? null), 'razon_social' => $texto($b['razon_social'] ?? null),
        'rut_emisor' => $texto($b['rut_emisor'] ?? null, 20), 'numero_factura' => $texto($b['numero_factura'] ?? null, 50),
        'fecha' => fecha_factura_a_iso($texto($b['fecha'] ?? null)),
        'fecha_vencimiento' => fecha_factura_a_iso($texto($b['fecha_vencimiento'] ?? null)),
        'razon_social_receptor' => $texto($b['razon_social_receptor'] ?? null), 'rut_receptor' => $texto($b['rut_receptor'] ?? null, 20),
    ];
    $dudas = [];
    foreach (['neto', 'exento', 'iva', 'descuento', 'total'] as $m) {
        $crudo = $texto($b[$m] ?? null);
        $c[$m] = parsear_monto_clp($crudo);
        if ($crudo !== null && !monto_bien_escrito($crudo)) $dudas[$m] = ['estado' => 'dudoso', 'alternativa' => null];
    }
    $c['impuestos_adicionales'] = null;
    foreach ($lista($b['impuestos_adicionales'] ?? null) as $i) {
        $monto = parsear_monto_clp($texto($i['monto'] ?? null));
        if ($monto !== null) $c['impuestos_adicionales'] = (float)$c['impuestos_adicionales'] + $monto;
    }
    if (($b['fecha'] ?? null) && $c['fecha'] === null) $dudas['fecha'] = ['estado' => 'ilegible', 'alternativa' => null];

    foreach ($lista($b['dudas'] ?? null) as $d) {
        $campo = $texto($d['campo'] ?? null);
        if (!array_key_exists((string)$campo, $c)) continue;
        $ilegible = ($d['estado'] ?? '') === 'ilegible';
        if ($ilegible) $c[$campo] = null; // un valor "ilegible" sería una suposición
        $dudas[$campo] = ['estado' => $ilegible ? 'ilegible' : 'dudoso', 'alternativa' => $ilegible ? null : $texto($d['alternativa'] ?? null, 60)];
    }

    $problemas = [];
    foreach ($lista($b['problemas'] ?? null) as $p) {
        if (isset(FACTURA_PROBLEMAS[$p['tipo'] ?? ''])) {
            $problemas[] = ['tipo' => $p['tipo'], 'pagina' => max(1, (int)($p['pagina'] ?? 1)), 'zona' => $texto($p['zona'] ?? null, 20)];
        }
    }
    $paginas = array_map(static fn(array $p): array => ['pagina' => (int)($p['pagina'] ?? 0),
        'rut_emisor' => $texto($p['rut_emisor'] ?? null, 20), 'folio' => $texto($p['folio'] ?? null, 50)], $lista($b['paginas'] ?? null));

    return [
        'tipo' => $texto($b['tipo_documento'] ?? null, 30) ?? 'ilegible',
        'legibilidad' => $texto($b['legibilidad'] ?? null, 20),
        'campos' => $c, 'dudas' => $dudas, 'problemas' => $problemas, 'paginas' => $paginas,
        'moneda' => strtoupper($texto($b['moneda'] ?? null, 10) ?? 'CLP'),
        'orden_compra' => $texto($b['orden_compra'] ?? null, 50),
        'rotulo_fecha' => $texto($b['rotulo_fecha'] ?? null, 60), 'rotulo_total' => $texto($b['rotulo_total'] ?? null, 60),
        'total_en_palabras' => $texto($b['total_en_palabras'] ?? null),
    ];
}

// ---------- Comprobar los campos ----------

/**
 * Qué campos hay que mirar y por qué: ['total' => 'No calza con...'].
 * $contexto (todo opcional): hoy, rut_negocio, proveedor_conocido (bool: ese RUT
 * ya tiene facturas), otro_rut (con que se registró antes esa razón social),
 * folio_parecido, escritos (campos que escribió la persona, no la IA).
 */
function factura_comprobar(array $lectura, array $contexto = []): array
{
    $c = $lectura['campos'];
    $hoy = $contexto['hoy'] ?? date('Y-m-d');
    $escritos = $contexto['escritos'] ?? [];
    $a = [];
    $avisar = static function (string $campo, string $mensaje) use (&$a): void { $a[$campo] ??= $mensaje; };

    // 1. Lo que la IA declaró, y lo que falta.
    foreach ($lectura['dudas'] as $campo => $d) {
        $a[$campo] = $d['estado'] === 'ilegible' ? 'No se alcanza a leer.'
            : 'No se ve con claridad.' . ($d['alternativa'] !== null ? " También podría ser «{$d['alternativa']}»." : '');
    }
    foreach (FACTURA_CAMPOS_CRITICOS as $campo) {
        if ($c[$campo] === null || $c[$campo] === '') $avisar($campo, 'No lo encontramos en la factura.');
    }

    // 2. RUT.
    $rut = rut_normalizar($c['rut_emisor']);
    if ($c['rut_emisor'] !== null && $c['rut_emisor'] !== '') {
        if (!rut_valido($c['rut_emisor'])) {
            $a['rut_emisor'] = 'Este RUT no es válido. Revisa sus números.';
        } elseif (in_array($rut, array_filter([rut_normalizar($c['rut_receptor']), rut_normalizar($contexto['rut_negocio'] ?? null)]), true)) {
            $a['rut_emisor'] = 'Es el RUT del cliente, no el del proveedor.';
        } elseif (!empty($contexto['proveedor_conocido'])) {
            unset($a['rut_emisor']); // válido y ya usado antes: dos comprobaciones independientes
        } elseif (!empty($contexto['otro_rut'])) {
            $avisar('rut_emisor', "Antes registraste a este proveedor con el RUT {$contexto['otro_rut']}.");
        }
    }
    if ($c['rut_receptor'] !== null && $c['rut_receptor'] !== '' && !rut_valido($c['rut_receptor'])) $avisar('rut_receptor', 'Este RUT no es válido.');

    // 3. Nombres: bajo el recuadro del folio va la oficina del SII, que no es la empresa.
    foreach (['proveedor', 'razon_social'] as $campo) {
        if (preg_match('/^S\.?\s?I\.?\s?I\b|SERVICIO DE IMPUESTOS/i', (string)$c[$campo])) $a[$campo] = 'Es la oficina del SII, no la empresa.';
    }

    // 4. Folio.
    $folio = folio_normalizar($c['numero_factura']);
    if ($folio !== '') {
        if (!preg_match('/^\d{1,10}$/', $folio)) $avisar('numero_factura', 'El número de factura solo lleva cifras.');
        elseif ($folio === folio_normalizar($lectura['orden_compra'])) $avisar('numero_factura', 'Podría ser el número de la orden de compra.');
        elseif (!empty($contexto['folio_parecido'])) {
            $avisar('numero_factura', "Ya hay una factura de este proveedor con la misma fecha y total: la N° {$contexto['folio_parecido']}.");
        }
    }

    // 5. Fechas.
    if ($c['fecha'] !== null && $c['fecha'] !== '') {
        if ($c['fecha'] > date('Y-m-d', strtotime("$hoy +1 day"))) $a['fecha'] = 'La fecha no puede ser futura.';
        elseif ($c['fecha'] < date('Y-m-d', strtotime("$hoy -" . FACTURA_DIAS_ANTIGUA . ' days'))) $avisar('fecha', 'Es de hace mucho tiempo. Revisa el año.');
        elseif ($c['fecha_vencimiento'] && $c['fecha_vencimiento'] < $c['fecha']) {
            $avisar('fecha', 'Es posterior al vencimiento.');
            $avisar('fecha_vencimiento', 'Es anterior a la fecha de emisión.');
        } elseif (!in_array('fecha', $escritos, true) && preg_match('/VENC|VCTO|DESPACHO|ENTREGA|RESOLUCI/i', (string)$lectura['rotulo_fecha'])
            && !preg_match('/EMISI/i', (string)$lectura['rotulo_fecha'])) {
            $avisar('fecha', 'Podría ser otra fecha y no la de emisión.');
        }
    }

    // 6. Montos. Hay dos comprobaciones independientes del total: la suma y las palabras.
    if ($c['total'] !== null) {
        $escrito = in_array('total', $escritos, true);
        $esperado = total_esperado($c);
        $enPalabras = palabras_a_monto($lectura['total_en_palabras']);
        $suma = $esperado === null ? null : total_calza($c['total'], $esperado);
        $palabras = $enPalabras === null ? null : total_calza($c['total'], $enPalabras);
        $iva = $c['neto'] && $c['iva'] !== null
            ? min(abs($c['neto'] * FACTURA_IVA - $c['iva']), abs(($c['neto'] - (float)$c['descuento']) * FACTURA_IVA - $c['iva'])) <= FACTURA_TOLERANCIA : null;

        if ($suma && $palabras && $iva !== false) unset($a['total'], $a['neto'], $a['iva']);
        if ($suma === false && !$palabras) {
            $a['total'] = 'No calza: el neto y los impuestos suman $' . number_format($esperado, 0, ',', '.') . '.';
        } elseif ($palabras === false && !$suma) {
            $a['total'] = 'No calza con el total en palabras: $' . number_format($enPalabras, 0, ',', '.') . '.';
        } elseif ($suma === null && $palabras === null && !$escrito) {
            $avisar('total', 'No pudimos comprobarlo con los demás montos.');
        }
        if ($suma === false) foreach (['neto', 'iva'] as $m) $avisar($m, 'No calza con el total.');
        elseif ($iva === false) $avisar('iva', 'No es el 19% del neto.');
        if ($c['total'] <= 0) $a['total'] = 'El total tiene que ser mayor que cero.';
        elseif ($c['total'] < 1000 && !$suma && !$palabras) $avisar('total', 'Es un monto muy bajo. Revisa los puntos.');
        if (!$escrito && !$suma && preg_match('/SALDO|ABONO|SUB|NETO|UNIDADES|PAGAD/i', (string)$lectura['rotulo_total'])) $avisar('total', 'Podría ser otro monto y no el total de la factura.');
        if ($lectura['moneda'] !== 'CLP') $avisar('total', "La factura parece estar en {$lectura['moneda']} y no en pesos.");
    }
    return $a;
}

function folio_normalizar(?string $folio): string
{
    return ltrim(preg_replace('/^N[°ºRO.\s]*|[.\s]/iu', '', (string)$folio), '0');
}

// ---------- Decidir el estado ----------

/** Problemas del documento: [cómo se dice, qué hacer con una foto, qué hacer con un archivo]. */
const FACTURA_PROBLEMAS = [
    'cortada' => ['está cortada', 'Vuelve a fotografiar el documento completo.', 'Escanea de nuevo la hoja completa.'],
    'borrosa' => ['está borrosa', 'Vuelve a fotografiarla con el celular firme y bien enfocado.', 'Escanéala de nuevo.'],
    'reflejo' => ['tiene un reflejo que tapa datos', 'Vuelve a fotografiarla sin que le llegue la luz directa.', 'Escanéala de nuevo.'],
    'sombra' => ['tiene mucha sombra', 'Vuelve a fotografiarla con más luz.', 'Escanéala de nuevo.'],
    'texto_pequeno' => ['tiene las letras muy pequeñas', 'Vuelve a fotografiarla más de cerca.', 'Escanéala con mejor calidad.'],
    'lejos' => ['se tomó desde muy lejos', 'Vuelve a fotografiarla más de cerca.', 'Escanéala de nuevo.'],
    'deteriorada' => ['tiene la tinta borrada o el papel dañado', 'Prueba otra foto con más luz.', 'Prueba escanearla de nuevo.'],
    'falta_pagina' => ['no está completa: falta una página', 'Agrega la página que falta.', 'Sube el documento con todas sus páginas.'],
    'pagina_repetida' => ['está repetida', 'Elimina la página repetida.', 'Sube el documento sin páginas repetidas.'],
    'varias_facturas' => ['muestra más de una factura', 'Fotografía cada factura por separado.', 'Sube cada factura por separado.'],
];

/**
 * El estado final, con los textos para la persona:
 * ['estado', 'titulo', 'mensaje', 'motivo', 'pagina', 'campos' => avisos por campo, 'generales' => avisos sueltos].
 * $avisos viene de factura_comprobar(). $documento: origen (imagen|pdf), paginas.
 */
function factura_clasificar(array $lectura, array $avisos, array $documento, array $contexto = []): array
{
    $foto = ($documento['origen'] ?? 'pdf') === 'imagen';
    // De un PDF no se sabe cuántas páginas tiene: se toma lo que se leyó.
    $total = $foto ? (int)($documento['paginas'] ?? 1)
        : max([1, count($lectura['paginas']), ...array_column($lectura['paginas'], 'pagina'), ...array_column($lectura['problemas'], 'pagina')]);
    $r = ['estado' => 'correcta', 'titulo' => '', 'mensaje' => '', 'motivo' => '', 'pagina' => 1, 'campos' => $avisos, 'generales' => []];
    // Sin una lectura segura, completarla a mano exige comprobar uno por uno los datos principales.
    $terminar = static fn(string $estado, string $motivo, string $titulo, string $mensaje, int $pagina = 1): array
        => ['estado' => $estado, 'motivo' => $motivo, 'titulo' => $titulo, 'mensaje' => $mensaje, 'pagina' => min(max(1, $pagina), max(1, $total)),
            'campos' => $avisos + array_fill_keys(FACTURA_CAMPOS_CRITICOS, 'Compruébalo en el documento.')] + $r;
    $problema = static function (string ...$tipos) use ($lectura): ?array {
        foreach ($lectura['problemas'] as $p) if (in_array($p['tipo'], $tipos, true)) return $p;
        return null;
    };

    // ¿Es una factura?
    if (!in_array($lectura['tipo'], ['factura', 'factura_exenta', 'ilegible'], true)) {
        $que = FACTURA_NOMBRE_TIPO[$lectura['tipo']] ?? null;
        return $terminar('no_factura', 'no_factura', 'Esto no es una factura',
            ($que ? "El documento parece ser $que." : 'El documento parece ser otra cosa.') . ' Aquí solo se registran facturas.');
    }

    // ¿Es UNA factura? Se compara lo leído en cada página, no solo lo que opine la IA.
    $primera = null;
    $folioDistinto = false;
    foreach ($lectura['paginas'] as $p) {
        $rut = rut_valido($p['rut_emisor']) ? rut_normalizar($p['rut_emisor']) : null;
        $folio = folio_normalizar($p['folio']);
        if ($primera === null && ($rut || $folio !== '')) { $primera = [$rut, $folio]; continue; }
        if ($primera === null) continue;
        $otroRut = $rut && $primera[0] && $rut !== $primera[0];
        $dif = $folio !== '' && $primera[1] !== '' ? levenshtein($folio, $primera[1]) : 0;
        if ($otroRut || $dif > 1) {
            return $terminar('ilegible', 'varias', 'Hay páginas de facturas distintas', "La página {$p['pagina']} es de otra "
                . ($otroRut ? 'empresa' : 'factura') . '. ' . ($foto ? 'Deja solo las páginas de una misma factura.' : 'Sube cada factura por separado.'), $p['pagina']);
        }
        $folioDistinto = $folioDistinto || $dif === 1; // una cifra: probablemente mal leída
    }
    if ($p = $problema('varias_facturas')) {
        return $terminar('ilegible', 'varias', 'Hay más de una factura', ($total > 1 ? "La página {$p['pagina']}" : ($foto ? 'La foto' : 'El documento'))
            . ' muestra más de una factura. ' . FACTURA_PROBLEMAS['varias_facturas'][$foto ? 1 : 2], $p['pagina']);
    }
    if ($folioDistinto) $r['campos']['numero_factura'] ??= 'No se lee igual en todas las páginas.';

    // ¿Se puede leer?
    $faltan = array_values(array_filter(['rut_emisor', 'numero_factura', 'fecha', 'total'], static fn($k) => $lectura['campos'][$k] === null));
    $malo = $problema('cortada', 'falta_pagina', 'borrosa', 'reflejo', 'sombra', 'lejos', 'texto_pequeno', 'deteriorada');
    if ($lectura['tipo'] === 'ilegible' || $lectura['legibilidad'] === 'insuficiente' || count($faltan) >= 3
        || ($malo && (in_array('total', $faltan, true) || count($faltan) >= 2))) {
        $mensaje = 'No se distinguen los datos principales. ' . ($foto ? 'Vuelve a fotografiarla más de cerca y con buena luz.' : 'Escanéala de nuevo.');
        if ($malo) {
            [$como, $conFoto, $conArchivo] = FACTURA_PROBLEMAS[$malo['tipo']];
            $sujeto = $foto ? ($total > 1 ? "La foto de la página {$malo['pagina']}" : 'La foto') : ($total > 1 ? "La página {$malo['pagina']}" : 'El documento');
            $zona = ['arriba' => 'parte de arriba', 'abajo' => 'parte de abajo', 'izquierda' => 'orilla izquierda', 'derecha' => 'orilla derecha'][$malo['zona'] ?? ''] ?? null;
            if ($malo['tipo'] === 'falta_pagina') $sujeto = 'La factura';
            elseif ($zona && $malo['tipo'] === 'cortada') $sujeto = "La $zona de " . ($foto ? 'la foto' : 'la hoja') . ($total > 1 ? " {$malo['pagina']}" : '');
            if ($sujeto === 'El documento') $como = strtr($como, ['cortada' => 'cortado', 'borrosa' => 'borroso']);
            $mensaje = "$sujeto $como" . ($faltan ? ' y no se alcanza a ver ' . factura_enumerar($faltan) : '') . '. ' . ($foto ? $conFoto : $conArchivo);
        }
        return $terminar('ilegible', $malo['tipo'] ?? 'ilegible', 'No pudimos leer correctamente la factura', $mensaje, $malo['pagina'] ?? 1);
    }

    // Avisos del documento entero.
    if ($p = $problema('falta_pagina')) $r['generales'][] = 'Parece que falta una página de esta factura.';
    if ($total > 1 && ($p = $problema('pagina_repetida'))) $r['generales'][] = "La página {$p['pagina']} parece repetida.";
    $receptor = rut_normalizar($lectura['campos']['rut_receptor']);
    $negocio = rut_valido($contexto['rut_negocio'] ?? null) ? rut_normalizar($contexto['rut_negocio']) : null;
    if ($receptor && $negocio && $receptor !== $negocio && rut_valido($receptor)) {
        $r['generales'][] = 'La factura está a nombre de otro RUT (' . $lectura['campos']['rut_receptor'] . '). Revisa que corresponda a este negocio.';
    }

    $visibles = array_intersect_key($r['campos'], FACTURA_NOMBRE_CAMPO);
    if (!$visibles && !$r['generales']) return $r;
    $r['estado'] = 'revisar';
    $r['titulo'] = 'Revisa algunos datos de la factura';
    $r['mensaje'] = $visibles ? 'No pudimos identificar con seguridad ' . factura_enumerar(array_keys($visibles)) . '. Comprueba '
        . (count($visibles) > 1 ? 'estos datos' : 'este dato') . ' antes de continuar.' : '';
    return $r;
}

/** ['numero_factura', 'total'] → "el número de factura y el monto total". */
function factura_enumerar(array $campos): string
{
    $n = array_values(array_intersect_key(FACTURA_NOMBRE_CAMPO, array_flip($campos)));
    $ultimo = array_pop($n);
    return $n ? implode(', ', $n) . " y $ultimo" : (string)$ultimo;
}
