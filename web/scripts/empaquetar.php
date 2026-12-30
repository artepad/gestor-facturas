<?php
declare(strict_types=1);
/**
 * Arma el ZIP de actualización para producción:
 *   php scripts/empaquetar.php [carpeta de destino]
 *
 * Lista blanca: solo entra lo que está aquí, así un archivo nuevo de pruebas, un respaldo
 * o config.php nunca se cuelan. instalar.php no va: es para una base vacía, y el servidor
 * ya tiene datos. Se prueba con scripts/prueba_actualizacion.php.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__) . '/lib/version.php';

const RAIZ_WEB = ['.htaccess', 'index.php', 'migrar.php', 'manifest.webmanifest', 'sw.js'];
const COMPLETAS = ['app', 'assets', 'lib'];
const SUELTOS = [
    '_privado/.htaccess', '_privado/.gitkeep', 'documentos/.htaccess', 'documentos/facturas/.gitkeep',
    'documentos/respaldos/.gitkeep', 'logs/.htaccess', 'logs/.gitkeep', 'uploads/.htaccess',
    'uploads/precios_fv/.gitkeep', 'scripts/.htaccess', 'scripts/respaldo_pdfs.php',
];
const FUERA = ['lib/instalador.php', 'assets/instalador.css'];   // solo los usa instalar.php
const EXTENSIONES = ['php', 'js', 'css', 'svg', 'png', 'webp', 'woff', 'woff2', 'sql', 'txt', 'htaccess'];

$raiz = dirname(__DIR__);
$destino = rtrim($argv[1] ?? sys_get_temp_dir(), '/\\');
if (!is_dir($destino)) mkdir($destino, 0777, true);

$lista = array_merge(RAIZ_WEB, SUELTOS);
foreach (COMPLETAS as $c) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$raiz/$c", FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($raiz) + 1));
        if (in_array($rel, FUERA, true)) continue;
        if (!in_array(strtolower($f->getExtension()), EXTENSIONES, true)) {
            fwrite(STDERR, "Extensión inesperada: $rel\n");
            exit(1);
        }
        $lista[] = $rel;
    }
}
sort($lista);

$ruta = "$destino/Minimark_v" . VERSION_WEB . '.zip';
if (is_file($ruta)) unlink($ruta);
$zip = new ZipArchive();
if ($zip->open($ruta, ZipArchive::CREATE) !== true) exit("No se pudo crear $ruta\n");
foreach ($lista as $rel) {
    if (!is_file("$raiz/$rel")) exit("Falta $rel\n");
    $zip->addFile("$raiz/$rel", $rel);
    // Permisos normales de Linux (644): si no, algunos extractores los dejan sin lectura.
    $zip->setExternalAttributesName($rel, ZipArchive::OPSYS_UNIX, 0100644 << 16);
}
$zip->close();
echo count($lista), " archivos · ", round(filesize($ruta) / 1048576, 2), " MB · $ruta\nSHA-256: ", hash_file('sha256', $ruta), "\n";
