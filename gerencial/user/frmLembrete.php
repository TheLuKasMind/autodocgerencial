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

$idEmpresa = $_SESSION['idEmpresa'];
$idUsuarioLogado = (int)$_SESSION['usuario_id'];

$usuariosEmpresa = ExSqlNET(
    'SELECT id, Nome FROM user WHERE idEmpresa = ? AND Inativo = 0 ORDER BY Nome',
    null,
    [$idEmpresa]
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $idUsers = $_POST['idUser'] ?? [];

    $dados = [
        'id'           => $id,
        'idEmpresa'    => $idEmpresa,
        'Titulo'       => trim($_POST['Titulo'] ?? ''),
        'Descricao'    => trim($_POST['Descricao'] ?? ''),
        'DataLembrete' => $_POST['DataLembrete'] ?? date('Y-m-d'),
        'Concluido'    => isset($_POST['Concluido']) ? 1 : 0,
        'idUser'       => $idUsuarioLogado,
    ];

    $erro = '';

    if ($dados['Titulo'] === '') {
        $erro = 'Informe o título do lembrete.';
    } elseif ($id === 0) {
        $idUsers = array_values(array_unique(array_filter(array_map('intval', (array)$idUsers), static fn($v) => $v > 0)));
        if (empty($idUsers)) {
            $erro = 'Selecione ao menos um usuário.';
        } else {
            foreach ($idUsers as $idUser) {
                // Confirma que o usuário selecionado pertence à empresa atual e está ativo.
                $usuarioValido = ExSqlNET(
                    'SELECT id FROM user WHERE id = ? AND idEmpresa = ? AND Inativo = 0',
                    null,
                    [$idUser, $idEmpresa]
                );
                if (empty($usuarioValido)) {
                    continue;
                }

                $dados['idUser'] = $idUser;
                $retorno = Lembrete($dados, 'CADASTRAR');
                if (!empty($retorno)) {
                    $erro = $retorno;
                    break;
                }
            }
        }
    } else {
        // Mantém o usuário associado ao lembrete ao editar, sem transferir a propriedade para quem está logado.
        $lembreteExistente = ExSqlNET(
            'SELECT idUser FROM movtolembrete WHERE id = ? AND idEmpresa = ?',
            null,
            [$id, $idEmpresa]
        );
        if (empty($lembreteExistente)) {
            $erro = 'Lembrete não encontrado.';
        } else {
            $dados['idUser'] = (int)$lembreteExistente[0]['idUser'];
            $erro = Lembrete($dados, 'ATUALIZAR');
        }
    }

    if (empty($erro)) {
        $_SESSION['mensagem_sucesso'] = 'Lembrete salvo com sucesso.';
    } else {
        $_SESSION['mensagem_erro'] = $erro;
    }

    header('Location: Lembretes');
    exit;
}

if (isset($_GET['del'])) {
    $idExcluir = (int)$_GET['del'];
    $erro = Lembrete([
        'id'        => $idExcluir,
        'idEmpresa' => $idEmpresa,
        'idUser'    => $idUsuarioLogado,
    ], 'EXCLUIR');

    if (empty($erro)) {
        $_SESSION['mensagem_sucesso'] = 'Lembrete excluído.';
    } else {
        $_SESSION['mensagem_erro'] = $erro;
    }

    header('Location: Lembretes');
    exit;
}

$editar = null;
if (isset($_GET['edit'])) {
    $resultadoEdicao = ExSqlNET(
        'SELECT movtolembrete.*, user.Nome AS NomeUsuario
         FROM movtolembrete
         LEFT JOIN user ON user.id = movtolembrete.idUser
         WHERE movtolembrete.idEmpresa = ? AND movtolembrete.id = ?',
        null,
        [$idEmpresa, (int)$_GET['edit']]
    );
    $editar = $resultadoEdicao[0] ?? null;
}

$lembretes = ExSqlNET(
    'SELECT movtolembrete.*, user.Nome AS NomeUsuario
     FROM movtolembrete
     LEFT JOIN user ON user.id = movtolembrete.idUser
     WHERE movtolembrete.idEmpresa = ?
     ORDER BY movtolembrete.Concluido ASC, movtolembrete.DataLembrete ASC, movtolembrete.id DESC
     LIMIT 50',
    null,
    [$idEmpresa]
);

