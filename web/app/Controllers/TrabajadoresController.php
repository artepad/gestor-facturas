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
 * Modulo Asistencia -- Fases 2, 3 y 4: fichas de trabajador, jornadas
 * contractuales, patrones de turno recurrentes, turnos programados,
 * marcaciones reales (jornadas_trabajador) y el motor de calculo de horas.
 *   trabajadores.php            -> index()       (listado, solo admin)
 *   trabajador_form.php[?id=N]  -> formulario()   (crear/editar la FICHA; al
 *                                   crear, tambien pide la primera jornada
 *                                   contractual; al editar, la jornada NO se
 *                                   toca aqui -- ver ficha())
 *   trabajador.php?id=N         -> ficha()        (datos + negocios asignados
 *                                   de solo lectura + historial de jornadas +
 *                                   jornada nueva + patrones de turno +
 *                                   generar turnos + turno manual/reemplazo +
 *                                   marcar entrada/salida + calculo de horas)
 *
 * Los dias de la semana se identifican SIEMPRE lun..dom (jornadas
 * contractuales, CHAR(7)) o 1..7 ISO-8601 lunes..domingo (patrones de turno,
 * columna dia_semana) -- self::DIAS_LABEL sirve para las dos (indice 0-based
 * para jornadas, dia_semana-1 para patrones).
 */
final class TrabajadoresController extends BaseController
{
    private const DIAS = ['lun', 'mar', 'mie', 'jue', 'vie', 'sab', 'dom'];
    private const DIAS_LABEL = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
    private const TIPOS_TURNO = ['normal', 'cambio_turno', 'reemplazo', 'adicional'];
    private const MAX_DIAS_GENERAR = 180;

    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono(), chip_usuario()

        $trabajadores = Trabajador::listado();

