<?php
/**
 * Prueba de las "ventas fuera de cierre" (ver web/CLAUDE.md): vende sin conexión,
 * cierra la caja, regulariza después desde Auditoría y comprueba que Ingresos,
 * inventario, fiados y cierres queden coherentes y sin nada duplicado.
 *
 * ESCRIBE ventas de prueba: el config.php de la copia debe apuntar a una base
 * cuyo nombre contenga "prueba", servida en 127.0.0.1. Si no, no corre.
 *
 *   php scripts/prueba_fuera_de_cierre.php http://127.0.0.1:8756
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Este script es solo de consola.'); }
$base = $argv[1] ?? '';
$_SERVER['HTTP_HOST'] = 'localhost';
require __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/pos.php';
use App\Core\Database as BD;
use App\Models\{Home, Negocio, VentaFueraCierre};
if (!preg_match('#^http://127\.0\.0\.1:\d+$#', $base) || strpos((string)BD::valor('SELECT DATABASE()'), 'prueba') === false) {
    exit("Solo corre contra una base de prueba: php prueba_fuera_de_cierre.php http://127.0.0.1:PUERTO\n");
}
$pdo = BD::pdo();
$total = $fallas = 0;
function ok(string $n, bool $si, $extra = null): void
{
    global $total, $fallas;
    $total++;
    if (!$si) $fallas++;
    echo ($si ? '  OK    ' : '  FALLA ') . $n . ($si || $extra === null ? '' : '  -> ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
}
function uuid(): string { return sprintf('%s-%s-4%s-a%s-%s', bin2hex(random_bytes(4)), bin2hex(random_bytes(2)),
    substr(bin2hex(random_bytes(2)), 1), substr(bin2hex(random_bytes(2)), 1), bin2hex(random_bytes(6))); }

final class Cliente
{
    public string $token = '';
    private string $cookies;
    public function __construct(public string $base, string $email)
    {
        $this->cookies = tempnam(sys_get_temp_dir(), 'mm');
        $this->http('/login.php', ['email' => $email, 'clave' => 'prueba123']);
        [, $h] = $this->http('/fiados.php');
        if (preg_match('/name="_token" value="([^"]+)"/', $h, $m)) $this->token = $m[1];
    }
    public function preparar(string $ruta, $cuerpo = null, bool $json = false)
    {
        $c = curl_init($this->base . $ruta);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies, CURLOPT_TIMEOUT => 40]);
        if ($cuerpo !== null) curl_setopt_array($c, [CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json ? json_encode($cuerpo) : http_build_query($cuerpo),
            CURLOPT_HTTPHEADER => [$json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded']]);
        return $c;
    }
    public function http(string $ruta, ?array $cuerpo = null): array
    {
        $c = $this->preparar($ruta, $cuerpo === null ? null : $cuerpo + ['_token' => $this->token]);
        $r = (string)curl_exec($c);
        return [curl_getinfo($c, CURLINFO_HTTP_CODE), $r, urldecode((string)curl_getinfo($c, CURLINFO_REDIRECT_URL))];
    }
    public function cobrar(array $v): array
    {
        return json_decode((string)curl_exec($this->preparar('/pos_api.php?accion=cobrar', $v + ['diferida' => true, '_token' => $this->token], true)), true) ?: [];
    }
    public function auditoria(array $d): string { return $this->http('/configuracion_auditoria.php?tab=pendientes', $d)[2]; }
}

$NEG = 2; $HOY = date('Y-m-d'); $AYER = date('Y-m-d', strtotime('-1 day'));
$u2 = ['id' => 2, 'nombre' => BD::valor('SELECT nombre FROM usuarios WHERE id = 2'), 'rol' => 'vendedor'];
$vend = new Cliente($base, 'vendedor@minimark.cl'); $adm = new Cliente($base, 'admin@minimark.cl');
ok('Las dos cuentas ficticias entran', $vend->token !== '' && $adm->token !== '');
BD::consultar('UPDATE negocios SET control_stock = 1 WHERE id = ?', [$NEG]);
$inst = (string)BD::valor('SELECT instalacion_id FROM configuracion LIMIT 1');

function producto(string $nombre, float $precio): array
{
    global $pdo;
    $cod = 'TSF' . random_int(100000, 999999);
    BD::consultar('INSERT INTO productos (codigo, nombre, departamento, precio_venta, precio_costo, activo) VALUES (?,?,?,?,100,1)', [$cod, $nombre, 'PRUEBAS FC', $precio]);
    return ['producto_id' => (int)$pdo->lastInsertId(), 'codigo' => $cod, 'nombre' => $nombre, 'departamento' => 'PRUEBAS FC',
            'cantidad' => 1, 'precio_unitario' => $precio, 'total_linea' => $precio, 'afecto_iva' => 1];
}
function venta(array $item, int $sesion, string $cuando, string $medio = 'efectivo', array $pago = [], array $extra = []): array
{
    global $inst, $NEG;
    return $extra + ['uuid' => uuid(), 'items' => [$item], 'pagos' => [$pago + ['medio' => $medio, 'monto' => $item['total_linea']]],
        'instalacion_id' => $inst, 'usuario_id' => 2, 'negocio_id' => $NEG, 'caja_sesion_id' => $sesion,
        'creado_en' => gmdate('Y-m-d\TH:i:s\Z', strtotime($cuando))];
}
function abrir(string $nombre, string $cuando, float $fondo = 10000): int
{
    global $pdo, $u2, $NEG;
    foreach (BD::todos("SELECT id FROM caja_sesiones WHERE usuario_apertura = 2 AND estado = 'abierta'") as $s) {
        BD::consultar('DELETE FROM ventas_espera WHERE caja_sesion_id = ?', [$s['id']]);
        cerrar_caja($pdo, $u2, (int)$s['id'], 0);
    }
    $id = (int)abrir_caja($pdo, $u2, $NEG, $nombre, $fondo);
    BD::consultar('UPDATE caja_sesiones SET abierto_en = ? WHERE id = ?', [$cuando, $id]);
    return $id;
}
/** Cierra y lleva el cierre a la hora indicada (turno y corte), como si hubiera sido ese día. */
function cerrar(int $sesion, float $contado, string $cuando): int
{
    global $pdo, $u2;
    $corte = (int)cerrar_caja($pdo, $u2, $sesion, $contado)['corte_id'];
    BD::consultar('UPDATE caja_sesiones SET cerrado_en = ? WHERE id = ?', [$cuando, $sesion]);
    BD::consultar('UPDATE cortes SET cerrado_en = ? WHERE id = ?', [$cuando, $corte]);
    return $corte;
}
function revision(array $v): array { return BD::uno('SELECT * FROM ventas_revision WHERE uuid = ?', [$v['uuid']]) ?? []; }
function nVentas(array $v): int { return (int)BD::valor('SELECT COUNT(*) FROM ventas WHERE uuid = ?', [$v['uuid']]); }
function registrada(array $v): array { return BD::uno('SELECT * FROM ventas WHERE uuid = ?', [$v['uuid']]) ?? []; }
function stock(array $p): float { global $pdo, $NEG; return stock_de($pdo, $p['producto_id'], $NEG); }
/** Copia textual del cierre completo: si cambia una coma, se nota. */
function fotoCierre(int $sesion, int $corte): string
{
    $f = [BD::todos('SELECT * FROM cortes WHERE id = ?', [$corte]), BD::todos('SELECT * FROM caja_sesiones WHERE id = ?', [$sesion])];
    foreach (['corte_movimientos', 'corte_departamentos', 'corte_proveedores'] as $t) $f[] = BD::todos("SELECT * FROM $t WHERE corte_id = ?", [$corte]);
    $f[] = BD::todos('SELECT * FROM caja_movimientos WHERE caja_sesion_id = ?', [$sesion]);
    return json_encode($f);
}
/** Los mismos números que muestran Inicio, el panel del negocio e Ingresos. */
function informes(string $desde, string $hasta): array
{
    global $NEG;
    $r = Negocio::ventasResumen($NEG, $desde, $hasta);
    $dep = array_column(Negocio::ventasPorDepartamento($NEG, $desde, $hasta), 'total', 'departamento');
    $dia = array_column(Home::ventasPorDia([$NEG], $desde, $hasta), 'v', 'd');
    return ['inicio' => Home::ventasPorNegocio([$NEG], $desde, $hasta)[$NEG] ?? 0.0, 'inicio_total' => Home::ventasTotal([$NEG], $desde, $hasta),
            'grafico' => (float)array_sum($dia), 'panel' => $r['total'], 'panel_n' => (float)$r['nventas'], 'efectivo' => $r['efectivo'], 'tarjeta' => $r['tarjeta'],
            'categoria' => (float)($dep['PRUEBAS FC'] ?? 0), 'tickets' => (float)(Home::ventasConteoPorNegocio([$NEG], $desde, $hasta)[$NEG]['n'] ?? 0),
            'vendedora' => Home::misVentas(2, $desde, $hasta)];
}
function delta(array $a, array $b): array { $d = []; foreach ($b as $k => $v) $d[$k] = round($v - $a[$k], 2); return $d; }

