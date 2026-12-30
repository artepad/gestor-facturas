<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Facturas (espejo de las sincronizadas desde la app de escritorio — la
 * fuente de verdad es la BD local de cada PC, ver docs/CONTRATO.md). SQL propio,
 * sin equivalente previo en ningún lib/*.php (vivía suelto en
 * panel_facturas.php y factura.php) — mismo criterio que App\Models\Cliente.
 */
final class Factura
{
    public static function paraPdf(int $id): ?array
    {
        return Database::uno(
            'SELECT negocio_id, ruta_pdf, numero_factura FROM facturas WHERE id = ?',
            [$id]
        );
    }

    /**
     * Listado filtrado del panel, paginado. $idsVisibles ya viene acotado a
     * los negocios del usuario (0=1 si viene vacío: sucursal sin negocios no
     * ve nada).
     */
    public static function listado(array $idsVisibles, array $filtros, int $pagina = 1, int $porPag = 20): array
    {
        [$where, $params] = self::condicionListado($idsVisibles, $filtros);
        return Database::todos(
            "SELECT f.*, n.nombre AS negocio_nombre
               FROM facturas f JOIN negocios n ON n.id = f.negocio_id
              WHERE $where
              ORDER BY f.fecha DESC, f.id DESC LIMIT $porPag OFFSET " . (($pagina - 1) * $porPag),
            $params
        );
    }

    /** Cantidad total de facturas que calzan con los filtros (para la paginación). */
    public static function contarListado(array $idsVisibles, array $filtros): int
    {
        [$where, $params] = self::condicionListado($idsVisibles, $filtros);
        return (int)Database::valor(
            "SELECT COUNT(*) FROM facturas f WHERE $where",
            $params
        );
    }

    private static function condicionListado(array $idsVisibles, array $filtros): array
    {
        $where = [];
        $params = [];

        if (empty($idsVisibles)) {
            $where[] = '0=1';
        } else {
            $ph = implode(',', array_fill(0, count($idsVisibles), '?'));
            $where[] = "f.negocio_id IN ($ph)";
            array_push($params, ...$idsVisibles);
        }
        if (!empty($filtros['negocio']) && in_array($filtros['negocio'], $idsVisibles, true)) {
            $where[] = 'f.negocio_id = ?';
            $params[] = $filtros['negocio'];
        }
        if (!empty($filtros['proveedor'])) {
            $where[] = 'f.proveedor = ?'; // viene de un combo: coincidencia exacta
            $params[] = $filtros['proveedor'];
        }
        if (!empty($filtros['desde'])) { $where[] = 'f.fecha >= ?'; $params[] = $filtros['desde']; }
        if (!empty($filtros['hasta'])) { $where[] = 'f.fecha <= ?'; $params[] = $filtros['hasta']; }
        if (!empty($filtros['texto'])) {
            $where[] = '(f.proveedor LIKE ? OR f.razon_social LIKE ? OR f.numero_factura LIKE ?)';
            $t = '%' . $filtros['texto'] . '%';
            $params[] = $t; $params[] = $t; $params[] = $t;
        }
        $where[] = 'f.eliminada_en IS NULL';

        return [implode(' AND ', $where), $params];
    }

