<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Core\View;

/**
 * Ingreso y salida de sesión.
 *   login.php  -> login()
 *   logout.php -> logout()
 *
 * No extiende BaseController: acá es al revés de las demás pantallas (si
 * HAY sesión, se redirige a home.php en vez de exigirla). Toda la lógica de
 * autenticación real sigue en lib/auth.php (login(), cerrar_sesion(),
 * motivo_bloqueo_login()) — no se duplica.
 *
 * Perfiles recordados (2026-12-25): reemplazó por completo el cookie
 * "recordar mi correo" de antes. Ahora es 100% client-side (localStorage,
 * ver assets/cuentas-recordadas.js) -- el servidor no guarda ni lee ninguna
 * cuenta recordada, solo entrega (vía Session::flash, un solo uso) los
 * datos mínimos para que el navegador los guarde DESPUÉS de un login
 * exitoso con el casillero marcado. Nunca contraseñas ni id de sesión.
 */
final class AuthController
{
    public function login(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        if (\usuario_actual()) {
            \redirigir('home.php');
        }

        $error = '';

        if (Request::metodo() === 'POST') {
            $email = Request::post('email');
            $clave = (string)($_POST['clave'] ?? ''); // nunca se trimea una clave
            $recordar = isset($_POST['recordar']);

            if ($motivo = \motivo_bloqueo_login($email)) {
                $error = $motivo;
            } elseif (\login($email, $clave, $motivoInactiva)) {
                if ($recordar) {
                    $u = \usuario_actual();
                    $perfil = \App\Core\Database::uno('SELECT nombre, color, avatar FROM usuarios WHERE id = ?', [$u['id']]) ?: [];
                    // Session::flash() solo guarda string -- se codifica a JSON
                    // acá y se decodifica en cabecera_dashboard() al leerlo.
                    Session::flash('recordar_perfil', json_encode([
                        'id' => $u['id'],
                        'email' => $email,
                        'nombre' => $perfil['nombre'] ?? $u['nombre'],
                        'color' => $perfil['color'] ?? null,
                        'avatar' => $perfil['avatar'] ?? null,
                    ]));
                }
                \redirigir('home.php');
            } else {
                $error = $motivoInactiva ?? 'Correo o contraseña incorrectos.';
            }
        }

        // Si el login falló, el navegador vuelve a mostrar el mini-formulario
        // de ese correo (en vez del selector de perfiles) -- ver login.php.
        $emailIntento = $error !== '' ? Request::post('email') : '';

        View::render('auth/login', compact('error', 'emailIntento'));
    }

    public function logout(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // estado_pendiente_salida()

        // Integración Caja <-> Asistencia: revalidado del lado del servidor
        // -- el aviso del navegador (lib/ui.php, "Cerrar sesión") ya impide
        // llegar hasta acá en el uso normal, pero esto cubre a quien escriba
        // logout.php directo en la URL. Nunca cierra nada sola, solo impide
        // la sesión y manda a resolverlo en Caja.
        $usuario = \usuario_actual();
        if ($usuario) {
            $estado = \estado_pendiente_salida($usuario);
            if ($estado['caja_abierta'] || $estado['jornada_activa']) {
                $motivos = [];
                if ($estado['caja_abierta']) {
                    $motivos[] = 'tienes una caja abierta' . ($estado['caja_info'] ? ' (' . $estado['caja_info'] . ')' : '');
                }
                if ($estado['jornada_activa']) {
                    $motivos[] = 'tu jornada de asistencia sigue activa';
                }
                Session::flash('error', 'No puedes cerrar sesión: ' . implode(' y ', $motivos) . '. Ciérrala primero en Caja.');
                \redirigir('caja.php');
            }
        }

        \cerrar_sesion();
        \redirigir('login.php');
    }
}
