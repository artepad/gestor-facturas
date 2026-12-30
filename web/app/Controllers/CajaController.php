<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\View;
use App\Models\CajaSesion;
use App\Models\Trabajador;
use App\Models\VentaFueraCierre;
use App\Models\MpPointOrden;
use App\Models\VentaRevision;

/**
 * Caja: abrir/cerrar turno, movimientos de efectivo, arqueo.
 *
 * Fase 9 (despliegue): esta pantalla vive ahora en web/caja.php (un archivo
 * puente que llama directo a este Controlador) — misma direccion de siempre.
 */
final class CajaController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('ventas');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';     // negocios_visibles()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';       // clp(), icono(), cabecera/pie
        require_once dirname(__DIR__, 2) . '/lib/pos.php';      // parsear_monto() vive en ui.php; pos.php por si acaso

        $negocios = \negocios_visibles($usuario);
        $idsVisibles = array_map(fn($n) => (int)$n['id'], $negocios);
        $esAdmin = ($usuario['rol'] ?? '') === 'admin';

        $sesion = CajaSesion::abiertaDe((int)$usuario['id']);

        $error = Session::flash('error') ?? '';
        $aviso = '';
        $corteNuevo = (int)Request::entero('cerrada');
        if ($corteNuevo > 0) {
            $aviso = 'Caja cerrada. El corte del turno ya quedó registrado en Ingresos.';
        }

        $resumen       = $sesion ? CajaSesion::resumen((int)$sesion['id']) : null;
        $movimientos   = $sesion ? CajaSesion::movimientos((int)$sesion['id']) : [];
        // Ventas de este turno que llegaron pero no se pudieron registrar: no
        // están sumadas en el efectivo esperado, así que se avisa antes de cerrar.
        $enRevision    = $sesion ? VentaRevision::bloqueadasDeCaja((int)$sesion['id']) : [];
        $enEspera      = $sesion ? CajaSesion::ticketsEnEspera((int)$sesion['id']) : 0;
        // Todas las sesiones abiertas en los negocios visibles: el admin las ve
        // en la tabla "Otras cajas abiertas"; TODOS los roles la necesitan
        // (aunque no se muestre como tabla) para avisar, al elegir el nombre de
        // la caja a abrir, si ese nombre ya está en uso en ese negocio.
        $sesionesAbiertas = CajaSesion::abiertasEn($idsVisibles);
        $otrasAbiertas    = $esAdmin ? $sesionesAbiertas : [];
        // El admin necesita el efectivo esperado de cada caja ajena para
        // poder cerrarla a distancia (botón "Cerrar" de la tabla de abajo):
        // son pocas sesiones abiertas a la vez, así que calcularlo una por
        // una acá es barato y evita duplicar la lógica de resumen_caja().
        foreach ($otrasAbiertas as &$s) {
            if ($sesion && (int)$s['id'] === (int)$sesion['id']) continue;
            $s['esperado'] = CajaSesion::resumen((int)$s['id'])['efectivo_esperado'] ?? 0;
        }
        unset($s);
        // Una vendedora solo ve su propio historial de cierres (no el de sus
        // compañeras); el admin sigue viendo el de todos — mismo criterio
        // que "Cajas abiertas de otros" arriba.
        $historial     = CajaSesion::cerradasEn($idsVisibles, 7, $esAdmin ? null : (int)$usuario['id']);
        // Efectivo de ventas registradas después de cerrar: explica (sin cambiar)
        // la diferencia que se ve en el historial.
        foreach ($historial as &$t) $t['fuera_cierre'] = VentaFueraCierre::efectivoDeSesion((int)$t['id']);
        unset($t);
        $avisoLarga    = $sesion ? CajaSesion::avisoSiLlevaMuchoAbierta($sesion) : null;
        // Caja Express: celular/tablet sin efectivo (ver CLAUDE.md, módulo
        // Ventas/POS). La vista oculta entradas/salidas y simplifica el cierre.
        $esExpress     = $sesion && ($sesion['tipo'] ?? 'fisica') === 'express';
        // Tema visual elegido en el POS (menú Opciones -> Temas): caja.php lo
        // hereda tal cual, solo para que se vea igual que la pantalla de
        // venta — el selector en sí vive únicamente en pos.php.
        $temaPos       = (string)(Database::valor('SELECT tema_pos FROM usuarios WHERE id = ?', [$usuario['id']]) ?: 'clasico');

        // Fase 6 (Asistencia): botón "Asistencia" en la cabecera (funciona con
        // o sin caja abierta). Integración Caja <-> Asistencia (Fase 7): el
        // botón se muestra con la ficha exista o no esté activa (igual que
        // antes); las tres reglas nuevas de abajo exigen además que esté
        // ACTIVA -- una ficha desactivada (ex trabajador) no debe bloquear
        // nada, aunque el registro siga existiendo para no perder historial.
        $tieneFichaAsistencia = \puede($usuario, 'mi_asistencia');
        $trabajadorPropio = $tieneFichaAsistencia ? Trabajador::porUsuarioId((int)$usuario['id']) : null;
        $tieneFichaAsistencia = $trabajadorPropio !== null;
        $fichaActiva = $trabajadorPropio !== null && (bool)$trabajadorPropio['activo'];
        $jornadaAbiertaPropia = $trabajadorPropio ? Trabajador::jornadaAbiertaDe((int)$trabajadorPropio['id']) : null;

        // Regla 1 (Apertura): con ficha activa y sin jornada abierta, no se
        // puede abrir ninguna caja (Principal/Secundaria/Express, todas pasan
        // por el mismo CajaController::abrir()) hasta marcar la entrada --
        // revalidado siempre en el servidor, esto es solo para la interfaz.
        $debeMarcarEntrada = $fichaActiva && !$jornadaAbiertaPropia;
        // Jornada "probablemente olvidada" (lleva demasiado tiempo abierta):
        // nunca se cierra sola, solo se avisa.
        $avisoJornadaLarga = $jornadaAbiertaPropia ? Trabajador::avisoJornadaLarga($jornadaAbiertaPropia) : null;
        // Regla 2 (Cierre): tras cerrar la ÚLTIMA caja bajo su responsabilidad
        // (hoy, como mucho hay una caja abierta por usuario -- ver
        // sesion_abierta_de() en lib/pos.php -- así que "sin $sesion" ya
        // equivale a "ninguna caja propia abierta"), con jornada todavía
        // activa, se le exige decidir: finalizar jornada o seguir
        // trabajando. Nunca se decide sola -- se vuelve a preguntar en cada
        // visita a esta pantalla mientras quede pendiente. "Jornada abierta +
        // cero cajas abiertas" también es cierto apenas se marca la entrada,
        // antes de abrir la primera caja del día -- eso NO debe disparar este
        // popup (todavía no cerró nada), así que además se exige que ya haya
        // abierto alguna caja desde que empezó esta jornada.
        $debeDecidirJornada = $fichaActiva && $jornadaAbiertaPropia && !$sesion
            && CajaSesion::huboCajaDesde((int)$usuario['id'], (string)$jornadaAbiertaPropia['abierta_en']);
        $csrfToken = Session::tokenCsrf();

        View::render('caja/index', compact(
            'usuario', 'negocios', 'esAdmin', 'sesion', 'error', 'aviso', 'corteNuevo',
            'resumen', 'movimientos', 'enEspera', 'otrasAbiertas', 'historial',
            'avisoLarga', 'sesionesAbiertas', 'esExpress', 'temaPos',
            'tieneFichaAsistencia', 'jornadaAbiertaPropia', 'csrfToken',
            'debeMarcarEntrada', 'avisoJornadaLarga', 'debeDecidirJornada', 'enRevision'
        ));
    }

    public function abrir(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('ventas');
        $this->verificarCsrf('caja.php');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        try {
            if (CajaSesion::abiertaDe((int)$usuario['id'])) {
                throw new \RuntimeException('Ya tienes una caja abierta.');
            }

            // Integración Caja <-> Asistencia (Fase 7): con ficha de
            // trabajador ACTIVA, exigir jornada laboral activa para abrir
            // CUALQUIER caja (Principal/Secundaria/Express pasan todas por
            // acá). Un admin sin ficha nunca entra a este bloque. La única
            // salida es la excepción administrativa de emergencia, solo para
            // rol admin y con motivo obligatorio -- queda en Auditoría aparte
            // de la del alta de la caja. Esta es la validación de SERVIDOR;
            // la interfaz (caja/index.php) solo evita el viaje en vano.
            $trabajador = Trabajador::porUsuarioId((int)$usuario['id']);
            $excepcionMotivo = null;
            if ($trabajador && (bool)$trabajador['activo'] && !Trabajador::jornadaAbiertaDe((int)$trabajador['id'])) {
                $esAdminSolicitante = ($usuario['rol'] ?? '') === 'admin';
                $motivo = trim((string)Request::post('excepcion_motivo'));
                if ($esAdminSolicitante && Request::post('excepcion_emergencia') === '1' && $motivo !== '') {
                    $excepcionMotivo = $motivo;
                } else {
                    throw new \RuntimeException('Debes marcar tu entrada de asistencia antes de abrir una caja.');
                }
            }

            $negocioId = Request::entero('negocio_id');
            $idsVisibles = array_map(fn($n) => (int)$n['id'], \negocios_visibles($usuario));
            if (!in_array($negocioId, $idsVisibles, true)) {
                throw new \RuntimeException('Selecciona un negocio válido.');
            }
            $tipo = Request::post('tipo') === 'express' ? 'express' : 'fisica';
            $fondo = $tipo === 'express' ? 0.0 : (\parsear_monto(Request::post('fondo_inicial')) ?? 0.0);
            if ($fondo < 0) {
                throw new \RuntimeException('El fondo inicial no puede ser negativo.');
            }
            if ($fondo > 300000) {
                throw new \RuntimeException('El fondo inicial no puede superar $300.000.');
            }
            $caja = Request::post('caja');
            $sesionId = CajaSesion::abrir($usuario, $negocioId, $caja, $fondo, $tipo);
            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'abrir_caja', null,
                'Abrió la caja ' . ($caja !== '' ? $caja : '(sin nombre)')
                . ($tipo === 'express' ? ' (Express, sin efectivo)' : ' con fondo ' . \clp($fondo)),
                null, 'negocio', $negocioId, $negocioId);

            if ($excepcionMotivo !== null) {
                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'asistencia', 'excepcion_asistencia_apertura_caja', null,
                    'Abrió la caja sin marcar su entrada de asistencia (excepción administrativa de emergencia). Motivo: ' . $excepcionMotivo,
                    null, 'caja_sesion', $sesionId, $negocioId);
            }
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            \redirigir('caja.php');
        }
        // Apertura exitosa: directo a vender, en vez de volver a esta pantalla
        // (antes rebotaba a caja.php, que mostraba de entrada el panel de
        // cierre — confuso justo después de abrir).
        \redirigir('pos.php');
    }

    public function movimiento(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('ventas');
        $this->verificarCsrf('caja.php');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        try {
            $sesion = CajaSesion::abiertaDe((int)$usuario['id']);
            if (!$sesion) {
                throw new \RuntimeException('No tienes una caja abierta.');
            }
            if (($sesion['tipo'] ?? 'fisica') === 'express') {
                throw new \RuntimeException('La Caja Express no maneja efectivo: no hay movimientos que registrar.');
            }
            $tipo = Request::post('tipo') === 'entrada' ? 'entrada' : 'salida';
            $monto = \parsear_monto(Request::post('monto'));
            if ($monto === null || $monto <= 0) {
                throw new \RuntimeException('Indica un monto válido mayor que cero.');
            }
            $motivo = Request::post('motivo');
            if ($tipo === 'salida' && $motivo === '') {
                throw new \RuntimeException('Escribe el motivo de la salida (para qué se sacó la plata).');
            }
            CajaSesion::registrarMovimiento($usuario, (int)$sesion['id'], $tipo, $monto, $motivo);
            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'movimiento_caja', null,
                ucfirst($tipo) . ' de efectivo por ' . \clp($monto) . ($motivo !== '' ? " ($motivo)" : ''),
                null, 'caja_sesion', (int)$sesion['id'], (int)$sesion['negocio_id']);
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
        }
        \redirigir('caja.php');
    }

    public function cerrar(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('ventas');
        $this->verificarCsrf('caja.php');
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        try {
            $sesion = CajaSesion::abiertaDe((int)$usuario['id']);
            if (!$sesion) {
                throw new \RuntimeException('No tienes una caja abierta.');
            }
            $contado = \parsear_monto(Request::post('efectivo_contado'));
            if ($contado === null) {
                throw new \RuntimeException('Escribe cuánto efectivo contaste (aunque sea 0).');
            }
            if ($contado < 0) {
                throw new \RuntimeException('El efectivo contado no puede ser negativo.');
            }
            $pendientes = $this->avisoVentasSinRegistrar((int)$sesion['id']);
            $nota = trim($pendientes . ' ' . Request::post('nota'));
            $r = CajaSesion::cerrar($usuario, (int)$sesion['id'], $contado, mb_substr($nota, 0, 255));
            MpPointOrden::derivarDeCajasCerradas(true);
            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'cerrar_caja', null,
                'Cerró la caja. Esperado ' . \clp($r['efectivo_esperado']) . ', contado ' . \clp($contado)
                . ', diferencia ' . \clp($r['diferencia']) . ($pendientes !== '' ? '. ' . $pendientes : ''),
                null, 'caja_sesion', (int)$sesion['id'], (int)$sesion['negocio_id']);

            // Integración Caja <-> Asistencia (Fase 7): la pregunta "¿finalizas
            // tu jornada?" ya NO se decide acá (antes era un checkbox del
            // mismo formulario de cierre) -- ahora caja/index.php, al volver
            // a renderizar tras este redirect, decide sola si corresponde
            // mostrar el popup obligatorio (ver $debeDecidirJornada en
            // CajaController::index()), y esa decisión se toma con PIN,
            // aparte, nunca junto con el cierre de la caja.

            \redirigir('caja.php?cerrada=' . (int)($r['corte_id'] ?? 0));
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            \redirigir('caja.php');
        }
    }

    /**
     * Texto que queda en la nota del turno y en Auditoría si se cierra con
     * ventas que no están sumadas en el corte: las que siguen guardadas en el
     * equipo de la vendedora (lo informa su navegador) y las que están en
     * revisión. Así una diferencia por esta causa nunca queda sin explicación.
     */
    private function avisoVentasSinRegistrar(int $sesionId, bool $delNavegador = true): string
    {
        $n = $delNavegador ? min(999, max(0, Request::entero('pendientes_n'))) : 0;
        $partes = [];
        if ($n > 0) {
            $partes[] = $n . ' sin subir por ' . \clp(max(0, (float)Request::post('pendientes_total')));
        }
        $rev = VentaRevision::bloqueadasDeCaja($sesionId);
        if ($rev) {
            $partes[] = count($rev) . ' en revisión por ' . \clp(array_sum(array_column($rev, 'total')));
        }
        return $partes ? 'Ventas no incluidas en este corte: ' . implode(' y ', $partes) . '.' : '';
    }

    /**
     * Solo admin: cierra el turno de OTRA persona (quedó abierto por error,
     * sin internet, o la vendedora ya no está disponible). Mismo arqueo que
     * un cierre normal — el admin igual necesita el efectivo contado real
     * (lo pide por teléfono o va a mirar la caja), no se inventa un cuadre.
     * Queda registrado en auditoría y en la nota del turno quién lo cerró y
     * que no fue la persona que lo abrió.
     */
    public function cerrarAjena(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('ventas');
        if (($usuario['rol'] ?? '') !== 'admin') {
            \redirigir('home.php');
        }
        $this->verificarCsrf('caja.php');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

        try {
            $sesionId = Request::entero('sesion_id');
            $sesion = CajaSesion::porId($sesionId);
            if (!$sesion || $sesion['estado'] !== 'abierta') {
                throw new \RuntimeException('Esa caja ya no está abierta (puede que alguien ya la haya cerrado).');
            }
            $idsVisibles = array_map(fn($n) => (int)$n['id'], \negocios_visibles($usuario));
            if (!in_array((int)$sesion['negocio_id'], $idsVisibles, true)) {
                throw new \RuntimeException('No tienes acceso a ese negocio.');
            }
            $contado = \parsear_monto(Request::post('efectivo_contado'));
            if ($contado === null) {
                throw new \RuntimeException('Escribe cuánto efectivo contaste (aunque sea 0).');
            }
            if ($contado < 0) {
                throw new \RuntimeException('El efectivo contado no puede ser negativo.');
            }
            $cajero = $sesion['cajero'] ?: 'quien la abrió';
            $nota = Request::post('nota');
            $pendientes = $this->avisoVentasSinRegistrar($sesionId, false);
            $notaFinal = mb_substr("Cerrada por {$usuario['nombre']} (admin), no por $cajero."
                       . ($pendientes !== '' ? ' ' . $pendientes : '')
                       . ($nota !== '' ? ' ' . $nota : ''), 0, 255);

            $r = CajaSesion::cerrar($usuario, $sesionId, $contado, $notaFinal);
            MpPointOrden::derivarDeCajasCerradas(true);
            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'ventas', 'cerrar_caja_ajena', null,
                "Cerró la caja de $cajero ({$sesion['negocio_nombre']}"
                . ($sesion['caja'] ? ", {$sesion['caja']}" : '') . '). Esperado '
                . \clp($r['efectivo_esperado']) . ', contado ' . \clp($contado)
                . ', diferencia ' . \clp($r['diferencia']),
                null, 'caja_sesion', $sesionId, (int)$sesion['negocio_id']);
            \redirigir('caja.php?cerrada=' . (int)($r['corte_id'] ?? 0));
        } catch (\Throwable $e) {
            Session::flash('error', $e->getMessage());
            \redirigir('caja.php');
        }
    }
}
