-- Esquema de la base de datos del Sistema de Gestion de Facturas (servidor web).
-- Se importa a mano por phpMyAdmin en una instalacion nueva (ver
-- web/docs/DESPLIEGUE.md, seccion "Instalacion desde cero") -- setup.php, que
-- antes lo ejecutaba automatico, se borro el 2026-11-08. Todas las tablas en
-- InnoDB + utf8mb4 (soporta tildes/ñ). CREATE TABLE IF NOT EXISTS hace que se
-- pueda reimportar sin problema sobre una base ya creada, con una excepcion:
-- caja_sesiones/reposicion_solicitudes/jornadas_trabajador agregan sus
-- llaves foraneas en ALTER TABLE aparte (ver el comentario en cada una) --
-- reimportar sobre una base que YA las tiene falla ahi con "llave duplicada"
-- (inofensivo, no corrompe nada, pero corta el reimport en ese punto; para
-- una base ya poblada usar migrar.php, no reimportar este archivo).

CREATE TABLE IF NOT EXISTS negocios (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  slug      VARCHAR(50)  NOT NULL UNIQUE,        -- identificador corto, ej. "minimark-centro"
  nombre    VARCHAR(150) NOT NULL,
  rut       VARCHAR(20)  NULL,                   -- perfil del negocio
  telefono  VARCHAR(40)  NULL,
  direccion VARCHAR(255) NULL,
  correo    VARCHAR(150) NULL,
  activo    TINYINT(1)   NOT NULL DEFAULT 1,     -- desactivar sin borrar
  -- POS: el control de inventario es opcional y por negocio. Nace APAGADO:
  -- se puede vender sin stock (ver web/docs/POS_DISENO.md seccion 4.0).
  control_stock TINYINT(1) NOT NULL DEFAULT 0,
  color     VARCHAR(7)   NULL,                   -- identificador visual (#rrggbb), ver App\Models\Negocio::PALETA y lib/ui.php::chip_negocio()
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuarios (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nombre        VARCHAR(150),
  rol           VARCHAR(20) NOT NULL DEFAULT 'vendedor',   -- ver lib/permisos.php
  pin_hash      VARCHAR(64) NULL,                          -- cerrojo local de la caja
  color         VARCHAR(7) NULL,                           -- identificador visual (#rrggbb), ver lib/ui.php
  -- Solo para rol='representante' (ver lib/permisos.php): a que proveedor
  -- pertenece. Sin FK inline: "proveedores" se define mucho mas abajo en
  -- este archivo; la integridad la garantiza el codigo (se valida que el
  -- proveedor exista antes de crear la cuenta), igual que producto_proveedor.
  proveedor_id  INT NULL,
  -- Telefono/WhatsApp de contacto del representante (persona), distinto del
  -- telefono comercial del proveedor (empresa) en la tabla "proveedores".
  telefono      VARCHAR(40) NULL,
  -- Desactivar sin borrar (hoy solo se gestiona desde Proveedores, para
  -- representantes): bloquea el login y cierra la sesion si estaba abierta,
  -- pero conserva cuenta, catalogo asignado e historial. Ver lib/auth.php.
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  -- Se llena SOLO al iniciar sesion correctamente (lib/auth.php::login()),
  -- nunca al navegar. Hoy solo se muestra para representantes (Proveedores).
  ultimo_ingreso DATETIME NULL,
  -- Preferencia de tema visual del POS (Clasico/Oscuro/Alta visibilidad),
  -- por usuario. tema_pos_actualizado_en guarda la marca de tiempo (ya
  -- corregida contra el reloj del servidor, ver pos/index.php) con la que
  -- se decide si un guardado nuevo es mas reciente que el ya persistido,
  -- para no perder una eleccion mas nueva ante un reintento atrasado de
  -- otro dispositivo. Ver lib/pos.php/PosApiController, accion "tema".
  tema_pos VARCHAR(20) NOT NULL DEFAULT 'clasico',
  tema_pos_actualizado_en DATETIME(3) NULL,
  -- Meta mensual de ventas (Home del vendedor, Fase 4): solo aplica a
  -- rol='vendedor'; NULL = sin meta asignada/desactivada. Ver web/CLAUDE.md.
  meta_mensual  DECIMAL(14,2) NULL,
  -- Avatar elegido (2026-12-25): clave de archivo en assets/avatares/ (ej.
  -- "animal_fox" o "persona_man_farmer"), sin extension ni ruta -- NULL =
  -- sigue mostrando la inicial del nombre (el default de siempre). Ver
  -- lib/ui.php::avatares_disponibles()/avatar_html().
  avatar        VARCHAR(40) NULL,
  creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Intentos de login (Fase 5 de la migracion, hallazgo H1 de la auditoria):
-- sin esto, nada impedia probar contraseñas sin limite. Se cuentan los
-- fallidos recientes por correo O por IP (ver lib/auth.php,
-- motivo_bloqueo_login()); la IP nunca se guarda en claro, solo su hash.
CREATE TABLE IF NOT EXISTS intentos_login (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  email     VARCHAR(150) NOT NULL,
  ip_hash   CHAR(64) NOT NULL,
  exitoso   TINYINT(1) NOT NULL DEFAULT 0,
  creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_intentos_email (email, creado_en),
  INDEX idx_intentos_ip (ip_hash, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS usuario_negocio (
  usuario_id INT NOT NULL,
  negocio_id INT NOT NULL,
  PRIMARY KEY (usuario_id, negocio_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS facturas (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  uuid_local     CHAR(36) NOT NULL UNIQUE,       -- mismo UUID que genera el PC (idempotencia)
  negocio_id     INT NOT NULL,
  proveedor      VARCHAR(255),
  razon_social   VARCHAR(255),
  rut_emisor     VARCHAR(20),
  numero_factura VARCHAR(50),
  fecha          DATE,
  total          DECIMAL(14,2),
  moneda         VARCHAR(10) DEFAULT 'CLP',
  confianza      DOUBLE,
  notas          TEXT,
  lectura_ia     TEXT NULL,                           -- JSON: que leyo la IA, que se corrigio a mano, receptor, neto, IVA... (solo origen='web')
  ruta_pdf       VARCHAR(255),
  origen         VARCHAR(10) NOT NULL DEFAULT 'sync', -- 'sync' (app de escritorio) | 'web' (subida directa con IA)
  creada_por     INT NULL,                            -- usuario que la subió (solo origen='web')
  creada_en      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizada_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  eliminada_en   TIMESTAMP NULL,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (creada_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  INDEX idx_negocio (negocio_id),
  INDEX idx_fecha (fecha),
  INDEX idx_rut (rut_emisor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS detalle_factura (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  factura_id      INT NOT NULL,
  descripcion     VARCHAR(255),
  cantidad        DOUBLE,
  precio_unitario DECIMAL(14,2),
  descuento       DECIMAL(14,2),
  monto           DECIMAL(14,2),
  afecto_iva      TINYINT(1) DEFAULT 1,
  precio_sugerido DECIMAL(14,2),
  FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Modulo Fiados (web-nativo, no participa de la sincronizacion) =====

-- Clientes a quienes el negocio vende a credito. Uno por negocio.
CREATE TABLE IF NOT EXISTS clientes (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id INT NOT NULL,
  nombre     VARCHAR(100) NOT NULL,
  apellido   VARCHAR(100) NULL,
  telefono   VARCHAR(40)  NULL,
  direccion  VARCHAR(255) NULL,
  correo     VARCHAR(150) NULL,
  activo     TINYINT(1)   NOT NULL DEFAULT 1,     -- desactivar sin borrar historial
  creado_en  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  INDEX idx_cliente_negocio (negocio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fiados: cargos a credito que aumentan la deuda del cliente.
CREATE TABLE IF NOT EXISTS fiados (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id  INT NOT NULL,
  fecha       DATE NOT NULL,
  monto       DECIMAL(14,2) NOT NULL,
  descripcion VARCHAR(255) NULL,
  venta_id    INT NULL,                            -- si nacio de una venta del POS
  creado_en   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
  INDEX idx_fiado_cliente (cliente_id),
  INDEX idx_fiado_venta (venta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Abonos: pagos que disminuyen la deuda del cliente (cuenta corriente).
CREATE TABLE IF NOT EXISTS abonos (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT NOT NULL,
  fecha      DATE NOT NULL,
  monto      DECIMAL(14,2) NOT NULL,
  nota       VARCHAR(255) NULL,
  creado_en  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE,
  INDEX idx_abono_cliente (cliente_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Auditoria (rastro de acciones sensibles de los modulos) =====
-- Guarda snapshot del usuario (nombre + rol) para que el registro siga siendo
-- legible aunque el usuario se elimine. cliente_id es un entero suelto (sin FK):
-- si el cliente se borra, la fila de auditoria se conserva con su descripcion.
CREATE TABLE IF NOT EXISTS auditoria (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id      INT NULL,
  usuario_nombre  VARCHAR(120) NULL,
  rol             VARCHAR(20) NULL,
  modulo          VARCHAR(30) NOT NULL,
  accion          VARCHAR(40) NOT NULL,
  cliente_id      INT NULL,
  descripcion     VARCHAR(255) NULL,
  detalle         TEXT NULL,
  referencia_tipo VARCHAR(20) NULL,
  referencia_id   INT NULL,
  -- Negocio al que corresponde la accion, cuando aplica (NULL = no se sabe
  -- o no aplica a uno en particular -- ver alcance_global). Agregada
  -- 2026-12-10 junto con el modulo Configuracion (ver web/CLAUDE.md).
  negocio_id      INT NULL,
  -- Distingue, cuando negocio_id es NULL, una accion realmente global (el
  -- sistema completo, ej. un respaldo o la clave de la IA) de una donde
  -- simplemente no se pudo determinar el negocio ("Sin especificar").
  -- Si negocio_id SI tiene valor, alcance_global siempre debe ser 0 --
  -- registrar_auditoria() lo fuerza para que nunca queden en contradiccion.
  -- Agregada 2026-12-10 (Fase 5 de Configuracion/Auditoria, Etapa 1).
  alcance_global  TINYINT(1) NOT NULL DEFAULT 0,
  creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE SET NULL,
  INDEX idx_aud_modulo (modulo, creado_en),
  INDEX idx_aud_cliente (cliente_id),
  INDEX idx_aud_ref (referencia_tipo, referencia_id),
  INDEX idx_aud_negocio (negocio_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Modulo Ingresos (cortes de caja que envia Eleventa por correo) =====

-- Correo crudo recibido (auditoria + permite reprocesar si cambia el parser).
CREATE TABLE IF NOT EXISTS correos_corte (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id   INT NULL,                          -- NULL si no se pudo identificar
  message_id   VARCHAR(255) NULL UNIQUE,          -- idempotencia (Message-ID o hash manual)
  remitente    VARCHAR(255) NULL,
  destinatario VARCHAR(255) NULL,                 -- corte-{slug}@... identifica el negocio
  asunto       VARCHAR(255) NULL,
  recibido_en  DATETIME NULL,
  cuerpo       MEDIUMTEXT,                        -- HTML/texto tal cual llego
  origen       VARCHAR(10) NOT NULL DEFAULT 'imap',      -- imap | manual
  estado       VARCHAR(15) NOT NULL DEFAULT 'pendiente', -- pendiente | procesado | error
  error        TEXT NULL,
  procesado_en DATETIME NULL,
  creado_en    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE SET NULL,
  INDEX idx_correo_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cajeros de Eleventa (se crean solos al aparecer en un corte). El vinculo
-- opcional a un usuario web permite reportes "por vendedor de la plataforma".
CREATE TABLE IF NOT EXISTS cajeros (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id INT NOT NULL,
  nombre     VARCHAR(150) NOT NULL,
  usuario_id INT NULL,
  creado_en  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cajero (negocio_id, nombre),
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Un corte = un cierre de turno/caja de Eleventa.
CREATE TABLE IF NOT EXISTS cortes (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id           INT NOT NULL,
  correo_id            INT NULL,
  cajero_id            INT NULL,
  caja                 VARCHAR(80) NULL,          -- ej. "Caja Principal" (del asunto)
  abierto_en           DATETIME NULL,
  cerrado_en           DATETIME NOT NULL,
  ventas_totales       DECIMAL(14,2) NULL,
  ganancia             DECIMAL(14,2) NULL,
  numero_ventas        INT NULL,
  fondo_caja           DECIMAL(14,2) NULL,
  ventas_efectivo      DECIMAL(14,2) NULL,
  abonos_efectivo      DECIMAL(14,2) NULL,
  entradas_caja        DECIMAL(14,2) NULL,
  salidas_caja         DECIMAL(14,2) NULL,
  efectivo_esperado    DECIMAL(14,2) NULL,
  ventas_tarjeta       DECIMAL(14,2) NULL,
  ventas_credito       DECIMAL(14,2) NULL,
  ventas_vales         DECIMAL(14,2) NULL,
  ventas_transferencia DECIMAL(14,2) NULL,
  -- Columnas que aporta el POS propio (los cortes de Eleventa las dejan NULL).
  -- recaudado_efectivo: pagos de cuentas de terceros cobrados en efectivo
  -- (Klap y similares, retirado 2026-11-14 - ver web/CLAUDE.md, modulo
  -- Servicios). Se deja la columna para no perder el valor de los cortes
  -- viejos que la tuvieron; en los cortes nuevos siempre queda en 0.
  recaudado_efectivo   DECIMAL(14,2) NULL,
  diferencia           DECIMAL(14,2) NULL,   -- contado - esperado en el arqueo
  creado_en            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en       TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_corte (negocio_id, cerrado_en, cajero_id),  -- reprocesar no duplica
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (correo_id)  REFERENCES correos_corte(id) ON DELETE SET NULL,
  FOREIGN KEY (cajero_id)  REFERENCES cajeros(id) ON DELETE SET NULL,
  INDEX idx_corte_negocio_fecha (negocio_id, cerrado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Movimientos de caja del corte (retiros, pagos a proveedores, entradas).
CREATE TABLE IF NOT EXISTS corte_movimientos (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  corte_id    INT NOT NULL,
  tipo        VARCHAR(10) NOT NULL,               -- entrada | salida
  hora        VARCHAR(10) NULL,                   -- ej. "4:55pm" (Eleventa no da la fecha)
  descripcion VARCHAR(255) NULL,
  monto       DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ventas por departamento del corte (la seccion "Ventas por Departamento").
CREATE TABLE IF NOT EXISTS corte_departamentos (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  corte_id     INT NOT NULL,
  departamento VARCHAR(150) NOT NULL,
  monto        DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- "Ventas por proveedor" del corte (ver web/CLAUDE.md) -- mismo patron que
-- corte_departamentos de arriba, con cantidad ademas de monto.
CREATE TABLE IF NOT EXISTS corte_proveedores (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  corte_id  INT NOT NULL,
  proveedor VARCHAR(150) NOT NULL,
  cantidad  DECIMAL(14,3) NOT NULL DEFAULT 0,
  monto     DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (corte_id) REFERENCES cortes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Base de Datos de Productos (catalogo cargado desde el Excel de Eleventa) =====

-- Catalogo de productos por negocio. Lo usa el Gestor de Etiquetas para buscar
-- por codigo de barra o por nombre. Se reemplaza completo en cada carga de Excel.
-- CATALOGO COMPARTIDO entre los negocios (ver web/docs/POS_DISENO.md 7.1): agregar
-- un producto o cambiar un precio se refleja en los dos locales. Mismo criterio
-- que precios_fv y categorias_gasto. El STOCK no se comparte: vive en
-- producto_stock, una fila por producto y negocio.
CREATE TABLE IF NOT EXISTS productos (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  codigo         VARCHAR(40)  NOT NULL,           -- codigo de barra / codigo Eleventa
  nombre         VARCHAR(255) NOT NULL,
  precio_costo   DECIMAL(14,2) NULL,
  precio_venta   DECIMAL(14,2) NULL,
  precio_mayoreo DECIMAL(14,2) NULL,
  departamento   VARCHAR(150) NULL,
  tipo_venta     VARCHAR(30)  NULL,
  carga_id       INT NULL,                        -- de que subida vino
  activo         TINYINT(1)   NOT NULL DEFAULT 1, -- ocultar de la venta sin borrar
  afecto_iva     TINYINT(1)   NOT NULL DEFAULT 1,
  creado_por      INT NULL,
  actualizado_por INT NULL,
  actualizado_en  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_producto_codigo (codigo),         -- 1 codigo en todo el sistema
  INDEX idx_producto_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Existencias por local. "Que es y cuanto vale" es compartido; "cuantos tengo"
-- es de cada negocio. Se llena recien al activar el inventario (Etapa 4).
CREATE TABLE IF NOT EXISTS producto_stock (
  producto_id    INT NOT NULL,
  negocio_id     INT NOT NULL,
  stock          DECIMAL(14,3) NOT NULL DEFAULT 0,
  stock_minimo   DECIMAL(14,3) NULL,
  actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (producto_id, negocio_id),
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  FOREIGN KEY (negocio_id)  REFERENCES negocios(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Una carga = una subida de Excel. Da la "ultima actualizacion" y el historial.
CREATE TABLE IF NOT EXISTS producto_cargas (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id      INT NOT NULL,
  archivo_nombre  VARCHAR(255) NULL,
  total_productos INT NOT NULL DEFAULT 0,
  total_omitidos  INT NOT NULL DEFAULT 0,          -- filas sin codigo/nombre descartadas
  total_nuevos       INT NOT NULL DEFAULT 0,       -- productos que no existian
  total_actualizados INT NOT NULL DEFAULT 0,       -- productos que ya estaban
  cargado_por     INT NULL,
  cargado_en      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id)  REFERENCES negocios(id)  ON DELETE CASCADE,
  FOREIGN KEY (cargado_por) REFERENCES usuarios(id)  ON DELETE SET NULL,
  INDEX idx_carga_negocio (negocio_id, cargado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Unificar catalogos: compara los Excel de dos negocios antes de fusionarlos
-- en el catalogo compartido. Una fila = una corrida de comparacion.
CREATE TABLE IF NOT EXISTS producto_unificaciones (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  negocio_a_id     INT NOT NULL,
  negocio_b_id     INT NOT NULL,
  archivo_a_nombre VARCHAR(255) NULL,
  archivo_b_nombre VARCHAR(255) NULL,
  total_igual      INT NOT NULL DEFAULT 0,
  total_conflicto_precio  INT NOT NULL DEFAULT 0,
  total_conflicto_nombre  INT NOT NULL DEFAULT 0,
  total_conflicto_categoria INT NOT NULL DEFAULT 0, -- categoria/proveedores/estado (2026-12-02, Etapa 3)
  total_solo_a     INT NOT NULL DEFAULT 0,
  total_solo_b     INT NOT NULL DEFAULT 0,
  total_revisar    INT NOT NULL DEFAULT 0,
  categorias_nuevas  TEXT NULL,  -- JSON: nombres que se crearan al confirmar
  proveedores_nuevos TEXT NULL,  -- JSON: nombres que se crearan al confirmar
  estado           VARCHAR(12) NOT NULL DEFAULT 'revisando', -- revisando|aplicada|descartada
  creado_por       INT NULL,
  creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  aplicado_por     INT NULL,
  aplicado_en      TIMESTAMP NULL,
  total_nuevos       INT NULL, -- solo se llena al aplicar
  total_actualizados INT NULL,
  FOREIGN KEY (negocio_a_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (negocio_b_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (creado_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (aplicado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Un producto dentro de una comparacion. "_a"/"_b" son los datos tal como
-- venian en cada Excel; "_final" es lo que se decidio guardar (null hasta
-- resolver un conflicto o un caso a revisar).
CREATE TABLE IF NOT EXISTS producto_unificacion_items (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  unificacion_id     INT NOT NULL,
  grupo              VARCHAR(20) NOT NULL, -- igual|conflicto_precio|conflicto_nombre|solo_a|solo_b|revisar
  codigo_a           VARCHAR(40) NULL,
  codigo_b           VARCHAR(40) NULL,
  nombre_a           VARCHAR(255) NULL,
  nombre_b           VARCHAR(255) NULL,
  precio_costo_a     DECIMAL(14,2) NULL,
  precio_costo_b     DECIMAL(14,2) NULL,
  precio_venta_a     DECIMAL(14,2) NULL,
  precio_venta_b     DECIMAL(14,2) NULL,
  precio_mayoreo_a   DECIMAL(14,2) NULL,
  precio_mayoreo_b   DECIMAL(14,2) NULL,
  departamento_a     VARCHAR(150) NULL,
  departamento_b     VARCHAR(150) NULL,
  tipo_venta_a       VARCHAR(30) NULL,
  tipo_venta_b       VARCHAR(30) NULL,
  nombre_sugerido    VARCHAR(255) NULL,
  decision           VARCHAR(15) NULL, -- a|b|personalizado|distinto
  codigo_final       VARCHAR(40) NULL,
  nombre_final       VARCHAR(255) NULL,
  precio_costo_final DECIMAL(14,2) NULL,
  precio_venta_final DECIMAL(14,2) NULL,
  precio_mayoreo_final DECIMAL(14,2) NULL,
  departamento_final VARCHAR(150) NULL,
  tipo_venta_final   VARCHAR(30) NULL,
  resuelto           TINYINT(1) NOT NULL DEFAULT 0,
  -- Categoria/proveedores/estado (2026-12-02, Etapa 3): se resuelven aparte de
  -- precio/nombre -- un item puede estar "resuelto" en precio/nombre y seguir
  -- pendiente en categoria, o viceversa.
  categoria_a         VARCHAR(150) NULL,
  categoria_b         VARCHAR(150) NULL,
  categoria_final     VARCHAR(150) NULL,
  categoria_nueva     TINYINT(1) NOT NULL DEFAULT 0, -- no existia en categorias_producto
  categoria_conflicto TINYINT(1) NOT NULL DEFAULT 0, -- A y B traen categoria distinta, no vacia
  categoria_resuelta  TINYINT(1) NOT NULL DEFAULT 1, -- 0 mientras categoria_conflicto=1 sin decidir
  categoria_decision  VARCHAR(15) NULL, -- a|b (solo cuando hubo conflicto)
  proveedores_a       VARCHAR(255) NULL,
  proveedores_b       VARCHAR(255) NULL,
  proveedores_final   VARCHAR(500) NULL, -- union A+B (+ los ya asociados en la BD, se completa al aplicar)
  proveedores_nuevos  VARCHAR(255) NULL, -- de esta fila: cuales no existian aun en "proveedores"
  activo_a            TINYINT(1) NULL,
  activo_b            TINYINT(1) NULL,
  activo_final        TINYINT(1) NULL, -- null = conservar el estado actual del producto
  FOREIGN KEY (unificacion_id) REFERENCES producto_unificaciones(id) ON DELETE CASCADE,
  INDEX idx_unif_items (unificacion_id, grupo, resuelto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Importar catalogo (2026-12-02, formato propio + vista previa): subir un
-- Excel ya NO aplica los cambios al toque -- arma una vista previa (esta
-- tabla + la de items) que el administrador revisa y confirma. Mismo
-- patron que producto_unificaciones de arriba (cabecera + items), para
-- poder aplicar/descartar sin tocar la base de datos hasta confirmar.
CREATE TABLE IF NOT EXISTS producto_importaciones (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id         INT NULL,              -- solo para el historial; el catalogo es compartido
  archivo_nombre     VARCHAR(255) NULL,
  total_filas        INT NOT NULL DEFAULT 0,
  total_nuevos       INT NOT NULL DEFAULT 0,
  total_actualizados INT NOT NULL DEFAULT 0,
  total_sin_cambios  INT NOT NULL DEFAULT 0,
  total_omitidos     INT NOT NULL DEFAULT 0, -- filas sin codigo/nombre (ver parsear_excel_productos)
  categorias_nuevas  TEXT NULL,              -- JSON: nombres que se crearan al confirmar
  proveedores_nuevos TEXT NULL,              -- JSON: nombres que se crearan al confirmar
  estado             VARCHAR(12) NOT NULL DEFAULT 'revisando', -- revisando|aplicada|descartada
  creado_por         INT NULL,
  creado_en          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  aplicado_por       INT NULL,
  aplicado_en        TIMESTAMP NULL,
  FOREIGN KEY (negocio_id)   REFERENCES negocios(id) ON DELETE SET NULL,
  FOREIGN KEY (creado_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (aplicado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Un producto dentro de una vista previa de importacion. Los valores son los
-- PROPUESTOS por el Excel (null = la celda venia vacia, no se toca ese dato
-- al aplicar). "accion" ya viene decidida al generar la vista previa
-- (comparando contra el catalogo real en ese momento).
CREATE TABLE IF NOT EXISTS producto_importacion_items (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  importacion_id     INT NOT NULL,
  codigo             VARCHAR(40) NOT NULL,
  nombre             VARCHAR(255) NOT NULL,
  precio_costo       DECIMAL(14,2) NULL,
  precio_venta       DECIMAL(14,2) NULL,
  precio_mayoreo     DECIMAL(14,2) NULL,     -- solo lo trae un Excel viejo de Eleventa; el propio ya no lo pide
  tipo_venta         VARCHAR(30) NULL,
  categoria          VARCHAR(150) NULL,      -- null = no vino en el Excel
  categoria_nueva    TINYINT(1) NOT NULL DEFAULT 0,
  proveedores        VARCHAR(255) NULL,      -- texto tal cual la celda (nombres separados por coma); null = no vino
  proveedores_nuevos VARCHAR(255) NULL,      -- cuales de esos nombres son nuevos (para mostrar)
  activo             TINYINT(1) NULL,        -- null = no vino el Estado en el Excel
  accion             VARCHAR(12) NOT NULL,   -- nuevo|actualizado|sin_cambios
  cambia_categoria   TINYINT(1) NOT NULL DEFAULT 0,
  cambia_proveedores TINYINT(1) NOT NULL DEFAULT 0,
  cambia_estado      TINYINT(1) NOT NULL DEFAULT 0,
  detalle            TEXT NULL,              -- JSON antes/despues de nombre/precios/tipo de venta
  FOREIGN KEY (importacion_id) REFERENCES producto_importaciones(id) ON DELETE CASCADE,
  INDEX idx_pimp_items (importacion_id, accion)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Modulo Gastos (gastos operacionales del negocio: agua, luz, sueldos...) =====
-- Web-nativo (la web es la fuente de verdad). Solo lo ve el administrador.

-- Categorias editables de gasto (compartidas entre negocios; el dueno es uno).
CREATE TABLE IF NOT EXISTS categorias_gasto (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  nombre    VARCHAR(80) NOT NULL,
  activo    TINYINT(1)  NOT NULL DEFAULT 1,           -- desactivar sin borrar
  orden     INT         NOT NULL DEFAULT 0,           -- orden de aparicion
  creado_en TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_categoria_gasto (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- La tabla `gastos` se crea mas abajo, despues de `caja_movimientos` (Modulo
-- Ventas/POS): desde la integracion Salidas de Caja <-> Gastos (2026-12-11)
-- tiene una FK opcional hacia esa tabla, que tiene que existir primero.

-- Categorias base (idempotente: no duplica si ya existen).
INSERT IGNORE INTO categorias_gasto (nombre, orden) VALUES
  ('Agua', 10), ('Luz', 20), ('Gas', 30), ('Sueldos', 40),
  ('Arriendo', 50), ('Internet/Teléfono', 60), ('Mantención', 70),
  ('Gastos de caja', 80), ('Otros', 999);

-- ===== Modulo Frutas y Verduras (lista de precios compartida) =====
-- Web-nativo. Una sola lista para ambos negocios (sin negocio_id): la compra de
-- frutas/verduras la hace una persona para todos. Editan admin y vendedores;
-- todos consultan. actualizado_en se refresca solo al editar (fecha vigente).
CREATE TABLE IF NOT EXISTS precios_fv (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  nombre          VARCHAR(120) NOT NULL,
  precio          DECIMAL(14,2) NOT NULL,
  unidad          VARCHAR(20) NOT NULL DEFAULT 'kilo',   -- kilo, unidad, bandeja...
  -- Categoria de la consulta rapida de precios (ya no es solo "Frutas y
  -- Verduras"): frutas_verduras | cecinas_quesos | sin_codigo. Mismo modulo,
  -- misma tabla, solo se filtra por esta columna en vez de duplicar nada.
  categoria       VARCHAR(20) NOT NULL DEFAULT 'frutas_verduras',
  imagen          VARCHAR(255) NULL,                     -- ruta relativa en uploads/precios_fv/
  observacion     VARCHAR(255) NULL,
  activo          TINYINT(1) NOT NULL DEFAULT 1,
  actualizado_por INT NULL,
  actualizado_en  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  INDEX idx_precio_nombre (nombre),
  INDEX idx_precio_categoria (categoria)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Modulo Ventas / POS (reemplazo de Eleventa) =====
-- Diseno completo en web/docs/POS_DISENO.md. Web-nativo: la web es la fuente de
-- verdad. Las tablas se crean desde la Etapa 1 aunque algunas columnas (stock)
-- recien se usen cuando se active el control de inventario (Etapa 4).

-- Turno de caja: apertura con fondo, cierre con arqueo y diferencia.
CREATE TABLE IF NOT EXISTS caja_sesiones (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  uuid              CHAR(36) NOT NULL UNIQUE,
  negocio_id        INT NOT NULL,
  caja              VARCHAR(80) NULL,                 -- nombre del terminal ("Caja 1")
  -- 'fisica' (Principal/Secundaria: cajón con efectivo) | 'express' (celular/
  -- tablet, sin efectivo — ver lib/pos.php y app/views/pos/index.php). El tipo
  -- NO se adivina del nombre "caja": si mañana se renombra la opción del
  -- combo, el comportamiento no debe cambiar solo por eso.
  tipo              VARCHAR(10) NOT NULL DEFAULT 'fisica',
  usuario_apertura  INT NULL,
  fondo_inicial     DECIMAL(14,2) NOT NULL DEFAULT 0,
  abierto_en        DATETIME NOT NULL,
  usuario_cierre    INT NULL,
  cerrado_en        DATETIME NULL,
  efectivo_contado  DECIMAL(14,2) NULL,               -- lo que el cajero cuenta a mano
  efectivo_esperado DECIMAL(14,2) NULL,               -- lo que calcula el sistema
  diferencia        DECIMAL(14,2) NULL,               -- contado - esperado
  estado            VARCHAR(8) NOT NULL DEFAULT 'abierta',  -- abierta | cerrada
  corte_id          INT NULL,                         -- corte generado al cerrar
  nota              VARCHAR(255) NULL,
  creado_en         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en    TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- Columna generada: solo vale algo mientras la sesion esta 'abierta' (si
  -- no, NULL). Junto al UNIQUE de abajo, impide que dos sesiones con el
  -- mismo negocio + nombre de caja queden abiertas a la vez — la traba real
  -- contra la carrera de dos clics simultaneos (el aviso en pantalla es solo
  -- informativo). MySQL permite cualquier cantidad de NULL en un indice
  -- UNIQUE, asi que las sesiones ya cerradas no se ven afectadas.
  caja_abierta_clave VARCHAR(100) GENERATED ALWAYS AS (
      CASE WHEN estado = 'abierta' THEN CONCAT(negocio_id, '|', COALESCE(caja, '')) ELSE NULL END
  ) STORED,
  INDEX idx_sesion_negocio (negocio_id, estado),
  UNIQUE KEY uq_caja_sesion_abierta (caja_abierta_clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Las llaves foraneas se agregan por separado (no inline arriba) y la de
-- negocio_id usa RESTRICT en vez de CASCADE: MySQL 8 prohibe una accion
-- CASCADE/SET NULL/SET DEFAULT sobre una columna que alimenta una columna
-- GENERATED (acá, negocio_id alimenta caja_abierta_clave) -- error #1215,
-- confirmado al instalar de cero en app.minimark.cl, 2026-12-16. No cambia
-- ningun comportamiento real: ningun negocio se borra fisicamente nunca
-- (siempre se desactiva con activo=0, confirmado por grep en app/Models),
-- asi que este CASCADE jamas se disparaba en la practica.
ALTER TABLE caja_sesiones ADD CONSTRAINT fk_cajases_negocio  FOREIGN KEY (negocio_id)       REFERENCES negocios(id) ON DELETE RESTRICT;
ALTER TABLE caja_sesiones ADD CONSTRAINT fk_cajases_apertura FOREIGN KEY (usuario_apertura) REFERENCES usuarios(id) ON DELETE SET NULL;
ALTER TABLE caja_sesiones ADD CONSTRAINT fk_cajases_cierre   FOREIGN KEY (usuario_cierre)   REFERENCES usuarios(id) ON DELETE SET NULL;
ALTER TABLE caja_sesiones ADD CONSTRAINT fk_cajases_corte    FOREIGN KEY (corte_id)         REFERENCES cortes(id)   ON DELETE SET NULL;

-- Entradas/salidas de efectivo del turno (F7/F8 en la pantalla de venta).
-- uuid (opcional; todo movimiento nuevo lo trae) = idempotencia real: el
-- UNIQUE hace que un reintento/doble clic/solicitud simultanea con el mismo
-- uuid jamas pueda insertar una segunda fila (ver registrar_movimiento_caja()
-- en lib/pos.php). anulado_en (opcional) = soft-cancel: anular un movimiento
-- vinculado a un gasto NUNCA borra la fila -- si se borrara, el uuid quedaria
-- libre para que un reintento tardio de la creacion original la reviviera --
-- resumen_caja()/movimientos_caja() excluyen toda fila con anulado_en
-- poblado, asi que no participa del arqueo ni del detalle del corte.
CREATE TABLE IF NOT EXISTS caja_movimientos (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  caja_sesion_id INT NOT NULL,
  tipo           VARCHAR(8) NOT NULL,                 -- entrada | salida
  monto          DECIMAL(14,2) NOT NULL,
  motivo         VARCHAR(255) NULL,
  usuario_id     INT NULL,
  uuid           CHAR(36) NULL,
  anulado_en     DATETIME NULL,
  creado_en      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)      ON DELETE SET NULL,
  INDEX idx_cajamov_sesion (caja_sesion_id),
  UNIQUE KEY uq_cajamov_uuid (uuid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cada gasto real registrado. caja_movimiento_id (opcional) vincula un gasto
-- creado automaticamente desde una salida de caja del POS (Integracion
-- Salidas de Caja <-> Gastos, 2026-12-11) -- NULL = gasto manual de siempre,
-- igual que antes. UNIQUE 1 a 1: un movimiento de caja nunca genera mas de
-- un gasto. No existe columna equivalente en caja_movimientos: para saber si
-- un movimiento ya generó un gasto se consulta esta tabla por
-- caja_movimiento_id (ver registrar_movimiento_caja() en lib/pos.php).
CREATE TABLE IF NOT EXISTS gastos (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id         INT NOT NULL,
  categoria_id       INT NOT NULL,
  fecha              DATE NOT NULL,
  monto              DECIMAL(14,2) NOT NULL,
  descripcion        VARCHAR(255) NULL,
  creado_por         INT NULL,
  caja_movimiento_id INT NULL,
  creado_en          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id)         REFERENCES negocios(id)         ON DELETE CASCADE,
  FOREIGN KEY (categoria_id)       REFERENCES categorias_gasto(id) ON DELETE RESTRICT,
  FOREIGN KEY (creado_por)         REFERENCES usuarios(id)         ON DELETE SET NULL,
  FOREIGN KEY (caja_movimiento_id) REFERENCES caja_movimientos(id) ON DELETE SET NULL,
  INDEX idx_gasto_negocio_fecha (negocio_id, fecha),
  UNIQUE KEY uq_gasto_cajamov (caja_movimiento_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cabecera de venta. uuid = idempotencia (lo genera la caja, incluso offline);
-- folio = correlativo por negocio que asigna el servidor al registrarla.
CREATE TABLE IF NOT EXISTS ventas (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  uuid             CHAR(36) NOT NULL UNIQUE,
  negocio_id       INT NOT NULL,
  caja_sesion_id   INT NULL,
  usuario_id       INT NULL,                          -- cajero
  cliente_id       INT NULL,                          -- solo si fue venta fiado
  folio            INT NULL,                          -- correlativo POR NEGOCIO
  fecha            DATETIME NOT NULL,
  subtotal         DECIMAL(14,2) NOT NULL,
  descuento_total  DECIMAL(14,2) NOT NULL DEFAULT 0,
  total            DECIMAL(14,2) NOT NULL,
  costo_total      DECIMAL(14,2) NULL,                -- para la ganancia real
  pago_con         DECIMAL(14,2) NULL,                -- con cuanto pago (efectivo)
  vuelto           DECIMAL(14,2) NULL,
  estado           VARCHAR(12) NOT NULL DEFAULT 'completada',  -- completada | anulada
  anulada_en       DATETIME NULL,
  anulada_por      INT NULL,
  motivo_anulacion VARCHAR(255) NULL,
  origen           VARCHAR(8) NOT NULL DEFAULT 'online',       -- online | offline
  nota             VARCHAR(255) NULL,
  creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en   TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id)     REFERENCES negocios(id)      ON DELETE CASCADE,
  FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
  FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)      ON DELETE SET NULL,
  FOREIGN KEY (anulada_por)    REFERENCES usuarios(id)      ON DELETE SET NULL,
  FOREIGN KEY (cliente_id)     REFERENCES clientes(id)      ON DELETE SET NULL,
  UNIQUE KEY uq_venta_folio (negocio_id, folio),
  INDEX idx_venta_negocio_fecha (negocio_id, fecha),
  INDEX idx_venta_sesion (caja_sesion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lineas de la venta. producto_id es NULL en "Producto Comun" y monto libre;
-- nombre/codigo/departamento son snapshots (el catalogo puede cambiar despues).
CREATE TABLE IF NOT EXISTS venta_items (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  venta_id        INT NOT NULL,
  producto_id     INT NULL,
  codigo          VARCHAR(40) NULL,
  nombre          VARCHAR(255) NOT NULL,
  departamento    VARCHAR(150) NULL,
  -- Nombre del proveedor PRINCIPAL del producto al momento de la venta
  -- (snapshot, igual criterio que departamento -- ver web/CLAUDE.md "Ventas
  -- por proveedor"). NULL si el producto no tenia proveedor asignado.
  proveedor       VARCHAR(150) NULL,
  cantidad        DECIMAL(14,3) NOT NULL,
  precio_unitario DECIMAL(14,2) NOT NULL,
  descuento       DECIMAL(14,2) NOT NULL DEFAULT 0,
  total           DECIMAL(14,2) NOT NULL,
  costo_unitario  DECIMAL(14,2) NULL,
  afecto_iva      TINYINT(1) NOT NULL DEFAULT 1,
  promocion_id    INT NULL,                          -- que promo rebajo esta linea
  -- Devolución de UN artículo suelto (no de la venta completa — eso es
  -- ventas.estado='anulada'). Ver devolver_articulo_venta() en lib/pos.php:
  -- solo en ventas de un único medio de pago y con la caja todavía abierta.
  devuelto_en     DATETIME NULL,
  devuelto_por    INT NULL,
  FOREIGN KEY (venta_id)    REFERENCES ventas(id)    ON DELETE CASCADE,
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL,
  FOREIGN KEY (devuelto_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  INDEX idx_vitem_venta (venta_id),
  INDEX idx_vitem_producto (producto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Pagos de la venta. Varias filas = pago mixto (efectivo + tarjeta, etc.).
CREATE TABLE IF NOT EXISTS venta_pagos (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  venta_id   INT NOT NULL,
  medio      VARCHAR(15) NOT NULL,      -- efectivo | tarjeta | transferencia | credito
  monto      DECIMAL(14,2) NOT NULL,
  referencia VARCHAR(120) NULL,         -- n. de operacion (tambien el id de Mercado Pago si se verifico)
  -- Verificacion automatica de transferencias (Mercado Pago, ver web/CLAUDE.md):
  -- distingue una transferencia que el sistema confirmo solo contra la API de
  -- una que la vendedora dio por buena a mano (palabra del cliente). Nunca
  -- cambia el comportamiento de cobro -- es solo un dato de auditoria.
  verificado_automaticamente TINYINT(1) NOT NULL DEFAULT 0,
  -- Mercado Pago Point (2026-12-27): que maquina proceso este pago, si fue
  -- con tarjeta vía Point -- NULL para efectivo/transferencia/credito y
  -- para tarjeta cobrada manualmente (integracion desactivada o "Cobro
  -- manual"). Junto con "referencia" (el payment_id de Mercado Pago, mismo
  -- campo que ya usa transferencia) y verificado_automaticamente, alcanza
  -- para distinguir en el historial que venta se cobro por la integracion.
  mp_terminal_id VARCHAR(80) NULL,
  -- Etapa 2 (efectivo + IVA seleccionable, Mercado Pago Point): condicion
  -- tributaria con la que quedo registrado este pago ('afecta'/'exenta'),
  -- solo para efectivo/tarjeta cuando el negocio tiene el selector activado
  -- -- NULL para transferencia/credito y para quien no usa esta funcion.
  condicion_tributaria VARCHAR(10) NULL,
  FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE CASCADE,
  INDEX idx_vpago_venta (venta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ventas offline sincronizadas con una atribucion que NO se pudo confirmar
-- tal cual venia del celular (caja original ya cerrada, instalacion
-- distinta, o sin instalacion_id por ser una venta en cola de antes de este
-- cambio) -- ver web/CLAUDE.md "Atribucion de ventas offline". Nunca se
-- pierde el dinero/los datos: el payload completo queda guardado para que
-- un admin la revise y la registre a mano si corresponde. negocio_id/
-- usuario_id/caja_sesion_id son los que RECLAMABA el celular (pueden no
-- existir mas o no coincidir entre si, por eso son NULL-ables con SET NULL).
CREATE TABLE IF NOT EXISTS ventas_revision (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  uuid            CHAR(36) NOT NULL UNIQUE,
  negocio_id      INT NULL,
  usuario_id      INT NULL,
  caja_sesion_id  INT NULL,
  instalacion_id  CHAR(36) NULL,
  motivo          VARCHAR(255) NOT NULL,
  payload         LONGTEXT NOT NULL,
  creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resuelto_en     DATETIME NULL,
  resuelto_por    INT NULL,
  -- Gestión de incidencias (Configuración -> Auditoría -> "Ventas pendientes
  -- de revisión"). Ninguna fila se borra, tampoco las descartadas.
  estado          VARCHAR(20) NOT NULL DEFAULT 'pendiente',   -- pendiente | registrada | revisada | descartada
  motivo_descarte VARCHAR(255) NULL,
  observaciones   TEXT NULL,
  -- 2026-12-29 (ver CLAUDE.md "Protección de las ventas pendientes"):
  -- 'bloqueada' = no se pudo registrar, está resguardada aquí;
  -- 'diferencia' = SÍ se registró (venta_id), pero cambió precio/promo/producto.
  tipo              VARCHAR(20) NOT NULL DEFAULT 'bloqueada',
  venta_id          INT NULL,
  intentos          INT NOT NULL DEFAULT 0,          -- reintentos hechos desde Auditoría
  ultimo_intento_en DATETIME NULL,
  ultimo_error      VARCHAR(255) NULL,
  responsable_nombre VARCHAR(150) NULL,             -- copia del nombre: sobrevive si se elimina la cuenta
  vendedora_nombre   VARCHAR(150) NULL,
  FOREIGN KEY (negocio_id)     REFERENCES negocios(id)       ON DELETE SET NULL,
  FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)       ON DELETE SET NULL,
  FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id)  ON DELETE SET NULL,
  FOREIGN KEY (resuelto_por)   REFERENCES usuarios(id)       ON DELETE SET NULL,
  INDEX idx_vrevision_pendiente (resuelto_en),
  INDEX idx_vrevision_estado (estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Tickets aparcados (F6 "Pendiente" de Eleventa): carritos sin cobrar todavia.
-- No son ventas: no tienen folio ni aparecen en reportes ni en el corte.
CREATE TABLE IF NOT EXISTS ventas_espera (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  uuid           CHAR(36) NOT NULL UNIQUE,
  negocio_id     INT NOT NULL,
  caja_sesion_id INT NULL,
  usuario_id     INT NULL,
  numero         INT NULL,                            -- correlativo visible del ticket
  orden          INT NOT NULL DEFAULT 0,              -- posicion fija de la pestaña (como un navegador)
  etiqueta       VARCHAR(80) NULL,                    -- "Sra. Maria", "el del pan"...
  items          TEXT NOT NULL,                       -- carrito serializado (JSON)
  total_estimado DECIMAL(14,2) NULL,
  creado_en      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id)     REFERENCES negocios(id)      ON DELETE CASCADE,
  FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id)     REFERENCES usuarios(id)      ON DELETE SET NULL,
  INDEX idx_espera_sesion (caja_sesion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Promociones automaticas (el POS las aplica solo al vender) =====
-- El caso que pidio el usuario: "4 yogures por $1.000" cuando el yogur suelto
-- vale $300 -> al pasar 4, el total es 1.000 y no 1.200.
CREATE TABLE IF NOT EXISTS promociones (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id   INT NULL,                     -- NULL = vale en los dos negocios
  nombre       VARCHAR(120) NOT NULL,        -- "4 yogures por $1.000"
  tipo         VARCHAR(12) NOT NULL,         -- pack | precio | porcentaje | nxm
  producto_id  INT NULL,                     -- aplica a un producto...
  departamento VARCHAR(150) NULL,            -- ...o a un departamento entero
  cantidad     DECIMAL(14,3) NULL,           -- pack/nxm: cuantas unidades entran
  valor        DECIMAL(14,2) NOT NULL,       -- pack: precio del pack
                                             -- precio: precio unitario rebajado
                                             -- porcentaje: % de descuento
                                             -- nxm: cuantas se pagan
  desde        DATE NULL,                    -- vigencia (NULL = sin limite)
  hasta        DATE NULL,
  activo       TINYINT(1) NOT NULL DEFAULT 1,
  creado_por   INT NULL,
  creado_en    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (negocio_id)  REFERENCES negocios(id)  ON DELETE CASCADE,
  FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE,
  FOREIGN KEY (creado_por)  REFERENCES usuarios(id)  ON DELETE SET NULL,
  INDEX idx_promo_producto (producto_id, activo),
  INDEX idx_promo_depto (departamento, activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Inventario (Etapa 4, opcional: solo si negocios.control_stock = 1) =====
-- producto_stock guarda el saldo rapido; esta tabla es el historial auditable
-- de por que cambio ("kardex"). Asi el stock nunca cambia misteriosamente.
CREATE TABLE IF NOT EXISTS inventario_movimientos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NOT NULL,
    producto_id INT NULL,
    tipo VARCHAR(12) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    stock_resultante DECIMAL(14,3) NULL,
    referencia_tipo VARCHAR(12) NULL,
    referencia_id INT NULL,
    motivo VARCHAR(255) NULL,
    usuario_id INT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_invmov_producto (producto_id, negocio_id, creado_en),
    INDEX idx_invmov_negocio (negocio_id, creado_en),
    INDEX idx_invmov_ref (referencia_tipo, referencia_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Proveedores y compras (Etapa 4) =====
-- Recibir mercaderia SUMA stock, si el negocio lleva inventario. La compra
-- puede quedar enlazada a una factura ya escaneada por la app de escritorio.
CREATE TABLE IF NOT EXISTS proveedores (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NULL,
    nombre VARCHAR(150) NOT NULL,
    rut VARCHAR(20) NULL,
    telefono VARCHAR(40) NULL,
    correo VARCHAR(150) NULL,
    activo TINYINT(1) NOT NULL DEFAULT 1,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Se actualiza sola con CUALQUIER UPDATE de la fila (nombre, rut, etc.)
    -- -- la usa firma_catalogo() para detectar que el catálogo del POS debe
    -- refrescarse si se renombra un proveedor (ver web/CLAUDE.md).
    actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    INDEX idx_prov_nombre (nombre)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compras (
    id INT AUTO_INCREMENT PRIMARY KEY,
    negocio_id INT NOT NULL,
    proveedor_id INT NULL,
    factura_id INT NULL,
    fecha DATE NOT NULL,
    total DECIMAL(14,2) NULL,
    nota VARCHAR(255) NULL,
    usuario_id INT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE SET NULL,
    FOREIGN KEY (factura_id) REFERENCES facturas(id) ON DELETE SET NULL,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
    INDEX idx_compra_negocio (negocio_id, fecha)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS compra_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    compra_id INT NOT NULL,
    producto_id INT NULL,
    codigo VARCHAR(40) NULL,
    nombre VARCHAR(255) NOT NULL,
    cantidad DECIMAL(14,3) NOT NULL,
    costo_unitario DECIMAL(14,2) NULL,
    total DECIMAL(14,2) NULL,
    FOREIGN KEY (compra_id) REFERENCES compras(id) ON DELETE CASCADE,
    FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE SET NULL,
    INDEX idx_citem_compra (compra_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Que productos del catalogo distribuye cada proveedor (Etapa 1 del diseno de
-- Proveedores/Reposicion). codigo_proveedor es el SKU propio del proveedor
-- para ese producto (distinto de nuestro codigo de barra), opcional.
CREATE TABLE IF NOT EXISTS producto_proveedor (
    producto_id      INT NOT NULL,
    proveedor_id     INT NOT NULL,
    codigo_proveedor VARCHAR(40) NULL,
    -- Proveedor principal del producto (a lo sumo uno por producto_id -- lo
    -- garantiza el codigo, no una llave unica parcial: ver
    -- Compra::fijarProveedorPrincipal()). Determina el proveedor que se
    -- "congela" en venta_items.proveedor al vender -- ver web/CLAUDE.md
    -- "Proveedor principal".
    principal        TINYINT(1) NOT NULL DEFAULT 0,
    creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    -- Aparte de creado_en (que NUNCA cambia -- es "cuándo se asoció por
    -- primera vez", lo usa el respaldo de "primer proveedor"): esta sí se
    -- actualiza con cualquier UPDATE de la fila (ej. marcar principal), para
    -- que firma_catalogo() detecte el cambio y refresque el catálogo del POS.
    actualizado_en   TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (producto_id, proveedor_id),
    FOREIGN KEY (producto_id)  REFERENCES productos(id)   ON DELETE CASCADE,
    FOREIGN KEY (proveedor_id) REFERENCES proveedores(id) ON DELETE CASCADE,
    INDEX idx_pp_proveedor (proveedor_id)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Categorias de producto (reemplaza el texto libre que tenia "departamento"
-- antes de ordenarlo -- ver web/CLAUDE.md). productos.departamento SIGUE
-- siendo texto (no se agrega llave foranea): se gobierna el VALOR que puede
-- tener ese texto desde esta tabla, en vez de cambiar la columna. Nace
-- vacia a proposito (sin semilla), el dueno la llena desde cero.
CREATE TABLE IF NOT EXISTS categorias_producto (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  nombre    VARCHAR(80) NOT NULL,
  activo    TINYINT(1)  NOT NULL DEFAULT 1,           -- desactivar sin borrar
  creado_en TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_categoria_producto (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Modulo "Recordatorios y avisos" (solo admin): franja que aparece sola en
-- el POS para avisos inmediatos, programados a una fecha/hora o recurrentes
-- por dia de semana. tipo_envio decide que campos aplican: 'inmediato' usa
-- creado_en como inicio de vigencia, 'programado' usa fecha_hora, y
-- 'recurrente' usa las filas de aviso_horarios (fecha_desde/hasta acotan
-- opcionalmente el rango de fechas en que el recurrente aplica).
CREATE TABLE IF NOT EXISTS avisos (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  titulo          VARCHAR(120) NOT NULL,
  mensaje         VARCHAR(500) NOT NULL,
  color           VARCHAR(10)  NOT NULL DEFAULT 'amarillo', -- amarillo|azul|verde|naranjo|rojo|morado
  tipo_envio      VARCHAR(12)  NOT NULL,                    -- inmediato|programado|recurrente
  fecha_hora      DATETIME NULL,       -- solo 'programado'
  duracion_min    INT NOT NULL DEFAULT 5,
  fecha_desde     DATE NULL,           -- vigencia general opcional (recurrente)
  fecha_hasta     DATE NULL,
  activo          TINYINT(1) NOT NULL DEFAULT 1,
  creado_por      INT NULL,
  creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_por INT NULL,
  actualizado_en  TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Horarios de un aviso recurrente: una fila por dia+hora, asi "varios
-- horarios para el mismo recordatorio" son simplemente varias filas.
CREATE TABLE IF NOT EXISTS aviso_horarios (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  aviso_id    INT NOT NULL,
  dia_semana  TINYINT NOT NULL,         -- 1=lunes .. 7=domingo
  hora_inicio TIME NOT NULL,
  FOREIGN KEY (aviso_id) REFERENCES avisos(id) ON DELETE CASCADE,
  INDEX idx_horario_dia (dia_semana, hora_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Destinatarios de un aviso (N:N, mismo patron que usuario_negocio).
CREATE TABLE IF NOT EXISTS aviso_negocio (
  aviso_id   INT NOT NULL,
  negocio_id INT NOT NULL,
  PRIMARY KEY (aviso_id, negocio_id),
  FOREIGN KEY (aviso_id)   REFERENCES avisos(id)   ON DELETE CASCADE,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Modulo Reposicion de productos entre sucursales (2026-12-07) =====
-- Reemplaza el uso de WhatsApp para pedir mercaderia entre negocios (hoy
-- "La Rinconada" y "Altos del Maiten", pero nada aqui depende de esos
-- nombres: sirve igual para cualquier par de negocios de la tabla
-- "negocios", y para mas de dos en el futuro). Independiente a proposito
-- de producto_stock/inventario_movimientos/control_stock: ninguna columna
-- ni trigger de este modulo los toca, funciona igual con el inventario
-- prendido o apagado en cualquiera de los dos negocios. Fase 1: solo
-- estructura, sin pantallas ni controladores todavia (ver CLAUDE.md/web).

-- Cabecera de una solicitud. El "folio" que ve la vendedora es el propio
-- id autoincremental (no se agrega un campo folio aparte, a diferencia de
-- ventas.folio: ahi existe porque el folio es correlativo POR NEGOCIO con
-- fines de boleta; aca es solo un numero de referencia interno).
CREATE TABLE IF NOT EXISTS reposicion_solicitudes (
  id                     INT AUTO_INCREMENT PRIMARY KEY,
  negocio_solicitante_id INT NOT NULL,            -- local que pide
  negocio_entrega_id     INT NOT NULL,            -- local que despacha
  -- Quien ENVIO la solicitud (transicion borrador -> pendiente), no quien
  -- creo el borrador: el borrador es compartido por todo el local, asi que
  -- "quien la realizo" es quien finalmente decidio mandarla. Mientras esta
  -- en borrador este campo queda NULL.
  usuario_solicitante_id INT NULL,
  -- borrador | pendiente | en_preparacion | enviado | recibido | cancelada
  estado                 VARCHAR(20) NOT NULL DEFAULT 'borrador',
  observacion_general    VARCHAR(255) NULL,
  -- Nota del negocio que RECIBE, agregada durante/al confirmar la recepcion
  -- (Fase 4) -- nunca sobreescribe observacion_general, que es del
  -- solicitante y se fija al enviar.
  observacion_recepcion  VARCHAR(255) NULL,
  creado_en              TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en         TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  -- Fase 6B: contador que sube en CADA cambio (productos, cantidades,
  -- observacion, estado) para que el sondeo automatico sepa "¿cambio algo
  -- en esta solicitud desde la ultima vez que la mire?" sin depender de
  -- relojes de distintos equipos (dos cambios en el mismo segundo si
  -- distinguen con un entero, no con una marca de tiempo).
  version                INT NOT NULL DEFAULT 1,
  -- Columna generada + indice UNIQUE: la traba real (a nivel de base de
  -- datos, no solo de pantalla) para que nunca existan dos borradores
  -- abiertos a la vez para el mismo par de negocios -- mismo patron ya
  -- probado en caja_sesiones.uq_caja_sesion_abierta (ver migrar.php). Toda
  -- fila que NO este en 'borrador' vale NULL aqui, y MySQL permite
  -- cualquier cantidad de NULL en un indice UNIQUE, asi que el historial
  -- no se ve afectado -- solo se compite por el cupo mientras es borrador.
  borrador_unico TINYINT GENERATED ALWAYS AS (IF(estado = 'borrador', 1, NULL)) VIRTUAL,
  UNIQUE KEY uq_reposicion_borrador (negocio_solicitante_id, negocio_entrega_id, borrador_unico),
  INDEX idx_reposicion_estado (estado),
  INDEX idx_reposicion_negocios (negocio_solicitante_id, negocio_entrega_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Llaves foraneas aparte (ver el comentario igual en caja_sesiones mas
-- arriba: columna GENERATED + varias FOREIGN KEY en el mismo CREATE TABLE
-- dispara el error #1215 de MySQL 8).
ALTER TABLE reposicion_solicitudes ADD CONSTRAINT fk_repsol_negsolic FOREIGN KEY (negocio_solicitante_id) REFERENCES negocios(id) ON DELETE RESTRICT;
ALTER TABLE reposicion_solicitudes ADD CONSTRAINT fk_repsol_negentrega FOREIGN KEY (negocio_entrega_id)   REFERENCES negocios(id) ON DELETE RESTRICT;
ALTER TABLE reposicion_solicitudes ADD CONSTRAINT fk_repsol_ususolic FOREIGN KEY (usuario_solicitante_id) REFERENCES usuarios(id) ON DELETE SET NULL;

-- Lineas de producto de una solicitud (mismo patron que compra_items:
-- codigo/nombre quedan copiados al agregar la linea, asi sobrevive aunque
-- el producto cambie o se borre del catalogo compartido).
CREATE TABLE IF NOT EXISTS reposicion_items (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  solicitud_id        INT NOT NULL,
  producto_id         INT NULL,
  codigo              VARCHAR(40) NULL,
  nombre              VARCHAR(255) NOT NULL,
  cantidad_solicitada DECIMAL(14,3) NOT NULL,
  cantidad_enviada    DECIMAL(14,3) NULL,   -- se llena en "En preparacion"; nace vacia
  cantidad_recibida   DECIMAL(14,3) NULL,   -- se llena al "Confirmar recepcion"; nace = enviada
  preparado           TINYINT(1) NOT NULL DEFAULT 0,  -- casillero ✓ de la Fase 4
  -- unidad|kilo|caja|paquete. Los productos de catalogo (producto_id no nulo)
  -- siempre quedan en 'unidad' -- el catalogo no tiene ningun indicador
  -- confiable de venta por peso (ver CLAUDE.md/web, tipo_venta de productos
  -- es un dato suelto de Eleventa que ya no se gobierna desde ningun lado).
  unidad_medida       VARCHAR(10) NOT NULL DEFAULT 'unidad',
  -- Solo se llena para lineas SIN codigo (producto_id NULL): nombre sin
  -- acentos/mayusculas/espacios, mismo criterio que
  -- Compra::normalizarNombreProveedor(). Es la llave real (junto con
  -- unidad_medida) para que "Queso mantecoso" agregado dos veces por
  -- distintos caminos (buscador de Consultar precios o "Agregar sin
  -- codigo") sume cantidad en la misma fila en vez de duplicarla.
  nombre_normalizado  VARCHAR(255) NULL,
  -- Quien agrego/edito esta linea -- necesario porque el borrador es
  -- compartido por todo el local, no de un solo usuario.
  creado_por          INT NULL,
  actualizado_por     INT NULL,
  creado_en           TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en      TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (solicitud_id)    REFERENCES reposicion_solicitudes(id) ON DELETE CASCADE,
  FOREIGN KEY (producto_id)     REFERENCES productos(id) ON DELETE SET NULL,
  FOREIGN KEY (creado_por)      REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  -- Evita agregar el mismo producto dos veces en la misma solicitud (una
  -- repeticion de codigo debe sumar cantidad a la linea existente, nunca
  -- crear una fila nueva). Solo aplica cuando producto_id no es NULL.
  UNIQUE KEY uq_reposicion_item_producto (solicitud_id, producto_id),
  -- Mismo criterio para las lineas SIN codigo: nombre_normalizado es NULL
  -- en toda fila de catalogo, asi que nunca choca con esta llave (MySQL
  -- permite cualquier cantidad de NULL en un indice UNIQUE).
  UNIQUE KEY uq_reposicion_item_manual (solicitud_id, nombre_normalizado, unidad_medida),
  INDEX idx_reposicion_item_solicitud (solicitud_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Historial de movimientos: una fila por cada cambio de estado (incluidas
-- las correcciones excepcionales de un admin). Es ademas la base de datos
-- que va a alimentar las notificaciones automaticas de la Fase 6 -- no
-- hace falta ninguna columna extra para eso, con estado_nuevo + creado_en
-- ya alcanza para saber que notificar y cuando.
CREATE TABLE IF NOT EXISTS reposicion_eventos (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  solicitud_id     INT NOT NULL,
  estado_anterior  VARCHAR(20) NULL,
  estado_nuevo     VARCHAR(20) NOT NULL,
  usuario_id       INT NULL,
  usuario_nombre   VARCHAR(120) NULL,  -- copia, igual que auditoria.usuario_nombre
  negocio_id       INT NULL,           -- que local hizo la accion
  es_correccion    TINYINT(1) NOT NULL DEFAULT 0,  -- correccion excepcional de un admin
  nota             VARCHAR(255) NULL,  -- obligatoria en la app cuando es_correccion=1
  creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (solicitud_id) REFERENCES reposicion_solicitudes(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id)   REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (negocio_id)   REFERENCES negocios(id) ON DELETE SET NULL,
  INDEX idx_reposicion_evento_solicitud (solicitud_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fase 6A: que notificaciones ya revisó cada usuario (nunca por computador:
-- dos vendedoras en el mismo PC, en turnos distintos, no se "leen" los avisos
-- la una a la otra). Clave compuesta evita duplicados sin necesitar un
-- INSERT...ON DUPLICATE KEY aparte -- un INSERT IGNORE alcanza. Nunca se
-- borra manualmente: ON DELETE CASCADE de ambos lados la limpia sola si se
-- elimina el evento (no pasa, reposicion_eventos nunca se borra a mano) o el
-- usuario.
CREATE TABLE IF NOT EXISTS reposicion_evento_visto (
  evento_id   INT NOT NULL,
  usuario_id  INT NOT NULL,
  visto_en    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (evento_id, usuario_id),
  FOREIGN KEY (evento_id)  REFERENCES reposicion_eventos(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Modulo Configuracion (2026-12-10): fila unica (id=1) con la configuracion
-- global de Inteligencia Artificial. La clave de la API nunca se guarda en
-- claro: se cifra con AES-256-GCM (lib/cifrado.php) y se guardan los TRES
-- componentes por separado (cifrado + iv + tag), usando la clave de
-- config.php['clave_cifrado'] (gitignored, nunca en esta tabla). Mientras
-- ia_api_key_cifrada quede NULL, el sistema sigue usando config.php
-- ['anthropic'] tal cual (compatibilidad hacia atras, ver
-- App\Models\Configuracion::obtenerIa()).
CREATE TABLE IF NOT EXISTS configuracion (
  id                     INT PRIMARY KEY DEFAULT 1,
  -- Identificador único y estable de ESTA instalación (un UUID, generado
  -- solo, la primera vez que hace falta -- ver Configuracion::instalacionId()
  -- en App\Models\Configuracion). Nunca cambia una vez generado, ni con una
  -- actualización de código ni con una migración: evita que un dispositivo
  -- que probó contra otra instalación (u otra base de datos restaurada)
  -- sincronice ventas acá como si fueran de esta. Ver web/CLAUDE.md
  -- "Identificador de instalación".
  instalacion_id         CHAR(36) NULL,
  ia_activada            TINYINT(1) NOT NULL DEFAULT 1,
  ia_modelo              VARCHAR(80) NULL,        -- NULL = el predeterminado de lib/ia_modelos.php
  ia_api_key_cifrada     TEXT NULL,
  ia_api_key_iv          VARCHAR(32) NULL,
  ia_api_key_tag         VARCHAR(32) NULL,
  ia_ultima_prueba_en      TIMESTAMP NULL,
  ia_ultima_prueba_ok      TINYINT(1) NULL,
  ia_ultima_prueba_detalle VARCHAR(255) NULL,
  actualizado_por        INT NULL,
  actualizado_en         TIMESTAMP NULL,
  FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  CONSTRAINT chk_configuracion_fila_unica CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===================== Modulo Asistencia (2026-12-12, Fase 1) =====================
-- Control de asistencia/jornadas/turnos/reemplazos. Herramienta de control
-- INTERNO y apoyo al contador -- no se presenta como registro oficial ante
-- la Direccion del Trabajo (eso exigiria ademas un tramite de reporte
-- periodico que no se construye aqui). Diseno completo discutido con el
-- dueño antes de programar; resumen de las decisiones clave:
--
-- * "trabajador" (la ficha, tabla de abajo) es SIEMPRE una extension 1 a 1
--   de un usuario ya existente (nunca una identidad paralela) -- evita
--   duplicar datos de login/PIN. Siempre sobre una cuenta con rol 'admin' o
--   'vendedor' (lib/permisos.php) -- existio ademas un rol 'trabajador'
--   (2026-12-12 a 2026-12-17, para personal sin acceso al POS) que se
--   retiro por decision del dueño, ver web/docs/CAMBIOS.md. Ningun cambio
--   de esquema por ese retiro: el rol nunca vivio en una columna/tabla.
-- * El PIN es el MISMO que ya usa la caja (usuarios.pin_hash) -- decision
--   explicita del dueño, no se crea un PIN paralelo.
-- * "jornadas_trabajador" copia el patron ya probado de caja_sesiones
--   (abierta_en/cerrada_en/estado, nunca se borra fisicamente, UNIQUE
--   generado para impedir dos sesiones abiertas a la vez) -- mismo mecanismo
--   que ya resuelve "entrada sin salida"/"jornadas superpuestas" en Caja.
-- * jornada contractual, turno programado y jornada real quedan en TRES
--   tablas separadas a proposito -- nunca se fusionan ni se calculan una a
--   partir de otra directamente.
-- * NO hay un resumen diario persistente mientras el periodo esta abierto:
--   los totales (normal/reemplazo/cambio_turno/adicional, lunes-viernes/fin
--   de semana) se calculan en vivo a partir de jornadas_trabajador +
--   turnos_programados, para no tener que mantener sincronizado un
--   acumulado en cada escritura. Solo al CERRAR un periodo (cierres_asistencia)
--   se congela una fotografia real en cierre_asistencia_detalle (mismo
--   criterio que cortes/corte_movimientos al cerrar una caja) -- de ahi en
--   adelante ese periodo queda bloqueado para nuevas jornadas/turnos/
--   correcciones (se valida en el Modelo, no hay una columna "cerrado" que
--   mantener sincronizada).
-- * Una correccion NUNCA sobreescribe una jornada ya registrada: vive como
--   fila aparte en correcciones_asistencia (valor_anterior/valor_propuesto),
--   y el calculo usa el valor de la correccion APROBADA mas reciente para
--   esa jornada si existe, sin tocar la fila original -- conserva todo el
--   historial de correcciones de una misma jornada. Sin autoaprobacion:
--   revisado_por nunca puede ser igual a solicitado_por (se valida en el
--   Modelo, Fase 8).
-- * No hay calculo monetario de remuneraciones ni recargos legales por hora
--   extra en este modulo -- solo se guardan y clasifican minutos.
-- * Colacion/descanso viven SOLO en jornadas_contractuales (nunca repetidos
--   en turnos_programados), para que el motor de calculo (Fase 4) nunca
--   pueda descontarlos dos veces por construccion.
-- * Jornada que cruza medianoche: el motor de calculo (Fase 4) parte el
--   intervalo trabajado en tramos por dia calendario ANTES de compararlo
--   contra los turnos programados de cada dia -- asi los reportes por
--   semana/mes reparten las horas en el dia real en que se trabajaron.
-- * Concurrencia: evitar dos jornadas abiertas a la vez para el mismo
--   trabajador se garantiza a nivel de base de datos (ver el UNIQUE sobre
--   columna generada en jornadas_trabajador, abajo). Evitar turnos/jornadas
--   superpuestos entre negocios y evitar un doble cierre de mes se validan
--   en el Modelo dentro de una transaccion con SELECT ... FOR UPDATE sobre
--   la fila del trabajador/negocio (mismo patron que cerrar_caja() en
--   lib/pos.php) -- se implementa en las Fases 3/4/7, no hay nada que
--   agregar al esquema para eso.

-- Ficha de trabajador: SIEMPRE 1 a 1 con un usuario existente.
CREATE TABLE IF NOT EXISTS trabajadores (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  usuario_id    INT NOT NULL,
  rut_legal     VARCHAR(20) NULL,
  fecha_ingreso DATE NULL,
  fecha_termino DATE NULL,
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_trabajador_usuario (usuario_id),
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contrato vigente por fecha (nunca se edita un contrato pasado: se cierra
-- con vigente_hasta y se crea una fila nueva). Solo el codigo garantiza que
-- haya como maximo una fila con vigente_hasta IS NULL por trabajador y que
-- los rangos no se superpongan (Fase 2).
CREATE TABLE IF NOT EXISTS jornadas_contractuales (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  trabajador_id    INT NOT NULL,
  vigente_desde    DATE NOT NULL,
  vigente_hasta    DATE NULL,
  horas_semanales  DECIMAL(5,2) NOT NULL,
  dias_laborales   CHAR(7) NOT NULL DEFAULT '1111100',  -- lun..dom, '1'=trabaja ese dia
  hora_entrada     TIME NULL,
  hora_salida      TIME NULL,
  colacion_minutos INT NOT NULL DEFAULT 0,
  notas            VARCHAR(255) NULL,
  creado_por       INT NULL,
  creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
  FOREIGN KEY (creado_por)    REFERENCES usuarios(id) ON DELETE SET NULL,
  INDEX idx_jornada_contractual_trabajador (trabajador_id, vigente_desde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reglas recurrentes (ej. "todos los lunes 15-21" o "sabado alternado par").
-- El generador (Fase 3) las materializa en filas concretas de
-- turnos_programados -- esta tabla nunca se consulta para calcular horas.
CREATE TABLE IF NOT EXISTS patrones_turno (
  id                INT AUTO_INCREMENT PRIMARY KEY,
  trabajador_id     INT NOT NULL,
  negocio_id        INT NOT NULL,
  dia_semana        TINYINT NOT NULL,                    -- 1=lunes .. 7=domingo (ISO-8601)
  hora_inicio       TIME NOT NULL,
  hora_fin          TIME NOT NULL,
  tipo              VARCHAR(20) NOT NULL DEFAULT 'normal',
  alternancia       VARCHAR(10) NOT NULL DEFAULT 'semanal', -- semanal|par|impar
  semana_referencia DATE NULL,                           -- ancla para calcular par/impar
  vigente_desde     DATE NOT NULL,
  vigente_hasta     DATE NULL,
  activo            TINYINT(1) NOT NULL DEFAULT 1,
  creado_por        INT NULL,
  creado_en         TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
  FOREIGN KEY (negocio_id)    REFERENCES negocios(id) ON DELETE RESTRICT,
  FOREIGN KEY (creado_por)    REFERENCES usuarios(id) ON DELETE SET NULL,
  INDEX idx_patron_trabajador (trabajador_id, activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- El plan/calendario (no la marcacion real). Un dia con reemplazo son DOS
-- filas (la propia + la cubierta, con trabajador_reemplazado_id) -- ver el
-- comentario de arriba sobre el motor de calculo por superposicion.
CREATE TABLE IF NOT EXISTS turnos_programados (
  id                        INT AUTO_INCREMENT PRIMARY KEY,
  trabajador_id             INT NOT NULL,
  negocio_id                INT NOT NULL,
  fecha                     DATE NOT NULL,
  hora_inicio               TIME NOT NULL,
  hora_fin                  TIME NOT NULL,
  tipo                      VARCHAR(20) NOT NULL DEFAULT 'normal', -- normal|cambio_turno|reemplazo|adicional
  trabajador_reemplazado_id INT NULL,
  motivo                    VARCHAR(255) NULL,
  patron_id                 INT NULL,          -- de que patron recurrente nacio, si aplica
  creado_por                INT NULL,
  creado_en                 TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- Soft-delete (2026-12-12, Fase 3): nunca se borra fisicamente. Un turno
  -- eliminado sigue bloqueando su (patron_id, fecha) para que regenerar NO
  -- lo vuelva a crear solo -- queda disponible para que un admin lo
  -- restaure a mano cuando corresponda. Todas las lecturas (listado,
  -- generador, motor de calculo Fase 4) filtran eliminado_en IS NULL.
  eliminado_en              DATETIME NULL,
  UNIQUE KEY uq_turno_trabajador_inicio (trabajador_id, fecha, hora_inicio),
  FOREIGN KEY (trabajador_id)             REFERENCES trabajadores(id) ON DELETE RESTRICT,
  FOREIGN KEY (negocio_id)                REFERENCES negocios(id) ON DELETE RESTRICT,
  FOREIGN KEY (trabajador_reemplazado_id) REFERENCES trabajadores(id) ON DELETE SET NULL,
  FOREIGN KEY (patron_id)                 REFERENCES patrones_turno(id) ON DELETE SET NULL,
  INDEX idx_turno_fecha (fecha),
  INDEX idx_turno_trabajador_fecha (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- La sesion real de trabajo -- mismo patron que caja_sesiones (ver el
-- comentario grande de arriba). "abierta_unica" es una columna generada
-- (mismo truco ya usado en reposicion_solicitudes.borrador_unico) que deja
-- NULL cuando el estado no es 'abierta': el UNIQUE sobre
-- (trabajador_id, abierta_unica) le hace cumplir a MySQL, a nivel de motor,
-- que un trabajador nunca tenga dos jornadas abiertas a la vez, incluso ante
-- dos peticiones simultaneas.
CREATE TABLE IF NOT EXISTS jornadas_trabajador (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  uuid          CHAR(36) NOT NULL UNIQUE,
  trabajador_id INT NOT NULL,
  negocio_id    INT NOT NULL,
  abierta_en    DATETIME NOT NULL,
  cerrada_en    DATETIME NULL,
  estado        VARCHAR(20) NOT NULL DEFAULT 'abierta',  -- abierta|cerrada|pendiente_revision
  origen        VARCHAR(20) NOT NULL DEFAULT 'pos',      -- pos|mi_asistencia|manual
  abierta_por   INT NULL,
  cerrada_por   INT NULL,
  creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  abierta_unica TINYINT GENERATED ALWAYS AS (IF(estado = 'abierta', 1, NULL)) VIRTUAL,
  UNIQUE KEY uq_jornada_abierta (trabajador_id, abierta_unica),
  INDEX idx_jornada_trabajador_fecha (trabajador_id, abierta_en),
  INDEX idx_jornada_estado (trabajador_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Llaves foraneas aparte (mismo motivo que caja_sesiones/reposicion_solicitudes
-- mas arriba: columna GENERATED + FOREIGN KEY en el mismo CREATE TABLE
-- dispara el error #1215 de MySQL 8).
ALTER TABLE jornadas_trabajador ADD CONSTRAINT fk_jornada_trabajador FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT;
ALTER TABLE jornadas_trabajador ADD CONSTRAINT fk_jornada_negocio    FOREIGN KEY (negocio_id)    REFERENCES negocios(id) ON DELETE RESTRICT;
ALTER TABLE jornadas_trabajador ADD CONSTRAINT fk_jornada_abrepor    FOREIGN KEY (abierta_por)   REFERENCES usuarios(id) ON DELETE SET NULL;
ALTER TABLE jornadas_trabajador ADD CONSTRAINT fk_jornada_cierrapor  FOREIGN KEY (cerrada_por)   REFERENCES usuarios(id) ON DELETE SET NULL;

-- Solicitudes de correccion, con aprobacion. NUNCA se sobreescribe la
-- jornada original -- ver el comentario grande de arriba.
CREATE TABLE IF NOT EXISTS correcciones_asistencia (
  id                  INT AUTO_INCREMENT PRIMARY KEY,
  trabajador_id       INT NOT NULL,
  jornada_id          INT NULL,             -- NULL si la solicitud es "agregar una jornada que falta"
  fecha               DATE NOT NULL,
  tipo_solicitud      VARCHAR(30) NOT NULL, -- ajuste_hora|agregar_jornada|ausencia_justificada|permiso|vacaciones|licencia_medica
  valor_anterior      TEXT NULL,            -- JSON: snapshot de la jornada antes (si aplica)
  valor_propuesto     TEXT NOT NULL,        -- JSON: lo que se pide dejar
  motivo              TEXT NOT NULL,
  estado              VARCHAR(15) NOT NULL DEFAULT 'pendiente', -- pendiente|aprobada|rechazada
  solicitado_por       INT NULL,
  creado_en            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  revisado_por         INT NULL,
  revisado_en          DATETIME NULL,
  comentario_revision  VARCHAR(255) NULL,
  FOREIGN KEY (trabajador_id)  REFERENCES trabajadores(id) ON DELETE RESTRICT,
  FOREIGN KEY (jornada_id)     REFERENCES jornadas_trabajador(id) ON DELETE SET NULL,
  FOREIGN KEY (solicitado_por) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (revisado_por)   REFERENCES usuarios(id) ON DELETE SET NULL,
  INDEX idx_correccion_jornada (jornada_id, estado),
  INDEX idx_correccion_trabajador_fecha (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cierre administrativo mensual, por negocio O general. MySQL permite varias
-- filas con negocio_id NULL bajo este mismo UNIQUE (NULL no choca con NULL):
-- el indice SI evita duplicar el cierre de un negocio puntual, pero la
-- unicidad del cierre GENERAL se refuerza en el Modelo (Fase 7) con una
-- transaccion, igual criterio que otros casos de este proyecto donde una
-- regla de negocio no cabe limpio en una constraint de BD.
CREATE TABLE IF NOT EXISTS cierres_asistencia (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  anio        SMALLINT NOT NULL,
  mes         TINYINT NOT NULL,
  negocio_id  INT NULL,            -- NULL = cierre general (todos los negocios)
  cerrado_por INT NULL,
  cerrado_en  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cierre_periodo (anio, mes, negocio_id),
  FOREIGN KEY (negocio_id)  REFERENCES negocios(id) ON DELETE RESTRICT,
  FOREIGN KEY (cerrado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Fotografia congelada al cerrar (mismo criterio que cortes/corte_movimientos
-- al cerrar una caja): lo que ya se entrego al contador no cambia aunque
-- despues se intente editar algo de ese periodo (que ademas queda bloqueado).
CREATE TABLE IF NOT EXISTS cierre_asistencia_detalle (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  cierre_id            INT NOT NULL,
  trabajador_id        INT NOT NULL,
  fecha                DATE NOT NULL,
  minutos_normal       INT NOT NULL DEFAULT 0,
  minutos_reemplazo    INT NOT NULL DEFAULT 0,
  minutos_cambio_turno INT NOT NULL DEFAULT 0,
  minutos_adicional    INT NOT NULL DEFAULT 0,
  minutos_total        INT NOT NULL DEFAULT 0,
  estado               VARCHAR(20) NOT NULL,
  entrada              VARCHAR(5) NULL,       -- "HH:MM" representativo del dia, snapshot (Fase 7)
  salida               VARCHAR(5) NULL,
  es_dia_contractual   TINYINT(1) NOT NULL DEFAULT 0, -- snapshot: ese dia de semana era laboral segun el contrato vigente AL CERRAR
  FOREIGN KEY (cierre_id)     REFERENCES cierres_asistencia(id) ON DELETE CASCADE,
  FOREIGN KEY (trabajador_id) REFERENCES trabajadores(id) ON DELETE RESTRICT,
  UNIQUE KEY uq_cierre_detalle (cierre_id, trabajador_id, fecha),
  INDEX idx_cierre_detalle_trabajador (trabajador_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Dispositivos autorizados a marcar asistencia (no a consultarla -- ver
-- 'mi_asistencia' en lib/permisos.php). El token real se ve UNA sola vez al
-- crearlo (se guarda en el dispositivo) y nunca se almacena en claro: se
-- guarda su hash SHA-256, igual espiritu que un password_hash pero con
-- busqueda exacta (no hace falta verificar lento, el token ya es aleatorio
-- de alta entropia). Revocar = marcar revocado_en y activo=0, sin borrar la
-- fila (se conserva el historial de que existio y cuando se le quito acceso).
CREATE TABLE IF NOT EXISTS dispositivos_autorizados (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id    INT NOT NULL,
  nombre        VARCHAR(80) NOT NULL,
  token_hash    CHAR(64) NOT NULL,
  activo        TINYINT(1) NOT NULL DEFAULT 1,
  creado_por    INT NULL,
  creado_en     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  ultimo_uso_en DATETIME NULL,
  revocado_en   DATETIME NULL,
  UNIQUE KEY uq_dispositivo_token (token_hash),
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE RESTRICT,
  FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Verificacion automatica de transferencias (Mercado Pago), ver web/CLAUDE.md.
-- Configuracion de Mercado Pago, UNA FILA POR NEGOCIO (a diferencia de
-- `configuracion`, que es una sola fila global para la IA): cada almacen usa
-- su propia cuenta de Mercado Pago. Desactivada por defecto (activado=0) y
-- sin fila para un negocio que nunca la configuro -- el boton "Verificar
-- transferencia" del POS simplemente no aparece. El Access Token se guarda
-- cifrado (AES-256-GCM, igual mecanismo que configuracion.ia_api_key_cifrada
-- -- ver lib/cifrado.php), nunca en texto plano ni visible desde el
-- navegador. ventana_minutos es cuanto hacia atras se buscan transferencias
-- recientes al verificar (configurable por negocio, default 5 minutos).
-- Point (2026-12-27, ver web/CLAUDE.md "Mercado Pago Point"): reutiliza EL
-- MISMO Access Token ya guardado arriba para transferencias (confirmado en
-- la documentacion oficial: una aplicacion ya existente sirve, solo hay que
-- activar sus credenciales de prueba) -- point_activado es un interruptor
-- INDEPENDIENTE a proposito (desactivar transferencias no apaga Point, y
-- viceversa). point_webhook_secret_* guarda la clave secreta que Mercado
-- Pago entrega al configurar el Webhook de "Order" (panel Tus
-- integraciones), cifrada igual que el token -- se usa para validar la
-- firma x-signature de cada notificacion antes de confiar en ella.
CREATE TABLE IF NOT EXISTS negocio_mercadopago (
  negocio_id                 INT PRIMARY KEY,
  activado                   TINYINT(1) NOT NULL DEFAULT 0,
  access_token_cifrado       TEXT NULL,
  access_token_iv            VARCHAR(32) NULL,
  access_token_tag           VARCHAR(32) NULL,
  ventana_minutos            INT NOT NULL DEFAULT 5,
  ultima_prueba_en           TIMESTAMP NULL,
  ultima_prueba_ok           TINYINT(1) NULL,
  ultima_prueba_detalle      VARCHAR(255) NULL,
  point_activado              TINYINT(1) NOT NULL DEFAULT 0,
  point_webhook_secret_cifrado TEXT NULL,
  point_webhook_secret_iv      VARCHAR(32) NULL,
  point_webhook_secret_tag     VARCHAR(32) NULL,
  point_ultima_prueba_en       TIMESTAMP NULL,
  point_ultima_prueba_ok       TINYINT(1) NULL,
  point_ultima_prueba_detalle  VARCHAR(255) NULL,
  -- Etapa 2 (efectivo + IVA seleccionable, ver web/CLAUDE.md "Mercado Pago
  -- Point"): 3 interruptores mas, cada uno independiente a propósito --
  -- point_cash_activado NO depende de point_activado (tarjeta): un negocio
  -- puede activar efectivo por Point sin activar tarjeta por Point y
  -- viceversa, pero ambos comparten las mismas máquinas (mp_point_terminal).
  point_cash_activado          TINYINT(1) NOT NULL DEFAULT 0,
  point_iva_seleccionable      TINYINT(1) NOT NULL DEFAULT 0,
  point_print_automatico       TINYINT(1) NOT NULL DEFAULT 0,
  actualizado_por            INT NULL,
  actualizado_en             TIMESTAMP NULL,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (actualizado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Terminales Point conocidas de cada negocio (2026-12-27): copia local de lo
-- que devuelve GET /terminals/v1/list, para no tener que consultar la API
-- cada vez que se abre el selector de "Tarjeta" en Cobrar. "habilitada" es
-- un apagado SOLO dentro de Minimark (ej. una maquina en reparacion) -- no
-- cambia nada en Mercado Pago. nombre_personalizado es el que elige el
-- dueño (ej. "Caja 1"); si esta vacio se muestra el modelo + serie.
CREATE TABLE IF NOT EXISTS mp_point_terminal (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id           INT NOT NULL,
  terminal_id          VARCHAR(80) NOT NULL,
  pos_id               VARCHAR(40) NULL,
  store_id             VARCHAR(40) NULL,
  external_pos_id      VARCHAR(80) NULL,
  operating_mode       VARCHAR(20) NULL,
  nombre_personalizado VARCHAR(60) NULL,
  habilitada           TINYINT(1) NOT NULL DEFAULT 1,
  actualizado_en       TIMESTAMP NULL,
  UNIQUE KEY uq_point_terminal (negocio_id, terminal_id),
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Máquina predeterminada por caja (2026-12-27): "caja" es el mismo texto
-- libre que ya usa caja_sesiones.caja ("Principal"/"Secundaria"/"Express"/
-- cualquier nombre que el negocio use). terminal_id NULL = "Seleccionar al
-- cobrar" (sin predeterminada). Vive aparte de mp_point_terminal porque es
-- configuracion de LA CAJA, no de la maquina.
CREATE TABLE IF NOT EXISTS caja_terminal_predeterminada (
  negocio_id   INT NOT NULL,
  caja         VARCHAR(40) NOT NULL,
  terminal_id  VARCHAR(80) NULL,
  actualizado_en TIMESTAMP NULL,
  PRIMARY KEY (negocio_id, caja),
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ordenes de cobro con Point (2026-12-27): equivalente de
-- transferencia_reservas pero para tarjeta presencial. external_reference
-- es el "intento_id" que genera el navegador en CADA clic de "Enviar a
-- máquina" (app/views/pos/index.php::iniciarEnvioCobroPoint()) -- CORREGIDO
-- 2026-12-28: antes era la misma uuid de la venta, lo que hacia que
-- cancelar un cobro y reintentar encontrara siempre la misma orden ya
-- cancelada en vez de mandar una nueva de verdad. El UNIQUE sobre
-- (negocio_id, external_reference) sigue resolviendo "doble clic antes de
-- que el boton se oculte" y "dos cajas mandando el mismo intento" sin
-- inventar nada nuevo: un segundo intento con el mismo id choca contra la
-- fila que ya existe y el servidor devuelve la orden ya creada en vez de
-- abrir una nueva -- pero cada intento NUEVO (tras cancelar/rechazar y
-- reintentar) recibe su propio id, asi que SI abre una orden nueva de
-- verdad. La identidad de la venta (uuid propia, ver lib/pos.php::
-- registrar_venta()) es un concepto aparte: nunca es igual al
-- external_reference de la orden, y una misma venta puede acumular varios
-- intentos en su historial (cancelados, rechazados) antes del que
-- finalmente se consume. order_id/payment_id son los ids que devuelve
-- Mercado Pago. estado es el estado LOCAL simplificado que usa el POS para
-- pintar colores (ver "Mensajes del sistema" en CLAUDE.md para la
-- paleta); mp_status/mp_status_detail guardan el valor crudo de la API,
-- por si hace falta diagnosticar algo despues. venta_id queda NULL hasta
-- que registrar_venta() la consume (mismo patron que
-- transferencia_reservas) y vuelve a NULL si la venta se anula -- anular
-- NUNCA dispara un reembolso real, solo libera el vinculo local.
CREATE TABLE IF NOT EXISTS mp_point_orden (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id       INT NOT NULL,
  caja_sesion_id   INT NULL,
  usuario_id       INT NULL,
  terminal_id      VARCHAR(80) NOT NULL,
  external_reference VARCHAR(64) NOT NULL,
  order_id         VARCHAR(40) NULL,
  payment_id       VARCHAR(40) NULL,
  monto            DECIMAL(14,2) NOT NULL,
  estado           VARCHAR(20) NOT NULL DEFAULT 'creando',
  mp_status        VARCHAR(30) NULL,
  mp_status_detail VARCHAR(40) NULL,
  mp_payment_method_tipo VARCHAR(30) NULL,
  mp_payment_method_id   VARCHAR(30) NULL,
  mp_payment_monto DECIMAL(14,2) NULL,
  mensaje_error    VARCHAR(255) NULL,
  -- Etapa 2 (efectivo + IVA seleccionable): "medio" distingue si esta orden
  -- es de tarjeta o de efectivo -- mapearEstadoLocal() valida el medio real
  -- devuelto por la API contra la lista correcta según este campo.
  -- "condicion_tributaria" es lo que Minimark le pidió a la máquina
  -- (payer_condition), guardado ANTES de mandar la orden para que una
  -- recuperación de cobro huérfano sepa qué se había pedido.
  medio            VARCHAR(10) NOT NULL DEFAULT 'tarjeta',
  condicion_tributaria VARCHAR(10) NULL,
  -- La venta a la que pertenece el cobro (2026-12-30): se guardan ANTES de
  -- llamar a Mercado Pago. "venta_uuid" es la identidad de la venta y
  -- "venta_datos" su contenido completo (JSON, lo mismo que recibe "cobrar"),
  -- para poder registrarla aunque la página se cierre o el equipo se apague.
  venta_uuid       VARCHAR(36) NULL,
  venta_datos      MEDIUMTEXT NULL,
  venta_id         INT NULL,
  idempotency_key  VARCHAR(64) NOT NULL,
  creado_en        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  actualizado_en   TIMESTAMP NULL,
  consumida_en     DATETIME NULL,
  UNIQUE KEY uq_point_orden_ref (negocio_id, external_reference),
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE SET NULL,
  INDEX idx_point_orden_venta (venta_id),
  INDEX idx_point_orden_venta_uuid (venta_uuid),
  INDEX idx_point_orden_orderid (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reservas de transferencias ya verificadas: el UNIQUE (negocio_id,
-- mp_payment_id) es la traba REAL contra el doble uso -- la hace cumplir el
-- motor de la base de datos, no el codigo PHP, asi que dos cajas que
-- verifiquen la misma transferencia casi al mismo tiempo nunca pueden
-- reservarla las dos (mismo criterio que caja_movimientos.uuid, ver
-- "Integracion Salidas de Caja <-> Gastos" mas arriba). venta_id queda NULL
-- hasta que la venta se cobra de verdad (App\Models\TransferenciaReserva::
-- consumir(), dentro de la misma transaccion de registrar_venta()); si la
-- venta se anula, vuelve a NULL (liberarDeVenta()) para que la misma
-- transferencia se pueda verificar de nuevo contra la venta correcta. Una
-- reserva que nadie llega a cobrar (la vendedora cambio de medio de pago o
-- cerro el modal) se limpia sola la proxima vez que alguien intente
-- reservar ESE mismo mp_payment_id y ya haya vencido (expira_en) -- sin
-- necesitar un cron nuevo, mismo criterio que ".respaldo_en_progreso".
CREATE TABLE IF NOT EXISTS transferencia_reservas (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  negocio_id      INT NOT NULL,
  mp_payment_id   VARCHAR(40) NOT NULL,
  monto           DECIMAL(14,2) NOT NULL,
  caja_sesion_id  INT NULL,
  usuario_id      INT NULL,
  venta_id        INT NULL,
  creado_en       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expira_en       DATETIME NOT NULL,
  consumida_en    DATETIME NULL,
  UNIQUE KEY uq_reserva_mp (negocio_id, mp_payment_id),
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE CASCADE,
  FOREIGN KEY (caja_sesion_id) REFERENCES caja_sesiones(id) ON DELETE SET NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (venta_id) REFERENCES ventas(id) ON DELETE SET NULL,
  INDEX idx_reserva_venta (venta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ventas de una caja que ya estaba cerrada, registradas después por un
-- administrador (2026-12-30, ver CLAUDE.md "Ventas fuera de cierre"). La venta
-- vive en `ventas` con sus datos originales; acá queda quién la autorizó, cuándo
-- y qué pasó con el efectivo. El corte original no se modifica.
-- efectivo: parte pagada en efectivo. posterior_cierre: se vendió después de
-- cerrar, no pudo entrar al arqueo. conciliacion: pendiente | en_caja |
-- no_en_caja | no_aplica.
CREATE TABLE IF NOT EXISTS ventas_fuera_cierre (
  venta_id            INT PRIMARY KEY,
  revision_id         INT NULL,
  negocio_id          INT NOT NULL,
  caja_sesion_id      INT NULL,
  corte_id            INT NULL,
  efectivo            DECIMAL(14,2) NOT NULL DEFAULT 0,
  posterior_cierre    TINYINT(1) NOT NULL DEFAULT 0,
  inventario_omitido  VARCHAR(255) NULL,
  regularizada_en     DATETIME NOT NULL,
  regularizada_por    INT NULL,
  regularizada_nombre VARCHAR(150) NOT NULL,
  conciliacion        VARCHAR(20) NOT NULL DEFAULT 'pendiente',
  conciliacion_nota   VARCHAR(255) NULL,
  conciliada_en       DATETIME NULL,
  conciliada_por      INT NULL,
  conciliada_nombre   VARCHAR(150) NULL,
  FOREIGN KEY (venta_id)         REFERENCES ventas(id)        ON DELETE CASCADE,
  FOREIGN KEY (negocio_id)       REFERENCES negocios(id)      ON DELETE CASCADE,
  FOREIGN KEY (caja_sesion_id)   REFERENCES caja_sesiones(id) ON DELETE SET NULL,
  FOREIGN KEY (corte_id)         REFERENCES cortes(id)        ON DELETE SET NULL,
  FOREIGN KEY (regularizada_por) REFERENCES usuarios(id)      ON DELETE SET NULL,
  FOREIGN KEY (conciliada_por)   REFERENCES usuarios(id)      ON DELETE SET NULL,
  INDEX idx_vfc_corte (corte_id),
  INDEX idx_vfc_sesion (caja_sesion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Reportes y sugerencias (2026-12-30, ver CLAUDE.md "Reportes y sugerencias").
-- El número visible es el id. solicitud: identificador que crea el navegador por
-- formulario; su UNIQUE impide duplicar un envío repetido. Los nombres se copian
-- para que el historial sobreviva si se elimina la cuenta o el negocio.
-- prioridad: 1 crítica, 2 alta, 3 media, 4 baja.
CREATE TABLE IF NOT EXISTS reportes (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  solicitud       CHAR(32) NOT NULL UNIQUE,
  tipo            VARCHAR(10) NOT NULL,
  modulo          VARCHAR(20) NOT NULL,
  descripcion     TEXT NOT NULL,
  estado          VARCHAR(12) NOT NULL DEFAULT 'pendiente',
  prioridad       TINYINT NOT NULL DEFAULT 3,
  usuario_id      INT NULL,
  usuario_nombre  VARCHAR(150) NOT NULL,
  negocio_id      INT NULL,
  negocio_nombre  VARCHAR(150) NULL,
  caja            VARCHAR(80) NULL,
  pagina          VARCHAR(80) NULL,
  dispositivo     VARCHAR(20) NULL,
  sistema         VARCHAR(40) NULL,
  navegador       VARCHAR(40) NULL,
  resolucion      VARCHAR(40) NULL,
  version         VARCHAR(20) NULL,
  respuesta       TEXT NULL,
  notas_privadas  TEXT NULL,
  creado_en       DATETIME NOT NULL,
  actualizado_en  DATETIME NOT NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL,
  FOREIGN KEY (negocio_id) REFERENCES negocios(id) ON DELETE SET NULL,
  INDEX idx_reporte_estado (estado, prioridad),
  INDEX idx_reporte_fecha (creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reporte_imagenes (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  reporte_id  INT NOT NULL,
  archivo     VARCHAR(60) NOT NULL,
  ancho       INT NOT NULL,
  alto        INT NOT NULL,
  FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reporte_historial (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  reporte_id      INT NOT NULL,
  usuario_id      INT NULL,
  usuario_nombre  VARCHAR(150) NOT NULL,
  accion          VARCHAR(20) NOT NULL,
  detalle         TEXT NULL,
  creado_en       DATETIME NOT NULL,
  FOREIGN KEY (reporte_id) REFERENCES reportes(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
