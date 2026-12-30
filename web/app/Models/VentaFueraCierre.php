<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * "Ventas fuera de cierre" (tabla `ventas_fuera_cierre`): ventas que quedaron en
 * revisión porque su caja se cerró antes de que lograran subir, y que un
 * administrador autorizó a registrar después (Auditoría → "Regularizar").
 *
 * Reglas (ver web/CLAUDE.md "Ventas fuera de cierre"):
 *  - La venta queda en `ventas` con su fecha, caja y vendedora ORIGINALES.
 *  - El corte de esa caja (`cortes`, `caja_sesiones`) NO se modifica nunca. Los
 *    informes que suman cortes agregan estas ventas aparte, con sumas().
 *  - La caja abierta hoy no se entera: la venta apunta a su sesión original.
 *  - `venta_id` es la clave primaria: una venta se regulariza una sola vez.
 *  - La diferencia de efectivo del arqueo se CONCILIA (se explica), no se corrige.
 */
final class VentaFueraCierre
{
    public const CONCILIACIONES = [
        'pendiente'  => 'Por conciliar',
        'en_caja'    => 'El efectivo estaba en esa caja',
        'no_en_caja' => 'El efectivo no estaba en esa caja',
        'no_aplica'  => 'Sin efectivo',
    ];

    /**
     * Todo lo que el administrador necesita ver antes de autorizar. Solo lee.
     * 'error' trae el motivo si la venta no se puede regularizar.
     */
    public static function preparar(array $fila): array
    {
        $r = ['error' => null, 'fecha' => null, 'efectivo' => 0.0, 'posterior' => false, 'cerrado_en' => null,
              'diferencia' => null, 'corte_id' => null, 'efectivo_previo' => 0.0, 'parecidas' => [], 'conteos' => []];
        $datos = json_decode((string)$fila['payload'], true);
        if (!is_array($datos)) return ['error' => 'Los datos guardados de esta venta no se pueden leer.'] + $r;
        try {
            $a = Venta::atribuir($datos, false, true);
            if ($a['motivo'] !== null) throw new \RuntimeException($a['motivo']);
            $c = Venta::prepararCobro($datos, $a['sesion'], true);
            self::exigirPagosLibres($datos, (int)$a['sesion']['negocio_id']);
        } catch (\RuntimeException $e) {
            return ['error' => $e instanceof \PDOException ? 'Error interno al revisar la venta.' : $e->getMessage()] + $r;
        }
        $s = $a['sesion'];
        $ts = strtotime((string)($datos['creado_en'] ?? '')) ?: strtotime((string)$fila['creado_en']);
        $r['fecha'] = date('Y-m-d H:i:s', $ts);
        $r['cerrado_en'] = $s['cerrado_en'];
        $r['posterior'] = $ts > strtotime((string)$s['cerrado_en']);
        foreach ($c['pagos'] as $p) if ($p['medio'] === 'efectivo') $r['efectivo'] += (float)$p['monto'];
        $r['diferencia'] = $s['diferencia'] !== null ? (float)$s['diferencia'] : null;
        $r['corte_id'] = $s['corte_id'] ? (int)$s['corte_id'] : null;
        $r['efectivo_previo'] = self::efectivoDeSesion((int)$s['id']);
        $total = array_sum(array_column($c['pagos'], 'monto'));
        $r['parecidas'] = self::parecidas((int)$s['negocio_id'], (string)$fila['uuid'], $total, $c['items'], $r['fecha']);
        $r['conteos'] = self::conteosPosteriores((int)$s['negocio_id'], $c['items'], $r['fecha']);
        return $r;
    }

