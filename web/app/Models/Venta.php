<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Ventas del POS. Corte 2a de la Fase 6: solo lo que necesita la PANTALLA
 * de venta para dibujarse (tickets en espera, última venta, historial del
 * turno). El resto de las funciones de venta (cobrar, anular, etc.) se
 * agrega en el corte 2b, cuando le toque a pos_api.php — mismo criterio que
 * CajaSesion: envoltorio sobre lib/pos.php, no una reimplementación (ver
 * web/docs/bitacora-migracion.md).
 */
final class Venta
{
    private static function cargar(): void
    {
        require_once dirname(__DIR__, 2) . '/lib/pos.php';
    }

    public static function listarEspera(int $sesionId): array
    {
        self::cargar();
        return \listar_espera(Database::pdo(), $sesionId);
    }

    public static function ultimaDelTurno(int $sesionId): ?array
    {
        self::cargar();
        return \ultima_venta_del_turno(Database::pdo(), $sesionId);
    }

    public static function delDia(int $negocioId, string $fecha, int $limite = 300): array
    {
        self::cargar();
        return \ventas_del_dia(Database::pdo(), $negocioId, $fecha, $limite);
    }

    public static function detalle(int $negocioId, int $ventaId): ?array
    {
        self::cargar();
        $pdo = Database::pdo();
        $v = \venta_detalle($pdo, $negocioId, $ventaId);
        if ($v === null) return null;

        // Solo lectura, para mostrar a quién se le fió ("Fiado (Juan Pérez)").
        // ventas.cliente_id solo se guarda cuando hubo parte a crédito.
        $v['cliente_nombre'] = null;
        if (!empty($v['cliente_id'])) {
            $st = $pdo->prepare(
                "SELECT TRIM(CONCAT(nombre, ' ', COALESCE(apellido, ''))) AS nombre
                   FROM clientes WHERE id = ? AND negocio_id = ?"
            );
            $st->execute([(int)$v['cliente_id'], $negocioId]);
            $nombre = $st->fetchColumn();
            $v['cliente_nombre'] = $nombre !== false && $nombre !== '' ? (string)$nombre : null;
        }
        return $v;
    }

    // ---------- Corte 2b: lo que necesita pos_api.php ----------

    public static function firmaCatalogo(): string
    {
        self::cargar();
        return \firma_catalogo(Database::pdo());
    }

    /** Catálogo para la copia local de la caja (sin costos ni proveedores). */
    public static function catalogoParaPos(): array
    {
        self::cargar();
        return \catalogo_para_pos(Database::pdo());
    }

    public static function buscarProducto(string $termino, int $limite = 20): array
    {
        self::cargar();
        return \buscar_producto_pos(Database::pdo(), $termino, $limite);
    }

    public static function clientesParaFiar(int $negocioId): array
    {
        self::cargar();
        return \clientes_para_pos(Database::pdo(), $negocioId);
    }

    /** ¿El negocio tiene al menos un cliente de fiado? (mostrar/ocultar el medio "Fiado" en Cobrar) */
    public static function hayClientesFiado(int $negocioId): bool
    {
        self::cargar();
        return \hay_clientes_fiado(Database::pdo(), $negocioId);
    }

    public static function registrar(
        array $usuario, array $sesion, string $uuid, array $items, array $pagos,
        ?float $pagoCon, string $origen, string $nota, ?int $clienteId,
        ?string $fechaOriginal = null, bool $diferida = false, ?array $fueraDeCierre = null
    ): array {
        self::cargar();
        return \registrar_venta(Database::pdo(), $usuario, $sesion, $uuid, $items, $pagos,
            $pagoCon, $origen, $nota, $clienteId, $fechaOriginal, $diferida, $fueraDeCierre);
    }

    public static function porUuid(string $uuid): ?array
    {
        self::cargar();
        return \venta_por_uuid(Database::pdo(), $uuid);
    }

    /** Total con que se registró (cuenta también los artículos devueltos después). */
    public static function totalOriginal(int $ventaId): float
    {
        self::cargar();
        return \total_original_venta(Database::pdo(), $ventaId);
    }

