<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\Compra;

/**
 * Migración de una sola vez: "Departamento" -> Proveedores (ver web/CLAUDE.md,
 * decisión del dueño 2026-11-22). Solo admin (mismo criterio que "Vaciar
 * catálogo"/"Unificar catálogos": toca el catálogo completo de los dos
 * negocios a la vez). Vista previa obligatoria antes de aplicar.
 *   migrar_departamentos_proveedores.php -> index()
 */
final class MigracionDepartamentosController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('usuarios');

        $error = '';
        $resultado = null;

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('migrar_departamentos_proveedores.php');
            if (!isset($_POST['confirmo_respaldo'])) {
                $error = 'Marca la casilla de respaldo antes de confirmar.';
            } else {
                try {
                    $resultado = Compra::ejecutarMigracionDepartamentos($usuario);
                } catch (\Throwable $e) {
                    $error = 'No se pudo completar la migración: ' . $e->getMessage()
                        . ' — no se aplicó ningún cambio (quedó todo como estaba).';
                }
            }
        }

        $previa = Compra::vistaPreviaMigracionDepartamentos();

        View::render('migracion_departamentos/index', compact('usuario', 'error', 'resultado', 'previa'));
    }
}
