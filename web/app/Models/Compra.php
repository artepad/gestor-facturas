<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Compras: mercadería recibida (suma stock si el negocio lo lleva) y
 * proveedores. Corte de la Fase 6: envoltorio sobre lib/pos.php, mismo
 * criterio que el resto de los Modelos del POS — ver web/docs/bitacora-migracion.md.
 */
final class Compra
{
    private static function cargar(): void
    {
        require_once dirname(__DIR__, 2) . '/lib/pos.php';
    }

    public static function proveedoresDe(int $negocioId, bool $soloActivos = true): array
    {
        self::cargar();
        return \proveedores_de(Database::pdo(), $negocioId, $soloActivos);
    }

    public static function proveedorPorId(int $id): ?array
    {
        return Database::uno('SELECT * FROM proveedores WHERE id = ?', [$id]);
    }

    /**
     * Lista completa de proveedores para el módulo Proveedores (admin): a
     * diferencia de proveedoresDe() (que sigue acotando por negocio, para el
     * combo de "Registrar mercadería" en Compras), acá se ven todos de una
     * vez — con cuántos productos y representantes tiene cada uno, y el
     * nombre del negocio al que pertenece (o ninguno, si sirve para ambos).
     */
    public static function proveedoresTodos(string $q = '', string $estado = ''): array
    {
        $condiciones = [];
        $parametros = [];
        if ($q !== '') {
            $condiciones[] = 'p.nombre LIKE ?';
            $parametros[] = '%' . $q . '%';
        }
        if ($estado === 'activos') {
            $condiciones[] = 'p.activo = 1';
        } elseif ($estado === 'inactivos') {
            $condiciones[] = 'p.activo = 0';
        }
        $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

        return Database::todos(
            "SELECT p.*, n.nombre AS negocio_nombre,
                    (SELECT COUNT(*) FROM producto_proveedor pp WHERE pp.proveedor_id = p.id) AS total_productos,
                    (SELECT COUNT(*) FROM usuarios u WHERE u.proveedor_id = p.id AND u.rol = 'representante') AS total_representantes
               FROM proveedores p
               LEFT JOIN negocios n ON n.id = p.negocio_id
               $where
               ORDER BY p.nombre",
            $parametros
        );
    }

    /** Productos del catálogo que distribuye este proveedor (Etapa 1 de Proveedores). */
    public static function productosDe(int $proveedorId): array
    {
        return Database::todos(
            "SELECT p.id, p.codigo, p.nombre, p.departamento, pp.codigo_proveedor
               FROM producto_proveedor pp JOIN productos p ON p.id = pp.producto_id
              WHERE pp.proveedor_id = ? ORDER BY p.nombre",
            [$proveedorId]
        );
    }

    /** Asocia un producto a un proveedor (o actualiza su código de proveedor si ya estaba asociado). */
    public static function asignarProducto(int $proveedorId, int $productoId, ?string $codigoProveedor): void
    {
        Database::consultar(
            "INSERT INTO producto_proveedor (producto_id, proveedor_id, codigo_proveedor) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE codigo_proveedor = VALUES(codigo_proveedor)",
            [$productoId, $proveedorId, $codigoProveedor]
        );
    }

    public static function quitarProducto(int $proveedorId, int $productoId): void
    {
        Database::consultar(
            'DELETE FROM producto_proveedor WHERE proveedor_id = ? AND producto_id = ?',
            [$proveedorId, $productoId]
        );
    }

