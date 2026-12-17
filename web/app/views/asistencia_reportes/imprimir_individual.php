<?php
/**
 * Vista de app/Controllers/AsistenciaReportesController::imprimir() (tipo
 * individual). Página "desnuda" (sin layout del dashboard), mismo patrón que
 * fiados/estado_cuenta.php -- lista para Ctrl+P / Guardar como PDF.
 *
 * Variables disponibles: $trabajador, $negocio, $desde, $hasta, $vistaDias,
 * $semanas, $calculo.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';
$estadoLabel = [
    'trabajado' => 'Trabajado', 'ausente' => 'Ausente', 'jornada_incompleta' => 'Incompleta',
    'sin_turno_sin_marcar' => '—', 'futuro' => '—', 'en_curso' => 'En curso',
];
$vistaDiasLabel = ['todos' => 'Todos los días', 'semana' => 'Lunes a viernes',
                    'finde' => 'Fines de semana', 'contractual' => 'Días contractuales'];
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Informe de asistencia · <?= e($trabajador['usuario_nombre']) ?></title>
    <style>
        @page { margin: 1.2cm; size: A4 portrait; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', 'Roboto', 'Arial', sans-serif; background: #eef1f4;
            color: #1f2733; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .barra { background: #2c3e50; color: #fff; display: flex; align-items: center;
            gap: 14px; padding: 12px 20px; position: sticky; top: 0; z-index: 5; }
        .barra h1 { font-size: 16px; font-weight: 600; margin-right: auto; }
        .barra button, .barra a { font: inherit; font-weight: 600; border: none; border-radius: 6px;
            padding: 9px 18px; cursor: pointer; text-decoration: none; }
        .barra .b-print { background: #6d28d9; color: #fff; }
        .barra .b-volver { background: #6c757d; color: #fff; }
        .hoja { background: #fff; max-width: 21cm; margin: 16px auto; padding: 1.4cm 1.4cm 1.1cm;
            box-shadow: 0 2px 12px rgba(0,0,0,.12); }
        .enc { display: flex; justify-content: space-between; align-items: flex-start;
            gap: 20px; border-bottom: 3px solid #6d28d9; padding-bottom: 16px; }
        .neg-nombre { font-size: 22px; font-weight: 800; color: #2c3e50; }
        .neg-datos { font-size: 12px; color: #64748b; margin-top: 3px; }
        .doc { text-align: right; }
        .doc-tit { font-size: 15px; font-weight: 800; color: #6d28d9; letter-spacing: 1px; text-transform: uppercase; }
        .doc-periodo { display: inline-block; margin-top: 8px; font-size: 12px; font-weight: 700;
            color: #5b21b6; background: #f3ecfd; border: 1px solid #e2d4fb; border-radius: 999px; padding: 4px 12px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 16px; }
        thead th { text-align: left; background: #2c3e50; color: #fff; font-weight: 600; padding: 7px 10px; }
        tbody td { padding: 6px 10px; border-bottom: 1px solid #eef1f4; }
        tr.fila-semana td { background: #2c3e50; color: #fff; font-weight: 700; }
        tr.fila-subtotal td { background: #f4f4f4; font-weight: 700; }
        tr.fila-ausente td { background: #fde8e8; }
        .texto-tenue { color: #94a3b8; }
        tfoot td { padding: 9px 10px; font-weight: 800; border-top: 2px solid #2c3e50; background: #2c3e50; color: #fff; }
        @media print { body { background: #fff; } .barra { display: none; } .hoja { box-shadow: none; margin: 0; max-width: none; padding: 0; } }
    </style>
</head>
<body>
    <div class="barra">
        <h1>Informe de asistencia · <?= e($trabajador['usuario_nombre']) ?></h1>
        <button class="b-print" onclick="window.print()">Imprimir / Guardar como PDF</button>
    </div>

    <div class="hoja">
        <div class="enc">
            <div>
                <div class="neg-nombre">Minimark</div>
                <div class="neg-datos">
                    <?= e($trabajador['usuario_nombre']) ?><br>
                    <?= $negocio ? 'Negocio: ' . e($negocio['nombre']) : 'Todos sus negocios' ?>
                </div>
            </div>
            <div class="doc">
                <div class="doc-tit">Informe de asistencia</div>
                <div class="neg-datos">Emitido: <?= e(fecha_dmy(date('Y-m-d'))) ?></div>
                <div class="doc-periodo"><?= e(fecha_dmy($desde)) ?> al <?= e(fecha_dmy($hasta)) ?> · <?= e($vistaDiasLabel[$vistaDias] ?? $vistaDias) ?></div>
            </div>
        </div>

        <?php if (!$semanas): ?>
            <p style="margin-top:16px;color:#94a3b8;font-style:italic">No hay días que mostrar con estos filtros.</p>
        <?php endif; ?>

        <?php foreach ($semanas as $semana): $lunes = new DateTime($semana['desde']); $domingo = (clone $lunes)->modify('+6 days'); ?>
        <table>
            <thead><tr>
                <th>Fecha</th><th>Entrada</th><th>Salida</th><th>Trabajadas</th>
                <th>Cambio turno</th><th>Reemplazo</th><th>Adicional</th><th>Estado</th>
            </tr></thead>
            <tbody>
                <tr class="fila-semana"><td colspan="8">Semana · <?= $lunes->format('d-m-Y') ?> al <?= $domingo->format('d-m-Y') ?></td></tr>
                <?php foreach ($semana['dias'] as $fecha => $d): ?>
                    <tr class="<?= $d['estado'] === 'ausente' ? 'fila-ausente' : '' ?>">
                        <td><?= e(fecha_dmy($fecha)) ?><?= $d['es_fin_de_semana'] ? ' <span class="texto-tenue">(f.s.)</span>' : '' ?></td>
                        <td><?= e($d['entrada'] ?? '—') ?></td>
                        <td><?= e($d['salida'] ?? '—') ?></td>
                        <td><strong><?= horas_colon($d['total']) ?></strong></td>
                        <td><?= horas_decimal($d['cambio_turno']) ?></td>
                        <td><?= horas_decimal($d['reemplazo']) ?></td>
                        <td><?= horas_decimal($d['adicional']) ?></td>
                        <td class="texto-tenue"><?= e($estadoLabel[$d['estado']] ?? $d['estado']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="fila-subtotal">
                    <td colspan="3">Subtotal semana</td>
                    <td><?= horas_colon($semana['subtotal']['total']) ?></td>
                    <td><?= horas_decimal($semana['subtotal']['cambio_turno']) ?></td>
                    <td><?= horas_decimal($semana['subtotal']['reemplazo']) ?></td>
                    <td><?= horas_decimal($semana['subtotal']['adicional']) ?></td>
                    <td class="texto-tenue"><?= $semana['subtotal']['ausencias'] ?> inasist.</td>
                </tr>
            </tbody>
        </table>
        <?php endforeach; ?>

        <?php if ($semanas): ?>
        <table>
            <tfoot><tr>
                <td colspan="3">Total del período</td>
                <td><?= horas_colon($calculo['totales']['total']) ?></td>
                <td><?= horas_decimal($calculo['totales']['cambio_turno']) ?></td>
                <td><?= horas_decimal($calculo['totales']['reemplazo']) ?></td>
                <td><?= horas_decimal($calculo['totales']['adicional']) ?></td>
                <td></td>
            </tr></tfoot>
        </table>
        <?php endif; ?>
    </div>
</body>
</html>
