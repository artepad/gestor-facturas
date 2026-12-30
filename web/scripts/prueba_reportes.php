<?php
/**
 * Prueba de Reportes y sugerencias (ver web/CLAUDE.md). No toca datos reales: arma en la carpeta
 * temporal una copia de Minimark con su propia base (mm_prueba_reportes) y al terminar borra todo.
 *
 *   php scripts/prueba_reportes.php            envío, imágenes, permisos, bandeja, historial y avisos
 *   php scripts/prueba_reportes.php --servir   además deja la copia abierta con datos ficticios, para
 *                                              mirarla en el navegador (hasta crear el archivo "parar")
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
const BD_PRUEBA = 'mm_prueba_reportes';
const PUERTOS = [8791, 8792];   // propios (8795 a 8798 son de las otras pruebas); dos, para probar envíos simultáneos
date_default_timezone_set('America/Santiago');
$web = dirname(__DIR__);
$tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/minimark_prueba_reportes';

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
    public function campos(array $mas = [], array $imagenes = []): array
    {
        $d = $mas + ['_token' => $this->token, 'solicitud' => bin2hex(random_bytes(16)), 'tipo' => 'problema', 'modulo' => 'ventas',
            'descripcion' => 'El precio del pan aparece mal.', 'pagina' => 'pos.php', 'resolucion' => '1920 × 1080', 'tactil' => '0', 'windows' => '11'];
        foreach ($imagenes as $n => $ruta) $d["imagenes[$n]"] = new CURLFile($ruta, 'image/jpeg', basename($ruta));
        return $d;
    }
    /** @return array{0:int,1:array} */
    public function enviar(array $mas = [], array $imagenes = []): array
    {
        $r = $this->pedir('/reportes_api.php', $this->campos($mas, $imagenes), true);
        return [$r[0], json_decode($r[1], true) ?? ['crudo' => $r[1]]];
    }
}
$bien = $mal = 0;
function ok(string $que, $esperado, $real): void
{
    global $bien, $mal;
    if ($esperado === $real) { $bien++; echo "  ok   $que\n"; return; }
    $mal++; echo "  MAL  $que\n       esperado " . json_encode($esperado, JSON_UNESCAPED_UNICODE) . "\n       real     " . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n";
}
/** Imagen de prueba con texto, como una captura de pantalla. */
function imagen(string $ruta, int $w, int $h, string $texto = 'Pantalla de prueba'): string
{
    $i = imagecreatetruecolor($w, $h);
    imagefill($i, 0, 0, imagecolorallocate($i, 244, 246, 248));
    imagefilledrectangle($i, 0, 0, $w, (int)($h / 9), imagecolorallocate($i, 44, 62, 80));
    for ($y = 0; $y < 8; $y++) imagestring($i, 5, 20, (int)($h / 6 + $y * $h / 11), "$texto - linea " . ($y + 1), imagecolorallocate($i, 40, 50, 60));
    str_ends_with($ruta, '.png') ? imagepng($i, $ruta) : imagejpeg($i, $ruta, 90);
    return $ruta;
}
mkdir("$tmp/img");
$jpg = imagen("$tmp/img/foto.jpg", 1600, 1200); $png = imagen("$tmp/img/captura.png", 1920, 1080); $larga = imagen("$tmp/img/larga.jpg", 900, 4000);
file_put_contents("$tmp/img/falsa.jpg", '<?php echo "hola"; ?>');
file_put_contents("$tmp/img/con_codigo.jpg", file_get_contents($jpg) . '<?php echo "escondido"; ?>');
$gif = imagecreatetruecolor(50, 50); imagegif($gif, "$tmp/img/anim.jpg");
$mini = imagen("$tmp/img/mini.png", 10, 10); imagen("$tmp/img/enorme.png", 4200, 3000);

