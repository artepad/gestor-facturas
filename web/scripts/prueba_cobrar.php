<?php
/**
 * Prueba de la ventana Cobrar y de los cobros con la máquina (ver web/CLAUDE.md, "Ventana Cobrar").
 * No toca datos reales ni se conecta a Mercado Pago: arma en la carpeta temporal una copia de
 * Minimark con su propia base (mm_prueba_cobrar) y un Mercado Pago simulado, y al terminar borra todo.
 *
 *   php scripts/prueba_cobrar.php            cobros, recuperación, duplicados y fallas, del lado del servidor
 *   php scripts/prueba_cobrar.php --servir   además deja la copia abierta para mirarla en el navegador
 *                                            (hasta crear el archivo "parar")
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
const BD_PRUEBA = 'mm_prueba_cobrar';
const PUERTOS = [8781, 8782, 8783];   // Minimark (dos, para envíos simultáneos) y el Mercado Pago simulado
date_default_timezone_set('America/Santiago');
$web = dirname(__DIR__);
$tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/minimark_prueba_cobrar';

function borrar(string $ruta): void
{
    if (!file_exists($ruta)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ruta, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($ruta);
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
foreach (['index.php', 'migrar.php', 'sw.js', 'manifest.webmanifest'] as $a) copy("$web/$a", "$tmp/$a");
foreach (['documentos/facturas', 'logs', 'sesiones', 'mp'] as $c) mkdir("$tmp/$c", 0755, true);
// En la copia, toda llamada a Mercado Pago va al servidor simulado.
foreach (['mercadopago_point.php', 'mercadopago.php'] as $a) {
    $php = str_replace('https://api.mercadopago.com', 'http://127.0.0.1:' . PUERTOS[2], file_get_contents("$tmp/lib/$a"));
    if (str_contains($php, "'https://api.mercadopago")) exit("La copia todavía apunta a Mercado Pago real. Se detiene.\n");
    file_put_contents("$tmp/lib/$a", $php);
}
file_put_contents("$tmp/config.php", '<?php return ' . var_export([
    'db' => ['nombre' => BD_PRUEBA] + $db, 'setup_key' => 'prueba', 'clave_cifrado' => base64_encode(random_bytes(32)), 'carpeta_pdf' => "$tmp/documentos/facturas",
], true) . ';');
// "falla" (JSON {accion, modo, veces}) corta una acción del POS: 500 = falla antes de atenderla,
// rechazo = 400, perdida = la atiende pero la respuesta no llega.
file_put_contents("$tmp/router.php", <<<'R'
<?php
$r = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); $f = __DIR__ . $r;
if (is_file($f) && (str_contains($r, "/assets/") || in_array($r, ["/sw.js", "/manifest.webmanifest"], true))) return false;
ini_set("session.save_path", __DIR__ . "/sesiones");
if ($r === "/pos_api.php" && is_file(__DIR__ . "/falla")) {
    $x = json_decode(file_get_contents(__DIR__ . "/falla"), true);
    if ($x && $x["accion"] === ($_GET["accion"] ?? "") && $x["veces"] > 0) {
        $x["veces"]--; $x["veces"] ? file_put_contents(__DIR__ . "/falla", json_encode($x)) : unlink(__DIR__ . "/falla");
        header("Content-Type: application/json");
        if ($x["modo"] === "500") { http_response_code(500); exit('{"error":"Error interno de prueba."}'); }
        if ($x["modo"] === "rechazo") { http_response_code(400); exit('{"error":"Rechazo de prueba."}'); }
        ob_start(function () { http_response_code(502); return "sin respuesta"; });
    }
}
if ($r === "/pos_api.php") file_put_contents(__DIR__ . "/logs/acciones.log", ($_GET["accion"] ?? "") . "\n", FILE_APPEND);
require $r === "/migrar.php" ? __DIR__ . "/migrar.php" : __DIR__ . "/index.php";
R);
// Mercado Pago simulado. Una orden por clave de idempotencia, como el real. "modo" decide qué hace:
// aprobada, rechazada, cancelada, expirada, espera, qr, 400, 500 (no la crea), perdida (la crea y no responde).
file_put_contents("$tmp/mp.php", <<<'R'
<?php
$d = __DIR__ . "/mp"; $modo = trim(@file_get_contents("$d/modo") ?: "aprobada"); $u = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
header("Content-Type: application/json"); $cuerpo = json_decode(file_get_contents("php://input"), true) ?: [];
$sale = function ($c, $x) { http_response_code($c); exit(json_encode($x)); };
$ver = function ($o) { return ["id" => $o["id"], "status" => $o["status"], "status_detail" => $o["status"], "taxes" => [["payer_condition" => $o["iva"]]],
    "transactions" => ["payments" => [["id" => "PAY" . $o["id"], "amount" => (string)$o["monto"], "payment_method" => $o["medio"] ? ["type" => $o["medio"], "id" => "x"] : null]]]]; };
if ($u === "/v1/payments/search") { $r = json_decode(@file_get_contents("$d/transferencias") ?: "[]", true); if ($modo === "500") $sale(500, []); $sale(200, ["results" => $r]); }
if ($u === "/v1/orders" && $_SERVER["REQUEST_METHOD"] === "POST") {
    file_put_contents("$d/pedidos.log", json_encode($cuerpo) . "\n", FILE_APPEND);
    if ($modo === "500") $sale(500, ["message" => "caido"]); if ($modo === "400") $sale(400, ["message" => "terminal no disponible"]);
    $f = "$d/" . md5($_SERVER["HTTP_X_IDEMPOTENCY_KEY"]) . ".orden";
    if (!is_file($f)) { $p = $cuerpo["transactions"]["payments"][0];
        file_put_contents($f, json_encode(["id" => "ORD" . substr(md5($f), 0, 10), "status" => "created", "monto" => $p["amount"], "vistas" => 0, "iva" => $cuerpo["taxes"][0]["payer_condition"] ?? null,
            "efectivo" => ($cuerpo["config"]["payment_method"]["default_type"] ?? "") === "cash", "medio" => null, "ref" => $cuerpo["external_reference"]])); }
    if ($modo === "perdida") { file_put_contents("$d/modo", "aprobada"); $sale(502, ["message" => "sin respuesta"]); }
    $sale(201, $ver(json_decode(file_get_contents($f), true)));
}
foreach (glob("$d/*.orden") as $f) { $o = json_decode(file_get_contents($f), true); if (!str_contains($u, $o["id"])) continue;
    if (str_ends_with($u, "/cancel")) { if ($o["status"] === "processed") $sale(409, ["message" => "La orden ya fue pagada."]); $o["status"] = "canceled"; file_put_contents($f, json_encode($o)); $sale(200, $ver($o)); }
    if (in_array($o["status"], ["created", "at_terminal"], true)) { $o["vistas"]++;
        $fin = ["aprobada" => ["processed", $o["efectivo"] ? "cash" : "debit_card"], "rechazada" => ["failed", null], "cancelada" => ["canceled", null], "expirada" => ["expired", null], "qr" => ["processed", "qr"]][$modo] ?? null;
        if (!$fin || $o["vistas"] < 2) $o["status"] = "at_terminal"; else [$o["status"], $o["medio"]] = $fin; file_put_contents($f, json_encode($o)); }
    $sale(200, $ver($o)); }
$sale(404, ["message" => "no existe"]);
R);

$pdo = new PDO("mysql:host={$db['host']};charset=utf8mb4", $db['usuario'], $db['clave'],
    [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA . '; CREATE DATABASE ' . BD_PRUEBA . ' CHARACTER SET utf8mb4; USE ' . BD_PRUEBA);
$s = $pdo->query(file_get_contents("$web/lib/esquema.sql"));
while ($s->nextRowset());
$s = null;

function fila(string $tabla, array $d): int
{
    global $pdo;
    $pdo->prepare("INSERT INTO $tabla (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
    return (int)$pdo->lastInsertId();
}
function valor(string $sql, array $a = []): mixed { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->fetchColumn(); }
function uuid(): string { return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4)); }

$clave = password_hash('prueba123', PASSWORD_BCRYPT, ['cost' => 4]);
// vendedora: caja normal con máquina · otra: negocio sin Mercado Pago · express: Caja Express · dos: máquinas sin predeterminada
foreach ([[1, 'admin', 'Admin Prueba', 'admin'], [2, 'vendedora', 'Camila Soto', 'vendedor'], [3, 'otra', 'Rosa Díaz', 'vendedor'], [4, 'express', 'Eva Ruiz', 'vendedor'], [5, 'dos', 'Inés Mora', 'vendedor']] as [$id, $c, $nombre, $rol])
    fila('usuarios', ['id' => $id, 'email' => "$c@prueba.test", 'password_hash' => $clave, 'nombre' => $nombre, 'rol' => $rol]);
foreach ([[1, 'uno', 'Local Uno', '#3498db'], [2, 'dos', 'Local Dos', '#e67e22']] as [$id, $slug, $nombre, $color]) fila('negocios', compact('id', 'slug', 'nombre', 'color') + ['activo' => 1]);
$pdo->exec('INSERT INTO usuario_negocio (usuario_id, negocio_id) VALUES (2, 1), (3, 2), (4, 1), (5, 1)');
foreach ([[1, 1, 'Caja 1', 'fisica', 2], [2, 2, 'Caja 1', 'fisica', 3], [3, 1, 'Express', 'express', 4], [4, 1, 'Caja 2', 'fisica', 5]] as [$id, $neg, $caja, $tipo, $u])
    fila('caja_sesiones', ['id' => $id, 'uuid' => uuid(), 'negocio_id' => $neg, 'caja' => $caja, 'tipo' => $tipo, 'usuario_apertura' => $u, 'abierto_en' => date('Y-m-d H:i:s', time() - 3600), 'estado' => 'abierta']);
foreach ([['7801234500017', 'Bebida cola 1,5 L', 1990], ['7801234500024', 'Pan de molde', 2490], ['7801234500031', 'Leche entera 1 L', 1150]] as [$c, $n, $p]) fila('productos', ['codigo' => $c, 'nombre' => $n, 'precio_venta' => $p]);
foreach (['Ana' => 'Pérez', 'Carlos' => 'Muñoz', 'Daniela' => 'Rojas', 'Luis' => 'Contreras', 'Marta' => 'Fuentes'] as $n => $a) foreach ([1, 2] as $neg) fila('clientes', ['negocio_id' => $neg, 'nombre' => $n, 'apellido' => $a]);
fila('fiados', ['cliente_id' => 3, 'fecha' => date('Y-m-d'), 'monto' => 18500, 'descripcion' => 'Compra']);
require_once "$web/lib/cifrado.php";
$cif = cifrar_secreto('TEST-token-ficticio', base64_decode((require "$tmp/config.php")['clave_cifrado']));
fila('negocio_mercadopago', ['negocio_id' => 1, 'activado' => 1, 'access_token_cifrado' => $cif['cifrado'], 'access_token_iv' => $cif['iv'], 'access_token_tag' => $cif['tag'],
    'ventana_minutos' => 15, 'point_activado' => 1, 'point_cash_activado' => 1, 'point_iva_seleccionable' => 1]);
foreach ([['PAX_A910__SMARTPOS1234481207', 'Caja principal'], ['PAX_A910__SMARTPOS1234481395', 'Mesón']] as [$t, $n]) fila('mp_point_terminal', ['negocio_id' => 1, 'terminal_id' => $t, 'nombre_personalizado' => $n, 'operating_mode' => 'PDV', 'habilitada' => 1]);
foreach (['Caja 1', 'Express'] as $c) fila('caja_terminal_predeterminada', ['negocio_id' => 1, 'caja' => $c, 'terminal_id' => 'PAX_A910__SMARTPOS1234481207']);

$procesos = [];
foreach (PUERTOS as $i => $p) $procesos[] = proc_open([PHP_BINARY, '-S', "127.0.0.1:$p", '-t', $tmp, $tmp . ($i === 2 ? '/mp.php' : '/router.php')],
    [['file', 'php://stdin', 'r'], ['file', "$tmp/logs/servidor$p.log", 'w'], ['file', "$tmp/logs/servidor$p.log", 'a']], $t, $tmp);
register_shutdown_function(function () use (&$procesos, &$pdo, $tmp) {
    foreach ($procesos as $p) { proc_terminate($p); proc_close($p); }
    $pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA);
    chdir(sys_get_temp_dir());
    for ($i = 0; $i < 20 && file_exists($tmp); $i++) { borrar($tmp); usleep(200000); clearstatcache(); }
    if (file_exists($tmp)) echo "Quedó sin borrar $tmp\n";
});
foreach (PUERTOS as $p) {
    for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', $p, $en, $em, 0.2)); $i++) usleep(100000);
    if (!$c) exit("No partió el servidor de prueba.\n");
    fclose($c);
}

final class Caja
{
    public $c; public string $token = ''; public array $ids = [];
    public function __construct(string $usuario, public int $sesion = 1, public int $uid = 2, public int $negocio = 1)
    {
        $this->c = curl_init();
        curl_setopt_array($this->c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '']);
        $this->pedir('/login.php', ['email' => "$usuario@prueba.test", 'clave' => 'prueba123']);
        $h = $this->pedir('/pos.php')[1];
        preg_match('/CSRF_TOKEN\s*=\s*"([^"]+)"/', $h, $m); $this->token = $m[1] ?? '';
        if ($this->token === '') $this->token = json_decode($this->pedir('/reportes_api.php?accion=token')[1], true)['token'] ?? '';
    }
    public function pedir(string $ruta, array|string|null $post = null): array
    {
        curl_setopt_array($this->c, [CURLOPT_URL => 'http://127.0.0.1:' . PUERTOS[0] . $ruta, CURLOPT_POST => $post !== null]
            + ($post !== null ? [CURLOPT_POSTFIELDS => is_array($post) ? http_build_query($post) : $post] : [CURLOPT_HTTPGET => true]));
        $r = (string)curl_exec($this->c);
        return [0, $r, curl_getinfo($this->c, CURLINFO_HTTP_CODE)];
    }
    public function api(string $accion, array $d = []): array
    {
        $r = $this->pedir("/pos_api.php?accion=$accion", json_encode($d + ['_token' => $this->token]));
        return ['http' => $r[2]] + (json_decode($r[1], true) ?? ['crudo' => substr($r[1], 0, 200)]);
    }
    public function venta(array $pagos, ?string $uuid = null, int $cant = 1): array
    {
        return ['uuid' => $uuid ?? uuid(), 'pago_con' => null, 'cliente_id' => null, 'pagos' => $pagos, 'negocio_id' => $this->negocio, 'usuario_id' => $this->uid, 'caja_sesion_id' => $this->sesion,
            'creado_en' => gmdate('Y-m-d\TH:i:s.000\Z'), 'items' => [['producto_id' => 1, 'codigo' => '7801234500017', 'nombre' => 'Bebida cola 1,5 L', 'cantidad' => $cant, 'precio_unitario' => 1990, 'total_linea' => 1990 * $cant]]];
    }
    public function enviar(array $venta, array $mas = [], string $medio = 'tarjeta'): array
    {
        $monto = 0; foreach ($venta['pagos'] as $p) if ($p['medio'] === $medio) $monto += $p['monto'];
        return $this->api('punto_enviar_cobro', $mas + ['intento_id' => uuid(), 'terminal_id' => 'PAX_A910__SMARTPOS1234481207', 'monto' => $monto, 'medio_pago' => $medio, 'condicion_tributaria' => 'afecta', 'venta' => $venta]);
    }
    /** Consulta como la caja (sin esperar los 4 segundos de cada una). */
    public function hasta(int $orden, int $veces = 4): string
    {
        global $pdo;
        for ($i = 0; $i < $veces; $i++) { $pdo->exec("UPDATE mp_point_orden SET actualizado_en = NOW() - INTERVAL 10 SECOND WHERE id = $orden"); $e = $this->api('punto_estado', ['orden_id' => $orden])['estado']; }
        return $e;
    }
}
$bien = $mal = 0;
function ok(string $que, $esperado, $real): void
{
    global $bien, $mal;
    if ($esperado === $real) { $bien++; echo "  ok   $que\n"; return; }
    $mal++; echo "  MAL  $que\n       esperado " . json_encode($esperado, JSON_UNESCAPED_UNICODE) . "\n       real     " . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n";
}
$modo = fn(string $m) => file_put_contents("$tmp/mp/modo", $m);
$falla = fn(string $a, string $m, int $v = 1) => file_put_contents("$tmp/falla", json_encode(['accion' => $a, 'modo' => $m, 'veces' => $v]));
$pedidos = fn() => count(@file("$tmp/mp/pedidos.log") ?: []);
$ordenesMp = fn() => count(glob("$tmp/mp/*.orden"));
$ventas = fn(string $u) => (int)valor('SELECT COUNT(*) FROM ventas WHERE uuid = ?', [$u]);
$tj = fn(int $m, ?int $o = null) => ['medio' => 'tarjeta', 'monto' => $m, 'condicion_tributaria' => 'afecta'] + ($o ? ['orden_id' => $o] : []);

