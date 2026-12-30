# Minimark

Sistema de gestión para almacenes de barrio en Chile. El repositorio contiene dos programas
independientes:

| Carpeta | Qué es | Documentación |
|---|---|---|
| `web/` | **Minimark web** (PHP + MySQL): caja y ventas, fiados, productos, inventario, facturas, gastos, ingresos, asistencia y reportes. Es el sistema principal. | [`web/CLAUDE.md`](web/CLAUDE.md) |
| `src/` | Organizador de facturas para Windows (Python). Funciona por separado: ya no envía datos a la web. | [`CLAUDE.md`](CLAUDE.md), [`INSTALAR.md`](INSTALAR.md) |

## Minimark web

Versión actual: `web/lib/version.php`. Sin frameworks ni compilación: PHP 8.1 o superior (8.4 en
producción), MySQL o MariaDB y Apache.

- Actualizar o instalar un servidor: [`web/docs/DESPLIEGUE.md`](web/docs/DESPLIEGUE.md)
- Instalar la caja en un PC: [`web/docs/INSTALAR_POS.md`](web/docs/INSTALAR_POS.md)
- Historial de versiones: [`web/docs/CAMBIOS.md`](web/docs/CAMBIOS.md)
- Seguridad: [`web/docs/SEGURIDAD.md`](web/docs/SEGURIDAD.md)
- Pruebas a mano: [`web/docs/PRUEBAS_MANUALES.md`](web/docs/PRUEBAS_MANUALES.md)

Para trabajar en local: XAMPP con `web/` publicada como `http://localhost/minimark/`, y
`web/config.php` creado a partir de `web/config.ejemplo.php`.

**Quien continúe el desarrollo** (incluida una sesión nueva de Claude) debe partir por
`web/CLAUDE.md`: reglas de trabajo, arquitectura, cómo publicar y pendientes conocidos.

Subir cambios a GitHub no actualiza el servidor: la publicación es manual.
