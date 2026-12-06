<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

$id = $_GET['id'] ?? null;
$dados = [];
$dadosCusto = [];
$quantidadeMes = 0;
$percentual = 0;
$nomeGrupo = '';

if ($id) {
    $dados = ExSqlNET(
        "SELECT * FROM servprod WHERE id = ? AND idEmpresa = ?",
        null,
        [$id, $_SESSION['idEmpresa']]
    );
    $dados = $dados[0] ?? null;

    if ($dados) {
        $dadosCusto = ExSqlNET("SELECT Data, ValorCusto, ValorVenda, Unidade,
            CASE Unidade WHEN 1 THEN 'UNIDADE' WHEN 2 THEN 'PACOTE' WHEN 3 THEN 'HORA' WHEN 4 THEN 'MENSAL' END AS UnidadeLiteral
            FROM servprodcusto WHERE servprod = ? AND idEmpresa = ? ORDER BY Data DESC",
            null, [$dados['id'], $_SESSION['idEmpresa']]);

        $dadosMeta = ExSqlNET("SELECT SUM(Qtd) AS Total
            FROM movimentoitem
            LEFT JOIN movimento ON movimento.id = movimentoitem.ControleMovimento
            WHERE ServProd = ? AND movimento.idEmpresa = ?
            AND MONTH(Data) = MONTH(CURDATE()) AND YEAR(Data) = YEAR(CURDATE())",
            null, [$id, $_SESSION['idEmpresa']]);

        $Alterando = true;
        $quantidadeMes = $dadosMeta[0]['Total'] ?? 0;
        $metaMensal = $dados['MetaMensal'] ?? 0;
        if ($metaMensal > 0) {
            $percentual = ($quantidadeMes / $metaMensal) * 100;
        }
    } else {
        $Alterando = false;
        $dados = [];
    }
} else {
    $Alterando = false;
}