$a = new Caja('vendedora');
echo "Tarjeta\n";
$modo('aprobada'); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v);
ok('la máquina recibe el cobro y se responde al instante', [200, 'enviada'], [$r['http'], $r['estado'] ?? $r]);
ok('la venta queda guardada junto al cobro', [$v['uuid'], 1], [valor('SELECT venta_uuid FROM mp_point_orden WHERE id = ?', [$r['orden_id']]), count(json_decode(valor('SELECT venta_datos FROM mp_point_orden WHERE id = ?', [$r['orden_id']]), true)['items'])]);
ok('sin el token dentro', false, str_contains((string)valor('SELECT venta_datos FROM mp_point_orden WHERE id = ?', [$r['orden_id']]), '_token'));
$o = $r['orden_id'];
ok('se aprueba', 'aprobada', $a->hasta($o));
$p = $a->api('punto_pendiente')['pendiente'];
ok('aprobado sin registrar: se recupera con su venta', ['aprobada', $v['uuid'], 'tarjeta', 1990.0], [$p['estado'], $p['venta']['uuid'], $p['medio'], (float)$p['monto']]);
$n = $pedidos(); $r2 = $a->enviar($v);
ok('volver a enviar esa venta no crea otra orden', [true, $o, $n], [$r2['ya_pagado'] ?? null, $r2['orden_id'], $pedidos()]);
$r3 = $a->api('cobrar', $a->venta([['medio' => 'efectivo', 'monto' => 1990]], $v['uuid']));
ok('no se puede cobrar en efectivo lo ya pagado con tarjeta', [409, $o, 0], [$r3['http'], $r3['ya_pagado']['orden_id'] ?? null, $ventas($v['uuid'])]);
$falla('cobrar', '500'); $vp = ['pagos' => [$tj(1990, $o)]] + $v;
ok('falla el registro', [500, false], [$a->api('cobrar', $vp)['http'], $a->api('venta_estado', ['uuid' => $v['uuid']])['registrada']]);
$falla('cobrar', 'perdida');
ok('se registra pero se pierde la respuesta', [502, true], [$a->api('cobrar', $vp)['http'], $a->api('venta_estado', ['uuid' => $v['uuid']])['registrada']]);
$r4 = $a->api('cobrar', $vp + ['diferida' => true]);
ok('el reintento no la duplica', [true, 1, 1], [$r4['duplicada'], $ventas($v['uuid']), (int)valor('SELECT COUNT(*) FROM venta_items i JOIN ventas v ON v.id = i.venta_id WHERE v.uuid = ?', [$v['uuid']])]);
ok('el pago quedó unido y verificado', [(int)$r4['venta']['id'], 1], [(int)valor('SELECT venta_id FROM mp_point_orden WHERE id = ?', [$o]), (int)valor('SELECT verificado_automaticamente FROM venta_pagos WHERE venta_id = ?', [$r4['venta']['id']])]);
ok('ya no hay nada pendiente', null, $a->api('punto_pendiente')['pendiente']);
$r5 = $a->enviar($v);
ok('una venta registrada no se puede volver a enviar', [409, true], [$r5['http'], $r5['uuid_usado'] ?? null]);
$a->api('anular', ['id' => $r4['venta']['id'], 'motivo' => 'Prueba']);
ok('anular la venta no la hace reaparecer como pago pendiente', null, $a->api('punto_pendiente')['pendiente']);

