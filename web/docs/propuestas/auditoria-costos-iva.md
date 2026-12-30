# Auditoría de costos, IVA y ganancias (2026-12-30)

**Los ocho puntos se corrigieron el mismo día, en local** (ver `CLAUDE.md`, «Costos, IVA y ganancia»). Lo
que sigue es el diagnóstico original. Comprobado con las funciones reales sobre una
base ficticia y con consultas de solo lectura a la base local.

| N° | Gravedad | Dónde | Problema | Corrección propuesta |
|---|---|---|---|---|
| 1 | Alta | `lib/productos.php::_prod_precio()` | Borra la coma y el punto decimal: «546,22» o 546.22 se lee como 54.622 | Entender decimales; redondear los precios de venta a pesos |
| 2 | Alta (oculta) | `lib/pos.php::resumen_caja()` → `cortes.ganancia` | Ventas **con** IVA menos costo **neto**: $1.850 − $1.000 = $850 en vez de $554,62. Ninguna pantalla la muestra | Sumar por línea venta neta − costo, con una sola función |
| 3 | Alta (oculta) | Misma línea | Basta un producto con costo para contar como ganancia toda la venta de los que no lo tienen ($3.850 − $1.000 = $2.850) | Calcular solo líneas con costo mayor que 0 e indicar qué parte de la venta cubre |
| 4 | Media | `ComprasController` / `compra_items` | No se indica si el costo es neto o con IVA. «840.34» se lee 84.034 y una cantidad «1.5» se lee 15 (y mueve stock) | Elegir neto o con IVA, guardar neto y validar el formato |
| 5 | Media | `venta_items.afecto_iva` y `venta_pagos.condicion_tributaria` | Una venta cobrada como Exenta guarda sus líneas como afectas; ningún formulario permite marcar un producto exento | Definir qué manda; propuesta: la condición cobrada y, si no hay, el producto |
| 6 | Baja | Exportar a Excel | Redondea el costo al peso (546,22 → 546); al reimportar aparece como cambio | Exportar con decimales, junto con el N° 1 |
| 7 | Baja | Inventario | «Valor a precio de costo» es neto y «a precio de venta» trae IVA, sin decirlo; un producto sin costo suma $0 | Aclarar los textos e indicar cuántos no tienen costo |
| 8 | Baja | Calculadora, al reabrir un costo ingresado con IVA | Con redondeo a $50 o más y margen hasta 60 %: 0 diferencias. Puede variar un tramo con margen de 75 % o más, o al vender sin IVA redondeando a $1 o $10 | Ajustar la tolerancia al margen |

**Correcto**: el costo se guarda neto y no se descuenta dos veces; cada venta congela su costo; las
devoluciones lo descuentan; las compras de Compras y las facturas no se suman dos veces; el Balance
del Inicio y del panel del negocio (ventas − compras − gastos, todo con IVA) es un indicador de caja y
así lo indica; Ingresos no muestra ganancia. El caso de $650 con IVA al 35 % da $1.000 antes y
después de guardar.

**Datos locales**: 2 de 3.962 productos tienen costo; 4 de 88 cortes tienen `ganancia` guardada.
Los cortes guardados no permiten recalcular solos: habría que hacerlo desde `venta_items`.
