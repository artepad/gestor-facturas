<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\Usuario;

/**
 * Gestión de usuarios del dashboard. Solo admin.
 *   usuarios.php            -> listado
 *   usuarios.php?editar=N   -> editar (N=0 crea)
 * Lista, crea, edita (clave opcional), asigna negocios y elimina usuarios.
 */
final class UsuariosController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('usuarios');
        require_once dirname(__DIR__, 2) . '/lib/permisos.php'; // roles_disponibles(), nombre_rol()
        require_once dirname(__DIR__, 2) . '/lib/pos.php';      // huella_pin() del cerrojo de la caja
        require_once dirname(__DIR__, 2) . '/lib/ui.php';       // parsear_monto(), clp()

        $error = '';
        $exito = '';

        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('usuarios.php');
            $accion = Request::post('accion');

            if ($accion === 'guardar') {
                $uid = Request::entero('id');
                $esNuevo = !$uid;
                $antes = $uid ? Usuario::porId($uid) : null;
                $email = Request::post('email');
                $nombre = Request::post('nombre');
                $clave = (string)($_POST['clave'] ?? ''); // nunca se trimea una clave
                $rol = Request::post('rol');
                $rolValido = array_key_exists($rol, \roles_disponibles());
                $negociosSel = array_map('intval', $_POST['negocios'] ?? []);
                $colorPost = Request::post('color');
                $color = preg_match('/^#[0-9a-fA-F]{6}$/', $colorPost) ? strtolower($colorPost) : Usuario::colorSugerido();

                // Meta mensual de ventas (Home del vendedor, Fase 4): solo
                // aplica a rol=vendedor -- cualquier otro rol la deja en
                // null, aunque el formulario mande algo (ej. se cambió el
                // rol en el mismo guardado), para que no quede una meta
                // huérfana en una cuenta que ya no es vendedora. Campo
                // vacío = sin meta/"desactivada" (parsear_monto ya
                // devuelve null para una cadena vacía).
                $metaPost = trim((string)($_POST['meta_mensual'] ?? ''));
                $metaInvalida = false;
                $meta = $metaPost === '' ? null : \parsear_monto($metaPost);
                if ($metaPost !== '' && ($meta === null || $meta < 0)) {
                    $metaInvalida = true;
                }

                // Salvaguarda: no dejar el sistema sin ningún administrador
                $degradaUltimoAdmin = false;
                if ($uid && $rol !== 'admin' && Usuario::rolDe($uid) === 'admin') {
                    $degradaUltimoAdmin = Usuario::contarAdmins() <= 1;
                }

                if ($email === '') {
                    $error = 'El correo es obligatorio.';
                } elseif (!$rolValido) {
                    // Rechaza cualquier rol que no esté en ROLES (ej. un rol ya
                    // retirado, o un POST armado a mano) — nunca lo degrada en
                    // silencio a 'vendedor': quien manda datos inválidos se entera.
                    $error = 'Rol inválido.';
                } elseif ($uid && Usuario::rolDe($uid) === 'representante') {
                    // Defensa en profundidad (ver nota de Usuario::todosConNegocios()):
                    // aunque el formulario nunca ofrece este id, nada impide un POST
                    // armado a mano con el id de un representante — se corta acá,
                    // no solo ocultando el caso en la vista.
                    $error = 'Esta cuenta es de un representante de proveedor: edítala desde Compras → Proveedores.';
                } elseif (!$uid && strlen($clave) < 6) {
                    $error = 'La contraseña debe tener al menos 6 caracteres.';
                } elseif ($degradaUltimoAdmin) {
                    $error = 'Debe quedar al menos un administrador. Nombra otro admin antes de cambiar este rol.';
                } elseif ($metaInvalida) {
                    $error = 'La meta mensual debe ser un monto válido.';
                } else {
                    try {
                        if ($uid) {
                            if ($clave !== '') {
                                Usuario::actualizarConClave($uid, $email, $nombre, $rol, password_hash($clave, PASSWORD_DEFAULT), $color);
                            } else {
                                Usuario::actualizar($uid, $email, $nombre, $rol, $color);
                            }
                        } else {
                            $uid = Usuario::crear($email, $nombre, $rol, password_hash($clave, PASSWORD_DEFAULT), $color);
                        }
                        // PIN de la caja: cerrojo local del terminal, no una contraseña.
                        // Vacío = no se toca; "0" borra el PIN existente.
                        $pin = preg_replace('/\D/', '', $_POST['pin'] ?? '');
                        $pinCambio = null; // null = no se tocó; 'borrado' | 'establecido'
                        if ($pin !== '') {
                            Usuario::actualizarPin($uid, \huella_pin($pin, $uid));
                            $pinCambio = $pin === '0' ? 'borrado' : 'establecido';
                        }
                        // Reasignar negocios (los roles no-admin trabajan solo sus negocios)
                        $negociosAntes = $antes ? Usuario::negociosIdsDe($uid) : [];
                        Usuario::reasignarNegocios($uid, $rol !== 'admin' ? $negociosSel : []);

                        // Meta mensual de ventas: solo queda guardada si el rol final es
                        // vendedor (ver comentario de arriba sobre no dejarla huérfana).
                        $metaAntes = $antes['meta_mensual'] ?? null;
                        $metaNueva = $rol === 'vendedor' ? $meta : null;
                        Usuario::actualizarMetaMensual($uid, $metaNueva);
                        $metaCambio = null; // null = no cambió
                        if ((float)($metaAntes ?? 0) !== (float)($metaNueva ?? 0) || ($metaAntes === null) !== ($metaNueva === null)) {
                            $metaCambio = $metaNueva === null ? 'desactivada' : ($metaAntes === null ? 'establecida' : 'modificada');
                        }

                        $exito = 'Usuario guardado.';

                        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                        if ($esNuevo) {
                            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'crear_usuario', null,
                                'Creó al usuario ' . $nombre . ' (' . $email . '), rol ' . \nombre_rol($rol),
                                null, 'usuario', $uid, null, true);
                            if ($pinCambio !== null) {
                                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'establecer_pin_usuario', null,
                                    'Estableció el PIN de caja de ' . $nombre, null, 'usuario', $uid, null, true);
                            }
                            if ($metaCambio === 'establecida') {
                                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'cambiar_meta_usuario', null,
                                    'Asignó una meta mensual de ' . \clp($metaNueva) . ' a ' . $nombre, null, 'usuario', $uid, null, true);
                            }
                        } else {
                            $antesFmt = [
                                'email' => $antes['email'], 'nombre' => $antes['nombre'],
                                'rol' => \nombre_rol($antes['rol']), 'color' => $antes['color'],
                            ];
                            $despuesFmt = [
                                'email' => $email, 'nombre' => $nombre,
                                'rol' => \nombre_rol($rol), 'color' => $color,
                            ];
                            $detalle = \cambios_json($antesFmt, $despuesFmt, ['email', 'nombre', 'rol', 'color']);
                            sort($negociosAntes);
                            $negociosDespues = $rol !== 'admin' ? $negociosSel : [];
                            sort($negociosDespues);
                            if ($negociosAntes !== $negociosDespues) {
                                $cambios = $detalle ? json_decode($detalle, true) : [];
                                $cambios['negocios'] = ['antes' => count($negociosAntes), 'despues' => count($negociosDespues)];
                                $detalle = json_encode($cambios, JSON_UNESCAPED_UNICODE);
                            }
                            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'editar_usuario', null,
                                'Editó al usuario ' . $nombre, $detalle, 'usuario', $uid, null, true);
                            if ($clave !== '') {
                                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'cambiar_clave_usuario', null,
                                    'Cambió la contraseña de ' . $nombre, null, 'usuario', $uid, null, true);
                            }
                            if ($pinCambio !== null) {
                                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios',
                                    $pinCambio === 'borrado' ? 'borrar_pin_usuario' : 'cambiar_pin_usuario', null,
                                    ($pinCambio === 'borrado' ? 'Borró' : 'Cambió') . ' el PIN de caja de ' . $nombre,
                                    null, 'usuario', $uid, null, true);
                            }
                            if ($metaCambio !== null) {
                                $descMeta = match ($metaCambio) {
                                    'desactivada' => 'Desactivó la meta mensual de ' . $nombre,
                                    'establecida' => 'Asignó una meta mensual de ' . \clp($metaNueva) . ' a ' . $nombre,
                                    default       => 'Cambió la meta mensual de ' . $nombre . ' a ' . \clp($metaNueva)
                                        . ' (antes ' . \clp((float)$metaAntes) . ')',
                                };
                                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'cambiar_meta_usuario', null,
                                    $descMeta, null, 'usuario', $uid, null, true);
                            }
                        }
                    } catch (\Throwable $e) {
                        $error = str_contains($e->getMessage(), 'Duplicate')
                            ? 'Ya existe un usuario con ese correo.'
                            : 'Error al guardar.';
                    }
                }
            } elseif ($accion === 'eliminar') {
                $uid = Request::entero('id');
                $uDel = Usuario::porId($uid);
                $rolDel = $uDel['rol'] ?? null;
                if ($uid === (int)$usuario['id']) {
                    $error = 'No puedes eliminar tu propio usuario.';
                } elseif ($rolDel === 'representante') {
                    // Las cuentas de representantes de proveedor no se tocan desde
                    // acá (ver nota de Usuario::todosConNegocios()): se eliminan
                    // desde Compras -> Proveedores, donde se valida a qué
                    // proveedor pertenecen antes de borrar.
                    $error = 'Esta cuenta es de un representante de proveedor: elimínala desde Compras → Proveedores.';
                } elseif ($rolDel === 'admin' && Usuario::contarAdmins() <= 1) {
                    $error = 'No puedes eliminar al único administrador.';
                } elseif ($uDel) {
                    Usuario::eliminar($uid);
                    require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'usuarios', 'eliminar_usuario', null,
                        'Eliminó al usuario ' . $uDel['nombre'] . ' (' . $uDel['email'] . '), rol ' . \nombre_rol($rolDel),
                        null, 'usuario', $uid, null, true);
                    $exito = 'Usuario eliminado.';
                }
            }
        }

        $usuarios = Usuario::todosConNegocios();
        $negociosTodos = Usuario::negociosTodos();

        $editar = null;
        if (Request::get('editar') !== '') {
            $editar = Usuario::porId(Request::entero('editar'));
            // Blindaje: ni por URL a mano se puede traer acá una cuenta de
            // representante (ver nota de Usuario::todosConNegocios()) — el
            // selector de rol de este formulario ni siquiera la contempla.
            if ($editar && $editar['rol'] === 'representante') {
                $editar = null;
            }
            if ($editar) {
                $editar['negocios_ids'] = Usuario::negociosIdsDe((int)$editar['id']);
            }
        }
        $modoFormulario = ($editar !== null || Request::get('editar') !== '');
        $colorSugerido = ($editar === null) ? Usuario::colorSugerido() : '';

        View::render('usuarios/index', compact(
            'usuario', 'error', 'exito', 'usuarios', 'negociosTodos', 'editar', 'modoFormulario', 'colorSugerido'
        ));
    }
}
