<?php
ob_start();

require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once __DIR__ . '/../base/pdfLayout.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../frmLogin.php");
    exit;
}

$id = $_GET['id'] ?? 0;

if (!$id) {
    if (!empty($GLOBALS['PEDIDO_PDF_RETORNAR'])) return; die("ID inválido");
}

/* ================= BUSCAR MOVIMENTO ================= */

$dados = ExSqlNET(
    "SELECT *,
        movimento.Id As idMovimento,
        c.Nome As ForcliNome,
        c.Documento As ForcliDocumento,
        p.Nome As PagadorNome,
        p.Documento As PagadorDocumento,
        movimento.Obs
     FROM movimento
     LEFT JOIN forcli c on c.id = movimento.Forcli
     LEFT JOIN forcli p on p.id = movimento.ForcliRepasse
     WHERE movimento.id = ?
       AND movimento.idEmpresa = ?",
    null,
    [$id, $_SESSION['idEmpresa']]
);

$dados = $dados[0] ?? null;

if (!$dados) {
    if (!empty($GLOBALS['PEDIDO_PDF_RETORNAR'])) return; die("Registro não encontrado");
}

/* ================= BUSCAR ITENS ================= */

$itens = ExSqlNET(
    "SELECT *
     FROM movimentoitem
     WHERE ControleMovimento = ?
       AND idEmpresa = ?",
    null,
    [$dados['idMovimento'], $_SESSION['idEmpresa']]
);

/* ================= PDF ================= */

$statusTexto = 'Não pago';   $statusCor = 'primary';
if ($dados['Status'] == 1) { $statusTexto = 'Pago';        $statusCor = 'success'; }
if ($dados['Status'] == 2) { $statusTexto = 'Orçamento';   $statusCor = 'warning'; }
if ($dados['Status'] == 3) { $statusTexto = 'Débito';      $statusCor = 'danger'; }
if ($dados['Status'] == 4) { $statusTexto = 'Débito pago'; $statusCor = 'info'; }

$condicoes = [
    1 => 'À Vista / Dinheiro',
    2 => 'Pix',
    3 => 'Cartão de Crédito',
    4 => 'Cartão de Débito',
    5 => 'Cheque',
    6 => '30 Dias',
    7 => '60 Dias'
];
$condicaoTexto = $condicoes[$dados['CondPgto']] ?? '-';

$statusProcesso = '-';
if ($dados['StatusProcesso'] == 1) $statusProcesso = 'Em Andamento';
if ($dados['StatusProcesso'] == 2) $statusProcesso = 'Concluído';

$pdf = new AdPDF('P');
$pdf->titulo    = ($dados['Status'] == 2) ? 'Orçamento' : 'Pedido';
$pdf->subtitulo = 'Nº ' . $dados['idMovimento'] . '  •  ' . date('d/m/Y', strtotime($dados['Data']));
$pdf->carregaEmpresa($_SESSION['idEmpresa']);
$pdf->AddPage();

/* ===== Status ===== */
$pdf->selo($statusTexto, $statusCor, 'R');
$pdf->Ln(1);

/* ===== Dados gerais ===== */
$pdf->secao('Dados gerais');
$pdf->campos([
    ['Número do pedido', $dados['idMovimento']],
    ['Data', date('d/m/Y', strtotime($dados['Data']))],
    ['Data de pagamento', !empty($dados['DataPgto']) ? date('d/m/Y', strtotime($dados['DataPgto'])) : ''],
    ['Condição de pagamento', $condicaoTexto],
    ['Andamento do processo', $statusProcesso],
    ['Situação', $statusTexto],
], 3);

/* ===== Cliente ===== */
$pdf->secao('Cliente');
$cli = [
    ['Cliente', $dados['ForcliNome']],
    ['Documento', $dados['ForcliDocumento']],
];
if (!empty($dados['PagadorNome'])) {
    $cli[] = ['Responsável financeiro', $dados['PagadorNome']];
    $cli[] = ['Documento do responsável', $dados['PagadorDocumento']];
}
$pdf->campos($cli, 2);

/* ===== Veículo ===== */
if (
    !empty($dados['ModeloVeiculo']) ||
    !empty($dados['PlacaVeiculo']) ||
    !empty($dados['CorVeiculo'])
) {
    $pdf->secao('Dados do veículo');
    $pdf->campos([
        ['Modelo', $dados['ModeloVeiculo']],
        ['Cor', $dados['CorVeiculo']],
        ['Placa', $dados['PlacaVeiculo']],
    ], 3);
}

/* ===== Itens ===== */
$totalGeral = 0;
$linhas = [];
foreach ($itens as $item) {
    $qtd   = floatval($item['Qtd']);
    $valor = floatval($item['Valor']);
    $total = floatval($item['TotalItem']);
    $totalGeral += $total;
    $linhas[] = [
        (string)$item['Descricao'],
        number_format($qtd, 0, ',', '.'),
        adPdfMoeda($valor),
        adPdfMoeda($total),
    ];
}

$pdf->secao('Itens do pedido', count($linhas) . ' item(ns)');
$pdf->tabela(
    [['Descrição', 0, 'L'], ['Qtd', 18, 'C'], ['Valor unit.', 32, 'R'], ['Total', 34, 'R']],
    $linhas
);
$pdf->resumoDireita('Total geral', adPdfMoeda($totalGeral), 'primary');

/* ===== Observações ===== */
if (!empty($dados['Obs'])) {
    $pdf->secao('Observações');
    $pdf->textoLivre($dados['Obs']);
}

/* ===== Assinatura ===== */
$pdf->assinatura('Assinatura do Cliente', (string)$dados['ForcliNome']);

$pdf->Ln(6);
$pdf->SetFont('Arial', 'I', 9);
$pdf->cor('muted');
$pdf->Cell(0, 5, adPdfTxt('Obrigado pela preferência!'), 0, 1, 'C');

/* ================= SAÍDA ================= */

ob_end_clean();

/* Modo "retornar": usado pelo envio por WhatsApp (pedidoPdfBytes) — devolve o PDF em memória */
if (!empty($GLOBALS['PEDIDO_PDF_RETORNAR'])) {
    $GLOBALS['PEDIDO_PDF_BYTES'] = $pdf->Output('S');
    $GLOBALS['PEDIDO_PDF_NOME']  = (($dados['Status'] == 2) ? 'Orcamento' : 'Pedido') . '_' . $dados['idMovimento'] . '.pdf';
    return;
}

$pdf->Output('I', 'pedido.pdf');

exit;
?>