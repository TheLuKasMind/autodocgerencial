<?php
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['AdminGeral']) || (int)$_SESSION['AdminGeral'] !== 1) {
    header('Location: Login');
    exit;
}

global $dbGeralNET;
cupomCriaTabelas();

$erro = '';
$sucesso = '';
if (isset($_SESSION['flash_sucesso'])) { $sucesso = (string)$_SESSION['flash_sucesso']; unset($_SESSION['flash_sucesso']); }

function h($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

/* ================= ADICIONAR ================= */
$form = ['Codigo' => '', 'Dias' => '7', 'LimiteUsos' => '', 'ValidoAte' => '', 'Descricao' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = array_merge($form, array_map('trim', array_intersect_key($_POST, $form)));
    $codigo = cupomNormaliza($form['Codigo']);
    $dias   = (int)$form['Dias'];
    $limite = $form['LimiteUsos'] === '' ? null : (int)$form['LimiteUsos'];
    $ate    = $form['ValidoAte'] === '' ? null : $form['ValidoAte'];

    if (strlen($codigo) < 3) {
        $erro = 'O código deve ter ao menos 3 caracteres (letras, números, - ou _).';
    } elseif ($dias < 1 || $dias > 30) {
        $erro = 'Os dias de acesso devem ficar entre 1 e 30.';
    } elseif ($limite !== null && $limite < 1) {
        $erro = 'O limite de usos deve ser maior que zero (ou deixe em branco para ilimitado).';
    } elseif ($ate !== null && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) || $ate < date('Y-m-d'))) {
        $erro = 'A data limite deve ser hoje ou uma data futura.';
    } elseif (!empty(ExSqlNET('SELECT id FROM cupom WHERE Codigo = ?', null, [$codigo]))) {
        $erro = 'Já existe um cupom com esse código.';
    } else {
        $dbGeralNET->prepare('INSERT INTO cupom (Codigo, Dias, LimiteUsos, Usos, ValidoAte, Ativo, Descricao, DataCad) VALUES (?, ?, ?, 0, ?, 1, ?, NOW())')
            ->execute([$codigo, $dias, $limite, $ate, mb_substr($form['Descricao'], 0, 150)]);
        $_SESSION['flash_sucesso'] = "Cupom $codigo criado.";
        header('Location: Cupons');
        exit;
    }
}

/* ================= AÇÕES ================= */
if (isset($_GET['del'])) {
    $dbGeralNET->prepare('DELETE FROM cupom WHERE id = ?')->execute([(int)$_GET['del']]);
    $_SESSION['flash_sucesso'] = 'Cupom excluído. Empresas que já usaram mantêm o acesso até o fim do período.';
    header('Location: Cupons');
    exit;
}
if (isset($_GET['toggle'])) {
    $dbGeralNET->prepare('UPDATE cupom SET Ativo = 1 - Ativo WHERE id = ?')->execute([(int)$_GET['toggle']]);
    $_SESSION['flash_sucesso'] = 'Status do cupom atualizado.';
    header('Location: Cupons');
    exit;
}

/* ================= LISTA ================= */
$cupons = ExSqlNET('SELECT * FROM cupom ORDER BY Ativo DESC, id DESC') ?: [];
$hoje = date('Y-m-d');
$totAtivos = 0; $totUsos = 0;
foreach ($cupons as &$c) {
    $c['_situacao'] = 'Ativo'; $c['_badge'] = 'badge-success';
    if ((int)$c['Ativo'] !== 1) { $c['_situacao'] = 'Inativo'; $c['_badge'] = 'badge-muted'; }
    elseif (!empty($c['ValidoAte']) && $c['ValidoAte'] < $hoje) { $c['_situacao'] = 'Expirado'; $c['_badge'] = 'badge-danger'; }
    elseif ($c['LimiteUsos'] !== null && (int)$c['Usos'] >= (int)$c['LimiteUsos']) { $c['_situacao'] = 'Esgotado'; $c['_badge'] = 'badge-warning'; }
    if ($c['_situacao'] === 'Ativo') $totAtivos++;
    $totUsos += (int)$c['Usos'];
}
unset($c);
$ultimosUsos = ExSqlNET('SELECT u.DataUso, u.Codigo, u.Dias, e.Nome AS Empresa FROM cupom_uso u LEFT JOIN empresa e ON e.id = u.idEmpresa ORDER BY u.id DESC LIMIT 10') ?: [];

