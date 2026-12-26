# Despliegue — admin.minimark.cl / app.minimark.cl

No hay CI/CD: todo se sube a mano por el Administrador de archivos de cPanel.

> **Dos instalaciones en transición (actualizado 2026-12-26)**: hoy conviven
> dos subdominios con el mismo código en el mismo cPanel, pero con roles ya
> invertidos respecto a como arrancó la migración:
> - **`app.minimark.cl`** es el destino real de las actualizaciones de código
>   de ahora en adelante. Hoy tiene **v1.0.2** instalada; de los módulos del
>   sistema, **solo Fiados está en uso real** (clientes/fiados/abonos con
>   datos reales) — la "marcha blanca" completa (resto de los módulos,
>   negocios y usuarios operando a diario) todavía **no comenzó**. Usá la
>   sección "Actualizar el servidor" de abajo para subir cada versión nueva
>   ahí — **nunca se parte de cero**, porque ya tiene datos reales de Fiados
>   que no se pueden perder (ver la nota de respaldo de esa sección).
> - **`admin.minimark.cl`** es la instalación anterior, **fuera del alcance
>   de las actualizaciones de código**: no se toca, no se actualiza, no se
>   apaga, hasta que el dueño decida qué hacer con ella. No sigas ninguna
>   sección de este documento contra ese dominio salvo que se indique
>   explícitamente lo contrario.
> - La sección "Instalación desde cero" de abajo ya no aplica a ninguno de
>   los dos (ambos arrancaron de cero hace tiempo) — queda solo como
>   referencia para una instalación nueva futura (otro negocio, otro
>   ambiente de prueba).
> Los ejemplos de ruta de abajo usan el docroot real de cada subdominio tal
> como lo mostró cPanel al crearlos: `/home/migue492/admin.minimark.cl` y
> `/home1/migue492/app.minimark.cl` (**el prefijo cambia, "home" vs
> "home1" — no es un error de tipeo**, cPanel les asignó discos distintos).
> Para ver el de tu cuenta: cPanel → *Dominios* → la fila del subdominio
> muestra su "Document Root" real.

---

# Actualizar el servidor (caso normal)

Esto es lo que se hace cada vez que hay cambios en `web/` para subir —
incluidos los que están pendientes ahora mismo: el Router de punto único de
entrada (ya no hay archivos puente como `pos.php`/`usuarios.php`/etc., todo
pasa por `index.php` + `.htaccess`) y la carpeta `documentos/` (reemplazó a
`almacen_pdf/`/`respaldos_pdf/`). Ver `web/docs/bitacora-migracion.md`,
Fases 19-21, para el detalle de esos dos cambios.

## 1. Antes de subir (red de seguridad)

1. cPanel → **Copia de seguridad** → *Descargar una copia de seguridad completa
   de la cuenta* (o al menos un respaldo de la base por phpMyAdmin:
   **Exportar**, formato SQL).
2. Confirma que `lib/version.php::VERSION_WEB` ya quedó con el número
   correspondiente (SemVer — ver `web/CLAUDE.md` → «Versionado») antes de
   etiquetar: la versión que ve "Configuración → Información del sistema"
   tiene que coincidir con el tag.
3. En el repo, etiqueta la versión que vas a publicar:
   `git tag vX.Y.Z && git push --tags` (reemplaza el antiguo
   `go-live-AAAA-MM-DD`/`respaldo-AAAA-MM-DD` — ver «Versionado» en
   `web/CLAUDE.md`).

## 2. Qué subir

Todo el contenido de la carpeta `web/` del repo **tal cual está**, con dos
excepciones: **nunca subas `config.php`** (tiene las claves reales del
servidor; cada ambiente tiene el suyo y no viaja por git ni por FTP) y
**no subas `scripts/prueba_avisos.php`** (script de prueba manual, de uso
exclusivo en tu PC — ya se autolimita a `localhost` por diseño, pero no
tiene sentido llevarlo a un servidor real). Todo lo demás — incluidos
`index.php`, `app/` completo, `.htaccess`, `documentos/` (con su
`.htaccess` adentro), `logs/` (con el suyo) — se sube igual, son parte del
código.

