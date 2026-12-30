<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Ventas que necesitan que un administrador las mire (tabla `ventas_revision`,
 * Configuración → Auditoría → "Ventas por revisar"). Hay de dos tipos:
 *
 *  - 'bloqueada':  la venta se cobró, llegó al servidor y NO se pudo registrar
 *                  (caja original cerrada, datos que no cuadran, etc.). Queda
 *                  resguardada completa. Se resuelve con reintentar() (caja aún
 *                  abierta), VentaFueraCierre::regularizar() (caja cerrada) o
 *                  descartar().
 *  - 'diferencia': la venta SÍ está registrada (venta_id), pero el precio, la
 *                  promoción o el producto cambiaron desde que se cobró. Es solo
 *                  informativa: se resuelve con marcarRevisada().
 *
 * Nada se borra de esta tabla: cada fila conserva su contenido original y quién
 * la resolvió, con los nombres copiados por si esa cuenta se elimina después. Ver web/CLAUDE.md "Protección de las ventas pendientes".
 */
final class VentaRevision
{
    /** Para el contador rojo del menú lateral (Fase 6 más abajo). */
    public static function contarPendientes(): int
    {
        return (int)Database::valor("SELECT COUNT(*) FROM ventas_revision WHERE estado = 'pendiente'");
    }

    public static function porUuid(string $uuid): ?array
    {
        return Database::uno('SELECT * FROM ventas_revision WHERE uuid = ?', [$uuid]);
    }

    /**
     * Resguarda completa una venta que no se pudo registrar. Idempotente por
     * uuid. Los ids que reclama el dispositivo se guardan solo si existen (si
     * no, la base de datos rechazaría la fila y la venta quedaría sin
     * resguardo); el contenido original va íntegro en `payload`.
     */
    public static function guardar(string $uuid, array $datos, string $motivo, int $negocioId): void
    {
        unset($datos['_token'], $datos['resguardar'], $datos['diferida']);
        Database::consultar(
            "INSERT INTO ventas_revision
               (uuid, negocio_id, usuario_id, vendedora_nombre, caja_sesion_id, instalacion_id, motivo, payload, tipo)
             VALUES (?, (SELECT id FROM negocios WHERE id = ?), (SELECT id FROM usuarios WHERE id = ?),
                     (SELECT nombre FROM usuarios WHERE id = ?),
                     (SELECT id FROM caja_sesiones WHERE id = ?), ?, ?, ?, 'bloqueada')
             ON DUPLICATE KEY UPDATE uuid = VALUES(uuid)",
            [$uuid, $negocioId, (int)($datos['usuario_id'] ?? 0), (int)($datos['usuario_id'] ?? 0), (int)($datos['caja_sesion_id'] ?? 0),
             mb_substr(trim((string)($datos['instalacion_id'] ?? '')), 0, 36) ?: null,
             mb_substr($motivo, 0, 255), json_encode($datos, JSON_UNESCAPED_UNICODE)]
        );
    }

    /** Ventas bloqueadas de un turno que siguen sin resolver (cierre de caja). */
    public static function bloqueadasDeCaja(int $sesionId): array
    {
        return self::resumir(Database::todos(
            "SELECT * FROM ventas_revision
              WHERE caja_sesion_id = ? AND estado = 'pendiente' AND tipo = 'bloqueada' ORDER BY id",
            [$sesionId]
        ));
    }

    /** Lo mismo, a partir del corte que generó ese turno (detalle del corte). */
    public static function bloqueadasDeCorte(int $corteId): array
    {
        $sesionId = (int)Database::valor('SELECT id FROM caja_sesiones WHERE corte_id = ? LIMIT 1', [$corteId]);
        return $sesionId ? self::bloqueadasDeCaja($sesionId) : [];
    }

    /** Las bloqueadas de una vendedora en un negocio (null = de todas: admin). */
    public static function bloqueadasDe(int $negocioId, ?int $usuarioId): array
    {
        return self::resumir(Database::todos(
            "SELECT * FROM ventas_revision
              WHERE negocio_id = ? AND estado = 'pendiente' AND tipo = 'bloqueada'"
            . ($usuarioId !== null ? ' AND usuario_id = ?' : '') . ' ORDER BY id DESC LIMIT 50',
            $usuarioId !== null ? [$negocioId, $usuarioId] : [$negocioId]
        ));
    }

    public static function contarBloqueadas(int $negocioId, ?int $usuarioId): int
    {
        return (int)Database::valor(
            "SELECT COUNT(*) FROM ventas_revision
              WHERE negocio_id = ? AND estado = 'pendiente' AND tipo = 'bloqueada'"
            . ($usuarioId !== null ? ' AND usuario_id = ?' : ''),
            $usuarioId !== null ? [$negocioId, $usuarioId] : [$negocioId]
        );
    }