function h($valor): string {
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}
?>
<?php $pageTitle = $editar ? 'Editar Lembrete' : 'Lembretes'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmLembrete.css?v=<?= @filemtime(__DIR__ . '/../css/pages/frmLembrete.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<?php
  $lbTotal = count($lembretes ?: []);
  $lbPend = 0; $lbAtras = 0; $lbHoje = 0; $hojeStr = date('Y-m-d');
  foreach (($lembretes ?: []) as $l) {
    if ((int)($l['Concluido'] ?? 0) === 1) continue;
    $lbPend++;
    $d = substr((string)($l['DataLembrete'] ?? ''), 0, 10);
    if ($d !== '' && $d < $hojeStr) $lbAtras++;
    if ($d === $hojeStr) $lbHoje++;
  }
?>

<div class="page-content lb-page">

  <div class="page-header">
    <div class="page-header-left">
      <h1><i class="fa-solid fa-bell" style="color:var(--accent)"></i> <?= $editar ? 'Editar Lembrete' : 'Lembretes' ?></h1>
      <p><?= $editar ? 'Atualize as informações deste lembrete.' : 'Organize tarefas e acompanhe os lembretes da sua equipe.' ?></p>
    </div>
    <?php if ($editar): ?>
      <div class="page-header-actions">
        <a href="Lembretes" class="btn btn-outline"><i class="fa-solid fa-plus"></i> Novo lembrete</a>
      </div>
    <?php endif; ?>
  </div>

  <?php if (isset($_SESSION['mensagem_sucesso'])): ?>
    <div class="alert alert-success">
      <i class="fa-solid fa-circle-check"></i>
      <?= h($_SESSION['mensagem_sucesso']) ?>
    </div>
    <?php unset($_SESSION['mensagem_sucesso']); ?>
  <?php endif; ?>
  <?php if (isset($_SESSION['mensagem_erro'])): ?>
    <div class="alert alert-danger">
      <i class="fa-solid fa-circle-xmark"></i>
      <?= h($_SESSION['mensagem_erro']) ?>
    </div>
    <?php unset($_SESSION['mensagem_erro']); ?>
  <?php endif; ?>

  <div class="lb-kpis">
    <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-bell"></i></div><div><div class="kpi-label">Pendentes</div><div class="kpi-value"><?= $lbPend ?></div></div></div>
    <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-calendar-day"></i></div><div><div class="kpi-label">Para hoje</div><div class="kpi-value"><?= $lbHoje ?></div></div></div>
    <div class="kpi-card"><div class="kpi-icon red"><i class="fa-solid fa-triangle-exclamation"></i></div><div><div class="kpi-label">Atrasados</div><div class="kpi-value"><?= $lbAtras ?></div></div></div>
    <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-check-double"></i></div><div><div class="kpi-label">Concluídos</div><div class="kpi-value"><?= $lbTotal - $lbPend ?></div></div></div>
  </div>

  <form method="post" class="section-card" id="formLembrete">
    <input type="hidden" name="id" value="<?= (int)($editar['id'] ?? 0) ?>">
    <div class="section-card-header">
      <div class="sc-icon"><i class="fa-solid <?= $editar ? 'fa-pen' : 'fa-plus' ?>"></i></div>
      <div>
        <h3><?= $editar ? 'Editar lembrete' : 'Novo lembrete' ?></h3>
        <p>Informe o título, a data e os detalhes do lembrete.</p>
      </div>
    </div>
    <div class="section-card-body">
      <div class="form-grid">
        <div class="form-group col-8">
          <label class="form-label" for="Titulo">Título <span class="lb-req">*</span></label>
          <input type="text" id="Titulo" name="Titulo" class="form-control"
            maxlength="200" placeholder="Ex.: Ligar para o cliente"
            value="<?= h($editar['Titulo'] ?? '') ?>" required>
        </div>
        <div class="form-group col-4">
          <label class="form-label" for="DataLembrete">Data <span class="lb-req">*</span></label>
          <input type="date" id="DataLembrete" name="DataLembrete" class="form-control"
            value="<?= h($editar['DataLembrete'] ?? date('Y-m-d')) ?>" required>
        </div>
        <div class="form-group col-12">
          <label class="form-label" for="Descricao">Descrição</label>
          <textarea id="Descricao" name="Descricao" class="form-control" rows="3"
            placeholder="Adicione detalhes ou informações importantes..."><?= h($editar['Descricao'] ?? '') ?></textarea>
        </div>

        <div class="col-12">
          <label class="form-label">Usuários do lembrete</label>
          <?php if ($editar): ?>
            <div class="lb-note">
              <i class="fa-solid fa-circle-info"></i>
              <span>Este lembrete está associado a <strong><?= h($editar['NomeUsuario'] ?? 'usuário não identificado') ?></strong>. Para manter o vínculo atual, a edição não altera o usuário responsável.</span>
            </div>
          <?php else: ?>
            <div class="lb-users">
              <?php foreach ($usuariosEmpresa as $user): ?>
                <?php $nomeU = ((int)$user['id'] === $idUsuarioLogado) ? 'Eu mesmo' : (string)$user['Nome']; ?>
                <label class="lb-user">
                  <input type="checkbox" name="idUser[]" value="<?= (int)$user['id'] ?>"
                    <?= ((int)$user['id'] === $idUsuarioLogado) ? 'checked' : '' ?>>
                  <span class="lb-user-card">
                    <span class="lb-avatar"><?= h(mb_strtoupper(mb_substr(trim($nomeU), 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                    <span class="lb-user-name"><?= h($nomeU) ?></span>
                    <i class="fa-solid fa-check lb-user-check"></i>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div class="col-12">
          <label class="lb-switch">
            <input type="checkbox" name="Concluido" value="1"
              <?= ((int)($editar['Concluido'] ?? 0) === 1) ? 'checked' : '' ?>>
            <span class="lb-switch-ui"></span>
            <span><strong>Concluído</strong><small>Marque quando a tarefa já tiver sido realizada.</small></span>
          </label>
        </div>
      </div>
    </div>
    <div class="section-card-footer">
      <a href="Lembretes" class="btn btn-outline"><?= $editar ? 'Cancelar' : 'Limpar' ?></a>
      <?php if ($editar): ?>
        <button type="button" class="btn btn-danger"
          onclick="confirmarExclusaoLembrete(<?= (int)$editar['id'] ?>, <?= h(json_encode((string)($editar['Titulo'] ?? ''))) ?>)">
          <i class="fa-solid fa-trash"></i> Excluir
        </button>
      <?php endif; ?>
      <button type="submit" class="btn btn-accent">
        <i class="fa-solid fa-floppy-disk"></i> Salvar lembrete
      </button>
    </div>
  </form>

  <div class="section-card">
    <div class="section-card-header">
      <div class="sc-icon"><i class="fa-solid fa-list-check"></i></div>
      <div>
        <h3>Lembretes cadastrados</h3>
        <p>A listagem exibe até 50 lembretes por vez.</p>
      </div>
      <div class="sc-actions"><span class="badge badge-accent"><?= $lbTotal ?> lembrete(s)</span></div>
    </div>
    <div class="lb-table">
      <table class="data-table">
        <thead>
          <tr>
            <th>Lembrete</th>
            <th>Data</th>
            <th>Status</th>
            <th>Usuário</th>
            <th class="text-right">Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($lembretes)): ?>
          <tr>
            <td colspan="5">
              <div class="empty-state">
                <i class="fa-solid fa-bell"></i>
                <h3>Nenhum lembrete cadastrado ainda</h3>
                <p>Use o formulário acima para criar o primeiro lembrete.</p>
              </div>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($lembretes as $lem): ?>
            <?php
              $concl = (int)($lem['Concluido'] ?? 0) === 1;
              $dLem = substr((string)($lem['DataLembrete'] ?? ''), 0, 10);
              $atras = !$concl && $dLem !== '' && $dLem < $hojeStr;
              $ehHoje = !$concl && $dLem === $hojeStr;
            ?>
            <tr class="<?= $concl ? 'lb-done' : '' ?> <?= (int)($editar['id'] ?? 0) === (int)$lem['id'] ? 'lb-current' : '' ?>">
              <td>
                <div class="font-semibold lb-title"><?= h($lem['Titulo'] ?? '') ?></div>
                <?php if (!empty($lem['Descricao'])): ?>
                  <div class="lb-desc"><?= nl2br(h($lem['Descricao'])) ?></div>
                <?php endif; ?>
              </td>
              <td class="lb-date <?= $atras ? 'late' : '' ?>"><i class="fa-regular fa-calendar"></i> <?= $dLem !== '' ? date('d/m/Y', strtotime($dLem)) : '—' ?></td>
              <td>
                <?php if ($concl): ?>
                  <span class="badge badge-success">Concluído</span>
                <?php elseif ($atras): ?>
                  <span class="badge badge-danger">Atrasado</span>
                <?php elseif ($ehHoje): ?>
                  <span class="badge badge-accent">Hoje</span>
                <?php else: ?>
                  <span class="badge badge-warning">Pendente</span>
                <?php endif; ?>
              </td>
              <td class="muted"><?= h($lem['NomeUsuario'] ?? '—') ?></td>
              <td>
                <div class="lb-actions">
                  <a href="?edit=<?= (int)$lem['id'] ?>" class="btn-row" title="Editar"><i class="fa-solid fa-pen"></i></a>
                  <button type="button" class="btn-row danger" title="Excluir"
                    onclick="confirmarExclusaoLembrete(<?= (int)$lem['id'] ?>, <?= h(json_encode((string)($lem['Titulo'] ?? ''))) ?>)"><i class="fa-solid fa-trash"></i></button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<script>
function confirmarExclusaoLembrete(id, titulo) {
  AdConfirm.open({
    title: 'Excluir lembrete?',
    message: 'Essa ação não pode ser desfeita.',
    details: [['Lembrete', titulo || '—']],
    confirmText: 'Excluir',
    variant: 'danger',
    onConfirm: () => { window.location.href = '?del=' + encodeURIComponent(id); }
  });
}
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
