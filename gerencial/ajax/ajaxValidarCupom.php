<?php
include '../base/baseFuncoes.php';
header('Content-Type: application/json');
$r = cupomValida($_POST['cupom'] ?? '');
if (!$r['ok']) { echo json_encode(['ok' => false, 'mensagem' => $r['mensagem']]); exit; }
$d = (int)$r['cupom']['Dias'];
echo json_encode(['ok' => true, 'codigo' => $r['cupom']['Codigo'], 'dias' => $d,
    'validade' => date('d/m/Y', strtotime("+$d days"))]);
