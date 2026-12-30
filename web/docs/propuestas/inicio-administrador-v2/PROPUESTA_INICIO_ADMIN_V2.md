# Inicio del administrador: propuesta 2 (2026-12-30)

**Estado: maqueta para revisión, SIN implementar.** Se abre con doble clic en
`maqueta.html` (datos inventados, no se conecta a nada). No cambia `home.php`, el
Inicio de vendedoras ni la base de datos. La propuesta anterior sigue intacta en
`../inicio-administrador/`; de ahí salen las tarjetas de negocios.

## 1. Orden de la página

1. **Vendido hoy** (la única cifra grande), comparación, participación por negocio y
   cuántas cajas y personas hay. «¿Qué incluye esta cifra?» lo explica en la misma tarjeta.
2. **Requiere tu atención**: tres avisos a la vista, lo urgente primero, cada uno con
   su negocio y su enlace. Si no hay nada, lo dice.
3. **Tus negocios ahora**: una tarjeta por local. «Negocio activo» y «cajas abiertas»
   son dos datos separados; «Cajas» y «En turno» también. Los inactivos se pliegan.
4. **Resultados del período**: un solo filtro (semana, mes o año, con flechas, y
   negocio) manda sobre balance, compras, gastos, gráfico y tabla.
5. **Personal** (plegado) y **Herramientas rápidas**.

Con un solo negocio desaparecen la participación, la tabla y los datos repetidos.

## 2. Qué cambia respecto del Inicio actual

| Hoy | Propuesta |
|---|---|
| Las ventas aparecen recién al cerrar la caja | Se suman apenas se cobran |
| Venta y ticket promedio salen de fuentes distintas y no calzan | Una sola fuente |
| El gráfico no obedece al selector de año y su curva baja de cero | Columnas gobernadas por el mismo filtro |
| Selector de año, incluso futuro | Flechas ‹ ›, nunca hacia el futuro |
| «Clientes con deuda» es un aviso permanente | Pasa a «te deben en fiados» |
| `$-376.485` | `−$376.485` |

## 3. Criterio de cálculo propuesto

- **Ventas** = `ventas` con estado `completada`, por **fecha de la venta**. Incluye
  cajas abiertas y ventas fuera de cierre, que ya están en esa tabla: no se suman
  otra vez desde `ventas_fuera_cierre`. Las devoluciones ya rebajan el total.
- **Más** los `cortes` sin sesión de caja (históricos de Eleventa), por fecha de
  cierre: no tienen ventas detalladas. Un corte con sesión nunca se suma, porque sus
  ventas ya están contadas.
- **No incluye**: anuladas, `ventas_revision` pendientes y ventas sin internet que la
  caja todavía no envía.
- **Comparación de hoy**: mismo día de la semana anterior, hasta la misma hora.
  **Del período en curso**: solo días completos, hasta ayer, contra el mismo tramo.
- **Compras** = `facturas.total` por fecha de factura. **Gastos** = tabla `gastos`.
- **Balance** = ventas − compras − gastos. No es la ganancia.
- **En turno** sale de la asistencia; quién abrió la caja, de `caja_sesiones`.

### Diferencia con los informes actuales

`ingresos.php` y `negocio_panel.php` suman cajas cerradas, en la fecha del cierre.
Medido en la base local (solo lectura), año 2026:

| Concepto | Monto |
|---|---|
| Inicio actual (cortes) | $1.328.182 |
| Criterio nuevo: ventas $633.862 + cortes sin sesión $697.020 | $1.330.882 |
| Diferencia: una venta cuya caja se cerró sin generar corte | $2.700 |

Además, 21 de 79 ventas se cerraron un día distinto al de la venta, así que hoy el
gráfico las muestra en otro día. Son cifras de prueba: hay que repetir la
conciliación en producción.

## 4. Decisiones pendientes

1. ¿Ventas por fecha de venta, como se propone? ¿Ingresos y el panel del negocio se
   quedan por cierre, con la explicación, o cambian después?
2. ¿Los cortes antiguos de Eleventa se suman en meses y años pasados? No tienen
   número de ventas ni ticket promedio.
3. Un pago a proveedor registrado como gasto de caja **y** como factura se descuenta
   dos veces del balance. ¿Cómo se registra hoy?
4. Avisos nuevos propuestos: caja abierta 16 horas o más, ventas sin registrar y
   efectivo por conciliar. ¿Se agregan también jornadas de 16 horas o diferencias de
   arqueo? ¿Se retira el de correos de Eleventa, que ya no se usan?
5. ¿Las cifras se actualizan con el botón o solas cada cierto tiempo?

Límites: el sistema no guarda horario de atención, así que muestra «sin cajas
abiertas», nunca «local cerrado». Tampoco sabe cuántas ventas sin internet faltan
por subir.

## 5. Notas para implementar

- Archivos: `HomeController::index()`, `Home.php`, `views/home/index.php` y un CSS
  propio. No tocar `homeVendedor()` ni las funciones que comparte `negocio_panel.php`.
- Filtrar por rangos sobre `fecha`, no con `DATE(fecha)`, y revisar `EXPLAIN` con
  volumen real (`idx_venta_negocio_fecha`).
- `negocios_visibles()` incluye los inactivos: separarlos.
- Reutilizar `CAJA_HORAS_AVISO`, `VentaRevision::contarPendientes()`,
  `Reposicion::contadorAccion()` y `Trabajador::estadoAsistenciaVendedoras()`.
- El color del negocio siempre va con su nombre: verde y azul se confunden con
  daltonismo.
- Los enlaces de Ingresos, Gastos y Facturas deben llevar período y negocio; confirmar
  qué parámetros acepta cada pantalla. El panel lateral existe solo en la maqueta.

## 6. Pruebas de la maqueta

Ocho situaciones en tres anchos (computador, 393 y 338 px con marco, cerca de 320 útiles): sin desborde
horizontal, montos cortados ni errores de consola. Los 420 accesos responden. Hoy,
mes, gráfico, tabla y balance suman lo mismo en cada situación. No se probó en un
celular físico.
