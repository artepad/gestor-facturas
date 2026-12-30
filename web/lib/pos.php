<?php
/**
 * Lógica del módulo Ventas / POS: turnos de caja, arqueo y movimientos de
 * efectivo. Web-nativo (la web es la fuente de verdad).
 *
 * Las funciones reciben los IDs ya acotados a los negocios visibles del usuario
 * desde el llamador (nunca consultan sin ese filtro).
 *
 * Diseño completo del módulo: web/docs/POS_DISENO.md
 */

/**
 * UUID v4. Es la clave de idempotencia de ventas y turnos: el mismo uuid nunca
 * se registra dos veces, aunque el envío se repita (mismo patrón que
 * facturas.uuid_local en api/facturas.php).
 */
function uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);   // versión 4
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);   // variante RFC 4122
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/**
 * Turno abierto de un usuario, o null si no tiene ninguno.
 *
 * Un usuario puede tener UN turno abierto a la vez. Así dos cajas simultáneas
 * son dos personas distintas, cada una con su propio efectivo y su propio
 * arqueo — que es como funciona de verdad en el local.
 */
function sesion_abierta_de(PDO $pdo, int $usuarioId): ?array
{
    $st = $pdo->prepare(
        "SELECT s.*, n.nombre AS negocio_nombre
           FROM caja_sesiones s
           JOIN negocios n ON n.id = s.negocio_id
          WHERE s.estado = 'abierta' AND s.usuario_apertura = ?
          ORDER BY s.abierto_en DESC LIMIT 1"
    );
    $st->execute([$usuarioId]);
    return $st->fetch() ?: null;
}

/**
 * Horas que lleva abierto un turno.
 *
 * Un turno representa una jornada: se abre en la mañana y se cierra al
 * terminar. Si lleva mucho más que eso, casi siempre es que se olvidaron de
 * cerrarlo — y una caja sin cerrar arrastra las ventas del día siguiente al
 * arqueo anterior, que es como se pierde la trazabilidad del efectivo.
 */
function horas_abierta(array $sesion): float
{
    $desde = strtotime((string)($sesion['abierto_en'] ?? ''));
    if (!$desde) {
        return 0.0;
    }
    return max(0.0, (time() - $desde) / 3600);
}

/** A partir de cuántas horas se avisa que la caja lleva demasiado abierta. */
const CAJA_HORAS_AVISO = 16;

/**
 * Texto del aviso si el turno lleva demasiado abierto, o null si va bien.
 * 16 horas porque la jornada más larga de un almacén no llega a eso: pasado
 * ese punto el turno ya cruzó al día siguiente.
 */
function aviso_caja_larga(array $sesion): ?string
{
    $horas = horas_abierta($sesion);
    if ($horas < CAJA_HORAS_AVISO) {
        return null;
    }
    $dias = floor($horas / 24);
    if ($dias >= 1) {
        return 'Esta caja lleva ' . $dias . ($dias == 1 ? ' día' : ' días')
             . ' abierta. Conviene cerrarla para cuadrar el efectivo.';
    }
    return 'Esta caja lleva ' . floor($horas)
         . ' horas abierta. Conviene cerrarla para cuadrar el efectivo.';
}

/** Turnos abiertos de los negocios dados (vista de administración). */
function sesiones_abiertas(PDO $pdo, array $idsNegocios): array
{
    if (!$idsNegocios) return [];
    $ph = implode(',', array_fill(0, count($idsNegocios), '?'));
    $st = $pdo->prepare(
        "SELECT s.*, n.nombre AS negocio_nombre, u.nombre AS cajero
           FROM caja_sesiones s
           JOIN negocios n ON n.id = s.negocio_id
           LEFT JOIN usuarios u ON u.id = s.usuario_apertura
          WHERE s.estado = 'abierta' AND s.negocio_id IN ($ph)
          ORDER BY s.abierto_en DESC"
    );
    $st->execute($idsNegocios);
    return $st->fetchAll();
}

/** Una sesión de caja por id, con negocio y cajero (null si no existe). */
function sesion_por_id(PDO $pdo, int $sesionId): ?array
{
    $st = $pdo->prepare(
        "SELECT s.*, n.nombre AS negocio_nombre, u.nombre AS cajero
           FROM caja_sesiones s
           JOIN negocios n ON n.id = s.negocio_id
           LEFT JOIN usuarios u ON u.id = s.usuario_apertura
          WHERE s.id = ?"
    );
    $st->execute([$sesionId]);
    return $st->fetch() ?: null;
}

/**
 * true si el corte fue generado por un turno que ESE usuario abrió. Es la
 * base para que una vendedora pueda ver (corte.php) el corte de su propio
 * turno sin tener el permiso 'ingresos' (que es solo de admin) — antes
 * "Ver corte" la mandaba siempre a home.php, aunque el turno fuera suyo.
 */
function corte_es_propio(PDO $pdo, int $corteId, int $usuarioId): bool
{
    $st = $pdo->prepare(
        "SELECT 1 FROM caja_sesiones WHERE corte_id = ? AND usuario_apertura = ? LIMIT 1"
    );
    $st->execute([$corteId, $usuarioId]);
    return (bool)$st->fetchColumn();
}

/**
 * Abre un turno de caja y devuelve su id.
 *
 * La BD impide (uq_caja_sesion_abierta, columna generada caja_abierta_clave
 * en caja_sesiones — ver migrar.php) que dos sesiones con el mismo negocio +
 * nombre de caja queden ambas en estado 'abierta' a la vez. Esto es la
 * traba real contra la carrera de dos clics simultáneos: el aviso que ve la
 * vendedora en caja.php es solo informativo y se calcula ANTES del clic, así
 * que por sí solo no alcanza para evitar que dos personas abran "Principal"
 * en el mismo instante.
 */
function abrir_caja(PDO $pdo, array $usuario, int $negocioId, string $caja, float $fondo,
                    string $tipo = 'fisica'): int
{
    // Express nunca maneja efectivo: el fondo inicial no tiene sentido ahí.
    // Se fuerza acá (no solo en el formulario) para que no se pueda abrir
    // una Express con plata adentro aunque alguien manipule el POST.
    if ($tipo === 'express') {
        $fondo = 0.0;
    }
    $st = $pdo->prepare(
        "INSERT INTO caja_sesiones (uuid, negocio_id, caja, tipo, usuario_apertura, fondo_inicial, abierto_en)
         VALUES (?,?,?,?,?,?,NOW())"
    );
    try {
        $st->execute([uuid4(), $negocioId, ($caja !== '' ? $caja : null), $tipo,
                      $usuario['id'] ?? null, $fondo]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uq_caja_sesion_abierta')) {
            throw new RuntimeException(
                'Justo ahora se abrió otra caja "' . ($caja !== '' ? $caja : 'sin nombre')
                . '" en este negocio (otra vendedora fue más rápida). Elige otro nombre o espera a que esa caja se cierre.'
            );
        }
        throw $e;
    }
    return (int)$pdo->lastInsertId();
}

/**
 * Registra una entrada o salida de efectivo del turno.
 *
 * `$uuid` (opcional) es la clave de idempotencia: un reintento/doble clic/
 * solicitud simultánea con el mismo `uuid` nunca crea una segunda fila (lo
 * garantiza el `UNIQUE` de `caja_movimientos.uuid`, no este código). Las
 * llamadas que no pasan `uuid` (las dos que ya existían: `CajaController`/
 * `PosApiController`, acción F7/F8) se comportan exactamente igual que
 * antes — nadie fue tocado para esta integración.
 *
 * `$gastoDatos` (opcional, solo tiene efecto junto a `$uuid`) es
 * `['categoria_id' => int]`: crea además un gasto vinculado (Integración
 * Salidas de Caja <-> Gastos, Fase 1, 2026-12-11). Fecha/monto/motivo/
 * usuario/negocio del gasto NUNCA se reciben por parámetro aparte: son
 * siempre los mismos de este movimiento y de esta `caja_sesion` — así
 * nadie puede hacerle decir a esta función que el gasto es de otro negocio
 * o de otro usuario.
 *
 * Devuelve ['movimiento_id', 'gasto_id' (o null), 'reintento' (bool)].
 *
 * Toma el mismo candado de fila (`FOR UPDATE` sobre `caja_sesiones`) que ya
 * usa `cerrar_caja()`, así un cierre y un movimiento sobre la misma caja
 * nunca se entrelazan: quedan serializados por InnoDB.
 */
