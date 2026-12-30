<?php
/**
 * Prueba de Nuevo/Editar producto y su calculadora (ver web/CLAUDE.md, "Formulario de producto
 * y calculadora"). No toca datos reales: usa una copia y una base propias, y al terminar las borra.
 *
 *   php scripts/prueba_producto_form.php            (el cálculo necesita Node; sin él, se avisa)
 *   php scripts/prueba_producto_form.php --servir   además la deja abierta en el navegador
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
const BD_PRUEBA = 'mm_prueba_producto';
const PUERTOS = [8786];   // propios (8795 a 8798 son de las otras pruebas); dos, para probar envíos simultáneos
date_default_timezone_set('America/Santiago');
$web = dirname(__DIR__);
$tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/minimark_prueba_producto';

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
foreach (['documentos/facturas', 'logs', 'sesiones'] as $c) mkdir("$tmp/$c", 0755, true);
file_put_contents("$tmp/config.php", '<?php return ' . var_export([
    'db' => ['nombre' => BD_PRUEBA] + $db, 'setup_key' => 'prueba', 'clave_cifrado' => base64_encode(random_bytes(32)), 'carpeta_pdf' => "$tmp/documentos/facturas",
], true) . ';');
file_put_contents("$tmp/router.php", '<?php $r = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH); $f = __DIR__ . $r;
if (is_file($f) && (str_contains($r, "/assets/") || in_array($r, ["/sw.js", "/manifest.webmanifest"], true))) return false;
ini_set("session.save_path", __DIR__ . "/sesiones"); ini_set("post_max_size", "40M");
if ($r === "/reportes_api.php" && file_exists(__DIR__ . "/caido")) { http_response_code(500); exit("caido"); }
require $r === "/migrar.php" ? __DIR__ . "/migrar.php" : __DIR__ . "/index.php";');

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

fila('proveedores', ['id' => 1, 'nombre' => 'Proveedor Prueba']);
$clave = password_hash('prueba123', PASSWORD_BCRYPT, ['cost' => 4]);
foreach ([[1, 'admin', 'Admin Prueba', 'admin'], [2, 'vendedora', 'Camila Soto', 'vendedor'], [3, 'otra', 'Rosa Díaz', 'vendedor'], [4, 'representante', 'Rep Prueba', 'representante']] as [$id, $c, $nombre, $rol]) {
    fila('usuarios', ['id' => $id, 'email' => "$c@prueba.test", 'password_hash' => $clave, 'nombre' => $nombre, 'rol' => $rol, 'proveedor_id' => $rol === 'representante' ? 1 : null]);
}
foreach ([[1, 'uno', 'Local Uno', '#3498db'], [2, 'dos', 'Local Dos', '#e67e22']] as [$id, $slug, $nombre, $color]) fila('negocios', compact('id', 'slug', 'nombre', 'color') + ['activo' => 1]);
$pdo->exec('INSERT INTO usuario_negocio (usuario_id, negocio_id) VALUES (2, 1), (3, 2)');
$pdo->exec('INSERT INTO trabajadores (id, usuario_id) VALUES (1, 2), (2, 3)');
fila('caja_sesiones', ['uuid' => uuid(), 'negocio_id' => 1, 'caja' => 'Caja 1', 'usuario_apertura' => 2, 'abierto_en' => date('Y-m-d H:i:s', time() - 3600), 'estado' => 'abierta']);
foreach ([['7801234500017', 'Bebida cola 1,5 L', 1990], ['7801234500024', 'Pan de molde', 2490], ['7801234500031', 'Leche entera 1 L', 1150]] as [$c, $n, $p]) fila('productos', ['codigo' => $c, 'nombre' => $n, 'precio_venta' => $p]);

$procesos = [];
foreach (PUERTOS as $p) $procesos[] = proc_open([PHP_BINARY, '-d', 'post_max_size=40M', '-d', 'upload_max_filesize=20M', '-S', "127.0.0.1:$p", '-t', $tmp, "$tmp/router.php"],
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

final class Navegador
{
    public $c;
    public string $token = '';
    public string $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36';
    public function __construct(?string $usuario = null)
    {
        $this->c = curl_init();
        curl_setopt_array($this->c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => false]);
        if (!$usuario) return;
        $this->pedir('/login.php', ['email' => "$usuario@prueba.test", 'clave' => 'prueba123']);
        $this->token = json_decode($this->pedir('/reportes_api.php?accion=token')[1], true)['token'] ?? '';
    }
    /** $crudo: enviar como formulario con archivos (multipart). */
    public function pedir(string $ruta, ?array $post = null, bool $crudo = false): array
    {
        curl_setopt_array($this->c, [CURLOPT_URL => 'http://127.0.0.1:' . PUERTOS[0] . $ruta, CURLOPT_USERAGENT => $this->ua, CURLOPT_POST => $post !== null]
            + ($post !== null ? [CURLOPT_POSTFIELDS => $crudo ? $post : http_build_query($post)] : [CURLOPT_HTTPGET => true]));
        $r = (string)curl_exec($this->c);
        return [curl_getinfo($this->c, CURLINFO_HTTP_CODE), $r, curl_getinfo($this->c, CURLINFO_CONTENT_TYPE), curl_getinfo($this->c, CURLINFO_REDIRECT_URL)];
    }
    public function guardar(array $d, int $id = 0): array
    {
        return $this->pedir('/producto_form.php' . ($id ? "?id=$id" : ''), $d + ['_token' => $this->token, 'accion' => 'guardar', 'activo' => '1', 'costo_base' => 'neto', 'departamento' => '']);
    }
}
$bien = $mal = 0;
function ok(string $que, $esperado, $real): void
{
    global $bien, $mal;
    if ($esperado === $real) { $bien++; echo "  ok   $que\n"; return; }
    $mal++; echo "  MAL  $que\n       esperado " . json_encode($esperado, JSON_UNESCAPED_UNICODE) . "\n       real     " . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n";
}

