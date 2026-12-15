<?php
ob_start();
error_reporting(0);

require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once __DIR__ . '/../base/pdfLayout.php';

$idEmpresa = $_SESSION['idEmpresa'];

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    exit;
}

$idEmpresa = $_SESSION['idEmpresa'];
$clienteFiltro = $_GET['cliente'] ?? '';
$dataHoje = date('Y-m-d');
$dataInicial = $_GET['dataInicial'] ?? $dataHoje;
$dataFinal   = $_GET['dataFinal'] ?? $dataHoje;

$statusFiltro = $_GET['status'] ?? '';
$tipoPesquisa = $_GET['tipo'] ?? 0;

/* ===========================
   MOVIMENTO (PEDIDOS/VENDAS)
=========================== */
$where = " WHERE m.idEmpresa = $idEmpresa ";
$params = [];

if ($clienteFiltro != '') {
    $where .= " AND m.Forcli = ? ";
    $params[] = $clienteFiltro;
}

if ($dataInicial != '') {
    $where .= " AND DATE(m.Data) >= ? ";
    $params[] = $dataInicial;
}

if ($dataFinal != '') {
    $where .= " AND DATE(m.Data) <= ? ";
    $params[] = $dataFinal;
}

if ($statusFiltro !== '' && $statusFiltro !== null) {
    if ($statusFiltro == 0) {
        $where .= " AND m.Status IN (0,3) ";
    } else {
        $where .= " AND m.Status = ? ";
        $params[] = $statusFiltro;
    }
}

/* ===========================
   MOVIMENTOCC (CAIXA)
=========================== */
$whereMovCC = " WHERE movimentocc.idEmpresa = $idEmpresa ";
$paramsMovCC = [];

if ($clienteFiltro != '') {
    $whereMovCC .= " AND movimentocc.idForcli = ? ";
    $paramsMovCC[] = $clienteFiltro;
}

if ($dataInicial != '') {
    $whereMovCC .= " AND DATE(movimentocc.Data) >= ? ";
    $paramsMovCC[] = $dataInicial;
}

if ($dataFinal != '') {
    $whereMovCC .= " AND DATE(movimentocc.Data) <= ? ";
    $paramsMovCC[] = $dataFinal;
}

/* ===========================
   CONSULTA FINAL POR TIPO
=========================== */