$pageTitle = 'Cupons'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<style>
.cp-layout{display:grid;grid-template-columns:minmax(280px,360px) 1fr;gap:20px;align-items:start}
@media(max-width:1000px){.cp-layout{grid-template-columns:1fr}}
.cp-kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:20px}
@media(max-width:700px){.cp-kpis{grid-template-columns:1fr}}
.cp-code{font-family:ui-monospace,Consolas,monospace;font-weight:700;letter-spacing:.5px;color:var(--accent)}
.cp-sub{font-size:12px;color:var(--text-muted)}
.cp-actions{display:flex;gap:6px;justify-content:flex-end}
</style>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">
    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-ticket" style="color:var(--accent)"></i> Cupons de acesso</h1>
            <p>Cupons que liberam o cadastro de uma empresa sem PIX, com acesso por alguns dias (até 30).</p>
        </div>
        <div class="page-header-actions">
            <a href="Gerencial" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Painel Gerencial</a>
        </div>
    </div>

    <?php if ($erro !== ''): ?>
        <div class="alert alert-danger" role="alert"><i class="fa-solid fa-circle-exclamation"></i> <span><?= h($erro) ?></span></div>
    <?php endif; ?>
    <?php if ($sucesso !== ''): ?>
        <div class="alert alert-success" role="status"><i class="fa-solid fa-circle-check"></i> <span><?= h($sucesso) ?></span></div>
    <?php endif; ?>

    <div class="cp-kpis">
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-ticket"></i></div><div><div class="kpi-label">Cupons cadastrados</div><div class="kpi-value"><?= count($cupons) ?></div><div class="kpi-sub">total</div></div></div>
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-circle-check"></i></div><div><div class="kpi-label">Disponíveis</div><div class="kpi-value"><?= $totAtivos ?></div><div class="kpi-sub">podem ser usados agora</div></div></div>
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-building"></i></div><div><div class="kpi-label">Empresas com cupom</div><div class="kpi-value"><?= $totUsos ?></div><div class="kpi-sub">cadastros feitos</div></div></div>
    </div>

    <div class="cp-layout">
        <form method="post" action="Cupons" class="section-card" id="formCupom">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-plus"></i></div>
                <div><h3>Novo cupom</h3><p>O código é digitado pela empresa na tela de cadastro.</p></div>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-12">
                        <label class="form-label" for="Codigo">Código</label>
                        <div style="display:flex;gap:8px">
                            <input class="form-control" type="text" id="Codigo" name="Codigo" maxlength="40" required
                                   style="text-transform:uppercase" placeholder="Ex.: TESTE7" value="<?= h($form['Codigo']) ?>">
                            <button type="button" class="btn btn-outline" onclick="gerarCodigo()" title="Gerar código aleatório"><i class="fa-solid fa-shuffle"></i></button>
                        </div>
                    </div>
                    <div class="form-group col-6">
                        <label class="form-label" for="Dias">Dias de acesso</label>
                        <input class="form-control" type="number" id="Dias" name="Dias" min="1" max="30" required value="<?= h($form['Dias']) ?>">
                        <div class="form-hint">De 1 a 30 dias.</div>
                    </div>
                    <div class="form-group col-6">
                        <label class="form-label" for="LimiteUsos">Limite de usos</label>
                        <input class="form-control" type="number" id="LimiteUsos" name="LimiteUsos" min="1" placeholder="Ilimitado" value="<?= h($form['LimiteUsos']) ?>">
                        <div class="form-hint">Em branco = ilimitado.</div>
                    </div>
                    <div class="form-group col-12">
                        <label class="form-label" for="ValidoAte">Usar até (opcional)</label>
                        <input class="form-control" type="date" id="ValidoAte" name="ValidoAte" min="<?= $hoje ?>" value="<?= h($form['ValidoAte']) ?>">
                        <div class="form-hint">Depois dessa data o cupom não aceita novos cadastros.</div>
                    </div>
                    <div class="form-group col-12">
                        <label class="form-label" for="Descricao">Observação</label>
                        <input class="form-control" type="text" id="Descricao" name="Descricao" maxlength="150" placeholder="Ex.: Parceria despachantes SP" value="<?= h($form['Descricao']) ?>">
                    </div>
                </div>
            </div>
            <div class="section-card-footer">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Criar cupom</button>
            </div>
        </form>

        <div>
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-list"></i></div>
                    <div><h3>Cupons cadastrados</h3><p><?= count($cupons) ?> <?= count($cupons) === 1 ? 'cupom' : 'cupons' ?></p></div>
                </div>
                <?php if (!$cupons): ?>
                    <div class="empty-state"><i class="fa-solid fa-ticket"></i><h3>Nenhum cupom</h3><p>Crie o primeiro cupom no formulário ao lado.</p></div>
                <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead><tr><th>Código</th><th>Dias</th><th>Usos</th><th>Usar até</th><th>Situação</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($cupons as $c): $nomeJs = json_encode($c['Codigo'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>
                            <tr>
                                <td><span class="cp-code"><?= h($c['Codigo']) ?></span><?php if (!empty($c['Descricao'])): ?><div class="cp-sub"><?= h($c['Descricao']) ?></div><?php endif; ?></td>
                                <td><?= (int)$c['Dias'] ?> <?= (int)$c['Dias'] === 1 ? 'dia' : 'dias' ?></td>
                                <td><?= (int)$c['Usos'] ?> / <?= $c['LimiteUsos'] === null ? '∞' : (int)$c['LimiteUsos'] ?></td>
                                <td><?= $c['ValidoAte'] ? date('d/m/Y', strtotime($c['ValidoAte'])) : '<span class="cp-sub">sem limite</span>' ?></td>
                                <td><span class="badge <?= $c['_badge'] ?>"><?= $c['_situacao'] ?></span></td>
                                <td>
                                    <div class="cp-actions">
                                        <button type="button" class="btn-row" title="Copiar código" onclick='copiarCodigo(<?= $nomeJs ?>, this)'><i class="fa-regular fa-copy"></i></button>
                                        <button type="button" class="btn-row" title="<?= (int)$c['Ativo'] === 1 ? 'Inativar' : 'Ativar' ?>" onclick="location.href='?toggle=<?= (int)$c['id'] ?>'"><i class="fa-solid <?= (int)$c['Ativo'] === 1 ? 'fa-power-off' : 'fa-circle-play' ?>"></i></button>
                                        <button type="button" class="btn-row danger" title="Excluir" onclick='confirmarExclusao(<?= (int)$c['id'] ?>, <?= $nomeJs ?>, <?= (int)$c['Usos'] ?>)'><i class="fa-solid fa-trash-can"></i></button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($ultimosUsos): ?>
            <div class="section-card" style="margin-top:20px">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                    <div><h3>Últimos cadastros com cupom</h3><p>10 mais recentes</p></div>
                </div>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead><tr><th>Data</th><th>Empresa</th><th>Cupom</th><th>Dias</th></tr></thead>
                        <tbody>
                        <?php foreach ($ultimosUsos as $u): ?>
                            <tr><td><?= date('d/m/Y H:i', strtotime($u['DataUso'])) ?></td><td><?= h($u['Empresa'] ?? '(excluída)') ?></td><td><span class="cp-code"><?= h($u['Codigo']) ?></span></td><td><?= (int)$u['Dias'] ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function gerarCodigo() {
    var c = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', s = '';
    for (var i = 0; i < 8; i++) s += c[Math.floor(Math.random() * c.length)];
    document.getElementById('Codigo').value = s;
}
function copiarCodigo(cod, btn) {
    var ok = function(){ btn.innerHTML = '<i class="fa-solid fa-check"></i>'; setTimeout(function(){ btn.innerHTML = '<i class="fa-regular fa-copy"></i>'; }, 1500); };
    if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(cod).then(ok); return; }
    var t = document.createElement('textarea'); t.value = cod; document.body.appendChild(t); t.select();
    try { document.execCommand('copy'); ok(); } catch (e) {} document.body.removeChild(t);
}
function confirmarExclusao(id, cod, usos) {
    AdConfirm.open({
        title: 'Excluir cupom?',
        message: 'O cupom deixa de funcionar no cadastro.' + (usos > 0 ? ' Empresas que já usaram mantêm o acesso até o fim do período.' : ''),
        details: [['Cupom', cod], ['Usos', String(usos)]],
        confirmText: 'Excluir',
        onConfirm: function () { location.href = '?del=' + encodeURIComponent(id); }
    });
}
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
