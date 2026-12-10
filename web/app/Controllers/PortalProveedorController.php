<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\Compra;
use App\Models\Usuario;

/**
 * Portal del representante de un proveedor (Etapa 2 de Proveedores/Reposición,
 * ver web/CLAUDE.md). Única cuenta EXTERNA del sistema (rol='representante',
 * lib/permisos.php): catálogo de solo lectura de su propio proveedor, sin
 * precios ni ningún otro dato de la casa. No comparte layout con el
 * dashboard (lib/ui.php::cabecera_dashboard()) — es una pantalla propia.
 *   portal_proveedor.php       -> index()
 *   portal_proveedor_clave.php -> clave()
 */
final class PortalProveedorController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('portal_proveedor');
        require_once dirname(__DIR__, 2) . '/lib/auth.php'; // negocios_visibles()

        $datosUsuario = Usuario::porId((int)$usuario['id']);
        $proveedorId = $datosUsuario['proveedor_id'] ?? null;
        $proveedor = $proveedorId ? Compra::proveedorPorId((int)$proveedorId) : null;

        if (!$proveedor) {
            // No debería pasar nunca (toda cuenta 'representante' se crea con
            // proveedor asignado — ver ComprasController), pero si pasa, mejor
            // un aviso claro que una pantalla rota.
            View::render('portal_proveedor/sin_proveedor', ['usuario' => $usuario]);
            return;
        }

        $negocios = \negocios_visibles($usuario);
        $productos = Compra::productosDe((int)$proveedorId);

        View::render('portal_proveedor/index', compact('usuario', 'proveedor', 'negocios', 'productos'));
    }

    /**
     * El representante cambia su propia contraseña (sin recuperación por
     * correo: si la olvida, sigue siendo el administrador quien se la
     * cambia desde Proveedores). Nunca se guarda ninguna contraseña en la
     * auditoría, solo el hecho de que cambió.
     */
    public function clave(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('portal_proveedor');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $error = '';
        $aviso = '';

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('portal_proveedor_clave.php');

            $actual = (string)($_POST['clave_actual'] ?? '');
            $nueva = (string)($_POST['clave_nueva'] ?? '');
            $confirmar = (string)($_POST['clave_confirmar'] ?? '');

            $datosUsuario = Usuario::porId((int)$usuario['id']);
            if (!$datosUsuario || !password_verify($actual, $datosUsuario['password_hash'])) {
                $error = 'Tu contraseña actual no es correcta.';
            } elseif (strlen($nueva) < 6) {
                $error = 'La nueva contraseña debe tener al menos 6 caracteres.';
            } elseif ($nueva !== $confirmar) {
                $error = 'Las dos contraseñas nuevas no coinciden.';
            } else {
                Usuario::cambiarClavePropia((int)$usuario['id'], password_hash($nueva, PASSWORD_DEFAULT));
                $proveedor = !empty($datosUsuario['proveedor_id']) ? Compra::proveedorPorId((int)$datosUsuario['proveedor_id']) : null;
                $negocioProveedor = $proveedor && $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null;
                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'cambiar_clave_representante',
                    null, 'Cambió su propia contraseña desde el portal', null, 'usuario', (int)$usuario['id'],
                    $negocioProveedor, $proveedor !== null && $negocioProveedor === null);
                \redirigir('portal_proveedor_clave.php?msg=1');
            }
        }

        if (Request::get('msg') === '1') {
            $aviso = 'Tu contraseña se actualizó correctamente.';
        }

        View::render('portal_proveedor/clave', compact('usuario', 'error', 'aviso'));
    }
}
