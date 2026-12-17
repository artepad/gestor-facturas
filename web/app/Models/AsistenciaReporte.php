<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Datos para los Reportes de asistencia (Fase 7): individuales por
 * trabajador y generales por negocio, en las 4 modalidades ('todos'|
 * 'semana'|'finde'|'contractual' -- ver AsistenciaCalculo::agruparPorSemana).
 *
 * Para cada día del rango pedido, usa el snapshot congelado de
 * cierre_asistencia_detalle si ese día ya quedó dentro de un cierre para el
 * mismo $negocioId exacto (null incluido -- un cierre general solo cubre un
 * reporte que también pide "todos los negocios"; un cierre de un negocio
 * puntual solo cubre un reporte de ESE negocio) -- así el informe es
 * reproducible para lo ya cerrado y sigue reflejando contratos/turnos
 * vigentes para lo que todavía no se cerró. Nunca duplica el cálculo de
 * AsistenciaCalculo: solo lo complementa con el snapshot cuando corresponde.
 */
final class AsistenciaReporte
{
    /** Días + totales de UN trabajador, con el snapshot congelado superpuesto donde aplique. */
    public static function diasDeTrabajador(int $trabajadorId, string $desde, string $hasta, ?int $negocioId): array
    {
        $calculo = AsistenciaCalculo::calcularRango($trabajadorId, $desde, $hasta, $negocioId);
        $dias = $calculo['dias'];

        $snapshot = Database::todos(
            "SELECT d.* FROM cierre_asistencia_detalle d
             JOIN cierres_asistencia c ON c.id = d.cierre_id
             WHERE d.trabajador_id = ? AND d.fecha BETWEEN ? AND ? AND c.negocio_id <=> ?",
            [$trabajadorId, $desde, $hasta, $negocioId]
        );
        foreach ($snapshot as $s) {
            $fecha = $s['fecha'];
            if (!isset($dias[$fecha])) continue;
            $dias[$fecha] = [
                'normal' => (int)$s['minutos_normal'], 'cambio_turno' => (int)$s['minutos_cambio_turno'],
                'reemplazo' => (int)$s['minutos_reemplazo'], 'adicional' => (int)$s['minutos_adicional'],
                'total' => (int)$s['minutos_total'], 'estado' => $s['estado'],
                'es_fin_de_semana' => $dias[$fecha]['es_fin_de_semana'],
                'entrada' => $s['entrada'], 'salida' => $s['salida'],
                'es_dia_contractual' => (bool)$s['es_dia_contractual'],
            ];
        }

        $totales = ['normal' => 0, 'cambio_turno' => 0, 'reemplazo' => 0, 'adicional' => 0,
                    'semana' => 0, 'fin_de_semana' => 0, 'total' => 0];
        foreach ($dias as $d) {
            foreach (['normal', 'cambio_turno', 'reemplazo', 'adicional'] as $tipo) {
                $totales[$tipo] += $d[$tipo];
            }
            $totales['total'] += $d['total'];
            $totales[$d['es_fin_de_semana'] ? 'fin_de_semana' : 'semana'] += $d['total'];
        }

        return ['dias' => $dias, 'totales' => $totales];
    }

    /** Ids de trabajador asignados a un negocio (mismo criterio que usa el cierre para decidir a quién le toca). */
    public static function trabajadoresDeNegocio(int $negocioId): array
    {
        return AsistenciaCierre::trabajadoresRelevantes($negocioId);
    }

    /**
     * Informe general de un negocio: el desglose dia-por-dia de CADA
     * trabajador asignado, mas un resumen con el total de cada uno. No
     * aplana los datos en un solo total -- el reporte impreso/Excel
     * necesita la planilla completa de cada trabajador, una tras otra.
     */
    public static function porNegocio(int $negocioId, string $desde, string $hasta, string $vistaDias): array
    {
        $trabajadorIds = self::trabajadoresDeNegocio($negocioId);
        $resultado = [];
        foreach ($trabajadorIds as $tid) {
            $t = Trabajador::porId($tid);
            if (!$t) continue;
            $calculo = self::diasDeTrabajador($tid, $desde, $hasta, $negocioId);
            $semanas = AsistenciaCalculo::agruparPorSemana($calculo['dias'], $vistaDias);
            $resultado[] = [
                'trabajador_id' => $tid, 'trabajador_nombre' => $t['usuario_nombre'],
                'semanas' => $semanas, 'totales' => $calculo['totales'],
            ];
        }
        return $resultado;
    }
}