1. Comprime el **contenido** de `web/` en un `.zip` (excluyendo `config.php`
   y la carpeta `.git`; los `.md` son inofensivos, el `.htaccess` ya los
   bloquea por web).
2. cPanel → **Administrador de archivos** → entra al docroot del subdominio
   → sube el zip → **Extraer** ahí, **sobreescribiendo** lo que ya existe.
   `index.php` debe quedar en `/home1/migue492/app.minimark.cl/index.php`.
   La extracción solo agrega/sobreescribe archivos del zip — nunca borra lo
   que ya está en el servidor y no viene en el zip, así que `config.php`,
   los PDF de `documentos/facturas/`, las fotos de `uploads/precios_fv/` y
   los logs quedan intactos (el zip de distribución ni siquiera los
   incluye — solo trae las carpetas vacías con su `.htaccess`).
3. Confirma que `config.php` del servidor sigue intacto (no lo tocó la
   extracción — si tu zip no lo incluía, no hay riesgo).

## 3. Correr las migraciones

Entrar a `https://app.minimark.cl/migrar.php` como administrador.

Es **aditivo e idempotente**: crea las tablas/columnas que falten y
reubica lo que corresponda (ej. la Fase 21 reordena los PDF existentes a
`documentos/facturas/{slug}/{año}/{mes}/`) — **nunca borra datos**. Se puede
correr tantas veces como haga falta; si no hay nada pendiente, no hace nada.

`migrar.php` **se deja en el servidor a propósito** (a diferencia de los
utilitarios de un solo uso, que ya no existen — ver más abajo): se necesita
de nuevo cada vez que el esquema cambia.

## 4. Verificación post-despliegue

1. `http://app.minimark.cl` → redirige a **https** (301). El candado aparece.
2. **Rutas protegidas** (deben dar *403 Forbidden*): `…/config.php`,
   `…/lib/esquema.sql`, `…/CLAUDE.md`, `…/.git/config`, `…/logs/app.log`,
   cualquier cosa dentro de `…/documentos/`.
3. Una dirección que no exista (ej. `…/esto-no-existe.php`) → **404** limpio
   de la aplicación (confirma que el Router está activo, no un 404 crudo de
   Apache).
4. **Login** con tu admin real. Entra con un usuario **Vendedor**: no debe
   ver Ingresos/Negocios/Usuarios, y un negocio que no tiene asignado no
   aparece ni escribiendo su URL directo.
5. Abrir una factura con PDF real → **Ver PDF** descarga el archivo
   (confirma `documentos/facturas/` y `VerPdfController`).
6. **"Agregar factura"** (`panel_facturas.php`) sube un PDF de prueba y la IA
   devuelve los datos de cabecera en el pop-up de verificación (confirma que
   `config.php['anthropic']` o la clave guardada en Configuración están
   bien, y que `documentos/facturas/_tmp/` es escribible). **Ojo**: el
   endpoint viejo `api/facturas.php` (sincronización con la app de
   escritorio) **ya no existe** — se retiró el 2026-12-10, no es parte de
   esta verificación aunque alguna guía vieja lo mencione.
7. Si tocaste algo del POS: abrir caja, una venta de prueba, cerrar caja —
   el corte debe aparecer en Ingresos.

## 5. Si algo sale mal (rollback)

Restaura el respaldo de la base (paso 1) y vuelve a subir la versión anterior
del código (el `git tag` del paso 1). Como nunca se borran datos en el camino
de ida, en la práctica alcanza con resubir el código viejo.

---

# Instalación desde cero (servidor nuevo, sin datos)

Caso raro — solo si alguna vez se arma una instalación nueva desde el
principio (otro negocio, otro dominio, un ambiente de prueba real en el
hosting, etc.). Ni `admin.minimark.cl` ni `app.minimark.cl` necesitan esta
sección hoy (los dos arrancaron hace tiempo y ya tienen datos reales) — usá
la de arriba para actualizarlos.

