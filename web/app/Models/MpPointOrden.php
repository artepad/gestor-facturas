<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * Órdenes de cobro con Mercado Pago Point (ver web/CLAUDE.md, "Mercado Pago
 * Point"). Equivalente de App\Models\TransferenciaReserva pero para tarjeta
 * presencial: la garantía real contra un mismo intento de envío repetido
 * (doble clic antes de que el botón se oculte, una misma solicitud HTTP
 * reintentada) es el `UNIQUE (negocio_id, external_reference)` de
 * `mp_point_orden` (lib/esquema.sql).
 *
 * `external_reference` es el "intento_id" que genera el navegador en cada
 * clic de "Enviar a máquina" (ver app/views/pos/index.php,
 * iniciarEnvioCobroPoint()) -- CORREGIDO 2026-12-28: antes era la misma uuid
 * de la venta (`ventaUuidActual`), lo que hacía que cancelar un cobro y
 * reintentar encontrara siempre la misma orden ya cancelada en vez de
 * mandar una nueva de verdad (`crearPendiente()` la devolvía tal cual por
 * el `UNIQUE`). La identidad de la VENTA (`ventaUuidActual`/`venta_id` una
 * vez registrada) es un concepto aparte, nunca igual al `external_reference`
 * de la orden -- una misma venta puede tener varios intentos de Point en su
 * historial (cancelados, rechazados) antes del que finalmente se consume.
 *
 * Estados locales (columna "estado", ver mapearEstadoLocal()): creando,
 * envio_incierto (2026-12-30: se perdió la respuesta de Mercado Pago al
 * enviar, no se sabe si la máquina recibió el cobro -- sigue ACTIVA),
 * enviada, esperando, cancelando, aprobada, rechazada, cancelada, expirada,
 * verificar_terminal, error_conexion, reembolsada, revisar_medio. El POS
 * necesita estos para pintar los 8 estados visuales (7 originales +
 * "revisar_medio") -- mp_status/mp_status_detail guardan el valor crudo de
 * la API para diagnóstico.
 *
 * **Etapa 2 (efectivo + IVA seleccionable, ver web/CLAUDE.md "Mercado Pago
 * Point")**: esta misma clase/tabla ahora también representa órdenes de
 * EFECTIVO enviadas a la máquina (columna "medio": 'tarjeta'|'efectivo') --
 * se reutiliza deliberadamente toda la idempotencia/recuperación de cobros
 * huérfanos ya construida, en vez de duplicar un sistema paralelo. La
 * diferencia real está en quién consume la orden: para tarjeta, la venta
 * SOLO se registra si la orden llega a 'aprobada' (el cliente recién pagó
 * en ese momento); para efectivo, el dinero YA está físicamente en la caja
 * antes de mandar la orden, así que la venta se registra SIEMPRE
 * (lib/pos.php::registrar_venta()) -- si la orden no llegó a 'aprobada',
 * se usa vincularSinConsumir() en vez de consumir(), para dejar un rastro
 * trazable sin inventar una verificación que no ocurrió (nunca se bloquea
 * el cobro en efectivo por una falla de Mercado Pago).
 *
 * "condicion_tributaria" ('afecta'|'exenta'|NULL) es lo que Minimark le
 * pidió a la máquina (payer_condition, ver lib/mercadopago_point.php) --
 * se guarda ANTES de mandar la orden. Si Mercado Pago responde con una
 * condición distinta a la pedida, o no la informa, mensaje_error queda con
 * una advertencia explícita (ver marcarEnviada()/actualizarDesdeApi()) --
 * nunca se da por buena en silencio, mismo criterio que la Verificación de
 * transferencias.
 *
 * **Validación del medio de pago real (2026-12-29)**: se encontró en
 * pruebas físicas que la terminal (modo PDV) le ofrece al cliente Tarjeta,
 * Efectivo y Código QR, y que elegir Efectivo/QR también deja la orden en
 * status=processed -- Mercado Pago nunca distingue el medio a nivel de la
 * ORDEN, eso vive anidado en transactions.payments[0].payment_method
 * ({type, id}), ver lib/mercadopago_point.php. Por eso mapearEstadoLocal()
 * SOLO pasa a 'aprobada' cuando ese medio es efectivamente una tarjeta
 * (débito/crédito/prepago) Y el monto que reporta la API coincide con el
 * esperado -- cualquier otro caso (efectivo, QR, cuenta Mercado Pago, medio
 * desconocido, o un monto que no calza) cae en 'revisar_medio': la venta
 * NUNCA se registra sola desde ahí (MpPointOrden::consumir() exige
 * estado='aprobada'), se le avisa a la vendedora con un mensaje claro, y la
 * orden queda guardada intacta para que un admin la revise contra el
 * estado real en Mercado Pago -- nunca se pierde ni se da por buena a
 * ciegas. Aplica por igual a Tarjeta sola y a Mixto: los dos pasan por la
 * misma acción (`punto_enviar_cobro`) y el mismo mapearEstadoLocal().
 */
final class MpPointOrden
{
    /**
     * Valores de payment_method.type que cuentan como "tarjeta" para
     * Minimark. 'prepaid_card' es un valor propio desde que Mercado Pago lo
     * separó de crédito/débito (abril 2025, ver nota oficial "Identify
     * payments with prepaid card in your integrations") -- antes de ese
     * cambio una prepago podía llegar marcada como 'credit_card' o
     * 'debit_card' según el emisor, así que esos dos siguen aceptados tal
     * cual además de 'prepaid_card'. 'qr'/'account_money'/'ticket'/
     * 'bank_transfer'/null (no informado) NUNCA cuentan como tarjeta.
     */
    private const MEDIOS_TARJETA_VALIDOS = ['credit_card', 'debit_card', 'prepaid_card'];

    /**
     * Valores de payment_method.type que cuentan como "efectivo" (Etapa 2).
     * Confirmado por una prueba física real (fuera de este repo): con
     * config.payment_method.default_type='cash', Mercado Pago reportó el
     * medio como 'cash' -- a reconfirmar en la primera prueba física dentro
     * de Minimark antes de la marcha blanca (ver web/CLAUDE.md).
     */
    private const MEDIOS_EFECTIVO_VALIDOS = ['cash'];

    /** Para el mensaje que ve la vendedora cuando el medio no fue el esperado. */
    private const ETIQUETAS_MEDIO = [
        'qr' => 'Código QR',
        'account_money' => 'dinero en cuenta de Mercado Pago',
        'ticket' => 'efectivo',
        'bank_transfer' => 'transferencia',
        'digital_currency' => 'billetera digital',
        'credit_card' => 'tarjeta de crédito',
        'debit_card' => 'tarjeta de débito',
        'prepaid_card' => 'tarjeta prepago',
        'cash' => 'efectivo',
    ];
    public static function porId(int $id): ?array
    {
        return Database::uno('SELECT * FROM mp_point_orden WHERE id = ?', [$id]);
    }

    public static function porExternalReference(int $negocioId, string $externalReference): ?array
    {
        return Database::uno(
            'SELECT * FROM mp_point_orden WHERE negocio_id = ? AND external_reference = ?',
            [$negocioId, $externalReference]
        );
    }

    public static function porOrderId(string $orderId): ?array
    {
        return Database::uno('SELECT * FROM mp_point_orden WHERE order_id = ?', [$orderId]);
    }

    /** La orden activa (no en un estado final) de esta sesión de caja, si hay una --
     * para bloquear el carrito/el cambio de máquina mientras hay un cobro pendiente. */
    public static function activaParaCaja(int $cajaSesionId): ?array
    {
        return Database::uno(
            "SELECT * FROM mp_point_orden
              WHERE caja_sesion_id = ? AND venta_id IS NULL
                AND estado NOT IN ('aprobada','rechazada','cancelada','expirada','error_conexion')
              ORDER BY id DESC LIMIT 1",
            [$cajaSesionId]
        );
    }

    /**
     * Cualquier orden de ESTA caja que todavía necesite atención de la
     * vendedora (2026-12-28, recuperación de cobros huérfanos -- ver
     * web/CLAUDE.md "Mercado Pago Point"): sigue sin estado final (de
     * verdad pendiente en la máquina, sea de la venta actual que se está por
     * abrir de nuevo, o de una venta anterior que el navegador abandonó) o
     * ya se aprobó pero nunca quedó asociada a una venta (el cliente pagó,
     * pero nada se registró porque la ventana se cerró antes de terminar).
     * A propósito NO filtra por external_reference: reabrir Cobrar para el
     * mismo carrito también debe reconectar con su propio cobro pendiente,
     * no solo el de un carrito distinto. Las que ya
     * tienen su venta registrada las descarta quien llama (PosApiController). Rechazada/cancelada/expirada/
     * error_conexion NO vuelven acá -- no hay nada que hacer con esas, la
     * caja ya está libre para la siguiente venta sin que la vendedora tenga
     * que hacer nada.
     */
    public static function necesitanAtencion(int $cajaSesionId): array
    {
        return Database::todos(
            "SELECT * FROM mp_point_orden
              WHERE caja_sesion_id = ? AND venta_id IS NULL
                AND estado NOT IN ('rechazada','cancelada','expirada','error_conexion','reembolsada')
              ORDER BY id DESC LIMIT 20",
            [$cajaSesionId]
        );
    }

    /**
     * Pago ya aprobado de ESTA venta que todavía no quedó en ninguna venta. Si
     * existe, jamás se manda otra orden por ella: el cliente ya pagó.
     */
    public static function aprobadaSinRegistrar(int $negocioId, string $ventaUuid, string $medio): ?array
    {
        return Database::uno(
            "SELECT * FROM mp_point_orden
              WHERE negocio_id = ? AND venta_uuid = ? AND medio = ? AND venta_id IS NULL AND estado = 'aprobada'
              ORDER BY id DESC LIMIT 1",
            [$negocioId, $ventaUuid, $medio]
        );
    }

    /** Cobro con tarjeta de ESTA venta aprobado, pendiente o sin respuesta, ya
     *  consultado en Mercado Pago. Mientras exista, no se cobra de otra forma. */
    public static function tarjetaSinResolver(int $negocioId, string $ventaUuid): ?array
    {
        foreach (Database::todos(
            "SELECT * FROM mp_point_orden
              WHERE negocio_id = ? AND venta_uuid = ? AND medio = 'tarjeta' AND venta_id IS NULL
                AND estado NOT IN ('rechazada','cancelada','expirada','error_conexion','reembolsada','revisar_medio')
              ORDER BY estado = 'aprobada' DESC, id DESC",
            [$negocioId, $ventaUuid]
        ) as $o) {
            $o = self::refrescar($o);
            if (!in_array($o['estado'], self::CERRADAS, true)) return $o;
        }
        return null;
    }

    private const CERRADAS = ['rechazada', 'cancelada', 'expirada', 'error_conexion', 'reembolsada', 'revisar_medio'];

    public static function horasDesdeCreada(int $id): int
    {
        return (int)Database::valor('SELECT TIMESTAMPDIFF(HOUR, creado_en, NOW()) FROM mp_point_orden WHERE id = ?', [$id]);
    }

    /**
     * Pregunta a Mercado Pago cómo va una orden que no está en un estado final y
     * guarda la respuesta. Si no se puede preguntar, la devuelve como estaba:
     * nunca se resuelve a ojo. $forzar: también si ya era final (llegó un aviso
     * de Mercado Pago, ej. un reembolso).
     */
    public static function refrescar(array $orden, bool $forzar = false): array
    {
        $id = (int)$orden['id'];
        if (self::creandoVencida($orden)) {
            self::marcarIncierta($id, 'El envío se interrumpió. Puede que la máquina sí tenga el cobro.');
            return self::porId($id) ?? $orden;
        }
        $final = $orden['estado'] === 'aprobada' || in_array($orden['estado'], self::CERRADAS, true);
        if (($final && !$forzar) || !$orden['order_id']) return $orden;
        require_once dirname(__DIR__, 2) . '/lib/mercadopago_point.php';
        $token = NegocioMercadoPago::tokenPlano((int)$orden['negocio_id'], \cargar_config());
        if (!$token) return $orden;
        $c = \mpp_consultar_orden($token, (string)$orden['order_id']);
        if (!$c['ok']) return $orden;
        self::actualizarDesdeApi(
            $id, (string)$c['status'], $c['status_detail'], $c['payment_id'],
            $c['payment_method_tipo'], $c['payment_method_id'], $c['payment_monto'], (float)$orden['monto'],
            (string)($orden['medio'] ?? 'tarjeta'), $orden['condicion_tributaria'] ?? null, $c['taxes_payer_condition']
        );
        return self::porId($id) ?? $orden;
    }

    /**
     * Pagos aprobados cuya venta nunca se registró y cuya caja YA se cerró: su
     * venta completa pasa a Auditoría -> "Ventas por revisar", donde un
     * administrador la regulariza (VentaFueraCierre). No registra ni cobra nada.
     * Se puede llamar las veces que sea: `ventas_revision.uuid` es único, y una
     * venta ya registrada, en revisión o descartada no vuelve a entrar.
     *
     * $consultar: además pregunta a Mercado Pago por los que seguían pendientes
     * al cerrar (hasta 3 por vez; si no responde, se deja para la próxima).
     */
    public static function derivarDeCajasCerradas(bool $consultar): void
    {
        try {
            if ($consultar) foreach (Database::todos(
                "SELECT o.* FROM mp_point_orden o JOIN caja_sesiones s ON s.id = o.caja_sesion_id
                  WHERE s.estado = 'cerrada' AND o.venta_id IS NULL AND o.venta_uuid IS NOT NULL AND o.order_id IS NOT NULL
                    AND o.estado NOT IN ('aprobada','rechazada','cancelada','expirada','error_conexion','reembolsada','revisar_medio')
                    AND o.creado_en > NOW() - INTERVAL 7 DAY
                  ORDER BY o.actualizado_en LIMIT 3") as $o) {
                if (self::refrescar($o)['actualizado_en'] === $o['actualizado_en']) break;
            }
            foreach (Database::todos(
                "SELECT o.* FROM mp_point_orden o JOIN caja_sesiones s ON s.id = o.caja_sesion_id
                  WHERE s.estado = 'cerrada' AND o.venta_id IS NULL AND o.estado = 'aprobada' AND o.venta_datos IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM ventas v WHERE v.uuid = o.venta_uuid)
                    AND NOT EXISTS (SELECT 1 FROM ventas_revision r WHERE r.uuid = o.venta_uuid)
                  ORDER BY o.id LIMIT 50") as $o) {
                $venta = json_decode((string)$o['venta_datos'], true);
                if (!is_array($venta) || VentaRevision::porUuid((string)$o['venta_uuid'])) continue;
                foreach ($venta['pagos'] as &$p) if (($p['medio'] ?? '') === $o['medio']) $p['orden_id'] = (int)$o['id'];
                unset($p);
                $motivo = 'Mercado Pago aprobó ' . ($o['medio'] === 'efectivo' ? 'el efectivo' : 'la tarjeta')
                    . ', pero la caja se cerró sin registrar la venta.';
                VentaRevision::guardar((string)$o['venta_uuid'], $venta, $motivo, (int)$o['negocio_id']);
                require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                \registrar_auditoria(Database::pdo(), Usuario::porId((int)$o['usuario_id']) ?? [], 'ventas', 'venta_pendiente_revision', null,
                    'Venta ' . $o['venta_uuid'] . ' quedó pendiente de revisión: ' . $motivo,
                    null, 'mp_point_orden', (int)$o['id'], (int)$o['negocio_id']);
            }
        } catch (\Throwable $e) {
            error_log('Pagos sin registrar: ' . $e->getMessage()); // nunca impide cerrar una caja ni abrir el Inicio
        }
    }

    /**
     * Se mandó a Mercado Pago pero no hubo respuesta (o el proceso se cortó a
     * medio camino): puede que la máquina SÍ tenga el cobro. Queda activa, así
     * que la caja no puede enviar otro hasta aclararlo.
     */
    public static function marcarIncierta(int $id, string $mensaje): void
    {
        Database::consultar(
            "UPDATE mp_point_orden SET estado = 'envio_incierto', mensaje_error = ?, actualizado_en = NOW()
              WHERE id = ? AND order_id IS NULL AND estado IN ('creando','envio_incierto')",
            [mb_substr($mensaje, 0, 255), $id]
        );
    }

    /** Orden "creando" que quedó botada (se cortó la luz del servidor, etc.). */
    public static function creandoVencida(array $orden): bool
    {
        return $orden['estado'] === 'creando' && !$orden['order_id']
            && (int)Database::valor('SELECT TIMESTAMPDIFF(SECOND, creado_en, NOW()) FROM mp_point_orden WHERE id = ?',
                [(int)$orden['id']]) >= 40;
    }

    /** La orden pertenece a una venta que ya está registrada: solo las une. */
    public static function vincularAVenta(int $id, int $ventaId): bool
    {
        return Database::consultar(
            'UPDATE mp_point_orden SET venta_id = ?, consumida_en = NOW() WHERE id = ? AND venta_id IS NULL',
            [$ventaId, $id]
        ) > 0;
    }

    /**
     * Crea la fila local ANTES de llamar a la API (estado 'creando'), o
     * devuelve la que ya existía si external_reference choca -- así un
     * doble clic/doble F12 sobre EL MISMO intento (antes de que el botón se
     * oculte) nunca manda una segunda orden real. `externalReference` es el
     * identificador de este intento en particular, no la uuid de la venta
     * (ver el comentario de la clase) -- cada intento nuevo debe recibir un
     * `externalReference` propio, generado por quien llama. Devuelve
     * [fila, yaExistia].
     */
    public static function crearPendiente(
        int $negocioId, ?int $cajaSesionId, ?int $usuarioId, string $terminalId,
        string $externalReference, float $monto, string $idempotencyKey,
        string $medio = 'tarjeta', ?string $condicionTributaria = null,
        ?string $ventaUuid = null, ?string $ventaDatos = null
    ): array {
        try {
            Database::consultar(
                'INSERT INTO mp_point_orden
                    (negocio_id, caja_sesion_id, usuario_id, terminal_id, external_reference, monto, estado,
                     idempotency_key, medio, condicion_tributaria, venta_uuid, venta_datos)
                 VALUES (?, ?, ?, ?, ?, ?, \'creando\', ?, ?, ?, ?, ?)',
                [$negocioId, $cajaSesionId, $usuarioId, $terminalId, $externalReference, $monto, $idempotencyKey,
                 $medio, $condicionTributaria, $ventaUuid, $ventaDatos]
            );
            $id = (int)Database::pdo()->lastInsertId();
            return [self::porId($id), false];
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            // Ya existía: la devolvemos tal cual (mismo intento de antes).
            return [self::porExternalReference($negocioId, $externalReference), true];
        }
    }

    /**
     * $montoEsperado: el monto que Minimark le pidió a Mercado Pago para
     * ESTA orden (MpPointOrden.monto) -- se usa para comparar contra lo que
     * la API reporta como pagado antes de aceptar 'aprobada' (ver el
     * comentario de la clase). $medioPago ('tarjeta'|'efectivo', Etapa 2):
     * decide contra qué lista de medios válidos se compara
     * payment_method_tipo. $condicionSolicitada/$taxesPayerCondition
     * (Etapa 2): si Mercado Pago confirma una condición tributaria distinta
     * a la pedida (o no la informa), mensaje_error queda con una advertencia
     * explícita -- nunca se da por buena en silencio (mismo criterio que la
     * Verificación de transferencias).
     */
    public static function marcarEnviada(
        int $id, string $orderId, ?string $paymentId, string $mpStatus, ?string $mpStatusDetail,
        ?string $paymentMethodTipo = null, ?string $paymentMethodId = null, ?float $paymentMonto = null,
        ?float $montoEsperado = null, string $medioPago = 'tarjeta',
        ?string $condicionSolicitada = null, ?string $taxesPayerCondition = null
    ): void {
        $estado = self::mapearEstadoLocal($mpStatus, $mpStatusDetail, $paymentMethodTipo, $paymentMonto, $montoEsperado, $medioPago);
        $mensajeError = $estado === 'revisar_medio'
            ? self::mensajeRevisarMedio($paymentMethodTipo, $paymentMonto, $montoEsperado, $medioPago)
            : self::advertenciaTaxes($condicionSolicitada, $taxesPayerCondition);
        Database::consultar(
            'UPDATE mp_point_orden
                SET order_id = ?, payment_id = ?, estado = ?, mp_status = ?, mp_status_detail = ?,
                    mp_payment_method_tipo = ?, mp_payment_method_id = ?, mp_payment_monto = ?,
                    mensaje_error = ?, actualizado_en = NOW()
              WHERE id = ?',
            [$orderId, $paymentId, $estado, $mpStatus, $mpStatusDetail,
             $paymentMethodTipo, $paymentMethodId, $paymentMonto, $mensajeError, $id]
        );
    }

    public static function marcarError(int $id, string $mensaje): void
    {
        Database::consultar(
            "UPDATE mp_point_orden SET estado = 'error_conexion', mensaje_error = ?, actualizado_en = NOW() WHERE id = ?",
            [mb_substr($mensaje, 0, 255), $id]
        );
    }

    /**
     * Actualiza el estado a partir de una consulta a la API o de una
     * notificación Webhook. $montoEsperado/$medioPago/$condicionSolicitada/
     * $taxesPayerCondition: ver marcarEnviada().
     */
    public static function actualizarDesdeApi(
        int $id, string $mpStatus, ?string $mpStatusDetail, ?string $paymentId = null,
        ?string $paymentMethodTipo = null, ?string $paymentMethodId = null, ?float $paymentMonto = null,
        ?float $montoEsperado = null, string $medioPago = 'tarjeta',
        ?string $condicionSolicitada = null, ?string $taxesPayerCondition = null
    ): void {
        $estado = self::mapearEstadoLocal($mpStatus, $mpStatusDetail, $paymentMethodTipo, $paymentMonto, $montoEsperado, $medioPago);
        $mensajeError = $estado === 'revisar_medio'
            ? self::mensajeRevisarMedio($paymentMethodTipo, $paymentMonto, $montoEsperado, $medioPago)
            : self::advertenciaTaxes($condicionSolicitada, $taxesPayerCondition);
        Database::consultar(
            'UPDATE mp_point_orden
                SET estado = ?, mp_status = ?, mp_status_detail = ?, payment_id = COALESCE(?, payment_id),
                    mp_payment_method_tipo = ?, mp_payment_method_id = ?, mp_payment_monto = ?,
                    mensaje_error = ?, actualizado_en = NOW()
              WHERE id = ?',
            [$estado, $mpStatus, $mpStatusDetail, $paymentId,
             $paymentMethodTipo, $paymentMethodId, $paymentMonto, $mensajeError, $id]
        );
    }

    /** Mensaje claro para la vendedora cuando la orden se "procesó" pero no
     * se pudo confirmar como el medio esperado (ver el comentario de la clase). */
    private static function mensajeRevisarMedio(?string $tipo, ?float $paymentMonto, ?float $montoEsperado, string $medioPago = 'tarjeta'): string
    {
        $validos = $medioPago === 'efectivo' ? self::MEDIOS_EFECTIVO_VALIDOS : self::MEDIOS_TARJETA_VALIDOS;
        $textoEsperado = $medioPago === 'efectivo' ? 'efectivo' : 'tarjeta';
        if ($tipo !== null && in_array($tipo, $validos, true)
            && $paymentMonto !== null && $montoEsperado !== null && abs($paymentMonto - $montoEsperado) >= 1) {
            return 'El monto que confirmó Mercado Pago no coincide con el esperado -- verifícalo antes de registrar la venta.';
        }
        $etiqueta = $tipo !== null ? (self::ETIQUETAS_MEDIO[$tipo] ?? $tipo) : null;
        return $etiqueta !== null
            ? 'El cliente pagó con ' . $etiqueta . ', no con ' . $textoEsperado . '. No se registró ninguna venta automáticamente.'
            : 'No pudimos confirmar que el medio de pago haya sido ' . $textoEsperado . '. No se registró ninguna venta automáticamente.';
    }

    /**
     * Advertencia explícita (Etapa 2) si la condición tributaria que
     * confirma Mercado Pago no coincide con la que se pidió, o si no la
     * informa -- mismo criterio que la Verificación de transferencias
     * (nunca se da por buena una condición tributaria sin comparar).
     * $condicionSolicitada: 'afecta'/'exenta'/NULL (NULL = nada que
     * comparar, ej. una orden vieja sin este dato). Null si coincide.
     */
    private static function advertenciaTaxes(?string $condicionSolicitada, ?string $taxesPayerCondition): ?string
    {
        if ($condicionSolicitada === null) return null;
        $esperado = $condicionSolicitada === 'exenta' ? 'payment_exempt_iva' : 'payment_taxable_iva';
        if ($taxesPayerCondition === null) {
            return 'Mercado Pago no informó la condición tributaria aplicada (se solicitó "' . $esperado . '"). No la des por buena sin confirmarla aparte.';
        }
        if ($taxesPayerCondition !== $esperado) {
            return 'Mercado Pago aplicó la condición tributaria "' . $taxesPayerCondition . '", distinta a la solicitada ("' . $esperado . '"). Revísalo antes de confiar en este resultado.';
        }
        return null;
    }

    public static function marcarCancelada(int $id): void
    {
        Database::consultar(
            "UPDATE mp_point_orden SET estado = 'cancelada', actualizado_en = NOW() WHERE id = ?",
            [$id]
        );
    }

    /**
     * Traduce status/status_detail de la API (ver "Estados de una order y
     * de una transacción" en la documentación oficial) a uno de los
     * estados locales simples que pinta el POS. Nunca confunde un error de
     * conexión con un rechazo real -- eso lo decide marcarError(), no esta
     * función (que solo ve respuestas válidas de la API).
     *
     * $paymentMethodTipo/$paymentMonto: lo que reporta la API para esta
     * transacción (ver lib/mercadopago_point.php); $montoEsperado: lo que
     * Minimark pidió cobrar (MpPointOrden.monto). Los tres son opcionales
     * (null) para no romper llamadas existentes que no los pasen -- pero
     * mientras no vengan informados, un status=processed NUNCA pasa a
     * 'aprobada' a ciegas (ver abajo): fail-closed a propósito. $medioPago
     * ('tarjeta'|'efectivo', Etapa 2) decide contra qué lista de medios
     * válidos se compara $paymentMethodTipo.
     */
    public static function mapearEstadoLocal(
        string $mpStatus, ?string $mpStatusDetail,
        ?string $paymentMethodTipo = null, ?float $paymentMonto = null, ?float $montoEsperado = null,
        string $medioPago = 'tarjeta'
    ): string {
        // "at_terminal" + "cancellation_requested" (2026-12-28, ver web/CLAUDE.md
        // "Mercado Pago Point" -- recuperación de cobros huérfanos): se pidió
        // cancelar una orden que ya estaba en la máquina, pero la
        // confirmación real (si de verdad se canceló, o si el cliente
        // alcanzó a pagar un instante antes) solo llega por Webhook, según la
        // documentación oficial -- sin Webhooks configurados (ej. pruebas en
        // localhost), puede quedarse así un buen rato. Nunca se asume
        // cancelada a ciegas solo porque se pidió cancelarla.
        if ($mpStatus === 'at_terminal' && $mpStatusDetail === 'cancellation_requested') {
            return 'cancelando';
        }
        if ($mpStatus === 'processed') {
            // Validación del medio de pago real (2026-12-29, ver el
            // comentario de la clase): "processed" por sí solo NO significa
            // que haya sido tarjeta (o efectivo) -- cualquier otro medio
            // también deja la orden así. Solo se da por aprobado un medio de
            // la lista blanca correspondiente Y con el monto esperado;
            // cualquier otra cosa (incluido no saber el medio todavía) cae
            // en 'revisar_medio', nunca en 'aprobada'.
            $mediosValidos = $medioPago === 'efectivo' ? self::MEDIOS_EFECTIVO_VALIDOS : self::MEDIOS_TARJETA_VALIDOS;
            $medioValido = $paymentMethodTipo !== null
                && in_array($paymentMethodTipo, $mediosValidos, true);
            $montoValido = $paymentMonto === null || $montoEsperado === null
                || abs($paymentMonto - $montoEsperado) < 1;
            return ($medioValido && $montoValido) ? 'aprobada' : 'revisar_medio';
        }
        return match ($mpStatus) {
            'created' => 'enviada',
            'at_terminal' => 'esperando',
            'action_required' => 'verificar_terminal',
            'failed' => 'rechazada',
            'canceled' => 'cancelada',
            'expired' => 'expirada',
            'refunded' => 'reembolsada',
            default => 'verificar_terminal', // estado desconocido: nunca se da por aprobado a ciegas
        };
    }

    /**
     * Consume la orden DENTRO de la transacción de la venta
     * (registrar_venta(), lib/pos.php) -- mismo patrón que
     * TransferenciaReserva::consumir(). Si no afecta ninguna fila (no está
     * aprobada, ya la consumió otra venta, o cambió el monto) la venta se
     * registra igual: esa línea de pago queda como tarjeta manual, sin la
     * marca de verificada. Nunca bloquea el cobro.
     */
    public static function consumir(PDO $pdo, int $ordenId, int $ventaId, int $negocioId, float $montoVenta): bool
    {
        $st = $pdo->prepare(
            "UPDATE mp_point_orden
                SET venta_id = ?, consumida_en = NOW()
              WHERE id = ? AND negocio_id = ? AND venta_id IS NULL AND estado = 'aprobada'
                AND ABS(monto - ?) < 0.005"
        );
        $st->execute([$ventaId, $ordenId, $negocioId, $montoVenta]);
        return $st->rowCount() > 0;
    }

    /**
     * Etapa 2 (efectivo): vincula -- SIN marcar como verificada -- una orden
     * de EFECTIVO que no llegó a 'aprobada' a la venta que de todas formas
     * se registró (el dinero ya estaba físicamente en la caja, así que la
     * venta en efectivo nunca espera a la máquina). Deja un rastro trazable
     * para que un admin pueda revisar esa orden después -- su "estado" real
     * JAMÁS se fuerza a 'aprobada' acá, y venta_pagos.verificado_automaticamente
     * sigue en 0 para esa línea. Nunca se usa para tarjeta: ahí una orden que
     * no llegó a 'aprobada' nunca tiene una venta de tarjeta esperándola
     * (la vendedora cobra manualmente en su lugar).
     */
    public static function vincularSinConsumir(PDO $pdo, int $ordenId, int $ventaId, int $negocioId): void
    {
        $pdo->prepare(
            "UPDATE mp_point_orden
                SET venta_id = ?
              WHERE id = ? AND negocio_id = ? AND venta_id IS NULL AND estado <> 'aprobada'"
        )->execute([$ventaId, $ordenId, $negocioId]);
    }

    /**
     * Libera cualquier orden que apuntara a esta venta (anular_venta(),
     * lib/pos.php). A PROPÓSITO no cancela ni reembolsa nada en Mercado
     * Pago -- anular una venta en Minimark nunca dispara una devolución de
     * dinero real (pedido explícito del dueño, ver web/CLAUDE.md): el
     * dinero ya fue cobrado de verdad, solo se libera el vínculo local.
     */
    public static function liberarDeVenta(PDO $pdo, int $ventaId): void
    {
        $pdo->prepare(
            'UPDATE mp_point_orden SET venta_id = NULL, consumida_en = NULL WHERE venta_id = ?'
        )->execute([$ventaId]);
    }

}
