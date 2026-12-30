<?php
/**
 * El modelo de IA que lee las facturas: ÚNICO lugar donde se define.
 *
 * Para cambiar el predeterminado, cambiar IA_MODELO_PREDETERMINADO. Para ofrecer
 * otro en Configuración → Inteligencia artificial, agregar su línea en IA_MODELOS.
 * El modelo debe aceptar que se le exija una herramienta concreta ("tool_choice" con
 * nombre): Opus y Sonnet desde la 5.5 lo rechazan, así que no sirven sin adaptar
 * factura_ia_llamar(). Ver web/CLAUDE.md, "Facturas: modelo de IA".
 */

const IA_MODELO_PREDETERMINADO = 'claude-haiku-5-5';

/**
 * 'precio': dólares por millón de tokens [entrada, salida], revisados el 2026-12-30 en
 * https://platform.claude.com/docs/en/about-claude/pricing (Haiku 5.5 sube a 0,50 y 2,50
 * sobre 100.000 tokens por pedido; una factura de 5 páginas no llega a 15.000).
 * 'texto': cuántos tokens usa para un mismo texto, comparado con Haiku 4.5.
 */
const IA_MODELOS = [
    'claude-haiku-5-5' => ['nombre' => 'Claude Haiku 5.5', 'precio' => [0.10, 0.50], 'texto' => 1.3],
    'claude-haiku-4-5-20251001' => ['nombre' => 'Claude Haiku 4.5 (anterior)', 'precio' => [1.0, 5.0], 'texto' => 1.0],
];

/** Dólares que costó un uso ['entrada' => tokens, 'salida' => tokens]. */
function ia_costo(string $modelo, array $uso): float
{
    [$entrada, $salida] = IA_MODELOS[$modelo]['precio'];
    return ($uso['entrada'] * $entrada + $uso['salida'] * $salida) / 1e6;
}

/**
 * Costo aproximado, en dólares, de leer una factura. Es un cálculo previo, no un cobro medido.
 * $instrucciones: todo el texto fijo que se envía. $salida: tokens de respuesta en Haiku 4.5.
 */
function ia_costo_estimado(string $modelo, string $instrucciones, int $salida, int $paginas = 1): float
{
    $texto = IA_MODELOS[$modelo]['texto'];
    return ia_costo($modelo, [
        // Unos 2,5 caracteres por token, 600 de la herramienta y hasta 1.568 por página escaneada.
        'entrada' => (int)(mb_strlen($instrucciones) / 2.5 * $texto) + 600 + $paginas * 1568,
        'salida' => (int)($salida * $texto),
    ]);
}
