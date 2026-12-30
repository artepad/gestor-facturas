<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\Auditoria;
use App\Models\Configuracion;
use App\Models\DispositivoAutorizado;
use App\Models\Respaldo;
use App\Models\VentaFueraCierre;
use App\Models\MpPointOrden;
use App\Models\VentaRevision;
use PDO;

/**
 * Configuración (Administración): módulo exclusivo de admin que centraliza
 * Inteligencia artificial, Respaldos de seguridad, Auditoría e Información
 * del sistema en 4 tarjetas independientes. Desarrollo por fases (ver
 * web/CLAUDE.md) — Fase 1 solo deja la estructura (menú, permiso, landing);
 * cada método se reemplaza por su implementación real en su propia fase sin
 * tocar rutas ni el menú.
 *   configuracion.php            -> index()      (landing, 4 tarjetas)
 *   configuracion_info.php       -> info()       (Fase 2)
 *   configuracion_ia.php         -> ia()         (Fase 3)
 *   configuracion_respaldos.php  -> respaldos()  (Fase 4)
 *   configuracion_auditoria.php  -> auditoria()  (Fase 5)
 */
final class ConfiguracionController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        View::render('configuracion/index', compact('usuario'));
    }

    public function info(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';      // icono(), formato_bytes()
        require_once dirname(__DIR__, 2) . '/lib/version.php'; // VERSION_WEB, FECHA_VERSION_WEB

        $pdo = Database::pdo();
        $config = \cargar_config();

        $esProduccion = !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost'], true)
            && !str_starts_with($_SERVER['HTTP_HOST'] ?? '', '127.0.0.1');

        $carpetaPdf = rtrim((string)($config['carpeta_pdf'] ?? ''), '/');
        $carpetaRespaldos = dirname(__DIR__, 2) . '/documentos/respaldos';
        $raizWeb = dirname(__DIR__, 2);

        $general = [
            'version'    => VERSION_WEB,
            'fecha'      => FECHA_VERSION_WEB,
            'entorno'    => $esProduccion ? 'Producción' : 'Local (desarrollo)',
            'zona_horaria' => 'America/Santiago (UTC' . \desfase_horario_chile() . ')',
            'php'        => PHP_VERSION,
        ];

        $servicios = [
            'bd_conectada' => true, // si llegamos hasta acá, la conexión ya funcionó
            'bd_motor'     => $this->motorBd($pdo),
            'carpeta_facturas_existe'   => is_dir($carpetaPdf),
            'carpeta_facturas_escribe'  => $carpetaPdf !== '' && is_dir($carpetaPdf) && is_writable($carpetaPdf),
            'carpeta_respaldos_existe'  => is_dir($carpetaRespaldos),
            'carpeta_respaldos_escribe' => is_dir($carpetaRespaldos) && is_writable($carpetaRespaldos),
        ];

        $espacioLibre = @disk_free_space($raizWeb);
        $almacenamiento = [
            'bd_tamano'         => $this->tamanoBaseDeDatos($pdo, $config['db']['nombre'] ?? ''),
            'facturas_tamano'   => $this->tamanoCarpeta($carpetaPdf),
            'respaldos_tamano'  => $this->tamanoCarpeta($carpetaRespaldos),
            'espacio_libre'     => $espacioLibre !== false ? (int)$espacioLibre : null,
        ];

        $estadisticas = [
            'negocios' => (int)Database::valor("SELECT COUNT(*) FROM negocios"),
            'usuarios' => (int)Database::valor("SELECT COUNT(*) FROM usuarios"),
            'productos' => (int)Database::valor("SELECT COUNT(*) FROM productos"),
            'facturas' => (int)Database::valor("SELECT COUNT(*) FROM facturas WHERE eliminada_en IS NULL"),
        ];

        View::render('configuracion/info', compact('usuario', 'general', 'servicios', 'almacenamiento', 'estadisticas'));
    }

    public function ia(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        require_once dirname(__DIR__, 2) . '/lib/factura_ia.php';

        $qs = http_build_query(array_diff_key($_GET, ['msg' => 1, 'detalle' => 1]));
        $volver = 'configuracion_ia.php' . ($qs !== '' ? '?' . $qs : '');

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf($volver);
            $this->iaPost($usuario);
        }

        $config = \cargar_config();
        $cfgIaCompleto = Configuracion::obtenerIa($config);
        // Nunca se le pasa la clave completa a la vista -- solo una versión
        // enmascarada, para que ni un error de la plantilla pueda exponerla.
        $cfgIa = $cfgIaCompleto;
        $cfgIa['api_key_mascara'] = $this->mascararClave($cfgIaCompleto['api_key']);
        unset($cfgIa['api_key']);
        $contadorIa = Configuracion::contarFacturasProcesadasPorIa();
        $msg = Request::get('msg');
        $detalleMsg = Request::get('detalle');

        View::render('configuracion/ia', compact('usuario', 'cfgIa', 'contadorIa', 'msg', 'detalleMsg'));
    }

    private function mascararClave(string $apiKey): string
    {
        if ($apiKey === '') return 'Sin clave configurada';
        if (strlen($apiKey) <= 10) return str_repeat('•', strlen($apiKey));
        return substr($apiKey, 0, 7) . '••••••••' . substr($apiKey, -4);
    }

    private function iaPost(array $usuario): void
    {
        require_once dirname(__DIR__, 2) . '/lib/cifrado.php';
        $config = \cargar_config();
        $accion = Request::post('accion');
        $pdo = Database::pdo();

        if ($accion === 'guardar_modelo') {
            $modelo = trim((string)Request::post('modelo'));
            if (!isset(IA_MODELOS[$modelo])) {
                \redirigir('configuracion_ia.php?msg=error&detalle=' . urlencode('Elige un modelo de la lista.'));
            }
            $anterior = Configuracion::obtenerIa($config)['modelo'];
            Configuracion::guardarModelo($modelo, (int)$usuario['id']);
            \registrar_auditoria($pdo, $usuario, 'configuracion', 'cambiar_modelo_ia', null,
                'Cambió el modelo de IA', \cambios_json(['modelo' => $anterior], ['modelo' => $modelo], ['modelo']),
                null, null, null, true);
            \redirigir('configuracion_ia.php?msg=ok');
        }

        if ($accion === 'activar' || $accion === 'desactivar') {
            $activar = $accion === 'activar';
            Configuracion::setActivada($activar, (int)$usuario['id']);
            \registrar_auditoria($pdo, $usuario, 'configuracion', $activar ? 'activar_ia' : 'desactivar_ia', null,
                ($activar ? 'Activó' : 'Desactivó') . ' la lectura de facturas con IA',
                null, null, null, null, true);
            \redirigir('configuracion_ia.php?msg=ok');
        }

        if ($accion === 'probar_actual') {
            $cfgIa = Configuracion::obtenerIa($config);
            if (!$cfgIa['api_key']) {
                \redirigir('configuracion_ia.php?msg=error&detalle=' . urlencode('No hay ninguna clave configurada.'));
            }
            $resultado = \factura_ia_probar_conexion(['modelo' => $cfgIa['modelo'], 'api_key' => $cfgIa['api_key']]);
            Configuracion::registrarPruebaIa($resultado['ok'], $resultado['detalle']);
            \registrar_auditoria($pdo, $usuario, 'configuracion', 'probar_conexion_ia', null,
                'Probó la conexión con la IA: ' . ($resultado['ok'] ? 'OK' : 'falló'),
                null, null, null, null, true);
            \redirigir('configuracion_ia.php?msg=' . ($resultado['ok'] ? 'prueba_ok' : 'prueba_error')
                . '&detalle=' . urlencode($resultado['detalle']));
        }

        if ($accion === 'guardar_clave') {
            $claveNueva = trim((string)Request::post('api_key_nueva'));
            if ($claveNueva === '') {
                \redirigir('configuracion_ia.php?msg=error&detalle=' . urlencode('Pega la clave nueva primero.'));
            }
            // Validar ANTES de reemplazar: si la prueba falla, la clave anterior
            // sigue intacta y activa -- nunca se pierde una clave que funcionaba
            // por error al probar una que no (pedido explícito del dueño).
            $modeloActual = Configuracion::obtenerIa($config)['modelo'];
            $resultado = \factura_ia_probar_conexion(['modelo' => $modeloActual, 'api_key' => $claveNueva]);
            if (!$resultado['ok']) {
                Configuracion::registrarPruebaIa(false, $resultado['detalle']);
                \registrar_auditoria($pdo, $usuario, 'configuracion', 'reemplazar_clave_ia_fallo', null,
                    'Intentó reemplazar la clave de la API, la prueba de conexión falló (clave anterior sin cambios)',
                    null, null, null, null, true);
                \redirigir('configuracion_ia.php?msg=clave_error&detalle=' . urlencode($resultado['detalle']));
            }
            try {
                Configuracion::guardarApiKey($claveNueva, $config, (int)$usuario['id']);
            } catch (\RuntimeException $e) {
                // Típicamente falta 'clave_cifrado' en config.php -- la prueba de
                // conexión ya pasó, pero no hay cómo cifrar y guardar la clave.
                \redirigir('configuracion_ia.php?msg=error&detalle=' . urlencode($e->getMessage()));
            }
            Configuracion::registrarPruebaIa(true, $resultado['detalle']);
            \registrar_auditoria($pdo, $usuario, 'configuracion', 'reemplazar_clave_ia', null,
                'Reemplazó la clave de la API de Claude (clave validada antes de guardar)',
                null, null, null, null, true);
            \redirigir('configuracion_ia.php?msg=clave_ok');
        }

        \redirigir('configuracion_ia.php');
    }

    public function respaldos(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';

        $items = Respaldo::listar();
        $resumen = Respaldo::resumen();
        $msg = Request::get('msg');
        $detalleMsg = Request::get('detalle');

        View::render('configuracion/respaldos', compact('usuario', 'items', 'resumen', 'msg', 'detalleMsg'));
    }

    public function respaldoGenerar(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $this->verificarCsrf('configuracion_respaldos.php');

        $incluirPdfs = Request::post('incluir_pdfs') === '1';
        try {
            $resultado = Respaldo::crear(\cargar_config(), (int)$usuario['id'], $incluirPdfs);
            $detalle = 'Generó un respaldo manual: base de datos ('
                . number_format($resultado['bd']['filas'], 0, ',', '.') . ' filas)'
                . ($resultado['pdfs'] !== null
                    ? ' + PDFs de facturas (' . number_format($resultado['pdfs']['archivos'], 0, ',', '.') . ' archivos)'
                    : '') . '.';
            \registrar_auditoria(Database::pdo(), $usuario, 'configuracion', 'generar_respaldo', null, $detalle,
                null, null, null, null, true);
            \redirigir('configuracion_respaldos.php?msg=ok');
        } catch (\Throwable $e) {
            error_log('Error al generar respaldo manual: ' . $e->getMessage());
            \redirigir('configuracion_respaldos.php?msg=error&detalle=' . urlencode($e->getMessage()));
        }
    }

    public function respaldoDescargar(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $ruta = Respaldo::rutaSegura((string)Request::get('archivo'));
        if ($ruta === null) {
            http_response_code(404);
            exit('Archivo no encontrado.');
        }

        \registrar_auditoria(Database::pdo(), $usuario, 'configuracion', 'descargar_respaldo', null,
            'Descargó el respaldo ' . basename($ruta), null, null, null, null, true);

        header('Content-Type: ' . (str_ends_with($ruta, '.zip') ? 'application/zip' : 'application/sql'));
        header('Content-Disposition: attachment; filename="' . basename($ruta) . '"');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
    }

    public function respaldoEliminar(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $this->verificarCsrf('configuracion_respaldos.php');

        $archivo = (string)Request::post('archivo');
        if (Respaldo::eliminar($archivo)) {
            \registrar_auditoria(Database::pdo(), $usuario, 'configuracion', 'eliminar_respaldo', null,
                'Eliminó el respaldo ' . basename($archivo), null, null, null, null, true);
            \redirigir('configuracion_respaldos.php?msg=eliminado');
        } else {
            \redirigir('configuracion_respaldos.php?msg=error&detalle=' . urlencode('No se pudo eliminar ese archivo.'));
        }
    }

    /**
     * Dos pestañas (2026-12-20): "Registro de actividad" (Fase 5 original,
     * sin cambios de lógica) y "Ventas por revisar" (gestiona
     * `ventas_revision` -- ver web/CLAUDE.md "Protección de las ventas
     * pendientes"): reintentar, descartar o marcar como revisada.
     * Misma URL de siempre (`configuracion_auditoria.php`), la pestaña activa
     * es `?tab=pendientes` (cualquier otro valor, o ausente, es "actividad").
     * Ambas exigen el permiso 'configuracion' (solo admin) de siempre.
     */
    public function auditoria(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $tab = Request::get('tab') === 'pendientes' ? 'pendientes' : 'actividad';
        if ($tab === 'pendientes') MpPointOrden::derivarDeCajasCerradas(true);
        $pendientesCount = VentaRevision::contarPendientes();

        if ($tab === 'pendientes') {
            if (Request::metodo() === 'POST') {
                $this->verificarCsrf('configuracion_auditoria.php?tab=pendientes');
                // Vuelve a intentar registrar una venta resguardada. El modelo
                // garantiza que nunca se duplique; acá solo se deja el rastro,
                // haya resultado o no.
                if (Request::post('accion') === 'reintentar') {
                    require_once dirname(__DIR__, 2) . '/lib/auth.php';   // puede_ver_negocio()
                    $id = Request::entero('id');
                    $fila = VentaRevision::porId($id);
                    $error = null;
                    $venta = null;
                    try {
                        $venta = VentaRevision::reintentar($id, $usuario);
                    } catch (\RuntimeException $e) {
                        $error = $e->getMessage();
                    }
                    \registrar_auditoria(Database::pdo(), $usuario, 'ventas', 'reintentar_venta_revision', null,
                        'Reintentó registrar la venta en revisión #' . $id . ' (uuid ' . ($fila['uuid'] ?? '') . '): '
                        . ($venta ? 'quedó registrada como venta N° ' . $venta['folio'] : 'no se pudo. ' . $error),
                        null, 'venta_revision', $id, $fila['negocio_id'] ?? null);
                    \redirigir('configuracion_auditoria.php?tab=pendientes&' . ($venta
                        ? 'msg=registrada&folio=' . (int)$venta['folio']
                        : 'msg=no_registrada&detalle=' . urlencode((string)$error)));
                }
                // Venta de una caja ya cerrada: el administrador autoriza a
                // registrarla fuera de cierre (ver VentaFueraCierre).
                if (Request::post('accion') === 'regularizar') {
                    require_once dirname(__DIR__, 2) . '/lib/auth.php';   // puede_ver_negocio()
                    $id = Request::entero('id');
                    $fila = VentaRevision::porId($id);
                    $error = null;
                    $venta = null;
                    try {
                        $venta = VentaFueraCierre::regularizar($id, $usuario,
                            array_map('intval', (array)($_POST['omitir_stock'] ?? [])),
                            (string)Request::post('conciliacion'), (string)Request::post('nota'));
                    } catch (\RuntimeException $e) {
                        $error = $e->getMessage();
                    }
                    $guardada = $venta ? VentaRevision::porId($id) : null;
                    \registrar_auditoria(Database::pdo(), $usuario, 'ventas', 'regularizar_venta_fuera_cierre', null,
                        $venta
                            ? 'Registró fuera de cierre la venta N° ' . $venta['folio'] . ' por ' . \clp($venta['total'])
                              . ', vendida el ' . date('d-m-Y H:i', strtotime((string)$venta['fecha'])) . ' en la caja '
                              . ($fila['caja_nombre'] ?? '?') . ' por ' . ($fila['usuario_nombre'] ?? '?')
                            : 'No se pudo regularizar la venta en revisión #' . $id . ': ' . $error,
                        $venta ? 'Efectivo: ' . VentaFueraCierre::CONCILIACIONES[$guardada['conciliacion']]
                            . (trim((string)Request::post('nota')) !== '' ? '. Nota: ' . trim((string)Request::post('nota')) : '')
                            . ($guardada['inventario_omitido'] ? '. No se descontó del inventario (contado después de la venta): ' . $guardada['inventario_omitido'] : '')
                            : null,
                        $venta ? 'venta' : 'venta_revision', $venta ? (int)$venta['id'] : $id, $fila['negocio_id'] ?? null);
                    \redirigir('configuracion_auditoria.php?tab=pendientes&' . ($venta
                        ? 'msg=regularizada&folio=' . (int)$venta['folio'] . '&corte=' . (int)$guardada['fc_corte_id']
                        : 'msg=no_registrada&detalle=' . urlencode((string)$error)));
                }
                if (Request::post('accion') === 'revisada') {
                    $id = Request::entero('id');
                    $fila = VentaRevision::porId($id);
                    $ok = VentaRevision::marcarRevisada($id, (int)$usuario['id']);
                    if ($ok) {
                        \registrar_auditoria(Database::pdo(), $usuario, 'ventas', 'confirmar_diferencia_venta', null,
                            'Revisó la diferencia de la venta N° ' . ($fila['venta_folio'] ?? '?') . ': ' . ($fila['motivo'] ?? ''),
                            null, 'venta_revision', $id, $fila['negocio_id'] ?? null);
                    }
                    \redirigir('configuracion_auditoria.php?tab=pendientes&msg=' . ($ok ? 'revisada' : 'error'));
                }
                if (Request::post('accion') === 'descartar') {
                    $id = Request::entero('id');
                    $motivoSel = trim((string)Request::post('motivo_descarte'));
                    $otro = trim((string)Request::post('motivo_otro'));
                    $observaciones = trim((string)Request::post('observaciones'));
                    $motivoFinal = ($motivoSel === 'Otro' && $otro !== '') ? ('Otro: ' . $otro) : $motivoSel;

                    if ($motivoFinal === '') {
                        \redirigir('configuracion_auditoria.php?tab=pendientes&descartar=' . $id
                            . '&error=' . urlencode('Indica el motivo del descarte.'));
                    }
                    $fila = VentaRevision::porId($id);
                    $ok = $fila && VentaRevision::descartar($id, (int)$usuario['id'], $motivoFinal, $observaciones);
                    if ($ok) {
                        // Nunca modifica ventas/caja/inventario/fiados -- solo
                        // deja un rastro en Auditoría, igual que cualquier otra
                        // acción sensible del sistema.
                        \registrar_auditoria(Database::pdo(), $usuario, 'ventas', 'descartar_venta_revision',
                            null, 'Descartó la venta pendiente de revisión #' . $id
                            . ' (uuid ' . ($fila['uuid'] ?? '') . '): ' . $motivoFinal,
                            null, 'venta_revision', $id, $fila['negocio_id'] ?? null);
                        \redirigir('configuracion_auditoria.php?tab=pendientes&msg=descartada');
                    }
                    \redirigir('configuracion_auditoria.php?tab=pendientes&msg=error');
                }
                \redirigir('configuracion_auditoria.php?tab=pendientes');
            }

            $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : '';
            $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : '';
            if ($desde && $hasta && $desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }
            $estadoVr = Request::get('estado_vr');

            $filtrosVr = [
                'negocio' => Request::entero('negocio_vr'),
                'estado'  => in_array($estadoVr, ['pendiente', 'registrada', 'fuera_cierre', 'revisada', 'descartada'], true) ? $estadoVr : '',
                'desde'   => $desde,
                'hasta'   => $hasta,
            ];
            $paginaVr = max(1, Request::entero('p', 1));
            $porPagVr = 20;
            $totalVr = VentaRevision::contarListado($filtrosVr);
            $paginasVr = max(1, (int)ceil($totalVr / $porPagVr));
            $paginaVr = min($paginaVr, $paginasVr);
            $filasVr = VentaRevision::listado($filtrosVr, $paginaVr, $porPagVr);
            $negociosVr = VentaRevision::negociosUsados();

            // "Ver detalle"/"Descartar" abren su modal ya pre-cargado si se
            // llega con ?ver=ID o ?descartar=ID (mismo patrón sin JS que ya
            // usa proveedores/ficha.php con ?editar_rep=ID).
            $verId = Request::entero('ver');
            $detalleVr = $verId ? VentaRevision::porId($verId) : null;
            $descartarId = Request::entero('descartar');
            $descartarVr = $descartarId ? VentaRevision::porId($descartarId) : null;
            $errorDescarte = Request::get('error');
            $reintentarId = Request::entero('reintentar');
            $reintentarVr = $reintentarId ? VentaRevision::porId($reintentarId) : null;
            $regularizarId = Request::entero('regularizar');
            $regularizarVr = $regularizarId ? VentaRevision::porId($regularizarId) : null;
            $regularizarInfo = null;
            if ($regularizarVr && $regularizarVr['estado'] === 'pendiente' && $regularizarVr['tipo'] === 'bloqueada') {
                require_once dirname(__DIR__, 2) . '/lib/auth.php';
                $regularizarInfo = VentaFueraCierre::preparar($regularizarVr);
            }

            View::render('configuracion/auditoria', compact(
                'usuario', 'tab', 'pendientesCount', 'filtrosVr', 'paginaVr', 'porPagVr',
                'totalVr', 'paginasVr', 'filasVr', 'negociosVr', 'detalleVr', 'descartarVr', 'errorDescarte', 'reintentarVr',
                'regularizarVr', 'regularizarInfo'
            ));
            return;
        }

        $desde = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde'] ?? '') ? $_GET['desde'] : '';
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta'] ?? '') ? $_GET['hasta'] : '';
        if ($desde && $hasta && $desde > $hasta) { [$desde, $hasta] = [$hasta, $desde]; }

        $filtros = [
            'q'       => Request::get('q'),
            'modulo'  => Request::get('modulo'),
            'usuario' => Request::entero('usuario'),
            'negocio' => Request::get('negocio'),
            'desde'   => $desde,
            'hasta'   => $hasta,
        ];

        $pagina = max(1, Request::entero('p', 1));
        $porPag = 40;

        $total = Auditoria::contar($filtros);
        $paginas = max(1, (int)ceil($total / $porPag));
        $pagina = min($pagina, $paginas);

        $filas = Auditoria::listar($filtros, $pagina, $porPag);
        $modulos = Auditoria::modulosUsados();
        $autores = Auditoria::autores();
        $negocios = Auditoria::negociosUsados();

        View::render('configuracion/auditoria', compact(
            'usuario', 'filtros', 'pagina', 'porPag', 'total', 'paginas', 'filas', 'modulos', 'autores', 'negocios',
            'tab', 'pendientesCount'
        ));
    }

    /**
     * Administración de dispositivos autorizados a marcar asistencia (Fase 6
     * del módulo Asistencia -- ver dispositivos_autorizados en lib/esquema.sql).
     * El token nuevo se muestra UNA sola vez, justo tras crearlo, vía
     * Session::flash() (mismo mecanismo que ya usa $error en Caja): si se
     * recarga la pantalla, desaparece -- es la garantía de que nunca queda
     * en texto plano en ningún otro lado.
     */
    public function dispositivos(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('configuracion');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $pdo = Database::pdo();

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('configuracion_dispositivos.php');
            $accion = Request::post('accion');

            if ($accion === 'crear') {
                $negocioId = Request::entero('negocio_id');
                $nombre = trim((string)Request::post('nombre'));
                $negocios = Database::todos("SELECT id FROM negocios WHERE activo = 1");
                if ($nombre === '' || !in_array($negocioId, array_column($negocios, 'id'), true)) {
                    \redirigir('configuracion_dispositivos.php?msg=error&detalle=' . urlencode('Indica un nombre y un negocio válido.'));
                }
                $creado = DispositivoAutorizado::crear($negocioId, $nombre, (int)$usuario['id']);
                \registrar_auditoria($pdo, $usuario, 'configuracion', 'crear_dispositivo', null,
                    'Autorizó el dispositivo "' . $nombre . '" para marcar asistencia', null,
                    'dispositivo_autorizado', $creado['id'], $negocioId);
                Session::flash('dispositivo_token_nuevo', $creado['token']);
                Session::flash('dispositivo_nombre_nuevo', $nombre);
                \redirigir('configuracion_dispositivos.php?msg=creado');
            }

            if ($accion === 'revocar' || $accion === 'reactivar') {
                $id = Request::entero('id');
                if ($accion === 'revocar') {
                    DispositivoAutorizado::revocar($id);
                } else {
                    DispositivoAutorizado::reactivar($id);
                }
                \registrar_auditoria($pdo, $usuario, 'configuracion', $accion . '_dispositivo', null,
                    ($accion === 'revocar' ? 'Revocó' : 'Reactivó') . ' el acceso del dispositivo #' . $id, null,
                    'dispositivo_autorizado', $id);
                \redirigir('configuracion_dispositivos.php?msg=ok');
            }
            \redirigir('configuracion_dispositivos.php');
        }

        $dispositivos = DispositivoAutorizado::listado();
        $negociosTodos = Database::todos("SELECT id, nombre FROM negocios WHERE activo = 1 ORDER BY nombre");
        $tokenNuevo = Session::flash('dispositivo_token_nuevo');
        $nombreNuevo = Session::flash('dispositivo_nombre_nuevo');
        $msg = Request::get('msg');
        $detalleMsg = Request::get('detalle');

        View::render('configuracion/dispositivos', compact(
            'usuario', 'dispositivos', 'negociosTodos', 'tokenNuevo', 'nombreNuevo', 'msg', 'detalleMsg'
        ));
    }

    /** "MySQL 8.0.30" / "MariaDB 10.4.32", tal como lo reporta el propio motor. */
    private function motorBd(PDO $pdo): string
    {
        $version = (string)$pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        $motor = stripos($version, 'mariadb') !== false ? 'MariaDB' : 'MySQL';
        return trim($motor . ' ' . preg_replace('/-.*$/', '', $version));
    }

    /** Suma data_length+index_length de todas las tablas de la BD actual, en bytes. */
    private function tamanoBaseDeDatos(PDO $pdo, string $nombreBd): ?int
    {
        if ($nombreBd === '') return null;
        $st = $pdo->prepare(
            'SELECT SUM(data_length + index_length) AS bytes
               FROM information_schema.TABLES WHERE table_schema = ?'
        );
        $st->execute([$nombreBd]);
        $bytes = $st->fetchColumn();
        return $bytes !== null ? (int)$bytes : null;
    }

    /** Tamaño total de una carpeta (recursivo), en bytes. Null si no existe. */
    private function tamanoCarpeta(string $carpeta): ?int
    {
        if ($carpeta === '' || !is_dir($carpeta)) return null;
        $total = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($carpeta, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $archivo) {
            if ($archivo->isFile()) {
                $total += $archivo->getSize();
            }
        }
        return $total;
    }
}
