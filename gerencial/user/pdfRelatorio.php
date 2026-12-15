<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once __DIR__ . '/../base/pdfLayout.php';

ob_start();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    exit;
}

/* ================= FUNÇÕES ================= */

function dataBR($data) {
    return date('d/m/Y', strtotime($data));
}

function texto($str) {
    // AdPDF já converte UTF-8 -> ISO internamente; mantido por compatibilidade
    return (string)($str ?? '');
}

/* ================= VARIÁVEIS ================= */

$mostrarValores = $_POST['mostrarValores'] ?? 0;
$descontarComissao = !empty($_POST['descontarComissao']);
$idEmpresa = $_SESSION['idEmpresa'];

$dataInicial   = $_POST['dataInicial'] ?? date('Y-m-01');
$dataFinal     = $_POST['dataFinal'] ?? date('Y-m-d');
$tipoRelatorio = $_POST['tipo'] ?? 'faturamento';

$graficoBase64 = $_POST['graficoBase64'] ?? '';

$mesSelecionado = $_POST['mes'] ?? date('m');
$anoSelecionado = max(2020, min(2100, (int)($_POST['ano'] ?? date('Y'))));

$produtoId = $_POST['produtoId'] ?? 0;

$grupoId = $_POST['grupoId'] ?? 0; //Grupo de Produto

$grupoIdForcli = $_POST['grupoIdForcli'] ?? 0; //Grupo de Clientes


$dadosEmpresa = ExSqlNET(
    "SELECT Nome, Documento, Email FROM empresa WHERE id = ? ",
    null,
    [$idEmpresa]
);

$dadosEmpresa = $dadosEmpresa[0] ?? null;

/* ================= PDF PADRÃO ================= */

$titulosRelatorio = [
    'faturamento'    => 'Relatório de Faturamento',
    'metas'          => 'Relatório de Metas',
    'lucro'          => 'Relatório de Lucro',
    'despesas'       => 'Relatório de Despesas',
    'servicosForcli' => 'Serviços por Cliente',
    'comissao'       => 'Comissão e Metas de Vendedores',
];

