<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Reportes y sugerencias (ver web/CLAUDE.md). Las imágenes viven en
 * documentos/reportes/{id}/, fuera del alcance de la web: solo salen por
 * reporte_imagen.php, que comprueba de quién es el reporte.
 */
final class Reporte
{
    public const MAX_IMAGENES = 5;
    public const MAX_BYTES = 15 * 1024 * 1024;      // todas las imágenes de un envío
    public const MAX_TEXTO = 4000;
    public const POR_PAGINA = 20;

    public const TIPOS = ['problema' => 'Problema', 'sugerencia' => 'Sugerencia'];
    public const ESTADOS = ['pendiente' => 'Pendiente', 'revision' => 'En revisión', 'desarrollo' => 'En desarrollo',
        'solucionado' => 'Solucionado', 'descartado' => 'Descartado'];
    /** Los que siguen por resolver: son los únicos que generan avisos. */
    public const ABIERTOS = ['pendiente', 'revision', 'desarrollo'];
    public const PRIORIDADES = [1 => 'Crítica', 2 => 'Alta', 3 => 'Media', 4 => 'Baja'];
    /** clave => [nombre, permisos: basta uno para que se ofrezca a quien reporta]. */
    private const MODULOS = [
        'ventas' => ['Ventas', ['ventas']], 'caja' => ['Caja', ['ventas']],
        'inicio' => ['Inicio', []], 'productos' => ['Productos', ['productos']],
        'inventario' => ['Inventario', ['productos']], 'proveedores' => ['Proveedores', ['usuarios']],
        'reposicion' => ['Solicitar productos', ['reposicion']], 'ingresos' => ['Ingresos', ['ingresos']],
        'facturas' => ['Facturas', ['facturas']], 'gastos' => ['Gastos', ['gastos', 'gastos_propios']],
        'fiados' => ['Fiados', ['fiados']], 'herramientas' => ['Herramientas', ['herramientas']],
        'asistencia' => ['Asistencia', ['mi_asistencia']], 'negocios' => ['Negocios', ['negocios']],
        'usuarios' => ['Usuarios', ['usuarios']], 'avisos' => ['Avisos', ['avisos']],
        'configuracion' => ['Configuración', ['configuracion']], 'otro' => ['Otro / no lo sé', []],
    ];

    /** @return array<string,string> módulos que se ofrecen; sin usuario, todos. */
    public static function modulos(?array $usuario = null): array
    {
        $lista = [];
        foreach (self::MODULOS as $clave => [$nombre, $permisos]) {
            if (!$usuario || !$permisos || array_filter($permisos, fn($p) => \puede($usuario, $p))) $lista[$clave] = $nombre;
        }
        return $lista;
    }

    public static function nombreModulo(string $clave): string
    {
        return $clave === 'otro' ? 'Otro' : (self::MODULOS[$clave][0] ?? $clave);
    }

    public static function numero(int $id): string
    {
        return '#' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
    }

    public static function carpeta(): string
    {
        return dirname(__DIR__, 2) . '/documentos/reportes';
    }

    // ---------- Crear ----------

