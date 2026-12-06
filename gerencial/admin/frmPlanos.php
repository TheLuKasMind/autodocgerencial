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

if (!isset($_SESSION['AdminGeral']) || (int)$_SESSION['AdminGeral'] !== 1) {
    header('Location: Login');
    exit;
}

global $dbGeralNET;

$erro = '';
$sucesso = '';

// Mensagens que continuam visíveis após redirecionamentos.
if (isset($_SESSION['flash_sucesso'])) {
    $sucesso = (string)$_SESSION['flash_sucesso'];
    unset($_SESSION['flash_sucesso']);
}

function h($valor): string {
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

/* ================= SALVAR ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = trim((string)($_POST['Id'] ?? ''));
    $nome = trim((string)($_POST['Nome'] ?? ''));
    $valorInformado = trim((string)($_POST['Valor'] ?? '0'));
    $valor = (float)str_replace(',', '.', str_replace('.', '', $valorInformado));
    $periodo = (string)($_POST['Periodo'] ?? 'MENSAL');
    $descricao = trim((string)($_POST['Descricao'] ?? ''));
    $status = (int)($_POST['Status'] ?? 1);

    if ($nome === '') {
        $erro = 'Informe o nome do plano.';
    } elseif (!in_array($periodo, ['MENSAL', 'TRIMESTRAL', 'ANUAL'], true)) {
        $erro = 'Selecione um período válido.';
    } elseif (!in_array($status, [0, 1], true)) {
        $erro = 'Selecione um status válido.';
    } elseif ($valor < 0) {
        $erro = 'O valor não pode ser negativo.';
    } else {
        if ($id !== '') {
            $sql = 'UPDATE planos SET Nome=?, Valor=?, Periodo=?, Descricao=?, Status=? WHERE Id=?';
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([$nome, $valor, $periodo, $descricao, $status, $id]);
            $_SESSION['flash_sucesso'] = 'Plano atualizado com sucesso.';
            header('Location: Planos');
            exit;
        } else {
            $sql = 'INSERT INTO planos (Nome, Valor, Periodo, Descricao, Status) VALUES (?, ?, ?, ?, ?)';
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([$nome, $valor, $periodo, $descricao, $status]);
            $_SESSION['flash_sucesso'] = 'Plano cadastrado com sucesso.';
            header('Location: Planos');
            exit;
        }
    }
}

/* ================= AÇÕES ================= */
if (isset($_GET['del'])) {
    $id = $_GET['del'];
    $stmt = $dbGeralNET->prepare('DELETE FROM planos WHERE Id=?');
    $stmt->execute([$id]);
    $_SESSION['flash_sucesso'] = 'Plano excluído com sucesso.';
    header('Location: Planos');
    exit;
}

if (isset($_GET['toggle'])) {
    $id = $_GET['toggle'];
    $stmt = $dbGeralNET->prepare('UPDATE planos SET Status = CASE WHEN Status=1 THEN 0 ELSE 1 END WHERE Id=?');
    $stmt->execute([$id]);
    $_SESSION['flash_sucesso'] = 'Status do plano atualizado com sucesso.';
    header('Location: Planos');
    exit;
}

/* ================= EDITAR ================= */
$edit = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $dados = ExSqlNET('SELECT * FROM planos WHERE Id=?', null, [$id]);
    if ($dados) {
        $edit = $dados[0];
    }
}

