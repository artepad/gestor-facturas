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
 *
 * Fase 6B (sincronización en vivo, reutilizando el mismo sondeo de Fase 6A
 * -- "una única consulta" cuando está embebido, como pidió el dueño):
 *  - iframe -> padre: {tipo:'reposicion-vigilar', solicitudId, version, lista}
 *    se manda UNA vez al cargar, si la página de adentro dejó
 *    window.REPO_SYNC_VIGILAR (el "pedido actual"/una solicitud abierta en
 *    reposicion.js/reposicion_detalle.js) o window.REPO_SYNC_LISTA (una
 *    pestaña Recibidas/Realizadas/Todas en reposicion_lista.js). El padre
 *    (ver pos/index.php) guarda esto y lo manda en SU PROPIO sondeo -- el
 *    iframe nunca arranca un sondeo propio.
 *  - padre -> iframe: {tipo:'reposicion-novedades', datos} reenvía tal cual
 *    la respuesta completa que el padre ya recibió de su sondeo (mismo
 *    objeto que consume avisarIframe() en reposicion_notificaciones.js) --
 *    se reparte como un evento local 'repo-novedades' para que
 *    reposicion.js/reposicion_detalle.js/reposicion_lista.js lo consuman
 *    con el mismo código que usan cuando sondean ellos mismos (standalone).
 */
(function () {
    'use strict';
    if (!window.REPO_EMBEBIDO || window.parent === window) return;

    function mensajeValido(e) {
        return e.origin === window.location.origin && e.source === window.parent;
    }

    window.addEventListener('message', function (e) {
        if (!mensajeValido(e) || !e.data) return;
        if (e.data.tipo === 'reposicion-flush') {
            var flush = (typeof window.REPO_FLUSH === 'function') ? window.REPO_FLUSH() : Promise.resolve();
            Promise.resolve(flush).then(function () {
                window.parent.postMessage({ tipo: 'reposicion-flush-resultado', ok: true }, window.location.origin);
            }).catch(function (err) {
                window.parent.postMessage({
                    tipo: 'reposicion-flush-resultado', ok: false,
                    error: (err && err.message) || 'No se pudo guardar un cambio pendiente.'
                }, window.location.origin);
            });
            return;
        }
        if (e.data.tipo === 'reposicion-novedades') {
            document.dispatchEvent(new CustomEvent('repo-novedades', { detail: e.data.datos }));
        }
    });

    if (window.REPO_SYNC_VIGILAR) {
        window.parent.postMessage({
            tipo: 'reposicion-vigilar',
            solicitudId: window.REPO_SYNC_VIGILAR.solicitudId,
            version: window.REPO_SYNC_VIGILAR.version
        }, window.location.origin);
    }
    if (window.REPO_SYNC_LISTA) {
        window.parent.postMessage({ tipo: 'reposicion-vigilar', lista: true }, window.location.origin);
    }

    // Si ningún modal propio consumió el Escape primero (ver el comentario
    // de cabecera), se le pide al POS que cierre el modal principal.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || e.defaultPrevented) return;
        window.parent.postMessage({ tipo: 'reposicion-cerrar' }, window.location.origin);
    });
})();
