<?php
/**
 * whatsWebhook.php — Webhook da API oficial do WhatsApp (Meta)
 *
 * URL para cadastrar no painel da Meta (App > WhatsApp > Configuração > Webhook):
 *   https://autodocoficial.com/gerencial/whatsWebhook.php
 * Token de verificação: valor de $GLOBALS['WHATS_WEBHOOK_TOKEN'] em base/globals.php
 * Campo a assinar: messages
 *
 * Recebe os status de entrega (enviado / entregue / lido / falhou) das mensagens do CRM
 * e atualiza o histórico (crm_lote_itens).
 */
require_once __DIR__ . '/base/connection.php';
require_once __DIR__ . '/base/baseFuncoes.php';
require_once __DIR__ . '/base/globals.php';

/* 1) Verificação inicial (GET) feita pela Meta ao salvar o webhook */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $modo      = $_GET['hub_mode'] ?? '';
    $token     = $_GET['hub_verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? '';
    if ($modo === 'subscribe' && hash_equals((string)($GLOBALS['WHATS_WEBHOOK_TOKEN'] ?? ''), (string)$token)) {
        header('Content-Type: text/plain');
        echo $challenge;
    } else {
        http_response_code(403);
        echo 'Token inválido';
    }
    exit;
}

/* 2) Eventos (POST) */
$bruto = file_get_contents('php://input');
$payload = json_decode($bruto, true);
http_response_code(200);           // a Meta reenvia se não receber 200 rapidamente
header('Content-Type: application/json');

if (!is_array($payload)) { echo '{"ok":false}'; exit; }

/* Validação opcional da assinatura (App Secret da empresa dona do número) */
$phoneId = $payload['entry'][0]['changes'][0]['value']['metadata']['phone_number_id'] ?? '';
if ($phoneId !== '') {
    configEmpresaCriaTabela();
    $cfgRow = ExSqlNET("SELECT idEmpresa FROM config_empresa WHERE WhatsPhoneNumberId=? LIMIT 1", null, [$phoneId])[0] ?? null;
    if ($cfgRow) {
        $cfg = configEmpresa($cfgRow['idEmpresa']);
        $segredo = $cfg['WhatsAppSecret'] ?? '';
        $assin   = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
        if ($segredo !== '' && !hash_equals('sha256=' . hash_hmac('sha256', $bruto, $segredo), $assin)) {
            http_response_code(401);
            echo '{"ok":false,"erro":"assinatura"}';
            exit;
        }
    }
}

try {
    $n = whatsProcessaWebhook($payload);
    echo json_encode(['ok' => true, 'atualizados' => $n]);
} catch (\Throwable $e) {
    @file_put_contents(__DIR__ . '/logs/whatsWebhook_erro.txt', date('c') . ' ' . $e->getMessage() . "\n", FILE_APPEND);
    echo '{"ok":false}';
}
