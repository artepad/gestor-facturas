<?php
/**
 * Vista de app/Controllers/AuthController::login().
 * Variables disponibles: $error, $emailIntento (solo cuando $error viene de
 * un intento con un perfil ya elegido -- ver el script de abajo).
 *
 * Perfiles recordados (2026-12-25): el selector de tarjetas se arma 100% en
 * el navegador desde localStorage (assets/cuentas-recordadas.js) -- el
 * servidor nunca sabe qué cuentas están recordadas en este dispositivo.
 * Sin cuentas recordadas, se ve el formulario tradicional de siempre.
 *
 * El <link> de abajo lleva "?v=" con el mtime de estilo.css (mismo patrón
 * que ya usa cabecera_dashboard() en lib/ui.php) -- sin esto, el navegador
 * puede quedarse con una copia vieja de estilo.css cacheada y esta pantalla
 * se ve "sin estilos" cada vez que se edita el CSS (bug real encontrado y
 * corregido el 2026-12-25: el link no tenía cache-busting desde siempre,
 * nunca hizo falta notarlo porque esta pantalla casi no cambiaba).
 */
$cssV = @filemtime(__DIR__ . '/../../../assets/estilo.css') ?: time();
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ingresar · Minimark</title>
    <link rel="stylesheet" href="assets/estilo.css?v=<?= $cssV ?>">
