<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Consultar precios: lista de precios compartida entre los dos negocios (sin
 * negocio_id — la compra la hace una sola persona para ambos). Nació como
 * "Frutas y Verduras" y se amplió (2026-12-07) a 3 categorías —
 * Frutas y verduras / Cecinas y quesos / Productos sin código—, todas en la
 * misma tabla (columna `categoria`) para no duplicar el módulo.
 *
 * A diferencia del resto de los Modelos del POS, este NO envuelve una función
 * vieja de lib/pos.php: la pantalla se reescribió desde cero (decisión del
 * dueño, 2026-11-08) al mudarla de su propio ítem de menú a un botón dentro
 * de la pantalla de Venta. El SQL vive directo acá, como en `App\Models\Cliente`
 * (Fiados), para lo que no tenía equivalente viejo en el POS.
 */
final class PrecioFV
{
    /** categoria (clave en BD) => etiqueta visible. Único lugar donde viven las 3. */
    public const CATEGORIAS = [
        'frutas_verduras' => 'Frutas y verduras',
        'cecinas_quesos'  => 'Cecinas y quesos',
        'sin_codigo'      => 'Productos sin código',
    ];

    /** Productos visibles, opcionalmente filtrados por nombre y/o categoría. */
    public static function activos(string $filtro = '', ?string $categoria = null): array
    {
        $sql = "SELECT p.*, u.nombre AS actualizado_por_nombre
                  FROM precios_fv p
                  LEFT JOIN usuarios u ON u.id = p.actualizado_por
                 WHERE p.activo = 1";
        $args = [];
        if ($categoria !== null) {
            $sql .= " AND p.categoria = ?";
            $args[] = $categoria;
        }
        if ($filtro !== '') {
            $sql .= " AND p.nombre LIKE ?";
            $args[] = '%' . $filtro . '%';
        }
        $sql .= " ORDER BY p.nombre";
        return Database::todos($sql, $args);
    }

    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT p.*, u.nombre AS actualizado_por_nombre
               FROM precios_fv p
               LEFT JOIN usuarios u ON u.id = p.actualizado_por
              WHERE p.id = ?",
            [$id]
        );
    }

    public static function crear(array $d, int $actualizadoPor): int
    {
        Database::consultar(
            "INSERT INTO precios_fv (nombre, precio, unidad, categoria, imagen, observacion, activo, actualizado_por)
             VALUES (?,?,?,?,?,?,?,?)",
            [$d['nombre'], $d['precio'], $d['unidad'], $d['categoria'], $d['imagen'], $d['observacion'],
             $d['activo'], $actualizadoPor]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    public static function actualizar(int $id, array $d, int $actualizadoPor): void
    {
        Database::consultar(
            "UPDATE precios_fv SET nombre=?, precio=?, unidad=?, categoria=?, imagen=?, observacion=?, activo=?,
                    actualizado_por=?, actualizado_en=CURRENT_TIMESTAMP WHERE id=?",
            [$d['nombre'], $d['precio'], $d['unidad'], $d['categoria'], $d['imagen'], $d['observacion'],
             $d['activo'], $actualizadoPor, $id]
        );
    }

    public static function eliminar(int $id): void
    {
        Database::consultar('DELETE FROM precios_fv WHERE id = ?', [$id]);
    }
}
