<?php
/**
 * Helpers de interfaz compartidos por las páginas del dashboard.
 */

/** Escapa texto para mostrarlo seguro dentro del HTML. */
function h($v): string
{
    return htmlspecialchars((string)($v ?? ''));
}

/** Íconos SVG (stroke con currentColor para que tomen el color del tema).
 *  $extra agrega clases CSS al <svg> (ej. para alternar dos íconos en un botón). */
function icono(string $nombre, string $extra = ''): string
{
    $svg = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V10"/><path d="M9 21v-6h6v6"/>',
        'facturas' => '<path d="M7 3h7l5 5v13a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
        'admin'    => '<path d="M3 6h18M3 12h18M3 18h18"/><circle cx="9" cy="6" r="2.4" fill="currentColor" stroke="none"/><circle cx="15" cy="12" r="2.4" fill="currentColor" stroke="none"/><circle cx="8" cy="18" r="2.4" fill="currentColor" stroke="none"/>',
        'negocios' => '<path d="M3 21h18"/><path d="M5 21V8l7-4 7 4v13"/><path d="M9 21v-6h6v6"/>',
        'usuarios' => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><path d="M16 5a3 3 0 0 1 0 6"/><path d="M18 20c0-2-1-3.5-2.5-4.3"/>',
        'salir'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'menu'     => '<path d="M3 12h18M3 6h18M3 18h18"/>',
        'flecha-izq' => '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
        'tienda'   => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4M2 7h20M22 7v3a2 2 0 0 1-2 2 2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 16 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 12 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 8 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 4 12a2 2 0 0 1-2-2V7"/>',
        'chevron'  => '<path d="M6 9l6 6 6-6"/>',
        'reloj'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'mi_asistencia' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'historial'=> '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
        'fiados'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18"/><path d="M7 15h4"/>',
        'basurero' => '<path d="M3 6h18"/><path d="M8 6V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/>',
        'lapiz'    => '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>',
        'documento'=> '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
        'ingresos' => '<circle cx="12" cy="12" r="9"/><path d="M12 6.5v11"/><path d="M14.6 9c-.5-.9-1.5-1.3-2.6-1.3-1.4 0-2.6.8-2.6 2 0 1.2 1.1 1.7 2.6 2.1 1.5.4 2.6.9 2.6 2.1 0 1.2-1.2 2-2.6 2-1.1 0-2.1-.4-2.6-1.3"/>',
        'gastos'   => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
        'categorias'=> '<path d="M3 6h18M3 12h18M3 18h18"/><circle cx="7" cy="6" r="1.6" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"/><circle cx="17" cy="18" r="1.6" fill="currentColor" stroke="none"/>',
        'precios'  => '<path d="M12 7c0-2.2 1.8-4 4-4 0 2.2-1.8 4-4 4z"/><path d="M12 7c-.6-1.7-2.2-2.8-4-2.8-2.4 0-4 1.9-4 4.3 0 3.6 4 8.5 8 10.5 4-2 8-6.9 8-10.5 0-1.3-.5-2.4-1.3-3.1"/>',
        'herramientas' => '<path d="M3 7h18v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7z"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M3 12h18"/><path d="M10 12v2h4v-2"/>',
        'calculadora' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 11h.01M12 11h.01M16 11h.01M8 15h.01M12 15h.01M16 15h.01M8 18h4"/>',
        'etiqueta'  => '<path d="M20.6 13.4l-7.2 7.2a2 2 0 0 1-2.8 0l-6.2-6.2a2 2 0 0 1-.6-1.4V5a2 2 0 0 1 2-2h7.2a2 2 0 0 1 1.4.6l6.2 6.2a2 2 0 0 1 0 2.8z"/><circle cx="8.5" cy="8.5" r="1.5"/>',
        'telefono'  => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6 19.8 19.8 0 0 1-3.1-8.7A2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.6a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.4-1.1a2 2 0 0 1 2.1-.5c.8.3 1.7.5 2.6.6a2 2 0 0 1 1.7 2z"/>',
        'ubicacion' => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/>',
        'correo'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'oferta'    => '<path d="M19 5L5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
        'inventario'=> '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 3v18"/>',
        'productos' => '<path d="M21 16V8a2 2 0 0 0-1-1.7l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.7l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7l8.7 5 8.7-5"/><path d="M12 22V12"/>',
        'estrella'  => '<path d="M12 2.5l2.9 6 6.6.8-4.8 4.6 1.2 6.6L12 17.3 6.1 20.5l1.2-6.6-4.8-4.6 6.6-.8z"/>',
        'lupa'      => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'codigo-barras' => '<path d="M3 5v14M6 5v14M9.5 5v14M13 5v14M16 5v14M18 5v14M21 5v14"/>',
        'ventas'    => '<circle cx="9" cy="20" r="1.6" fill="currentColor" stroke="none"/><circle cx="18" cy="20" r="1.6" fill="currentColor" stroke="none"/><path d="M2 3h3l2.7 12.4a1.5 1.5 0 0 0 1.5 1.1h8.4a1.5 1.5 0 0 0 1.5-1.2L21 8H6"/>',
        'caja'      => '<path d="M3 9l1.5-4.5A1.5 1.5 0 0 1 6 3.5h12a1.5 1.5 0 0 1 1.5 1L21 9"/><rect x="3" y="9" width="18" height="11" rx="1.5"/><path d="M9 13h6"/>',
        'subir'     => '<path d="M12 16V4"/><path d="M6 10l6-6 6 6"/><path d="M4 20h16"/>',
        'bajar'     => '<path d="M12 4v12"/><path d="M6 10l6 6 6-6"/><path d="M4 20h16"/>',
        'activar'   => '<path d="M12 2v6"/><path d="M18.4 6.6a9 9 0 1 1-12.8 0"/>',
        'comparar'  => '<circle cx="9" cy="12" r="6.5"/><circle cx="15" cy="12" r="6.5"/>',
        'proveedores' => '<rect x="1" y="7" width="13" height="10" rx="1"/><path d="M14 10h4l3 3v4h-3"/>'
            . '<circle cx="6" cy="19" r="1.6" fill="currentColor" stroke="none"/>'
            . '<circle cx="17" cy="19" r="1.6" fill="currentColor" stroke="none"/>',
        'compras'   => '<path d="M6 7h12l-1 13a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
        'avisos'    => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'efectivo'  => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M6 10h.01M18 14h.01"/>',
        'tarjeta'   => '<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M6 15h4"/>',
        'transferencia' => '<path d="M7 7h12l-3-3"/><path d="M19 7v3"/><path d="M17 17H5l3 3"/><path d="M5 17v-3"/>',
        'mixto'     => '<rect x="3" y="3" width="12" height="12" rx="2"/><path d="M9 9h12v12H9z"/>',
        'candado'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'quesos'    => '<path d="M3 18L12 5l9 13z"/><circle cx="12" cy="14.3" r="1.1" fill="currentColor" stroke="none"/>'
            . '<circle cx="8.7" cy="16.3" r="1" fill="currentColor" stroke="none"/>'
            . '<circle cx="15.3" cy="16.3" r="1" fill="currentColor" stroke="none"/>',
        'sin-codigo' => '<path d="M3 5v14M6 5v14M9.5 5v14M13 5v14M16 5v14M18 5v14M21 5v14"/><path d="M2 21L22 3"/>',
        'tema' => '<path d="M12 3a9 9 0 1 0 0 18c1.3 0 2-.9 2-2a2 2 0 0 1 2-2h1a4 4 0 0 0 4-4 9 9 0 0 0-9-10z"/>'
            . '<circle cx="7.5" cy="10.5" r="1.1" fill="currentColor" stroke="none"/>'
            . '<circle cx="11" cy="7.3" r="1.1" fill="currentColor" stroke="none"/>'
            . '<circle cx="15.2" cy="8.5" r="1.1" fill="currentColor" stroke="none"/>',
        // Reposición de productos entre sucursales: dos cajas enlazadas por
        // flechas en sentido contrario (va y vuelve entre los dos negocios).
        'reposicion' => '<rect x="2" y="2.5" width="4" height="4" rx="0.8" fill="currentColor" stroke="none"/>'
            . '<rect x="18" y="17.5" width="4" height="4" rx="0.8" fill="currentColor" stroke="none"/>'
            . '<path d="M6 7h12"/><path d="M14 4l4 3-4 3"/>'
            . '<path d="M18 17H6"/><path d="M10 20l-4-3 4-3"/>',
        // Inteligencia artificial: destello/sparkle con dos acentos.
        'ia' => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3z"/>'
            . '<circle cx="19" cy="5" r="1" fill="currentColor" stroke="none"/>'
            . '<circle cx="5" cy="18" r="1" fill="currentColor" stroke="none"/>',
        // Respaldos de seguridad: escudo con un check adentro.
        'escudo' => '<path d="M12 2l7 3v6c0 5-3.5 8.5-7 10-3.5-1.5-7-5-7-10V5l7-3z"/>'
            . '<path d="M9 11.5l2 2 4-4.5"/>',
        // Clave de API: llave clásica (cabeza + dientes).
        'llave' => '<circle cx="7.5" cy="15.5" r="4.5"/>'
            . '<path d="M10.6 12.4L21 2"/><path d="M15.5 7.5l3 3"/><path d="M18 5l3 3"/>',
        // Configuración: engranaje clásico (círculo central + 6 dientes).
        'configuracion' => '<circle cx="12" cy="12" r="3"/>'
            . '<path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        // Récords personales / reconocimientos del Home de vendedoras (Fase 3,
        // ver web/CLAUDE.md): copa de trofeo clásica.
        'trofeo' => '<path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0z"/>'
            . '<path d="M17 5h3a2 2 0 0 1-2 4h-1"/><path d="M7 5H4a2 2 0 0 0 2 4h1"/>',
        // Meta mensual del Home de vendedoras (Fase 4, ver web/CLAUDE.md): blanco de tiro.
        'meta' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5.5"/><circle cx="12" cy="12" r="2"/>',
        // Botón de escanear con cámara en Caja Express/celular (2026-12-19): cámara
        // clásica. Por ahora es solo visual (ver web/CLAUDE.md, rediseño POS celular).
        'camara' => '<path d="M4 8h3l1.5-2h7L17 8h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.5" r="3.5"/>',
        // Subir y preparar las imágenes de una factura (2026-12-30).
        'imagen'   => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="10" r="1.6"/><path d="M4 17l5-4 3 2.5 4-4.5 4 4"/>',
        'girar'    => '<path d="M20 11a8 8 0 1 0-2.3 6"/><path d="M20 5v6h-6"/>',
        'recortar' => '<path d="M7 2v15h15M2 7h15v15"/>',
        'aclarar'  => '<circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M19 5l-2 2M7 17l-2 2"/>',
        // Signo "+": botón "Agregar producto" de Caja Express en celular (2026-12-19).
        'agregar' => '<path d="M12 5v14M5 12h14"/>',
        // Flecha "Volver" del encabezado móvil de la ficha de cliente (Fiados, 2026-12-22).
        'volver' => '<path d="M19 12H5"/><path d="M12 19l-7-7 7-7"/>',
        // "Compartir saldo" (Fiados, 2026-12-22).
        'compartir' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>'
            . '<path d="M8.59 13.51l6.83 3.98"/><path d="M15.41 6.51l-6.82 3.98"/>',
        // Código de barras: modal "Modificar producto" (Productos, 2026-12-22).
        'codigo_barras' => '<path d="M4 5v14M8 5v14M11 5v14M15 5v14M19 5v14"/>',
        // "Cierre mensual" del menú Asistencia (2026-12-24): calendario con un
        // visto bueno, para no confundirse con el engranaje de "Configuración"
        // que queda justo debajo en el mismo menú (antes usaba ese mismo ícono).
        'cierre_mensual' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>'
            . '<path d="m9 16 2 2 4-4"/>',
        // "Usar otra cuenta" del selector de perfiles del login (2026-12-25):
        // una persona + un "+" -- mismo lenguaje que 'agregar'.
        'usuario_agregar' => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h1.5"/>'
            . '<path d="M19 8v6M16 11h6"/>',
        // Reportes y sugerencias (2026-12-30): globo con aviso, y ampolleta para una sugerencia.
        'reportes' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M12 7v3"/><path d="M12 13.5h.01"/>',
        'idea' => '<path d="M15 14c.2-1 .7-1.7 1.5-2.5A5.4 5.4 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .2 2.2 1.5 3.5.7.7 1.3 1.5 1.5 2.5"/><path d="M9 18h6"/><path d="M10 22h4"/>',
        // Advertencia (triángulo con exclamación), 2026-12-28: confirmaciones
        // que piden pensarlo dos veces sin ser plenamente destructivas (ej.
        // cancelar un cobro con tarjeta en curso, ver pos/index.php) -- mismo
        // trazo que el ícono "sin_confirmacion" ya usado ahí mismo en JS.
        'alerta' => '<path d="M12 3.5l9.5 16.5H2.5L12 3.5z"/><path d="M12 9.5v4"/>'
            . '<circle cx="12" cy="17" r="0.9" fill="currentColor" stroke="none"/>',
    ];
    $d = $svg[$nombre] ?? '';
    $clase = 'ic' . ($extra !== '' ? ' ' . $extra : '');
    return '<svg class="' . $clase . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
         . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
         . $d . '</svg>';
}