    public static function crearProveedor(
        ?int $negocioId, string $nombre, ?string $rut, ?string $telefono, ?string $correo
    ): int {
        Database::consultar(
            'INSERT INTO proveedores (negocio_id, nombre, rut, telefono, correo) VALUES (?,?,?,?,?)',
            [$negocioId, $nombre, $rut, $telefono, $correo]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    /** Edita los datos de un proveedor ya existente (ficha de Proveedores). */
    public static function actualizarProveedor(
        int $id, ?int $negocioId, string $nombre, ?string $rut, ?string $telefono, ?string $correo
    ): void {
        Database::consultar(
            'UPDATE proveedores SET negocio_id=?, nombre=?, rut=?, telefono=?, correo=? WHERE id=?',
            [$negocioId, $nombre, $rut, $telefono, $correo, $id]
        );
    }

    /** Activa/desactiva un proveedor sin borrar nada (productos, representantes e historial
     * quedan intactos). Ver lib/auth.php para el efecto sobre el login de sus representantes. */
    public static function toggleActivoProveedor(int $id): void
    {
        Database::consultar('UPDATE proveedores SET activo = 1 - activo WHERE id = ?', [$id]);
    }

    /** Autocompletar de proveedores por nombre (selector en Nuevo/Editar producto).
     * Solo activos: uno inactivo no debe quedar disponible para asignarlo a un producto nuevo. */
    public static function buscarProveedores(string $q, int $limite = 15): array
    {
        return Database::todos(
            'SELECT id, nombre FROM proveedores WHERE nombre LIKE ? AND activo = 1 ORDER BY nombre LIMIT '
                . max(1, min(50, $limite)),
            ['%' . $q . '%']
        );
    }

    /**
     * Crea un proveedor desde el selector de Nuevo/Editar producto, reutilizando
     * uno ya existente con el mismo nombre (normalizado) en vez de duplicar —
     * mismo criterio que ejecutarMigracionDepartamentos().
     */
    public static function crearProveedorSinDuplicar(
        string $nombre, ?string $rut, ?string $telefono, ?string $correo
    ): array {
        $clave = self::normalizarNombreProveedor($nombre);
        foreach (Database::todos('SELECT id, nombre FROM proveedores') as $p) {
            if (self::normalizarNombreProveedor($p['nombre']) === $clave) {
                return ['id' => (int)$p['id'], 'nombre' => $p['nombre'], 'reutilizado' => true];
            }
        }
        $id = self::crearProveedor(null, $nombre, $rut, $telefono, $correo);
        return ['id' => $id, 'nombre' => $nombre, 'reutilizado' => false];
    }

    /**
     * Deja a un producto asociado EXACTAMENTE a los proveedores dados (selector
     * de Nuevo/Editar producto): agrega los que faltan y quita los que sobran,
     * sin tocar el codigo_proveedor de los que ya estaban — reutiliza
     * asignarProducto()/quitarProducto(), ningún SQL de negocio nuevo.
     */
    public static function reconciliarProveedoresDeProducto(int $productoId, array $proveedorIds): void
    {
        $actuales = array_map('intval', array_column(
            Database::todos('SELECT proveedor_id FROM producto_proveedor WHERE producto_id = ?', [$productoId]),
            'proveedor_id'
        ));
        $nuevos = array_unique(array_map('intval', $proveedorIds));

        foreach (array_diff($nuevos, $actuales) as $proveedorId) {
            self::asignarProducto($proveedorId, $productoId, null);
        }
        foreach (array_diff($actuales, $nuevos) as $proveedorId) {
            self::quitarProducto($proveedorId, $productoId);
        }
    }

    /**
     * Fija cuál de los proveedores YA asociados a un producto es el
     * "principal" (ver web/CLAUDE.md "Proveedor principal" — el que se usa
     * para "Ventas por proveedor"). Reglas: si $principalDeseado viene y
     * sigue asociado al producto, se usa ese; si no (no se eligió ninguno,
     * o el elegido ya no está — ej. se quitó el chip), se usa el primero
     * asociado por fecha de creación. Con un solo proveedor, ese mismo
     * queda principal sin más vuelta. Sin proveedores, no hace nada.
     * Llamar siempre DESPUÉS de reconciliarProveedoresDeProducto().
     */
    public static function fijarProveedorPrincipal(int $productoId, ?int $principalDeseado): void
    {
        $filas = Database::todos(
            'SELECT proveedor_id FROM producto_proveedor WHERE producto_id = ? ORDER BY creado_en ASC, proveedor_id ASC',
            [$productoId]
        );
        if (!$filas) return;
        $ids = array_map('intval', array_column($filas, 'proveedor_id'));
        $elegido = ($principalDeseado && in_array($principalDeseado, $ids, true)) ? $principalDeseado : $ids[0];
        Database::consultar(
            'UPDATE producto_proveedor SET principal = (proveedor_id = ?) WHERE producto_id = ?',
            [$elegido, $productoId]
        );
    }

    /** Líneas "código cantidad [costo]" → items con el costo neto. */
    public static function leerLineas(string $texto, bool $costoConIva): array
    {
        self::cargar();
        return \leer_lineas_compra($texto, $costoConIva);
    }

    public static function registrar(
        array $usuario, int $negocioId, ?int $proveedorId, string $fecha, array $items,
        string $nota = '', ?int $facturaId = null
    ): array {
        self::cargar();
        return \registrar_compra(Database::pdo(), $usuario, $negocioId, $proveedorId, $fecha, $items, $nota, $facturaId);
    }

    public static function listadas(
        int $negocioId, string $desde = '', string $hasta = '', int $proveedorId = 0,
        int $pagina = 1, int $porPag = 30
    ): array {
        self::cargar();
        return \compras_de(Database::pdo(), $negocioId, $desde, $hasta, $proveedorId, $pagina, $porPag);
    }

    /** Cantidad total de compras que calzan con el filtro (para la paginación). */
    public static function contarListadas(int $negocioId, string $desde = '', string $hasta = '', int $proveedorId = 0): int
    {
        self::cargar();
        return \contar_compras_de(Database::pdo(), $negocioId, $desde, $hasta, $proveedorId);
    }

    public static function items(int $compraId): array
    {
        self::cargar();
        return \items_de_compra(Database::pdo(), $compraId);
    }

    /** Facturas recientes del negocio, para enlazar la compra con la que llegó. */
    public static function facturasRecientes(int $negocioId, int $limite = 25): array
    {
        return Database::todos(
            "SELECT id, proveedor, numero_factura, fecha, total FROM facturas
              WHERE negocio_id = ? AND eliminada_en IS NULL
              ORDER BY fecha DESC, id DESC LIMIT " . (int)$limite,
            [$negocioId]
        );
    }

    // ---- Migración de una sola vez: Departamento -> Proveedores (ver
    // web/CLAUDE.md, decisión del dueño 2026-11-22). Durante años el campo
    // productos.departamento se usó para guardar nombres de proveedores
    // (Arcor, CCU, Coca-Cola...) en vez de categorías reales. No es una
    // pantalla de uso recurrente: arregla datos ya existentes, una vez, con
    // vista previa obligatoria. Las listas de abajo son texto LITERAL (los
    // valores reales del catálogo acordados con el dueño), no una regla
    // general para instalaciones futuras. ----

    /** "Departamentos" que NO son proveedores: solo se les vacía el campo. */
    private const MIGRACION_DEPTO_NO_ES_PROVEEDOR = ['- Sin Departamento -', 'katar', 'Khatar'];

    /** "Departamentos" cuyos productos se eliminan (se administran aparte, en Frutas y Verduras). */
    private const MIGRACION_DEPTO_A_ELIMINAR = ['Frutas/Verduras'];

    /** Mismo criterio de normalización usado en el análisis con el dueño. */
    private static function normalizarNombreProveedor(string $s): string
    {
        $s = trim(mb_strtolower($s, 'UTF-8'));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]+/', '', $s);
    }

    /**
     * Agrupa productos.departamento en los tres baldes de la decisión ya
     * tomada. Siempre recalcula en vivo (nunca usa números fijos de una
     * conversación anterior, por si el catálogo cambió desde entonces).
     */
    private static function agruparDepartamentos(): array
    {
        $deptos = Database::todos(
            "SELECT departamento, COUNT(*) n FROM productos
              WHERE departamento IS NOT NULL AND departamento <> ''
              GROUP BY departamento ORDER BY n DESC"
        );

        $crear = [];
        $limpiar = [];
        $eliminar = [];
        foreach ($deptos as $d) {
            if (in_array($d['departamento'], self::MIGRACION_DEPTO_A_ELIMINAR, true)) {
                $eliminar[] = $d;
            } elseif (in_array($d['departamento'], self::MIGRACION_DEPTO_NO_ES_PROVEEDOR, true)) {
                $limpiar[] = $d;
            } else {
                $crear[] = $d;
            }
        }
        $yaSinDepto = (int)Database::valor(
            "SELECT COUNT(*) FROM productos WHERE departamento IS NULL OR departamento = ''"
        );

        return compact('crear', 'limpiar', 'eliminar', 'yaSinDepto');
    }

    /** Vista previa de solo lectura: qué haría la migración si se confirma ahora. */
    public static function vistaPreviaMigracionDepartamentos(): array
    {
        $g = self::agruparDepartamentos();
        $totalCrear = array_sum(array_column($g['crear'], 'n'));
        $totalLimpiar = array_sum(array_column($g['limpiar'], 'n'));
        $totalEliminar = array_sum(array_column($g['eliminar'], 'n'));
        return [
            'crear' => $g['crear'],
            'limpiar' => $g['limpiar'],
            'eliminar' => $g['eliminar'],
            'yaSinDepto' => $g['yaSinDepto'],
            'totalCrear' => $totalCrear,
            'totalLimpiar' => $totalLimpiar,
            'totalEliminar' => $totalEliminar,
            'totalCatalogoAntes' => $totalCrear + $totalLimpiar + $totalEliminar + $g['yaSinDepto'],
            'totalCatalogoDespues' => $totalCrear + $totalLimpiar + $g['yaSinDepto'],
            'hayAlgoQueMigrar' => (bool)($g['crear'] || $g['limpiar'] || $g['eliminar']),
        ];
    }

    /**
     * Aplica la migración de verdad, todo en una sola transacción (mismo
     * patrón que lib/pos.php::registrar_compra()): si algo falla a mitad de
     * camino, la base queda exactamente como estaba antes. Reutiliza
     * crearProveedor()/asignarProducto() de esta misma clase — nada de SQL
     * de negocio duplicado.
     */
    public static function ejecutarMigracionDepartamentos(array $usuario): array
    {
        $g = self::agruparDepartamentos();
        $pdo = Database::pdo();

        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $proveedoresCreados = 0;
            $proveedoresReutilizados = 0;
            $productosAsociados = 0;
            $detalle = [];

            $existentesPorNombre = [];
            foreach (Database::todos('SELECT id, nombre FROM proveedores') as $p) {
                $existentesPorNombre[self::normalizarNombreProveedor($p['nombre'])] = (int)$p['id'];
            }

            foreach ($g['crear'] as $d) {
                $nombre = $d['departamento'];
                $clave = self::normalizarNombreProveedor($nombre);
                if (isset($existentesPorNombre[$clave])) {
                    $proveedorId = $existentesPorNombre[$clave];
                    $proveedoresReutilizados++;
                } else {
                    $proveedorId = self::crearProveedor(null, $nombre, null, null, null);
                    $existentesPorNombre[$clave] = $proveedorId;
                    $proveedoresCreados++;
                }

                $idsProductos = array_column(
                    Database::todos('SELECT id FROM productos WHERE departamento = ?', [$nombre]),
                    'id'
                );
                foreach ($idsProductos as $productoId) {
                    // Si el par ya existía (ej. una asignación manual previa con
                    // su propio codigo_proveedor), no se toca — asignarProducto()
                    // con null pisaría ese código. Solo se crea si no existía.
                    $yaExiste = Database::valor(
                        'SELECT 1 FROM producto_proveedor WHERE producto_id = ? AND proveedor_id = ?',
                        [$productoId, $proveedorId]
                    );
                    if (!$yaExiste) {
                        self::asignarProducto($proveedorId, (int)$productoId, null);
                    }
                    $productosAsociados++;
                }
                $resultadoLimpiar = Database::consultar('UPDATE productos SET departamento = NULL WHERE departamento = ?', [$nombre]);
                $detalle[] = "Creó/usó proveedor \"$nombre\" y le asoció " . count($idsProductos) . ' producto(s)';
            }

            $productosLimpiados = 0;
            foreach ($g['limpiar'] as $d) {
                Database::consultar('UPDATE productos SET departamento = NULL WHERE departamento = ?', [$d['departamento']]);
                $productosLimpiados += (int)$d['n'];
                $detalle[] = "Limpió el departamento \"{$d['departamento']}\" sin crear proveedor (" . $d['n'] . ' producto(s))';
            }

            $productosEliminados = 0;
            foreach ($g['eliminar'] as $d) {
                $n = Database::consultar('DELETE FROM productos WHERE departamento = ?', [$d['departamento']]);
                $productosEliminados += $n;
                $detalle[] = "Eliminó el departamento \"{$d['departamento']}\" (" . $n . ' producto(s))';
            }

            $resumen = [
                'proveedoresCreados' => $proveedoresCreados,
                'proveedoresReutilizados' => $proveedoresReutilizados,
                'productosAsociados' => $productosAsociados,
                'productosLimpiados' => $productosLimpiados,
                'productosEliminados' => $productosEliminados,
            ];

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria(
                $pdo, $usuario, 'productos', 'migrar_departamentos_proveedores', null,
                'Migró departamentos a proveedores: ' . $proveedoresCreados . ' proveedor(es) nuevo(s), '
                    . $proveedoresReutilizados . ' reutilizado(s), ' . $productosAsociados . ' producto(s) asociado(s), '
                    . $productosLimpiados . ' producto(s) limpiado(s), ' . $productosEliminados . ' producto(s) eliminado(s)',
                json_encode($detalle, JSON_UNESCAPED_UNICODE), null, null, null, true
            );

            if ($propia) $pdo->commit();
            return $resumen;
        } catch (\Throwable $e) {
            if ($propia) $pdo->rollBack();
            throw $e;
        }
    }
}
