/**
 * Aviso de salida (Integración Caja <-> Asistencia <-> Cierre de sesión):
 * mientras haya una caja abierta o una jornada de asistencia activa, avisa
 * con el diálogo nativo del navegador (beforeunload) si se cierra la
 * pestaña/ventana, se recarga o se escribe otra dirección -- pero NO
 * durante la navegación normal dentro de Minimark (un clic en cualquier
 * link o el envío de un formulario cuenta como eso, y no lo dispara).
 * Nunca cierra nada sola, solo avisa; nada se pierde si el usuario fuerza
 * el cierre de todos modos (ver lib/ui.php::estado_pendiente_salida()).
 *
 * Cada página que lo necesita define `window.AVISO_SALIDA` ANTES de este
 * script (lib/ui.php::cabecera_dashboard() para todo el panel, y
 * app/views/pos/index.php por su cuenta -- arma su propio <head> aparte).
 */
(function () {
    var cfg = window.AVISO_SALIDA;
    if (!cfg) return;

    var navegandoInterno = false;
    function marcarNavegacionInterna() {
        navegandoInterno = true;
        // Si de verdad hubo una navegación, la pestaña ya se está
        // descargando para cuando este timeout llegaría a correr -- nunca
        // llega a ejecutarse. Si no hubo navegación real (ej. un botón que
        // solo abre un modal), simplemente se limpia la marca enseguida.
        setTimeout(function () { navegandoInterno = false; }, 300);
    }
    document.addEventListener('click', function (e) {
        if (e.target.closest('a[href], button[type="submit"], input[type="submit"]')) {
            marcarNavegacionInterna();
        }
    }, true);
    document.addEventListener('submit', marcarNavegacionInterna, true);

    window.addEventListener('beforeunload', function (e) {
        if (navegandoInterno) return;
        if (!cfg.caja_abierta && !cfg.jornada_activa) return;
        e.preventDefault();
        e.returnValue = '';
    });
})();
