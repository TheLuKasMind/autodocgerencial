<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

$msgRetorno = '';
$tipoMsg = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header('Location: Login');
    exit;
}

$registrosPorPagina = 30;

$idEmpresa = (int)($_SESSION['idEmpresa'] ?? 0);
$busca = trim((string)($_GET['busca'] ?? ''));
$pagina = max(1, (int)($_GET['pagina'] ?? 1));

// Filtro aplicado tanto à contagem quanto à consulta paginada.
$filtroSQL = ' WHERE idEmpresa = ? ';
$parametros = [$idEmpresa];

if ($busca !== '') {
    $filtroSQL .= ' AND (Descricao LIKE ? OR CAST(Categoria AS CHAR) LIKE ? OR '
        . "CASE Categoria WHEN 1 THEN 'Fixa' WHEN 2 THEN 'Variável' WHEN 3 THEN 'Impostos' WHEN 4 THEN 'Serviços' WHEN 5 THEN 'Outros' END LIKE ? "
        . " OR CASE Acao WHEN 1 THEN 'Entrada' WHEN -1 THEN 'Saída' ELSE 'Sem impacto' END LIKE ? "
        . " OR CASE Inativo WHEN 0 THEN 'Ativo' ELSE 'Inativo' END LIKE ? ) ";
    $termoBusca = '%' . $busca . '%';
    array_push($parametros, $termoBusca, $termoBusca, $termoBusca, $termoBusca, $termoBusca);
}

$resultadoContagem = ExSqlNET(
    'SELECT COUNT(*) AS total FROM tipodespesa ' . $filtroSQL,
    null,
    $parametros
);
$totalRegistros = (int)($resultadoContagem[0]['total'] ?? 0);
$totalPaginas = max(1, (int)ceil($totalRegistros / $registrosPorPagina));
$pagina = min($pagina, $totalPaginas);
$offset = ($pagina - 1) * $registrosPorPagina;

