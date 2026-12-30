<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\Compra;
use App\Models\Producto;

/**
 * Productos: desde 2026-11-18 es un módulo propio del menú (antes vivía
 * escondido dentro de Herramientas). `listado()` es la puerta de entrada
 * (tabla con búsqueda/filtros/orden/paginación + ventas + auditoría);
 * `herramienta_productos.php` (carga de Excel) y las demás siguen existiendo
 * tal cual, solo que ahora se llega a ellas DESDE el listado.
 *   productos.php                        -> listado()    (tabla principal: puerta de entrada del módulo;
 *                                           ?ajax=1&pagina=N para el scroll infinito)
 *   producto_buscar_codigo.php           -> buscarCodigoJson() ("Modificar producto" del menú Opciones)
 *   herramienta_productos.php            -> panel()      (cargar Excel, vaciar catálogo)
 *   producto_form.php[?id=N]             -> formulario() (crear/editar/eliminar un producto)
 *   historial_productos.php              -> historial()  (solo admin)
 *   herramienta_unificar_productos.php   -> unificar()    (fusionar los Excel de dos
 *                                           negocios antes de que se pisen entre sí; solo admin)
 *   producto_exportar.php                -> exportar()    (descarga el catálogo completo
 *                                           en un .xlsx, formato Eleventa, para subirlo
 *                                           tal cual en otro ambiente)
 *   categorias_productos.php             -> categorias()  (CRUD de categorías de producto;
 *                                           admin y vendedor ven/crean/renombran, solo
 *                                           admin activa/desactiva/elimina)
 *
 * El código viejo no tenía CSRF en "cargar Excel" / "vaciar catálogo" /
 * guardar o eliminar un producto: se agrega acá, igual que en el resto de
 * los módulos migrados.
 */
final class ProductosController extends BaseController
{
    private const CAMPOS_AUDITADOS = ['codigo', 'nombre', 'precio_costo', 'precio_venta',
        'precio_mayoreo', 'departamento', 'tipo_venta', 'activo', 'afecto_iva'];

    // Límites del formulario Nuevo/Editar producto (ver formulario(), tanto en la
    // validación del servidor como en los atributos maxlength de la vista, para que
    // nunca queden desincronizados). Elegidos revisando los datos reales del catálogo:
    // el código más largo que existe hoy tiene 20 caracteres, el nombre más largo 80.
    // MAX_MONTO (~$99.999.999) es un tope de sentido común para CLP: muy por
    // encima de cualquier precio real del catálogo (el más alto hoy es $55.000), pero
    // bloquea el típico error de tipeo de agregar varios ceros de más.
    // (No hay límite de largo para "departamento"/Categoría: ya no es texto libre,
    // se valida que exista en categorias_producto — ver más abajo.)
    private const MAX_LARGO_CODIGO = 20;
    private const MAX_LARGO_NOMBRE = 150;
    private const MAX_MONTO        = 99999999;

    /**
     * Puerta de entrada del módulo Productos: tabla con búsqueda, filtros
     * (departamento, activo/inactivo, sin movimiento por franja de días,
     * negocio), orden por columna y paginación. También resuelve la acción
     * rápida "Marcar inactivo/activo" de cada fila (POST).
     */
    public function listado(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('productos');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';     // negocios_visibles()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';       // icono(), clp(), hace_tiempo()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $qs = http_build_query($_GET);
        $volverConFiltros = 'productos.php' . ($qs !== '' ? '?' . $qs : '');

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf($volverConFiltros);
            if (Request::post('accion') === 'toggle_activo') {
                try {
                    $id = Request::entero('id');
                    $nuevoEstado = Request::post('nuevo') === '1';
                    $antes = Producto::toggleActivo($id, $nuevoEstado, (int)$usuario['id']);
                    \registrar_auditoria(
                        Database::pdo(), $usuario, 'productos',
                        $nuevoEstado ? 'activar_producto' : 'desactivar_producto', null,
                        ($nuevoEstado ? 'Reactivó' : 'Marcó como inactivo') . ' el producto '
                        . $antes['nombre'] . ' (' . $antes['codigo'] . ')',
                        null, 'producto', $id, null, true
                    );
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }
            }
            \redirigir($volverConFiltros);
        }

        $negocios = \negocios_visibles($usuario);
        $filtros = [
            'q'            => Request::get('q'),
            'departamento' => Request::get('departamento'),
            'estado'       => Request::get('estado'),
            'movimiento'   => Request::get('movimiento'),
            'negocio'      => Request::entero('negocio'),
            // Por defecto (sin elegir nada): nombre A-Z -- ver Producto::columnaOrden().
            'orden'        => Request::get('orden') ?: 'nombre',
            'dir'          => Request::get('dir') ?: 'ASC',
        ];

        $porPag = 30;