echo "Migración\n";
$admin = new Navegador('admin');
$forma = fn() => array_map(fn($t) => preg_replace('/ AUTO_INCREMENT=\d+/', '', $pdo->query("SHOW CREATE TABLE $t")->fetch()['Create Table']), ['reportes', 'reporte_imagenes', 'reporte_historial']);
$esquema = $forma();
$pdo->exec('DROP TABLE reporte_historial, reporte_imagenes, reportes');
ok('sin migrar: el Inicio y el menú siguen abriendo', [200, 200], [$admin->pedir('/home.php')[0], $admin->pedir('/home_datos.php')[0]]);
[$c, $h] = $admin->pedir('/migrar.php', ['_token' => $admin->token]);
ok('migrar.php termina', [200, true], [$c, str_contains($h, 'Listo. Migraciones aplicadas')]);
ok('deja las mismas tablas que una instalación nueva', $esquema, $forma());
ok('se puede repetir', true, str_contains($admin->pedir('/migrar.php', ['_token' => $admin->token])[1], 'Listo. Migraciones aplicadas'));

echo "Envío\n";
$ana = new Navegador('vendedora'); $rosa = new Navegador('otra');
[$c, $r] = $ana->enviar(['descripcion' => "Al cobrar con tarjeta\r\nla venta quedó <b>pendiente</b>."]);
ok('sin imágenes', [200, '#001', false], [$c, $r['numero'] ?? $r, $r['repetido'] ?? null]);
$f = $pdo->query('SELECT * FROM reportes WHERE id = 1')->fetch();
ok('estado y prioridad iniciales', ['pendiente', 3], [$f['estado'], (int)$f['prioridad']]);
ok('datos automáticos', ['Camila Soto', 1, 'Local Uno', 'Caja 1', 'pos.php', 'Computador', 'Windows 11', 'Google Chrome 143', '1920 × 1080'],
    [$f['usuario_nombre'], (int)$f['negocio_id'], $f['negocio_nombre'], $f['caja'], $f['pagina'], $f['dispositivo'], $f['sistema'], $f['navegador'], $f['resolucion']]);
$rosa->ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 26_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.1 Mobile/15E148 Safari/604.1';
[$c, $r] = $rosa->enviar(['tipo' => 'sugerencia', 'modulo' => 'fiados', 'pagina' => 'fiados.php?clave=secreta', 'resolucion' => '<x>', 'descripcion' => 'Un botón para enviar el saldo.'], [$jpg, $png, $larga]);
ok('sugerencia desde un celular con tres imágenes', [200, '#002'], [$c, $r['numero'] ?? $r]);
$f = $pdo->query('SELECT * FROM reportes WHERE id = 2')->fetch();
ok('sin caja abierta: usa su único negocio', [2, null], [(int)$f['negocio_id'], $f['caja']]);
ok('reconoce el celular', ['Celular', 'iOS 26.1', 'Safari 26'], [$f['dispositivo'], $f['sistema'], $f['navegador']]);
ok('una dirección con parámetros no se guarda', [null, null], [$f['pagina'], $f['resolucion']]);
$im = $pdo->query('SELECT ancho, alto, archivo FROM reporte_imagenes WHERE reporte_id = 2 ORDER BY id')->fetchAll();
ok('tamaños legibles', [[1600, 1200], [1920, 1080], [900, 4000]], array_map(fn($i) => [(int)$i['ancho'], (int)$i['alto']], $im));
ok('archivos con nombre al azar en su carpeta', 3, count(glob("$tmp/documentos/reportes/2/*.jpg")));
$archivos = fn() => count(glob("$tmp/documentos/reportes/*/*.jpg")); $cuenta = fn() => (int)valor('SELECT COUNT(*) FROM reportes');

