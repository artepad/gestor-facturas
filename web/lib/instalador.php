<?php
declare(strict_types=1);

/**
 * Lógica del instalador web (instalar.php). Funciones puras/aisladas, sin
 * depender de config.php (que todavía no existe durante la instalación) ni
 * de App\Core\Database (que sí depende de config.php) -- ver web/CLAUDE.md,
 * sección "Instalador web".
 */

const INSTALADOR_MAX_INTENTOS = 5;
const INSTALADOR_BLOQUEO_SEG  = 15 * 60;
const INSTALADOR_TABLAS_PROPIAS = ['negocios', 'usuarios', 'facturas', 'configuracion', 'productos'];

/**
 * Carpeta donde viven la clave privada y el estado del instalador.
 * Preferentemente UN NIVEL ARRIBA de la raíz web (fuera del directorio
 * público, pero accesible por el Administrador de archivos de cPanel) --
 * si ese nivel no es escribible (ej. XAMPP local, permisos restringidos),
 * cae a una carpeta dentro de web/ bloqueada por su propio .htaccess
 * (mismo patrón que documentos/ y uploads/precios_fv/).
 */
function instalador_carpeta_privada(): string
{
    static $ruta = null;
    if ($ruta !== null) {
        return $ruta;
    }
    $raizWeb = dirname(__DIR__);
    $fueraDelPublico = dirname($raizWeb);
    if (@is_writable($fueraDelPublico)) {
        $ruta = $fueraDelPublico;
        return $ruta;
    }
    $fallback = $raizWeb . '/_privado';
    if (!is_dir($fallback)) {
        @mkdir($fallback, 0750);
    }
    if (!file_exists($fallback . '/.htaccess')) {
        @file_put_contents($fallback . '/.htaccess', "Require all denied\n");
    }
    $ruta = $fallback;
    return $ruta;
}

/**
 * Prefijo único por instalación (ej. "minimark-a1b2c3"), para que dos sitios
 * de este mismo sistema en la misma cuenta de hosting (ej. admin.minimark.cl
 * y app.minimark.cl, que ya conviven -- ver web/CLAUDE.md) nunca compartan
 * clave/estado aunque su "un nivel arriba" resulte ser la misma carpeta.
 */
function instalador_prefijo(): string
{
    static $prefijo = null;
    if ($prefijo !== null) {
        return $prefijo;
    }
    $raizWeb = dirname(__DIR__);
    $nombre = preg_replace('/[^a-z0-9]+/', '-', strtolower(basename($raizWeb)));
    $prefijo = trim((string)$nombre, '-') . '-' . substr(md5($raizWeb), 0, 8);
    return $prefijo;
}

function instalador_ruta_clave(): string
{
    return instalador_carpeta_privada() . '/instalador-' . instalador_prefijo() . '.clave';
}

function instalador_ruta_estado(): string
{
    return instalador_carpeta_privada() . '/instalador-' . instalador_prefijo() . '.estado.json';
}

function instalador_ruta_completado(): string
{
    return instalador_carpeta_privada() . '/instalador-' . instalador_prefijo() . '.completado';
}

function instalador_ruta_config(): string
{
    return dirname(__DIR__) . '/config.php';
}

/** Escritura atómica: nunca deja un archivo a medio escribir (tmp + rename). */
function instalador_escribir_atomico(string $ruta, string $contenido): bool
{
    $tmp = $ruta . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $contenido, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $ruta)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/* ===================== Clave privada de instalación ===================== */

/** La genera una sola vez; si ya existe, nunca la toca ni la regenera. */
function instalador_generar_clave_si_falta(): void
{
    $ruta = instalador_ruta_clave();
    if (file_exists($ruta)) {
        return;
    }
    instalador_escribir_atomico($ruta, bin2hex(random_bytes(32)));
    @chmod($ruta, 0640);
}

function instalador_clave_existe(): bool
{
    return file_exists(instalador_ruta_clave());
}

/** Borra la clave (la "invalida") -- se llama solo tras una instalación exitosa. */
function instalador_invalidar_clave(): void
{
    @unlink(instalador_ruta_clave());
}

function instalador_clave_valida(string $intento): bool
{
    $guardada = @file_get_contents(instalador_ruta_clave());
    return is_string($guardada) && $intento !== ''
        && hash_equals(trim($guardada), trim($intento));
}

