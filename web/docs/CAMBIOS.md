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