echo "Lo que se rechaza\n";
[$n0, $a0] = [$cuenta(), $archivos()];
foreach (['sin descripción' => [['descripcion' => "  \n "], []], 'tipo desconocido' => [['tipo' => 'otro'], []], 'módulo desconocido' => [['modulo' => 'xyz'], []],
    'módulo que no puede ver' => [['modulo' => 'configuracion'], []], 'descripción gigante' => [['descripcion' => str_repeat('a', 4001)], []],
    'archivo que no es imagen' => [[], ["$tmp/img/falsa.jpg"]], 'GIF con nombre JPG' => [[], ["$tmp/img/anim.jpg"]], 'imagen diminuta' => [[], [$mini]],
    'demasiados píxeles' => [[], ["$tmp/img/enorme.png"]], 'seis imágenes' => [[], array_fill(0, 6, $jpg)],
    'una buena y una mala' => [[], [$jpg, "$tmp/img/falsa.jpg"]]] as $que => [$d, $i]) ok($que, 422, $ana->enviar($d, $i)[0]);
ok('sin token', 403, $ana->enviar(['_token' => 'x'])[0]);
ok('sin sesión', 401, (new Navegador())->enviar()[0]);
ok('representante de proveedor', 403, (new Navegador('representante'))->pedir('/reportes_api.php?accion=ventana')[0]);
ok('nada quedó guardado', [$n0, $a0], [$cuenta(), $archivos()]);
$ana->enviar(['descripcion' => 'Imagen con código escondido'], ["$tmp/img/con_codigo.jpg"]);
ok('el contenido escondido no sobrevive', false, str_contains(file_get_contents(glob("$tmp/documentos/reportes/3/*.jpg")[0]), 'escondido'));

echo "Duplicados\n";
$igual = ['solicitud' => str_repeat('ab', 16), 'descripcion' => 'Se envió dos veces'];
$x = $ana->enviar($igual, [$jpg]); $y = $ana->enviar($igual, [$jpg]);
ok('repetir el envío devuelve el mismo', [$x[1]['numero'], true], [$y[1]['numero'], $y[1]['repetido']]);
$cookie = curl_getinfo($ana->c, CURLINFO_COOKIELIST);
$cookie = implode('; ', array_map(fn($l) => implode('=', array_slice(explode("\t", $l), 5, 2)), $cookie));
$multi = curl_multi_init(); $hs = []; $n1 = $cuenta();
$campos = $ana->campos(['solicitud' => str_repeat('cd', 16), 'descripcion' => 'Dos a la vez'], [$larga, $png, $jpg]);
foreach (PUERTOS as $p) {
    $c = curl_init("http://127.0.0.1:$p/reportes_api.php");
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $cookie, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $campos]);
    curl_multi_add_handle($multi, $c); $hs[] = $c;
}
do { curl_multi_exec($multi, $vivos); curl_multi_select($multi, 0.1); } while ($vivos);
$res = array_map(fn($c) => json_decode(curl_multi_getcontent($c), true), $hs);
ok('dos envíos simultáneos crean uno solo', [1, true, 3], [$cuenta() - $n1, ($res[0]['numero'] ?? 0) === ($res[1]['numero'] ?? 1), count(glob("$tmp/documentos/reportes/" . ($res[0]['id'] ?? 0) . '/*.jpg'))]);
ok('otra persona no recibe un reporte ajeno con esa solicitud', 500, $rosa->enviar($igual)[0]);