    /**
     * Guarda el reporte con sus imágenes, todo o nada. Si la misma solicitud ya se
     * había guardado (se cortó la respuesta y se reintentó), devuelve ese reporte.
     *
     * @param list<string> $jpegs imágenes ya validadas, con su medida: [jpeg, ancho, alto]
     * @return array{id:int, repetido:bool}
     */
    public static function crear(array $usuario, array $d, array $jpegs): array
    {
        if ($ya = self::porSolicitud($d['solicitud'], (int)$usuario['id'])) return ['id' => $ya, 'repetido' => true];
        $pdo = Database::pdo();
        $ahora = date('Y-m-d H:i:s');
        $donde = self::donde($usuario);
        $carpeta = null;
        $pdo->beginTransaction();
        try {
            $fila = $donde + $d + ['usuario_id' => (int)$usuario['id'], 'usuario_nombre' => $usuario['nombre'],
                'creado_en' => $ahora, 'actualizado_en' => $ahora];
            Database::consultar('INSERT INTO reportes (' . implode(',', array_keys($fila)) . ') VALUES ('
                . implode(',', array_fill(0, count($fila), '?')) . ')', array_values($fila));
            $id = (int)$pdo->lastInsertId();
            self::anotar($id, $usuario, 'creado', null, $ahora);
            if ($jpegs) {
                $carpeta = self::carpeta() . "/$id";
                if (!is_dir($carpeta) && !@mkdir($carpeta, 0755, true)) throw new \RuntimeException('No se pudo crear la carpeta de imágenes.');
                foreach ($jpegs as $img) {
                    $archivo = bin2hex(random_bytes(16)) . '.jpg';
                    if (@file_put_contents("$carpeta/$archivo", $img['jpeg']) !== strlen($img['jpeg'])) throw new \RuntimeException('No se pudo guardar una imagen.');
                    Database::consultar('INSERT INTO reporte_imagenes (reporte_id, archivo, ancho, alto) VALUES (?,?,?,?)',
                        [$id, $archivo, $img['ancho'], $img['alto']]);
                }
            }
            $pdo->commit();
            return ['id' => $id, 'repetido' => false];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($carpeta) { array_map('unlink', glob("$carpeta/*.jpg") ?: []); @rmdir($carpeta); }
            // Dos envíos iguales a la vez: el segundo espera al primero y choca con su solicitud.
            if ($e instanceof \PDOException && ($ya = self::porSolicitud($d['solicitud'], (int)$usuario['id']))) return ['id' => $ya, 'repetido' => true];
            throw $e;
        }
    }

    private static function porSolicitud(string $solicitud, int $usuarioId): int
    {
        return (int)Database::valor('SELECT id FROM reportes WHERE solicitud = ? AND usuario_id = ?', [$solicitud, $usuarioId]);
    }

    /** Negocio y caja de quien reporta: su caja abierta, su turno o su único negocio. */
    private static function donde(array $usuario): array
    {
        $id = 0; $caja = null;
        if ($s = CajaSesion::abiertaDe((int)$usuario['id'])) {
            $id = (int)$s['negocio_id']; $caja = $s['caja'] ?: null;
        } elseif (($t = Trabajador::porUsuarioId((int)$usuario['id'])) && ($j = Trabajador::jornadaAbiertaDe((int)$t['id']))) {
            $id = (int)$j['negocio_id'];
        } elseif (count($n = \negocios_visibles($usuario)) === 1) {
            $id = (int)$n[0]['id'];
        }
        $nombre = $id ? Database::valor('SELECT nombre FROM negocios WHERE id = ?', [$id]) : null;
        return ['negocio_id' => $id ?: null, 'negocio_nombre' => $nombre ?: null, 'caja' => $caja];
    }

    /** Dispositivo, sistema y navegador según lo que declara el navegador. */
    public static function equipo(string $ua, bool $tactil = false, string $windows = ''): array
    {
        $ipad = str_contains($ua, 'iPad') || ($tactil && str_contains($ua, 'Macintosh'));   // el iPad se presenta como Mac
        $v = fn(string $patron): string => preg_match($patron, $ua, $m) ? $m[1] : '';
        $sistema = match (true) {
            $ipad => 'iPadOS',
            str_contains($ua, 'iPhone') => trim('iOS ' . str_replace('_', '.', $v('/iPhone OS (\d+(?:_\d+)?)/'))),
            str_contains($ua, 'Android') => trim('Android ' . $v('/Android (\d+)/')),
            str_contains($ua, 'Windows') => 'Windows' . (in_array($windows, ['10', '11'], true) ? " $windows" : ''),   // el navegador no distingue 10 de 11 en su firma
            str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };
        $navegador = null;
        foreach (['Microsoft Edge' => '/Edg(?:A|iOS)?\/(\d+)/', 'Opera' => '/OPR\/(\d+)/', 'Samsung Internet' => '/SamsungBrowser\/(\d+)/',
                  'Mozilla Firefox' => '/(?:Firefox|FxiOS)\/(\d+)/', 'Google Chrome' => '/(?:Chrome|CriOS)\/(\d+)/', 'Safari' => '/Version\/(\d+).*Safari/'] as $nombre => $patron) {
            if ($n = $v($patron)) { $navegador = "$nombre $n"; break; }
        }
        return [
            'dispositivo' => match (true) {
                $ua === '' => null,
                $ipad || (str_contains($ua, 'Android') && !str_contains($ua, 'Mobile')) => 'Tablet',
                str_contains($ua, 'iPhone') || str_contains($ua, 'Android') => 'Celular',
                default => 'Computador',
            },
            'sistema' => $sistema, 'navegador' => $navegador,
        ];
    }

