<?php
/**
 * Prueba de "Agregar factura" con PDF e imágenes (ver web/CLAUDE.md, "Facturas:
 * subir imágenes"). No gasta nada ni toca datos reales: arma en la carpeta
 * temporal una copia de Minimark, con su propia base (mm_prueba_factura_foto) y
 * una IA simulada local — en la copia ni siquiera queda la dirección de la IA
 * real — y al terminar borra todo.
 *
 *   php scripts/prueba_factura_foto.php             corre las pruebas
 *   php scripts/prueba_factura_foto.php --servir    además deja la copia abierta
 *                                                   para usarla en el navegador
 *                                                   (hasta crear el archivo "parar")
 *   php scripts/prueba_factura_foto.php --celular   no prueba nada: abre la copia en la
 *                                                   red Wi-Fi para probar la cámara desde
 *                                                   un celular (usa el Apache de XAMPP).
 *                                                   Se cierra y se borra con Enter.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
set_error_handler(function (int $n, string $m, string $a, int $l) {
    if (error_reporting() & $n) throw new ErrorException($m, 0, $n, $a, $l);
    return false;
});

$celular = in_array('--celular', $argv, true);
define('BD_PRUEBA', $celular ? 'mm_prueba_camara' : 'mm_prueba_factura_foto');
const PUERTOS = [8795, 8796];   // dos servidores: PHP atiende de a uno, y así hay simultaneidad real
define('PUERTO_IA', $celular ? 8798 : 8797);
const URL_IA = 'https://api.anthropic.com/v1/messages';
$web = dirname(__DIR__);
$tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/minimark_prueba_factura_foto';
if ($celular) {
    $htdocs = str_replace('\\', '/', dirname(PHP_BINARY, 2)) . '/htdocs';
    $tmp = "$htdocs/camara";
    if (!is_dir($htdocs)) exit("No se encontró la carpeta htdocs de XAMPP.\n");
    if (is_dir($tmp) && !is_file("$tmp/ia.php")) exit("Ya existe $tmp y no es de esta prueba. No se toca nada.\n");
    foreach ([80 => 'Apache', 3306 => 'MySQL'] as $puerto => $nombre) {
        if (!($c = @fsockopen('127.0.0.1', $puerto, $en, $em, 2))) exit("$nombre no está encendido. Enciéndelo en el panel de XAMPP y vuelve a intentar.\n");
        fclose($c);
    }
}

// ---------- La copia aislada ----------
function borrar(string $ruta): void
{
    if (!file_exists($ruta)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ruta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($ruta);
}
function copiar(string $de, string $a): void
{
    @mkdir($a, 0755, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($de, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $destino = $a . '/' . str_replace('\\', '/', substr($f->getPathname(), strlen($de) + 1));
        $f->isDir() ? @mkdir($destino, 0755, true) : copy($f->getPathname(), $destino);
    }
}
$_SERVER['HTTP_HOST'] = 'localhost';
$db = (require "$web/config.php")['db'];
borrar($tmp);
foreach (['app', 'lib', 'assets'] as $c) copiar("$web/$c", "$tmp/$c");
copy("$web/index.php", "$tmp/index.php");
copiar("$web/scripts/comparacion", "$tmp/scripts/comparacion");
copy("$web/scripts/comparar_lectura.php", "$tmp/scripts/comparar_lectura.php");
foreach (['documentos/facturas', 'logs', 'sesiones'] as $c) mkdir("$tmp/$c", 0755, true);
file_put_contents("$tmp/config.php", '<?php return ' . var_export([
    'db' => ['nombre' => BD_PRUEBA] + $db, 'setup_key' => 'prueba', 'clave_cifrado' => base64_encode(random_bytes(32)),
    'carpeta_pdf' => "$tmp/documentos/facturas", 'anthropic' => ['api_key' => 'simulada', 'modelo' => 'claude-haiku-4-5-simulado'],
], true) . ';');
foreach (['lib/factura_ia.php', 'scripts/comparacion/lectura_anterior.php'] as $lib) {
    file_put_contents("$tmp/$lib", str_replace(URL_IA, 'http://127.0.0.1:' . PUERTO_IA . '/', file_get_contents("$tmp/$lib"), $cambios));
    if ($cambios < 1 || str_contains(file_get_contents("$tmp/$lib"), 'api.anthropic.com')) exit("No se pudo aislar la IA. No se prueba nada.\n");
}
file_put_contents("$tmp/router.php", '<?php $f = __DIR__ . parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
if (is_file($f) && str_contains($f, "/assets/")) return false; ini_set("session.save_path", __DIR__ . "/sesiones"); require __DIR__ . "/index.php";');
if ($celular) {
    // Con Apache: solo assets/ se sirve directo; lo demás entra por aquí. Con sesiones
    // propias, para que estas cuentas ficticias no sirvan en el Minimark local. Si la
    // ventana se cerró sin borrar la copia, deja de atender.
    file_put_contents("$tmp/.htaccess", "Options -Indexes\nRewriteEngine On\nRewriteRule ^(assets/|entrada\\.php$) - [L]\nRewriteRule ^ entrada.php [L]\n");
    file_put_contents("$tmp/entrada.php", '<?php if (!@fsockopen("127.0.0.1", ' . PUERTO_IA . ', $n, $m, 1)) { http_response_code(503); exit("La prueba ya se cerro."); }
ini_set("session.save_path", __DIR__ . "/sesiones"); require __DIR__ . "/index.php";');
}
// La IA simulada: anota cada llamada (son las que costarían) y contesta según modo.json.
file_put_contents("$tmp/ia.php", '<?php
$m = json_decode((string)@file_get_contents(__DIR__ . "/modo.json"), true) ?: [];
$p = json_decode(file_get_contents("php://input"), true);
$pdf = base64_decode($p["messages"][0]["content"][0]["source"]["data"] ?? "");
file_put_contents(__DIR__ . "/llamadas.log", json_encode(["modelo" => $p["model"], "campos" => array_keys($p), "forzada" => $p["tool_choice"] ?? null, "pdf" => substr($pdf, 0, 5), "paginas" => preg_match_all("~/Type /Page\b~", $pdf), "md5" => md5($pdf)]) . "\n", FILE_APPEND | LOCK_EX);
usleep((int)(($m["demora"] ?? 0) * 1e6));
header("Content-Type: application/json");
// Lo que Haiku 5.5 rechaza con 400, según su guía de migración.
$malos = array_intersect(["temperature", "top_p", "top_k"], array_keys($p));
if (($p["thinking"]["type"] ?? "") === "enabled") $malos[] = "budget_tokens";
if (end($p["messages"])["role"] !== "user") $malos[] = "prefill";
if ($malos && str_contains($p["model"], "haiku-5-5")) { http_response_code(400); exit(json_encode(["error" => ["message" => "No admitido: " . implode(", ", $malos)]])); }
if (!empty($m["error"])) { http_response_code($m["error"]); exit(json_encode(["error" => ["message" => $m["motivo"] ?? "Servicio ocupado (simulado)."]])); }
echo json_encode(["stop_reason" => $m["fin"] ?? "tool_use", "usage" => ["input_tokens" => 4000, "output_tokens" => 500], "model" => $p["model"], "content" => [["type" => "thinking", "thinking" => "", "signature" => "x"], ["type" => "tool_use", "name" => $p["tool_choice"]["name"], "input" => ($m["datos"] ?? []) + ["es_factura" => true, "tipo_documento" => "factura",
  "proveedor" => "Distribuidora Ejemplo", "razon_social" => "Comercial Ejemplo Ficticio S.A.", "rut_emisor" => "11.111.111-1", "numero_factura" => "123",
  "fecha" => date("d-m-Y", time() - 86400), "neto" => "148.832", "iva" => "28.278", "exento" => null, "impuestos_adicionales" => [], "descuento" => null,
  "total" => "177.110", "rotulo_fecha" => "Fecha Emision", "rotulo_total" => "TOTAL", "fecha_vencimiento" => null, "razon_social_receptor" => "Almacen Ficticio",
  "rut_receptor" => "22.222.222-2", "orden_compra" => null, "total_en_palabras" => null, "moneda" => "CLP", "dudas" => [], "problemas" => [], "legibilidad" => "completa",
  "confianza" => 0.95, "notas" => null]]]]);');

$pdo = new PDO("mysql:host={$db['host']};charset=utf8mb4", $db['usuario'], $db['clave'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA . '; CREATE DATABASE ' . BD_PRUEBA . ' CHARACTER SET utf8mb4; USE ' . BD_PRUEBA);
$s = $pdo->query(file_get_contents("$web/lib/esquema.sql"));
while ($s->nextRowset());
$s = null;
$pdo->exec("INSERT INTO negocios (id, slug, nombre, rut) VALUES (1, 'prueba-uno', 'Prueba Uno', '22222222-2'), (2, 'prueba-dos', 'Prueba Dos', NULL)");
$clave = password_hash('prueba123', PASSWORD_BCRYPT, ['cost' => 4]);
$pdo->prepare("INSERT INTO usuarios (id, email, password_hash, nombre, rol) VALUES (1,'admin@prueba.test',?,'Admin Prueba','admin'),
    (2,'vendedor@prueba.test',?,'Vendedor Prueba','vendedor')")->execute([$clave, $clave]);
$pdo->exec('INSERT INTO usuario_negocio (usuario_id, negocio_id) VALUES (2, 1)');
$pdo->exec('INSERT IGNORE INTO configuracion (id, ia_activada) VALUES (1, 1)');
$pdo->exec("INSERT INTO facturas (uuid_local, negocio_id, proveedor, numero_factura, fecha, total, confianza, ruta_pdf, origen)
    VALUES (UUID(), 1, 'Antigua Con Documento', '900', '2026-01-10', 5000, 0.9, 'prueba-uno/2026/01/antigua.pdf', 'sync'),
           (UUID(), 1, 'Antigua Sin Documento', '901', '2026-01-11', 6000, 0.9, NULL, 'sync')");
mkdir("$tmp/documentos/facturas/prueba-uno/2026/01", 0755, true);
file_put_contents("$tmp/documentos/facturas/prueba-uno/2026/01/antigua.pdf", "%PDF-1.4\nantigua\n%%EOF\n");

$procesos = [];
$servidores = $celular ? [PUERTO_IA => 'ia.php'] : [PUERTOS[0] => 'router.php', PUERTOS[1] => 'router.php', PUERTO_IA => 'ia.php'];
foreach ($servidores as $puerto => $archivo) {
    $procesos[] = proc_open([PHP_BINARY, '-S', "127.0.0.1:$puerto", '-t', $tmp, "$tmp/$archivo"],
        [['file', 'php://stdin', 'r'], ['file', "$tmp/logs/$puerto.log", 'w'], ['file', "$tmp/logs/$puerto.log", 'a']], $tubos, $tmp);
}
register_shutdown_function(function () use (&$procesos, &$pdo, $tmp) {
    foreach ($procesos as $p) { proc_terminate($p); proc_close($p); }
    $pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA);
    chdir(sys_get_temp_dir());
    for ($i = 0; $i < 20; $i++) { // Windows demora en soltar los archivos de los servidores
        try { borrar($tmp); return; } catch (Throwable $e) { usleep(250000); }
    }
    echo "Quedó sin borrar $tmp: {$e->getMessage()}\n";
});
foreach (array_keys($servidores) as $puerto) {
    for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', $puerto, $en, $em, 0.2)); $i++) usleep(100000);
    if (!$c) exit("No partió el servidor de prueba $puerto.\n");
    fclose($c);
}

if ($celular) {
    file_put_contents("$tmp/ia.php", str_replace('"numero_factura" => "123"', '"numero_factura" => (string)random_int(1000, 99999)', file_get_contents("$tmp/ia.php")));
    file_put_contents("$tmp/modo.json", '{"demora": 1.5}');
    // La dirección de este equipo en la red: "conectar" por UDP no envía nada, solo elige la salida.
    $s = @stream_socket_client('udp://192.0.2.1:9', $en, $em, 1);
    $ip = $s ? strtok((string)stream_socket_get_name($s, false), ':') : '';
    $url = "http://$ip/camara/";
    if (!$ip || !str_contains((string)@file_get_contents($url . 'login.php'), 'Minimark')) exit("No se pudo abrir $url. Revisa que el computador esté conectado al Wi-Fi.\n");
    echo "\n  LISTO. En el celular, conectado al mismo Wi-Fi, abre Chrome o Safari y escribe:\n\n      $url\n\n"
       . "  Correo: vendedor@prueba.test     Clave: prueba123\n\n"
       . "  Es una copia de prueba: la lectura es simulada y siempre responde datos inventados.\n"
       . "  No cierres esta ventana mientras pruebas.\n\n  Al terminar, presiona Enter aquí: se borra todo, también las fotos.\n";
    fgets(STDIN);
    exit("  Cerrando y borrando la copia...\n");
}

// ---------- Herramientas ----------
$total = $fallas = 0;
function ok(string $n, bool $si, $extra = null): void
{
    global $total, $fallas;
    $total++;
    if (!$si) $fallas++;
    echo ($si ? '  OK    ' : '  FALLA ') . $n . ($si || $extra === null ? '' : '  -> ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
}
function valor(string $sql, array $a = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); }
function fila(string $sql, array $a = []): array { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->fetch() ?: []; }
function modo(array $m = []): void { global $tmp; file_put_contents("$tmp/modo.json", json_encode($m)); }
function llamadas(): array { global $tmp; return array_map(fn($l) => json_decode($l, true), @file("$tmp/llamadas.log") ?: []); }
function temporales(): array { global $tmp; return array_values(array_filter(array_map('basename', glob("$tmp/documentos/facturas/_tmp/*") ?: []), fn($f) => !str_ends_with($f, '.cancelada'))); }
function solicitud(): string { return bin2hex(random_bytes(16)); }
function archivo(string $nombre, string $contenido): string { global $tmp; $r = "$tmp/" . solicitud() . "_$nombre"; file_put_contents($r, $contenido); return $r; }
function foto(int $ancho, int $alto, string $tipo = 'jpeg'): string
{
    $i = imagecreatetruecolor($ancho, $alto);
    imagefill($i, 0, 0, imagecolorallocate($i, 240, 240, 235));
    for ($k = 1; $k < 15; $k++) imagestring($i, 5, 20, (int)($alto / 16 * $k), "Producto de ejemplo $k   1.000", 0);
    ob_start();
    $tipo === 'jpeg' ? imagejpeg($i, null, 85) : imagepng($i);
    return ob_get_clean();
}
final class Cliente
{
    public string $token = '';
    public function __construct(private string $email = '')
    {
        global $tmp;
        $this->cookies = "$tmp/" . solicitud() . '.cookies';
        if ($email === '') return;
        $this->pedir('/login.php', ['email' => $email, 'clave' => 'prueba123']);
        preg_match('/id="facturaNueva" data-token="([^"]+)"/', $this->pedir('/panel_facturas.php')[1], $m);
        $this->token = $m[1] ?? '';
    }
    private string $cookies;
    public function preparar(string $ruta, ?array $post = null, int $servidor = 0)
    {
        $c = curl_init('http://127.0.0.1:' . PUERTOS[$servidor] . $ruta);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->cookies, CURLOPT_COOKIEFILE => $this->cookies, CURLOPT_TIMEOUT => 60]
            + ($post === null ? [] : [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]));
        return $c;
    }
    public function pedir(string $ruta, ?array $post = null): array
    {
        $c = $this->preparar($ruta, $post);
        return [1 => (string)curl_exec($c), 0 => curl_getinfo($c, CURLINFO_HTTP_CODE)];
    }
    public function datos(string $accion, string $sol, array $mas = [], int $negocio = 1): array
    {
        return $mas + ['_token' => $this->token, 'accion' => $accion, 'negocio_id' => $negocio, 'solicitud' => $sol];
    }
    public function api(string $accion, string $sol, array $mas = [], int $negocio = 1): array
    {
        [$http, $r] = (function ($x) { return [$x[0], $x[1]]; })($this->pedir('/factura_ia.php', $this->datos($accion, $sol, $mas, $negocio)));
        return ['http' => $http] + (json_decode($r, true) ?: ['crudo' => substr($r, 0, 300)]);
    }
}
function imagenes(array $rutas): array
{
    $r = [];
    foreach (array_values($rutas) as $i => $ruta) $r["imagenes[$i]"] = new CURLFile($ruta, 'image/jpeg', "p$i.jpg");
    return $r;
}
function simultaneas(array $manejadores): array
{
    $m = curl_multi_init();
    foreach ($manejadores as $c) curl_multi_add_handle($m, $c);
    do { curl_multi_exec($m, $vivos); curl_multi_select($m, 0.05); } while ($vivos);
    return array_map(fn($c) => ['http' => curl_getinfo($c, CURLINFO_HTTP_CODE)] + (json_decode((string)curl_multi_getcontent($c), true) ?: []), $manejadores);
}
$AYER = date('Y-m-d', time() - 86400);
function campos(array $c = []): array
{
    global $AYER;
    // Otra factura del mismo proveedor, día y total pide confirmar el número: aquí se da por confirmado.
    $c += ['numero_factura' => (string)random_int(10000, 9999999)];
    return $c + ['confirmados' => json_encode(['numero_factura' => $c['numero_factura']]),'proveedor' => 'Distribuidora Ejemplo', 'razon_social' => 'Comercial Ejemplo Ficticio S.A.', 'rut_emisor' => '11.111.111-1',
                 'fecha' => $AYER, 'total' => '177.110', 'notas' => ''];
}
function paginasDe(string $pdf): array { preg_match_all('~/Subtype /Image /Width (\d+) /Height (\d+)~', $pdf, $m, PREG_SET_ORDER); return array_map(fn($x) => [(int)$x[1], (int)$x[2]], $m); }

modo();
$vend = new Cliente('vendedor@prueba.test');
$adm = new Cliente('admin@prueba.test');
$PDF = archivo('f.pdf', "%PDF-1.4\n1 0 obj << /Type /Page >> endobj\n%%EOF\n");
$F1 = archivo('a.jpg', foto(1500, 2000)); $F2 = archivo('b.jpg', foto(1000, 1400)); $F3 = archivo('c.jpg', foto(1600, 900));
$F4 = archivo('d.jpg', foto(1100, 1500)); $F5 = archivo('e.jpg', foto(1200, 1600));
ok('Entran las dos cuentas ficticias', $vend->token !== '' && $adm->token !== '');

echo "\n== Permisos ==\n";
$n = count(llamadas());
$r = (new Cliente())->api('analizar', solicitud(), ['pdf' => new CURLFile($PDF)]);
ok('Sin sesión no entra, y se distingue como sesión cerrada', $r['http'] === 403 && ($r['codigo'] ?? '') === 'sesion', $r);
$r = $vend->api('analizar', solicitud(), ['pdf' => new CURLFile($PDF), '_token' => 'malo']);
ok('Sin la clave del formulario no entra', $r['http'] === 403, $r);
ok('El vendedor no puede subir al negocio que no tiene asignado', $vend->api('analizar', solicitud(), ['pdf' => new CURLFile($PDF)], 2)['http'] === 400);
ok('Solicitud con formato raro: rechazada', $vend->api('analizar', '../../config', ['pdf' => new CURLFile($PDF)])['http'] === 400);
ok('Nada de eso llamó a la IA', count(llamadas()) === $n);

echo "\n== PDF, como siempre ==\n";
$s = solicitud();
$r = $vend->api('analizar', $s, ['pdf' => new CURLFile($PDF, 'application/pdf')]);
ok('Se lee con una sola llamada', !empty($r['ok']) && count(llamadas()) === $n + 1, $r);
ok('Trae los datos y el total bien interpretado', ($r['datos']['proveedor'] ?? '') === 'Distribuidora Ejemplo' && (float)($r['datos']['total'] ?? 0) === 177110.0, $r);
$r = $vend->api('guardar', $s, campos(['numero_factura' => '500']));
$f = fila('SELECT * FROM facturas WHERE id = ?', [$r['factura_id'] ?? 0]);
ok('Se guarda como factura web de quien la subió', $f && $f['origen'] === 'web' && (int)$f['creada_por'] === 2 && (float)$f['total'] === 177110.0, $r);
ok('El PDF guardado es idéntico al subido', $f && md5_file("$tmp/documentos/facturas/{$f['ruta_pdf']}") === md5_file($PDF));
ok('«Ver» lo entrega', $f && $vend->pedir("/ver_pdf.php?id={$f['id']}")[1] === file_get_contents($PDF));
ok('No quedan temporales', temporales() === [], temporales());

echo "\n== Una imagen ==\n";
$conGps = archivo('gps.jpg', substr_replace(file_get_contents($F1), "\xFF\xE1" . pack('n', 14) . 'GPSSECRETO12', 2, 0));
$s = solicitud();
$r = $vend->api('analizar', $s, imagenes([$conGps]));
$ll = llamadas(); $u = end($ll);
ok('La IA recibe un PDF de una página', !empty($r['ok']) && $u['pdf'] === '%PDF-' && $u['paginas'] === 1, [$r, $u]);
$r = $vend->api('guardar', $s, campos());
$f = fila('SELECT * FROM facturas WHERE id = ?', [$r['factura_id'] ?? 0]);
$doc = $f ? file_get_contents("$tmp/documentos/facturas/{$f['ruta_pdf']}") : '';
ok('Queda guardada como PDF, con la imagen adentro', paginasDe($doc) === [[1500, 2000]], paginasDe($doc));
ok('Es el mismo documento que leyó la IA', md5($doc) === $u['md5']);
ok('Los datos ocultos de la foto (ubicación) no se guardan', $doc !== '' && !str_contains($doc, 'GPSSECRETO'));
ok('La auditoría dice que vino de una imagen', str_contains((string)valor("SELECT descripcion FROM auditoria WHERE accion='crear_factura_ia' ORDER BY id DESC LIMIT 1"), 'desde una imagen'));
$png = archivo('t.png', (function () { $i = imagecreatetruecolor(800, 1000); imagealphablending($i, false); imagesavealpha($i, true); imagefill($i, 0, 0, imagecolorallocatealpha($i, 0, 0, 0, 127)); ob_start(); imagepng($i); return ob_get_clean(); })());
require_once "$web/lib/imagen_pdf.php";
$i = imagecreatefromstring(imagen_factura_a_jpeg($png)['jpeg']);
ok('Un PNG transparente queda con fondo blanco, no negro', (imagecolorat($i, 400, 500) & 0xFF) > 250);
$grande = imagen_factura_a_jpeg(archivo('g.jpg', foto(3000, 4000)));
ok('Una foto grande se reduce a 2.000 px', $grande['ancho'] === 1500 && $grande['alto'] === 2000);

echo "\n== Varias páginas ==\n";
$s = solicitud(); $n = count(llamadas());
$r = $vend->api('analizar', $s, imagenes([$F3, $F1, $F2]));
$r2 = $vend->api('guardar', $s, campos());
$f = fila('SELECT * FROM facturas WHERE id = ?', [$r2['factura_id'] ?? 0]);
$doc = $f ? file_get_contents("$tmp/documentos/facturas/{$f['ruta_pdf']}") : '';
ok('Tres imágenes: una sola lectura y un solo PDF', !empty($r['ok']) && count(llamadas()) === $n + 1 && substr_count($doc, '%PDF-') === 1);
ok('Las páginas quedan en el orden elegido', paginasDe($doc) === [[1600, 900], [1500, 2000], [1000, 1400]], paginasDe($doc));
ok('La auditoría anota 3 imágenes', str_contains((string)valor("SELECT descripcion FROM auditoria WHERE accion='crear_factura_ia' ORDER BY id DESC LIMIT 1"), 'desde 3 imágenes'));
ok('Cinco páginas entran', !empty($vend->api('analizar', $s5 = solicitud(), imagenes([$F1, $F2, $F3, $F4, $F5]))['ok']));
$vend->api('descartar', $s5);
$n = count(llamadas());
ok('Seis no', $vend->api('analizar', solicitud(), imagenes([$F1, $F2, $F3, $F4, $F5, $conGps]))['http'] === 400 && count(llamadas()) === $n);
$r = $vend->api('analizar', solicitud(), imagenes([$F1, $F2, $F1]));
ok('Una página repetida se avisa, dice cuál y no gasta', $r['http'] === 400 && ($r['codigo'] ?? '') === 'repetida' && $r['pagina'] === 3 && count(llamadas()) === $n && temporales() === [], $r);

echo "\n== Archivos que no corresponden ==\n";
$n = count(llamadas());
$bomba = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 30000, 30000) . "\x08\x02\0\0\0" . pack('N', crc32('IHDR' . pack('NN', 30000, 30000) . "\x08\x02\0\0\0"));
$gif = (function () { $i = imagecreatetruecolor(800, 900); ob_start(); imagegif($i); return ob_get_clean(); })();
foreach (['Un texto con nombre de foto' => 'hola', 'Código PHP con nombre de foto' => '<?php echo 1;', 'Un GIF' => $gif, 'Una imagen gigante tramposa' => $bomba,
          'Una imagen diminuta' => foto(120, 160), 'Un JPG cortado al principio' => substr(file_get_contents($F1), 0, 150)] as $que => $contenido) {
    $r = $vend->api('analizar', solicitud(), imagenes([$F1, archivo('x.jpg', $contenido)]));
    ok("$que: rechazado, con la página indicada", $r['http'] === 400 && str_contains($r['error'] ?? '', 'página 2'), $r);
}
ok('Un falso PDF: rechazado', $vend->api('analizar', solicitud(), ['pdf' => new CURLFile($F1, 'application/pdf', 'x.pdf')])['http'] === 400);
ok('Sin archivo: rechazado', $vend->api('analizar', solicitud())['http'] === 400);
$r = $vend->api('analizar', solicitud(), ['pdf' => new CURLFile(archivo('gordo.pdf', "%PDF-1.4\n" . str_repeat('x', 16 * 1048576)), 'application/pdf')]);
ok('Más de 15 MB: rechazado con su motivo', $r['http'] === 400 && str_contains($r['error'] ?? '', '15 MB'), $r);
ok('Ninguno llegó a la IA ni dejó temporales', count(llamadas()) === $n && temporales() === [], temporales());

echo "\n== Reintentos y doble clic ==\n";
$s = solicitud(); $n = count(llamadas());
$vend->api('analizar', $s, imagenes([$F1]));
$r = $vend->api('analizar', $s, imagenes([$F1]));
ok('Se perdió la respuesta y se reintenta: mismos datos, sin pagar otra lectura', !empty($r['ok']) && $r['datos']['numero_factura'] === '123' && count(llamadas()) === $n + 1, $r);
ok('La misma solicitud con otra foto: rechazada', $vend->api('analizar', $s, imagenes([$F2]))['http'] === 400);
$vend->api('descartar', $s);
modo(['demora' => 1]);
$s = solicitud(); $n = count(llamadas());
$r = simultaneas([$vend->preparar('/factura_ia.php', $vend->datos('analizar', $s, imagenes([$F1])), 0), $vend->preparar('/factura_ia.php', $vend->datos('analizar', $s, imagenes([$F1])), 1)]);
ok('Dos envíos iguales al mismo tiempo: una sola lectura', !empty($r[0]['ok']) && !empty($r[1]['ok']) && count(llamadas()) === $n + 1, [$r, count(llamadas()) - $n]);
modo();
$c = campos();
$r = simultaneas([$vend->preparar('/factura_ia.php', $vend->datos('guardar', $s, $c), 0), $vend->preparar('/factura_ia.php', $vend->datos('guardar', $s, $c), 1)]);
ok('Dos guardados al mismo tiempo: una sola factura', !empty($r[0]['ok']) && $r[0]['factura_id'] === ($r[1]['factura_id'] ?? 0) && (int)valor('SELECT COUNT(*) FROM facturas WHERE numero_factura = ?', [$c['numero_factura']]) === 1, $r);
$r2 = $vend->api('guardar', $s, $c);
ok('Guardar otra vez después: devuelve la misma', ($r2['factura_id'] ?? 0) === $r[0]['factura_id'] && temporales() === [], [$r2, temporales()]);
modo(['error' => 529]);
$s = solicitud();
$r = $vend->api('analizar', $s, imagenes([$F1, $F2]));
ok('La IA falla: se avisa y no queda nada tirado', $r['http'] === 400 && str_contains($r['error'], 'ocupada') && !preg_match('/HTTP|529|simulado/', $r['error']) && temporales() === [], $r);
modo(['fin' => 'max_tokens']);
$r = $vend->api('analizar', solicitud(), imagenes([$F1]));
ok('Una respuesta cortada a la mitad no se usa', $r['http'] === 400 && empty($r['datos']) && temporales() === [], $r);
modo(['error' => 404]);
$r = $vend->api('analizar', solicitud(), imagenes([$F1]));
ok('Si el modelo dejara de existir: avisa al administrador, sin tecnicismos', $r['http'] === 400 && str_contains($r['error'], 'administrador') && !str_contains($r['error'], '404'), $r);
modo();
ok('Reintentar con las mismas fotos: funciona', !empty($vend->api('analizar', $s, imagenes([$F1, $F2]))['ok']));

echo "\n== Si falla el guardado ==\n";
$pdo->exec("CREATE TRIGGER falla BEFORE INSERT ON facturas FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'detalle interno'");
$c = campos();
$r = $vend->api('guardar', $s, $c);
$pdo->exec('DROP TRIGGER falla');
ok('Avisa sin mostrar detalles internos', $r['http'] === 500 && !str_contains(json_encode($r), 'detalle interno'), $r);
$sueltos = fn() => array_values(array_diff(array_map(fn($p) => str_replace('\\', '/', substr($p, strlen("$tmp/documentos/facturas/"))), glob("$tmp/documentos/facturas/prueba-*/*/*/*.pdf")), $pdo->query('SELECT ruta_pdf FROM facturas WHERE ruta_pdf IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)));
ok('No deja un PDF suelto', $sueltos() === [], $sueltos());
ok('Guardar de nuevo funciona, sin volver a leer', !empty($vend->api('guardar', $s, $c)['ok']));

echo "\n== Revisión de datos en el servidor ==\n";
$s = solicitud();
$vend->api('analizar', $s, imagenes([$F1]));
foreach (['Sin proveedor' => ['proveedor' => ' '], 'Sin fecha' => ['fecha' => ''], 'Fecha futura' => ['fecha' => date('Y-m-d', time() + 5 * 86400)], 'Total en cero' => ['total' => '0'],
          'Número de factura larguísimo' => ['numero_factura' => str_repeat('9', 60)]] as $que => $c) {
    $r = $vend->api('guardar', $s, $c + campos());
    ok("$que: avisa y deja corregir", $r['http'] === 400 && !empty($r['error']), $r);
}
ok('Otra persona no puede guardar esa lectura', ($adm->api('guardar', $s, campos())['codigo'] ?? '') === 'vencida');
$adm->api('descartar', $s);
$r = $vend->api('guardar', $s, campos(['numero_factura' => '500']));
ok('Ni descartarla; y una factura repetida pide confirmar', empty($r['ok']) && !empty($r['duplicada']), $r);
ok('Confirmada, se guarda', !empty($vend->api('guardar', $s, campos(['numero_factura' => '500', 'confirmar_duplicada' => '1']))['ok']));

echo "\n== Cancelar ==\n";
modo(['demora' => 2]);
$s = solicitud();
$a = $vend->preparar('/factura_ia.php', $vend->datos('analizar', $s, imagenes([$F1])), 0);
$m = curl_multi_init(); curl_multi_add_handle($m, $a);
$fin = microtime(true) + 1;
do { curl_multi_exec($m, $vivos); curl_multi_select($m, 0.05); } while ($vivos && microtime(true) < $fin);
$b = $vend->preparar('/factura_ia.php', $vend->datos('descartar', $s), 1);
curl_exec($b);
do { curl_multi_exec($m, $vivos); curl_multi_select($m, 0.05); } while ($vivos);
ok('Cancelar mientras lee: no queda nada', curl_getinfo($a, CURLINFO_HTTP_CODE) === 409 && temporales() === [], [curl_multi_getcontent($a), temporales()]);
modo();
unset($a, $b, $m); // sueltan las fotos que estaban enviando
$s = solicitud(); $n = count(llamadas());
$vend->api('descartar', $s);
ok('Cancelar antes de que llegue el envío: ni siquiera se lee', $vend->api('analizar', $s, imagenes([$F1]))['http'] === 409 && count(llamadas()) === $n && temporales() === []);
$carpeta = "$tmp/documentos/facturas/_tmp";
foreach (['pdf', 'json', 'cancelada'] as $e) touch("$carpeta/" . ($vieja = str_repeat('a', 32)) . ".$e", time() - 25 * 3600);
touch("$carpeta/ajeno.txt", time() - 25 * 3600);
$vend->api('descartar', solicitud());
ok('Lo abandonado se borra a las 24 horas, y solo eso', !glob("$carpeta/$vieja.*") && is_file("$carpeta/ajeno.txt"));

echo "\n== El modelo de IA ==\n";
modo();
$vend->api('analizar', $s = solicitud(), imagenes([$F1]));
$u = llamadas(); $u = end($u);
ok('Lee con Haiku 5.5, aunque config.php traiga el modelo anterior', $u['modelo'] === 'claude-haiku-5-5', $u);
ok('Solo envía parámetros que Haiku 5.5 acepta, con la herramienta exigida', $u['campos'] === ['model', 'max_tokens', 'system', 'tools', 'tool_choice', 'messages'] && $u['forzada'] === ['type' => 'tool', 'name' => 'registrar_factura'], $u);
$vend->api('descartar', $s);
modo(['fin' => 'refusal']);
$r = $vend->api('analizar', solicitud(), imagenes([$F1]));
ok('Si el modelo se niega a leer: pide otra foto, no «reintenta»', $r['http'] === 400 && empty($r['datos']) && str_contains($r['error'], 'otra foto'), $r);
modo(['error' => 400, 'motivo' => 'Your credit balance is too low']);
$r = $vend->api('analizar', solicitud(), imagenes([$F1]));
ok('Sin saldo en la cuenta de IA: avisa al administrador, no culpa a la foto', str_contains($r['error'], 'administrador') && !str_contains($r['error'], 'credit'), $r);
modo();
$conf = fn(array $d) => $adm->pedir('/configuracion_ia.php', ['_token' => $adm->token] + $d);
$conf(['accion' => 'guardar_modelo', 'modelo' => 'claude-inventado']);
ok('Configuración no acepta un modelo que no está en la lista', valor('SELECT ia_modelo FROM configuracion WHERE id = 1') === null);
$conf(['accion' => 'guardar_modelo', 'modelo' => 'claude-haiku-4-5-20251001']);
$vend->api('analizar', $s = solicitud(), imagenes([$F1])); $vend->api('descartar', $s);
$u = llamadas(); $u = end($u);
ok('Se puede volver al modelo anterior desde Configuración', $u['modelo'] === 'claude-haiku-4-5-20251001', $u);
$conf(['accion' => 'guardar_modelo', 'modelo' => 'claude-haiku-5-5']);
ok('Elegir el predeterminado lo deja siguiendo al predeterminado', valor('SELECT ia_modelo FROM configuracion WHERE id = 1') === null);
$conf(['accion' => 'probar_actual']);
$u = llamadas(); $u = end($u);
ok('«Probar conexión» usa el mismo modelo y el mismo camino', $u['modelo'] === 'claude-haiku-5-5' && $u['forzada']['name'] === 'confirmar' && (int)valor('SELECT ia_ultima_prueba_ok FROM configuracion WHERE id = 1') === 1, $u);

echo "\n== Los tres estados ==\n";
$leer = function (array $datos, ?array $archivos = null) use ($vend, $F1): array {
    modo(['datos' => $datos]);
    $s = solicitud();
    $r = $vend->api('analizar', $s, $archivos ?? imagenes([$F1]));
    modo();
    return [$s, $r, $r['lectura'] ?? []];
};
$guardar = fn(string $s, array $c, array $confirmados = [], array $mas = []) => $vend->api('guardar', $s, $mas + ['confirmados' => json_encode($confirmados)] + campos($c));
[$s, $r, $l] = $leer(['numero_factura' => '7001', 'rut_emisor' => '76.111.111-6', 'razon_social' => 'Nueva Ficticia SpA']);
ok('Verde: todo calza, sin avisos', $l['estado'] === 'correcta' && !$l['campos'] && !$l['generales'], $l);
$n = count(llamadas());
$igual = ['numero_factura' => '7001', 'rut_emisor' => '76.111.111-6', 'razon_social' => 'Nueva Ficticia SpA'];
$r = $guardar($s, $igual);
$f = fila('SELECT * FROM facturas WHERE id = ?', [$r['factura_id'] ?? 0]);
$j = json_decode($f['lectura_ia'] ?? '', true);
ok('Verde: se guarda a la primera, sin confirmar nada', !empty($r['ok']) && (float)$f['confianza'] === 0.95, $r);
ok('Queda anotado lo leído, los montos y el consumo', ($j['estado'] ?? '') === 'correcta' && (float)$j['otros']['neto'] === 148832.0 && $j['otros']['rut_receptor'] === '22.222.222-2' && $j['uso']['entrada'] === 4000 && $j['corregidos'] === [], $j);

[$s, $r, $l] = $leer(['numero_factura' => '7082', 'rut_emisor' => '76.111.111-6', 'total' => '777.110', 'dudas' => [['campo' => 'numero_factura', 'estado' => 'dudoso', 'alternativa' => '7032']]]);
ok('Amarillo: destaca el número y el total, con su motivo', $l['estado'] === 'revisar' && array_keys($l['campos']) === ['numero_factura', 'total', 'neto', 'iva'] && str_contains($l['campos']['numero_factura'], '7032')
    && str_contains($l['campos']['total'], '177.110') && str_contains($l['mensaje'], 'el número de factura y el monto total'), $l);
ok('Amarillo: el total leído no se cambió solo', (float)$r['datos']['total'] === 777110.0 && $r['datos']['numero_factura'] === '7082', $r['datos']);
$c = ['numero_factura' => '7082', 'rut_emisor' => '76.111.111-6', 'total' => '777.110'];
$r = $guardar($s, $c);
ok('Amarillo: no se guarda sin comprobar los dos', ($r['codigo'] ?? '') === 'revisar' && $r['pendientes'] === ['numero_factura', 'total'], $r);
$r = $guardar($s, $c, ['numero_factura' => '7082', 'total' => '177.110']);
ok('Confirmar un valor no sirve para otro distinto', ($r['pendientes'] ?? []) === ['total'], $r);
$n = count(llamadas());
$r = $guardar($s, ['total' => '177.110'] + $c, ['numero_factura' => '7082']);
$f = fila('SELECT * FROM facturas WHERE id = ?', [$r['factura_id'] ?? 0]);
ok('Corregido el total y confirmado el número: se guarda, sin otra lectura', !empty($r['ok']) && (float)$f['total'] === 177110.0 && json_decode($f['lectura_ia'], true)['corregidos'] === ['total'] && count(llamadas()) === $n, [$r, $f]);

[$s, $r, $l] = $leer(['numero_factura' => '7003', 'rut_emisor' => '76.111.111-0', 'total' => null, 'dudas' => [['campo' => 'total', 'estado' => 'ilegible']]]);
ok('Se distingue «no se alcanza a leer» de un RUT que no existe', $l['campos']['total'] === 'No se alcanza a leer.' && str_contains($l['campos']['rut_emisor'], 'no es válido') && $r['datos']['total'] === null, $l);
$vend->api('descartar', $s);
[$s, $r, $l] = $leer(['total' => '177.110', 'dudas' => [['campo' => 'total', 'estado' => 'ilegible']]]);
ok('Un valor en un campo que la IA declaró ilegible se descarta', $r['datos']['total'] === null, $r['datos']);
$vend->api('descartar', $s);

[$s, $r, $l] = $leer(['total' => null, 'neto' => null, 'iva' => null, 'dudas' => [['campo' => 'total', 'estado' => 'ilegible']], 'problemas' => [['tipo' => 'cortada', 'pagina' => 2, 'zona' => 'abajo']], 'legibilidad' => 'parcial'], imagenes([$F1, $F2, $F3]));
ok('Rojo: dice qué página, qué parte y qué hacer', $l['estado'] === 'ilegible' && $l['pagina'] === 2 && str_contains($l['mensaje'], 'La parte de abajo de la foto 2 está cortada y no se alcanza a ver el monto total. Vuelve a fotografiar'), $l);
$r = $guardar($s, [], [], []);
ok('Rojo: no se puede guardar como si se hubiera leído bien', $r['http'] === 400 && empty($r['ok']), $r);
$r = $guardar($s, [], [], ['a_mano' => '1']);
ok('Rojo, a mano: pide comprobar cada dato principal que no se escribió', ($r['codigo'] ?? '') === 'revisar' && in_array('proveedor', $r['pendientes'], true) && in_array('fecha', $r['pendientes'], true), $r);
$c = campos(['numero_factura' => '7004']);
$r = $guardar($s, $c, array_intersect_key($c, array_flip(['proveedor', 'rut_emisor', 'numero_factura', 'fecha', 'total'])), ['a_mano' => '1']);
$f = fila('SELECT * FROM facturas WHERE id = ?', [$r['factura_id'] ?? 0]);
ok('Completada a mano: queda marcada «Revisar» en el listado', !empty($r['ok']) && (float)$f['confianza'] < 0.7 && str_contains((string)valor("SELECT descripcion FROM auditoria WHERE accion='crear_factura_ia' ORDER BY id DESC LIMIT 1"), 'completados a mano'), $r);
$adm->pedir("/factura.php?id={$f['id']}", ['_token' => $adm->token, 'accion' => 'editar', 'proveedor' => $f['proveedor'], 'razon_social' => '', 'rut_emisor' => $f['rut_emisor'], 'numero_factura' => '7004', 'fecha' => $f['fecha'], 'total' => '177.110', 'notas' => '']);
ok('Cuando el administrador la revisa y guarda, deja de estar pendiente', (float)valor('SELECT confianza FROM facturas WHERE id = ?', [$f['id']]) >= 0.7);

foreach (['guia_despacho' => 'guía de despacho', 'nota_credito' => 'nota de crédito', 'comprobante_pago' => 'comprobante de pago'] as $tipo => $nombre) {
    [$s, $r, $l] = $leer(['tipo_documento' => $tipo]);
    ok("No es factura: $nombre", $l['estado'] === 'no_factura' && str_contains($l['mensaje'], $nombre) && $guardar($s, [])['http'] === 400, $l);
    $vend->api('descartar', $s);
}
$pag = fn(int $p, ?string $rut, ?string $folio) => ['pagina' => $p, 'rut_emisor' => $rut, 'folio' => $folio];
[$s, $r, $l] = $leer(['paginas' => [$pag(1, '11.111.111-1', '123'), $pag(2, '76.111.111-6', '88')]], imagenes([$F1, $F2]));
ok('Páginas de dos empresas: se detiene e indica cuál', $l['estado'] === 'ilegible' && $l['motivo'] === 'varias' && $l['pagina'] === 2, $l);
$vend->api('descartar', $s);
[$s, $r, $l] = $leer(['paginas' => [$pag(1, '11.111.111-1', '0123'), $pag(2, null, null), $pag(3, '11.111.111-1', '123')]], imagenes([$F1, $F2, $F3]));
ok('Tres páginas de la misma factura: una sola lectura normal', !in_array($l['estado'], ['ilegible', 'no_factura'], true), $l);
$vend->api('descartar', $s);
modo(['datos' => ['numero_factura' => '0000500', 'rut_emisor' => '11111111-1']]);
$r = $vend->api('analizar', $s = solicitud(), imagenes([$F1]));
ok('Duplicada aunque el número y el RUT vengan escritos de otra forma', !empty($r['duplicada']), $r);
$vend->api('descartar', $s);
modo(['datos' => ['proveedor' => ['raro'], 'total' => ['x' => 1], 'dudas' => 'nada', 'problemas' => [['tipo' => '<script>']], 'tipo_documento' => 'factura', 'numero_factura' => null, 'fecha' => '99-99-9999']]);
$r = $vend->api('analizar', $s = solicitud(), imagenes([$F1]));
ok('Una respuesta deforme de la IA no rompe nada ni pasa por buena', !empty($r['ok']) && $r['lectura']['estado'] === 'ilegible', $r);
$vend->api('descartar', $s);
modo();

echo "\n== Las cuentas, sin IA ==\n";
require_once "$web/lib/factura_validacion.php";
$base = ['tipo_documento' => 'factura', 'proveedor' => 'Ejemplo', 'razon_social' => 'Ejemplo SpA', 'rut_emisor' => '76.111.111-6', 'numero_factura' => '55', 'fecha' => '10-03-2026',
         'neto' => '100.057', 'iva' => '19.011', 'total' => '119.068', 'legibilidad' => 'completa'];
$ver = function (array $c, array $ctx = [], array $doc = []) use ($base): array {
    $l = factura_ordenar_lectura($c + $base);
    return factura_clasificar($l, factura_comprobar($l, $ctx + ['hoy' => '2026-03-20']), $doc + ['origen' => 'imagen', 'paginas' => 1], $ctx) + ['leido' => $l['campos']];
};
$verde = fn(string $que, array $c, array $ctx = []) => ok("Pasa: $que", ($r = $ver($c, $ctx))['estado'] === 'correcta', $r);
$duda = function (string $que, array $c, string $campo, array $ctx = []) use ($ver) { $r = $ver($c, $ctx); ok("Avisa: $que", $r['estado'] === 'revisar' && isset($r['campos'][$campo]), $r); };
$verde('factura afecta normal', []);
$verde('coma como separador de miles', ['neto' => '42,117', 'iva' => '8,002', 'total' => '50,119']);
$verde('fecha ISO, RUT sin puntos y folio con ceros', ['fecha' => '2026-03-03', 'rut_emisor' => '76111111-6', 'numero_factura' => '0002364738']);
$verde('exenta', ['tipo_documento' => 'factura_exenta', 'neto' => null, 'iva' => null, 'exento' => '45.000', 'total' => '45.000']);
$verde('parte afecta y parte exenta', ['neto' => '10.000', 'iva' => '1.900', 'exento' => '5.000', 'total' => '16.900']);
$verde('impuesto a las bebidas', ['neto' => '100.000', 'iva' => '19.000', 'impuestos_adicionales' => [['nombre' => 'IABA 18%', 'monto' => '18.000'], ['nombre' => 'ILA 10%', 'monto' => '1.000']], 'total' => '138.000']);
$verde('retención con signo menos', ['neto' => '100.000', 'iva' => '19.000', 'impuestos_adicionales' => [['nombre' => 'Retención', 'monto' => '-5.000']], 'total' => '114.000']);
$verde('neto con el descuento ya hecho', ['neto' => '100.057', 'descuento' => '20.000']);
$verde('descuento sin restar del neto', ['neto' => '120.057', 'descuento' => '20.000']);
$verde('total redondeado al pagar en efectivo', ['total' => '119.070']);
$verde('sin neto a la vista, pero con el total en palabras', ['neto' => null, 'iva' => null, 'total_en_palabras' => 'CIENTO DIECINUEVE MIL SESENTA Y OCHO PESOS']);
$verde('una duda de la IA que las dos cuentas resuelven', ['dudas' => [['campo' => 'total', 'estado' => 'dudoso']], 'total_en_palabras' => 'ciento diecinueve mil sesenta y ocho']);
$duda('una duda de la IA con una sola cuenta a favor', ['dudas' => [['campo' => 'total', 'estado' => 'dudoso']]], 'total');
$duda('total que no calza', ['total' => '149.068'], 'total');
$duda('neto puesto como total', ['total' => '100.057'], 'total');
$duda('total sin nada con qué comprobarlo', ['neto' => null, 'iva' => null], 'total');
$duda('punto mal ubicado', ['neto' => null, 'iva' => null, 'total' => '1.190.68'], 'total');
$duda('dígito verificador malo', ['rut_emisor' => '76.111.111-5'], 'rut_emisor');
$duda('el RUT del negocio puesto como emisor', ['rut_emisor' => '22.222.222-2'], 'rut_emisor', ['rut_negocio' => '22222222-2']);
$duda('mismo proveedor con otro RUT', [], 'rut_emisor', ['otro_rut' => '12.345.678-5']);
$duda('oficina del SII como empresa', ['razon_social' => 'S.I.I. - SANTIAGO ORIENTE'], 'razon_social');
$duda('orden de compra como folio', ['orden_compra' => '55'], 'numero_factura');
$duda('folio con letras', ['numero_factura' => 'A-55'], 'numero_factura');
$duda('fecha futura', ['fecha' => '10-05-2026'], 'fecha');
$duda('año equivocado', ['fecha' => '10-03-2023'], 'fecha');
$duda('vencimiento antes de la emisión', ['fecha_vencimiento' => '01-03-2026'], 'fecha');
$duda('fecha tomada del vencimiento', ['rotulo_fecha' => 'Fecha Vcto.'], 'fecha');
$duda('dólares', ['moneda' => 'USD'], 'total');
$r = $ver(['rut_receptor' => '12.345.678-5'], ['rut_negocio' => '22222222-2']);
ok('Avisa: factura a nombre de otro', $r['estado'] === 'revisar' && $r['generales'] && !$r['campos'], $r);
ok('Nunca cambia un valor, aunque no calce', $ver(['total' => '149.068'])['leido']['total'] === 149068.0);
foreach (['borrosa', 'reflejo', 'sombra', 'texto_pequeno', 'lejos', 'deteriorada', 'falta_pagina'] as $tipo) {
    $r = $ver(['total' => null, 'dudas' => [['campo' => 'total', 'estado' => 'ilegible']], 'problemas' => [['tipo' => $tipo, 'pagina' => 1]]]);
    ok("Rojo por «{$tipo}»: {$r['mensaje']}", $r['estado'] === 'ilegible' && $r['motivo'] === $tipo);
}
ok('Un defecto que no impide leer los datos no molesta', $ver(['problemas' => [['tipo' => 'sombra', 'pagina' => 1]]])['estado'] === 'correcta');
ok('Dos facturas en la misma foto', $ver(['problemas' => [['tipo' => 'varias_facturas', 'pagina' => 1]]])['motivo'] === 'varias');
ok('Rut: acepta K y rechaza basura', rut_valido('10.000.013-k') && !rut_valido('') && !rut_valido('abc') && !rut_valido('1-9'));

echo "\n== Comparar la lectura anterior con la nueva (simulado) ==\n";
$muestra = "$tmp/_privado/muestra-facturas";
mkdir("$muestra/dos-paginas", 0755, true);
copy($PDF, "$muestra/una.pdf"); copy($F1, "$muestra/dos-paginas/1.jpg"); copy($F2, "$muestra/dos-paginas/2.jpg"); copy($F3, "$muestra/guia.jpg");
$correr = function (string $opciones, string $entrada = '') use ($tmp): string {
    $p = proc_open('"' . PHP_BINARY . "\" scripts/comparar_lectura.php $opciones", [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $t, $tmp);
    fwrite($t[0], $entrada); fclose($t[0]);
    $r = stream_get_contents($t[1]); fclose($t[1]); proc_close($p);
    return $r;
};
$n = count(llamadas());
$t = $correr('');
ok('Sin --ejecutar solo calcula el costo', str_contains($t, '3 facturas, 4 páginas') && str_contains($t, 'Costo estimado') && count(llamadas()) === $n, $t);
$correr('--preparar');
$a = date('d-m-Y', time() - 86400);
file_put_contents("$muestra/referencia.csv", "archivo;tipo;rut_emisor;numero_factura;fecha;total;razon_social;rut_receptor;fecha_vencimiento;neto;exento;iva;impuestos_adicionales;descuento\n"
    . "una.pdf;factura;11.111.111-1;123;$a;177.110;Comercial Ejemplo Ficticio S.A.;22.222.222-2;;148.832;;28.278;;\ndos-paginas;factura;11.111.111-1;123;$a;177.110;;22.222.222-2;;148.832;;28.278;;\nguia.jpg;guia_despacho;;;;;;;;;;;;\n");
ok('Sin escribir SI no gasta', str_contains($correr('--ejecutar', "no\n"), 'Cancelado') && count(llamadas()) === $n);
modo(['datos' => ['total' => '777.110']]);
$t = $correr('--ejecutar', "SI\n");
ok('La anterior se mide con Haiku 4.5 y la nueva con Haiku 5.5', array_count_values(array_column(array_slice(llamadas(), $n), 'modelo')) == ['claude-haiku-4-5-20251001' => 3, 'claude-haiku-5-5' => 3], $t);
ok('Lee cada documento una vez con cada versión', count(llamadas()) === $n + 6, [count(llamadas()) - $n, $t]);
ok('El mismo error pasa inadvertido antes y se detecta ahora', str_contains($t, '| **Errores inadvertidos (sin aviso)** | 2 | 0 |') && str_contains($t, '| Errores detectados (con aviso) | 0 | 2 |'), $t);
$correr('--ejecutar', "SI\n"); $correr('--informe');
ok('Repetirlo no vuelve a pagar', count(llamadas()) === $n + 6);
modo();

echo "\n== Otros ==\n";
$pdo->exec('UPDATE configuracion SET ia_activada = 0');
$r = $vend->api('analizar', solicitud(), imagenes([$F1]));
ok('Con la IA desactivada: lo explica y no llama', $r['http'] === 400 && str_contains($r['error'], 'desactivada'), $r);
$pdo->exec('UPDATE configuracion SET ia_activada = 1');
$h = $vend->pedir('/panel_facturas.php')[1];
ok('La columna se llama Documento', str_contains($h, '>Documento</th>') && !str_contains($h, '>PDF</th>'));
ok('Las facturas antiguas siguen, con y sin documento', str_contains($h, 'Antigua Con Documento') && str_contains($h, 'Antigua Sin Documento'));
$id = valor("SELECT id FROM facturas WHERE proveedor = 'Antigua Con Documento'");
ok('El documento antiguo se abre', str_starts_with($vend->pedir("/ver_pdf.php?id=$id")[1], '%PDF-1.4'));
ok('La ficha de una factura abre bien', $vend->pedir("/factura.php?id=$id")[0] === 200 && $adm->pedir("/factura.php?id=$id")[0] === 200);
ok('Ningún PDF suelto en todo el recorrido', $sueltos() === [], $sueltos());
$log = @file_get_contents("$tmp/logs/app.log") ?: '';
ok('Sin errores de PHP inesperados', !preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', $log), substr($log, -600));

echo "\n" . ($total - $fallas) . "/$total correctas\n";
if (in_array('--servir', $argv, true)) {
    echo "\nAbierta en http://127.0.0.1:" . PUERTOS[0] . "/  (cuentas en este archivo). Para cerrar, crear: $tmp/parar\n";
    while (!is_file("$tmp/parar")) sleep(1);
}
exit($fallas ? 1 : 0);
