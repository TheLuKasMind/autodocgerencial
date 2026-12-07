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

/* ================= FILTROS ================= */

$statusFiltro   = $_GET['status'] ?? '';
$clienteFiltro  = $_GET['cliente'] ?? '';
$serieFiltro    = $_GET['serie'] ?? '';
$placaFiltro    = $_GET['placa'] ?? '';
$orgaoFiltro    = $_GET['orgao'] ?? '';
$processoFiltro = $_GET['processo'] ?? '';
$autoFiltro     = $_GET['auto'] ?? '';
$dataInicial    = $_GET['dataInicial'] ?? '';
$dataFinal      = $_GET['dataFinal'] ?? '';

$where = " WHERE m.idEmpresa = $idEmpresa ";

/* STATUS */
if ($statusFiltro !== '') {
    $where .= " AND m.StatusMulta = '$statusFiltro' ";
}

/* CLIENTE */
if ($clienteFiltro != '') {
    $where .= " AND m.Forcli = '$clienteFiltro' ";
}

/* SÉRIE */
if ($serieFiltro != '') {
    $where .= " AND m.SerieMulta LIKE '%$serieFiltro%' ";
}

/* PLACA */
if ($placaFiltro != '') {
    $where .= " AND m.PlacaVeiculo LIKE '%$placaFiltro%' ";
}

/* ÓRGÃO */
if ($orgaoFiltro != '') {
    $where .= " AND m.OrgaoFiscalizador LIKE '%$orgaoFiltro%' ";
}

/* PROCESSO */
if ($processoFiltro != '') {
    $where .= " AND m.CodigoProcesso LIKE '%$processoFiltro%' ";
}

/* AUTO SUSPENSIVA */
if ($autoFiltro !== '') {
    $where .= " AND m.AutoSuspensiva = '$autoFiltro' ";
}

/* DATA */
if ($dataInicial != '') {
    $where .= " AND CAST(m.DataCadastro AS DATE) >= '$dataInicial' ";
}

if ($dataFinal != '') {
    $where .= " AND CAST(m.DataCadastro AS DATE) <= '$dataFinal' ";
}

/* ================= MULTAS ================= */

