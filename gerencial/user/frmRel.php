<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

$idEmpresa = $_SESSION['idEmpresa'];

$dataInicial   = $_GET['dataInicial'] ?? date('Y-m-01');
$dataFinal     = $_GET['dataFinal'] ?? date('Y-m-d');
$tipoRelatorio = $_GET['tipo'] ?? 'faturamento';

// $mesSelecionado = $_GET['mes'] ?? date('m');
$mesSelecionado = (int) ($_GET['mes'] ?? date('m'));

$anoSelecionado = max(2020, min(2100, (int)($_GET['ano'] ?? date('Y'))));

// ================= COMISSÃO DE VENDEDORES =================
comissaoMigracao();
$vendedorRelId = (int)($_GET['vendedorId'] ?? 0);
// opcional: desconta do lucro a saída de comissão lançada no caixa pelo pedido
$descontarComissao = !empty($_GET['descontarComissao']);
$vendedoresRel = vendedoresLista($idEmpresa, false);
$vendedorRelNome = '';
foreach ($vendedoresRel as $__v) if ((int)$__v['id'] === $vendedorRelId) $vendedorRelNome = $__v['Nome'];
// comissão agora usa o período (data inicial / final) em vez de mês/ano
$comissaoRel = ($tipoRelatorio === 'comissao') ? comissaoPeriodo($idEmpresa, $dataInicial, $dataFinal, $vendedorRelId) : ['linhas' => [], 'pedidos' => [], 'semVendedor' => ['pedidos' => 0, 'total' => 0]];
$comissaoPedidosRel = ($tipoRelatorio === 'comissao' && $vendedorRelId) ? $comissaoRel['pedidos'] : [];
$comissaoCfgRel = comissaoConfig($idEmpresa);

$totalFaturamento = 0;
$totalPedidos = 0;

//======SOMENTE PARA RELATÓRIO DE LUCRO======
$produtoFiltro = $_GET['produto'] ?? '';
$produtoId   = $_GET['produtoId'] ?? 0;
$produtoNome = $_GET['produtoNome'] ?? '';
$grupoForcli = "";

// ================= FILTROS =================

// PRODUTOS
$grupoId = (int)($_GET['grupoId'] ?? 0);
$nomeGrupoProduto = $_GET['grupo_nome'] ?? '';

// CLIENTES
$grupoForcliId = (int)($_GET['grupoIdForcli'] ?? 0);
$nomeGrupoForcli = $_GET['grupo_nome_forcli'] ?? '';

$produtos = ExSqlNET("
    SELECT id, Nome
    FROM servprod
    WHERE idEmpresa = ?
    ORDER BY Nome
", null, [$idEmpresa]);


//====== FILTRO PRODUTO / GRUPO (PADRÃO GLOBAL) ======
$whereProd = "";
$paramsProd = [];

if ($produtoId > 0) {
    $whereProd = " AND sp.id = ? ";
    $paramsProd[] = $produtoId;

} elseif ($grupoId > 0) {
    $whereProd = " AND sp.Grupo = ? ";
    $paramsProd[] = $grupoId;
}

// ================= FATURAMENTO =================

$paramsFat = array_merge([$idEmpresa, $dataInicial, $dataFinal], $paramsProd);

$faturamento = ExSqlNET("
    SELECT SUM(mi.TotalItem) total
    FROM movimento m
    LEFT JOIN movimentoitem mi 
        ON mi.ControleMovimento = m.id
    LEFT JOIN servprod sp
        ON sp.id = mi.ServProd
    WHERE m.idEmpresa = ?
    AND DATE(m.Data) BETWEEN ? AND ?
    $whereProd
    ORDER BY sp.Nome ASC
", null, $paramsFat);

$totalFaturamento = $faturamento[0]['total'] ?? 0;

// ================= PEDIDOS =================

$paramsPed = array_merge([$idEmpresa, $dataInicial, $dataFinal], $paramsProd);

$pedidos = ExSqlNET("
    SELECT COUNT(DISTINCT m.id) total
    FROM movimento m
    LEFT JOIN movimentoitem mi 
        ON mi.ControleMovimento = m.id
    LEFT JOIN servprod sp
        ON sp.id = mi.ServProd
    WHERE m.idEmpresa = ?
    AND DATE(m.Data) BETWEEN ? AND ?
    $whereProd
", null, $paramsPed);

 $totalPedidos = $pedidos[0]['total'] ?? 0;

// ================= TICKET MÉDIO TOTAL =================

$ticketMedio = $totalPedidos > 0 
    ? $totalFaturamento / $totalPedidos 
    : 0;


// ================= GRÁFICO FATURAMENTO =================

$paramsGraf = array_merge([$idEmpresa, $dataInicial, $dataFinal], $paramsProd);

$graficoFat = ExSqlNET("
    SELECT DATE(m.Data) dia, SUM(mi.TotalItem) total
    FROM movimento m
    LEFT JOIN movimentoitem mi 
        ON mi.ControleMovimento = m.id
    LEFT JOIN servprod sp
        ON sp.id = mi.ServProd
    WHERE m.idEmpresa = ?
    AND DATE(m.Data) BETWEEN ? AND ?
    $whereProd
    GROUP BY DATE(m.Data)
", null, $paramsGraf);


$dias = [];
$valoresFat = [];

foreach ($graficoFat as $g) {
    $dias[] = date('d/m', strtotime($g['dia']));
    $valoresFat[] = (float)$g['total'];
}


// ================= METAS =================
$paramsMetas = array_merge(
    [$idEmpresa, $idEmpresa, $mesSelecionado, $anoSelecionado, $idEmpresa],
    $paramsProd
);

$metas = ExSqlNET("
    SELECT 
        sp.id, 
        sp.Nome, 
        sp.MetaMensal,
        IFNULL(SUM(mi.Qtd),0) vendido,
        IFNULL(SUM(mi.TotalItem),0) Faturamento

    FROM servprod sp

    LEFT JOIN movimentoitem mi 
        ON mi.ServProd = sp.id
        AND mi.idEmpresa = ?

    LEFT JOIN movimento m 
        ON m.id = mi.ControleMovimento

    WHERE 
        sp.idEmpresa = ?
        AND m.idEmpresa = ?
        AND MONTH(m.Data) = ?
        AND YEAR(m.Data) = ?
        $whereProd

    GROUP BY sp.id
    ORDER BY sp.Nome ASC
", null, array_merge(
    [$idEmpresa, $idEmpresa, $idEmpresa, $mesSelecionado, $anoSelecionado],
    $paramsProd
));

// ================= LUCRO =================

$paramsLucro = array_merge([$idEmpresa, $idEmpresa, $dataInicial, $dataFinal], $paramsProd);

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

    $whereProd

    GROUP BY mi.ServProd, sp.Nome
    ORDER BY nome ASC
", null, array_merge([
    $idEmpresa,
    $idEmpresa,
    $dataInicial,
    $dataFinal
], $paramsProd));
foreach ($lucroProdutos as &$__l) {
    $__l['comissao'] = round((float)($__l['comissao'] ?? 0), 2);
    if ($descontarComissao) $__l['lucro'] = (float)$__l['lucro'] - $__l['comissao'];
}
unset($__l);

