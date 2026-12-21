# Módulo Asistencia — diseño y decisiones

Control de asistencia/jornadas/turnos/reemplazos de los trabajadores de
Minimark. **Herramienta de control interno y apoyo al contador** — no se
presenta como registro oficial ante la Dirección del Trabajo (eso exigiría
además un trámite de reporte periódico que no se construye aquí). Leer esto
antes de tocar cualquier parte del módulo (`app/Models/Trabajador.php`,
`AsistenciaCalculo.php`, `AsistenciaCierre.php`, `AsistenciaReporte.php`,
`app/Controllers/Trabajadores*`, `Asistencia*`, `MiAsistencia*`, y las tablas
`trabajadores`/`jornadas_contractuales`/`patrones_turno`/
`turnos_programados`/`jornadas_trabajador`/`correcciones_asistencia`/
`cierres_asistencia`/`cierre_asistencia_detalle` en `lib/esquema.sql`).

## Decisiones de fondo (vigentes desde la Fase 1)

- **`trabajador` (la ficha, tabla `trabajadores`) es siempre una extensión
  1 a 1 de un `usuario` ya existente** (nunca una identidad paralela) —
  evita duplicar login/PIN/negocios asignados. Siempre sobre una cuenta con
  rol `admin` o `vendedor` (`Trabajador::usuariosElegibles()`).
  **Actualización 2026-12-17**: existió además un *rol* `trabajador`
  (2026-12-12 a 2026-12-17, `lib/permisos.php`, solo el módulo
  `mi_asistencia`) pensado para personal sin acceso al POS — se retiró por
  decisión del dueño (ver `docs/CAMBIOS.md`). Hoy toda ficha de trabajador
  se arma sobre una cuenta `admin`/`vendedor` que ya tiene acceso al POS; el
  módulo Asistencia en sí no cambió para esos dos roles.
- **El PIN para marcar es el mismo que ya usa la Caja** (`usuarios.pin_hash`)
  — decisión explícita del dueño, no existe un PIN paralelo.
- **Tres tablas separadas, nunca fusionadas**: `jornadas_contractuales` (el
  contrato: horas semanales, días laborales, horario base), `turnos_programados`
  (el plan/calendario concreto) y `jornadas_trabajador` (la marcación real).
  Ninguna se calcula a partir de otra directamente.
- **Sin resumen diario persistente mientras el período está abierto**: los
  totales se calculan en vivo (`AsistenciaCalculo::calcularRango()`) a partir
  de `jornadas_trabajador` + `turnos_programados`. Solo al **cerrar** un
  período (Fase 7) se congela una fotografía real — mismo criterio que
  `cortes`/`corte_movimientos` al cerrar una caja.
- **No hay cálculo monetario** de remuneraciones ni recargos por hora extra —
  el módulo solo registra y clasifica minutos.
- **Jornada que cruza medianoche**: el motor parte el intervalo trabajado en
  tramos por día calendario antes de compararlo contra los turnos
  programados de cada día.
- **Concurrencia**: una sola jornada abierta a la vez por trabajador se
  garantiza a nivel de motor (columna generada `abierta_unica` +
  `UNIQUE KEY uq_jornada_abierta`, mismo patrón que `caja_sesiones`). Turnos
  superpuestos y doble cierre de mes se validan en el Modelo con
  `SELECT ... FOR UPDATE` (mismo patrón que `cerrar_caja()` en `lib/pos.php`).

## Fases 1-3 — Fichas, contratos y turnos

- `trabajadores` (1 a 1 con `usuarios`) + `jornadas_contractuales` (contrato
  vigente por fecha, versionado: nunca se edita una fila pasada, se cierra
  con `vigente_hasta` y se crea una nueva con `vigente_hasta = NULL`).
  `dias_laborales` es un `CHAR(7)` lun..dom, `'1'` = trabaja ese día.
- `patrones_turno` (reglas recurrentes, ej. "todos los lunes 15-21") +
  `turnos_programados` (el calendario concreto que el generador materializa
  a partir de un patrón, o que un admin crea a mano — normal, cambio_turno,
  reemplazo o adicional). Un reemplazo son **dos filas**: la propia del que
  cubre + la del trabajador cubierto (`trabajador_reemplazado_id`).
  Soft-delete (`eliminado_en`): un turno eliminado sigue bloqueando su
  `(patron_id, fecha)` para que "Generar turnos" no lo recree solo; un admin
  puede restaurarlo.