echo "Rechazos, cancelación y vencimiento\n";
foreach (['rechazada', 'cancelada', 'expirada'] as $m) {
    $modo($m); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v);
    ok("$m: termina sin cobrar y la caja queda libre", [$m, null], [$a->hasta($r['orden_id']), $a->api('punto_pendiente')['pendiente']]);
}
$modo('espera'); $r = $a->enviar($v);
ok('otro intento de la misma venta usa otra orden', 'esperando', $a->hasta($r['orden_id'], 1));
$c = $a->enviar($a->venta([$tj(5000 - 1020, null)], null, 2));
ok('con un cobro pendiente no se manda otro', ['conflicto_pendiente', $r['orden_id']], [$c['estado'], $c['orden_id']]);
ok('cancelar', ['cancelada', null], [$a->api('punto_cancelar', ['orden_id' => $r['orden_id']])['estado'], $a->api('punto_pendiente')['pendiente']]);
$modo('aprobada'); $r = $a->enviar($v); $f = glob("$tmp/mp/*.orden"); foreach ($f as $x) { $j = json_decode(file_get_contents($x), true); if ($j['ref'] === $r['intento_id']) file_put_contents($x, json_encode(['status' => 'processed', 'medio' => 'credit_card'] + $j)); }
$c = $a->api('punto_cancelar', ['orden_id' => $r['orden_id']]);
ok('si el cliente pagó justo antes, cancelar falla y el pago vale', [409, 'aprobada'], [$c['http'], $a->hasta($r['orden_id'], 1)]);
$x = $a->api('cobrar', ['pagos' => [$tj(1990, $r['orden_id'])]] + $v); ok('y se registra', true, $x['ok'] ?? $x);