if ($tipoPesquisa == 1) {

    /* ===========================
       SOMENTE PEDIDOS / VENDAS
    ============================ */
    $sqlFinal = "
        SELECT 
            m.id,
            m.Data,
            f.Nome,
            m.Obs,
            CASE
                WHEN movimentocc.Descricao IS NOT NULL
                    AND movimentocc.Descricao <> ''
                THEN movimentocc.Descricao

                WHEN m.Status = 3
                THEN CONCAT(
                    'Débito em Aberto - ',
                    COALESCE(
                        (
                            SELECT MovimentoItem.Descricao
                            FROM movimentoitem MovimentoItem
                            WHERE MovimentoItem.ControleMovimento = m.id
                            ORDER BY MovimentoItem.id ASC
                            LIMIT 1
                        ),
                        'Sem itens'
                    )
                )

                WHEN m.Status = 4
                THEN CONCAT(
                    'Débito Pago - ',
                    COALESCE(
                        (
                            SELECT MovimentoItem.Descricao
                            FROM movimentoitem MovimentoItem
                            WHERE MovimentoItem.ControleMovimento = m.id
                            ORDER BY MovimentoItem.id ASC
                            LIMIT 1
                        ),
                        'Sem itens'
                    )
                )

                ELSE CONCAT(
                    CASE m.Status
                        WHEN 0 THEN 'Pedido em Aberto - '
                        WHEN 1 THEN 'Pedido Pago - '
                        WHEN 2 THEN 'Orçamento - '
                        ELSE 'Pedido - '
                    END,
                    COALESCE(
                        (
                            SELECT MovimentoItem.Descricao
                            FROM movimentoitem MovimentoItem
                            WHERE MovimentoItem.ControleMovimento = m.id
                            ORDER BY MovimentoItem.id ASC
                            LIMIT 1
                        ),
                        'Sem itens'
                    )
                )
            END AS Descricao,
            (
                SELECT SUM(mi.TotalItem)
                FROM movimentoitem mi
                WHERE mi.ControleMovimento = m.id
            ) AS Valor,
            (
                SELECT MovimentoItem.Descricao 
                FROM movimentoitem MovimentoItem
                WHERE ControleMovimento = m.id
                LIMIT 1
            ) AS Itens,
            movimentocc.Valor AS Lucro,
            m.Status,
            m.DataPgto
        FROM movimento m
        LEFT JOIN movimentocc 
            ON movimentocc.ControleOrigem = m.id AND movimentocc.idEmpresa = m.idEmpresa AND movimentocc.TipoMov = 'ENTRADA'
        LEFT JOIN forcli f 
            ON f.id = m.Forcli
        $where
        ORDER BY m.Data DESC
    ";

    $lista = ExSqlNET($sqlFinal, null, $params);

} elseif ($tipoPesquisa == 2) {

    /* ===========================
       SOMENTE LANCAMENTOS DE CAIXA
    ============================ */
    $sqlFinal = "
        SELECT 
            movimentocc.Controle,
            movimentocc.Data,
            f.Nome,
            '' AS Obs,
            movimentocc.Descricao,
            movimentocc.Valor AS Valor,
            movimentocc.Descricao AS Itens,
            movimentocc.Valor AS Lucro,
            1 AS Status,
            movimentocc.DataPgto
        FROM movimentocc
        LEFT JOIN forcli f 
            ON f.id = movimentocc.idForcli
        $whereMovCC
        AND (
            movimentocc.ControleOrigem IS NULL
            OR movimentocc.ControleOrigem = 0
        )
        ORDER BY movimentocc.Data DESC
    ";

    $lista = ExSqlNET($sqlFinal, null, $paramsMovCC);

} else {

    /* ===========================
       TODOS
       PEDIDOS + CAIXA AVULSO
    ============================ */
    $sqlFinal = "
    
        SELECT 
            m.id,
            m.Data,
            f.Nome,
            m.Obs,
            CASE
                WHEN movimentocc.Descricao IS NOT NULL
                    AND movimentocc.Descricao <> ''
                THEN movimentocc.Descricao

                WHEN m.Status = 3
                THEN CONCAT(
                    'Débito em Aberto - ',
                    COALESCE(
                        (
                            SELECT MovimentoItem.Descricao
                            FROM movimentoitem MovimentoItem
                            WHERE MovimentoItem.ControleMovimento = m.id
                            ORDER BY MovimentoItem.id ASC
                            LIMIT 1
                        ),
                        'Sem itens'
                    )
                )

                WHEN m.Status = 4
                THEN CONCAT(
                    'Débito Pago - ',
                    COALESCE(
                        (
                            SELECT MovimentoItem.Descricao
                            FROM movimentoitem MovimentoItem
                            WHERE MovimentoItem.ControleMovimento = m.id
                            ORDER BY MovimentoItem.id ASC
                            LIMIT 1
                        ),
                        'Sem itens'
                    )
                )

                ELSE CONCAT(
                    CASE m.Status
                        WHEN 0 THEN 'Pedido em Aberto - '
                        WHEN 1 THEN 'Pedido Pago - '
                        WHEN 2 THEN 'Orçamento - '
                        ELSE 'Pedido - '
                    END,
                    COALESCE(
                        (
                            SELECT MovimentoItem.Descricao
                            FROM movimentoitem MovimentoItem
                            WHERE MovimentoItem.ControleMovimento = m.id
                            ORDER BY MovimentoItem.id ASC
                            LIMIT 1
                        ),
                        'Sem itens'
                    )
                )
            END AS Descricao,
            (
                SELECT SUM(mi.TotalItem)
                FROM movimentoitem mi
                WHERE mi.ControleMovimento = m.id
            ) AS Valor,
            (
                SELECT MovimentoItem.Descricao 
                FROM movimentoitem MovimentoItem
                WHERE ControleMovimento = m.id
                LIMIT 1
            ) AS Itens,
            movimentocc.Valor AS Lucro,
            m.Status,
            m.DataPgto,
            m.id as ControleMovimento
        FROM movimento m
        LEFT JOIN movimentocc 
            ON movimentocc.ControleOrigem = m.id AND movimentocc.idEmpresa = m.idEmpresa AND movimentocc.TipoMov = 'ENTRADA'
        LEFT JOIN forcli f 
            ON f.id = m.Forcli
        $where

        UNION ALL

        SELECT 
            movimentocc.Controle,
            movimentocc.Data,
            f.Nome,
            '' AS Obs,
            movimentocc.Descricao,
            movimentocc.Valor AS Valor,
            movimentocc.Descricao AS Itens,
            movimentocc.Valor AS Lucro,
            1 AS Status,
            movimentocc.DataPgto,
            0 As ControleMovimento
        FROM movimentocc
        LEFT JOIN forcli f 
            ON f.id = movimentocc.idForcli
        $whereMovCC
        AND (
            movimentocc.ControleOrigem IS NULL
            OR movimentocc.ControleOrigem = 0
        )

        ORDER BY Data DESC
    ";

    $lista = ExSqlNET($sqlFinal, null, array_merge($params, $paramsMovCC));
}

