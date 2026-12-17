<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Models\AsistenciaCalculo;
use App\Models\CajaSesion;
use App\Models\DispositivoAutorizado;
use App\Models\Trabajador;

/**
 * Endpoints JSON de marcación de asistencia (Fase 6: botón "Asistencia" del
 * POS + "Mi asistencia"). A propósito NO extiende BaseController (responde
 * JSON, nunca redirige) y, a diferencia de PosApiController, NUNCA exige una
 * caja abierta -- "permitir registrar asistencia sin necesidad de tener una
 * caja abierta" es un requisito explícito del dueño.
 *
 * Consultar el propio estado (accion=estado) solo exige el permiso
 * 'mi_asistencia' -- funciona desde cualquier dispositivo. MARCAR
 * (accion=marcar) exige además el PIN (el mismo que ya usa la caja,
 * usuarios.pin_hash -- decisión ya tomada en el esquema, ver lib/esquema.sql)
 * y un dispositivo autorizado (dispositivos_autorizados): el negocio de una
 * entrada nueva sale SIEMPRE del dispositivo validado, nunca de lo que mande
 * el navegador.
 */
final class AsistenciaApiController
{
    private ?array $cuerpo = null;

    public function index(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/db.php';        // responder_json()
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/permisos.php';
        require_once dirname(__DIR__, 2) . '/lib/pos.php';       // huella_pin()
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        $usuario = \usuario_actual();
        if (!$usuario || !\puede($usuario, 'mi_asistencia')) {
            \responder_json(['error' => 'Sin permiso para marcar o consultar asistencia.'], 403);
        }

        $accion = Request::get('accion') ?: Request::post('accion');

        if ($accion === 'activar_dispositivo' && Request::metodo() === 'POST') {
            $this->activarDispositivo();
            return;
        }

        if ($accion === 'marcar' && Request::metodo() === 'POST') {
            $this->marcar($usuario);
            return;
        }

        $this->estado($usuario);
    }

    /** Estado actual: jornada abierta o no, última marcación, horas ya trabajadas HOY (tramos cerrados -- el widget suma el tramo abierto en vivo con JS). */
    private function estado(array $usuario): void
    {
        $trabajador = Trabajador::porUsuarioId((int)$usuario['id']);
        if (!$trabajador) {
            \responder_json(['tiene_ficha' => false]);
        }

        $hoy = date('Y-m-d');
        $jornadaAbierta = Trabajador::jornadaAbiertaDe((int)$trabajador['id']);
        $hoyCalculo = AsistenciaCalculo::calcularRango((int)$trabajador['id'], $hoy, $hoy);
        $ultimas = Trabajador::jornadasRealesDe((int)$trabajador['id'], $hoy, $hoy);
        $ultima = $ultimas[0] ?? null;

        \responder_json([
            'tiene_ficha' => true,
            'tiene_pin' => !empty($trabajador['pin_hash']),
            'jornada_abierta' => $jornadaAbierta ? [
                'abierta_en' => $jornadaAbierta['abierta_en'],
                'negocio_nombre' => $jornadaAbierta['negocio_nombre'],
            ] : null,
            'minutos_hoy_cerrados' => $hoyCalculo['dias'][$hoy]['total'] ?? 0,
            'ultima_marcacion' => $ultima ? [
                'tipo' => $ultima['cerrada_en'] === null ? 'entrada' : 'salida',
                'hora' => substr((string)($ultima['cerrada_en'] ?? $ultima['abierta_en']), 11, 5),
            ] : null,
        ]);
    }

