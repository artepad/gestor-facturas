<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Dispositivos autorizados a MARCAR asistencia (Fase 6). Consultar la propia
 * asistencia no exige nada de esto -- ver 'mi_asistencia' en lib/permisos.php.
 * El token real se ve UNA sola vez al crearlo (queda guardado en el
 * dispositivo, en localStorage); acá solo se guarda su hash SHA-256 (ver el
 * comentario de la tabla en lib/esquema.sql). Revocar nunca borra la fila
 * (marca revocado_en/activo=0): se conserva el historial de qué dispositivo
 * existió y cuándo se le quitó el acceso.
 */
final class DispositivoAutorizado
{
    public static function listado(): array
    {
        return Database::todos(
            "SELECT d.*, n.nombre AS negocio_nombre, u.nombre AS creado_por_nombre
             FROM dispositivos_autorizados d
             JOIN negocios n ON n.id = d.negocio_id
             LEFT JOIN usuarios u ON u.id = d.creado_por
             ORDER BY d.activo DESC, d.creado_en DESC"
        );
    }

    /** Crea un dispositivo nuevo y devuelve el token en texto plano -- es la ÚNICA vez que existe fuera de su hash. */
    public static function crear(int $negocioId, string $nombre, int $creadoPor): array
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        Database::consultar(
            "INSERT INTO dispositivos_autorizados (negocio_id, nombre, token_hash, creado_por) VALUES (?,?,?,?)",
            [$negocioId, $nombre, $hash, $creadoPor]
        );
        return ['id' => (int)Database::pdo()->lastInsertId(), 'token' => $token];
    }

    /** Revoca el acceso (nunca borra la fila). */
    public static function revocar(int $id): void
    {
        Database::consultar(
            "UPDATE dispositivos_autorizados SET activo = 0, revocado_en = NOW() WHERE id = ? AND activo = 1",
            [$id]
        );
    }

    /** Reactiva un dispositivo revocado por error -- mismo token de siempre, vuelve a funcionar. */
    public static function reactivar(int $id): void
    {
        Database::consultar(
            "UPDATE dispositivos_autorizados SET activo = 1, revocado_en = NULL WHERE id = ? AND activo = 0",
            [$id]
        );
    }

    /**
     * Valida un token recibido del navegador: debe existir, estar activo, y
     * (si se pide) pertenecer al negocio indicado. Actualiza último uso.
     * Nunca confía en el negocio_id que mande el navegador para decidir DÓNDE
     * marcar -- el negocio de una entrada siempre sale de este registro.
     */
    public static function validar(string $token): ?array
    {
        if ($token === '') return null;
        $hash = hash('sha256', $token);
        $dispositivo = Database::uno(
            "SELECT * FROM dispositivos_autorizados WHERE token_hash = ? AND activo = 1",
            [$hash]
        );
        if ($dispositivo) {
            Database::consultar("UPDATE dispositivos_autorizados SET ultimo_uso_en = NOW() WHERE id = ?", [(int)$dispositivo['id']]);
        }
        return $dispositivo;
    }
}
