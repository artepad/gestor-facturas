# Inicio del administrador: maqueta definitiva (2026-12-30)

**Estado: maqueta aprobada e IMPLEMENTADA en local el 2026-12-30, sin publicar.** Lo vigente está en
`web/CLAUDE.md`, «Inicio del administrador». Las decisiones del dueño cambiaron tres puntos de este
documento: las ventas no suman ningún `corte` (Eleventa queda fuera), «Hoy» muestra solo el día actual
en todos los indicadores (no siete días) y la pantalla se actualiza sola cada 5 minutos. Las
decisiones de la sección 4 están resueltas. En `capturas/` está la pantalla real, con datos ficticios.
`maqueta.html` se abre con doble clic (datos inventados, no se conecta a nada).
`referencia-Minimark-A-Locales.html` es el archivo que eligió el dueño: **manda en todo lo
visual**. Las propuestas `../inicio-administrador/` y `-v2/` se conservan; de la v2 sigue
vigente el criterio de cálculo (su sección 3).

## 1. Qué se conservó

La maqueta usa el propio CSS, la tipografía (Inter, incrustada) y los íconos de la
referencia, limitados a `.inicio`. Medido lado a lado en 45 elementos y tres anchos
(1425, 1185 y 390 px): tamaños y posiciones calzan con una diferencia máxima de 2 px,
salvo los cambios de la sección 2.

## 2. Qué se adaptó y por qué

| En la referencia | En Minimark |
|---|---|
| Barra superior con su propia navegación y perfil | Menú lateral de siempre. La campana de pendientes pasa junto al selector |
| Reloj (Minimark ya tiene uno arriba) | La fecha y hora van bajo el saludo; el reloj de la barra se oculta solo en el Inicio |
| Solo admite 2 negocios | 1, 2, 3, 4 o más. Con cantidad impar, la última tarjeta ocupa el ancho completo. Con uno, no aparece la tarjeta azul (repetiría la misma cifra) |
| «Local cerrado» | «Sin cajas abiertas»: el sistema no guarda horario de atención |
| Personas y cajas eran el mismo dato | Separadas: personal sale de Asistencia, cajas de la Caja |
| «Hoy» en Compras, Gastos y Balance por hora | Últimos 7 días: facturas y gastos se registran por día, sin hora. Se muestra el monto de hace 7 días en vez de un porcentaje engañoso |
| «Marcar como revisado» | Botón que lleva al módulo. El aviso desaparece al resolverlo |
| Herramientas y turnos en ventanas de demostración | Enlaces a las pantallas reales |
| Segundo círculo tapaba las iniciales del primero | Se leen ambas |
| «Simular» y «Configurar maqueta» | Franja amarilla superior, fuera del diseño. No se implementa |

## 3. De dónde sale cada dato

- **Ventas, tickets y barras de 7 días**: `ventas` completadas por fecha de venta (incluye
  cajas abiertas y ventas fuera de cierre), más los `cortes` sin sesión de caja.
  Excluye anuladas y `ventas_revision` pendientes. Detalle en la v2, sección 3.
- **Comparación de ventas**: mismo tramo anterior, hasta la misma hora.
- **Compras**: `facturas.total` por fecha. **Gastos**: tabla `gastos`. En ellos la
  comparación es por días completos.
- **Balance**: ventas − compras − gastos. No es la ganancia. Si hay un valor negativo se
  muestra el monto anterior y no un porcentaje.
- **Abierto desde**: primera caja del día en `caja_sesiones`. **En turno**: jornadas abiertas.
  La caja de cada persona solo se conoce si ella la abrió.
- **Color**: `negocios.color`. **Círculos**: color o avatar del usuario.

| Aviso | Origen | Lleva a |
|---|---|---|
| Caja abierta 16 h o más | `CAJA_HORAS_AVISO` | `caja.php` |
| Venta por regularizar | `VentaRevision::contarPendientes()` | `configuracion_auditoria.php?tab=pendientes` |
| Efectivo por conciliar | `ventas_fuera_cierre.conciliacion` | `configuracion_auditoria.php?tab=pendientes` |
| Corrección de asistencia | solicitudes pendientes | `asistencia_correcciones.php` |
| Reposición por preparar | `Reposicion::contadorAccion()` | `reposicion.php` |
| Facturas por revisar | confianza menor a 0,7 | `panel_facturas.php?negocio=N` |
| Clientes con deuda | saldo de fiados | `fiados.php?negocio=N` |
| Jornada sin cerrar | 16 h o más | `asistencia_planilla.php` |

La tarjeta muestra cuatro, en ese orden; «Ver todo» abre el resto.

## 4. Decisiones pendientes del dueño

1. Ventas por **fecha de venta**: pueden no coincidir con Ingresos y el panel del negocio,
   que siguen por fecha de cierre.
2. ¿Se suman los cortes antiguos de Eleventa en meses y años anteriores? No tienen tickets.
3. Un pago registrado como gasto de caja **y** como factura se resta dos veces del balance.
4. ¿Las cifras se actualizan solas (propuesta: cada 5 minutos) o al recargar?

## 5. Notas para implementar

- Archivos: `HomeController::index()`, `Home.php`, `views/home/index.php` y archivos propios
  `assets/inicio-admin.css` y `.js`. No tocar `homeVendedor()` ni `assets/estilo.css`.
- El CSS usa `@container inicio` en vez de `@media`: la página se acomoda al espacio que
  deja el menú, abierto o plegado.
- `estilo.css` pinta todos los `th` de oscuro: `.inicio th` ya lo anula.
- Inter: guardarla como archivo local en `assets/`, con su licencia; nunca desde un CDN.
  Conservar los avisos de licencia de Inter (SIL OFL) y Lucide (ISC/MIT).
- Consultas por rangos sobre `fecha`, agrupadas por negocio en una sola pasada; revisar
  `EXPLAIN`. Las ventanas usan datos ya cargados, sin otra consulta.
- Cada bloque, aviso y enlace respeta `puede()`. `negocios_visibles()` incluye inactivos.
- Selector de año: solo años con datos.

## 6. Pruebas

12 situaciones en 1440, 1024, 390 y 320 px (y antes en 1100 y 820): sin desplazamiento
horizontal, montos partidos ni textos rotos. 3.390 pulsaciones sin errores. Las ventas del
día, los negocios, el gráfico y el resumen suman lo mismo. Gráfico probado con mouse y
teclado. **No se probó en un celular físico.**
