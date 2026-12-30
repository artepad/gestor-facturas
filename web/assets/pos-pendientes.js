/**
 * Ventas pendientes de subir + comunicación con el servidor del POS.
 *
 * Lo comparten la pantalla de venta (pos.php) y Caja (caja.php): las dos leen la
 * misma cola guardada en este equipo. Ver web/CLAUDE.md "Protección de las
 * ventas pendientes".
 *
 * REGLA DE ORO: una venta sale de la cola SOLO cuando el servidor confirma que
 * quedó registrada o resguardada para revisión. Cualquier otra respuesta la deja
 * donde está. Nunca se decide por el texto del mensaje de error.
 */
(function (raiz, fabrica) {
    var m = fabrica(raiz);
    if (typeof module === 'object' && module.exports) module.exports = m;
    else raiz.MMPendientes = m;
})(typeof self !== 'undefined' ? self : this, function (raiz) {
    'use strict';

    var DB_NOMBRE = 'minimark-pos', DB_VERSION = 2;
    var CLAVE_RESPALDO = 'minimark-cola-respaldo';
    // Fallas del servidor (error interno) antes de pedirle que resguarde la venta
    // para revisión en vez de seguir intentando registrarla.
    var MAX_FALLOS = 5;

    // ================= Comunicación =================

    /**
     * Error con su clase, para decidir qué hacer sin adivinar por el texto:
     *   red       no hubo respuesta (sin internet, servidor caído)
     *   tiempo    el servidor no respondió dentro del plazo
     *   servidor  respondió, pero con una falla suya (500, página rara)
     *   sesion    hay que volver a entrar (401/403)
     *   caja      no hay una caja abierta
     *   rechazo   entendió el pedido y dijo que no (dato inválido)
     *   cancelado lo canceló la propia pantalla
     */
    function crearError(tipo, mensaje, estado, datos) {
        var e = new Error(mensaje);
        e.tipo = tipo;
        e.estado = estado || 0;
        e.datos = datos || null;
        if (tipo === 'cancelado') e.name = 'AbortError';
        return e;
    }

    /** ¿No se logró hablar con Minimark? (no es culpa de los datos enviados) */
    function sinRespuesta(e) {
        return !!e && (e.tipo === 'red' || e.tipo === 'tiempo'
            || (e.tipo === 'servidor' && (e.estado === 502 || e.estado === 503 || e.estado === 504 || !e.datos)));
    }

    /**
     * fetch con plazo máximo y errores clasificados.
     * op: { metodo, cuerpo (objeto), espera (ms; 0 = sin límite), senal }
     * Devuelve { datos, respuesta }.
     */
    function pedir(url, op) {
        op = op || {};
        var f = { method: op.metodo || 'GET', headers: { 'Content-Type': 'application/json' }, cache: 'no-store' };
        if (op.cuerpo) f.body = JSON.stringify(op.cuerpo);
        var control = typeof AbortController === 'function' ? new AbortController() : null;
        var vencio = false, reloj = null;
        if (control) {
            f.signal = control.signal;
            if (op.senal) {
                if (op.senal.aborted) control.abort();
                else op.senal.addEventListener('abort', function () { control.abort(); });
            }
        }
        // El plazo cubre también la lectura del cuerpo: una descarga que se
        // queda a la mitad cuenta como "no respondió".
        var trabajo = raiz.fetch(url, f).then(function (r) {
            return r.text().then(function (txt) {
                var j = null;
                try { j = JSON.parse(txt); } catch (_) { j = null; }
                if (!j || typeof j !== 'object') {
                    throw crearError('servidor', 'El servidor respondió algo inesperado.', r.status);
                }
                if (r.ok && !j.error) return { datos: j, respuesta: r };
                var msg = j.error || ('Error ' + r.status), tipo = 'rechazo';
                if (r.status === 401 || r.status === 403) tipo = 'sesion';
                else if (j.sin_caja) tipo = 'caja';
                else if (r.status >= 500 || r.status === 408 || r.status === 429) tipo = 'servidor';
                throw crearError(tipo, msg, r.status, j);
            });
        });
        var plazo = new Promise(function (_, no) {
            if (!op.espera) return;
            reloj = setTimeout(function () {
                vencio = true;
                no(crearError('tiempo', 'El servidor de Minimark no responde.'));
                if (control) control.abort();
            }, op.espera);
        });
        return Promise.race([trabajo, plazo]).then(function (r) {
            clearTimeout(reloj); return r;
        }, function (e) {
            clearTimeout(reloj);
            if (e && e.tipo) throw e;
            if (vencio) throw crearError('tiempo', 'El servidor de Minimark no responde.');
            if (e && e.name === 'AbortError') throw crearError('cancelado', 'Cancelado.');
            throw crearError('red', 'No se pudo conectar con el servidor de Minimark.');
        });
    }

    // ================= Almacén local =================

    // Si el navegador no abre la base en este plazo (otra pestaña la tiene
    // trabada, disco con problemas), se sigue sin ella en vez de quedar esperando.
    var ESPERA_DB = 4000;

    function abrirDB() {
        return new Promise(function (ok, err) {
            var r = raiz.indexedDB.open(DB_NOMBRE, DB_VERSION), vencio = false;
            var reloj = setTimeout(function () {
                vencio = true;
                err(new Error('El almacén de este navegador no responde.'));
            }, ESPERA_DB);
            r.onupgradeneeded = function (e) {
                var db = e.target.result;
                if (!db.objectStoreNames.contains('productos')) db.createObjectStore('productos', { keyPath: 'codigo' });
                if (!db.objectStoreNames.contains('meta')) db.createObjectStore('meta', { keyPath: 'k' });
                // Cola de ventas hechas sin internet, esperando subir.
                if (!db.objectStoreNames.contains('cola')) db.createObjectStore('cola', { keyPath: 'uuid' });
            };
            r.onsuccess = function () {
                clearTimeout(reloj);
                if (vencio) { r.result.close(); return; }
                // Nunca trabar a otra pestaña que necesite actualizar la base.
                r.result.onversionchange = function () { r.result.close(); };
                ok(r.result);
            };
            r.onerror = function () { clearTimeout(reloj); err(r.error); };
        });
    }

    /** Ejecuta `fn(almacen)` en una transacción y la cierra. Espera a que quede
     *  escrita en el disco (durability strict), por si se corta la luz. */
    function enCola(modo, fn) {
        return abrirDB().then(function (db) {
            return new Promise(function (ok, err) {
                var t;
                try { t = db.transaction('cola', modo, { durability: 'strict' }); }
                catch (_) { t = db.transaction('cola', modo); }
                var r = fn(t.objectStore('cola'));
                t.oncomplete = function () { db.close(); ok(r && r.result); };
                t.onerror = t.onabort = function () { db.close(); err(t.error || new Error('No se pudo guardar.')); };
            });
        });
    }

    // Respaldo de emergencia: si el almacén principal falla (disco lleno, base
    // dañada), la venta se guarda en localStorage antes que perderse.
    function leerRespaldo() {
        try { return JSON.parse(raiz.localStorage.getItem(CLAVE_RESPALDO) || '[]') || []; }
        catch (_) { return []; }
    }
    function escribirRespaldo(lista) {
        if (!lista.length) { raiz.localStorage.removeItem(CLAVE_RESPALDO); return; }
        raiz.localStorage.setItem(CLAVE_RESPALDO, JSON.stringify(lista));
    }

    /** Guarda (o actualiza) una venta. Falla solo si no se pudo en NINGÚN lado. */
    function guardar(item) {
        return enCola('readwrite', function (s) { return s.put(item); }).catch(function () {
            escribirRespaldo(leerRespaldo().filter(function (v) { return v.uuid !== item.uuid; }).concat([item]));
        }).then(function () { return true; });
    }

    /** Todas las pendientes, de la más antigua a la más nueva. */
    function leer() {
        return enCola('readonly', function (s) { return s.getAll(); }).catch(function (e) {
            var r = leerRespaldo();
            if (r.length) return r;
            throw e;      // "no se pudo leer" no es lo mismo que "no hay ninguna"
        }).then(function (lista) {
            var vistos = {};
            return (lista || []).concat(leerRespaldo()).filter(function (v) {
                if (!v || vistos[v.uuid]) return false;
                vistos[v.uuid] = true;
                return true;
            }).sort(function (a, b) { return String(a.creado || '').localeCompare(String(b.creado || '')); });
        });
    }

    function borrar(uuid) {
        try { escribirRespaldo(leerRespaldo().filter(function (v) { return v.uuid !== uuid; })); } catch (_) {}
        return enCola('readwrite', function (s) { return s.delete(uuid); });
    }

    // ================= Entre pestañas =================

    /**
     * Ejecuta `fn` sin que otra pestaña haga lo mismo a la vez. Con
     * `sinEsperar`, si otra ya lo está haciendo devuelve null en el acto.
     */
    function conCandado(nombre, fn, sinEsperar) {
        var l = raiz.navigator && raiz.navigator.locks;
        if (!l) return Promise.resolve().then(fn);   // navegador antiguo: el servidor igual evita duplicados
        return l.request(nombre, { ifAvailable: !!sinEsperar }, function (candado) {
            return candado ? fn() : null;
        });
    }

    // ================= Sincronización =================

    function confirmada(r, uuid) {
        return !!r && r.ok === true && (r.uuid === undefined || r.uuid === uuid)
            && (r.revision === true || !!(r.venta && r.venta.id));
    }

    /** 30 s, 1 min, 2 min... hasta 15 min entre intentos de una misma venta. */
    function proximoIntento(fallos) {
        return Date.now() + Math.min(900000, 30000 * Math.pow(2, Math.max(0, fallos - 1)));
    }

    /**
     * Intenta subir las pendientes, de a una y en orden. Una venta con problemas
     * NO detiene a las demás; solo se corta si de verdad no hay con quién hablar
     * (sin conexión, sesión vencida o caja cerrada).
     *
     * enviar(payload): Promise con la respuesta de 'cobrar'.
     * op.forzar: no esperar el plazo de las que ya fallaron.
     *
     * Devuelve { subidas, revision, fallidas, corte, ocupado }.
     */
    function sincronizar(enviar, op) {
        op = op || {};
        var res = { subidas: 0, revision: 0, fallidas: 0, corte: null, mensaje: '', ocupado: false };
        return conCandado('minimark-cola', function () {
            return leer().then(function (cola) {
                return cola.reduce(function (cadena, v) {
                    return cadena.then(function () {
                        if (res.corte) return;
                        if (!op.forzar && v.proximo && v.proximo > Date.now()
                            && v.proximo < Date.now() + 1000000) return;   // el tope evita quedar esperando si se corrigió el reloj
                        return enviarUna(v, enviar, res);
                    });
                }, Promise.resolve());
            }).then(function () { return res; });
        }, true).then(function (r) {
            if (r) return r;
            res.ocupado = true;
            return res;
        });
    }

    /** ¿No tiene sentido seguir con las demás ahora? (un 500 puntual sí deja seguir) */
    function cortaTodo(e) { return e.tipo === 'cancelado' || (sinRespuesta(e) && e.estado !== 500); }

    function enviarUna(v, enviar, res) {
        function intentar(extra) {
            return Promise.resolve().then(function () {
                return enviar(Object.assign({}, v.payload, { diferida: true }, extra));
            }).then(function (r) {
                if (!confirmada(r, v.uuid)) throw crearError('servidor', 'El servidor no confirmó la venta.', 200, r || {});
                return borrar(v.uuid).then(function () {
                    if (r.revision) res.revision++; else res.subidas++;
                });
            });
        }
        return intentar(null).catch(function (e) {
            // Primero SIEMPRE se intenta registrar. Solo si vuelve a fallar una
            // venta que ya falló varias veces se pide dejarla en revisión: así
            // una caída larga del servidor no manda ventas buenas a revisión.
            if (cortaTodo(e) || e.tipo === 'sesion' || e.tipo === 'caja' || !requiereRevision(v)) throw e;
            return intentar({ resguardar: true, motivo_caja: String(e.message || '').slice(0, 200) });
        }).catch(function (e) {
            if (cortaTodo(e)) { res.corte = 'conexion'; res.mensaje = e.message; return; }
            if (e.tipo === 'sesion' || e.tipo === 'caja') { res.corte = e.tipo; res.mensaje = e.message; return; }
            // Falla de ESTA venta: se conserva, se anota y se sigue con las demás.
            res.fallidas++;
            v.fallos = (v.fallos || 0) + 1;
            v.error = String(e.message || 'Error').slice(0, 200);
            v.ultimo = new Date().toISOString();
            v.proximo = proximoIntento(v.fallos);
            if (e.tipo === 'rechazo') v.revisar = true;
            return guardar(v).catch(function () {});
        });
    }

    // ================= Para mostrar =================

    function totalDe(v) {
        return ((v.payload && v.payload.pagos) || []).reduce(function (s, p) { return s + Number(p.monto || 0); }, 0);
    }
    /** ¿Ya falló por algo que no es la conexión? */
    function requiereRevision(v) { return !!v.revisar || (v.fallos || 0) >= MAX_FALLOS; }

    function resumen(lista) {
        var r = { total: lista.length, monto: 0, revisar: 0, pendientes: 0 };
        lista.forEach(function (v) {
            r.monto += totalDe(v);
            if (requiereRevision(v)) r.revisar++; else r.pendientes++;
        });
        return r;
    }

    return {
        MAX_FALLOS: MAX_FALLOS, crearError: crearError, sinRespuesta: sinRespuesta, pedir: pedir,
        abrirDB: abrirDB, guardar: guardar, leer: leer, borrar: borrar, conCandado: conCandado,
        sincronizar: sincronizar, totalDe: totalDe, requiereRevision: requiereRevision, resumen: resumen
    };
});