        // Scroll infinito (2026-12-22): esta misma acción, llamada con
        // ?ajax=1&pagina=N, devuelve solo las filas nuevas (sin layout) para
        // agregarlas al final de la tabla -- ver app/views/productos/_filas.php
        // y el <script> de app/views/productos/listado.php.
        if (Request::get('ajax') === '1') {
            $pagina = max(1, Request::entero('pagina', 1));
            $filas = Producto::listado($filtros, $pagina, $porPag);
            $total = Producto::contarListado($filtros);
            $hayMas = ($pagina * $porPag) < $total;
            header('X-Hay-Mas: ' . ($hayMas ? '1' : '0'));
            View::render('productos/_filas', compact('filas'));
            return;
        }

        $total = Producto::contarListado($filtros);
        $filas = Producto::listado($filtros, 1, $porPag);
        $hayMas = $total > $porPag;
        $deptos = Producto::departamentosUsados();
        $error = Session::flash('error') ?? '';
        $msg = Request::get('msg');

        View::render('productos/listado', compact(
            'usuario', 'negocios', 'filtros', 'porPag', 'total', 'filas', 'hayMas', 'deptos', 'error', 'msg'
        ));
    }

    /**
     * Match exacto de código de barras para "Modificar producto" (menú
     * Opciones del listado, 2026-12-22): lector físico, cámara o tipeo
     * manual, todos terminan acá. Mismo criterio que CatalogoController::
     * buscarJson() -- permiso redirige, nada que ver por negocio (el
     * catálogo es compartido, sin negocio_id).
     */
    public function buscarCodigoJson(array $parametros = []): void
    {
        $this->exigirPermiso('productos');
        require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()

        $codigo = trim(Request::get('codigo'));
        if ($codigo === '') {
            \responder_json(['error' => 'Código vacío'], 422);
        }
        $prod = Producto::porCodigo($codigo);
        if (!$prod) {
            \responder_json(['encontrado' => false]);
        }
        \responder_json(['encontrado' => true, 'id' => (int)$prod['id'], 'nombre' => $prod['nombre']]);
    }

    /**
     * Cargar / actualizar la base de datos desde un Excel, o vaciar el
     * catálogo: solo admin. Las vendedoras pueden ver y descargar el
     * catálogo (exportar()), pero no reemplazarlo masivamente — eso lo
     * decidió el dueño junto con el color de identificación de usuarios.
     */
    public function panel(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('usuarios');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';     // negocios_visibles(), puede_ver_negocio()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';       // icono(), clp()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php'; // registrar_auditoria()

        $negocios = \negocios_visibles($usuario);
        $id = Request::entero('id');

        // Negocio seleccionado: del POST (al subir) o del GET (al cambiar en el selector).
        $negocioId = Request::entero('negocio_id') ?: Request::entero('negocio');
        if ($negocioId && !\puede_ver_negocio($usuario, $negocioId)) {
            $negocioId = 0;
        }
        if (!$negocioId && $negocios) {
            $negocioId = (int)$negocios[0]['id'];
        }

        $mensaje = null; // ['tipo' => 'ok'|'error', 'texto' => ...]

        if (Request::metodo() === 'POST') {
            $volverA = $id ? 'herramienta_productos.php?id=' . $id : 'herramienta_productos.php?negocio=' . $negocioId;
            $this->verificarCsrf($volverA);
            $accion = Request::post('accion');

            if ($accion === 'cargar' && $negocioId) {
                try {
                    $f = $_FILES['archivo'] ?? null;
                    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
                        throw new \RuntimeException('Elige un archivo Excel (.xlsx) para subir.');
                    }
                    if ($f['error'] !== UPLOAD_ERR_OK) {
                        throw new \RuntimeException('El archivo no se subió correctamente (¿muy grande?). Intenta de nuevo.');
                    }
                    if (!is_uploaded_file($f['tmp_name'])) {
                        throw new \RuntimeException('Archivo inválido.');
                    }
                    if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
                        throw new \RuntimeException('El archivo debe ser un Excel .xlsx.');
                    }
                    if ($f['size'] > 8 * 1024 * 1024) {
                        throw new \RuntimeException('El archivo es demasiado grande (máximo 8 MB).');
                    }

                    // Ya NO aplica los cambios al toque: arma una vista previa
                    // (producto_importaciones) y manda a revisarla/confirmarla.
                    $parse = Producto::parsearExcel($f['tmp_name']);
                    $preview = Producto::generarPreviewImportacion($parse['filas']);
                    $nuevoId = Producto::crearImportacion($negocioId, $parse, $preview, [
                        'archivo' => $f['name'], 'usuario_id' => $usuario['id'],
                    ]);
                    \redirigir('herramienta_productos.php?id=' . $nuevoId);
                } catch (\Throwable $e) {
                    $mensaje = ['tipo' => 'error', 'texto' => $e->getMessage()];
                }
            } elseif ($accion === 'aplicar_importacion' && $id) {
                try {
                    $resumen = Producto::aplicarImportacion($id, ['usuario_id' => $usuario['id']]);
                    $detalleAud = [];
                    if ($resumen['categorias_creadas']) $detalleAud[] = 'categorías nuevas: ' . implode(', ', $resumen['categorias_creadas']);
                    if ($resumen['proveedores_creados']) $detalleAud[] = 'proveedores nuevos: ' . implode(', ', $resumen['proveedores_creados']);
                    \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'importar_catalogo', null,
                        "Importó un catálogo: {$resumen['nuevos']} producto(s) nuevo(s), {$resumen['actualizados']} actualizado(s)"
                        . ($detalleAud ? ' (' . implode('; ', $detalleAud) . ')' : '') . '.',
                        null, 'producto_importacion', $id, null, true);
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }
                \redirigir('herramienta_productos.php?id=' . $id);
            } elseif ($accion === 'descartar_importacion' && $id) {
                Producto::descartarImportacion($id);
                \redirigir('herramienta_productos.php');
            } elseif ($accion === 'vaciar') {
                if (trim(Request::post('confirmar')) !== 'ELIMINAR') {
                    $mensaje = ['tipo' => 'error', 'texto' => 'Para vaciar el catálogo debes escribir ELIMINAR en mayúsculas.'];
                } else {
                    Producto::vaciarCatalogo();
                    $mensaje = ['tipo' => 'ok',
                                'texto' => 'La base de datos fue eliminada. Ahora no hay productos cargados; '
                                         . 'sube un Excel cuando quieras crear el catálogo de nuevo.'];
                }
            }
        }

        // ---- Vista previa de una importación (en revisión o ya resuelta) ----
        if ($id) {
            $importacion = Producto::importacion($id);
            if (!$importacion) \redirigir('herramienta_productos.php');
            $items = [
                'nuevo'        => Producto::itemsImportacion($id, 'nuevo'),
                'actualizado'  => Producto::itemsImportacion($id, 'actualizado'),
                'sin_cambios'  => Producto::itemsImportacion($id, 'sin_cambios'),
            ];
            $error = Session::flash('error') ?? '';
            View::render('productos/importar_revision', compact('usuario', 'importacion', 'items', 'error'));
            return;
        }

        $ultima = Producto::ultimaCarga();
        $totalP = Producto::contar();
        $historial = Producto::historialImportaciones(8);

        $nombreNegocio = '';
        foreach ($negocios as $n) if ((int)$n['id'] === $negocioId) $nombreNegocio = $n['nombre'];

        View::render('productos/panel', compact(
            'usuario', 'negocios', 'negocioId', 'mensaje', 'ultima', 'totalP',
            'historial', 'nombreNegocio'
        ));
    }

    public function formulario(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('productos');

        // Para la vista: mismos límites que valida el servidor más abajo, en
        // los atributos maxlength/del input, así nunca quedan desincronizados.
        $maxCodigo = self::MAX_LARGO_CODIGO;
        $maxNombre = self::MAX_LARGO_NOMBRE;
        $maxMonto  = self::MAX_MONTO;

        $id = Request::entero('id');
        $prod = [
            'codigo' => '', 'nombre' => '', 'precio_costo' => '', 'precio_venta' => '',
            'precio_mayoreo' => '', 'departamento' => '', 'tipo_venta' => '',
            'activo' => 1, 'afecto_iva' => 1,
        ];
        $original = null;

        if ($id) {
            $prod = Producto::porId($id);
            if (!$prod) \redirigir('productos.php');
            $original = $prod;
            foreach (['precio_costo', 'precio_venta', 'precio_mayoreo'] as $c) {
                $prod[$c] = $prod[$c] !== null ? number_format((float)$prod[$c], 0, ',', '.') : '';
            }
            // El costo se muestra con sus decimales (puede venir de quitarle el IVA) y
            // vacío si es 0, que en este catálogo significa "sin costo".
            $costoOriginal = (float)($original['precio_costo'] ?? 0);
            $prod['precio_costo'] = $costoOriginal > 0 ? preg_replace('/,00$/', '', number_format($costoOriginal, 2, ',', '.')) : '';
        }

        // Categorías de producto (reemplaza el texto libre de "Departamento",
        // ver web/CLAUDE.md): solo las activas se ofrecen para elegir, salvo
        // que el producto ya tenga una inactiva/huérfana asignada — esa se
        // agrega igual para no perder el dato al abrir el formulario.
        $deptos = Producto::categorias(true);
        if ($id && ($prod['departamento'] ?? '') !== ''
            && !in_array($prod['departamento'], array_column($deptos, 'nombre'), true)) {
            $deptos[] = ['id' => 0, 'nombre' => $prod['departamento'], 'activo' => 0];
        }

        $error = '';
        $errores = [];
        if (Request::metodo() === 'POST') {
            // La pantalla guarda sin recargar (assets/producto-form.js): si algo falla, lo
            // escrito sigue ahí. Sin JavaScript funciona igual, con el envío normal.
            $sinRecargar = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
            if ($sinRecargar) {
                require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()
                // Token vencido (se volvió a iniciar sesión en otra pestaña): se entrega el vigente.
                if (!Session::csrfValido(Request::post('_token'))) {
                    \responder_json(['ok' => false, 'token' => Session::tokenCsrf()], 403);
                }
            }
            $this->verificarCsrf($id ? 'producto_form.php?id=' . $id : 'producto_form.php');
            $accion = Request::post('accion') ?: 'guardar';

            if ($accion === 'eliminar' && $id) {
                Producto::eliminar($id);
                Producto::auditar($usuario, 'eliminar_producto',
                    'Eliminó el producto ' . $original['nombre'] . ' (' . $original['codigo'] . ')',
                    json_encode($original, JSON_UNESCAPED_UNICODE), $id);
                \redirigir('productos.php?msg=eliminado');
            }

            require_once dirname(__DIR__, 2) . '/lib/ui.php'; // parsear_monto(), clp()
            $codigoPost = trim(Request::post('codigo'));
            $nombrePost = trim(Request::post('nombre'));
            $deptoPost  = trim(Request::post('departamento'));
            $ventaRaw   = trim(Request::post('precio_venta'));
            $costoRaw   = trim(Request::post('precio_costo'));

            $precioVenta   = $ventaRaw !== '' ? \parsear_monto($ventaRaw) : null;
            // Un punto que no separa miles ("840.34") se rechaza: parsear_monto() lo leería como 84034.
            $formato       = '/^\$?\s*(\d+|\d{1,3}(\.\d{3})+)(,\d{1,2})?$/';
            $precioCosto   = preg_match($formato, $costoRaw) ? \parsear_monto($costoRaw) : null;
            // productos.precio_costo es SIEMPRE neto (2026-12-30): si se ingresó con IVA, se le quita acá.
            if ($precioCosto !== null && Request::post('costo_base') === 'iva') $precioCosto = round($precioCosto / 1.19, 2);
            // Costo en blanco: un 0 que ya estaba se deja igual, para no anotar un cambio que nadie hizo.
            if ($costoRaw === '' && $original && $original['precio_costo'] !== null && (float)$original['precio_costo'] == 0) $precioCosto = 0.0;

            $datos = [
                'codigo'         => $codigoPost,
                'nombre'         => $nombrePost,
                'precio_costo'   => $precioCosto,
                'precio_venta'   => $precioVenta,
                // El formulario ya no pide esto (no lo van a usar por ahora; si hace
                // falta más adelante, se vuelve a programar). Se preserva el valor
                // que ya tenía el producto, igual que tipo_venta/afecto_iva — nunca
                // se pierde lo que ya traía del Excel.
                'precio_mayoreo' => $id ? ($original['precio_mayoreo'] ?? null) : null,
                'departamento'   => $deptoPost,
                // El formulario ya no tiene un campo para esto (sin uso real:
                // no interviene en ningún cálculo de precio ni del POS, solo
                // se mostraba como dato suelto). Se preserva tal cual venía
                // del Excel para no perder esa información al editar.
                'tipo_venta'     => $id ? ($original['tipo_venta'] ?? '') : '',
                'activo'         => isset($_POST['activo']) ? 1 : 0,
                // Ídem tipo_venta: el formulario ya no pide esto (no afecta precios,
                // ventas ni ningún reporte — ver el análisis previo a este cambio).
                // Se preserva el valor que ya tenía el producto; los nuevos quedan
                // en 1 (afecto), el mismo default que ya tenía la columna.
                'afecto_iva'     => $id ? (int)($original['afecto_iva'] ?? 1) : 1,
            ];

            // --- Código de barras: obligatorio, solo números, largo razonable ---
            // Excepción: si no cambió respecto al valor ya guardado, no se exige que
            // sea solo números — algunos productos del catálogo (cargados por Excel
            // hace tiempo) tienen códigos internos con letras o espacios (ej.
            // "SRT5000", "MARV 120 GRS"); no hay que romperlos solo por abrir y
            // guardar el producto sin tocar ese campo.
            if ($codigoPost === '') {
                $errores['codigo'] = 'El código es obligatorio (es lo que lee el escáner).';
            } elseif (mb_strlen($codigoPost) > self::MAX_LARGO_CODIGO) {
                $errores['codigo'] = 'El código no puede superar los ' . self::MAX_LARGO_CODIGO . ' caracteres.';
            } elseif (!ctype_digit($codigoPost) && !($original !== null && $codigoPost === $original['codigo'])) {
                $errores['codigo'] = 'El código debe contener solo números (es lo que lee el escáner).';
            } elseif ($otro = Producto::otroConCodigo($codigoPost, $id)) {
                // El código identifica al producto en todo el sistema: no se repite.
                $errores['codigo'] = 'Ya existe otro producto con el código ' . $codigoPost
                                    . ' (' . $otro['nombre'] . ').';
            }

            if ($nombrePost === '') {
                $errores['nombre'] = 'El nombre del producto es obligatorio.';
            } elseif (mb_strlen($nombrePost) > self::MAX_LARGO_NOMBRE) {
                $errores['nombre'] = 'El nombre no puede superar los ' . self::MAX_LARGO_NOMBRE . ' caracteres.';
            }

            if ($ventaRaw === '') {
                $errores['precio_venta'] = 'Ingresa un precio de venta.';
            } elseif ($precioVenta === null) {
                $errores['precio_venta'] = 'El precio de venta no es un monto válido.';
            } elseif ($precioVenta <= 0) {
                $errores['precio_venta'] = 'El precio de venta debe ser mayor que cero.';
            } elseif ($precioVenta > self::MAX_MONTO) {
                $errores['precio_venta'] = 'El precio de venta es demasiado alto.';
            }

            if ($costoRaw !== '') {
                if ($precioCosto === null) {
                    $errores['precio_costo'] = 'Usa un costo positivo en pesos. Para decimales, usa coma.';
                } elseif ($precioCosto > self::MAX_MONTO) {
                    $errores['precio_costo'] = 'El precio de costo es demasiado alto.';
                }
            }

            if ($deptoPost !== '') {
                $categoria = null;
                foreach (Producto::categorias(false) as $c) {
                    if ($c['nombre'] === $deptoPost) { $categoria = $c; break; }
                }
                if (!$categoria) {
                    $errores['departamento'] = 'Esa categoría no existe. Elígela de la lista o créala con "+ Categoría nueva".';
                } elseif (!$categoria['activo']
                    && !($original !== null && ($original['departamento'] ?? '') === $deptoPost)) {
                    // Categoría desactivada: se conserva en el producto que ya la tenía,
                    // pero no se puede asignar a otro (ni por acá ni por una petición armada a mano).
                    $errores['departamento'] = 'Esa categoría está desactivada y ya no se puede asignar.';
                }
            }

            if (!$errores) {
                $dep = $datos['departamento'] !== '' ? $datos['departamento'] : null;
                $tip = $datos['tipo_venta']   !== '' ? $datos['tipo_venta']   : null;
                $datosGuardar = $datos;
                $datosGuardar['departamento'] = $dep;
                $datosGuardar['tipo_venta'] = $tip;

                if ($id) {
                    Producto::actualizar($id, $datosGuardar, (int)$usuario['id']);
                    if ($cambios = Producto::cambios($original, $datos, self::CAMPOS_AUDITADOS)) {
                        Producto::auditar($usuario, 'editar_producto',
                            'Editó el producto ' . $datos['nombre'] . ' (' . $datos['codigo'] . ')',
                            $cambios, $id);
                    }
                } else {
                    $id = Producto::crear($datosGuardar, (int)$usuario['id']);
                    Producto::auditar($usuario, 'crear_producto',
                        'Creó el producto ' . $datos['nombre'] . ' (' . $datos['codigo'] . ') a '
                        . \clp($datos['precio_venta']),
                        json_encode($datos, JSON_UNESCAPED_UNICODE), $id);
                }

                // Selector de Proveedores del formulario: nunca confía en los ids que
                // mandó el navegador, solo acepta los que de verdad existen.
                $proveedoresPost = array_map('intval', $_POST['proveedores'] ?? []);
                if ($proveedoresPost) {
                    $existentes = array_column(
                        Database::todos(
                            'SELECT id FROM proveedores WHERE id IN ('
                            . implode(',', array_fill(0, count($proveedoresPost), '?')) . ')',
                            $proveedoresPost
                        ),
                        'id'
                    );
                } else {
                    $existentes = [];
                }
                Compra::reconciliarProveedoresDeProducto($id, array_map('intval', $existentes));
                // Proveedor principal (ver web/CLAUDE.md): nunca confía en que el
                // id mandado por el navegador siga realmente asociado -- eso ya lo
                // revalida fijarProveedorPrincipal() antes de guardar nada.
                Compra::fijarProveedorPrincipal($id, Request::entero('proveedor_principal') ?: null);

                if ($sinRecargar) \responder_json(['ok' => true, 'ir' => 'productos.php?msg=guardado']);
                \redirigir('productos.php?msg=guardado');
            }
            $error = 'Revisa los campos marcados en rojo.';
            if ($sinRecargar) \responder_json(['ok' => false, 'error' => $error, 'errores' => $errores], 422);
            $prod = array_merge($prod, $_POST, ['activo' => $datos['activo']]);
        }

        $autor = ($id && $original) ? Producto::autorDe($id) : null;
        $titulo = $id ? 'Editar producto' : 'Nuevo producto';
        // Se precargan para el selector editable de la vista; el guardado real
        // de los cambios ocurre arriba, junto con el resto del producto (ver
        // Compra::reconciliarProveedoresDeProducto()). También se puede
        // gestionar desde Compras → Proveedores (Etapa 1).
        $proveedoresProducto = $id ? Producto::proveedoresDe($id) : [];
        if ($error) {
            // Vuelve con errores: se conservan los proveedores elegidos, no los guardados.
            $elegidos = array_filter(array_map('intval', (array)($_POST['proveedores'] ?? [])));
            $principal = Request::entero('proveedor_principal');
            $proveedoresProducto = !$elegidos ? [] : array_map(
                fn($p) => $p + ['principal' => (int)$p['id'] === $principal ? 1 : 0],
                Database::todos('SELECT id, nombre FROM proveedores WHERE id IN ('
                    . implode(',', array_fill(0, count($elegidos), '?')) . ') ORDER BY nombre', array_values($elegidos))
            );
        }
        $codigoOriginal = $original['codigo'] ?? '';

        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()
        View::render('productos/formulario', compact(
            'usuario', 'id', 'prod', 'deptos', 'error', 'errores', 'autor', 'titulo',
            'maxCodigo', 'maxNombre', 'maxMonto', 'proveedoresProducto', 'codigoOriginal'
        ));
    }

    /** Autocompletar de proveedores para el selector de Nuevo/Editar producto. */
    public function buscarProveedorJson(array $parametros = []): void
    {
        $this->exigirPermiso('productos');
        require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()

        $q = trim(Request::get('q'));
        // Sin texto: la lista que se abre al tocar el buscador.
        \responder_json(['proveedores' => Compra::buscarProveedores($q, $q === '' ? 50 : 15)]);
    }

    /**
     * Crea un proveedor desde el modal del selector de Nuevo/Editar producto
     * (sin recargar la página). Primer endpoint JSON que escribe: valida el
     * CSRF a mano porque Session::csrfValido() no redirige (BaseController::
     * verificarCsrf() sí, y no sirve para una respuesta JSON).
     */
    public function crearProveedorJson(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('productos');
        require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()

        if (!Session::csrfValido(Request::post('_token'))) {
            // 403, no 419: este Apache (mod_php) no reconoce 419 como código HTTP
            // válido y lo convierte en un 500 real (sin "reason phrase" asociada).
            \responder_json(['error' => 'La página estuvo abierta demasiado tiempo. Recárgala e inténtalo de nuevo.'], 403);
        }
        $nombre = trim(Request::post('nombre'));
        if ($nombre === '') {
            \responder_json(['error' => 'Escribe el nombre del proveedor.'], 422);
        }

        $r = Compra::crearProveedorSinDuplicar(
            $nombre, Request::post('rut') ?: null, Request::post('telefono') ?: null, Request::post('correo') ?: null
        );
        if (!$r['reutilizado']) {
            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'crear_proveedor',
                null, 'Creó el proveedor ' . $r['nombre'] . ' (desde Nuevo/Editar producto)', null, 'proveedor', $r['id'],
                null, true);
        }
        \responder_json($r);
    }

    /**
     * Crea una categoría desde el modal del selector de Nuevo/Editar producto
     * (sin recargar la página). Admin y vendedor (igual que el resto del
     * formulario) — a diferencia de activar/desactivar/eliminar, que son
     * solo admin (ver categorias()).
     */
    public function crearCategoriaJson(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('productos');
        require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()

        if (!Session::csrfValido(Request::post('_token'))) {
            \responder_json(['error' => 'La página estuvo abierta demasiado tiempo. Recárgala e inténtalo de nuevo.'], 403);
        }
        $nombre = trim(Request::post('nombre'));
        if ($nombre === '') {
            \responder_json(['error' => 'Escribe el nombre de la categoría.'], 422);
        }

        try {
            $id = Producto::crearCategoria($nombre);
        } catch (\PDOException $e) {
            \responder_json(['error' => 'Ya existe una categoría con ese nombre.'], 422);
        }
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'crear_categoria',
            null, 'Creó la categoría ' . $nombre . ' (desde Nuevo/Editar producto)', null, 'categoria', $id,
            null, true);
        \responder_json(['id' => $id, 'nombre' => $nombre]);
    }

    /**
     * Administrar categorías de producto (reemplaza el texto libre de
     * "Departamento" — ver web/CLAUDE.md). Admin y vendedor pueden ver,
     * crear y renombrar; activar/desactivar/eliminar es solo admin (se
     * valida también acá, no solo ocultando los botones en la vista).
     *   categorias_productos.php -> categorias()
     */
    public function categorias(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('productos');
        $esAdmin = \puede($usuario, 'usuarios');
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        $error = '';
        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('categorias_productos.php');
            $accion = Request::post('accion');
            $cid = Request::entero('id');
            $nombre = trim(Request::post('nombre'));

            if ($accion === 'crear' || $accion === 'renombrar') {
                if ($nombre === '') {
                    $error = 'El nombre de la categoría es obligatorio.';
                } else {
                    try {
                        if ($accion === 'crear') {
                            $nid = Producto::crearCategoria($nombre);
                            \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'crear_categoria',
                                null, 'Creó la categoría ' . $nombre, null, 'categoria', $nid, null, true);
                        } else {
                            $actual = Producto::categoriaPorId($cid);
                            if (!$actual) {
                                $error = 'Esa categoría no existe.';
                            } else {
                                Producto::renombrarCategoria($cid, $nombre);
                                \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'renombrar_categoria',
                                    null, 'Renombró la categoría "' . $actual['nombre'] . '" a "' . $nombre . '"',
                                    json_encode(['categoria' => ['antes' => $actual['nombre'], 'despues' => $nombre]],
                                        JSON_UNESCAPED_UNICODE),
                                    'categoria', $cid, null, true);
                            }
                        }
                    } catch (\PDOException $e) {
                        $error = 'Ya existe una categoría con ese nombre.';
                    }
                }
            } elseif ($accion === 'toggle') {
                if (!$esAdmin) {
                    $error = 'Solo un administrador puede activar o desactivar categorías.';
                } else {
                    $actual = Producto::categoriaPorId($cid);
                    if (!$actual) {
                        $error = 'Esa categoría no existe.';
                    } else {
                        Producto::toggleCategoria($cid);
                        \registrar_auditoria(Database::pdo(), $usuario, 'productos',
                            $actual['activo'] ? 'desactivar_categoria' : 'activar_categoria', null,
                            ($actual['activo'] ? 'Desactivó' : 'Activó') . ' la categoría ' . $actual['nombre'],
                            null, 'categoria', $cid, null, true);
                    }
                }
            } elseif ($accion === 'eliminar') {
                if (!$esAdmin) {
                    $error = 'Solo un administrador puede eliminar categorías.';
                } else {
                    $actual = Producto::categoriaPorId($cid);
                    if (!$actual) {
                        $error = 'Esa categoría no existe.';
                    } elseif (Producto::usosDeCategoria($actual['nombre']) > 0) {
                        $error = 'Esa categoría tiene productos asociados; desactívala en lugar de borrarla.';
                    } else {
                        Producto::eliminarCategoria($cid);
                        \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'eliminar_categoria',
                            null, 'Eliminó la categoría ' . $actual['nombre'], null, 'categoria', $cid, null, true);
                    }
                }
            }
            if ($error === '') \redirigir('categorias_productos.php');
        }

        $categorias = Producto::categorias(false);
        $usos = Producto::usosPorCategoria();
        $editId = Request::entero('editar');

        View::render('productos/categorias', compact('usuario', 'esAdmin', 'categorias', 'usos', 'editId', 'error'));
    }

    public function historial(array $parametros = []): void
    {
        // Mismo permiso que el listado ('productos', ambos roles): es de solo
        // lectura, útil para que la vendedora consulte quién cambió qué sin
        // poder modificar ni eliminar nada del historial.
        $usuario = $this->exigirPermiso('productos');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : '';
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : '';
        if ($desde && $hasta && $desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }

        $filtros = [
            'q'       => Request::get('q'),
            'accion'  => Request::get('accion'),
            'usuario' => Request::entero('usuario'),
            'desde'   => $desde,
            'hasta'   => $hasta,
        ];

        $pagina = max(1, Request::entero('p', 1));
        $porPag = 40;

        $total = Producto::contarHistorial($filtros);
        $paginas = max(1, (int)ceil($total / $porPag));
        $pagina = min($pagina, $paginas);

        $filas = Producto::historial($filtros, $pagina, $porPag);
        $autores = Producto::autoresHistorial();

        View::render('productos/historial', compact(
            'usuario', 'filtros', 'pagina', 'porPag', 'total', 'paginas', 'filas', 'autores'
        ));
    }

    /**
     * Unificar catálogos: compara los Excel de dos negocios antes de
     * fusionarlos en el catálogo compartido (ver lib/productos.php). Solo
     * admin — es una fusión masiva que afecta a los dos negocios a la vez,
     * mismo criterio que "Vaciar catálogo" y el historial de auditoría.
     *   sin ?id      -> formulario para elegir negocios + subir los 2 Excel
     *   ?id=N        -> pantalla de revisión de esa comparación (o su resultado, si ya se aplicó)
     */
    public function unificar(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('usuarios');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';     // negocios_visibles()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';       // icono(), clp(), parsear_monto()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $id = Request::entero('id');
        $error = Session::flash('error') ?? '';

        if (Request::metodo() === 'POST') {
            $volverA = $id ? 'herramienta_unificar_productos.php?id=' . $id : 'herramienta_unificar_productos.php';
            $this->verificarCsrf($volverA);
            $accion = Request::post('accion');

            if ($accion === 'comparar') {
                try {
                    $negocioAId = Request::entero('negocio_a_id');
                    $negocioBId = Request::entero('negocio_b_id');
                    if (!$negocioAId || !$negocioBId || $negocioAId === $negocioBId) {
                        throw new \RuntimeException('Elige dos negocios distintos.');
                    }
                    $negocios = array_column(\negocios_visibles($usuario), 'nombre', 'id');
                    if (!isset($negocios[$negocioAId], $negocios[$negocioBId])) {
                        throw new \RuntimeException('Negocio no válido.');
                    }

                    $fa = $this->archivoExcel('archivo_a');
                    $fb = $this->archivoExcel('archivo_b');
                    $filasA = Producto::parsearExcel($fa['tmp_name'])['filas'];
                    $filasB = Producto::parsearExcel($fb['tmp_name'])['filas'];
                    $comparacion = Producto::comparar($filasA, $filasB);

                    $nuevoId = Producto::crearUnificacion($negocioAId, $negocioBId, $comparacion, [
                        'archivo_a' => $fa['name'], 'archivo_b' => $fb['name'], 'usuario_id' => $usuario['id'],
                    ]);
                    \redirigir('herramienta_unificar_productos.php?id=' . $nuevoId);
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                    \redirigir('herramienta_unificar_productos.php');
                }
            } elseif ($accion === 'resolver' && $id) {
                try {
                    $itemId = Request::entero('item_id');
                    $personalizado = [
                        'nombre'       => Request::post('nombre_personalizado'),
                        'precio_venta' => \parsear_monto(Request::post('precio_personalizado')),
                    ];
                    Producto::resolverItemUnificacion($itemId, (string)Request::post('decision'), $personalizado);
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }
                \redirigir('herramienta_unificar_productos.php?id=' . $id);
            } elseif ($accion === 'resolver_categoria' && $id) {
                try {
                    $itemId = Request::entero('item_id');
                    Producto::resolverCategoriaUnificacion($itemId, (string)Request::post('decision'));
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }
                \redirigir('herramienta_unificar_productos.php?id=' . $id);
            } elseif ($accion === 'aplicar' && $id) {
                try {
                    $unifAntes = Producto::unificacion($id);
                    $resumen = Producto::aplicarUnificacion($id, ['usuario_id' => $usuario['id']]);
                    if ($unifAntes) {
                        $detalleExtra = '';
                        if ($resumen['categorias_creadas']) {
                            $detalleExtra .= ' Categorías nuevas: ' . implode(', ', $resumen['categorias_creadas']) . '.';
                        }
                        if ($resumen['proveedores_creados']) {
                            $detalleExtra .= ' Proveedores nuevos: ' . implode(', ', $resumen['proveedores_creados']) . '.';
                        }
                        \registrar_auditoria(Database::pdo(), $usuario, 'productos', 'unificar_catalogo', null,
                            "Unificó los catálogos de {$unifAntes['negocio_a_nombre']} y {$unifAntes['negocio_b_nombre']}: "
                            . "{$resumen['nuevos']} producto(s) nuevo(s), {$resumen['actualizados']} actualizado(s)."
                            . $detalleExtra,
                            null, 'producto_unificacion', $id, null, true);
                    }
                } catch (\Throwable $e) {
                    Session::flash('error', $e->getMessage());
                }
                \redirigir('herramienta_unificar_productos.php?id=' . $id);
            } elseif ($accion === 'descartar' && $id) {
                Producto::descartarUnificacion($id);
                \redirigir('herramienta_unificar_productos.php');
            } else {
                \redirigir('herramienta_unificar_productos.php');
            }
            return;
        }

        if ($id) {
            $unif = Producto::unificacion($id);
            if (!$unif) \redirigir('herramienta_unificar_productos.php');
            $items = [
                'igual'              => Producto::itemsUnificacion($id, 'igual'),
                'conflicto_precio'   => Producto::itemsUnificacion($id, 'conflicto_precio'),
                'conflicto_nombre'   => Producto::itemsUnificacion($id, 'conflicto_nombre'),
                'conflicto_categoria'=> Producto::conflictosCategoriaUnificacion($id),
                'solo_a'             => Producto::itemsUnificacion($id, 'solo_a'),
                'solo_b'             => Producto::itemsUnificacion($id, 'solo_b'),
                'revisar'            => Producto::itemsUnificacion($id, 'revisar'),
            ];
            $pendientes = Producto::pendientesUnificacion($id);
            View::render('productos/unificar_revision', compact('usuario', 'unif', 'items', 'pendientes', 'error'));
            return;
        }

        $negocios = \negocios_visibles($usuario);
        $historial = Producto::historialUnificaciones(8);
        View::render('productos/unificar', compact('usuario', 'negocios', 'historial', 'error'));
    }

    /**
     * Descarga el catálogo completo en un .xlsx con las mismas columnas que
     * exporta Eleventa — pensado para subirlo tal cual en otro ambiente (ej.
     * llevar a producción un catálogo ya unificado en local) con la
     * herramienta de "Cargar / actualizar base de datos" de siempre, sin
     * tener que repetir ningún trabajo manual. Mismo permiso que el listado:
     * cualquiera que puede ver/editar el catálogo puede descargarlo.
     */
    public function exportar(array $parametros = []): void
    {
        $this->exigirPermiso('productos');

        $filas = Producto::catalogoCompleto();
        $bytes = Producto::generarExcel($filas);
        $nombre = 'catalogo_productos_' . date('Y-m-d') . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nombre . '"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
    }

    /** Valida un archivo subido como Excel .xlsx (mismas reglas que "Cargar / actualizar" en panel()). */
    private function archivoExcel(string $campo): array
    {
        $f = $_FILES[$campo] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
            throw new \RuntimeException('Elige los dos archivos Excel (.xlsx) para comparar.');
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Uno de los archivos no se subió correctamente (¿muy grande?). Intenta de nuevo.');
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            throw new \RuntimeException('Archivo inválido.');
        }
        if (strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
            throw new \RuntimeException('Los archivos deben ser Excel .xlsx (del formato propio del sistema o de Eleventa).');
        }
        if ($f['size'] > 8 * 1024 * 1024) {
            throw new \RuntimeException('El archivo es demasiado grande (máximo 8 MB).');
        }
        return $f;
    }
}
