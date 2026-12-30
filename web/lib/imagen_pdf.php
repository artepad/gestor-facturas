<?php
/**
 * Convierte las imágenes de una factura (fotos o escaneos JPG/PNG) en UN solo
 * PDF, una imagen por página y en el orden recibido, para que el resto del
 * sistema (lectura con IA, archivo, "Ver", respaldos) siga trabajando solo con
 * PDF. Ver web/CLAUDE.md, "Facturas: subir imágenes".
 *
 * Sin librerías: un PDF puede llevar un JPEG tal cual adentro (filtro
 * DCTDecode), así que "convertir" es envolver, no volver a dibujar.
 */

/** Páginas por factura. Cada página suma costo de lectura con IA. */
const FACTURA_IMG_MAX_PAGINAS = 5;
/** Tope de píxeles que se acepta abrir: el navegador ya manda unos 4 millones como máximo. */
const FACTURA_IMG_MAX_PIXELES = 12000000;
/** Bajo esto no se alcanza a leer una factura. */
const FACTURA_IMG_MIN_LADO = 300;
/** Lado mayor y calidad con que se guarda cada página. */
const FACTURA_IMG_LADO = 2000;
const FACTURA_IMG_CALIDAD = 82;

/**
 * Valida una imagen por su contenido real y la dibuja de nuevo como JPEG: lo que
 * venga escondido en el archivo (o la ubicación GPS) no sobrevive. Las medidas se
 * miran ANTES de abrirla, para no gastar memoria en un archivo tramposo.
 * Devuelve ['jpeg' => bytes, 'ancho' => px, 'alto' => px].
 * La usa también Reportes y sugerencias, que en $o cambia el nombre y los límites.
 */
function imagen_factura_a_jpeg(string $ruta, int $numero = 1, array $o = []): array
{
    $o += ['que' => 'La página', 'min' => FACTURA_IMG_MIN_LADO, 'lado' => FACTURA_IMG_LADO, 'sin_gd' => 'El servidor no puede procesar imágenes. Sube la factura en PDF.'];
    $que = "{$o['que']} $numero";
    if (!function_exists('imagecreatefromjpeg')) {
        throw new RuntimeException($o['sin_gd']);
    }
    $info = @getimagesize($ruta);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        throw new RuntimeException("$que no es una imagen JPG o PNG válida.");
    }
    [$ancho, $alto] = $info;
    if ($ancho * $alto > FACTURA_IMG_MAX_PIXELES) {
        throw new RuntimeException("$que es demasiado grande.");
    }
    if (max($ancho, $alto) < $o['min']) {
        throw new RuntimeException("$que es demasiado pequeña para leerla.");
    }

    $origen = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($ruta) : @imagecreatefrompng($ruta);
    if (!$origen) {
        throw new RuntimeException("$que está dañada. Elige otra imagen.");
    }
    $escala = min(1, $o['lado'] / max($ancho, $alto));
    $nuevoAncho = max(1, (int)round($ancho * $escala));
    $nuevoAlto = max(1, (int)round($alto * $escala));
    $lienzo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
    // Fondo blanco: un PNG transparente quedaría negro al pasar a JPEG.
    imagefill($lienzo, 0, 0, imagecolorallocate($lienzo, 255, 255, 255));
    imagecopyresampled($lienzo, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
    unset($origen);

    ob_start();
    imagejpeg($lienzo, null, FACTURA_IMG_CALIDAD);
    return ['jpeg' => (string)ob_get_clean(), 'ancho' => $nuevoAncho, 'alto' => $nuevoAlto];
}

/** Arma el PDF: una página por JPEG, del ancho de una hoja A4 (acostada si la imagen lo es). */
function jpegs_a_pdf(array $paginas): string
{
    if (!$paginas) {
        throw new RuntimeException('La factura no tiene páginas.');
    }
    $objetos = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 2 => ''];
    $hijos = [];
    foreach (array_values($paginas) as $i => $p) {
        [$nPagina, $nContenido, $nImagen] = [3 + $i * 3, 4 + $i * 3, 5 + $i * 3];
        $hijos[] = "$nPagina 0 R";
        $w = $p['ancho'] > $p['alto'] ? 841.89 : 595.28;
        $h = $w * $p['alto'] / $p['ancho'];
        $dibujo = sprintf('q %.2F 0 0 %.2F 0 0 cm /Foto Do Q', $w, $h);
        $objetos[$nPagina] = sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] '
            . '/Resources << /XObject << /Foto %d 0 R >> >> /Contents %d 0 R >>',
            $w, $h, $nImagen, $nContenido
        );
        $objetos[$nContenido] = '<< /Length ' . strlen($dibujo) . " >>\nstream\n$dibujo\nendstream";
        $objetos[$nImagen] = "<< /Type /XObject /Subtype /Image /Width {$p['ancho']} /Height {$p['alto']} "
            . '/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($p['jpeg'])
            . " >>\nstream\n{$p['jpeg']}\nendstream";
    }
    $objetos[2] = '<< /Type /Pages /Kids [' . implode(' ', $hijos) . '] /Count ' . count($hijos) . ' >>';
    ksort($objetos);

    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $posiciones = [];
    foreach ($objetos as $n => $cuerpo) {
        $posiciones[] = strlen($pdf);
        $pdf .= "$n 0 obj\n$cuerpo\nendobj\n";
    }
    $inicioTabla = strlen($pdf);
    $total = count($objetos) + 1;
    $pdf .= "xref\n0 $total\n0000000000 65535 f \n";
    foreach ($posiciones as $pos) {
        $pdf .= sprintf("%010d 00000 n \n", $pos);
    }
    return $pdf . "trailer\n<< /Size $total /Root 1 0 R >>\nstartxref\n$inicioTabla\n%%EOF\n";
}
