<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Models\Gasto;
use App\Models\Home;
use App\Models\Usuario;

/**
 * Tablero de mando. Cruza Ingresos (cortes), Fiados, Facturas y Gastos para
 * dar el estado de los negocios de un vistazo. Todo respeta los permisos del
 * rol y el alcance por negocios visibles; las secciones aparecen según
 * corresponda.
 *   home.php -> index()
 */
final class HomeController extends BaseController
{
    public function index(array $parametros = []): void
    {
        $usuario = $this->exigirSesion();
        require_once dirname(__DIR__, 2) . '/lib/auth.php'; // negocios_visibles(), puede()
        require_once dirname(__DIR__, 2) . '/lib/ui.php';   // clp(), icono(), fecha_dmy()

        // Una cuenta de representante de proveedor (Etapa 2 de Proveedores)
        // nunca debe ver el dashboard de la casa: ni el tablero ni el menú
        // lateral completo le dicen nada ni le sirven. Esto cubre tanto el
        // redirect post-login como cualquier rebote de exigirPermiso() desde
        // un módulo sin acceso (BaseController), porque ambos caen en home.php.
        if (($usuario['rol'] ?? '') === 'representante') {
            \redirigir('portal_proveedor.php');
        }

        // Home propio para vendedoras (Fase 1 de "Home vendedores", ver
        // web/CLAUDE.md): pantalla aparte, centrada en SUS ventas
        // personales. Corta acá, antes de calcular nada del tablero de
        // admin de abajo (KPIs financieros del negocio, alertas, etc.) —
        // ese camino queda intacto, sin tocarlo.
        if (($usuario['rol'] ?? '') === 'vendedor') {
            $this->homeVendedor($usuario);
            return;
        }

        $verFacturas = \puede($usuario, 'facturas');
        $verFiados   = \puede($usuario, 'fiados');
        $verIngresos = \puede($usuario, 'ingresos');
        $verGastos   = \puede($usuario, 'gastos');

        $negocios = \negocios_visibles($usuario);
        $ids = array_map(fn($n) => (int)$n['id'], $negocios);
        $nNegocios = count($negocios);

        // Rango del mes en curso y del mes anterior (para comparativa)
        $inicioMes = date('Y-m-01');
        $hoy = date('Y-m-d');
        $inicioMesAnt = date('Y-m-01', strtotime('first day of last month'));
        $finMesAnt = date('Y-m-t', strtotime('last day of last month'));
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                  'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $mesNombre = $meses[(int)date('n')] . ' ' . date('Y');

        // --- Métricas por negocio (este mes) ---
        $ventasNeg = []; $comprasNeg = []; $gastosNeg = [];
        if ($ids && $verIngresos) $ventasNeg = Home::ventasPorNegocio($ids, $inicioMes, $hoy);
        if ($ids && $verFacturas) $comprasNeg = Home::comprasPorNegocio($ids, $inicioMes, $hoy);
        $nGastosMes = 0;
        if ($ids && $verGastos) {
            $gastosNeg = Gasto::porNegocio($ids, $inicioMes, $hoy);
            [, $nGastosMes] = Gasto::totalYCantidad($ids, $inicioMes, $hoy);
        }

        // Totales (KPIs) derivados de los mapas por negocio
        $ventasMes = array_sum($ventasNeg);
        $comprasMes = array_sum(array_column($comprasNeg, 'm'));
        $nFacturasMes = array_sum(array_column($comprasNeg, 'n'));
        $gastosMes = array_sum($gastosNeg);

        // Ventas del mes anterior (para la comparativa de la tarjeta destacada)
        $ventasMesAnt = ($ids && $verIngresos) ? Home::ventasTotal($ids, $inicioMesAnt, $finMesAnt) : 0.0;
        $varVentas = $ventasMesAnt > 0 ? (($ventasMes - $ventasMesAnt) / $ventasMesAnt * 100) : null;

        // Ventas por día del mes (gráfico)
        $porDia = ($ids && $verIngresos) ? Home::ventasPorDia($ids, $inicioMes, $hoy) : [];

        // --- Requiere atención (desglosado por negocio) ---
        $nombreNeg = [];
        foreach ($negocios as $n) $nombreNeg[(int)$n['id']] = $n['nombre'];
        $multiNeg = $nNegocios > 1;

        $facturasRevisarNeg = ($ids && $verFacturas) ? Home::facturasPorRevisarPorNegocio($ids) : [];
        $correosError = ($ids && $verIngresos) ? Home::correosErrorCount($ids) : 0;
        $fiadosNeg = ($ids && $verFiados) ? Home::fiadosConDeudaPorNegocio($ids) : [];

        $alertas = [];
        foreach ($facturasRevisarNeg as $nid => $cnt) {
            if ($cnt <= 0) continue;
            $alertas[] = ['modulo' => 'facturas', 'color' => 'modulo-naranjo',
                'titulo' => "$cnt factura(s) por revisar",
                'desc'   => ($multiNeg ? $nombreNeg[$nid] . ' · ' : '') . 'Baja confianza; revísalas para confirmarlas.',
                'link'   => 'panel_facturas.php'];
        }
        if ($correosError > 0) $alertas[] = [
            'modulo' => 'ingresos', 'color' => 'modulo-azul',
            'titulo' => "$correosError corte(s) sin procesar",
            'desc'   => 'Llegaron por correo pero no se pudieron leer.',
            'link'   => 'ingresos.php'];
        foreach ($fiadosNeg as $nid => $d) {
            if ($d['n'] <= 0) continue;
            $alertas[] = ['modulo' => 'fiados', 'color' => 'modulo-morado',
                'titulo' => $d['n'] . ' cliente(s) con deuda',
                'desc'   => ($multiNeg ? $nombreNeg[$nid] . ' · ' : '') . 'Por cobrar: ' . (\clp($d['monto']) ?: '$0'),
                'link'   => 'fiados.php'];
        }

        // --- KPIs (cada uno con el color de su valor) ---
        $kpis = [];
        if ($verIngresos) $kpis[] = ['Ventas del mes', \clp($ventasMes) ?: '$0', 'color' => 'valor-azul', 'borde' => 't-azul', 'destacado' => true, 'comp' => $varVentas, 'link' => 'ingresos.php'];
        if ($verGastos)   $kpis[] = ['Gastos del mes', \clp($gastosMes) ?: '$0', 'color' => 'valor-rojo', 'borde' => 't-rojo', 'sub' => $nGastosMes . ' gasto(s)', 'link' => 'gastos.php'];
        if ($verFacturas) $kpis[] = ['Compras del mes', \clp($comprasMes) ?: '$0', 'color' => 'valor-naranjo', 'borde' => 't-naranjo', 'sub' => $nFacturasMes . ' factura(s)', 'link' => 'panel_facturas.php'];
        if ($verIngresos && $verGastos) {
            $balanceMes = $ventasMes - $comprasMes - $gastosMes;
            $kpis[] = ['Balance del mes', \clp($balanceMes) ?: '$0',
                       'color' => $balanceMes >= 0 ? 'valor-verde' : 'valor-rojo',
                       'borde' => $balanceMes >= 0 ? 't-verde' : 't-rojo',
                       'sub'   => 'ventas − compras − gastos'];
        }

        // --- Accesos directos a Herramientas (los 4 más usados, sin Base de Datos) ---
        $herramientas = [];
        if (\puede($usuario, 'herramientas')) {
            $herramientas = [
                ['codigo-barras', 'Consultar Catálogo', 'herramienta_catalogo.php'],
                ['calculadora',   'Contador de Caja',   'herramienta_caja.php'],
                ['etiqueta',      'Gestor de Etiquetas', 'herramienta_etiquetas.php'],
                ['oferta',        'Etiquetas de Ofertas', 'herramienta_ofertas.php'],
            ];
        }

        View::render('home/index', compact(
            'usuario', 'verFacturas', 'verFiados', 'verIngresos', 'verGastos',
            'negocios', 'nNegocios', 'mesNombre', 'meses',
            'ventasNeg', 'comprasNeg', 'gastosNeg', 'porDia',
            'kpis', 'herramientas', 'alertas', 'multiNeg'
        ));
    }