echo "Respuesta perdida\n";
$modo('perdida'); $v = $a->venta([$tj(1990)]); $int = uuid(); $n = $ordenesMp(); $r = $a->enviar($v, ['intento_id' => $int]);
ok('Mercado Pago no respondió: queda incierto, no fallido', ['envio_incierto', 'envio_incierto'], [$r['estado'], $a->api('punto_pendiente')['pendiente']['estado']]);
$c = $a->enviar($a->venta([$tj(3980)], null, 2)); ok('incierto: no se manda otro cobro', 'conflicto_pendiente', $c['estado']);
$c = $a->api('punto_cancelar', ['orden_id' => $r['orden_id']]); ok('sin número de orden no se da por cancelado', 409, $c['http']);
$r2 = $a->enviar($v, ['intento_id' => $int]); ok('repetir el envío sin pedirlo no reenvía', 'envio_incierto', $r2['estado']);
$r2 = $a->enviar($v, ['intento_id' => $int, 'reenviar' => true, 'monto' => 1990, 'terminal_id' => 'PAX_A910__SMARTPOS1234481395']);
ok('comprobar encuentra el mismo cobro: una sola orden', ['esperando', $n + 1, $r['orden_id']], [$r2['estado'], $ordenesMp(), $r2['orden_id']]);
ok('siempre con la máquina original', 'PAX_A910__SMARTPOS1234481207', $r2['terminal_id']);
$a->hasta($r['orden_id']); $a->api('cobrar', ['pagos' => [$tj(1990, $r['orden_id'])]] + $v); ok('y se registra una vez', 1, $ventas($v['uuid']));
$modo('500'); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v); ok('error interno de Mercado Pago: también incierto', 'envio_incierto', $r['estado']);
$int = $r['intento_id']; $x = $a->api('cobrar', $a->venta([['medio' => 'transferencia', 'monto' => 1990]], $v['uuid'])); ok('incierto: esa venta tampoco se cobra con otro medio', [409, 0], [$x['http'], $ventas($v['uuid'])]);
ok('ya no se puede liberar a mano', true, isset($a->api('punto_descartar', ['orden_id' => $r['orden_id']])['error']));
$r = $a->enviar($v, ['intento_id' => $int, 'reenviar' => true]); ok('consultar con Mercado Pago caído: sigue bloqueado', 'envio_incierto', $r['estado']);
$pdo->exec("UPDATE mp_point_orden SET creado_en = NOW() - INTERVAL 23 HOUR WHERE id = {$r['orden_id']}"); $modo('rechazada'); $n = $pedidos();
$x = $a->enviar($v, ['intento_id' => $int, 'reenviar' => true]); ok('pasadas 23 horas no se repite el envío', ['envio_incierto', $n], [$x['estado'], $pedidos()]);
$pdo->exec("UPDATE mp_point_orden SET creado_en = NOW() WHERE id = {$r['orden_id']}");
$r = $a->enviar($v, ['intento_id' => $int, 'reenviar' => true]); ok('consultar: rechazado, se libera la caja', ['rechazada', null], [$a->hasta($r['orden_id']), $a->api('punto_pendiente')['pendiente']]);
$modo('perdida'); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v); foreach (glob("$tmp/mp/*.orden") as $f) { $j = json_decode(file_get_contents($f), true); if ($j['ref'] === $r['intento_id']) file_put_contents($f, json_encode(['status' => 'processed', 'medio' => 'debit_card'] + $j)); }
$n = $ordenesMp(); $r = $a->enviar($v, ['intento_id' => $r['intento_id'], 'reenviar' => true]); ok('consultar: ya estaba aprobado, se recupera sin otra orden', ['aprobada', $v['uuid'], $n], [$r['estado'], $r['venta']['uuid'], $ordenesMp()]);
$a->api('cobrar', ['pagos' => [$tj(1990, $r['orden_id'])]] + $v); ok('y se registra una vez', 1, $ventas($v['uuid']));
$modo('400'); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v); ok('un rechazo claro sí es definitivo', ['error_conexion', null], [$r['estado'], $a->api('punto_pendiente')['pendiente']]);
$modo('aprobada'); $id = fila('mp_point_orden', ['negocio_id' => 1, 'caja_sesion_id' => 1, 'terminal_id' => 'PAX_A910__SMARTPOS1234481207', 'external_reference' => uuid(), 'idempotency_key' => 'x', 'monto' => 1990, 'estado' => 'creando', 'creado_en' => date('Y-m-d H:i:s', time() - 120)]);
ok('un envío cortado a medio camino pasa a incierto', 'envio_incierto', $a->api('punto_pendiente')['pendiente']['estado']); $pdo->exec("UPDATE mp_point_orden SET estado = 'cancelada' WHERE id = $id");