    // ---------- Consultar ----------

    /** Un reporte. Con $soloDe, únicamente si lo envió esa persona. */
    public static function porId(int $id, ?int $soloDe = null): ?array
    {
        return Database::uno('SELECT * FROM reportes WHERE id = ?' . ($soloDe !== null ? ' AND usuario_id = ?' : ''),
            $soloDe !== null ? [$id, $soloDe] : [$id]);
    }

    /** @return list<array> los de una persona, SIN las anotaciones privadas ni la prioridad. */
    public static function propios(int $usuarioId, int $pagina): array
    {
        $filas = Database::todos('SELECT id, tipo, modulo, descripcion, estado, respuesta, creado_en FROM reportes
             WHERE usuario_id = ? ORDER BY id DESC LIMIT ' . self::POR_PAGINA . ' OFFSET ' . (max(1, $pagina) - 1) * self::POR_PAGINA, [$usuarioId]);
        $imagenes = self::imagenes(array_column($filas, 'id'));
        return array_map(fn($f) => $f + ['imagenes' => $imagenes[$f['id']] ?? []], $filas);
    }

    public static function contarPropios(int $usuarioId): int
    {
        return (int)Database::valor('SELECT COUNT(*) FROM reportes WHERE usuario_id = ?', [$usuarioId]);
    }

    /** @return array<int,list<array>> imágenes por reporte. */
    public static function imagenes(array $ids): array
    {
        $g = [];
        if ($ids) foreach (Database::todos('SELECT id, reporte_id, ancho, alto FROM reporte_imagenes
             WHERE reporte_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id', $ids) as $i) $g[$i['reporte_id']][] = $i;
        return $g;
    }

    /** Ruta en disco de una imagen, o null si no existe o no corresponde a esa persona. */
    public static function rutaImagen(int $id, ?int $soloDe = null): ?array
    {
        $i = Database::uno('SELECT i.reporte_id, i.archivo FROM reporte_imagenes i JOIN reportes r ON r.id = i.reporte_id
             WHERE i.id = ?' . ($soloDe !== null ? ' AND r.usuario_id = ?' : ''), $soloDe !== null ? [$id, $soloDe] : [$id]);
        if (!$i || !preg_match('/^[0-9a-f]{32}\.jpg$/', $i['archivo'])) return null;
        $ruta = self::carpeta() . '/' . (int)$i['reporte_id'] . '/' . $i['archivo'];
        return is_file($ruta) ? ['ruta' => $ruta, 'reporte' => (int)$i['reporte_id']] : null;
    }

    /** Condiciones de la bandeja a partir de los filtros. @return array{0:string,1:array} */
    private static function filtro(array $f): array
    {
        $w = ['1=1']; $a = [];
        if ($f['estado'] === 'abiertos') $w[] = "estado IN ('" . implode("','", self::ABIERTOS) . "')";
        elseif ($f['estado'] !== '') { $w[] = 'estado = ?'; $a[] = $f['estado']; }
        foreach (['prioridad', 'negocio_id', 'usuario_id', 'modulo', 'tipo'] as $c) if ($f[$c]) { $w[] = "$c = ?"; $a[] = $f[$c]; }
        if ($f['desde'] !== '') { $w[] = 'creado_en >= ?'; $a[] = $f['desde']; }
        if ($f['hasta'] !== '') { $w[] = 'creado_en < ? + INTERVAL 1 DAY'; $a[] = $f['hasta']; }
        if ($f['q'] !== '') {
            $texto = '%' . addcslashes($f['q'], '%_\\') . '%';
            // "#004", "004" o "4" buscan el número; cualquier texto busca en la descripción.
            if (preg_match('/^#?\s*(\d{1,9})$/', $f['q'], $m)) { $w[] = '(id = ? OR descripcion LIKE ?)'; array_push($a, (int)$m[1], $texto); }
            else { $w[] = 'descripcion LIKE ?'; $a[] = $texto; }
        }
        return [implode(' AND ', $w), $a];
    }

    public static function listado(array $f, int $pagina): array
    {
        [$w, $a] = self::filtro($f);
        $orden = $f['orden'] === 'fecha' ? 'id DESC'
            : "(estado IN ('" . implode("','", self::ABIERTOS) . "')) DESC, prioridad, id DESC";
        return Database::todos("SELECT id, tipo, modulo, descripcion, estado, prioridad, usuario_nombre, negocio_id, negocio_nombre, creado_en,
                (SELECT COUNT(*) FROM reporte_imagenes i WHERE i.reporte_id = reportes.id) imagenes
             FROM reportes WHERE $w ORDER BY $orden LIMIT " . self::POR_PAGINA . ' OFFSET ' . (max(1, $pagina) - 1) * self::POR_PAGINA, $a);
    }

    public static function contar(array $f): int
    {
        [$w, $a] = self::filtro($f);
        return (int)Database::valor("SELECT COUNT(*) FROM reportes WHERE $w", $a);
    }

    /** @return array<string,int> cantidad por estado, para las tarjetas de arriba. */
    public static function porEstado(): array
    {
        $n = array_fill_keys(array_keys(self::ESTADOS), 0);
        foreach (Database::todos('SELECT estado, COUNT(*) n FROM reportes GROUP BY estado') as $r) $n[$r['estado']] = (int)$r['n'];
        return $n;
    }

    /** Personas que han enviado reportes, para el filtro. */
    public static function autores(): array
    {
        return Database::todos('SELECT usuario_id id, MAX(usuario_nombre) nombre FROM reportes WHERE usuario_id IS NOT NULL GROUP BY usuario_id ORDER BY nombre');
    }

    /** Contador del menú. Nunca interrumpe la página (ej. si falta ejecutar migrar.php). */
    public static function contarPendientes(): int
    {
        try { return (int)Database::valor("SELECT COUNT(*) FROM reportes WHERE estado = 'pendiente'"); }
        catch (\Throwable $e) { error_log('Reportes, contador: ' . $e->getMessage()); return 0; }
    }

    /** Los que siguen abiertos, para los avisos del Inicio. */
    public static function abiertos(): array
    {
        try {
            return Database::todos("SELECT id, tipo, modulo, prioridad, estado, negocio_id FROM reportes
                 WHERE estado IN ('" . implode("','", self::ABIERTOS) . "') ORDER BY prioridad, id DESC");
        } catch (\Throwable $e) { error_log('Reportes, avisos: ' . $e->getMessage()); return []; }
    }

    public static function historial(int $id): array
    {
        return Database::todos('SELECT usuario_nombre, accion, detalle, creado_en FROM reporte_historial WHERE reporte_id = ? ORDER BY id DESC', [$id]);
    }

    // ---------- Administrar ----------

    /** Aplica los cambios del administrador y deja cada uno en el historial. Devuelve cuántos hubo. */
    public static function actualizar(int $id, array $usuario, string $estado, int $prioridad, string $respuesta, string $notas): int
    {
        $pdo = Database::pdo();
        $ahora = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        try {
            $r = Database::uno('SELECT estado, prioridad, respuesta, notas_privadas FROM reportes WHERE id = ? FOR UPDATE', [$id]);
            if (!$r) throw new \RuntimeException('El reporte ya no existe.');
            $n = 0;
            if ($estado !== $r['estado']) {
                $abierto = in_array($estado, self::ABIERTOS, true); $antesAbierto = in_array($r['estado'], self::ABIERTOS, true);
                self::anotar($id, $usuario, $abierto ? ($antesAbierto ? 'estado' : 'reabierto') : $estado,
                    self::ESTADOS[$r['estado']] . ' → ' . self::ESTADOS[$estado], $ahora);
                $n++;
            }
            if ($prioridad !== (int)$r['prioridad']) {
                self::anotar($id, $usuario, 'prioridad', self::PRIORIDADES[(int)$r['prioridad']] . ' → ' . self::PRIORIDADES[$prioridad], $ahora);
                $n++;
            }
            if ($respuesta !== (string)$r['respuesta']) { self::anotar($id, $usuario, 'respuesta', $respuesta ?: 'Se quitó la respuesta.', $ahora); $n++; }
            // El historial dice que la nota cambió, pero no repite su contenido.
            if ($notas !== (string)$r['notas_privadas']) { self::anotar($id, $usuario, 'nota', null, $ahora); $n++; }
            if ($n) Database::consultar('UPDATE reportes SET estado = ?, prioridad = ?, respuesta = ?, notas_privadas = ?, actualizado_en = ? WHERE id = ?',
                [$estado, $prioridad, $respuesta ?: null, $notas ?: null, $ahora, $id]);
            $pdo->commit();
            return $n;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private static function anotar(int $id, array $usuario, string $accion, ?string $detalle, string $cuando): void
    {
        Database::consultar('INSERT INTO reporte_historial (reporte_id, usuario_id, usuario_nombre, accion, detalle, creado_en) VALUES (?,?,?,?,?,?)',
            [$id, (int)$usuario['id'], $usuario['nombre'], $accion, $detalle, $cuando]);
    }

    // ---------- Copiar para Claude ----------

    /**
     * Texto listo para pegar en Claude. Es una plantilla: no consulta ninguna IA.
     * No incluye a la persona que reportó, la respuesta ni las anotaciones privadas.
     */
    public static function textoParaClaude(array $r, int $imagenes): string
    {
        $problema = $r['tipo'] === 'problema';
        $lista = fn(array $datos): string => implode("\n", array_map(fn($k, $v) => "- $k: $v.", array_keys($datos), $datos));
        $general = array_filter(['Módulo' => self::nombreModulo($r['modulo']), 'Página' => $r['pagina'], 'Negocio' => $r['negocio_nombre'], 'Caja' => $r['caja'],
            'Fecha' => date('d/m/Y H:i', strtotime($r['creado_en'])), 'Prioridad' => self::PRIORIDADES[(int)$r['prioridad']]]);
        $tecnica = array_filter(['Dispositivo' => $r['dispositivo'], 'Sistema operativo' => $r['sistema'], 'Navegador' => $r['navegador'],
            'Resolución' => $r['resolucion'], 'Versión de Minimark' => $r['version']]);
        $partes = [
            '# ' . ($problema ? 'Reporte de problema ' : 'Sugerencia de mejora ') . self::numero((int)$r['id']) . ' — Minimark',
            $problema ? 'Se ha detectado el siguiente problema durante el funcionamiento del sistema.' : 'Se ha propuesto la siguiente mejora para el sistema.',
            "## Información general\n" . $lista($general),
        ];
        if ($tecnica) $partes[] = "## Información técnica\n" . $lista($tecnica);
        $partes[] = '## Descripción original ' . ($problema ? 'del problema' : 'de la sugerencia') . "\n> " . str_replace("\n", "\n> ", $r['descripcion']);
        if ($imagenes) {
            $partes[] = "## Archivos adjuntos\nEl reporte contiene " . ($imagenes === 1 ? 'una imagen de referencia que adjuntaré' :
                [2 => 'dos', 3 => 'tres', 4 => 'cuatro', 5 => 'cinco'][$imagenes] . ' imágenes de referencia que adjuntaré') . ' por separado.';
        }
        $partes[] = "## Tarea solicitada\n" . ($problema
            ? 'Investiga el origen del problema, identifica los archivos involucrados, revisa si afecta otras funcionalidades relacionadas y propone una solución que mantenga la integridad de los datos y el funcionamiento actual del sistema.'
            : 'Analiza la sugerencia, evalúa su utilidad y su impacto en el uso diario, identifica los archivos involucrados y propone la forma más sencilla de implementarla, reutilizando lo que ya existe y sin afectar el funcionamiento actual del sistema.');
        return implode("\n\n", $partes);
    }
}