/**
 * ¿Tiene este usuario, ahora mismo, una caja abierta bajo su
 * responsabilidad o una jornada de asistencia activa? Integración
 * Caja <-> Asistencia <-> Cierre de sesión: la usan el aviso al hacer clic
 * en "Cerrar sesión" (más abajo en este archivo), el aviso `beforeunload`
 * de todo el panel (`cabecera_dashboard()`, acá mismo) y de `pos.php`
 * (arma su propio `<head>` aparte, ver ese archivo), y
 * `AuthController::logout()` -- la misma validación, del lado del
 * servidor, para que no baste con saltarse el aviso del navegador. Nunca
 * cierra nada sola, solo informa.
 */
function estado_pendiente_salida(array $usuario): array
{
    $caja = \App\Models\CajaSesion::abiertaDe((int)$usuario['id']);
    $trabajador = \App\Models\Trabajador::porUsuarioId((int)$usuario['id']);
    $jornada = ($trabajador && (bool)$trabajador['activo'])
        ? \App\Models\Trabajador::jornadaAbiertaDe((int)$trabajador['id'])
        : null;
    return [
        'caja_abierta'   => $caja !== null,
        'caja_info'      => $caja ? (($caja['caja'] ?: 'Caja') . ' - ' . $caja['negocio_nombre']) : null,
        'jornada_activa' => $jornada !== null,
    ];
}

/**
 * Abre el layout completo: documento HTML + franjas + header oscuro + sidebar +
 * área de contenido. Cada página solo agrega su <div class="contenido">…</div>.
 */