// Consulta somente os registros da página atual.
$listaDespesa = ExSqlNET(" 
    SELECT *,
        CASE Categoria
            WHEN 1 THEN 'Fixa'
            WHEN 2 THEN 'Variável'
            WHEN 3 THEN 'Impostos'
            WHEN 4 THEN 'Serviços'
            WHEN 5 THEN 'Outros'
        END AS CategoriaLiteral
    FROM tipodespesa
    $filtroSQL
    ORDER BY Descricao, id
    LIMIT $registrosPorPagina OFFSET $offset
", null, $parametros);

$parametrosBase = [];
if ($busca !== '') {
    $parametrosBase['busca'] = $busca;
}
$urlPagina = function (int $numeroPagina) use ($parametrosBase): string {
    return '?' . http_build_query(array_merge($parametrosBase, ['pagina' => $numeroPagina]));
};
$urlPrimeira = $urlPagina(1);
$urlAnterior = $urlPagina(max(1, $pagina - 1));
$urlProxima = $urlPagina(min($totalPaginas, $pagina + 1));
$urlUltima = $urlPagina($totalPaginas);
$inicioExibicao = $totalRegistros > 0 ? $offset + 1 : 0;
$fimExibicao = min($offset + $registrosPorPagina, $totalRegistros);

if (isset($_SESSION['mensagem_sucesso'])) {
    $msgRetorno = $_SESSION['mensagem_sucesso'];
    $tipoMsg = 'success';
    unset($_SESSION['mensagem_sucesso']);
}

if (isset($_SESSION['mensagem_erro'])) {
    $msgRetorno = $_SESSION['mensagem_erro'];
    $tipoMsg = 'error';
    unset($_SESSION['mensagem_erro']);
}
?>
<?php $pageTitle = 'Despesas e Contas'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmDespesasLista.css?v=<?= @filemtime(__DIR__ . '/../css/pages/frmDespesasLista.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1>Despesas e Contas</h1>
      <p>Cadastro de todas as despesas e contas do sistema.</p>
    </div>
    <div class="page-header-actions">
      <a href="Despesa" class="btn btn-accent">
        <i class="fa-solid fa-plus"></i> Nova Despesa
      </a>
    </div>
  </div>

  <?php if ($msgRetorno !== ''): ?>
    <div class="alert <?= $tipoMsg === 'success' ? 'alert-success' : 'alert-danger' ?>" role="status">
      <i class="fa-solid <?= $tipoMsg === 'success' ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
      <?= htmlspecialchars((string)$msgRetorno, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <div class="table-wrapper">

    <div class="table-toolbar">
      <div>
        <div class="toolbar-title">Despesas cadastradas</div>
        <div style="font-size:12px;color:var(--text-muted);margin-top:2px">
          <?= number_format($totalRegistros, 0, ',', '.') ?>
          <?= $totalRegistros === 1 ? 'despesa encontrada' : 'despesas encontradas' ?>
        </div>
      </div>
      <form method="GET" id="formPesquisa" role="search" style="display:flex;gap:8px;align-items:center">
        <div class="input-search">
          <i class="fa-solid fa-magnifying-glass search-icon"></i>
          <input
            type="search"
            name="busca"
            id="filtroTabela"
            class="form-control"
            value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>"
            placeholder="Buscar despesa..."
            autocomplete="off"
            aria-label="Buscar despesa por descrição, categoria, ação ou status"
            style="width:260px"
          >
        </div>
        <input type="hidden" name="pagina" value="1">
      </form>
    </div>

    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Descrição</th>
            <th>Categoria</th>
            <th>Ação</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody id="corpoTabela">
        <?php if (!empty($listaDespesa)): ?>
          <?php foreach ($listaDespesa as $despesa): ?>
            <?php
              $idDespesa  = (int)($despesa['id'] ?? 0);
              $descricao  = (string)($despesa['Descricao'] ?? '');
              $categoria  = (string)($despesa['CategoriaLiteral'] ?? '');
              $acao       = (int)($despesa['Acao'] ?? 0);
              $inativo    = (int)($despesa['Inativo'] ?? 0);

              if ($acao === 1) {
                  $impactoTexto = 'Entrada';
                  $impactoBadge = 'badge-success';
              } elseif ($acao === -1) {
                  $impactoTexto = 'Saída';
                  $impactoBadge = 'badge-danger';
              } else {
                  $impactoTexto = 'Sem impacto';
                  $impactoBadge = 'badge-muted';
              }
            ?>
            <tr onclick="abrirDespesa(<?= $idDespesa ?>)" tabindex="0"
                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();abrirDespesa(<?= $idDespesa ?>)}"
                style="cursor:pointer">
              <td class="font-semibold"><?= htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge badge-accent"><?= htmlspecialchars($categoria, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><span class="badge <?= $impactoBadge ?>"><?= htmlspecialchars($impactoTexto, ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><span class="badge <?= $inativo ? 'badge-muted' : 'badge-success' ?>"><?= $inativo ? 'Inativo' : 'Ativo' ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="5">
              <div class="empty-state">
                <i class="fa-solid fa-file-invoice-dollar"></i>
                <h3><?= $busca !== '' ? 'Nenhuma despesa encontrada' : 'Nenhuma despesa cadastrada' ?></h3>
                <p><?= $busca !== '' ? 'Tente ajustar os termos da busca.' : 'Clique em "Nova Despesa" para começar.' ?></p>
              </div>
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;flex-wrap:wrap;gap:8px;border-top:1px solid var(--border)">
      <div style="font-size:12px;color:var(--text-muted)">
        Exibindo <strong><?= number_format($inicioExibicao, 0, ',', '.') ?>–<?= number_format($fimExibicao, 0, ',', '.') ?></strong>
        de <strong><?= number_format($totalRegistros, 0, ',', '.') ?></strong> despesas
        &middot; <?= number_format($registrosPorPagina, 0, ',', '.') ?> por página
      </div>
      <nav class="pagination" style="padding:0" aria-label="Paginação de despesas">
        <a class="<?= $pagina <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars($urlPrimeira, ENT_QUOTES, 'UTF-8') ?>" aria-label="Primeira página" title="Primeira">«</a>
        <a class="<?= $pagina <= 1 ? 'disabled' : '' ?>" href="<?= htmlspecialchars($urlAnterior, ENT_QUOTES, 'UTF-8') ?>" aria-label="Página anterior" title="Anterior">‹</a>
        <span>Pág. <strong><?= number_format($pagina, 0, ',', '.') ?></strong> / <strong><?= number_format($totalPaginas, 0, ',', '.') ?></strong></span>
        <a class="<?= $pagina >= $totalPaginas ? 'disabled' : '' ?>" href="<?= htmlspecialchars($urlProxima, ENT_QUOTES, 'UTF-8') ?>" aria-label="Próxima página" title="Próxima">›</a>
        <a class="<?= $pagina >= $totalPaginas ? 'disabled' : '' ?>" href="<?= htmlspecialchars($urlUltima, ENT_QUOTES, 'UTF-8') ?>" aria-label="Última página" title="Última">»</a>
      </nav>
    </div>

  </div>

</div>

<script>
const campoPesquisa = document.getElementById('filtroTabela');
const formularioPesquisa = document.getElementById('formPesquisa');
let temporizadorPesquisa;

campoPesquisa.addEventListener('input', function () {
    clearTimeout(temporizadorPesquisa);
    temporizadorPesquisa = setTimeout(function () {
        formularioPesquisa.requestSubmit();
    }, 400);
});

<?php if ($busca !== ''): ?>
window.addEventListener('DOMContentLoaded', function () {
    campoPesquisa.focus();
    const tamanhoTexto = campoPesquisa.value.length;
    campoPesquisa.setSelectionRange(tamanhoTexto, tamanhoTexto);
});
<?php endif; ?>

function abrirDespesa(id) {
    window.location.href = 'Despesa?Codigo=' + encodeURIComponent(id);
}
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
