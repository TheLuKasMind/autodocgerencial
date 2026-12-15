<?php
/**
 * frmComissao.php — Comissões e metas por vendedor
 * Rota: /gerencial/Comissoes   (abas: painel | vendedores | metas | config)
 */
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['usuario_id'])) { header("Location: Login"); exit; }
require_once __DIR__ . '/../base/verificaAcessoTela.php';

$idEmpresa = (int)$_SESSION['idEmpresa'];
comissaoMigracao();

/* ================= AÇÕES (AJAX / POST) ================= */
$acao = $_POST['acao'] ?? '';
if ($acao !== '') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        switch ($acao) {
            case 'salvarVendedor':
                echo json_encode(vendedorSalva($idEmpresa, $_POST)); break;
            case 'excluirVendedor':
                echo json_encode(vendedorExclui($idEmpresa, (int)($_POST['id'] ?? 0))); break;
            case 'salvarMetas':
                $ano = (int)($_POST['ano'] ?? date('Y')); $mes = (int)($_POST['mes'] ?? date('n'));
                echo json_encode(vendedorSalvaMetas($idEmpresa, $ano, $mes, json_decode($_POST['linhas'] ?? '{}', true) ?: [])); break;
            case 'copiarMetas':   // copia as metas do mês anterior
                $ano = (int)$_POST['ano']; $mes = (int)$_POST['mes'];
                $ant = strtotime(sprintf('%04d-%02d-01', $ano, $mes) . ' -1 month');
                $rows = ExSqlNET("SELECT idVendedor, ValorMeta, PercComissao, PercComissaoMeta FROM vendedor_meta WHERE idEmpresa=? AND Ano=? AND Mes=?",
                                 null, [$idEmpresa, (int)date('Y', $ant), (int)date('n', $ant)]);
                if (!$rows) { echo json_encode(['ok' => false, 'erro' => 'O mês anterior não tem metas personalizadas.']); break; }
                $l = []; foreach ($rows as $r) $l[$r['idVendedor']] = $r;
                vendedorSalvaMetas($idEmpresa, $ano, $mes, $l);
                echo json_encode(['ok' => true, 'qtd' => count($rows)]); break;
            case 'salvarConfig':
                comissaoSalvaConfig($idEmpresa, $_POST['status'] ?? [], $_POST['dataBase'] ?? 'Data');
                echo json_encode(['ok' => true]); break;
            case 'pedidosVendedor':
                $ped = comissaoPedidosVendedor($idEmpresa, (int)$_POST['ano'], (int)$_POST['mes'], (int)$_POST['id']);
                echo json_encode(['ok' => true, 'pedidos' => array_map(fn($p) => [
                    'id' => (int)$p['id'], 'data' => date('d/m/Y', strtotime($p['Data'])), 'cliente' => $p['Cliente'] ?? '-',
                    'placa' => $p['PlacaVeiculo'] ?? '', 'status' => COMISSAO_STATUS_NOMES[(int)$p['Status']] ?? '', 'st' => (int)$p['Status'],
                    'total' => (float)$p['Total'], 'manual' => $p['ComissaoValor'] !== null ? (float)$p['ComissaoValor'] : null], $ped)]); break;
            default:
                echo json_encode(['ok' => false, 'erro' => 'Ação inválida']);
        }
    } catch (\Throwable $e) {
        echo json_encode(['ok' => false, 'erro' => 'Erro: ' . $e->getMessage()]);
    }
    exit;
}

/* ================= DADOS DA TELA ================= */
$abaAtiva = $_GET['aba'] ?? 'painel';
if (!in_array($abaAtiva, ['painel', 'vendedores', 'metas', 'config'], true)) $abaAtiva = 'painel';
$mes = max(1, min(12, (int)($_GET['mes'] ?? date('n'))));
$ano = max(2020, min(2100, (int)($_GET['ano'] ?? date('Y'))));

$mesesNome = [1=>'Janeiro',2=>'Fevereiro',3=>'Março',4=>'Abril',5=>'Maio',6=>'Junho',7=>'Julho',8=>'Agosto',9=>'Setembro',10=>'Outubro',11=>'Novembro',12=>'Dezembro'];
$cfgCom      = comissaoConfig($idEmpresa);
$resumo      = comissaoResumoMes($idEmpresa, $ano, $mes);
$vendedores  = vendedoresLista($idEmpresa, false);
$tiposDespesa = ExSqlNET("SELECT id, Descricao, Acao FROM tipodespesa WHERE inativo = 0 AND idEmpresa = ? ORDER BY Descricao", null, [$idEmpresa]) ?: [];
$usuarios    = ExSqlNET("SELECT id, Nome FROM user WHERE idEmpresa=? AND COALESCE(Inativo,0)=0 ORDER BY Nome", null, [$idEmpresa]);
$metasMes    = [];
foreach (ExSqlNET("SELECT * FROM vendedor_meta WHERE idEmpresa=? AND Ano=? AND Mes=?", null, [$idEmpresa, $ano, $mes]) as $m) $metasMes[(int)$m['idVendedor']] = $m;

$totVendido = array_sum(array_column($resumo['linhas'], 'total'));
$totComissao = array_sum(array_column($resumo['linhas'], 'comissao'));
$totMeta = array_sum(array_column($resumo['linhas'], 'meta'));
$qtdBateram = count(array_filter($resumo['linhas'], fn($l) => $l['bateuMeta']));
$naoVerFin = !empty($_SESSION['usuario_config_NaoVerDadosFinanceiro']);

if (!function_exists('cmMoeda')) {
    function cmMoeda($v) { return 'R$ ' . number_format((float)$v, 2, ',', '.'); }
    function cmPerc($v)  { return number_format((float)$v, ($v == floor($v) ? 0 : 2), ',', '.') . '%'; }
    function cmNumIn($v) { return $v === null || $v === '' ? '' : number_format((float)$v, 2, ',', '.'); }
}
$mesAnt = strtotime(sprintf('%04d-%02d-01', $ano, $mes) . ' -1 month');
$mesProx = strtotime(sprintf('%04d-%02d-01', $ano, $mes) . ' +1 month');
$linkMes = fn($ts, $aba) => '?url=gerencial/Comissoes&aba=' . $aba . '&mes=' . date('n', $ts) . '&ano=' . date('Y', $ts);
$statusTxt = implode(', ', array_map(fn($s) => COMISSAO_STATUS_NOMES[$s], $cfgCom['status'])) ?: 'nenhum status';
?>
<?php $pageTitle = 'Comissões e Metas'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmComissao.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmComissao.css') ?: time() ?>">