echo "\n== Tu ejemplo: venta de \$5.000 sin internet, caja cerrada con \$5.000 de sobra ==\n";
$p3 = producto('Prueba tres mil', 3000); $p5 = producto('Prueba cinco mil', 5000);
$A = abrir('Prueba FC', "$AYER 09:00:00");
$enLinea = venta($p3, $A, "$AYER 10:00:00"); $vend->cobrar($enLinea);
$offline = venta($p5, $A, "$AYER 11:30:00", 'efectivo', [], ['pago_con' => 10000]);
$corteA = cerrar($A, 18000, "$AYER 20:00:00");
ok('El arqueo original muestra que sobran $5.000', (float)BD::valor('SELECT diferencia FROM cortes WHERE id = ?', [$corteA]) === 5000.0);
$B = abrir('Prueba FC', "$HOY 00:00:01");
$r = $vend->cobrar($offline);
ok('Al volver internet queda en revisión, sin registrar', !empty($r['revision']) && nVentas($offline) === 0, $r);
$rev = revision($offline);
$antes = informes($AYER, $AYER); $antesHoy = informes($HOY, $HOY); $foto = fotoCierre($A, $corteA); $cajaHoy = json_encode(resumen_caja($pdo, $B));
$cobrosMp = (int)BD::valor('SELECT COUNT(*) FROM mp_point_orden') . '/' . (int)BD::valor('SELECT COUNT(*) FROM transferencia_reservas');
$s0 = stock($p5);