- `App\Controllers\TrabajadoresController` (`trabajadores.php`,
  `trabajador_form.php`, `trabajador.php`) es la puerta de entrada a todo
  esto — **solo admin** (permiso `asistencia`).

## Fase 4 — Motor de cálculo (`AsistenciaCalculo`)

`AsistenciaCalculo::calcularRango($trabajadorId, $desde, $hasta, ?$negocioId)`
es el **único** lugar que calcula horas trabajadas — todo lo demás
(planilla, Mi asistencia, Reportes, Cierre) lo reutiliza, nunca lo duplica.
Solo lee `jornadas_trabajador` + `turnos_programados`; nunca escribe nada ni
toca `caja_sesiones`/`caja_movimientos` (los dos mundos quedan
completamente independientes). Devuelve, día por día: minutos normal/
cambio_turno/reemplazo/adicional, estado (`trabajado`/`ausente`/
`jornada_incompleta`/`sin_turno_sin_marcar`/`futuro`/`en_curso`), entrada/
salida representativas, y si ese día de semana es "contractual" (ver Fase 7
más abajo) — más los totales agregados del rango (lunes-viernes, fin de
semana, total).

`AsistenciaCalculo::agruparPorSemana(array $dias, string $vistaDias = 'todos')`
agrupa esos días en semanas ISO (lunes-domingo) con subtotales, filtrando
por modalidad: `'todos'` | `'semana'` (solo lunes a viernes) | `'finde'`
(solo fines de semana) | `'contractual'` (solo días que el contrato vigente
de ese trabajador marca como laborales — Fase 7). Lo comparten la planilla
(Fase 5), Mi asistencia (Fase 6) y los Reportes (Fase 7).

**Colación eliminada (Fase 6, 2026-12-12, a pedido del dueño)**: el motor
dejó de leer/descontar `jornadas_contractuales.colacion_minutos` por
completo. Las horas trabajadas salen únicamente de las marcaciones reales
(entrada/salida), tantas como la trabajadora haya registrado ese día — un
quiebre real entre dos marcaciones (ej. para almorzar) ya queda fuera del
total por construcción, sin ninguna resta contractual aparte. La columna
`colacion_minutos` sigue existiendo en el esquema (no se eliminó, para no
destruir datos históricos) pero ningún código la lee ni la escribe ya.

## Fase 5 — Planilla (`AsistenciaPlanillaController`, solo admin)

`asistencia_planilla.php`: planilla mensual de un trabajador (filtros por
trabajador/negocio/período o rango, agrupada por semana con subtotales) +
registro manual rápido de una jornada que no se marcó en su momento
(`Trabajador::registrarJornadaManual()`).

## Fase 6 — Marcación y "Mi asistencia"

- **PIN + dispositivo autorizado**: `AsistenciaApiController`
  (`asistencia_api.php`, JSON, no extiende `BaseController`) nunca exige
  caja abierta. `accion=marcar` exige el PIN (`usuarios.pin_hash`) y un
  dispositivo autorizado (`dispositivos_autorizados` — token visible una
  sola vez al crearlo, solo se guarda su hash SHA-256; revocar nunca borra
  la fila, marca `revocado_en`). El negocio de una entrada nueva sale
  siempre del dispositivo validado, nunca del navegador.
- **Revocar un dispositivo no impide cerrar una jornada ya abierta**:
  `Trabajador::marcarSalida()` no exige que el dispositivo que cierra sea el
  mismo que abrió — una trabajadora puede finalizar su jornada desde
  cualquier otro dispositivo autorizado del mismo negocio si el original fue
  revocado mientras trabajaba (verificado con prueba directa, 2026-12-12).
- **"Mi asistencia"** (`MiAsistenciaController`, `mi_asistencia.php`, permiso
  `mi_asistencia` — hoy `admin`/`vendedor`, el rol `trabajador` que existía
  en esta fecha se retiró el 2026-12-17, ver `docs/CAMBIOS.md`): solo
  lectura + marcación, siempre del trabajador de la sesión actual, sin
  selector. Reusa `AsistenciaCalculo` y el mismo widget de marcación
  (`app/views/partials/asistencia_marcar.php`) que el botón "Asistencia" del POS
  y de Caja. **Nota (2026-12-17)**: entre el 2026-12-15 y el 2026-12-17 esta
  pantalla quedó temporalmente sin el widget de marcación (una
  reorganización de "Mi asistencia" lo sacó, asumiendo que todo el que
  tenía `mi_asistencia` también tenía acceso al POS — dejó de ser cierto
  en cuanto existió el rol `trabajador`); se restauró el mismo día que se
  retiró ese rol, con un botón "Registrar asistencia" que abre el mismo
  widget en un modal — ver `web/CLAUDE.md` → «Módulo Asistencia».
