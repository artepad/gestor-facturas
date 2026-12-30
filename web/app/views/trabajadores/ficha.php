<?php
/**
 * Vista de app/Controllers/TrabajadoresController::ficha().
 * Variables disponibles: $usuario, $id, $trabajador, $negociosIds,
 * $negociosTodos, $negociosAsignados, $jornadas, $jornada, $patrones,
 * $patron, $turnos, $turno, $turnosEliminados, $otrosTrabajadores,
 * $generarHasta, $resultadoGeneracion, $jornadaAbierta, $jornadasReales,
 * $calculoDesde, $calculoHasta, $calculo, $error, $mostrarFormJornada,
 * $mostrarFormPatron, $mostrarFormTurno, $diasLabel, $diasClaves, $tiposTurno.
 */

require_once dirname(__DIR__, 3) . '/lib/ui.php';

$tipoLabel = ['normal' => 'Normal', 'cambio_turno' => 'Cambio de turno', 'reemplazo' => 'Reemplazo', 'adicional' => 'Adicional'];
function badge_tipo_turno(string $tipo, array $tipoLabel): string
{
    $estilos = [
        'cambio_turno' => 'background:#eef1f4;color:#5f6b7a',
        'reemplazo' => 'background:#e0f2fe;color:#0369a1',
        'adicional' => 'background:#fdf0e3;color:#b35900',
    ];
    if (!isset($estilos[$tipo])) return e($tipoLabel[$tipo] ?? $tipo);
    return '<span class="mov-badge" style="' . $estilos[$tipo] . '">' . e($tipoLabel[$tipo] ?? $tipo) . '</span>';
}
/** Minutos -> "Hh MMm" legible (ej. 90 -> "1h 30m"; 0 -> "0h"). */
function horas_min(int $minutos): string
{
    $h = intdiv($minutos, 60);
    $m = $minutos % 60;
    return $m > 0 ? "{$h}h {$m}m" : "{$h}h";
}
$estadoDiaLabel = [
    'trabajado' => 'Trabajado', 'ausente' => 'Ausente (programado, sin marcación)',
    'jornada_incompleta' => 'Marcación incompleta', 'sin_turno_sin_marcar' => 'Sin turno ni marcación',
    'futuro' => 'Todavía no llega', 'en_curso' => 'Turno en curso',
];
?>
<?php cabecera_dashboard($usuario, 'trabajadores', $trabajador['usuario_nombre']); ?>

    <div class="contenido">
        <div class="cab-modulo modulo-celeste">
            <div class="cab-modulo-tit">
                <span class="modulo-badge"><?= icono('reloj') ?></span>
                <h2><?= e($trabajador['usuario_nombre']) ?></h2>
                <?php if (!$trabajador['activo']): ?><span class="badge-inactivo">Inactivo</span><?php endif; ?>
            </div>
            <div class="cab-modulo-der">
                <a class="btn gris" href="trabajador_form.php?id=<?= (int)$id ?>">Editar ficha</a>
                <a class="btn gris" href="trabajadores.php">Volver</a>
            </div>
        </div>

        <?php if ($error): ?><div class="aviso-flash flash-error"><?= e($error) ?></div><?php endif; ?>

        <div class="panel">
            <div class="modal-confirmar-datos" style="margin-bottom:0">
                <div><dt>Correo</dt><dd><?= e($trabajador['email']) ?></dd></div>
                <div><dt>Rol</dt><dd><?= e(\nombre_rol($trabajador['rol'])) ?></dd></div>
                <div><dt>RUT</dt><dd><?= e($trabajador['rut_legal'] ?: '—') ?></dd></div>
                <div><dt>Fecha de ingreso</dt><dd><?= $trabajador['fecha_ingreso'] ? \fecha_dmy($trabajador['fecha_ingreso']) : '—' ?></dd></div>
                <div><dt>Fecha de término</dt><dd><?= $trabajador['fecha_termino'] ? \fecha_dmy($trabajador['fecha_termino']) : '—' ?></dd></div>
                <div>
                    <dt>Negocios asignados</dt>
                    <dd>
                        <?php
                        $asignados = array_filter($negociosTodos, fn($n) => in_array((int)$n['id'], $negociosIds, true));
                        if (!$asignados): ?>—<?php else:
                            foreach ($asignados as $n) echo chip_negocio((int)$n['id'], $n['nombre'], false) . ' ';
                        endif; ?>
                        <span class="texto-tenue">
                            (se edita desde <a href="usuarios.php?editar=<?= (int)$trabajador['usuario_id'] ?>">Usuarios</a>)
                        </span>
                    </dd>
                </div>
            </div>
        </div>

        <div class="panel">
            <h2>Jornadas contractuales</h2>
            <p class="campo-ayuda">
                Cada fila es una vigencia distinta — nunca se edita una ya creada: una jornada nueva
                cierra automáticamente la anterior en la fecha de ayer.
            </p>
            <div class="tabla-wrap">
                <table class="tabla-jornadas">
                    <thead><tr>
                        <th>Vigente desde</th><th>Vigente hasta</th><th>Horas/sem.</th>
                        <th>Días</th><th>Horario</th><th>Creado por</th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$jornadas): ?>
                        <tr><td class="vacio" colspan="6">Sin jornada contractual todavía.</td></tr>
                    <?php else: foreach ($jornadas as $j): ?>
                        <tr>
                            <td><?= \fecha_dmy($j['vigente_desde']) ?></td>
                            <td><?= $j['vigente_hasta'] ? \fecha_dmy($j['vigente_hasta']) : '<span class="mov-badge mov-abono">Vigente</span>' ?></td>
                            <td><?= rtrim(rtrim(number_format((float)$j['horas_semanales'], 1, ',', '.'), '0'), ',') ?></td>
                            <td><?= \dias_laborales_resumen($j['dias_laborales']) ?></td>
                            <td><?= $j['hora_entrada'] ? substr($j['hora_entrada'], 0, 5) . '–' . substr($j['hora_salida'] ?: '', 0, 5) : '—' ?></td>
                            <td class="texto-tenue"><?= e($j['creado_por_nombre'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <details class="panel" style="margin-top:16px" <?= $mostrarFormJornada ? 'open' : '' ?>>
                <summary class="btn gris">Agregar nueva jornada contractual</summary>
                <form method="post" autocomplete="off" style="margin-top:14px">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="agregar_jornada">
                    <div class="campo">
                        <label>Vigente desde *</label>
                        <input type="date" name="vigente_desde" value="<?= e($jornada['vigente_desde']) ?>" required>
                    </div>
                    <div class="campo">
                        <label>Horas semanales *</label>
                        <input type="text" name="horas_semanales" inputmode="decimal" value="<?= e($jornada['horas_semanales']) ?>" required>
                    </div>
                    <div class="campo">
                        <label>Días laborales *</label>
                        <div class="lista-check">
                            <?php foreach ($diasClaves as $i => $clave): ?>
                                <label>
                                    <input type="checkbox" name="dias[]" value="<?= $clave ?>"
                                        <?= in_array($clave, $jornada['dias'], true) ? 'checked' : '' ?>>
                                    <span><?= e($diasLabel[$i]) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="campo-fila">
                        <div class="campo">
                            <label>Hora de entrada</label>
                            <input type="time" name="hora_entrada" value="<?= e($jornada['hora_entrada']) ?>">
                        </div>
                        <div class="campo">
                            <label>Hora de salida</label>
                            <input type="time" name="hora_salida" value="<?= e($jornada['hora_salida']) ?>">
                        </div>
                    </div>
                    <div class="campo">
                        <label>Notas (opcional)</label>
                        <textarea name="notas" rows="2"><?= e($jornada['notas']) ?></textarea>
                    </div>
                    <div class="form-acciones">
                        <button class="btn" type="submit">Guardar nueva jornada</button>
                    </div>
                </form>
            </details>
        </div>

        <div class="panel">
            <h2>Turnos recurrentes (patrones)</h2>
            <p class="campo-ayuda">
                Una regla general (ej. "todos los lunes 09:00-14:00" o "sábado alternado"). No es el
                turno real: para que aparezca en el calendario hay que generarlo más abajo, con
                "Generar turnos". Desactivar un patrón no borra los turnos que ya generó.
            </p>
            <div class="tabla-wrap">
                <table class="tabla-patrones">
                    <thead><tr>
                        <th>Día</th><th>Horario</th><th>Negocio</th><th>Alternancia</th>
                        <th>Vigente desde</th><th>Estado</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$patrones): ?>
                        <tr><td class="vacio" colspan="7">Sin patrones de turno todavía.</td></tr>
                    <?php else: foreach ($patrones as $p): ?>
                        <tr>
                            <td><?= e($diasLabel[$p['dia_semana'] - 1]) ?></td>
                            <td><?= substr($p['hora_inicio'], 0, 5) ?>–<?= substr($p['hora_fin'], 0, 5) ?></td>
                            <td><?= e($p['negocio_nombre']) ?></td>
                            <td>
                                <?php if ($p['alternancia'] === 'semanal'): ?>Todas las semanas
                                <?php else: ?>
                                    Semana <?= $p['alternancia'] === 'par' ? 'par' : 'impar' ?>
                                    <span class="texto-tenue">(desde <?= \fecha_dmy($p['semana_referencia']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td><?= \fecha_dmy($p['vigente_desde']) ?></td>
                            <td><?php if (!$p['activo']): ?><span class="badge-inactivo">Inactivo</span><?php else: ?>Activo<?php endif; ?></td>
                            <td>
                                <?php if ($p['activo']): ?>
                                <form method="post" onsubmit="return confirm('¿Desactivar este patrón? No borra los turnos ya generados.')">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="accion" value="desactivar_patron">
                                    <input type="hidden" name="patron_id" value="<?= (int)$p['id'] ?>">
                                    <button class="btn sm gris" type="submit">Desactivar</button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!$negociosAsignados): ?>
                <p class="campo-ayuda" style="margin-top:12px">
                    Este trabajador no tiene ningún negocio asignado todavía — se asigna desde
                    <a href="usuarios.php?editar=<?= (int)$trabajador['usuario_id'] ?>">Usuarios</a>.
                    Sin un negocio asignado no se pueden crear patrones ni turnos.
                </p>
            <?php else: ?>
            <details class="panel" style="margin-top:16px" <?= $mostrarFormPatron ? 'open' : '' ?>>
                <summary class="btn gris">+ Agregar patrón de turno</summary>
                <form method="post" autocomplete="off" style="margin-top:14px">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="crear_patron">
                    <div class="campo">
                        <label>Horario típico</label>
                        <select onchange="if(this.value){var p=this.value.split('-');document.getElementById('patronInicio').value=p[0];document.getElementById('patronFin').value=p[1];}">
                            <option value="">— Personalizado —</option>
                            <option value="09:00-14:00">Mañana (09:00–14:00)</option>
                            <option value="15:00-21:00">Tarde (15:00–21:00)</option>
                        </select>
                    </div>
                    <div class="campo-fila">
                        <div class="campo">
                            <label>Hora de inicio *</label>
                            <input type="time" id="patronInicio" name="hora_inicio" value="<?= e($patron['hora_inicio']) ?>" required>
                        </div>
                        <div class="campo">
                            <label>Hora de término *</label>
                            <input type="time" id="patronFin" name="hora_fin" value="<?= e($patron['hora_fin']) ?>" required>
                        </div>
                    </div>
                    <div class="campo">
                        <label>Día de la semana *</label>
                        <select name="dia_semana">
                            <?php foreach ($diasLabel as $i => $et): ?>
                                <option value="<?= $i + 1 ?>" <?= (string)($i + 1) === (string)$patron['dia_semana'] ? 'selected' : '' ?>><?= e($et) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Negocio *</label>
                        <select name="negocio_id">
                            <?php foreach ($negociosAsignados as $n): ?>
                                <option value="<?= (int)$n['id'] ?>" <?= (string)$n['id'] === (string)$patron['negocio_id'] ? 'selected' : '' ?>><?= e($n['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Alternancia</label>
                        <select name="alternancia" id="patronAlternancia" onchange="document.getElementById('patronSemanaRef').style.display=this.value==='semanal'?'none':''">
                            <option value="semanal" <?= $patron['alternancia'] === 'semanal' ? 'selected' : '' ?>>Todas las semanas</option>
                            <option value="par" <?= $patron['alternancia'] === 'par' ? 'selected' : '' ?>>Semana par (alternado)</option>
                            <option value="impar" <?= $patron['alternancia'] === 'impar' ? 'selected' : '' ?>>Semana impar (alternado)</option>
                        </select>
                    </div>
                    <div class="campo" id="patronSemanaRef" style="<?= $patron['alternancia'] === 'semanal' ? 'display:none' : '' ?>">
                        <label>Fecha del primer turno de la alternancia</label>
                        <input type="date" name="semana_referencia" value="<?= e($patron['semana_referencia']) ?>">
                        <p class="campo-ayuda">Debe caer en el mismo día de la semana elegido arriba — ej. el primer sábado que le toca trabajar.</p>
                    </div>
                    <div class="campo">
                        <label>Vigente desde *</label>
                        <input type="date" name="vigente_desde" value="<?= e($patron['vigente_desde']) ?>" required>
                    </div>
                    <div class="form-acciones">
                        <button class="btn" type="submit">Guardar patrón</button>
                    </div>
                </form>
            </details>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h2>Turnos programados (próximos 60 días)</h2>

            <form method="post" style="margin-bottom:16px;display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="generar_turnos">
                <div class="campo" style="margin-bottom:0">
                    <label>Generar turnos (desde los patrones activos) hasta</label>
                    <input type="date" name="generar_hasta" value="<?= e($generarHasta) ?>">
                </div>
                <button class="btn" type="submit">Generar turnos</button>
            </form>
            <?php if ($resultadoGeneracion): ?>
                <p class="campo-ayuda">
                    <?= (int)$resultadoGeneracion['generados'] ?> turno(s) nuevo(s) generado(s) desde
                    <?= (int)$resultadoGeneracion['patrones'] ?> patrón(es) activo(s)
                    (<?= (int)$resultadoGeneracion['omitidos_duplicado'] ?> ya existían,
                    <?= (int)$resultadoGeneracion['omitidos_superpuesto'] ?> omitidos por superponerse con otro turno,
                    <?= (int)($resultadoGeneracion['omitidos_cerrado'] ?? 0) ?> omitidos por período ya cerrado).
                </p>
            <?php endif; ?>

            <div class="tabla-wrap">
                <table class="tabla-turnos">
                    <thead><tr>
                        <th>Fecha</th><th>Horario</th><th>Negocio</th><th>Tipo</th><th>Reemplaza a</th><th>Motivo</th><th></th>
                    </tr></thead>
                    <tbody>
                    <?php if (!$turnos): ?>
                        <tr><td class="vacio" colspan="7">Sin turnos programados en los próximos 60 días.</td></tr>
                    <?php else: foreach ($turnos as $t): ?>
                        <tr>
                            <td><?= \fecha_dmy($t['fecha']) ?></td>
                            <td><?= substr($t['hora_inicio'], 0, 5) ?>–<?= substr($t['hora_fin'], 0, 5) ?></td>
                            <td><?= e($t['negocio_nombre']) ?></td>
                            <td><?= badge_tipo_turno($t['tipo'], $tipoLabel) ?></td>
                            <td><?= e($t['reemplazado_nombre'] ?: '—') ?></td>
                            <td class="texto-tenue"><?= e($t['motivo'] ?: '—') ?></td>
                            <td>
                                <form method="post" onsubmit="return confirm('¿Eliminar este turno programado?')">
                                    <?= campo_csrf() ?>
                                    <input type="hidden" name="accion" value="eliminar_turno">
                                    <input type="hidden" name="turno_id" value="<?= (int)$t['id'] ?>">
                                    <button class="btn sm gris" type="submit">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($negociosAsignados): ?>
            <details class="panel" style="margin-top:16px" <?= $mostrarFormTurno ? 'open' : '' ?>>
                <summary class="btn gris">+ Agregar turno manual / cambio / reemplazo</summary>
                <form method="post" autocomplete="off" style="margin-top:14px" id="formTurnoManual">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="crear_turno">
                    <div class="campo">
                        <label>Fecha *</label>
                        <input type="date" name="fecha" value="<?= e($turno['fecha']) ?>" required>
                    </div>
                    <div class="campo">
                        <label>Horario típico</label>
                        <select onchange="if(this.value){var p=this.value.split('-');document.getElementById('turnoInicio').value=p[0];document.getElementById('turnoFin').value=p[1];}">
                            <option value="">— Personalizado —</option>
                            <option value="09:00-14:00">Mañana (09:00–14:00)</option>
                            <option value="15:00-21:00">Tarde (15:00–21:00)</option>
                        </select>
                    </div>
                    <div class="campo-fila">
                        <div class="campo">
                            <label>Hora de inicio *</label>
                            <input type="time" id="turnoInicio" name="hora_inicio" value="<?= e($turno['hora_inicio']) ?>" required>
                        </div>
                        <div class="campo">
                            <label>Hora de término *</label>
                            <input type="time" id="turnoFin" name="hora_fin" value="<?= e($turno['hora_fin']) ?>" required>
                        </div>
                    </div>
                    <div class="campo">
                        <label>Negocio *</label>
                        <select name="negocio_id">
                            <?php foreach ($negociosAsignados as $n): ?>
                                <option value="<?= (int)$n['id'] ?>" <?= (string)$n['id'] === (string)$turno['negocio_id'] ? 'selected' : '' ?>><?= e($n['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo">
                        <label>Tipo *</label>
                        <select name="tipo" id="turnoTipo" onchange="document.getElementById('turnoReemplazoBox').style.display=(this.value==='reemplazo'||this.value==='cambio_turno')?'':'none'">
                            <?php foreach ($tiposTurno as $tt): ?>
                                <option value="<?= $tt ?>" <?= $turno['tipo'] === $tt ? 'selected' : '' ?>><?= e($tipoLabel[$tt]) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="campo" id="turnoReemplazoBox" style="<?= in_array($turno['tipo'], ['reemplazo', 'cambio_turno'], true) ? '' : 'display:none' ?>">
                        <label>Trabajador reemplazado</label>
                        <select name="trabajador_reemplazado_id">
                            <option value="">— Selecciona —</option>
                            <?php foreach ($otrosTrabajadores as $ot): ?>
                                <option value="<?= (int)$ot['id'] ?>" <?= (string)$ot['id'] === (string)$turno['trabajador_reemplazado_id'] ? 'selected' : '' ?>><?= e($ot['usuario_nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label style="margin-top:10px">Motivo</label>
                        <input type="text" name="motivo" value="<?= e($turno['motivo']) ?>" placeholder="Ej. licencia médica de Juan">
                    </div>
                    <div class="form-acciones">
                        <button class="btn" type="submit">Guardar turno</button>
                    </div>
                </form>
            </details>
            <?php endif; ?>

            <?php if ($turnosEliminados): ?>
            <details class="panel" style="margin-top:16px">
                <summary class="btn gris">Turnos eliminados (<?= count($turnosEliminados) ?>)</summary>
                <div class="tabla-wrap" style="margin-top:14px">
                    <table class="tabla-turnos">
                        <thead><tr>
                            <th>Fecha</th><th>Horario</th><th>Negocio</th><th>Tipo</th><th>Eliminado el</th><th></th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($turnosEliminados as $t): ?>
                            <tr>
                                <td><?= \fecha_dmy($t['fecha']) ?></td>
                                <td><?= substr($t['hora_inicio'], 0, 5) ?>–<?= substr($t['hora_fin'], 0, 5) ?></td>
                                <td><?= e($t['negocio_nombre']) ?></td>
                                <td><?= badge_tipo_turno($t['tipo'], $tipoLabel) ?></td>
                                <td class="texto-tenue"><?= e(substr($t['eliminado_en'], 0, 16)) ?></td>
                                <td>
                                    <form method="post">
                                        <?= campo_csrf() ?>
                                        <input type="hidden" name="accion" value="restaurar_turno">
                                        <input type="hidden" name="turno_id" value="<?= (int)$t['id'] ?>">
                                        <button class="btn sm gris" type="submit">Restaurar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h2>Jornada real (marcación de entrada/salida)</h2>
            <p class="campo-ayuda">Usa siempre la hora del servidor -- no se puede marcar una hora distinta a mano. El registro retroactivo de una jornada que se olvidó marcar queda para una etapa futura (correcciones, con aprobación).</p>

            <?php if ($jornadaAbierta): ?>
                <p>
                    <span class="mov-badge" style="background:#e6f4ea;color:#1e7e34">Jornada abierta</span>
                    desde <?= e(substr($jornadaAbierta['abierta_en'], 0, 16)) ?> en <?= e($jornadaAbierta['negocio_nombre']) ?>
                </p>
                <form method="post" style="display:inline">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="marcar_salida">
                    <button class="btn" type="submit">Marcar salida ahora</button>
                </form>
            <?php elseif ($negociosAsignados): ?>
                <form method="post" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
                    <?= campo_csrf() ?>
                    <input type="hidden" name="accion" value="marcar_entrada">
                    <div class="campo" style="margin-bottom:0">
                        <label>Negocio</label>
                        <select name="negocio_id">
                            <?php foreach ($negociosAsignados as $n): ?>
                                <option value="<?= (int)$n['id'] ?>"><?= e($n['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn" type="submit">Marcar entrada ahora</button>
                </form>
            <?php else: ?>
                <p class="campo-ayuda">Este trabajador no tiene ningún negocio asignado (se asigna desde Usuarios) -- no se puede marcar entrada.</p>
            <?php endif; ?>

            <div class="tabla-wrap" style="margin-top:16px">
                <table class="tabla-turnos">
                    <thead><tr><th>Entrada</th><th>Salida</th><th>Negocio</th><th>Estado</th></tr></thead>
                    <tbody>
                    <?php if (!$jornadasReales): ?>
                        <tr><td class="vacio" colspan="4">Sin marcaciones en los últimos 14 días.</td></tr>
                    <?php else: foreach ($jornadasReales as $j): ?>
                        <tr>
                            <td><?= e(substr($j['abierta_en'], 0, 16)) ?></td>
                            <td><?= $j['cerrada_en'] ? e(substr($j['cerrada_en'], 0, 16)) : '—' ?></td>
                            <td><?= e($j['negocio_nombre']) ?></td>
                            <td><?= $j['estado'] === 'abierta' ? '<span class="mov-badge" style="background:#e6f4ea;color:#1e7e34">Abierta</span>' : 'Cerrada' ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="panel">
            <h2>Cálculo de horas</h2>
            <form method="post" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap">
                <?= campo_csrf() ?>
                <input type="hidden" name="accion" value="calcular_horas">
                <div class="campo" style="margin-bottom:0">
                    <label>Desde</label>
                    <input type="date" name="calculo_desde" value="<?= e($calculoDesde) ?>">
                </div>
                <div class="campo" style="margin-bottom:0">
                    <label>Hasta</label>
                    <input type="date" name="calculo_hasta" value="<?= e($calculoHasta) ?>">
                </div>
                <button class="btn" type="submit">Calcular</button>
            </form>

            <?php if ($calculo): ?>
                <div class="ingresos-stats" style="margin-top:16px">
                    <div class="stat-card">
                        <span class="stat-tit">Lunes a viernes</span>
                        <span class="stat-val"><?= horas_min($calculo['totales']['semana']) ?></span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-tit">Fin de semana</span>
                        <span class="stat-val"><?= horas_min($calculo['totales']['fin_de_semana']) ?></span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-tit">Total trabajado</span>
                        <span class="stat-val"><?= horas_min($calculo['totales']['total']) ?></span>
                    </div>
                </div>
                <p class="campo-ayuda" style="margin-top:10px">
                    Normal: <?= horas_min($calculo['totales']['normal']) ?> ·
                    Cambio de turno: <?= horas_min($calculo['totales']['cambio_turno']) ?> ·
                    Reemplazo: <?= horas_min($calculo['totales']['reemplazo']) ?> ·
                    Adicional: <?= horas_min($calculo['totales']['adicional']) ?>
                </p>
                <div class="tabla-wrap" style="margin-top:12px">
                    <table class="tabla-turnos">
                        <thead><tr>
                            <th>Fecha</th><th>Normal</th><th>Cambio turno</th><th>Reemplazo</th><th>Adicional</th><th>Total</th><th>Estado</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($calculo['dias'] as $fecha => $d): ?>
                            <tr<?= $d['es_fin_de_semana'] ? ' style="background:#fafafa"' : '' ?>>
                                <td><?= \fecha_dmy($fecha) ?></td>
                                <td><?= $d['normal'] ? horas_min($d['normal']) : '—' ?></td>
                                <td><?= $d['cambio_turno'] ? horas_min($d['cambio_turno']) : '—' ?></td>
                                <td><?= $d['reemplazo'] ? horas_min($d['reemplazo']) : '—' ?></td>
                                <td><?= $d['adicional'] ? horas_min($d['adicional']) : '—' ?></td>
                                <td><strong><?= $d['total'] ? horas_min($d['total']) : '—' ?></strong></td>
                                <td class="texto-tenue"><?= e($estadoDiaLabel[$d['estado']] ?? $d['estado']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php pie_dashboard(); ?>