echo "\n== Solo el administrador ==\n";
$vend->auditoria(['accion' => 'regularizar', 'id' => $rev['id']]);
ok('La vendedora no puede regularizar', nVentas($offline) === 0 && revision($offline)['estado'] === 'pendiente');
try { VentaFueraCierre::regularizar((int)$rev['id'], $u2); $e = null; } catch (RuntimeException $x) { $e = $x->getMessage(); }
ok('...ni saltándose la pantalla', $e !== null && nVentas($offline) === 0, $e);
[, $h] = $adm->http('/configuracion_auditoria.php?tab=pendientes&regularizar=' . $rev['id']);
ok('El administrador ve el arqueo antes y después', strpos($h, 'Sobra $5.000') !== false && strpos($h, 'Cuadra') !== false && !preg_match('/Warning:|Notice:|Fatal error|Deprecated:/', $h));
$adm->auditoria(['accion' => 'reintentar', 'id' => $rev['id']]);
ok('El reintento normal sigue sin tocar una caja cerrada', nVentas($offline) === 0);

echo "\n== Seis clics simultáneos en Regularizar ==\n";
$mh = curl_multi_init(); $hs = []; $cls = [];
for ($i = 0; $i < 6; $i++) {
    $cls[] = $cl = new Cliente($base, 'admin@minimark.cl');
    curl_multi_add_handle($mh, $hs[] = $cl->preparar('/configuracion_auditoria.php?tab=pendientes',
        ['accion' => 'regularizar', 'id' => $rev['id'], 'conciliacion' => 'pendiente', '_token' => $cl->token]));
}
do { curl_multi_exec($mh, $act); curl_multi_select($mh); } while ($act);
$v = registrada($offline); $fc = BD::uno('SELECT * FROM ventas_fuera_cierre WHERE venta_id = ?', [$v['id'] ?? 0]) ?? [];
ok('Queda una sola venta y una sola regularización', nVentas($offline) === 1 && (int)BD::valor('SELECT COUNT(*) FROM ventas_fuera_cierre WHERE revision_id = ?', [$rev['id']]) === 1);
ok('Conserva fecha, hora, negocio, caja y vendedora originales', $v['fecha'] === "$AYER 11:30:00" && (int)$v['caja_sesion_id'] === $A && (int)$v['usuario_id'] === 2 && (int)$v['negocio_id'] === $NEG, $v);
ok('Conserva total, pagó con y vuelto', (float)$v['total'] === 5000.0 && (float)$v['pago_con'] === 10000.0 && (float)$v['vuelto'] === 5000.0);
ok('Anota aparte cuándo se regularizó y quién', substr($fc['regularizada_en'], 0, 10) === $HOY && (int)$fc['regularizada_por'] === 1 && $fc['regularizada_nombre'] !== '');
ok('El cierre original no cambió en nada', fotoCierre($A, $corteA) === $foto);
ok('La caja abierta hoy no cambió', json_encode(resumen_caja($pdo, $B)) === $cajaHoy);
$d = delta($antes, informes($AYER, $AYER));
ok('Ayer: todos los informes suben $5.000 y una venta', $d == ['inicio' => 5000, 'inicio_total' => 5000, 'grafico' => 5000, 'panel' => 5000, 'panel_n' => 1,
    'efectivo' => 5000, 'tarjeta' => 0, 'categoria' => 5000, 'tickets' => 1, 'vendedora' => 5000], $d);
