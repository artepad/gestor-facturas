<?php
/**
 * Base de Datos de Productos: carga del catálogo desde el Excel de Eleventa,
 * estado de actualización y búsqueda. Lo usan herramienta_productos.php (la
 * administración) y productos_buscar.php (el autocompletar del Gestor de
 * Etiquetas).
 *
 * El Excel (.xlsx) se parsea con ZipArchive + SimpleXML nativos de PHP: un
 * .xlsx es un .zip con XML adentro. Así NO hace falta Composer ni PhpSpreadsheet,
 * coherente con el proyecto "PHP plano sin frameworks". El parseo ocurre una sola
 * vez al subir el archivo (no en cada búsqueda): los datos quedan en MySQL.
 */

require_once __DIR__ . '/db.php';

// Encabezados reconocidos -> columna en la tabla productos. La clave es el
// texto del encabezado normalizado (minúsculas, sin tildes ni espacios extra);
// así el orden de las columnas en el Excel puede cambiar sin romper nada.
// Incluye los DOS formatos a la vez (2026-12-02): el viejo de Eleventa (para
// mantener la compatibilidad mientras se termina de migrar) y el propio del
// sistema (ver web/CLAUDE.md, "Catálogo de productos: formato propio"). No
// hace falta "detectar" cuál es: cada fila solo llena los campos cuyo
// encabezado encontró, y el resto queda null — eso ya alcanza para que un
// Excel viejo siga funcionando exactamente igual que antes (sin categoría,
// proveedores ni estado) y uno nuevo traiga todo.
//
// OJO: "departamento" (Eleventa) y "categoria" (formato propio) van a campos
// DISTINTOS a propósito, aunque los dos terminen en la misma columna de la
// BD (productos.departamento). "departamento" es el campo histórico que
// comparar_catalogos()/Unificar catálogos ya leía y SIGUE sin usarse para
// asignar categoría (durante años ahí vivían nombres de proveedor, no
// categorías reales — ver "Migración Departamento → Proveedores" en
// web/CLAUDE.md); "categoria" es el nuevo, el único que
// generar_preview_importacion()/aplicar_importacion() usan para asignar.
const PRODUCTOS_COLUMNAS = [
    // Eleventa (formato antiguo)
    'codigo'        => 'codigo',
    'producto'      => 'nombre',
    'p. costo'      => 'precio_costo',
    'p. venta'      => 'precio_venta',
    'p. mayoreo'    => 'precio_mayoreo',
    'departamento'  => 'departamento',
    'tipo de venta' => 'tipo_venta',
    // Formato propio (2026-12-01/02)
    'codigo de barras'    => 'codigo',
    'nombre del producto' => 'nombre',
    'precio costo'        => 'precio_costo',
    'precio venta'        => 'precio_venta',
    'categoria'           => 'categoria',
    'proveedores'         => 'proveedores',
    'estado'              => 'activo',
];

/** Normaliza un encabezado para compararlo: minúsculas, sin tildes ni dobles espacios. */
function _prod_norm_encabezado(string $s): string
{
    $s = trim(mb_strtolower($s, 'UTF-8'));
    $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
    return preg_replace('/\s+/', ' ', $s);
}

/**
 * Convierte una referencia de celda (ej. "C12") en índice de columna 0-based
 * (A=0, B=1, ... Z=25, AA=26, ...).
 */
function _prod_col_indice(string $ref): int
{
    $letras = preg_replace('/[0-9]+/', '', $ref);
    $n = 0;
    $len = strlen($letras);
    for ($i = 0; $i < $len; $i++) {
        $n = $n * 26 + (ord($letras[$i]) - 64); // 'A' = 65
    }
    return $n - 1;
}

/** Parsea un precio del Excel (texto chileno "$2.000") a número entero o null. */
function _prod_precio($v): ?float
{
    if ($v === null) return null;
    $s = preg_replace('/[^\d]/', '', (string)$v);  // deja solo dígitos
    return $s === '' ? null : (float)$s;
}

/**
 * Lee un .xlsx de Eleventa y devuelve los productos.
 * Devuelve ['filas' => [['codigo','nombre','precio_costo',...], ...],
 *           'total' => N, 'omitidos' => M].
 * Lanza RuntimeException con un mensaje claro si el archivo no se puede leer o
 * no tiene los encabezados esperados (no es el export de Eleventa).
 */
function parsear_excel_productos(string $ruta): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('El servidor no tiene la extensión Zip de PHP habilitada.');
    }
    $zip = new ZipArchive();
    if ($zip->open($ruta) !== true) {
        throw new RuntimeException('No se pudo abrir el archivo. ¿Es un Excel .xlsx válido?');
    }

    // 1) Tabla de cadenas compartidas (las celdas de texto apuntan acá).
    $compartidas = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');
    if ($ss !== false) {
        $xml = @simplexml_load_string($ss);
        if ($xml !== false) {
            foreach ($xml->si as $si) {
                if (isset($si->t)) {
                    $compartidas[] = (string)$si->t;
                } else {                       // texto enriquecido: une los <r><t>
                    $txt = '';
                    foreach ($si->r as $r) $txt .= (string)$r->t;
                    $compartidas[] = $txt;
                }
            }
        }
    }

    // 2) Primera hoja.
    $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($hoja === false) {
        throw new RuntimeException('El Excel no tiene hojas legibles.');
    }
    $xml = @simplexml_load_string($hoja);
    if ($xml === false) {
        throw new RuntimeException('No se pudo leer el contenido del Excel.');
    }

    // Devuelve el valor (ya resuelto) de una celda <c>.
    $valor = function ($c) use ($compartidas) {
        $t = (string)$c['t'];
        $v = (string)$c->v;
        if ($t === 's') return $compartidas[(int)$v] ?? '';   // cadena compartida
        if ($t === 'inlineStr') return (string)$c->is->t;     // cadena en línea
        return $v;                                            // número/texto directo
    };

    $filas = [];
    $omitidos = 0;
    $mapa = null;        // índice de columna -> nombre de campo (se arma en la fila 1)

    foreach ($xml->sheetData->row as $row) {
        // Junta las celdas de la fila por índice de columna.
        $celdas = [];
        foreach ($row->c as $c) {
            $celdas[_prod_col_indice((string)$c['r'])] = trim($valor($c));
        }
        if (!$celdas) continue;

        // La primera fila con datos define el mapa de columnas (encabezados).
        if ($mapa === null) {
            $mapa = [];
            foreach ($celdas as $idx => $texto) {
                $clave = _prod_norm_encabezado($texto);
                if (isset(PRODUCTOS_COLUMNAS[$clave])) {
                    $mapa[$idx] = PRODUCTOS_COLUMNAS[$clave];
                }
            }
            if (!in_array('codigo', $mapa, true) || !in_array('nombre', $mapa, true)) {
                throw new RuntimeException(
                    'No se reconoce este Excel: faltan las columnas de Código y/o Nombre '
                    . '(ni el formato propio del sistema ni el de Eleventa las encontraron).'
                );
            }
            continue;
        }

        // Filas de datos.
        $fila = ['codigo'=>'', 'nombre'=>'', 'precio_costo'=>null, 'precio_venta'=>null,
                 'precio_mayoreo'=>null, 'departamento'=>null, 'tipo_venta'=>null,
                 'categoria'=>null, 'proveedores'=>null, 'activo'=>null];
        foreach ($mapa as $idx => $campo) {
            $celda = $celdas[$idx] ?? '';
            if ($campo === 'codigo' || $campo === 'nombre') {
                $fila[$campo] = $celda;
            } elseif (in_array($campo, ['precio_costo','precio_venta','precio_mayoreo'], true)) {
                $fila[$campo] = _prod_precio($celda);
            } elseif ($campo === 'activo') {
                // Columna "Estado" del formato propio: Activo/Inactivo (cualquier
                // otro texto, o celda vacía, se trata como "no especificado" —
                // nunca se asume un valor al adivinar, eso lo decide quien revisa
                // la vista previa de la importación).
                $norm = _prod_norm_encabezado($celda);
                $fila[$campo] = $norm === 'activo' ? 1 : ($norm === 'inactivo' ? 0 : null);
            } elseif ($campo === 'proveedores') {
                $fila[$campo] = ($celda === '' || $celda === '-') ? null : mb_substr($celda, 0, 255);
            } else {
                $fila[$campo] = ($celda === '' || $celda === '-') ? null : mb_substr($celda, 0, 150);
            }
        }

        // Una fila sin código o sin nombre no sirve para etiquetas: se omite.
        if ($fila['codigo'] === '' || $fila['nombre'] === '') {
            $omitidos++;
            continue;
        }
        $fila['codigo'] = mb_substr($fila['codigo'], 0, 40);
        $fila['nombre'] = mb_substr($fila['nombre'], 0, 255);
        $filas[] = $fila;
    }

    // Deduplica por código (gana la última aparición), como hace Eleventa.
    $porCodigo = [];
    foreach ($filas as $f) $porCodigo[$f['codigo']] = $f;
    $filas = array_values($porCodigo);

    return ['filas' => $filas, 'total' => count($filas), 'omitidos' => $omitidos];
}

/**
 * Reemplaza por completo el catálogo de un negocio con las filas parseadas.
 * Transacción atómica: registra la carga, borra el catálogo viejo e inserta el
 * nuevo por lotes. Si algo falla, hace rollBack y el catálogo anterior queda
 * intacto. Devuelve el id de la carga creada.
 */
