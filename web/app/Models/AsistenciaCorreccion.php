<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Solicitudes de corrección de asistencia (Fase 8). Una trabajadora pide
 * corregir una marcación (hora de entrada/salida de una jornada ya
 * registrada) o agregar una que se le olvidó marcar por completo; un admin
 * aprueba o rechaza. NUNCA se sobrescribe la jornada original ni se inserta
 * nada en jornadas_trabajador: la corrección vive siempre como su propia
 * fila en correcciones_asistencia (valor_anterior/valor_propuesto), y
 * AsistenciaCalculo::calcularRango() es quien, al calcular, superpone la
 * corrección APROBADA más reciente de cada jornada (o de cada fecha, para
 * una jornada que falta) sobre las marcaciones reales -- así el cálculo (y
 * todo lo que lo reusa: planilla, Mi asistencia, Reportes, Cierre) solo
 * cambia cuando una corrección queda aprobada, nunca con una pendiente o
 * rechazada (ver el comentario grande del módulo en lib/esquema.sql).
 *
 * Dos tipos en uso hoy (de los 6 que acepta la columna tipo_solicitud):
 * - 'ajuste_hora': corrige la hora_entrada/hora_salida de una jornada que
 *   SÍ existe (jornada_id apunta a esa fila de jornadas_trabajador).
 * - 'agregar_jornada': ese día no hay ninguna marcación (se olvidó marcar
 *   por completo) -- jornada_id queda NULL, valor_propuesto trae también
 *   negocio_id (no hay jornada existente de la que heredarlo).
 * Los otros 4 (ausencia_justificada/permiso/vacaciones/licencia_medica)
 * quedan fuera de esta primera entrega -- el dueño solo pidió "corregir
 * entradas, salidas, marcaciones olvidadas y jornadas incompletas".
 */
