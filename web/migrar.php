<?php
/**
 * Migraciones de la base de datos del servidor (cambios de esquema sobre
 * bases ya existentes). Es idempotente: solo aplica lo que falta.
 *
 *   https://admin.minimark.cl/migrar.php   (requiere admin logueado)
 *
 * Puedes dejarlo: solo lo corre un admin autenticado y no rompe nada si
 * ya está todo migrado.
 */

require __DIR__ . '/app/bootstrap.php';   // autoload App\Core\* (Session) + lib/auth.php (transitivo)

$usuario = exigir_login();
if (($usuario['rol'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Solo un administrador puede ejecutar migraciones.');
}

// Pantalla de confirmación en GET (no ejecuta nada todavía); la migración
// real solo corre por POST con token CSRF válido -- antes cualquiera con la
// sesión de un admin ya abierta (ej. un enlace viejo guardado, un clic por
// error) disparaba los cambios con solo visitar la URL.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    ?>
<!doctype html>
<html lang="es"><head><meta charset="utf-8"><title>Migrar base de datos — Minimark</title></head>
<body style="font-family:system-ui,sans-serif;max-width:640px;margin:48px auto;line-height:1.5;color:#2c3e50">
    <h1>Migrar base de datos</h1>
    <p>Aplica las actualizaciones pendientes de la base de datos (columnas y
       tablas nuevas que necesita la versión actual del sistema). Es
       idempotente: si ya está todo al día, no hace nada. Se recomienda
       hacer un respaldo de la base de datos antes de continuar
       (Configuración → Respaldos).</p>
    <p>Usuario: <strong><?= e($usuario['nombre'] ?? $usuario['email'] ?? '') ?></strong></p>
    <form method="post">
        <?= campo_csrf() ?>
        <button type="submit" style="padding:10px 20px;font-size:15px;cursor:pointer">
            Confirmar y ejecutar migración
        </button>
    </form>
</body></html>
    <?php
    exit;
}

if (!\App\Core\Session::csrfValido($_POST['_token'] ?? null)) {
    http_response_code(403);
    exit('Token de seguridad inválido o vencido. Vuelve a la pantalla anterior e inténtalo de nuevo.');
}

header('Content-Type: text/plain; charset=utf-8');
$pdo = obtener_pdo();

/** Devuelve true si la tabla ya tiene la columna. */
function tiene_columna(PDO $pdo, string $tabla, string $col): bool
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $st->execute([$tabla, $col]);
    return (int)$st->fetchColumn() > 0;
}

function agregar_columna(PDO $pdo, string $tabla, string $col, string $def): void
{
    if (tiene_columna($pdo, $tabla, $col)) {
        echo "  - $tabla.$col ya existe\n";
        return;
    }
    $pdo->exec("ALTER TABLE $tabla ADD COLUMN $col $def");
    echo "  + $tabla.$col agregada\n";
}

function quitar_columna(PDO $pdo, string $tabla, string $col): void
{
    if (!tiene_columna($pdo, $tabla, $col)) {
        echo "  - $tabla.$col ya no existe\n";
        return;
    }
    $pdo->exec("ALTER TABLE $tabla DROP COLUMN $col");
    echo "  + $tabla.$col eliminada\n";
}

/** Devuelve true si la tabla existe en la base actual. */
function tiene_tabla(PDO $pdo, string $tabla): bool
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $st->execute([$tabla]);
    return (int)$st->fetchColumn() > 0;
}

/** Devuelve true si la tabla ya tiene ese índice (por nombre). */
function tiene_indice(PDO $pdo, string $tabla, string $indice): bool
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?"
    );
    $st->execute([$tabla, $indice]);
    return (int)$st->fetchColumn() > 0;
}

/** Nombre de la clave foránea de una columna, o null si no tiene. */
function nombre_fk(PDO $pdo, string $tabla, string $col): ?string
{
    $st = $pdo->prepare(
        "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
           AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1"
    );
    $st->execute([$tabla, $col]);
    return $st->fetchColumn() ?: null;
}

echo "== Migraciones ==\n\n";
echo "[Perfil de negocios]\n";
agregar_columna($pdo, 'negocios', 'rut',       "VARCHAR(20) NULL AFTER nombre");
agregar_columna($pdo, 'negocios', 'telefono',  "VARCHAR(40) NULL AFTER rut");
agregar_columna($pdo, 'negocios', 'direccion', "VARCHAR(255) NULL AFTER telefono");
agregar_columna($pdo, 'negocios', 'correo',    "VARCHAR(150) NULL AFTER direccion");
agregar_columna($pdo, 'negocios', 'activo',    "TINYINT(1) NOT NULL DEFAULT 1 AFTER correo");

