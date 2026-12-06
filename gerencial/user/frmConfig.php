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

$idEmpresa = $_SESSION['idEmpresa'] ?? 0;
$idUsuario = $_SESSION['usuario_id'] ?? 0;
$msg = '';
$tipoMsg = 'success';

function moedaParaBanco($valor)
{
    if (!isset($valor) || $valor === '') {
        return 0;
    }

    $valor = preg_replace('/[^\d,]/', '', (string)$valor);
    $valor = str_replace(',', '.', $valor);

    return (float)$valor;
}

/* ================= SALVAR ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $metaMensal = moedaParaBanco($_POST['metaMensal'] ?? null);
    $metaDiaria = moedaParaBanco($_POST['metaDiaria'] ?? null);

    ExSqlNET(
        'UPDATE empresa SET MetaMensal = ?, MetaDiaria = ? WHERE id = ?',
        null,
        [$metaMensal, $metaDiaria, $idEmpresa]
    );

    if (!empty($_POST['senhaNova'])) {
        $senha = password_hash($_POST['senhaNova'], PASSWORD_DEFAULT);
        ExSqlNET('UPDATE user SET Senha = ? WHERE id = ? AND idEmpresa = ?', null, [$senha, $idUsuario, $idEmpresa]);
        $msg = 'Configurações salvas e senha alterada com sucesso!';
    } else {
        $msg = 'Configurações salvas com sucesso!';
    }
}

/* ================= BUSCAR DADOS ================= */
$empresa = ExSqlNET(
    'SELECT MetaMensal, MetaDiaria FROM empresa WHERE id = ?',
    null,
    [$idEmpresa]
);
$empresa = $empresa[0] ?? null;

function moeda($v)
{
    return number_format((float)($v ?? 0), 2, ',', '.');
}

$metaMensalAtual = (float)($empresa['MetaMensal'] ?? 0);
$metaDiariaAtual = (float)($empresa['MetaDiaria'] ?? 0);
$pageTitle = 'Configurações'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmConfig.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmConfig.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content cfg-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Configurações</h1>
            <p>Gerencie a segurança da sua conta e as metas de faturamento da empresa.</p>
        </div>
        <div class="page-header-actions">
            <a href="MeuCadastro" class="btn btn-outline"><i class="fa-solid fa-id-card"></i> Meu Cadastro</a>
        </div>
    </div>

    <?php if ($msg !== ''): ?>
        <div class="alert alert-success" role="status">
            <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <!-- Resumo das metas -->
    <div class="cfg-kpis">
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-bullseye"></i></div>
            <div><div class="kpi-label">Meta mensal</div><div class="kpi-value">R$ <?= moeda($metaMensalAtual) ?></div><div class="kpi-sub">faturamento alvo do mês</div></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-calendar-day"></i></div>
            <div><div class="kpi-label">Meta diária</div><div class="kpi-value">R$ <?= moeda($metaDiariaAtual) ?></div><div class="kpi-sub">faturamento alvo por dia útil</div></div>
        </div>
    </div>

    <form method="POST" autocomplete="off">
        <div class="cfg-grid">

            <!-- Metas -->
            <section class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-chart-line"></i></div>
                    <div><h3>Metas de faturamento</h3><p>Usadas nos indicadores da tela inicial.</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-12">
                            <label class="form-label" for="metaMensal">Meta mensal (R$)</label>
                            <div class="cfg-money"><span>R$</span>
                                <input type="text" class="form-control" name="metaMensal" id="metaMensal" inputmode="decimal" placeholder="0,00"
                                       value="<?= htmlspecialchars(moeda($empresa['MetaMensal'] ?? 0), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="diasMeta">Dias úteis no mês</label>
                            <input type="number" class="form-control" name="diasMeta" id="diasMeta" min="1" max="31" step="1" placeholder="Ex.: 22">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label" for="metaDiaria">Meta diária (R$)</label>
                            <div class="cfg-money"><span>R$</span>
                                <input type="text" class="form-control" name="metaDiaria" id="metaDiaria" inputmode="decimal" placeholder="0,00"
                                       value="<?= htmlspecialchars(moeda($empresa['MetaDiaria'] ?? 0), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                    </div>
                    <div class="cfg-tip"><i class="fa-solid fa-lightbulb"></i> Informe a meta mensal e os dias úteis para calcular a meta diária automaticamente.</div>
                </div>
            </section>

            <!-- Segurança -->
            <section class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-shield-halved"></i></div>
                    <div><h3>Segurança da conta</h3><p>Altere a senha de acesso ao sistema.</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-group mb-0">
                        <label class="form-label" for="senhaNova">Nova senha</label>
                        <div class="cfg-pass">
                            <input type="password" class="form-control" name="senhaNova" id="senhaNova"
                                   placeholder="Deixe em branco para manter a atual" autocomplete="new-password">
                            <button type="button" class="cfg-eye" id="btnOlho" aria-label="Mostrar senha"><i class="fa-regular fa-eye"></i></button>
                        </div>
                        <div class="cfg-strength" id="forca"><div><span></span></div><small>Use letras, números e símbolos para uma senha forte.</small></div>
                    </div>
                </div>
            </section>

        </div>

        <div class="cfg-actions">
            <button type="submit" class="btn btn-accent btn-lg"><i class="fa-solid fa-floppy-disk"></i> Salvar configurações</button>
        </div>
    </form>

</div>
<?php require_once __DIR__ . '/../base/footer.php'; ?>
<script>
function formatarMoeda(campo) {
    let v = campo.value.replace(/\D/g, '');
    v = (Number(v) / 100).toFixed(2);
    v = v.replace('.', ',');
    v = v.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    campo.value = v;
}

const metaMensalInput = document.getElementById('metaMensal');
const metaDiariaInput = document.getElementById('metaDiaria');
const diasMetaInput   = document.getElementById('diasMeta');

metaMensalInput?.addEventListener('input', function () {
    formatarMoeda(this);
    calcularMetaDiaria();
});

metaDiariaInput?.addEventListener('input', function () {
    formatarMoeda(this);
});

diasMetaInput?.addEventListener('input', calcularMetaDiaria);

function moedaParaNumero(valor) {
    if (!valor) return 0;
    valor = valor.replace(/\./g, '').replace(',', '.');
    return parseFloat(valor) || 0;
}

function numeroParaMoeda(valor) {
    return valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function calcularMetaDiaria() {
    const dias = parseInt(diasMetaInput.value, 10) || 0;
    const metaMensal = moedaParaNumero(metaMensalInput.value);
    if (dias > 0 && metaMensal > 0) {
        metaDiariaInput.value = numeroParaMoeda(metaMensal / dias);
    }
}

/* Mostrar/ocultar senha + indicador de força */
const senha = document.getElementById('senhaNova');
document.getElementById('btnOlho').addEventListener('click', function () {
    const mostrar = senha.type === 'password';
    senha.type = mostrar ? 'text' : 'password';
    this.querySelector('i').className = mostrar ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
});
senha.addEventListener('input', function () {
    const v = this.value; let p = 0;
    if (v.length >= 8) p++; if (/[A-Z]/.test(v) && /[a-z]/.test(v)) p++; if (/\d/.test(v)) p++; if (/[^A-Za-z0-9]/.test(v)) p++;
    const box = document.getElementById('forca');
    const txt = ['Use letras, números e símbolos para uma senha forte.', 'Senha fraca', 'Senha razoável', 'Senha boa', 'Senha forte'];
    box.dataset.nivel = v ? p : '';
    box.querySelector('small').textContent = v ? txt[p] || txt[1] : txt[0];
});
</script>
</body>
</html>