function cabecera_dashboard(array $usuario, string $activo = 'facturas', string $titulo = 'Minimark', ?string $temaPos = null): void
{
    $estadoSalida = estado_pendiente_salida($usuario);
    $esAdmin = ($usuario['rol'] ?? '') === 'admin';
    $nombre = htmlspecialchars($usuario['nombre'] ?? '');
    $rol = htmlspecialchars(nombre_rol($usuario['rol'] ?? ''));
    // Avatar + color propios (2026-12-25): $usuario (ver usuario_actual()) solo
    // trae id/nombre/rol -- se completa acá con una consulta liviana propia,
    // sin tocar esa estructura (la usan ~37 Controladores). Mismo criterio
    // que el indicador de asistencia de más abajo.
    $perfilAvatar = \App\Core\Database::uno('SELECT email, color, avatar FROM usuarios WHERE id = ?', [(int)$usuario['id']]) ?: [];
    $miColor = $perfilAvatar['color'] ?: '#1565c0';
    $miAvatar = $perfilAvatar['avatar'] ?? null;
    ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($titulo) ?> · Minimark</title>
    <?php /* La fecha del archivo en la URL fuerza al navegador a recargar el CSS
             apenas cambia (evita tener que hacer Ctrl+F5 tras cada ajuste). */
       $cssV = @filemtime(__DIR__ . '/../assets/estilo.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/estilo.css?v=<?= $cssV ?>">
    <?php if ($temaPos !== null):
        // Temas visuales: SOLO caja.php pasa $temaPos (pos.php arma su propio
        // <head> aparte) — ninguna pantalla de administración lo pasa, así
        // que ni el atributo de abajo ni esta hoja de estilos llegan nunca
        // ahí. Ver web/CLAUDE.md, sección "Temas visuales del POS".
        $temaCssV = @filemtime(__DIR__ . '/../assets/pos-temas.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/pos-temas.css?v=<?= $temaCssV ?>">
    <?php endif; ?>
</head>
<body<?= $temaPos !== null ? ' data-tema="' . htmlspecialchars($temaPos) . '"' : '' ?>>
    <?php
    // Integración Caja <-> Asistencia <-> Cierre de sesión: aviso de salida
    // (beforeunload) en TODO el panel mientras haya una caja abierta o una
    // jornada activa -- pos.php arma su propio <head> aparte y repite este
    // mismo bloque (ver ese archivo), con $estadoSalida calculado arriba en
    // cabecera_dashboard(). El aviso al hacer clic en "Cerrar sesión" (más
    // abajo, junto al sidebar) lee esta misma variable global.
    $jsAvisoV = @filemtime(__DIR__ . '/../assets/aviso_salida.js') ?: time();
    ?>
    <script>window.AVISO_SALIDA = <?= json_encode($estadoSalida) ?>;</script>
    <script src="assets/aviso_salida.js?v=<?= $jsAvisoV ?>"></script>
    <?php
    // Perfiles recordados (2026-12-25): sincroniza SIEMPRE nombre/avatar/color
    // del usuario actual contra localStorage si ya estaba recordado (no
    // agrega una cuenta nueva sola), y -- solo si viene de un login recién
    // hecho con el casillero marcado (Session::flash, un solo uso) -- la
    // agrega/actualiza de verdad. Ver assets/cuentas-recordadas.js.
    $jsCuentasV = @filemtime(__DIR__ . '/../assets/cuentas-recordadas.js') ?: time();
    $flashPerfil = \App\Core\Session::flash('recordar_perfil');
    ?>
    <script src="assets/cuentas-recordadas.js?v=<?= $jsCuentasV ?>"></script>
    <script>
      window.MMCuentas.sincronizar({
        id: <?= (int)$usuario['id'] ?>,
        email: <?= json_encode($perfilAvatar['email'] ?? '') ?>,
        nombre: <?= json_encode($usuario['nombre'] ?? '') ?>,
        avatar: <?= json_encode($miAvatar) ?>,
        color: <?= json_encode($miColor) ?>
      });
      <?php if ($flashPerfil): ?>
      window.MMCuentas.guardar(<?= $flashPerfil ?>);
      <?php endif; ?>
    </script>
    <?php
    // Fase 6A: notificaciones/contadores de Reposición en TODO el panel, vía
    // este layout compartido (no solo pos.php/reposicion.php). Agregado por
    // defecto (sin negocio_id: suma todos los negocios visibles) — una
    // página como reposicion.php, que sí tiene un negocio concreto elegido,
    // sobreescribe negocioId más abajo en su propio contenido, ANTES de que
    // el motor arranque (se dispara en DOMContentLoaded, al final de la
    // página — ver assets/reposicion_notificaciones.js). Nunca se carga
    // dentro del iframe embebido del POS: esa vista no pasa por acá.
    if (puede($usuario, 'reposicion')):
        $jsRepoV = @filemtime(__DIR__ . '/../assets/reposicion_notificaciones.js') ?: time();
        ?>
    <script>
      window.REPO_NOTIF = {
        usuarioId: <?= (int)$usuario['id'] ?>,
        csrfToken: <?= json_encode(\App\Core\Session::tokenCsrf()) ?>,
        negocioId: null,
        ultimoEventoId: <?= (int)\App\Models\Reposicion::maxEventoId() ?>
      };
    </script>
    <script src="assets/reposicion_notificaciones.js?v=<?= $jsRepoV ?>"></script>
    <?php endif; ?>
    <?php
    $item = function (string $id, string $txt, string $href) use ($activo) {
        $cls = 'nav-item' . ($activo === $id ? ' activo' : '');
        return "<a class=\"$cls\" href=\"$href\" title=\"$txt\">"
             . icono($id) . "<span class=\"txt\">$txt</span></a>";
    };
    $sub = function (string $id, string $txt, string $href, ?string $icono = null) use ($activo) {
        $cls = 'subnav-item' . ($activo === $id ? ' activo' : '');
        $ic = $icono ? icono($icono) : '';
        return "<a class=\"$cls\" href=\"$href\">$ic<span class=\"txt\">$txt</span></a>";
    };
    $asistenciaIds = ['mi_asistencia', 'trabajadores', 'asistencia_planilla', 'asistencia_correcciones', 'asistencia_reportes', 'asistencia_cierre'];
    $adminAbierto = in_array($activo, array_merge(['negocios', 'usuarios', 'avisos', 'configuracion'], $asistenciaIds), true);
    $asistenciaAbierto = in_array($activo, $asistenciaIds, true);
    $productosAbierto = in_array($activo, ['productos', 'proveedores', 'compras', 'inventario', 'reposicion'], true);

    // Menú de vendedora (2026-12-17): mismo criterio que ya usaba el ítem
    // "Asistencia" independiente de más abajo -- es, en la práctica, la
    // única combinación de permisos que da hoy (admin tiene 'asistencia',
    // representante no tiene 'mi_asistencia' y además usa su propio layout
    // aparte, portal_proveedor/index.php, que ni pasa por acá). Reordena
    // "Herramientas" al final (después de "Asistencia") SOLO para esta
    // condición -- el menú de administrador no se toca. Ver web/CLAUDE.md.
    $menuVendedor = puede($usuario, 'mi_asistencia') && !puede($usuario, 'asistencia');

    // Indicador de asistencia en el pie del menú (solo para $menuVendedor):
    // mismas dos consultas puntuales que ya hace CajaController::index()
    // para el mismo dato (Trabajador::porUsuarioId()+jornadaAbiertaDe()) --
    // nunca se calculan para admin/representante. Se actualiza solo en la
    // próxima carga de este layout (cualquier navegación, o la recarga
    // automática que ya dispara asistencia_marcar.php al marcar desde el
    // POS o desde Mi Asistencia) -- a propósito SIN polling, para no
    // agregar consultas periódicas.
    $asistJornadaAbierta = null;
    if ($menuVendedor) {
        $asistTrabajador = \App\Models\Trabajador::porUsuarioId((int)$usuario['id']);
        $asistJornadaAbierta = $asistTrabajador ? \App\Models\Trabajador::jornadaAbiertaDe((int)$asistTrabajador['id']) : null;
    }
    $asisTituloPunto = $asistJornadaAbierta ? 'Asistencia activa' : 'Asistencia inactiva';
    $asisClasePunto  = 'punto-venta ' . ($asistJornadaAbierta ? 'punto-venta-verde' : 'punto-venta-gris');
    ?>
    <!-- Barras superiores (franja verde + header oscuro), como en el escritorio -->
    <div class="franja"></div>
    <header class="topbar">
      <button class="hamburguesa" id="btnMovil" aria-label="Abrir menú">
        <?= icono('menu') ?>
      </button>
      <h1>Minimark<span class="topbar-sub">Plataforma de gestión</span></h1>
      <div class="topbar-reloj" aria-label="Fecha y hora actual">
        <?= icono('reloj') ?>
        <span class="reloj-fecha" id="relojFecha"></span>
        <span class="reloj-hora" id="relojHora"></span>
      </div>
    </header>

    <div class="app" id="app">
    <script>
      // El modo "colapsado" (íconos sin texto) es solo de escritorio; en móvil
      // el menú es un overlay de ancho completo, así que ahí no se aplica.
      if (localStorage.getItem('sidebar') === 'colapsado'
          && !window.matchMedia('(max-width: 768px)').matches)
        document.getElementById('app').classList.add('colapsado');
    </script>
      <aside class="sidebar">
        <div class="sidebar-top">
          <button class="toggle" id="btnToggle" aria-label="Contraer o cerrar el menú">
            <?= icono('menu', 'ic-menu') ?>
            <?= icono('flecha-izq', 'ic-cerrar') ?>
          </button>
        </div>
        <nav class="nav">
          <?= $item('home', 'Home', 'home.php') ?>
          <?php if (puede($usuario, 'ventas')): ?><?= $item('ventas', 'Ventas', 'pos.php') ?><?php endif; ?>
          <?php if (puede($usuario, 'productos') || puede($usuario, 'usuarios') || puede($usuario, 'reposicion')): ?>
            <div class="nav-grupo <?= $productosAbierto ? 'abierto' : '' ?>" id="grupoProductos">
              <button class="nav-item grupo-toggle" id="btnProductos" type="button" title="Productos">
                <?= icono('productos') ?>
                <span class="txt">Productos</span>
                <span class="chevron"><?= icono('chevron') ?></span>
              </button>
              <div class="subnav">
                <?php if (puede($usuario, 'productos')): ?><?= $sub('productos', 'Catálogo', 'productos.php', 'productos') ?><?php endif; ?>
                <?php if (puede($usuario, 'usuarios')): ?><?= $sub('proveedores', 'Proveedores', 'proveedores.php', 'proveedores') ?><?php endif; ?>
                <?php /* Compras: oculto temporalmente (módulo aún no terminado); código y
                         rutas intactos, solo no aparece en el menú. */ ?>
                <?php if (false && puede($usuario, 'productos')): ?><?= $sub('compras', 'Compras', 'compras.php', 'compras') ?><?php endif; ?>
                <?php if (puede($usuario, 'productos')): ?><?= $sub('inventario', 'Inventario', 'inventario.php', 'inventario') ?><?php endif; ?>
                <?php if (puede($usuario, 'reposicion')): ?>
                  <a class="subnav-item<?= $activo === 'reposicion' ? ' activo' : '' ?>" href="reposicion.php">
                    <?= icono('reposicion') ?><span class="txt">Solicitar</span><span class="badge-contador" data-contador="general" hidden></span>
                  </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>
          <?php if (puede($usuario, 'ingresos')): ?><?= $item('ingresos', 'Ingresos', 'ingresos.php') ?><?php endif; ?>
          <?php if (puede($usuario, 'facturas')): ?><?= $item('facturas', 'Facturas', 'panel_facturas.php') ?><?php endif; ?>
          <?php if (puede($usuario, 'gastos') || puede($usuario, 'gastos_propios')): ?><?= $item('gastos', 'Gastos', 'gastos.php') ?>
          <?php endif; ?>
          <?php if (puede($usuario, 'fiados')): ?><?= $item('fiados', 'Fiados', 'fiados.php') ?><?php endif; ?>
          <?php /* Para $menuVendedor, "Herramientas" se mueve al final (ver más
                   abajo, después del ítem "Asistencia") -- el permiso y el
                   enlace son exactamente los mismos, solo cambia dónde se
                   imprime. Para cualquier otra cuenta (admin), sigue acá. */ ?>
          <?php if (puede($usuario, 'herramientas') && !$menuVendedor): ?><?= $item('herramientas', 'Herramientas', 'herramientas.php') ?><?php endif; ?>
          <?php if (puede($usuario, 'negocios') || puede($usuario, 'usuarios') || puede($usuario, 'avisos') || puede($usuario, 'configuracion') || puede($usuario, 'asistencia')): ?>
            <div class="nav-grupo <?= $adminAbierto ? 'abierto' : '' ?>" id="grupoAdmin">
              <button class="nav-item grupo-toggle" id="btnAdmin" type="button" title="Administración">
                <?= icono('admin') ?>
                <span class="txt">Administración</span>
                <span class="chevron"><?= icono('chevron') ?></span>
              </button>
              <div class="subnav">
                <?php if (puede($usuario, 'negocios')): ?><?= $sub('negocios', 'Negocios', 'negocios.php', 'negocios') ?><?php endif; ?>
                <?php if (puede($usuario, 'usuarios')): ?><?= $sub('usuarios', 'Usuarios', 'usuarios.php', 'usuarios') ?><?php endif; ?>
                <?php if (puede($usuario, 'avisos')): ?><?= $sub('avisos', 'Avisos', 'avisos.php', 'avisos') ?><?php endif; ?>
                <?php
                // Orden del menú Administración (2026-12-17, pedido del dueño):
                // Negocios, Usuarios, Avisos, Asistencia, Configuración -- "Asistencia"
                // se movió justo encima de "Configuración" (antes iba entre "Usuarios"
                // y "Avisos"). Mismos íconos/submenús/permisos de siempre, solo cambió
                // el orden en que se imprimen estos bloques.
                ?>
                <?php if (puede($usuario, 'asistencia')): ?>
                  <div class="nav-grupo subnav-grupo <?= $asistenciaAbierto ? 'abierto' : '' ?>" id="grupoAsistencia">
                    <button class="subnav-item grupo-toggle" id="btnAsistencia" type="button" title="Asistencia">
                      <?= icono('reloj') ?><span class="txt">Asistencia</span><span class="chevron"><?= icono('chevron') ?></span>
                    </button>
                    <div class="subnav subnav-anidado">
                      <?= $sub('mi_asistencia', 'Mi asistencia', 'mi_asistencia.php', 'candado') ?>
                      <?= $sub('trabajadores', 'Trabajadores', 'trabajadores.php', 'usuarios') ?>
                      <?= $sub('asistencia_planilla', 'Planilla', 'asistencia_planilla.php', 'inventario') ?>
                      <?= $sub('asistencia_correcciones', 'Correcciones', 'asistencia_correcciones.php', 'lapiz') ?>
                      <?= $sub('asistencia_reportes', 'Reportes', 'asistencia_reportes.php', 'historial') ?>
                      <?= $sub('asistencia_cierre', 'Cierre mensual', 'asistencia_cierre.php', 'cierre_mensual') ?>
                    </div>
                  </div>
                <?php endif; ?>
                <?php if (puede($usuario, 'configuracion')):
                    // Contador de "Ventas por revisar" (Auditoría,
                    // 2026-12-20): se calcula una vez acá, al renderizar el
                    // menú -- sin sondeos periódicos, a propósito (ver
                    // web/CLAUDE.md). Solo se consulta para quien ve este
                    // ítem (admin).
                    $pendRev = \App\Models\VentaRevision::contarPendientes();
                ?>
                    <a class="subnav-item<?= $activo === 'configuracion' ? ' activo' : '' ?>" href="configuracion.php">
                        <?= icono('configuracion') ?><span class="txt">Configuración</span>
                        <?php if ($pendRev > 0): ?><span class="badge-contador" title="Ventas por revisar"><?= $pendRev ?></span><?php endif; ?>
                    </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>
          <?php
          // Reportes y sugerencias (solo admin): fuera de los grupos para que el
          // contador de pendientes se vea sin desplegar nada.
          if (puede($usuario, 'reportes')):
              $pendRep = \App\Models\Reporte::contarPendientes(); ?>
            <a class="nav-item<?= $activo === 'reportes' ? ' activo' : '' ?>" href="reportes.php" title="Reportes y sugerencias">
                <?= icono('reportes') ?><span class="txt">Reportes y sugerencias</span>
                <?php if ($pendRep > 0): ?><span class="badge-contador" title="Reportes pendientes"><?= $pendRep ?></span><?php endif; ?>
            </a>
          <?php endif;
          // Asistencia para quien no tiene el permiso completo 'asistencia'
          // (hoy, en la práctica, la vendedora -- $menuVendedor): ítem
          // independiente al final del menú -- ya no anidado dentro de
          // Administración (ese grupo ni siquiera se le muestra).
          // mi_asistencia.php concentra ahí mismo "Mi asistencia" +
          // "Reportes" + "Solicitar corrección" en una sola página
          // (MiAsistenciaController) -- ver ese archivo. "Herramientas" se
          // reimprime acá abajo (2026-12-17, mismo ítem/permiso/ícono de
          // siempre, ver más arriba) para quedar al final del menú solo
          // para esta cuenta -- ver web/CLAUDE.md.
          ?>
          <?php if ($menuVendedor): ?>
            <?= $item('mi_asistencia', 'Asistencia', 'mi_asistencia.php') ?>
            <?php if (puede($usuario, 'herramientas')): ?><?= $item('herramientas', 'Herramientas', 'herramientas.php') ?><?php endif; ?>
          <?php endif; ?>
        </nav>
        <div class="sidebar-bottom">
          <div class="usuario-mini" title="<?= $nombre ?>">
            <button type="button" class="avatar avatar-btn" id="btnCambiarAvatar"
                    style="background:<?= h(avatar_fondo($miAvatar, $miColor)) ?>"
                    title="Cambiar avatar" aria-label="Cambiar avatar">
              <?= avatar_contenido($nombre, $miAvatar) ?>
              <?php if ($menuVendedor): ?>
                <!-- Mismo dato que el punto de al lado del nombre (ver abajo) --
                     este solo se ve con el menú plegado en escritorio (CSS). -->
                <span class="<?= $asisClasePunto ?> avatar-punto" title="<?= $asisTituloPunto ?>"></span>
              <?php endif; ?>
            </button>
            <span class="txt">
              <span class="u-nombre-fila">
                <span class="u-nombre"><?= $nombre ?></span>
                <?php if ($menuVendedor): ?>
                  <span class="<?= $asisClasePunto ?>" title="<?= $asisTituloPunto ?>"></span>
                <?php endif; ?>
              </span>
              <span class="u-rol"><?= $rol ?></span>
            </span>
          </div>
          <a class="nav-item salir" href="logout.php" id="btnCerrarSesion" title="Cerrar sesión">
            <?= icono('salir') ?><span class="txt">Cerrar sesión</span>
          </a>
        </div>
      </aside>
      <div class="backdrop" id="backdrop"></div>
      <!-- Confirmación de cierre de sesión (y aviso de operaciones pendientes: en
           el POS, o -- Integración Caja <-> Asistencia -- una caja abierta o una
           jornada activa, ver estado_pendiente_salida() más arriba): mismo
           lenguaje visual que los modales de confirmación de Caja. -->
      <div class="modal-fondo" id="logoutFondo" hidden></div>
      <section class="modal-confirmar" id="logoutAviso" hidden aria-label="Operaciones pendientes">
        <div class="modal-confirmar-icono rojo"><?= icono('caja') ?></div>
        <h2>Tienes operaciones pendientes</h2>
        <p class="modal-confirmar-ayuda" id="logoutAvisoTexto"></p>
        <div class="modal-confirmar-btns">
          <button type="button" class="btn gris" id="logoutBtnIrCaja" hidden>Ir a Caja</button>
          <button type="button" class="btn" id="logoutBtnEntendido">Entendido</button>
        </div>
      </section>
      <section class="modal-confirmar" id="logoutConfirmar" hidden aria-label="Confirmar cierre de sesión">
        <div class="modal-confirmar-icono rojo"><?= icono('salir') ?></div>
        <h2>Cerrar sesión</h2>
        <p class="modal-confirmar-ayuda">¿Estás seguro de que deseas cerrar sesión?</p>
        <div class="modal-confirmar-btns">
          <button type="button" class="btn peligro" id="logoutBtnOk">Cerrar sesión</button>
          <button type="button" class="btn gris" id="logoutBtnCancelar">Cancelar</button>
        </div>
      </section>
      <!-- Elegir avatar (2026-12-25): clic en el círculo del pie del menú.
           Guarda altiro al elegir una opción (sin botón "Guardar" aparte) --
           ver perfil_avatar.php / App\Controllers\PerfilController::avatar(). -->
      <div class="modal-fondo" id="avatarFondo" hidden></div>
      <section class="modal-confirmar modal-confirmar-ancho" id="avatarModal" hidden aria-label="Elegir avatar">
        <h2>Elegir avatar</h2>
        <p class="modal-confirmar-ayuda">Elige una imagen, o vuelve a usar tu inicial.</p>
        <?= campo_csrf() ?>
        <div class="avatar-galeria">
          <button type="button" class="avatar-opcion avatar-opcion-inicial<?= $miAvatar === null ? ' activo' : '' ?>"
                  data-avatar="" style="background:<?= h($miColor) ?>" title="Usar mi inicial">
            <?= h(strtoupper(substr($nombre, 0, 1) ?: 'U')) ?>
          </button>
          <?php foreach (avatares_disponibles() as $clave => $etiqueta): ?>
            <button type="button" class="avatar-opcion<?= $miAvatar === $clave ? ' activo' : '' ?>"
                    data-avatar="<?= h($clave) ?>" style="background:<?= h(color_mas_claro($miColor, 0.82)) ?>"
                    title="<?= h($etiqueta) ?>">
              <img src="assets/avatares/<?= h($clave) ?>.svg" alt="<?= h($etiqueta) ?>" loading="lazy">
            </button>
          <?php endforeach; ?>
        </div>
        <p class="avatar-error" id="avatarError" hidden></p>
        <div class="modal-confirmar-btns">
          <button type="button" class="btn gris" id="avatarCerrar">Cerrar</button>
        </div>
      </section>
      <div class="main">
        <div class="main-scroll">
    <?php
}

/** Cierra el layout + footer (franja azul) + script de interacción. */
function pie_dashboard(): void
{
    ?>
        </div><!-- .main-scroll -->
        <div class="footer-texto">Minimark · Plataforma de gestión</div>
      </div><!-- .main -->
    </div><!-- .app -->
    <div class="franja-azul"></div>
    <script>
      (function () {
        var app = document.getElementById('app');
        var t = document.getElementById('btnToggle');
        var m = document.getElementById('btnMovil');
        var b = document.getElementById('backdrop');
        var esMovil = function () { return window.matchMedia('(max-width: 768px)').matches; };
        if (t) t.addEventListener('click', function () {
          // En móvil este botón CIERRA el menú; en escritorio lo colapsa.
          if (esMovil()) { app.classList.remove('movil-abierto'); return; }
          app.classList.toggle('colapsado');
          localStorage.setItem('sidebar',
            app.classList.contains('colapsado') ? 'colapsado' : 'expandido');
        });
        if (m) m.addEventListener('click', function () {
          app.classList.toggle('movil-abierto');
        });
        if (b) b.addEventListener('click', function () {
          app.classList.remove('movil-abierto');
        });
        // El modo colapsado no aplica en móvil: lo quitamos al pasar a móvil y
        // lo restauramos en escritorio según lo guardado.
        window.addEventListener('resize', function () {
          if (esMovil()) app.classList.remove('colapsado');
          else if (localStorage.getItem('sidebar') === 'colapsado') app.classList.add('colapsado');
        });
        // Cada grupo desplegable (Administración, Productos...) se abre/cierra
        // igual, sin depender de un id fijo por grupo (así se puede agregar
        // uno nuevo sin tocar este script).
        document.querySelectorAll('.grupo-toggle').forEach(function (btn) {
          var grupo = btn.closest('.nav-grupo');
          btn.addEventListener('click', function () {
            // Si el sidebar esta colapsado, primero lo expandimos
            if (app.classList.contains('colapsado')) {
              app.classList.remove('colapsado');
              localStorage.setItem('sidebar', 'expandido');
              grupo.classList.add('abierto');
            } else {
              grupo.classList.toggle('abierto');
            }
          });
        });
      })();

      // Elegir avatar (2026-12-25): clic en el círculo del pie del menú abre
      // la galería; clic en una opción guarda altiro (fetch a
      // perfil_avatar.php) y refleja el cambio en el propio círculo sin
      // recargar la página.
      (function () {
        var btn = document.getElementById('btnCambiarAvatar');
        var fondo = document.getElementById('avatarFondo');
        var modal = document.getElementById('avatarModal');
        var cerrar = document.getElementById('avatarCerrar');
        var error = document.getElementById('avatarError');
        if (!btn || !fondo || !modal) return;
        var token = modal.querySelector('input[name="_token"]');

        function cerrarModal() { fondo.hidden = modal.hidden = true; }
        btn.addEventListener('click', function () { fondo.hidden = modal.hidden = false; });
        cerrar.addEventListener('click', cerrarModal);
        fondo.addEventListener('click', cerrarModal);
        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape' && !modal.hidden) cerrarModal();
        });

        modal.querySelectorAll('.avatar-opcion').forEach(function (op) {
          op.addEventListener('click', function () {
            error.hidden = true;
            var clave = op.dataset.avatar || '';
            var cuerpo = new URLSearchParams();
            cuerpo.set('avatar', clave);
            cuerpo.set('_token', token.value);
            fetch('perfil_avatar.php', { method: 'POST', body: cuerpo, credentials: 'same-origin' })
              .then(function (r) { return r.json(); })
              .then(function (json) {
                if (json.error) { error.textContent = json.error; error.hidden = false; return; }
                modal.querySelectorAll('.avatar-opcion').forEach(function (o) { o.classList.remove('activo'); });
                op.classList.add('activo');
                // Refleja el cambio en el circulo del menu sin recargar: mismo
                // fondo/contenido que ya arma avatar_fondo()/avatar_contenido()
                // en PHP, pero calculado acá para no pedirle nada mas al servidor.
                btn.style.background = op.style.background;
                var punto = btn.querySelector('.avatar-punto'); // guardar ANTES de pisar innerHTML
                btn.innerHTML = op.querySelector('img')
                  ? '<img src="' + op.querySelector('img').src + '" alt="">'
                  : op.textContent.trim();
                if (punto) btn.appendChild(punto);
                cerrarModal();
              })
              .catch(function () {
                error.textContent = 'No se pudo guardar el avatar. Revisa tu conexión.';
                error.hidden = false;
              });
          });
        });
      })();

      // Cerrar sesión: antes de cerrar, revisa si hay operaciones pendientes
      // en el POS (venta sin finalizar en el carrito, o ventas sin conexión
      // que aún no subieron) leyendo el mismo IndexedDB que usa pos.php (solo
      // lectura, nunca crea ni migra nada — si el store no existe, se asume
      // sin pendientes). Si hay algo pendiente, se avisa y NO se cierra
      // sesión; si no hay nada, se pide confirmación con el mismo lenguaje
      // visual que los modales de Caja (.modal-confirmar).
      (function () {
        var link = document.getElementById('btnCerrarSesion');
        var fondo = document.getElementById('logoutFondo');
        var modalAviso = document.getElementById('logoutAviso');
        var avisoTexto = document.getElementById('logoutAvisoTexto');
        var modalConfirmar = document.getElementById('logoutConfirmar');
        var btnEntendido = document.getElementById('logoutBtnEntendido');
        var btnIrCaja = document.getElementById('logoutBtnIrCaja');
        var btnOk = document.getElementById('logoutBtnOk');
        var btnCancelar = document.getElementById('logoutBtnCancelar');
        if (!link || !fondo || !modalAviso || !modalConfirmar) return;

        function cerrarModales() {
          fondo.hidden = modalAviso.hidden = modalConfirmar.hidden = true;
        }
        fondo.addEventListener('click', cerrarModales);
        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape' && !fondo.hidden) cerrarModales();
        });
        if (btnEntendido) btnEntendido.addEventListener('click', cerrarModales);
        if (btnCancelar) btnCancelar.addEventListener('click', cerrarModales);
        if (btnOk) btnOk.addEventListener('click', function () { window.location.href = link.href; });
        if (btnIrCaja) btnIrCaja.addEventListener('click', function () { window.location.href = 'caja.php'; });

        function operacionesPendientesPOS() {
          return new Promise(function (resolve) {
            if (!window.indexedDB) return resolve(null);
            var req = indexedDB.open('minimark-pos');
            req.onerror = function () { resolve(null); };
            req.onsuccess = function () {
              var db = req.result;
              var tareas = [];
              var resultado = { carrito: false, cola: 0 };
              if (db.objectStoreNames.contains('meta')) {
                tareas.push(new Promise(function (ok) {
                  var p = db.transaction('meta', 'readonly').objectStore('meta').get('carrito');
                  p.onsuccess = function () {
                    var v = p.result && p.result.v;
                    resultado.carrito = !!(v && Array.isArray(v.items) && v.items.length > 0);
                    ok();
                  };
                  p.onerror = function () { ok(); };
                }));
              }
              if (db.objectStoreNames.contains('cola')) {
                tareas.push(new Promise(function (ok) {
                  var p = db.transaction('cola', 'readonly').objectStore('cola').getAll();
                  p.onsuccess = function () { resultado.cola = (p.result || []).length; ok(); };
                  p.onerror = function () { ok(); };
                }));
              }
              Promise.all(tareas).then(function () { db.close(); resolve(resultado); });
            };
          });
        }

        link.addEventListener('click', function (e) {
          e.preventDefault();
          // Integración Caja <-> Asistencia: con caja abierta o jornada
          // activa, el cierre de sesión queda impedido de entrada (nunca es
          // "avisa y deja seguir" como las ventas sin subir de abajo) --
          // revalidado también en el servidor, ver AuthController::logout().
          var av = window.AVISO_SALIDA || {};
          var motivos = [];
          var mostrarIrCaja = false;
          if (av.caja_abierta) {
            motivos.push('tienes una caja abierta' + (av.caja_info ? ' (' + av.caja_info + ')' : ''));
            mostrarIrCaja = true;
          }
          if (av.jornada_activa) {
            motivos.push('tu jornada de asistencia sigue activa');
            mostrarIrCaja = true;
          }
          operacionesPendientesPOS().then(function (r) {
            if (r && (r.carrito || r.cola > 0)) {
              if (r.carrito) motivos.push('tienes una venta sin finalizar en el carrito del POS');
              if (r.cola > 0) motivos.push(r.cola === 1
                ? 'hay 1 venta hecha sin conexión que todavía no se subió'
                : 'hay ' + r.cola + ' ventas hechas sin conexión que todavía no se subieron');
            }
            if (motivos.length) {
              avisoTexto.textContent = 'Antes de cerrar sesión, resuelve lo siguiente: '
                + motivos.join(' y ') + '. Nada se descarta automáticamente.';
              if (btnIrCaja) btnIrCaja.hidden = !mostrarIrCaja;
              fondo.hidden = modalAviso.hidden = false;
            } else {
              fondo.hidden = modalConfirmar.hidden = false;
            }
          });
        });
      })();

      // Reloj en vivo del header: fecha + hora, se actualiza cada segundo.
      (function () {
        var ef = document.getElementById('relojFecha');
        var eh = document.getElementById('relojHora');
        if (!eh) return;
        var dias = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
        var meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun',
                     'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        function dos(n) { return n < 10 ? '0' + n : n; }
        function tick() {
          var d = new Date();
          if (ef) ef.textContent = dias[d.getDay()] + ' ' + d.getDate() + ' '
                                 + meses[d.getMonth()] + ' ' + d.getFullYear();
          eh.textContent = dos(d.getHours()) + ':' + dos(d.getMinutes())
                         + ':' + dos(d.getSeconds());
        }
        tick();
        setInterval(tick, 1000);
      })();
    </script>
