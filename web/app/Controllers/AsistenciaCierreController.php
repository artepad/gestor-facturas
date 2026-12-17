<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\AsistenciaCierre;
use App\Models\Usuario;
use RuntimeException;

/**
 * Modulo Asistencia -- Fase 7: Cierre mensual, exclusivo de administrador
 * ('asistencia', mismo permiso que la planilla -- solo admin lo tiene hoy en
 * lib/permisos.php). Por negocio o general (todos a la vez); siempre muestra
 * un resumen (App\Models\AsistenciaCierre::resumen()) antes de confirmar.
 *   asistencia_cierre.php -> index()/cerrar()
 */
final class AsistenciaCierreController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';

        $negociosTodos = Usuario::negociosTodos();
        $negocioId = Request::get('negocio_id') !== '' ? Request::entero('negocio_id') : null;
        $periodo = Request::get('periodo') ?: date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) $periodo = date('Y-m');
        [$anio, $mes] = array_map('intval', explode('-', $periodo));

        $error = Session::flash('error') ?? '';
        $exito = Session::flash('exito') ?? '';

        $resumen = AsistenciaCierre::resumen($negocioId, $anio, $mes);
        $cierres = AsistenciaCierre::listado();

        View::render('asistencia_cierre/index', compact(
            'usuario', 'negociosTodos', 'negocioId', 'periodo', 'anio', 'mes',
            'resumen', 'cierres', 'error', 'exito'
        ));
    }

    public function cerrar(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $periodo = Request::post('periodo') ?: '';
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) {
            Session::flash('error', 'Período inválido.');
            \redirigir('asistencia_cierre.php');
        }
        [$anio, $mes] = array_map('intval', explode('-', $periodo));
        $negocioId = Request::post('negocio_id') !== '' ? (int)Request::post('negocio_id') : null;

        $this->verificarCsrf('asistencia_cierre.php?periodo=' . $periodo . ($negocioId ? "&negocio_id=$negocioId" : ''));

        try {
            if ($negocioId === null) {
                $cierreId = AsistenciaCierre::cerrarGeneral($anio, $mes, (int)$usuario['id']);
                $descripcion = "Cerró de forma general (todos los negocios) el período $periodo.";
            } else {
                $negocio = \App\Models\Negocio::porId($negocioId);
                $cierreId = AsistenciaCierre::cerrarNegocio($negocioId, $anio, $mes, (int)$usuario['id']);
                $descripcion = "Cerró el período $periodo para " . ($negocio['nombre'] ?? "negocio #$negocioId") . '.';
            }
            \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'cerrar_asistencia', null,
                $descripcion, null, 'cierre_asistencia', $cierreId, $negocioId, $negocioId === null);
            Session::flash('exito', 'Período cerrado correctamente.');
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        \redirigir('asistencia_cierre.php?periodo=' . $periodo . ($negocioId ? "&negocio_id=$negocioId" : ''));
    }
}
