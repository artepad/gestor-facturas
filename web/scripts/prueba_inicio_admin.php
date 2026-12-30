<?php
/**
 * Prueba del Inicio de administradores (ver web/CLAUDE.md, "Inicio del administrador").
 * No toca datos reales: arma en la carpeta temporal una copia de Minimark con su propia
 * base (mm_prueba_inicio) y una hora fija, y al terminar borra todo.
 *
 *   php scripts/prueba_inicio_admin.php            cálculos, avisos y permisos
 *   php scripts/prueba_inicio_admin.php --volumen  solo mide tiempos con 300.000 ventas (usa otra
 *                                                  copia: se puede correr a la vez)
 *   php scripts/prueba_inicio_admin.php --servir   además deja la copia abierta, con datos
 *                                                  ficticios de dos años, para mirarla en el
 *                                                  navegador (hasta crear el archivo "parar")
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
define('VOLUMEN', in_array('--volumen', $argv, true));
const BD_PRUEBA = VOLUMEN ? 'mm_prueba_inicio_volumen' : 'mm_prueba_inicio';
const PUERTO = VOLUMEN ? 8796 : 8795;
const AHORA = '2026-12-30 15:42:00';   // miércoles
date_default_timezone_set('America/Santiago');
$web = dirname(__DIR__);
$tmp = str_replace('\\', '/', sys_get_temp_dir()) . '/minimark_prueba_inicio' . (VOLUMEN ? '_volumen' : '');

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
copy("$web/index.php", "$tmp/index.php");
foreach (['documentos/facturas', 'logs', 'sesiones'] as $c) mkdir("$tmp/$c", 0755, true);
file_put_contents("$tmp/config.php", '<?php return ' . var_export([
    'db' => ['nombre' => BD_PRUEBA] + $db, 'setup_key' => 'prueba', 'clave_cifrado' => base64_encode(random_bytes(32)), 'carpeta_pdf' => "$tmp/documentos/facturas",
], true) . ';');
// La hora de la copia es la de ahora.txt: permite probar medianoche, Año Nuevo y horas sueltas.
$m = "$tmp/app/Models/InicioAdmin.php";
file_put_contents($m, str_replace('$ahora ??= time();', '$ahora ??= strtotime(file_get_contents(dirname(__DIR__, 2) . "/ahora.txt"));', file_get_contents($m), $n));
if ($n !== 1) exit("No se pudo fijar la hora de la copia. No se prueba nada.\n");
file_put_contents("$tmp/ahora.txt", AHORA);
file_put_contents("$tmp/router.php", '<?php $f = __DIR__ . parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
if (is_file($f) && str_contains($f, "/assets/")) return false; ini_set("session.save_path", __DIR__ . "/sesiones"); require __DIR__ . "/index.php";');

$pdo = new PDO("mysql:host={$db['host']};charset=utf8mb4", $db['usuario'], $db['clave'],
    [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA . '; CREATE DATABASE ' . BD_PRUEBA . ' CHARACTER SET utf8mb4; USE ' . BD_PRUEBA);
$s = $pdo->query(file_get_contents("$web/lib/esquema.sql"));
while ($s->nextRowset());
$s = null;

/** Inserta una fila y devuelve su id. */
function fila(string $tabla, array $d): int
{
    global $pdo;
    $pdo->prepare("INSERT INTO $tabla (" . implode(',', array_keys($d)) . ') VALUES (' . implode(',', array_fill(0, count($d), '?')) . ')')->execute(array_values($d));
    return (int)$pdo->lastInsertId();
}
function uuid(): string { return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4)); }
function venta(int $negocio, string $fecha, float $total, array $mas = []): int
{
    return fila('ventas', $mas + ['uuid' => uuid(), 'negocio_id' => $negocio, 'fecha' => $fecha, 'subtotal' => $total, 'total' => $total, 'estado' => 'completada']);
}
function factura(int $negocio, string $fecha, float $total, array $mas = []): int
{
    return fila('facturas', $mas + ['uuid_local' => uuid(), 'negocio_id' => $negocio, 'proveedor' => 'Distribuidora Ejemplo', 'numero_factura' => (string)random_int(1000, 99999), 'fecha' => $fecha, 'total' => $total, 'confianza' => 0.95, 'origen' => 'web']);
}
function gasto(int $negocio, string $fecha, float $monto): int
{
    return fila('gastos', ['negocio_id' => $negocio, 'categoria_id' => 1, 'fecha' => $fecha, 'monto' => $monto]);
}

