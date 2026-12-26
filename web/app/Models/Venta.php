<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Ventas del POS. Corte 2a de la Fase 6: solo lo que necesita la PANTALLA
 * de venta para dibujarse (tickets en espera, última venta, historial del
 * turno). El resto de las funciones de venta (cobrar, anular, etc.) se
 * agrega en el corte 2b, cuando le toque a pos_api.php — mismo criterio que
 * CajaSesion: envoltorio sobre lib/pos.php, no una reimplementación (ver
 * web/docs/bitacora-migracion.md).
 */
final class Venta
{
    private static function cargar(): void
    {
        require_once dirname(__DIR__, 2) . '/lib/pos.php';
    }

    public static function listarEspera(int $sesionId): array
    {
        self::cargar();
        return \listar_espera(Database::pdo(), $sesionId);
    }

    public static function ultimaDelTurno(int $sesionId): ?array
    {
        self::cargar();
        return \ultima_venta_del_turno(Database::pdo(), $sesionId);
    }

    public static function delDia(int $negocioId, string $fecha, int $limite = 300): array
    {
        self::cargar();
        return \ventas_del_dia(Database::pdo(), $negocioId, $fecha, $limite);
    }

    public static function detalle(int $negocioId, int $ventaId): ?array
    {
        self::cargar();
        $pdo = Database::pdo();
        $v = \venta_detalle($pdo, $negocioId, $ventaId);
        if ($v === null) return null;

        // Solo lectura, para mostrar a quién se le fió ("Fiado (Juan Pérez)").
        // ventas.cliente_id solo se guarda cuando hubo parte a crédito.
        $v['cliente_nombre'] = null;
        if (!empty($v['cliente_id'])) {
            $st = $pdo->prepare(
                "SELECT TRIM(CONCAT(nombre, ' ', COALESCE(apellido, ''))) AS nombre
                   FROM clientes WHERE id = ? AND negocio_id = ?"
            );
            $st->execute([(int)$v['cliente_id'], $negocioId]);
            $nombre = $st->fetchColumn();
            $v['cliente_nombre'] = $nombre !== false && $nombre !== '' ? (string)$nombre : null;
        }
        return $v;
    }

    // ---------- Corte 2b: lo que necesita pos_api.php ----------

    public static function firmaCatalogo(): string
    {
        self::cargar();
        return \firma_catalogo(Database::pdo());
    }

    public static function catalogoParaPos(): array
    {
        self::cargar();
        return \catalogo_para_pos(Database::pdo());
    }

    public static function buscarProducto(string $termino, int $limite = 20): array
    {
        self::cargar();
        return \buscar_producto_pos(Database::pdo(), $termino, $limite);
    }

    public static function clientesParaFiar(int $negocioId): array
    {
        self::cargar();
        return \clientes_para_pos(Database::pdo(), $negocioId);
    }

    /** ¿El negocio tiene al menos un cliente de fiado? (mostrar/ocultar el medio "Fiado" en Cobrar) */
    public static function hayClientesFiado(int $negocioId): bool
    {
        self::cargar();
        return \hay_clientes_fiado(Database::pdo(), $negocioId);
    }

    public static function registrar(
        array $usuario, array $sesion, string $uuid, array $items, array $pagos,
        ?float $pagoCon, string $origen, string $nota, ?int $clienteId,
        ?string $fechaOriginal = null
    ): array {
        self::cargar();
        return \registrar_venta(Database::pdo(), $usuario, $sesion, $uuid, $items, $pagos,
            $pagoCon, $origen, $nota, $clienteId, $fechaOriginal);
    }

    /**
     * Guarda completa (nunca se pierde el dato) una venta offline cuya
     * atribución no se pudo confirmar tal cual venía del celular -- ver
     * PosApiController::index() acción 'cobrar' y web/CLAUDE.md "Atribución
     * de ventas offline". Idempotente por uuid, igual criterio que las
     * ventas normales: si ya está, no se duplica.
     */
    public static function registrarParaRevision(array $d): void
    {
        Database::consultar(
            "INSERT INTO ventas_revision
               (uuid, negocio_id, usuario_id, caja_sesion_id, instalacion_id, motivo, payload)
             VALUES (?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE uuid = uuid",
            [$d['uuid'], $d['negocio_id'], $d['usuario_id'], $d['caja_sesion_id'],
             $d['instalacion_id'], $d['motivo'], $d['payload']]
        );
    }

    public static function anular(array $usuario, int $ventaId, string $motivo): array
    {
        self::cargar();
        return \anular_venta(Database::pdo(), $usuario, $ventaId, $motivo);
    }

    public static function devolverArticulo(array $usuario, int $itemId): array
    {
        self::cargar();
        return \devolver_articulo_venta(Database::pdo(), $usuario, $itemId);
    }

    public static function guardarEspera(array $usuario, array $sesion, array $items, string $etiqueta, float $total, ?string $uuid = null, ?int $orden = null): array
    {
        self::cargar();
        return \guardar_espera(Database::pdo(), $usuario, $sesion, $items, $etiqueta, $total, $uuid, $orden);
    }

    public static function tomarEspera(int $sesionId, int $esperaId): array
    {
        self::cargar();
        return \tomar_espera(Database::pdo(), $sesionId, $esperaId);
    }

    public static function descartarEspera(int $sesionId, int $esperaId): string
    {
        self::cargar();
        return \descartar_espera(Database::pdo(), $sesionId, $esperaId);
    }
}