echo "Dos cajas o pestañas a la vez\n";
$modo('espera'); $b = new Caja('vendedora'); $n = $ordenesMp(); $mh = curl_multi_init(); $hs = [];
foreach ([0, 1] as $k) { $q = $k ? $b : $a; $h = curl_init();
    // La sesión se copia a mano: cada envío va por su propia conexión.
    $galleta = implode('; ', array_map(fn($l) => implode('=', array_slice(explode("\t", $l), 5, 2)), curl_getinfo($q->c, CURLINFO_COOKIELIST)));
    curl_setopt_array($h, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $galleta, CURLOPT_URL => 'http://127.0.0.1:' . PUERTOS[$k] . '/pos_api.php?accion=punto_enviar_cobro', CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['_token' => $q->token, 'intento_id' => uuid(), 'terminal_id' => 'PAX_A910__SMARTPOS1234481207', 'monto' => 1990, 'venta' => $v])]);
    curl_multi_add_handle($mh, $h); $hs[] = $h; }
do { curl_multi_exec($mh, $viva); curl_multi_select($mh, 0.1); } while ($viva);
$rs = array_map(fn($h) => json_decode(curl_multi_getcontent($h), true), $hs); $es = array_column($rs, 'estado'); sort($es);
ok('la misma venta enviada dos veces a la vez: un solo cobro', [['conflicto_pendiente', 'enviada'], $n + 1], [$es, $ordenesMp()]);
$o = $rs[0]['orden_id'];
$modo('aprobada'); $n = $ordenesMp(); $pdo->exec('UPDATE mp_point_orden SET actualizado_en = NOW() - INTERVAL 10 SECOND'); $r = $a->enviar($v);
ok('si se aprueba justo mientras llega otro envío, no se crea otro cobro', [true, $o, $n], [$r['ya_pagado'] ?? $r['estado'], $r['orden_id'], $ordenesMp()]);
$a->hasta($o); $a->api('cobrar', ['pagos' => [$tj(1990, $o)]] + $v); ok('una sola venta', 1, $ventas($v['uuid']));