fila('proveedores', ['id' => 1, 'nombre' => 'Proveedor Prueba']);
$clave = password_hash('prueba123', PASSWORD_BCRYPT, ['cost' => 4]);
foreach ([[1, 'admin', 'Admin Prueba', 'admin'], [2, 'vendedora', 'Camila Soto', 'vendedor'], [3, 'otra', 'Rosa Díaz', 'vendedor'], [4, 'representante', 'Rep Prueba', 'representante']] as [$id, $c, $nombre, $rol]) {
    fila('usuarios', ['id' => $id, 'email' => "$c@prueba.test", 'password_hash' => $clave, 'nombre' => $nombre, 'rol' => $rol, 'proveedor_id' => $rol === 'representante' ? 1 : null]);
}
foreach ([[1, 'uno', 'Local Uno', '#3498db', 1], [2, 'dos', 'Local Dos', '#e67e22', 1], [3, 'tres', 'Local Cerrado', '#27ae60', 0]] as [$id, $slug, $nombre, $color, $activo]) {
    fila('negocios', compact('id', 'slug', 'nombre', 'color', 'activo'));
}
$pdo->exec('INSERT INTO usuario_negocio (usuario_id, negocio_id) VALUES (2, 1), (3, 2)');
$pdo->exec("INSERT INTO trabajadores (id, usuario_id) VALUES (1, 2), (2, 3)");

$proceso = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . PUERTO, '-t', $tmp, "$tmp/router.php"],
    [['file', 'php://stdin', 'r'], ['file', "$tmp/logs/servidor.log", 'w'], ['file', "$tmp/logs/servidor.log", 'a']], $tubos, $tmp);
register_shutdown_function(function () use (&$proceso, &$pdo, $tmp) {
    proc_terminate($proceso); proc_close($proceso);
    $pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA);
    chdir(sys_get_temp_dir());
    for ($i = 0; $i < 20 && file_exists($tmp); $i++) { borrar($tmp); usleep(200000); clearstatcache(); }
    if (file_exists($tmp)) echo "Quedó sin borrar $tmp\n";
});
for ($i = 0; $i < 50 && !($c = @fsockopen('127.0.0.1', PUERTO, $en, $em, 0.2)); $i++) usleep(100000);
if (!$c) exit("No partió el servidor de prueba.\n");
fclose($c);

final class Navegador
{
    private $c;
    public function __construct(?string $usuario = null)
    {
        $this->c = curl_init();
        curl_setopt_array($this->c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => false]);
        if ($usuario) $this->pedir('/login.php', ['email' => "$usuario@prueba.test", 'clave' => 'prueba123']);
    }
    public function pedir(string $ruta, ?array $post = null): array
    {
        curl_setopt_array($this->c, [CURLOPT_URL => 'http://127.0.0.1:' . PUERTO . $ruta, CURLOPT_POST => $post !== null] + ($post !== null ? [CURLOPT_POSTFIELDS => http_build_query($post)] : [CURLOPT_HTTPGET => true]));
        $r = (string)curl_exec($this->c);
        return [curl_getinfo($this->c, CURLINFO_HTTP_CODE), $r, curl_getinfo($this->c, CURLINFO_TOTAL_TIME), curl_getinfo($this->c, CURLINFO_REDIRECT_URL)];
    }
    public function datos(int $anio = 0): array { return json_decode($this->pedir("/home_datos.php?anio=$anio")[1], true) ?: []; }
}
$bien = $mal = 0;
function ok(string $que, $esperado, $real): void
{
    global $bien, $mal;
    if ($esperado === $real) { $bien++; echo "  ok   $que\n"; return; }
    $mal++; echo "  MAL  $que\n       esperado " . json_encode($esperado, JSON_UNESCAPED_UNICODE) . "\n       real     " . json_encode($real, JSON_UNESCAPED_UNICODE) . "\n";
}
$aviso = fn(array $d, string $id) => array_values(array_filter($d['avisos'], fn($a) => $a['id'] === $id))[0] ?? null;
$hora = fn(string $h) => file_put_contents("$tmp/ahora.txt", $h);

