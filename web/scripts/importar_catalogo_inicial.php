<?php
declare(strict_types=1);

/**
 * Importa un catálogo completo (categorías + proveedores + productos +
 * asociaciones producto-proveedor + proveedor principal) desde el JSON que
 * genera el export de catálogo (formato "minimark_catalogo_v1") -- pensado
 * para sembrar una instalación recién creada con instalar.php, que nace sin
 * productos a propósito. El formato .xlsx de "Cargar/actualizar catálogo"
 * (herramienta_productos.php) NO conserva el proveedor principal; este
 * script sí, reusando los mismos resolutores de lib/productos.php (sin
 * duplicar su lógica de "evitar proveedores duplicados").
 *
 * Es idempotente: se puede correr más de una vez con el mismo archivo sin
 * duplicar nada (codigo de producto es UNIQUE, proveedor/categoría se
 * resuelven por nombre normalizado).
 *
 * Solo por consola (requiere acceso SSH/Terminal en el hosting):
 *   php scripts/importar_catalogo_inicial.php /ruta/al/catalogo_productos.json
 *
 * Sin acceso a consola: usar "Cargar/actualizar catálogo"
 * (herramienta_productos.php) con el .xlsx exportado desde esa misma
 * pantalla -- funciona igual salvo por "proveedor principal" en productos
 * con más de un proveedor, que hay que corregir a mano después (Nuevo/
 * Editar producto). Ver INSTALACION.txt.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se ejecuta por consola (php scripts/importar_catalogo_inicial.php archivo.json).');
}

require __DIR__ . '/../lib/db.php';
require __DIR__ . '/../lib/productos.php';

function log_linea(string $msg): void
{
    echo $msg . "\n";
}

$ruta = $argv[1] ?? '';
if ($ruta === '') {
    log_linea('Uso: php importar_catalogo_inicial.php /ruta/al/catalogo_productos.json');
    exit(1);
}

if (!is_file($ruta)) {
    log_linea("No se encontró el archivo: $ruta");
    exit(1);
}

$datos = json_decode((string)file_get_contents($ruta), true);
if (!is_array($datos) || ($datos['formato'] ?? '') !== 'minimark_catalogo_v1') {
    log_linea('El archivo no tiene el formato esperado (minimark_catalogo_v1).');
    exit(1);
}

$pdo = obtener_pdo();
$pdo->beginTransaction();
try {
    $categoriasCreadas = 0;
    foreach ($datos['categorias'] ?? [] as $cat) {
        $nombre = trim((string)($cat['nombre'] ?? ''));
        if ($nombre === '') continue;
        $existe = $pdo->prepare('SELECT 1 FROM categorias_producto WHERE nombre = ?');
        $existe->execute([$nombre]);
        if ($existe->fetchColumn()) continue;
        $pdo->prepare('INSERT INTO categorias_producto (nombre, activo) VALUES (?, ?)')
            ->execute([$nombre, (int)($cat['activo'] ?? 1)]);
        $categoriasCreadas++;
    }

    $proveedoresCreados = 0;
    foreach ($datos['proveedores'] ?? [] as $prov) {
        $nombre = trim((string)($prov['nombre'] ?? ''));
        if ($nombre === '' || _prod_buscar_proveedor($pdo, $nombre)) continue;
        $pdo->prepare(
            'INSERT INTO proveedores (negocio_id, nombre, rut, telefono, correo, activo) VALUES (NULL, ?, ?, ?, ?, ?)'
        )->execute([
            $nombre,
            $prov['rut'] !== '' ? ($prov['rut'] ?? null) : null,
            $prov['telefono'] !== '' ? ($prov['telefono'] ?? null) : null,
            $prov['correo'] !== '' ? ($prov['correo'] ?? null) : null,
            (int)($prov['activo'] ?? 1),
        ]);
        $proveedoresCreados++;
    }

    $buscarProducto = $pdo->prepare('SELECT id FROM productos WHERE codigo = ?');
    $insertarProducto = $pdo->prepare(
        'INSERT INTO productos (codigo, nombre, precio_costo, precio_venta, precio_mayoreo, departamento, tipo_venta, afecto_iva, activo)
         VALUES (?,?,?,?,?,?,?,?,?)'
    );
    $actualizarProducto = $pdo->prepare(
        'UPDATE productos SET nombre=?, precio_costo=?, precio_venta=?, precio_mayoreo=?, departamento=?, tipo_venta=?, afecto_iva=?, activo=? WHERE id=?'
    );
    $fijarPrincipal = $pdo->prepare('UPDATE producto_proveedor SET principal = (proveedor_id = ?) WHERE producto_id = ?');

    $nuevos = 0;
    $actualizados = 0;
    foreach ($datos['productos'] ?? [] as $p) {
        $codigo = trim((string)($p['codigo'] ?? ''));
        if ($codigo === '') continue;

        $categoriaFinal = null;
        if (!empty($p['categoria'])) {
            $categoriaFinal = _prod_resolver_categoria($pdo, (string)$p['categoria']);
        }

        $buscarProducto->execute([$codigo]);
        $existenteId = $buscarProducto->fetchColumn();

        $args = [
            (string)$p['nombre'],
            $p['precio_costo'],
            $p['precio_venta'],
            $p['precio_mayoreo'] ?? null,
            $categoriaFinal,
            $p['tipo_venta'] ?? null,
            (int)($p['afecto_iva'] ?? 1),
            (int)($p['activo'] ?? 1),
        ];
        if ($existenteId) {
            $actualizarProducto->execute([...$args, $existenteId]);
            $productoId = (int)$existenteId;
            $actualizados++;
        } else {
            $insertarProducto->execute([$codigo, ...$args]);
            $productoId = (int)$pdo->lastInsertId();
            $nuevos++;
        }

        $proveedorIds = [];
        foreach ($p['proveedores'] ?? [] as $nombreProv) {
            $r = _prod_resolver_proveedor($pdo, (string)$nombreProv);
            $proveedorIds[] = $r['id'];
        }
        if ($proveedorIds) {
            _prod_reconciliar_proveedores($pdo, $productoId, $proveedorIds);
            $principalNombre = trim((string)($p['proveedor_principal'] ?? ''));
            $principalId = null;
            if ($principalNombre !== '') {
                $r = _prod_buscar_proveedor($pdo, $principalNombre);
                $principalId = $r['id'] ?? null;
            }
            $fijarPrincipal->execute([$principalId ?? $proveedorIds[0], $productoId]);
        }
    }

    $pdo->commit();
    log_linea("Categorías nuevas: $categoriasCreadas");
    log_linea("Proveedores nuevos: $proveedoresCreados");
    log_linea("Productos nuevos: $nuevos | actualizados: $actualizados");
    log_linea('Listo.');
} catch (Throwable $e) {
    $pdo->rollBack();
    log_linea('Error, no se guardó nada: ' . $e->getMessage());
    exit(1);
}
