<?php
declare(strict_types=1);

/**
 * Tabla de rutas de todo el panel (Fase 19 de la migración, ver
 * web/docs/bitacora-migracion.md). Cada ruta es exactamente la misma
 * dirección que antes atendía un archivo "puente" en la raíz de web/ (ej.
 * "/herramienta_caja.php") — acá solo se registra a qué Controlador y
 * método va cada una. index.php (el único archivo real que queda en la
 * raíz) crea el Router e incluye este archivo.
 *
 * Los archivos puente de antes respondían en CUALQUIER método HTTP (PHP los
 * ejecutaba igual en GET o POST; cada Controlador decidía adentro qué hacer
 * según Request::metodo()). Para no cambiar ese comportamiento, acá se
 * registra cada ruta en los dos métodos con el helper `ambos()`.
 *
 * Queda FUERA de esta tabla (sigue siendo un archivo real, servido
 * directo por Apache, ver .htaccess): migrar.php — no es una pantalla de
 * sesión. (api/facturas.php, el otro que vivía acá, se retiró el
 * 2026-12-10 junto con la sincronización por tokens — ver web/CLAUDE.md.)
 */

use App\Controllers\AsistenciaApiController;
use App\Controllers\AsistenciaCierreController;
use App\Controllers\AsistenciaCorreccionController;
use App\Controllers\AsistenciaPlanillaController;
use App\Controllers\AsistenciaReportesController;
use App\Controllers\AuthController;
use App\Controllers\AvisosController;
use App\Controllers\CajaController;
use App\Controllers\CatalogoController;
use App\Controllers\ComprasController;
use App\Controllers\ConfiguracionController;
use App\Controllers\EtiquetasController;
use App\Controllers\FacturaIaController;
use App\Controllers\FacturasController;
use App\Controllers\FiadosController;
use App\Controllers\GastosController;
use App\Controllers\HerramientasController;
use App\Controllers\HomeController;
use App\Controllers\IngresosController;
use App\Controllers\InventarioController;
use App\Controllers\MiAsistenciaController;
use App\Controllers\MigracionDepartamentosController;
use App\Controllers\MpPointWebhookController;
use App\Controllers\NegociosController;
use App\Controllers\OfertasController;
use App\Controllers\PerfilController;
use App\Controllers\PortalProveedorController;
use App\Controllers\PosApiController;
use App\Controllers\PosController;
use App\Controllers\PreciosFvController;
use App\Controllers\PromocionesController;
use App\Controllers\ProductosController;
use App\Controllers\ProveedoresController;
use App\Controllers\ReposicionApiController;
use App\Controllers\ReportesController;
use App\Controllers\ReposicionController;
use App\Controllers\TrabajadoresController;
use App\Controllers\UsuariosController;
use App\Controllers\VerPdfController;
use App\Core\Request;

/** @var \App\Core\Router $router */

/** Registra la misma ruta/destino en GET y POST (ver nota arriba). */
$ambos = function (string $ruta, callable|array $destino) use ($router): void {
    $router->get($ruta, $destino);
    $router->post($ruta, $destino);
};

// --- Sistema ---
$ambos('/', function (): void {
    require_once dirname(__DIR__) . '/lib/auth.php';
    \redirigir(\usuario_actual() ? 'home.php' : 'login.php');
});
$ambos('/login.php', [AuthController::class, 'login']);
$ambos('/logout.php', [AuthController::class, 'logout']);
$ambos('/perfil_avatar.php', [PerfilController::class, 'avatar']);
$ambos('/home.php', [HomeController::class, 'index']);
$router->get('/home_datos.php', [HomeController::class, 'datos']);
$ambos('/ver_pdf.php', [VerPdfController::class, 'index']);

// --- Usuarios ---
$ambos('/usuarios.php', [UsuariosController::class, 'index']);

// --- Facturas ---
$ambos('/panel_facturas.php', [FacturasController::class, 'panel']);
$ambos('/factura.php', [FacturasController::class, 'detalle']);
$ambos('/factura_ia.php', [FacturaIaController::class, 'index']);

