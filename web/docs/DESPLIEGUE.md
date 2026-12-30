# Despliegue — admin.minimark.cl / app.minimark.cl

No hay CI/CD: todo se sube a mano por el Administrador de archivos de cPanel.

> - **`app.minimark.cl`** (`/home1/migue492/app.minimark.cl`) es el único destino. Tiene datos
>   reales de Fiados: **siempre se actualiza, nunca se instala de cero**.
> - **`admin.minimark.cl`** queda fuera de todo: no subir ni ejecutar nada ahí.
> - Confirmar la carpeta en cPanel → *Dominios* → «Document Root» antes de extraer.

---

# Actualizar el servidor (caso normal)

El ZIP se arma y se prueba según `web/CLAUDE.md`, «Publicar una versión». Hacerlo con las cajas
cerradas y sin ventas pendientes de subir.

## 1. Antes de subir

1. Anotar la versión actual: Configuración → Información del sistema.
2. phpMyAdmin → la base de app.minimark.cl → **Exportar** → SQL → descargar. Abrirlo
   con el Bloc de notas: debe contener «INSERT INTO `fiados`» y terminar con «COMMIT;» y unas
   líneas más. Si está cortado, no seguir.
3. Administrador de archivos → comprimir la carpeta de `app.minimark.cl` completa y descargarla:
   trae el código anterior, `config.php`, `documentos/` y `uploads/`. Guardarla en privado y
   **borrar ese comprimido del servidor**.
4. Guardar el resultado de estas dos consultas (phpMyAdmin → SQL). Solo leen:

```sql
SELECT
  (SELECT COUNT(*) FROM clientes) AS clientes,
  (SELECT COUNT(*) FROM fiados)   AS n_fiados,
  (SELECT COUNT(*) FROM abonos)   AS n_abonos,
  (SELECT COALESCE(SUM(monto),0) FROM fiados) AS total_fiado,
  (SELECT COALESCE(SUM(monto),0) FROM abonos) AS total_abonado,
  (SELECT COALESCE(SUM(monto),0) FROM fiados)
    - (SELECT COALESCE(SUM(monto),0) FROM abonos) AS saldo_total;
```

```sql
SELECT c.id, c.negocio_id, c.nombre, c.apellido,
  (SELECT COALESCE(SUM(f.monto),0) FROM fiados f WHERE f.cliente_id = c.id)
  - (SELECT COALESCE(SUM(a.monto),0) FROM abonos a WHERE a.cliente_id = c.id) AS saldo
FROM clientes c ORDER BY c.id;
```

No unir `clientes`, `fiados` y `abonos` en un mismo `JOIN`: duplica montos.

## 2. Subir y migrar

1. Subir el ZIP a la raíz de `app.minimark.cl` y **Extraer** ahí, sobrescribiendo. No borra nada
   que no venga en el ZIP. Después, borrar el ZIP del servidor.
2. Entrar como administrador a `https://app.minimark.cl/migrar.php` → «Confirmar y ejecutar
   migración». Debe terminar en «Listo. Migraciones aplicadas.». Repetirla no cambia nada.
   Hasta ejecutarla, no usar la caja ni cargar facturas.

`migrar.php` solo agrega tablas y columnas. Las eliminaciones que contiene son de datos ya
retirados en versiones de 2026 (sincronización por tokens, columnas antiguas de productos) y no
tocan Fiados. Se deja en el servidor: exige sesión de administrador.

## 3. Verificación

1. Repetir las dos consultas: **los números deben ser idénticos**.
2. Configuración → Información del sistema muestra la versión nueva.
3. Deben responder *403*: `/config.php`, `/lib/esquema.sql`, `/logs/app.log`. Una dirección
   inexistente responde 404.
4. Entrar como vendedora: no ve Ingresos, Negocios, Usuarios ni Configuración.
5. Abrir una factura con PDF y una foto de Frutas y Verduras.
6. Antes de vender: abrir una caja, una venta de prueba en efectivo, anularla y cerrar.
7. En cada caja abierta, cerrar y volver a abrir la ventana: el programa guardado se renueva solo.

## 4. Volver atrás

