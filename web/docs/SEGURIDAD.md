# Seguridad — índice de mecanismos (actualizado 2026-12-17)

Este documento **no repite** la arquitectura técnica (eso vive en
`web/CLAUDE.md`, para no tener dos fuentes de verdad) — es un índice de
"¿qué mecanismo de seguridad existe, dónde vive y por qué", pensado para
responder rápido antes de tocar algo sensible o para auditar el sistema de
punta a punta. Si algo de lo que describe acá cambia, actualizar primero
este documento y después, si corresponde, el detalle técnico en `CLAUDE.md`.

## 1. Autenticación

- **Contraseñas**: `password_hash()`/`password_verify()` (bcrypt), nunca en
  texto plano, nunca en logs ni en auditoría (`lib/auth.php`).
- **Bloqueo por fuerza bruta** (`lib/auth.php::motivo_bloqueo_login()` +
  tabla `intentos_login`): **5 intentos fallidos en 15 minutos** (`LOGIN_MAX_INTENTOS`/
  `LOGIN_VENTANA_MINUTOS`), contados por **correo o por IP** (lo que llegue
  primero al límite). La IP nunca se guarda en claro: se guarda su hash
  SHA-256 con `setup_key` (de `config.php`) como sal (`ip_hash()`). Si la
  tabla no existe todavía (servidor viejo sin `migrar.php` corrido), el
  bloqueo se desactiva solo — nunca tumba el login por un error de
  infraestructura.
- **Sesión**: cookie `httponly` + `samesite=Lax`, `session_regenerate_id(true)`
  en cada login exitoso (evita *session fixation*). Duración de 30 días
  (decisión de negocio: la caja de un almacén no puede pedir contraseña cada
  mañana, y menos sin internet — el PIN cumple ese rol, ver más abajo).
- **Cuentas desactivables sin eliminar** (`usuarios.activo`): una cuenta
  desactivada no puede loguearse (chequeo **después** de verificar la
  contraseña, nunca antes, para no filtrar si un correo existe) y una sesión
  ya abierta se cierra sola en su próxima acción (`usuario_actual()` revisa
  `activo` contra la BD en cada request). Mismo mecanismo para un proveedor
  completo desactivado (bloquea a todos sus representantes a la vez,
  independiente del estado individual de cada uno).
- **PIN** (`usuarios.pin_hash`): cerrojo de **terminal**, no de cuenta —
  desbloquea la caja/marca asistencia localmente. Documentado a propósito
  como "no es seguridad fuerte" en el propio código (`huella_pin()`).

## 2. Autorización (RBAC)

- Matriz `PERMISOS` en `lib/permisos.php`, **3 roles**: `admin`, `vendedor`,
  `representante` (este último, externo, no aparece en el selector de
  `usuarios.php` — se crea desde Compras → Proveedores). Detalle completo de
  qué puede hacer cada rol en `web/CLAUDE.md` → «Roles y permisos» (incluye
  la nota sobre el rol `trabajador`, retirado el 2026-12-17).
- **Un rol inválido se rechaza, nunca se degrada en silencio**:
  `UsuariosController::index()` valida el `rol` recibido contra
  `roles_disponibles()` y muestra "Rol inválido" si no calza con ninguno —
  antes de 2026-12-17 un rol desconocido caía en silencio a `vendedor`.
- Toda pantalla protegida llama `exigir_permiso('modulo')` (o
  `BaseController::exigirPermiso()`/`exigirPermisoAlguno()` en las pantallas
  migradas a capas) — nunca se confía en que el menú solo oculte un botón.
- **Alcance por negocio** (`negocios_visibles($usuario)` +
  `puede_ver_negocio()`): admin ve todos los negocios, cualquier otro rol
  solo los asignados en `usuario_negocio`. Toda consulta de
  facturas/fiados/gastos/etc. filtra por esto en el **Modelo**, no solo en
  la vista.
- **Salvaguarda**: `usuarios.php` nunca permite dejar el sistema sin ningún
  administrador (al cambiar de rol o al eliminar).

## 3. Protección de datos en tránsito/reposo