function registrar_movimiento_caja(PDO $pdo, array $usuario, int $sesionId,
                                   string $tipo, float $monto, string $motivo,
                                   ?string $uuid = null, ?array $gastoDatos = null): array
{
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT estado, negocio_id FROM caja_sesiones WHERE id = ? FOR UPDATE");
        $st->execute([$sesionId]);
        $sesion = $st->fetch();
        if (!$sesion) {
            throw new RuntimeException('La caja indicada no existe.');
        }
        if ($sesion['estado'] !== 'abierta') {
            throw new RuntimeException('Esta caja ya está cerrada.');
        }

        $motivoGuardado = ($motivo !== '' ? $motivo : null);
        $gastoId  = null;
        $fueNuevo = true;

        if ($uuid !== null) {
            try {
                $st = $pdo->prepare(
                    "INSERT INTO caja_movimientos (caja_sesion_id, tipo, monto, motivo, usuario_id, uuid)
                     VALUES (?,?,?,?,?,?)"
                );
                $st->execute([$sesionId, $tipo, $monto, $motivoGuardado, $usuario['id'] ?? null, $uuid]);
                $movimientoId = (int)$pdo->lastInsertId();
            } catch (\PDOException $e) {
                // Solo se trata como "ya existía" si el error es EXACTAMENTE
                // el UNIQUE del uuid — cualquier otro error de integridad
                // (ej. la FK de caja_sesion_id) sigue su camino normal.
                $esDuplicadoUuid = $e->getCode() === '23000'
                    && strpos((string)($e->errorInfo[2] ?? ''), 'uq_cajamov_uuid') !== false;
                if (!$esDuplicadoUuid) {
                    throw $e;
                }

                $st = $pdo->prepare("SELECT * FROM caja_movimientos WHERE uuid = ?");
                $st->execute([$uuid]);
                $existente = $st->fetch();
                if (!$existente) {
                    throw new RuntimeException('No se pudo verificar la operación con este identificador.');
                }
                // Nunca se devuelven datos de una operación ajena: debe ser
                // la misma caja, no estar anulada, y traer los mismos datos.
                if ((int)$existente['caja_sesion_id'] !== $sesionId) {
                    throw new RuntimeException('Este identificador de operación ya se usó en otra caja.');
                }
                if ($existente['anulado_en'] !== null) {
                    throw new RuntimeException('Esta operación ya fue anulada y no puede repetirse.');
                }
                if ($existente['tipo'] !== $tipo
                    || abs((float)$existente['monto'] - $monto) > 0.004
                    || (string)($existente['motivo'] ?? '') !== (string)($motivoGuardado ?? '')) {
                    throw new RuntimeException('Este identificador de operación ya se usó con datos distintos.');
                }
                $movimientoId = (int)$existente['id'];
                $fueNuevo = false;

                $st = $pdo->prepare('SELECT * FROM gastos WHERE caja_movimiento_id = ?');
                $st->execute([$movimientoId]);
                $gastoExistente = $st->fetch();
                if ($gastoDatos !== null) {
                    if (!$gastoExistente
                        || (int)$gastoExistente['categoria_id'] !== (int)$gastoDatos['categoria_id']) {
                        throw new RuntimeException('Este identificador de operación ya se usó con datos distintos.');
                    }
                    $gastoId = (int)$gastoExistente['id'];
                } elseif ($gastoExistente) {
                    throw new RuntimeException('Este identificador de operación ya se usó con datos distintos.');
                }
            }
        } else {
            // Camino sin uuid: idéntico al de siempre, sin ninguna de las
            // validaciones de arriba (nadie nuevo las necesita todavía).
            $st = $pdo->prepare(
                "INSERT INTO caja_movimientos (caja_sesion_id, tipo, monto, motivo, usuario_id)
                 VALUES (?,?,?,?,?)"
            );
            $st->execute([$sesionId, $tipo, $monto, $motivoGuardado, $usuario['id'] ?? null]);
            $movimientoId = (int)$pdo->lastInsertId();
        }

        // No dejar sacar más efectivo del que realmente hay en la caja
        // (2026-12-24): se valida DESPUÉS de insertar (con el candado FOR
        // UPDATE de arriba, dos salidas simultáneas quedan serializadas, así
        // que esto nunca se evalúa con datos ya desactualizados) y se
        // deshace todo (rollback) si no alcanza. Solo para una salida
        // realmente nueva -- un reintento con el mismo uuid (idempotencia)
        // no se vuelve a validar: ya pasó la primera vez.
        if ($fueNuevo && $tipo === 'salida') {
            $resumen = resumen_caja($pdo, $sesionId);
            if ($resumen['efectivo_esperado'] < -0.004) {
                $disponibleAntes = $resumen['efectivo_esperado'] + $monto;
                throw new RuntimeException(
                    'No hay suficiente efectivo en caja para esta salida (disponible: '
                    . \clp(max($disponibleAntes, 0)) . ').'
                );
            }
        }

        if ($fueNuevo && $gastoDatos !== null) {
            $categoriaId = (int)$gastoDatos['categoria_id'];
            $st = $pdo->prepare('SELECT activo FROM categorias_gasto WHERE id = ?');
            $st->execute([$categoriaId]);
            $activa = $st->fetchColumn();
            if ($activa === false || (int)$activa !== 1) {
                throw new RuntimeException('La categoría de gasto indicada no existe o está desactivada.');
            }
            $st = $pdo->prepare(
                "INSERT INTO gastos (negocio_id, categoria_id, fecha, monto, descripcion, creado_por, caja_movimiento_id)
                 VALUES (?,?,?,?,?,?,?)"
            );
            $st->execute([
                (int)$sesion['negocio_id'], $categoriaId, date('Y-m-d'), $monto,
                $motivoGuardado, $usuario['id'] ?? null, $movimientoId,
            ]);
            $gastoId = (int)$pdo->lastInsertId();
        }

        // Auditoría centralizada: una sola llamada, dentro de esta misma
        // transacción, y solo para el camino nuevo con uuid — nunca en un
        // reintento, y nunca para el camino sin uuid (lo siguen auditando
        // sus dos llamadores de siempre, sin cambios).
        if ($fueNuevo && $uuid !== null) {
            require_once __DIR__ . '/auditoria.php';
            if ($gastoId !== null) {
                \registrar_auditoria($pdo, $usuario, 'gastos', 'crear_gasto_desde_caja', null,
                    ucfirst($tipo) . ' de efectivo por ' . \clp($monto) . ' registrada como gasto del negocio'
                        . ($motivoGuardado !== null ? " ($motivoGuardado)" : ''),
                    null, 'gasto', $gastoId, (int)$sesion['negocio_id']);
            } else {
                \registrar_auditoria($pdo, $usuario, 'ventas', 'movimiento_caja', null,
                    ucfirst($tipo) . ' de efectivo por ' . \clp($monto)
                        . ($motivoGuardado !== null ? " ($motivoGuardado)" : ''),
                    null, 'caja_sesion', $sesionId, (int)$sesion['negocio_id']);
            }
        }

        if ($propia) $pdo->commit();
        return ['movimiento_id' => $movimientoId, 'gasto_id' => $gastoId, 'reintento' => !$fueNuevo];
    } catch (\Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Datos de la caja/turno vinculado a un gasto (Integración Salidas de Caja
 * <-> Gastos, Fase 3, 2026-12-11) — null si el gasto es manual (no tiene
 * `caja_movimiento_id`). Se usa tanto para mostrar el bloque de solo lectura
 * en el detalle del gasto como para decidir si su monto/eliminación se
 * puede tocar (`estado === 'abierta'`).
 */
function caja_de_gasto(PDO $pdo, int $gastoId): ?array
{
    $st = $pdo->prepare(
        "SELECT cm.id AS movimiento_id, cm.caja_sesion_id, cm.anulado_en,
                cs.estado, cs.caja, cs.abierto_en, cs.cerrado_en, cs.corte_id,
                n.nombre AS negocio_nombre, u.nombre AS cajero
           FROM gastos g
           JOIN caja_movimientos cm ON cm.id = g.caja_movimiento_id
           JOIN caja_sesiones cs ON cs.id = cm.caja_sesion_id
           JOIN negocios n ON n.id = cs.negocio_id
           LEFT JOIN usuarios u ON u.id = cs.usuario_apertura
          WHERE g.id = ?"
    );
    $st->execute([$gastoId]);
    return $st->fetch() ?: null;
}

/**
 * Sincroniza el monto de un gasto vinculado a una caja todavía abierta,
 * actualizando a la vez `caja_movimientos.monto` — así el arqueo en vivo y
 * el gasto nunca quedan desalineados. Toma el mismo candado `FOR UPDATE`
 * sobre `caja_sesiones` que `registrar_movimiento_caja()`/`cerrar_caja()`,
 * así no se cruza con un cierre en curso. Rechaza si la caja ya cerró (su
 * corte ya quedó congelado — Fase 1) o si el gasto no está vinculado a
 * ninguna caja. Quien llama ya validó que el usuario es administrador
 * (`GastosController::formulario()`, acción `sincronizar_monto_caja`).
 */
function actualizar_monto_movimiento_caja(PDO $pdo, array $usuario, int $gastoId, float $nuevoMonto): void
{
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT caja_movimiento_id, negocio_id FROM gastos WHERE id = ?");
        $st->execute([$gastoId]);
        $base = $st->fetch();
        if (!$base) {
            throw new RuntimeException('El gasto indicado no existe.');
        }
        $movimientoId = $base['caja_movimiento_id'] !== null ? (int)$base['caja_movimiento_id'] : null;
        if ($movimientoId === null) {
            throw new RuntimeException('Este gasto no está vinculado a ninguna caja.');
        }

        $st = $pdo->prepare("SELECT caja_sesion_id FROM caja_movimientos WHERE id = ?");
        $st->execute([$movimientoId]);
        $sesionId = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT estado FROM caja_sesiones WHERE id = ? FOR UPDATE");
        $st->execute([$sesionId]);
        if ($st->fetchColumn() !== 'abierta') {
            throw new RuntimeException(
                'Esta caja ya está cerrada: no se puede modificar el monto de un gasto vinculado a ella.'
            );
        }

        $st = $pdo->prepare("SELECT monto FROM gastos WHERE id = ? FOR UPDATE");
        $st->execute([$gastoId]);
        $montoAnterior = (float)$st->fetchColumn();

        $pdo->prepare("UPDATE gastos SET monto = ? WHERE id = ?")->execute([$nuevoMonto, $gastoId]);
        $pdo->prepare("UPDATE caja_movimientos SET monto = ? WHERE id = ?")->execute([$nuevoMonto, $movimientoId]);

        require_once __DIR__ . '/auditoria.php';
        \registrar_auditoria($pdo, $usuario, 'gastos', 'sincronizar_monto_gasto_caja', null,
            'Modificó el monto de un gasto vinculado a caja (' . \clp($montoAnterior) . ' → ' . \clp($nuevoMonto) . ')',
            \cambios_json(['monto' => $montoAnterior], ['monto' => $nuevoMonto], ['monto']),
            'gasto', $gastoId, (int)$base['negocio_id']);

        if ($propia) $pdo->commit();
    } catch (\Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Anula un gasto vinculado a una caja todavía abierta: borra la fila de
 * `gastos` (no tiene `uuid` propio, no hay riesgo de reintento) y marca —
 * nunca borra — el `caja_movimiento` enlazado con `anulado_en = NOW()`
 * (punto 13 del plan): así el efectivo que había restado del arqueo se
 * revierte (`resumen_caja()`/`movimientos_caja()` ya excluyen
 * `anulado_en IS NOT NULL`) y, si esa operación tenía `uuid`, un reintento
 * tardío de su creación original queda bloqueado para siempre. Mismo
 * candado y misma regla de caja cerrada que `actualizar_monto_movimiento_caja()`.
 */
function anular_gasto_caja(PDO $pdo, array $usuario, int $gastoId): void
{
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT caja_movimiento_id, negocio_id FROM gastos WHERE id = ?");
        $st->execute([$gastoId]);
        $base = $st->fetch();
        if (!$base) {
            throw new RuntimeException('El gasto indicado no existe.');
        }
        $movimientoId = $base['caja_movimiento_id'] !== null ? (int)$base['caja_movimiento_id'] : null;
        if ($movimientoId === null) {
            throw new RuntimeException('Este gasto no está vinculado a ninguna caja.');
        }

        $st = $pdo->prepare("SELECT caja_sesion_id FROM caja_movimientos WHERE id = ?");
        $st->execute([$movimientoId]);
        $sesionId = (int)$st->fetchColumn();

        $st = $pdo->prepare("SELECT estado FROM caja_sesiones WHERE id = ? FOR UPDATE");
        $st->execute([$sesionId]);
        if ($st->fetchColumn() !== 'abierta') {
            throw new RuntimeException(
                'Esta caja ya está cerrada: no se puede eliminar un gasto vinculado a ella.'
            );
        }

        $st = $pdo->prepare("SELECT monto, fecha FROM gastos WHERE id = ? FOR UPDATE");
        $st->execute([$gastoId]);
        $gasto = $st->fetch();

        $pdo->prepare("DELETE FROM gastos WHERE id = ?")->execute([$gastoId]);
        $pdo->prepare("UPDATE caja_movimientos SET anulado_en = NOW() WHERE id = ?")->execute([$movimientoId]);

        require_once __DIR__ . '/auditoria.php';
        \registrar_auditoria($pdo, $usuario, 'gastos', 'anular_gasto_caja', null,
            'Anuló un gasto de ' . \clp((float)$gasto['monto']) . ' vinculado a caja, del ' . \fecha_dmy($gasto['fecha']),
            null, 'gasto', $gastoId, (int)$base['negocio_id']);

        if ($propia) $pdo->commit();
    } catch (\Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Movimientos de efectivo del turno (no anulados), del más nuevo al más viejo. */
function movimientos_caja(PDO $pdo, int $sesionId): array
{
    $st = $pdo->prepare(
        "SELECT m.*, u.nombre AS usuario
           FROM caja_movimientos m
           LEFT JOIN usuarios u ON u.id = m.usuario_id
          WHERE m.caja_sesion_id = ? AND m.anulado_en IS NULL
          ORDER BY m.id DESC"
    );
    $st->execute([$sesionId]);
    return $st->fetchAll();
}

/** Cuántos tickets quedaron en espera en el turno (bloquean el cierre). */
function tickets_en_espera(PDO $pdo, int $sesionId): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM ventas_espera WHERE caja_sesion_id = ?");
    $st->execute([$sesionId]);
    return (int)$st->fetchColumn();
}

/** El IVA incluido en los precios de venta. */
const FACTOR_IVA = 1.19;

/**
 * Ganancia bruta de un turno: venta SIN IVA menos costo neto. Único lugar donde se
 * calcula; se hace por línea, con el costo que quedó guardado al vender.
 *
 * - Manda la condición con que se cobró (venta_pagos.condicion_tributaria): en lo
 *   exento no se descuenta IVA. Con pago mixto se reparte según cada monto. Sin
 *   condición registrada (transferencia, fiado), decide el producto (afecto_iva).
 * - Una línea sin costo (NULL o 0) queda fuera: no es ganancia, es un dato que falta.
 *
 * 'ganancia' es null si nada tenía costo. 'ganancia_parcial' avisa que quedaron
 * líneas fuera, y 'ventas_sin_costo' cuánto se vendió en ellas (con IVA).
 */
function ganancia_de_turno(PDO $pdo, int $sesionId): array
{
    $iva = FACTOR_IVA;
    $st = $pdo->prepare(
        "SELECT SUM(CASE WHEN i.costo_unitario > 0
                         THEN i.total * (COALESCE(c.exenta, 0) + COALESCE(c.afecta, 0) / $iva
                                + (1 - COALESCE(c.exenta, 0) - COALESCE(c.afecta, 0)) / IF(i.afecto_iva = 1, $iva, 1))
                              - i.costo_unitario * i.cantidad END) ganancia,
                COALESCE(SUM(COALESCE(i.costo_unitario, 0) <= 0), 0) sin_costo,
                COALESCE(SUM(IF(COALESCE(i.costo_unitario, 0) <= 0, i.total, 0)), 0) ventas_sin_costo
           FROM ventas v
           JOIN venta_items i ON i.venta_id = v.id AND i.devuelto_en IS NULL
           LEFT JOIN (SELECT p.venta_id,
                             SUM(IF(p.condicion_tributaria = 'exenta', p.monto, 0)) / NULLIF(SUM(p.monto), 0) exenta,
                             SUM(IF(p.condicion_tributaria = 'afecta', p.monto, 0)) / NULLIF(SUM(p.monto), 0) afecta
                        FROM venta_pagos p
                        JOIN ventas v2 ON v2.id = p.venta_id
                       WHERE v2.caja_sesion_id = ?
                       GROUP BY p.venta_id) c ON c.venta_id = v.id
          WHERE v.caja_sesion_id = ? AND v.estado = 'completada'"
    );
    $st->execute([$sesionId, $sesionId]);
    $f = $st->fetch();
    $hay = $f['ganancia'] !== null;
    return ['ganancia'         => $hay ? round((float)$f['ganancia'], 2) : null,
            'ganancia_parcial' => $hay && (int)$f['sin_costo'] > 0,
            'ventas_sin_costo' => (float)$f['ventas_sin_costo']];
}

/**
 * Resumen del turno para el arqueo.
 *
 * efectivo_esperado = fondo + ventas en efectivo + recaudaciones en efectivo
 *                     + entradas − salidas
 *
 * recaudado_efectivo queda siempre en 0: el negocio ya no recauda cuentas de
 * terceros (Klap y similares, retirado 2026-11-14 — ver web/CLAUDE.md, módulo
 * Servicios). Se deja el campo en la fórmula y en `cortes.recaudado_efectivo`
 * para no tocar el cálculo del arqueo ni perder el valor de los cortes viejos
 * que sí lo tuvieron.
 */
function resumen_caja(PDO $pdo, int $sesionId): array
{
    $r = [
        'fondo_inicial'    => 0.0,
        'ventas_total'     => 0.0,
        'numero_ventas'    => 0,
        'ventas_efectivo'  => 0.0,
        'ventas_tarjeta'   => 0.0,
        'ventas_transferencia' => 0.0,
        'ventas_credito'   => 0.0,
        'recaudado_efectivo' => 0.0,
        'recaudado_total'  => 0.0,
        'entradas'         => 0.0,
        'salidas'          => 0.0,
    ];

    $st = $pdo->prepare("SELECT fondo_inicial FROM caja_sesiones WHERE id = ?");
    $st->execute([$sesionId]);
    $r['fondo_inicial'] = (float)$st->fetchColumn();

    // Ventas del turno (solo las no anuladas).
    $st = $pdo->prepare(
        "SELECT COUNT(*) n, COALESCE(SUM(total),0) t, COALESCE(SUM(costo_total),0) c
           FROM ventas WHERE caja_sesion_id = ? AND estado = 'completada'"
    );
    $st->execute([$sesionId]);
    $v = $st->fetch();
    $r['numero_ventas'] = (int)$v['n'];
    $r['ventas_total']  = (float)$v['t'];
    $r['costo_total']   = (float)$v['c'];
    $r += ganancia_de_turno($pdo, $sesionId);

    // Desglose por medio de pago (una venta puede tener varios: pago mixto).
    $st = $pdo->prepare(
        "SELECT p.medio, COALESCE(SUM(p.monto),0) m
           FROM venta_pagos p
           JOIN ventas v ON v.id = p.venta_id
          WHERE v.caja_sesion_id = ? AND v.estado = 'completada'
          GROUP BY p.medio"
    );
    $st->execute([$sesionId]);
    $mapa = ['efectivo' => 'ventas_efectivo', 'tarjeta' => 'ventas_tarjeta',
             'transferencia' => 'ventas_transferencia', 'credito' => 'ventas_credito'];
    foreach ($st->fetchAll() as $f) {
        if (isset($mapa[$f['medio']])) $r[$mapa[$f['medio']]] = (float)$f['m'];
    }

    // Entradas y salidas de efectivo (nunca las anuladas).
    $st = $pdo->prepare(
        "SELECT tipo, COALESCE(SUM(monto),0) m FROM caja_movimientos
          WHERE caja_sesion_id = ? AND anulado_en IS NULL GROUP BY tipo"
    );
    $st->execute([$sesionId]);
    foreach ($st->fetchAll() as $f) {
        if ($f['tipo'] === 'entrada') $r['entradas'] = (float)$f['m'];
        if ($f['tipo'] === 'salida')  $r['salidas']  = (float)$f['m'];
    }

    $r['efectivo_esperado'] = $r['fondo_inicial'] + $r['ventas_efectivo']
                            + $r['recaudado_efectivo'] + $r['entradas'] - $r['salidas'];
    return $r;
}

/**
 * Ventas por categoría del turno, para el corte ("departamento" es el
 * nombre de columna/tabla heredado, ver web/CLAUDE.md "Ventas por
 * categoría" -- es el mismo dato que la Categoría del producto). Las
 * líneas sin categoría (producto común, monto libre) se agrupan en "Sin
 * categoría". Excluye artículos devueltos individualmente (devuelto_en):
 * la suma de esta tabla debe coincidir con las ventas netas del turno,
 * igual que "Ventas por proveedor" de abajo.
 */
function departamentos_del_turno(PDO $pdo, int $sesionId): array
{
    $st = $pdo->prepare(
        "SELECT COALESCE(NULLIF(i.departamento,''), 'Sin categoría') AS departamento,
                COALESCE(SUM(i.total),0) AS monto
           FROM venta_items i
           JOIN ventas v ON v.id = i.venta_id
          WHERE v.caja_sesion_id = ? AND v.estado = 'completada' AND i.devuelto_en IS NULL
          GROUP BY departamento
          ORDER BY monto DESC"
    );
    $st->execute([$sesionId]);
    return $st->fetchAll();
}

/**
 * Ventas por proveedor del turno, para el corte: usa el proveedor
 * "congelado" en cada línea al momento de la venta (venta_items.proveedor
 * -- el proveedor principal del producto en ese instante, ver
 * Compra::fijarProveedorPrincipal()), nunca una consulta en vivo a
 * producto_proveedor -- así, si después se cambia el proveedor de un
 * producto, esta tabla de un turno ya cerrado no se altera. Mismos
 * filtros que departamentos_del_turno() (completada + sin devolver), para
 * que ambas sumen exactamente el total neto del turno.
 */
function proveedores_del_turno(PDO $pdo, int $sesionId): array
{
    $st = $pdo->prepare(
        "SELECT COALESCE(NULLIF(i.proveedor,''), 'Sin proveedor') AS proveedor,
                COALESCE(SUM(i.cantidad),0) AS cantidad,
                COALESCE(SUM(i.total),0) AS monto
           FROM venta_items i
           JOIN ventas v ON v.id = i.venta_id
          WHERE v.caja_sesion_id = ? AND v.estado = 'completada' AND i.devuelto_en IS NULL
          GROUP BY proveedor
          ORDER BY monto DESC"
    );
    $st->execute([$sesionId]);
    return $st->fetchAll();
}

/**
 * Inserta o actualiza un corte (idempotente por negocio+cierre+cajero).
 * Crea el cajero si es la primera vez que aparece. Reemplaza completos los
 * movimientos y departamentos (mismo patrón que el detalle de facturas).
 * Devuelve el id del corte.
 *
 * Venía de lib/eleventa.php (hasta 2026-11-14 también lo usaban los correos
 * de "Corte del turno" de Eleventa, ya retirado de la web — ver
 * web/CLAUDE.md, módulo Ingresos). Se movió acá porque ahora es el único
 * llamador: el POS propio, al cerrar caja.
 */
function registrar_corte(PDO $pdo, int $negocioId, ?int $correoId, array $d): int
{
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        // Cajero (auto-aprendido por negocio)
        $st = $pdo->prepare("SELECT id FROM cajeros WHERE negocio_id = ? AND nombre = ?");
        $st->execute([$negocioId, $d['cajero']]);
        $cajeroId = $st->fetchColumn();
        if (!$cajeroId) {
            $pdo->prepare("INSERT INTO cajeros (negocio_id, nombre) VALUES (?, ?)")
                ->execute([$negocioId, $d['cajero']]);
            $cajeroId = (int)$pdo->lastInsertId();
        }

        $campos = [
            'negocio_id' => $negocioId, 'correo_id' => $correoId, 'cajero_id' => $cajeroId,
            'caja' => $d['caja'], 'abierto_en' => $d['abierto_en'], 'cerrado_en' => $d['cerrado_en'],
            'ventas_totales' => $d['ventas_totales'], 'ganancia' => $d['ganancia'],
            'numero_ventas' => $d['numero_ventas'], 'fondo_caja' => $d['fondo_caja'],
            'ventas_efectivo' => $d['ventas_efectivo'], 'abonos_efectivo' => $d['abonos_efectivo'],
            'entradas_caja' => $d['entradas_caja'], 'salidas_caja' => $d['salidas_caja'],
            'efectivo_esperado' => $d['efectivo_esperado'], 'ventas_tarjeta' => $d['ventas_tarjeta'],
            'ventas_credito' => $d['ventas_credito'], 'ventas_vales' => $d['ventas_vales'],
            'ventas_transferencia' => $d['ventas_transferencia'],
            'recaudado_efectivo' => $d['recaudado_efectivo'] ?? null,
            'diferencia' => $d['diferencia'] ?? null,
        ];

        $st = $pdo->prepare("SELECT id FROM cortes WHERE negocio_id = ? AND cerrado_en = ? AND cajero_id = ?");
        $st->execute([$negocioId, $d['cerrado_en'], $cajeroId]);
        $corteId = $st->fetchColumn();

        if ($corteId) {
            $sets = implode(', ', array_map(fn($c) => "$c = :$c", array_keys($campos)));
            $campos['id'] = $corteId;
            $pdo->prepare("UPDATE cortes SET $sets WHERE id = :id")->execute($campos);
        } else {
            $cols = implode(', ', array_keys($campos));
            $ph   = implode(', ', array_map(fn($c) => ":$c", array_keys($campos)));
            $pdo->prepare("INSERT INTO cortes ($cols) VALUES ($ph)")->execute($campos);
            $corteId = (int)$pdo->lastInsertId();
        }

        $pdo->prepare("DELETE FROM corte_movimientos WHERE corte_id = ?")->execute([$corteId]);
        $ins = $pdo->prepare(
            "INSERT INTO corte_movimientos (corte_id, tipo, hora, descripcion, monto) VALUES (?, ?, ?, ?, ?)"
        );
        foreach ($d['movimientos'] as $mv) {
            $ins->execute([$corteId, $mv['tipo'], $mv['hora'], $mv['descripcion'], $mv['monto']]);
        }

        $pdo->prepare("DELETE FROM corte_departamentos WHERE corte_id = ?")->execute([$corteId]);
        $ins = $pdo->prepare(
            "INSERT INTO corte_departamentos (corte_id, departamento, monto) VALUES (?, ?, ?)"
        );
        foreach ($d['departamentos'] as $dp) {
            $ins->execute([$corteId, $dp['departamento'], $dp['monto']]);
        }

        $pdo->prepare("DELETE FROM corte_proveedores WHERE corte_id = ?")->execute([$corteId]);
        $ins = $pdo->prepare(
            "INSERT INTO corte_proveedores (corte_id, proveedor, cantidad, monto) VALUES (?, ?, ?, ?)"
        );
        foreach (($d['proveedores'] ?? []) as $pv) {
            $ins->execute([$corteId, $pv['proveedor'], $pv['cantidad'], $pv['monto']]);
        }

        if ($propia) $pdo->commit();
        return (int)$corteId;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Genera el `corte` del turno con registrar_corte() de arriba.
 *
 * Es idempotente por (negocio, cerrado_en, cajero).
 * Devuelve el id del corte.
 *
 * $usuario es quien EJECUTA el cierre (normalmente el mismo que abrió el
 * turno, pero puede ser un admin cerrando una caja ajena — ver
 * CajaController::cerrarAjena()). El "cajero" del corte SIEMPRE debe ser
 * quien realmente atendió el turno (usuario_apertura), no quien lo cierra:
 * si no fuera así, un cierre a distancia dejaría el corte de Ingresos a
 * nombre del admin en vez de la vendedora que de verdad vendió ese día.
 */
function generar_corte_de_sesion(PDO $pdo, array $usuario, array $sesion,
                                 array $r, float $contado, float $diferencia): int
{
    $negocioId = (int)$sesion['negocio_id'];
    $usuarioAperturaId = $sesion['usuario_apertura'] ?? null;
    $cajero = null;
    if ($usuarioAperturaId) {
        $st = $pdo->prepare("SELECT nombre FROM usuarios WHERE id = ?");
        $st->execute([$usuarioAperturaId]);
        $cajero = $st->fetchColumn() ?: null;
    }
    $cajero = $cajero ?: (trim((string)($usuario['nombre'] ?? '')) ?: 'Cajero');

    $movs = [];
    foreach (movimientos_caja($pdo, (int)$sesion['id']) as $m) {
        $movs[] = [
            'tipo'        => $m['tipo'],
            'hora'        => substr((string)$m['creado_en'], 11, 5),
            'descripcion' => $m['motivo'],
            'monto'       => (float)$m['monto'],
        ];
    }

    $corteId = registrar_corte($pdo, $negocioId, null, [
        'cajero'        => $cajero,
        'caja'          => $sesion['caja'],
        'abierto_en'    => $sesion['abierto_en'],
        'cerrado_en'    => date('Y-m-d H:i:s'),
        // Ventas del negocio (recaudado_efectivo siempre queda en 0 — ver
        // resumen_caja() más arriba).
        'ventas_totales'       => $r['ventas_total'],
        'ganancia'             => ($r['ganancia'] ?? null),
        'numero_ventas'        => $r['numero_ventas'],
        'fondo_caja'           => $r['fondo_inicial'],
        'ventas_efectivo'      => $r['ventas_efectivo'],
        'abonos_efectivo'      => null,     // los abonos de fiados llegan en la Etapa 2
        'entradas_caja'        => $r['entradas'],
        'salidas_caja'         => $r['salidas'],
        'efectivo_esperado'    => $r['efectivo_esperado'],
        'ventas_tarjeta'       => $r['ventas_tarjeta'],
        'ventas_credito'       => $r['ventas_credito'],
        'ventas_vales'         => 0,        // no aplica en Chile (ver docs/POS_DISENO.md)
        'ventas_transferencia' => $r['ventas_transferencia'],
        'recaudado_efectivo'   => $r['recaudado_efectivo'],
        'diferencia'           => $diferencia,
        'movimientos'          => $movs,
        'departamentos'        => departamentos_del_turno($pdo, (int)$sesion['id']),
        'proveedores'          => proveedores_del_turno($pdo, (int)$sesion['id']),
    ]);

    // Vincula el cajero con el usuario web si aún no lo estaba: permite
    // reportes "por vendedor de la plataforma". Se vincula con quien ABRIÓ
    // el turno (el cajero real), no con quien ejecutó el cierre.
    $pdo->prepare(
        "UPDATE cajeros SET usuario_id = ?
          WHERE negocio_id = ? AND nombre = ? AND usuario_id IS NULL"
    )->execute([$usuarioAperturaId ?: ($usuario['id'] ?? null), $negocioId, $cajero]);

    return $corteId;
}

/**
 * Cierra el turno guardando el arqueo. Devuelve el resumen con la diferencia
 * (contado − esperado): negativa = faltante, positiva = sobrante.
 *
 * Al cerrar genera además el `corte`, que es lo que alimenta el módulo
 * Ingresos y el balance por negocio (reemplaza al correo de Eleventa).
 *
 * Lanza RuntimeException si quedan tickets en espera (no se puede cerrar con
 * ventas a medio hacer) o si el turno ya estaba cerrado.
 */
function cerrar_caja(PDO $pdo, array $usuario, int $sesionId,
                     float $contado, string $nota = ''): array
{
    if (tickets_en_espera($pdo, $sesionId) > 0) {
        throw new RuntimeException('Hay ventas en espera sin terminar. Cóbralas o descártalas antes de cerrar la caja.');
    }
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        // Relee el estado dentro de la transacción para no cerrar dos veces.
        $st = $pdo->prepare("SELECT estado FROM caja_sesiones WHERE id = ? FOR UPDATE");
        $st->execute([$sesionId]);
        if ($st->fetchColumn() !== 'abierta') {
            throw new RuntimeException('Esta caja ya está cerrada.');
        }

        $st = $pdo->prepare("SELECT * FROM caja_sesiones WHERE id = ?");
        $st->execute([$sesionId]);
        $sesion = $st->fetch();

        $r = resumen_caja($pdo, $sesionId);
        $diferencia = $contado - $r['efectivo_esperado'];

        // Genera el corte que alimenta Ingresos (reemplaza al correo de Eleventa).
        $corteId = generar_corte_de_sesion($pdo, $usuario, $sesion, $r, $contado, $diferencia);

        $pdo->prepare(
            "UPDATE caja_sesiones
                SET estado='cerrada', cerrado_en=NOW(), usuario_cierre=?,
                    efectivo_contado=?, efectivo_esperado=?, diferencia=?, nota=?,
                    corte_id=?
              WHERE id = ?"
        )->execute([$usuario['id'] ?? null, $contado, $r['efectivo_esperado'],
                    $diferencia, ($nota !== '' ? $nota : null), $corteId, $sesionId]);

        if ($propia) $pdo->commit();
        $r['efectivo_contado'] = $contado;
        $r['diferencia'] = $diferencia;
        $r['corte_id'] = $corteId;
        return $r;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// ===================== Venta =====================

/**
 * Busca productos del negocio para la pantalla de venta.
 *
 * Primero por código exacto (lo que manda el lector de código de barras), y si
 * no hay match, por código que empiece igual o por nombre que contenga el
 * término. Devuelve como máximo $limite resultados.
 */
function buscar_producto_pos(PDO $pdo, string $termino, int $limite = 20): array
{
    // (el stock se agrega aparte en el endpoint, solo si el negocio lo lleva)
    $t = trim($termino);
    if ($t === '') return [];

    // El catálogo es compartido por los dos negocios (docs/POS_DISENO.md 7.1), así
    // que la búsqueda ya no se filtra por negocio.
    // Sin costo ni proveedor a propósito: esto viaja al navegador de la
    // vendedora. registrar_venta() los toma directo de la base de datos.
    $cols = "id, codigo, nombre, precio_venta, departamento, afecto_iva";

    // Código exacto: el caso del escáner. Devuelve uno solo y listo.
    $st = $pdo->prepare(
        "SELECT $cols FROM productos WHERE codigo = ? AND activo = 1 LIMIT 1"
    );
    $st->execute([$t]);
    if ($fila = $st->fetch()) return [$fila];

    $st = $pdo->prepare(
        "SELECT $cols FROM productos
          WHERE activo = 1 AND (codigo LIKE ? OR nombre LIKE ?)
          ORDER BY (codigo LIKE ?) DESC, nombre
          LIMIT " . (int)$limite
    );
    $st->execute([$t . '%', '%' . $t . '%', $t . '%']);
    return $st->fetchAll();
}

/**
 * Clientes de fiado del negocio, con su deuda actual. Para elegir a quién se le
 * fía en la pantalla de venta.
 */
function clientes_para_pos(PDO $pdo, int $negocioId): array
{
    $st = $pdo->prepare(
        "SELECT c.id, TRIM(CONCAT(c.nombre, ' ', COALESCE(c.apellido,''))) AS nombre,
                COALESCE((SELECT SUM(f.monto) FROM fiados f WHERE f.cliente_id = c.id),0)
              - COALESCE((SELECT SUM(a.monto) FROM abonos a WHERE a.cliente_id = c.id),0) AS saldo
           FROM clientes c
          WHERE c.negocio_id = ? AND c.activo = 1
          ORDER BY nombre"
    );
    $st->execute([$negocioId]);
    return $st->fetchAll();
}

/**
 * ¿Este negocio tiene al menos un cliente de fiado activo? (2026-12-24)
 * Usado para mostrar/ocultar el medio de pago "Fiado" en la ventana de
 * Cobrar -- consulta liviana aparte de clientes_para_pos() (que además
 * calcula el saldo de cada uno, innecesario solo para saber si hay alguno).
 */
function hay_clientes_fiado(PDO $pdo, int $negocioId): bool
{
    $st = $pdo->prepare("SELECT EXISTS(SELECT 1 FROM clientes WHERE negocio_id = ? AND activo = 1)");
    $st->execute([$negocioId]);
    return (bool)$st->fetchColumn();
}

// ===================== Promociones automáticas =====================
// El POS las aplica solo al vender: si hay "4 yogures por $1.000" y el cliente
// lleva 4, cobra $1.000 en vez de 4 × $300. La vendedora no tiene que
// acordarse ni calcular nada.

/**
 * Promociones vigentes hoy para un negocio (las de negocio_id NULL valen en
 * los dos). Devuelve las de producto y las de departamento por separado.
 */
function promociones_vigentes(PDO $pdo, int $negocioId): array
{
    $st = $pdo->prepare(
        "SELECT * FROM promociones
          WHERE activo = 1
            AND (negocio_id IS NULL OR negocio_id = ?)
            AND (desde IS NULL OR desde <= CURDATE())
            AND (hasta IS NULL OR hasta >= CURDATE())
          ORDER BY id"
    );
    $st->execute([$negocioId]);

    $porProducto = [];
    $porDepto = [];
    foreach ($st->fetchAll() as $p) {
        if ($p['producto_id'])       $porProducto[(int)$p['producto_id']][] = $p;
        elseif ($p['departamento'])  $porDepto[$p['departamento']][] = $p;
    }
    return ['producto' => $porProducto, 'departamento' => $porDepto];
}

/**
 * Promociones para la copia local de la caja: las vigentes y las que empiezan
 * dentro de los próximos 7 días, con sus fechas. El navegador aplica solo las
 * que correspondan al día, así una promoción empieza o vence a tiempo aunque la
 * caja esté sin internet. Mismo formato que promociones_vigentes().
 */
function promociones_para_caja(PDO $pdo, int $negocioId): array
{
    $st = $pdo->prepare(
        "SELECT id, nombre, tipo, producto_id, departamento, cantidad, valor, desde, hasta
           FROM promociones
          WHERE activo = 1
            AND (negocio_id IS NULL OR negocio_id = ?)
            AND (desde IS NULL OR desde <= CURDATE() + INTERVAL 7 DAY)
            AND (hasta IS NULL OR hasta >= CURDATE())
          ORDER BY id"
    );
    $st->execute([$negocioId]);
    $out = ['producto' => [], 'departamento' => []];
    foreach ($st->fetchAll() as $p) {
        if ($p['producto_id'])      $out['producto'][(int)$p['producto_id']][] = $p;
        elseif ($p['departamento']) $out['departamento'][$p['departamento']][] = $p;
    }
    return $out;
}

/**
 * Cuánto cuestan $cantidad unidades de un producto de $precio con esta promo.
 * Devuelve el total ya rebajado.
 *
 *   pack       "4 x $1.000": cada grupo de `cantidad` cuesta `valor`; el resto
 *              que no completa un grupo va a precio normal.
 *   nxm        "lleve 3 pague 2": cantidad=3, valor=2.
 *   precio     precio unitario rebajado (`valor`).
 *   porcentaje `valor`% de descuento.
 */
function precio_con_promocion(array $promo, float $cantidad, float $precio): float
{
    $n = (float)($promo['cantidad'] ?? 0);
    $v = (float)$promo['valor'];

    switch ($promo['tipo']) {
        case 'pack':
            if ($n <= 0) return $cantidad * $precio;
            $grupos = floor($cantidad / $n);
            $resto  = $cantidad - ($grupos * $n);
            return ($grupos * $v) + ($resto * $precio);

        case 'nxm':
            if ($n <= 0 || $v <= 0 || $v >= $n) return $cantidad * $precio;
            $grupos = floor($cantidad / $n);
            $resto  = $cantidad - ($grupos * $n);
            return (($grupos * $v) + $resto) * $precio;

        case 'precio':
            return $cantidad * $v;

        case 'porcentaje':
            return $cantidad * $precio * (1 - ($v / 100));
    }
    return $cantidad * $precio;
}

/**
 * Elige la promo que le conviene al cliente para una línea y calcula su
 * descuento. Las de producto mandan sobre las de departamento; entre varias,
 * gana la que deja el total más bajo.
 *
 * Devuelve ['promocion' => fila|null, 'descuento' => float, 'total' => float].
 */
function promocion_para_linea(array $promos, ?int $productoId, ?string $departamento,
                              float $cantidad, float $precio): array
{
    $normal = round($cantidad * $precio, 2);
    $candidatas = [];
    if ($productoId && isset($promos['producto'][$productoId])) {
        $candidatas = $promos['producto'][$productoId];
    } elseif ($departamento && isset($promos['departamento'][$departamento])) {
        $candidatas = $promos['departamento'][$departamento];
    }
    if (!$candidatas) return ['promocion' => null, 'descuento' => 0.0, 'total' => $normal];

    $mejor = null;
    $mejorTotal = $normal;
    foreach ($candidatas as $p) {
        $t = round(precio_con_promocion($p, $cantidad, $precio), 2);
        if ($t < $mejorTotal - 0.001) { $mejorTotal = $t; $mejor = $p; }
    }
    return [
        'promocion' => $mejor,
        'descuento' => round($normal - $mejorTotal, 2),
        'total'     => $mejorTotal,
    ];
}

/** Texto corto de la promo para mostrarla en el carrito y la boleta. */
function texto_promocion(array $p): string
{
    $n = rtrim(rtrim(number_format((float)($p['cantidad'] ?? 0), 3, ',', '.'), '0'), ',');
    switch ($p['tipo']) {
        case 'pack':       return $n . ' x ' . clp($p['valor']);
        case 'nxm':        return 'Lleve ' . $n . ' pague ' . (int)$p['valor'];
        case 'precio':     return 'Oferta ' . clp($p['valor']);
        case 'porcentaje': return rtrim(rtrim(number_format((float)$p['valor'], 2, ',', '.'), '0'), ',') . '% dcto.';
    }
    return $p['nombre'];
}

/**
 * Total de un carrito con las promociones ya aplicadas. Lo usa el endpoint
 * para validar que los pagos cuadren con lo que el cliente realmente paga.
 */
function total_con_promociones(PDO $pdo, int $negocioId, array $items): float
{
    $promos = promociones_vigentes($pdo, $negocioId);
    $total = 0.0;
    foreach ($items as $it) {
        $cant   = (float)($it['cantidad'] ?? 0);
        $precio = (float)($it['precio_unitario'] ?? 0);
        $pid = isset($it['producto_id']) && $it['producto_id'] ? (int)$it['producto_id'] : null;
        $dep = ($it['departamento'] ?? '') !== '' ? (string)$it['departamento'] : null;
        // El importe que la vendedora ve en pantalla (ver calcular_lineas_venta()).
        $importe = $it['total_linea'] ?? null;
        $total += is_numeric($importe) && (float)$importe >= 0 && (float)$importe <= $cant * $precio + 0.01
            ? (float)$importe
            : promocion_para_linea($promos, $pid, $dep, $cant, $precio)['total'];
    }
    return round($total, 2);
}

/**
 * "Firma" del catálogo: cambia si cambia CUALQUIER dato que el POS le muestra a
 * la vendedora (producto nuevo, desactivado, código, nombre, precio, categoría
 * o IVA). La caja la guarda junto con su copia local y solo vuelve a descargar
 * el catálogo completo si la firma cambió.
 *
 * Se calcula sobre el CONTENIDO, no sobre actualizado_en (2026-12-29): esa
 * fecha tiene precisión de segundos y una importación masiva la deja con la
 * hora en que se ESCRIBIÓ cada fila, no con la hora en que se confirmó, así que
 * un cambio podía pasar inadvertido. "v2" obliga a renovar las copias locales
 * antiguas, que todavía traían el precio de costo.
 */
function firma_catalogo(PDO $pdo): string
{
    $f = $pdo->query(
        "SELECT COUNT(*) n, COALESCE(SUM(h),0) s, COALESCE(BIT_XOR(h),0) x
           FROM (SELECT CRC32(CONCAT_WS('|', id, codigo, nombre, COALESCE(precio_venta,0),
                                        COALESCE(departamento,''), afecto_iva)) h
                   FROM productos WHERE activo = 1) t"
    )->fetch();
    return 'v2-' . $f['n'] . '-' . $f['s'] . '-' . $f['x'];
}

/** Nombre del proveedor PRINCIPAL de un producto, como subconsulta SQL
 *  reutilizable: el marcado principal=1 si existe; si no, el primero
 *  asociado (por fecha de creación) -- mismo criterio de respaldo que
 *  Compra::fijarProveedorPrincipal() aplica de verdad al guardar. Útil
 *  para productos que nunca se volvieron a guardar desde que existe esta
 *  columna. $alias es el alias de la tabla productos en la consulta externa. */
function sql_proveedor_principal(string $alias = 'p'): string
{
    return "(SELECT pr.nombre
               FROM producto_proveedor pp JOIN proveedores pr ON pr.id = pp.proveedor_id
              WHERE pp.producto_id = $alias.id
              ORDER BY pp.principal DESC, pp.creado_en ASC, pp.proveedor_id ASC
              LIMIT 1)";
}

/**
 * Catálogo completo para que la caja lo guarde en el PC y pueda vender sin
 * internet. Solo los campos que necesita la venta: el costo y el proveedor NO
 * viajan (2026-12-29), los pone registrar_venta() desde la base de datos.
 */
function catalogo_para_pos(PDO $pdo): array
{
    $st = $pdo->query(
        "SELECT id, codigo, nombre, precio_venta, departamento, afecto_iva
           FROM productos WHERE activo = 1 ORDER BY id"
    );
    $out = [];
    foreach ($st->fetchAll() as $p) {
        $out[] = [
            'producto_id'     => (int)$p['id'],
            'codigo'          => $p['codigo'],
            'nombre'          => $p['nombre'],
            'precio_unitario' => (float)$p['precio_venta'],
            'departamento'    => $p['departamento'],
            'afecto_iva'      => (int)$p['afecto_iva'],
        ];
    }
    return $out;
}

/**
 * Huella del PIN de la caja.
 *
 * OJO CON EL ALCANCE: esto NO es seguridad fuerte. Es un cerrojo local para
 * que, si la caja quedó abierta, otra persona no la use — el mismo rol que
 * tiene el bloqueo de pantalla de un celular. Quien ya tiene la sesión del
 * navegador puede saltárselo. La seguridad real la dan la contraseña y los
 * permisos del servidor.
 *
 * Se calcula igual en PHP y en el navegador (SHA-256 de "pin:usuario_id"),
 * para que la caja pueda validarlo SIN INTERNET.
 */
function huella_pin(string $pin, int $usuarioId): string
{
    return hash('sha256', $pin . ':' . $usuarioId);
}

// ===================== Inventario (Etapa 4, opcional) =====================
// TODO esto solo actúa si el negocio tiene control_stock = 1. Con el control
// apagado —como nacen los dos negocios— el POS ni menciona el stock.
// Ver docs/POS_DISENO.md sección 4.0.

/** ¿Este negocio lleva control de existencias? */
function negocio_controla_stock(PDO $pdo, int $negocioId): bool
{
    static $cache = [];
    if (!isset($cache[$negocioId])) {
        $st = $pdo->prepare("SELECT control_stock FROM negocios WHERE id = ?");
        $st->execute([$negocioId]);
        $cache[$negocioId] = (bool)$st->fetchColumn();
    }
    return $cache[$negocioId];
}

/**
 * Mueve el stock de un producto en un negocio y lo deja anotado en el libro
 * mayor. `$cantidad` va con signo: negativo saca, positivo entra.
 *
 * NUNCA bloquea por falta de stock: en un almacén, si el producto está en la
 * mano se vende. Si el saldo queda negativo se registra igual y se muestra en
 * rojo para que el dueño lo revise (docs/POS_DISENO.md 4.1).
 *
 * Devuelve el stock que quedó, o null si el negocio no lleva control.
 */
function mover_stock(PDO $pdo, array $usuario, int $negocioId, ?int $productoId,
                     float $cantidad, string $tipo, ?string $refTipo = null,
                     ?int $refId = null, string $motivo = ''): ?float
{
    // El producto común y el monto libre no tienen producto: no hay qué mover.
    if (!$productoId || !negocio_controla_stock($pdo, $negocioId)) return null;

    $pdo->prepare(
        "INSERT INTO producto_stock (producto_id, negocio_id, stock)
         VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE stock = stock + VALUES(stock)"
    )->execute([$productoId, $negocioId, $cantidad]);

    $st = $pdo->prepare("SELECT stock FROM producto_stock WHERE producto_id = ? AND negocio_id = ?");
    $st->execute([$productoId, $negocioId]);
    $resultante = (float)$st->fetchColumn();

    $pdo->prepare(
        "INSERT INTO inventario_movimientos
           (negocio_id, producto_id, tipo, cantidad, stock_resultante,
            referencia_tipo, referencia_id, motivo, usuario_id)
         VALUES (?,?,?,?,?,?,?,?,?)"
    )->execute([$negocioId, $productoId, $tipo, $cantidad, $resultante,
                $refTipo, $refId, ($motivo !== '' ? substr($motivo, 0, 255) : null),
                $usuario['id'] ?? null]);

    return $resultante;
}

/** Existencias de un producto en un negocio (0 si nunca se movió). */
function stock_de(PDO $pdo, int $productoId, int $negocioId): float
{
    $st = $pdo->prepare("SELECT stock FROM producto_stock WHERE producto_id = ? AND negocio_id = ?");
    $st->execute([$productoId, $negocioId]);
    $v = $st->fetchColumn();
    return $v === false ? 0.0 : (float)$v;
}

/**
 * Resumen del inventario de un negocio: cuánto hay, cuánto vale y qué hay que
 * mirar (bajo el mínimo o en negativo).
 */
function resumen_inventario(PDO $pdo, int $negocioId): array
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) con_stock,
                COALESCE(SUM(s.stock * COALESCE(p.precio_costo,0)),0) valor_costo,
                COALESCE(SUM(s.stock * COALESCE(p.precio_venta,0)),0) valor_venta,
                COALESCE(SUM(COALESCE(p.precio_costo,0) <= 0),0) sin_costo,
                SUM(CASE WHEN s.stock < 0 THEN 1 ELSE 0 END) negativos,
                SUM(CASE WHEN s.stock_minimo IS NOT NULL AND s.stock <= s.stock_minimo
                         THEN 1 ELSE 0 END) bajos
           FROM producto_stock s
           JOIN productos p ON p.id = s.producto_id
          WHERE s.negocio_id = ? AND s.stock <> 0"
    );
    $st->execute([$negocioId]);
    $r = $st->fetch();
    $r['total_catalogo'] = (int)$pdo->query("SELECT COUNT(*) FROM productos WHERE activo = 1")->fetchColumn();
    return $r;
}