// --- Negocios ---
$ambos('/negocios.php', [NegociosController::class, 'index']);
$ambos('/negocio_form.php', [NegociosController::class, 'formulario']);
$ambos('/negocio_panel.php', [NegociosController::class, 'panel']);

// --- Configuración (Administración) ---
$ambos('/configuracion.php', [ConfiguracionController::class, 'index']);
$ambos('/configuracion_info.php', [ConfiguracionController::class, 'info']);
$ambos('/configuracion_ia.php', [ConfiguracionController::class, 'ia']);
$ambos('/configuracion_respaldos.php', [ConfiguracionController::class, 'respaldos']);
$ambos('/configuracion_respaldo_generar.php', [ConfiguracionController::class, 'respaldoGenerar']);
$ambos('/configuracion_respaldo_descargar.php', [ConfiguracionController::class, 'respaldoDescargar']);
$ambos('/configuracion_respaldo_eliminar.php', [ConfiguracionController::class, 'respaldoEliminar']);
$ambos('/configuracion_auditoria.php', [ConfiguracionController::class, 'auditoria']);
$ambos('/configuracion_dispositivos.php', [ConfiguracionController::class, 'dispositivos']);

// --- Reportes y sugerencias ---
$ambos('/reportes.php', [ReportesController::class, 'index']);
$ambos('/reporte.php', [ReportesController::class, 'ficha']);
$ambos('/reportes_api.php', [ReportesController::class, 'api']);
$router->get('/reporte_imagen.php', [ReportesController::class, 'imagen']);

// --- Avisos (Recordatorios y avisos del POS) ---
$ambos('/avisos.php', [AvisosController::class, 'index']);
$ambos('/aviso_form.php', [AvisosController::class, 'formulario']);

// --- Fiados ---
$ambos('/fiados.php', [FiadosController::class, 'listado']);
$ambos('/cliente_form.php', [FiadosController::class, 'formulario']);
$ambos('/cliente.php', [FiadosController::class, 'ficha']);
$ambos('/cliente_saldo.php', [FiadosController::class, 'saldoJson']);
$ambos('/estado_cuenta_imprimir.php', [FiadosController::class, 'estadoCuenta']);

// --- Gastos ---
$ambos('/gastos.php', [GastosController::class, 'panel']);
$ambos('/gasto_form.php', [GastosController::class, 'formulario']);
$ambos('/categorias_gasto.php', [GastosController::class, 'categorias']);

// --- Ingresos ---
$ambos('/ingresos.php', [IngresosController::class, 'panel']);
$ambos('/corte.php', [IngresosController::class, 'detalle']);

// --- Herramientas ---
$ambos('/herramientas.php', [HerramientasController::class, 'tablero']);
$ambos('/herramienta_caja.php', [HerramientasController::class, 'caja']);
$ambos('/productos.php', [ProductosController::class, 'listado']);
$ambos('/herramienta_productos.php', [ProductosController::class, 'panel']);
$ambos('/producto_form.php', [ProductosController::class, 'formulario']);
$ambos('/producto_buscar_codigo.php', [ProductosController::class, 'buscarCodigoJson']);
$ambos('/productos_proveedor_buscar.php', [ProductosController::class, 'buscarProveedorJson']);
$ambos('/producto_proveedor_crear.php', [ProductosController::class, 'crearProveedorJson']);
$ambos('/categorias_productos.php', [ProductosController::class, 'categorias']);
$ambos('/producto_categoria_crear.php', [ProductosController::class, 'crearCategoriaJson']);
$ambos('/historial_productos.php', [ProductosController::class, 'historial']);
$ambos('/herramienta_unificar_productos.php', [ProductosController::class, 'unificar']);
$ambos('/producto_exportar.php', [ProductosController::class, 'exportar']);
$ambos('/herramienta_etiquetas.php', [EtiquetasController::class, 'formulario']);
$ambos('/etiquetas_imprimir.php', [EtiquetasController::class, 'imprimir']);
$ambos('/productos_buscar.php', [EtiquetasController::class, 'buscarJson']);
$ambos('/herramienta_ofertas.php', [OfertasController::class, 'formulario']);
$ambos('/ofertas_imprimir.php', [OfertasController::class, 'imprimir']);
$ambos('/herramienta_catalogo.php', [CatalogoController::class, 'index']);
$ambos('/catalogo_buscar.php', [CatalogoController::class, 'buscarJson']);

