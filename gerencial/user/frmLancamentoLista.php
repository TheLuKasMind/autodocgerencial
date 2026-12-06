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

$idEmpresa = $_SESSION['idEmpresa'];

$buscaModal = $_GET['buscaModal'] ?? null;

// $clientes = ExSqlNET("
//     SELECT id, Nome, Documento
//     FROM forcli
//     WHERE idEmpresa = ?
//     AND Inativo = 0
//     ORDER BY Nome
// ", null, [$_SESSION['idEmpresa']]);

if (isset($_GET['buscar_clientes']) && $_GET['buscar_clientes'] == 1) {
    header('Content-Type: application/json');
    $termo = trim($_GET['q'] ?? '');
    $idEmpresa = $_SESSION['idEmpresa'];

    $sql = "SELECT id, Nome, Documento 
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


// Se veio pelo navbar, limpa todos os filtros
if (isset($_GET['limparFiltros']) && $_GET['limparFiltros'] == 1) {
    unset($_SESSION['filtroPedidos']);

}

// Se o usuário realizou uma pesquisa, salva os filtros na sessão
$getSemUrl = $_GET;
unset($getSemUrl['url']);

if (!empty($getSemUrl)) {
    $_SESSION['filtroPedidos'] = $_GET;
}

// Recupera os filtros salvos, caso existam
$filtros = $_SESSION['filtroPedidos'] ?? [];


// Pesquisou os filtros?
$camposFiltro = [
    'status',
    'cliente',
    'repasse',
    'dataInicial',
    'dataFinal',
    'CondPgto',
    'statusProcesso',
    'pedido',
    'placa'
];

$pesquisouFiltros = false;

foreach ($camposFiltro as $campo) {
    if (isset($_GET[$campo])) {
        $pesquisouFiltros = true;
        break;
    }
}

// Salva somente se realmente for uma pesquisa.
if ($pesquisouFiltros) {
    $_SESSION['filtroPedidos'] = [];

    foreach ($camposFiltro as $campo) {
        $_SESSION['filtroPedidos'][$campo] = $_GET[$campo] ?? '';
    }
}

$filtros = $_SESSION['filtroPedidos'] ?? [];







// $statusFiltro  = $_GET['status'] ?? '';
// $clienteFiltro = $_GET['cliente'] ?? '';
// $repasseFiltro = $_GET['repasse'] ?? '';
$statusFiltro  = $_GET['status'] ?? ($filtros['status'] ?? '');
$clienteFiltro = $_GET['cliente'] ?? ($filtros['cliente'] ?? '');
$repasseFiltro = $_GET['repasse'] ?? ($filtros['repasse'] ?? '');

$dataHoje = date('Y-m-d');

// $dataInicial = $_GET['dataInicial'] ?? $dataHoje;
// $dataFinal = $_GET['dataFinal'] ?? $dataHoje;

// $condicaoFiltro = $_GET['CondPgto'] ?? '';

// $statusProcessoFiltro  = $_GET['statusProcesso'] ?? '';

$dataInicial = $_GET['dataInicial'] ?? ($filtros['dataInicial'] ?? $dataHoje);
$dataFinal = $_GET['dataFinal'] ?? ($filtros['dataFinal'] ?? $dataHoje);

$condicaoFiltro = $_GET['CondPgto'] ?? ($filtros['CondPgto'] ?? '');

$statusProcessoFiltro = $_GET['statusProcesso'] ?? ($filtros['statusProcesso'] ?? '');

$pedidoFiltro = $_GET['pedido'] ?? ($filtros['pedido'] ?? '');

$placaFiltro = trim($_GET['placa'] ?? ($filtros['placa'] ?? ''));


$where = "WHERE p.idEmpresa = ". $idEmpresa;

if ($statusFiltro !== '' && $statusFiltro !== null) {
    if ($statusFiltro ==  0){
        $where .= " AND p.Status in ( 0, 3) ";
    }else{
        $where .= " AND p.Status = '$statusFiltro'";    
    }
}

if ($statusProcessoFiltro  !== '' && $statusProcessoFiltro  !== null && $statusProcessoFiltro  !== '0') {
    $where .= " AND p.StatusProcesso = '$statusProcessoFiltro '";    
}


if ($clienteFiltro != '') {
    // $where .= " AND p.Forcli = '$clienteFiltro'";
    if ($clienteFiltro > 0 ){
        $where .= " AND ( p.Forcli = '$clienteFiltro' OR p.ForcliRepasse = '$clienteFiltro' )";
    }
}

if ($dataInicial != '') {
    $where .= " AND CAST(p.Data AS DATE) >= '$dataInicial'";
}

if ($dataFinal != '') {
    $where .= " AND CAST(p.Data AS DATE) <= '$dataFinal'";
}
if ($condicaoFiltro != '') {
    $where .= " AND p.CondPgto = '$condicaoFiltro'";
}

if ($repasseFiltro !== '') {
    if ($repasseFiltro > 0){
        if ($repasseFiltro == 0) {
            $where .= " AND (p.ForcliRepasse = 0 OR p.ForcliRepasse IS NULL)";
        } else {
            $where .= " AND p.ForcliRepasse = '$repasseFiltro'";
        }
    }
}

// $pedidoFiltro = $_GET['pedido'] ?? '';

if (!empty($pedidoFiltro)) {

    $pedidos = explode(',', $pedidoFiltro);

    $pedidos = array_map(function ($v) {
        return (int) trim($v);
    }, $pedidos);

    $pedidos = array_filter($pedidos);

    if (!empty($pedidos)) {
        $lista = implode(',', $pedidos);
        $where .= " AND p.Id IN ($lista)";
    }
}

// $placaFiltro = trim($_GET['placa'] ?? '');

if ($placaFiltro !== '') {
    $placaFiltro = addslashes($placaFiltro);
    $where .= " AND p.PlacaVeiculo = '$placaFiltro'";
}

$listaPedidos = ExSqlNET("SELECT 
    p.*,
    c.Nome AS ClienteNome,
    COALESCE(r.Nome,'') AS ClienteRepasseNome,
    CASE p.Status
        WHEN 1 THEN 'Pago'
        WHEN 2 THEN 'Orçamento'
        WHEN 0 THEN 'Em Aberto'
        WHEN 3 THEN 'Débito'
        WHEN 4 THEN 'Débito Pago'
    END AS StatusLiteral,
    CONCAT(p.ModeloVeiculo,' • ',p.CorVeiculo,' - ', p.PlacaVeiculo) As Veiculo,
    COALESCE(
        (SELECT SUM(TotalItem) 
        FROM movimentoitem 
        WHERE ControleMovimento = p.id),
        0
    ) AS Valor,
    (
    SELECT 
        CASE 
            WHEN COUNT(*) > 1 
                THEN CONCAT(MIN(Descricao), ' & outros...')
            ELSE MIN(Descricao)
        END
    FROM movimentoitem
    WHERE ControleMovimento = p.id
    ) AS Itens,
    CASE p.CondPgto 
        WHEN 1 THEN 'À Vista / Dinheiro'
        WHEN 2 THEN 'Pix'
        WHEN 3 THEN 'Cartão de Crédito'
        WHEN 4 THEN 'Cartão de Débito'
        WHEN 5 THEN 'Cheque'
        WHEN 6 THEN '30 Dias'
        WHEN 7 THEN '60 Dias'
    END AS CondPgtoLiteral,
    movimentocc.Valor As Lucro,
    p.id As Codigo,
    p.Obs As Obs
FROM movimento p
LEFT JOIN forcli c ON c.Id = p.Forcli
LEFT JOIN forcli r ON r.Id = p.ForcliRepasse
LEFT JOIN movimentocc on movimentocc.ControleOrigem = p.id
$where
ORDER BY p.Id DESC
");


$totalGeral = 0;

foreach ($listaPedidos as $p) {
    $totalGeral += $p['Valor'];
}

/* =========================
   MARCAR PEDIDOS COMO PAGO
   ========================= */

if(isset($_POST['marcar_pago']) && !empty($_POST['pedidos'])){

    $ids = implode(",", array_map('intval', $_POST['pedidos']));
    
    //SETA PEDIDO PAGO
    ExSqlNET(" UPDATE movimento SET Status = 1, DataPgto = NOW(), DataAlt = NOW()  WHERE idEmpresa = $idEmpresa  AND Status <> 3 AND id IN ($ids)");
    
    //SETA DÉBITO PAGO
    ExSqlNET(" UPDATE movimento SET Status = 4, DataPgto = NOW(), DataAlt = NOW()  WHERE idEmpresa = $idEmpresa  AND Status = 3  AND id IN ($ids) ");
    $_SESSION['mensagem_sucesso'] = "Pedidos marcados como pagos!";
    header("Location: Pedidos");
    exit;
}

?>
<?php $pageTitle = 'Pedidos e Vendas'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<style>
/* ── Pedidos & Vendas — estilos específicos ──────────────────── */

/* Filtro colapsável */
.filtros-pedidos { margin-bottom: 24px; }
.filter-bar.fb-pedidos { grid-template-columns: repeat(12, minmax(0,1fr)); background: transparent; border: 0; padding: 0; margin: 0; box-shadow: none; }
.fb-pedidos > .form-group { grid-column: span 2; }
.fb-pedidos > .form-group.fb-wide { grid-column: span 3; }
.fb-pedidos .form-label { display:flex; align-items:center; min-height:18px; }
.fb-pedidos .form-label i { color: var(--accent); margin-right: 4px; font-size: 11px; }
.filter-bar.fb-pedidos .filter-actions { grid-column: span 4; justify-content: flex-end; }
@media (max-width: 1100px) { .fb-pedidos > .form-group { grid-column: span 4; } .fb-pedidos > .form-group.fb-wide { grid-column: span 6; } .filter-bar.fb-pedidos .filter-actions { grid-column: 1 / -1; } }
@media (max-width: 640px) { .fb-pedidos > .form-group, .fb-pedidos > .form-group.fb-wide, .filter-bar.fb-pedidos .filter-actions { grid-column: 1 / -1; } }
.filtro-box { border-radius: var(--radius-md); border: 1px solid var(--border); overflow: hidden; margin-bottom: 24px; }
.filtro-header {
    display: flex; justify-content: space-between; align-items: center;
    padding: 14px 20px; background: var(--surface); cursor: pointer;
    user-select: none; gap: 12px;
}
.filtro-header:hover { background: var(--surface-2); }
.filtro-title { font-size: 14px; font-weight: 700; color: var(--text); display: flex; align-items: center; gap: 10px; }
.filtro-tags  { display: flex; flex-wrap: wrap; gap: 6px; flex: 1; }
.filtro-body  { padding: 20px; border-top: 1px solid var(--border); background: var(--surface); }
.filtro-row   { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 14px; }
.filtro-row + .filtro-row { margin-top: 14px; }
.filtro-actions { display: flex; gap: 10px; justify-content: flex-end; padding-top: 14px; border-top: 1px solid var(--border); margin-top: 16px; flex-wrap: wrap; }

/* Tabela de pedidos */
.td-cliente   { font-weight: 700; min-width: 140px; }
.td-pagador   { color: var(--text-muted); font-size: 12px; }
.td-veiculo   { font-size: 12px; color: var(--text-muted); }
.td-valor     { font-weight: 700; text-align: right; white-space: nowrap; }
.td-lucro     { text-align: right; font-size: 12px; white-space: nowrap; }
.td-itens     { max-width: 160px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; color: var(--text-muted); }
.td-obs       { max-width: 120px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; color: var(--text-muted); }

/* Badge processo pulsando */
@keyframes pulse-process { 0%,100%{ box-shadow: 0 0 0 0 rgba(217,119,6,.4); } 60%{ box-shadow: 0 0 0 6px rgba(217,119,6,0); } }
.badge-processo-ativo { animation: pulse-process 2s infinite; }

/* Barra flutuante de seleção */
.selecao-bar {
    position: sticky; bottom: 20px; z-index: 100;
    display: none; justify-content: space-between; align-items: center;
    padding: 14px 20px; border-radius: var(--radius-md);
    background: var(--primary); color: #fff;
    box-shadow: 0 8px 32px rgba(30,64,175,.35);
    gap: 16px; flex-wrap: wrap;
    animation: slideUp .2s ease;
}
.selecao-bar.show { display: flex; }
.selecao-info { font-size: 14px; font-weight: 600; }
.selecao-valor { font-size: 18px; font-weight: 800; }

/* Modal de busca — reaproveitado em toda tela */
.search-modal-backdrop {
    display: none; position: fixed; inset: 0; z-index: 9000;
    background: rgba(15,23,42,.55); backdrop-filter: blur(6px);
    align-items: flex-start; justify-content: center; padding: 60px 20px 20px;
}
.search-modal-backdrop.open { display: flex; }
.search-modal-box {
    width: 100%; max-width: 580px; background: var(--surface);
    border-radius: var(--radius-xl); box-shadow: var(--shadow-lg);
    overflow: hidden; animation: slideUp .2s ease;
}
.search-modal-header {
    display: flex; align-items: center; gap: 12px;
    padding: 20px 20px 0; border-bottom: 1px solid var(--border); padding-bottom: 16px;
}
.search-modal-icon {
    width: 42px; height: 42px; border-radius: var(--radius);
    background: var(--accent-soft); color: var(--accent);
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.search-modal-title { font-size: 16px; font-weight: 700; color: var(--text); }
.search-modal-sub   { font-size: 12px; color: var(--text-muted); margin-top: 2px; }
.search-modal-input-wrap {
    padding: 14px 20px; border-bottom: 1px solid var(--border);
    display: flex; align-items: center; gap: 10px;
}
.search-modal-input-wrap i { color: var(--text-subtle); font-size: 15px; }
.search-modal-input {
    flex: 1; border: none; outline: none; background: transparent;
    font-size: 15px; color: var(--text); font-family: inherit;
}
.search-modal-input::placeholder { color: var(--text-subtle); }
.search-modal-results { max-height: 320px; overflow-y: auto; }
.search-modal-item {
    display: flex; align-items: center; gap: 12px;
    padding: 12px 20px; cursor: pointer; border-bottom: 1px solid var(--border);
    transition: background .12s;
}
.search-modal-item:last-child { border-bottom: 0; }
.search-modal-item:hover { background: var(--accent-soft); }
.search-modal-item:hover .smi-nome { color: var(--accent-dark); }
.smi-avatar {
    width: 36px; height: 36px; border-radius: 50%;
    background: var(--primary-soft); color: var(--primary);
    display: flex; align-items: center; justify-content: center;
    font-size: 13px; font-weight: 700; flex-shrink: 0;
}
.smi-nome { font-size: 14px; font-weight: 600; color: var(--text); }
.smi-doc  { font-size: 11px; color: var(--text-muted); margin-top: 1px; }
.search-modal-empty {
    padding: 40px 20px; text-align: center; color: var(--text-muted); font-size: 13px;
}
.search-modal-footer {
    padding: 12px 20px; border-top: 1px solid var(--border); background: var(--surface-2);
    display: flex; justify-content: flex-end; gap: 8px;
}

/* Input com botão de busca interno */
.input-busca-cliente {
    position: relative;
}
.input-busca-cliente .form-control {
    padding-right: 76px; cursor: pointer;
}
.input-busca-cliente .btn-limpar-cliente {
    position: absolute; right: 8px; top: 50%; transform: translateY(-50%);
    display: flex; gap: 4px;
}

/* Responsivo */
@media(max-width:768px){
    .filtro-row { grid-template-columns: 1fr 1fr; }
    .selecao-bar { flex-direction: column; align-items: flex-start; }
}
@media(max-width:480px){
    .filtro-row { grid-template-columns: 1fr; }
}
</style>

<div class="page-content">

    <!-- ── Cabeçalho ── -->
    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-cart-shopping" style="color:var(--accent);"></i> Pedidos e Vendas</h1>
            <p>Registre, consulte e acompanhe os pedidos da sua empresa.</p>
        </div>
        <div class="page-header-actions">
            <a href="Pedidos/ImprimirLista?<?= http_build_query(array_filter(['dataInicial'=>$dataInicial,'dataFinal'=>$dataFinal,'status'=>$statusFiltro,'cliente'=>$clienteFiltro,'repasse'=>$repasseFiltro,'CondPgto'=>$condicaoFiltro,'pedido'=>$pedidoFiltro,'placa'=>$placaFiltro])) ?>"
               target="_blank" class="btn btn-outline">
                <i class="fa-solid fa-print"></i> Imprimir
            </a>
            <a href="Pedido" class="btn btn-accent">
                <i class="fa-solid fa-plus"></i> Novo Pedido
            </a>
        </div>
    </div>

    <!-- ── Alertas ── -->
    <?php
    $naoVerFinanceiro = $_SESSION['usuario_config_NaoVerDadosFinanceiro'] ?? 0;
    $msgRetorno = ""; $tipoMsg = "";
    if (isset($_SESSION['mensagem_sucesso'])) { $msgRetorno = $_SESSION['mensagem_sucesso']; $tipoMsg = "success"; unset($_SESSION['mensagem_sucesso']); }
    if (isset($_SESSION['mensagem_erro']))    { $tipoMsg = "danger"; $msgRetorno = $_SESSION['mensagem_erro']; unset($_SESSION['mensagem_erro']); }
    if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?> mb-4">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
        <?= htmlspecialchars($msgRetorno) ?>
    </div>
    <?php endif; ?>

    <!-- ── Filtros (sempre visíveis) ── -->
    <?php $filtrosAtivos = array_filter([$statusFiltro, $clienteFiltro, $repasseFiltro, $condicaoFiltro, $statusProcessoFiltro, $pedidoFiltro, $placaFiltro]); ?>
    <div class="section-card filtros-pedidos">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-sliders"></i></div>
            <div>
                <h3>Filtros</h3>
                <p>Refine a lista de pedidos por período, cliente, status e mais</p>
            </div>
            <div class="sc-actions">
                <?php if (!empty($filtrosAtivos)): ?>
                <span class="badge badge-accent"><?= count($filtrosAtivos) ?> filtro<?= count($filtrosAtivos)>1?'s':'' ?> ativo<?= count($filtrosAtivos)>1?'s':'' ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="section-card-body">
            <form method="GET" id="formFiltro">
                <input type="hidden" name="url" value="gerencial/Pedidos">
                <div class="filter-bar fb-pedidos">
                    <div class="form-group mb-0">
                        <label class="form-label">Data Inicial</label>
                        <input type="date" name="dataInicial" class="form-control" value="<?= $dataInicial ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Data Final</label>
                        <input type="date" name="dataFinal" class="form-control" value="<?= $dataFinal ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-control">
                            <option value="">Todos</option>
                            <option value="0" <?=($statusFiltro=='0')?'selected':''?>>Em Aberto</option>
                            <option value="2" <?=($statusFiltro=='2')?'selected':''?>>Orçamento</option>
                            <option value="1" <?=($statusFiltro=='1')?'selected':''?>>Pago</option>
                            <option value="3" <?=($statusFiltro=='3')?'selected':''?>>Débito</option>
                            <option value="4" <?=($statusFiltro=='4')?'selected':''?>>Débito Pago</option>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Cond. Pagamento</label>
                        <select name="CondPgto" class="form-control">
                            <option value="">Todas</option>
                            <option value="1" <?=($condicaoFiltro=='1')?'selected':''?>>Dinheiro</option>
                            <option value="2" <?=($condicaoFiltro=='2')?'selected':''?>>Pix</option>
                            <option value="3" <?=($condicaoFiltro=='3')?'selected':''?>>Cartão Crédito</option>
                            <option value="4" <?=($condicaoFiltro=='4')?'selected':''?>>Cartão Débito</option>
                            <option value="5" <?=($condicaoFiltro=='5')?'selected':''?>>Cheque</option>
                            <option value="6" <?=($condicaoFiltro=='6')?'selected':''?>>30 Dias</option>
                            <option value="7" <?=($condicaoFiltro=='7')?'selected':''?>>60 Dias</option>
                        </select>
                    </div>
<div class="form-group mb-0">
                        <label class="form-label">Nº Pedido</label>
                        <input type="text" name="pedido" class="form-control" value="<?= htmlspecialchars($pedidoFiltro??'') ?>" placeholder="Código">
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Placa</label>
                        <input type="text" name="placa" class="form-control" value="<?= htmlspecialchars($placaFiltro??'') ?>" placeholder="AAA-0000">
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Processo</label>
                        <select name="statusProcesso" class="form-control">
                            <option value="0" <?=($statusProcessoFiltro=='0')?'selected':''?>>Todos</option>
                            <option value="1" <?=($statusProcessoFiltro=='1')?'selected':''?>>Em Andamento</option>
                            <option value="2" <?=($statusProcessoFiltro=='2')?'selected':''?>>Concluído</option>
                        </select>
                    </div>
<div class="form-group mb-0 fb-wide">
                        <label class="form-label"><i class="fa-solid fa-user"></i> Cliente</label>
                        <input type="hidden" name="cliente" id="cliente_id" value="<?= $clienteFiltro ?>">
                        <div class="ad-lookup">
                            <input type="text" id="cliente_nome" readonly placeholder="Clique para pesquisar..." onclick="abrirModal('cliente')"
                                value="<?php if($clienteFiltro){ $c=ExSqlNET("SELECT Nome FROM forcli WHERE Id='$clienteFiltro'"); echo htmlspecialchars($c[0]['Nome']??''); } ?>">
                            <button type="button" title="Limpar" onclick="limparInput('cliente')"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModal('cliente')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="form-group mb-0 fb-wide">
                        <label class="form-label"><i class="fa-solid fa-hand-holding-dollar"></i> Pagador</label>
                        <input type="hidden" name="repasse" id="repasse_id" value="<?= $repasseFiltro ?>">
                        <div class="ad-lookup">
                            <input type="text" id="repasse_nome" readonly placeholder="Clique para pesquisar..." onclick="abrirModal('repasse')"
                                value="<?php if($repasseFiltro){ $c=ExSqlNET("SELECT Nome FROM forcli WHERE Id='$repasseFiltro'"); echo htmlspecialchars($c[0]['Nome']??''); } ?>">
                            <button type="button" title="Limpar" onclick="limparInput('repasse')"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModal('repasse')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="filter-actions">
                        <a href="Pedidos?limparFiltros=1" class="btn btn-outline"><i class="fa-solid fa-rotate"></i> Limpar</a>
                        <button type="submit" class="btn btn-accent"><i class="fa-solid fa-magnifying-glass"></i> Consultar</button>
                    </div>
                </div>
            </form>
        </div>
    </div><!-- /filtros -->

    <!-- ── Tabela de pedidos ── -->
    <form method="POST" id="formPedidos">
    <div class="table-wrapper">
        <div class="table-toolbar">
            <div>
                <div class="toolbar-title">
                    <?= count($listaPedidos) ?> pedido<?= count($listaPedidos)!=1?'s':'' ?> encontrado<?= count($listaPedidos)!=1?'s':'' ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;">
                <label style="display:flex;align-items:center;gap:7px;font-size:13px;cursor:pointer;color:var(--text-muted);">
                    <input type="checkbox" id="checkTodos" onchange="marcarTodos(this)"
                           style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;">
                    Selecionar todos
                </label>
            </div>
        </div>

        <div class="table-scroll">
            <table class="data-table" id="tabelaPedidos">
                <thead>
                    <tr>
                        <th style="width:40px;"></th>
                        <th style="width:60px;">#</th>
                        <th style="width:90px;">Data</th>
                        <th>Cliente</th>
                        <th>Pagador</th>
                        <th>Itens</th>
                        <th style="width:130px;">Veículo / Placa</th>
                        <th style="text-align:center;width:100px;">Processo</th>
                        <th style="text-align:center;width:100px;">Status</th>
                        <th style="text-align:right;width:110px;">Valor</th>
                        <?php if (!$naoVerFinanceiro): ?>
                        <th style="text-align:right;width:90px;">Lucro</th>
                        <?php endif; ?>
                        <th style="width:50px;"></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($listaPedidos)): ?>
                    <?php foreach ($listaPedidos as $row): ?>
                    <?php
                        $statusClass = match((int)$row['Status']) {
                            1       => 'badge-success',
                            2       => 'badge-primary',
                            4       => 'badge-muted',
                            default => 'badge-warning',
                        };
                    ?>
                    <tr onclick="window.location.href='Pedido?id=<?= $row['id'] ?>'" style="cursor:pointer;">
                        <td onclick="event.stopPropagation()">
                            <input type="checkbox" name="pedidos[]" value="<?= $row['id'] ?>"
                                   onclick="event.stopPropagation(); atualizarSelecao();"
                                   style="width:16px;height:16px;accent-color:var(--primary);cursor:pointer;">
                        </td>
                        <td style="font-size:12px;color:var(--text-muted);font-weight:600;"><?= $row['Codigo'] ?></td>
                        <td style="font-size:12px;white-space:nowrap;"><?= date('d/m/Y', strtotime($row['Data'])) ?></td>
                        <td>
                            <div class="td-cliente"><?= htmlspecialchars($row['ClienteNome']??'') ?></div>
                            <?php if (!empty($row['ClienteRepasseNome']) && $row['ClienteRepasseNome'] !== $row['ClienteNome']): ?>
                            <div class="td-pagador">↳ <?= htmlspecialchars($row['ClienteRepasseNome']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="td-pagador"><?= htmlspecialchars($row['ClienteRepasseNome']??'') ?></td>
                        <td class="td-itens" title="<?= htmlspecialchars($row['Itens']??'') ?>">
                            <?= htmlspecialchars($row['Itens']??'') ?>
                        </td>
                        <td class="td-veiculo">
                            <?php if (!empty($row['PlacaVeiculo'])): ?>
                            <span style="font-family:monospace;font-weight:700;color:var(--text);letter-spacing:.5px;">
                                <?= htmlspecialchars($row['PlacaVeiculo']) ?>
                            </span><br>
                            <?php endif; ?>
                            <span style="font-size:11px;"><?= htmlspecialchars($row['Veiculo']??'') ?></span>
                        </td>
                        <td style="text-align:center;">
                            <?php if ($row['StatusProcesso'] == 1): ?>
                            <span class="badge badge-warning badge-processo-ativo">
                                <i class="fa-solid fa-spinner fa-spin" style="font-size:9px;"></i> Andamento
                            </span>
                            <?php elseif ($row['StatusProcesso'] == 2): ?>
                            <span class="badge badge-success">
                                <i class="fa-solid fa-check"></i> Concluído
                            </span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:center;">
                            <span class="badge <?= $statusClass ?>"><?= htmlspecialchars($row['StatusLiteral']) ?></span>
                        </td>
                        <td class="td-valor">R$&nbsp;<?= number_format($row['Valor'],2,',','.') ?></td>
                        <?php if (!$naoVerFinanceiro): ?>
                        <td class="td-lucro" style="color:<?= ($row['Lucro']??0)>0?'var(--success)':'var(--text-muted)' ?>">
                            R$&nbsp;<?= number_format($row['Lucro']??0,2,',','.') ?>
                        </td>
                        <?php endif; ?>
                        <td onclick="event.stopPropagation()">
                            <a href="Pedido?id=<?= $row['id'] ?>" class="btn btn-sm btn-ghost btn-icon" title="Abrir">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="<?= $naoVerFinanceiro ? 10 : 11 ?>">
                            <div class="empty-state">
                                <i class="fa-solid fa-cart-shopping"></i>
                                <h3>Nenhum pedido encontrado</h3>
                                <p>Ajuste os filtros ou <a href="Pedido" style="color:var(--accent);">crie um novo pedido</a>.</p>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Rodapé total -->
        <?php if (!empty($listaPedidos) && !$naoVerFinanceiro): ?>
        <div style="display:flex;justify-content:flex-end;align-items:center;gap:24px;padding:14px 20px;border-top:2px solid var(--border);background:var(--surface-2);">
            <span style="font-size:13px;color:var(--text-muted);">Total do período:</span>
            <span style="font-size:18px;font-weight:800;color:var(--accent);">
                R$&nbsp;<?= number_format($totalGeral,2,',','.') ?>
            </span>
        </div>
        <?php endif; ?>

    </div><!-- /table-wrapper -->

    <!-- ── Barra flutuante de seleção ── -->
    <div class="selecao-bar" id="selecaoBar">
        <div>
            <div class="selecao-info"><i class="fa-solid fa-check-square"></i> <span id="numSelecionados">0</span> pedido(s) selecionado(s)</div>
            <div style="font-size:12px;opacity:.8;margin-top:2px;">Total: R$&nbsp;<span id="totalSelecionados">0,00</span></div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button type="button" class="btn btn-outline" style="color:#fff;border-color:rgba(255,255,255,.4);" onclick="document.getElementById('checkTodos').checked=false;marcarTodos({checked:false});">
                <i class="fa-solid fa-xmark"></i> Desmarcar
            </button>
            <button type="submit" name="marcar_pago" class="btn btn-success"
                    onclick="return confirm('Marcar ' + document.getElementById('numSelecionados').textContent + ' pedido(s) como pago(s)?')">
                <i class="fa-solid fa-check-double"></i> Marcar como Pago
            </button>
        </div>
    </div>

    </form><!-- /formPedidos -->

</div><!-- /page-content -->

<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
var tipoModal = '';

/* ── Pesquisa de cliente / pagador (AdSearch) ── */
function abrirModal(tipo) {
    tipoModal = tipo;
    AdSearch.open({
        title: tipo === 'cliente' ? 'Selecionar Cliente' : 'Selecionar Pagador',
        subtitle: 'Digite para filtrar pelo nome ou documento',
        icon: tipo === 'cliente' ? 'fa-user' : 'fa-hand-holding-dollar',
        placeholder: 'Buscar por nome ou documento...',
        source: function (termo) {
            return fetch('Pedidos?buscar_clientes=1&q=' + encodeURIComponent(termo || ''))
                .then(function (r) { return r.json(); })
                .then(function (d) { return Array.isArray(d) ? d : []; });
        },
        columns: [
            { key: 'Nome', label: 'Nome', main: true },
            { key: 'Documento', label: 'CPF/CNPJ', width: '170px' }
        ],
        onSelect: function (c) { selecionarCliente(c.id != null ? c.id : c.Id, c.Nome || ''); },
        allowClear: true,
        onClear: function () { limparInput(tipo); }
    });
}

function fecharModal() { if (window.AdSearch) AdSearch.close(); }

function selecionarCliente(id, nome) {
    if (tipoModal === 'cliente') {
        document.getElementById('cliente_id').value = id;
        document.getElementById('cliente_nome').value = nome;
    } else {
        document.getElementById('repasse_id').value = id;
        document.getElementById('repasse_nome').value = nome;
    }
}

function limparInput(tipo) {
    if (tipo === 'cliente') {
        document.getElementById('cliente_id').value = 0;
        document.getElementById('cliente_nome').value = '';
    } else {
        document.getElementById('repasse_id').value = 0;
        document.getElementById('repasse_nome').value = '';
    }
}

/* ── Seleção ── */
function marcarTodos(src) {
    document.querySelectorAll('input[name="pedidos[]"]').forEach(function(c){ c.checked = src.checked; });
    atualizarSelecao();
}

function atualizarSelecao() {
    var checked = document.querySelectorAll('input[name="pedidos[]"]:checked');
    var total   = 0;
    checked.forEach(function(cb){
        var cells = cb.closest('tr').querySelectorAll('td');
        // valor está na 10ª td (índice 9 = depois de: check,#,data,cliente,pagador,itens,veiculo,processo,status,valor)
        var valCell = cells[9];
        if (valCell) {
            var v = valCell.innerText.replace('R$','').replace(/\./g,'').replace(',','.').trim();
            var n = parseFloat(v);
            if (!isNaN(n)) total += n;
        }
    });
    var n = checked.length;
    document.getElementById('numSelecionados').textContent = n;
    document.getElementById('totalSelecionados').textContent = total.toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
    var bar = document.getElementById('selecaoBar');
    bar.classList.toggle('show', n > 0);
    var checkTodos = document.getElementById('checkTodos');
    var total_cbs = document.querySelectorAll('input[name="pedidos[]"]').length;
    checkTodos.indeterminate = n > 0 && n < total_cbs;
    checkTodos.checked = n > 0 && n === total_cbs;
}

</script>
</body>
</html>
