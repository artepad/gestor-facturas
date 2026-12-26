<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Session;
use App\Core\View;
use App\Models\CajaSesion;
use App\Models\Configuracion;
use App\Models\NegocioMercadoPago;
use App\Models\Promocion;
use App\Models\Reposicion;
use App\Models\Venta;

/**
 * Pantalla de venta.
 *
 * Fase 9 (despliegue): vive en web/pos.php (archivo puente que llama directo
 * a este Controlador) — misma direccion de siempre. pos_api.php es el motor
 * de cobro (ver PosApiController), tambien puenteado a su Controlador.
 */
final class PosController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('ventas');

        $sesion = CajaSesion::abiertaDe((int)$usuario['id']);
        if (!$sesion) {
            // Sin turno abierto no se vende (decisión de diseño, igual que pos.php).
            \redirigir('caja.php');
        }

        require_once dirname(__DIR__, 2) . '/lib/auth.php';   // puede_ver_negocio()
        if (!\puede_ver_negocio($usuario, (int)$sesion['negocio_id'])) {
            \redirigir('home.php');
        }

        // Cerrojo local de la caja: misma huella que el PC valida sin internet.
        $pinHash = (string)(Database::valor('SELECT pin_hash FROM usuarios WHERE id = ?', [$usuario['id']]) ?: '');
        // Tema visual elegido (menú Opciones -> Temas). Ver lib/ui.php::cabecera_dashboard().
        $temaPos = (string)(Database::valor('SELECT tema_pos FROM usuarios WHERE id = ?', [$usuario['id']]) ?: 'clasico');

        $espera   = Venta::listarEspera((int)$sesion['id']);
        $ultima   = Venta::ultimaDelTurno((int)$sesion['id']);
        $resumen  = CajaSesion::resumen((int)$sesion['id']);
        $avisoLarga = CajaSesion::avisoSiLlevaMuchoAbierta($sesion);
        $promos   = Promocion::vigentes((int)$sesion['negocio_id']);
        $csrfToken = Session::tokenCsrf();
        // Caja Express: celular/tablet sin efectivo (ver CLAUDE.md, módulo
        // Ventas/POS). La vista oculta todo lo que implique efectivo; el
        // rechazo real vive en el servidor (PosApiController/lib/pos.php).
        $esExpress = ($sesion['tipo'] ?? 'fisica') === 'express';

        // Medio de pago "Fiado": oculto si este negocio no tiene ningún
        // cliente registrado en Fiados (2026-12-24, ver web/CLAUDE.md). Se
        // recalcula en cada carga de pos.php, así que en cuanto se registre
        // un primer cliente, el botón aparece solo sin tocar nada más.
        $hayClientesFiado = Venta::hayClientesFiado((int)$sesion['negocio_id']);

        // Verificación de transferencias (Mercado Pago, ver web/CLAUDE.md):
        // el botón "Verificar transferencia" solo aparece si este negocio lo
        // tiene activado Y configurado -- para el resto, cero cambio visual.
        $mpActivo = NegocioMercadoPago::activadoPara((int)$sesion['negocio_id']);
        $mpVentanaMinutos = $mpActivo ? NegocioMercadoPago::ventanaMinutos((int)$sesion['negocio_id']) : 5;

        // Fase 6A: notificaciones/contadores de Reposición dentro del POS
        // (ventana principal: ver assets/reposicion_notificaciones.js).
        $contadorReposicion = Reposicion::contadorAccion([(int)$sesion['negocio_id']]);

        // Integración Salidas de Caja <-> Gastos (2026-12-11): la opción
        // "Gasto del negocio" del modal de salida reutiliza el mismo permiso
        // que ya existía para registrar un gasto (gastos_registrar, vendedor)
        // o el completo (gastos, admin) — nadie gana un permiso nuevo. Si no
        // tiene ninguno de los dos, la vista ni muestra la opción. La
        // categoría ya no la elige quien hace el retiro (se asigna sola en
        // el servidor — ver Gasto::categoriaGastosDeCaja()), así que la
        // vista no necesita la lista de categorías.
        $puedeGasto = \puede($usuario, 'gastos') || \puede($usuario, 'gastos_registrar');

        // Identificador de esta instalación (ver web/CLAUDE.md "Identificador
        // de instalación"): el navegador lo compara contra el que ya tenía
        // guardado para detectar si está hablando con una instalación
        // distinta (otra base de datos restaurada) y, de ser así, renovar su
        // catálogo local y dejar de confiar en ventas pendientes viejas.
        $instalacionId = Configuracion::instalacionId();

        View::render('pos/index', compact(
            'usuario', 'sesion', 'pinHash', 'temaPos', 'espera', 'ultima', 'resumen',
            'avisoLarga', 'promos', 'csrfToken', 'esExpress', 'contadorReposicion',
            'puedeGasto', 'instalacionId', 'hayClientesFiado', 'mpActivo', 'mpVentanaMinutos'
        ));
    }
}
