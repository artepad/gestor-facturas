<?php
declare(strict_types=1);

/**
 * Cifrado simétrico AES-256-GCM para secretos guardados en la base de datos
 * (hoy solo la clave de la API de Claude, tabla `configuracion`). Se guardan
 * los TRES componentes por separado (texto cifrado + IV + tag de
 * autenticación de GCM): sin el tag no se puede verificar integridad ni
 * descifrar, así que nunca basta con guardar solo el texto cifrado.
 *
 * La clave de cifrado vive en config.php['clave_cifrado'] (gitignored,
 * igual que el resto de config.php) — nunca en la base de datos, nunca en
 * esta tabla. Si falta, se lanza una excepción clara en vez de guardar/leer
 * nada a medias.
 */

const CIFRADO_ALGORITMO = 'aes-256-gcm';

/** La clave de cifrado en bruto (32 bytes), a partir de config.php['clave_cifrado'] (base64). */
function clave_cifrado_desde_config(array $config): string
{
    $claveB64 = (string)($config['clave_cifrado'] ?? '');
    if ($claveB64 === '') {
        throw new RuntimeException(
            "Falta 'clave_cifrado' en config.php. Agrega una línea como "
            . "'clave_cifrado' => '...clave aleatoria de 32 bytes en base64...', "
            . 'y no la compartas ni la subas a git.'
        );
    }
    $clave = base64_decode($claveB64, true);
    if ($clave === false || strlen($clave) !== 32) {
        throw new RuntimeException("'clave_cifrado' en config.php no es válida (debe ser 32 bytes en base64).");
    }
    return $clave;
}

/**
 * Cifra un texto en claro. Devuelve los tres componentes en base64, listos
 * para guardar cada uno en su propia columna.
 *
 * @return array{cifrado: string, iv: string, tag: string}
 */
function cifrar_secreto(string $textoPlano, string $claveCruda): array
{
    $iv = random_bytes(12); // tamaño recomendado de IV para GCM
    $tag = '';
    $cifrado = openssl_encrypt($textoPlano, CIFRADO_ALGORITMO, $claveCruda, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cifrado === false) {
        throw new RuntimeException('No se pudo cifrar el dato.');
    }
    return [
        'cifrado' => base64_encode($cifrado),
        'iv' => base64_encode($iv),
        'tag' => base64_encode($tag),
    ];
}

/** Descifra los tres componentes de vuelta al texto plano original. */
function descifrar_secreto(string $cifradoB64, string $ivB64, string $tagB64, string $claveCruda): string
{
    $cifrado = base64_decode($cifradoB64, true);
    $iv = base64_decode($ivB64, true);
    $tag = base64_decode($tagB64, true);
    if ($cifrado === false || $iv === false || $tag === false) {
        throw new RuntimeException('Dato cifrado inválido o corrupto.');
    }
    $texto = openssl_decrypt($cifrado, CIFRADO_ALGORITMO, $claveCruda, OPENSSL_RAW_DATA, $iv, $tag);
    if ($texto === false) {
        throw new RuntimeException('No se pudo descifrar (clave de cifrado incorrecta o dato corrupto).');
    }
    return $texto;
}
