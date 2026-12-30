<?php
declare(strict_types=1);
/**
 * Prueba la actualización completa sobre una instalación ANTIGUA y aislada:
 *   php scripts/prueba_actualizacion.php ZIP_NUEVO [etiqueta git, ej. v1.1.0] [respaldo.sql]
 *
 * Instala el código y la base de esa etiqueta, le pone Fiados, usuarios, negocios y archivos
 * ficticios, extrae el ZIP encima, entra ANTES de migrar, ejecuta migrar.php dos veces y
 * compara fila por fila. Usa el Apache y MySQL de XAMPP, con carpeta y base propias que se
 * borran al terminar. No toca la base local ni usa config.php.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

[$zipNuevo, $tag, $sql] = [$argv[1] ?? '', $argv[2] ?? 'v1.1.0', $argv[3] ?? ''];
if (!is_file($zipNuevo)) exit("Falta la ruta del ZIP.\n");
$id = 'mm_prueba_act_' . preg_replace('/\W/', '', $tag) . ($sql ? '_sql' : '');
$dir = "C:/xampp/htdocs/$id";
$base = "http://localhost/$id";
$bien = $mal = 0;

function ok(string $que, bool $c, string $extra = ''): void
{
    global $bien, $mal;
    $c ? $bien++ : $mal++;
    if (!$c) echo "  MAL  $que $extra\n";
}
function borrar(string $d): void
{
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($d);
}
function ejecutar_sql(PDO $pdo, string $texto): void
{
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    $st = $pdo->query($texto);
    while ($st->nextRowset()) { }
}
/** Navegador mínimo: una sesión con sus cookies. */
final class Nav
{
    private string $galleta;
    public function __construct(private string $base) { $this->galleta = tempnam(sys_get_temp_dir(), 'act'); }
    public function pedir(string $ruta, ?array $post = null): array
    {
        $c = curl_init("$this->base/$ruta");
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->galleta, CURLOPT_COOKIEFILE => $this->galleta, CURLOPT_TIMEOUT => 60]);
        if ($post !== null) curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)]);
        $t = (string)curl_exec($c);
        $r = [curl_getinfo($c, CURLINFO_HTTP_CODE), $t];
        unset($c);
        return $r;
    }
    public function token(string $ruta): string
    {
        return preg_match('/name="_token" value="([^"]+)"/', $this->pedir($ruta)[1], $m) ? $m[1] : '';
    }
}
/** Huella de cada tabla usando solo las columnas dadas (las que existían antes). */
function foto(PDO $pdo, ?array $columnas = null): array
{
    $r = ['col' => [], 'n' => [], 'h' => []];
    $tablas = $columnas ? array_keys($columnas) : $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tablas as $t) {
        $cols = $columnas[$t] ?? $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);
        $cols = array_values(array_diff($cols, ESPERADAS[$t] ?? []));
        $lista = '`' . implode('`,`', $cols) . '`';
        $filas = $pdo->query("SELECT $lista FROM `$t` ORDER BY $lista")->fetchAll(PDO::FETCH_NUM);
        $r['col'][$t] = $cols;
        $r['n'][$t] = count($filas);
        $r['h'][$t] = md5(serialize($filas));
    }
    return $r;
}
// Cambian a propósito: el ingreso de esta prueba, y el color que se asigna a un negocio sin color.
const ESPERADAS = ['usuarios' => ['ultimo_ingreso', 'actualizado_en'], 'negocios' => ['color', 'actualizado_en']];
const SALDOS = "SELECT c.id, CONCAT(c.nombre,' ',COALESCE(c.apellido,'')) cliente,
    (SELECT COALESCE(SUM(f.monto),0) FROM fiados f WHERE f.cliente_id=c.id) fiado,
    (SELECT COALESCE(SUM(a.monto),0) FROM abonos a WHERE a.cliente_id=c.id) abonado FROM clientes c ORDER BY c.id";

