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

$msgRetorno = '';
$tipoMsg = '';

// Recupera mensagens temporárias definidas pelo cadastro/edição/exclusão do grupo.
if (isset($_SESSION['mensagem_sucesso'])) {
    $msgRetorno = (string)$_SESSION['mensagem_sucesso'];
    $tipoMsg = 'success';
    unset($_SESSION['mensagem_sucesso']);
}

if (isset($_SESSION['mensagem_erro'])) {
    $msgRetorno = (string)$_SESSION['mensagem_erro'];
    $tipoMsg = 'error';
    unset($_SESSION['mensagem_erro']);
}

$idEmpresa = (int)($_SESSION['idEmpresa'] ?? 0);

$listaGrupos = ExSqlNET(
    "SELECT Id, Inativo, Nome AS Descricao,
        CASE Tipo WHEN 'P' THEN 'Produtos' WHEN 'C' THEN 'Clientes' ELSE 'Outros' END AS TipoLiteral
     FROM grupos
     WHERE idEmpresa = ?
     ORDER BY Descricao",
    null,
    [$idEmpresa]
);
?>
<?php $pageTitle = 'Grupos'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1>Grupos</h1>
      <p>Gerencie os grupos de produtos e clientes cadastrados no sistema.</p>
    </div>
    <div class="page-header-actions">
      <a href="Grupo" class="btn btn-accent">
        <i class="fa-solid fa-plus"></i> Novo Grupo
      </a>
    </div>
  </div>

  <?php if ($msgRetorno !== ''): ?>
    <div class="alert <?= $tipoMsg === 'success' ? 'alert-success' : 'alert-danger' ?>" role="status">
      <i class="fa-solid <?= $tipoMsg === 'success' ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
      <?= htmlspecialchars($msgRetorno, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <?php
    $gTotal = count($listaGrupos ?: []);
    $gInat = 0; $gProd = 0;
    foreach (($listaGrupos ?: []) as $g) { if ((int)($g['Inativo'] ?? 0) === 1) $gInat++; if (stripos((string)($g['TipoLiteral'] ?? ''), 'prod') !== false) $gProd++; }
  ?>
  <div class="gl-kpis">
    <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-layer-group"></i></div><div><div class="kpi-label">Grupos</div><div class="kpi-value"><?= $gTotal ?></div></div></div>
    <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-box-open"></i></div><div><div class="kpi-label">Produtos / Serviços</div><div class="kpi-value"><?= $gProd ?></div></div></div>
    <div class="kpi-card"><div class="kpi-icon red"><i class="fa-solid fa-ban"></i></div><div><div class="kpi-label">Inativos</div><div class="kpi-value"><?= $gInat ?></div></div></div>
  </div>

  <div class="table-wrapper">

    <div class="table-toolbar">
      <div>
        <div class="toolbar-title">Grupos cadastrados</div>
        <div id="descricaoGrupos" style="font-size:12px;color:var(--text-muted);margin-top:2px">
          Consulte e gerencie os grupos.
        </div>
      </div>
      <div class="input-search" role="search">
        <i class="fa-solid fa-magnifying-glass search-icon"></i>
        <input
          type="search"
          id="filtroTabela"
          class="form-control"
          placeholder="Buscar grupo..."
          autocomplete="off"
          aria-label="Buscar grupo por nome, tipo ou status"
          autofocus
          style="width:260px"
        >
      </div>
    </div>

    <div class="table-scroll">
      <table class="data-table">
        <thead>
          <tr>
            <th>Nome</th>
            <th>Tipo</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody id="gruposTabela">
        <?php if (!empty($listaGrupos)): ?>
          <?php foreach ($listaGrupos as $grupo): ?>
            <?php
              $grupoId  = (int)($grupo['Id'] ?? 0);
              $descricao = (string)($grupo['Descricao'] ?? '');
              $inativo  = (int)($grupo['Inativo'] ?? 0) === 1;
            ?>
            <tr tabindex="0" role="link"
                aria-label="Editar grupo <?= htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8') ?>"
                onclick="selecionarGrupo(<?= $grupoId ?>)"
                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();selecionarGrupo(<?= $grupoId ?>)}"
                style="cursor:pointer">
              <td class="font-semibold"><?= htmlspecialchars($descricao, ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge badge-accent"><?= htmlspecialchars((string)($grupo['TipoLiteral'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><span class="badge <?= $inativo ? 'badge-muted' : 'badge-success' ?>"><?= $inativo ? 'Inativo' : 'Ativo' ?></span></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr>
            <td colspan="4">
              <div class="empty-state">
                <i class="fa-solid fa-layer-group"></i>
                <h3>Nenhum grupo cadastrado</h3>
                <p>Clique em "Novo Grupo" para começar.</p>
              </div>
            </td>
          </tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div id="contadorGrupos" style="padding:12px 18px;font-size:12px;color:var(--text-muted);border-top:1px solid var(--border)"></div>

  </div>

</div>

<script>
function selecionarGrupo(codigo) {
    window.location.href = 'Grupo?Codigo=' + encodeURIComponent(codigo);
}

function filtrarTabela() {
    const input = document.getElementById('filtroTabela');
    const filtro = input.value.trim().toLocaleLowerCase('pt-BR');
    const tabela = document.getElementById('gruposTabela');
    const linhas = Array.from(tabela.querySelectorAll('tr'));
    let encontrados = 0;
    const linhasDados = linhas.filter(linha => !linha.querySelector('.empty-state'));

    linhasDados.forEach(linha => {
        const corresponde = linha.innerText.toLocaleLowerCase('pt-BR').includes(filtro);
        linha.style.display = corresponde ? '' : 'none';
        if (corresponde) encontrados++;
    });

    const contador = document.getElementById('contadorGrupos');
    const descricao = document.getElementById('descricaoGrupos');
    if (linhasDados.length) {
        contador.textContent = encontrados + (encontrados === 1 ? ' grupo encontrado' : ' grupos encontrados');
        descricao.textContent = 'Total de ' + linhasDados.length + (linhasDados.length === 1 ? ' grupo cadastrado' : ' grupos cadastrados');
    } else {
        contador.textContent = '';
        descricao.textContent = 'Nenhum grupo cadastrado';
    }
}

document.getElementById('filtroTabela').addEventListener('input', filtrarTabela);
filtrarTabela();
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
