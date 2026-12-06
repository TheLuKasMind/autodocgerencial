<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';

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

$idEmpresa = $_SESSION['idEmpresa'] ?? 1;

/* Executa INSERT/DELETE sem fetchAll (PDO MySQL lança "General error" ao
   chamar fetchAll em comandos que não retornam linhas — era o que quebrava a tela). */
function patrimonioExec($sql, $params = [])
{
    global $dbGeralNET;
    $stmt = $dbGeralNET->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

$msg = $_SESSION['patrimonio_msg'] ?? '';
$tipoMsg = $_SESSION['patrimonio_tipo'] ?? '';
unset($_SESSION['patrimonio_msg'], $_SESSION['patrimonio_tipo']);

function patrimonioRedirect($msg, $tipo)
{
    $_SESSION['patrimonio_msg'] = $msg;
    $_SESSION['patrimonio_tipo'] = $tipo;
    header('Location: /gerencial/Patrimonio');
    exit;
}

/* EXCLUIR (POST via AdConfirm; GET ?del= mantido por compatibilidade) */
$idDel = $_POST['idExcluir'] ?? ($_GET['del'] ?? null);
if ($idDel !== null && $idDel !== '')
{
    $id = intval($idDel);
    try {
        patrimonioExec("DELETE FROM patrimonio WHERE id = ? AND idEmpresa = ?", [$id, $idEmpresa]);
        patrimonioRedirect('Item excluído do patrimônio.', 'success');
    } catch (Throwable $e) {
        patrimonioRedirect('Erro ao excluir item: '.$e->getMessage(), 'error');
    }
}

/* SALVAR */
if (isset($_POST['descricao']))
{
    $descricao = trim($_POST['descricao']);
    $valor = $_POST['valor'] ?? 0;
    $data = $_POST['data'] ?? date('Y-m-d');

    $valor = str_replace('.', '', $valor);
    $valor = str_replace(',', '.', $valor);
    if ($valor === '' || !is_numeric($valor)) { $valor = 0; }

    try {
        patrimonioExec("
            INSERT INTO patrimonio (idEmpresa, descricao, valor, dataCompra, dataAlt)
            VALUES (?, ?, ?, ?, NOW())
        ", [$idEmpresa, $descricao, $valor, $data]);
        patrimonioRedirect('Item adicionado ao patrimônio.', 'success');
    } catch (Throwable $e) {
        patrimonioRedirect('Erro ao adicionar item: '.$e->getMessage(), 'error');
    }
}

/* LISTAR */
$lista = ExSqlNET("
    SELECT *
    FROM patrimonio
    WHERE idEmpresa = ?
    ORDER BY dataCompra DESC
", null, [$idEmpresa]);

$total = 0;
foreach ($lista as $it) { $total += (float)$it['valor']; }
$qtd = count($lista);
$ultima = $qtd ? $lista[0]['dataCompra'] : null;
$anoAtual = date('Y');
$totalAno = 0;
foreach ($lista as $it) { if (substr((string)$it['dataCompra'],0,4) === $anoAtual) $totalAno += (float)$it['valor']; }
?>
<?php $pageTitle = 'Compras e Patrimônio'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmPatrimonio.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmPatrimonio.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content pat-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-boxes-stacked" style="color:var(--accent);"></i> Compras e Patrimônio</h1>
            <p>Registre equipamentos, bens e compras da empresa.</p>
        </div>
    </div>

    <?php if ($msg): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?> mb-4">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
        <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

    <div class="grid-auto mb-6">
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-sack-dollar"></i></div>
            <div>
                <div class="kpi-label">Total do patrimônio</div>
                <div class="kpi-value">R$&nbsp;<?= number_format($total, 2, ',', '.') ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-boxes-stacked"></i></div>
            <div>
                <div class="kpi-label">Itens cadastrados</div>
                <div class="kpi-value"><?= $qtd ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-calendar"></i></div>
            <div>
                <div class="kpi-label">Compras em <?= $anoAtual ?></div>
                <div class="kpi-value">R$&nbsp;<?= number_format($totalAno, 2, ',', '.') ?></div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-clock"></i></div>
            <div>
                <div class="kpi-label">Última compra</div>
                <div class="kpi-value"><?= $ultima ? date('d/m/Y', strtotime($ultima)) : '—' ?></div>
            </div>
        </div>
    </div>

    <!-- Formulário de adição -->
    <form method="POST" class="section-card mb-6" action="/gerencial/Patrimonio">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-cart-plus"></i></div>
            <div>
                <h3>Nova compra / bem</h3>
                <p>Informe a descrição, data e valor do item adquirido.</p>
            </div>
        </div>
        <div class="section-card-body">
            <div class="form-grid">
                <div class="form-group col-6 mb-0">
                    <label class="form-label" for="descricao">Descrição do item</label>
                    <input type="text" class="form-control" name="descricao" id="descricao"
                           placeholder="Ex.: Notebook Dell, Impressora HP..." maxlength="200" required>
                </div>
                <div class="form-group col-3 mb-0">
                    <label class="form-label" for="data">Data da compra</label>
                    <input type="date" class="form-control" name="data" id="data"
                           value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group col-3 mb-0">
                    <label class="form-label" for="valor">Valor (R$)</label>
                    <input type="text" class="form-control pat-valor" id="valor" name="valor"
                           inputmode="numeric" placeholder="0,00" required>
                </div>
            </div>
        </div>
        <div class="section-card-footer">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-plus"></i> Adicionar item</button>
        </div>
    </form>

    <!-- Tabela de itens -->
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-list"></i></div>
            <div>
                <h3>Itens do patrimônio</h3>
                <p><?= $qtd ?> item(ns) &middot; total R$ <?= number_format($total, 2, ',', '.') ?></p>
            </div>
            <?php if ($qtd): ?>
            <div class="sc-actions">
                <div class="pat-busca">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" id="filtroPat" class="form-control" placeholder="Filtrar itens...">
                </div>
            </div>
            <?php endif; ?>
        </div>
        <?php if (empty($lista)): ?>
            <div class="empty-state">
                <i class="fa-solid fa-boxes-stacked"></i>
                <h3>Nenhum item cadastrado</h3>
                <p>Use o formulário acima para registrar o primeiro bem.</p>
            </div>
        <?php else: ?>
        <div class="table-scroll">
        <table class="data-table" id="tabPat">
            <thead>
                <tr>
                    <th style="width:130px;">Data</th>
                    <th>Descrição</th>
                    <th style="width:170px;text-align:right;">Valor</th>
                    <th style="width:120px;text-align:center;">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($lista as $item):
                    $dt = date('d/m/Y', strtotime($item['dataCompra']));
                    $vl = 'R$ '.number_format($item['valor'], 2, ',', '.'); ?>
                <tr>
                    <td class="pat-data"><?= $dt ?></td>
                    <td><?= htmlspecialchars($item['descricao'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td style="text-align:right;"><strong><?= $vl ?></strong></td>
                    <td style="text-align:center;">
                        <button type="button" class="btn-row danger" title="Excluir item"
                                data-id="<?= (int)$item['id'] ?>"
                                data-desc="<?= htmlspecialchars($item['descricao'], ENT_QUOTES, 'UTF-8') ?>"
                                data-data="<?= $dt ?>" data-valor="<?= $vl ?>"
                                onclick="excluirItem(this)">
                            <i class="fa-solid fa-trash-can"></i> Excluir
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="pat-total">
                    <td colspan="2">Total geral do patrimônio</td>
                    <td style="text-align:right;">R$ <?= number_format($total, 2, ',', '.') ?></td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        </div>
        <?php endif; ?>
    </div>

</div>

<form method="POST" id="formExcluirPat" action="/gerencial/Patrimonio" style="display:none;">
    <input type="hidden" name="idExcluir" id="idExcluirPat">
</form>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
<script>
function formatarMoeda(campo) {
    let v = campo.value.replace(/\D/g, '');
    v = (v / 100).toFixed(2) + '';
    v = v.replace('.', ',');
    v = v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    campo.value = v;
}
document.getElementById('valor')?.addEventListener('input', function() { formatarMoeda(this); });

function excluirItem(btn) {
    var d = btn.dataset;
    AdConfirm.open({
        title: 'Excluir item do patrimônio?',
        message: 'Esta ação não pode ser desfeita.',
        details: [['Data', d.data], ['Descrição', d.desc], ['Valor', d.valor]],
        confirmText: 'Excluir',
        variant: 'danger',
        onConfirm: function () {
            document.getElementById('idExcluirPat').value = d.id;
            document.getElementById('formExcluirPat').submit();
        }
    });
}
document.getElementById('filtroPat')?.addEventListener('input', function () {
    var t = this.value.toLowerCase();
    document.querySelectorAll('#tabPat tbody tr').forEach(function (tr) {
        tr.style.display = tr.textContent.toLowerCase().indexOf(t) >= 0 ? '' : 'none';
    });
});
</script>
</body>
</html>