- **Botón "Asistencia" en el POS/Caja** (2026-12-12): vive en la barra de
  acciones (`.pos-acciones`/`.caja-acciones`), junto a "Consultar precios"/
  "Solicitar productos" (antes vivía en el menú Opciones). El modal se abre
  por delegación de eventos en `document` (el botón vive en el HTML después
  del `<script>` que lo conecta) — un `getElementById` directo ahí fallaría
  silenciosamente.

## Fase 7 (2026-12-12) — Reportes PDF/Excel y cierre mensual

**Alcance**: informes individuales por trabajador y generales por negocio,
en 4 modalidades (todos los días / lunes a viernes / fines de semana / días
contractuales), con PDF para imprimir y Excel con valores numéricos; cierre
mensual por negocio o general, exclusivo de administrador, que protege el
período cerrado y deja copia histórica reproducible. **Sin remuneraciones ni
horas extra en pesos — solo horas. Sin colación (no se reincorpora).**

### Reportes (`AsistenciaReporte`, `AsistenciaReportesController`)

- `AsistenciaReporte::diasDeTrabajador($trabajadorId, $desde, $hasta, ?$negocioId)`
  llama a `AsistenciaCalculo::calcularRango()` y **superpone** el snapshot
  congelado (`cierre_asistencia_detalle`) para los días que ya quedaron
  dentro de un cierre cuyo alcance (`negocio_id`, con `NULL` incluido) sea
  **exactamente** el mismo que pide el reporte — un cierre específico de un
  negocio nunca sobrescribe un reporte que pide "todos los negocios" ni
  viceversa, para no mezclar horas de un negocio todavía abierto con un
  snapshot que no las incluye. Así el informe es reproducible para lo ya
  cerrado y sigue reflejando contratos/turnos vigentes para lo que no se ha
  cerrado — sin tener que recalcular todo el histórico cada vez.
- `AsistenciaReporte::porNegocio($negocioId, $desde, $hasta, $vistaDias)`
  arma el desglose completo de cada trabajador asignado a ese negocio
  (mismo criterio de asignación que usa el cierre,
  `AsistenciaCierre::trabajadoresRelevantes()`, pública para que los dos
  Modelos compartan exactamente el mismo criterio).
- **Acceso compartido, revalidado en cada método del Controlador** (nunca
  solo en la vista): con el permiso `asistencia` (admin) se puede pedir el
  informe de cualquier trabajador o "general por negocio"; con solo
  `mi_asistencia` (vendedor/trabajador), el tipo queda forzado a
  `individual` y el `trabajador_id`/`negocio_id` del propio usuario —
  cualquier `trabajador_id`/`tipo=negocio` que llegue en la URL se ignora.
  Probado con `curl` simulando una vendedora pidiendo el informe general de
  un negocio o el de otro `trabajador_id`: siempre devuelve su propio
  informe individual, nunca el ajeno.
- **"PDF" sigue el mismo patrón que el resto del sitio**
  (`etiquetas_imprimir.php`, `ofertas_imprimir.php`, `estado_cuenta_imprimir.php`):
  una página "desnuda" (`asistencia_reporte_imprimir.php`, vistas
  `asistencia_reportes/imprimir_individual.php`/`imprimir_negocio.php`)
  lista para `Ctrl+P` / Guardar como PDF del propio navegador — no se
  introduce ninguna librería de generación de PDF.
- **Excel nativo** (`lib/asistencia_excel.php::generar_excel_asistencia()`),
  mismo criterio ya probado en `lib/productos.php::generar_excel_productos()`:
  `ZipArchive` + XML a mano, sin Composer/PhpSpreadsheet. Generalizado a
  filas con un "estilo" (`normal`/`encabezado`/`destacado`) porque el
  reporte intercala secciones por trabajador, encabezados de columna y
  subtotales/totales — a diferencia del catálogo de productos, que es una
  tabla plana. Las horas se exportan en **decimal** (ej. `1.5`), no como
  texto "1:30", para que el contador pueda sumarlas directo en Excel.

### Cierre mensual (`AsistenciaCierre`, `AsistenciaCierreController`)

- **Exclusivo de administrador** (permiso `asistencia`). Por negocio
  puntual o **general** (todos los negocios a la vez, `negocio_id = NULL`
  en `cierres_asistencia`).
