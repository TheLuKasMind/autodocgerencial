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
date_default_timezone_set('America/Sao_Paulo');

$idEmpresa = $_SESSION['idEmpresa'];
$dataHoje = date('Y-m-d');

$dataInicial = $_GET['dataInicial'] ?? date('Y-m-d');
$dataFinal   = $_GET['dataFinal'] ?? date('Y-m-d');

// ================= CAIXA HOJE =================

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

$saldo = $entradas - $saidas;


// ================= MOVIMENTOS =================

$lista = ExSqlNET("
    SELECT Data As Data, Descricao, Valor, TipoMov, Controle, ControleOrigem As Pedido
    FROM movimentocc

    WHERE idEmpresa = ?
    AND CaixaGeral = 0
    AND DATE(Data) BETWEEN ? AND ?
    ORDER BY Data DESC
", null, [$idEmpresa, $dataInicial, $dataFinal]);


if(isset($_POST['excluir']) && !empty($_POST['lancamentos'])){

    $ids = array_map('intval', $_POST['lancamentos']);
    
    $dados['idEmpresa'] = $idEmpresa;
    $dados['Controle'] = $ids;
    
    MovimentoCC($dados, "EXCLUIRCONTROLE");

    header("Location: ".$_SERVER['REQUEST_URI']);
    exit;
}

$qtdEnt = 0; $qtdSai = 0;
foreach ($lista as $l) { if ($l['TipoMov'] == 'ENTRADA') $qtdEnt++; elseif ($l['TipoMov'] == 'SAIDA') $qtdSai++; }
$periodoTxt = $dataInicial === $dataFinal
    ? date('d/m/Y', strtotime($dataInicial))
    : date('d/m/Y', strtotime($dataInicial)).' a '.date('d/m/Y', strtotime($dataFinal));
?>

<?php $pageTitle = 'Boletim de Caixa'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmBoletimCaixa.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmBoletimCaixa.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content bc-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-cash-register" style="color:var(--accent);"></i> Boletim de Caixa</h1>
            <p>Controle completo das entradas, saídas e saldo do caixa.</p>
        </div>
        <div class="page-header-actions">
            <a href="/gerencial/BoletimCaixa/Imprimir?dataInicial=<?= urlencode($dataInicial) ?>&dataFinal=<?= urlencode($dataFinal) ?>" class="btn btn-outline" target="_blank">
                <i class="fa-solid fa-print"></i> Imprimir
            </a>
            <a href="/gerencial/BoletimCaixa/Lancamento" class="btn btn-accent">
                <i class="fa-solid fa-plus"></i> Novo Lançamento
            </a>
        </div>
    </div>

    <!-- Filtro de período -->
    <form method="GET" class="filter-bar mb-6 bc-filtro">
        <div class="form-group mb-0">
            <label class="form-label">Data inicial</label>
            <input type="date" name="dataInicial" id="fDataIni" class="form-control" value="<?= htmlspecialchars($dataInicial) ?>">
        </div>
        <div class="form-group mb-0">
            <label class="form-label">Data final</label>
            <input type="date" name="dataFinal" id="fDataFim" class="form-control" value="<?= htmlspecialchars($dataFinal) ?>">
        </div>
        <div class="bc-atalhos">
            <button type="button" class="btn btn-outline btn-sm" onclick="periodo('hoje')">Hoje</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="periodo('ontem')">Ontem</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="periodo('7')">7 dias</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="periodo('mes')">Este mês</button>
        </div>
        <button type="submit" class="btn btn-accent"><i class="fa-solid fa-filter"></i> Filtrar</button>
    </form>

    <!-- KPI Summary -->
    <div class="grid-auto mb-6">
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-arrow-trend-up"></i></div>
            <div>
                <div class="kpi-label">Entradas</div>
                <div class="kpi-value text-success">R$&nbsp;<?= number_format($entradas,2,',','.') ?></div>
                <div class="kpi-sub"><?= $qtdEnt ?> lançamento(s)</div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon red"><i class="fa-solid fa-arrow-trend-down"></i></div>
            <div>
                <div class="kpi-label">Saídas</div>
                <div class="kpi-value text-danger">R$&nbsp;<?= number_format($saidas,2,',','.') ?></div>
                <div class="kpi-sub"><?= $qtdSai ?> lançamento(s)</div>
            </div>
        </div>
        <div class="kpi-card bc-kpi-saldo">
            <div class="kpi-icon orange"><i class="fa-solid fa-scale-balanced"></i></div>
            <div>
                <div class="kpi-label">Saldo do período</div>
                <div class="kpi-value <?= $saldo >= 0 ? 'text-success' : 'text-danger' ?>">R$&nbsp;<?= number_format($saldo,2,',','.') ?></div>
                <div class="kpi-sub"><?= htmlspecialchars($periodoTxt) ?></div>
            </div>
        </div>
    </div>

    <!-- Tabela de movimentos -->
    <form method="POST" id="formMovs">
        <input type="hidden" name="excluir" value="1">
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-list-ul"></i></div>
                <div>
                    <h3>Movimentos do período</h3>
                    <p><?= count($lista) ?> movimento(s) &middot; <?= htmlspecialchars($periodoTxt) ?></p>
                </div>
                <div class="sc-actions">
                    <span class="bc-sel" id="bcSel">Nenhum selecionado</span>
                    <button type="button" class="btn btn-danger btn-sm" id="btnExcluirSel" disabled onclick="excluirSelecionados()">
                        <i class="fa-solid fa-trash-can"></i> Excluir selecionados
                    </button>
                </div>
            </div>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:44px;text-align:center;"><input type="checkbox" class="bc-check" onclick="marcarTodos(this)"></th>
                            <th style="width:150px;">Data</th>
                            <th style="width:110px;">Tipo</th>
                            <th>Descrição</th>
                            <th style="width:100px;">Pedido</th>
                            <th style="width:160px;text-align:right;">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach($lista as $l):
                        $cor = 'var(--text)'; $sinal = ''; $badgeClass = 'badge badge-muted';
                        if ($l['TipoMov'] == 'ENTRADA') { $cor = 'var(--success)'; $sinal = '+ '; $badgeClass = 'badge badge-success'; }
                        elseif ($l['TipoMov'] == 'SAIDA') { $cor = 'var(--danger)'; $sinal = '- '; $badgeClass = 'badge badge-danger'; }
                    ?>
                        <tr>
                            <td style="text-align:center;"><input type="checkbox" class="bc-check" name="lancamentos[]" value="<?= (int)$l['Controle'] ?>" onchange="atualizarSel()"></td>
                            <td class="bc-data"><?= date('d/m/Y H:i', strtotime($l['Data'])) ?></td>
                            <td><span class="<?= $badgeClass ?>"><?= htmlspecialchars($l['TipoMov']) ?></span></td>
                            <td><?= htmlspecialchars($l['Descricao']) ?></td>
                            <td><?= $l['Pedido'] ? '<span class="bc-pedido">#'.htmlspecialchars($l['Pedido']).'</span>' : '<span class="text-muted">—</span>' ?></td>
                            <td style="text-align:right;color:<?= $cor ?>;font-weight:700;white-space:nowrap;">
                                <?= $sinal ?>R$ <?= number_format($l['Valor'],2,',','.') ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(empty($lista)): ?>
                        <tr><td colspan="6">
                            <div class="empty-state">
                                <i class="fa-solid fa-cash-register"></i>
                                <h3>Nenhum movimento no período</h3>
                                <p>Altere o período ou registre um novo lançamento.</p>
                            </div>
                        </td></tr>
                    <?php endif; ?>
                    </tbody>
                    <?php if(!empty($lista)): ?>
                    <tfoot>
                        <tr class="bc-total">
                            <td colspan="5">Saldo do período</td>
                            <td style="text-align:right;color:<?= $saldo >= 0 ? 'var(--success)' : 'var(--danger)' ?>;">R$ <?= number_format($saldo,2,',','.') ?></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </form>

</div>
<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
function marcarTodos(source){
    document.querySelectorAll('input[name="lancamentos[]"]').forEach(c => { c.checked = source.checked; });
    atualizarSel();
}
function atualizarSel(){
    var n = document.querySelectorAll('input[name="lancamentos[]"]:checked').length;
    document.getElementById('bcSel').textContent = n ? n + ' selecionado(s)' : 'Nenhum selecionado';
    document.getElementById('btnExcluirSel').disabled = n === 0;
}
function excluirSelecionados(){
    var marc = document.querySelectorAll('input[name="lancamentos[]"]:checked');
    if (!marc.length) return;
    var total = 0;
    marc.forEach(function(c){ total++; });
    AdConfirm.open({
        title: 'Excluir lançamentos selecionados?',
        message: 'Esta ação não pode ser desfeita.',
        details: [['Selecionados', total + ' lançamento(s)']],
        confirmText: 'Excluir',
        variant: 'danger',
        onConfirm: function(){ document.getElementById('formMovs').submit(); }
    });
}
function periodo(tipo){
    var d = new Date(), ini = new Date(d), fim = new Date(d);
    if (tipo === 'ontem') { ini.setDate(d.getDate()-1); fim = new Date(ini); }
    else if (tipo === '7') { ini.setDate(d.getDate()-6); }
    else if (tipo === 'mes') { ini = new Date(d.getFullYear(), d.getMonth(), 1); }
    var f = function(x){ return x.getFullYear()+'-'+String(x.getMonth()+1).padStart(2,'0')+'-'+String(x.getDate()).padStart(2,'0'); };
    document.getElementById('fDataIni').value = f(ini);
    document.getElementById('fDataFim').value = f(fim);
    document.querySelector('.bc-filtro').submit();
}
</script>
</body>
</html>
