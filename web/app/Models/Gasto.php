<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Gastos operacionales del negocio: categorías y los gastos reales. Los
 * totales/desgloses envuelven lib/gastos.php (compartido con home.php y
 * negocio_panel.php — NO se toca ese archivo). El CRUD de gastos y
 * categorías no tenía equivalente ahí, así que usa SQL directo — mismo
 * criterio que App\Models\Cliente y App\Models\PrecioFV.
 */
final class Gasto
{
    // Categoría fija para las salidas de caja marcadas "Gasto del negocio"
    // (POS, 2026-12-11): el servidor la asigna solo, quien hace el retiro
    // ya no elige categoría — el admin reclasifica después si corresponde.
    private const CATEGORIA_GASTOS_CAJA = 'Gastos de caja';

    private static function cargar(): void
    {
        require_once dirname(__DIR__, 2) . '/lib/gastos.php';
    }

    // ---- Totales y desglose (envoltorio de lib/gastos.php) ----

    public static function categorias(bool $soloActivas = true): array
    {
        self::cargar();
        return \categorias_gasto(Database::pdo(), $soloActivas);
    }

    /**
     * Id de la categoría "Gastos de caja", creándola si una instalación
     * vieja todavía no la tiene sembrada (ver lib/esquema.sql/migrar.php) y
     * reactivándola si alguien la desactivó — el POS depende de que esta
     * categoría siempre exista y esté activa para vincular un gasto.
     */
    public static function categoriaGastosDeCaja(): int
    {
        $id = Database::valor('SELECT id FROM categorias_gasto WHERE nombre = ?', [self::CATEGORIA_GASTOS_CAJA]);
        if ($id) {
            Database::consultar('UPDATE categorias_gasto SET activo = 1 WHERE id = ? AND activo = 0', [(int)$id]);
            return (int)$id;
        }
        Database::consultar('INSERT IGNORE INTO categorias_gasto (nombre, orden) VALUES (?, 80)', [self::CATEGORIA_GASTOS_CAJA]);
        return (int)Database::valor('SELECT id FROM categorias_gasto WHERE nombre = ?', [self::CATEGORIA_GASTOS_CAJA]);
    }

    /**
     * true si es la categoría de sistema "Gastos de caja" -- no se puede
     * renombrar, desactivar ni eliminar (el POS depende de su nombre exacto
     * para encontrarla/crearla, ver categoriaGastosDeCaja()). Los gastos ya
     * asignados a ella sí se pueden reclasificar a otra categoría igual que
     * siempre (eso es editar un gasto, no tocar la categoría).
     */
    public static function esCategoriaSistema(array $categoria): bool
    {
        return ($categoria['nombre'] ?? null) === self::CATEGORIA_GASTOS_CAJA;
    }

    public static function totalPeriodo(array $ids, string $desde, string $hasta): float
    {
        self::cargar();
        return \gastos_total(Database::pdo(), $ids, $desde, $hasta);
    }

    public static function porCategoria(array $ids, string $desde, string $hasta): array
    {
        self::cargar();
        return \gastos_por_categoria(Database::pdo(), $ids, $desde, $hasta);
    }

    /** Mapa negocio_id => total de gastos del período (usado por Home). */
    public static function porNegocio(array $ids, string $desde, string $hasta): array
    {
        self::cargar();
        return \gastos_por_negocio(Database::pdo(), $ids, $desde, $hasta);
    }

    // ---- Gastos (CRUD directo; sin equivalente previo en lib/gastos.php) ----

    /** [total, cantidad] del período, con filtro de categoría opcional. */
    public static function totalYCantidad(array $ids, string $desde, string $hasta, int $categoriaId = 0): array
    {
        if (!$ids) return [0.0, 0];
        [$cond, $par] = self::condicionPeriodo('negocio_id', $ids, $desde, $hasta, $categoriaId);
        $st = Database::pdo()->prepare("SELECT COALESCE(SUM(monto),0), COUNT(*) FROM gastos WHERE $cond");
        $st->execute($par);
        [$total, $n] = array_values($st->fetch(PDO::FETCH_NUM));
        return [(float)$total, (int)$n];
    }

