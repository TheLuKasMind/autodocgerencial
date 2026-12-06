<?php

require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

$idEmpresa = $_SESSION['idEmpresa'];

$msg = '';
$tipoMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    $valor = isset($_POST['valor']) && $_POST['valor'] !== '' ? formataValorGravacao($_POST['valor']) : 0;
    $descricao = $_POST['descricao'] ?? '';
    $tipo = $_POST['tipo'] ?? '';
    $dataHoraAtual = date('Y-m-d H:i:s');

    $dados['idEmpresa'] = $idEmpresa;

    $dados['TipoDespesa'] = $_POST['TipoDespesa'] ?? 0;
    $dados['Descricao'] = $descricao ?? '';
    $dados['Valor'] = $valor ?? 0;
    $dados['Data'] = $dataHoraAtual ?? date('Y-m-d H:i:s');
    $dados['idForcli'] = $_POST['idForcli'] ?? 0;
    $dados['idServProd'] = $_POST['idServProd'] ?? 0;
    $dados['DataPgto'] = $dataHoraAtual ?? date('Y-m-d H:i:s');
    $dados['ValorPgto'] = $valor ?? 0;
    $dados['UserAlt'] = $_SESSION['usuario_id'] ?? 0;
    $dados['TipoMov'] = $tipo ?? '';
    $dados['CaixaGeral'] = $_POST['CaixaGeral'] ?? 1;
    $dados['ControleOrigem'] = $_POST['ControleOrigem'] ?? 0;

    $dados['idUser'] = $_SESSION['usuario_id']  ?? 0;

    $dados['Controle'] = !empty($_POST['idExcluir']) ? $_POST['idExcluir'] : 0;
    $dados['idUser'] = $_SESSION['usuario_id'];
        
    // ================= EXCLUIR =================
    if (isset($_POST['idExcluir']) && $_POST['idExcluir'] != '') {

        $retorno = MovimentoCC($dados,"EXCLUIRCONTROLE");

        if ($retorno === "") {
            $tipoMsg = "success";
            $msg = "Movimento excluído com sucesso!";
        } else {
            $tipoMsg = "error";
            $msg = "Erro ao excluir movimento: ".$retorno;
        }

    }else if (isset($_POST['valor']) && isset($_POST['descricao']) && isset($_POST['tipo'])) { // // ================= SALVAR =================

       
        $retorno = MovimentoCC($dados, "CADASTRAR");

        if ($retorno === "") {
            $tipoMsg = "success";
            $msg = "Movimento registrado com sucesso!";
        } else {
            $tipoMsg = "error";
            $msg = "Erro ao cadastrar movimento, contate o administrador! Erro: ".$retorno;
        }

    }
}
// ================= TOTAL GERAL =================

