<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Config;

/**
 * Factura recién subida que todavía no se guarda: vive en
 * documentos/facturas/_tmp/ con el nombre de su `solicitud` (32 hexadecimales
 * que genera el navegador, una por cada juego de páginas):
 *   {solicitud}.pdf        el documento
 *   {solicitud}.json       de quién es y lo que ya leyó la IA; es también el candado
 *   {solicitud}.cancelada  la persona canceló mientras la IA leía
 *
 * Gracias a esto repetir la misma solicitud (doble clic, respuesta perdida,
 * "Reintentar") devuelve lo ya leído en vez de volver a pagar la lectura.
 */
final class FacturaTemporal
{
    private const HORAS_DE_VIDA = 24;

    /** @var resource|null */
    private $candado = null;

    public function __construct(private string $solicitud)
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $solicitud)) {
            throw new \RuntimeException('Solicitud no válida. Recarga la página.');
        }
    }

    public static function carpeta(): string
    {
        $carpeta = Config::get('carpeta_pdf') . '/_tmp';
        if (!is_dir($carpeta) && !@mkdir($carpeta, 0755, true) && !is_dir($carpeta)) {
            throw new \RuntimeException('El servidor no pudo preparar la carpeta de facturas.');
        }
        return $carpeta;
    }

    /** Borra lo que nadie confirmó en 24 horas. */
    public static function limpiarViejos(): void
    {
        $limite = time() - self::HORAS_DE_VIDA * 3600;
        foreach (glob(self::carpeta() . '/*') ?: [] as $archivo) {
            if (preg_match('/^[a-f0-9]{32}\.(pdf|json|cancelada)$/', basename($archivo))
                && ($modificado = @filemtime($archivo)) !== false && $modificado < $limite) {
                @unlink($archivo);
            }
        }
    }

    public function rutaPdf(): string { return $this->ruta('pdf'); }

    /** Toma el candado de esta solicitud. Sin $esperar devuelve false si otra petición lo tiene. */
    public function tomar(bool $esperar = true): bool
    {
        do {
            $archivo = fopen($this->ruta('json'), 'c+');
            if (!$archivo) {
                throw new \RuntimeException('El servidor no pudo guardar el archivo subido.');
            }
            if (!flock($archivo, $esperar ? LOCK_EX : LOCK_EX | LOCK_NB)) {
                fclose($archivo);
                return false;
            }
            // Mientras se esperaba, quien lo tenía pudo borrarlo: hay que tomar el nuevo.
            clearstatcache(true, $this->ruta('json'));
            $vigente = @fileinode($this->ruta('json')) === fstat($archivo)['ino'];
            if (!$vigente) {
                fclose($archivo);
            }
        } while (!$vigente);
        $this->candado = $archivo;
        return true;
    }

    /** Lo ya leído, o null si esta solicitud todavía no termina de leerse. Requiere tomar(). */
    public function leer(): ?array
    {
        rewind($this->candado);
        $datos = json_decode((string)stream_get_contents($this->candado), true);
        return is_array($datos) ? $datos : null;
    }

    public function escribir(array $datos): void
    {
        ftruncate($this->candado, 0);
        rewind($this->candado);
        fwrite($this->candado, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        fflush($this->candado);
    }

    public function tienePdf(): bool
    {
        return is_file($this->rutaPdf())
            && file_get_contents($this->rutaPdf(), false, null, 0, 5) === '%PDF-';
    }

    public function cancelar(): void { @touch($this->ruta('cancelada')); }

    public function cancelada(): bool
    {
        clearstatcache(true, $this->ruta('cancelada'));
        return is_file($this->ruta('cancelada'));
    }

    /** La marca de cancelada queda: vale también para una petición igual que siga esperando. */
    public function borrar(): void
    {
        if ($this->candado) {
            fclose($this->candado); // cerrar antes de borrar: Windows no deja al revés
            $this->candado = null;
        }
        foreach (['pdf', 'json'] as $extension) {
            if (is_file($this->ruta($extension))) {
                @unlink($this->ruta($extension));
            }
        }
    }

    private function ruta(string $extension): string
    {
        return self::carpeta() . "/{$this->solicitud}.$extension";
    }
}
