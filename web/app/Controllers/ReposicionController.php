<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use App\Models\CajaSesion;
use App\Models\Reposicion;

/**
 * Reposición de productos entre sucursales — módulo independiente
 * (reposicion.php), dentro del grupo de menú "Productos".
 *
 * Fase 2: solo estructura visual y de consulta (4 pestañas, contadores,
 * buscador, filtros, listado y vista de detalle). La creación de pedidos,
 * el guardado automático del borrador, la preparación y los cambios de
 * estado se agregan en las fases siguientes — por eso este Controlador
 * todavía no tiene ninguna acción POST.
 *
 * Permiso 'reposicion': compartido admin+vendedor (ver lib/permisos.php).
 * Lo que varía por usuario es sobre qué negocio puede OPERAR más adelante
 * (negocios_visibles, igual que Inventario/Compras/Proveedores) — consultar
 * el historial entre ambos negocios (pestaña "Todas las solicitudes") es
 * universal y no depende de esa lista.
 */
final class ReposicionController extends BaseController
{
    private const POR_PAGINA = 20;
    private const TABS = ['actual', 'recibidas', 'realizadas', 'todas'];
    /** Fase 5: pestañas que existen dentro de la ventana embebida en el POS
     *  ("Todas las solicitudes" es una vista de auditoría cruzada entre
     *  negocios, propia del módulo independiente — no se ofrece en el POS). */
    private const TABS_EMBEBIDO = ['actual', 'recibidas', 'realizadas'];

    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('reposicion');
        require_once dirname(__DIR__, 2) . '/lib/auth.php'; // negocios_visibles()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';   // icono(), clp(), fecha_dmy()

        $negocios = \negocios_visibles($usuario);
        $idsVisibles = array_map(fn($n) => (int)$n['id'], $negocios);

        // Fase 5: ventana de Reposición embebida dentro del POS (iframe en
        // app/views/pos/index.php). El negocio NUNCA se pide de nuevo ni se
        // confía en un negocio_id del cliente: se deriva del turno de caja
        // realmente abierto para este usuario, igual que PosController::index()
        // -- así nunca puede quedar desalineado con la caja donde está
        // trabajando (el pedido del dueño: "no usar un negocio predeterminado
        // del usuario que pueda ser diferente al negocio donde está trabajando").
        $embebido = Request::get('embebido') === '1';
        $temaPos = null;
        if ($embebido) {
            $sesion = CajaSesion::abiertaDe((int)$usuario['id']);
            if (!$sesion || !in_array((int)$sesion['negocio_id'], $idsVisibles, true)) {
                http_response_code(409);
                echo '<p style="font:14px system-ui;padding:24px;color:#6c757d">'
                    . 'No hay un turno de caja abierto para este usuario. Vuelve a abrir el POS.</p>';
                return;
            }
            $negocioId = (int)$sesion['negocio_id'];
            $temaPos = (string)(Database::valor('SELECT tema_pos FROM usuarios WHERE id = ?', [$usuario['id']]) ?: 'clasico');
        } else {
            $negocioId = Request::entero('negocio_id') ?: ($idsVisibles[0] ?? 0);
            if (!in_array($negocioId, $idsVisibles, true)) {
                $negocioId = $idsVisibles[0] ?? 0;
            }
        }

        $tab = Request::get('tab') ?: 'actual';
        $tabsPermitidas = $embebido ? self::TABS_EMBEBIDO : self::TABS;
        if (!in_array($tab, $tabsPermitidas, true)) {
            $tab = 'actual';
        }

        $contadores = $negocioId ? Reposicion::contadoresPorEstado($negocioId) : array_fill_keys(
            array_diff(Reposicion::ESTADOS, ['borrador']), 0
        );
        // Fase 6A: tareas pendientes de acción (asimétrico, distinto de
        // $contadores arriba) — alimenta los badges de las pestañas
        // Recibidas/Realizadas. En el iframe embebido no se usa (el POS ya
        // trae el suyo): solo gasta la consulta cuando corresponde.
        $contadorAccion = (!$embebido && $negocioId) ? Reposicion::contadorAccion([$negocioId]) : null;

        $borrador = null;
        $borradorItems = [];
        $negocioEntrega = null;
        $resumenBorrador = ['n_productos' => 0, 'por_unidad' => []];
        if ($tab === 'actual' && $negocioId) {
            $negocioEntrega = Reposicion::negocioContraparte($negocioId);
            $borrador = Reposicion::borradorDe($negocioId);
            if ($borrador) {
                $borradorItems = Reposicion::itemsDe((int)$borrador['id']);
                $resumenBorrador = Reposicion::resumenBorrador((int)$borrador['id']);
            }
        }
        $csrfToken = \App\Core\Session::tokenCsrf();

