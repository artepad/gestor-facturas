<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\Request;
use App\Core\View;
use App\Models\AsistenciaCalculo;
use App\Models\AsistenciaCorreccion;
use App\Models\Trabajador;
use App\Models\Usuario;
use RuntimeException;

/**
 * Modulo Asistencia -- version de solo lectura para CUALQUIER trabajador
 * (admin/vendedor/trabajador, permiso 'mi_asistencia' -- ver
 * lib/permisos.php). A diferencia de la planilla (asistencia_planilla.php,
 * solo admin, cualquier trabajador), acá SIEMPRE es el trabajador de la
 * sesion actual, nunca otro -- no hay selector de trabajador ni de negocio.
 *
 * Fase 8: agrega "Solicitar corrección" -- la trabajadora pide corregir una
 * marcación o agregar una que se le olvidó, siempre sobre su PROPIA ficha
 * (nunca recibe ni confía en un trabajador_id del navegador). Quien aprueba
 * o rechaza es un admin, desde AsistenciaCorreccionController -- acá solo se
 * crea la solicitud y se lista el historial propio.
 *
 * Fase 9 (2026-12-15): reorganizada en una sola página con 3 apartados --
 * "Mi asistencia" (tabla), "Reportes" (enlaces a los mismos
 * asistencia_reporte_imprimir.php/asistencia_reporte_excel.php que ya usa
 * AsistenciaReportesController, que desde la Fase 7 ya revalida el acceso y
 * se auto-restringe al propio trabajador cuando el usuario no tiene el
 * permiso 'asistencia' -- acá solo se arma el link, cero lógica nueva de
 * reportes) y "Solicitar corrección" -- y SIN el widget de marcación (se
 * sacó de acá: ahora la vendedora marca entrada/salida únicamente desde el
 * botón "Asistencia" del POS, que sigue usando
 * app/views/partials/asistencia_marcar.php sin cambios). El menú lateral
 * (lib/ui.php) ya no anida esto bajo "Administración": para quien tiene
 * 'mi_asistencia' sin 'asistencia' es un ítem propio al final del menú.
 *   mi_asistencia.php -> index()
 */