- **Reglas de unicidad**: un negocio puntual no puede cerrarse dos veces el
  mismo `(año,mes)` — lo impide la `UNIQUE KEY uq_cierre_periodo` a nivel de
  motor. Un cierre **general** cubre todos los negocios de una vez y no
  convive con ningún otro cierre (específico o general) de ese mismo mes —
  esto el `UNIQUE` no lo garantiza solo (MySQL permite varias filas con
  `negocio_id NULL`), así que `AsistenciaCierre::cerrarGeneral()` toma un
  `SELECT ... FOR UPDATE` sobre el rango `(año,mes)` antes de insertar (gap
  lock de InnoDB) para que dos clics simultáneos de "Cierre general" no
  generen dos filas.
- **`AsistenciaCierre::periodoCerrado(int $negocioId, string $fecha): bool`**
  es el guardia que usan `Trabajador::marcarEntrada()`, `marcarSalida()`,
  `registrarJornadaManual()`, `crearTurnoManual()`, `eliminarTurno()` y
  `restaurarTurno()` para rechazar cualquier escritura dentro de un mes ya
  cerrado para ese negocio (o cubierto por un cierre general).
  `generarTurnos()` no necesita el guardia porque solo genera hacia adelante
  desde "hoy", nunca retroactivamente dentro de un período ya cerrado.
- **`AsistenciaCierre::resumen(?$negocioId, $anio, $mes)`**: lo que ve el
  admin antes de confirmar — totales por trabajador y generales,
  `jornadas_incompletas` (marcaciones sin salida) e `incidencias_pendientes`
  (solicitudes de corrección pendientes — tabla `correcciones_asistencia`,
  Fase 8) dentro del período. **Cualquiera de las dos bloquea el cierre.**
- **`cerrarNegocio()`/`cerrarGeneral()`** validan de nuevo adentro de la
  transacción (nunca confían en lo que ya mostró el resumen), insertan la
  fila en `cierres_asistencia` y llaman a `congelarDetalle()`, que guarda en
  `cierre_asistencia_detalle` una fila por trabajador relevante y por día
  del período (minutos por tipo, estado, entrada/salida representativas, y
  si ese día era "contractual") — usando `AsistenciaCalculo::calcularRango()`
  una sola vez por trabajador, nunca recalculando día por día.
- **Auditoría**: cada cierre (negocio o general) deja una fila en
  `auditoria` (módulo `asistencia`, acción `cerrar_asistencia`,
  `referencia_tipo='cierre_asistencia'`) con el período y el alcance.
- **Vista** (`asistencia_cierre/index.php`): filtro negocio/período, tabla
  de resumen con subtotales y total, bloqueo visible con el detalle exacto
  si hay jornadas incompletas o incidencias pendientes, y — solo si no hay
  ningún bloqueo — un formulario de confirmación que exige escribir
  "CERRAR" (mismo criterio de fricción deliberada que "Vaciar catálogo" en
  Productos) antes de habilitar el botón. Al pie, el historial de cierres ya
  hechos con acceso directo a sus informes.

### Días contractuales (modalidad nueva de filtro)

`AsistenciaCalculo::diasContractualesPorFecha()` marca, para cada fecha del
rango, si ese día de semana es laboral según el contrato vigente de ese
trabajador en esa fecha (`jornadas_contractuales.dias_laborales`) —
independiente de si existe o no un turno programado ese día. Es solo un
**filtro adicional** para `agruparPorSemana()` (como `'semana'`/`'finde'`),
nunca una redefinición de "ausente" ni de ninguna otra regla de negocio ya
existente.

### Decisión de diseño sin confirmación explícita del dueño (marcada para revisión)

Un **cierre general** congela, para cada trabajador de la ficha, un único
snapshot combinado de **todos** sus negocios juntos
(`AsistenciaCalculo::calcularRango($trabajadorId, $desde, $hasta, null)`,
sin filtrar por negocio) — no un snapshot separado por negocio bajo un
mismo cierre general. Es la lectura más simple de "cierre general de todos
los negocios a la vez", pero no se confirmó explícitamente con el dueño; si
en la práctica hiciera falta un desglose por negocio incluso dentro de un
cierre general, este es el punto exacto del código a ajustar
(`AsistenciaCierre::cerrarGeneral()`/`congelarDetalle()`).

## Fase 8 (2026-12-13) — Correcciones de asistencia, auditoría y pruebas finales