    /**
     * Valida lo que mandó la caja y devuelve los pagos listos para registrar().
     * La usan el cobro normal y el reintento desde Auditoría, para que las dos
     * vías apliquen exactamente las mismas reglas. Lanza RuntimeException con un
     * mensaje para la vendedora si algo no cuadra.
     *
     * @return array{items: array, pagos: array, pago_con: ?float, cliente_id: ?int}
     */
    public static function prepararCobro(array $datos, array $sesion, bool $diferida): array
    {
        self::cargar();
        $negocioId = (int)$sesion['negocio_id'];
        $esExpress = ($sesion['tipo'] ?? 'fisica') === 'express';
        $items = is_array($datos['items'] ?? null) ? $datos['items'] : [];
        if (!$items) throw new \RuntimeException('La venta no tiene productos.');

        // Sin "efectivo" en la lista, la Caja Express lo rechaza como cualquier
        // otro medio desconocido.
        $medios = $esExpress ? ['tarjeta', 'transferencia', 'credito']
                             : ['efectivo', 'tarjeta', 'transferencia', 'credito'];
        $validarMedio = function (string $m) use ($medios, $esExpress): void {
            if (in_array($m, $medios, true)) return;
            throw new \RuntimeException($esExpress && $m === 'efectivo'
                ? 'La Caja Express no acepta efectivo.'
                : 'Medio de pago desconocido: ' . $m);
        };

        // Etapa 2 (efectivo + IVA seleccionable, ver web/CLAUDE.md "Mercado Pago
        // Point"): solo se confía en la condición tributaria que mande el
        // navegador si el negocio tiene el selector activado -- si no, SIEMPRE
        // queda 'afecta'.
        $ivaSeleccionable = NegocioMercadoPago::ivaSeleccionablePara($negocioId);

        $pagos = [];
        $sumaPagos = 0.0;
        $efectivo = 0.0;
        $sinDetalle = empty($datos['pagos']) || !is_array($datos['pagos']);
        foreach ($sinDetalle ? [] : $datos['pagos'] as $p) {
            $m = (string)($p['medio'] ?? '');
            $mo = round((float)($p['monto'] ?? 0), 2);
            $validarMedio($m);
            if ($mo <= 0) continue;
            $condicionTributaria = null;
            if (in_array($m, ['efectivo', 'tarjeta'], true)) {
                $condicionTributaria = 'afecta';
                if ($ivaSeleccionable) {
                    $c = (string)($p['condicion_tributaria'] ?? 'afecta');
                    if (in_array($c, ['afecta', 'exenta'], true)) $condicionTributaria = $c;
                }
            }
            // reserva_token (transferencia verificada) y orden_id (cobro por
            // Mercado Pago Point) son opcionales y se revalidan dentro de la
            // transacción de la venta (registrar_venta()): nunca se confía en que
            // siguen vigentes solo porque el navegador los mande.
            $pagos[] = ['medio' => $m, 'monto' => $mo,
                        'referencia' => trim((string)($p['referencia'] ?? '')),
                        'reserva_token' => !empty($p['reserva_token']) ? (int)$p['reserva_token'] : null,
                        'orden_id' => !empty($p['orden_id']) ? (int)$p['orden_id'] : null,
                        'condicion_tributaria' => $condicionTributaria];
            $sumaPagos += $mo;
            if ($m === 'efectivo') $efectivo += $mo;
        }

        $total = \calcular_lineas_venta(Database::pdo(), $negocioId, $items, $sumaPagos, $diferida)['total'];
        if ($sinDetalle) {
            $medio = (string)($datos['medio'] ?? ($esExpress ? 'tarjeta' : 'efectivo'));
            $validarMedio($medio);
            $pagos = [['medio' => $medio, 'monto' => $total]];
            $sumaPagos = $total;
            if ($medio === 'efectivo') $efectivo = $total;
        }
        if (!$pagos) throw new \RuntimeException('Indica cómo paga el cliente.');
        if (abs($sumaPagos - $total) > 1) {
            $falta = $total - $sumaPagos;
            throw new \RuntimeException($falta > 0
                ? 'Faltan ' . \clp($falta) . ' por cubrir.'
                : 'Los pagos superan el total en ' . \clp(-$falta) . '.');
        }

        $pagoCon = isset($datos['pago_con']) && $datos['pago_con'] !== '' ? (float)$datos['pago_con'] : null;
        if ($pagoCon !== null && $efectivo > 0 && $pagoCon + 1 < $efectivo) {
            throw new \RuntimeException('El efectivo recibido es menor que la parte en efectivo.');
        }
        if ($efectivo <= 0) $pagoCon = null;

        return ['items' => $items, 'pagos' => $pagos, 'pago_con' => $pagoCon,
                'cliente_id' => !empty($datos['cliente_id']) ? (int)$datos['cliente_id'] : null];
    }

