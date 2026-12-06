<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';
require_once __DIR__ . '/../base/permissoes.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['AdminGeral'])) {
    header('Location: Login');
    exit;
}

$msgRetorno = '';
$tipoMsg = '';
$idEmpresa = $_SESSION['idEmpresa'];
$busca = trim($_GET['busca'] ?? '');
$statusFiltro = $_GET['status'] ?? '';

$where = ' WHERE idEmpresa = ? ';
$params = [$idEmpresa];
if ($busca !== '') {
    $where .= ' AND (Nome LIKE ? OR Email LIKE ? OR Cargo LIKE ?) ';
    $termo = '%' . $busca . '%';
    array_push($params, $termo, $termo, $termo);
}
if ($statusFiltro !== '') {
    $where .= ' AND Inativo = ? ';
    $params[] = ($statusFiltro === 'INATIVO') ? 1 : 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $acao = $_POST['acao'] ?? '';
    $nome = trim($_POST['Nome'] ?? '');
    $email = trim($_POST['Email'] ?? '');
    $senha = $_POST['Senha'] ?? '';
    $cargo = trim($_POST['Cargo'] ?? '');
    $inativo = isset($_POST['Inativo']) ? 1 : 0;
    $naoVerDadosFinanceiro = isset($_POST['NaoVerDadosFinanceiro']) ? 1 : 0;

    if ($acao === 'salvar') {
        $permissoes = $_POST['permissoes'] ?? [];

        if ($nome === '' || $email === '' || (!$id && $senha === '')) {
            $_SESSION['mensagem_erro'] = 'Preencha nome, e-mail e senha para cadastrar um novo usuário.';
            header('Location: Usuarios');
            exit;
        }

        if ($id) {
            if ($senha !== '') {
                $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
                ExSqlNET('UPDATE user SET Nome=?, Email=?, Senha=?, Cargo=?, Inativo=?, NaoVerDadosFinanceiro=? WHERE id=? AND idEmpresa=?', null, [
                    $nome, $email, $senhaHash, $cargo, $inativo, $naoVerDadosFinanceiro, $id, $idEmpresa
                ]);
            } else {
                ExSqlNET('UPDATE user SET Nome=?, Email=?, Cargo=?, Inativo=?, NaoVerDadosFinanceiro=? WHERE id=? AND idEmpresa=?', null, [
                    $nome, $email, $cargo, $inativo, $naoVerDadosFinanceiro, $id, $idEmpresa
                ]);
            }
            $idUsuario = $id;
            $_SESSION['mensagem_sucesso'] = 'Usuário atualizado com sucesso.';
        } else {
            $totalUsuarios = ExSqlNET('SELECT COUNT(*) AS total FROM user WHERE idEmpresa = ?', null, [$idEmpresa]);
            $totalUsuarios = (int)($totalUsuarios[0]['total'] ?? 0);
            $limiteUsuarios = (int)($_SESSION['empresa_limiteUsuarios'] ?? 0);
            if ($limiteUsuarios > 0 && $totalUsuarios >= $limiteUsuarios) {
                $_SESSION['mensagem_erro'] = 'Limite de usuários do seu plano foi atingido. Entre em contato com o administrador para liberar novos cadastros.';
                header('Location: Usuarios');
                exit;
            }

            $emailExiste = ExSqlNET('SELECT id FROM user WHERE Email = ? LIMIT 1', null, [$email]);
            if (!empty($emailExiste)) {
                $_SESSION['mensagem_erro'] = 'Já existe um usuário cadastrado com este e-mail.';
                header('Location: Usuarios');
                exit;
            }

            $senhaHash = password_hash($senha, PASSWORD_DEFAULT);
            ExSqlNET('INSERT INTO user (Nome, Email, Senha, Cargo, Inativo, NaoVerDadosFinanceiro, idEmpresa) VALUES (?,?,?,?,?,?,?)', null, [
                $nome, $email, $senhaHash, $cargo, $inativo, $naoVerDadosFinanceiro, $idEmpresa
            ]);
            $usuarioNovo = ExSqlNET('SELECT id FROM user WHERE idEmpresa = ? AND Email = ? ORDER BY id DESC LIMIT 1', null, [$idEmpresa, $email]);
            $idUsuario = (int)($usuarioNovo[0]['id'] ?? 0);
            $_SESSION['mensagem_sucesso'] = 'Usuário cadastrado com sucesso.';
        }

        ExSqlNET('DELETE FROM userpermissoes WHERE idEmpresa=? AND idUsuario=?', null, [$idEmpresa, $idUsuario]);
        foreach ($permissoes as $pagina) {
            ExSqlNET('INSERT INTO userpermissoes (idEmpresa, idUsuario, pagina) VALUES (?,?,?)', null, [$idEmpresa, $idUsuario, $pagina]);
        }
        header('Location: Usuarios');
        exit;
    }
}