/* ===========================
   PDF
=========================== */

$periodoTxt = date('d/m/Y',strtotime($dataInicial)).' até '.date('d/m/Y',strtotime($dataFinal));

$pdf = new AdPDF('P');
$pdf->titulo    = 'Extrato Financeiro';
$pdf->subtitulo = 'Período: '.$periodoTxt;
$pdf->carregaEmpresa($idEmpresa);
$pdf->AddPage();

/* ===========================
   TOTAL
=========================== */

$totalGeral = 0;

foreach ($lista as $item) {
    $valor = (float)($item['Valor'] ?? 0);
    $totalGeral += (float) str_replace(',', '.', $valor ?? 0);
}

/* ===========================
   BLOCO INFORMAÇÕES
=========================== */

$infos = [];
if (!empty($cliente) && !empty($lista)) {
    $infos[] = ['Cliente', $lista[0]['Nome'] ?? ''];
}
$infos[] = ['Período', $periodoTxt];
$infos[] = ['Emitido em', date('d/m/Y H:i')];
$pdf->campos($infos, count($infos));

$pdf->kpis([
    ['Lançamentos', (string)count($lista ?: []), 'text'],
    ['Total geral', 'R$ '.number_format($totalGeral,2,',','.'), $totalGeral >= 0 ? 'primary' : 'danger'],
]);

/* ===========================
   DADOS
=========================== */

$pdf->secao('Movimentações', count($lista ?: []).' registro(s)');

$linhas = [];
foreach (($lista ?: []) as $item) {
    $valor = (float)($item['Valor'] ?? 0);
    $linhas[] = [
        date('d/m/Y', strtotime($item['Data'])),
        $item['Nome'] ?? '',
        mb_strtoupper($item['Descricao'] ?? '', 'UTF-8'),
        ['R$ ' . number_format($valor, 2, ',', '.'), $valor < 0 ? 'danger' : 'text', ''],
    ];
}

$pdf->tabela([
    ['Data', 22, 'C'],
    ['Cliente', 52, 'L'],
    ['Descrição', 0, 'L'],
    ['Valor (R$)', 30, 'R'],
], $linhas, ['Total Geral', '', '', 'R$ '.number_format($totalGeral,2,',','.')]);

$pdf->Ln(3);
$pdf->resumoDireita('Total Geral', 'R$ '.number_format($totalGeral,2,',','.'));

/* ===========================
   SAÍDA
=========================== */

ob_end_clean();
$pdf->Output('I','ExtratoFinanceiro.pdf');
exit;