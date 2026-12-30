# CLAUDE.md — Plataforma web (admin.minimark.cl / app.minimark.cl)

Guía para Claude Code cuando trabaje **dentro de la carpeta `web/`**. Este es un
proyecto separado en su intención (el dashboard web), aunque vive en el mismo
repositorio que la app de escritorio de Python. **`web/docs/CONTRATO.md`**
documentaba el antiguo "puente" de sincronización con el cliente Python; se
retiró el 2026-12-10 (ver «Qué NO hacer aquí») y ese documento ahora es solo
histórico.

> **Estado (2026-12-30): versión 1.2.0, cerrada para la marcha blanca.**
> - **`app.minimark.cl`** es el único destino de las actualizaciones. Hoy solo Fiados está en
>   uso real, con datos de clientes: **nunca** se trata como instalación limpia. Se actualiza con
>   el ZIP y `migrar.php` (`docs/DESPLIEGUE.md`). Al cerrar esta versión no estaba confirmado si
>   el servidor tenía la 1.0.2 o la 1.1.0; la actualización se probó desde 1.0.0, 1.0.1 y 1.1.0.
> - **`admin.minimark.cl`** es la instalación anterior y queda **fuera de todo**: no se toca, no
>   se actualiza y no se apaga. Donde este documento la nombra, describe el mismo código.
> - Publicar en GitHub no publica en el servidor: el dueño sube el ZIP a mano.
> - Todo lo fechado hasta el 2026-12-30 está incluido en la 1.2.0, aunque su sección diga «solo
>   local»: eso describe el momento en que se escribió.
> - Lo que falta está en «Pendientes conocidos», al final.

> **Todo `web/` sigue la arquitectura en capas** (Router → Controlador →
> Modelo → Vista, en `app/`): POS, Fiados, Gastos, Sistema, Usuarios,
> Facturas, Negocios, Ingresos y Herramientas migraron pantalla por
> pantalla entre 2026-11-08 y 2026-11-09 (bitácora completa en
> `web/docs/bitacora-migracion.md`). Lo único fuera de este patrón es el
> script de infraestructura sin sesión `migrar.php` (el otro, `api/facturas.php`,
> era el endpoint de sincronización con la app de Python y se retiró el
> 2026-12-10 — ver «Qué NO hacer aquí» y `web/docs/CONTRATO.md`).
>
> **Un solo punto de entrada (2026-11-09, Fase 19).** Ya NO hay un archivo
> físico por pantalla en la raíz de `web/` (se borraron los ~45 "archivos
> puente" que hubo durante la migración). `index.php` es el único archivo
> real que queda: el `.htaccess` manda ahí cualquier dirección que no sea
> un archivo real que ya exista, e `index.php` usa un Router
> (`app/Core/Router.php`, con la tabla completa en `app/routes.php`) para
> decidir qué Controlador atiende cada dirección. **Las direcciones NO
> cambiaron** — `admin.minimark.cl/herramienta_caja.php` sigue siendo esa
> misma URL, solo que ya no hay un `herramienta_caja.php` físico: lo
> resuelve el Router. Ver «Arquitectura del POS (capas)» más abajo para el
> patrón de Controlador/Modelo/Vista, y la sección «El Router (punto de
> entrada único)» para cómo agregar o tocar una ruta.

## Reglas de desarrollo obligatorias (2026-12-17, permanentes)

Estas reglas rigen **todas las sesiones de trabajo futuras en `web/`**, no
solo la que las escribió. La actualización de la documentación es **parte
del desarrollo, no una tarea opcional ni posterior**: un cambio no está
terminado hasta que su documentación también lo está.

1. **Documentación siempre al día**: toda modificación importante de código,
   base de datos o configuración incluye, en el mismo trabajo, la
   actualización de la documentación correspondiente (`CLAUDE.md` y/o el
   `docs/*.md` que aplique). No se deja para "después".
2. **Base de datos**: cualquier tabla, columna o relación que se cree,
   modifique o elimine queda documentada de inmediato — tanto en el detalle
   de su módulo como en el inventario de «Modelo de datos» (la tabla de 66
   tablas más abajo: si el conteo cambia, esa tabla se actualiza en el mismo
   cambio, no se deja desincronizada otra vez).
3. **Funcionalidad nueva**: se documenta su funcionamiento, estructura
   (tablas/columnas que usa), permisos que requiere y de qué otras partes
   del sistema depende (o qué depende de ella) — mismo nivel de detalle que
   ya tienen los módulos existentes en este archivo.
4. **Seguridad**: cualquier cambio en autenticación, permisos (`lib/permisos.php`)
   o mecanismos de protección (CSRF, cifrado, auditoría, bloqueo de login,
   etc.) se registra en `docs/SEGURIDAD.md` y, si corresponde, en la sección
   «Roles y permisos» de este archivo.
5. **Historial de cambios**: `docs/CAMBIOS.md` se mantiene al día — un hito
   importante cerrado sin su línea ahí es un hito sin terminar.
6. **Respaldo en GitHub**: al finalizar y validar una etapa de desarrollo, se
   hace un commit descriptivo (y, cuando corresponda, un tag) — **siempre con
   autorización previa del dueño**, nunca de forma automática.
7. **Verificación antes de cerrar una etapa**: comprobar que la documentación
   coincide con el estado real del código y la base de datos (ej. recontar
   tablas, revisar que el árbol de archivos liste lo que realmente existe)
   antes de darla por terminada — no asumir que sigue igual que la última vez.

## Versionado (regla permanente, 2026-12-26)

`lib/version.php::VERSION_WEB` sigue **SemVer** (`MAJOR.MINOR.PATCH`) desde la
v1.1.0:

- **PATCH** (ej. v1.1.1): correcciones de errores compatibles, sin
  funcionalidad nueva.
- **MINOR** (ej. v1.2.0): incorporación de funcionalidades nuevas,
  compatibles con lo que ya existía.
- **MAJOR** (ej. v2.0.0): cambios que rompen compatibilidad con versiones
  anteriores (ej. una migración que ya no se puede aplicar sobre una
  instalación vieja sin pasos manuales adicionales).

**Antes de cada publicación**, se analizan los cambios desde la última
versión publicada y se recomienda el número que corresponde según esta
regla — nunca se bumpea "a ojo". El cambio de `VERSION_WEB`/
`FECHA_VERSION_WEB` se hace en el mismo commit que el resto de la entrega, y
el commit/tag en GitHub sigue requiriendo autorización previa del dueño
(regla 6 de arriba).

## Mensajes del sistema (regla permanente, 2026-12-27)

Todo mensaje de una sola línea que resulta de una acción (éxito, error,
advertencia o información) usa **una única clase, `.aviso-flash`**
(`assets/estilo.css`), con un modificador de color — **nunca** un color o
una caja inventada a mano para una pantalla nueva:

| Tipo | Clase | Fondo | Texto |
|---|---|---|---|
| 🟢 Éxito | `.aviso-flash.flash-ok` | verde claro `#e8f8ef` | verde oscuro `#1e7e44` |
| 🔴 Error | `.aviso-flash.flash-error` | rojo claro `#fdecea` | rojo oscuro (`var(--rojo)`) |
| 🟠 Advertencia | `.aviso-flash.flash-aviso` | amarillo suave `#fff4e5` | ámbar oscuro `#b9690e` |
| 🔵 Información | `.aviso-flash.flash-info` | celeste claro `#eaf3fb` | azul oscuro `#0d47a1` |

Los 4 comparten exactamente la misma tipografía (13.5px), el mismo borde
redondeado (8px), el mismo espaciado interior (11px 14px) y la misma altura
adaptable al contenido — nunca una proporción distinta según el tipo. Para
un mensaje nuevo: `<div class="aviso-flash flash-ok">Texto.</div>` (sin
envolver en `<p>`; un enlace adentro hereda el color y queda en negrita
automático, ver `.aviso-flash a`).

**Panel de confirmación** (con `<h2 class="panel-titulo">` y contenido
propio — ej. mostrar un token de un solo uso, o un resumen con lista —
nunca para un mensaje de una línea): `.panel.exito` (verde) o
`.panel.aviso-compartido` (azul/información) — estos SÍ llevan un `<h2>` y
más contenido, por eso no son `.aviso-flash`. No existe hoy un equivalente
rojo/amarillo de panel de confirmación porque ninguna pantalla lo necesitó
todavía — si hiciera falta, seguir el mismo patrón (`.panel` + un
modificador de color + `.panel-titulo` coloreado).

**Excepciones que NO usan nada de esto, a propósito**, por tener su propio
lenguaje visual ya establecido (algunas con sus propios temas visuales,
mezclarlas rompería su compatibilidad): el `toast()` de `pos.php` y sus
estados `.pem-*`/`.mp-verif-*`/`.pae-*` (todos con overrides en
`pos-temas.css`); `.repo-guardado` de Reposición (un indicador de texto
discreto junto a un botón, sin fondo ni borde — no es una caja de aviso);
`.aviso-caja-larga` y `.aviso-cajas-abiertas` de Caja (ambas con overrides
de tema en `pos-temas.css`); y el asistente de instalación
(`instalar.php`/`assets/instalador.css`, con sus propias `.inst-aviso-ok`/
`.inst-aviso-error` — herramienta aparte de un solo uso, nunca se carga
dentro del panel). Ante una pantalla nueva: si no es ninguna de estas
excepciones, usa `.aviso-flash`.

**Historial de esta unificación**: nació en Productos (`.aviso-flash`, solo
éxito/error/advertencia) y se extendió el 2026-12-27 a todo el sistema,
agregando el color de información y retirando cuatro estilos duplicados que
convivían sin necesidad: `.panel.exito` usado como banner simple,
`.mensaje-exito`, `.aviso-ok` (Gastos) y el viejo `.error` (29+ pantallas,
con proporciones ligeramente distintas a `.aviso-flash` para el mismo
color) — y acotando `.aviso-compartido` a su único uso real restante (el
panel de confirmación de Inventario). `pos-temas.css` se actualizó en el
mismo cambio (el override de tema oscuro de `.error` pasó a apuntar a
`.aviso-flash.flash-error`, porque `caja.php` y el widget compartido de
marcar asistencia usan esa clase dentro de la Caja con tema). Ver
`docs/CAMBIOS.md` para el detalle de archivos tocados.

**Cuidado al escribir comentarios CSS largos sobre estas clases**: un
comentario `/* ... */` que mencione nombres de clase con `*` y `/` pegados
(ej. `.pem-*/.mp-verif-*` para separar varios nombres) puede contener sin
querer la secuencia literal `*/`, que **cierra el comentario antes de
tiempo** — el resto del comentario queda como CSS inválido y arrastra a la
regla real que viene después (pasó una vez acá mismo: dejó sin estilos a
`.aviso-flash` entero durante un rato, con bordes rectos y sin margen,
hasta que se encontró y corrigió). Para separar nombres de clase en un
comentario, usar una coma o la palabra "y", nunca pegar `*` justo antes de
`/`.

## Contexto

`admin.minimark.cl` es el **dashboard web** que centraliza las facturas de todos
los negocios (almacenes) en un solo lugar. **Desde 2026-12-10 la carga de
facturas es 100% directa en la web** (botón "Agregar factura" en
`panel_facturas.php`, con lectura de IA — ver «Facturas: subida directa con
IA» más abajo): se sube el PDF, la IA lee los datos, se revisan y se guardan,
sin pasar por ningún programa externo. **La antigua sincronización desde la
app de escritorio de Python (tokens por PC, `api/facturas.php`) se retiró por
completo** (ver «Qué NO hacer aquí»); las facturas que habían llegado por esa
vía siguen intactas (`facturas.origen = 'sync'`), solo que ya no entran
facturas nuevas por ahí. La app de Python (`src/`) sigue existiendo en el
repo — su retiro se evalúa aparte — pero la web ya no depende de ella para
nada.

El idioma de todo (código, comentarios, UI, commits) es **español**. Mantenerlo.

## Stack

- **PHP 8.4** (`ea-php84` en HostGator), **sin frameworks**. PHP plano + PDO.
- **MySQL** (utf8mb4, InnoDB). Acceso siempre vía **prepared statements** (PDO con
  `ATTR_EMULATE_PREPARES => false`).
- Front: HTML server-rendered + un solo `assets/estilo.css`. JS mínimo e inline
  (toggle del sidebar, acordeón de Administración). Sin build, sin npm, sin SPA.
- Hosting: **HostGator (cPanel)**, subdominio `admin.minimark.cl`. Despliegue
  **manual**: subir archivos por el Administrador de archivos de cPanel.

## Cómo se despliega (importante)

No hay CI/CD. El flujo real es: editás los archivos en `web/`, los commiteás, y
**el usuario sube manualmente los archivos cambiados** al servidor por cPanel.
Por eso, cuando termines un cambio, **dile al usuario exactamente qué archivos
subir** (ruta relativa dentro de `web/`). No asumas que un cambio está "en
producción" hasta que el usuario lo confirme.

Detalle completo (archivos a subir, migraciones, verificación) en `web/docs/DESPLIEGUE.md`.

## Arquitectura de archivos

```
web/
├── index.php            PUNTO DE ENTRADA ÚNICO de todo el panel (Fase 19). El único
│                        archivo real que atiende pantallas en la raíz — crea el Router
│                        y lo despacha según app/routes.php (ver «El Router» más abajo)
├── config.php           ← credenciales MySQL + setup_key. NO se sube a git (gitignored)
├── config.ejemplo.php   plantilla de config.php
├── .htaccess            HTTPS forzado + seguridad + reescribe todo lo que no sea un
│                        archivo real hacia index.php
│
├── lib/                 (19 archivos PHP — lógica de negocio compartida, la mayoría envuelta
│   │                    por un Modelo de app/, ver más abajo)
│   ├── db.php           obtener_pdo() (singleton PDO), cargar_config(), responder_json()
│   ├── auth.php         login/sesión + control de acceso por negocio + bloqueo de intentos
│   ├── permisos.php     matriz RBAC rol→módulos + exigir_permiso()
│   ├── ui.php           layout compartido (sidebar, footer) + helpers de formato + íconos SVG
│   ├── productos.php    carga del catálogo Excel (propio o de Eleventa) + importación con
│   │                    vista previa + unificación de catálogos + búsqueda de productos
│   ├── gastos.php       helpers del módulo Gastos (categorías, totales)
│   ├── pos.php          TODA la lógica de negocio del POS: caja, ventas, promociones,
│   │                    inventario, compras y cortes (registrar_corte()) — sigue siendo la
│   │                    única fuente de verdad del SQL del POS; los Modelos de app/ son
│   │                    envoltorios sobre estas funciones, no una reescritura (ver abajo)
│   ├── auditoria.php    registrar_auditoria() + cambios_json() (antes/después)
│   ├── factura_ia.php   lectura de cabecera de una factura con IA (Claude), llamada
│   │                    directo por streams desde "Agregar factura" (ver «Facturas: lectura
│   │                    con IA en tres estados» más abajo)
│   ├── ia_modelos.php   ÚNICO lugar del modelo de IA: predeterminado, opciones y precios
│   ├── factura_validacion.php  comprobaciones sin IA de lo leído (RUT, montos, fechas) y
│   │                    clasificación en verde, amarillo o rojo. Funciones puras
│   ├── mercadopago.php, mercadopago_point.php, instalador.php  (ver sus secciones)
│   ├── imagen_pdf.php   fotos de una factura → un PDF, en PHP puro (ver «Facturas: subir
│   │                    imágenes»)
│   ├── cifrado.php      cifrar_secreto()/descifrar_secreto() (AES-256-GCM) — guarda la
│   │                    clave de la API de IA cifrada en BD (ver módulo Configuración)
│   ├── respaldo_bd.php  generar_respaldo_bd() — respaldo manual de la BD en PHP puro
│   │                    (sin mysqldump/exec), ver módulo Configuración
│   ├── version.php      VERSION_WEB — fuente única de la versión mostrada en el footer
│   ├── asistencia_excel.php  informes de Asistencia en PDF/Excel (módulo Asistencia)
│   └── esquema.sql      definición de todas las 66 tablas MySQL — ver «Modelo de datos»
│                        más abajo para el inventario completo
│
├── app/
│   ├── bootstrap.php      arranque: autoload, errores, sesión
│   ├── routes.php         TABLA DE RUTAS completa: qué dirección va a qué Controlador
│   │                      (ver «El Router» más abajo)
│   ├── Core/              Config, Database, Request, Router, Session, View, helpers.php
│   ├── Controllers/       (40 archivos) un Controlador por pantalla migrada, o por grupo de
│   │                      pantallas relacionadas: Auth, Home, Base (clase padre) + POS
│   │                      (Pos, PosApi, Caja) + Fiados + Gastos + Facturas + FacturaIa (JSON) +
│   │                      Negocios + Usuarios + Ingresos + Herramientas (Herramientas,
│   │                      Productos, Etiquetas, Ofertas, Catalogo, MigracionDepartamentos) +
│   │                      Inventario + Compras + Proveedores + PortalProveedor +
│   │                      Promociones + Reposicion + ReposicionApi + Avisos +
│   │                      Configuracion + Reportes + VerPdf + Asistencia (AsistenciaApi,
│   │                      AsistenciaCierre, AsistenciaCorreccion, AsistenciaPlanilla,
│   │                      AsistenciaReportes, MiAsistencia, Trabajadores)
│   ├── Models/            (35 archivos) envoltorios sobre lib/pos.php (CajaSesion, Venta,
│   │                      Promocion, Inventario, Compra) + PrecioFV, Cliente, Home, Usuario,
│   │                      Factura, FacturaTemporal (archivos de `_tmp/`, sin tabla),
│   │                      Negocio, Respaldo y Producto (SQL propio, salvo Producto
│   │                      que además envuelve lib/productos.php) + Gasto (envuelve
│   │                      lib/gastos.php para lo que ya existía ahí, SQL propio para el
│   │                      resto) + Corte, Auditoria, Aviso, Configuracion,
│   │                      DispositivoAutorizado, Reposicion, Reporte, Trabajador y los 4 de
│   │                      Asistencia (AsistenciaCalculo, AsistenciaCierre,
│   │                      AsistenciaCorreccion, AsistenciaReporte) — SQL propio, sin
│   │                      equivalente en lib/
│   ├── views/             (33 carpetas, una por pantalla o grupo) caja/, pos/, inventario/,
│   │                      compras/, promociones/, precios_fv/, fiados/, gastos/, auth/,
│   │                      home/, usuarios/, facturas/, negocios/, ingresos/, herramientas/,
│   │                      productos/, etiquetas/, ofertas/, catalogo/, proveedores/,
│   │                      portal_proveedor/, avisos/, configuracion/, reposicion/,
│   │                      migracion_departamentos/, trabajadores/, mi_asistencia/,
│   │                      asistencia_planilla/, asistencia_reportes/, asistencia_cierre/,
│   │                      asistencia_correcciones/, reportes/ y partials/ (ver abajo).
│   │                      ver_pdf.php no tiene vista (responde el PDF directo)
│   └── views/partials/    2 fragmentos sin Controlador propio, incluidos con require directo
│                          desde más de una vista: `contador_caja.php` (calculadora de
│                          billetes/monedas, compartida por Caja y Herramientas) y
│                          `asistencia_marcar.php` (widget de marcación, compartido por POS,
│                          Caja y Mi asistencia). Hasta el 2026-12-20 vivían en dos carpetas
│                          distintas (`app/partials/` + `app/views/partials/`, inconsistencia
│                          encontrada en la auditoría de 2026-12-17) — unificadas acá en la
│                          auditoría de organización previa a producción.
├── sw.js                service worker: la caja abre y vende sin internet
├── manifest.webmanifest hace la caja instalable como aplicación
│
├── uploads/
│   └── precios_fv/        fotos de Frutas y Verduras (WebP, nombre aleatorio). Servido
│                          directo pero sin poder ejecutar nada (uploads/.htaccess)
│
├── documentos/           todo lo que no es código: facturas sincronizadas + sus respaldos
│                        (Fase 21 de la migración). Una sola regla en su .htaccess
│                        (Require all denied) protege las dos subcarpetas de adentro
│   ├── facturas/          PDFs sincronizados (+ los subidos por "Agregar factura"), en
│   │                      {slug del negocio}/{año}/{mes}/{uuid}.pdf — el año/mes son los
│   │                      de la FECHA DE LA FACTURA, no de cuándo se sincronizó/subió
│   │                      (FacturaIaController arma la ruta así; gitignored salvo .gitkeep)
│   │   └── _tmp/           PDFs recién subidos (o armados con fotos) en "Agregar factura",
│   │                      mientras se revisan los datos — FacturaIaController los
│   │                      mueve a su carpeta final al guardar, o los borra solo si pasan
│   │                      24h sin confirmarse (no se versiona, se crea solo)
│   ├── reportes/          imágenes de «Reportes y sugerencias», en {id}/{al azar}.jpg (se crea
│   │                      sola, gitignored; NO entra en los respaldos automáticos)
│   └── respaldos/         zips de respaldo de documentos/facturas/ (scripts/respaldo_pdfs.php,
│                          gitignored salvo .gitkeep)
├── logs/                log de errores de PHP (app/bootstrap.php y lib/db.php escriben acá:
│                        logs/app.log, gitignored). Bloqueado por .htaccess
│
├── docs/                 toda la documentación que no es código (nada de esto se ejecuta ni
│   │                     se sirve por la web — FilesMatch "\.md$" en .htaccess las bloquea
│   │                     igual). 9 documentos a propósito, cada uno con un rol distinto y
│   │                     sin solaparse entre sí (ampliado 2026-12-17, antes eran 7):
│   ├── bitacora-migracion.md       registro fase por fase de la migración a capas — el
│   │                               "cómo y por qué" se llegó a la arquitectura actual
│   ├── CONTRATO.md                 HISTÓRICO: formato del antiguo contrato de sincronización con
│   │                               la app de Python, retirado el 2026-12-10 (ver banner arriba)
│   ├── DESPLIEGUE.md                guía de despliegue manual por cPanel (única fuente de
│   │                               verdad operativa; MIGRACION_POS.md la referencia, no la repite)
│   ├── POS_DISENO.md                diseño y decisiones de negocio del módulo Ventas/POS — leer
│   │                               antes de tocar nada ahí (la arquitectura técnica vigente
│   │                               está en CLAUDE.md, no acá, para no tener dos fuentes)
│   ├── INSTALAR_POS.md             instalación del POS en un PC (modo kiosco incluido)
│   ├── MIGRACION_POS.md            guía para migrar un negocio desde Eleventa al POS propio
│   ├── ASISTENCIA_DISENO.md        diseño y decisiones del módulo Asistencia (Fases 1-8, completo) — leer
│   │                               antes de tocar fichas/jornadas/turnos/reportes/cierre
│   ├── SEGURIDAD.md                NUEVO (2026-12-17): índice de mecanismos de seguridad
│   │                               (auth, RBAC, cifrado, CSRF, auditoría) — qué existe y
│   │                               dónde, sin repetir el detalle técnico de este archivo
│   ├── CAMBIOS.md                  NUEVO (2026-12-17): bitácora de hitos importantes, con
│   │                               fecha, para no depender solo de leer todo CLAUDE.md para
│   │                               saber "cuándo pasó qué" — git log/tags son la fuente exacta
│   └── propuestas/                 diseños y propuestas, con su maqueta HTML
│                                   (bloqueada por su .htaccess). inicio-administrador/ e
│                                   inicio-administrador-v2/ = propuestas anteriores del Inicio,
│                                   descartadas (se conservan como historia).
│                                   inicio-administrador-v3/ = diseño elegido por el dueño
│                                   (referencia-Minimark-A-Locales.html), IMPLEMENTADO en local el
│                                   2026-12-30: ver «Inicio del administrador». Trae capturas/
│                                   facturas-con-foto/ = subir imagen o tomar foto en
│                                   «Agregar factura» (2026-12-30): etapas 1 a 4 hechas en local,
│                                   falta medir con IA real y publicar (5)
│                                   reportes-y-sugerencias/ = capturas del módulo ya implementado
│                                   producto-form/ = maqueta aprobada y capturas de Nuevo/Editar producto
│                                   ventana-cobrar/ = maqueta aprobada y capturas de la ventana Cobrar,
│                                   IMPLEMENTADA en local el 2026-12-30: ver «Ventana Cobrar»
│
├── scripts/              utilidades de consola (guardadas con PHP_SAPI !== 'cli')
│   ├── smoke.php                   prueba de humo: recorre las rutas clave y compara
│   ├── prueba_inicio_admin.php     cálculos, avisos y permisos del Inicio, en una copia aislada
│   ├── prueba_reportes.php         reportes y sugerencias, en una copia aislada
│   ├── prueba_producto_form.php    Nuevo/Editar producto y su calculadora, en una copia aislada
│   ├── prueba_costos.php           ganancia, IVA, Excel, compras y cantidades, en una base aislada
│   ├── prueba_actualizacion.php    instala una versión antigua, extrae el ZIP, migra y compara
│   ├── empaquetar.php              arma el ZIP de producción (lista blanca de archivos)
│   ├── prueba_cobrar.php           ventana Cobrar y máquina, con Mercado Pago simulado
│   ├── prueba_factura_foto.php     facturas con imágenes, en una copia aislada con IA simulada
│   ├── comparar_lectura.php        mide la lectura anterior contra la actual (--ejecutar tiene
│   │                               costo de IA); comparacion/ guarda la versión anterior congelada
│   └── respaldo_pdfs.php           respalda documentos/facturas/ a documentos/respaldos/ (cron diario)
│
└── migrar.php            único utilitario que queda en el servidor — aplica cambios de
                          esquema a una BD existente. A diferencia de los demás (todos ya
                          borrados, del repo y del servidor — 2026-11-08: setup.php,
                          crear_admin.php, crear_admin_form.php, reset_facturas.php), SÍ
                          conviene dejarlo: es idempotente (solo aplica lo que falta) y se
                          vuelve a necesitar cada vez que el esquema cambia. Fuera del
                          Router (igual que estaba api/facturas.php, retirado 2026-12-10).
                          (procesar_cortes.php, el worker del cron de Eleventa, se retiró
                          2026-11-14 — ver módulo Ingresos más abajo)
```

**Dónde quedó cada pantalla** (todas corren a través de `index.php` + el Router — ver
«El Router» abajo — ninguna tiene ya un archivo físico propio):

| Dirección (URL) | Controlador → método |
|---|---|
| `/` | redirige a `home.php` o `login.php` según haya sesión |
| `login.php` / `logout.php` | `AuthController::login` / `logout` |
| `home.php` / `home_datos.php` | `HomeController::index` / `datos` (JSON, solo el Inicio del administrador) |
| `ver_pdf.php` | `VerPdfController::index` |
| `usuarios.php` | `UsuariosController::index` |
| `panel_facturas.php` / `factura.php` | `FacturasController::panel` / `detalle` |
| `factura_ia.php` | `FacturaIaController::index` (JSON: `accion=analizar`\|`guardar`\|`descartar` — llamado desde la ventana "Agregar factura" de `panel_facturas.php`, sin pantalla propia) |
| `negocios.php` / `negocio_form.php` / `negocio_panel.php` | `NegociosController::index` / `formulario` / `panel` |
| `fiados.php` / `cliente_form.php` / `cliente.php` / `estado_cuenta_imprimir.php` | `FiadosController::listado` / `formulario` / `ficha` / `estadoCuenta` |
| `gastos.php` / `gasto_form.php` / `categorias_gasto.php` | `GastosController::panel` / `formulario` / `categorias` |
| `ingresos.php` / `corte.php` | `IngresosController::panel` / `detalle` |
| `herramientas.php` / `herramienta_caja.php` | `HerramientasController::tablero` / `caja` |
| `productos.php` (menú propio) / `herramienta_productos.php` / `producto_form.php` / `historial_productos.php` / `herramienta_unificar_productos.php` / `producto_exportar.php` | `ProductosController::listado` / `panel` / `formulario` / `historial` / `unificar` / `exportar` |
| `herramienta_etiquetas.php` / `etiquetas_imprimir.php` / `productos_buscar.php` | `EtiquetasController::formulario` / `imprimir` / `buscarJson` |
| `herramienta_ofertas.php` / `ofertas_imprimir.php` | `OfertasController::formulario` / `imprimir` |
| `herramienta_catalogo.php` / `catalogo_buscar.php` | `CatalogoController::index` / `buscarJson` |
| `pos.php` / `pos_api.php` | `PosController::index` / `PosApiController::index` |
| `caja.php` | `CajaController` — único caso especial: la ruta es una función que elige `abrir`/`movimiento`/`cerrar`/`index` según el `accion` del POST, igual que antes lo elegía el archivo puente |
| `inventario.php` / `compras.php` / `promociones.php` | `InventarioController` / `ComprasController` / `PromocionesController` |
| `precios_fv.php` / `precios_fv_imprimir.php` | `PreciosFvController::index` / `imprimir` |
| `reposicion.php` / `reposicion_solicitud.php` / `reposicion_api.php` | `ReposicionController::index` / `detalle` / `ReposicionApiController::index` |
| `reportes.php` / `reporte.php` / `reportes_api.php` / `reporte_imagen.php` | `ReportesController::index` / `ficha` / `api` (JSON y fragmentos) / `imagen` |

Lista exacta y siempre actualizada: `app/routes.php`.

## Arquitectura del POS (capas)

**Todo** `web/` sigue el patrón Router → Controlador → Modelo → Vista
descrito en esta sección y en «El Router (punto de entrada único)» más
abajo, salvo el script de infraestructura sin sesión `migrar.php` (ver el
banner del principio de este archivo). El nombre de la sección quedó de cuando
solo era el POS; el patrón que describe aplica igual a cualquier
pantalla. El cómo y por qué se llegó acá, fase por fase, está en
`web/docs/bitacora-migracion.md`.

**Una visita a `pos.php` (o cualquiera de las otras):**
el navegador pide `pos.php` (misma dirección de siempre) → el `.htaccess` ve
que no hay un archivo real con ese nombre y manda todo a `index.php` →
`index.php` arma el Router, carga `app/routes.php` (ahí está registrado que
`/pos.php` va a `PosController::index`) y lo despacha → `index()` lee la
sesión/permiso, llama a los Modelos, elige la Vista →
`View::render('pos/index', [...])` → HTML con `h()`/`e()` en cada salida.
Ver «El Router (punto de entrada único)» más abajo para el detalle completo.

- **Ya no hay un archivo físico por pantalla** (hasta el 2026-11-09 cada
  pantalla tenía su "archivo puente" de 10-20 líneas en la raíz de `web/`,
  hoy borrados — ver Fase 19 en el plan). Si algo se ve raro en una
  pantalla, el primer lugar para mirar es su entrada en `app/routes.php`
  (¿está registrada? ¿apunta al método correcto?) y después el Controlador.
  `caja.php` es la única ruta "especial": en vez de `[Controlador, 'metodo']`
  registra una función que hace el mismo `match()` de un `accion` del
  `$_POST` que antes hacía el archivo puente, porque `CajaController` separa
  `abrir()`/`movimiento()`/`cerrar()` en vez de una sola función.
- **Los Modelos son envoltorios sobre `lib/pos.php`, no una reescritura**
  (decisión tomada en el corte de Caja, Fase 6): `App\Models\Venta::registrar()`
  por dentro llama a `\registrar_venta()` de `lib/pos.php`. Esto fue intencional
  para no mover 1.500 líneas de golpe; significa que **el SQL real del POS sigue
  viviendo en `lib/pos.php`** — para entender o cambiar una regla de negocio del
  POS (cómo se calcula el vuelto, cómo se aplica una promoción), hay que mirar
  ahí, no en `app/Models/`. **Excepciones:**
  `App\Models\PrecioFV` (Frutas y Verduras) y `App\Models\Cliente` (Fiados)
  tienen su SQL propio — no envuelven nada de `lib/pos.php` porque no existía
  código viejo de POS para esas pantallas (Frutas y Verduras venía de su
  propio módulo, reescrito desde cero a pedido del dueño; Fiados nunca tuvo
  equivalente en el POS). `App\Models\Gasto` es **mixto**: envuelve
  `lib/gastos.php` para lo que ya existía ahí (categorías, totales/desglose
  del período — `home.php` y `negocio_panel.php` usan esas mismas funciones,
  uno directo y el otro a través del Modelo, así que `lib/gastos.php` NO se
  tocó), y usa SQL propio para el CRUD de gastos/categorías que antes vivía
  suelto dentro de cada pantalla. `App\Models\Home`, `App\Models\Usuario`, `App\Models\Factura` y
  `App\Models\Negocio` también son SQL propio — no hay nada en `lib/` que
  envolver para el tablero de inicio, la gestión de usuarios, las facturas
  (`Factura` nació chico, solo con `paraPdf()` para `ver_pdf.php`, y se
  completó al migrar el módulo Facturas — ver Fase 15 en el plan) ni los
  negocios. `Negocio` reutiliza `Home::ventasPorDia()`/`comprasPorNegocio()`
  y `Gasto::totalPeriodo()`/`porCategoria()` en vez de duplicar esas
  consultas para `negocio_panel.php`. `App\Models\Corte` (Ingresos) es SQL
  propio puro — hasta 2026-11-14 envolvía `lib/eleventa.php` para parsear
  los correos de Eleventa, pero ese flujo se retiró por completo (ver
  módulo Ingresos más abajo); `registrar_corte()`, que antes vivía ahí,
  se movió a `lib/pos.php` porque el único que la llama hoy es el POS.
- **CSRF** (`campo_csrf()` en cada formulario, `Session::csrfValido()` en cada
  POST) existe **solo en las pantallas migradas que tienen formularios que
  escriben en la base de datos** (POS + Fiados + Gastos + Usuarios +
  Negocios + Ingresos + Herramientas, salvo `negocio_panel.php` que es de
  solo lectura) — es el hallazgo H3 de la auditoría, cerrado pantalla por
  pantalla durante la migración original y extendido módulo por módulo
  después. La mayoría lo valida vía `BaseController::verificarCsrf()`;
  `pos_api.php` y `precios_fv.php` no extienden `BaseController` (responden
  JSON/multipart, no redirigen) y llaman `Session::csrfValido()` directo.
  **Las pantallas de solo lectura no llevan CSRF**
  (`login.php`/`logout.php`/`ver_pdf.php`/`panel_facturas.php`/`factura.php`/
  `negocio_panel.php`/`corte.php`/`herramienta_catalogo.php`: nada que
  proteger, no hay formularios con estado — login no tenía CSRF en el
  código viejo tampoco, por decisión consciente: un login forzado por CSRF
  no le sirve a un atacante sin la contraseña). **Tampoco lo llevan
  `etiquetas_imprimir.php`/`ofertas_imprimir.php`**: reciben un POST pero no
  persisten nada en la base de datos, solo arman una página para imprimir o
  guardar como PDF — mismo criterio que `precios_fv_imprimir.php`.
  `AuthController` no extiende `BaseController`;
  `VerPdfController`/`FacturasController` lo extienden solo por
  `exigirPermiso()`; `NegociosController::panel()` usa
  `BaseController::exigirSesion()` (como `HomeController`) porque cualquier
  rol con acceso a ese negocio puede entrar, no solo admin.
- **`app/views/pos/index.php` y `app/views/pos_api` no existen como tal** —
  `pos_api.php` no tiene Vista (responde JSON); `precios_fv.php` tampoco
  (responde JSON), salvo `precios_fv_imprimir.php` que sí (`precios_fv/imprimir.php`).
  El resto de las vistas usan `cabecera_dashboard()`/`pie_dashboard()` de
  `lib/ui.php`, igual que cualquier página del panel viejo; `pos.php` NO
  (pantalla "de trabajo" en modo kiosco, sin sidebar — ver más abajo). El
  popup de Frutas y Verduras vive adentro de `app/views/pos/index.php`, no en
  una vista propia: es parte de la pantalla de Venta, no una pantalla aparte.
- **`public/` se eliminó por completo (2026-12-03)**: durante la migración
  (Fases 4-8) sirvió para probar cada pantalla nueva en paralelo bajo
  `/public/...` sin tocar lo que atendía producción; su propio `.htaccess`
  dejaba por escrito que nunca llegó a ser lo que servía el dominio real.
  Para cuando terminó la migración (Fase 19) había quedado solo como
  diagnóstico aislado del esqueleto (autoload/BD/sesión), sin sesión ni
  chequeo de permiso — alcanzable sin login escribiendo
  `/public/index.php` a mano, y mostraba de paso el conteo de negocios
  registrados y los primeros caracteres del token CSRF de quien lo
  visitara. Encontrado en una auditoría de seguridad; se confirmó antes de
  borrarlo que nada del Router, de ningún Controlador ni de ninguna vista
  lo requería (la migración a capas ya había terminado hace rato, y
  `index.php` de la raíz es el único punto de entrada real desde la
  Fase 19 — ver más abajo).

**Para agregar una acción nueva a una pantalla ya migrada**: agregar el método
al Modelo (envolviendo una función de `lib/pos.php`, `lib/gastos.php`
o `lib/productos.php` si ya existe ahí, o SQL propio si
no), el método o rama `accion` al Controlador, y el formulario con
`campo_csrf()` a la Vista — **la ruta ya existe** si la pantalla ya existía,
no hace falta tocar `app/routes.php`. **La migración a capas terminó**
(2026-11-09): todo `web/` sigue este patrón salvo el script de
infraestructura sin sesión `migrar.php`. Bitácora completa en
`web/docs/bitacora-migracion.md`.

## El Router (punto de entrada único)

Desde la Fase 19 (2026-11-09) ya no hay un archivo real por pantalla en la
raíz de `web/`. En su lugar:

1. **`.htaccess`** (al final del archivo) reescribe cualquier dirección que
   NO sea un archivo o carpeta real existente hacia `index.php`, sin
   cambiar la URL que ve el navegador (`RewriteCond %{REQUEST_FILENAME}
   !-f` / `!-d`, sin flag `[R]`). Los archivos reales (CSS, imágenes,
   `uploads/`, `migrar.php`, `config.php`) se siguen sirviendo directo,
   nunca pasan por acá.
2. **`index.php`** (la raíz) crea un `App\Core\Router`, incluye
   `app/routes.php` (que registra ahí todas las direcciones) y despacha
   según `Request::metodo()` + `Request::ruta()`. Si ninguna ruta hace
   match, responde 404 de verdad.
3. **`App\Core\Request::ruta()`** calcula la dirección a matchear
   descontando sola la carpeta donde vive `index.php` (vía
   `dirname($_SERVER['SCRIPT_NAME'])`): da lo mismo si el sitio vive en la
   raíz del dominio (producción) o en una subcarpeta como
   `http://localhost/minimark/` (XAMPP local) — no hay que configurar nada
   al desplegar.
4. **`App\Core\Router`** solo entiende rutas estáticas (`/gastos.php`) y con
   parámetros (`/cliente/{id}`, sin usar hoy pero soportado); escapa los
   tramos literales con `preg_quote` para que, por ejemplo, el `.` de
   `.php` no matchee cualquier carácter.
5. **`app/routes.php`** es la tabla completa, agrupada por módulo. Cada
   línea es `$ambos('/direccion.php', [Controller::class, 'metodo']);` —
   `$ambos()` registra la misma ruta en GET y POST porque los archivos
   puente de antes respondían a cualquier método (cada Controlador decide
   adentro qué hacer según `Request::metodo()`, eso no cambió). La única
   ruta que no es `[Controlador, 'metodo']` es `/caja.php`, que registra una
   función (ver arriba).

**Para agregar una pantalla nueva** (no una acción a una ya existente, ver
el párrafo de arriba): crear el Controlador/Modelo/Vista como siempre, y
agregar su línea en `app/routes.php` con `$ambos()`. No hace falta tocar el
`.htaccess` ni `index.php`.

## Modelo de datos (MySQL)

Definición canónica en `lib/esquema.sql`.

> **Inventario completo verificado (2026-12-30): son 66 tablas** (59 hasta
> la ronda anterior + `mp_point_terminal` + `caja_terminal_predeterminada` +
> `mp_point_orden`, ver "Mercado Pago Point" más abajo, + `ventas_fuera_cierre` + las 3 de
> «Reportes y sugerencias»). Esta lista existe
> porque la descripción módulo por módulo de más abajo, aunque detallada,
> **nunca fue un inventario exhaustivo** — varias tablas de apoyo (ej.
> `intentos_login`, `producto_stock`, `aviso_horarios`) solo se mencionan
> de pasada o ni se nombran en el texto. Si alguna vez una cuenta de
> tablas no da 66, es señal de que el esquema cambió sin actualizar esta
> lista — a revisar primero acá.
>
> | Módulo | Tablas |
> |---|---|
> | Negocios y usuarios (4) | `negocios`, `usuarios`, `usuario_negocio`, `intentos_login` (bloqueo de intentos de login fallidos) |
> | Facturas (2) | `facturas`, `detalle_factura` |
> | Fiados (3) | `clientes`, `fiados`, `abonos` |
> | Auditoría (1) | `auditoria` |
> | Ingresos / cortes de caja (6) | `correos_corte` (histórico, solo lectura), `cajeros`, `cortes`, `corte_movimientos`, `corte_departamentos`, `corte_proveedores` |
> | Productos y catálogo (9) | `productos`, `producto_stock`, `producto_cargas`, `producto_unificaciones`, `producto_unificacion_items`, `producto_importaciones`, `producto_importacion_items`, `categorias_producto`, `producto_proveedor` |
> | Gastos (2) | `categorias_gasto`, `gastos` |
> | Frutas y Verduras (1) | `precios_fv` |
> | POS: caja / ventas / promociones (9) | `caja_sesiones`, `caja_movimientos`, `ventas`, `venta_items`, `venta_pagos`, `ventas_espera`, `ventas_revision`, `ventas_fuera_cierre`, `promociones` |
> | Inventario (1) | `inventario_movimientos` |
> | Proveedores y Compras (3) | `proveedores`, `compras`, `compra_items` |
> | Avisos (3) | `avisos`, `aviso_horarios`, `aviso_negocio` |
> | Reposición entre sucursales (4) | `reposicion_solicitudes`, `reposicion_items`, `reposicion_eventos`, `reposicion_evento_visto` |
> | Configuración (1) | `configuracion` (fila única, id=1: IA, respaldos) |
> | Asistencia (9) | `trabajadores`, `jornadas_contractuales`, `patrones_turno`, `turnos_programados`, `jornadas_trabajador`, `correcciones_asistencia`, `cierres_asistencia`, `cierre_asistencia_detalle`, `dispositivos_autorizados` |
> | Mercado Pago (5) | `negocio_mercadopago`, `transferencia_reservas`, `mp_point_terminal`, `caja_terminal_predeterminada`, `mp_point_orden` |
> | Reportes y sugerencias (3) | `reportes`, `reporte_imagenes`, `reporte_historial` |
>
> El detalle de cada tabla (columnas, relaciones, reglas de negocio) sigue
> viviendo en la descripción de su módulo, más abajo en este documento — esta
> tabla es solo el índice para poder contar/verificar de un vistazo.

- **`negocios`** — perfil de cada almacén: `slug` (único, identificador corto),
  `nombre`, `rut`, `telefono`, `direccion`, `correo`, `activo`. Se desactiva sin
  borrar (`activo=0`).
  - **Color identificativo propio (2026-12-11)**: columna `color VARCHAR(7)
    NULL` (`#rrggbb`). Antes el color de un negocio en las tablas (chips de
    `chip_negocio()`) salía siempre de `color_por_id()` (determinístico por
    id, cíclico sobre `Usuario::PALETA`); ahora se puede elegir a mano desde
    "Editar negocio" (`negocios/formulario.php`): paleta fija de 8 círculos
    (`App\Models\Negocio::PALETA`), con vista previa en vivo del chip. El
    servidor valida el color recibido contra esa misma lista
    (`NegociosController::formulario()`) — nunca confía en lo que mande el
    navegador. **Los negocios existentes conservaron su color de siempre**:
    la migración (`migrar.php`) calcula el color de respaldo con el mismo
    algoritmo que ya usaba `color_por_id()` (copia literal de
    `Usuario::PALETA`, porque `migrar.php` corre fuera del autoload y no
    puede referenciar esa clase), así ninguno cambió de color al aplicar el
    cambio. `lib/ui.php::chip_negocio()` resuelve el color con un nuevo
    helper cacheado por request (`colores_negocio()`, una sola consulta
    `SELECT id, color FROM negocios`) y solo cae a `color_por_id()` si el
    negocio no tiene uno propio asignado — así los 7 lugares que ya llamaban
    `chip_negocio()` (Caja, Auditoría, Facturas, Gastos, Ingresos,
    Proveedores) heredan el color configurado sin que se les tocara el
    código.
- **`usuarios`** — `email` (único), `password_hash` (bcrypt vía `password_hash()`),
  `nombre`, `rol` (`admin` | `sucursal`).
- **`usuario_negocio`** — tabla puente N:N. Qué negocios ve cada usuario `sucursal`.
  El `admin` ve todos sin necesitar filas aquí.
- **`facturas`** — el espejo de cada factura sincronizada en su momento por la
  antigua app de Python, más (desde 2026-11-12, y única vía desde que se
  retiró la sincronización el 2026-12-10) las subidas directo en la web.
  `uuid_local` (CHAR(36) **UNIQUE**) es la clave de idempotencia: para una
  sincronizada es el mismo UUID que generó el PC en su día; para una subida
  web lo genera la propia web (`Factura::crearDesdeWeb()`), no viene de
  ningún PC. **Soft-delete** vía `eliminada_en` (no se borra físicamente).
  `origen` (`sync` | `web`) distingue el camino de llegada; `creada_por`
  (FK→usuarios, NULL en las sincronizadas) guarda qué usuario la subió.
  `lectura_ia` (JSON, NULL en las anteriores al 2026-12-30) guarda qué leyó la IA,
  los avisos, lo que se corrigió a mano, los montos y el consumo. Ver
  «Facturas: subida directa con IA» más abajo para el único camino vigente.
- **`detalle_factura`** — líneas de producto de una factura (relación con
  `ON DELETE CASCADE`). Las facturas subidas por web no llenan esta tabla
  todavía (ver más abajo, "queda para una segunda etapa").

**Retiro de la sincronización por tokens (2026-12-10).** Las tablas
`maquinas` y `sync_log`, el endpoint `api/facturas.php`, la pantalla
"Tokens (PCs)" (`negocio_tokens.php` / `NegociosController::tokens()` /
`Negocio::maquinasDe()`/`crearMaquina()`/`eliminarMaquina()`) y el bloque CSS
`.token-*` se eliminaron por completo: la app de escritorio de Python ya no
sube facturas a esta web (su retiro completo se evalúa aparte; ver
`web/docs/CONTRATO.md`, que queda como registro histórico del contrato que
tuvieron). Las facturas que ya habían llegado por esa vía (`origen='sync'`)
y sus PDFs no se tocaron. `web/migrar.php` tiene el `DROP TABLE` de las dos
tablas (idempotente); una instalación nueva ya no las crea
(`lib/esquema.sql`).

**Facturas: subida directa con IA** (botón "Agregar factura" en
`panel_facturas.php` + `factura_ia.php`, 2026-11-12). Es la **única** vía de
carga de facturas desde el 2026-12-10 (antes convivía con la sincronización
del programa de escritorio, ya retirada — ver arriba).
- **Todo pasa dentro de `panel_facturas.php`, sin navegar a otra pantalla**
  (pedido explícito del dueño). "Agregar factura" abre una ventana con «Subir
  archivo» (un PDF, o hasta 5 imágenes; el tipo se reconoce solo y no se pueden
  mezclar) y, únicamente en celulares y tabletas, «Tomar fotografía». Ver «Facturas: subir imágenes» más abajo.
- **`FacturaIaController`** (`factura_ia.php`, POST, JSON — no extiende
  `BaseController`: cualquier falla de sesión/permiso/CSRF responde JSON con su
  código HTTP) tiene tres acciones:
  - `accion=analizar` — recibe `pdf` o `imagenes[]`, deja **un PDF** en
    `documentos/facturas/_tmp/` y le pide a la IA los datos de cabecera. No toca
    la tabla `facturas` todavía.
  - `accion=guardar` — recibe los datos revisados + la `solicitud`: vuelve a
    validar todo en el servidor, mueve el PDF a su carpeta final
    (`documentos/facturas/{slug}/{año}/{mes}/{uuid}.pdf`, año/mes de la fecha de
    la factura) e inserta la fila con `Factura::crearDesdeWeb()`. Si el `INSERT`
    falla, el PDF vuelve a `_tmp` y se puede reintentar.
  - `accion=descartar` — borra el temporal de una factura cancelada.
- **`lib/factura_ia.php`** — toda la lógica de IA: arma el PDF como bloque
  `document` nativo de la API de Mensajes de Anthropic (no hace falta
  renderizar páginas a imagen en PHP, a diferencia de `src/extractor.py` en
  el programa de escritorio — Claude lee el PDF completo solo). Usa
  `file_get_contents()` con un contexto HTTP en vez de `ext-curl` (no
  depender de que el hosting tenga curl habilitado; además en este XAMPP
  local Apache no la carga aunque la CLI sí). Nació como puerto de
  `src/classifier.py`, pero **desde el 2026-12-30 los dos lados son distintos a
  propósito**: `src/` conserva la lectura antigua. Ver «Facturas: lectura con IA en
  tres estados».
- **Duplicados**: `Factura::buscarDuplicada()` compara folio + RUT del
  emisor dentro del negocio, sin importar ceros a la izquierda, puntos ni guion, contra **todas** las facturas del
  negocio en la web, no solo lo escaneado en un PC. No bloquea: solo avisa
  en el pop-up: la vendedora decide si guarda igual (`confirmar_duplicada=1`).
- **Alcance de esta primera versión, a propósito**: solo cabecera
  (proveedor/razón social/RUT/folio/fecha/total/notas). El detalle de
  productos línea por línea queda para una segunda etapa — es la parte menos
  confiable de la IA, por eso en el programa de escritorio también es un paso
  manual aparte (`AnalizadorProductos`). Tampoco hay todavía "aprendizaje" de
  instrucciones por proveedor ni de alias de marca: la vendedora revisa cada
  dato igual, así que no hace falta de entrada.
- **Config**: clave `anthropic` en `config.php` (solo `api_key`) — ver
  `config.ejemplo.php`. El modelo vive en `lib/ia_modelos.php`.

**Facturas: subir imágenes** (2026-12-30, etapas 1 y 2 de
`docs/propuestas/facturas-con-foto/`). Una o varias fotos JPG/PNG se
convierten en un PDF y siguen el mismo camino de siempre: la IA, el guardado,
`ver_pdf.php`, los respaldos y las facturas antiguas no cambian. **Sin cambios de
base de datos** y sin permisos nuevos (`facturas`: admin y vendedoras).
- **Pantalla** (`assets/factura-foto.js` + `factura-foto.css`, prefijo `ff-`,
  cargados solo en `panel_facturas.php`): elegir → vista previa → leyendo →
  revisar. Con una sola foto no aparecen miniaturas ni pasos extra. Con varias:
  miniaturas numeradas, mover, reemplazar, eliminar y «+». Girar, recortar
  (propuesta automática + esquinas a mano) y aclarar son por página y se aplican
  en el navegador; se envían JPG de hasta 2000 px por lado.
- **Servidor** (`lib/imagen_pdf.php`): comprueba con `getimagesize()` antes de
  abrir, redibuja con GD (así se pierden los datos ocultos, como la ubicación) y
  arma el PDF en PHP puro, una página por foto. Límites: 5 páginas, 15 MB por
  envío, 12 megapíxeles y mínimo 300 px por lado. HEIC no se admite (GD no lo
  abre) y se avisa.
- **`solicitud`** (32 hex, la crea el navegador por cada juego de páginas): es la
  pieza que evita duplicados. Nombra el temporal, el candado (`flock`) y el
  resultado ya leído (`App\Models\FacturaTemporal`), y pasa a ser el `uuid_local`
  (UNIQUE) de la factura. Repetir un envío devuelve la lectura guardada, **sin
  volver a pagar la IA**; repetir un guardado devuelve la factura ya creada.
  Editar una página crea otra solicitud, y por lo tanto otra lectura.
- **Si algo falla**, las páginas y los datos siguen en la ventana mientras esté
  abierta: sin conexión, IA caída o sesión cerrada (se inicia en otra pestaña y se
  reintenta; el token CSRF se renueva solo). Los temporales de más de 24 h se limpian en cada `analizar`.
- **Lo leído y la moneda** salen de lo que guardó el servidor, no del navegador.
- **Columna «Documento»** (antes «PDF»), con el mismo botón «Ver». En celular ya
  se ve, como ícono; para que quepa, Estado muestra solo el punto de color.
- **Pruebas**: `php scripts/prueba_factura_foto.php` (copia, base e IA simulada
  propias; no usa la clave real ni toca datos; con `--servir` queda abierta para
  mirarla en el navegador).
- **Cámara (etapa 3)**: `<input capture="environment">`, es decir la aplicación de
  cámara del teléfono, no `getUserMedia`: da mejor enfoque y resolución, y no pide
  permiso al sitio ni exige HTTPS. A cambio no admite un marco guía encima; lo
  suplen el recorte automático y los avisos. Repetir reemplaza solo la página a la
  vista, y la anterior se conserva hasta que llega la nueva.
- **Calidad** (`assets/factura-calidad.js`, solo cuentas sobre los píxeles, sin IA
  ni red): avisa si la foto está borrosa, oscura, muy clara, con reflejo, muy
  chica, lejos o cortada. Nunca bloquea: «Volver a tomar fotografía» o «Usar de
  todas formas». Con varias páginas, «Usar las N páginas» lleva a la primera con un
  aviso sin resolver. Los límites se ajustaron con fotos **simuladas**; falta
  revisarlos con fotos reales.
- **Original**: cada página guarda la foto completa (hasta 2600 px) y el giro, el
  recorte y el aclarado se aplican aparte, así que «Deshacer» y «Restaurar
  original» siempre funcionan. Si el recorte automático dejaría letras afuera, no
  recorta. Solo la página a la vista está abierta en memoria; las demás son JPG.
  Más de 64 megapíxeles se rechaza con un aviso.
- **Borrador**: las páginas quedan en IndexedDB (`minimark-factura`) porque el
  celular puede cerrar el navegador al abrir la cámara. Es de esa pestaña y de ese
  usuario; se borra al guardar, al descartar o a las 24 h (al entrar a Facturas).
- **Probar desde un celular**: `php scripts/prueba_factura_foto.php --celular` abre
  una copia con IA simulada en `htdocs/camara`, servida por el Apache de XAMPP en la
  red Wi-Fi, y la borra al presionar Enter.
- **Más de 5 imágenes**: se rechaza la selección completa; nunca se cargan las
  primeras 5, porque quedaría una factura incompleta.
- **Pendiente**: probar en un Android y un iPhone reales, medir con unas 10 facturas
  reales (con costo, requiere autorización) y la etapa 5 (publicar).

**Facturas: lectura con IA en tres estados** (2026-12-30, etapa 4). La
prioridad del dueño: **un dato pendiente antes que un dato equivocado que parezca
seguro**. Hay una sola llamada a la IA por documento y la decisión final la toma el
servidor.
- **Lectura** (`factura_ia_leer()`, `lib/factura_ia.php`): la IA transcribe los montos
  tal como están escritos, sin calcular ni completar. Devuelve cada campo o `null`,
  una lista `dudas` (campo `dudoso` o `ilegible`, y la alternativa posible),
  `problemas` de la imagen con página y zona, el tipo de documento y el RUT y folio de
  cada página. Cualquier instrucción escrita en el papel es texto de la factura. Un
  valor en un campo declarado ilegible se descarta. **Se quitaron las segundas
  lecturas**, que cambiaban la fecha o el total sin avisar.
- **Comprobaciones** (`factura_comprobar()`, `lib/factura_validacion.php`): dígito
  verificador; que el emisor no sea el propio negocio; fecha futura, muy antigua,
  posterior al vencimiento o tomada de él; folio que coincide con la orden de compra;
  separadores mal puestos; neto + IVA + exento + impuestos − descuento = total ($2 de
  tolerancia, $5 si el total está redondeado a la decena) y total en palabras. Los
  proveedores ya registrados solo sirven para comparar y sugerir el nombre.
  **Nunca cambian un valor**: solo agregan un aviso al campo.
- **Estados** (`factura_clasificar()`): 🟢 `correcta`, sin pasos extra; 🟡 `revisar`,
  con los campos en duda destacados, su motivo y «Está correcto»; 🔴 `ilegible` o
  `no_factura`, con el problema, la página y qué hacer. No se usa el porcentaje de
  confianza que declara la IA. Un total sin nada con qué comprobarlo queda amarillo.
- **Guardar**: el servidor repite las comprobaciones sobre lo que se envía. Los campos
  principales en duda (proveedor, RUT, número, fecha, total) deben corregirse o
  confirmarse; la confirmación vale solo para ese valor exacto. Corregir no vuelve a
  llamar a la IA. Un documento rojo solo se guarda por «Completar los datos a mano»:
  queda con confianza 0,5, es decir «Revisar», hasta que el administrador lo edite.
- **Varias páginas**: las repetidas se detectan antes de gastar; las de otro folio o
  empresa detienen la lectura e indican cuál.
- **Confianza guardada**: 0,95 correcta; 0,85 con dudas resueltas; 0,6 sin algún dato
  principal; 0,5 a mano. Bajo 0,7 cuenta como «por revisar» en el Inicio.
- **Medir**: `php scripts/comparar_lectura.php` compara la versión anterior
  (`scripts/comparacion/lectura_anterior.php`, congelada) con la actual sobre
  `_privado/muestra-facturas/` y una referencia hecha a mano. Sin `--ejecutar` solo
  calcula el costo. «Anterior» se mide con Haiku 4.5 y «nueva» con el modelo actual;
  `--modelo=` cambia solo el de la nueva, sin tocar la configuración.
- **Pendiente**: precisión con facturas reales. Hasta ahora todo se probó con IA simulada.
- **Al publicar**: ejecutar `migrar.php` junto con el código (columna
  `facturas.lectura_ia`); sin ella no se puede guardar una factura.

**Facturas: modelo de IA** (2026-12-30). Decisión del dueño: **Claude Haiku 5.5**
(`claude-haiku-5-5`) es el predeterminado, sin medirlo antes con facturas reales.
- **Un solo lugar**: `lib/ia_modelos.php` define el predeterminado, los modelos que se
  ofrecen y sus precios. Lo usan la lectura, Configuración, el instalador y la
  medición. Para cambiarlo basta una línea.
- **Cuál manda**: lo elegido en Configuración (`configuracion.ia_modelo`) y, si está en
  NULL, el predeterminado. Elegir el predeterminado guarda NULL. El `modelo` de un
  `config.php` antiguo **ya no se lee**: dejaría el modelo viejo sin que nadie lo note.
- **Configuración → IA** es una lista, no un texto libre: solo modelos que aceptan la
  herramienta exigida por nombre (Opus y Sonnet desde la 5.5 la rechazan). «Probar
  conexión» usa el mismo camino que una factura, así que también detecta un modelo
  incompatible.
- **Compatibilidad con Haiku 5.5** (documentación oficial, 2026-12-30): acepta
  `tool_choice` por nombre y en ese caso responde sin pensar antes; rechaza
  `temperature`, `top_p`, `top_k`, `budget_tokens` y respuestas precargadas, que no se
  envían; `anthropic-version: 2023-06-01` sigue vigente. Usa un 30% más de tokens para
  el mismo texto, por eso el tope de respuesta subió de 2500 a 4000. Puede negarse a
  leer (`refusal`): se pide otra foto. No está probado contra la API real.
- **Costo calculado por factura**: 1 página US$0,0011; 3 páginas US$0,0014; 5 páginas
  US$0,0017 (con Haiku 4.5: 0,0086, 0,0118 y 0,0149). 300 al mes de una página: cerca de
  US$0,32. Un PDF digital suma tokens por su texto. Cada página se envía a la IA con un
  máximo de 1.568 tokens de imagen en cualquier modelo: Haiku 5.5 admite más detalle
  solo si se le mandaran imágenes sueltas en vez del PDF.
- **`migrar.php`** pasa al predeterminado, una sola vez, a quien tenía guardado Haiku 4.5.

**Editar y eliminar una factura** (botones discretos junto a "Ver PDF" en
`factura.php`, 2026-11-13, solo admin): el ícono de lápiz abre un modal
(mismo lenguaje visual que el de "Agregar factura") para corregir
proveedor/razón social/RUT/folio/fecha/total/notas; el de papelera hace un
soft-delete (`eliminada_en`) con confirmación nativa del navegador
(`confirm()`, mismo patrón que `cliente.php` en Fiados). Antes de programar
esto se revisó cómo se guardan las facturas para no romper nada:
- **Nunca se toca `ruta_pdf`, `negocio_id` ni `origen`** al editar — el PDF
  original no se mueve ni se reemplaza (`ver_pdf.php` sirve lo que diga
  `ruta_pdf` tal cual, sin recalcular la carpeta por la fecha, así que
  editar la fecha de emisión no requiere mover el archivo).
- Las facturas `origen='sync'` que ya existían quedan como cualquier otra
  fila editable desde la web; como la sincronización se retiró (ver arriba),
  ya no hay ningún upsert externo que pueda sobrescribirlas más adelante.
- **Restringido a admin**, mismo criterio que editar/eliminar en Fiados:
  `FacturasController::detalle()` revalida el rol en el backend (no solo
  oculta los botones), y cada cambio queda en `auditoria` vía
  `registrar_auditoria()`/`cambios_json()`.
- Validación del lado servidor antes de guardar: proveedor no vacío, fecha
  con formato válido y no futura (misma regla que el resto del sistema),
  total numérico mayor a 0 (reusa `parsear_monto()` de `lib/ui.php`). Si
  falla, se re-muestra el modal abierto con lo que el admin ya había escrito
  y un aviso del error — no se pierde la corrección a medio hacer.
- La pantalla también se reordenó visualmente: tres tarjetas (`.stat-card`,
  el mismo componente del Home) destacan Total/Estado/Fecha arriba, y el
  resto de los datos quedan en la grilla de siempre debajo.
- **El pop-up "Editar factura" y la revisión de "Agregar factura" se parecen,
  pero no comparten estilos**: el primero (`detalle.php`) usa
  `.modal-confirmar-ancho` + `.factura-campos` de `assets/estilo.css`; la segunda
  usa `ff-` desde el 2026-12-30. Un ajuste de diseño en uno no llega al otro.
- **El campo Total de los dos pop-ups formatea con separador de miles
  mientras se escribe** (función de 2 líneas, duplicada a propósito en
  `detalle.php` y `factura-foto.js`). El valor que viaja al servidor
  es el mismo texto formateado ("1.250.000"): no hace falta limpiarlo antes
  de mandarlo porque `parsear_monto()` (`lib/ui.php`) ya sabe leer el `.`
  como separador de miles — es la misma función que usa el resto del
  sistema para montos chilenos. El de "Editar factura" además precarga el
  total ya formateado (`number_format()` en el Controlador).
- **Ficha de factura, ajustes para celular (2026-11-14)**: "Editar"/"Eliminar"
  se sacaron de la cabecera (`.cab-modulo-der`, donde solo quedan "Ver" y
  "Volver") y pasaron a una barra `.fd-acciones` al final de la página, abajo
  de "Datos de la factura" — en celular se apilan y ocupan el ancho completo,
  en escritorio quedan alineados a la derecha. El botón de PDF dice solo
  "Ver" (antes "Ver PDF"). Las tres tarjetas Total/Estado/Fecha usan un
  `@media (max-width: 600px)` que las pone en 2 columnas (Total arriba,
  ocupando el ancho completo por ser la destacada) con íconos y textos más
  chicos, para que no dominen la pantalla antes de llegar al contenido. Es
  solo reordenamiento visual — el modal de edición y el borrado funcionan
  exactamente igual que antes, con los mismos botones, solo que ahora se
  abren desde más abajo en la página.
- **Paginación del listado (2026-11-14)**: `panel_facturas.php` traía hasta
  500 facturas de un tirón sin paginar (podía volverse lento y confuso al
  crecer el historial). Ahora `Factura::listado()` acepta `$pagina`/`$porPag`
  (20 por página) y usa `LIMIT ... OFFSET ...`; `Factura::contarListado()` es
  el `COUNT(*)` equivalente para saber cuántas páginas hay.
  `FacturasController::panel()` lee `?p=N` de la URL (clamp a `[1, $paginas]`)
  y pasa `$pagina`/`$porPag`/`$total`/`$paginas` a la vista. La vista agrega
  el bloque `.paginacion` (mismo componente/clase CSS que ya usaba
  `historial_productos.php`, nada nuevo) con "← Anteriores"/"Siguientes →" y
  una función `url_pagina_factura()` que arma el link conservando todos los
  filtros activos (`$_GET` + `p`). El resumen "N factura(s)" ahora muestra el
  total real de la búsqueda (antes era `count($facturas)`, que con la
  paginación solo habría contado la página actual) y agrega "· página X de Y"
  cuando hay más de una página.

**Consistencia visual en Gastos** (`gastos.php`, 2026-11-14): mismo tratamiento
que Facturas/Fiados, reutilizando los componentes genéricos ya existentes (sin
CSS nuevo salvo el acento de tabla y la variante de botón). El panel de
Filtros es plegable (`.panel-filtros`, igual patrón que los otros dos) — ojo
que acá `$fDesde`/`$fHasta` **siempre** traen un valor por defecto (mes
actual) desde el Controlador, así que `$filtrosActivos` mira `$_GET['desde']`/
`$_GET['hasta']` crudos en vez de las variables ya normalizadas, para no
quedar siempre expandido. "+ Registrar gasto" pasó a pastilla roja
(`.btn-pastilla.btn-pastilla-rojo`, nueva variante del componente genérico
de Fiados). La tabla lleva `.tabla-gastos` (acento rojo en el encabezado,
Categoría en negrita, Monto en negrita — el color rojo del monto ya venía
de `.valor-rojo`). Las 4 tarjetas de resumen ya usaban el componente genérico
`.stat-card`/`.ingresos-stats` de antes, así que no se tocaron.
- **Paginación del listado (2026-11-14)**: mismo criterio y mismo código que
  el de Facturas (ver esa sección) — 20 gastos por página. `Gasto::listado()`
  ahora recibe `$pagina`/`$porPag` (antes era un `$limite` fijo de 300, sin
  paginar) y `Gasto::contarListado()` es el `COUNT(*)` para saber cuántas
  páginas hay, con los mismos filtros de período/categoría que ya usaba
  `listado()`. `GastosController::panel()` lee `?p=N`, y la vista agrega el
  bloque `.paginacion` + `url_pagina_gasto()` (idéntico patrón a
  `url_pagina_factura()`) y la línea "N gasto(s) · página X de Y" arriba de
  la tabla (antes no había ningún resumen de cantidad en esta pantalla).
- **Simplificación de Gastos (2026-11-14)**: a pedido del dueño se sacaron las
  4 tarjetas de resumen (Gastos del período/Promedio/Variación/Mayor por
  categoría) y la sección plegable "Por categoría" — quedó solo el badge
  "Viendo: ..." (mismo patrón que Facturas/Fiados, con `$viendo` calculado en
  `GastosController::panel()` igual que en `FiadosController::listado()`),
  Filtros y la tabla. `GastosController::panel()` dejó de calcular
  `totalGastos`/`nGastos`/`porCategoria`/`varGastos`/`promedioDiario`/`topCat`/
  `maxCat` (ya no se usan en la vista) — si se necesita ese resumen más
  adelante, está igual disponible en Home.

**Panel de Filtros plegable** (`panel_facturas.php`, 2026-11-12): el panel
"Filtros" arranca **colapsado** por defecto (pedido del dueño, para dejar la
ventana más limpia) salvo que ya haya un filtro activo en la URL (búsqueda,
negocio, proveedor o fechas) — ahí arranca expandido para que se entienda por
qué el listado está filtrado. `#panelFiltros` lleva la clase `.colapsado`
(calculada en el Controlador/Vista, `$filtrosActivos` en `panel.php`) y un
botón-cabecera (`#btnToggleFiltros`, con el ícono `chevron` que rota) la
agrega/quita en el navegador sin recargar la página. No cambia nada del
formulario de filtros en sí (mismos campos, mismo GET).

**Módulo Fiados** (web-nativo, NO participa de la sincronización; la web es la
fuente de verdad). Primer módulo fuera del POS migrado a capas (2026-11-08):
`fiados.php`/`cliente.php`/`cliente_form.php`/`estado_cuenta_imprimir.php` son
puentes a `App\Controllers\FiadosController` (métodos `listado()`, `ficha()`,
`formulario()`, `estadoCuenta()`), con `App\Models\Cliente` (SQL propio, mismo
criterio que `PrecioFV` — ver «Arquitectura del POS» más arriba) y las vistas
en `app/views/fiados/`. `fiados.php` (`listado()`) reusa el mismo tratamiento
visual que se definió primero para Facturas (2026-11-14, por consistencia
entre pantallas — ver «Panel de Filtros plegable» más abajo): el panel
"Filtros" plegable (`.panel-filtros`/`.panel-filtros-cab`, clases genéricas,
sin duplicar CSS) y la tabla con línea de acento del color del módulo +
primera columna en negrita (`.tabla-fiados` en `assets/estilo.css`, mismo
patrón que `.tabla-facturas`), el badge "Viendo: {negocio}" arriba junto al
título (igual que en Facturas) y el botón "+ Nuevo cliente" como pastilla
morada (`.btn-pastilla.btn-pastilla-morado`, una versión genérica de
`.btn-agregar-factura` pensada para reusarse en otros módulos sin tocar el
botón de Facturas). No se tocó `ficha.php` ni el resto de las vistas de
Fiados. `cliente.php` (`ficha()`) recibió el mismo tratamiento (2026-11-14):
el resumen de Saldo/Fiado/Abonado pasó de `.saldo-card` a tres `.stat-card`
dentro de `.ingresos-stats` — el mismo componente que ya usaban Home e
Ingresos, cero CSS nuevo, solo reusar `.t-rojo`/`.t-verde`/`.valor-rojo`/
`.valor-verde` que ya existían — y la tabla de movimientos (`.tabla-mov`,
exclusiva de esta vista) ganó la misma línea de acento morada + Detalle y
Monto en negrita que `.tabla-facturas`/`.tabla-fiados`. Los bloques
plegables (`.bloque`: Estado de cuenta, Datos de contacto) y el panel de
registrar fiado/abono no se tocaron — son compartidos con Caja/Gastos/
Ingresos, así que cualquier cambio ahí se hace aparte, no como "lo mismo
que Facturas". **Simplificación de `cliente.php` (2026-11-14):** a pedido
del dueño, las tres tarjetas de Saldo/Fiado/Abonado se sacaron (quedó solo
un badge compacto "Saldo: $X" en la cabecera, al lado de "Volver") y el
bloque "Datos de contacto" se movió entero a `cliente_form.php` — ya era la
pantalla de editar cliente, así que no hubo que crear una página nueva:
ahora un botón "Datos del cliente" en la cabecera de `cliente.php` lleva
ahí. El botón "Eliminar cliente" (solo admin) se fue con él, como una
sección "Zona de peligro" (`.zona-peligro`, el mismo patrón que ya usa
Productos para vaciar el catálogo) al fondo del formulario — el `<form>`
de borrado apunta con `action="cliente.php?id=N"` de vuelta a
`FiadosController::ficha()` (que ya sabía manejar `accion=eliminar_cliente`
desde antes), así que no hizo falta tocar esa lógica, solo moverle el
formulario de origen.
- **`clientes`** — clientes a crédito de cada negocio (`negocio_id`, `nombre`,
  `apellido`, `telefono`, `direccion`, `correo`, `activo`). `negocio_id` vive solo
  aquí; fiados/abonos llegan al negocio a través del cliente.
- **`fiados`** — cargos a crédito que aumentan la deuda (`cliente_id`, `fecha`,
  `monto`, `descripcion`).
- **`abonos`** — pagos que disminuyen la deuda (`cliente_id`, `fecha`, `monto`,
  `nota`). **Cuenta corriente**: saldo del cliente = Σ`fiados.monto` − Σ`abonos.monto`
  (calculado, no almacenado). Acceso por permiso de módulo `fiados`, acotado por
  `negocios_visibles()`.
- **Registrar vs. corregir (regla de rol)**: en `cliente.php` el **vendedor solo
  puede crear** fiados y abonos. **Editar/eliminar** fiados o abonos y **eliminar
  clientes** son **solo admin** (`$esAdmin = rol === 'admin'`): se ocultan en la UI
  y se bloquean en el backend (los enlaces GET de edición y los POST admin-only
  redirigen si no es admin). Un vendedor que se equivoca le pide al admin que corrija.
- **`estado_cuenta_imprimir.php`** — estado de cuenta del cliente en PDF (página
  "desnuda" imprimible, patrón `*_imprimir.php`): una tabla cronológica de
  movimientos con saldo acumulado + resumen (total compras / abonos / saldo). Se
  lanza desde `cliente.php` con períodos Semana / Mes actual / Historial / rango.

**Auditoría** (`lib/auditoria.php` + tabla `auditoria`, visor en Configuración →
Auditoría — ver «Módulo Configuración» más abajo): rastro simple de acciones
sensibles. `registrar_auditoria($pdo, $usuario, $modulo, $accion, $clienteId,
$descripcion, $detalle?, $refTipo?, $refId?, $negocioId?, $global?)` guarda un
*snapshot* del usuario (`usuario_nombre`, `rol` además del `usuario_id` con FK SET
NULL) para que el registro siga siendo legible si el usuario se elimina; `cliente_id`
es un entero suelto (sin FK) para que la fila sobreviva al borrado del cliente.
Nunca rompe la operación principal (si el INSERT falla, va al `error_log` y sigue).
`cambios_json($antes, $despues, $campos)` arma el diff antes→después que se muestra
en el detalle de cada fila — **nunca pasarle un campo monetario ya formateado con
separador de miles** (ej. "15.000"): `is_numeric()` lo acepta pero lo interpreta mal
(15.0 en vez de 15000); un monto antes→después va embebido como texto en la propia
`descripcion` (vía `clp()`), nunca por `cambios_json`.
- **`auditoria.negocio_id`** (nullable, FK `ON DELETE SET NULL`) + **`alcance_global`**
  (TINYINT): agregados 2026-12-10 para poder filtrar por negocio en el visor.
  `alcance_global=1` (con `negocio_id=NULL`) es una acción que no corresponde a
  ningún negocio en particular (Configuración, Usuarios, Negocios, categorías
  compartidas); `negocio_id` con un valor es una acción de un negocio puntual;
  **las filas históricas previas a este cambio quedaron con `negocio_id=NULL` y
  `alcance_global=0`** ("Sin especificar") — el dueño decidió explícitamente NO
  reclasificarlas con ningún análisis automático (quedan así para siempre, no
  tocarlas). Si `negocio_id` apuntaba a un negocio que luego se borra, la fila
  queda "Sin especificar" por el `SET NULL` de la FK (no es un bug ni una
  reclasificación: el valor del campo cambió por el borrado, la fila no se tocó).
- Lo usan `cliente.php`/`cliente_form.php` (Fiados), y desde 2026-12-10 también
  Gastos (crear/editar/eliminar gasto y categoría, activar/desactivar categoría),
  Negocios (crear/editar/activar/desactivar), Usuarios (crear/editar/clave/PIN/
  eliminar — **nunca** se guarda el valor de una clave o PIN, solo el hecho de que
  cambió), Facturas vía IA (alta) y Precios FV (crear/editar/eliminar), además de
  todo lo de Configuración (ver abajo).

**Módulo Configuración** (`configuracion.php` y las rutas `configuracion_*.php`
→ `ConfiguracionController`, **exclusivo de `admin`** — `lib/permisos.php`,
2026-12-10): landing con 4 tarjetas independientes.
- **Información del sistema** (`configuracion_info.php` → `info()`):
  diagnóstico de solo lectura — versión (`lib/version.php::VERSION_WEB`,
  bumpear a mano en cada entrega, igual que `src/version.py` del lado
  Python), entorno local/producción, PHP/motor de BD, carpetas
  escribibles, tamaños (BD vía `information_schema`, `documentos/facturas`
  y `documentos/respaldos` recorridos recursivamente), espacio libre en
  disco, conteos (negocios/usuarios/productos/facturas). Nada de esto
  escribe en la base de datos.
- **Inteligencia artificial** (`configuracion_ia.php` → `ia()`/`iaPost()`):
  activar/desactivar la lectura de facturas con IA, elegir el modelo (ver
  «Facturas: modelo de IA»),
  **probar conexión** (llamada real mínima a la API, con costo real
  despreciable pero no nulo) y **reemplazar la clave de la API**.
  - **Clave cifrada en BD, nunca en texto plano**: tabla `configuracion`
    (fila única, `id=1`) guarda `ia_api_key_cifrada`/`ia_api_key_iv`/
    `ia_api_key_tag` (los tres componentes de AES-256-GCM —
    `lib/cifrado.php::cifrar_secreto()`/`descifrar_secreto()`, sin
    librerías externas). La clave de cifrado vive en
    `config.php['clave_cifrado']` (nueva entrada, base64 de 32 bytes
    aleatorios, **gitignored igual que el resto de `config.php`** — si
    falta, `guardar_clave` lanza un `RuntimeException` claro en vez de
    guardar nada a medias; `obtenerIa` lo anota en el registro y responde
    «sin clave», para que la pantalla abra y se pueda pegar una nueva).
  - **Validar ANTES de reemplazar**: pegar una clave nueva primero la
    prueba contra la API real; solo si responde OK se cifra y se
    guarda, reemplazando la anterior — si la prueba falla, la clave
    anterior sigue intacta y activa (probado: una clave inválida no pisa
    una que funcionaba).
  - **Compatibilidad hacia atrás**: `App\Models\Configuracion::obtenerIa()`
    usa la clave propia (BD) si existe; si no, cae a
    la de `config.php['anthropic']` — `FacturaIaController::analizar()`
    ya usa este método en vez de leer `config.php` directo, y bloquea
    "Agregar factura" con un mensaje claro si la IA está desactivada o no
    hay ninguna clave configurada.
  - La pantalla **nunca** muestra la clave completa (solo
    `mascararClave()`: primeros 7 + últimos 4 caracteres) y nunca la
    guarda en `auditoria` ni en `error_log`.
  - **Probado de punta a punta (2026-12-10)**: conexión real OK con la
    clave de `config.php`; reemplazo de clave con la misma clave real
    (validada y luego cifrada/guardada en BD) — confirmado que
    "Origen de la clave" pasó de `config.php` a "Esta pantalla" y que
    `configuracion.ia_api_key_cifrada` quedó con contenido cifrado (144
    bytes) en vez de la clave en texto plano; activar/desactivar;
    reemplazo con clave inválida rechazado sin tocar la clave anterior.
- **Respaldos de seguridad** (`configuracion_respaldos.php` +
  `_generar`/`_descargar`/`_eliminar` → `ConfiguracionController`):
  respaldo manual de la base de datos (+ PDFs de facturas, opcional),
  streameado a disco en PHP puro (`lib/respaldo_bd.php::generar_respaldo_bd()`
  — **sin `mysqldump`/`exec`**, mismo motivo que `lib/factura_ia.php` evita
  `ext-curl`: no se puede asumir que un hosting compartido como HostGator
  los tenga habilitados). Escribe primero a un `.tmp` y recién renombra
  (atómico) al terminar sin errores, dentro de una transacción
  `START TRANSACTION WITH CONSISTENT SNAPSHOT` (una venta/corte en curso no
  deja el respaldo a medias ni corrompido). Un marcador en disco
  (`.respaldo_en_progreso`, con auto-recuperación si queda huérfano más de
  1h) evita que dos pestañas disparen dos respaldos a la vez. Los archivos
  viven en `documentos/respaldos/manual/` (ya protegida por el `.htaccess`
  de `documentos/`, más su propio `.htaccess` extra); `App\Models\Respaldo`
  los lista parseando el nombre (sin tabla propia en BD) y resuelve rutas
  de descarga/borrado con `basename()` + patrón exacto + `realpath()`
  dentro de la carpeta (nunca confía en lo que llegue por la URL).
  **Probado de punta a punta (2026-12-10)**: generar (con y sin PDFs),
  descargar, eliminar (las tres acciones quedan en `auditoria`) y **restaurar
  un dump real contra una base de datos vacía** (46 tablas, 32.512 filas —
  conteos de `facturas`/`usuarios`/`auditoria` idénticos entre el original y
  el restaurado).
- **Auditoría** (`configuracion_auditoria.php` → `auditoria()`): visor de
  **solo lectura** del historial completo (`App\Models\Auditoria`), con
  filtros por texto libre, módulo (`modulosUsados()`: `SELECT DISTINCT
  modulo` — la lista del `<select>` es dinámica, un módulo nuevo aparece
  solo con el primer registro, sin tocar la vista), persona, negocio y
  rango de fechas, paginado. Nunca expone ni permite editar/eliminar un
  registro — ni en la vista ni en el Controlador.

**Verificación local completa de todo "Configuración" + la auditoría extendida
de Gastos/Negocios/Usuarios/Facturas-IA/Precios FV (Etapa 3, 2026-12-10)**:
`php scripts/smoke.php` en verde (56/56 rutas, ambos roles) — no cubre
`categorias_gasto.php` ni el endpoint JSON `factura_ia.php` (ambos probados a
mano, no por el smoke test). Seguridad revisada: las 8 rutas de Configuración
exigen `exigirPermiso('configuracion')` (solo `admin` — una sesión `vendedor`
recibe 302 en las 8, confirmado por el smoke test); CSRF validado en todo POST
que escribe; `Respaldo::rutaSegura()` bloquea traversal de ruta; ninguna
descripción de auditoría nueva expone clave/PIN/clave de API.

**Encabezados unificados en el menú Administración + Herramientas
(2026-12-11/12)**: tomando "Recordatorios y avisos" (`avisos/index.php`) como
referencia, se aplicó el mismo patrón `.cab-modulo`/`.modulo-badge`/
`.btn-pastilla-{color}` (todos componentes ya existentes, sin CSS nuevo) a
Negocios (`negocios/index.php`/`formulario.php`, azul), Usuarios
(`usuarios/index.php`, listado y formulario, morado), Avisos
(`avisos/formulario.php`, verde — el listado ya estaba así), Configuración
(landing + las 4 subpantallas, rojo) y Herramientas (`herramientas/tablero.php`,
azul — además se quitó el subtítulo "Utilidades para el día a día del
negocio"). Los 4 colores de Administración se eligieron distintos entre sí
porque esas cuatro pantallas conviven en el mismo grupo desplegable del menú.
Cambio puramente visual: ninguna tabla, contenido ni funcionalidad se tocó
(en Herramientas, las 4 tarjetas de la grilla quedaron intactas).

**Módulo Ingresos** (web-nativo; cortes de caja). Hoy los genera el **POS
propio** al cerrar turno (`registrar_corte()` en `lib/pos.php`, llamada desde
`generar_corte_de_sesion()`). Hasta 2026-11-14 también llegaban por correo de
Eleventa (software de punto de venta que el negocio dejó de usar — ver
`docs/MIGRACION_POS.md`), pero **ese flujo se retiró por completo** a pedido
del dueño, "para que el sistema sea completamente independiente": se
eliminaron `procesar_cortes.php` (worker de cron/IMAP), `lib/eleventa.php`
(parser del correo), la ruta `/corte_pegar.php` con
`IngresosController::pegar()` y su vista (el botón "Registrar corte"), el
aviso "correos sin procesar" de `ingresos.php`, el bloque `cortes_imap` de
`config.ejemplo.php`, y los métodos de `App\Models\Corte` que solo servían a
ese flujo (`correosPendientes`, `correoNegocioId`, `descartarCorreo`,
`correoPorMessageId`, `actualizarCorreoManual`, `crearCorreoManual`,
`correoCompletoPorId`, `errorDeCorreo`, `procesarCorreo`). `registrar_corte()`
— que **el POS reutiliza** para generar cada corte — se movió de
`lib/eleventa.php` a `lib/pos.php` antes de borrar ese archivo, sin cambiar
una línea de su comportamiento (se probó cerrando una caja real end-to-end
después del cambio). **Lo que se conservó a propósito**, por ser historial
real: la tabla `correos_corte` y los cortes que llegaron por correo en su
momento siguen intactos y se ven igual en Ingresos; `Corte::correoDe()` sigue
mostrando el texto crudo del correo original en el detalle de esos cortes
viejos (`corte.php`). Pendiente del lado del usuario (no se puede hacer
desde el código): sacar la tarea cron de `procesar_cortes.php` en cPanel.
`ingresos.php`/`corte.php` son puentes a `App\Controllers\IngresosController`
(métodos `panel()`, `detalle()`), con `App\Models\Corte` y las vistas en
`app/views/ingresos/`. `IngresosController::detalle()` (`corte.php`) tiene
una excepción al permiso `ingresos` (solo admin): una vendedora puede ver el
corte de un turno que **ella misma abrió** (`CajaSesion::corteEsPropio()`,
cruza `caja_sesiones.corte_id` con `usuario_apertura`) — así "Ver corte" en
su propio historial de `caja.php` funciona sin darle el módulo completo.
- **`correos_corte`** — cada correo crudo recibido en su momento (`cuerpo`
  MEDIUMTEXT, `message_id` UNIQUE, `origen` imap|manual, `estado`
  pendiente|procesado|error|descartado). Tabla de solo-lectura hoy: nada la
  escribe desde que se retiró Eleventa, queda como archivo histórico.
- **`cajeros`** — cajeros por negocio (UNIQUE negocio+nombre), se
  auto-crean al aparecer en un corte (antes los de Eleventa, hoy los del
  POS); `usuario_id` opcional los vincula a un usuario web.
- **`cortes`** — un cierre de turno: caja, cajero, rango del turno, ventas
  totales/efectivo/tarjeta/crédito/vales/transferencia, fondo, abonos,
  entradas/salidas y esperado. UNIQUE (negocio, cerrado_en, cajero) hace el
  reproceso idempotente.
- **`corte_movimientos`** — entradas/salidas de caja con hora y descripción
  (ej. pagos de pan a proveedores). Se reemplazan completos en cada reproceso.
- **`corte_departamentos`** — ventas por categoría del corte (nombre de
  tabla/columna heredado de cuando se llamaba "departamento" — ver
  "Ventas por categoría y por proveedor" más abajo).
- **Ventas por categoría y por proveedor (2026-12-20)**: en la ficha de un
  corte (`corte.php`), dos tablas plegables sobre lo que vendió ese turno.
  - **"Ventas por categoría"** (antes "Ventas por departamento" — el dato es
    el mismo campo que la Categoría del producto, ver "Categorías de
    producto" más abajo; se renombró solo en pantalla, la tabla y la
    columna siguen llamándose `corte_departamentos`/`departamento` por
    dentro). **Corregido de paso**: ya no cuenta artículos devueltos
    individualmente (`venta_items.devuelto_en IS NOT NULL`) — antes los
    seguía sumando aunque el total del corte ya los hubiera descontado,
    así que la suma de esta tabla no cuadraba con "Ventas totales" en
    turnos con alguna devolución parcial.
  - **"Ventas por proveedor"** (nueva, arriba de la de categoría): Proveedor,
    Cantidad vendida, Monto total vendido y % de participación (calculado
    al mostrar, no se guarda), ordenada de mayor a menor monto. Usa el
    mismo filtro que categoría (venta completada + sin devolver), así las
    dos tablas suman exactamente el total neto del turno. Tabla nueva
    `corte_proveedores` (mismo patrón que `corte_departamentos`, con
    `cantidad` además de `monto`), poblada en `registrar_corte()` junto con
    la de categoría. Los cortes ya cerrados antes de este cambio no tienen
    filas en `corte_proveedores` — la tabla simplemente no aparece en esos
    cortes viejos (mismo criterio que categoría cuando no hay datos), no se
    recalculó nada retroactivo.
  - **Proveedor principal** (`producto_proveedor.principal`, nueva columna):
    un producto puede tener varios proveedores (Etapa 1), pero para no
    duplicar montos ni inventar fracciones de unidad, cada venta se atribuye
    a UNO solo — el marcado `principal=1` para ese producto. Reglas
    (`Compra::fijarProveedorPrincipal()`, llamada siempre después de
    `reconciliarProveedoresDeProducto()` al guardar Nuevo/Editar producto):
    con un solo proveedor, ese mismo queda principal sin más vuelta; con
    varios y sin elección explícita (o si el elegido ya no sigue asociado),
    el primero asociado por fecha de creación (`producto_proveedor.creado_en`);
    nunca cero ni más de uno marcado por producto — lo garantiza esta
    función en un único `UPDATE ... SET principal = (proveedor_id = ?)`, no
    una llave única parcial. Para productos que nunca se volvieron a
    guardar desde que existe esta columna (todas sus filas en 0), tanto el
    catálogo del POS como el formulario de edición aplican el mismo
    respaldo "el primero asociado" al vuelo (`sql_proveedor_principal()` en
    `lib/pos.php`, vía subconsulta `ORDER BY principal DESC, creado_en ASC`)
    — no hizo falta ninguna migración de datos para esto.
  - **UI en Nuevo/Editar producto**: cada chip de proveedor lleva una
    estrella (ícono nuevo `estrella` en `lib/ui.php`) — amarilla rellena en
    el principal, gris vacía en los demás. Tocarla marca ese proveedor como
    principal (borrador en el navegador, como el resto del selector); si se
    quita el chip principal, la estrella salta sola al primero que queda. Se
    guarda junto con el resto del formulario (`proveedor_principal` como
    campo oculto más, en el mismo botón Guardar) — sin permiso nuevo, sigue
    siendo el mismo `productos` compartido entre admin y vendedor.
  - **Historial congelado, igual criterio que Categoría**: al vender, el
    POS copia el nombre del proveedor principal del producto (del catálogo
    offline o de la búsqueda online, ambos ya lo traen) a
    `venta_items.proveedor` — una foto fija, no una referencia en vivo a
    `producto_proveedor`. Si después se cambia el proveedor principal de un
    producto, las ventas ya registradas no se alteran. Ventas sin este dato
    (de antes de este cambio, o de un producto sin proveedor) se agrupan
    como "Sin proveedor", igual que "Sin categoría".
  - **Archivos tocados**: `lib/esquema.sql`/`migrar.php` (columna
    `producto_proveedor.principal`, columna `venta_items.proveedor`, tabla
    `corte_proveedores`); `lib/pos.php` (`sql_proveedor_principal()`,
    `catalogo_para_pos()`, `buscar_producto_pos()`, `registrar_venta()`,
    `departamentos_del_turno()`, `proveedores_del_turno()` nueva,
    `registrar_corte()`, `generar_corte_de_sesion()`);
    `app/Controllers/PosApiController.php` (acción `buscar`);
    `app/Models/Compra.php` (`fijarProveedorPrincipal()`);
    `app/Models/Producto.php` (`proveedoresDe()`, respaldo de "principal"
    para mostrar); `app/Models/Corte.php` (`proveedoresDe()`);
    `app/Controllers/ProductosController.php` y
    `app/Controllers/IngresosController.php`; vistas
    `app/views/productos/formulario.php` (estrella + JS) y
    `app/views/ingresos/detalle.php` (las dos tablas); `lib/ui.php` (ícono
    `estrella`); `assets/estilo.css` (estilos de la estrella). Nada de
    `pos_api.php`/`app/views/pos/index.php` necesitó un cambio de fondo más
    allá de que `agregarLinea()` copie el campo `proveedor` igual que ya
    copiaba `departamento` — toda la compatibilidad con ventas sin
    conexión y la sincronización del catálogo sigue intacta porque es
    exactamente el mismo mecanismo ya probado de `departamento`, con un
    campo más.
  - **Probado**: migración aplicada contra la base local (columnas y tabla
    nuevas confirmadas); la subconsulta de respaldo "primer proveedor"
    verificada contra un producto real con dos proveedores (devuelve el
    más antiguo por `creado_en`); el `UPDATE` de `fijarProveedorPrincipal()`
    verificado a mano (dos proveedores, uno pasa a principal=1 y el otro a
    0 en una sola sentencia). `php -l` limpio en los 11 archivos PHP
    tocados; `scripts/smoke.php` 76/76.
- **Consistencia visual (2026-11-14)**: mismo estándar que Facturas/Fiados/
  Gastos, **solo diseño, ningún cálculo tocado** (el dueño pidió explícitamente
  ir con cuidado en esta pantalla por ser la de las entradas de dinero por
  caja). Cabecera con badge "Viendo: ..." (`$viendo` calculado en
  `IngresosController::panel()`, mismo criterio que los otros módulos) +
  "Registrar corte" pasó a pastilla azul (`.btn-pastilla-azul`, nueva
  variante). Filtros plegable (`.panel-filtros`, mismo cuidado que Gastos:
  `$fDesde`/`$fHasta` siempre traen el mes actual por defecto, así que
  `$filtrosActivos` mira `$_GET` crudo). Se agregó la línea "N corte(s)"
  arriba de la tabla (antes no existía ningún contador ahí) — es solo
  `count($cortes)`, no toca el `$resumen` que alimenta las tarjetas. La tabla
  `.tabla-cortes` lleva acento azul en el encabezado, Cierre/Cajero en
  negrita y Ventas en negrita + azul (`td.col-ventas`, nueva clase agregada
  solo para el estilo). Las tarjetas de resumen y el aviso de "correos sin
  procesar" seguían el patrón `.ingresos-stats`/`.stat-card`/`.bloque`
  reutilizado en el resto del sitio — ambos se terminaron eliminando
  después, ver las entradas más abajo.
- **Se eliminaron "Ventas por día" y "Rendimiento por cajero" (2026-11-14)**,
  a pedido del dueño — quedó solo la tabla de cortes, sin los dos bloques
  plegables de análisis secundario que había debajo. Se quitó también el
  código que ya no se usaba: `Corte::ventasPorDia()` y `Corte::porCajero()`
  (nadie más los llamaba), y las variables `$porDia`/`$porCajero` de
  `IngresosController::panel()`. **Ojo, no confundir con `Home::ventasPorDia()`**
  — es un método distinto (en otro Modelo), que sigue usando el gráfico de
  ventas por día de Home y del panel por negocio; no se tocó.
  Columnas Efectivo/Tarjeta/Salidas de `.tabla-cortes` llevan color
  (`td.col-efectivo` verde, `td.col-tarjeta` amarillo oscuro `#8a5a00` —
  mismo tono ya usado en el resto del sitio para que sea legible en fondo
  blanco, no el amarillo puro de `--amarillo`—, `td.col-salidas` rojo). Puro
  cambio visual: los valores que muestran son exactamente los mismos.
- **Se eliminaron las 5 tarjetas de resumen (2026-11-14)** (Ventas del
  período/Efectivo/Tarjeta + transferencia/Salidas de caja/Número de
  ventas) — la pantalla ahora va directo del badge "Viendo"/Filtros al
  contador "N corte(s)" y la tabla. Se quitó también el código que solo
  alimentaba esas tarjetas y ya no se usa en ningún otro lado:
  `Corte::resumenPeriodo()`, el cálculo del período anterior
  (`$resumenAnt`/`$dias`/`$antDesde`/`$antHasta`) y `$variacion` en
  `IngresosController::panel()`. La tabla de cortes (con sus propios montos
  por fila) y todo lo demás no se tocó.

**Módulo Herramientas** (utilidades operativas, web-nativo). Tablero de tarjetas
(`herramientas.php`) gateado por el permiso `herramientas` (lo tienen `admin` y
`vendedor`). Incluye el contador de caja, el gestor de etiquetas de precio y el
creador de etiquetas de oferta (la tarjeta "Base de Datos de Productos" se sacó
de acá 2026-11-18: ese catálogo pasó a tener su propio ítem de menú, ver
«Módulo Productos» más abajo — `herramienta_productos.php` sigue existiendo,
solo que ya no se llega por Herramientas). El contador de
caja (billetes y monedas, todo calculado en el navegador) vive en
`app/views/partials/contador_caja.php` — un `require` directo, sin Modelo ni
Controlador propio, que comparten `herramienta_caja.php` (pantalla standalone)
y `caja.php` (embebido dentro de "Cerrar caja", con un botón extra "Usar este
total" que llena el campo de efectivo contado — ver «Arquitectura del POS»
abajo). Las páginas `*_imprimir.php` son "desnudas" (sin layout) para imprimir limpio vía
`window.print()`. Último módulo migrado a capas (Fase 18, 2026-11-09): 5
Controladores (`HerramientasController`, `ProductosController`,
`EtiquetasController`, `OfertasController`, `CatalogoController`) + un único
Modelo, `App\Models\Producto` (envuelve `lib/productos.php` para el parseo
del Excel/estado/búsquedas, SQL propio para el CRUD de un producto y el
historial de auditoría). `HerramientasController::tablero()/caja()` y
`OfertasController` no tienen Modelo: no tocan la base de datos (el
contador de caja y la cola de ofertas calculan todo en el navegador).

**Módulo Gastos** (web-nativo; gastos operacionales del negocio: agua, luz, gas,
sueldos, arriendo, etc.). **Solo admin** (información financiera del dueño, igual
que Ingresos). Acotado por `negocios_visibles()`. Segundo módulo fuera del POS
migrado a capas (2026-11-09): `gastos.php`/`gasto_form.php`/
`categorias_gasto.php` son puentes a `App\Controllers\GastosController`
(métodos `panel()`, `formulario()`, `categorias()`), con `App\Models\Gasto` y
las vistas en `app/views/gastos/`. `lib/gastos.php` sigue existiendo y NO se
tocó: todo lo que ya lo usaba (`home.php`, `negocio_panel.php`) sigue
llegando a esas mismas funciones, ahora a través de `App\Models\Gasto` (que
las envuelve) en vez de llamarlas directo, desde que esas dos pantallas
también se migraron (Fases 13 y 16 — ver «Arquitectura del POS» más arriba,
sección de Modelos).
- **`categorias_gasto`** — catálogo editable de tipos de gasto (`nombre` UNIQUE,
  `activo`, `orden`). **Compartido entre negocios** (el dueño es uno). Se siembra con
  categorías base (Agua, Luz, Gas, Sueldos, Arriendo, Internet/Teléfono, Mantención,
  Otros) vía `INSERT IGNORE`. CRUD en `categorias_gasto.php`; una categoría con
  gastos asociados no se borra (se desactiva).
- **`gastos`** — cada gasto real (`negocio_id`, `categoria_id` FK RESTRICT, `fecha`,
  `monto`, `descripcion`, `creado_por`). CRUD en `gasto_form.php`.
- **"Gastos fijos" (plantillas de gasto recurrente) se eliminó por completo
  (2026-11-14)**, no se usaba. Se quitaron: la ruta `gastos_fijos.php` (`app/routes.php`),
  `GastosController::fijos()` y el bloque POST `generar_fijos` de `panel()`,
  `app/views/gastos/fijos.php`, los métodos de plantillas en `App\Models\Gasto`
  (`fijosDe`/`fijoPorId`/`crearFijo`/`actualizarFijo`/`toggleFijo`/`eliminarFijo`/
  `generarFijosDelMes`), `registrar_gastos_fijos()` de `lib/gastos.php`, y la
  tabla `gastos_fijos` + la columna `gastos.gasto_fijo_id` de `lib/esquema.sql`
  y `migrar.php` (ambos solo afectan instalaciones **nuevas** — ninguno de los
  dos hace `DROP`, así que la tabla y la columna siguen existiendo, vacías e
  inofensivas, en la base de datos ya instalada; si se quiere limpiar eso
  también hay que correr un `ALTER TABLE`/`DROP TABLE` aparte a mano). El menú
  "Más ▾" de `gastos.php`, que solo tenía "Gastos fijos" y "Categorías", quedó
  con un solo botón directo "Categorías" (ya no tiene sentido como dropdown).
- **Rediseño de `categorias_gasto.php` (2026-11-14)**: mismo estándar visual
  (acento rojo en `.tabla-categorias`, nombre de categoría en negrita, panel
  "Nueva categoría" con `.fd-panel-tit`). El botón "Activar"/"Desactivar"
  pasó de texto a ícono (`icono('activar')`, un ícono de encendido nuevo en
  `lib/ui.php`) para que los 3 controles de la columna Acciones (lápiz,
  encendido, basurero) midan siempre lo mismo. El basurero de "Eliminar", que
  antes desaparecía cuando la categoría tenía gastos asociados (hacía
  "saltar" el ancho de la columna de fila en fila), ahora se deja siempre
  visible pero atenuado y sin acción (`.btn-icono.deshabilitado`) con un
  tooltip explicando por qué no se puede borrar — ningún cambio funcional,
  solo visual. El panel "Nueva categoría" pasó de `.fd-panel`/`.fd-panel-tit`
  (acento naranjo — ese componente es de Facturas, no correspondía acá) al
  mismo patrón plegable `.panel-filtros` que Filtros: arranca colapsado para
  que la tabla quede a la vista de inmediato.

**Integración Salidas de Caja (POS) ↔ Gastos (2026-12-11, Fases 1-3)**: una
salida de efectivo en el POS (F8) puede generar, en una sola operación, un
gasto vinculado — antes eran dos mundos sin relación. `caja_movimientos`
gana `uuid` (`UNIQUE`, idempotencia real a nivel de motor, a prueba de
reintentos/dobles clics/peticiones simultáneas) y `anulado_en` (soft-cancel:
nunca se borra físicamente una fila vinculada, para que su `uuid` siga
bloqueado para siempre); `gastos.caja_movimiento_id` (`UNIQUE`, FK `SET
NULL`) es el único vínculo, 1 a 1. `lib/pos.php::registrar_movimiento_caja()`
hace todo dentro de una transacción que toma el mismo `SELECT ... FOR UPDATE`
sobre `caja_sesiones` que ya usa `cerrar_caja()` (así un cierre y una
creación/edición/anulación sobre la misma caja nunca se entrelazan), valida
categoría/negocio/usuario siempre en el servidor (nunca confía en el
navegador) y centraliza ahí mismo la auditoría (antes vivía en
`PosApiController`, duplicada). El modal de salida del POS (`pos/index.php`)
ofrece "Retiro de efectivo" (por defecto) o "Gasto del negocio" —elegir esta
última asigna sola la categoría **"Gastos de caja"** (`Gasto::categoriaGastosDeCaja()`,
get-or-create-reactivar) y exige `motivo`, sin selector de categoría. Editar
el monto o eliminar un gasto vinculado a una caja **todavía abierta** exige
admin + confirmación explícita; con la caja ya **cerrada** queda bloqueado en
el servidor (el corte ya quedó congelado — no desalinear un historial
entregado; no existe todavía ningún "gasto de ajuste" para ese caso, a
propósito, pospuesto). La columna **Origen** de `gastos/panel.php` (badge
Caja/Manual) distingue de dónde vino cada fila. Probado con peticiones
`curl` concurrentes reales (no solo doble clic secuencial) para confirmar que
el `UNIQUE` del `uuid` cubre la carrera de verdad.
- **Categoría de sistema "Gastos de caja" protegida (2026-12-12)**:
  `Gasto::esCategoriaSistema()` identifica la categoría por nombre;
  `GastosController::categorias()` rechaza renombrarla/desactivarla/
  eliminarla **en el servidor** (probado con POST directo saltándose la
  interfaz), y `gastos/categorias.php` muestra sus 3 íconos de acción
  atenuados con un tooltip explicativo en vez de ocultarlos, más una
  etiqueta "Sistema" junto al nombre. Los gastos ya asignados a ella se
  pueden seguir reclasificando a otra categoría sin restricción — la
  protección es solo sobre la categoría en sí, nunca sobre sus gastos.

**Rediseño de la tabla de Gastos (2026-12-11)**, mismo estándar visual que
Auditoría/Ingresos: la columna Fecha se partió en día (`DD-MM-AAAA`) + hora
chica en gris debajo (de `gastos.creado_en`, patrón `.hist-fecha`/`.hf-dia`/
`.hf-hora` ya usado en Auditoría); nueva columna **Usuario** con
`chip_usuario()` (`LEFT JOIN usuarios` sobre `creado_por`, "—" si falta el
dato histórico); **Negocio** pasó de texto plano a `chip_negocio()`; **Monto**
de rojo a negro/negrita (se quitó `.valor-rojo` de esa celda). Origen y el
resto de la tabla (acento rojo, filas alternadas, esquinas redondeadas) no
cambiaron.

(Histórico: el Inicio del administrador cambió el 2026-12-30.) El **Home** mostraba "Gastos del mes" (reemplazó a "Por cobrar") y sumaba los gastos en
la grilla "Estado por negocio". El dashboard de Gastos compara ventas (de `cortes`)
vs. gastos del período (balance).

**Módulo Frutas y Verduras** (web-nativo; lista de precios **compartida** entre
todos los negocios — la compra la hace una sola persona para ambos). **Se mudó
adentro de la pantalla de Venta** (2026-11-08): ya no es su propio ítem de
menú — es el botón "Frutas y verduras" en `pos.php`, junto a Caja/Salir, que
abre un popup (`App\Controllers\PreciosFvController` vía `precios_fv.php`,
JSON). Por eso gatilla con el permiso `'ventas'` (no uno propio: el módulo
`'precios'` de antes se retiró). Editan y consultan admin y vendedoras, igual
que antes. A diferencia del resto de los Modelos del POS, `App\Models\PrecioFV`
**no envuelve `lib/pos.php`**: se reescribió desde cero (decisión del dueño,
no existía código viejo que mereciera conservarse).
- **`precios_fv`** — `nombre`, `precio DECIMAL(14,2)`, `unidad` (kilo/unidad/
  bandeja…), `imagen` (ruta relativa en `uploads/precios_fv/`, opcional),
  `observacion`, `activo`, `actualizado_por` (FK→usuarios), `actualizado_en
  TIMESTAMP ... ON UPDATE CURRENT_TIMESTAMP` (fecha vigente automática,
  mostrada junto al nombre de quién hizo el último cambio). **Sin
  `negocio_id`**: es una sola lista para todos (como `categorias_gasto`).
- **Fotos**: subida opcional al crear/editar. Nunca se confía en lo que diga
  el navegador — mismo criterio que el PDF de facturas (Fase 8): se valida el
  tipo real con `getimagesize()`, se vuelve a generar con GD (lo que haya
  escondido el archivo no sobrevive), se reduce si pesa más de 1000px de
  ancho, se guarda como WebP con nombre aleatorio. Tope 5 MB. Al reemplazar o
  quitar una foto, el archivo viejo se borra del disco.
- **Imprimir**: `precios_fv_imprimir.php` arma una hoja A4 con la lista
  completa (para pegar en el local), no etiquetas individuales — esas ya
  existen en Herramientas → Etiquetas, son cosas distintas.

**Base de Datos de Productos** (catálogo **compartido** por los dos negocios —
ver también «Catálogo compartido» más abajo — que alimenta el gestor de
etiquetas):
- **`productos`** — un catálogo único para todo el sistema. `codigo` es
  **UNIQUE global** (no lleva `negocio_id`: un mismo código de barras es el
  mismo producto en cualquier negocio), `nombre`, `precio_costo/venta/mayoreo`,
  `departamento`, `tipo_venta`, `carga_id` (de qué subida de Excel vino la
  última vez). Las existencias sí son por negocio (`producto_stock`, ver
  «Catálogo compartido»).
- **`producto_cargas`** — una fila por subida de Excel (`negocio_id`: quién lo
  subió, no de quién son los productos; `archivo_nombre`, `total_productos`,
  `total_nuevos`, `total_actualizados`, `total_omitidos`, `cargado_por`,
  `cargado_en`). Da la "última actualización" (`MAX(cargado_en)`) y el
  historial; nunca se borra.

**Flujo**: el usuario exporta el catálogo desde Eleventa a un `.xlsx` y lo sube en
`herramienta_productos.php`. `lib/productos.php` lo parsea con **`ZipArchive`+`SimpleXML`
nativos** (un `.xlsx` es un zip de XML; **no se usa Composer ni PhpSpreadsheet**):
mapea columnas por el texto del encabezado (resiste reordenamientos), parsea los
precios como texto chileno (`$2.000`→`2000`) y descarta filas sin código/nombre.
`reemplazar_catalogo()` hace un **upsert transaccional** (registra la carga,
`INSERT ... ON DUPLICATE KEY UPDATE` por lotes sobre el código: agrega lo nuevo y
actualiza lo que ya existía; **nunca borra** un producto que falte en el Excel
subido — ver «Unificar catálogos» más abajo sobre el riesgo de esto cuando dos
negocios suben Excel distintos para el mismo código). **Salvaguardas anti-borrado**:
un archivo vacío/equivocado nunca borra el catálogo (falla antes), y "Vaciar
catálogo" exige escribir `ELIMINAR`. `estado_actualizacion()` calcula el aviso de
antigüedad (≤6 días ok, 7–14 naranja, >14 rojo) que se muestra en el administrador
y en el gestor de etiquetas. `buscar_productos()` (vía `productos_buscar.php`, JSON)
resuelve el autocompletar: por código de barras (prefijo) o por nombre (`LIKE`).

**Módulo Productos** (`productos.php`, ítem propio del menú desde 2026-11-18,
entre Ventas e Ingresos — antes vivía escondido dentro de Herramientas; mismo
permiso `productos` que ya tenían los dos roles, no cambió el acceso real):
`ProductosController::listado()` es la puerta de entrada — una tabla con
búsqueda, filtros, orden por columna y paginación (30 por página, mismo
patrón que Facturas/Gastos). `herramienta_productos.php` (`panel()`) sigue
existiendo tal cual para "Cargar Excel" y "Zona de peligro", pero perdió su
buscador propio (`buscarParaEditar()`/"Buscar y editar") porque esta tabla
ya lo hace mejor; se llega a `panel()`, `historial_productos.php` y
`herramienta_unificar_productos.php` con botones desde acá.
- **Columnas nuevas** (sobre lo que ya mostraba el buscador viejo): además de
  código/nombre/departamento/precio, **última modificación** (`actualizado_en`,
  ya existía la columna cruda — se muestra como fecha `DD-MM-AAAA` con la
  hora debajo en gris, `HH:mm hrs` en horario de Chile, mismo patrón
  `.hist-fecha`/`.hf-dia`/`.hf-hora` ya usado en Auditoría/Ingresos/Gastos/
  Facturas/Historial de productos — agregada la hora 2026-12-27, antes solo
  mostraba el día; el ordenamiento "Últimos modificados primero" ya
  comparaba la columna real con hora y minuto desde siempre, por ser un
  `TIMESTAMP`, así que no necesitó ningún cambio) y **modificado por**
  (`actualizado_por`, ya existía) + **unidades vendidas** y **última venta**
  (nuevas: `Producto::listado()`
  arma un `LEFT JOIN` a un resumen por producto — `SUM(venta_items.cantidad)`
  + `MAX(ventas.fecha)`, solo ventas `'completada'` — sin tocar ninguna tabla
  del POS, es de solo lectura). El filtro **"Ventas de"** deja ver el
  combinado de los dos negocios (por defecto) o acotar a uno solo, repitiendo
  el mismo resumen con `ve.negocio_id = ?` adentro del `LEFT JOIN`.
- **Filtro "Sin movimiento"** (30/90/180 días sin vender, o "Nunca
  registradas"): compara contra `MAX(ventas.fecha)` del producto (o su
  ausencia). **Ojo con esto**: el POS se habilitó para las vendedoras recién
  el 2026-11-08 (ver «Roles y permisos»), así que hoy casi no hay historia de
  ventas real — un producto "nunca registrado" significa "no se vendió por
  este sistema todavía", no "nunca se vendió en la vida" (las ventas de
  Eleventa, de antes, no están en esta base). La franja de 30 días ya es útil
  hoy; 90 y 180 se van a ir llenando solas con el tiempo sin tocar el código
  de nuevo — la vista avisa de esto en pantalla cuando se usan esas dos
  franjas. **No se implementó ningún aviso proactivo automático todavía**
  (ej. en el Home) — queda para una segunda etapa, cuando haya más historia
  real que mostrar.
- **"Marcar inactivo/Reactivar"** por fila (ícono `activar`, mismo que ya usa
  `categorias_gasto.php`): reutiliza el campo `productos.activo` que ya
  existía (lo respetan el POS/Etiquetas/Consultar Catálogo) — no se inventó
  un estado nuevo. `Producto::toggleActivo()` + `registrar_auditoria()` (acciones
  nuevas `activar_producto`/`desactivar_producto`, agregadas también al mapa
  de etiquetas y al filtro de `historial_productos.php`). **Nunca borra
  nada**: es la acción que se ofrece para un producto sin movimiento que se
  decide retirar, a propósito reversible.
- **Orden por columna**: whitelist fija en `Producto::columnaOrden()` (nunca
  el texto de la URL directo al SQL). El ícono de historial de cada fila
  reutiliza `historial_productos.php?q=CODIGO` tal cual — no hizo falta
  ninguna ruta nueva para eso.
- **Historial de cambios habilitado para vendedoras (2026-11-22)**:
  `ProductosController::historial()` pasó de exigir `usuarios` (solo admin)
  a exigir `productos` (ambos roles) — mismo permiso que ya tenía el
  listado. Es seguro porque la pantalla es **puramente de lectura** (un
  solo `<form method="get">` de filtros, sin ningún POST que edite o borre
  nada de `auditoria`): una vendedora puede ahora consultar quién cambió
  qué y cuándo, igual que un admin, pero no tiene forma de alterar el
  historial. El botón "Historial" de la cabecera y el ícono de reloj por
  fila dejaron de estar condicionados a `puede($usuario,'usuarios')`.
  "Unificar catálogos" y "Cargar Excel" siguen siendo solo admin — no
  cambiaron.
- **"Tipo de venta" fuera del formulario (2026-11-22)**: el campo no cumple
  ninguna función real en el sistema — no interviene en `lib/pos.php` ni en
  ningún cálculo de precio, es solo un dato suelto que venía del Excel de
  Eleventa y se mostraba como chip en `herramienta_catalogo.php`. Se sacó
  del formulario (`producto_form.php`) a pedido del dueño, pero **la
  columna sigue existiendo** y el Excel/Unificar catálogos la siguen
  leyendo/escribiendo igual que siempre (`lib/productos.php`) — no se tocó
  nada de esa cadena. Al editar un producto por el formulario,
  `ProductosController::formulario()` ya no lee `tipo_venta` del POST (el
  campo no existe más ahí): en su lugar preserva el valor que ya tenía el
  producto (`$original['tipo_venta']`), así una edición manual no borra lo
  que trajo el Excel.
- **"Afecto a IVA" fuera del formulario (2026-11-22)**: igual que "Tipo de
  venta", se analizó antes de sacarlo — `productos.afecto_iva` SÍ viaja más
  lejos que `tipo_venta` (`lib/pos.php::catalogo_para_pos()` lo manda al
  POS, el carrito lo copia a la línea de venta y queda guardado en
  `venta_items.afecto_iva`), pero **ninguna pantalla, cálculo ni reporte lo
  vuelve a leer** — no afecta el precio (acá, a diferencia del analizador de
  la app de escritorio, el precio de venta lo escribe la persona
  directamente, nunca se calcula a partir de un neto+IVA), no afecta el
  arqueo de caja, Ingresos ni Home. La boleta electrónica del SII —el único
  motivo real para distinguir afecto/exento— está explícitamente fuera del
  alcance del diseño actual (`docs/POS_DISENO.md`). Mismo tratamiento que
  `tipo_venta`: se sacó el checkbox de `producto_form.php`, la columna sigue
  existiendo con su default (`1`), y `ProductosController::formulario()`
  preserva el valor ya guardado del producto al editar (`$original['afecto_iva']
  ?? 1`) en vez de leerlo del formulario; uno nuevo siempre nace en `1`.
- **Validación robusta de Nuevo/Editar producto (2026-11-22)**: antes de
  tocar nada se revisó `lib/esquema.sql` y los datos reales del catálogo
  (`codigo` más largo: 20 — `nombre` más largo: 80 — `departamento` más
  largo: 20 — precio más alto: $55.000) para fijar límites parejos con lo
  que ya existe, no inventados: `ProductosController::MAX_LARGO_CODIGO` (20),
  `MAX_LARGO_NOMBRE` (150), `MAX_LARGO_DEPTO` (60), `MAX_MONTO` (99.999.999,
  tope de sentido común para CLP, muy por encima de cualquier precio real
  pero bloquea el típico error de tipeo de sobra de ceros). Las mismas
  constantes alimentan los `maxlength` del HTML (vista) y la validación real
  (controlador) para que nunca queden desincronizados.
  - **Código de barras solo números — con una excepción a propósito**: el
    catálogo real tiene 9 productos con códigos alfanuméricos heredados
    (`SRT5000`, `MARV 120 GRS`, códigos con espacios de tipeos viejos del
    Excel). En vez de romperlos, la regla es *"solo números, salvo que el
    código no haya cambiado respecto al que ya tenía el producto"* — así se
    puede seguir editando precio/nombre/departamento de esos 9 productos
    sin tocar su código, pero no se puede crear uno nuevo ni cambiar un
    código existente a algo que no sea solo dígitos. El JS del campo
    (`#inputCodigo`) filtra en vivo cualquier carácter que no sea número
    mientras se escribe — pero solo actúa sobre lo que el usuario *toca*: si
    no hace click ahí, un código legado con letras no se altera solo por
    abrir y guardar el formulario.
  - **Precios con separador de miles en vivo**: mismo patrón ya probado de
    `formatoMiles()` en `facturas/panel.php`/`detalle.php` (quita todo lo
    que no sea dígito, lo recorta a `MAX_MONTO` y le agrega los puntos),
    replicado en `producto_form.php` para `precio_venta`/`precio_costo`/
    `precio_mayoreo`. El valor que llega al servidor (ej. "15.000") lo seguía
    entendiendo `parsear_monto()` sin cambios — ninguna lógica de guardado
    se tocó, solo la validación alrededor.
  - **Errores junto al campo, no un solo cartel genérico**: `$errores` es un
    arreglo `campo => mensaje` (antes era un `$error` de texto único). La
    vista pinta el borde del campo en rojo (`.input-error`) y el mensaje
    puntual debajo (`.campo-error`) con `error_campo()`/`clase_campo()`
    (funciones de la vista, mismo patrón que `valor_historial()` en
    `historial.php`). Es la única pantalla del sistema con errores por
    campo — se decidió así a pedido explícito del dueño para este
    formulario puntual; el resto del sistema sigue con el cartel único
    arriba del formulario, no se tocó.
  - **Todo se valida en el servidor, no solo en JS**: la vista agrega
    `maxlength`/filtros en vivo como ayuda de UX, pero
    `ProductosController::formulario()` vuelve a validar todo desde cero
    (nunca confía en lo que ya filtró el navegador) — probado a propósito
    con un POST directo por `curl` saltándose el navegador (nombre de 200
    caracteres, precio negativo, costo no numérico, mayoreo sobre el tope):
    los cinco quedaron bloqueados con su mensaje, sin guardar nada.
  - **Precio de costo y mayoreo también se validan ahora** (antes solo
    `precio_venta` se revisaba): deben ser un monto válido, no negativo y no
    mayor a `MAX_MONTO` si se completan (siguen siendo opcionales).
- **Proveedores — Etapa 1: relación producto↔proveedor (2026-11-22)**: primer
  paso del diseño de Proveedores/Reposición (ver conversación del dueño sobre
  representantes de proveedores proponiendo pedidos — todavía no construido,
  esto es solo la base). "Departamento" **no se tocó**: sigue siendo la
  categoría del producto para reportes/promociones; "Proveedor" es un
  concepto nuevo y aparte (quién lo distribuye), tabla puente
  `producto_proveedor` (muchos a muchos, con `codigo_proveedor` opcional =
  el SKU propio del proveedor para ese producto). Se gestiona **desde los
  dos lados**, a pedido del dueño:
  - **Completo, desde el Proveedor** (`compras.php?proveedor=ID`, dentro del
    bloque "Proveedores" que ya existía): buscador de productos por AJAX
    (`compras_producto_buscar.php` → `Producto::buscarParaAsignar()`, con
    *debounce*, mismo patrón de UI que el combo de Departamento pero
    filtrando el catálogo completo en el servidor en vez de una lista fija
    en el cliente) para agregar, tabla de ya asignados con "Quitar".
    `ComprasController::index()` maneja las acciones `asignar_producto`/
    `quitar_producto` (`Compra::asignarProducto()` hace *upsert* — reasignar
    solo actualiza `codigo_proveedor`, nunca duplica la fila gracias a la
    llave primaria compuesta `(producto_id, proveedor_id)`).
  - **Solo lectura, desde el Producto** (`producto_form.php`): chips con los
    proveedores asignados (`Producto::proveedoresDe()`), sin poder editarlo
    ahí — el aviso bajo los chips dice dónde se gestiona.
  - Probado con `curl` directo (sin navegador, sin depender del `confirm()`
    de JS que el entorno de prueba suprime): producto o proveedor
    inexistente no inserta nada, reasignar actualiza sin duplicar, y quitar
    sí borra la fila.
- **Proveedores — Etapa 2: acceso del representante (2026-11-22)**: primera
  cuenta **externa** a la casa (rol `representante`, `lib/permisos.php`) —
  el vendedor de un proveedor entra desde su celular a un catálogo de solo
  lectura de **su propio** proveedor (`PortalProveedorController` →
  `portal_proveedor.php`), sin precios ni nada más de la casa. Decisiones
  clave:
  - `usuarios.proveedor_id` (nullable, solo se usa con rol `representante`;
    sin FK inline porque `proveedores` se define más abajo en
    `esquema.sql` — la integridad la valida el código, igual que
    `producto_proveedor`). `PERMISOS['representante'] = ['portal_proveedor']`
    y a propósito **no** está en `ROLES`/`roles_disponibles()` (ese selector
    es solo para personal de la casa).
  - Cuentas gestionadas **enteramente desde Compras → Proveedores**
    (`ComprasController`, acciones `guardar_representante`/
    `eliminar_representante`, panel "Representantes de {proveedor}" junto al
    de productos) — nunca desde `usuarios.php`. Esa pantalla de personal
    **excluye explícitamente** `rol='representante'` en tres capas
    (`Usuario::todosConNegocios()` ya no las trae, `?editar=ID` las rechaza,
    y el POST `guardar`/`eliminar` las rechaza aunque alguien arme la
    petición a mano) — se encontró y cerró durante esta misma etapa que, sin
    esa triple exclusión, abrir por error la ficha de un representante en
    Usuarios y guardar sin tocar el selector de rol lo **promovía a
    Administrador** en silencio (el `<select>` de esa pantalla ni siquiera
    contempla la opción `representante`).
  - `HomeController::index()` manda a un representante directo a
    `portal_proveedor.php` apenas pisa `home.php` — cubre tanto el redirect
    post-login como cualquier rebote de `exigirPermiso()` desde un módulo
    de la casa (ambos caminos pasan por `home.php`), así nunca ve el menú
    lateral completo del dashboard.
  - `portal_proveedor/index.php` tiene layout **propio** (su propio
    `<!doctype html>`, sin `cabecera_dashboard`/sidebar — reusa
    `.franja`/`.topbar`/`.main`/`.main-scroll` de `estilo.css`, que no
    dependen de `.app`/`.sidebar`), con un buscador simple en el cliente
    (el catálogo de un proveedor es acotado, a diferencia del buscador de
    Compras que sí va al servidor).
  - Probado con `curl` directo: crear sin correo o con clave corta no
    inserta nada; intentar editar/eliminar el representante de OTRO
    proveedor falla (`Usuario::porIdYProveedor()`); una cuenta
    `representante` que pide `usuarios.php` a mano (vía HTTP directo, sin
    navegador) rebota con 302 sin ver nada.
- **Migración "Departamento" → Proveedores (2026-11-22, herramienta de UNA
  SOLA VEZ)**: el dueño descubrió que durante años usó `productos.departamento`
  para guardar el **nombre del proveedor** (Arcor, CCU, Coca-Cola...) en vez
  de una categoría real — no hay ninguna categoría real en todo el catálogo.
  Se revisaron a mano, con el dueño, los 49 valores reales del catálogo antes
  de programar nada (nunca se asumió automáticamente qué era proveedor y qué
  no). `MigracionDepartamentosController` → `migrar_departamentos_proveedores.php`
  (enlace desde Compras → Proveedores), **solo admin**
  (`exigirPermiso('usuarios')`, mismo criterio que "Vaciar catálogo"): vista
  previa recalculada en vivo (nunca números fijos) → checkbox de respaldo +
  escribir "MIGRAR" para habilitar el botón → todo en una transacción
  (`Compra::ejecutarMigracionDepartamentos()`, reusando `crearProveedor()`/
  `asignarProducto()` de la Etapa 1, sin SQL de negocio duplicado) → auditoría.
  Tres listas de texto **literal** (no una regla general, es un arreglo
  puntual): `MIGRACION_DEPTO_NO_ES_PROVEEDOR` (`"- Sin Departamento -"` — el
  placeholder real de Eleventa, no una empresa; `"katar"`/`"Khatar"` — el
  dueño confirmó que ya no son proveedores vigentes pero quiso conservar sus
  productos) solo limpian el campo, sin crear proveedor ni tocar nada más del
  producto; `MIGRACION_DEPTO_A_ELIMINAR` (`"Frutas/Verduras"`, 27 productos —
  se administran aparte en el módulo Frutas y Verduras por kilo) se eliminan
  del catálogo, verificado antes con consultas de solo lectura que ninguno
  aparecía en ventas/compras/stock/promociones. Evita proveedores duplicados
  comparando nombre normalizado (sin tildes/mayúsculas/espacios) contra los ya
  existentes antes de crear uno nuevo. Aplicado en el ambiente **local** de
  prueba (no en producción todavía): 45 proveedores nuevos, 2.591 productos
  asociados, 1.362 productos con el departamento limpiado sin proveedor, 27
  eliminados — catálogo de 3.983 a 3.956 productos. Respaldo completo
  (`mysqldump`) tomado antes de ejecutar, igual que se le pide al dueño hacer
  en la pantalla antes de confirmar. Pendiente: renombrar la etiqueta visible
  "Departamento" a "Categoría" en toda la interfaz (sin tocar la columna ni
  el código interno) y correr este mismo análisis contra la base de datos
  real antes de aplicarlo en producción.
- **Selector de Proveedores editable en Nuevo/Editar producto (2026-11-26)**:
  lo que en la Etapa 1 era de solo lectura (`$proveedoresProducto`, visible
  solo al editar) ahora se puede buscar, agregar, quitar y crear sin salir de
  la página — visible también al **crear** un producto nuevo. El código del
  proveedor (`producto_proveedor.codigo_proveedor`) sigue editándose solo
  desde Compras → Proveedores; este selector no lo toca.
  - Todo es un borrador en el navegador (chips + `<input type="hidden"
    name="proveedores[]">` regenerados por JS) — nada se guarda hasta
    presionar el "Guardar" general del formulario. `ProductosController::
    formulario()` filtra esos ids contra los proveedores que de verdad
    existen (nunca confía en lo que mandó el navegador) y llama
    `Compra::reconciliarProveedoresDeProducto()` (agrega los que faltan,
    quita los que sobran, **sin tocar** el `codigo_proveedor` de los pares
    que ya estaban — probado con un producto de dos proveedores, uno con
    código propio: al quitar el otro y guardar, el código no se pierde).
  - Buscador por AJAX (`productos_proveedor_buscar.php` →
    `Compra::buscarProveedores()`) y modal "Proveedor nuevo"
    (`producto_proveedor_crear.php` → `Compra::crearProveedorSinDuplicar()`,
    mismo criterio de nombre normalizado que la migración de arriba) —
    mismo patrón visual que el pop-up de "Agregar factura"
    (`.modal-fondo`/`.modal-confirmar`, `facturas/panel.php`).
  - `crearProveedorJson()` es el primer endpoint JSON del sistema que
    **escribe**: valida el CSRF a mano (`Session::csrfValido()`, no
    `BaseController::verificarCsrf()`, que redirige en vez de responder
    JSON). Ojo encontrado al programar: `http_response_code(419)` (código
    no estándar que algunos frameworks usan para "token expirado") hace que
    este Apache con mod_php devuelva un 500 real en vez de 419 — se usa
    **403** en su lugar.
  - Probado con `curl` directo: sin token CSRF → 403; nombre vacío → 422;
    crear "ARCOR" cuando ya existe "Arcor" → reutiliza el mismo id (no
    duplica); guardar un producto con un `proveedor_id` inexistente en
    `proveedores[]` → se ignora en silencio, el resto del producto se
    guarda igual.
- **Rediseño de Nuevo/Editar producto (2026-11-29, dos vueltas)** (histórico: reemplazado el
  2026-12-30, ver «Formulario de producto y calculadora»): solo
  visual/orden de campos, ninguna funcionalidad cambió. Orden final: Código
  → Nombre → Precio de venta/costo (lado a lado, `.campo-fila`) →
  **Proveedores** → Departamento → Opciones (al final, justo antes de
  Guardar). La primera vuelta agrupó todo en secciones con encabezados y le
  dio a Proveedores una tarjeta con fondo/borde de color — el dueño la
  encontró recargada y poco fiel a la estética del sitio ("prefería su
  diseño anterior"). Se simplificó: mismos `.campo` de siempre, sin
  secciones ni encabezados nuevos; Proveedores solo con su `<label>` en el
  color del módulo (`#0d9488`) para destacarlo un poco, sin caja ni fondo
  (`.campo-proveedores`). El único ajuste de fondo real fue descubrir que
  `.form-pagina .campo { margin-bottom: 14px }` ya resuelve el ritmo
  vertical entre campos — las secciones nuevas estaban duplicando ese
  espaciado y por eso se veía desordenado.
  - **"Precio mayoreo" fuera del formulario**: mismo patrón ya usado con
    "Tipo de venta"/"Afecto a IVA" — no se usa por ahora ("si es necesario
    se vuelve a programar"), la columna y el valor que ya tenía cada
    producto se preservan intactos (`ProductosController::formulario()` ya
    no lee `precio_mayoreo` del POST, usa `$original['precio_mayoreo']` al
    editar). Probado: un producto con `precio_mayoreo=777` se guardó sin
    tocar nada más y el valor siguió en 777.
- **Categorías de producto (2026-11-29)**: reemplaza el texto libre que
  tenía "Departamento" (vacío desde la migración de arriba — por eso el
  desplegable no sugería nada). El sistema ya tenía resuelto este mismo
  problema para Gastos (`categorias_gasto`/`GastosController::categorias()`)
  — se copió ese patrón, con un ajuste de fondo: `productos.departamento`
  **sigue siendo texto** (no se agregó `categoria_id`, para no tocar
  Excel/promociones/`venta_items`/reportes históricos que ya lo leen como
  texto), así que **renombrar** una categoría también actualiza el texto en
  los productos que la usan (`Producto::renombrarCategoria()`, en una
  transacción). Nace **sin semilla** (tabla vacía a propósito, el dueño la
  llena desde cero) — `categorias_productos.php` → `ProductosController::categorias()`.
  - **Permisos**: admin y vendedor ven, crean y renombran por igual
    (`exigirPermiso('productos')`, ya compartida); **activar/desactivar/
    eliminar es solo admin** (`$esAdmin = puede($usuario, 'usuarios')`,
    chequeado también en el servidor antes de tocar nada — probado con un
    POST directo de una sesión de vendedor con token válido: rechazado).
    Crear una categoría desde el modal "+ Categoría nueva" del formulario
    (`producto_categoria_crear.php`) también es admin y vendedor.
  - **Categorías desactivadas**: se conservan en los productos que ya las
    tenían (siguen apareciendo al editar esos productos, marcadas
    "(desactivada)"), pero no se pueden asignar a otro — ni por el
    `<select>` (que solo lista las activas) ni por un POST armado a mano:
    `ProductosController::formulario()` valida que la categoría enviada
    esté activa, o sea exactamente la que ese producto ya tenía. Probado
    con `curl`: asignarle una categoría inactiva a un producto que no la
    tenía antes → rechazado.
  - **Misma protección que la carga de Excel, extendida a "Unificar
    catálogos"**: ninguno de los dos sobrescribe la categoría ya asignada a
    mano de un producto existente (`reemplazar_catalogo()` y
    `aplicar_unificacion()` en `lib/productos.php` ya no incluyen
    `departamento` en sus `INSERT`/`UPDATE`), y un producto nuevo que entra
    por cualquiera de los dos canales nace sin categoría. Es la misma razón
    por la que "Precio mayoreo"/"Tipo de venta" tampoco se leen del Excel:
    un canal que no se puede gobernar no debe seguir escribiendo un campo
    que ahora sí se gobierna. Probado con las dos funciones llamadas
    directo (sin pasar por la subida real de un archivo): un producto con
    categoría ya asignada no la pierde aunque el Excel/la comparación traiga
    otro texto; uno nuevo nace sin categoría.
  - **Auditoría completa**: `crear_categoria`/`renombrar_categoria`
    (con antes/después)/`activar_categoria`/`desactivar_categoria`/
    `eliminar_categoria`, todas agregadas también al filtro por acción de
    `historial_productos.php` (a diferencia de `asignar_producto_proveedor`
    de la Etapa 1, que quedó fuera de ese filtro — acá el dueño pidió
    explícitamente que estas sí se puedan filtrar).
  - Etiqueta renombrada de "Departamento" a "Categoría" en toda la interfaz
    que corresponde (formulario, listado y su filtro, historial, "Consultar
    Catálogo", Inventario) **sin tocar la columna ni el código interno**
    (sigue siendo `productos.departamento`/`$deptos`/`$fDepto` por dentro) —
    excepto "Ventas por departamento" en Ingresos, que es
    `corte_departamentos` (el reporte propio de Eleventa al cerrar caja, un
    concepto ya desacoplado y distinto), que **no se renombra** a propósito.
- **Separar Proveedores de Compras (2026-11-29)**: `compras.php` no tenía
  ningún botón de menú para llegar a ella, y mezclaba cuatro cosas en una
  sola pantalla: registrar mercadería, historial de compras, el directorio
  de proveedores y —dentro de cada proveedor— sus productos y sus
  representantes. Se separó solo la parte de Proveedores a un módulo propio
  (`proveedores.php` → `App\Controllers\ProveedoresController`), **exclusivo
  de administradores** (`exigirPermiso('usuarios')`, mismo criterio que
  Negocios/Usuarios), dentro del menú Administración, debajo de "Usuarios".
  Compras queda intacta (mismas rutas, mismo controlador, solo sin la
  sección de Proveedores) y sigue **oculta del menú** — es una etapa futura
  (definir pedidos/recepción/historial/costos; cuando esté lista tendrá su
  propio ítem en el menú principal, debajo de "Productos").
  - **Se movió tal cual** (ningún método de negocio nuevo): las acciones
    `proveedor`/`asignar_producto`/`quitar_producto`/`guardar_representante`/
    `eliminar_representante` y `buscarProductoJson()` pasaron de
    `ComprasController` a `ProveedoresController`; `App\Models\Compra` **no
    se tocó ni se renombró** (sigue siendo la misma clase — renombrarla
    habría afectado también a `ProductosController`, que la usa para el
    selector de proveedores de Nuevo/Editar producto, sin relación con este
    cambio).
  - **Lo que NO se tocó, a propósito**: el selector de proveedores en
    Nuevo/Editar producto (`ProductosController::buscarProveedorJson()`/
    `crearProveedorJson()`, permiso `'productos'`, compartido admin+vendedor)
    sigue exactamente igual — las vendedoras **conservan** su forma actual
    de buscar/crear/asignar/quitar proveedores desde ahí. Lo único que
    pasó a ser exclusivo de administradores es la pantalla nueva (el
    directorio completo, asignar/quitar productos desde la ficha del
    proveedor, y administrar representantes).
  - **Mejoras al trasladarla**: la lista ya no se acota por negocio
    seleccionado (`Compra::proveedoresTodos()`, nuevo método — no toca
    `proveedoresDe()`, que Compras sigue usando igual para su combo de
    "Registrar mercadería"): se ven los 48 de una vez, con una columna que
    indica a qué negocio pertenece cada uno ("Los dos negocios" o el nombre
    específico). Se agregó un buscador por nombre y un filtro de
    Todos/Activos/Inactivos (mismo patrón de `productos.php`), y columnas
    con la cantidad de productos y de representantes de cada proveedor
    (subconsultas sobre `producto_proveedor`/`usuarios`). El formulario
    "Nuevo proveedor" ahora pide el negocio explícitamente con un
    `<select>` cuando no se marca "Sirve para los dos negocios" (antes
    dependía del selector de negocio que traía la pantalla de Compras, que
    ya no existe acá). Se quitó el `<details>` colapsable de antes: ahora es
    el contenido principal de la página.
  - Probado con `curl` directo: el directorio muestra los 48 proveedores sin
    depender de `negocio_id`; crear uno para un negocio específico (no
    "ambos") guarda el `negocio_id` correcto; asignar/quitar un producto y
    crear un representante funcionan igual que antes; `compras.php` sigue
    registrando mercadería y ya no tiene la sección de Proveedores; una
    sesión de vendedor recibe 302 tanto en `proveedores.php` como en
    `proveedores_producto_buscar.php`, y no ve "Administración" en el menú;
    una sesión de admin sí ve "Administración" → "Proveedores".
- **Diseño futuro: Pedidos y automatización de abastecimiento (visión
  definida 2026-11-29, nada construido todavía)**: conversación con el
  dueño sobre cómo aprovechar el rol `representante` más allá del catálogo
  de solo lectura actual. Objetivo: facilitar el trabajo de los
  proveedores y automatizar progresivamente el abastecimiento, **sin
  obligar a ningún proveedor a usar el sistema**. Tres modalidades deben
  convivir: (1) el representante prepara y envía propuestas de pedido
  desde su celular; (2) la vendedora prepara pedidos y los envía al
  proveedor; (3) los proveedores que no quieran usar el sistema siguen
  igual que siempre (visitas, llamadas, WhatsApp) — el pedido es un apoyo
  **opcional**, nunca obligatorio: si la compra se cierra en la visita
  misma, se sigue registrando la recepción directo en Compras, sin pasar
  por ningún pedido. Decisiones ya tomadas sobre el modelo, para cuando se
  construya:
  - **Un solo tipo de "pedido"**, no dos flujos separados: un registro con
    un campo de origen (`vendedora` o `representante`), para que el
    historial de cada proveedor quede junto sin importar quién lo inició.
  - **Estados**: borrador → enviado → confirmado → recibido (vinculado al
    registro de "Registrar mercadería recibida" que ya existe en Compras,
    cerrando el ciclo).
  - **Confirmación híbrida**: cuando ambas partes usan el sistema (proveedor
    con representante activo), el que recibe el pedido lo acepta/rechaza/
    ajusta directamente en la plataforma. Cuando el proveedor no usa el
    sistema, la vendedora o el administrador puede registrar la
    confirmación a mano (indicando el medio: WhatsApp, teléfono,
    presencial). En los dos casos queda guardado quién confirmó, cuándo y
    de qué forma.
  - **Restricción real por sucursal**: el casillero "Sucursales que puede
    ver" del representante (ya existe, tabla `usuario_negocio`) hoy solo
    cambia el texto de saludo del portal — no filtra productos (ver
    "Proveedores — Etapa 2" arriba). Con pedidos, pasaría a limitar a qué
    negocio(s) puede dirigir una propuesta (el catálogo de productos sigue
    siendo compartido entre ambos negocios, eso no cambia).
  - **Activar/desactivar representante sin eliminar**: hoy no existe
    ningún interruptor así en `usuarios` (solo "Eliminar", que borra todo
    sin opción de pausar). Falta agregar una marca de activo/inactivo que
    bloquee el login sin perder catálogo/historial/sucursales asignadas,
    para poder reactivar después tal como estaba.
  - **A futuro, sin definir aún**: sugerencias de compra basadas en datos
    de ventas, sin depender necesariamente de que el negocio tenga el
    control de inventario (`negocios.control_stock`) activado — queda
    anotada como idea, no como diseño.
  - **Pospuesto explícitamente por el dueño (2026-11-29)**: no se
    construye nada de esto todavía. La prioridad inmediata es terminar y
    mejorar lo que ya existe del portal de representantes (Etapa 2 de
    Proveedores), sin tocar Compras ni empezar el sistema de pedidos.
- **Representantes — activar/desactivar y "Último ingreso" (2026-11-29)**:
  primeras dos mejoras chicas de la lista acordada para esta etapa (ver el
  punto anterior), implementadas una por una, cada una probada por separado.
  - **Activar/desactivar sin eliminar**: nueva columna `usuarios.activo`
    (por defecto 1, así que ninguna cuenta existente se ve afectada).
    Acción `toggle_representante` en `ProveedoresController` (mismo patrón
    que `toggleCategoria()` de Productos: `SET activo = 1 - activo`),
    botón "Activar"/"Desactivar" junto a Editar/Eliminar en
    `proveedores/index.php`, con la misma insignia verde/gris que ya usa
    el Directorio. Una cuenta desactivada no puede loguearse
    (`lib/auth.php::login()` revisa `activo` DESPUÉS de verificar la
    contraseña — nunca antes, para no filtrar si un correo existe — y
    muestra un mensaje específico en vez de "credenciales incorrectas").
    Si ya tenía sesión abierta en otro dispositivo, se cierra sola en su
    próxima acción: `usuario_actual()` ahora revisa `activo` contra la
    base de datos (cacheado por request con una variable `static`, para
    no repetir la consulta en el mismo request) y destruye la sesión si ya
    no es válida — con un `try/catch` que la trata como activa si la
    columna todavía no existe en ese servidor (mismo criterio de "nunca
    tumbar el login" que `motivo_bloqueo_login()`). Nada se borra al
    desactivar: catálogo, sucursales e historial quedan intactos.
  - **"Último ingreso"**: nueva columna `usuarios.ultimo_ingreso`
    (`DATETIME NULL`), que `login()` actualiza con `NOW()` **solo** en un
    login exitoso (nunca al navegar el portal). Columna nueva en la tabla
    de representantes con texto relativo (`lib/ui.php::
    ultimo_ingreso_texto()`: "Hoy"/"Ayer"/"Hace N días"/"Hace N
    semanas"/"Nunca ha ingresado") y la fecha/hora exacta en el `title`
    (tooltip). Es una función **nueva**, separada a propósito de
    `hace_tiempo()` (que ya usa Productos y no se tocó): el dueño pidió
    agrupar por semana entre los 7 y 29 días, algo que `hace_tiempo()` no
    hace y que no correspondía cambiarle ahí.
  - Probado con `curl` directo: desactivar invalida una sesión ya abierta
    (confirmado con las cabeceras de redirección, no solo la pantalla);
    login con clave correcta mientras está desactivada muestra el mensaje
    específico; reactivar permite loguearse de nuevo con la misma clave;
    login fallido no actualiza `ultimo_ingreso`; navegar el portal sin
    volver a loguearse tampoco; quedó la auditoría de
    activar/desactivar/crear representante. Suite completa (42 rutas)
    sigue en verde.
- **Zona horaria centralizada en America/Santiago (2026-11-29)**: al probar
  "Último ingreso" aparecieron relojes desalineados en el ambiente local —
  diagnóstico completo antes de tocar nada, a pedido del dueño:
  - **Lo que ya estaba bien**: `app/bootstrap.php` ya fijaba
    `date_default_timezone_set('America/Santiago')` para PHP en toda
    pantalla del panel (Fase 19 de la migración) — el supuesto problema
    que se vio primero era en realidad un script de prueba suelto que no
    pasaba por ahí (corría con el `php.ini` de ese XAMPP, que tiene
    `Europe/Berlin` en vez de la zona real del PC).
  - **Lo que sí faltaba (ahora corregido)**: dos puntos de entrada quedan
    **fuera** del router (`migrar.php` y `api/facturas.php`, ver el
    comentario de `app/routes.php`) y por lo tanto nunca pasaban por
    `app/bootstrap.php`. Se movió el `date_default_timezone_set(...)` a
    `lib/db.php` (mismo criterio que el hallazgo H4 de la auditoría, ya
    documentado ahí: "es el archivo que requiere prácticamente toda
    página, directo o indirecto" — ahora cubre también los dos que faltaban).
  - **El hallazgo más de fondo**: nada fijaba la zona horaria del lado de
    **MySQL**. `NOW()`/`CURRENT_TIMESTAMP()` y la conversión de las
    columnas `TIMESTAMP` (hay varias: `creado_en`/`actualizado_en` en casi
    toda tabla, además de `ventas.fecha`/`cortes.cerrado_en`/etc. que son
    `DATETIME` pero se escriben con `NOW()`) dependen de la zona horaria
    de la *sesión* de MySQL, que por defecto es la del propio servidor
    (`SYSTEM`) — en este PC coincide con Chile porque así está configurado
    ese MariaDB local, pero nada garantiza que el MySQL de producción
    también lo esté.
  - **Por qué no se fijó "America/Santiago" directo en MySQL**: confirmado
    con una prueba de solo lectura que esa base **no tiene cargada** la
    tabla `mysql.time_zone_name` (0 filas) — sin ella, `SET time_zone =
    'America/Santiago'` falla con error. Es lo normal en XAMPP y en la
    mayoría del hosting compartido (cargarla requiere acceso a nivel de
    sistema que un plan compartido como cPanel no suele dar).
  - **Por qué tampoco se fijó un desfase fijo como `-03:00`**: Chile
    cambia entre horario de verano (`-03:00`) e invierno (`-04:00`) dos
    veces al año — un número fijo quedaría mal durante varios meses sin
    que nada avise.
  - **La solución**: `lib/db.php::desfase_horario_chile()` le pregunta a
    PHP (que sí sabe la regla de Chile mediante la zona con nombre
    `America/Santiago`, sin configuración extra) qué desfase corresponde
    *en este instante* y se lo pasa a MySQL como número
    (`SET time_zone = '-03:00'`/`'-04:00'`) justo al abrir la conexión, en
    `obtener_pdo()`. Se recalcula en cada conexión nueva (nunca se
    guarda), así que el día del cambio de hora se ajusta solo. Funciona en
    cualquier MySQL/MariaDB sin necesitar la tabla de nombres, y **no
    reescribe ningún dato ya guardado** — solo cambia cómo esa sesión
    calcula/interpreta la hora de ahí en adelante. Como
    `App\Core\Database::pdo()` es un envoltorio sobre esta misma conexión
    (no crea una segunda), cubre por igual el código viejo (`lib/*.php`) y
    el nuevo (`App\Models\*`).
  - **Probado** (todo de solo lectura o con registros efímeros propios,
    sin tocar datos reales): la fórmula del desfase da `-03:00`/`-04:00`
    correctamente en fechas simuladas de enero/julio y justo antes/después
    de los dos cambios de hora de 2025-2026; `NOW()` de MySQL y `date()`
    de PHP coinciden al segundo; un gasto efímero (creado y borrado en la
    prueba) quedó con `creado_en` exacto; una venta/corte/factura/auditoría
    reales existentes se siguen leyendo con fechas coherentes; los dos
    puntos de entrada sueltos (`migrar.php`/`api/facturas.php`) quedaron
    confirmados en `America/Santiago` en vez de la zona del `php.ini` del
    servidor; suite completa (42 rutas) sigue en verde.
  - **Pendiente, fuera de esta ronda**: confirmar en producción (con una
    consulta de solo lectura, `SELECT @@system_time_zone, NOW(),
    UTC_TIMESTAMP();`) si su MySQL ya refleja la hora de Chile, antes de
    decidir si vale la pena llevar este mismo cambio allá — no se tocó
    producción ni se subió nada a GitHub en esta ronda.
- **Representantes — cambiar su propia contraseña (2026-11-29)**: tercera
  mejora chica de la lista acordada (ver más arriba). Nueva pantalla
  `portal_proveedor_clave.php` → `PortalProveedorController::clave()`, con
  un link "Cambiar mi contraseña" junto a "Cerrar sesión" en el topbar del
  portal (`.topbar-acciones`, CSS nuevo para que quepan los dos botones sin
  desbordar en celular — antes solo había uno). Pensada primero para
  celular: un solo formulario (contraseña actual, nueva, confirmar), un
  único casillero "Mostrar contraseñas" que alterna los 3 campos a la vez
  (más simple en una pantalla chica que un ícono por campo), sin JS más
  allá de ese toggle.
  - **Validación, en orden**: contraseña actual correcta
    (`password_verify()`) → nueva de al menos 6 caracteres (mismo mínimo
    que ya exige `ProveedoresController` al crear un representante) → las
    dos nuevas coinciden. `Usuario::cambiarClavePropia()` exige además
    `rol='representante'` en el `UPDATE` (defensa de más, ya que la ruta
    solo la puede pisar ese rol).
  - **Sin recuperación por correo, a propósito** (decisión explícita del
    dueño): si el representante la olvida, sigue siendo el administrador
    quien se la cambia desde Proveedores — no hay "¿olvidaste tu
    contraseña?" en esta pantalla.
  - **Auditoría sin la contraseña**: `registrar_auditoria()` con
    `accion='cambiar_clave_representante'` solo guarda el hecho de que
    cambió, nunca ningún valor de clave (antigua ni nueva).
  - Probado con `curl` directo: contraseña actual incorrecta, las dos
    nuevas distintas, y nueva muy corta → los tres casos rechazados sin
    tocar nada (confirmado reintentando login con la contraseña vieja);
    cambio correcto → la vieja deja de servir y la nueva funciona de
    inmediato; un token CSRF inválido no cambia nada; un admin no puede
    entrar a esta pantalla (no tiene el permiso `portal_proveedor`);
    quedó la auditoría sin ninguna contraseña en texto plano. Probado
    también a mano en el navegador, con la ventana en tamaño de celular
    (375px): el botón nuevo, el formulario y el casillero de mostrar/
    ocultar se ven y funcionan bien en esa pantalla.
- **Representantes — rediseño móvil del portal (2026-11-29)**: quinta y
  última mejora chica de la lista acordada. El dueño pidió una revisión
  visual primero (sin tocar nada), con una cuenta de prueba de 18 productos
  reales (nombres largos incluidos) en 320px/375px — encontró que la tabla
  de 3 columnas partía el nombre del producto en 4-6 líneas por fila, y que
  en pantallas angostas (320px, celulares más viejos/económicos) la
  columna "Tu código" quedaba cortada del lado derecho, visible solo
  deslizando el dedo dentro de la tabla sin ninguna pista de que se podía
  — confirmado con medición real (`scrollWidth` de `.tabla-wrap` mayor que
  su `clientWidth`), no solo a ojo. Una vez aprobada la propuesta:
  - **Catálogo del representante, de tabla a tarjetas**
    (`app/views/portal_proveedor/index.php`): una tarjeta por producto
    (`.producto-card`), nombre como título (`.producto-nombre`, en negrita)
    y código/código propio como "chips" chicos debajo
    (`.producto-chip`/`.chip-propio` para "Tu código", que ahora se omite
    por completo si no tiene valor — antes mostraba un "—" aunque no
    aplicara). CSS nuevo, `.productos-grid` con
    `grid-template-columns: repeat(auto-fill, minmax(230px, 1fr))`: una
    sola columna en celular, varias en escritorio solo, **sin tabla
    aparte** — se descartó mantener la tabla en escritorio porque el grid
    ya es igual o más cómodo ahí (visto en el navegador a 800px: 2
    columnas, denso y prolijo) y evita mantener dos diseños para los mismos
    datos. El buscador y su script **no se tocaron en su lógica** (sigue
    siendo el mismo filtro por `textContent` sin ir al servidor): solo se
    actualizó el selector de `tbody tr` a `.producto-card`, porque la
    tabla ya no existe.
  - **Encabezado del portal, menos apretado**: nueva clase `.topbar-portal`
    (en `portal_proveedor/index.php` y `portal_proveedor_clave.php`,
    agregada junto a `.topbar` — la clase base **no se tocó**, así que el
    resto del dashboard, que también usa `.topbar`, queda exactamente
    igual) que en celular (`@media max-width:480px`) pasa el título y los
    botones a dos filas propias en vez de competir por el mismo espacio:
    el título arriba, "Cambiar mi contraseña"/"Cerrar sesión" abajo
    ocupando el ancho completo a partes iguales (`flex:1` cada uno).
  - **Saludo del portal, arreglado**: cuando el representante no tiene
    ninguna sucursal asignada, el texto traía un espacio raro antes del
    punto final ("...que Minimark tiene registrados ."); se simplificó la
    construcción de la frase para que nunca pase, con o sin sucursales.
  - **Sin cambios, a propósito** (pedido explícito del dueño): el buscador
    y el formulario de "Cambiar mi contraseña" (`clave.php`) quedaron
    intactos — ya funcionaban bien.
  - Probado: `curl` + lectura directa de la base de datos confirmando que
    la búsqueda sigue filtrando igual con la nueva estructura; medición
    real en el navegador a 320px y 375px sin ningún desbordamiento
    horizontal (antes sí lo había a 320px); vista de escritorio (800px)
    con el grid en 2 columnas; suite completa (42 rutas) sigue en verde.
- **Campo "Sucursales que puede ver" renombrado y aclarado (2026-11-29)**:
  en la ficha del proveedor (`proveedores/index.php`), el nombre del campo
  sonaba a un filtro real del catálogo cuando no lo es (ver la entrada de
  "Diseño futuro: Pedidos" más arriba — hoy solo cambia el saludo del
  portal). Renombrado a **"Sucursales asignadas"** y con una frase
  debajo de las casillas, mismo estilo que el resto de ayudas de esa
  pantalla (`campo-ayuda`): *"Esto es solo informativo por ahora: el
  catálogo que ve el representante es el mismo sin importar qué marques
  aquí."*
- **"Ver" en el Directorio de Proveedores no parecía hacer nada
  (2026-11-29)**: bug real, encontrado por el dueño al recorrer la
  pantalla con él. El link sí navegaba a `proveedores.php?proveedor=ID` y
  esa URL sí carga los paneles "Productos de X" y "Representantes de X"
  (ahí es donde se crea un representante) — pero quedan **debajo** del
  Directorio completo (48 proveedores) y del panel "Nuevo proveedor", así
  que sin ningún salto automático, un clic en "Ver" devolvía al usuario al
  mismo tope de la página de siempre, sin ninguna señal de que algo había
  cambiado. Arreglado agregando un ancla: el link ahora es
  `proveedores.php?proveedor=ID#detalleProveedor` y el panel "Productos de
  X" tiene `id="detalleProveedor"` — el navegador salta solo a esa sección
  al hacer clic. Probado en el navegador: clic en "Ver" de un proveedor
  real salta directo a "Productos de [ese proveedor]", saltándose el
  directorio entero. Suite completa (42 rutas) sigue en verde.
- **Menú: grupo desplegable "Productos" (2026-11-29)**: reorganización pura
  del menú (`lib/ui.php::cabecera_dashboard()`), sin tocar contenido ni
  funcionamiento de ninguna pantalla. El ítem suelto "Productos" (iba
  directo a `productos.php`) se convirtió en un grupo desplegable, mismo
  estilo/comportamiento que "Administración": "Catálogo de productos"
  (`productos.php`), **"Proveedores" trasladado desde Administración**
  (`proveedores.php`) y **"Compras"**, que hasta ahora no tenía ningún
  ítem de menú (`compras.php`, Etapa futura de Proveedores/Reposición —
  sigue sin pedidos ni nada nuevo, solo ganó una entrada en el menú).
  - **Un solo lugar decide qué se ve**: cada ítem del grupo sigue
    exigiendo el permiso que ya tenía (`'productos'` para Catálogo y
    Compras — Compras siempre usó ese permiso en
    `ComprasController::index()`, compartido con vendedoras; `'usuarios'`
    para Proveedores, sin cambios) — nada de esto se tocó, solo se movió
    dónde aparece el link. Una vendedora ahora VE "Compras" en el menú por
    primera vez (antes solo lo hubiera encontrado escribiendo la URL a
    mano) — es la consecuencia esperada de agregarlo al menú con el mismo
    permiso de siempre, no un cambio de permisos.
  - **Grupo se mantiene abierto en sus 3 páginas**: mismo mecanismo que
    Administración (`$productosAbierto = in_array($activo, ['productos',
    'proveedores', 'compras'], true)`). `compras/index.php` pasaba
    `cabecera_dashboard($usuario, 'herramientas', ...)` desde antes de
    tener su propio ítem (aproximaba con "Herramientas" a falta de uno
    real) — se cambió a `'compras'` para que resalte su propio ítem nuevo
    en vez de uno ajeno. Es el único cambio fuera de `lib/ui.php`/
    `estilo.css` en toda esta reorganización.
  - **Íconos nuevos**: `'proveedores'` (camión) y `'compras'` (bolsa),
    agregados a `icono()`; "Catálogo de productos" reusa el mismo ícono de
    caja que ya tenía el ítem suelto. El helper `$sub()` (hasta ahora solo
    texto, sin ícono — así siguen Negocios/Usuarios, sin cambios) ganó un
    parámetro opcional de ícono para poder usarlo acá sin afectar los
    ítems de Administración que no lo pasan.
  - **Script del acordeón generalizado**: antes el clic para abrir/cerrar
    dependía de ids fijos (`grupoAdmin`/`btnAdmin`); ahora cualquier
    `.grupo-toggle` abre su propio `.nav-grupo` más cercano
    (`querySelectorAll` + `closest()`), así agregar un tercer grupo el día
    de mañana no requiere tocar este script de nuevo.
  - Probado en el navegador con **ambos roles**: admin ve "Productos"
    (Catálogo/Proveedores/Compras) y "Administración" (Negocios/Usuarios,
    sin Proveedores) como dos acordeones independientes, cada uno resalta
    su página activa y permanece abierto al navegar entre sus propias
    opciones; vendedor ve "Productos" con solo Catálogo y Compras (sin
    Proveedores, sin ver "Administración" en absoluto) — igual que antes,
    solo reordenado. Suite completa (42 rutas, los dos roles) sigue en
    verde.
- **Proveedores — ficha individual, edición, activar/desactivar y modal de
  representante (2026-11-29)**: separación grande del módulo, a pedido del
  dueño tras recorrer la pantalla juntos y notar que "Ver" llevaba a una
  sección larga, sin edición de datos y con el formulario de representante
  siempre visible debajo de la tabla.
  - **Dos pantallas en vez de una**: `proveedores.php` (`index()`) queda
    **solo** como directorio — buscar, filtrar, crear. Todo lo de UN
    proveedor (datos, productos, representantes) se movió a una pantalla
    nueva, `proveedor.php?id=ID` (`ProveedoresController::ficha()` →
    `proveedores/ficha.php`), mismo criterio de nombres que ya usa el
    sistema (`cliente.php` es la ficha de UN cliente de Fiados). "Ver" del
    directorio apunta ahí; ya no hace falta el ancla `#detalleProveedor`
    del arreglo anterior (2026-11-29, bug de "Ver" no hacía nada), porque
    ahora es una página propia, no una sección más abajo en la misma.
  - **Edición de datos del proveedor** (antes no existía: solo se podía
    crear): `Compra::actualizarProveedor()`, acción `actualizar_proveedor`
    en la ficha, detrás de un "Editar datos" plegable (`<details>/<summary>`
    nativo, mismo patrón que "+ Registrar fiado" en `fiados/ficha.php` —
    sin JavaScript). Audita con diff (`cambios_json()`, igual criterio que
    "renombrar categoría de producto") sobre nombre/RUT/teléfono/correo/
    negocio — acción `editar_proveedor`.
  - **Formularios de creación simplificados** (el de la ficha de
    Proveedores Y el modal rápido "+ Proveedor nuevo" de Nuevo/Editar
    producto): ambos piden ahora solo **Nombre** y **RUT**. El teléfono y
    el correo comercial se completan después desde la ficha — no se
    pierde nada, solo se difiere cuándo se pide cada dato.
  - **Activar/desactivar proveedor** (`Compra::toggleActivoProveedor()`,
    mismo patrón `activo = 1 - activo` que ya se usa para representantes y
    categorías): conserva productos asociados, representantes e historial
    intactos; **no afecta en nada la venta de esos productos** (el
    catálogo es independiente del proveedor). Reglas que sí se aplican,
    probadas una por una:
    - Desaparece del combo de "Proveedor" en Compras → Registrar
      mercadería (`proveedores_de()` en `lib/pos.php` ya filtraba
      `activo=1`, no hubo que tocarlo) y **también** de la búsqueda de
      proveedores en Nuevo/Editar producto (`Compra::buscarProveedores()`
      ahora agrega `AND activo = 1` — antes no filtraba ahí).
    - Su ficha deja de mostrar el formulario de "Agregar producto" mientras
      esté inactivo (reemplazado por un aviso: "reactívalo para poder
      asociarle productos nuevos") — y el servidor **también** rechaza un
      `asignar_producto` directo por POST aunque alguien se salte la
      interfaz (`ProveedoresController::ficha()` revisa `$proveedor['activo']`
      antes de asignar, no solo la vista).
    - **Sus representantes no pueden entrar a su portal mientras esté
      inactivo**, sin importar su propio estado individual — es un
      segundo interruptor independiente, no uno que se mezcle con el del
      representante: `lib/auth.php::login()` ahora hace `LEFT JOIN
      proveedores` y bloquea con un mensaje propio ("El proveedor al que
      perteneces está desactivado...") si el proveedor está inactivo,
      incluso con la contraseña correcta; `usuario_actual()` hace la misma
      verificación en cada request, así que **una sesión de representante
      ya abierta también se cierra sola en su próxima acción** al
      desactivar el proveedor (mismo mecanismo que ya existía para
      desactivar un representante individual, extendido). Al reactivar el
      proveedor, cada representante vuelve a su **propio** estado
      individual (si ya estaba desactivado a mano, sigue desactivado) —
      probado explícitamente: se desactivó un representante mientras su
      proveedor seguía inactivo, se reactivó el proveedor, y ese
      representante en particular siguió bloqueado hasta reactivarlo
      también a él.
  - **Representantes — teléfono/WhatsApp** (`usuarios.telefono`, nueva
    columna, opcional): dato de la *persona* que atiende, distinto del
    teléfono *comercial* del proveedor (empresa) que ya existía. Columna
    nueva en la tabla de representantes de la ficha.
  - **"+ Nuevo representante" pasa a ser una ventana emergente** (antes:
    formulario siempre visible debajo de la tabla) — mismo lenguaje visual
    que el pop-up de "Agregar factura" (`.modal-fondo`/`.modal-confirmar
    modal-confirmar-ancho`), con sus campos organizados en una rejilla de
    2 columnas (`.factura-campos`, reutilizada tal cual). "Editar" en una
    fila de la tabla llena el mismo modal por JavaScript (atributos
    `data-*` en el botón) en vez de navegar a otra URL; si se llega con
    `?editar_rep=ID` en la URL (ej. un enlace guardado) el modal igual se
    abre ya precargado, sin JS, porque el servidor lo renderiza sin el
    atributo `hidden` en ese caso.
    - **Hallazgo durante la prueba visual**: las casillas de "Sucursales
      asignadas" quedaban con el nombre de la sucursal cortado (colapsado
      a ancho 0) cuando ese bloque vivía *dentro* de la rejilla de 2
      columnas — un choque conocido de CSS entre Grid y Flexbox anidados.
      Se solucionó sacando ese bloque fuera de `.factura-campos` (en vez
      de tocar el CSS compartido de `.lista-check`, que ya se usa bien en
      otras pantallas) — cero riesgo para los demás usos de esa clase.
  - Probado con `curl` directo (de punta a punta, incluida la limpieza de
    los datos de prueba): crear con solo nombre+RUT deja teléfono/correo
    en `NULL`; editar los datos después los completa y queda la auditoría
    con el diff; asignar un producto y crear un representante con
    teléfono funcionan; desactivar el proveedor bloquea la asignación
    (interfaz Y servidor), lo saca de la búsqueda de productos, cierra la
    sesión ya abierta del representante y bloquea un login nuevo con el
    mensaje específico; reactivar el proveedor respeta el estado
    individual de cada representante; el modal precarga bien al editar.
    Probado también a mano en el navegador: ficha, "Editar datos", el
    modal de representante (crear y editar, con el bug de las casillas ya
    corregido). Suite completa (42 rutas) sigue en verde.
- **Ficha de Proveedores: reordenar y contraer secciones (2026-11-30)**:
  a pedido del dueño, para reducir la información visible de entrada y
  dejar lo que se consulta con más frecuencia a la vista. Orden nuevo:
  **Datos del proveedor** (contraída por defecto) → **Representantes**
  (contraída por defecto) → **Productos asociados** (visible por
  defecto, sin cambios en su comportamiento). Antes las tres estaban
  siempre visibles, en otro orden.
  - Reutiliza el mismo mecanismo ya probado de "Buscar"/"Nuevo proveedor"
    en el directorio (`panel-filtros`/`panel-filtros-cab` + chevron que
    gira + clase `colapsado`), con un agregado genérico y nuevo en
    `estilo.css`: `.panel-filtros.colapsado .panel-colapsable-cuerpo {
    display: none; }` — antes ese mecanismo solo sabía esconder un
    `<form class="filtros">`; ahora cualquier contenido (datos de solo
    lectura, una tabla) puede envolverse en `.panel-colapsable-cuerpo` y
    colapsarse igual, sin tocar la regla vieja (sigue intacta para
    Buscar/Nuevo proveedor).
  - **Representantes** necesitaba además un botón de acción
    ("+ Nuevo representante") en la misma fila que el título plegable —
    no se puede anidar un `<button>` dentro de otro, así que se separaron
    en una fila propia (`.panel-filtros-cab-fila`, nueva, CSS mínimo) con
    el botón de plegar ocupando el espacio que sobra y el de acción al
    lado.
  - **Representantes empieza expandida solo si se llega editando uno**
    (`?editar_rep=ID`, ej. un enlace guardado): así el modal pre-cargado
    no aparece "flotando" sobre una tabla escondida.
  - No se tocó la lógica de ninguna acción (crear/editar/activar/
    desactivar/eliminar proveedor o representante, asignar/quitar
    producto): es un cambio puramente de maquetación y de qué se ve
    primero.
  - Probado en el navegador: orden correcto, ambas contraídas al entrar
    (salvo al editar un representante), cada una se expande con su
    propio clic sin afectar a la otra, "+ Nuevo representante" sigue
    abriendo el modal con la fila ya expandida. Suite completa (42
    rutas) sigue en verde.
- **Directorio de Proveedores: nombre en negrita (2026-12-12)**: columna
  Nombre de `proveedores/index.php` en negrita (`.tabla-proveedores
  td:nth-child(1)`, mismo criterio que Facturas/Gastos/Fiados); el RUT que
  va al lado en `.texto-tenue` se mantiene en peso normal a propósito, para
  no perder el contraste visual con el nombre.
- **Unificación visual del módulo Productos + recoloreo a verde
  (2026-12-17)**: dos ajustes puramente de diseño, sin tocar permisos,
  rutas ni ninguna tabla de la base de datos.
  - **`proveedores/index.php` (el directorio) le faltaba el encabezado
    estándar**: usaba el patrón viejo `cab-acciones` (sin ícono ni línea
    de color) de cuando el módulo se separó de Compras — se cambió al
    mismo `cab-modulo`/`modulo-badge` que ya usa el resto del sitio
    (incluida su propia ficha, `proveedores/ficha.php`, que ya lo tenía
    bien). El resto de la pantalla (buscador, filtros, panel "Nuevo
    proveedor", tabla) **no cambió de estructura** — ya usaba los mismos
    componentes compartidos (`.panel-filtros`, `.filtros`, `.tabla-wrap`)
    que el resto del sitio, solo le faltaba la cabecera. Se le agregó
    además el borde superior de color a `.tabla-proveedores` (no tenía
    ninguno), igual que ya tiene `.tabla-productos`.
  - **Mismo arreglo de encabezado, en otras 4 pantallas del Catálogo que
    tenían el mismo problema** (encontradas al auditar el módulo, el dueño
    pidió corregirlas de una vez): `productos/panel.php` ("Cargar/
    actualizar catálogo"), `productos/unificar.php` ("Unificar
    catálogos") y sus dos pantallas de revisión,
    `productos/importar_revision.php`/`unificar_revision.php` — mismo
    patrón `cab-modulo` + `cab-modulo-der` con el botón "Volver" que ya
    tenían, solo reubicado; íconos `subir`/`comparar` ya existentes,
    ninguno nuevo.
  - **Todo el módulo Productos (Catálogo, Proveedores, Inventario,
    Solicitar) pasó de turquesa (`#0d9488`) a verde** (`var(--verde-ok)`,
    el mismo que ya usa Caja/Ventas — confirmado que esa es la pantalla de
    Ventas con encabezado estándar, `pos.php` tiene su propio layout de
    kiosco y no usa `cab-modulo`). El turquesa **sigue existiendo y se
    sigue usando** en Compras, Promociones, Migración de Departamentos y
    el Gestor de Etiquetas (ninguno de esos se tocó) — por eso el cambio
    fue archivo por archivo (`modulo-turquesa` → `modulo-verde` en cada
    vista de estos 4 apartados), nunca tocando la definición de
    `.modulo-turquesa`/`.btn-pastilla-turquesa` en sí.
  - **Reutilizado `var(--verde-ok)` en vez de pegar un hex nuevo** en los
    pocos lugares que tenían el color suelto en CSS en vez de una clase:
    `.tabla-productos` (borde + precio de venta), `.tabla-historial`
    (historial de productos), `.campo-proveedores > label` (selector de
    proveedores del formulario de producto) y el *valor de reserva* de
    `.repo-tab`/`.repo-modal-tab`/`.repo-toast-ver`/`.repo-progreso-relleno`
    (`var(--pos-turquesa, ...)`) — este último con cuidado: dentro del POS
    esa regla nunca se nota (`--pos-turquesa` siempre tiene un valor real
    ahí, de `pos-temas.css`, según el tema activo), así que cambiar el
    *fallback* no afecta en nada el modal de "Solicitar" embebido en
    `pos.php` ni sus 3 temas — el único lugar donde ese fallback se ve de
    verdad es la pantalla standalone de Reposición, que es justo donde
    correspondía aplicar el verde.
  - Probado en el navegador (admin): las 4 pantallas del módulo + la ficha
    de proveedor + las 4 pantallas de Catálogo con el encabezado agregado,
    todas en verde, en escritorio y en vista móvil (375px); confirmado que
    Compras/Promociones siguen turquesa sin cambios. `scripts/smoke.php`
    76/76; `php -l` limpio en los 13 archivos de vista tocados.
- **Estandarización de los mensajes de éxito en todo el sistema
  (2026-12-27)**: antes de este cambio convivían **tres** estilos de
  "mensaje de éxito" distintos — `.aviso-flash.flash-ok` (nacido en
  Productos: fondo verde claro `#e8f8ef`, texto verde oscuro `#1e7e44`,
  borde suave, compacto, altura según contenido — el que el dueño pidió
  usar como referencia), `.mensaje-exito` (similar pero con otros tonos de
  verde, solo en `usuarios/index.php`) y `<div class="panel exito">` (el
  `.panel` blanco de siempre con el borde pintado de verde — fondo blanco,
  texto oscuro, mucho espacio interior, la pantalla de Configuración → IA y
  la de "Verificación de transferencias" en Negocios eran dos de los
  ejemplos más visibles). Ahora hay un solo estándar:
  - **`.aviso-flash.flash-ok`** (`assets/estilo.css`) es la clase única para
    cualquier mensaje de éxito de una sola línea, en cualquier pantalla —
    ya no es "de Productos", es del sistema completo. `.mensaje-exito` se
    **eliminó** del CSS (quedaba sin uso en ningún lado tras migrar
    `usuarios/index.php`). `.flash-error`/`.flash-aviso` (la misma familia,
    para error/advertencia) **no se tocaron** — este cambio fue
    exclusivamente sobre el estado de éxito, a pedido explícito del dueño.
  - **16 vistas migradas** de `<div class="panel exito"><p>TEXTO</p></div>`
    a `<div class="aviso-flash flash-ok">TEXTO</div>` (sin el `<p>` interno,
    igual que ya hacía Productos): `configuracion/ia.php`,
    `negocios/formulario.php` (sección Mercado Pago), `configuracion/respaldos.php`,
    `avisos/index.php`, `caja/index.php`, `compras/index.php`,
    `inventario/index.php`, `portal_proveedor/clave.php`,
    `promociones/index.php`, `proveedores/index.php`,
    `proveedores/ficha.php`, `asistencia_cierre/index.php`,
    `asistencia_correcciones/index.php`, `mi_asistencia/index.php` y
    `usuarios/index.php` (las dos apariciones, antes en `.mensaje-exito`).
  - **`.panel.exito` se conservó a propósito, redefinido como "panel de
    confirmación"** (no un mensaje de éxito simple): sigue existiendo para
    los dos casos reales donde el contenido es más que una línea —
    `configuracion/dispositivos.php` (el token de un solo uso de un
    dispositivo recién autorizado, con su propio campo + botón "Copiar") y
    `migracion_departamentos/index.php` (el resumen con lista de resultados
    tras aplicar la migración, y el aviso de "nada pendiente") — ambos con
    `<h2 class="panel-titulo">` y contenido propio, un widget distinto de
    un aviso de una línea. El comentario de `estilo.css` de cada clase
    ahora explica cuándo usar cuál.
  - **Lo que se dejó fuera, a propósito, por ser otro lenguaje visual ya
    establecido**: el `toast()` de `pos.php` (notificación flotante del
    kiosco de Ventas, con sus propios 3 temas en `pos-temas.css`) y
    `.repo-guardado` de Reposición (`reposicion.js`/`reposicion_detalle.js`
    — un indicador de texto discreto junto a un botón, sin fondo ni borde,
    no una caja de aviso). Ninguno de los dos es un "mensaje de éxito" en
    el sentido de esta estandarización, y mezclarlos habría roto su propio
    sistema de temas/compatibilidad.
  - Probado en el navegador (ambiente local): `configuracion_ia.php` con un
    mensaje de éxito real (clic en "Probar conexión") en escritorio y en
    375px, y `productos.php?msg=guardado` (la referencia, sin tocar) para
    confirmar que el resultado es visualmente idéntico. `php -l` limpio en
    los 16 archivos de vista tocados.

**Unificar catálogos** (`herramienta_unificar_productos.php`, **solo admin**
— mismo criterio que "Vaciar catálogo" e `historial_productos.php`: es una
fusión masiva que toca el catálogo de los dos negocios a la vez, 2026-11-17):
como cada local tiene su propio Eleventa, cada uno trae su propio Excel; con
el upsert de arriba, subir el Excel de un negocio **pisaba en silencio** el
nombre/precio de cualquier código que el otro negocio ya tuviera distinto, sin
avisar. Esta pantalla compara los dos Excel ANTES de tocar el catálogo real y
deja que el admin decida cada diferencia:
- `comparar_catalogos()` (`lib/productos.php`, función pura, sin tocar la BD)
  cruza por código de barras y clasifica cada producto en **igual** (mismo
  nombre normalizado y mismo precio de venta: pasa directo), **conflicto_precio**
  (mismo código, precio de venta distinto — aunque el nombre TAMBIÉN difiera: el
  precio se prioriza sobre el nombre), **conflicto_nombre** (mismo código,
  precio igual, solo cambia el nombre: menor riesgo), **solo_a/solo_b** (código
  exclusivo de un negocio: entra tal cual) o **revisar** (código distinto pero
  nombre normalizado idéntico entre lo que quedó suelto de cada lado: puede ser
  el mismo producto mal tipeado, o dos productos distintos). La detección de
  "revisar" es por **coincidencia exacta de nombre normalizado** (sin tildes,
  minúsculas, espacios), no por similitud difusa (Levenshtein) — a propósito:
  barato y predecible, coherente con "PHP plano sin frameworks"; detecta el
  caso real (mismo nombre, código distinto) sin comparar miles de productos
  entre sí. **Conflicto de precio y de nombre se separaron en dos tablas**
  (2026-11-17, a pedido del dueño: el precio es el dato más sensible y debe
  resolverse primero) — antes eran un solo grupo `'conflicto'`.
- `crear_unificacion()` guarda la comparación en `producto_unificaciones`
  (cabecera: los dos negocios, los dos archivos, totales por grupo —
  `total_conflicto_precio`/`total_conflicto_nombre` desde la separación—,
  `estado` revisando\|aplicada\|descartada) + `producto_unificacion_items` (un
  producto por fila, con los datos "_a"/"_b" tal como venían y, para
  igual/solo_a/solo_b, ya con los "_final" resueltos: no hay nada que decidir).
  Las filas de **conflicto** (precio o nombre) se resuelven con "Usar negocio
  A", "Usar negocio B" o "Personalizar" (nombre y/o precio de venta propios —
  en un conflicto de nombre el precio ya es el mismo en los dos negocios, así
  que si no se escribe uno nuevo se deja el que ya había; costo/mayoreo/
  departamento/tipo de venta siempre se completan con los del negocio A). Las
  de **revisar** se resuelven con "Mismo, usar A/B" (un solo producto, el otro
  código se descarta) o "Son distintos" (entran los dos códigos por separado,
  como si nunca se hubieran emparejado) — `resolver_item_unificacion()` por
  ítem. **Pantalla de revisión** (`unificar_revision.php`): cada decisión de
  conflicto se muestra como dos tarjetas de color fijo por negocio (azul =
  negocio A, morado = negocio B — los mismos colores que ya usan "Solo en
  A"/"Solo en B" en el resumen) en vez de botones de texto parecidos entre sí,
  para que nunca haga falta leer la etiqueta para saber a quién pertenece cada
  opción; un conflicto de precio además muestra la diferencia en pesos y en
  %, con una alerta visual (borde e ícono naranja) cuando supera el 25% — con
  catálogos reales de dos negocios independientes esto puede ser una fracción
  grande de los productos, así que vale la pena remarcar los casos más
  llamativos. **Límite de tarjetas por pantalla** (`$CAP_CONFLICTOS = 60` en
  la vista): con catálogos reales puede haber miles de conflictos (two
  negocios con precios sistemáticamente distintos fácilmente superan 1.000);
  mostrar todos de una haría la página enorme y lenta, así que cada tabla
  muestra como máximo 60 pendientes a la vez — se resuelven, se recarga la
  página y aparecen los siguientes (el orden es por id, así que el "cupo" se
  va liberando solo). Lo ya resuelto se lista como un chip por fila si son
  pocos (≤30) o como un conteo simple si son muchos, para no alargar la
  página al infinito.
- `aplicar_unificacion()` exige que **no quede ningún ítem sin resolver**
  (`contar_pendientes_unificacion()`), y recién ahí escribe el catálogo real en
  una sola transacción (mismo upsert por código de `reemplazar_catalogo()`),
  deja `producto_unificaciones.estado='aplicada'` con los totales
  nuevos/actualizados, y un registro en `auditoria` (módulo `productos`,
  acción `unificar_catalogo`). `descartar_unificacion()` la marca
  `'descartada'` sin tocar nada del catálogo. Ninguna de las dos borra la
  comparación: queda en el historial de la pantalla para consultar después.
- La pantalla queda disponible de forma permanente (no es una herramienta de
  un solo uso): sirve para la próxima vez que haga falta auditar o fusionar
  catálogos (ej. un tercer local).

**Exportar catálogo a Excel** (`producto_exportar.php`, mismo permiso que el
panel — `herramientas` — no solo admin, 2026-11-17 / **formato propio
2026-12-01**): descarga el catálogo completo en un `.xlsx`. El botón vive en
el panel principal de Productos y también en la pantalla de una unificación
ya aplicada.
- **Formato propio, independiente de Eleventa (2026-12-01, Etapa 1 de 3 — ver
  más abajo)**: el dueño notó que el Excel seguía siendo el formato viejo de
  Eleventa y pidió uno propio, adaptado a lo que el sistema ya tiene hoy
  (categorías reales, proveedores). Columnas nuevas, en este orden: **Código
  de barras, Nombre del producto, Precio costo, Precio venta, Categoría,
  Proveedores, Tipo de venta, Estado**. Se sacó **P. Mayoreo** (no se usa en
  ninguna pantalla — ver "Rediseño de Nuevo/Editar producto" más arriba).
  - **Categoría**: ahora exporta la categoría REAL del producto
    (`productos.departamento`, gobernada desde `categorias_producto`), ya no
    el texto suelto de Eleventa.
  - **Proveedores**: nueva, de solo lectura — los nombres de TODOS los
    proveedores asociados al producto, separados por coma
    (`GROUP_CONCAT` en `catalogo_completo()`), porque un producto puede tener
    más de uno y una celda de Excel no puede representar una relación
    muchos-a-muchos. Por eso quedó fuera de la futura importación (Etapa 2):
    es solo para mirar el catálogo de un vistazo, no para editar proveedores
    desde el Excel.
  - **Estado**: nueva, "Activo"/"Inactivo" (`productos.activo`).
  - **Código de barras SIEMPRE como texto**: acá estaba el problema real que
    reportó el dueño con una captura (códigos como "7,8029E+12" en vez del
    número completo) — `generar_excel_productos()` antes escribía el código
    como número cuando "parecía" numérico, y Excel decide solo mostrar un
    número largo así cuando no cabe en el ancho por defecto. Medido antes de
    tocar nada: **3.659 de 3.962 productos (92% del catálogo) tienen 12
    dígitos o más**, así que no era un caso raro. Ahora la celda del código
    siempre se guarda como texto (cadena compartida), sin importar cuántos
    dígitos tenga ni si son todos números — probado exportando el catálogo
    real completo y confirmando en el XML del `.xlsx` que un código de 13
    dígitos quedó guardado completo.
  - **`xl/styles.xml` nuevo** (antes el archivo no tenía ningún estilo):
    encabezado en negrita sobre el mismo azul oscuro del header del sistema
    (`#2c3e50`), ancho de columna fijado a mano para cada una (para que
    nombres largos y la lista de proveedores no se corten), primera fila
    congelada al hacer scroll, y un formato numérico "Texto" (`numFmtId 164,
    formatCode "@"`) aplicado a la columna Código — así, si alguien reabre
    el archivo y escribe un código nuevo a mano, Excel sigue tratando esa
    celda como texto en vez de convertirla sola en número.
  - **Los precios se escriben como número limpio** (igual que antes): se
    redondean a entero porque la BD guarda `.00` y el parser de montos
    chilenos interpreta el punto como separador de miles — sin este ajuste,
    un ciclo exportar→reimportar multiplicaría el precio por 100. Esto ya
    existía; se conservó igual.
  - **Solo se tocó la exportación**: `catalogo_completo()` y
    `generar_excel_productos()` en `lib/productos.php`. La importación
    (`parsear_excel_productos()`/"Cargar / actualizar catálogo"), la
    herramienta "Unificar catálogos" y el esquema de la base de datos
    **no se tocaron todavía** — siguen esperando el Excel viejo de
    Eleventa, a propósito (Etapas 2 y 3, pendientes, el dueño las pidió
    por separado). Consecuencia esperada mientras tanto: el Excel que se
    descarga ahora **no se puede volver a subir** con "Cargar / actualizar
    catálogo" (los encabezados ya no calzan con `PRODUCTOS_COLUMNAS`) — es
    normal, no es un error, hasta que se haga la Etapa 2.
  - Probado: exportación real contra el catálogo completo (3.962
    productos) vía `curl`, leyendo después el `.xlsx` resultante a mano
    (ZipArchive + SimpleXML) para confirmar encabezados, estilos, anchos de
    columna, un código de 13 dígitos íntegro, un producto con varios
    proveedores (separados por coma), un producto con categoría asignada y
    el único producto inactivo del catálogo mostrando "Inactivo". Suite
    completa (42 rutas) sigue en verde.
- **Importar catálogo con vista previa (2026-12-02, Etapa 2 de 3)**: subir un
  Excel **ya no aplica los cambios al toque** — arma una vista previa que el
  administrador revisa y confirma, igual patrón que "Unificar catálogos"
  (cabecera + items, `revisando|aplicada|descartada`), tablas nuevas
  `producto_importaciones`/`producto_importacion_items`.
  - **Reconoce los dos formatos a la vez, sin "detectar" cuál es**:
    `PRODUCTOS_COLUMNAS` (`lib/productos.php`) ahora tiene las DOS listas de
    encabezados juntas (Eleventa + el propio); cada fila solo llena los
    campos cuyo encabezado encontró, así un Excel viejo sigue leyéndose
    igual que siempre (sin categoría/proveedores/estado) y uno nuevo trae
    todo — no hizo falta ninguna lógica de "qué formato es este".
  - **Ojo encontrado al probar con un Excel de Eleventa real**: el
    encabezado viejo "Departamento" y el nuevo "Categoría" apuntaban al
    mismo campo interno. Si se dejaba así, subir un Excel VIEJO habría
    vuelto a leer su "Departamento" (que durante años guardó nombres de
    *proveedor*, no categorías — ver "Migración Departamento → Proveedores"
    más arriba) como si fuera una categoría real, recreando exactamente el
    problema que esa migración ya arregló. Se separaron en dos campos
    internos distintos: `departamento` (el de Eleventa, sigue sin usarse
    para asignar categoría — mismo criterio de siempre) y `categoria` (el
    nuevo, el único que participa en la vista previa/aplicación).
  - **Reglas de "celda vacía nunca borra"**: se aplican a **todo** lo que
    puede faltar en una fila — nombre/precio costo/precio venta/tipo de
    venta/precio mayoreo (con `COALESCE` al aplicar, y comparando contra el
    valor actual al armar la vista previa para que tampoco aparezca como
    "cambia" sin motivo), categoría, proveedores y estado. Encontrado
    probando: con el primer diseño, si el Excel no traía "Tipo de venta"
    para una fila, se habría borrado ese dato en cada producto existente —
    se corrigió antes de darlo por terminado.
  - **Identificador único**: el código de barras, igual que siempre
    (`UNIQUE KEY uq_producto_codigo`); `parsear_excel_productos()` sigue
    deduplicando por código dentro del mismo archivo (gana la última fila) y
    sigue omitiendo las filas sin código/nombre — ahora ese conteo de
    omitidas se muestra en la vista previa en vez de perderse en silencio.
  - **Categorías y proveedores nuevos se crean solos al confirmar**
    (decisión tomada con el dueño): `_prod_resolver_categoria()` reutiliza
    la colación de la BD para no crear casi-duplicados por mayúsculas/
    tildes; `_prod_resolver_proveedor()`/`_prod_buscar_proveedor()` repiten
    (a propósito — `lib/*.php` nunca llama a `App\Models\*`, es al revés)
    el mismo criterio de nombre normalizado que ya usa
    `Compra::crearProveedorSinDuplicar()`. La vista previa junta y muestra
    por separado qué categorías/proveedores son nuevos ANTES de confirmar.
  - **La celda "Proveedores" reemplaza la lista completa del producto**
    (decisión tomada con el dueño, no solo agrega): `_prod_reconciliar_proveedores()`
    agrega los que faltan y QUITA los que sobran — repite el criterio de
    `Compra::reconciliarProveedoresDeProducto()`. Si la celda viene vacía,
    no se toca ningún proveedor ya asignado.
  - **Vista previa, en `productos/importar_revision.php`**: tarjetas-resumen (`.ingresos-stats`,
    mismo estilo que "Unificar catálogos") que saltan a cada sección, todas
    en `<details class="panel acordeon">` (una por una, contraídas por
    defecto): Productos nuevos, Actualizados (con una columna "Qué cambia"
    en texto legible, reutilizando `cambios_json()`), Sin cambios,
    Categorías nuevas, Proveedores nuevos, Cambios de estado, Filas
    omitidas. Confirmar/Descartar son dos botones simples arriba — no hay
    nada que resolver fila por fila (a diferencia de Unificar), así que no
    hace falta la lógica de "pendientes".
  - **Auditoría**: una sola fila en `auditoria` por importación aplicada
    (`accion='importar_catalogo'`, con el resumen de nuevos/actualizados y
    qué categorías/proveedores se crearon) — igual criterio que
    `aplicar_unificacion()`, nunca una fila por producto (serían miles). El
    detalle producto por producto queda en `producto_importacion_items`
    mismo, que es su propio historial.
  - **Todo en una transacción** (`aplicar_importacion()`): si algo falla a
    mitad de camino, no queda ningún producto a medias — mismo patrón que
    `aplicar_unificacion()`/`reemplazar_catalogo()`.
  - **El "Historial de cargas" de antes pasó a ser "Historial de
    importaciones"**, ahora sobre `producto_importaciones` (con un link
    "Ver" a cada una). `reemplazar_catalogo()` (el flujo viejo, sin vista
    previa) se dejó tal cual en `lib/productos.php`, solo que el panel ya
    no la llama — por si alguna vez hiciera falta.
  - Probado de punta a punta, con limpieza después de cada prueba: (1) un
    Excel armado a mano con un producto nuevo (categoría y proveedor
    nuevos), un producto con solo el precio cambiado (categoría/proveedores/
    estado vacíos — confirmado que NINGUNO se tocó), un producto con
    categoría+proveedores+estado cambiados a la vez (confirmado que el
    proveedor viejo se quitó y solo quedó el nuevo), un producto idéntico
    (quedó "sin cambios") y una fila vacía (quedó "omitida"); (2) **la
    prueba de ida y vuelta que pidió el dueño**: exportar el catálogo
    REAL completo (3.962 productos) y reimportarlo tal cual → los 3.962
    quedaron "sin cambios", cero nuevos, cero categorías/proveedores
    nuevos — ninguna modificación innecesaria; (3) un Excel de Eleventa
    real (formato viejo) sigue funcionando, sin tocar categoría, con
    precio_mayoreo incluido; (4) descartar una importación no toca el
    catálogo; (5) intentar aplicar una importación ya descartada/aplicada
    se rechaza sin duplicar nada; (6) una vendedora no puede entrar a esta
    pantalla; (7) un archivo que no es `.xlsx` se rechaza con un mensaje
    claro, sin crear ninguna importación a medias. Suite completa (42
    rutas) sigue en verde.
- **Unificar catálogos — Etapa 3: compatible con el formato propio
  (2026-12-02)**: `comparar_catalogos()`/`parsear_excel_productos()` ya eran
  compatibles con los dos formatos desde la Etapa 2 (el mismo
  `PRODUCTOS_COLUMNAS` fusionado) — lo que faltaba era que Unificar
  **usara** `categoria`/`proveedores`/`activo`, que hasta ahora ignoraba por
  completo. La agrupación por nombre/precio (igual/conflicto_precio/
  conflicto_nombre/solo_a/solo_b/revisar) **no cambió**: categoría/
  proveedores/estado se resuelven en un eje aparte, nunca determinan a qué
  grupo cae un producto, y un ítem puede quedar con el precio ya resuelto y
  la categoría todavía pendiente (o viceversa).
  - **Categoría**: si el mismo código trae una categoría distinta y no vacía
    en los dos Excel, es un conflicto con su propia tarjeta de decisión
    ("Usar A"/"Usar B", sin "Personalizar" — no hace falta para un texto
    corto), en una sección aparte **"Conflicto de categoría"** después de
    precio/nombre, independiente de esas dos decisiones
    (`resolver_categoria_unificacion()`, columnas `categoria_conflicto`/
    `categoria_resuelta`/`categoria_decision` en `producto_unificacion_items`
    — `contar_pendientes_unificacion()` ahora también exige esto resuelto
    antes de aplicar). Si solo un lado trae categoría, se usa esa, sin
    preguntar; si ambos vienen vacíos, se conserva la categoría que el
    producto ya tenga en la BD (vía `COALESCE` al aplicar, igual criterio
    que la importación normal).
  - **Proveedores**: se unen automáticamente (A + B + los que el producto ya
    tenga en la BD), sin duplicar y **sin quitar nunca** una asociación
    existente — a propósito distinto de la importación normal (que sí
    reemplaza la lista completa): acá un mismo producto puede tener
    proveedores reales distintos en cada negocio, así que no hay "la lista
    correcta" que reemplace a la otra. Nueva función
    `_prod_agregar_proveedores()` (solo agrega, nunca el `DELETE` de
    `_prod_reconciliar_proveedores()`). La vista previa muestra la unión
    completa y marca cuáles son nuevos antes de confirmar.
  - **Estado activo/inactivo**: gana "Activo" — si cualquiera de los dos
    negocios todavía lo vende, el producto queda activo en el catálogo
    compartido (evita ocultar por error algo que un negocio sigue
    vendiendo). Si ambos vienen vacíos, se conserva el estado actual.
  - **`producto_mayoreo` deja de ser obligatorio**: nunca determinó la
    agrupación y ahora simplemente llega `NULL` de un lado cuando ese Excel
    es del formato propio (no tiene esa columna) — sin romper nada.
  - **Bug de integridad corregido de paso**: `aplicar_unificacion()` sobrescribía
    `precio_costo`/`precio_venta`/`precio_mayoreo`/`tipo_venta` sin
    `COALESCE` — invisible mientras solo se comparaban dos Excel de
    Eleventa (siempre traen esas columnas), pero un Excel del formato
    propio nunca trae `precio_mayoreo`, así que cada producto actualizado
    por Unificar iba a perder su precio de mayoreo. Ahora usa `COALESCE`
    igual que `aplicar_importacion()`.
  - **Esquema**: `producto_unificacion_items` suma `categoria_a/b/final`,
    `categoria_nueva/conflicto/resuelta/decision`, `proveedores_a/b/final`,
    `proveedores_nuevos`, `activo_a/b/final`; `producto_unificaciones` suma
    `total_conflicto_categoria`, `categorias_nuevas`/`proveedores_nuevos`
    (JSON, igual que `producto_importaciones` — se recalculan con el
    resultado real al aplicar, no con la estimación de la vista previa, para
    que el aviso final y la auditoría sean exactos aunque una categoría/
    proveedor haya nacido de resolver un conflicto).
  - **Grupo "revisar" (código distinto, mismo nombre)**: como el código
    definitivo depende de la decisión "Mismo, usar A/B" o "Son distintos",
    categoría/proveedores/estado de estos ítems se resuelven recién al
    aplicar (no hay conflicto de categoría posible ahí — se usa el dato del
    lado elegido tal cual); con "Son distintos" cada código entra con sus
    propios datos, sin mezclar proveedores entre los dos.
  - Bug menor corregido de paso: `herramienta_unificar_productos.php` (sin
    `?id`) mostraba vacía la columna "Conflictos" del historial
    (`$u['total_conflicto']`, una columna que ya no existe desde que precio y
    nombre se separaron en 2026-11-17) — ahora suma
    `total_conflicto_precio + total_conflicto_nombre + total_conflicto_categoria`.
  - Probado: (1) dos Excel de Eleventa (formato viejo); (2) dos del formato
    propio; (3) uno de cada uno, mezclados; (4) un producto con conflicto de
    precio + nombre + categoría a la vez, confirmando que las tres
    decisiones quedan independientes y ninguna pisa a la otra; (5) unión de
    proveedores conservando los que el producto ya tenía en la BD; (6)
    prioridad de "Activo"; (7) regresión de `precio_mayoreo` con un producto
    real existente (no se pierde al actualizar desde un Excel del formato
    propio); (8) `aplicar_unificacion()` sigue rechazando aplicar con algo
    pendiente (incluida la categoría); (9) recorrido completo por HTTP
    (subir → resolver precio → resolver categoría ×2 → aplicar) contra el
    controlador y las vistas reales, sin errores PHP en pantalla. Datos de
    prueba limpiados después; catálogo real (3.962 productos) sin cambios.

**Cabecera de Productos: botones agrupados en "Opciones" (2026-12-03)**: la
fila de `productos.php` tenía 5 botones sueltos (Historial, Categorías,
Unificar catálogos, Cargar Excel, Descargar Excel) compitiendo con "+ Nuevo
producto" por espacio. Se agruparon los primeros 4 en un menú desplegable
`<details class="menu-acciones">`/`.menu-pop` (se cierra solo al hacer clic
afuera, con un pequeño script — un `<details>` nativo no lo hace por su
cuenta), dejando "+ Nuevo producto" como la única pastilla visible de
siempre. **"Unificar catálogos" se sacó del menú visible, a pedido del
dueño, por no ser de uso habitual** — sigue activa, en la misma ruta
(`herramienta_unificar_productos.php`), con el mismo permiso de siempre
(solo admin): quien ya la usa puede seguir yendo directo por esa URL o
desde su propio enlace dentro de `herramienta_productos.php`. Puro cambio
visual — ningún permiso, ruta ni funcionalidad se tocó.

**Consultar Catálogo** (`herramienta_catalogo.php`, solo lectura): buscador
móvil-primero del catálogo. Búsqueda en vivo (debounce) contra `catalogo_buscar.php`
(`consultar_catalogo()` devuelve **todos** los campos; `departamentos_de_negocio()`
puebla el filtro de departamento), resultados como tarjetas. **Escáner de código
de barras híbrido**: usa el `BarcodeDetector` nativo del navegador cuando existe
(Android/Chrome) y **carga `assets/zxing.min.js` de forma diferida** como respaldo
(iPhone/Safari) — un único camino de cámara (`getUserMedia` con cámara trasera)
con dos decodificadores. Requiere **HTTPS** para la cámara (ya lo es en producción;
para probar en celular hay que abrir el dominio, no una IP local). `zxing.min.js`
es la librería `@zxing/library` vendorizada (un asset estático, sin Composer/npm).
El botón "Crear etiqueta" de cada resultado abre `herramienta_etiquetas.php?nombre=&precio=`
con la primera fila precargada.

**Módulo Ventas / POS** (web-nativo; reemplaza a Eleventa). **El diseño completo,
las decisiones y el plan por etapas están en `web/docs/POS_DISENO.md`: leerlo antes de
tocar nada del POS.** Guías operativas: `docs/INSTALAR_POS.md` (instalación en un PC,
incluido el modo kiosco) y `docs/MIGRACION_POS.md` (el cambio desde Eleventa).

- **`pos.php`** es una pantalla "de trabajo": documento propio, sin el layout del
  dashboard, pensada para operarse **solo con el teclado** (el flujo real del
  usuario en Eleventa era `escanear → F12 → F2`). Atajos: `Ctrl+P` producto común,
  `F10` buscar, `F7`/`F8` efectivo, `F9` pago de cuenta, `Supr` borrar línea,
  `F6` pendiente, `F12` cobrar, `↑`/`↓` mueven la selección (la tabla se
  desplaza sola, `mostrarFilaSel()`), `+`/`-` (principal y numérico) suman/restan
  1 a la cantidad de la línea seleccionada (`cambiarCantidad()`, mínimo 1, solo
  si no hay modal/PIN/campo con foco; el campo de código cuenta solo si está
  vacío; el `+` del numérico YA NO cobra). `F12` y `F1` los reserva el
  navegador: por eso la caja se abre en **modo kiosco**.
- **Producto común** (`abrirComun()`/`agregarComun()`, 2026-12-29): flujo
  `Ctrl+P → (descripción) Enter → precio Enter`. El foco parte en Descripción y
  Enter ahí solo pasa a Precio (obligatorio, en negrita), donde Enter agrega. La
  descripción es opcional y, vacía o con solo espacios, la línea se llama
  **"Producto común"**, nombre que queda en `venta_items` y el historial. Se
  asigna en el navegador porque `registrar_venta()` rechaza nombres vacíos. Sin
  `producto_id`, cada uno es siempre una línea aparte (`agregarLinea()` solo
  agrupa productos de catálogo).
- **`ventas` / `venta_items` / `venta_pagos`** — una venta con sus líneas y sus
  pagos. Varias filas en `venta_pagos` = **pago mixto**. `uuid` es la clave de
  idempotencia (mismo patrón que `facturas.uuid_local`) y el `folio` correlativo
  **lo asigna el servidor**, no la caja.
- **`ventas_espera`** — tickets aparcados (F6). No son ventas: no tienen folio ni
  aparecen en reportes. Bloquean el cierre de caja.
- **`caja_sesiones` / `caja_movimientos`** — el turno y el efectivo que entra o
  sale. **Un turno abierto por usuario**: dos cajas simultáneas son dos personas.
  `caja_sesiones.tipo` (`fisica` | `express`) distingue una caja con cajón de
  efectivo de la **Caja Express** (pensada para vender desde un celular/tablet en
  horas punta): al abrirla no se pide fondo inicial, y tanto `PosApiController`
  (acciones `cobrar`/`movimiento`) como `registrar_venta()` en
  `lib/pos.php` rechazan cualquier intento de pago en efectivo o movimiento de
  caja en una sesión `express` — la vista (`pos/index.php`,
  `caja/index.php`) solo oculta esas opciones para no ofrecer algo que el
  servidor igual va a rechazar. El arqueo de una Express siempre da $0 (nunca
  tocó efectivo), así que su cierre no pide contar nada.
- **Al cerrar caja se genera un `corte`** con `registrar_corte()`, hoy en
  `lib/pos.php` (hasta 2026-11-14 vivía en `lib/eleventa.php`, retirado — ver
  módulo Ingresos), así el módulo Ingresos y los reportes siguen igual pero
  con datos propios. `cortes` ganó `recaudado_efectivo` y `diferencia` (los
  cortes históricos que llegaron por correo de Eleventa los dejan NULL).
- **`promociones`** — ofertas que el POS aplica **solo** al vender: `pack`
  ("4 x $1.000"), `nxm`, `precio` y `porcentaje`, a un producto o a un
  departamento. El navegador las calcula para mostrarlas al instante, pero **el
  servidor las recalcula al cobrar** e ignora lo que mande la caja.
- **Anular** solo se puede en una caja **todavía abierta**: cerrada, su corte ya
  está en Ingresos y anular reescribiría historia (además de ser la vía clásica de
  robo hormiga). Anular revierte el fiado y devuelve el stock.
- **"Ventas del día"** (botón del pie de `pos.php`) muestra **todo el negocio**:
  cualquier caja, cualquier vendedora, un día a la vez (selector de fecha, hoy por
  defecto) — a diferencia del resto de la pantalla, siempre acotada al turno
  actual. Panel izquierdo: folio/vendedor/artículos/total (`ventas_del_dia()` en
  `lib/pos.php`). Panel derecho, al elegir una fila: folio/vendedor/forma de
  pago, el detalle de artículos y, abajo, **Devolver artículo seleccionado** y
  **Cancelar venta** (este último reutiliza el `anular_venta()` de siempre, sin
  cambios). Ambos botones respetan la misma regla que anular: si la caja de esa
  venta ya está cerrada (o la venta está anulada), **no se muestran** (antes
  quedaban deshabilitados — cambio solo de presentación, 2026-12-05; la regla
  real sigue en el servidor) y en su lugar aparece un aviso "Caja cerrada" con
  la explicación. El panel derecho tiene cabecera/total/acciones fijos y solo
  la tabla de artículos scrollea (`.vd-items`); el modal mide `min(1130px, 96vw)`
  y el selector de día vive en su cabecera. La forma de pago lleva color por
  medio (`.vd-chip-medio.medio-*`): tarjeta amarillo tipo Mercado Pago, fiado
  morado `#8e44ad` (el de Fiados) y mixto gris pizarra; en fiado el chip dice
  "Fiado (Nombre)" con el cliente de `ventas.cliente_id`, que `Venta::detalle()`
  consulta aparte (solo lectura) y `venta_detalle` entrega como `cliente`. **Devolver
  artículo** (`devolver_articulo_venta()`) es nuevo: resta ese producto del
  total/stock y deja la venta parcial, pero **solo si la venta tuvo un único
  medio de pago** (si fue mixta o repartida, no hay forma no ambigua de decidir
  de cuál se descuenta — para esos casos se usa Cancelar venta completa) ni es
  el último artículo que le queda (eso ya es anular la venta completa). Marca el
  artículo con `venta_items.devuelto_en`/`devuelto_por` — `anular_venta()` ya
  sabe saltar los artículos que llegaran marcados así, para no devolver el mismo
  stock dos veces si a una venta ya devuelta parcialmente se la termina
  cancelando entera.

**Recaudación de convenios (retirada, 2026-11-14)** — el POS tenía un módulo
completo para cobrar cuentas de terceros (Klap y similares) desde la caja: una
pantalla "Servicios" para administrar convenios y ver el saldo, un botón "Pago
de cuenta" (F9) en `pos.php`, y el aporte de ese efectivo a `efectivo_esperado`
en el arqueo. Se eliminó por completo a pedido del dueño (no se usaba) —
`ServiciosController`, `App\Models\Convenio`, `app/views/servicios/`, la
sección "Recaudación de servicios" de `lib/pos.php`, la acción `recaudacion`
de `PosApiController`, el botón/modal de `pos.php`, el ítem de menú y las
tablas `convenios`/`servicio_operaciones` (borradas, con los datos que tenían).
**Lo único que se conservó**: la columna `cortes.recaudado_efectivo` (para no
perder el valor de los cortes viejos que sí recaudaron) y el término
correspondiente en la fórmula de `resumen_caja()` de `lib/pos.php` — ahora
siempre calcula 0, sin tocar el cálculo del arqueo que ya estaba probado.
`ingresos/detalle.php` solo muestra la fila "Pagos de cuentas" cuando ese
valor es mayor que 0 (los cortes históricos reales lo siguen mostrando; los
nuevos, no). Si el negocio vuelve a necesitar esto, hay que reconstruirlo
desde cero — no quedó ningún atajo ni bandera para reactivarlo.

**Catálogo compartido** — `productos` **no tiene `negocio_id`**: es un solo catálogo
para los dos negocios (igual que `precios_fv`). Agregar un producto o cambiar un
precio se refleja en ambos. **El stock NO se comparte**: vive en `producto_stock`,
una fila por producto y negocio. La carga de Excel hace **upsert** (jamás borra) y
basta subirla una vez.

- **Bug encontrado y corregido el 2026-12-22**: `productos.stock`/
  `stock_minimo` (de cuando el catálogo todavía era por-negocio, antes de
  esta unificación) se seguían recreando **en cualquier instalación
  nueva**, sin que nada las usara ni las volviera a borrar después. El
  bloque de `migrar.php` que las elimina (al migrar el stock a
  `producto_stock`) solo corre si el catálogo todavía tiene `negocio_id` —
  una instalación hecha con `lib/esquema.sql` ya nace unificada, sin
  `negocio_id`, así que ese bloque nunca se ejecutaba, pero el `agregar_columna`
  de más arriba en el mismo archivo las volvía a crear igual, sin
  condición. `migrar.php` ahora solo las agrega cuando la instalación
  todavía está en el esquema viejo (con `negocio_id`) — una instalación
  limpia ya no termina con estas dos columnas obsoletas. Ver
  `docs/CAMBIOS.md` (2026-12-22).

**Módulo Compras** (`compras.php`, registrar mercadería recibida + su historial;
el directorio de Proveedores vive aparte, ver «Separar Proveedores de Compras»
más arriba). **Rediseño visual + filtros del historial (2026-12-03)**, a pedido
del dueño, mismo estándar que el resto del sitio — ninguna regla de negocio,
permiso ni columna de base de datos se tocó:
- **Cabecera**: pasó de `.cab-botones` (un `<select>` sin estilo) a
  `.cab-modulo`/`.cab-modulo-der`, con ícono propio (`icono('compras')` —
  antes reusaba el de Inventario, un ícono duplicado real) y el badge
  "Viendo: {negocio}" cuando solo hay uno visible (mismo patrón que
  Fiados/Gastos/Ingresos).
- **"Registrar mercadería recibida" queda plegado por defecto** (mismo
  componente `.panel-filtros`/`.panel-colapsable-cuerpo` que "Filtros" en
  Facturas/Gastos), y se abre solo si la última compra falló
  (`$registrarAbierto = $error !== ''`) para no perder lo que el usuario ya
  había escrito. El combo `<select>` de Proveedor se reemplazó por un
  buscador con autocompletar (`.combo-proveedor`, mismo patrón visual que
  el selector de proveedores de Nuevo/Editar producto, pero de una sola
  selección en vez de chips) — **filtra en el navegador** sobre la misma
  lista que ya traía la página (`Compra::proveedoresDe($negocioId)`, sin
  endpoint nuevo ni cambio en qué proveedores se puede elegir).
- **Historial de compras gana filtros plegables + paginación**, el mismo
  patrón ya usado en Facturas/Gastos/Ingresos: `ComprasController::index()`
  ahora lee `desde`/`hasta`/`proveedor` de la URL y pagina de 20 en 20
  (`Compra::listadas()`/`Compra::contarListadas()` →
  `compras_de()`/`contar_compras_de()` en `lib/pos.php`, con
  `condicion_compras_de()` armando el `WHERE` una sola vez para las dos
  consultas). Antes traía las últimas 30 sin filtro ni forma de ver más
  atrás. La tabla agrega la línea de recuento "N compra(s) · página X de Y"
  y oculta Nota/Quién en celular (`col-ocultar-movil`).
- **Nada de esto cambia cómo se registra o calcula una compra**: el
  `<textarea>` de "código cantidad costo", la validación del backend y
  `Compra::registrar()` siguen exactamente igual.

**Módulo Reposición de productos entre sucursales** (`reposicion.php`/
`reposicion_solicitud.php`/`reposicion_api.php` → `ReposicionController`/
`ReposicionApiController`, `App\Models\Reposicion`, SQL propio — sin
equivalente en `lib/*.php`). Permiso `reposicion`, compartido admin+vendedor
(QUÉ negocio se puede operar sigue acotado por `negocios_visibles()`, igual
que Inventario/Compras; consultar el historial entre ambos negocios —
pestaña "Todas las solicitudes" — es universal y no depende de esa lista).
- **Tablas** (`reposicion_solicitudes`/`reposicion_items`/`reposicion_eventos`):
  una solicitud por par de negocios en estado `borrador`
  (`UNIQUE uq_reposicion_borrador` sobre negocio_solicitante+negocio_entrega+
  estado='borrador') es el "pedido actual" compartido — cualquier usuario del
  negocio solicitante puede seguir completándolo durante el día sin que el
  negocio de entrega lo vea todavía. El resto de los estados
  (`pendiente`/`en_preparacion`/`enviado`/`recibido`/`cancelada`) ya quedan
  cerrados para editar productos.
- **Fases 1-2** (completas): estructura de BD + pantallas de solo consulta (4
  pestañas, contadores, buscador/filtros, detalle de solo lectura).
- **Fase 3** (completa): creación del pedido con guardado automático
  (`ReposicionApiController`, acciones `agregar`/`agregar_sin_codigo`/
  `cantidad`/`eliminar`/`observacion`/`enviar`, todas validan
  `negocios_visibles()` y exigen `estado='borrador'` antes de escribir). El
  envío (`Reposicion::enviar()`) usa `SELECT ... FOR UPDATE` sobre la fila de
  la solicitud como traba real contra doble envío/edición simultánea: quien
  pierde la carrera recibe un error claro sin corromper nada, y si sigue
  agregando productos después el sistema le abre un borrador nuevo (nunca los
  mezcla con uno ya enviado) — probado con peticiones concurrentes reales. La
  observación general se guarda sola 0,6s después de dejar de escribir, se
  fuerza a guardar antes de confirmar el envío, y se intenta un último
  guardado con `sendBeacon` si se cierra la pestaña con algo pendiente.
- **Fase 3b** (completa): productos sin código de barras. El buscador junta en
  una sola lista el catálogo general y "Consultar precios"
  (`App\Models\PrecioFV`: frutas/verduras, cecinas/quesos, sin código),
  distinguidos por `tipo` en la respuesta de `accion=buscar`; más un botón
  "Agregar sin código" para lo que ni siquiera está en "Consultar precios".
  Ninguno de los dos caminos crea ni modifica el catálogo general ni
  "Consultar precios". `reposicion_items.unidad_medida`
  (`unidad`/`kilo`/`caja`/`paquete`, `Reposicion::UNIDADES`/`ETIQUETAS_UNIDAD`)
  es una columna real (no derivada), pensada para reutilizarse en
  preparación/envío/recepción. De-duplicado **a nivel de base de datos**:
  `uq_reposicion_item_manual (solicitud_id, nombre_normalizado, unidad_medida)`,
  con `nombre_normalizado` NULL en toda fila de catálogo (MySQL permite NULLs
  ilimitados en un índice único, así nunca choca con
  `uq_reposicion_item_producto`) + `INSERT ... ON DUPLICATE KEY UPDATE
  cantidad_solicitada = cantidad_solicitada + VALUES(...)` para que dos altas
  simultáneas del mismo producto se sumen en vez de duplicarse (probado con
  10 peticiones concurrentes reales). Cantidad decimal solo para `kilo`;
  entera para el resto, validado en servidor y en el navegador.
- **Fase 4** (completa): preparación, envío y recepción. Estados
  `pendiente → en_preparacion → enviado → recibido`, más `cancelada` (ver
  abajo). Las columnas `cantidad_enviada`/`cantidad_recibida`/`preparado` de
  `reposicion_items` ya existían desde la Fase 1 (pensadas para este
  momento); solo se agregó `reposicion_solicitudes.observacion_recepcion`
  (nota del negocio que recibe, nunca pisa `observacion_general`, que es del
  solicitante). Acciones nuevas en `ReposicionApiController`:
  `iniciar_preparacion`/`cantidad_enviada`/`revisado`/`confirmar_envio`/
  `cantidad_recibida`/`observacion_recepcion`/`confirmar_recepcion`/
  `cancelar`/`corregir` — mismo criterio de siempre (validan
  `negocios_visibles()` + el estado exacto antes de escribir, CSRF, todo en
  `reposicion_api.php`).
  - **Quién hace qué**: el negocio que **entrega** inicia la preparación,
    edita cuánto va a enviar de cada línea y confirma el envío; el negocio
    que **solicita** confirma la recepción (y puede cancelar mientras está
    `pendiente`). `ReposicionController::detalle()` calcula `$puedeEntrega`/
    `$puedeSolicitante` una sola vez y la vista (`reposicion/detalle.php`)
    decide con eso si muestra la tabla editable o la de solo lectura — nunca
    los dos al mismo tiempo para el mismo usuario.
  - **Checklist de preparación**: la cantidad a enviar nace igual a la
    solicitada (precargada por `iniciarPreparacion()` en el mismo UPDATE que
    cambia el estado); el casillero ✓ ("revisado") es independiente de la
    cantidad. Si se edita la cantidad de una línea ya marcada, el propio
    `UPDATE` de `actualizarCantidadEnviada()` la desmarca en la misma
    sentencia SQL (`preparado = IF(nueva <> cantidad_enviada, 0, preparado)`)
    — una garantía de servidor, no solo de la UI. `Reposicion::confirmarEnvio()`
    bloquea si queda algún producto sin revisar
    (`n_revisados < n_total`), tanto en el botón (deshabilitado) como en el
    servidor (probado llamando la acción directo, sin pasar por el botón).
    Cantidades parciales o en cero ("sin disponibilidad") son un resultado
    válido, nunca un error.
  - **Cancelación**: permitida mientras `pendiente` (el solicitante se
    arrepiente) o mientras `en_preparacion` (quien prepara no tiene nada
    disponible — el botón "Cancelar (sin disponibilidad)" se muestra solo
    cuando el 100% de las líneas revisadas quedó en cero, y prellena el
    motivo "Sin disponibilidad de productos", pero siempre editable). Exige
    motivo, nunca borra la solicitud — queda en el historial con
    `estado='cancelada'`.
  - **Recepción**: la cantidad recibida nace igual a la enviada; se resalta
    la fila si hay diferencia. `confirmarRecepcion()` rellena con la
    cantidad enviada cualquier línea que nadie llegó a tocar (porque no
    tenía diferencia) antes de cerrar la solicitud como `recibido` (estado
    final). La observación de recepción tiene el mismo guardado
    automático + flush-antes-de-cerrar/confirmar que ya se probó (y se
    corrigió) en la observación general de la Fase 3 — mismo patrón,
    archivo nuevo (`reposicion_detalle.js`) porque `reposicion.js` está
    acotado a propósito al "Pedido actual" (ver su propio comentario).
  - **Corrección excepcional** (solo admin): un lápiz junto a la cantidad
    enviada/recibida ya fuera de su ventana normal de edición (ej.: corregir
    la cantidad recibida después de confirmar la recepción). Nunca cambia el
    estado de la solicitud — solo el valor de esa columna — así que no puede
    dejarla inconsistente; exige motivo y dejó tanto el valor anterior como
    el nuevo en el evento (`es_correccion=1`, badge "Corrección" en el
    Historial) y en el detalle de auditoría (`cambios_json`).
  - **Consistencia cruzada solicitada/enviada/recibida**: tanto la edición
    normal de `cantidad_recibida` (API, tope contra `cantidad_enviada`) como
    la corrección excepcional de admin (`corregirCantidad()`, modelo) nunca
    pueden dejar el trío en un estado imposible — enviado nunca puede
    quedar por encima de lo solicitado, recibido nunca por encima de lo
    enviado, y una corrección de "enviada" hacia abajo nunca puede caer por
    debajo de una "recibida" ya registrada (hay que corregir esa primero).
    Probado en vivo contra la API real: los tres casos rechazan con 409 y
    el mensaje correcto, una corrección válida dentro de rango se aplica
    sin problema.
  - **Concurrencia probada con peticiones reales simultáneas** (no solo
    revisión de código): dos ediciones de la misma cantidad a la vez (una
    gana, la otra recibe un conflicto claro con el valor fresco, sin
    perder el incremento de la que ganó); doble `confirmar_envio` simultáneo
    (mismo criterio `FOR UPDATE` que `enviar()` de la Fase 3: una gana, la
    otra un 409 limpio, un solo evento en el historial); una edición de
    cantidad recibida corriendo a la vez que `confirmar_recepcion` (ambas
    terminan bien, el valor editado sobrevive, nada se corrompe).
- **Pendiente para la Fase 6** (pospuesto a propósito — no construir antes de
  esa fase):
  - **Sincronización automática del borrador entre computadores**: hoy, si un
    usuario agrega o modifica algo desde otro equipo, el resto no lo ve hasta
    recargar la página a mano (no hay polling ni WebSocket/SSE todavía).
  - **Actualización visual ante conflictos de edición**: si alguien intenta
    modificar o eliminar una línea justo cuando la solicitud ya cambió de
    estado (ej. otro usuario la acaba de enviar), el servidor ya responde con
    un error claro — los datos nunca se corrompen — pero la fila en pantalla
    de quien perdió la carrera no se revierte ni se refresca sola hasta que
    esa persona recarga.
  - **Notificaciones** (solicitud recibida/enviada/etc.): no existe ningún
    mecanismo de aviso todavía.
- **Fase 5** (completa, 2026-12-08): la pantalla de Reposición se puede usar
  **sin salir del POS** — un botón "Reposición" nuevo en el menú Opciones de
  `pos.php` (junto a Bloquear/Temas/Caja/Salir, sin condicionar a
  `$esExpress`: funciona igual en Caja Principal, Secundaria y Express) abre
  un modal (`#modalReposicion`) con un `<iframe>` que carga
  `reposicion.php?embebido=1`/`reposicion_solicitud.php?...&embebido=1`. **No
  es una reescritura**: el iframe reutiliza el 100% del modelo, la API y las
  validaciones del módulo independiente (Fases 1-4) — lo único nuevo es la
  capa de integración.
  - **El negocio activo nunca se pide ni se confía en el cliente**:
    `ReposicionController::index()`/`detalle()` derivan el negocio del modo
    embebido **siempre** de `CajaSesion::abiertaDe($usuario)` (el turno de
    caja realmente abierto), ignorando cualquier `negocio_id` que llegue en
    la URL o el POST — mismo criterio que ya usaba `PosController`. Probado
    explícitamente intentando forzar `&negocio_id=` de otro negocio en la
    URL embebida: el servidor sigue usando el negocio de la caja abierta.
    Si no hay ninguna caja abierta para ese usuario, responde 409 con un
    aviso explicando que hay que volver a abrir el POS.
  - **Puente `assets/reposicion_embebido.js`** (nuevo, cargado en las 3
    pantallas embebidas): protocolo `postMessage` de mismo origen, validado
    en ambos sentidos. Padre → iframe: `{tipo:'reposicion-flush'}` antes de
    cambiar de pestaña/cerrar el modal/salir, para que cualquier guardado
    automático pendiente (observación, cantidad recién tipeada) se mande
    antes de destruir el iframe; la página responde
    `{tipo:'reposicion-flush-resultado', ok, error?}`. Iframe → padre:
    `{tipo:'reposicion-cerrar'}` al presionar Escape, **solo si ningún modal
    secundario propio de esa pantalla lo consumió primero**
    (`reposicion.js`/`reposicion_detalle.js` registran su propio manejador
    de Escape, cargado ANTES que el puente, con `stopImmediatePropagation()`
    cuando cierran algo ellos mismos — así un mismo Escape nunca cierra dos
    cosas a la vez).
  - **Bug real encontrado y corregido durante la verificación de cierre de
    esta fase**: dos de los modales secundarios de
    `reposicion_detalle.js` ("Confirmar envío" y "Corrección excepcional")
    declaraban su función de cierre con `function nombre() {...}` **dentro**
    de un bloque `if`; en modo estricto esa declaración no es visible fuera
    de ese bloque, así que el manejador de Escape del puente (que vive más
    abajo, fuera del bloque) tiraba `ReferenceError` al intentar llamarla y
    el modal no se cerraba. Corregido declarando esas dos funciones con
    `var` al nivel superior del archivo y asignándolas donde ya estaban
    definidas (mismo patrón que ya funcionaba para "Cancelar solicitud",
    que nunca tuvo este problema porque su función ya estaba a nivel
    superior). Reproducido y verificado en vivo antes y después del fix,
    para las tres ventanas secundarias de este archivo.
  - **Aislamiento del lector de código de barras**: `abrirReposicion()`
    hace `$('codigo').blur()` explícito al abrir el modal — sin esto, el
    campo de código de la venta (que tiene su propio `keydown`→Enter sin
    condicionar a `modalActivo`) seguía recibiendo lo que tipeara el
    lector mientras Reposición estaba abierta. El resto de los atajos de
    teclado del POS ya quedaban bloqueados gratis por `modalActivo`
    (gate existente, no tocado).
  - **Decisiones de diseño aprobadas por el dueño**: (a) si cambia el
    negocio activo (otra caja) entre una apertura y otra del modal, la
    siguiente apertura simplemente refleja el negocio nuevo (no hay
    "negocio recordado" que pueda quedar desalineado); (b) el tema visual
    del iframe se lee fresco (`usuarios.tema_pos`) cada vez que se abre,
    así que cambiar de tema y volver a abrir Reposición ya se ve con el
    tema nuevo sin recargar el POS entero.
  - **Temas visuales**: el modal (`.pos-modal-reposicion` en `estilo.css`,
    overrides de tamaño en `alta_visibilidad` en `pos-temas.css`) se apoya
    en las mismas variables `--pos-*`/`--borde`/`--texto-sec` ya definidas
    por tema — no hizo falta CSS nuevo por tema para la cáscara del modal.
    Verificado visualmente en los tres temas (Clásico/Oscuro/Alta
    visibilidad), sin textos cortados ni desbordes.
  - **Verificación final antes del cierre de esta fase** (todo contra el
    POS real, no solo revisión de código): ciclo completo
    pendiente→en preparación→enviado probado en vivo entre dos cajas de
    prueba (Caja Secundaria de un negocio, Caja Express del otro),
    incluida la ventana "Confirmar envío" con Escape ya corregida;
    peticiones directas autenticadas contra `reposicion_api.php` como un
    rol `vendedor` sin acceso al otro negocio (`agregar` con un
    `negocio_id` ajeno → 403), con la solicitud ya en un estado que no
    admite esa acción (`cantidad_enviada` sobre una ya `enviada` → 409), y
    confirmando recepción de un pedido donde ese negocio no es el
    solicitante (→ 403); cero errores nuevos en consola o en
    `logs/app.log` durante toda la prueba. Las cuentas y turnos de caja
    usados solo para esta verificación se crearon y se borraron en el
    ambiente local; no se tocó ninguna caja, venta ni solicitud real.

- **Fase 6A** (completa): notificaciones/contadores de la Reposición
  (tabla `reposicion_eventos` + `reposicion_evento_visto`, acciones
  `marcar_visto`/`sonido` en `ReposicionApiController`). "Visto" es por
  usuario (no por sesión) y no influye en los contadores de tareas
  pendientes (`contadorAccion`), que se calculan solo del estado de la
  solicitud — son dos mecanismos independientes a propósito.
- **Fase 6B** (completa, 2026-12-08): sincronización automática del
  borrador compartido, de las cantidades/checklist/observaciones durante
  preparación-recepción, y de las pestañas Recibidas/Realizadas/Todas —
  todo sobre el mismo sondeo de 5s de la Fase 6A (`novedades`), sin
  sondeos nuevos. Columna `reposicion_solicitudes.version` (contador
  entero, no timestamp, para distinguir cambios dentro del mismo
  segundo) bumpeada atómicamente por `Reposicion::tocarVersion()` en cada
  método que escribe; el cliente solo pide una foto fresca
  (`snapshotDetalle()`) cuando la versión que conoce quedó vieja. Un
  campo con foco o un guardado en curso (`dataset.guardando`) nunca se
  pisa por una actualización automática; si otro usuario ya envió/cambió
  el estado, aparece un aviso con botón "Actualizar" (nunca fusiona
  cambios locales pendientes). Dentro del POS, el iframe nunca sondea
  por su cuenta: anuncia qué mira (`reposicion-vigilar`) y el sondeo ya
  existente de la ventana del POS le retransmite la novedad
  (`reposicion-novedades`) — una sola consulta. Archivos nuevos:
  `assets/reposicion_lista.js`, `assets/reposicion_notificaciones.js`.
  **Limitación conocida**: si una pestaña de listado arranca con 0
  resultados, el primer ítem que la haga calificar no aparece solo —
  hace falta recargar (no tiene `<tbody id="repoListaBody">` para
  reemplazar).
- **Fase 6C** (cierre, 2026-12-08): verificación consolidada de 6A+6B con
  scripts contra la API real (concurrencia con peticiones simultáneas de
  verdad, los 5 tipos de notificación, aislamiento por negocio/usuario,
  persistencia tras reingresar) — 10/10 OK, sin tocar código. **Pendiente
  de prueba manual por el dueño** (no cubierto por script): que un campo
  en edición nunca se pise visualmente en un navegador real; sincronización
  real entre dos equipos o dentro del POS; que varias pestañas del mismo
  usuario no dupliquen un aviso.
- **Ajustes de interfaz** (2026-12-09): el módulo se renombró a **"Solicitar
  productos"** en todo el sistema (botón del POS, menú del panel admin,
  títulos de pantalla) — el nombre "Reposición" confundía con reponer
  stock/inventario. El botón se movió del menú Opciones del POS a la barra
  inferior, junto a "Consultar precios". Se eliminó por completo la opción
  de sonido de avisos (no funcionaba y el dueño no la quería): botón,
  acción de API y columna `usuarios.reposicion_sonido` (quitada con
  `quitar_columna()`, nuevo helper simétrico a `agregar_columna()` en
  `migrar.php`). **Bug encontrado y corregido el 2026-12-22**: el
  `agregar_columna()` original de la Fase 6A (más arriba en este mismo
  documento) había quedado en `migrar.php` sin tocar — cualquier
  instalación, vieja o nueva, la agregaba y la volvía a quitar en la misma
  corrida, sin que nada la usara nunca entremedio. Se eliminó ese
  `agregar_columna()`; el `quitar_columna()` queda igual, como red de
  seguridad idempotente para una base que la tenga de antes.
  Además, se corrigió el scroll de la ventana embebida en el POS:
  `body.repo-embebido` heredaba el `overflow: hidden` pensado para el
  layout de administración (que normalmente scrollea por `.main-scroll`,
  inexistente en modo embebido) y dejaba inalcanzables los botones de más
  abajo.

**Tema Alta Visibilidad — ajuste visual (2026-12-09)**: en los modales
"Entrada de efectivo"/"Salida de efectivo" del POS, el chip del símbolo `$`
se superponía a los primeros dígitos del monto. Causa: una regla con mayor
especificidad del tema (`body[data-tema="alta_visibilidad"] .pos-modal
input[type=text]`) pisaba el `padding-left` reservado para el chip. Se
corrigió con un override más específico, scoped a `.campo-peso input[type=text]`,
solo bajo ese tema — Clásico y Oscuro no se tocaron.

**Gestor de Etiquetas y Cargar/actualizar catálogo — limpieza y rediseño
(2026-12-09)**: el Gestor de Etiquetas (`herramienta_etiquetas.php`)
arrastraba de la época de Eleventa una advertencia de "catálogo
desactualizado", un enlace para "actualizar productos" y un selector de
negocio — los tres sin efecto real, porque el catálogo (`productos`) es
único y compartido entre negocios desde que se unificó, y `buscar_productos()`
nunca filtró por negocio. Se eliminaron los tres y el buscador pasó a ocupar
todo el ancho. De paso se le dio identidad visual propia (turquesa, el
mismo tono que ya usa la familia de Productos): numeración de cada etiqueta
en círculos de color, foco de campos y buscador teñidos, botón principal
"Generar etiquetas" en turquesa, botones centrados, más un botón
"Mayúsculas" (convierte de un clic todos los nombres cargados) y separador
de miles en vivo en los campos de precio (`$1.234`, mismo patrón que ya
usa el POS). — En **Cargar / actualizar catálogo** (`herramienta_productos.php`,
la pantalla real de importación de Excel, que sigue siendo por negocio) se
quitó el mismo concepto de "desactualizado" pero con colores de advertencia
(`Producto::estadoActualizacion()`, ya sin otros usos, se eliminó junto con
su wrapper en el modelo): ahora solo muestra cantidad de productos y fecha
de la última importación, en texto neutral. No se tocó la estructura de la
base de datos ni la lógica de importación/vaciado de catálogo.

**Inventario opcional** (`negocios.control_stock`, `inventario_movimientos`) — nace
**apagado** en los dos negocios y el POS entonces ni menciona el stock. Encendido,
las ventas descuentan y las compras suman, con el kardex explicando cada cambio.
**Nunca se bloquea una venta por falta de stock**: si el producto está en la mano se
vende, y el saldo negativo se marca para revisar.
- **Menú y rediseño visual (2026-12-03)**: `inventario.php` ya existía y
  funcionaba, pero no tenía entrada en el menú lateral (solo se llegaba
  escribiendo la URL a mano) y al entrar marcaba "Herramientas" como
  sección activa en vez de ninguna — dos bugs reales, no decisiones de
  diseño. Se agregó como ítem del grupo "Productos" (`lib/ui.php`),
  después de "Compras", con su propio ícono (antes compartía el mismo SVG
  que "Catálogo de productos" — otro icono duplicado real). Puro cambio de
  navegación y visual (mismo criterio ya aplicado a Compras: cabecera
  `.cab-modulo`, panel de filtros plegable por defecto, separación
  filtros/resultados, Kardex con columnas secundarias ocultas en celular)
  — ninguna lógica de negocio, permiso ni columna de base de datos se
  tocó. Mismo permiso de siempre (`productos`, compartido admin+vendedor).

**Sin internet** (Etapa 3) — la caja guarda el catálogo en el PC (IndexedDB), así
que escanear es instantáneo y funciona sin conexión. Al cobrar sin internet la venta
va a una **cola local** y sube sola al reconectar; el `uuid` impide duplicados. El
carrito se guarda en cada cambio, así que sobrevive a un corte de luz. El **PIN**
(`usuarios.pin_hash`) desbloquea la caja localmente: es un cerrojo de terminal, **no
seguridad fuerte** — está anotado así en `huella_pin()`.

**Módulo Asistencia** (control de jornadas/turnos/reemplazos, 2026-12-13,
Fases 1-8 — **módulo completo. Diseño y decisiones completas en
`web/docs/ASISTENCIA_DISENO.md`, leer ese documento antes de tocar nada de
este módulo**, para no perder el contexto en futuras compactaciones).
Resumen mínimo: `trabajadores` es siempre 1 a 1 con un `usuario`;
`jornadas_contractuales`/`turnos_programados`/`jornadas_trabajador` son tres
tablas separadas (contrato, plan, marcación real) que nunca se fusionan;
`App\Models\AsistenciaCalculo::calcularRango()` es el único motor de cálculo
de horas (sin colación — se eliminó a pedido del dueño) y lo reutilizan la
planilla (`asistencia_planilla.php`, solo admin), "Mi asistencia"
(`mi_asistencia.php`, cualquier rol, siempre la propia ficha), los
Reportes/Cierre (Fase 7: informes PDF/Excel por trabajador o por negocio
en `asistencia_reportes.php`, y cierre mensual por negocio o general en
`asistencia_cierre.php` solo admin, que congela un snapshot reproducible y
bloquea el período) y las **Correcciones de asistencia** (Fase 8,
2026-12-13): desde "Mi asistencia" cualquier trabajadora puede pedir
corregir una marcación o agregar una que se le olvidó marcar (motivo
obligatorio); un admin aprueba o rechaza desde
`asistencia_correcciones.php` (nunca puede aprobar su propia solicitud).
Las correcciones **aprobadas** se superponen en vivo dentro de
`AsistenciaCalculo::calcularRango()` — la marcación original en
`jornadas_trabajador` nunca se toca ni se borra. Sin cálculo de
remuneraciones ni horas extra en pesos — solo horas. Marcar asistencia
exige PIN (`usuarios.pin_hash`, el mismo de Caja) + un dispositivo
autorizado (`dispositivos_autorizados`).

**Home del vendedor — rediseño motivador (2026-12-15, plan de 4 fases
aprobado por el dueño, Fase 1 implementada — leer esto antes de tocar
`HomeController`/`Home.php`/`home/vendedor.php`, para no perder el contexto
en futuras compactaciones).** El dueño pidió un Home distinto para el rol
`vendedor` (bienvenida personalizada, estadísticas de ventas por período,
gráfico de evolución, récords personales, meta mensual con barra de
progreso, reconocimientos automáticos, "Mi actividad" y los accesos a
Herramientas de siempre), explícitamente **sin** puntos/niveles/rankings
entre trabajadoras ni desafíos complejos (el negocio tiene 1-2 vendedoras
por sucursal: no hay a quién rankear). Investigación previa confirmó:
`ventas.usuario_id` atribuye correctamente una venta a quien la cobró
(`estado='completada'` excluye las anuladas); `auditoria` (acciones
`crear_precio_fv`/`editar_precio_fv`/`eliminar_precio_fv` y
`crear_producto`/`editar_producto`/etc.) es la fuente correcta para "Mi
actividad" — `productos.actualizado_por` solo guarda el ÚLTIMO editor, no
un historial; `facturas.creada_por` atribuye una factura subida por web. El
admin existente (`Home::ventasPorNegocio()` y afines) lee la tabla `cortes`
(agregado de TURNO, puede mezclar cajeras) — **nunca sirve para una
estadística personal**, por eso nace un método paralelo que lee `ventas`
directo filtrado por `usuario_id`.

**Plan aprobado (4 fases, NO avanzar a una fase sin pedirlo el dueño):**
1. **Diseño inicial y estadísticas de ventas** (implementada en esta
   entrega): bienvenida + ventas propias hoy/semana/mes/año comparadas
   contra el período equivalente anterior.
2. Gráfico de evolución (el dueño pidió explícitamente **curvas
   interactivas**, no el gráfico de barras SVG que ya usa el Home de
   admin) + "Mi actividad" (productos agregados/precios actualizados/
   facturas registradas) — acá hay que **distinguir un cambio real de
   precio de venta/costo de una edición general del producto** (mirar el
   diff JSON de `auditoria.detalle`, que arma `cambios_json()`, buscando
   si `precio_venta`/`precio_costo` aparecen entre los campos que
   cambiaron — nunca contar todo `editar_producto` como si fuera un
   cambio de precio).
3. Récords personales (mejor día/semana/mes) + reconocimientos
   automáticos (felicitar al superar un récord o la meta) — pensados
   como un aviso que se calcula al vuelo cada vez (stateless), sin
   guardar qué reconocimiento ya se mostró.
4. Meta mensual con barra de progreso — requiere una columna nueva,
   `usuarios.meta_mensual_ventas DECIMAL(14,2) NULL` (no existe
   todavía); pensada para que la fije el **administrador**, no la propia
   vendedora, para que conserve su valor motivador.

**Fase 1 — qué se construyó:** `HomeController::index()` (`app/Controllers/HomeController.php`)
bifurca al toque, antes de cualquier cálculo del tablero de admin, cuando
`$usuario['rol'] === 'vendedor'`, hacia `homeVendedor()` — un método
**separado**, con su propia copia de la lógica de "Requiere atención" y de
Herramientas (duplicada a propósito en vez de extraída a un método
compartido con `index()`: así un ajuste futuro al Home de administrador
nunca puede arrastrar sin querer un cambio de comportamiento a este, ni
viceversa). `Home::misVentas(int $usuarioId, string $desde, string $hasta)`
(`app/Models/Home.php`) es el único método nuevo del Modelo — una sola
consulta (`SUM(total) WHERE usuario_id=? AND estado='completada' AND
DATE(fecha) BETWEEN ? AND ?`) que sirve los cuatro períodos y sus
equivalentes anteriores con solo variar las fechas. Vista nueva
`app/views/home/vendedor.php`, reutilizando los componentes visuales ya
existentes (`.stat-card`/`.ingresos-stats`/`.saludo-cab`/`.home-tools`/
`.atencion-item`) — único CSS nuevo: `.stat-card-ic` (ícono chico arriba a
la derecha de la tarjeta), con el `position:relative` que necesita acotado
a un contenedor nuevo (`.stats-con-icono`) para no afectar los demás usos
de `.stat-card` del sitio.
- **"Comparar períodos equivalentes para evitar porcentajes engañosos"**:
  "Hoy" no muestra ningún porcentaje (un día a medias contra cualquier otro
  día completo sería precisamente el tipo de comparación engañosa que se
  pidió evitar); "Semana" compara contra el mismo tramo corrido 7 días
  atrás; "Mes" y "Año" comparan contra el mismo rango del período anterior
  **recortado al mismo día del mes** (`HomeController::diaClamp()`, ej. el
  15 de diciembre compara contra el 1-15 de noviembre, nunca contra
  noviembre completo) — a propósito distinto del Home de administrador
  existente (que sí compara un mes parcial contra el anterior completo:
  **ese código no se tocó**, el nuevo método es independiente). Sin
  período anterior con ventas (`anterior <= 0`), no se muestra ningún
  porcentaje (evita un "+infinito%" sin sentido).
- **Nada del Home de administrador se tocó**: `index()` sigue siendo
  exactamente el mismo método, alcanzado solo por `rol !== 'vendedor'`;
  verificado en el navegador que el Home de admin se ve idéntico a antes.
  Verificado también en el navegador, con la cuenta de prueba de Carol
  (vendedora), que los montos y porcentajes mostrados calzan con lo que
  arroja la base de datos directamente.

**Fase 2 — qué se construyó (2026-12-15):** gráfico de evolución (curvas) +
"Mi actividad", con un solo selector de período (Semana/Mes/Año,
`#periodoSelector` en `home/vendedor.php`) que controla los dos bloques a
la vez — sin AJAX: `homeVendedor()` calcula los 3 períodos de una vez y los
manda al navegador como JSON (`window.GRAFICO_VENTAS`/`window.MI_ACTIVIDAD`),
el selector solo alterna qué parte de ese JSON se dibuja.
- **Gráfico** (`assets/grafico_ventas.js`, SVG dibujado a mano con un spline
  Catmull-Rom → Bézier, **sin ninguna librería de gráficos** — mismo
  criterio "sin build, sin npm" del resto del sitio): dos curvas por
  período, "este período" (sólida, azul, con área sombreada) y "período
  anterior" (punteada, gris) — a diferencia de las tarjetas de la Fase 1,
  acá el período anterior se muestra **completo** (el mes/año anterior
  entero, no recortado al mismo día) porque una curva visual no es un solo
  número que pueda malinterpretarse como "engañoso": verla completa da más
  información, no menos. Un día que todavía no ocurre (más adelante que
  hoy, en la serie "actual") o que no existe en un mes más corto queda
  `null` — el trazo no se dibuja ahí en vez de inventar un $0. El tooltip
  (`#graficoTooltip`, posicionado a mano con `mousemove` sobre un `<rect>`
  transparente encima del SVG) muestra **la fecha propia de cada línea por
  separado** — ej. "10-12-2026 → Este período: $0" y, aparte, "10-11-2026
  → Período anterior: $29.400" — nunca una sola fecha compartida: **se
  encontró y corrigió un bug real durante la prueba manual** donde la
  primera versión mostraba la fecha de diciembre junto al monto de
  noviembre (una sola variable `fecha` que privilegiaba la serie "actual"
  aunque el monto mostrado fuera el de "anterior").
- **Nuevos métodos en `App\Models\Home`**: `misVentasPorDia()`/
  `misVentasPorMes()` (agrupan `misVentas()` de la Fase 1 por día/mes, para
  dibujar la curva en vez de un solo total), `misProductosNuevos()`
  (`auditoria.accion='crear_producto'`), `misPreciosModificados()` y
  `misFacturasRegistradas()`.
- **"Precios realmente modificados" — distinguir el cambio real de una
  edición general**: se lee `auditoria.detalle` (el diff JSON que arma
  `cambios_json()` para `editar_producto`) y solo cuenta si `precio_venta`
  o `precio_costo` aparecen entre los campos que cambiaron — una edición de
  solo nombre/categoría/etc. no cuenta. **Alcance a propósito**: esta
  métrica cubre el módulo Productos únicamente, no los precios de Frutas y
  Verduras (`editar_precio_fv`) — ese módulo no deja un diff estructurado
  del precio (solo lo menciona en el texto de la `descripcion`), así que
  sumarlo habría requerido leer texto libre en vez de datos estructurados;
  si el dueño quiere incluirlo más adelante, es un ajuste aparte.
- **"Evitar contabilizar modificaciones repetitivas del mismo producto"**:
  `misPreciosModificados()` cuenta `referencia_id` **distintos**, no filas
  de `auditoria` — probado con datos reales de Carol en el ambiente local:
  3 ediciones de precio sobre el MISMO producto (`referencia_id=15075`,
  2026-11-21/22) cuentan como **1**, no 3.
- **Facturas registradas**: `facturas.creada_por` + `eliminada_en IS NULL`
  (una factura borrada con soft-delete no cuenta como actividad).
- **CSS nuevo, acotado**: `.periodo-selector`/`.tipo-btn.t-azul` (reusa la
  forma ya existente de `.tipo-btn` de Ofertas, solo con color propio),
  `.grafico-*` (curvas, leyenda, tooltip) — nada de esto toca clases
  compartidas con otras pantallas.
- Probado end-to-end con los datos reales de Carol en el ambiente local:
  pestaña "Mes" (el mes en curso, sin actividad) muestra 0/0/0 y la curva
  correcta; pestaña "Año" muestra 2 productos nuevos / 1 precio modificado
  (deduplicado) / 1 factura, calzando exactamente con una consulta SQL
  directa; "Semana" también correcta. Sin errores en la consola del
  navegador. Probado en vista móvil (375px): selector, gráfico y tarjetas
  se adaptan bien. Confirmado otra vez que el Home de administrador se ve
  idéntico a antes. `scripts/smoke.php` 76/76 antes y después.

**Fase 3 — qué se construyó (2026-12-15): récords personales +
reconocimientos automáticos.** Antes de empezar se verificó que el gráfico
de la Fase 2 nunca dibuja un día futuro como venta de $0 (inspeccionando
`window.GRAFICO_VENTAS` en vivo: los días posteriores a hoy ya llegaban
como `null`, confirmado correcto sin tocar nada).
- **Nuevos métodos en `App\Models\Home`** — todos sobre `ventas`, sin tabla
  nueva: `misMejoresDias()` (top N históricos, `GROUP BY DATE(fecha) ORDER
  BY v DESC`), `misMejorSemana()`/`misMejorMes()` (mejor semana/mes
  históricos — semana vía `YEARWEEK(fecha,3)`, ISO, lunes a domingo, igual
  criterio que el resto del Home) y sus contrapartes `...AntesDe()` (mejor
  marca **excluyendo** el día/semana/mes en curso).
- **"Evitar felicitaciones engañosas"**: una felicitación de récord
  (`HomeController::homeVendedor()`) solo aparece si YA existía una marca
  previa mayor que 0 que superar — comparar `$ventasHoy` contra el mejor
  día **antes de hoy** (nunca contra sí mismo), y lo mismo para
  semana/mes. La primera venta de la historia de alguien NO dispara un
  "¡nuevo récord!" (no hay nada previo que superar, sería trivial/engañoso).
  Probado insertando una venta de prueba de $40.000 (temporal, revertida
  después) para Carol: aparecieron correctamente las 3 felicitaciones
  (día/semana/mes), con los montos anterior/nuevo correctos; borrada la
  venta, el Home volvió exactamente a sus números reales sin ningún rastro.
- **Reconocimientos de actividad**: reusan **sin ninguna consulta nueva**
  los conteos semanales de "Mi actividad" ya calculados en la Fase 2
  (`$actividad['semana']`) — si productos/precios/facturas de esta semana
  son > 0, aparece una línea de reconocimiento. No hay ponderación ni
  puntaje: es un simple "sí hubo actividad esta semana", nunca un ranking.
- **Sin puntos, niveles ni comparación entre trabajadores** (pedido
  explícito): todo lo que se muestra es exclusivamente del propio usuario
  autenticado — ninguna consulta compara contra otro `usuario_id`.
- **Vista**: banner `.reconocimientos` (oculto por completo si no hay
  ninguno que mostrar — "sin sobrecargar la pantalla") entre "Mis ventas" y
  "Evolución y actividad", con una entrada suave y escalonada por tarjeta
  (CSS `@keyframes`, sin JS) en vez de una animación continua — se prefirió
  así para que se sintiera "profesional" y no un parpadeo molesto. Panel
  nuevo "Récords personales" (ícono `trofeo`, agregado a `lib/ui.php::icono()`)
  después de "Mi actividad": lista de los 5 mejores días + dos tarjetas
  "Mejor semana"/"Mejor mes" (variante de color `.stat-card.t-amarillo`,
  tono dorado consistente con "récord"). Si el vendedor no tiene ningún
  historial de ventas todavía, se muestra un aviso en vez de una lista vacía.
- Probado con los datos reales de Carol: top 5 mostró sus 2 días reales
  (10-11-2026 $29.400, 13-12-2026 $2.000) en el orden correcto; "Mejor
  semana" y "Mejor mes" calzaron exactamente con una consulta SQL directa
  (semana 09-11 al 15-11-2026, mes Noviembre 2026, ambos $29.400). Sin
  errores en la consola del navegador. Confirmado otra vez, al final, que
  el Home de administrador sigue idéntico. `scripts/smoke.php` 76/76 antes
  y después.

**Fase 4 — qué se construyó (2026-12-15): meta mensual de ventas (última
fase del plan de 4 fases para este rediseño).**
- **Una sola columna nueva, nullable**: `usuarios.meta_mensual DECIMAL(14,2)
  NULL`. `NULL` = sin meta asignada (oculta toda la sección en el Home) y es
  también la forma de "desactivarla" — no hace falta una columna aparte de
  activo/inactivo, volver a `NULL` ya la apaga. Como `Usuario::porId()` ya
  hace `SELECT *`, no hizo falta tocar ningún otro lado que ya leyera un
  usuario. **Bug encontrado y corregido el 2026-12-22**: esta columna se
  agregó en su momento solo a `migrar.php` (ALTER TABLE), nunca a
  `lib/esquema.sql` — cualquier instalación limpia hecha con el instalador
  web (`instalar.php`) quedaba sin ella hasta correr `migrar.php` aparte, y
  mientras tanto **guardar cualquier usuario (crear o editar, cualquier
  rol) fallaba con "Error al guardar"** después de insertar/actualizar la
  fila real (el guardado del usuario en sí ya había quedado hecho; solo el
  paso de la meta mensual tiraba la excepción) — pasó de verdad en
  `app.minimark.cl` (Etapa 2), corregido ahí corriendo `migrar.php`. Ahora
  `lib/esquema.sql` ya trae la columna de entrada, verificado con una
  instalación limpia desechable completa (ver `docs/CAMBIOS.md`).
- **Edición exclusiva de administrador**: campo nuevo "Meta mensual de
  ventas" en `usuarios/index.php` (Editar usuario), visible solo cuando el
  rol elegido es `vendedor` (mismo patrón JS que ya usa `#boxNegocios` para
  mostrar/ocultar según el rol). **Defensa en profundidad en el servidor**
  (`UsuariosController::index()`): el rol final decide, nunca lo que mandó
  el formulario — `$metaNueva = $rol === 'vendedor' ? $meta : null`, igual
  criterio que la línea ya existente `Usuario::reasignarNegocios($uid, $rol
  !== 'admin' ? $negociosSel : [])` — así un cambio de rol en el mismo
  guardado nunca deja una meta huérfana en una cuenta que ya no es
  vendedora. Campo vacío = sin meta (`parsear_monto()` de `lib/ui.php` ya
  devuelve `null` para una cadena vacía).
- **"Impedir que los vendedores modifiquen sus propias metas" no necesitó
  ningún código nuevo**: la matriz `PERMISOS` (ver «Roles y permisos» más
  abajo) nunca le dio a `vendedor` el módulo `usuarios` — `UsuariosController::
  index()` ya rebota a cualquier vendedor antes de que pueda llegar al
  formulario de edición. La garantía es estructural, no un chequeo agregado
  para esta función.
- **Auditoría dedicada** (`cambiar_meta_usuario`, mismo criterio que los
  cambios de PIN — una acción propia en vez de mezclarla en el diff general
  de `editar_usuario`, para no pasar un monto formateado con separador de
  miles por `cambios_json()`, que lo interpretaría mal — ver la advertencia
  ya documentada sobre eso más arriba): tres mensajes según la transición
  (`establecida`/`modificada`/`desactivada`), con los montos en texto plano
  vía `clp()`. Probado en el navegador, por el formulario real (no solo por
  SQL directo), las tres transiciones: sin meta → $X ("Asignó..."), $X → $Y
  ("Cambió... (antes $X)") y $Y → vacío ("Desactivó...") — las tres quedaron
  en `auditoria` con el texto esperado.
- **Panel en el Home del vendedor, sin ninguna consulta nueva**: reutiliza
  `$ventasMes` (ya calculado en `HomeController::homeVendedor()` para la
  tarjeta "Mes" desde la Fase 1). "Reiniciar automáticamente el progreso al
  comenzar un nuevo mes, manteniendo la meta configurada" no necesitó
  ningún código propio: `$ventasMes` ya es "ventas de este mes a la fecha",
  así que al cruzar a un mes nuevo vuelve solo a $0 contra la misma meta
  guardada en la BD. Barra de progreso animada (`.meta-barra-fill`, azul en
  progreso → verde al cumplir), objetivo/vendido/falta (o "superado por" al
  pasar el 100%) y una felicitación dorada con ícono de trofeo al llegar o
  superar el 100% — mismo lenguaje visual que las felicitaciones de récords
  de la Fase 3, en su propio bloque dentro del panel de meta (no mezclado
  con el arreglo `$reconocimientos`, para mantener cada felicitación
  contextualmente ligada a su propio panel). Sección completa oculta si
  `meta_mensual` es `NULL`.
- Probado en el navegador, con datos reales y vía el formulario real de
  Usuarios (no solo SQL directo): progreso parcial (10%, "Falta $X"),
  cumplida/superada (200%, barra verde, felicitación con trofeo, "Superado
  por $X") y sin meta asignada (sección ausente por completo, sin hueco en
  el diseño). Verificado también en vista móvil (375px): barra, porcentaje
  y la fila Objetivo/Vendido/Falta se leen bien sin cortarse, igual la
  felicitación dorada. Confirmado una vez más que el Home de administrador
  sigue idéntico. `scripts/smoke.php` 76/76 antes y después; `php -l` limpio
  en los 7 archivos tocados (`migrar.php`, `app/Models/Usuario.php`,
  `app/Controllers/UsuariosController.php`, `app/views/usuarios/index.php`,
  `app/Controllers/HomeController.php`, `lib/ui.php`,
  `app/views/home/vendedor.php`).

**Con esto se completan las 4 fases del rediseño del Home del vendedor**
(bienvenida/stats, gráfico+actividad, récords+reconocimientos, meta
mensual) — ninguna fase adicional quedó pendiente ni se mencionó.

**Ronda de ajustes post-4-fases (2026-12-15): "Mi actividad" arriba, gráfico
más compacto, "Récords personales" reemplazado por un podio entre
vendedores.** A pedido del dueño, sobre el Home ya completo de arriba:
- **"Mi actividad" sube al lugar de "Mis ventas"**: se eliminaron las 4
  tarjetas Hoy/Semana/Mes/Año (y todo el código que solo alimentaba sus
  comparaciones contra el período anterior — `$misStats`, el cálculo de
  `ventasSemanaAnt`/`ventasMesAnt`/`ventasAnioAnt` y el closure `$variacion`,
  nada de eso se usaba en otro lado). En su lugar quedan 4 tarjetas:
  Productos agregados, Precios actualizados, Facturas registradas (las
  mismas 3 de siempre, mismo mecanismo de siempre: el selector Semana/Mes/Año
  que queda junto al gráfico más abajo sigue alternando sus valores — la
  relocalización es solo de HTML, el JS (`actualizarActividad()`) no sabe ni
  le importa dónde viven esos `id`) + **Mi mejor día** (nueva, estática —
  el récord histórico completo de un día, no cambia con el selector):
  `Home::misMejoresDias($uid, 1)` (el mismo método de la Fase 3, ahora
  llamado con límite 1 en vez de 5).
- **Gráfico más compacto**: alto del `viewBox` de 220 a 150 (`vendedor.php`
  y la constante `VB_H` de `assets/grafico_ventas.js` — los dos SIEMPRE
  deben coincidir, es el mismo contrato de antes). Curvas, comparación
  contra el período anterior y los filtros Semana/Mes/Año, intactos.
- **"Récords personales" (el top-5 de días + Mejor semana/Mejor mes) se
  eliminó por completo**, reemplazado por un **podio de vendedores**:
  ranking por monto vendido entre **compañeras del mismo negocio** (no
  personal — a diferencia de la Fase 3, que explícitamente pedía "sin
  rankings entre trabajadores", esta ronda pide exactamente lo contrario,
  así que se construyó así a propósito). `Home::podioVendedores($negocioIds,
  $desde, $hasta, $limite=3)` — `JOIN` (no `LEFT JOIN`) entre `usuarios` y
  `ventas` filtrado a `rol='vendedor'` y `estado='completada'`: un vendedor
  sin ninguna venta en el período simplemente no aparece (nunca un puesto en
  $0), y nunca entra un `admin` ni un `representante` aunque hayan hecho
  ventas de prueba. **Alcance**: los negocios visibles de quien mira
  (`negocios_visibles($usuario)`, la misma variable que ya usaba "Requiere
  atención" — se subió su cálculo al principio del método para no
  duplicarlo) — el ranking es "contra mis compañeras de local", no contra
  todo el sistema. Mismos 3 períodos precalculados que el gráfico
  (semana/mes/año), con su **propio** selector independiente
  (`#periodoPodio`, mismo componente visual `.periodo-selector`/`.tipo-btn`
  de siempre) en vez de compartir el del gráfico — Mes queda seleccionado
  por defecto.
  - **Vista** (`assets/podio_vendedores.js`, nuevo archivo, mismo criterio
    sin librerías externas que `grafico_ventas.js`): arma como mucho 3
    columnas, ordenadas 2°-izquierda / 1°-centro / 3°-derecha — "si existen
    menos de tres vendedores con ventas, mostrar únicamente las posiciones
    reales" se cumple solo no agregando la columna que no exista (nunca un
    puesto vacío de relleno); con cero vendedores muestra un aviso (reusa
    `.sin-records`). Medallas 🥇🥈🥉 como emoji directo (mismo criterio ya
    usado en el saludo del Home, `👋`) sobre un "bloque" de altura
    decreciente (1°>2°>3°) con el número de puesto adentro, en dorado/plata/
    bronce. Si el usuario logueado aparece en el podio, su columna se
    resalta (`.podio-mio`) con una medalla "Tú" junto al nombre
    (`window.MI_USUARIO_ID`, inyectado igual que `window.GRAFICO_VENTAS`).
    Entrada escalonada + hover con elevación (mismo lenguaje de animación
    "sutil, sin sobrecargar" ya usado en `.reconocimiento` de la Fase 3).
  - **Ícono nuevo inline en `<h3 class="dash-titulo">`** (el trofeo de
    "Podio de vendedores"): se encontró que `.dash-titulo` nunca había
    llevado un ícono adentro (solo `.panel-titulo` tenía la regla `.ic{width:
    17px...}`) — sin esa regla el SVG se dibujaba enorme (sin tope de
    tamaño). Se agregó `.dash-titulo .ic` con el mismo tamaño que
    `.panel-titulo .ic`.
  - **Responsive**: a 480px de ancho, 3 columnas de 100px no entraban en el
    `.panel` disponible (`~293px` medido en vivo, confirmado con
    `getBoundingClientRect()`) y el navegador las partía en dos filas — se
    achicaron a 88px + gap de 8px (antes 18px) para que las 3 quepan
    siempre en una sola fila también en celular.
- Probado en el navegador con 3 usuarios `vendedor` reales (2 temporales,
  borrados al terminar) y ventas de montos distintos por período: podio
  completo de 3 (mes), solo 1 posición real cuando únicamente una vendedora
  tenía ventas esa semana, y el orden cambiando correctamente en Año (otra
  vendedora pasó a liderar). Una venta `anulada` de $999.999 insertada a
  propósito no alteró el monto de su vendedora — confirma la exclusión.
  Verificado en celular (375px): las 4 tarjetas de "Mi actividad" se apilan
  bien, el gráfico compacto se lee bien, y el podio cabe las 3 columnas en
  una fila sin desbordar. Confirmado otra vez que el Home de administrador
  sigue idéntico (sus KPIs usan `cortes`, no `ventas`, así que los datos de
  prueba de esta ronda nunca lo tocaron). `scripts/smoke.php` 76/76; `php -l`
  limpio en los 3 archivos PHP tocados y los 2 JS (`node --check`).

**"Podio de vendedores" oculto temporalmente (2026-12-15)**: a pedido del
dueño, se va a rediseñar en la próxima actualización (ver el informe de
funcionamiento que se le entregó: sin desempate en empates, sin distinguir
medio de pago/fiado, sin actualización en vivo). Se ocultó solo la vista —
`$mostrarPodio = false` en `vendedor.php`, justo antes de ese bloque de
markup — sin tocar `Home::podioVendedores()`, el cálculo de `$podio` en el
Controlador, `window.PODIO_VENDEDORES`/`window.MI_USUARIO_ID` ni
`assets/podio_vendedores.js` (el script sigue cargado; como el contenedor
`#podioVendedores` ya no existe en el DOM, no hace nada — `if (!cont)
return;` ya estaba ahí desde que se escribió). Volver a `true` esa variable
alcanza para reactivarlo tal cual estaba.

**Módulo Gastos de solo consulta para vendedoras (2026-12-15)**: hasta
ahora una vendedora no tenía ningún acceso a `gastos.php` (su único permiso,
`gastos_registrar`, solo habilitaba crear un gasto suelto desde
`gasto_form.php`, sin verlo después). Ahora ve el **mismo panel que el
admin** (misma vista `gastos/panel.php`, reutilizada tal cual — ningún CSS
ni estructura nueva), pero acotado a **lo que ella misma registró**, de solo
lectura. Permiso nuevo `gastos_propios` (`lib/permisos.php`, agregado a
`vendedor` junto al `gastos_registrar` que ya tenía).
- **`GastosController::panel()`** ahora acepta `exigirPermisoAlguno(['gastos',
  'gastos_propios'])`; `$puedeGestionar = puede($usuario,'gastos')` decide
  todo lo demás. Cuando es `false` (vendedora), se arma
  `$creadoPor = (int)$usuario['id']` y se lo pasa a `Gasto::listado()`/
  `contarListado()` (ambos ganaron un parámetro `$creadoPor` al final, con
  default `0` = sin filtro — no rompe ningún llamador existente) que agregan
  `AND creado_por = ?` a la consulta — **el filtro vive en el Modelo, no
  solo se oculta en la vista**: una vendedora no puede ver el gasto de otra
  ni el de un admin cambiando filtros de la URL a mano. `negocios_visibles()`
  sigue acotando igual que siempre a qué sucursales puede mirar.
- **`gastos/panel.php`** recibe la nueva variable `$puedeGestionar`: oculta
  "+ Registrar gasto"/"Categorías" cuando es `false`, y la fila de la tabla
  deja de ser clickeable (sin `onclick`) — ya no tiene sentido llevar a
  `gasto_form.php`, que ahora rechaza a cualquiera sin `gastos` (ver abajo).
  El mensaje de "sin resultados" cambia de texto según el rol.
- **`GastosController::formulario()`** (`gasto_form.php`, crear/editar/
  eliminar) pasó de `exigirPermisoAlguno(['gastos','gastos_registrar'])` a
  **`exigirPermiso('gastos')` a secas** — una vendedora ya no puede entrar
  ahí de ninguna forma (ni para crear un gasto suelto, ni para ver/editar
  uno propio), aunque arme la URL a mano con un `id` suyo. Probado:
  `gasto_form.php?id=N` con la sesión de Carol redirige a `home.php` sin
  mostrar nada.
- **`gastos_registrar` no se tocó** y sigue siendo exactamente lo que ya
  era: el permiso que revisan `PosController`/`PosApiController` para
  ofrecer "Gasto del negocio" al registrar una salida de caja en el POS —
  **la única vía que le queda a una vendedora para crear un gasto nuevo**,
  tal como se pidió ("exclusivamente desde pos.html"). `lib/ui.php` (menú
  lateral) se simplificó: el ítem "Gastos" ahora aparece con
  `puede($usuario,'gastos') || puede($usuario,'gastos_propios')`, siempre
  apuntando a `gastos.php` (antes, con solo `gastos_registrar`, apuntaba a
  `gasto_form.php` — ese camino ya no existe para una vendedora).
- **Probado de punta a punta** con datos de prueba temporales (un gasto de
  Carol y uno del admin de prueba, mismo negocio y mismo período — borrados
  al terminar): Carol en `gastos.php` ve únicamente su propio gasto
  ($3.000), nunca el del admin ($777.000); intentar `gasto_form.php?id=` de
  cualquiera de los dos la redirige a `home.php`; el admin sigue viendo el
  panel completo sin cambios. `scripts/smoke.php` 76/76; `php -l` limpio en
  los 4 archivos PHP tocados.

**Marcar asistencia también desde "Mi asistencia" (2026-12-17)**: hasta
ahora el único lugar para marcar entrada/salida era `caja.php`/`pos.php`
(la Fase 9 de `mi_asistencia.php` lo había dejado explícitamente solo
lectura + solicitar corrección — ver más arriba). El dueño reconsideró esa
decisión: ahora `mi_asistencia.php` también tiene un botón **"Registrar
asistencia"** en la cabecera que abre el **mismo** widget/modal
(`app/views/partials/asistencia_marcar.php`) que ya usa Caja — reusado tal cual,
**cero lógica nueva, cero Modelo/Controlador tocado, cero cambio de
esquema**: el componente ya resolvía todo su estado contra
`asistencia_api.php` sin recibir nada de la página salvo `$csrfToken` (que
`MiAsistenciaController` ya calculaba y pasaba a la vista desde antes).
- **Botón + modal** (`app/views/mi_asistencia/index.php`): mismo patrón que
  `app/views/caja/index.php` (`.modal-fondo`/`.modal-confirmar` con el
  partial adentro), **sin** la parte de Caja que es específica de esa
  pantalla (el modal obligatorio cuando se cierra la última caja y la
  jornada sigue activa — acá el modal siempre es opcional). Solo aparece si
  el usuario tiene ficha de trabajador (`$trabajador`, ya disponible en la
  vista). Al marcar, el propio partial dispara `asistenciaMarcada` y la
  página se recarga sola (mismo mecanismo que Caja) — como `location.reload()`
  recarga la misma URL, los filtros de `?periodo=/desde=/hasta=/vista_dias=`
  quedan intactos después de la recarga automática.
- **Refresco al abrir el modal** (ajuste pedido antes de implementar, para
  no mostrar un estado desactualizado si se marcó algo desde otra pestaña o
  desde el POS mientras la página seguía abierta): una sola línea nueva y
  aditiva en el partial compartido, `window.asisRefrescar = cargarEstado;`
  — **`caja.php` no la llama y sigue exactamente igual**; solo el `abrir()`
  nuevo de `mi_asistencia.php` la invoca antes de mostrar el modal.
- **Nada de marcaciones duplicadas** (verificado, no reconstruido): confirmado
  que `Trabajador::marcarEntrada()`/`marcarSalida()` ya hacen
  `SELECT ... FOR UPDATE` dentro de una transacción antes de revisar si ya
  hay una jornada abierta — dos marcaciones casi simultáneas (dos pestañas,
  Caja y Mi Asistencia a la vez) quedan serializadas por MySQL: la segunda
  recibe un 409 claro, nunca una fila duplicada. Probado con dos peticiones
  `curl` concurrentes reales contra `asistencia_api.php?accion=marcar`: una
  sola jornada creada, la otra con el mensaje de error esperado. El doble
  click en el mismo botón ya estaba cubierto (`elBtnMarcar.disabled` durante
  el `fetch`, en el partial, sin cambios).
- **Color del módulo: morado → celeste** (pedido junto con lo anterior, para
  distinguirlo visualmente): nueva clase `.modulo-celeste`
  (`--modulo-color: #3498db`) y `.btn-pastilla-celeste` en `assets/estilo.css`
  — **no se tocó `.modulo-morado`/`.btn-pastilla-morado`** (son clases
  compartidas con Fiados y Usuarios, que siguen morados sin cambios).
  Recoloreados los 7 archivos que de verdad son del módulo Asistencia:
  `mi_asistencia/index.php`, `asistencia_planilla/index.php`,
  `asistencia_correcciones/index.php`, `asistencia_reportes/index.php`,
  `trabajadores/index.php` (+ su botón "+ Nueva ficha"), `trabajadores/ficha.php`,
  `trabajadores/formulario.php`. **`asistencia_cierre/index.php` queda en
  rojo a propósito**: nunca fue parte de la familia morada (ya usaba
  `modulo-rojo` desde antes), así que no correspondía a "reemplazar el
  morado".
- Probado de punta a punta en el navegador (vendedora de prueba): botón y
  modal se ven bien en escritorio y en vista móvil (375px); marcar entrada
  y salida desde "Mi asistencia" funciona, la página se recarga sola
  conservando el filtro `?periodo=` de la URL, y reabrir el modal muestra
  el estado fresco sin recargar la página entera. `scripts/smoke.php`
  76/76; `php -l` limpio en los 8 archivos PHP tocados.

**Menú lateral de vendedora: reordenado + indicador de asistencia
(2026-12-17)**: dos ajustes al menú (`lib/ui.php::cabecera_dashboard()`),
aplicados **solo** a la cuenta vendedora — el de administrador no se tocó.
- **`$menuVendedor`** (variable nueva, calculada una vez antes del `<nav>`):
  `puede($usuario,'mi_asistencia') && !puede($usuario,'asistencia')` — es
  el mismo criterio que ya usaba el ítem "Asistencia" independiente (el que
  no va anidado en "Administración"); hoy, en la práctica, **solo** lo
  cumple una cuenta `vendedor` (admin tiene `asistencia`; representante no
  tiene `mi_asistencia` y además usa su propio layout aparte,
  `portal_proveedor/index.php`, que ni pasa por `cabecera_dashboard()`).
  Reusar este permiso en vez de comparar `$usuario['rol'] === 'vendedor'`
  a mano mantiene el cambio atado a RBAC, no a un rol hardcodeado.
- **Reordenar "Herramientas" al final**: el mismo `$item('herramientas', ...)`
  de siempre, mismo permiso e ícono, solo que ahora se imprime **después**
  del ítem "Asistencia" cuando `$menuVendedor` es `true` (en vez de entre
  Fiados y el grupo Administración, que es donde sigue para cualquier otra
  cuenta). Orden final de una vendedora: Home, Ventas, Productos, Facturas,
  Gastos, Fiados, Asistencia, Herramientas.
- **Indicador de asistencia** (punto junto al nombre, al pie del menú):
  reusa el componente `.punto-venta`/`.punto-venta-verde`/`.punto-venta-gris`
  que ya usan `asistencia_marcar.php` y `caja.php` — mismo color, mismo
  criterio. Se pinta con las **mismas dos consultas puntuales** que ya hace
  `CajaController::index()` para este dato
  (`Trabajador::porUsuarioId()`+`jornadaAbiertaDe()`, `app/Models/Trabajador.php`),
  calculadas **solo** cuando `$menuVendedor` es `true` — cero costo extra
  para admin/representante. Sin ficha de trabajador todavía: queda gris
  por defecto, sin caso especial que programar.
  - **Se actualiza solo con la próxima carga del layout, a propósito sin
    polling**: como marcar desde `caja.php` o desde `mi_asistencia.php` ya
    dispara `location.reload()` (ver la entrada de arriba), el punto queda
    al día apenas termina esa recarga — sin agregar ninguna consulta
    periódica nueva. Probado marcando entrada desde "Mi asistencia" (punto
    pasa a verde) y la salida desde `caja.php` (vuelve a gris), confirmando
    en una tercera pantalla (`home.php`) que el estado ya se ve correcto
    ahí también. **Límite conocido, aceptado a propósito**: una pestaña
    distinta a esas dos, abierta mientras se marca desde otro dispositivo,
    no se entera hasta que navegue de nuevo — evitar ese caso exigiría un
    sondeo periódico, que es justo lo que se pidió no agregar.
  - **Compatible con el menú plegado y con móvil, sin JS**: dos copias del
    mismo punto en el HTML (mismo dato, mismo `title`) — una junto al
    nombre (visible en el menú expandido y en móvil, donde el nombre
    siempre se ve) y una superpuesta en la esquina del avatar (visible
    **solo** con `.app.colapsado`, el modo compacto de escritorio) — se
    turnan por CSS, igual mecanismo que ya usa `.app.colapsado .usuario-mini
    .txt` para ocultar el nombre. `min-width:0` en el nombre y su fila
    evita que un nombre largo empuje o tape el punto (trunca con elipsis).
- Probado en el navegador con la cuenta vendedora de prueba: orden del
  menú correcto, indicador gris/verde según corresponda en escritorio
  (expandido y plegado) y en vista móvil (375px); el menú de admin
  verificado sin cambios (mismo orden de siempre, sin ningún punto junto a
  su nombre). `scripts/smoke.php` 76/76; `php -l` limpio en `lib/ui.php`.

**Menú Administración: "Asistencia" reordenado (2026-12-17)**: a pedido
del dueño, el submenú de Administración pasó de Negocios/Usuarios/
Asistencia/Avisos/Configuración a **Negocios, Usuarios, Avisos,
Asistencia, Configuración** — "Asistencia" se movió justo encima de
"Configuración". Cambio puramente de orden en `lib/ui.php`: se movió el
bloque `if (puede($usuario,'asistencia'))` (el grupo anidado completo,
con sus 6 sub-ítems) a imprimirse después del de `avisos` en vez de
antes — mismos íconos, submenús, permisos y estilos de siempre, ningún
bloque se tocó por dentro. **Solo afecta a `admin`**: es el mismo submenú
de `grupoAdmin` que un vendedor nunca llega a ver (su "Asistencia" es el
ítem independiente de más abajo, gatillado por `$menuVendedor`, un bloque
de código totalmente aparte — confirmado en el navegador que su menú
sigue exactamente igual). `scripts/smoke.php` 76/76; `php -l` limpio en
`lib/ui.php`.

**Inicio del administrador (2026-12-30; reemplaza al rediseño del 2026-12-17 y sus
ajustes, descritos más abajo solo como historia)**. Diseño: `docs/propuestas/inicio-administrador-v3/`.
El Inicio de las vendedoras no cambió: `homeVendedor()`, `Home.php` y `home/vendedor.php` siguen igual.
- **Piezas**: `App\Models\InicioAdmin::datos()` (todas las consultas, solo lectura);
  `HomeController::index()` y `datos()` (`home_datos.php`, JSON); `views/home/index.php` y
  `_iconos.php`; `assets/inicio-admin.js` (dibuja todo el tablero), `inicio-admin.css` (todo dentro
  de `.inicio`) y `assets/fuentes/` (Inter y licencias, sin servicios externos). **Sin cambios de
  base de datos.**
- **Criterio de cálculo (decisión del dueño)**:
  - *Ventas*: tabla `ventas`, completadas, por `ventas.fecha` (cuándo se vendió). Eso ya incluye
    cajas abiertas y ventas regularizadas fuera de cierre: no se suma nada más. No incluye anuladas
    ni pendientes de regularizar. **Nunca lee `cortes`**, ni del POS ni de Eleventa: Minimark parte
    de cero.
  - *Compras*: `facturas` no eliminadas, por su fecha. La tabla `compras` no se suma (es la misma
    mercadería) y la transferencia con que se paga una factura no se registra como gasto.
  - *Gastos*: tabla `gastos`, por su fecha. *Balance* = Ventas − Compras − Gastos (no es ganancia).
  - **Ingresos y `negocio_panel.php` siguen sumando por cierre de caja**, así que pueden mostrar otra
    cifra. El dueño revisará Ingresos después; no unificarlos sin pedírselo.
- **Comparación**: contra el mismo tramo anterior. Las ventas de un período en curso se cortan a esta
  misma hora (`parcial`); compras y gastos usan el día completo. Si no hay datos anteriores: «Sin
  comparación».
- **«Hoy»** es solo el día actual en los cuatro indicadores. Ventas va por hora; Compras, Gastos y
  Balance no tienen hora, así que usan barras (hoy contra el mismo día de la semana anterior). Nunca
  mostrar ahí siete días.
- **Actualización**: el navegador calcula período, negocio e indicador sin consultar; solo pide datos
  al cambiar de año, cada 5 minutos con la pestaña visible, al volver a ella (si pasó 1 minuto) o con
  el botón. Reemplaza solo los bloques que cambiaron, así que conserva filtros, foco, posición y
  ventanas abiertas. Si falla, deja los datos y dice de qué hora son. Los filtros se recuerdan en
  `sessionStorage` (el año no).
- **Permisos**: cada bloque usa el de su módulo y lo no permitido no se consulta. `home_datos.php`
  responde 401 sin sesión y 403 a vendedoras y representantes.
- **Negocios inactivos**: no suman; aparecen aparte, con enlace a su historial.
- **«Requiere atención»**: cajas y jornadas abiertas hace 16 horas o más, ventas por regularizar o con
  diferencias, efectivo por conciliar, correcciones de asistencia, reposición, facturas por revisar y
  fiados. Mismas condiciones que cada módulo: si una cambia allá, cambiarla en `avisos()`.
- **Pruebas**: `php scripts/prueba_inicio_admin.php` (copia y base propias; `--volumen` mide con
  300.000 ventas; `--servir` la deja abierta). Con ese volumen responde en unos 0,7 segundos.

**Rediseño del Home de administrador (2026-12-17)**: `HomeController::index()`
(`home.php` para `admin`) se llevó al mismo nivel visual que el Home de
vendedor (`homeVendedor()`), reutilizando al máximo sus componentes — **cero
librerías nuevas, cero cambio de esquema, `homeVendedor()` y sus métodos
privados sin tocar** (se duplicó la poca lógica compartida en vez de
extraerla, mismo criterio "un ajuste futuro a uno nunca arrastra al otro"
que ya documentaba ese método).
- **Saludo dinámico**: mismas 2 líneas de `homeVendedor()` (hora → "Buenos
  días/Buenas tardes/Buenas noches"), copiadas, no extraídas a un helper.
- **Filtros generales** (negocio + período: Hoy/Semana/Mes/Año, por GET,
  `?negocio=&periodo=`): recalculan las 4 tarjetas, los 2 gráficos y
  "Requiere atención" — nunca "Personal y asistencia" por rol, que ya es
  propia de cada negocio visible. Default (sin tocar el filtro) = Todos los
  negocios + Mes, **idéntico** a lo que mostraba el Home antes de este
  cambio, para no sorprender a quien no use el filtro. `rangoPeriodo()`
  (nuevo, privado) calcula el rango del período elegido y el del período
  **anterior equivalente** (recortado al mismo largo/día — mismo criterio
  "evitar porcentajes engañosos" que ya usaba `homeVendedor()`, generalizado
  acá a los 4 períodos en vez de solo "mes").
- **4 tarjetas con fondo degradado**: se reemplazó `.stat-card` (borde de
  color) por **el mismo componente `.act-card`** que ya usa "Mi actividad"
  del vendedor — Ventas `.act-verde`, Compras `.act-naranjo` (las dos ya
  existían), Gastos `.act-rojo` y Balance `.act-azul` (2 variantes nuevas,
  mismo patrón de degradado). **Balance cambia a `.act-rojo` cuando el
  balance es negativo** (pedido explícito) — probado insertando un gasto
  temporal que lo forzó a negativo, confirmado en el navegador, revertido
  después.
- **2 gráficos, sin librerías nuevas**:
  - *Evolución de ventas* (líneas): **reutiliza tal cual**
    `assets/grafico_ventas.js` (ningún cambio en ese archivo — ya tenía
    *null-guards* para los ids de "Mi actividad" que acá no existen). El
    Controlador arma `$graficoVentas` con la misma forma de siempre, pero
    con 2 métodos privados **nuevos y separados**
    (`serieNegocioDiaria()`/`serieNegocioAnual()`, acotados a `$ids` en vez
    de a un `usuario_id`) — duplican la lógica de
    `serieGraficoDiaria()`/`serieGraficoAnual()` de `homeVendedor()` a
    propósito, sin tocarlas. Mantiene su propio selector Semana/Mes/Año
    (como en vendedor): "Hoy" no entra ahí, una curva de un día no dice nada.
  - *Resumen financiero* (barras Ventas/Compras/Gastos del período
    filtrado): sin SVG ni JS, 3 barras simples con `<div>` + `width: %`
    (`.resumen-barras`, CSS nuevo chico) — mismo criterio minimalista que
    ya usaba el gráfico de barras viejo de esta pantalla.
- **"Estado por negocio" ampliado**: se mantienen las 4 métricas de
  siempre (Ventas/Compras/Gastos/Balance) y se agregan **Tickets** y
  **Ticket promedio** (`Home::ventasConteoPorNegocio()`, nuevo — cuenta
  sobre `ventas` con el índice `idx_venta_negocio_fecha` que ya existía,
  sin costo nuevo de verdad) más una **mini-gráfica de tendencia**
  (`home_sparkline()`, una función nueva declarada en la propia vista —
  mismo patrón que ya usa `url_pagina_producto()` en `productos/listado.php`
  — un polyline SVG sin eje ni JS, a partir de `Home::ventasPorDiaYNegocio()`,
  **una sola consulta para todos los negocios filtrados**, no una por
  tarjeta). Respeta el filtro de negocio (si se filtra a uno, solo se
  muestra esa tarjeta).
- **Personal y asistencia (sección nueva)**: `Trabajador::estadoAsistenciaVendedoras()`
  (nuevo) trae **todas** las cuentas `vendedor` activas (pedido explícito:
  no solo las que tienen jornada abierta) — con jornada activa, aparece el
  punto verde + negocio + hora de entrada (`chip_usuario()`, el mismo
  componente que ya usa Gastos para mostrar el nombre con su color propio);
  sin jornada (o sin ficha de trabajador siquiera), punto gris y "Sin
  jornada activa". Respeta el filtro de negocio. Probado marcando una
  entrada real (vía `asistencia_api.php`, igual que lo haría el POS/Mi
  Asistencia) y confirmando que el punto pasa a verde con el negocio y la
  hora correctos, y vuelve a gris al marcar la salida.
- **"Requiere atención" centralizada**: se mantienen las 3 fuentes de
  siempre (facturas por revisar, correos de corte con error, fiados con
  deuda) y se suman 2 reusando contadores que **ya existían para otra
  pantalla** (no se inventó ninguna consulta de conteo nueva): solicitudes
  de Reposición pendientes (`Reposicion::contadorAccion()`, el mismo que
  alimenta el badge del POS) y correcciones de asistencia pendientes
  (`AsistenciaCorreccion::listar(..., 'pendiente')`, la misma cola de
  `asistencia_correcciones.php`). Las 5 fuentes respetan el negocio
  filtrado.
- **Herramientas movida al final** de la página (antes iba arriba, antes de
  "Estado por negocio") — puro cambio de orden en la vista, mismo bloque
  `$herramientas`/`.home-tools` de siempre.
- Archivos tocados: `app/Controllers/HomeController.php` (`index()`
  reescrito + 3 métodos privados nuevos — `homeVendedor()` y los suyos
  **sin una sola línea tocada**), `app/Models/Home.php` (2 métodos nuevos:
  `ventasConteoPorNegocio()`, `ventasPorDiaYNegocio()`),
  `app/Models/Trabajador.php` (1 método nuevo: `estadoAsistenciaVendedoras()`),
  `app/views/home/index.php` (reescrita), `assets/estilo.css` (`.act-rojo`/
  `.act-azul` + CSS chico de filtros/barras/sparkline/personal). Cero
  cambios en `lib/esquema.sql`/`migrar.php`.
- Probado de punta a punta en el navegador: filtros de negocio y período
  recalculan tarjetas/gráficos/alertas correctamente; cambiar de negocio
  conserva el período elegido (`<input type="hidden" name="periodo">` en
  el formulario de filtros); balance negativo confirmado en rojo; Personal
  y asistencia confirmado con una marcación real; responsivo verificado en
  escritorio y en móvil (375px); **Home de vendedor confirmado sin ningún
  cambio visual ni funcional** (mismo aspecto de siempre, antes y después).
  `scripts/smoke.php` 76/76; `php -l` limpio en los 3 archivos PHP tocados.

**Home de administrador — segunda revisión visual (2026-12-17, mismo
día)**: el dueño pidió un acabado más limpio y profesional sobre lo recién
construido — sin tocar nada de la lógica/datos de arriba, solo diseño.
- **Tarjetas KPI sin degradado**: se crearon clases **propias**
  `.kpi-card`/`.kpi-verde`/`.kpi-rojo`/`.kpi-naranjo`/`.kpi-celeste`
  (fondo plano claro + texto/ícono oscuro, `text-decoration: none` para
  sacar el subrayado que traía el `<a>`) — **deliberadamente separadas**
  de `.act-*`/`.actividad-grid` (que son de "Mi actividad" del Home de
  vendedor): la primera versión de este rediseño sí las reusaba, pero
  tenían degradado — cambiarles el color ahí habría afectado al vendedor
  directamente. Con clases propias, el Home de vendedor queda 100%
  garantizado sin tocar (confirmado en el navegador, antes y después).
  Balance sigue cambiando a `.kpi-rojo` cuando es negativo.
- **Filtros generales, en una sola barra compacta** (`.filtros-home` con
  fondo/borde propio) — los botones Hoy/Semana/Mes/Año pasan a un control
  segmentado nuevo, `.periodo-filtro` (**no** `.tipo-btn`, que es
  compartido con el selector del propio gráfico de Evolución de ventas —
  el punto 3 del pedido decía explícitamente no tocar ese gráfico — y con
  el constructor de Ofertas).
- **Resumen financiero**: ahora **4 indicadores** (se agregó Balance,
  celeste si es positivo/rojo si es negativo, mismo criterio que la
  tarjeta KPI), barras más gruesas (20px), y **una fila sin barra**
  ("Sin movimiento", en vez de una barra de 0% sin sentido) cuando el
  valor es exactamente $0.
- **"Estado por negocio": se sacó la mini-gráfica de tendencia de cada
  tarjeta** (`.nr-card .spark`, la función `home_sparkline()` y el método
  `Home::ventasPorDiaYNegocio()` **se eliminaron por completo** — no solo
  se dejaron de usar: ya no hacía falta esa consulta extra, "optimizar las
  consultas" pedido en la ronda anterior). **En su lugar, un único
  gráfico de barras agrupadas** ("Comparativa entre negocios",
  `home_barras_comparativas()`, SVG servido desde PHP, sin JS ni
  librerías) que compara Ventas/Compras/Gastos/Balance de todos los
  negocios visibles a la vez — mismos colores que las tarjetas/el resumen,
  con su propia leyenda. Reusa los mismos datos que ya traía el
  Controlador (`$ventasNeg`/`$comprasNeg`/`$gastosNeg`): cero consultas
  nuevas para esta ronda.
- **Personal y asistencia / Requiere atención / Herramientas**: sin
  cambios de diseño ni de lógica, se conservan tal cual.
- Archivos tocados: `app/Controllers/HomeController.php` (se quitó el
  cálculo de `$sparkPorNeg`, se agregó `'balance'` a `$resumenBarras`, las
  clases de `$kpis` pasaron de `act-*` a `kpi-*`), `app/Models/Home.php`
  (se eliminó `ventasPorDiaYNegocio()`, ya sin uso), `app/views/home/index.php`
  (`home_sparkline()` → `home_barras_comparativas()`, markup de filtros/
  tarjetas/resumen financiero/estado por negocio actualizado),
  `assets/estilo.css` (clases `.kpi-*`/`.periodo-filtro`/
  `.grafico-comparativo*` nuevas; `.act-rojo`/`.act-azul` de la ronda
  anterior y `.nr-card .spark` se eliminaron por quedar sin uso).
- Probado en el navegador: las 4 tarjetas con fondo claro y sin subrayado;
  filtros en una sola barra con el período seleccionado bien diferenciado;
  Resumen financiero con Balance y "Sin movimiento" en Compras cuando
  corresponde; "Comparativa entre negocios" con los 2 negocios reales y
  sus 4 barras coloreadas; responsivo en escritorio y móvil (375px);
  **Home de vendedor confirmado una vez más sin ningún cambio**.
  `scripts/smoke.php` 76/76; `php -l` limpio en los 3 archivos PHP tocados.

**Home de administrador — tercera revisión, simplificación (2026-12-17,
mismo día)**: el dueño encontró la segunda revisión poco satisfactoria —
se simplifica el filtro y se vuelve al diseño anterior de las tarjetas.
- **Filtros generales eliminados por completo**: se sacaron el selector de
  negocio y los botones Hoy/Semana/Mes/Año (`.filtros-home`/`.periodo-filtro`,
  de la ronda anterior, **eliminados del CSS**, ya sin uso). En su lugar,
  un **único selector de año** (`?anio=`, año actual ± 1 — `$aniosDisponibles`,
  `range($anioActual-1, $anioActual+1)`), ubicado discreto arriba a la
  derecha del saludo (`.saludo-cab-anio`/`.selector-anio`, CSS nuevo chico),
  sin ocupar una sección propia. **El filtro por negocio desaparece sin
  reemplazo**: todas las secciones vuelven a mostrar siempre los negocios
  visibles completos. Nuevo método privado `rangoAnio(int $anio)`
  (reemplaza a `rangoPeriodo()`, eliminado): año en curso = "a la fecha de
  hoy" contra el mismo tramo del año anterior (mismo criterio "evitar
  porcentajes engañosos" de siempre); año ya cerrado (o uno futuro, sin
  datos todavía) = año completo contra año completo anterior.
  **"Evolución de ventas" no se tocó**: su propio selector interno
  (Semana/Mes/Año) sigue siendo siempre relativo a hoy, independiente del
  año elegido arriba — a propósito, tal como se pidió "mantener su diseño
  y funcionamiento actual" en la ronda anterior.
- **Tarjetas principales: vuelven a ser las de "antes"**: se revirtió la
  clase `.kpi-*` propia (fondo plano) de la segunda revisión y se volvió a
  reusar **tal cual** el componente `.act-card`/`.actividad-grid` que ya
  usa "Mi actividad" del Home de vendedor (degradado + ícono, el diseño
  "de siempre") — Ventas `.act-verde`, Compras `.act-naranjo`, Gastos
  **`.act-rojo`** (se re-agregó, la segunda revisión la había borrado junto
  con las `.kpi-*`) y Balance `.act-celeste` (`.act-rojo` si da negativo,
  mismo criterio ya validado antes). Se agregó `a.act-card { text-decoration:
  none; }` para sacar el subrayado de las tarjetas que son link, sin tocar
  la regla compartida `.act-card` en sí — inocuo para el vendedor, que
  nunca usa `<a>` para estas tarjetas, solo `<div>`.
  - **Bug real encontrado y corregido durante la implementación**: al
    re-agregar `.act-rojo`, un comentario CSS nuevo contenía literalmente
    `.act-*/.actividad-grid` en el texto — el `*/` de en medio cerraba el
    comentario antes de tiempo, dejando el resto como CSS suelto inválido
    y rompiendo el parseo de la regla `.act-rojo` que venía justo después
    (Gastos/Balance se veían sin color de fondo y con el texto en el azul
    de link por defecto del navegador). Corregido reescribiendo el
    comentario sin el `*/` literal en medio — confirmado en el navegador
    que las 4 tarjetas vuelven a verse con su degradado correcto.
- **"Comparativa entre negocios" eliminada por completo**: la función
  `home_barras_comparativas()`, el bloque que armaba `$grupos` en la vista,
  y las clases CSS `.grafico-comparativo-leyenda`/`.gcl-item`/`.gcl-punto`/
  `.grafico-comparativo`/`.barra-grupo-label` (todas exclusivas de esa
  sección) se borraron — nada quedó "apagado pero presente".
- **Sin cambios**: Evolución de ventas, Resumen financiero (sigue con los 4
  indicadores/barras gruesas/"Sin movimiento" de la ronda anterior), Estado
  por negocio (las tarjetas con tickets/ticket promedio, ya sin la mini-
  gráfica desde la ronda anterior), Personal y asistencia, Requiere
  atención y Herramientas — ninguno de estos bloques se tocó.
- Archivos tocados: `app/Controllers/HomeController.php` (filtro
  simplificado, `rangoPeriodo()` → `rangoAnio()`, clases `kpi-*` → `act-*`),
  `app/views/home/index.php` (se sacó `home_barras_comparativas()` y el
  bloque de filtros/comparativa, nuevo selector de año), `assets/estilo.css`
  (se sacaron `.kpi-*`/`.filtros-home`/`.periodo-filtro`/`.grafico-comparativo*`;
  se agregaron `.act-rojo`/`a.act-card`/`.saludo-cab-anio`/`.selector-anio`).
  `app/Models/Home.php` y `app/Models/Trabajador.php` no se tocaron en esta
  ronda (ninguna consulta nueva ni eliminada).
- Probado en el navegador: selector de año (2025/2026/2027) recalcula
  tarjetas/gráficos/Estado por negocio correctamente (2025 sin datos, todo
  en $0, panel de Resumen financiero oculto como corresponde); las 4
  tarjetas con degradado correcto y sin subrayado; sin "Comparativa entre
  negocios" en ninguna parte de la página; responsivo en escritorio y móvil
  (375px); **Home de vendedor confirmado sin ningún cambio**.
  `scripts/smoke.php` 76/76; `php -l` limpio en los 2 archivos PHP tocados.

**Rediseño de `pos.php` para Caja Express en celular, orientación vertical
(2026-12-19)**: la pantalla de Venta (`app/views/pos/index.php`, ver
«Arquitectura del POS») es una sola plantilla compartida por las 3 cajas
(Principal/Secundaria/Express — `CajaSesion.tipo`, expuesto a la vista como
`$esExpress`) y por cualquier tamaño de pantalla. El dueño pidió una versión
más compacta y cómoda para vender con una mano desde el celular, pero
**exclusivamente** cuando se dan a la vez dos condiciones: Caja Express
abierta Y el celular en vertical — nunca en Caja Principal/Secundaria, nunca
en horizontal, nunca en tablet/escritorio (que de todas formas casi siempre
superan los 700px de ancho).
- **Cómo se acota el alcance**: `<body>` ahora lleva también
  `data-caja="express"|"normal"` (un atributo nuevo, calculado con el mismo
  `$esExpress` que ya existía — cero lógica nueva de negocio) además de su
  `data-tema` de siempre. Todo el CSS nuevo vive en un único bloque
  `@media (max-width: 700px) and (orientation: portrait)` al final de la
  sección POS de `assets/estilo.css`, con cada regla prefijada
  `body[data-caja="express"].pos-body` — el `.pos-body` de más (la propia
  clase del `<body>`) no cambia a qué apunta el selector, solo le suma
  especificidad para que gane de forma predecible sobre las reglas por tema
  de `assets/pos-temas.css` (ver el hallazgo de Alta visibilidad más abajo).
  Fuera de esa combinación exacta de ancho+orientación+caja, ninguna regla
  nueva aplica y la pantalla se ve exactamente igual que antes.
- **Encabezado**: se ocultan `.pos-marca` ("Venta") y `.pos-cajero`
  ("Atiende: ...") — `.pos-identidad` (negocio/caja) ya se ocultaba en
  celular desde antes. Queda solo "Minimark" + "Opciones".
- **Campo de código**: la etiqueta de texto se esconde y su ícono de
  código de barras pasa a superponerse dentro del campo (un nuevo
  contenedor `.pos-cod-grupo` envuelve la etiqueta+el input — por fuera de
  esta combinación se comporta exactamente igual que antes, son los mismos
  dos elementos con el mismo `gap`). El placeholder se acorta a "Escanea o
  escribe el código" (nueva rama en el ternario ya existente de
  `$temaPos`, ahora también mirando `$esExpress` — ver también
  `aplicarTema()` en el JS, que hace lo mismo al cambiar de tema sin
  recargar la página).
- **Botón "Escanear con cámara" (`#btnEscanearCamara`)**: puramente visual
  a pedido explícito del dueño — sin permisos de cámara, sin librería,
  **sin ningún `addEventListener`** — un botón que no hace nada al
  presionarlo todavía, dejado identificado en el HTML para conectar la
  función real más adelante. Ícono nuevo `'camara'` en `lib/ui.php::icono()`.
- **Botón "Agregar producto"**: pasa a mostrar un ícono "+" (ícono nuevo
  `'agregar'`) y oculta la palabra "Enter" (ya no dice "Enter · Agregar
  producto"), centrado. El texto queda en un `<span id="btnAgregarTxt">`
  propio para que `aplicarTema()` (el JS que ya actualizaba este texto al
  cambiar de tema en vivo) pueda seguir haciéndolo sin destruir el ícono.
- **Atajos rápidos**: de la fila completa (Producto común/Buscar/Borrar/
  Consultar precios/Solicitar productos) solo quedan a la vista las 3
  primeras, en una grilla de 3 columnas sin el prefijo de tecla (`Ctrl+P`/
  `F10`/`Supr`, ocultos solo visualmente — el clic/atajo de teclado real no
  se tocó). "Consultar precios" y "Solicitar productos" (`#btnFV`/
  `#btnReposicion`) se ocultan y quedan accesibles desde el menú
  "Opciones": dos ítems nuevos (`.menu-item-express`, ocultos salvo en esta
  combinación) que solo **reenvían el clic** al botón real
  (`$('btnFV').click()`/`$('btnReposicion').click()`) — ninguna lógica
  duplicada, un solo punto de verdad para cada acción.
- **Tabla del carrito**: encabezados cortos (Producto/Precio/Cant./
  Subtotal — ya no "Código de barras"/"Descripción del producto"/"Precio
  venta", la columna de código ya se ocultaba en celular desde antes),
  anchos de columna 40/20/15/25%, nombres largos permiten salto de línea en
  vez de cortarse. Mensaje de carrito vacío simplificado ("Escanea o busca
  un producto para comenzar.", sin mencionar atajos de teclado). Ambos
  casos usan el mismo patrón: dos `<span>` (texto largo/corto) y CSS que
  muestra uno u otro — el texto original sigue intacto para cualquier otro
  caso.
- **Pie de página**: el contador de carrito pierde la palabra "Productos"
  (queda solo el número), "Cobrar" pierde el indicativo "F12", y "Total"
  usa `font-size: clamp(...)` para que un monto de 7+ cifras
  (ej. $1.250.000) siga cabiendo sin cortarse incluso a 320px de ancho —
  probado explícitamente con ese caso. `env(safe-area-inset-bottom)` en el
  padding inferior para no quedar tapado por los controles del navegador en
  celulares con gestos.
- **Hallazgo durante la implementación (conflicto con el tema Alta
  visibilidad)**: ese tema (`assets/pos-temas.css`) agranda letras/paddings
  en casi todos los mismos elementos que este rediseño achica, con
  selectores que en varios casos **empatan o superan** en especificidad a
  `body[data-caja="express"] .selector` a secas (ej. `.pos-tabla
  .c-num.c-imp` con dos clases, más específico que `.pos-tabla thead th`) —
  como `pos-temas.css` se carga después de `estilo.css`, ganaba el tema por
  orden de aparición en un empate. Se resolvió agregando `.pos-body` a
  todos los selectores nuevos (sube la especificidad sin cambiar a qué
  apuntan, porque el `<body>` ya tiene esa clase) y, para el único caso que
  seguía empatando (el encabezado "Subtotal", que hereda `.c-num.c-imp`),
  un `!important` puntual y comentado. Confirmado en el navegador que los 3
  temas (Clásico/Oscuro/Alta visibilidad) se ven bien en este modo, en vivo
  (cambio de tema sin recargar) y recargando la página.
- **Deliberadamente sin tocar**: Caja Principal/Secundaria (en cualquier
  tamaño), escritorio/tablet, celular en horizontal, la lógica de ventas/
  cobro/promociones, el service worker, la cola de ventas sin internet, los
  permisos de usuario. Probado: Caja Principal en celular vertical se ve
  igual que antes (con todos sus atajos de teclado a la vista); Caja
  Express en tablet (768px) y en celular horizontal (667×320) se ve igual
  que antes de este cambio.
- Archivos tocados: `app/views/pos/index.php` (atributo `data-caja`,
  `.pos-cod-grupo`, botón de cámara, ícono+span en "Agregar producto",
  textos cortos de tabla/carrito vacío, 2 ítems nuevos en "Opciones" +
  su reenvío de clic, `aplicarTema()` ajustado), `assets/estilo.css` (clases
  base ocultas por defecto + el bloque `@media` nuevo), `lib/ui.php`
  (íconos `'camara'`/`'agregar'`). Ningún archivo de `lib/pos.php`, ningún
  Modelo ni ninguna tabla de la base de datos.
- Probado en el navegador (ambiente local XAMPP) a 320/375/390/412/430px de
  ancho con Caja Express real: carrito vacío, un producto, varios productos,
  nombres largos (hasta 81 caracteres), monto alto ($1.250.000) sin
  desbordar, los 3 temas, cambio de orientación vertical→horizontal→vertical
  sin perder el carrito (se apoya en el respaldo local ya existente, no se
  tocó), menú "Opciones" con los 2 accesos nuevos funcionando, botón de
  cámara confirmado inerte (sin handler). `scripts/smoke.php` 76/76;
  `php -l` limpio en los 2 archivos PHP tocados.
- **Pendiente** (fuera del alcance de esta ronda, a propósito): conectar de
  verdad el botón de escanear con cámara (permisos de cámara, librería de
  lectura de código de barras) — el dueño pidió dejarlo solo preparado por
  ahora.

**Ajustes visuales de Caja Express en celular, segunda ronda (2026-12-19)**:
tres retoques finos al rediseño de arriba, a pedido del dueño tras ver el
resultado ("me gustó mucho"), para acercarlo más a la maqueta original. Mismo
alcance exacto que la ronda anterior (solo `body[data-caja="express"].pos-body`
dentro de `@media (max-width:700px) and (orientation:portrait)`): nada de esto
toca Caja Principal/Secundaria, escritorio/tablet ni celular en horizontal.
- **Íconos de color en los 3 atajos rápidos**: "Prod. común" (ícono `caja`,
  azul), "Buscar" (ícono `lupa`, azul) y "Borrar" (ícono `basurero`, rojo) —
  los tres ya existían en `lib/ui.php::icono()`, no se agregó ninguno nuevo.
  El color se aplica con dos clases chicas y genéricas (`.pos-tecla-ic-azul`/
  `.pos-tecla-ic-rojo`, `color: var(--azul)`/`var(--rojo)` — el SVG usa
  `stroke="currentColor"`, así que alcanza con el color de texto). Los
  textos largos "Producto común"/"Borrar art." se acortaron a "Prod.
  común"/"Borrar" **solo en este modo**: mismo patrón de dos `<span>`
  (`.pt-txt-larga`/`.pt-txt-corta`) que ya se usaba para la tabla y el
  carrito vacío — fuera de Caja Express celular, el botón sigue mostrando el
  texto completo de siempre. "Buscar" no cambia de texto, así que no
  necesitó los dos `<span>`.
- **Pie de cobro, proporciones ~24/32/40%** (carrito/Cobrar/Total, el dueño
  pidió ~30/40/30 pero aclaró que son orientativos): Cobrar se angostó y
  centra su texto; el carrito gana un poco de tamaño en su ícono y en el
  número (sin el texto "Productos", que ya se ocultaba); el recuadro de
  Total se ensanchó y su fuente subió a `clamp(16px, 5.8vw, 24px)` (antes
  `clamp(15px, 5.2vw, 21px)` sobre un `max-width:46vw` fijo). **Medido en el
  navegador, no solo calculado a ojo**: con un monto simulado de
  `$1.250.000` y un contador de 2 dígitos, se comparó el `scrollWidth`
  (ancho que el texto necesita) contra el `clientWidth` (ancho real
  disponible) de los 3 elementos a 320px — el primer reparto probado
  (26/34/40%) todavía cortaba el monto ("$1.250...."); con 24/32/40% más un
  padding más angosto en Cobrar (`14px 4px`, `font-size:17.5px`) los tres
  calzan exactamente (0 px de diferencia) a 320px, y con margen de sobra a
  375/390/430px.
- *(Indicador de catálogo reemplazado el 2026-12-29, ver «Indicadores del POS»;
  las clases `pec-*` ya no existen.)*
- **Barra de estado (pie inferior) a una sola fila, simplificada**: antes
  mostraba hasta 3 indicadores ("Listo para vender" / "Catálogo
  actualizado" / "Conectado"), y con el tema Alta visibilidad activo
  literalmente se partía en 2 filas a este ancho (`pos-temas.css` tiene
  `body[data-tema="alta_visibilidad"] .pos-estado { flex-wrap: wrap; }`
  dentro de su propio `@media (max-width:700px)` — mismo punto de quiebre
  que el de Caja Express). Ahora, en este modo: a la izquierda queda el
  punto + el mensaje dinámico de siempre (`#posEstadoTxt`, sin tocar su
  lógica); a la derecha, **solo el punto de color de conexión** (`#posSyncTxt`,
  el texto "Conectado"/"Sin conexión"/etc., se oculta con CSS, la lógica de
  `pintarEstadoSync()` no se tocó). El aviso de catálogo
  (`#avisoCatalogo`/`pintarEstadoCatalogo()`, con sus 4 estados internos
  `pec-sync`/`pec-error`/`pec-stale`/`pec-ok`) se oculta por completo
  **salvo que sea `pec-error` o `pec-stale`** (un error real de
  sincronización, o más de 10 minutos/offline sin poder verificar el
  catálogo) — la comprobación periódica contra el servidor sigue
  funcionando exactamente igual, solo cambia cuándo se le muestra algo al
  vendedor: en el día a día (`pec-ok`/`pec-sync`) no se ve nada a la
  derecha salvo el punto de conexión; si de verdad hay un problema, el
  aviso de catálogo reaparece. La regla que fuerza una sola fila
  (`flex-wrap: nowrap` con la especificidad `.pos-body` de siempre) le
  gana a la de Alta visibilidad sea cual sea el tema activo — confirmado
  cambiando a Alta visibilidad en vivo (Opciones → Temas) y recargando la
  página.
- Archivos tocados: `app/views/pos/index.php` (los 3 botones de atajos
  rápidos, con íconos y los `<span>` de texto corto) y `assets/estilo.css`
  (clases base nuevas `.pt-txt-corta`/`.pos-tecla-ic`/`.pos-tecla-ic-azul`/
  `.pos-tecla-ic-rojo` ocultas-por-defecto, y el bloque `@media` existente
  ampliado/reescrito para el pie y la barra de estado). `lib/ui.php` no se
  tocó (los 3 íconos usados ya existían). Ningún archivo de `lib/pos.php`,
  ningún Modelo ni ninguna tabla de la base de datos.
- Probado en el navegador (XAMPP local, Caja Express real, negocio "El
  Maitén"): 320/390/430px con un monto simulado de 7 cifras sin cortarse
  (medido con `scrollWidth`/`clientWidth`, no solo a ojo); los 3 temas
  (Clásico/Oscuro/Alta visibilidad) con la barra de estado en una sola fila
  en los tres; captura final con 2 productos reales en el carrito para
  comparar contra la maqueta. `scripts/smoke.php` 76/76; `php -l` limpio.

**Tercer ajuste — botón Cobrar más grande (2026-12-19)**: el dueño pidió
darle más protagonismo visual a "Cobrar" (de ~32% a ~45% de ancho, y 5% más
de alto), sin tocar color/tipografía/bordes ni ningún otro elemento. Subió
de 32% a **35%** de ancho (`flex-basis`) y su padding vertical de 14px a
15px (~+4%, la altura real pasó de 49px a 51px). No llegó al 45% pedido: se
midió en el navegador (`scrollWidth` vs `clientWidth` a 320px, el ancho más
angosto que se prueba) que ir más allá de 35% obligaba a angostar el
recuadro de Total por debajo de lo que necesita un monto de 7 cifras
($1.250.000) para no cortarse — una garantía ya probada en la ronda
anterior que no correspondía sacrificar sin que el dueño lo pidiera
explícitamente. El espacio para Cobrar salió achicando el "slack" sobrante que tenía Total
(de 44% a 41% de ancho, sin tocar su tamaño de letra ni su padding — sigue
sin cortarse), no el del carrito (se mantuvo en 24%, intacto). Confirmado sin cortes a
320/375/430px y sin cambios en Caja Principal/Secundaria ni escritorio.

**Escáner de código de barras por cámara en Caja Express celular (2026-12-19,
Etapas 1-6 completas — probado por el dueño en su celular real, funcionando)**:
primera versión funcional del botón
`#btnEscanearCamara` (hasta ahora puramente visual). Plan completo
aprobado por el dueño antes de tocar código; detalle de diseño y
alternativas descartadas vive en el plan de esa sesión, acá el resumen de
lo implementado y verificado.
- **No se partió de cero**: `app/views/catalogo/index.php` ("Consultar
  Catálogo") ya tenía un escáner híbrido `BarcodeDetector` nativo +
  `ZXing` de respaldo, probado en producción — se reutilizó el mismo
  patrón y la misma librería ya vendorizada (`assets/zxing.min.js`), sin
  agregar ninguna dependencia nueva. La diferencia: ahí la cámara se
  cierra apenas lee un código (una sola búsqueda); acá queda **abierta**
  para escanear varios productos seguidos durante una venta completa, lo
  que exigió diseñar de cero una lógica anti-duplicados (ver abajo) que
  Catálogo no necesita.
- **Formatos**: `ean_13`, `ean_8`, `upc_a`, `upc_e`, `code_128`, `itf` —
  medido contra el catálogo real (3.962 productos): 89% son EAN-13, el
  resto EAN-8/UPC-A y un puñado de códigos de 14 dígitos (GTIN-14/ITF,
  cajas/bultos) o alfanuméricos legados ya documentados aparte. Antes de
  usar `BarcodeDetector` se llama a `BarcodeDetector.getSupportedFormats()`
  y se cruza con esta lista — si el navegador no soporta ninguno, cae a
  ZXing en vez de crear un detector inútil. El código siempre se trata
  como texto (nunca se castea a número), preservando ceros iniciales.
- **Distribución en pantalla**: al abrir la cámara, el `<body>` gana la
  clase `scanner-activo` (además de `data-caja="express"` de siempre) —
  reorganiza la pantalla ocultando encabezado/barra de código/atajos/
  pestañas (`display:none`, puro CSS). El pie de cobro (contador/Cobrar/
  Total) y la barra de estado **no se tocan** — conservan su alto natural
  de siempre (`flex: 0 1 auto` implícito), así Cobrar nunca queda
  apretado. Cámara y tabla se reparten **todo lo que sobra** de ese alto
  en proporción **40:45** vía `flex-grow` (`#posScanner { flex: 40 1 0 }`,
  `.pos-main { flex: 45 1 0 }`) — **ajustado el 2026-12-19** tras la
  primera prueba real del dueño en su celular, donde un alto fijo en
  `dvh` (`flex: 0 0 45dvh`) dejaba la tabla casi tapada por la cámara: el
  reparto por `flex-grow` se recalcula solo contra el espacio realmente
  disponible del navegador en cada celular, en vez de asumir un alto fijo
  de viewport. Cerrar el escáner solo quita la clase: nada de HTML se
  mueve ni se recrea, la interfaz vuelve exacta. Recuadro guía con el
  exterior oscurecido (`box-shadow` de una sola regla) y recorte real del
  frame a esa zona (un `<canvas>` oculto, mismo porcentaje 78%×32% que
  dibuja el CSS) antes de pasarlo al detector nativo — más preciso que el
  video completo. **El último producto agregado/sumado siempre queda
  visible en la tabla sin scroll manual**: no fue necesario tocar JS para
  esto — `agregarLinea()` ya llamaba a `mostrarFilaSel()` (reutilizado tal
  cual del flujo manual/lector físico), así que una vez que la tabla tiene
  una altura razonable (el ajuste 40/45 de arriba) ese desplazamiento
  automático ya funciona solo.
- **Integración con el carrito, sin lógica duplicada**: la lectura
  confirmada hace `$('codigo').value = codigo; agregarPorCodigo()` — la
  misma función que ya usaba el lector físico y el tecleo manual, sin
  tocar `agregarLinea()`/`buscarLocal()`/precios/promociones/IVA.
  **Único cambio a código ya existente**: `agregarPorCodigo()` ahora
  **devuelve una Promise** con el resultado real (`{ok:true, producto}` o
  `{ok:false, motivo:...}`) en vez de no devolver nada — los dos usos de
  siempre (clic en "Agregar producto", Enter en el campo) no leen ese
  valor, así que no notan ninguna diferencia. `api()` ganó un parámetro
  opcional `señal` (`AbortSignal`) que reenvía a `fetch` — tampoco cambia
  nada para quien no lo pasa.
- **Anti-duplicados** (el punto más delicado, diseño propio — Catálogo no
  lo necesita): confirmar un código nuevo exige **2 lecturas consecutivas
  iguales**; una vez agregado queda "bloqueado" y se ignoran nuevas
  lecturas de ese mismo código **mientras siga viéndose**, liberándose
  recién cuando deja de coincidir **y además** pasaron ≥850ms reales sin
  verlo (`UMBRAL_AUSENCIA_MS`, ajustable, acordado en 700-1000ms) — cada
  vez que sigue viéndose el mismo código, ese reloj se reinicia, así que
  una pérdida de foco de un par de frames nunca libera el bloqueo por
  error. Un código **distinto** al bloqueado se confirma de inmediato
  (contador de candidato independiente) — nunca hay que esperar a que se
  libere el anterior. El `procesando` que evita doble-disparo mientras se
  agrega ya **no** es un timer fijo: se mantiene activo hasta que la
  propia Promise de `agregarPorCodigo()` resuelve de verdad.
- **Cancelar una búsqueda pendiente**: cada apertura de cámara crea un
  `AbortController` propio; cerrar el escáner (botón ×, Cobrar, "Caja",
  `visibilitychange`, `pagehide`, rotar a horizontal) lo aborta — cancela
  el `fetch` real, así es imposible que una respuesta tardía del servidor
  agregue algo al carrito después de cerrar la cámara o de ya estar
  cobrando. "Cobrar" además cierra el escáner **antes** de abrir su
  propio modal, para que nunca compitan por pantalla. Al cerrar también
  se limpia `#codigo` (si quedó a medias por una cancelación) para no
  dejarlo pegado al siguiente tecleo manual — bug encontrado y corregido
  durante las pruebas (ver abajo).
- **Mensajes de error en español**: los `DOMException` de `getUserMedia`
  llegan en inglés (`NotAllowedError`, `NotFoundError`, etc.) —
  `posScanMensajeError()` los traduce a mensajes claros ("Permiso de
  cámara denegado. Habilita el acceso a la cámara desde tu navegador.",
  "No se encontró ninguna cámara...", etc.).
- **Bug encontrado y corregido durante las pruebas**: una promesa interna
  de ZXing (`decodeFromVideoDevice`, que internamente pide la cámara)
  quedaba sin capturar si el permiso se denegaba — quedaba como "Uncaught
  (in promise)" en la consola en vez de mostrar el mensaje de error. Se
  corrigió devolviendo esa promesa para que llegue al mismo `.catch()`
  que ya maneja los demás errores.
- **Sonido de "producto no encontrado" — corregido (2026-12-19)**: el
  dueño reportó que, probando en su celular real, no escuchaba ningún
  pitido al escanear un código inexistente. Causa real: `posScanBeep()`
  creaba un `AudioContext` nuevo en cada pitido, desde dentro de un
  `.then()` de una Promise (no dentro del clic original del vendedor) —
  un navegador puede crear ese contexto ya "suspendido" si no detecta que
  viene de un gesto real, y entonces no suena nada. Se corrigió creando
  **un solo** `AudioContext` (`scanAudio`) dentro de `abrirScanner()`
  (ahí sí corre directo desde el `click`) y reutilizándolo para todos los
  pitidos de esa sesión de cámara (con `.resume()` defensivo si quedó
  suspendido), cerrándolo recién en `cerrarScanner()`. De paso, "no
  encontrado" pasó de un pitido grave largo a **dos pitidos cortos**
  (330Hz, 90ms, con 150ms de separación) — más fácil de distinguir del
  pitido agudo único de éxito (880Hz, sin cambios) sin mirar la pantalla.
  No se repite en bucle mientras el mismo código sigue en cámara: ya lo
  evitaba el bloqueo anti-duplicados existente (`dup.bloqueado`), no hizo
  falta ninguna lógica nueva para eso.
- **Archivos tocados**: `app/views/pos/index.php` (panel `#posScanner`,
  todo el bloque de JS del escáner, la adaptación mínima de
  `agregarPorCodigo()`/`api()`, y el `AudioContext` persistente de arriba)
  y `assets/estilo.css` (clases `.pos-scanner*` + la reorganización
  `scanner-activo` con el reparto 40/45 por `flex-grow`, mismo `@media` y
  prefijo `body[data-caja="express"].pos-body` de siempre). `lib/ui.php`
  no se tocó (los íconos de cámara/cerrar ya existían). `sw.js` tiene
  `zxing.min.js` en `ESTATICOS` (`VERSION = 'pos-v3'`). Nada de
  `lib/pos.php`, ningún Modelo ni ninguna tabla.
- **Probado hasta ahora** (sin cámara física real disponible en el
  ambiente de desarrollo — XAMPP local sin dispositivo; eso queda para la
  prueba final con el celular del dueño vía `adb reverse`, ver el plan):
  selección híbrida real confirmada (en el navegador de prueba no hay
  `BarcodeDetector`, cayó correctamente a ZXing, que cargó y pidió cámara
  de verdad); permiso denegado mostró el mensaje en español esperado sin
  errores sueltos en consola; la máquina anti-duplicados se probó
  **simulando la secuencia de lecturas por código** (un gancho de prueba
  temporal, ya retirado del archivo) contra el carrito **real** de una
  Caja Express abierta, con **productos reales del catálogo** (Pepsodent,
  Casata, Pegamento, Jabón Le Sancy): código nuevo confirma recién al
  segundo acierto; sostenerlo ~1s seguido agrega una sola unidad; retirarlo
  (≥850ms de ausencia) y volver a presentarlo agrega una segunda unidad;
  un código distinto se agrega de inmediato sin esperar; una pérdida de
  foco momentánea (360ms, bajo el umbral) no duplica ni libera el bloqueo;
  un código inexistente marca el recuadro en rojo sin tocar el carrito ni
  repetir el mensaje en bucle; cerrar la cámara a mitad de una búsqueda al
  servidor canceló la petición de verdad (carrito sin cambios, estado
  limpio); Cobrar cierra el escáner antes de abrir su modal. Ingreso
  manual y lector físico (Enter) confirmados funcionando exactamente
  igual que siempre. `scripts/smoke.php` 76/76; `php -l` limpio.
- **Probado con celular real (2026-12-19)**: instalado en app.minimark.cl,
  el dueño hizo varias ventas de prueba reales desde su celular — el
  reconocimiento de códigos de barras por cámara funciona. De esa misma
  prueba salieron tres ajustes (reparto 40/45 de pantalla, el pitido de
  "no encontrado" y el teclado virtual de abajo), pendientes de que el
  dueño confirme en su celular que quedaron bien.
- **Teclado virtual no deseado al abrir Caja Express (2026-12-19)**: el
  campo de código (`#codigo`) necesita el foco SIEMPRE (así el lector
  físico USB/Bluetooth "teclea" ahí sin que la vendedora toque nada), pero
  tenía `autofocus` nativo, y en el celular eso abría el teclado en
  pantalla y tapaba media venta. Se sacó el `autofocus` del `<input>` y se
  armó un control dinámico con **`inputmode="none"`** (nunca `readonly`/
  `disabled`, que sí habrían roto el lector físico):
  - `esExpressMovilVertical()` — mismo criterio que toda regla CSS de esta
    pantalla: `data-caja="express"` + `matchMedia('(max-width:700px) and
    (orientation:portrait)')`. Fuera de ese caso (escritorio, Caja
    Principal/Secundaria, horizontal) nada de esto se activa — el campo
    se enfoca exactamente igual que con el `autofocus` de siempre.
  - `focoCodigoSinTeclado()` — pone `inputmode="none"` (solo si aplica el
    caso de arriba) y enfoca. Reemplaza los 3 lugares que ya hacían
    `$('codigo').focus()` a secas (`cerrarModal()` — cubre cerrar
    cualquier modal, incluida la búsqueda ambigua y el fin de una venta;
    el clic genérico en cualquier parte de la pantalla que no sea un
    control; `desbloquear()` del cerrojo de PIN) y se agregó donde
    todavía faltaba: el foco inicial de la página (en vez del `autofocus`
    retirado) y al cerrar el escáner de cámara (`cerrarScanner()` — el
    campo queda sin foco mientras la cámara está abierta porque
    `.pos-barra` se oculta con `display:none`).
  - `focoCodigoConTeclado()` — la vendedora tocó el campo a propósito
    (`touchstart`/`mousedown` en `#codigo`): recién ahí se quita
    `inputmode`, y como cambiar el atributo solo no siempre reabre el
    teclado si el campo ya tenía el foco, se repite el foco (`blur()` +
    `focus()`) dentro del mismo toque para forzarlo. Solo actúa si el
    campo estaba en `inputmode="none"` (si no, no hace nada) — así
    también se "autocorrige" solo si cambia de orientación con el
    atributo puesto.
  - Probado en el navegador (simulando `touchstart`/clic, sin celular
    real): a 375px con Caja Express, el campo arranca enfocado con
    `inputmode="none"`; tocar el campo lo quita; un clic en cualquier otra
    parte de la pantalla lo vuelve a poner; cerrar el escáner de cámara
    deja el campo enfocado con `inputmode="none"` otra vez. A 1024px
    (escritorio) el campo se enfoca igual que siempre, sin tocar
    `inputmode` en ningún momento. `scripts/smoke.php` 76/76; `php -l`
    limpio.
- **Modificar cantidad por ventana emergente, Caja Express celular vertical
  (2026-12-19)**: tocar una fila del carrito abre `#modalCantidad` (reusa el
  marco genérico `.pos-modal`/`.pos-modal-fondo`/`abrirModal()`/
  `cerrarModal()` de siempre, ya compatible con los 3 temas — cero CSS de
  color nuevo, solo las clases `.mc-*` del selector de cantidad). Fuera de
  ese caso (escritorio, Caja Principal/Secundaria) tocar una fila sigue
  haciendo exactamente lo de siempre (solo la selecciona) — mismo guard
  `esExpressMovilVertical()` que ya usa el campo de código.
  - **Borrador, no edición en vivo del carrito**: el modal opera sobre
    `cantidadModalValor` (una variable aparte) y solo llama a `promoDeLinea()`
    para mostrar el subtotal en vivo — `carrito[i].cantidad` **no cambia**
    hasta tocar "Confirmar". Así "Cancelar" no tiene que revertir nada: el
    carrito de fondo simplemente nunca se tocó (se probó en el navegador:
    subir a 4 con los botones y cancelar deja la fila en 1, intacta).
  - **(−)/(+)**: siempre ±1 (`cantidadModalPaso()`), la misma regla de
    siempre (igual que la tecla `+`/`−` de escritorio, `cambiarCantidad()`,
    que no se tocó); se bloquean si el resultado sería ≤0. Tocar el número
    (`#mcCantidad`, `inputmode="decimal"`) lo selecciona completo
    (`focus` → `.select()`) y acepta cualquier decimal escrito a mano
    (`numCantidad()`, propio — a diferencia de `num()` que ya existe, acá el
    punto SIEMPRE es decimal, nunca separador de miles, porque una cantidad
    nunca lleva miles) — así se mantienen las reglas de siempre para
    productos por kilo (cantidades decimales arbitrarias) sin inventar una
    granularidad nueva para los botones.
  - **Validación**: `numCantidad()` rechaza negativos, cero y texto no
    numérico — el error se muestra en el propio modal (`#mcErr`, mismo
    patrón `.pos-modal-err` que ya usan los demás) sin cerrarlo ni tocar el
    carrito. Probado: escribir "0" y Confirmar lo bloquea con el mensaje,
    deja el carrito como estaba.
  - **Confirmar reusa `pintarCarrito()`** (la misma función de siempre) para
    recalcular promociones/subtotal/total — cero lógica de precios
    duplicada. El teclado numérico **no se abre solo** al abrir el modal
    (`abrirModal('modalCantidad')` sin el parámetro `foco`), solo al tocar
    el número a propósito — mismo criterio que el campo de código de arriba.
  - **Escáner de cámara**: si estaba activo al abrir el modal, se pausa el
    reconocimiento (`scanPausado`, chequeado al principio de `posScanTick()`)
    para que una lectura confirmada no agregue un producto mientras la
    vendedora corrige la cantidad de otro — se reanuda solo al cerrar el
    modal (`cerrarModal()`), sea por Confirmar o Cancelar. La cámara en sí
    sigue encendida (no se detiene el stream), solo se ignoran sus lecturas
    mientras tanto.
  - Probado en el navegador a 375px (sin celular real): abrir el modal al
    tocar la fila, +/+/+ sube la cantidad y el subtotal del modal en vivo
    sin tocar el total del carrito de fondo; cancelar deja todo igual;
    escribir "2.5" a mano y Confirmar actualiza carrito/total reales a
    2,5×$3.000=$7.500; "0" rechazado con el error en el modal, sin tocar el
    carrito. A 1024px (escritorio) tocar la fila solo la selecciona, sin
    abrir ningún modal. `scripts/smoke.php` 76/76; `php -l` limpio.
- **Botones de acciones rápidas ilegibles en tema oscuro, Caja Express
  celular (2026-12-19)**: "Prod. común"/"Buscar"/"Borrar" se veían con
  fondo blanco y texto casi blanco (ver captura del dueño). **Causa real,
  encontrada revisando las reglas en conflicto** (no un simple "faltaba
  CSS"): `body[data-caja="express"].pos-body .pos-tecla` (`assets/
  estilo.css`, pensada para Clásico/Alta visibilidad) y
  `body[data-tema="oscuro"] .pos-tecla` (`assets/pos-temas.css`): la de
  `estilo.css` junta `data-caja="express"` + `.pos-body` (especificidad
  0,3,1) y le gana de punta a punta a la de oscuro, que solo tiene
  `data-tema="oscuro"` (especificidad 0,2,1) — nunca fue un empate, la de
  oscuro simplemente tenía menos peso. Corregido en el origen: nueva regla
  en `pos-temas.css`, scoped igual que la de
  `estilo.css` (`@media (max-width:700px) and (orientation:portrait)`)
  pero con **un selector más específico a propósito**
  (`body[data-tema="oscuro"][data-caja="express"].pos-body .pos-tecla`,
  junta `data-tema` y `data-caja` para superar con margen a la de
  `estilo.css`) — gana sin ambigüedad, sin tocar la regla de `estilo.css`
  que sigue sirviendo a Clásico/Alta visibilidad tal cual. Fondo
  `var(--pos-surface-2)` (el mismo gris oscuro que ya usa el resto del
  tema para paneles), texto `var(--pos-texto)` (blanco), borde
  `var(--pos-borde)` (el mismo gris sutil que ya usa `.pos-tecla` de
  escritorio en oscuro), hover/press con `var(--pos-surface-3)` (mismo
  patrón que la versión de escritorio). Los íconos de "Prod. común"/
  "Buscar" pasan a `var(--pos-azul)` y el de "Borrar" a `var(--pos-rojo)`
  — los tonos "claros" que ya usa el resto del tema oscuro, en vez de los
  `--azul`/`--rojo` del tema claro que usan esas mismas clases
  (`.pos-tecla-ic-azul`/`.pos-tecla-ic-rojo`) en cualquier otro caso.
  Probado en el navegador a 375px:
  Oscuro con los 3 botones legibles (fondo gris oscuro, texto blanco,
  íconos azul/rojo claros); Alta visibilidad y Clásico sin ningún cambio
  visual. `scripts/smoke.php` 76/76; `php -l` limpio.
- **Aro de foco recortado en "Cobrar" (2026-12-25)**: el dueño reportó que
  el borde azul de "Pagó con" se veía cortado en los extremos laterales al
  enfocarlo. **Causa raíz, confirmada midiendo el DOM** (no un simple
  "falta espacio"): `#cobrarDinamico` (`.cobrar-dinamico`, el panel que
  cambia según la forma de pago elegida) tiene `overflow: auto` para su
  propio scroll vertical, y sus campos (`#pagoCon`, los de "Mixto", el
  `<select>` de Fiado) llegan exactamente hasta su borde izquierdo/derecho,
  sin ningún margen propio. El aro de foco de accesibilidad de los 3 temas
  (`body[data-tema] :focus-visible { outline: ...; outline-offset: 1px; }`,
  `assets/pos-temas.css`) se pinta por fuera del borde del campo — sin
  espacio donde hacerlo, el propio `overflow: auto` de `.cobrar-dinamico`
  lo recorta ahí mismo. Afecta solo a este panel: el resto de los modales
  del POS (Producto común, Movimiento de efectivo, Buscar, Dejar
  pendiente, Anular venta, Ventas del día, Consultar precios) tienen sus
  campos directamente dentro del padding de 22px de `.pos-modal`, con
  espacio de sobra antes de cualquier borde que recorte.
  **Corrección (una sola regla, compartida por las 3 cajas y los 3
  temas)**: `.cobrar-dinamico` gana 6px de respiro a cada lado con el
  truco margen negativo + padding que se cancelan entre sí
  (`margin: 10px -6px 0; padding: 10px 6px 0;`) — el ancho visible de los
  campos no cambia ni un píxel (confirmado midiendo `getBoundingClientRect`
  antes/después), solo se corre 6px hacia afuera el límite donde este
  panel empieza a recortar; cabe de sobra dentro del padding de 22px del
  modal (`.pos-modal-cobrar` hereda el mismo padding, con su propio
  `overflow: hidden` bastante más lejos). Probado en el navegador
  (enfocando por teclado, no con clic, para que se active el aro de
  `:focus-visible` real) en los 3 temas y en Caja Express móvil (375px):
  `#pagoCon`, los dos campos de "Mixto" y el `<select>` de Fiado quedan
  con el aro completo, sin ningún otro cambio visual.

**Revisión de seguridad/rendimiento previa a producción (Etapa 4,
2026-12-20)**: auditoría completa (autenticación, integridad de ventas,
rendimiento, caché/offline, respaldos) antes de armar el ZIP definitivo —
ver `docs/DESPLIEGUE.md` para el checklist de respaldos. De ahí salieron
estos cambios:

- **Identificador de instalación** (`configuracion.instalacion_id`, un UUID):
  se genera solo, una única vez (`App\Models\Configuracion::instalacionId()`,
  INSERT/UPDATE idempotente — nunca se regenera si ya existe), y viaja al
  navegador en cada carga de `pos.php` y en cada respuesta de
  `pos_api.php?accion=catalogo` (constante JS `INSTALACION_ID`). El
  navegador lo compara contra el que ya tenía guardado en su copia local del
  catálogo (`compararInstalacion()`, usa el almacén `meta` de IndexedDB que
  ya existía): si detecta una instalación distinta (ej. un celular que
  probó contra `app.minimark.cl` antes de la instalación definitiva, u otra
  base de datos restaurada), **vacía el catálogo local y la firma
  guardada** — fuerza una bajada completa fresca en la próxima
  comprobación, sin mezclar nunca datos de dos instalaciones.
- **Atribución de ventas offline, nunca en silencio** (`PosApiController`,
  acción `cobrar`): una venta encolada sin internet ahora viaja con
  `instalacion_id`/`negocio_id`/`usuario_id`/`caja_sesion_id`/`creado_en`
  además del `uuid` de siempre (campos opcionales: un navegador que no los
  mande sigue funcionando exactamente igual que antes). Si esos datos
  coinciden con la sesión HTTP que está sincronizando ahora mismo, se
  registra normal — cubre tanto una venta en línea reciente como el caso
  común de una venta offline que logra subir antes de que nada cambie. Si
  **no coinciden** (otra persona abrió su propia caja en el mismo celular
  antes de que la venta vieja lograra subir, la caja original ya se cerró,
  o el dato es de otra instalación), **nunca se reasigna en silencio a
  quien esté sincronizando**: se revalida la identidad ORIGINAL (que el
  usuario exista, que esa caja sea de verdad suya, que siga con acceso al
  negocio, y que la caja original siga abierta) y, si todo es coherente, se
  registra con esa identidad original; si no, la venta completa (con su
  `payload` entero, nada se pierde) queda guardada en la tabla nueva
  **`ventas_revision`** (idempotente por `uuid`) y se deja un rastro en
  Auditoría (`venta_pendiente_revision`) para que un administrador la
  revise. El navegador recibe `{ok:true, revision:true}` (no es un error:
  la venta ya quedó a salvo) y lo distingue de una subida normal con un
  aviso aparte ("no se pudo atribuir automáticamente... quedó para revisión
  administrativa"), sin dejar de sacarla de su cola local.
- **Concurrencia venta↔cierre de caja** (`registrar_venta()` en
  `lib/pos.php`): ahora toma `SELECT ... FOR UPDATE` sobre la fila de
  `caja_sesiones` **dentro de su propia transacción**, igual que ya hacía
  `cerrar_caja()` — antes era la única función de escritura de ventas que
  no lo hacía. Si la caja ya se cerró (ej. un admin cerrándola justo
  mientras alguien cobraba), la venta se rechaza con un mensaje claro en
  vez de quedar insertada en una sesión cuyo corte ya se generó. La fecha
  de la venta (`ventas.fecha`) respeta la hora ORIGINAL cuando viene de una
  sincronización tardía (parámetro nuevo `$fechaOriginal`, validado: nunca
  en el futuro) — `creado_en` (aparte, ya existía) sigue siendo la hora
  real de inserción en la base, para auditoría.
- **`firma_catalogo()` ahora SÍ detecta cambios de proveedor** (antes solo
  miraba `productos`): se agregaron `proveedores.actualizado_en` y
  `producto_proveedor.actualizado_en` (ambas `ON UPDATE CURRENT_TIMESTAMP`,
  se actualizan solas con cualquier cambio de la fila — asignar/quitar un
  proveedor, cambiar cuál es el principal, renombrar un proveedor), y la
  firma ahora combina productos + ambas tablas. Antes, cambiar el
  proveedor principal de un producto no refrescaba el catálogo ya
  descargado en los celulares, afectando "Ventas por proveedor".
- **`migrar.php` protegido** (antes: cualquier GET con sesión de admin ya
  abierta lo ejecutaba al toque, sin confirmar ni CSRF): ahora un GET
  muestra una pantalla de confirmación (sigue exigiendo admin) y la
  migración real solo corre por POST con token CSRF válido. Sigue siendo
  idempotente, sin cambios en esa parte. De paso pasó a cargar
  `app/bootstrap.php` en vez de solo `lib/auth.php` directo (necesario para
  `App\Core\Session`/`campo_csrf()` y el autoload de `App\Models\*`).
- **Tabla nueva `ventas_revision`**: `uuid` único (mismo criterio
  idempotente que `ventas`), guarda negocio/usuario/caja/instalación
  *reclamados* (pueden no coincidir entre sí, por eso son columnas NULL-ables
  con `ON DELETE SET NULL`), el motivo, el `payload` completo en JSON, y
  cuándo/quién la resolvió. **Gestión desde Auditoría agregada el
  2026-12-20** — ver "Gestión de ventas pendientes de revisión" más abajo.
- **Correcciones menores**: `Producto::ventasSubquery()` (columna "unidades
  vendidas" del listado de Productos) ahora descuenta artículos devueltos
  (`devuelto_en IS NULL`), igual criterio que "Ventas por categoría/por
  proveedor"; se quitó la constante `RUTA_PUBLICA` de `app/bootstrap.php`
  (apuntaba a una carpeta `public/` que ya no existe desde 2026-12-03 y
  nadie la usaba); se corrigió un comentario en `lib/db.php` que todavía
  mencionaba `api/facturas.php` (retirado 2026-12-10).
- **Bug real encontrado de paso, ya corregido**: el aviso "Tienes N
  venta(s) sin subir..." antes de ir a Caja/Salir llevaba **años sin
  dispararse nunca** — su `querySelectorAll('a.pos-btn-top')` buscaba una
  clase que ningún enlace real tiene (los botones son `#btnIrCaja`/
  `#btnSalir`, clase `menu-item`). Corregido apuntando a los ids reales,
  registrado **antes** que los demás listeners de esos mismos botones
  (aparcar el carrito, guardar Reposición, cerrar el escáner) y con
  `stopImmediatePropagation()` para que de verdad corte la navegación en
  vez de solo avisar mientras otro listener la deja pasar igual.
- **Respaldo**: ver `docs/DESPLIEGUE.md`, sección "Respaldo y recuperación
  segura" (checklist de las 4 cosas que hay que poder recuperar: BD,
  facturas en PDF, fotos de precios FV y `config.php` — las dos últimas sin
  ningún mecanismo automático todavía, documentado qué falta).
- **Archivos tocados**: `lib/esquema.sql`/`migrar.php` (columnas/tabla
  nuevas); `lib/pos.php` (`registrar_venta()`, `firma_catalogo()`);
  `app/Models/Configuracion.php` (`instalacionId()`); `app/Models/Venta.php`
  (`registrarParaRevision()`, parámetro nuevo en `registrar()`);
  `app/Models/Producto.php` (`ventasSubquery()`);
  `app/Controllers/PosApiController.php` (acción `cobrar`, acción
  `catalogo`); `app/Controllers/PosController.php` (pasa `instalacionId` a
  la vista); `app/views/pos/index.php` (constante `INSTALACION_ID`, payload
  de `cobrar()`, `compararInstalacion()`, mensajes de `sincronizarCola()`,
  el aviso de ventas pendientes corregido); `app/bootstrap.php`/`lib/db.php`
  (limpieza); `migrar.php` (pantalla de confirmación + CSRF).
- **Probado**: migración aplicada contra la base local; el candado rechazó
  de verdad una venta de prueba apuntada a una caja ya cerrada;
  `ventas_revision` confirmada idempotente (2 intentos con el mismo uuid =
  1 fila) y su registro en Auditoría verificado; `firma_catalogo()`
  verificada que cambia al marcar otro proveedor como principal (antes no
  cambiaba); `PosController::index()` invocado directo (sesión simulada,
  sin pasar por el navegador) para confirmar que `INSTALACION_ID` se
  renderiza bien y sin ningún aviso de PHP visible; el bloque de JavaScript
  completo de `pos/index.php` verificado sintácticamente válido con
  `node --check`. `php -l` limpio en los 9 archivos PHP tocados;
  `scripts/smoke.php` 76/76. Respaldo completo previo en `_respaldos_web/`
  (fuera de `web/`).

### Gestión de ventas pendientes de revisión (2026-12-20)

> **Ampliado el 2026-12-29**: ahora se puede reintentar el registro. Ver
> «Protección de las ventas pendientes».

Primera versión para consultar y administrar las filas de `ventas_revision`
directamente desde el sistema (antes solo se podían mirar en la base de
datos). **Exclusivamente de consulta/descarte** — no regulariza (no crea una
venta real, no modifica ventas/cajas/inventario/fiados ya registrados, no
reabre una caja cerrada, no borra filas físicamente): la regularización
queda para una etapa posterior, a propósito.

- **Dos pestañas dentro de Auditoría** (`configuracion_auditoria.php?tab=...`,
  mismo Controlador/Vista de siempre — `ConfiguracionController::auditoria()`
  branchea por `$tab`, `app/views/configuracion/auditoria.php` muestra una u
  otra sección): "Registro de actividad" (la de siempre, sin cambios de
  lógica) y "Ventas pendientes de revisión" (nueva). Ambas exigen
  `exigirPermiso('configuracion')` (solo admin), sin cambios.
- **`App\Models\VentaRevision`** (nuevo): `contarPendientes()` (para el
  contador rojo), `listado()`/`contarListado()` (filtros negocio/estado/fecha,
  pendientes primero y luego más recientes), `porId()`, `descartar()` — el
  único método que escribe, y solo sobre esta tabla (`UPDATE ... WHERE id = ?
  AND estado = 'pendiente'`: si ya no estaba pendiente, no hace nada y
  devuelve `false` — así no se puede descartar dos veces ni, si en el futuro
  se agrega algo que reintente el POST, reactivar una fila ya resuelta).
- **Columnas nuevas en `ventas_revision`** (idempotente en `migrar.php` +
  reflejadas en `lib/esquema.sql`, la tabla ya existía desde Etapa 4):
  `estado VARCHAR(20) DEFAULT 'pendiente'` (`pendiente`|`descartada` — las
  únicas dos por ahora; una venta legítima que necesite regularizarse se
  queda "pendiente" hasta que esa funcionalidad exista),
  `motivo_descarte VARCHAR(255) NULL`, `observaciones TEXT NULL`, más el
  índice `idx_vrevision_estado`.
- **Listado**: columnas Fecha y hora original (leída del `payload` JSON —
  `creado_en` que mandó el cliente al vender; si faltara, se muestra la de
  recepción del servidor marcada con un asterisco), Negocio, Vendedor, Caja,
  Monto total (recalculado del propio `payload` — suma de `pagos` o, si no
  hay, de `items`), Motivo, Estado y Acciones. Filtros por negocio/estado/
  fecha; pendientes primero, luego más recientes.
- **"Ver detalle"**: reutiliza el mismo mecanismo sin JS propio que ya usaba
  "Registro de actividad" (`<template>` + `.btn-ver-corte[data-detalle]` +
  el modal compartido `#modalDetalleAud`) — muestra fecha original/de
  recepción, negocio, vendedor y caja originales, UUID, motivo, productos
  (nombre/cantidad/precio/descuento) y medios de pago, **todo leído tal cual
  del `payload` guardado**, nunca recalculado contra el catálogo actual.
- **"Descartar"**: enlace `?descartar=ID` que precarga un modal (mismo
  patrón sin JS que `?editar_rep=ID` en `proveedores/ficha.php`) con un
  `<select>` de motivos sugeridos (Venta duplicada/Venta de prueba/
  Instalación anterior/Error de registro/Otro, con un campo "Especificar"
  que aparece solo con "Otro") + observaciones libres, obligatorio elegir
  motivo. El POST exige CSRF, valida que el motivo no esté vacío, y llama
  `VentaRevision::descartar()` + `registrar_auditoria()` (módulo `ventas`,
  acción `descartar_venta_revision`) — la fila queda en la base de datos
  (nunca se borra), visible para siempre en el listado con estado
  "Descartada" y su motivo/observaciones/admin responsable/fecha.
- **Contador rojo**: `VentaRevision::contarPendientes()` se calcula **una
  sola vez al renderizar el menú** (`lib/ui.php`, junto al ítem
  "Configuración" — es el único ítem real del sidebar para llegar a
  Auditoría, que vive como pestaña dentro de ese módulo) y junto al nombre
  de la pestaña — **sin ningún sondeo periódico** (a diferencia del badge de
  Reposición, que sí tiene JS de polling porque ahí hace falta tiempo real;
  acá no). Se oculta solo si el conteo es 0.
- **`migrar.php`**: el mensaje de la pantalla de confirmación (agregada en
  Etapa 4) decía "No borra ni altera ningún dato existente" — texto
  corregido a algo más preciso: explica que aplica actualizaciones
  pendientes de la base de datos y recomienda respaldar antes de continuar.
  No se tocó la lógica de la migración.
- **Archivos tocados**: `lib/esquema.sql`/`migrar.php` (columnas nuevas +
  mensaje corregido); `app/Models/VentaRevision.php` (nuevo);
  `app/Controllers/ConfiguracionController.php` (`auditoria()` extendido);
  `app/views/configuracion/auditoria.php` (pestañas + tabla + modales);
  `lib/ui.php` (contador en el menú); `assets/estilo.css` (`.aud-tabs`).
- **Probado**: migración aplicada contra la base local; render de las dos
  pestañas sin avisos de PHP (`PosController`-style, sesión de admin
  simulada sin navegador); "Ver detalle" y el modal de "Descartar" probados
  con una fila real insertada a propósito; el flujo POST completo
  (CSRF + motivo "Otro" + observaciones) probado de punta a punta contra la
  base local, confirmando el `UPDATE`, el registro en `auditoria` y que un
  segundo intento de descarte sobre la misma fila queda bloqueado; un token
  CSRF inválido y un motivo vacío confirmados sin tocar la base de datos; el
  contador del menú confirmado visible con una fila pendiente real. Todas
  las filas de prueba se eliminaron al terminar. `php -l` limpio en los 5
  archivos PHP tocados; `scripts/smoke.php` 76/76 (incluye
  `configuracion_auditoria.php` logueado como admin).

## Instalador web (`instalar.php`, 2026-12-21)

Asistente de 5 pasos (estilo WordPress) para distribuir el sistema como un
ZIP reutilizable en instalaciones nuevas, sin tocar manualmente la base de
datos. Fuera del Router (igual que `migrar.php`): se sirve directo, sin
sesión de admin previa (todavía no existe ninguno). Toda la lógica vive en
`lib/instalador.php` (funciones puras, sin depender de `config.php`); la
vista/controlador en `instalar.php`.

- **Bloqueo permanente**: si `config.php` existe (con o sin un `instalado_en`
  reconocible -- nunca se inspecciona su contenido) O existe el marcador
  independiente `instalador-<prefijo>.completado`, el instalador se niega a
  correr desde el primer byte, antes incluso de pedir la clave.
- **Clave privada de instalación**: se genera una sola vez (nunca se
  regenera ni se muestra en pantalla/navegador) en un archivo de texto
  plano, **un nivel arriba de la raíz web** cuando ese nivel es escribible
  (ej. `/home/usuario/` en cPanel, fuera del directorio público -- se lee
  por el Administrador de archivos), con *fallback* automático a
  `web/_privado/` (bloqueada por su propio `.htaccess`, mismo patrón que
  `documentos/`) si no lo es (ej. XAMPP local). Los nombres de archivo
  llevan un prefijo único por instalación
  (`instalador-<carpeta>-<hash>.clave/.estado.json/.completado/.lock`)
  para que dos sitios de este sistema en la misma cuenta de hosting (ej.
  `admin.minimark.cl` y `app.minimark.cl`, que ya conviven) nunca compartan
  clave ni estado aunque su "un nivel arriba" resulte ser la misma carpeta.
  5 intentos fallidos bloquean 15 minutos (contador + bloqueo en
  `instalador-*.estado.json`, nunca credenciales). Se invalida (se borra)
  recién al completar la instalación con éxito.
- **Recuperación ante interrupciones, sin depender solo de transacciones ni
  de `IF NOT EXISTS`**: antes de tocar nada, `instalador_estado_bd()`
  diagnostica la base elegida vía una tabla marcadora propia
  `_instalador_estado` (creada al empezar, con `completado_en` que se llena
  recién al terminar, y se borra sola al final) -- nunca se infiere el
  estado solo a partir de si ya existen tablas de negocio:
  - vacía -> instalación nueva normal.
  - con `_instalador_estado` y `completado_en` nulo -> instalación propia
    interrumpida: se **reanuda**, reutilizando (nunca duplicando) el
    negocio ya creado (busca por `slug`) y el admin ya creado (busca por
    `email`, y le actualiza el hash de contraseña por si la reanudación
    trae una clave distinta a la del intento anterior).
  - con tablas propias y sin el marcador (o con `completado_en` ya
    puesto) -> instalación completa de este sistema: **se rechaza**, nunca
    se borra ni se sobrescribe nada.
  - con tablas que no son de este sistema -> **se rechaza** ("usada por
    otro sistema").
  - **Hallazgo real durante las pruebas**: las ~10 sentencias
    `ALTER TABLE ... ADD CONSTRAINT` del final de `lib/esquema.sql` (ver su
    comentario inicial) NO son `IF NOT EXISTS` -- al reanudar una
    instalación que ya las tenía aplicadas, fallaban con "ya existe"
    (errno 121) y abortaban toda la reanudación. `instalador_ejecutar_esquema()`
    ahora atrapa específicamente ese error solo para sentencias
    `ALTER TABLE ... ADD CONSTRAINT` y lo ignora (cualquier otro error sí
    se propaga) -- es la razón concreta por la que el diseño no podía
    apoyarse únicamente en `IF NOT EXISTS`.
  - `config.php` se escribe de forma **atómica** (archivo temporal +
    `rename()`) y recién al final, después de que el negocio y el admin ya
    quedaron confirmados en una transacción -- si la escritura falla
    (permisos), la base de datos no queda a medias y un reintento no
    duplica nada.
  - **Dos instalaciones a la vez**: `instalador_tomar_cerrojo()` toma un
    `flock()` exclusivo (con espera de hasta 10s) sobre un archivo de
    bloqueo propio antes de tocar la base de datos o `config.php` --
    probado con dos procesos concurrentes reales (no solo clics
    secuenciales): el segundo espera y, al obtener el cerrojo, vuelve a
    comprobar si ya quedó instalado antes de hacer nada.
- **Credenciales**: la clave del administrador se hashea (`password_hash`)
  **de inmediato** al recibir el POST del paso 4 -- el texto plano nunca se
  guarda en sesión ni en disco, ni siquiera brevemente. La contraseña de la
  base de datos sí vive en `$_SESSION` mientras dura el asistente (como
  cualquier otro dato de sesión de este sistema), y se borra apenas
  `config.php` queda escrito con éxito. Los errores nunca reexhiben lo ya
  tecleado en los campos de contraseña. `config.php` nunca se muestra en
  pantalla (si no se puede escribir, se pide corregir permisos y
  reintentar). `error_log()` nunca recibe el mensaje crudo de una
  excepción de conexión a la base de datos.
- **Identificador de instalación**: reutiliza tal cual el mecanismo ya
  existente `App\Models\Configuracion::instalacionId()` (ver "Atribución de
  ventas offline" en Modelo de datos) -- se llama una vez al final del paso
  5, justo después de escribir `config.php`. No se inventó un segundo id
  en `config.php`.
- **Paso 3 (negocios)**: un negocio principal + sucursales opcionales
  ("+ Agregar sucursal"/"Quitar esta sucursal", recarga de página simple,
  sin JS). Control de inventario **desactivado por defecto** (checkbox
  único, aplica a todos los negocios creados en esa instalación). Moneda
  (CLP) y zona horaria (America/Santiago) son fijas en todo el sistema --
  el paso solo lo informa, no hay nada que configurar.
- **Archivos**: `instalar.php` (nuevo), `lib/instalador.php` (nuevo),
  `assets/instalador.css` (nuevo, reutiliza variables/clases de
  `estilo.css` -- mismo `.login-brand`/`.franja` que `login.php`),
  `web/_privado/.htaccess` (nuevo, *fallback* de la clave/estado cuando un
  nivel arriba no es escribible). Nada de `app/` (Router/Controllers/
  Models) se tocó -- igual que `migrar.php`, vive completamente fuera de
  esa capa.
- **Probado** (bases de datos y carpetas descartables, nunca
  `minimark_local`): instalación limpia completa de punta a punta por
  navegador (negocio principal + sucursal, admin, 57 tablas, `instalacion_id`
  sembrado); bloqueo inmediato tras instalar (con y sin el marcador
  independiente); rechazo de una base con tablas ajenas y de una con datos
  reales de este sistema; reanudación tras interrupción simulada después de
  crear el negocio (sin duplicar) y después de crear el admin (hash de
  contraseña actualizado, sin duplicar) -- encontrando y corrigiendo en el
  camino el hallazgo de los `ADD CONSTRAINT` descrito arriba; fallo de
  escritura de `config.php` verificado por unidad (retorna `false` limpio,
  sin dejar temporales); dos procesos concurrentes compitiendo por el mismo
  cerrojo; límite de 5 intentos de clave con bloqueo de 15 minutos. `php -l`
  limpio; `scripts/smoke.php` 76/76 sin novedad tras los cambios.

## Roles y permisos (en `lib/permisos.php` + `lib/auth.php`)

- **Modelo RBAC simple definido en código**: la matriz `PERMISOS` (`lib/permisos.php`)
  mapea cada rol a los **módulos** que puede usar. **Son 3 roles** — `admin`,
  `vendedor`, `representante` (hubo un cuarto rol, `trabajador`, del
  2026-12-12 al 2026-12-17: ver nota al final de este bloque). Los
  comentarios inline de `lib/permisos.php` tienen el detalle/historia de
  cada módulo, acá va el resumen completo y la matriz real:
  - **`admin`** — todos los módulos: `ventas`, `facturas`, `fiados`, `ingresos`,
    `gastos`, `productos`, `herramientas`, `negocios`, `usuarios`, `avisos`,
    `reposicion`, `configuracion`, `asistencia`, `mi_asistencia`, `reportes_crear`,
    `reportes`.
  - **`vendedor`** — `ventas`, `facturas`, `fiados`, `productos`, `herramientas`,
    `gastos_registrar`, `gastos_propios`, `reposicion`, `mi_asistencia`,
    `reportes_crear` (enviar y ver los propios; la bandeja, `reportes`, es solo admin).
  - **`representante`** (2026-11-22) — único rol **externo** (el vendedor de un
    proveedor, ej. Coca-Cola): únicamente `portal_proveedor` (catálogo de solo
    lectura de su propio proveedor). Deliberadamente **fuera** de
    `ROLES`/`roles_disponibles()`: no se crea desde `usuarios.php`, sino desde
    Compras → Proveedores (`ProveedoresController`), que es quien sabe a qué
    proveedor pertenece. Ver «Proveedores — Etapa 2» más arriba.
  - `usuarios.rol` es `VARCHAR(20)` (agregar un rol nuevo no requiere `ALTER`).
  - **Todos los módulos y qué hacen** (más allá de los ya evidentes por su
    nombre): `ventas` da acceso a `pos.php`/`caja.php` (se habilitó para
    vendedoras el 2026-11-08, ver `docs/MIGRACION_POS.md` paso 5) e incluye
    Frutas y Verduras (el módulo `precios` de antes ya no existe). `productos`
    (crear/editar catálogo y promociones) lo tienen ambos roles de la casa por
    decisión del dueño — es más ágil y todo cambio queda auditado. `ingresos`
    es solo admin (información financiera). `gastos_registrar` (2026-11-14) deja
    a una vendedora **crear** un gasto nuevo únicamente desde el POS (salida de
    caja como "Gasto del negocio"), nunca ver el listado ni editar/eliminar.
    `gastos_propios` (2026-12-15) le da a la vendedora el mismo panel de
    Gastos que ve el admin, pero de **solo lectura y acotado a lo que ella
    misma registró** (`Gasto::listado()` filtra por `creado_por` en el propio
    Modelo, no solo en la vista). `avisos`, `reposicion` y `configuracion` son
    módulos del POS/panel agregados entre el 2026-12-06 y el 2026-12-10 — los
    dos primeros compartidos admin+vendedor (`reposicion` acota además por
    negocio vía `negocios_visibles()`), `configuracion` solo admin (claves de
    API, respaldos de la BD). `asistencia` (gestión completa: fichas, turnos,
    planilla, correcciones, cierre) es solo admin; `mi_asistencia` es la
    versión acotada a la propia ficha, disponible para `admin`/`vendedor` —
    la marcación en sí además exige un dispositivo autorizado
    (`dispositivos_autorizados`), no solo el permiso del módulo.
    `GastosController::formulario()` es el único caso con dos
    permisos para la misma pantalla
    (`exigirPermisoAlguno(['gastos', 'gastos_registrar'])`): adentro mira
    `puede($usuario, 'gastos')` para decidir si puede ver/editar/eliminar un
    gasto existente (`$puedeGestionar`) o solo crear uno nuevo. El ítem de menú
    de Gastos (`lib/ui.php`) apunta a `gastos.php` si tiene `gastos` o
    `gastos_propios`, o directo a `gasto_form.php` si solo tiene
    `gastos_registrar`.
  - **Rol `trabajador` retirado (2026-12-17)**: existió del 2026-12-12 al
    2026-12-17, pensado para personal de la casa sin acceso al POS (ej.
    bodega/limpieza), con únicamente `mi_asistencia`. Se retiró por
    decisión del dueño — no se ajustaba a las necesidades reales de sus
    negocios (ver `docs/CAMBIOS.md`). El módulo Asistencia en sí **no se
    tocó**: sigue igual para `admin`/`vendedor` — una "ficha de trabajador"
    (tabla `trabajadores`) siempre se arma sobre una cuenta `admin`/
    `vendedor` que ya existe (`Trabajador::usuariosElegibles()`). Ningún
    `ALTER`/`DROP` de base de datos: el rol nunca vivió en una columna
    (`usuarios.rol` es `VARCHAR(20)` libre, sin `ENUM`). Un `rol` que no
    esté en `ROLES` ahora se **rechaza** al guardar un usuario
    (`UsuariosController::index()`, mensaje "Rol inválido"), en vez de
    degradarse en silencio a `vendedor` como antes.
- **Agregar un rol** = una fila en `PERMISOS` + etiqueta en `ROLES`. **Agregar un
  módulo** = su clave en la matriz + `exigir_permiso('modulo')` en la página + ítem
  en el menú de `lib/ui.php`. Todo el control vive en un solo lugar.
- Cada página protegida llama **`exigir_permiso('modulo')`** (en `permisos.php`,
  directo en el código viejo o vía `BaseController::exigirPermiso()` en las
  pantallas migradas — por dentro es la misma función): `exigir_login()` +
  chequea la matriz; si no tiene el permiso redirige a `home.php`.
  Para una
  pantalla que comparten un permiso completo y uno limitado está
  `BaseController::exigirPermisoAlguno([...])` — exige sesión y AL MENOS UNO
  de la lista; el Controlador decide adentro qué tanto puede hacer cada cual
  (ver `gastos_registrar` arriba).
- **Alcance por negocio** se mantiene: `negocios_visibles($usuario)` (admin = todos;
  cualquier otro rol = asignados en `usuario_negocio`) y `puede_ver_negocio()`.
  Toda consulta de facturas/fiados filtra por los negocios visibles, y
  `ver_pdf.php`/`factura.php`/`cliente.php` validan `puede_ver_negocio()`. **Nunca**
  sirvas datos de un negocio que el usuario no puede ver.
- `usuarios.php` solo admin (`exigir_permiso('usuarios')`); incluye salvaguarda de
  **no dejar el sistema sin ningún administrador** (al cambiar rol o eliminar).
  Migrado a capas (2026-11-09): `App\Controllers\UsuariosController` +
  `App\Models\Usuario`, SQL propio (sin equivalente previo en `lib/`).

## Perfiles recordados + avatares de usuario (2026-12-25)

Pensado para computadores compartidos entre trabajadoras (ej. la caja del
local): facilita volver a entrar sin escribir el correo cada vez, y deja que
cada quien personalice su avatar.

- **Perfiles recordados, 100% client-side**: `login.php` arma su selector de
  tarjetas (`app/views/auth/login.php`) enteramente desde `localStorage`
  (clave `mm_cuentas_recordadas`, manejada por `assets/cuentas-recordadas.js`:
  `listar()`/`guardar()`/`sincronizar()`/`quitar()`) — **el servidor nunca
  guarda ni lee ninguna cuenta recordada**, y el navegador nunca guarda una
  contraseña ni un identificador de sesión, solo `{id, email, nombre, avatar,
  color}`. Sin cuentas recordadas (o tras "Usar otra cuenta"/"Quitar cuenta de
  este dispositivo"), se ve el formulario de siempre (correo + contraseña).
  Elegir una tarjeta pide solo la contraseña (el correo viaja oculto en el
  mismo `<form>` de siempre, sin cambios en `AuthController::login()` más
  allá de lo descrito abajo) — es el mismo POST de siempre, solo que la
  mayoría de las veces no hace falta volver a escribir el correo.
  - **Cómo se graba una cuenta nueva**: solo tras un login **exitoso** con el
    casillero "Recordar mi cuenta en este dispositivo" marcado (reemplazó al
    viejo "Recordar mi correo" + cookie `mm_recordar`, que se eliminó por
    completo). `AuthController::login()` deja los datos mínimos del perfil en
    un `Session::flash('recordar_perfil', ...)` (un solo uso, codificado a
    JSON porque `Session::flash()` solo guarda strings) — `cabecera_dashboard()`
    (`lib/ui.php`) lo lee en la primera página autenticada que se renderiza
    después (típicamente `home.php`) y llama a `window.MMCuentas.guardar(...)`.
  - **Se mantiene al día solo**: en **cada** página autenticada,
    `cabecera_dashboard()` también llama a `window.MMCuentas.sincronizar(...)`
    con los datos *actuales* del usuario — esa función solo actualiza una
    cuenta que ya estaba en la lista (nunca agrega una sola), así que si
    alguien cambia su avatar o nombre, la tarjeta recordada se actualiza sola
    sin tener que volver a marcar el casillero.
  - **Un intento fallido no te devuelve al selector**: si el login falla
    estando en el mini-formulario de un perfil, `AuthController::login()`
    manda `$emailIntento` de vuelta a la vista, que la reconoce contra la
    lista de `localStorage` y vuelve a mostrar el mismo mini-formulario (con
    el error) en vez de saltar al selector de tarjetas completo.
- **Avatar personalizable**: columna nueva `usuarios.avatar` (`VARCHAR(40)
  NULL` — una clave de archivo en `assets/avatares/`, ej. `"animal_fox"`;
  `NULL` = sigue mostrando la inicial del nombre, el default de siempre).
  - **28 ilustraciones de Microsoft Fluent Emoji** (26 animales + 2
    personas — Hombre/Mujer adultos —, estilo "Color", licencia MIT —
    `assets/avatares/LICENSE-fluentui-emoji.txt` guarda el aviso de
    licencia tal como exige; `LEEME.txt` documenta la selección y de dónde
    salió cada archivo), guardadas como SVG sueltos, sin ningún paso de
    build. **Catálogo revisado el mismo día** (ver más abajo): el set
    original tenía 15 animales + 15 personas; se sacaron 13 personas
    (niños/bebé y los de cuerpo completo) y se agregaron 11 animales en
    su lugar.
  - `lib/ui.php::avatares_disponibles()` es el catálogo (clave → etiqueta en
    español, para `alt`/tooltip); `avatar_fondo()`/`avatar_contenido()`
    arman el fondo (pastel del color propio del usuario vía
    `color_mas_claro()` si hay avatar elegido, o el color sólido de siempre
    si sigue en la inicial) y el contenido (`<img>` o la inicial) del
    círculo — los usan tanto el círculo del sidebar como cada opción de la
    galería.
  - **Galería**: clic en el círculo del pie del menú lateral (ahora un
    `<button>`, `#btnCambiarAvatar`) abre un modal (`#avatarModal`, mismo
    patrón visual `.modal-confirmar` que el resto del sitio) con las 30
    opciones en círculos de fondo pastel, más una primera opción para volver
    a la inicial. Elegir una **guarda al instante** (sin botón "Guardar"
    aparte): `fetch('perfil_avatar.php', ...)` → si responde bien, actualiza
    el círculo del sidebar en el momento (sin recargar la página) y cierra
    el modal.
  - **`perfil_avatar.php` → `PerfilController::avatar()`** (POST, JSON):
    exige sesión (`exigirSesion()`, cualquier rol — es sobre la propia
    cuenta, no depende de ningún permiso de módulo), valida CSRF a mano
    (responde 403 JSON si falla, mismo criterio que
    `ProductosController::crearProveedorJson()`), valida que la clave
    recibida exista en `avatares_disponibles()` (o esté vacía, para volver a
    la inicial) y llama a `App\Models\Usuario::actualizarAvatar()` —
    **siempre sobre el id de la propia sesión**, nunca el de otro usuario.
  - `cabecera_dashboard()` hace una consulta liviana propia
    (`SELECT email, color, avatar FROM usuarios WHERE id = ?`) para tener
    estos datos, porque `usuario_actual()`/`$_SESSION['usuario']` solo trae
    `id`/`nombre`/`rol` (confirmado leyendo `lib/auth.php::login()` completo)
    — mismo criterio que ya usa el indicador de asistencia un poco más abajo
    en la misma función.
- **Archivos tocados**: `lib/esquema.sql`/`migrar.php` (columna
  `usuarios.avatar`), `lib/ui.php` (helpers de avatar + markup del sidebar y
  del modal + su JS), `assets/estilo.css` (círculo-botón, galería, tarjetas
  de perfil del login), `assets/cuentas-recordadas.js` (nuevo),
  `app/Controllers/PerfilController.php` (nuevo) + ruta
  `/perfil_avatar.php` en `app/routes.php`, `app/Models/Usuario.php`
  (`actualizarAvatar()`), `app/Controllers/AuthController.php` (quita el
  cookie `mm_recordar`, agrega el flash `recordar_perfil`),
  `app/views/auth/login.php` (reescrita: selector de tarjetas + mini-login).
- **Probado en el navegador** (ambiente local), escritorio y 375px: elegir
  un avatar de la galería lo refleja al instante y persiste tras recargar
  (confirmado también en la base de datos); volver a la inicial funciona;
  login completo con "recordar" marcado deja la cuenta en `localStorage`;
  el selector de tarjetas aparece en la siguiente visita; el mini-formulario
  de contraseña con un intento fallido se queda en el mismo perfil en vez de
  volver al selector; "Usar otra cuenta" y "Quitar cuenta de este
  dispositivo" funcionan (quitar una cuenta nunca borra el usuario real,
  solo la entrada de `localStorage`).
- **Rediseño visual del selector de perfiles + bug de caché encontrado y
  corregido (mismo día)**: la primera versión del selector se veía "sin
  estilos" en el navegador real del dueño aunque el CSS ya estaba escrito —
  causa raíz: `app/views/auth/login.php` enlazaba `assets/estilo.css` **sin**
  el `?v=<?= filemtime(...) ?>` de cache-busting que sí usa
  `cabecera_dashboard()` (`lib/ui.php`) en el resto del panel, así que el
  navegador seguía sirviendo una copia vieja cacheada del CSS cada vez que
  se editaba — nunca se había notado porque esta pantalla casi no cambiaba.
  Corregido agregando el mismo patrón de versión en `login.php` (para
  `estilo.css` y `cuentas-recordadas.js`). De paso se rediseñó el selector
  con un lenguaje más parecido a Netflix/Google: tarjetas en fila
  (`flex-wrap`, se acomodan solas en varias filas si hay muchas cuentas),
  avatares circulares de 80px con fondo pastel, sin bordes de botón nativos
  ni "X" visibles por defecto — la "X" para quitar una cuenta ahora solo
  aparece en **modo "Administrar cuentas"** (botón con ícono de lápiz,
  `#btnAdminCuentas`, alterna su propio texto a "Listo"), separado de "Usar
  otra cuenta" (ahora un botón secundario, fondo blanco y borde suave, con
  ícono "persona + signo +" nuevo en `icono()`: `'usuario_agregar'`). El
  paso de contraseña pasó a un layout centrado al estilo Google "elige tu
  cuenta → contraseña": avatar grande (96px), nombre debajo, "Cambiar de
  cuenta" como link chico, sin la barra horizontal compacta de antes.
  CSS nuevo en `assets/estilo.css`: `.login-card-perfiles`, `.perfiles-grid`,
  `.perfil-card*`, `.btn-link-sutil`, `.btn-secundario`,
  `.login-perfil-grande`/`.avatar-grande`/`.perfil-grande-nombre` (se
  quitaron las reglas viejas y angostas de la primera versión). Probado de
  nuevo en el navegador (escritorio y 375px) con 1 y con 4 cuentas
  recordadas (para confirmar que se acomodan en varias filas) — capturas
  entregadas al dueño.
- **Catálogo de avatares revisado (mismo día)**: a pedido del dueño, varios
  de los avatares de "personas" no se veían bien (niños/bebé y los de
  cuerpo completo quedaban desproporcionados dentro del círculo). Antes de
  tocar nada se armó una galería HTML numerada (fuera del sistema, un
  archivo temporal en `assets/avatares/_candidatos/`, borrado al aplicar el
  cambio) con 44 animales candidatos del mismo repositorio
  (`microsoft/fluentui-emoji`, estilo Color) para que el dueño eligiera
  personalmente cuáles incorporar, en vez de decidir el criterio de forma
  automática.
  - **Se sacaron 13 personas**: Bebé, Niño, Niña, Persona genérica,
    Agricultor/a, Científico/a, Artista (x2), Astronauta (x2), Oficinista
    — quedan solo **Hombre** y **Mujer** (rostros adultos) en la categoría
    "personas".
  - **Se agregaron 11 animales**, elegidos por el dueño de la galería:
    Elefante, Mapache, Erizo, Tortuga, Foca, Loro, Flamenco, Paloma, Oso
    polar, Cangrejo y Pulpo (`animal_elephant`, `animal_raccoon`,
    `animal_hedgehog`, `animal_turtle`, `animal_seal`, `animal_parrot`,
    `animal_flamingo`, `animal_dove`, `animal_polar_bear`, `animal_crab`,
    `animal_octopus`) — mismo origen/licencia que el resto
    (`assets/avatares/LICENSE-fluentui-emoji.txt`), sin editar el SVG.
  - **Sin migración de datos necesaria**: `avatar_fondo()`/`avatar_contenido()`
    (`lib/ui.php`) ya caían a la inicial del nombre si la clave guardada en
    `usuarios.avatar` no está en `avatares_disponibles()` (`isset()` antes de
    usarla) — un usuario que tuviera asignado uno de los 13 avatares
    retirados simplemente vuelve a ver su inicial la próxima vez que entre,
    sin ningún error ni necesidad de tocar la base de datos.
  - Único archivo tocado: `lib/ui.php::avatares_disponibles()` (catálogo
    clave→etiqueta) + los archivos SVG de `assets/avatares/` (11 nuevos, 13
    borrados) + `assets/avatares/LEEME.txt`. Probado en el navegador
    (escritorio y 375px): el modal de "Elegir avatar" muestra exactamente
    las 28 opciones nuevas, sin rastro de las 13 retiradas.
- **Nombre completo en las tarjetas del selector (mismo día)**: a pedido del
  dueño, `.perfil-card-nombre` (`assets/estilo.css`) dejó de truncar con
  "..." (`white-space:nowrap`/`text-overflow:ellipsis`) — ahora permite
  salto de línea (`white-space:normal`/`overflow-wrap:break-word`) y el
  nombre completo se acomoda en 2 o más líneas si hace falta, sin cambiar
  el ancho de la tarjeta (92px) ni el resto del diseño. Pasó a peso
  semi-negrita (`font-weight:600`, antes 400) con una pila tipográfica más
  moderna (`'Segoe UI Semibold', 'Segoe UI', system-ui, sans-serif`).
  Probado en el navegador (escritorio y 375px) con nombres reales e
  inyectando vía `localStorage` un nombre largo de prueba ("Juan Pérez
  Rodríguez González", 3 líneas) para confirmar el ajuste sin desbordes ni
  solaparse con la fila siguiente.

## Verificación de transferencias (Mercado Pago)

Desarrollado a partir de una propuesta revisada y aprobada por el dueño
(2026-12-25): botón **"Verificar transferencia"** en la ventana Cobrar del
POS, que consulta la API de Mercado Pago para confirmar si una transferencia
bancaria directa (sin Checkout/QR/link) ya llegó a la cuenta del negocio —
**opcional, desactivada por defecto, nunca reemplaza el cobro manual**.
Investigado y probado antes de implementar (fuera de este repo, en
`C:\Users\del_a\vibecoding\mp-test-transferencias\`): la API sí detecta estas
transferencias (`operation_type: account_fund`, `payment_type_id:
bank_transfer`, `payment_method_id: tef`), con una demora de ~8 segundos
entre acreditación y primera aparición en la API en la prueba real del
dueño; el nombre del remitente viene vacío (no se puede usar para
identificar al cliente).

**Implementado localmente de punta a punta (2026-12-25); falta que el dueño
configure credenciales reales y pruebe con una transferencia real antes de
subir a producción.**

- **Configuración por negocio** (`negocio_form.php`, sección nueva al
  editar un negocio existente, solo admin): activar/desactivar, pegar
  Access Token nuevo (validado ANTES de guardar — mismo criterio que
  Configuración → IA, `App\Models\Configuracion::guardarApiKey()`: si la
  prueba falla, el token anterior sigue intacto), ventana de búsqueda en
  minutos (default 5), botón "Probar conexión", estado de la última
  prueba. `App\Models\NegocioMercadoPago` (una fila por negocio, a
  diferencia de `configuracion` que es global) cifra el token con el mismo
  mecanismo AES-256-GCM de `lib/cifrado.php` — nunca en texto plano, nunca
  visible desde el navegador. Pantalla rediseñada el 2026-12-29: ver
  «Ficha Editar negocio» más abajo.
- **`lib/mercadopago.php`** (nuevo, toda la lógica específica de Mercado
  Pago aislada en un solo archivo a propósito — si el endpoint cambia
  algún día, el impacto queda acotado acá): `mp_buscar_transferencia_coincidente()`
  llama a `GET /v1/payments/search` (mismo patrón sin curl/Composer que
  `lib/factura_ia.php`, `file_get_contents` + contexto HTTP) y filtra en
  PHP por monto exacto + tipo transferencia + estado aprobado/acreditado +
  ventana de tiempo (las fechas de Mercado Pago traen su propio offset
  ISO-8601, se parsean con `DateTime` — no dependen de la zona horaria del
  servidor). `mp_probar_conexion()` para el botón de prueba. Todas las
  funciones aceptan un `$transporte` opcional (callable) para poder
  simular la respuesta de Mercado Pago en pruebas, sin red ni credenciales
  reales.
- **Botón en la ventana Cobrar** (`app/views/pos/index.php`, dentro de
  `#cobrarDinamico`, visible solo si `$mpActivo`): 5 estados (🔵
  Verificando / 🟢 Verificada / 🟡 Aún no encontrada / 🟠 Varias
  coincidencias — nunca se elige sola, la vendedora elige por hora / 🔴 No
  se pudo verificar), reutilizando la paleta de colores que ya usa la
  barra de estado del POS (`.pem-*`/`--pos-azul`/`--pos-verde`/
  `--pos-naranjo`/`--pos-rojo`, compatible con los 3 temas desde el
  primer día). Un clic dispara, del lado del **servidor**
  (`PosApiController`, acción `verificar_transferencia`), hasta ~12s de
  reintentos cada 3s, cortando apenas encuentra algo — nunca polling
  continuo desde el navegador (evita cualquier problema de límite de
  consultas y expone cero credenciales al cliente). El botón Cobrar
  **siempre** sigue funcionando, haya o no verificación.
- **Reservas = la traba real contra el doble uso** (tabla nueva
  `transferencia_reservas`, `UNIQUE (negocio_id, mp_payment_id)` — mismo
  criterio que `caja_movimientos.uuid`, ver "Integración Salidas de Caja
  ↔ Gastos"): al verificar, el servidor reserva de inmediato cada
  candidato que encuentra; el motor de la base de datos, no el código
  PHP, es quien impide que dos cajas reserven la misma transferencia a la
  vez. Una reserva sin consumir vence sola a los 15 minutos (se limpia en
  el próximo intento sobre ese mismo pago, sin cron nuevo — mismo
  criterio que `.respaldo_en_progreso`). Al cobrar, `registrar_venta()`
  (`lib/pos.php`) consume la reserva **dentro de la misma transacción de
  la venta** con un `UPDATE` condicionado por negocio+monto+vigencia; si
  no calza (venció, ya la usó otra venta, o cambió el monto desde que se
  verificó) la venta se registra **igual**, solo que esa línea queda como
  transferencia manual (columna nueva `venta_pagos.verificado_automaticamente`,
  para poder distinguir después qué se verificó solo y qué a mano — el
  `id` de Mercado Pago queda en `venta_pagos.referencia`, columna que ya
  existía). Al anular una venta (`anular_venta()`), la reserva se libera
  de inmediato (no espera a vencer) para que la misma transferencia real
  se pueda verificar de nuevo contra la venta correcta.
- **Advertencia antes de cobrar si la verificación perdió validez**: el
  navegador guarda el instante en que se verificó; si pasaron más de 13
  minutos (la reserva vence a los 15) o si el monto del carrito cambió
  desde entonces, al presionar Cobrar se avisa con un toast y la venta
  sigue igual, solo que sin adjuntar la reserva (queda como transferencia
  manual) — nunca bloquea el cobro.
- **Seguridad**: el token nunca sale del servidor (cifrado en BD) ni llega
  al navegador de la vendedora; la respuesta de `verificar_transferencia`
  se arma a mano con solo monto/hora/id de reserva — nunca reenvía
  `payer`/`transaction_details` de Mercado Pago tal cual (podrían traer
  datos personales/bancarios).
- **Compatibilidad**: Caja Principal/Secundaria/Express (el botón no
  distingue tipo de caja, Express ya acepta transferencia) y los 3 temas
  visuales, probados en el navegador (escritorio y 375px). Sin internet,
  el botón de verificar directamente no se ofrece — el resto del POS
  (incluida la venta offline) sigue exactamente igual que hoy; si se
  verificó y DESPUÉS se pierde la conexión antes de cobrar, la venta
  encolada sincroniza más tarde con la reserva ya vencida (se registra
  igual, sin la marca de verificada).
- **Alcance de esta primera versión, a propósito**: **"Mixto" no incluye
  una verificación de transferencia** — hoy Mixto solo combina
  efectivo+tarjeta (decisión de diseño anterior, con autocompletado entre
  esos 2 campos); agregar transferencia ahí sería un tercer campo y
  cambiaría esa lógica de autocompletado — se dejó pendiente de decisión
  del dueño en vez de arriesgar esa parte ya probada sin pedido explícito.
- **Pruebas realizadas**: 21 pruebas de escenario (`registrar_venta()`/
  `anular_venta()`/reservas/cifrado/filtros de búsqueda/errores de
  conexión), todas con una base de datos **temporal** (creada y borrada en
  cada corrida, nunca la de desarrollo) y respuestas de Mercado Pago
  **simuladas** (ningún token ni transferencia real) — encontraron y
  corrigieron un error real antes de que llegara a usarse: liberar una
  reserva al anular una venta dejaba la fila "disponible" pero sin
  vencer, así que un segundo intento de reservar la MISMA transferencia
  chocaba con el `UNIQUE` en vez de reutilizarla (arreglado adelantando
  `expira_en` al liberar). Además, probado en el navegador local con una
  llamada real (de solo lectura) a la API de Mercado Pago con un token
  inválido a propósito: confirma que toda la cadena (servidor → HTTPS →
  Mercado Pago → respuesta → pantalla) funciona de punta a punta, sin
  exponer nada sensible.
- **Archivos**: nuevo `lib/mercadopago.php`; nuevos
  `App\Models\NegocioMercadoPago`/`App\Models\TransferenciaReserva`;
  `lib/esquema.sql`/`migrar.php` (tablas `negocio_mercadopago`/
  `transferencia_reservas` + columna `venta_pagos.verificado_automaticamente`);
  `lib/pos.php` (`registrar_venta()`/`anular_venta()`);
  `app/Controllers/PosApiController.php` (acción `verificar_transferencia`
  + `reserva_token` en `cobrar`); `app/Controllers/PosController.php`
  (pasa `$mpActivo`/`$mpVentanaMinutos` a la vista);
  `app/Controllers/NegociosController.php` + `app/views/negocios/
  formulario.php` (sección nueva); `app/views/pos/index.php` (HTML+JS del
  botón); `assets/estilo.css`/`assets/pos-temas.css` (clases `.mp-verif-*`).
  Sin permisos nuevos (`verificar` usa el ya existente `ventas`;
  configurar usa el ya existente `negocios`, solo admin).

## Mercado Pago Point (cobro con tarjeta)

> La pantalla de Cobrar se rehízo el 2026-12-30: lo que se cuenta abajo sobre su aspecto y
> sus ids es historia. Lo vigente está en «Ventana Cobrar».

Implementado a partir de un pedido explícito del dueño (2026-12-27, "elimina
la escritura manual del monto en la máquina"): botón **"Enviar cobro a
máquina"** en la ventana Cobrar del POS, que crea una orden de cobro vía la
API de Mercado Pago Point y la manda a la terminal física elegida — el
cliente paga en la máquina, Minimark confirma el resultado y registra la
venta sola si fue aprobado. **Opcional, desactivado por defecto, nunca
reemplaza el cobro manual** (mismo criterio que la Verificación de
transferencias de arriba, arquitectura deliberadamente calcada de ese mismo
patrón ya probado: reserva con `UNIQUE` de base de datos como la garantía
real contra doble cobro, consumo dentro de la transacción de la venta,
liberar-nunca-reembolsar al anular).

**Implementado y probado localmente de punta a punta con datos simulados
(2026-12-27); falta que el dueño conecte sus 4 máquinas reales con sus
propias credenciales de Mercado Pago y haga la primera prueba física — ver
`docs/CAMBIOS.md` y el tutorial que el dueño ya tiene por separado.**

- **Reutiliza el MISMO Access Token** que ya guarda `App\Models\
  NegocioMercadoPago` para la Verificación de transferencias — confirmado
  en la documentación oficial de Mercado Pago (una aplicación existente
  sirve para Point, solo hay que activar sus credenciales de prueba).
  Activar/desactivar Point es un interruptor **independiente**
  (`point_activado`, misma tabla `negocio_mercadopago`) para que tocar uno
  nunca afecte al otro.
- **`lib/mercadopago_point.php`** (nuevo, toda la lógica específica de
  Point aislada en un solo archivo, mismo criterio que
  `lib/mercadopago.php`): `mpp_listar_terminales()` (`GET
  /terminals/v1/list`), `mpp_crear_orden()` (`POST /v1/orders`, con
  `X-Idempotency-Key` = `'pos-' . external_reference` — el "intento_id" de
  ese envío en particular, nunca la uuid de la venta, ver más abajo),
  `mpp_consultar_orden()` (`GET
  /v1/orders/{id}`), `mpp_cancelar_orden()` (`POST /v1/orders/{id}/cancel`,
  maneja el caso asíncrono `202` cuando la orden ya está en la terminal),
  `mpp_configurar_modo_terminal()` (`PATCH /terminals/v1/setup` — acción
  administrativa explícita, nunca automática), `mpp_probar_conexion()`,
  `mpp_validar_firma_webhook()` (HMAC-SHA256 del manifest oficial,
  `hash_equals`). Todas sin `curl` (mismo patrón `file_get_contents` +
  contexto HTTP que el resto del proyecto) y con un `$transporte` opcional
  para simular la API en pruebas.
- **Modelos nuevos**: `App\Models\MpPointTerminal` (copia local de las
  máquinas, sincronizada bajo demanda — nunca se consulta la API en cada
  venta; `habilitada` es un apagado SOLO dentro de Minimark, nunca toca
  Mercado Pago ni la máquina física), `App\Models\CajaTerminalPredeterminada`
  (máquina predeterminada por `caja`, el mismo texto libre de
  `caja_sesiones.caja` — `terminal_id=NULL` = "Seleccionar al cobrar"),
  `App\Models\MpPointOrden` (el equivalente de `TransferenciaReserva` para
  tarjeta: `UNIQUE (negocio_id, external_reference)` es la garantía real
  contra un mismo intento de envío repetido — `external_reference` es el
  "intento_id" que genera el navegador en **cada clic** de "Enviar a
  máquina" (corregido 2026-12-28, ver "Recuperación de cobros huérfanos"
  más abajo — antes era la misma uuid de la venta, y por eso cancelar un
  cobro y reintentar quedaba pegado en la misma orden ya cancelada), así
  que un doble clic sobre el MISMO intento encuentra la orden ya creada en
  vez de mandar una segunda de verdad, pero cada intento NUEVO (tras
  cancelar/rechazar y reintentar) sí manda uno real. La identidad de la
  venta (`ventaUuidActual`) es un concepto aparte, nunca igual al
  `external_reference` de la orden. `mapearEstadoLocal()` traduce el
  `status`/`status_detail` crudo de la API a uno de 9 estados locales
  simples — cualquier valor desconocido cae en `verificar_terminal`, nunca
  se da una aprobación por sentada a ciegas).
- **Admin: "Máquinas de pago — Mercado Pago Point"** (`negocio_form.php`,
  sección nueva debajo de Verificación de transferencias, solo admin):
  activar/desactivar, probar conexión, actualizar lista de máquinas (botón
  que llama `GET /terminals/v1/list` y hace upsert en `mp_point_terminal` —
  nunca borra una máquina que no aparezca, puede estar temporalmente
  apagada), por cada máquina: habilitar/deshabilitar (dentro de Minimark),
  nombre personalizado, y **cambiar el modo de operación (PDV/SELF_SERVICE)
  como acción administrativa explícita** detrás de un pop-up con casilla de
  confirmación (el servidor también la exige) — nunca se
  dispara sola ni como efecto de ninguna otra acción (pantalla rediseñada el
  2026-12-29: ver «Ficha Editar negocio» más abajo). Máquina
  predeterminada por caja (Principal/Secundaria/Express, las mismas 3
  opciones del combo de "Abrir caja" + cualquier otra ya configurada).
  Clave secreta de Webhooks (cifrada igual que el Access Token).
- **Ventana Cobrar, rediseño 2026-12-27** (`app/views/pos/index.php`), a
  pedido del dueño tras probar con una máquina real: el primer diseño tenía
  scroll vertical innecesario, demasiados botones a la vez, dos botones de
  cancelar y un texto "Enviando…" que ya estaba esperando el pago. Ahora
  cada bloque Point (`#bloqueTarjetaPoint` para Tarjeta sola,
  `#bloqueTarjetaPointMixto` para la parte en tarjeta de un Mixto) tiene dos
  pantallas que nunca conviven:
  - **`.pnt-seleccion`** (antes de enviar): selector de máquina (precargado
    con la predeterminada de esta caja, cambiable solo para esta venta) +
    botón principal azul **"Enviar a {nombre de la máquina}"** (el texto se
    actualiza solo al cambiar la máquina elegida, `actualizarTextoEnviar()`)
    + **"Cobrar manualmente"** como link discreto debajo (vuelve al texto
    fijo de siempre, cancelando cualquier orden pendiente) — nunca se
    obliga a usar la máquina.
  - **`.pnt-seguimiento`** (después de enviar): nombre de la máquina +
    últimos 6 dígitos de su número de serie (`ultimosDigitosSerie()`,
    siempre visibles, tenga o no la máquina un nombre personalizado — a
    diferencia de `MpPointTerminal::nombreMostrar()` del lado servidor, que
    omite el serial cuando sí hay nombre) + una **tarjeta de estado**
    (`.pnt-estado-card`, ícono + mensaje, fondo de color según el estado —
    reusa el componente `.pat-*` ya existente de Reposición, agregando
    `.pat-gris` que no existía) + un único botón **"Cancelar cobro"**
    (fondo blanco/superficie del tema, borde y texto rojo suave,
    `.pnt-btn-cancelar`) cuando la orden todavía admite cancelarse, o
    **"Volver a intentar"** (vuelve a `.pnt-seleccion`, sin tocar Mercado
    Pago) cuando terminó en un estado que no es aprobado. **Solo en
    Tarjeta sola** (nunca en Mixto, que necesita seguir mostrando la parte
    en efectivo): mientras dura el seguimiento, la clase
    `#modalCobrar.cobrando-point` oculta además el título genérico
    "Cobrar", las 5 formas de pago y los botones Cobrar/Cancelar de
    siempre, reemplazando el título por **"Cobro con tarjeta · {caja}"**
    (ícono + `CAJA_NOMBRE`) — y la ventana, de ancho/alto fijo en el resto
    de los medios de pago, pasa a altura adaptable al contenido sin scroll
    interno (`.cobrando-point.pos-modal-cobrar { height: auto; }`).
  - **7 estados visuales** (`estadoPuntoInfo()`, cada uno con su propio
    ícono dibujado en JS, `PNT_ICONOS`, mismo lenguaje de trazo que
    `lib/ui.php::icono()`): 🔵 Enviando cobro a {máquina}… (animación de
    pulso) / 🟡 Pídele al cliente que acerque o inserte su tarjeta (pulso) /
    🟢 Pago aprobado correctamente / 🔴 El cliente puede intentar con otra
    tarjeta / 🟡 Esperando confirmación de cancelación (ícono girando) / ⚪
    Cobro cancelado correctamente / 🟠 Sin confirmación — "No pudimos
    confirmar el pago. Revisa la máquina antes de volver a cobrar." Los 8
    estados reales que puede devolver `MpPointOrden::mapearEstadoLocal()`
    (`verificar_terminal`/`expirada`/`error_conexion` incluidos) se
    traducen a estos 7 solo para pintar — el estado real de la orden
    (`orden.estado`) nunca se altera para que coincida con lo que se
    muestra, así que el resto de la lógica (qué es final, cuándo se puede
    cancelar) sigue usando siempre el dato real de la API. Sondeo del
    navegador cada 3s (`punto_estado`) mientras la orden no llegue a un
    estado final — nunca en bucle del lado del servidor.
  - **Tarjeta sola, al aprobarse, registra la venta sola** (la vendedora no
    tiene que volver a apretar Cobrar) y deja la tarjeta verde "Pago
    aprobado" visible **~1.1s** antes de cerrar la ventana sola
    (`puntoAutoCerrando`, consumido por `terminarCobrarPunto()` en los 3
    caminos de éxito de `cobrar()` — online, falla de red con cola
    offline, y sin internet desde el inicio) — en Mixto queda a la espera
    de que la vendedora revise la parte en efectivo y cobre como siempre.
    Si la máquina aprobó pero `registrar_venta()` falla al guardar (ver
    "Aprobado pero la venta no se guardó" más abajo), se vuelve a mostrar
    el título/medios/botón Cobrar de siempre (sin perder el estado
    aprobado de la orden) para que la vendedora reintente **guardar**, sin
    volver a tocar la máquina.
- **Anti-duplicación de cobro, punto por punto**:
  - *Doble clic/doble F12 al COBRAR*: la uuid de la venta (`ventaUuidActual`,
    nace con el carrito y lo sobrevive — ver "Recuperación de cobros
    huérfanos" más abajo) es el `uuid` que manda `cobrar()` a
    `registrar_venta()`: un reintento con la misma uuid siempre encuentra la
    venta que ya existe en vez de registrar una segunda.
  - *Doble clic/doble F12 al ENVIAR a la máquina*: cada clic de "Enviar a
    máquina" genera su propio `intento_id` (corregido 2026-12-28, ver
    "Recuperación de cobros huérfanos" — antes reusaba `ventaUuidActual`
    tal cual, y por eso cancelar y reintentar quedaba pegado en la misma
    orden ya cancelada), que es el `external_reference`/base del
    `X-Idempotency-Key` de Mercado Pago para ESE intento: tanto
    `MpPointOrden::crearPendiente()` (vía el `UNIQUE` de BD) como la propia
    API de Mercado Pago (vía el header) rechazan una segunda orden real
    para el mismo intento — pero un intento nuevo (tras cancelar/rechazar)
    sí manda una orden nueva de verdad, conservando el historial completo
    de intentos anteriores en la tabla.
  - *Dos cajas/dos cobros a la vez*: `MpPointOrden::activaParaCaja()`
    bloquea una segunda orden mientras la primera de esa caja sigue sin
    estado final; el botón Cobrar y los botones de medio de pago quedan
    deshabilitados mientras hay un cobro Tarjeta-sola pendiente
    (`bloquearControlesPorPunto()` — en Mixto no, ahí Cobrar lo sigue
    decidiendo la vendedora). Reforzado 2026-12-27: `elegirMedio()` rechaza
    además el cambio de medio (mouse **o flechas del teclado**, que antes
    no pasaban por ningún guardia) mientras `puntoOrden`/`puntoOrdenMixto`
    siga sin estado final, y `cobrar()` rechaza cobrar (clic, Enter **o
    F2**, que llama a `cobrar()` directo sin pasar por el botón
    deshabilitado) con el mismo criterio — Mixto nunca deshabilita su
    propio botón Cobrar, así que este guardia dentro de `cobrar()` es su
    única defensa real.
  - *Cerrar el modal con un cobro pendiente*: bloqueado explícitamente
    (`cerrarModal()` rechaza cerrar mientras `puntoOrden`/`puntoOrdenMixto`
    no estén en un estado final) — hay que esperar el resultado o
    cancelarlo primero.
  - *Cancelar, con confirmación*: `cancelarCobroPunto()` pide confirmación
    (`confirm()`, agregado 2026-12-27 — antes cancelaba directo al clic) y
    deshabilita el botón mientras la petición está en curso, antes de
    llamar a `mpp_cancelar_orden()`, que maneja el caso síncrono (`200`,
    orden recién creada) y el asíncrono (`202`, orden ya en la terminal —
    **nunca se asume cancelada hasta que la API o el Webhook lo confirmen**).
  - *Error de conexión nunca es un rechazo*: cualquier falla de red/token
    cae en el estado `error_conexion` (rojo, texto distinto a "rechazado")
    y siempre deja el cobro manual disponible — nunca bloquea la venta.
  - *Aprobado en Mercado Pago pero la venta no se guardó*: `MpPointOrden`
    queda con `estado='aprobada'` y `venta_id=NULL`; el Webhook y el
    sondeo siguen viendo esa orden como aprobada y disponible para
    `consumir()` en el próximo intento de cobrar esa misma uuid — no se
    pierde el cobro real ya hecho en la máquina.
  - *Anular una venta nunca reembolsa*: `anular_venta()` (`lib/pos.php`)
    solo libera el vínculo local (`venta_id=NULL`) — pedido explícito del
    dueño, el dinero ya se cobró de verdad en la terminal.
- **Webhook** (`webhook_mp_point.php` → `MpPointWebhookController`, fuera
  de sesión — lo llama el servidor de Mercado Pago, autenticado por firma
  `x-signature`, no por login): busca la orden local por `order_id`,
  valida la firma con el secreto **de ese negocio**, y recién si es válida
  vuelve a consultar la orden directo a la API (nunca confía en el status
  que venga en el payload de la notificación).
- **Investigación de PDV vs. SELF_SERVICE** (pedido explícito del dueño):
  la documentación oficial confirma que **SELF_SERVICE bloquea el acceso
  al menú/operación manual de la máquina** una vez activado por API. Para
  **PDV** (el modo que las 4 máquinas del dueño ya usan) la documentación
  no lo confirma de forma directa, pero por contraste fuerte implica que
  **sí conserva la capacidad de cobro manual** — el dueño debería
  confirmarlo con sus propias manos en una máquina real antes de
  depender de eso (ver el tutorial de conexión).
- **Mixto**: a propósito, la verificación de Point en Mixto solo cubre la
  parte en tarjeta — mismo alcance que Verificación de transferencias, que
  tampoco toca Mixto hoy.
- **Pruebas realizadas**: toda la capa de modelos (`mpp_*` de
  `lib/mercadopago_point.php` y `MpPointOrden`) se probó con un
  `$transporte`/base de datos de prueba simulados (sin token ni máquina
  real) — creación de orden, idempotencia de doble clic, mapeo de los 8
  estados, consumo con monto exacto/no coincidente/ya consumido,
  liberación al anular (confirmado que nunca re-cancela ni reembolsa),
  cancelación síncrona y asíncrona. La ventana Cobrar se probó en el
  navegador con datos de prueba insertados directamente en la base de
  datos local (nunca contra la API real de Mercado Pago, que exige
  credenciales reales): selector de máquina y los 3 temas visuales +
  375px, Caja Express, Tarjeta sola y la parte de tarjeta en Mixto, el
  camino de error de conexión (token inválido a propósito) con el cobro
  manual quedando disponible, y una venta Mixta completa de punta a punta.
  Un error real se encontró y corrigió en este mismo pase: el bloque de
  Point dentro de Mixto nunca se mostraba (faltaba la línea que le
  quitaba el atributo `hidden` al elegir Mixto) — corregido en
  `elegirMedio()`. **No probado con credenciales ni máquinas reales**
  (fuera del alcance de esta sesión, a propósito — ver más arriba).
- **Rediseño visual 2026-12-27, pruebas**: esta vez sí sobre un negocio con
  **credenciales reales del dueño y dos máquinas reales ya sincronizadas**
  (el dueño había probado un cobro físico exitoso antes de pedir el
  rediseño) — por eso ningún botón "Enviar a máquina"/"Cancelar cobro" se
  tocó en el navegador (habría disparado un cobro real en una terminal
  real). Se probó en cambio: la pantalla `.pnt-seleccion` completa en el
  POS real (los 3 temas + 1280px, con el hallazgo y arreglo de un ícono sin
  tamaño que dejaba el botón "Enviar a máquina" en un cuadrado azul sin
  texto, y de un scroll vertical de 6-13px que se cerró ajustando los
  `gap`/`padding` del bloque — medido con `scrollHeight`/`clientHeight`,
  no a ojo), el texto dinámico del botón al cambiar de máquina, "Cobrar
  manualmente" y volver a Tarjeta, y Mixto en escritorio y 375px. Los 7
  estados de `.pnt-estado-card` (colores, íconos, mensajes) y los botones
  "Cancelar cobro"/"Volver a intentar" se verificaron aparte, en una
  página estática de prueba servida desde `web/` (un archivo `_preview_*.html`
  temporal que cargaba `assets/estilo.css`/`pos-temas.css` reales y se
  borró al terminar, nunca llegó a `git status`) — necesario porque el
  script del POS corre dentro de un IIFE sin exponer sus funciones a
  `window`, así que no hay forma de simular un estado en vivo sin disparar
  la llamada real a Mercado Pago. **Sigue sin probarse el flujo de punta a
  punta con una aprobación/rechazo real de la máquina** (fuera del alcance
  a propósito, mismo motivo).
- **Archivos**: nuevo `lib/mercadopago_point.php`; nuevos
  `App\Models\MpPointTerminal`/`App\Models\CajaTerminalPredeterminada`/
  `App\Models\MpPointOrden`; `App\Models\NegocioMercadoPago` (sección
  Point agregada); `lib/esquema.sql`/`migrar.php` (columnas `point_*` en
  `negocio_mercadopago`, tablas `mp_point_terminal`/
  `caja_terminal_predeterminada`/`mp_point_orden`, columna
  `venta_pagos.mp_terminal_id`); `lib/pos.php` (`registrar_venta()`
  consume la orden, `anular_venta()` la libera sin reembolsar);
  `app/Controllers/PosApiController.php` (acciones `punto_terminales`/
  `punto_enviar_cobro`/`punto_estado`/`punto_cancelar` + `orden_id` en
  `cobrar`); `app/Controllers/PosController.php` (pasa
  `$pointActivo`/`$pointTerminales`/`$pointPredeterminada`);
  `app/Controllers/NegociosController.php` + `app/views/negocios/
  formulario.php` (sección nueva); nuevo
  `app/Controllers/MpPointWebhookController.php` + ruta
  `/webhook_mp_point.php` en `app/routes.php`; `app/views/pos/index.php`
  (HTML+JS de los dos bloques); `assets/estilo.css`/`assets/pos-temas.css`
  (`.mp-gris`, `.pnt-*`). Sin permisos nuevos (igual criterio que
  Verificación de transferencias: cobrar usa `ventas`, configurar usa
  `negocios`, solo admin).

### Recuperación de cobros huérfanos (2026-12-28)

Reportado por el dueño probando con una máquina real: si el cliente nunca
presenta su tarjeta y la ventana se cierra (o el navegador se recarga/se
cierra solo) mientras el cobro seguía esperando en la máquina, la siguiente
venta solo avisaba "hay un cobro pendiente" con un botón "Volver a
intentar" — **sin poder cancelarlo ni consultar qué pasó realmente**, y sin
que el sistema intentara averiguarlo solo. Causa raíz: el navegador perdía
por completo el rastro de ese cobro (`puntoOrden` es una variable en
memoria, nunca sobrevivía a un cierre/recarga) mientras el servidor lo
seguía bloqueando como "activo" para esa caja, y el único camino de
respuesta (un conflicto genérico) nunca refrescaba el estado real contra
Mercado Pago antes de avisar.

- **La identidad de la venta (`ventaUuidActual`) ahora nace con el carrito y
  lo sobrevive** (`guardarCarrito()`/`restaurarCarrito()`, igual mecanismo
  que ya protegía el contenido del carrito "a prueba de cortes"): antes se
  generaba una uuid nueva cada vez que se abría Cobrar, así que recargar la
  página mientras había un cobro pendiente desconectaba la venta de su
  propio cobro en la máquina. Con la misma uuid, reabrir Cobrar para el
  mismo carrito reconecta solo con la orden que ya existía (el `UNIQUE` de
  base de datos la encuentra en vez de crear una repetida) — esto resuelve
  de raíz el caso más común (el navegador se cerró o se recargó).
- **`App\Models\MpPointOrden::necesitaAtencion($cajaSesionId)`** (nuevo):
  cualquier orden de esa caja que siga sin estado final o que se haya
  aprobado sin quedar asociada a ninguna venta — a propósito nunca filtra
  por uuid, para que tanto "mi propio cobro que dejé pendiente" como "el de
  otra venta que alguien abandonó" se recuperen igual.
- **Nunca se confía en el dato guardado**: antes de avisar de un conflicto
  (`PosApiController::punto_enviar_cobro`, acción nueva `punto_pendiente`,
  y el reintento por doble clic/F12 con la misma uuid) se llama primero a
  `refrescarOrdenSiActiva()` (privado, nuevo), que consulta `GET
  /v1/orders/{id}` una sola vez si la orden no está en un estado final
  conocido y guarda lo que responda — **nunca borra ni adivina el registro
  pendiente**, solo pregunta. Si ya se resolvió sola (expiró, se canceló en
  la máquina) la caja queda libre sin que la vendedora haga nada; si de
  verdad sigue pendiente, recién ahí se avisa.
- **Pantalla de recuperación** (solo Tarjeta sola, `mostrarPuntoRecuperado()`
  en `app/views/pos/index.php`, llamada al abrir Cobrar y al elegir
  "Tarjeta"): muestra el monto original pendiente y la máquina (distinto
  del total de la venta actual, que sigue arriba) con dos acciones —
  **"Consultar estado"** (repregunta a la API en el momento, sin esperar el
  sondeo de 3s) y **"Cancelar cobro anterior"** (mismo
  `ejecutarCancelacionPunto()` de siempre, con el mismo `confirm()` antes
  de cancelar). Si se aprobó y el monto coincide con el carrito actual, se
  registra sola (mismo camino que una aprobación recién llegada); si no
  coincide, queda aprobada y sin venta para revisar a mano — nunca se
  inventa a qué venta pertenecía. En Mixto, el mismo conflicto se avisa con
  un mensaje simple que manda a resolverlo primero en "Tarjeta" — no tiene
  su propia pantalla de recuperación (alcance acotado a propósito, igual
  criterio que el resto de las limitaciones de Mixto en este documento).
- **Cerrar la ventana con un cobro pendiente ahora pregunta, en vez de solo
  bloquear**: `cerrarModal()` pide confirmar que se quiere cancelar el
  cobro y cerrar — si se confirma, cancela (mismo `ejecutarCancelacionPunto()`)
  y cierra sin esperar la respuesta (si queda "Cancelando…" sin resolverse,
  se recupera sola la próxima vez que se abra Cobrar); si se rechaza, la
  ventana sigue abierta.
- **Cancelación sin Webhooks, investigado contra la documentación oficial
  vigente de Mercado Pago Point** (el dueño está probando en localhost, sin
  Webhooks configurados): cancelar una orden que ya está "en la máquina"
  (`at_terminal`) es asíncrono (`202`) y la propia documentación dice que la
  confirmación real **solo llega por Webhook** — sin uno configurado, puede
  quedarse pidiendo confirmación un buen rato aunque la cancelación se haya
  pedido bien (no es un error de esta implementación, es el comportamiento
  documentado). Se agregó el estado local **`cancelando`**
  (`MpPointOrden::mapearEstadoLocal()`, status=`at_terminal` +
  status_detail=`cancellation_requested`) para que ese período de espera se
  muestre correctamente como "Esperando confirmación de cancelación" en vez
  de volver a mostrar "Pídele al cliente su tarjeta" — nunca se asume
  cancelada a ciegas. Si el cliente o la cajera cancelan **directo en la
  máquina física** (no por la API), la documentación confirma que sí llega
  como `status=canceled`, `status_detail=canceled_on_terminal` — eso **sí**
  se detecta solo con consultar, sin depender de Webhooks (probado con
  respuesta simulada).
- **Protecciones contra doble cobro, sin cambios**: el `UNIQUE` de base de
  datos, `consumir()` (monto exacto + `estado='aprobada'` + `venta_id IS
  NULL`) y "anular nunca reembolsa" siguen exactamente igual — esta
  recuperación solo agrega refrescos de estado real y una pantalla para
  decidir, nunca toca ni borra un registro a ciegas.
- **Probado con respuestas simuladas** (nunca contra la API real de
  Mercado Pago): 17 aserciones sobre `MpPointOrden::necesitaAtencion()` y
  el flujo de refresco completo (orden pendiente que expira sola, aprobada
  sin venta que se consume una sola vez con el monto exacto, cancelada que
  nunca vuelve a aparecer, cancelación hecha en la máquina detectada sin
  Webhooks, el nuevo estado "cancelando"), con una caja de prueba aislada
  (nunca la caja real del dueño) creada y borrada en la misma corrida. La
  pantalla de recuperación se probó en el navegador insertando una orden de
  prueba directo en la base de datos local, ligada a la caja real (nunca se
  hicieron clic en "Consultar estado"/"Cancelar cobro anterior" de verdad,
  para no generar tráfico real hacia Mercado Pago): monto/máquina
  correctos, los 2 botones, cerrar la ventana pidiendo confirmación, y la
  transición en vivo (vía el sondeo normal) de "pendiente" a "rechazada" →
  "Volver a intentar" funcionando. **No probado**: el flujo completo con
  una aprobación real recuperada automáticamente (ya se había verificado
  antes que ese mismo camino funciona para una orden recién aprobada, y
  esta recuperación solo cambia de dónde sale el dato, no la lógica de
  `cobrar()`).
- **Corrección 2026-12-28, "Volver a intentar" no dejaba cobrar de nuevo**:
  el dueño encontró, probando con una máquina real, que cancelar un cobro y
  presionar "Volver a intentar" siempre volvía a la misma pantalla de
  "Cobro cancelado correctamente" en vez de dejar enviar un cobro nuevo.
  Causa raíz: dejar `ventaUuidActual` estable entre reintentos (recién
  corregido arriba, necesario para la recuperación de huérfanos) tenía un
  efecto secundario no previsto — ese mismo valor seguía usándose
  literalmente como `external_reference` de CADA envío a la máquina, y como
  una orden cancelada conserva su `external_reference` para siempre (nunca
  se borra del historial), el siguiente intento con la misma uuid
  encontraba la orden ya cancelada (`crearPendiente()` la devuelve tal cual
  por el `UNIQUE`) en vez de abrir una de verdad. **Corregido**: cada clic
  de "Enviar a máquina" genera su propio `intento_id`
  (`app/views/pos/index.php::iniciarEnvioCobroPoint()`, `uuid4()` nuevo en
  cada llamada), que es el que viaja como `external_reference`/base del
  `X-Idempotency-Key` — `ventaUuidActual` deja de usarse para esto, sigue
  intacta solo para `cobrar()` y la recuperación por caja. Sin cambios de
  diseño visual, solo esta corrección funcional. **Probado con respuestas
  simuladas** (nunca contra la API real): 15 aserciones nuevas reproducen
  exactamente el escenario pedido — tres cancelaciones consecutivas sobre
  la misma venta, cada intento con su propio identificador (nunca
  reutilizado), los tres cancelados quedando en el historial sin ninguna
  venta asociada, y un cuarto intento aprobado que se consume y registra —
  confirmando al final exactamente una venta, nunca más de una.
- **Archivos**: `app/Models/MpPointOrden.php` (`necesitaAtencion()`,
  `mapearEstadoLocal()` con el estado `cancelando`, y la corrección de
  `intento_id` del 28: docblock de la clase y de `crearPendiente()`
  actualizados); `app/Controllers/PosApiController.php` (acción
  `punto_pendiente`, `refrescarOrdenSiActiva()`, refresco antes de bloquear
  en `punto_enviar_cobro` y en el reintento por intento repetido —
  `punto_enviar_cobro` recibe `intento_id` en vez de `uuid`); `app/views/
  pos/index.php` (persistencia de `ventaUuidActual` junto al carrito,
  `puntoRecuperado`, pantalla de recuperación, `cerrarModal()` con
  confirmación, `intento_id` propio en `iniciarEnvioCobroPoint()`);
  `lib/esquema.sql`/`migrar.php` (comentarios de `mp_point_orden`
  actualizados para reflejar que `external_reference` es el `intento_id`,
  no la uuid de la venta — sin cambios de columnas ni de esquema).

### Popup propio para confirmar la cancelación (2026-12-28)

Pedido del dueño tras confirmar que la cancelación y los reintentos ya
funcionaban bien: solo un ajuste visual, cambiar el `window.confirm()`
nativo del navegador (feo, no se puede personalizar) por un popup propio de
Minimark — mismo criterio ya usado antes en el POS para
`#modalDescartarTicket` (descartar un ticket en espera).

- **Capa propia, no pasa por `abrirModal()`/`modalActivo`**: a diferencia de
  `#modalDescartarTicket` (un `.pos-modal` más, mutuamente excluyente con
  cualquier otro), este popup (`#pntConfirm`/`#pntConfirmFondo`,
  `z-index` por encima de `#modalCobrar`) se muestra **encima** de Cobrar
  sin cerrarlo — necesario porque la ventana de seguimiento de atrás sigue
  viva (sondeo cada 3s) y debe poder reaccionar sola si el cobro se
  resuelve mientras la vendedora está decidiendo.
- **Diseño**: ícono de advertencia naranja (`icono('alerta')`, nuevo en
  `lib/ui.php`, mismo trazo que el ícono JS `sin_confirmacion` ya usado en
  la tarjeta de estado), título "¿Cancelar este cobro?", monto + nombre de
  la máquina, el mensaje "Se solicitará la cancelación del cobro. Los
  productos permanecerán en el carrito.", dos botones centrados
  ("Seguir esperando" gris / "Sí, cancelar cobro" rojo). Reusa variables ya
  compatibles con los 3 temas (`--pos-surface`, `--pos-pat-naranjo-*`,
  `--texto*`) y las clases `.btn.gris`/`.btn.rojo` de siempre — no hizo
  falta ningún override nuevo en `pos-temas.css`.
- **Dos disparadores, un solo popup** (`abrirConfirmarCancelarPunto(mixto,
  alConfirmar)`, con un callback que decide qué pasa al confirmar): el botón
  "Cancelar cobro(/anterior)" (`cancelarCobroPunto()`) y `cerrarModal()`
  cuando se intenta cerrar Cobrar con un cobro pendiente (Escape, clic en el
  fondo, el botón "Cancelar (Esc)" genérico) — este último, separado en
  `cerrarModalDeVerdad()` para no duplicar el resto de su lógica (temas,
  Reposición, Modificar cantidad), ejecuta la cancelación y recién después
  cierra la ventana de Cobrar de verdad.
- **Se cierra solo si el cobro se resuelve mientras está abierto**
  (`aplicarEstadoPunto()`, al llegar a cualquier estado final — aprobado,
  rechazado, cancelado, expirado -- revisa si el popup sigue abierto para
  ESE mismo cobro y lo cierra sin ejecutar la cancelación pendiente): nunca
  tiene sentido preguntar si cancelar algo que ya terminó, y la interfaz de
  abajo ya se actualizó sola.
- **Escape cierra solo el popup, nunca Cobrar**: el manejador global de
  teclado revisa primero si este popup está abierto: si lo está, Escape lo
  cierra (sigue esperando el pago) sin tocar `modalActivo`/Cobrar.
- **Nunca se superpone mal**: al tener su propio fondo oscurecido de punta a
  punta con `z-index` mayor, cualquier clic en lo que se ve detrás (Cobrar)
  lo intercepta este popup primero — no hay forma de tocar algo de la
  ventana de atrás mientras está abierto.
- **Sin cambios de lógica**: cobro, cancelación, recuperación de huérfanos y
  reintentos (`intento_id`) siguen exactamente igual — esto solo cambia
  CÓMO se pide la confirmación, nunca qué pasa después de darla.
- **Probado visualmente** (sin cobros reales): insertando una orden de
  prueba en la base de datos local ligada a la caja real (nunca se
  confirmó "Sí, cancelar cobro" de verdad, para no generar tráfico hacia
  Mercado Pago) — los 3 temas visuales + 375px, Escape cerrando solo el
  popup y dejando Cobrar abierto, y el cierre automático del popup al
  simular que el cobro se resuelve (rechazado) mientras estaba abierto,
  volviendo a mostrar la tarjeta de estado real sin pedir nada.
- **Archivos**: `lib/ui.php` (ícono `alerta`); `app/views/pos/index.php`
  (`#pntConfirm`/`#pntConfirmFondo`, `abrirConfirmarCancelarPunto()`/
  `cerrarConfirmarCancelarPunto()`, `cerrarModal()` dividido en
  `cerrarModalDeVerdad()`, Escape); `assets/estilo.css` (`.pnt-confirm-*`).

### Validación del medio de pago real (2026-12-29)

**Bug grave encontrado en pruebas físicas** con la terminal Newland N950 en
modo PDV: el modal "Cobrar" de Minimark solo tiene un botón "Tarjeta", pero
la terminal física le ofrece al cliente 3 opciones (Tarjetas/Efectivo/Código
QR, es el comportamiento normal del modo PDV). Si el cliente elegía
**Efectivo**, la terminal igual confirmaba la operación (`status=processed`)
y Minimark la registraba como pagada con tarjeta — porque `status`/
`status_detail` a nivel de **orden** de Mercado Pago nunca indican el medio
real, solo si la transacción terminó de procesarse. El medio real vive
**anidado**, en `transactions.payments[0].payment_method` (`type`/`id`), y
hasta esta corrección `lib/mercadopago_point.php` nunca lo leía.

- **`MEDIOS_TARJETA_VALIDOS`** (`App\Models\MpPointOrden`): `credit_card`,
  `debit_card`, `prepaid_card`. Prepago tiene su propio valor desde abril
  2025 (antes podía llegar marcada como crédito o débito según el emisor —
  por eso esos dos siguen aceptados tal cual, además de `prepaid_card`).
  `qr`/`account_money`/`ticket`/`bank_transfer`/un valor no informado
  **nunca** cuentan como tarjeta.
- **`mapearEstadoLocal()` ahora exige medio Y monto** cuando
  `mp_status='processed'`: solo pasa a `aprobada` si `payment_method.type`
  está en la lista blanca **y** el monto que reporta la API coincide con el
  esperado (tolerancia < $1, redondeo CLP). Cualquier otro caso —medio
  desconocido, efectivo, QR, o un monto que no calza— cae en el estado
  nuevo **`revisar_medio`**: la venta **nunca** se registra sola desde ahí
  (`MpPointOrden::consumir()` sigue exigiendo `estado='aprobada'`, sin
  cambios), se le muestra a la vendedora un mensaje claro de por qué, y la
  orden queda intacta para que un admin la revise contra Mercado Pago —
  nunca se pierde ni se borra. Fail-closed a propósito: mientras no se
  informe el medio, nunca se aprueba a ciegas.
- **Aplica por igual a Tarjeta sola y a Mixto**: las dos pasan por la misma
  acción `punto_enviar_cobro` y el mismo `mapearEstadoLocal()` — no hizo
  falta ningún código separado.
- **`revisar_medio` es un estado final más** (agregado a `ESTADOS_FINALES_PUNTO`
  en el POS y a los 3 arrays `$finales` de `PosApiController` que deciden
  cuándo dejar de volver a consultar la API): nunca se vuelve a sondear
  solo (el estado de Mercado Pago ya no va a cambiar), pero sigue bloqueando
  la caja y reapareciendo en la recuperación de cobros huérfanos
  (`necesitaAtencion()`/`activaParaCaja()`, sin cambios en sus listas de
  exclusión) hasta que alguien lo resuelva.
- **8° estado visual** (`PNT_ICONOS`/`estadoPuntoInfo()` en
  `app/views/pos/index.php`): naranjo (`pat-naranjo`, cero CSS nuevo), ícono
  propio (tarjeta + signo de interrogación), mensaje explícito (ej. "El
  cliente pagó con Código QR, no con tarjeta..."). Botón mostrado: "Volver a
  intentar" (mismo botón ya existente para rechazada/cancelada/expirada) —
  nunca un "Reintentar" automático, porque la plata del cobro anterior ya
  podría haberse movido por otro medio y hay que revisarlo primero.
- **Corrección de paso, aplica también a rechazada/cancelada/expirada**:
  `mostrarPuntoRecuperado()` (recuperación de cobros huérfanos) no mostraba
  el botón "Volver a intentar" para ningún cobro final-pero-no-aprobado
  recuperado (solo para uno recién resuelto en vivo, vía
  `aplicarEstadoPunto()`) — Escape seguía funcionando para salir, pero sin
  una salida clara en pantalla. Corregido para que ambos caminos se
  comporten igual.
- **`expiration_time` explícito (punto 7 del dueño)**: la documentación
  encontrada sobre el valor por defecto de Mercado Pago es contradictoria
  entre países/versiones de la API (15 segundos / 15 minutos), y el rango
  permitido documentado es de 30 segundos a 3 minutos. En vez de confiar en
  un default no confirmado, `punto_enviar_cobro` manda explícitamente
  `'PT3M'` (el máximo del rango) — le da al cliente tiempo real para sacar
  y acercar su tarjeta, sin depender de qué límite aplique en la práctica.
  Evaluarlo con una prueba física real antes de confiar en que 3 minutos es
  siempre suficiente (o demasiado) para el flujo de un almacén de barrio.
- **Columnas nuevas** en `mp_point_orden`: `mp_payment_method_tipo`,
  `mp_payment_method_id` (el `type`/`id` crudo de la API, para diagnóstico y
  auditoría) y `mp_payment_monto` (lo que la API reportó como pagado, para
  compararlo con lo esperado) — migración aditiva en `lib/esquema.sql` y
  `migrar.php`, aplicada en el ambiente local.
- **Probado con 37 aserciones automatizadas, sin red ni cobros reales**
  (transporte simulado, mismo patrón que las pruebas anteriores de este
  módulo): los 3 medios válidos (débito/crédito/prepago, incluida una
  prepago marcada como crédito por compatibilidad), efectivo/QR/cuenta
  Mercado Pago/transferencia cayendo en `revisar_medio`, un monto que no
  calza cayendo en `revisar_medio` aunque el medio sea válido, tolerancia
  de redondeo CLP, `consumir()` rechazando una orden en `revisar_medio` y
  aceptando una aprobada de verdad exactamente una vez, Mixto con la misma
  protección, y el escenario completo pedido (3 cancelaciones + una
  aprobación real, una sola venta registrada). Verificado también a mano en
  el navegador: una orden en `revisar_medio` se recupera, se ve con su
  propio color/ícono/mensaje, y "Volver a intentar" regresa a la pantalla
  de selección de máquina sin errores — sin confirmar nunca un cobro real.
- **Pendiente, a cargo del dueño**: probar en la máquina física 334 que el
  medio real (`payment_method.type`) efectivamente viaja así de informado
  la PRIMERA vez que la orden llega a `processed` para un pago con tarjeta
  de verdad (débito y crédito) — si llegara a venir vacío en la práctica
  por algún retraso de la propia API, la próxima consulta (`punto_estado`,
  cada pocos segundos) lo volvería a evaluar solo y terminaría aprobando
  igual, pero conviene confirmarlo con una prueba real antes de la marcha
  blanca.
- **Archivos**: `lib/mercadopago_point.php` (`mpp_crear_orden()`/
  `mpp_consultar_orden()` ahora devuelven `payment_method_tipo`/
  `payment_method_id`/`payment_monto`); `app/Models/MpPointOrden.php`
  (`MEDIOS_TARJETA_VALIDOS`, `mapearEstadoLocal()`, `marcarEnviada()`/
  `actualizarDesdeApi()`, `mensajeRevisarMedio()`); `app/Controllers/
  PosApiController.php` (los 3 lugares que llaman a `mpp_consultar_orden()`/
  `marcarEnviada()` ahora pasan el medio/monto; `expiration_time='PT3M'`);
  `app/views/pos/index.php` (8° estado visual, corrección de
  `mostrarPuntoRecuperado()`); `lib/esquema.sql`/`migrar.php` (3 columnas
  nuevas en `mp_point_orden`).

### Etapa 2: efectivo + IVA seleccionable (2026-12-29)

Pedido explícito del dueño, tras confirmar físicamente (con un script de
prueba independiente, fuera de este repo) que Mercado Pago Point en Chile
acepta cobrar en **efectivo** y que se le puede indicar la **condición
tributaria** (Afecta IVA 19% / Exenta IVA 0%) de cada orden. Objetivo: que
las vendedoras puedan cobrar en efectivo o tarjeta eligiendo la condición
tributaria desde la ventana Cobrar, sin escribir montos en la máquina ni
reconfigurarla a mano. **Reutiliza deliberadamente toda la infraestructura
ya construida para Point (idempotencia, recuperación de cobros huérfanos,
validación del medio real)** — la columna `medio` nueva en `mp_point_orden`
(`'tarjeta'`\|`'efectivo'`) hace que el MISMO modelo sirva para los dos, en
vez de duplicar un sistema paralelo.

- **`taxes` SIEMPRE se manda en la raíz del cuerpo de la orden**
  (`lib/mercadopago_point.php::mpp_crear_orden()`), nunca anidado dentro de
  `transactions.payments[]` — confirmado por la prueba física del dueño.
  Se manda **incluso cuando el negocio no activó el selector de IVA**: en
  ese caso se fuerza `payment_taxable_iva` (Afecta) explícitamente, nunca se
  omite el campo (para no depender de qué asuma Mercado Pago por defecto, un
  comportamiento no confirmado). `mpp_payer_condition('afecta'|'exenta')`
  hace la traducción (`payment_taxable_iva`/`payment_exempt_iva`).
- **Efectivo vía Point manda `config.payment_method.default_type = 'cash'`**
  — confirmado por la misma prueba física que esto SÍ funciona en Chile
  (una investigación anterior, basada en documentación de otros países,
  había concluido erróneamente que "cash" no era válido). Para tarjeta
  nunca se manda `payment_method` (se omite por completo), para seguir sin
  forzar débito/crédito/prepago.
- **Impresión del comprobante del vendedor, ahora configurable**: antes
  `print_on_terminal` estaba fijo en `'no_ticket'` sin ningún interruptor;
  ahora lo decide `NegocioMercadoPago::printAutomaticoPara()` por negocio
  (`'seller_ticket'` si está activado, `'no_ticket'` por defecto) — aplica
  por igual a órdenes de tarjeta y de efectivo.
- **3 interruptores nuevos en `negocio_mercadopago`**, cada uno
  independiente a propósito (mismo criterio que `point_activado`):
  `point_cash_activado` (cobro en efectivo por Point), `point_iva_seleccionable`
  (la vendedora puede elegir Afecta/Exenta desde Ventas — si está
  desactivado, toda venta se manda como Afecta), `point_print_automatico`.
  Un negocio puede activar efectivo sin activar tarjeta por Point o
  viceversa, pero ambos comparten las MISMAS máquinas sincronizadas
  (`mp_point_terminal`) y la misma predeterminada por caja
  (`caja_terminal_predeterminada`) — `PosController::index()` arma
  `$pointTerminales` una sola vez si cualquiera de los dos está activado.
- **Ventana Cobrar — interruptor Afecta/Exenta** (`#ivaFila`, solo si
  `point_iva_seleccionable`): 2 botones siempre visibles junto a las formas
  de pago (Opción A, elegida por el dueño entre 2 maquetas revisadas antes
  de implementar — la otra alternativa, una pastilla desplegable, se
  descartó por costar 2 toques para cambiar). Visible solo para
  Efectivo/Tarjeta (Transferencia/Fiado/Mixto no mandan ninguna orden con
  condición tributaria — Mixto queda **intacto a propósito**: su parte en
  tarjeta por Point sigue sin este selector, se manda como Afecta por
  defecto, igual que si la función no existiera). Arranca en Afecta en cada
  venta nueva (`abrirCobrar()`), se conserva durante los reintentos de la
  misma venta (nunca se resetea dentro de `cobrar()`), y se bloquea
  mientras hay un cobro Point pendiente (`bloquearControlesPorPunto()`,
  mismo candado que ya tenían las formas de pago).
- **Ventana Cobrar — Efectivo por Point, un solo paso** (`#bloqueEfectivoPoint`
  dentro de `#bloqueEfectivo`, solo si `point_cash_activado`): a propósito
  **NO tiene su propio botón "Enviar a máquina"** como Tarjeta — el botón
  **Cobrar/F2 hace todo el proceso de una vez** (pedido explícito del
  dueño): valida el efectivo recibido como siempre, envía el cobro a la
  máquina y espera la confirmación corta del servidor (mismo mecanismo de
  reintentos ya usado para tarjeta), y **registra la venta en efectivo pase
  lo que pase con Mercado Pago** — el dinero ya está físicamente en la caja
  antes de llamar a la máquina, así que nunca tiene sentido bloquear el
  cobro por esto. "Pagó con"/"Su cambio" **quedan siempre visibles** durante
  todo el proceso (a diferencia de Tarjeta, que sí oculta el resto de la
  ventana) — pedido explícito para que la vendedora pueda entregar el
  vuelto sin perder esa información.
  - Si la caja tiene una máquina predeterminada configurada, se muestra solo
    una **nota compacta de 1 línea** ("Al presionar Cobrar se enviará el
    pago en efectivo a {máquina}") en vez de un selector completo — ahorra
    espacio vertical; el `<select>` (oculto) sigue existiendo en el DOM para
    que `procesarEfectivoPoint()` lea su valor igual, y se muestra de verdad
    solo si la caja no tiene predeterminada.
  - **`efectivoPointUltimo`** (variable JS nueva, análoga a `puntoOrden` pero
    mucho más simple): si registrar la venta falla DESPUÉS de que la
    máquina ya aprobó el cobro, un reintento de la vendedora reutiliza ese
    mismo resultado en vez de mandar una segunda orden real a la máquina.
  - **`MpPointOrden::vincularSinConsumir()`** (nuevo, solo para efectivo):
    cuando la orden no llegó a `'aprobada'` (rechazada/`revisar_medio`/
    `error_conexion`/`conflicto_pendiente`/etc.), la venta en efectivo se
    registra igual (`lib/pos.php::registrar_venta()`) y la orden queda
    **vinculada a esa venta sin marcarse como verificada** — deja un rastro
    trazable para que un admin la revise después contra Mercado Pago, sin
    inventar una verificación que no ocurrió
    (`venta_pagos.verificado_automaticamente` sigue en 0). Para tarjeta esto
    **nunca pasa** — una orden de tarjeta que no llegó a aprobada nunca
    tiene una venta esperándola (la vendedora cobra manualmente en su
    lugar), así que se mantiene el comportamiento exacto de antes.
  - **Validación del medio real, extendida a efectivo**: igual filosofía que
    la ya existente para tarjeta — `MpPointOrden::MEDIOS_EFECTIVO_VALIDOS`
    (`['cash']`, confirmado por la prueba física del dueño, a reconfirmar en
    la primera prueba dentro de Minimark) se compara contra
    `payment_method.type` antes de aceptar `'aprobada'`; cualquier otro
    medio (tarjeta, QR, cuenta Mercado Pago) cae en `'revisar_medio'` igual
    que hoy para tarjeta, con un mensaje que menciona qué medio sí se
    detectó.
  - **Órdenes huérfanas de efectivo**: `abrirCobrar()` ahora dispara
    `consultarPendientePunto()` también cuando `POINT_CASH_ACTIVO` (antes
    solo con `POINT_ACTIVO`), para que una orden de efectivo que haya
    quedado "pendiente" por una caída del servidor a mitad del sondeo se
    refresque sola contra la API real la próxima vez que se abre Cobrar
    (sin esto, `MpPointOrden::activaParaCaja()` podría seguir bloqueando
    intentos nuevos indefinidamente) — a propósito **sin** una pantalla de
    recuperación propia para efectivo (innecesaria: el flujo nunca deja un
    cobro "a medias" visible más de los ~12s que ya dura el envío).
- **Advertencia de condición tributaria** (`MpPointOrden::advertenciaTaxes()`,
  mismo criterio que la Verificación de transferencias): si Mercado Pago
  confirma una condición tributaria distinta a la pedida, o no la informa,
  `mensaje_error` queda con un aviso explícito que el POS muestra como
  `toast()` aparte (nunca reemplaza la tarjeta verde de "Pago aprobado" —
  solo se agrega al lado). Se lee de `taxes[0].payer_condition` en la
  respuesta de Mercado Pago (`mpp_crear_orden()`/`mpp_consultar_orden()` ya
  lo devuelven como `taxes_payer_condition`).
- **Altura de la ventana Cobrar, ajustada**: `.pos-modal-cobrar` pasó de
  460px a 530px fijos — el alto original no dejaba ningún margen (medido
  con el navegador: 0px de sobra antes de este cambio), así que el
  interruptor de IVA + el bloque de efectivo/tarjeta por Point generaban
  scroll interno en `.cobrar-dinamico`. Verificado sin overflow en los 3
  temas visuales, en los estados más altos (Tarjeta con selector de
  máquina, Efectivo procesando el cobro) — con una vista previa estática
  temporal que cargaba `assets/estilo.css`/`pos-temas.css` reales (mismo
  patrón ya usado en el rediseño de Point de 2026-12-27), borrada al
  terminar, nunca llegó a `git status`.
- **Configuración** (`negocio_form.php`, sección nueva "Efectivo y condición
  tributaria"): hoy son 3 interruptores en la sección "Configuración de
  cobros" (ver «Ficha Editar negocio» más abajo). Sin permiso nuevo (configurar sigue siendo
  `negocios`, solo admin).
- **Registro en `venta_pagos`**: columna nueva `condicion_tributaria`
  (`'afecta'`\|`'exenta'`\|NULL) para Efectivo/Tarjeta cuando el negocio
  tiene el selector activado (NULL para Transferencia/Crédito y para quien
  no usa esta función) — el servidor **siempre** revalida/fuerza la
  condición efectiva antes de guardar, nunca confía en lo que mande
  el navegador si `point_iva_seleccionable` está desactivado.
- **Pruebas realizadas**: `scripts/prueba_mercadopago_point_etapa2.php`
  (nuevo, mismo patrón que `scripts/prueba_avisos.php` — transacción que
  siempre se revierte, nunca toca datos reales), **47/47 aserciones
  correctas**: cuerpo de la orden (`taxes` en la raíz, nunca dentro de
  `payments`; `default_type` solo para efectivo; `print_on_terminal`
  configurable), `mapearEstadoLocal()` con las 2 listas de medios válidos,
  `crearPendiente()`/`marcarEnviada()` guardando medio/condición,
  advertencia de condición tributaria (coincide/no coincide/no informada),
  `registrar_venta()` con efectivo aprobado (se consume, verificado=1) y
  efectivo no aprobado (se vincula sin consumir, verificado=0, la venta se
  registra igual), regresión de tarjeta (una orden rechazada nunca se
  vincula a ninguna venta, a diferencia de efectivo), `anular_venta()`
  liberando el vínculo sin reembolsar, y los 3 interruptores nuevos de
  `NegocioMercadoPago`. **No probado con credenciales ni máquinas reales**
  (fuera del alcance de esta sesión, a propósito) — pendiente que el dueño
  haga la primera prueba física dentro de Minimark (ya había validado el
  comportamiento de Mercado Pago con un script de prueba aparte, fuera de
  este repo, antes de pedir esta implementación).
- **Archivos**: `lib/esquema.sql`/`migrar.php` (las 6 columnas nuevas:
  `negocio_mercadopago.point_cash_activado`/`point_iva_seleccionable`/
  `point_print_automatico`, `mp_point_orden.medio`/`condicion_tributaria`,
  `venta_pagos.condicion_tributaria`); `lib/mercadopago_point.php`
  (`mpp_payer_condition()`, `mpp_crear_orden()` con `taxes`/`default_type`/
  `print_on_terminal`, `taxes_payer_condition` en la respuesta);
  `app/Models/MpPointOrden.php` (`MEDIOS_EFECTIVO_VALIDOS`,
  `vincularSinConsumir()`, `advertenciaTaxes()`, medio/condición en
  `crearPendiente()`/`marcarEnviada()`/`actualizarDesdeApi()`/
  `mapearEstadoLocal()`); `app/Models/NegocioMercadoPago.php` (3
  interruptores nuevos); `app/Controllers/PosApiController.php`
  (`punto_enviar_cobro` con `medio_pago`/`condicion_tributaria`, `cobrar`
  con `condicion_tributaria` por pago); `app/Controllers/PosController.php`
  (`$pointCashActivo`/`$pointIvaSeleccionable`); `app/Controllers/
  NegociosController.php` + `app/views/negocios/formulario.php` (sección
  nueva); `app/views/pos/index.php` (HTML+JS: `#ivaFila`,
  `#bloqueEfectivoPoint`, `procesarEfectivoPoint()`,
  `continuarRegistroVenta()` extraído de `cobrar()`); `lib/pos.php`
  (`registrar_venta()` con `condicion_tributaria` + `vincularSinConsumir()`
  para efectivo); `assets/estilo.css`/`assets/pos-temas.css` (`.iva-btn`,
  `.cobrar-efectivo-point`, `.pnt-maquina-nota`, alto de
  `.pos-modal-cobrar`); `scripts/prueba_mercadopago_point_etapa2.php`
  (nuevo).

## Ficha «Editar negocio» (rediseño 2026-12-29)

`negocio_form.php` es **un único formulario con secciones plegables**
(`<details>` nativo, independientes): Información del negocio, Conexión con
Mercado Pago, Verificación de transferencias, Máquinas de pago, Configuración
de cobros y Configuración avanzada (Webhooks). Cada encabezado muestra resumen
y estado aun cerrado; el navegador recuerda cuáles quedaron abiertas
(`localStorage`, por negocio). Al crear un negocio solo existe la primera.
Solo cambió la pantalla: los modelos, `lib/mercadopago*.php` y el POS no se
tocaron.

- **Archivos propios**: `assets/negocio-form.css` (todo con prefijo `.nf-`) y
  `assets/negocio-form.js`, cargados solo por esta vista — un cambio acá no
  alcanza a ninguna otra pantalla. Se retiraron de `estilo.css` las reglas
  `.contenido-negocio`/`.form-pagina-negocio`/`.panel-datos-negocio`, que solo
  usaba la versión anterior.
- **Un solo "Guardar cambios"** (acción `guardar_cambios`,
  `NegociosController::guardarCambios()`): reemplaza a `activar_*`/
  `desactivar_*`, `guardar_mp_ventana`, `guardar_terminal_nombre`,
  `toggle_terminal_habilitada` y `guardar_terminal_predeterminada`. El
  navegador manda **solo los campos que cambiaron** (ausente = no tocar); el
  servidor valida todo primero y escribe en **una transacción**: nunca queda
  guardada la mitad. La auditoría conserva una línea por cambio, con los mismos
  nombres de acción de antes.
- **Acciones con botón propio** (`accionMercadoPago()`), porque hablan con la
  API o reemplazan una credencial: `probar_conexion` (prueba cuenta **y**
  máquinas de una vez, reemplaza a `probar_mp`/`probar_point`),
  `guardar_mp_token`, `sincronizar_terminales`, `cambiar_modo_terminal`,
  `guardar_point_webhook_secret`.
- **Sin recargar ni perder lo editado**: el JS manda `X-Requested-With: fetch`
  y recibe `{ok, tipo, mensaje, campo}`; después pide la página de nuevo y
  reemplaza los trozos `[data-region]`. "Pendiente" = valor actual distinto del
  valor por defecto del HTML (que siempre es lo guardado), así una acción nunca
  borra cambios de otra sección. Al agregar un campo basta con darle `name` y
  manejarlo en `guardarCambios()`; si un texto depende de lo guardado, va en un
  `data-region`. Sin JavaScript, el formulario se envía normal (flash +
  redirección).
- **Credenciales**: los campos de token y clave de Webhooks no llevan `name`
  (`data-suelto`): nunca viajan con "Guardar cambios" y siguen sin mostrarse.
  Si falla la validación de un token nuevo y ya había uno, no se altera el
  resultado de la última prueba del token vigente (antes la ficha pasaba a "No
  conectado" aunque el token activo siguiera bien).
- **Máquinas fuera de modo PDV** (ej. `STANDALONE`): se destacan en ámbar, en el
  resumen y en su tarjeta, porque no reciben cobros enviados desde Ventas.

## Listado «Negocios» (rediseño 2026-12-29)

`negocios.php` muestra la **configuración** de cada negocio en modo de
**consulta** (solo admin, permiso `negocios`): los cambios se hacen en
`negocio_form.php`. La información comercial (ventas al momento) quedó
reservada para el futuro Inicio, ver `docs/propuestas/`.

- **Tarjeta cerrada**: ícono con el color del negocio, nombre, RUT, estado,
  contacto, tres cifras (facturas, cajas abiertas, máquinas en PDV) y
  verificación de transferencias. Un dato que falta se dice ("Sin correo") en
  vez de omitirse, para que las tarjetas queden alineadas entre sí. **«Ver
  detalles»** despliega conexión con Mercado Pago, cobros por máquina,
  máquinas, cajas y otros datos.
- **Archivos propios**: `assets/negocios-lista.css` (prefijo `.ng-`) y
  `assets/negocios-lista.js`, cargados solo por esta vista. Los tamaños
  responden al ancho de la tarjeta (`@container`), no al de la pantalla. Se
  retiraron de `estilo.css` `.grid-negocios`/`.negocio-card`/`.nc-*`, que solo
  usaba la versión anterior. Ícono nuevo `tienda` en `lib/ui.php`.
- **Datos**: `Negocio::listadoConfiguracion()` (reemplaza a
  `listadoConConteos()`) hace siempre **7 consultas**, sin importar cuántos
  negocios haya; al agregar un dato, traerlo agrupado para todos y nunca dentro
  de un ciclo. De las credenciales solo pregunta si existen (`IS NOT NULL`):
  nunca se traen. `NegociosController::resumenDe()` lo traduce a textos.
- **Nunca llama a Mercado Pago**: la conexión dice "Configurada" + fecha de la
  última prueba guardada, no "Conectado". El modo PDV es el de la última vez que
  se actualizó la lista de máquinas en la ficha.
- **Un cobro por máquina figura "Activado" solo si puede funcionar**:
  interruptor + credenciales + máquina habilitada (lo mismo que exige
  `PosController`) y en modo PDV. Si no, dice en ámbar qué falta y suma al
  número junto a «Ver detalles» (un negocio inactivo no suma).
- **Cajas**: no existe una tabla de cajas; son las 3 opciones fijas de "Abrir
  caja" (`NegociosController::CAJAS`) más cualquier otro nombre con máquina
  predeterminada o abierto en ese momento.

## Protección de las ventas pendientes (2026-12-29)

**Regla de oro**: una venta sale de la cola del navegador SOLO cuando el
servidor confirma que quedó **registrada** (`venta.id`) o **resguardada**
(`revision: true`). Nunca se decide por el texto de un error. Reemplaza lo que
decían «Atribución de ventas offline» y «Gestión de ventas pendientes de
revisión» sobre `sincronizarCola()` y «solo consulta/descarte».

- **`assets/pos-pendientes.js`** (`MMPendientes`): cola + red, compartido por
  `pos.php` (incrustado con `readfile`, para que la copia sin internet nunca
  quede sin él) y `caja.php` (como archivo). Guarda con `durability: strict` y,
  si IndexedDB falla o se traba (plazo de 4 s), en `localStorage`.
  `pedir()` clasifica los errores en `red | tiempo | servidor | sesion | caja |
  rechazo | cancelado`.
- **`sincronizar()`**: de a una, en orden, con Web Lock `minimark-cola` (una sola
  pestaña). Sin conexión, sesión vencida o sin caja: corta y espera. Error de UNA
  venta: anota la falla, espera 30 s · 2ⁿ (tope 15 min) y **sigue con las
  demás**. Tras 5 fallas (o un rechazo) y si el registro normal vuelve a fallar,
  pide `resguardar: true`: así no se reintenta para siempre.
- **Acción `cobrar`** (`PosApiController::cobrar()`), en este orden: 1) ¿el `uuid`
  ya está en `ventas` o `ventas_revision`? → se confirma, aunque la caja se haya
  cerrado; 2) ¿de quién es? (`Venta::atribuir()`); 3) registrar. Una venta
  `diferida` que el negocio rechaza se resguarda sola; una en vivo devuelve el
  error para corregir. Mismo `uuid` con otro importe: 409 `uuid_usado` en vivo,
  resguardo con `uuid` derivado si es diferida.
- **Manda lo que pagó el cliente**: la caja envía `total_linea` y `promocion_id`
  por línea; `calcular_lineas_venta()` los respeta. Costo y proveedor los pone el
  servidor. Si el precio, la promoción o el producto cambió, la venta se registra
  igual y se anota una fila `tipo = 'diferencia'`.
- **`ventas_revision`**: columnas nuevas `tipo` (`bloqueada` | `diferencia`),
  `venta_id`, `intentos`, `ultimo_intento_en`, `ultimo_error`; estados
  `pendiente | registrada | revisada | descartada`. Auditoría → «Ventas por
  revisar» permite **Reintentar** (`VentaRevision::reintentar()`: bloquea la
  fila, usa la caja, vendedora, fecha y precios originales, no duplica) y «Está
  bien» para una diferencia. Todo queda en `auditoria`.
- **Caja original cerrada**: no se reintenta (descuadraría un corte ya emitido).
  Un administrador la registra con «Regularizar» (sección siguiente) o la descarta.
- **Cierre de caja** (`caja/index.php`): al entrar intenta subir la cola; si
  queda algo, avisa y exige marcar «Entiendo que...». Nunca bloquea el cierre.
  `CajaController::avisoVentasSinRegistrar()` lo deja en la nota y en Auditoría.
- **Dos pestañas**: la primera usa el carrito `carrito`, la segunda `carrito2` y
  parte vacía (Web Locks `minimark-pos-1/2`): nunca comparten el `uuid`.

### Catálogo del POS

- `cat_estado` (firma, fecha) se escribe en la **misma transacción** que los
  productos; `cat_promos_<negocio>` guarda promociones y hora de la última
  comprobación. `firmaCatalogo` describe lo que esa pestaña tiene en memoria.
- Comprueba cada **60 s** solo si la pestaña está a la vista, y al volver de
  suspensión, pestaña inactiva, celular bloqueado o sin red. Consulta una pestaña
  (`minimark-catalogo`) y avisa a las demás por `BroadcastChannel`. Si falla:
  10, 30 y 60 s. Una descarga incompleta, dañada o inesperadamente vacía **no
  reemplaza** la copia (`descargaValida()`).
- `firma_catalogo()` es un hash del contenido (`v2-`). Las promociones viajan en
  cada comprobación, con las que empiezan en los próximos 7 días y sus fechas:
  empiezan y vencen solas, también sin internet.
- **Sin costos ni proveedor**: ni `catalogo`, ni `buscar`, ni los tickets en
  espera los envían. Los cálculos internos siguen en el servidor.
- **El ticket no se mueve solo**: cada línea conserva su precio y promociones
  (`l.promos`). Si algo cambió, `avisoDeLinea()` lo dice bajo el nombre.
- **Descargas parciales**: NO implementadas; el dueño decidió dejarlas para el futuro
  (ver `docs/POS_DISENO.md`, sección 5).

### Indicadores del POS

Barra de estado, componentes `.pos-aviso-est` (`.pae-*`) y `.pos-estado-sync`:

| Situación | Se ve |
|---|---|
| Todo bien, comprobando o falla momentánea | Solo «Conectado» |
| Más de 15 min sin verificar, con conexión | 🟡 Precios sin verificar · Reintentar |
| No hay lista de productos | 🔴 Sin lista de productos · Reintentar |
| Equipo sin red | Sin conexión · Precios de las HH:MM |
| Hay red, Minimark no contesta | Sin respuesta del servidor · Precios de las HH:MM |
| Vuelve | Conexión recuperada (4 s) |
| Ventas en cola | 🟡 N ventas pendientes de sincronización |
| Con problemas o resguardadas | 🔴 N ventas requieren revisión |

La conexión se decide por si el servidor **contesta** (`servidorRespondio()` /
`servidorFallo()`), no por `navigator.onLine`: dos fallas seguidas la dan por
caída y se pregunta con `ping` cada 15 s. Usar siempre `servidorDisponible()`.
Ocultos no ocupan espacio. No agregar toasts que repitan lo mismo.

**Pruebas**: `scripts/prueba_ventas_pendientes.php` (39 comprobaciones; escribe
ventas ficticias, por eso solo acepta 127.0.0.1 y una base con «prueba» en el
nombre).

## Ventas fuera de cierre (2026-12-30)

Venta en revisión cuya caja **ya se cerró**: un administrador la registra después,
desde Auditoría → «Ventas por revisar» → **Regularizar**. Lógica en
`App\Models\VentaFueraCierre` (`preparar`, `regularizar`, `conciliar`).

- **La venta** queda en `ventas` con su `fecha`, `negocio_id`, `caja_sesion_id` y
  `usuario_id` originales. **El corte y el turno cerrados no se modifican nunca**,
  tampoco la caja abierta hoy. No llama a Mercado Pago ni emite boleta.
- **Tabla `ventas_fuera_cierre`** (`venta_id` es la clave: una venta se regulariza
  una vez): quién y cuándo, corte, efectivo, `posterior_cierre`, inventario omitido
  y conciliación. Los nombres se copian porque los usuarios se borran de verdad;
  por lo mismo `ventas_revision` tiene `responsable_nombre` y `vendedora_nombre`.
- **REGLA PARA INFORMES**: los que suman `cortes` (Inicio, panel del negocio, por
  categoría, gráfico) deben sumar **además** `VentaFueraCierre::sumas()`, por la
  fecha original de la venta. Los que leen `ventas` ya la incluyen: no sumarla otra
  vez. Regularizar puede cambiar el total de un mes pasado; es lo correcto.
- **Conciliación del efectivo**: diferencia del corte − efectivo de estas ventas
  (sobrante 5.000 − 5.000 = cuadra). Se calcula y se muestra en `corte.php`; no se
  escribe en el corte. Estados `pendiente | en_caja | no_en_caja` (exige nota) `|
  no_aplica` (sin efectivo). Lo vendido después de cerrar no entra en el cálculo.
- **Inventario**: descuenta una vez, con su motivo en el kardex. Si el producto se
  contó o ajustó después de la venta, el administrador marca si ya quedó con su
  cantidad real, para no descontarlo dos veces.
- **Duplicados**: `FOR UPDATE` sobre la fila y la caja, `ventas.uuid` único y
  `exigirPagosLibres()` (un pago de Mercado Pago ya asociado a otra venta la
  bloquea). Si en 24 h hubo otra venta igual, solo avisa: decide la persona.
- **Caja abierta** → «Reintentar»; **cerrada** → «Regularizar». Exige `rol = admin`
  en el modelo, no solo en la pantalla.
- **Descartar no borra**: la fila queda completa, con motivo y responsable.
- **Prueba**: `scripts/prueba_fuera_de_cierre.php` (54 comprobaciones, mismas
  condiciones). Prueba manual: `docs/PRUEBAS_MANUALES.md`.

## Costos, IVA y ganancia (2026-12-30)

Corrige los ocho puntos de `docs/propuestas/auditoria-costos-iva.md`. Sin cambios de base de datos.
- **Regla**: todo costo se guarda **neto**; todo precio de venta incluye IVA. Costo NULL o 0 significa
  «sin costo registrado», nunca «gratis».
- **Ganancia**: solo `ganancia_de_turno()` (`lib/pos.php`), por línea: venta sin IVA − costo guardado al
  vender. Manda la condición con que se cobró (`venta_pagos.condicion_tributaria`); con pago mixto se
  reparte por monto; sin condición (transferencia, fiado) decide `venta_items.afecto_iva`. En un cobro
  aprobado por la máquina se guarda la condición de la orden, no la que diga el navegador.
- **Sin costo**: esas líneas quedan fuera. `ganancia_parcial` y `ventas_sin_costo` lo avisan; si ninguna
  tiene costo, `ganancia` es NULL. Nada de esto se envía a la caja.
- **`cortes.ganancia`** es correcta solo desde este cambio y no indica si es parcial. Los cierres
  anteriores no se recalcularon. Ninguna pantalla la muestra: para mostrar ganancia, usar
  `ganancia_de_turno()`, que se calcula desde las ventas y sirve también para turnos antiguos.
- **Balance** (Inicio, panel del negocio) no cambió: es movimiento de dinero, con IVA.
- **Excel**: `numero_escrito()` (`lib/ui.php`) entiende coma o punto decimal. El costo se importa y exporta
  con centavos; la venta, en pesos. El archivo no dice si el costo trae IVA: la pantalla pide neto.
- **Compras**: se indica si los costos son netos o con IVA y se guardan netos. `leer_lineas_compra()`
  rechaza todo si una línea no se entiende, y lo escrito se conserva. No cambia el costo del producto.
- **Calculadora**: al reabrir, recupera el costo en pesos con IVA del que salió el neto, así que sugiere
  lo mismo (1.800.000 combinaciones sin diferencias).
- **Cantidades** (Compras e Inventario: ajuste, merma, mínimo y conteo): una sola función,
  `leer_cantidad()` (`lib/pos.php`). «1.5» y «1,5» son uno y medio, hasta 3 decimales; «1.500» se rechaza
  por ambiguo. Solo «Sumar/restar» y merma admiten signo. Un conteo con una cantidad mala no carga nada
  (un código desconocido sí se informa y se salta, como antes). Lo escrito vuelve a la pantalla. No usar
  `parsear_monto()` para cantidades: ahí el punto siempre es de miles.
- **Enteros o decimales según el producto**: el inventario acepta decimales en todos, como antes; no se
  limita por `tipo_venta`. La regla por unidad solo existe en Reposición (kilo admite decimales). El
  carrito de la caja y Reposición ya leían bien la coma y el punto: no se tocaron.
- **Pendientes para futuras actualizaciones** (decisión del dueño, 2026-12-30):
  1. Casi ningún producto tiene costo (2 de 3.962 en la base local): hay que completarlos.
  2. Ninguna pantalla muestra la ganancia ni si es parcial; falta decidir dónde.
  3. Cuatro cierres antiguos conservan la ganancia mal calculada, sin mostrarla (no se tocan).
  4. El Excel no dice si el costo trae IVA; hoy solo se avisa en pantalla.
  5. Transferencias y fiados no registran si la venta fue exenta; decide el producto.
- **Pruebas**: `php scripts/prueba_costos.php` (74; base propia).

## Formulario de producto y calculadora (2026-12-30)

`producto_form.php` (crear y editar; permiso `productos`, admin y vendedoras). Reemplaza el
diseño del 2026-11-29. Maqueta aprobada y capturas: `docs/propuestas/producto-form/`.

- **Archivos**: `ProductosController::formulario()`, `app/views/productos/formulario.php`,
  `assets/producto-form.css` y `assets/producto-form.js`. Todo el estilo cuelga de `.pf`; los cortes
  para celular miran el ancho del marco (`@container`), porque el panel tiene menú lateral.
- **`productos.precio_costo` es siempre NETO** (regla permanente; sin cambios de base de datos). Con
  «Costo con IVA», el servidor lo divide por 1,19 y guarda dos decimales; al reabrir se muestra neto,
  así que nunca se descuenta dos veces. Ese costo se copia a `venta_items.costo_unitario` y valoriza
  el Inventario. **Los costos anteriores y los del Excel se toman como netos**: nada los convierte.
- **Calculadora** (`sugerirPrecio()`): venta neta = costo neto / (1 − margen); con IVA, × 1,19; se
  redondea hacia arriba una sola vez, al final. El margen real es sobre la venta neta. Usa enteros:
  un precio que ya es múltiplo exacto no sube otro tramo. Un costo neto con decimales tiene 2
  centavos de tolerancia, por el redondeo al quitar el IVA.
  Ejemplo: $1.000 neto, 35 % → $1.830,77 → $1.850; ganancia $554,62; margen 35,68 %.
- **Es opcional**: margen, IVA y redondeo no se guardan ni tienen relación con el IVA de Cobrar. El
  precio de venta cambia solo al escribirlo o con «Usar precio».
- **Costo**: vacío guarda NULL; un 0 que ya existía se muestra vacío y se conserva en 0, para no
  anotar un cambio falso en el historial. `840.34` se rechaza (`parsear_monto()` leería 84034).
- **Precio de venta**: ahora debe ser mayor que cero (antes se aceptaba 0).
- **Al volver con errores** se conserva todo, también proveedores, principal y disponibilidad.
- **Lector de códigos**: su Enter pasa al campo siguiente; nunca guarda.
- **Salir sin guardar**: X, Cancelar, menú, Atrás y Cerrar sesión preguntan con la ventana propia;
  recargar o cerrar, con la del navegador. Se compara contra lo guardado (`foto()`): deshacer un
  cambio a mano también cuenta, y las opciones de la calculadora no. Para detectar Atrás se agrega
  un paso al historial con el primer cambio. Al decidir salir se apaga `window.AVISO_SALIDA`, para que
  el aviso de «caja abierta» no pregunte otra vez.
- **Guarda sin recargar** (`X-Requested-With: fetch` → JSON): sin internet, con la sesión cerrada o con
  un dato rechazado, lo escrito sigue en la pantalla y protegido. Con la sesión renovada en otra
  pestaña recibe el token vigente y reintenta una vez. Sin JavaScript usa el envío normal.
- `productos_proveedor_buscar.php` sin texto devuelve los primeros 50 proveedores (antes, ninguno).
- **Pruebas**: `php scripts/prueba_producto_form.php` (42; copia y base propias, el cálculo usa Node).

## Ventana Cobrar (2026-12-30)

Rediseño aprobado por el dueño sobre la maqueta de `docs/propuestas/ventana-cobrar/`.
**Reemplaza todo lo que las secciones de Mercado Pago dicen sobre la pantalla de Cobrar**
(los ids `#bloque…`, `.cobrar-…`, `.pnt-…`, `.mp-verif-…` e `.iva-btn` ya no existen). Las
reglas del servidor descritas ahí siguen vigentes salvo lo que se indica acá.
- **Archivos**: `assets/pos-cobrar.js` va incrustado con `readfile()` dentro del script de
  `app/views/pos/index.php` (usa sus funciones y abre sin internet); `assets/pos-cobrar.css`
  tiene el estilo (prefijo `cob-`, sobre las piezas `rp-` de `reportes.css`). Ambos CSS están
  en la caché de `sw.js` (`pos-v5`).
- **Un estado y un dibujo**: todo vive en `cob` y se pinta en `cobPintar()`. El botón
  principal es siempre `.cob-ok`; **F2 presiona ese botón**, sin camino propio. Tecla
  mantenida y doble clic no repiten nada.
- **Con máquina disponible**, Tarjeta y Mixto se envían a ella; registrar sin enviar exige
  «Cobrar manualmente», y «Volver a usar la máquina» deshace esa elección.
- **Solo la X cierra**; Escape y el clic afuera la iluminan. Se bloquea únicamente mientras
  se registra. Con un cobro en la máquina pide confirmación.
- **La venta viaja completa con el cobro**: `punto_enviar_cobro` la guarda en
  `mp_point_orden.venta_uuid` y `venta_datos` antes de llamar a Mercado Pago. Lo que se
  registra al aprobarse es esa venta, no lo que haya después en el carrito. Lo agregado
  después del pago queda en el carrito como venta nueva.
- **Estado `envio_incierto`**: Mercado Pago no respondió o dio un error 5xx. **No es un
  fallo**: bloquea otro cobro hasta aclararlo, y nadie puede liberarlo a mano (`punto_descartar`
  ya no existe). Un `creando` de más de 40 s pasa a este estado.
- **«Consultar estado del pago»**: Point no permite buscar una orden por referencia, así que se
  consulta repitiendo el mismo envío con la misma clave de idempotencia (`reenviar: true`):
  Mercado Pago devuelve la orden original, o crea esa única si nunca le había llegado. Luego
  `MpPointOrden::refrescar()` lee su estado actual. La clave dura 24 h: desde las 23 h ya no se
  repite, y esa caja no puede cobrar mientras siga abierto el turno. Al consultar,
  solo 400 y 422 cuentan como «no se creó». La primera consulta es automática a los 3 s; al
  recuperar un cobro tras recargar no, porque el cliente pudo haberse ido.
- **`cobrar` consulta antes**: si esa venta tiene un cobro con tarjeta aprobado, pendiente o
  incierto que no viene incluido, responde 409 (`MpPointOrden::tarjetaSinResolver()`).
- **Pago aprobado sin venta**: antes de llamar a `cobrar`, la venta queda en la cola del
  equipo. Si falla se muestra «Pago aprobado · Registro pendiente», y «Reintentar registro»
  pregunta primero con `venta_estado`. Mientras exista ese pago el servidor no manda otra
  orden por esa venta (`ya_pagado`) y `cobrar` rechaza registrarla con otro medio (409).
- **Recuperación**: el cobro en curso se anota en IndexedDB (`meta.cobro_en_curso`) antes de
  enviarlo. Al abrir el POS y al presionar Cobrar se consulta `punto_pendiente`. Sin internet
  vale lo anotado, y la vendedora confirma lo que muestra la máquina.
- **Unión posterior**: si la venta se registró antes de que Mercado Pago confirmara, el pago
  se une a ella por su uuid. Si esa venta se cobró con otro medio, se une igual y queda
  `posible_cobro_repetido` en Auditoría.
- **Dos envíos a la vez**: candado `GET_LOCK` por turno de caja. Si la venta ya está pagada
  se comprueba después de refrescar la orden anterior; hacerlo antes dejaba un hueco.
- `punto_enviar_cobro` responde de inmediato: ya no espera 9 segundos.
- **Pago aprobado con la caja cerrada**: `MpPointOrden::derivarDeCajasCerradas()` pasa la venta
  guardada a `ventas_revision`. De ahí en adelante es el flujo existente: «Requiere atención»,
  Auditoría → Ventas por revisar y `VentaFueraCierre`, que no toca el corte. Se llama al cerrar
  una caja, en el Inicio del administrador, en Auditoría y en el webhook; repetirla no duplica
  (uuid único). Con `true` pregunta además por hasta 3 cobros que seguían en la máquina al cerrar
  (últimos 7 días). Nunca envía ni repite un cobro, y una falla suya no impide cerrar la caja.
- **Límite conocido**: un `envio_incierto` cuya caja se cierra no se deriva, porque no hay
  confirmación de pago ni número de orden que consultar.
- **Webhook**: usa `refrescar()`. Antes no pasaba el medio de pago y un cobro con tarjeta aprobado
  quedaba en `revisar_medio`.
- **Al publicar**: ejecutar `migrar.php` junto con el código. Sin las dos columnas no se
  puede enviar un cobro.
- **Prueba**: `php scripts/prueba_cobrar.php` (81 comprobaciones; copia, base y Mercado Pago
  simulado propios; `--servir` la deja abierta para el navegador).

## Reportes y sugerencias (2026-12-30)

Las vendedoras avisan un problema o proponen una mejora; el administrador los recibe en una
bandeja. Sin chat, sin IA y sin servicios externos.

- **Piezas**: `ReportesController`, `App\Models\Reporte` (SQL propio), `views/reportes/`,
  `assets/reportes.js` y `reportes.css` (prefijo `rp-`). `_panel.php` es el mismo formulario en
  `reportes.php` y en la ventana del POS, que lo pide a `reportes_api.php?accion=ventana`.
- **Tablas**: `reportes` (el `id` es el número visible, #004), `reporte_imagenes`,
  `reporte_historial`. Los nombres de persona y negocio se copian, porque los usuarios se borran.
- **Entradas**: vendedora, Herramientas y POS → Opciones; administrador, menú lateral con contador
  de pendientes (`Reporte::contarPendientes()`, nunca lanza: sin migrar, el menú sigue abriendo).
- **Datos automáticos**: negocio y caja (sesión de caja abierta; si no, el único negocio), página,
  equipo, sistema, navegador, resolución y versión. De la página se guarda solo el nombre del
  archivo, nunca parámetros. Desde el menú la página queda vacía si no se sabe de dónde venía.
- **Imágenes**: hasta 5 JPG o PNG. El navegador las reduce (4 megapíxeles) y el servidor las
  comprueba y redibuja con `imagen_factura_a_jpeg()`, la misma función de Facturas. Van a
  `documentos/reportes/{id}/` y se sirven solo por `reporte_imagen.php`, que responde 404 si el
  reporte es de otra persona.
- **Duplicados**: `solicitud` (UNIQUE) la crea el navegador por formulario y se conserva en los
  reintentos; repetir un envío devuelve el mismo número.
- **POS**: ventana `<dialog>` aparte. No recarga, no usa el carrito y sus teclas no llegan a la
  caja. Cerrarla conserva lo escrito hasta recargar la página. El botón del menú aparece solo si
  `reportes.js` cargó. Necesita internet: no hay cola sin conexión.
- **Estados**: pendiente, revision, desarrollo, solucionado, descartado (cualquiera a cualquiera).
  **Prioridad** 1 crítica a 4 baja; nace en 3. La vendedora ve estado y respuesta; no ve prioridad
  ni anotaciones privadas. El historial anota que la nota cambió, sin copiarla.
- **«Copiar para Claude»** (`Reporte::textoParaClaude()`): plantilla fija, sin IA. No incluye el
  nombre de la persona, la respuesta ni las anotaciones.
- **Inicio del administrador**: `InicioAdmin::avisos()` agrupa por negocio los problemas sin
  resolver y las sugerencias pendientes. Son los únicos avisos con `directo`: enlazan a la bandeja
  filtrada en vez de abrir una ventana.
- **Pruebas**: `php scripts/prueba_reportes.php` (`--servir` la deja abierta con datos ficticios).
- **Al publicar**: ejecutar `migrar.php` junto con el código.

## Convenciones importantes

- **Sesión de 30 días**: la caja de un almacén no puede pedir contraseña cada
  mañana, y menos sin internet. Por eso el cerrojo del terminal es el **PIN**, no
  el cierre de sesión.
- **Seguridad primero**: todo input va por prepared statements. Todo output a HTML
  pasa por `htmlspecialchars()` (hay un helper `h()` en algunas páginas). Sesiones
  con `httponly` + `samesite=Lax` + `session_regenerate_id` al login.
- **Layout compartido**: toda página usa `cabecera_dashboard($usuario, $activo)` y
  `pie_dashboard()` de `lib/ui.php`. El `$activo` (string: `home`/`facturas`/
  `negocios`/`usuarios`) marca el ítem activo en el sidebar. No dupliques el HTML
  del layout; si necesitás cambiarlo, hacelo en `ui.php`.
- **Íconos**: SVG inline vía `icono($nombre)` en `ui.php` (usan `currentColor`).
  Para agregar uno nuevo, añadí su `path` al arreglo `$svg`.
- **Tema visual**: un solo `assets/estilo.css`, con variables CSS en `:root`. La
  paleta imita la app de escritorio (franja verde arriba, header oscuro, franja
  azul abajo). Mantener esa coherencia visual.
- **Formato chileno**: `clp($v)` formatea pesos (`119990` → `$119.990`).
  `fecha_dmy($iso)` pasa `YYYY-MM-DD` → `DD-MM-YYYY` para mostrar. En la BD las
  fechas se guardan como `DATE` (YYYY-MM-DD) y los montos como `DECIMAL(14,2)`.
- **Archivos de un solo uso**: ya no queda ninguno en el repo ni en el servidor
  salvo `migrar.php` (pensado para reusarse, es idempotente). `setup.php`,
  `crear_admin.php`, `crear_admin_form.php` y `reset_facturas.php` ya se
  borraron (2026-11-08). **Ojo**: sin `crear_admin_form.php` ya no hay forma de
  crear/resetear un admin sin tener sesión iniciada — si algún día hace falta
  (ej. se pierde el acceso a todos los admins), se recupera el archivo del
  historial de git.
- **El usuario no es desarrollador**: explicá decisiones en términos prácticos.
  Cuando un cambio requiera tocar la BD del servidor o subir archivos, dale pasos
  concretos de cPanel, no jerga.

## Publicar una versión

1. Subir `VERSION_WEB` y su fecha (`lib/version.php`) y registrar la versión en `docs/CAMBIOS.md`.
2. Correr las pruebas de `scripts/` y `smoke.php`.
3. `php scripts/empaquetar.php CARPETA` arma `Minimark_vX.Y.Z.zip` desde una **lista blanca**: un
   archivo de un tipo nuevo detiene el armado en vez de colarse. No lleva `config.php`,
   `instalar.php`, pruebas ni documentación.
4. `php scripts/prueba_actualizacion.php ZIP v1.1.0` lo prueba con el Apache y MySQL de XAMPP, en
   carpeta y base propias que borra al terminar: datos ficticios de Fiados, extracción, ingreso
   antes de migrar, `migrar.php` dos veces, comparación fila por fila, permisos, archivos
   bloqueados y vuelta al código antiguo. Un tercer argumento permite usar un respaldo `.sql`.
5. Commit, etiqueta `vX.Y.Z` y push, con autorización del dueño. **El repositorio es público**:
   antes de subir, buscar claves, correos, RUT y capturas con datos. Las capturas de
   `docs/propuestas/` y las maquetas del Inicio (v2 y v3) no se versionan: están solo en el PC del dueño.

Correrlas de a una: varias usan los mismos puertos y, a la vez, fallan sin que haya un error.
Las pruebas `prueba_ventas_pendientes.php` y `prueba_fuera_de_cierre.php` necesitan una copia
servida en 127.0.0.1, con una base cuyo nombre contenga «prueba»; las demás se arman solas.

## Pendientes conocidos (2026-12-30)

Ninguno impide la marcha blanca. No resolverlos sin que el dueño lo pida.
- **Probar con equipos reales**: ventana Cobrar rediseñada con la máquina Point, cámara de facturas
  en Android y iPhone, y la caja sin internet en el Chrome del negocio.
- **Lectura de facturas con IA**: Haiku 5.5 no se ha probado contra la API real ni medido con
  facturas reales (tiene costo; ver «Facturas: lectura con IA en tres estados»).
- **Costos y ganancia**: los cinco puntos de «Costos, IVA y ganancia».
- **Ingresos** suma por cierre y el Inicio por fecha de cada venta: falta unificar el criterio.
- **Un cobro `envio_incierto`** cuya caja se cierra no pasa solo a revisión (ver «Ventana Cobrar»).
- **Respaldos**: `uploads/precios_fv/`, `documentos/reportes/` y `config.php` no entran en ningún
  respaldo automático (`docs/DESPLIEGUE.md`, 7.5).
- **Pedidos a proveedores**: diseñado, sin construir. **Boleta del SII**: fuera de alcance.

## Qué NO hacer aquí

- No agregar frameworks, Composer, npm ni build steps sin acordarlo (el hosting es
  compartido y el despliegue es manual; hay que mantenerlo simple).
- **La sincronización por tokens/PCs (`api/facturas.php`, tablas `maquinas`/
  `sync_log`) se retiró por completo el 2026-12-10.** No recrearla ni
  reintroducir ese endpoint — toda carga de facturas pasa por el módulo
  Facturas web (subida directa + IA, `FacturaIaController`).
  `web/docs/CONTRATO.md` queda como registro histórico del contrato que
  tuvieron la web y la app de Python; no es necesario mantenerlo actualizado.
- No tocar la app de escritorio de Python desde acá; eso vive en `src/` y tiene su
  propio chat/contexto. Su retiro (si se decide) se evalúa aparte.
