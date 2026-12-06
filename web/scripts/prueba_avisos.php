<?php
/**
 * Prueba del módulo "Recordatorios y avisos" (Etapas 1 y 2): ejercita
 * directamente App\Models\Aviso -- la vigencia de los 3 tipos de envío
 * (inmediato/programado/recurrente), el cruce de medianoche, el filtro por
 * negocio destinatario y retirarDeCola() -- sin pasar por HTTP ni por una
 * sesión de caja (eso ya lo cubre scripts/smoke.php a nivel de rutas).
 *
 * Todo corre dentro de una transacción que SIEMPRE se revierte al final
 * (haya fallado una prueba o no): no deja avisos de prueba ni modifica nada
 * real, mismo espíritu que smoke.php ("así funciona HOY", sin tocar datos).
 *
 * Uso (contra el XAMPP local, con MySQL corriendo):
 *   php web/scripts/prueba_avisos.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script es solo de consola.');
}

// config.php decide local vs. producción mirando HTTP_HOST (ver config.php);
// en CLI esa variable no existe, así que se fija a mano para que SIEMPRE
// resuelva al ambiente local -- este script inserta/borra filas de prueba y
// JAMÁS debe poder tocar la base de producción.
$_SERVER['HTTP_HOST'] = 'localhost';

require __DIR__ . '/../app/bootstrap.php';

use App\Core\Database;
use App\Models\Aviso;

$pdo = Database::pdo();

// Segunda red de seguridad: si por lo que sea esto no apunta a la base
// local de pruebas, se corta antes de insertar nada.
$baseActual = (string)Database::valor('SELECT DATABASE()');
if ($baseActual !== 'minimark_local') {
    fwrite(STDERR, "Esto no apunta a la base local de pruebas (conectado a '$baseActual'). Se cancela.\n");
    exit(1);
}

$fallas = 0;
$total = 0;

function afirmar(string $nombre, bool $ok, int &$total, int &$fallas): void
{
    $total++;
    if (!$ok) $fallas++;
    printf("  %-62s %s\n", $nombre, $ok ? 'OK' : 'FALLA');
}

/** Crea un aviso de prueba y devuelve su id. $campos sobreescribe los valores por defecto. */
function crearAviso(PDO $pdo, array $campos): int
{
    $d = array_merge([
        'titulo' => 'Prueba automática', 'mensaje' => 'Mensaje de prueba', 'color' => 'amarillo',
        'tipo_envio' => 'inmediato', 'fecha_hora' => null, 'duracion_min' => 5,
        'fecha_desde' => null, 'fecha_hasta' => null, 'activo' => 1, 'creado_en' => null,
    ], $campos);
    $pdo->prepare(
        "INSERT INTO avisos (titulo, mensaje, color, tipo_envio, fecha_hora, duracion_min,
                              fecha_desde, fecha_hasta, activo, creado_en)
         VALUES (:titulo,:mensaje,:color,:tipo_envio,:fecha_hora,:duracion_min,
                 :fecha_desde,:fecha_hasta,:activo, COALESCE(:creado_en, NOW()))"
    )->execute($d);
    $id = (int)$pdo->lastInsertId();
    return $id;
}

function asignarNegocio(PDO $pdo, int $avisoId, int $negocioId): void
{
    $pdo->prepare('INSERT INTO aviso_negocio (aviso_id, negocio_id) VALUES (?,?)')->execute([$avisoId, $negocioId]);
}

function tieneId(array $avisos, int $id): bool
{
    foreach ($avisos as $a) if ((int)$a['id'] === $id) return true;
    return false;
}

