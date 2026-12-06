<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

$msgRetorno = "";
$tipoMsg = "";

$registrosPorPagina = 30;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

$idEmpresa = (int)($_SESSION['idEmpresa'] ?? 0);

if (isset($_SESSION['mensagem_sucesso'])) {
    $msgRetorno = $_SESSION['mensagem_sucesso'];
    $tipoMsg = "success";
    unset($_SESSION['mensagem_sucesso']);
}

if (isset($_SESSION['mensagem_erro'])) {
    $msgRetorno = $_SESSION['mensagem_erro'];
    $tipoMsg = "error";
    unset($_SESSION['mensagem_erro']);
}

$busca = trim((string)($_GET['busca'] ?? ''));
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

$buscaSQL = addslashes($busca);

$filtroSQL = " WHERE forcli.idEmpresa = $idEmpresa ";

if ($busca !== '') {
    $filtroSQL .= "
        AND (
            forcli.Nome LIKE '%$buscaSQL%'
            OR forcli.Documento LIKE '%$buscaSQL%'
        )
    ";
}

$resultadoContagem = ExSqlNET("
    SELECT COUNT(*) AS total
    FROM forcli
    $filtroSQL
");

$totalRegistros = (int)($resultadoContagem[0]['total'] ?? 0);
$totalPaginas = max(1, (int)ceil($totalRegistros / $registrosPorPagina));

$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $registrosPorPagina;

$listaForcli = ExSqlNET("
    SELECT
        forcli.*,
        CASE forcli.Tipo
            WHEN 1 THEN 'Despachante'
            WHEN 2 THEN 'Revenda'
            WHEN 3 THEN 'Fornecedor'
            WHEN 4 THEN 'Consumidor Final'
            WHEN 5 THEN 'Desmanche'
        END AS TipoLiteral,
        (
            SELECT IFNULL(SUM(mi.TotalItem), 0)
            FROM movimentoitem mi
            INNER JOIN movimento m
                ON m.id = mi.ControleMovimento
            WHERE m.Forcli = forcli.id
              AND m.idEmpresa = $idEmpresa
              AND m.Status = 0
        ) AS TotalDevedor
    FROM forcli
    $filtroSQL
    ORDER BY forcli.Nome ASC, forcli.id ASC
    LIMIT $registrosPorPagina OFFSET $offset
");

$parametrosBase = [];
if ($busca !== '') {
    $parametrosBase['busca'] = $busca;
}

$urlPagina = function (int $numeroPagina) use ($parametrosBase): string {
    return '?' . http_build_query(
        array_merge($parametrosBase, ['pagina' => $numeroPagina])
    );
};

$urlPrimeira = $urlPagina(1);
$urlAnterior = $urlPagina(max(1, $pagina - 1));
$urlProxima = $urlPagina(min($totalPaginas, $pagina + 1));
$urlUltima = $urlPagina($totalPaginas);

$inicioExibicao = $totalRegistros > 0 ? $offset + 1 : 0;
$fimExibicao = min($offset + $registrosPorPagina, $totalRegistros);
?>
<?php $pageTitle = 'Clientes e Fornecedores'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

    <!-- ── Cabeçalho ── -->
    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-users text-accent"></i> Clientes e Fornecedores</h1>
            <p>Gerencie cadastros, consulte documentos e acompanhe saldos em aberto.</p>
        </div>
        <div class="page-header-actions">
            <a href="Cliente" class="btn btn-accent">
                <i class="fa-solid fa-plus"></i> Novo Cadastro
            </a>
        </div>
    </div>

    <?php if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?> mb-4" role="status">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
        <?= htmlspecialchars((string)$msgRetorno, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <!-- ── Tabela de clientes ── -->
    <div class="table-wrapper">

        <div class="table-toolbar">
            <div>
                <div class="toolbar-title">Cadastros</div>
                <div style="font-size:12px;color:var(--text-muted);margin-top:2px;">
                    <?= number_format($totalRegistros, 0, ',', '.') ?>
                    <?= $totalRegistros === 1 ? 'cadastro encontrado' : 'cadastros encontrados' ?>
                </div>
            </div>

            <form method="GET" id="formPesquisa" class="input-search" style="width:min(100%,320px);" role="search">
                <i class="fa-solid fa-magnifying-glass search-icon"></i>
                <input type="search" name="busca" id="filtroNome" class="form-control"
                       value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>"
                       placeholder="Buscar por nome ou documento..."
                       autocomplete="off">
                <input type="hidden" name="pagina" value="1">
            </form>
        </div>

        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nome / Razão Social</th>
                        <th>Documento</th>
                        <th>Tipo</th>
                        <th>Status</th>
                        <th>Total Devedor</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($listaForcli)): ?>
                    <?php foreach ($listaForcli as $cli): ?>
                    <?php
                        $inativo = !empty($cli['Inativo']);
                        $totalDevedor = (float)($cli['TotalDevedor'] ?? 0);
                        $tipo = (string)($cli['TipoLiteral'] ?? '');
                    ?>
                    <tr onclick="abrirForcli(<?= (int)$cli['id'] ?>)"
                        style="cursor:pointer;"
                        tabindex="0"
                        onkeydown="if(event.key==='Enter'){abrirForcli(<?= (int)$cli['id'] ?>)}">
                        <td style="font-weight:600;">
                            <?= htmlspecialchars((string)($cli['Nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                        </td>
                        <td class="muted"><?= htmlspecialchars((string)($cli['Documento'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <span class="badge <?= in_array($tipo, ['Despachante','Revenda'], true) ? 'badge-accent' : 'badge-muted' ?>">
                                <?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge <?= $inativo ? 'badge-danger' : 'badge-success' ?>">
                                <?= $inativo ? 'Inativo' : 'Ativo' ?>
                            </span>
                        </td>
                        <td style="font-weight:600;<?= $totalDevedor > 0 ? 'color:var(--danger)' : 'color:var(--success)' ?>">
                            R$ <?= number_format($totalDevedor, 2, ',', '.') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5">
                            <div class="empty-state">
                                <i class="fa-solid fa-users-slash"></i>
                                <h3>Nenhum cadastro encontrado</h3>
                                <p><?= $busca !== '' ? 'Tente outro termo de busca.' : 'Clique em "Novo Cadastro" para adicionar.' ?></p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- ── Paginação ── -->
        <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;flex-wrap:wrap;gap:10px;border-top:1px solid var(--border);">
            <div style="font-size:12px;color:var(--text-muted);">
                <?php if ($totalRegistros > 0): ?>
                    Exibindo <strong><?= number_format($inicioExibicao,0,',','.') ?></strong>
                    a <strong><?= number_format($fimExibicao,0,',','.') ?></strong>
                    de <strong><?= number_format($totalRegistros,0,',','.') ?></strong>
                <?php else: ?> Nenhum registro <?php endif; ?>
            </div>
            <nav class="pagination" style="padding:0;" aria-label="Paginação">
                <a href="<?= htmlspecialchars($urlPrimeira, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina <= 1 ? 'disabled' : '' ?>">«</a>
                <a href="<?= htmlspecialchars($urlAnterior, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina <= 1 ? 'disabled' : '' ?>">‹</a>
                <span class="active"><?= $pagina ?> / <?= $totalPaginas ?></span>
                <a href="<?= htmlspecialchars($urlProxima, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina >= $totalPaginas ? 'disabled' : '' ?>">›</a>
                <a href="<?= htmlspecialchars($urlUltima, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina >= $totalPaginas ? 'disabled' : '' ?>">»</a>
            </nav>
        </div>

    </div><!-- /table-wrapper -->

</div><!-- /page-content -->

<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
function abrirForcli(id) { window.location.href = 'Cliente?id=' + encodeURIComponent(id); }

var campoPesquisa = document.getElementById('filtroNome');
var formPesquisa  = document.getElementById('formPesquisa');
var timer;
campoPesquisa.addEventListener('input', function(){
    clearTimeout(timer);
    timer = setTimeout(function(){ formPesquisa.requestSubmit(); }, 400);
});
<?php if ($busca !== ''): ?>
document.addEventListener('DOMContentLoaded', function(){
    campoPesquisa.focus();
    campoPesquisa.setSelectionRange(campoPesquisa.value.length, campoPesquisa.value.length);
});
<?php endif; ?>
</script>
</body>
</html>