if ($tipoRelatorio == 'metas') {
    $mesesPt = [1=>'Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
    $periodo = ($mesesPt[(int)$mesSelecionado] ?? '').' de '.$anoSelecionado;
} else {
    $periodo = dataBR($dataInicial).' até '.dataBR($dataFinal);
}

$pdf = new AdPDF('P');
$pdf->titulo    = $titulosRelatorio[$tipoRelatorio] ?? ('Relatório - ' . mb_strtoupper((string)$tipoRelatorio, 'UTF-8'));
$pdf->subtitulo = 'Período: ' . $periodo;
$pdf->carregaEmpresa($idEmpresa);
$pdf->AddPage();


/* ================= FATURAMENTO ================= */
if ($tipoRelatorio == 'faturamento') {

    $whereFiltro = "";
    $params = [$idEmpresa, $dataInicial, $dataFinal];
    
    if ($grupoId > 0) {
        $whereFiltro = " AND sp.Grupo = ? ";
        $params[] = $grupoId;
    }
    
    $dados = ExSqlNET("
        SELECT SUM(mi.TotalItem) total
        FROM movimento m
        LEFT JOIN movimentoitem mi 
            ON mi.ControleMovimento = m.id
    
        LEFT JOIN servprod sp 
            ON sp.id = mi.ServProd
    
        WHERE m.idEmpresa = ?
        AND DATE(m.Data) BETWEEN ? AND ?
        $whereFiltro
        ORDER BY sp.Nome ASC
    ", null, $params);

    $total = $dados[0]['total'] ?? 0;

    $pdf->kpis([
        ['Total Faturamento', 'R$ '.number_format($total,2,',','.'), 'success'],
        ['Período', $periodo, 'text'],
    ]);
}


/* ================= METAS ================= */
if ($tipoRelatorio == 'metas') {

    $whereFiltro = "";
    $paramsMetas = [$idEmpresa, $idEmpresa, $mesSelecionado, $anoSelecionado, $idEmpresa];
    
    if ($produtoId > 0) {
    
        $whereFiltro = " AND sp.id = ? ";
        $paramsMetas[] = $produtoId;
    
    } elseif ($grupoId > 0) {
    
        $whereFiltro = " AND sp.Grupo = ? ";
        $paramsMetas[] = $grupoId;
    }
    
    $metas = ExSqlNET("
        SELECT 
            sp.id, 
            sp.Nome, 
            sp.MetaMensal,
            IFNULL(SUM(
                CASE 
                    WHEN m.id IS NOT NULL THEN mi.Qtd 
                    ELSE 0 
                END
            ),0) vendido,
            IFNULL(SUM(
                CASE 
                    WHEN m.id IS NOT NULL THEN mi.TotalItem 
                    ELSE 0 
                END
            ),0) Faturamento
        FROM servprod sp
        LEFT JOIN movimentoitem mi 
            ON mi.ServProd = sp.id
            AND mi.idEmpresa = ?
        LEFT JOIN movimento m 
            ON m.id = mi.ControleMovimento
            AND m.idEmpresa = ?
            AND MONTH(m.Data) = ?
            AND YEAR(m.Data) = ?
        WHERE
            sp.idEmpresa = ?
            $whereFiltro
        GROUP BY sp.id, sp.Nome, sp.MetaMensal
        ORDER BY sp.Nome ASC
    ", null, $paramsMetas);

    $colsMetas = [
        ['Produto', 0, 'L'],
        ['Vendido', 20, 'C'],
        ['Meta', 20, 'C'],
        ['Falta', 20, 'C'],
        ['% Meta', 22, 'C'],
    ];
    if ($mostrarValores) {
        $colsMetas[] = ['Faturamento', 32, 'R'];
    }

    $pdf->secao('Metas por produto', count($metas).' produto(s)');
    $pdf->iniciaTabela($colsMetas);

    foreach ($metas as $m) {

        $meta = $m['MetaMensal'] ?? 0;
        $vendido = $m['vendido'] ?? 0;
        $fat = $m['Faturamento'] ?? 0;
        $perc = $meta > 0 ? ($vendido / $meta) * 100 : 0;

        $corPerc = $meta > 0 ? ($perc >= 100 ? 'success' : ($perc >= 50 ? 'warning' : 'danger')) : 'muted';
        $linha = [
            $m['Nome'] ?? '',
            (string)$vendido,
            (string)$meta,
            (string)max(0,$meta-$vendido),
            [number_format($perc,1).'%', $corPerc, 'B'],
        ];
        if ($mostrarValores) {
            $linha[] = 'R$ '.number_format($fat,2,',','.');
        }
        $pdf->linhaTabela($linha);
    }
    if (!$metas) {
        $pdf->SetFont('Arial','I',9);
        $pdf->cor('muted');
        $pdf->Cell(0,10,adPdfTxt('Nenhum registro encontrado.'),'B',1,'C');
        $pdf->cor('text');
    }
    $pdf->fechaTabela();
}


    /* ================= LUCRO ================= */
    if ($tipoRelatorio == 'lucro') {
    
    $whereFiltro = "";
    $paramsLucro = [$idEmpresa, $idEmpresa, $dataInicial, $dataFinal];
    
    if ($produtoId > 0) {
    
        $whereFiltro = " AND sp.id = ? ";
        $paramsLucro[] = $produtoId;
    
    } elseif ($grupoId > 0) {
    
        $whereFiltro = " AND sp.Grupo = ? ";
        $paramsLucro[] = $grupoId;
    }
    
    $lucroProdutos = ExSqlNET("
        SELECT 
            COALESCE(sp.Nome, 'Produto não cadastrado') AS Nome,

            SUM(mi.Qtd) AS quantidade,

            SUM(mi.TotalItem) AS faturamento,

            SUM(mi.Qtd * mi.ValorCusto) AS custoTotal,

            SUM(mi.TotalItem - (mi.Qtd * mi.ValorCusto)) AS lucro,

        SUM(
            COALESCE((SELECT SUM(mcx.Valor) FROM movimentocc mcx WHERE mcx.ControleOrigem = m.id AND mcx.idEmpresa = m.idEmpresa AND mcx.TipoMov = 'SAIDA'), 0)
            * mi.TotalItem / NULLIF((SELECT SUM(mix.TotalItem) FROM movimentoitem mix WHERE mix.ControleMovimento = m.id), 0)
        ) AS comissao

        FROM movimentoitem mi

        INNER JOIN movimento m 
            ON m.id = mi.ControleMovimento

        LEFT JOIN servprod sp 
            ON sp.id = mi.ServProd

        WHERE m.idEmpresa = ?
        AND mi.idEmpresa = ?
        AND DATE(m.Data) BETWEEN ? AND ?
        AND m.Status NOT IN (3,4)

        $whereFiltro

        GROUP BY mi.ServProd, sp.Nome
        ORDER BY nome ASC
    ", null, $paramsLucro);
    foreach ($lucroProdutos as &$__l) {
        if ($descontarComissao) $__l['lucro'] = (float)$__l['lucro'] - round((float)($__l['comissao'] ?? 0), 2);
    }
    unset($__l);

    $totalFaturamento = 0;
    $totalCusto = 0;
    $totalLucro = 0;
    foreach ($lucroProdutos as $l) {
        $totalFaturamento += $l['faturamento'] ?? 0;
        $totalCusto += $l['custoTotal'] ?? 0;
        $totalLucro += $l['lucro'] ?? 0;
    }
    
    if ($mostrarValores) {
        $margemTotal = $totalFaturamento > 0 ? ($totalLucro / $totalFaturamento) * 100 : 0;
        $pdf->kpis([
            ['Faturamento', 'R$ '.number_format($totalFaturamento,2,',','.'), 'primary'],
            ['Custo', 'R$ '.number_format($totalCusto,2,',','.'), 'danger'],
            ['Lucro', 'R$ '.number_format($totalLucro,2,',','.'), $totalLucro >= 0 ? 'success' : 'danger'],
            ['Margem', number_format($margemTotal,1).'%', 'info'],
        ]);
    }

    $colsLucro = [
        ['Produto', 0, 'L'],
        ['Qtd', 14, 'C'],
    ];
    if ($mostrarValores) {
        $colsLucro[] = ['Faturamento', 25, 'R'];
        $colsLucro[] = ['Custo', 25, 'R'];
        $colsLucro[] = ['Lucro', 25, 'R'];
        $colsLucro[] = ['% Margem', 18, 'C'];
        $colsLucro[] = ['Ticket', 23, 'R'];
    }

    $pdf->secao('Lucro por produto', count($lucroProdutos).' produto(s)');
    $pdf->iniciaTabela($colsLucro);

    foreach ($lucroProdutos as $l) {

        $fat = $l['faturamento'] ?? 0;
        $custo = $l['custoTotal'] ?? 0;
        $lucro = $l['lucro'] ?? 0;
        $qtd = $l['quantidade'] ?? 0;

        $margem = $fat > 0 ? ($lucro / $fat) * 100 : 0;
        $ticket = $qtd > 0 ? $fat / $qtd : 0;

        $linha = [$l['Nome'] ?? '', (string)$qtd];
        if ($mostrarValores) {
            $linha[] = 'R$ '.number_format($fat,2,',','.');
            $linha[] = 'R$ '.number_format($custo,2,',','.');
            $linha[] = ['R$ '.number_format($lucro,2,',','.'), $lucro >= 0 ? 'success' : 'danger', 'B'];
            $linha[] = number_format($margem,1).'%';
            $linha[] = 'R$ '.number_format($ticket,2,',','.');
        }
        $pdf->linhaTabela($linha);
    }
    if (!$lucroProdutos) {
        $pdf->SetFont('Arial','I',9);
        $pdf->cor('muted');
        $pdf->Cell(0,10,adPdfTxt('Nenhum registro encontrado.'),'B',1,'C');
        $pdf->cor('text');
    }
    if ($mostrarValores && $lucroProdutos) {
        $pdf->totalTabela([
            'Total', '',
            'R$ '.number_format($totalFaturamento,2,',','.'),
            'R$ '.number_format($totalCusto,2,',','.'),
            'R$ '.number_format($totalLucro,2,',','.'),
            '', '',
        ]);
    }
    $pdf->fechaTabela();

    $pdf->Ln(3);
    if ($descontarComissao) { $pdf->SetFont('Arial','I',8); $pdf->cor('muted'); $pdf->Cell(0,5,adPdfTxt('Lucro com desconto da comissão dos vendedores.'),0,1,'R'); $pdf->cor('text'); }
    $pdf->resumoDireita('Lucro Total', 'R$ '.number_format($totalLucro,2,',','.'), $totalLucro >= 0 ? 'success' : 'danger');
    $pdf->Ln(3);

}

/* ================= DESPESAS ================= */
if ($tipoRelatorio == 'despesas') {

    $paramsDespesas = [
        $idEmpresa,
        $dataInicial,
        $dataFinal,
        $idEmpresa
    ];

    $despesas = ExSqlNET("
        SELECT 
            td.id,
            td.Nome,
            td.Descricao,

            IFNULL(SUM(
                CASE 
                    WHEN mc.TipoMov = 'SAIDA' THEN mc.Valor 
                    ELSE 0 
                END
            ),0) AS totalGasto,

            COUNT(
                CASE 
                    WHEN mc.TipoMov = 'SAIDA' THEN mc.Controle
                    ELSE NULL 
                END
            ) AS qtdLancamentos

        FROM tipodespesa td

        LEFT JOIN movimentocc mc 
            ON mc.tipoDespesa = td.id
            AND mc.idEmpresa = ?
            AND DATE(mc.Data) BETWEEN ? AND ?

        WHERE 
            td.idEmpresa = ?
            AND td.Inativo = 0

        GROUP BY td.id
        ORDER BY td.Nome ASC
    ", null, $paramsDespesas);

    // ===== TOTAL GERAL =====
    $totalDespesas = 0;

    foreach ($despesas as $d) {
        $totalDespesas += $d['totalGasto'] ?? 0;
    }

    $pdf->kpis([
        ['Total de despesas', 'R$ '.number_format($totalDespesas,2,',','.'), 'danger'],
        ['Categorias', (string)count($despesas), 'text'],
    ]);

    $pdf->secao('Despesas por categoria');
    $pdf->iniciaTabela([
        ['Categoria', 0, 'L'],
        ['Lançamentos', 26, 'C'],
        ['Total Gasto', 34, 'R'],
        ['Média', 30, 'R'],
        ['% Total', 20, 'C'],
    ]);

    // ===== DADOS =====
    foreach ($despesas as $d) {

        $total = $d['totalGasto'] ?? 0;
        $qtd = $d['qtdLancamentos'] ?? 0;

        $media = $qtd > 0 ? $total / $qtd : 0;

        $perc = $totalDespesas > 0 
            ? ($total / $totalDespesas) * 100 
            : 0;

        $pdf->linhaTabela([
            $d['Nome'] ?? '',
            (string)$qtd,
            'R$ '.number_format($total,2,',','.'),
            'R$ '.number_format($media,2,',','.'),
            number_format($perc,1,',','.').'%',
        ]);
    }
    if (!$despesas) {
        $pdf->SetFont('Arial','I',9);
        $pdf->cor('muted');
        $pdf->Cell(0,10,adPdfTxt('Nenhum registro encontrado.'),'B',1,'C');
        $pdf->cor('text');
    }
    $pdf->totalTabela(['Total', '', 'R$ '.number_format($totalDespesas,2,',','.'), '', $totalDespesas > 0 ? '100%' : '']);
    $pdf->fechaTabela();

    // ===== TOTAL FINAL =====
    $pdf->Ln(3);
    $pdf->resumoDireita('Total de despesas', 'R$ '.number_format($totalDespesas,2,',','.'), 'danger');
}


/* ================= GRÁFICO ================= */

if ($graficoBase64) {
    $graficoBase64 = str_replace('data:image/png;base64,', '', $graficoBase64);
    $imagem = base64_decode($graficoBase64);

    file_put_contents('grafico.png', $imagem);
    $info = @getimagesize('grafico.png');
    if ($info) {
        $wImg = $pdf->larguraUtil();
        $hImg = $wImg * $info[1] / max(1, $info[0]);
        $pdf->Ln(4);
        $pdf->garanteEspaco($hImg + 14);
        $pdf->secao('Gráfico');
        $pdf->Image('grafico.png', $pdf->GetX(), $pdf->GetY(), $wImg);
        $pdf->SetY($pdf->GetY() + $hImg + 4);
    }
}

/* ================= COMISSÃO / METAS DE VENDEDORES ================= */
if ($tipoRelatorio == 'comissao') {
    $idVendPdf = (int)($_POST['vendedorId'] ?? 0);
    $res = comissaoPeriodo($idEmpresa, $dataInicial, $dataFinal, $idVendPdf);
    $cfgC = comissaoConfig($idEmpresa);
    $cl = $res['linhas'];
    $tv = array_sum(array_column($cl, 'total')); $tc = array_sum(array_column($cl, 'comissao')); $tm = array_sum(array_column($cl, 'meta'));
    $pdf->kpis([
        ['Total vendido', 'R$ '.number_format($tv,2,',','.'), 'text'],
        ['Comissões', 'R$ '.number_format($tc,2,',','.'), 'success'],
        ['Atingimento', $tm > 0 ? number_format($tv/$tm*100,1,',','.').'%' : '-', 'text'],
        ['Bateram a meta', count(array_filter($cl, fn($x) => $x['bateuMeta'])).' / '.count($cl), 'text'],
    ]);
    $pdf->SetFont('Arial','I',8); $pdf->cor('muted');
    $pdf->MultiCell(0,4.5,adPdfTxt('Comissão sobre o valor total dos pedidos. Status considerados: '.implode(', ', array_map(fn($x) => COMISSAO_STATUS_NOMES[$x], $cfgC['status'])).'. Período pela '.($cfgC['dataBase']==='DataPgto'?'data de pagamento':'data do pedido').'.'));
    $pdf->cor('text'); $pdf->Ln(2);

    $pdf->secao('Comissão por vendedor');
    $pdf->iniciaTabela([
        ['Vendedor', 0, 'L'], ['Pedidos', 16, 'C'], ['Vendido', 28, 'R'], ['Meta', 28, 'R'],
        ['% Meta', 17, 'C'], ['% Com.', 16, 'C'], ['Comissão', 28, 'R'],
    ]);
    foreach ($cl as $x) {
        $pdf->linhaTabela([
            $x['Nome'] . ($x['bateuMeta'] ? ' *' : ''), (string)$x['pedidos'], 'R$ '.number_format($x['total'],2,',','.'),
            $x['meta'] > 0 ? 'R$ '.number_format($x['meta'],2,',','.') : '-',
            $x['percMeta'] !== null ? number_format($x['percMeta'],1,',','.').'%' : '-',
            number_format($x['percAplicado'],2,',','.').'%', 'R$ '.number_format($x['comissao'],2,',','.'),
        ]);
    }
    if (!$cl) { $pdf->SetFont('Arial','I',9); $pdf->cor('muted'); $pdf->Cell(0,10,adPdfTxt('Nenhum vendedor encontrado.'),'B',1,'C'); $pdf->cor('text'); }
    $pdf->totalTabela(['Total', (string)array_sum(array_column($cl,'pedidos')), 'R$ '.number_format($tv,2,',','.'), 'R$ '.number_format($tm,2,',','.'), '', '', 'R$ '.number_format($tc,2,',','.')]);
    $pdf->fechaTabela();
    if (array_filter($cl, fn($x) => $x['bateuMeta'])) { $pdf->SetFont('Arial','I',7.5); $pdf->cor('muted'); $pdf->Cell(0,5,adPdfTxt('* meta do mês atingida'),0,1,'L'); $pdf->cor('text'); }

    if ($idVendPdf) {
        $peds = $res['pedidos'];
        $pdf->Ln(3);
        $pdf->secao('Comissão por pedido');
        $pdf->iniciaTabela([['Pedido', 18, 'C'], ['Data', 22, 'C'], ['Cliente', 0, 'L'], ['Placa', 24, 'C'], ['Status', 26, 'C'], ['Comissão', 30, 'R']]);
        $tp = 0;
        foreach ($peds as $pd) {
            $tp += (float)$pd['Comissao'];
            $pdf->linhaTabela(['#'.$pd['id'], dataBR($pd['Data']), $pd['Cliente'] ?? '-', $pd['PlacaVeiculo'] ?: '-', COMISSAO_STATUS_NOMES[(int)$pd['Status']] ?? '', 'R$ '.number_format($pd['Comissao'],2,',','.')]);
        }
        $pdf->totalTabela([count($peds).' ped.', '', '', '', 'Total', 'R$ '.number_format($tp,2,',','.')]);
        $pdf->fechaTabela();
    }
    $pdf->Ln(3);
    $pdf->resumoDireita('Total de comissões', 'R$ '.number_format($tc,2,',','.'), 'success');
}

/* ================= SERVIÇOS POR CLIENTE ================= */
if ($tipoRelatorio == 'servicosForcli') {

    $whereServicosForcli = "";
    $paramsServicosForcli = [
        $idEmpresa,
        $dataInicial,
        $dataFinal,
    ];

    // FILTRO POR GRUPO DE CLIENTES
    if ($grupoIdForcli > 0) {
        $whereServicosForcli .= " AND f.Grupo = ? ";
        $paramsServicosForcli[] = $grupoIdForcli;
    }

    $servicosForcli = ExSqlNET("
        SELECT 
            f.Nome,
            SUM(
                (
                    SELECT COALESCE(SUM(mi2.Qtd), 0)
                    FROM movimentoitem mi2
                    WHERE mi2.ControleMovimento = m.id
                    AND mi2.idEmpresa = m.idEmpresa
                )
            ) AS TotalServicos,

            SUM(
                COALESCE(
                    (
                        SELECT SUM(mi.TotalItem)
                        FROM movimentoitem mi
                        WHERE mi.ControleMovimento = m.id
                    ),
                    0
                )
            ) AS Faturamento,

            SUM(
                (
                    SELECT COALESCE(SUM(CASE WHEN mc2.TipoMov = 'SAIDA' THEN " . ($descontarComissao ? "-mc2.Valor" : "0") . " ELSE mc2.Valor END), 0)
                    FROM movimentocc mc2
                    WHERE mc2.ControleOrigem = m.id
                    AND mc2.idEmpresa = m.idEmpresa
                )
            ) AS Lucro
        FROM movimento m
        LEFT JOIN forcli f 
            ON f.id = m.Forcli
        WHERE m.idEmpresa = ?
        AND DATE(m.Data) BETWEEN ? AND ?
        $whereServicosForcli

        GROUP BY f.Nome
        ORDER BY TotalServicos DESC
    ", null, $paramsServicosForcli);

    $totalFaturamento = 0;
    $totalLucro = 0;
    $totalServicos = 0;

    $colsServ = [
        ['Cliente', 0, 'L'],
        ['Qtd Serviços', 28, 'C'],
    ];
    if ($mostrarValores) {
        $colsServ[] = ['Faturamento', 36, 'R'];
        $colsServ[] = ['Lucro', 36, 'R'];
    }
    $pdf->secao('Serviços por cliente', count($servicosForcli).' cliente(s)');
    $pdf->iniciaTabela($colsServ);

    // ===== DADOS =====
    foreach ($servicosForcli as $s) {

        $cliente = $s['Nome'] ?? '';
        $qtd = $s['TotalServicos'] ?? 0;
        $fat = $s['Faturamento'] ?? 0;
        $lucro = $s['Lucro'] ?? 0;

        $totalServicos += $qtd;
        $totalFaturamento += $fat;
        $totalLucro += $lucro;

        $linha = [$cliente !== '' ? $cliente : '(Sem cliente)', number_format($qtd,0,',','.')];
        if ($mostrarValores) {
            $linha[] = 'R$ '.number_format($fat,2,',','.');
            $linha[] = ['R$ '.number_format($lucro,2,',','.'), $lucro >= 0 ? 'success' : 'danger', 'B'];
        }
        $pdf->linhaTabela($linha);
    }
    if (!$servicosForcli) {
        $pdf->SetFont('Arial','I',9);
        $pdf->cor('muted');
        $pdf->Cell(0,10,adPdfTxt('Nenhum registro encontrado.'),'B',1,'C');
        $pdf->cor('text');
    }
    $totServ = ['Total', number_format($totalServicos,0,',','.')];
    if ($mostrarValores) {
        $totServ[] = 'R$ '.number_format($totalFaturamento,2,',','.');
        $totServ[] = 'R$ '.number_format($totalLucro,2,',','.');
    }
    $pdf->totalTabela($totServ);
    $pdf->fechaTabela();

    // ===== RESUMO =====
    $pdf->Ln(3);
    $resumo = [['Serviços / Produtos', number_format($totalServicos,0,',','.'), 'primary']];
    if ($mostrarValores) {
        $resumo[] = ['Faturamento Total', 'R$ '.number_format($totalFaturamento,2,',','.'), 'info'];
        $resumo[] = ['Lucro Total', 'R$ '.number_format($totalLucro,2,',','.'), $totalLucro >= 0 ? 'success' : 'danger'];
    }
    $pdf->kpis($resumo);
}


ob_end_clean();
$pdf->Output('I');
exit;
?>