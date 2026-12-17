<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\AsistenciaCorreccion;
use App\Models\Usuario;
use RuntimeException;

/**
 * Modulo Asistencia -- Fase 8: revisión de solicitudes de corrección
 * (aprobar/rechazar), exclusiva de administrador (permiso 'asistencia').
 * Nunca aplica el cambio directamente -- eso lo hace
 * App\Models\AsistenciaCorreccion::aprobar()/rechazar(); este Controlador
 * solo valida la sesión/CSRF y traduce el resultado a una redirección con
 * mensaje flash + auditoría.
 *   asistencia_correcciones.php -> index()
 *   asistencia_correccion_resolver.php -> resolver()
 */
final class AsistenciaCorreccionController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';

        $negociosTodos = Usuario::negociosTodos();
        $negocioId = Request::get('negocio_id') !== '' ? Request::entero('negocio_id') : null;
        $estado = in_array(Request::get('estado'), ['pendiente', 'aprobada', 'rechazada', 'todas'], true)
            ? Request::get('estado') : 'pendiente';

        $error = Session::flash('error') ?? '';
        $exito = Session::flash('exito') ?? '';

        $solicitudes = AsistenciaCorreccion::listar($negocioId, $estado === 'todas' ? '' : $estado);

        View::render('asistencia_correcciones/index', compact(
            'usuario', 'negociosTodos', 'negocioId', 'estado', 'solicitudes', 'error', 'exito'
        ));
    }

    public function resolver(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $volverA = 'asistencia_correcciones.php' . ($_GET ? ('?' . http_build_query($_GET)) : '');
        $this->verificarCsrf($volverA);

        $id = Request::entero('id');
        $accion = Request::post('accion') === 'aprobar' ? 'aprobar' : 'rechazar';
        $comentario = trim((string)Request::post('comentario'));

        $correccion = AsistenciaCorreccion::porId($id);
        if (!$correccion) {
            Session::flash('error', 'Esa solicitud no existe.');
            \redirigir($volverA);
        }

        try {
            if ($accion === 'aprobar') {
                $resultado = AsistenciaCorreccion::aprobar($id, (int)$usuario['id'], $comentario);
                $accionAuditoria = 'aprobar_correccion_asistencia';
                $descripcion = 'Aprobó la corrección de asistencia de ' . $correccion['trabajador_nombre'] . ' del ' . \fecha_dmy($correccion['fecha']) . '.';
            } else {
                $resultado = AsistenciaCorreccion::rechazar($id, (int)$usuario['id'], $comentario);
                $accionAuditoria = 'rechazar_correccion_asistencia';
                $descripcion = 'Rechazó la corrección de asistencia de ' . $correccion['trabajador_nombre'] . ' del ' . \fecha_dmy($correccion['fecha']) . '.';
            }
            if ($comentario !== '') $descripcion .= ' Comentario: ' . $comentario;

            \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', $accionAuditoria, null,
                $descripcion, null, 'correccion_asistencia', $id, $resultado['negocio_id_resuelto'] ?? null);

            Session::flash('exito', $accion === 'aprobar' ? 'Solicitud aprobada.' : 'Solicitud rechazada.');
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        \redirigir($volverA);
    }
}