/* ================= LISTA ================= */
$planos = ExSqlNET('SELECT * FROM planos ORDER BY Id DESC') ?: [];
$valorEdit = $edit['Valor'] ?? '';
$valorEditFormatado = $valorEdit !== '' ? number_format((float)$valorEdit, 2, ',', '.') : '';
?>
<?php
/* Quantidade de empresas por plano (somente leitura, para destacar o plano mais usado) */
$usoPlanos = [];
foreach ((ExSqlNET('SELECT Plano, COUNT(*) AS Total FROM empresa GROUP BY Plano') ?: []) as $u) {
    $usoPlanos[(string)$u['Plano']] = (int)$u['Total'];
}
$idMaisUsado = '';
$maxUso = 0;
foreach ($planos as $p) {
    $pid = (string)($p['Id'] ?? $p['id'] ?? '');
    if (!empty($p['Status']) && ($usoPlanos[$pid] ?? 0) > $maxUso) { $maxUso = $usoPlanos[$pid]; $idMaisUsado = $pid; }
}
/* Exibição: ativos primeiro (ordem original mantida dentro de cada grupo) */
usort($planos, function ($a, $b) { return (int)!empty($b['Status']) <=> (int)!empty($a['Status']); });
$totAtivos = count(array_filter($planos, function ($p) { return !empty($p['Status']); }));
$periodoLabel = ['MENSAL' => 'mês', 'TRIMESTRAL' => 'trimestre', 'ANUAL' => 'ano'];
$editId = (string)($edit['Id'] ?? $edit['id'] ?? '');
$pageTitle = 'Planos'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmPlanos.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmPlanos.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content pl-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><?= $edit ? 'Editar plano' : 'Planos' ?></h1>
            <p>Gerencie os planos, valores e períodos de cobrança oferecidos às empresas.</p>
        </div>
        <div class="page-header-actions">
            <a href="Gerencial" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Painel Gerencial</a>
        </div>
    </div>

    <?php if ($erro !== ''): ?>
        <div class="alert alert-danger" role="alert"><i class="fa-solid fa-circle-exclamation"></i> <?= h($erro) ?></div>
    <?php endif; ?>
    <?php if ($sucesso !== ''): ?>
        <div class="alert alert-success" role="status"><i class="fa-solid fa-circle-check"></i> <?= h($sucesso) ?></div>
    <?php endif; ?>

    <div class="pl-layout">

        <!-- FORMULÁRIO -->
        <form method="post" class="section-card pl-form <?= $edit ? 'is-edit' : '' ?>" id="formPlano"
              action="<?= $edit ? '?edit=' . rawurlencode($editId) : 'Planos' ?>">
            <input type="hidden" name="Id" value="<?= h($editId) ?>">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid <?= $edit ? 'fa-pen-to-square' : 'fa-plus' ?>"></i></div>
                <div>
                    <h3><?= $edit ? 'Editando: ' . h($edit['Nome'] ?? '') : 'Novo plano' ?></h3>
                    <p><?= $edit ? 'Atualize os dados e salve as alterações.' : 'Cadastre um plano para disponibilizar às empresas.' ?></p>
                </div>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-12">
                        <label class="form-label" for="Nome">Nome do plano</label>
                        <input class="form-control" type="text" id="Nome" name="Nome" maxlength="150"
                               placeholder="Ex.: Plano Profissional" value="<?= h($edit['Nome'] ?? '') ?>" required>
                    </div>
                    <div class="form-group col-6">
                        <label class="form-label" for="Valor">Valor (R$)</label>
                        <input class="form-control pl-valor-input" type="text" id="Valor" name="Valor" inputmode="decimal"
                               placeholder="0,00" value="<?= h($valorEditFormatado) ?>" required>
                    </div>
                    <div class="form-group col-6">
                        <label class="form-label" for="Periodo">Período</label>
                        <select class="form-control" id="Periodo" name="Periodo" required>
                            <option value="MENSAL"     <?= (($edit['Periodo'] ?? 'MENSAL') === 'MENSAL')  ? 'selected' : '' ?>>Mensal</option>
                            <option value="TRIMESTRAL" <?= (($edit['Periodo'] ?? '') === 'TRIMESTRAL')   ? 'selected' : '' ?>>Trimestral</option>
                            <option value="ANUAL"      <?= (($edit['Periodo'] ?? '') === 'ANUAL')        ? 'selected' : '' ?>>Anual</option>
                        </select>
                    </div>
                    <div class="form-group col-12">
                        <label class="form-label" for="Status">Status</label>
                        <select class="form-control" id="Status" name="Status">
                            <option value="1" <?= ((int)($edit['Status'] ?? 1) === 1) ? 'selected' : '' ?>>Ativo — disponível para contratação</option>
                            <option value="0" <?= ((int)($edit['Status'] ?? 1) === 0) ? 'selected' : '' ?>>Inativo — oculto para novas empresas</option>
                        </select>
                    </div>
                    <div class="form-group col-12">
                        <label class="form-label" for="Descricao">Descrição</label>
                        <textarea class="form-control" id="Descricao" name="Descricao" rows="4"
                                  placeholder="Um benefício por linha (ex.: Usuários ilimitados)"><?= h($edit['Descricao'] ?? '') ?></textarea>
                        <div class="form-hint">Dica: escreva um benefício por linha — eles aparecem como lista no card.</div>
                    </div>
                </div>
            </div>
            <div class="section-card-footer">
                <?php if ($edit): ?>
                    <a class="btn btn-outline" href="Planos"><i class="fa-solid fa-xmark"></i> Cancelar</a>
                <?php endif; ?>
                <button class="btn btn-accent" type="submit">
                    <i class="fa-solid fa-floppy-disk"></i> <?= $edit ? 'Salvar alterações' : 'Cadastrar plano' ?>
                </button>
            </div>
        </form>

        <!-- LISTA EM CARDS -->
        <div class="pl-list">
            <div class="pl-list-header">
                <div>
                    <h2>Planos cadastrados</h2>
                    <p><?= count($planos) ?> <?= count($planos) === 1 ? 'plano' : 'planos' ?> · <?= $totAtivos ?> <?= $totAtivos === 1 ? 'ativo' : 'ativos' ?></p>
                </div>
            </div>

            <?php if (!$planos): ?>
                <div class="section-card"><div class="empty-state"><i class="fa-solid fa-layer-group"></i><h3>Nenhum plano cadastrado</h3><p>Use o formulário ao lado para criar o primeiro plano.</p></div></div>
            <?php else: ?>
            <div class="pl-grid">
            <?php foreach ($planos as $p):
                $planoId = (string)($p['Id'] ?? $p['id'] ?? '');
                $ativo = !empty($p['Status']);
                $uso = $usoPlanos[$planoId] ?? 0;
                $destaque = ($planoId !== '' && $planoId === $idMaisUsado);
                $emEdicao = ($edit && $planoId === $editId);
                $per = strtoupper((string)($p['Periodo'] ?? ''));
                $valor = number_format((float)($p['Valor'] ?? 0), 2, ',', '.');
                [$reais, $cent] = explode(',', $valor);
                $itens = array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($p['Descricao'] ?? ''))));
            ?>
                <article class="pl-card <?= $ativo ? '' : 'is-off' ?> <?= $destaque ? 'is-featured' : '' ?> <?= $emEdicao ? 'is-editing' : '' ?>">
                    <?php if ($destaque): ?><div class="pl-ribbon"><i class="fa-solid fa-star"></i> Mais usado</div><?php endif; ?>
                    <div class="pl-card-top">
                        <div class="pl-card-title">
                            <h3><?= h($p['Nome'] ?? '') ?></h3>
                            <span class="badge <?= $ativo ? 'badge-success' : 'badge-muted' ?>"><?= $ativo ? 'Ativo' : 'Inativo' ?></span>
                        </div>
                        <div class="pl-price">
                            <span class="pl-cur">R$</span><span class="pl-int"><?= h($reais) ?></span><span class="pl-cent">,<?= h($cent) ?></span>
                            <span class="pl-per">/<?= h($periodoLabel[$per] ?? strtolower($per)) ?></span>
                        </div>
                        <div class="pl-meta">
                            <span><i class="fa-regular fa-calendar"></i> <?= h(ucfirst(strtolower($per))) ?></span>
                            <span><i class="fa-solid fa-building"></i> <?= $uso ?> <?= $uso === 1 ? 'empresa' : 'empresas' ?></span>
                        </div>
                    </div>
                    <div class="pl-card-body">
                        <?php if ($itens): ?>
                            <ul class="pl-features">
                                <?php foreach ($itens as $it): ?><li><i class="fa-solid fa-check"></i><span><?= h($it) ?></span></li><?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="pl-nodesc">Sem descrição cadastrada.</p>
                        <?php endif; ?>
                    </div>
                    <div class="pl-card-footer">
                        <button type="button" class="btn <?= $ativo ? 'btn-outline' : 'btn-accent' ?> pl-toggle"
                            onclick='confirmarToggle(<?= json_encode($planoId) ?>, <?= json_encode((string)($p['Nome'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= $ativo ? 'true' : 'false' ?>)'>
                            <i class="fa-solid <?= $ativo ? 'fa-power-off' : 'fa-circle-play' ?>"></i> <?= $ativo ? 'Inativar plano' : 'Ativar plano' ?>
                        </button>
                        <div class="pl-footer-row">
                            <a class="btn btn-outline btn-sm" href="?edit=<?= rawurlencode($planoId) ?>"><i class="fa-solid fa-pen"></i> Editar</a>
                            <button type="button" class="btn btn-outline btn-sm pl-del"
                                onclick='confirmarExclusao(<?= json_encode($planoId) ?>, <?= json_encode((string)($p['Nome'] ?? ''), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= (int)$uso ?>)'>
                                <i class="fa-solid fa-trash-can"></i> Excluir
                            </button>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div><!-- .page-content -->

