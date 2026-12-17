<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use App\Models\AsistenciaCalculo;
use App\Models\Trabajador;
use App\Models\Usuario;
use RuntimeException;

/**
 * Modulo Asistencia -- Fase 5: planilla mensual de un trabajador (filtros
 * por trabajador/negocio/periodo o rango de fechas, agrupada por semana con
 * subtotales) + registro manual rapido de una jornada que no se marco en su
 * momento. Reusa el motor de calculo de la Fase 4 (App\Models\AsistenciaCalculo)
 * -- este Controlador no vuelve a calcular nada por su cuenta.
 *   asistencia_planilla.php -> index()
 */
final class AsistenciaPlanillaController extends BaseController
{
    private const MAX_DIAS_RANGO = 366;

    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $negociosTodos = Usuario::negociosTodos();
        $trabajadoresTodos = Trabajador::listado();

        $negocioId = Request::get('negocio_id') !== '' ? Request::entero('negocio_id') : null;
        $trabajadorId = Request::get('trabajador_id') !== '' ? Request::entero('trabajador_id') : null;
        $vistaDias = in_array(Request::get('vista_dias'), ['semana', 'finde'], true) ? Request::get('vista_dias') : 'todos';

        // El filtro de negocio acota la lista de trabajadores elegibles (solo
        // quienes tienen ese negocio asignado), ademas de pasarse al motor de
        // calculo para acotar turnos/marcaciones a ese negocio puntual.
        $trabajadores = $trabajadoresTodos;
        if ($negocioId !== null) {
            $trabajadores = array_values(array_filter(
                $trabajadoresTodos,
                fn($t) => in_array($negocioId, Usuario::negociosIdsDe((int)$t['usuario_id']), true)
            ));
        }
        if ($trabajadorId !== null && !in_array($trabajadorId, array_column($trabajadores, 'id'), true)) {
            $trabajadorId = null; // el filtro de negocio lo dejo afuera: no tiene sentido mantenerlo seleccionado
        }

