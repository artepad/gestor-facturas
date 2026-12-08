/**
 * Puente mínimo entre una página de Reposición embebida en el iframe del POS
 * y la ventana que la contiene (Fase 5). Se carga en TODAS las pantallas
 * embebidas, incluidas Recibidas/Realizadas (que no cargan reposicion.js ni
 * reposicion_detalle.js y no tienen nada propio que guardar) -- por eso vive
 * en su propio archivo en vez de duplicarse en esos dos.
 *
 * window.REPO_EMBEBIDO lo marca la vista (solo cuando ?embebido=1 vino del
 * iframe del POS, nunca en el módulo independiente). Se carga SIEMPRE
 * después de reposicion.js/reposicion_detalle.js (ver el orden de <script>
 * en las vistas) para que, si alguno de esos definió su propio manejador de
 * Escape para cerrar una ventana secundaria propia primero, ese handler ya
 * haya corrido (y llamado stopImmediatePropagation) antes que el de acá.
 *
 * Protocolo postMessage (mismo origen siempre; se valida origin y source):
 *  - padre -> iframe: {tipo:'reposicion-flush'} pide guardar cualquier
 *    cambio pendiente antes de cambiar de pestaña, cerrar o navegar afuera
 *    del iframe. Esta página responde
 *    {tipo:'reposicion-flush-resultado', ok, error?}. reposicion.js /
 *    reposicion_detalle.js registran su propio guardado vía
 *    window.REPO_FLUSH = function () { return promesa }; si esta pantalla no
 *    tiene nada pendiente (ej. Recibidas/Realizadas), se responde ok de inmediato.
 *  - iframe -> padre: {tipo:'reposicion-cerrar'} cuando Escape no cerró
 *    ninguna ventana secundaria propia (ver reposicion.js/reposicion_detalle.js).
 */
(function () {
    'use strict';
    if (!window.REPO_EMBEBIDO || window.parent === window) return;

    function mensajeValido(e) {
        return e.origin === window.location.origin && e.source === window.parent;
    }

    window.addEventListener('message', function (e) {
        if (!mensajeValido(e) || !e.data || e.data.tipo !== 'reposicion-flush') return;
        var flush = (typeof window.REPO_FLUSH === 'function') ? window.REPO_FLUSH() : Promise.resolve();
        Promise.resolve(flush).then(function () {
            window.parent.postMessage({ tipo: 'reposicion-flush-resultado', ok: true }, window.location.origin);
        }).catch(function (err) {
            window.parent.postMessage({
                tipo: 'reposicion-flush-resultado', ok: false,
                error: (err && err.message) || 'No se pudo guardar un cambio pendiente.'
            }, window.location.origin);
        });
    });

    // Si ningún modal propio consumió el Escape primero (ver el comentario
    // de cabecera), se le pide al POS que cierre el modal principal.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || e.defaultPrevented) return;
        window.parent.postMessage({ tipo: 'reposicion-cerrar' }, window.location.origin);
    });
})();
