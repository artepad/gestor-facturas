# Pruebas manuales: ventas protegidas y ventas fuera de cierre

Son 8 pruebas, en orden. Todo ocurre en tu computador, en
`http://localhost/minimark/`. Nada llega a los negocios ni a internet.

> **Usa siempre el negocio «Minimark Prueba».** En tu copia local, El Maitén
> tiene conectadas las máquinas reales de Mercado Pago: un cobro con tarjeta ahí
> **sería un cobro de verdad**. Minimark Prueba no tiene ninguna.
> Paga todas las pruebas en **efectivo**.

Las ventas de prueba quedan guardadas en tu copia local y suman en sus informes.

---

## Preparación (una sola vez)

Necesitas **dos navegadores** abiertos a la vez:

- **Chrome**, con la cuenta de la vendedora de prueba (Carol).
- **Edge**, con tu cuenta de administrador.

En **Edge**:

1. **Administración → Usuarios** → Editar a Carol → en «Negocios asignados» marca
   también **Minimark Prueba** → Guardar.
2. **Productos → Catálogo → Nuevo producto**: código `TUTORIAL1`, nombre
   `Prueba Tutorial`, precio de venta `5000` → Guardar.
3. **Productos → Inventario** → elige Minimark Prueba → **Encender el inventario
   aquí**. Busca `TUTORIAL1` y súmale 20 unidades en «Ajustar stock».

En **Chrome**:

4. Entra a **Ventas**. Te pedirá abrir caja: elige **Minimark Prueba**, caja
   Principal, fondo inicial `10000`. Si sale un aviso de que la jornada de Carol
   lleva varios días abierta, ignóralo: no impide probar.

Para llegar a la pantalla **Caja**: si tienes una caja abierta, con el botón **Caja**
dentro de Ventas. Si no tienes ninguna, al entrar a Ventas se abre Caja sola; así
llegarás tú como administrador.

### Cómo simular que se corta internet

Desconectar el wifi no sirve, porque la página está en tu mismo computador. En
Chrome, con Ventas abierta:

1. Presiona **Ctrl + Shift + I**. Se abre un panel.
2. Arriba en ese panel, elige **Red** (*Network*).
3. En la lista que dice **Sin limitaciones** (*No throttling*), elige
   **Sin conexión** (*Offline*).

Para que vuelva internet, elige otra vez **Sin limitaciones**. **No cierres el
panel mientras pruebas**: al cerrarlo, la conexión vuelve sola.

---

## Prueba 1. Todo normal

1. En Chrome, entra a **Ventas** y mira la barra de estado.

**Debe pasar:** dice solo **Conectado**. Ningún otro aviso.

## Prueba 2. Un precio nuevo llega solo

1. En Chrome, agrega `TUTORIAL1` al ticket. **No cobres.**
2. En Edge, cambia el precio del producto a `5500` y guarda.
3. Vuelve a Chrome, deja esa ventana a la vista y espera hasta un minuto.

**Debe pasar:** bajo el producto aparece **Precio actual: $5.500**, pero el ticket
sigue en **$5.000**, que es lo que ya le dijiste al cliente.

4. Cobra en efectivo. Agrega `TUTORIAL1` de nuevo: ahora sale a **$5.500**. Quítalo.
5. En Edge, abre **Administración → Configuración → Auditoría → Ventas por
   revisar**.

**Debe pasar:** la venta aparece como **Registrada con diferencias**, porque se
cobró con el precio anterior. Presiona **Está bien** y sale de la lista.

6. Deja el precio otra vez en `5000` y espera un minuto antes de seguir.

## Prueba 3. Vender sin internet

1. En Chrome, simula el corte de internet.
2. Agrega `TUTORIAL1` y cobra en efectivo.

**Debe pasar:** la venta se cobra igual. La barra dice **Sin conexión · Precios de
las HH:MM** y **1 venta pendiente de sincronización**.

3. Recarga la página con **Ctrl + R**.

**Debe pasar:** Ventas abre aunque no haya internet, y la venta pendiente sigue ahí.

4. Devuelve la conexión y espera unos 15 segundos.

**Debe pasar:** el aviso amarillo desaparece solo. En **Ventas del día** la venta
aparece **una sola vez**.

