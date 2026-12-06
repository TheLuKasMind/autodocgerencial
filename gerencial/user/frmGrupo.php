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

$id = $_GET['Codigo'] ?? null;

if ($id) {
    $dados = ExSqlNET(
        "SELECT * FROM grupos WHERE id = ? AND idEmpresa = ?",
        null,
        [$id, $_SESSION['idEmpresa']]
    );
    $dados = $dados[0] ?? null;
    $Alterando = true;
    if (!$dados) {
        $_SESSION['mensagem_erro'] = "Grupo não encontrado.";
        header("Location: Grupos");
        exit;
    }
} else {
    $Alterando = false;
    $dados = [];
}

$msgRetorno = '';
$tipoMsg = '';

if ((($_SERVER['REQUEST_METHOD'] === 'POST') && isset($_POST['salvar'])) || isset($_POST['excluir'])) {
    $dados = [];
    $dados['idEmpresa'] = $_SESSION['idEmpresa'] ?? null;
    $dados['Nome'] = trim($_POST['Nome'] ?? '');
    $dados['Tipo'] = $_POST['Tipo'] ?? '';
    $dados['Inativo'] = isset($_POST['Inativo']) ? 1 : 0;
    $dados['id'] = $id;

    if (isset($_POST['salvar']) && $dados['Nome'] === '') {
        $_SESSION['mensagem_erro'] = "Informe o nome do grupo.";
        header("Location: Grupos");
        exit;
    }

    if (isset($_POST['salvar']) && $dados['Tipo'] === '') {
        $_SESSION['mensagem_erro'] = "Informe o tipo do grupo.";
        header("Location: Grupos");
        exit;
    }

    if ($Alterando === false && isset($_POST['salvar'])) {
        $retorno = Grupo($dados, "CADASTRAR");
        if ($retorno === "") {
            $_SESSION['mensagem_sucesso'] = "Grupo cadastrado com sucesso!";
            header("Location: Grupos");
            exit;
        } else {
            $_SESSION['mensagem_erro'] = "Erro ao cadastrar o grupo. Erro -> " . $retorno;
            header("Location: Grupos");
            exit;
        }
    } elseif ($Alterando === true && isset($_POST['salvar'])) {
        $retorno = Grupo($dados, "ATUALIZAR");
        if ($retorno === "") {
            $_SESSION['mensagem_sucesso'] = "Grupo atualizado com sucesso!";
            header("Location: Grupos");
            exit;
        } else {
            $_SESSION['mensagem_erro'] = "Erro ao atualizar o grupo. Erro -> " . $retorno;
            header("Location: Grupos");
            exit;
        }
    } elseif (isset($_POST['excluir'])) {
        $retorno = Grupo($dados, "EXCLUIR");
        if ($retorno === "") {
            $_SESSION['mensagem_sucesso'] = "Grupo excluído com sucesso!";
            header("Location: Grupos");
            exit;
        } else {
            $_SESSION['mensagem_erro'] = "Erro ao excluir o grupo. Erro -> " . $retorno;
            header("Location: Grupos");
            exit;
        }
    }
}

?>
<?php $pageTitle = $Alterando ? 'Editar Grupo' : 'Novo Grupo'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmGrupo.css?v=<?= @filemtime(__DIR__ . '/../css/pages/frmGrupo.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<?php $tipoAtual = $Alterando ? (string)($dados['Tipo'] ?? '') : ''; ?>
<div class="page-content grp-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-layer-group" style="color:var(--accent)"></i> <?= $Alterando ? 'Editar Grupo' : 'Novo Grupo' ?></h1>
            <p><?= $Alterando ? 'Atualize as informações deste grupo.' : 'Organize produtos e clientes em grupos para facilitar a gestão.' ?></p>
        </div>
        <div class="page-header-actions">
            <a href="Grupos" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <form method="post" id="formGrupo">
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-layer-group"></i></div>
                <div>
                    <h3>Dados do grupo</h3>
                    <p>Nome, tipo e situação do grupo.</p>
                </div>
                <?php if ($Alterando): ?>
                    <div class="sc-actions">
                        <span class="badge <?= (int)($dados['Inativo'] ?? 0) === 1 ? 'badge-muted' : 'badge-success' ?>"><?= (int)($dados['Inativo'] ?? 0) === 1 ? 'Inativo' : 'Ativo' ?></span>
                    </div>
                <?php endif; ?>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-12">
                        <label class="form-label" for="Nome">Nome do grupo <span class="grp-req">*</span></label>
                        <input type="text" class="form-control" name="Nome" id="Nome"
                               placeholder="Ex.: Licenciamento, Clientes VIP..."
                               value="<?= $Alterando ? htmlspecialchars($dados['Nome'] ?? '', ENT_QUOTES, 'UTF-8') : '' ?>"
                               required autofocus>
                    </div>

                    <div class="form-group col-12">
                        <label class="form-label">Tipo do grupo <span class="grp-req">*</span></label>
                        <div class="grp-tipos">
                            <label class="grp-tipo">
                                <input type="radio" name="Tipo" value="C" required <?= $tipoAtual === 'C' ? 'checked' : '' ?>>
                                <span class="grp-tipo-card">
                                    <i class="fa-solid fa-users"></i>
                                    <span><strong>Clientes</strong><small>Agrupa clientes / fornecedores</small></span>
                                </span>
                            </label>
                            <label class="grp-tipo">
                                <input type="radio" name="Tipo" value="P" required <?= $tipoAtual === 'P' ? 'checked' : '' ?>>
                                <span class="grp-tipo-card">
                                    <i class="fa-solid fa-box-open"></i>
                                    <span><strong>Produtos / Serviços</strong><small>Agrupa itens de venda</small></span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="grp-switch">
                            <input type="checkbox" name="Inativo" value="1"
                                   <?= ($Alterando && (int)($dados['Inativo'] ?? 0) === 1) ? 'checked' : '' ?>>
                            <span class="grp-switch-ui"></span>
                            <span><strong>Grupo inativo</strong><small>Permanece cadastrado, mas identificado como inativo na listagem.</small></span>
                        </label>
                    </div>
                </div>
            </div>
            <div class="section-card-footer">
                <a href="Grupos" class="btn btn-outline">Cancelar</a>
                <?php if ($Alterando): ?>
                    <button type="button" class="btn btn-danger" onclick="confirmarExclusaoGrupo()"><i class="fa-solid fa-trash"></i> Excluir</button>
                    <button type="submit" name="excluir" id="btnExcluirReal" hidden formnovalidate></button>
                <?php endif; ?>
                <button type="submit" name="salvar" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar</button>
            </div>
        </div>
    </form>

</div>
<script>
function confirmarExclusaoGrupo() {
    AdConfirm.open({
        title: 'Excluir grupo?',
        message: 'Essa ação não pode ser desfeita.',
        details: [['Grupo', document.getElementById('Nome').value || '—']],
        confirmText: 'Excluir',
        variant: 'danger',
        onConfirm: () => document.getElementById('btnExcluirReal').click()
    });
}
</script>
<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
