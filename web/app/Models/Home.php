<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Datos del tablero de inicio: cruza Ingresos (cortes), Facturas y Fiados
 * por negocio. Consultas propias (sin equivalente previo en ningún lib/*.php
 * — vivían sueltas dentro de home.php); los gastos se piden a
 * App\Models\Gasto, que sí envuelve lib/gastos.php.
 */
final class Home
{
    /**
     * Mapa negocio_id => total vendido en el período: los `cortes` más las ventas
     * fuera de cierre (que no están en ningún corte, ver VentaFueraCierre).
     */
    public static function ventasPorNegocio(array $ids, string $desde, string $hasta): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $mapa = [];
        foreach (Database::todos(
            "SELECT negocio_id, COALESCE(SUM(ventas_totales),0) v
               FROM cortes WHERE negocio_id IN ($ph) AND DATE(cerrado_en) BETWEEN ? AND ?
              GROUP BY negocio_id",
            [...$ids, $desde, $hasta]
        ) as $r) {
            $mapa[(int)$r['negocio_id']] = (float)$r['v'];
        }
        foreach (VentaFueraCierre::sumas($ids, $desde, $hasta, 'negocio') as $id => $m) {
            $mapa[(int)$id] = ($mapa[(int)$id] ?? 0.0) + $m;
        }
        return $mapa;
    }

    /** Total vendido (sin desglosar por negocio) en el período. */
    public static function ventasTotal(array $ids, string $desde, string $hasta): float
    {
        if (!$ids) return 0.0;
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return (float)Database::valor(
            "SELECT COALESCE(SUM(ventas_totales),0) FROM cortes
              WHERE negocio_id IN ($ph) AND DATE(cerrado_en) BETWEEN ? AND ?",
            [...$ids, $desde, $hasta]
        ) + array_sum(VentaFueraCierre::sumas($ids, $desde, $hasta, 'negocio'));
    }

    /** Ventas día a día del período (para el gráfico de barras). */
    public static function ventasPorDia(array $ids, string $desde, string $hasta): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $filas = Database::todos(
            "SELECT DATE(cerrado_en) d, COALESCE(SUM(ventas_totales),0) v
               FROM cortes WHERE negocio_id IN ($ph) AND DATE(cerrado_en) BETWEEN ? AND ?
              GROUP BY DATE(cerrado_en) ORDER BY d",
            [...$ids, $desde, $hasta]
        );
        $extra = VentaFueraCierre::sumas($ids, $desde, $hasta, 'dia');
        if (!$extra) return $filas;
        $mapa = array_column($filas, 'v', 'd');
        foreach ($extra as $d => $m) $mapa[$d] = (float)($mapa[$d] ?? 0) + $m;
        ksort($mapa);
        return array_map(fn($d, $v) => ['d' => $d, 'v' => $v], array_keys($mapa), $mapa);
    }

    /** Mapa negocio_id => ['m' => monto comprado, 'n' => cantidad de facturas] en el período. */
    public static function comprasPorNegocio(array $ids, string $desde, string $hasta): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $mapa = [];
        foreach (Database::todos(
            "SELECT negocio_id, COALESCE(SUM(total),0) m, COUNT(*) n
               FROM facturas WHERE negocio_id IN ($ph) AND eliminada_en IS NULL AND fecha BETWEEN ? AND ?
              GROUP BY negocio_id",
            [...$ids, $desde, $hasta]
        ) as $r) {
            $mapa[(int)$r['negocio_id']] = ['m' => (float)$r['m'], 'n' => (int)$r['n']];
        }
        return $mapa;
    }

    /**
     * Mapa negocio_id => ['n' => cantidad de ventas completadas, 'total' =>
     * monto total] en el período — para la cantidad de tickets y el ticket
     * promedio de "Estado por negocio" (Home de administrador). A
     * diferencia de ventasPorNegocio()/ventasPorDia() (que leen `cortes`,
     * el total del TURNO), esto lee `ventas` directo: un turno es una sola
     * fila en `cortes` pero puede tener muchos tickets, que es justo lo que
     * hace falta contar acá. Usa el índice ya existente
     * idx_venta_negocio_fecha — sin costo nuevo de consulta.
     */
    public static function ventasConteoPorNegocio(array $ids, string $desde, string $hasta): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $mapa = [];
        foreach (Database::todos(
            "SELECT negocio_id, COUNT(*) n, COALESCE(SUM(total),0) total FROM ventas
              WHERE negocio_id IN ($ph) AND estado = 'completada' AND DATE(fecha) BETWEEN ? AND ?
             GROUP BY negocio_id",
            [...$ids, $desde, $hasta]
        ) as $r) {
            $mapa[(int)$r['negocio_id']] = ['n' => (int)$r['n'], 'total' => (float)$r['total']];
        }
        return $mapa;
    }

    /**
     * Total vendido PERSONALMENTE por un vendedor (ventas.usuario_id = el
     * cajero que la hizo, no el negocio) en un rango de fechas — Home del
     * vendedor (Fase 1 de "Home vendedores", ver web/CLAUDE.md). A
     * diferencia de ventasPorNegocio()/ventasTotal() de arriba (que leen
     * `cortes`, el total del turno completo sin importar quién vendió),
     * esto lee `ventas` directo filtrado por usuario_id — así dos
     * vendedoras que comparten una misma caja en el día no se mezclan.
     * Excluye siempre las anuladas (estado='completada').
     */
    public static function misVentas(int $usuarioId, string $desde, string $hasta): float
    {
        return (float)Database::valor(
            "SELECT COALESCE(SUM(total),0) FROM ventas
              WHERE usuario_id = ? AND estado = 'completada' AND DATE(fecha) BETWEEN ? AND ?",
            [$usuarioId, $desde, $hasta]
        );
    }

    /**
     * Ventas personales de un vendedor agrupadas por día (Fase 2 de "Home
     * vendedores": el gráfico de evolución) — mismo criterio de
     * misVentas() de arriba (usuario_id, excluye anuladas), pero agrupado
     * para dibujar una curva en vez de un solo total.
     */
    public static function misVentasPorDia(int $usuarioId, string $desde, string $hasta): array
    {
        return Database::todos(
            "SELECT DATE(fecha) d, COALESCE(SUM(total),0) v FROM ventas
              WHERE usuario_id = ? AND estado = 'completada' AND DATE(fecha) BETWEEN ? AND ?
             GROUP BY DATE(fecha) ORDER BY d",
            [$usuarioId, $desde, $hasta]
        );
    }

    /** Igual que misVentasPorDia() pero agrupado por mes (para el gráfico anual). */
    public static function misVentasPorMes(int $usuarioId, string $desde, string $hasta): array
    {
        return Database::todos(
            "SELECT DATE_FORMAT(fecha, '%Y-%m') m, COALESCE(SUM(total),0) v FROM ventas
              WHERE usuario_id = ? AND estado = 'completada' AND DATE(fecha) BETWEEN ? AND ?
             GROUP BY DATE_FORMAT(fecha, '%Y-%m') ORDER BY m",
            [$usuarioId, $desde, $hasta]
        );
    }

    /** Productos nuevos que este vendedor agregó al catálogo en el período (Fase 2: "Mi actividad"). */
    public static function misProductosNuevos(int $usuarioId, string $desde, string $hasta): int
    {
        return (int)Database::valor(
            "SELECT COUNT(*) FROM auditoria
              WHERE usuario_id = ? AND modulo = 'productos' AND accion = 'crear_producto'
                AND DATE(creado_en) BETWEEN ? AND ?",
            [$usuarioId, $desde, $hasta]
        );
    }

    /**
     * Productos DISTINTOS a los que este vendedor les cambió precio_venta o
     * precio_costo de verdad en el período (Fase 2: "Mi actividad") —
     * nunca cuenta una edición general (nombre, categoría, etc. sin tocar
     * el precio) ni cuenta el mismo producto más de una vez aunque se le
     * haya tocado el precio varias veces ese mismo período (pedido
     * explícito del dueño: evitar inflar la actividad con ediciones
     * repetitivas del mismo producto).
     */
    public static function misPreciosModificados(int $usuarioId, string $desde, string $hasta): int
    {
        $filas = Database::todos(
            "SELECT referencia_id, detalle FROM auditoria
              WHERE usuario_id = ? AND modulo = 'productos' AND accion = 'editar_producto'
                AND DATE(creado_en) BETWEEN ? AND ?",
            [$usuarioId, $desde, $hasta]
        );
        $productos = [];
        foreach ($filas as $f) {
            $diff = json_decode($f['detalle'] ?? '', true) ?: [];
            if (isset($diff['precio_venta']) || isset($diff['precio_costo'])) {
                $productos[(int)$f['referencia_id']] = true;
            }
        }
        return count($productos);
    }

    /** Facturas que este vendedor subió por la web en el período (Fase 2: "Mi actividad"). */
    public static function misFacturasRegistradas(int $usuarioId, string $desde, string $hasta): int
    {
        return (int)Database::valor(
            "SELECT COUNT(*) FROM facturas
              WHERE creada_por = ? AND eliminada_en IS NULL AND DATE(creada_en) BETWEEN ? AND ?",
            [$usuarioId, $desde, $hasta]
        );
    }

    /** Los N mejores días históricos de venta de este vendedor, de mayor a menor (Fase 3: récords personales). */
    public static function misMejoresDias(int $usuarioId, int $limite = 5): array
    {
        return Database::todos(
            "SELECT DATE(fecha) d, SUM(total) v FROM ventas
              WHERE usuario_id = ? AND estado = 'completada'
             GROUP BY DATE(fecha) ORDER BY v DESC LIMIT " . (int)$limite,
            [$usuarioId]
        );
    }

    /** El mejor día histórico de este vendedor ANTES de la fecha dada (0.0 si no hay ninguno) — para detectar un récord recién roto. */
    public static function misMejorDiaAntesDe(int $usuarioId, string $fecha): float
    {
        return (float)Database::valor(
            "SELECT COALESCE(MAX(v),0) FROM (
                SELECT SUM(total) v FROM ventas
                 WHERE usuario_id = ? AND estado = 'completada' AND DATE(fecha) < ?
                GROUP BY DATE(fecha)
             ) t",
            [$usuarioId, $fecha]
        );
    }

    /** La mejor semana histórica ANTES del lunes de la semana dada (0.0 si no hay ninguna) — para detectar un récord recién roto esta semana. */
    public static function misMejorSemanaAntesDe(int $usuarioId, string $inicioSemana): float
    {
        return (float)Database::valor(
            "SELECT COALESCE(MAX(v),0) FROM (
                SELECT SUM(total) v FROM ventas
                 WHERE usuario_id = ? AND estado = 'completada' AND DATE(fecha) < ?
                GROUP BY YEARWEEK(fecha, 3)
             ) t",
            [$usuarioId, $inicioSemana]
        );
    }

    /** El mejor mes histórico ANTES del mes dado ('YYYY-MM', 0.0 si no hay ninguno) — para detectar un récord recién roto este mes. */
    public static function misMejorMesAntesDe(int $usuarioId, string $mesActual): float
    {
        return (float)Database::valor(
            "SELECT COALESCE(MAX(v),0) FROM (
                SELECT SUM(total) v FROM ventas
                 WHERE usuario_id = ? AND estado = 'completada' AND DATE_FORMAT(fecha, '%Y-%m') < ?
                GROUP BY DATE_FORMAT(fecha, '%Y-%m')
             ) t",
            [$usuarioId, $mesActual]
        );
    }

    /** Mapa negocio_id => cantidad de facturas con confianza baja (< 0.7), pendientes de revisar. */
    public static function facturasPorRevisarPorNegocio(array $ids): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $mapa = [];
        foreach (Database::todos(
            "SELECT negocio_id, COUNT(*) n FROM facturas
              WHERE negocio_id IN ($ph) AND eliminada_en IS NULL
                AND confianza IS NOT NULL AND confianza < 0.7
              GROUP BY negocio_id",
            $ids
        ) as $r) {
            $mapa[(int)$r['negocio_id']] = (int)$r['n'];
        }
        return $mapa;
    }

    /**
     * Top N vendedores (rol='vendedor') por monto vendido en el período,
     * dentro de los negocios dados — "Podio de vendedores" del Home del
     * vendedor (reemplaza a "Récords personales"). Excluye siempre las
     * anuladas (estado='completada', mismo criterio que el resto de este
     * Modelo) y cualquier otro rol (admin, representante): es un ranking
     * entre compañeras de venta, no un KPI financiero del negocio. El JOIN
     * (no LEFT JOIN) ya deja afuera a quien no vendió nada en el período —
     * nunca aparece un puesto en $0.
     */
    public static function podioVendedores(array $negocioIds, string $desde, string $hasta, int $limite = 3): array
    {
        if (!$negocioIds) return [];
        $ph = implode(',', array_fill(0, count($negocioIds), '?'));
        return Database::todos(
            "SELECT u.id usuario_id, u.nombre, SUM(v.total) v
               FROM usuarios u
               JOIN ventas v ON v.usuario_id = u.id AND v.estado = 'completada'
                            AND v.negocio_id IN ($ph) AND DATE(v.fecha) BETWEEN ? AND ?
              WHERE u.rol = 'vendedor'
              GROUP BY u.id, u.nombre
              ORDER BY v DESC LIMIT " . (int)$limite,
            [...$negocioIds, $desde, $hasta]
        );
    }

    /** Mapa negocio_id => ['n' => clientes con deuda, 'monto' => total por cobrar]. */
    public static function fiadosConDeudaPorNegocio(array $ids): array
    {
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $mapa = [];
        foreach (Database::todos(
            "SELECT t.negocio_id, COUNT(*) n, COALESCE(SUM(t.saldo),0) monto
               FROM (
                   SELECT c.id, c.negocio_id,
                       (SELECT COALESCE(SUM(f.monto),0) FROM fiados f WHERE f.cliente_id = c.id)
                     - (SELECT COALESCE(SUM(a.monto),0) FROM abonos a WHERE a.cliente_id = c.id) AS saldo
                   FROM clientes c WHERE c.negocio_id IN ($ph) AND c.activo = 1
               ) t
              WHERE t.saldo > 0
              GROUP BY t.negocio_id",
            $ids
        ) as $r) {
            $mapa[(int)$r['negocio_id']] = ['n' => (int)$r['n'], 'monto' => (float)$r['monto']];
        }
        return $mapa;
    }
}
