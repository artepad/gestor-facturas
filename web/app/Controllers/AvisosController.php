<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use App\Models\Aviso;
use App\Models\Usuario;

/**
 * Recordatorios y avisos del POS -- módulo de Administración, exclusivo de
 * admin (ver lib/permisos.php). Etapa 1 del plan: solo esta pantalla de
 * administración, sin enganche todavía en pos.php/pos_api.php.
 *   avisos.php           -> index()       (listado + activar/desactivar/eliminar)
 *   aviso_form.php[?id=N]-> formulario()  (crear/editar)
 */
final class AvisosController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('avisos');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';        // icono(), fecha_dmy()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $qs = http_build_query($_GET);
        $volverConFiltros = 'avisos.php' . ($qs !== '' ? '?' . $qs : '');

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf($volverConFiltros);
            $accion = Request::post('accion');
            $id = Request::entero('id');
            $aviso = $id ? Aviso::porId($id) : null;

            if ($aviso && ($accion === 'toggle_activo' || $accion === 'eliminar')) {
                // Mismo criterio de alcance que al crear/editar (ver formulario()),
                // calculado sobre los destinatarios actuales del aviso.
                $negociosTodos = Usuario::negociosTodos();
                $idsAviso = Aviso::negociosIdsDe($id);
                $nombresNegocios = array_column($negociosTodos, 'nombre', 'id');
                $negocioIdAud = null;
                $globalAud = false;
                $sufijoDestinatarios = '';
                if (count($idsAviso) === 1) {
                    $negocioIdAud = (int)$idsAviso[0];
                } elseif (count($negociosTodos) > 0 && count($idsAviso) === count($negociosTodos)) {
                    $globalAud = true;
                } elseif ($idsAviso) {
                    $nombresSel = array_map(fn($nid) => $nombresNegocios[$nid] ?? "#$nid", $idsAviso);
                    $sufijoDestinatarios = ' (destinatarios: ' . implode(', ', $nombresSel) . ')';
                }

                if ($accion === 'toggle_activo') {
                    $nuevoEstado = Request::post('nuevo') === '1';
                    Aviso::cambiarActivo($id, $nuevoEstado);
                    \registrar_auditoria(Database::pdo(), $usuario,
                        'avisos', $nuevoEstado ? 'activar' : 'desactivar', null,
                        ($nuevoEstado ? 'Activó' : 'Desactivó') . ' el aviso "' . $aviso['titulo'] . '"' . $sufijoDestinatarios,
                        null, 'aviso', $id, $negocioIdAud, $globalAud);
                } else {
                    Aviso::eliminar($id);
                    \registrar_auditoria(Database::pdo(), $usuario, 'avisos', 'eliminar', null,
                        'Eliminó el aviso "' . $aviso['titulo'] . '"' . $sufijoDestinatarios, null, 'aviso', $id,
                        $negocioIdAud, $globalAud);
                }
            }
            \redirigir($volverConFiltros);
        }

        $filtros = [
            'texto'      => trim((string)Request::get('q')),
            'negocio_id' => Request::entero('negocio'),
            'tipo_envio' => Request::get('tipo'),
            'estado'     => Request::get('estado'),
        ];
        $negocios = Usuario::negociosTodos();
        $avisos = Aviso::listado($filtros);
        $msg = Request::get('msg');

        View::render('avisos/index', compact('usuario', 'avisos', 'negocios', 'filtros', 'msg'));
    }

    public function formulario(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('avisos');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $id = Request::entero('id');
        $aviso = [
            'titulo' => '', 'mensaje' => '', 'color' => 'amarillo', 'tipo_envio' => 'inmediato',
            'fecha_hora' => '', 'duracion_min' => 5, 'fecha_desde' => '', 'fecha_hasta' => '', 'activo' => 1,
        ];
        $negociosSel = [];
        $horarios = [];
        $original = null;

        if ($id) {
            $existente = Aviso::porId($id);
            if (!$existente) \redirigir('avisos.php');
            $original = $existente;
            $aviso = $existente;
            $aviso['fecha_hora'] = $aviso['fecha_hora'] ? str_replace(' ', 'T', substr((string)$aviso['fecha_hora'], 0, 16)) : '';
            $negociosSel = Aviso::negociosIdsDe($id);
            $horarios = Aviso::horariosDe($id);
        }

        $negocios = Usuario::negociosTodos();
        $error = '';

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf($id ? 'aviso_form.php?id=' . $id : 'aviso_form.php');

            $titulo = trim((string)Request::post('titulo'));
            $mensaje = trim((string)Request::post('mensaje'));
            $color = Request::post('color');
            if (!in_array($color, Aviso::COLORES, true)) $color = 'amarillo';
            $tipoEnvio = Request::post('tipo_envio');
            if (!in_array($tipoEnvio, ['inmediato', 'programado', 'recurrente'], true)) $tipoEnvio = 'inmediato';

            $duracionSel = (string)Request::post('duracion_min');
            $duracion = $duracionSel === 'personalizado'
                ? (int)Request::post('duracion_personalizada')
                : (int)$duracionSel;

            $negociosSel = array_map('intval', $_POST['negocios'] ?? []);

            $fechaHoraPost = (string)Request::post('fecha_hora'); // datetime-local: YYYY-MM-DDTHH:MM
            $fechaHoraDb = null;
            if ($tipoEnvio === 'programado' && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $fechaHoraPost)) {
                $fechaHoraDb = str_replace('T', ' ', $fechaHoraPost) . ':00';
            }

            $fechaDesde = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)Request::post('fecha_desde'))
                ? Request::post('fecha_desde') : null;
            $fechaHasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)Request::post('fecha_hasta'))
                ? Request::post('fecha_hasta') : null;

            // Recurrente: "días" x "horarios" = producto cartesiano, así el
            // admin marca días y horas por separado (no par por par).
            $diasPost = array_values(array_unique(array_map('intval', $_POST['dias'] ?? [])));
            $horasPost = array_values(array_unique(array_filter(array_map('trim', $_POST['horas'] ?? []))));
            $horariosNuevos = [];
            foreach ($diasPost as $dia) {
                if ($dia < 1 || $dia > 7) continue;
                foreach ($horasPost as $hora) {
                    if (!preg_match('/^\d{2}:\d{2}$/', $hora)) continue;
                    $horariosNuevos[] = ['dia_semana' => $dia, 'hora_inicio' => $hora];
                }
            }
            $horarios = array_map(fn($h) => ['dia_semana' => $h['dia_semana'], 'hora_inicio' => $h['hora_inicio'] . ':00'], $horariosNuevos);

            if ($titulo === '') {
                $error = 'Ponle un título al aviso.';
            } elseif ($mensaje === '') {
                $error = 'Escribe el mensaje que verán las vendedoras.';
            } elseif (mb_strlen($mensaje) > 500) {
                $error = 'El mensaje es demasiado largo (máximo 500 caracteres).';
            } elseif (!$negociosSel) {
                $error = 'Marca al menos un negocio destinatario.';
            } elseif ($duracion < 1) {
                $error = 'Indica una duración válida (en minutos).';
            } elseif ($tipoEnvio === 'programado' && !$fechaHoraDb) {
                $error = 'Indica la fecha y hora en que se enviará el aviso.';
            } elseif ($tipoEnvio === 'recurrente' && !$horariosNuevos) {
                $error = 'Marca al menos un día y un horario para el recordatorio recurrente.';
            } elseif ($fechaDesde && $fechaHasta && $fechaDesde > $fechaHasta) {
                $error = 'La fecha "desde" no puede ser posterior a "hasta".';
            }

            if ($error === '') {
                $datos = [
                    'titulo' => $titulo, 'mensaje' => $mensaje, 'color' => $color,
                    'tipo_envio' => $tipoEnvio,
                    'fecha_hora' => $tipoEnvio === 'programado' ? $fechaHoraDb : null,
                    'duracion_min' => $duracion,
                    'fecha_desde' => $tipoEnvio === 'recurrente' ? $fechaDesde : null,
                    'fecha_hasta' => $tipoEnvio === 'recurrente' ? $fechaHasta : null,
                    'activo' => isset($_POST['activo']) ? 1 : 0,
                ];
                // Alcance para auditoria: un solo negocio -> especifico; TODOS
                // los negocios existentes (no solo "varios") -> Global; varios
                // pero no todos no se puede representar con un negocio_id
                // unico -- queda "Sin especificar" pero se preserva la lista
                // completa de destinatarios en la descripcion para no perder
                // informacion (pedido explicito del dueño).
                $nombresNegocios = array_column($negocios, 'nombre', 'id');
                $negocioIdAud = null;
                $globalAud = false;
                $sufijoDestinatarios = '';
                if (count($negociosSel) === 1) {
                    $negocioIdAud = (int)$negociosSel[0];
                } elseif (count($negocios) > 0 && count($negociosSel) === count($negocios)) {
                    $globalAud = true;
                } else {
                    $nombresSel = array_map(fn($nid) => $nombresNegocios[$nid] ?? "#$nid", $negociosSel);
                    $sufijoDestinatarios = ' (destinatarios: ' . implode(', ', $nombresSel) . ')';
                }

                if ($id) {
                    Aviso::actualizar($id, $datos, (int)$usuario['id']);
                    \registrar_auditoria(Database::pdo(), $usuario, 'avisos', 'editar', null,
                        'Editó el aviso "' . $titulo . '"' . $sufijoDestinatarios,
                        \cambios_json($original, $datos, ['titulo', 'mensaje', 'color', 'tipo_envio', 'duracion_min', 'activo']),
                        'aviso', $id, $negocioIdAud, $globalAud);
                } else {
                    $id = Aviso::crear($datos, (int)$usuario['id']);
                    \registrar_auditoria(Database::pdo(), $usuario, 'avisos', 'crear', null,
                        'Creó el aviso "' . $titulo . '"' . $sufijoDestinatarios, null, 'aviso', $id,
                        $negocioIdAud, $globalAud);
                }
                Aviso::reasignarNegocios($id, $negociosSel);
                Aviso::guardarHorarios($id, $tipoEnvio === 'recurrente' ? $horarios : []);
                \redirigir('avisos.php?msg=guardado');
            }

            // Si hubo error, se re-muestra el formulario con lo ya escrito.
            $aviso = array_merge($aviso, [
                'titulo' => $titulo, 'mensaje' => $mensaje, 'color' => $color, 'tipo_envio' => $tipoEnvio,
                'fecha_hora' => $fechaHoraPost, 'duracion_min' => $duracion,
                'fecha_desde' => (string)Request::post('fecha_desde'), 'fecha_hasta' => (string)Request::post('fecha_hasta'),
                'activo' => isset($_POST['activo']) ? 1 : 0,
            ]);
        }

        $titulo = $id ? 'Editar aviso' : 'Nuevo aviso';

        View::render('avisos/formulario', compact(
            'usuario', 'id', 'aviso', 'negocios', 'negociosSel', 'horarios', 'error', 'titulo'
        ));
    }
}
