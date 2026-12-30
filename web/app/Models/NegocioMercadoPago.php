<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Configuración de Mercado Pago, UNA fila por negocio (a diferencia de
 * `configuracion`, que es una sola fila global para la IA -- ver
 * web/CLAUDE.md, "Verificación de transferencias (Mercado Pago)"). Mismo
 * mecanismo de cifrado que App\Models\Configuracion::guardarApiKey()
 * (lib/cifrado.php, AES-256-GCM): el Access Token nunca se guarda en texto
 * plano ni viaja al navegador.
 *
 * Desactivada por defecto: mientras `activado=0` o no exista fila para ese
 * negocio, el botón "Verificar transferencia" del POS ni aparece.
 */
final class NegocioMercadoPago
{
    private static function fila(int $negocioId): array
    {
        $fila = Database::uno('SELECT * FROM negocio_mercadopago WHERE negocio_id = ?', [$negocioId]);
        return $fila ?? [
            'negocio_id' => $negocioId, 'activado' => 0,
            'access_token_cifrado' => null, 'access_token_iv' => null, 'access_token_tag' => null,
            'ventana_minutos' => 5,
            'ultima_prueba_en' => null, 'ultima_prueba_ok' => null, 'ultima_prueba_detalle' => null,
            'point_activado' => 0,
            'point_webhook_secret_cifrado' => null, 'point_webhook_secret_iv' => null, 'point_webhook_secret_tag' => null,
            'point_ultima_prueba_en' => null, 'point_ultima_prueba_ok' => null, 'point_ultima_prueba_detalle' => null,
            'point_cash_activado' => 0, 'point_iva_seleccionable' => 0, 'point_print_automatico' => 0,
        ];
    }

    private static function asegurarFila(int $negocioId): void
    {
        Database::consultar(
            'INSERT IGNORE INTO negocio_mercadopago (negocio_id, activado, ventana_minutos) VALUES (?, 0, 5)',
            [$negocioId]
        );
    }

    /** Solo si está activado Y tiene un token guardado -- consulta barata, sin descifrar nada. */
    public static function activadoPara(int $negocioId): bool
    {
        $fila = self::fila($negocioId);
        return (bool)$fila['activado'] && !empty($fila['access_token_cifrado']);
    }

    public static function ventanaMinutos(int $negocioId): int
    {
        $fila = self::fila($negocioId);
        return (int)($fila['ventana_minutos'] ?: 5);
    }

    /**
     * Estado completo para la pantalla de configuración (ficha del negocio).
     * Nunca incluye el token en texto plano -- eso solo lo hace tokenPlano(),
     * usado internamente al verificar/probar, nunca para mostrar en una vista.
     */
    public static function estado(int $negocioId): array
    {
        $fila = self::fila($negocioId);
        return [
            'activado' => (bool)$fila['activado'],
            'tiene_token' => !empty($fila['access_token_cifrado']),
            'ventana_minutos' => (int)($fila['ventana_minutos'] ?: 5),
            'ultima_prueba_en' => $fila['ultima_prueba_en'],
            'ultima_prueba_ok' => $fila['ultima_prueba_ok'] === null ? null : (bool)$fila['ultima_prueba_ok'],
            'ultima_prueba_detalle' => $fila['ultima_prueba_detalle'],
        ];
    }

    /** El token en texto plano, solo para uso interno del servidor (nunca para una vista). */
    public static function tokenPlano(int $negocioId, array $config): ?string
    {
        $fila = self::fila($negocioId);
        if (empty($fila['access_token_cifrado'])) return null;
        require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
        $claveCruda = \clave_cifrado_desde_config($config);
        return \descifrar_secreto(
            $fila['access_token_cifrado'], $fila['access_token_iv'], $fila['access_token_tag'], $claveCruda
        );
    }

    /** Cifra y guarda un token nuevo, ya validado (probado con éxito) por el Controlador. */
    public static function guardarToken(int $negocioId, string $tokenPlano, array $config, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
        $claveCruda = \clave_cifrado_desde_config($config);
        $partes = \cifrar_secreto($tokenPlano, $claveCruda);
        Database::consultar(
            'UPDATE negocio_mercadopago
                SET access_token_cifrado = ?, access_token_iv = ?, access_token_tag = ?,
                    actualizado_por = ?, actualizado_en = NOW()
              WHERE negocio_id = ?',
            [$partes['cifrado'], $partes['iv'], $partes['tag'], $usuarioId, $negocioId]
        );
    }

