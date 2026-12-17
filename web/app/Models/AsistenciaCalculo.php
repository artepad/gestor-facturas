<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Motor de calculo de horas trabajadas (Fase 4 del modulo Asistencia,
 * ampliado en la Fase 5 para alimentar la planilla: filtro opcional por
 * negocio, entrada/salida representativas del dia y los estados
 * futuro/en_curso). Solo LEE jornadas_trabajador (marcaciones reales) y
 * turnos_programados (el plan) -- nunca escribe nada, y nunca toca
 * caja_sesiones/caja_movimientos: los dos mundos quedan completamente
 * independientes, a proposito.
 *
 * Fase 6 (simplificacion a pedido del dueño): se eliminó el descuento
 * automático de colación -- las horas trabajadas se calculan únicamente
 * a partir de las marcaciones reales (entrada/salida), tantas como la
 * trabajadora haya registrado en el día; un quiebre real entre dos
 * marcaciones (ej. para almorzar) ya queda fuera del cálculo por
 * construcción, sin necesidad de ninguna resta contractual aparte.
 *
 * Fase 8: las correcciones de asistencia APROBADAS (App\Models\AsistenciaCorreccion)
 * se superponen acá mismo, antes de particionar por día -- nunca tocan
 * jornadas_trabajador. Así es el único lugar donde una corrección aprobada
 * cambia un cálculo, y automáticamente también en todo lo que reusa este
 * motor (planilla, Mi asistencia, Reportes, Cierre).
 */
