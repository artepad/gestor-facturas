<?php
/**
 * Mide la lectura anterior de facturas contra la actual, con los mismos documentos
 * y datos de referencia comprobados por una persona. Ver web/CLAUDE.md, "Facturas:
 * lectura con IA en tres estados".
 *
 * Los documentos van en _privado/muestra-facturas/ (no se versiona ni se sirve por
 * la web): un PDF o una foto por factura, o una carpeta con las fotos de sus páginas.
 *
 *   php scripts/comparar_lectura.php --preparar    crea referencia.csv para completarla
 *   php scripts/comparar_lectura.php               calcula el costo. NO llama a la IA
 *   php scripts/comparar_lectura.php --ejecutar    llama a la IA real: TIENE COSTO. Pide
 *                                                  confirmar escribiendo SI
 *   php scripts/comparar_lectura.php --informe     rehace la tabla con lo ya leído, gratis
 *   ... --modelo=ID                                lee la versión actual con otro modelo de
 *                                                  lib/ia_modelos.php, solo en esta medición
 *
 * "Anterior" es lo que se usaba hasta el 2026-12-30: instrucciones antiguas con Haiku 4.5.
 * "Nueva" es lo que usa hoy Minimark. Con --modelo=claude-haiku-4-5-20251001 las dos usan
 * el mismo modelo, y la diferencia se debe solo a las instrucciones y comprobaciones.
 * Cada respuesta queda guardada: si se corta a medias, al repetir --ejecutar no se
 * vuelve a pagar lo que ya se leyó. No guarda facturas ni cambia la configuración.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
$_SERVER['HTTP_HOST'] = 'localhost'; // siempre el ambiente local
$raiz = dirname(__DIR__);
require "$raiz/app/bootstrap.php";
require_once "$raiz/lib/db.php";
require_once "$raiz/lib/factura_validacion.php";
require_once "$raiz/lib/imagen_pdf.php";
require_once __DIR__ . '/comparacion/lectura_anterior.php';

const MODELO_ANTERIOR = 'claude-haiku-4-5-20251001';
const COLUMNAS = ['archivo', 'tipo', 'rut_emisor', 'numero_factura', 'fecha', 'total', 'razon_social', 'rut_receptor', 'fecha_vencimiento', 'neto', 'exento', 'iva', 'impuestos_adicionales', 'descuento'];
const PRINCIPALES = ['rut_emisor', 'numero_factura', 'fecha', 'total'];

$opcion = static fn(string $o): bool => in_array("--$o", $argv, true);
$modelo = null;
foreach ($argv as $a) if (str_starts_with($a, '--modelo=')) $modelo = substr($a, 9);
$carpeta = "$raiz/_privado/muestra-facturas";
if (!is_dir($carpeta)) mkdir($carpeta, 0755, true);

// ---------- La muestra ----------
$muestra = [];
foreach (glob("$carpeta/*") as $ruta) {
    if (is_dir($ruta)) {
        $fotos = array_values(array_filter(glob("$ruta/*"), static fn($f) => preg_match('/\.(jpe?g|png)$/i', $f)));
        natcasesort($fotos);
        if ($fotos) $muestra[basename($ruta)] = array_values($fotos);
    } elseif (preg_match('/\.(pdf|jpe?g|png)$/i', $ruta)) {
        $muestra[basename($ruta)] = [$ruta];
    }
}
if (!$muestra) exit("No hay facturas en $carpeta\nCopia ahí los PDF o las fotos y vuelve a intentar.\n");

$csv = "$carpeta/referencia.csv";
if ($opcion('preparar')) {
    if (is_file($csv)) exit("Ya existe $csv. No se toca.\n");
    $f = fopen($csv, 'w');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, COLUMNAS, ';', '"', '');
    foreach (array_keys($muestra) as $n) fputcsv($f, array_pad([$n, 'factura'], count(COLUMNAS), ''), ';', '"', '');
    fclose($f);
    exit("Creada $csv\nComplétala mirando cada papel. Vacío = no aparece en la factura; «?» = existe, pero no se puede leer.\n"
       . "tipo: factura, factura_exenta, guia_despacho, nota_credito, comprobante_pago, otro, ilegible...\n");
}

$documento = static function (array $rutas): string {
    if (preg_match('/\.pdf$/i', $rutas[0])) return (string)file_get_contents($rutas[0]);
    $paginas = [];
    foreach ($rutas as $i => $r) $paginas[] = imagen_factura_a_jpeg($r, $i + 1);
    return jpegs_a_pdf($paginas);
};
$paginasDe = static fn(array $rutas): int => preg_match('/\.pdf$/i', $rutas[0])
    ? max(1, preg_match_all('~/Type\s*/Page\b~', (string)file_get_contents($rutas[0]))) : count($rutas);

