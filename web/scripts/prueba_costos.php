<?php
/**
 * Prueba de costos, IVA y ganancia (ver web/CLAUDE.md, "Costos, IVA y ganancia"): ganancia del turno,
 * Excel, compras e inventario. No toca datos reales: crea una base propia y al terminar la borra.
 *
 *   php scripts/prueba_costos.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
const BD_PRUEBA = 'mm_prueba_costos';
date_default_timezone_set('America/Santiago');
$web = dirname(__DIR__);
$_SERVER['HTTP_HOST'] = 'localhost';
$db = (require "$web/config.php")['db'];
spl_autoload_register(function ($c) use ($web) {
    $f = $web . '/app/' . str_replace('\\', '/', substr($c, 4)) . '.php';
    if (str_starts_with($c, 'App\\') && is_file($f)) require $f;
});
foreach (['ui', 'auth', 'pos', 'productos'] as $l) require_once "$web/lib/$l.php";
$pdo = new PDO("mysql:host={$db['host']};charset=utf8mb4", $db['usuario'], $db['clave'],
    [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA . '; CREATE DATABASE ' . BD_PRUEBA . ' CHARACTER SET utf8mb4; USE ' . BD_PRUEBA);
register_shutdown_function(function () use (&$pdo) { $pdo->exec('DROP DATABASE IF EXISTS ' . BD_PRUEBA); });
$s = $pdo->query(file_get_contents("$web/lib/esquema.sql"));
while ($s->nextRowset());
$s = null;

$bien = $mal = 0;
function ok(string $n, mixed $esperado, mixed $real): void
{
    global $bien, $mal;
    $si = $esperado == $real && gettype($esperado) === gettype($real);
    $si ? $bien++ : $mal++;
    echo ($si ? '  ok   ' : '  MAL  ') . $n . ($si ? '' : "\n       esperado " . json_encode($esperado) . "\n       real     " . json_encode($real)) . "\n";
}
function falla(callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } }
function uno(string $sql): mixed { global $pdo; return $pdo->query($sql)->fetchColumn(); }

$pdo->exec("INSERT INTO usuarios (id, email, password_hash, nombre, rol) VALUES (1, 'a@prueba.test', 'x', 'Admin Prueba', 'admin')");
$pdo->exec("INSERT INTO negocios (id, slug, nombre, activo, control_stock) VALUES (1, 'uno', 'Local Uno', 1, 1)");
$pdo->exec("INSERT INTO productos (codigo, nombre, precio_costo, precio_venta, afecto_iva) VALUES
    ('A', 'Afecto', 1000, 1850, 1), ('N', 'Sin costo', NULL, 2000, 1), ('C', 'Costo cero', 0, 500, 1), ('X', 'Exento', 1000, 1850, 0)");
$u = ['id' => 1, 'nombre' => 'Admin Prueba', 'rol' => 'admin'];

$n = 0;
$abrir = function () use ($pdo, &$n): array {
    $n++;
    $pdo->exec("INSERT INTO caja_sesiones (uuid, negocio_id, caja, usuario_apertura, abierto_en, estado) VALUES (UUID(), 1, 'P$n', 1, NOW(), 'abierta')");
    return $pdo->query('SELECT * FROM caja_sesiones WHERE id = ' . $pdo->lastInsertId())->fetch();
};
$vender = function (array $s, array $lineas, array $pagos) use ($pdo, $u): array {
    $items = [];
    foreach ($lineas as [$cod, $cant]) {
        $p = $pdo->query("SELECT * FROM productos WHERE codigo = '$cod'")->fetch();
        $items[] = ['producto_id' => $p['id'], 'codigo' => $cod, 'nombre' => $p['nombre'], 'cantidad' => $cant,
                    'precio_unitario' => $p['precio_venta'], 'afecto_iva' => $p['afecto_iva']];
    }
    $pagos = array_map(fn($p) => ['medio' => $p[0], 'monto' => $p[1], 'condicion_tributaria' => $p[2] ?? null] + ($p[3] ?? []), $pagos);
    return registrar_venta($pdo, $u, $s, uno('SELECT UUID()'), $items, $pagos)['venta'];
};
// [ganancia, parcial, vendido sin costo] de un turno con una sola venta.
$turno = function (array $lineas, array $pagos) use ($abrir, $vender, $pdo): array {
    $s = $abrir(); $vender($s, $lineas, $pagos);
    $g = resumen_caja($pdo, (int)$s['id']);
    return [$g['ganancia'], $g['ganancia_parcial'], $g['ventas_sin_costo']];
};

echo "Ganancia del turno\n";
ok('afecta: $1.850 con costo neto $1.000 gana $554,62', [554.62, false, 0.0], $turno([['A', 1]], [['efectivo', 1850, 'afecta']]));
ok('completamente exenta: $850', [850.0, false, 0.0], $turno([['A', 1]], [['efectivo', 1850, 'exenta']]));
ok('mitad exenta y mitad afecta: se reparte', [702.31, false, 0.0], $turno([['A', 1]], [['efectivo', 925, 'exenta'], ['tarjeta', 925, 'afecta']]));
ok('dos pagos, los dos exentos: exenta', [850.0, false, 0.0], $turno([['A', 1]], [['efectivo', 1000, 'exenta'], ['tarjeta', 850, 'exenta']]));
ok('transferencia, producto afecto', [554.62, false, 0.0], $turno([['A', 1]], [['transferencia', 1850]]));
ok('transferencia, producto exento', [850.0, false, 0.0], $turno([['X', 1]], [['transferencia', 1850]]));
ok('con un producto sin costo: parcial, y no cuenta como ganancia', [554.62, true, 2000.0], $turno([['A', 1], ['N', 1]], [['efectivo', 3850, 'afecta']]));
ok('costo cero también es sin costo', [554.62, true, 500.0], $turno([['A', 1], ['C', 1]], [['efectivo', 2350, 'afecta']]));
ok('ninguno con costo: no disponible', [null, false, 2500.0], $turno([['N', 1], ['C', 1]], [['efectivo', 2500, 'afecta']]));
$s = $abrir();
ok('turno sin ventas: no disponible', [null, false, 0.0], array_values(ganancia_de_turno($pdo, (int)$s['id'])));

echo "Máquina, devolución, anulación y cierre\n";
$pdo->exec("INSERT INTO mp_point_orden (negocio_id, terminal_id, external_reference, monto, estado, medio, condicion_tributaria, idempotency_key, payment_id)
            VALUES (1, 'T1', 'ref1', 1850, 'aprobada', 'tarjeta', 'exenta', 'k1', 'pago1')");
$v = $vender($s, [['A', 1]], [['tarjeta', 1850, 'afecta', ['orden_id' => (int)$pdo->lastInsertId()]]]);
ok('manda la condición con que cobró la máquina', 'exenta', uno("SELECT condicion_tributaria FROM venta_pagos WHERE venta_id = {$v['id']}"));
ok('y su ganancia es la de una exenta', 850.0, resumen_caja($pdo, (int)$s['id'])['ganancia']);
$s = $abrir();
$v = $vender($s, [['A', 2], ['N', 1]], [['efectivo', 5700, 'afecta']]);
devolver_articulo_venta($pdo, $u, (int)uno("SELECT id FROM venta_items WHERE venta_id = {$v['id']} AND codigo = 'N'"));
$r = resumen_caja($pdo, (int)$s['id']);
ok('un artículo devuelto deja de contar', [1109.24, false, 3700.0], [$r['ganancia'], $r['ganancia_parcial'], $r['ventas_total']]);
$v2 = $vender($s, [['A', 1]], [['efectivo', 1850, 'afecta']]);
anular_venta($pdo, $u, (int)$v2['id'], 'prueba');
$r2 = resumen_caja($pdo, (int)$s['id']);
ok('una venta anulada tampoco cuenta', $r, $r2);
$pdo->exec("INSERT INTO cortes (negocio_id, caja, cerrado_en, ventas_totales, ganancia) VALUES (1, 'Antigua', '2026-01-01 20:00:00', 1850, 850)");
cerrar_caja($pdo, $u, (int)$s['id'], $r['efectivo_esperado']);
ok('el cierre guarda la ganancia correcta y las mismas ventas', ['1109.24', '3700.00', '0.00'],
    array_values($pdo->query('SELECT ganancia, ventas_totales, diferencia FROM cortes ORDER BY id DESC LIMIT 1')->fetch()));
ok('un cierre antiguo no se toca', '850.00', uno("SELECT ganancia FROM cortes WHERE caja = 'Antigua'"));

echo "Números escritos y Excel\n";
foreach ([['1290', 1290.0], ['$2.000', 2000.0], ['1.290,50', 1290.5], ['546,22', 546.22], ['546.22', 546.22], ['1,290', 1290.0], ['1,290.50', 1290.5],
          ['1.234.567', 1234567.0], ['0.500', 0.5], ['$ 2.000 ', 2000.0], ['$2.000.-', 2000.0], ['-500', null], ['', null], ['-', null], ['abc', null], ['1.2.3', null]] as [$t, $e]) {
    ok("«{$t}»", $e, numero_escrito($t));
}
ok('celda numérica 546.22', 546.22, _prod_precio('546.22', true, 2));
ok('celda numérica con ruido de Excel', 546.22, _prod_precio('546.22000000000003', true, 2));
ok('celda numérica 1.234 no son miles', 1.23, _prod_precio('1.234', true, 2));
ok('el precio de venta va en pesos', 991.0, _prod_precio('990.5', true));
$fila = ['codigo' => '7', 'nombre' => 'Vuelta', 'precio_costo' => '546.22', 'precio_venta' => '1000.00', 'departamento' => '', 'proveedores' => '', 'tipo_venta' => '', 'activo' => 1];
$tmp = tempnam(sys_get_temp_dir(), 'mm'); file_put_contents($tmp, generar_excel_productos([$fila, ['codigo' => '8', 'precio_costo' => null] + $fila]));
$f = parsear_excel_productos($tmp)['filas']; unlink($tmp);
ok('exportar y volver a importar no cambia nada', [546.22, 1000.0, null], [$f[0]['precio_costo'], $f[0]['precio_venta'], $f[1]['precio_costo']]);

echo "Compras\n";
$l = fn($t, $iva = false) => array_map(fn($i) => [$i['cantidad'], $i['costo_unitario']], leer_lineas_compra($t, $iva));
ok('decimales con coma o punto, miles y sin costo', [[1.5, 840.34], [1.5, 840.34], [24.0, 1200.0], [6.0, null]], $l("A 1.5 840.34\nA;1,5;840,34\n\nA 24 1.200\nA 6"));
ok('con IVA se guarda neto', [[10.0, 1000.0], [1.0, 546.22]], $l("A 10 1190\nA 1 $650", true));
ok('«1.500» es ambiguo: pregunta', true, str_contains(falla(fn() => $l("A 1\nA 1.500 100")), 'Línea 2: no queda claro'));
foreach (['A' => 'solo código', 'A x 100' => 'cantidad con letras', 'A 0 100' => 'cantidad cero', 'A -2 100' => 'cantidad negativa', 'A 2 -100' => 'costo negativo', 'A 1 100 9' => 'de más'] as $t => $que) {
    ok("rechaza: $que", true, str_starts_with(falla(fn() => $l($t)), 'Línea 1:'));
}
$c = registrar_compra($pdo, $u, 1, null, date('Y-m-d'), leer_lineas_compra('A 10 1190', true));
ok('total neto, y el costo del producto no cambia', [10000.0, '1000.00'], [$c['total'], uno("SELECT precio_costo FROM productos WHERE codigo = 'A'")]);

echo "Cantidades\n";
foreach ([['1.5', 1.5], ['1,5', 1.5], ['24', 24.0], ['0,250', 0.25], ['0.250', 0.25], ['1,500', 1.5], ['1.234,5', 1234.5], [' 8,5 ', 8.5], ['0', 0.0], ['1500', 1500.0]] as [$t, $e]) ok("«{$t}»", $e, leer_cantidad($t));
ok('con signo, solo donde corresponde', [-1.5, 2.0], [leer_cantidad('-1.5', true), leer_cantidad('+2', true)]);
ok('«1.500» avisa y sugiere', 'no queda claro si «1.500» son miles o decimales. Escribe 1500 o 1,5.', falla(fn() => leer_cantidad('1.500')));
ok('«-1.500» también', true, str_contains(falla(fn() => leer_cantidad('-1.500', true)), 'Escribe -1500 o -1,5.'));
foreach (['', 'abc', '-2', '1,5kg', '1.5.2', '1,2345', '$5', '1e3', '--2', '12345678901'] as $t) ok("rechaza «{$t}»", true, falla(fn() => leer_cantidad($t, $t === '--2')) !== '');
ok('conteo: espacio, tabulación, punto y coma, coma y código con espacios', [['A', 1.5], ['A', 1.5], ['B', 2.0], ['A', 8.5], ['MARV 120 GRS', 3.0]],
    leer_lineas_conteo("A 1.5\nA\t1,5\n\nB;2\nA,8,5\nMARV 120 GRS 3"));
$e = falla(fn() => leer_lineas_conteo("A 5\nA 1.500\nA"));
ok('conteo: una línea mala detiene todo y dice cuáles', [true, true, true], [str_starts_with($e, 'No se cargó nada.'), str_contains($e, 'Línea 2:'), str_contains($e, 'Línea 3: falta')]);

echo "Inventario\n";
$pdo->exec("DELETE FROM producto_stock; INSERT INTO producto_stock (producto_id, negocio_id, stock) SELECT id, 1, 2 FROM productos");
$r = resumen_inventario($pdo, 1);
ok('valor a costo neto y productos sin costo', ['4000.00', 2], [number_format((float)$r['valor_costo'], 2, '.', ''), (int)$r['sin_costo']]);

echo "Calculadora al reabrir\n";
file_put_contents($js = sys_get_temp_dir() . '/mm_costos.cjs', <<<'JS'
const { sugerirPrecio: s } = require(process.argv[2]); let malas = 0, n = 0;
for (const m of [0, 1000, 2500, 3500, 5000, 7000, 8000, 9000, 9500]) for (const iva of [true, false]) for (const p of [1, 10, 50, 100, 500])
  for (let c = 1; c <= 20000; c += 1) { n++; const a = s(c * 100, m, true, iva, p), b = s(Math.round(c / 1.19 * 100), m, false, iva, p); if (a.precio !== b.precio) malas++; }
const x = s(54622, 3500, false, true, 50);
console.log(JSON.stringify([malas, n, x.precio, s(100000, 3500, false, true, 50).precio]));
JS);
$r = json_decode((string)shell_exec('node "' . $js . '" "' . str_replace('\\', '/', $web) . '/assets/producto-form.js"'), true); @unlink($js);
if ($r === null) echo "  (sin Node: no se probó)\n";
else ok('1.800.000 costos con IVA: el sugerido no cambia nunca; $650 da $1.000', [0, 1800000, 1000, 1850], $r);
echo "\n$bien bien, $mal mal\n";
exit($mal ? 1 : 0);