    /**
     * Home del vendedor (Fase 1 de "Home vendedores", ver web/CLAUDE.md):
     * SUS ventas personales (hoy/semana/mes/año, ventas.usuario_id = el
     * cajero que las hizo, nunca el total del negocio) comparadas contra el
     * mismo tramo de días del período anterior (para que el % nunca
     * compare un período parcial contra uno completo) + el mismo panel de
     * "Requiere atención" y los mismos accesos a Herramientas de siempre.
     * Vive aparte de index() a propósito: cero riesgo de tocar el Home de
     * administrador, que sigue siendo exactamente el método de arriba.
     */
    private function homeVendedor(array $usuario): void
    {
        $ahora = time();
        $hoy = date('Y-m-d', $ahora);
        $diaHoy = (int)date('j', $ahora);
        $mesHoy = (int)date('n', $ahora);
        $anioHoy = (int)date('Y', $ahora);

        // Saludo según la hora + una frase motivadora que rota por día del
        // año (sin guardar nada: dos vendedoras ven la misma frase el mismo
        // día, y cambia sola al día siguiente).
        $hora = (int)date('G', $ahora);
        $saludoHora = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
        $frases = [
            'Un buen día para vender con una sonrisa.',
            'Cada venta cuenta — ¡vamos por más!',
            'Tu esfuerzo de hoy se nota en los números de mañana.',
            'Un cliente bien atendido siempre vuelve.',
            'Paso a paso se llega lejos. ¡Éxito hoy!',
            'Hoy es un buen día para superarte.',
            'La constancia es el secreto de los mejores resultados.',
        ];
        $frase = $frases[(int)date('z', $ahora) % count($frases)];

        // --- Rangos: "hasta ahora" de cada período ---
        $inicioSemana = date('Y-m-d', strtotime('monday this week', $ahora));
        $inicioMes = sprintf('%04d-%02d-01', $anioHoy, $mesHoy);
        $inicioAnio = sprintf('%04d-01-01', $anioHoy);

        // --- Mismo tramo de días, pero del período anterior equivalente
        // (usado por el gráfico de evolución más abajo, para que el período
        // anterior quede alineado por día-del-mes con el actual) ---
        $inicioSemanaAnt = date('Y-m-d', strtotime($inicioSemana . ' -7 days'));
        $tsMesAnt = strtotime('first day of last month', $ahora);
        $anioMesAnt = (int)date('Y', $tsMesAnt);
        $mesMesAnt = (int)date('n', $tsMesAnt);
        $inicioMesAnt = sprintf('%04d-%02d-01', $anioMesAnt, $mesMesAnt);
        $anioAnt = $anioHoy - 1;

        // --- Negocios visibles para esta vendedora (acota tanto "Requiere
        // atención" como el nuevo "Podio de vendedores" más abajo) ---
        $negocios = \negocios_visibles($usuario);
        $ids = array_map(fn($n) => (int)$n['id'], $negocios);

        // --- Mis ventas (siempre ventas.usuario_id = este vendedor) ---
        $uid = (int)$usuario['id'];
        $ventasHoy = Home::misVentas($uid, $hoy, $hoy);
        $ventasSemana = Home::misVentas($uid, $inicioSemana, $hoy);
        $ventasMes = Home::misVentas($uid, $inicioMes, $hoy);

        // --- Meta mensual de ventas (Fase 4): columna única `usuarios.meta_mensual`
        // (NULL = sin meta, oculta toda la sección), configurada solo por un
        // admin desde Usuarios → Editar usuario. Se reutiliza $ventasMes, ya
        // calculado arriba -- "reiniciar al empezar el mes" no necesita
        // ningún código propio: $ventasMes YA es "ventas de ESTE mes a la
        // fecha", así que al cruzar a un mes nuevo vuelve solo a $0 contra la
        // misma meta configurada.
        $metaMensual = Usuario::porId($uid)['meta_mensual'] ?? null;
        $meta = null;
        if ($metaMensual !== null && (float)$metaMensual > 0) {
            $metaMensual = (float)$metaMensual;
            $meta = [
                'objetivo'   => $metaMensual,
                'vendido'    => $ventasMes,
                'porcentaje' => $ventasMes / $metaMensual * 100,
                'restante'   => max(0.0, $metaMensual - $ventasMes),
                'superado'   => max(0.0, $ventasMes - $metaMensual),
                'cumplida'   => $ventasMes >= $metaMensual,
            ];
        }

        // --- Gráfico de evolución + Mi actividad (Fase 2): un selector de
        // período (semana/mes/año) comparte los dos bloques, así que acá se
        // calculan los 3 juntos y el navegador alterna cuál mostrar sin
        // recargar la página. A diferencia de las tarjetas de arriba (que
        // comparan contra un tramo RECORTADO del período anterior, para que
        // el % nunca sea engañoso), el gráfico compara contra el período
        // anterior COMPLETO — acá no hay un solo número que pueda
        // malinterpretarse, así que mostrar el mes/año anterior entero da
        // más información visual, no menos.
        $hastaSemanaAntCompleta = date('Y-m-d', strtotime($inicioSemanaAnt . ' +6 days'));
        $hastaMesAntCompleto = date('Y-m-t', strtotime($inicioMesAnt));
        $hastaAnioAntCompleto = sprintf('%04d-12-31', $anioAnt);

        $graficoVentas = [
            'semana' => $this->serieGraficoDiaria($uid, $inicioSemana, $hoy, $inicioSemanaAnt, $hastaSemanaAntCompleta, true),
            'mes'    => $this->serieGraficoDiaria($uid, $inicioMes, $hoy, $inicioMesAnt, $hastaMesAntCompleto, false),
            'anio'   => $this->serieGraficoAnual($uid, $anioHoy, $anioAnt, $mesHoy),
        ];

        $actividad = [
            'semana' => $this->miActividad($uid, $inicioSemana, $hoy),
            'mes'    => $this->miActividad($uid, $inicioMes, $hoy),
            'anio'   => $this->miActividad($uid, $inicioAnio, $hoy),
        ];

        // --- Mi mejor día (reemplaza al panel "Récords personales": ahora
        // es la 4ª tarjeta de "Mi actividad", arriba) — récord histórico
        // completo, puede incluir el día de hoy si hoy ya es la mejor marca.
        $mejorDiaFila = Home::misMejoresDias($uid, 1);
        $miMejorDia = $mejorDiaFila ? ['fecha' => $mejorDiaFila[0]['d'], 'valor' => (float)$mejorDiaFila[0]['v']] : null;

        // --- Podio de vendedores: reemplaza al panel "Récords personales".
        // Ranking (no personal, entre compañeras del mismo negocio) por
        // monto vendido — mismos 3 períodos que el gráfico de arriba, el
        // navegador alterna cuál mostrar con su propio selector (por
        // defecto "mes"). Home::podioVendedores() ya excluye anuladas y
        // cualquier rol que no sea vendedor.
        $podio = [
            'semana' => Home::podioVendedores($ids, $inicioSemana, $hoy),
            'mes'    => Home::podioVendedores($ids, $inicioMes, $hoy),
            'anio'   => Home::podioVendedores($ids, $inicioAnio, $hoy),
        ];

        // --- Reconocimientos automáticos (Fase 3): "evitar felicitaciones
        // engañosas" -- una felicitación de récord solo aparece si YA
        // existía una marca previa que superar (nunca felicita por la
        // primera venta de la historia, que "ganaría" trivialmente contra
        // un $0 que no significa nada).
        $mejorDiaPrevio = Home::misMejorDiaAntesDe($uid, $hoy);
        $mejorSemanaPrevia = Home::misMejorSemanaAntesDe($uid, $inicioSemana);
        $mejorMesPrevioValor = Home::misMejorMesAntesDe($uid, sprintf('%04d-%02d', $anioHoy, $mesHoy));

        $reconocimientos = [];
        if ($mejorDiaPrevio > 0 && $ventasHoy > $mejorDiaPrevio) {
            $reconocimientos[] = ['icono' => 'trofeo', 'texto' => '¡Nuevo récord de ventas en un día! Superaste tu marca anterior de '
                . \clp($mejorDiaPrevio) . ' con ' . \clp($ventasHoy) . ' hoy.'];
        }
        if ($mejorSemanaPrevia > 0 && $ventasSemana > $mejorSemanaPrevia) {
            $reconocimientos[] = ['icono' => 'trofeo', 'texto' => '¡Nuevo récord de ventas en una semana! Superaste tu marca anterior de '
                . \clp($mejorSemanaPrevia) . ' con ' . \clp($ventasSemana) . ' esta semana.'];
        }
        if ($mejorMesPrevioValor > 0 && $ventasMes > $mejorMesPrevioValor) {
            $reconocimientos[] = ['icono' => 'trofeo', 'texto' => '¡Nuevo récord de ventas en un mes! Superaste tu marca anterior de '
                . \clp($mejorMesPrevioValor) . ' con ' . \clp($ventasMes) . ' este mes.'];
        }
        // Reconocimientos de actividad: reusan el mismo conteo semanal de
        // "Mi actividad" de arriba (Fase 2) — cero consultas nuevas.
        $actSemana = $actividad['semana'];
        if ($actSemana['productos'] > 0) {
            $reconocimientos[] = ['icono' => 'productos', 'texto' => 'Agregaste ' . $actSemana['productos'] . ' producto(s) nuevo(s) esta semana.'];
        }
        if ($actSemana['precios'] > 0) {
            $reconocimientos[] = ['icono' => 'precios', 'texto' => 'Actualizaste ' . $actSemana['precios'] . ' precio(s) esta semana.'];
        }
        if ($actSemana['facturas'] > 0) {
            $reconocimientos[] = ['icono' => 'facturas', 'texto' => 'Registraste ' . $actSemana['facturas'] . ' factura(s) esta semana.'];
        }

        // --- Requiere atención: misma lógica que el tablero de admin
        // (Home::facturasPorRevisarPorNegocio/fiadosConDeudaPorNegocio),
        // acotada a los negocios que esta vendedora puede ver. Se duplica
        // acá a propósito en vez de reusar index(): así un ajuste futuro al
        // Home de administrador nunca arrastra un cambio de comportamiento
        // a este.
        $verFacturas = \puede($usuario, 'facturas');
        $verFiados = \puede($usuario, 'fiados');
        $multiNeg = count($negocios) > 1;
        $nombreNeg = [];
        foreach ($negocios as $n) $nombreNeg[(int)$n['id']] = $n['nombre'];

        $facturasRevisarNeg = ($ids && $verFacturas) ? Home::facturasPorRevisarPorNegocio($ids) : [];
        $fiadosNeg = ($ids && $verFiados) ? Home::fiadosConDeudaPorNegocio($ids) : [];

        $alertas = [];
        foreach ($facturasRevisarNeg as $nid => $cnt) {
            if ($cnt <= 0) continue;
            $alertas[] = ['modulo' => 'facturas', 'color' => 'modulo-naranjo',
                'titulo' => "$cnt factura(s) por revisar",
                'desc'   => ($multiNeg ? $nombreNeg[$nid] . ' · ' : '') . 'Baja confianza; revísalas para confirmarlas.',
                'link'   => 'panel_facturas.php'];
        }
        foreach ($fiadosNeg as $nid => $d) {
            if ($d['n'] <= 0) continue;
            $alertas[] = ['modulo' => 'fiados', 'color' => 'modulo-morado',
                'titulo' => $d['n'] . ' cliente(s) con deuda',
                'desc'   => ($multiNeg ? $nombreNeg[$nid] . ' · ' : '') . 'Por cobrar: ' . (\clp($d['monto']) ?: '$0'),
                'link'   => 'fiados.php'];
        }

        // --- Accesos directos a Herramientas: los mismos 4 de siempre ---
        $herramientas = [];
        if (\puede($usuario, 'herramientas')) {
            $herramientas = [
                ['codigo-barras', 'Consultar Catálogo', 'herramienta_catalogo.php'],
                ['calculadora',   'Contador de Caja',   'herramienta_caja.php'],
                ['etiqueta',      'Gestor de Etiquetas', 'herramienta_etiquetas.php'],
                ['oferta',        'Etiquetas de Ofertas', 'herramienta_ofertas.php'],
            ];
        }

        View::render('home/vendedor', compact(
            'usuario', 'uid', 'saludoHora', 'frase', 'alertas', 'herramientas',
            'graficoVentas', 'actividad', 'miMejorDia', 'podio', 'reconocimientos', 'meta'
        ));
    }

