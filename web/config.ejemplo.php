<?php
/**
 * Configuracion del servidor. COPIA este archivo como "config.php" y pon
 * tus datos reales. config.php NO se sube a GitHub (esta en .gitignore).
 */

return [
    // --- Conexion a la base de datos MySQL (datos de cPanel) ---
    'db' => [
        'host'    => 'localhost',                 // en HostGator casi siempre localhost
        'nombre'  => 'migue492_minimark',
        'usuario' => 'migue492_admin',
        'clave'   => 'PON_AQUI_TU_PASSWORD',      // la que creaste en cPanel
        'charset' => 'utf8mb4',
    ],

    // --- Clave interna del sistema (invéntala, larga y única por servidor) ---
    // setup.php ya no existe (se borró del repo, 2026-11-08): hoy esta clave
    // se usa como sal del hash de IP para el bloqueo de intentos de login
    // fallidos (lib/auth.php) y como clave de acceso de scripts de un solo
    // uso que puedas necesitar a futuro. Nunca reutilizar la de otro ambiente.
    'setup_key' => 'CAMBIA_ESTA_CLAVE_POR_UNA_LARGA_Y_SECRETA',

    // --- Carpeta donde se guardan los PDF subidos (relativa a este archivo) ---
    // Estructura: documentos/facturas/{slug del negocio}/{año}/{mes}/{uuid}.pdf
    'carpeta_pdf' => __DIR__ . '/documentos/facturas',

    // --- IA para "Nueva factura" (subida directa en la web) ---
    // Misma cuenta/clave que usa el programa de escritorio (ver .env en la
    // raíz del repo, ANTHROPIC_API_KEY), solo que acá la web la llama directo
    // por su cuenta vía curl. Ver web/lib/factura_ia.php.
    'anthropic' => [
        'api_key' => 'PON_AQUI_TU_ANTHROPIC_API_KEY',
        // El modelo no va aquí: se define en web/lib/ia_modelos.php.
    ],

    // --- Clave de cifrado para secretos guardados en la BD (Configuración
    // → Inteligencia artificial, 2026-12-10) ---
    // Hoy solo cifra la clave de la API de Claude cuando se reemplaza desde
    // esa pantalla (AES-256-GCM, ver web/lib/cifrado.php). Debe ser una
    // cadena en base64 de EXACTAMENTE 32 bytes al decodificarla. Generarla
    // una sola vez por servidor (nunca reusar la de otro ambiente) con:
    //   php -r "echo base64_encode(random_bytes(32));"
    // No la pierdas: sin ella no se puede descifrar ninguna clave ya guardada.
    'clave_cifrado' => 'PON_AQUI_UNA_CLAVE_DE_32_BYTES_EN_BASE64',
];