$admin = new Navegador('admin');
if (VOLUMEN) {
    echo "Rendimiento\n";
    $pdo->exec("INSERT INTO ventas (uuid, negocio_id, fecha, subtotal, total, estado) SELECT UUID(), 1 + seq % 2, '2025-01-02 08:00:00' + INTERVAL seq * 209 SECOND, 1000, 1000, 'completada' FROM seq_1_to_300000");
    $pdo->query('ANALYZE TABLE ventas')->fetchAll();
    $admin->datos(); $t = [];
    for ($i = 0; $i < 9; $i++) $t[] = $admin->pedir('/home_datos.php')[2];
    sort($t);
    printf("  300.000 ventas: %d ms (mediana), %d KB de datos, %d KB la página\n", $t[4] * 1000, strlen($admin->pedir('/home_datos.php')[1]) / 1024, strlen($admin->pedir('/home.php')[1]) / 1024);
    ok('responde en menos de 1,5 segundos', true, $t[4] < 1.5);
    foreach (['dos años por día' => "SELECT negocio_id, DATE(fecha) d, SUM(total), COUNT(*) FROM ventas WHERE negocio_id IN (1,2) AND fecha >= '2025-01-01' AND fecha < '2026-12-31' AND estado = 'completada' GROUP BY negocio_id, DATE(fecha)",
              'un día' => "SELECT negocio_id, SUM(total), COUNT(*) FROM ventas WHERE negocio_id IN (1,2) AND fecha >= '2026-12-23' AND fecha < '2026-12-24' AND estado = 'completada' GROUP BY negocio_id"] as $que => $q) {
        $x = microtime(true); $pdo->query($q)->fetchAll(); $x = (microtime(true) - $x) * 1000;
        $e = $pdo->query("EXPLAIN $q")->fetch();
        printf("  %s: %d ms, %s, índice %s, %s filas\n", $que, $x, $e['type'], $e['key'] ?? 'ninguno', $e['rows']);
    }
    echo "\n$bien bien, $mal mal\n";
    exit($mal ? 1 : 0);
}
echo "Sin datos\n";
$d = $admin->datos();
ok('sin movimientos: solo el año actual', [2026], $d['anios'] ?? null);
ok('sin movimientos: sin días ni avisos', [0, 3, []], [array_sum(array_map('count', $d['dias'])), count($d['dias']), $d['avisos']]);

// ---------- Un caso armado a mano, con montos que delatan cualquier suma de más ----------
$ses = fn(int $n, string $caja, string $abre, ?string $cierra = null, int $u = 2) => fila('caja_sesiones', ['uuid' => uuid(), 'negocio_id' => $n, 'caja' => $caja, 'usuario_apertura' => $u, 'abierto_en' => $abre, 'cerrado_en' => $cierra, 'estado' => $cierra ? 'cerrada' : 'abierta']);
$cerrada = $ses(1, 'Caja 1', '2026-12-30 08:05:00', '2026-12-30 13:00:00');
$abierta = $ses(1, 'Caja 1', '2026-12-30 13:10:00');
$vieja = $ses(2, 'Caja 2', '2026-12-29 08:00:00', null, 3);
venta(1, '2026-12-30 00:00:00', 20);
venta(1, '2026-12-30 10:00:00', 1000, ['caja_sesion_id' => $cerrada]);
venta(1, '2026-12-30 14:00:00', 2000, ['caja_sesion_id' => $abierta]);
venta(1, '2026-12-30 15:00:00', 500, ['caja_sesion_id' => $abierta, 'subtotal' => 900]);            // con devolución parcial
venta(1, '2026-12-30 11:00:00', 8000, ['estado' => 'anulada']);
venta(1, '2026-12-29 23:59:59', 10);
$fuera = venta(1, '2026-12-29 22:00:00', 4000);                                                       // regularizada hoy, vendida ayer
fila('ventas_fuera_cierre', ['venta_id' => $fuera, 'negocio_id' => 1, 'efectivo' => 3000, 'regularizada_en' => '2026-12-30 09:00:00', 'regularizada_nombre' => 'Admin Prueba', 'conciliacion' => 'pendiente']);
$pend = fn(?int $n, string $tipo, int $monto) => fila('ventas_revision', ['uuid' => uuid(), 'negocio_id' => $n, 'motivo' => 'prueba', 'tipo' => $tipo, 'estado' => 'pendiente',
    'payload' => json_encode(['creado_en' => '2026-12-30T12:15:00-03:00', 'pagos' => [['medio' => 'efectivo', 'monto' => $monto]]])]);