$resumo = ExSqlNET("
    SELECT 
        SUM(CASE WHEN TipoMov = 'ENTRADA' THEN Valor ELSE 0 END) entradas,
        SUM(CASE WHEN TipoMov = 'SAIDA' THEN Valor ELSE 0 END) saidas,
        SUM(CASE WHEN TipoMov = 'AJUSTE' THEN Valor ELSE 0 END) ajustes
    FROM movimentocc
    WHERE idEmpresa = ?
    AND CaixaGeral = 1 
", null, [$idEmpresa]);

$entradas = $resumo[0]['entradas'] ?? 0;
$saidas   = $resumo[0]['saidas'] ?? 0;
$ajustes  = $resumo[0]['ajustes'] ?? 0;

$totalGeral = ($entradas - $saidas) + $ajustes;


// ================= HISTÓRICO =================

$lista = ExSqlNET("
    SELECT Controle, Data, Descricao, Valor, TipoMov
    FROM movimentocc
    WHERE idEmpresa = ?
    AND CaixaGeral = 1 
    ORDER BY Data DESC
", null, [$idEmpresa]);
?>

<?php $pageTitle = 'Financeiro Geral'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmFinanceiro.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmFinanceiro.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content fin-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-chart-line" style="color:var(--accent);"></i> Financeiro Geral</h1>
            <p>Controle de entradas, saídas e ajustes manuais no caixa geral.</p>
        </div>
    </div>

    <?php if ($msg): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?> mb-4">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
        <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; if ($tipoMsg === 'success') { $_POST = []; } ?>

    <!-- KPI Cards -->
    <div class="grid-auto mb-6">
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-arrow-trend-up"></i></div>
            <div>
                <div class="kpi-label">Entradas</div>
                <div class="kpi-value text-success">R$&nbsp;<?= number_format($entradas,2,',','.') ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon red"><i class="fa-solid fa-arrow-trend-down"></i></div>
            <div>
                <div class="kpi-label">Saídas</div>
                <div class="kpi-value text-danger">R$&nbsp;<?= number_format($saidas,2,',','.') ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-sliders"></i></div>
            <div>
                <div class="kpi-label">Ajustes</div>
                <div class="kpi-value" style="color:var(--accent-dark);">R$&nbsp;<?= number_format($ajustes,2,',','.') ?></div>
            </div>
        </div>
        <div class="kpi-card fin-kpi-saldo <?= $totalGeral >= 0 ? 'pos' : 'neg' ?>">
            <div class="kpi-icon <?= $totalGeral >= 0 ? 'green' : 'red' ?>"><i class="fa-solid fa-scale-balanced"></i></div>
            <div>
                <div class="kpi-label">Saldo Total</div>
                <div class="kpi-value <?= $totalGeral >= 0 ? 'text-success' : 'text-danger' ?>">R$&nbsp;<?= number_format($totalGeral,2,',','.') ?></div>
            </div>
        </div>
    </div>

    <!-- Novo lançamento -->
    <form method="post" class="section-card mb-6" id="formNovo">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-plus"></i></div>
            <div>
                <h3>Novo Lançamento</h3>
                <p>Registre uma entrada, saída ou ajuste manual no caixa geral.</p>
            </div>
        </div>
        <div class="section-card-body">
            <div class="fin-tipo-group" role="radiogroup" aria-label="Tipo">
                <label class="fin-tipo ent"><input type="radio" name="tipo" value="ENTRADA" checked><span><i class="fa-solid fa-arrow-down"></i> Entrada</span></label>
                <label class="fin-tipo sai"><input type="radio" name="tipo" value="SAIDA"><span><i class="fa-solid fa-arrow-up"></i> Saída</span></label>
                <label class="fin-tipo aju"><input type="radio" name="tipo" value="AJUSTE"><span><i class="fa-solid fa-sliders"></i> Ajuste</span></label>
            </div>
            <div class="form-grid">
                <div class="form-group col-3 mb-0">
                    <label class="form-label">Valor (R$)</label>
                    <input type="text" name="valor" id="valor" class="form-control fin-valor" placeholder="0,00" inputmode="numeric" required>
                </div>
                <div class="form-group col-9 mb-0">
                    <label class="form-label">Descrição</label>
                    <input type="text" name="descricao" class="form-control" placeholder="Ex.: Aporte de capital, retirada, correção de saldo..." required>
                </div>
            </div>
        </div>
        <div class="section-card-footer">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar lançamento</button>
        </div>
    </form>

    <!-- Histórico -->
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
            <div>
                <h3>Histórico de movimentos</h3>
                <p><?= count($lista) ?> lançamento(s) no caixa geral</p>
            </div>
            <div class="sc-actions">
                <div class="fin-busca">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="filtroHist" class="form-control" placeholder="Filtrar histórico...">
                </div>
            </div>
        </div>
        <div class="table-scroll">
            <table class="data-table" id="tabHist">
                <thead>
                    <tr>
                        <th style="width:150px;">Data / Hora</th>
                        <th style="width:110px;">Tipo</th>
                        <th>Descrição</th>
                        <th style="text-align:right;width:160px;">Valor</th>
                        <th style="width:110px;text-align:center;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach($lista as $l):
                    $cor = $badgeClass = $sinal = '';
                    if ($l['TipoMov'] === 'ENTRADA')     { $cor='var(--success)'; $sinal='+'; $badgeClass='badge-success'; }
                    elseif ($l['TipoMov'] === 'SAIDA')   { $cor='var(--danger)';  $sinal='-'; $badgeClass='badge-danger'; }
                    elseif ($l['TipoMov'] === 'AJUSTE')  { $cor='var(--accent-dark)'; $sinal='±'; $badgeClass='badge-accent'; }
                    $dataFmt  = date('d/m/Y H:i', strtotime($l['Data']));
                    $valorFmt = $sinal.' R$ '.number_format($l['Valor'],2,',','.');
                ?>
                <tr>
                    <td class="fin-data"><?= $dataFmt ?></td>
                    <td><span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($l['TipoMov']) ?></span></td>
                    <td><?= htmlspecialchars($l['Descricao']) ?></td>
                    <td style="text-align:right;font-weight:700;color:<?= $cor ?>;white-space:nowrap;"><?= htmlspecialchars($valorFmt) ?></td>
                    <td style="text-align:center;">
                        <button type="button" class="btn-row danger" title="Excluir lançamento"
                                data-id="<?= (int)$l['Controle'] ?>"
                                data-desc="<?= htmlspecialchars($l['Descricao'], ENT_QUOTES) ?>"
                                data-tipo="<?= htmlspecialchars($l['TipoMov'], ENT_QUOTES) ?>"
                                data-valor="<?= htmlspecialchars($valorFmt, ENT_QUOTES) ?>"
                                data-data="<?= $dataFmt ?>"
                                onclick="confirmarExclusao(this)">
                            <i class="fa-solid fa-trash-can"></i> Excluir
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($lista)): ?>
                <tr><td colspan="5">
                    <div class="empty-state">
                        <i class="fa-solid fa-chart-line"></i>
                        <h3>Nenhum movimento registrado</h3>
                        <p>Use o formulário acima para adicionar lançamentos.</p>
                    </div>
                </td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div><!-- /page-content -->

<!-- Form oculto de exclusão (submetido após AdConfirm) -->
<form method="post" id="formExcluir" style="display:none;">
    <input type="hidden" name="idExcluir" id="idExcluir">
</form>

<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
function confirmarExclusao(btn) {
    var d = btn.dataset;
    AdConfirm.open({
        title: 'Excluir lançamento?',
        message: 'Esta ação não pode ser desfeita. O saldo do caixa geral será recalculado.',
        details: [['Data', d.data], ['Tipo', d.tipo], ['Descrição', d.desc], ['Valor', d.valor]],
        confirmText: 'Excluir',
        variant: 'danger',
        onConfirm: function () {
            document.getElementById('idExcluir').value = d.id;
            document.getElementById('formExcluir').submit();
        }
    });
}
document.getElementById('valor').addEventListener('input', function(){
    let v = this.value.replace(/\D/g,'');
    v = (v/100).toFixed(2)+'';
    v = v.replace('.',',').replace(/\B(?=(\d{3})+(?!\d))/g,'.');
    this.value = v;
});
document.getElementById('filtroHist').addEventListener('input', function(){
    var t = this.value.toLowerCase();
    document.querySelectorAll('#tabHist tbody tr').forEach(function(tr){
        if (tr.querySelector('.empty-state')) return;
        tr.style.display = tr.textContent.toLowerCase().indexOf(t) >= 0 ? '' : 'none';
    });
});
</script>
</body>
</html>
