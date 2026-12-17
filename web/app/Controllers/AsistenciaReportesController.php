<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\AsistenciaCalculo;
use App\Models\AsistenciaReporte;
use App\Models\Negocio;
use App\Models\Trabajador;
use App\Models\Usuario;

/**
 * Modulo Asistencia -- Fase 7: Reportes (PDF para imprimir + Excel), por
 * trabajador o por negocio, en 4 modalidades ('todos'|'semana'|'finde'|
 * 'contractual'). Reusa AsistenciaCalculo/AsistenciaReporte, nunca vuelve a
 * calcular nada por su cuenta. "PDF" sigue el mismo criterio que el resto del
 * sitio (etiquetas_imprimir.php, ofertas_imprimir.php, etc.): una pagina
 * "desnuda" lista para Ctrl+P / Guardar como PDF del propio navegador -- no
 * se introduce ninguna libreria nueva de generacion de PDF.
 *
 * Acceso compartido ('asistencia' admin: cualquier trabajador/negocio;
 * 'mi_asistencia': SOLO su propia ficha, sin selector de negocio, mismo
 * criterio que MiAsistenciaController) -- el Controlador revalida esto en
 * cada metodo, nunca confia en lo que ya filtro la vista anterior.
 *   asistencia_reportes.php -> index()
 *   asistencia_reporte_imprimir.php -> imprimir()
 *   asistencia_reporte_excel.php -> excel()
 */
final class AsistenciaReportesController extends BaseController
{
    private const VISTAS = ['todos', 'semana', 'finde', 'contractual'];
    private const ESTADOS = [
        'trabajado' => 'Trabajado', 'ausente' => 'Ausente', 'jornada_incompleta' => 'Incompleta',
        'sin_turno_sin_marcar' => '—', 'futuro' => '—', 'en_curso' => 'En curso',
    ];

    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermisoAlguno(['asistencia', 'mi_asistencia']);
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        $esAdmin = \puede($usuario, 'asistencia');

        $negociosTodos = Usuario::negociosTodos();
        $trabajadoresTodos = $esAdmin ? Trabajador::listado() : [];
        $miTrabajador = Trabajador::porUsuarioId((int)$usuario['id']);

        [$periodo, $desde, $hasta, $usaRango] = $this->leerPeriodo();
        $negocioId = Request::get('negocio_id') !== '' ? Request::entero('negocio_id') : null;
        $trabajadorId = Request::get('trabajador_id') !== '' ? Request::entero('trabajador_id') : null;
        $vistaDias = in_array(Request::get('vista_dias'), self::VISTAS, true) ? Request::get('vista_dias') : 'todos';
        $tipo = Request::get('tipo') === 'negocio' ? 'negocio' : 'individual';

        if (!$esAdmin) {
            $trabajadorId = $miTrabajador ? (int)$miTrabajador['id'] : null;
            $negocioId = null;
            $tipo = 'individual';
        }