echo "\n[Modulo Fiados]\n";
// Crea las tablas del modulo Fiados si faltan (CREATE TABLE IF NOT EXISTS es
// idempotente: no toca las que ya existen).
$tablasFiados = [
    'clientes' => "CREATE TABLE IF NOT EXISTS clientes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NOT NULL,
        nombre VARCHAR(100) NOT NULL, apellido VARCHAR(100) NULL,
        telefono VARCHAR(40) NULL, direccion VARCHAR(255) NULL, correo VARCHAR(150) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1, creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        INDEX idx_cliente_negocio (negocio_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'fiados' => "CREATE TABLE IF NOT EXISTS fiados (
        id INT AUTO_INCREMENT PRIMARY KEY, cliente_id INT NOT NULL,
        fecha DATE NOT NULL, monto DECIMAL(14,2) NOT NULL, descripcion VARCHAR(255) NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
        INDEX idx_fiado_cliente (cliente_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'abonos' => "CREATE TABLE IF NOT EXISTS abonos (
        id INT AUTO_INCREMENT PRIMARY KEY, cliente_id INT NOT NULL,
        fecha DATE NOT NULL, monto DECIMAL(14,2) NOT NULL, nota VARCHAR(255) NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
        INDEX idx_abono_cliente (cliente_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tablasFiados as $nombre => $ddl) {
    $pdo->exec($ddl);
    echo "  ~ tabla $nombre lista\n";
}

echo "\n[Auditoria]\n";
// Rastro de acciones sensibles (idempotente). Igual que lib/esquema.sql.
$pdo->exec("CREATE TABLE IF NOT EXISTS auditoria (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT NULL,
    usuario_nombre VARCHAR(120) NULL,
    rol VARCHAR(20) NULL,
    modulo VARCHAR(30) NOT NULL,
    accion VARCHAR(40) NOT NULL,
    cliente_id INT NULL,
    descripcion VARCHAR(255) NULL,
    detalle TEXT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_aud_modulo (modulo, creado_en),
    INDEX idx_aud_cliente (cliente_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla auditoria lista\n";

echo "\n[Roles y permisos]\n";
// rol como VARCHAR (permite nuevos roles sin ALTER) y migra 'sucursal' -> 'vendedor'
$tipoRol = $pdo->query(
    "SELECT DATA_TYPE FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol'"
)->fetchColumn();
if (strtolower((string)$tipoRol) !== 'varchar') {
    $pdo->exec("ALTER TABLE usuarios MODIFY rol VARCHAR(20) NOT NULL DEFAULT 'vendedor'");
    echo "  + usuarios.rol convertido a VARCHAR(20)\n";
} else {
    echo "  - usuarios.rol ya es VARCHAR\n";
}
$conv = $pdo->exec("UPDATE usuarios SET rol='vendedor' WHERE rol='sucursal'");
echo "  ~ usuarios 'sucursal' -> 'vendedor': $conv\n";

echo "\n[Modulo Ingresos (cortes de Eleventa)]\n";
// Crea las tablas del modulo Ingresos si faltan (idempotente). Mismas
// definiciones que lib/esquema.sql.
$tablasIngresos = [
    'correos_corte' => "CREATE TABLE IF NOT EXISTS correos_corte (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NULL,
        message_id VARCHAR(255) NULL UNIQUE,
        remitente VARCHAR(255) NULL, destinatario VARCHAR(255) NULL, asunto VARCHAR(255) NULL,
        recibido_en DATETIME NULL,
        cuerpo MEDIUMTEXT,
        origen VARCHAR(10) NOT NULL DEFAULT 'imap',
        estado VARCHAR(15) NOT NULL DEFAULT 'pendiente',
        error TEXT NULL, procesado_en DATETIME NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE SET NULL,
        INDEX idx_correo_estado (estado)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'cajeros' => "CREATE TABLE IF NOT EXISTS cajeros (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NOT NULL,
        nombre VARCHAR(150) NOT NULL,
        usuario_id INT NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_cajero (negocio_id, nombre),
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'cortes' => "CREATE TABLE IF NOT EXISTS cortes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NOT NULL,
        correo_id INT NULL,
        cajero_id INT NULL,
        caja VARCHAR(80) NULL,
        abierto_en DATETIME NULL,
        cerrado_en DATETIME NOT NULL,
        ventas_totales DECIMAL(14,2) NULL,
        ganancia DECIMAL(14,2) NULL,
        numero_ventas INT NULL,
        fondo_caja DECIMAL(14,2) NULL,
        ventas_efectivo DECIMAL(14,2) NULL,
        abonos_efectivo DECIMAL(14,2) NULL,
        entradas_caja DECIMAL(14,2) NULL,
        salidas_caja DECIMAL(14,2) NULL,
        efectivo_esperado DECIMAL(14,2) NULL,
        ventas_tarjeta DECIMAL(14,2) NULL,
        ventas_credito DECIMAL(14,2) NULL,
        ventas_vales DECIMAL(14,2) NULL,
        ventas_transferencia DECIMAL(14,2) NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_corte (negocio_id, cerrado_en, cajero_id),
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (correo_id)  REFERENCES correos_corte(id) ON DELETE SET NULL,
        FOREIGN KEY (cajero_id)  REFERENCES cajeros(id) ON DELETE SET NULL,
        INDEX idx_corte_negocio_fecha (negocio_id, cerrado_en)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'corte_movimientos' => "CREATE TABLE IF NOT EXISTS corte_movimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        corte_id INT NOT NULL,
        tipo VARCHAR(10) NOT NULL,
        hora VARCHAR(10) NULL,
        descripcion VARCHAR(255) NULL,
        monto DECIMAL(14,2) NOT NULL,
        FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'corte_departamentos' => "CREATE TABLE IF NOT EXISTS corte_departamentos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        corte_id INT NOT NULL,
        departamento VARCHAR(150) NOT NULL,
        monto DECIMAL(14,2) NOT NULL,
        FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE CASCADE
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tablasIngresos as $nombre => $ddl) {
    $pdo->exec($ddl);
    echo "  ~ tabla $nombre lista\n";
}

echo "\n[Base de Datos de Productos (catalogo Eleventa)]\n";
// Crea las tablas del catalogo de productos si faltan (idempotente). Mismas
// definiciones que lib/esquema.sql.
$tablasProductos = [
    'productos' => "CREATE TABLE IF NOT EXISTS productos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NOT NULL,
        codigo VARCHAR(40) NOT NULL,
        nombre VARCHAR(255) NOT NULL,
        precio_costo DECIMAL(14,2) NULL,
        precio_venta DECIMAL(14,2) NULL,
        precio_mayoreo DECIMAL(14,2) NULL,
        departamento VARCHAR(150) NULL,
        tipo_venta VARCHAR(30) NULL,
        carga_id INT NULL,
        UNIQUE KEY uq_producto (negocio_id, codigo),
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        INDEX idx_producto_negocio (negocio_id),
        INDEX idx_producto_nombre (negocio_id, nombre)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'producto_cargas' => "CREATE TABLE IF NOT EXISTS producto_cargas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NOT NULL,
        archivo_nombre VARCHAR(255) NULL,
        total_productos INT NOT NULL DEFAULT 0,
        total_omitidos INT NOT NULL DEFAULT 0,
        cargado_por INT NULL,
        cargado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (cargado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
        INDEX idx_carga_negocio (negocio_id, cargado_en)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tablasProductos as $nombre => $ddl) {
    $pdo->exec($ddl);
    echo "  ~ tabla $nombre lista\n";
}

echo "\n[Modulo Gastos]\n";
// Crea las tablas del modulo Gastos si faltan (idempotente). Mismas
// definiciones que lib/esquema.sql. Orden importa por las FKs.
$tablasGastos = [
    'categorias_gasto' => "CREATE TABLE IF NOT EXISTS categorias_gasto (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(80) NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        orden INT NOT NULL DEFAULT 0,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_categoria_gasto (nombre)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'gastos' => "CREATE TABLE IF NOT EXISTS gastos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        negocio_id INT NOT NULL,
        categoria_id INT NOT NULL,
        fecha DATE NOT NULL,
        monto DECIMAL(14,2) NOT NULL,
        descripcion VARCHAR(255) NULL,
        creado_por INT NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (categoria_id) REFERENCES categorias_gasto(id) ON DELETE RESTRICT,
        FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
        INDEX idx_gasto_negocio_fecha (negocio_id, fecha)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tablasGastos as $nombre => $ddl) {
    $pdo->exec($ddl);
    echo "  ~ tabla $nombre lista\n";
}
$semilla = $pdo->exec(
    "INSERT IGNORE INTO categorias_gasto (nombre, orden) VALUES
       ('Agua', 10), ('Luz', 20), ('Gas', 30), ('Sueldos', 40),
       ('Arriendo', 50), ('Internet/Teléfono', 60), ('Mantención', 70),
       ('Gastos de caja', 80), ('Otros', 999)"
);
echo "  ~ categorias base sembradas (nuevas: $semilla)\n";

echo "\n[Modulo Frutas y Verduras]\n";
// Lista de precios compartida (sin negocio_id). Idempotente.
$pdo->exec("CREATE TABLE IF NOT EXISTS precios_fv (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    precio DECIMAL(14,2) NOT NULL,
    unidad VARCHAR(20) NOT NULL DEFAULT 'kilo',
    observacion VARCHAR(255) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    actualizado_por INT NULL,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_precio_nombre (nombre)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla precios_fv lista\n";

echo "\n[Modulo Ventas / POS]\n";
// Etapa 1 del POS (ver web/docs/POS_DISENO.md). Solo agrega: no toca datos ni
// tablas existentes. Las columnas de stock quedan en 0 y sin usar hasta que
// se active el control de inventario (Etapa 4).
agregar_columna($pdo, 'negocios',  'control_stock', "TINYINT(1) NOT NULL DEFAULT 0");
// productos.stock/stock_minimo son transitorias: solo existieron mientras el
// catalogo todavia era por-negocio (con 'negocio_id'); el bloque "Catalogo
// compartido entre negocios" mas abajo las elimina en cuanto unifica el
// catalogo y las reemplaza por producto_stock (que SI vive en esquema.sql,
// stock por negocio real). Una instalacion limpia (lib/esquema.sql) nace ya
// unificada -- sin 'negocio_id' -- asi que agregarlas aqui sin esta guarda
// las recreaba de la nada en cada instalacion nueva, sin que nada las fuera
// a usar ni a borrar despues (encontrado 2026-12-22: ver web/CLAUDE.md).
if (tiene_columna($pdo, 'productos', 'negocio_id')) {
    agregar_columna($pdo, 'productos', 'stock',        "DECIMAL(14,3) NOT NULL DEFAULT 0");
    agregar_columna($pdo, 'productos', 'stock_minimo', "DECIMAL(14,3) NULL");
} else {
    // Limpieza (2026-12-26, auditoria de BD previa a v1.1.0): en una
    // instalacion que ya se unifico ANTES del 2026-12-22 (ver comentario de
    // arriba), 'negocio_id' ya no existe, asi que el DROP COLUMN de mas
    // abajo (bloque "Catalogo compartido entre negocios") nunca vuelve a
    // correr para ella -- estas dos columnas quedaban pegadas para siempre,
    // sin uso real (confirmado: ningun codigo las lee ni las escribe, el
    // stock real vive en producto_stock). Mismo DROP, fuera de esa rama,
    // para que tambien se limpien ahi.
    foreach (['stock', 'stock_minimo'] as $c) {
        if (tiene_columna($pdo, 'productos', $c)) {
            $pdo->exec("ALTER TABLE productos DROP COLUMN $c");
            echo "  - productos.$c (residual de antes de unificar el catalogo) eliminada\n";
        }
    }
}
agregar_columna($pdo, 'productos', 'activo',        "TINYINT(1) NOT NULL DEFAULT 1");
agregar_columna($pdo, 'productos', 'afecto_iva',    "TINYINT(1) NOT NULL DEFAULT 1");
// El corte que genera el POS al cerrar caja aporta dos datos que el de
// Eleventa no trae (quedan NULL en los cortes que llegan por correo).
agregar_columna($pdo, 'cortes', 'recaudado_efectivo', "DECIMAL(14,2) NULL");
agregar_columna($pdo, 'cortes', 'diferencia',         "DECIMAL(14,2) NULL");

// Tablas del POS. El orden importa por las claves foraneas:
// caja_sesiones -> ventas -> venta_items/venta_pagos/ventas_espera.
$tablasPos = [
    'caja_sesiones' => "CREATE TABLE IF NOT EXISTS caja_sesiones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        uuid CHAR(36) NOT NULL UNIQUE,
        negocio_id INT NOT NULL,
        caja VARCHAR(80) NULL,
        usuario_apertura INT NULL,
        fondo_inicial DECIMAL(14,2) NOT NULL DEFAULT 0,
        abierto_en DATETIME NOT NULL,
        usuario_cierre INT NULL,
        cerrado_en DATETIME NULL,
        efectivo_contado DECIMAL(14,2) NULL,
        efectivo_esperado DECIMAL(14,2) NULL,
        diferencia DECIMAL(14,2) NULL,
        estado VARCHAR(8) NOT NULL DEFAULT 'abierta',
        corte_id INT NULL,
        nota VARCHAR(255) NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (usuario_apertura) REFERENCES usuarios(id) ON DELETE SET NULL,
        FOREIGN KEY (usuario_cierre) REFERENCES usuarios(id) ON DELETE SET NULL,
        FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE SET NULL,
        INDEX idx_sesion_negocio (negocio_id, estado)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'caja_movimientos' => "CREATE TABLE IF NOT EXISTS caja_movimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        caja_sesion_id INT NOT NULL,
        tipo VARCHAR(8) NOT NULL,
        monto DECIMAL(14,2) NOT NULL,
        motivo VARCHAR(255) NULL,
        usuario_id INT NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE CASCADE,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
        INDEX idx_cajamov_sesion (caja_sesion_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'ventas' => "CREATE TABLE IF NOT EXISTS ventas (
        id INT AUTO_INCREMENT PRIMARY KEY,
        uuid CHAR(36) NOT NULL UNIQUE,
        negocio_id INT NOT NULL,
        caja_sesion_id INT NULL,
        usuario_id INT NULL,
        cliente_id INT NULL,
        folio INT NULL,
        fecha DATETIME NOT NULL,
        subtotal DECIMAL(14,2) NOT NULL,
        descuento_total DECIMAL(14,2) NOT NULL DEFAULT 0,
        total DECIMAL(14,2) NOT NULL,
        costo_total DECIMAL(14,2) NULL,
        pago_con DECIMAL(14,2) NULL,
        vuelto DECIMAL(14,2) NULL,
        estado VARCHAR(12) NOT NULL DEFAULT 'completada',
        anulada_en DATETIME NULL,
        anulada_por INT NULL,
        motivo_anulacion VARCHAR(255) NULL,
        origen VARCHAR(8) NOT NULL DEFAULT 'online',
        nota VARCHAR(255) NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
        FOREIGN KEY (anulada_por) REFERENCES usuarios(id) ON DELETE SET NULL,
        FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL,
        UNIQUE KEY uq_venta_folio (negocio_id, folio),
        INDEX idx_venta_negocio_fecha (negocio_id, fecha),
        INDEX idx_venta_sesion (caja_sesion_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'venta_items' => "CREATE TABLE IF NOT EXISTS venta_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        venta_id INT NOT NULL,
        producto_id INT NULL,
        codigo VARCHAR(40) NULL,
        nombre VARCHAR(255) NOT NULL,
        departamento VARCHAR(150) NULL,
        cantidad DECIMAL(14,3) NOT NULL,
        precio_unitario DECIMAL(14,2) NOT NULL,
        descuento DECIMAL(14,2) NOT NULL DEFAULT 0,
        total DECIMAL(14,2) NOT NULL,
        costo_unitario DECIMAL(14,2) NULL,
        afecto_iva TINYINT(1) NOT NULL DEFAULT 1,
        FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE,
        FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL,
        INDEX idx_vitem_venta (venta_id),
        INDEX idx_vitem_producto (producto_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'venta_pagos' => "CREATE TABLE IF NOT EXISTS venta_pagos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        venta_id INT NOT NULL,
        medio VARCHAR(15) NOT NULL,
        monto DECIMAL(14,2) NOT NULL,
        referencia VARCHAR(120) NULL,
        FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE,
        INDEX idx_vpago_venta (venta_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'ventas_espera' => "CREATE TABLE IF NOT EXISTS ventas_espera (
        id INT AUTO_INCREMENT PRIMARY KEY,
        uuid CHAR(36) NOT NULL UNIQUE,
        negocio_id INT NOT NULL,
        caja_sesion_id INT NULL,
        usuario_id INT NULL,
        numero INT NULL,
        orden INT NOT NULL DEFAULT 0,
        etiqueta VARCHAR(80) NULL,
        items TEXT NOT NULL,
        total_estimado DECIMAL(14,2) NULL,
        creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
        FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE CASCADE,
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
        INDEX idx_espera_sesion (caja_sesion_id)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tablasPos as $nombre => $ddl) {
    $pdo->exec($ddl);
    echo "  ~ tabla $nombre lista\n";
}

echo "\n[Catalogo compartido entre negocios]\n";
// A DIFERENCIA DEL RESTO DE ESTE ARCHIVO, este bloque NO es solo aditivo:
// deduplica filas y quita la columna negocio_id de `productos`. Ver
// docs/POS_DISENO.md 7.1. Antes de tocar nada verifica que los catalogos de los
// negocios sean identicos; si NO lo son, ABORTA el bloque sin cambiar nada y
// muestra las diferencias para que el usuario decida.
if (!tiene_columna($pdo, 'productos', 'negocio_id')) {
    echo "  - el catalogo ya esta unificado\n";
} else {
    $difs = $pdo->query(
        "SELECT codigo, COUNT(*) copias,
                COUNT(DISTINCT nombre) n, COUNT(DISTINCT COALESCE(precio_venta,-1)) pv,
                COUNT(DISTINCT COALESCE(precio_costo,-1)) pc,
                COUNT(DISTINCT COALESCE(precio_mayoreo,-1)) pm,
                COUNT(DISTINCT COALESCE(departamento,'~')) dep,
                COUNT(DISTINCT COALESCE(tipo_venta,'~')) tv
           FROM productos GROUP BY codigo
         HAVING n > 1 OR pv > 1 OR pc > 1 OR pm > 1 OR dep > 1 OR tv > 1"
    )->fetchAll();

    if ($difs) {
        echo "  !! ABORTADO: hay " . count($difs) . " producto(s) con datos DISTINTOS entre negocios.\n";
        echo "     No se cambio nada. Revisa y decide cual dato queda antes de unificar:\n";
        foreach (array_slice($difs, 0, 20) as $d) {
            echo "       codigo {$d['codigo']}\n";
        }
        if (count($difs) > 20) echo "       ... y " . (count($difs) - 20) . " mas\n";
    } else {
        // 1. Stock por negocio (el stock NUNCA se comparte: ver docs/POS_DISENO.md 7.1).
        $pdo->exec("CREATE TABLE IF NOT EXISTS producto_stock (
            producto_id INT NOT NULL,
            negocio_id INT NOT NULL,
            stock DECIMAL(14,3) NOT NULL DEFAULT 0,
            stock_minimo DECIMAL(14,3) NULL,
            actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (producto_id, negocio_id),
            FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
            FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        echo "  ~ tabla producto_stock lista\n";

        // 2. Rescata el stock que hubiera antes de deduplicar, mapeandolo a la
        //    fila que va a sobrevivir (la de menor id por codigo).
        if (tiene_columna($pdo, 'productos', 'stock')) {
            $n = $pdo->exec(
                "INSERT IGNORE INTO producto_stock (producto_id, negocio_id, stock, stock_minimo)
                 SELECT (SELECT MIN(q.id) FROM productos q WHERE q.codigo = p.codigo),
                        p.negocio_id, p.stock, p.stock_minimo
                   FROM productos p WHERE p.stock <> 0 OR p.stock_minimo IS NOT NULL"
            );
            echo "  ~ stock preservado: $n fila(s)\n";
        }

        // 3. Deduplica: se queda con la fila de menor id de cada codigo.
        $antes = (int)$pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
        $pdo->exec(
            "DELETE p FROM productos p
               JOIN (SELECT codigo, MIN(id) id FROM productos GROUP BY codigo) k
                 ON k.codigo = p.codigo AND p.id > k.id"
        );
        $despues = (int)$pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
        echo "  ~ deduplicado: $antes -> $despues productos\n";

        // 4. Quita negocio_id y sus indices; el codigo pasa a ser unico global.
        if ($fk = nombre_fk($pdo, 'productos', 'negocio_id')) {
            $pdo->exec("ALTER TABLE productos DROP FOREIGN KEY `$fk`");
        }
        foreach (['uq_producto', 'idx_producto_negocio', 'idx_producto_nombre'] as $idx) {
            try { $pdo->exec("ALTER TABLE productos DROP INDEX `$idx`"); } catch (Throwable $e) {}
        }
        $pdo->exec("ALTER TABLE productos DROP COLUMN negocio_id");
        $pdo->exec("ALTER TABLE productos ADD UNIQUE KEY uq_producto_codigo (codigo)");
        $pdo->exec("ALTER TABLE productos ADD INDEX idx_producto_nombre (nombre)");
        echo "  + productos: catalogo unificado (codigo unico global)\n";

        // 5. El stock sale de productos: ahora vive en producto_stock.
        foreach (['stock', 'stock_minimo'] as $c) {
            if (tiene_columna($pdo, 'productos', $c)) {
                $pdo->exec("ALTER TABLE productos DROP COLUMN $c");
                echo "  - productos.$c movida a producto_stock\n";
            }
        }
    }
}
// La carga de Excel ya no reemplaza el catalogo: informa cuantos entraron
// nuevos y cuantos se actualizaron.
agregar_columna($pdo, 'producto_cargas', 'total_nuevos',       "INT NOT NULL DEFAULT 0");
agregar_columna($pdo, 'producto_cargas', 'total_actualizados', "INT NOT NULL DEFAULT 0");
// Quien creo y quien edito cada producto (se muestra al editarlo).
agregar_columna($pdo, 'productos', 'creado_por',      "INT NULL");
agregar_columna($pdo, 'productos', 'actualizado_por', "INT NULL");
agregar_columna($pdo, 'productos', 'actualizado_en',
    "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");

echo "
[Venta fiado]
";
// Enlaza el fiado con la venta que lo genero. Asi anular una venta puede
// revertir su fiado sin adivinar cual era (Etapa 2C).
agregar_columna($pdo, 'fiados', 'venta_id', "INT NULL");
try {
    $pdo->exec("ALTER TABLE fiados ADD INDEX idx_fiado_venta (venta_id)");
    echo "  + indice idx_fiado_venta agregado
";
} catch (Throwable $e) { echo "  - indice idx_fiado_venta ya existe
"; }

echo "\n[Promociones]\n";
// Promociones automaticas que el POS aplica solo al vender (ej. "4 x $1.000").
// Ver docs/POS_DISENO.md. Idempotente.
$pdo->exec("CREATE TABLE IF NOT EXISTS promociones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NULL,
    nombre VARCHAR(120) NOT NULL,
    tipo VARCHAR(12) NOT NULL,
    producto_id INT NULL,
    departamento VARCHAR(150) NULL,
    cantidad DECIMAL(14,3) NULL,
    valor DECIMAL(14,2) NOT NULL,
    desde DATE NULL,
    hasta DATE NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_por INT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
    FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_promo_producto (producto_id, activo),
    INDEX idx_promo_depto (departamento, activo)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla promociones lista\n";
// Que promocion se aplico a cada linea vendida (para reportes y para explicar
// por que una linea salio mas barata).
agregar_columna($pdo, 'venta_items', 'promocion_id', "INT NULL");

echo "
[PIN de la caja]
";
// PIN corto para desbloquear la caja en el propio equipo, util cuando el PC
// arranca sin internet. NO reemplaza la contrasena: es un cerrojo local para
// que otra persona no use la caja que quedo abierta. Ver docs/POS_DISENO.md 3D.
agregar_columna($pdo, 'usuarios', 'pin_hash', "VARCHAR(64) NULL");

echo "\n[Inventario]\n";
// Libro mayor del stock: cada venta, compra, ajuste o merma deja una linea
// aca. producto_stock guarda el saldo rapido; esto es el historial auditable
// (el "kardex"). Solo se llena si el negocio tiene control_stock = 1.
$pdo->exec("CREATE TABLE IF NOT EXISTS inventario_movimientos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NOT NULL,
    producto_id INT NULL,
    tipo VARCHAR(12) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    stock_resultante DECIMAL(14,3) NULL,
    referencia_tipo VARCHAR(12) NULL,
    referencia_id INT NULL,
    motivo VARCHAR(255) NULL,
    usuario_id INT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_invmov_producto (producto_id, negocio_id, creado_en),
    INDEX idx_invmov_negocio (negocio_id, creado_en),
    INDEX idx_invmov_ref (referencia_tipo, referencia_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla inventario_movimientos lista\n";

echo "\n[Proveedores y compras]\n";
// Recibir mercaderia suma stock (solo si el negocio lleva inventario).
// Una compra puede quedar enlazada a una factura ya escaneada.
$tablasCompras = [
    'proveedores' => "CREATE TABLE IF NOT EXISTS proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NULL,
    nombre VARCHAR(150) NOT NULL,
    rut VARCHAR(20) NULL,
    telefono VARCHAR(40) NULL,
    correo VARCHAR(150) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    INDEX idx_prov_nombre (nombre)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'compras' => "CREATE TABLE IF NOT EXISTS compras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NOT NULL,
    proveedor_id INT NULL,
    factura_id INT NULL,
    fecha DATE NOT NULL,
    total DECIMAL(14,2) NULL,
    nota VARCHAR(255) NULL,
    usuario_id INT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE SET NULL,
    FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_compra_negocio (negocio_id, fecha)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    'compra_items' => "CREATE TABLE IF NOT EXISTS compra_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    compra_id INT NOT NULL,
    producto_id INT NULL,
    codigo VARCHAR(40) NULL,
    nombre VARCHAR(255) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    costo_unitario DECIMAL(14,2) NULL,
    total DECIMAL(14,2) NULL,
    FOREIGN KEY (compra_id) REFERENCES compras(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL,
    INDEX idx_citem_compra (compra_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($tablasCompras as $nombre => $ddl) {
    $pdo->exec($ddl);
    echo "  ~ tabla $nombre lista\n";
}

echo "\n[Auditoria: referencia generica]\n";
// Hasta ahora la auditoria solo podia apuntar a un cliente. Con estas dos
// columnas puede referirse a cualquier cosa (producto, venta, caja...).
agregar_columna($pdo, 'auditoria', 'referencia_tipo', "VARCHAR(20) NULL");
agregar_columna($pdo, 'auditoria', 'referencia_id',   "INT NULL");
try {
    $pdo->exec("ALTER TABLE auditoria ADD INDEX idx_aud_ref (referencia_tipo, referencia_id)");
    echo "  + indice idx_aud_ref agregado\n";
} catch (Throwable $e) { echo "  - indice idx_aud_ref ya existe\n"; }

echo "\n[Fase 5 migracion: bloqueo de intentos de login]\n";
// Hallazgo H1 de la auditoria de seguridad previa a la migracion (ver
// web/docs/bitacora-migracion.md, Fase 5): sin esto, nada impedia probar
// contraseñas sin limite. Ver lib/auth.php.
$pdo->exec("CREATE TABLE IF NOT EXISTS intentos_login (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    email     VARCHAR(150) NOT NULL,
    ip_hash   CHAR(64) NOT NULL,
    exitoso   TINYINT(1) NOT NULL DEFAULT 0,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_intentos_email (email, creado_en),
    INDEX idx_intentos_ip (ip_hash, creado_en)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla intentos_login lista\n";

echo "\n[Fase 7 migracion: columnas de auditoria faltantes]\n";
// "actualizado_en" en toda tabla de negocio que se edita despues de creada.
// Puro agregado (no cambia ninguna consulta ni pantalla): MySQL la llena
// solo en cada UPDATE, asi que desde ahora queda registrado cuando se
// edito por ultima vez un cliente, un fiado, un abono, una caja, un corte
// o una compra (antes no quedaba rastro de eso).
agregar_columna($pdo, 'clientes',      'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'fiados',        'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'abonos',        'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'caja_sesiones', 'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'cortes',        'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'compras',       'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'ventas',        'actualizado_en', "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");

echo "\n[Frutas y Verduras: imagen del producto + mudanza a la ventana de Venta]\n";
// La pantalla se movio adentro de Ventas (ver docs/POS_DISENO.md y CLAUDE.md);
// esta columna guarda la ruta relativa de la foto subida (uploads/precios_fv/).
agregar_columna($pdo, 'precios_fv', 'imagen', "VARCHAR(255) NULL AFTER unidad");

echo "\n[Fase 21 migracion: documentos/facturas/{slug}/{año}/{mes}/]\n";
// La carpeta de PDFs paso de almacen_pdf/{negocio_id}/{uuid}.pdf a
// documentos/facturas/{slug del negocio}/{año}/{mes}/{uuid}.pdf, segun la
// FECHA DE LA FACTURA (ver docs/bitacora-migracion.md, Fase 21, y
// api/facturas.php que ya guarda ahi los PDF nuevos). Este paso reubica los
// que ya estaban en la carpeta vieja. Idempotente: una factura cuya
// ruta_pdf ya tiene el formato nuevo (3 barras en vez de 1) se salta; si
// almacen_pdf/ ya no existe (reubicacion anterior ya la vacio y se borro),
// no hace nada.
$carpetaPdfVieja = __DIR__ . '/almacen_pdf';
if (is_dir($carpetaPdfVieja)) {
    $carpetaPdfNueva = rtrim((string)cargar_config()['carpeta_pdf'], '/');
    $negocios = $pdo->query("SELECT id, slug FROM negocios")->fetchAll(PDO::FETCH_KEY_PAIR); // id => slug

    $st = $pdo->query("SELECT id, negocio_id, fecha, ruta_pdf FROM facturas WHERE ruta_pdf IS NOT NULL");
    $movidas = 0; $yaNuevo = 0; $sinArchivo = 0; $sinNegocio = 0;
    foreach ($st->fetchAll() as $f) {
        if (substr_count($f['ruta_pdf'], '/') >= 3) { $yaNuevo++; continue; } // ya migrada

        $origen = $carpetaPdfVieja . '/' . $f['ruta_pdf'];
        if (!is_file($origen)) { $sinArchivo++; continue; }

        $slug = $negocios[$f['negocio_id']] ?? null;
        if (!$slug) { $sinNegocio++; continue; } // negocio borrado: no se toca, queda para revisar a mano

        $fecha = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f['fecha']) ? $f['fecha'] : date('Y-m-d');
        $anio = substr($fecha, 0, 4);
        $mes  = substr($fecha, 5, 2);

        $carpetaDestino = "$carpetaPdfNueva/$slug/$anio/$mes";
        if (!is_dir($carpetaDestino)) {
            mkdir($carpetaDestino, 0755, true);
        }
        $nombreArchivo = basename($f['ruta_pdf']);
        $rutaPdfNueva = "$slug/$anio/$mes/$nombreArchivo";

        if (rename($origen, "$carpetaDestino/$nombreArchivo")) {
            $pdo->prepare("UPDATE facturas SET ruta_pdf = ? WHERE id = ?")->execute([$rutaPdfNueva, $f['id']]);
            $movidas++;
        }
    }
    echo "  ~ $movidas PDF reubicados, $yaNuevo ya estaban en el formato nuevo, "
       . "$sinArchivo sin archivo fisico, $sinNegocio con negocio inexistente\n";

    // Limpia las carpetas {negocio_id}/ viejas si quedaron vacias, y la
    // propia almacen_pdf/ si ya no tiene nada adentro. rmdir() en una
    // carpeta no vacia simplemente falla (con @ no corta el script).
    foreach (glob($carpetaPdfVieja . '/*', GLOB_ONLYDIR) as $sub) {
        @rmdir($sub);
    }
    // Su propio .htaccess (Require all denied) no sirve de nada si la
    // carpeta ya no tiene PDF adentro; sin borrarlo, rmdir() de abajo
    // fallaria siempre porque la carpeta nunca quedaria realmente vacia.
    @unlink($carpetaPdfVieja . '/.htaccess');
    if (@rmdir($carpetaPdfVieja)) {
        echo "  ~ almacen_pdf/ quedo vacia y se borro\n";
    }
} else {
    echo "  - no existe almacen_pdf/, nada que reubicar\n";
}

echo "\n[Caja: evitar abrir el mismo nombre dos veces a la vez]\n";
// El combo Principal/Secundaria/Express (ver CLAUDE.md, modulo Ventas/POS)
// solo avisa en pantalla si ese nombre ya esta abierto en ese negocio — es
// informativo, se calcula ANTES del clic y no alcanza para impedir que dos
// vendedoras aprieten "Abrir caja" al mismo tiempo. Esta columna generada +
// su indice UNIQUE es la traba real, a nivel de base de datos: mientras una
// fila de caja_sesiones tenga estado='abierta', no puede existir otra fila
// abierta con el mismo negocio_id + caja. Las filas cerradas (o con estado
// distinto de 'abierta') valen NULL en la columna, y MySQL permite cualquier
// cantidad de NULL en un indice UNIQUE, asi que el historial no se ve
// afectado. abrir_caja() en lib/pos.php ya sabe traducir el choque en un
// mensaje claro para la vendedora.
if (!tiene_indice($pdo, 'caja_sesiones', 'uq_caja_sesion_abierta')) {
    // Antes de crear el indice UNIQUE hay que asegurarse de que HOY no
    // existan ya dos sesiones ABIERTAS con el mismo negocio + nombre de caja
    // (facil que pase: antes de este cambio nadie llenaba el nombre, asi que
    // dos cajas abiertas a la vez en el mismo negocio bien pueden tener
    // ambas el nombre en blanco) — si existieran, el ALTER de mas abajo
    // fallaria de golpe con "duplicate entry" y la migracion quedaria a
    // medias. Se renombra automaticamente la sesion mas nueva de cada grupo
    // duplicado (la mas antigua conserva su nombre tal cual) para que la
    // migracion nunca se corte; el dueño puede corregir el nombre despues
    // desde la propia pantalla si quiere, no se pierde ningun dato.
    $duplicados = $pdo->query(
        "SELECT negocio_id, COALESCE(caja,'') AS caja, COUNT(*) total
           FROM caja_sesiones WHERE estado = 'abierta'
          GROUP BY negocio_id, COALESCE(caja,'') HAVING COUNT(*) > 1"
    )->fetchAll();
    foreach ($duplicados as $d) {
        $st = $pdo->prepare(
            "SELECT id FROM caja_sesiones
              WHERE estado = 'abierta' AND negocio_id = ? AND COALESCE(caja,'') = ?
              ORDER BY abierto_en ASC"
        );
        $st->execute([$d['negocio_id'], $d['caja']]);
        $ids = $st->fetchAll(PDO::FETCH_COLUMN);
        array_shift($ids); // la mas antigua conserva su nombre tal cual
        $n = 2;
        foreach ($ids as $id) {
            $nuevoNombre = ($d['caja'] !== '' ? $d['caja'] : 'Caja') . " ($n)";
            $pdo->prepare("UPDATE caja_sesiones SET caja = ? WHERE id = ?")->execute([$nuevoNombre, $id]);
            echo "  ! sesion abierta #$id renombrada a \"$nuevoNombre\" (tenia el mismo nombre que otra sesion ya abierta en el mismo negocio)\n";
            $n++;
        }
    }

    agregar_columna(
        $pdo, 'caja_sesiones', 'caja_abierta_clave',
        "VARCHAR(100) GENERATED ALWAYS AS (
            CASE WHEN estado = 'abierta' THEN CONCAT(negocio_id, '|', COALESCE(caja, '')) ELSE NULL END
         ) STORED"
    );
    $pdo->exec("ALTER TABLE caja_sesiones ADD UNIQUE KEY uq_caja_sesion_abierta (caja_abierta_clave)");
    echo "  + indice uq_caja_sesion_abierta agregado\n";
} else {
    echo "  - indice uq_caja_sesion_abierta ya existe\n";
}

echo "\n[Caja Express: celular/tablet, sin efectivo]\n";
// 'tipo' distingue una caja normal (cajon con efectivo) de una Express (solo
// tarjeta/transferencia/fiado, pensada para vender desde un celular en horas
// punta). Ver lib/pos.php (registrar_venta, abrir_caja) y
// app/Controllers/PosApiController (rechaza efectivo/movimientos
// si la sesion es 'express'). Todas las sesiones existentes quedan 'fisica'
// (el valor por defecto), que es exactamente como se comportaban antes.
agregar_columna($pdo, 'caja_sesiones', 'tipo', "VARCHAR(10) NOT NULL DEFAULT 'fisica' AFTER caja");

echo "\n[Ventas del día: devolver un artículo suelto]\n";
// Devolver UN artículo (no la venta completa) de "Ventas del día". Ver
// devolver_articulo_venta() en lib/pos.php: solo si la venta tiene un único
// medio de pago y su caja sigue abierta (misma regla que anular_venta()).
agregar_columna($pdo, 'venta_items', 'devuelto_en', "DATETIME NULL");
agregar_columna($pdo, 'venta_items', 'devuelto_por', "INT NULL");
if (!nombre_fk($pdo, 'venta_items', 'devuelto_por')) {
    $pdo->exec(
        "ALTER TABLE venta_items ADD CONSTRAINT fk_vitem_devuelto_por
           FOREIGN KEY (devuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL"
    );
    echo "  + fk venta_items.devuelto_por agregada\n";
} else {
    echo "  - fk venta_items.devuelto_por ya existe\n";
}

echo "\n[Facturas: subida directa en la web con IA]\n";
// 'origen' distingue una factura que llego por la sincronizacion del programa
// de escritorio ('sync', valor de siempre) de una subida directo en la web
// con el nuevo flujo de IA ('web'). 'creada_por' guarda que usuario la subio
// (solo tiene sentido para origen='web'; las sincronizadas quedan NULL).
agregar_columna($pdo, 'facturas', 'origen', "VARCHAR(10) NOT NULL DEFAULT 'sync' AFTER ruta_pdf");
agregar_columna($pdo, 'facturas', 'creada_por', "INT NULL AFTER origen");
if (!nombre_fk($pdo, 'facturas', 'creada_por')) {
    $pdo->exec(
        "ALTER TABLE facturas ADD CONSTRAINT fk_factura_creada_por
           FOREIGN KEY (creada_por) REFERENCES usuarios(id) ON DELETE SET NULL"
    );
    echo "  + fk facturas.creada_por agregada\n";
} else {
    echo "  - fk facturas.creada_por ya existe\n";
}

echo "\n[Productos: unificar catalogos de dos negocios]\n";
// Compara los Excel de dos negocios antes de fusionarlos en el catalogo
// compartido (ver lib/productos.php). Idempotente, mismas definiciones que
// lib/esquema.sql.
$pdo->exec("CREATE TABLE IF NOT EXISTS producto_unificaciones (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    negocio_a_id     INT NOT NULL,
    negocio_b_id     INT NOT NULL,
    archivo_a_nombre VARCHAR(255) NULL,
    archivo_b_nombre VARCHAR(255) NULL,
    total_igual      INT NOT NULL DEFAULT 0,
    total_conflicto_precio  INT NOT NULL DEFAULT 0,
    total_conflicto_nombre  INT NOT NULL DEFAULT 0,
    total_solo_a     INT NOT NULL DEFAULT 0,
    total_solo_b     INT NOT NULL DEFAULT 0,
    total_revisar    INT NOT NULL DEFAULT 0,
    estado           VARCHAR(12) NOT NULL DEFAULT 'revisando',
    creado_por       INT NULL,
    creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    aplicado_por     INT NULL,
    aplicado_en      TIMESTAMP NULL,
    total_nuevos       INT NULL,
    total_actualizados INT NULL,
    FOREIGN KEY (negocio_a_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (negocio_b_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (creado_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (aplicado_por) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla producto_unificaciones lista\n";
agregar_columna($pdo, 'producto_unificaciones', 'total_nuevos',       "INT NULL");
agregar_columna($pdo, 'producto_unificaciones', 'total_actualizados', "INT NULL");
// 2026-11-17: el conflicto de precio y el de nombre se separaron en dos
// tablas en la pantalla de revision (el precio es mas sensible, se resuelve
// primero). 'total_conflicto' (una sola columna) queda sin usar si ya existia
// de una instalacion anterior -- no se borra, igual criterio que el resto de
// columnas retiradas en este archivo.
agregar_columna($pdo, 'producto_unificaciones', 'total_conflicto_precio', "INT NOT NULL DEFAULT 0");
agregar_columna($pdo, 'producto_unificaciones', 'total_conflicto_nombre', "INT NOT NULL DEFAULT 0");
$pdo->exec("CREATE TABLE IF NOT EXISTS producto_unificacion_items (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    unificacion_id     INT NOT NULL,
    grupo              VARCHAR(20) NOT NULL,
    codigo_a           VARCHAR(40) NULL,
    codigo_b           VARCHAR(40) NULL,
    nombre_a           VARCHAR(255) NULL,
    nombre_b           VARCHAR(255) NULL,
    precio_costo_a     DECIMAL(14,2) NULL,
    precio_costo_b     DECIMAL(14,2) NULL,
    precio_venta_a     DECIMAL(14,2) NULL,
    precio_venta_b     DECIMAL(14,2) NULL,
    precio_mayoreo_a   DECIMAL(14,2) NULL,
    precio_mayoreo_b   DECIMAL(14,2) NULL,
    departamento_a     VARCHAR(150) NULL,
    departamento_b     VARCHAR(150) NULL,
    tipo_venta_a       VARCHAR(30) NULL,
    tipo_venta_b       VARCHAR(30) NULL,
    nombre_sugerido    VARCHAR(255) NULL,
    decision           VARCHAR(15) NULL,
    codigo_final       VARCHAR(40) NULL,
    nombre_final       VARCHAR(255) NULL,
    precio_costo_final DECIMAL(14,2) NULL,
    precio_venta_final DECIMAL(14,2) NULL,
    precio_mayoreo_final DECIMAL(14,2) NULL,
    departamento_final VARCHAR(150) NULL,
    tipo_venta_final   VARCHAR(30) NULL,
    resuelto           TINYINT(1) NOT NULL DEFAULT 0,
    FOREIGN KEY (unificacion_id) REFERENCES producto_unificaciones(id) ON DELETE CASCADE,
    INDEX idx_unif_items (unificacion_id, grupo, resuelto)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla producto_unificacion_items lista\n";
$largoGrupo = $pdo->query(
    "SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'producto_unificacion_items' AND COLUMN_NAME = 'grupo'"
)->fetchColumn();
if ((int)$largoGrupo < 20) {
    $pdo->exec("ALTER TABLE producto_unificacion_items MODIFY grupo VARCHAR(20) NOT NULL");
    echo "  + producto_unificacion_items.grupo ensanchada a VARCHAR(20) (conflicto_precio/conflicto_nombre)\n";
} else {
    echo "  - producto_unificacion_items.grupo ya es suficientemente ancha\n";
}
// Reclasifica los items que hayan quedado con el grupo viejo 'conflicto' (de
// antes de separar precio/nombre en dos tablas): no toca decision/resuelto/
// los "_final" ya guardados, solo decide a cuál de las dos tablas nuevas
// pertenece cada uno, mirando si el precio de venta coincide o no.
$viejos = (int)$pdo->query("SELECT COUNT(*) FROM producto_unificacion_items WHERE grupo = 'conflicto'")->fetchColumn();
if ($viejos > 0) {
    $aPrecio = $pdo->exec(
        "UPDATE producto_unificacion_items SET grupo = 'conflicto_precio'
          WHERE grupo = 'conflicto'
            AND (precio_venta_a IS NULL OR precio_venta_b IS NULL OR precio_venta_a <> precio_venta_b)"
    );
    $aNombre = $pdo->exec(
        "UPDATE producto_unificacion_items SET grupo = 'conflicto_nombre' WHERE grupo = 'conflicto'"
    );
    $pdo->exec(
        "UPDATE producto_unificaciones u SET
            total_conflicto_precio = (SELECT COUNT(*) FROM producto_unificacion_items i WHERE i.unificacion_id = u.id AND i.grupo = 'conflicto_precio'),
            total_conflicto_nombre = (SELECT COUNT(*) FROM producto_unificacion_items i WHERE i.unificacion_id = u.id AND i.grupo = 'conflicto_nombre')
          WHERE u.estado = 'revisando'"
    );
    echo "  ~ $viejos item(s) con el grupo viejo 'conflicto' reclasificados ($aPrecio a precio, $aNombre a nombre)\n";
} else {
    echo "  - no hay items con el grupo viejo 'conflicto' que reclasificar\n";
}

echo "\n[Color de identificacion por usuario]\n";
// Cada usuario tiene un color propio para distinguirlo rapido en las tablas
// donde aparece su nombre (ej. "Modificado por" en Productos). Se asigna
// desde Usuarios (ver app/Models/Usuario.php, PALETA).
agregar_columna($pdo, 'usuarios', 'color', "VARCHAR(7) NULL");

echo "\n[Proveedores: relacion con productos]\n";
// Etapa 1 del diseno de Proveedores/Reposicion (ver web/CLAUDE.md): que
// productos del catalogo distribuye cada proveedor. Mismas definiciones que
// lib/esquema.sql.
$pdo->exec("CREATE TABLE IF NOT EXISTS producto_proveedor (
    producto_id      INT NOT NULL,
    proveedor_id     INT NOT NULL,
    codigo_proveedor VARCHAR(40) NULL,
    creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (producto_id, proveedor_id),
    FOREIGN KEY (producto_id)  REFERENCES productos(id)   ON DELETE CASCADE,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE CASCADE,
    INDEX idx_pp_proveedor (proveedor_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla producto_proveedor lista\n";

echo "\n[Proveedores: acceso del representante]\n";
// Etapa 2 del diseno de Proveedores/Reposicion (ver web/CLAUDE.md): nuevo rol
// 'representante' (lib/permisos.php). Solo se usa cuando rol='representante'.
agregar_columna($pdo, 'usuarios', 'proveedor_id', "INT NULL");

echo "\n[Categorias de producto]\n";
// Reemplaza el texto libre que tenia "departamento" (ver web/CLAUDE.md).
// Nace vacia a proposito, sin semilla.
$pdo->exec("CREATE TABLE IF NOT EXISTS categorias_producto (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    nombre    VARCHAR(80) NOT NULL,
    activo    TINYINT(1)  NOT NULL DEFAULT 1,
    creado_en TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_categoria_producto (nombre)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla categorias_producto lista\n";

echo "\n[Representantes: activar/desactivar sin eliminar]\n";
// Bloquea el login y cierra la sesion de una cuenta desactivada, sin borrar
// nada (catalogo, sucursales e historial quedan intactos). Hoy solo se
// expone desde Proveedores para representantes, pero la columna vive en
// usuarios en general. Ver lib/auth.php y app/Models/Usuario.php.
agregar_columna($pdo, 'usuarios', 'activo', "TINYINT(1) NOT NULL DEFAULT 1");

echo "\n[Representantes: ultimo ingreso]\n";
// Se llena solo al iniciar sesion correctamente (lib/auth.php::login()),
// nunca al navegar. Ver lib/ui.php::ultimo_ingreso_texto().
agregar_columna($pdo, 'usuarios', 'ultimo_ingreso', "DATETIME NULL");

echo "\n[Representantes: telefono/WhatsApp de contacto]\n";
// Dato de la PERSONA (opcional), distinto del telefono comercial del
// proveedor (la empresa) que ya existia en la tabla proveedores.
agregar_columna($pdo, 'usuarios', 'telefono', "VARCHAR(40) NULL");

echo "\n[Importar catalogo: formato propio con vista previa]\n";
// Mismas definiciones que lib/esquema.sql. Subir un Excel ya no aplica los
// cambios al toque -- arma una vista previa que el administrador confirma.
$pdo->exec("CREATE TABLE IF NOT EXISTS producto_importaciones (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id         INT NULL,
    archivo_nombre     VARCHAR(255) NULL,
    total_filas        INT NOT NULL DEFAULT 0,
    total_nuevos       INT NOT NULL DEFAULT 0,
    total_actualizados INT NOT NULL DEFAULT 0,
    total_sin_cambios  INT NOT NULL DEFAULT 0,
    total_omitidos     INT NOT NULL DEFAULT 0,
    categorias_nuevas  TEXT NULL,
    proveedores_nuevos TEXT NULL,
    estado             VARCHAR(12) NOT NULL DEFAULT 'revisando',
    creado_por         INT NULL,
    creado_en          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    aplicado_por       INT NULL,
    aplicado_en        TIMESTAMP NULL,
    FOREIGN KEY (negocio_id)   REFERENCES negocios(id) ON DELETE SET NULL,
    FOREIGN KEY (creado_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (aplicado_por) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla producto_importaciones lista\n";
$pdo->exec("CREATE TABLE IF NOT EXISTS producto_importacion_items (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    importacion_id     INT NOT NULL,
    codigo             VARCHAR(40) NOT NULL,
    nombre             VARCHAR(255) NOT NULL,
    precio_costo       DECIMAL(14,2) NULL,
    precio_venta       DECIMAL(14,2) NULL,
    tipo_venta         VARCHAR(30) NULL,
    categoria          VARCHAR(150) NULL,
    categoria_nueva    TINYINT(1) NOT NULL DEFAULT 0,
    proveedores        VARCHAR(255) NULL,
    proveedores_nuevos VARCHAR(255) NULL,
    activo             TINYINT(1) NULL,
    accion             VARCHAR(12) NOT NULL,
    cambia_categoria   TINYINT(1) NOT NULL DEFAULT 0,
    cambia_proveedores TINYINT(1) NOT NULL DEFAULT 0,
    cambia_estado      TINYINT(1) NOT NULL DEFAULT 0,
    detalle            TEXT NULL,
    FOREIGN KEY (importacion_id) REFERENCES producto_importaciones(id) ON DELETE CASCADE,
    INDEX idx_pimp_items (importacion_id, accion)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla producto_importacion_items lista\n";
agregar_columna($pdo, 'producto_importacion_items', 'precio_mayoreo', "DECIMAL(14,2) NULL AFTER precio_venta");

echo "\n[Unificar catalogos: categoria/proveedores/estado (Etapa 3)]\n";
// Mismas definiciones que lib/esquema.sql. La categoria se resuelve con su
// propia tarjeta de decision (igual que precio/nombre, pero independiente);
// los proveedores se unen automaticamente (A + B + los que el producto ya
// tenia en la BD); el estado activo/inactivo prioriza "Activo".
agregar_columna($pdo, 'producto_unificaciones', 'total_conflicto_categoria', "INT NOT NULL DEFAULT 0");
agregar_columna($pdo, 'producto_unificaciones', 'categorias_nuevas',  "TEXT NULL");
agregar_columna($pdo, 'producto_unificaciones', 'proveedores_nuevos', "TEXT NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_a',         "VARCHAR(150) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_b',         "VARCHAR(150) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_final',     "VARCHAR(150) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_nueva',     "TINYINT(1) NOT NULL DEFAULT 0");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_conflicto', "TINYINT(1) NOT NULL DEFAULT 0");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_resuelta',  "TINYINT(1) NOT NULL DEFAULT 1");
agregar_columna($pdo, 'producto_unificacion_items', 'categoria_decision',  "VARCHAR(15) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'proveedores_a',       "VARCHAR(255) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'proveedores_b',       "VARCHAR(255) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'proveedores_final',   "VARCHAR(500) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'proveedores_nuevos',  "VARCHAR(255) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'activo_a',            "TINYINT(1) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'activo_b',            "TINYINT(1) NULL");
agregar_columna($pdo, 'producto_unificacion_items', 'activo_final',        "TINYINT(1) NULL");

echo "\n[Ventas pendientes: posicion fija de pestaña (como un navegador)]\n";
// Antes el ticket activo siempre se dibujaba primero y al retomar uno
// pendiente este pasaba al frente -- las demas pestañas parecian
// reordenarse. Ahora cada pestaña (activa o pendiente) guarda su propio
// lugar fijo, igual que un navegador: cambiar de pestaña activa solo
// cambia el estilo, nunca la posicion.
agregar_columna($pdo, 'ventas_espera', 'orden', "INT NOT NULL DEFAULT 0 AFTER numero");

echo "\n[Recordatorios y avisos]\n";
// Franja que aparece sola en el POS para avisos de administracion: inmediatos,
// programados a una fecha/hora o recurrentes por dia de semana (con varios
// horarios por aviso). Ver web/CLAUDE.md, modulo Avisos.
$pdo->exec("CREATE TABLE IF NOT EXISTS avisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(120) NOT NULL,
    mensaje VARCHAR(500) NOT NULL,
    color VARCHAR(10) NOT NULL DEFAULT 'amarillo',
    tipo_envio VARCHAR(12) NOT NULL,
    fecha_hora DATETIME NULL,
    duracion_min INT NOT NULL DEFAULT 5,
    fecha_desde DATE NULL,
    fecha_hasta DATE NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_por INT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_por INT NULL,
    actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla avisos lista\n";
$pdo->exec("CREATE TABLE IF NOT EXISTS aviso_horarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    aviso_id INT NOT NULL,
    dia_semana TINYINT NOT NULL,
    hora_inicio TIME NOT NULL,
    FOREIGN KEY (aviso_id) REFERENCES avisos(id) ON DELETE CASCADE,
    INDEX idx_horario_dia (dia_semana, hora_inicio)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla aviso_horarios lista\n";
$pdo->exec("CREATE TABLE IF NOT EXISTS aviso_negocio (
    aviso_id INT NOT NULL,
    negocio_id INT NOT NULL,
    PRIMARY KEY (aviso_id, negocio_id),
    FOREIGN KEY (aviso_id) REFERENCES avisos(id) ON DELETE CASCADE,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla aviso_negocio lista\n";

echo "\n[Consultar precios: Frutas y Verduras se amplia a 3 categorias]\n";
// Antes esta tabla era solo "Frutas y Verduras"; ahora el mismo popup del POS
// (renombrado "Consultar precios") suma Cecinas y quesos + Productos sin
// codigo como pestanas, filtrando por esta columna en vez de duplicar la
// tabla/modulo. Los productos ya cargados quedan en "frutas_verduras" (el
// default), que es exactamente lo que eran hasta ahora.
agregar_columna($pdo, 'precios_fv', 'categoria', "VARCHAR(20) NOT NULL DEFAULT 'frutas_verduras' AFTER unidad");
if (!tiene_indice($pdo, 'precios_fv', 'idx_precio_categoria')) {
    $pdo->exec("ALTER TABLE precios_fv ADD INDEX idx_precio_categoria (categoria)");
    echo "  + indice idx_precio_categoria agregado\n";
} else {
    echo "  - indice idx_precio_categoria ya existe\n";
}

echo "\n[Temas visuales del POS: preferencia por usuario]\n";
// tema_pos: Clasico/Oscuro/Alta visibilidad, elegido desde el POS (menu
// Opciones -> Temas). tema_pos_actualizado_en guarda la marca de tiempo
// (DATETIME(3), ya corregida contra el reloj del servidor por el propio
// POS) con la que Usuario::actualizarTema() decide si un guardado nuevo
// es mas reciente que el ya persistido, para que un reintento atrasado de
// un dispositivo nunca pise la eleccion mas reciente hecha desde otro.
agregar_columna($pdo, 'usuarios', 'tema_pos', "VARCHAR(20) NOT NULL DEFAULT 'clasico'");
agregar_columna($pdo, 'usuarios', 'tema_pos_actualizado_en', "DATETIME(3) NULL");

echo "\n[Reposicion de productos entre sucursales — Fase 1: solo estructura]\n";
// Reemplaza el uso de WhatsApp para pedir mercaderia entre negocios. Nada
// aqui depende de nombres de negocio especificos ni toca
// producto_stock/inventario_movimientos/control_stock -- ver el comentario
// largo en lib/esquema.sql. Idempotente, mismas definiciones que ese archivo.
$pdo->exec("CREATE TABLE IF NOT EXISTS reposicion_solicitudes (
    id                     INT AUTO_INCREMENT PRIMARY KEY,
    negocio_solicitante_id INT NOT NULL,
    negocio_entrega_id     INT NOT NULL,
    usuario_solicitante_id INT NULL,
    estado                 VARCHAR(20) NOT NULL DEFAULT 'borrador',
    observacion_general    VARCHAR(255) NULL,
    creado_en              TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    borrador_unico TINYINT GENERATED ALWAYS AS (IF(estado = 'borrador', 1, NULL)) VIRTUAL,
    FOREIGN KEY (negocio_solicitante_id) REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (negocio_entrega_id)     REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (usuario_solicitante_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    UNIQUE KEY uq_reposicion_borrador (negocio_solicitante_id, negocio_entrega_id, borrador_unico),
    INDEX idx_reposicion_estado (estado),
    INDEX idx_reposicion_negocios (negocio_solicitante_id, negocio_entrega_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla reposicion_solicitudes lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS reposicion_items (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    solicitud_id        INT NOT NULL,
    producto_id         INT NULL,
    codigo              VARCHAR(40) NULL,
    nombre              VARCHAR(255) NOT NULL,
    cantidad_solicitada DECIMAL(14,3) NOT NULL,
    cantidad_enviada    DECIMAL(14,3) NULL,
    cantidad_recibida   DECIMAL(14,3) NULL,
    preparado           TINYINT(1) NOT NULL DEFAULT 0,
    creado_por          INT NULL,
    actualizado_por     INT NULL,
    creado_en           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (solicitud_id)    REFERENCES reposicion_solicitudes(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id)     REFERENCES productos(id) ON DELETE SET NULL,
    FOREIGN KEY (creado_por)      REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    UNIQUE KEY uq_reposicion_item_producto (solicitud_id, producto_id),
    INDEX idx_reposicion_item_solicitud (solicitud_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla reposicion_items lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS reposicion_eventos (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    solicitud_id     INT NOT NULL,
    estado_anterior  VARCHAR(20) NULL,
    estado_nuevo     VARCHAR(20) NOT NULL,
    usuario_id       INT NULL,
    usuario_nombre   VARCHAR(120) NULL,
    negocio_id       INT NULL,
    es_correccion    TINYINT(1) NOT NULL DEFAULT 0,
    nota             VARCHAR(255) NULL,
    creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (solicitud_id) REFERENCES reposicion_solicitudes(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id)   REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (negocio_id)   REFERENCES negocios(id) ON DELETE SET NULL,
    INDEX idx_reposicion_evento_solicitud (solicitud_id, creado_en)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla reposicion_eventos lista\n";

echo "\n[Reposicion: productos sin codigo de barras — Fase 3b]\n";
// Permite pedir frutas/verduras/cecinas/quesos (ya catalogados en
// precios_fv, sin duplicarlos) y cualquier otra cosa a mano ("Agregar sin
// codigo"), sin tocar el catalogo general ni precios_fv. Ver lib/esquema.sql
// para el comentario completo.
agregar_columna($pdo, 'reposicion_items', 'unidad_medida', "VARCHAR(10) NOT NULL DEFAULT 'unidad'");
agregar_columna($pdo, 'reposicion_items', 'nombre_normalizado', "VARCHAR(255) NULL");
if (!tiene_indice($pdo, 'reposicion_items', 'uq_reposicion_item_manual')) {
    // Toda fila ya existente (de catalogo) tiene nombre_normalizado NULL, y
    // MySQL permite cualquier cantidad de NULL en un indice UNIQUE -- el
    // ALTER de abajo nunca puede chocar con datos de antes.
    $pdo->exec(
        "ALTER TABLE reposicion_items
         ADD UNIQUE KEY uq_reposicion_item_manual (solicitud_id, nombre_normalizado, unidad_medida)"
    );
    echo "  + indice uq_reposicion_item_manual agregado\n";
} else {
    echo "  - indice uq_reposicion_item_manual ya existe\n";
}

echo "\n[Reposicion: preparacion, envio y recepcion — Fase 4]\n";
// cantidad_enviada/cantidad_recibida/preparado ya existian desde la Fase 1
// (ver CREATE TABLE reposicion_items arriba); solo falta la nota propia de
// la recepcion, separada de observacion_general (que es del solicitante).
agregar_columna($pdo, 'reposicion_solicitudes', 'observacion_recepcion', "VARCHAR(255) NULL");

echo "\n[Reposicion: notificaciones, persistencia y contadores — Fase 6A]\n";
// usuarios.reposicion_sonido se agregaba aqui y un poco mas abajo (Fase de
// ajustes de interfaz) se eliminaba de nuevo -- en CUALQUIER instalacion,
// vieja o nueva, terminaba agregada y quitada en la misma corrida, sin que
// nada la usara nunca (encontrado 2026-12-22: ver web/CLAUDE.md). Se quita
// el agregar_columna(); el quitar_columna() de mas abajo se deja igual,
// como red de seguridad idempotente para una base que la tenga de antes.
$pdo->exec("CREATE TABLE IF NOT EXISTS reposicion_evento_visto (
    evento_id   INT NOT NULL,
    usuario_id  INT NOT NULL,
    visto_en    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (evento_id, usuario_id),
    FOREIGN KEY (evento_id)  REFERENCES reposicion_eventos(id) ON DELETE CASCADE,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla reposicion_evento_visto lista\n";

echo "\n[Reposicion: sincronizacion automatica de borradores y solicitudes — Fase 6B]\n";
agregar_columna($pdo, 'reposicion_solicitudes', 'version', "INT NOT NULL DEFAULT 1");

echo "\n[Reposicion: ajustes de interfaz — se quita el sonido de avisos]\n";
quitar_columna($pdo, 'usuarios', 'reposicion_sonido');

echo "\n[Modulo Configuracion: negocio_id en auditoria]\n";
// Preparado de antemano (Fase 1 del modulo Configuracion, ver web/CLAUDE.md)
// para que ninguna accion nueva de las Fases 3/4 nazca sin la posibilidad de
// llevar negocio_id. Nullable y sin tocar ninguna fila existente: una fila
// vieja o una accion global (ej. cambiar la clave de la IA) simplemente
// queda en NULL, que es "no corresponde a un negocio".
agregar_columna($pdo, 'auditoria', 'negocio_id', "INT NULL");
if (!nombre_fk($pdo, 'auditoria', 'negocio_id')) {
    $pdo->exec(
        "ALTER TABLE auditoria ADD CONSTRAINT fk_auditoria_negocio
           FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE SET NULL"
    );
    echo "  + fk auditoria.negocio_id agregada\n";
} else {
    echo "  - fk auditoria.negocio_id ya existe\n";
}
if (!tiene_indice($pdo, 'auditoria', 'idx_aud_negocio')) {
    $pdo->exec("ALTER TABLE auditoria ADD INDEX idx_aud_negocio (negocio_id)");
    echo "  + indice idx_aud_negocio agregado\n";
} else {
    echo "  - indice idx_aud_negocio ya existe\n";
}

echo "\n[Retiro de la sincronizacion por tokens (PCs)]\n";
// La app de escritorio de Python ya no sube facturas a la web: todo pasa por
// el modulo Facturas (subida directa + IA). api/facturas.php, la pantalla de
// Tokens (PCs) y los metodos del modelo que las usaban ya se borraron del
// codigo; esto retira las dos tablas que solo ellos usaban. Nada mas depende
// de "maquinas"/"sync_log" (no hay ninguna FK hacia ellas desde otra tabla).
// Antes de correr esto en produccion hay que respaldar la BD (ver
// documentos/respaldos/ en local, o scripts/respaldo_pdfs.php + un dump de
// la BD en el servidor).
foreach (['sync_log', 'maquinas'] as $tabla) {
    if (tiene_tabla($pdo, $tabla)) {
        $pdo->exec("DROP TABLE $tabla");
        echo "  + tabla $tabla eliminada\n";
    } else {
        echo "  - tabla $tabla ya no existe\n";
    }
}

echo "\n[Modulo Configuracion: Inteligencia artificial]\n";
// Fila unica (id=1) con la configuracion global de IA -- ver lib/esquema.sql
// para el detalle del cifrado AES-256-GCM. Mientras ia_api_key_cifrada
// quede NULL, el sistema sigue usando config.php['anthropic'] tal cual
// (cero cambios de comportamiento para quien no configure nada nuevo).
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS configuracion (
      id                       INT PRIMARY KEY DEFAULT 1,
      ia_activada              TINYINT(1) NOT NULL DEFAULT 1,
      ia_modelo                VARCHAR(80) NULL,
      ia_api_key_cifrada       TEXT NULL,
      ia_api_key_iv            VARCHAR(32) NULL,
      ia_api_key_tag           VARCHAR(32) NULL,
      ia_ultima_prueba_en      TIMESTAMP NULL,
      ia_ultima_prueba_ok      TINYINT(1) NULL,
      ia_ultima_prueba_detalle VARCHAR(255) NULL,
      actualizado_por          INT NULL,
      actualizado_en           TIMESTAMP NULL,
      FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
      CONSTRAINT chk_configuracion_fila_unica CHECK (id = 1)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);
echo "  ~ tabla configuracion lista\n";
$existeFila = (int)$pdo->query("SELECT COUNT(*) FROM configuracion WHERE id = 1")->fetchColumn();
if ($existeFila === 0) {
    $pdo->exec("INSERT INTO configuracion (id, ia_activada) VALUES (1, 1)");
    echo "  + fila id=1 sembrada (ia_activada=1, sin clave propia todavia)\n";
} else {
    echo "  - fila id=1 ya existe\n";
}

echo "\n[Auditoria: alcance_global, para distinguir Global de Sin especificar]\n";
// negocio_id ya existia pero quedaba NULL tanto para "accion global" como
// para "no se pudo determinar" -- esta columna separa los dos casos (ver
// web/CLAUDE.md, Configuracion -> Auditoria, Etapa 1 de la correccion de
// negocio_id). Nullable no aplica aca: default 0 para toda fila existente
// (incluidas las de Configuracion, que ya eran globales en los hechos pero
// quedan como "Sin especificar" hasta que la Etapa 2 las reclasifique).
agregar_columna($pdo, 'auditoria', 'alcance_global', "TINYINT(1) NOT NULL DEFAULT 0");

echo "\n[Integracion Salidas de Caja <-> Gastos: Fase 1 (BD y vinculacion)]\n";
// uuid = idempotencia real (ver registrar_movimiento_caja() en lib/pos.php):
// un reintento/doble clic/solicitud simultanea con el mismo uuid nunca puede
// insertar una segunda fila -- lo hace cumplir el motor de BD, no el codigo.
agregar_columna($pdo, 'caja_movimientos', 'uuid', "CHAR(36) NULL");
if (!tiene_indice($pdo, 'caja_movimientos', 'uq_cajamov_uuid')) {
    $pdo->exec("ALTER TABLE caja_movimientos ADD UNIQUE KEY uq_cajamov_uuid (uuid)");
    echo "  + indice uq_cajamov_uuid agregado\n";
} else {
    echo "  - indice uq_cajamov_uuid ya existe\n";
}
// anulado_en = soft-cancel: anular un movimiento vinculado a un gasto NUNCA
// borra la fila (si se borrara, el uuid quedaria libre para que un reintento
// tardio de la creacion original la reviviera). resumen_caja()/
// movimientos_caja() excluyen toda fila con anulado_en poblado -- inocuo
// para todo dato existente, ninguna fila historica la trae poblada.
agregar_columna($pdo, 'caja_movimientos', 'anulado_en', "DATETIME NULL");

// caja_movimiento_id (opcional) vincula un gasto creado automaticamente
// desde una salida de caja del POS -- NULL = gasto manual de siempre, igual
// que antes. UNIQUE 1 a 1: un movimiento de caja nunca genera mas de un
// gasto. No hay columna equivalente en caja_movimientos a proposito (ver
// lib/esquema.sql): se consulta esta tabla por caja_movimiento_id cuando
// haga falta saber si un movimiento ya generó un gasto.
agregar_columna($pdo, 'gastos', 'caja_movimiento_id', "INT NULL");
if (!tiene_indice($pdo, 'gastos', 'uq_gasto_cajamov')) {
    $pdo->exec("ALTER TABLE gastos ADD UNIQUE KEY uq_gasto_cajamov (caja_movimiento_id)");
    echo "  + indice uq_gasto_cajamov agregado\n";
} else {
    echo "  - indice uq_gasto_cajamov ya existe\n";
}
if (!nombre_fk($pdo, 'gastos', 'caja_movimiento_id')) {
    $pdo->exec(
        "ALTER TABLE gastos ADD CONSTRAINT fk_gasto_cajamov
           FOREIGN KEY (caja_movimiento_id) REFERENCES caja_movimientos(id) ON DELETE SET NULL"
    );
    echo "  + fk gastos.caja_movimiento_id agregada\n";
} else {
    echo "  - fk gastos.caja_movimiento_id ya existe\n";
}

echo "\n[Negocios: color identificativo propio]\n";
// Antes de esto, chip_negocio() (lib/ui.php) pintaba cada negocio con un color
// calculado solo a partir de su id (color_por_id(), ciclando sobre
// App\Models\Usuario::PALETA) -- ahora el color se puede elegir y se guarda
// acá. Nullable: un negocio sin color propio sigue cayendo en color_por_id()
// como respaldo (ver lib/ui.php).
agregar_columna($pdo, 'negocios', 'color', "VARCHAR(7) NULL AFTER activo");

// Backfill para que NINGUN negocio existente cambie de color visualmente:
// se le asigna el mismo valor que hoy calcula color_por_id() (mismo ciclo,
// misma paleta) -- de ahi en adelante ese color queda fijo en la fila en vez
// de recalcularse, pero es idéntico al que ya se veía. Solo toca filas sin
// color (nunca pisa uno que un admin ya haya elegido a mano).
$PALETA_USUARIO_LEGADO = ['#1565c0', '#2ecc71', '#e67e22', '#8e44ad', '#c0392b',
                           '#16a085', '#d4ac0d', '#34495e', '#e84393', '#7f8c8d'];
$idsSinColor = $pdo->query("SELECT id FROM negocios WHERE color IS NULL")->fetchAll(PDO::FETCH_COLUMN);
if ($idsSinColor) {
    $stColor = $pdo->prepare("UPDATE negocios SET color = ? WHERE id = ?");
    foreach ($idsSinColor as $nid) {
        $stColor->execute([$PALETA_USUARIO_LEGADO[$nid % count($PALETA_USUARIO_LEGADO)], (int)$nid]);
    }
    echo "  + color de respaldo asignado a " . count($idsSinColor) . " negocio(s) existente(s)\n";
} else {
    echo "  - no hay negocios sin color\n";
}

echo "\n[Modulo Asistencia — Fase 1: arquitectura, BD y permisos]\n";
// Diseno completo y decisiones clave documentadas en el comentario grande
// que encabeza este bloque en lib/esquema.sql -- mismas definiciones,
// copiadas aqui para una BD ya existente. Nada de esto toca una tabla
// existente en si (el permiso 'mi_asistencia' vive en lib/permisos.php,
// fuera de la BD). Herramienta de control INTERNO, no oficial ante la
// Direccion del Trabajo.
// NOTA (2026-12-17): en esta misma Fase 1 tambien se agrego un rol
// 'trabajador' en lib/permisos.php (personal sin acceso al POS); se retiro
// por decision del dueño -- ver web/docs/CAMBIOS.md. No afecto ningun
// ALTER/CREATE de este bloque: el rol nunca vivio en una columna de la BD.
$pdo->exec("CREATE TABLE IF NOT EXISTS trabajadores (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id    INT NOT NULL,
    rut_legal     VARCHAR(20) NULL,
    fecha_ingreso DATE NULL,
    fecha_termino DATE NULL,
    activo        TINYINT(1) NOT NULL DEFAULT 1,
    creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_trabajador_usuario (usuario_id),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla trabajadores lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS jornadas_contractuales (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    trabajador_id    INT NOT NULL,
    vigente_desde    DATE NOT NULL,
    vigente_hasta    DATE NULL,
    horas_semanales  DECIMAL(5,2) NOT NULL,
    dias_laborales   CHAR(7) NOT NULL DEFAULT '1111100',
    hora_entrada     TIME NULL,
    hora_salida      TIME NULL,
    colacion_minutos INT NOT NULL DEFAULT 0,
    notas            VARCHAR(255) NULL,
    creado_por       INT NULL,
    creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
    FOREIGN KEY (creado_por)    REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_jornada_contractual_trabajador (trabajador_id, vigente_desde)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla jornadas_contractuales lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS patrones_turno (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    trabajador_id     INT NOT NULL,
    negocio_id        INT NOT NULL,
    dia_semana        TINYINT NOT NULL,
    hora_inicio       TIME NOT NULL,
    hora_fin          TIME NOT NULL,
    tipo              VARCHAR(20) NOT NULL DEFAULT 'normal',
    alternancia       VARCHAR(10) NOT NULL DEFAULT 'semanal',
    semana_referencia DATE NULL,
    vigente_desde     DATE NOT NULL,
    vigente_hasta     DATE NULL,
    activo            TINYINT(1) NOT NULL DEFAULT 1,
    creado_por        INT NULL,
    creado_en         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
    FOREIGN KEY (negocio_id)    REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (creado_por)    REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_patron_trabajador (trabajador_id, activo)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla patrones_turno lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS turnos_programados (
    id                        INT AUTO_INCREMENT PRIMARY KEY,
    trabajador_id             INT NOT NULL,
    negocio_id                INT NOT NULL,
    fecha                     DATE NOT NULL,
    hora_inicio               TIME NOT NULL,
    hora_fin                  TIME NOT NULL,
    tipo                      VARCHAR(20) NOT NULL DEFAULT 'normal',
    trabajador_reemplazado_id INT NULL,
    motivo                    VARCHAR(255) NULL,
    patron_id                 INT NULL,
    creado_por                INT NULL,
    creado_en                 TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    eliminado_en              DATETIME NULL,
    UNIQUE KEY uq_turno_trabajador_inicio (trabajador_id, fecha, hora_inicio),
    FOREIGN KEY (trabajador_id)             REFERENCES trabajadores(id) ON DELETE RESTRICT,
    FOREIGN KEY (negocio_id)                REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (trabajador_reemplazado_id) REFERENCES trabajadores(id) ON DELETE SET NULL,
    FOREIGN KEY (patron_id)                 REFERENCES patrones_turno(id) ON DELETE SET NULL,
    INDEX idx_turno_fecha (fecha),
    INDEX idx_turno_trabajador_fecha (trabajador_id, fecha)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla turnos_programados lista\n";
agregar_columna($pdo, 'turnos_programados', 'eliminado_en', 'DATETIME NULL');

$pdo->exec("CREATE TABLE IF NOT EXISTS jornadas_trabajador (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    uuid          CHAR(36) NOT NULL UNIQUE,
    trabajador_id INT NOT NULL,
    negocio_id    INT NOT NULL,
    abierta_en    DATETIME NOT NULL,
    cerrada_en    DATETIME NULL,
    estado        VARCHAR(20) NOT NULL DEFAULT 'abierta',
    origen        VARCHAR(20) NOT NULL DEFAULT 'pos',
    abierta_por   INT NULL,
    cerrada_por   INT NULL,
    creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    abierta_unica TINYINT GENERATED ALWAYS AS (IF(estado = 'abierta', 1, NULL)) VIRTUAL,
    FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
    FOREIGN KEY (negocio_id)    REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (abierta_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (cerrada_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
    UNIQUE KEY uq_jornada_abierta (trabajador_id, abierta_unica),
    INDEX idx_jornada_trabajador_fecha (trabajador_id, abierta_en),
    INDEX idx_jornada_estado (trabajador_id, estado)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla jornadas_trabajador lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS correcciones_asistencia (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    trabajador_id       INT NOT NULL,
    jornada_id          INT NULL,
    fecha               DATE NOT NULL,
    tipo_solicitud      VARCHAR(30) NOT NULL,
    valor_anterior      TEXT NULL,
    valor_propuesto     TEXT NOT NULL,
    motivo              TEXT NOT NULL,
    estado              VARCHAR(15) NOT NULL DEFAULT 'pendiente',
    solicitado_por      INT NULL,
    creado_en           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    revisado_por        INT NULL,
    revisado_en         DATETIME NULL,
    comentario_revision VARCHAR(255) NULL,
    FOREIGN KEY (trabajador_id)  REFERENCES trabajadores(id) ON DELETE RESTRICT,
    FOREIGN KEY (jornada_id)     REFERENCES jornadas_trabajador(id) ON DELETE SET NULL,
    FOREIGN KEY (solicitado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (revisado_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_correccion_jornada (jornada_id, estado),
    INDEX idx_correccion_trabajador_fecha (trabajador_id, fecha)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla correcciones_asistencia lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS cierres_asistencia (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    anio        SMALLINT NOT NULL,
    mes         TINYINT NOT NULL,
    negocio_id  INT NULL,
    cerrado_por INT NULL,
    cerrado_en  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cierre_periodo (anio, mes, negocio_id),
    FOREIGN KEY (negocio_id)  REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (cerrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla cierres_asistencia lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS cierre_asistencia_detalle (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    cierre_id            INT NOT NULL,
    trabajador_id        INT NOT NULL,
    fecha                DATE NOT NULL,
    minutos_normal       INT NOT NULL DEFAULT 0,
    minutos_reemplazo    INT NOT NULL DEFAULT 0,
    minutos_cambio_turno INT NOT NULL DEFAULT 0,
    minutos_adicional    INT NOT NULL DEFAULT 0,
    minutos_total        INT NOT NULL DEFAULT 0,
    estado               VARCHAR(20) NOT NULL,
    FOREIGN KEY (cierre_id)     REFERENCES cierres_asistencia(id) ON DELETE CASCADE,
    FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
    UNIQUE KEY uq_cierre_detalle (cierre_id, trabajador_id, fecha),
    INDEX idx_cierre_detalle_trabajador (trabajador_id, fecha)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla cierre_asistencia_detalle lista\n";

// Fase 7 (2026-12-12): snapshot ampliado para que los reportes de un periodo
// ya cerrado no necesiten recalcular nada -- entrada/salida representativas
// del dia y si ese dia de semana era laboral segun el contrato vigente AL
// CERRAR (para la modalidad de informe "dias contractuales").
agregar_columna($pdo, 'cierre_asistencia_detalle', 'entrada', "VARCHAR(5) NULL AFTER estado");
agregar_columna($pdo, 'cierre_asistencia_detalle', 'salida', "VARCHAR(5) NULL AFTER entrada");
agregar_columna($pdo, 'cierre_asistencia_detalle', 'es_dia_contractual', "TINYINT(1) NOT NULL DEFAULT 0 AFTER salida");

$pdo->exec("CREATE TABLE IF NOT EXISTS dispositivos_autorizados (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id    INT NOT NULL,
    nombre        VARCHAR(80) NOT NULL,
    token_hash    CHAR(64) NOT NULL,
    activo        TINYINT(1) NOT NULL DEFAULT 1,
    creado_por    INT NULL,
    creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ultimo_uso_en DATETIME NULL,
    revocado_en   DATETIME NULL,
    UNIQUE KEY uq_dispositivo_token (token_hash),
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE RESTRICT,
    FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla dispositivos_autorizados lista\n";

// Home del vendedor, Fase 4 (2026-12-15): meta mensual de ventas,
// configurable solo por un admin desde Usuarios -> Editar usuario. NULL =
// sin meta asignada (oculta la seccion en su Home); se "desactiva" volviendo
// a NULL -- un solo campo basta, sin columna aparte de activo/inactivo.
agregar_columna($pdo, 'usuarios', 'meta_mensual', "DECIMAL(14,2) NULL");

// Proveedor principal + "Ventas por proveedor" (2026-12-20): ver
// web/CLAUDE.md. producto_proveedor.principal marca cual proveedor de un
// producto se usa para reportes (a lo sumo uno, lo garantiza el codigo, no
// una llave unica). venta_items.proveedor es la foto congelada del nombre
// de ese proveedor al momento de la venta, mismo criterio que departamento.
agregar_columna($pdo, 'producto_proveedor', 'principal', "TINYINT(1) NOT NULL DEFAULT 0");
agregar_columna($pdo, 'venta_items', 'proveedor', "VARCHAR(150) NULL AFTER departamento");

$pdo->exec("CREATE TABLE IF NOT EXISTS corte_proveedores (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    corte_id  INT NOT NULL,
    proveedor VARCHAR(150) NOT NULL,
    cantidad  DECIMAL(14,3) NOT NULL DEFAULT 0,
    monto     DECIMAL(14,2) NOT NULL,
    FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla corte_proveedores lista\n";

// Revisión de seguridad previa a producción (2026-12-20) -- ver web/CLAUDE.md:
// identificador de instalación (evita que un celular que probó contra otra
// instalación/base de datos sincronice ventas acá), firma del catálogo
// sensible a cambios de proveedor (no solo de productos), y la tabla de
// ventas offline con atribución dudosa (caja original cerrada, instalación
// distinta, o sin identificador por ser de antes de este cambio).
agregar_columna($pdo, 'configuracion', 'instalacion_id', "CHAR(36) NULL");
agregar_columna($pdo, 'proveedores', 'actualizado_en',
    "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
agregar_columna($pdo, 'producto_proveedor', 'actualizado_en',
    "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");

$pdo->exec("CREATE TABLE IF NOT EXISTS ventas_revision (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    uuid            CHAR(36) NOT NULL UNIQUE,
    negocio_id      INT NULL,
    usuario_id      INT NULL,
    caja_sesion_id  INT NULL,
    instalacion_id  CHAR(36) NULL,
    motivo          VARCHAR(255) NOT NULL,
    payload         LONGTEXT NOT NULL,
    creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resuelto_en     DATETIME NULL,
    resuelto_por    INT NULL,
    FOREIGN KEY (negocio_id)     REFERENCES negocios(id)      ON DELETE SET NULL,
    FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)      ON DELETE SET NULL,
    FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
    FOREIGN KEY (resuelto_por)   REFERENCES usuarios(id)      ON DELETE SET NULL,
    INDEX idx_vrevision_pendiente (resuelto_en)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla ventas_revision lista\n";

// Se genera una sola vez, aquí mismo, para que quede lista de inmediato tras
// migrar (si no, se generaría sola en el primer acceso al POS -- ver
// App\Models\Configuracion::instalacionId() -- pero no hay que esperar).
// La clase se resuelve sola vía el autoload de app/bootstrap.php (ya cargado arriba).
$idInstalacion = \App\Models\Configuracion::instalacionId();
echo "  ~ identificador de instalación: $idInstalacion\n";

// Gestión de incidencias de "Ventas pendientes de revisión" (2026-12-20):
// ver web/CLAUDE.md. Reutiliza por completo la tabla ventas_revision ya
// creada arriba -- solo le agrega estado/motivo de descarte/observaciones.
agregar_columna($pdo, 'ventas_revision', 'estado', "VARCHAR(20) NOT NULL DEFAULT 'pendiente'");
agregar_columna($pdo, 'ventas_revision', 'motivo_descarte', "VARCHAR(255) NULL");
agregar_columna($pdo, 'ventas_revision', 'observaciones', "TEXT NULL");
if (!tiene_indice($pdo, 'ventas_revision', 'idx_vrevision_estado')) {
    $pdo->exec("ALTER TABLE ventas_revision ADD INDEX idx_vrevision_estado (estado)");
    echo "  + ventas_revision.idx_vrevision_estado agregado\n";
} else {
    echo "  - ventas_revision.idx_vrevision_estado ya existe\n";
}

echo "\n[Perfiles recordados + avatares de usuario (2026-12-25)]\n";
// Ver web/CLAUDE.md. El avatar es solo una clave de archivo en
// assets/avatares/ (ej. "animal_fox"); las cuentas recordadas en si viven
// 100% en localStorage del navegador -- no hay ninguna tabla nueva para eso.
agregar_columna($pdo, 'usuarios', 'avatar', "VARCHAR(40) NULL");

echo "\n[Verificacion automatica de transferencias (Mercado Pago)]\n";
// Ver web/CLAUDE.md. negocio_mercadopago: una fila por negocio (a diferencia
// de "configuracion", que es global para la IA), desactivada por defecto.
// transferencia_reservas: el UNIQUE (negocio_id, mp_payment_id) es la traba
// real contra el doble uso de una misma transferencia -- mismo criterio que
// caja_movimientos.uuid. Mismas definiciones que lib/esquema.sql.
$pdo->exec("CREATE TABLE IF NOT EXISTS negocio_mercadopago (
    negocio_id                 INT PRIMARY KEY,
    activado                   TINYINT(1) NOT NULL DEFAULT 0,
    access_token_cifrado       TEXT NULL,
    access_token_iv            VARCHAR(32) NULL,
    access_token_tag           VARCHAR(32) NULL,
    ventana_minutos            INT NOT NULL DEFAULT 5,
    ultima_prueba_en           TIMESTAMP NULL,
    ultima_prueba_ok           TINYINT(1) NULL,
    ultima_prueba_detalle      VARCHAR(255) NULL,
    actualizado_por            INT NULL,
    actualizado_en             TIMESTAMP NULL,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla negocio_mercadopago lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS transferencia_reservas (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id      INT NOT NULL,
    mp_payment_id   VARCHAR(40) NOT NULL,
    monto           DECIMAL(14,2) NOT NULL,
    caja_sesion_id  INT NULL,
    usuario_id      INT NULL,
    venta_id        INT NULL,
    creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expira_en       DATETIME NOT NULL,
    consumida_en    DATETIME NULL,
    UNIQUE KEY uq_reserva_mp (negocio_id, mp_payment_id),
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE SET NULL,
    INDEX idx_reserva_venta (venta_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla transferencia_reservas lista\n";

agregar_columna($pdo, 'venta_pagos', 'verificado_automaticamente', "TINYINT(1) NOT NULL DEFAULT 0");

echo "\n[Cobro con tarjeta por Mercado Pago Point (2026-12-27)]\n";
// Ver web/CLAUDE.md "Mercado Pago Point". Reutiliza el Access Token ya
// guardado en negocio_mercadopago (point_activado es un interruptor
// independiente del de transferencias). mp_point_terminal cachea
// localmente lo que devuelve GET /terminals/v1/list. caja_terminal_predeterminada
// guarda que maquina usa cada caja por defecto. mp_point_orden es el
// equivalente de transferencia_reservas para ordenes de cobro: el UNIQUE
// (negocio_id, external_reference) -- external_reference es el "intento_id"
// que genera el navegador en cada clic de "Enviar a maquina" (NUNCA la uuid
// de la venta, corregido 2026-12-28 -- ver App\Models\MpPointOrden) -- es
// la traba real contra doble clic/doble F12 sobre un mismo intento y contra
// dos cajas mandando el mismo intento dos veces.
agregar_columna($pdo, 'negocio_mercadopago', 'point_activado', "TINYINT(1) NOT NULL DEFAULT 0");
agregar_columna($pdo, 'negocio_mercadopago', 'point_webhook_secret_cifrado', "TEXT NULL");
agregar_columna($pdo, 'negocio_mercadopago', 'point_webhook_secret_iv', "VARCHAR(32) NULL");
agregar_columna($pdo, 'negocio_mercadopago', 'point_webhook_secret_tag', "VARCHAR(32) NULL");
agregar_columna($pdo, 'negocio_mercadopago', 'point_ultima_prueba_en', "TIMESTAMP NULL");
agregar_columna($pdo, 'negocio_mercadopago', 'point_ultima_prueba_ok', "TINYINT(1) NULL");
agregar_columna($pdo, 'negocio_mercadopago', 'point_ultima_prueba_detalle', "VARCHAR(255) NULL");

$pdo->exec("CREATE TABLE IF NOT EXISTS mp_point_terminal (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id           INT NOT NULL,
    terminal_id          VARCHAR(80) NOT NULL,
    pos_id               VARCHAR(40) NULL,
    store_id             VARCHAR(40) NULL,
    external_pos_id      VARCHAR(80) NULL,
    operating_mode       VARCHAR(20) NULL,
    nombre_personalizado VARCHAR(60) NULL,
    habilitada           TINYINT(1) NOT NULL DEFAULT 1,
    actualizado_en       TIMESTAMP NULL,
    UNIQUE KEY uq_point_terminal (negocio_id, terminal_id),
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla mp_point_terminal lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS caja_terminal_predeterminada (
    negocio_id   INT NOT NULL,
    caja         VARCHAR(40) NOT NULL,
    terminal_id  VARCHAR(80) NULL,
    actualizado_en TIMESTAMP NULL,
    PRIMARY KEY (negocio_id, caja),
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla caja_terminal_predeterminada lista\n";

$pdo->exec("CREATE TABLE IF NOT EXISTS mp_point_orden (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id       INT NOT NULL,
    caja_sesion_id   INT NULL,
    usuario_id       INT NULL,
    terminal_id      VARCHAR(80) NOT NULL,
    external_reference VARCHAR(64) NOT NULL,
    order_id         VARCHAR(40) NULL,
    payment_id       VARCHAR(40) NULL,
    monto            DECIMAL(14,2) NOT NULL,
    estado           VARCHAR(20) NOT NULL DEFAULT 'creando',
    mp_status        VARCHAR(30) NULL,
    mp_status_detail VARCHAR(40) NULL,
    mensaje_error    VARCHAR(255) NULL,
    venta_id         INT NULL,
    idempotency_key  VARCHAR(64) NOT NULL,
    creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en   TIMESTAMP NULL,
    consumida_en     DATETIME NULL,
    UNIQUE KEY uq_point_orden_ref (negocio_id, external_reference),
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE SET NULL,
    INDEX idx_point_orden_venta (venta_id),
    INDEX idx_point_orden_orderid (order_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla mp_point_orden lista\n";

agregar_columna($pdo, 'venta_pagos', 'mp_terminal_id', "VARCHAR(80) NULL");

// 2026-12-29: validación del medio de pago real (ver App\Models\MpPointOrden,
// web/CLAUDE.md "Mercado Pago Point" -- bug real encontrado en pruebas
// físicas: la terminal reporta la orden como "processed" aunque el cliente
// haya pagado en efectivo o QR en vez de tarjeta). mp_payment_method_tipo/
// _id son el valor crudo de transactions.payments[0].payment_method de la
// API (type/id); mp_payment_monto es el monto que la API reporta para esa
// transacción, para poder compararlo con el monto esperado antes de dar por
// válido un cobro con tarjeta.
agregar_columna($pdo, 'mp_point_orden', 'mp_payment_method_tipo', "VARCHAR(30) NULL");
agregar_columna($pdo, 'mp_point_orden', 'mp_payment_method_id', "VARCHAR(30) NULL");
agregar_columna($pdo, 'mp_point_orden', 'mp_payment_monto', "DECIMAL(14,2) NULL");

echo "\n[Mercado Pago Point -- Etapa 2: efectivo + IVA seleccionable]\n";
// Ver web/CLAUDE.md "Mercado Pago Point". 3 interruptores nuevos en
// negocio_mercadopago (cada uno independiente, mismo criterio que
// point_activado): activar cobro en efectivo vía Point, permitir elegir
// Afecta/Exenta desde el POS, e imprimir automáticamente el comprobante del
// vendedor (antes esto estaba fijo en 'no_ticket', sin ningún interruptor).
agregar_columna($pdo, 'negocio_mercadopago', 'point_cash_activado', "TINYINT(1) NOT NULL DEFAULT 0");
agregar_columna($pdo, 'negocio_mercadopago', 'point_iva_seleccionable', "TINYINT(1) NOT NULL DEFAULT 0");
agregar_columna($pdo, 'negocio_mercadopago', 'point_print_automatico', "TINYINT(1) NOT NULL DEFAULT 0");
// "medio" distingue tarjeta/efectivo en una orden de Point; "condicion_tributaria"
// es lo que se le pidió a la máquina (payer_condition), guardado antes de
// mandar la orden para que una recuperación de cobro huérfano sepa qué se
// había pedido.
agregar_columna($pdo, 'mp_point_orden', 'medio', "VARCHAR(10) NOT NULL DEFAULT 'tarjeta'");
agregar_columna($pdo, 'mp_point_orden', 'condicion_tributaria', "VARCHAR(10) NULL");
// Qué condición tributaria quedó registrada en esa línea de pago (NULL para
// transferencia/crédito y para quien no usa esta función).
agregar_columna($pdo, 'venta_pagos', 'condicion_tributaria', "VARCHAR(10) NULL");

echo "\n[Ventana Cobrar: cada cobro recuerda su venta (2026-12-30)]\n";
// Ver web/CLAUDE.md "Ventana Cobrar". La venta queda guardada junto al cobro
// ANTES de enviarlo a la máquina: si el pago se aprueba y la página se cierra,
// se puede registrar esa misma venta sin cobrar otra vez.
agregar_columna($pdo, 'mp_point_orden', 'venta_uuid', "VARCHAR(36) NULL");
agregar_columna($pdo, 'mp_point_orden', 'venta_datos', "MEDIUMTEXT NULL");
if (!$pdo->query("SHOW INDEX FROM mp_point_orden WHERE Key_name = 'idx_point_orden_venta_uuid'")->fetch()) {
    $pdo->exec('ALTER TABLE mp_point_orden ADD INDEX idx_point_orden_venta_uuid (venta_uuid)');
    echo "  + índice mp_point_orden.venta_uuid\n";
}

echo "\n[Protección de las ventas pendientes (2026-12-29)]\n";
// Ver web/CLAUDE.md "Protección de las ventas pendientes". Solo agrega columnas
// a ventas_revision; las filas existentes quedan como tipo 'bloqueada', que es
// lo que ya eran.
agregar_columna($pdo, 'ventas_revision', 'tipo', "VARCHAR(20) NOT NULL DEFAULT 'bloqueada'");
agregar_columna($pdo, 'ventas_revision', 'venta_id', "INT NULL");
agregar_columna($pdo, 'ventas_revision', 'intentos', "INT NOT NULL DEFAULT 0");
agregar_columna($pdo, 'ventas_revision', 'ultimo_intento_en', "DATETIME NULL");
agregar_columna($pdo, 'ventas_revision', 'ultimo_error', "VARCHAR(255) NULL");

echo "\n[Ventas fuera de cierre (2026-12-30)]\n";
// Ver web/CLAUDE.md "Ventas fuera de cierre". Tabla aparte: los cortes y los
// turnos ya cerrados no se tocan. Los nombres se copian para que el historial
// sobreviva aunque después se elimine la cuenta.
agregar_columna($pdo, 'ventas_revision', 'responsable_nombre', "VARCHAR(150) NULL");
agregar_columna($pdo, 'ventas_revision', 'vendedora_nombre', "VARCHAR(150) NULL");
$pdo->exec("UPDATE ventas_revision r JOIN usuarios u ON u.id = r.resuelto_por
               SET r.responsable_nombre = u.nombre WHERE r.responsable_nombre IS NULL");
$pdo->exec("UPDATE ventas_revision r JOIN usuarios u ON u.id = r.usuario_id
               SET r.vendedora_nombre = u.nombre WHERE r.vendedora_nombre IS NULL");
$pdo->exec("CREATE TABLE IF NOT EXISTS ventas_fuera_cierre (
  venta_id            INT PRIMARY KEY,
  revision_id         INT NULL,
  negocio_id          INT NOT NULL,
  caja_sesion_id      INT NULL,
  corte_id            INT NULL,
  efectivo            DECIMAL(14,2) NOT NULL DEFAULT 0,
  posterior_cierre    TINYINT(1) NOT NULL DEFAULT 0,
  inventario_omitido  VARCHAR(255) NULL,
  regularizada_en     DATETIME NOT NULL,
  regularizada_por    INT NULL,
  regularizada_nombre VARCHAR(150) NOT NULL,
  conciliacion        VARCHAR(20) NOT NULL DEFAULT 'pendiente',
  conciliacion_nota   VARCHAR(255) NULL,
  conciliada_en       DATETIME NULL,
  conciliada_por      INT NULL,
  conciliada_nombre   VARCHAR(150) NULL,
  FOREIGN KEY (venta_id)         REFERENCES ventas(id)        ON DELETE CASCADE,
  FOREIGN KEY (negocio_id)       REFERENCES negocios(id)      ON DELETE CASCADE,
  FOREIGN KEY (caja_sesion_id)   REFERENCES caja_sesiones(id) ON DELETE SET NULL,
  FOREIGN KEY (corte_id)         REFERENCES cortes(id)        ON DELETE SET NULL,
  FOREIGN KEY (regularizada_por) REFERENCES usuarios(id)      ON DELETE SET NULL,
  FOREIGN KEY (conciliada_por)   REFERENCES usuarios(id)      ON DELETE SET NULL,
  INDEX idx_vfc_corte (corte_id),
  INDEX idx_vfc_sesion (caja_sesion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tabla ventas_fuera_cierre lista\n";

echo "\n[Facturas: lectura con IA en tres estados (2026-12-30)]\n";
// JSON con lo que leyo la IA, lo que se corrigio a mano y los datos que no tienen
// columna propia (receptor, vencimiento, neto, IVA...). Las facturas ya guardadas
// quedan en NULL. Ver web/CLAUDE.md "Facturas: lectura con IA en tres estados".
// Una sola vez, junto con esa columna: quien tenia guardado el modelo anterior pasa al
// predeterminado (lib/ia_modelos.php). Si despues se elige el anterior, se respeta.
if (!tiene_columna($pdo, 'facturas', 'lectura_ia')) {
    $pdo->exec("UPDATE configuracion SET ia_modelo = NULL WHERE ia_modelo LIKE 'claude-haiku-4-5%'");
}
agregar_columna($pdo, 'facturas', 'lectura_ia', "TEXT NULL AFTER notas");

echo "\n[Reportes y sugerencias (2026-12-30)]\n";
// Ver web/CLAUDE.md "Reportes y sugerencias". Tres tablas nuevas; no toca ninguna existente.
$pdo->exec("CREATE TABLE IF NOT EXISTS reportes (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  solicitud       CHAR(32) NOT NULL UNIQUE,
  tipo            VARCHAR(10) NOT NULL,
  modulo          VARCHAR(20) NOT NULL,
  descripcion     TEXT NOT NULL,
  estado          VARCHAR(12) NOT NULL DEFAULT 'pendiente',
  prioridad       TINYINT NOT NULL DEFAULT 3,
  usuario_id      INT NULL,
  usuario_nombre  VARCHAR(150) NOT NULL,
  negocio_id      INT NULL,
  negocio_nombre  VARCHAR(150) NULL,
  caja            VARCHAR(80) NULL,
  pagina          VARCHAR(80) NULL,
  dispositivo     VARCHAR(20) NULL,
  sistema         VARCHAR(40) NULL,
  navegador       VARCHAR(40) NULL,
  resolucion      VARCHAR(40) NULL,
  version         VARCHAR(20) NULL,
  respuesta       TEXT NULL,
  notas_privadas  TEXT NULL,
  creado_en       DATETIME NOT NULL,
  actualizado_en  DATETIME NOT NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE SET NULL,
  INDEX idx_reporte_estado (estado, prioridad),
  INDEX idx_reporte_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS reporte_imagenes (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  reporte_id  INT NOT NULL,
  archivo     VARCHAR(60) NOT NULL,
  ancho       INT NOT NULL,
  alto        INT NOT NULL,
  FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS reporte_historial (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  reporte_id      INT NOT NULL,
  usuario_id      INT NULL,
  usuario_nombre  VARCHAR(150) NOT NULL,
  accion          VARCHAR(20) NOT NULL,
  detalle         TEXT NULL,
  creado_en       DATETIME NOT NULL,
  FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "  ~ tablas reportes, reporte_imagenes y reporte_historial listas\n";

echo "\nListo. Migraciones aplicadas.\n";
