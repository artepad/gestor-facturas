<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Datos del Inicio de administradores (home.php y home_datos.php). Solo lectura.
 *
 * Criterio de cálculo, definido por el dueño el 2026-12-30 (ver web/CLAUDE.md,
 * "Inicio del administrador"):
 *  - Ventas: tabla `ventas`, completadas, por la fecha y hora REAL en que se vendió.
 *    Ahí ya están las de cajas abiertas y las regularizadas fuera de cierre, así que
 *    no se suma nada más. NUNCA se leen los `cortes`: ni los del POS (son las mismas
 *    ventas) ni los históricos de Eleventa.
 *  - Compras: facturas registradas, por su fecha. Su transferencia no es un gasto.
 *  - Gastos: tabla `gastos`, por su fecha.
 *  - Balance = Ventas - Compras - Gastos (se calcula en el navegador).
 *
 * Por eso NO reutiliza Home::ventasPorNegocio() y compañía, que leen `cortes` y son
 * de Ingresos y del panel del negocio.
 */
final class InicioAdmin
{
    /** Horas desde las que una caja o una jornada abierta se avisa (igual que CAJA_HORAS_AVISO). */
    private const HORAS_AVISO = 16;

    /**
     * Todo lo que la pantalla necesita, por negocio y por día. Cambiar de período,
     * negocio o indicador no vuelve a consultar: solo cambiar de año o actualizar.
     *
     * @param int[] $ids negocios visibles para el usuario
     * @param array<string,bool> $ve bloques permitidos (ventas, compras, gastos, personal, caja, ...)
     */
    public static function datos(array $ids, array $ve, int $anio = 0, ?int $ahora = null): array
    {
        $ahora ??= time();
        $hoy = date('Y-m-d', $ahora);
        $actual = (int)substr($hoy, 0, 4);
        $anios = self::anios($ids, $ve, $actual);
        if (!in_array($anio, $anios, true)) $anio = $actual;
        // Día de referencia: hoy o, en un año ya terminado, su último día.
        $ref = $anio === $actual ? $hoy : "$anio-12-31";

        $dias = array_fill_keys($ids, []);
        $rangos = [[($anio - 1) . '-01-01', $ref]];
        // Las tarjetas de los negocios siempre muestran el presente, aunque se mire otro año.
        if ($anio !== $actual) $rangos[] = [min(substr($hoy, 0, 8) . '01', self::mover($hoy, -14)), $hoy];
        foreach ($rangos as [$desde, $hasta]) self::sumarDias($dias, $ids, $ve, $desde, $hasta);

        $negocios = self::negocios($ids);
        $activos = array_column(array_filter($negocios, fn($n) => $n['activo']), 'id');
        return [
            'hoy' => $hoy, 'hora' => date('H:i', $ahora), 'ts' => $ahora, 'ref' => $ref,
            'anio' => $anio, 'anios' => $anios, 've' => $ve,
            'negocios' => self::presente($negocios, $ve, $hoy),
            'dias' => array_map(fn($d) => (object)$d, $dias),
            'parcial' => $ve['ventas'] ? self::parciales($ids, $hoy, date('H:i:s', $ahora)) : [],
            'horas' => $ve['ventas'] ? self::horas($ids, [$ref, self::mover($ref, -7)]) : [],
            'avisos' => $activos ? self::avisos($activos, $ve, $ahora) : [],
        ];
    }

    /** Suma días a una fecha. En UTC: el cambio de hora de Chile ocurre justo a medianoche. */
    private static function mover(string $fecha, int $dias): string
    {
        return gmdate('Y-m-d', strtotime("$fecha 12:00:00 UTC") + $dias * 86400);
    }

    /** Sin decimales cuando no los hay: aligera la respuesta. */
    private static function monto($v): int|float
    {
        $f = round((float)$v, 2);
        return $f == (int)$f ? (int)$f : $f;
    }