- **Todo input vía prepared statements** (PDO, `ATTR_EMULATE_PREPARES =>
  false`) — nunca SQL concatenado con datos del usuario.
- **Todo output a HTML pasa por `htmlspecialchars()`** (helper `h()`).
- **CSRF**: `campo_csrf()` en cada formulario que escribe + `Session::csrfValido()`
  (o `BaseController::verificarCsrf()`) en cada POST correspondiente. Las
  pantallas de solo lectura no lo llevan (no hay nada que proteger). Detalle
  de qué pantalla sí/no lo lleva y por qué, en `web/CLAUDE.md` → «Arquitectura
  del POS (capas)».
- **Clave de la API de IA cifrada en BD** (nunca en texto plano): AES-256-GCM
  vía `lib/cifrado.php` (`cifrar_secreto()`/`descifrar_secreto()`, sin
  librerías externas). La clave de cifrado vive en `config.php['clave_cifrado']`
  (gitignored, exclusiva de cada servidor). La pantalla de Configuración
  nunca muestra la clave completa (`mascararClave()`) y nunca la guarda en
  `auditoria` ni en `error_log`. Una clave nueva se **valida contra la API
  real antes de reemplazar** la que ya funcionaba.
- **`config.php` nunca viaja por git** (gitignored) ni se sube por FTP junto
  al resto del código (ver `docs/DESPLIEGUE.md`) — cada ambiente (local,
  `admin.minimark.cl`, `app.minimark.cl`) tiene el suyo con sus propias
  credenciales de BD, `setup_key` y `clave_cifrado`, **nunca reusadas entre
  ambientes**.
- **HTTPS forzado** (`.htaccess`) + certificado automático (AutoSSL/Let's
  Encrypt, wildcard `*.minimark.cl` en HostGator).
- **Rutas sensibles bloqueadas por `.htaccess`**: `config.php`,
  `lib/esquema.sql`, `*.md` (toda la documentación), `.git/`, `logs/`,
  `documentos/` — deben dar 403, nunca servir el archivo. Es parte de la
  checklist de verificación post-despliegue (`docs/DESPLIEGUE.md`).

## 4. Trazabilidad

- **Auditoría** (`lib/auditoria.php` + tabla `auditoria`, visor en
  Configuración → Auditoría, solo admin): guarda un *snapshot* de quién hizo
  qué, cuándo, con el antes/después cuando aplica (`cambios_json()`). Nunca
  rompe la operación principal si falla el `INSERT` (va a `error_log`).
  **Nunca guarda una clave, PIN o contraseña** — ni el valor ni un diff que
  los contenga.
- **Soft-delete** en los datos que importa poder recuperar o que alimentan
  historial (`facturas.eliminada_en`, movimientos de caja con
  `anulado_en`, etc.) — nunca un `DELETE` físico en esas tablas.

## 5. Dónde se corrige cada hallazgo de auditoría pasado

La auditoría original de seguridad (pre-migración a capas) encontró y cerró,
entre otros: **H3** (CSRF faltante en varias pantallas — cerrado pantalla
por pantalla, ver §3 arriba), **H4** (zona horaria no centralizada — cerrado
2026-11-29, ver `web/CLAUDE.md` → «Zona horaria centralizada»), **H5**
(superficie de ataque de los scripts de un solo uso `setup.php`/
`crear_admin.php`/etc. — se borraron por completo el 2026-11-08). El detalle
completo, fase por fase, está en `docs/bitacora-migracion.md`.

## 6. Qué NO es seguridad fuerte (a propósito, documentado)

- El **PIN** de caja/asistencia (§1) es un cerrojo de terminal, no de cuenta.
- `setup_key` (en `config.php`) hoy solo se usa como sal del hash de IP — no
  protege ningún endpoint activo (los scripts que la necesitaban para eso ya
  no existen, ver §5).
- El filtro "Sucursales asignadas" de un representante (portal de
  proveedores) es **solo informativo** hoy: no acota el catálogo que ve (el
  catálogo es compartido entre negocios) — ver `web/CLAUDE.md` → «Diseño
  futuro: Pedidos».
