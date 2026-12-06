<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Recordatorios y avisos del POS (módulo de Administración, solo admin).
 * SQL propio -- no hay equivalente previo en ningún lib/*.php.
 *
 * tipo_envio decide qué campos aplican:
 *   'inmediato'   -> vigente desde creado_en, por duracion_min.
 *   'programado'  -> vigente desde fecha_hora, por duracion_min.
 *   'recurrente'  -> vigente en los horarios de aviso_horarios (día+hora),
 *                    acotado opcionalmente por fecha_desde/fecha_hasta.
 *
 * La consulta de "qué está vigente ahora" (la que usa el POS) vive en la
 * Etapa 2 (vigentesParaNegocio()), todavía no implementada -- ver el plan
 * en C:\Users\del_a\.claude\plans\noble-hugging-whale.md.
 */
final class Aviso
{
    public const COLORES = ['amarillo', 'azul', 'verde', 'naranjo', 'rojo', 'morado'];
    public const DURACIONES = [1, 3, 5, 10, 15, 30];

    private const DIAS_ABREV = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    // ---- Listado (avisos.php) ----

    public static function listado(array $f): array
    {
        $where = [];
        $params = [];

        if (!empty($f['texto'])) {
            $like = '%' . $f['texto'] . '%';
            $where[] = '(a.titulo LIKE ? OR a.mensaje LIKE ?)';
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($f['negocio_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM aviso_negocio an WHERE an.aviso_id = a.id AND an.negocio_id = ?)';
            $params[] = $f['negocio_id'];
        }
        if (!empty($f['tipo_envio'])) {
            $where[] = 'a.tipo_envio = ?';
            $params[] = $f['tipo_envio'];
        }
        if (($f['estado'] ?? '') === 'activo') {
            $where[] = 'a.activo = 1';
        } elseif (($f['estado'] ?? '') === 'inactivo') {
            $where[] = 'a.activo = 0';
        }

        $sql = "SELECT a.*,
                       (SELECT COUNT(*) FROM negocios WHERE activo = 1) AS total_negocios,
                       (SELECT COUNT(*) FROM aviso_negocio an WHERE an.aviso_id = a.id) AS n_negocios,
                       (SELECT GROUP_CONCAT(n.nombre ORDER BY n.nombre SEPARATOR ', ')
                          FROM aviso_negocio an JOIN negocios n ON n.id = an.negocio_id
                         WHERE an.aviso_id = a.id) AS negocios_nombres,
                       (SELECT GROUP_CONCAT(CONCAT(h.dia_semana, '|', TIME_FORMAT(h.hora_inicio, '%H:%i'))
                               ORDER BY h.dia_semana, h.hora_inicio SEPARATOR ',')
                          FROM aviso_horarios h WHERE h.aviso_id = a.id) AS horarios_raw
                  FROM avisos a";
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY a.actualizado_en DESC, a.id DESC';

        $filas = Database::todos($sql, $params);
        foreach ($filas as &$fila) {
            $fila['negocios_texto'] = ((int)$fila['n_negocios'] > 0 && (int)$fila['n_negocios'] >= (int)$fila['total_negocios'])
                ? 'Todos'
                : ($fila['negocios_nombres'] ?: '—');
            $fila['horarios_texto'] = self::formatearHorarios($fila);
        }
        return $filas;
    }

    /** Texto compacto para la columna "Días y horarios programados". */
    private static function formatearHorarios(array $fila): string
    {
        if ($fila['tipo_envio'] === 'recurrente') {
            if (!$fila['horarios_raw']) return '—';
            $partes = [];
            foreach (explode(',', $fila['horarios_raw']) as $par) {
                [$dia, $hora] = explode('|', $par);
                $partes[] = (self::DIAS_ABREV[(int)$dia] ?? '?') . ' ' . $hora;
            }
            return implode(' · ', $partes);
        }
        if ($fila['tipo_envio'] === 'programado') {
            if (!$fila['fecha_hora']) return '—';
            return \fecha_dmy(substr($fila['fecha_hora'], 0, 10)) . ' ' . substr($fila['fecha_hora'], 11, 5);
        }
        // inmediato
        return 'Una vez · ' . \fecha_dmy(substr((string)$fila['creado_en'], 0, 10));
    }

    // ---- CRUD (aviso_form.php) ----

    public static function porId(int $id): ?array
    {
        return Database::uno('SELECT * FROM avisos WHERE id = ?', [$id]);
    }

    public static function crear(array $d, int $usuarioId): int
    {
        Database::consultar(
            "INSERT INTO avisos (titulo, mensaje, color, tipo_envio, fecha_hora, duracion_min,
                                  fecha_desde, fecha_hasta, activo, creado_por, actualizado_por)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)",
            [$d['titulo'], $d['mensaje'], $d['color'], $d['tipo_envio'], $d['fecha_hora'],
             $d['duracion_min'], $d['fecha_desde'], $d['fecha_hasta'], $d['activo'], $usuarioId, $usuarioId]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    public static function actualizar(int $id, array $d, int $usuarioId): void
    {
        Database::consultar(
            "UPDATE avisos SET titulo=?, mensaje=?, color=?, tipo_envio=?, fecha_hora=?, duracion_min=?,
                                fecha_desde=?, fecha_hasta=?, activo=?, actualizado_por=?
              WHERE id=?",
            [$d['titulo'], $d['mensaje'], $d['color'], $d['tipo_envio'], $d['fecha_hora'],
             $d['duracion_min'], $d['fecha_desde'], $d['fecha_hasta'], $d['activo'], $usuarioId, $id]
        );
    }

    public static function cambiarActivo(int $id, bool $activo): void
    {
        Database::consultar('UPDATE avisos SET activo = ? WHERE id = ?', [$activo ? 1 : 0, $id]);
    }

    public static function eliminar(int $id): void
    {
        Database::consultar('DELETE FROM avisos WHERE id = ?', [$id]);
    }

    // ---- Destinatarios (N:N, mismo patrón que Usuario::reasignarNegocios()) ----

    public static function negociosIdsDe(int $id): array
    {
        return array_map('intval', array_column(
            Database::todos('SELECT negocio_id FROM aviso_negocio WHERE aviso_id = ?', [$id]),
            'negocio_id'
        ));
    }

    public static function reasignarNegocios(int $id, array $negocioIds): void
    {
        Database::consultar('DELETE FROM aviso_negocio WHERE aviso_id = ?', [$id]);
        foreach ($negocioIds as $nid) {
            Database::consultar('INSERT INTO aviso_negocio (aviso_id, negocio_id) VALUES (?,?)', [$id, (int)$nid]);
        }
    }

    // ---- Entrega al POS (Etapa 2) ----

    /**
     * Todos los avisos vigentes AHORA MISMO para un negocio, ordenados por
     * ventana_inicio (orden de llegada a la cola del navegador). Evalúa los
     * 3 casos por separado porque cada uno define "vigente" distinto:
     *   - inmediato/programado: ventana absoluta desde fecha_hora (o
     *     creado_en si es inmediato) hasta +duracion_min.
     *   - recurrente, horario de HOY.
     *   - recurrente, horario de AYER que todavía no cerró su ventana (para
     *     que un horario como 23:50+30min siga vigente pasada la medianoche).
     */
    public static function vigentesParaNegocio(int $negocioId): array
    {
        $sql = "SELECT a.id, a.titulo, a.mensaje, a.color, a.duracion_min,
                       COALESCE(a.fecha_hora, a.creado_en) AS ventana_inicio
                  FROM avisos a JOIN aviso_negocio an ON an.aviso_id = a.id
                 WHERE a.activo = 1 AND an.negocio_id = ?
                   AND a.tipo_envio IN ('inmediato','programado')
                   AND COALESCE(a.fecha_hora, a.creado_en) <= NOW()
                   AND NOW() < COALESCE(a.fecha_hora, a.creado_en) + INTERVAL a.duracion_min MINUTE

                UNION

                SELECT a.id, a.titulo, a.mensaje, a.color, a.duracion_min,
                       TIMESTAMP(CURDATE(), h.hora_inicio) AS ventana_inicio
                  FROM avisos a
                  JOIN aviso_negocio an ON an.aviso_id = a.id
                  JOIN aviso_horarios h ON h.aviso_id = a.id
                 WHERE a.activo = 1 AND an.negocio_id = ?
                   AND a.tipo_envio = 'recurrente'
                   AND h.dia_semana = (WEEKDAY(CURDATE()) + 1)
                   AND (a.fecha_desde IS NULL OR a.fecha_desde <= CURDATE())
                   AND (a.fecha_hasta IS NULL OR a.fecha_hasta >= CURDATE())
                   AND NOW() >= TIMESTAMP(CURDATE(), h.hora_inicio)
                   AND NOW() <  TIMESTAMP(CURDATE(), h.hora_inicio) + INTERVAL a.duracion_min MINUTE

                UNION

                SELECT a.id, a.titulo, a.mensaje, a.color, a.duracion_min,
                       TIMESTAMP(CURDATE() - INTERVAL 1 DAY, h.hora_inicio) AS ventana_inicio
                  FROM avisos a
                  JOIN aviso_negocio an ON an.aviso_id = a.id
                  JOIN aviso_horarios h ON h.aviso_id = a.id
                 WHERE a.activo = 1 AND an.negocio_id = ?
                   AND a.tipo_envio = 'recurrente'
                   AND h.dia_semana = (WEEKDAY(CURDATE() - INTERVAL 1 DAY) + 1)
                   AND (a.fecha_desde IS NULL OR a.fecha_desde <= CURDATE() - INTERVAL 1 DAY)
                   AND (a.fecha_hasta IS NULL OR a.fecha_hasta >= CURDATE() - INTERVAL 1 DAY)
                   AND NOW() >= TIMESTAMP(CURDATE() - INTERVAL 1 DAY, h.hora_inicio)
                   AND NOW() <  TIMESTAMP(CURDATE() - INTERVAL 1 DAY, h.hora_inicio) + INTERVAL a.duracion_min MINUTE

                ORDER BY ventana_inicio, id";
        return Database::todos($sql, [$negocioId, $negocioId, $negocioId]);
    }

    /**
     * De los ids que el navegador dice tener en su cola, cuáles hay que
     * retirar porque un admin los desactivó o eliminó mientras esperaban
     * turno o se estaban mostrando (ver Aviso::vigentesParaNegocio: una vez
     * vigente, un aviso se queda en la cola del navegador aunque su propia
     * ventana ya haya cerrado -- solo esto, o el cierre manual, lo sacan).
     */
    public static function retirarDeCola(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $activos = array_map('intval', array_column(
            Database::todos("SELECT id FROM avisos WHERE id IN ($marcas) AND activo = 1", $ids),
            'id'
        ));
        return array_values(array_diff($ids, $activos));
    }

    // ---- Horarios recurrentes (día x hora, DELETE+INSERT) ----

    public static function horariosDe(int $id): array
    {
        return Database::todos(
            'SELECT dia_semana, hora_inicio FROM aviso_horarios WHERE aviso_id = ? ORDER BY dia_semana, hora_inicio',
            [$id]
        );
    }

    /** $horarios: lista de ['dia_semana' => int, 'hora_inicio' => 'HH:MM']. */
    public static function guardarHorarios(int $id, array $horarios): void
    {
        Database::consultar('DELETE FROM aviso_horarios WHERE aviso_id = ?', [$id]);
        foreach ($horarios as $h) {
            Database::consultar(
                'INSERT INTO aviso_horarios (aviso_id, dia_semana, hora_inicio) VALUES (?,?,?)',
                [$id, $h['dia_semana'], $h['hora_inicio']]
            );
        }
    }
}
