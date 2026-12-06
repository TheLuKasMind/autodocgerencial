<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])){
    header("Location: Login");
    exit;
}

if (!isset($_SESSION['AdminGeral']) || $_SESSION['AdminGeral'] != 1) {
    header("Location: Login");
    exit;
}
/* ================= FILTROS ================= */

$busca = $_GET['busca'] ?? '';
$statusFiltro = $_GET['status'] ?? '';
$planoFiltro = $_GET['plano'] ?? '';

$where = " WHERE 1=1 ";
$params = [];

if ($busca) {
    $where .= " AND (e.Nome LIKE ? OR e.Documento LIKE ? OR e.Email LIKE ?) ";
    $params[] = "%$busca%";
    $params[] = "%$busca%";
    $params[] = "%$busca%";
}

if ($statusFiltro) {
    $where .= " AND e.Status = ? ";
    $params[] = $statusFiltro;
}

if ($planoFiltro) {
    $where .= " AND e.Plano = ? ";
    $params[] = $planoFiltro;
}


/* ================= PLANOS ================= */
$planosLista = ExSqlNET("
    SELECT id, Nome
    FROM planos
    WHERE Status = 1
    ORDER BY Valor ASC
");

/* ================= AÇÕES ================= */
function salvarAsaasApiKey($apiKey)
{
    ExSqlNET("
        UPDATE config
        SET AsaasApiKey = ?
    ", null, [$apiKey]);
}

function obterAsaasApiKey()
{
    $config = ExSqlNET("
        SELECT AsaasApiKey
        FROM config
        LIMIT 1
    ");

    return $config[0]['AsaasApiKey'] ?? '';
}

$asaasApiKey = obterAsaasApiKey();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = $_POST['id'] ?? 0;
    $acao = $_POST['acao'] ?? '';
    $email = $_POST['email'] ?? '';

    if ($acao == 'aprovar') {

        $empresa = ExSqlNET(
            "SELECT Status FROM empresa WHERE id = ? LIMIT 1",
            null,
            [$id]
        );

        if (!empty($empresa) && $empresa[0]['Status'] != 'ATIVA') {

            ExSqlNET("
                UPDATE empresa 
                SET Status = 'ATIVA',
                    ValidadePlano = DATE_ADD(NOW(), INTERVAL 30 DAY)
                WHERE id = ?
            ", null, [$id]);

            ExSqlNET("
                UPDATE user 
                SET Inativo = 0
                WHERE idEmpresa = ?
            ", null, [$id]);

            enviaEmailCadastroAprovado($email);

            $_SESSION['mensagem_sucesso'] = "Empresa aprovada com sucesso.";
        }
    }

    if ($acao == 'salvar') {

        ExSqlNET("
            UPDATE empresa 
            SET Plano = ?, Status = ?, ValidadePlano = ?, LimiteUsuarios = ?
            WHERE id = ?
        ", null, [
            $_POST['Plano'],
            $_POST['Status'],
            $_POST['ValidadePlano'],
            $_POST['LimiteUsuarios'],
            $id
        ]);

        $_SESSION['mensagem_sucesso'] = "Dados atualizados com sucesso.";
    }

    if ($acao == 'excluir_empresa') {

        ExcluirEmpresa($id);

        $_SESSION['mensagem_sucesso'] =
            "Empresa excluída com sucesso.";

        header("Location: Gerencial");
        exit;
    }

    if ($acao == 'salvar_asaas') {

        $apiKey = trim($_POST['AsaasApiKey'] ?? '');

        salvarAsaasApiKey($apiKey);

        $_SESSION['mensagem_sucesso'] = "API Key do Asaas salva com sucesso.";

        header("Location: Gerencial");
        exit;
    }
}

/* ================= LISTA ================= */

$empresas = ExSqlNET("
    SELECT e.*,
    p.Nome AS NomePlano,
    (SELECT COUNT(*) FROM user u WHERE u.idEmpresa = e.id) AS TotalUsuarios
    FROM empresa e
    LEFT JOIN planos p ON p.id = e.Plano
    $where
    ORDER BY e.id DESC
", null, $params);

/* ================= MÉTRICAS ================= */

$totalAtivas = 0;
$totalPendentes = 0;
$totalVencidas = 0;

foreach ($empresas as $e) {

    if ($e['Status'] == 'ATIVA') $totalAtivas++;
    if ($e['Status'] == 'PENDENTE') $totalPendentes++;

    if (!empty($e['ValidadePlano']) && strtotime($e['ValidadePlano']) < time()) {
        $totalVencidas++;
    }
}

$metricasEmpresa = [

    [
        'titulo' => 'Produtos',
        'sql' => "SELECT COUNT(*) AS Total FROM servprod WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],

    [
        'titulo' => 'Clientes',
        'sql' => "SELECT COUNT(*) AS Total FROM forcli WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],

    [
        'titulo' => 'Pedidos',
        'sql' => "SELECT COUNT(*) AS Total FROM movimento WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],

    [
        'titulo' => 'Multas',
        'sql' => "SELECT COUNT(*) AS Total FROM multa WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],

    [
        'titulo' => 'Arquivos',
        'sql' => "SELECT COUNT(*) AS Total FROM arquivos WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],
    
    [
        'titulo' => 'Cadastros de Despesas',
        'sql' => "SELECT COUNT(*) AS Total FROM tipodespesa WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],

    [
        'titulo' => 'Lançamentos de Conta Corrente',
        'sql' => "SELECT COUNT(*) AS Total FROM movimentocc WHERE idEmpresa = ?",
        'campo' => 'Total'
    ],

    [
        'titulo' => 'Usuários Ativos',
        'sql' => "SELECT COUNT(*) AS Total FROM user WHERE idEmpresa = ? AND Inativo = 0",
        'campo' => 'Total'
    ]

];


foreach ($empresas as &$empresa) {

    $empresa['metricas'] = [];

    foreach ($metricasEmpresa as $metrica){

        $resultado = ExSqlNET(
            $metrica['sql'],
            null,
            [$empresa['id']]
        );

        $valor = 0;

        if (!empty($resultado)){
            $valor = $resultado[0][$metrica['campo']] ?? 0;
        }

        $empresa['metricas'][] = [
            'titulo' => $metrica['titulo'],
            'valor' => $valor
        ];
    }
}


?>
<?php
$totalEmpresas = count($empresas);
$hg = function ($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); };
$fmtData = function ($d) { return (!empty($d) && strtotime($d)) ? date('d/m/Y', strtotime($d)) : '—'; };
$listaBusca = [];
foreach ($empresas as $e) {
    $listaBusca[] = [
        'id' => (int)$e['id'], 'Nome' => (string)($e['Nome'] ?? ''), 'Documento' => (string)($e['Documento'] ?? ''),
        'Email' => (string)($e['Email'] ?? ''), 'Status' => (string)($e['Status'] ?? ''), 'Plano' => (string)($e['NomePlano'] ?? ''),
    ];
}
$pageTitle = 'Painel Gerencial'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmGerencial.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmGerencial.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content ger-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Painel Gerencial</h1>
            <p>Controle das empresas clientes, planos, validade e aprovações do AutoDoc.</p>
        </div>
        <div class="page-header-actions">
            <button type="button" class="btn btn-outline" onclick="localizarEmpresa()">
                <i class="fa-solid fa-magnifying-glass"></i> Localizar empresa
            </button>
            <a href="Planos" class="btn btn-accent"><i class="fa-solid fa-layer-group"></i> Planos</a>
        </div>
    </div>

    <?php if (isset($_SESSION['mensagem_sucesso'])): ?>
        <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= $hg($_SESSION['mensagem_sucesso']) ?></div>
        <?php unset($_SESSION['mensagem_sucesso']); ?>
    <?php endif; ?>

    <!-- KPIs -->
    <div class="ger-kpis">
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-building"></i></div>
            <div><div class="kpi-label">Empresas</div><div class="kpi-value"><?= $totalEmpresas ?></div><div class="kpi-sub">no filtro atual</div></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-circle-check"></i></div>
            <div><div class="kpi-label">Ativas</div><div class="kpi-value"><?= $totalAtivas ?></div><div class="kpi-sub">operando normalmente</div></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-hourglass-half"></i></div>
            <div><div class="kpi-label">Pendentes</div><div class="kpi-value"><?= $totalPendentes ?></div><div class="kpi-sub">aguardando aprovação</div></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon red"><i class="fa-solid fa-calendar-xmark"></i></div>
            <div><div class="kpi-label">Planos vencidos</div><div class="kpi-value"><?= $totalVencidas ?></div><div class="kpi-sub">validade expirada</div></div>
        </div>
    </div>

    <!-- FILTROS -->
    <form method="get" class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-filter"></i></div>
            <div><h3>Filtrar empresas</h3><p>Busque por nome, documento ou e-mail e refine por status e plano.</p></div>
            <?php if ($busca || $statusFiltro || $planoFiltro): ?>
                <div class="sc-actions"><a href="Gerencial" class="btn btn-outline btn-sm"><i class="fa-solid fa-xmark"></i> Limpar filtros</a></div>
            <?php endif; ?>
        </div>
        <div class="section-card-body">
            <div class="form-grid">
                <div class="form-group col-6">
                    <label class="form-label" for="fBusca">Buscar empresa</label>
                    <input type="text" class="form-control" id="fBusca" name="busca" placeholder="Nome, documento ou e-mail" value="<?= $hg($busca) ?>">
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="fStatus">Status</label>
                    <select class="form-control" id="fStatus" name="status">
                        <option value="">Todos</option>
                        <option value="ATIVA"    <?= $statusFiltro == 'ATIVA'    ? 'selected' : '' ?>>Ativa</option>
                        <option value="PENDENTE" <?= $statusFiltro == 'PENDENTE' ? 'selected' : '' ?>>Pendente</option>
                        <option value="INATIVA"  <?= $statusFiltro == 'INATIVA'  ? 'selected' : '' ?>>Inativa</option>
                    </select>
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="fPlano">Plano</label>
                    <select class="form-control" id="fPlano" name="plano">
                        <option value="">Todos os planos</option>
                        <?php foreach ($planosLista as $pl): ?>
                            <option value="<?= $hg($pl['id']) ?>" <?= $planoFiltro == $pl['id'] ? 'selected' : '' ?>><?= $hg($pl['Nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-2 ger-filter-btn">
                    <button class="btn btn-accent w-full" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Pesquisar</button>
                </div>
            </div>
        </div>
    </form>

    <!-- EMPRESAS -->
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-city"></i></div>
            <div><h3>Empresas cadastradas</h3><p><?= $totalEmpresas ?> <?= $totalEmpresas === 1 ? 'empresa encontrada' : 'empresas encontradas' ?></p></div>
        </div>
        <?php if (!$empresas): ?>
            <div class="empty-state"><i class="fa-solid fa-building-circle-xmark"></i><h3>Nenhuma empresa encontrada</h3><p>Ajuste os filtros para ver outros resultados.</p></div>
        <?php else: ?>
        <div class="table-scroll">
        <table class="data-table ger-table">
            <thead>
                <tr>
                    <th>Empresa</th>
                    <th>Plano</th>
                    <th>Status</th>
                    <th>Validade</th>
                    <th class="text-center">Usuários</th>
                    <th class="text-right">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($empresas as $emp):
                    $statusClass = 'badge-warning';
                    if ($emp['Status'] == 'ATIVA')   $statusClass = 'badge-success';
                    if ($emp['Status'] == 'INATIVA') $statusClass = 'badge-muted';
                    $vencido = (!empty($emp['ValidadePlano']) && strtotime($emp['ValidadePlano']) < time());
                    $inicial = mb_strtoupper(mb_substr(trim((string)$emp['Nome']) ?: '?', 0, 1, 'UTF-8'), 'UTF-8');
                ?>
                <tr id="emp-<?= (int)$emp['id'] ?>">
                    <td>
                        <div class="ger-emp">
                            <div class="ger-avatar"><?= $hg($inicial) ?></div>
                            <div class="ger-emp-info">
                                <strong><?= $hg($emp['Nome']) ?> <span class="ger-id">#<?= (int)$emp['id'] ?></span></strong>
                                <div class="ger-emp-meta">
                                    <?php if (!empty($emp['Documento'])): ?><span><i class="fa-regular fa-id-card"></i> <?= $hg($emp['Documento']) ?></span><?php endif; ?>
                                    <?php if (!empty($emp['Email'])): ?><span><i class="fa-regular fa-envelope"></i> <?= $hg($emp['Email']) ?></span><?php endif; ?>
                                    <?php if (!empty($emp['Telefone'])): ?><span><i class="fa-solid fa-phone"></i> <?= $hg($emp['Telefone']) ?></span><?php endif; ?>
                                    <?php if (!empty($emp['Cidade'])): ?><span><i class="fa-solid fa-location-dot"></i> <?= $hg($emp['Cidade']) ?><?= !empty($emp['UF']) ? ' - ' . $hg($emp['UF']) : '' ?></span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td><?= !empty($emp['NomePlano']) ? '<span class="badge badge-accent">' . $hg($emp['NomePlano']) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                    <td><span class="badge <?= $statusClass ?>"><?= $hg($emp['Status']) ?></span></td>
                    <td class="ger-nowrap">
                        <?= $fmtData($emp['ValidadePlano']) ?>
                        <?php if ($vencido): ?><span class="badge badge-danger">Vencido</span><?php endif; ?>
                    </td>
                    <td class="text-center"><?= (int)$emp['TotalUsuarios'] ?><?= !empty($emp['LimiteUsuarios']) ? ' <span class="text-muted">/ ' . (int)$emp['LimiteUsuarios'] . '</span>' : '' ?></td>
                    <td>
                        <div class="ger-actions">
                            <?php if ($emp['Status'] != 'ATIVA'): ?>
                                <form method="post" class="ger-inline" id="formAprovar<?= (int)$emp['id'] ?>">
                                    <input type="hidden" name="id"    value="<?= (int)$emp['id'] ?>">
                                    <input type="hidden" name="email" value="<?= $hg($emp['Email']) ?>">
                                    <input type="hidden" name="acao"  value="aprovar">
                                    <button type="button" class="btn btn-success btn-sm" onclick='confirmarAprovacao(<?= (int)$emp['id'] ?>, <?= json_encode((string)$emp['Nome'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                        <i class="fa-solid fa-check"></i> Aprovar
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="ger-operando"><i class="fa-solid fa-circle"></i> Operando</span>
                            <?php endif; ?>
                            <button type="button" class="btn-row" title="Gerenciar plano e status"
                                onclick='abrirModal(<?= (int)$emp['id'] ?>, <?= json_encode((string)$emp['Plano'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$emp['Status'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode(substr((string)$emp['ValidadePlano'], 0, 10), JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$emp['LimiteUsuarios'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode((string)$emp['Nome'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                <i class="fa-solid fa-gear"></i>
                            </button>
                            <button type="button" class="btn-row" title="Estatísticas"
                                onclick='abrirModalMetricas(<?= json_encode($emp["metricas"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>, <?= json_encode((string)$emp["Nome"], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                <i class="fa-solid fa-chart-column"></i>
                            </button>
                            <button type="button" class="btn-row danger" title="Excluir empresa"
                                onclick='confirmarExclusaoEmpresa(<?= (int)$emp['id'] ?>, <?= json_encode((string)$emp['Nome'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                <i class="fa-solid fa-trash-can"></i>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>

    <!-- FORM EXCLUSÃO (fora da tabela) -->
    <form id="formExcluirEmpresa" method="post" style="display:none;">
        <input type="hidden" name="id"   id="idExcluirEmpresa">
        <input type="hidden" name="acao" value="excluir_empresa">
    </form>

    <!-- CONFIG ASAAS -->
    <form method="post" class="section-card">
        <input type="hidden" name="acao" value="salvar_asaas">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-key"></i></div>
            <div><h3>Integração de pagamentos (Asaas)</h3><p>Chave de API usada para gerar cobranças PIX dos planos.</p></div>
            <div class="sc-actions">
                <?= $asaasApiKey !== '' ? '<span class="badge badge-success"><i class="fa-solid fa-plug-circle-check"></i> Configurada</span>' : '<span class="badge badge-warning">Não configurada</span>' ?>
            </div>
        </div>
        <div class="section-card-body">
            <div class="form-group mb-0">
                <label class="form-label" for="AsaasApiKey">API Key Asaas</label>
                <div class="ger-key">
                    <input type="password" class="form-control" id="AsaasApiKey" name="AsaasApiKey"
                        value="<?= $hg($asaasApiKey) ?>" placeholder="$aact_..." autocomplete="off">
                    <button type="button" class="btn btn-outline" onclick="toggleKey(this)" title="Mostrar/ocultar"><i class="fa-regular fa-eye"></i></button>
                </div>
            </div>
        </div>
        <div class="section-card-footer">
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar API Key</button>
        </div>
    </form>

</div><!-- .page-content -->

<!-- MODAL GERENCIAR -->
<div id="modal" class="modal-backdrop">
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="fecharModal()" aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-solid fa-sliders"></i></div>
            <div><div class="modal-title">Gerenciar empresa</div><div class="modal-subtitle" id="mNomeEmpresa"></div></div>
        </div>
        <form method="post">
            <input type="hidden" name="id"   id="mId">
            <input type="hidden" name="acao" value="salvar">
            <div class="form-grid">
                <div class="form-group col-6">
                    <label class="form-label" for="mPlano">Plano</label>
                    <select class="form-control" name="Plano" id="mPlano">
                        <?php foreach ($planosLista as $pl): ?>
                            <option value="<?= $hg($pl['id']) ?>"><?= $hg($pl['Nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group col-6">
                    <label class="form-label" for="mStatus">Status</label>
                    <select class="form-control" name="Status" id="mStatus">
                        <option value="ATIVA">ATIVA</option>
                        <option value="PENDENTE">PENDENTE</option>
                        <option value="INATIVA">INATIVA</option>
                    </select>
                </div>
                <div class="form-group col-6">
                    <label class="form-label" for="mValidade">Validade do plano</label>
                    <input type="date" class="form-control" name="ValidadePlano" id="mValidade">
                </div>
                <div class="form-group col-6">
                    <label class="form-label" for="mLimiteUsuarios">Limite de usuários</label>
                    <input type="number" min="0" class="form-control" name="LimiteUsuarios" id="mLimiteUsuarios">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="fecharModal()">Cancelar</button>
                <button class="btn btn-accent" type="submit"><i class="fa-solid fa-floppy-disk"></i> Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL MÉTRICAS -->
<div id="modalMetricas" class="modal-backdrop">
    <div class="modal-box modal-lg">
        <button type="button" class="modal-close" onclick="fecharModalMetricas()" aria-label="Fechar"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-solid fa-chart-column"></i></div>
            <div><div class="modal-title">Estatísticas da empresa</div><div class="modal-subtitle" id="nomeEmpresaModal"></div></div>
        </div>
        <div id="metricasContainer" class="ger-metricas"></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="fecharModalMetricas()">Fechar</button>
        </div>
    </div>
</div>

<script>
    const EMPRESAS_BUSCA = <?= json_encode($listaBusca, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    const ICONES_METRICA = {
        'Produtos': 'fa-box', 'Clientes': 'fa-users', 'Pedidos': 'fa-file-invoice', 'Multas': 'fa-triangle-exclamation',
        'Arquivos': 'fa-folder-open', 'Cadastros de Despesas': 'fa-tags', 'Lançamentos de Conta Corrente': 'fa-building-columns',
        'Usuários Ativos': 'fa-user-check'
    };

    function abrirModal(id, plano, status, validade, limiteUsuarios, nome) {
        document.getElementById('mId').value = id;
        document.getElementById('mPlano').value = plano;
        document.getElementById('mStatus').value = status;
        document.getElementById('mValidade').value = validade;
        document.getElementById('mLimiteUsuarios').value = limiteUsuarios;
        document.getElementById('mNomeEmpresa').textContent = nome || '';
        AdModal.open('modal');
    }
    function fecharModal() { AdModal.close('modal'); }

    function abrirModalMetricas(metricas, nomeEmpresa) {
        document.getElementById('nomeEmpresaModal').textContent = nomeEmpresa;
        let html = '';
        metricas.forEach(function (item) {
            const ic = ICONES_METRICA[item.titulo] || 'fa-chart-simple';
            html += '<div class="ger-metrica"><div class="ger-metrica-ic"><i class="fa-solid ' + ic + '"></i></div>' +
                    '<div><span>' + AdSearch.esc(item.titulo) + '</span><strong>' + AdSearch.esc(Number(item.valor).toLocaleString('pt-BR')) + '</strong></div></div>';
        });
        document.getElementById('metricasContainer').innerHTML = html;
        AdModal.open('modalMetricas');
    }
    function fecharModalMetricas() { AdModal.close('modalMetricas'); }

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        fecharModal(); fecharModalMetricas();
    });
    ['modal', 'modalMetricas'].forEach(function (id) {
        document.getElementById(id).addEventListener('mousedown', function (e) { if (e.target === this) AdModal.close(id); });
    });

    function confirmarAprovacao(id, nome) {
        AdConfirm.open({
            title: 'Aprovar empresa?', variant: 'accent', icon: 'fa-building-circle-check',
            message: 'A empresa será ativada por 30 dias, os usuários liberados e um e-mail de aprovação será enviado.',
            details: [['Empresa', nome]], confirmText: 'Aprovar',
            onConfirm: function () { document.getElementById('formAprovar' + id).submit(); }
        });
    }

    function confirmarExclusaoEmpresa(id, nome) {
        AdConfirm.open({
            title: 'Excluir empresa?',
            message: 'Todos os dados desta empresa serão removidos do sistema.',
            details: [['Empresa', nome || ('#' + id)]], confirmText: 'Continuar',
            onConfirm: function () {
                setTimeout(function () {
                    AdConfirm.open({
                        title: 'Tem certeza absoluta?', icon: 'fa-skull-crossbones',
                        message: 'ESSA AÇÃO NÃO PODE SER DESFEITA. A empresa e todos os seus dados serão excluídos permanentemente.',
                        confirmText: 'Excluir definitivamente',
                        onConfirm: function () {
                            document.getElementById('idExcluirEmpresa').value = id;
                            document.getElementById('formExcluirEmpresa').submit();
                        }
                    });
                }, 60);
            }
        });
    }

    function localizarEmpresa() {
        AdSearch.open({
            title: 'Localizar empresa', icon: 'fa-building', placeholder: 'Nome, documento ou e-mail...',
            items: EMPRESAS_BUSCA,
            columns: [
                { key: 'Nome', label: 'Empresa', main: true },
                { key: 'Documento', label: 'Documento', width: '160px' },
                { key: 'Plano', label: 'Plano', width: '130px' },
                { key: 'Status', label: 'Status', width: '100px' }
            ],
            searchKeys: ['Nome', 'Documento', 'Email'],
            onSelect: function (item) {
                const tr = document.getElementById('emp-' + item.id);
                if (!tr) return;
                tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
                tr.classList.remove('ger-flash'); void tr.offsetWidth; tr.classList.add('ger-flash');
            }
        });
    }

    function toggleKey(btn) {
        const inp = document.getElementById('AsaasApiKey');
        const show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        btn.querySelector('i').className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
    }
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
