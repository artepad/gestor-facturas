<?php
declare(strict_types=1);

/**
 * Instalador web de Minimark (asistente de 5 pasos, como el de WordPress).
 * Fuera del Router -- igual que migrar.php: se sirve directo, sin sesión de
 * usuario previa (todavía no existe ningún admin). Ver web/CLAUDE.md,
 * sección "Instalador web", para el diseño completo.
 */

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/lib/instalador.php';
require __DIR__ . '/lib/ui.php';

use App\Core\Session;

header('X-Robots-Tag: noindex, nofollow');

// 0. Si ya está instalado (config.php existe O el marcador independiente
//    existe), el instalador queda bloqueado para siempre -- ni pide la clave.
if (instalador_completado()) {
    instalador_render('Sistema ya instalado', '
        <div class="inst-aviso inst-aviso-ok">
            <p><strong>Minimark ya está instalado en este servidor.</strong></p>
            <p>Si necesitas reinstalar, elimina <code>config.php</code> manualmente
               por el Administrador de archivos de cPanel -- es una acción
               irreversible: perderás el acceso a la base de datos actual.</p>
        </div>
        <a class="btn" href="login.php">Ir a Ingresar</a>
    ');
    exit;
}

instalador_generar_clave_si_falta();

$accion = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string)($_POST['accion'] ?? '') : '';

/* ===================== Paso 0: clave privada de instalación ===================== */