## Prueba 4. Dos ventanas de Ventas

1. En Chrome, agrega un producto al ticket.
2. Abre otra pestaña con Ventas.

**Debe pasar:** la segunda parte vacía; la primera conserva su ticket. Cierra la
segunda pestaña y quita el producto.

## Prueba 5. Tu ejemplo: venta de $5.000 y caja que se cierra

Primero, un turno limpio:

1. En Chrome, entra a **Caja**, cierra la caja (cualquier monto contado sirve) y
   abre otra en Minimark Prueba con fondo `10000`.
2. En Edge, anota cuántas unidades de `TUTORIAL1` hay en Inventario.

Ahora la prueba:

3. En Chrome, entra a Ventas, simula el corte de internet y cobra un `TUTORIAL1`
   en efectivo.
4. En Edge, entra a **Ventas** (se abre Caja). En «Otras cajas abiertas», presiona **Cerrar** en la
   de Carol y escribe `15000` como efectivo contado (10.000 de fondo + 5.000 de la
   venta).

**Debe pasar:** la caja se cierra. En «Ver el corte» dice **Sobra $5.000**, porque
esa venta todavía no se conoce.

5. En Chrome, devuelve la conexión y recarga con **Ctrl + R**. Como la caja ya se
   cerró, se abre la pantalla Caja.

**Debe pasar:** un aviso dice que ese equipo tiene 1 venta por $5.000 de un turno
anterior sin subir, y que no se ha perdido.

6. Abre caja en Minimark Prueba con fondo `10000` y entra a **Ventas**.

**Debe pasar:** aparece en rojo **1 venta requiere revisión**. En **Caja**, el turno
nuevo **no** incluye esos $5.000.

## Prueba 6. Registrar la venta fuera de cierre

1. En Edge, abre **Administración → Configuración → Auditoría → Ventas por
   revisar** y presiona **Regularizar**.

**Debe pasar:** la ventana muestra la fecha, la vendedora y la caja originales, y
dice: «Arqueo de ese cierre: **Sobra $5.000**. Contando esta venta: **Cuadra**».

2. Puede salir el aviso «¿Alguien la digitó de nuevo?», porque hiciste otras
   ventas iguales. Es normal en esta prueba.
3. Deja «Lo reviso después» y presiona **Registrar venta**.

Revisa cada lugar:

| Dónde | Qué debe verse |
|---|---|
| **Ingresos**, al final | «1 venta fuera de cierre · $5.000», con tu nombre y la hora |
| **Ver** ese corte | Sigue diciendo **Sobra $5.000**; más abajo, la venta y «Diferencia contando estas ventas: **Cuadra**» |
| **Inventario** | Una unidad menos que lo anotado, no dos |
| **Caja** de Carol (Chrome) | El turno abierto sigue igual, sin los $5.000 |
| **Ventas** de Carol (recarga) | El aviso rojo ya no está |

4. En el corte, en «¿Qué pasó con el efectivo?», elige **No estaba en esa caja** y
   guarda sin escribir una nota.

**Debe pasar:** no lo acepta; pide una explicación.

5. Elige **Estaba en esa caja al cerrar** y guarda.

**Debe pasar:** la venta queda **Conciliada**, con tu nombre y la hora. El corte
sigue diciendo Sobra $5.000: el cierre original nunca se modifica.

## Prueba 7. Descartar sin perder el registro

1. Repite los pasos 3 al 6 de la prueba 5 para tener otra venta en revisión.
2. En Edge, en Ventas por revisar, presiona **Descartar** e intenta confirmar sin
   elegir un motivo.

**Debe pasar:** no lo permite.

3. Elige **Venta de prueba** y confirma.
4. En Filtros, elige el estado **Descartada**.

**Debe pasar:** la venta sigue ahí, completa, con el motivo, tu nombre y la fecha.
No suma en Ingresos ni descuenta inventario.

## Prueba 8. La vendedora no puede hacerlo

1. En Chrome, con la cuenta de Carol, revisa el menú.
2. Escribe en la barra `localhost/minimark/configuracion_auditoria.php`.