function reemplazar_catalogo(PDO $pdo, int $negocioId, array $parse, array $meta): int
{
    $filas = $parse['filas'] ?? [];
    if (!$filas) {
        // Salvaguarda anti-borrado: nunca vaciamos el catálogo con un archivo vacío.
        throw new RuntimeException('El Excel no contiene productos válidos; no se cambió nada.');
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "INSERT INTO producto_cargas (negocio_id, archivo_nombre, total_productos, total_omitidos, cargado_por)
             VALUES (?, ?, ?, ?, ?)"
        );
        $st->execute([
            $negocioId,
            mb_substr((string)($meta['archivo'] ?? ''), 0, 255),
            $parse['total'] ?? count($filas),
            $parse['omitidos'] ?? 0,
            $meta['usuario_id'] ?? null,
        ]);
        $cargaId = (int)$pdo->lastInsertId();

        // UPSERT: actualiza lo que ya existe y agrega lo nuevo. NUNCA borra.
        // Antes esto hacía DELETE + INSERT del catálogo completo; con el
        // catálogo compartido eso habría vaciado el de los dos negocios, y
        // además se llevaría el stock por delante (ver docs/POS_DISENO.md 7.1).
        $antes = (int)$pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
        $usuarioId = $meta['usuario_id'] ?? null;

        // Inserta por lotes de 500 filas (9 columnas por fila) para que sea rápido.
        // "departamento"/Categoría NO se toca acá a propósito (ver web/CLAUDE.md,
        // Categorías de producto): el Excel de Eleventa es la misma fuente
        // suelta que antes traía nombres de proveedor en ese campo, y como ese
        // texto casi nunca coincide con las categorías ya gobernadas desde la
        // web, sobrescribirlo en cada carga borraría a mano lo que el dueño ya
        // asignó con cuidado. Un producto nuevo nace sin categoría; uno que ya
        // existe nunca la pierde por recargar el Excel.
        $cols = 9;
        $porLote = 500;
        foreach (array_chunk($filas, $porLote) as $lote) {
            $marca = implode(',', array_fill(0, count($lote), '(' . implode(',', array_fill(0, $cols, '?')) . ')'));
            $sql = "INSERT INTO productos
                    (codigo, nombre, precio_costo, precio_venta, precio_mayoreo,
                     tipo_venta, carga_id, creado_por, actualizado_por)
                    VALUES $marca
                    ON DUPLICATE KEY UPDATE
                      nombre          = VALUES(nombre),
                      precio_costo    = VALUES(precio_costo),
                      precio_venta    = VALUES(precio_venta),
                      precio_mayoreo  = VALUES(precio_mayoreo),
                      tipo_venta      = VALUES(tipo_venta),
                      carga_id        = VALUES(carga_id),
                      actualizado_por = VALUES(actualizado_por)";
            $valores = [];
            foreach ($lote as $f) {
                $valores[] = $f['codigo'];
                $valores[] = $f['nombre'];
                $valores[] = $f['precio_costo'];
                $valores[] = $f['precio_venta'];
                $valores[] = $f['precio_mayoreo'];
                $valores[] = $f['tipo_venta'];
                $valores[] = $cargaId;
                $valores[] = $usuarioId;    // creado_por (solo si es nuevo)
                $valores[] = $usuarioId;    // actualizado_por
            }
            $pdo->prepare($sql)->execute($valores);
        }

        // Cuántos entraron nuevos y cuántos se actualizaron (para avisar al usuario).
        $despues = (int)$pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
        $nuevos = $despues - $antes;
        $pdo->prepare(
            "UPDATE producto_cargas SET total_nuevos = ?, total_actualizados = ? WHERE id = ?"
        )->execute([$nuevos, count($filas) - $nuevos, $cargaId]);

        $pdo->commit();
        return $cargaId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// ============================================================================
// Importar catálogo CON VISTA PREVIA (2026-12-02, formato propio — ver
// web/CLAUDE.md). Reemplaza, para el flujo normal de "Cargar / actualizar
// catálogo", a reemplazar_catalogo() (que queda tal cual, sin usarse desde
// ahí, por si algo más la necesitara): ahora subir un Excel arma una vista
// previa (producto_importaciones + producto_importacion_items) que el
// administrador revisa y confirma, en vez de aplicar los cambios al toque.
// Mismo patrón que producto_unificaciones/aplicar_unificacion() más abajo en
// este archivo (cabecera + items, revisando|aplicada|descartada).
// ============================================================================

/** Normaliza un nombre de proveedor para compararlo (mismo criterio que
 * App\Models\Compra::normalizarNombreProveedor() — repetido acá a propósito:
 * lib/*.php nunca llama a App\Models\*, es al revés). */
function _prod_norm_proveedor(string $s): string
{
    $s = trim(mb_strtolower($s, 'UTF-8'));
    $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n']);
    return preg_replace('/[^a-z0-9]+/', '', $s);
}

/** Busca un proveedor por nombre (normalizado, insensible a mayúsculas/tildes). Null si no existe. */
function _prod_buscar_proveedor(PDO $pdo, string $nombre): ?array
{
    $clave = _prod_norm_proveedor($nombre);
    if ($clave === '') return null;
    foreach ($pdo->query('SELECT id, nombre FROM proveedores')->fetchAll() as $p) {
        if (_prod_norm_proveedor($p['nombre']) === $clave) return $p;
    }
    return null;
}

/** Divide la celda "Proveedores" ("Agrosuper, Arcor") en nombres limpios, sin vacíos. */
function _prod_separar_proveedores(string $celda): array
{
    $nombres = array_map('trim', explode(',', $celda));
    return array_values(array_filter($nombres, fn($n) => $n !== ''));
}

/**
 * Arma la vista previa de una importación: para cada fila del Excel ya
 * parseado, decide si el producto es nuevo, se actualiza o queda sin cambios
 * (comparando contra el catálogo real EN ESTE MOMENTO), y junta además las
 * categorías y proveedores que todavía no existen. No escribe nada en la
 * base de datos — todo lo que decide queda en el array que devuelve, listo
 * para guardarse con crear_importacion().
 *
 * Devuelve ['items' => [...], 'categorias_nuevas' => [...], 'proveedores_nuevos' => [...],
 *           'total_nuevos'=>N, 'total_actualizados'=>N, 'total_sin_cambios'=>N].
 */
function generar_preview_importacion(PDO $pdo, array $filas): array
{
    require_once __DIR__ . '/auditoria.php'; // cambios_json()

    $categoriasExistentes = array_column(
        $pdo->query('SELECT nombre FROM categorias_producto')->fetchAll(), 'nombre'
    );
    $categoriasExistentesNorm = array_map(fn($n) => mb_strtolower(trim($n), 'UTF-8'), $categoriasExistentes);

    $items = [];
    $categoriasNuevas = [];
    $proveedoresNuevos = [];
    $totales = ['nuevo' => 0, 'actualizado' => 0, 'sin_cambios' => 0];

    $buscarProducto = $pdo->prepare('SELECT * FROM productos WHERE codigo = ?');
    $buscarProveedoresDe = $pdo->prepare(
        "SELECT pr.nombre FROM producto_proveedor pp
           JOIN proveedores pr ON pr.id = pp.proveedor_id
          WHERE pp.producto_id = ? ORDER BY pr.nombre"
    );

    foreach ($filas as $f) {
        $buscarProducto->execute([$f['codigo']]);
        $actual = $buscarProducto->fetch();

        // ---- Categoría: ¿nueva? (OJO: $f['categoria'], NUNCA $f['departamento'] —
        // ese es el campo viejo de Eleventa, que durante años guardó nombres de
        // proveedor en vez de categorías reales; sigue sin usarse para esto). ----
        $categoriaNueva = false;
        if ($f['categoria'] !== null) {
            $norm = mb_strtolower(trim($f['categoria']), 'UTF-8');
            if (!in_array($norm, $categoriasExistentesNorm, true)) {
                $categoriaNueva = true;
                if (!in_array($f['categoria'], $categoriasNuevas, true)) {
                    $categoriasNuevas[] = $f['categoria'];
                    $categoriasExistentesNorm[] = $norm; // no repetir el aviso si se repite en otra fila
                }
            }
        }

        // ---- Proveedores: ¿cuáles son nuevos? ----
        $proveedoresPropuestosNuevos = [];
        if ($f['proveedores'] !== null) {
            foreach (_prod_separar_proveedores($f['proveedores']) as $nombreProv) {
                if (!_prod_buscar_proveedor($pdo, $nombreProv)
                    && !in_array($nombreProv, $proveedoresNuevos, true)) {
                    $proveedoresNuevos[] = $nombreProv;
                }
                if (!_prod_buscar_proveedor($pdo, $nombreProv)) {
                    $proveedoresPropuestosNuevos[] = $nombreProv;
                }
            }
        }

        $item = [
            'codigo' => $f['codigo'], 'nombre' => $f['nombre'],
            'precio_costo' => $f['precio_costo'], 'precio_venta' => $f['precio_venta'],
            'precio_mayoreo' => $f['precio_mayoreo'], 'tipo_venta' => $f['tipo_venta'],
            'categoria' => $f['categoria'], 'categoria_nueva' => $categoriaNueva ? 1 : 0,
            'proveedores' => $f['proveedores'],
            'proveedores_nuevos' => $proveedoresPropuestosNuevos ? implode(', ', $proveedoresPropuestosNuevos) : null,
            'activo' => $f['activo'],
            'cambia_categoria' => 0, 'cambia_proveedores' => 0, 'cambia_estado' => 0,
            'detalle' => null,
        ];

        if (!$actual) {
            $item['accion'] = 'nuevo';
            $totales['nuevo']++;
            $items[] = $item;
            continue;
        }

        // ---- Producto existente: compara campo por campo. Una celda vacía
        // (precio_costo/precio_venta/tipo_venta/precio_mayoreo = null) NUNCA
        // cuenta como cambio ni pisa el dato que ya tenía el producto — por
        // eso "después" cae al valor actual cuando el Excel no trajo nada,
        // igual criterio que categoría/proveedores/estado más abajo. ----
        $antesCore = [
            'nombre' => $actual['nombre'], 'precio_costo' => $actual['precio_costo'],
            'precio_venta' => $actual['precio_venta'], 'tipo_venta' => $actual['tipo_venta'],
            'precio_mayoreo' => $actual['precio_mayoreo'],
        ];
        $despuesCore = [
            'nombre' => $f['nombre'],
            'precio_costo' => $f['precio_costo'] ?? $actual['precio_costo'],
            'precio_venta' => $f['precio_venta'] ?? $actual['precio_venta'],
            'tipo_venta' => $f['tipo_venta'] ?? $actual['tipo_venta'],
            'precio_mayoreo' => $f['precio_mayoreo'] ?? $actual['precio_mayoreo'],
        ];
        $detalle = cambios_json($antesCore, $despuesCore,
            ['nombre', 'precio_costo', 'precio_venta', 'tipo_venta', 'precio_mayoreo']);

        if ($f['categoria'] !== null
            && mb_strtolower(trim($f['categoria']), 'UTF-8') !== mb_strtolower(trim((string)$actual['departamento']), 'UTF-8')) {
            $item['cambia_categoria'] = 1;
        }
        if ($f['activo'] !== null && (int)$f['activo'] !== (int)$actual['activo']) {
            $item['cambia_estado'] = 1;
        }
        if ($f['proveedores'] !== null) {
            $buscarProveedoresDe->execute([$actual['id']]);
            $actualesProv = array_column($buscarProveedoresDe->fetchAll(), 'nombre');
            $actualesNorm = array_map('_prod_norm_proveedor', $actualesProv);
            sort($actualesNorm);
            $propuestosNorm = array_map('_prod_norm_proveedor', _prod_separar_proveedores($f['proveedores']));
            sort($propuestosNorm);
            if ($actualesNorm !== $propuestosNorm) {
                $item['cambia_proveedores'] = 1;
            }
        }

        $item['detalle'] = $detalle;
        if ($detalle !== null || $item['cambia_categoria'] || $item['cambia_proveedores'] || $item['cambia_estado']) {
            $item['accion'] = 'actualizado';
            $totales['actualizado']++;
        } else {
            $item['accion'] = 'sin_cambios';
            $totales['sin_cambios']++;
        }
        $items[] = $item;
    }

    return [
        'items' => $items,
        'categorias_nuevas' => $categoriasNuevas,
        'proveedores_nuevos' => $proveedoresNuevos,
        'total_nuevos' => $totales['nuevo'],
        'total_actualizados' => $totales['actualizado'],
        'total_sin_cambios' => $totales['sin_cambios'],
    ];
}

/** Crea la importación (cabecera + ítems) a partir de una vista previa ya armada. Devuelve el id. */
function crear_importacion(PDO $pdo, ?int $negocioId, array $parse, array $preview, array $meta): int
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            "INSERT INTO producto_importaciones
               (negocio_id, archivo_nombre, total_filas, total_nuevos, total_actualizados,
                total_sin_cambios, total_omitidos, categorias_nuevas, proveedores_nuevos, creado_por)
             VALUES (?,?,?,?,?,?,?,?,?,?)"
        );
        $st->execute([
            $negocioId,
            mb_substr((string)($meta['archivo'] ?? ''), 0, 255),
            $parse['total'] ?? count($preview['items']),
            $preview['total_nuevos'], $preview['total_actualizados'], $preview['total_sin_cambios'],
            $parse['omitidos'] ?? 0,
            json_encode($preview['categorias_nuevas'], JSON_UNESCAPED_UNICODE),
            json_encode($preview['proveedores_nuevos'], JSON_UNESCAPED_UNICODE),
            $meta['usuario_id'] ?? null,
        ]);
        $id = (int)$pdo->lastInsertId();

        $insertar = $pdo->prepare(
            "INSERT INTO producto_importacion_items
               (importacion_id, codigo, nombre, precio_costo, precio_venta, precio_mayoreo, tipo_venta,
                categoria, categoria_nueva, proveedores, proveedores_nuevos, activo,
                accion, cambia_categoria, cambia_proveedores, cambia_estado, detalle)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        foreach ($preview['items'] as $it) {
            $insertar->execute([
                $id, $it['codigo'], $it['nombre'], $it['precio_costo'], $it['precio_venta'], $it['precio_mayoreo'], $it['tipo_venta'],
                $it['categoria'], $it['categoria_nueva'], $it['proveedores'], $it['proveedores_nuevos'], $it['activo'],
                $it['accion'], $it['cambia_categoria'], $it['cambia_proveedores'], $it['cambia_estado'], $it['detalle'],
            ]);
        }

        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** La cabecera de una importación (o null si no existe). */
function importacion(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        "SELECT i.*, u1.nombre AS creado_por_nombre, u2.nombre AS aplicado_por_nombre, n.nombre AS negocio_nombre
           FROM producto_importaciones i
           LEFT JOIN usuarios u1 ON u1.id = i.creado_por
           LEFT JOIN usuarios u2 ON u2.id = i.aplicado_por
           LEFT JOIN negocios n ON n.id = i.negocio_id
          WHERE i.id = ?"
    );
    $st->execute([$id]);
    $r = $st->fetch();
    return $r ?: null;
}