    /**
     * ¿A qué caja y vendedora pertenece de verdad una venta que llega tarde?
     * Devuelve la sesión y el usuario ORIGINALES, o el motivo por el que no se
     * puede confirmar -- ver web/CLAUDE.md "Atribución de ventas offline".
     *
     * $cajaCerrada: para regularizar una venta fuera de cierre. Exige que la caja
     * esté cerrada y no mira si la vendedora sigue asignada al negocio: tenía esa
     * caja abierta cuando vendió, y autoriza un administrador.
     *
     * @return array{sesion: ?array, usuario: ?array, motivo: ?string}
     */
    public static function atribuir(array $datos, bool $exigirInstalacion = true, bool $cajaCerrada = false): array
    {
        $no = fn(string $m) => ['sesion' => null, 'usuario' => null, 'motivo' => $m];
        $instalacion = trim((string)($datos['instalacion_id'] ?? ''));
        $usuarioId   = (int)($datos['usuario_id'] ?? 0);
        $sesionId    = (int)($datos['caja_sesion_id'] ?? 0);

        if ($instalacion !== '' && $instalacion !== Configuracion::instalacionId()) {
            return $no('Instalación distinta a esta (el dispositivo tenía datos de otra base de datos/instalación).');
        }
        if ($instalacion === '' && $exigirInstalacion) {
            return $no('Venta sin identificador de instalación (quedó en cola antes de este control).');
        }
        if (!$sesionId) return $no('Faltan los datos de la caja/usuario original de la venta.');

        $sesion = CajaSesion::porId($sesionId);
        if (!$sesion) return $no('La sesión de caja original ya no existe.');
        if ($cajaCerrada && ($sesion['estado'] ?? '') !== 'cerrada') {
            return $no('La caja de esa venta sigue abierta: usa «Reintentar» para sumarla a su turno.');
        }
        if (!$cajaCerrada && ($sesion['estado'] ?? '') !== 'abierta') {
            return $no('La caja original ya está cerrada; su corte ya pudo haberse generado.');
        }
        $usuario = $usuarioId ? Usuario::porId($usuarioId) : null;
        if (!$usuario) return $no('El usuario original de la venta ya no existe.');
        if ((int)$sesion['usuario_apertura'] !== $usuarioId) return $no('La caja original no pertenece a ese usuario.');
        if (!$cajaCerrada && !\puede_ver_negocio($usuario, (int)$sesion['negocio_id'])) {
            return $no('El usuario original ya no tiene acceso a ese negocio.');
        }
        return ['sesion' => $sesion, 'usuario' => $usuario, 'motivo' => null];
    }

    public static function anular(array $usuario, int $ventaId, string $motivo): array
    {
        self::cargar();
        return \anular_venta(Database::pdo(), $usuario, $ventaId, $motivo);
    }

    public static function devolverArticulo(array $usuario, int $itemId): array
    {
        self::cargar();
        return \devolver_articulo_venta(Database::pdo(), $usuario, $itemId);
    }

    public static function guardarEspera(array $usuario, array $sesion, array $items, string $etiqueta, float $total, ?string $uuid = null, ?int $orden = null): array
    {
        self::cargar();
        return \guardar_espera(Database::pdo(), $usuario, $sesion, $items, $etiqueta, $total, $uuid, $orden);
    }

    public static function tomarEspera(int $sesionId, int $esperaId): array
    {
        self::cargar();
        return \tomar_espera(Database::pdo(), $sesionId, $esperaId);
    }

    public static function descartarEspera(int $sesionId, int $esperaId): string
    {
        self::cargar();
        return \descartar_espera(Database::pdo(), $sesionId, $esperaId);
    }
}