if (($_SESSION['instalador']['clave_ok'] ?? false) !== true) {
    $bloqueoSeg = instalador_segundos_bloqueo();

    if ($accion === 'validar_clave' && $bloqueoSeg === null) {
        if (!Session::csrfValido($_POST['_token'] ?? null)) {
            $flash = 'Token de seguridad inválido. Vuelve a intentarlo.';
        } elseif (instalador_clave_valida((string)($_POST['clave'] ?? ''))) {
            instalador_registrar_intento_exitoso();
            $_SESSION['instalador']['clave_ok'] = true;
            $_SESSION['instalador']['inicio'] = time();
            header('Location: instalar.php');
            exit;
        } else {
            instalador_registrar_intento_fallido();
            $bloqueoSeg = instalador_segundos_bloqueo();
            $flash = $bloqueoSeg === null
                ? 'Clave de instalación incorrecta.'
                : 'Demasiados intentos. Vuelve a probar en ' . ceil($bloqueoSeg / 60) . ' minutos.';
        }
    }

    if ($bloqueoSeg !== null) {
        instalador_render('Acceso bloqueado temporalmente', '
            <div class="inst-aviso inst-aviso-error">
                <p>Demasiados intentos fallidos. Vuelve a intentarlo en
                   <strong>' . ceil($bloqueoSeg / 60) . ' minutos</strong>.</p>
            </div>
        ');
        exit;
    }

    instalador_render('Clave de instalación', '
        <p class="inst-sub">Para comenzar, ingresa la clave de instalación generada
           para este servidor. La encuentras en el archivo
           <code>' . e(basename(instalador_ruta_clave())) . '</code>, dentro de
           <code>' . e(instalador_carpeta_privada()) . '</code>, abriéndolo con el
           Administrador de archivos de cPanel (o por FTP/SSH).</p>
        ' . (isset($flash) ? '<div class="inst-aviso inst-aviso-error">' . e($flash) . '</div>' : '') . '
        <form method="post">
            ' . campo_csrf() . '
            <input type="hidden" name="accion" value="validar_clave">
            <div class="campo">
                <label>Clave de instalación</label>
                <input type="text" name="clave" required autofocus autocomplete="off" spellcheck="false">
            </div>
            <button class="btn" type="submit">Continuar</button>
        </form>
    ');
    exit;
}

/* ===================== Expiración del asistente (60 min de inactividad) ===================== */

$inicio = $_SESSION['instalador']['inicio'] ?? time();
if ((time() - $inicio) > 3600) {
    unset($_SESSION['instalador']);
    header('Location: instalar.php');
    exit;
}
$_SESSION['instalador']['paso'] ??= 1;

/* ===================== Cancelar (en cualquier paso) ===================== */

if ($accion === 'cancelar' && Session::csrfValido($_POST['_token'] ?? null)) {
    unset($_SESSION['instalador']);
    header('Location: instalar.php');
    exit;
}

/* ===================== Dispatch de acciones por POST ===================== */

$flash = null;

if ($accion !== '' && $accion !== 'validar_clave') {
    if (!Session::csrfValido($_POST['_token'] ?? null)) {
        $flash = 'Token de seguridad inválido. Vuelve a intentarlo.';
    } else {
        $flash = instalador_manejar_accion($accion);
    }
}

if (!empty($_SESSION['instalador_listo'])) {
    unset($_SESSION['instalador_listo']);
    instalador_render('Instalación completa', '
        <div class="inst-aviso inst-aviso-ok">
            <p><strong>Minimark quedó instalado correctamente.</strong></p>
        </div>
        <a class="btn" href="login.php">Ingresar al sistema</a>
    ', 5);
    exit;
}

$paso = (int)($_SESSION['instalador']['paso'] ?? 1);

switch ($paso) {
    case 1: instalador_paso1($flash); break;
    case 2: instalador_paso2($flash); break;
    case 3: instalador_paso3($flash); break;
    case 4: instalador_paso4($flash); break;
    case 5: instalador_paso5($flash); break;
    default: $_SESSION['instalador']['paso'] = 1; header('Location: instalar.php'); exit;
}
exit;

/* =====================================================================
 *  Acciones (mutan $_SESSION['instalador'] y devuelven un mensaje o null)
 * ===================================================================== */

function instalador_manejar_accion(string $accion): ?string
{
    switch ($accion) {
        case 'paso1_continuar':
            if (!instalador_requisitos_ok(instalador_requisitos())) {
                return 'Hay requisitos pendientes marcados en rojo -- corrígelos antes de continuar.';
            }
            $_SESSION['instalador']['paso'] = 2;
            return null;

        case 'probar_bd':
            $db = [
                'host'    => trim((string)($_POST['host'] ?? '')),
                'nombre'  => trim((string)($_POST['nombre'] ?? '')),
                'usuario' => trim((string)($_POST['usuario'] ?? '')),
                'clave'   => (string)($_POST['clave'] ?? ''),
            ];
            $_SESSION['instalador']['db_borrador'] = $db;
            $_SESSION['instalador']['db_probada'] = false;
            try {
                $pdo = instalador_conectar($db);
                $estado = instalador_estado_bd($pdo);
                if ($estado === 'ajena') {
                    return 'Esa base de datos ya tiene tablas de otro sistema. Usa una base de datos vacía (créala desde cPanel).';
                }
                if ($estado === 'nuestra_completa') {
                    return 'Esa base de datos ya tiene una instalación de Minimark con datos. No se puede instalar encima sin borrar nada -- usa otra base de datos vacía.';
                }
                $_SESSION['instalador']['db'] = $db;
                $_SESSION['instalador']['db_probada'] = true;
                $_SESSION['instalador']['estado_bd'] = $estado;
                return $estado === 'nuestra_incompleta'
                    ? '✓ Conexión exitosa. Se detectó una instalación anterior sin terminar en esta base -- se continuará desde ahí, sin duplicar nada.'
                    : '✓ Conexión exitosa. La base de datos está vacía y lista.';
            } catch (Throwable) {
                return 'No se pudo conectar: revisa servidor, nombre de base de datos, usuario y contraseña.';
            }

        case 'paso2_continuar':
            if (($_SESSION['instalador']['db_probada'] ?? false) !== true) {
                return 'Primero prueba la conexión con éxito.';
            }
            $_SESSION['instalador']['paso'] = 3;
            return null;

        case 'paso2_anterior':
            $_SESSION['instalador']['paso'] = 1;
            return null;

        case 'agregar_sucursal':
        case 'quitar_sucursal':
        case 'paso3_continuar':
            $negocios = [];
            foreach ((array)($_POST['negocios'] ?? []) as $n) {
                $negocios[] = [
                    'nombre'    => trim((string)($n['nombre'] ?? '')),
                    'rut'       => trim((string)($n['rut'] ?? '')),
                    'telefono'  => trim((string)($n['telefono'] ?? '')),
                    'direccion' => trim((string)($n['direccion'] ?? '')),
                    'correo'    => trim((string)($n['correo'] ?? '')),
                ];
            }
            if ($accion === 'quitar_sucursal') {
                $i = (int)($_POST['indice'] ?? -1);
                if ($i > 0 && isset($negocios[$i])) {
                    array_splice($negocios, $i, 1);
                }
            }
            if ($accion === 'agregar_sucursal') {
                $negocios[] = ['nombre' => '', 'rut' => '', 'telefono' => '', 'direccion' => '', 'correo' => ''];
            }
            $_SESSION['instalador']['negocios'] = $negocios ?: [['nombre' => '', 'rut' => '', 'telefono' => '', 'direccion' => '', 'correo' => '']];
            $_SESSION['instalador']['control_stock'] = !empty($_POST['control_stock']);
            if ($accion === 'paso3_continuar') {
                if (trim($negocios[0]['nombre'] ?? '') === '') {
                    return 'El nombre del negocio principal es obligatorio.';
                }
                $_SESSION['instalador']['paso'] = 4;
            }
            return null;

        case 'paso3_anterior':
            $_SESSION['instalador']['paso'] = 2;
            return null;

        case 'paso4_continuar':
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $clave = (string)($_POST['clave'] ?? '');
            $confirmar = (string)($_POST['clave_confirmar'] ?? '');
            if ($nombre === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return 'Completa un nombre y un correo electrónico válido.';
            }
            if (strlen($clave) < 6) {
                return 'La contraseña debe tener al menos 6 caracteres.';
            }
            if ($clave !== $confirmar) {
                return 'Las dos contraseñas no coinciden.';
            }
            // Se hashea de inmediato -- el texto plano nunca se guarda en
            // ningún lado (ni sesión ni disco), solo vive en esta petición.
            $_SESSION['instalador']['admin'] = [
                'nombre' => $nombre,
                'email'  => $email,
                'hash'   => password_hash($clave, PASSWORD_BCRYPT),
            ];
            $_SESSION['instalador']['paso'] = 5;
            return null;

        case 'paso4_anterior':
            $_SESSION['instalador']['paso'] = 3;
            return null;

        case 'paso5_anterior':
            $_SESSION['instalador']['paso'] = 4;
            return null;

        case 'paso5_instalar':
            return instalador_ejecutar_instalacion();
    }
    return null;
}

/** El paso 5 real: todo lo que escribe de verdad. Ver web/CLAUDE.md para el detalle. */
function instalador_ejecutar_instalacion(): ?string
{
    $cerrojo = instalador_tomar_cerrojo(10);
    if ($cerrojo === false) {
        return 'Hay otra instalación en curso en este momento. Espera unos segundos y vuelve a intentar.';
    }
    if ($cerrojo === null) {
        return 'No se pudo coordinar la instalación (permiso de escritura). Revisa el paso 1.';
    }
    try {
        if (instalador_completado()) {
            return 'Esta instalación ya fue completada por otra solicitud.';
        }
        $db = $_SESSION['instalador']['db'] ?? null;
        $negocios = $_SESSION['instalador']['negocios'] ?? null;
        $admin = $_SESSION['instalador']['admin'] ?? null;
        if (!$db || !$negocios || !$admin) {
            return 'Faltan datos del asistente. Vuelve a empezar desde el paso 2.';
        }
        $controlStock = !empty($_SESSION['instalador']['control_stock']);

        try {
            $pdo = instalador_conectar($db);
        } catch (Throwable) {
            return 'No se pudo conectar a la base de datos al momento de instalar.';
        }

        $estado = instalador_estado_bd($pdo);
        if ($estado === 'ajena' || $estado === 'nuestra_completa') {
            return 'La base de datos ya no está en condiciones de instalarse (fue usada por otra cosa mientras tanto).';
        }
        if ($estado === 'vacia') {
            instalador_iniciar_marca_bd($pdo);
        }

        instalador_ejecutar_esquema($pdo);

        $pdo->beginTransaction();
        try {
            foreach ($negocios as $n) {
                if (trim($n['nombre']) === '') {
                    continue;
                }
                instalador_crear_negocio_o_reusar($pdo, $n, $controlStock);
            }
            instalador_crear_admin_o_reusar($pdo, $admin['nombre'], $admin['email'], $admin['hash']);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('Instalador: fallo creando negocio/admin (sin detalles sensibles): ' . $e->getCode());
            return 'No se pudieron registrar los datos iniciales. Nada se perdió -- puedes reintentar.';
        }

        instalador_marcar_bd_completa($pdo);

        $contenido = instalador_generar_config_php($db);
        if (!instalador_escribir_config($contenido)) {
            return 'No se pudo escribir config.php (revisa permisos de escritura en la carpeta raíz). Puedes reintentar: nada se duplicará.';
        }

        // Ya existe config.php -> desde acá Database::pdo()/Configuracion ya
        // funcionan normal (reutiliza el mecanismo existente, ver CLAUDE.md).
        try {
            \App\Models\Configuracion::instalacionId();
        } catch (Throwable) {
            // No crítico: se genera solo la primera vez que algo la pida igual.
        }

        instalador_marcar_completado();
        instalador_invalidar_clave();
        unset($_SESSION['instalador']);
        $_SESSION['instalador_listo'] = true;
        return null;
    } catch (Throwable $e) {
        error_log('Instalador: error inesperado en el paso 5 (sin detalles sensibles): ' . $e->getMessage());
        return 'Ocurrió un error inesperado al instalar. Nada se perdió -- puedes reintentar.';
    } finally {
        instalador_liberar_cerrojo($cerrojo);
    }
}

/* =====================================================================
 *  Vistas
 * ===================================================================== */

function instalador_render(string $titulo, string $html, int $pasoActual = 0): void
{
    $pasos = ['Requisitos', 'Base de datos', 'Negocios', 'Administrador', 'Finalizar'];
    $indicador = '';
    if ($pasoActual > 0) {
        $indicador = '<ol class="inst-pasos">';
        foreach ($pasos as $i => $nombre) {
            $n = $i + 1;
            $clase = $n === $pasoActual ? 'actual' : ($n < $pasoActual ? 'hecho' : '');
            $indicador .= '<li class="' . $clase . '"><span>' . $n . '</span>' . e($nombre) . '</li>';
        }
        $indicador .= '</ol>';
    }
    ?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · Instalación Minimark</title>
<link rel="stylesheet" href="assets/estilo.css">
<link rel="stylesheet" href="assets/instalador.css">
</head>
<body class="login-body">
<div class="franja"></div>
<div class="inst-wrap">
    <div class="inst-card">
        <div class="login-brand">
            <span class="login-logo"><?= icono('negocios') ?></span>
            <h1>Minimark</h1>
        </div>
        <p class="sub">Asistente de instalación</p>
        <?= $indicador ?>
        <h2 class="inst-titulo"><?= e($titulo) ?></h2>
        <?= $html ?>
    </div>
</div>
<div class="pie">Minimark · Asistente de instalación</div>
<div class="franja-azul"></div>
</body>
</html><?php
}

function instalador_form_wrap(string $accionValor, string $cuerpo, string $textoBoton = 'Continuar', ?string $accionAnterior = null): string
{
    $anterior = $accionAnterior !== null
        ? '<button class="btn gris" type="submit" name="accion" value="' . e($accionAnterior) . '">Anterior</button>'
        : '';
    return '<form method="post">' . campo_csrf() . $cuerpo
        . '<div class="inst-botones">' . $anterior
        . '<button class="btn" type="submit" name="accion" value="' . e($accionValor) . '">' . e($textoBoton) . '</button>'
        . '</div></form>'
        . '<form method="post" class="inst-cancelar"><input type="hidden" name="accion" value="cancelar">' . campo_csrf()
        . '<button class="link-tenue" type="submit">Cancelar instalación</button></form>';
}

function instalador_paso1(?string $flash): void
{
    $items = instalador_requisitos();
    $ok = instalador_requisitos_ok($items);
    $lista = '<ul class="inst-requisitos">';
    foreach ($items as $it) {
        $clase = $it['ok'] ? 'ok' : ($it['bloqueante'] ? 'error' : 'aviso');
        $lista .= '<li class="' . $clase . '"><strong>' . e($it['nombre']) . '</strong> — ' . e($it['detalle']) . '</li>';
    }
    $lista .= '</ul>';
    $cuerpo = ($flash ? '<div class="inst-aviso inst-aviso-error">' . e($flash) . '</div>' : '')
        . $lista
        . ($ok ? '' : '<p class="inst-aviso inst-aviso-error">Corrige lo marcado en rojo antes de continuar.</p>');
    instalador_render('Bienvenida y requisitos', $cuerpo . instalador_form_wrap('paso1_continuar', ''), 1);
}

function instalador_paso2(?string $flash): void
{
    $db = $_SESSION['instalador']['db_borrador'] ?? $_SESSION['instalador']['db'] ?? ['host' => 'localhost', 'nombre' => '', 'usuario' => '', 'clave' => ''];
    $probada = $_SESSION['instalador']['db_probada'] ?? false;
    $cuerpo = ($flash ? '<div class="inst-aviso ' . ($probada ? 'inst-aviso-ok' : 'inst-aviso-error') . '">' . e($flash) . '</div>' : '')
        . '<p class="inst-sub">La base de datos y el usuario deben crearse antes desde cPanel. Pégalos aquí.</p>'
        . '<div class="campo"><label>Servidor MySQL</label><input type="text" name="host" value="' . e($db['host']) . '" required></div>'
        . '<div class="campo"><label>Nombre de la base de datos</label><input type="text" name="nombre" value="' . e($db['nombre']) . '" required></div>'
        . '<div class="campo"><label>Usuario</label><input type="text" name="usuario" value="' . e($db['usuario']) . '" required></div>'
        . '<div class="campo"><label>Contraseña</label><input type="password" name="clave" value="" autocomplete="new-password"></div>';

    instalador_render_cabecera_para_formulario_bd($cuerpo, $probada);
}

/** Paso 2 necesita DOS botones de envío distintos (probar / continuar) -- helper propio. */
function instalador_render_cabecera_para_formulario_bd(string $camposHtml, bool $probada): void
{
    $html = '<form method="post">' . campo_csrf() . $camposHtml
        . '<div class="inst-botones">'
        . '<button class="btn gris" type="submit" name="accion" value="paso2_anterior">Anterior</button>'
        . '<button class="btn outline" type="submit" name="accion" value="probar_bd">Probar conexión</button>'
        . '<button class="btn" type="submit" name="accion" value="paso2_continuar"' . ($probada ? '' : ' disabled') . '>Continuar</button>'
        . '</div></form>'
        . '<form method="post" class="inst-cancelar"><input type="hidden" name="accion" value="cancelar">' . campo_csrf()
        . '<button class="link-tenue" type="submit">Cancelar instalación</button></form>';
    instalador_render('Base de datos', $html, 2);
}

function instalador_paso3(?string $flash): void
{
    $negocios = $_SESSION['instalador']['negocios'] ?? [['nombre' => '', 'rut' => '', 'telefono' => '', 'direccion' => '', 'correo' => '']];
    $controlStock = !empty($_SESSION['instalador']['control_stock']);
    $cuerpo = $flash ? '<div class="inst-aviso inst-aviso-error">' . e($flash) . '</div>' : '';
    foreach ($negocios as $i => $n) {
        $titulo = $i === 0 ? 'Negocio principal' : "Sucursal $i";
        $cuerpo .= '<fieldset class="inst-negocio"><legend>' . e($titulo) . '</legend>'
            . '<div class="campo"><label>Nombre' . ($i === 0 ? ' *' : '') . '</label>'
            . '<input type="text" name="negocios[' . $i . '][nombre]" value="' . e($n['nombre']) . '"' . ($i === 0 ? ' required' : '') . '></div>'
            . '<div class="campo"><label>RUT (opcional)</label><input type="text" name="negocios[' . $i . '][rut]" value="' . e($n['rut']) . '"></div>'
            . '<div class="campo"><label>Dirección (opcional)</label><input type="text" name="negocios[' . $i . '][direccion]" value="' . e($n['direccion']) . '"></div>'
            . '<div class="campo"><label>Teléfono (opcional)</label><input type="text" name="negocios[' . $i . '][telefono]" value="' . e($n['telefono']) . '"></div>'
            . '<div class="campo"><label>Correo (opcional)</label><input type="email" name="negocios[' . $i . '][correo]" value="' . e($n['correo']) . '"></div>'
            . ($i > 0 ? '<button class="link-tenue" type="submit" name="accion" value="quitar_sucursal" onclick="document.getElementById(\'inst-indice\').value=' . $i . '">Quitar esta sucursal</button>' : '')
            . '</fieldset>';
    }
    $cuerpo .= '<input type="hidden" id="inst-indice" name="indice" value="0">'
        . '<button class="btn outline" type="submit" name="accion" value="agregar_sucursal">+ Agregar sucursal</button>'
        . '<div class="campo campo-check"><label><input type="checkbox" name="control_stock" value="1"' . ($controlStock ? ' checked' : '') . '> Activar control de inventario (desactivado por defecto)</label></div>'
        . '<p class="inst-sub">Moneda: pesos chilenos (CLP) · Zona horaria: America/Santiago -- fijas en todo el sistema.</p>';

    instalador_render('Configuración de negocios', '<form method="post">' . campo_csrf() . $cuerpo
        . '<div class="inst-botones">'
        . '<button class="btn gris" type="submit" name="accion" value="paso3_anterior">Anterior</button>'
        . '<button class="btn" type="submit" name="accion" value="paso3_continuar">Continuar</button>'
        . '</div></form>'
        . '<form method="post" class="inst-cancelar"><input type="hidden" name="accion" value="cancelar">' . campo_csrf()
        . '<button class="link-tenue" type="submit">Cancelar instalación</button></form>', 3);
}

function instalador_paso4(?string $flash): void
{
    $cuerpo = ($flash ? '<div class="inst-aviso inst-aviso-error">' . e($flash) . '</div>' : '')
        . '<p class="inst-sub">Se creará únicamente esta cuenta de administrador.</p>'
        . '<div class="campo"><label>Nombre completo</label><input type="text" name="nombre" required></div>'
        . '<div class="campo"><label>Correo electrónico</label><input type="email" name="email" required autocomplete="off"></div>'
        . '<div class="campo"><label>Contraseña</label><input type="password" name="clave" required autocomplete="new-password"></div>'
        . '<div class="campo"><label>Confirmar contraseña</label><input type="password" name="clave_confirmar" required autocomplete="new-password"></div>';
    instalador_render('Administrador', instalador_form_wrap('paso4_continuar', $cuerpo, 'Continuar', 'paso4_anterior'), 4);
}

function instalador_paso5(?string $flash): void
{
    $negocios = $_SESSION['instalador']['negocios'] ?? [];
    $admin = $_SESSION['instalador']['admin'] ?? [];
    $resumen = '<ul class="inst-resumen">'
        . '<li>Negocio(s): ' . e(implode(', ', array_filter(array_column($negocios, 'nombre')))) . '</li>'
        . '<li>Administrador: ' . e($admin['nombre'] ?? '') . ' (' . e($admin['email'] ?? '') . ')</li>'
        . '</ul>'
        . '<p class="inst-sub">Al confirmar se crea la estructura de la base de datos, se generan las
           claves de seguridad y <code>config.php</code>, y el instalador queda bloqueado
           de forma permanente.</p>';
    $cuerpo = ($flash ? '<div class="inst-aviso inst-aviso-error">' . e($flash) . '</div>' : '') . $resumen;
    instalador_render('Finalización', instalador_form_wrap('paso5_instalar', $cuerpo, 'Instalar ahora', 'paso5_anterior'), 5);
}
