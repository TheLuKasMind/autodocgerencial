<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

$idEmpresa = $_SESSION['idEmpresa'];
$clienteFiltro = $_GET['cliente'] ?? '';
$dataHoje = date('Y-m-d');
$dataInicial = $_GET['dataInicial'] ?? $dataHoje;
$dataFinal   = $_GET['dataFinal'] ?? $dataHoje;

$statusFiltro = $_GET['status'] ?? '';
$tipoPesquisa = $_GET['tipo'] ?? 0;

/* ===========================
   MOVIMENTO (PEDIDOS/VENDAS)
=========================== */
$where = " WHERE m.idEmpresa = $idEmpresa ";
$params = [];

if ($clienteFiltro != '') {
    $where .= " AND m.Forcli = ? ";
    $params[] = $clienteFiltro;
}

if ($dataInicial != '') {
    $where .= " AND DATE(m.Data) >= ? ";
    $params[] = $dataInicial;
}

if ($dataFinal != '') {
    $where .= " AND DATE(m.Data) <= ? ";
    $params[] = $dataFinal;
}

if ($statusFiltro !== '' && $statusFiltro !== null) {
    if ($statusFiltro == 0) {
        $where .= " AND m.Status IN (0,3) ";
    } else {
        $where .= " AND m.Status = ? ";
        $params[] = $statusFiltro;
    }
}

/* ===========================
   MOVIMENTOCC (CAIXA)
=========================== */
$whereMovCC = " WHERE movimentocc.idEmpresa = $idEmpresa ";
$paramsMovCC = [];

if ($clienteFiltro != '') {
    $whereMovCC .= " AND movimentocc.idForcli = ? ";
    $paramsMovCC[] = $clienteFiltro;
}

if ($dataInicial != '') {
    $whereMovCC .= " AND DATE(movimentocc.Data) >= ? ";
    $paramsMovCC[] = $dataInicial;
}

if ($dataFinal != '') {
    $whereMovCC .= " AND DATE(movimentocc.Data) <= ? ";
    $paramsMovCC[] = $dataFinal;
}

/* ===========================
   CONSULTA FINAL POR TIPO
=========================== */

if ($tipoPesquisa == 1) {

    /* ===========================
       SOMENTE PEDIDOS / VENDAS
    ============================ */
    $sqlFinal = "
        SELECT 
            m.id,
            m.Data,
            f.Nome,
            m.Obs,
            movimentocc.Descricao,
            (
                SELECT SUM(mi.TotalItem)
                FROM movimentoitem mi
                WHERE mi.ControleMovimento = m.id
            ) AS Valor,
            (
                SELECT MovimentoItem.Descricao 
                FROM movimentoitem MovimentoItem
                WHERE ControleMovimento = m.id
                LIMIT 1
            ) AS Itens,
            movimentocc.Valor AS Lucro,
            m.Status,
            m.DataPgto,
            m.id AS ControleMovimento
        FROM movimento m
        LEFT JOIN movimentocc 
            ON movimentocc.ControleOrigem = m.id AND movimentocc.idEmpresa = m.idEmpresa AND movimentocc.TipoMov = 'ENTRADA'
        LEFT JOIN forcli f 
            ON f.id = m.Forcli
        $where
        ORDER BY m.Data DESC
    ";

    $lista = ExSqlNET($sqlFinal, null, $params);

} elseif ($tipoPesquisa == 2) {

    /* ===========================
       SOMENTE LANCAMENTOS DE CAIXA
    ============================ */
    $sqlFinal = "
        SELECT 
            movimentocc.Controle,
            movimentocc.Data,
            f.Nome,
            '' AS Obs,
            movimentocc.Descricao,
            movimentocc.Valor AS Valor,
            movimentocc.Descricao AS Itens,
            movimentocc.Valor AS Lucro,
            1 AS Status,
            movimentocc.DataPgto,
            0 AS ControleMovimento
        FROM movimentocc
        LEFT JOIN forcli f 
            ON f.id = movimentocc.idForcli
        $whereMovCC
        AND (
            movimentocc.ControleOrigem IS NULL
            OR movimentocc.ControleOrigem = 0
        )
        ORDER BY movimentocc.Data DESC
    ";

    $lista = ExSqlNET($sqlFinal, null, $paramsMovCC);

} else {

    /* ===========================
       TODOS
       PEDIDOS + CAIXA AVULSO
    ============================ */
    $sqlFinal = "
    
        SELECT 
            m.id,
            m.Data,
            f.Nome,
            m.Obs,
            movimentocc.Descricao,
            (
                SELECT SUM(mi.TotalItem)
                FROM movimentoitem mi
                WHERE mi.ControleMovimento = m.id
            ) AS Valor,
            (
                SELECT MovimentoItem.Descricao 
                FROM movimentoitem MovimentoItem
                WHERE ControleMovimento = m.id
                LIMIT 1
            ) AS Itens,
            movimentocc.Valor AS Lucro,
            m.Status,
            m.DataPgto,
            m.id as ControleMovimento
        FROM movimento m
        LEFT JOIN movimentocc 
            ON movimentocc.ControleOrigem = m.id AND movimentocc.idEmpresa = m.idEmpresa AND movimentocc.TipoMov = 'ENTRADA'
        LEFT JOIN forcli f 
            ON f.id = m.Forcli
        $where

        UNION ALL

        SELECT 
            movimentocc.Controle,
            movimentocc.Data,
            f.Nome,
            '' AS Obs,
            movimentocc.Descricao,
            movimentocc.Valor AS Valor,
            movimentocc.Descricao AS Itens,
            movimentocc.Valor AS Lucro,
            1 AS Status,
            movimentocc.DataPgto,
            0 As ControleMovimento
        FROM movimentocc
        LEFT JOIN forcli f 
            ON f.id = movimentocc.idForcli
        $whereMovCC
        AND (
            movimentocc.ControleOrigem IS NULL
            OR movimentocc.ControleOrigem = 0
        )

        ORDER BY Data DESC
    ";

    $lista = ExSqlNET($sqlFinal, null, array_merge($params, $paramsMovCC));

    
}