echo "Mixto\n";
$v = $a->venta([['medio' => 'efectivo', 'monto' => 990], $tj(1000)]); $r = $a->enviar($v); $a->hasta($r['orden_id']);
ok('a la máquina va solo la parte de tarjeta', '1000', (string)(int)json_decode(array_slice(file("$tmp/mp/pedidos.log"), -1)[0], true)['transactions']['payments'][0]['amount']);
$p = $a->api('punto_pendiente')['pendiente']; ok('se recupera con el reparto original', [990, 1000], array_map('intval', array_column($p['venta']['pagos'], 'monto')));
$vm = $v; $vm['pagos'][1]['orden_id'] = $r['orden_id']; $vm['pago_con'] = 990; $x = $a->api('cobrar', $vm); ok('se registra con el pago verificado', [true, 1], [$x['ok'] ?? $x, (int)valor("SELECT verificado_automaticamente FROM venta_pagos WHERE venta_id = ? AND medio = 'tarjeta'", [$x['venta']['id'] ?? 0])]);
$x = $a->enviar($v, ['monto' => 1500]); $v2 = $a->venta([['medio' => 'efectivo', 'monto' => 990], $tj(1000)]); $x = $a->enviar($v2, ['monto' => 1500]); ok('un monto que no calza con la venta no se envía', 400, $x['http']);

echo "Otro medio en la máquina\n";
$modo('qr'); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v); ok('pagó con QR: no se registra sola', ['revisar_medio', 0], [$a->hasta($r['orden_id']), $ventas($v['uuid'])]);
$c = $a->enviar($a->venta([$tj(3980)], null, 2)); ok('la caja sigue sin poder enviar otro', 'conflicto_pendiente', $c['estado']);
$modo('aprobada'); $x = $a->api('cobrar', $a->venta([['medio' => 'transferencia', 'monto' => 1990]], $v['uuid']));
ok('al registrar esa venta con su medio real, la caja queda libre', [true, null, (int)$x['venta']['id'], 0], [$x['ok'], $a->api('punto_pendiente')['pendiente'], (int)valor('SELECT venta_id FROM mp_point_orden WHERE id = ?', [$r['orden_id']]), (int)valor("SELECT COUNT(*) FROM auditoria WHERE accion = 'posible_cobro_repetido'")]);

echo "Efectivo registrado en la máquina\n";
$v = $a->venta([['medio' => 'efectivo', 'monto' => 1990, 'condicion_tributaria' => 'afecta']]); $r = $a->enviar($v, [], 'efectivo'); ok('se confirma', 'aprobada', $a->hasta($r['orden_id']));
$n = $pedidos(); $r2 = $a->enviar($v, [], 'efectivo'); ok('la misma venta reutiliza ese registro (una sola boleta)', [true, $r['orden_id'], $n], [$r2['ya_pagado'] ?? null, $r2['orden_id'], $pedidos()]);
$v['pagos'][0]['orden_id'] = $r['orden_id']; $x = $a->api('cobrar', $v); ok('se registra', 1, $ventas($v['uuid']));
$modo('rechazada'); $v = $a->venta([['medio' => 'efectivo', 'monto' => 1990]]); $r = $a->enviar($v, [], 'efectivo'); $a->hasta($r['orden_id']); $v['pagos'][0]['orden_id'] = $r['orden_id']; $x = $a->api('cobrar', $v);
ok('si la máquina no confirma, la venta en efectivo se registra igual', [true, 0], [$x['ok'], (int)valor('SELECT verificado_automaticamente FROM venta_pagos WHERE venta_id = ?', [$x['venta']['id']])]);