        // Periodo: por defecto el mes en curso, en 'periodo' (YYYY-MM). Un
        // rango de fechas explicito (desde/hasta) tiene prioridad sobre el
        // periodo si viene completo y valido.
        $periodo = Request::get('periodo') ?: date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) $periodo = date('Y-m');
        $desdePeriodo = $periodo . '-01';
        $hastaPeriodo = date('Y-m-t', strtotime($desdePeriodo));

        $desde = Request::get('desde');
        $hasta = Request::get('hasta');
        $usaRango = preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) && $desde <= $hasta;
        if (!$usaRango) { $desde = $desdePeriodo; $hasta = $hastaPeriodo; }

        $error = '';
        if ((new \DateTime($hasta))->diff(new \DateTime($desde))->days > self::MAX_DIAS_RANGO) {
            $error = 'El rango de fechas es demasiado largo -- acótalo a un año o menos.';
            $desde = $desdePeriodo; $hasta = $hastaPeriodo; $usaRango = false;
        }

        $trabajador = $trabajadorId ? Trabajador::porId($trabajadorId) : null;
        $negociosAsignados = [];
        if ($trabajador) {
            $idsAsignados = Usuario::negociosIdsDe((int)$trabajador['usuario_id']);
            $negociosAsignados = array_values(array_filter($negociosTodos, fn($n) => in_array((int)$n['id'], $idsAsignados, true)));
        }

        $registroManual = ['fecha' => date('Y-m-d'), 'negocio_id' => $negociosAsignados[0]['id'] ?? '', 'hora_entrada' => '', 'hora_salida' => '', 'motivo' => ''];
        $mostrarFormManual = false;

        if ($trabajador && Request::metodo() === 'POST' && Request::post('accion') === 'registrar_manual') {
            $this->verificarCsrf($this->urlActual($trabajadorId, $negocioId, $periodo, $desde, $hasta, $usaRango, $vistaDias));
            $mostrarFormManual = true;

            $registroManual['fecha'] = Request::post('fecha');
            $registroManual['negocio_id'] = Request::post('negocio_id');
            $registroManual['hora_entrada'] = Request::post('hora_entrada');
            $registroManual['hora_salida'] = Request::post('hora_salida');
            $registroManual['motivo'] = trim((string)Request::post('motivo'));

            [$datos, $error] = $this->validarRegistroManual($registroManual, array_column($negociosAsignados, 'id'));
            if ($error === '') {
                try {
                    Trabajador::registrarJornadaManual(
                        $trabajadorId, $datos['negocio_id'], $datos['fecha'], $datos['hora_entrada'], $datos['hora_salida'], (int)$usuario['id']
                    );
                    \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'registrar_jornada_manual', null,
                        'Registró manualmente una jornada de ' . $trabajador['usuario_nombre'] . ' el ' . \fecha_dmy($datos['fecha'])
                        . " ({$datos['hora_entrada']}-{$datos['hora_salida']}). Motivo: {$datos['motivo']}",
                        null, 'trabajador', $trabajadorId);
                    \redirigir($this->urlActual($trabajadorId, $negocioId, $periodo, $desde, $hasta, $usaRango, $vistaDias));
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        }

        $calculo = null;
        $semanas = [];
        if ($trabajador) {
            $calculo = AsistenciaCalculo::calcularRango($trabajadorId, $desde, $hasta, $negocioId);
            $semanas = AsistenciaCalculo::agruparPorSemana($calculo['dias'], $vistaDias);
        }

        $urlFiltros = $this->queryFiltros($trabajadorId, $negocioId, $periodo, $desde, $hasta, $usaRango, $vistaDias);

        View::render('asistencia_planilla/index', compact(
            'usuario', 'negociosTodos', 'trabajadores', 'trabajador', 'trabajadorId', 'negocioId',
            'periodo', 'desde', 'hasta', 'usaRango', 'vistaDias', 'calculo', 'semanas', 'urlFiltros',
            'negociosAsignados', 'registroManual', 'mostrarFormManual', 'error'
        ));
    }

    /** Query string (sin "?") con todos los filtros actuales -- para el action del form de registro manual y el redirect tras guardarlo. */
    private function queryFiltros(?int $trabajadorId, ?int $negocioId, string $periodo, string $desde, string $hasta, bool $usaRango, string $vistaDias): string
    {
        $q = ['trabajador_id' => $trabajadorId, 'negocio_id' => $negocioId, 'vista_dias' => $vistaDias];
        if ($usaRango) { $q['desde'] = $desde; $q['hasta'] = $hasta; } else { $q['periodo'] = $periodo; }
        return http_build_query(array_filter($q, fn($v) => $v !== null && $v !== ''));
    }

    /** Arma la URL de vuelta con todos los filtros actuales, para el redirect tras guardar un registro manual. */
    private function urlActual(?int $trabajadorId, ?int $negocioId, string $periodo, string $desde, string $hasta, bool $usaRango, string $vistaDias): string
    {
        return 'asistencia_planilla.php?' . $this->queryFiltros($trabajadorId, $negocioId, $periodo, $desde, $hasta, $usaRango, $vistaDias);
    }

    /** @return array{0: array, 1: string} */
    private function validarRegistroManual(array $post, array $negociosIdsValidos): array
    {
        $datos = [];

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $post['fecha'] ?? '')) {
            return [$datos, 'La fecha no es válida.'];
        }
        if ($post['fecha'] > date('Y-m-d')) {
            return [$datos, 'No se puede registrar una jornada en una fecha futura.'];
        }
        $datos['fecha'] = $post['fecha'];

        $negocioId = (int)($post['negocio_id'] ?? 0);
        if (!in_array($negocioId, $negociosIdsValidos, true)) {
            return [$datos, 'Selecciona un negocio asignado a este trabajador.'];
        }
        $datos['negocio_id'] = $negocioId;

        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $post['hora_entrada'] ?? '') || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $post['hora_salida'] ?? '')) {
            return [$datos, 'La hora de entrada y de salida son obligatorias.'];
        }
        if ($post['hora_entrada'] >= $post['hora_salida']) {
            return [$datos, 'La hora de entrada debe ser anterior a la de salida (no se admiten jornadas manuales que crucen la medianoche).'];
        }
        $datos['hora_entrada'] = $post['hora_entrada'];
        $datos['hora_salida'] = $post['hora_salida'];

        if ($post['motivo'] === '') {
            return [$datos, 'Indica el motivo del registro manual (ej. "se olvidó marcar la entrada").'];
        }
        $datos['motivo'] = $post['motivo'];

        return [$datos, ''];
    }
}