    /** Proveedores con facturas en los negocios visibles (para el combo de filtro). */
    public static function proveedoresDe(array $idsVisibles): array
    {
        if (!$idsVisibles) return [];
        $ph = implode(',', array_fill(0, count($idsVisibles), '?'));
        $st = Database::pdo()->prepare(
            "SELECT DISTINCT proveedor FROM facturas
              WHERE negocio_id IN ($ph) AND eliminada_en IS NULL
                AND proveedor IS NOT NULL AND proveedor <> ''
              ORDER BY proveedor"
        );
        $st->execute($idsVisibles);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT f.*, n.nombre AS negocio_nombre
               FROM facturas f JOIN negocios n ON n.id = f.negocio_id
              WHERE f.id = ? AND f.eliminada_en IS NULL",
            [$id]
        );
    }

    public static function detalleDe(int $facturaId): array
    {
        return Database::todos('SELECT * FROM detalle_factura WHERE factura_id = ? ORDER BY id', [$facturaId]);
    }

    /**
     * Busca una posible factura duplicada por folio + RUT del emisor dentro
     * de un negocio — misma regla que usa el programa de escritorio
     * (db.buscar_duplicado), ahora comparando contra TODO el negocio en la
     * web, no solo lo escaneado en un PC. Null si falta folio o RUT (no hay
     * forma confiable de comparar).
     */
    public static function buscarDuplicada(int $negocioId, ?string $numeroFactura, ?string $rutEmisor): ?array
    {
        $folio = self::folioParejo($numeroFactura);
        $rut = self::rutParejo($rutEmisor);
        if ($folio === '' || $rut === '') {
            return null;
        }
        return Database::uno(
            'SELECT id, proveedor, fecha, total FROM facturas
              WHERE negocio_id = ? AND ' . self::SQL_FOLIO . ' = ? AND ' . self::SQL_RUT . ' = ? AND eliminada_en IS NULL
              ORDER BY id DESC LIMIT 1',
            [$negocioId, $folio, $rut]
        );
    }

    // "0002364738" y "2.364.738" son el mismo folio; "76111111-6" y "76.111.111-6", el mismo RUT.
    private const SQL_FOLIO = "TRIM(LEADING '0' FROM REPLACE(REPLACE(numero_factura, '.', ''), ' ', ''))";
    private const SQL_RUT = "TRIM(LEADING '0' FROM REPLACE(REPLACE(REPLACE(UPPER(rut_emisor), '.', ''), '-', ''), ' ', ''))";
    private static function folioParejo(?string $v): string { return ltrim(str_replace(['.', ' '], '', (string)$v), '0'); }
    private static function rutParejo(?string $v): string { return ltrim(str_replace(['.', '-', ' '], '', strtoupper((string)$v)), '0'); }

    /**
     * Lo que ya se sabe de ese proveedor en el negocio, SOLO para comprobar una
     * lectura (nunca para completarla): el contexto de factura_comprobar(), más
     * `sugerencia`, el nombre con que se registró antes ese RUT.
     */
    public static function contextoDeLectura(int $negocioId, array $campos): array
    {
        $rut = self::rutParejo($campos['rut_emisor'] ?? null);
        $contexto = ['rut_negocio' => Database::valor('SELECT rut FROM negocios WHERE id = ?', [$negocioId]) ?: null,
                     'proveedor_conocido' => false, 'otro_rut' => null, 'folio_parecido' => null, 'sugerencia' => null];
        if ($rut === '') {
            return $contexto;
        }
        $delRut = 'FROM facturas WHERE negocio_id = ? AND eliminada_en IS NULL AND ' . self::SQL_RUT . ' = ?';
        $nombre = Database::valor("SELECT proveedor $delRut AND proveedor <> '' GROUP BY proveedor ORDER BY COUNT(*) DESC, MAX(id) DESC LIMIT 1", [$negocioId, $rut]);
        $contexto['proveedor_conocido'] = (bool)$nombre;
        $contexto['sugerencia'] = $nombre ?: null;
        if (!$nombre && !empty($campos['razon_social'])) {
            $contexto['otro_rut'] = Database::valor(
                "SELECT rut_emisor FROM facturas WHERE negocio_id = ? AND eliminada_en IS NULL AND razon_social = ? AND rut_emisor <> '' ORDER BY id DESC LIMIT 1",
                [$negocioId, $campos['razon_social']]) ?: null;
        }
        if (!empty($campos['fecha']) && !empty($campos['total'])) {
            $contexto['folio_parecido'] = Database::valor("SELECT numero_factura $delRut AND fecha = ? AND total = ? AND numero_factura <> '' AND "
                . self::SQL_FOLIO . ' <> ? ORDER BY id DESC LIMIT 1',
                [$negocioId, $rut, $campos['fecha'], $campos['total'], self::folioParejo($campos['numero_factura'] ?? null)]) ?: null;
        }
        return $contexto;
    }

    /** Factura ya creada con ese uuid (aunque después se haya eliminado), para no guardarla dos veces. */
    public static function idPorUuid(string $uuid, int $negocioId): ?int
    {
        $id = Database::valor('SELECT id FROM facturas WHERE uuid_local = ? AND negocio_id = ?', [$uuid, $negocioId]);
        return $id ? (int)$id : null;
    }

    /**
     * Crea una factura subida directo desde la web (origen='web'), con un
     * uuid propio (no viene de ningún PC) para mantener el mismo esquema que
     * las sincronizadas. `$campos['uuid']` sale de la solicitud del navegador:
     * como la columna es UNIQUE, repetir el guardado no puede duplicar la
     * factura. Devuelve el id nuevo.
     */
    public static function crearDesdeWeb(array $campos, int $negocioId, int $creadaPor): int
    {
        $pdo = Database::pdo();
        $uuid = $campos['uuid'] ?? self::generarUuid4();
        $st = $pdo->prepare(
            "INSERT INTO facturas
               (uuid_local, negocio_id, proveedor, razon_social, rut_emisor, numero_factura,
                fecha, total, moneda, confianza, notas, lectura_ia, ruta_pdf, origen, creada_por)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'web', ?)"
        );
        $st->execute([
            $uuid, $negocioId,
            $campos['proveedor'], $campos['razon_social'], $campos['rut_emisor'], $campos['numero_factura'],
            $campos['fecha'], $campos['total'], $campos['moneda'], $campos['confianza'], $campos['notas'],
            $campos['lectura_ia'] ?? null, $campos['ruta_pdf'], $creadaPor,
        ]);
        return (int)$pdo->lastInsertId();
    }

    /**
     * Edita los campos de cabecera de una factura (botón "Editar" en
     * factura.php, solo admin — ver FacturasController::detalle()). Nunca
     * toca `ruta_pdf`, `negocio_id` ni `origen`: el PDF y a quién pertenece
     * no se tocan desde acá. Si la factura es `origen='sync'` y el programa
     * de escritorio la vuelve a sincronizar más adelante, ese upsert
     * sobrescribe lo editado acá (la BD local sigue siendo la fuente de
     * verdad de esa factura — ver web/docs/CONTRATO.md); por eso la vista
     * avisa de esto en el formulario cuando corresponde.
     */
    /** Una factura web corregida por el administrador queda revisada: deja de contar como «por revisar». */
    public static function actualizar(int $id, array $campos): void
    {
        Database::pdo()->prepare(
            "UPDATE facturas
                SET proveedor = ?, razon_social = ?, rut_emisor = ?, numero_factura = ?,
                    fecha = ?, total = ?, notas = ?,
                    confianza = IF(origen = 'web', GREATEST(COALESCE(confianza, 0), 0.9), confianza)
              WHERE id = ?"
        )->execute([
            $campos['proveedor'], $campos['razon_social'], $campos['rut_emisor'], $campos['numero_factura'],
            $campos['fecha'], $campos['total'], $campos['notas'], $id,
        ]);
    }

    /** Soft-delete (botón "Eliminar" en factura.php, solo admin): mismo criterio que el borrado por sync. */
    public static function eliminar(int $id): void
    {
        Database::pdo()->prepare('UPDATE facturas SET eliminada_en = NOW() WHERE id = ?')->execute([$id]);
    }

    private static function generarUuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