/**
 * Productos con su stock en un negocio, para la pantalla de inventario.
 * $filtro: texto de búsqueda; $solo: '' | 'bajos' | 'negativos' | 'con_stock'.
 */
function productos_con_stock(PDO $pdo, int $negocioId, string $filtro = '',
                             string $solo = '', int $limite = 100): array
{
    $where = ['p.activo = 1'];
    $args  = [$negocioId];
    if ($filtro !== '') {
        $where[] = '(p.codigo LIKE ? OR p.nombre LIKE ?)';
        $args[] = $filtro . '%';
        $args[] = '%' . $filtro . '%';
    }
    if ($solo === 'bajos') {
        $where[] = 's.stock_minimo IS NOT NULL AND COALESCE(s.stock,0) <= s.stock_minimo';
    } elseif ($solo === 'negativos') {
        $where[] = 'COALESCE(s.stock,0) < 0';
    } elseif ($solo === 'con_stock') {
        $where[] = 'COALESCE(s.stock,0) <> 0';
    }
    $sql = "SELECT p.id, p.codigo, p.nombre, p.departamento, p.precio_costo, p.precio_venta,
                   COALESCE(s.stock,0) stock, s.stock_minimo
              FROM productos p
              LEFT JOIN producto_stock s ON s.producto_id = p.id AND s.negocio_id = ?
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (COALESCE(s.stock,0) < 0) DESC, p.nombre
             LIMIT " . (int)$limite;
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/** Fija el mínimo a partir del cual avisar que queda poco. */
function fijar_stock_minimo(PDO $pdo, int $productoId, int $negocioId, ?float $minimo): void
{
    $pdo->prepare(
        "INSERT INTO producto_stock (producto_id, negocio_id, stock, stock_minimo)
         VALUES (?,?,0,?)
         ON DUPLICATE KEY UPDATE stock_minimo = VALUES(stock_minimo)"
    )->execute([$productoId, $negocioId, $minimo]);
}

/** Movimientos de inventario de un producto (su kardex). */
function kardex_producto(PDO $pdo, int $productoId, int $negocioId, int $limite = 60): array
{
    $st = $pdo->prepare(
        "SELECT m.*, u.nombre AS usuario
           FROM inventario_movimientos m
           LEFT JOIN usuarios u ON u.id = m.usuario_id
          WHERE m.producto_id = ? AND m.negocio_id = ?
          ORDER BY m.id DESC LIMIT " . (int)$limite
    );
    $st->execute([$productoId, $negocioId]);
    return $st->fetchAll();
}

// ===================== Compras (recepción de mercadería) =====================

/** Proveedores del negocio (los de negocio_id NULL sirven para ambos). */
function proveedores_de(PDO $pdo, int $negocioId, bool $soloActivos = true): array
{
    $st = $pdo->prepare(
        "SELECT * FROM proveedores
          WHERE (negocio_id IS NULL OR negocio_id = ?)"
        . ($soloActivos ? " AND activo = 1" : "") . "
          ORDER BY nombre"
    );
    $st->execute([$negocioId]);
    return $st->fetchAll();
}

/**
 * Cantidad escrita a mano, para Compras e Inventario: "1.5" y "1,5" son uno y medio
 * (hasta 3 decimales). "1.500" se rechaza porque puede ser mil quinientos o uno y
 * medio; "1.234,5" se entiende. $conSigno admite "-2", para restar en un ajuste.
 * Lanza RuntimeException con el motivo: nunca devuelve una cantidad dudosa.
 */
function leer_cantidad(string $texto, bool $conSigno = false): float
{
    $t = trim($texto);
    $n = $conSigno ? preg_replace('/^[+-]/', '', $t) : $t;
    if (preg_match('/^[1-9]\d*(\.\d{3})+$/', $n)) {
        throw new RuntimeException('no queda claro si «' . $t . '» son miles o decimales. Escribe '
            . str_replace('.', '', $t) . (substr_count($n, '.') === 1 ? ' o ' . rtrim(rtrim(str_replace('.', ',', $t), '0'), ',') : '') . '.');
    }
    if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+,\d{1,3}$/', $n)) $n = str_replace('.', '', $n);
    if (!preg_match('/^\d{1,9}([.,]\d{1,3})?$/', $n)) {
        throw new RuntimeException('la cantidad «' . $t . '» no es válida.');
    }
    return (float)str_replace(',', '.', $n) * ($conSigno && $t[0] === '-' ? -1 : 1);
}

/**
 * Lee un conteo, "código cantidad" por línea (también "código,cantidad"). Si alguna
 * cantidad no se entiende no se carga nada. Devuelve [[código, cantidad], ...].
 */
function leer_lineas_conteo(string $texto): array
{
    $filas = $malas = [];
    foreach (preg_split('/\R/', $texto) as $n => $linea) {
        $p = preg_split('/[\s;]+/', $linea, -1, PREG_SPLIT_NO_EMPTY);
        if (!$p) continue;
        if (count($p) === 1) $p = explode(',', $p[0], 2);
        try {
            if (count($p) < 2) throw new RuntimeException('falta la cantidad.');
            $cantidad = leer_cantidad(array_pop($p));
            $filas[] = [implode(' ', $p), $cantidad];
        } catch (RuntimeException $e) {
            $malas[] = 'Línea ' . ($n + 1) . ': ' . $e->getMessage();
        }
    }
    if ($malas) {
        throw new RuntimeException('No se cargó nada. ' . implode(' ', array_slice($malas, 0, 5))
            . (count($malas) > 5 ? ' Y ' . (count($malas) - 5) . ' más.' : ''));
    }
    return $filas;
}

/**
 * Lee "código cantidad [costo]", una línea por producto. Si una línea no se
 * entiende no se registra ninguna: es preferible corregirla a sumar mal el stock.
 * El costo se devuelve siempre neto.
 */
function leer_lineas_compra(string $texto, bool $costoConIva): array
{
    require_once __DIR__ . '/ui.php';   // numero_escrito()
    $items = [];
    foreach (preg_split('/\R/', $texto) as $n => $linea) {
        $p = preg_split('/[\s;]+/', $linea, -1, PREG_SPLIT_NO_EMPTY);
        if (!$p) continue;
        $donde = 'Línea ' . ($n + 1) . ': ';
        if (count($p) < 2 || count($p) > 3) {
            throw new RuntimeException($donde . 'escribe código, cantidad y, si quieres, el costo.');
        }
        try {
            $cant = leer_cantidad($p[1]);
        } catch (RuntimeException $e) {
            throw new RuntimeException($donde . $e->getMessage());
        }
        if ($cant <= 0) throw new RuntimeException($donde . 'la cantidad «' . $p[1] . '» no es válida.');
        $costo = null;
        if (isset($p[2])) {
            $costo = preg_match('/^\$?[\d.,]+$/', $p[2]) ? numero_escrito($p[2]) : null;
            if ($costo === null) throw new RuntimeException($donde . 'el costo «' . $p[2] . '» no es válido.');
            $costo = $costo > 0 ? round($costoConIva ? $costo / FACTOR_IVA : $costo, 2) : null;
        }
        $items[] = ['codigo' => $p[0], 'cantidad' => $cant, 'costo_unitario' => $costo];
    }
    return $items;
}

/**
 * Registra una compra y SUMA el stock de lo recibido.
 *
 * $items: [{codigo, cantidad, costo_unitario?}]. Los códigos que no existan en
 * el catálogo se informan y no se cargan (no se inventan productos solos).
 *
 * Si el negocio no lleva inventario, la compra se guarda igual como registro
 * de lo que se compró; simplemente no mueve existencias.
 */
function registrar_compra(PDO $pdo, array $usuario, int $negocioId, ?int $proveedorId,
                          string $fecha, array $items, string $nota = '',
                          ?int $facturaId = null): array
{
    if (!$items) throw new RuntimeException('La compra no tiene productos.');

    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $pdo->prepare(
            "INSERT INTO compras (negocio_id, proveedor_id, factura_id, fecha, nota, usuario_id)
             VALUES (?,?,?,?,?,?)"
        )->execute([$negocioId, $proveedorId ?: null, $facturaId,
                    $fecha, ($nota !== '' ? substr($nota, 0, 255) : null),
                    $usuario['id'] ?? null]);
        $compraId = (int)$pdo->lastInsertId();

        $stI = $pdo->prepare(
            "INSERT INTO compra_items (compra_id, producto_id, codigo, nombre,
                                       cantidad, costo_unitario, total)
             VALUES (?,?,?,?,?,?,?)"
        );
        $stP = $pdo->prepare("SELECT id, nombre FROM productos WHERE codigo = ?");
        $total = 0.0;
        $noEncontrados = [];
        $cargados = 0;

        foreach ($items as $it) {
            $cod  = trim((string)($it['codigo'] ?? ''));
            $cant = (float)($it['cantidad'] ?? 0);
            $costo = isset($it['costo_unitario']) && $it['costo_unitario'] !== null
                   ? (float)$it['costo_unitario'] : null;
            if ($cod === '' || $cant <= 0) continue;

            $stP->execute([$cod]);
            $p = $stP->fetch();
            if (!$p) { $noEncontrados[] = $cod; continue; }

            $lineaTotal = $costo !== null ? round($cant * $costo, 2) : null;
            if ($lineaTotal !== null) $total += $lineaTotal;

            $stI->execute([$compraId, (int)$p['id'], $cod, $p['nombre'], $cant, $costo, $lineaTotal]);
            // Suma el stock (mover_stock decide solo si el negocio lo lleva).
            mover_stock($pdo, $usuario, $negocioId, (int)$p['id'], $cant, 'compra',
                        'compra', $compraId, 'Compra N° ' . $compraId);
            $cargados++;
        }

        if ($cargados === 0) {
            throw new RuntimeException(
                'Ningún código del listado está en el catálogo'
                . ($noEncontrados ? ': ' . implode(', ', array_slice($noEncontrados, 0, 5)) : '') . '.'
            );
        }

        $pdo->prepare("UPDATE compras SET total = ? WHERE id = ?")
            ->execute([$total > 0 ? $total : null, $compraId]);

        if ($propia) $pdo->commit();
        return ['id' => $compraId, 'cargados' => $cargados,
                'no_encontrados' => $noEncontrados, 'total' => $total];
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/**
 * Compras de un negocio, con filtro opcional de período/proveedor y
 * paginación (mismo patrón que gastos_listado()/gastos_contar() en
 * lib/gastos.php: condición armada a mano + LIMIT/OFFSET).
 */
function compras_de(
    PDO $pdo, int $negocioId, string $desde = '', string $hasta = '', int $proveedorId = 0,
    int $pagina = 1, int $porPag = 30
): array {
    [$cond, $par] = condicion_compras_de($negocioId, $desde, $hasta, $proveedorId);
    $st = $pdo->prepare(
        "SELECT c.*, p.nombre AS proveedor, u.nombre AS usuario,
                (SELECT COUNT(*) FROM compra_items i WHERE i.compra_id = c.id) n_items
           FROM compras c
           LEFT JOIN proveedores p ON p.id = c.proveedor_id
           LEFT JOIN usuarios u ON u.id = c.usuario_id
          WHERE $cond
          ORDER BY c.fecha DESC, c.id DESC LIMIT $porPag OFFSET " . (($pagina - 1) * $porPag)
    );
    $st->execute($par);
    return $st->fetchAll();
}

/** Cantidad total de compras que calzan con el filtro (para la paginación). */
function contar_compras_de(PDO $pdo, int $negocioId, string $desde = '', string $hasta = '', int $proveedorId = 0): int
{
    [$cond, $par] = condicion_compras_de($negocioId, $desde, $hasta, $proveedorId);
    $st = $pdo->prepare("SELECT COUNT(*) FROM compras c WHERE $cond");
    $st->execute($par);
    return (int)$st->fetchColumn();
}

function condicion_compras_de(int $negocioId, string $desde, string $hasta, int $proveedorId): array
{
    $cond = 'c.negocio_id = ?';
    $par = [$negocioId];
    if ($desde !== '' && $hasta !== '') {
        $cond .= ' AND c.fecha BETWEEN ? AND ?';
        $par[] = $desde; $par[] = $hasta;
    }
    if ($proveedorId) {
        $cond .= ' AND c.proveedor_id = ?';
        $par[] = $proveedorId;
    }
    return [$cond, $par];
}

/** Líneas de una compra. */
function items_de_compra(PDO $pdo, int $compraId): array
{
    $st = $pdo->prepare("SELECT * FROM compra_items WHERE compra_id = ? ORDER BY id");
    $st->execute([$compraId]);
    return $st->fetchAll();
}

/** Venta ya registrada con ese uuid, o null. Base de la idempotencia. */
function venta_por_uuid(PDO $pdo, string $uuid): ?array
{
    $st = $pdo->prepare("SELECT * FROM ventas WHERE uuid = ?");
    $st->execute([$uuid]);
    return $st->fetch() ?: null;
}

/** Total con que se registró una venta (cuenta también lo devuelto después). */
function total_original_venta(PDO $pdo, int $ventaId): float
{
    $st = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM venta_items WHERE venta_id = ?");
    $st->execute([$ventaId]);
    return (float)$st->fetchColumn();
}

/**
 * Arma las líneas de una venta y sus totales. La usan el endpoint (para validar
 * los pagos) y registrar_venta() (para grabarla), así nunca discrepan.
 *
 * REGLA (2026-12-29): lo que la vendedora le cobró al cliente es lo que vale.
 * La caja manda en cada línea `total_linea` y `promocion_id`: el importe que
 * estaba en pantalla. Si mientras tanto cambió el precio o la promoción, la
 * venta conserva ese importe y la diferencia queda anotada en `diferencias`
 * para que un administrador la vea en Auditoría -- nunca en silencio.
 *
 * Sin `total_linea` (cajas con una pantalla antigua) se aplican las promociones
 * vigentes. Si además la venta es $diferida (ya cobrada, subió después) y los
 * pagos no calzan, manda lo que pagó el cliente: la rebaja se reparte entre
 * las líneas y también queda anotada.
 *
 * El costo y el proveedor salen de la base de datos, nunca del navegador (salvo
 * el costo de una venta antigua en cola, que ya lo traía de ese día).
 */
function calcular_lineas_venta(PDO $pdo, int $negocioId, array $items,
                               float $sumaPagos = 0.0, bool $diferida = false): array
{
    $ids = [];
    foreach ($items as $it) {
        if (!is_array($it)) throw new RuntimeException('Hay una línea de la venta con datos inválidos.');
        if (!empty($it['producto_id'])) $ids[(int)$it['producto_id']] = true;
    }
    $productos = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare(
            "SELECT id, activo, precio_venta, precio_costo, " . sql_proveedor_principal('productos') . " AS proveedor
               FROM productos WHERE id IN ($ph)"
        );
        $st->execute(array_keys($ids));
        foreach ($st->fetchAll() as $p) $productos[(int)$p['id']] = $p;
    }

    $promos = promociones_vigentes($pdo, $negocioId);
    $lineas = [];
    $diferencias = [];
    $subtotal = 0.0; $costoTotal = 0.0; $total = 0.0;
    $todasConImporte = true;

    foreach ($items as $it) {
        $nombre = trim((string)($it['nombre'] ?? ''));
        $cant   = (float)($it['cantidad'] ?? 0);
        $precio = (float)($it['precio_unitario'] ?? 0);
        if ($nombre === '' || $cant <= 0 || $precio < 0) {
            throw new RuntimeException('Hay una línea de la venta con datos inválidos.');
        }
        $pid  = !empty($it['producto_id']) ? (int)$it['producto_id'] : null;
        $prod = $pid !== null ? ($productos[$pid] ?? null) : null;
        $dep  = ($it['departamento'] ?? '') !== '' ? (string)$it['departamento'] : null;
        $normal = round($cant * $precio, 2);
        $ap = promocion_para_linea($promos, $pid, $dep, $cant, $precio);
        $totalLinea  = max(0.0, $ap['total']);
        $promocionId = $ap['promocion'] ? (int)$ap['promocion']['id'] : null;

        $importe = $it['total_linea'] ?? null;
        if (is_numeric($importe) && (float)$importe >= 0 && (float)$importe <= $normal + 0.01) {
            $importe = round((float)$importe, 2);
            if (abs($importe - $totalLinea) > 0.5) {
                $diferencias[] = ['tipo' => 'promocion', 'producto' => $nombre,
                                  'cobrado' => $importe, 'actual' => $totalLinea];
            }
            $totalLinea  = $importe;
            $promocionId = !empty($it['promocion_id']) ? (int)$it['promocion_id'] : null;
        } else {
            $todasConImporte = false;
        }

        if ($pid !== null && !$prod) {
            $diferencias[] = ['tipo' => 'eliminado', 'producto' => $nombre, 'cobrado' => $precio, 'actual' => null];
        } elseif ($prod && !(int)$prod['activo']) {
            $diferencias[] = ['tipo' => 'desactivado', 'producto' => $nombre, 'cobrado' => $precio, 'actual' => null];
        } elseif ($prod && abs((float)$prod['precio_venta'] - $precio) > 0.5) {
            $diferencias[] = ['tipo' => 'precio', 'producto' => $nombre,
                              'cobrado' => $precio, 'actual' => (float)$prod['precio_venta']];
        }

        $costo = $prod && $prod['precio_costo'] !== null ? (float)$prod['precio_costo'] : null;
        if ($diferida && isset($it['costo_unitario']) && is_numeric($it['costo_unitario'])) {
            $costo = (float)$it['costo_unitario'];
        }
        if ($costo !== null) $costoTotal += $costo * $cant;

        $subtotal += $normal;
        $total    += $totalLinea;
        $lineas[] = [
            // Un producto borrado del catálogo no puede quedar enlazado (la base
            // de datos lo rechaza): la línea conserva su nombre, código y precio.
            'producto_id'     => $prod ? $pid : null,
            'codigo'          => ($it['codigo'] ?? '') !== '' ? mb_substr((string)$it['codigo'], 0, 40) : null,
            'nombre'          => mb_substr($nombre, 0, 255),
            'departamento'    => $dep !== null ? mb_substr($dep, 0, 150) : null,
            'proveedor'       => $prod && ($prod['proveedor'] ?? '') !== '' ? mb_substr((string)$prod['proveedor'], 0, 150) : null,
            'cantidad'        => $cant,
            'precio_unitario' => $precio,
            'descuento'       => round($normal - $totalLinea, 2),
            'total'           => $totalLinea,
            'costo_unitario'  => $costo,
            'afecto_iva'      => !empty($it['afecto_iva']) ? 1 : 0,
            'promocion_id'    => $promocionId,
        ];
    }

    // Venta ya cobrada, guardada por una pantalla antigua (sin importes por
    // línea), y las promociones cambiaron: manda lo que pagó el cliente.
    if ($diferida && !$todasConImporte && abs($sumaPagos - $total) > 1
        && $sumaPagos > 0 && $sumaPagos <= $subtotal + 1) {
        $diferencias[] = ['tipo' => 'promocion', 'producto' => 'Total de la venta',
                          'cobrado' => $sumaPagos, 'actual' => round($total, 2)];
        $factor = $subtotal > 0 ? min(1.0, $sumaPagos / $subtotal) : 1.0;
        $total = 0.0;
        $ultima = count($lineas) - 1;
        foreach ($lineas as $i => &$l) {
            $normal = round($l['cantidad'] * $l['precio_unitario'], 2);
            // La última línea absorbe el redondeo para que la suma sea exacta.
            $l['total'] = $i === $ultima
                ? max(0.0, min($normal, round($sumaPagos - $total, 2)))
                : round($normal * $factor);
            $l['descuento'] = round($normal - $l['total'], 2);
            $l['promocion_id'] = null;
            $total += $l['total'];
        }
        unset($l);
    }

    // Una promoción borrada tampoco puede quedar enlazada.
    $idsPromo = array_values(array_unique(array_filter(array_column($lineas, 'promocion_id'))));
    if ($idsPromo) {
        $ph = implode(',', array_fill(0, count($idsPromo), '?'));
        $st = $pdo->prepare("SELECT id FROM promociones WHERE id IN ($ph)");
        $st->execute($idsPromo);
        $existen = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        foreach ($lineas as &$l) {
            if ($l['promocion_id'] !== null && !in_array($l['promocion_id'], $existen, true)) $l['promocion_id'] = null;
        }
        unset($l);
    }

    $total = round($total, 2);
    return ['lineas' => $lineas, 'subtotal' => round($subtotal, 2),
            'descuentos' => round($subtotal - $total, 2), 'total' => $total,
            'costo_total' => $costoTotal, 'diferencias' => $diferencias];
}