    /**
     * Serie diaria actual vs. anterior para el gráfico de evolución (Fase 2)
     * — sirve tanto a "semana" (siempre 7 días) como a "mes" (28-31 días,
     * según el mes). Si el mes actual y el anterior tienen distinto largo
     * (ej. febrero vs. enero), las dos series igual quedan alineadas por
     * día-del-mes: al que le faltan días de más, esos quedan `null` (el
     * gráfico no dibuja ahí, en vez de inventar un cero). Un día de la
     * serie ACTUAL que todavía no ocurre (más adelante que hoy) también
     * queda `null` — nunca se dibuja como si ya se supiera que fue $0.
     */
    private function serieGraficoDiaria(int $uid, string $desde, string $hasta, string $desdeAnt, string $hastaAnt, bool $etiquetaSemana): array
    {
        $mapaPorDia = static function (int $uid, string $desde, string $hasta): array {
            $mapa = [];
            foreach (Home::misVentasPorDia($uid, $desde, $hasta) as $f) $mapa[$f['d']] = (float)$f['v'];
            return $mapa;
        };
        $mapAct = $mapaPorDia($uid, $desde, $hasta);
        $mapAnt = $mapaPorDia($uid, $desdeAnt, $hastaAnt);

        $nAct = (int)round((strtotime($hasta) - strtotime($desde)) / 86400) + 1;
        $nAnt = (int)round((strtotime($hastaAnt) - strtotime($desdeAnt)) / 86400) + 1;
        $n = max($nAct, $nAnt);
        $hoy = date('Y-m-d');
        $diasSemana = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

        $etiquetas = []; $actual = []; $anterior = []; $fechasActual = []; $fechasAnterior = [];
        for ($i = 0; $i < $n; $i++) {
            $etiquetas[] = $etiquetaSemana ? $diasSemana[$i % 7] : (string)($i + 1);
            if ($i < $nAct) {
                $f = date('Y-m-d', strtotime("$desde +$i days"));
                $actual[] = $f <= $hoy ? ($mapAct[$f] ?? 0.0) : null;
                $fechasActual[] = \fecha_dmy($f);
            } else { $actual[] = null; $fechasActual[] = null; }
            if ($i < $nAnt) {
                $f = date('Y-m-d', strtotime("$desdeAnt +$i days"));
                $anterior[] = $mapAnt[$f] ?? 0.0;
                $fechasAnterior[] = \fecha_dmy($f);
            } else { $anterior[] = null; $fechasAnterior[] = null; }
        }
        return compact('etiquetas', 'actual', 'anterior', 'fechasActual', 'fechasAnterior');
    }