/** Ítems de una importación, opcionalmente solo los de una acción ('nuevo'|'actualizado'|'sin_cambios'). */
function items_importacion(PDO $pdo, int $id, ?string $accion = null): array
{
    $sql = 'SELECT * FROM producto_importacion_items WHERE importacion_id = ?';
    $params = [$id];
    if ($accion !== null) { $sql .= ' AND accion = ?'; $params[] = $accion; }
    $sql .= ' ORDER BY nombre';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Busca o crea una categoría por nombre (reutiliza la colación de la BD, insensible a
 * mayúsculas/tildes): devuelve el nombre EXACTO ya guardado, para no crear casi-duplicados. */
function _prod_resolver_categoria(PDO $pdo, string $nombre): string
{
    $nombre = trim($nombre);
    $buscar = $pdo->prepare('SELECT nombre FROM categorias_producto WHERE nombre = ?');
    $buscar->execute([$nombre]);
    $existente = $buscar->fetchColumn();
    if ($existente !== false) return $existente;
    try {
        $pdo->prepare('INSERT INTO categorias_producto (nombre) VALUES (?)')->execute([$nombre]);
        return $nombre;
    } catch (Throwable $e) {
        // Carrera o diferencia de mayúsculas que la colación sí considera duplicado.
        $buscar->execute([$nombre]);
        $otra = $buscar->fetchColumn();
        return $otra !== false ? $otra : $nombre;
    }
}

/** Busca o crea un proveedor por nombre (sin duplicar — mismo criterio que
 * App\Models\Compra::crearProveedorSinDuplicar(), repetido acá a propósito).
 * Devuelve ['id'=>, 'nuevo'=>bool]. */
function _prod_resolver_proveedor(PDO $pdo, string $nombre): array
{
    $encontrado = _prod_buscar_proveedor($pdo, $nombre);
    if ($encontrado) return ['id' => (int)$encontrado['id'], 'nuevo' => false];
    $pdo->prepare('INSERT INTO proveedores (negocio_id, nombre) VALUES (NULL, ?)')->execute([trim($nombre)]);
    return ['id' => (int)$pdo->lastInsertId(), 'nuevo' => true];
}

/** Dejar a un producto asociado EXACTAMENTE a los proveedores dados (agrega los que
 * faltan, quita los que sobran) — mismo criterio que
 * App\Models\Compra::reconciliarProveedoresDeProducto(), repetido acá a propósito. */
function _prod_reconciliar_proveedores(PDO $pdo, int $productoId, array $proveedorIds): void
{
    $actuales = array_map('intval', array_column(
        (function () use ($pdo, $productoId) {
            $st = $pdo->prepare('SELECT proveedor_id FROM producto_proveedor WHERE producto_id = ?');
            $st->execute([$productoId]);
            return $st->fetchAll();
        })(),
        'proveedor_id'
    ));
    $nuevos = array_unique(array_map('intval', $proveedorIds));

    foreach (array_diff($nuevos, $actuales) as $proveedorId) {
        $pdo->prepare(
            'INSERT INTO producto_proveedor (producto_id, proveedor_id) VALUES (?,?)
             ON DUPLICATE KEY UPDATE producto_id = producto_id'
        )->execute([$productoId, $proveedorId]);
    }
    foreach (array_diff($actuales, $nuevos) as $proveedorId) {
        $pdo->prepare('DELETE FROM producto_proveedor WHERE producto_id = ? AND proveedor_id = ?')
            ->execute([$productoId, $proveedorId]);
    }
}

/** Agrega proveedores a un producto SIN quitar los que ya tenía — a diferencia
 * de _prod_reconciliar_proveedores() (que reemplaza la lista completa, usado
 * por la importación normal), Unificar catálogos nunca quita una asociación
 * existente (ver aplicar_unificacion). */
function _prod_agregar_proveedores(PDO $pdo, int $productoId, array $proveedorIds): void
{
    foreach (array_unique(array_map('intval', $proveedorIds)) as $proveedorId) {
        $pdo->prepare(
            'INSERT INTO producto_proveedor (producto_id, proveedor_id) VALUES (?,?)
             ON DUPLICATE KEY UPDATE producto_id = producto_id'
        )->execute([$productoId, $proveedorId]);
    }
}

/**
 * Aplica una importación ya revisada: crea/actualiza cada producto, resolviendo
 * (creando si hace falta, sin duplicar) las categorías y proveedores nuevos.
 * Todo en una sola transacción — si algo falla, no queda ningún cambio a medias.
 * Una celda vacía en el Excel (categoria/proveedores/activo = null en el ítem)
 * NUNCA toca ese dato en un producto que ya existía.
 *
 * Devuelve ['nuevos'=>N, 'actualizados'=>N, 'categorias_creadas'=>[...], 'proveedores_creados'=>[...]].
 */
function aplicar_importacion(PDO $pdo, int $id, array $meta): array
{
    $imp = importacion($pdo, $id);
    if (!$imp) throw new RuntimeException('La importación no existe.');
    if ($imp['estado'] !== 'revisando') throw new RuntimeException('Esta importación ya fue aplicada o descartada.');

    $pdo->beginTransaction();
    try {
        $usuarioId = $meta['usuario_id'] ?? null;
        $categoriasCreadas = [];
        $proveedoresCreados = [];
        $nuevos = 0;
        $actualizados = 0;

        $buscar = $pdo->prepare('SELECT id FROM productos WHERE codigo = ?');
        $insertar = $pdo->prepare(
            "INSERT INTO productos (codigo, nombre, precio_costo, precio_venta, precio_mayoreo, tipo_venta,
                                     departamento, activo, creado_por, actualizado_por)
             VALUES (?,?,?,?,?,?,?,?,?,?)"
        );
        // precio_costo/precio_venta/tipo_venta/precio_mayoreo también van con COALESCE:
        // una celda vacía (el Excel no trajo ese dato en esta fila) nunca borra lo
        // que el producto ya tenía — mismo criterio que categoría/proveedores/estado.
        $actualizar = $pdo->prepare(
            "UPDATE productos SET nombre=?,
                precio_costo   = COALESCE(?, precio_costo),
                precio_venta   = COALESCE(?, precio_venta),
                precio_mayoreo = COALESCE(?, precio_mayoreo),
                tipo_venta     = COALESCE(?, tipo_venta),
                departamento   = COALESCE(?, departamento),
                activo         = COALESCE(?, activo),
                actualizado_por=?
              WHERE id=?"
        );

        foreach (items_importacion($pdo, $id) as $it) {
            if ($it['accion'] === 'sin_cambios') continue; // nada que escribir

            // Categoría: resuelve (crea si hace falta) y recuerda cuáles son nuevas.
            $categoriaFinal = null;
            if ($it['categoria'] !== null) {
                $categoriaFinal = _prod_resolver_categoria($pdo, $it['categoria']);
                if ($it['categoria_nueva'] && !in_array($categoriaFinal, $categoriasCreadas, true)) {
                    $categoriasCreadas[] = $categoriaFinal;
                }
            }

            // Proveedores: resuelve cada nombre (crea si hace falta) a un id.
            $proveedorIds = null;
            if ($it['proveedores'] !== null) {
                $proveedorIds = [];
                foreach (_prod_separar_proveedores($it['proveedores']) as $nombreProv) {
                    $r = _prod_resolver_proveedor($pdo, $nombreProv);
                    $proveedorIds[] = $r['id'];
                    if ($r['nuevo'] && !in_array($nombreProv, $proveedoresCreados, true)) {
                        $proveedoresCreados[] = $nombreProv;
                    }
                }
            }

            $buscar->execute([$it['codigo']]);
            $existente = $buscar->fetch();

            if ($existente) {
                $actualizar->execute([
                    $it['nombre'], $it['precio_costo'], $it['precio_venta'], $it['precio_mayoreo'], $it['tipo_venta'],
                    $categoriaFinal, $it['activo'], $usuarioId, $existente['id'],
                ]);
                $productoId = (int)$existente['id'];
                $actualizados++;
            } else {
                $insertar->execute([
                    $it['codigo'], $it['nombre'], $it['precio_costo'], $it['precio_venta'], $it['precio_mayoreo'], $it['tipo_venta'],
                    $categoriaFinal, $it['activo'] ?? 1, $usuarioId, $usuarioId,
                ]);
                $productoId = (int)$pdo->lastInsertId();
                $nuevos++;
            }

            if ($proveedorIds !== null) {
                _prod_reconciliar_proveedores($pdo, $productoId, $proveedorIds);
            }
        }

        $pdo->prepare(
            "UPDATE producto_importaciones
                SET estado = 'aplicada', aplicado_por = ?, aplicado_en = NOW()
              WHERE id = ?"
        )->execute([$usuarioId, $id]);

        $pdo->commit();
        return [
            'nuevos' => $nuevos, 'actualizados' => $actualizados,
            'categorias_creadas' => $categoriasCreadas, 'proveedores_creados' => $proveedoresCreados,
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Descarta una importación sin aplicarla (no toca el catálogo). */
function descartar_importacion(PDO $pdo, int $id): void
{
    $pdo->prepare("UPDATE producto_importaciones SET estado = 'descartada' WHERE id = ? AND estado = 'revisando'")
        ->execute([$id]);
}

/** Últimas N importaciones (cualquier estado), para el historial. */
function historial_importaciones(PDO $pdo, int $limite = 8): array
{
    $st = $pdo->prepare(
        "SELECT i.*, u1.nombre AS creado_por_nombre
           FROM producto_importaciones i
           LEFT JOIN usuarios u1 ON u1.id = i.creado_por
          ORDER BY i.creado_en DESC, i.id DESC LIMIT " . max(1, min(50, $limite))
    );
    $st->execute();
    return $st->fetchAll();
}

/** Vacía el catálogo de un negocio (zona de peligro). Devuelve cuántos borró. */
function vaciar_catalogo(PDO $pdo): int
{
    // El catalogo es UNO SOLO para los dos negocios: esto los deja sin
    // productos a ambos. Por eso la UI exige escribir ELIMINAR.
    return (int)$pdo->exec("DELETE FROM productos");
}

/** Datos de la última carga de un negocio (o null si nunca cargó). */
function ultima_carga(PDO $pdo): ?array
{
    $st = $pdo->prepare(
        "SELECT c.*, u.nombre AS usuario_nombre
         FROM producto_cargas c
         LEFT JOIN usuarios u ON u.id = c.cargado_por
         ORDER BY c.cargado_en DESC, c.id DESC LIMIT 1"
    );
    $st->execute();
    $c = $st->fetch();
    return $c ?: null;
}

/** Cuántos productos tiene cargados un negocio. */
function contar_productos(PDO $pdo): int
{
    return (int)$pdo->query("SELECT COUNT(*) FROM productos")->fetchColumn();
}

/**
 * Estado de actualización del catálogo según la fecha de la última carga.
 * Umbrales: < 7 días = ok (verde); 7–14 = naranja; > 14 = rojo; sin carga = vacío.
 * Devuelve ['nivel','dias','texto'].
 */
function estado_actualizacion(?string $cargadoEn): array
{
    if (!$cargadoEn) {
        return ['nivel' => 'vacio', 'dias' => null, 'texto' => 'No hay una base de datos disponible'];
    }
    $ts = strtotime($cargadoEn);
    $dias = (int)floor((time() - $ts) / 86400);
    if ($dias <= 6) {
        $nivel = 'ok';
        $texto = $dias <= 0 ? 'Actualizada hoy' : "Actualizada hace $dias día" . ($dias === 1 ? '' : 's');
    } elseif ($dias <= 14) {
        $nivel = 'naranja';
        $texto = "Desactualizada: hace $dias días sin actualizar";
    } else {
        $nivel = 'rojo';
        $texto = "Muy desactualizada: hace $dias días sin actualizar";
    }
    return ['nivel' => $nivel, 'dias' => $dias, 'texto' => $texto];
}

/**
 * Busca productos de un negocio por código (prefijo, si la consulta es numérica
 * y larga) o por nombre (LIKE). Devuelve [['codigo','nombre','precio_venta'], ...].
 */
function buscar_productos(PDO $pdo, string $q, int $limite = 20): array
{
    $q = trim($q);
    if ($q === '') return [];
    $limite = max(1, min(50, $limite));

    // Código de barras: solo dígitos y al menos 4 → match por prefijo de código.
    if (ctype_digit($q) && strlen($q) >= 4) {
        $st = $pdo->prepare(
            "SELECT codigo, nombre, precio_venta FROM productos
             WHERE codigo LIKE ?
             ORDER BY (codigo = ?) DESC, codigo LIMIT $limite"
        );
        $st->execute([$q . '%', $q]);
        return $st->fetchAll();
    }

    // Texto: busca en el nombre (los que empiezan con el término primero).
    $st = $pdo->prepare(
        "SELECT codigo, nombre, precio_venta FROM productos
         WHERE nombre LIKE ?
         ORDER BY (nombre LIKE ?) DESC, nombre LIMIT $limite"
    );
    $st->execute(['%' . $q . '%', $q . '%']);
    return $st->fetchAll();
}

/** Departamentos distintos del catálogo de un negocio (para el filtro). */
function departamentos_de_negocio(PDO $pdo): array
{
    $st = $pdo->prepare(
        "SELECT DISTINCT departamento FROM productos
         WHERE departamento IS NOT NULL AND departamento <> ''
         ORDER BY departamento"
    );
    $st->execute();
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Consulta el catálogo de un negocio con TODOS los campos (para la herramienta
 * Consultar Catálogo). Busca por código (si la consulta es numérica) o por
 * nombre, y opcionalmente filtra por departamento. Permite consulta vacía cuando
 * hay un departamento elegido (lista ese departamento). Devuelve filas completas.
 */
function consultar_catalogo(PDO $pdo, string $q, string $departamento = '', int $limite = 30): array
{
    $q = trim($q);
    $departamento = trim($departamento);
    if ($q === '' && $departamento === '') return [];
    $limite = max(1, min(50, $limite));

    $cols = "codigo, nombre, precio_costo, precio_venta, precio_mayoreo, departamento, tipo_venta";
    $where = ["1=1"];
    $args  = [];
    $orden = "nombre";

    if ($q !== '') {
        if (ctype_digit($q) && strlen($q) >= 4) {        // código de barras
            $where[] = "codigo LIKE ?";
            $args[]  = $q . '%';
            $orden   = "(codigo = " . $pdo->quote($q) . ") DESC, codigo";
        } else {                                          // texto en el nombre
            $where[] = "nombre LIKE ?";
            $args[]  = '%' . $q . '%';
            $orden   = "(nombre LIKE " . $pdo->quote($q . '%') . ") DESC, nombre";
        }
    }
    if ($departamento !== '') {
        $where[] = "departamento = ?";
        $args[]  = $departamento;
    }

    $sql = "SELECT $cols FROM productos WHERE " . implode(' AND ', $where)
         . " ORDER BY $orden LIMIT $limite";
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/**
 * Genera un .xlsx con el formato PROPIO del sistema (2026-12-01, reemplaza al
 * formato heredado de Eleventa): Código de barras / Nombre del producto /
 * Precio costo / Precio venta / Categoría / Proveedores / Tipo de venta /
 * Estado, a partir de filas ['codigo','nombre','precio_costo','precio_venta',
 * 'departamento','proveedores','tipo_venta','activo']. Sin P. Mayoreo (no se
 * usa en ninguna pantalla hoy — ver web/CLAUDE.md).
 *
 * Mismo criterio de "sin Composer ni PhpSpreadsheet" que parsear_excel_productos:
 * un .xlsx es un .zip con XML adentro, armado acá a mano con ZipArchive. Esta
 * vez además lleva un xl/styles.xml chico (encabezado en negrita + la columna
 * Código fijada en formato Texto) para que el archivo se vea prolijo y para
 * que el código de barras NUNCA se muestre en notación científica, sin
 * importar cuántos dígitos tenga.
 *
 * Devuelve los bytes del archivo (ZipArchive solo sabe escribir a una ruta real,
 * así que se arma en un temporal y se lee de vuelta).
 */
function generar_excel_productos(array $filas): string
{
    $encabezados = ['Código de barras', 'Nombre del producto', 'Precio costo', 'Precio venta',
                     'Categoría', 'Proveedores', 'Tipo de venta', 'Estado'];
    $columnas = ['codigo', 'nombre', 'precio_costo', 'precio_venta', 'departamento', 'proveedores', 'tipo_venta', 'activo'];
    // Ancho de cada columna, en "caracteres" (unidad que usa Excel). Elegido a
    // mano para que nombres largos y la lista de proveedores no queden cortados.
    $anchos = [18, 42, 13, 13, 18, 32, 14, 11];
    // Estilo de celda por columna (índice en cellXfs de styles.xml, ver más abajo):
    // 0 = normal, 2 = texto forzado (la columna Código, para que nunca se
    // reinterprete como número al abrir o reeditar el archivo).
    $estiloColumna = [2, 0, 0, 0, 0, 0, 0, 0];

    $compartidas = [];
    $idx = function (string $s) use (&$compartidas): int {
        $i = array_search($s, $compartidas, true);
        if ($i !== false) return $i;
        $compartidas[] = $s;
        return count($compartidas) - 1;
    };
    // $soloTexto fuerza a guardar el valor como texto (cadena compartida) aunque
    // parezca un número — así el código de barras nunca se guarda como número,
    // sin importar cuántos dígitos tenga.
    $celdaXml = function (int $col, int $fila, $valor, int $estilo = 0, bool $soloTexto = false) use ($idx): string {
        $ref = chr(65 + $col) . $fila;
        $sAttr = $estilo ? " s=\"$estilo\"" : '';
        if ($valor === null || $valor === '') return "<c r=\"$ref\"$sAttr/>";
        if (!$soloTexto && is_numeric($valor)) return "<c r=\"$ref\"$sAttr><v>$valor</v></c>";
        return "<c r=\"$ref\"$sAttr t=\"s\"><v>" . $idx((string)$valor) . "</v></c>";
    };

    $filasXml = '<row r="1">';
    foreach ($encabezados as $c => $texto) $filasXml .= $celdaXml($c, 1, $texto, 1, true);
    $filasXml .= '</row>';
    foreach ($filas as $i => $f) {
        $filasXml .= '<row r="' . ($i + 2) . '">';
        foreach ($columnas as $c => $campo) {
            $valor = $f[$campo] ?? null;
            if ($campo === 'activo') {
                $valor = ((int)($valor ?? 1) === 1) ? 'Activo' : 'Inactivo';
            }
            // La BD guarda los precios con ".00" (columnas DECIMAL), pero el CLP no
            // tiene centavos y _prod_precio() interpreta ese punto como separador de
            // miles al reimportar (690.00 -> 69000). Se escribe como entero para que
            // el ciclo exportar->reimportar no multiplique el precio por 100.
            if (in_array($campo, ['precio_costo', 'precio_venta'], true) && $valor !== null && $valor !== '') {
                $valor = (int)round((float)$valor);
            }
            $filasXml .= $celdaXml($c, $i + 2, $valor, $estiloColumna[$c], $campo === 'codigo');
        }
        $filasXml .= '</row>';
    }

    $colsXml = '<cols>';
    foreach ($anchos as $i => $ancho) {
        $n = $i + 1;
        $colsXml .= "<col min=\"$n\" max=\"$n\" width=\"$ancho\" customWidth=\"1\"/>";
    }
    $colsXml .= '</cols>';

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" '
        . 'activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . $colsXml
        . "<sheetData>$filasXml</sheetData></worksheet>";

    $sst = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'
        . count($compartidas) . '" uniqueCount="' . count($compartidas) . '">';
    foreach ($compartidas as $s) {
        $sst .= '<si><t xml:space="preserve">' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
    }
    $sst .= '</sst>';

    // Estilos: 0 = normal; 1 = encabezado (negrita, blanco sobre el azul oscuro
    // del tema web, var(--header) #2c3e50 en assets/estilo.css); 2 = formato
    // Texto forzado (numFmtId 164, código "@") para la columna Código — así,
    // si alguien reabre el archivo y escribe un código nuevo a mano, la celda
    // sigue tratándolo como texto en vez de convertirlo sola en número.
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="@"/></numFmts>'
        . '<fonts count="2">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF2C3E50"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '</cellXfs>'
        . '</styleSheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Catalogo" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'catalogo_xlsx_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('No se pudo generar el archivo Excel.');
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->addFromString('xl/sharedStrings.xml', $sst);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->close();

    $bytes = file_get_contents($tmp);
    unlink($tmp);
    return $bytes;
}

/**
 * Catálogo completo (todos los productos, cualquier estado), para exportar a
 * Excel con el formato propio (2026-12-01): agrega "proveedores" (los nombres
 * de todos los proveedores asociados, separados por coma — un producto puede
 * tener varios) y "activo" (Activo/Inactivo); ya NO trae precio_mayoreo (no se
 * usa en ninguna pantalla hoy).
 */
function catalogo_completo(PDO $pdo): array
{
    return $pdo->query(
        "SELECT p.codigo, p.nombre, p.precio_costo, p.precio_venta, p.departamento,
                p.tipo_venta, p.activo,
                (SELECT GROUP_CONCAT(pr.nombre ORDER BY pr.nombre SEPARATOR ', ')
                   FROM producto_proveedor pp
                   JOIN proveedores pr ON pr.id = pp.proveedor_id
                  WHERE pp.producto_id = p.id) AS proveedores
           FROM productos p ORDER BY p.nombre"
    )->fetchAll();
}

/**
 * Unificar catálogos de dos negocios (ej. cuando cada local trae su propio
 * Excel de Eleventa con productos y precios distintos). Compara por código de
 * barras primero; lo que no calza por código se vuelve a comparar por nombre
 * normalizado, para detectar el mismo producto con códigos distintos.
 *
 * Nunca escribe en `productos` directamente: arma una comparación que el
 * usuario revisa y decide (tabla `producto_unificaciones` +
 * `producto_unificacion_items`), y solo al confirmar (aplicar_unificacion)
 * se escribe el catálogo real.
 */

/** Normaliza un nombre de producto para comparar: minúsculas, sin tildes, sin espacios dobles. */
function _prod_norm_nombre(string $s): string
{
    $s = trim(mb_strtolower($s, 'UTF-8'));
    $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u']);
    $s = preg_replace('/[^a-z0-9 ]/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

/** ¿Dos montos son iguales? (null y 0 no son el mismo valor; tolera centavos). */
function _prod_montos_iguales(?float $a, ?float $b): bool
{
    if ($a === null || $b === null) return $a === $b;
    return abs($a - $b) < 0.01;
}

/** El más largo de dos nombres (el más descriptivo), como sugerencia. */
function _prod_nombre_mas_largo(string $a, string $b): string
{
    return mb_strlen(trim($a)) >= mb_strlen(trim($b)) ? trim($a) : trim($b);
}

/** Nombres de los proveedores ya asociados a un producto existente (por código), o []. */
function _prod_proveedores_de_codigo(PDO $pdo, string $codigo): array
{
    $st = $pdo->prepare(
        "SELECT pr.nombre FROM productos p
           JOIN producto_proveedor pp ON pp.producto_id = p.id
           JOIN proveedores pr ON pr.id = pp.proveedor_id
          WHERE p.codigo = ? ORDER BY pr.nombre"
    );
    $st->execute([$codigo]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Une varias listas de nombres de proveedores (de los dos Excel y, si el
 * producto ya existe, los que ya tiene asociados en la BD) sin duplicar —
 * normaliza con _prod_norm_proveedor, igual criterio que el resto del
 * archivo. Devuelve ['final' => "A, B, C", 'nuevos' => [nombres que no
 * existen todavía en la tabla proveedores]].
 */
function _prod_unir_proveedores(PDO $pdo, array $listas): array
{
    $vistos = []; // normalizado => nombre original (el primero que aparece)
    foreach ($listas as $lista) {
        foreach ($lista as $nombre) {
            $norm = _prod_norm_proveedor($nombre);
            if ($norm === '' || isset($vistos[$norm])) continue;
            $vistos[$norm] = trim($nombre);
        }
    }
    $nuevos = [];
    foreach ($vistos as $nombre) {
        if (!_prod_buscar_proveedor($pdo, $nombre)) $nuevos[] = $nombre;
    }
    return ['final' => implode(', ', array_values($vistos)), 'nuevos' => $nuevos];
}

/** Une la celda "Proveedores" de un lado del grupo 'revisar' con los que ese
 * código ya tenga en la BD (si ya existe) — para cuando la unión A+B+BD no
 * se pudo calcular de antemano porque el código final dependía de la
 * decisión del usuario. Devuelve null si no queda ningún proveedor. */
function _prod_unir_con_bd(PDO $pdo, string $codigo, ?string $celda): ?string
{
    $propios = $celda !== null && $celda !== '' ? _prod_separar_proveedores($celda) : [];
    $union = _prod_unir_proveedores($pdo, [$propios, _prod_proveedores_de_codigo($pdo, $codigo)]);
    return $union['final'] !== '' ? $union['final'] : null;
}

/**
 * Compara categoría/proveedores/estado de un ítem con ambos lados presentes
 * (grupos 'igual'/'conflicto_precio'/'conflicto_nombre') contra un producto
 * que puede ya existir en la BD bajo ese código. Estas tres cosas se
 * resuelven aparte de precio/nombre (ver comparar_catalogos):
 *   - categoría: si A y B traen una distinta (ninguna vacía) es un conflicto
 *     con su propia tarjeta de decisión; si solo una trae dato, se usa esa.
 *   - proveedores: unión de A + B + los que el producto ya tenga en la BD,
 *     nunca se decide ni se reemplaza.
 *   - activo: gana "Activo" si cualquiera de los dos lo trae activo; si
 *     ambos vienen vacíos, se deja sin decidir (se conserva lo que ya tenga
 *     el producto, vía COALESCE al aplicar).
 */
function _prod_comparar_extras(PDO $pdo, ?string $codigo, ?string $categoriaA, ?string $categoriaB,
    array $proveedoresA, array $proveedoresB, ?int $activoA, ?int $activoB): array
{
    $extras = [
        'categoria_conflicto' => false, 'categoria_final' => null, 'categoria_nueva' => false,
        'proveedores_final' => '', 'proveedores_nuevos' => [],
        'activo_final' => null,
    ];

    $catA = $categoriaA !== null ? trim($categoriaA) : null;
    $catB = $categoriaB !== null ? trim($categoriaB) : null;
    if ($catA === '') $catA = null;
    if ($catB === '') $catB = null;
    if ($catA !== null && $catB !== null && _prod_norm_nombre($catA) !== _prod_norm_nombre($catB)) {
        $extras['categoria_conflicto'] = true;
    } else {
        $extras['categoria_final'] = $catA ?? $catB;
    }
    if ($extras['categoria_final'] !== null) {
        $existe = $pdo->prepare('SELECT 1 FROM categorias_producto WHERE nombre = ?');
        $existe->execute([$extras['categoria_final']]);
        $extras['categoria_nueva'] = !$existe->fetchColumn();
    }

    $listas = [$proveedoresA, $proveedoresB];
    if ($codigo !== null) $listas[] = _prod_proveedores_de_codigo($pdo, $codigo);
    $union = _prod_unir_proveedores($pdo, $listas);
    $extras['proveedores_final']  = $union['final'];
    $extras['proveedores_nuevos'] = $union['nuevos'];

    if ($activoA === 1 || $activoB === 1) {
        $extras['activo_final'] = 1;
    } elseif ($activoA === null && $activoB === null) {
        $extras['activo_final'] = null;
    } else {
        $extras['activo_final'] = 0;
    }

    return $extras;
}

/**
 * Compara los productos de dos Excel ya parseados (ver parsear_excel_productos).
 * Devuelve ['igual'=>[...], 'conflicto_precio'=>[...], 'conflicto_nombre'=>[...],
 * 'solo_a'=>[...], 'solo_b'=>[...], 'revisar'=>[...]]; cada elemento trae los
 * campos "_a"/"_b" tal como venían, y en 'igual'/'solo_a'/'solo_b' además los
 * "_final" ya resueltos (no hay nada que decidir). Los demás grupos quedan con
 * "_final" en null: el usuario los resuelve en la pantalla de revisión.
 *
 * Categoría/proveedores/estado (2026-12-02, Etapa 3) se resuelven aparte,
 * nunca determinan a qué grupo cae un ítem — esa agrupación sigue siendo
 * solo por nombre/precio, intacta. Un ítem puede terminar con el precio ya
 * resuelto y la categoría todavía pendiente, o viceversa.
 *
 * Un producto con el mismo código pero precio de venta distinto va a
 * 'conflicto_precio' aunque el nombre TAMBIÉN difiera — el precio es el dato
 * más sensible y se prioriza sobre el nombre (se resuelve primero, en su
 * propia tabla). Solo si el precio es igual y únicamente cambia el nombre cae
 * en 'conflicto_nombre' (menor riesgo).
 */
function comparar_catalogos(PDO $pdo, array $filasA, array $filasB): array
{
    $porCodigoA = [];
    foreach ($filasA as $f) $porCodigoA[$f['codigo']] = $f;
    $porCodigoB = [];
    foreach ($filasB as $f) $porCodigoB[$f['codigo']] = $f;

    $resultado = ['igual' => [], 'conflicto_precio' => [], 'conflicto_nombre' => [],
        'solo_a' => [], 'solo_b' => [], 'revisar' => []];

    $campos = ['nombre', 'precio_costo', 'precio_venta', 'precio_mayoreo', 'departamento', 'tipo_venta'];
    $armarItem = function (?array $a, ?array $b) use ($campos): array {
        $item = [];
        foreach ($campos as $c) {
            $item[$c . '_a'] = $a[$c] ?? null;
            $item[$c . '_b'] = $b[$c] ?? null;
        }
        $item['codigo_a'] = $a['codigo'] ?? null;
        $item['codigo_b'] = $b['codigo'] ?? null;
        $item['categoria_a']   = $a['categoria'] ?? null;
        $item['categoria_b']   = $b['categoria'] ?? null;
        $item['proveedores_a'] = $a['proveedores'] ?? null;
        $item['proveedores_b'] = $b['proveedores'] ?? null;
        $item['activo_a']      = $a['activo'] ?? null;
        $item['activo_b']      = $b['activo'] ?? null;
        // Categoría/proveedores/estado: valores por defecto, se completan
        // abajo con _prod_comparar_extras (grupos con los dos lados) o se
        // dejan así (grupo 'revisar': se resuelven al aplicar, no acá).
        $item['categoria_conflicto'] = false;
        $item['categoria_resuelta']  = true;
        $item['categoria_decision']  = null;
        $item['categoria_final']    = null;
        $item['categoria_nueva']    = false;
        $item['proveedores_final']  = '';
        $item['proveedores_nuevos'] = [];
        $item['activo_final']       = null;
        return $item;
    };
    $separar = fn(?string $celda): array => $celda !== null && $celda !== '' ? _prod_separar_proveedores($celda) : [];

    // 1) Códigos presentes en los dos Excel: ¿son el mismo dato o hay conflicto?
    $soloA = $porCodigoA;
    $soloB = $porCodigoB;
    foreach ($porCodigoA as $codigo => $a) {
        if (!isset($porCodigoB[$codigo])) continue;
        $b = $porCodigoB[$codigo];
        unset($soloA[$codigo], $soloB[$codigo]);

        $item = $armarItem($a, $b);
        $extras = _prod_comparar_extras($pdo, $codigo, $a['categoria'] ?? null, $b['categoria'] ?? null,
            $separar($a['proveedores'] ?? null), $separar($b['proveedores'] ?? null),
            $a['activo'] ?? null, $b['activo'] ?? null);
        $item['categoria_conflicto'] = $extras['categoria_conflicto'];
        $item['categoria_resuelta']  = !$extras['categoria_conflicto'];
        $item['categoria_final']    = $extras['categoria_final'];
        $item['categoria_nueva']    = $extras['categoria_nueva'];
        $item['proveedores_final']  = $extras['proveedores_final'];
        $item['proveedores_nuevos'] = $extras['proveedores_nuevos'];
        $item['activo_final']       = $extras['activo_final'];

        $mismoNombre = _prod_norm_nombre($a['nombre']) === _prod_norm_nombre($b['nombre']);
        $mismoPrecio = _prod_montos_iguales($a['precio_venta'], $b['precio_venta']);

        if ($mismoNombre && $mismoPrecio) {
            $item['codigo_final']         = $codigo;
            $item['nombre_final']         = $a['nombre'];
            $item['precio_costo_final']   = $a['precio_costo'];
            $item['precio_venta_final']   = $a['precio_venta'];
            $item['precio_mayoreo_final'] = $a['precio_mayoreo'];
            $item['departamento_final']   = $a['departamento'];
            $item['tipo_venta_final']     = $a['tipo_venta'];
            $resultado['igual'][] = $item;
        } elseif (!$mismoPrecio) {
            $item['nombre_sugerido'] = _prod_nombre_mas_largo($a['nombre'], $b['nombre']);
            $resultado['conflicto_precio'][] = $item;
        } else {
            $item['nombre_sugerido'] = _prod_nombre_mas_largo($a['nombre'], $b['nombre']);
            $resultado['conflicto_nombre'][] = $item;
        }
    }

    // 2) Entre lo que quedó solo en un lado, busca el mismo nombre en el otro
    //    (mismo producto, código distinto o mal tipeado) antes de darlo por
    //    exclusivo de ese negocio.
    $nombreANorm = [];
    foreach ($soloA as $codigo => $a) $nombreANorm[_prod_norm_nombre($a['nombre'])][] = $codigo;
    foreach ($soloB as $codigo => $b) {
        $norm = _prod_norm_nombre($b['nombre']);
        if (empty($nombreANorm[$norm])) continue;
        $codigoA = array_shift($nombreANorm[$norm]);
        $a = $soloA[$codigoA];
        unset($soloA[$codigoA], $soloB[$codigo]);

        // Códigos distintos: cuál producto sobrevive (y por lo tanto cuál
        // categoría/proveedores/estado le corresponde) depende de la decisión
        // "Mismo, usar A/B" o "Son distintos" — se resuelve al aplicar, no acá.
        $item = $armarItem($a, $b);
        $item['nombre_sugerido'] = _prod_nombre_mas_largo($a['nombre'], $b['nombre']);
        $resultado['revisar'][] = $item;
    }

    // 3) Lo que sigue sin pareja es exclusivo de un negocio.
    foreach ($soloA as $codigo => $a) {
        $item = $armarItem($a, null);
        $extras = _prod_comparar_extras($pdo, $codigo, $a['categoria'] ?? null, null,
            $separar($a['proveedores'] ?? null), [], $a['activo'] ?? null, null);
        $item['categoria_final']    = $extras['categoria_final'];
        $item['categoria_nueva']    = $extras['categoria_nueva'];
        $item['proveedores_final']  = $extras['proveedores_final'];
        $item['proveedores_nuevos'] = $extras['proveedores_nuevos'];
        $item['activo_final']       = $extras['activo_final'];
        $item['codigo_final']         = $codigo;
        $item['nombre_final']         = $a['nombre'];
        $item['precio_costo_final']   = $a['precio_costo'];
        $item['precio_venta_final']   = $a['precio_venta'];
        $item['precio_mayoreo_final'] = $a['precio_mayoreo'];
        $item['departamento_final']   = $a['departamento'];
        $item['tipo_venta_final']     = $a['tipo_venta'];
        $resultado['solo_a'][] = $item;
    }
    foreach ($soloB as $codigo => $b) {
        $item = $armarItem(null, $b);
        $extras = _prod_comparar_extras($pdo, $codigo, null, $b['categoria'] ?? null,
            [], $separar($b['proveedores'] ?? null), null, $b['activo'] ?? null);
        $item['categoria_final']    = $extras['categoria_final'];
        $item['categoria_nueva']    = $extras['categoria_nueva'];
        $item['proveedores_final']  = $extras['proveedores_final'];
        $item['proveedores_nuevos'] = $extras['proveedores_nuevos'];
        $item['activo_final']       = $extras['activo_final'];
        $item['codigo_final']         = $codigo;
        $item['nombre_final']         = $b['nombre'];
        $item['precio_costo_final']   = $b['precio_costo'];
        $item['precio_venta_final']   = $b['precio_venta'];
        $item['precio_mayoreo_final'] = $b['precio_mayoreo'];
        $item['departamento_final']   = $b['departamento'];
        $item['tipo_venta_final']     = $b['tipo_venta'];
        $resultado['solo_b'][] = $item;
    }

    return $resultado;
}

/** Crea una unificación (cabecera + ítems) a partir de una comparación ya armada. Devuelve el id. */
function crear_unificacion(PDO $pdo, int $negocioAId, int $negocioBId, array $comparacion, array $meta): int
{
    $pdo->beginTransaction();
    try {
        // Categoría/proveedores/estado (Etapa 3): cuántos conflictos de
        // categoría hay en total, y qué categorías/proveedores son nuevos —
        // informativo, mismo patrón que producto_importaciones.
        $totalConflictoCategoria = 0;
        $categoriasNuevas = [];
        $proveedoresNuevos = [];
        foreach ($comparacion as $grupo) {
            foreach ($grupo as $item) {
                if (!empty($item['categoria_conflicto'])) $totalConflictoCategoria++;
                if (!empty($item['categoria_nueva']) && $item['categoria_final']) {
                    $categoriasNuevas[$item['categoria_final']] = true;
                }
                foreach ($item['proveedores_nuevos'] ?? [] as $nombre) $proveedoresNuevos[$nombre] = true;
            }
        }

        $st = $pdo->prepare(
            "INSERT INTO producto_unificaciones
               (negocio_a_id, negocio_b_id, archivo_a_nombre, archivo_b_nombre,
                total_igual, total_conflicto_precio, total_conflicto_nombre, total_conflicto_categoria,
                total_solo_a, total_solo_b, total_revisar, categorias_nuevas, proveedores_nuevos, creado_por)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        $st->execute([
            $negocioAId, $negocioBId,
            mb_substr((string)($meta['archivo_a'] ?? ''), 0, 255),
            mb_substr((string)($meta['archivo_b'] ?? ''), 0, 255),
            count($comparacion['igual']), count($comparacion['conflicto_precio']),
            count($comparacion['conflicto_nombre']), $totalConflictoCategoria,
            count($comparacion['solo_a']), count($comparacion['solo_b']), count($comparacion['revisar']),
            $categoriasNuevas ? json_encode(array_keys($categoriasNuevas), JSON_UNESCAPED_UNICODE) : null,
            $proveedoresNuevos ? json_encode(array_keys($proveedoresNuevos), JSON_UNESCAPED_UNICODE) : null,
            $meta['usuario_id'] ?? null,
        ]);
        $id = (int)$pdo->lastInsertId();

        $campos = ['codigo_a','codigo_b','nombre_a','nombre_b',
            'precio_costo_a','precio_costo_b','precio_venta_a','precio_venta_b',
            'precio_mayoreo_a','precio_mayoreo_b','departamento_a','departamento_b',
            'tipo_venta_a','tipo_venta_b','categoria_a','categoria_b',
            'proveedores_a','proveedores_b','activo_a','activo_b'];
        $camposFinal = ['codigo_final','nombre_final','precio_costo_final',
            'precio_venta_final','precio_mayoreo_final','departamento_final','tipo_venta_final'];

        $ins = $pdo->prepare(
            "INSERT INTO producto_unificacion_items
               (unificacion_id, grupo, " . implode(',', $campos) . ", nombre_sugerido,
                " . implode(',', $camposFinal) . ", resuelto,
                categoria_final, categoria_nueva, categoria_conflicto, categoria_resuelta,
                proveedores_final, proveedores_nuevos, activo_final)
             VALUES (?,?," . implode(',', array_fill(0, count($campos), '?')) . ",?,"
                            . implode(',', array_fill(0, count($camposFinal), '?')) . ",?,?,?,?,?,?,?,?)"
        );

        foreach (['igual', 'conflicto_precio', 'conflicto_nombre', 'solo_a', 'solo_b', 'revisar'] as $grupo) {
            $resuelto = in_array($grupo, ['igual', 'solo_a', 'solo_b'], true) ? 1 : 0;
            foreach ($comparacion[$grupo] as $item) {
                $valores = [$id, $grupo];
                foreach ($campos as $c) $valores[] = $item[$c] ?? null;
                $valores[] = $item['nombre_sugerido'] ?? null;
                foreach ($camposFinal as $c) $valores[] = $resuelto ? ($item[$c] ?? null) : null;
                $valores[] = $resuelto;
                $valores[] = $item['categoria_final'] ?? null;
                $valores[] = !empty($item['categoria_nueva']) ? 1 : 0;
                $valores[] = !empty($item['categoria_conflicto']) ? 1 : 0;
                $valores[] = !empty($item['categoria_resuelta']) ? 1 : 0;
                $valores[] = $item['proveedores_final'] !== '' ? $item['proveedores_final'] : null;
                $valores[] = !empty($item['proveedores_nuevos']) ? implode(', ', $item['proveedores_nuevos']) : null;
                $valores[] = $item['activo_final'] ?? null;
                $ins->execute($valores);
            }
        }

        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** La cabecera de una unificación (con nombres de negocios/usuario), o null si no existe. */
function obtener_unificacion(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare(
        "SELECT u.*, na.nombre AS negocio_a_nombre, nb.nombre AS negocio_b_nombre,
                uc.nombre AS creado_por_nombre, ua.nombre AS aplicado_por_nombre
           FROM producto_unificaciones u
           JOIN negocios na ON na.id = u.negocio_a_id
           JOIN negocios nb ON nb.id = u.negocio_b_id
      LEFT JOIN usuarios uc ON uc.id = u.creado_por
      LEFT JOIN usuarios ua ON ua.id = u.aplicado_por
          WHERE u.id = ?"
    );
    $st->execute([$id]);
    $u = $st->fetch();
    return $u ?: null;
}

/** Ítems de una unificación, opcionalmente filtrados por grupo. */
function items_unificacion(PDO $pdo, int $id, ?string $grupo = null): array
{
    $sql = "SELECT * FROM producto_unificacion_items WHERE unificacion_id = ?";
    $args = [$id];
    if ($grupo !== null) { $sql .= " AND grupo = ?"; $args[] = $grupo; }
    $sql .= " ORDER BY id";
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/**
 * Ítems con un conflicto de categoría pendiente de decidir (sin importar en
 * qué grupo de precio/nombre hayan caído — es un eje independiente).
 */
function conflictos_categoria_unificacion(PDO $pdo, int $id): array
{
    $st = $pdo->prepare(
        "SELECT * FROM producto_unificacion_items
          WHERE unificacion_id = ? AND categoria_conflicto = 1
          ORDER BY id"
    );
    $st->execute([$id]);
    return $st->fetchAll();
}

/**
 * Cuántos ítems todavía no tienen una decisión: la de precio/nombre/revisar
 * (resuelto=0) y, aparte, la de categoría (categoria_conflicto=1 sin decidir)
 * — son independientes, un ítem puede estar pendiente en una sola de las dos.
 */
function contar_pendientes_unificacion(PDO $pdo, int $id): int
{
    $st = $pdo->prepare(
        "SELECT COUNT(*) FROM producto_unificacion_items
          WHERE unificacion_id = ? AND (resuelto = 0 OR (categoria_conflicto = 1 AND categoria_resuelta = 0))"
    );
    $st->execute([$id]);
    return (int)$st->fetchColumn();
}

/**
 * Guarda la decisión del usuario sobre un ítem en conflicto o a revisar.
 * $decision: 'a' (usar los datos del negocio A), 'b' (usar los del B),
 * 'personalizado' (nombre y/o precio propios, solo para 'conflicto_precio'/
 * 'conflicto_nombre'), o 'distinto' (son productos distintos, solo para
 * 'revisar': cada código entra por separado, como si nunca se hubieran
 * emparejado).
 */
function resolver_item_unificacion(PDO $pdo, int $itemId, string $decision, array $personalizado = []): void
{
    $item = $pdo->prepare("SELECT * FROM producto_unificacion_items WHERE id = ?");
    $item->execute([$itemId]);
    $it = $item->fetch();
    if (!$it) throw new RuntimeException('El producto a resolver ya no existe.');

    if ($decision === 'distinto') {
        if ($it['grupo'] !== 'revisar') {
            throw new RuntimeException('Esa opción solo aplica a los productos marcados "a revisar".');
        }
        $pdo->prepare("UPDATE producto_unificacion_items SET decision = 'distinto', resuelto = 1 WHERE id = ?")
            ->execute([$itemId]);
        return;
    }

    if ($decision === 'a' || $decision === 'b') {
        $suf = $decision;
        $codigo = $it["codigo_$suf"] ?? null;
        if ($codigo === null) {
            throw new RuntimeException('Ese negocio no tiene este producto; elige la otra opción.');
        }
        $pdo->prepare(
            "UPDATE producto_unificacion_items SET decision = ?, resuelto = 1,
                codigo_final = ?, nombre_final = ?, precio_costo_final = ?,
                precio_venta_final = ?, precio_mayoreo_final = ?,
                departamento_final = ?, tipo_venta_final = ?
              WHERE id = ?"
        )->execute([
            $decision, $codigo, $it["nombre_$suf"], $it["precio_costo_$suf"],
            $it["precio_venta_$suf"], $it["precio_mayoreo_$suf"],
            $it["departamento_$suf"], $it["tipo_venta_$suf"], $itemId,
        ]);
        return;
    }

    if ($decision === 'personalizado') {
        if (!in_array($it['grupo'], ['conflicto_precio', 'conflicto_nombre'], true)) {
            throw new RuntimeException('Personalizar solo está disponible para los conflictos de precio o de nombre.');
        }
        $nombre = trim((string)($personalizado['nombre'] ?? ''));
        // En un conflicto de nombre el precio ya es el mismo en los dos negocios
        // (es justamente por qué cayó ahí): si no se escribió uno nuevo, se deja
        // ese precio tal cual y solo se decide el nombre.
        $precioVenta = $personalizado['precio_venta'] ?? null;
        if ($precioVenta === null && $it['grupo'] === 'conflicto_nombre') {
            $precioVenta = $it['precio_venta_a'];
        }
        if ($nombre === '' || $precioVenta === null || $precioVenta < 0) {
            throw new RuntimeException('Ingresa un nombre y un precio de venta válidos.');
        }
        // El resto de los datos (costo, mayoreo, departamento, tipo de venta) se
        // completan con los del negocio A, que siempre existen en un conflicto.
        $pdo->prepare(
            "UPDATE producto_unificacion_items SET decision = 'personalizado', resuelto = 1,
                codigo_final = codigo_a, nombre_final = ?, precio_venta_final = ?,
                precio_costo_final = precio_costo_a, precio_mayoreo_final = precio_mayoreo_a,
                departamento_final = departamento_a, tipo_venta_final = tipo_venta_a
              WHERE id = ?"
        )->execute([$nombre, $precioVenta, $itemId]);
        return;
    }

    throw new RuntimeException('Decisión no reconocida.');
}

/**
 * Guarda la decisión de un conflicto de CATEGORÍA — independiente de
 * resolver_item_unificacion(): un ítem puede tener el precio/nombre ya
 * resuelto y la categoría todavía pendiente, o viceversa. $decision: 'a'
 * (usar la categoría de A) o 'b' (usar la de B). Solo aplica a ítems con
 * categoria_conflicto=1.
 */
function resolver_categoria_unificacion(PDO $pdo, int $itemId, string $decision): void
{
    if (!in_array($decision, ['a', 'b'], true)) {
        throw new RuntimeException('Decisión de categoría no reconocida.');
    }
    $item = $pdo->prepare("SELECT * FROM producto_unificacion_items WHERE id = ?");
    $item->execute([$itemId]);
    $it = $item->fetch();
    if (!$it) throw new RuntimeException('El producto a resolver ya no existe.');
    if (!$it['categoria_conflicto']) {
        throw new RuntimeException('Este producto no tiene un conflicto de categoría pendiente.');
    }

    $categoriaFinal = $it["categoria_$decision"];
    $existe = $pdo->prepare('SELECT 1 FROM categorias_producto WHERE nombre = ?');
    $existe->execute([$categoriaFinal]);
    $nueva = $existe->fetchColumn() ? 0 : 1;

    $pdo->prepare(
        "UPDATE producto_unificacion_items
            SET categoria_decision = ?, categoria_final = ?, categoria_nueva = ?, categoria_resuelta = 1
          WHERE id = ?"
    )->execute([$decision, $categoriaFinal, $nueva, $itemId]);
}

/** Descarta una unificación en curso: no toca el catálogo real. */
function descartar_unificacion(PDO $pdo, int $id): void
{
    $pdo->prepare("UPDATE producto_unificaciones SET estado = 'descartada' WHERE id = ? AND estado = 'revisando'")
        ->execute([$id]);
}

/**
 * Aplica una unificación ya resuelta: escribe el catálogo real (upsert por
 * código, igual que reemplazar_catalogo — nunca borra) en una sola
 * transacción. Lanza RuntimeException si queda algo sin decidir (incluye los
 * conflictos de categoría, independientes de precio/nombre/revisar).
 * Devuelve ['nuevos'=>N, 'actualizados'=>M, 'categorias_creadas'=>[...], 'proveedores_creados'=>[...]].
 */
function aplicar_unificacion(PDO $pdo, int $id, array $meta): array
{
    $unif = obtener_unificacion($pdo, $id);
    if (!$unif) throw new RuntimeException('La unificación no existe.');
    if ($unif['estado'] !== 'revisando') throw new RuntimeException('Esta unificación ya fue aplicada o descartada.');
    if (contar_pendientes_unificacion($pdo, $id) > 0) {
        throw new RuntimeException('Todavía hay productos sin resolver. Decide cada conflicto antes de aplicar.');
    }

    $pdo->beginTransaction();
    try {
        $nuevos = 0;
        $actualizados = 0;
        $categoriasCreadas = [];
        $proveedoresCreados = [];
        $usuarioId = $meta['usuario_id'] ?? null;

        $existe = $pdo->prepare("SELECT id FROM productos WHERE codigo = ?");
        $insertar = $pdo->prepare(
            "INSERT INTO productos
               (codigo, nombre, precio_costo, precio_venta, precio_mayoreo,
                tipo_venta, departamento, activo, creado_por, actualizado_por)
             VALUES (?,?,?,?,?,?,?,?,?,?)"
        );
        // precio_costo/venta/mayoreo/tipo_venta/categoria/estado van con COALESCE:
        // una celda vacía (el Excel no trajo ese dato en este ítem) nunca borra lo
        // que el producto ya tenía — mismo criterio que aplicar_importacion().
        $actualizar = $pdo->prepare(
            "UPDATE productos SET nombre=?,
                precio_costo   = COALESCE(?, precio_costo),
                precio_venta   = COALESCE(?, precio_venta),
                precio_mayoreo = COALESCE(?, precio_mayoreo),
                tipo_venta     = COALESCE(?, tipo_venta),
                departamento   = COALESCE(?, departamento),
                activo         = COALESCE(?, activo),
                actualizado_por=?
              WHERE codigo=?"
        );

        $guardarFila = function (string $codigo, string $nombre, ?float $costo, ?float $venta,
                                  ?float $mayoreo, ?string $tipo, ?string $categoria,
                                  ?string $proveedoresCsv, ?int $activo)
            use ($pdo, $existe, $insertar, $actualizar, $usuarioId, &$nuevos, &$actualizados,
                 &$categoriasCreadas, &$proveedoresCreados): void {

            // Categoría: resuelve (crea si hace falta) y recuerda cuáles son nuevas.
            $categoriaFinal = null;
            if ($categoria !== null && trim($categoria) !== '') {
                $yaExiste = $pdo->prepare('SELECT 1 FROM categorias_producto WHERE nombre = ?');
                $yaExiste->execute([trim($categoria)]);
                $existiaAntes = (bool)$yaExiste->fetchColumn();
                $categoriaFinal = _prod_resolver_categoria($pdo, $categoria);
                if (!$existiaAntes && !in_array($categoriaFinal, $categoriasCreadas, true)) {
                    $categoriasCreadas[] = $categoriaFinal;
                }
            }

            // Proveedores: resuelve cada nombre (crea si hace falta) a un id. Nunca
            // quita una asociación existente (ver _prod_agregar_proveedores).
            $proveedorIds = null;
            if ($proveedoresCsv !== null && trim($proveedoresCsv) !== '') {
                $proveedorIds = [];
                foreach (_prod_separar_proveedores($proveedoresCsv) as $nombreProv) {
                    $r = _prod_resolver_proveedor($pdo, $nombreProv);
                    $proveedorIds[] = $r['id'];
                    if ($r['nuevo'] && !in_array($nombreProv, $proveedoresCreados, true)) {
                        $proveedoresCreados[] = $nombreProv;
                    }
                }
            }

            $existe->execute([$codigo]);
            $fila = $existe->fetch();
            if ($fila) {
                $actualizar->execute([$nombre, $costo, $venta, $mayoreo, $tipo, $categoriaFinal, $activo, $usuarioId, $codigo]);
                $productoId = (int)$fila['id'];
                $actualizados++;
            } else {
                $insertar->execute([$codigo, $nombre, $costo, $venta, $mayoreo, $tipo, $categoriaFinal, $activo ?? 1, $usuarioId, $usuarioId]);
                $productoId = (int)$pdo->lastInsertId();
                $nuevos++;
            }

            if ($proveedorIds !== null) {
                _prod_agregar_proveedores($pdo, $productoId, $proveedorIds);
            }
        };

        foreach (items_unificacion($pdo, $id) as $it) {
            if ($it['grupo'] === 'revisar') {
                if ($it['decision'] === 'distinto') {
                    // Resultaron ser dos productos distintos: cada código entra por su cuenta,
                    // cada uno con sus propios datos (sin mezclar proveedores entre ambos).
                    $guardarFila($it['codigo_a'], $it['nombre_a'], $it['precio_costo_a'], $it['precio_venta_a'],
                        $it['precio_mayoreo_a'], $it['tipo_venta_a'], $it['categoria_a'],
                        _prod_unir_con_bd($pdo, $it['codigo_a'], $it['proveedores_a']), $it['activo_a']);
                    $guardarFila($it['codigo_b'], $it['nombre_b'], $it['precio_costo_b'], $it['precio_venta_b'],
                        $it['precio_mayoreo_b'], $it['tipo_venta_b'], $it['categoria_b'],
                        _prod_unir_con_bd($pdo, $it['codigo_b'], $it['proveedores_b']), $it['activo_b']);
                    continue;
                }
                // Mismo producto, código distinto en cada Excel: decision 'a'/'b' ya
                // fijó codigo_final/nombre_final/etc.; categoría/proveedores/estado
                // no se pre-calcularon (dependían de cuál código sobrevivía), se
                // resuelven acá con los datos del lado elegido.
                $suf = $it['decision'];
                $guardarFila($it['codigo_final'], $it['nombre_final'], $it['precio_costo_final'], $it['precio_venta_final'],
                    $it['precio_mayoreo_final'], $it['tipo_venta_final'], $it["categoria_$suf"],
                    _prod_unir_con_bd($pdo, $it['codigo_final'], $it["proveedores_$suf"]), $it["activo_$suf"]);
                continue;
            }
            $guardarFila($it['codigo_final'], $it['nombre_final'], $it['precio_costo_final'], $it['precio_venta_final'],
                $it['precio_mayoreo_final'], $it['tipo_venta_final'], $it['categoria_final'],
                $it['proveedores_final'], $it['activo_final']);
        }

        // Las categorías/proveedores nuevos de la cabecera se recalculan acá con
        // el resultado REAL de aplicar (no el estimado al crear la vista previa):
        // una categoría/proveedor que nació al resolver un conflicto no se sabía
        // todavía cuando se armó la comparación, recién se decide acá.
        $pdo->prepare(
            "UPDATE producto_unificaciones
                SET estado = 'aplicada', aplicado_por = ?, aplicado_en = NOW(),
                    total_nuevos = ?, total_actualizados = ?,
                    categorias_nuevas = ?, proveedores_nuevos = ?
              WHERE id = ?"
        )->execute([
            $usuarioId, $nuevos, $actualizados,
            $categoriasCreadas ? json_encode($categoriasCreadas, JSON_UNESCAPED_UNICODE) : null,
            $proveedoresCreados ? json_encode($proveedoresCreados, JSON_UNESCAPED_UNICODE) : null,
            $id,
        ]);

        $pdo->commit();
        return [
            'nuevos' => $nuevos, 'actualizados' => $actualizados,
            'categorias_creadas' => $categoriasCreadas, 'proveedores_creados' => $proveedoresCreados,
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Últimas N unificaciones (cualquier estado), para el historial. */
function historial_unificaciones(PDO $pdo, int $limite = 8): array
{
    $st = $pdo->prepare(
        "SELECT u.*, na.nombre AS negocio_a_nombre, nb.nombre AS negocio_b_nombre,
                uc.nombre AS creado_por_nombre
           FROM producto_unificaciones u
           JOIN negocios na ON na.id = u.negocio_a_id
           JOIN negocios nb ON nb.id = u.negocio_b_id
      LEFT JOIN usuarios uc ON uc.id = u.creado_por
       ORDER BY u.creado_en DESC, u.id DESC LIMIT $limite"
    );
    $st->execute();
    return $st->fetchAll();
}