$pend(1, 'bloqueada', 16000); $pend(1, 'bloqueada', 1000); $pend(null, 'bloqueada', 700); $pend(1, 'diferencia', 2000);
$corte = fila('cortes', ['negocio_id' => 1, 'cerrado_en' => '2026-12-30 13:00:00', 'ventas_totales' => 1020]);
$pdo->exec("UPDATE caja_sesiones SET corte_id = $corte WHERE id = $cerrada");
$correo = fila('correos_corte', ['negocio_id' => 1, 'message_id' => 'x', 'estado' => 'error']);        // historia de Eleventa
fila('cortes', ['negocio_id' => 1, 'correo_id' => $correo, 'cerrado_en' => '2026-12-30 09:00:00', 'ventas_totales' => 32000]);
fila('cortes', ['negocio_id' => 1, 'correo_id' => $correo, 'cerrado_en' => '2024-03-10 21:00:00', 'ventas_totales' => 32000]);
venta(1, '2026-12-23 09:00:00', 1000);
venta(1, '2026-12-23 15:42:00', 5);
venta(1, '2026-12-23 15:42:01', 7);
venta(1, '2026-12-23 20:00:00', 5000);
venta(2, '2026-12-30 08:30:00', 10000);
venta(3, '2026-12-30 08:30:00', 999999);                                                             // negocio inactivo
venta(1, '2025-12-31 23:30:00', 60);
venta(1, '2026-01-01 00:10:00', 70);
venta(1, '2025-12-30 15:00:00', 80);
venta(1, '2025-12-30 19:00:00', 90);
$f = factura(1, '2026-12-30', 700);
factura(1, '2026-12-30', 64000, ['eliminada_en' => '2026-12-30 10:00:00']);
factura(1, '2026-12-23', 900);
$dudosa = factura(2, '2026-12-28', 1100, ['confianza' => 0.5]);
fila('compras', ['negocio_id' => 1, 'factura_id' => $f, 'fecha' => '2026-12-30', 'total' => 700]);     // la misma mercadería, en Compras
gasto(1, '2026-12-30', 300);
gasto(1, '2026-12-23', 200);

echo "Cálculos\n";
$d = $admin->datos();
$dia = fn($n, $f) => $d['dias'][$n][$f] ?? null;
ok('hoy: caja abierta, cerrada, devolución; sin anuladas, pendientes, cortes ni Eleventa', [3520, 700, 300, 4], $dia(1, '2026-12-30'));
ok('fuera de cierre: cuenta el día en que se vendió', [4010, 0, 0, 2], $dia(1, '2026-12-29'));
ok('una sola vez la factura que también está en Compras', 700, $dia(1, '2026-12-30')[1]);
ok('factura eliminada no cuenta; la dudosa sí', [0, 1100, 0, 0], $dia(2, '2026-12-28'));
ok('otro negocio, sin mezclarse', [10000, 0, 0, 1], $dia(2, '2026-12-30'));
ok('hace 7 días, día completo', [6012, 900, 200, 4], $dia(1, '2026-12-23'));
ok('hace 7 días, hasta esta misma hora', [1005, 2], $d['parcial']['2026-12-23'][1] ?? null);
ok('hace un año, hasta esta misma hora', [80, 1], $d['parcial']['2025-12-30'][1] ?? null);
ok('comparación también con el mes anterior', ['2026-12-23', '2026-11-30', '2025-12-30'], array_keys($d['parcial']));
ok('por hora, según la hora real', ['0' => [20, 1], '10' => [1000, 1], '14' => [2000, 1], '15' => [500, 1]], $d['horas']['2026-12-30'][1] ?? null);
ok('la suma por hora calza con el día', 3520, array_sum(array_column($d['horas']['2026-12-30'][1], 0)));
ok('años con operaciones propias (2024 era solo Eleventa)', [2026, 2025], $d['anios']);
ok('el cambio de año separa las ventas', [60, 70], [$dia(1, '2025-12-31')[0], $dia(1, '2026-01-01')[0]]);
ok('inactivo: marcado aparte', [1 => true, 2 => true, 3 => false], (function ($l) { ksort($l); return $l; })(array_column($d['negocios'], 'activo', 'id')));
$d25 = $admin->datos(2025);
ok('año anterior completo + el presente', [2025, '2025-12-31', 60, 3520], [$d25['anio'], $d25['ref'], $d25['dias'][1]['2025-12-31'][0] ?? null, $d25['dias'][1]['2026-12-30'][0] ?? null]);
ok('año inexistente: vuelve al actual', 2026, $admin->datos(1999)['anio']);

