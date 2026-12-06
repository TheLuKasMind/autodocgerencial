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


// Se entrou pelo navbar, limpa os filtros
if (isset($_GET['limparFiltros']) && $_GET['limparFiltros'] == 1) {
    unset($_SESSION['filtroMultas']);
}

// Verifica se algum filtro foi informado
$possuiFiltro = false;

$camposFiltro = [
    'status',
    'cliente',
    'serie',
    'placa',
    'orgao',
    'processo',
    'auto',
    'dataInicial',
    'dataFinal'
];

foreach ($camposFiltro as $campo) {
    if (isset($_GET[$campo]) && $_GET[$campo] != '') {
        $possuiFiltro = true;
        break;
    }
}

// Salva os filtros na sessão
if ($possuiFiltro) {
    $_SESSION['filtroMultas'] = $_GET;
}

// Recupera os filtros salvos
$filtros = $_SESSION['filtroMultas'] ?? [];


$idEmpresa = $_SESSION['idEmpresa'];

$clientes = ExSqlNET("
    SELECT id, Nome, Documento
    FROM forcli
    WHERE idEmpresa = ?
    AND Inativo = 0
    ORDER BY Nome
    LIMIT 50
", null, [$idEmpresa]);


$clientesEncontrados = [];

if (isset($_GET['buscar_clientes']) && $_GET['buscar_clientes'] == 1) {
    header('Content-Type: application/json');
    $termo = trim($_GET['q'] ?? '');
    $idEmpresa = $_SESSION['idEmpresa'];

    $sql = "SELECT Id, Nome, Documento 
            FROM forcli 
            WHERE idEmpresa = ? 
            AND Inativo = 0";
    
    $params = [$idEmpresa];

    if ($termo !== '') {
        $sql .= " AND (Nome LIKE ? OR Documento LIKE ?)";
        $params[] = "%$termo%";
        $params[] = "%$termo%";
    }

    $sql .= " ORDER BY Nome LIMIT 20";

    $clientesEncontrados = ExSqlNET($sql, null, $params);
    echo json_encode($clientesEncontrados ?: []);
    exit;
}

// $statusFiltro   = $_GET['status'] ?? '';
// $clienteFiltro  = $_GET['cliente'] ?? '';
// $serieFiltro    = $_GET['serie'] ?? '';
// $placaFiltro    = $_GET['placa'] ?? '';
// $orgaoFiltro    = $_GET['orgao'] ?? '';
// $processoFiltro = $_GET['processo'] ?? '';
// $autoFiltro     = $_GET['auto'] ?? '';
// $dataInicial    = $_GET['dataInicial'] ?? '';
// $dataFinal      = $_GET['dataFinal'] ?? '';

$statusFiltro   = $_GET['status'] ?? ($filtros['status'] ?? '');
$clienteFiltro  = $_GET['cliente'] ?? ($filtros['cliente'] ?? '');
$serieFiltro    = $_GET['serie'] ?? ($filtros['serie'] ?? '');
$placaFiltro    = $_GET['placa'] ?? ($filtros['placa'] ?? '');
$orgaoFiltro    = $_GET['orgao'] ?? ($filtros['orgao'] ?? '');
$processoFiltro = $_GET['processo'] ?? ($filtros['processo'] ?? '');
$autoFiltro     = $_GET['auto'] ?? ($filtros['auto'] ?? '');
$dataInicial    = $_GET['dataInicial'] ?? ($filtros['dataInicial'] ?? '');
$dataFinal      = $_GET['dataFinal'] ?? ($filtros['dataFinal'] ?? '');



$where = " WHERE m.idEmpresa = $idEmpresa ";

if ($statusFiltro !== '') {
    $where .= " AND m.StatusMulta = '$statusFiltro' ";
}

if ($clienteFiltro != '') {
    $where .= " AND m.Forcli = '$clienteFiltro' ";
}

if ($serieFiltro != '') {
    $where .= " AND m.SerieMulta LIKE '%$serieFiltro%' ";
}

if ($placaFiltro != '') {
    $where .= " AND m.PlacaVeiculo LIKE '%$placaFiltro%' ";
}

if ($orgaoFiltro != '') {
    $where .= " AND m.OrgaoFiscalizador LIKE '%$orgaoFiltro%' ";
}

if ($processoFiltro != '') {
    $where .= " AND m.CodigoProcesso LIKE '%$processoFiltro%' ";
}

if ($autoFiltro !== '') {
    $where .= " AND m.AutoSuspensiva = '$autoFiltro' ";
}

// SE NÃO VEIO FILTRO, USA DATA DE HOJE
if ($dataInicial == '' && $dataFinal == '') {
    $dataHoje = date('Y-m-d');
    $dataInicial = $dataHoje;
    $dataFinal = $dataHoje;
}

if ($dataInicial != '') {
    $where .= " AND CAST(m.DataCadastro AS DATE) >= '$dataInicial' ";
}

if ($dataFinal != '') {
    $where .= " AND CAST(m.DataCadastro AS DATE) <= '$dataFinal' ";
}

$listaMultas = ExSqlNET("
    SELECT 
        m.*,
        c.Nome AS ClienteNome,
        CASE m.StatusMulta
            WHEN 0 THEN 'Em Aberto'
            WHEN 1 THEN 'Defesa Enviada'
            WHEN 2 THEN 'Em Recurso'
            WHEN 3 THEN 'Deferida'
            WHEN 4 THEN 'Indeferida'
            WHEN 5 THEN 'Finalizada'
            WHEN 6 THEN 'Elaboração de defesa'
            WHEN 7 THEN 'Defesa Enviada'
            WHEN 8 THEN 'Elaboração de recurso'
            WHEN 9 THEN 'Recurso 1º instância enviado'
            WHEN 10 THEN 'Recurso 2º instância enviado'
            WHEN 11 THEN 'Suspenso'
        ELSE 'Não Definido'
        END AS StatusLiteral
    FROM multa m
    LEFT JOIN forcli c ON c.Id = m.Forcli
    $where
    ORDER BY m.Id DESC
");

$totalMultas = count($listaMultas);
$totalAuto = 0;

foreach ($listaMultas as $multa) {
    if (($multa['AutoSuspensiva'] ?? 0) == 1) {
        $totalAuto++;
    }
}


?>
<?php $pageTitle = 'Multas'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmMultaLista.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmMultaLista.css') ?: time() ?>">
<body>

<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Multas</h1>
            <p>Consulte, filtre e acompanhe as multas cadastradas.</p>
        </div>
        <div class="page-header-actions">
            <a href="Multa" class="btn btn-accent">
                <i class="fa-solid fa-plus"></i> Nova Multa
            </a>
        </div>
    </div>

    <?php
        $msgRetorno = "";
        $tipoMsg = "";
        if (isset($_SESSION['mensagem_sucesso'])) {
            $msgRetorno = $_SESSION['mensagem_sucesso'];
            $tipoMsg = "success";
            unset($_SESSION['mensagem_sucesso']);
        }
        if (isset($_SESSION['mensagem_erro'])) {
            $tipoMsg = "error";
            $msgRetorno = $_SESSION['mensagem_erro'];
            unset($_SESSION['mensagem_erro']);
        }
        if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?>">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'triangle-exclamation' ?>"></i>
        <?= htmlspecialchars($msgRetorno) ?>
    </div>
    <?php endif;
        if ($tipoMsg === 'success') { $_POST = []; }
    ?>

    <!-- =================== KPIs =================== -->
    <div class="multa-kpis">
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-file-invoice"></i></div>
            <div><div class="kpi-label">Total de Multas</div><div class="kpi-value"><?= (int)$totalMultas ?></div></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon red"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div><div class="kpi-label">Autossuspensivas</div><div class="kpi-value"><?= (int)$totalAuto ?></div></div>
        </div>
    </div>

    <!-- =================== FILTROS (sempre visíveis) =================== -->
    <form method="GET" id="formFiltro" class="filter-bar multa-filtros">
        <div class="form-group">
            <label class="form-label">Data Inicial</label>
            <input type="date" name="dataInicial" class="form-control" value="<?= htmlspecialchars($dataInicial) ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Data Final</label>
            <input type="date" name="dataFinal" class="form-control" value="<?= htmlspecialchars($dataFinal) ?>">
        </div>
        <div class="form-group mf-wide">
            <label class="form-label">Cliente</label>
            <input type="hidden" name="cliente" id="cliente_id" value="<?= htmlspecialchars($clienteFiltro) ?>">
            <div class="ad-lookup">
                <input type="text" id="cliente_nome" readonly placeholder="Clique para pesquisar..." onclick="abrirModal()"
                    value="<?php if ($clienteFiltro) { $c = ExSqlNET("SELECT Nome FROM forcli WHERE Id = ? AND idEmpresa = ?", null, [(int)$clienteFiltro, $idEmpresa]); echo htmlspecialchars($c[0]['Nome'] ?? ''); } ?>">
                <button type="button" title="Limpar" onclick="limparCliente()"><i class="fa-solid fa-xmark"></i></button>
                <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModal()"><i class="fa-solid fa-magnifying-glass"></i></button>
            </div>
        </div>
        <div class="form-group">
            <label class="form-label">Status</label>
            <select name="status" class="form-control">
                <option value="">Todos</option>
                <?php foreach ([0=>'Em Aberto',1=>'Defesa Enviada',2=>'Em Recurso',3=>'Deferida',4=>'Indeferida',5=>'Finalizada',6=>'Elaboração de defesa',7=>'Defesa Enviada',8=>'Elaboração de recurso',9=>'Recurso 1º instância enviado',10=>'Recurso 2º instância enviado',11=>'Suspenso'] as $k => $n): ?>
                    <option value="<?= $k ?>" <?= ((string)$statusFiltro === (string)$k) ? 'selected' : '' ?>><?= $n ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Órgão Fiscalizador</label>
            <select name="orgao" class="form-control">
                <option value="">Todos</option>
                <?php foreach (['Brigada Militar','PRF','DETRAN','DNIT','EPTC','Prefeitura','DAER','Outros'] as $o): ?>
                    <option value="<?= $o ?>" <?= ($orgaoFiltro === $o) ? 'selected' : '' ?>><?= $o ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Série</label>
            <input type="text" name="serie" class="form-control" placeholder="Série da multa" value="<?= htmlspecialchars($serieFiltro) ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Placa</label>
            <input type="text" name="placa" class="form-control" placeholder="AAA0A00" style="text-transform:uppercase" value="<?= htmlspecialchars($placaFiltro) ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Nº Processo</label>
            <input type="text" name="processo" class="form-control" placeholder="Processo" value="<?= htmlspecialchars($processoFiltro) ?>">
        </div>
        <div class="form-group">
            <label class="form-label">Autossuspensiva</label>
            <select name="auto" class="form-control">
                <option value="">Todos</option>
                <option value="1" <?= ($autoFiltro === '1') ? 'selected' : '' ?>>Sim</option>
                <option value="0" <?= ($autoFiltro === '0') ? 'selected' : '' ?>>Não</option>
            </select>
        </div>
        <div class="mf-actions">
            <a href="Multas?limparFiltros=1" class="btn btn-outline" title="Limpar filtros"><i class="fa-solid fa-eraser"></i> Limpar</a>
            <button type="button" class="btn btn-outline" onclick="imprimirLista()"><i class="fa-solid fa-print"></i> Imprimir</button>
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-magnifying-glass"></i> Consultar</button>
        </div>
    </form>

    <!-- =================== TABELA =================== -->
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-list-ul"></i></div>
            <div><h3>Multas cadastradas</h3><p><?= count($listaMultas) ?> registro(s) encontrado(s)</p></div>
        </div>
        <div class="table-scroll">
            <table class="data-table multa-table">
                <thead>
                    <tr>
                        <th>Data</th><th>Cliente</th><th>Série</th><th>Processo</th><th>Placa</th><th>Órgão</th>
                        <th>Prazo Defesa</th><th style="text-align:center;">Autossusp.</th><th style="text-align:center;">Status</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (count($listaMultas) > 0): ?>
                    <?php foreach ($listaMultas as $m):
                        $sStatus = (int)$m['StatusMulta'];
                        if ($sStatus === 0 || in_array($sStatus, [9, 10])) $bClass = 'badge-warning';
                        elseif ($sStatus === 3) $bClass = 'badge-success';
                        elseif (in_array($sStatus, [4, 11])) $bClass = 'badge-danger';
                        elseif ($sStatus === 5) $bClass = 'badge-muted';
                        else $bClass = 'badge-primary';
                        $prazoCls = '';
                        if (!empty($m['PrazoDefesa']) && !in_array($sStatus, [3, 4, 5])) {
                            $dias = (int)floor((strtotime(date('Y-m-d', strtotime($m['PrazoDefesa']))) - strtotime(date('Y-m-d'))) / 86400);
                            $prazoCls = $dias < 0 ? 'prazo-vencido' : ($dias <= 7 ? 'prazo-urgente' : '');
                        }
                    ?>
                        <tr onclick="window.location.href='Multa?id=<?= (int)$m['id'] ?>'" style="cursor:pointer;">
                            <td><?= date('d/m/Y', strtotime($m['DataCadastro'])) ?></td>
                            <td class="mt-cliente"><?= htmlspecialchars($m['ClienteNome'] ?? '') ?></td>
                            <td><?= htmlspecialchars($m['SerieMulta'] ?? '') ?></td>
                            <td><?= htmlspecialchars($m['CodigoProcesso'] ?? '') ?></td>
                            <td><?php if (!empty($m['PlacaVeiculo'])): ?><span class="placa-tag"><?= htmlspecialchars($m['PlacaVeiculo']) ?></span><?php endif; ?></td>
                            <td><?= htmlspecialchars($m['OrgaoFiscalizador'] ?? '') ?></td>
                            <td class="<?= $prazoCls ?>"><?= !empty($m['PrazoDefesa']) ? date('d/m/Y', strtotime($m['PrazoDefesa'])) : '—' ?></td>
                            <td style="text-align:center;">
                                <?= $m['AutoSuspensiva'] == 1 ? '<span class="badge badge-danger">SIM</span>' : '<span class="badge badge-muted">NÃO</span>' ?>
                            </td>
                            <td style="text-align:center;"><span class="badge <?= $bClass ?>"><?= htmlspecialchars($m['StatusLiteral'] ?? '') ?></span></td>
                            <td style="text-align:right;"><a class="btn-row" href="Multa?id=<?= (int)$m['id'] ?>" title="Abrir"><i class="fa-solid fa-pen"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="10" class="multa-vazio"><i class="fa-regular fa-folder-open"></i>Nenhuma multa encontrada.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function abrirModal() {
    AdSearch.open({
        title: 'Selecionar Cliente',
        subtitle: 'Pesquise por nome ou CPF/CNPJ',
        icon: 'fa-user',
        placeholder: 'Buscar cliente...',
        source: async (termo) => {
            const r = await fetch('?buscar_clientes=1&q=' + encodeURIComponent(termo || ''));
            return r.ok ? r.json() : [];
        },
        columns: [
            { key: 'Nome', label: 'Nome', main: true },
            { key: 'Documento', label: 'CPF/CNPJ', width: '170px' }
        ],
        onSelect: (c) => {
            document.getElementById('cliente_id').value = c.Id;
            document.getElementById('cliente_nome').value = c.Nome || '';
        },
        allowClear: true,
        onClear: limparCliente
    });
}
function limparCliente() {
    document.getElementById('cliente_id').value = '';
    document.getElementById('cliente_nome').value = '';
}
function imprimirLista() {
    const url = new URLSearchParams(new FormData(document.getElementById('formFiltro'))).toString();
    window.open('Multas/ImprimirLista?' + url, '_blank');
}
</script>
<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
