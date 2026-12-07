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
            "SELECT * FROM reposicion_items WHERE solicitud_id = ? ORDER BY id",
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