/**
 * Registra una venta completa (cabecera + líneas + pagos) en una transacción.
 *
 * IDEMPOTENTE: si el uuid ya existe devuelve la venta previa sin duplicar nada.
 * Así los reintentos de la caja (o un doble clic) nunca cobran dos veces.
 *
 * Los totales se calculan acá desde las líneas (ver calcular_lineas_venta()).
 *
 * $items: [{producto_id?, codigo?, nombre, cantidad, precio_unitario,
 *           total_linea?, promocion_id?, departamento?, afecto_iva?}]
 * $pagos: [{medio, monto, referencia?}]
 * $fueraDeCierre: null siempre, salvo al regularizar desde Auditoría una venta de
 * una caja ya cerrada (['omitir_stock' => ids], ver App\Models\VentaFueraCierre).
 * $diferida: la venta ya se cobró antes (cola sin conexión o reintento desde
 *            Auditoría) y recién ahora llega al servidor.
 */
function registrar_venta(PDO $pdo, array $usuario, array $sesion, string $uuid,
                         array $items, array $pagos, ?float $pagoCon = null,
                         string $origen = 'online', string $nota = '',
                         ?int $clienteId = null, ?string $fechaOriginal = null,
                         bool $diferida = false, ?array $fueraDeCierre = null): array
{
    if ($previa = venta_por_uuid($pdo, $uuid)) {
        return ['venta' => $previa, 'duplicada' => true];
    }
    if (!$items) {
        throw new RuntimeException('La venta no tiene productos.');
    }
    // Caja Express no maneja efectivo. PosApiController ya filtra "efectivo"
    // de los medios permitidos antes de llegar acá, pero se revalida también
    // en este punto (igual que las promociones): nunca se confía en que el
    // navegador respetó la regla, por si alguien manipula la petición.
    if (($sesion['tipo'] ?? 'fisica') === 'express') {
        foreach ($pagos as $p) {
            if (($p['medio'] ?? '') === 'efectivo') {
                throw new RuntimeException('La Caja Express no acepta pagos en efectivo.');
            }
        }
    }

    // Los pagos deben cubrir exactamente el total (tolerancia de 1 peso por
    // redondeos). El vuelto NO es un pago negativo: se calcula aparte.
    $sumaPagos = 0.0;
    foreach ($pagos as $p) $sumaPagos += (float)($p['monto'] ?? 0);
    $calc = calcular_lineas_venta($pdo, (int)$sesion['negocio_id'], $items, $sumaPagos, $diferida);
    $lineas     = $calc['lineas'];
    $subtotal   = $calc['subtotal'];
    $descuentos = $calc['descuentos'];
    $costoTotal = $calc['costo_total'];
    $total      = $calc['total'];
    if (abs($sumaPagos - $total) > 1) {
        throw new RuntimeException('Los pagos no suman el total de la venta.');
    }

    // El vuelto se calcula SOLO sobre la parte pagada en efectivo: si el cliente
    // paga $10.000 de los cuales $4.000 son tarjeta, entrega $6.000 en billetes
    // y el vuelto sale de esos $6.000, no del total.
    $montoEfectivo = 0.0;
    foreach ($pagos as $p) {
        if (($p['medio'] ?? '') === 'efectivo') $montoEfectivo += (float)($p['monto'] ?? 0);
    }
    $vuelto = ($pagoCon !== null && $pagoCon > $montoEfectivo)
            ? round($pagoCon - $montoEfectivo, 2) : 0.0;
    $negocioId = (int)$sesion['negocio_id'];

    // Fiado: si algun pago es a credito hay que saber a quien se le fia, y el
    // cliente debe ser de ESTE negocio (no se confia en lo que manda la caja).
    $montoCredito = 0.0;
    foreach ($pagos as $p) {
        if (($p['medio'] ?? '') === 'credito') $montoCredito += (float)($p['monto'] ?? 0);
    }
    if ($montoCredito > 0) {
        if (!$clienteId) {
            throw new RuntimeException('Para fiar hay que elegir al cliente.');
        }
        $st = $pdo->prepare("SELECT id FROM clientes WHERE id = ? AND negocio_id = ? AND activo = 1");
        $st->execute([$clienteId, $negocioId]);
        if (!$st->fetch()) {
            throw new RuntimeException('Ese cliente no existe en este negocio.');
        }
    } else {
        $clienteId = null;   // sin credito no se guarda cliente
    }

    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        // Confirma que la caja SIGA abierta justo antes de insertar, con un
        // candado real sobre la fila (no solo el array $sesion ya leído
        // antes, que puede estar desactualizado si pasó tiempo -- ej. una
        // venta offline que recién logra sincronizar horas después). Evita
        // que una venta quede en una sesión que ya se cerró y cuyo corte ya
        // se generó. Ver web/CLAUDE.md "Concurrencia entre ventas y cierres
        // de caja".
        $stCaja = $pdo->prepare("SELECT estado, abierto_en, cerrado_en FROM caja_sesiones WHERE id = ? FOR UPDATE");
        $stCaja->execute([(int)$sesion['id']]);
        $filaCaja = $stCaja->fetch();
        $estadoCaja = $filaCaja ? $filaCaja['estado'] : false;
        // Con el candado tomado se vuelve a mirar el uuid: si otro envío de esta
        // misma venta (reintento, otra pestaña) acaba de entrar, no se repite.
        if ($previa = venta_por_uuid($pdo, $uuid)) {
            if ($propia) $pdo->commit();
            return ['venta' => $previa, 'duplicada' => true];
        }
        if ($estadoCaja === false) {
            throw new RuntimeException('Esa sesión de caja ya no existe.');
        }
        // Venta fuera de cierre (ver App\Models\VentaFueraCierre): al revés, solo
        // vale para una caja YA cerrada. Con la caja abierta corresponde el
        // registro normal, que sí suma al turno.
        if ($fueraDeCierre !== null && $estadoCaja !== 'cerrada') {
            throw new RuntimeException('La caja de esa venta sigue abierta: usa «Reintentar» para sumarla a su turno.');
        }
        if ($fueraDeCierre === null && $estadoCaja !== 'abierta') {
            throw new RuntimeException('La caja ya fue cerrada; no se puede registrar la venta ahí.');
        }

        // Venta sincronizada tarde: se respeta la fecha/hora ORIGINAL siempre que
        // sea un valor sano (nunca en el futuro, con un pequeño margen por
        // desfase de reloj; nunca antes de que se abriera esa caja) -- si no,
        // se usa la hora actual como siempre.
        // Fuera de cierre, "ahora" pondría la venta en otro día: el respaldo es la
        // hora en que se cerró su caja.
        $momento = $fueraDeCierre !== null ? (int)strtotime((string)$filaCaja['cerrado_en']) : time();
        if ($fechaOriginal !== null) {
            $ts = strtotime($fechaOriginal);
            if ($ts !== false && $ts <= time() + 60) {
                $momento = max($ts, (int)strtotime((string)$filaCaja['abierto_en']));
            }
        }
        $fechaVenta = date('Y-m-d H:i:s', $momento);

        // El folio es correlativo por negocio. Con varias cajas a la vez dos
        // podrían calcular el mismo número: el UNIQUE (negocio_id, folio) lo
        // impide y acá se reintenta con el siguiente.
        $ventaId = 0; $folio = 0;
        for ($intento = 1; $intento <= 5; $intento++) {
            $st = $pdo->prepare("SELECT COALESCE(MAX(folio),0)+1 FROM ventas WHERE negocio_id = ?");
            $st->execute([$negocioId]);
            $folio = (int)$st->fetchColumn();
            try {
                $st = $pdo->prepare(
                    "INSERT INTO ventas (uuid, negocio_id, caja_sesion_id, usuario_id, cliente_id,
                                         folio, fecha, subtotal, descuento_total, total, costo_total,
                                         pago_con, vuelto, origen, nota)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
                );
                $st->execute([$uuid, $negocioId, (int)$sesion['id'], $usuario['id'] ?? null,
                              $clienteId, $folio, $fechaVenta,
                              round($subtotal, 2), round($descuentos, 2), $total,
                              ($costoTotal > 0 ? round($costoTotal, 2) : null),
                              $pagoCon, $vuelto, $origen, ($nota !== '' ? $nota : null)]);
                $ventaId = (int)$pdo->lastInsertId();
                break;
            } catch (PDOException $e) {
                // 23000 = clave duplicada. Si chocó el uuid, otra caja ya
                // registró esta misma venta: es idempotencia, no un error.
                if ($e->getCode() !== '23000') throw $e;
                if ($previa = venta_por_uuid($pdo, $uuid)) {
                    if ($propia) $pdo->commit();
                    return ['venta' => $previa, 'duplicada' => true];
                }
                if ($intento === 5) throw $e;   // chocó el folio 5 veces: raro
            }
        }

        $stI = $pdo->prepare(
            "INSERT INTO venta_items (venta_id, producto_id, codigo, nombre, departamento, proveedor,
                                      cantidad, precio_unitario, descuento, total,
                                      costo_unitario, afecto_iva, promocion_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        foreach ($lineas as $l) {
            $stI->execute([$ventaId, $l['producto_id'], $l['codigo'], $l['nombre'], $l['departamento'],
                           $l['proveedor'], $l['cantidad'], $l['precio_unitario'], $l['descuento'],
                           $l['total'], $l['costo_unitario'], $l['afecto_iva'], $l['promocion_id']]);
        }

        $stP = $pdo->prepare(
            "INSERT INTO venta_pagos (venta_id, medio, monto, referencia, verificado_automaticamente, mp_terminal_id, condicion_tributaria)
             VALUES (?,?,?,?,?,?,?)"
        );
        foreach ($pagos as $p) {
            $medio = (string)($p['medio'] ?? 'efectivo');
            if (!in_array($medio, ['efectivo', 'tarjeta', 'transferencia', 'credito'], true)) {
                throw new RuntimeException('Medio de pago desconocido: ' . $medio);
            }
            $referencia = ($p['referencia'] ?? '') !== '' ? $p['referencia'] : null;
            $mpTerminalId = null;
            // Verificación de transferencias (Mercado Pago, ver web/CLAUDE.md):
            // 'reserva_token' (opcional) es el id de transferencia_reservas que
            // dejó la acción 'verificar_transferencia' (PosApiController). Se
            // consume ACÁ, dentro de esta misma transacción de la venta, con
            // un UPDATE condicionado (no solo por id, también por negocio/monto/
            // vigencia) -- nunca se confía en que sigue siendo válida solo
            // porque el navegador la mande. Si no afecta ninguna fila (venció,
            // ya la consumió otra venta, o cambió el monto) la venta se
            // registra igual: esa línea queda como transferencia manual, sin
            // la marca de verificada. Nunca bloquea el cobro.
            $verificado = 0;
            $reservaToken = isset($p['reserva_token']) ? (int)$p['reserva_token'] : 0;
            if ($medio === 'transferencia' && $reservaToken > 0) {
                $stReserva = $pdo->prepare(
                    "UPDATE transferencia_reservas
                        SET venta_id = ?, consumida_en = NOW()
                      WHERE id = ? AND negocio_id = ? AND venta_id IS NULL AND expira_en >= NOW()
                        AND ABS(monto - ?) < 0.005"
                );
                $stReserva->execute([$ventaId, $reservaToken, $negocioId, (float)($p['monto'] ?? 0)]);
                if ($stReserva->rowCount() > 0) {
                    $verificado = 1;
                    // El id de Mercado Pago queda como referencia (si el
                    // navegador no mandó una propia) -- trazabilidad real de
                    // CUÁL transferencia se usó, consultable después.
                    if ($referencia === null) {
                        $stMp = $pdo->prepare("SELECT mp_payment_id FROM transferencia_reservas WHERE id = ?");
                        $stMp->execute([$reservaToken]);
                        $referencia = (string)$stMp->fetchColumn();
                    }
                }
            }
            // Cobro con tarjeta (o efectivo, Etapa 2) por Mercado Pago Point
            // (ver web/CLAUDE.md, "Mercado Pago Point"): mismo criterio que la
            // transferencia de arriba -- 'orden_id' (opcional) es el id de
            // mp_point_orden que dejó 'punto_enviar_cobro'. Se consume ACÁ,
            // dentro de esta misma transacción, con un UPDATE condicionado a
            // estado='aprobada' + monto exacto -- nunca se confía en que el
            // navegador diga que aprobó.
            $ordenId = isset($p['orden_id']) ? (int)$p['orden_id'] : 0;
            if (in_array($medio, ['tarjeta', 'efectivo'], true) && $ordenId > 0) {
                if (\App\Models\MpPointOrden::consumir($pdo, $ordenId, $ventaId, $negocioId, (float)($p['monto'] ?? 0))) {
                    $verificado = 1;
                    $stOrden = $pdo->prepare("SELECT payment_id, terminal_id, condicion_tributaria FROM mp_point_orden WHERE id = ?");
                    $stOrden->execute([$ordenId]);
                    $filaOrden = $stOrden->fetch();
                    $mpTerminalId = $filaOrden['terminal_id'] ?? null;
                    // Manda la condición con que la máquina cobró, no la que diga el navegador.
                    $p['condicion_tributaria'] = $filaOrden['condicion_tributaria'] ?? $p['condicion_tributaria'] ?? null;
                    if ($referencia === null) {
                        $referencia = $filaOrden['payment_id'] ?? null;
                    }
                } elseif ($medio === 'efectivo') {
                    // El dinero YA está físicamente en la caja -- la venta en
                    // efectivo se registra igual aunque la orden no haya
                    // llegado a 'aprobada' (rechazada/revisar_medio/
                    // error_conexion/etc). Se deja un rastro trazable (sin
                    // inventar una verificación que no ocurrió) para que un
                    // admin pueda revisarla después contra Mercado Pago --
                    // nunca se bloquea el cobro en efectivo por esto.
                    \App\Models\MpPointOrden::vincularSinConsumir($pdo, $ordenId, $ventaId, $negocioId);
                }
                // Tarjeta: si no se pudo consumir (no aprobada, ya consumida,
                // monto distinto), la línea queda como tarjeta manual sin
                // marca de verificada -- nunca se vincula sin confirmar, a
                // diferencia de efectivo (ahí el pago ya ocurrió de verdad).
            }
            $condicionTributaria = isset($p['condicion_tributaria']) && $p['condicion_tributaria'] !== null
                ? (string)$p['condicion_tributaria'] : null;
            $stP->execute([$ventaId, $medio, (float)($p['monto'] ?? 0), $referencia, $verificado, $mpTerminalId, $condicionTributaria]);
        }

        // Descuenta el stock de lo vendido (solo si el negocio lleva control).
        // Fuera de cierre se saltan los productos que un conteo posterior a la
        // venta ya dejó en su cantidad real: descontarlos sería hacerlo dos veces.
        $omitirStock = $fueraDeCierre['omitir_stock'] ?? [];
        foreach ($lineas as $l) {
            if ($l['producto_id'] && in_array((int)$l['producto_id'], $omitirStock, true)) continue;
            mover_stock($pdo, $usuario, $negocioId, $l['producto_id'], -$l['cantidad'],
                        'venta', 'venta', $ventaId, 'Venta N° ' . $folio
                        . ($fueraDeCierre !== null ? ' (fuera de cierre, vendida el ' . date('d-m-Y H:i', $momento) . ')' : ''));
        }

        // La parte fiada se anota como deuda del cliente en el modulo Fiados.
        // Queda enlazada a la venta (venta_id) para poder revertirla al anular.
        if ($montoCredito > 0) {
            $pdo->prepare(
                "INSERT INTO fiados (cliente_id, fecha, monto, descripcion, venta_id)
                 VALUES (?, ?, ?, ?, ?)"
            )->execute([$clienteId, substr($fechaVenta, 0, 10), $montoCredito, 'Venta N° ' . $folio, $ventaId]);
        }

        if ($calc['diferencias']) {
            anotar_diferencias_venta($pdo, $uuid, $ventaId, $folio, $usuario, $sesion,
                $items, $pagos, $fechaVenta, $calc['diferencias']);
        }

        if ($propia) $pdo->commit();
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $st = $pdo->prepare("SELECT * FROM ventas WHERE id = ?");
    $st->execute([$ventaId]);
    return ['venta' => $st->fetch(), 'duplicada' => false];
}

