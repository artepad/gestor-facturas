<?php
declare(strict_types=1);

/**
 * Fuente única de la versión del dashboard web (SemVer), mostrada en
 * Configuración → Información del sistema. Equivalente web de
 * src/version.py del lado de la app de escritorio Python — acá no se puede
 * leer desde git (el servidor no tiene .git, el despliegue es subida manual
 * por cPanel), así que se bumpea a mano en cada entrega.
 */
const VERSION_WEB = '1.0.0';
const FECHA_VERSION_WEB = '2026-12-10';
