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

if (!$id) die("ID inválido");

/* ================= BUSCAR MULTA ================= */

$dados = ExSqlNET(
    "SELECT 
        m.*,
        c.Nome AS ClienteNome,
        c.Documento AS ClienteDocumento
     FROM multa m
     LEFT JOIN forcli c ON c.Id = m.Forcli
     WHERE m.Id = ?
       AND m.idEmpresa = ?",
    null,
    [$id, $_SESSION['idEmpresa']]
);

$dados = $dados[0] ?? null;
if (!$dados) die("Multa não encontrada");

/* ================= EMPRESA ================= */

$empresa = ExSqlNET(
    "SELECT Nome, Documento, Email FROM empresa WHERE id = ?",
    null,
    [$_SESSION['idEmpresa']]
);

$empresa = $empresa[0] ?? null;

/* ================= PDF ================= */

$pdf = new AdPDF('P');
$pdf->titulo = 'Multa de Trânsito';
$pdf->subtitulo = 'Multa nº ' . $id;
$pdf->carregaEmpresa($_SESSION['idEmpresa']);
$pdf->AddPage();

/* ================= STATUS (DESTAQUE) ================= */

$statusTexto = [
    0 => 'Em Aberto',
    1 => 'Defesa Enviada',
    2 => 'Em Recurso',
    3 => 'Deferida',
    4 => 'Indeferida',
    5 => 'Finalizada',
    6 => 'Elaboração de defesa',
    7 => 'Defesa Enviada',
    8 => 'Elaboração de recurso',
    9 => 'Recurso 1º instância enviado',
    10 => 'Recurso 2º instância enviado',
    11 => 'Suspenso'
];

$status = $statusTexto[$dados['StatusMulta']] ?? 'Não definido';

$corStatus = [0=>'warning',1=>'info',2=>'info',3=>'success',4=>'danger',5=>'success',6=>'warning',7=>'info',8=>'warning',9=>'info',10=>'info',11=>'text'];
$pdf->selo('Status: ' . $status, $corStatus[$dados['StatusMulta']] ?? 'primary', 'L');
$pdf->Ln(4);

/* ================= DADOS MULTA ================= */

$pdf->secao('Dados da Multa');
$pdf->campos([
    ['Data', !empty($dados['DataCadastro']) ? date('d/m/Y', strtotime($dados['DataCadastro'])) : ''],
    ['Série', $dados['SerieMulta']],
    ['Processo', $dados['CodigoProcesso']],
    ['Órgão', $dados['OrgaoFiscalizador']],
    ['Prazo Defesa', !empty($dados['PrazoDefesa']) ? date('d/m/Y', strtotime($dados['PrazoDefesa'])) : ''],
], 2);

/* ================= CLIENTE ================= */

$pdf->secao('Cliente');
$pdf->campos([
    ['Nome', $dados['ClienteNome']],
    ['Documento', $dados['ClienteDocumento']],
], 2);

/* ================= VEÍCULO ================= */

$pdf->secao('Veículo');
$pdf->campos([
    ['Placa', $dados['PlacaVeiculo']],
    ['Outras placas', $dados['PlacasAdicionais']],
], 2);

/* ================= FLAGS ================= */

$pdf->secao('Informações');
$pdf->campos([
    ['Auto Suspensiva', $dados['AutoSuspensiva'] ? 'SIM' : 'NÃO'],
    ['Recurso', $dados['RecursoMulta'] ? 'SIM' : 'NÃO'],
], 2);

/* ================= OBS ================= */

if (!empty($dados['Observacao'])) {
    $pdf->secao('Observações');
    $pdf->textoLivre($dados['Observacao']);
}

ob_end_clean();
$pdf->Output('I', 'multa.pdf');
exit;