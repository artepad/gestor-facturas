<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\Configuracion;
use App\Models\Factura;
use App\Models\FacturaTemporal;

/**
 * "Agregar factura": subida directa en la web, leída con IA (ver
 * web/lib/factura_ia.php). Endpoint JSON (mismo criterio que
 * PreciosFvController) — no extiende BaseController: cualquier falla de
 * sesión/permiso/CSRF responde JSON con su código HTTP.
 *
 * Lo llama assets/factura-foto.js, siempre con una `solicitud` (32
 * hexadecimales) que identifica ese documento de principio a fin:
 *   1. accion=analizar  — recibe un `pdf`, o `imagenes[]` en orden (se
 *      convierten en un solo PDF), y le pide a la IA los datos de cabecera.
 *      No toca la tabla `facturas`. Repetir la solicitud no vuelve a leer.
 *      Responde además el estado de la lectura (correcta, revisar, ilegible o
 *      no_factura), que decide lib/factura_validacion.php y no la IA.
 *   2. accion=guardar   — recibe los datos ya revisados e inserta la factura.
 *      `uuid_local` (UNIQUE) sale de la solicitud: repetirla no duplica.
 *   3. accion=descartar — borra lo temporal al cancelar.
 *
 * El navegador nunca es de fiar entre un paso y otro: `guardar` vuelve a
 * validar los datos, el PDF temporal y que la solicitud sea de esa persona y
 * de ese negocio; y no guarda si queda un dato principal dudoso sin confirmar.
 */
final class FacturaIaController
{
    public function index(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/db.php';
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/permisos.php';
        require_once dirname(__DIR__, 2) . '/lib/factura_ia.php';
        require_once dirname(__DIR__, 2) . '/lib/factura_validacion.php';
        require_once dirname(__DIR__, 2) . '/lib/imagen_pdf.php';

        if (Request::metodo() !== 'POST') {
            \responder_json(['error' => 'Método no permitido.'], 405);
        }
        // Si el envío supera post_max_size, PHP lo descarta entero y $_POST llega
        // vacío: sin esto se culparía a la sesión.
        if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            \responder_json(['error' => 'El archivo es demasiado grande (máximo 15 MB).'], 413);
        }
        $usuario = \usuario_actual();
        if (!$usuario) {
            \responder_json(['error' => 'Tu sesión se cerró.', 'codigo' => 'sesion'], 403);
        }
        if (!\puede($usuario, 'facturas')) {
            \responder_json(['error' => 'Sin permiso.'], 403);
        }
        if (!Session::csrfValido(Request::post('_token'))) {
            \responder_json(['error' => 'La sesión del navegador se venció.', 'codigo' => 'sesion'], 403);
        }

        $negocioId = Request::entero('negocio_id');
        if (!$negocioId || !\puede_ver_negocio($usuario, $negocioId)) {
            \responder_json(['error' => 'Elige un negocio válido.'], 400);
        }

        // La lectura puede tardar más de un minuto: sin soltar la sesión, el resto
        // de las pantallas de esta persona quedaría esperando.
        session_write_close();

