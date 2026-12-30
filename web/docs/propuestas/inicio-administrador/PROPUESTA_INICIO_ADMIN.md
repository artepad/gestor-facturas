# Propuesta: futuro rediseño del Inicio del administrador

> **Estado: guardada, NO implementada ni aprobada para implementar.** El dueño
> la revisó el 2026-12-29, le gustó y pidió conservarla íntegra para retomarla
> en otra sesión. Nació como rediseño de `negocios.php`; se reubicó porque su
> contenido (comercial y operativo) corresponde al Inicio. `negocios.php` toma
> otro camino, administrativo y de configuración.

- **Maqueta interactiva**: `maqueta.html`, en esta misma carpeta. Se abre con
  doble clic en el navegador; no necesita servidor ni base de datos. Todas sus
  cifras y nombres de personas son inventados. No se abre desde
  `localhost/minimark/...`: el `.htaccess` de `docs/propuestas/` lo impide.
- **Qué pantalla es "el Inicio"**: el dueño la llama `index.php`, pero ese
  archivo es solo el Router. La pantalla real es `home.php` →
  `HomeController::index()` → `app/views/home/index.php` (datos en
  `app/Models/Home.php`). **`index.php` no se toca.** El Home de vendedoras
  (`homeVendedor()`) queda fuera de esta propuesta.

## 1. Qué resuelve

Responder de un vistazo "¿cómo va cada negocio ahora mismo?". El Inicio actual
resume **un año** y suma solo cajas ya cerradas (`cortes`): sirve para analizar,
no para saber si hoy va bien, si el local está abierto o si hay algo pendiente.

## 2. Contenido

**Resumen superior** (solo con 2 o más negocios): total vendido hoy, barra con
el aporte de cada negocio en su color, cuántos están abiertos, cuántos
pendientes hay y hora de actualización con un botón para volver a leer.

**Una tarjeta por negocio activo:**

| Dato | Por qué |
|---|---|
| Abierto/cerrado, cajas abiertas y desde cuándo (o cuándo cerró) | Saber si el local está funcionando |
| Ventas de hoy | Dato principal, en grande |
| Variación contra el mismo día de la semana pasada **a la misma hora** | No comparar una mañana con un día completo |
| Barras de los últimos 7 días (al tocar una aparece su monto) | Tendencia |
| Ticket promedio de hoy, ventas del mes, quién está en turno | Completar la situación |
| Pendientes, solo si existen, cada uno con su enlace | Actuar |
| «Detalles» plegable: contacto, RUT, cajas abiertas y quién las abrió | Secundario |

Accesos: **Ver panel** (principal, `negocio_panel.php?id=N`), **Facturas**
(`panel_facturas.php?negocio=N`) y **Editar** (`negocio_form.php?id=N`).
Los negocios inactivos van al final, en un grupo plegable, con sus accesos.

Quedaron fuera compras, gastos, balance y fiados porque el Inicio actual y
`negocio_panel.php` ya los muestran.

## 3. Diseño

- Tarjetas blancas, borde fino, radio 14px, sombra sutil: mismo lenguaje que
  `negocio_form.php`. Dos columnas en computador, una en celular.
- **Color del negocio** solo en su ícono, sus barras y su parte del resumen.
  Los botones siguen azules y los avisos siempre ámbar, así el color nunca se
  confunde con un estado.
- Verde/rojo solo en la variación, siempre acompañados de ▲/▼ y el porcentaje.
- Al abrir «Detalles» la tarjeta vecina no se estira (`align-items: start`
  solo mientras hay uno abierto).
- Celular: botones de 44px de alto. Revisada a 375px y a 1440px, sin desborde
  horizontal en ninguna situación.
- **Situaciones cubiertas en la maqueta**: día normal, con pendientes, temprano
  recién abriendo, negocio sin ventas aún, cuatro negocios y uno inactivo, un
  solo negocio. También los 8 colores de `Negocio::PALETA`.

## 4. Criterios de cálculo

- **Ventas al momento**: salen de `ventas` con `estado = 'completada'`, **no de
  `cortes`**. Con `cortes`, un local abierto mostraría $0 hasta cerrar caja.
- **Hoy**: desde las 00:00 en hora de Chile (la conexión ya la fija `lib/db.php`).
- **Variación**: hoy hasta ahora contra lo vendido hace 7 días hasta esta misma
  hora. Sin ventas hoy se muestra el monto de referencia, no un porcentaje; si
  la referencia es 0, no se muestra variación (evita dividir por cero).
- **Ticket promedio**: total de hoy / cantidad de ventas de hoy.
- **Mes**: desde el día 1 hasta ahora.
- **Abierto**: al menos una fila de `caja_sesiones` con `estado = 'abierta'`.
- **En turno**: `jornadas_trabajador` con `estado = 'abierta'`. Depende de que
  se marque asistencia; no equivale a "quién abrió la caja".

