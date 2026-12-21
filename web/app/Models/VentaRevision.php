<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Ventas offline con atribución dudosa, guardadas en `ventas_revision` por
 * PosApiController (acción 'cobrar') -- ver web/CLAUDE.md "Atribución de
 * ventas offline". Esta clase es SOLO para consultarlas y descartarlas
 * (pestaña "Ventas pendientes de revisión" de Configuración → Auditoría,
 * 2026-12-20): nunca inserta una venta real, nunca toca caja_sesiones,
 * inventario_movimientos, fiados ni ningún otro módulo -- la regularización
 * (convertir una de estas filas en una venta real) queda para una etapa
 * posterior, a propósito.
 */
final class VentaRevision
{
    /** Para el contador rojo del menú lateral (Fase 6 más abajo). */
    public static function contarPendientes(): int
    {
        return (int)Database::valor("SELECT COUNT(*) FROM ventas_revision WHERE estado = 'pendiente'");
    }

    private static function condicion(array $f): array
    {
        $where = ['1=1'];
        $args = [];
        if (!empty($f['negocio'])) {
            $where[] = 'vr.negocio_id = ?';
            $args[] = (int)$f['negocio'];
        }
        if (!empty($f['estado'])) {
            $where[] = 'vr.estado = ?';
            $args[] = $f['estado'];
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(vr.creado_en) >= ?';
            $args[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(vr.creado_en) <= ?';
            $args[] = $f['hasta'];
        }
        return [implode(' AND ', $where), $args];
    }

    /** $f: negocio?, estado?, desde?, hasta?. Pendientes primero, luego más recientes. */
    public static function listado(array $f, int $pagina, int $porPag): array
    {
        [$where, $args] = self::condicion($f);
        $off = ($pagina - 1) * $porPag;
        return Database::todos(
            "SELECT vr.*, n.nombre AS negocio_nombre, u.nombre AS usuario_nombre,
                    cs.caja AS caja_nombre, ru.nombre AS resuelto_por_nombre
               FROM ventas_revision vr
               LEFT JOIN negocios n ON n.id = vr.negocio_id
               LEFT JOIN usuarios u ON u.id = vr.usuario_id
               LEFT JOIN caja_sesiones cs ON cs.id = vr.caja_sesion_id
               LEFT JOIN usuarios ru ON ru.id = vr.resuelto_por
              WHERE $where
              ORDER BY (vr.estado = 'pendiente') DESC, vr.creado_en DESC
              LIMIT $porPag OFFSET $off",
            $args
        );
    }

    public static function contarListado(array $f): int
    {
        [$where, $args] = self::condicion($f);
        return (int)Database::valor("SELECT COUNT(*) FROM ventas_revision vr WHERE $where", $args);
    }

    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT vr.*, n.nombre AS negocio_nombre, u.nombre AS usuario_nombre,
                    cs.caja AS caja_nombre, ru.nombre AS resuelto_por_nombre
               FROM ventas_revision vr
               LEFT JOIN negocios n ON n.id = vr.negocio_id
               LEFT JOIN usuarios u ON u.id = vr.usuario_id
               LEFT JOIN caja_sesiones cs ON cs.id = vr.caja_sesion_id
               LEFT JOIN usuarios ru ON ru.id = vr.resuelto_por
              WHERE vr.id = ?",
            [$id]
        );
    }

    /** Negocios que aparecen en ventas_revision (para el filtro). */
    public static function negociosUsados(): array
    {
        return Database::todos(
            "SELECT DISTINCT n.id, n.nombre
               FROM ventas_revision vr JOIN negocios n ON n.id = vr.negocio_id
              ORDER BY n.nombre"
        );
    }

    /**
     * Descarta una venta pendiente (único destino posible por ahora -- la
     * regularización es de una etapa posterior). Exige que SIGA pendiente
     * (`AND estado = 'pendiente'` en el WHERE): evita descartarla dos veces
     * y, si alguna vez se agrega una reactivación, nunca pisa en silencio
     * una fila ya resuelta. Devuelve false si no había ninguna fila
     * pendiente con ese id (ya se había descartado, o no existe).
     */
    public static function descartar(int $id, int $adminId, string $motivoDescarte, string $observaciones): bool
    {
        $filas = Database::consultar(
            "UPDATE ventas_revision
                SET estado = 'descartada', resuelto_en = NOW(), resuelto_por = ?,
                    motivo_descarte = ?, observaciones = ?
              WHERE id = ? AND estado = 'pendiente'",
            [$adminId, $motivoDescarte, ($observaciones !== '' ? $observaciones : null), $id]
        );
        return $filas > 0;
    }
}