/**
 * Deja en Auditoría → "Ventas por revisar" una venta YA registrada cuyo precio,
 * promoción o producto no coincide con el catálogo actual. Es solo un aviso: la
 * venta está cobrada y contabilizada con sus valores originales. Si no se puede
 * anotar, la venta se registra igual (el aviso nunca bloquea un cobro).
 */
function anotar_diferencias_venta(PDO $pdo, string $uuid, int $ventaId, int $folio, array $usuario,
                                  array $sesion, array $items, array $pagos, string $fecha, array $diferencias): void
{
    require_once __DIR__ . '/ui.php';   // clp()
    $etiquetas = ['precio' => 'cambió el precio', 'promocion' => 'cambió la promoción',
                  'eliminado' => 'producto eliminado', 'desactivado' => 'producto desactivado'];
    $partes = [];
    foreach ($diferencias as $d) {
        $partes[] = $d['producto'] . ': ' . ($etiquetas[$d['tipo']] ?? $d['tipo'])
                  . ($d['actual'] !== null ? ' (cobrado ' . clp($d['cobrado']) . ', actual ' . clp($d['actual']) . ')' : '');
    }
    try {
        $pdo->prepare(
            "INSERT INTO ventas_revision (uuid, negocio_id, usuario_id, vendedora_nombre, caja_sesion_id, motivo, payload, tipo, venta_id)
             VALUES (?,?,?,?,?,?,?,'diferencia',?)
             ON DUPLICATE KEY UPDATE uuid = uuid"
        )->execute([$uuid, (int)$sesion['negocio_id'], $usuario['id'] ?? null, $usuario['nombre'] ?? null, (int)$sesion['id'],
                    mb_substr('Venta N° ' . $folio . ' · ' . implode('; ', $partes), 0, 255),
                    json_encode(['uuid' => $uuid, 'items' => $items, 'pagos' => $pagos, 'creado_en' => $fecha,
                                 'diferencias' => $diferencias], JSON_UNESCAPED_UNICODE),
                    $ventaId]);
    } catch (PDOException $e) {
        error_log('No se pudo anotar la diferencia de la venta ' . $uuid . ': ' . $e->getMessage());
    }
}