</body>
</html>
    <?php
}

/** Aclara un color #rrggbb mezclándolo con blanco (0 = igual, 1 = blanco puro). Para el fondo suave del chip de usuario. */
function color_mas_claro(string $hex, float $mezcla = 0.85): string
{
    $hex = ltrim($hex, '#');
    if (strlen($hex) !== 6) return '#e5e7eb';
    [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    $clarear = fn($c) => (int)round($c + (255 - $c) * $mezcla);
    return sprintf('#%02x%02x%02x', $clarear($r), $clarear($g), $clarear($b));
}

/**
 * "Chip" con el nombre de un usuario: su color de identificación (negrita) sobre
 * un fondo suave del mismo color (ver app/Models/Usuario::PALETA). Sin color
 * asignado, usa un gris neutro. Se usa donde se muestra "quién hizo tal cosa"
 * (ej. "Modificado por" en Productos, el listado de Usuarios). $titulo opcional
 * agrega un tooltip (ej. el nombre completo cuando $nombre viene acortado).
 */
/**
 * Avatares elegibles (2026-12-25): Microsoft Fluent Emoji, estilo "Color",
 * licencia MIT (ver assets/avatares/LICENSE-fluentui-emoji.txt). La clave es
 * el nombre de archivo sin extensión -- usuarios.avatar guarda exactamente
 * esto. 15 animales + 15 personas (todas en el tono "Default" del propio
 * set, para que la galería se vea de un solo estilo).
 */
function avatares_disponibles(): array
{
    return [
        'animal_dog_face'    => 'Perro',
        'animal_cat_face'    => 'Gato',
        'animal_fox'         => 'Zorro',
        'animal_lion'        => 'León',
        'animal_panda'       => 'Panda',
        'animal_koala'       => 'Koala',
        'animal_rabbit_face' => 'Conejo',
        'animal_bear'        => 'Oso',
        'animal_tiger_face'  => 'Tigre',
        'animal_monkey_face' => 'Mono',
        'animal_pig_face'    => 'Chancho',
        'animal_cow_face'    => 'Vaca',
        'animal_frog'        => 'Rana',
        'animal_owl'         => 'Búho',
        'animal_penguin'     => 'Pingüino',
        'animal_elephant'    => 'Elefante',
        'animal_raccoon'     => 'Mapache',
        'animal_hedgehog'    => 'Erizo',
        'animal_turtle'      => 'Tortuga',
        'animal_seal'        => 'Foca',
        'animal_parrot'      => 'Loro',
        'animal_flamingo'    => 'Flamenco',
        'animal_dove'        => 'Paloma',
        'animal_polar_bear'  => 'Oso polar',
        'animal_crab'        => 'Cangrejo',
        'animal_octopus'     => 'Pulpo',
        'persona_man'               => 'Hombre',
        'persona_woman'             => 'Mujer',
    ];
}

/** Fondo del círculo del avatar: un pastel del color propio si hay imagen elegida, o el color sólido si sigue siendo la inicial. */
function avatar_fondo(?string $avatar, ?string $color): string
{
    $color = $color ?: '#1565c0';
    return ($avatar && isset(avatares_disponibles()[$avatar])) ? color_mas_claro($color, 0.82) : $color;
}

/** Contenido del círculo del avatar: la imagen elegida, o la inicial del nombre (default de siempre). */
function avatar_contenido(string $nombre, ?string $avatar): string
{
    if ($avatar && isset(avatares_disponibles()[$avatar])) {
        $etiqueta = avatares_disponibles()[$avatar];
        return '<img src="assets/avatares/' . h($avatar) . '.svg" alt="' . h($etiqueta) . '" loading="lazy">';
    }
    return h(strtoupper(substr($nombre, 0, 1) ?: 'U'));
}

function chip_usuario(string $nombre, ?string $color, ?string $titulo = null): string
{
    $color = $color ?: '#6b7280';
    $fondo = color_mas_claro($color);
    $tituloAttr = $titulo ? ' title="' . h($titulo) . '"' : '';
    return '<span class="chip-usuario" style="color:' . h($color) . ';background:' . h($fondo) . '"' . $tituloAttr . '>'
         . h($nombre) . '</span>';
}

/**
 * Color determinístico a partir de un id cualquiera (misma paleta de
 * App\Models\Usuario::PALETA), para pintar siempre igual algo que no tiene
 * una columna propia de color en la base de datos (ej. un negocio en
 * chip_negocio(), o un cajero sin usuario_id vinculado).
 */
function color_por_id(int $id): string
{
    $paleta = \App\Models\Usuario::PALETA;
    return $paleta[$id % count($paleta)];
}

/**
 * Colores propios de cada negocio (App\Models\Negocio::PALETA, elegidos desde
 * negocio_form.php), cacheados en memoria para no repetir la consulta en cada
 * llamada a chip_negocio() dentro del mismo request.
 */
function colores_negocio(): array
{
    static $colores = null;
    if ($colores === null) {
        $colores = array_column(
            \App\Core\Database::todos('SELECT id, color FROM negocios'),
            'color', 'id'
        );
    }
    return $colores;
}

/**
 * "Chip" para la columna Negocio de Auditoría/Gastos/Facturas/Ingresos/etc.:
 * mismo lenguaje visual que chip_usuario() (color sobre fondo suave del mismo
 * color). Usa el color propio del negocio si ya se configuró uno (ver
 * negocio_form.php); si no, cae en color_por_id() (determinístico a partir
 * del id, mismo criterio de siempre) -- así un negocio sin color elegido
 * todavía sigue pintando igual que antes de esta función existir. "Global" y
 * "Sin especificar" usan colores fijos, distintos de cualquier negocio real,
 * para que sean reconocibles de un vistazo.
 */
function chip_negocio(?int $negocioId, ?string $nombreNegocio, bool $global): string
{
    if ($global) {
        return '<span class="chip-usuario" style="color:#6d28d9;background:#ede9fe">Global</span>';
    }
    if ($negocioId === null || !$nombreNegocio) {
        return '<span class="chip-usuario" style="color:#6b7280;background:#e5e7eb">Sin especificar</span>';
    }
    $color = colores_negocio()[$negocioId] ?? null ?: color_por_id($negocioId);
    $fondo = color_mas_claro($color);
    return '<span class="chip-usuario" style="color:' . h($color) . ';background:' . h($fondo) . '">'
         . h($nombreNegocio) . '</span>';
}

/**
 * Indicador de "última venta" para el listado de Productos: un punto de
 * color (sin texto, para no sobrecargar la tabla) que de un vistazo dice si
 * un producto se sigue vendiendo o lleva tiempo sin movimiento. La fecha
 * exacta (o "Nunca registrada") queda en el `title`, visible al pasar el
 * cursor. $fecha es la fecha ISO de la última venta completada, o null si
 * no hay ninguna registrada.
 */
function punto_venta(?string $fecha): string
{
    if (!$fecha) {
        return '<span class="punto-venta punto-venta-rojo" title="Nunca registrada"></span>';
    }
    $dias = (int)floor((time() - strtotime($fecha)) / 86400);
    $clase = $dias >= 180 ? 'punto-venta-amarillo' : 'punto-venta-verde';
    return '<span class="punto-venta ' . $clase . '" title="' . h(hace_tiempo($fecha)) . '"></span>';
}

/** Formatea un número como pesos chilenos: 119990 -> $119.990 */
function clp($v): string
{
    if ($v === null || $v === '') return '';
    return '$' . number_format((float)$v, 0, ',', '.');
}

/**
 * Interpreta un monto escrito por el usuario en formato chileno y lo devuelve
 * como número. En CLP el "." separa miles y la "," los decimales:
 *   "5.000" -> 5000.0 ; "$1.234.567" -> 1234567.0 ; "1500,50" -> 1500.5
 * Devuelve null si no hay un número válido.
 */
function parsear_monto($v): ?float
{
    if ($v === null) return null;
    $s = trim((string)$v);
    if ($s === '') return null;
    $s = str_replace(['$', ' ', '.'], '', $s);   // quita símbolo, espacios y miles
    $s = str_replace(',', '.', $s);               // coma decimal -> punto
    return is_numeric($s) ? (float)$s : null;
}

/**
 * Número escrito por alguien o traído de un Excel, con coma o punto decimal:
 *   "1.290" y "1,290" -> 1290 ; "546,22" y "546.22" -> 546.22 ; "1.290,50" -> 1290.5
 * null si no se entiende o es negativo. (parsear_monto() es para montos chilenos
 * escritos en un formulario: ahí el punto siempre es de miles.)
 */
function numero_escrito($v): ?float
{
    if (!preg_match('/^[^\d\-]*(\d[\d.,\s\x{00A0}]*)\D*$/u', trim((string)$v), $m)) return null;
    $s = rtrim(preg_replace('/[\s\x{00A0}]/u', '', $m[1]), '.,');
    if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $s)) return (float)str_replace(['.', ','], ['', '.'], $s);
    if (preg_match('/^[1-9]\d{0,2}(,\d{3})+(\.\d+)?$/', $s)) return (float)str_replace(',', '', $s);
    return preg_match('/^\d+([.,]\d+)?$/', $s) ? (float)str_replace(',', '.', $s) : null;
}