final class AsistenciaCalculo
{
    /**
     * Calcula, dia por dia, los minutos trabajados de un trabajador entre
     * $desde y $hasta (ambos 'Y-m-d', inclusive), separados en
     * normal/cambio_turno/reemplazo/adicional, mas el estado visible de
     * cada dia y una entrada/salida representativa (para mostrar en la
     * planilla). Tambien devuelve los totales agregados del rango completo
     * (lunes-viernes, fin de semana, total).
     *
     * $negocioId filtra turnos y marcaciones a un solo negocio (si el
     * trabajador cubre mas de uno) -- null calcula sobre todos.
     *
     * Reglas clave (ver el comentario grande sobre jornadas_trabajador en
     * lib/esquema.sql para el porque de cada una):
     * - Una jornada real sin cerrar (marcacion incompleta) NO se calcula.
     * - Un minuto trabajado que cae dentro de un turno programado se
     *   atribuye al tipo de ese turno; un minuto trabajado que no cae en
     *   ningun turno programado se atribuye a "adicional" (hora extra no
     *   agendada).
     * - No hay ningun descuento automatico de colacion: las horas
     *   trabajadas salen unicamente de las marcaciones reales (entrada y
     *   salida), tantas como la trabajadora haya registrado ese dia. Un
     *   quiebre real entre dos marcaciones (ej. fue a almorzar) ya queda
     *   fuera del calculo por construccion (el hueco entre tramos nunca se
     *   cuenta), sin resta contractual aparte.
     * - Un dia con turno programado pero sin ninguna marcacion real queda
     *   en 0 minutos: "ausente" si ya pasó (o si el turno de hoy ya
     *   terminó), "en_curso" si es hoy y el turno todavía no termina,
     *   "futuro" si la fecha es posterior a hoy -- nunca se adivina una
     *   inasistencia de un dia que todavia no termina o que no ha llegado.
     */
    public static function calcularRango(int $trabajadorId, string $desde, string $hasta, ?int $negocioId = null): array
    {
        $paramsJ = [$trabajadorId, $hasta, $desde];
        $sqlJ = "SELECT * FROM jornadas_trabajador
                 WHERE trabajador_id = ? AND DATE(abierta_en) <= ? AND (cerrada_en IS NULL OR DATE(cerrada_en) >= ?)";
        if ($negocioId !== null) { $sqlJ .= " AND negocio_id = ?"; $paramsJ[] = $negocioId; }
        $jornadasReales = Database::todos($sqlJ . " ORDER BY abierta_en", $paramsJ);

        $paramsT = [$trabajadorId, $desde, $hasta];
        $sqlT = "SELECT fecha, hora_inicio, hora_fin, tipo FROM turnos_programados
                 WHERE trabajador_id = ? AND fecha BETWEEN ? AND ? AND eliminado_en IS NULL";
        if ($negocioId !== null) { $sqlT .= " AND negocio_id = ?"; $paramsT[] = $negocioId; }
        $turnos = Database::todos($sqlT . " ORDER BY fecha, hora_inicio", $paramsT);

        $turnosPorDia = [];
        foreach ($turnos as $t) {
            $turnosPorDia[$t['fecha']][] = $t;
        }

        $correcciones = AsistenciaCorreccion::aprobadasParaCalculo($trabajadorId, $desde, $hasta);
        foreach ($jornadasReales as &$j) {
            if (isset($correcciones['por_jornada'][(int)$j['id']])) {
                $vp = $correcciones['por_jornada'][(int)$j['id']];
                $fechaJornada = substr($j['abierta_en'], 0, 10);
                $j['abierta_en'] = $fechaJornada . ' ' . $vp['hora_entrada'] . ':00';
                $j['cerrada_en'] = $fechaJornada . ' ' . $vp['hora_salida'] . ':00';
            }
        }
        unset($j);
        foreach ($correcciones['por_fecha'] as $fechaCorregida => $vp) {
            if ($negocioId !== null && (int)($vp['negocio_id'] ?? 0) !== $negocioId) continue;
            $jornadasReales[] = [
                'id' => null, 'negocio_id' => $vp['negocio_id'] ?? null,
                'abierta_en' => $fechaCorregida . ' ' . $vp['hora_entrada'] . ':00',
                'cerrada_en' => $fechaCorregida . ' ' . $vp['hora_salida'] . ':00',
            ];
        }

        $tramosPorDia = [];
        foreach ($jornadasReales as $j) {
            if ($j['cerrada_en'] === null) continue; // jornada incompleta: no se calcula
            foreach (self::partirPorDia($j['abierta_en'], $j['cerrada_en']) as $fecha => $tramo) {
                $tramosPorDia[$fecha][] = $tramo;
            }
        }

        $contractualesPorFecha = self::diasContractualesPorFecha($trabajadorId, $desde, $hasta);

        $ahora = new \DateTime('now');
        $hoy = $ahora->format('Y-m-d');
        $minutoAhora = (int)$ahora->format('H') * 60 + (int)$ahora->format('i');

        $dias = [];
        $totales = ['normal' => 0, 'cambio_turno' => 0, 'reemplazo' => 0, 'adicional' => 0,
                    'semana' => 0, 'fin_de_semana' => 0, 'total' => 0];

        $cursor = new \DateTime($desde);
        $fin = new \DateTime($hasta);
        while ($cursor <= $fin) {
            $fecha = $cursor->format('Y-m-d');
            $esFinde = (int)$cursor->format('N') >= 6;

            $tramos = $tramosPorDia[$fecha] ?? [];
            usort($tramos, fn($a, $b) => $a[0] <=> $b[0]);

            $minutos = ['normal' => 0, 'cambio_turno' => 0, 'reemplazo' => 0, 'adicional' => 0];
            $turnosDia = $turnosPorDia[$fecha] ?? [];
            foreach ($tramos as [$ini, $finTramo]) {
                $atribuido = self::atribuirMinutos($ini, $finTramo, $turnosDia);
                foreach ($atribuido as $tipo => $min) {
                    $minutos[$tipo] += $min;
                }
            }

            $totalDia = array_sum($minutos);

            if ($totalDia > 0) {
                $estado = 'trabajado';
            } elseif (self::seAbrioSinCerrarEse($jornadasReales, $fecha)) {
                $estado = 'jornada_incompleta';
            } elseif ($fecha > $hoy) {
                $estado = 'futuro';
            } elseif ($fecha === $hoy && $turnosDia && $minutoAhora < max(array_map(fn($t) => self::horaAMinutos($t['hora_fin']), $turnosDia))) {
                $estado = 'en_curso';
            } elseif ($turnosDia) {
                $estado = 'ausente';
            } else {
                $estado = 'sin_turno_sin_marcar';
            }

            $entrada = $tramos ? self::minutosAHora($tramos[0][0]) : null;
            $salida = $tramos ? self::minutosAHora(end($tramos)[1]) : null;

            $dias[$fecha] = $minutos + [
                'total' => $totalDia, 'estado' => $estado, 'es_fin_de_semana' => $esFinde,
                'entrada' => $entrada, 'salida' => $salida,
                'es_dia_contractual' => $contractualesPorFecha[$fecha] ?? false,
            ];

            foreach (['normal', 'cambio_turno', 'reemplazo', 'adicional'] as $tipo) {
                $totales[$tipo] += $minutos[$tipo];
            }
            $totales['total'] += $totalDia;
            $totales[$esFinde ? 'fin_de_semana' : 'semana'] += $totalDia;

            $cursor->modify('+1 day');
        }

        return ['dias' => $dias, 'totales' => $totales];
    }

    /** Parte [abiertaEn, cerradaEn) en tramos [inicioMin,finMin) por dia calendario (minutos desde medianoche de ese dia). */
    private static function partirPorDia(string $abiertaEn, string $cerradaEn): array
    {
        $tramos = [];
        $cursor = new \DateTime($abiertaEn);
        $final = new \DateTime($cerradaEn);
        while ($cursor < $final) {
            $medianocheSiguiente = (clone $cursor)->setTime(0, 0, 0)->modify('+1 day');
            $corte = $medianocheSiguiente < $final ? $medianocheSiguiente : $final;
            $fecha = $cursor->format('Y-m-d');
            $inicioMin = (int)$cursor->format('H') * 60 + (int)$cursor->format('i');
            $finMin = ($corte == $medianocheSiguiente) ? 1440 : ((int)$corte->format('H') * 60 + (int)$corte->format('i'));
            $tramos[$fecha] = [$inicioMin, $finMin];
            $cursor = $corte;
        }
        return $tramos;
    }