    private function marcar(array $usuario): void
    {
        if (!Session::csrfValido(($this->cuerpoJson()['_token'] ?? null))) {
            \responder_json(['error' => 'La página estuvo abierta demasiado tiempo. Recárgala e intenta de nuevo.'], 403);
        }

        $trabajador = Trabajador::porUsuarioId((int)$usuario['id']);
        if (!$trabajador) {
            \responder_json(['error' => 'Tu usuario no tiene una ficha de trabajador asociada.'], 409);
        }

        $cuerpo = $this->cuerpoJson();
        $tipo = $cuerpo['tipo'] ?? '';
        $pin = (string)($cuerpo['pin'] ?? '');
        $tokenDispositivo = (string)($cuerpo['dispositivo_token'] ?? '');

        if (!in_array($tipo, ['entrada', 'salida'], true)) {
            \responder_json(['error' => 'Tipo de marcación inválido.'], 422);
        }

        if (empty($trabajador['pin_hash'])) {
            \responder_json(['error' => 'Todavía no tienes un PIN configurado. Pídele a un administrador que te lo configure.'], 409);
        }
        if ($pin === '' || \huella_pin($pin, (int)$usuario['id']) !== $trabajador['pin_hash']) {
            \responder_json(['error' => 'PIN incorrecto.'], 403);
        }

        $dispositivo = DispositivoAutorizado::validar($tokenDispositivo);
        if (!$dispositivo) {
            \responder_json(['error' => 'Este dispositivo no está autorizado para marcar asistencia. Pide a un administrador que lo autorice desde Configuración.'], 403);
        }

        $pdo = Database::pdo();
        try {
            if ($tipo === 'entrada') {
                Trabajador::marcarEntrada((int)$trabajador['id'], (int)$dispositivo['negocio_id'], (int)$usuario['id'], 'pos');
                \registrar_auditoria($pdo, $usuario, 'asistencia', 'marcar_entrada', null,
                    'Marcó su propia entrada en ' . $dispositivo['nombre'] . ' (PIN + dispositivo autorizado)',
                    null, 'trabajador', (int)$trabajador['id'], (int)$dispositivo['negocio_id']);
            } else {
                // Integración Caja <-> Asistencia: nunca se puede finalizar la
                // jornada mientras queda una caja abierta bajo responsabilidad
                // de este mismo usuario -- primero hay que cerrarla (así el
                // corte de ese turno y las horas trabajadas no quedan
                // inconsistentes entre sí). Se revisa acá, el único lugar
                // donde se marca una salida, sin importar qué pantalla llamó.
                require_once dirname(__DIR__, 2) . '/lib/pos.php';
                $cajaAbierta = CajaSesion::abiertaDe((int)$usuario['id']);
                if ($cajaAbierta) {
                    \responder_json(['error' => 'No puedes finalizar tu jornada mientras tengas una caja abierta ("'
                        . ($cajaAbierta['caja'] ?: 'Caja') . '", ' . $cajaAbierta['negocio_nombre']
                        . '). Ciérrala primero.'], 409);
                }
                Trabajador::marcarSalida((int)$trabajador['id'], (int)$usuario['id']);
                \registrar_auditoria($pdo, $usuario, 'asistencia', 'marcar_salida', null,
                    'Marcó su propia salida en ' . $dispositivo['nombre'] . ' (PIN + dispositivo autorizado)',
                    null, 'trabajador', (int)$trabajador['id']);
            }
        } catch (\RuntimeException $e) {
            \responder_json(['error' => $e->getMessage()], 409);
        }

        $this->estado($usuario);
    }

    /** Valida un token sin guardar nada más que marcarlo como usado -- confirma que sirve ANTES de guardarlo en localStorage. */
    private function activarDispositivo(): void
    {
        if (!Session::csrfValido(($this->cuerpoJson()['_token'] ?? null))) {
            \responder_json(['error' => 'La página estuvo abierta demasiado tiempo. Recárgala e intenta de nuevo.'], 403);
        }
        $token = (string)($this->cuerpoJson()['token'] ?? '');
        $dispositivo = DispositivoAutorizado::validar($token);
        if (!$dispositivo) {
            \responder_json(['error' => 'Ese código no es válido o fue revocado.'], 403);
        }
        \responder_json(['ok' => true, 'nombre' => $dispositivo['nombre']]);
    }

    /** Lee el cuerpo JSON de la petición (igual que PosApiController::cuerpoJson()), cacheado -- php://input se lee una sola vez por request. */
    private function cuerpoJson(): array
    {
        if ($this->cuerpo === null) {
            $raw = file_get_contents('php://input') ?: '';
            $d = json_decode($raw, true);
            $this->cuerpo = is_array($d) ? $d : [];
        }
        return $this->cuerpo;
    }
}