// ---------- Costo ----------
$cfg = \App\Models\Configuracion::obtenerIa(cargar_config());
$modelos = ['anterior' => MODELO_ANTERIOR, 'nueva' => $modelo ?? $cfg['modelo']];
if (!isset(IA_MODELOS[$modelos['nueva']])) exit("El modelo {$modelos['nueva']} no está en lib/ia_modelos.php.\n");
$estimar = static fn(string $v, int $paginas): float => $v === 'nueva' ? factura_ia_costo($modelos[$v], $paginas)
    : ia_costo_estimado($modelos[$v], LecturaAnterior\FACTURA_IA_PROMPT . json_encode(LecturaAnterior\FACTURA_IA_HERRAMIENTA, JSON_UNESCAPED_UNICODE), 350, $paginas);

$archivoDatos = "$carpeta/lecturas.json";
$lecturas = is_file($archivoDatos) ? json_decode((string)file_get_contents($archivoDatos), true) : [];
$huella = ['anterior' => md5(LecturaAnterior\FACTURA_IA_PROMPT . json_encode(LecturaAnterior\FACTURA_IA_HERRAMIENTA)), 'nueva' => md5(FACTURA_IA_PROMPT . json_encode(FACTURA_IA_HERRAMIENTA))];
$clave = static fn(string $version, string $nombre): string => "$version|{$modelos[$version]}|" . substr($huella[$version], 0, 8) . '|' . md5(implode('', array_map('md5_file', $muestra[$nombre]))) . "|$nombre";

$falta = ['anterior' => 0, 'nueva' => 0];
$estimado = ['anterior' => 0.0, 'nueva' => 0.0];
foreach ($muestra as $nombre => $rutas) foreach ($falta as $v => $_) {
    if (isset($lecturas[$clave($v, $nombre)])) continue;
    $falta[$v]++;
    $estimado[$v] += $estimar($v, $paginasDe($rutas));
}
$suma = array_sum($estimado);
$maximo = $estimado['anterior'] * 3 + $estimado['nueva'] * 2; // la anterior a veces lee dos o tres veces
printf("Muestra: %d facturas, %d páginas. Anterior: %s. Nueva: %s\n", count($muestra), array_sum(array_map($paginasDe, $muestra)), $modelos['anterior'], $modelos['nueva']);
printf("Por leer: %d con la versión anterior y %d con la nueva.\n", $falta['anterior'], $falta['nueva']);
printf("Costo estimado: US$ %.3f (anterior %.3f + nueva %.3f). Tope razonable: US$ %.3f\n", $suma, $estimado['anterior'], $estimado['nueva'], $maximo);

if (!$opcion('ejecutar') && !$opcion('informe')) exit("\nNo se llamó a la IA. Para medir de verdad: --ejecutar\n");
if (!is_file($csv)) exit("\nFalta referencia.csv: créala con --preparar y complétala.\n");