/* ===================== Estado persistente (sin secretos) ===================== */

/**
 * JSON con SOLO datos no sensibles: intentos de clave, bloqueo temporal.
 * Nunca contiene contraseñas ni credenciales -- esas viven solo en
 * $_SESSION mientras dura el asistente (ver instalar.php).
 */
function instalador_leer_estado(): array
{
    $ruta = instalador_ruta_estado();
    if (!file_exists($ruta)) {
        return ['intentos_clave' => 0, 'bloqueado_hasta' => null];
    }
    $datos = json_decode((string)@file_get_contents($ruta), true);
    return is_array($datos) ? $datos : ['intentos_clave' => 0, 'bloqueado_hasta' => null];
}

function instalador_guardar_estado(array $cambios): void
{
    $estado = array_merge(instalador_leer_estado(), $cambios);
    instalador_escribir_atomico(instalador_ruta_estado(), json_encode($estado, JSON_PRETTY_PRINT));
}

/** Segundos restantes de bloqueo, o null si no está bloqueado. */
function instalador_segundos_bloqueo(): ?int
{
    $estado = instalador_leer_estado();
    $hasta = $estado['bloqueado_hasta'] ?? null;
    if (!is_int($hasta) || $hasta <= time()) {
        return null;
    }
    return $hasta - time();
}

function instalador_registrar_intento_fallido(): void
{
    $estado = instalador_leer_estado();
    $intentos = (int)($estado['intentos_clave'] ?? 0) + 1;
    $cambios = ['intentos_clave' => $intentos];
    if ($intentos >= INSTALADOR_MAX_INTENTOS) {
        $cambios['bloqueado_hasta'] = time() + INSTALADOR_BLOQUEO_SEG;
        $cambios['intentos_clave'] = 0;
    }
    instalador_guardar_estado($cambios);
}

function instalador_registrar_intento_exitoso(): void
{
    instalador_guardar_estado(['intentos_clave' => 0, 'bloqueado_hasta' => null]);
}

/* ===================== Marcador final (independiente de config.php) ===================== */

function instalador_completado(): bool
{
    return file_exists(instalador_ruta_completado()) || file_exists(instalador_ruta_config());
}

function instalador_marcar_completado(): void
{
    instalador_escribir_atomico(instalador_ruta_completado(), 'instalado_en=' . date('c') . "\n");
}

/* ===================== Requisitos (paso 1) ===================== */

function instalador_requisitos(): array
{
    $raizWeb = dirname(__DIR__);
    $extensiones = ['pdo_mysql', 'mbstring', 'openssl', 'zip', 'gd', 'fileinfo', 'json'];
    $items = [];

    $items[] = [
        'nombre' => 'Versión de PHP (mínimo 8.1)',
        'ok' => version_compare(PHP_VERSION, '8.1.0', '>='),
        'detalle' => PHP_VERSION,
        'bloqueante' => true,
    ];
    foreach ($extensiones as $ext) {
        $items[] = [
            'nombre' => "Extensión PHP: $ext",
            'ok' => extension_loaded($ext),
            'detalle' => extension_loaded($ext) ? 'Disponible' : 'No disponible',
            'bloqueante' => true,
        ];
    }
    $carpetasEscribibles = [
        'Carpeta raíz (para crear config.php)' => $raizWeb,
        'documentos/facturas' => $raizWeb . '/documentos/facturas',
        'documentos/respaldos' => $raizWeb . '/documentos/respaldos',
        'uploads/precios_fv' => $raizWeb . '/uploads/precios_fv',
        'logs' => $raizWeb . '/logs',
    ];
    foreach ($carpetasEscribibles as $nombre => $ruta) {
        $items[] = [
            'nombre' => "Permiso de escritura: $nombre",
            'ok' => is_dir($ruta) && is_writable($ruta),
            'detalle' => is_dir($ruta) ? (is_writable($ruta) ? 'Escribible' : 'Sin permiso de escritura') : 'La carpeta no existe',
            'bloqueante' => true,
        ];
    }
    $https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    $items[] = [
        'nombre' => 'Conexión segura (HTTPS)',
        'ok' => $https,
        'detalle' => $https ? 'Activo' : 'No detectado (normal en un ambiente de prueba local)',
        'bloqueante' => false,
    ];
    return $items;
}