        try {
            FacturaTemporal::limpiarViejos();
            $temporal = new FacturaTemporal(Request::post('solicitud'));
            match (Request::post('accion')) {
                'analizar'  => $this->analizar($usuario, $negocioId, $temporal),
                'guardar'   => $this->guardar($usuario, $negocioId, $temporal),
                'descartar' => $this->descartar($usuario, $temporal),
                default     => \responder_json(['error' => 'Acción desconocida.'], 400),
            };
        } catch (\RuntimeException $e) {
            // PDOException también es RuntimeException: su detalle nunca va a la pantalla.
            if (!$e instanceof \PDOException) {
                \responder_json(['error' => $e->getMessage()], 400);
            }
            $this->errorInterno($e);
        } catch (\Throwable $e) {
            $this->errorInterno($e);
        }
    }

    private function analizar(array $usuario, int $negocioId, FacturaTemporal $temporal): void
    {
        [$origen, $archivos] = $this->archivosSubidos();
        $huella = hash('sha256', $origen . implode('', array_map(
            static fn(string $ruta): string => (string)hash_file('sha256', $ruta), $archivos
        )));
        if ($origen === 'imagen') {
            $vistas = [];
            foreach ($archivos as $i => $ruta) {
                $igual = $vistas[$h = md5_file($ruta)] ?? null;
                if ($igual) {
                    \responder_json(['error' => "Las páginas $igual y " . ($i + 1) . ' son la misma imagen. Deja solo una.',
                        'codigo' => 'repetida', 'pagina' => $i + 1], 400);
                }
                $vistas[$h] = $i + 1;
            }
        }

        // Si se corta la conexión a mitad de camino, la lectura termina igual y
        // queda guardada: "Reintentar" la recupera sin pagarla de nuevo.
        ignore_user_abort(true);
        set_time_limit(300);

        $temporal->tomar(); // una segunda petición igual espera acá a la primera
        $this->cortarSiCancelo($temporal);
        $estado = $temporal->leer();
        if (isset($estado['lectura'])) {
            if (!$this->esSuya($estado, $usuario, $negocioId) || $estado['huella'] !== $huella) {
                throw new \RuntimeException('Esta solicitud ya se usó con otro documento. Recarga la página.');
            }
            $this->responderLectura($negocioId, $estado);
        }

        $cfgIa = Configuracion::obtenerIa(\cargar_config());
        $problema = match (true) {
            !$cfgIa['activada'] => 'La lectura automática de facturas está desactivada. Avisa al administrador.',
            !$cfgIa['api_key'] => 'La lectura automática todavía no está configurada. Avisa al administrador.',
            default => null,
        };
        if ($problema) {
            $temporal->borrar();
            throw new \RuntimeException($problema);
        }

        try {
            if ($origen === 'imagen') {
                $paginas = [];
                foreach ($archivos as $i => $ruta) {
                    $paginas[] = \imagen_factura_a_jpeg($ruta, $i + 1);
                }
                $guardado = file_put_contents($temporal->rutaPdf(), \jpegs_a_pdf($paginas)) !== false;
                unset($paginas);
            } else {
                $guardado = move_uploaded_file($archivos[0], $temporal->rutaPdf());
            }
            if (!$guardado) {
                throw new \RuntimeException('No se pudo guardar el archivo subido.');
            }
        } catch (\Throwable $e) {
            $temporal->borrar();
            throw $e;
        }

        $this->cortarSiCancelo($temporal); // todavía no se gasta nada
        try {
            $lectura = \factura_ia_leer($cfgIa, $temporal->rutaPdf());
        } catch (\Throwable $e) {
            $temporal->borrar();
            error_log('factura_ia: la lectura falló: ' . $e->getMessage());
            throw new \RuntimeException(\factura_ia_mensaje($e));
        }
        $this->cortarSiCancelo($temporal);

        $estado = [
            'usuario_id' => (int)$usuario['id'], 'negocio_id' => $negocioId, 'huella' => $huella,
            'origen' => $origen, 'paginas' => count($archivos), 'lectura' => $lectura,
        ];
        $temporal->escribir($estado);
        $this->responderLectura($negocioId, $estado);
    }

    private function guardar(array $usuario, int $negocioId, FacturaTemporal $temporal): void
    {
        $solicitud = Request::post('solicitud');
        $uuid = vsprintf('%s-%s-%s-%s-%s', sscanf($solicitud, '%8s%4s%4s%4s%12s'));

        $temporal->tomar(); // doble clic: la segunda petición espera y encuentra la factura ya creada
        if ($yaCreada = Factura::idPorUuid($uuid, $negocioId)) {
            $temporal->borrar();
            \responder_json(['ok' => true, 'factura_id' => $yaCreada]);
        }
        $estado = $temporal->leer();
        if (!isset($estado['lectura']) || !$temporal->tienePdf() || !$this->esSuya($estado, $usuario, $negocioId)) {
            \responder_json(['error' => 'La lectura de esta factura venció.', 'codigo' => 'vencida'], 410);
        }

        $proveedor = Request::post('proveedor');
        if ($proveedor === '') {
            throw new \RuntimeException('Escribe el proveedor.');
        }
        $fecha = Request::post('fecha'); // viene como YYYY-MM-DD desde <input type="date">
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new \RuntimeException('Elige una fecha válida.');
        }
        if (!\fecha_factura_es_razonable($fecha)) {
            throw new \RuntimeException('La fecha no puede ser futura.');
        }
        $total = \parsear_monto_clp(Request::post('total'));
        if ($total === null || $total <= 0) {
            throw new \RuntimeException('Escribe un total válido mayor a 0.');
        }
        $numeroFactura = Request::post('numero_factura') ?: null;
        $rutEmisor = Request::post('rut_emisor') ?: null;
        $razonSocial = Request::post('razon_social') ?: null;
        foreach ([[$proveedor, 255, 'El proveedor'], [$razonSocial, 255, 'La razón social'],
                  [$rutEmisor, 20, 'El RUT'], [$numeroFactura, 50, 'El número de factura']] as [$valor, $max, $campo]) {
            if (mb_strlen((string)$valor) > $max) {
                throw new \RuntimeException("$campo es demasiado largo (máximo $max caracteres).");
            }
        }

        [$leida, $otros, $corregidos] = $this->compararConLoLeido($estado['lectura'], [
            'proveedor' => $proveedor, 'razon_social' => $razonSocial, 'rut_emisor' => $rutEmisor,
            'numero_factura' => $numeroFactura, 'fecha' => $fecha, 'total' => $total,
        ]);
        $contexto = Factura::contextoDeLectura($negocioId, $leida['campos']) + ['escritos' => $corregidos];
        $original = $this->clasificar($negocioId, $estado);
        $aMano = in_array($original['estado'], ['ilegible', 'no_factura'], true);
        if ($aMano && Request::post('a_mano') !== '1') {
            throw new \RuntimeException($original['mensaje']);
        }
        $avisos = \factura_comprobar($leida, $contexto);
        // Lo que se dudó del documento entero (folio distinto entre páginas, lectura
        // no segura) sigue en pie mientras la persona no haya escrito ese dato.
        $delDocumento = $aMano ? \FACTURA_CAMPOS_CRITICOS : ['numero_factura'];
        $avisos += array_diff_key(array_intersect_key($original['campos'], array_flip($delDocumento)),
            \factura_comprobar($estado['lectura'], $contexto), array_flip($corregidos));
        $confirmados = json_decode(Request::post('confirmados'), true);
        $pendientes = array_filter(array_keys(array_intersect_key($avisos, array_flip(\FACTURA_CAMPOS_CRITICOS))),
            static fn(string $campo): bool => !is_array($confirmados) || ($confirmados[$campo] ?? null) !== Request::post($campo));
        if ($pendientes) {
            \responder_json(['ok' => false, 'codigo' => 'revisar', 'avisos' => $avisos, 'pendientes' => array_values($pendientes),
                'mensaje' => 'Antes de guardar, comprueba ' . \factura_enumerar($pendientes) . '.']);
        }

        if (Request::post('confirmar_duplicada') !== '1') {
            $duplicada = Factura::buscarDuplicada($negocioId, $numeroFactura, $rutEmisor);
            if ($duplicada) {
                \responder_json(['ok' => false, 'duplicada' => $duplicada]);
            }
        }

        $slug = Database::valor('SELECT slug FROM negocios WHERE id = ?', [$negocioId]);
        if (!$slug) {
            throw new \RuntimeException('Negocio no válido.');
        }
        $carpetaPdf = \cargar_config()['carpeta_pdf'];
        $carpetaRelativa = "$slug/" . substr($fecha, 0, 4) . '/' . substr($fecha, 5, 2);
        if (!is_dir("$carpetaPdf/$carpetaRelativa")) {
            @mkdir("$carpetaPdf/$carpetaRelativa", 0755, true);
        }
        $rutaRelativa = "$carpetaRelativa/$solicitud.pdf";
        if (!@rename($temporal->rutaPdf(), "$carpetaPdf/$rutaRelativa")) {
            throw new \RuntimeException('No se pudo guardar el documento en su carpeta final. Intenta de nuevo.');
        }

        try {
            $facturaId = Factura::crearDesdeWeb([
                'uuid' => $uuid,
                'proveedor' => $proveedor,
                'razon_social' => $razonSocial,
                'rut_emisor' => $rutEmisor,
                'numero_factura' => $numeroFactura,
                'fecha' => $fecha,
                'total' => $total,
                'moneda' => $leida['moneda'],
                'confianza' => self::CONFIANZA[$aMano ? 'a_mano' : ($rutEmisor && $numeroFactura ? $original['estado'] : 'incompleta')],
                'notas' => Request::post('notas') ?: null,
                'lectura_ia' => json_encode([
                    'estado' => $original['estado'], 'motivo' => $original['motivo'], 'avisos' => $original['campos'],
                    'leido' => $estado['lectura']['campos'], 'corregidos' => $corregidos, 'otros' => $otros,
                    'modelo' => $estado['lectura']['modelo'], 'uso' => $estado['lectura']['uso'],
                ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'ruta_pdf' => $rutaRelativa,
            ], $negocioId, (int)$usuario['id']);
        } catch (\Throwable $e) {
            // Sin registro no puede quedar un PDF suelto: vuelve a su lugar para reintentar.
            @rename("$carpetaPdf/$rutaRelativa", $temporal->rutaPdf());
            throw $e;
        }

        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // clp()
        $n = (int)$estado['paginas'];
        $detalleOrigen = $estado['origen'] === 'imagen'
            ? 'desde ' . ($n === 1 ? 'una imagen' : "$n imágenes") . ', leída con IA' : 'leída con IA';
        if ($aMano) {
            $detalleOrigen .= ', sin lectura segura: datos completados a mano';
        } elseif ($corregidos) {
            $detalleOrigen .= ', ' . count($corregidos) . ' dato(s) corregido(s)';
        }
        \registrar_auditoria(Database::pdo(), $usuario, 'facturas', 'crear_factura_ia', null,
            'Agregó la factura ' . ($numeroFactura ?: '(sin número)') . ' de ' . $proveedor
                . ' por ' . \clp($total) . " ($detalleOrigen)",
            null, 'factura', $facturaId, $negocioId);

        $temporal->borrar();
        \responder_json(['ok' => true, 'factura_id' => $facturaId]);
    }

    private function descartar(array $usuario, FacturaTemporal $temporal): void
    {
        if (!$temporal->tomar(false)) {
            $temporal->cancelar(); // la IA está leyendo: analizar() lo borra al terminar
        } else {
            $estado = $temporal->leer();
            if (!$estado || (int)$estado['usuario_id'] === (int)$usuario['id']) {
                $temporal->cancelar(); // por si el envío cancelado todavía viene en camino
                $temporal->borrar();
            }
        }
        \responder_json(['ok' => true]);
    }

    /**
     * Lo que llegó, comprobado por su contenido y no por su nombre:
     * ['pdf', [ruta]] o ['imagen', [ruta de la página 1, de la 2...]].
     */
    private function archivosSubidos(): array
    {
        $origen = isset($_FILES['imagenes']) ? 'imagen' : 'pdf';
        $subida = $_FILES[$origen === 'imagen' ? 'imagenes' : 'pdf'] ?? null;
        if (!$subida) {
            throw new \RuntimeException('No llegó ningún archivo. Intenta de nuevo.');
        }
        $rutas = (array)$subida['tmp_name'];
        $errores = (array)$subida['error'];
        if ($origen === 'pdf' && count($rutas) !== 1) {
            throw new \RuntimeException('Sube un solo PDF por factura.');
        }
        if (count($rutas) > \FACTURA_IMG_MAX_PAGINAS) {
            throw new \RuntimeException('Una factura puede tener hasta ' . \FACTURA_IMG_MAX_PAGINAS . ' páginas.');
        }
        $peso = 0;
        foreach ($rutas as $i => $ruta) {
            if (in_array($errores[$i], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                throw new \RuntimeException('El archivo es demasiado grande para este servidor.');
            }
            if ($errores[$i] !== UPLOAD_ERR_OK || !is_string($ruta) || !is_uploaded_file($ruta)) {
                throw new \RuntimeException('El archivo no se subió completo. Intenta de nuevo.');
            }
            $peso += (int)filesize($ruta);
        }
        if ($peso <= 0 || $peso > \FACTURA_IA_MAX_BYTES) {
            throw new \RuntimeException('El archivo es demasiado grande (máximo 15 MB).');
        }
        if ($origen === 'pdf' && file_get_contents($rutas[0], false, null, 0, 5) !== '%PDF-') {
            throw new \RuntimeException('El archivo no es un PDF válido.');
        }
        return [$origen, array_values($rutas)];
    }

    private function esSuya(array $estado, array $usuario, int $negocioId): bool
    {
        return (int)$estado['usuario_id'] === (int)$usuario['id'] && (int)$estado['negocio_id'] === $negocioId;
    }

    /** Confianza con que queda guardada: sale de lo comprobado, no de lo que diga la IA. Bajo 0,7 el listado la marca «Revisar». */
    private const CONFIANZA = ['correcta' => 0.95, 'revisar' => 0.85, 'incompleta' => 0.6, 'a_mano' => 0.5];

    private function clasificar(int $negocioId, array $estado): array
    {
        $contexto = Factura::contextoDeLectura($negocioId, $estado['lectura']['campos']);
        return \factura_clasificar($estado['lectura'], \factura_comprobar($estado['lectura'], $contexto), $estado, $contexto)
            + ['sugerencia' => $contexto['sugerencia']];
    }

    /**
     * La lectura con los valores que quedaron en la pantalla. Lo que la persona
     * cambió deja de ser una duda de la IA. Devuelve [lectura, otros datos, corregidos].
     */
    private function compararConLoLeido(array $lectura, array $final): array
    {
        $otros = [];
        foreach (\FACTURA_CAMPOS_OTROS as $campo) {
            if (!isset($_POST[$campo])) {
                $otros[$campo] = $lectura['campos'][$campo]; // no venía en el formulario: queda lo leído
                continue;
            }
            $v = mb_substr(Request::post($campo), 0, 255);
            $otros[$campo] = match (true) {
                $v === '' => null,
                in_array($campo, \FACTURA_CAMPOS_MONTO, true) => \parsear_monto_clp($v),
                $campo === 'fecha_vencimiento' => \fecha_factura_a_iso($v),
                default => $v,
            };
        }
        $corregidos = [];
        foreach ($final + $otros as $campo => $v) {
            $antes = $lectura['campos'][$campo];
            $igual = in_array($campo, \FACTURA_CAMPOS_MONTO, true)
                ? ($v === null) === ($antes === null) && (float)$v === (float)$antes : (string)$v === (string)$antes;
            if (!$igual) {
                $corregidos[] = $campo;
                unset($lectura['dudas'][$campo]);
            }
            $lectura['campos'][$campo] = $v;
        }
        return [$lectura, $otros, $corregidos];
    }

    private function responderLectura(int $negocioId, array $estado): never
    {
        $c = $estado['lectura']['campos'];
        \responder_json([
            'ok' => true,
            'datos' => $c,
            'lectura' => $this->clasificar($negocioId, $estado),
            'duplicada' => Factura::buscarDuplicada($negocioId, $c['numero_factura'], $c['rut_emisor']),
        ]);
        exit;
    }

    private function cortarSiCancelo(FacturaTemporal $temporal): void
    {
        if ($temporal->cancelada()) {
            $temporal->borrar();
            \responder_json(['error' => 'Se canceló la lectura.', 'codigo' => 'cancelada'], 409);
        }
    }

    private function errorInterno(\Throwable $e): void
    {
        error_log('factura_ia: ' . $e->getMessage());
        \responder_json(['error' => 'Ocurrió un error al procesar la factura. Intenta de nuevo.'], 500);
    }
}