**Desde el 2026-12-21 existe un asistente web propio, `instalar.php`**, que
reemplaza por completo el proceso manual que describía esta sección hasta
entonces (importar `esquema.sql` a mano por phpMyAdmin, editar `config.php`
a mano, crear el primer admin con un `INSERT` SQL directo). Los utilitarios
viejos (`setup.php`, `crear_admin.php`, `crear_admin_form.php`,
`reset_facturas.php`) siguen sin existir (se borraron el 2026-11-08 por ser
la mayor superficie de ataque del sitio — hallazgo H5 de la auditoría) —
`instalar.php` los reemplaza sin reabrir ese riesgo: se bloquea para
siempre apenas termina (ver paso 3 de abajo), y antes de eso exige una clave
de un solo uso que nadie más conoce. Detalle técnico completo del asistente
en `web/CLAUDE.md` → «Instalador web (`instalar.php`)».

## 1. Pre-vuelo de PHP y permisos

cPanel → **Select PHP Version** (o *MultiPHP Manager*):
- Versión: **ea-php84** (mínimo 8.1).
- Extensiones activas: `pdo_mysql`, `mbstring`, `openssl`, **`zip`** (lectura
  del Excel de productos), `gd`, `fileinfo`, `json`. `imap` solo si vas a
  activar Ingresos/cortes de una vez (si no, se agrega después).

Permisos (chmod), **antes** de visitar el asistente — lo primero que hace es
revisar exactamente esto y no deja avanzar si falta algo:
- Carpetas: **755** · Archivos: **644**.
- La **carpeta raíz** del sitio debe ser escribible (ahí el asistente va a
  crear `config.php` solo). `documentos/facturas/`, `documentos/respaldos/`,
  `uploads/precios_fv/` y `logs/` también, cada una con su `.htaccess` (deny
  all) ya incluido en el zip — no hay que crearlo a mano.

## 2. Base de datos vacía

cPanel → **MySQL Databases**: crea la base y un usuario con **ALL
PRIVILEGES** sobre ella. Guarda host/nombre/usuario/contraseña — se los vas a
pasar al asistente en el paso 4, **no** hace falta importar `esquema.sql` a
mano: el propio asistente crea todas las tablas.

## 3. Subir el código

Igual que el paso 2 de "Actualizar el servidor" arriba: todo `web/` menos
`config.php` (que en una instalación nueva ni siquiera existe todavía — lo
crea el asistente solo, al terminar el paso 5 de abajo).

## 4. SSL / HTTPS

cPanel → **SSL/TLS Status** → confirma que el dominio tiene certificado
(AutoSSL). El `.htaccess` del repo ya fuerza HTTPS. No es bloqueante para el
asistente (un ambiente de prueba sin HTTPS lo deja pasar con un aviso), pero
sí conviene tenerlo antes de cargar cualquier dato real.

## 5. Correr el asistente (`instalar.php`)

Visita `https://tu-dominio/instalar.php` y seguí los 5 pasos:

1. **Clave privada**: el asistente genera solo, la primera vez, un archivo
   con una clave aleatoria de un solo uso (un nivel arriba del docroot, o si
   ese nivel no es escribible, en `web/_privado/`, ya protegido por su propio
   `.htaccess`). Abrí ese archivo por el Administrador de archivos de cPanel,
   copiá la clave y pegala en el formulario. 5 intentos fallidos → 15 minutos
   de bloqueo.
2. **Bienvenida / Requisitos**: repite en pantalla la misma revisión del
   paso 1 de arriba (PHP, extensiones, permisos, HTTPS) — si algo bloqueante
   falta, te lo dice ahí mismo antes de dejarte seguir.
3. **Base de datos**: los datos del paso 2 de arriba. "Probar conexión"
   antes de avanzar; si la base no está vacía, el asistente lo detecta y
   evita pisar una instalación o una base ajena.
4. **Negocio**: los datos del primer negocio real (nombre, RUT, teléfono,
   dirección, correo — todos menos el nombre son opcionales, se completan
   después).
5. **Administrador**: nombre, correo y contraseña del primer usuario admin.

Al confirmar, el asistente en un solo paso: crea las tablas (`lib/esquema.sql`,
idempotente), el negocio, el administrador, y escribe `config.php` con una
`setup_key` y una `clave_cifrado` generadas al azar — nada de esto se hace a
mano. Si la conexión se corta a mitad de camino, podés volver a entrar y
retomar donde quedó (no duplica nada, detecta el intento anterior por el
mismo correo/negocio).

