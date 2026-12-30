<?php
/**
 * Prueba de la protección de ventas (ver web/CLAUDE.md "Protección de las
 * ventas pendientes"): registra ventas ficticias por la misma vía que la caja
 * (pos_api.php) y comprueba que ninguna se pierda ni se duplique, con respuestas
 * perdidas, precios y promociones que cambian, productos borrados, cajas
 * cerradas y reintentos simultáneos.
 *
 * ESCRIBE ventas de prueba: solo corre contra una COPIA de la base cuyo nombre
 * contenga "prueba", servida en 127.0.0.1. Nunca contra minimark_local ni
 * producción.
 *
 *   php scripts/prueba_ventas_pendientes.php http://127.0.0.1:8756 mm_prueba_comun
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
[$base, $bd] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!preg_match('#^http://127\.0\.0\.1:\d+$#', $base) || strpos($bd, 'prueba') === false) {
    exit("Uso: php prueba_ventas_pendientes.php http://127.0.0.1:PUERTO base_de_prueba\n");
}
$_SERVER['HTTP_HOST'] = 'localhost';
$cfg = (require __DIR__ . '/../config.php')['db'];
$pdo = new PDO("mysql:host={$cfg['host']};dbname=$bd;charset=utf8mb4", $cfg['usuario'], $cfg['clave'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$total = $fallas = 0;
function ok(string $n, bool $si, $extra = null): void
{
    global $total, $fallas;
    $total++;
    if (!$si) $fallas++;
    echo ($si ? '  OK    ' : '  FALLA ') . $n . ($si || $extra === null ? '' : '  -> ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
}
function uno(string $sql, array $a = []) { global $pdo; $s = $pdo->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function valor(string $sql, array $a = []) { $f = uno($sql, $a); return $f ? reset($f) : null; }
function sql(string $sql, array $a = []): void { global $pdo; $pdo->prepare($sql)->execute($a); }
function uuid(): string { return sprintf('%s-%s-4%s-a%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)),
    substr(bin2hex(random_bytes(2)), 1), substr(bin2hex(random_bytes(2)), 1), bin2hex(random_bytes(6))); }

final class Cliente
{
    public string $token = '';
    private string $cookies;
    public function __construct(public string $base, string $email)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'mm');
        $this->http('/login.php', http_build_query(['email' => $email, 'clave' => 'prueba123']));
        [, $h] = $this->http('/fiados.php');
        if (preg_match('/name="_token" value="([^"]+)"/', $h, $m)) $this->token = $m[1];
    }
    public function preparar(string $ruta, ?string $cuerpo = null, bool $json = false)
    {
        $c = curl_init($this->base . $ruta);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies, CURLOPT_TIMEOUT => 40]);
        if ($cuerpo !== null) curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo,
            CURLOPT_HTTPHEADER => [$json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded']]);
        return $c;
    }
    public function http(string $ruta, ?string $cuerpo = null): array
    {
        $c = $this->preparar($ruta, $cuerpo);
        $r = (string)curl_exec($c);
        return [curl_getinfo($c, CURLINFO_HTTP_CODE), $r, curl_getinfo($c, CURLINFO_REDIRECT_URL)];
    }
    public function api(string $accion, array $d = []): array
    {
        $c = $this->preparar('/pos_api.php?accion=' . $accion, json_encode($d + ['_token' => $this->token]), true);
        $r = json_decode((string)curl_exec($c), true) ?: [];
        return ['http' => curl_getinfo($c, CURLINFO_HTTP_CODE)] + $r;
    }
}

$vend = new Cliente($base, 'vendedor@minimark.cl');
$adm  = new Cliente($base, 'admin@minimark.cl');
ok('Las dos cuentas ficticias entran', $vend->token !== '' && $adm->token !== '');

$inst = (string)valor("SELECT instalacion_id FROM configuracion LIMIT 1");
if (!valor("SELECT id FROM caja_sesiones WHERE usuario_apertura = 2 AND estado = 'abierta' LIMIT 1")) {
    sql("INSERT INTO caja_sesiones (uuid, negocio_id, caja, tipo, usuario_apertura, fondo_inicial, abierto_en, estado)
         VALUES (UUID(), 2, 'Prueba', 'fisica', 2, 0, NOW(), 'abierta')");
}
$caja = uno("SELECT * FROM caja_sesiones WHERE usuario_apertura = 2 AND estado = 'abierta' LIMIT 1");
$neg = (int)$caja['negocio_id'];
sql('UPDATE negocios SET control_stock = 1 WHERE id = ?', [$neg]);
function producto(string $nombre, float $precio, float $costo = 100): array
{
    $cod = 'TST' . random_int(100000, 999999);
    sql('INSERT INTO productos (codigo, nombre, departamento, precio_venta, precio_costo, activo) VALUES (?,?,?,?,?,1)',
        [$cod, $nombre, 'PRUEBAS', $precio, $costo]);
    global $pdo;
    return ['producto_id' => (int)$pdo->lastInsertId(), 'codigo' => $cod, 'nombre' => $nombre, 'departamento' => 'PRUEBAS',
            'cantidad' => 1, 'precio_unitario' => $precio, 'afecto_iva' => 1];
}
function venta(array $items, array $extra = [], ?float $paga = null, string $medio = 'efectivo'): array
{
    global $inst, $caja;
    $t = 0.0;
    foreach ($items as &$i) { $i['total_linea'] ??= $i['cantidad'] * $i['precio_unitario']; $t += $i['total_linea']; }
    return $extra + ['uuid' => uuid(), 'items' => $items, 'pagos' => [['medio' => $medio, 'monto' => $paga ?? $t]],
        'instalacion_id' => $inst, 'usuario_id' => 2, 'caja_sesion_id' => (int)$caja['id'], 'creado_en' => gmdate('Y-m-d\TH:i:s\Z')];
}
function nVentas(string $u): int { return (int)valor('SELECT COUNT(*) FROM ventas WHERE uuid = ?', [$u]); }
function stockMovs(int $pid): int { return (int)valor("SELECT COUNT(*) FROM inventario_movimientos WHERE producto_id = ? AND tipo = 'venta'", [$pid]); }

echo "\n== Venta normal y confirmación perdida ==\n";
$p = producto('Prueba A', 1500, 900);
$v = venta([['cantidad' => 2] + $p]);
$r = $vend->api('cobrar', $v);
ok('Venta con conexión registrada', $r['http'] === 200 && ($r['uuid'] ?? '') === $v['uuid'] && nVentas($v['uuid']) === 1, $r);
ok('La respuesta no trae costos ni ganancia', !preg_match('/costo|ganancia/', json_encode($r)), $r);
$r2 = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Reintento de la misma venta: no se duplica', ($r2['duplicada'] ?? false) && nVentas($v['uuid']) === 1, $r2);
ok('El inventario se descontó una sola vez', stockMovs($p['producto_id']) === 1, stockMovs($p['producto_id']));
ok('El costo lo puso el servidor', (float)valor('SELECT costo_unitario FROM venta_items WHERE venta_id = ?', [$r['venta']['id']]) === 900.0);
$otra = $v; $otra['items'][0]['cantidad'] = 3; $otra['items'][0]['total_linea'] = 4500; $otra['pagos'][0]['monto'] = 4500;
$r = $vend->api('cobrar', $otra);
ok('Mismo ticket con otro importe en vivo: avisa y no registra', $r['http'] === 409 && !empty($r['uuid_usado']) && nVentas($v['uuid']) === 1, $r);
$r = $vend->api('cobrar', ['diferida' => true] + $otra);
$r = $vend->api('cobrar', ['diferida' => true] + $otra);
ok('Mismo ticket con otro importe en cola: resguardado una vez', ($r['revision'] ?? false)
    && (int)valor("SELECT COUNT(*) FROM ventas_revision WHERE payload LIKE ? AND estado = 'pendiente'", ['%' . $v['uuid'] . '%']) === 1, $r);

echo "\n== Diez envíos simultáneos de la misma venta ==\n";
$v = venta([$p]);
$mh = curl_multi_init(); $hs = []; $cls = [];
for ($i = 0; $i < 10; $i++) {
    $cl = $i % 2 ? $vend : ($cls[] = new Cliente($base, 'vendedor@minimark.cl'));
    curl_multi_add_handle($mh, $hs[] = $cl->preparar('/pos_api.php?accion=cobrar',
        json_encode(['diferida' => true, '_token' => $cl->token] + $v), true));
}
do { curl_multi_exec($mh, $act); curl_multi_select($mh); } while ($act);
$bien = 0; foreach ($hs as $h) { $j = json_decode((string)curl_multi_getcontent($h), true); if (!empty($j['ok'])) $bien++; }
ok('Los diez reciben confirmación y hay una sola venta', $bien === 10 && nVentas($v['uuid']) === 1, [$bien, nVentas($v['uuid'])]);

echo "\n== Cambios de precio, promoción y producto mientras estaba en cola ==\n";
$q = producto('Prueba B', 1000);
$v = venta([$q]);
sql('UPDATE productos SET precio_venta = 1300 WHERE id = ?', [$q['producto_id']]);
$r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Precio cambiado: se registra al precio cobrado', ($r['venta']['total'] ?? 0) == 1000, $r);
$d = uno('SELECT * FROM ventas_revision WHERE uuid = ?', [$v['uuid']]);
ok('...y queda anotada la diferencia', $d && $d['tipo'] === 'diferencia' && $d['venta_id'], $d);
sql("INSERT INTO promociones (negocio_id, nombre, tipo, producto_id, cantidad, valor, activo) VALUES (NULL,'2x1500','pack',?,2,1500,1)", [$q['producto_id']]);
$promo = (int)$pdo->lastInsertId();
$v = venta([['cantidad' => 2, 'precio_unitario' => 1300, 'total_linea' => 1500, 'promocion_id' => $promo] + $q]);
sql('UPDATE promociones SET activo = 0 WHERE id = ?', [$promo]);
$r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Promoción desactivada: conserva lo cobrado', ($r['venta']['total'] ?? 0) == 1500, $r);
$v = venta([['cantidad' => 2, 'precio_unitario' => 1300, 'total_linea' => 1500, 'promocion_id' => $promo] + $q]);
sql('DELETE FROM promociones WHERE id = ?', [$promo]);
$r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Promoción eliminada: igual se registra', ($r['venta']['total'] ?? 0) == 1500, $r);
$v = venta([['cantidad' => 2, 'precio_unitario' => 1300] + $q], [], 1500);
unset($v['items'][0]['total_linea']); $v['items'][0]['costo_unitario'] = 77;
$r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Venta en cola de la versión anterior: se registra por lo pagado', ($r['venta']['total'] ?? 0) == 1500, $r);
$x = producto('Prueba C', 700);
$v = venta([$x, $p]);
sql('DELETE FROM productos WHERE id = ?', [$x['producto_id']]);
$r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Producto eliminado: se registra con su nombre y precio', ($r['venta']['total'] ?? 0) == 2200
    && (int)valor("SELECT COUNT(*) FROM venta_items WHERE venta_id = ? AND nombre = 'Prueba C' AND producto_id IS NULL", [$r['venta']['id'] ?? 0]) === 1, $r);

echo "\n== Venta rechazada, resguardo y resolución ==\n";
$mala = venta([$p], [], 1); $buenas = [venta([$p]), venta([$p])];
$r = $vend->api('cobrar', $mala);
ok('Pago que no cuadra en vivo: se rechaza para corregir', $r['http'] === 422 || $r['http'] === 400, $r);
$r = $vend->api('cobrar', ['diferida' => true] + $mala);
ok('La misma en cola: queda resguardada', !empty($r['revision']) && ($r['uuid'] ?? '') === $mala['uuid'], $r);
foreach ($buenas as $b) ok('Una venta válida posterior entra', !empty($vend->api('cobrar', ['diferida' => true] + $b)['venta']['id']));
$l = $vend->api('ventas_revision');
ok('La vendedora ve sus ventas en revisión, sin permisos de admin', empty($l['es_admin']) && count($l['ventas'] ?? []) >= 1, $l);
ok('El catálogo informa cuántas hay en revisión', (int)($vend->api('catalogo')['en_revision'] ?? 0) >= 1);

$fila = uno('SELECT * FROM ventas_revision WHERE uuid = ?', [$mala['uuid']]);
[$c1] = $vend->http('/configuracion_auditoria.php?tab=pendientes', http_build_query(['_token' => $vend->token, 'accion' => 'reintentar', 'id' => $fila['id']]));
ok('Una vendedora no puede usar Auditoría', (int)valor('SELECT intentos FROM ventas_revision WHERE id = ?', [$fila['id']]) === 0, $c1);
$reintentar = fn(int $id) => $adm->http('/configuracion_auditoria.php?tab=pendientes', http_build_query(['_token' => $adm->token, 'accion' => 'reintentar', 'id' => $id]))[2];
$u = $reintentar((int)$fila['id']);
$fila = uno('SELECT * FROM ventas_revision WHERE id = ?', [$fila['id']]);
ok('Reintento que no se puede: sigue guardada con el motivo', $fila['estado'] === 'pendiente' && (int)$fila['intentos'] === 1 && $fila['ultimo_error'], [$u, $fila['ultimo_error']]);
$resg = venta([$p]);
$r = $vend->api('cobrar', ['diferida' => true, 'resguardar' => true, 'motivo_caja' => 'falla simulada'] + $resg);
$id = (int)valor('SELECT id FROM ventas_revision WHERE uuid = ?', [$resg['uuid']]);
ok('Venta resguardada a pedido de la caja', !empty($r['revision']) && $id > 0 && nVentas($resg['uuid']) === 0, $r);
$reintentar($id); $reintentar($id);
$f = uno('SELECT * FROM ventas_revision WHERE id = ?', [$id]);
ok('El administrador la registra una sola vez', $f['estado'] === 'registrada' && nVentas($resg['uuid']) === 1, $f['ultimo_error']);
ok('Quedó en Auditoría', (int)valor("SELECT COUNT(*) FROM auditoria WHERE accion = 'reintentar_venta_revision'") >= 2);
$r = $vend->api('cobrar', ['diferida' => true] + $resg);
ok('Si la caja la reenvía después, no se duplica', !empty($r['duplicada']) && nVentas($resg['uuid']) === 1, $r);
[, $h] = $adm->http('/configuracion_auditoria.php?tab=pendientes&estado=');
ok('Auditoría → Ventas por revisar abre sin errores', strpos($h, 'Sin registrar') !== false && !preg_match('/Warning:|Notice:|Fatal error/', $h));

echo "\n== Fiados ==\n";
$cli = (int)valor('SELECT id FROM clientes WHERE negocio_id = ? AND activo = 1 LIMIT 1', [$neg]);
$ayer = date('Y-m-d', time());
$v = venta([$p], ['cliente_id' => $cli], null, 'credito');
$vend->api('cobrar', $v); $r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('Fiado reintentado: una sola deuda', (int)valor('SELECT COUNT(*) FROM fiados WHERE venta_id = ?', [$r['venta']['id'] ?? 0]) === 1, $r);

echo "\n== Caja cerrada antes de sincronizar ==\n";
sql("INSERT INTO caja_sesiones(uuid,negocio_id,caja,tipo,usuario_apertura,fondo_inicial,abierto_en,cerrado_en,estado) VALUES (UUID(),?,'Vieja','fisica',2,0,NOW() - INTERVAL 1 DAY,NOW() - INTERVAL 10 HOUR,'cerrada')", [$neg]);
$vieja = (int)$pdo->lastInsertId();
$v = venta([$p], ['caja_sesion_id' => $vieja]);
$r = $vend->api('cobrar', ['diferida' => true] + $v);
ok('No entra en la caja de hoy: queda en revisión', !empty($r['revision']) && nVentas($v['uuid']) === 0, $r);
$id = (int)valor('SELECT id FROM ventas_revision WHERE uuid = ?', [$v['uuid']]); $reintentar($id);
ok('Con la caja cerrada el reintento no descuadra el corte', nVentas($v['uuid']) === 0
    && valor('SELECT estado FROM ventas_revision WHERE id = ?', [$id]) === 'pendiente');

echo "\n== Catálogo y promociones ==\n";
$c1 = $vend->api('catalogo');
ok('El catálogo no trae costos ni proveedores', !preg_match('/"(precio_costo|costo_unitario|costo|proveedor)"/', json_encode($c1)));
ok('Trae el número de productos', ($c1['total'] ?? -1) === count($c1['productos'] ?? []));
ok('Con la misma firma no se descarga de nuevo', !empty($vend->api('catalogo&firma=' . $c1['firma'])['sin_cambios']));
sql("INSERT INTO promociones (negocio_id, nombre, tipo, producto_id, cantidad, valor, activo, desde) VALUES (NULL,'futura','pack',?,2,1500,1,CURDATE() + INTERVAL 2 DAY)", [$q['producto_id']]);
$c2 = $vend->api('catalogo&firma=' . $c1['firma']);
ok('Una promoción nueva llega aunque el catálogo no cambie', !empty($c2['promos']['producto'][$q['producto_id']]), $c2['promos'] ?? null);
sql('UPDATE productos SET nombre = ? WHERE id = ?', ['Prueba B renombrada', $q['producto_id']]);
ok('Un cambio de descripción cambia la firma', empty($vend->api('catalogo&firma=' . $c1['firma'])['sin_cambios']));
ok('El buscador F10 no trae costos', !preg_match('/"(precio_costo|costo\w*|proveedor)":/', json_encode($vend->api('buscar&q=Prueba'))));

echo "\n== Integridad general ==\n";
ok('Ninguna venta con uuid repetido', !uno('SELECT uuid FROM ventas GROUP BY uuid HAVING COUNT(*) > 1'));
ok('Toda venta cuadra con sus líneas y sus pagos', !uno("SELECT v.id FROM ventas v WHERE v.caja_sesion_id = ? AND
    (ABS(v.total - (SELECT SUM(total) FROM venta_items WHERE venta_id = v.id)) > 1 OR ABS(v.total - (SELECT SUM(monto) FROM venta_pagos WHERE venta_id = v.id)) > 1)", [$caja['id']]));

echo "\n--- " . ($total - $fallas) . "/$total comprobaciones correctas ---\n";
exit($fallas ? 1 : 0);
