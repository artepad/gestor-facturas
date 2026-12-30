<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\CajaTerminalPredeterminada;
use App\Models\Gasto;
use App\Models\Home;
use App\Models\MpPointTerminal;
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
    /** Las opciones fijas de "Abrir caja" (caja/index.php): este sistema no tiene una tabla de cajas. */
    private const CAJAS = ['Principal', 'Secundaria', 'Express'];

    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('negocios');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        $negocios = array_map($this->resumenDe(...), Negocio::listadoConfiguracion());

        View::render('negocios/index', compact('usuario', 'negocios'));
    }

    /**
     * Traduce la configuración guardada de un negocio a lo que muestra su
     * tarjeta en negocios.php (solo consulta). Un cobro por máquina se da por
     * "Activado" recién cuando de verdad puede funcionar: interruptor + cuenta
     * configurada + una máquina habilitada (mismas condiciones que
     * PosController) y en modo PDV (sin él la máquina no recibe cobros).
     */
    private function resumenDe(array $n): array
    {
        $fecha = fn(?string $f): string => $f ? \fecha_dmy(substr($f, 0, 10)) : '';
        $token = (bool)$n['tiene_token'];

        // "Configurada" y no "Conectada": es el resultado de la última prueba
        // guardada, esta pantalla nunca consulta a Mercado Pago.
        if (!$token) {
            $conexion = ['gris', 'Sin configurar', 'Agrega las credenciales en Editar'];
        } elseif ($n['ultima_prueba_ok'] === null) {
            $conexion = ['aviso', 'Sin verificar', 'Tiene credenciales, falta probarlas'];
        } elseif (!$n['ultima_prueba_ok']) {
            $conexion = ['mal', 'Con problemas', 'Falló la prueba del ' . $fecha($n['ultima_prueba_en'])];
        } else {
            $conexion = ['ok', 'Configurada', 'Prueba correcta: ' . $fecha($n['ultima_prueba_en'])];
        }

        $maquinas = [];
        $nombres = [];
        $habilitadas = $enPdv = 0;
        foreach ($n['terminales'] as $t) {
            $modo = (string)($t['operating_mode'] ?? '');
            $habilitada = (bool)$t['habilitada'];
            $serie = explode('__', (string)$t['terminal_id'], 2)[1] ?? '';
            $nombres[$t['terminal_id']] = MpPointTerminal::nombreMostrar($t) . ($habilitada ? '' : ' (deshabilitada)');
            $habilitadas += (int)$habilitada;
            $enPdv += (int)($habilitada && $modo === 'PDV');
            $maquinas[] = [
                'nombre' => MpPointTerminal::nombreMostrar($t),
                'detalle' => !$habilitada ? 'Deshabilitada' : ($serie !== '' ? 'Serie …' . substr($serie, -6) : ''),
                'modo' => $modo !== '' ? $modo : 'Modo desconocido',
                'tono' => !$habilitada ? 'gris' : ($modo === 'PDV' ? 'azul' : 'aviso'),
            ];
        }

        // Cada cobro: [marca (si|no|ojo), texto].
        $porMaquina = fn(bool $activado): array => match (true) {
            !$activado    => ['no', 'Desactivado'],
            !$token       => ['ojo', 'Falta configurar la cuenta'],
            !$habilitadas => ['ojo', 'Falta habilitar una máquina'],
            !$enPdv       => ['ojo', 'Falta una máquina en PDV'],
            default       => ['si', 'Activado'],
        };
        $tarjeta = $porMaquina((bool)$n['point_tarjeta']);
        $efectivo = $porMaquina((bool)$n['point_efectivo']);
        $seUsa = $token && $habilitadas && ($n['point_tarjeta'] || $n['point_efectivo']);
        $ajuste = fn(bool $activado, string $si, string $no): array =>
            !$seUsa ? ['no', 'No se usa'] : ($activado ? ['si', $si] : ['no', $no]);

        $cajas = [];
        $todas = array_merge(self::CAJAS, array_keys($n['predeterminadas']), $n['cajas_abiertas']);
        foreach (array_unique(array_map('strval', $todas)) as $caja) {
            $cajas[] = [
                'nombre' => $caja !== '' ? $caja : 'Sin nombre',
                'abierta' => in_array($caja, array_map('strval', $n['cajas_abiertas']), true),
                'maquina' => !$maquinas ? 'Sin máquina'
                    : ($nombres[$n['predeterminadas'][$caja] ?? ''] ?? 'Máquina a elección'),
            ];
        }

        // Un negocio inactivo no cobra: no hay nada que apurar.
        $porRevisar = !$n['activo'] ? 0
            : (int)in_array($conexion[0], ['aviso', 'mal'], true) + (int)($tarjeta[0] === 'ojo' || $efectivo[0] === 'ojo');
        $transferencias = $token && $n['transferencias'];
        $minutos = (int)$n['ventana_minutos'];

        return [
            'id' => (int)$n['id'],
            'nombre' => (string)$n['nombre'],
            'rut' => (string)$n['rut'],
            'contacto' => ['direccion' => (string)$n['direccion'], 'telefono' => (string)$n['telefono'], 'correo' => (string)$n['correo']],
            'activo' => (bool)$n['activo'],
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)$n['color']) ? $n['color'] : \color_por_id((int)$n['id']),
            'facturas' => $n['n_facturas'],
            'cajas' => $cajas,
            'cajas_abiertas' => count(array_filter($cajas, fn($c) => $c['abierta'])),
            'maquinas' => $maquinas,
            'habilitadas' => $habilitadas,
            'en_pdv' => $enPdv,
            'conexion' => $conexion,
            'transferencias' => $transferencias,
            'cobros' => [
                'Tarjeta por máquina' => $tarjeta,
                'Efectivo por máquina' => $efectivo,
                'IVA Afecta/Exenta' => $ajuste((bool)$n['point_iva'], 'Se elige al cobrar', 'Siempre Afecta'),
                'Comprobante vendedor' => $ajuste((bool)$n['point_impresion'], 'Se imprime solo', 'No se imprime'),
            ],
            'otros' => [
                'Busca transferencias' => !$transferencias ? 'No se usa'
                    : $minutos . ($minutos === 1 ? ' minuto atrás' : ' minutos atrás'),
                'Avisos de pago' => $n['tiene_webhook'] ? 'Configurados' : 'Sin configurar',
                'Control de inventario' => $n['control_stock'] ? 'Activado' : 'Desactivado',
                'Vendedoras con acceso' => (string)($n['n_vendedoras'] ?: 'Ninguna'),
                'Equipos de asistencia' => (string)($n['n_equipos'] ?: 'Ninguno'),
                'Negocio creado' => $fecha($n['creado_en']),
            ],
            'por_revisar' => $porRevisar,
        ];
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
            $volver = $id ? 'negocio_form.php?id=' . $id : 'negocio_form.php';
            if ($this->esFetch() && !Session::csrfValido(Request::post('_token'))) {
                \responder_json(['ok' => false, 'tipo' => 'error',
                    'mensaje' => 'La página estuvo abierta demasiado tiempo. Recárgala e inténtalo de nuevo.'], 403);
            }
            $this->verificarCsrf($volver);

            if ($id) {
                // Los dos terminan siempre la respuesta (JSON o redirección).
                if (Request::post('accion') === 'guardar_cambios') {
                    $this->guardarCambios($usuario, $id, $negocio);
                }
                $this->accionMercadoPago($usuario, $id, Request::post('accion'));
            }

            $color = Request::post('color');
            if (!in_array($color, Negocio::PALETA, true)) $color = $colorSugerido;
            $datos = [
                'nombre' => Request::post('nombre'),
                'rut' => Request::post('rut'),
                'telefono' => Request::post('telefono'),
                'direccion' => Request::post('direccion'),
                'correo' => Request::post('correo'),
                'activo' => Request::post('activo') === '1' ? 1 : 0,
                'color' => $color,
            ];
            if ($datos['nombre'] === '') {
                $error = 'El nombre del negocio es obligatorio.';
                $negocio = array_merge($negocio, $datos);
            } else {
                require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                $nuevoId = Negocio::crear($datos);
                \registrar_auditoria(Database::pdo(), $usuario, 'negocios', 'crear_negocio', null,
                    'Creó el negocio ' . $datos['nombre'], null, 'negocio', $nuevoId, $nuevoId);
                \redirigir('negocios.php');
            }
        }

        $titulo = $id ? 'Editar negocio' : 'Crear negocio';
        // Mercado Pago solo tiene sentido una vez que el negocio ya existe
        // (necesita su negocio_id).
        $mp = $id ? NegocioMercadoPago::estado($id) : null;
        $point = $id ? NegocioMercadoPago::estadoPoint($id) : null;
        $terminales = $id ? MpPointTerminal::listar($id) : [];
        $cajas = $id ? $this->cajasDe($id) : [];
        $flashExito = Session::flash('exito');
        $flashError = $error !== '' ? $error : Session::flash('error');

        View::render('negocios/formulario', compact(
            'usuario', 'id', 'negocio', 'titulo', 'mp', 'point', 'terminales', 'cajas',
            'flashExito', 'flashError'
        ));
    }

    /** La ficha manda sus acciones con fetch() y espera JSON; sin JavaScript llega un POST normal. */
    private function esFetch(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    }

    /**
     * Cierra una acción de la ficha: JSON si la pidió fetch(), o mensaje flash
     * + redirección si no. $tipo: 'ok' | 'error' | 'aviso' (los mismos de
     * .aviso-flash).
     */
    private function terminarAccion(int $negocioId, string $tipo, string $mensaje, ?string $campo = null): never
    {
        if ($this->esFetch()) {
            \responder_json(['ok' => $tipo !== 'error', 'tipo' => $tipo, 'mensaje' => $mensaje, 'campo' => $campo],
                $tipo === 'error' ? 422 : 200);
        }
        Session::flash($tipo === 'error' ? 'error' : 'exito', $mensaje);
        \redirigir('negocio_form.php?id=' . $negocioId);
    }

    /**
     * Cajas a las que se les puede asignar una máquina: las 3 opciones fijas
     * de "Abrir caja" (caja/index.php -- no hay una tabla de cajas en este
     * sistema) más cualquier otro nombre ya configurado. La clave es la que
     * viaja en el formulario: el nombre es texto libre y no sirve como nombre
     * de campo, y así además el servidor solo acepta cajas que él mismo listó.
     *
     * @return array<string, array{caja: string, terminal_id: ?string}>
     */
    private function cajasDe(int $negocioId): array
    {
        $actuales = array_column(CajaTerminalPredeterminada::listar($negocioId), 'terminal_id', 'caja');
        $cajas = [];
        foreach (array_unique(array_merge(self::CAJAS, array_keys($actuales))) as $caja) {
            $cajas['c' . substr(md5((string)$caja), 0, 12)] = [
                'caja' => (string)$caja, 'terminal_id' => $actuales[$caja] ?? null,
            ];
        }
        return $cajas;
    }

    /**
     * Botón único "Guardar cambios" de la ficha: datos del negocio +
     * interruptores + máquinas + predeterminadas. El navegador manda SOLO lo
     * que cambió, así que un campo ausente significa "no tocar". Primero se
     * valida todo y recién después se escribe, en una transacción: nunca
     * queda guardada la mitad. Cada cambio deja su propia línea de auditoría,
     * con las mismas acciones que cuando cada uno tenía su botón.
     */
    private function guardarCambios(array $usuario, int $id, array $negocio): never
    {
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $usuarioId = (int)$usuario['id'];
        $mp = NegocioMercadoPago::estado($id);
        $point = NegocioMercadoPago::estadoPoint($id);
        $pendientes = []; // [callable que guarda, acción, descripción, detalle]

        // ----- Datos del negocio -----
        $campos = ['nombre', 'rut', 'telefono', 'direccion', 'correo', 'activo', 'color'];
        $datos = array_intersect_key($negocio, array_flip($campos));
        foreach (['nombre', 'rut', 'telefono', 'direccion', 'correo'] as $c) {
            if (isset($_POST[$c])) $datos[$c] = Request::post($c);
        }
        if (isset($_POST['activo'])) $datos['activo'] = Request::post('activo') === '1' ? 1 : 0;
        if (in_array(Request::post('color'), Negocio::PALETA, true)) $datos['color'] = Request::post('color');
        if ($datos['nombre'] === '') {
            $this->terminarAccion($id, 'error', 'El nombre del negocio es obligatorio.', 'nombre');
        }
        $distintos = array_values(array_filter($campos, fn($c) => (string)$datos[$c] !== (string)$negocio[$c]));
        if ($distintos) {
            $soloActivo = $distintos === ['activo'];
            $pendientes[] = [
                fn() => Negocio::actualizar($id, $datos),
                $soloActivo ? ($datos['activo'] ? 'activar_negocio' : 'desactivar_negocio') : 'editar_negocio',
                $soloActivo
                    ? ($datos['activo'] ? 'Activó' : 'Desactivó') . ' el negocio ' . $datos['nombre']
                    : 'Editó los datos del negocio ' . $datos['nombre'],
                \cambios_json($negocio, $datos, $campos),
            ];
        }

        // ----- Interruptores: campo => [valor actual, exige token, método, acción, texto] -----
        $interruptores = [
            'mp_activado' => [$mp['activado'], true, 'setActivado', 'mp', 'la verificación de transferencias (Mercado Pago)'],
            'point_activado' => [$point['activado'], true, 'setActivadoPoint', 'point', 'el cobro con tarjeta por Mercado Pago Point'],
            'point_cash' => [$point['cash_activado'], true, 'setActivadoPointCash', 'point_cash', 'el cobro en efectivo por Mercado Pago Point'],
            'point_iva' => [$point['iva_seleccionable'], false, 'setIvaSeleccionable', 'point_iva', 'el selector de Afecta/Exenta en Ventas'],
            'point_print' => [$point['print_automatico'], false, 'setPrintAutomatico', 'point_print', 'la impresión automática del comprobante del vendedor en Point'],
        ];
        foreach ($interruptores as $campo => [$actual, $exigeToken, $metodo, $accion, $texto]) {
            if (!isset($_POST[$campo])) continue;
            $nuevo = Request::post($campo) === '1';
            if ($nuevo === $actual) continue;
            if ($nuevo && $exigeToken && !$mp['tiene_token']) {
                $this->terminarAccion($id, 'error', 'Primero conecta la cuenta de Mercado Pago con un Access Token.', $campo);
            }
            $pendientes[] = [
                fn() => NegocioMercadoPago::$metodo($id, $nuevo, $usuarioId),
                ($nuevo ? 'activar_' : 'desactivar_') . $accion,
                ($nuevo ? 'Activó ' : 'Desactivó ') . $texto, null,
            ];
        }

        // ----- Ventana de búsqueda de transferencias -----
        if (isset($_POST['ventana_minutos'])) {
            $minutos = (int)Request::post('ventana_minutos');
            if ($minutos < 1 || $minutos > 60) {
                $this->terminarAccion($id, 'error', 'La ventana de búsqueda debe ser entre 1 y 60 minutos.', 'ventana_minutos');
            }
            if ($minutos !== $mp['ventana_minutos']) {
                $pendientes[] = [
                    fn() => NegocioMercadoPago::guardarVentana($id, $minutos, $usuarioId), 'guardar_ventana_mp',
                    'Cambió la ventana de búsqueda de transferencias a ' . $minutos . ' minuto(s)', null,
                ];
            }
        }

        // ----- Máquinas: nombre y habilitada (la clave es el id local, siempre de ESTE negocio) -----
        $terminales = array_column(MpPointTerminal::listar($id), null, 'id');
        $enviadas = is_array($_POST['terminales'] ?? null) ? $_POST['terminales'] : [];
        foreach ($enviadas as $terminalPk => $cambio) {
            $t = $terminales[$terminalPk] ?? null;
            if (!$t || !is_array($cambio)) {
                $this->terminarAccion($id, 'error', 'Una de las máquinas ya no existe. Recarga la página.');
            }
            if (isset($cambio['nombre']) && is_string($cambio['nombre'])) {
                $nombre = mb_substr(trim($cambio['nombre']), 0, 60);
                if ($nombre !== (string)$t['nombre_personalizado']) {
                    $pendientes[] = [
                        fn() => MpPointTerminal::setNombre($id, $t['terminal_id'], $nombre),
                        'renombrar_terminal_point', 'Renombró una máquina Point a "' . $nombre . '"', null,
                    ];
                }
            }
            if (isset($cambio['habilitada'])) {
                $habilitar = $cambio['habilitada'] === '1';
                if ($habilitar !== (bool)$t['habilitada']) {
                    $pendientes[] = [
                        fn() => MpPointTerminal::setHabilitada($id, $t['terminal_id'], $habilitar),
                        $habilitar ? 'habilitar_terminal_point' : 'deshabilitar_terminal_point',
                        ($habilitar ? 'Habilitó' : 'Deshabilitó') . ' la máquina Point "' . MpPointTerminal::nombreMostrar($t) . '"', null,
                    ];
                }
            }
        }

        // ----- Máquina predeterminada de cada caja -----
        $cajas = $this->cajasDe($id);
        $idsValidos = array_column($terminales, 'terminal_id');
        $enviadas = is_array($_POST['cajas'] ?? null) ? $_POST['cajas'] : [];
        foreach ($enviadas as $clave => $terminalId) {
            $terminalId = is_string($terminalId) ? $terminalId : '';
            if (!isset($cajas[$clave]) || ($terminalId !== '' && !in_array($terminalId, $idsValidos, true))) {
                $this->terminarAccion($id, 'error', 'La caja o la máquina elegida ya no existe. Recarga la página.');
            }
            if ($terminalId === (string)$cajas[$clave]['terminal_id']) continue;
            $caja = $cajas[$clave]['caja'];
            $pendientes[] = [
                fn() => CajaTerminalPredeterminada::guardar($id, $caja, $terminalId !== '' ? $terminalId : null),
                'guardar_terminal_predeterminada', 'Configuró la máquina predeterminada de la caja "' . $caja . '"', null,
            ];
        }

        if (!$pendientes) {
            $this->terminarAccion($id, 'ok', 'No había cambios por guardar.');
        }
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($pendientes as [$guardar, $accion, $descripcion, $detalle]) {
                $guardar();
                \registrar_auditoria($pdo, $usuario, 'negocios', $accion, null, $descripcion, $detalle, 'negocio', $id, $id);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->terminarAccion($id, 'ok', 'Cambios guardados.');
    }

    /**
     * Acciones de Mercado Pago que no son "guardar un campo": hablan con la
     * API o reemplazan una credencial, así que cada una tiene su propio botón
     * y nunca viaja junto con "Guardar cambios".
     */
    private function accionMercadoPago(array $usuario, int $negocioId, string $accion): never
    {
        require_once dirname(__DIR__, 2) . '/lib/mercadopago.php';
        require_once dirname(__DIR__, 2) . '/lib/mercadopago_point.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $config = \cargar_config();
        $pdo = Database::pdo();
        $auditar = fn(string $acc, string $texto) => \registrar_auditoria(
            $pdo, $usuario, 'negocios', $acc, null, $texto, null, 'negocio', $negocioId, $negocioId);
        $sinToken = 'Primero conecta la cuenta de Mercado Pago con un Access Token.';

        // Una sola prueba para las dos cosas que usan el mismo Access Token:
        // la cuenta (pagos) y sus máquinas Point.
        if ($accion === 'probar_conexion') {
            $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
            if (!$token) $this->terminarAccion($negocioId, 'error', $sinToken);
            $cuenta = \mp_probar_conexion($token);
            NegocioMercadoPago::registrarPrueba($negocioId, $cuenta['ok'], $cuenta['detalle']);
            $maquinas = $cuenta['ok'] ? \mpp_probar_conexion($token) : $cuenta;
            NegocioMercadoPago::registrarPruebaPoint($negocioId, $maquinas['ok'], $maquinas['detalle']);
            $auditar('probar_conexion_mp', 'Probó la conexión con Mercado Pago: cuenta '
                . ($cuenta['ok'] ? 'OK' : 'falló') . ', máquinas ' . ($maquinas['ok'] ? 'OK' : 'falló'));
            if (!$cuenta['ok']) $this->terminarAccion($negocioId, 'error', $cuenta['detalle']);
            if (!$maquinas['ok']) {
                $this->terminarAccion($negocioId, 'aviso',
                    'La cuenta responde bien, pero no se pudieron consultar las máquinas: ' . $maquinas['detalle']);
            }
            $this->terminarAccion($negocioId, 'ok', $maquinas['detalle']);
        }

        if ($accion === 'guardar_mp_token') {
            $tokenNuevo = Request::post('mp_token_nuevo');
            if ($tokenNuevo === '') $this->terminarAccion($negocioId, 'error', 'Pega el Access Token primero.', 'mp_token_nuevo');
            // Validar ANTES de reemplazar (igual criterio que la clave de IA
            // -- ver Configuracion::guardarApiKey()): si la prueba falla, el
            // token anterior sigue intacto y activo, y también su última
            // prueba (la que falló fue la del token nuevo, no la suya).
            $resultado = \mp_probar_conexion($tokenNuevo);
            if (!$resultado['ok']) {
                $habiaToken = NegocioMercadoPago::estado($negocioId)['tiene_token'];
                if (!$habiaToken) NegocioMercadoPago::registrarPrueba($negocioId, false, $resultado['detalle']);
                $auditar('reemplazar_token_mp_fallo', 'Intentó reemplazar el Access Token de Mercado Pago, la prueba de conexión falló'
                    . ($habiaToken ? ' (token anterior sin cambios)' : ''));
                $this->terminarAccion($negocioId, 'error', 'No se guardó: ' . $resultado['detalle']
                    . ($habiaToken ? ' El token anterior sigue activo.' : ''), 'mp_token_nuevo');
            }
            try {
                NegocioMercadoPago::guardarToken($negocioId, $tokenNuevo, $config, (int)$usuario['id']);
            } catch (\RuntimeException $e) {
                $this->terminarAccion($negocioId, 'error', $e->getMessage());
            }
            NegocioMercadoPago::registrarPrueba($negocioId, true, $resultado['detalle']);
            $auditar('reemplazar_token_mp', 'Reemplazó el Access Token de Mercado Pago (validado antes de guardar)');
            $this->terminarAccion($negocioId, 'ok', 'Access Token validado y guardado.');
        }

        if ($accion === 'guardar_point_webhook_secret') {
            $secretoNuevo = Request::post('point_webhook_secret_nuevo');
            if ($secretoNuevo === '') {
                $this->terminarAccion($negocioId, 'error', 'Pega la clave secreta de Webhooks primero.', 'point_webhook_secret_nuevo');
            }
            try {
                NegocioMercadoPago::guardarWebhookSecret($negocioId, $secretoNuevo, $config, (int)$usuario['id']);
            } catch (\RuntimeException $e) {
                $this->terminarAccion($negocioId, 'error', $e->getMessage());
            }
            $auditar('guardar_webhook_secret_point', 'Guardó la clave secreta de Webhooks de Mercado Pago Point');
            $this->terminarAccion($negocioId, 'ok', 'Clave secreta de Webhooks guardada.');
        }

        if ($accion === 'sincronizar_terminales') {
            $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
            if (!$token) $this->terminarAccion($negocioId, 'error', $sinToken);
            $r = \mpp_listar_terminales($token);
            if (!$r['ok']) $this->terminarAccion($negocioId, 'error', (string)$r['error']);
            $nuevas = MpPointTerminal::sincronizar($negocioId, $r['terminales']);
            $total = count($r['terminales']);
            $auditar('sincronizar_terminales_point',
                'Actualizó la lista de máquinas Point (' . $total . ' encontradas, ' . $nuevas . ' nueva(s))');
            $this->terminarAccion($negocioId, 'ok', 'Lista actualizada: ' . $total . ' máquina(s), ' . $nuevas . ' nueva(s).');
        }

        // Cambiar el modo de operación de una terminal FÍSICA real: acción
        // administrativa explícita a propósito (ver web/CLAUDE.md) -- exige la
        // casilla de confirmación del pop-up, nunca se dispara sola.
        if ($accion === 'cambiar_modo_terminal') {
            $terminalId = Request::post('terminal_id');
            $modo = Request::post('modo');
            if (Request::post('confirmar_cambio_modo') !== '1') {
                $this->terminarAccion($negocioId, 'error', 'Debes marcar la casilla de confirmación para cambiar el modo de una máquina real.');
            }
            $t = MpPointTerminal::porId($negocioId, $terminalId);
            if (!$t || !in_array($modo, ['PDV', 'SELF_SERVICE'], true)) {
                $this->terminarAccion($negocioId, 'error', 'Datos inválidos para cambiar el modo.');
            }
            $token = NegocioMercadoPago::tokenPlano($negocioId, $config);
            if (!$token) $this->terminarAccion($negocioId, 'error', $sinToken);
            $r = \mpp_configurar_modo_terminal($token, $terminalId, $modo);
            if (!$r['ok']) $this->terminarAccion($negocioId, 'error', (string)$r['error']);
            MpPointTerminal::sincronizar($negocioId, [[
                'id' => $terminalId, 'pos_id' => $t['pos_id'], 'store_id' => $t['store_id'],
                'external_pos_id' => $t['external_pos_id'], 'operating_mode' => $modo,
            ]]);
            $auditar('cambiar_modo_terminal_point', 'Cambió el modo de operación de la máquina "'
                . MpPointTerminal::nombreMostrar($t) . '" a ' . $modo . ' (acción administrativa explícita sobre hardware real)');
            $this->terminarAccion($negocioId, 'ok', 'Modo cambiado a ' . $modo . ' en "' . MpPointTerminal::nombreMostrar($t) . '".');
        }

        $this->terminarAccion($negocioId, 'error', 'Acción desconocida. Recarga la página e inténtalo de nuevo.');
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