    public static function setActivado(int $negocioId, bool $activado, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago SET activado = ?, actualizado_por = ?, actualizado_en = NOW() WHERE negocio_id = ?',
            [$activado ? 1 : 0, $usuarioId, $negocioId]
        );
    }

    public static function guardarVentana(int $negocioId, int $minutos, int $usuarioId): void
    {
        $minutos = max(1, min(60, $minutos)); // tope de sentido comun: 1-60 min
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago SET ventana_minutos = ?, actualizado_por = ?, actualizado_en = NOW() WHERE negocio_id = ?',
            [$minutos, $usuarioId, $negocioId]
        );
    }

    /** Nunca recibe el token: solo el resultado (ok/no) y un detalle corto, legible, sin secretos. */
    public static function registrarPrueba(int $negocioId, bool $ok, string $detalle): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago
                SET ultima_prueba_en = NOW(), ultima_prueba_ok = ?, ultima_prueba_detalle = ?
              WHERE negocio_id = ?',
            [$ok ? 1 : 0, mb_substr($detalle, 0, 255), $negocioId]
        );
    }

    // ===================== Mercado Pago Point (cobro con tarjeta) =====================
    // Reutiliza EL MISMO Access Token de arriba (tokenPlano()) -- point_* es
    // solo un interruptor y un estado de prueba independientes, para que
    // activar/desactivar transferencias nunca afecte Point y viceversa (ver
    // web/CLAUDE.md, "Mercado Pago Point").

    /** Solo si Point está activado Y hay un token guardado (el mismo de transferencias). */
    public static function activadoPointPara(int $negocioId): bool
    {
        $fila = self::fila($negocioId);
        return (bool)$fila['point_activado'] && !empty($fila['access_token_cifrado']);
    }

    public static function estadoPoint(int $negocioId): array
    {
        $fila = self::fila($negocioId);
        return [
            'activado' => (bool)$fila['point_activado'],
            'tiene_token' => !empty($fila['access_token_cifrado']), // el mismo de transferencias
            'tiene_webhook_secret' => !empty($fila['point_webhook_secret_cifrado']),
            'ultima_prueba_en' => $fila['point_ultima_prueba_en'],
            'ultima_prueba_ok' => $fila['point_ultima_prueba_ok'] === null ? null : (bool)$fila['point_ultima_prueba_ok'],
            'ultima_prueba_detalle' => $fila['point_ultima_prueba_detalle'],
            // Etapa 2 (efectivo + IVA seleccionable, ver web/CLAUDE.md
            // "Mercado Pago Point"): 3 interruptores más, cada uno
            // independiente de 'activado' (tarjeta) a propósito.
            'cash_activado' => (bool)$fila['point_cash_activado'],
            'iva_seleccionable' => (bool)$fila['point_iva_seleccionable'],
            'print_automatico' => (bool)$fila['point_print_automatico'],
        ];
    }

    public static function setActivadoPoint(int $negocioId, bool $activado, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago SET point_activado = ?, actualizado_por = ?, actualizado_en = NOW() WHERE negocio_id = ?',
            [$activado ? 1 : 0, $usuarioId, $negocioId]
        );
    }

    // ===================== Etapa 2: efectivo + IVA seleccionable =====================
    // Mismo Access Token y mismas máquinas que Point ya usa para tarjeta --
    // estos 3 interruptores solo deciden comportamiento, nunca credenciales.

    /** Solo si el cobro en efectivo por Point está activado Y hay un token guardado (el mismo de transferencias/Point). */
    public static function activadoPointCashPara(int $negocioId): bool
    {
        $fila = self::fila($negocioId);
        return (bool)$fila['point_cash_activado'] && !empty($fila['access_token_cifrado']);
    }

    public static function setActivadoPointCash(int $negocioId, bool $activado, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago SET point_cash_activado = ?, actualizado_por = ?, actualizado_en = NOW() WHERE negocio_id = ?',
            [$activado ? 1 : 0, $usuarioId, $negocioId]
        );
    }

    /** Si la vendedora puede elegir Afecta/Exenta desde la ventana Cobrar (si no, toda venta se manda como afecta). */
    public static function ivaSeleccionablePara(int $negocioId): bool
    {
        return (bool)self::fila($negocioId)['point_iva_seleccionable'];
    }

    public static function setIvaSeleccionable(int $negocioId, bool $activado, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago SET point_iva_seleccionable = ?, actualizado_por = ?, actualizado_en = NOW() WHERE negocio_id = ?',
            [$activado ? 1 : 0, $usuarioId, $negocioId]
        );
    }

    /** Si una orden de Point (tarjeta o efectivo) debe imprimir el comprobante del vendedor en la máquina. Por defecto, no ('no_ticket'). */
    public static function printAutomaticoPara(int $negocioId): bool
    {
        return (bool)self::fila($negocioId)['point_print_automatico'];
    }

    public static function setPrintAutomatico(int $negocioId, bool $activado, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago SET point_print_automatico = ?, actualizado_por = ?, actualizado_en = NOW() WHERE negocio_id = ?',
            [$activado ? 1 : 0, $usuarioId, $negocioId]
        );
    }

    public static function registrarPruebaPoint(int $negocioId, bool $ok, string $detalle): void
    {
        self::asegurarFila($negocioId);
        Database::consultar(
            'UPDATE negocio_mercadopago
                SET point_ultima_prueba_en = NOW(), point_ultima_prueba_ok = ?, point_ultima_prueba_detalle = ?
              WHERE negocio_id = ?',
            [$ok ? 1 : 0, mb_substr($detalle, 0, 255), $negocioId]
        );
    }

    /** El secreto de Webhooks en texto plano, solo para validar una firma recibida (nunca para una vista). */
    public static function webhookSecretPlano(int $negocioId, array $config): ?string
    {
        $fila = self::fila($negocioId);
        if (empty($fila['point_webhook_secret_cifrado'])) return null;
        require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
        $claveCruda = \clave_cifrado_desde_config($config);
        return \descifrar_secreto(
            $fila['point_webhook_secret_cifrado'], $fila['point_webhook_secret_iv'], $fila['point_webhook_secret_tag'], $claveCruda
        );
    }

    /** Cifra y guarda la clave secreta de Webhooks que Mercado Pago entrega en "Tus integraciones". */
    public static function guardarWebhookSecret(int $negocioId, string $secretoPlano, array $config, int $usuarioId): void
    {
        self::asegurarFila($negocioId);
        require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
        $claveCruda = \clave_cifrado_desde_config($config);
        $partes = \cifrar_secreto($secretoPlano, $claveCruda);
        Database::consultar(
            'UPDATE negocio_mercadopago
                SET point_webhook_secret_cifrado = ?, point_webhook_secret_iv = ?, point_webhook_secret_tag = ?,
                    actualizado_por = ?, actualizado_en = NOW()
              WHERE negocio_id = ?',
            [$partes['cifrado'], $partes['iv'], $partes['tag'], $usuarioId, $negocioId]
        );
    }
}
