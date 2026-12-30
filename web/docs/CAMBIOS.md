# Historial de cambios importantes

Bitácora de hitos, no un changelog línea por línea — el detalle técnico de
cada uno vive en `web/CLAUDE.md` (buscar la fecha) o en `docs/bitacora-migracion.md`
para la migración a capas. El historial exacto de código es el de `git log`;
las versiones estables quedan marcadas con un **tag** de git (`git tag`,
`vX.Y.Z` desde la 1.0.0; antes, `respaldo-AAAA-MM-DD` o `go-live-AAAA-MM-DD`) — ver la
lista real con `git tag -l`. Una entrada que dice «solo local, sin commit» describe el día en que
se escribió: todo lo anterior a cada versión quedó incluido en ella.

Este documento se arma retroactivamente el 2026-12-17 (auditoría de
documentación, ver esa entrada al final) a partir de las fechas que ya
estaban registradas en `web/CLAUDE.md`. De acá en adelante, agregar una línea
nueva cuando se cierre algo importante es más barato que reconstruirlo después.

- **2026-11-08/09** — Migración completa a arquitectura en capas (Router →
  Controlador → Modelo → Vista), 19 fases. Se borran los ~45 "archivos
  puente" y los scripts de un solo uso (`setup.php`, `crear_admin.php`, etc.
  — hallazgo H5 de la auditoría original). `ventas` se habilita para
  vendedoras (el POS queda en producción real).