        // Filtros comunes a Recibidas/Realizadas/Todas (no aplican a "Pedido actual").
        $buscar = Request::get('buscar');
        $estado = Request::get('estado');
        $desde = Request::get('desde');
        $hasta = Request::get('hasta');
        $negocioFiltro = Request::entero('negocio_filtro'); // solo usado en "todas"
        $pagina = max(1, Request::entero('p', 1));

        $lista = [];
        $total = 0;
        $paginas = 1;
        if (in_array($tab, ['recibidas', 'realizadas', 'todas'], true)) {
            $filtros = [
                'perspectiva' => $tab,
                'negocio_id' => $negocioId,
                'negocio_filtro' => $negocioFiltro,
                'estado' => $estado,
                'desde' => $desde,
                'hasta' => $hasta,
                'buscar' => $buscar,
                'pagina' => $pagina,
                'por_pagina' => self::POR_PAGINA,
            ];
            $total = Reposicion::contarListado($filtros);
            $paginas = max(1, (int)ceil($total / self::POR_PAGINA));
            if ($pagina > $paginas) {
                $pagina = $paginas;
                $filtros['pagina'] = $pagina;
            }
            $lista = Reposicion::listado($filtros);
        }

        View::render('reposicion/index', compact(
            'usuario', 'negocios', 'negocioId', 'tab', 'contadores', 'contadorAccion',
            'borrador', 'borradorItems', 'negocioEntrega', 'resumenBorrador', 'csrfToken',
            'buscar', 'estado', 'desde', 'hasta', 'negocioFiltro',
            'lista', 'total', 'paginas', 'pagina', 'embebido', 'temaPos'
        ));
    }

    public function detalle(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('reposicion');
        require_once dirname(__DIR__, 2) . '/lib/auth.php';
        require_once dirname(__DIR__, 2) . '/lib/ui.php';

        $embebido = Request::get('embebido') === '1';
        $temaPos = $embebido
            ? (string)(Database::valor('SELECT tema_pos FROM usuarios WHERE id = ?', [$usuario['id']]) ?: 'clasico')
            : null;
        $volverBase = 'reposicion.php' . ($embebido ? '?embebido=1' : '');

        $id = Request::entero('id');
        $solicitud = $id ? Reposicion::porId($id) : null;
        if (!$solicitud) {
            \redirigir($volverBase);
        }

        $idsVisibles = array_map(fn($n) => (int)$n['id'], \negocios_visibles($usuario));

        // Un borrador es un pedido todavía no compartido: solo lo puede ver
        // quien tiene acceso al negocio que lo está armando (mismo criterio
        // de negocios_visibles() que ya filtra "Pedido actual" en index()).
        // Una solicitud ya enviada SÍ es de consulta universal (acordado en
        // la Fase 1: "Todas las solicitudes" no se acota por negocio).
        if ($solicitud['estado'] === 'borrador') {
            if (!in_array((int)$solicitud['negocio_solicitante_id'], $idsVisibles, true)) {
                \redirigir($volverBase);
            }
        }

        // Fase 4: qué puede HACER (no solo ver) este usuario sobre esta
        // solicitud — el negocio que entrega prepara/envía, el que solicita
        // cancela/recibe (ver Reposicion::cancelar/iniciarPreparacion/etc.
        // y el comentario de permisos en ReposicionApiController).
        $puedeEntrega = in_array((int)$solicitud['negocio_entrega_id'], $idsVisibles, true);
        $puedeSolicitante = in_array((int)$solicitud['negocio_solicitante_id'], $idsVisibles, true);
        $esAdmin = ($usuario['rol'] ?? '') === 'admin';

        $items = Reposicion::itemsDe($id);
        $eventos = Reposicion::eventosDe($id);
        $csrfToken = \App\Core\Session::tokenCsrf();
        // Negocio "de vuelta" para el botón Volver (preserva el negocio actual
        // que traía el listado, si vino en la URL).
        $negocioVolver = Request::entero('negocio_id') ?: (int)$solicitud['negocio_solicitante_id'];
        $tabVolver = Request::get('tab') ?: 'todas';
        if ($embebido && !in_array($tabVolver, self::TABS_EMBEBIDO, true)) {
            $tabVolver = 'recibidas';
        }

        View::render('reposicion/detalle', compact(
            'usuario', 'solicitud', 'items', 'eventos', 'negocioVolver', 'tabVolver',
            'puedeEntrega', 'puedeSolicitante', 'esAdmin', 'csrfToken', 'embebido', 'temaPos'
        ));
    }
}
