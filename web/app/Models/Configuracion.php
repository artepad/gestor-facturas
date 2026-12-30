<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

require_once dirname(__DIR__, 2) . '/lib/ia_modelos.php';

/**
 * Configuración global del sistema (fila única, id=1 — ver lib/esquema.sql).
 * Hoy solo cubre Inteligencia artificial (Fase 3 del módulo Configuración);
 * Respaldos/Auditoría de las fases siguientes no necesitan fila propia acá.
 */
final class Configuracion
{
    private static function fila(): array
    {
        $fila = Database::uno('SELECT * FROM configuracion WHERE id = 1');
        return $fila ?? [
            'ia_activada' => 1, 'ia_modelo' => null,
            'ia_api_key_cifrada' => null, 'ia_api_key_iv' => null, 'ia_api_key_tag' => null,
            'ia_ultima_prueba_en' => null, 'ia_ultima_prueba_ok' => null, 'ia_ultima_prueba_detalle' => null,
        ];
    }

    /**
     * Identificador único y estable de ESTA instalación (ver web/CLAUDE.md
     * "Identificador de instalación"). Se genera una sola vez (la primera
     * vez que algo lo pide — típicamente al servir el catálogo del POS, o
     * antes vía migrar.php) y queda fijo para siempre: no una actualización
     * de código ni una migración lo cambian. Sirve para que el navegador de
     * un celular detecte si está hablando con una instalación distinta a
     * la que tenía guardada (otra base de datos restaurada, otro negocio) y
     * para que el servidor rechace sincronizar ventas que digan venir de
     * otra instalación en vez de reasignarlas en silencio.
     */
    public static function instalacionId(): string
    {
        $actual = Database::valor('SELECT instalacion_id FROM configuracion WHERE id = 1');
        if (is_string($actual) && $actual !== '') return $actual;

        $nuevo = self::generarUuid();
        // INSERT ... ON DUPLICATE: cubre tanto "la fila id=1 todavía no
        // existe" (instalación recién migrada) como "ya existe pero la
        // columna está en NULL" (se acaba de agregar la columna). El
        // COALESCE evita pisar un valor que otro proceso haya generado
        // justo antes (nunca se sobrescribe uno ya puesto).
        Database::consultar(
            'INSERT INTO configuracion (id, instalacion_id) VALUES (1, ?)
             ON DUPLICATE KEY UPDATE instalacion_id = COALESCE(instalacion_id, VALUES(instalacion_id))',
            [$nuevo]
        );
        return (string)Database::valor('SELECT instalacion_id FROM configuracion WHERE id = 1');
    }