echo "Pago aprobado y venta cobrada de otra forma\n";
$modo('aprobada'); $v = $a->venta([$tj(1990)]); $r = $a->enviar($v); $a->hasta($r['orden_id']);
$x = $a->api('cobrar', $a->venta([['medio' => 'efectivo', 'monto' => 1990]], $v['uuid']) + ['diferida' => true]); // guardada sin conexión: ya se cobró
ok('queda registrada y avisada en Auditoría', [true, null, 1], [$x['ok'], $a->api('punto_pendiente')['pendiente'], (int)valor("SELECT COUNT(*) FROM auditoria WHERE accion = 'posible_cobro_repetido'")]);

echo "Otros negocios y cajas\n";
$s = new Caja('otra', 2, 3, 2); $n = $pedidos(); $v = $s->venta([['medio' => 'tarjeta', 'monto' => 1990]]);
$x = $s->enviar($v); ok('sin Mercado Pago no se envía nada', [true, $n], [($x['estado'] ?? '') === 'error_conexion' || isset($x['error']), $pedidos()]);
foreach (['efectivo', 'tarjeta', 'transferencia'] as $m) { $v = $s->venta([['medio' => $m, 'monto' => 1990]]); ok("sin Mercado Pago, $m se registra", true, $s->api('cobrar', $v)['ok'] ?? false); }
$v = $s->venta([['medio' => 'credito', 'monto' => 1990]]); $v['cliente_id'] = 2; ok('fiado', [true, 1990.0], [$s->api('cobrar', $v)['ok'] ?? false, (float)valor('SELECT SUM(monto) FROM fiados WHERE cliente_id = 2')]);
$x = $s->api('punto_cancelar', ['orden_id' => $o]); ok('no se puede tocar la orden de otro negocio', 404, $x['http']);
$x = $s->api('punto_estado', ['orden_id' => $o]); ok('ni verla', 404, $x['http']);
$e = new Caja('express', 3, 4); $v = $e->venta([$tj(1990)]); $r = $e->enviar($v); $e->hasta($r['orden_id']); ok('Caja Express cobra con tarjeta', true, $e->api('cobrar', ['pagos' => [$tj(1990, $r['orden_id'])]] + $v)['ok'] ?? false);
$x = $e->api('cobrar', $e->venta([['medio' => 'efectivo', 'monto' => 1990]])); ok('Caja Express sigue sin efectivo', false, $x['ok'] ?? false);

echo "Pago aprobado con la caja cerrada\n";
$d = new Caja('dos', 4, 5); $ad = new Caja('admin');
$rev = fn(string $u) => $pdo->query("SELECT * FROM ventas_revision WHERE uuid = '$u'")->fetchAll();
$modo('aprobada'); $v1 = $d->venta([$tj(1990)]); $r1 = $d->enviar($v1); $d->hasta($r1['orden_id']);
$pdo->exec("UPDATE mp_point_orden SET caja_sesion_id = NULL WHERE id = {$r1['orden_id']}"); // para poder tener dos pagos huérfanos en la misma caja
$modo('espera'); $v2 = $d->venta([['medio' => 'efectivo', 'monto' => 990], $tj(1000)]); $v2['pago_con'] = 990; $r2 = $d->enviar($v2); $d->hasta($r2['orden_id'], 1);
$pdo->exec("UPDATE mp_point_orden SET caja_sesion_id = 4 WHERE id = {$r1['orden_id']}");
$ad->pedir('/home_datos.php'); ok('con la caja abierta no se deriva nada', [], $rev($v1['uuid']));
$d->pedir('/caja.php', ['accion' => 'cerrar', 'efectivo_contado' => '0', '_token' => $d->token]);
ok('la caja se cierra igual', 'cerrada', valor('SELECT estado FROM caja_sesiones WHERE id = 4'));
$f = $rev($v1['uuid'])[0] ?? []; ok('el pago aprobado pasa a Ventas por revisar', ['pendiente', 'bloqueada', $r1['orden_id'], 0], [$f['estado'] ?? null, $f['tipo'] ?? null, json_decode($f['payload'] ?? '{}', true)['pagos'][0]['orden_id'] ?? null, $ventas($v1['uuid'])]);
ok('el que sigue en la máquina, todavía no', [], $rev($v2['uuid']));
$modo('aprobada'); foreach ([1, 2, 3] as $k) { sleep(1); $h = json_decode($ad->pedir('/home_datos.php')[1], true); }
ok('se aprobó después del cierre: el Inicio lo encuentra solo', 'pendiente', $rev($v2['uuid'])[0]['estado'] ?? null);
ok('aparece en Requiere atención', true, str_contains(json_encode($h, JSON_UNESCAPED_UNICODE), '2 ventas por regularizar'));
ok('y en Auditoría', true, str_contains($ad->pedir('/configuracion_auditoria.php?tab=pendientes')[1], 'la caja se cerró sin registrar la venta'));
ok('una sola vez cada uno', [1, 1, 2], [count($rev($v1['uuid'])), count($rev($v2['uuid'])), (int)valor("SELECT COUNT(*) FROM auditoria WHERE accion = 'venta_pendiente_revision' AND referencia_tipo = 'mp_point_orden'")]);
$corte = fn() => $pdo->query('SELECT c.*, s.efectivo_contado, s.diferencia AS dif FROM caja_sesiones s JOIN cortes c ON c.id = s.corte_id WHERE s.id = 4')->fetch();
$pdo->exec('INSERT INTO producto_stock (producto_id, negocio_id, stock) VALUES (1, 1, 100) ON DUPLICATE KEY UPDATE stock = 100'); $pdo->exec('UPDATE negocios SET control_stock = 1 WHERE id = 1');
$antes = $corte(); $n = $pedidos(); $o0 = $ordenesMp(); $mv = (int)valor('SELECT COUNT(*) FROM inventario_movimientos');
foreach ([$v1, $v2] as $v) foreach ([1, 2] as $k) $ad->pedir('/configuracion_auditoria.php?tab=pendientes', ['accion' => 'regularizar', 'id' => $rev($v['uuid'])[0]['id'], 'conciliacion' => 'en_caja', 'nota' => '', '_token' => $ad->token]);
ok('regularizar dos veces: una venta por pago, unida a su cobro', [1, 1, 'registrada', 'registrada', 0], [$ventas($v1['uuid']), $ventas($v2['uuid']), $rev($v1['uuid'])[0]['estado'], $rev($v2['uuid'])[0]['estado'], (int)valor("SELECT COUNT(*) FROM mp_point_orden WHERE id IN ({$r1['orden_id']}, {$r2['orden_id']}) AND venta_id IS NULL")]);
ok('el inventario se descuenta una vez por venta', [$mv + 2, 98.0], [(int)valor('SELECT COUNT(*) FROM inventario_movimientos'), (float)valor('SELECT stock FROM producto_stock WHERE producto_id = 1 AND negocio_id = 1')]);
ok('sin nuevos cobros ni boletas en la máquina', [$n, $o0], [$pedidos(), $ordenesMp()]);
ok('el cierre original queda intacto', $antes, $corte());
$ad->pedir('/home_datos.php'); $x = $a->api('cobrar', ['diferida' => true] + $v1); ok('si la caja la sube tarde o se repasa, no vuelve a entrar', [true, 1, 1], [$x['duplicada'] ?? null, $ventas($v1['uuid']), count($rev($v1['uuid']))]);