echo "Quién ve qué\n";
$idAna = (int)valor('SELECT id FROM reporte_imagenes WHERE reporte_id = 3'); $idRosa = (int)valor('SELECT MIN(id) FROM reporte_imagenes WHERE reporte_id = 2');
ok('su imagen', [200, 'image/jpeg'], [($i = $rosa->pedir("/reporte_imagen.php?id=$idRosa"))[0], $i[2]]);
ok('la imagen de otra vendedora', 404, $rosa->pedir("/reporte_imagen.php?id=$idAna")[0]);
ok('el administrador ve ambas', [200, 200], [$admin->pedir("/reporte_imagen.php?id=$idAna")[0], $admin->pedir("/reporte_imagen.php?id=$idRosa&descargar=1")[0]]);
ok('sin sesión no hay imagen', 302, (new Navegador())->pedir("/reporte_imagen.php?id=$idAna")[0]);
$m = $rosa->pedir('/reportes_api.php?accion=mios')[1];
ok('Mis reportes: solo los propios', [true, false], [str_contains($m, '#002'), str_contains($m, '#001')]);
ok('una vendedora no abre el detalle', 302, $rosa->pedir('/reporte.php?id=2')[0]);
ok('ni cambia el estado', ['pendiente', 302], [valor('SELECT estado FROM reportes WHERE id = 2'), $rosa->pedir('/reporte.php?id=2', ['_token' => $rosa->token, 'estado' => 'solucionado', 'prioridad' => 1])[0]]);
ok('sigue igual', 'pendiente', valor('SELECT estado FROM reportes WHERE id = 2'));
$v = $rosa->pedir('/reportes.php')[1];
ok('en su página ve el formulario, no la bandeja', [true, false], [str_contains($v, 'Enviar reporte'), str_contains($v, 'rp-indicadores')]);
ok('Herramientas muestra la entrada', true, str_contains($rosa->pedir('/herramientas.php')[1], 'href="reportes.php"'));
ok('el POS tiene la opción', true, str_contains($ana->pedir('/pos.php')[1], 'id="btnReportes"'));