    private static function generarUuid(): string
    {
        $datos = random_bytes(16);
        $datos[6] = chr((ord($datos[6]) & 0x0f) | 0x40);
        $datos[8] = chr((ord($datos[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($datos), 4));
    }

    /**
     * Configuración de IA lista para usar: si hay una clave propia guardada
     * (cifrada en la BD) se descifra y se usa esa + su modelo; si no, se
     * cae a config.php['anthropic'] tal cual (compatibilidad hacia atrás,
     * cero cambios de comportamiento mientras nadie configure nada nuevo
     * desde esta pantalla).
     *
     * @return array{activada: bool, modelo: string, api_key: string, usa_clave_propia: bool,
     *               ultima_prueba_en: ?string, ultima_prueba_ok: ?bool, ultima_prueba_detalle: ?string}
     */
    public static function obtenerIa(array $config): array
    {
        $fila = self::fila();
        $anthropicConfig = $config['anthropic'] ?? [];

        $usaClavePropia = !empty($fila['ia_api_key_cifrada']);
        if ($usaClavePropia) {
            require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
            try {
                $apiKey = \descifrar_secreto(
                    $fila['ia_api_key_cifrada'], $fila['ia_api_key_iv'], $fila['ia_api_key_tag'],
                    \clave_cifrado_desde_config($config)
                );
            } catch (\RuntimeException $e) {
                // config.php perdió o cambió su clave_cifrado: se trata como "sin clave",
                // para que Configuración siga abriendo y se pueda pegar una nueva.
                error_log('Clave de IA ilegible: ' . $e->getMessage());
                $apiKey = '';
            }
        } else {
            $apiKey = (string)($anthropicConfig['api_key'] ?? '');
        }

        return [
            'activada' => (bool)$fila['ia_activada'],
            // El 'modelo' que traiga un config.php antiguo ya no se usa: ver lib/ia_modelos.php.
            'modelo' => $fila['ia_modelo'] ?: IA_MODELO_PREDETERMINADO,
            'api_key' => $apiKey,
            'usa_clave_propia' => $usaClavePropia,
            'ultima_prueba_en' => $fila['ia_ultima_prueba_en'],
            'ultima_prueba_ok' => $fila['ia_ultima_prueba_ok'] === null ? null : (bool)$fila['ia_ultima_prueba_ok'],
            'ultima_prueba_detalle' => $fila['ia_ultima_prueba_detalle'],
        ];
    }

    /** Solo si la IA de "Agregar factura" está habilitada -- consulta barata, sin descifrar nada. */
    public static function iaActivada(): bool
    {
        $fila = self::fila();
        return (bool)$fila['ia_activada'];
    }

    private static function asegurarFila(): void
    {
        Database::consultar(
            'INSERT IGNORE INTO configuracion (id, ia_activada) VALUES (1, 1)'
        );
    }

    /** Cifra y guarda una clave nueva, ya validada (probada con éxito) por el Controlador. */
    public static function guardarApiKey(string $apiKeyPlano, array $config, int $usuarioId): void
    {
        self::asegurarFila();
        require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
        $claveCruda = \clave_cifrado_desde_config($config);
        $partes = \cifrar_secreto($apiKeyPlano, $claveCruda);
        Database::consultar(
            'UPDATE configuracion
                SET ia_api_key_cifrada = ?, ia_api_key_iv = ?, ia_api_key_tag = ?,
                    actualizado_por = ?, actualizado_en = NOW()
              WHERE id = 1',
            [$partes['cifrado'], $partes['iv'], $partes['tag'], $usuarioId]
        );
    }

    /** El predeterminado se guarda como NULL: así sigue a lib/ia_modelos.php si algún día cambia. */
    public static function guardarModelo(string $modelo, int $usuarioId): void
    {
        self::asegurarFila();
        Database::consultar(
            'UPDATE configuracion SET ia_modelo = ?, actualizado_por = ?, actualizado_en = NOW() WHERE id = 1',
            [$modelo === IA_MODELO_PREDETERMINADO ? null : $modelo, $usuarioId]
        );
    }

    public static function setActivada(bool $activada, int $usuarioId): void
    {
        self::asegurarFila();
        Database::consultar(
            'UPDATE configuracion SET ia_activada = ?, actualizado_por = ?, actualizado_en = NOW() WHERE id = 1',
            [$activada ? 1 : 0, $usuarioId]
        );
    }

    /** Nunca recibe la clave: solo el resultado (ok/no) y un detalle corto, legible, sin secretos. */
    public static function registrarPruebaIa(bool $ok, string $detalle): void
    {
        self::asegurarFila();
        Database::consultar(
            'UPDATE configuracion
                SET ia_ultima_prueba_en = NOW(), ia_ultima_prueba_ok = ?, ia_ultima_prueba_detalle = ?
              WHERE id = 1',
            [$ok ? 1 : 0, mb_substr($detalle, 0, 255)]
        );
    }

    /** Facturas que entraron por el camino de IA (origen='web') -- ver web/CLAUDE.md. */
    public static function contarFacturasProcesadasPorIa(): int
    {
        return (int)Database::valor("SELECT COUNT(*) FROM facturas WHERE origen = 'web'");
    }
}