**Alcance**: una trabajadora puede pedir, desde "Mi asistencia", que se
corrija una marcación suya o que se agregue una que se le olvidó marcar; un
administrador la aprueba o la rechaza. **Dos tipos de solicitud, de los seis
que el esquema permite** (`correcciones_asistencia.tipo_solicitud`):
`ajuste_hora` (corrige la hora de entrada/salida de una jornada real ya
cerrada ese día) y `agregar_jornada` (el día no tiene ninguna marcación —
"se me olvidó marcar"). Los otros cuatro (`ausencia_justificada`/`permiso`/
`vacaciones`/`licencia_medica`) quedan fuera a propósito — no los pidió el
dueño. **Sin colación ni cálculo de remuneraciones, igual que el resto del
módulo.**

### Modelo (`App\Models\AsistenciaCorreccion`)

- **La marcación original nunca se toca.** `crear()`/`aprobar()`/`rechazar()`
  solo escriben en `correcciones_asistencia` — jamás un `UPDATE`/`INSERT` en
  `jornadas_trabajador`. Verificado con prueba directa: tras aprobar un
  `ajuste_hora`, la fila original de `jornadas_trabajador` sigue con su
  `cerrada_en` de siempre; tras aprobar un `agregar_jornada`, no se inserta
  ninguna fila nueva ahí.
- **El cálculo solo cambia al aprobar** (`AsistenciaCalculo::calcularRango()`,
  ver más abajo) — mientras está `pendiente` o si queda `rechazada`, el
  cálculo es exactamente el mismo que si la solicitud no existiera.
- **Sin autoaprobación**: `resolver()` (compartido por `aprobar()`/
  `rechazar()`) rechaza con `RuntimeException` si `revisado_por ===
  solicitado_por`, sea cual sea la acción.
- **Períodos cerrados, protegidos dos veces**: `crear()` rechaza una
  solicitud nueva si `AsistenciaCierre::periodoCerrado()` ya cubre esa fecha
  para ese negocio; `resolver()` **vuelve a revisarlo** al aprobar/rechazar
  (una solicitud pendiente de antes de un cierre no se puede aprobar
  después, para no desalinear el snapshot ya congelado).
- **Superposición re-validada al aprobar** (`validarSinSuperposicion()`): si
  entre que se pidió la corrección y se revisó apareció una marcación real
  que se cruza con el horario propuesto, se rechaza — mismo criterio que
  `Trabajador::registrarJornadaManual()`.
- **"La última aprobada gana" por jornada (o por fecha, en `agregar_jornada`)**:
  resuelto en PHP iterando en orden de `id` y dejando que una fila posterior
  pise a una anterior en un arreglo asociativo — no hace falta SQL
  correlacionado para esto.

### Integración con el cálculo (`AsistenciaCalculo::calcularRango()`)

Las correcciones **aprobadas** se superponen justo antes de partir las
jornadas por día — nunca tocan `jornadas_trabajador`, así que es el único
lugar donde una corrección aprobada cambia un cálculo, y automáticamente
también en todo lo que reusa este motor (planilla, Mi asistencia, Reportes,
Cierre) sin tocar el código de esas pantallas.

### Pantallas

- **"Mi asistencia"** (`MiAsistenciaController`/`mi_asistencia.php`): un
  panel nuevo "Mis solicitudes de corrección" (propio historial) + un modal
  para pedir una (fecha, hora de entrada/salida correctas, motivo
  obligatorio). El tipo (`ajuste_hora` vs `agregar_jornada`) lo decide el
  servidor solo, mirando si ya existe una jornada real cerrada ese día —
  nunca lo manda el navegador. El negocio también: si hay jornada existente,
  se hereda de ahí (nunca del formulario); si no, se valida contra los
  negocios propios del usuario.
- **"Correcciones de asistencia"** (`AsistenciaCorreccionController`/
  `asistencia_correcciones.php`, **solo admin**, permiso `asistencia`):
  filtro por negocio/estado, tabla de solicitudes con botones
  Aprobar/Rechazar (modal con comentario opcional) para las pendientes.

### Auditoría

`solicitar_correccion_asistencia` (con `negocio_id` resuelto, no `NULL` —
corregido en esta misma fase: la primera versión omitía el negocio en este
evento puntual, ya solucionado), `aprobar_correccion_asistencia` y
`rechazar_correccion_asistencia`, los tres con el comentario de revisión
cuando corresponde. Confirmado con una consulta directa a `auditoria` que
las filas quedan con `modulo`/`accion`/`negocio_id` correctos, no solo por
inspección del código.

