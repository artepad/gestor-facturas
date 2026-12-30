# Propuesta: registrar facturas con una foto

> **Estado (2026-12-30): aprobada; etapas 1 a 4 implementadas en local**, sin
> commit ni subida. Faltan probar la cámara en celulares reales, medir la lectura con
> facturas reales (tiene costo) y la 5 (publicar). Cómo quedó: `web/CLAUDE.md`, «Facturas:
> subir imágenes» y «Facturas: lectura con IA en tres estados». Este
> documento conserva la propuesta original; `maqueta.html` se abre con doble clic.

## Resumen

- **Se puede hacer**, sin aplicaciones, servicios ni permisos nuevos y sin
  cambiar la base de datos.
- **Recomendación: convertir la foto en PDF** y seguir por el camino actual.
  Lectura con IA, duplicadas, revisión, archivo, «Ver» y respaldos se
  reutilizan completos.
- **El costo no cambia**: cerca de medio centavo de dólar por factura de una
  página.
- **Lo que falta comprobar** es la precisión con fotos reales y la cámara de
  los celulares de las vendedoras. Ninguna de las dos cosas se ha probado.

## 1. Cómo funciona hoy

1. «Agregar factura» abre un panel; se elige el negocio y el PDF (hasta 15 MB).
2. El servidor comprueba que sea un PDF y lo deja en una carpeta temporal.
3. La IA recibe el PDF completo y devuelve proveedor, razón social, RUT,
   número, fecha y total. Si el total o la fecha parecen raros, los lee otra vez.
4. Se avisa si la factura ya existe y la persona revisa los datos.
5. Al guardar, el PDF pasa a la carpeta del negocio, por año y mes.

Hoy se guarda solo el **total**: el neto y el IVA no se registran por separado.
Esta propuesta no cambia eso.

**Problemas encontrados, que conviene corregir en el mismo trabajo:**

| Problema | Efecto |
|---|---|
| Durante la lectura solo se atenúa la zona de carga | Se puede enviar dos veces |
| Un error al guardar aparece detrás de la ventana | La vendedora no lo ve |
| Al cancelar, el archivo temporal queda hasta 24 horas | Ocupa espacio sin necesidad |
| Volver a elegir el mismo archivo no hace nada | Parece que el sistema se pegó |
| En el celular no se ve la columna «PDF» | Hay que entrar a la ficha para ver el documento |

## 2. ¿Se pueden hacer las tres opciones?

| Opción | Viable | Detalle |
|---|---|---|
| Subir PDF | Sí | Igual que hoy, desde la ventana nueva |
| Subir imagen | Sí | JPG, JPEG y PNG, desde el computador o la galería |
| Tomar fotografía | Sí, en celulares | La página pide la cámara trasera del teléfono; no hay que instalar nada |

- **En computador**, «Tomar fotografía» aparece atenuada: «Disponible desde el
  celular».
- **Cámara trasera**: la página la pide, pero el teléfono decide. Hay reportes
  de Android 14 o posterior que muestran antes un menú o la galería.
- **Teléfonos con poca memoria**: Android puede recargar la página al volver de
  la cámara. En ese caso hay que repetir la foto.

**HEIC (iPhone).** No conviene instalar un lector especial:

- Al elegir de la galería, el iPhone entrega la foto convertida a JPG si la
  página pide solo JPG y PNG. Así se hará.
- Un archivo HEIC copiado a un computador con Windows no se podrá leer. Se
  mostrará «Usa una foto JPG o PNG».

## 3. ¿Enviar la foto directa o convertirla en PDF?

| | Convertir en PDF (recomendada) | Enviar la imagen directa |
|---|---|---|
| Reutiliza lo existente | Casi todo | Hay que adaptar análisis, archivo, visor y ficha |
| Base de datos | Sin cambios | Sin cambios con una foto; con varias páginas, sí |
| Facturas de 2 o más hojas | Un solo documento | Varios archivos por factura |
| Costo de IA por página | Igual | Igual con el modelo actual |
| Detalle que ve la IA | Tope de 1.568 unidades por página | El mismo tope con el modelo actual; mayor con modelos más nuevos |
| Facturas antiguas | Sin diferencias | Dos tipos de documento conviviendo |

La foto se mete **tal cual** dentro del PDF, sin perder calidad. Se probó con
una factura ficticia: la imagen dentro del PDF es idéntica a la original, el
archivo crece menos de 1 KB, se arma en menos de 3 milésimas de segundo y
funciona con dos páginas. No requiere instalar nada.

**Precisión.** Según la documentación, ambas vías le entregan a la IA el mismo
nivel de detalle con el modelo actual, así que no se espera una diferencia
importante. **No está medido.** Se puede comprobar con unas 10 fotos leídas por
las dos vías, por menos de US$0,20. Si la imagen directa resultara mejor, se
cambia una sola función y el documento se sigue guardando como PDF.

## 4. Mejoras automáticas de la foto

Todo ocurre en el teléfono, gratis y antes de subir.

| Mejora | Propuesta |
|---|---|
| Enderezar según la orientación del teléfono | Sí, automática |
| Reducir y comprimir | Sí, automática: 2.000 puntos de alto |
| Recortar el fondo | Sí, sugerido y con opción de quitarlo. **Es lo que más ayuda**: la factura ocupa más de la imagen |
| Aclarar sombras | Sí, como botón opcional |
| Avisar si está borrosa | Sí, solo como aviso. Hay que ajustarlo con fotos reales |
| Corregir la perspectiva (foto tomada de lado) | No por ahora: exige una pieza de 6 a 10 MB. Se evalúa si las fotos reales lo piden |

