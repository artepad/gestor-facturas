<?php
declare(strict_types=1);

/**
 * Generador de Excel para los Reportes de asistencia (Fase 7) -- mismo
 * criterio ya probado en lib/productos.php::generar_excel_productos()
 * (ZipArchive + XML minimo a mano, sin Composer/PhpSpreadsheet): un .xlsx es
 * un zip de XML. Generalizado a filas con un "estilo" simple (normal,
 * encabezado de sección en negrita sobre fondo oscuro, o subtotal/total en
 * negrita simple), porque el reporte intercala secciones por trabajador,
 * encabezados de columna, filas de día y subtotales/totales -- a diferencia
 * del catálogo de productos, que es una sola tabla plana.
 */

/**
 * @param array<int, array{estilo?: string, valores: array}> $filas
 *        estilo: 'normal' (por defecto) | 'encabezado' (negrita, blanco sobre
 *        azul oscuro) | 'destacado' (negrita simple, para subtotales/totales).
 * @param array<int, int> $anchos ancho de cada columna, en caracteres.
 */
function generar_excel_asistencia(string $nombreHoja, array $filas, array $anchos): string
{
    $compartidas = [];
    $idx = function (string $s) use (&$compartidas): int {
        $i = array_search($s, $compartidas, true);
        if ($i !== false) return $i;
        $compartidas[] = $s;
        return count($compartidas) - 1;
    };
    $celdaXml = function (int $col, int $fila, $valor, int $estilo) use ($idx): string {
        $ref = chr(65 + $col) . $fila;
        $sAttr = $estilo ? " s=\"$estilo\"" : '';
        if ($valor === null || $valor === '') return "<c r=\"$ref\"$sAttr/>";
        if (is_int($valor) || is_float($valor)) return "<c r=\"$ref\"$sAttr><v>$valor</v></c>";
        if (is_numeric($valor) && !preg_match('/^0\d/', (string)$valor)) return "<c r=\"$ref\"$sAttr><v>$valor</v></c>";
        return "<c r=\"$ref\"$sAttr t=\"s\"><v>" . $idx((string)$valor) . "</v></c>";
    };

    $estiloId = ['normal' => 0, 'encabezado' => 1, 'destacado' => 2];

    $filasXml = '';
    foreach ($filas as $i => $fila) {
        $r = $i + 1;
        $estilo = $estiloId[$fila['estilo'] ?? 'normal'] ?? 0;
        $filasXml .= "<row r=\"$r\">";
        foreach (array_values($fila['valores']) as $c => $valor) {
            $filasXml .= $celdaXml($c, $r, $valor, $estilo);
        }
        $filasXml .= '</row>';
    }

    $colsXml = '<cols>';
    foreach ($anchos as $i => $ancho) {
        $n = $i + 1;
        $colsXml .= "<col min=\"$n\" max=\"$n\" width=\"$ancho\" customWidth=\"1\"/>";
    }
    $colsXml .= '</cols>';

    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . $colsXml
        . "<sheetData>$filasXml</sheetData></worksheet>";

    $sst = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'
        . count($compartidas) . '" uniqueCount="' . count($compartidas) . '">';
    foreach ($compartidas as $s) {
        $sst .= '<si><t xml:space="preserve">' . htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</t></si>';
    }
    $sst .= '</sst>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF2C3E50"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="3">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '</cellXfs>'
        . '</styleSheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . htmlspecialchars($nombreHoja, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '" sheetId="1" r:id="rId1"/></sheets></workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'asistencia_xlsx_');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('No se pudo generar el archivo Excel.');
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->addFromString('xl/sharedStrings.xml', $sst);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->close();

    $bytes = file_get_contents($tmp);
    unlink($tmp);
    return $bytes;
}