    public static function listado(
        array $ids, string $desde, string $hasta, int $categoriaId = 0, int $pagina = 1, int $porPag = 20,
        int $creadoPor = 0
    ): array {
        if (!$ids) return [];
        [$cond, $par] = self::condicionPeriodo('g.negocio_id', $ids, $desde, $hasta, $categoriaId, 'g.categoria_id', $creadoPor, 'g.creado_por');
        return Database::todos(
            "SELECT g.*, cg.nombre AS categoria, n.nombre AS negocio,
                    u.nombre AS creado_por_nombre, u.color AS creado_por_color
               FROM gastos g
               JOIN categorias_gasto cg ON cg.id = g.categoria_id
               JOIN negocios n ON n.id = g.negocio_id
               LEFT JOIN usuarios u ON u.id = g.creado_por
              WHERE $cond ORDER BY g.fecha DESC, g.id DESC LIMIT $porPag OFFSET " . (($pagina - 1) * $porPag),
            $par
        );
    }

    /** Cantidad total de gastos que calzan con el período/categoría (para la paginación). */
    public static function contarListado(
        array $ids, string $desde, string $hasta, int $categoriaId = 0, int $creadoPor = 0
    ): int {
        if (!$ids) return 0;
        [$cond, $par] = self::condicionPeriodo('negocio_id', $ids, $desde, $hasta, $categoriaId, 'categoria_id', $creadoPor, 'creado_por');
        return (int)Database::valor("SELECT COUNT(*) FROM gastos WHERE $cond", $par);
    }

    private static function condicionPeriodo(
        string $campoNegocio, array $ids, string $desde, string $hasta, int $categoriaId,
        string $campoCategoria = 'categoria_id', int $creadoPor = 0, string $campoCreadoPor = 'creado_por'
    ): array {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $cond = "$campoNegocio IN ($ph) AND fecha BETWEEN ? AND ?";
        $par = [...$ids, $desde, $hasta];
        if ($categoriaId) { $cond .= " AND $campoCategoria = ?"; $par[] = $categoriaId; }
        // Vendedoras ven solo lo que ELLAS registraron (GastosController::panel()),
        // nunca lo de otras vendedoras ni lo de un admin -- filtro aplicado acá,
        // en el Modelo, no solo ocultado en la vista.
        if ($creadoPor) { $cond .= " AND $campoCreadoPor = ?"; $par[] = $creadoPor; }
        return [$cond, $par];
    }

    public static function porId(int $id): ?array
    {
        return Database::uno('SELECT * FROM gastos WHERE id = ?', [$id]);
    }

    public static function crear(array $d, int $creadoPor): int
    {
        Database::consultar(
            "INSERT INTO gastos (negocio_id, categoria_id, fecha, monto, descripcion, creado_por)
             VALUES (?,?,?,?,?,?)",
            [$d['negocio_id'], $d['categoria_id'], $d['fecha'], $d['monto'], $d['descripcion'], $creadoPor]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    /** Al editar no se cambia de negocio (evita fugas entre negocios). */
    public static function actualizar(int $id, array $d): void
    {
        Database::consultar(
            "UPDATE gastos SET categoria_id=?, fecha=?, monto=?, descripcion=? WHERE id=?",
            [$d['categoria_id'], $d['fecha'], $d['monto'], $d['descripcion'], $id]
        );
    }

    public static function eliminar(int $id): void
    {
        Database::consultar('DELETE FROM gastos WHERE id = ?', [$id]);
    }

    // ---- Categorías de gasto (CRUD directo) ----

    public static function usosPorCategoria(): array
    {
        $mapa = [];
        foreach (Database::todos('SELECT categoria_id, COUNT(*) n FROM gastos GROUP BY categoria_id') as $r) {
            $mapa[(int)$r['categoria_id']] = (int)$r['n'];
        }
        return $mapa;
    }

    public static function crearCategoria(string $nombre): void
    {
        Database::consultar('INSERT INTO categorias_gasto (nombre, orden) VALUES (?, 100)', [$nombre]);
    }

    public static function renombrarCategoria(int $id, string $nombre): void
    {
        Database::consultar('UPDATE categorias_gasto SET nombre = ? WHERE id = ?', [$nombre, $id]);
    }

    public static function toggleCategoria(int $id): void
    {
        Database::consultar('UPDATE categorias_gasto SET activo = 1 - activo WHERE id = ?', [$id]);
    }

    /** Gastos de esa categoría (0 => se puede borrar). */
    public static function usosDeCategoria(int $id): int
    {
        return (int)Database::valor('SELECT COUNT(*) FROM gastos WHERE categoria_id = ?', [$id]);
    }

    public static function eliminarCategoria(int $id): void
    {
        Database::consultar('DELETE FROM categorias_gasto WHERE id = ?', [$id]);
    }
}
