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
$msgRetorno = "";
$tipoMsg = "";

$despesas = ExSqlNET("SELECT *
    FROM tipodespesa
    WHERE inativo = 0
    AND idEmpresa = ". $idEmpresa ."
    ORDER BY descricao ASC
");

$forcli = ExSqlNET("
    SELECT *
    FROM forcli
    WHERE inativo = 0
    AND idEmpresa = ". $idEmpresa ."
    ORDER BY Nome ASC
    LIMIT 50
");

$clientesEncontrados = [];

if (isset($_GET['buscar_clientes']) && $_GET['buscar_clientes'] == 1) {
    header('Content-Type: application/json');
    $termo = trim($_GET['q'] ?? '');
    $idEmpresa = $_SESSION['idEmpresa'];

    $sql = "SELECT id, Nome, RazaoSocial, Documento 
            FROM forcli 
            WHERE idEmpresa = ? 
            AND Inativo = 0";
    
    $params = [$idEmpresa];

    if ($termo !== '') {
        $sql .= " AND (Nome LIKE ? OR RazaoSocial LIKE ? OR Documento LIKE ?)";
        $params[] = "%$termo%";
        $params[] = "%$termo%";
        $params[] = "%$termo%";
    }

    $sql .= " ORDER BY Nome LIMIT 20";

    $clientesEncontrados = ExSqlNET($sql, null, $params);
    echo json_encode($clientesEncontrados ?: []);
    exit;
}

$Alterando = false;

$msgRetorno = $_SESSION['mensagem_error'] ?? "";
$tipoMsg = !empty($msgRetorno) ? "error" : "";

unset($_SESSION['mensagem_error']);

/* =========================
   RECEBER POST
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar'])) {

    // $data       = $_POST['data'] ?? date('Y-m-d H:i:s');
    $dataPost = $_POST['data'] ?? date('Y-m-d');
    $data = $dataPost . ' ' . date('H:i:s');

    $descricao  = $_POST['descricao'] ?? '';
    $valor      = $_POST['valor'] ?? 0;
    $forcli     = $_POST['forcli'] ?? 0;
    $dados['idForcli'] = (int)$forcli;

    $tipodespesa = $_POST['tipodespesa'] ?? null;
    
    if (empty($tipodespesa)) {
        $msgRetorno = "Informe o tipo de despesa/conta!";
        $tipoMsg = "error";
        $_SESSION['mensagem_error'] = $msgRetorno;
        header('Location: /gerencial/BoletimCaixa/Lancamento');
        exit;
    }

    $valor = str_replace('.', '', $valor);
    $valor = str_replace(',', '.', $valor);

    // $dadosTipoDepesa = ExSqlNET("SELECT * FROM tipodespesa WHERE idEmpresa = $idEmpresa AND id = $tipodespesa");
    
    $dadosTipoDepesa = ExSqlNET(
        "SELECT * FROM tipodespesa WHERE idEmpresa = ? AND id = ?",
        null,
        [$idEmpresa, $tipodespesa]
    );


    $dadosTipoDepesa = $dadosTipoDepesa[0] ?? null;

    $tipoMov = 'AJUSTE';

    if (!empty($dadosTipoDepesa)) {

        $acao = (int) $dadosTipoDepesa['Acao'];

        if ($acao == 1) {
            $tipoMov = 'ENTRADA';
        } elseif ($acao == -1) {
            $tipoMov = 'SAIDA';
        }
    }
    
    $dados['idEmpresa'] = $idEmpresa;
    $dados['TipoDespesa'] = $tipodespesa;
    $dados['Descricao'] = $descricao;
    $dados['Valor'] = $valor;
    $dados['Data'] = $data;
    // $dados['idForcli'] = $forcli;
    
    // if (!isset($forcli) || $forcli === "" || $forcli === "undefined") {
    if (!isset($forcli) || $forcli === "") {
        $dados['idForcli'] = 0;
    } else {
        $dados['idForcli'] = intval($forcli);
    }
    
    $dados['idServProd'] = 0;
    $dados['DataPgto'] = $data;
    $dados['ValorPgto'] = $valor;
    $dados['UserAlt'] = $_SESSION['usuario_id'];
    $dados['TipoMov'] = $tipoMov;
    $dados['CaixaGeral'] = 0;
    $dados['ControleOrigem'] = 0;

    $dados['idUser'] = $_SESSION['usuario_id']  ?? 0;

    $retorno = MovimentoCC($dados, "CADASTRAR");
    if ($retorno === "") {
        $msgRetorno = "Lançamento cadastrado com sucesso!";
        $tipoMsg = "success";
        // $_SESSION['mensagem_sucesso'] = $msgRetorno;
        header('Location: /gerencial/BoletimCaixa');
        exit;
    } else {
        $msgRetorno = "Erro ao cadastrar lançamento no boletim de caixa! Erro -> ". $retorno;
        $tipoMsg = "error";
        $_SESSION['mensagem_error'] = $msgRetorno;
    }

}

?>

<?php $pageTitle = 'Lançamento de Caixa'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmBoletimCaixaLcto.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmBoletimCaixaLcto.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content lc-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-cash-register" style="color:var(--accent);"></i> Novo Lançamento de Caixa</h1>
            <p>Registre uma entrada ou saída no boletim de caixa do dia.</p>
        </div>
        <div class="page-header-actions">
            <a href="/gerencial/BoletimCaixa" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Voltar ao boletim</a>
        </div>
    </div>

    <?php if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?> mb-4">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
        <?= htmlspecialchars($msgRetorno) ?>
    </div>
    <?php endif;
    if ($tipoMsg === 'success') { $_POST = []; }
    ?>

    <div class="alert alert-danger mb-4" id="lcErro" style="display:none;">
        <i class="fa-solid fa-circle-exclamation"></i> <span></span>
    </div>

    <form method="post" id="formLcto" autocomplete="off" onsubmit="return validarLcto()">
    <div class="lc-grid">

        <!-- COLUNA PRINCIPAL -->
        <div class="lc-main">
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-file-invoice-dollar"></i></div>
                    <div>
                        <h3>Dados do lançamento</h3>
                        <p>A conta escolhida define se o movimento é entrada ou saída.</p>
                    </div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">

                        <div class="form-group col-12">
                            <label class="form-label">Conta / Tipo de despesa <span class="lc-req">*</span></label>
                            <div class="ad-lookup">
                                <input type="text" id="nomeDespesa" readonly placeholder="Clique para pesquisar a conta..." onclick="abrirModalDespesas()">
                                <button type="button" title="Limpar" onclick="limparDespesa()"><i class="fa-solid fa-xmark"></i></button>
                                <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModalDespesas()"><i class="fa-solid fa-magnifying-glass"></i></button>
                            </div>
                            <input type="hidden" id="tipodespesa" name="tipodespesa">
                        </div>

                        <div class="form-group col-12">
                            <label class="form-label" for="descricao">Descrição</label>
                            <input type="text" id="descricao" name="descricao" class="form-control" placeholder="Preenchida pela conta — edite se quiser detalhar" maxlength="200">
                        </div>

                        <div class="form-group col-12">
                            <label class="form-label">Cliente / Fornecedor <span class="lc-opt">(opcional)</span></label>
                            <div class="ad-lookup">
                                <input type="text" id="nomeForcli" readonly placeholder="Clique para pesquisar o cliente..." onclick="abrirModalForcli()">
                                <button type="button" title="Limpar" onclick="limparForcli()"><i class="fa-solid fa-xmark"></i></button>
                                <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModalForcli()"><i class="fa-solid fa-magnifying-glass"></i></button>
                            </div>
                            <input type="hidden" id="forcli" name="forcli">
                        </div>

                        <div class="form-group col-6 mb-0">
                            <label class="form-label" for="valor">Valor (R$) <span class="lc-req">*</span></label>
                            <div class="lc-money">
                                <span>R$</span>
                                <input type="text" id="valor" name="valor" placeholder="0,00" inputmode="numeric" class="form-control">
                            </div>
                        </div>

                        <div class="form-group col-6 mb-0">
                            <label class="form-label" for="dataLcto">Data</label>
                            <input type="date" id="dataLcto" name="data" value="<?= date('Y-m-d') ?>" class="form-control">
                        </div>

                    </div>
                </div>
                <div class="section-card-footer">
                    <a href="/gerencial/BoletimCaixa" class="btn btn-outline">Cancelar</a>
                    <button type="submit" class="btn btn-accent" name="salvar" value="1"><i class="fa-solid fa-floppy-disk"></i> Salvar lançamento</button>
                </div>
            </div>
        </div>

        <!-- RESUMO -->
        <aside class="lc-side">
            <div class="section-card lc-resumo">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-receipt"></i></div>
                    <div>
                        <h3>Resumo</h3>
                        <p>Confira antes de salvar</p>
                    </div>
                </div>
                <div class="section-card-body">
                    <div class="lc-mov" id="rsMov" data-tipo="">
                        <i class="fa-solid fa-circle-question" id="rsMovIcon"></i>
                        <div>
                            <div class="lc-mov-label">Tipo de movimento</div>
                            <div class="lc-mov-valor" id="rsMovTxt">Selecione a conta</div>
                        </div>
                    </div>
                    <div class="lc-total">
                        <div class="lc-total-label">Valor</div>
                        <div class="lc-total-valor" id="rsValor">R$ 0,00</div>
                    </div>
                    <dl class="lc-dl">
                        <dt>Conta</dt><dd id="rsConta">—</dd>
                        <dt>Cliente</dt><dd id="rsCliente">—</dd>
                        <dt>Data</dt><dd id="rsData">—</dd>
                    </dl>
                </div>
            </div>
            <div class="lc-dica">
                <i class="fa-solid fa-lightbulb"></i>
                <span>Dica: pressione <kbd>Enter</kbd> no valor para salvar. Nas pesquisas use <kbd>↑</kbd> <kbd>↓</kbd> e <kbd>Enter</kbd>.</span>
            </div>
        </aside>

    </div>
    </form>

</div>
<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
    const despesas = <?= json_encode($despesas) ?>;
</script>

<script>
const fmtBRL = n => 'R$ ' + Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const despesaAcao = {}; // id -> Acao
despesas.forEach(d => { despesaAcao[d.id] = parseInt(d.Acao, 10) || 0; });

function formatarMoeda(campo) {
    let v = campo.value.replace(/\D/g, '');
    v = (v / 100).toFixed(2) + '';
    v = v.replace('.', ',');
    v = v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    campo.value = v;
}
document.getElementById('valor').addEventListener('input', function () { formatarMoeda(this); atualizarResumo(); });
document.getElementById('dataLcto').addEventListener('change', atualizarResumo);

/* ===================== CONTA / TIPO DE DESPESA ===================== */
function rotuloAcao(a) {
    a = parseInt(a, 10);
    if (a === 1)  return '<span class="badge badge-success">Entrada</span>';
    if (a === -1) return '<span class="badge badge-danger">Saída</span>';
    return '<span class="badge badge-muted">Ajuste</span>';
}
function abrirModalDespesas() {
    AdSearch.open({
        title: 'Selecionar conta',
        subtitle: 'Tipo de despesa / receita do lançamento',
        icon: 'fa-file-invoice-dollar',
        placeholder: 'Pesquisar conta...',
        items: despesas,
        avatar: false,
        searchKeys: ['Descricao'],
        columns: [
            { key: 'Descricao', label: 'Conta', main: true },
            { key: 'Acao', label: 'Tipo', width: '110px', align: 'center', render: v => rotuloAcao(v) },
            { key: 'ValorBase', label: 'Valor base', width: '130px', align: 'right', render: v => fmtBRL(v) }
        ],
        allowClear: !!document.getElementById('tipodespesa').value,
        onClear: limparDespesa,
        onSelect: d => selecionarDespesa(d.id, d.Descricao, d.ValorBase ?? 0)
    });
}

let ultimoValorAutomatico = 0;
function selecionarDespesa(codigo, descricao, valor) {
    document.getElementById('tipodespesa').value = codigo;
    document.getElementById('nomeDespesa').value = descricao;
    document.getElementById('descricao').value = descricao;

    const campoValor = document.getElementById('valor');
    const valorTela = parseFloat(campoValor.value.replace(/\./g, '').replace(',', '.')) || 0;
    // Só altera se estiver vazio, zero ou ainda com o último valor automático
    if (valorTela === 0 || valorTela === ultimoValorAutomatico) {
        campoValor.value = Number(valor).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        ultimoValorAutomatico = Number(valor);
    }
    atualizarResumo();
    setTimeout(() => { campoValor.focus(); campoValor.select(); }, 60);
}
function limparDespesa() {
    document.getElementById('tipodespesa').value = '';
    document.getElementById('nomeDespesa').value = '';
    atualizarResumo();
}

/* ===================== CLIENTE (busca remota) ===================== */
function abrirModalForcli() {
    AdSearch.open({
        title: 'Selecionar cliente',
        subtitle: 'Pesquise por nome, razão social ou CPF/CNPJ',
        icon: 'fa-user',
        placeholder: 'Buscar cliente...',
        source: async termo => {
            const r = await fetch('/gerencial/BoletimCaixa/Lancamento?buscar_clientes=1&q=' + encodeURIComponent(termo || ''));
            return await r.json();
        },
        columns: [
            { key: 'Nome', label: 'Nome', main: true },
            { key: 'RazaoSocial', label: 'Razão social' },
            { key: 'Documento', label: 'CPF/CNPJ', width: '170px' }
        ],
        subKey: 'Documento',
        allowClear: !!document.getElementById('forcli').value,
        onClear: limparForcli,
        onSelect: c => selecionarForcli(c.id, c.Nome || c.RazaoSocial || '')
    });
}
function selecionarForcli(id, nome) {
    document.getElementById('forcli').value = id;
    document.getElementById('nomeForcli').value = nome;
    atualizarResumo();
}
function limparForcli() {
    document.getElementById('forcli').value = '';
    document.getElementById('nomeForcli').value = '';
    atualizarResumo();
}

/* ===================== RESUMO ===================== */
function atualizarResumo() {
    const id = document.getElementById('tipodespesa').value;
    const box = document.getElementById('rsMov');
    const ic = document.getElementById('rsMovIcon');
    const tx = document.getElementById('rsMovTxt');
    let tipo = '';
    if (id) {
        const a = despesaAcao[id];
        tipo = a === 1 ? 'ent' : (a === -1 ? 'sai' : 'aju');
    }
    box.dataset.tipo = tipo;
    ic.className = 'fa-solid ' + ({ ent: 'fa-arrow-down', sai: 'fa-arrow-up', aju: 'fa-sliders' }[tipo] || 'fa-circle-question');
    tx.textContent = ({ ent: 'Entrada no caixa', sai: 'Saída do caixa', aju: 'Ajuste' }[tipo] || 'Selecione a conta');

    const v = parseFloat(document.getElementById('valor').value.replace(/\./g, '').replace(',', '.')) || 0;
    const sinal = tipo === 'ent' ? '+ ' : (tipo === 'sai' ? '- ' : '');
    const rv = document.getElementById('rsValor');
    rv.textContent = sinal + fmtBRL(v);
    rv.dataset.tipo = tipo;

    document.getElementById('rsConta').textContent = document.getElementById('nomeDespesa').value || '—';
    document.getElementById('rsCliente').textContent = document.getElementById('nomeForcli').value || '—';
    const d = document.getElementById('dataLcto').value;
    document.getElementById('rsData').textContent = d ? d.split('-').reverse().join('/') : '—';
}

function mostrarErro(msg) {
    const el = document.getElementById('lcErro');
    el.querySelector('span').textContent = msg;
    el.style.display = '';
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
function validarLcto() {
    if (!document.getElementById('tipodespesa').value) {
        mostrarErro('Informe a conta / tipo de despesa.');
        abrirModalDespesas();
        return false;
    }
    const v = parseFloat(document.getElementById('valor').value.replace(/\./g, '').replace(',', '.')) || 0;
    if (v <= 0) {
        mostrarErro('Informe um valor maior que zero.');
        document.getElementById('valor').focus();
        return false;
    }
    return true;
}

window.addEventListener('load', function () {
    atualizarResumo();
    setTimeout(() => {
        const campoValor = document.getElementById('valor');
        campoValor.focus();
        campoValor.select();
    }, 50);
});
</script>
</body>
</html>
