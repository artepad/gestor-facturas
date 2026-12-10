<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Visor genérico de auditoría (Configuración, Fase 5): lee la misma tabla
 * `auditoria` que ya llenan todos los módulos (lib/auditoria.php::
 * registrar_auditoria()) -- no agrega ningún registro nuevo, solo los
 * consulta. Independiente de Producto::historial()/condicionHistorial()
 * (historial_productos.php), que sigue siendo el propio de Productos con
 * sus columnas y filtros específicos -- no se tocó.
 */
final class Auditoria
{
    public static function listar(array $filtros, int $pagina, int $porPag): array
    {
        [$where, $args] = self::condicion($filtros);
        // u.color: mismo chip de "Quién" que ya usa historial_productos.php.
        return Database::todos(
            "SELECT a.*, u.color AS usuario_color, n.nombre AS negocio_nombre
               FROM auditoria a
               LEFT JOIN usuarios u ON u.id = a.usuario_id
               LEFT JOIN negocios n ON n.id = a.negocio_id
              WHERE $where ORDER BY a.id DESC LIMIT $porPag OFFSET "
            . (($pagina - 1) * $porPag),
            $args
        );
    }

    public static function contar(array $filtros): int
    {
        [$where, $args] = self::condicion($filtros);
        return (int)Database::valor("SELECT COUNT(*) FROM auditoria a WHERE $where", $args);
    }

    /** Módulos que ya tienen registros reales (para el filtro, sin lista fija). */
    public static function modulosUsados(): array
    {
        return array_column(
            Database::todos("SELECT DISTINCT modulo FROM auditoria ORDER BY modulo"),
            'modulo'
        );
    }

    /** Personas que han quedado registradas en algún módulo (para el filtro). */
    public static function autores(): array
    {
        return Database::todos(
            "SELECT DISTINCT usuario_id, usuario_nombre FROM auditoria
              WHERE usuario_id IS NOT NULL ORDER BY usuario_nombre"
        );
    }

    /** Negocios con al menos un registro (para el filtro; "Sin especificar" se arma en la vista). */
    public static function negociosUsados(): array
    {
        return Database::todos(
            "SELECT DISTINCT n.id, n.nombre
               FROM auditoria a JOIN negocios n ON n.id = a.negocio_id
              ORDER BY n.nombre"
        );
    }

    private static function condicion(array $f): array
    {
        $where = ['1=1'];
        $args = [];
        if (($f['q'] ?? '') !== '') {
            $where[] = "(a.descripcion LIKE ? OR a.detalle LIKE ? OR a.usuario_nombre LIKE ?)";
            $args[] = '%' . $f['q'] . '%';
            $args[] = '%' . $f['q'] . '%';
            $args[] = '%' . $f['q'] . '%';
        }
        if (($f['modulo'] ?? '') !== '') {
            $where[] = "a.modulo = ?";
            $args[] = $f['modulo'];
        }
        if (!empty($f['usuario'])) {
            $where[] = "a.usuario_id = ?";
            $args[] = $f['usuario'];
        }
        if (($f['negocio'] ?? '') === 'sin_especificar') {
            $where[] = "a.negocio_id IS NULL AND a.alcance_global = 0";
        } elseif (($f['negocio'] ?? '') === 'global') {
            $where[] = "a.alcance_global = 1";
        } elseif (($f['negocio'] ?? '') !== '') {
            $where[] = "a.negocio_id = ?";
            $args[] = $f['negocio'];
        }
        if (($f['desde'] ?? '') !== '') {
            $where[] = "a.creado_en >= ?";
            $args[] = $f['desde'] . ' 00:00:00';
        }
        if (($f['hasta'] ?? '') !== '') {
            $where[] = "a.creado_en <= ?";
            $args[] = $f['hasta'] . ' 23:59:59';
        }
        return [implode(' AND ', $where), $args];
    }
}