        View::render('asistencia_reportes/index', compact(
            'usuario', 'esAdmin', 'negociosTodos', 'trabajadoresTodos', 'miTrabajador',
            'periodo', 'desde', 'hasta', 'usaRango', 'negocioId', 'trabajadorId', 'vistaDias', 'tipo'
        ));
    }

    public function imprimir(array $parametros = []): void
    {
        $usuario = $this->exigirPermisoAlguno(['asistencia', 'mi_asistencia']);
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        [$tipo, $negocioId, $trabajadorId, $desde, $hasta, $vistaDias, $negocio, $trabajador] = $this->resolverParametros($usuario);

        if ($tipo === 'negocio') {
            $filas = AsistenciaReporte::porNegocio((int)$negocioId, $desde, $hasta, $vistaDias);
            View::render('asistencia_reportes/imprimir_negocio', compact(
                'negocio', 'desde', 'hasta', 'vistaDias', 'filas'
            ));
            return;
        }

        $calculo = AsistenciaReporte::diasDeTrabajador((int)$trabajadorId, $desde, $hasta, $negocioId);
        $semanas = AsistenciaCalculo::agruparPorSemana($calculo['dias'], $vistaDias);
        View::render('asistencia_reportes/imprimir_individual', compact(
            'trabajador', 'negocio', 'desde', 'hasta', 'vistaDias', 'semanas', 'calculo'
        ));
    }

    public function excel(array $parametros = []): void
    {
        $usuario = $this->exigirPermisoAlguno(['asistencia', 'mi_asistencia']);
        require_once dirname(__DIR__, 2) . '/lib/asistencia_excel.php';
        [$tipo, $negocioId, $trabajadorId, $desde, $hasta, $vistaDias, $negocio, $trabajador] = $this->resolverParametros($usuario);

        $encabezados = ['Fecha', 'Entrada', 'Salida', 'Normal (h)', 'Cambio turno (h)', 'Reemplazo (h)', 'Adicional (h)', 'Total (h)', 'Estado'];
        $anchos = [12, 9, 9, 11, 15, 12, 12, 10, 18];
        $filasXls = [['estilo' => 'encabezado', 'valores' => $encabezados]];
        $nombreArchivo = '';

        if ($tipo === 'negocio') {
            $porNegocio = AsistenciaReporte::porNegocio((int)$negocioId, $desde, $hasta, $vistaDias);
            foreach ($porNegocio as $bloque) {
                $filasXls[] = ['estilo' => 'destacado', 'valores' => [$bloque['trabajador_nombre']]];
                $this->agregarFilasTrabajador($filasXls, $bloque['semanas'], $bloque['totales']);
            }
            $nombreArchivo = 'asistencia_negocio_' . $negocioId . '_' . $desde . '_' . $hasta . '.xlsx';
        } else {
            $calculo = AsistenciaReporte::diasDeTrabajador((int)$trabajadorId, $desde, $hasta, $negocioId);
            $semanas = AsistenciaCalculo::agruparPorSemana($calculo['dias'], $vistaDias);
            $this->agregarFilasTrabajador($filasXls, $semanas, $calculo['totales']);
            $nombreArchivo = 'asistencia_trabajador_' . $trabajadorId . '_' . $desde . '_' . $hasta . '.xlsx';
        }

        $bytes = \generar_excel_asistencia('Asistencia', $filasXls, $anchos);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
    }

    /** Agrega al arreglo de filas Excel el detalle semana-por-semana + subtotal + total mensual de un trabajador, en el mismo orden que la vista impresa. */
    private function agregarFilasTrabajador(array &$filasXls, array $semanas, array $totales): void
    {
        foreach ($semanas as $semana) {
            foreach ($semana['dias'] as $fecha => $d) {
                $filasXls[] = ['valores' => [
                    $fecha, $d['entrada'] ?? '', $d['salida'] ?? '',
                    round($d['normal'] / 60, 2), round($d['cambio_turno'] / 60, 2),
                    round($d['reemplazo'] / 60, 2), round($d['adicional'] / 60, 2),
                    round($d['total'] / 60, 2), self::ESTADOS[$d['estado']] ?? $d['estado'],
                ]];
            }
            $filasXls[] = ['estilo' => 'destacado', 'valores' => [
                'Subtotal semana', '', '',
                round($semana['subtotal']['normal'] / 60, 2), round($semana['subtotal']['cambio_turno'] / 60, 2),
                round($semana['subtotal']['reemplazo'] / 60, 2), round($semana['subtotal']['adicional'] / 60, 2),
                round($semana['subtotal']['total'] / 60, 2), $semana['subtotal']['ausencias'] . ' inasistencia(s)',
            ]];
        }
        $filasXls[] = ['estilo' => 'destacado', 'valores' => [
            'TOTAL PERÍODO', '', '',
            round($totales['normal'] / 60, 2), round($totales['cambio_turno'] / 60, 2),
            round($totales['reemplazo'] / 60, 2), round($totales['adicional'] / 60, 2),
            round($totales['total'] / 60, 2), '',
        ]];
        $filasXls[] = ['valores' => []];
    }

    /**
     * Lee y valida tipo/negocio/trabajador/periodo/vista desde el GET actual,
     * revalidando el acceso: un usuario sin 'asistencia' (solo 'mi_asistencia')
     * nunca puede pedir el reporte de otro trabajador ni uno "por negocio".
     *
     * @return array{0:string,1:?int,2:?int,3:string,4:string,5:string,6:?array,7:?array}
     */
    private function resolverParametros(array $usuario): array
    {
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/permisos.php';
        $esAdmin = \puede($usuario, 'asistencia');

        $tipo = Request::get('tipo') === 'negocio' ? 'negocio' : 'individual';
        [, $desde, $hasta] = $this->leerPeriodo();
        $vistaDias = in_array(Request::get('vista_dias'), self::VISTAS, true) ? Request::get('vista_dias') : 'todos';

        if (!$esAdmin) {
            $tipo = 'individual';
            $miTrabajador = Trabajador::porUsuarioId((int)$usuario['id']);
            if (!$miTrabajador) \redirigir('home.php');
            return ['individual', null, (int)$miTrabajador['id'], $desde, $hasta, $vistaDias, null, $miTrabajador];
        }

        if ($tipo === 'negocio') {
            $negocioId = Request::entero('negocio_id');
            $negocio = $negocioId ? Negocio::porId($negocioId) : null;
            if (!$negocio) \redirigir('asistencia_reportes.php');
            return ['negocio', $negocioId, null, $desde, $hasta, $vistaDias, $negocio, null];
        }

        $trabajadorId = Request::entero('trabajador_id');
        $trabajador = $trabajadorId ? Trabajador::porId($trabajadorId) : null;
        if (!$trabajador) \redirigir('asistencia_reportes.php');
        $negocioId = Request::get('negocio_id') !== '' ? Request::entero('negocio_id') : null;
        $negocio = $negocioId ? Negocio::porId($negocioId) : null;
        return ['individual', $negocioId, $trabajadorId, $desde, $hasta, $vistaDias, $negocio, $trabajador];
    }

    /** @return array{0:string,1:string,2:string,3:bool} [$periodo, $desde, $hasta, $usaRango] */
    private function leerPeriodo(): array
    {
        $periodo = Request::get('periodo') ?: date('Y-m');
        if (!preg_match('/^\d{4}-\d{2}$/', $periodo)) $periodo = date('Y-m');
        $desdePeriodo = $periodo . '-01';
        $hastaPeriodo = date('Y-m-t', strtotime($desdePeriodo));

        $desde = Request::get('desde');
        $hasta = Request::get('hasta');
        $usaRango = (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) && (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) && $desde <= $hasta;
        if (!$usaRango) { $desde = $desdePeriodo; $hasta = $hastaPeriodo; }

        return [$periodo, $desde, $hasta, $usaRango];
    }
}
