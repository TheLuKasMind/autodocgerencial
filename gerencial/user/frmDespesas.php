<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header('Location: Login');
    exit;
}

$id = $_GET['Codigo'] ?? null;
$dados = [];

if ($id) {
    $resultado = ExSqlNET(
        'SELECT * FROM tipodespesa WHERE id = ? AND idEmpresa = ?',
        null,
        [$id, $_SESSION['idEmpresa']]
    );
    $dados = $resultado[0] ?? [];
    $Alterando = !empty($dados);
} else {
    $Alterando = false;
}

$msgRetorno = '';
$tipoMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['salvar']) || isset($_POST['excluir']))) {
    $dadosPost = [];
    $acaoSelecionada = (string)($_POST['Acao'] ?? '');
    switch ($acaoSelecionada) {
        case '1':
            $dadosPost['Acao'] = -1;
            break;
        case '2':
            $dadosPost['Acao'] = 1;
            break;
        case '3':
            $dadosPost['Acao'] = 0;
            break;
        default:
            $dadosPost['Acao'] = null;
    }

    $dadosPost['idEmpresa'] = $_SESSION['idEmpresa'] ?? null;
    $dadosPost['Categoria'] = $_POST['Categoria'] ?? null;
    $dadosPost['Inativo'] = isset($_POST['Inativo']) ? 1 : 0;
    $dadosPost['Descricao'] = trim($_POST['Nome'] ?? '');
    $dadosPost['Nome'] = trim($_POST['Nome'] ?? '');
    $dadosPost['ValorBase'] = formataValorGravacao($_POST['ValorBase'] ?? 0);
    $dadosPost['id'] = $id;

    if (isset($_POST['salvar']) && $dadosPost['Nome'] === '') {
        $_SESSION['mensagem_erro'] = 'Informe nome para a despesa / conta!';
        header('Location: Despesas');
        exit;
    }

    if (isset($_POST['salvar']) && !$Alterando) {
        $dadosPost['Codigo'] = retornaProximoCod('tipodespesa');
        $retorno = Despesa($dadosPost, 'CADASTRAR');
        if ($retorno === '') {
            $_SESSION['mensagem_sucesso'] = 'Despesa / Conta cadastrada com sucesso!';
        } else {
            $_SESSION['mensagem_erro'] = 'Erro ao cadastrar a despesa / conta. Erro -> ' . $retorno;
        }
        header('Location: Despesas');
        exit;
    } elseif (isset($_POST['salvar']) && $Alterando) {
        $retorno = Despesa($dadosPost, 'ATUALIZAR');
        if ($retorno === '') {
            $_SESSION['mensagem_sucesso'] = 'Despesa / Conta atualizada com sucesso!';
        } else {
            $_SESSION['mensagem_erro'] = 'Erro ao atualizar a despesa / conta. Erro -> ' . $retorno;
        }
        header('Location: Despesas');
        exit;
    } elseif (isset($_POST['excluir'])) {
        $retorno = Despesa($dadosPost, 'EXCLUIR');
        if ($retorno === '') {
            $_SESSION['mensagem_sucesso'] = 'Despesa / Conta excluída com sucesso!';
        } else {
            $_SESSION['mensagem_erro'] = 'Erro ao excluir a despesa / conta. Erro -> ' . $retorno;
        }
        header('Location: Despesas');
        exit;
    }
}