/** Costo en pesos: muestra los centavos solo si los tiene (546.22 -> "$546,22"). */
function clp_costo($v): string
{
    if ($v === null || $v === '') return '';
    return '$' . preg_replace('/,00$/', '', number_format((float)$v, 2, ',', '.'));
}

/** ISO (2026-05-20) -> dd-mm-yyyy (20-05-2026) */
function fecha_dmy($iso): string
{
    if (!$iso) return '';
    $p = explode('-', $iso);
    return count($p) === 3 ? "$p[2]-$p[1]-$p[0]" : $iso;
}

/**
 * Resume una jornada contractual (columna CHAR(7) lun..dom, '1'=trabaja ese
 * día) en un texto corto para tablas/fichas: "Lun-Vie", "Lun-Dom" o la lista
 * de días sueltos (ej. "Vie, Sáb, Dom" para un fin de semana alternado).
 * Usado por el módulo Asistencia (app/Models/Trabajador).
 */
function dias_laborales_resumen(?string $dias): string
{
    if (!$dias || strlen($dias) !== 7) return '—';
    $etq = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    if ($dias === '1111111') return 'Lun-Dom';
    if ($dias === '1111100') return 'Lun-Vie';
    $activos = [];
    for ($i = 0; $i < 7; $i++) {
        if ($dias[$i] === '1') $activos[] = $etq[$i];
    }
    return $activos ? implode(', ', $activos) : 'Sin días';
}