/* ===========================
   CLIENTES
=========================== */
$clientes = ExSqlNET("
    SELECT id, Nome, Documento, Inativo
    FROM forcli
    WHERE idEmpresa = $idEmpresa
    ORDER BY Nome
");

/* ================= TOTAIS ================= */

$totalPago = 0;
$totalPendente = 0;
$totalLucro = 0;
    
foreach ($lista as $item) {
    $valor = $item['Valor'] ?? 0;
    $lucro = $item['Lucro'] ?? 0;

    
    if ($item['DataPgto']) {
        $totalPago += $valor;
    } else {
        $totalPendente += $valor;
    }
    
    $totalLucro += $lucro;
}

$lista = is_array($lista) ? $lista : [];
$clientes = is_array($clientes) ? $clientes : [];
$nomeClienteFiltro = '';
foreach ($clientes as $c) {
    if ((string)$c['id'] === (string)$clienteFiltro) { $nomeClienteFiltro = $c['Nome']; break; }
}
$qtdPedidos = 0; $qtdCaixa = 0;
foreach ($lista as $item) { if (!empty($item['ControleMovimento'])) $qtdPedidos++; else $qtdCaixa++; }
$fmt = fn($v) => 'R$ ' . number_format((float)$v, 2, ',', '.');
?>
<?php $pageTitle = 'Extrato do Cliente'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmForcliExtrato.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmForcliExtrato.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content extrato-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Extrato do Cliente</h1>
            <p>Histórico de pedidos, vendas e lançamentos de caixa por cliente e período.</p>
        </div>
        <div class="page-header-actions">
            <?php if ($clienteFiltro !== ''): ?>
                <a href="/gerencial/Cliente?id=<?= (int)$clienteFiltro ?>" class="btn btn-outline"><i class="fa-solid fa-user-pen"></i> Abrir cadastro</a>
            <?php endif; ?>
            <button type="button" class="btn btn-accent" onclick="imprimirLista()"><i class="fa-solid fa-print"></i> Imprimir extrato</button>
        </div>
    </div>

    <!-- FILTROS -->
    <form method="GET" id="formFiltro" class="section-card extrato-filtros">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-filter"></i></div>
            <div><h3>Filtros</h3><p>Escolha o cliente, o período e o tipo de movimento</p></div>
            <div class="sc-actions">
                <button type="button" class="btn btn-outline btn-sm" onclick="periodo('hoje')">Hoje</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="periodo('mes')">Este mês</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="periodo('30')">30 dias</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="periodo('ano')">Este ano</button>
            </div>
        </div>
        <div class="section-card-body">
            <input type="hidden" name="cliente" id="clienteId" value="<?= htmlspecialchars((string)$clienteFiltro) ?>">
            <div class="form-grid">
                <div class="form-group col-4">
                    <label class="form-label">Cliente</label>
                    <div class="ad-lookup">
                        <input type="text" id="clienteNome" readonly value="<?= htmlspecialchars($nomeClienteFiltro) ?>"
                               placeholder="Todos os clientes — clique para pesquisar..." onclick="abrirModalCliente()">
                        <button type="button" title="Limpar" onclick="limparCliente()"><i class="fa-solid fa-xmark"></i></button>
                        <button type="button" class="ad-lookup-search" title="Pesquisar cliente" onclick="abrirModalCliente()"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="dataInicial">Data inicial</label>
                    <input class="form-control" type="date" name="dataInicial" id="dataInicial" value="<?= htmlspecialchars($dataInicial) ?>">
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="dataFinal">Data final</label>
                    <input class="form-control" type="date" name="dataFinal" id="dataFinal" value="<?= htmlspecialchars($dataFinal) ?>">
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-control" name="status" id="status">
                        <option value="">Todos</option>
                        <option value="0" <?= ($statusFiltro == '0') ? 'selected' : '' ?>>Em Aberto</option>
                        <option value="2" <?= ($statusFiltro == '2') ? 'selected' : '' ?>>Orçamento</option>
                        <option value="1" <?= ($statusFiltro == '1') ? 'selected' : '' ?>>Pago</option>
                        <option value="3" <?= ($statusFiltro == '3') ? 'selected' : '' ?>>Débito</option>
                        <option value="4" <?= ($statusFiltro == '4') ? 'selected' : '' ?>>Débito pago</option>
                    </select>
                </div>
                <div class="form-group col-2">
                    <label class="form-label" for="tipo">Tipo de extrato</label>
                    <select class="form-control" name="tipo" id="tipo">
                        <option value="0" <?= (!isset($_GET['tipo']) || $_GET['tipo'] == 0) ? 'selected' : '' ?>>Todos</option>
                        <option value="1" <?= (($_GET['tipo'] ?? '') == 1) ? 'selected' : '' ?>>Pedidos / Vendas</option>
                        <option value="2" <?= (($_GET['tipo'] ?? '') == 2) ? 'selected' : '' ?>>Lançamentos de Caixa</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="section-card-footer">
            <a href="/gerencial/Cliente/Extrato" class="btn btn-outline"><i class="fa-solid fa-rotate-left"></i> Limpar filtros</a>
            <button type="submit" class="btn btn-accent"><i class="fa-solid fa-magnifying-glass"></i> Filtrar</button>
        </div>
    </form>

    <!-- KPIs -->
    <div class="extrato-kpis">
        <div class="kpi-card">
            <div class="kpi-icon green"><i class="fa-solid fa-circle-check"></i></div>
            <div class="extrato-kpi-text"><span class="extrato-kpi-label">Total pago</span><strong class="extrato-kpi-value is-green"><?= $fmt($totalPago) ?></strong></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon red"><i class="fa-solid fa-hourglass-half"></i></div>
            <div class="extrato-kpi-text"><span class="extrato-kpi-label">Total pendente</span><strong class="extrato-kpi-value is-red"><?= $fmt($totalPendente) ?></strong></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-chart-line"></i></div>
            <div class="extrato-kpi-text"><span class="extrato-kpi-label">Lucro</span><strong class="extrato-kpi-value"><?= $fmt($totalLucro) ?></strong></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-list-ol"></i></div>
            <div class="extrato-kpi-text"><span class="extrato-kpi-label">Movimentos</span><strong class="extrato-kpi-value"><?= count($lista) ?></strong>
                <small><?= $qtdPedidos ?> pedido(s) · <?= $qtdCaixa ?> caixa</small></div>
        </div>
    </div>

    <!-- MOVIMENTOS -->
    <div class="section-card">
        <div class="section-card-header">
            <div class="sc-icon"><i class="fa-solid fa-receipt"></i></div>
            <div>
                <h3>Movimentos<?= $nomeClienteFiltro ? ' — ' . htmlspecialchars($nomeClienteFiltro) : '' ?></h3>
                <p><?= date('d/m/Y', strtotime($dataInicial ?: $dataHoje)) ?> até <?= date('d/m/Y', strtotime($dataFinal ?: $dataHoje)) ?> · clique em um pedido para abri-lo</p>
            </div>
            <div class="sc-actions"><span class="badge badge-accent"><?= count($lista) ?> registro(s)</span></div>
        </div>
        <?php if (count($lista) > 0): ?>
            <div class="table-wrapper extrato-table">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width:100px">Data</th>
                            <th>Cliente</th>
                            <th>Obs. pedido</th>
                            <th>Descrição</th>
                            <th>Itens</th>
                            <th class="num">Valor</th>
                            <th class="num">Lucro</th>
                            <th style="width:140px">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lista as $item):
                            $ctrl = (int)($item['ControleMovimento'] ?? 0); ?>
                            <tr<?php if ($ctrl): ?> class="is-link" onclick="abrirLancamento(<?= $ctrl ?>)" title="Abrir pedido #<?= $ctrl ?>"<?php endif; ?>>
                                <td class="nowrap"><?= !empty($item['Data']) ? date('d/m/Y', strtotime($item['Data'])) : '—' ?></td>
                                <td>
                                    <div class="extrato-cli"><?= htmlspecialchars($item['Nome'] ?? '', ENT_QUOTES, 'UTF-8') ?></div>
                                    <small class="extrato-origem"><?= $ctrl ? '<i class="fa-solid fa-cart-shopping"></i> Pedido #' . $ctrl : '<i class="fa-solid fa-cash-register"></i> Lançamento de caixa' ?></small>
                                </td>
                                <td class="extrato-txt"><?= htmlspecialchars($item['Obs'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="extrato-txt"><?= htmlspecialchars($item['Descricao'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="extrato-txt"><?= htmlspecialchars($item['Itens'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="num strong"><?= $fmt($item['Valor'] ?? 0) ?></td>
                                <td class="num <?= ((float)($item['Lucro'] ?? 0)) < 0 ? 'neg' : 'pos' ?>"><?= $fmt($item['Lucro'] ?? 0) ?></td>
                                <td>
                                    <?php if (($item['Status'] ?? null) == 3): ?>
                                        <span class="badge badge-danger"><i class="fa-solid fa-circle-exclamation"></i> Débito em aberto</span>
                                    <?php elseif (($item['Status'] ?? null) == 4): ?>
                                        <span class="badge badge-success"><i class="fa-solid fa-check-double"></i> Débito pago</span>
                                    <?php elseif (!empty($item['DataPgto'])): ?>
                                        <span class="badge badge-success"><i class="fa-solid fa-check"></i> Pago</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning"><i class="fa-regular fa-clock"></i> Pendente</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="5">Totais do período</td>
                            <td class="num"><?= $fmt($totalPago + $totalPendente) ?></td>
                            <td class="num"><?= $fmt($totalLucro) ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php else: ?>
            <div class="section-card-body">
                <div class="empty-state">
                    <i class="fa-regular fa-folder-open"></i>
                    <h3>Nenhum movimento encontrado</h3>
                    <p>Ajuste o cliente, o período ou o status nos filtros acima.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>

</div>

<script>
    const clientesExtrato = <?= json_encode(array_map(fn($c) => ['id' => $c['id'], 'Nome' => $c['Nome'], 'Documento' => $c['Documento'] ?? '', 'Situacao' => !empty($c['Inativo']) ? 'Inativo' : ''], $clientes), JSON_INVALID_UTF8_SUBSTITUTE) ?>;

    function abrirModalCliente() {
        AdSearch.open({
            title: 'Selecionar cliente',
            subtitle: 'Filtre o extrato por um cliente / fornecedor',
            icon: 'fa-user',
            placeholder: 'Buscar por nome ou CPF/CNPJ...',
            items: clientesExtrato,
            columns: [
                { key: 'Nome', label: 'Cliente', main: true },
            ],
            subKey: 'Documento',
            searchKeys: ['Nome', 'Documento'],
            onSelect: c => {
                document.getElementById('clienteId').value = c.id;
                document.getElementById('clienteNome').value = c.Nome || '';
                document.getElementById('formFiltro').submit();
            },
            allowClear: true,
            onClear: limparCliente
        });
    }
    function limparCliente() {
        document.getElementById('clienteId').value = '';
        document.getElementById('clienteNome').value = '';
    }
    // compatibilidade com chamadas antigas
    function selecionarCliente(id, nome) { document.getElementById('clienteId').value = id; document.getElementById('clienteNome').value = nome || ''; }
    function fecharModalCliente() { AdSearch.close && AdSearch.close(); }
    function fecharModalClienteComReset() { fecharModalCliente(); limparCliente(); }

    function periodo(p) {
        const pad = n => String(n).padStart(2, '0');
        const iso = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        const hoje = new Date();
        let ini = new Date(hoje);
        if (p === 'mes') ini = new Date(hoje.getFullYear(), hoje.getMonth(), 1);
        else if (p === '30') ini.setDate(hoje.getDate() - 30);
        else if (p === 'ano') ini = new Date(hoje.getFullYear(), 0, 1);
        document.getElementById('dataInicial').value = iso(ini);
        document.getElementById('dataFinal').value = iso(hoje);
        document.getElementById('formFiltro').submit();
    }

    function imprimirLista() {
        const url = new URLSearchParams(new FormData(document.getElementById('formFiltro'))).toString();
        window.open('/gerencial/Cliente/Extrato/Imprimir?' + url, '_blank');
    }

    function abrirLancamento(id) {
        window.location.href = '/gerencial/Pedido?id=' + id;
    }
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