**Debe pasar:** no tiene el menú Administración y el sistema no la deja entrar.

---

## Al terminar

1. En Chrome, cierra la caja de prueba.
2. En Edge, apaga el inventario de Minimark Prueba, desmarca «Disponible para la
   venta» en `Prueba Tutorial` y quítale Minimark Prueba a Carol.

## Lo que conviene no probar a mano

Esto necesita simular fallas difíciles de provocar. Ya se comprobó con pruebas
automáticas, con datos ficticios y respuestas simuladas de Mercado Pago:

- Varios clics o varios administradores regularizando la misma venta a la vez.
- Un pago con máquina que ya pertenece a otra venta.
- El servidor que se corta justo mientras confirma un cobro.
- El aviso de Caja cuando quedan ventas que el servidor no logra recibir.

## Si algo no sale como dice aquí

Anota el número de la prueba y el paso, saca una foto de la pantalla y envíamela.
No descartes ni borres nada: así se puede revisar qué pasó.

---

# Pruebas manuales: facturas con imágenes

> **Leer una factura llama a la IA real y tiene un costo pequeño** (cerca de una décima
> de centavo de dólar), también en tu copia local. Las pruebas A y B no la llaman.
> La C sí: hazla solo cuando decidas empezar las pruebas con fotografías reales.

## A. Preparar una foto (sin costo)

1. **Facturas → Agregar factura → Subir archivo** y elige una foto JPG.
2. Prueba **Girar**, **Recortar**, **Aclarar** y los botones **−** y **+**.
3. Cierra con la **X**.

**Debe pasar:** la foto se ve recortada al papel y cada botón responde. Al cerrar,
pregunta si quieres descartar la factura.

## B. Varias páginas (sin costo)

1. **Subir archivo** y elige tres fotos a la vez.
2. Con las flechas, cambia el orden. Prueba **Reemplazar**, **Eliminar** y **+**.
3. Cierra con la **X** y elige descartar. No presiones «Usar las páginas».

**Debe pasar:** las miniaturas quedan numeradas en el orden que elegiste.

## C. Leer y guardar (con costo)

1. Repite la A o la B y presiona **Usar esta imagen** o **Usar las páginas**.
2. Compara los datos con la factura, corrige lo necesario y guarda.
3. En la lista, presiona **Ver** en la columna Documento.

**Debe pasar:** aparece «Factura guardada.», la fila se destaca y «Ver» abre un PDF
con todas las páginas en orden.

---

# Pruebas manuales: tomar la foto con el celular (sin costo)

Se hace en una copia de prueba con lectura **simulada**: siempre responde datos
inventados, no gasta IA y no toca tus facturas.

## Preparar

1. Enciende **Apache** y **MySQL** en el panel de XAMPP.
2. Conecta el celular al **mismo Wi-Fi** que el computador.
3. En el computador, abre PowerShell y ejecuta:

   ```powershell
   C:\xampp\php\php.exe C:\Users\del_a\vibecoding\gestor-facturas\web\scripts\prueba_factura_foto.php --celular
   ```

4. Aparecen una dirección, un correo y una clave. Escribe la dirección completa, con
   `http://`, en Chrome (Android) o Safari (iPhone) y entra.

## Probar

1. **Una página:** Facturas → Agregar factura → **Tomar fotografía** → toma la foto y
   acéptala → **Usar esta imagen** → **Guardar factura**.
   Debe verse la hoja completa y terminar en «Factura guardada.».
2. **Foto mala:** mueve el celular al tomarla, o hazlo casi a oscuras.
   Debe avisar y ofrecer «Volver a tomar fotografía» o «Usar de todas formas».
3. **Varias páginas:** toca **+ La factura tiene otra página** y repite una.
   Las demás deben seguir ahí.
4. **Recorte:** toca **Deshacer**; luego **Editar → Girar → Restaurar original**.
5. **Sin permiso:** quita el permiso de cámara al navegador en los ajustes del teléfono
   e intenta tomar una foto. Debes poder seguir con **Subir archivo**.
6. **Sin conexión:** toma la foto, activa el modo avión y toca **Usar esta imagen**.
   Debe decir que tu factura sigue ahí. Reconecta y toca **Reintentar**.