- **2026-11-12** — Carga de facturas 100% directa en la web (botón "Agregar
  factura" + lectura de cabecera con IA, `FacturaIaController`).
- **2026-11-14** — Se retira el flujo de correos/IMAP de Eleventa en Ingresos
  (`lib/eleventa.php` se elimina; `registrar_corte()` pasa a `lib/pos.php`).
  Se retira el módulo de Recaudación de convenios (no se usaba). Nace
  `gastos_registrar` (vendedoras pueden registrar un gasto suelto).
- **2026-11-17 a 2026-12-02** — Módulo Productos: Unificar catálogos (compara
  dos Excel antes de fusionar), exportación en formato propio (ya no
  Eleventa), importación de Excel con vista previa (ya no aplica directo).
- **2026-11-22 a 2026-11-30** — Módulo Proveedores: relación producto↔proveedor,
  portal externo de representantes (rol `representante`), migración
  "Departamento" → Proveedores (corrección de un error de años), activar/
  desactivar representantes y proveedores, cambio de contraseña propio,
  separación de Proveedores fuera de Compras.
- **2026-12-06/07** — Módulos Avisos (recordatorios al POS) y Reposición de
  productos entre sucursales (reemplaza WhatsApp entre locales), ambos
  nuevos desde cero.
- **2026-12-10** — Se retira por completo la sincronización por tokens/PCs
  con la app de escritorio (`api/facturas.php`, tablas `maquinas`/`sync_log`)
  — la web ya no depende de la app de Python para nada. Nace el módulo
  Configuración (IA con clave cifrada AES-256-GCM, respaldos de BD en PHP
  puro, auditoría visor). Auditoría extendida a Gastos/Negocios/Usuarios/
  Facturas-IA/Precios FV.
- **2026-12-11/12** — Integración Salidas de Caja (POS) ↔ Gastos (un retiro
  de caja puede generar un gasto vinculado, con idempotencia real vía
  `UNIQUE` en BD). Color propio por negocio. Primera fase del módulo
  Asistencia (control de jornadas/turnos).
- **2026-12-13** — Módulo Asistencia completo (fichas, jornadas contractuales,
  turnos programados, marcación con PIN + dispositivo autorizado, reportes,
  cierre mensual, correcciones aprobables). Ver `docs/ASISTENCIA_DISENO.md`.
- **2026-12-15** — Rediseño del Home de vendedor en 4 fases (estadísticas
  propias, gráfico de evolución, récords/reconocimientos, meta mensual).
  Módulo Gastos de solo consulta para vendedoras (acotado a lo propio).
- **2026-12-16/17** — Etapa 2 de la migración de dominio: instalación limpia
  en `app.minimark.cl` (subdominio + BD nueva + esquema corregido —
  encontrado y resuelto un error real de MySQL 8 sobre columnas `GENERATED`,
  ver `web/CLAUDE.md` → tabla `caja_sesiones`). Primer administrador creado,
  sitio verificado funcionando. `admin.minimark.cl` sigue siendo la
  producción real hasta completar la carga de negocios (Etapa 4, pendiente).
- **2026-12-17** — Auditoría de documentación: conteo real de tablas (55,
  antes no había un inventario exhaustivo — ver `web/CLAUDE.md` → «Modelo de
  datos»), corrección del árbol de archivos desactualizado (Controladores/
  Modelos/vistas de módulos agregados después de la migración original no
  figuraban ahí) y de la sección «Roles y permisos» (solo describía 2 de los
  4 roles reales). Nacen `docs/SEGURIDAD.md` (índice de mecanismos de
  seguridad) y este archivo. Primer respaldo etiquetado en git de esta
  revisión de documentación. Nace también la sección «Reglas de desarrollo
  obligatorias» en `web/CLAUDE.md`: documentación/BD/seguridad al día,
  `CAMBIOS.md` siempre actualizado y respaldo en GitHub solo con
  autorización previa, para todas las sesiones futuras.
- **2026-12-17 (mismo día)** — Se elimina por completo el **rol**
  `trabajador` (decisión de negocio del dueño: no se ajustaba a las
  necesidades reales de sus locales — no fue una falla técnica). Quitado de
  `lib/permisos.php` (`PERMISOS`/`ROLES`), de `Trabajador::usuariosElegibles()`
  y de los textos de ayuda de `trabajador_form.php`. **El módulo Asistencia
  no se tocó**: sigue funcionando igual para `admin`/`vendedor` — toda
  ficha de trabajador se arma sobre una de esas dos cuentas, que ya existe.
  Ningún cambio de esquema (el rol nunca vivió en una columna/tabla — una
  instalación limpia desde cero con `lib/esquema.sql` + `migrar.php` ya
  queda correcta sin pasos extra). De paso, `UsuariosController::index()`
  pasa de **degradar en silencio** un rol desconocido a `vendedor`, a
  **rechazarlo** con un error claro — cambio de seguridad pedido junto con
  la eliminación del rol, no específico de `trabajador`.
- **2026-12-17 (mismo día, tercera ronda)** — `mi_asistencia.php` gana un
  botón **"Registrar asistencia"** que marca entrada/salida reutilizando
  tal cual el mismo widget/modal que ya usa `caja.php` (cero Modelo/
  Controlador/esquema tocado) — decisión del dueño de recuperar esa
  funcionalidad ahí, sin tocar cómo funciona hoy dentro de Caja/POS. De
  paso se recoloreó el módulo Asistencia de morado a **celeste** (7
  archivos + 2 clases CSS nuevas, `.modulo-celeste`/`.btn-pastilla-celeste`
  — sin tocar las clases moradas compartidas con Fiados/Usuarios).
  Verificado con `curl` concurrente que dos marcaciones casi simultáneas
  nunca duplican una jornada (protección ya existente a nivel de BD/
  Modelo, no una pieza nueva), y en el navegador que los filtros de la URL
  sobreviven a la recarga automática tras marcar. Detalle completo en
  `web/CLAUDE.md` → «Módulo Asistencia» → "Marcar asistencia también desde
  'Mi asistencia'".
- **2026-12-17 (mismo día, cuarta ronda)** — Menú lateral de vendedora:
  "Herramientas" pasa al final (después de "Asistencia") y aparece un
  indicador verde/gris junto al nombre, al pie del menú, con el estado
  real de la jornada laboral — solo para la cuenta vendedora, el menú de
  administrador no cambió. Reusa el mismo componente visual del punto y
  las mismas dos consultas que ya usaba `caja.php` para este dato; se
  actualiza solo con la recarga automática que ya dispara marcar desde el
  POS o desde "Mi asistencia" — sin agregar ningún sondeo periódico nuevo.
  Compatible con el menú plegado (punto sobre el avatar) y con móvil.
  Detalle en `web/CLAUDE.md` → «Módulo Asistencia» → "Menú lateral de
  vendedora: reordenado + indicador de asistencia".
- **2026-12-17 (mismo día, quinta ronda)** — Unificación visual del módulo
  Productos: `proveedores/index.php` (el directorio) ganó el encabezado
  estándar que le faltaba (ícono + línea de color — antes usaba un patrón
  viejo sin ninguno de los dos), igual que otras 4 pantallas del Catálogo
  con el mismo problema (`productos/panel.php`, `unificar.php`,
  `importar_revision.php`, `unificar_revision.php`). Además, **todo el
  módulo (Catálogo, Proveedores, Inventario, Solicitar) pasó de turquesa a
  verde** — el mismo verde que ya identifica a Ventas/Caja —, cambiando
  solo las vistas de esos 4 apartados, nunca la clase de color compartida
  (Compras/Promociones/Migración de Departamentos/Etiquetas la siguen
  usando, sin cambios). Cero cambios de permisos, rutas o base de datos.
  Detalle completo en `web/CLAUDE.md` → «Unificación visual del módulo
  Productos + recoloreo a verde».
- **2026-12-17 (mismo día, sexta ronda)** — Menú Administración: "Asistencia"
  se movió justo encima de "Configuración" (orden final: Negocios,
  Usuarios, Avisos, Asistencia, Configuración). Cambio de orden puro en
  `lib/ui.php`, sin tocar íconos/submenús/permisos; solo afecta al menú de
  `admin` — el de vendedor no se tocó. Detalle en `web/CLAUDE.md` →
  «Menú Administración: "Asistencia" reordenado».
- **2026-12-17 (mismo día, séptima ronda)** — Rediseño del Home de
  administrador al mismo nivel visual que el Home de vendedor: saludo
  dinámico, filtros de negocio/período, 4 tarjetas con fondo degradado
  (Balance cambia de color si el balance es negativo), 2 gráficos
  (evolución de ventas y resumen financiero, reusando `grafico_ventas.js`
  tal cual — cero librerías nuevas), "Estado por negocio" con tickets/
  ticket promedio/mini-gráfica, una sección nueva "Personal y asistencia"
  (todas las vendedoras activas, con jornada abierta o no) y "Requiere
  atención" con 2 fuentes más (reusando contadores que ya existían).
  `homeVendedor()` **no se tocó en absoluto** — confirmado en el navegador
  que el Home de vendedor sigue exactamente igual. Cero cambios de esquema.
  Detalle completo en `web/CLAUDE.md` → «Rediseño del Home de administrador».
- **2026-12-17 (mismo día, octava ronda)** — Segunda revisión visual del
  Home de administrador: las 4 tarjetas KPI pasan de degradado a fondo
  plano claro con texto oscuro y sin subrayado (clases `.kpi-*` **propias**,
  separadas de `.act-*` para no tocar el Home de vendedor); filtros
  generales agrupados en una sola barra compacta con un control segmentado
  nuevo para Hoy/Semana/Mes/Año; Resumen financiero suma Balance (4
  indicadores) y oculta la barra cuando el valor es $0; la mini-gráfica de
  tendencia de cada negocio se reemplaza por un único gráfico de barras
  agrupadas que compara Ventas/Compras/Gastos/Balance de todos los
  negocios (`Home::ventasPorDiaYNegocio()`, que quedó sin uso, se eliminó).
  Personal y asistencia/Requiere atención/Herramientas sin cambios. Home
  de vendedor confirmado otra vez sin ningún cambio. Detalle completo en
  `web/CLAUDE.md` → «Home de administrador — segunda revisión visual».
- **2026-12-17 (mismo día, novena ronda)** — Tercera revisión (simplificación)
  del Home de administrador: se eliminó el filtro de negocio y los botones
  Hoy/Semana/Mes/Año, reemplazados por un único selector de año (actual ±1)
  discreto arriba a la derecha; las tarjetas principales volvieron al
  diseño con degradado de siempre (`.act-card`, el mismo que usa "Mi
  actividad" del vendedor, con `.act-rojo` re-agregado para Gastos); se
  eliminó por completo "Comparativa entre negocios" (función, markup y
  CSS). De paso se corrigió un bug real encontrado en el camino: un
  comentario CSS con un `*/` literal en medio del texto rompía el parseo
  de la regla `.act-rojo` que seguía (Gastos/Balance se veían sin color).
  Evolución de ventas/Resumen financiero/Estado por negocio/Personal y
  asistencia/Requiere atención/Herramientas sin cambios. Home de vendedor
  confirmado otra vez sin ningún cambio. Detalle completo en
  `web/CLAUDE.md` → «Home de administrador — tercera revisión, simplificación».
- **2026-12-19** — Rediseño de `pos.php` para Caja Express en celular,
  orientación vertical: encabezado reducido a "Minimark" + Opciones, campo
  de código con ícono interno y un botón de escanear con cámara (solo
  visual, sin funcionalidad todavía), botón "Agregar producto" con ícono
  "+" sin la palabra "Enter", atajos rápidos reducidos a 3 pastillas sin
  prefijo de tecla (el resto queda accesible desde "Opciones"), tabla del
  carrito con encabezados cortos y columnas Producto/Precio/Cant./Subtotal,
  pie de página sin desbordes incluso con montos de 7+ cifras. Todo
  acotado a `body[data-caja="express"]` + `@media (orientation: portrait)`,
  así que Caja Principal/Secundaria, escritorio/tablet y celular en
  horizontal quedan exactamente iguales que antes. Se corrigió en el camino
  un conflicto de especificidad CSS con el tema Alta visibilidad. Detalle
  completo en `web/CLAUDE.md` → «Rediseño de `pos.php` para Caja Express en
  celular, orientación vertical».
- **2026-12-19** — Ajustes visuales de Caja Express en celular, segunda
  ronda: íconos de color en los 3 atajos rápidos (caja/lupa azules,
  papelera roja) con textos acortados ("Prod. común"/"Borrar"), pie de
  cobro reequilibrado (~24/32/40% carrito/Cobrar/Total, medido con
  `scrollWidth`/`clientWidth` para que un monto de 7 cifras no se corte a
  320px) y barra de estado inferior a una sola fila ("Listo para vender" a
  la izquierda, solo el punto de conexión a la derecha, el aviso de
  catálogo oculto salvo error real de sincronización). Mismo alcance exacto
  que la ronda anterior, sin tocar Caja Principal/Secundaria ni escritorio/
  tablet/horizontal. Detalle completo en `web/CLAUDE.md` → «Ajustes
  visuales de Caja Express en celular, segunda ronda».
- **2026-12-19** — Botón "Cobrar" de Caja Express en celular más grande
  (32%→35% de ancho, +5% de alto), manteniendo la garantía de que un monto
  de 7 cifras no se corte a 320px de ancho (medido en el navegador, no se
  llegó al 45% pedido por esa razón). Detalle en `web/CLAUDE.md` → «Tercer
  ajuste — botón Cobrar más grande».
- **2026-12-19** — Primera versión funcional completa (Etapas 1-6) del
  escáner de código de barras por cámara en Caja Express celular:
  reutiliza el escáner híbrido BarcodeDetector/ZXing que ya existía en
  "Consultar Catálogo", con anti-duplicados propio (2 lecturas para
  confirmar, bloqueo por tiempo real de ausencia ≥850ms), integración
  real con el carrito vía `agregarPorCodigo()` (adaptada mínimamente para
  devolver el resultado real y poder cancelarse), sonido/vibración de
  confirmación y `zxing.min.js` cacheado por el Service Worker. Probado
  por el dueño con celular real contra `app.minimark.cl` (ventas de
  prueba reales, reconocimiento funcionando). Detalle en `web/CLAUDE.md`
  → «Escáner de código de barras por cámara en Caja Express celular».
- **2026-12-19** — Dos ajustes al escáner tras la primera prueba con
  celular real: reparto de pantalla cámara/tabla pasó de un alto fijo en
  `dvh` (que casi tapaba la tabla de productos) a proporción 40:45 por
  `flex-grow` sobre el espacio realmente disponible, sin tocar el pie de
  cobro; y el pitido de "producto no encontrado" (que no se escuchaba)
  pasó a reusar un único `AudioContext` creado dentro del clic de abrir
  cámara (antes se creaba uno nuevo fuera de ese gesto y el navegador lo
  dejaba "suspendido"), con dos pitidos cortos en vez de uno largo.
  Detalle en `web/CLAUDE.md` → «Escáner de código de barras por cámara en
  Caja Express celular».
- **2026-12-19** — El campo de código de Caja Express celular ya no abre
  el teclado virtual solo por tener el foco automático (`inputmode="none"`
  dinámico en vez de `autofocus` nativo, sin usar `readonly`/`disabled`
  para no romper el lector físico): se oculta en todo foco "automático"
  (abrir la caja, cerrar un modal, terminar una venta, cerrar el escáner
  de cámara) y se muestra solo cuando la vendedora toca el campo con el
  dedo. Sin cambios en escritorio ni en Caja Principal/Secundaria. Detalle
  en `web/CLAUDE.md` → «Teclado virtual no deseado al abrir Caja Express».
- **2026-12-19** — Tocar una fila del carrito en Caja Express celular
  vertical abre una ventana emergente para modificar la cantidad (botones
  −/+, número editable a mano para cantidades decimales, subtotal en vivo,
  Confirmar/Cancelar) sin afectar el carrito hasta confirmar. Pausa el
  reconocimiento de la cámara mientras está abierta. Escritorio y Caja
  Principal/Secundaria no cambiaron (tocar una fila solo la selecciona,
  igual que siempre). Detalle en `web/CLAUDE.md` → «Modificar cantidad por
  ventana emergente, Caja Express celular vertical».
- **2026-12-19** — Corregidos los botones "Prod. común"/"Buscar"/"Borrar"
  de Caja Express celular en tema oscuro: tenían fondo blanco y texto casi
  invisible porque una regla de `estilo.css` (pensada para Clásico/Alta
  visibilidad) le ganaba en especificidad a la de oscuro. Nueva regla en
  `pos-temas.css` con más especificidad (junta `data-tema="oscuro"` +
  `data-caja="express"`), sin tocar la regla original: fondo gris oscuro,
  texto blanco, íconos azul/rojo claros del propio tema oscuro. Clásico y
  Alta visibilidad sin cambios. Detalle en `web/CLAUDE.md` → «Botones de
  acciones rápidas ilegibles en tema oscuro, Caja Express celular».
- **2026-12-20** — Proveedor principal por producto (estrella en Nuevo/
  Editar producto) y dos tablas nuevas/renombradas en el detalle de un
  corte: "Ventas por categoría" (antes "por departamento", y ya no cuenta
  artículos devueltos) y "Ventas por proveedor" (nueva), ambas con el
  mismo criterio de historial congelado al momento de la venta. Migración
  idempotente: `producto_proveedor.principal`, `venta_items.proveedor` y
  la tabla `corte_proveedores` (56 tablas en total). Detalle en
  `web/CLAUDE.md` → «Ventas por categoría y por proveedor».
- **2026-12-20** — Auditoría de código muerto previa al ZIP definitivo (sin
  tocar base de datos ni diseño visual): 9 funciones/métodos sin ninguna
  referencia confirmada tras revisar dependencias directas/indirectas
  (`.saldo-card`, `Producto::buscarParaEditar()`/`historialCargas()`,
  `AsistenciaCierre::algunoCerrado()`/`porId()`/`detalle()`,
  `Promocion::texto()`, `Reposicion::estadoYVersion()`/`filasPorIds()`,
  `Trabajador::jornadaVigente()`, y el par `reemplazar_catalogo()`/
  `Producto::reemplazarCatalogo()` — ya documentados como "sin uso desde
  2026-12-02, por si algo lo necesitaba"; nadie lo necesitó). ~175 líneas
  menos, 0 referencias rotas (`php -l` + `scripts/smoke.php` 76/76).
  Respaldo completo previo en `_respaldos_web/` (fuera de `web/`).
- **2026-12-20** — Unificadas las dos carpetas de parciales (inconsistencia
  conocida desde la auditoría de 2026-12-17): `app/partials/asistencia_marcar.php`
  se movió a `app/views/partials/` (donde ya estaba `contador_caja.php`),
  con sus 2 `require` y 4 menciones en comentarios/documentación
  actualizados. `scripts/smoke.php` 76/76 (incluye `caja.php` y
  `mi_asistencia.php`, las dos pantallas que lo incluyen).
- **2026-12-20** — Revisión de seguridad/rendimiento previa a producción
  (Etapa 4): identificador único de instalación (`configuracion.instalacion_id`)
  para que un dispositivo que probó contra otra base de datos nunca mezcle
  ni reasigne en silencio una venta offline a esta instalación; atribución
  de ventas pendientes validada en el servidor (negocio/usuario/caja/fecha
  originales, nunca los de quien sincroniza) con una tabla nueva
  `ventas_revision` para los casos dudosos (nunca se pierde el dato);
  `registrar_venta()` ahora bloquea con `FOR UPDATE` la caja antes de
  insertar (antes solo lo hacía el cierre); `firma_catalogo()` ahora
  también detecta cambios de proveedor; `migrar.php` exige confirmación +
  POST + CSRF (antes un simple GET con sesión de admin lo ejecutaba). De
  paso, un bug real encontrado y corregido: el aviso de "ventas sin subir"
  antes de ir a Caja/Salir llevaba años sin dispararse nunca (apuntaba a
  una clase que ningún botón real tiene). Documentado en
  `docs/DESPLIEGUE.md` el checklist de respaldo de las 4 cosas que hace
  falta poder recuperar (BD, facturas en PDF, fotos de precios FV y
  `config.php` — las dos últimas todavía sin mecanismo automático). 57
  tablas en total. Detalle en `web/CLAUDE.md` → «Revisión de seguridad/
  rendimiento previa a producción (Etapa 4, 2026-12-20)».
- **2026-12-20** — Gestión de "Ventas pendientes de revisión" dentro de
  Auditoría (nueva pestaña, solo admin): listar/filtrar las incidencias de
  `ventas_revision`, ver el detalle original (nunca recalculado) y
  descartarlas con motivo obligatorio + auditoría — todavía sin
  regularización automática (queda para una etapa posterior, a propósito).
  Contador rojo en el menú junto a "Configuración", sin sondeos periódicos.
  Columnas nuevas `estado`/`motivo_descarte`/`observaciones` en
  `ventas_revision` (migración idempotente). De paso, corregido el mensaje
  de confirmación de `migrar.php` (ya no dice que nunca altera datos; ahora
  recomienda respaldar antes). Cierra, por ahora, el desarrollo de
  funcionalidades nuevas — lo que sigue es preparar el sistema para su
  instalación definitiva en producción. Detalle en `web/CLAUDE.md` →
  «Gestión de ventas pendientes de revisión (2026-12-20)».
- **2026-12-21** — Instalador web (`instalar.php`), asistente de 5 pasos
  estilo WordPress para distribuir el sistema como ZIP reutilizable:
  requisitos, base de datos (con botón de prueba), negocio(s)/sucursales,
  administrador único y finalización (genera `config.php`, siembra
  `instalacion_id`, bloquea el instalador de forma permanente). Protegido
  con clave privada de instalación (fuera del directorio público, con
  límite de intentos) y diseñado para reconocer y reanudar sin duplicar una
  instalación propia interrumpida, sin depender solo de transacciones ni de
  `IF NOT EXISTS` (incluye el arreglo de los `ALTER TABLE ... ADD CONSTRAINT`
  no idempotentes de `lib/esquema.sql`). Probado contra bases de datos
  descartables, sin tocar `minimark_local` ni producción. Detalle en
  `web/CLAUDE.md` → «Instalador web (`instalar.php`, 2026-12-21)».
- **2026-12-22** — Bug real encontrado en `app.minimark.cl` (instalación
  limpia de la Etapa 2): guardar CUALQUIER usuario (crear o editar,
  cualquier rol) tiraba "Error al guardar" aunque el usuario quedaba
  guardado igual, porque `usuarios.meta_mensual` nunca existió en
  `lib/esquema.sql` (solo vivía como `ALTER TABLE` en `migrar.php`) — una
  instalación nueva hecha con el instalador web queda sin esa columna hasta
  correr `migrar.php` aparte. Corregido agregando la columna directo a
  `lib/esquema.sql`. De paso, al revisar el resultado completo de
  `migrar.php` se encontró que `productos.stock`/`stock_minimo` (obsoletas
  desde que el catálogo se unificó entre negocios — el stock real vive en
  `producto_stock`, por negocio) se seguían recreando en **cualquier**
  instalación nueva sin que nada las usara ni las volviera a borrar después
  (el bloque que las elimina solo corre si el catálogo todavía tiene
  `negocio_id`, y uno nuevo ya nace unificado): `migrar.php` ahora solo las
  agrega si la instalación todavía está en el esquema viejo (con
  `negocio_id`). Verificado con una instalación completa y desechable
  (`instalar.php` de punta a punta contra una base de datos descartable,
  nunca `minimark_local` ni producción): crear un administrador y un
  vendedor ya no da ningún error, y correr `migrar.php` después no deja
  ninguna columna/tabla pendiente. `app.minimark.cl` ya se corrigió aparte
  corriendo `migrar.php` ahí mismo (ver `web/CLAUDE.md` → «Modelo de
  datos» → `usuarios.meta_mensual`). De paso se corrigió el mismo tipo de
  problema en `usuarios.reposicion_sonido`: se agregaba y se volvía a
  quitar en la misma corrida de `migrar.php` (resto de la Fase 6A de
  Reposición, ya retirada en 2026-12-09) sin que nada la usara entremedio
  — se quitó el `agregar_columna()` sobrante, dejando el `quitar_columna()`
  como red de seguridad para una base que la tenga de antes. **Nace
  Minimark 1.0.1** con estas tres correcciones (ver `INSTALACION.txt` del
  paquete para el detalle de versión).
- **2026-12-25** — Perfiles recordados + avatares de usuario: inicio de
  sesión mediante tarjetas de perfil (100% client-side, `localStorage`, sin
  guardar contraseñas ni ids de sesión) y galería de avatares (Microsoft
  Fluent Emoji, licencia MIT) elegible desde el círculo del pie del menú
  lateral. Columna nueva `usuarios.avatar`. Rediseño visual del selector de
  perfiles del login (tarjetas estilo Netflix/Google) + corrección de un
  bug de caché de CSS en `login.php`. Catálogo de avatares revisado el
  mismo día: de 15 animales + 15 personas pasó a 26 animales + 2 personas
  (solo Hombre/Mujer adultos) — se sacaron los de niños/bebé y los de
  cuerpo completo, reemplazados por 11 animales elegidos por el dueño de
  una galería de 44 candidatos. Ver `web/CLAUDE.md` → «Perfiles recordados
  + avatares de usuario» y «Catálogo de avatares revisado».
- **2026-12-25** — Caja (POS): corregido el aro de foco recortado en los
  campos del modal "Cobrar" ("Pagó con", "Mixto", `<select>` de Fiado) —
  causa raíz: `.cobrar-dinamico` recortaba su propio `overflow: auto` sin
  margen lateral. Corrección de una sola regla CSS, compartida por Caja
  Principal/Secundaria/Express y los 3 temas visuales. Ver `web/CLAUDE.md`
  → «Aro de foco recortado en "Cobrar"».
- **2026-12-25** — Verificación de transferencias (Mercado Pago): botón
  "Verificar transferencia" en Cobrar, opcional y desactivado por defecto,
  que confirma contra la API de Mercado Pago si una transferencia directa
  ya llegó — nunca reemplaza el cobro manual. Configuración por negocio
  (ficha de "Editar negocio", token cifrado con el mismo mecanismo de
  Configuración → IA), reservas con `UNIQUE` de base de datos para evitar
  el doble uso de una misma transferencia, compatible con los 3 temas y
  Caja Principal/Secundaria/Express. Implementado y probado localmente
  (21 pruebas de escenario con BD temporal + respuestas simuladas, más
  verificación real en el navegador con un token inválido a propósito);
  pendiente que el dueño configure credenciales reales y pruebe con una
  transferencia real antes de subir a producción. Ver `web/CLAUDE.md` →
  «Verificación de transferencias (Mercado Pago)».
- **2026-12-26** — Etapa 1 de la publicación v1.1.0 (respaldo, limpieza y
  preparación, sin tocar producción): se adopta **SemVer** como regla
  permanente de versionado (ver `web/CLAUDE.md` → «Versionado»). Limpieza de
  12 grupos de reglas CSS confirmadas en desuso (diseños ya reemplazados:
  lista vieja de "ventas en espera", botón "turquesa", aviso de correos sin
  procesar de Eleventa, tarjetas de comparación de Ingresos, entre otras) en
  `assets/estilo.css`/`assets/pos-temas.css`. Corregido un hallazgo real de
  la auditoría de base de datos: `productos.stock`/`stock_minimo` (columnas
  transicionales de cuando el catálogo era por-negocio) quedaban pegadas
  para siempre en cualquier instalación que ya se hubiera unificado antes
  del 2026-12-22 — `migrar.php` ahora también las limpia en ese caso.
  Verificado con una instalación limpia y una simulación de actualización
  desde el esquema anterior en bases de datos temporales: ambas terminan
  con una estructura idéntica. `php -l` limpio en todo el proyecto,
  `scripts/smoke.php` 76/76.
- **2026-12-26** — Etapa 2 de la publicación v1.1.0: commit `dc77d9b`
  (version bump a v1.1.0) y tag anotado `v1.1.0`, publicados en GitHub tras
  autorización del dueño.
- **2026-12-26** — Empaquetado del release v1.1.0 (ZIP oficial generado
  desde el tag, instalación limpia de prueba en entorno descartable) y
  corrección de documentación encontrada en el proceso: `web/docs/DESPLIEGUE.md`
  reemplaza la vieja instalación manual (importar `esquema.sql` por
  phpMyAdmin, `INSERT` directo del primer admin) por el asistente real
  `instalar.php` (existente desde v1.0.0, nunca documentado en este
  archivo); el banner de dominios de `web/CLAUDE.md`/`DESPLIEGUE.md` se
  actualiza para reflejar que **`app.minimark.cl`** (hoy v1.0.2, con Fiados
  como único módulo en uso real) es el destino de las próximas
  actualizaciones de código, mientras `admin.minimark.cl` queda fuera de
  alcance. Verificado con una simulación completa de actualización
  (v1.0.1 con clientes/fiados/abonos simulados → ZIP de v1.1.0 → `migrar.php`):
  mismo saldo de Fiados antes y después, 59 tablas, `scripts/smoke.php`
  76/76 con ambos roles.
- **2026-12-27** — Estandarización de los mensajes de éxito: un solo estilo
  (`.aviso-flash.flash-ok`, verde claro/compacto, nacido en Productos) para
  todo mensaje de éxito de una línea en cualquier pantalla, en vez de los
  tres estilos distintos que convivían (`.aviso-flash.flash-ok`,
  `.mensaje-exito` y `<div class="panel exito">`, este último blanco y con
  demasiado espacio — visible en Configuración → IA y en "Verificación de
  transferencias" de Negocios). 16 vistas migradas; `.mensaje-exito`
  retirado del CSS; `.panel.exito` se conserva solo para paneles de
  confirmación con título y contenido propio (token de dispositivo, resumen
  de migración). Mensajes de error/advertencia, y el `toast()` del POS y el
  indicador de Reposición (otros lenguajes visuales ya establecidos), no se
  tocaron. Cambio solo local, sin commit ni subida — ver `web/CLAUDE.md` →
  «Estandarización de los mensajes de éxito en todo el sistema».
- **2026-12-27** — Extensión de lo anterior a los 4 colores del sistema
  (**regla de diseño permanente**, ver `web/CLAUDE.md` → «Mensajes del
  sistema»): éxito (verde), error (rojo), advertencia (amarillo) e
  información (celeste, color nuevo) comparten ahora una sola clase,
  `.aviso-flash`, con la misma tipografía/bordes/espaciado/altura en los
  4 — solo cambia el color. Se retiraron tres estilos duplicados más
  encontrados en esta pasada: el viejo `.error` (29+ pantallas, con
  proporciones ligeramente distintas al resto), `.aviso-ok` (Gastos) y el
  uso de `.aviso-compartido` como banner simple (Compras, Solicitar) —
  este último se acotó a su único uso real que sí es un panel de
  confirmación con título (Inventario), contraparte azul de `.panel.exito`.
  `pos-temas.css` se actualizó para que el override de tema oscuro de los
  mensajes de error (usado dentro de Caja y el widget de marcar
  asistencia) siga funcionando con la clase nueva. Verificado visualmente
  en escritorio y móvil para los 4 colores. Cambio solo local, sin commit
  ni subida.
- **2026-12-27** — Corregido un bug real encontrado por el dueño: en
  "Solicitar productos" (embebido dentro del POS) el mensaje de
  información aparecía sin bordes redondeados y pegado al elemento de
  abajo. Causa: un comentario CSS de la entrada anterior mencionaba
  `.pem-*/.mp-verif-*/.pec-*` — el `*/` ahí cerraba el comentario antes de
  tiempo y dejaba sin estilos la regla base de `.aviso-flash` (bordes,
  padding, margen) en ciertas cargas de la hoja de estilos. Corregido
  separando los nombres sin pegar `*` a `/`; verificado con una lectura
  directa de las reglas CSS ya parseadas (no solo mirando la pantalla) y
  de nuevo visualmente en Compras, Solicitar (embebido en POS) y
  Configuración → IA.
- **2026-12-27** — Productos → Catálogo: la columna "Últ. cambio" ahora
  muestra también la hora (antes solo el día), reutilizando el mismo dato
  ya guardado en `productos.actualizado_en` (sin columnas nuevas) y el
  mismo patrón visual `.hist-fecha`/`.hf-dia`/`.hf-hora` de Auditoría/
  Ingresos/Gastos/Facturas — fecha arriba, hora en gris y más chica
  debajo (`HH:mm hrs`, horario de Chile). El ancho de la columna y la
  altura de las filas no cambiaron (tabla de ancho fijo). El orden
  "Últimos modificados primero" ya consideraba fecha y hora desde antes
  (ordena por el `TIMESTAMP` real). Verificado visualmente en escritorio
  y móvil. Cambio solo local, sin commit ni subida.
- **2026-12-27** — Mercado Pago Point (cobro con tarjeta): nueva
  integración completa, ver `web/CLAUDE.md` ("Mercado Pago Point") para el
  detalle técnico. Al elegir "Tarjeta" (o la parte en tarjeta de "Mixto")
  en la ventana Cobrar, si el negocio tiene Point activado y una máquina
  habilitada, aparece un selector de máquina + "Enviar cobro a máquina" +
  "Cobro manual" (fallback siempre disponible) — el monto se envía solo a
  la terminal elegida, sin escribirlo a mano; si se aprueba, la venta
  (Tarjeta sola) se registra sola. 3 tablas nuevas (`mp_point_terminal`,
  `caja_terminal_predeterminada`, `mp_point_orden`) + columnas nuevas en
  `negocio_mercadopago` y `venta_pagos.mp_terminal_id` — inventario de
  tablas pasa de 59 a 62. Arquitectura calcada a propósito de la
  Verificación de transferencias (misma garantía `UNIQUE` de base de
  datos contra doble cobro, mismo patrón de consumir dentro de la
  transacción de la venta, liberar-nunca-reembolsar al anular). Admin
  nuevo en "Editar negocio": activar/probar/actualizar lista de
  máquinas/habilitar por máquina/nombre personalizado/cambiar modo de
  operación (PDV/SELF_SERVICE, acción explícita con doble confirmación)/
  máquina predeterminada por caja/clave de Webhooks. Webhook nuevo
  (`webhook_mp_point.php`, sin sesión, autenticado por firma
  `x-signature`). Investigado y documentado: SELF_SERVICE bloquea el
  acceso manual de la máquina; PDV (el modo real del dueño) no se
  confirmó de forma directa en la documentación oficial, queda pendiente
  que el dueño lo verifique con sus propias manos.
  **Probado localmente de punta a punta con datos simulados** (modelos con
  un transporte HTTP simulado; la ventana Cobrar en el navegador con una
  máquina de prueba insertada directo en la base de datos local, nunca
  contra la API real de Mercado Pago): los 3 temas visuales + 375px, Caja
  Express, Tarjeta sola y la parte de tarjeta en Mixto, el camino de error
  de conexión con el cobro manual quedando disponible, y una venta Mixta
  completa. Un error real se encontró y corrigió en el mismo pase: el
  bloque de Point dentro de Mixto no se mostraba nunca (faltaba
  destaparlo al elegir ese medio). **Falta la prueba con credenciales y
  máquinas reales** (las 4 del dueño) — fuera del alcance de esta sesión a
  propósito (sin credenciales de producción ni cobros reales). Cambio solo
  local, sin commit ni subida — pendiente de que el dueño conecte sus
  máquinas y decida cuándo subir a producción.
- **2026-12-27** — Rediseño visual de "Editar negocio" (`negocio_form.php`):
  el formulario era demasiado angosto (760px, el mismo ancho que
  Avisos/Fiados/Gastos/Productos/Usuarios) y la tabla de "Máquinas de pago
  — Mercado Pago Point" quedaba con columnas cortadas en escritorio (el
  selector de modo, el checkbox "Confirmo" y el botón "Cambiar" se
  perdían fuera del borde del panel, sin scroll ni aviso). Solo esta
  pantalla pasó a 1300px (clases propias `.contenido-negocio`/
  `.form-pagina-negocio` en `assets/estilo.css` — **no** se tocó
  `.form-pagina-ancha` ni `.contenido`, compartidas por esas otras cinco
  pantallas, para no afectarlas). El formulario de datos básicos
  (Nombre/RUT/Teléfono/Dirección/Correo) se dejó en un ancho cómodo de
  lectura (`.panel-datos-negocio`, 680px) y se reagrupó en pares
  (RUT+Teléfono, Dirección+Correo) con `.campo-fila` — los paneles de
  Mercado Pago (Verificación de transferencias y Point) sí usan el ancho
  completo. En la tabla de Máquinas se redujo el ancho de los controles
  de "Nombre" y "Cambiar modo" y se les permitió envolver en dos líneas
  (`flex-wrap`) para que la tabla completa quepa sin scroll horizontal
  incluso en laptops de 1280px (antes necesitaba ~1155px de los cuales
  solo había 941px disponibles a esa resolución — verificado con las
  medidas reales de la tabla, no solo a ojo). Verificado en escritorio
  (1280px, 1366px, 1600px, 1920px) y en móvil (375px, donde las tablas
  siguen el mismo patrón ya existente en el sitio de scroll horizontal
  acotado a la tabla, nunca a la página completa). Cambio puramente
  visual — ninguna lógica, credencial, cobro ni modo de máquina se tocó.
  Cambio solo local, sin commit ni subida.
- **2026-12-27** — Rediseño de la ventana de cobro con tarjeta (Mercado
  Pago Point): a pedido del dueño después de probar con una máquina física
  real, para resolver scroll innecesario, demasiados botones a la vez, dos
  botones de cancelar y un "Enviando…" que ya estaba esperando el pago (ver
  `web/CLAUDE.md`, "Mercado Pago Point" → "Ventana Cobrar, rediseño
  2026-12-27", para el detalle completo). Ahora cada bloque (Tarjeta sola y
  la parte en tarjeta de Mixto) tiene una pantalla de selección (máquina +
  botón azul "Enviar a {nombre}" + "Cobrar manualmente" discreto) y, tras
  enviar, una pantalla de seguimiento dedicada con 7 estados con color +
  ícono + mensaje (`.pnt-estado-card`, reusa el componente `.pat-*` de
  Reposición) y un único botón "Cancelar cobro" (ahora con confirmación
  antes de cancelar) o "Volver a intentar". Solo en Tarjeta sola, mientras
  dura el seguimiento, la ventana oculta el título/medios/botones genéricos
  y pasa de alto fijo a alto adaptable al contenido (sin scroll interno);
  al aprobarse, la tarjeta verde queda visible ~1.1s antes de cerrar sola.
  Reforzado de paso: cambiar de medio con las flechas del teclado y cobrar
  con F2 ahora también se bloquean mientras hay un cobro con tarjeta
  pendiente (antes solo el clic del mouse lo bloqueaba). **Probado con el
  negocio que ya tiene credenciales y dos máquinas reales configuradas,
  sin tocar nunca los botones "Enviar"/"Cancelar" reales** (para no
  disparar un cobro real): pantalla de selección en los 3 temas, 1280px y
  375px, texto dinámico del botón, Mixto, y los 7 estados/botones de la
  pantalla de seguimiento verificados aparte en una página estática
  temporal (borrada al terminar) que cargaba los CSS reales del proyecto —
  necesario porque el script de `pos.php` corre dentro de un IIFE que no
  expone sus funciones, así que no hay forma de simular un estado sin
  disparar la llamada real a Mercado Pago. Dos errores reales encontrados
  y corregidos en el propio pase: un ícono sin tamaño dejaba el botón
  "Enviar a máquina" como un cuadrado azul sin texto, y el bloque de
  selección sobraba 6-13px y generaba scroll interno. **Falta probar el
  flujo completo con una aprobación/rechazo real de la máquina** — fuera
  del alcance a propósito. Cambio solo local, sin commit ni subida.
- **2026-12-28** — Recuperación de cobros huérfanos (Mercado Pago Point):
  corrige un problema real que el dueño encontró probando con una máquina
  física — si el cliente nunca presentaba la tarjeta y la ventana se
  cerraba (o el navegador se recargaba), la siguiente venta solo avisaba
  "hay un cobro pendiente" con un botón "Volver a intentar", sin poder
  cancelarlo ni consultar qué había pasado de verdad (ver `web/CLAUDE.md`,
  "Mercado Pago Point" → "Recuperación de cobros huérfanos", para el
  detalle completo). Causa raíz: la identidad de la venta se regeneraba
  cada vez que se abría Cobrar (perdiendo el vínculo con el cobro ya
  enviado a la máquina tras un cierre/recarga) y el único aviso de
  conflicto nunca refrescaba el estado real contra Mercado Pago antes de
  bloquear. Arreglado: la identidad de la venta ahora sobrevive a un
  cierre/recarga (mismo mecanismo que ya protegía el carrito); antes de
  avisar cualquier conflicto se refresca primero contra la API real (si ya
  se resolvió sola, la caja queda libre sin que la vendedora haga nada); y
  una pantalla de recuperación nueva (solo Tarjeta sola) muestra el monto y
  la máquina del cobro anterior con "Consultar estado" y "Cancelar cobro
  anterior". Cerrar la ventana con un cobro pendiente ahora pregunta si se
  quiere cancelar y cerrar, en vez de solo bloquear sin salida.
  Investigado contra la documentación oficial vigente de Mercado Pago
  Point: cancelar una orden "en la máquina" sin Webhooks configurados (el
  caso del dueño, probando en localhost) puede quedar esperando
  confirmación un buen rato — es el comportamiento documentado, no un
  error de esta implementación — y se agregó un estado nuevo ("cancelando")
  para mostrarlo con claridad en vez de confundirlo con "esperando pago";
  si la cancelación se hace directo en la máquina física, sí se detecta
  sin depender de Webhooks. Ninguna protección contra doble cobro se tocó
  (mismo `UNIQUE` de base de datos, mismo `consumir()` con monto exacto,
  anular nunca reembolsa) — esto solo agrega refrescos de estado real y
  una pantalla para decidir. **Probado con respuestas simuladas** (nunca
  contra la API real ni generando/cancelando cobros reales): 17
  aserciones sobre el modelo con una caja de prueba aislada (creada y
  borrada en la misma corrida, nunca la caja real), más la pantalla de
  recuperación verificada en el navegador insertando una orden de prueba
  en la base de datos local ligada a la caja real (sin clicar nunca los
  botones reales de consultar/cancelar, para no generar tráfico hacia
  Mercado Pago) — monto/máquina correctos, cerrar pidiendo confirmación, y
  la transición en vivo de "pendiente" a "rechazada" resuelta
  correctamente. Cambio solo local, sin commit ni subida.
- **2026-12-28 (correción)** — Tras cancelar un cobro, "Volver a intentar"
  no dejaba cobrar de nuevo: el dueño probó cancelar y reintentar y
  siempre volvía a la misma pantalla de "Cobro cancelado correctamente".
  Causa raíz, confirmada punto por punto como pidió revisar: el arreglo de
  cobros huérfanos del mismo día (ver la entrada de arriba) dejó la
  identidad de la venta (`ventaUuidActual`) estable entre reintentos — algo
  necesario para esa corrección — pero el código seguía reusando esa misma
  identidad como el identificador único de cada ENVÍO a la máquina
  (`external_reference`); como una orden ya cancelada conserva ese
  identificador para siempre (por diseño, nunca se borra del historial), el
  siguiente intento con el mismo identificador encontraba la orden
  cancelada en vez de mandar un cobro nuevo de verdad. Arreglado: cada clic
  de "Enviar a máquina" genera ahora su propio identificador de intento
  (`intento_id`), independiente de la identidad de la venta, que sigue
  siendo la misma durante toda la venta (para `cobrar()` y para la
  recuperación por caja). Nada del diseño visual se tocó. **Probado con
  respuestas simuladas**: además de repetir las 17 pruebas anteriores, se
  agregaron 15 más que reproducen exactamente lo pedido — tres
  cancelaciones consecutivas sobre la misma venta, cada una con su propio
  identificador de intento, ninguna reutilizada, las tres quedando en el
  historial sin asociarse a ninguna venta, y un cuarto intento aprobado que
  sí se registra — confirmando que al final queda exactamente una venta
  registrada, nunca más de una. Cambio solo local, sin commit ni subida.
- **2026-12-28 (ajuste visual)** — Popup propio para confirmar la
  cancelación de un cobro con tarjeta (Mercado Pago Point): el dueño
  confirmó que la cancelación y los reintentos ya funcionan bien y pidió
  reemplazar el `confirm()` nativo del navegador (feo, sin poder
  personalizarlo) por un popup propio de Minimark, igual al que ya se usa
  para descartar un ticket en espera. Nuevo diseño: ícono de advertencia
  naranja, título "¿Cancelar este cobro?", el monto y la máquina del cobro,
  el mensaje "Se solicitará la cancelación del cobro. Los productos
  permanecerán en el carrito.", y dos botones centrados ("Seguir esperando"
  gris / "Sí, cancelar cobro" rojo) — compatible con los 3 temas y
  celular, sin overrides nuevos. Se muestra por encima de la ventana de
  Cobrar sin cerrarla (la ventana de seguimiento sigue actualizándose en
  vivo detrás): si el cobro se resuelve solo mientras el popup está
  abierto, se cierra solo sin pedir nada. Escape cierra solo el popup,
  nunca Cobrar. Se aplicó el mismo popup a las dos confirmaciones
  relacionadas con Point que usaban `confirm()` nativo (el botón "Cancelar
  cobro" y cerrar la ventana con un cobro pendiente). Ningún cambio de
  lógica — cobro, cancelación, recuperación de huérfanos y reintentos
  siguen exactamente igual. **Probado visualmente, sin cobros reales**:
  los 3 temas + 375px, Escape, y el cierre automático del popup al
  simular una respuesta rechazada mientras estaba abierto. Cambio solo
  local, sin commit ni subida.
- **2026-12-29 (corrección de seguridad)** — Validación del medio de pago
  real en Mercado Pago Point: en pruebas físicas con la terminal N950 el
  dueño encontró que, si el cliente elegía Efectivo o Código QR en la
  propia terminal (modo PDV, 3 opciones), Minimark igual registraba la
  venta como pagada con tarjeta — porque el estado "processed" de la orden
  de Mercado Pago nunca indica el medio real, solo que la transacción
  terminó. Se corrigió leyendo el medio real (`transactions.payments[0]
  .payment_method.type/id`, antes ignorado) y exigiendo que sea tarjeta de
  débito, crédito o prepago (con la marca propia que tiene desde abril
  2025) **y** que el monto coincida con el esperado antes de dar un cobro
  por aprobado. Cualquier otro caso cae en un estado nuevo, "revisar
  medio": la venta nunca se registra sola, se le avisa a la vendedora con
  un mensaje claro, y la orden queda intacta para que un admin la revise.
  Aplica por igual a Tarjeta sola y a Mixto. De paso se corrigió que la
  pantalla de recuperación de cobros huérfanos no mostraba "Volver a
  intentar" para un cobro final-no-aprobado recuperado (rechazada/
  cancelada/expirada/revisar medio) — solo para uno resuelto en vivo. Se
  fijó además un tiempo de expiración explícito de 3 minutos para la
  orden (antes dependía de un valor por defecto de Mercado Pago no
  confirmado con certeza, documentación contradictoria entre 15 segundos y
  15 minutos). **Probado con 37 aserciones automatizadas** (transporte
  simulado, sin red real) cubriendo los 3 medios válidos, efectivo/QR/
  cuenta Mercado Pago/transferencia, monto que no calza, Mixto, y el
  escenario de 3 cancelaciones + una aprobación real con una sola venta
  registrada — y verificado a mano en el navegador. Tres columnas nuevas
  en `mp_point_orden` (medio/marca/monto real, para diagnóstico). Cambio
  solo local, sin commit ni subida; sin cambiar el modo de ninguna
  terminal física.
- **2026-12-29 (Etapa 2 de Mercado Pago Point) — efectivo + IVA
  seleccionable** — tras confirmar físicamente (script de prueba aparte,
  fuera de este repo) que Mercado Pago Point en Chile acepta cobrar en
  efectivo (`config.payment_method.default_type: 'cash'`) y permite elegir
  la condición tributaria de cada orden (`taxes` en la raíz del cuerpo,
  `payment_taxable_iva`/`payment_exempt_iva`), se extendió la ventana
  Cobrar: interruptor Afecta/Exenta (2 botones siempre visibles, opción
  elegida por el dueño entre 2 maquetas revisadas antes de implementar) y
  cobro en efectivo por Point en un solo paso — el botón Cobrar envía el
  cobro a la máquina y registra la venta en efectivo **pase lo que pase**
  con Mercado Pago (el dinero ya está físicamente en la caja), dejando un
  rastro trazable para revisión si la máquina no confirma. Reutiliza toda
  la infraestructura ya construida para Point (idempotencia, recuperación
  de huérfanos, validación del medio real) en vez de duplicar un sistema
  paralelo — `mp_point_orden` gana una columna `medio` para distinguir
  tarjeta/efectivo. 3 interruptores nuevos por negocio (efectivo activado,
  selector de IVA, impresión automática del comprobante — antes fija en
  "no imprimir", sin ningún interruptor). Advertencia explícita si Mercado
  Pago confirma una condición tributaria distinta a la pedida. **47/47
  aserciones automatizadas** (`scripts/prueba_mercadopago_point_etapa2.php`,
  transacción que siempre se revierte, sin red ni credenciales reales).
  Probado también visualmente (vista previa estática temporal con las
  hojas de estilo reales, borrada al terminar) en los 3 temas, sin generar
  scroll interno en la ventana Cobrar (se ajustó su alto fijo de 460px a
  530px). Probado físicamente por el dueño desde `pos.php`, funcionando
  correctamente (2026-12-29). Cambio solo local, sin commit ni subida.
- **2026-12-29 (rediseño de "Editar negocio")** — `negocio_form.php` pasó de
  tres paneles con 21 formularios separados (con 2 máquinas y 3 cajas) a un único formulario con
  6 secciones plegables, interruptores, tarjetas por máquina y un solo
  "Guardar cambios" que no recarga la página ni pierde lo que se estaba
  editando. Se conservan todas las funciones, permisos, validaciones y la
  auditoría; no cambian la base de datos, la lógica de cobros ni `pos.php`.
  Estilos y comportamiento en archivos propios (`assets/negocio-form.css`/
  `.js`). Probado con 30 comprobaciones del servidor y 25 de la interfaz, en
  escritorio y a 375px, con datos ficticios en "Minimark Prueba" (ya
  eliminados); sin llamadas a Mercado Pago. Detalle en `web/CLAUDE.md`,
  «Ficha Editar negocio». Cambio solo local, sin commit ni subida.
- **2026-12-29 (propuesta guardada, sin implementar)** — Se archiva en
  `docs/propuestas/inicio-administrador/` el diseño con ventas al momento por
  negocio (documento + maqueta interactiva) para el futuro rediseño del Inicio
  del administrador. No cambia código, base de datos ni `home.php`.
- **2026-12-29 (rediseño del listado "Negocios")** — `negocios.php` pasó a
  mostrar la configuración de cada negocio en modo de consulta: tarjeta compacta
  con lo esencial y «Ver detalles» con Mercado Pago, cobros por máquina,
  máquinas, cajas y otros datos. Avisa en ámbar si algo necesita revisión. Siete
  consultas en total sin importar cuántos negocios haya, sin llamadas a Mercado
  Pago ni credenciales. No cambian la base de datos, los permisos, la lógica de
  cobros ni `negocio_form.php`. Probado con 26 comprobaciones (datos ficticios
  en una transacción revertida), `smoke.php` 76/76 y revisión visual en
  escritorio y a 375px. Detalle en `CLAUDE.md`, «Listado Negocios». Cambio solo
  local, sin commit ni subida.
- **2026-12-29 (Producto común más rápido)** — En `pos.php`, `Ctrl+P` parte
  con el cursor en Precio y `Enter` agrega directo. La descripción pasó a ser
  opcional; si queda vacía, la línea se llama "Producto común" también en la
  venta y su historial. Solo cambió `app/views/pos/index.php`. Probado con
  teclado en una copia temporal de la base (venta completa e historial), los
  tres temas y Caja Express a 375px. Cambio solo local, sin commit ni subida.
- **2026-12-29 (Producto común, ajustes)** — El cursor vuelve a partir en
  Descripción; `Enter` pasa a Precio y otro `Enter` agrega. Precio en negrita y
  texto de ayuda más corto. Cambian `app/views/pos/index.php` y
  `assets/estilo.css`. Cambio solo local, sin commit ni subida.
- **2026-12-29 (corrección: Cobrar sin máquinas)** — En un negocio sin cobro
  con tarjeta por Mercado Pago Point, la ventana Cobrar no se abría:
  `resetPuntoGenerico()` tocaba elementos que solo existen con
  `POINT_ACTIVO`. Ahora sale antes en ese caso. Error introducido por el
  trabajo de Point, nunca publicado. Cambio solo local, sin commit ni subida.
- **2026-12-29 (protección de ventas y sincronización del POS)** — Una venta
  cobrada ya no se puede perder, duplicar ni trabar a las demás: sale de la cola
  solo con confirmación del servidor, las que tienen problemas quedan completas en
  Auditoría → «Ventas por revisar» (con «Reintentar»), y Caja avisa antes de
  cerrar. Promociones y precios se comprueban cada minuto y al reactivar el
  equipo; el ticket abierto conserva sus importes y avisa. Los costos ya no viajan
  a la caja. Indicadores nuevos, ocultos si todo está bien. Base de datos: 5
  columnas nuevas en `ventas_revision` (**ejecutar `migrar.php`**). Corregidos de
  paso: la cola borraba ventas según el texto del error, y dos pestañas con el
  mismo ticket perdían la segunda venta. Probado con 39 comprobaciones del
  servidor, 111 en navegador (sin internet, servidor colgado, Excel, dos pestañas,
  celular, Mercado Pago simulado), `smoke.php` 76/76 y Point 47/47. Detalle en
  `CLAUDE.md`, «Protección de las ventas pendientes». Solo local, sin commit ni
  subida.
- **2026-12-30 (ventas fuera de cierre)** — Una venta sin conexión que llega cuando
  su caja ya se cerró ahora se puede registrar: Auditoría → «Ventas por revisar» →
  «Regularizar» (solo administrador). Conserva fecha, caja y vendedora, suma en
  Ingresos por su fecha original, descuenta inventario una vez y no toca el cierre
  original ni la caja abierta. El detalle del corte permite conciliar el efectivo.
  «Abrir caja» avisa si el equipo guarda ventas de un turno anterior. Base de datos:
  tabla `ventas_fuera_cierre` y 2 columnas en `ventas_revision` (**ejecutar
  `migrar.php` junto con el código**: los informes consultan la tabla nueva). Las
  descargas parciales del catálogo quedan para el futuro por decisión del dueño.
  Pruebas: 54 nuevas, 39 de ventas pendientes, 111 en navegador, `smoke.php` 76/76 y
  Point 47/47. Detalle en `CLAUDE.md`, «Ventas fuera de cierre». Guía para probar a
  mano: `docs/PRUEBAS_MANUALES.md`. Solo local, sin commit ni subida.
- **2026-12-30 (propuesta guardada, sin implementar)** — `docs/propuestas/facturas-con-foto/`:
  subir una imagen o fotografiar la factura desde «Agregar factura» (documento +
  maqueta interactiva). Recomienda convertir la foto en PDF y reutilizar el camino
  actual, sin cambios de base de datos. No cambia código ni configuración.
- **2026-12-30 (facturas con imágenes, etapas 1 y 2)** — «Agregar factura» abre una
  ventana con Subir PDF, Subir imagen y Tomar fotografía (esta última todavía
  deshabilitada). Hasta 5 fotos JPG/PNG se ordenan, giran, recortan y aclaran, y se
  guardan como un solo PDF que sigue el camino de siempre. La columna «PDF» pasa a
  «Documento» y se ve también en celular. Corregido de paso: facturas o lecturas
  duplicadas por doble clic o reintento; errores de guardado ocultos detrás de la
  ventana; fotos perdidas al cortarse la conexión o la sesión; el aviso de factura
  repetida mostraba el total multiplicado por 100; el navegador preguntaba si salir
  al guardar con la caja abierta; un PDF quedaba suelto si fallaba el guardado. Sin
  cambios de base de datos. Probado con 63 comprobaciones propias, navegador
  (computador y celular simulado) y `smoke.php` 76/76, con IA simulada. Detalle en
  `CLAUDE.md`, «Facturas: subir imágenes». Solo local, sin commit ni subida.
- **2026-12-30 (facturas con fotos, etapa 3)** — «Tomar fotografía» abre la cámara del
  celular, con una o varias páginas, repetir y vista previa. Cada foto se revisa en el
  mismo equipo, sin IA: borrosa, oscura, muy clara, con reflejo, chica, lejos o cortada.
  Se agregan «Deshacer» el recorte, «Restaurar original», las herramientas dentro de
  «Editar» y un borrador por si el celular cierra el navegador. El recorte automático ya
  no se aplica si dejaría letras afuera. Sin cambios de base de datos ni de servidor.
  Probado con fotos simuladas, 63/63 comprobaciones y `smoke.php` 76/76; falta probar en
  un Android y un iPhone reales. Solo local, sin commit ni subida.
- **2026-12-30 (ajustes en «Agregar factura»)** — «Subir PDF» y «Subir imagen» pasan a
  una sola opción, «Subir archivo», que reconoce el formato y avisa si se mezclan un PDF
  e imágenes. «Tomar fotografía» se muestra solo en celulares y tabletas (se decide por
  el sistema, no por la pantalla táctil). Corregida la separación de 16 px bajo el
  selector de negocio. Sin cambios de servidor, IA ni base de datos. Solo local.
- **2026-12-30 (facturas, etapa 4: lectura en tres estados)** — Nuevas instrucciones
  para la IA, que ya no completa ni calcula, y comprobaciones propias del servidor: RUT,
  fechas, folio, montos, duplicadas y páginas mezcladas. Cada lectura queda correcta,
  por revisar (con los campos destacados) o ilegible (con el motivo y la solución). Se
  leen también receptor, vencimiento, neto, IVA, exento, otros impuestos y descuentos.
  Se quitó la segunda lectura que cambiaba valores en silencio. Más de 5 imágenes se
  rechazan completas. Al corregir una factura web, el administrador la saca de «por
  revisar». Base de datos: columna `facturas.lectura_ia` (**ejecutar `migrar.php` junto
  con el código**). El modelo de IA no cambió. Probado con IA simulada: 132
  comprobaciones, navegador (computador y celular) y `smoke.php` 76/76; **falta medir la
  precisión con facturas reales** (`scripts/comparar_lectura.php`). Detalle en
  `CLAUDE.md`, «Facturas: lectura con IA en tres estados». Solo local, sin commit ni subida.
- **2026-12-30 (facturas: Claude Haiku 5.5)** — Por decisión del dueño, Haiku 5.5 pasa a
  ser el modelo que lee las facturas. El modelo se define en un solo archivo,
  `lib/ia_modelos.php`; el de `config.php` ya no se lee y `migrar.php` cambia una sola vez
  a quien tenía guardado Haiku 4.5. En Configuración se elige de una lista y «Probar
  conexión» usa el mismo camino que una factura. Si la IA se niega a leer o falta saldo,
  el mensaje ya no pide reintentar. Costo calculado: US$0,0011 por factura de una página
  (antes 0,0086). Validaciones y estados sin cambios. 141 comprobaciones con IA simulada y
  `smoke.php` 76/76; **sin probar contra la IA real**. Solo local, sin commit ni subida.
- **2026-12-30 (diseño del Inicio elegido, sin implementar)** — El dueño eligió la referencia
  `Minimark-A-Locales.html` para el Inicio de administradores. Maqueta definitiva e informe en
  `docs/propuestas/inicio-administrador-v3/`; las dos propuestas anteriores se conservan. No
  cambia código ni base de datos.
- **2026-12-30** — **Nuevo Inicio de administradores** (solo local, sin publicar). Ventas por la
  fecha y hora real de cada una, incluidas las cajas abiertas y las regularizadas; se excluye toda
  la historia de Eleventa; «Hoy» muestra solo el día actual en todos los indicadores; se actualiza
  solo cada 5 minutos. Sin cambios de base de datos ni en el Inicio de las vendedoras. Ingresos
  sigue sumando por cierre: queda pendiente unificar el criterio.
- **2026-12-30** — **Reportes y sugerencias** (solo local, sin publicar). Las vendedoras envían
  problemas o mejoras con hasta 5 imágenes, desde Herramientas o desde el POS sin salir de la venta;
  el administrador los gestiona en una bandeja con estados, prioridades, respuesta, anotaciones
  privadas, historial y «Copiar para Claude». Avisa en el Inicio y en el menú lateral. Base de datos:
  3 tablas nuevas (**ejecutar `migrar.php` junto con el código**). Detalle en `CLAUDE.md`.
- **2026-12-30** — **Nueva ventana Cobrar** (solo local, sin publicar). Diseño aprobado sobre maqueta;
  F2 hace lo mismo que el botón visible; solo la X cierra. Cada cobro enviado a la máquina guarda su
  venta completa: si el pago se aprueba y el registro falla, se recarga la página o se reinicia el
  computador, se registra esa misma venta sin volver a cobrar. Un envío sin respuesta ya no se da por
  fallido. Se corrige un hueco por el que dos envíos simultáneos podían crear dos cobros. Base de datos:
  2 columnas en `mp_point_orden` (**ejecutar `migrar.php` junto con el código**). Falta probarla con
  una máquina y un celular reales. Detalle en `CLAUDE.md`, «Ventana Cobrar».
- **2026-12-30** — Cobrar, dos riesgos cerrados (local, sin publicar): «Consultar estado del
  pago» reemplaza a «La máquina no muestra ningún cobro», y un pago aprobado cuya caja se cerró
  pasa solo a «Ventas por revisar». Corregido el aviso automático de Mercado Pago, que dejaba
  los pagos con tarjeta en «revisar medio». Sin cambios de base de datos.
- **2026-12-30** — Nuevo/Editar producto rediseñado, con calculadora de precios opcional (margen
  sobre la venta neta, IVA y redondeo). Desde ahora el precio de costo se guarda siempre neto. Sin
  cambios de base de datos. Solo local, sin publicar. Ver `CLAUDE.md`, «Formulario de producto y
  calculadora».
- **2026-12-30** — Nuevo/Editar producto avisa antes de salir con cambios sin guardar y guarda sin
  recargar la página. Auditoría de costos, IVA y ganancias, solo diagnóstico:
  `docs/propuestas/auditoria-costos-iva.md`. Solo local, sin publicar.
- **2026-12-30** — Corregidos los ocho puntos de la auditoría de costos: ganancia sin IVA y solo con
  productos con costo, ventas exentas, decimales en Excel y Compras, textos de Inventario y precisión
  de la calculadora. Sin cambios de base de datos ni en cierres anteriores. Solo local, sin publicar.
- **2026-12-30** — Inventario entiende «1.5» y «1,5» como uno y medio en ajustes, mermas, mínimos y
  conteos, y rechaza cantidades ambiguas o inválidas. Sin cambios de base de datos. Solo local, sin publicar.
- **2026-12-30 — Versión 1.2.0**, preparada para la marcha blanca. Reúne todo lo hecho desde la
  1.1.0 (27 al 30 de diciembre):
  - **Nuevo**: máquina Mercado Pago Point, ventana Cobrar, Inicio de administradores, Reportes y
    sugerencias, facturas con fotos y lectura en tres estados, ventas fuera de cierre, calculadora
    de precios, diseño de Negocios y de su ficha.
  - **Protección**: ventas sin conexión, cobros duplicados, pagos aprobados sin registrar y salida
    de Productos con cambios sin guardar.
  - **Corregido**: ganancia e IVA, decimales en Excel, Compras e Inventario.
  - **Base de datos** (aditiva, con `migrar.php`): 7 tablas nuevas (`mp_point_terminal`,
    `caja_terminal_predeterminada`, `mp_point_orden`, `ventas_fuera_cierre`, `reportes`,
    `reporte_imagenes`, `reporte_historial`) y columnas en `negocio_mercadopago`, `venta_pagos`,
    `ventas_revision` y `facturas`. Fiados no cambia.
  - **Limpieza**: 6 funciones, 4 importaciones y 62 reglas CSS sin uso.
  - **Cierre**: Configuración → Inteligencia artificial ya no da error 500 si la clave guardada
    no se puede leer; `uploads/.htaccess` ya no depende de cómo el hosting ejecuta PHP; nuevos
    `scripts/empaquetar.php` y `scripts/prueba_actualizacion.php`. Actualización probada desde
    1.0.0, 1.0.1, 1.1.0 y una copia de la base local, y también la vuelta atrás.