$listaMultas = ExSqlNET("
    SELECT 
        m.*,
        c.Nome AS ClienteNome,
        CASE m.StatusMulta
            WHEN 0 THEN 'Em Aberto'
            WHEN 1 THEN 'Defesa Enviada'
            WHEN 2 THEN 'Em Recurso'
            WHEN 3 THEN 'Deferida'
            WHEN 4 THEN 'Indeferida'
            WHEN 5 THEN 'Finalizada'
            WHEN 6 THEN 'Elaboração de defesa'
            WHEN 7 THEN 'Defesa Enviada'
            WHEN 8 THEN 'Elaboração de recurso'
            WHEN 9 THEN 'Recurso 1º instância enviado'
            WHEN 10 THEN 'Recurso 2º instância enviado'
            WHEN 11 THEN 'Suspenso'
        ELSE 'Não Definido'
        END AS StatusLiteral,
        m.RegistroCNH,
        m.Observacao
    FROM multa m
    LEFT JOIN forcli c ON c.Id = m.Forcli
    $where
    ORDER BY m.Id DESC
");

if (!$listaMultas || count($listaMultas) == 0) {
    die("Nenhuma multa encontrada.");
}

/* ================= EMPRESA ================= */

$dadosEmpresa = ExSqlNET(
    "SELECT Nome, Documento, Email FROM empresa WHERE id = ? ",
    null,
    [$idEmpresa]
);

$dadosEmpresa = $dadosEmpresa[0] ?? null;

/* ================= TOTAIS ================= */

$totalMultas = count($listaMultas);
$totalAutoSuspensiva = 0;

foreach ($listaMultas as $multa) {
    if (($multa['AutoSuspensiva'] ?? 0) == 1) {
        $totalAutoSuspensiva++;
    }
}

/* ================= PDF ================= */

$dataInicialBR = $dataInicial ? date('d/m/Y', strtotime($dataInicial)) : '---';
$dataFinalBR   = $dataFinal ? date('d/m/Y', strtotime($dataFinal)) : '---';

$pdf = new AdPDF('L');
$pdf->titulo = 'Relatório de Multas';
$pdf->subtitulo = "Período: {$dataInicialBR} até {$dataFinalBR}";
$pdf->carregaEmpresa($idEmpresa);
$pdf->AddPage();

/* ================= FILTROS ================= */

$filtros = [['Período', "{$dataInicialBR} até {$dataFinalBR}"]];
if ($orgaoFiltro != '') $filtros[] = ['Órgão', $orgaoFiltro];
if ($placaFiltro != '') $filtros[] = ['Placa', $placaFiltro];
$pdf->secao('Filtros Aplicados');
$pdf->campos($filtros, 3);

/* ================= RESUMO ================= */

$pdf->kpis([
    ['Total de multas', (string)$totalMultas, 'primary'],
    ['Auto suspensivas', (string)$totalAutoSuspensiva, 'warning'],
    ['Demais', (string)($totalMultas - $totalAutoSuspensiva), 'info'],
]);

/* ================= LISTA ================= */

$pdf->secao('Multas', $totalMultas . ' registro(s)');
$pdf->iniciaTabela([
    ['Nº', 12, 'C'],
    ['Cadastro', 18, 'C'],
    ['Cliente', 0, 'L'],
    ['Série', 22, 'L'],
    ['Processo', 28, 'L'],
    ['Placa', 16, 'C'],
    ['Órgão', 22, 'L'],
    ['Prazo Defesa', 22, 'C'],
    ['Reg. CNH', 22, 'L'],
    ['Auto Susp.', 18, 'C'],
    ['Status', 36, 'L'],
]);

$corStatus = [0=>'warning',1=>'info',2=>'info',3=>'success',4=>'danger',5=>'success',6=>'warning',7=>'info',8=>'warning',9=>'info',10=>'info',11=>'muted'];

foreach ($listaMultas as $multa) {

    $prazo = !empty($multa['PrazoDefesa'])
        ? date('d/m/Y', strtotime($multa['PrazoDefesa']))
        : 'Não informado';

    $auto = ($multa['AutoSuspensiva'] == 1);

    $pdf->linhaTabela([
        (string)$multa['id'],
        date('d/m/Y', strtotime($multa['DataCadastro'])),
        (string)$multa['ClienteNome'],
        (string)$multa['SerieMulta'],
        (string)$multa['CodigoProcesso'],
        (string)$multa['PlacaVeiculo'],
        (string)$multa['OrgaoFiscalizador'],
        $prazo,
        (string)$multa['RegistroCNH'],
        [$auto ? 'SIM' : 'NÃO', $auto ? 'warning' : 'muted', 'B'],
        [$multa['StatusLiteral'], $corStatus[$multa['StatusMulta']] ?? 'text', 'B'],
    ]);

    /* OBSERVAÇÃO / OBS */
    $obsTxt = trim(implode(' | ', array_filter([
        trim((string)($multa['Observacao'] ?? '')),
        trim((string)($multa['Obs'] ?? '')),
    ])));
    if ($obsTxt !== '') {
        $pdf->garanteEspaco(6);
        $pdf->SetFont('Arial', 'I', 7.5);
        $pdf->cor('muted');
        $pdf->SetX($pdf->GetX() + 14);
        $pdf->MultiCell($pdf->larguraUtil() - 14, 4, adPdfTxt('Obs.: ' . $obsTxt), 0, 'L');
        $pdf->cor('text');
    }
}

$pdf->totalTabela(['', '', 'TOTAL DE MULTAS: ' . $totalMultas, '', '', '', '', '', '', (string)$totalAutoSuspensiva, 'auto suspensivas']);
$pdf->fechaTabela();

/* ================= OUTPUT ================= */

ob_end_clean();

$pdf->Output('I','RelatorioMultas.pdf');

exit;
?>