**Instalación completa = asistente bloqueado para siempre**: borra su propia
clave y deja un marcador (`instalador-<hash>.completado`) junto a ella —
visitar `instalar.php` de nuevo después de esto solo muestra un aviso de que
ya está instalado, nunca vuelve a pedir datos ni permite reinstalar encima.

## 6. Cargar negocios adicionales, usuarios, catálogos y configuración

El negocio y el admin del paso 5 ya quedaron creados; todo lo demás se hace
desde el panel, con ese mismo admin — no hace falta ningún script más.
**No existe ninguna pantalla "Tokens (PCs)"** (sincronización con la app de
escritorio): se retiró por completo el 2026-12-10 — las facturas se cargan
directo en la web, no hace falta ningún token ni PC con la app de Python
instalada.

- **Administración → Negocios → + Crear negocio**: cualquier negocio
  adicional al que ya quedó creado en el paso 5 del asistente.
- **Administración → Usuarios**: el resto de los usuarios, su rol
  (Administrador / Vendedor / Trabajador) y los negocios asignados.
- **Productos → Catálogo de productos → Cargar Excel**: sube el catálogo de
  cada negocio (acepta tanto el formato propio del sistema como un Excel
  viejo exportado de Eleventa — ver `docs/MIGRACION_POS.md`). Desde
  2026-12-02 la carga arma una vista previa para revisar antes de aplicar.
- **Configuración → Inteligencia artificial**: activa la lectura de
  facturas con IA y guarda la clave de la API (se valida contra la API real
  antes de cifrarla y guardarla — ver `docs/SEGURIDAD.md`).
- **Administración → Negocios → Editar negocio → Verificación de
  transferencias (Mercado Pago)** (opcional, desactivada por defecto): pega
  el Access Token del negocio, "Probar y guardar" (se valida contra la API
  real antes de cifrarlo y guardarlo, igual criterio que la clave de IA) y
  recién ahí "Activar". Sin esto, "Transferencia" en Cobrar se comporta
  exactamente igual que siempre (sin ningún botón de verificar). Ver
  `web/CLAUDE.md` → «Verificación de transferencias (Mercado Pago)».

## 7. Cron jobs

Dos, independientes entre sí — agregalos los que vayas a usar:

**a) Respaldo de los PDF de facturas** (`scripts/respaldo_pdfs.php` —
pendiente de activar, ver `docs/bitacora-migracion.md`, sección
"Pendientes"):
```
0 4 * * * /usr/local/bin/ea-php84 /home1/migue492/app.minimark.cl/scripts/respaldo_pdfs.php >/dev/null 2>&1
```

**b) Respaldo diario de la base de datos** (recomendado, aparte del
respaldo completo de cuenta que ya hace HostGator): para no poner la
contraseña en el cron, usa un archivo de credenciales privado.

1. En `/home/migue492/` (fuera del docroot) crea `.my.cnf`:
   ```ini
   [client]
   user=TU_USUARIO_MYSQL
   password=TU_CLAVE_MYSQL
   ```
   Permisos **600**.
2. Crea `/home/migue492/respaldos_bd/respaldo.sh` (fuera del docroot):
   ```bash
   #!/bin/bash
   FECHA=$(date +%F_%H%M)
   DEST="/home/migue492/respaldos_bd"
   mysqldump --defaults-extra-file=/home/migue492/.my.cnf \
     --single-transaction --quick TU_BASE_DE_DATOS \
     | gzip > "$DEST/minimark_$FECHA.sql.gz"
   ls -1t "$DEST"/minimark_*.sql.gz | tail -n +15 | xargs -r rm -f
   ```
   Permisos **700**.
3. cPanel → **Cron Jobs**:
   ```
   0 4 * * * /home/migue492/respaldos_bd/respaldo.sh >/dev/null 2>&1
   ```
4. Pruébalo una vez a mano y confirma que aparece un `.sql.gz` en la carpeta.

