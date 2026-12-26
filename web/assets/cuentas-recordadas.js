/**
 * Perfiles recordados para el login (2026-12-25), 100% en el navegador:
 * localStorage, nunca el servidor. Solo guarda {id, email, nombre, avatar,
 * color} -- JAMAS una contraseña ni un identificador de sesión. Lo usan
 * tanto login.php (listar/guardar/quitar, elegir perfil) como
 * lib/ui.php::cabecera_dashboard() (sincronizar nombre/avatar en cada
 * página, para que un cambio de avatar se refleje sin tener que volver a
 * marcar "recordar").
 */
window.MMCuentas = (function () {
    var CLAVE = 'mm_cuentas_recordadas';
    var MAX_CUENTAS = 8;

    function listar() {
        try {
            var datos = JSON.parse(localStorage.getItem(CLAVE) || '[]');
            return Array.isArray(datos) ? datos : [];
        } catch (e) {
            return [];
        }
    }

    function persistir(lista) {
        try {
            localStorage.setItem(CLAVE, JSON.stringify(lista));
        } catch (e) { /* localStorage lleno/deshabilitado: no romper el login por esto */ }
    }

    /** Guarda (o actualiza) una cuenta recordada -- la deja primera en la lista. */
    function guardar(perfil) {
        if (!perfil || !perfil.id || !perfil.email) return;
        var lista = listar().filter(function (c) { return c.id !== perfil.id; });
        lista.unshift({
            id: perfil.id,
            email: perfil.email,
            nombre: perfil.nombre || perfil.email,
            avatar: perfil.avatar || null,
            color: perfil.color || null
        });
        if (lista.length > MAX_CUENTAS) lista = lista.slice(0, MAX_CUENTAS);
        persistir(lista);
    }

    /** Actualiza nombre/avatar/color/email de una cuenta YA recordada -- nunca agrega una nueva sola. */
    function sincronizar(perfil) {
        if (!perfil || !perfil.id) return;
        var lista = listar();
        var i = -1;
        for (var k = 0; k < lista.length; k++) if (lista[k].id === perfil.id) { i = k; break; }
        if (i === -1) return;
        lista[i] = {
            id: perfil.id,
            email: perfil.email || lista[i].email,
            nombre: perfil.nombre || lista[i].nombre,
            avatar: perfil.avatar || null,
            color: perfil.color || null
        };
        persistir(lista);
    }

    /** Quita una cuenta de este dispositivo -- nunca borra al usuario del sistema. */
    function quitar(id) {
        persistir(listar().filter(function (c) { return c.id !== id; }));
    }

    return { listar: listar, guardar: guardar, sincronizar: sincronizar, quitar: quitar };
})();