        View::render('trabajadores/index', compact('usuario', 'trabajadores'));
    }

    public function formulario(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';

        $id = Request::entero('id');
        $trabajador = null;
        if ($id) {
            $trabajador = Trabajador::porId($id);
            if (!$trabajador) \redirigir('trabajadores.php');
        }

        $usuariosElegibles = Trabajador::usuariosElegibles($trabajador['usuario_id'] ?? null);

        $ficha = [
            'usuario_id' => $trabajador['usuario_id'] ?? 0,
            'rut_legal' => $trabajador['rut_legal'] ?? '',
            'fecha_ingreso' => $trabajador['fecha_ingreso'] ?? date('Y-m-d'),
            'fecha_termino' => $trabajador['fecha_termino'] ?? '',
            'activo' => $trabajador['activo'] ?? 1,
        ];
        $jornada = [
            'vigente_desde' => date('Y-m-d'),
            'horas_semanales' => '30',
            'dias' => ['lun', 'mar', 'mie', 'jue', 'vie'],
            'hora_entrada' => '', 'hora_salida' => '', 'notas' => '',
        ];

        $error = '';
        if (Request::metodo() === 'POST') {
            $this->verificarCsrf($id ? 'trabajador_form.php?id=' . $id : 'trabajador_form.php');

            $ficha['rut_legal'] = Request::post('rut_legal');
            $ficha['fecha_ingreso'] = Request::post('fecha_ingreso');
            $ficha['fecha_termino'] = Request::post('fecha_termino');
            $ficha['activo'] = isset($_POST['activo']) ? 1 : 0;

            if ($id) {
                // Editar ficha: nunca toca jornadas_contractuales.
                require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                $detalle = \cambios_json($trabajador, $ficha, ['rut_legal', 'fecha_ingreso', 'fecha_termino', 'activo']);
                Trabajador::actualizar($id, $ficha);
                \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'editar_trabajador', null,
                    'Editó la ficha de ' . $trabajador['usuario_nombre'], $detalle, 'trabajador', $id);
                \redirigir('trabajador.php?id=' . $id);
            } else {
                $usuarioId = Request::entero('usuario_id');
                $jornada['vigente_desde'] = Request::post('vigente_desde');
                $jornada['horas_semanales'] = Request::post('horas_semanales');
                $jornada['dias'] = array_values(array_intersect($_POST['dias'] ?? [], self::DIAS));
                $jornada['hora_entrada'] = Request::post('hora_entrada');
                $jornada['hora_salida'] = Request::post('hora_salida');
                $jornada['notas'] = Request::post('notas');
                $ficha['usuario_id'] = $usuarioId;

                $elegibleIds = array_column($usuariosElegibles, 'id');
                if (!$usuarioId || !in_array($usuarioId, $elegibleIds, true)) {
                    $error = 'Selecciona un usuario válido de la lista.';
                } else {
                    [$datosJornada, $error] = $this->validarJornada($jornada);
                    if ($error === '') {
                        try {
                            $nuevoId = Trabajador::crearConJornadaInicial($usuarioId, $ficha, $datosJornada, (int)$usuario['id']);
                            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                            $nombreUsuario = $usuariosElegibles[array_search($usuarioId, $elegibleIds, true)]['nombre'];
                            \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'crear_trabajador', null,
                                'Creó la ficha de trabajador de ' . $nombreUsuario, null, 'trabajador', $nuevoId);
                            \redirigir('trabajador.php?id=' . $nuevoId);
                        } catch (RuntimeException $e) {
                            $error = $e->getMessage();
                        }
                    }
                }
            }
        }

        $titulo = $id ? 'Editar trabajador' : 'Nuevo trabajador';

        $diasLabel = self::DIAS_LABEL;
        $diasClaves = self::DIAS;

        View::render('trabajadores/formulario', compact(
            'usuario', 'id', 'trabajador', 'ficha', 'jornada', 'usuariosElegibles', 'error', 'titulo',
            'diasLabel', 'diasClaves'
        ));
    }

    public function ficha(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('asistencia');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $id = Request::entero('id');
        $trabajador = $id ? Trabajador::porId($id) : null;
        if (!$trabajador) \redirigir('trabajadores.php');

        $negociosIds = Usuario::negociosIdsDe((int)$trabajador['usuario_id']);
        $negociosTodos = Usuario::negociosTodos();
        $negociosAsignados = array_values(array_filter($negociosTodos, fn($n) => in_array((int)$n['id'], $negociosIds, true)));
        $jornadas = Trabajador::jornadasDe($id);
        $patrones = Trabajador::patronesDe($id);
        $hoy = date('Y-m-d');
        $turnos = Trabajador::turnosProgramadosDe($id, $hoy, date('Y-m-d', strtotime('+60 days')));
        $turnosEliminados = Trabajador::turnosEliminadosDe($id, date('Y-m-d', strtotime('-60 days')), date('Y-m-d', strtotime('+60 days')));
        $otrosTrabajadores = Trabajador::listadoActivosExcepto($id);
        $jornadaAbierta = Trabajador::jornadaAbiertaDe($id);
        $jornadasReales = Trabajador::jornadasRealesDe($id, date('Y-m-d', strtotime('-14 days')), $hoy);
        $calculoDesde = date('Y-m-d', strtotime('-6 days'));
        $calculoHasta = $hoy;
        $calculo = null;

        $jornada = [
            'vigente_desde' => $hoy, 'horas_semanales' => '30',
            'dias' => ['lun', 'mar', 'mie', 'jue', 'vie'],
            'hora_entrada' => '', 'hora_salida' => '', 'notas' => '',
        ];
        $patron = [
            'negocio_id' => $negociosAsignados[0]['id'] ?? '', 'dia_semana' => '1',
            'hora_inicio' => '09:00', 'hora_fin' => '14:00',
            'alternancia' => 'semanal', 'semana_referencia' => '', 'vigente_desde' => $hoy,
        ];
        $turno = [
            'fecha' => $hoy, 'negocio_id' => $negociosAsignados[0]['id'] ?? '',
            'hora_inicio' => '09:00', 'hora_fin' => '14:00', 'tipo' => 'normal',
            'trabajador_reemplazado_id' => '', 'motivo' => '',
        ];
        $generarHasta = date('Y-m-d', strtotime('+56 days'));
        $resultadoGeneracion = null;

        $error = '';
        $mostrarFormJornada = false;
        $mostrarFormPatron = false;
        $mostrarFormTurno = false;
        $accion = Request::metodo() === 'POST' ? Request::post('accion') : '';

        if ($accion === 'agregar_jornada') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $mostrarFormJornada = true;

            $jornada['vigente_desde'] = Request::post('vigente_desde');
            $jornada['horas_semanales'] = Request::post('horas_semanales');
            $jornada['dias'] = array_values(array_intersect($_POST['dias'] ?? [], self::DIAS));
            $jornada['hora_entrada'] = Request::post('hora_entrada');
            $jornada['hora_salida'] = Request::post('hora_salida');
            $jornada['notas'] = Request::post('notas');

            [$datosJornada, $error] = $this->validarJornada($jornada);
            if ($error === '') {
                try {
                    Trabajador::crearJornadaContractual($id, $datosJornada, (int)$usuario['id']);
                    \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'agregar_jornada_contractual', null,
                        'Agregó una jornada contractual a ' . $trabajador['usuario_nombre']
                        . ' (vigente desde ' . \fecha_dmy($datosJornada['vigente_desde']) . ')',
                        null, 'trabajador', $id);
                    \redirigir('trabajador.php?id=' . $id);
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        } elseif ($accion === 'crear_patron') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $mostrarFormPatron = true;

            $patron['negocio_id'] = Request::post('negocio_id');
            $patron['dia_semana'] = Request::post('dia_semana');
            $patron['hora_inicio'] = Request::post('hora_inicio');
            $patron['hora_fin'] = Request::post('hora_fin');
            $patron['alternancia'] = Request::post('alternancia');
            $patron['semana_referencia'] = Request::post('semana_referencia');
            $patron['vigente_desde'] = Request::post('vigente_desde');

            [$datosPatron, $error] = $this->validarPatron($patron, $negociosIds);
            if ($error === '') {
                $nuevoId = Trabajador::crearPatron($id, $datosPatron, (int)$usuario['id']);
                $diaLabel = self::DIAS_LABEL[$datosPatron['dia_semana'] - 1];
                \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'crear_patron_turno', null,
                    'Agregó un patrón de turno a ' . $trabajador['usuario_nombre'] . " ($diaLabel {$datosPatron['hora_inicio']}-{$datosPatron['hora_fin']})",
                    null, 'trabajador', $id);
                \redirigir('trabajador.php?id=' . $id);
            }
        } elseif ($accion === 'desactivar_patron') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $patronId = Request::entero('patron_id');
            Trabajador::desactivarPatron($patronId, $id);
            \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'desactivar_patron_turno', null,
                'Desactivó un patrón de turno de ' . $trabajador['usuario_nombre'], null, 'trabajador', $id);
            \redirigir('trabajador.php?id=' . $id);
        } elseif ($accion === 'generar_turnos') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $generarHasta = Request::post('generar_hasta');
            $limite = date('Y-m-d', strtotime('+' . self::MAX_DIAS_GENERAR . ' days'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $generarHasta) || $generarHasta <= $hoy) {
                $error = 'La fecha "generar hasta" no es válida.';
            } elseif ($generarHasta > $limite) {
                $error = 'No se pueden generar turnos a más de ' . self::MAX_DIAS_GENERAR . ' días. Genera por tramos.';
            } else {
                $resultadoGeneracion = Trabajador::generarTurnos($id, $generarHasta, (int)$usuario['id']);
                \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'generar_turnos', null,
                    'Generó turnos para ' . $trabajador['usuario_nombre'] . " hasta " . \fecha_dmy($generarHasta)
                    . " ({$resultadoGeneracion['generados']} nuevos, {$resultadoGeneracion['omitidos_duplicado']} ya existían,"
                    . " {$resultadoGeneracion['omitidos_superpuesto']} omitidos por superposición,"
                    . " {$resultadoGeneracion['omitidos_cerrado']} omitidos por período cerrado)",
                    null, 'trabajador', $id);
                $turnos = Trabajador::turnosProgramadosDe($id, $hoy, date('Y-m-d', strtotime('+60 days')));
            }
        } elseif ($accion === 'crear_turno') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $mostrarFormTurno = true;

            $turno['fecha'] = Request::post('fecha');
            $turno['negocio_id'] = Request::post('negocio_id');
            $turno['hora_inicio'] = Request::post('hora_inicio');
            $turno['hora_fin'] = Request::post('hora_fin');
            $turno['tipo'] = Request::post('tipo');
            $turno['trabajador_reemplazado_id'] = Request::post('trabajador_reemplazado_id');
            $turno['motivo'] = Request::post('motivo');

            [$datosTurno, $error] = $this->validarTurno($turno, $negociosIds, $id, $otrosTrabajadores);
            if ($error === '') {
                try {
                    Trabajador::crearTurnoManual($id, $datosTurno, (int)$usuario['id']);
                    $accionAud = in_array($datosTurno['tipo'], ['reemplazo', 'cambio_turno'], true) ? 'crear_turno_reemplazo' : 'crear_turno_programado';
                    \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', $accionAud, null,
                        'Agregó un turno (' . $datosTurno['tipo'] . ') a ' . $trabajador['usuario_nombre']
                        . ' el ' . \fecha_dmy($datosTurno['fecha']) . " {$datosTurno['hora_inicio']}-{$datosTurno['hora_fin']}",
                        null, 'trabajador', $id);
                    \redirigir('trabajador.php?id=' . $id);
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        } elseif ($accion === 'eliminar_turno') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $turnoId = Request::entero('turno_id');
            Trabajador::eliminarTurno($turnoId, $id);
            \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'eliminar_turno_programado', null,
                'Eliminó un turno programado de ' . $trabajador['usuario_nombre']
                . ' (se puede restaurar desde "Turnos eliminados")', null, 'trabajador', $id);
            \redirigir('trabajador.php?id=' . $id);
        } elseif ($accion === 'restaurar_turno') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $turnoId = Request::entero('turno_id');
            try {
                Trabajador::restaurarTurno($turnoId, $id);
                \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'restaurar_turno_programado', null,
                    'Restauró un turno programado de ' . $trabajador['usuario_nombre'], null, 'trabajador', $id);
                \redirigir('trabajador.php?id=' . $id);
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        } elseif ($accion === 'marcar_entrada') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            $negocioId = Request::entero('negocio_id');
            if (!in_array($negocioId, $negociosIds, true)) {
                $error = 'Ese negocio no está asignado a este trabajador.';
            } else {
                try {
                    Trabajador::marcarEntrada($id, $negocioId, (int)$usuario['id']);
                    \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'marcar_entrada', null,
                        'Marcó entrada de ' . $trabajador['usuario_nombre'], null, 'trabajador', $id);
                    \redirigir('trabajador.php?id=' . $id);
                } catch (RuntimeException $e) {
                    $error = $e->getMessage();
                }
            }
        } elseif ($accion === 'marcar_salida') {
            $this->verificarCsrf('trabajador.php?id=' . $id);
            try {
                Trabajador::marcarSalida($id, (int)$usuario['id']);
                \registrar_auditoria(Database::pdo(), $usuario, 'asistencia', 'marcar_salida', null,
                    'Marcó salida de ' . $trabajador['usuario_nombre'], null, 'trabajador', $id);
                \redirigir('trabajador.php?id=' . $id);
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        } elseif ($accion === 'calcular_horas') {
            $calculoDesde = Request::post('calculo_desde');
            $calculoHasta = Request::post('calculo_hasta');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $calculoDesde) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $calculoHasta) || $calculoDesde > $calculoHasta) {
                $error = 'El rango de fechas para calcular no es válido.';
            } else {
                $calculo = AsistenciaCalculo::calcularRango($id, $calculoDesde, $calculoHasta);
            }
        }

        $diasLabel = self::DIAS_LABEL;
        $diasClaves = self::DIAS;
        $tiposTurno = self::TIPOS_TURNO;

        View::render('trabajadores/ficha', compact(
            'usuario', 'id', 'trabajador', 'negociosIds', 'negociosTodos', 'negociosAsignados', 'jornadas',
            'jornada', 'patrones', 'patron', 'turnos', 'turno', 'turnosEliminados', 'otrosTrabajadores', 'generarHasta', 'resultadoGeneracion',
            'jornadaAbierta', 'jornadasReales', 'calculoDesde', 'calculoHasta', 'calculo',
            'error', 'mostrarFormJornada', 'mostrarFormPatron', 'mostrarFormTurno', 'diasLabel', 'diasClaves', 'tiposTurno'
        ));
    }

    /**
     * Valida los campos de una jornada contractual (compartido entre crear
     * ficha+jornada inicial y agregar una jornada nueva desde la ficha).
     * Devuelve [datosListosParaElModelo, errorOVacio].
     */
    private function validarJornada(array $post): array
    {
        $vigenteDesde = $post['vigente_desde'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $vigenteDesde)) {
            return [[], 'La fecha de inicio de vigencia no es válida.'];
        }

        $horas = str_replace(',', '.', $post['horas_semanales']);
        if (!is_numeric($horas) || (float)$horas <= 0 || (float)$horas > 80) {
            return [[], 'Las horas semanales deben ser un número mayor a 0 y hasta 80.'];
        }

        if (!$post['dias']) {
            return [[], 'Selecciona al menos un día laboral.'];
        }
        $diasChar = '';
        foreach (self::DIAS as $d) {
            $diasChar .= in_array($d, $post['dias'], true) ? '1' : '0';
        }

        $horaEntrada = $post['hora_entrada'] !== '' ? $post['hora_entrada'] : null;
        $horaSalida = $post['hora_salida'] !== '' ? $post['hora_salida'] : null;
        foreach ([$horaEntrada, $horaSalida] as $h) {
            if ($h !== null && !preg_match('/^\d{2}:\d{2}$/', $h)) {
                return [[], 'El horario de entrada/salida no es válido.'];
            }
        }

        return [[
            'vigente_desde' => $vigenteDesde,
            'horas_semanales' => (float)$horas,
            'dias_laborales' => $diasChar,
            'hora_entrada' => $horaEntrada,
            'hora_salida' => $horaSalida,
            'notas' => $post['notas'],
        ], ''];
    }

    /**
     * Valida un patrón de turno recurrente. $negociosIds son los negocios
     * donde este trabajador está asignado (Usuario::negociosIdsDe) -- un
     * patrón solo se puede crear en uno de ellos.
     */
    private function validarPatron(array $post, array $negociosIds): array
    {
        $negocioId = (int)$post['negocio_id'];
        if (!in_array($negocioId, $negociosIds, true)) {
            return [[], 'Elige uno de los negocios asignados a este trabajador.'];
        }

        $diaSemana = (int)$post['dia_semana'];
        if ($diaSemana < 1 || $diaSemana > 7) {
            return [[], 'Día de la semana no válido.'];
        }

        if (!preg_match('/^\d{2}:\d{2}$/', $post['hora_inicio']) || !preg_match('/^\d{2}:\d{2}$/', $post['hora_fin'])) {
            return [[], 'El horario no es válido.'];
        }
        if ($post['hora_inicio'] >= $post['hora_fin']) {
            return [[], 'La hora de término debe ser posterior a la de inicio (no se admiten turnos que crucen la medianoche).'];
        }

        $alternancia = $post['alternancia'];
        if (!in_array($alternancia, ['semanal', 'par', 'impar'], true)) {
            return [[], 'Tipo de alternancia no válido.'];
        }
        $semanaReferencia = $post['semana_referencia'] !== '' ? $post['semana_referencia'] : null;
        if ($alternancia !== 'semanal') {
            if (!$semanaReferencia || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $semanaReferencia)) {
                return [[], 'Para alternar semanas, indica la fecha del primer turno de la alternancia (el fin de semana desde el cual empieza).'];
            }
            if ((int)date('N', strtotime($semanaReferencia)) !== $diaSemana) {
                return [[], 'La fecha de referencia debe caer en el mismo día de la semana elegido arriba.'];
            }
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $post['vigente_desde'])) {
            return [[], 'La fecha de inicio del patrón no es válida.'];
        }

        return [[
            'negocio_id' => $negocioId,
            'dia_semana' => $diaSemana,
            'hora_inicio' => $post['hora_inicio'],
            'hora_fin' => $post['hora_fin'],
            'alternancia' => $alternancia,
            'semana_referencia' => $semanaReferencia,
            'vigente_desde' => $post['vigente_desde'],
        ], ''];
    }

    /**
     * Valida un turno programado manual (normal/cambio_turno/reemplazo/
     * adicional). $otrosTrabajadores es la lista de candidatos a
     * "trabajador reemplazado" (Trabajador::listadoActivosExcepto).
     */
    private function validarTurno(array $post, array $negociosIds, int $trabajadorId, array $otrosTrabajadores): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $post['fecha'])) {
            return [[], 'La fecha del turno no es válida.'];
        }

        $negocioId = (int)$post['negocio_id'];
        if (!in_array($negocioId, $negociosIds, true)) {
            return [[], 'Elige uno de los negocios asignados a este trabajador.'];
        }

        if (!preg_match('/^\d{2}:\d{2}$/', $post['hora_inicio']) || !preg_match('/^\d{2}:\d{2}$/', $post['hora_fin'])) {
            return [[], 'El horario no es válido.'];
        }
        if ($post['hora_inicio'] >= $post['hora_fin']) {
            return [[], 'La hora de término debe ser posterior a la de inicio (no se admiten turnos que crucen la medianoche).'];
        }

        if (!in_array($post['tipo'], self::TIPOS_TURNO, true)) {
            return [[], 'Tipo de turno no válido.'];
        }

        $reemplazadoId = $post['trabajador_reemplazado_id'] !== '' ? (int)$post['trabajador_reemplazado_id'] : null;
        $motivo = trim($post['motivo']);
        $requiereReemplazado = in_array($post['tipo'], ['reemplazo', 'cambio_turno'], true);
        if ($requiereReemplazado) {
            $idsValidos = array_column($otrosTrabajadores, 'id');
            if (!$reemplazadoId || !in_array($reemplazadoId, $idsValidos, true)) {
                return [[], 'Indica a qué trabajador se reemplaza.'];
            }
            if ($motivo === '') {
                return [[], 'Indica el motivo del reemplazo o cambio de turno.'];
            }
        } else {
            $reemplazadoId = null;
        }
        if ($reemplazadoId === $trabajadorId) {
            return [[], 'Un trabajador no puede reemplazarse a sí mismo.'];
        }

        return [[
            'fecha' => $post['fecha'],
            'negocio_id' => $negocioId,
            'hora_inicio' => $post['hora_inicio'],
            'hora_fin' => $post['hora_fin'],
            'tipo' => $post['tipo'],
            'trabajador_reemplazado_id' => $reemplazadoId,
            'motivo' => $motivo !== '' ? $motivo : null,
        ], ''];
    }
}