1. Extraer encima el comprimido de la versión anterior. La base ampliada sirve también para el
   código antiguo (probado de 1.2.0 a 1.1.0, 1.0.1 y 1.0.0), así que **normalmente basta con esto
   y no se pierde lo registrado después de actualizar**.
2. Restaurar la base solo si los datos quedaron mal: borra todo lo anotado desde el respaldo.
   Antes, exportar la base tal como está.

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

El ZIP de actualización no sirve aquí, porque no trae `instalar.php`. Subir todo `web/`
desde Git menos `docs/`, `scripts/prueba_*` y `config.php` (que en una instalación nueva ni siquiera existe todavía — lo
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
  (Administrador / Vendedor) y los negocios asignados.
- **Productos → Catálogo de productos → Cargar Excel**: sube el catálogo de
  cada negocio (acepta tanto el formato propio del sistema como un Excel
  viejo exportado de Eleventa — ver `docs/MIGRACION_POS.md`). Desde
  2026-12-02 la carga arma una vista previa para revisar antes de aplicar.
- **Configuración → Inteligencia artificial**: activa la lectura de
  facturas con IA y guarda la clave de la API (se valida contra la API real
  antes de cifrarla y guardarla — ver `docs/SEGURIDAD.md`). El modelo
  predeterminado viene en `lib/ia_modelos.php`; el de `config.php` ya no se lee.
  Después de actualizar, presionar **Probar conexión** (costo ínfimo).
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

Cinco cosas distintas hay que poder recuperar; hoy solo las dos primeras
tienen un mecanismo automático. **Ninguna de las 5 debe ir a Git, al ZIP de
distribución ni a un respaldo público** — solo a una copia privada tuya,
fuera del hosting (ver más abajo).

| Qué | Dónde vive | Respaldo automático hoy | Cómo respaldarlo bien |
|---|---|---|---|
| **Base de datos** | MySQL | Sí — Configuración → Respaldos (manual) y/o el cron 7b (diario) | Ya cubierto arriba |
| **Facturas en PDF** | `documentos/facturas/` | Sí — `scripts/respaldo_pdfs.php` (cron 7a, retiene 14 copias) | Ya cubierto arriba |
| **Fotos de Frutas y Verduras** | `uploads/precios_fv/*.webp` | **No, ningún mecanismo lo toca** | Copiar la carpeta completa de vez en cuando (son pocos archivos chicos) a tu copia privada — ej. agregando una línea al mismo `respaldo.sh` del cron: `tar czf "$DEST/precios_fv_$FECHA.tar.gz" -C /home/migue492/app.minimark.cl uploads/precios_fv` |
| **Imágenes de Reportes y sugerencias** | `documentos/reportes/` | **No, ningún mecanismo lo toca** (los textos sí van en la base de datos) | Copiar la carpeta de vez en cuando, igual que las fotos de Frutas y Verduras |
| **`config.php` (credenciales de BD + clave de cifrado de la API de IA)** | Solo en el servidor, nunca en Git | **No, ningún mecanismo lo toca** | **El más importante de respaldar**: si se pierde el servidor y solo se recupera el dump de la base de datos, la clave guardada de la IA queda **indescifrable para siempre** (no hay forma de recuperarla sin este archivo). Guarda una copia tuya, en un lugar privado y seguro (ej. un gestor de contraseñas, o un archivo cifrado aparte) — nunca en Git, nunca en el ZIP de distribución, nunca en una carpeta de respaldos que otros puedan leer. |

**Para recuperar el sistema completo ante una pérdida total del servidor**,
en este orden:
1. Instalar el código desde Git o desde el último ZIP.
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

Misma lista que la sección "Actualizar el servidor" más arriba, punto 3.

---

## Qué NO hacer

- **No borrar `migrar.php`**: es idempotente y se reutiliza en cada cambio
  de esquema — a diferencia de los utilitarios de un solo uso que ya no
  existen, este se queda.
- **No subir `config.php`**: cada ambiente tiene el suyo con sus propias
  credenciales.
- **No asumir que un cambio está en producción** hasta subirlo de verdad por
  cPanel — no hay CI/CD, nada se despliega solo.