**Pendientes**, reutilizando reglas que ya existen:
- caja abierta 16 horas o más (`CAJA_HORAS_AVISO` / `aviso_caja_larga()`, `lib/pos.php`);
- facturas con confianza menor a 0,7 (`Home::facturasPorRevisarPorNegocio()`);
- solicitudes de reposición por preparar, contadas en el negocio que entrega.

## 5. Consultas

Una por métrica para todos los negocios juntos, nunca una por negocio: unas
seis o siete en total. No requiere cambios en la base de datos. Las siguientes
se ejecutaron en solo lectura contra la base local (2026-12-29):

```sql
-- Ventas por día: alimenta hoy, ticket, 7 días y mes (se suman en PHP)
SELECT negocio_id, DATE(fecha) d, COUNT(*) n, SUM(total) total
  FROM ventas
 WHERE negocio_id IN (...) AND estado = 'completada'
   AND fecha >= LEAST(DATE_FORMAT(CURDATE(), '%Y-%m-01'), CURDATE() - INTERVAL 7 DAY)
 GROUP BY negocio_id, DATE(fecha);

-- Mismo día de la semana pasada, hasta esta hora
SELECT negocio_id, SUM(total) total FROM ventas
 WHERE negocio_id IN (...) AND estado = 'completada'
   AND fecha >= CURDATE() - INTERVAL 7 DAY AND fecha <= NOW() - INTERVAL 7 DAY
 GROUP BY negocio_id;

-- Cajas abiertas, con quién y hace cuántas horas
SELECT s.negocio_id, s.caja, s.abierto_en, u.nombre,
       TIMESTAMPDIFF(HOUR, s.abierto_en, NOW()) horas
  FROM caja_sesiones s LEFT JOIN usuarios u ON u.id = s.usuario_apertura
 WHERE s.estado = 'abierta' AND s.negocio_id IN (...) ORDER BY s.abierto_en;

-- Último cierre (para los que están cerrados)
SELECT negocio_id, MAX(cerrado_en) ultimo FROM caja_sesiones
 WHERE estado = 'cerrada' AND negocio_id IN (...) GROUP BY negocio_id;

-- En turno
SELECT j.negocio_id, u.nombre, u.color
  FROM jornadas_trabajador j
  JOIN trabajadores t ON t.id = j.trabajador_id
  JOIN usuarios u ON u.id = t.usuario_id
 WHERE j.estado = 'abierta' AND j.negocio_id IN (...);

-- Reposición por preparar
SELECT negocio_entrega_id negocio_id, COUNT(*) por_preparar
  FROM reposicion_solicitudes
 WHERE estado IN ('pendiente', 'en_preparacion') AND negocio_entrega_id IN (...)
 GROUP BY negocio_entrega_id;
```

Comparar `fecha` con un rango (no `DATE(fecha) BETWEEN ...`) permite usar el
índice `idx_venta_negocio_fecha`. En la base local, con 86 ventas, MySQL solo lo
usó al forzarlo; con el volumen real hay que revisar el `EXPLAIN` antes de cerrar.

## 6. A tener en cuenta al retomarla

1. **Dos cifras de ventas distintas en la misma pantalla.** El Inicio actual usa
   `cortes`; esta propuesta usa `ventas`. No coinciden mientras haya una caja
   abierta, y `ventas` no incluye los cortes antiguos que llegaron por correo
   desde Eleventa. Hay que rotular cada una ("hoy, al momento" / "cajas
   cerradas") o unificar el criterio.
2. **Permisos.** `negocios.php` es solo de admin, pero el Inicio decide qué
   mostrar con `puede()` (`ingresos`, `facturas`, `gastos`, `fiados`) y
   `negocios_visibles()`. Cada dato debe respetar esas mismas condiciones.
3. **Convivencia con lo que ya está.** El Inicio tiene selector de año, tarjetas
   KPI, evolución de ventas, resumen financiero, «Estado por negocio», «Personal
   y asistencia» y «Requiere atención». Las tarjetas nuevas reemplazarían
   «Estado por negocio»; turno y pendientes se repetirían con los dos últimos
   bloques: definir cuál queda.
4. **Detalles de la maqueta que no van en el Inicio**: el título «Negocios», el
   botón «Crear negocio» y el ítem «Negocios» marcado en el menú.
5. **Actualización**: la maqueta solo simula el botón. Definir si recarga la
   página o pide los datos por separado.
6. CSS/JS en archivos propios con prefijo de clase, sin tocar otras pantallas.

## 7. Decisiones pendientes del dueño

- Qué bloques del Inicio actual se conservan, se mueven o se eliminan.
- Qué criterio de ventas manda (punto 6.1).
- Si se conserva el selector de año.
