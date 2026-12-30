<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Máquina Point predeterminada de cada caja (ver web/CLAUDE.md, "Mercado
 * Pago Point"). "caja" es el mismo texto libre que ya usa
 * caja_sesiones.caja ("Principal"/"Secundaria"/"Express"/cualquier otro
 * nombre que el negocio use) -- no hay una tabla de "cajas" separada en
 * este sistema, así que se guarda tal cual, por negocio.
 *
 * terminal_id NULL = "Seleccionar al cobrar" (sin predeterminada): el
 * selector del POS arranca vacío y la vendedora elige cada vez.
 */
final class CajaTerminalPredeterminada
{
    public static function obtener(int $negocioId, string $caja): ?string
    {
        $fila = Database::uno(
            'SELECT terminal_id FROM caja_terminal_predeterminada WHERE negocio_id = ? AND caja = ?',
            [$negocioId, $caja]
        );
        return $fila ? $fila['terminal_id'] : null;
    }

    /** Todas las configuradas de un negocio, para la pantalla de administración. */
    public static function listar(int $negocioId): array
    {
        return Database::todos(
            'SELECT caja, terminal_id FROM caja_terminal_predeterminada WHERE negocio_id = ? ORDER BY caja',
            [$negocioId]
        );
    }

    /** $terminalId null = "Seleccionar al cobrar" (quita la predeterminada). */
    public static function guardar(int $negocioId, string $caja, ?string $terminalId): void
    {
        Database::consultar(
            'INSERT INTO caja_terminal_predeterminada (negocio_id, caja, terminal_id, actualizado_en)
             VALUES (?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE terminal_id = VALUES(terminal_id), actualizado_en = NOW()',
            [$negocioId, $caja, $terminalId]
        );
    }
}