    /** Lo mínimo para mostrarlas en el POS o en Caja. */
    private static function resumir(array $filas): array
    {
        return array_map(function (array $f): array {
            $p = json_decode((string)$f['payload'], true) ?: [];
            $total = 0.0;
            foreach ((array)($p['pagos'] ?? []) as $pg) $total += (float)($pg['monto'] ?? 0);
            $ts = strtotime((string)($p['creado_en'] ?? '')) ?: strtotime((string)$f['creado_en']);
            return ['id' => (int)$f['id'], 'cuando' => date('d/m H:i', $ts), 'total' => $total,
                    'productos' => count((array)($p['items'] ?? [])), 'motivo' => $f['motivo']];
        }, $filas);
    }

    /**
     * Vuelve a intentar registrar una venta resguardada, con las MISMAS reglas
     * del cobro normal, a nombre de la vendedora y la caja originales, con su
     * fecha, precios y descuentos originales.
     *
     * Seguro ante doble clic y ante un reintento de la propia caja: bloquea la
     * fila, y el uuid de la venta es único -- si ya estaba registrada, solo se
     * marca como resuelta. Solo funciona si la caja original SIGUE ABIERTA: con
     * la caja cerrada su corte ya se generó y registrarla descuadraría Ingresos.
     *
     * Devuelve la venta. Si no se puede, anota el intento y lanza
     * RuntimeException con la explicación.
     */
    public static function reintentar(int $id, array $admin): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $f = Database::uno('SELECT * FROM ventas_revision WHERE id = ? FOR UPDATE', [$id]);
            if (!$f || $f['estado'] !== 'pendiente' || $f['tipo'] !== 'bloqueada') {
                throw new \RuntimeException('Esa venta ya no está pendiente.');
            }
            $datos = json_decode((string)$f['payload'], true);
            if (!is_array($datos)) throw new \RuntimeException('Los datos guardados de esta venta no se pueden leer.');

