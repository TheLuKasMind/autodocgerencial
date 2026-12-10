<?php

include '../base/baseFuncoes.php';
include_once '../base/ambiente.php';
header('Content-Type: application/json');

$id = $_POST['id'] ?? null;
$liberarSistema = $_POST['liberarSistema'] ?? '0';

if(empty($id)){
    echo json_encode([
        "erro" => true,
        "mensagem" => "ID da cobrança não informado"
    ]);
    exit;
}

if ($liberarSistema == '1'){
    // só libera se a cobrança estiver realmente paga no Asaas
    $retorno = Asaas_PagamentoStatus($id);
    $stPago  = $retorno['body']['status'] ?? null;
    if (!in_array($stPago, ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true)) {
        echo json_encode(["status" => $stPago ?: "PENDING", "mensagem" => "Pagamento ainda não confirmado no Asaas."]);
        exit;
    }

    // Empresa: pela referência da cobrança, pelo cliente Asaas, ou pela sessão
    $idEmpresa = 0;
    $ref = (string)($retorno['body']['externalReference'] ?? '');
    if (preg_match('/^EMP-(\d+)$/', $ref, $m)) $idEmpresa = (int)$m[1];
    if (!$idEmpresa && !empty($retorno['body']['customer'])) {
        $e = ExSqlNET("SELECT id FROM empresa WHERE id_Asaas = ? LIMIT 1", null, [$retorno['body']['customer']]);
        if (!empty($e)) $idEmpresa = (int)$e[0]['id'];
    }
    if (!$idEmpresa && !empty($_SESSION['idEmpresa'])) $idEmpresa = (int)$_SESSION['idEmpresa'];

    if (!$idEmpresa) {
        echo json_encode(["status" => "ERRO", "mensagem" => "Empresa da cobrança não encontrada."]);
        exit;
    }
    $erro = LiberarSistema($idEmpresa, $id);
    if ($erro !== "") {
        echo json_encode(["status" => "ERRO", "mensagem" => "Falha ao liberar: " . $erro]);
        exit;
    }
    $nova = ExSqlNET("SELECT ValidadePlano FROM empresa WHERE id = ?", null, [$idEmpresa]);
    $_SESSION['id_CobrancaAsaasQrCode'] = '';
    echo json_encode(["status" => "true", "validade" => $nova[0]['ValidadePlano'] ?? null]);
    exit;
}else{
    $retorno = Asaas_PagamentoStatus($id);
    $status = $retorno['body']['status'] ?? null;
}

if ($DEBUG_LOCAL == 1){
    $status = "RECEIVED";
}

echo json_encode([
    "status" => $status
]);

exit;