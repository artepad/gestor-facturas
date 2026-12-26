# Historial de cambios importantes

Bitácora de hitos, no un changelog línea por línea — el detalle técnico de
cada uno vive en `web/CLAUDE.md` (buscar la fecha) o en `docs/bitacora-migracion.md`
para la migración a capas. El historial exacto de código es el de `git log`;
las versiones estables quedan marcadas con un **tag** de git (`git tag`,
convención `respaldo-AAAA-MM-DD` o `go-live-AAAA-MM-DD`) — ver la lista real
con `git tag -l`.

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
