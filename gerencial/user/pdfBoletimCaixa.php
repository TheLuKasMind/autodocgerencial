<?php
ob_start();

require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';

require_once  __DIR__ .'/../base/pdfLayout.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

date_default_timezone_set('America/Sao_Paulo');

$idEmpresa   = $_SESSION['idEmpresa'];
$dataInicial = $_GET['dataInicial'] ?? date('Y-m-d');
$dataFinal   = $_GET['dataFinal'] ?? date('Y-m-d');


// ================= BUSCAR RESUMO =================
$resumo = ExSqlNET("
    SELECT 
        SUM(CASE WHEN TipoMov = 'ENTRADA' THEN Valor ELSE 0 END) entradas,
        SUM(CASE WHEN TipoMov = 'SAIDA' THEN Valor ELSE 0 END) saidas
    FROM movimentocc
    WHERE idEmpresa = ?
    AND CaixaGeral = 0
    AND DATE(Data) BETWEEN ? AND ?
", null, [$idEmpresa, $dataInicial, $dataFinal]);

$entradas = $resumo[0]['entradas'] ?? 0;
$saidas   = $resumo[0]['saidas'] ?? 0;
$saldo    = $entradas - $saidas;


// ================= BUSCAR MOVIMENTOS =================
$lista = ExSqlNET("
    SELECT Data AS Data, Descricao, Valor, TipoMov
    FROM movimentocc
    WHERE idEmpresa = ?
    AND CaixaGeral = 0
    AND DATE(Data) BETWEEN ? AND ?
    ORDER BY Data DESC
", null, [$idEmpresa, $dataInicial, $dataFinal]);


// ================= PDF =================
$pdf = new AdPDF('P');
$pdf->titulo    = 'Boletim de Caixa';
$pdf->subtitulo = 'Período: ' . date('d/m/Y', strtotime($dataInicial)) . ' a ' . date('d/m/Y', strtotime($dataFinal));
$pdf->carregaEmpresa($idEmpresa);
$pdf->SetTitle(adPdfTxt('Boletim de Caixa'));
$pdf->AddPage();

// ================= RESUMO =================
$pdf->kpis([
    ['Entradas', adPdfMoeda($entradas), 'success'],
    ['Saídas',   adPdfMoeda($saidas),   'danger'],
    ['Saldo do período', adPdfMoeda($saldo), $saldo < 0 ? 'danger' : 'primary'],
    ['Lançamentos', (string)count($lista ?: []), 'info'],
]);

// ================= MOVIMENTOS =================
$pdf->secao('Movimentos do caixa', count($lista ?: []) . ' lançamento(s)');

$linhas = [];
foreach (($lista ?: []) as $l) {
    $ent = ($l['TipoMov'] === 'ENTRADA');
    $tipoCor = $ent ? 'success' : ($l['TipoMov'] === 'SAIDA' ? 'danger' : 'muted');
    $linhas[] = [
        date('d/m/Y H:i', strtotime($l['Data'])),
        [ucfirst(mb_strtolower($l['TipoMov'] === 'SAIDA' ? 'Saída' : $l['TipoMov'], 'UTF-8')), $tipoCor, 'B'],
        $l['Descricao'],
        [($ent ? '+ ' : '- ') . adPdfMoeda($l['Valor']), $ent ? 'success' : 'danger', 'B'],
    ];
}

$pdf->tabela(
    [['Data', 32, 'L'], ['Tipo', 24, 'C'], ['Descrição', 0, 'L'], ['Valor', 34, 'R']],
    $linhas,
    ['', '', 'Saldo final do período', [adPdfMoeda($saldo), $saldo < 0 ? 'danger' : 'primary']]
);

// ================= SAÍDA =================
ob_end_clean();
$pdf->Output('I', 'Boletim_Caixa_' . date('Ymd', strtotime($dataInicial)) . '.pdf');
exit;