$msgRetorno = '';
$tipoMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['salvar']) || isset($_POST['excluir']))) {
    $dadosPost = [];
    $dadosPost['Tipo'] = $_POST['Tipo'] ?? null;
    switch ((string)$dadosPost['Tipo']) {
        case '1': $dadosPost['Tipo'] = 1; break;
        case '2': $dadosPost['Tipo'] = 2; break;
    }

    $dadosPost['SolicitaVeiculo'] = isset($_POST['SolicitaVeiculo']) ? 1 : 0;
    $dadosPost['idEmpresa'] = $_SESSION['idEmpresa'] ?? null;
    $dadosPost['Nome'] = $_POST['Nome'] ?? '';
    $dadosPost['Inativo'] = isset($_POST['inativo']) ? 1 : 0;
    $dadosPost['Descricao'] = $_POST['Descricao'] ?? '';
    $dadosPost['Unidade'] = $_POST['Unidade'] ?? '';
    $dadosPost['ValorCusto'] = formataValorGravacao($_POST['valorCusto'] ?? 0);
    $dadosPost['ValorVenda'] = formataValorGravacao($_POST['valorVenda'] ?? 0);
    $dadosPost['id'] = $id;
    $dadosPost['Codigo'] = retornaProximoCod("servprod");
    $dadosPost['ServProd'] = $dadosPost['Codigo'];
    $dadosPost['MetaMensal'] = (int)($_POST['MetaMensal'] ?? 0);
    $dadosPost['Grupo'] = !empty($_POST['grupo']) ? (int)$_POST['grupo'] : 0;

    if ($Alterando === false && isset($_POST['salvar'])) {
        $retorno = ServProd($dadosPost, "CADASTRAR");
        if ($retorno === "") {
            $msgRetorno = "Produto / Serviço cadastrado com sucesso!";
            $tipoMsg = "success";
            $_SESSION['mensagem_sucesso'] = $msgRetorno;
            $dadosPost['ServProd'] = $_SESSION['idGerado'];
            $retorno = ServProdCusto($dadosPost, "CADASTRAR");
            if ($retorno === "") {
                $_SESSION['mensagem_sucesso'] = "Produto / Serviço cadastrado com sucesso!";
                header('Location: Produtos');
                exit;
            }
            $msgRetorno = "Erro ao cadastrar MovimentoCusto Produto / Serviço. Erro -> " . $retorno;
            $tipoMsg = "error";
        } else {
            $msgRetorno = "Erro ao cadastrar o Produto / Serviço. Erro -> " . $retorno;
            $tipoMsg = "error";
        }
    } elseif ($Alterando === true && isset($_POST['salvar'])) {
        $dadosAtual = ExSqlNET("SELECT ValorCusto, ValorVenda FROM servprod WHERE id = ? AND idEmpresa = ?", null, [$dadosPost['id'], $_SESSION['idEmpresa']]);
        $dadosAtual = $dadosAtual[0] ?? null;
        $valorCustoAtual = (float)($dadosAtual['ValorCusto'] ?? 0);
        $valorVendaAtual = (float)($dadosAtual['ValorVenda'] ?? 0);
        $valorCustoNovo = (float)$dadosPost['ValorCusto'];
        $valorVendaNovo = (float)$dadosPost['ValorVenda'];
        $cadastrarHistorico = ($valorCustoAtual != $valorCustoNovo || $valorVendaAtual != $valorVendaNovo);

        $retorno = ServProd($dadosPost, "ATUALIZAR");
        if ($retorno === "") {
            if ($cadastrarHistorico) {
                $dadosPost['ServProd'] = $dadosPost['id'];
                $retornoHistorico = ServProdCusto($dadosPost, "CADASTRAR");
                if ($retornoHistorico !== "") {
                    $msgRetorno = "Produto atualizado, mas erro ao gravar histórico de custo. Erro -> " . $retornoHistorico;
                    $tipoMsg = "error";
                } else {
                    $_SESSION['mensagem_sucesso'] = "Produto atualizado com sucesso!";
                    header('Location: Produtos');
                    exit;
                }
            } else {
                $_SESSION['mensagem_sucesso'] = "Produto atualizado com sucesso!";
                header('Location: Produtos');
                exit;
            }
        } else {
            $msgRetorno = "Erro ao atualizar o Produto / Serviço. Erro -> " . $retorno;
            $tipoMsg = "error";
        }
    } elseif (isset($_POST['excluir'])) {
        $dadosPost['servprod'] = $id;
        $retorno = ServProd($dadosPost, "EXCLUIR");
        $retornoCusto = ServProdCusto($dadosPost, "EXCLUIR");
        if ($retorno === "" && $retornoCusto === "") {
            $msgRetorno = "Produto / Serviço excluído com sucesso!";
            $_SESSION['mensagem_sucesso'] = $msgRetorno;
            $tipoMsg = "success";
            header('Location: Produtos');
            exit;
        }
        $msgRetorno = "Erro ao excluir o Produto / Serviço. Erro -> " . $retorno . $retornoCusto;
        $tipoMsg = "error";
    }
    // Mantém os valores preenchidos na tela quando ocorre erro de gravação.
    if ($tipoMsg === 'error') {
        $dados = array_merge($dados ?? [], $dadosPost);
    }
}