// ---------- Leer ----------
if ($opcion('ejecutar') && array_sum($falta)) {
    if (!$cfg['api_key']) exit("No hay clave de IA configurada.\n");
    echo "\nEsto SÍ tiene costo. Escribe SI para continuar: ";
    if (trim((string)fgets(STDIN)) !== 'SI') exit("Cancelado. No se gastó nada.\n");
    $gastado = 0.0;
    $tmp = tempnam(sys_get_temp_dir(), 'fac');
    foreach ($muestra as $nombre => $rutas) {
        file_put_contents($tmp, $documento($rutas));
        foreach (['anterior', 'nueva'] as $v) {
            $k = $clave($v, $nombre);
            if (isset($lecturas[$k])) continue;
            if ($gastado > $maximo) { echo "Se alcanzó el tope de costo. Se detiene aquí.\n"; break 2; }
            $inicio = microtime(true);
            $GLOBALS['usoAnterior'] = [];
            try {
                $con = ['modelo' => $modelos[$v]] + $cfg;
                $r = $v === 'nueva' ? factura_ia_leer($con, $tmp) : LecturaAnterior\procesar_factura_con_ia($con, $tmp);
            } catch (Throwable $e) {
                echo "  $v  $nombre: no se pudo leer (" . $e->getMessage() . ")\n";
                continue;
            }
            $usos = $v === 'nueva' ? [$r['uso']] : $GLOBALS['usoAnterior'];
            $lecturas[$k] = ['lectura' => $r, 'segundos' => round(microtime(true) - $inicio, 1),
                'uso' => ['entrada' => array_sum(array_column($usos, 'entrada')), 'salida' => array_sum(array_column($usos, 'salida'))]];
            $gastado += ia_costo($modelos[$v], $lecturas[$k]['uso']);
            file_put_contents($archivoDatos, json_encode($lecturas, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            printf("  %-8s  %s  %.1f s\n", $v, $nombre, $lecturas[$k]['segundos']);
        }
    }
    unlink($tmp);
    printf("Gastado: US$ %.4f\n", $gastado);
}

// ---------- Comparar con la referencia ----------
$referencia = [];
$f = fopen($csv, 'r');
$cabecera = array_map(static fn($c) => trim($c, "\xEF\xBB\xBF \""), fgetcsv($f, null, ';', '"', ''));
while ($fila = fgetcsv($f, null, ';', '"', '')) if (trim((string)$fila[0]) !== '') $referencia[$fila[0]] = array_combine($cabecera, array_pad($fila, count($cabecera), ''));
fclose($f);

$parejo = static function (string $campo, $v): string {
    $v = trim((string)$v);
    if ($v === '' || $v === '?') return '';
    if (in_array($campo, ['rut_emisor', 'rut_receptor'], true)) return rut_normalizar($v) ?? $v;
    if ($campo === 'numero_factura') return folio_normalizar($v);
    if (str_starts_with($campo, 'fecha')) return fecha_factura_a_iso($v) ?? $v;
    if ($campo === 'razon_social') return preg_replace('/[^A-Z0-9]/', '', strtr(mb_strtoupper($v), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N']));
    // Un monto en cero es lo mismo que no traerlo.
    return (string)(int)(is_numeric($v) && !preg_match('/\.\d{3}$/', $v) ? $v : parsear_monto_clp($v)) ?: '';
};
$n = [];
$detalle = [];
foreach ($muestra as $nombre => $rutas) {
    $ref = $referencia[$nombre] ?? null;
    if (!$ref || (!in_array($ref['tipo'], ['ilegible'], true) && str_starts_with($ref['tipo'], 'factura') && trim($ref['total'] . $ref['numero_factura']) === '')) {
        echo "Sin referencia completa, no se cuenta: $nombre\n";
        continue;
    }
    if (!isset($lecturas[$clave('anterior', $nombre)], $lecturas[$clave('nueva', $nombre)])) { echo "Sin las dos lecturas, no se cuenta: $nombre\n"; continue; }
    $esFactura = str_starts_with($ref['tipo'], 'factura');
    foreach (['anterior', 'nueva'] as $v) {
        $l = $lecturas[$clave($v, $nombre)];
        $x = $l['lectura'];
        if ($v === 'nueva') {
            $campos = $x['campos'];
            $r = factura_clasificar($x, factura_comprobar($x), ['origen' => preg_match('/\.pdf$/i', $rutas[0]) ? 'pdf' : 'imagen', 'paginas' => count($rutas)]);
            [$estado, $avisos] = [$r['estado'], $r['campos']];
        } else {
            // Lo que se veía antes: un solo aviso para toda la factura, o ninguno.
            $campos = $x;
            $dudosa = $x['confianza'] < 0.7 || preg_match('/revisar|sospechos|advertencia|ilegible/i', (string)$x['notas']);
            $estado = !$x['es_factura'] ? 'no_factura' : ($dudosa ? 'revisar' : 'correcta');
            $avisos = $dudosa || !$x['es_factura'] ? array_fill_keys(PRINCIPALES, '') : [];
        }
        $n[$v]['docs'] = ($n[$v]['docs'] ?? 0) + 1;
        $n[$v]['costo'] = ($n[$v]['costo'] ?? 0) + ia_costo($modelos[$v], $l['uso']);
        $n[$v]['segundos'] = ($n[$v]['segundos'] ?? 0) + $l['segundos'];
        if (!$esFactura) {
            $bien = $estado === 'ilegible' || $estado === 'no_factura';
            $n[$v]['rechazo_total'] = ($n[$v]['rechazo_total'] ?? 0) + 1;
            $n[$v]['rechazo_bien'] = ($n[$v]['rechazo_bien'] ?? 0) + (int)$bien;
            if (!$bien) $detalle[] = "- **$nombre** ($v): era «{$ref['tipo']}» y quedó como «{$estado}».";
            continue;
        }
        $n[$v]['facturas'] = ($n[$v]['facturas'] ?? 0) + 1;
        $malos = 0;
        foreach (array_slice(COLUMNAS, 2) as $campo) {
            if (!array_key_exists($campo, $campos)) continue;
            $debe = $parejo($campo, $ref[$campo]);
            $dio = $parejo($campo, $campos[$campo]);
            $ilegible = trim($ref[$campo]) === '?';
            $bien = $debe === $dio;
            $n[$v]['campo'][$campo][0] = ($n[$v]['campo'][$campo][0] ?? 0) + (int)$bien;
            $n[$v]['campo'][$campo][1] = ($n[$v]['campo'][$campo][1] ?? 0) + 1;
            if (!in_array($campo, PRINCIPALES, true)) continue;
            $avisado = isset($avisos[$campo]) || in_array($estado, ['ilegible', 'no_factura'], true);
            if (!$bien) {
                $malos++;
                $que = $avisado ? 'detectados' : 'inadvertidos';
                $n[$v][$que] = ($n[$v][$que] ?? 0) + 1;
                $detalle[] = "- **$nombre** ($v), $campo: debía ser «{$ref[$campo]}» y leyó «" . ($campos[$campo] ?? 'nada') . '»' . ($avisado ? ', con aviso.' : '. **Sin aviso.**');
            } elseif ($avisado && !$ilegible) {
                $n[$v]['innecesarias'] = ($n[$v]['innecesarias'] ?? 0) + 1;
            }
        }
        $n[$v]['completas'] = ($n[$v]['completas'] ?? 0) + (int)($malos === 0);
        $n[$v]['verdes'] = ($n[$v]['verdes'] ?? 0) + (int)($estado === 'correcta');
    }
}
if (!$n) exit("\nNo hay facturas para comparar.\n");

$celda = static fn(callable $c): string => '| ' . $c($n['anterior']) . ' | ' . $c($n['nueva']) . " |\n";
$de = static fn($a, $b): string => $b ? "$a de $b (" . round($a / $b * 100) . '%)' : '—';
$md = '# Lectura anterior y nueva' . "\n\nAnterior: {$modelos['anterior']}. Nueva: {$modelos['nueva']}. " . date('d-m-Y H:i') . ". {$n['nueva']['docs']} documentos.\n\n| | Anterior | Nueva |\n|---|---|---|\n";
foreach (array_slice(COLUMNAS, 2) as $campo) $md .= "| $campo " . $celda(static fn($x) => isset($x['campo'][$campo]) ? $de(...$x['campo'][$campo]) : 'no lo leía');
$md .= '| Facturas con los 4 datos principales correctos ' . $celda(static fn($x) => $de($x['completas'] ?? 0, $x['facturas'] ?? 0));
$md .= '| Listas para guardar sin revisar nada ' . $celda(static fn($x) => $de($x['verdes'] ?? 0, $x['facturas'] ?? 0));
$md .= '| Errores detectados (con aviso) ' . $celda(static fn($x) => (string)($x['detectados'] ?? 0));
$md .= '| **Errores inadvertidos (sin aviso)** ' . $celda(static fn($x) => (string)($x['inadvertidos'] ?? 0));
$md .= '| Advertencias innecesarias ' . $celda(static fn($x) => (string)($x['innecesarias'] ?? 0));
$md .= '| Documentos que no debían aceptarse, detenidos ' . $celda(static fn($x) => $de($x['rechazo_bien'] ?? 0, $x['rechazo_total'] ?? 0));
$md .= '| Tiempo promedio ' . $celda(static fn($x) => round($x['segundos'] / $x['docs'], 1) . ' s');
$md .= '| Costo promedio ' . $celda(static fn($x) => 'US$ ' . number_format($x['costo'] / $x['docs'], 4));
$md .= "\n## Diferencias\n\n" . ($detalle ? implode("\n", $detalle) : 'Ninguna.') . "\n";
file_put_contents("$carpeta/informe-" . preg_replace('/[^a-z0-9.-]/i', '_', $modelos['nueva']) . '.md', $md);
echo "\n$md";