<div class="page-content cm-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-hand-holding-dollar" style="color:var(--accent)"></i> Comissões e Metas</h1>
            <p>Vendedores, metas mensais e comissão calculada sobre o valor total dos pedidos.</p>
        </div>
        <div class="page-header-actions">
            <div class="cm-mes-nav">
                <a class="btn-row" href="<?= $linkMes($mesAnt, $abaAtiva) ?>" title="Mês anterior"><i class="fa-solid fa-chevron-left"></i></a>
                <span><i class="fa-regular fa-calendar"></i> <?= $mesesNome[$mes] ?> / <?= $ano ?></span>
                <a class="btn-row" href="<?= $linkMes($mesProx, $abaAtiva) ?>" title="Próximo mês"><i class="fa-solid fa-chevron-right"></i></a>
            </div>
            <a href="/gerencial/Relatorios?tipo=comissao&mes=<?= $mes ?>&ano=<?= $ano ?>" class="btn btn-outline"><i class="fa-solid fa-file-pdf"></i> Relatório</a>
            <button type="button" class="btn btn-accent" onclick="abrirVendedor()"><i class="fa-solid fa-plus"></i> Novo vendedor</button>
        </div>
    </div>

    <!-- KPIs -->
    <div class="kpi-grid cm-kpis">
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-sack-dollar"></i></div><div><div class="kpi-label">Vendido no mês</div><div class="kpi-value"><?= $naoVerFin ? '•••' : cmMoeda($totVendido) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-solid fa-hand-holding-dollar"></i></div><div><div class="kpi-label">Comissões do mês</div><div class="kpi-value"><?= $naoVerFin ? '•••' : cmMoeda($totComissao) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon purple"><i class="fa-solid fa-bullseye"></i></div><div><div class="kpi-label">Meta somada</div><div class="kpi-value"><?= $naoVerFin ? '•••' : cmMoeda($totMeta) ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-trophy"></i></div><div><div class="kpi-label">Bateram a meta</div><div class="kpi-value"><?= $qtdBateram ?> / <?= count($resumo['linhas']) ?></div></div></div>
    </div>

    <!-- Abas -->
    <div class="cm-tabs" role="tablist">
        <?php foreach (['painel' => ['fa-chart-simple', 'Painel do mês'], 'vendedores' => ['fa-user-tie', 'Vendedores', count(array_filter($vendedores, fn($v) => !$v['Inativo']))],
                        'metas' => ['fa-bullseye', 'Metas do mês'], 'config' => ['fa-gear', 'Configuração']] as $k => $t): ?>
        <button type="button" class="cm-tab <?= $abaAtiva === $k ? 'active' : '' ?>" data-aba="<?= $k ?>" onclick="trocarAba('<?= $k ?>')">
            <i class="fa-solid <?= $t[0] ?>"></i> <?= $t[1] ?><?php if (isset($t[2])): ?> <span class="cm-tab-count"><?= $t[2] ?></span><?php endif; ?>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- ══ PAINEL ══ -->
    <div class="cm-pane <?= $abaAtiva === 'painel' ? 'active' : '' ?>" id="pane-painel">
        <div class="cm-regra"><i class="fa-solid fa-circle-info"></i>
            <span>Comissão sobre o <b>valor total do pedido</b>. Entram pedidos com status <b><?= htmlspecialchars($statusTxt) ?></b>, pela <b><?= $cfgCom['dataBase'] === 'DataPgto' ? 'data de pagamento' : 'data do pedido' ?></b>. Pedido excluído sai do cálculo automaticamente.
            <a href="#" onclick="trocarAba('config');return false;">Alterar</a></span></div>

        <?php if (!$vendedores): ?>
            <div class="section-card"><div class="section-card-body">
                <div class="empty-state"><i class="fa-solid fa-user-tie"></i><h3>Nenhum vendedor cadastrado</h3>
                    <p>Cadastre os vendedores, defina o % de comissão e a meta, e depois informe o vendedor em cada pedido.</p>
                    <button type="button" class="btn btn-accent" onclick="abrirVendedor()"><i class="fa-solid fa-plus"></i> Cadastrar vendedor</button></div>
            </div></div>
        <?php else: ?>
        <div class="cm-cards">
            <?php $pos = 0; foreach ($resumo['linhas'] as $l): $pos++;
                $pct = $l['percMeta']; $cls = $pct === null ? 'none' : ($pct >= 100 ? 'ok' : ($pct >= 60 ? 'mid' : 'low')); ?>
            <div class="cm-card <?= $l['bateuMeta'] ? 'bateu' : '' ?>" onclick="verPedidos(<?= $l['id'] ?>, <?= htmlspecialchars(json_encode($l['Nome']), ENT_QUOTES) ?>)">
                <div class="cm-card-head">
                    <div class="cm-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($l['Nome'], 0, 1))) ?></div>
                    <div class="cm-card-nome">
                        <b><?= htmlspecialchars($l['Nome']) ?><?php if ($l['Inativo']): ?> <span class="badge badge-muted">Inativo</span><?php endif; ?></b>
                        <span><?= $l['pedidos'] ?> pedido(s) · comissão <?= cmPerc($l['percAplicado']) ?><?= $l['qtdManual'] ? ' · ' . $l['qtdManual'] . ' manual' : '' ?><?= ($l['bateuMeta'] && $l['percAcimaMeta'] !== null) ? ' (meta batida)' : '' ?></span>
                    </div>
                    <?php if ($pos <= 3 && $l['total'] > 0): ?><span class="cm-rank r<?= $pos ?>"><?= $pos ?>º</span><?php endif; ?>
                </div>
                <div class="cm-card-vals">
                    <div><span>Vendido</span><strong><?= $naoVerFin ? '•••' : cmMoeda($l['total']) ?></strong></div>
                    <div><span>Comissão</span><strong class="cm-com"><?= $naoVerFin ? '•••' : cmMoeda($l['comissao']) ?></strong></div>
                </div>
                <div class="cm-meta <?= $cls ?>">
                    <?php if ($l['meta'] > 0): ?>
                    <div class="cm-meta-top"><span>Meta <?= $naoVerFin ? '' : cmMoeda($l['meta']) ?></span><b><?= number_format($pct, 1, ',', '.') ?>%</b></div>
                    <div class="cm-bar"><span style="width:<?= min(100, $pct) ?>%"></span></div>
                    <div class="cm-meta-sub"><?= $l['bateuMeta'] ? '<i class="fa-solid fa-trophy"></i> Meta atingida!' : ('Faltam ' . ($naoVerFin ? '—' : cmMoeda($l['falta']))) ?>
                        <?php if (!$l['bateuMeta'] && $l['percAcimaMeta'] !== null): ?> para comissão de <?= cmPerc($l['percAcimaMeta']) ?><?php endif; ?></div>
                    <?php else: ?>
                    <div class="cm-meta-sub"><i class="fa-regular fa-circle"></i> Sem meta definida para o mês · <a href="#" onclick="event.stopPropagation();trocarAba('metas');return false;">definir</a></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php if ($resumo['semVendedor']['pedidos'] > 0): ?>
        <div class="cm-semvend"><i class="fa-solid fa-triangle-exclamation"></i>
            <span><b><?= $resumo['semVendedor']['pedidos'] ?> pedido(s)</b> do mês<?= $naoVerFin ? '' : ' (' . cmMoeda($resumo['semVendedor']['total']) . ')' ?> estão <b>sem vendedor</b> e não geram comissão.</span>
            <a class="btn btn-outline btn-sm" href="/gerencial/Pedidos?vendedor=-1&dataInicial=<?= $resumo['inicio'] ?>&dataFinal=<?= $resumo['fim'] ?>&status=&cliente=&repasse=&CondPgto=&statusProcesso=0&pedido=&placa="><i class="fa-solid fa-list"></i> Ver pedidos</a></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-table-list"></i></div>
                <div><h3>Resumo por vendedor — <?= $mesesNome[$mes] ?>/<?= $ano ?></h3><p>Clique em um vendedor para ver os pedidos que compõem a comissão</p></div>
            </div>
            <div class="table-wrapper">
                <table class="data-table cm-table">
                    <thead><tr><th>Vendedor</th><th class="num">Pedidos</th><th class="num">Vendido</th><th class="num">Meta</th><th style="width:200px">Atingimento</th><th class="num">% aplicado</th><th class="num">Comissão</th></tr></thead>
                    <tbody>
                    <?php foreach ($resumo['linhas'] as $l): $pct = $l['percMeta']; ?>
                        <tr onclick="verPedidos(<?= $l['id'] ?>, <?= htmlspecialchars(json_encode($l['Nome']), ENT_QUOTES) ?>)" style="cursor:pointer">
                            <td class="cm-nome"><?= htmlspecialchars($l['Nome']) ?></td>
                            <td class="num"><?= $l['pedidos'] ?></td>
                            <td class="num"><?= $naoVerFin ? '•••' : cmMoeda($l['total']) ?></td>
                            <td class="num"><?= $l['meta'] > 0 ? ($naoVerFin ? '•••' : cmMoeda($l['meta'])) : '—' ?></td>
                            <td><?php if ($pct !== null): ?><div class="cm-prog <?= $pct >= 100 ? 'ok' : ($pct >= 60 ? 'mid' : 'low') ?>"><div class="cm-bar"><span style="width:<?= min(100, $pct) ?>%"></span></div><b><?= number_format($pct, 1, ',', '.') ?>%</b></div><?php else: ?><span class="muted">sem meta</span><?php endif; ?></td>
                            <td class="num"><?= cmPerc($l['percAplicado']) ?></td>
                            <td class="num cm-com"><?= $naoVerFin ? '•••' : cmMoeda($l['comissao']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <?php if ($resumo['linhas'] && !$naoVerFin): ?>
                    <tfoot><tr><td>Total</td><td class="num"><?= array_sum(array_column($resumo['linhas'], 'pedidos')) ?></td><td class="num"><?= cmMoeda($totVendido) ?></td><td class="num"><?= cmMoeda($totMeta) ?></td><td></td><td></td><td class="num cm-com"><?= cmMoeda($totComissao) ?></td></tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ══ VENDEDORES ══ -->
    <div class="cm-pane <?= $abaAtiva === 'vendedores' ? 'active' : '' ?>" id="pane-vendedores">
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-user-tie"></i></div>
                <div><h3>Cadastro de vendedores</h3><p>% de comissão, meta padrão e usuário do sistema vinculado</p></div>
                <div class="sc-actions"><button type="button" class="btn btn-accent btn-sm" onclick="abrirVendedor()"><i class="fa-solid fa-plus"></i> Novo vendedor</button></div>
            </div>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>Nome</th><th>Contato</th><th class="num">Comissão</th><th class="num">Ao bater a meta</th><th class="num">Meta padrão</th><th>Usuário vinculado</th><th>Situação</th><th style="width:90px"></th></tr></thead>
                    <tbody>
                    <?php if (!$vendedores): ?>
                        <tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-user-tie"></i><h3>Nenhum vendedor</h3><p>Clique em "Novo vendedor" para começar.</p></div></td></tr>
                    <?php endif; foreach ($vendedores as $v): ?>
                        <tr class="<?= $v['Inativo'] ? 'cm-inativo' : '' ?>" ondblclick='abrirVendedor(<?= htmlspecialchars(json_encode($v), ENT_QUOTES) ?>)'>
                            <td class="cm-nome"><?= htmlspecialchars($v['Nome']) ?><?php if ($v['Documento']): ?><small><?= htmlspecialchars($v['Documento']) ?></small><?php endif; ?></td>
                            <td class="muted"><?= htmlspecialchars(trim(($v['Telefone'] ?? '') . ($v['Telefone'] && $v['Email'] ? ' · ' : '') . ($v['Email'] ?? ''))) ?: '—' ?></td>
                            <td class="num"><b><?= cmPerc($v['PercComissao']) ?></b></td>
                            <td class="num"><?= $v['PercComissaoMeta'] !== null ? cmPerc($v['PercComissaoMeta']) : '<span class="muted">mesmo %</span>' ?></td>
                            <td class="num"><?= (float)$v['MetaMensal'] > 0 ? cmMoeda($v['MetaMensal']) : '—' ?></td>
                            <td><?= $v['UsuarioNome'] ? '<span class="badge badge-accent"><i class="fa-solid fa-link"></i> ' . htmlspecialchars($v['UsuarioNome']) . '</span>' : '<span class="muted">—</span>' ?></td>
                            <td><span class="badge <?= $v['Inativo'] ? 'badge-muted' : 'badge-success' ?>"><?= $v['Inativo'] ? 'Inativo' : 'Ativo' ?></span></td>
                            <td class="nowrap text-right">
                                <button type="button" class="btn-row" title="Editar" onclick='abrirVendedor(<?= htmlspecialchars(json_encode($v), ENT_QUOTES) ?>)'><i class="fa-solid fa-pen"></i></button>
                                <button type="button" class="btn-row danger" title="Excluir" onclick='excluirVendedor(<?= (int)$v['id'] ?>, <?= htmlspecialchars(json_encode($v['Nome']), ENT_QUOTES) ?>)'><i class="fa-solid fa-trash"></i></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ══ METAS ══ -->
    <div class="cm-pane <?= $abaAtiva === 'metas' ? 'active' : '' ?>" id="pane-metas">
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-bullseye"></i></div>
                <div><h3>Metas de <?= $mesesNome[$mes] ?>/<?= $ano ?></h3><p>Deixe em branco para usar o padrão do cadastro do vendedor</p></div>
                <div class="sc-actions"><button type="button" class="btn btn-outline btn-sm" onclick="copiarMetas()"><i class="fa-regular fa-copy"></i> Copiar do mês anterior</button></div>
            </div>
            <?php $ativos = array_filter($vendedores, fn($v) => !$v['Inativo']); ?>
            <div class="table-wrapper">
                <table class="data-table cm-metas-tab">
                    <thead><tr><th>Vendedor</th><th>Meta do mês</th><th>Comissão</th><th>Ao bater a meta</th><th class="num">Vendido até agora</th></tr></thead>
                    <tbody>
                    <?php if (!$ativos): ?>
                        <tr><td colspan="5"><div class="empty-state"><i class="fa-solid fa-bullseye"></i><h3>Nenhum vendedor ativo</h3><p>Cadastre vendedores para definir metas.</p></div></td></tr>
                    <?php endif;
                    $vendidoPor = array_column($resumo['linhas'], 'total', 'id');
                    foreach ($ativos as $v): $mm = $metasMes[(int)$v['id']] ?? null; ?>
                        <tr data-id="<?= (int)$v['id'] ?>">
                            <td class="cm-nome"><?= htmlspecialchars($v['Nome']) ?><?php if ($mm): ?><small class="cm-perso"><i class="fa-solid fa-pen-to-square"></i> personalizada no mês</small><?php endif; ?></td>
                            <td><div class="cm-input-ad cm-pre"><span>R$</span><input type="text" class="form-control cm-in" data-k="ValorMeta" data-mask="moeda" inputmode="numeric" value="<?= $mm ? cmNumIn($mm['ValorMeta']) : '' ?>" placeholder="<?= cmNumIn($v['MetaMensal']) ?: '0,00' ?>"></div></td>
                            <td><div class="cm-input-ad"><input type="text" class="form-control cm-in" data-k="PercComissao" data-mask="perc" inputmode="decimal" value="<?= $mm && $mm['PercComissao'] !== null ? cmNumIn($mm['PercComissao']) : '' ?>" placeholder="<?= cmNumIn($v['PercComissao']) ?>"><span>%</span></div></td>
                            <td><div class="cm-input-ad"><input type="text" class="form-control cm-in" data-k="PercComissaoMeta" data-mask="perc" inputmode="decimal" value="<?= $mm && $mm['PercComissaoMeta'] !== null ? cmNumIn($mm['PercComissaoMeta']) : '' ?>" placeholder="<?= $v['PercComissaoMeta'] !== null ? cmNumIn($v['PercComissaoMeta']) : 'mesmo %' ?>"><span>%</span></div></td>
                            <td class="num"><?= $naoVerFin ? '•••' : cmMoeda($vendidoPor[(int)$v['id']] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($ativos): ?>
            <div class="section-card-footer"><button type="button" class="btn btn-accent" onclick="salvarMetas(this)"><i class="fa-solid fa-floppy-disk"></i> Salvar metas do mês</button></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ══ CONFIGURAÇÃO ══ -->
    <div class="cm-pane <?= $abaAtiva === 'config' ? 'active' : '' ?>" id="pane-config">
        <form class="section-card cm-config" onsubmit="salvarConfig(event)">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-gear"></i></div>
                <div><h3>Regras de cálculo da comissão</h3><p>Valem para o painel e para o relatório de comissão</p></div>
            </div>
            <div class="section-card-body">
                <label class="form-label">Quais status de pedido somam comissão?</label>
                <div class="cm-status-grid">
                    <?php $descSt = [0 => 'Pedido lançado, ainda não pago (prazo)', 1 => 'Pedido quitado', 2 => 'Proposta ainda não aprovada', 3 => 'Débito em aberto do cliente', 4 => 'Débito já quitado'];
                    foreach (COMISSAO_STATUS_NOMES as $k => $n): ?>
                    <label class="cm-status">
                        <input type="checkbox" name="status[]" value="<?= $k ?>" <?= in_array($k, $cfgCom['status'], true) ? 'checked' : '' ?>>
                        <div><b><?= $n ?></b><span><?= $descSt[$k] ?></span></div>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="form-hint">Exemplo: para pagar comissão só do que já foi recebido, deixe marcado apenas <b>Pago</b> e <b>Débito Pago</b>.</div>

                <label class="form-label" style="margin-top:18px">Mês da comissão pela</label>
                <div class="cm-status-grid cm-2">
                    <label class="cm-status"><input type="radio" name="dataBase" value="Data" <?= $cfgCom['dataBase'] === 'Data' ? 'checked' : '' ?>>
                        <div><b>Data do pedido</b><span>A venda conta no mês em que o pedido foi lançado</span></div></label>
                    <label class="cm-status"><input type="radio" name="dataBase" value="DataPgto" <?= $cfgCom['dataBase'] === 'DataPgto' ? 'checked' : '' ?>>
                        <div><b>Data do pagamento</b><span>A venda conta no mês em que foi paga (pedidos sem pagamento não entram)</span></div></label>
                </div>
                <div class="cm-regra" style="margin-top:18px"><i class="fa-solid fa-circle-info"></i>
                    <span>A comissão é sempre calculada sobre o <b>valor total do pedido</b>. Se o pedido for excluído ou mudar para um status não marcado acima, ele sai da comissão automaticamente.</span></div>
            </div>
            <div class="section-card-footer"><button type="submit" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar configuração</button></div>
        </form>
    </div>
</div>

<!-- ══ Modal: vendedor ══ -->
<div class="modal-backdrop" id="cmVendModal">
    <div class="modal-box modal-lg cm-vend-box">
        <button type="button" class="modal-close" onclick="AdModal.close('cmVendModal')"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-solid fa-user-tie"></i></div>
            <div><div class="modal-title" id="cmVendTit">Novo vendedor</div><div class="modal-subtitle">Dados, comissão e meta padrão</div></div>
        </div>
        <form id="cmVendForm" onsubmit="salvarVendedor(event)">
            <input type="hidden" name="id" id="vId">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group col-8"><label class="form-label">Nome *</label><input type="text" name="Nome" id="vNome" class="form-control" required maxlength="150"></div>
                    <div class="form-group col-4"><label class="form-label">CPF / CNPJ</label><input type="text" name="Documento" id="vDoc" class="form-control" maxlength="18" inputmode="numeric" placeholder="000.000.000-00"></div>
                    <div class="form-group col-6"><label class="form-label">Telefone</label><input type="text" name="Telefone" id="vTel" class="form-control" maxlength="15" inputmode="tel" placeholder="(00) 00000-0000"></div>
                    <div class="form-group col-6"><label class="form-label">E-mail</label><input type="email" name="Email" id="vEmail" class="form-control" maxlength="150"></div>
                </div>
                <div class="cm-modal-sec"><i class="fa-solid fa-percent"></i> Comissão e meta</div>
                <div class="form-grid">
                    <div class="form-group col-4"><label class="form-label">Comissão</label><div class="cm-input-ad"><input type="text" name="PercComissao" id="vPerc" class="form-control" inputmode="decimal" placeholder="Opcional" data-mask="perc"><span>%</span></div></div>
                    <div class="form-group col-4"><label class="form-label">Meta mensal padrão</label><div class="cm-input-ad cm-pre"><span>R$</span><input type="text" name="MetaMensal" id="vMeta" class="form-control" inputmode="numeric" placeholder="0,00" data-mask="moeda"></div></div>
                    <div class="form-group col-4"><label class="form-label">% ao bater a meta</label><div class="cm-input-ad"><input type="text" name="PercComissaoMeta" id="vPercMeta" class="form-control" inputmode="decimal" placeholder="Vazio = mesmo %" data-mask="perc"><span>%</span></div></div>
                    <div class="form-group col-12"><div class="form-hint" id="vSimula"></div></div>
                </div>
                <div class="cm-modal-sec"><i class="fa-solid fa-cash-register"></i> Lançamento no caixa</div>
                <div class="form-grid">
                    <div class="form-group col-12">
                        <label class="form-label">Tipo de despesa da comissão</label>
                        <input type="hidden" name="idTipoDespesa" id="vTipoDesp">
                        <div class="ad-lookup">
                            <input type="text" id="vTipoDespNome" readonly placeholder="Nenhum (não lança no caixa)" onclick="pesquisarTipoDespesa()">
                            <button type="button" title="Limpar" onclick="limparTipoDespesa()"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarTipoDespesa()"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                        <div class="form-hint">Se informado, cada pedido deste vendedor lança a comissão como <b>saída</b> no boletim de caixa, vinculada ao pedido.</div>
                    </div>
                </div>
                <div class="cm-modal-sec"><i class="fa-solid fa-link"></i> Vínculo com usuário</div>
                <div class="form-grid">
                    <div class="form-group col-8">
                        <label class="form-label">Usuário do sistema</label>
                        <input type="hidden" name="idUser" id="vUser">
                        <div class="ad-lookup">
                            <input type="text" id="vUserNome" readonly placeholder="Nenhum (opcional)" onclick="pesquisarUsuario()">
                            <button type="button" title="Limpar" onclick="document.getElementById('vUser').value='';document.getElementById('vUserNome').value='';"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarUsuario()"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                        <div class="form-hint">Quando este usuário lançar um pedido, ele já vem como vendedor.</div>
                    </div>
                    <div class="form-group col-4"><label class="form-label">Situação</label>
                        <select name="Inativo" id="vInativo" class="form-control"><option value="0">Ativo</option><option value="1">Inativo</option></select></div>
                    <div class="form-group col-12"><label class="form-label">Observação</label><textarea name="Obs" id="vObs" class="form-control" rows="2" maxlength="500"></textarea></div>
                </div>
                <div class="crm-cfg-msg" id="vMsg"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="AdModal.close('cmVendModal')">Cancelar</button>
                <button type="submit" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> Salvar vendedor</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ Modal: pedidos do vendedor ══ -->
<div class="modal-backdrop" id="cmPedModal">
    <div class="modal-box modal-lg cm-ped-box">
        <button type="button" class="modal-close" onclick="AdModal.close('cmPedModal')"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-solid fa-receipt"></i></div>
            <div><div class="modal-title" id="cmPedTit"></div><div class="modal-subtitle"><?= $mesesNome[$mes] ?>/<?= $ano ?> · pedidos que entram na comissão</div></div>
        </div>
        <div class="modal-body" id="cmPedBody"></div>
    </div>
</div>

<script>
var CM = { mes: <?= $mes ?>, ano: <?= $ano ?>, naoVerFin: <?= $naoVerFin ? 'true' : 'false' ?> };
var tiposDespesaData = <?= json_encode(array_map(fn($t) => ['id' => (int)$t['id'], 'Descricao' => $t['Descricao'], 'Acao' => (int)$t['Acao']], $tiposDespesa), JSON_UNESCAPED_UNICODE) ?>;
var usuariosData = <?= json_encode(array_map(fn($u) => ['id' => (int)$u['id'], 'Nome' => $u['Nome']], $usuarios ?: []), JSON_UNESCAPED_UNICODE) ?>;
function brl(v){ return 'R$ ' + Number(v||0).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}); }
function esc(t){ return (window.AdSearch && AdSearch.esc) ? AdSearch.esc(t) : String(t||'').replace(/[&<>"]/g, function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];}); }
function cmPost(fd){ return fetch(location.pathname + location.search, { method:'POST', body:fd, credentials:'same-origin' }).then(function(r){ return r.json(); }); }
function aviso(t,m){ AdConfirm.open({ variant:'accent', icon:'fa-circle-info', title:t, message:m, confirmText:'OK', cancelText:'Fechar' }); }

function trocarAba(a){
    document.querySelectorAll('.cm-pane').forEach(function(p){ p.classList.toggle('active', p.id==='pane-'+a); });
    document.querySelectorAll('.cm-tab').forEach(function(t){ t.classList.toggle('active', t.dataset.aba===a); });
    history.replaceState(null,'','?url=gerencial/Comissoes&aba='+a+'&mes='+CM.mes+'&ano='+CM.ano);
    document.querySelectorAll('.cm-mes-nav a').forEach(function(l){ l.href=l.href.replace(/aba=[a-z]+/,'aba='+a); });
}

/* ── Máscaras: CPF/CNPJ automático e telefone ── */
function mascaraDoc(v){
    var d=String(v||'').replace(/\D/g,'').slice(0,14);
    if(d.length<=11) return d.replace(/(\d{3})(\d)/,'$1.$2').replace(/(\d{3})(\d)/,'$1.$2').replace(/(\d{3})(\d{1,2})$/,'$1-$2');
    return d.replace(/^(\d{2})(\d)/,'$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/,'$1.$2.$3').replace(/\.(\d{3})(\d)/,'.$1/$2').replace(/(\d{4})(\d{1,2})$/,'$1-$2');
}
function mascaraTel(v){
    var d=String(v||'').replace(/\D/g,'').slice(0,11);
    if(d.length<=2) return d.length?'('+d:'';
    if(d.length<=6) return '('+d.slice(0,2)+') '+d.slice(2);
    if(d.length<=10) return '('+d.slice(0,2)+') '+d.slice(2,6)+'-'+d.slice(6);
    return '('+d.slice(0,2)+') '+d.slice(2,7)+'-'+d.slice(7);
}
document.getElementById('vDoc').addEventListener('input', function(){
    this.value=mascaraDoc(this.value);
    this.placeholder='000.000.000-00';
});
document.getElementById('vTel').addEventListener('input', function(){ this.value=mascaraTel(this.value); });

/* Dinheiro: digita só números e vai formando 1.234,56 (centavos à direita) */
function mascaraMoeda(v){
    var d=String(v||'').replace(/\D/g,'').replace(/^0+(?=\d)/,'').slice(0,13);
    if(!d) return '';
    while(d.length<3) d='0'+d;
    var int=d.slice(0,-2).replace(/\B(?=(\d{3})+(?!\d))/g,'.');
    return int+','+d.slice(-2);
}
/* Percentual: números com até 2 casas após a vírgula, máximo 100 */
function mascaraPerc(v){
    v=String(v||'').replace(/\./g,',').replace(/[^\d,]/g,'');
    var p=v.split(','); var r=p[0].slice(0,3)+(p.length>1?','+p.slice(1).join('').slice(0,2):'');
    var n=parseFloat(r.replace(',','.')); if(n>100) r='100';
    return r;
}
function aplicaMascaras(raiz){
    (raiz||document).querySelectorAll('[data-mask=moeda]').forEach(function(el){
        if(el.dataset.mk) return; el.dataset.mk=1;
        el.addEventListener('input', function(){ this.value=mascaraMoeda(this.value); });
    });
    (raiz||document).querySelectorAll('[data-mask=perc]').forEach(function(el){
        if(el.dataset.mk) return; el.dataset.mk=1;
        el.addEventListener('input', function(){ this.value=mascaraPerc(this.value); });
    });
}
document.addEventListener('DOMContentLoaded', function(){ aplicaMascaras(); });
aplicaMascaras();
function docValido(v){
    var d=String(v||'').replace(/\D/g,''); if(!d) return true;
    if(/^(\d)\1+$/.test(d)) return false;
    if(d.length===11){ var s=0,r; for(var i=0;i<9;i++) s+=d[i]*(10-i); r=(s*10)%11%10; if(r!=d[9]) return false;
        s=0; for(i=0;i<10;i++) s+=d[i]*(11-i); r=(s*10)%11%10; return r==d[10]; }
    if(d.length===14){ var calc=function(n){ var p=n===12?[5,4,3,2,9,8,7,6,5,4,3,2]:[6,5,4,3,2,9,8,7,6,5,4,3,2], s=0; for(var i=0;i<n;i++) s+=d[i]*p[i]; var r=s%11; return r<2?0:11-r; };
        return calc(12)==d[12] && calc(13)==d[13]; }
    return false;
}

/* ── Vendedor ── */
function fmt(v){ return v===null||v===undefined||v==='' ? '' : Number(v).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}); }
function abrirVendedor(v){
    v = v || {};
    document.getElementById('cmVendTit').textContent = v.id ? 'Editar vendedor' : 'Novo vendedor';
    document.getElementById('vId').value = v.id || '';
    document.getElementById('vNome').value = v.Nome || '';
    document.getElementById('vDoc').value = mascaraDoc(v.Documento || '');
    document.getElementById('vTel').value = mascaraTel(v.Telefone || '');
    document.getElementById('vEmail').value = v.Email || '';
    document.getElementById('vPerc').value = (v.id && Number(v.PercComissao) > 0) ? fmt(v.PercComissao).replace(/,00$/,'') : '';
    document.getElementById('vMeta').value = v.id && Number(v.MetaMensal) > 0 ? fmt(v.MetaMensal) : '';
    document.getElementById('vPercMeta').value = v.PercComissaoMeta != null ? fmt(v.PercComissaoMeta) : '';
    document.getElementById('vUser').value = v.idUser || '';
    document.getElementById('vUserNome').value = v.UsuarioNome || '';
    document.getElementById('vTipoDesp').value = v.idTipoDespesa || '';
    document.getElementById('vTipoDespNome').value = v.TipoDespesaNome || '';
    document.getElementById('vInativo').value = Number(v.Inativo) ? '1' : '0';   // vem do banco como "0"/"1" (string "0" é truthy no JS)
    document.getElementById('vObs').value = v.Obs || '';
    document.getElementById('vMsg').className='crm-cfg-msg'; document.getElementById('vMsg').textContent='';
    simular();
    AdModal.open('cmVendModal');
    setTimeout(function(){ document.getElementById('vNome').focus(); }, 150);
}
function num(v){ v=String(v||'').trim(); if(!v) return null; if(v.indexOf(',')>=0) v=v.replace(/\./g,'').replace(',','.'); var n=parseFloat(v); return isNaN(n)?null:n; }
function simular(){
    var p=num(document.getElementById('vPerc').value), m=num(document.getElementById('vMeta').value), pm=num(document.getElementById('vPercMeta').value), el=document.getElementById('vSimula');
    if(p===null){ el.innerHTML='<i class="fa-solid fa-circle-info"></i> Sem % padrão: a comissão será informada em cada pedido (em R$ ou %).'; return; }
    var ex = m || 10000, t = '<i class="fa-solid fa-calculator"></i> Exemplo: vendendo '+brl(ex)+' no mês, a comissão é <b>'+brl(ex*p/100)+'</b>';
    if(m && pm!==null) t += '; ao bater a meta de '+brl(m)+' passa a <b>'+pm.toLocaleString('pt-BR')+'%</b> sobre o total ('+brl(m*pm/100)+').';
    el.innerHTML = t + (m && pm!==null ? '' : '.');
}
['vPerc','vMeta','vPercMeta'].forEach(function(id){ document.getElementById(id).addEventListener('input', simular); });
function limparTipoDespesa(){ document.getElementById('vTipoDesp').value=''; document.getElementById('vTipoDespNome').value=''; }
function pesquisarTipoDespesa(){
    AdSearch.open({ title:'Tipo de despesa da comissão', subtitle:'Conta usada para lançar a comissão no boletim de caixa', icon:'fa-file-invoice-dollar',
        placeholder:'Pesquisar conta...', avatar:false, items: tiposDespesaData, searchKeys:['Descricao'],
        columns:[{key:'Descricao',label:'Conta',main:true},
                 {key:'Acao',label:'Tipo',width:'110px',align:'center',render:function(a){ return a===-1?'<span class="badge badge-danger">Saída</span>':(a===1?'<span class="badge badge-success">Entrada</span>':'<span class="badge badge-muted">Ajuste</span>'); }}],
        allowClear: !!document.getElementById('vTipoDesp').value, onClear: limparTipoDespesa,
        onSelect:function(t){ document.getElementById('vTipoDesp').value=t.id; document.getElementById('vTipoDespNome').value=t.Descricao; } });
}
function pesquisarUsuario(){
    AdSearch.open({ title:'Vincular usuário', subtitle:'Usuário do sistema que é este vendedor', icon:'fa-user',
        items: usuariosData, columns:[{key:'Nome',label:'Usuário',main:true}], searchKeys:['Nome'],
        onSelect:function(u){ document.getElementById('vUser').value=u.id; document.getElementById('vUserNome').value=u.Nome; } });
}
function salvarVendedor(ev){
    ev.preventDefault();
    var form=ev.target, btn=form.querySelector('button[type=submit]'), msg=document.getElementById('vMsg'), txt=btn.innerHTML;
    var docEl=document.getElementById('vDoc'), dd=docEl.value.replace(/\D/g,'');
    if(dd && ((dd.length!==11 && dd.length!==14) || !docValido(dd))){
        msg.className='crm-cfg-msg err'; msg.innerHTML='<i class="fa-solid fa-circle-xmark"></i> '+(dd.length===14?'CNPJ':'CPF')+' inválido. Confira os números.'; docEl.focus(); return;
    }
    var tl=document.getElementById('vTel').value.replace(/\D/g,'');
    if(tl && tl.length<10){ msg.className='crm-cfg-msg err'; msg.innerHTML='<i class="fa-solid fa-circle-xmark"></i> Telefone incompleto: informe DDD + número.'; document.getElementById('vTel').focus(); return; }
    var fd=new FormData(form); fd.append('acao','salvarVendedor');
    btn.disabled=true; btn.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Salvando...';
    cmPost(fd).then(function(r){
        btn.disabled=false; btn.innerHTML=txt;
        if(!r.ok){ msg.className='crm-cfg-msg err'; msg.innerHTML='<i class="fa-solid fa-circle-xmark"></i> '+esc(r.erro); return; }
        location.href='?url=gerencial/Comissoes&aba=vendedores&mes='+CM.mes+'&ano='+CM.ano;
    }).catch(function(e){ btn.disabled=false; btn.innerHTML=txt; msg.className='crm-cfg-msg err'; msg.textContent=e.message; });
}
function excluirVendedor(id, nome){
    AdConfirm.open({ variant:'danger', icon:'fa-trash', title:'Excluir vendedor?',
        message:'"'+nome+'" será excluído. Se ele tiver pedidos, será apenas inativado para manter o histórico de comissões.',
        confirmText:'Excluir', cancelText:'Cancelar',
        onConfirm:function(){ var fd=new FormData(); fd.append('acao','excluirVendedor'); fd.append('id',id);
            cmPost(fd).then(function(r){ if(!r.ok){ aviso('Atenção', r.erro); return; }
                if(r.inativado){ AdConfirm.open({ variant:'accent', icon:'fa-user-slash', title:'Vendedor inativado', message:r.msg, confirmText:'OK', cancelText:'Fechar',
                    onConfirm:function(){ location.reload(); }, onCancel:function(){ location.reload(); } }); }
                else location.reload(); }); } });
}

/* ── Metas ── */
function salvarMetas(btn){
    var linhas={};
    document.querySelectorAll('#pane-metas tr[data-id]').forEach(function(tr){
        var o={}; tr.querySelectorAll('.cm-in').forEach(function(i){ o[i.dataset.k]=i.value.trim(); });
        if(o.ValorMeta!=='' || o.PercComissao!=='' || o.PercComissaoMeta!=='') linhas[tr.dataset.id]=o;
    });
    if(!Object.keys(linhas).length){ aviso('Nada para salvar','Preencha a meta ou o % de pelo menos um vendedor. Campos vazios usam o padrão do cadastro.'); return; }
    var fd=new FormData(); fd.append('acao','salvarMetas'); fd.append('ano',CM.ano); fd.append('mes',CM.mes); fd.append('linhas',JSON.stringify(linhas));
    var txt=btn.innerHTML; btn.disabled=true; btn.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Salvando...';
    cmPost(fd).then(function(r){ btn.disabled=false; btn.innerHTML=txt; if(!r.ok){ aviso('Erro', r.erro); return; } location.href='?url=gerencial/Comissoes&aba=painel&mes='+CM.mes+'&ano='+CM.ano; });
}
function copiarMetas(){
    var fd=new FormData(); fd.append('acao','copiarMetas'); fd.append('ano',CM.ano); fd.append('mes',CM.mes);
    cmPost(fd).then(function(r){ if(!r.ok){ aviso('Copiar metas', r.erro); return; } location.reload(); });
}

/* ── Configuração ── */
function salvarConfig(ev){
    ev.preventDefault();
    var fd=new FormData(ev.target); fd.append('acao','salvarConfig');
    if(!fd.getAll('status[]').length){ aviso('Escolha os status','Marque pelo menos um status de pedido que soma comissão.'); return; }
    cmPost(fd).then(function(r){ if(!r.ok){ aviso('Erro', r.erro); return; } location.href='?url=gerencial/Comissoes&aba=painel&mes='+CM.mes+'&ano='+CM.ano; });
}

/* ── Pedidos do vendedor ── */
function verPedidos(id, nome){
    document.getElementById('cmPedTit').textContent = nome;
    var body=document.getElementById('cmPedBody');
    body.innerHTML='<div class="cm-loading"><i class="fa-solid fa-circle-notch fa-spin"></i> Carregando pedidos...</div>';
    CM_PED.lista=[]; AdModal.open('cmPedModal');
    var fd=new FormData(); fd.append('acao','pedidosVendedor'); fd.append('id',id); fd.append('mes',CM.mes); fd.append('ano',CM.ano);
    cmPost(fd).then(function(r){
        if(!r.ok){ body.textContent=r.erro; return; }
        if(!r.pedidos.length){ body.innerHTML='<div class="empty-state"><i class="fa-solid fa-receipt"></i><h3>Nenhum pedido no mês</h3><p>Os pedidos com este vendedor aparecem aqui.</p></div>'; return; }
        CM_PED.lista=r.pedidos; CM_PED.pag=0; cmPedRender();
    });
}
var CM_PED={lista:[], pag:0, porPag:10};
function cmPedPag(d){ var tp=Math.ceil(CM_PED.lista.length/CM_PED.porPag); CM_PED.pag=Math.max(0,Math.min(tp-1,CM_PED.pag+d)); cmPedRender(); }
function cmPedRender(){
    var body=document.getElementById('cmPedBody'), r={pedidos:CM_PED.lista};
    var tp=Math.ceil(r.pedidos.length/CM_PED.porPag), ini=CM_PED.pag*CM_PED.porPag, fim=Math.min(ini+CM_PED.porPag, r.pedidos.length);
    var tot=0, cls={0:'badge-warning',1:'badge-success',2:'badge-muted',3:'badge-danger',4:'badge-info'};
    r.pedidos.forEach(function(p){ tot+=p.total; });
    var h='<div class="table-wrapper cm-ped-scroll"><table class="data-table"><thead><tr><th>Pedido</th><th>Data</th><th>Cliente</th><th>Placa</th><th>Status</th><th class="num">Total</th><th class="num">Comissão</th></tr></thead><tbody>';
        r.pedidos.slice(ini,fim).forEach(function(p){
            h+='<tr onclick="window.open(\'/gerencial/Pedido?id='+p.id+'\',\'_blank\')" style="cursor:pointer"><td><b>#'+p.id+'</b></td><td>'+p.data+'</td><td>'+esc(p.cliente)+'</td><td class="mono">'+esc(p.placa||'—')+'</td><td><span class="badge '+(cls[p.st]||'badge-muted')+'">'+esc(p.status)+'</span></td><td class="num">'+(CM.naoVerFin?'•••':brl(p.total))+'</td><td class="num">'+(p.manual===null?'<span class="muted">auto</span>':(CM.naoVerFin?'•••':'<b>'+brl(p.manual)+'</b> <span class="badge badge-accent">manual</span>'))+'</td></tr>'; });
        h+='</tbody>'+(CM.naoVerFin?'':'<tfoot><tr><td colspan="5">'+r.pedidos.length+' pedido(s)</td><td class="num">'+brl(tot)+'</td><td></td></tr></tfoot>')+'</table></div>';
    if(tp>1){
        h+='<div class="cm-ped-pag">'
          +'<button type="button" class="btn btn-outline btn-sm" onclick="cmPedPag(-'+tp+')" '+(CM_PED.pag===0?'disabled':'')+' title="Primeira"><i class="fa-solid fa-angles-left"></i></button>'
          +'<button type="button" class="btn btn-outline btn-sm" onclick="cmPedPag(-1)" '+(CM_PED.pag===0?'disabled':'')+' title="Anterior"><i class="fa-solid fa-chevron-left"></i></button>'
          +'<span>'+(ini+1)+'–'+fim+' de '+r.pedidos.length+' · página '+(CM_PED.pag+1)+'/'+tp+'</span>'
          +'<button type="button" class="btn btn-outline btn-sm" onclick="cmPedPag(1)" '+(CM_PED.pag>=tp-1?'disabled':'')+' title="Próxima"><i class="fa-solid fa-chevron-right"></i></button>'
          +'<button type="button" class="btn btn-outline btn-sm" onclick="cmPedPag('+tp+')" '+(CM_PED.pag>=tp-1?'disabled':'')+' title="Última"><i class="fa-solid fa-angles-right"></i></button>'
          +'</div>';
    }
    body.innerHTML=h;
}
document.addEventListener('keydown', function(e){
    var m=document.getElementById('cmPedModal'); if(!m || !m.classList.contains('open') || !CM_PED.lista.length) return;
    if(e.key==='ArrowRight') cmPedPag(1); else if(e.key==='ArrowLeft') cmPedPag(-1);
});
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