if (isset($_GET['del'])) {
    $idDel = (int)$_GET['del'];
    ExSqlNET('DELETE FROM user WHERE id=? AND idEmpresa=?', null, [$idDel, $idEmpresa]);
    ExSqlNET('DELETE FROM userpermissoes WHERE idEmpresa=? AND idUsuario=?', null, [$idEmpresa, $idDel]);
    $_SESSION['mensagem_sucesso'] = 'Usuário excluído com sucesso.';
    header('Location: Usuarios');
    exit;
}

$usuarios = ExSqlNET("SELECT * FROM user $where ORDER BY id DESC", null, $params);
$totalAtivos = 0;
$totalInativos = 0;
foreach ($usuarios as $u) {
    if (!empty($u['Inativo'])) $totalInativos++; else $totalAtivos++;
}

$permissoesUsuarios = [];
foreach ($usuarios as $u) {
    $listaPermissoes = ExSqlNET('SELECT pagina FROM userpermissoes WHERE idEmpresa=? AND idUsuario=?', null, [$idEmpresa, $u['id']]);
    $permissoesUsuarios[$u['id']] = array_column($listaPermissoes, 'pagina');
}
?>
<?php $pageTitle = 'Usuários'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>

<style>
body.modal-open { overflow: hidden; }

/* Permissões grid */
.permissoes-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
    gap: 8px;
    margin-bottom: 16px;
}
.check-permissao {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 9px 13px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: var(--surface-2);
    cursor: pointer;
    font-size: 13px;
    transition: background var(--transition), border-color var(--transition);
}
.check-permissao:hover { background: var(--primary-soft); border-color: var(--primary-border); }
.check-permissao input { accent-color: var(--primary); flex-shrink: 0; }

/* Modal fields */
.check-setting {
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    font-size: 13px;
}
.check-setting input { accent-color: var(--primary); }
.modal-fields {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
    margin-bottom: 4px;
}
.modal-field { display: flex; flex-direction: column; gap: 6px; }
.modal-field label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--text-muted); }
.modal-field input[type=text],
.modal-field input[type=email],
.modal-field input[type=password] {
    height: 38px;
    padding: 0 12px;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    background: var(--surface);
    color: var(--text);
    font-size: 13px;
    font-family: inherit;
    transition: border-color var(--transition), box-shadow var(--transition);
}
.modal-field input:focus {
    outline: none;
    border-color: var(--primary-light);
    box-shadow: 0 0 0 3px var(--ring);
}
.modal-field.full { grid-column: 1 / -1; }

/* Mobile cards */
.mobile-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 16px;
    margin-bottom: 10px;
    box-shadow: var(--shadow-sm);
}
.mobile-name { font-size: 15px; font-weight: 600; margin-bottom: 6px; }
.mobile-row { font-size: 13px; color: var(--text-muted); margin-bottom: 4px; }
.mobile-actions { display: flex; gap: 8px; margin-top: 12px; flex-wrap: wrap; }

@media (min-width: 769px) { .mobile-list { display: none; } }
@media (max-width: 768px) {
    .table-desktop { display: none; }
    .mobile-list { display: block; }
    .modal-fields { grid-template-columns: 1fr; }
}
</style>

