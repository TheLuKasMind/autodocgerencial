<?php
ob_start();

require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once __DIR__ . '/../base/pdfLayout.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../frmLogin.php");
    exit;
}

$idEmpresa = $_SESSION['idEmpresa'];

function pdf($texto){
    return mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
}

/* ================= FILTROS ================= */

$statusFiltro  = $_GET['status'] ?? '';
$clienteFiltro = $_GET['cliente'] ?? '';
$repasseFiltro = $_GET['repasse'] ?? '';
$dataInicial   = $_GET['dataInicial'] ?? '';
$dataFinal     = $_GET['dataFinal'] ?? '';
$condicaoFiltro = $_GET['CondPgto'] ?? '';
$placaFiltro = $_GET['placa'] ?? '';
$statusProcessoFiltro  = $_GET['statusProcesso'] ?? '';

$where = "WHERE p.idEmpresa = ". $idEmpresa;

if ($statusFiltro !== '' && $statusFiltro !== null) {
    if ($statusFiltro ==  0){
        $where .= " AND p.Status in (0,3)";
    }else{
        $where .= " AND p.Status = '$statusFiltro'";
    }
}

if ($clienteFiltro != '') {
    // $where .= " AND p.Forcli = '$clienteFiltro'";
    if ($clienteFiltro > 0 ){
        $where .= " AND ( p.Forcli = '$clienteFiltro' OR p.ForcliRepasse = '$clienteFiltro' )";
    }
}

if ($dataInicial != '') {
    $where .= " AND CAST(p.Data AS DATE) >= '$dataInicial'";
}

if ($dataFinal != '') {
    $where .= " AND CAST(p.Data AS DATE) <= '$dataFinal'";
}

if ($condicaoFiltro != '') {
    $where .= " AND p.CondPgto = '$condicaoFiltro'";
}

if ($repasseFiltro !== '') {
    if ($repasseFiltro > 0){
        if ($repasseFiltro == 0) {
            $where .= " AND (p.ForcliRepasse = 0 OR p.ForcliRepasse IS NULL)";
        } else {
            $where .= " AND p.ForcliRepasse = '$repasseFiltro'";
        }
    }
}

$placaFiltro = trim($_GET['placa'] ?? '');

if ($placaFiltro !== '') {
    $placaFiltro = addslashes($placaFiltro);
    $where .= " AND p.PlacaVeiculo = '$placaFiltro'";
}

if ($statusProcessoFiltro  !== '' && $statusProcessoFiltro  !== null && $statusProcessoFiltro  !== '0') {
    $where .= " AND p.StatusProcesso = '$statusProcessoFiltro '";    
}

$vendedorFiltro = (int)($_GET['vendedor'] ?? 0);
if ($vendedorFiltro > 0) {
    $where .= " AND p.idVendedor = " . $vendedorFiltro;
} elseif ($vendedorFiltro === -1) {
    $where .= " AND p.idVendedor IS NULL";
}

$pedidoFiltro = $_GET['pedido'] ?? '';
if (!empty($pedidoFiltro)) {
    $pedidos = explode(',', $pedidoFiltro);
    $pedidos = array_filter(array_map('intval', $pedidos));
    if (!empty($pedidos)) {
        $lista = implode(',', $pedidos);
        $where .= " AND p.id IN ($lista)";
    }
}

/* ================= PEDIDOS ================= */