/**
 * Anula una venta del turno abierto.
 *
 * Solo se pueden anular ventas de una caja TODAVÍA ABIERTA. Una vez cerrada,
 * su corte ya está registrado en Ingresos y anular reescribiría historia
 * contable: para eso corresponde una devolución, que saca la plata de la caja
 * de hoy. El mensaje de error se lo explica al usuario.
 *
 * Si la venta había generado un fiado, se elimina: el cliente nunca debió esa
 * plata. Queda el rastro en la auditoría.
 *
 * El arqueo se corrige solo, porque resumen_caja() solo cuenta las ventas
 * 'completada'.
 */
function anular_venta(PDO $pdo, array $usuario, int $ventaId, string $motivo): array
{
    $motivo = trim($motivo);
    if ($motivo === '') {
        throw new RuntimeException('Escribe el motivo de la anulación.');
    }

    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "SELECT v.*, s.estado AS estado_caja, s.usuario_apertura
               FROM ventas v
               LEFT JOIN caja_sesiones s ON s.id = v.caja_sesion_id
              WHERE v.id = ? FOR UPDATE"
        );
        $st->execute([$ventaId]);
        $v = $st->fetch();

        if (!$v) throw new RuntimeException('Esa venta ya no existe.');
        if ($v['estado'] === 'anulada') {
            throw new RuntimeException('Esa venta ya estaba anulada.');
        }
        if (($v['estado_caja'] ?? '') !== 'abierta') {
            throw new RuntimeException(
                'No se puede anular una venta de una caja ya cerrada: su corte ya quedó '
                . 'registrado. Para devolverle la plata al cliente, registra una salida '
                . 'de efectivo (F8) indicando la venta N° ' . $v['folio'] . '.'
            );
        }
        if (!puede_ver_negocio($usuario, (int)$v['negocio_id'])) {
            throw new RuntimeException('No tienes acceso a esa venta.');
        }

        // Revierte el fiado que hubiera generado esta venta.
        $fiado = 0.0;
        $stF = $pdo->prepare("SELECT COALESCE(SUM(monto),0) FROM fiados WHERE venta_id = ?");
        $stF->execute([$ventaId]);
        $fiado = (float)$stF->fetchColumn();
        if ($fiado > 0) {
            $pdo->prepare("DELETE FROM fiados WHERE venta_id = ?")->execute([$ventaId]);
        }

        // Devuelve al stock lo que la venta habia descontado. Los articulos que
        // ya se hubieran devuelto sueltos (ver devolver_articulo_venta) se
        // saltan: su stock ya volvio en ese momento, re-sumarlo lo duplicaria.
        foreach (items_de_venta($pdo, $ventaId) as $i) {
            if ($i['devuelto_en'] !== null) continue;
            mover_stock($pdo, $usuario, (int)$v['negocio_id'], $i['producto_id'],
                        (float)$i['cantidad'], 'devolucion', 'venta', $ventaId,
                        'Anulacion de la venta N° ' . $v['folio']);
        }

        $pdo->prepare(
            "UPDATE ventas SET estado='anulada', anulada_en=NOW(), anulada_por=?,
                    motivo_anulacion=? WHERE id=?"
        )->execute([$usuario['id'] ?? null, mb_substr($motivo, 0, 255), $ventaId]);

        // Verificación de transferencias (Mercado Pago, ver web/CLAUDE.md):
        // si esta venta tenía una transferencia verificada, se libera la
        // reserva (vuelve a quedar disponible) -- así, si la vendedora se
        // equivocó de carrito y anula, la MISMA transferencia real se puede
        // verificar de nuevo contra la venta correcta, en vez de quedar
        // bloqueada hasta que venza sola.
        // "expira_en" se adelanta al pasado a propósito: una reserva recién
        // liberada debe quedar disponible DE INMEDIATO para la venta
        // correcta, no esperar a que venza sola -- TransferenciaReserva::
        // intentarReservar() (al verificar una nueva venta) solo borra filas
        // sin consumir que ya vencieron, así que esto es lo que hace que la
        // limpieza la encuentre y la reemplace en el próximo intento.
        $pdo->prepare(
            "UPDATE transferencia_reservas
                SET venta_id = NULL, consumida_en = NULL, expira_en = DATE_SUB(NOW(), INTERVAL 1 SECOND)
              WHERE venta_id = ?"
        )->execute([$ventaId]);

        // Mercado Pago Point (ver web/CLAUDE.md, "Mercado Pago Point"): mismo
        // criterio que arriba, pero SIN cancelar ni reembolsar nada en
        // Mercado Pago -- el dinero ya se cobró de verdad en la terminal.
        // Anular una venta en Minimark nunca dispara una devolución real
        // (pedido explícito del dueño); solo se libera el vínculo local, por
        // si la vendedora se equivocó de carrito y la venta correcta necesita
        // asociarse a esa misma orden después.
        $pdo->prepare(
            "UPDATE mp_point_orden SET venta_id = NULL, consumida_en = NULL WHERE venta_id = ?"
        )->execute([$ventaId]);

        if ($propia) $pdo->commit();
        return ['venta' => $v, 'fiado_revertido' => $fiado];
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Líneas de una venta. */
function items_de_venta(PDO $pdo, int $ventaId): array
{
    $st = $pdo->prepare("SELECT * FROM venta_items WHERE venta_id = ? ORDER BY id");
    $st->execute([$ventaId]);
    return $st->fetchAll();
}

