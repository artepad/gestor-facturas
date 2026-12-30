<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\Reporte;

/**
 * Reportes y sugerencias (ver web/CLAUDE.md).
 *   reportes.php       -> index()   bandeja del administrador, o formulario + "Mis reportes"
 *   reporte.php?id=N   -> ficha()   detalle y gestión (solo administrador)
 *   reportes_api.php   -> api()     enviar, "Mis reportes" y la ventana del POS
 *   reporte_imagen.php -> imagen()  única salida de las imágenes
 */
final class ReportesController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermisoAlguno(['reportes', 'reportes_crear']);
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        if (!\puede($usuario, 'reportes')) {
            View::render('reportes/mios', ['usuario' => $usuario, 'panel' => $this->panel($usuario, false)]);
            return;
        }

        $uno = fn(string $k, array $validos): string => array_key_exists($v = Request::get($k), $validos) ? (string)$v : '';
        $fecha = fn(string $k): string => preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $v = Request::get($k), $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : '';
        $f = [
            'estado' => $uno('estado', Reporte::ESTADOS + ['abiertos' => '']), 'prioridad' => (int)$uno('prioridad', Reporte::PRIORIDADES),
            'negocio_id' => max(0, Request::entero('negocio')), 'usuario_id' => max(0, Request::entero('vendedora')),
            'modulo' => $uno('modulo', Reporte::modulos()), 'tipo' => $uno('tipo', Reporte::TIPOS),
            'desde' => $fecha('desde'), 'hasta' => $fecha('hasta'), 'q' => mb_substr(Request::get('q'), 0, 100),
            'orden' => Request::get('orden') === 'fecha' ? 'fecha' : 'prioridad',
        ];
        $total = Reporte::contar($f);
        $paginas = max(1, (int)ceil($total / Reporte::POR_PAGINA));
        $pagina = min($paginas, max(1, Request::entero('p', 1)));
        View::render('reportes/bandeja', [
            'usuario' => $usuario, 'f' => $f, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas,
            'reportes' => Reporte::listado($f, $pagina), 'cantidades' => Reporte::porEstado(),
            'negocios' => \negocios_visibles($usuario), 'autores' => Reporte::autores(),
        ]);
    }

    public function ficha(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('reportes');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        $id = Request::entero('id');
        if (!$r = Reporte::porId($id)) {
            Session::flash('error', 'Ese reporte no existe.');
            \redirigir('reportes.php');
        }
        $errorForm = null;
        if (Request::metodo() === 'POST') {
            $estado = Request::post('estado'); $prioridad = (int)Request::post('prioridad');
            $respuesta = $this->texto('respuesta'); $notas = $this->texto('notas');
            // Si algo no sirve se vuelve a mostrar lo escrito: una respuesta larga no se pierde.
            if (!Session::csrfValido(Request::post('_token'))) $errorForm = 'La página estuvo abierta demasiado tiempo. Revisa los datos y guarda otra vez.';
            elseif (!isset(Reporte::ESTADOS[$estado], Reporte::PRIORIDADES[$prioridad])) $errorForm = 'Elige un estado y una prioridad de la lista.';
            elseif (max(mb_strlen($respuesta), mb_strlen($notas)) > Reporte::MAX_TEXTO) $errorForm = 'La respuesta y las anotaciones admiten hasta ' . Reporte::MAX_TEXTO . ' caracteres.';
            else {
                $n = Reporte::actualizar($id, $usuario, $estado, $prioridad, $respuesta, $notas);
                Session::flash('ok', $n ? 'Cambios guardados.' : 'No había cambios que guardar.');
                \redirigir("reporte.php?id=$id");
            }
            $r = ['respuesta' => $respuesta, 'notas_privadas' => $notas]
                + (isset(Reporte::ESTADOS[$estado], Reporte::PRIORIDADES[$prioridad]) ? ['estado' => $estado, 'prioridad' => $prioridad] : []) + $r;
        }
        $imagenes = Reporte::imagenes([$id])[$id] ?? [];
        View::render('reportes/ficha', [
            'usuario' => $usuario, 'r' => $r, 'imagenes' => $imagenes, 'historial' => Reporte::historial($id),
            'texto' => Reporte::textoParaClaude(Reporte::porId($id), count($imagenes)),
            'errorForm' => $errorForm, 'flashOk' => Session::flash('ok'),
        ]);
    }

    /** Respuestas cortas para el navegador. Nunca redirige: quien llama debe conservar lo escrito. */
    public function api(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/permisos.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        header('Cache-Control: no-store');
        $usuario = \usuario_actual();
        if (!$usuario) \responder_json(['error' => 'Tu sesión se cerró.', 'codigo' => 'sesion'], 401);
        if (!\puede($usuario, 'reportes_crear')) \responder_json(['error' => 'No tienes acceso a esta función.', 'codigo' => 'permiso'], 403);
        try {
            if (Request::metodo() === 'POST') { $this->crear($usuario); }
            switch (Request::get('accion')) {
                case 'ventana': View::render('reportes/_panel', $this->panel($usuario, true)); return;
                case 'token':   \responder_json(['token' => Session::tokenCsrf()]);
                case 'mios':
                    session_write_close();
                    $p = max(1, Request::entero('p', 1)); $total = Reporte::contarPropios((int)$usuario['id']);
                    View::render('reportes/_mios', ['reportes' => Reporte::propios((int)$usuario['id'], $p), 'pagina' => $p,
                        'hayMas' => $total > $p * Reporte::POR_PAGINA]);
                    return;
            }
            \responder_json(['error' => 'Solicitud no válida.'], 400);
        } catch (\Throwable $e) {
            error_log('Reportes: ' . $e->getMessage());
            \responder_json(['error' => 'No se pudo completar. Inténtalo de nuevo.', 'codigo' => 'servidor'], 500);
        }
    }

    private function panel(array $usuario, bool $enPos): array
    {
        return ['modulos' => Reporte::modulos($usuario), 'token' => Session::tokenCsrf(), 'enPos' => $enPos];
    }

    private function crear(array $usuario): never
    {
        $mal = fn(string $texto, string $codigo = 'datos', int $http = 422) => \responder_json(['error' => $texto, 'codigo' => $codigo], $http);
        if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $mal('Las imágenes pesan demasiado. Quita alguna e inténtalo de nuevo.');
        if (!Session::csrfValido(Request::post('_token'))) $mal('La página estuvo abierta demasiado tiempo.', 'token', 403);
        session_write_close();   // procesar imágenes no debe hacer esperar a la caja

        $tipo = Request::post('tipo'); $modulo = Request::post('modulo'); $descripcion = $this->texto('descripcion');
        $solicitud = Request::post('solicitud');
        if (!preg_match('/^[0-9a-f]{32}$/', $solicitud)) $mal('Solicitud no válida.');
        if (!isset(Reporte::TIPOS[$tipo])) $mal('Elige si es un problema o una sugerencia.');
        if (!isset(Reporte::modulos($usuario)[$modulo])) $mal('Elige la sección de Minimark.');
        if ($descripcion === '') $mal('Cuéntanos qué pasó o qué te gustaría mejorar.');
        if (mb_strlen($descripcion) > Reporte::MAX_TEXTO) $mal('La descripción es demasiado larga (máximo ' . Reporte::MAX_TEXTO . ' caracteres).');

        require_once dirname(__DIR__, 2) . '/lib/version.php';
        $resolucion = Request::post('resolucion');
        $pagina = Request::post('pagina');
        $datos = ['solicitud' => $solicitud, 'tipo' => $tipo, 'modulo' => $modulo, 'descripcion' => $descripcion,
            // Solo el nombre de la página: nunca los parámetros de la dirección.
            'pagina' => preg_match('/^[a-z0-9_]{1,60}\.php$/', $pagina) ? $pagina : null,
            'resolucion' => preg_match('/^\d{2,5} × \d{2,5}$/u', $resolucion) ? $resolucion : null,
            'version' => VERSION_WEB,
        ] + Reporte::equipo((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), Request::post('tactil') === '1', Request::post('windows'));
        try {
            $imagenes = $this->imagenesRecibidas();
        } catch (\RuntimeException $e) {
            $mal($e->getMessage());
        }
        $r = Reporte::crear($usuario, $datos, $imagenes);
        \responder_json(['id' => $r['id'], 'numero' => Reporte::numero($r['id']), 'repetido' => $r['repetido']]);
    }

    /** Valida cada archivo por su contenido y lo vuelve a dibujar: no se guarda nada tal como llegó. */
    private function imagenesRecibidas(): array
    {
        $a = $_FILES['imagenes'] ?? null;
        if (!$a || !is_array($a['name'])) return [];
        if (count($a['name']) > Reporte::MAX_IMAGENES) throw new \RuntimeException('Puedes adjuntar hasta ' . Reporte::MAX_IMAGENES . ' imágenes.');
        if (array_sum(array_map('intval', $a['size'])) > Reporte::MAX_BYTES) throw new \RuntimeException('Las imágenes pesan demasiado. Quita alguna e inténtalo de nuevo.');
        require_once dirname(__DIR__, 2) . '/lib/imagen_pdf.php';
        $listas = [];
        foreach (array_values($a['tmp_name']) as $i => $ruta) {
            if ((array_values($a['error'])[$i]) !== UPLOAD_ERR_OK || !is_uploaded_file($ruta)) throw new \RuntimeException('La imagen ' . ($i + 1) . ' no llegó completa. Inténtalo de nuevo.');
            // Lado de hasta 4000: una captura larga de celular debe seguir siendo legible.
            $listas[] = \imagen_factura_a_jpeg($ruta, $i + 1, ['que' => 'La imagen', 'min' => 30, 'lado' => 4000, 'sin_gd' => 'El servidor no puede procesar imágenes. Envía el reporte sin ellas.']);
        }
        return $listas;
    }

    public function imagen(array $parametros = []): void
    {
        $usuario = $this->exigirPermisoAlguno(['reportes', 'reportes_crear']);
        $i = Reporte::rutaImagen(Request::entero('id'), \puede($usuario, 'reportes') ? null : (int)$usuario['id']);
        session_write_close();
        if (!$i) { http_response_code(404); exit('Imagen no encontrada.'); }
        header('Content-Type: image/jpeg');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        header('Content-Length: ' . filesize($i['ruta']));
        header('Content-Disposition: ' . (Request::get('descargar') ? 'attachment' : 'inline')
            . '; filename="reporte-' . ltrim(Reporte::numero($i['reporte']), '#') . '-' . Request::entero('id') . '.jpg"');
        readfile($i['ruta']);
    }

    private function texto(string $campo): string
    {
        return str_replace("\r\n", "\n", Request::post($campo));
    }
}