$listaPedidos = ExSqlNET("
SELECT 
    p.*,
    c.Nome AS ClienteNome,
    COALESCE(r.Nome,'') AS ClienteRepasseNome,
    CASE p.Status
        WHEN 1 THEN 'Pago'
        WHEN 2 THEN 'Orçamento'
        WHEN 0 THEN 'Em Aberto'
        WHEN 3 THEN 'Débito'
        WHEN 4 THEN 'Débito Pago'
    END AS StatusLiteral,
    CONCAT(p.ModeloVeiculo,' : ',p.CorVeiculo,' - ', p.PlacaVeiculo) As Veiculo,
    COALESCE(
        (SELECT SUM(TotalItem) 
        FROM movimentoitem 
        WHERE ControleMovimento = p.id),
        0
    ) AS Valor,
    CASE p.CondPgto 
        WHEN 1 THEN 'À Vista / Dinheiro'
        WHEN 2 THEN 'Pix'
        WHEN 3 THEN 'Cartão de Crédito'
        WHEN 4 THEN 'Cartão de Débito'
        WHEN 5 THEN 'Cheque'
        WHEN 6 THEN '30 Dias'
        WHEN 7 THEN '60 Dias'
    END AS CondPgtoLiteral
FROM movimento p
LEFT JOIN forcli c ON c.Id = p.Forcli
LEFT JOIN forcli r ON r.Id = p.ForcliRepasse
$where
ORDER BY p.id DESC
");

if (!$listaPedidos || count($listaPedidos) == 0) {
    die("Nenhum pedido encontrado.");
}

/* ================= PDF ================= */

$dataInicialBR = $dataInicial ? date('d/m/Y', strtotime($dataInicial)) : '---';
$dataFinalBR   = $dataFinal ? date('d/m/Y', strtotime($dataFinal)) : '---';

$coresStatus = [1 => 'success', 2 => 'warning', 0 => 'primary', 3 => 'danger', 4 => 'info'];

$pdf = new AdPDF('P');
$pdf->titulo    = 'Relatório de Pedidos';
$pdf->subtitulo = "Período: {$dataInicialBR} até {$dataFinalBR}";
$pdf->carregaEmpresa($idEmpresa);
$pdf->AddPage();

$somaPrevia = 0;
foreach ($listaPedidos as $pp) $somaPrevia += $pp['Valor'];
$pdf->kpis([
    ['Pedidos', (string)count($listaPedidos), 'text'],
    ['Período', "{$dataInicialBR} a {$dataFinalBR}", 'info'],
    ['Total geral', adPdfMoeda($somaPrevia), 'primary'],
]);

$totalGeral = 0;

/* ================= LOOP ================= */

foreach ($listaPedidos as $pedido) {

    $totalGeral += $pedido['Valor'];

    $itens = ExSqlNET("
        SELECT mi.*, sp.Nome
        FROM movimentoitem mi
        LEFT JOIN servprod sp ON sp.Id = mi.ServProd
        WHERE mi.ControleMovimento = ".$pedido['id']
    );

    $pdf->garanteEspaco(55);
    $pdf->secao('Pedido #' . $pedido['id'] . '  -  ' . $pedido['StatusLiteral'], adPdfMoeda($pedido['Valor']));
    $pdf->campos([
        ['Cliente', $pedido['ClienteNome']],
        ['Pagador', $pedido['ClienteRepasseNome']],
    ], 2);
    $pdf->Ln(-3);
    $pdf->campos([
        ['Data', date('d/m/Y', strtotime($pedido['Data']))],
        ['Pagamento', $pedido['CondPgtoLiteral']],
        ['Veículo', trim((string)$pedido['Veiculo'], " :-")],
        ['Situação', $pedido['StatusLiteral']],
    ], 4);

    $linhas = [];
    if ($itens) {
        foreach ($itens as $item) {
            $linhas[] = [
                (string)$item['Nome'],
                (string)$item['Qtd'],
                adPdfMoeda($item['Valor']),
                adPdfMoeda($item['TotalItem']),
            ];
        }
    }
    $cor = $coresStatus[(int)$pedido['Status']] ?? 'primary';
    $pdf->tabela(
        [['Produto', 0, 'L'], ['Qtd', 18, 'C'], ['Valor', 32, 'R'], ['Total', 34, 'R']],
        $linhas,
        ['Total do pedido', '', '', [adPdfMoeda($pedido['Valor']), $cor]]
    );
    $pdf->Ln(2);
}

/* ================= TOTAL GERAL ================= */

$pdf->resumoDireita('Total geral', adPdfMoeda($totalGeral), 'primary');

/* ================= OUTPUT ================= */

ob_end_clean();
$pdf->Output('I','RelatorioPedidos.pdf');

exit;
?>