echo "Cálculo\n";
$js = <<<'JS'
const { sugerirPrecio: s, resultadoPrecio: r, numeroCL: n } = require(process.argv[2]);
const f = (x, d = 2) => x && +x.toFixed(d), v = q => q && [q.precio, f(q.sinRedondear), f(q.detalle.ganancia), f(q.detalle.margen)];
const o = { ejemplo: v(s(100000, 3500, false, true, 50)), conIva: v(s(119000, 3500, true, true, 50)), sinIvaVenta: v(s(100000, 3500, false, false, 50)),
  tramos: [1, 10, 50, 100, 500].map(p => s(100000, 3500, false, true, p).precio), exacto: s(65000, 3500, false, false, 50).precio, exactoIva: s(65000, 3500, true, true, 50).precio,
  reabierto: s(54622, 3500, false, true, 50).precio, limite: s(9999999999, 3500, false, true, 50, 99999999), cero: s(0, 3500, false, true, 50), sin: s(null, 3500, false, true, 50),
  margenes: [s(100000, 0, false, false, 1).precio, s(100000, 10000, false, true, 50), s(100000, 3750, false, true, 50).precio], manual: [f(r(1500, 100000, false, true).margen), f(r(1000, 100000, false, true).ganancia)],
  textos: ['1.000', '1000,5', '840.34', '', 'abc', '-5', '$ 2.500'].map(t => { const x = n(t, true); return Number.isNaN(x) ? 'mal' : x; }) };
let malos = 0, reab = 0;
for (let c = 1; c < 4000; c += 7) for (const m of [0, 1500, 3500, 3333, 6000]) for (const p of [1, 10, 50, 100, 500]) {
  const q = s(c * 100, m, true, true, p), t = q.precio, justo = c / 1.19 / (1 - m / 10000) * 1.19;
  if (t % p || t < justo - 1e-6 || t - p >= justo + 1e-6 || q.detalle.margen < m / 100 - 1e-6) malos++;
  if (s(Math.round(c / 1.19 * 100), m, false, true, p).precio !== t) reab++;
}
o.barrido = [malos, reab]; console.log(JSON.stringify(o));
JS;
file_put_contents("$tmp/calc.js", $js);
$c = json_decode((string)shell_exec('node "' . $tmp . '/calc.js" "' . str_replace('\\', '/', $web) . '/assets/producto-form.js"'), true);
if (!$c) echo "  --   sin Node en este equipo: el cálculo no se probó\n";
else {
    ok('ejemplo obligatorio: $1.000 neto, 35 %', [1850, 1830.77, 554.62, 35.68], $c['ejemplo']);
    ok('el mismo costo ingresado con IVA ($1.190) da lo mismo', $c['ejemplo'], $c['conIva']);
    ok('sin IVA en la venta', [1550, 1538.46, 550, 35.48], $c['sinIvaVenta']);
    ok('múltiplos de 1, 10, 50, 100 y 500', [1831, 1840, 1850, 1900, 2000], $c['tramos']);
    ok('si ya es exacto no sube otro tramo, tampoco al reabrir el producto', [1000, 1000, 1000], [$c['exacto'], $c['exactoIva'], $c['reabierto']]);
    ok('sin costo, costo 0 o sobre el límite: no hay sugerencia', [null, null, null], [$c['cero'], $c['sin'], $c['limite']]);
    ok('margen 0, 100 y 37,5', [1000, null, 1950], $c['margenes']);
    ok('precio escrito a mano: margen real y pérdida', [20.67, -159.66], $c['manual']);
    ok('montos chilenos', [100000, 100050, 'mal', null, 'mal', 'mal', 250000], $c['textos']);
    ok('14.300 combinaciones: múltiplo justo, nunca bajo el margen, igual al reabrir', [0, 0], $c['barrido']);
}

