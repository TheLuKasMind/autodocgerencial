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

$filtroSQL = " WHERE servprod.idEmpresa = $idEmpresa ";

if ($busca !== '') {
    $filtroSQL .= " AND servprod.Nome LIKE '%$buscaSQL%' ";
}

$resultadoContagem = ExSqlNET("
    SELECT COUNT(*) AS total
    FROM servprod
    $filtroSQL
");

$totalRegistros = (int)($resultadoContagem[0]['total'] ?? 0);
$totalPaginas = max(1, (int)ceil($totalRegistros / $registrosPorPagina));
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $registrosPorPagina;

$listaServProd = ExSqlNET("
    SELECT
        servprod.*,
        CASE servprod.TIPO
            WHEN 1 THEN 'Serviço'
            WHEN 2 THEN 'Produto'
        END AS TipoLiteral,
        (
            SELECT IFNULL(SUM(mi.Qtd), 0)
            FROM movimentoitem mi
            INNER JOIN movimento m
                ON m.id = mi.ControleMovimento
            WHERE mi.ServProd = servprod.id
              AND m.idEmpresa = $idEmpresa
              AND MONTH(m.Data) = MONTH(CURDATE())
              AND YEAR(m.Data) = YEAR(CURDATE())
        ) AS QtdVendida
    FROM servprod
    $filtroSQL
    ORDER BY servprod.Nome ASC, servprod.id ASC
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
<?php $pageTitle = 'Produtos / Serviços'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmServProdLista.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmServProdLista.css') ?: time() ?>">
<body>

<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Produtos e Serviços</h1>
            <p>Gerencie seu catálogo, acompanhe as metas e consulte o desempenho mensal.</p>
        </div>
        <div class="page-header-actions">
            <a href="Produto" class="btn btn-accent">
                <i class="fa-solid fa-plus"></i> Novo cadastro
            </a>
        </div>
    </div>

    <?php if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?>">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'triangle-exclamation' ?>"></i>
        <?= htmlspecialchars((string)$msgRetorno, ENT_QUOTES, 'UTF-8') ?>
    </div>
    <?php endif; ?>

    <!-- =================== TABELA =================== -->
    <div class="table-wrapper">

        <div class="table-toolbar">
            <div>
                <span class="toolbar-title">Catálogo</span>
                <span class="muted" style="font-size: 12px; margin-left: 8px; color: var(--text-muted);">
                    <?= number_format($totalRegistros, 0, ',', '.') ?>
                    <?= $totalRegistros === 1 ? 'cadastro encontrado' : 'cadastros encontrados' ?>
                </span>
            </div>

            <form method="GET" id="formPesquisa" role="search">
                <div class="input-search">
                    <i class="fa-solid fa-magnifying-glass search-icon"></i>
                    <input
                        type="search"
                        name="busca"
                        id="filtroNome"
                        class="form-control"
                        value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Buscar produto ou serviço..."
                        autocomplete="off"
                        aria-label="Buscar produto ou serviço pelo nome"
                        style="width: 260px;">
                    <input type="hidden" name="pagina" value="1">
                </div>
            </form>
        </div>

        <div class="table-scroll">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nome</th>
                        <th>Tipo</th>
                        <th>Meta Mensal</th>
                        <th>Qtd. Vendida</th>
                        <th>Progresso da Meta</th>
                        <th style="text-align:center;">Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($listaServProd)): ?>
                    <?php foreach ($listaServProd as $item): ?>
                        <?php
                        $meta       = !empty($item['MetaMensal']) ? (float)$item['MetaMensal'] : 0;
                        $qtdVendida = (float)($item['QtdVendida'] ?? 0);

                        $percentual = 0;
                        if ($meta > 0) {
                            $percentual = ($qtdVendida / $meta) * 100;
                        }

                        $percentualBarra = min(100, max(0, $percentual));

                        if ($percentual >= 150) {
                            $classeCor = 'green';
                        } elseif ($percentual >= 100) {
                            $classeCor = 'green';
                        } elseif ($percentual >= 50) {
                            $classeCor = 'blue';
                        } else {
                            $classeCor = '';
                        }

                        $inativo = !empty($item['Inativo']);
                        ?>
                        <tr onclick="abrirProduto(<?= (int)$item['id'] ?>)" style="cursor:pointer;">

                            <td style="font-weight: 600;">
                                <?= htmlspecialchars((string)($item['Nome'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?php if (($item['TIPO'] ?? 0) == 1): ?>
                                    <span class="badge badge-primary">Serviço</span>
                                <?php else: ?>
                                    <span class="badge badge-accent">Produto</span>
                                <?php endif; ?>
                            </td>

                            <td class="muted"><?= number_format($meta, 0, ',', '.') ?></td>

                            <td><strong><?= number_format($qtdVendida, 0, ',', '.') ?></strong></td>

                            <td style="min-width: 160px;">
                                <div style="display:flex; align-items:center; gap: 8px;">
                                    <div class="progress" style="flex:1;">
                                        <div class="progress-bar <?= $classeCor ?>"
                                             style="width: <?= $percentualBarra ?>%">
                                        </div>
                                    </div>
                                    <span style="font-size: 11px; color: var(--text-muted); white-space:nowrap;">
                                        <?= number_format($percentual, 1, ',', '.') ?>%
                                    </span>
                                </div>
                                <?php if ($meta <= 0): ?>
                                    <span style="font-size: 11px; color: var(--text-subtle);">Sem meta definida</span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align:center;">
                                <?php if ($inativo): ?>
                                    <span class="badge badge-muted">Inativo</span>
                                <?php else: ?>
                                    <span class="badge badge-success">Ativo</span>
                                <?php endif; ?>
                            </td>

                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding: 40px; color: var(--text-muted);">
                            <?= $busca !== ''
                                ? 'Nenhum produto ou serviço encontrado para essa pesquisa.'
                                : 'Nenhum produto ou serviço cadastrado ainda.' ?>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- PAGINAÇÃO -->
        <?php if ($totalPaginas > 1 || $totalRegistros > 0): ?>
        <div style="display:flex; align-items:center; justify-content:space-between; padding: 12px 18px; border-top: 1px solid var(--border); flex-wrap: wrap; gap: 12px;">

            <span style="font-size: 13px; color: var(--text-muted);">
                <?php if ($totalRegistros > 0): ?>
                    Exibindo <strong><?= number_format($inicioExibicao, 0, ',', '.') ?></strong>
                    a <strong><?= number_format($fimExibicao, 0, ',', '.') ?></strong>
                    de <strong><?= number_format($totalRegistros, 0, ',', '.') ?></strong> registros
                <?php else: ?>
                    Nenhum registro para exibir
                <?php endif; ?>
            </span>

            <nav class="pagination" aria-label="Paginação" style="padding: 0;">
                <a href="<?= htmlspecialchars($urlPrimeira, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina <= 1 ? 'disabled' : '' ?>"
                   title="Primeira página">«</a>

                <a href="<?= htmlspecialchars($urlAnterior, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina <= 1 ? 'disabled' : '' ?>"
                   title="Página anterior">‹</a>

                <span class="active">
                    <?= $pagina ?> / <?= $totalPaginas ?>
                </span>

                <a href="<?= htmlspecialchars($urlProxima, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina >= $totalPaginas ? 'disabled' : '' ?>"
                   title="Próxima página">›</a>

                <a href="<?= htmlspecialchars($urlUltima, ENT_QUOTES, 'UTF-8') ?>"
                   class="<?= $pagina >= $totalPaginas ? 'disabled' : '' ?>"
                   title="Última página">»</a>
            </nav>

        </div>
        <?php endif; ?>

    </div>

</div>

<script>
function abrirProduto(id) {
    window.location.href = 'Produto?id=' + encodeURIComponent(id);
}

const campoPesquisa = document.getElementById('filtroNome');
const formularioPesquisa = document.getElementById('formPesquisa');
let temporizadorPesquisa;

<?php if ($busca !== ''): ?>
window.addEventListener('DOMContentLoaded', function () {
    campoPesquisa.focus();
    const tamanhoTexto = campoPesquisa.value.length;
    campoPesquisa.setSelectionRange(tamanhoTexto, tamanhoTexto);
});
<?php endif; ?>

campoPesquisa.addEventListener('input', function () {
    clearTimeout(temporizadorPesquisa);

    temporizadorPesquisa = setTimeout(function () {
        formularioPesquisa.requestSubmit();
    }, 400);
});
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