    /** Igual que serieGraficoDiaria() pero por mes (año actual vs. año anterior, 12 puntos fijos). */
    private function serieGraficoAnual(int $uid, int $anioAct, int $anioAnt, int $mesHoy): array
    {
        $mapAct = []; foreach (Home::misVentasPorMes($uid, "$anioAct-01-01", "$anioAct-12-31") as $f) $mapAct[$f['m']] = (float)$f['v'];
        $mapAnt = []; foreach (Home::misVentasPorMes($uid, "$anioAnt-01-01", "$anioAnt-12-31") as $f) $mapAnt[$f['m']] = (float)$f['v'];
        $mesesCorto = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

        $etiquetas = []; $actual = []; $anterior = []; $fechasActual = []; $fechasAnterior = [];
        for ($m = 1; $m <= 12; $m++) {
            $etiquetas[] = $mesesCorto[$m - 1];
            $claveAct = sprintf('%04d-%02d', $anioAct, $m);
            $claveAnt = sprintf('%04d-%02d', $anioAnt, $m);
            $actual[] = $m <= $mesHoy ? ($mapAct[$claveAct] ?? 0.0) : null;
            $anterior[] = $mapAnt[$claveAnt] ?? 0.0;
            $fechasActual[] = $m <= $mesHoy ? ($mesesCorto[$m - 1] . ' ' . $anioAct) : null;
            $fechasAnterior[] = $mesesCorto[$m - 1] . ' ' . $anioAnt;
        }
        return compact('etiquetas', 'actual', 'anterior', 'fechasActual', 'fechasAnterior');
    }

    /** "Mi actividad" (Fase 2) en un rango: productos nuevos, precios realmente modificados y facturas registradas. */
    private function miActividad(int $uid, string $desde, string $hasta): array
    {
        return [
            'productos' => Home::misProductosNuevos($uid, $desde, $hasta),
            'precios'   => Home::misPreciosModificados($uid, $desde, $hasta),
            'facturas'  => Home::misFacturasRegistradas($uid, $desde, $hasta),
        ];
    }
}
