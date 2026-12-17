<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\View;
use App\Models\CajaSesion;
use App\Models\Gasto;

/**
 * Gastos operacionales del negocio (agua, luz, gas, sueldos, arriendo...).
 * categorias() y formulario() son solo administrador ('gastos': CRUD
 * completo). panel() también la ve una vendedora con 'gastos_propios'
 * (2026-12-15) — mismo panel/vista que el admin, reutilizado tal cual, pero
 * sin el botón "+ Registrar gasto" y acotado en el Modelo a únicamente los
 * gastos que ELLA registró ($creadoPor, ver $puedeGestionar abajo); no
 * puede entrar a gasto_form.php para ver/editar/eliminar ninguno (ni propio
 * ni ajeno) — su única vía para crear un gasto nuevo es el POS ("Gasto del
 * negocio" al registrar una salida de caja, 'gastos_registrar').
 *   gastos.php              -> panel()       (dashboard del período; admin ve todo, vendedora solo lo suyo)
 *   gasto_form.php[?id=N]   -> formulario()  (crear/editar/eliminar, solo admin)
 *   categorias_gasto.php    -> categorias()  (CRUD de categorías, solo admin)
 *
 * Igual que Fiados: el código viejo no tenía CSRF en estos formularios, acá
 * se agrega. lib/gastos.php NO se toca (lo comparten home.php y
 * negocio_panel.php) — este Controlador solo envuelve esas funciones.
 */