    private static function marcas(array $ids): string
    {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /** Años con movimientos, del más nuevo al más antiguo. El actual siempre está. */
    private static function anios(array $ids, array $ve, int $actual): array
    {
        $anios = [$actual];
        if (!$ids) return $anios;
        $ph = self::marcas($ids);
        $tablas = [];
        if ($ve['ventas'])  $tablas[] = ['ventas', "estado = 'completada'"];
        if ($ve['compras']) $tablas[] = ['facturas', 'eliminada_en IS NULL'];
        if ($ve['gastos'])  $tablas[] = ['gastos', '1 = 1'];
        foreach ($tablas as [$tabla, $condicion]) {
            // Una pregunta corta por año, con índice, en vez de recorrer la tabla completa.
            $primero = (int)substr((string)Database::valor("SELECT MIN(fecha) FROM $tabla WHERE negocio_id IN ($ph)", $ids), 0, 4);
            for ($a = max($primero, $actual - 15); $primero && $a < $actual; $a++) {
                if (in_array($a, $anios, true)) continue;
                if (Database::valor("SELECT 1 FROM $tabla WHERE negocio_id IN ($ph) AND $condicion AND fecha >= ? AND fecha < ? LIMIT 1",
                    [...$ids, "$a-01-01", ($a + 1) . '-01-01'])) $anios[] = $a;
            }
        }
        rsort($anios);
        return $anios;
    }

    /** Agrega a $dias[negocio][fecha] = [ventas, compras, gastos, tickets] los días del rango. */
    private static function sumarDias(array &$dias, array $ids, array $ve, string $desde, string $hasta): void
    {
        if (!$ids) return;
        $ph = self::marcas($ids);
        $args = [...$ids, $desde, self::mover($hasta, 1)];
        $poner = function (array $filas, int $col) use (&$dias): void {
            foreach ($filas as $f) {
                $fila = $dias[$f['negocio_id']][$f['d']] ?? [0, 0, 0, 0];
                $fila[$col] = self::monto($f['m']);
                if (isset($f['n'])) $fila[3] = (int)$f['n'];
                $dias[$f['negocio_id']][$f['d']] = $fila;
            }
        };
        if ($ve['ventas']) $poner(Database::todos(
            "SELECT negocio_id, DATE(fecha) d, SUM(total) m, COUNT(*) n FROM ventas
              WHERE negocio_id IN ($ph) AND fecha >= ? AND fecha < ? AND estado = 'completada'
              GROUP BY negocio_id, DATE(fecha)", $args), 0);
        if ($ve['compras']) $poner(Database::todos(
            "SELECT negocio_id, fecha d, COALESCE(SUM(total), 0) m FROM facturas
              WHERE negocio_id IN ($ph) AND fecha >= ? AND fecha < ? AND eliminada_en IS NULL
              GROUP BY negocio_id, fecha", $args), 1);
        if ($ve['gastos']) $poner(Database::todos(
            "SELECT negocio_id, fecha d, SUM(monto) m FROM gastos
              WHERE negocio_id IN ($ph) AND fecha >= ? AND fecha < ?
              GROUP BY negocio_id, fecha", $args), 2);
    }

    /**
     * Ventas HASTA ESTA MISMA HORA de los días con que se compara hoy (hace una semana,
     * el mismo día del mes anterior y el del año anterior): un día a medias no se
     * compara contra uno completo. Devuelve [fecha => [negocio => [ventas, tickets]]].
     */
    private static function parciales(array $ids, string $hoy, string $hora): array
    {
        [$a, $m, $d] = array_map('intval', explode('-', $hoy));
        $fechas = [self::mover($hoy, -7)];
        foreach ([$m > 1 ? [$a, $m - 1] : [$a - 1, 12], [$a - 1, $m]] as [$aa, $mm]) {
            if (checkdate($mm, $d, $aa)) $fechas[] = sprintf('%04d-%02d-%02d', $aa, $mm, $d);
        }
        $salida = [];
        foreach (array_unique($fechas) as $f) {
            $salida[$f] = [];
            if ($ids) foreach (Database::todos(
                "SELECT negocio_id, SUM(total) m, COUNT(*) n FROM ventas
                  WHERE negocio_id IN (" . self::marcas($ids) . ") AND fecha >= ? AND fecha <= ? AND estado = 'completada'
                  GROUP BY negocio_id", [...$ids, "$f 00:00:00", "$f $hora"]) as $r) {
                $salida[$f][$r['negocio_id']] = [self::monto($r['m']), (int)$r['n']];
            }
            $salida[$f] = (object)$salida[$f];
        }
        return $salida;
    }

    /** Ventas por hora (no acumuladas): [fecha => [negocio => [hora => [ventas, tickets]]]]. */
    private static function horas(array $ids, array $fechas): array
    {
        $salida = [];
        foreach ($fechas as $f) {
            $salida[$f] = [];
            if ($ids) foreach (Database::todos(
                "SELECT negocio_id, HOUR(fecha) h, SUM(total) m, COUNT(*) n FROM ventas
                  WHERE negocio_id IN (" . self::marcas($ids) . ") AND fecha >= ? AND fecha < ? AND estado = 'completada'
                  GROUP BY negocio_id, HOUR(fecha)", [...$ids, $f, self::mover($f, 1)]) as $r) {
                $salida[$f][$r['negocio_id']][$r['h']] = [self::monto($r['m']), (int)$r['n']];
            }
            $salida[$f] = (object)array_map(fn($h) => (object)$h, $salida[$f]);
        }
        return $salida;
    }

    /** @return list<array{id:int,nombre:string,color:string,activo:bool}> */
    private static function negocios(array $ids): array
    {
        if (!$ids) return [];
        return array_map(fn($n) => [
            'id' => (int)$n['id'], 'nombre' => $n['nombre'], 'activo' => (bool)$n['activo'],
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)$n['color']) ? $n['color'] : \color_por_id((int)$n['id']),
        ], Database::todos('SELECT id, nombre, color, activo FROM negocios WHERE id IN (' . self::marcas($ids) . ') ORDER BY nombre', $ids));
    }

    /** Lo que está pasando ahora en cada negocio: cajas abiertas y personal en turno. */
    private static function presente(array $negocios, array $ve, string $hoy): array
    {
        if (!$negocios) return [];
        $ids = array_column($negocios, 'id');
        $ph = self::marcas($ids);
        $cajas = $primera = $equipo = $cajaDe = [];
        if ($ve['caja']) {
            foreach (Database::todos("SELECT negocio_id, caja, usuario_apertura, abierto_en FROM caja_sesiones
                 WHERE negocio_id IN ($ph) AND estado = 'abierta' ORDER BY abierto_en", $ids) as $c) {
                $cajas[$c['negocio_id']][] = $c['caja'] ?: 'Caja';
                $primera[$c['negocio_id']] ??= $c['abierto_en'];
                $cajaDe[$c['negocio_id'] . '-' . $c['usuario_apertura']] = $c['caja'];
            }
            // Si hoy ya se abrió y cerró otra caja antes, el negocio abrió a esa hora.
            if ($cajas) foreach (Database::todos("SELECT negocio_id, MIN(abierto_en) a FROM caja_sesiones
                 WHERE negocio_id IN ($ph) AND abierto_en >= ? GROUP BY negocio_id", [...$ids, $hoy]) as $c) {
                if (isset($primera[$c['negocio_id']])) $primera[$c['negocio_id']] = min($primera[$c['negocio_id']], $c['a']);
            }
        }
        if ($ve['personal']) {
            $avatares = \avatares_disponibles();
            foreach (Database::todos("SELECT j.negocio_id, j.abierta_en, u.id, u.nombre, u.color, u.avatar
                  FROM jornadas_trabajador j JOIN trabajadores t ON t.id = j.trabajador_id JOIN usuarios u ON u.id = t.usuario_id
                 WHERE j.estado = 'abierta' AND j.negocio_id IN ($ph) ORDER BY j.abierta_en", $ids) as $p) {
                $equipo[$p['negocio_id']][] = [
                    'nombre' => $p['nombre'], 'desde' => self::cuando($p['abierta_en'], $hoy),
                    'caja' => $cajaDe[$p['negocio_id'] . '-' . $p['id']] ?? '',
                    'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)$p['color']) ? $p['color'] : '#1565c0',
                    'avatar' => isset($avatares[(string)$p['avatar']]) ? $p['avatar'] : '',
                ];
            }
        }
        return array_map(fn($n) => $n + [
            'cajas' => $cajas[$n['id']] ?? [], 'equipo' => $equipo[$n['id']] ?? [],
            'desde' => isset($primera[$n['id']]) ? self::cuando($primera[$n['id']], $hoy) : '',
        ], $negocios);
    }

    /** "las 08:00" si fue hoy; "el 29 dic." si fue otro día. */
    private static function cuando(string $momento, string $hoy): string
    {
        return str_starts_with($momento, $hoy) ? 'las ' . substr($momento, 11, 5) : 'el ' . self::dia($momento);
    }

    private static function dia(string $momento): string
    {
        return (int)substr($momento, 8, 2) . ' ' . ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'][(int)substr($momento, 5, 2) - 1] . '.';
    }

    private static function diaHora(string $momento): string
    {
        return self::dia($momento) . ' · ' . substr($momento, 11, 5);
    }

    /**
     * "Requiere atención", en orden de urgencia. Mismas fuentes y condiciones que cada
     * módulo. Un aviso no se marca como leído: desaparece cuando se resuelve.
     * negocio = 0 es un pendiente que quedó sin negocio asociado.
     */
    private static function avisos(array $ids, array $ve, int $ahora): array
    {
        $ph = self::marcas($ids);
        $limite = date('Y-m-d H:i:s', $ahora - self::HORAS_AVISO * 3600);
        $clp = fn($m) => \clp((float)$m) ?: '$0';
        $avisos = [];
        $poner = function (string $id, int $negocio, string $icono, string $nombre, string $sub, string $detalle, string $area, string $url, array $datos) use (&$avisos): void {
            $avisos[] = compact('id', 'negocio', 'icono', 'nombre', 'sub', 'detalle', 'area', 'url', 'datos');
        };
        $agrupar = function (array $filas): array {
            $g = [];
            foreach ($filas as $f) $g[(int)$f['negocio_id']][] = $f;
            return $g;
        };
        /** Hasta cinco líneas de detalle; el resto se ve en su módulo. */
        $lineas = function (array $filas, callable $f): array {
            $l = array_map($f, array_slice($filas, 0, 5));
            if (count($filas) > 5) $l[] = ['Otros', (string)(count($filas) - 5)];
            return $l;
        };

        if ($ve['caja']) foreach (Database::todos(
            "SELECT s.id, s.negocio_id, s.caja, s.abierto_en, u.nombre FROM caja_sesiones s LEFT JOIN usuarios u ON u.id = s.usuario_apertura
              WHERE s.negocio_id IN ($ph) AND s.estado = 'abierta' AND s.abierto_en <= ? ORDER BY s.abierto_en", [...$ids, $limite]) as $c) {
            $h = (int)floor(($ahora - strtotime($c['abierto_en'])) / 3600);
            $poner('caja' . $c['id'], (int)$c['negocio_id'], 'AlarmClock',
                'Caja abierta hace ' . ($h < 48 ? "$h horas" : intdiv($h, 24) . ' días'), $c['caja'] ?: 'Caja',
                'Sigue abierta desde otra jornada. Revisa si falta cerrarla.', 'Caja', 'caja.php',
                [['Abierta', self::diaHora($c['abierto_en'])], ['Abrió', $c['nombre'] ?: 'Sin registro']]);
        }

        if ($ve['revision']) {
            $porTipo = ['bloqueada' => [], 'diferencia' => []];
            foreach (Database::todos("SELECT negocio_id, tipo, payload, creado_en FROM ventas_revision
                 WHERE estado = 'pendiente' AND (negocio_id IS NULL OR negocio_id IN ($ph)) ORDER BY creado_en LIMIT 500", $ids) as $f) {
                $p = json_decode((string)$f['payload'], true) ?: [];
                $f['monto'] = array_sum(array_map(fn($x) => (float)($x['monto'] ?? 0), array_filter((array)($p['pagos'] ?? []), 'is_array')));
                $f['cuando'] = date('Y-m-d H:i:s', strtotime((string)($p['creado_en'] ?? '')) ?: (int)strtotime($f['creado_en']));
                $porTipo[$f['tipo'] === 'diferencia' ? 'diferencia' : 'bloqueada'][] = $f;
            }
            foreach ($porTipo as $tipo => $filas) foreach ($agrupar($filas) as $nid => $l) {
                $n = count($l);
                $poner(($tipo === 'bloqueada' ? 'rev' : 'dif') . $nid, $nid, 'ReceiptText',
                    $tipo === 'bloqueada' ? ($n === 1 ? 'Venta por regularizar' : "$n ventas por regularizar")
                                          : ($n === 1 ? 'Venta con diferencias' : "$n ventas con diferencias"),
                    $clp(array_sum(array_column($l, 'monto'))),
                    $tipo === 'bloqueada' ? 'Se cobró, pero no se pudo registrar. Todavía no está sumada en las ventas.'
                                          : 'El precio, la promoción o el producto cambió desde que se cobró. Ya está sumada en las ventas; solo falta revisarla.',
                    'Ventas por revisar', 'configuracion_auditoria.php?tab=pendientes&estado_vr=pendiente' . ($nid ? "&negocio_vr=$nid" : ''),
                    $lineas($l, fn($f) => ['Venta del ' . self::diaHora($f['cuando']), $clp($f['monto'])]));
            }
            foreach ($agrupar(Database::todos("SELECT f.negocio_id, f.efectivo, v.fecha FROM ventas_fuera_cierre f JOIN ventas v ON v.id = f.venta_id
                 WHERE f.negocio_id IN ($ph) AND f.conciliacion = 'pendiente' ORDER BY v.fecha", $ids)) as $nid => $l) {
                $poner("efe$nid", $nid, 'Banknote', 'Efectivo por conciliar', $clp(array_sum(array_column($l, 'efectivo'))),
                    'Se cobró en efectivo y se registró después de cerrar la caja. Falta indicar si ese dinero ya estaba en el arqueo.',
                    'Ventas por revisar', "configuracion_auditoria.php?tab=pendientes&estado_vr=fuera_cierre&negocio_vr=$nid",
                    $lineas($l, fn($f) => ['Venta del ' . self::diaHora($f['fecha']), $clp($f['efectivo'])]));
            }
        }

        if ($ve['personal']) {
            $filas = [];
            foreach (Database::todos("SELECT c.fecha, c.valor_propuesto, u.nombre, j.negocio_id,
                        (SELECT MIN(un.negocio_id) FROM usuario_negocio un WHERE un.usuario_id = u.id) asignado
                   FROM correcciones_asistencia c JOIN trabajadores t ON t.id = c.trabajador_id JOIN usuarios u ON u.id = t.usuario_id
                   LEFT JOIN jornadas_trabajador j ON j.id = c.jornada_id
                  WHERE c.estado = 'pendiente' ORDER BY c.creado_en") as $c) {
                $propuesto = json_decode((string)$c['valor_propuesto'], true);
                $c['negocio_id'] = (int)($c['negocio_id'] ?? $propuesto['negocio_id'] ?? $c['asignado'] ?? 0);
                if (!$c['negocio_id'] || in_array($c['negocio_id'], $ids, true)) $filas[] = $c;
            }
            foreach ($agrupar($filas) as $nid => $l) {
                $n = count($l);
                $poner("cor$nid", $nid, 'Clock3', $n === 1 ? 'Corrección de asistencia' : 'Correcciones de asistencia', $n . ($n === 1 ? ' solicitud' : ' solicitudes'),
                    'Hay marcaciones que el personal pidió corregir. Falta aprobarlas o rechazarlas.', 'Correcciones',
                    'asistencia_correcciones.php?estado=pendiente', $lineas($l, fn($c) => [$c['nombre'], 'Día ' . self::dia($c['fecha'])]));
            }
        }

        // Mismas condiciones que Reposicion::contadorAccion(), con el detalle de cada una.
        if ($ve['reposicion']) {
            $porHacer = ['pre' => [], 'rec' => []];
            foreach (Database::todos("SELECT s.id, s.estado, s.actualizado_en, s.negocio_entrega_id e, s.negocio_solicitante_id p, ne.nombre entrega, np.nombre pide,
                        (SELECT COUNT(*) FROM reposicion_items i WHERE i.solicitud_id = s.id) productos
                   FROM reposicion_solicitudes s JOIN negocios ne ON ne.id = s.negocio_entrega_id JOIN negocios np ON np.id = s.negocio_solicitante_id
                  WHERE s.estado IN ('pendiente', 'en_preparacion', 'enviado') ORDER BY s.id") as $s) {
                $tipo = $s['estado'] === 'enviado' ? 'rec' : 'pre';
                $s['negocio_id'] = (int)$s[$tipo === 'rec' ? 'p' : 'e'];
                $s['otro'] = $s[$tipo === 'rec' ? 'entrega' : 'pide'];
                if (in_array($s['negocio_id'], $ids, true)) $porHacer[$tipo][] = $s;
            }
            foreach ($porHacer as $tipo => $filas) foreach ($agrupar($filas) as $nid => $l) {
                $n = count($l); $u = array_sum(array_column($l, 'productos'));
                $que = $tipo === 'pre' ? 'por preparar' : 'por recibir';
                $poner("$tipo$nid", $nid, 'PackageOpen', $n === 1 ? "Reposición $que" : "$n reposiciones $que", $u . ($u === 1 ? ' producto' : ' productos'),
                    $tipo === 'pre' ? 'Otro negocio pidió mercadería y falta prepararla o enviarla.' : 'La mercadería ya fue enviada. Falta confirmar lo que llegó.',
                    'Solicitar', "reposicion.php?negocio_id=$nid&tab=" . ($tipo === 'pre' ? 'recibidas' : 'realizadas'),
                    $lineas($l, fn($s) => [($tipo === 'pre' ? 'Pidió ' : 'Envió ') . $s['otro'], $s['productos'] . ((int)$s['productos'] === 1 ? ' producto' : ' productos')]));
            }
        }

        if ($ve['compras']) foreach ($agrupar(Database::todos(
            "SELECT negocio_id, numero_factura, proveedor, total FROM facturas
              WHERE negocio_id IN ($ph) AND eliminada_en IS NULL AND confianza < 0.7 ORDER BY fecha DESC, id DESC", $ids)) as $nid => $l) {
            $n = count($l);
            $poner("fac$nid", $nid, 'Files', $n === 1 ? 'Factura por revisar' : "$n facturas por revisar", 'Confirmar datos',
                'La lectura dejó datos por confirmar.', 'Facturas', "panel_facturas.php?negocio=$nid",
                $lineas($l, fn($f) => [trim(($f['proveedor'] ?: 'Factura') . ($f['numero_factura'] ? ' · N.º ' . $f['numero_factura'] : '')), $clp($f['total'])]));
        }

        // Mismo saldo que Fiados: cargos menos abonos de cada cliente activo.
        if ($ve['fiados']) foreach ($agrupar(Database::todos(
            "SELECT c.negocio_id, TRIM(CONCAT(c.nombre, ' ', COALESCE(c.apellido, ''))) nombre, COALESCE(f.m, 0) - COALESCE(a.m, 0) saldo
               FROM clientes c
               LEFT JOIN (SELECT cliente_id, SUM(monto) m FROM fiados GROUP BY cliente_id) f ON f.cliente_id = c.id
               LEFT JOIN (SELECT cliente_id, SUM(monto) m FROM abonos GROUP BY cliente_id) a ON a.cliente_id = c.id
              WHERE c.negocio_id IN ($ph) AND c.activo = 1 AND COALESCE(f.m, 0) - COALESCE(a.m, 0) > 0 ORDER BY saldo DESC", $ids)) as $nid => $l) {
            $n = count($l); $suma = $clp(array_sum(array_column($l, 'saldo')));
            $poner("deu$nid", $nid, 'HandCoins', $n === 1 ? '1 cliente con deuda' : "$n clientes con deuda", $suma,
                'Saldos de fiados pendientes de pago.', 'Fiados', "fiados.php?negocio=$nid",
                [...$lineas($l, fn($c) => [$c['nombre'], $clp($c['saldo'])]), ['Saldo total', $suma]]);
        }

        // Problemas sin resolver y sugerencias sin revisar. Van directo a la bandeja ya filtrada.
        if ($ve['reportes']) {
            $contar = fn(array $l, string $campo, $valor): int => count(array_filter($l, fn($r) => $r[$campo] == $valor));
            foreach ($agrupar(array_map(fn($r) => ['negocio_id' => in_array((int)$r['negocio_id'], $ids, true) ? (int)$r['negocio_id'] : 0] + $r, Reporte::abiertos())) as $nid => $l) {
                foreach (['problema' => $l, 'sugerencia' => array_filter($l, fn($r) => $r['estado'] === 'pendiente')] as $tipo => $grupo) {
                    $grupo = array_values(array_filter($grupo, fn($r) => $r['tipo'] === $tipo));
                    if (!$n = count($grupo)) continue;
                    $criticos = $contar($grupo, 'prioridad', 1); $pendientes = $contar($grupo, 'estado', 'pendiente');
                    $partes = [];
                    if ($criticos) $partes[] = $criticos . ($criticos === 1 ? ' crítico' : ' críticos');
                    if ($pendientes) $partes[] = $pendientes . ($pendientes === 1 ? ' pendiente' : ' pendientes') . ' de revisión';
                    $poner(($tipo === 'problema' ? 'rep' : 'sug') . $nid, $nid, 'MessageSquareWarning',
                        $tipo === 'problema' ? ($n === 1 ? '1 problema reportado' : "$n problemas reportados") : ($n === 1 ? '1 sugerencia nueva' : "$n sugerencias nuevas"),
                        $tipo === 'sugerencia' ? 'Por revisar' : (implode(' · ', $partes) ?: 'En proceso'), 'Avisos enviados por el personal.', 'Reportes',
                        'reportes.php?tipo=' . $tipo . '&estado=' . ($tipo === 'problema' ? 'abiertos' : 'pendiente') . ($nid ? "&negocio=$nid" : ''), []);
                    $avisos[count($avisos) - 1]['directo'] = true;
                }
            }
        }

        if ($ve['personal']) foreach (Database::todos(
            "SELECT j.id, j.negocio_id, j.trabajador_id, j.abierta_en, u.nombre FROM jornadas_trabajador j
               JOIN trabajadores t ON t.id = j.trabajador_id JOIN usuarios u ON u.id = t.usuario_id
              WHERE j.negocio_id IN ($ph) AND j.estado = 'abierta' AND j.abierta_en <= ? ORDER BY j.abierta_en", [...$ids, $limite]) as $j) {
            $poner('jor' . $j['id'], (int)$j['negocio_id'], 'Users', 'Jornada sin cerrar', $j['nombre'],
                'Lleva más de ' . self::HORAS_AVISO . ' horas abierta. Es probable que falte marcar la salida.', 'Planilla',
                'asistencia_planilla.php?trabajador_id=' . (int)$j['trabajador_id'], [['Entrada', self::diaHora($j['abierta_en'])]]);
        }
        return $avisos;
    }
}
