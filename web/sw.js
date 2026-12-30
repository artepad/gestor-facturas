/* Service worker de la pantalla de venta (pos.php).
 *
 * REGLA DE ORO: solo se mete con la pantalla de venta y sus archivos. Todo lo
 * demás del sitio (home, facturas, fiados, gastos...) pasa de largo sin tocar,
 * para que un error acá no pueda romper el resto de la web.
 *
 * Estrategia:
 *   - pos.php            red primero, y si no hay internet, la última copia
 *                        guardada (así la caja abre igual sin conexión)
 *   - CSS / íconos / JS  copia guardada primero (son estáticos, van rapidísimo)
 *   - pos_api.php        NUNCA se guarda: cobrar y buscar siempre van a la red
 *   - cualquier otra URL no se toca
 *
 * Ver web/POS_DISENO.md (Etapa 3).
 */

// Subir esta versión invalida la caché anterior y fuerza la actualización.
const VERSION = 'pos-v5';
// Si el servidor no contesta en este plazo y hay una copia guardada, la caja
// abre con la copia en vez de quedar en blanco.
const ESPERA_PANTALLA = 8000;
const ESTATICOS = [
    'assets/estilo.css',
    'assets/pos-temas.css',
    'assets/reportes.css',
    'assets/pos-cobrar.css',
    'assets/pos-icono.svg',
    'assets/zxing.min.js',
    'manifest.webmanifest',
];

// ---------- Instalación: guarda el CSS y los íconos ----------
self.addEventListener('install', (e) => {
    e.waitUntil(
        caches.open(VERSION)
            .then((c) => c.addAll(ESTATICOS.map((u) => new Request(u, { cache: 'reload' }))))
            // Si algo no se pudo guardar, no se aborta la instalación: la app
            // igual funciona, solo que sin esa pieza en caché.
            .catch(() => {})
            .then(() => self.skipWaiting())
    );
});

// ---------- Activación: borra las cachés viejas ----------
self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys()
            // Antes de borrar una caché vieja se rescata su copia de la pantalla de
            // venta: si no, tras actualizar no habría con qué abrir sin internet.
            .then((ks) => Promise.all(ks.filter((k) => k !== VERSION && k.startsWith('pos-'))
                .map((k) => rescatarPantalla(k).then(() => caches.delete(k)))))
            .then(() => self.clients.claim())
    );
});

function rescatarPantalla(cacheVieja) {
    return Promise.all([caches.open(cacheVieja), caches.open(VERSION)]).then(([vieja, nueva]) =>
        vieja.keys().then((ks) => Promise.all(ks.filter((r) => esPantallaVenta(new URL(r.url))).map((r) =>
            nueva.match(r).then((ya) => ya || vieja.match(r).then((res) => nueva.put(r, res)))
        )))
    ).catch(() => {});
}

/** ¿Es un archivo estático de los que guardamos? */
function esEstatico(url) {
    return /\/assets\/(estilo\.css|pos-temas\.css|reportes\.css|pos-cobrar\.css|pos-icono\.svg|zxing\.min\.js)$/.test(url.pathname)
        || /\/manifest\.webmanifest$/.test(url.pathname);
}

/** ¿Es la pantalla de venta? */
function esPantallaVenta(url) {
    return /\/pos\.php$/.test(url.pathname);
}

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;              // cobrar y demás: sin tocar

    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;   // nada de otros sitios

    // El API jamás se cachea: si no hay internet debe fallar de verdad para
    // que la caja lo sepa y guarde la venta en su cola local.
    if (/\/pos_api\.php$/.test(url.pathname)) return;

    if (esEstatico(url)) {
        // Copia guardada primero; si no está, se pide y se guarda.
        e.respondWith(
            caches.match(req).then((hit) => hit || fetch(req).then((res) => {
                const copia = res.clone();
                caches.open(VERSION).then((c) => c.put(req, copia)).catch(() => {});
                return res;
                // Sin internet y sin esa versión exacta (?v=...): sirve la que haya.
            }).catch(() => caches.match(req, { ignoreSearch: true }).then((hit2) => hit2 || Response.error())))
        );
        return;
    }

    if (esPantallaVenta(url)) {
        // Red primero (para traer las ventas y promos al día); si no hay
        // internet, se abre la última copia guardada.
        const copiaGuardada = () => caches.match(req).then((hit) => hit || caches.match(req, { ignoreSearch: true }));
        const deLaRed = fetch(req).then((res) => {
            if (res && res.ok) {
                const copia = res.clone();
                caches.open(VERSION).then((c) => c.put(req, copia)).catch(() => {});
            }
            return res;
        });
        const plazo = new Promise((ok) => setTimeout(ok, ESPERA_PANTALLA))
            .then(copiaGuardada).then((hit) => hit || deLaRed);
        e.respondWith(
            Promise.race([deLaRed, plazo])
                // Un servidor caído a medias (502, 503, 504) también cuenta como caído.
                .then((res) => (res && res.status >= 502 && res.status <= 504 ? copiaGuardada().then((hit) => hit || res) : res))
                .catch(() => copiaGuardada().then((hit) => hit || Response.error()))
        );
        return;
    }

    // Todo lo demás del sitio: el service worker no interviene.
});