            $venta = Venta::porUuid((string)$f['uuid']);
            if (!$venta) {
                // Aquí decide una persona: se acepta que falte el identificador de
                // instalación (ventas en cola de versiones antiguas).
                $a = Venta::atribuir($datos, false);
                if ($a['motivo'] !== null) throw new \RuntimeException($a['motivo']);
                VentaFueraCierre::exigirPagosLibres($datos, (int)$a['sesion']['negocio_id']);
                $c = Venta::prepararCobro($datos, $a['sesion'], true);
                $venta = Venta::registrar($a['usuario'], $a['sesion'], (string)$f['uuid'], $c['items'], $c['pagos'],
                    $c['pago_con'], 'offline', '', $c['cliente_id'],
                    trim((string)($datos['creado_en'] ?? '')) ?: $f['creado_en'], true)['venta'];
            }
            Database::consultar(
                "UPDATE ventas_revision
                    SET estado = 'registrada', venta_id = ?, resuelto_en = NOW(), resuelto_por = ?, responsable_nombre = ?,
                        intentos = intentos + 1, ultimo_intento_en = NOW(), ultimo_error = NULL
                  WHERE id = ?",
                [(int)$venta['id'], (int)$admin['id'], $admin['nombre'] ?? null, $id]
            );
            $pdo->commit();
            return $venta;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw new \RuntimeException(self::anotarFallo($id, $e));
        }
    }

    /** Anota un intento fallido y devuelve la explicación que se le puede mostrar a una persona. */
    public static function anotarFallo(int $id, \Throwable $e): string
    {
        $mensaje = $e instanceof \RuntimeException && !($e instanceof \PDOException)
            ? $e->getMessage() : 'Error interno al registrar la venta.';
        if ($mensaje !== $e->getMessage()) error_log('Venta en revisión #' . $id . ': ' . $e->getMessage());
        Database::consultar(
            "UPDATE ventas_revision
                SET intentos = intentos + 1, ultimo_intento_en = NOW(), ultimo_error = ?
              WHERE id = ? AND estado = 'pendiente'",
            [mb_substr($mensaje, 0, 255), $id]
        );
        return $mensaje;
    }

    /** Cierra un aviso de diferencia (la venta ya estaba registrada). */
    public static function marcarRevisada(int $id, int $adminId): bool
    {
        return Database::consultar(
            "UPDATE ventas_revision SET estado = 'revisada', resuelto_en = NOW(), resuelto_por = ?,
                    responsable_nombre = (SELECT nombre FROM usuarios WHERE id = ?)
              WHERE id = ? AND estado = 'pendiente' AND tipo = 'diferencia'",
            [$adminId, $adminId, $id]
        ) > 0;
    }

    private static function condicion(array $f): array
    {
        $where = ['1=1'];
        $args = [];
        if (!empty($f['negocio'])) {
            $where[] = 'vr.negocio_id = ?';
            $args[] = (int)$f['negocio'];
        }
        if (($f['estado'] ?? '') === 'fuera_cierre') {
            $where[] = 'EXISTS (SELECT 1 FROM ventas_fuera_cierre x WHERE x.venta_id = vr.venta_id)';
        } elseif (!empty($f['estado'])) {
            $where[] = 'vr.estado = ?';
            $args[] = $f['estado'];
        }
        if (!empty($f['desde'])) {
            $where[] = 'DATE(vr.creado_en) >= ?';
            $args[] = $f['desde'];
        }
        if (!empty($f['hasta'])) {
            $where[] = 'DATE(vr.creado_en) <= ?';
            $args[] = $f['hasta'];
        }
        return [implode(' AND ', $where), $args];
    }

    /** $f: negocio?, estado?, desde?, hasta?. Pendientes primero, luego más recientes. */
    public static function listado(array $f, int $pagina, int $porPag): array
    {
        [$where, $args] = self::condicion($f);
        $off = ($pagina - 1) * $porPag;
        return Database::todos(
            "SELECT vr.*, n.nombre AS negocio_nombre, COALESCE(u.nombre, vr.vendedora_nombre) AS usuario_nombre,
                    cs.caja AS caja_nombre, cs.estado AS caja_estado, COALESCE(vr.responsable_nombre, ru.nombre) AS resuelto_por_nombre,
                    fc.regularizada_en, fc.conciliacion, fc.corte_id AS fc_corte_id, fc.inventario_omitido,
                    v.folio AS venta_folio
               FROM ventas_revision vr
               LEFT JOIN negocios n ON n.id = vr.negocio_id
               LEFT JOIN usuarios u ON u.id = vr.usuario_id
               LEFT JOIN caja_sesiones cs ON cs.id = vr.caja_sesion_id
               LEFT JOIN usuarios ru ON ru.id = vr.resuelto_por
               LEFT JOIN ventas v ON v.id = vr.venta_id
               LEFT JOIN ventas_fuera_cierre fc ON fc.venta_id = vr.venta_id
              WHERE $where
              ORDER BY (vr.estado = 'pendiente') DESC, vr.creado_en DESC
              LIMIT $porPag OFFSET $off",
            $args
        );
    }

    public static function contarListado(array $f): int
    {
        [$where, $args] = self::condicion($f);
        return (int)Database::valor("SELECT COUNT(*) FROM ventas_revision vr WHERE $where", $args);
    }

    public static function porId(int $id): ?array
    {
        return Database::uno(
            "SELECT vr.*, n.nombre AS negocio_nombre, COALESCE(u.nombre, vr.vendedora_nombre) AS usuario_nombre,
                    cs.caja AS caja_nombre, cs.estado AS caja_estado, COALESCE(vr.responsable_nombre, ru.nombre) AS resuelto_por_nombre,
                    fc.regularizada_en, fc.conciliacion, fc.corte_id AS fc_corte_id, fc.inventario_omitido,
                    v.folio AS venta_folio
               FROM ventas_revision vr
               LEFT JOIN negocios n ON n.id = vr.negocio_id
               LEFT JOIN usuarios u ON u.id = vr.usuario_id
               LEFT JOIN caja_sesiones cs ON cs.id = vr.caja_sesion_id
               LEFT JOIN usuarios ru ON ru.id = vr.resuelto_por
               LEFT JOIN ventas v ON v.id = vr.venta_id
               LEFT JOIN ventas_fuera_cierre fc ON fc.venta_id = vr.venta_id
              WHERE vr.id = ?",
            [$id]
        );
    }

    /** Negocios que aparecen en ventas_revision (para el filtro). */
    public static function negociosUsados(): array
    {
        return Database::todos(
            "SELECT DISTINCT n.id, n.nombre
               FROM ventas_revision vr JOIN negocios n ON n.id = vr.negocio_id
              ORDER BY n.nombre"
        );
    }

    /**
     * Descarta una venta bloqueada (duplicada, de prueba, ya registrada a mano).
     * NO la borra: queda para siempre en el listado con su contenido, el motivo,
     * la fecha y el responsable.
     * Exige que SIGA pendiente
     * (`AND estado = 'pendiente'` en el WHERE): evita descartarla dos veces
     * y, si alguna vez se agrega una reactivación, nunca pisa en silencio
     * una fila ya resuelta. Devuelve false si no había ninguna fila
     * pendiente con ese id (ya se había descartado, o no existe).
     */
    public static function descartar(int $id, int $adminId, string $motivoDescarte, string $observaciones): bool
    {
        $filas = Database::consultar(
            "UPDATE ventas_revision
                SET estado = 'descartada', resuelto_en = NOW(), resuelto_por = ?,
                    responsable_nombre = (SELECT nombre FROM usuarios WHERE id = ?),
                    motivo_descarte = ?, observaciones = ?
              WHERE id = ? AND estado = 'pendiente' AND tipo = 'bloqueada'",
            [$adminId, $adminId, $motivoDescarte, ($observaciones !== '' ? $observaciones : null), $id]
        );
        return $filas > 0;
    }
}
