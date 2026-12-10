<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Reposición de productos entre sucursales. SQL propio (sin equivalente en
 * ningún lib/*.php): tablas nuevas de la Fase 1
 * (reposicion_solicitudes/reposicion_items/reposicion_eventos, ver
 * lib/esquema.sql). Fase 2: solo lectura — listar, contar, ver el detalle.
 * La creación de pedidos, el guardado del borrador y los cambios de estado
 * se agregan en las fases siguientes (no hay ningún método de escritura
 * acá todavía, a propósito).
 */
final class Reposicion
{
    public const ESTADOS = ['borrador', 'pendiente', 'en_preparacion', 'enviado', 'recibido', 'cancelada'];

    /** Etiquetas legibles por estado (para la columna Estado y los filtros). */
    public const ETIQUETAS_ESTADO = [
        'borrador'       => 'Borrador',
        'pendiente'      => 'Pendiente',
        'en_preparacion' => 'En preparación',
        'enviado'        => 'Enviado',
        'recibido'       => 'Recibido',
        'cancelada'      => 'Cancelada',
    ];

    /** Únicas unidades de medida válidas para una línea sin código (Fase 3b). */
    public const UNIDADES = ['unidad', 'kilo', 'caja', 'paquete'];

    /** Etiqueta corta para la tabla/los totales/la auditoría. */
    public const ETIQUETAS_UNIDAD = [
        'unidad'  => 'unidad(es)',
        'kilo'    => 'kg',
        'caja'    => 'caja(s)',
        'paquete' => 'paquete(s)',
    ];

    private const SELECT_CABECERA = "
        SELECT s.*,
               ns.nombre AS negocio_solicitante_nombre,
               ne.nombre AS negocio_entrega_nombre,
               u.nombre  AS usuario_solicitante_nombre,
               (SELECT COUNT(*) FROM reposicion_items i WHERE i.solicitud_id = s.id) AS n_productos
          FROM reposicion_solicitudes s
          JOIN negocios ns ON ns.id = s.negocio_solicitante_id
          JOIN negocios ne ON ne.id = s.negocio_entrega_id
          LEFT JOIN usuarios u ON u.id = s.usuario_solicitante_id";

    /** La solicitud (con sus nombres de negocio/usuario ya resueltos), o null. */
    public static function porId(int $id): ?array
    {
        return Database::uno(self::SELECT_CABECERA . " WHERE s.id = ?", [$id]);
    }

    /**
     * El borrador vigente de un negocio como SOLICITANTE (a lo sumo uno,
     * garantizado por el índice uq_reposicion_borrador de la Fase 1), o null
     * si no tiene ninguno abierto todavía.
     */
    public static function borradorDe(int $negocioId): ?array
    {
        return Database::uno(
            self::SELECT_CABECERA . " WHERE s.negocio_solicitante_id = ? AND s.estado = 'borrador'
             ORDER BY s.id DESC LIMIT 1",
            [$negocioId]
        );
    }

    /** Líneas de una solicitud, en el orden en que se agregaron. */
    public static function itemsDe(int $solicitudId): array
    {
        return Database::todos(
            "SELECT i.*, u.nombre AS usuario_nombre
               FROM reposicion_items i LEFT JOIN usuarios u ON u.id = i.creado_por
              WHERE i.solicitud_id = ? ORDER BY i.id",
            [$solicitudId]
        );
    }

    /** Historial de movimientos de una solicitud (más reciente primero). */
    public static function eventosDe(int $solicitudId): array
    {
        return Database::todos(
            "SELECT ev.*, n.nombre AS negocio_nombre
               FROM reposicion_eventos ev
               LEFT JOIN negocios n ON n.id = ev.negocio_id
              WHERE ev.solicitud_id = ? ORDER BY ev.id DESC",
            [$solicitudId]
        );
    }

    /**
     * Contadores por estado de las solicitudes YA ENVIADAS (nunca cuenta
     * 'borrador': es un pedido compartido todavía no visible para el otro
     * negocio) en las que el negocio dado participa, como solicitante o
     * como el que entrega. Alimenta las tarjetas de resumen de la cabecera.
     */
    public static function contadoresPorEstado(int $negocioId): array
    {
        $filas = Database::todos(
            "SELECT estado, COUNT(*) AS total FROM reposicion_solicitudes
              WHERE estado <> 'borrador' AND (negocio_solicitante_id = ? OR negocio_entrega_id = ?)
              GROUP BY estado",
            [$negocioId, $negocioId]
        );
        $out = array_fill_keys(self::ESTADOS, 0);
        unset($out['borrador']);
        foreach ($filas as $f) {
            $out[$f['estado']] = (int)$f['total'];
        }
        return $out;
    }

    /**
     * Listado filtrado para las pestañas "Recibidas"/"Realizadas"/"Todas".
     * $filtros acepta: perspectiva ('recibidas'|'realizadas'|'todas'),
     * negocio_id (negocio actual; ignorado si perspectiva='todas'),
     * negocio_filtro (para 'todas': 0 = cualquiera), estado, desde, hasta,
     * buscar (folio exacto o texto que matchea un producto de la solicitud),
     * pagina, por_pagina. Nunca incluye 'borrador' (un borrador no es
     * historial: vive solo en la pestaña "Pedido actual").
     */
    public static function listado(array $filtros): array
    {
        [$where, $params] = self::condicion($filtros);
        $off = max(0, ((int)($filtros['pagina'] ?? 1) - 1)) * (int)($filtros['por_pagina'] ?? 20);
        $lim = (int)($filtros['por_pagina'] ?? 20);
        return Database::todos(
            self::SELECT_CABECERA . " WHERE $where ORDER BY s.id DESC LIMIT $lim OFFSET $off",
            $params
        );
    }

    public static function contarListado(array $filtros): int
    {
        [$where, $params] = self::condicion($filtros);
        return (int)Database::valor(
            "SELECT COUNT(*) FROM reposicion_solicitudes s WHERE $where", $params
        );
    }

    // ================= Fase 3: creación de pedidos (borrador) =================

    /**
     * El otro negocio activo, mientras solo existan dos (ver CLAUDE.md/web,
     * "Diseño futuro: Pedidos" — con un tercer negocio este método dejaría de
     * alcanzar y habría que agregar un selector de destino explícito).
     */
    public static function negocioContraparte(int $negocioId): ?array
    {
        return Database::uno(
            "SELECT id, nombre FROM negocios WHERE activo = 1 AND id <> ? ORDER BY id LIMIT 1",
            [$negocioId]
        );
    }

    /**
     * Devuelve el id del borrador compartido de este par de negocios,
     * creándolo si todavía no existe. La única trampa real contra la
     * carrera de "dos usuarios agregan el primer producto a la vez" es el
     * índice uq_reposicion_borrador (Fase 1): si el INSERT choca contra él,
     * es porque otro usuario lo acaba de crear en el mismo instante — se
     * reutiliza ese mismo borrador en vez de tratarlo como un error (a
     * diferencia de abrir_caja() en lib/pos.php, donde el mismo tipo de
     * choque SÍ es un conflicto real: acá ambos usuarios quieren exactamente
     * lo mismo, "que exista el borrador", así que no hay nada que avisar).
     */
    public static function obtenerOCrearBorrador(int $negocioSolicitanteId, int $negocioEntregaId): int
    {
        $actual = Database::valor(
            "SELECT id FROM reposicion_solicitudes
              WHERE negocio_solicitante_id = ? AND negocio_entrega_id = ? AND estado = 'borrador'",
            [$negocioSolicitanteId, $negocioEntregaId]
        );
        if ($actual) return (int)$actual;

        $pdo = Database::pdo();
        try {
            $st = $pdo->prepare(
                "INSERT INTO reposicion_solicitudes (negocio_solicitante_id, negocio_entrega_id, estado)
                 VALUES (?, ?, 'borrador')"
            );
            $st->execute([$negocioSolicitanteId, $negocioEntregaId]);
            return (int)$pdo->lastInsertId();
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000' && str_contains($e->getMessage(), 'uq_reposicion_borrador')) {
                return (int)Database::valor(
                    "SELECT id FROM reposicion_solicitudes
                      WHERE negocio_solicitante_id = ? AND negocio_entrega_id = ? AND estado = 'borrador'",
                    [$negocioSolicitanteId, $negocioEntregaId]
                );
            }
            throw $e;
        }
    }

    /** Un ítem con los datos de su solicitud ya unidos (para validar acceso/estado antes de tocarlo). */
    public static function itemPorId(int $itemId): ?array
    {
        return Database::uno(
            "SELECT i.*, s.estado, s.negocio_solicitante_id, s.negocio_entrega_id
               FROM reposicion_items i
               JOIN reposicion_solicitudes s ON s.id = i.solicitud_id
              WHERE i.id = ?",
            [$itemId]
        );
    }

    /**
     * Cuántos productos distintos tiene un borrador y, por separado, cuánto
     * se pidió de cada unidad de medida (no tiene sentido sumar 5 kg con 3
     * cajas en un solo total). `por_unidad` solo trae las unidades que
     * realmente tienen algo cargado (sin ceros de relleno).
     */
    public static function resumenBorrador(int $solicitudId): array
    {
        $filas = Database::todos(
            "SELECT unidad_medida, COUNT(*) AS n_productos, SUM(cantidad_solicitada) AS total
               FROM reposicion_items WHERE solicitud_id = ? GROUP BY unidad_medida",
            [$solicitudId]
        );
        $nProductos = 0;
        $porUnidad = [];
        foreach ($filas as $f) {
            $nProductos += (int)$f['n_productos'];
            $porUnidad[$f['unidad_medida']] = (float)$f['total'];
        }
        return ['n_productos' => $nProductos, 'por_unidad' => $porUnidad];
    }

    /**
     * Fase 6B: sube reposicion_solicitudes.version en 1 y devuelve el valor
     * nuevo. Se llama al final de CUALQUIER mutación sobre la solicitud o
     * sus items (productos, cantidades, observación, estado) para que el
     * sondeo automático (ver estadoYVersion()/snapshotDetalle() más abajo)
     * sepa que hay algo nuevo que traer sin comparar el contenido entero
     * cada vez. Un entero que solo sube evita el problema de comparar
     * relojes de distintos equipos (dos cambios en el mismo segundo sí se
     * distinguen con un contador, no con una marca de tiempo).
     */
    private static function tocarVersion(int $solicitudId): int
    {
        Database::consultar("UPDATE reposicion_solicitudes SET version = version + 1 WHERE id = ?", [$solicitudId]);
        return (int)Database::valor("SELECT version FROM reposicion_solicitudes WHERE id = ?", [$solicitudId]);
    }

    private static function num(float|string $v): string
    {
        return rtrim(rtrim(number_format((float)$v, 3, ',', '.'), '0'), ',');
    }

    /** Mismo criterio que Compra::normalizarNombreProveedor() (sin acentos/mayúsculas/espacios). */
    private static function normalizarNombreItem(string $s): string
    {
        $s = trim(mb_strtolower($s, 'UTF-8'));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]+/', '', $s);
    }

    /**
     * El texto de precios_fv.unidad es libre (kilo, ½ kilo, bandeja, malla,
     * atado, docena, unidad, caja, paquete — ver combo en pos/index.php),
     * pero Reposición solo maneja 4 valores cerrados (acordado con el
     * dueño). Lo que no sea claramente kilo/caja/paquete se cuenta como
     * pieza entera ("unidad"): es lo más parecido en cada caso (una
     * docena, una malla, un atado o una bandeja se piden como una cosa
     * entera, no se fraccionan).
     */
    private static function mapearUnidadPrecioFv(string $u): string
    {
        $u = trim(mb_strtolower($u, 'UTF-8'));
        if (str_contains($u, 'kilo')) return 'kilo';
        if ($u === 'caja') return 'caja';
        if ($u === 'paquete') return 'paquete';
        return 'unidad';
    }

    /**
     * Busca entre los productos sin código de barras ya registrados en
     * "Consultar precios" (frutas/verduras, cecinas/quesos, sin código —
     * App\Models\PrecioFV, compartido entre los dos negocios). No duplica
     * ningún catálogo: solo lee de ahí. El buscador del "Pedido actual"
     * junta este resultado con Producto::buscarParaAsignar() (ver
     * ReposicionApiController::index, accion=buscar).
     */
    public static function buscarNoCatalogo(string $q, int $limite = 10): array
    {
        $filas = array_slice(PrecioFV::activos($q), 0, $limite);
        return array_map(fn($p) => [
            'nombre'            => $p['nombre'],
            'unidad_medida'     => self::mapearUnidadPrecioFv($p['unidad']),
            'categoria_etiqueta'=> PrecioFV::CATEGORIAS[$p['categoria']] ?? '',
        ], $filas);
    }

    /**
     * Agrega un producto al borrador (lo crea si hace falta) o, si ya estaba
     * en la lista, le suma la cantidad en vez de duplicar la fila — mismo
     * criterio que un escaneo repetido en el POS. El UNIQUE KEY
     * uq_reposicion_item_producto (Fase 1) es la traba real contra la
     * carrera de "dos usuarios agregan el mismo producto a la vez": el
     * ON DUPLICATE KEY UPDATE sobre esa llave hace el incremento atómico a
     * nivel de base de datos, nunca "leer cantidad, sumar en PHP, guardar"
     * (eso sí perdería un incremento concurrente).
     */
    public static function agregarItem(array $usuario, int $negocioSolicitanteId, int $negocioEntregaId,
                                        array $producto, float $cantidad): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitudId = self::obtenerOCrearBorrador($negocioSolicitanteId, $negocioEntregaId);
            $productoId = (int)$producto['id'];

            $st = $pdo->prepare(
                "INSERT INTO reposicion_items
                   (solicitud_id, producto_id, codigo, nombre, cantidad_solicitada, creado_por, actualizado_por)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   cantidad_solicitada = cantidad_solicitada + VALUES(cantidad_solicitada),
                   actualizado_por = VALUES(actualizado_por)"
            );
            $st->execute([
                $solicitudId, $productoId, $producto['codigo'], $producto['nombre'],
                $cantidad, $usuario['id'] ?? null, $usuario['id'] ?? null,
            ]);

            $item = Database::uno(
                "SELECT i.*, u.nombre AS usuario_nombre
                   FROM reposicion_items i LEFT JOIN usuarios u ON u.id = i.creado_por
                  WHERE i.solicitud_id = ? AND i.producto_id = ?",
                [$solicitudId, $productoId]
            );

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'agregar_item_reposicion', null,
                'Agregó ' . self::num($cantidad) . ' x "' . $producto['nombre'] . '" al pedido #' . $solicitudId,
                null, 'reposicion_solicitud', $solicitudId, $negocioSolicitanteId);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'item' => $item, 'resumen' => self::resumenBorrador($solicitudId), 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Agrega una línea SIN código de barras (producto_id/codigo quedan
     * NULL): un producto de "Consultar precios" (frutas/verduras,
     * cecinas/quesos, sin código) elegido por el buscador, o algo escrito a
     * mano en "Agregar sin código" — es exactamente el mismo camino para
     * los dos casos, la única diferencia es de dónde salió el nombre.
     * Nunca crea nada en `productos` ni en `precios_fv`: la línea vive
     * solo dentro de esta solicitud.
     *
     * Mismo mecanismo atómico que agregarItem(): el UNIQUE KEY
     * uq_reposicion_item_manual (Fase 3b, sobre nombre_normalizado +
     * unidad_medida) es la traba real contra la carrera de "dos usuarios
     * agregan el mismo producto sin código a la vez" — el ON DUPLICATE KEY
     * UPDATE suma la cantidad a nivel de base de datos, nunca se pierde un
     * incremento concurrente.
     */
    public static function agregarItemSinCodigo(array $usuario, int $negocioSolicitanteId, int $negocioEntregaId,
                                                 string $nombre, float $cantidad, string $unidadMedida): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitudId = self::obtenerOCrearBorrador($negocioSolicitanteId, $negocioEntregaId);
            $nombreNormalizado = self::normalizarNombreItem($nombre);

            $st = $pdo->prepare(
                "INSERT INTO reposicion_items
                   (solicitud_id, producto_id, codigo, nombre, cantidad_solicitada, unidad_medida,
                    nombre_normalizado, creado_por, actualizado_por)
                 VALUES (?, NULL, NULL, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   cantidad_solicitada = cantidad_solicitada + VALUES(cantidad_solicitada),
                   actualizado_por = VALUES(actualizado_por)"
            );
            $st->execute([
                $solicitudId, $nombre, $cantidad, $unidadMedida,
                $nombreNormalizado, $usuario['id'] ?? null, $usuario['id'] ?? null,
            ]);

            $item = Database::uno(
                "SELECT i.*, u.nombre AS usuario_nombre
                   FROM reposicion_items i LEFT JOIN usuarios u ON u.id = i.creado_por
                  WHERE i.solicitud_id = ? AND i.nombre_normalizado = ? AND i.unidad_medida = ?",
                [$solicitudId, $nombreNormalizado, $unidadMedida]
            );

            $etiquetaUnidad = self::ETIQUETAS_UNIDAD[$unidadMedida] ?? $unidadMedida;
            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'agregar_item_reposicion', null,
                'Agregó ' . self::num($cantidad) . ' ' . $etiquetaUnidad . ' de "' . $nombre
                    . '" (sin código) al pedido #' . $solicitudId,
                null, 'reposicion_solicitud', $solicitudId, $negocioSolicitanteId);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'item' => $item, 'resumen' => self::resumenBorrador($solicitudId), 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Cambia la cantidad de una línea. Concurrencia optimista: el cliente
     * manda la cantidad que tenía vista (`$cantidadBase`); si ya no coincide
     * con lo que hay en la base de datos es porque otro usuario la cambió
     * mientras tanto — no se sobreescribe a ciegas (`ok=false` + el valor
     * fresco), el que escribió primero gana y el segundo se entera.
     */
    public static function actualizarCantidad(array $usuario, array $item, float $cantidadNueva, string $cantidadBase): array
    {
        $itemId = (int)$item['id'];
        $filas = Database::consultar(
            "UPDATE reposicion_items SET cantidad_solicitada = ?, actualizado_por = ?
              WHERE id = ? AND cantidad_solicitada = ?",
            [$cantidadNueva, $usuario['id'] ?? null, $itemId, $cantidadBase]
        );
        $fresco = Database::uno(
            "SELECT i.*, u.nombre AS usuario_nombre
               FROM reposicion_items i LEFT JOIN usuarios u ON u.id = i.actualizado_por
              WHERE i.id = ?",
            [$itemId]
        );
        $resumen = self::resumenBorrador((int)$item['solicitud_id']);
        if ($filas === 0) {
            return ['ok' => false, 'item' => $fresco, 'resumen' => $resumen];
        }

        $etiquetaUnidad = self::ETIQUETAS_UNIDAD[$item['unidad_medida'] ?? 'unidad'] ?? '';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $solicitudItem = self::porId((int)$item['solicitud_id']);
        \registrar_auditoria(Database::pdo(), $usuario, 'reposicion', 'modificar_cantidad_reposicion', null,
            'Modificó la cantidad de "' . $item['nombre'] . '" en el pedido #' . $item['solicitud_id']
                . ' de ' . self::num($cantidadBase) . ' a ' . self::num($cantidadNueva) . ' ' . $etiquetaUnidad,
            \cambios_json(['cantidad' => $cantidadBase], ['cantidad' => $cantidadNueva], ['cantidad']),
            'reposicion_solicitud', (int)$item['solicitud_id'],
            $solicitudItem ? (int)$solicitudItem['negocio_solicitante_id'] : null);

        $version = self::tocarVersion((int)$item['solicitud_id']);
        return ['ok' => true, 'item' => $fresco, 'resumen' => self::resumenBorrador((int)$item['solicitud_id']), 'version' => $version];
    }

    /** Quita una línea del borrador. */
    public static function eliminarItem(array $usuario, array $item): array
    {
        $itemId = (int)$item['id'];
        $solicitudId = (int)$item['solicitud_id'];
        Database::consultar("DELETE FROM reposicion_items WHERE id = ?", [$itemId]);

        $etiquetaUnidad = self::ETIQUETAS_UNIDAD[$item['unidad_medida'] ?? 'unidad'] ?? '';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $solicitudItem = self::porId($solicitudId);
        \registrar_auditoria(Database::pdo(), $usuario, 'reposicion', 'eliminar_item_reposicion', null,
            'Quitó "' . $item['nombre'] . '" (cantidad ' . self::num($item['cantidad_solicitada']) . ' ' . $etiquetaUnidad . ') del pedido #' . $solicitudId,
            null, 'reposicion_solicitud', $solicitudId,
            $solicitudItem ? (int)$solicitudItem['negocio_solicitante_id'] : null);

        $version = self::tocarVersion($solicitudId);
        return ['solicitud_id' => $solicitudId, 'resumen' => self::resumenBorrador($solicitudId), 'version' => $version];
    }

    /** Guarda (o borra, si viene vacío) la observación general del borrador. Devuelve la versión nueva, o null si no se pudo aplicar. */
    public static function guardarObservacion(int $solicitudId, string $texto): ?int
    {
        $texto = mb_substr(trim($texto), 0, 255);
        $filas = Database::consultar(
            "UPDATE reposicion_solicitudes SET observacion_general = ? WHERE id = ? AND estado = 'borrador'",
            [$texto !== '' ? $texto : null, $solicitudId]
        );
        return $filas > 0 ? self::tocarVersion($solicitudId) : null;
    }

    /**
     * Envía el borrador: pasa a 'pendiente', registra quién y cuándo, y dos
     * los deja protegidos (ya no se puede modificar porque el resto de las
     * acciones de esta clase exige estado='borrador'). El SELECT ... FOR
     * UPDATE es la traba real contra un doble envío (dos clics casi
     * simultáneos, o dos pestañas del mismo usuario): el segundo que entra
     * espera a que el primero termine y, al re-leer, ya no encuentra la
     * fila en 'borrador' — error claro en vez de un segundo evento fantasma.
     */
    public static function enviar(array $usuario, int $solicitudId): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitud = Database::uno(
                "SELECT * FROM reposicion_solicitudes WHERE id = ? AND estado = 'borrador' FOR UPDATE",
                [$solicitudId]
            );
            if (!$solicitud) {
                throw new \RuntimeException(
                    'Esta solicitud ya fue enviada (quizás por otro usuario, justo ahora) o ya no existe. Recarga la página.'
                );
            }
            $items = Database::todos("SELECT * FROM reposicion_items WHERE solicitud_id = ?", [$solicitudId]);
            if (!$items) {
                throw new \RuntimeException('No puedes enviar un pedido vacío. Agrega al menos un producto primero.');
            }
            foreach ($items as $it) {
                if ((float)$it['cantidad_solicitada'] <= 0) {
                    throw new \RuntimeException('Hay un producto con una cantidad inválida: ' . $it['nombre']);
                }
            }

            Database::consultar(
                "UPDATE reposicion_solicitudes SET estado = 'pendiente', usuario_solicitante_id = ?
                  WHERE id = ? AND estado = 'borrador'",
                [$usuario['id'] ?? null, $solicitudId]
            );
            Database::consultar(
                "INSERT INTO reposicion_eventos (solicitud_id, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, negocio_id)
                 VALUES (?, 'borrador', 'pendiente', ?, ?, ?)",
                [$solicitudId, $usuario['id'] ?? null, $usuario['nombre'] ?? null, $solicitud['negocio_solicitante_id']]
            );
            $entrega = Database::uno("SELECT nombre FROM negocios WHERE id = ?", [$solicitud['negocio_entrega_id']]);

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'enviar_solicitud_reposicion', null,
                'Envió la solicitud #' . $solicitudId . ' a ' . ($entrega['nombre'] ?? '')
                    . ' (' . count($items) . ' producto(s) distinto(s))',
                null, 'reposicion_solicitud', $solicitudId, (int)$solicitud['negocio_solicitante_id']);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'negocio_entrega_nombre' => $entrega['nombre'] ?? '', 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    // ================= Fase 4: preparación, envío y recepción =================

    /**
     * Pasa 'pendiente' -> 'en_preparacion' y precarga cantidad_enviada =
     * cantidad_solicitada en cada línea (punto 1 de la Fase 4: "la cantidad
     * a enviar será igual a la solicitada por defecto"). El UPDATE con
     * WHERE estado='pendiente' es la traba contra el doble clic de "Iniciar
     * preparación" desde dos pestañas del negocio que entrega: la segunda
     * ejecución afecta 0 filas y se entera por `$filas === 0`.
     */
    public static function iniciarPreparacion(array $usuario, int $solicitudId): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitud = Database::uno(
                "SELECT * FROM reposicion_solicitudes WHERE id = ? AND estado = 'pendiente' FOR UPDATE",
                [$solicitudId]
            );
            if (!$solicitud) {
                throw new \RuntimeException(
                    'Esta solicitud ya no está pendiente (alguien más ya inició la preparación, o fue cancelada). Recarga la página.'
                );
            }
            Database::consultar(
                "UPDATE reposicion_solicitudes SET estado = 'en_preparacion' WHERE id = ? AND estado = 'pendiente'",
                [$solicitudId]
            );
            Database::consultar(
                "UPDATE reposicion_items SET cantidad_enviada = cantidad_solicitada WHERE solicitud_id = ? AND cantidad_enviada IS NULL",
                [$solicitudId]
            );
            Database::consultar(
                "INSERT INTO reposicion_eventos (solicitud_id, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, negocio_id)
                 VALUES (?, 'pendiente', 'en_preparacion', ?, ?, ?)",
                [$solicitudId, $usuario['id'] ?? null, $usuario['nombre'] ?? null, $solicitud['negocio_entrega_id']]
            );

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'iniciar_preparacion_reposicion', null,
                'Inició la preparación de la solicitud #' . $solicitudId,
                null, 'reposicion_solicitud', $solicitudId, (int)$solicitud['negocio_entrega_id']);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Totales para la barra de progreso y el resumen antes de confirmar el
     * envío: cuántas líneas están revisadas (preparado=1) y, entre esas,
     * cuántas quedaron completas / parciales / sin disponibilidad
     * (comparando cantidad_enviada contra cantidad_solicitada).
     */
    public static function resumenPreparacion(int $solicitudId): array
    {
        $filas = Database::todos(
            "SELECT preparado, cantidad_solicitada, cantidad_enviada FROM reposicion_items WHERE solicitud_id = ?",
            [$solicitudId]
        );
        $out = ['n_total' => count($filas), 'n_revisados' => 0, 'n_completos' => 0, 'n_parciales' => 0, 'n_sin_disponibilidad' => 0];
        foreach ($filas as $f) {
            if (!$f['preparado']) continue;
            $out['n_revisados']++;
            $enviada = (float)($f['cantidad_enviada'] ?? 0);
            if ($enviada <= 0) {
                $out['n_sin_disponibilidad']++;
            } elseif ($enviada >= (float)$f['cantidad_solicitada']) {
                $out['n_completos']++;
            } else {
                $out['n_parciales']++;
            }
        }
        return $out;
    }

    /**
     * Cambia cuánto se va a enviar de una línea. Concurrencia optimista
     * (mismo criterio que actualizarCantidad()): si `cantidadBase` ya no
     * coincide con lo guardado, otro usuario la cambió justo antes.
     * Punto 1 de la Fase 4: si el valor realmente cambia, se desmarca el
     * casillero ✓ para que vuelva a revisarse -- la condición
     * `IF(? <> cantidad_enviada, 0, preparado)` solo resetea cuando el
     * nuevo valor es distinto del que había (un reenvío del mismo valor no
     * desmarca nada).
     */
    public static function actualizarCantidadEnviada(array $usuario, array $item, float $cantidadNueva, string $cantidadBase): array
    {
        $itemId = (int)$item['id'];
        $filas = Database::consultar(
            "UPDATE reposicion_items
                SET cantidad_enviada = ?,
                    preparado = IF(? <> cantidad_enviada, 0, preparado),
                    actualizado_por = ?
              WHERE id = ? AND cantidad_enviada = ?",
            [$cantidadNueva, $cantidadNueva, $usuario['id'] ?? null, $itemId, $cantidadBase]
        );
        $fresco = Database::uno("SELECT * FROM reposicion_items WHERE id = ?", [$itemId]);
        $resumen = self::resumenPreparacion((int)$item['solicitud_id']);
        if ($filas === 0) {
            return ['ok' => false, 'item' => $fresco, 'resumen' => $resumen];
        }

        $etiquetaUnidad = self::ETIQUETAS_UNIDAD[$item['unidad_medida'] ?? 'unidad'] ?? '';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $solicitudItem = self::porId((int)$item['solicitud_id']);
        \registrar_auditoria(Database::pdo(), $usuario, 'reposicion', 'preparar_cantidad_reposicion', null,
            'Fijó la cantidad a enviar de "' . $item['nombre'] . '" en el pedido #' . $item['solicitud_id']
                . ' en ' . self::num($cantidadNueva) . ' ' . $etiquetaUnidad . ' (de ' . self::num($item['cantidad_solicitada']) . ' solicitados)',
            null, 'reposicion_solicitud', (int)$item['solicitud_id'],
            $solicitudItem ? (int)$solicitudItem['negocio_entrega_id'] : null);

        $version = self::tocarVersion((int)$item['solicitud_id']);
        return ['ok' => true, 'item' => $fresco, 'resumen' => self::resumenPreparacion((int)$item['solicitud_id']), 'version' => $version];
    }

    /** Marca/desmarca el casillero "revisado" de una línea, independiente de la cantidad. */
    public static function marcarRevisado(array $usuario, array $item, bool $revisado): array
    {
        $itemId = (int)$item['id'];
        Database::consultar(
            "UPDATE reposicion_items SET preparado = ?, actualizado_por = ? WHERE id = ?",
            [$revisado ? 1 : 0, $usuario['id'] ?? null, $itemId]
        );
        $fresco = Database::uno("SELECT * FROM reposicion_items WHERE id = ?", [$itemId]);
        $version = self::tocarVersion((int)$item['solicitud_id']);
        return ['item' => $fresco, 'resumen' => self::resumenPreparacion((int)$item['solicitud_id']), 'version' => $version];
    }

    /**
     * Confirma el envío: 'en_preparacion' -> 'enviado'. Bloquea si queda
     * algún producto sin revisar (punto 2 de la Fase 4). Permite cantidades
     * parciales o en cero -- "sin disponibilidad" es un resultado válido de
     * la preparación, no un error; la alternativa de cancelar la solicitud
     * completa se ofrece aparte (ver cancelar()), nunca se fuerza acá.
     */
    public static function confirmarEnvio(array $usuario, int $solicitudId): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitud = Database::uno(
                "SELECT * FROM reposicion_solicitudes WHERE id = ? AND estado = 'en_preparacion' FOR UPDATE",
                [$solicitudId]
            );
            if (!$solicitud) {
                throw new \RuntimeException(
                    'Esta solicitud ya no está en preparación (quizás ya fue enviada por otro usuario). Recarga la página.'
                );
            }
            $resumen = self::resumenPreparacion($solicitudId);
            if ($resumen['n_revisados'] < $resumen['n_total']) {
                throw new \RuntimeException(
                    'Todavía hay ' . ($resumen['n_total'] - $resumen['n_revisados']) . ' producto(s) sin revisar. Marca el casillero ✓ de cada uno antes de confirmar.'
                );
            }

            Database::consultar(
                "UPDATE reposicion_solicitudes SET estado = 'enviado' WHERE id = ? AND estado = 'en_preparacion'",
                [$solicitudId]
            );
            $nota = $resumen['n_completos'] . ' completo(s), ' . $resumen['n_parciales'] . ' parcial(es), '
                . $resumen['n_sin_disponibilidad'] . ' sin disponibilidad';
            Database::consultar(
                "INSERT INTO reposicion_eventos (solicitud_id, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, negocio_id, nota)
                 VALUES (?, 'en_preparacion', 'enviado', ?, ?, ?, ?)",
                [$solicitudId, $usuario['id'] ?? null, $usuario['nombre'] ?? null, $solicitud['negocio_entrega_id'], $nota]
            );

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'confirmar_envio_reposicion', null,
                'Confirmó el envío de la solicitud #' . $solicitudId . ' (' . $nota . ')',
                null, 'reposicion_solicitud', $solicitudId, (int)$solicitud['negocio_entrega_id']);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'resumen' => $resumen, 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Cambia cuánto se recibió de una línea. Nace = cantidad_enviada al
     * entrar a 'enviado' (precargado en ReposicionController::detalle() al
     * leer los items; no hace falta copiarlo en la base de datos porque la
     * UI lo muestra como valor por defecto hasta que alguien lo edite).
     * Mismo criterio optimista que actualizarCantidadEnviada().
     */
    public static function actualizarCantidadRecibida(array $usuario, array $item, float $cantidadNueva, string $cantidadBase): array
    {
        $itemId = (int)$item['id'];
        $baseActual = $item['cantidad_recibida'] !== null ? (string)$item['cantidad_recibida'] : (string)$item['cantidad_enviada'];
        $filas = Database::consultar(
            "UPDATE reposicion_items SET cantidad_recibida = ?, actualizado_por = ?
              WHERE id = ? AND COALESCE(cantidad_recibida, cantidad_enviada) = ?",
            [$cantidadNueva, $usuario['id'] ?? null, $itemId, $cantidadBase]
        );
        $fresco = Database::uno("SELECT * FROM reposicion_items WHERE id = ?", [$itemId]);
        $resumen = self::resumenRecepcion((int)$item['solicitud_id']);
        if ($filas === 0) {
            return ['ok' => false, 'item' => $fresco, 'resumen' => $resumen];
        }

        $etiquetaUnidad = self::ETIQUETAS_UNIDAD[$item['unidad_medida'] ?? 'unidad'] ?? '';
        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        $solicitudItem = self::porId((int)$item['solicitud_id']);
        \registrar_auditoria(Database::pdo(), $usuario, 'reposicion', 'recibir_cantidad_reposicion', null,
            'Registró ' . self::num($cantidadNueva) . ' ' . $etiquetaUnidad . ' recibido(s) de "' . $item['nombre']
                . '" en el pedido #' . $item['solicitud_id'] . ' (' . self::num($baseActual) . ' esperado)',
            null, 'reposicion_solicitud', (int)$item['solicitud_id'],
            $solicitudItem ? (int)$solicitudItem['negocio_solicitante_id'] : null);

        $version = self::tocarVersion((int)$item['solicitud_id']);
        return ['ok' => true, 'item' => $fresco, 'resumen' => self::resumenRecepcion((int)$item['solicitud_id']), 'version' => $version];
    }

    /** Cuántas líneas quedaron con una diferencia entre lo enviado y lo recibido. */
    public static function resumenRecepcion(int $solicitudId): array
    {
        $filas = Database::todos(
            "SELECT cantidad_enviada, cantidad_recibida FROM reposicion_items WHERE solicitud_id = ?",
            [$solicitudId]
        );
        $out = ['n_total' => count($filas), 'n_diferencias' => 0];
        foreach ($filas as $f) {
            $recibida = $f['cantidad_recibida'] !== null ? (float)$f['cantidad_recibida'] : (float)$f['cantidad_enviada'];
            if (abs($recibida - (float)$f['cantidad_enviada']) > 0.0005) {
                $out['n_diferencias']++;
            }
        }
        return $out;
    }

    /** Guarda (o borra, si viene vacío) la nota propia de la recepción. Nunca toca observacion_general. Devuelve la versión nueva, o null si no se pudo aplicar. */
    public static function guardarObservacionRecepcion(int $solicitudId, string $texto): ?int
    {
        $texto = mb_substr(trim($texto), 0, 255);
        $filas = Database::consultar(
            "UPDATE reposicion_solicitudes SET observacion_recepcion = ? WHERE id = ? AND estado = 'enviado'",
            [$texto !== '' ? $texto : null, $solicitudId]
        );
        return $filas > 0 ? self::tocarVersion($solicitudId) : null;
    }

    /**
     * Confirma la recepción: 'enviado' -> 'recibido' (estado final). Antes
     * de cerrar, cualquier línea sin cantidad_recibida todavía NULL se fija
     * en cantidad_enviada (el usuario nunca llegó a tocarla porque no tenía
     * diferencia que corregir).
     */
    public static function confirmarRecepcion(array $usuario, int $solicitudId): array
    {
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitud = Database::uno(
                "SELECT * FROM reposicion_solicitudes WHERE id = ? AND estado = 'enviado' FOR UPDATE",
                [$solicitudId]
            );
            if (!$solicitud) {
                throw new \RuntimeException(
                    'Esta solicitud ya no está esperando recepción (quizás ya fue confirmada por otro usuario). Recarga la página.'
                );
            }
            Database::consultar(
                "UPDATE reposicion_items SET cantidad_recibida = cantidad_enviada WHERE solicitud_id = ? AND cantidad_recibida IS NULL",
                [$solicitudId]
            );
            Database::consultar(
                "UPDATE reposicion_solicitudes SET estado = 'recibido' WHERE id = ? AND estado = 'enviado'",
                [$solicitudId]
            );
            $resumen = self::resumenRecepcion($solicitudId);
            $nota = $resumen['n_diferencias'] > 0
                ? $resumen['n_diferencias'] . ' producto(s) con diferencia respecto a lo enviado'
                : 'Sin diferencias respecto a lo enviado';
            Database::consultar(
                "INSERT INTO reposicion_eventos (solicitud_id, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, negocio_id, nota)
                 VALUES (?, 'enviado', 'recibido', ?, ?, ?, ?)",
                [$solicitudId, $usuario['id'] ?? null, $usuario['nombre'] ?? null, $solicitud['negocio_solicitante_id'], $nota]
            );

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'confirmar_recepcion_reposicion', null,
                'Confirmó la recepción de la solicitud #' . $solicitudId . ' (' . $nota . ')',
                null, 'reposicion_solicitud', $solicitudId, (int)$solicitud['negocio_solicitante_id']);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'resumen' => $resumen, 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Cancela la solicitud (nunca la borra: queda en el historial con
     * estado 'cancelada' y el motivo en el evento). Permitida en dos
     * momentos (Fase 4, punto 2 + especificación original de cancelación):
     * mientras está 'pendiente' (el solicitante se arrepiente antes de que
     * se empiece a preparar) o mientras está 'en_preparacion' (quien prepara
     * descubre que no tiene nada disponible y prefiere cancelar en vez de
     * enviar un pedido vacío -- motivo sugerido "Sin disponibilidad de
     * productos", pero el motivo siempre lo escribe quien cancela).
     */
    public static function cancelar(array $usuario, int $solicitudId, string $motivo, int $negocioId): array
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \RuntimeException('Indica el motivo de la cancelación.');
        }
        $pdo = Database::pdo();
        $propia = !$pdo->inTransaction();
        if ($propia) $pdo->beginTransaction();
        try {
            $solicitud = Database::uno(
                "SELECT * FROM reposicion_solicitudes WHERE id = ? AND estado IN ('pendiente','en_preparacion') FOR UPDATE",
                [$solicitudId]
            );
            if (!$solicitud) {
                throw new \RuntimeException(
                    'Esta solicitud ya no se puede cancelar desde este estado (quizás ya avanzó). Recarga la página.'
                );
            }
            $estadoAnterior = $solicitud['estado'];
            Database::consultar(
                "UPDATE reposicion_solicitudes SET estado = 'cancelada' WHERE id = ? AND estado = ?",
                [$solicitudId, $estadoAnterior]
            );
            Database::consultar(
                "INSERT INTO reposicion_eventos (solicitud_id, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, negocio_id, nota)
                 VALUES (?, ?, 'cancelada', ?, ?, ?, ?)",
                [$solicitudId, $estadoAnterior, $usuario['id'] ?? null, $usuario['nombre'] ?? null,
                    $negocioId, mb_substr($motivo, 0, 255)]
            );

            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
            \registrar_auditoria($pdo, $usuario, 'reposicion', 'cancelar_solicitud_reposicion', null,
                'Canceló la solicitud #' . $solicitudId . ': ' . $motivo,
                null, 'reposicion_solicitud', $solicitudId, $negocioId);

            $version = self::tocarVersion($solicitudId);
            if ($propia) $pdo->commit();
            return ['solicitud_id' => $solicitudId, 'version' => $version];
        } catch (\Throwable $e) {
            if ($propia && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Corrección excepcional de un admin sobre cantidad_enviada o
     * cantidad_recibida de una línea ya fuera de su ventana normal de
     * edición (ej.: se confirmó la recepción con un número mal tipeado).
     * Nunca cambia el estado de la solicitud -- solo el valor de una
     * columna puntual -- así que no puede dejar la solicitud en un estado
     * inconsistente. Exige motivo y deja tanto el valor anterior como el
     * nuevo en el evento (es_correccion=1) y en el detalle de auditoría
     * (cambios_json): ningún dato histórico se pierde o se sobreescribe sin
     * dejar rastro.
     */
    public static function corregirCantidad(array $usuarioAdmin, array $item, string $campo, float $cantidadNueva, string $motivo): array
    {
        if (($usuarioAdmin['rol'] ?? '') !== 'admin') {
            throw new \RuntimeException('Solo un administrador puede hacer correcciones excepcionales.');
        }
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \RuntimeException('Indica el motivo de la corrección.');
        }
        if (!in_array($campo, ['enviada', 'recibida'], true)) {
            throw new \RuntimeException('Campo de corrección inválido.');
        }
        $columna = $campo === 'enviada' ? 'cantidad_enviada' : 'cantidad_recibida';
        $estadosValidos = $campo === 'enviada' ? ['en_preparacion', 'enviado', 'recibido'] : ['enviado', 'recibido'];
        if (!in_array($item['estado'], $estadosValidos, true)) {
            throw new \RuntimeException('No se puede corregir ese dato en el estado actual de la solicitud.');
        }
        if ($cantidadNueva < 0) {
            throw new \RuntimeException('La cantidad no puede ser negativa.');
        }
        // Consistencia cruzada solicitada/enviada/recibida: una corrección
        // nunca puede dejar el trío en un estado imposible (enviado > lo
        // solicitado, o recibido > lo realmente enviado).
        if ($campo === 'enviada') {
            if ($cantidadNueva > (float)$item['cantidad_solicitada'] + 0.0005) {
                throw new \RuntimeException('No puede quedar más de lo solicitado (' . self::num($item['cantidad_solicitada']) . ').');
            }
            if ($item['cantidad_recibida'] !== null && $cantidadNueva < (float)$item['cantidad_recibida'] - 0.0005) {
                throw new \RuntimeException('No puede quedar por debajo de lo ya recibido (' . self::num($item['cantidad_recibida']) . '). Corrige primero la cantidad recibida.');
            }
        } else {
            if ($cantidadNueva > (float)$item['cantidad_enviada'] + 0.0005) {
                throw new \RuntimeException('No puede quedar por encima de lo enviado (' . self::num($item['cantidad_enviada']) . ').');
            }
        }

        $pdo = Database::pdo();
        $itemId = (int)$item['id'];
        $valorAnterior = $item[$columna];
        Database::consultar(
            "UPDATE reposicion_items SET $columna = ?, actualizado_por = ? WHERE id = ?",
            [$cantidadNueva, $usuarioAdmin['id'] ?? null, $itemId]
        );
        $fresco = Database::uno("SELECT * FROM reposicion_items WHERE id = ?", [$itemId]);

        Database::consultar(
            "INSERT INTO reposicion_eventos (solicitud_id, estado_anterior, estado_nuevo, usuario_id, usuario_nombre, negocio_id, es_correccion, nota)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
            [$item['solicitud_id'], $item['estado'], $item['estado'], $usuarioAdmin['id'] ?? null, $usuarioAdmin['nombre'] ?? null,
                $item['negocio_entrega_id'], 'Corrección en "' . $item['nombre'] . '" (' . $columna . '): ' . $motivo]
        );

        require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
        \registrar_auditoria($pdo, $usuarioAdmin, 'reposicion', 'corregir_cantidad_reposicion', null,
            'Corrección excepcional en "' . $item['nombre'] . '" del pedido #' . $item['solicitud_id'] . ': ' . $motivo,
            \cambios_json([$columna => $valorAnterior], [$columna => $cantidadNueva], [$columna]),
            'reposicion_solicitud', (int)$item['solicitud_id'], (int)$item['negocio_entrega_id']);

        $version = self::tocarVersion((int)$item['solicitud_id']);
        return ['item' => $fresco, 'version' => $version];
    }

    // ================= Fase 6A: notificaciones, persistencia y contadores =================

    /**
     * "IF(...) IN (?,...)" que identifica el negocio DESTINATARIO de un
     * evento (el que NO generó la transición, el que necesita enterarse):
     * si el evento lo generó el negocio que entrega, el destinatario es el
     * solicitante, y viceversa. Reutilizado por las tres consultas de abajo
     * para no duplicar este criterio tres veces.
     */
    private static function condicionDestino(array $negocioIds): array
    {
        $ph = implode(',', array_fill(0, count($negocioIds), '?'));
        return [
            "IF(ev.negocio_id = s.negocio_entrega_id, s.negocio_solicitante_id, s.negocio_entrega_id) IN ($ph)",
            $negocioIds,
        ];
    }

    private const SELECT_EVENTO_NOTIF = "
        SELECT ev.id, ev.solicitud_id, ev.estado_nuevo, ev.usuario_nombre, ev.nota, ev.creado_en,
               no.nombre AS negocio_origen_nombre,
               (SELECT COUNT(*) FROM reposicion_items i WHERE i.solicitud_id = s.id) AS n_productos
          FROM reposicion_eventos ev
          JOIN reposicion_solicitudes s ON s.id = ev.solicitud_id
          LEFT JOIN negocios no ON no.id = ev.negocio_id";

    /** El id de evento más alto que existe hoy (línea base para un cliente que recién carga la página). */
    public static function maxEventoId(): int
    {
        return (int)(Database::valor("SELECT MAX(id) FROM reposicion_eventos") ?? 0);
    }

    /**
     * Eventos nuevos (de los 5 que importan notificar: nunca correcciones)
     * desde $desdeId, para los negocios dados como DESTINATARIOS. Alimenta
     * los avisos discretos (toasts) del navegador — nunca la lista completa
     * de no leídos, esa es contarNoLeidos().
     */
    public static function eventosNuevos(array $negocioIds, int $desdeId, int $limite = 30): array
    {
        if (!$negocioIds) return [];
        [$cond, $params] = self::condicionDestino($negocioIds);
        return Database::todos(
            self::SELECT_EVENTO_NOTIF . " WHERE ev.es_correccion = 0 AND ev.id > ? AND $cond
              ORDER BY ev.id LIMIT $limite",
            array_merge([$desdeId], $params)
        );
    }

    /**
     * Cuántas notificaciones (de los negocios dados) este usuario todavía no
     * marcó como vistas. Es un conteo aparte de los "pendientes de acción"
     * (contadorAccion()): un aviso visto sigue siendo una tarea pendiente
     * mientras la solicitud lo siga requiriendo, y una tarea resuelta no dejó
     * de haber sido notificada en su momento — son dos cosas independientes.
     */
    public static function contarNoLeidos(array $negocioIds, int $usuarioId): int
    {
        if (!$negocioIds) return 0;
        [$cond, $params] = self::condicionDestino($negocioIds);
        return (int)Database::valor(
            "SELECT COUNT(*) FROM reposicion_eventos ev
               JOIN reposicion_solicitudes s ON s.id = ev.solicitud_id
              WHERE ev.es_correccion = 0 AND $cond
                AND NOT EXISTS (SELECT 1 FROM reposicion_evento_visto v WHERE v.evento_id = ev.id AND v.usuario_id = ?)",
            array_merge($params, [$usuarioId])
        );
    }

    /**
     * Marca un evento como visto por este usuario (idempotente: INSERT
     * IGNORE contra la llave primaria compuesta). Antes verifica que el
     * evento realmente pertenezca a un negocio que este usuario puede ver,
     * para que la tabla de "vistos" nunca termine registrando algo a lo que
     * el usuario no tenía acceso. Devuelve false si no estaba autorizado
     * (el llamador responde 403 en ese caso).
     */
    public static function marcarVisto(int $eventoId, int $usuarioId, array $negocioIdsPermitidos): bool
    {
        if (!$negocioIdsPermitidos) return false;
        [$cond, $params] = self::condicionDestino($negocioIdsPermitidos);
        $autorizado = Database::valor(
            "SELECT ev.id FROM reposicion_eventos ev JOIN reposicion_solicitudes s ON s.id = ev.solicitud_id
              WHERE ev.id = ? AND $cond",
            array_merge([$eventoId], $params)
        );
        if (!$autorizado) return false;
        Database::consultar(
            "INSERT IGNORE INTO reposicion_evento_visto (evento_id, usuario_id) VALUES (?, ?)",
            [$eventoId, $usuarioId]
        );
        return true;
    }

    /**
     * Contadores de TAREAS PENDIENTES (no de notificaciones) para los
     * negocios dados: solicitudes que de verdad requieren una acción del
     * negocio dado, ahora mismo. Distinto de contadoresPorEstado(), que es
     * simétrico (cuenta por estado sin importar qué lado tiene que actuar) y
     * alimenta las tarjetas de resumen del módulo independiente — este
     * método alimenta los contadores de la Fase 6A (Opciones del POS,
     * submenú, pestañas Recibidas/Realizadas).
     */
    public static function contadorAccion(array $negocioIds): array
    {
        if (!$negocioIds) {
            return ['pendientes_preparar' => 0, 'en_preparacion' => 0, 'por_confirmar_recepcion' => 0,
                'recibidas' => 0, 'realizadas' => 0, 'general' => 0];
        }
        $ph = implode(',', array_fill(0, count($negocioIds), '?'));
        $fila = Database::uno(
            "SELECT
                SUM(CASE WHEN negocio_entrega_id IN ($ph) AND estado = 'pendiente' THEN 1 ELSE 0 END) AS pendientes_preparar,
                SUM(CASE WHEN negocio_entrega_id IN ($ph) AND estado = 'en_preparacion' THEN 1 ELSE 0 END) AS en_preparacion,
                SUM(CASE WHEN negocio_solicitante_id IN ($ph) AND estado = 'enviado' THEN 1 ELSE 0 END) AS por_confirmar_recepcion
               FROM reposicion_solicitudes
              WHERE estado IN ('pendiente', 'en_preparacion', 'enviado')",
            array_merge($negocioIds, $negocioIds, $negocioIds)
        );
        $pp = (int)($fila['pendientes_preparar'] ?? 0);
        $ep = (int)($fila['en_preparacion'] ?? 0);
        $pr = (int)($fila['por_confirmar_recepcion'] ?? 0);
        return [
            'pendientes_preparar' => $pp, 'en_preparacion' => $ep, 'por_confirmar_recepcion' => $pr,
            'recibidas' => $pp + $ep, 'realizadas' => $pr, 'general' => $pp + $ep + $pr,
        ];
    }

    // ================= Fase 6B: sincronización automática de borradores y solicitudes =================

    /**
     * Lectura mínima (2 columnas) para que el sondeo automático decida
     * barato si hace falta pedir el detalle completo: si `version` no
     * cambió respecto a lo que el navegador ya tiene, no hay nada que
     * traer. Null si la solicitud ya no existe.
     */
    public static function estadoYVersion(int $solicitudId): ?array
    {
        $fila = Database::uno("SELECT id, estado, version FROM reposicion_solicitudes WHERE id = ?", [$solicitudId]);
        return $fila ? ['id' => (int)$fila['id'], 'estado' => $fila['estado'], 'version' => (int)$fila['version']] : null;
    }

    /**
     * "Foto" completa de una solicitud para refrescar en vivo la pantalla
     * que la tenga abierta (el "Pedido actual" compartido, la preparación o
     * la recepción) sin recargar la página — alimenta reposicion.js/
     * reposicion_detalle.js vía el sondeo ya existente de Fase 6A (ver
     * ReposicionApiController::index, accion=novedades, parámetros
     * vigilar_solicitud/version_conocida). Trae SIEMPRE las tres cantidades
     * de cada línea: cada pantalla usa solo las que le sirven, así un mismo
     * método cubre los tres casos sin triplicar código casi idéntico.
     */
    public static function snapshotDetalle(int $solicitudId): ?array
    {
        $solicitud = Database::uno(
            "SELECT id, estado, version, observacion_general, observacion_recepcion,
                    usuario_solicitante_id, negocio_solicitante_id, negocio_entrega_id
               FROM reposicion_solicitudes WHERE id = ?",
            [$solicitudId]
        );
        if (!$solicitud) return null;
        $items = Database::todos(
            "SELECT id, producto_id, codigo, nombre, cantidad_solicitada, cantidad_enviada,
                    cantidad_recibida, preparado, unidad_medida
               FROM reposicion_items WHERE solicitud_id = ? ORDER BY id",
            [$solicitudId]
        );
        return [
            'id' => (int)$solicitud['id'],
            'estado' => $solicitud['estado'],
            'version' => (int)$solicitud['version'],
            'observacion_general' => $solicitud['observacion_general'],
            'observacion_recepcion' => $solicitud['observacion_recepcion'],
            'items' => $items,
            'resumen_borrador' => self::resumenBorrador($solicitudId),
            'resumen_preparacion' => self::resumenPreparacion($solicitudId),
            'resumen_recepcion' => self::resumenRecepcion($solicitudId),
        ];
    }

    /**
     * Eventos de cambio de estado (nunca correcciones) de cualquier
     * solicitud donde el negocio dado participe, sin importar de qué lado
     * (a diferencia de eventosNuevos(), que solo mira al DESTINATARIO de la
     * notificación): alimenta el refresco en vivo de las pestañas
     * Recibidas/Realizadas/Todas, que también deben actualizarse para quien
     * generó el cambio, no solo para el otro negocio.
     */
    public static function eventosDesde(array $negocioIds, int $desdeId, int $limite = 60): array
    {
        if (!$negocioIds) return [];
        $ph = implode(',', array_fill(0, count($negocioIds), '?'));
        return Database::todos(
            "SELECT ev.id, ev.solicitud_id, ev.estado_nuevo
               FROM reposicion_eventos ev
               JOIN reposicion_solicitudes s ON s.id = ev.solicitud_id
              WHERE ev.es_correccion = 0 AND ev.id > ?
                AND (s.negocio_solicitante_id IN ($ph) OR s.negocio_entrega_id IN ($ph))
              ORDER BY ev.id LIMIT $limite",
            array_merge([$desdeId], $negocioIds, $negocioIds)
        );
    }

    /** Las filas (ya con nombres de negocio resueltos) de los ids dados, para parchar en vivo una tabla de listado. */
    public static function filasPorIds(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        return Database::todos(self::SELECT_CABECERA . " WHERE s.id IN ($ph) ORDER BY s.id DESC", $ids);
    }

    /** Arma el WHERE + parámetros compartido por listado()/contarListado(). */
    private static function condicion(array $filtros): array
    {
        $where = ["s.estado <> 'borrador'"];
        $params = [];

        $perspectiva = $filtros['perspectiva'] ?? 'todas';
        $negocioId = (int)($filtros['negocio_id'] ?? 0);
        if ($perspectiva === 'recibidas' && $negocioId > 0) {
            $where[] = 's.negocio_entrega_id = ?';
            $params[] = $negocioId;
        } elseif ($perspectiva === 'realizadas' && $negocioId > 0) {
            $where[] = 's.negocio_solicitante_id = ?';
            $params[] = $negocioId;
        } elseif ($perspectiva === 'todas') {
            $negFiltro = (int)($filtros['negocio_filtro'] ?? 0);
            if ($negFiltro > 0) {
                $where[] = '(s.negocio_solicitante_id = ? OR s.negocio_entrega_id = ?)';
                $params[] = $negFiltro;
                $params[] = $negFiltro;
            }
        }

        $estado = (string)($filtros['estado'] ?? '');
        if ($estado !== '' && in_array($estado, self::ESTADOS, true)) {
            $where[] = 's.estado = ?';
            $params[] = $estado;
        }

        $desde = (string)($filtros['desde'] ?? '');
        if ($desde !== '') {
            $where[] = 'DATE(s.creado_en) >= ?';
            $params[] = $desde;
        }
        $hasta = (string)($filtros['hasta'] ?? '');
        if ($hasta !== '') {
            $where[] = 'DATE(s.creado_en) <= ?';
            $params[] = $hasta;
        }

        $buscar = trim((string)($filtros['buscar'] ?? ''));
        if ($buscar !== '') {
            if (ctype_digit($buscar)) {
                $where[] = 's.id = ?';
                $params[] = (int)$buscar;
            } else {
                $where[] = '(s.observacion_general LIKE ? OR EXISTS (
                    SELECT 1 FROM reposicion_items ib WHERE ib.solicitud_id = s.id AND ib.nombre LIKE ?
                ))';
                $like = '%' . $buscar . '%';
                $params[] = $like;
                $params[] = $like;
            }
        }

        return [implode(' AND ', $where), $params];
    }
}
