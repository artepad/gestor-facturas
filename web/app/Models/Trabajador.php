<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use RuntimeException;
use Throwable;

/**
 * Ficha de trabajador -- SIEMPRE 1 a 1 con un usuario existente (ver el
 * comentario grande del modulo Asistencia en lib/esquema.sql: evita duplicar
 * login/PIN/negocios asignados, que ya viven en usuarios/usuario_negocio).
 *
 * El historial de jornadas contractuales queda versionado por vigencia:
 * nunca se edita una fila pasada, solo se cierra (vigente_hasta) y se crea
 * una nueva con vigente_hasta = NULL ("la vigente hoy"). Turnos programados
 * y jornadas reales (Fases 3+) viven en tablas aparte y no se tocan aqui.
 */
final class Trabajador
{
    /** Listado para la tabla principal: ficha + usuario + jornada vigente. */
    public static function listado(): array
    {
        return Database::todos(
            "SELECT t.*, u.nombre AS usuario_nombre, u.email, u.rol, u.color,
                    jc.horas_semanales, jc.dias_laborales, jc.hora_entrada, jc.hora_salida,
                    (SELECT COUNT(*) FROM usuario_negocio un WHERE un.usuario_id = t.usuario_id) AS n_negocios
             FROM trabajadores t
             JOIN usuarios u ON u.id = t.usuario_id
             LEFT JOIN jornadas_contractuales jc
                    ON jc.trabajador_id = t.id AND jc.vigente_hasta IS NULL
             ORDER BY t.activo DESC, u.nombre ASC"
        );
    }

    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT t.*, u.nombre AS usuario_nombre, u.email, u.rol, u.color, u.id AS usuario_id
             FROM trabajadores t JOIN usuarios u ON u.id = t.usuario_id
             WHERE t.id = ?",
            [$id]
        );
    }

    /** La ficha de trabajador de un usuario (Fase 6: POS/Mi asistencia parten siempre del usuario de la sesión, nunca de un id de trabajador que mande el navegador). */
    public static function porUsuarioId(int $usuarioId): ?array
    {
        return Database::uno(
            "SELECT t.*, u.nombre AS usuario_nombre, u.email, u.rol, u.color, u.pin_hash, u.id AS usuario_id
             FROM trabajadores t JOIN usuarios u ON u.id = t.usuario_id
             WHERE t.usuario_id = ?",
            [$usuarioId]
        );
    }

    /**
     * Usuarios que pueden convertirse en trabajador: activos, con rol
     * 'admin' o 'vendedor' (nunca 'representante' -- ese es externo; el rol
     * 'trabajador' que existia hasta 2026-12-17 se retiro, ver
     * web/docs/CAMBIOS.md), y que todavia no tengan ficha. $incluirUsuarioId
     * se usa al editar, para que el propio usuario de esa ficha siga
     * apareciendo en el selector aunque ya tenga una fila en trabajadores.
     */
    public static function usuariosElegibles(?int $incluirUsuarioId = null): array
    {
        return Database::todos(
            "SELECT id, nombre, email, rol FROM usuarios
             WHERE activo = 1 AND rol IN ('admin','vendedor')
               AND (id NOT IN (SELECT usuario_id FROM trabajadores) OR id = ?)
             ORDER BY nombre",
            [$incluirUsuarioId ?: 0]
        );
    }

    public static function crear(int $usuarioId, array $datos): int
    {
        Database::consultar(
            "INSERT INTO trabajadores (usuario_id, rut_legal, fecha_ingreso, fecha_termino, activo)
             VALUES (?,?,?,?,?)",
            [$usuarioId, $datos['rut_legal'] ?: null, $datos['fecha_ingreso'] ?: null,
             $datos['fecha_termino'] ?: null, $datos['activo']]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    public static function actualizar(int $id, array $datos): void
    {
        Database::consultar(
            "UPDATE trabajadores SET rut_legal = ?, fecha_ingreso = ?, fecha_termino = ?, activo = ?
             WHERE id = ?",
            [$datos['rut_legal'] ?: null, $datos['fecha_ingreso'] ?: null,
             $datos['fecha_termino'] ?: null, $datos['activo'], $id]
        );
    }

    /** Historial completo de jornadas contractuales, mas reciente primero. */
    public static function jornadasDe(int $trabajadorId): array
    {
        return Database::todos(
            "SELECT jc.*, u.nombre AS creado_por_nombre
             FROM jornadas_contractuales jc
             LEFT JOIN usuarios u ON u.id = jc.creado_por
             WHERE jc.trabajador_id = ?
             ORDER BY jc.vigente_desde DESC",
            [$trabajadorId]
        );
    }

    /**
     * Crea la ficha y su primera jornada contractual en una sola transaccion
     * (si algo de la jornada falla -- ej. datos invalidos -- no queda una
     * ficha "coja" sin ninguna jornada). Devuelve el id del trabajador.
     */
    public static function crearConJornadaInicial(int $usuarioId, array $datosFicha, array $datosJornada, int $creadoPor): int
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $id = self::crear($usuarioId, $datosFicha);
            self::crearJornadaContractual($id, $datosJornada, $creadoPor);
            if ($propia) $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Agrega una jornada contractual nueva, cerrando la vigente anterior (si
     * existe) el dia calendario anterior a la nueva vigente_desde. NUNCA
     * edita una fila pasada -- esa es la garantia de "no alterar registros
     * historicos" (ver el comentario grande del modulo en lib/esquema.sql).
     *
     * Toma el mismo candado de fila (`SELECT ... FOR UPDATE`) que ya usa
     * `registrar_movimiento_caja()` sobre `caja_sesiones`, aqui sobre la
     * propia ficha del trabajador: asi dos solicitudes simultaneas de
     * agregar una jornada para el mismo trabajador quedan serializadas por
     * InnoDB en vez de poder crear vigencias superpuestas.
     *
     * @throws RuntimeException si la nueva fecha no deja una vigencia limpia
     *         (mensaje ya listo para mostrar al usuario).
     */
    public static function crearJornadaContractual(int $trabajadorId, array $datos, int $creadoPor): int
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id FROM trabajadores WHERE id = ? FOR UPDATE");
            $st->execute([$trabajadorId]);
            if (!$st->fetch()) {
                throw new RuntimeException('El trabajador indicado no existe.');
            }

            $st = $pdo->prepare(
                "SELECT id, vigente_desde FROM jornadas_contractuales
                 WHERE trabajador_id = ? AND vigente_hasta IS NULL"
            );
            $st->execute([$trabajadorId]);
            $vigente = $st->fetch();

            if ($vigente && $datos['vigente_desde'] <= $vigente['vigente_desde']) {
                require_once dirname(__DIR__, 2) . '/lib/ui.php'; // fecha_dmy()
                throw new RuntimeException(
                    'Ya existe una jornada vigente desde el ' . \fecha_dmy($vigente['vigente_desde']) . '. '
                    . 'La nueva jornada debe comenzar en una fecha posterior a esa.'
                );
            }

            if ($vigente) {
                $pdo->prepare(
                    "UPDATE jornadas_contractuales SET vigente_hasta = DATE_SUB(?, INTERVAL 1 DAY) WHERE id = ?"
                )->execute([$datos['vigente_desde'], $vigente['id']]);
            }

            $st = $pdo->prepare(
                "INSERT INTO jornadas_contractuales
                   (trabajador_id, vigente_desde, horas_semanales, dias_laborales,
                    hora_entrada, hora_salida, notas, creado_por)
                 VALUES (?,?,?,?,?,?,?,?)"
            );
            $st->execute([
                $trabajadorId, $datos['vigente_desde'], $datos['horas_semanales'], $datos['dias_laborales'],
                $datos['hora_entrada'] ?: null, $datos['hora_salida'] ?: null,
                $datos['notas'] ?: null, $creadoPor,
            ]);
            $nuevoId = (int)$pdo->lastInsertId();

            if ($propia) $pdo->commit();
            return $nuevoId;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Fichas de otros trabajadores activos, para el selector "a quién se reemplaza". */
    public static function listadoActivosExcepto(int $id): array
    {
        return Database::todos(
            "SELECT t.id, u.nombre AS usuario_nombre
             FROM trabajadores t JOIN usuarios u ON u.id = t.usuario_id
             WHERE t.activo = 1 AND t.id <> ?
             ORDER BY u.nombre",
            [$id]
        );
    }

    // ===================== Fase 3: patrones de turno y turnos programados =====================

    /** Patrones de turno recurrente de un trabajador (activos primero). */
    public static function patronesDe(int $trabajadorId): array
    {
        return Database::todos(
            "SELECT p.*, n.nombre AS negocio_nombre
             FROM patrones_turno p
             JOIN negocios n ON n.id = p.negocio_id
             WHERE p.trabajador_id = ?
             ORDER BY p.activo DESC, p.dia_semana ASC, p.hora_inicio ASC",
            [$trabajadorId]
        );
    }

    /**
     * Crea una regla recurrente (ej. "todos los lunes 09:00-14:00" o "sábado
     * alternado par, desde el 2026-01-03"). No valida superposición contra
     * otros patrones -- eso solo tiene sentido en fechas concretas, y se
     * revisa recién al materializar con generarTurnos() (ver ahí el porqué).
     */
    public static function crearPatron(int $trabajadorId, array $datos, int $creadoPor): int
    {
        Database::consultar(
            "INSERT INTO patrones_turno
               (trabajador_id, negocio_id, dia_semana, hora_inicio, hora_fin, tipo, alternancia, semana_referencia, vigente_desde, creado_por)
             VALUES (?,?,?,?,?,'normal',?,?,?,?)",
            [$trabajadorId, $datos['negocio_id'], $datos['dia_semana'], $datos['hora_inicio'], $datos['hora_fin'],
             $datos['alternancia'], $datos['semana_referencia'], $datos['vigente_desde'], $creadoPor]
        );
        return (int)Database::pdo()->lastInsertId();
    }

    /** Desactiva un patrón (nunca se borra) -- no afecta los turnos ya generados por él. */
    public static function desactivarPatron(int $patronId, int $trabajadorId): void
    {
        Database::consultar(
            "UPDATE patrones_turno SET activo = 0 WHERE id = ? AND trabajador_id = ?",
            [$patronId, $trabajadorId]
        );
    }

    /** Turnos programados (reales, materializados, no eliminados) de un trabajador en un rango de fechas. */
    public static function turnosProgramadosDe(int $trabajadorId, string $desde, string $hasta): array
    {
        return Database::todos(
            "SELECT t.*, n.nombre AS negocio_nombre, ru.nombre AS reemplazado_nombre
             FROM turnos_programados t
             JOIN negocios n ON n.id = t.negocio_id
             LEFT JOIN trabajadores r ON r.id = t.trabajador_reemplazado_id
             LEFT JOIN usuarios ru ON ru.id = r.usuario_id
             WHERE t.trabajador_id = ? AND t.fecha BETWEEN ? AND ? AND t.eliminado_en IS NULL
             ORDER BY t.fecha ASC, t.hora_inicio ASC",
            [$trabajadorId, $desde, $hasta]
        );
    }

    /**
     * Turnos eliminados de un trabajador en un rango de fechas, para la
     * pantalla de "restaurar". Nunca se borran físicamente -- ver
     * eliminarTurno()/restaurarTurno().
     */
    public static function turnosEliminadosDe(int $trabajadorId, string $desde, string $hasta): array
    {
        return Database::todos(
            "SELECT t.*, n.nombre AS negocio_nombre, ru.nombre AS reemplazado_nombre
             FROM turnos_programados t
             JOIN negocios n ON n.id = t.negocio_id
             LEFT JOIN trabajadores r ON r.id = t.trabajador_reemplazado_id
             LEFT JOIN usuarios ru ON ru.id = r.usuario_id
             WHERE t.trabajador_id = ? AND t.fecha BETWEEN ? AND ? AND t.eliminado_en IS NOT NULL
             ORDER BY t.fecha DESC, t.hora_inicio ASC",
            [$trabajadorId, $desde, $hasta]
        );
    }

    /**
     * Quita (soft-delete) un turno programado puesto por error. NUNCA se
     * borra físicamente: queda con eliminado_en poblado, lo que además
     * sigue bloqueando su (patron_id, fecha) para que "Generar turnos" no
     * lo vuelva a crear solo -- un admin decide si lo restaura
     * (restaurarTurno()) o lo deja eliminado para siempre.
     */
    public static function eliminarTurno(int $turnoId, int $trabajadorId): void
    {
        $turno = Database::uno(
            "SELECT negocio_id, fecha FROM turnos_programados WHERE id = ? AND trabajador_id = ? AND eliminado_en IS NULL",
            [$turnoId, $trabajadorId]
        );
        if (!$turno) return;
        if (AsistenciaCierre::periodoCerrado((int)$turno['negocio_id'], $turno['fecha'])) {
            throw new RuntimeException('Ese período ya está cerrado para este negocio -- no se pueden eliminar turnos ahí.');
        }
        Database::consultar(
            "UPDATE turnos_programados SET eliminado_en = NOW() WHERE id = ? AND trabajador_id = ? AND eliminado_en IS NULL",
            [$turnoId, $trabajadorId]
        );
    }

    /**
     * Restaura un turno eliminado por error -- vuelve a quedar activo,
     * re-validando que no se superponga con algo que se haya agregado
     * mientras tanto.
     *
     * @throws RuntimeException si ahora se superpondría con otro turno.
     */
    public static function restaurarTurno(int $turnoId, int $trabajadorId): void
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                "SELECT * FROM turnos_programados WHERE id = ? AND trabajador_id = ? AND eliminado_en IS NOT NULL FOR UPDATE"
            );
            $st->execute([$turnoId, $trabajadorId]);
            $turno = $st->fetch();
            if (!$turno) {
                throw new RuntimeException('Ese turno no existe o no está eliminado.');
            }
            if (AsistenciaCierre::periodoCerrado((int)$turno['negocio_id'], $turno['fecha'])) {
                throw new RuntimeException('Ese período ya está cerrado para este negocio -- no se pueden restaurar turnos ahí.');
            }
            if (self::turnoSuperpuesto($pdo, $trabajadorId, $turno['fecha'], $turno['hora_inicio'], $turno['hora_fin'], $turnoId)) {
                throw new RuntimeException('No se puede restaurar: ahora se superpone con otro turno que este trabajador tiene programado ese día.');
            }
            $pdo->prepare("UPDATE turnos_programados SET eliminado_en = NULL WHERE id = ?")->execute([$turnoId]);
            if ($propia) $pdo->commit();
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * ¿El trabajador ya tiene un turno activo (no eliminado) que se cruza
     * con [$horaInicio,$horaFin) ese día, en cualquier negocio? Intervalos
     * que solo se tocan en el borde (ej. uno termina 21:00 y el otro
     * empieza 21:00) NO se consideran superpuestos -- así una misma
     * persona puede cubrir dos turnos seguidos el mismo día (turno propio +
     * reemplazo), como pide el diseño.
     */
    private static function turnoSuperpuesto(
        \PDO $pdo, int $trabajadorId, string $fecha, string $horaInicio, string $horaFin, ?int $excluirId = null
    ): bool {
        $sql = "SELECT id FROM turnos_programados
                WHERE trabajador_id = ? AND fecha = ? AND hora_inicio < ? AND ? < hora_fin AND eliminado_en IS NULL";
        $params = [$trabajadorId, $fecha, $horaFin, $horaInicio];
        if ($excluirId !== null) {
            $sql .= " AND id <> ?";
            $params[] = $excluirId;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return (bool)$st->fetch();
    }

    /**
     * Crea un turno programado suelto: normal/adicional sin reemplazo, o
     * cambio_turno/reemplazo con trabajador_reemplazado_id + motivo (ya
     * validados en el Controlador). Nunca modifica jornadas_contractuales ni
     * patrones_turno -- las tres tablas quedan siempre separadas.
     *
     * @throws RuntimeException si se superpone con otro turno de este mismo
     *         trabajador ese día, aunque sea en otro negocio.
     */
    public static function crearTurnoManual(int $trabajadorId, array $datos, int $creadoPor): int
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id FROM trabajadores WHERE id = ? FOR UPDATE");
            $st->execute([$trabajadorId]);
            if (!$st->fetch()) {
                throw new RuntimeException('El trabajador indicado no existe.');
            }

            if (AsistenciaCierre::periodoCerrado((int)$datos['negocio_id'], $datos['fecha'])) {
                throw new RuntimeException('Ese período ya está cerrado para este negocio -- no se pueden agregar turnos ahí.');
            }

            if (self::turnoSuperpuesto($pdo, $trabajadorId, $datos['fecha'], $datos['hora_inicio'], $datos['hora_fin'])) {
                throw new RuntimeException('Ese horario se superpone con otro turno que este trabajador ya tiene programado ese día (en cualquier negocio).');
            }

            $st = $pdo->prepare(
                "INSERT INTO turnos_programados
                   (trabajador_id, negocio_id, fecha, hora_inicio, hora_fin, tipo, trabajador_reemplazado_id, motivo, creado_por)
                 VALUES (?,?,?,?,?,?,?,?,?)"
            );
            $st->execute([
                $trabajadorId, $datos['negocio_id'], $datos['fecha'], $datos['hora_inicio'], $datos['hora_fin'],
                $datos['tipo'], $datos['trabajador_reemplazado_id'], $datos['motivo'], $creadoPor,
            ]);
            $id = (int)$pdo->lastInsertId();

            if ($propia) $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Materializa los patrones activos de un trabajador en filas concretas de
     * turnos_programados, desde hoy hasta $hasta (inclusive). Es idempotente
     * y preserva cambios manuales:
     *   - Si para (patron_id, fecha) ya existe una fila, se omite tal cual
     *     esté (generarla de nuevo nunca la pisa, así se conserva si alguien
     *     ya la editó a mano).
     *   - Si la fecha/horario candidato se superpone con OTRO turno ya
     *     programado ese día (de cualquier origen o negocio), se omite y se
     *     reporta, en vez de crear un turno inválido.
     * Importante: si un turno ya generado se BORRA a mano, volver a generar
     * para ese mismo rango lo vuelve a crear (no hay una marca de "omitido a
     * propósito") -- se avisa de esto en la pantalla, es una limitación
     * conocida de esta primera versión.
     *
     * Fase 8: aunque esto solo genera hacia ADELANTE desde "hoy" (nunca
     * retroactivo), nada impide que un admin cierre el mes que todavía está
     * en curso -- así que cada fecha candidata SÍ se revisa contra
     * AsistenciaCierre::periodoCerrado() antes de insertar, igual que
     * cualquier otra escritura del módulo (se omite y se cuenta en
     * omitidos_cerrado, nunca se interrumpe el resto del lote por esto).
     *
     * @return array{generados:int,omitidos_duplicado:int,omitidos_superpuesto:int,omitidos_cerrado:int,patrones:int}
     */
    public static function generarTurnos(int $trabajadorId, string $hasta, int $creadoPor): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id FROM trabajadores WHERE id = ? FOR UPDATE");
            $st->execute([$trabajadorId]);
            if (!$st->fetch()) {
                throw new RuntimeException('El trabajador indicado no existe.');
            }

            $st = $pdo->prepare("SELECT * FROM patrones_turno WHERE trabajador_id = ? AND activo = 1");
            $st->execute([$trabajadorId]);
            $patrones = $st->fetchAll();

            $hoy = date('Y-m-d');
            $generados = 0;
            $omitidosDuplicado = 0;
            $omitidosSuperpuesto = 0;
            $omitidosCerrado = 0;

            foreach ($patrones as $patron) {
                $desde = max($hoy, $patron['vigente_desde']);
                $fin = $patron['vigente_hasta'] !== null ? min($hasta, $patron['vigente_hasta']) : $hasta;
                if ($desde > $fin) continue;

                $fecha = new \DateTime($desde);
                $finDt = new \DateTime($fin);
                $diff = ((int)$patron['dia_semana']) - (int)$fecha->format('N');
                if ($diff < 0) $diff += 7;
                $fecha->modify("+$diff days");

                while ($fecha <= $finDt) {
                    $fechaStr = $fecha->format('Y-m-d');
                    $incluye = true;

                    if ($patron['alternancia'] !== 'semanal') {
                        if (!$patron['semana_referencia']) {
                            $incluye = false;
                        } else {
                            $ref = new \DateTime($patron['semana_referencia']);
                            $semanas = (int)floor(($fecha->getTimestamp() - $ref->getTimestamp()) / (7 * 86400));
                            $esPar = (($semanas % 2) + 2) % 2 === 0;
                            $incluye = $patron['alternancia'] === 'par' ? $esPar : !$esPar;
                        }
                    }

                    if ($incluye) {
                        $chk = $pdo->prepare("SELECT id FROM turnos_programados WHERE patron_id = ? AND fecha = ?");
                        $chk->execute([$patron['id'], $fechaStr]);
                        if ($chk->fetch()) {
                            $omitidosDuplicado++;
                        } elseif (AsistenciaCierre::periodoCerrado((int)$patron['negocio_id'], $fechaStr)) {
                            $omitidosCerrado++;
                        } elseif (self::turnoSuperpuesto($pdo, $trabajadorId, $fechaStr, $patron['hora_inicio'], $patron['hora_fin'])) {
                            $omitidosSuperpuesto++;
                        } else {
                            $pdo->prepare(
                                "INSERT INTO turnos_programados
                                   (trabajador_id, negocio_id, fecha, hora_inicio, hora_fin, tipo, patron_id, creado_por)
                                 VALUES (?,?,?,?,?,?,?,?)"
                            )->execute([
                                $trabajadorId, $patron['negocio_id'], $fechaStr, $patron['hora_inicio'], $patron['hora_fin'],
                                $patron['tipo'], $patron['id'], $creadoPor,
                            ]);
                            $generados++;
                        }
                    }

                    $fecha->modify('+7 days');
                }
            }

            if ($propia) $pdo->commit();
            return [
                'generados' => $generados,
                'omitidos_duplicado' => $omitidosDuplicado,
                'omitidos_superpuesto' => $omitidosSuperpuesto,
                'omitidos_cerrado' => $omitidosCerrado,
                'patrones' => count($patrones),
            ];
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    // ===================== Fase 4: jornadas reales (marcaciones) =====================

    /** La jornada real abierta de un trabajador ahora mismo, o null si no tiene ninguna. */
    public static function jornadaAbiertaDe(int $trabajadorId): ?array
    {
        return Database::uno(
            "SELECT j.*, n.nombre AS negocio_nombre
             FROM jornadas_trabajador j JOIN negocios n ON n.id = j.negocio_id
             WHERE j.trabajador_id = ? AND j.estado = 'abierta'",
            [$trabajadorId]
        );
    }

    /**
     * Estado de asistencia de TODAS las cuentas 'vendedor' activas (Home de
     * administrador, "Personal y asistencia"): aparece cada una, tenga o no
     * jornada abierta ahora mismo — con jornada abierta trae negocio_nombre
     * y abierta_en, sin ella vienen NULL (la vista pinta el punto gris).
     * $negocioIds acota a vendedoras asignadas a esos negocios (filtro de
     * "Todos" = null, sin acotar); una vendedora sin ninguna ficha de
     * trabajador (tabla `trabajadores`) también aparece, siempre en gris —
     * nunca tuvo cómo marcar, no es un caso de error. Ordenada con las
     * jornadas activas primero.
     */
    public static function estadoAsistenciaVendedoras(?array $negocioIds): array
    {
        $cond = ''; $params = [];
        if ($negocioIds !== null) {
            if (!$negocioIds) return [];
            $ph = implode(',', array_fill(0, count($negocioIds), '?'));
            $cond = "AND EXISTS (SELECT 1 FROM usuario_negocio un WHERE un.usuario_id = u.id AND un.negocio_id IN ($ph))";
            $params = $negocioIds;
        }
        return Database::todos(
            "SELECT u.id usuario_id, u.nombre, u.color, jt.abierta_en, n.nombre AS negocio_nombre
               FROM usuarios u
               LEFT JOIN trabajadores t ON t.usuario_id = u.id
               LEFT JOIN jornadas_trabajador jt ON jt.trabajador_id = t.id AND jt.estado = 'abierta'
               LEFT JOIN negocios n ON n.id = jt.negocio_id
              WHERE u.rol = 'vendedor' AND u.activo = 1 $cond
              ORDER BY (jt.abierta_en IS NULL) ASC, u.nombre",
            $params
        );
    }

    /** A partir de cuántas horas una jornada abierta se avisa como "probablemente olvidada" (mismo criterio que CAJA_HORAS_AVISO en lib/pos.php). */
    private const JORNADA_HORAS_AVISO = 16;

    /**
     * Texto del aviso si la jornada abierta de un trabajador lleva demasiado
     * tiempo abierta (probablemente se olvidó de marcar la salida), o null si
     * va bien. Integración Caja <-> Asistencia: nunca la cierra sola -- solo
     * la señala, para que el propio trabajador o un administrador la revise.
     */
    public static function avisoJornadaLarga(array $jornada): ?string
    {
        $desde = strtotime((string)($jornada['abierta_en'] ?? ''));
        if (!$desde) {
            return null;
        }
        $horas = max(0.0, (time() - $desde) / 3600);
        if ($horas < self::JORNADA_HORAS_AVISO) {
            return null;
        }
        $dias = floor($horas / 24);
        if ($dias >= 1) {
            return 'Tu jornada lleva ' . $dias . ($dias == 1 ? ' día' : ' días')
                 . ' abierta -- probablemente olvidaste marcar la salida. Puedes finalizarla desde aquí '
                 . 'o pedirle a un administrador que la corrija.';
        }
        return 'Tu jornada lleva ' . floor($horas)
             . ' horas abierta -- revisa si olvidaste marcar la salida.';
    }

    /** Jornadas reales (marcaciones) de un trabajador en un rango de fechas, más recientes primero. */
    public static function jornadasRealesDe(int $trabajadorId, string $desde, string $hasta): array
    {
        return Database::todos(
            "SELECT j.*, n.nombre AS negocio_nombre,
                    ua.nombre AS abierta_por_nombre, uc.nombre AS cerrada_por_nombre
             FROM jornadas_trabajador j
             JOIN negocios n ON n.id = j.negocio_id
             LEFT JOIN usuarios ua ON ua.id = j.abierta_por
             LEFT JOIN usuarios uc ON uc.id = j.cerrada_por
             WHERE j.trabajador_id = ? AND DATE(j.abierta_en) BETWEEN ? AND ?
             ORDER BY j.abierta_en DESC",
            [$trabajadorId, $desde, $hasta]
        );
    }

    /**
     * Marca la entrada AHORA (hora del servidor, nunca la que mande el
     * navegador). Impide jornadas simultáneas del mismo trabajador, sin
     * importar el negocio -- el candado de fila evita la condición de
     * carrera; el UNIQUE generado de la tabla es el respaldo final.
     *
     * @throws RuntimeException si ya tiene una jornada abierta.
     */
    public static function marcarEntrada(int $trabajadorId, int $negocioId, int $abiertaPor, string $origen = 'manual'): int
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id FROM trabajadores WHERE id = ? FOR UPDATE");
            $st->execute([$trabajadorId]);
            if (!$st->fetch()) {
                throw new RuntimeException('El trabajador indicado no existe.');
            }

            $st = $pdo->prepare("SELECT id FROM jornadas_trabajador WHERE trabajador_id = ? AND estado = 'abierta'");
            $st->execute([$trabajadorId]);
            if ($st->fetch()) {
                throw new RuntimeException('Este trabajador ya tiene una jornada abierta -- primero hay que marcar la salida.');
            }

            if (AsistenciaCierre::periodoCerrado($negocioId, date('Y-m-d'))) {
                throw new RuntimeException('El período actual ya está cerrado para este negocio -- no se pueden registrar nuevas marcaciones.');
            }

            $uuid = self::uuid4();
            $pdo->prepare(
                "INSERT INTO jornadas_trabajador (uuid, trabajador_id, negocio_id, abierta_en, estado, origen, abierta_por)
                 VALUES (?,?,?,NOW(),'abierta',?,?)"
            )->execute([$uuid, $trabajadorId, $negocioId, $origen, $abiertaPor]);
            $id = (int)$pdo->lastInsertId();

            if ($propia) $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof \PDOException && $e->getCode() === '23000') {
                throw new RuntimeException('Este trabajador ya tiene una jornada abierta -- primero hay que marcar la salida.');
            }
            throw $e;
        }
    }

    /**
     * Marca la salida AHORA (hora del servidor) de la jornada abierta del
     * trabajador. Las marcaciones ya guardadas nunca se tocan: esto solo
     * completa cerrada_en de la fila que ya existía.
     *
     * @throws RuntimeException si no tiene ninguna jornada abierta.
     */
    public static function marcarSalida(int $trabajadorId, int $cerradaPor): void
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id, negocio_id, abierta_en FROM jornadas_trabajador WHERE trabajador_id = ? AND estado = 'abierta' FOR UPDATE");
            $st->execute([$trabajadorId]);
            $jornada = $st->fetch();
            if (!$jornada) {
                throw new RuntimeException('Este trabajador no tiene ninguna jornada abierta.');
            }

            if (AsistenciaCierre::periodoCerrado((int)$jornada['negocio_id'], substr($jornada['abierta_en'], 0, 10))) {
                throw new RuntimeException('El período en que se abrió esta jornada ya está cerrado -- no se puede marcar la salida (corrígela manualmente si corresponde).');
            }

            $pdo->prepare("UPDATE jornadas_trabajador SET cerrada_en = NOW(), estado = 'cerrada', cerrada_por = ? WHERE id = ?")
                ->execute([$cerradaPor, $jornada['id']]);

            if ($propia) $pdo->commit();
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Registro manual de una jornada real que no se marcó en su momento
     * (Fase 5, planilla). SIEMPRE crea una fila NUEVA -- nunca actualiza ni
     * reemplaza una marcación ya existente: si el intervalo pedido se
     * superpone con cualquier jornada real de ese trabajador ese día (sea
     * manual o de "marcar entrada/salida", abierta o cerrada), se rechaza.
     * El motivo es obligatorio y queda en la auditoría de quien llama a
     * este método (Controller), no acá.
     *
     * @throws RuntimeException si el horario es inválido o se superpone con una marcación ya existente.
     */
    public static function registrarJornadaManual(
        int $trabajadorId, int $negocioId, string $fecha, string $horaEntrada, string $horaSalida, int $creadoPor
    ): int {
        $abiertaEn = "$fecha $horaEntrada:00";
        $cerradaEn = "$fecha $horaSalida:00";

        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id FROM trabajadores WHERE id = ? FOR UPDATE");
            $st->execute([$trabajadorId]);
            if (!$st->fetch()) {
                throw new RuntimeException('El trabajador indicado no existe.');
            }

            if (AsistenciaCierre::periodoCerrado($negocioId, $fecha)) {
                throw new RuntimeException('Ese período ya está cerrado para este negocio -- no se pueden agregar registros manuales ahí.');
            }

            $st = $pdo->prepare(
                "SELECT id FROM jornadas_trabajador
                 WHERE trabajador_id = ? AND DATE(abierta_en) = ?
                   AND (cerrada_en IS NULL OR (abierta_en < ? AND ? < cerrada_en))"
            );
            $st->execute([$trabajadorId, $fecha, $cerradaEn, $abiertaEn]);
            if ($st->fetch()) {
                throw new RuntimeException('Ya existe una marcación de ese trabajador ese día que se superpone con este horario -- no se puede sobrescribir una marcación existente.');
            }

            $uuid = self::uuid4();
            $pdo->prepare(
                "INSERT INTO jornadas_trabajador (uuid, trabajador_id, negocio_id, abierta_en, cerrada_en, estado, origen, abierta_por, cerrada_por)
                 VALUES (?,?,?,?,?,'cerrada','manual',?,?)"
            )->execute([$uuid, $trabajadorId, $negocioId, $abiertaEn, $cerradaEn, $creadoPor, $creadoPor]);
            $id = (int)$pdo->lastInsertId();

            if ($propia) $pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** UUID v4 (duplicado a propósito de lib/pos.php::uuid4() -- es namespaced acá, traer el archivo completo sería excesivo para dos líneas). */
    private static function uuid4(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
