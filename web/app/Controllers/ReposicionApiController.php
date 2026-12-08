<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Session;
use App\Models\Producto;
use App\Models\Reposicion;

/**
 * Endpoints JSON del "Pedido actual" (Fase 3): buscar productos, agregar,
 * modificar cantidad, eliminar, guardar la observación general y enviar la
 * solicitud. Mismo criterio que PosApiController/PreciosFvController: NO
 * extiende BaseController (cualquier falla de sesión/permiso/CSRF responde
 * JSON con su código HTTP, nunca una redirección) y valida el CSRF a mano
 * recién en las acciones que escriben (las de solo lectura, "buscar", no lo
 * necesitan).
 *
 * El acceso por negocio se valida acá, no en el Modelo: toda acción que
 * toca un borrador exige que el negocio_solicitante_id de esa solicitud esté
 * en negocios_visibles($usuario) — mismo criterio ya aplicado en
 * ReposicionController::detalle() para los borradores (ver CLAUDE.md/web).
 */
final class ReposicionApiController
{
    public function index(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/db.php';    // responder_json()
        require_once dirname(__DIR__, 2) . '/lib/auth.php';  // usuario_actual(), negocios_visibles()
        require_once dirname(__DIR__, 2) . '/lib/permisos.php';

        $usuario = \usuario_actual();
        if (!$usuario || !\puede($usuario, 'reposicion')) {
            \responder_json(['error' => 'Sin permiso.'], 403);
        }

        $accion = Request::get('accion');
        $esPost = Request::metodo() === 'POST';

        try {
            // ---------- Buscar productos (solo lectura) ----------
            // Junta dos fuentes en un solo resultado, sin duplicar ningún
            // catálogo: el catálogo general (con código) y "Consultar
            // precios" (frutas/verduras, cecinas/quesos, sin código — ver
            // App\Models\PrecioFV). Se distinguen por 'tipo'.
            if ($accion === 'buscar') {
                $q = Request::get('q');
                if (mb_strlen($q) < 2) {
                    \responder_json(['ok' => true, 'resultados' => []]);
                }
                $catalogo = array_map(fn($p) => [
                    'tipo'          => 'catalogo',
                    'producto_id'   => (int)$p['id'],
                    'codigo'        => $p['codigo'],
                    'nombre'        => $p['nombre'],
                    'unidad_medida' => 'unidad',
                ], Producto::buscarParaAsignar($q, 10));
                $sinCodigo = array_map(fn($p) => [
                    'tipo'               => 'sin_codigo',
                    'producto_id'        => null,
                    'codigo'             => null,
                    'nombre'             => $p['nombre'],
                    'unidad_medida'      => $p['unidad_medida'],
                    'categoria_etiqueta' => $p['categoria_etiqueta'],
                ], Reposicion::buscarNoCatalogo($q, 8));
                \responder_json(['ok' => true, 'resultados' => array_merge($catalogo, $sinCodigo)]);
            }

            if (!$esPost) {
                \responder_json(['error' => 'Método no permitido.'], 405);
            }
            $datos = $this->cuerpoJson();

            // CSRF: solo acá, de este punto en adelante todo ESCRIBE.
            if (!Session::csrfValido($datos['_token'] ?? null)) {
                \responder_json(['error' => 'La sesión del navegador se venció. Recarga la página.'], 403);
            }

            $idsVisibles = array_map(fn($n) => (int)$n['id'], \negocios_visibles($usuario));

            // ---------- Agregar un producto al borrador ----------
            if ($accion === 'agregar') {
                $negocioId = (int)($datos['negocio_id'] ?? 0);
                if (!in_array($negocioId, $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $productoId = (int)($datos['producto_id'] ?? 0);
                $producto = Producto::porId($productoId);
                if (!$producto) {
                    \responder_json(['error' => 'Ese producto ya no existe en el catálogo.'], 404);
                }
                $cantidad = (float)str_replace(',', '.', (string)($datos['cantidad'] ?? '1'));
                if ($cantidad <= 0) {
                    \responder_json(['error' => 'Indica una cantidad mayor que cero.'], 400);
                }
                // Los productos de catálogo siempre son por unidad (ver
                // Reposicion::mapearUnidadPrecioFv/UNIDADES): no se piden
                // fracciones de un paquete/lata/bolsa.
                if ($cantidad != floor($cantidad)) {
                    \responder_json(['error' => 'La cantidad debe ser un número entero.'], 400);
                }
                $contraparte = Reposicion::negocioContraparte($negocioId);
                if (!$contraparte) {
                    \responder_json(['error' => 'No hay otro negocio activo para recibir este pedido.'], 409);
                }
                $resultado = Reposicion::agregarItem($usuario, $negocioId, (int)$contraparte['id'], $producto, $cantidad);
                \responder_json(['ok' => true] + $this->formatearResultado($resultado));
            }

            // ---------- Agregar un producto SIN código (Consultar precios o "Agregar sin código") ----------
            if ($accion === 'agregar_sin_codigo') {
                $negocioId = (int)($datos['negocio_id'] ?? 0);
                if (!in_array($negocioId, $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $nombre = trim((string)($datos['nombre'] ?? ''));
                if ($nombre === '') {
                    \responder_json(['error' => 'Escribe el nombre del producto.'], 400);
                }
                if (mb_strlen($nombre) > 200) {
                    $nombre = mb_substr($nombre, 0, 200);
                }
                $unidadMedida = (string)($datos['unidad_medida'] ?? '');
                if (!in_array($unidadMedida, Reposicion::UNIDADES, true)) {
                    \responder_json(['error' => 'Unidad de medida inválida.'], 400);
                }
                $cantidad = (float)str_replace(',', '.', (string)($datos['cantidad'] ?? '0'));
                if ($cantidad <= 0) {
                    \responder_json(['error' => 'Indica una cantidad mayor que cero.'], 400);
                }
                if ($unidadMedida !== 'kilo' && $cantidad != floor($cantidad)) {
                    \responder_json(['error' => 'Para unidades, cajas o paquetes la cantidad debe ser un número entero.'], 400);
                }
                $contraparte = Reposicion::negocioContraparte($negocioId);
                if (!$contraparte) {
                    \responder_json(['error' => 'No hay otro negocio activo para recibir este pedido.'], 409);
                }
                $resultado = Reposicion::agregarItemSinCodigo(
                    $usuario, $negocioId, (int)$contraparte['id'], $nombre, $cantidad, $unidadMedida
                );
                \responder_json(['ok' => true] + $this->formatearResultado($resultado));
            }

            // ---------- Modificar la cantidad de una línea ----------
            if ($accion === 'cantidad') {
                $item = Reposicion::itemPorId((int)($datos['item_id'] ?? 0));
                if (!$item) {
                    \responder_json(['error' => 'Ese producto ya no está en el pedido.'], 404);
                }
                if ($item['estado'] !== 'borrador') {
                    \responder_json(['error' => 'Esta solicitud ya fue enviada: no se puede modificar.'], 409);
                }
                if (!in_array((int)$item['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $cantidad = (float)str_replace(',', '.', (string)($datos['cantidad'] ?? '0'));
                if ($cantidad <= 0) {
                    \responder_json(['error' => 'La cantidad debe ser mayor que cero. Para quitarlo, usa eliminar.'], 400);
                }
                if (($item['unidad_medida'] ?? 'unidad') !== 'kilo' && $cantidad != floor($cantidad)) {
                    \responder_json(['error' => 'Para unidades, cajas o paquetes la cantidad debe ser un número entero.'], 400);
                }
                $cantidadBase = (string)($datos['cantidad_base'] ?? '');
                $resultado = Reposicion::actualizarCantidad($usuario, $item, $cantidad, $cantidadBase);
                if (!$resultado['ok']) {
                    \responder_json([
                        'error' => 'Otro usuario modificó este producto justo ahora. Se actualizó al valor más reciente.',
                        'conflicto' => true,
                    ] + $this->formatearResultado($resultado), 409);
                }
                \responder_json(['ok' => true] + $this->formatearResultado($resultado));
            }

            // ---------- Eliminar una línea ----------
            if ($accion === 'eliminar') {
                $item = Reposicion::itemPorId((int)($datos['item_id'] ?? 0));
                if (!$item) {
                    \responder_json(['ok' => true, 'ya_no_existe' => true]); // ya lo habían quitado: no es un error
                }
                if ($item['estado'] !== 'borrador') {
                    \responder_json(['error' => 'Esta solicitud ya fue enviada: no se puede modificar.'], 409);
                }
                if (!in_array((int)$item['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::eliminarItem($usuario, $item);
                \responder_json(['ok' => true] + $resultado);
            }

            // ---------- Observación general del borrador ----------
            if ($accion === 'observacion') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud || $solicitud['estado'] !== 'borrador') {
                    \responder_json(['error' => 'Esta solicitud ya no se puede modificar.'], 409);
                }
                if (!in_array((int)$solicitud['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                Reposicion::guardarObservacion($solicitudId, (string)($datos['texto'] ?? ''));
                \responder_json(['ok' => true]);
            }

            // ---------- Enviar la solicitud ----------
            if ($accion === 'enviar') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud) {
                    \responder_json(['error' => 'Esta solicitud ya no existe. Recarga la página.'], 404);
                }
                if (!in_array((int)$solicitud['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::enviar($usuario, $solicitudId);
                \responder_json(['ok' => true] + $resultado);
            }

            // ============ Fase 4: preparación, envío y recepción ============

            // ---------- Iniciar preparación (lo hace el negocio que ENTREGA) ----------
            if ($accion === 'iniciar_preparacion') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud) {
                    \responder_json(['error' => 'Esta solicitud ya no existe. Recarga la página.'], 404);
                }
                if (!in_array((int)$solicitud['negocio_entrega_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::iniciarPreparacion($usuario, $solicitudId);
                \responder_json(['ok' => true] + $resultado);
            }

            // ---------- Cantidad a enviar (checklist de preparación) ----------
            if ($accion === 'cantidad_enviada') {
                $item = Reposicion::itemPorId((int)($datos['item_id'] ?? 0));
                if (!$item) {
                    \responder_json(['error' => 'Ese producto ya no está en el pedido.'], 404);
                }
                if ($item['estado'] !== 'en_preparacion') {
                    \responder_json(['error' => 'Esta solicitud ya no está en preparación.'], 409);
                }
                if (!in_array((int)$item['negocio_entrega_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $cantidad = (float)str_replace(',', '.', (string)($datos['cantidad'] ?? '-1'));
                if ($cantidad < 0) {
                    \responder_json(['error' => 'La cantidad no puede ser negativa.'], 400);
                }
                if ($cantidad > (float)$item['cantidad_solicitada'] + 0.0005) {
                    \responder_json(['error' => 'No puedes enviar más de lo solicitado (' . $item['cantidad_solicitada'] . ').'], 400);
                }
                if (($item['unidad_medida'] ?? 'unidad') !== 'kilo' && $cantidad != floor($cantidad)) {
                    \responder_json(['error' => 'Para unidades, cajas o paquetes la cantidad debe ser un número entero.'], 400);
                }
                $cantidadBase = (string)($datos['cantidad_base'] ?? '');
                $resultado = Reposicion::actualizarCantidadEnviada($usuario, $item, $cantidad, $cantidadBase);
                if (!$resultado['ok']) {
                    \responder_json([
                        'error' => 'Otro usuario modificó este producto justo ahora. Se actualizó al valor más reciente.',
                        'conflicto' => true,
                    ] + $this->formatearItemPreparacion($resultado), 409);
                }
                \responder_json(['ok' => true] + $this->formatearItemPreparacion($resultado));
            }

            // ---------- Casillero "revisado" ----------
            if ($accion === 'revisado') {
                $item = Reposicion::itemPorId((int)($datos['item_id'] ?? 0));
                if (!$item) {
                    \responder_json(['error' => 'Ese producto ya no está en el pedido.'], 404);
                }
                if ($item['estado'] !== 'en_preparacion') {
                    \responder_json(['error' => 'Esta solicitud ya no está en preparación.'], 409);
                }
                if (!in_array((int)$item['negocio_entrega_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::marcarRevisado($usuario, $item, !empty($datos['revisado']));
                \responder_json(['ok' => true] + $this->formatearItemPreparacion($resultado));
            }

            // ---------- Confirmar envío ----------
            if ($accion === 'confirmar_envio') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud) {
                    \responder_json(['error' => 'Esta solicitud ya no existe. Recarga la página.'], 404);
                }
                if (!in_array((int)$solicitud['negocio_entrega_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::confirmarEnvio($usuario, $solicitudId);
                \responder_json(['ok' => true] + $resultado);
            }

            // ---------- Cantidad recibida (recepción) ----------
            if ($accion === 'cantidad_recibida') {
                $item = Reposicion::itemPorId((int)($datos['item_id'] ?? 0));
                if (!$item) {
                    \responder_json(['error' => 'Ese producto ya no está en el pedido.'], 404);
                }
                if ($item['estado'] !== 'enviado') {
                    \responder_json(['error' => 'Esta solicitud ya no está esperando recepción.'], 409);
                }
                if (!in_array((int)$item['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $cantidad = (float)str_replace(',', '.', (string)($datos['cantidad'] ?? '-1'));
                if ($cantidad < 0) {
                    \responder_json(['error' => 'La cantidad no puede ser negativa.'], 400);
                }
                if (($item['unidad_medida'] ?? 'unidad') !== 'kilo' && $cantidad != floor($cantidad)) {
                    \responder_json(['error' => 'Para unidades, cajas o paquetes la cantidad debe ser un número entero.'], 400);
                }
                if ($cantidad > (float)$item['cantidad_enviada'] + 0.0005) {
                    \responder_json(['error' => 'No puedes recibir más de lo enviado (' . $item['cantidad_enviada'] . ').'], 400);
                }
                $cantidadBase = (string)($datos['cantidad_base'] ?? '');
                $resultado = Reposicion::actualizarCantidadRecibida($usuario, $item, $cantidad, $cantidadBase);
                if (!$resultado['ok']) {
                    \responder_json([
                        'error' => 'Otro usuario modificó este producto justo ahora. Se actualizó al valor más reciente.',
                        'conflicto' => true,
                    ] + $this->formatearItemRecepcion($resultado), 409);
                }
                \responder_json(['ok' => true] + $this->formatearItemRecepcion($resultado));
            }

            // ---------- Observación de recepción ----------
            if ($accion === 'observacion_recepcion') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud || $solicitud['estado'] !== 'enviado') {
                    \responder_json(['error' => 'Esta solicitud ya no se puede modificar.'], 409);
                }
                if (!in_array((int)$solicitud['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                Reposicion::guardarObservacionRecepcion($solicitudId, (string)($datos['texto'] ?? ''));
                \responder_json(['ok' => true]);
            }

            // ---------- Confirmar recepción ----------
            if ($accion === 'confirmar_recepcion') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud) {
                    \responder_json(['error' => 'Esta solicitud ya no existe. Recarga la página.'], 404);
                }
                if (!in_array((int)$solicitud['negocio_solicitante_id'], $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::confirmarRecepcion($usuario, $solicitudId);
                \responder_json(['ok' => true] + $resultado);
            }

            // ---------- Cancelar (pendiente, o en_preparacion sin disponibilidad) ----------
            if ($accion === 'cancelar') {
                $solicitudId = (int)($datos['solicitud_id'] ?? 0);
                $solicitud = Reposicion::porId($solicitudId);
                if (!$solicitud) {
                    \responder_json(['error' => 'Esta solicitud ya no existe. Recarga la página.'], 404);
                }
                $negocioDeAcceso = $solicitud['estado'] === 'en_preparacion'
                    ? (int)$solicitud['negocio_entrega_id'] : (int)$solicitud['negocio_solicitante_id'];
                if (!in_array($negocioDeAcceso, $idsVisibles, true)) {
                    \responder_json(['error' => 'No tienes acceso a ese negocio.'], 403);
                }
                $resultado = Reposicion::cancelar($usuario, $solicitudId, (string)($datos['motivo'] ?? ''), $negocioDeAcceso);
                \responder_json(['ok' => true] + $resultado);
            }

            // ---------- Corrección excepcional (solo admin) ----------
            if ($accion === 'corregir') {
                if (($usuario['rol'] ?? '') !== 'admin') {
                    \responder_json(['error' => 'Solo un administrador puede hacer correcciones excepcionales.'], 403);
                }
                $item = Reposicion::itemPorId((int)($datos['item_id'] ?? 0));
                if (!$item) {
                    \responder_json(['error' => 'Ese producto ya no está en el pedido.'], 404);
                }
                $campo = (string)($datos['campo'] ?? '');
                $cantidad = (float)str_replace(',', '.', (string)($datos['cantidad'] ?? '-1'));
                $motivo = (string)($datos['motivo'] ?? '');
                $resultado = Reposicion::corregirCantidad($usuario, $item, $campo, $cantidad, $motivo);
                \responder_json(['ok' => true] + $resultado);
            }

            \responder_json(['error' => 'Acción desconocida.'], 400);
        } catch (\RuntimeException $e) {
            \responder_json(['error' => $e->getMessage()], 409);
        } catch (\Throwable $e) {
            error_log('reposicion_api: ' . $e->getMessage());
            \responder_json(['error' => 'Ocurrió un error al procesar la operación.'], 500);
        }
    }

    /** Dale forma de JSON (tipos planos) al resultado de agregarItem()/actualizarCantidad(). */
    private function formatearResultado(array $r): array
    {
        $item = $r['item'] ?? null;
        return [
            'solicitud_id' => (int)($r['solicitud_id'] ?? ($item['solicitud_id'] ?? 0)),
            'item' => $item ? [
                'id'                  => (int)$item['id'],
                'producto_id'         => $item['producto_id'] !== null ? (int)$item['producto_id'] : null,
                'codigo'              => $item['codigo'],
                'nombre'              => $item['nombre'],
                'cantidad_solicitada' => (string)$item['cantidad_solicitada'],
                'unidad_medida'       => $item['unidad_medida'] ?? 'unidad',
                'usuario_nombre'      => $item['usuario_nombre'] ?? '—',
            ] : null,
            'resumen' => $r['resumen'] ?? ['n_productos' => 0, 'por_unidad' => []],
        ];
    }

    /** Dale forma de JSON al resultado de actualizarCantidadEnviada()/marcarRevisado(). */
    private function formatearItemPreparacion(array $r): array
    {
        $item = $r['item'] ?? null;
        return [
            'item' => $item ? [
                'id'                => (int)$item['id'],
                'cantidad_enviada'  => $item['cantidad_enviada'] !== null ? (string)$item['cantidad_enviada'] : null,
                'preparado'         => (bool)$item['preparado'],
            ] : null,
            'resumen' => $r['resumen'] ?? ['n_total' => 0, 'n_revisados' => 0, 'n_completos' => 0, 'n_parciales' => 0, 'n_sin_disponibilidad' => 0],
        ];
    }

    /** Dale forma de JSON al resultado de actualizarCantidadRecibida(). */
    private function formatearItemRecepcion(array $r): array
    {
        $item = $r['item'] ?? null;
        return [
            'item' => $item ? [
                'id'                 => (int)$item['id'],
                'cantidad_recibida'  => $item['cantidad_recibida'] !== null ? (string)$item['cantidad_recibida'] : null,
            ] : null,
            'resumen' => $r['resumen'] ?? ['n_total' => 0, 'n_diferencias' => 0],
        ];
    }

    /** Lee el cuerpo JSON de la petición (igual que PosApiController). */
    private function cuerpoJson(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }
}