<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

  <div class="page-header">
    <div class="page-header-left">
      <h1>Usuários</h1>
      <p>Gerencie os usuários e permissões da sua empresa.</p>
    </div>
    <div class="page-header-actions">
      <button type="button" class="btn btn-accent" onclick="abrirModal(0,'','','','','0','0')">
        <i class="fa-solid fa-plus"></i> Novo Usuário
      </button>
    </div>
  </div>

  <?php
  if (isset($_SESSION['mensagem_sucesso'])) {
      $msgRetorno = $_SESSION['mensagem_sucesso'];
      $tipoMsg = 'success';
      unset($_SESSION['mensagem_sucesso']);
  }
  if (isset($_SESSION['mensagem_erro'])) {
      $tipoMsg = 'error';
      $msgRetorno = $_SESSION['mensagem_erro'];
      unset($_SESSION['mensagem_erro']);
  }
  if ($msgRetorno): ?>
    <div class="alert <?= $tipoMsg === 'success' ? 'alert-success' : 'alert-danger' ?>">
      <i class="fa-solid <?= $tipoMsg === 'success' ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
      <?= htmlspecialchars($msgRetorno, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php endif; ?>

  <div class="card mb-4" style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
    <form method="get" id="filtroUsuarios" style="display:contents">
      <div class="form-group mb-0" style="flex:1;min-width:200px">
        <label class="form-label" for="busca">Buscar usuário</label>
        <div class="input-search">
          <i class="fa-solid fa-magnifying-glass search-icon"></i>
          <input id="busca" type="text" name="busca" class="form-control"
            placeholder="Nome, e-mail ou cargo"
            value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>">
        </div>
      </div>
      <div class="form-group mb-0" style="min-width:160px">
        <label class="form-label" for="status">Status</label>
        <select id="status" name="status" class="form-control">
          <option value="">Todos os status</option>
          <option value="ATIVO" <?= $statusFiltro === 'ATIVO' ? 'selected' : '' ?>>Ativo</option>
          <option value="INATIVO" <?= $statusFiltro === 'INATIVO' ? 'selected' : '' ?>>Inativo</option>
        </select>
      </div>
      <button type="submit" class="btn btn-primary" style="margin-bottom:0;align-self:flex-end">
        <i class="fa-solid fa-magnifying-glass"></i> Pesquisar
      </button>
    </form>
  </div>

  <div class="grid-2 mb-4">
    <div class="kpi-card">
      <div class="kpi-icon green"><i class="fa-solid fa-user-check"></i></div>
      <div>
        <div class="kpi-label">Ativos nos resultados</div>
        <div class="kpi-value"><?= $totalAtivos ?></div>
      </div>
    </div>
    <div class="kpi-card">
      <div class="kpi-icon red"><i class="fa-solid fa-user-xmark"></i></div>
      <div>
        <div class="kpi-label">Inativos nos resultados</div>
        <div class="kpi-value"><?= $totalInativos ?></div>
      </div>
    </div>
  </div>

  <div class="table-wrapper">
    <div class="table-toolbar">
      <div class="toolbar-title">Usuários cadastrados</div>
    </div>
    <div class="table-scroll">
      <table class="data-table table-desktop">
        <thead>
          <tr>
            <th>Nome</th>
            <th>E-mail</th>
            <th>Cargo</th>
            <th>Status</th>
            <th>Ações</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($usuarios)): ?>
          <tr>
            <td colspan="5">
              <div class="empty-state">
                <i class="fa-solid fa-users"></i>
                <h3>Nenhum usuário encontrado</h3>
                <p>Ajuste os filtros ou cadastre um novo usuário.</p>
              </div>
            </td>
          </tr>
        <?php else: foreach ($usuarios as $u): ?>
          <tr>
            <td class="font-semibold"><?= htmlspecialchars($u['Nome'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td class="muted"><?= htmlspecialchars($u['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td class="muted"><?= htmlspecialchars($u['Cargo'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
            <td>
              <span class="badge <?= !empty($u['Inativo']) ? 'badge-muted' : 'badge-success' ?>">
                <?= !empty($u['Inativo']) ? 'Inativo' : 'Ativo' ?>
              </span>
            </td>
            <td>
              <div class="flex gap-2">
                <button type="button" class="btn btn-sm btn-outline btn-edit"
                  data-id="<?= (int)$u['id'] ?>"
                  data-nome="<?= htmlspecialchars($u['Nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                  data-email="<?= htmlspecialchars($u['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                  data-cargo="<?= htmlspecialchars($u['Cargo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                  data-inativo="<?= (int)$u['Inativo'] ?>"
                  data-nao-ver-dados-financeiro="<?= (int)($u['NaoVerDadosFinanceiro'] ?? 0) ?>"
                  onclick="abrirModalFromData(this)">
                  <i class="fa-solid fa-pen"></i> Editar
                </button>
                <a href="?del=<?= (int)$u['id'] ?>" class="btn btn-sm btn-danger"
                  onclick="return confirm('Excluir usuário?')">
                  <i class="fa-solid fa-trash"></i>
                </a>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="mobile-list mt-4">
    <?php if (empty($usuarios)): ?>
      <div class="card">
        <div class="empty-state" style="padding:40px 24px">
          <i class="fa-solid fa-users"></i>
          <h3>Nenhum usuário encontrado</h3>
        </div>
      </div>
    <?php else: foreach ($usuarios as $u): ?>
      <div class="mobile-card">
        <div class="mobile-name"><?= htmlspecialchars($u['Nome'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
        <div class="mobile-row">E-mail: <?= htmlspecialchars($u['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
        <div class="mobile-row">Cargo: <?= htmlspecialchars($u['Cargo'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
        <div class="mobile-row">Status:
          <span class="badge <?= !empty($u['Inativo']) ? 'badge-muted' : 'badge-success' ?>">
            <?= !empty($u['Inativo']) ? 'Inativo' : 'Ativo' ?>
          </span>
        </div>
        <div class="mobile-actions">
          <button type="button" class="btn btn-sm btn-outline btn-edit"
            data-id="<?= (int)$u['id'] ?>"
            data-nome="<?= htmlspecialchars($u['Nome'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            data-email="<?= htmlspecialchars($u['Email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            data-cargo="<?= htmlspecialchars($u['Cargo'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
            data-inativo="<?= (int)$u['Inativo'] ?>"
            data-nao-ver-dados-financeiro="<?= (int)($u['NaoVerDadosFinanceiro'] ?? 0) ?>"
            onclick="abrirModalFromData(this)">
            <i class="fa-solid fa-pen"></i> Editar
          </button>
          <a href="?del=<?= (int)$u['id'] ?>" class="btn btn-sm btn-danger"
            onclick="return confirm('Excluir usuário?')">
            <i class="fa-solid fa-trash"></i> Excluir
          </a>
        </div>
      </div>
    <?php endforeach; endif; ?>
  </div>

</div>

<!-- Modal de usuário -->
<div id="modal" class="modal-backdrop" aria-hidden="true" style="display:none">
  <div class="modal-box modal-lg" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <button type="button" class="modal-close" onclick="fecharModal()" aria-label="Fechar">✕</button>

    <div class="modal-header">
      <div class="modal-icon"><i class="fa-solid fa-user-gear"></i></div>
      <div>
        <div class="modal-title" id="modalTitle">Gerenciar usuário</div>
        <div class="modal-subtitle">Preencha os dados e defina as permissões de acesso.</div>
      </div>
    </div>

    <form method="post" id="formUsuario">
      <input type="hidden" name="id" id="mId">
      <input type="hidden" name="acao" value="salvar">

      <div class="modal-fields">
        <div class="modal-field">
          <label for="mNome">Nome</label>
          <input type="text" name="Nome" id="mNome" required>
        </div>
        <div class="modal-field">
          <label for="mEmail">E-mail</label>
          <input type="email" name="Email" id="mEmail" required>
        </div>
        <div class="modal-field">
          <label for="mSenha">Senha <span id="senhaAjuda" style="font-weight:400;color:var(--text-muted)">(obrigatória no cadastro)</span></label>
          <input type="password" name="Senha" id="mSenha" autocomplete="new-password">
        </div>
        <div class="modal-field">
          <label for="mCargo">Cargo</label>
          <input type="text" name="Cargo" id="mCargo">
        </div>
        <div class="modal-field full">
          <label class="check-setting">
            <input type="checkbox" name="Inativo" id="mInativo">
            <span>Usuário inativo</span>
          </label>
        </div>
        <div class="modal-field full">
          <label class="check-setting">
            <input type="checkbox" name="NaoVerDadosFinanceiro" id="mNaoVerDadosFinanceiro">
            <span>Não ver dados financeiros na tela inicial</span>
          </label>
        </div>
      </div>

      <hr class="divider">

      <div style="font-size:14px;font-weight:600;margin-bottom:4px">Permissões de acesso</div>
      <div class="text-muted mb-4" style="font-size:12px">Selecione as telas que este usuário poderá acessar.</div>

      <div class="permissoes-grid">
        <?php foreach ($paginasSistema as $pagina => $titulo): ?>
          <?php if (strpos($pagina, 'frmLancamento.php') !== false || strpos($pagina, 'frmMulta.php') !== false || strpos($pagina, 'frmServProd.php') !== false || strpos($pagina, 'frmForcli.php') !== false || strpos($pagina, 'frmDespesas.php') !== false) continue; ?>
          <label class="check-permissao">
            <input type="checkbox" name="permissoes[]" value="<?= htmlspecialchars($pagina, ENT_QUOTES, 'UTF-8') ?>" class="checkPermissao">
            <span><?= htmlspecialchars($titulo, ENT_QUOTES, 'UTF-8') ?></span>
          </label>
        <?php endforeach; ?>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-outline" onclick="fecharModal()">Cancelar</button>
        <button type="submit" class="btn btn-primary">
          <i class="fa-solid fa-floppy-disk"></i> Salvar usuário
        </button>
      </div>
    </form>
  </div>
</div>

<script>
const permissoesUsuarios = <?= json_encode($permissoesUsuarios, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const modal = document.getElementById('modal');

function abrirModal(id, nome, email, senha, cargo, inativo, naoVerDadosFinanceiro) {
    const novo = Number(id) === 0;
    modal.style.display = 'flex';
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('modal-open');
    document.getElementById('mId').value = id;
    document.getElementById('mNome').value = novo ? '' : (nome || '');
    document.getElementById('mEmail').value = novo ? '' : (email || '');
    document.getElementById('mSenha').value = '';
    document.getElementById('mSenha').required = novo;
    document.getElementById('mCargo').value = novo ? '' : (cargo || '');
    document.getElementById('mInativo').checked = Number(inativo) === 1;
    document.getElementById('mNaoVerDadosFinanceiro').checked = Number(naoVerDadosFinanceiro) === 1;
    document.getElementById('modalTitle').textContent = novo ? 'Novo usuário' : 'Editar usuário';
    document.querySelectorAll('.checkPermissao').forEach(check => { check.checked = false; });
    const lista = permissoesUsuarios[id] || [];
    document.querySelectorAll('.checkPermissao').forEach(check => {
        if (lista.includes(check.value)) check.checked = true;
    });
    setTimeout(() => document.getElementById('mNome').focus(), 50);
}
function fecharModal() {
    modal.style.display = 'none';
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('modal-open');
}
function abrirModalFromData(el) {
    abrirModal(el.dataset.id, el.dataset.nome, el.dataset.email, '', el.dataset.cargo, el.dataset.inativo, el.dataset.naoVerDadosFinanceiro);
}
window.addEventListener('keydown', function(e) { if (e.key === 'Escape') fecharModal(); });
modal.addEventListener('click', function(e) { if (e.target === modal) fecharModal(); });

document.getElementById('status').addEventListener('change', function() {
    document.getElementById('filtroUsuarios').requestSubmit();
});
let buscaTimer;
document.getElementById('busca').addEventListener('input', function() {
    clearTimeout(buscaTimer);
    buscaTimer = setTimeout(() => document.getElementById('filtroUsuarios').requestSubmit(), 450);
});
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