echo "Pagar una factura por transferencia no agrega nada\n";
$antes = $admin->datos()['dias'];
ok('registrar la factura no crea un gasto', 0, (int)$pdo->query("SELECT COUNT(*) FROM gastos WHERE monto = 700")->fetchColumn());
fila('gastos', ['negocio_id' => 1, 'categoria_id' => 1, 'fecha' => '2026-12-22', 'monto' => 40]);
$despues = $admin->datos()['dias'];
ok('un gasto operacional solo cambia los gastos', [0, 0, 40, 0], $despues[1]['2026-12-22'] ?? null);
unset($despues[1]['2026-12-22']);
ok('y no altera ningún otro día', $antes, $despues);

echo "Presente y avisos\n";
fila('jornadas_trabajador', ['uuid' => uuid(), 'trabajador_id' => 1, 'negocio_id' => 1, 'abierta_en' => '2026-12-30 07:55:00', 'estado' => 'abierta']);
fila('jornadas_trabajador', ['uuid' => uuid(), 'trabajador_id' => 2, 'negocio_id' => 2, 'abierta_en' => '2026-12-29 08:00:00', 'estado' => 'abierta']);
fila('correcciones_asistencia', ['trabajador_id' => 1, 'fecha' => '2026-12-28', 'tipo_solicitud' => 'marcacion_olvidada', 'valor_propuesto' => json_encode(['negocio_id' => 1]), 'motivo' => 'x', 'estado' => 'pendiente']);
$cli = fila('clientes', ['negocio_id' => 1, 'nombre' => 'Ana', 'apellido' => 'Rojas']);
fila('fiados', ['cliente_id' => $cli, 'fecha' => '2026-12-01', 'monto' => 9000]); fila('abonos', ['cliente_id' => $cli, 'fecha' => '2026-12-05', 'monto' => 2500]);
$baja = fila('clientes', ['negocio_id' => 1, 'nombre' => 'De baja', 'activo' => 0]); fila('fiados', ['cliente_id' => $baja, 'fecha' => '2026-12-01', 'monto' => 77]);
foreach (['pendiente', 'enviado'] as $estado) {
    $r = fila('reposicion_solicitudes', ['negocio_solicitante_id' => 1, 'negocio_entrega_id' => 2, 'estado' => $estado]);
    fila('reposicion_items', ['solicitud_id' => $r, 'nombre' => 'Producto', 'cantidad_solicitada' => 2]);
}
$d = $admin->datos();
$n = array_column($d['negocios'], null, 'id');
ok('abierto desde la primera caja del día', ['las 08:05', ['Caja 1']], [$n[1]['desde'], $n[1]['cajas']]);
ok('caja de otro día: con su fecha', 'el 29 dic.', $n[2]['desde']);
ok('personal en turno con su caja', [['Camila Soto', 'las 07:55', 'Caja 1']], array_map(fn($p) => [$p['nombre'], $p['desde'], $p['caja']], $n[1]['equipo']));
$a = $aviso($d, "caja$vieja");
ok('caja abierta hace más de 16 horas', ['Caja abierta hace 31 horas', 'Caja 2', 2], [$a['nombre'] ?? '', $a['sub'] ?? '', $a['negocio'] ?? 0]);
ok('la caja de hoy no se avisa', null, $aviso($d, "caja$abierta"));
ok('ventas por regularizar', ['2 ventas por regularizar', '$17.000'], [$aviso($d, 'rev1')['nombre'] ?? '', $aviso($d, 'rev1')['sub'] ?? '']);
ok('venta sin negocio asociado', ['Venta por regularizar', '$700'], [$aviso($d, 'rev0')['nombre'] ?? '', $aviso($d, 'rev0')['sub'] ?? '']);
ok('venta con diferencias, aparte', 'Venta con diferencias', $aviso($d, 'dif1')['nombre'] ?? '');
ok('efectivo por conciliar', '$3.000', $aviso($d, 'efe1')['sub'] ?? '');
ok('corrección de asistencia', '1 solicitud', $aviso($d, 'cor1')['sub'] ?? '');
ok('reposición por preparar y por recibir', ['Reposición por preparar', 'Reposición por recibir'], [$aviso($d, 'pre2')['nombre'] ?? '', $aviso($d, 'rec1')['nombre'] ?? '']);
ok('factura por revisar', 'Factura por revisar', $aviso($d, 'fac2')['nombre'] ?? '');
ok('fiados: saldo de clientes activos', ['1 cliente con deuda', '$6.500'], [$aviso($d, 'deu1')['nombre'] ?? '', $aviso($d, 'deu1')['sub'] ?? '']);
ok('jornada sin cerrar', 'Rosa Díaz', array_values(array_filter($d['avisos'], fn($a) => $a['nombre'] === 'Jornada sin cerrar'))[0]['sub'] ?? '');
ok('ningún aviso de correos de Eleventa', false, str_contains(json_encode($d['avisos']), 'orreo'));
$roto = [];
foreach ($d['avisos'] as $a) if ($admin->pedir('/' . $a['url'])[0] !== 200) $roto[] = $a['url'];
ok('cada aviso abre su pantalla', [], $roto);

