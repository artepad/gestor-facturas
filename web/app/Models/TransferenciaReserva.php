<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Reservas de transferencias de Mercado Pago ya verificadas, para que la
 * MISMA transferencia nunca pueda validar dos ventas -- ni siquiera desde
 * dos cajas al mismo tiempo (ver web/CLAUDE.md, "Verificación de
 * transferencias (Mercado Pago)").
 *
 * La garantía real es el `UNIQUE (negocio_id, mp_payment_id)` de
 * `transferencia_reservas` (lib/esquema.sql): el motor de la base de datos
 * la hace cumplir, no el código PHP (que sí podría perder una carrera entre
 * dos peticiones casi simultáneas). Mismo criterio que
 * `caja_movimientos.uuid` (ver "Integración Salidas de Caja <-> Gastos").
 *
 * Todos los métodos reciben el PDO de quien llama en vez de usar
 * App\Core\Database::pdo() -- así, cuando se usan DENTRO de la transacción
 * de registrar_venta()/anular_venta() (lib/pos.php), participan de esa misma
 * transacción (se confirman o se revierten junto con la venta).
 */
final class TransferenciaReserva
{
    /** Minutos que una reserva sin consumir queda "vigente" antes de poder liberarse sola. */
    public const MINUTOS_VIGENCIA = 15;

    /**
     * Borra, para ESE pago puntual, cualquier reserva vencida y nunca
     * consumida (igual criterio de "auto-recuperación de huérfano" que ya
     * usa `.respaldo_en_progreso` -- sin necesitar un cron nuevo). Una
     * reserva ya consumida (venta_id no nulo) NUNCA se borra acá: esa
     * transferencia ya se usó de verdad.
     */
    private static function limpiarVencida(PDO $pdo, int $negocioId, string $mpPaymentId): void
    {
        $pdo->prepare(
            'DELETE FROM transferencia_reservas
              WHERE negocio_id = ? AND mp_payment_id = ? AND venta_id IS NULL AND expira_en < NOW()'
        )->execute([$negocioId, $mpPaymentId]);
    }

    /**
     * Intenta reservar un pago de Mercado Pago para esta sesión de caja.
     * Devuelve el id de la reserva si se pudo (quedó solo para esta caja),
     * o null si ya está reservada/consumida por otra (carrera perdida, o ya
     * se usó antes) -- el llamador debe seguir con el siguiente candidato.
     */
    public static function intentarReservar(
        PDO $pdo, int $negocioId, string $mpPaymentId, float $monto,
        ?int $cajaSesionId, ?int $usuarioId
    ): ?int {
        self::limpiarVencida($pdo, $negocioId, $mpPaymentId);
        try {
            $pdo->prepare(
                'INSERT INTO transferencia_reservas
                    (negocio_id, mp_payment_id, monto, caja_sesion_id, usuario_id, expira_en)
                 VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . self::MINUTOS_VIGENCIA . ' MINUTE))'
            )->execute([$negocioId, $mpPaymentId, $monto, $cajaSesionId, $usuarioId]);
            return (int)$pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') return null; // ya reservada/consumida por otra caja
            throw $e;
        }
    }

    /**
     * ¿Esta reserva sigue siendo válida para cobrar (no venció, no la
     * consumió otra venta, y el monto sigue siendo el mismo)? Se usa para
     * avisar a la vendedora ANTES de presionar Cobrar si la verificación ya
     * perdió validez (ver web/CLAUDE.md).
     */
    public static function vigente(PDO $pdo, int $reservaId, int $negocioId, float $montoEsperado): bool
    {
        $st = $pdo->prepare(
            'SELECT 1 FROM transferencia_reservas
              WHERE id = ? AND negocio_id = ? AND venta_id IS NULL AND expira_en >= NOW()
                AND ABS(monto - ?) < 0.005'
        );
        $st->execute([$reservaId, $negocioId, $montoEsperado]);
        return (bool)$st->fetchColumn();
    }

    /**
     * Consume la reserva DENTRO de la transacción de la venta
     * (registrar_venta(), lib/pos.php). Si no afecta ninguna fila (venció, ya
     * la consumió otra venta, o el monto cambió) devuelve false -- la venta
     * de todas formas se registra, solo que esa línea de pago queda como
     * transferencia manual (sin marca de verificada automáticamente). Nunca
     * bloquea el cobro.
     */
    public static function consumir(PDO $pdo, int $reservaId, int $ventaId, int $negocioId, float $montoVenta): bool
    {
        $st = $pdo->prepare(
            'UPDATE transferencia_reservas
                SET venta_id = ?, consumida_en = NOW()
              WHERE id = ? AND negocio_id = ? AND venta_id IS NULL AND expira_en >= NOW()
                AND ABS(monto - ?) < 0.005'
        );
        $st->execute([$ventaId, $reservaId, $negocioId, $montoVenta]);
        return $st->rowCount() > 0;
    }

    /**
     * Libera cualquier reserva que apuntara a esta venta (anular_venta(),
     * lib/pos.php) -- así, si la vendedora anula por error, la misma
     * transferencia real queda disponible para verificarse de nuevo contra
     * la venta correcta.
     */
    public static function liberarDeVenta(PDO $pdo, int $ventaId): void
    {
        // expira_en se adelanta al pasado a propósito: ver el mismo criterio
        // en lib/pos.php::anular_venta() -- una reserva recién liberada debe
        // quedar disponible de inmediato, no esperar a que venza sola.
        $pdo->prepare(
            'UPDATE transferencia_reservas
                SET venta_id = NULL, consumida_en = NULL, expira_en = DATE_SUB(NOW(), INTERVAL 1 SECOND)
              WHERE venta_id = ?'
        )->execute([$ventaId]);
    }
}
