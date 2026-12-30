# Ventana Cobrar: propuesta de rediseño (2026-12-30)

**Estado: aprobada e implementada en local el 2026-12-30, sin publicar.** El funcionamiento vigente está en
`CLAUDE.md`, «Ventana Cobrar»; las capturas reales, en `capturas/implementada/`. Lo que sigue es la propuesta original.

- `maqueta.html`: se abre con doble clic. Todo es simulado.
- `maqueta.src.html` + `armar.py`: la fuente. `armar.py` le agrega los colores de los temas
  (`assets/pos-temas.css`) y los estilos de Reportes (`assets/reportes.css`), sin modificarlos.

## Diseño
- 640 px de ancho (hoy 560) y alto según el contenido. El borde superior queda fijo: los botones de
  las formas de pago no se mueven al cambiar de una a otra.
- Usa las piezas `rp-` de Reportes; lo propio lleva el prefijo `cob-`.
- Una sola acción principal a la vista. Verde registra la venta; azul envía a la máquina.
- El foco del teclado es un halo pegado al botón, en vez del segundo marco actual.
- En celular ocupa toda la pantalla, con el botón principal abajo.

## Cambios de comportamiento que requieren aprobación
1. **F2 en Tarjeta con máquinas**: hoy registra la venta como tarjeta manual, sin enviarla. En la
   maqueta hace lo que dice el botón visible: enviar. El cobro manual queda en «Cobrar manualmente».
2. **Mixto**: los montos se bloquean mientras la máquina espera y después de aprobar.
3. **Pago aprobado que no se pudo registrar**: solo se ofrece «Registrar la venta»; no se puede cambiar
   de forma de pago, para no cobrar dos veces.
4. **La X se bloquea** durante los segundos en que se registra la venta.
5. **«Volver a usar la máquina»** después de elegir el cobro manual (hoy hay que cerrar y abrir).

## Al implementar
- Conservar `cobrar()`, `continuarRegistroVenta()`, `aplicarEstadoPunto()` y las colas sin conexión.
- `verificar_terminal` NO es un estado final (sigue el sondeo y se puede cancelar); `expirada` y
  `error_conexion` sí. La maqueta los resume en «No se pudo confirmar».
- La lista de clientes sale de `api('clientes')`, que hoy llena un `<select>`.
- Escape sigue cerrando las demás ventanas del POS y la confirmación «¿Cancelar este cobro?».

## Comprobado en la maqueta (Chrome)
Cinco formas de pago × tres temas × ocho tamaños, dos configuraciones de máquina y dos totales; todos
los estados de la máquina y de la verificación; teclado, foco, X y Escape: 764 comprobaciones, sin
fallas. En un celular de 360 × 640 puede hacer falta desplazar la ventana; nada queda inaccesible.