echo "Medianoche, fin de mes y Año Nuevo\n";
$hora('2027-01-01 00:05:00');
$d = $admin->datos();
ok('Año Nuevo: pasa solo al año nuevo', [2027, '2027-01-01', [2027, 2026, 2025]], [$d['anio'], $d['ref'], $d['anios']]);
$hora('2026-03-31 12:00:00');
ok('31 de marzo: no compara contra un 31 de febrero', ['2026-03-24', '2025-03-31'], array_keys($admin->datos()['parcial']));
$hora('2028-02-29 12:00:00');
ok('29 de febrero: no inventa el del año anterior', ['2028-02-22', '2028-01-29'], array_keys($admin->datos()['parcial']));
$hora(AHORA);

echo "Permisos\n";
$anonimo = new Navegador();
ok('sin sesión: 401', 401, $anonimo->pedir('/home_datos.php')[0]);
$v = new Navegador('vendedora');
[$http, $r] = $v->pedir('/home_datos.php');
ok('vendedora: 403 y ningún dato', [403, false], [$http, str_contains($r, 'dias')]);
[$http, $r] = $v->pedir('/home.php');
ok('vendedora: conserva su Inicio', [200, false], [$http, str_contains($r, 'inicio-admin')]);
$rep = new Navegador('representante');
ok('representante: 403', 403, $rep->pedir('/home_datos.php')[0]);
ok('representante: a su portal', true, str_contains((string)$rep->pedir('/home.php')[3], 'portal_proveedor.php'));
[$http, $r] = $admin->pedir('/home.php');
ok('administrador: página completa', [200, true, false], [$http, str_contains($r, 'id="datosInicio"'), str_contains($r, 'Warning:')]);
preg_match('~id="datosInicio">(.*?)</script>~s', $r, $x);
$emb = json_decode($x[1] ?? '', true) ?: [];
ok('la página trae los mismos datos que la actualización', $admin->datos(), array_diff_key($emb, ['nombre' => 1, 'usuario' => 1]));
$fila = fn() => $pdo->query('SELECT (SELECT COUNT(*) FROM ventas) v, (SELECT COUNT(*) FROM cortes) c, (SELECT SUM(ventas_totales) FROM cortes) t, (SELECT COUNT(*) FROM auditoria) a, (SELECT COUNT(*) FROM ventas_revision WHERE estado = "pendiente") p')->fetch();
$x = $fila(); $admin->datos(); $admin->datos(2025); $admin->pedir('/home.php');
ok('consultar el Inicio no escribe nada (cierres intactos)', $x, $fila());
$pdo->exec("UPDATE negocios SET nombre = '</script><b>x' WHERE id = 1");
[, $r] = $admin->pedir('/home.php');
ok('un nombre con código no rompe la página', false, str_contains($r, '</script><b>x'));
$pdo->exec("UPDATE negocios SET nombre = 'Local Uno' WHERE id = 1");
$pdo->exec('UPDATE negocios SET activo = 0');
ok('sin negocios activos: responde igual', [200, []], [$admin->pedir('/home_datos.php')[0], $admin->datos()['avisos'] ?? null]);
$pdo->exec('UPDATE negocios SET activo = 1 WHERE id < 3');