$nomeGrupo = '';

$grupos = ExSqlNET("
    SELECT Id, Nome 
    FROM grupos 
    WHERE idEmpresa = ? 
    AND Tipo = 'P'
    ORDER BY Nome
", null, [$_SESSION['idEmpresa']]);
    
if ($grupoId > 0) {
    $grupoSelecionado = ExSqlNET("
        SELECT Nome 
        FROM grupos 
        WHERE Id = ? AND idEmpresa = ?
    ", null, [$grupoId, $idEmpresa]);

    if ($grupoSelecionado) {
        $nomeGrupo = $grupoSelecionado[0]['Nome'];
    }
}

$gruposForcli = ExSqlNET("
    SELECT Id, Nome 
    FROM grupos 
    WHERE idEmpresa = ? 
    AND Tipo = 'C'
    ORDER BY Nome
", null, [$_SESSION['idEmpresa']]);

if ($grupoForcli > 0) {
    $grupoSelecionado = ExSqlNET("
        SELECT Nome 
        FROM grupos 
        WHERE Id = ? AND idEmpresa = ?
    ", null, [$grupoForcli, $idEmpresa]);

    if ($grupoSelecionado) {
        $nomeGrupo = $grupoSelecionado[0]['Nome'];
    }
}


// ================= DESPESAS =================

$whereDesp = "";
$paramsDesp = [];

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


$totalDespesas = 0;

foreach ($despesas as $d) {
    $totalDespesas += $d['totalGasto'] ?? 0;
}

// ================= SERVIÇOS -> FORCLI =================

$whereServicosForcli = "";
$paramsServicosForcli = [
    $idEmpresa,
    $dataInicial,
    $dataFinal,
];

if ($grupoForcliId > 0) {
    $whereServicosForcli .= " AND f.Grupo = ? ";
    $paramsServicosForcli[] = $grupoForcliId;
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

$totalServicosForcli = 0;

foreach ($servicosForcli as $sf) {
    $totalServicosForcli += $sf['Faturamento'] ?? 0;
}

$totalLucroForcli = 0;

foreach ($servicosForcli as $item) {
    $totalLucroForcli += (float)($item['Lucro'] ?? 0);
}


// ================= APRESENTAÇÃO =================
if (!function_exists('relH')) {
    function relH($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
    function relMoeda($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }
}
$meses = [
    1=>'Janeiro',2=>'Fevereiro',3=>'Março',4=>'Abril',5=>'Maio',6=>'Junho',
    7=>'Julho',8=>'Agosto',9=>'Setembro',10=>'Outubro',11=>'Novembro',12=>'Dezembro'
];
$tiposRel = [
    'faturamento'    => ['fa-chart-line',        'Faturamento',          'Receita, pedidos e ticket médio', 'orange'],
    'metas'          => ['fa-bullseye',          'Metas',                'Vendido x meta mensal por produto', 'purple'],
    'lucro'          => ['fa-sack-dollar',       'Lucro',                'Faturamento, custo e margem', 'green'],
    'despesas'       => ['fa-file-invoice-dollar','Despesas',            'Gastos por categoria de despesa', 'red'],
    'servicosForcli' => ['fa-users',             'Serviços por Cliente', 'Volume e faturamento por cliente', 'info'],
    'comissao'       => ['fa-hand-holding-dollar','Comissão / Metas',    'Vendas, meta e comissão por vendedor', 'green'],
];
if (!isset($tiposRel[$tipoRelatorio])) { $tipoRelatorio = 'faturamento'; }
$tipoAtual = $tiposRel[$tipoRelatorio];
$periodoTxt = in_array($tipoRelatorio, ['metas'], true)
    ? ($meses[$mesSelecionado] ?? '') . ' de ' . $anoSelecionado
    : date('d/m/Y', strtotime($dataInicial)) . ' a ' . date('d/m/Y', strtotime($dataFinal));
?>
<?php $pageTitle = 'Relatórios'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmRel.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmRel.css') ?: time() ?>">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content rel-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-chart-pie" style="color:var(--accent)"></i> Relatórios e Dashboards</h1>
            <p>Analise faturamento, metas, lucro, despesas, desempenho por cliente e comissão de vendedores.</p>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn-outline" id="btnPdfTop"><i class="fa-solid fa-file-pdf"></i> Exportar PDF</button>
        </div>
    </div>

    <form method="get" id="formRelatorio" autocomplete="off">
    <input type="hidden" name="tipo" id="tipoRelatorio" value="<?= relH($tipoRelatorio) ?>">

    <!-- TIPO DE RELATÓRIO -->
    <div class="rel-types">
        <?php foreach ($tiposRel as $k => $t): ?>
        <button type="button" class="rel-type <?= $k === $tipoRelatorio ? 'active' : '' ?>" data-tipo="<?= $k ?>">
            <span class="kpi-icon <?= $t[3] ?>"><i class="fa-solid <?= $t[0] ?>"></i></span>
            <span class="rel-type-txt">
                <strong><?= $t[1] ?></strong>
                <small><?= $t[2] ?></small>
            </span>
            <i class="fa-solid fa-circle-check rel-type-check"></i>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- FILTROS -->
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-sliders"></i></div>
            <div>
                <h3>Filtros — <?= $tipoAtual[1] ?></h3>
                <p>Defina o período e os filtros e clique em Gerar relatório.</p>
            </div>
        </div>
        <div class="section-card-body">
            <div class="form-grid">

                <div class="form-group col-3 rel-f-datas">
                    <label class="form-label">Data inicial</label>
                    <input class="form-control" type="date" name="dataInicial" value="<?= relH($dataInicial) ?>">
                </div>
                <div class="form-group col-3 rel-f-datas">
                    <label class="form-label">Data final</label>
                    <input class="form-control" type="date" name="dataFinal" value="<?= relH($dataFinal) ?>">
                </div>

                <div class="form-group col-3 rel-f-mes" id="mesContainer">
                    <label class="form-label">Mês de referência</label>
                    <select class="form-control" name="mes" id="mesSelect">
                        <?php foreach ($meses as $i => $nm): ?>
                        <option value="<?= $i ?>" <?= $i == $mesSelecionado ? 'selected' : '' ?>><?= $nm ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group col-3 rel-f-ano">
                    <label class="form-label">Ano</label>
                    <select class="form-control" name="ano" id="anoSelect">
                        <?php for ($a = (int)date('Y') + 1; $a >= 2023; $a--): ?>
                        <option value="<?= $a ?>" <?= $a == $anoSelecionado ? 'selected' : '' ?>><?= $a ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group col-3 rel-f-vendedor">
                    <label class="form-label">Vendedor</label>
                    <input type="hidden" name="vendedorId" id="vendedorId" value="<?= $vendedorRelId ?: '' ?>">
                    <div class="ad-lookup">
                        <input type="text" id="vendedorNome" name="vendedorNome" readonly value="<?= relH($vendedorRelNome) ?>" placeholder="Todos os vendedores" onclick="pesquisarVendedor()">
                        <button type="button" title="Limpar" onclick="limparVendedor()"><i class="fa-solid fa-xmark"></i></button>
                        <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarVendedor()"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>

                <div class="form-group col-3 rel-f-produto" id="produtoContainer">
                    <label class="form-label">Produto / Serviço</label>
                    <input type="hidden" name="produtoId" id="produtoId" value="<?= (int)$produtoId ?>">
                    <div class="ad-lookup">
                        <input type="text" id="produtoNome" name="produtoNome" readonly
                               value="<?= relH($produtoNome) ?>" placeholder="Todos os produtos" onclick="pesquisarProduto()">
                        <button type="button" title="Limpar" onclick="limparProduto()"><i class="fa-solid fa-xmark"></i></button>
                        <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarProduto()"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>

                <div class="form-group col-3 rel-f-grupo" id="grupoContainer">
                    <label class="form-label">Grupo de produto</label>
                    <input type="hidden" name="grupoId" id="grupoId" value="<?= (int)$grupoId ?>">
                    <div class="ad-lookup">
                        <input type="text" id="grupo_nome" name="grupo_nome" readonly
                               value="<?= relH($nomeGrupoProduto ?: $nomeGrupo) ?>" placeholder="Todos os grupos" onclick="pesquisarGrupo()">
                        <button type="button" title="Limpar" onclick="limparGrupo()"><i class="fa-solid fa-xmark"></i></button>
                        <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarGrupo()"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>

                <div class="form-group col-3 rel-f-grupoforcli" id="grupoForcliContainer">
                    <label class="form-label">Grupo de clientes</label>
                    <input type="hidden" name="grupoIdForcli" id="grupoIdForcli" value="<?= (int)$grupoForcliId ?>">
                    <div class="ad-lookup">
                        <input type="text" id="grupo_nome_forcli" name="grupo_nome_forcli" readonly
                               value="<?= relH($nomeGrupoForcli) ?>" placeholder="Todos os grupos" onclick="pesquisarGrupoForcli()">
                        <button type="button" title="Limpar" onclick="limparGrupoForcli()"><i class="fa-solid fa-xmark"></i></button>
                        <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarGrupoForcli()"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>

                <input type="hidden" name="graficoBase64" id="graficoBase64">
            </div>
        </div>
        <div class="section-card-footer rel-footer">
            <label class="rel-check">
                <input type="checkbox" id="mostrarValores" name="mostrarValores" value="1" <?= isset($_GET['mostrarValores']) ? 'checked' : '' ?>>
                <span>Incluir valores financeiros no PDF <small>(faturamento, custo e lucro)</small></span>
            </label>
            <label class="rel-check rel-f-desccom">
                <input type="checkbox" id="descontarComissao" name="descontarComissao" value="1" <?= $descontarComissao ? 'checked' : '' ?>>
                <span>Descontar comissão do lucro <small>(saída de comissão lançada no caixa pelo pedido)</small></span>
            </label>
            <div class="rel-footer-actions">
                <a href="Relatorios?tipo=<?= relH($tipoRelatorio) ?>" class="btn btn-outline"><i class="fa-solid fa-eraser"></i> Limpar</a>
                <button type="button" class="btn btn-outline" id="btnPdf"><i class="fa-solid fa-file-pdf"></i> Imprimir PDF</button>
                <button class="btn btn-accent" type="submit"><i class="fa-solid fa-play"></i> Gerar relatório</button>
            </div>
        </div>
    </div>
    </form>

    <div class="rel-result-head">
        <span class="kpi-icon <?= $tipoAtual[3] ?>"><i class="fa-solid <?= $tipoAtual[0] ?>"></i></span>
        <div>
            <h2><?= $tipoAtual[1] ?></h2>
            <p><i class="fa-regular fa-calendar"></i> <?= relH($periodoTxt) ?>
                <?php if ($produtoNome): ?><span class="badge rel-badge"><i class="fa-solid fa-box"></i> <?= relH($produtoNome) ?></span><?php endif; ?>
                <?php if (($nomeGrupoProduto ?: $nomeGrupo) && in_array($tipoRelatorio, ['faturamento','metas','lucro'])): ?><span class="badge rel-badge"><i class="fa-solid fa-layer-group"></i> <?= relH($nomeGrupoProduto ?: $nomeGrupo) ?></span><?php endif; ?>
                <?php if ($vendedorRelNome && $tipoRelatorio === 'comissao'): ?><span class="badge rel-badge"><i class="fa-solid fa-user-tie"></i> <?= relH($vendedorRelNome) ?></span><?php endif; ?>
                <?php if ($nomeGrupoForcli && $tipoRelatorio === 'servicosForcli'): ?><span class="badge rel-badge"><i class="fa-solid fa-users"></i> <?= relH($nomeGrupoForcli) ?></span><?php endif; ?>
            </p>
        </div>
    </div>

    <!-- ============ FATURAMENTO ============ -->
    <?php if ($tipoRelatorio == 'faturamento'): ?>
    <div class="rel-kpis">
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-sack-dollar"></i></div><div><div class="kpi-label">Faturamento</div><div class="kpi-value"><?= relMoeda($totalFaturamento) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-receipt"></i></div><div><div class="kpi-label">Pedidos</div><div class="kpi-value"><?= number_format((int)$totalPedidos, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-ticket"></i></div><div><div class="kpi-label">Ticket médio</div><div class="kpi-value"><?= relMoeda($ticketMedio) ?></div></div></div>
    </div>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-chart-area"></i></div>
            <div><h3>Faturamento por dia</h3><p>Evolução diária no período selecionado</p></div>
        </div>
        <div class="section-card-body">
            <?php if (empty($dias)): ?>
                <div class="empty-state"><i class="fa-solid fa-chart-line"></i><h3>Sem movimentação</h3><p>Nenhum faturamento encontrado no período.</p></div>
            <?php else: ?>
                <div class="rel-chart"><canvas id="grafFaturamento"></canvas></div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ METAS ============ -->
    <?php if ($tipoRelatorio == 'metas'):
        $totalVendido = 0; $totalMeta = 0; $totalFatMetas = 0;
        foreach ($metas as $m) { $totalVendido += (float)($m['vendido'] ?? 0); $totalMeta += (float)($m['MetaMensal'] ?? 0); $totalFatMetas += (float)($m['Faturamento'] ?? 0); }
        $percGeral = $totalMeta > 0 ? $totalVendido / $totalMeta * 100 : 0;
    ?>
    <div class="rel-kpis">
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-cart-shopping"></i></div><div><div class="kpi-label">Total vendido</div><div class="kpi-value"><?= number_format($totalVendido, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon purple"><i class="fa-solid fa-bullseye"></i></div><div><div class="kpi-label">Total da meta</div><div class="kpi-value"><?= number_format($totalMeta, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-percent"></i></div><div><div class="kpi-label">Atingimento geral</div><div class="kpi-value"><?= number_format($percGeral, 1, ',', '.') ?>%</div></div></div>
    </div>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-table-list"></i></div>
            <div><h3>Metas mensais por produto</h3><p><?= count($metas) ?> produto(s)</p></div>
        </div>
        <div class="table-wrapper rel-table">
            <table class="data-table">
                <thead><tr><th>Produto</th><th class="num">Vendido</th><th class="num">Meta</th><th class="num">Falta</th><th style="width:220px">% da meta</th><th class="num">Faturamento</th></tr></thead>
                <tbody>
                <?php if (empty($metas)): ?>
                    <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-bullseye"></i><h3>Nenhum resultado</h3><p>Sem vendas no mês selecionado.</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($metas as $m):
                    $meta = (float)($m['MetaMensal'] ?? 0); $vendido = (float)($m['vendido'] ?? 0);
                    $perc = $meta > 0 ? ($vendido / $meta) * 100 : 0;
                    $cls = $perc >= 100 ? 'ok' : ($perc >= 60 ? 'mid' : 'low');
                ?>
                    <tr>
                        <td class="rel-name"><?= relH($m['Nome']) ?></td>
                        <td class="num"><?= number_format($vendido, 0, ',', '.') ?></td>
                        <td class="num"><?= number_format($meta, 0, ',', '.') ?></td>
                        <td class="num"><?= number_format(max(0, $meta - $vendido), 0, ',', '.') ?></td>
                        <td><div class="rel-progress <?= $cls ?>"><div class="bar"><span style="width:<?= min(100, $perc) ?>%"></span></div><b><?= number_format($perc, 1, ',', '.') ?>%</b></div></td>
                        <td class="num"><?= relMoeda($m['Faturamento'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($metas)): ?>
                <tfoot><tr><td>Total</td><td class="num"><?= number_format($totalVendido, 0, ',', '.') ?></td><td class="num"><?= number_format($totalMeta, 0, ',', '.') ?></td><td class="num"><?= number_format(max(0, $totalMeta - $totalVendido), 0, ',', '.') ?></td><td><?= number_format($percGeral, 1, ',', '.') ?>%</td><td class="num"><?= relMoeda($totalFatMetas) ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ LUCRO ============ -->
    <?php if ($tipoRelatorio == 'lucro'):
        $totalLucro = 0; $totalFat = 0; $totalCusto = 0; $totalQtd = 0;
        foreach ($lucroProdutos as $l) { $totalLucro += (float)($l['lucro'] ?? 0); $totalFat += (float)($l['faturamento'] ?? 0); $totalCusto += (float)($l['custoTotal'] ?? 0); $totalQtd += (float)($l['quantidade'] ?? 0); }
        $margemGeral = $totalFat > 0 ? $totalLucro / $totalFat * 100 : 0;
    ?>
    <div class="rel-kpis rel-kpis-4">
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-sack-dollar"></i></div><div><div class="kpi-label">Faturamento</div><div class="kpi-value"><?= relMoeda($totalFat) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon red"><i class="fa-solid fa-coins"></i></div><div><div class="kpi-label">Custo</div><div class="kpi-value"><?= relMoeda($totalCusto) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-arrow-trend-up"></i></div><div><div class="kpi-label">Lucro</div><div class="kpi-value <?= $totalLucro < 0 ? 'neg' : 'pos' ?>"><?= relMoeda($totalLucro) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-percent"></i></div><div><div class="kpi-label">Margem</div><div class="kpi-value"><?= number_format($margemGeral, 1, ',', '.') ?>%</div></div></div>
    </div>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-table-list"></i></div>
            <div><h3>Lucro por produto</h3><p><?= count($lucroProdutos) ?> produto(s) — pedidos cancelados não entram no cálculo · lucro = faturamento − custo<?= $descontarComissao ? ' − comissão (' . relMoeda(array_sum(array_column($lucroProdutos, 'comissao'))) . ')' : '' ?></p></div>
        </div>
        <div class="table-wrapper rel-table">
            <table class="data-table">
                <thead><tr><th>Produto</th><th class="num">Qtd</th><th class="num">Faturamento</th><th class="num">Custo</th><th class="num">Lucro</th><th class="num">Margem</th><th class="num">Ticket médio</th></tr></thead>
                <tbody>
                <?php if (empty($lucroProdutos)): ?>
                    <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-sack-dollar"></i><h3>Nenhum resultado</h3><p>Sem vendas no período selecionado.</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($lucroProdutos as $l):
                    $fat = (float)($l['faturamento'] ?? 0); $custo = (float)($l['custoTotal'] ?? 0);
                    $lucro = (float)($l['lucro'] ?? 0); $qtd = (float)($l['quantidade'] ?? 0);
                    $margem = $fat > 0 ? ($lucro / $fat) * 100 : 0;
                    $ticketProduto = $qtd > 0 ? $fat / $qtd : 0;
                ?>
                    <tr>
                        <td class="rel-name"><?= relH($l['Nome']) ?></td>
                        <td class="num"><?= number_format($qtd, 0, ',', '.') ?></td>
                        <td class="num"><?= relMoeda($fat) ?></td>
                        <td class="num muted"><?= relMoeda($custo) ?></td>
                        <td class="num <?= $lucro >= 0 ? 'pos' : 'neg' ?>"><?= relMoeda($lucro) ?></td>
                        <td class="num"><span class="rel-pill <?= $margem >= 0 ? 'pos' : 'neg' ?>"><?= number_format($margem, 1, ',', '.') ?>%</span></td>
                        <td class="num"><?= relMoeda($ticketProduto) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($lucroProdutos)): ?>
                <tfoot><tr><td>Total</td><td class="num"><?= number_format($totalQtd, 0, ',', '.') ?></td><td class="num"><?= relMoeda($totalFat) ?></td><td class="num"><?= relMoeda($totalCusto) ?></td><td class="num <?= $totalLucro >= 0 ? 'pos' : 'neg' ?>"><?= relMoeda($totalLucro) ?></td><td class="num"><?= number_format($margemGeral, 1, ',', '.') ?>%</td><td class="num"><?= relMoeda($totalQtd > 0 ? $totalFat / $totalQtd : 0) ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ DESPESAS ============ -->
    <?php if ($tipoRelatorio == 'despesas'):
        $totalLanc = 0; foreach ($despesas as $d) { $totalLanc += (int)($d['qtdLancamentos'] ?? 0); }
    ?>
    <div class="rel-kpis">
        <div class="kpi-card"><div class="kpi-icon red"><i class="fa-solid fa-money-bill-transfer"></i></div><div><div class="kpi-label">Total de despesas</div><div class="kpi-value neg"><?= relMoeda($totalDespesas) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-list-check"></i></div><div><div class="kpi-label">Lançamentos</div><div class="kpi-value"><?= number_format($totalLanc, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-calculator"></i></div><div><div class="kpi-label">Média por lançamento</div><div class="kpi-value"><?= relMoeda($totalLanc > 0 ? $totalDespesas / $totalLanc : 0) ?></div></div></div>
    </div>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-table-list"></i></div>
            <div><h3>Despesas por categoria</h3><p><?= count($despesas) ?> categoria(s) ativa(s)</p></div>
        </div>
        <div class="table-wrapper rel-table">
            <table class="data-table">
                <thead><tr><th>Categoria</th><th class="num">Lançamentos</th><th class="num">Total gasto</th><th class="num">Média</th><th style="width:220px">% do total</th></tr></thead>
                <tbody>
                <?php if (empty($despesas)): ?>
                    <tr><td colspan="5"><div class="empty-state"><i class="fa-solid fa-file-invoice-dollar"></i><h3>Nenhuma categoria</h3><p>Cadastre tipos de despesa para ver este relatório.</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($despesas as $d):
                    $total = (float)($d['totalGasto'] ?? 0); $qtd = (int)($d['qtdLancamentos'] ?? 0);
                    $media = $qtd > 0 ? $total / $qtd : 0;
                    $perc  = $totalDespesas > 0 ? ($total / $totalDespesas) * 100 : 0;
                ?>
                    <tr class="<?= $total == 0 ? 'rel-zero' : '' ?>">
                        <td class="rel-name"><?= relH($d['Nome']) ?></td>
                        <td class="num"><?= number_format($qtd, 0, ',', '.') ?></td>
                        <td class="num neg"><?= relMoeda($total) ?></td>
                        <td class="num"><?= relMoeda($media) ?></td>
                        <td><div class="rel-progress <?= $perc > 30 ? 'low' : 'mid' ?>"><div class="bar"><span style="width:<?= min(100, $perc) ?>%"></span></div><b><?= number_format($perc, 1, ',', '.') ?>%</b></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($despesas)): ?>
                <tfoot><tr><td>Total</td><td class="num"><?= number_format($totalLanc, 0, ',', '.') ?></td><td class="num neg"><?= relMoeda($totalDespesas) ?></td><td class="num"><?= relMoeda($totalLanc > 0 ? $totalDespesas / $totalLanc : 0) ?></td><td>100%</td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ SERVIÇOS POR CLIENTE ============ -->
    <?php if ($tipoRelatorio == 'servicosForcli'):
        $totalQtdForcli = 0; foreach ($servicosForcli as $sf) { $totalQtdForcli += (float)($sf['TotalServicos'] ?? 0); }
    ?>
    <div class="rel-kpis">
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-users"></i></div><div><div class="kpi-label">Clientes atendidos</div><div class="kpi-value"><?= count($servicosForcli) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-sack-dollar"></i></div><div><div class="kpi-label">Faturamento</div><div class="kpi-value"><?= relMoeda($totalServicosForcli) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-arrow-trend-up"></i></div><div><div class="kpi-label">Lucro</div><div class="kpi-value pos"><?= relMoeda($totalLucroForcli) ?></div></div></div>
    </div>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-table-list"></i></div>
            <div><h3>Serviços por cliente</h3><p>Ordenado pela quantidade de serviços/produtos</p></div>
        </div>
        <div class="table-wrapper rel-table">
            <table class="data-table">
                <thead><tr><th style="width:50px">#</th><th>Cliente</th><th class="num">Serviços / produtos</th><th class="num">Faturamento</th><th class="num">Lucro</th><th class="num">% do faturamento</th></tr></thead>
                <tbody>
                <?php if (empty($servicosForcli)): ?>
                    <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-users"></i><h3>Nenhum resultado</h3><p>Sem serviços no período selecionado.</p></div></td></tr>
                <?php endif; ?>
                <?php $pos = 0; foreach ($servicosForcli as $sf): $pos++;
                    $fatC = (float)($sf['Faturamento'] ?? 0);
                    $percC = $totalServicosForcli > 0 ? $fatC / $totalServicosForcli * 100 : 0;
                ?>
                    <tr>
                        <td><span class="rel-rank <?= $pos <= 3 ? 'top' : '' ?>"><?= $pos ?></span></td>
                        <td class="rel-name"><?= relH($sf['Nome'] ?: 'Sem cliente') ?></td>
                        <td class="num"><?= number_format((float)$sf['TotalServicos'], 0, ',', '.') ?></td>
                        <td class="num"><?= relMoeda($fatC) ?></td>
                        <td class="num pos"><?= relMoeda($sf['Lucro'] ?? 0) ?></td>
                        <td class="num"><?= number_format($percC, 1, ',', '.') ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($servicosForcli)): ?>
                <tfoot><tr><td></td><td>Total</td><td class="num"><?= number_format($totalQtdForcli, 0, ',', '.') ?></td><td class="num"><?= relMoeda($totalServicosForcli) ?></td><td class="num pos"><?= relMoeda($totalLucroForcli) ?></td><td class="num">100%</td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ============ COMISSÃO / METAS DE VENDEDORES ============ -->
    <?php if ($tipoRelatorio == 'comissao'):
        $cl = $comissaoRel['linhas'];
        $cTotVend = array_sum(array_column($cl, 'total')); $cTotCom = array_sum(array_column($cl, 'comissao'));
        $cTotMeta = array_sum(array_column($cl, 'meta')); $cTotPed = array_sum(array_column($cl, 'pedidos'));
        $cBateram = count(array_filter($cl, fn($x) => $x['bateuMeta']));
        $stNomes = implode(', ', array_map(fn($x) => COMISSAO_STATUS_NOMES[$x], $comissaoCfgRel['status']));
    ?>
    <div class="rel-kpis rel-kpis-4">
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-sack-dollar"></i></div><div><div class="kpi-label">Total vendido</div><div class="kpi-value"><?= relMoeda($cTotVend) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-hand-holding-dollar"></i></div><div><div class="kpi-label">Total de comissões</div><div class="kpi-value pos"><?= relMoeda($cTotCom) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon purple"><i class="fa-solid fa-bullseye"></i></div><div><div class="kpi-label">Atingimento geral</div><div class="kpi-value"><?= $cTotMeta > 0 ? number_format($cTotVend / $cTotMeta * 100, 1, ',', '.') . '%' : '—' ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-trophy"></i></div><div><div class="kpi-label">Bateram a meta</div><div class="kpi-value"><?= $cBateram ?> / <?= count($cl) ?></div></div></div>
    </div>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-table-list"></i></div>
            <div><h3>Comissão por vendedor</h3><p>Sobre o valor total dos pedidos · status: <?= relH($stNomes) ?> · pela <?= $comissaoCfgRel['dataBase'] === 'DataPgto' ? 'data de pagamento' : 'data do pedido' ?></p></div>
            <div class="sc-actions"><a class="btn btn-outline btn-sm" href="/gerencial/Comissoes?mes=<?= (int)date('n', strtotime($dataInicial)) ?>&ano=<?= (int)date('Y', strtotime($dataInicial)) ?>"><i class="fa-solid fa-gear"></i> Vendedores e metas</a></div>
        </div>
        <div class="table-wrapper rel-table">
            <table class="data-table">
                <thead><tr><th style="width:50px">#</th><th>Vendedor</th><th class="num">Pedidos</th><th class="num">Vendido</th><th class="num">Meta</th><th style="width:200px">% da meta</th><th class="num">% comissão</th><th class="num">Comissão</th></tr></thead>
                <tbody>
                <?php if (empty($cl)): ?>
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-user-tie"></i><h3>Nenhum vendedor</h3><p>Cadastre vendedores em Comissões / Metas e informe o vendedor nos pedidos.</p></div></td></tr>
                <?php endif; $pos = 0; foreach ($cl as $x): $pos++; $pc = $x['percMeta']; ?>
                    <tr>
                        <td><span class="rel-rank <?= $pos <= 3 && $x['total'] > 0 ? 'top' : '' ?>"><?= $pos ?></span></td>
                        <td class="rel-name"><?= relH($x['Nome']) ?><?= $x['bateuMeta'] ? ' <span class="rel-pill pos"><i class="fa-solid fa-trophy"></i> meta</span>' : '' ?></td>
                        <td class="num"><?= $x['pedidos'] ?></td>
                        <td class="num"><?= relMoeda($x['total']) ?></td>
                        <td class="num"><?= $x['meta'] > 0 ? relMoeda($x['meta']) : '—' ?></td>
                        <td><?php if ($pc !== null): ?><div class="rel-progress <?= $pc >= 100 ? 'ok' : ($pc >= 60 ? 'mid' : 'low') ?>"><div class="bar"><span style="width:<?= min(100, $pc) ?>%"></span></div><b><?= number_format($pc, 1, ',', '.') ?>%</b></div><?php else: ?><span class="muted">sem meta</span><?php endif; ?></td>
                        <td class="num"><?= number_format($x['percAplicado'], 2, ',', '.') ?>%</td>
                        <td class="num pos"><?= relMoeda($x['comissao']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if (!empty($cl)): ?>
                <tfoot><tr><td></td><td>Total</td><td class="num"><?= $cTotPed ?></td><td class="num"><?= relMoeda($cTotVend) ?></td><td class="num"><?= relMoeda($cTotMeta) ?></td><td></td><td></td><td class="num pos"><?= relMoeda($cTotCom) ?></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
    <?php if (!$vendedorRelId && $comissaoRel['semVendedor']['pedidos'] > 0): ?>
    <div class="alert alert-warning"><i class="fa-solid fa-triangle-exclamation"></i>
        <div><b><?= $comissaoRel['semVendedor']['pedidos'] ?> pedido(s)</b> do período (<?= relMoeda($comissaoRel['semVendedor']['total']) ?>) estão sem vendedor e não entram na comissão.</div></div>
    <?php endif; ?>
    <?php if ($vendedorRelId): ?>
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-receipt"></i></div>
            <div><h3>Pedidos de <?= relH($vendedorRelNome) ?></h3><p><?= count($comissaoPedidosRel) ?> pedido(s) que compõem a comissão</p></div>
        </div>
        <div class="table-wrapper rel-table">
            <table class="data-table">
                <thead><tr><th>Pedido</th><th>Data</th><th>Cliente</th><th>Placa</th><th>Status</th><th class="num">Total do pedido</th><th class="num">% com.</th><th class="num">Comissão</th></tr></thead>
                <tbody>
                <?php foreach ($comissaoPedidosRel as $pd): ?>
                    <tr onclick="window.open('/gerencial/Pedido?id=<?= (int)$pd['id'] ?>','_blank')" style="cursor:pointer">
                        <td><b>#<?= (int)$pd['id'] ?></b></td><td><?= date('d/m/Y', strtotime($pd['Data'])) ?></td>
                        <td class="rel-name"><?= relH($pd['Cliente'] ?? '-') ?></td><td><?= relH($pd['PlacaVeiculo'] ?: '—') ?></td>
                        <td><?= relH(COMISSAO_STATUS_NOMES[(int)$pd['Status']] ?? '') ?></td><td class="num muted"><?= relMoeda($pd['Total']) ?></td>
                        <td class="num"><?= $pd['PercAplicado'] === null ? 'manual' : number_format($pd['PercAplicado'], 2, ',', '.') . '%' ?></td>
                        <td class="num pos"><b><?= relMoeda($pd['Comissao']) ?></b></td>
                    </tr>
                <?php endforeach; if (!$comissaoPedidosRel): ?>
                    <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-receipt"></i><h3>Sem pedidos</h3><p>Nenhum pedido deste vendedor no período.</p></div></td></tr>
                <?php else: ?>
                    <tr style="font-weight:700"><td colspan="7" style="text-align:right">Total de comissões</td><td class="num pos"><?= relMoeda(array_sum(array_column($comissaoPedidosRel, 'Comissao'))) ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div><!-- .page-content -->

<script>
    const dias       = <?= json_encode($dias) ?>;
    const valoresFat = <?= json_encode($valoresFat) ?>;
    let graficoFaturamento = null;

    const grupos       = <?= json_encode($grupos ?? []) ?>;
    const produtos     = <?= json_encode($produtos ?? []) ?>;
    const gruposForcli = <?= json_encode($gruposForcli ?? []) ?>;

    const $id = (i) => document.getElementById(i);
    const form = $id('formRelatorio');

    function setVal(idHidden, idNome, id, nome) { $id(idHidden).value = id; $id(idNome).value = nome; }
    function limparGrupo()       { setVal('grupoId', 'grupo_nome', 0, ''); }
    function limparGrupoForcli() { setVal('grupoIdForcli', 'grupo_nome_forcli', 0, ''); }
    function limparProduto()     { setVal('produtoId', 'produtoNome', 0, ''); }
    function limparVendedor()    { setVal('vendedorId', 'vendedorNome', '', ''); }
    const vendedoresRel = <?= json_encode(array_map(fn($v) => ['id' => (int)$v['id'], 'Nome' => $v['Nome'], 'Situacao' => $v['Inativo'] ? 'Inativo' : 'Ativo'], $vendedoresRel), JSON_UNESCAPED_UNICODE) ?>;
    function pesquisarVendedor() {
        AdSearch.open({
            title: 'Selecionar vendedor', subtitle: 'Mostra a comissão e os pedidos de um vendedor', icon: 'fa-user-tie',
            placeholder: 'Buscar vendedor...', avatar: false, items: vendedoresRel,
            columns: [{ key: 'Nome', label: 'Vendedor', main: true }, { key: 'Situacao', label: 'Situação', width: '110px' }], searchKeys: ['Nome'],
            onSelect: (v) => setVal('vendedorId', 'vendedorNome', v.id, v.Nome || ''),
            allowClear: true, onClear: limparVendedor
        });
    }

    function pesquisarProduto() {
        AdSearch.open({
            title: 'Selecionar produto / serviço', subtitle: 'Filtra o relatório por um produto específico',
            icon: 'fa-box', placeholder: 'Buscar produto...', avatar: false,
            items: produtos, columns: [{ key: 'Nome', label: 'Produto', main: true }], searchKeys: ['Nome'],
            onSelect: (p) => setVal('produtoId', 'produtoNome', p.id, p.Nome || ''),
            allowClear: true, onClear: limparProduto
        });
    }
    function pesquisarGrupo() {
        AdSearch.open({
            title: 'Selecionar grupo de produto', icon: 'fa-layer-group', placeholder: 'Buscar grupo...', avatar: false,
            items: grupos, columns: [{ key: 'Nome', label: 'Grupo', main: true }], searchKeys: ['Nome'],
            onSelect: (g) => setVal('grupoId', 'grupo_nome', g.Id, g.Nome || ''),
            allowClear: true, onClear: limparGrupo
        });
    }
    function pesquisarGrupoForcli() {
        AdSearch.open({
            title: 'Selecionar grupo de clientes', icon: 'fa-users', placeholder: 'Buscar grupo...', avatar: false,
            items: gruposForcli, columns: [{ key: 'Nome', label: 'Grupo', main: true }], searchKeys: ['Nome'],
            onSelect: (g) => setVal('grupoIdForcli', 'grupo_nome_forcli', g.Id, g.Nome || ''),
            allowClear: true, onClear: limparGrupoForcli
        });
    }

    <?php if ($tipoRelatorio == 'faturamento'): ?>
    if ($id('grafFaturamento') && window.Chart) {
        const cs = getComputedStyle(document.documentElement);
        const accent = (cs.getPropertyValue('--accent') || '#f97316').trim();
        const muted  = (cs.getPropertyValue('--text-muted') || '#64748b').trim();
        const ctx = $id('grafFaturamento').getContext('2d');
        const grad = ctx.createLinearGradient(0, 0, 0, 320);
        grad.addColorStop(0, accent + '55'); grad.addColorStop(1, accent + '00');
        graficoFaturamento = new Chart(ctx, {
            type: 'line',
            data: { labels: dias, datasets: [{ label: 'Faturamento', data: valoresFat, borderColor: accent, backgroundColor: grad,
                    pointBackgroundColor: accent, pointRadius: 3, borderWidth: 2.5, tension: 0.35, fill: true }] },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                plugins: { legend: { display: false },
                    tooltip: { callbacks: { label: (c) => ' R$ ' + Number(c.parsed.y).toLocaleString('pt-BR', { minimumFractionDigits: 2 }) } } },
                scales: {
                    x: { grid: { display: false }, ticks: { color: muted } },
                    y: { beginAtZero: true, ticks: { color: muted, callback: (v) => 'R$ ' + v.toLocaleString('pt-BR') } }
                }
            }
        });
    }
    <?php endif; ?>

    /* VISIBILIDADE DOS FILTROS POR TIPO */
    const tipoInput = $id('tipoRelatorio');
    const regras = {
        faturamento:    { datas: 1, mes: 0, ano: 0, produto: 0, grupo: 1, grupoforcli: 0, vendedor: 0, desccom: 0 },
        metas:          { datas: 0, mes: 1, ano: 1, produto: 1, grupo: 1, grupoforcli: 0, vendedor: 0, desccom: 0 },
        lucro:          { datas: 1, mes: 0, ano: 0, produto: 1, grupo: 1, grupoforcli: 0, vendedor: 0, desccom: 1 },
        despesas:       { datas: 1, mes: 0, ano: 0, produto: 0, grupo: 0, grupoforcli: 0, vendedor: 0, desccom: 0 },
        servicosForcli: { datas: 1, mes: 0, ano: 0, produto: 0, grupo: 0, grupoforcli: 1, vendedor: 0, desccom: 1 },
        comissao:       { datas: 1, mes: 0, ano: 0, produto: 0, grupo: 0, grupoforcli: 0, vendedor: 1, desccom: 0 }
    };
    function atualizarCampos() {
        const r = regras[tipoInput.value] || regras.faturamento;
        Object.keys(r).forEach(k => document.querySelectorAll('.rel-f-' + k).forEach(el => el.style.display = r[k] ? '' : 'none'));
    }
    atualizarCampos();

    document.querySelectorAll('.rel-type').forEach(b => b.addEventListener('click', () => {
        tipoInput.value = b.dataset.tipo;
        document.querySelectorAll('.rel-type').forEach(x => x.classList.toggle('active', x === b));
        atualizarCampos();
        form.submit();
    }));
    $id('mesSelect').addEventListener('change', () => form.submit());
    $id('anoSelect').addEventListener('change', () => form.submit());

    /* PDF */
    function gerarPdf(e) {
        if (e) e.preventDefault();
        const f = document.createElement('form');
        f.method = 'POST'; f.action = 'Relatorio/PDF'; f.target = '_blank';
        const add = (n, v) => { const i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; f.appendChild(i); };
        const tipo = tipoInput.value;

        add('grupoId', $id('grupoId').value);
        add('dataInicial', form.querySelector('input[name="dataInicial"]').value);
        add('dataFinal', form.querySelector('input[name="dataFinal"]').value);
        add('tipo', tipo);
        add('mostrarValores', $id('mostrarValores').checked ? 1 : 0);
        add('descontarComissao', $id('descontarComissao').checked ? 1 : 0);
        if (tipo === 'metas') { add('mes', $id('mesSelect').value); add('ano', $id('anoSelect').value); }
        if (tipo === 'comissao') add('vendedorId', $id('vendedorId').value);
        if (tipo === 'metas' || tipo === 'lucro') {
            add('produtoId', $id('produtoId').value);
            add('produtoNome', $id('produtoNome').value);
        }
        if (tipo === 'servicosForcli') add('grupoIdForcli', $id('grupoIdForcli').value);
        if (tipo === 'faturamento' && graficoFaturamento) add('graficoBase64', graficoFaturamento.toBase64Image());
        document.body.appendChild(f);
        f.submit();
        f.remove();
    }
    $id('btnPdf').addEventListener('click', gerarPdf);
    $id('btnPdfTop').addEventListener('click', gerarPdf);
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