ok('Hoy: ningún informe cambia', !array_filter(delta($antesHoy, informes($HOY, $HOY))));
ok('Corte + fuera de cierre = ventas reales de ese turno', (float)BD::valor('SELECT ventas_totales FROM cortes WHERE id = ?', [$corteA]) + (float)$v['total']
    === (float)BD::valor("SELECT SUM(total) FROM ventas WHERE caja_sesion_id = ? AND estado = 'completada'", [$A]));
ok('El inventario se descuenta una sola vez', stock($p5) === $s0 - 1 && (int)BD::valor('SELECT COUNT(*) FROM inventario_movimientos WHERE producto_id = ?', [$p5['producto_id']]) === 1);
ok('No se creó ningún cobro de Mercado Pago', $cobrosMp === (int)BD::valor('SELECT COUNT(*) FROM mp_point_orden') . '/' . (int)BD::valor('SELECT COUNT(*) FROM transferencia_reservas'));
ok('Quedó en Auditoría con el responsable', (bool)BD::valor("SELECT COUNT(*) FROM auditoria WHERE accion = 'regularizar_venta_fuera_cierre' AND referencia_id = ? AND usuario_id = 1 AND descripcion LIKE 'Registró%'", [$v['id']]));

echo "\n== Intentos de registrarla otra vez ==\n";
$r = $vend->cobrar($offline);
ok('La caja la reenvía: se confirma sin duplicar', !empty($r['duplicada']) && nVentas($offline) === 1, $r);
foreach (['regularizar', 'reintentar'] as $a) $adm->auditoria(['accion' => $a, 'id' => $rev['id']]);
$adm->auditoria(['accion' => 'descartar', 'id' => $rev['id'], 'motivo_descarte' => 'Venta duplicada']);
ok('Regularizar, reintentar o descartar después no cambia nada', nVentas($offline) === 1 && revision($offline)['estado'] === 'registrada' && stock($p5) === $s0 - 1);

echo "\n== Conciliar el efectivo ==\n";
$conc = fn(Cliente $c, string $res, string $nota = '') => $c->http("/corte.php?id=$corteA", ['accion' => 'conciliar', 'venta_id' => $v['id'], 'conciliacion' => $res, 'nota' => $nota])[2];
$estadoC = fn() => BD::valor('SELECT conciliacion FROM ventas_fuera_cierre WHERE venta_id = ?', [$v['id']]);
$conc($vend, 'en_caja');
ok('La vendedora no puede conciliar', $estadoC() === 'pendiente');
$u = $conc($adm, 'no_en_caja');
ok('Si el efectivo no estaba, exige explicarlo', $estadoC() === 'pendiente' && strpos($u, 'nota') !== false, $u);
$conc($adm, 'en_caja', 'Explica el sobrante');
ok('El administrador concilia y queda quién y cuándo', $estadoC() === 'en_caja' && BD::valor('SELECT conciliada_nombre FROM ventas_fuera_cierre WHERE venta_id = ? AND conciliada_en IS NOT NULL', [$v['id']]));
[, $h] = $adm->http("/corte.php?id=$corteA");
ok('El corte sigue diciendo que sobraban $5.000 y explica que cuadra', strpos($h, 'Sobra $5.000') !== false && strpos($h, 'Diferencia contando estas ventas') !== false && strpos($h, '>Cuadra<') !== false);
ok('Conciliar tampoco cambió el cierre', fotoCierre($A, $corteA) === $foto);
[, $h] = $vend->http("/corte.php?id=$corteA");
ok('La vendedora ve la explicación de su turno, sin poder editarla', strpos($h, 'Ventas registradas después de este cierre') !== false && strpos($h, 'name="conciliacion"') === false);