echo "Crear\n";
fila('proveedores', ['id' => 2, 'nombre' => 'Arcor']); fila('proveedores', ['id' => 3, 'nombre' => 'CCU']);
fila('categorias_producto', ['nombre' => 'Abarrotes', 'activo' => 1]); fila('categorias_producto', ['nombre' => 'Antigua', 'activo' => 0]);
$ana = new Navegador('vendedora'); $admin = new Navegador('admin');
$p = fn(string $cod) => $pdo->query("SELECT * FROM productos WHERE codigo = '$cod'")->fetch() ?: [];
$h = $ana->pedir('/producto_form.php')[1];
ok('formulario nuevo: 35 %, IVA, $50 y costo neto por defecto; sin datos ni botones de la maqueta', [true, true, true, true, false], [str_contains($h, 'value="35" selected'), str_contains($h, 'name="calc_iva" value="1" checked'),
    str_contains($h, 'value="50" selected>$50'), str_contains($h, 'value="neto" checked'), (bool)preg_match('/Cargar ejemplo|Maqueta|Distribuidora Central|7801234567893|pf-eliminar/', $h)]);
$r = $ana->guardar(['codigo' => '111', 'nombre' => 'Arroz', 'precio_venta' => '1.850', 'precio_costo' => '1.190', 'costo_base' => 'iva', 'departamento' => 'Abarrotes', 'proveedores' => [2, 3, 99], 'proveedor_principal' => 3]);
$x = $p('111');
ok('costo con IVA: se guarda neto', [302, '1000.00', '1850.00', 'Abarrotes', 1], [$r[0], $x['precio_costo'], $x['precio_venta'], $x['departamento'], (int)$x['activo']]);
ok('proveedores y principal', ['2:0', '3:1'], $pdo->query("SELECT CONCAT(proveedor_id, ':', principal) x FROM producto_proveedor WHERE producto_id = {$x['id']} ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN));
$ana->guardar(['codigo' => '222', 'nombre' => 'Sin costo', 'precio_venta' => '990', 'precio_costo' => '']);
ok('sin costo se guarda igual', [null, '990.00'], [$p('222')['precio_costo'], $p('222')['precio_venta']]);
$ana->guardar(['codigo' => '333', 'nombre' => 'Decimal', 'precio_venta' => '1.300', 'precio_costo' => '650', 'costo_base' => 'iva']);
ok('conserva los centavos del costo neto', '546.22', $p('333')['precio_costo']);
$malo = fn(array $d) => $ana->guardar($d + ['codigo' => '444', 'nombre' => 'Malo', 'precio_venta' => '1.000', 'precio_costo' => '']);
foreach (['código repetido' => ['codigo' => '111'], 'código con letras' => ['codigo' => 'AB1'], 'sin nombre' => ['nombre' => ''], 'sin precio' => ['precio_venta' => ''], 'precio cero' => ['precio_venta' => '0'], 'precio sobre el límite' => ['precio_venta' => '100.000.000'],
    'costo con punto decimal' => ['precio_costo' => '840.34'], 'costo negativo' => ['precio_costo' => '-5'], 'categoría desactivada' => ['departamento' => 'Antigua']] as $t => $d) { $r = $malo($d); ok("se rechaza: $t", [200, true, false], [$r[0], str_contains($r[1], 'Revisa los campos'), (bool)$p('444')]); }
$h = $malo(['codigo' => '111', 'activo' => '', 'precio_costo' => '500', 'costo_base' => 'iva', 'proveedores' => [3], 'proveedor_principal' => 3, 'calc_margen' => 'otro', 'calc_otro' => '37,5', 'calc_paso' => '100'])[1];
ok('al rechazar no se pierde lo escrito', [true, true, true, true, true], [str_contains($h, 'data-id="3"'), str_contains($h, 'value="iva" checked'), str_contains($h, 'value="otro" selected'), str_contains($h, 'value="100" selected>$100'), str_contains($h, 'value="500"')]);

echo "Editar\n";
$id = (int)$p('333')['id']; $h = $ana->pedir("/producto_form.php?id=$id")[1];
ok('muestra el costo guardado como neto, con centavos', [true, true, true], [str_contains($h, 'value="546,22"'), str_contains($h, 'value="neto" checked'), str_contains($h, 'Guardar cambios')]);
$aud = fn(int $id) => (int)valor("SELECT COUNT(*) FROM auditoria WHERE accion = 'editar_producto' AND referencia_id = ?", [$id]);
foreach ([1, 2, 3] as $k) $ana->guardar(['codigo' => '333', 'nombre' => 'Decimal', 'precio_venta' => '1.300', 'precio_costo' => '546,22'], $id);
ok('guardar varias veces sin cambios: no vuelve a descontar IVA ni anota cambios', ['546.22', 0], [$p('333')['precio_costo'], $aud($id)]);
$viejo = fila('productos', ['codigo' => 'SRT5000', 'nombre' => 'Antiguo', 'precio_venta' => 2000, 'precio_costo' => 0, 'precio_mayoreo' => 777, 'tipo_venta' => 'Granel', 'afecto_iva' => 0]);
ok('costo 0 se muestra vacío', true, (bool)preg_match('/id="pf-cost"[^>]*value=""/s', $ana->pedir("/producto_form.php?id=$viejo")[1]));
$ana->guardar(['codigo' => 'SRT5000', 'nombre' => 'Antiguo', 'precio_venta' => '2.000', 'precio_costo' => ''], $viejo); $x = $p('SRT5000');
ok('código antiguo con letras y datos que no están en pantalla: intactos', ['0.00', '777.00', 'Granel', 0, 0], [$x['precio_costo'], $x['precio_mayoreo'], $x['tipo_venta'], (int)$x['afecto_iva'], $aud($viejo)]);
$ana->guardar(['codigo' => 'SRT5000', 'nombre' => 'Antiguo', 'precio_venta' => '2.000', 'precio_costo' => '1.000'], $viejo);
ok('poner un costo no cambia el precio de venta', ['1000.00', '2000.00', 1], [$p('SRT5000')['precio_costo'], $p('SRT5000')['precio_venta'], $aud($viejo)]);
$pdo->exec("UPDATE productos SET precio_costo = 1000 WHERE id = $id"); $ana->guardar(['codigo' => '333', 'nombre' => 'Decimal', 'precio_venta' => '1.300', 'precio_costo' => ''], $id);
ok('se puede quitar el costo', null, $p('333')['precio_costo']);

echo "Guardar sin recargar\n";
$sin = function (array $d, string $cab = 'X-Requested-With: fetch') use ($ana) {
    curl_setopt($ana->c, CURLOPT_HTTPHEADER, [$cab]);
    $r = $ana->pedir('/producto_form.php', $d + ['_token' => $ana->token, 'codigo' => '777', 'nombre' => 'Sin recargar', 'precio_venta' => '1.000', 'precio_costo' => '', 'activo' => '1']);
    curl_setopt($ana->c, CURLOPT_HTTPHEADER, []);
    return [$r[0], json_decode($r[1], true)];
};
[$c, $r] = $sin(['codigo' => '111']); ok('un rechazo dice qué campo es y no guarda', [422, false, ['codigo'], []], [$c, $r['ok'], array_keys($r['errores']), $p('777')]);
[$c, $r] = $sin(['_token' => 'viejo']); ok('token vencido: entrega el vigente y no guarda', [403, $ana->token, []], [$c, $r['token'], $p('777')]);
[$c, $r] = $sin([]); ok('guarda e indica a dónde ir', [200, 'productos.php?msg=guardado', '1000.00'], [$c, $r['ir'], $p('777')['precio_venta']]);

echo "Buscar, crear y eliminar\n";
$j = fn($r) => json_decode($r[1], true);
ok('proveedores: lista al tocar y al escribir', [['Arcor', 'CCU', 'Proveedor Prueba'], ['Arcor']], [array_column($j($ana->pedir('/productos_proveedor_buscar.php?q='))['proveedores'], 'nombre'), array_column($j($ana->pedir('/productos_proveedor_buscar.php?q=arc'))['proveedores'], 'nombre')]);
$r = $ana->pedir('/producto_form.php?id=' . $p('222')['id'], ['_token' => $ana->token, 'accion' => 'eliminar']); ok('eliminar', [302, []], [$r[0], $p('222')]);
$r = $ana->pedir('/producto_form.php', ['_token' => 'malo', 'codigo' => '555', 'nombre' => 'X', 'precio_venta' => '100']); ok('sin token válido no guarda', [], $p('555'));
foreach (['/productos.php', '/historial_productos.php', '/herramienta_catalogo.php', '/pos_api.php?accion=catalogo'] as $u) ok("sigue abriendo $u", 200, $ana->pedir($u)[0]);
$log = @file_get_contents("$tmp/logs/app.log") ?: '';
ok('sin errores de PHP', 0, preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal)|no capturada/', $log));

echo "\n$bien bien, $mal mal\n";
if ($mal) echo substr($log, -1500);
if (in_array('--servir', $argv, true)) {
    echo 'Abierto en http://127.0.0.1:' . PUERTOS[0] . "/  (admin@ y vendedora@prueba.test). Para cerrarlo, crea $tmp/parar\n";
    while (!file_exists("$tmp/parar")) { sleep(1); clearstatcache(); }
}
exit($mal ? 1 : 0);
