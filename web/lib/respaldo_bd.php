<?php
/**
 * Respaldo manual de la base de datos, en PHP puro vía PDO (sin mysqldump/
 * exec/shell_exec/proc_open: no se puede asumir que un hosting compartido
 * como HostGator los tenga habilitados -- mismo motivo por el que
 * lib/factura_ia.php evita ext-curl). Arma un dump equivalente a un
 * mysqldump liviano: por cada tabla, su DROP/CREATE (de SHOW CREATE TABLE) y
 * sus filas como INSERT en lotes.
 *
 * Todo se escribe DIRECTO a un archivo abierto con fwrite() (nunca se arma
 * el dump completo como string en memoria) usando una conexión PDO propia
 * SIN buffering (PDO::MYSQL_ATTR_USE_BUFFERED_QUERY=false) para poder leer
 * tablas grandes fila por fila sin que PHP las acumule todas antes.
 *
 * Consistencia con el sistema en uso: todo corre dentro de una única
 * transacción "START TRANSACTION WITH CONSISTENT SNAPSHOT" (InnoDB, el único
 * motor del esquema) -- una venta o un corte de caja que ocurra mientras el
 * respaldo se genera no lo deja a medias ni lo corrompe, el respaldo ve una
 * foto fija del instante en que empezó.
 */

/** Conexión propia para el dump: sin buffering, para no acumular tablas grandes en memoria. */
function respaldo_bd_conectar(array $config): PDO
{
    $cfg = $config['db'];
    $dsn = "mysql:host={$cfg['host']};dbname={$cfg['nombre']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['usuario'], $cfg['clave'], [
        PDO::ATTR_ERRMODE                  => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE       => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES         => false,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
    ]);
    return $pdo;
}

/** Arma el literal SQL de un valor (NULL/entero/texto), para las filas del INSERT. */
function respaldo_bd_literal(PDO $pdo, $valor): string
{
    if ($valor === null) {
        return 'NULL';
    }
    return $pdo->quote((string)$valor);
}

/**
 * Genera el dump completo en $rutaTmp y, si termina sin errores, lo renombra
 * (atómico) a $rutaFinal -- así nunca queda un archivo a medio escribir con
 * pinta de respaldo completo si algo falla a mitad de camino.
 * Devuelve ['tablas' => N, 'filas' => N, 'bytes' => N].
 */
function generar_respaldo_bd(array $config, string $rutaTmp, string $rutaFinal): array
{
    $filasPorLote = 200;

    $pdo = respaldo_bd_conectar($config);
    $nombreBd = $config['db']['nombre'];

    $destino = fopen($rutaTmp, 'w');
    if ($destino === false) {
        throw new RuntimeException("No se pudo crear el archivo temporal del respaldo: $rutaTmp");
    }

    try {
        fwrite($destino, "-- Respaldo de la base de datos '$nombreBd'\n");
        fwrite($destino, "-- Generado: " . date('Y-m-d H:i:s') . " (America/Santiago)\n");
        fwrite($destino, "-- Herramienta: Minimark -- Configuración -> Respaldos de seguridad\n\n");
        fwrite($destino, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        // Una sola transacción de solo lectura para todo el dump: la lectura
        // de cada tabla ve la misma foto consistente del instante en que
        // empezó, sin bloquear ventas/cortes que ocurran mientras tanto.
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        $stmtTablas = $pdo->query('SHOW TABLES');
        $tablas = $stmtTablas->fetchAll(PDO::FETCH_COLUMN);
        $stmtTablas->closeCursor();

        $totalFilas = 0;
        foreach ($tablas as $tabla) {
            $stmtCrear = $pdo->query('SHOW CREATE TABLE `' . $tabla . '`');
            $crear = $stmtCrear->fetch();
            $stmtCrear->closeCursor();
            $sqlCrear = $crear['Create Table'] ?? '';

            fwrite($destino, "-- ----------------------------\n-- Tabla: $tabla\n-- ----------------------------\n");
            fwrite($destino, "DROP TABLE IF EXISTS `$tabla`;\n");
            fwrite($destino, $sqlCrear . ";\n\n");

            $stmt = $pdo->query('SELECT * FROM `' . $tabla . '`');
            $lote = [];
            $columnas = null;
            while ($fila = $stmt->fetch()) {
                if ($columnas === null) {
                    $columnas = array_keys($fila);
                }
                $lote[] = '(' . implode(',', array_map(
                    fn($v) => respaldo_bd_literal($pdo, $v),
                    array_values($fila)
                )) . ')';
                $totalFilas++;
                if (count($lote) >= $filasPorLote) {
                    respaldo_bd_escribir_lote($destino, $tabla, $columnas, $lote);
                    $lote = [];
                }
            }
            if ($lote) {
                respaldo_bd_escribir_lote($destino, $tabla, $columnas, $lote);
            }
            fwrite($destino, "\n");
            $stmt->closeCursor();
        }

        $pdo->exec('COMMIT');
        fwrite($destino, "SET FOREIGN_KEY_CHECKS=1;\n");
    } finally {
        fclose($destino);
    }

    if (!rename($rutaTmp, $rutaFinal)) {
        @unlink($rutaTmp);
        throw new RuntimeException('No se pudo finalizar el archivo de respaldo.');
    }

    return [
        'tablas' => count($tablas),
        'filas'  => $totalFilas,
        'bytes'  => filesize($rutaFinal),
    ];
}

function respaldo_bd_escribir_lote($destino, string $tabla, array $columnas, array $lote): void
{
    $cols = '`' . implode('`,`', $columnas) . '`';
    fwrite($destino, "INSERT INTO `$tabla` ($cols) VALUES\n" . implode(",\n", $lote) . ";\n");
}

/** Marcador anti-concurrencia: evita que dos pestañas disparen un respaldo a la vez. */
function respaldo_bd_marcador(string $carpeta): string
{
    return rtrim($carpeta, '/') . '/.respaldo_en_progreso';
}

function respaldo_bd_en_progreso(string $carpeta): bool
{
    $marcador = respaldo_bd_marcador($carpeta);
    if (!file_exists($marcador)) {
        return false;
    }
    // Auto-recuperación: un marcador huérfano de más de 1h (ej. el proceso
    // PHP murió a mitad de camino) no debe bloquear para siempre.
    if (time() - filemtime($marcador) > 3600) {
        @unlink($marcador);
        return false;
    }
    return true;
}

function respaldo_bd_bloquear(string $carpeta): void
{
    file_put_contents(respaldo_bd_marcador($carpeta), (string)time());
}

function respaldo_bd_desbloquear(string $carpeta): void
{
    @unlink(respaldo_bd_marcador($carpeta));
}
