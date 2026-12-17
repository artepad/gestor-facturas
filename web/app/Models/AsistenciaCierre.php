<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Cierre mensual de asistencia (Fase 7). Congela, por negocio o de forma
 * general (todos los negocios a la vez), una fotografia dia-por-dia de cada
 * trabajador relevante en cierre_asistencia_detalle -- de ahi en adelante
 * los reportes de ese periodo leen SIEMPRE el snapshot (nunca
 * AsistenciaCalculo en vivo), para que sigan siendo reproducibles aunque mas
 * adelante cambien contratos o turnos (ver comentario grande del modulo en
 * lib/esquema.sql).
 *
 * Reglas de unicidad (ver UNIQUE KEY uq_cierre_periodo en el esquema):
 * - Un negocio puntual no puede cerrarse dos veces el mismo (anio,mes) --
 *   lo impide esa UNIQUE a nivel de motor.
 * - Un cierre GENERAL (negocio_id NULL) cubre TODOS los negocios de una
 *   vez; no convive con ningun otro cierre (especifico o general) de ese
 *   mismo (anio,mes) -- esto SI hay que reforzarlo en el Modelo (la UNIQUE
 *   no lo hace sola porque MySQL permite varios NULL), con un SELECT ...
 *   FOR UPDATE que toma un gap lock sobre el rango del indice antes de
 *   insertar, para que dos clics simultaneos de "Cierre general" no
 *   generen dos filas.
 * - periodoCerrado() es el guardia que usa el resto del modulo (marcar
 *   entrada/salida, registrar jornada manual, turnos) para rechazar
 *   escrituras dentro de un mes ya cerrado para ese negocio.
 */
final class AsistenciaCierre
{
    /** ¿Hay un cierre (especifico de este negocio, o general) que cubra esta fecha? Usado como guardia antes de escribir cualquier dato de asistencia. */
    public static function periodoCerrado(int $negocioId, string $fecha): bool
    {
        $anio = (int)substr($fecha, 0, 4);
        $mes = (int)substr($fecha, 5, 2);
        $fila = Database::uno(
            "SELECT id FROM cierres_asistencia WHERE anio = ? AND mes = ? AND (negocio_id = ? OR negocio_id IS NULL) LIMIT 1",
            [$anio, $mes, $negocioId]
        );
        return $fila !== null;
    }