    /**
     * Registra una venta en revisión cuya caja ya se cerró. Solo administrador.
     *
     * Seguro ante doble clic, dos administradores a la vez y reenvíos de la
     * caja: bloquea la fila, el uuid de la venta es único y venta_id también.
     * No cobra nada: como mucho enlaza el pago de Mercado Pago que YA existía.
     *
     * $omitirStock: productos que no se descuentan porque un conteo o ajuste
     * posterior a la venta ya los dejó en su cantidad real.
     *
     * @return array la venta registrada
     */
    public static function regularizar(int $revisionId, array $admin, array $omitirStock = [],
                                       string $conciliacion = 'pendiente', string $nota = ''): array
    {
        self::exigirAdmin($admin);
        [$conciliacion, $nota] = self::validarConciliacion($conciliacion, $nota, true);
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $f = Database::uno('SELECT * FROM ventas_revision WHERE id = ? FOR UPDATE', [$revisionId]);
            if (!$f || $f['estado'] !== 'pendiente' || $f['tipo'] !== 'bloqueada') {
                throw new \RuntimeException('Esa venta ya no está pendiente.');
            }
            $datos = json_decode((string)$f['payload'], true);
            if (!is_array($datos)) throw new \RuntimeException('Los datos guardados de esta venta no se pueden leer.');
            if ($ya = Venta::porUuid((string)$f['uuid'])) {
                throw new \RuntimeException('Esa venta ya está registrada como N° ' . $ya['folio'] . '. No se registró de nuevo.');
            }
            $a = Venta::atribuir($datos, false, true);
            if ($a['motivo'] !== null) throw new \RuntimeException($a['motivo']);
            $s = $a['sesion'];
            $negocioId = (int)$s['negocio_id'];
            if (!\puede_ver_negocio($admin, $negocioId)) throw new \RuntimeException('No tienes acceso a ese negocio.');
            self::exigirPagosLibres($datos, $negocioId);
            $c = Venta::prepararCobro($datos, $s, true);

            // Solo se puede omitir un producto que de verdad tuvo un conteo o
            // ajuste después: nunca se confía en los ids que manda el formulario.
            $fecha = trim((string)($datos['creado_en'] ?? '')) ?: (string)$f['creado_en'];
            $ts = strtotime($fecha) ?: strtotime((string)$f['creado_en']);
            $omitidos = array_filter(self::conteosPosteriores($negocioId, $c['items'], date('Y-m-d H:i:s', $ts)),
                fn($x) => in_array((int)$x['producto_id'], array_map('intval', $omitirStock), true));

            $r = Venta::registrar($a['usuario'], $s, (string)$f['uuid'], $c['items'], $c['pagos'], $c['pago_con'],
                'offline', '', $c['cliente_id'], $fecha, true,
                ['omitir_stock' => array_map('intval', array_column($omitidos, 'producto_id'))]);
            $venta = $r['venta'];
            if ($r['duplicada']) throw new \RuntimeException('Esa venta ya está registrada como N° ' . $venta['folio'] . '.');

            $efectivo = 0.0;
            foreach ($c['pagos'] as $p) if ($p['medio'] === 'efectivo') $efectivo += (float)$p['monto'];
            if ($efectivo <= 0) { $conciliacion = 'no_aplica'; $nota = ''; }
            $decidida = in_array($conciliacion, ['en_caja', 'no_en_caja'], true);
            $nombre = mb_substr((string)($admin['nombre'] ?? 'Administrador'), 0, 150);
            Database::consultar(
                "INSERT INTO ventas_fuera_cierre
                   (venta_id, revision_id, negocio_id, caja_sesion_id, corte_id, efectivo, posterior_cierre,
                    inventario_omitido, regularizada_en, regularizada_por, regularizada_nombre,
                    conciliacion, conciliacion_nota, conciliada_en, conciliada_por, conciliada_nombre)
                 VALUES (?,?,?,?,?,?,?,?,NOW(),?,?,?,?,IF(?,NOW(),NULL),?,?)",
                [(int)$venta['id'], $revisionId, $negocioId, (int)$s['id'], $s['corte_id'], $efectivo,
                 strtotime((string)$venta['fecha']) > strtotime((string)$s['cerrado_en']) ? 1 : 0,
                 $omitidos ? mb_substr(implode(', ', array_column($omitidos, 'nombre')), 0, 255) : null,
                 (int)$admin['id'], $nombre, $conciliacion, $nota !== '' ? $nota : null,
                 $decidida ? 1 : 0, $decidida ? (int)$admin['id'] : null, $decidida ? $nombre : null]
            );
            Database::consultar(
                "UPDATE ventas_revision
                    SET estado = 'registrada', venta_id = ?, resuelto_en = NOW(), resuelto_por = ?, responsable_nombre = ?,
                        intentos = intentos + 1, ultimo_intento_en = NOW(), ultimo_error = NULL
                  WHERE id = ?",
                [(int)$venta['id'], (int)$admin['id'], $nombre, $revisionId]
            );
            $pdo->commit();
            return $venta;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw new \RuntimeException(VentaRevision::anotarFallo($revisionId, $e));
        }
    }

    /**
     * Deja constancia de qué pasó con el efectivo de una venta fuera de cierre.
     * No mueve plata ni toca el corte. Se puede corregir después: devuelve el
     * valor anterior para que Auditoría guarde el antes y el después.
     */
    public static function conciliar(int $ventaId, array $admin, string $resultado, string $nota): array
    {
        self::exigirAdmin($admin);
        [$resultado, $nota] = self::validarConciliacion($resultado, $nota, false);
        $f = Database::uno('SELECT * FROM ventas_fuera_cierre WHERE venta_id = ?', [$ventaId]);
        if (!$f || !\puede_ver_negocio($admin, (int)$f['negocio_id'])) throw new \RuntimeException('Esa venta no existe.');
        if ((float)$f['efectivo'] <= 0) throw new \RuntimeException('Esa venta no tuvo efectivo: no hay nada que conciliar.');
        Database::consultar(
            "UPDATE ventas_fuera_cierre
                SET conciliacion = ?, conciliacion_nota = ?, conciliada_en = NOW(), conciliada_por = ?, conciliada_nombre = ?
              WHERE venta_id = ?",
            [$resultado, $nota !== '' ? $nota : null, (int)$admin['id'], mb_substr((string)($admin['nombre'] ?? ''), 0, 150), $ventaId]
        );
        return $f;
    }

    // ---- Lecturas para Ingresos, Caja y el panel del negocio ----

    private const SQL_LISTA =
        "SELECT x.*, v.folio, v.fecha, v.total, v.estado AS venta_estado, n.nombre AS negocio,
                cs.caja, cs.cerrado_en, COALESCE(u.nombre, vr.vendedora_nombre) AS vendedora, v.usuario_id,
                (SELECT GROUP_CONCAT(p.medio ORDER BY p.id SEPARATOR ', ') FROM venta_pagos p WHERE p.venta_id = v.id) AS medios
           FROM ventas_fuera_cierre x
           JOIN ventas v ON v.id = x.venta_id
           JOIN negocios n ON n.id = x.negocio_id
           LEFT JOIN caja_sesiones cs ON cs.id = x.caja_sesion_id
           LEFT JOIN usuarios u ON u.id = v.usuario_id
           LEFT JOIN ventas_revision vr ON vr.id = x.revision_id";

    /** Las de un corte (detalle del corte). */
    public static function deCorte(int $corteId): array
    {
        return Database::todos(self::SQL_LISTA . ' WHERE x.corte_id = ? ORDER BY v.fecha, v.id', [$corteId]);
    }

    /** Las del período, por la fecha ORIGINAL de la venta (panel de Ingresos). */
    public static function listado(array $ids, string $desde, string $hasta, int $cajeroId = 0): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return Database::todos(
            self::SQL_LISTA . " LEFT JOIN cortes c ON c.id = x.corte_id
              WHERE x.negocio_id IN ($ph) AND DATE(v.fecha) BETWEEN ? AND ?" . ($cajeroId ? ' AND c.cajero_id = ?' : '')
            . ' ORDER BY v.fecha DESC, v.id DESC LIMIT 200',
            $cajeroId ? [...$ids, $desde, $hasta, $cajeroId] : [...$ids, $desde, $hasta]
        );
    }

    /**
     * Lo vendido fuera de cierre en el período, para sumarlo a los totales que
     * salen de `cortes`. $por: 'negocio' | 'dia'. Devuelve [clave => monto].
     */
    public static function sumas(array $ids, string $desde, string $hasta, string $por): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $clave = $por === 'dia' ? 'DATE(v.fecha)' : 'v.negocio_id';
        $mapa = [];
        foreach (Database::todos(
            "SELECT $clave AS k, SUM(v.total) AS m
               FROM ventas_fuera_cierre x JOIN ventas v ON v.id = x.venta_id
              WHERE v.negocio_id IN ($ph) AND v.estado = 'completada' AND DATE(v.fecha) BETWEEN ? AND ?
              GROUP BY k",
            [...$ids, $desde, $hasta]
        ) as $f) $mapa[$f['k']] = (float)$f['m'];
        return $mapa;
    }

    /** ['n' => cantidad, 'total' => monto, 'efectivo' => ..., 'tarjeta' => ..., ...] de un negocio en el período. */
    public static function resumen(int $negocioId, string $desde, string $hasta): array
    {
        $r = ['n' => 0, 'total' => 0.0, 'efectivo' => 0.0, 'tarjeta' => 0.0, 'transferencia' => 0.0, 'credito' => 0.0];
        $cond = "v.negocio_id = ? AND v.estado = 'completada' AND DATE(v.fecha) BETWEEN ? AND ?";
        $f = Database::uno("SELECT COUNT(*) n, COALESCE(SUM(v.total),0) t
                              FROM ventas_fuera_cierre x JOIN ventas v ON v.id = x.venta_id WHERE $cond", [$negocioId, $desde, $hasta]);
        $r['n'] = (int)$f['n'];
        $r['total'] = (float)$f['t'];
        if ($r['n']) foreach (Database::todos(
            "SELECT p.medio, SUM(p.monto) m FROM ventas_fuera_cierre x JOIN ventas v ON v.id = x.venta_id
               JOIN venta_pagos p ON p.venta_id = v.id WHERE $cond GROUP BY p.medio", [$negocioId, $desde, $hasta]
        ) as $p) if (isset($r[$p['medio']])) $r[$p['medio']] = (float)$p['m'];
        return $r;
    }

    /** ¿Esta venta se registró fuera de cierre? */
    public static function esDe(int $ventaId): bool
    {
        return (bool)Database::valor('SELECT 1 FROM ventas_fuera_cierre WHERE venta_id = ?', [$ventaId]);
    }

    /** Efectivo fuera de cierre que SÍ pasó por el arqueo de ese turno (vendido antes de cerrar). */
    public static function efectivoDeSesion(int $sesionId): float
    {
        return (float)Database::valor(
            "SELECT COALESCE(SUM(x.efectivo),0) FROM ventas_fuera_cierre x JOIN ventas v ON v.id = x.venta_id
              WHERE x.caja_sesion_id = ? AND x.posterior_cierre = 0 AND v.estado = 'completada'",
            [$sesionId]
        );
    }

    // ---- Comprobaciones ----

    private static function exigirAdmin(array $u): void
    {
        if (($u['rol'] ?? '') !== 'admin') throw new \RuntimeException('Solo un administrador puede hacer esto.');
    }

    private static function validarConciliacion(string $resultado, string $nota, bool $puedeEsperar): array
    {
        $nota = mb_substr(trim($nota), 0, 255);
        if ($puedeEsperar && in_array($resultado, ['', 'pendiente'], true)) return ['pendiente', $nota];
        if (!in_array($resultado, ['en_caja', 'no_en_caja'], true)) throw new \RuntimeException('Indica qué pasó con el efectivo.');
        if ($resultado === 'no_en_caja' && $nota === '') {
            throw new \RuntimeException('Escribe una nota que explique dónde quedó ese efectivo.');
        }
        return [$resultado, $nota];
    }

    /**
     * Si el pago de Mercado Pago de esta venta ya quedó asociado a OTRA venta, es
     * que alguien ya la registró a mano: registrarla de nuevo la duplicaría.
     */
    public static function exigirPagosLibres(array $datos, int $negocioId): void
    {
        foreach ((array)($datos['pagos'] ?? []) as $p) {
            foreach (['orden_id' => 'mp_point_orden', 'reserva_token' => 'transferencia_reservas'] as $campo => $tabla) {
                if (empty($p[$campo])) continue;
                $o = Database::uno("SELECT v.folio, v.uuid FROM $tabla t JOIN ventas v ON v.id = t.venta_id
                                     WHERE t.id = ? AND t.negocio_id = ?", [(int)$p[$campo], $negocioId]);
                if ($o && $o['uuid'] !== (string)($datos['uuid'] ?? '')) {
                    throw new \RuntimeException('El pago de Mercado Pago de esta venta ya está asociado a la venta N° '
                        . $o['folio'] . '. Si es la misma, descártala con el motivo «Ya se registró a mano».');
                }
            }
        }
    }

    /** Ventas ya registradas, iguales en total y productos, en las 24 horas siguientes (¿la digitaron de nuevo?). */
    private static function parecidas(int $negocioId, string $uuid, float $total, array $items, string $fecha): array
    {
        $huella = function (array $ls): string {
            $k = array_map(fn($l) => trim((string)(($l['codigo'] ?? '') ?: ($l['nombre'] ?? ''))) . '×' . (float)($l['cantidad'] ?? 1), $ls);
            sort($k);
            return implode('|', $k);
        };
        $buscada = $huella($items);
        $r = [];
        foreach (Database::todos(
            "SELECT v.id, v.folio, v.fecha, v.total, u.nombre AS vendedora FROM ventas v LEFT JOIN usuarios u ON u.id = v.usuario_id
              WHERE v.negocio_id = ? AND v.estado = 'completada' AND v.uuid <> ? AND ABS(v.total - ?) < 1
                AND v.fecha BETWEEN ? - INTERVAL 5 MINUTE AND ? + INTERVAL 1 DAY ORDER BY v.fecha LIMIT 40",
            [$negocioId, $uuid, $total, $fecha, $fecha]
        ) as $v) {
            if ($huella(Database::todos('SELECT codigo, nombre, cantidad FROM venta_items WHERE venta_id = ?', [(int)$v['id']])) !== $buscada) continue;
            $r[] = $v;
            if (count($r) === 3) break;
        }
        return $r;
    }

    /** Productos de la venta con un conteo o ajuste de inventario hecho DESPUÉS de venderlos. */
    private static function conteosPosteriores(int $negocioId, array $items, string $fecha): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn($l) => (int)($l['producto_id'] ?? 0), $items))));
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return Database::todos(
            "SELECT m.producto_id, p.nombre, MAX(m.creado_en) AS cuando, MAX(m.tipo = 'inicial') AS es_conteo
               FROM inventario_movimientos m JOIN productos p ON p.id = m.producto_id
              WHERE m.negocio_id = ? AND m.producto_id IN ($ph) AND m.tipo IN ('inicial','ajuste') AND m.creado_en > ?
              GROUP BY m.producto_id, p.nombre",
            [$negocioId, ...$ids, $fecha]
        );
    }
}