final class GastosController extends BaseController
{
    public function panel(array $parametros = []): void
    {
        // 'gastos' = acceso completo (admin): ve todos los gastos del
        // negocio. 'gastos_propios' = solo vendedoras: mismo panel, pero
        // acotado a los gastos que ELLAS registraron (ver $creadoPor abajo)
        // — nunca los de otra vendedora ni los de un admin.
        $usuario = $this->exigirPermisoAlguno(['gastos', 'gastos_propios']);
        $puedeGestionar = \puede($usuario, 'gastos');
        require_once dirname(__DIR__, 2) . '/lib/auth.php'; // negocios_visibles()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';   // clp(), icono()

        $negocios = \negocios_visibles($usuario);
        $idsVisibles = array_map(fn($n) => (int)$n['id'], $negocios);
        $mismoNegocio = count($negocios) === 1;

        $fNegocio = Request::entero('negocio');
        if ($fNegocio && !in_array($fNegocio, $idsVisibles, true)) $fNegocio = 0;
        $hoy = date('Y-m-d');
        $fDesde = Request::get('desde');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDesde)) $fDesde = date('Y-m-01');
        $fHasta = Request::get('hasta');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fHasta)) $fHasta = $hoy;
        $fCategoria = Request::entero('categoria');

        $ids = $fNegocio ? [$fNegocio] : $idsVisibles;
        // Backend, no solo vista: una vendedora sin 'gastos' nunca recibe
        // filas de otra persona, sin importar qué filtros mande por la URL.
        $creadoPor = $puedeGestionar ? 0 : (int)$usuario['id'];

        $pagina = max(1, Request::entero('p', 1));
        $porPag = 20;
        $total = Gasto::contarListado($ids, $fDesde, $fHasta, $fCategoria, $creadoPor);
        $paginas = max(1, (int)ceil($total / $porPag));
        $pagina = min($pagina, $paginas);

        $flash = '';
        $gastos = [];
        $categorias = Gasto::categorias(false);
        if ($ids) {
            $gastos = Gasto::listado($ids, $fDesde, $fHasta, $fCategoria, $pagina, $porPag, $creadoPor);
        }

        if ($fNegocio) {
            foreach ($negocios as $n) { if ((int)$n['id'] === $fNegocio) $viendo = $n['nombre']; }
        } elseif ($mismoNegocio) {
            $viendo = $negocios[0]['nombre'];
        }
        $viendo = $viendo ?? 'Todos los negocios';

        View::render('gastos/panel', compact(
            'usuario', 'puedeGestionar', 'negocios', 'mismoNegocio', 'fNegocio', 'fDesde', 'fHasta', 'fCategoria',
            'categorias', 'flash', 'gastos', 'viendo', 'pagina', 'porPag', 'total', 'paginas'
        ));
    }

    public function formulario(array $parametros = []): void
    {
        // Exclusivo admin desde 2026-12-15 (ver lib/permisos.php):
        // crear/editar/eliminar un gasto "suelto" (no vinculado a caja) ya
        // no es parte del acceso de una vendedora — su única vía para
        // registrar un gasto nuevo es el POS ("Gasto del negocio" al hacer
        // una salida de caja, 'gastos_registrar', que no pasa por acá).
        // $puedeGestionar queda en true siempre; se conserva la variable
        // (en vez de borrarla) porque el resto del método todavía la usa
        // para distinguir crear de editar/eliminar.
        $usuario = $this->exigirPermiso('gastos');
        $puedeGestionar = \puede($usuario, 'gastos');
        require_once dirname(__DIR__, 2) . '/lib/auth.php'; // negocios_visibles(), puede_ver_negocio()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';   // icono(), parsear_monto()

        $negocios = \negocios_visibles($usuario);
        $idsVisibles = array_map(fn($n) => (int)$n['id'], $negocios);
        $categorias = Gasto::categorias(true);
        $nombreCategoria = function (int $cid) use ($categorias): string {
            foreach ($categorias as $c) { if ((int)$c['id'] === $cid) return $c['nombre']; }
            return '—';
        };
        $volverA = $puedeGestionar ? 'gastos.php' : 'home.php';

        $id = Request::entero('id');
        if ($id && !$puedeGestionar) {
            // Con permiso limitado no se puede ver/editar un gasto que ya
            // existe, ni siquiera el propio: solo se registra uno nuevo.
            \redirigir($volverA);
        }
        $gasto = [
            'negocio_id'   => $idsVisibles[0] ?? 0,
            'categoria_id' => $categorias[0]['id'] ?? 0,
            'fecha'        => date('Y-m-d'),
            'monto'        => '',
            'descripcion'  => '',
        ];

        $montoOriginal = null; // monto crudo del gasto, antes de formatearlo para el <input>
        $cajaInfo = null;      // caja/turno de origen (null = gasto manual, ver lib/pos.php::caja_de_gasto())
        if ($id) {
            $gasto = Gasto::porId($id);
            if (!$gasto || !\puede_ver_negocio($usuario, (int)$gasto['negocio_id'])) {
                \redirigir($volverA);
            }
            $montoOriginal = (float)$gasto['monto'];
            $gasto['monto'] = number_format((float)$gasto['monto'], 0, ',', '.');
            if ($gasto['caja_movimiento_id']) {
                $cajaInfo = CajaSesion::cajaDeGasto($id);
            }
        }
        $cajaAbierta = $cajaInfo !== null && $cajaInfo['estado'] === 'abierta';

        $error = '';
        $aviso = Request::get('guardado') === '1' ? 'Gasto registrado correctamente.'
            : (Request::get('actualizado') === '1' ? 'Monto actualizado correctamente.' : '');
        if (Request::metodo() === 'POST') {
            $this->verificarCsrf($id ? 'gasto_form.php?id=' . $id : 'gasto_form.php');
            $accion = Request::post('accion') ?: 'guardar';

            // Un gasto vinculado a caja exige confirmación explícita además
            // del confirm() nativo del botón — un segundo paso real, no solo
            // un clic — para "sincronizar_monto_caja" y para "eliminar"
            // cuando el gasto viene de caja (ver formulario.php).
            $confirmoCaja = Request::post('confirmar_caja') === '1';

            if ($accion === 'sincronizar_monto_caja' && $id && $puedeGestionar) {
                $nuevoMonto = \parsear_monto(Request::post('nuevo_monto'));
                if (!$cajaInfo) {
                    $error = 'Este gasto no está vinculado a ninguna caja.';
                } elseif (!$cajaAbierta) {
                    $error = 'Esta caja ya está cerrada: no se puede modificar su monto.';
                } elseif (!$confirmoCaja) {
                    $error = 'Debes confirmar que entiendes que esto también cambia el efectivo de la caja abierta.';
                } elseif ($nuevoMonto === null || $nuevoMonto <= 0) {
                    $error = 'Ingresa un monto válido mayor a 0.';
                } else {
                    try {
                        CajaSesion::actualizarMontoMovimiento($usuario, $id, $nuevoMonto);
                        \redirigir('gasto_form.php?id=' . $id . '&actualizado=1');
                    } catch (\RuntimeException $e) {
                        $error = $e->getMessage();
                    }
                }
            }

            if ($accion === 'eliminar' && $id && $puedeGestionar) {
                if ($cajaInfo) {
                    if (!$cajaAbierta) {
                        $error = 'Esta caja ya está cerrada: no se puede eliminar un gasto vinculado a ella.';
                    } elseif (!$confirmoCaja) {
                        $error = 'Debes confirmar que entiendes que esto también revierte el efectivo de la caja abierta.';
                    } else {
                        try {
                            CajaSesion::anularGastoCaja($usuario, $id);
                            \redirigir('gastos.php');
                        } catch (\RuntimeException $e) {
                            $error = $e->getMessage();
                        }
                    }
                } else {
                    Gasto::eliminar($id);
                    require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos', 'eliminar_gasto', null,
                        'Eliminó el gasto de ' . \clp($montoOriginal) . ' en ' . $nombreCategoria((int)$gasto['categoria_id'])
                            . ' del ' . \fecha_dmy($gasto['fecha']),
                        null, 'gasto', $id, (int)$gasto['negocio_id']);
                    \redirigir('gastos.php');
                }
            }

            if ($error === '' && $accion === 'guardar') {
                $datos = [
                    'negocio_id'   => Request::entero('negocio_id'),
                    'categoria_id' => Request::entero('categoria_id'),
                    // Un gasto vinculado a caja tampoco cambia de fecha por acá:
                    // "Gastos del mes" filtra por gastos.fecha pero "Ventas del
                    // mes" filtra por cortes.cerrado_en (Home::ventasPorNegocio) —
                    // si la fecha del gasto se corriera de mes, el balance de un
                    // período quedaría con el gasto pero sin la venta/turno que
                    // lo originó (y el otro período al revés), sin que nadie se
                    // diera cuenta. La fecha de un gasto de caja es siempre la
                    // del turno que lo generó.
                    'fecha'        => ($id && $cajaInfo) ? $gasto['fecha'] : Request::post('fecha'),
                    // Un gasto vinculado a caja nunca cambia de monto por acá
                    // (ni con caja abierta ni cerrada): ese cambio solo puede
                    // venir de "sincronizar_monto_caja" arriba — así ninguna
                    // acción vieja de edición puede saltarse esa restricción.
                    'monto'        => ($id && $cajaInfo) ? $montoOriginal : \parsear_monto(Request::post('monto')),
                    'descripcion'  => Request::post('descripcion'),
                ];
                $catValida = in_array($datos['categoria_id'], array_map(fn($c) => (int)$c['id'], $categorias), true);

                if (!in_array($datos['negocio_id'], $idsVisibles, true)) {
                    $error = 'Selecciona un negocio válido.';
                } elseif (!$catValida) {
                    $error = 'Selecciona una categoría válida.';
                } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datos['fecha'])) {
                    $error = 'La fecha no es válida.';
                } elseif ($datos['monto'] === null || $datos['monto'] <= 0) {
                    $error = 'Ingresa un monto válido mayor a 0.';
                } else {
                    $datos['descripcion'] = $datos['descripcion'] !== '' ? $datos['descripcion'] : null;
                    require_once dirname(__DIR__, 2) . '/lib/auditoria.php';
                    if ($id && $puedeGestionar) {
                        $antesFmt = [
                            'categoria'    => $nombreCategoria((int)$gasto['categoria_id']),
                            'fecha'        => $gasto['fecha'],
                            'descripcion'  => $gasto['descripcion'],
                        ];
                        $despuesFmt = [
                            'categoria'    => $nombreCategoria($datos['categoria_id']),
                            'fecha'        => $datos['fecha'],
                            'descripcion'  => $datos['descripcion'],
                        ];
                        $detalle = \cambios_json($antesFmt, $despuesFmt, ['categoria', 'fecha', 'descripcion']);
                        $descAud = 'Editó el gasto en ' . $despuesFmt['categoria'];
                        if (abs($montoOriginal - $datos['monto']) > 0.001) {
                            $descAud .= ' (' . \clp($montoOriginal) . ' → ' . \clp($datos['monto']) . ')';
                        }
                        Gasto::actualizar($id, $datos);
                        \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos', 'editar_gasto', null,
                            $descAud, $detalle, 'gasto', $id, (int)$gasto['negocio_id']);
                        \redirigir('gastos.php');
                    } else {
                        $nuevoId = Gasto::crear($datos, (int)$usuario['id']);
                        \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos', 'crear_gasto', null,
                            'Registró un gasto de ' . \clp($datos['monto']) . ' en ' . $nombreCategoria($datos['categoria_id']),
                            null, 'gasto', $nuevoId, $datos['negocio_id']);
                        \redirigir($puedeGestionar ? 'gastos.php' : 'gasto_form.php?guardado=1');
                    }
                }
                $gasto = array_merge($gasto, $datos);
                $gasto['monto'] = ($id && $cajaInfo) ? number_format($montoOriginal, 0, ',', '.') : Request::post('monto');
            }
        }

        $titulo = $id ? 'Editar gasto' : 'Nuevo gasto';

        View::render('gastos/formulario', compact(
            'usuario', 'negocios', 'id', 'gasto', 'categorias', 'error', 'aviso', 'titulo',
            'puedeGestionar', 'volverA', 'cajaInfo', 'cajaAbierta'
        ));
    }

    public function categorias(array $parametros = []): void
    {
        $usuario = $this->exigirPermiso('gastos');
        require_once dirname(__DIR__, 2) . '/lib/ui.php'; // icono()

        $error = '';
        if (Request::metodo() === 'POST') {
            $this->verificarCsrf('categorias_gasto.php');
            $accion = Request::post('accion');
            $cid = Request::entero('id');
            $nombre = Request::post('nombre');
            $actual = null;
            foreach (Gasto::categorias(false) as $c) { if ((int)$c['id'] === $cid) $actual = $c; }
            require_once dirname(__DIR__, 2) . '/lib/auditoria.php';

            if ($accion === 'renombrar' && $actual && Gasto::esCategoriaSistema($actual)) {
                $error = 'La categoría "Gastos de caja" es del sistema y no se puede renombrar.';
            } elseif ($accion === 'toggle' && $actual && Gasto::esCategoriaSistema($actual)) {
                $error = 'La categoría "Gastos de caja" es del sistema y no se puede desactivar.';
            } elseif ($accion === 'eliminar' && $actual && Gasto::esCategoriaSistema($actual)) {
                $error = 'La categoría "Gastos de caja" es del sistema y no se puede eliminar.';
            } elseif ($accion === 'crear' || $accion === 'renombrar') {
                if ($nombre === '') {
                    $error = 'El nombre de la categoría es obligatorio.';
                } else {
                    try {
                        if ($accion === 'crear') {
                            Gasto::crearCategoria($nombre);
                            $nuevoId = (int)\App\Core\Database::pdo()->lastInsertId();
                            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos', 'crear_categoria_gasto',
                                null, 'Creó la categoría de gasto ' . $nombre, null, 'categoria_gasto', $nuevoId, null, true);
                        } elseif ($actual) {
                            Gasto::renombrarCategoria($cid, $nombre);
                            \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos', 'renombrar_categoria_gasto',
                                null, 'Renombró la categoría de gasto "' . $actual['nombre'] . '" a "' . $nombre . '"',
                                \cambios_json(['nombre' => $actual['nombre']], ['nombre' => $nombre], ['nombre']),
                                'categoria_gasto', $cid, null, true);
                        }
                    } catch (\PDOException $e) {
                        $error = 'Ya existe una categoría con ese nombre.';
                    }
                }
            } elseif ($accion === 'toggle' && $actual) {
                Gasto::toggleCategoria($cid);
                \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos',
                    $actual['activo'] ? 'desactivar_categoria_gasto' : 'activar_categoria_gasto', null,
                    ($actual['activo'] ? 'Desactivó' : 'Activó') . ' la categoría de gasto ' . $actual['nombre'],
                    null, 'categoria_gasto', $cid, null, true);
            } elseif ($accion === 'eliminar' && $actual) {
                if (Gasto::usosDeCategoria($cid) > 0) {
                    $error = 'Esa categoría tiene gastos asociados; desactívala en lugar de borrarla.';
                } else {
                    Gasto::eliminarCategoria($cid);
                    \registrar_auditoria(\App\Core\Database::pdo(), $usuario, 'gastos', 'eliminar_categoria_gasto', null,
                        'Eliminó la categoría de gasto ' . $actual['nombre'], null, 'categoria_gasto', $cid, null, true);
                }
            }
            if ($error === '') \redirigir('categorias_gasto.php');
        }

        $categorias = Gasto::categorias(false);
        $usos = Gasto::usosPorCategoria();
        $editId = Request::entero('editar');

        View::render('gastos/categorias', compact('usuario', 'categorias', 'usos', 'editId', 'error'));
    }
}