</head>
<body class="login-body">
    <div class="franja"></div>
    <div class="login-wrap">
        <div class="login-card login-card-perfiles" id="loginCards" hidden>
            <div class="login-brand">
                <span class="login-logo"><?= icono('negocios') ?></span>
                <h1>Minimark</h1>
            </div>
            <p class="sub">Elige tu cuenta</p>

            <div class="perfiles-grid" id="perfilesGrid"></div>

            <div class="login-acciones-selector">
                <button type="button" class="btn-link-sutil" id="btnAdminCuentas">
                    <?= icono('lapiz') ?><span id="btnAdminCuentasTexto">Administrar cuentas</span>
                </button>
                <button type="button" class="btn-secundario" id="btnUsarOtra">
                    <?= icono('usuario_agregar') ?>Usar otra cuenta
                </button>
            </div>
        </div>

        <form class="login-card" method="post" autocomplete="off" id="loginForm">
            <div class="login-brand" id="loginBrand">
                <span class="login-logo"><?= icono('negocios') ?></span>
                <h1>Minimark</h1>
            </div>
            <p class="sub" id="loginSub">Plataforma de gestión · Ingresa con tu cuenta</p>

            <?php if ($error): ?>
                <div class="aviso-flash flash-error" id="loginError"><?= e($error) ?></div>
            <?php endif; ?>

            <div class="login-perfil-grande" id="perfilMini" hidden>
                <span class="avatar avatar-grande" id="perfilMiniAvatar"></span>
                <div class="perfil-grande-nombre" id="perfilMiniNombre"></div>
                <button type="button" class="login-cambiar" id="btnVolverSelector">Cambiar de cuenta</button>
            </div>

            <div class="campo" id="campoEmail">
                <label>Correo electrónico</label>
                <input type="email" name="email" id="campoEmailInput" required>
            </div>
            <div class="campo">
                <label>Contraseña</label>
                <input type="password" name="clave" id="campoClave" required>
            </div>

            <div class="login-remember">
                <label>
                    <input type="checkbox" name="recordar" value="1" id="chkRecordar" checked>
                    Recordar mi cuenta en este dispositivo
                </label>
            </div>

            <button class="btn" type="submit">Ingresar</button>
        </form>
    </div>
    <div class="pie">Minimark · Plataforma de gestión</div>
    <div class="franja-azul"></div>
    <script>window.LOGIN_EMAIL_INTENTO = <?= json_encode($emailIntento !== '' ? $emailIntento : null) ?>;</script>
    <script src="assets/cuentas-recordadas.js?v=<?= $cssV ?>"></script>
    <script>
      (function () {
        var cards = document.getElementById('loginCards');
        var grid = document.getElementById('perfilesGrid');
        var btnUsarOtra = document.getElementById('btnUsarOtra');
        var btnAdmin = document.getElementById('btnAdminCuentas');
        var btnAdminTexto = document.getElementById('btnAdminCuentasTexto');
        var form = document.getElementById('loginForm');
        var loginBrand = document.getElementById('loginBrand');
        var sub = document.getElementById('loginSub');
        var campoEmail = document.getElementById('campoEmail');
        var emailInput = document.getElementById('campoEmailInput');
        var claveInput = document.getElementById('campoClave');
        var chkRecordar = document.getElementById('chkRecordar');
        var perfilMini = document.getElementById('perfilMini');
        var perfilMiniAvatar = document.getElementById('perfilMiniAvatar');
        var perfilMiniNombre = document.getElementById('perfilMiniNombre');
        var btnVolver = document.getElementById('btnVolverSelector');
        var errorDiv = document.getElementById('loginError');
        var modoAdmin = false;

        // El mensaje de error (si lo hay) es del intento anterior -- se
        // conserva solo al cargar la página tal cual vino del servidor; en
        // cuanto el usuario cambia de cuenta/vuelve al selector a propósito,
        // deja de tener sentido seguir mostrándolo.
        function ocultarError() { if (errorDiv) errorDiv.hidden = true; }

        function avatarHtml(c) {
          if (c.avatar) return '<img src="assets/avatares/' + c.avatar + '.svg" alt="">';
          return ((c.nombre || c.email || '?').trim().charAt(0) || 'U').toUpperCase();
        }

        function mostrarFormularioCompleto(emailPrefill) {
          cards.hidden = true;
          form.hidden = false;
          loginBrand.hidden = false;
          perfilMini.hidden = true;
          campoEmail.hidden = false;
          emailInput.required = true;
          emailInput.value = emailPrefill || '';
          claveInput.value = '';
          chkRecordar.checked = true;
          sub.textContent = 'Plataforma de gestión · Ingresa con tu cuenta';
          emailInput.focus();
        }

        function mostrarPassword(cuenta) {
          cards.hidden = true;
          form.hidden = false;
          loginBrand.hidden = true;
          campoEmail.hidden = true;
          emailInput.required = false;
          emailInput.value = cuenta.email;
          claveInput.value = '';
          chkRecordar.checked = true;
          perfilMini.hidden = false;
          perfilMiniAvatar.innerHTML = avatarHtml(cuenta);
          perfilMiniAvatar.style.background = cuenta.color || '#1565c0';
          perfilMiniNombre.textContent = cuenta.nombre || cuenta.email;
          sub.hidden = true;
          claveInput.focus();
        }

        function renderTarjetas() {
          var cuentas = window.MMCuentas.listar();
          if (!cuentas.length) { mostrarFormularioCompleto(''); return; }
          modoAdmin = false;
          grid.classList.remove('modo-edicion');
          btnAdminTexto.textContent = 'Administrar cuentas';
          grid.innerHTML = '';
          cuentas.forEach(function (c) {
            var div = document.createElement('div');
            div.className = 'perfil-card';
            div.innerHTML =
              '<button type="button" class="perfil-card-elegir">' +
              '<span class="perfil-card-avatar-wrap">' +
              '<span class="avatar perfil-avatar"></span>' +
              '<span type="button" class="perfil-card-quitar" title="Quitar cuenta de este dispositivo" aria-label="Quitar cuenta de este dispositivo">&times;</span>' +
              '</span>' +
              '<span class="perfil-card-nombre"></span>' +
              '</button>';
            var avatarSpan = div.querySelector('.perfil-avatar');
            avatarSpan.innerHTML = avatarHtml(c);
            avatarSpan.style.background = c.color || '#1565c0';
            div.querySelector('.perfil-card-nombre').textContent = c.nombre || c.email;
            div.querySelector('.perfil-card-elegir').addEventListener('click', function (e) {
              if (modoAdmin) return; // en modo "administrar" el clic no entra a la cuenta
              ocultarError();
              mostrarPassword(c);
            });
            div.querySelector('.perfil-card-quitar').addEventListener('click', function (e) {
              e.stopPropagation();
              window.MMCuentas.quitar(c.id);
              renderTarjetas();
            });
            grid.appendChild(div);
          });
          cards.hidden = false;
          form.hidden = true;
        }

        btnUsarOtra.addEventListener('click', function () { ocultarError(); mostrarFormularioCompleto(''); });
        btnVolver.addEventListener('click', function () {
          ocultarError();
          sub.hidden = false;
          renderTarjetas();
        });
        btnAdmin.addEventListener('click', function () {
          modoAdmin = !modoAdmin;
          grid.classList.toggle('modo-edicion', modoAdmin);
          btnAdminTexto.textContent = modoAdmin ? 'Listo' : 'Administrar cuentas';
        });

        // Si venimos de un intento fallido, se vuelve a mostrar el mismo
        // modo en el que se estaba (mini-formulario de ese perfil, o el
        // formulario completo con el correo ya escrito) en vez de saltar
        // de nuevo al selector de tarjetas.
        var intento = window.LOGIN_EMAIL_INTENTO;
        if (intento) {
          var match = window.MMCuentas.listar().filter(function (c) { return c.email === intento; })[0];
          if (match) mostrarPassword(match);
          else mostrarFormularioCompleto(intento);
        } else {
          renderTarjetas();
        }
      })();
    </script>
</body>
</html>