    /** Atribuye los minutos [iniMin,finMin) a los turnos programados ese dia; lo no cubierto por ningun turno es "adicional". */
    private static function atribuirMinutos(int $iniMin, int $finMin, array $turnosDia): array
    {
        $resultado = ['normal' => 0, 'cambio_turno' => 0, 'reemplazo' => 0, 'adicional' => 0];
        $cubierto = 0;
        foreach ($turnosDia as $t) {
            $tIni = self::horaAMinutos($t['hora_inicio']);
            $tFin = self::horaAMinutos($t['hora_fin']);
            $ini = max($iniMin, $tIni);
            $fin = min($finMin, $tFin);
            if ($ini < $fin) {
                $resultado[$t['tipo']] += ($fin - $ini);
                $cubierto += ($fin - $ini);
            }
        }
        $resultado['adicional'] += ($finMin - $iniMin) - $cubierto;
        return $resultado;
    }

    private static function horaAMinutos(string $hora): int
    {
        [$h, $m] = explode(':', $hora);
        return ((int)$h) * 60 + (int)$m;
    }

    /** Minutos desde medianoche -> "HH:MM" (1440 = medianoche del dia siguiente, por una jornada que cruzo la noche). */
    private static function minutosAHora(int $minutos): string
    {
        $minutos = $minutos % 1440;
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    /** Vigencia de jornada contractual (dias_laborales) de cada fecha del rango -- Fase 7, modalidad "dias contractuales" de los reportes. */
    private static function diasContractualesPorFecha(int $trabajadorId, string $desde, string $hasta): array
    {
        $contratos = Database::todos(
            "SELECT vigente_desde, vigente_hasta, dias_laborales FROM jornadas_contractuales
             WHERE trabajador_id = ? AND vigente_desde <= ? AND (vigente_hasta IS NULL OR vigente_hasta >= ?)
             ORDER BY vigente_desde",
            [$trabajadorId, $hasta, $desde]
        );
        $porFecha = [];
        $cursor = new \DateTime($desde);
        $fin = new \DateTime($hasta);
        while ($cursor <= $fin) {
            $fecha = $cursor->format('Y-m-d');
            $diaSemana = (int)$cursor->format('N'); // 1=lunes..7=domingo
            foreach ($contratos as $c) {
                if ($fecha >= $c['vigente_desde'] && ($c['vigente_hasta'] === null || $fecha <= $c['vigente_hasta'])) {
                    $porFecha[$fecha] = ($c['dias_laborales'][$diaSemana - 1] ?? '0') === '1';
                    break;
                }
            }
            $cursor->modify('+1 day');
        }
        return $porFecha;
    }

    /**
     * Agrupa los dias de calcularRango() en semanas ISO (lunes a domingo),
     * filtrando las filas visibles segun $vistaDias
     * ('todos'|'semana'|'finde'|'contractual') y calculando el subtotal de
     * cada semana SOLO sobre las filas visibles (asi el subtotal siempre
     * coincide con lo que se ve en esa tabla). Compartido entre la planilla
     * (Fase 5), Mi asistencia (Fase 6) y los Reportes (Fase 7). La modalidad
     * 'contractual' muestra solo los dias que, segun el contrato vigente
     * (o el snapshot congelado si el periodo ya esta cerrado -- ver
     * App\Models\AsistenciaCierre), eran dia laboral para ese trabajador.
     */
    public static function agruparPorSemana(array $dias, string $vistaDias = 'todos'): array
    {
        $semanas = [];
        foreach ($dias as $fecha => $d) {
            if ($vistaDias === 'semana' && $d['es_fin_de_semana']) continue;
            if ($vistaDias === 'finde' && !$d['es_fin_de_semana']) continue;
            if ($vistaDias === 'contractual' && empty($d['es_dia_contractual'])) continue;

            $lunes = new \DateTime($fecha);
            $lunes->modify('-' . ((int)$lunes->format('N') - 1) . ' days');
            $clave = $lunes->format('Y-m-d');

            if (!isset($semanas[$clave])) {
                $semanas[$clave] = ['desde' => $clave, 'dias' => [], 'subtotal' => [
                    'normal' => 0, 'cambio_turno' => 0, 'reemplazo' => 0, 'adicional' => 0, 'total' => 0, 'ausencias' => 0,
                ]];
            }
            $semanas[$clave]['dias'][$fecha] = $d;
            foreach (['normal', 'cambio_turno', 'reemplazo', 'adicional'] as $tipo) {
                $semanas[$clave]['subtotal'][$tipo] += $d[$tipo];
            }
            $semanas[$clave]['subtotal']['total'] += $d['total'];
            if ($d['estado'] === 'ausente') $semanas[$clave]['subtotal']['ausencias']++;
        }
        return array_values($semanas);
    }

    /** ¿Hubo una jornada abierta ese día que se quedó sin cerrar (marcación incompleta)? */
    private static function seAbrioSinCerrarEse(array $jornadasReales, string $fecha): bool
    {
        foreach ($jornadasReales as $j) {
            if ($j['cerrada_en'] === null && substr($j['abierta_en'], 0, 10) === $fecha) {
                return true;
            }
        }
        return false;
    }
}