## Terminar

Presiona **Enter** en la ventana de PowerShell: se borra la copia con todas sus fotos.
No la cierres con la X.

**Si la página no abre:** confirma que el celular no esté usando datos móviles y que la
red no sea la de «invitados», que suele impedir ver otros equipos.

---

# PENDIENTE: medir la lectura con facturas reales (con costo solo al final)

> **Estado (2026-12-30):** pospuesta por el dueño, que todavía no tiene las facturas a
> mano. Todo está listo para retomarla. La precisión con facturas reales **no se ha
> medido**, y Haiku 5.5 no se ha usado nunca con este sistema.

**Qué responde:** si la lectura nueva (Haiku 5.5, instrucciones y comprobaciones nuevas)
acierta más que la anterior (Haiku 4.5), qué errores pasan sin aviso, cuántos avisos
sobran, cuánto demora y cuánto cuesta.

**Costo calculado para 10 facturas de una página:** cerca de **US$0,07**; si la lectura
anterior necesita repetir, hasta US$0,20. El paso 5 agrega cerca de US$0,09.

1. Copia unas 10 facturas en `web\_privado\muestra-facturas\`: un PDF o una foto por
   factura. Si tiene varias páginas, crea una carpeta con sus fotos (1.jpg, 2.jpg...).
   Conviene variar: 3 escaneadas y 3 fotografiadas de distintos proveedores, una de
   varias páginas, una con impuestos adicionales o exenta, una foto mala y un documento
   que no sea factura.
2. Crea la planilla de datos correctos y complétala mirando cada papel. Vacío = no
   aparece en la factura; `?` = aparece, pero no se puede leer.

   ```powershell
   C:\xampp\php\php.exe C:\Users\del_a\vibecoding\gestor-facturas\web\scripts\comparar_lectura.php --preparar
   ```

3. Mira el costo estimado. Esto no gasta:

   ```powershell
   C:\xampp\php\php.exe C:\Users\del_a\vibecoding\gestor-facturas\web\scripts\comparar_lectura.php
   ```

4. **Con costo.** Lee la muestra y crea la tabla comparativa. Pide escribir SI:

   ```powershell
   C:\xampp\php\php.exe C:\Users\del_a\vibecoding\gestor-facturas\web\scripts\comparar_lectura.php --ejecutar
   ```

5. **Con costo, opcional.** Lee lo mismo con Haiku 4.5 y las instrucciones nuevas. Sirve
   para saber si una diferencia se debe al modelo o a las instrucciones:

   ```powershell
   C:\xampp\php\php.exe C:\Users\del_a\vibecoding\gestor-facturas\web\scripts\comparar_lectura.php --ejecutar --modelo=claude-haiku-4-5-20251001
   ```

**Qué mirar primero:** la fila «Errores inadvertidos (sin aviso)». Debe ser 0, o muy
cercana. Si aparecen, casi siempre serán el número de factura o el nombre del proveedor,
que son los datos que menos se pueden comprobar por otra vía.

**De paso:** anotar qué fotos avisó como malas la revisión del celular y si tenía razón,
porque sus límites se ajustaron solo con fotos simuladas.

---

# Al comenzar la marcha blanca (en app.minimark.cl)

Una vez actualizado el servidor y comprobados los saldos (`DESPLIEGUE.md`, punto 3):

1. **Efectivo**: abrir una caja con poco fondo, vender un producto barato, anularlo y cerrar. La
   diferencia debe ser $0.
2. **Sin internet**: cortar el Wi-Fi, vender en efectivo, volver a conectar. El contador de
   pendientes baja a cero y la venta aparece **una** sola vez.
3. **Máquina**: con un monto pequeño y real, enviar un cobro desde Cobrar, y otro cancelándolo.
   Este paso sí mueve dinero: lo decide y lo hace el dueño.
4. **Transferencia y Fiado**: una de cada una. El fiado debe aparecer en la ficha del cliente.
5. **Celular**: fotografiar una factura. Leerla con IA tiene un costo mínimo.
6. **La primera semana**: comparar cada cierre con el efectivo contado y mirar todos los días
   «Requiere atención» en el Inicio.
