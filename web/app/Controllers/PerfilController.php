<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Models\Usuario;

/**
 * Preferencias de la propia cuenta (nunca de otra): hoy solo el avatar del
 * sidebar/login (2026-12-25). Cualquier sesión válida puede tocar esto --
 * no depende de ningún permiso de módulo, es sobre uno mismo.
 *   perfil_avatar.php -> avatar() (POST, JSON)
 */
final class PerfilController extends BaseController
{
    public function avatar(array $parametros = []): void
    {
        $usuario = $this->exigirSesion();
        require_once dirname(__DIR__, 2) . '/lib/db.php'; // responder_json()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';  // avatares_disponibles()

        if (!Session::csrfValido(Request::post('_token'))) {
            \responder_json(['error' => 'La página estuvo abierta demasiado tiempo. Vuelve a intentarlo.'], 403);
        }

        $clave = trim((string)Request::post('avatar'));
        if ($clave !== '' && !isset(\avatares_disponibles()[$clave])) {
            \responder_json(['error' => 'Ese avatar no existe.'], 422);
        }

        Usuario::actualizarAvatar((int)$usuario['id'], $clave !== '' ? $clave : null);
        \responder_json(['ok' => true, 'avatar' => $clave !== '' ? $clave : null]);
    }
}