if (in_array('--servir', $argv, true)) {
    // ---------- Dos años ficticios, sin azar entre corridas ----------
    mt_srand(7);
    foreach (['ventas_fuera_cierre', 'ventas_revision', 'ventas', 'compras', 'facturas', 'gastos', 'cortes'] as $t) $pdo->exec("DELETE FROM $t");
    $pdo->beginTransaction();
    for ($t = strtotime('2025-01-02 12:00'); $t <= strtotime(AHORA); $t += 86400) {
        $f = date('Y-m-d', $t); $w = (int)date('w', $t);
        foreach ([1 => 1.35, 2 => 1] as $neg => $peso) {
            for ($i = 0, $n = (int)(($w === 0 || $w === 6 ? 17 : 11) * $peso); $i < $n; $i++) {
                $m = $f . sprintf(' %02d:%02d:%02d', mt_rand(8, 21), mt_rand(0, 59), mt_rand(0, 59));
                if ($m <= AHORA) venta($neg, $m, mt_rand(20, 560) * 50, ['estado' => mt_rand(1, 60) === 1 ? 'anulada' : 'completada']);
            }
            if (mt_rand(1, 4) === 1 || $f === '2026-12-30') factura($neg, $f, mt_rand(18, 160) * 1000);
            if (mt_rand(1, 9) === 1 || ($f === '2026-12-30' && $neg === 1)) gasto($neg, $f, mt_rand(8, 70) * 1000);
        }
    }
    $pdo->commit();
    $pend(1, 'bloqueada', 12990);
    $pdo->exec("UPDATE usuarios SET avatar = NULL; UPDATE negocios SET nombre = 'Almacén Central' WHERE id = 1; UPDATE negocios SET nombre = 'Las Palmas' WHERE id = 2; DELETE FROM negocios WHERE id = 3");
}
echo "\n$bien bien, $mal mal\n";

if (in_array('--servir', $argv, true)) {
    // Totales de cada período calculados aparte, directo en SQL, para contrastar la pantalla.
    $sql = function (string $desde, string $hasta, string $ids) use ($pdo): array {
        $dia = substr($hasta, 0, 10);
        return array_map('intval', array_values($pdo->query("SELECT
            (SELECT COALESCE(SUM(total),0) FROM ventas WHERE negocio_id IN ($ids) AND estado='completada' AND fecha BETWEEN '$desde 00:00:00' AND '$hasta') v,
            (SELECT COALESCE(SUM(total),0) FROM facturas WHERE negocio_id IN ($ids) AND eliminada_en IS NULL AND fecha BETWEEN '$desde' AND '$dia') c,
            (SELECT COALESCE(SUM(monto),0) FROM gastos WHERE negocio_id IN ($ids) AND fecha BETWEEN '$desde' AND '$dia') g")->fetch()));
    };
    $h = ' 15:42:00'; $x = ' 23:59:59'; $ref = [];
    $tramos = [2026 => [['2026-12-30', "2026-12-30$h", '2026-12-23', "2026-12-23$h"], ['2026-12-24', "2026-12-30$h", '2026-12-17', "2026-12-23$h"], ['2026-12-01', "2026-12-30$h", '2026-11-01', "2026-11-30$h"], ['2026-01-01', "2026-12-30$h", '2025-01-01', "2025-12-30$h"]],
               2025 => [['2025-12-31', "2025-12-31$x", '2025-12-24', "2025-12-24$x"], ['2025-12-25', "2025-12-31$x", '2025-12-18', "2025-12-24$x"], ['2025-12-01', "2025-12-31$x", '2025-11-01', "2025-11-30$x"], ['2025-01-01', "2025-12-31$x", '2024-01-01', "2024-12-31$x"]]];
    foreach ($tramos as $a => $ps) foreach ($ps as $p => [$d1, $h1, $d2, $h2]) foreach ([-1 => '1,2', 1 => '1', 2 => '2'] as $n => $ids) $ref[$a][$p][$n] = [$sql($d1, $h1, $ids), $sql($d2, $h2, $ids)];
    file_put_contents("$tmp/assets/referencia.json", json_encode($ref));
    echo "Abierto en http://127.0.0.1:" . PUERTO . "/  (admin@prueba.test). Para cerrarlo, crea $tmp/parar\n";
    while (!file_exists("$tmp/parar")) { sleep(1); clearstatcache(); }
}
exit($mal ? 1 : 0);