$raiz = dirname(__DIR__, 2);
$srv = new PDO('mysql:host=127.0.0.1;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
register_shutdown_function(function () use ($srv, $id, $dir) { $srv->exec("DROP DATABASE IF EXISTS $id"); borrar($dir); });
borrar($dir);
$srv->exec("DROP DATABASE IF EXISTS $id");
$srv->exec("CREATE DATABASE $id CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// --- 1. Instalación antigua ---
$tar = sys_get_temp_dir() . "/$id.zip";
exec('git -C ' . escapeshellarg($raiz) . ' archive --format=zip -o ' . escapeshellarg($tar) . ' ' . escapeshellarg("$tag:web"), $s, $cod);
if ($cod !== 0) exit("No pude sacar el código de $tag\n");
$z = new ZipArchive(); $z->open($tar); $z->extractTo($dir); $z->close();
file_put_contents("$dir/config.php", '<?php return ' . var_export([
    'db' => ['host' => '127.0.0.1', 'nombre' => $id, 'usuario' => 'root', 'clave' => '', 'charset' => 'utf8mb4'],
    'setup_key' => 'solo-prueba', 'carpeta_pdf' => "$dir/documentos/facturas", 'anthropic' => ['api_key' => ''],
    'clave_cifrado' => base64_encode(str_repeat('k', 32)),
], true) . ';');
$pdo = new PDO("mysql:host=127.0.0.1;dbname=$id;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($sql) {
    exec('C:\\xampp\\mysql\\bin\\mysql.exe -uroot --default-character-set=utf8mb4 ' . $id . ' < ' . escapeshellarg($sql), $s, $cod);
    if ($cod !== 0) exit("No pude cargar $sql\n");
} else {
    ejecutar_sql($pdo, (string)file_get_contents("$dir/lib/esquema.sql"));
}
$pdo = new PDO("mysql:host=127.0.0.1;dbname=$id;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// --- 2. Datos ficticios ---
mt_srand(7);
$clave = password_hash('prueba-act', PASSWORD_BCRYPT, ['cost' => 4]);
$pdo->exec("INSERT INTO negocios (slug,nombre,activo) VALUES ('act-uno','Actualización Uno',1),('act-dos','Actualización Dos',1)");
$n1 = (int)$pdo->query("SELECT id FROM negocios WHERE slug='act-uno'")->fetchColumn();
$n2 = (int)$pdo->query("SELECT id FROM negocios WHERE slug='act-dos'")->fetchColumn();
$pdo->exec("INSERT INTO usuarios (email,password_hash,nombre,rol) VALUES ('act-admin@prueba.test','$clave','Ádmin Ñandú','admin'),('act-vende@prueba.test','$clave','Vendedora','vendedor')");
$vende = (int)$pdo->query("SELECT id FROM usuarios WHERE email='act-vende@prueba.test'")->fetchColumn();
$pdo->exec("INSERT INTO usuario_negocio (usuario_id,negocio_id) VALUES ($vende,$n1)");
$ic = $pdo->prepare("INSERT INTO clientes (negocio_id,nombre,apellido,telefono,activo) VALUES (?,?,?,?,?)");
$if = $pdo->prepare("INSERT INTO fiados (cliente_id,fecha,monto,descripcion) VALUES (?,?,?,?)");
$ia = $pdo->prepare("INSERT INTO abonos (cliente_id,fecha,monto,nota) VALUES (?,?,?,?)");
for ($i = 1; $i <= 60; $i++) {
    $ic->execute([$i % 3 ? $n1 : $n2, "Cliente Ñ$i", $i % 7 ? "Pérez $i" : null, "9000000$i", $i % 11 ? 1 : 0]);
    $c = (int)$pdo->lastInsertId();
    for ($k = mt_rand(0, 9); $k > 0; $k--) $if->execute([$c, sprintf('2026-%02d-%02d', mt_rand(1, 12), mt_rand(1, 28)), mt_rand(100, 90000) + ($k % 4 ? 0 : 0.5), "Compra «{$k}» 'comillas'"]);
    for ($k = mt_rand(0, 6); $k > 0; $k--) $ia->execute([$c, sprintf('2026-%02d-%02d', mt_rand(1, 12), mt_rand(1, 28)), mt_rand(100, 40000), "Abono $k"]);
}
foreach (["documentos/facturas/act-uno/2026/12/x.pdf" => '%PDF-1.4 prueba', 'uploads/precios_fv/foto.webp' => 'imagen', 'logs/app.log' => 'registro'] as $a => $t) {
    @mkdir(dirname("$dir/$a"), 0777, true);
    file_put_contents("$dir/$a", $t);
}
$archivos = fn() => array_map('md5_file', array_map(fn($a) => "$dir/$a", ['config.php', 'documentos/facturas/act-uno/2026/12/x.pdf', 'uploads/precios_fv/foto.webp']));

$antes = foto($pdo); $saldos = $pdo->query(SALDOS)->fetchAll(PDO::FETCH_ASSOC); $arch = $archivos();
$total = array_sum(array_column($saldos, 'fiado')) - array_sum(array_column($saldos, 'abonado'));

// --- 3. Extraer el ZIP nuevo encima ---
$z = new ZipArchive(); $z->open($zipNuevo);
$nombres = [];
for ($i = 0; $i < $z->numFiles; $i++) $nombres[] = $z->getNameIndex($i);
ok('el ZIP no trae config, claves, datos ni pruebas', !preg_grep('#^config\.(ejemplo\.)?php$|\.env|\.git/|\.md$|prueba|smoke|\.log$|\.pdf$|instala|propuestas|maqueta#i', $nombres));
$z->extractTo($dir); $z->close();
ok('config.php y archivos guardados intactos tras extraer', $archivos() === $arch);

// --- 4. Entre la extracción y la migración ---
$admin = new Nav($base);
ok('entra con código nuevo y base antigua', $admin->pedir('login.php', ['email' => 'act-admin@prueba.test', 'clave' => 'prueba-act'])[0] === 302);
$tk = $admin->token('migrar.php');
ok('migrar.php muestra su confirmación', $tk !== '');
ok('migrar.php rechaza sin token', $admin->pedir('migrar.php', ['x' => 1])[0] === 403);

// --- 5. Migrar dos veces ---
[$cod, $salida] = $admin->pedir('migrar.php', ['_token' => $tk]);
ok('migrar.php termina', $cod === 200 && str_contains($salida, 'Listo. Migraciones aplicadas.'), substr($salida, -600));
ok('sin avisos de PHP', !preg_match('/Warning|Notice|Deprecated|Fatal|SQLSTATE/', $salida), $salida);
$columnas = [];   // las columnas antiguas que siguen existiendo
foreach ($antes['col'] as $t => $cols) {
    $hoy = $pdo->query("SHOW TABLES LIKE '$t'")->fetch() ? $pdo->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN) : [];
    ok("se conserva la tabla $t", $hoy !== []);
    if ($perdidas = array_diff($cols, $hoy)) echo "  nota: $t ya no tiene ", implode(', ', $perdidas), "\n";
    if ($hoy) $columnas[$t] = array_values(array_intersect($cols, $hoy));
}
$d1 = foto($pdo, $columnas);
foreach ($columnas as $t => $cols) {
    if ($cols !== $antes['col'][$t]) { ok("$t: mismas filas", $d1['n'][$t] === $antes['n'][$t]); continue; }
    if ($d1['h'][$t] === $antes['h'][$t]) { ok($t, true); continue; }
    $critica = in_array($t, ['clientes', 'fiados', 'abonos', 'usuarios', 'usuario_negocio', 'negocios', 'ventas', 'venta_items', 'caja_sesiones', 'cortes', 'facturas'], true);
    ok("$t: contenido idéntico", !$critica, "(filas {$antes['n'][$t]} -> {$d1['n'][$t]})");
    if (!$critica) echo "  nota: $t cambió ({$antes['n'][$t]} -> {$d1['n'][$t]} filas)\n";
}
ok('saldo de cada cliente idéntico', $pdo->query(SALDOS)->fetchAll(PDO::FETCH_ASSOC) === $saldos);
$f1 = foto($pdo);
[$cod, $salida] = $admin->pedir('migrar.php', ['_token' => $admin->token('migrar.php')]);
ok('segunda vez termina', $cod === 200 && str_contains($salida, 'Listo.'));
ok('segunda vez no cambia nada', foto($pdo) === $f1, json_encode(array_keys(array_diff_assoc(foto($pdo)['h'], $f1['h']))));
ok('archivos intactos tras migrar', $archivos() === $arch);

// --- 6. Esquema igual al de una instalación nueva ---
$srv->exec("DROP DATABASE IF EXISTS {$id}_n"); $srv->exec("CREATE DATABASE {$id}_n CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$nueva = new PDO("mysql:host=127.0.0.1;dbname={$id}_n;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
ejecutar_sql($nueva, (string)file_get_contents("$dir/lib/esquema.sql"));
$cols = fn(string $b) => $srv->query("SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME) c, CONCAT_WS(' ',COLUMN_TYPE,IS_NULLABLE,COALESCE(COLUMN_DEFAULT,'-')) d FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$b' ORDER BY 1")->fetchAll(PDO::FETCH_KEY_PAIR);
[$a, $b] = [$cols($id), $cols("{$id}_n")];
$srv->exec("DROP DATABASE {$id}_n");
ok('no falta ninguna columna', !array_diff_key($b, $a), implode(', ', array_keys(array_diff_key($b, $a))));
if ($x = array_diff_key($a, $b)) echo '  nota: sobran ', implode(', ', array_keys($x)), "\n";
if ($x = array_diff_assoc(array_intersect_key($b, $a), $a)) foreach ($x as $k => $v) echo "  nota: $k es «{$a[$k]}» y en una nueva «{$v}»\n";

// --- 7. El sistema funcionando ---
$rutas = ['home.php', 'fiados.php', 'panel_facturas.php', 'ingresos.php', 'gastos.php', 'productos.php', 'producto_form.php', 'inventario.php', 'compras.php',
    'negocios.php', 'negocio_form.php', 'usuarios.php', 'reportes.php', 'configuracion.php', 'configuracion_info.php', 'configuracion_ia.php', 'configuracion_respaldos.php',
    'configuracion_auditoria.php', 'herramientas.php', 'herramienta_productos.php', 'proveedores.php', 'promociones.php', 'avisos.php', 'reposicion.php',
    'asistencia_planilla.php', 'trabajadores.php', 'caja.php', 'precios_fv.php?accion=listar'];
$vend = new Nav($base);
ok('entra la vendedora', $vend->pedir('login.php', ['email' => 'act-vende@prueba.test', 'clave' => 'prueba-act'])[0] === 302);
foreach ($rutas as $r) {
    [$c, $t] = $admin->pedir($r);
    ok("admin $r", $c === 200 && !preg_match('/<b>(Warning|Notice|Deprecated|Fatal error)|SQLSTATE/', $t), "($c)");
    [$c, $t] = $vend->pedir($r);
    ok("vendedora $r", in_array($c, [200, 302], true) && !preg_match('/<b>(Warning|Notice|Deprecated|Fatal error)|SQLSTATE/', $t), "($c)");
}
foreach (['usuarios.php', 'negocios.php', 'configuracion.php', 'ingresos.php', 'proveedores.php'] as $r) ok("vendedora sin acceso a $r", $vend->pedir($r)[0] === 302);
ok('vendedora no puede migrar', $vend->pedir('migrar.php')[0] === 403);
$cli = (int)$pdo->query("SELECT cliente_id FROM fiados LIMIT 1")->fetchColumn();
ok('ficha de cliente', $admin->pedir("cliente.php?id=$cli")[0] === 200);
$tk = $admin->token("cliente.php?id=$cli");
$n = (int)$pdo->query("SELECT COUNT(*) FROM abonos")->fetchColumn();
$admin->pedir("cliente.php?id=$cli", ['accion' => 'nuevo_abono', 'fecha' => date('Y-m-d'), 'monto' => '1.000', 'texto' => 'sin token']);
ok('un abono sin token no se guarda', (int)$pdo->query("SELECT COUNT(*) FROM abonos")->fetchColumn() === $n);
$admin->pedir("cliente.php?id=$cli", ['_token' => $tk, 'accion' => 'nuevo_abono', 'fecha' => date('Y-m-d'), 'monto' => '1.000', 'texto' => 'con token']);
ok('un abono con token sí se guarda', (int)$pdo->query("SELECT COUNT(*) FROM abonos")->fetchColumn() === $n + 1);
ok('muestra la versión nueva', (bool)preg_match('/' . preg_quote((string)preg_replace('/.*_v|\.zip$/', '', basename($zipNuevo)), '/') . '/', $admin->pedir('configuracion_info.php')[1]));
$anon = new Nav($base);
foreach (['home.php', 'fiados.php', 'pos_api.php', "cliente.php?id=$cli"] as $r) ok("sin sesión no se ve $r", in_array($anon->pedir($r)[0], [302, 401, 403], true));
foreach (['config.php', 'lib/esquema.sql', 'logs/app.log', 'documentos/facturas/act-uno/2026/12/x.pdf', 'scripts/respaldo_pdfs.php', '_privado/.gitkeep', '.htaccess'] as $r) ok("bloqueado $r", $anon->pedir($r)[0] === 403, '(' . $anon->pedir($r)[0] . ')');
foreach (['assets/estilo.css', 'assets/pos-cobrar.js', 'sw.js', 'manifest.webmanifest', 'uploads/precios_fv/foto.webp'] as $r) ok("se sirve $r", $anon->pedir($r)[0] === 200);
$log = (string)@file_get_contents("$dir/logs/app.log");
// La clave de IA de un respaldo ajeno no se puede leer aquí: se anota y no es una falla.
$log = trim((string)preg_replace('/^.*Clave de IA ilegible.*$/m', '', substr($log, 8)));
ok('sin errores en el registro', $log === '', substr($log, 0, 600));

// --- 8. Volver al código antiguo con la base ya actualizada ---
$ant = $pdo->query(SALDOS)->fetchAll(PDO::FETCH_ASSOC);
$z = new ZipArchive(); $z->open($tar); $z->extractTo($dir); $z->close(); unlink($tar);
file_put_contents("$dir/logs/app.log", '');
$viejo = new Nav($base);
ok('volver atrás: entra', $viejo->pedir('login.php', ['email' => 'act-admin@prueba.test', 'clave' => 'prueba-act'])[0] === 302);
foreach (['home.php', 'fiados.php', "cliente.php?id=$cli", 'panel_facturas.php', 'ingresos.php', 'productos.php', 'caja.php', 'usuarios.php', 'negocios.php'] as $r) {
    [$c, $t] = $viejo->pedir($r);
    ok("volver atrás: $r", $c === 200 && !preg_match('/<b>(Warning|Notice|Deprecated|Fatal error)|SQLSTATE/', $t), "($c)");
}
$n++;
$viejo->pedir("cliente.php?id=$cli", ['_token' => $viejo->token("cliente.php?id=$cli"), 'accion' => 'nuevo_abono', 'fecha' => date('Y-m-d'), 'monto' => '500', 'texto' => 'código antiguo']);
ok('volver atrás: registra un abono', (int)$pdo->query("SELECT COUNT(*) FROM abonos")->fetchColumn() === $n + 1);
$pdo->exec("DELETE FROM abonos ORDER BY id DESC LIMIT 1");
ok('volver atrás: saldos iguales', $pdo->query(SALDOS)->fetchAll(PDO::FETCH_ASSOC) === $ant);
$log = trim((string)file_get_contents("$dir/logs/app.log"));
ok('volver atrás: sin errores', $log === '' , substr($log, 0, 600));

printf("%s: %d bien, %d mal · %d clientes · saldo total \$%s\n", $id, $bien, $mal, count($saldos), number_format($total, 2, ',', '.'));
exit($mal ? 1 : 0);