/** Minutos -> "H:MM" (ej. 360 -> "6:00"); "—" si no hay nada que mostrar. Usado en Planilla/Mi asistencia. */
function horas_colon(int $minutos): string
{
    if ($minutos <= 0) return '—';
    return sprintf('%d:%02d', intdiv($minutos, 60), $minutos % 60);
}

/** Minutos -> horas en decimal con coma chilena, sin ceros de sobra (ej. 90 -> "1,5", 360 -> "6"); "—" si no hay nada que mostrar. */
function horas_decimal(int $minutos): string
{
    if ($minutos <= 0) return '—';
    $texto = rtrim(rtrim(number_format($minutos / 60, 2, ',', ''), '0'), ',');
    return $texto === '' ? '0' : $texto;
}

/**
 * Texto relativo de una fecha/hora pasada: "Hoy", "Ayer", "Hace 5 días",
 * "Hace 3 meses", "Hace 2 años". Null -> '—'. Usado en Productos para
 * "antigüedad de la última modificación" y "tiempo sin vender".
 */
function hace_tiempo(?string $fecha): string
{
    if (!$fecha) return '—';
    $dias = (int)floor((time() - strtotime($fecha)) / 86400);
    if ($dias <= 0) return 'Hoy';
    if ($dias === 1) return 'Ayer';
    if ($dias < 30) return "Hace $dias días";
    if ($dias < 365) {
        $meses = (int)floor($dias / 30);
        return "Hace $meses mes" . ($meses === 1 ? '' : 'es');
    }
    $anios = (int)floor($dias / 365);
    return "Hace $anios año" . ($anios === 1 ? '' : 's');
}