El recorte y el aclarado de la maqueta **funcionan de verdad**; el aviso de foto
borrosa está simulado. Si el recorte no reconoce la hoja, deja la foto completa.
Al prepararla también se elimina la ubicación GPS.

## 5. Rendimiento, espacio y costos

Medido con una foto ficticia de 12 megapíxeles y 3,5 MB:

| Tamaño final | Peso |
|---|---|
| 1.600 puntos | 291 KB |
| **2.000 puntos (propuesto)** | **490 KB** |
| 2.400 puntos | 649 KB |

- **Subida**: unas 7 veces menos datos que la foto original.
- **Espacio**: parecido al actual (los PDF locales promedian 647 KB). Con 300
  facturas de una página al mes serían unos 150 MB mensuales.
- **Servidor**: abrir una foto completa de 12 megapíxeles ocupó 50 MB de
  memoria durante 0,16 segundos en este computador. Falta revisar los límites
  del hosting.
- **IA**: unos US$0,005 por factura de una página; 300 al mes, cerca de US$1,5.
  Cada segunda lectura suma unos US$0,0035 y cada página extra también suma.
  Es un cálculo con los precios publicados, no un cobro medido.

## 6. Seguridad

- El servidor vuelve a comprobar todo: que sea realmente una imagen, su peso y
  sus dimensiones **antes** de abrirla, y la genera de nuevo para descartar
  cualquier contenido escondido.
- Límites propuestos: 15 MB por envío (igual que hoy), 25 megapíxeles por
  imagen y 5 páginas por factura.
- Permisos, negocios visibles y protección de formularios: los mismos de hoy.
- El temporal se borra al cancelar; la limpieza de 24 horas queda de respaldo.
- Un solo envío a la vez, con los botones bloqueados mientras se procesa.

## 7. Qué se modificaría

| Archivo | Cambio |
|---|---|
| `app/views/facturas/panel.php` | Ventana con las tres opciones, vista previa y columna «Documento» |
| `app/Controllers/FacturaIaController.php` | Recibir imágenes, cancelar y anotar «desde fotografía» en la auditoría |
| `lib/imagen_pdf.php` (nuevo) | Validar las imágenes y armar el PDF |
| `lib/factura_ia.php` | Indicar a la IA que puede ser una fotografía |
| `assets/factura-foto.js` y `.css` (nuevos) | Preparación de la foto y estilos propios, sin afectar otras páginas |
| `app/views/facturas/detalle.php` | Decir «documento» en vez de «PDF» |
| `scripts/prueba_factura_foto.php` (nuevo) | Pruebas con datos ficticios |
| Documentación | `CLAUDE.md`, `CAMBIOS.md`, `SEGURIDAD.md`, `PRUEBAS_MANUALES.md` |

No cambian la base de datos, `ver_pdf.php`, las duplicadas, los respaldos ni los
permisos. La columna **«PDF» pasaría a «Documento»**: a la vendedora le da lo
mismo el formato, y el botón «Ver» sigue igual.

## 8. Plan por etapas

| Etapa | Qué incluye | Cómo se da por buena |
|---|---|---|
| 1. Base | Imagen a PDF en el servidor, validaciones y corrección de los problemas del punto 1 | Pruebas automáticas; subir PDF sigue igual |
| 2. Subir imagen | Ventana de tres opciones, vista previa, girar, ampliar, recortar, aclarar y varias páginas | Recorrido completo en computador y celular |
| 3. Tomar fotografía | Cámara, repetir foto y aviso de foto borrosa | Prueba en un Android y un iPhone reales |
| 4. Prueba con facturas reales | Unas 10 facturas fotografiadas, comparando datos leídos y correctos | Precisión aceptada por el dueño. Tiene costo de IA: requiere autorización |
| 5. Publicación | Límites del hosting, respaldo y subida | Solo con autorización expresa |

La cámara solo se puede probar desde un celular que llegue al sistema. En la
etapa 3 se define cómo hacerlo sin tocar producción.

## 9. Decisiones pendientes

1. **Convertir la foto en PDF.** Recomendado: sí.
2. **Varias páginas por factura.** Recomendado: sí; el total suele venir en la
   última hoja.
3. **Columna «Documento».** Recomendado: sí.
4. **Prueba pagada con unas 10 fotos** (menos de US$0,20), en la etapa 4.
   Recomendado: sí.

## Aparte: el modelo de IA

> **Resuelto (2026-12-30):** el dueño eligió Haiku 5.5. Los costos de este documento son
> los de Haiku 4.5; los vigentes están en `web/CLAUDE.md`, «Facturas: modelo de IA».

El modelo que lee las facturas (Haiku 4.5) sigue activo, pero ya pasó la fecha
mínima que su fabricante garantizaba (15-10-2026). El retiro se avisa con al
menos 60 días. Su reemplazo, Haiku 5.5, cuesta la décima parte, pero se comporta
distinto y habría que probarlo. No forma parte de esta propuesta.

## Fuentes

- [Imágenes: formatos, límites y costo](https://platform.claude.com/docs/en/build-with-claude/vision)
- [Lectura de PDF](https://platform.claude.com/docs/en/build-with-claude/pdf-support)
- [Precios de la IA](https://platform.claude.com/docs/en/about-claude/pricing)
- [Retiro de modelos](https://platform.claude.com/docs/en/about-claude/model-deprecations)
- [Abrir la cámara desde una página](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Attributes/capture) y [compatibilidad](https://caniuse.com/html-media-capture)
- [Problema de conversión HEIC en iPhone, ya corregido](https://bugs.webkit.org/show_bug.cgi?id=303803)