$grupos = ExSqlNET("SELECT Id, Nome FROM grupos WHERE idEmpresa = ? AND Tipo = 'P' ORDER BY Nome", null, [$_SESSION['idEmpresa']]);
if (!empty($dados['Grupo'])) {
    $grupoSelecionado = ExSqlNET("SELECT Nome FROM grupos WHERE Id = ? AND idEmpresa = ?", null, [$dados['Grupo'], $_SESSION['idEmpresa']]);
    if ($grupoSelecionado) {
        $nomeGrupo = $grupoSelecionado[0]['Nome'];
    }
}
?>
<?php $pageTitle = $Alterando ? 'Editar Produto / Serviço' : 'Novo Produto / Serviço'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmServProd.css?v=<?= @filemtime(__DIR__ . '/../css/pages/frmServProd.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<?php
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$vTipo = (string)($_POST['Tipo'] ?? ($dados['Tipo'] ?? 1));
$vUn = (string)($_POST['Unidade'] ?? ($dados['Unidade'] ?? 1));
$metaMensalVal = (int)($dados['MetaMensal'] ?? 0);
$pctBar = max(0, min(100, (float)$percentual));
?>
<div class="page-content sp-page">

    <form method="post" id="formServProd">

        <div class="page-header">
            <div class="page-header-left">
                <h1><i class="fa-solid fa-box-open" style="color:var(--accent)"></i> <?= $Alterando ? 'Editar Produto / Serviço' : 'Novo Produto / Serviço' ?></h1>
                <p><?= $Alterando ? 'Atualize as informações, preços e metas deste cadastro.' : 'Cadastre produtos e serviços com custos, preços e metas.' ?></p>
            </div>
            <div class="page-header-actions">
                <a href="Produtos" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        <?php if ($msgRetorno): ?>
            <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'error' ?>">
                <?= $h($msgRetorno) ?>
            </div>
        <?php endif; ?>

        <?php if ($Alterando): ?>
        <div class="sp-kpis">
            <div class="kpi-card">
                <div class="kpi-icon red"><i class="fa-solid fa-tags"></i></div>
                <div><div class="kpi-label">Custo atual</div><div class="kpi-value">R$ <?= number_format((float)($dados['ValorCusto'] ?? 0), 2, ',', '.') ?></div></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon green"><i class="fa-solid fa-sack-dollar"></i></div>
                <div><div class="kpi-label">Venda atual</div><div class="kpi-value">R$ <?= number_format((float)($dados['ValorVenda'] ?? 0), 2, ',', '.') ?></div></div>
            </div>
            <div class="kpi-card">
                <div class="kpi-icon orange"><i class="fa-solid fa-bullseye"></i></div>
                <div style="flex:1;min-width:0">
                    <div class="kpi-label">Meta do mês</div>
                    <div class="kpi-value"><?= $h($quantidadeMes) ?> <small>/ <?= $metaMensalVal ?: '—' ?></small></div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-circle-info"></i></div>
                <div>
                    <h3>Dados do produto ou serviço</h3>
                    <p>Informações principais e classificação.</p>
                </div>
                <?php if ($Alterando): ?>
                    <div class="sc-actions">
                        <span class="badge <?= (int)($dados['Inativo'] ?? 0) === 1 ? 'badge-danger' : 'badge-success' ?>"><?= (int)($dados['Inativo'] ?? 0) === 1 ? 'Inativo' : 'Ativo' ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-9">
                        <label class="form-label" for="Nome">Nome <span class="sp-req">*</span></label>
                        <input class="form-control" type="text" id="Nome" name="Nome" required
                            placeholder="Nome do produto ou serviço"
                            value="<?= $h($_POST['Nome'] ?? ($dados['Nome'] ?? '')) ?>">
                    </div>
                    <div class="form-group col-3">
                        <label class="form-label" for="Codigo">Código</label>
                        <input class="form-control" type="text" id="Codigo" placeholder="Automático"
                            value="<?= $h($dados['Codigo'] ?? '') ?>" readonly>
                    </div>

                    <div class="form-group col-6">
                        <label class="form-label" for="grupo_nome">Grupo</label>
                        <input type="hidden" name="grupo" id="grupo_id"
                            value="<?= $h($_POST['grupo'] ?? ($dados['Grupo'] ?? '')) ?>">
                        <div class="ad-lookup">
                            <input type="text" id="grupo_nome" readonly placeholder="Clique para pesquisar..."
                                value="<?= $h($nomeGrupo) ?>" onclick="abrirModal('grupo')">
                            <button type="button" title="Limpar" onclick="limparGrupo()"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar grupo" onclick="abrirModal('grupo')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="form-group col-3">
                        <label class="form-label" for="Tipo">Tipo</label>
                        <select class="form-control" name="Tipo" id="Tipo">
                            <option value="1" <?= $vTipo === '1' ? 'selected' : '' ?>>Serviço</option>
                            <option value="2" <?= $vTipo === '2' ? 'selected' : '' ?>>Produto</option>
                        </select>
                    </div>
                    <div class="form-group col-3">
                        <label class="form-label" for="Unidade">Unidade</label>
                        <select class="form-control" name="Unidade" id="Unidade">
                            <option value="1" <?= $vUn === '1' ? 'selected' : '' ?>>Unidade</option>
                            <option value="2" <?= $vUn === '2' ? 'selected' : '' ?>>Pacote</option>
                            <option value="3" <?= $vUn === '3' ? 'selected' : '' ?>>Hora</option>
                            <option value="4" <?= $vUn === '4' ? 'selected' : '' ?>>Mensal</option>
                        </select>
                    </div>

                    <div class="form-group col-12">
                        <label class="form-label" for="Descricao">Descrição</label>
                        <textarea class="form-control" id="Descricao" name="Descricao" rows="3"
                            placeholder="Descrição detalhada (opcional)"><?= $h($_POST['Descricao'] ?? ($dados['Descricao'] ?? '')) ?></textarea>
                    </div>

                    <div class="col-6">
                        <label class="sp-switch">
                            <input type="checkbox" name="SolicitaVeiculo" id="SolicitaVeiculo"
                                <?= (isset($_POST['SolicitaVeiculo']) || (!isset($_POST['salvar']) && !isset($_POST['excluir']) && !empty($dados['SolicitaVeiculo']))) ? 'checked' : '' ?>>
                            <span class="sp-switch-ui"></span>
                            <span><strong>Solicita dados do veículo</strong><small>Pede placa/renavam ao lançar este item.</small></span>
                        </label>
                    </div>
                    <div class="col-6">
                        <label class="sp-switch">
                            <input type="checkbox" id="inativo" name="inativo" value="1"
                                <?= (isset($_POST['inativo']) || (!isset($_POST['salvar']) && !isset($_POST['excluir']) && (int)($dados['Inativo'] ?? 0) === 1)) ? 'checked' : '' ?>>
                            <span class="sp-switch-ui"></span>
                            <span><strong>Inativo</strong><small>Oculta o item nos novos lançamentos.</small></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="sp-two">
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-dollar-sign"></i></div>
                    <div><h3>Valores</h3><p>Custo e preço de venda praticados.</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-6">
                            <label class="form-label" for="valorCusto">Valor de custo (R$)</label>
                            <input class="form-control sp-money" type="text" id="valorCusto" name="valorCusto"
                                inputmode="decimal" placeholder="0,00"
                                value="<?= $h($_POST['valorCusto'] ?? (isset($dados['ValorCusto']) ? number_format((float)$dados['ValorCusto'], 2, ',', '.') : '')) ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="valorVenda">Valor de venda (R$)</label>
                            <input class="form-control sp-money" type="text" id="valorVenda" name="valorVenda"
                                inputmode="decimal" placeholder="0,00"
                                value="<?= $h($_POST['valorVenda'] ?? (isset($dados['ValorVenda']) ? number_format((float)$dados['ValorVenda'], 2, ',', '.') : '')) ?>">
                        </div>
                        <div class="col-12">
                            <div class="sp-margin" id="spMargem">Margem: —</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-bullseye"></i></div>
                    <div><h3>Meta mensal</h3><p>Acompanhe a meta de vendas do mês.</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-6">
                            <label class="form-label" for="MetaMensal">Meta (quantidade)</label>
                            <input class="form-control" type="number" name="MetaMensal" id="MetaMensal"
                                min="0" placeholder="Ex.: 100"
                                value="<?= $h($_POST['MetaMensal'] ?? ($dados['MetaMensal'] ?? '')) ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="quantidadeMes">Vendido no mês</label>
                            <input class="form-control" type="text" id="quantidadeMes" readonly value="<?= $h($quantidadeMes) ?>">
                        </div>
                        <div class="col-12">
                            <div class="sp-progress-label">
                                <span>Progresso</span>
                                <strong id="percentualMeta"><?= number_format((float)$percentual, 1, ',', '.') ?> %</strong>
                            </div>
                            <div class="sp-progress"><div style="width:<?= number_format($pctBar, 1, '.', '') ?>%"></div></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($Alterando): ?>
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div><h3>Histórico de custos e preços</h3><p>Alterações anteriores de custo, venda e unidade.</p></div>
                <div class="sc-actions"><span class="badge"><?= count($dadosCusto ?: []) ?> registro(s)</span></div>
            </div>
            <div class="section-card-body sp-nopad">
                <?php if (!empty($dadosCusto)): ?>
                    <div class="table-wrapper">
                        <table class="data-table">
                            <thead><tr><th>Data</th><th class="text-right">Custo</th><th class="text-right">Preço de venda</th><th>Unidade</th></tr></thead>
                            <tbody>
                                <?php foreach ($dadosCusto as $custo): ?>
                                    <tr>
                                        <td><?= !empty($custo['Data']) ? date('d/m/Y', strtotime($custo['Data'])) : '—' ?></td>
                                        <td class="text-right">R$ <?= number_format((float)$custo['ValorCusto'], 2, ',', '.') ?></td>
                                        <td class="text-right">R$ <?= number_format((float)$custo['ValorVenda'], 2, ',', '.') ?></td>
                                        <td><span class="badge"><?= $h($custo['UnidadeLiteral'] ?? '') ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="sp-empty"><i class="fa-regular fa-folder-open"></i> Nenhum histórico de custo cadastrado.</div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="sp-actionbar">
            <a href="Produtos" class="btn btn-outline"><i class="fa-solid fa-xmark"></i> Cancelar</a>
            <?php if ($Alterando): ?>
                <button type="button" class="btn btn-danger" onclick="confirmarExclusao()"><i class="fa-solid fa-trash"></i> Excluir</button>
            <?php endif; ?>
            <button type="submit" name="salvar" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar</button>
        </div>
        <?php if ($Alterando): ?>
            <button type="submit" name="excluir" id="btnExcluirReal" hidden formnovalidate></button>
        <?php endif; ?>
    </form>
</div>

<script>
    const grupos = <?= json_encode($grupos ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    function limparGrupo() {
        document.getElementById('grupo_id').value = '0';
        document.getElementById('grupo_nome').value = '';
    }

    function selecionarGrupo(id, nome) {
        document.getElementById('grupo_id').value = id;
        document.getElementById('grupo_nome').value = nome;
    }

    function abrirModal(tipo) {
        if (tipo !== 'grupo') return;
        AdSearch.open({
            title: 'Selecionar grupo',
            subtitle: 'Grupos de produtos e serviços',
            icon: 'fa-layer-group',
            placeholder: 'Digite o nome do grupo...',
            items: grupos || [],
            columns: [{ key: 'Nome', label: 'Grupo', main: true }],
            searchKeys: ['Nome'],
            avatar: false,
            allowClear: true,
            onClear: limparGrupo,
            onSelect: g => selecionarGrupo(g.Id, g.Nome || '')
        });
    }

    function confirmarExclusao() {
        AdConfirm.open({
            title: 'Excluir produto / serviço?',
            message: 'Essa ação não pode ser desfeita.',
            details: [['Nome', document.getElementById('Nome').value || '—'], ['Código', document.getElementById('Codigo').value || '—']],
            confirmText: 'Excluir',
            variant: 'danger',
            onConfirm: () => document.getElementById('btnExcluirReal').click()
        });
    }

    function formatarMoeda(campo) {
        let valor = campo.value.replace(/\D/g, '');
        valor = (Number(valor) / 100).toFixed(2).replace('.', ',');
        campo.value = valor.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }
    function num(v) { return parseFloat((v || '0').replace(/\./g, '').replace(',', '.')) || 0; }
    function atualizarMargem() {
        const c = num(document.getElementById('valorCusto').value), v = num(document.getElementById('valorVenda').value);
        const el = document.getElementById('spMargem');
        if (!v) { el.textContent = 'Margem: —'; el.className = 'sp-margin'; return; }
        const m = v - c, p = (m / v) * 100;
        el.innerHTML = '<i class="fa-solid fa-chart-line"></i> Margem: <strong>R$ ' + m.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</strong> (' + p.toLocaleString('pt-BR', {maximumFractionDigits: 1}) + '%)';
        el.className = 'sp-margin ' + (m >= 0 ? 'pos' : 'neg');
    }
    ['valorVenda', 'valorCusto'].forEach(id => document.getElementById(id)?.addEventListener('input', function () { formatarMoeda(this); atualizarMargem(); }));
    atualizarMargem();
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
<?php if (empty($Alterando)): ?>
<script>
/* Foco inicial no cadastro novo */
window.addEventListener('load', function () {
    setTimeout(function () { var el = document.getElementById('Nome'); if (el) { el.focus(); if (el.select) el.select(); } }, 150);
});
</script>
<?php endif; ?>
</body>
</html>