/**
 * Texto relativo para "Último ingreso" (fecha/hora del último login exitoso,
 * ver lib/auth.php::login() y usuarios.ultimo_ingreso): "Hoy", "Ayer",
 * "Hace 3 días", "Hace 2 semanas", o "Nunca ha ingresado" si es null. A
 * diferencia de hace_tiempo() (que no agrupa por semana y ya se usa en
 * Productos — no se toca), acá se agrupó así a pedido del dueño.
 */
function ultimo_ingreso_texto(?string $fechaHora): string
{
    if (!$fechaHora) return 'Nunca ha ingresado';
    $dias = (int)floor((time() - strtotime($fechaHora)) / 86400);
    if ($dias <= 0) return 'Hoy';
    if ($dias === 1) return 'Ayer';
    if ($dias < 7) return "Hace $dias días";
    if ($dias < 30) {
        $semanas = (int)floor($dias / 7);
        return "Hace $semanas semana" . ($semanas === 1 ? '' : 's');
    }
    return hace_tiempo($fechaHora);
}

/**
 * Tamaño en bytes a texto legible (KB/MB/GB, el que corresponda), con punto
 * como separador de miles en la parte entera (mismo criterio de todo el
 * sitio). Usado por Información del sistema (Configuración).
 */
function formato_bytes(?int $bytes): string
{
    if ($bytes === null || $bytes < 0) return '—';
    if ($bytes < 1024) return "$bytes B";
    $unidades = ['KB', 'MB', 'GB', 'TB'];
    $valor = $bytes / 1024;
    $i = 0;
    while ($valor >= 1024 && $i < count($unidades) - 1) {
        $valor /= 1024;
        $i++;
    }
    return number_format($valor, 1, ',', '.') . ' ' . $unidades[$i];
}

/** Estado visual de una factura según su confianza y notas. */
function estado_factura(array $f): array
{
    $conf = $f['confianza'];
    $notas = strtolower($f['notas'] ?? '');
    $adv = preg_match('/revisar|sospechos|advertencia|ilegible/', $notas);
    if ($conf !== null && $conf < 0.4) return ['rojo', 'Revisar (baja lectura)'];
    if ($conf === null || $conf < 0.7 || $adv) return ['amarillo', 'Revisar'];
    return ['verde', 'Correcto'];
}

/** Etiqueta y color de la conciliación de una venta fuera de cierre (Ingresos y detalle del corte). */
function conciliacion_vfc(array $v): array
{
    return match ($v['conciliacion']) {
        'en_caja'    => ['Conciliada', 'b-activa'],
        'no_en_caja' => ['No estaba en caja', 'b-eliminada'],
        'no_aplica'  => ['Sin efectivo', 'b-gris'],
        default      => ['Por conciliar', 'b-naranjo'],
    };
}