echo "\n== Otros casos ==\n";
$reg = function (array $venta, array $extra = []) use ($vend, $adm): string {
    $vend->cobrar($venta);
    return $adm->auditoria($extra + ['accion' => 'regularizar', 'id' => revision($venta)['id'] ?? 0]);
};
$x = venta($p3, $A, "$AYER 21:00:00"); $reg($x);
ok('Vendida después de cerrar: se registra, pero no entra en ese arqueo', nVentas($x) === 1 && VentaFueraCierre::efectivoDeSesion($A) === 5000.0
    && registrada($x)['fecha'] === "$AYER 21:00:00");
$x = venta($p3, $A, "$AYER 12:00:00", 'tarjeta'); $t0 = informes($AYER, $AYER); $reg($x, ['conciliacion' => 'en_caja']);
ok('Con tarjeta: suma como tarjeta y no hay efectivo que conciliar', delta($t0, informes($AYER, $AYER))['tarjeta'] == 3000 && VentaFueraCierre::efectivoDeSesion($A) === 5000.0
    && BD::valor('SELECT conciliacion FROM ventas_fuera_cierre WHERE venta_id = ?', [registrada($x)['id']]) === 'no_aplica');
$cli = (int)BD::valor('SELECT id FROM clientes WHERE negocio_id = ? AND activo = 1 LIMIT 1', [$NEG]);
$x = venta($p3, $A, "$AYER 12:30:00", 'credito', [], ['cliente_id' => $cli]); $reg($x); $reg($x);
ok('Fiado: una sola deuda, con la fecha original', BD::todos('SELECT fecha, monto + 0 AS m FROM fiados WHERE venta_id = ?', [registrada($x)['id'] ?? 0]) == [['fecha' => $AYER, 'm' => 3000]]);
$x = venta($p3, $B, "$HOY 00:00:05"); $vend->cobrar(['resguardar' => true] + $x); $rx = revision($x);
$u = $adm->auditoria(['accion' => 'regularizar', 'id' => $rx['id']]);
ok('Con la caja aún abierta no se puede regularizar', nVentas($x) === 0 && strpos($u, 'sigue abierta') !== false, $u);
$adm->auditoria(['accion' => 'reintentar', 'id' => $rx['id']]);
ok('...ahí corresponde Reintentar, y suma al turno abierto', nVentas($x) === 1 && resumen_caja($pdo, $B)['ventas_total'] == 3000);

$c1 = producto('Prueba contada', 1000); $c2 = producto('Prueba no contada', 1000);
mover_stock($pdo, $u2, $NEG, $c1['producto_id'], 7, 'inicial', null, null, 'Conteo');
foreach ([$c1, $c2] as $c) $ventasC[] = venta($c, $A, "$AYER 13:00:00");
$vend->cobrar($ventasC[0]);
[, $h] = $adm->http('/configuracion_auditoria.php?tab=pendientes&regularizar=' . revision($ventasC[0])['id']);
ok('Avisa que el producto se contó después de venderlo', strpos($h, 'Prueba contada') !== false && preg_match('/name="omitir_stock\[\]" value="' . $c1['producto_id'] . '" checked/', $h) === 1);
$s2 = stock($c2);
foreach ($ventasC as $i => $x) $reg($x, ['omitir_stock' => [$c1['producto_id'], $c2['producto_id']]]);
ok('No descuenta dos veces lo ya contado', stock($c1) === 7.0 && nVentas($ventasC[0]) === 1, stock($c1));
ok('...y un producto sin conteo se descuenta aunque el formulario diga lo contrario', stock($c2) === $s2 - 1);

$orden = function (string $estado, float $monto) use ($pdo, $A, $NEG): int {
    BD::consultar("INSERT INTO mp_point_orden (negocio_id, caja_sesion_id, usuario_id, terminal_id, external_reference, monto, estado) VALUES (?,?,2,'SIM1',?,?,?)", [$NEG, $A, uuid(), $monto, $estado]);
    return (int)$pdo->lastInsertId();
};
$o = $orden('aprobada', 3000); $n = (int)BD::valor('SELECT COUNT(*) FROM mp_point_orden');
$x = venta($p3, $A, "$AYER 14:00:00", 'tarjeta', ['orden_id' => $o]); $reg($x);
ok('Pago con máquina ya aprobado: se enlaza el mismo cobro, sin crear otro', nVentas($x) === 1 && (int)BD::valor('SELECT venta_id FROM mp_point_orden WHERE id = ?', [$o]) === (int)registrada($x)['id']
    && $n === (int)BD::valor('SELECT COUNT(*) FROM mp_point_orden'));
