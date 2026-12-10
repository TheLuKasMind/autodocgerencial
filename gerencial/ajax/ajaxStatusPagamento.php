<?php

include '../base/baseFuncoes.php';
include '../base/ambiente.php';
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
    if (in_array($stPago, ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true) && !empty($_SESSION['idEmpresa'])) {
        LiberarSistema($_SESSION['idEmpresa']);
        $status = "true";
    } else {
        $status = $stPago ?: "PENDING";
    }
    echo json_encode(["status" => $status]);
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