<script>
function formatarMoeda(campo) {
    let valor = campo.value.replace(/\D/g, '');
    valor = (Number(valor) / 100).toFixed(2);
    campo.value = valor.replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}
const campoValor = document.getElementById('Valor');
if (campoValor) {
    campoValor.addEventListener('input', function () { formatarMoeda(this); });
}

function confirmarToggle(id, nome, ativo) {
    AdConfirm.open({
        title: ativo ? 'Inativar plano?' : 'Ativar plano?',
        message: ativo ? 'O plano deixará de ser oferecido para novas empresas.' : 'O plano voltará a ser oferecido para as empresas.',
        details: [['Plano', nome]],
        variant: ativo ? 'danger' : 'accent',
        icon: ativo ? 'fa-power-off' : 'fa-circle-play',
        confirmText: ativo ? 'Inativar' : 'Ativar',
        onConfirm: function () { location.href = '?toggle=' + encodeURIComponent(id); }
    });
}

function confirmarExclusao(id, nome, uso) {
    AdConfirm.open({
        title: 'Excluir plano?',
        message: 'Essa ação não pode ser desfeita.' + (uso > 0 ? ' Atenção: há empresas vinculadas a este plano.' : ''),
        details: [['Plano', nome], ['Empresas vinculadas', String(uso)]],
        confirmText: 'Excluir',
        onConfirm: function () { location.href = '?del=' + encodeURIComponent(id); }
    });
}
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
