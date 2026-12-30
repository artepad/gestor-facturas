<?php
/** Piezas que comparten las vistas de Reportes y sugerencias. */
use App\Models\Reporte;

require_once dirname(__DIR__, 3) . '/lib/ui.php';

function rp_estado(string $e): string
{
    return '<span class="rp-pill rp-e-' . e($e) . '">' . e(Reporte::ESTADOS[$e] ?? $e) . '</span>';
}
function rp_prioridad(int $p): string
{
    return '<span class="rp-pill rp-punto rp-p-' . $p . '">' . e(Reporte::PRIORIDADES[$p] ?? '') . '</span>';
}
function rp_tipo(string $t): string
{
    return '<span class="rp-tipo rp-t-' . e($t) . '">' . icono($t === 'problema' ? 'alerta' : 'idea') . e(Reporte::TIPOS[$t] ?? $t) . '</span>';
}
function rp_fecha(string $f): string
{
    return date('d-m-Y H:i', strtotime($f));
}
/** Miniaturas que se amplían con assets/reportes.js (sin él, abren la imagen en otra pestaña). */
function rp_galeria(array $imagenes): string
{
    $h = '';
    foreach ($imagenes as $n => $i) {
        $url = 'reporte_imagen.php?id=' . (int)$i['id'];
        $h .= '<a class="rp-mini" href="' . $url . '" target="_blank" data-rp-ver title="Ampliar"><img src="' . $url . '" alt="Imagen ' . ($n + 1) . '" loading="lazy"></a>';
    }
    return $h ? '<div class="rp-minis" data-rp-galeria>' . $h . '</div>' : '';
}
function rp_css(): string
{
    return '<link rel="stylesheet" href="assets/reportes.css?v=' . @filemtime(dirname(__DIR__, 3) . '/assets/reportes.css') . '">';
}
function rp_js(): string
{
    return '<script src="assets/reportes.js?v=' . @filemtime(dirname(__DIR__, 3) . '/assets/reportes.js') . '"></script>';
}