// --- POS ---
$ambos('/pos.php', [PosController::class, 'index']);
$ambos('/pos_api.php', [PosApiController::class, 'index']);
// Webhook de Mercado Pago Point (cobro con tarjeta): sin sesión -- lo llama
// el servidor de Mercado Pago, autenticado por firma, no por login.
$ambos('/webhook_mp_point.php', [MpPointWebhookController::class, 'index']);
$ambos('/asistencia_api.php', [AsistenciaApiController::class, 'index']);
$ambos('/mi_asistencia.php', [MiAsistenciaController::class, 'index']);
// caja.php: el único puente que no llamaba a un solo método — un match()
// por "accion" del POST elegía abrir()/movimiento()/cerrar(); se conserva
// igual acá, dentro de la ruta.
$ambos('/caja.php', function (): void {
    $c = new CajaController();
    if (Request::metodo() === 'POST') {
        match (Request::post('accion')) {
            'abrir'        => $c->abrir([]),
            'movimiento'   => $c->movimiento([]),
            'cerrar'       => $c->cerrar([]),
            'cerrar_ajena' => $c->cerrarAjena([]),
            default        => $c->index([]),
        };
    } else {
        $c->index([]);
    }
});
$ambos('/inventario.php', [InventarioController::class, 'index']);
$ambos('/compras.php', [ComprasController::class, 'index']);
$ambos('/reposicion.php', [ReposicionController::class, 'index']);
$ambos('/reposicion_solicitud.php', [ReposicionController::class, 'detalle']);
$ambos('/reposicion_api.php', [ReposicionApiController::class, 'index']);
$ambos('/proveedores.php', [ProveedoresController::class, 'index']);
$ambos('/proveedor.php', [ProveedoresController::class, 'ficha']);
$ambos('/proveedores_producto_buscar.php', [ProveedoresController::class, 'buscarProductoJson']);
$ambos('/portal_proveedor.php', [PortalProveedorController::class, 'index']);
$ambos('/portal_proveedor_clave.php', [PortalProveedorController::class, 'clave']);
$ambos('/migrar_departamentos_proveedores.php', [MigracionDepartamentosController::class, 'index']);
$ambos('/trabajadores.php', [TrabajadoresController::class, 'index']);
$ambos('/trabajador_form.php', [TrabajadoresController::class, 'formulario']);
$ambos('/trabajador.php', [TrabajadoresController::class, 'ficha']);
$ambos('/asistencia_planilla.php', [AsistenciaPlanillaController::class, 'index']);
$ambos('/asistencia_reportes.php', [AsistenciaReportesController::class, 'index']);
$ambos('/asistencia_reporte_imprimir.php', [AsistenciaReportesController::class, 'imprimir']);
$ambos('/asistencia_reporte_excel.php', [AsistenciaReportesController::class, 'excel']);
$ambos('/asistencia_cierre.php', [AsistenciaCierreController::class, 'index']);
$ambos('/asistencia_cierre_confirmar.php', [AsistenciaCierreController::class, 'cerrar']);
$ambos('/asistencia_correcciones.php', [AsistenciaCorreccionController::class, 'index']);
$ambos('/asistencia_correccion_resolver.php', [AsistenciaCorreccionController::class, 'resolver']);
$ambos('/promociones.php', [PromocionesController::class, 'index']);
$ambos('/precios_fv.php', [PreciosFvController::class, 'index']);
$ambos('/precios_fv_imprimir.php', [PreciosFvController::class, 'imprimir']);