### Hallazgo de esta fase: generación de turnos recurrentes contra un período cerrado

`Trabajador::generarTurnos()` nunca tuvo el guardia de `periodoCerrado()`
(a propósito, según el diseño original: "solo genera hacia adelante desde
hoy, nunca retroactivo") — pero nada impide que un admin cierre el **mes
que todavía está en curso** (`AsistenciaCierre::resumen()`/`cerrarNegocio()`
no lo bloquean), y en ese caso "Generar turnos" sí podía insertar turnos
programados dentro de un período ya cerrado, sin ningún aviso. Corregido:
cada fecha candidata ahora se revisa contra `AsistenciaCierre::periodoCerrado()`
antes de insertar — se omite (nunca interrumpe el resto del lote) y se
cuenta en un nuevo contador `omitidos_cerrado`, mostrado en pantalla junto a
los otros dos (`omitidos_duplicado`/`omitidos_superpuesto`) y auditado igual
que ellos. Verificado con prueba directa: cerrar el mes en curso y generar
turnos para esa misma fecha da `generados=0`, todo cae en
`omitidos_cerrado`, y no queda ninguna fila real en `turnos_programados`.

### Auditoría de permisos (checklist del dueño, Fase 8)

- **Los tres roles de Asistencia, probados con sesiones HTTP reales**: una
  sesión `vendedor` recibe 302 en `asistencia_correcciones.php` (GET y POST
  directo al resolver); una sesión `admin` entra con 200. Una cuenta
  `rol='trabajador'` real (creada y probada por HTTP, luego eliminada)
  llega con 200 **únicamente** a `mi_asistencia.php` y `asistencia_reportes.php`
  (ambas ya restringidas por el propio Controlador a su ficha, ignorando
  cualquier `trabajador_id`/`negocio_id`/`tipo=negocio` que mande el
  navegador) y con 302 a todo lo demás: `trabajadores.php`,
  `asistencia_planilla.php`, `asistencia_cierre.php`,
  `asistencia_correcciones.php`, y módulos fuera de Asistencia como
  `pos.php`/`gastos.php`/`usuarios.php`/`negocios.php`/`panel_facturas.php`/
  `configuracion.php`.
- **PIN y dispositivo autorizado** (`AsistenciaApiController`/
  `DispositivoAutorizado`): re-confirmado con prueba directa (no solo
  lectura de código) — PIN correcto/incorrecto se distingue bien; un token
  de dispositivo inexistente se rechaza; uno revocado deja de validar
  aunque el string sea el mismo; reactivado, vuelve a servir. El negocio de
  una marcación siempre sale del dispositivo validado en el servidor, nunca
  de un campo que mande el navegador.
- **Períodos cerrados, por negocio y generales**: el caso por negocio se
  re-confirmó con la prueba de correcciones de esta fase (crear y aprobar
  ambos rechazados contra un período cerrado). El caso **general**
  (`negocio_id = NULL`, cubre todos los negocios a la vez) ya estaba cubierto
  desde la Fase 7 por `AsistenciaCierre::periodoCerrado()`, que no distingue
  cómo se originó el cierre — el mismo guardia sirve para los dos casos sin
  código adicional.

### Prueba integral de punta a punta

Se corrió un único escenario continuo (creado y limpiado en una corrida,
sin tocar datos reales): **creación del trabajador → jornada contractual →
programación de turnos → marcación de asistencia → reemplazo → planilla
mensual (motor compartido) → solicitud de corrección → aprobación →
reportes (individual y por negocio) → cierre mensual**, con el reporte
posterior al cierre leyendo el valor correcto desde el snapshot congelado.
16/16 verificaciones automáticas pasaron. Verificación visual manual en el
navegador (escritorio y 375px/mobile): paneles, modales y tablas nuevas se
ven y funcionan correctamente en ambos tamaños — se encontró y corrigió un
ícono con tamaño incorrecto en el encabezado de "Mis solicitudes de
corrección" (le faltaba la clase `panel-titulo` que normalmente acota el
tamaño del ícono SVG). **Los tres temas del POS (Clásico/Oscuro/Alta
visibilidad) no aplican a ninguna pantalla de este módulo** — `pos-temas.css`
se carga solo desde `pos.php`/`caja.php` (ver su propio comentario de
cabecera), así que no hay ninguna intersección real que verificar ahí; el
único punto de contacto real, el widget compartido de marcar
entrada/salida (`app/views/partials/asistencia_marcar.php`, embebido también en
`pos.php`), no se tocó en esta fase.