$pdo->beginTransaction();
try {
    $negocioA = (int)Database::valor('SELECT id FROM negocios WHERE activo = 1 ORDER BY id LIMIT 1');
    $negocioB = (int)Database::valor('SELECT id FROM negocios WHERE activo = 1 AND id <> ? ORDER BY id LIMIT 1', [$negocioA]);
    if (!$negocioA) {
        throw new RuntimeException('No hay negocios activos para probar (crea al menos uno).');
    }

    echo "=== Vigencia por tipo de envío ===\n";

    // Inmediato dentro de su ventana (creado hace 1 min, dura 5).
    $iDentro = crearAviso($pdo, ['tipo_envio' => 'inmediato', 'duracion_min' => 5, 'creado_en' => date('Y-m-d H:i:s', strtotime('-1 minute'))]);
    asignarNegocio($pdo, $iDentro, $negocioA);
    // Inmediato ya vencido (creado hace 10 min, duraba 5).
    $iVencido = crearAviso($pdo, ['tipo_envio' => 'inmediato', 'duracion_min' => 5, 'creado_en' => date('Y-m-d H:i:s', strtotime('-10 minutes'))]);
    asignarNegocio($pdo, $iVencido, $negocioA);

    $vigentes = Aviso::vigentesParaNegocio($negocioA);
    afirmar('Inmediato vigente aparece', tieneId($vigentes, $iDentro), $total, $fallas);
    afirmar('Inmediato vencido NO aparece', !tieneId($vigentes, $iVencido), $total, $fallas);

    // Programado a futuro: no debe aparecer todavía.
    $pFuturo = crearAviso($pdo, [
        'tipo_envio' => 'programado', 'duracion_min' => 5,
        'fecha_hora' => date('Y-m-d H:i:s', strtotime('+1 hour')),
    ]);
    asignarNegocio($pdo, $pFuturo, $negocioA);
    // Programado ya vigente (empezó hace 1 min, dura 5).
    $pVigente = crearAviso($pdo, [
        'tipo_envio' => 'programado', 'duracion_min' => 5,
        'fecha_hora' => date('Y-m-d H:i:s', strtotime('-1 minute')),
    ]);
    asignarNegocio($pdo, $pVigente, $negocioA);

    $vigentes = Aviso::vigentesParaNegocio($negocioA);
    afirmar('Programado a futuro NO aparece todavía', !tieneId($vigentes, $pFuturo), $total, $fallas);
    afirmar('Programado vigente aparece', tieneId($vigentes, $pVigente), $total, $fallas);

    // Recurrente: horario de HOY, dentro de la ventana.
    $diaHoy = (int)date('N'); // 1=lunes..7=domingo, igual que WEEKDAY()+1
    $horaHaceUnMinuto = date('H:i:s', strtotime('-1 minute'));
    $horaEnUnaHora = date('H:i:s', strtotime('+1 hour'));

    $rHoyDentro = crearAviso($pdo, ['tipo_envio' => 'recurrente', 'duracion_min' => 5]);
    asignarNegocio($pdo, $rHoyDentro, $negocioA);
    $pdo->prepare('INSERT INTO aviso_horarios (aviso_id, dia_semana, hora_inicio) VALUES (?,?,?)')
        ->execute([$rHoyDentro, $diaHoy, $horaHaceUnMinuto]);

    $rHoyFuera = crearAviso($pdo, ['tipo_envio' => 'recurrente', 'duracion_min' => 5]);
    asignarNegocio($pdo, $rHoyFuera, $negocioA);
    $pdo->prepare('INSERT INTO aviso_horarios (aviso_id, dia_semana, hora_inicio) VALUES (?,?,?)')
        ->execute([$rHoyFuera, $diaHoy, $horaEnUnaHora]);

    $vigentes = Aviso::vigentesParaNegocio($negocioA);
    afirmar('Recurrente de hoy, dentro de la ventana, aparece', tieneId($vigentes, $rHoyDentro), $total, $fallas);
    afirmar('Recurrente de hoy, fuera de la ventana, NO aparece', !tieneId($vigentes, $rHoyFuera), $total, $fallas);

    // Recurrente con fecha_hasta ya vencida: aunque el horario calce, no debe regir.
    $rVencidoPorFecha = crearAviso($pdo, [
        'tipo_envio' => 'recurrente', 'duracion_min' => 5,
        'fecha_hasta' => date('Y-m-d', strtotime('-1 day')),
    ]);
    asignarNegocio($pdo, $rVencidoPorFecha, $negocioA);
    $pdo->prepare('INSERT INTO aviso_horarios (aviso_id, dia_semana, hora_inicio) VALUES (?,?,?)')
        ->execute([$rVencidoPorFecha, $diaHoy, $horaHaceUnMinuto]);

    $vigentes = Aviso::vigentesParaNegocio($negocioA);
    afirmar('Recurrente con fecha_hasta vencida NO aparece', !tieneId($vigentes, $rVencidoPorFecha), $total, $fallas);

    echo "\n=== Cruce de medianoche (horario de AYER que sigue vigente) ===\n";
    // No se puede simular NOW()/CURDATE() del servidor sin cambiar el reloj,
    // así que esta prueba ejercita el MISMO cálculo de la 3ra rama de
    // vigentesParaNegocio() (ver app/Models/Aviso.php) con una hora "ahora"
    // inyectada por parámetro, en vez de NOW() real: valida la matemática del
    // cruce (23:50 + 30 min sigue vigente a las 00:10 del día siguiente) de
    // forma determinista, sin depender de la hora real de la corrida.
    $ahoraFalsa = '2026-01-07 00:10:00';   // un miércoles a las 00:10
    $ayerDeFalsa = '2026-01-06';           // martes
    $diaAyer = (int)date('N', strtotime($ayerDeFalsa));
    $rMedianoche = crearAviso($pdo, ['tipo_envio' => 'recurrente', 'duracion_min' => 30]);
    asignarNegocio($pdo, $rMedianoche, $negocioA);
    $pdo->prepare('INSERT INTO aviso_horarios (aviso_id, dia_semana, hora_inicio) VALUES (?,?,?)')
        ->execute([$rMedianoche, $diaAyer, '23:50:00']);

    $filaMedianoche = Database::uno(
        "SELECT a.id
           FROM avisos a
           JOIN aviso_negocio an ON an.aviso_id = a.id
           JOIN aviso_horarios h ON h.aviso_id = a.id
          WHERE a.activo = 1 AND an.negocio_id = ?
            AND a.tipo_envio = 'recurrente'
            AND h.dia_semana = (WEEKDAY(?) + 1)
            AND (a.fecha_desde IS NULL OR a.fecha_desde <= ?)
            AND (a.fecha_hasta IS NULL OR a.fecha_hasta >= ?)
            AND ? >= TIMESTAMP(?, h.hora_inicio)
            AND ? <  TIMESTAMP(?, h.hora_inicio) + INTERVAL a.duracion_min MINUTE
            AND a.id = ?",
        [$negocioA, $ayerDeFalsa, $ayerDeFalsa, $ayerDeFalsa, $ahoraFalsa, $ayerDeFalsa, $ahoraFalsa, $ayerDeFalsa, $rMedianoche]
    );
    afirmar('Horario 23:50+30min de AYER sigue vigente a las 00:10', $filaMedianoche !== null, $total, $fallas);

    echo "\n=== Independencia entre negocios ===\n";
    if ($negocioB) {
        $vigentesB = Aviso::vigentesParaNegocio($negocioB);
        afirmar('Aviso de otro negocio NO aparece en este negocio', !tieneId($vigentesB, $iDentro), $total, $fallas);
    } else {
        echo "  (se omite: solo hay un negocio activo en esta base)\n";
    }

    echo "\n=== Aviso desactivado ===\n";
    $pdo->prepare('UPDATE avisos SET activo = 0 WHERE id = ?')->execute([$iDentro]);
    $vigentes = Aviso::vigentesParaNegocio($negocioA);
    afirmar('Aviso desactivado deja de estar vigente', !tieneId($vigentes, $iDentro), $total, $fallas);

    echo "\n=== retirarDeCola() ===\n";
    // $iDentro: existe pero quedó inactivo -> debe salir.
    // $pVigente: existe y sigue activo -> NO debe salir.
    // 999999999: no existe -> debe salir (lo borró un admin).
    $retirar = Aviso::retirarDeCola([$iDentro, $pVigente, 999999999]);
    afirmar('Desactivado entra en "retirar"', in_array($iDentro, $retirar, true), $total, $fallas);
    afirmar('Activo NO entra en "retirar"', !in_array($pVigente, $retirar, true), $total, $fallas);
    afirmar('Id inexistente entra en "retirar"', in_array(999999999, $retirar, true), $total, $fallas);
    afirmar('retirarDeCola([]) no consulta nada y devuelve []', Aviso::retirarDeCola([]) === [], $total, $fallas);
} finally {
    $pdo->rollBack();
    echo "\n(todo lo de prueba se revirtió -- la base queda exactamente como estaba)\n";
}

echo "\n--- Resumen: " . ($total - $fallas) . "/$total pruebas sin novedad ---\n";
exit($fallas > 0 ? 1 : 0);
