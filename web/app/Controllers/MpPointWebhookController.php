<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\MpPointOrden;
use App\Models\NegocioMercadoPago;

/**
 * Recibe las notificaciones Webhook de Mercado Pago Point (ver
 * web/CLAUDE.md, "Mercado Pago Point"). Sin sesión -- lo llama el servidor
 * de Mercado Pago, no un navegador con sesión abierta: la autenticación acá
 * es la firma x-signature, no el login del panel.
 *
 * Nunca confía en el status que venga en el payload de la notificación:
 * valida la firma y, recién si es válida, vuelve a consultar la orden
 * directo a la API (GET /v1/orders/{id}) para quedarse con el estado
 * REAL -- la propia documentación de Mercado Pago recomienda este patrón
 * ("Order (Mercado Pago)" + consulta de confirmación).
 */
final class MpPointWebhookController
{
    public function index(array $parametros = []): void
    {
        require_once dirname(__DIR__, 2) . '/lib/db.php';
        require_once dirname(__DIR__, 2) . '/lib/mercadopago_point.php';

        // "data.id"/"type" llegan como query string -- ojo que PHP cambia los
        // puntos por guiones bajos en $_GET (gotcha conocido): por eso se lee
        // "data_id", nunca "data.id". El cuerpo JSON (si vino) es la fuente
        // más confiable y no tiene ese problema.
        $cuerpo = json_decode((string)file_get_contents('php://input'), true);
        $dataId = (string)($cuerpo['data']['id'] ?? $_GET['data_id'] ?? '');
        $tipo = (string)($cuerpo['type'] ?? $_GET['type'] ?? '');
        $xSignature = (string)($_SERVER['HTTP_X_SIGNATURE'] ?? '');
        $xRequestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;

        if ($tipo !== 'order' || $dataId === '' || $xSignature === '') {
            http_response_code(200); // notificación que no nos interesa: 200 para que MP no reintente
            echo 'ignorado';
            return;
        }

        // La orden ya debe existir localmente (la creó 'punto_enviar_cobro'
        // antes de mandarla a la API) -- si no existe, no hay negocio al que
        // atribuirle el secreto de Webhooks, así que no hay nada que validar.
        $orden = MpPointOrden::porOrderId($dataId);
        if (!$orden) {
            http_response_code(200);
            echo 'orden desconocida';
            return;
        }

        $config = \cargar_config();
        $secreto = NegocioMercadoPago::webhookSecretPlano((int)$orden['negocio_id'], $config);
        if (!$secreto || !\mpp_validar_firma_webhook($xSignature, $xRequestId, $dataId, $secreto)) {
            http_response_code(401);
            echo 'firma invalida';
            return;
        }

        MpPointOrden::refrescar($orden, true);
        MpPointOrden::derivarDeCajasCerradas(false);

        http_response_code(200);
        echo 'ok';
    }
}
