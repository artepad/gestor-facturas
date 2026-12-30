<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Copia local de las terminales Point de cada negocio (ver
 * web/CLAUDE.md, "Mercado Pago Point"). Se sincroniza bajo demanda (botón
 * "Actualizar lista" en Administración → Negocios) llamando a
 * mpp_listar_terminales() -- nunca se consulta la API en cada venta.
 *
 * "habilitada" es un apagado SOLO dentro de Minimark (ej. una máquina en
 * reparación): nunca cambia nada en Mercado Pago ni en la terminal física.
 */
final class MpPointTerminal
{
    /** Todas las conocidas de un negocio (para la pantalla de administración). */
    public static function listar(int $negocioId): array
    {
        return Database::todos(
            'SELECT * FROM mp_point_terminal WHERE negocio_id = ? ORDER BY nombre_personalizado, terminal_id',
            [$negocioId]
        );
    }

    /** Solo las habilitadas, para el selector de "Tarjeta" en Cobrar -- nunca de otro negocio. */
    public static function habilitadas(int $negocioId): array
    {
        return Database::todos(
            'SELECT terminal_id, nombre_personalizado, operating_mode
               FROM mp_point_terminal
              WHERE negocio_id = ? AND habilitada = 1
              ORDER BY nombre_personalizado, terminal_id',
            [$negocioId]
        );
    }

    public static function porId(int $negocioId, string $terminalId): ?array
    {
        return Database::uno(
            'SELECT * FROM mp_point_terminal WHERE negocio_id = ? AND terminal_id = ?',
            [$negocioId, $terminalId]
        );
    }

    /** Solo true si la terminal existe, pertenece a ESTE negocio y está habilitada -- la
     * verificación real que hace el servidor antes de mandar un cobro (nunca confía en el navegador). */
    public static function habilitadaPara(int $negocioId, string $terminalId): bool
    {
        $fila = Database::uno(
            'SELECT 1 FROM mp_point_terminal WHERE negocio_id = ? AND terminal_id = ? AND habilitada = 1',
            [$negocioId, $terminalId]
        );
        return (bool)$fila;
    }

    /**
     * Guarda/actualiza lo que devolvió GET /terminals/v1/list -- upsert por
     * (negocio_id, terminal_id). Nunca borra una terminal que ya no aparezca
     * en la respuesta (puede estar temporalmente apagada/sin red): solo se
     * actualizan las que sí vinieron. Devuelve cuántas eran nuevas.
     */
    public static function sincronizar(int $negocioId, array $terminalesApi): int
    {
        $nuevas = 0;
        $st = Database::pdo()->prepare(
            'INSERT INTO mp_point_terminal (negocio_id, terminal_id, pos_id, store_id, external_pos_id, operating_mode, actualizado_en)
             VALUES (?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
               pos_id = VALUES(pos_id), store_id = VALUES(store_id),
               external_pos_id = VALUES(external_pos_id), operating_mode = VALUES(operating_mode),
               actualizado_en = NOW()'
        );
        foreach ($terminalesApi as $t) {
            $existia = self::porId($negocioId, $t['id']);
            $st->execute([$negocioId, $t['id'], $t['pos_id'], $t['store_id'], $t['external_pos_id'], $t['operating_mode']]);
            if (!$existia) $nuevas++;
        }
        return $nuevas;
    }

    public static function setNombre(int $negocioId, string $terminalId, string $nombre): void
    {
        Database::consultar(
            'UPDATE mp_point_terminal SET nombre_personalizado = ?, actualizado_en = NOW() WHERE negocio_id = ? AND terminal_id = ?',
            [trim($nombre) !== '' ? mb_substr(trim($nombre), 0, 60) : null, $negocioId, $terminalId]
        );
    }

    public static function setHabilitada(int $negocioId, string $terminalId, bool $habilitada): void
    {
        Database::consultar(
            'UPDATE mp_point_terminal SET habilitada = ?, actualizado_en = NOW() WHERE negocio_id = ? AND terminal_id = ?',
            [$habilitada ? 1 : 0, $negocioId, $terminalId]
        );
    }

    /** Nombre para mostrar: el personalizado, o el modelo + los últimos 6 del serial. */
    public static function nombreMostrar(array $terminal): string
    {
        if (!empty($terminal['nombre_personalizado'])) return $terminal['nombre_personalizado'];
        $id = (string)$terminal['terminal_id'];
        $partes = explode('__', $id, 2);
        $modelo = str_replace('_', ' ', $partes[0] ?? $id);
        $serie = $partes[1] ?? '';
        $cola = $serie !== '' ? substr($serie, -6) : '';
        return trim($modelo . ($cola !== '' ? " (…$cola)" : ''));
    }
}