final class MiAsistenciaController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('mi_asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $trabajador = Trabajador::porUsuarioId((int)$usuario['id']);

        $periodo = Request::get('periodo') ?: date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) $periodo = date('Y-m');
        $desdePeriodo = $periodo . '-01';
        $hastaPeriodo = date('Y-m-t', strtotime($desdePeriodo));

        $desde = Request::get('desde');
        $hasta = Request::get('hasta');
        $usaRango = (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) && (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) && $desde <= $hasta;
        if (!$usaRango) { $desde = $desdePeriodo; $hasta = $hastaPeriodo; }

        $vistasValidas = ['todos', 'semana', 'finde', 'contractual'];
        $vistaDias = in_array(Request::get('vista_dias'), $vistasValidas, true) ? Request::get('vista_dias') : 'todos';
        // Querystring para los mismos asistencia_reporte_imprimir.php/
        // asistencia_reporte_excel.php que ya usa el admin -- sin tipo ni
        // trabajador_id: AsistenciaReportesController::resolverParametros()
        // los ignora y fuerza el propio trabajador cuando el usuario no
        // tiene 'asistencia', así que no hace falta (ni conviene) mandarlos.
        $qsReporte = http_build_query(array_filter([
            'periodo' => $usaRango ? null : $periodo, 'desde' => $usaRango ? $desde : null,
            'hasta' => $usaRango ? $hasta : null, 'vista_dias' => $vistaDias,
        ], fn($v) => $v !== null && $v !== ''));

        $negociosPropios = $trabajador ? array_values(array_filter(
            Usuario::negociosTodos(), fn($n) => in_array((int)$n['id'], Usuario::negociosIdsDe((int)$usuario['id']), true)
        )) : [];

        $solicitud = ['fecha' => date('Y-m-d'), 'negocio_id' => $negociosPropios[0]['id'] ?? '', 'hora_entrada' => '', 'hora_salida' => '', 'motivo' => ''];
        $mostrarFormSolicitud = false;
        $error = '';
        $exito = Session::flash('exito') ?? '';

        if ($trabajador && Request::metodo() === 'POST' && Request::post('accion') === 'solicitar_correccion') {
            $this->verificarCsrf($this->urlActual($periodo, $desde, $hasta, $usaRango));
            $mostrarFormSolicitud = true;

            $solicitud['fecha'] = Request::post('fecha');
            $solicitud['negocio_id'] = Request::post('negocio_id');
            $solicitud['hora_entrada'] = Request::post('hora_entrada');
            $solicitud['hora_salida'] = Request::post('hora_salida');
            $solicitud['motivo'] = trim((string)Request::post('motivo'));

            [$datos, $error] = $this->validarSolicitud($solicitud, array_column($negociosPropios, 'id'));
            if ($error === '') {
                try {
                    $trabajadorId = (int)$trabajador['id'];
                    $jornadaExistente = Database::uno(
                        "SELECT id, negocio_id, abierta_en, cerrada_en FROM jornadas_trabajador
                         WHERE trabajador_id = ? AND DATE(abierta_en) = ? AND cerrada_en IS NOT NULL
                         ORDER BY abierta_en DESC LIMIT 1",
                        [$trabajadorId, $datos['fecha']]
                    );
                    if ($jornadaExistente) {
                        $valorAnterior = [
                            'hora_entrada' => substr($jornadaExistente['abierta_en'], 11, 5),
                            'hora_salida' => substr($jornadaExistente['cerrada_en'], 11, 5),
                        ];
                        $valorPropuesto = ['negocio_id' => (int)$jornadaExistente['negocio_id'], 'hora_entrada' => $datos['hora_entrada'], 'hora_salida' => $datos['hora_salida']];
                        $id = AsistenciaCorreccion::crear($trabajadorId, 'ajuste_hora', $datos['fecha'], (int)$jornadaExistente['id'], $valorAnterior, $valorPropuesto, $datos['motivo'], (int)$usuario['id']);
                    } else {
                        $valorPropuesto = ['negocio_id' => $datos['negocio_id'], 'hora_entrada' => $datos['hora_entrada'], 'hora_salida' => $datos['hora_salida']];
                        $id = AsistenciaCorreccion::crear($trabajadorId, 'agregar_jornada', $datos['fecha'], null, null, $valorPropuesto, $datos['motivo'], (int)$usuario['id']);
                    }
                    \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'solicitar_correccion_asistencia', null,
                        'Solicitó una corrección de asistencia para el ' . \fecha_dmy($datos['fecha']) . " ({$datos['hora_entrada']}-{$datos['hora_salida']}). Motivo: {$datos['motivo']}",
                        null, 'correccion_asistencia', $id, (int)$valorPropuesto['negocio_id']);
                    Session::flash('exito', 'Solicitud enviada -- un administrador la va a revisar.');
                    \redirigir($this->urlActual($periodo, $desde, $hasta, $usaRango));
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $calculo = null;
        $semanas = [];
        if ($trabajador) {
            $calculo = AsistenciaCalculo::calcularRango((int)$trabajador['id'], $desde, $hasta);
            $semanas = AsistenciaCalculo::agruparPorSemana($calculo['dias']);
        }

        $misCorrecciones = $trabajador ? AsistenciaCorreccion::listarDeTrabajador((int)$trabajador['id']) : [];

        $csrfToken = Session::tokenCsrf();
        $urlFiltros = $this->queryFiltros($periodo, $desde, $hasta, $usaRango);

        View::render('mi_asistencia/index', compact(
            'usuario', 'trabajador', 'periodo', 'desde', 'hasta', 'usaRango', 'calculo', 'semanas', 'csrfToken',
            'negociosPropios', 'solicitud', 'mostrarFormSolicitud', 'error', 'exito', 'misCorrecciones', 'urlFiltros',
            'vistaDias', 'qsReporte'
        ));
    }

    private function queryFiltros(string $periodo, string $desde, string $hasta, bool $usaRango): string
    {
        $q = $usaRango ? ['desde' => $desde, 'hasta' => $hasta] : ['periodo' => $periodo];
        $q['vista_dias'] = Request::get('vista_dias') ?: 'todos';
        return http_build_query($q);
    }

    private function urlActual(string $periodo, string $desde, string $hasta, bool $usaRango): string
    {
        return 'mi_asistencia.php?' . $this->queryFiltros($periodo, $desde, $hasta, $usaRango);
    }

    /** @return array{0: array, 1: string} */
    private function validarSolicitud(array $post, array $negociosIdsValidos): array
    {
        $datos = [];

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $post['fecha'] ?? '')) {
            return [$datos, 'La fecha no es válida.'];
        }
        if ($post['fecha'] > date('Y-m-d')) {
            return [$datos, 'No se puede solicitar una corrección para una fecha futura.'];
        }
        $datos['fecha'] = $post['fecha'];

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $post['hora_entrada'] ?? '') || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $post['hora_salida'] ?? '')) {
            return [$datos, 'La hora de entrada y de salida son obligatorias.'];
        }
        if ($post['hora_entrada'] >= $post['hora_salida']) {
            return [$datos, 'La hora de entrada debe ser anterior a la de salida.'];
        }
        $datos['hora_entrada'] = $post['hora_entrada'];
        $datos['hora_salida'] = $post['hora_salida'];

        // Solo hace falta un negocio válido cuando ese día no tiene ninguna
        // marcación real (agregar_jornada) -- si ya existe una jornada ese
        // día, el negocio es el de esa jornada, no el que mande este campo.
        $negocioId = (int)($post['negocio_id'] ?? 0);
        if (!in_array($negocioId, $negociosIdsValidos, true)) {
            if (!$negociosIdsValidos) {
                return [$datos, 'No tienes ningún negocio asignado -- pídele a un administrador que te asigne uno antes de solicitar esto.'];
            }
            $negocioId = (int)$negociosIdsValidos[0];
        }
        $datos['negocio_id'] = $negocioId;

        if ($post['motivo'] === '') {
            return [$datos, 'Indica el motivo de la corrección.'];
        }
        $datos['motivo'] = $post['motivo'];

        return [$datos, ''];
    }
}
