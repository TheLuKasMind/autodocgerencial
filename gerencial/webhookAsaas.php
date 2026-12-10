<?php
/**
 * webhookAsaas.php — Webhook de pagamentos do Asaas (renovação de plano)
 *
 * Cadastrar no painel do Asaas (Integrações > Webhooks > Adicionar):
 *   URL:   https://autodocoficial.com/gerencial/webhookAsaas.php
 *   Token de autenticação: valor de $GLOBALS['ASAAS_WEBHOOK_TOKEN'] em base/globals.php
 *   Eventos: PAYMENT_RECEIVED e PAYMENT_CONFIRMED
 *   Versão da API: v3 | Tipo de envio: sequencial
 *
 * Só renova cobranças de RENOVAÇÃO (externalReference = "EMP-<idEmpresa>").
 * Os dados do payload não são confiados: a cobrança é consultada de novo na API do Asaas.
 * LiberarSistema() é idempotente por cobrança, então polling da tela + webhook não somam 2x.
 */
require_once __DIR__ . '/base/connection.php';
require_once __DIR__ . '/base/baseFuncoes.php';
require_once __DIR__ . '/base/globals.php';

header('Content-Type: application/json');

function whAsaasLog($msg) {
    $dir = __DIR__ . '/logs';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($dir . '/webhookAsaas.log', date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL, FILE_APPEND);
}
function whAsaasResp($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') whAsaasResp(405, ['erro' => 'Método não permitido']);

/* 1) Autenticação pelo token enviado pelo Asaas no header asaas-access-token */
$tokenEsperado = (string)($GLOBALS['ASAAS_WEBHOOK_TOKEN'] ?? '');
$tokenRecebido = (string)($_SERVER['HTTP_ASAAS_ACCESS_TOKEN'] ?? '');
if ($tokenEsperado === '' || !hash_equals($tokenEsperado, $tokenRecebido)) {
    whAsaasLog('Token inválido de ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
    whAsaasResp(401, ['erro' => 'Token inválido']);
}

/* 2) Payload */
$payload = json_decode(file_get_contents('php://input'), true);
$evento  = $payload['event'] ?? '';
$idCob   = $payload['payment']['id'] ?? '';

if (!in_array($evento, ['PAYMENT_RECEIVED', 'PAYMENT_CONFIRMED'], true) || $idCob === '') {
    whAsaasResp(200, ['ok' => true, 'ignorado' => $evento]); // outros eventos: só confirma recebimento
}

/* 3) Confirma na API (não confia no payload) */
$ret = Asaas_PagamentoStatus($idCob);
$pg  = $ret['body'] ?? [];
$st  = $pg['status'] ?? '';
if (!in_array($st, ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true)) {
    whAsaasLog("$evento $idCob status na API = " . ($st ?: 'erro HTTP ' . ($ret['status_code'] ?? '?')));
    // 500 faz o Asaas reenviar mais tarde se foi falha de comunicação
    whAsaasResp(empty($st) ? 500 : 200, ['ok' => false, 'status' => $st]);
}

/* 4) Só cobranças de renovação */
$ref = (string)($pg['externalReference'] ?? '');
if (!preg_match('/^EMP-(\d+)$/', $ref, $m)) {
    whAsaasLog("$evento $idCob sem referência de renovação ($ref) — ignorado");
    whAsaasResp(200, ['ok' => true, 'ignorado' => 'nao_e_renovacao']);
}
$idEmpresa = (int)$m[1];

/* 5) Segurança extra: o cliente da cobrança tem que ser o da empresa */
$emp = ExSqlNET("SELECT id, id_Asaas FROM empresa WHERE id = ? LIMIT 1", null, [$idEmpresa]);
if (empty($emp)) {
    whAsaasLog("$idCob empresa $idEmpresa não encontrada");
    whAsaasResp(200, ['ok' => false, 'erro' => 'empresa nao encontrada']);
}
if (!empty($emp[0]['id_Asaas']) && !empty($pg['customer']) && $emp[0]['id_Asaas'] !== $pg['customer']) {
    whAsaasLog("$idCob cliente {$pg['customer']} difere do da empresa $idEmpresa ({$emp[0]['id_Asaas']}) — ignorado");
    whAsaasResp(200, ['ok' => false, 'erro' => 'cliente divergente']);
}

/* 6) Libera (idempotente) */
$erro = LiberarSistema($idEmpresa, $idCob);
if ($erro !== '') {
    whAsaasLog("$idCob ERRO ao liberar empresa $idEmpresa: $erro");
    whAsaasResp(500, ['ok' => false, 'erro' => 'falha ao liberar']); // Asaas tenta de novo
}
$nova = ExSqlNET("SELECT ValidadePlano FROM empresa WHERE id = ?", null, [$idEmpresa]);
whAsaasLog("$evento $idCob empresa $idEmpresa liberada até " . ($nova[0]['ValidadePlano'] ?? '?'));
whAsaasResp(200, ['ok' => true]);
