<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use App\Models\Gasto;
use App\Models\Home;
use App\Models\Negocio;
use App\Models\NegocioMercadoPago;

/**
 * Negocios (almacenes): perfil y el panel de análisis.
 *   negocios.php                  -> index()       (listado, solo admin)
 *   negocio_form.php[?id=N]       -> formulario()   (crear/editar, solo admin)
 *   negocio_panel.php?id=N        -> panel()        (análisis, cualquier rol
 *                                     con acceso a ese negocio — no es "solo admin")
 */
final class NegociosController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('negocios');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        $negocios = Negocio::listadoConConteos();

        View::render('negocios/index', compact('usuario', 'negocios'));
    }

    public function formulario(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('negocios');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        $id = Request::entero('id');
        $colorSugerido = Negocio::colorSugerido();
        $negocio = [
            'nombre' => '', 'rut' => '', 'telefono' => '',
            'direccion' => '', 'correo' => '', 'activo' => 1, 'color' => $colorSugerido,
        ];
        if ($id) {
            $negocio = Negocio::porId($id);
            if (!$negocio) \redirigir('negocios.php');
            if (!$negocio['color']) $negocio['color'] = $colorSugerido;
        }

        $error = '';
        if (Request::metodo() === 'POST') {
            // Submits aparte del formulario de Mercado Pago (ver más abajo):
            // tienen su propio "accion" oculto; el formulario principal de
            // "Guardar" no manda ese campo, así que esta rama nunca lo toca.
            $accionMp = (string)Request::post('accion');
            if ($id && in_array($accionMp, ['probar_mp', 'guardar_mp_token', 'activar_mp', 'desactivar_mp', 'guardar_mp_ventana'], true)) {
                $this->verificarCsrf('negocio_form.php?id=' . $id);
                $this->mercadoPagoPost($usuario, $id, $accionMp); // siempre redirige, no vuelve
            }

            $this->verificarCsrf($id ? 'negocio_form.php?id=' . $id : 'negocio_form.php');

            $color = Request::post('color');
            if (!in_array($color, Negocio::PALETA, true)) $color = $colorSugerido;

            $datos = [
                'nombre' => Request::post('nombre'),
                'rut' => Request::post('rut'),
                'telefono' => Request::post('telefono'),
                'direccion' => Request::post('direccion'),
                'correo' => Request::post('correo'),
                'activo' => isset($_POST['activo']) ? 1 : 0,
                'color' => $color,
            ];
            if ($datos['nombre'] === '') {
                $error = 'El nombre del negocio es obligatorio.';
                $negocio = array_merge($negocio, $datos);
            } else {
                require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                if ($id) {
                    $detalle = \cambios_json($negocio, $datos, ['nombre', 'rut', 'telefono', 'direccion', 'correo', 'activo', 'color']);
                    $cambios = $detalle ? array_keys(json_decode($detalle, true)) : [];
                    if ($cambios === ['activo']) {
                        $accionAud = $datos['activo'] ? 'activar_negocio' : 'desactivar_negocio';
                        $descAud = ($datos['activo'] ? 'Activó' : 'Desactivó') . ' el negocio ' . $datos['nombre'];
                    } else {
                        $accionAud = 'editar_negocio';
                        $descAud = 'Editó los datos del negocio ' . $datos['nombre'];
                    }
                    Negocio::actualizar($id, $datos);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'negocios', $accionAud, null,
                        $descAud, $detalle, 'negocio', $id, $id);
                } else {
                    $nuevoId = Negocio::crear($datos);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'negocios', 'crear_negocio', null,
                        'Creó el negocio ' . $datos['nombre'], null, 'negocio', $nuevoId, $nuevoId);
                }
                \redirigir('negocios.php');
            }
        }

        $titulo = $id ? 'Editar negocio' : 'Crear negocio';
        // Verificación de transferencias (Mercado Pago): solo tiene sentido
        // una vez que el negocio ya existe (necesita su negocio_id).
        $mp = $id ? NegocioMercadoPago::estado($id) : null;
        $msgMp = Request::get('msg_mp');
        $detalleMp = Request::get('detalle_mp');

        View::render('negocios/formulario', compact('usuario', 'id', 'negocio', 'error', 'titulo', 'mp', 'msgMp', 'detalleMp'));
    }

    /** Submits del panel "Verificación de transferencias (Mercado Pago)" -- siempre termina en \redirigir(), nunca vuelve. */
    private function mercadoPagoPost(array $usuario, int $negocioId, string $accion): void
    {
        require_once dirname(__DIR__, 2) . '/lib/mercadopago.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $config = \cargar_config();
        $pdo = Database::pdo();
        $volver = 'negocio_form.php?id=' . $negocioId;

        if ($accion === 'activar_mp' || $accion === 'desactivar_mp') {
            $activar = $accion === 'activar_mp';
            if ($activar && !NegocioMercadoPago::estado($negocioId)['tiene_token']) {
                \redirigir($volver . '&msg_mp=error&detalle_mp=' . urlencode('Primero guarda y prueba un Access Token.'));
            }
            NegocioMercadoPago::setActivado($negocioId, $activar, (int)$usuario['id']);
            \registrar_auditoria($pdo, $usuario, 'negocios', $activar ? 'activar_mp' : 'desactivar_mp', null,
                ($activar ? 'Activó' : 'Desactivó') . ' la verificación de transferencias (Mercado Pago)',
                null, 'negocio', $negocioId, $negocioId);
            \redirigir($volver . '&msg_mp=ok');
        }

        if ($accion === 'guardar_mp_ventana') {
            $minutos = (int)Request::post('ventana_minutos');
            if ($minutos < 1 || $minutos > 60) {
                \redirigir($volver . '&msg_mp=error&detalle_mp=' . urlencode('La ventana debe ser entre 1 y 60 minutos.'));
            }
            NegocioMercadoPago::guardarVentana($negocioId, $minutos, (int)$usuario['id']);
            \registrar_auditoria($pdo, $usuario, 'negocios', 'guardar_ventana_mp', null,
                'Cambió la ventana de búsqueda de transferencias a ' . $minutos . ' minuto(s)',
                null, 'negocio', $negocioId, $negocioId);
            \redirigir($volver . '&msg_mp=ok');
        }

        if ($accion === 'probar_mp') {
            $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
            if (!$token) {
                \redirigir($volver . '&msg_mp=error&detalle_mp=' . urlencode('No hay ningún Access Token guardado.'));
            }
            $resultado = \mp_probar_conexion($token);
            NegocioMercadoPago::registrarPrueba($negocioId, $resultado['ok'], $resultado['detalle']);
            \registrar_auditoria($pdo, $usuario, 'negocios', 'probar_conexion_mp', null,
                'Probó la conexión con Mercado Pago: ' . ($resultado['ok'] ? 'OK' : 'falló'),
                null, 'negocio', $negocioId, $negocioId);
            \redirigir($volver . '&msg_mp=' . ($resultado['ok'] ? 'prueba_ok' : 'prueba_error')
                . '&detalle_mp=' . urlencode($resultado['detalle']));
        }

        if ($accion === 'guardar_mp_token') {
            $tokenNuevo = trim((string)Request::post('mp_token_nuevo'));
            if ($tokenNuevo === '') {
                \redirigir($volver . '&msg_mp=error&detalle_mp=' . urlencode('Pega el Access Token primero.'));
            }
            // Validar ANTES de reemplazar (igual criterio que la clave de IA
            // -- ver Configuracion::guardarApiKey()): si la prueba falla, el
            // token anterior sigue intacto y activo.
            $resultado = \mp_probar_conexion($tokenNuevo);
            if (!$resultado['ok']) {
                NegocioMercadoPago::registrarPrueba($negocioId, false, $resultado['detalle']);
                \registrar_auditoria($pdo, $usuario, 'negocios', 'reemplazar_token_mp_fallo', null,
                    'Intentó reemplazar el Access Token de Mercado Pago, la prueba de conexión falló (token anterior sin cambios)',
                    null, 'negocio', $negocioId, $negocioId);
                \redirigir($volver . '&msg_mp=token_error&detalle_mp=' . urlencode($resultado['detalle']));
            }
            try {
                NegocioMercadoPago::guardarToken($negocioId, $tokenNuevo, $config, (int)$usuario['id']);
            } catch (\RuntimeException $e) {
                \redirigir($volver . '&msg_mp=error&detalle_mp=' . urlencode($e->getMessage()));
            }
            NegocioMercadoPago::registrarPrueba($negocioId, true, $resultado['detalle']);
            \registrar_auditoria($pdo, $usuario, 'negocios', 'reemplazar_token_mp', null,
                'Reemplazó el Access Token de Mercado Pago (validado antes de guardar)',
                null, 'negocio', $negocioId, $negocioId);
            \redirigir($volver . '&msg_mp=token_ok');
        }

        \redirigir($volver); // accion desconocida: no hace nada, vuelve sin más
    }

    public function panel(array $parametros = []): void
    {
        $usuario = $this->exigirSesion();
        require_once dirname(__DIR__, 2) . '/lib/auth.php'; // puede(), puede_ver_negocio()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';   // clp(), icono(), fecha_dmy()

        $id = Request::entero('id');
        if (!$id || !\puede_ver_negocio($usuario, $id)) {
            \redirigir('home.php');
        }
        $negocio = Negocio::porId($id);
        if (!$negocio) {
            \redirigir('home.php');
        }

        $verIngresos = \puede($usuario, 'ingresos');
        $verFacturas = \puede($usuario, 'facturas');
        $verGastos = \puede($usuario, 'gastos');
        $verFiados = \puede($usuario, 'fiados');

        $hoy = date('Y-m-d');
        $fDesde = Request::get('desde') ?: date('Y-m-01');
        $fHasta = Request::get('hasta') ?: $hoy;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDesde)) $fDesde = date('Y-m-01');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fHasta)) $fHasta = $hoy;
        $inicioMesAnt = date('Y-m-01', strtotime('first day of last month'));
        $finMesAnt = date('Y-m-t', strtotime('last day of last month'));

        $ventas = ['total' => 0, 'efectivo' => 0, 'tarjeta' => 0, 'transferencia' => 0,
                   'credito' => 0, 'vales' => 0, 'salidas' => 0, 'nventas' => 0];
        $porDia = []; $porDepto = [];
        if ($verIngresos) {
            $ventas = Negocio::ventasResumen($id, $fDesde, $fHasta);
            $porDia = Home::ventasPorDia([$id], $fDesde, $fHasta);
            $porDepto = Negocio::ventasPorDepartamento($id, $fDesde, $fHasta);
        }

        $compras = 0.0; $nFacturas = 0; $topComprados = [];
        if ($verFacturas) {
            $mapaCompras = Home::comprasPorNegocio([$id], $fDesde, $fHasta);
            $compras = $mapaCompras[$id]['m'] ?? 0.0;
            $nFacturas = $mapaCompras[$id]['n'] ?? 0;
            $topComprados = Negocio::topComprados($id, $fDesde, $fHasta);
        }

        $gastosTotal = 0.0; $gastosCat = [];
        if ($verGastos) {
            $gastosTotal = Gasto::totalPeriodo([$id], $fDesde, $fHasta);
            $gastosCat = Gasto::porCategoria([$id], $fDesde, $fHasta);
        }

        $deuda = $verFiados ? Negocio::deudaVigente($id) : 0.0;

        $balance = $ventas['total'] - $compras - $gastosTotal;

        $hero = null;
        if ($verIngresos && $verGastos) {
            $hero = ['titulo' => 'Resultado del período', 'valor' => \clp($balance) ?: '$0',
                     'signo' => $balance >= 0 ? '+ ' : '− ',
                     'color' => $balance >= 0 ? 'valor-verde' : 'valor-rojo',
                     'sub' => 'ventas − compras − gastos'];
        } elseif ($verIngresos) {
            $hero = ['titulo' => 'Ventas del período', 'valor' => \clp($ventas['total']) ?: '$0',
                     'signo' => '', 'color' => 'valor-azul', 'sub' => $ventas['nventas'] . ' venta(s)'];
        } elseif ($verGastos) {
            $hero = ['titulo' => 'Gastos del período', 'valor' => \clp($gastosTotal) ?: '$0',
                     'signo' => '', 'color' => 'valor-rojo', 'sub' => 'total gastado'];
        }
        if ($hero && abs($balance) === 0.0) $hero['signo'] = '';

        $kpis = [];
        if ($verIngresos) $kpis[] = ['Ventas', \clp($ventas['total']) ?: '$0', 'valor-azul', 'k-azul', 'ingresos'];
        if ($verFacturas) $kpis[] = ['Compras', \clp($compras) ?: '$0', 'valor-naranjo', 'k-naranjo', 'facturas'];
        if ($verGastos) $kpis[] = ['Gastos', \clp($gastosTotal) ?: '$0', 'valor-rojo', 'k-rojo', 'gastos'];
        if ($verIngresos && $verGastos) $kpis[] = ['Balance', \clp($balance) ?: '$0', $balance >= 0 ? 'valor-verde' : 'valor-rojo', $balance >= 0 ? 'k-verde' : 'k-rojo', 'ingresos'];
        if ($verFiados) $kpis[] = ['Por cobrar', \clp($deuda) ?: '$0', $deuda > 0 ? 'valor-rojo' : '', 'k-morado', 'fiados'];
        if ($verIngresos) $kpis[] = ['N° de ventas', number_format($ventas['nventas'], 0, ',', '.'), '', 'k-gris', 'reloj'];

        $esEsteMes = ($fDesde === date('Y-m-01') && $fHasta === $hoy);
        $esMesAnt = ($fDesde === $inicioMesAnt && $fHasta === $finMesAnt);
        $esPersonalizado = !$esEsteMes && !$esMesAnt;

        $metodos = [];
        if ($verIngresos) {
            foreach ([['Efectivo', $ventas['efectivo']], ['Tarjeta', $ventas['tarjeta']],
                      ['Transferencia', $ventas['transferencia']], ['Crédito', $ventas['credito']],
                      ['Vales', $ventas['vales']]] as $m) {
                if ($m[1] > 0) $metodos[] = $m;
            }
        }

        View::render('negocios/panel', compact(
            'usuario', 'id', 'negocio', 'verIngresos', 'verFacturas', 'verGastos', 'verFiados',
            'fDesde', 'fHasta', 'inicioMesAnt', 'finMesAnt', 'ventas', 'porDia', 'porDepto',
            'compras', 'topComprados', 'gastosTotal', 'gastosCat', 'hero', 'kpis',
            'esEsteMes', 'esMesAnt', 'esPersonalizado', 'metodos'
        ));
    }
}