final class AsistenciaCorreccion
{
    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT c.*, u.nombre AS trabajador_nombre, t.usuario_id,
                    us.nombre AS solicitado_por_nombre, ur.nombre AS revisado_por_nombre
             FROM correcciones_asistencia c
             JOIN trabajadores t ON t.id = c.trabajador_id
             JOIN usuarios u ON u.id = t.usuario_id
             LEFT JOIN usuarios us ON us.id = c.solicitado_por
             LEFT JOIN usuarios ur ON ur.id = c.revisado_por
             WHERE c.id = ?",
            [$id]
        );
    }

    /** Historial propio de un trabajador (para "Mi asistencia"), más reciente primero. */
    public static function listarDeTrabajador(int $trabajadorId, int $limite = 20): array
    {
        return Database::todos(
            "SELECT c.*, ur.nombre AS revisado_por_nombre
             FROM correcciones_asistencia c
             LEFT JOIN usuarios ur ON ur.id = c.revisado_por
             WHERE c.trabajador_id = ?
             ORDER BY c.creado_en DESC
             LIMIT " . max(1, $limite),
            [$trabajadorId]
        );
    }

    /**
     * Listado para la pantalla de revisión del admin. $estado = 'pendiente'
     * (por defecto, la cola de trabajo) o '' para todas (historial).
     * $negocioId acota a trabajadores asignados a ese negocio -- la tabla
     * no tiene negocio_id propio, así que se reusa el mismo criterio que ya
     * usa AsistenciaCierre::incidenciasPendientes() (trabajadoresRelevantes()).
     */
    public static function listar(?int $negocioId, string $estado = 'pendiente'): array
    {
        $ids = AsistenciaCierre::trabajadoresRelevantes($negocioId);
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $params = $ids;
        $sql = "SELECT c.*, u.nombre AS trabajador_nombre, ur.nombre AS revisado_por_nombre
                FROM correcciones_asistencia c
                JOIN trabajadores t ON t.id = c.trabajador_id
                JOIN usuarios u ON u.id = t.usuario_id
                LEFT JOIN usuarios ur ON ur.id = c.revisado_por
                WHERE c.trabajador_id IN ($in)";
        if ($estado !== '') { $sql .= " AND c.estado = ?"; $params[] = $estado; }
        return Database::todos($sql . " ORDER BY c.creado_en DESC", $params);
    }

    /**
     * Crea una solicitud. $valorPropuesto siempre trae hora_entrada/hora_salida
     * ('HH:MM'); para 'agregar_jornada' además negocio_id. $valorAnterior es
     * el snapshot de lo que había antes (o null para 'agregar_jornada', que
     * no corrige nada existente) -- solo para mostrar en pantalla/auditoría,
     * nunca se usa para calcular.
     *
     * @throws RuntimeException si el período ya está cerrado para el negocio correspondiente.
     */
    public static function crear(
        int $trabajadorId, string $tipoSolicitud, string $fecha, ?int $jornadaId,
        ?array $valorAnterior, array $valorPropuesto, string $motivo, int $solicitadoPor
    ): int {
        $negocioId = (int)$valorPropuesto['negocio_id'];
        if (AsistenciaCierre::periodoCerrado($negocioId, $fecha)) {
            throw new RuntimeException('Ese período ya está cerrado para ese negocio -- no se pueden solicitar correcciones ahí.');
        }

        Database::consultar(
            "INSERT INTO correcciones_asistencia
               (trabajador_id, jornada_id, fecha, tipo_solicitud, valor_anterior, valor_propuesto, motivo, solicitado_por)
             VALUES (?,?,?,?,?,?,?,?)",
            [
                $trabajadorId, $jornadaId, $fecha, $tipoSolicitud,
                $valorAnterior !== null ? json_encode($valorAnterior) : null,
                json_encode($valorPropuesto), $motivo, $solicitadoPor,
            ]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    /**
     * Aprueba una solicitud pendiente: valida que no sea autoaprobación, que
     * el período correspondiente siga abierto y (para 'agregar_jornada')
     * que la jornada propuesta no se superponga con una marcación real que
     * haya aparecido mientras la solicitud esperaba revisión. No toca
     * jornadas_trabajador -- el cálculo la recoge sola (ver AsistenciaCalculo).
     *
     * @throws RuntimeException con un mensaje listo para mostrar si no se puede.
     */
    public static function aprobar(int $id, int $revisorId, ?string $comentario): array
    {
        return self::resolver($id, $revisorId, 'aprobada', $comentario, true);
    }

    /** Rechaza una solicitud pendiente. Misma regla de "nunca autoaprobarse" (ni autorechazarse). */
    public static function rechazar(int $id, int $revisorId, ?string $comentario): array
    {
        return self::resolver($id, $revisorId, 'rechazada', $comentario, false);
    }

    private static function resolver(int $id, int $revisorId, string $nuevoEstado, ?string $comentario, bool $validarBloqueos): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT * FROM correcciones_asistencia WHERE id = ? FOR UPDATE");
            $st->execute([$id]);
            $c = $st->fetch();
            if (!$c) {
                throw new RuntimeException('Esa solicitud de corrección no existe.');
            }
            if ($c['estado'] !== 'pendiente') {
                throw new RuntimeException('Esa solicitud ya fue revisada -- no se puede volver a resolver.');
            }
            if ((int)$c['solicitado_por'] === $revisorId) {
                throw new RuntimeException('No puedes revisar una solicitud que tú mismo pediste -- debe hacerlo otro administrador.');
            }

            $valorPropuesto = json_decode($c['valor_propuesto'], true) ?: [];
            $negocioId = self::negocioDe($c, $valorPropuesto);

            if ($validarBloqueos) {
                if ($negocioId !== null && AsistenciaCierre::periodoCerrado($negocioId, $c['fecha'])) {
                    throw new RuntimeException('El período de esa fecha ya está cerrado para ese negocio -- no se puede aprobar.');
                }
                self::validarSinSuperposicion($pdo, $c, $valorPropuesto);
            }

            $pdo->prepare(
                "UPDATE correcciones_asistencia
                 SET estado = ?, revisado_por = ?, revisado_en = NOW(), comentario_revision = ?
                 WHERE id = ?"
            )->execute([$nuevoEstado, $revisorId, $comentario !== '' ? $comentario : null, $id]);

            if ($propia) $pdo->commit();
            return array_merge($c, ['negocio_id_resuelto' => $negocioId]);
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Negocio al que corresponde esta solicitud: el de la jornada existente (ajuste_hora) o el que trae valor_propuesto (agregar_jornada). */
    private static function negocioDe(array $c, array $valorPropuesto): ?int
    {
        if ($c['jornada_id'] !== null) {
            $j = Database::uno("SELECT negocio_id FROM jornadas_trabajador WHERE id = ?", [$c['jornada_id']]);
            return $j ? (int)$j['negocio_id'] : null;
        }
        return isset($valorPropuesto['negocio_id']) ? (int)$valorPropuesto['negocio_id'] : null;
    }

    /**
     * Al aprobar, revalida que el horario propuesto no choque con una
     * marcación real que haya aparecido después de hecha la solicitud
     * (ej. la trabajadora terminó marcando normal ese día mientras la
     * solicitud esperaba revisión).
     */
    private static function validarSinSuperposicion(PDO $pdo, array $c, array $valorPropuesto): void
    {
        $horaEntrada = $valorPropuesto['hora_entrada'] ?? null;
        $horaSalida = $valorPropuesto['hora_salida'] ?? null;
        if (!$horaEntrada || !$horaSalida) return;

        $abiertaEn = $c['fecha'] . ' ' . $horaEntrada . ':00';
        $cerradaEn = $c['fecha'] . ' ' . $horaSalida . ':00';

        $sql = "SELECT id FROM jornadas_trabajador
                WHERE trabajador_id = ? AND DATE(abierta_en) = ?
                  AND (cerrada_en IS NULL OR (abierta_en < ? AND ? < cerrada_en))";
        $params = [(int)$c['trabajador_id'], $c['fecha'], $cerradaEn, $abiertaEn];
        if ($c['jornada_id'] !== null) { $sql .= " AND id <> ?"; $params[] = (int)$c['jornada_id']; }

        $st = $pdo->prepare($sql);
        $st->execute($params);
        if ($st->fetch()) {
            throw new RuntimeException('Ya existe una marcación real de ese trabajador ese día que se superpone con el horario propuesto -- no se puede aprobar tal cual.');
        }
    }

    /**
     * Correcciones APROBADAS de un trabajador dentro de [$desde,$hasta], ya
     * resueltas a "la más reciente por jornada/fecha" -- lo que
     * AsistenciaCalculo::calcularRango() necesita para superponerlas sobre
     * las marcaciones reales. Nunca se devuelve una corrección pendiente o
     * rechazada: el cálculo solo cambia cuando una queda aprobada.
     *
     * @return array{por_jornada: array<int,array>, por_fecha: array<string,array>}
     */
    public static function aprobadasParaCalculo(int $trabajadorId, string $desde, string $hasta): array
    {
        $filas = Database::todos(
            "SELECT * FROM correcciones_asistencia
             WHERE trabajador_id = ? AND estado = 'aprobada' AND fecha BETWEEN ? AND ?
             ORDER BY id ASC",
            [$trabajadorId, $desde, $hasta]
        );
        $porJornada = [];
        $porFecha = [];
        foreach ($filas as $f) {
            $vp = json_decode($f['valor_propuesto'], true) ?: [];
            if ($f['jornada_id'] !== null) {
                $porJornada[(int)$f['jornada_id']] = $vp; // la última (filas en orden ascendente) gana, por sobreescritura
            } else {
                $porFecha[$f['fecha']] = $vp;
            }
        }
        return ['por_jornada' => $porJornada, 'por_fecha' => $porFecha];
    }
}