/** Pagos de una venta. */
function pagos_de_venta(PDO $pdo, int $ventaId): array
{
    $st = $pdo->prepare("SELECT * FROM venta_pagos WHERE venta_id = ? ORDER BY id");
    $st->execute([$ventaId]);
    return $st->fetchAll();
}

/**
 * Ventas de un día completo del negocio (pantalla "Ventas del día"): de
 * CUALQUIER vendedora y CUALQUIER caja, no solo el turno actual — a
 * diferencia de ultima_venta_del_turno()/resumen_caja(), que sí se acotan al
 * turno. El "Artículos" y el "Total" ya reflejan las devoluciones parciales
 * (ver devolver_articulo_venta): son el saldo vigente de la venta, no el
 * original. Usa el rango de fecha (no DATE(v.fecha)=?) para aprovechar el
 * índice idx_venta_negocio_fecha.
 */
function ventas_del_dia(PDO $pdo, int $negocioId, string $fecha, int $limite = 300): array
{
    $st = $pdo->prepare(
        "SELECT v.id, v.folio, v.total, v.fecha, v.estado, v.motivo_anulacion,
                u.nombre AS vendedor,
                (SELECT COUNT(*) FROM venta_items i
                  WHERE i.venta_id = v.id AND i.devuelto_en IS NULL) AS n_items,
                s.estado AS estado_caja
           FROM ventas v
           LEFT JOIN usuarios u       ON u.id = v.usuario_id
           LEFT JOIN caja_sesiones s  ON s.id = v.caja_sesion_id
          WHERE v.negocio_id = ? AND v.fecha >= ? AND v.fecha < ? + INTERVAL 1 DAY
          ORDER BY v.id DESC
          LIMIT " . (int)$limite
    );
    $st->execute([$negocioId, $fecha, $fecha]);
    return $st->fetchAll();
}