$acaoAtual = $Alterando ? (string)($dados['Acao'] ?? '') : '-1';
if (!in_array($acaoAtual, ['-1', '1', '0'], true)) {
    $acaoAtual = '-1'; // mesmo padrão do antigo <select> (primeira opção)
}
$categoriaAtual = $Alterando ? (string)($dados['Categoria'] ?? '') : '1';
$valorBaseAtual = '';
if ($Alterando && isset($dados['ValorBase'])) {
    $valorBaseAtual = number_format((float)str_replace(',', '.', (string)$dados['ValorBase']), 2, ',', '.');
}
?>
<?php $pageTitle = $Alterando ? 'Editar Despesa / Conta' : 'Nova Despesa / Conta'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmDespesas.css?v=<?= @filemtime(__DIR__ . '/../css/pages/frmDespesas.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content dp-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-file-invoice-dollar" style="color:var(--accent)"></i> <?= $Alterando ? 'Editar Despesa / Conta' : 'Nova Despesa / Conta' ?></h1>
            <p><?= $Alterando ? 'Atualize as informações desta despesa ou conta.' : 'Cadastre e organize as despesas e contas do seu sistema.' ?></p>
        </div>
        <div class="page-header-actions">
            <a href="Despesas" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <form method="post" id="formDespesa">
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-receipt"></i></div>
                <div>
                    <h3>Dados da despesa / conta</h3>
                    <p>Descrição, valor base e classificação.</p>
                </div>
                <?php if ($Alterando): ?>
                    <div class="sc-actions">
                        <span class="badge <?= (int)($dados['Inativo'] ?? 0) === 1 ? 'badge-muted' : 'badge-success' ?>"><?= (int)($dados['Inativo'] ?? 0) === 1 ? 'Inativa' : 'Ativa' ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-8">
                        <label class="form-label" for="Nome">Nome / Descrição <span class="dp-req">*</span></label>
                        <input type="text" class="form-control" name="Nome" id="Nome"
                               placeholder="Ex.: Aluguel, Internet, Taxa Detran"
                               value="<?= $Alterando ? htmlspecialchars($dados['Descricao'] ?? '', ENT_QUOTES, 'UTF-8') : '' ?>"
                               required autofocus>
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label" for="ValorBase">Valor base (R$)</label>
                        <div class="dp-money">
                            <span>R$</span>
                            <input type="text" class="form-control" id="ValorBase" name="ValorBase"
                                   inputmode="decimal" placeholder="0,00"
                                   value="<?= htmlspecialchars($valorBaseAtual, ENT_QUOTES, 'UTF-8') ?>">
                        </div>
                    </div>

                    <div class="form-group col-12">
                        <label class="form-label">Tipo no boletim de caixa</label>
                        <div class="dp-seg">
                            <label><input type="radio" name="Acao" value="1" <?= $acaoAtual === '-1' ? 'checked' : '' ?>><span class="out"><i class="fa-solid fa-arrow-trend-down"></i> Saída</span></label>
                            <label><input type="radio" name="Acao" value="2" <?= $acaoAtual === '1' ? 'checked' : '' ?>><span class="in"><i class="fa-solid fa-arrow-trend-up"></i> Entrada</span></label>
                            <label><input type="radio" name="Acao" value="3" <?= $acaoAtual === '0' ? 'checked' : '' ?>><span><i class="fa-solid fa-minus"></i> Sem impacto no caixa</span></label>
                        </div>
                    </div>

                    <div class="form-group col-6">
                        <label class="form-label" for="Categoria">Categoria</label>
                        <select class="form-control" name="Categoria" id="Categoria">
                            <option value="1" <?= $categoriaAtual === '1' ? 'selected' : '' ?>>Fixa</option>
                            <option value="2" <?= $categoriaAtual === '2' ? 'selected' : '' ?>>Variável</option>
                            <option value="3" <?= $categoriaAtual === '3' ? 'selected' : '' ?>>Impostos</option>
                            <option value="4" <?= $categoriaAtual === '4' ? 'selected' : '' ?>>Serviços</option>
                            <option value="5" <?= $categoriaAtual === '5' ? 'selected' : '' ?>>Outros</option>
                        </select>
                    </div>

                    <div class="col-6 dp-switch-col">
                        <label class="dp-switch">
                            <input type="checkbox" name="Inativo" value="1"
                                   <?= ($Alterando && (int)($dados['Inativo'] ?? 0) === 1) ? 'checked' : '' ?>>
                            <span class="dp-switch-ui"></span>
                            <span><strong>Inativa</strong><small>Permanece cadastrada, identificada como inativa.</small></span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="section-card-footer">
                <a href="Despesas" class="btn btn-outline">Cancelar</a>
                <?php if ($Alterando): ?>
                    <button type="button" class="btn btn-danger" onclick="confirmarExclusaoDespesa()"><i class="fa-solid fa-trash"></i> Excluir</button>
                    <button type="submit" name="excluir" id="btnExcluirReal" hidden formnovalidate></button>
                <?php endif; ?>
                <button type="submit" name="salvar" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar</button>
            </div>
        </div>
    </form>

</div>
<?php require_once __DIR__ . '/../base/footer.php'; ?>
<script>
function formatarMoeda(campo) {
    let v = campo.value.replace(/\D/g, '');
    v = (v / 100).toFixed(2) + '';
    v = v.replace('.', ',');
    v = v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    campo.value = v;
}
document.getElementById('ValorBase')?.addEventListener('input', function () {
    formatarMoeda(this);
});
function confirmarExclusaoDespesa() {
    AdConfirm.open({
        title: 'Excluir despesa / conta?',
        message: 'Essa ação não pode ser desfeita.',
        details: [['Despesa', document.getElementById('Nome').value || '—']],
        confirmText: 'Excluir',
        variant: 'danger',
        onConfirm: () => document.getElementById('btnExcluirReal').click()
    });
}
</script>
</body>
</html>