    /** Igual que periodoCerrado() pero sin un negocio puntual (para el registro manual/planilla cuando el filtro de negocio es "todos"): true si CUALQUIER negocio tiene cerrado ese mes, o si hay un cierre general. */
    public static function algunoCerrado(string $fecha): bool
    {
        $anio = (int)substr($fecha, 0, 4);
        $mes = (int)substr($fecha, 5, 2);
        $fila = Database::uno("SELECT id FROM cierres_asistencia WHERE anio = ? AND mes = ? LIMIT 1", [$anio, $mes]);
        return $fila !== null;
    }

    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT c.*, n.nombre AS negocio_nombre, u.nombre AS cerrado_por_nombre
             FROM cierres_asistencia c
             LEFT JOIN negocios n ON n.id = c.negocio_id
             LEFT JOIN usuarios u ON u.id = c.cerrado_por
             WHERE c.id = ?",
            [$id]
        );
    }

    public static function listado(): array
    {
        return Database::todos(
            "SELECT c.*, n.nombre AS negocio_nombre, u.nombre AS cerrado_por_nombre,
                    (SELECT COUNT(DISTINCT trabajador_id) FROM cierre_asistencia_detalle d WHERE d.cierre_id = c.id) AS n_trabajadores
             FROM cierres_asistencia c
             LEFT JOIN negocios n ON n.id = c.negocio_id
             LEFT JOIN usuarios u ON u.id = c.cerrado_por
             ORDER BY c.anio DESC, c.mes DESC, n.nombre ASC"
        );
    }

    /** El detalle snapshot de un cierre, con el nombre del trabajador -- lo que leen los Reportes de un periodo ya cerrado. */
    public static function detalle(int $cierreId): array
    {
        return Database::todos(
            "SELECT d.*, u.nombre AS trabajador_nombre
             FROM cierre_asistencia_detalle d
             JOIN trabajadores t ON t.id = d.trabajador_id
             JOIN usuarios u ON u.id = t.usuario_id
             WHERE d.cierre_id = ?
             ORDER BY u.nombre, d.fecha",
            [$cierreId]
        );
    }

    /**
     * Resumen previo a confirmar un cierre: trabajadores involucrados y sus
     * totales del periodo, jornadas incompletas e incidencias pendientes que
     * lo bloquearían, y si ese (anio,mes,negocio) ya está cerrado. $negocioId
     * null = resumen de un cierre GENERAL (todos los negocios).
     */
    public static function resumen(?int $negocioId, int $anio, int $mes): array
    {
        [$desde, $hasta] = self::rangoDelMes($anio, $mes);

        $yaCerrado = $negocioId !== null
            ? self::periodoCerrado($negocioId, $desde)
            : self::algunoCerradoEnMes($anio, $mes);

        $trabajadorIds = self::trabajadoresRelevantes($negocioId);

        $trabajadores = [];
        $totalGeneral = ['normal' => 0, 'cambio_turno' => 0, 'reemplazo' => 0, 'adicional' => 0, 'total' => 0, 'ausencias' => 0];
        foreach ($trabajadorIds as $tid) {
            $t = Trabajador::porId($tid);
            if (!$t) continue;
            $calculo = AsistenciaCalculo::calcularRango($tid, $desde, $hasta, $negocioId);
            $tot = $calculo['totales'];
            $ausencias = 0;
            foreach ($calculo['dias'] as $d) {
                if ($d['estado'] === 'ausente') $ausencias++;
            }
            $trabajadores[] = [
                'id' => $tid, 'nombre' => $t['usuario_nombre'],
                'total' => $tot['total'], 'normal' => $tot['normal'], 'cambio_turno' => $tot['cambio_turno'],
                'reemplazo' => $tot['reemplazo'], 'adicional' => $tot['adicional'], 'ausencias' => $ausencias,
            ];
            foreach (['normal', 'cambio_turno', 'reemplazo', 'adicional', 'total'] as $k) {
                $totalGeneral[$k] += $tot[$k];
            }
            $totalGeneral['ausencias'] += $ausencias;
        }

        return [
            'desde' => $desde, 'hasta' => $hasta, 'ya_cerrado' => $yaCerrado,
            'trabajadores' => $trabajadores, 'totales' => $totalGeneral,
            'jornadas_incompletas' => self::jornadasIncompletas($negocioId, $hasta),
            'incidencias_pendientes' => self::incidenciasPendientes($negocioId, $desde, $hasta),
        ];
    }

    /** Cierra un negocio puntual. Lanza RuntimeException con un mensaje claro si no se puede (ya cerrado, jornadas incompletas, incidencias pendientes). */
    public static function cerrarNegocio(int $negocioId, int $anio, int $mes, int $cerradoPor): int
    {
        [$desde, $hasta] = self::rangoDelMes($anio, $mes);
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            if (self::periodoCerrado($negocioId, $desde)) {
                throw new RuntimeException('Este período ya está cerrado para este negocio (o fue incluido en un cierre general).');
            }
            self::validarSinBloqueos($negocioId, $desde, $hasta);

            $st = $pdo->prepare(
                "INSERT INTO cierres_asistencia (anio, mes, negocio_id, cerrado_por) VALUES (?,?,?,?)"
            );
            $st->execute([$anio, $mes, $negocioId, $cerradoPor]);
            $cierreId = (int)$pdo->lastInsertId();

            self::congelarDetalle($cierreId, self::trabajadoresRelevantes($negocioId), $negocioId, $desde, $hasta);

            if ($propia) $pdo->commit();
            return $cierreId;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Cierra TODOS los negocios de una vez (una sola fila con negocio_id NULL). Usa un SELECT ... FOR UPDATE sobre el rango del indice para que dos clics simultáneos no generen dos cierres generales del mismo mes. */
    public static function cerrarGeneral(int $anio, int $mes, int $cerradoPor): int
    {
        [$desde, $hasta] = self::rangoDelMes($anio, $mes);
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            // Gap lock sobre (anio,mes,*): cualquier otra transaccion que intente
            // leer o insertar en este mismo rango espera hasta que esta termine.
            $pdo->prepare("SELECT id FROM cierres_asistencia WHERE anio = ? AND mes = ? FOR UPDATE")
                ->execute([$anio, $mes]);
            if (self::algunoCerradoEnMes($anio, $mes)) {
                throw new RuntimeException('Ya existe algún cierre (general o de un negocio puntual) para este mes.');
            }
            self::validarSinBloqueos(null, $desde, $hasta);

            $st = $pdo->prepare(
                "INSERT INTO cierres_asistencia (anio, mes, negocio_id, cerrado_por) VALUES (?,?,NULL,?)"
            );
            $st->execute([$anio, $mes, $cerradoPor]);
            $cierreId = (int)$pdo->lastInsertId();

            self::congelarDetalle($cierreId, self::trabajadoresRelevantes(null), null, $desde, $hasta);

            if ($propia) $pdo->commit();
            return $cierreId;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** @return array{0: string, 1: string} [$desde, $hasta] del mes calendario completo. */
    private static function rangoDelMes(int $anio, int $mes): array
    {
        $desde = sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = date('Y-m-t', strtotime($desde));
        return [$desde, $hasta];
    }

    private static function algunoCerradoEnMes(int $anio, int $mes): bool
    {
        $fila = Database::uno("SELECT id FROM cierres_asistencia WHERE anio = ? AND mes = ? LIMIT 1", [$anio, $mes]);
        return $fila !== null;
    }

    /** Ids de trabajador relevantes: asignados a $negocioId (null = todos los trabajadores de la ficha). Publico: App\Models\AsistenciaReporte reusa exactamente el mismo criterio para "informe general por negocio". */
    public static function trabajadoresRelevantes(?int $negocioId): array
    {
        $todos = Trabajador::listado();
        if ($negocioId === null) {
            return array_map(fn($t) => (int)$t['id'], $todos);
        }
        $ids = [];
        foreach ($todos as $t) {
            if (in_array($negocioId, Usuario::negociosIdsDe((int)$t['usuario_id']), true)) {
                $ids[] = (int)$t['id'];
            }
        }
        return $ids;
    }

    /** Jornadas abiertas (sin cerrar) iniciadas hasta el fin del periodo -- bloquean el cierre. */
    private static function jornadasIncompletas(?int $negocioId, string $hasta): array
    {
        $params = [$hasta];
        $sql = "SELECT j.id, j.trabajador_id, j.abierta_en, u.nombre AS trabajador_nombre
                FROM jornadas_trabajador j
                JOIN trabajadores t ON t.id = j.trabajador_id
                JOIN usuarios u ON u.id = t.usuario_id
                WHERE j.cerrada_en IS NULL AND DATE(j.abierta_en) <= ?";
        if ($negocioId !== null) { $sql .= " AND j.negocio_id = ?"; $params[] = $negocioId; }
        return Database::todos($sql . " ORDER BY j.abierta_en", $params);
    }

    /** Solicitudes de corrección pendientes dentro del periodo -- bloquean el cierre (Fase 8 construye el flujo que las crea; este modulo solo las respeta si existen). correcciones_asistencia no tiene negocio_id propio, asi que el alcance por negocio se aplica via la lista de trabajadores relevantes. */
    private static function incidenciasPendientes(?int $negocioId, string $desde, string $hasta): array
    {
        $ids = self::trabajadoresRelevantes($negocioId);
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        return Database::todos(
            "SELECT c.id, c.trabajador_id, c.fecha, c.tipo_solicitud, u.nombre AS trabajador_nombre
             FROM correcciones_asistencia c
             JOIN trabajadores t ON t.id = c.trabajador_id
             JOIN usuarios u ON u.id = t.usuario_id
             WHERE c.estado = 'pendiente' AND c.fecha BETWEEN ? AND ? AND c.trabajador_id IN ($in)
             ORDER BY c.fecha",
            array_merge([$desde, $hasta], $ids)
        );
    }

    private static function validarSinBloqueos(?int $negocioId, string $desde, string $hasta): void
    {
        $incompletas = self::jornadasIncompletas($negocioId, $hasta);
        if ($incompletas) {
            throw new RuntimeException(
                'Hay ' . count($incompletas) . ' jornada(s) sin cerrar (marcación de entrada sin salida) dentro de este período. '
                . 'Ciérralas (o corrígelas) antes de cerrar el mes.'
            );
        }
        $incidencias = self::incidenciasPendientes($negocioId, $desde, $hasta);
        if ($incidencias) {
            throw new RuntimeException(
                'Hay ' . count($incidencias) . ' solicitud(es) de corrección pendiente(s) dentro de este período. '
                . 'Resuélvelas antes de cerrar el mes.'
            );
        }
    }

    /** Congela, para cada trabajador relevante, un snapshot dia-por-dia del periodo. */
    private static function congelarDetalle(int $cierreId, array $trabajadorIds, ?int $negocioId, string $desde, string $hasta): void
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare(
            "INSERT INTO cierre_asistencia_detalle
               (cierre_id, trabajador_id, fecha, minutos_normal, minutos_reemplazo, minutos_cambio_turno,
                minutos_adicional, minutos_total, estado, entrada, salida, es_dia_contractual)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        foreach ($trabajadorIds as $tid) {
            $calculo = AsistenciaCalculo::calcularRango($tid, $desde, $hasta, $negocioId);
            foreach ($calculo['dias'] as $fecha => $d) {
                $st->execute([
                    $cierreId, $tid, $fecha,
                    $d['normal'], $d['reemplazo'], $d['cambio_turno'], $d['adicional'], $d['total'],
                    $d['estado'], $d['entrada'], $d['salida'], $d['es_dia_contractual'] ? 1 : 0,
                ]);
            }
        }
    }
}