echo "Aviso de Mercado Pago (webhook)\n";
$cs = cifrar_secreto('secreto-ficticio', base64_decode((require "$tmp/config.php")['clave_cifrado']));
$pdo->prepare('UPDATE negocio_mercadopago SET point_webhook_secret_cifrado = ?, point_webhook_secret_iv = ?, point_webhook_secret_tag = ? WHERE negocio_id = 1')->execute([$cs['cifrado'], $cs['iv'], $cs['tag']]);
$v = $a->venta([$tj(1990)]); $r = $a->enviar($v); $oid = valor('SELECT order_id FROM mp_point_orden WHERE id = ?', [$r['orden_id']]);
foreach ([1, 2] as $k) { $c = curl_init('http://127.0.0.1:' . PUERTOS[0] . '/webhook_mp_point.php'); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode(['type' => 'order', 'data' => ['id' => $oid]]),
    CURLOPT_HTTPHEADER => ['X-Request-Id: q', 'X-Signature: ts=1,v1=' . hash_hmac('sha256', 'id:' . strtolower($oid) . ';request-id:q;ts:1;', 'secreto-ficticio')]]); curl_exec($c); }
ok('un pago con tarjeta queda aprobado, no «revisar medio»', 'aprobada', valor('SELECT estado FROM mp_point_orden WHERE id = ?', [$r['orden_id']]));
$a->api('cobrar', ['pagos' => [$tj(1990, $r['orden_id'])]] + $v);

echo "Migración y registro de errores\n";
$pdo->exec('ALTER TABLE mp_point_orden DROP INDEX idx_point_orden_venta_uuid, DROP COLUMN venta_uuid, DROP COLUMN venta_datos');
foreach ([1, 2] as $k) ok("migrar.php ($k)", true, str_contains($ad->pedir('/migrar.php', ['_token' => $ad->token])[1], 'Listo. Migraciones aplicadas'));
ok('deja las columnas y el índice', [2, 1], [(int)valor("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'mp_point_orden' AND column_name IN ('venta_uuid','venta_datos')"), (int)valor("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = 'idx_point_orden_venta_uuid'")]);
$log = @file_get_contents("$tmp/logs/app.log") ?: '';
ok('sin errores de PHP', 0, preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal)|no capturada|base de datos\)/', $log));

echo "\n$bien bien, $mal mal\n";
if ($mal) echo substr($log, -1500);

if (in_array('--servir', $argv, true)) {
    foreach (['ventas_fuera_cierre', 'venta_pagos', 'venta_items', 'mp_point_orden', 'ventas_revision', 'ventas', 'auditoria', 'transferencia_reservas'] as $t) $pdo->exec("DELETE FROM $t");
    $pdo->exec('DELETE FROM fiados WHERE cliente_id <> 3');
    $pdo->exec("UPDATE caja_sesiones SET estado = 'abierta', cerrado_en = NULL, corte_id = NULL WHERE id = 4");
    echo 'Abierto en http://127.0.0.1:' . PUERTOS[0] . "/  (vendedora@, otra@, express@ y dos@prueba.test). Para cerrarlo, crea $tmp/parar\n";
    while (!file_exists("$tmp/parar")) { sleep(1); clearstatcache(); }
}
exit($mal ? 1 : 0);