function instalador_requisitos_ok(array $items): bool
{
    foreach ($items as $item) {
        if ($item['bloqueante'] && !$item['ok']) {
            return false;
        }
    }
    return true;
}

/* ===================== Conexión de prueba a MySQL ===================== */

/** Conexión propia, SIN pasar por config.php (que todavía no existe). */
function instalador_conectar(array $db): PDO
{
    $dsn = "mysql:host={$db['host']};dbname={$db['nombre']};charset=utf8mb4";
    $pdo = new PDO($dsn, $db['usuario'], $db['clave'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    try {
        $zona = new DateTimeZone('America/Santiago');
        $desfase = $zona->getOffset(new DateTime('now', $zona));
        $signo = $desfase < 0 ? '-' : '+';
        $desfase = abs($desfase);
        $txt = sprintf('%s%02d:%02d', $signo, intdiv($desfase, 3600), intdiv($desfase % 3600, 60));
        $pdo->exec('SET time_zone = ' . $pdo->quote($txt));
    } catch (Throwable) {
        // No crítico: solo afecta NOW()/TIMESTAMP de esta sesión de instalación.
    }
    return $pdo;
}

/**
 * Diagnóstico de la base de datos elegida, SIN tocarla:
 *  - 'vacia'              -> no tiene ninguna tabla, lista para instalar
 *  - 'nuestra_incompleta' -> tiene el marcador _instalador_estado sin terminar (instalación propia a medio hacer)
 *  - 'nuestra_completa'   -> ya tiene tablas de este sistema con datos reales (otra instalación ya hecha)
 *  - 'ajena'               -> tiene tablas que no son de este sistema (usada por otra cosa)
 */
function instalador_estado_bd(PDO $pdo): string
{
    $tablas = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    if (empty($tablas)) {
        return 'vacia';
    }
    if (in_array('_instalador_estado', $tablas, true)) {
        $fila = $pdo->query('SELECT completado_en FROM _instalador_estado WHERE id = 1')->fetch();
        if ($fila && $fila['completado_en'] === null) {
            return 'nuestra_incompleta';
        }
        return 'nuestra_completa';
    }
    $propias = array_intersect(INSTALADOR_TABLAS_PROPIAS, $tablas);
    if (!empty($propias)) {
        return 'nuestra_completa';
    }
    return 'ajena';
}

function instalador_iniciar_marca_bd(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS _instalador_estado (
            id INT PRIMARY KEY,
            iniciado_en DATETIME NOT NULL,
            completado_en DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $pdo->exec("INSERT IGNORE INTO _instalador_estado (id, iniciado_en) VALUES (1, NOW())");
}

function instalador_marcar_bd_completa(PDO $pdo): void
{
    try {
        $pdo->exec('UPDATE _instalador_estado SET completado_en = NOW() WHERE id = 1');
        $pdo->exec('DROP TABLE IF EXISTS _instalador_estado');
    } catch (Throwable) {
        // No crítico: config.php + el marcador de archivo ya bloquean reinstalar.
    }
}

/* ===================== Esquema ===================== */

/** Ejecuta lib/esquema.sql sentencia por sentencia (CREATE/ALTER). Idempotente (IF NOT EXISTS). */
function instalador_ejecutar_esquema(PDO $pdo): void
{
    $sql = (string)file_get_contents(__DIR__ . '/esquema.sql');
    $lineas = array_map(
        static fn(string $l) => preg_replace('/--.*$/', '', $l),
        explode("\n", $sql)
    );
    $sentencias = array_filter(array_map('trim', explode(';', implode("\n", $lineas))));
    foreach ($sentencias as $sentencia) {
        try {
            $pdo->exec($sentencia);
        } catch (PDOException $e) {
            // Las ~10 sentencias ALTER TABLE ... ADD CONSTRAINT del final de
            // esquema.sql (ver su comentario inicial) NO son "IF NOT EXISTS":
            // al reanudar una instalación sobre una base que ya las tenía de
            // un intento anterior, fallan con "ya existe" -- es esperable y
            // seguro ignorarlo. Cualquier otro error sí se propaga.
            $esAgregarConstraint = stripos($sentencia, 'ALTER TABLE') === 0
                && stripos($sentencia, 'ADD CONSTRAINT') !== false;
            if (!$esAgregarConstraint) {
                throw $e;
            }
        }
    }
}

/* ===================== Negocio(s) y administrador ===================== */

function instalador_slug(string $nombre): string
{
    $slug = strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT', $nombre));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim($slug, '-') ?: ('negocio-' . bin2hex(random_bytes(3)));
}

/** Crea el negocio, o reutiliza el que ya haya quedado de un intento anterior (mismo slug). */
function instalador_crear_negocio_o_reusar(PDO $pdo, array $datos, bool $controlStock): int
{
    $slug = instalador_slug($datos['nombre']);
    $st = $pdo->prepare('SELECT id FROM negocios WHERE slug = ?');
    $st->execute([$slug]);
    $existente = $st->fetchColumn();
    if ($existente) {
        return (int)$existente;
    }
    $st = $pdo->prepare(
        'INSERT INTO negocios (slug, nombre, rut, telefono, direccion, correo, activo, control_stock)
         VALUES (?, ?, ?, ?, ?, ?, 1, ?)'
    );
    $st->execute([
        $slug, $datos['nombre'],
        $datos['rut'] !== '' ? $datos['rut'] : null,
        $datos['telefono'] !== '' ? $datos['telefono'] : null,
        $datos['direccion'] !== '' ? $datos['direccion'] : null,
        $datos['correo'] !== '' ? $datos['correo'] : null,
        $controlStock ? 1 : 0,
    ]);
    return (int)$pdo->lastInsertId();
}

/** Crea el admin, o actualiza el hash si ya existía (mismo correo) de un intento anterior interrumpido. */
function instalador_crear_admin_o_reusar(PDO $pdo, string $nombre, string $email, string $hashClave): int
{
    $st = $pdo->prepare(
        "INSERT INTO usuarios (email, password_hash, nombre, rol, activo)
         VALUES (?, ?, ?, 'admin', 1)
         ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), nombre = VALUES(nombre), rol = 'admin'"
    );
    $st->execute([$email, $hashClave, $nombre]);
    $id = $pdo->lastInsertId();
    if ((int)$id === 0) {
        $st = $pdo->prepare('SELECT id FROM usuarios WHERE email = ?');
        $st->execute([$email]);
        return (int)$st->fetchColumn();
    }
    return (int)$id;
}

/* ===================== config.php ===================== */

function instalador_generar_config_php(array $db): string
{
    $setupKey = bin2hex(random_bytes(32));
    $claveCifrado = base64_encode(random_bytes(32));
    $partes = [
        "'db' => [",
        "    'host'    => " . var_export($db['host'], true) . ',',
        "    'nombre'  => " . var_export($db['nombre'], true) . ',',
        "    'usuario' => " . var_export($db['usuario'], true) . ',',
        "    'clave'   => " . var_export($db['clave'], true) . ',',
        "    'charset' => 'utf8mb4',",
        '],',
        "'setup_key' => " . var_export($setupKey, true) . ',',
        "'carpeta_pdf' => __DIR__ . '/documentos/facturas',",
        "'anthropic' => ['api_key' => '', 'modelo' => 'claude-haiku-4-5-20251001'],",
        "'clave_cifrado' => " . var_export($claveCifrado, true) . ',',
    ];
    return "<?php\n/**\n * Generado por instalar.php el " . date('c') . ".\n"
        . " * NO se sube a git (ver .gitignore).\n */\nreturn [\n    "
        . implode("\n    ", $partes) . "\n];\n";
}

function instalador_escribir_config(string $contenido): bool
{
    return instalador_escribir_atomico(instalador_ruta_config(), $contenido);
}

/* ===================== Bloqueo entre procesos (dos instalaciones a la vez) ===================== */

/** Toma un flock exclusivo sobre el archivo de estado, esperando hasta $tope segundos. */
function instalador_tomar_cerrojo(int $tope = 10)
{
    $ruta = instalador_carpeta_privada() . '/instalador-' . instalador_prefijo() . '.lock';
    $fh = @fopen($ruta, 'c');
    if ($fh === false) {
        return null;
    }
    $inicio = time();
    while (!flock($fh, LOCK_EX | LOCK_NB)) {
        if (time() - $inicio >= $tope) {
            fclose($fh);
            return false; // ocupado
        }
        usleep(200_000);
    }
    return $fh;
}

function instalador_liberar_cerrojo($fh): void
{
    if (is_resource($fh)) {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}