$x = venta($p3, $A, "$AYER 14:05:00", 'tarjeta', ['orden_id' => $o]); $u = $reg($x);
ok('Si ese cobro ya es de otra venta, no deja registrarla dos veces', nVentas($x) === 0 && strpos($u, 'ya está asociado') !== false, $u);
$x = venta($p5, $A, "$AYER 11:25:00"); $vend->cobrar($x);
[, $h] = $adm->http('/configuracion_auditoria.php?tab=pendientes&regularizar=' . revision($x)['id']);
ok('Avisa si hay otra venta igual (posible doble digitación)', strpos($h, '¿Alguien la digitó de nuevo?') !== false && strpos($h, 'N° ' . $v['folio']) !== false);

echo "\n== Descartar conserva el historial ==\n";
$hash = BD::valor('SELECT password_hash FROM usuarios WHERE id = 1');
$correo = 'admin.tmp' . random_int(1000, 9999) . '@prueba.cl';
BD::consultar("INSERT INTO usuarios (email, password_hash, nombre, rol) VALUES (?,?,'Admin Temporal','admin')", [$correo, $hash]);
$idTmp = (int)$pdo->lastInsertId(); $tmp = new Cliente($base, $correo); $rx = revision($x); $t0 = informes($AYER, $AYER);
$tmp->auditoria(['accion' => 'descartar', 'id' => $rx['id']]);
ok('Sin motivo no se puede descartar', revision($x)['estado'] === 'pendiente');
$tmp->auditoria(['accion' => 'descartar', 'id' => $rx['id'], 'motivo_descarte' => 'Venta duplicada', 'observaciones' => 'Ya estaba']);
BD::consultar('DELETE FROM usuarios WHERE id = ?', [$idTmp]);
$q = revision($x);
ok('Queda guardada completa, con motivo y responsable', $q['estado'] === 'descartada' && $q['motivo_descarte'] === 'Venta duplicada' && $q['payload'] === $rx['payload'] && $q['resuelto_en']);
[, $h] = $adm->http('/configuracion_auditoria.php?tab=pendientes&estado_vr=descartada');
ok('El responsable se ve aunque después se elimine su cuenta', strpos($h, 'Admin Temporal') !== false && strpos($h, 'Ya estaba') !== false);
$vend->cobrar($x); $adm->auditoria(['accion' => 'regularizar', 'id' => $q['id']]);
ok('Descartada: no se registra ni reaparece aunque la caja la reenvíe', nVentas($x) === 0 && revision($x)['estado'] === 'descartada' && !array_filter(delta($t0, informes($AYER, $AYER))));

echo "\n== Integridad y pantallas ==\n";
ok('El cierre original sigue intacto después de todo', fotoCierre($A, $corteA) === $foto);
ok('Ninguna venta con uuid repetido', !BD::uno('SELECT uuid FROM ventas GROUP BY uuid HAVING COUNT(*) > 1'));
ok('Toda venta del turno cuadra con sus líneas y sus pagos', !BD::uno('SELECT v.id FROM ventas v WHERE v.caja_sesion_id = ? AND
    (ABS(v.total - (SELECT SUM(total) FROM venta_items WHERE venta_id = v.id)) > 1 OR ABS(v.total - (SELECT SUM(monto) FROM venta_pagos WHERE venta_id = v.id)) > 1)', [$A]));
$i = informes($AYER, $HOY);
ok('Los informes coinciden entre sí', $i['inicio'] === $i['inicio_total'] && $i['inicio'] === $i['grafico'] && $i['inicio'] === $i['panel'], $i);
foreach (["/ingresos.php?desde=$AYER&hasta=$HOY" => 'fuera de cierre', "/corte.php?id=$corteA" => 'fuera-cierre', '/caja.php' => 'fuera de cierre',
          "/negocio_panel.php?id=$NEG&desde=$AYER&hasta=$HOY" => 'Ventas', '/home.php' => '', '/configuracion_auditoria.php?tab=pendientes&estado_vr=fuera_cierre' => 'Fuera de cierre',
          '/configuracion_auditoria.php' => '', "/inventario.php?negocio_id=$NEG" => ''] as $ruta => $texto) {
    [$cod, $h] = $adm->http($ruta);
    ok('Abre sin errores: ' . strtok($ruta, '?'), $cod === 200 && !preg_match('/Warning:|Notice:|Fatal error|Deprecated:/', $h) && ($texto === '' || strpos($h, $texto) !== false), $cod);
}
echo "\n--- " . ($total - $fallas) . "/$total comprobaciones correctas ---\n";
exit($fallas ? 1 : 0);