/**
 * Detalle completo de una venta (panel derecho de "Ventas del día"): sus
 * artículos (items_de_venta, incluye los ya devueltos, marcados) y sus pagos
 * (pagos_de_venta). Null si no existe o no es de ese negocio.
 */
function venta_detalle(PDO $pdo, int $negocioId, int $ventaId): ?array
{
    $st = $pdo->prepare(
        "SELECT v.*, u.nombre AS vendedor, s.estado AS estado_caja
           FROM ventas v
           LEFT JOIN usuarios u      ON u.id = v.usuario_id
           LEFT JOIN caja_sesiones s ON s.id = v.caja_sesion_id
          WHERE v.id = ? AND v.negocio_id = ?"
    );
    $st->execute([$ventaId, $negocioId]);
    $v = $st->fetch();
    if (!$v) return null;
    $v['items'] = items_de_venta($pdo, $ventaId);
    $v['pagos'] = pagos_de_venta($pdo, $ventaId);
    return $v;
}

/**
 * Devuelve UN artículo suelto de una venta (no la venta completa — para eso
 * está anular_venta()). Pensado para corregir un error puntual ("se cobró un
 * producto de más") sin anular todo el ticket.
 *
 * Reglas (ver análisis con el dueño antes de programar esto):
 *  - La caja de esa venta debe seguir ABIERTA (mismo motivo que anular_venta:
 *    una vez cerrada, su corte ya está en Ingresos).
 *  - La venta debe tener un ÚNICO medio de pago: si fue mixta o repartida
 *    entre varios medios, no hay forma no ambigua de decidir de cuál se
 *    descuenta el artículo devuelto — para esos casos se usa "Cancelar venta"
 *    completa en vez de un artículo suelto.
 *  - No se puede devolver el ÚLTIMO artículo que le queda a la venta: eso es,
 *    en los hechos, anular la venta completa — se pide usar ese botón.
 *
 * Devuelve el stock de ese producto, resta su importe del total/subtotal de
 * la venta, y ajusta el único pago que tenía (le quita la deuda al cliente si
 * era fiado; si no, reduce el monto de ese medio). Queda marcado con
 * devuelto_en/devuelto_por — items_de_venta() lo sigue devolviendo (para que
 * el detalle lo muestre tachado), pero anular_venta() ya sabe saltarlo.
 */
function devolver_articulo_venta(PDO $pdo, array $usuario, int $itemId): array
{
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "SELECT i.*, v.folio, v.negocio_id, v.estado AS estado_venta,
                    s.estado AS estado_caja
               FROM venta_items i
               JOIN ventas v             ON v.id = i.venta_id
               LEFT JOIN caja_sesiones s ON s.id = v.caja_sesion_id
              WHERE i.id = ? FOR UPDATE"
        );
        $st->execute([$itemId]);
        $i = $st->fetch();

        if (!$i) throw new RuntimeException('Ese artículo ya no existe.');
        if (!puede_ver_negocio($usuario, (int)$i['negocio_id'])) {
            throw new RuntimeException('No tienes acceso a esa venta.');
        }
        if ($i['estado_venta'] === 'anulada') {
            throw new RuntimeException('Esa venta ya está anulada.');
        }
        if ($i['devuelto_en'] !== null) {
            throw new RuntimeException('Ese artículo ya había sido devuelto.');
        }
        if (($i['estado_caja'] ?? '') !== 'abierta') {
            throw new RuntimeException(
                'No se puede devolver un artículo de una venta de una caja ya cerrada: '
                . 'su corte ya quedó registrado. Para devolverle la plata al cliente, '
                . 'registra una salida de efectivo (F8) indicando la venta N° ' . $i['folio'] . '.'
            );
        }

        $pagos = pagos_de_venta($pdo, (int)$i['venta_id']);
        if (count($pagos) !== 1) {
            throw new RuntimeException(
                'Esta venta tiene más de un medio de pago: usa "Cancelar venta" completa.'
            );
        }

        $stRestantes = $pdo->prepare(
            "SELECT COUNT(*) FROM venta_items WHERE venta_id = ? AND devuelto_en IS NULL"
        );
        $stRestantes->execute([$i['venta_id']]);
        if ((int)$stRestantes->fetchColumn() <= 1) {
            throw new RuntimeException(
                'Es el único artículo que queda en la venta: usa "Cancelar venta" completa.'
            );
        }

        // Devuelve el stock de este producto (mismo patrón que anular_venta()).
        mover_stock($pdo, $usuario, (int)$i['negocio_id'], $i['producto_id'],
                    (float)$i['cantidad'], 'devolucion', 'venta', (int)$i['venta_id'],
                    'Devolución del artículo "' . $i['nombre'] . '" de la venta N° ' . $i['folio']);

        // Ajusta los totales de la venta: el nuevo total sigue siendo
        // subtotal - descuento_total, solo que con esta línea afuera.
        $montoLinea = (float)$i['total'];
        $pdo->prepare(
            "UPDATE ventas
                SET subtotal = subtotal - ?,
                    descuento_total = descuento_total - ?,
                    total = total - ?,
                    costo_total = CASE WHEN costo_total IS NOT NULL
                                       THEN GREATEST(costo_total - ?, 0) ELSE NULL END
              WHERE id = ?"
        )->execute([
            (float)$i['cantidad'] * (float)$i['precio_unitario'],
            (float)$i['descuento'],
            $montoLinea,
            $i['costo_unitario'] !== null ? (float)$i['costo_unitario'] * (float)$i['cantidad'] : 0,
            $i['venta_id'],
        ]);

        // Ajusta el único pago que tenía: si era fiado, le quita esa plata de
        // la deuda al cliente (igual que anular_venta(), pero solo esta
        // porción); si no, reduce el monto de ese medio.
        if ($pagos[0]['medio'] === 'credito') {
            $pdo->prepare("UPDATE fiados SET monto = monto - ? WHERE venta_id = ?")
                ->execute([$montoLinea, $i['venta_id']]);
        }
        $pdo->prepare("UPDATE venta_pagos SET monto = monto - ? WHERE id = ?")
            ->execute([$montoLinea, $pagos[0]['id']]);

        $pdo->prepare(
            "UPDATE venta_items SET devuelto_en = NOW(), devuelto_por = ? WHERE id = ?"
        )->execute([$usuario['id'] ?? null, $itemId]);

        if ($propia) $pdo->commit();
        return ['folio' => (int)$i['folio'], 'nombre' => $i['nombre'], 'monto' => $montoLinea];
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Última venta del turno (para el panel "Total / Pagó con / Cambio"). */
function ultima_venta_del_turno(PDO $pdo, int $sesionId): ?array
{
    $st = $pdo->prepare(
        "SELECT * FROM ventas WHERE caja_sesion_id = ? AND estado = 'completada'
          ORDER BY id DESC LIMIT 1"
    );
    $st->execute([$sesionId]);
    return $st->fetch() ?: null;
}

// ===================== Ventas en espera (tickets aparcados) =====================

/** Tickets en espera del turno, en su posición fija de pestaña (no por id). */
function listar_espera(PDO $pdo, int $sesionId): array
{
    $st = $pdo->prepare(
        "SELECT * FROM ventas_espera WHERE caja_sesion_id = ? ORDER BY orden, id"
    );
    $st->execute([$sesionId]);
    return $st->fetchAll();
}

/** Ticket en espera ya guardado con ese uuid, o null. Base de la idempotencia. */
function espera_por_uuid(PDO $pdo, string $uuid): ?array
{
    $st = $pdo->prepare("SELECT * FROM ventas_espera WHERE uuid = ?");
    $st->execute([$uuid]);
    return $st->fetch() ?: null;
}

/**
 * Aparca un carrito y devuelve el ticket guardado.
 *
 * IDEMPOTENTE si se pasa $uuid (mismo patrón que registrar_venta): un
 * reintento con el mismo uuid —por ejemplo, la conexión se cae justo
 * después de que el servidor ya alcanzó a guardar— devuelve el ticket ya
 * existente en vez de duplicarlo. Así, cambiar de pestaña (que aparca el
 * carrito activo antes de abrir el siguiente) nunca puede dejar dos
 * tickets con la misma venta.
 *
 * $orden es la posición de pestaña que el navegador ya le tenía asignada a
 * este ticket (se mantiene fija aunque pase de activo a pendiente, como una
 * pestaña de navegador). Si no llega ninguna -- caso de respaldo -- se
 * calcula el siguiente lugar libre del turno, para que el ticket quede al
 * final en vez de pisar la posición de otro.
 */
function guardar_espera(PDO $pdo, array $usuario, array $sesion, array $items,
                        string $etiqueta, float $total, ?string $uuid = null, ?int $orden = null): array
{
    if ($uuid !== null && ($previa = espera_por_uuid($pdo, $uuid))) {
        return ['id' => (int)$previa['id'], 'numero' => (int)$previa['numero'],
                'etiqueta' => $previa['etiqueta'], 'total_estimado' => (float)$previa['total_estimado'],
                'orden' => (int)$previa['orden'], 'duplicada' => true];
    }
    if (!$items) throw new RuntimeException('No hay nada que dejar en espera.');
    $uuid = $uuid ?? uuid4();
    try {
        $st = $pdo->prepare("SELECT COALESCE(MAX(numero),0)+1 FROM ventas_espera WHERE caja_sesion_id = ?");
        $st->execute([(int)$sesion['id']]);
        $numero = (int)$st->fetchColumn();

        if ($orden === null) {
            // La posición 0 está reservada para el ticket en blanco (nunca
            // tiene fila en esta tabla, vive solo en el navegador): un
            // ticket que recién se vuelve pendiente de verdad siempre
            // arranca como mínimo en la 1, acumulándose hacia la derecha.
            $st = $pdo->prepare("SELECT GREATEST(1, COALESCE(MAX(orden),0)+1) FROM ventas_espera WHERE caja_sesion_id = ?");
            $st->execute([(int)$sesion['id']]);
            $orden = (int)$st->fetchColumn();
        }

        $st = $pdo->prepare(
            "INSERT INTO ventas_espera (uuid, negocio_id, caja_sesion_id, usuario_id,
                                        numero, orden, etiqueta, items, total_estimado)
             VALUES (?,?,?,?,?,?,?,?,?)"
        );
        $st->execute([$uuid, (int)$sesion['negocio_id'], (int)$sesion['id'], $usuario['id'] ?? null,
                      $numero, $orden, ($etiqueta !== '' ? substr($etiqueta, 0, 80) : null),
                      json_encode($items, JSON_UNESCAPED_UNICODE), $total]);

        return ['id' => (int)$pdo->lastInsertId(), 'numero' => $numero,
                'etiqueta' => $etiqueta, 'total_estimado' => $total, 'orden' => $orden, 'duplicada' => false];
    } catch (PDOException $e) {
        // 23000 = clave duplicada: un reintento casi simultáneo con el mismo
        // uuid ya alcanzó a guardar el ticket. Idempotencia, no un error.
        if ($e->getCode() !== '23000' || ($previa = espera_por_uuid($pdo, $uuid)) === null) throw $e;
        return ['id' => (int)$previa['id'], 'numero' => (int)$previa['numero'],
                'etiqueta' => $previa['etiqueta'], 'total_estimado' => (float)$previa['total_estimado'],
                'orden' => (int)$previa['orden'], 'duplicada' => true];
    }
}

/** Recupera un ticket en espera y lo borra (pasa a ser el carrito activo). */
function tomar_espera(PDO $pdo, int $sesionId, int $esperaId): array
{
    $st = $pdo->prepare("SELECT * FROM ventas_espera WHERE id = ? AND caja_sesion_id = ?");
    $st->execute([$esperaId, $sesionId]);
    $t = $st->fetch();
    if (!$t) throw new RuntimeException('Ese ticket en espera ya no existe.');
    $pdo->prepare("DELETE FROM ventas_espera WHERE id = ?")->execute([$esperaId]);
    return ['items' => json_decode((string)$t['items'], true) ?: [],
            'etiqueta' => $t['etiqueta'], 'numero' => (int)$t['numero'], 'orden' => (int)$t['orden']];
}

/** Descarta un ticket en espera sin cobrarlo. Devuelve su descripción. */
function descartar_espera(PDO $pdo, int $sesionId, int $esperaId): string
{
    $st = $pdo->prepare("SELECT * FROM ventas_espera WHERE id = ? AND caja_sesion_id = ?");
    $st->execute([$esperaId, $sesionId]);
    $t = $st->fetch();
    if (!$t) throw new RuntimeException('Ese ticket en espera ya no existe.');
    $pdo->prepare("DELETE FROM ventas_espera WHERE id = ?")->execute([$esperaId]);
    return ($t['etiqueta'] ?: 'Ticket ' . $t['numero']) . ' por ' . clp($t['total_estimado']);
}

/** Turnos ya cerrados de los negocios dados (historial). */
/**
 * Turnos cerrados de los negocios dados. $usuarioId acota el historial a los
 * turnos de ESE usuario (una vendedora solo ve los suyos); null (el admin)
 * trae los de todos — mismo criterio que ya usa sesiones_abiertas() para
 * "Cajas abiertas de otros".
 */
function sesiones_cerradas(PDO $pdo, array $idsNegocios, int $limite = 30, ?int $usuarioId = null): array
{
    if (!$idsNegocios) return [];
    $ph = implode(',', array_fill(0, count($idsNegocios), '?'));
    $condUsuario = $usuarioId !== null ? 'AND s.usuario_apertura = ?' : '';
    $st = $pdo->prepare(
        "SELECT s.*, n.nombre AS negocio_nombre, u.nombre AS cajero
           FROM caja_sesiones s
           JOIN negocios n ON n.id = s.negocio_id
           LEFT JOIN usuarios u ON u.id = s.usuario_apertura
          WHERE s.estado = 'cerrada' AND s.negocio_id IN ($ph) $condUsuario
          ORDER BY s.cerrado_en DESC
          LIMIT " . (int)$limite
    );
    $st->execute($usuarioId !== null ? [...$idsNegocios, $usuarioId] : $idsNegocios);
    return $st->fetchAll();
}