echo "Administrador\n";
$guardar = fn(int $id, string $e, int $p, string $r = '', string $n = '') => $admin->pedir("/reporte.php?id=$id", ['_token' => $admin->token, 'estado' => $e, 'prioridad' => $p, 'respuesta' => $r, 'notas' => $n])[0];
ok('guarda', 302, $guardar(1, 'revision', 1, 'Lo estamos revisando.', 'NOTA SECRETA'));
$guardar(1, 'solucionado', 1, 'Ya quedó corregido.', 'NOTA SECRETA'); $guardar(1, 'desarrollo', 1, 'Ya quedó corregido.', 'NOTA SECRETA'); $guardar(1, 'desarrollo', 1, 'Ya quedó corregido.', 'NOTA SECRETA');
ok('historial completo y sin repetir', ['creado', 'estado', 'prioridad', 'respuesta', 'nota', 'solucionado', 'respuesta', 'reabierto'],
    $pdo->query('SELECT accion FROM reporte_historial WHERE reporte_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
ok('el historial no copia la nota privada', 0, (int)valor("SELECT COUNT(*) FROM reporte_historial WHERE detalle LIKE '%SECRETA%'"));
$m = $ana->pedir('/reportes_api.php?accion=mios')[1];
ok('la vendedora ve estado y respuesta, no la nota ni la prioridad', [true, true, false, false], [str_contains($m, 'En desarrollo'), str_contains($m, 'Ya quedó corregido.'), str_contains($m, 'SECRETA'), str_contains($m, 'Crítica')]);
ok('el texto se muestra como texto', true, str_contains($m, '&lt;b&gt;pendiente&lt;/b&gt;'));
$malo = $admin->pedir('/reporte.php?id=1', ['_token' => 'x', 'estado' => 'revision', 'prioridad' => 2, 'respuesta' => 'Texto largo escrito', 'notas' => '']);
ok('con el token vencido no guarda, pero conserva lo escrito', [200, true, 'desarrollo'], [$malo[0], str_contains($malo[1], 'Texto largo escrito'), valor('SELECT estado FROM reportes WHERE id = 1')]);
ok('un estado inventado no entra', ['desarrollo'], [($guardar(1, 'xyz', 9) ? '' : '') . valor('SELECT estado FROM reportes WHERE id = 1')]);
$numeros = function (string $q) use ($admin): array { preg_match_all('/rp-c-num">#0*(\d+)/', $admin->pedir("/reportes.php?$q")[1], $m); return array_map('intval', $m[1]); };
$guardar(3, 'descartado', 3); $guardar(4, 'pendiente', 2);
ok('orden por importancia: abiertos primero', [1, 4, 5, 2, 3], $numeros(''));
ok('orden por fecha', [5, 4, 3, 2, 1], $numeros('orden=fecha'));
foreach (['estado=descartado' => [3], 'estado=abiertos' => [1, 4, 5, 2], 'prioridad=1' => [1], 'negocio=2' => [2], 'vendedora=2' => [1, 4, 5, 3], 'modulo=fiados' => [2], 'tipo=sugerencia' => [2],
    'desde=' . date('Y-m-d') . '&hasta=' . date('Y-m-d') => [1, 4, 5, 2, 3], 'hasta=2020-01-01' => [], 'q=%23004' => [4], 'q=2' => [2], 'q=saldo' => [2], 'q=%25' => [], 'estado=\'x&p=99' => [1, 4, 5, 2, 3]] as $q => $e) ok("filtro $q", $e, $numeros($q));

echo "Copiar para Claude\n";
$texto = function (int $id) use ($admin): string { preg_match('/data-rp-prompt[^>]*>(.*?)<\/textarea>/s', $admin->pedir("/reporte.php?id=$id")[1], $m); return html_entity_decode($m[1] ?? '', ENT_QUOTES); };
$t1 = $texto(1); $t2 = $texto(2);
ok('problema', [true, true, true, true, true], [str_starts_with($t1, '# Reporte de problema #001 — Minimark'), str_contains($t1, '- Página: pos.php.'), str_contains($t1, '- Prioridad: Crítica.'), str_contains($t1, 'Investiga el origen del problema'), str_contains($t1, "> Al cobrar con tarjeta\n> la venta quedó <b>pendiente</b>.")]);
ok('sin imágenes no menciona adjuntos', false, str_contains($t1, 'Archivos adjuntos'));
ok('sugerencia con imágenes', [true, true, true], [str_starts_with($t2, '# Sugerencia de mejora #002'), str_contains($t2, 'contiene tres imágenes de referencia que adjuntaré por separado'), str_contains($t2, 'Analiza la sugerencia')]);
ok('sin notas, respuesta ni nombres de personas', [false, false, false], [str_contains($t1, 'SECRETA'), str_contains($t1, 'corregido'), str_contains($t1, 'Camila')]);

echo "Inicio\n";
$av = fn() => array_values(array_filter(json_decode($admin->pedir('/home_datos.php')[1], true)['avisos'], fn($a) => preg_match('/^(rep|sug)/', $a['id'])));
$a = $av();
ok('avisos agrupados', [['3 problemas reportados', '1 crítico · 2 pendientes de revisión', 1], ['1 sugerencia nueva', 'Por revisar', 2]], array_map(fn($x) => [$x['nombre'], $x['sub'], $x['negocio']], $a));
ok('llevan a la bandeja filtrada', [[1, 4, 5], [2]], array_map(fn($x) => $numeros(explode('?', $x['url'])[1]), $a));
ok('contador del menú', 1, preg_match('/title="Reportes pendientes">3</', $admin->pedir('/usuarios.php')[1]));
foreach ([1, 4, 5] as $id) $guardar($id, 'solucionado', 3); $guardar(2, 'descartado', 3);
ok('solucionados y descartados dejan de alertar', [[], 0], [$av(), preg_match('/title="Reportes pendientes"/', $admin->pedir('/usuarios.php')[1])]);
ok('una vendedora no recibe estos avisos', 403, $ana->pedir('/home_datos.php')[0]);

echo "Fallas\n";
rename("$tmp/documentos/reportes", "$tmp/documentos/guardado"); file_put_contents("$tmp/documentos/reportes", 'x'); $n2 = $cuenta();
$sol = bin2hex(random_bytes(16));
ok('si la imagen no se puede guardar, no queda un reporte a medias', [500, $n2], [$ana->enviar(['solicitud' => $sol], [$jpg])[0], $cuenta()]);
unlink("$tmp/documentos/reportes"); rename("$tmp/documentos/guardado", "$tmp/documentos/reportes");
ok('el reintento funciona', [200, $n2 + 1], [$ana->enviar(['solicitud' => $sol], [$jpg])[0], $cuenta()]);
$pdo->exec('DELETE FROM trabajadores WHERE usuario_id = 3'); $pdo->exec('DELETE FROM usuarios WHERE id = 3');
ok('al eliminar la cuenta, su reporte se conserva', [1, true], [(int)valor("SELECT COUNT(*) FROM reportes WHERE id = 2 AND usuario_id IS NULL AND usuario_nombre = 'Rosa Díaz'"), $admin->pedir('/reporte.php?id=2')[0] === 200]);
$log = @file_get_contents("$tmp/logs/app.log") ?: '';
ok('sin errores de PHP', 0, preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal)/', $log));

echo "\n$bien bien, $mal mal\n";
if ($mal) echo substr($log, -1500);

if (in_array('--servir', $argv, true)) {
    $pdo->exec('DELETE FROM reportes'); $pdo->exec('ALTER TABLE reportes AUTO_INCREMENT = 1');
    borrar("$tmp/documentos/reportes");
    fila('usuarios', ['id' => 3, 'email' => 'otra@prueba.test', 'password_hash' => $clave, 'nombre' => 'Rosa Díaz', 'rol' => 'vendedor']);
    $pdo->exec('INSERT INTO usuario_negocio (usuario_id, negocio_id) VALUES (3, 2)');
    $rosa = new Navegador('otra'); $rosa->ua = 'Mozilla/5.0 (Linux; Android 16; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Mobile Safari/537.36';
    foreach ([[$ana, 'problema', 'ventas', 'Al cobrar con tarjeta, la máquina aprobó el pago pero la venta quedó pendiente en la pantalla.', [$png, $jpg], 'revision', 1],
        [$rosa, 'sugerencia', 'fiados', 'Sería útil un botón para enviar el saldo al cliente por WhatsApp.', [], 'desarrollo', 3],
        [$ana, 'problema', 'inventario', 'El stock de la bebida cola no bajó después de la última venta.', [$png], 'pendiente', 2],
        [$rosa, 'problema', 'facturas', 'La foto de la factura se ve girada después de tomarla.', [$larga], 'solucionado', 3],
        [$ana, 'sugerencia', 'productos', 'Poder ordenar los productos por categoría.', [], 'pendiente', 4],
        [$rosa, 'problema', 'caja', 'No aparece el botón para cerrar la caja.', [], 'descartado', 3],
        [$ana, 'problema', 'ventas', 'El buscador se demora mucho cuando escribo el nombre del producto.', [], 'pendiente', 3]] as $n => [$q, $tipo, $mod, $txt, $img, $est, $pri]) {
        $q->enviar(['tipo' => $tipo, 'modulo' => $mod, 'descripcion' => $txt, 'pagina' => $mod === 'ventas' ? 'pos.php' : ''], $img);
        $guardar($n + 1, $est, $pri, $n === 0 ? 'Gracias por avisar. Ya encontramos la causa y la estamos corrigiendo.' : ($n === 3 ? 'Corregido: la foto ahora se guarda derecha.' : ''), $n === 0 ? 'Revisar qué pasa cuando la confirmación llega tarde.' : '');
    }
    echo 'Abierto en http://127.0.0.1:' . PUERTOS[0] . "/  (admin@prueba.test, vendedora@prueba.test). Para cerrarlo, crea $tmp/parar\n";
    while (!file_exists("$tmp/parar")) { sleep(1); clearstatcache(); }
}
exit($mal ? 1 : 0);