**c) Copia externa del respaldo (fuera del hosting)** — decisión tomada en
la Etapa 0 de puesta en producción: el plan "Negocios" de HostGator no trae
backup remoto propio (sin JetBackup), pero sí tiene **SSH** habilitado, así
que la copia sale con `rclone` hacia Google Drive, agregada al mismo script
del paso b):
1. Por SSH, instalar y configurar `rclone` una sola vez (`rclone config`,
   remoto de tipo Google Drive, autorización vía navegador).
2. Agregar al final de `respaldo.sh` (después de la línea del `gzip`):
   ```bash
   rclone copy "$DEST/minimark_$FECHA.sql.gz" remoto-drive:respaldos/app/
   ```
3. Confirmar una vez a mano que el archivo llega al Drive antes de darlo
   por activo.

## 7.5 Respaldo y recuperación segura (checklist completo, 2026-12-20)

Cuatro cosas distintas hay que poder recuperar; hoy solo las dos primeras
tienen un mecanismo automático. **Ninguna de las 4 debe ir a Git, al ZIP de
distribución ni a un respaldo público** — solo a una copia privada tuya,
fuera del hosting (ver más abajo).

| Qué | Dónde vive | Respaldo automático hoy | Cómo respaldarlo bien |
|---|---|---|---|
| **Base de datos** | MySQL | Sí — Configuración → Respaldos (manual) y/o el cron 7b (diario) | Ya cubierto arriba |
| **Facturas en PDF** | `documentos/facturas/` | Sí — `scripts/respaldo_pdfs.php` (cron 7a, retiene 14 copias) | Ya cubierto arriba |
| **Fotos de Frutas y Verduras** | `uploads/precios_fv/*.webp` | **No, ningún mecanismo lo toca** | Copiar la carpeta completa de vez en cuando (son pocos archivos chicos) a tu copia privada — ej. agregando una línea al mismo `respaldo.sh` del cron: `tar czf "$DEST/precios_fv_$FECHA.tar.gz" -C /home/migue492/app.minimark.cl uploads/precios_fv` |
| **`config.php` (credenciales de BD + clave de cifrado de la API de IA)** | Solo en el servidor, nunca en Git | **No, ningún mecanismo lo toca** | **El más importante de respaldar**: si se pierde el servidor y solo se recupera el dump de la base de datos, la clave guardada de la IA queda **indescifrable para siempre** (no hay forma de recuperarla sin este archivo). Guarda una copia tuya, en un lugar privado y seguro (ej. un gestor de contraseñas, o un archivo cifrado aparte) — nunca en Git, nunca en el ZIP de distribución, nunca en una carpeta de respaldos que otros puedan leer. |

**Para recuperar el sistema completo ante una pérdida total del servidor**,
en este orden:
1. Instalar el código desde Git (es público/privado tuyo, no se pierde).
2. Subir tu copia privada de `config.php` (editando los datos de BD si el
   hosting nuevo los cambió) — **sin esto no sigas**, nada funcionará bien.
3. Importar el dump de base de datos más reciente.
4. Restaurar `documentos/facturas/` desde el respaldo de PDFs más reciente.
5. Restaurar `uploads/precios_fv/` desde tu copia (si la tenías).
6. Verificar con la lista de la sección 8 de abajo.

**Ojo, esto ya no es tan recuperable como antes de que existiera
`instalar.php`**: si se pierde `config.php` solo (el resto del servidor
sigue intacto, incluida la base de datos), el asistente **no** te deja
volver a generarlo — se considera "ya instalado" (lo decide el marcador que
vive fuera del docroot, independiente de `config.php` — ver «Instalador
web» en `web/CLAUDE.md`), así que el sitio queda roto hasta que subas tu
copia privada de `config.php` a mano. Por eso esa copia privada (ver la
tabla de arriba) no es opcional.

## 8. Verificación

Misma lista que la sección "Actualizar el servidor" más arriba, punto 4.

---

## Qué NO hacer

- **No borrar `migrar.php`**: es idempotente y se reutiliza en cada cambio
  de esquema — a diferencia de los utilitarios de un solo uso que ya no
  existen, este se queda.
- **No subir `config.php`**: cada ambiente tiene el suyo con sus propias
  credenciales.
- **No asumir que un cambio está en producción** hasta subirlo de verdad por
  cPanel — no hay CI/CD, nada se despliega solo.
