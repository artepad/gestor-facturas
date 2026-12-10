<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use RuntimeException;
use ZipArchive;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use FilesystemIterator;

/**
 * Respaldos manuales de seguridad (Configuración, Fase 4). Sin tabla propia
 * en la base de datos: la lista es el contenido real de
 * documentos/respaldos/manual/ (archivos .sql de la BD + .zip de PDFs,
 * opcional), y "quién lo generó" viaja en el propio nombre del archivo
 * (sufijo _uN) para no inventar una tabla solo para eso -- se resuelve a un
 * nombre consultando `usuarios` una sola vez por listado.
 *
 * El respaldo de la BD en sí (lib/respaldo_bd.php) vive aparte porque es
 * lógica de bajo nivel (PDO puro, sin esta clase); este Model es la capa de
 * "archivos + quién + cuándo" que la pantalla necesita.
 */
final class Respaldo
{
    private const PATRON_ARCHIVO = '/^(bd|pdfs)_(\d{4}-\d{2}-\d{2})_(\d{6})_u(\d+)\.(sql|zip)$/';

    public static function carpeta(): string
    {
        return dirname(__DIR__, 2) . '/documentos/respaldos/manual';
    }

    private static function asegurarCarpeta(): string
    {
        $carpeta = self::carpeta();
        if (!is_dir($carpeta)) {
            mkdir($carpeta, 0755, true);
        }
        // documentos/.htaccess ya bloquea todo con "Require all denied";
        // esta es una segunda capa propia de la subcarpeta, mismo criterio
        // que ya usa scripts/respaldo_pdfs.php para documentos/respaldos/.
        $htaccess = $carpeta . '/.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n");
        }
        return $carpeta;
    }

    /** Historial completo, más reciente primero. */
    public static function listar(): array
    {
        $carpeta = self::asegurarCarpeta();
        $archivos = array_merge(glob($carpeta . '/bd_*.sql') ?: [], glob($carpeta . '/pdfs_*.zip') ?: []);

        $idsUsuarios = [];
        $items = [];
        foreach ($archivos as $ruta) {
            $nombre = basename($ruta);
            if (!preg_match(self::PATRON_ARCHIVO, $nombre, $m)) {
                continue; // archivo ajeno a este historial -- se ignora, nunca se borra solo
            }
            $usuarioId = (int)$m[4];
            $idsUsuarios[$usuarioId] = true;
            $items[] = [
                'archivo'          => $nombre,
                'tipo'             => $m[1] === 'bd' ? 'Base de datos' : 'PDFs de facturas',
                'fecha'            => $m[2],
                'hora'             => substr($m[3], 0, 2) . ':' . substr($m[3], 2, 2) . ':' . substr($m[3], 4, 2),
                'orden'            => $m[2] . $m[3],
                'bytes'            => filesize($ruta),
                'usuario_id'       => $usuarioId,
            ];
        }

        $nombres = [];
        if ($idsUsuarios) {
            $pdo = Database::pdo();
            $in = implode(',', array_fill(0, count($idsUsuarios), '?'));
            $st = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE id IN ($in)");
            $st->execute(array_keys($idsUsuarios));
            foreach ($st->fetchAll() as $u) {
                $nombres[(int)$u['id']] = $u['nombre'];
            }
        }
        foreach ($items as &$it) {
            $it['usuario_nombre'] = $nombres[$it['usuario_id']] ?? '(usuario eliminado)';
        }
        unset($it);

        usort($items, fn($a, $b) => $b['orden'] <=> $a['orden']);
        return $items;
    }

    /** Cantidad, espacio total ocupado y el más reciente -- para las tarjetas de resumen. */
    public static function resumen(): array
    {
        $items = self::listar();
        return [
            'cantidad'    => count($items),
            'bytes_total' => array_sum(array_column($items, 'bytes')),
            'ultimo'      => $items[0] ?? null,
        ];
    }

    /**
     * Genera un respaldo nuevo: la base de datos siempre, los PDFs de
     * facturas solo si $incluirPdfs. Un marcador en disco
     * (lib/respaldo_bd.php::respaldo_bd_en_progreso) evita que dos pestañas
     * disparen dos respaldos a la vez.
     */
    public static function crear(array $config, int $usuarioId, bool $incluirPdfs): array
    {
        require_once dirname(__DIR__, 2) . '/lib/respaldo_bd.php';

        $carpeta = self::asegurarCarpeta();
        if (\respaldo_bd_en_progreso($carpeta)) {
            throw new RuntimeException('Ya hay un respaldo en curso. Espera a que termine antes de generar otro.');
        }

        \respaldo_bd_bloquear($carpeta);
        try {
            $sufijo = date('Y-m-d') . '_' . date('His') . '_u' . $usuarioId;

            $rutaBd = "$carpeta/bd_{$sufijo}.sql";
            $resultadoBd = \generar_respaldo_bd($config, "$rutaBd.tmp", $rutaBd);
            $resultadoBd['archivo'] = basename($rutaBd);

            $resultadoPdfs = null;
            if ($incluirPdfs) {
                $rutaZip = "$carpeta/pdfs_{$sufijo}.zip";
                $resultadoPdfs = self::respaldarPdfs((string)($config['carpeta_pdf'] ?? ''), $rutaZip);
            }

            return ['bd' => $resultadoBd, 'pdfs' => $resultadoPdfs];
        } finally {
            \respaldo_bd_desbloquear($carpeta);
        }
    }

    /** Mismo patrón que scripts/respaldo_pdfs.php (ZipArchive, recorrido recursivo). */
    private static function respaldarPdfs(string $carpetaPdf, string $rutaZip): array
    {
        if ($carpetaPdf === '' || !is_dir($carpetaPdf)) {
            return ['archivos' => 0, 'bytes' => 0, 'archivo' => null];
        }
        $zip = new ZipArchive();
        if ($zip->open($rutaZip, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo zip de los PDFs.');
        }
        $total = 0;
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($carpetaPdf, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $archivo) {
            if ($archivo->isFile()) {
                $relativo = substr($archivo->getPathname(), strlen($carpetaPdf) + 1);
                $zip->addFile($archivo->getPathname(), $relativo);
                $total++;
            }
        }
        $zip->close();
        return ['archivos' => $total, 'bytes' => filesize($rutaZip), 'archivo' => basename($rutaZip)];
    }

    /**
     * Ruta real de $nombreArchivo si (y solo si) es uno de los respaldos
     * generados por esta pantalla -- nunca confía en lo que llegue del
     * navegador: basename() descarta cualquier "../", el patrón exige el
     * formato exacto, y realpath()+strpos confirma que el archivo real
     * sigue dentro de la carpeta de respaldos. Devuelve null si algo no calza.
     */
    public static function rutaSegura(string $nombreArchivo): ?string
    {
        $nombre = basename($nombreArchivo);
        if (!preg_match(self::PATRON_ARCHIVO, $nombre)) {
            return null;
        }
        $carpeta = self::carpeta();
        $real = realpath($carpeta . '/' . $nombre);
        $base = realpath($carpeta);
        if ($real === false || $base === false || strpos($real, $base) !== 0) {
            return null;
        }
        return $real;
    }

    public static function eliminar(string $nombreArchivo): bool
    {
        $ruta = self::rutaSegura($nombreArchivo);
        return $ruta !== null && unlink($ruta);
    }
}
