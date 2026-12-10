<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\Usuario;

/**
 * Proveedores. Separado de Compras (ver web/CLAUDE.md, decisión del dueño
 * 2026-11-29) — exclusivo de administradores, dentro del menú Productos.
 * Las vendedoras siguen buscando/creando/asignando proveedores directamente
 * desde Nuevo/Editar producto (ProductosController::buscarProveedorJson()/
 * crearProveedorJson()), que no tiene relación con este Controlador.
 *
 * Dos pantallas (2026-11-29, separación directorio/ficha):
 *   proveedores.php -> index(): solo el directorio (buscar/filtrar/crear).
 *   proveedor.php    -> ficha(): todo lo de UN proveedor (datos, productos,
 *                       representantes) — antes vivía todo junto en index().
 */
final class ProveedoresController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('usuarios');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';        // e(), icono(), campo_csrf()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php'; // registrar_auditoria()

        $error = '';
        $aviso = '';

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('proveedores.php');
            $accion = Request::post('accion');
            try {
                if ($accion === 'proveedor') {
                    $nombre = Request::post('nombre');
                    if ($nombre === '') throw new \RuntimeException('Escribe el nombre del proveedor.');
                    $ambos = isset($_POST['ambos']) && $_POST['ambos'];
                    $negocioId = $ambos ? null : (Request::entero('negocio_id') ?: null);
                    if (!$ambos && !$negocioId) {
                        throw new \RuntimeException('Elige a qué negocio pertenece, o marca "Sirve para los dos negocios".');
                    }
                    // Simplificado (2026-11-29): solo nombre y RUT al crear. El
                    // teléfono y el correo comercial se completan después desde
                    // la ficha (ProveedoresController::ficha(), 'actualizar_proveedor').
                    $id = Compra::crearProveedor($negocioId, $nombre, Request::post('rut') ?: null, null, null);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'crear_proveedor', null,
                        'Creó el proveedor ' . $nombre, null, 'proveedor', $id, $negocioId, $negocioId === null);
                    \redirigir('proveedores.php?msg=proveedor');
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        if (Request::get('msg') === 'proveedor') $aviso = 'Proveedor creado.';

        $q = trim((string)Request::get('q'));
        $estado = Request::get('estado') ?: '';
        $proveedores = Compra::proveedoresTodos($q, $estado);
        $negociosTodos = Usuario::negociosTodos();

        View::render('proveedores/index', compact(
            'usuario', 'error', 'aviso', 'q', 'estado', 'proveedores', 'negociosTodos'
        ));
    }

    /** Ficha de UN proveedor: sus datos, sus productos y sus representantes. */
    public function ficha(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('usuarios');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';        // e(), icono(), campo_csrf()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php'; // registrar_auditoria(), cambios_json()

        $id = Request::entero('id');
        $proveedor = $id ? Compra::proveedorPorId($id) : null;
        if (!$proveedor) {
            \redirigir('proveedores.php');
        }

        $error = '';
        $aviso = '';

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('proveedor.php?id=' . $id);
            $accion = Request::post('accion');
            try {
                if ($accion === 'actualizar_proveedor') {
                    $nombre = Request::post('nombre');
                    if ($nombre === '') throw new \RuntimeException('Escribe el nombre del proveedor.');
                    $ambos = isset($_POST['ambos']) && $_POST['ambos'];
                    $negocioId = $ambos ? null : (Request::entero('negocio_id') ?: null);
                    if (!$ambos && !$negocioId) {
                        throw new \RuntimeException('Elige a qué negocio pertenece, o marca "Sirve para los dos negocios".');
                    }
                    $despues = [
                        'nombre' => $nombre,
                        'rut' => Request::post('rut') ?: null,
                        'telefono' => Request::post('telefono') ?: null,
                        'correo' => Request::post('correo') ?: null,
                        'negocio_id' => $negocioId,
                    ];
                    Compra::actualizarProveedor(
                        $id, $negocioId, $nombre, $despues['rut'], $despues['telefono'], $despues['correo']
                    );
                    $detalle = \cambios_json($proveedor, $despues, ['nombre', 'rut', 'telefono', 'correo', 'negocio_id']);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'editar_proveedor', null,
                        'Editó los datos del proveedor ' . $nombre, $detalle, 'proveedor', $id,
                        $negocioId, $negocioId === null);
                    \redirigir('proveedor.php?id=' . $id . '&msg=editado');
                }

                if ($accion === 'toggle_proveedor') {
                    Compra::toggleActivoProveedor($id);
                    $accionAud = $proveedor['activo'] ? 'desactivar_proveedor' : 'activar_proveedor';
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', $accionAud, null,
                        ($proveedor['activo'] ? 'Desactivó' : 'Activó') . ' al proveedor ' . $proveedor['nombre'],
                        null, 'proveedor', $id,
                        $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                        $proveedor['negocio_id'] === null);
                    \redirigir('proveedor.php?id=' . $id);
                }

                if ($accion === 'asignar_producto') {
                    if (!$proveedor['activo']) {
                        throw new \RuntimeException('Este proveedor está inactivo: reactívalo para asignarle productos.');
                    }
                    $productoId = Request::entero('producto_id');
                    $producto = $productoId ? Producto::porId($productoId) : null;
                    if (!$producto) throw new \RuntimeException('Ese producto no existe.');
                    $codigoProveedor = trim(Request::post('codigo_proveedor'));
                    Compra::asignarProducto($id, $productoId, $codigoProveedor !== '' ? $codigoProveedor : null);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'asignar_producto_proveedor', null,
                        'Asignó ' . $producto['nombre'] . ' al proveedor ' . $proveedor['nombre'], null, 'producto', $productoId,
                        $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                        $proveedor['negocio_id'] === null);
                    \redirigir('proveedor.php?id=' . $id);
                }

                if ($accion === 'quitar_producto') {
                    $productoId = Request::entero('producto_id');
                    Compra::quitarProducto($id, $productoId);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'quitar_producto_proveedor', null,
                        'Quitó un producto del proveedor ' . $proveedor['nombre'], null, 'producto', $productoId,
                        $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                        $proveedor['negocio_id'] === null);
                    \redirigir('proveedor.php?id=' . $id);
                }

                if ($accion === 'guardar_representante') {
                    $repId = Request::entero('id_rep');
                    $email = Request::post('email');
                    $nombreRep = Request::post('nombre');
                    $telefonoRep = Request::post('telefono') ?: null;
                    $clave = (string)($_POST['clave'] ?? ''); // nunca se trimea una clave
                    $negociosSel = array_map('intval', $_POST['negocios'] ?? []);

                    if ($repId && !Usuario::porIdYProveedor($repId, $id)) {
                        throw new \RuntimeException('Ese representante no pertenece a este proveedor.');
                    }
                    if ($email === '') {
                        throw new \RuntimeException('El correo es obligatorio.');
                    }
                    if (!$repId && strlen($clave) < 6) {
                        throw new \RuntimeException('La contraseña debe tener al menos 6 caracteres.');
                    }

                    try {
                        if ($repId) {
                            if ($clave !== '') {
                                Usuario::actualizarRepresentanteConClave(
                                    $repId, $email, $nombreRep, $id, password_hash($clave, PASSWORD_DEFAULT), $telefonoRep
                                );
                            } else {
                                Usuario::actualizarRepresentante($repId, $email, $nombreRep, $id, $telefonoRep);
                            }
                            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'editar_representante', null,
                                'Editó al representante ' . $nombreRep . ' de ' . $proveedor['nombre'], null, 'usuario', $repId,
                                $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                                $proveedor['negocio_id'] === null);
                        } else {
                            $repId = Usuario::crearRepresentante(
                                $email, $nombreRep, password_hash($clave, PASSWORD_DEFAULT), $id, $telefonoRep
                            );
                            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'crear_representante', null,
                                'Creó al representante ' . $nombreRep . ' de ' . $proveedor['nombre'], null, 'usuario', $repId,
                                $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                                $proveedor['negocio_id'] === null);
                        }
                        Usuario::reasignarNegocios($repId, $negociosSel);
                    } catch (\Throwable $e) {
                        throw new \RuntimeException(
                            str_contains($e->getMessage(), 'Duplicate')
                                ? 'Ya existe una cuenta con ese correo.'
                                : 'Error al guardar el representante.'
                        );
                    }
                    \redirigir('proveedor.php?id=' . $id);
                }

                if ($accion === 'toggle_representante') {
                    $repId = Request::entero('id_rep');
                    $rep = Usuario::porIdYProveedor($repId, $id);
                    if (!$rep) throw new \RuntimeException('Ese representante no existe para este proveedor.');
                    Usuario::toggleActivoRepresentante($repId);
                    $accionAud = $rep['activo'] ? 'desactivar_representante' : 'activar_representante';
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', $accionAud, null,
                        ($rep['activo'] ? 'Desactivó' : 'Activó') . ' al representante ' . $rep['nombre'], null, 'usuario', $repId,
                        $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                        $proveedor['negocio_id'] === null);
                    \redirigir('proveedor.php?id=' . $id);
                }

                if ($accion === 'eliminar_representante') {
                    $repId = Request::entero('id_rep');
                    $rep = Usuario::porIdYProveedor($repId, $id);
                    if (!$rep) throw new \RuntimeException('Ese representante no existe para este proveedor.');
                    Usuario::eliminar($repId);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'productos', 'eliminar_representante', null,
                        'Eliminó al representante ' . $rep['nombre'], null, 'usuario', $repId,
                        $proveedor['negocio_id'] !== null ? (int)$proveedor['negocio_id'] : null,
                        $proveedor['negocio_id'] === null);
                    \redirigir('proveedor.php?id=' . $id);
                }
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        if (Request::get('msg') === 'editado') $aviso = 'Datos del proveedor actualizados.';

        // Se vuelve a cargar siempre fresco (puede haber cambiado por la acción recién hecha).
        $proveedor = Compra::proveedorPorId($id);
        $productosProveedor = Compra::productosDe($id);
        $representantes = Usuario::representantesDe($id);
        foreach ($representantes as &$r) {
            $r['negocios_ids'] = Usuario::negociosIdsDe((int)$r['id']);
        }
        unset($r);
        $editarRepId = Request::entero('editar_rep');
        $editarRep = $editarRepId ? Usuario::porIdYProveedor($editarRepId, $id) : null;
        if ($editarRep) $editarRep['negocios_ids'] = Usuario::negociosIdsDe((int)$editarRep['id']);
        $negociosTodos = Usuario::negociosTodos();

        View::render('proveedores/ficha', compact(
            'usuario', 'error', 'aviso', 'proveedor', 'productosProveedor',
            'representantes', 'editarRep', 'negociosTodos'
        ));
    }

    /** Autocompletar de productos para asignarlos a un proveedor (ver proveedores/ficha.php). */
    public function buscarProductoJson(array $parametros = []): void
    {
        $this->exigirPermiso('usuarios');
        require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()

        $q = trim(Request::get('q'));
        if ($q === '') \responder_json(['productos' => []]);
        \responder_json(['productos' => Producto::buscarParaAsignar($q)]);
    }
}
