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

$idEmpresa = $_SESSION['idEmpresa'] ?? 0;


if ($_SESSION['usuario_id'] == 0) {
    // Significa que chegou após cadastrar a empresa.

    $sql = "
        SELECT 
            u.id, 
            u.nome, 
            u.senha, 
            u.tipo, 
            u.idEmpresa, 
            u.AdminGeral,
            e.Status,
            e.ValidadePlano,
            e.Email As EmpresaEmail,
            u.Email As UserEmail,
            u.Cargo As Cargo,
            u.NaoVerDadosFinanceiro,
            e.LimiteUsuarios
        FROM user u
        INNER JOIN empresa e ON e.id = u.idEmpresa
        WHERE u.idEmpresa = ?
        LIMIT 1
    ";

    $resultado = ExSqlNET($sql, null, [$_SESSION['idEmpresa']]);
    $usuario = $resultado[0] ?? null;

    if ($usuario) {
        $_SESSION['usuario_id']   = $usuario['id'];
        $_SESSION['usuario_nome'] = $usuario['nome'];
        $_SESSION['usuario_tipo'] = $usuario['tipo'];
        $_SESSION['AdminGeral']   = $usuario['AdminGeral'];
        $_SESSION['usuario_cargo'] = $usuario['Cargo'];
        $_SESSION['usuario_config_NaoVerDadosFinanceiro'] = $usuario['NaoVerDadosFinanceiro'];
        if ($usuario['EmpresaEmail'] == $usuario['UserEmail']){
            $_SESSION['UserAdmin'] = 1;
        }else{
            $_SESSION['UserAdmin'] = 0;
        }

        /* ===== PERMISSÕES DE ACESSO A TELAS ===== */
        $sql = "SELECT pagina FROM userpermissoes WHERE idEmpresa = ? AND idUsuario = ?";
        $permissoes = ExSqlNET($sql,null,[$_SESSION['idEmpresa'],$_SESSION['usuario_id']]);
        $_SESSION['permissoes'] = [];
        if (!empty($permissoes)) {
            foreach ($permissoes as $permissao) {
                $_SESSION['permissoes'][] =
                $permissao['pagina'];
            }
        }
        header("Location: Home");
        exit;
    }else{
        header("Location: Login");
        exit;
    }
}

/* ================= EMPRESA ================= */

$sqlEmpresa = "
    SELECT 
        empresa.Nome,
        Documento,
        planos.Nome As Plano,
        ValidadePlano,
        empresa.MetaMensal,
        empresa.MetaDiaria,
        planos.Valor As ValorPlano,
        id_Asaas,
        Email,
        empresa.Plano As idPlano,
        empresa.Nome as nome,
        empresa.Documento as documento,
        empresa.Email as email,
        empresa.LimiteUsuarios
    FROM empresa
    LEFT JOIN planos on planos.id = empresa.Plano
    WHERE empresa.id = ?
";

$empresa = ExSqlNET($sqlEmpresa, null, [$idEmpresa])[0] ?? null;


/* ================= CONTADORES ================= */


$dadosItensHoje = ExSqlNET(
    "SELECT COUNT(movimentoitem.id) AS Total
FROM movimentoitem
LEFT JOIN movimento on movimento.id = movimentoitem.ControleMovimento
WHERE movimentoitem.idEmpresa = ?
AND DATE(movimento.Data) = CURDATE()",
    null,
    [$idEmpresa]
)[0] ?? [];

$dadosItensMes = ExSqlNET(
    "SELECT COUNT(movimentoitem.id) AS Total
     FROM movimentoitem
     LEFT JOIN movimento 
        ON movimento.id = movimentoitem.ControleMovimento
     WHERE movimentoitem.idEmpresa = ?
     AND MONTH(movimento.Data) = MONTH(CURDATE())
     AND YEAR(movimento.Data) = YEAR(CURDATE())",
    null,
    [$idEmpresa]
)[0] ?? [];


/* ================= SALDO DO DIA ================= */

$dataHoje = date('Y-m-d');

$resumo = ExSqlNET("
    SELECT 
        SUM(CASE WHEN TipoMov = 'ENTRADA' THEN Valor ELSE 0 END) entradas,
        SUM(CASE WHEN TipoMov = 'SAIDA' THEN Valor ELSE 0 END) saidas
    FROM movimentocc
    WHERE idEmpresa = ?
    AND CaixaGeral = 0
    AND DATE(Data) = ?
", null, [$idEmpresa, $dataHoje])[0] ?? [];

$saldo = ($resumo['entradas'] ?? 0) - ($resumo['saidas'] ?? 0);


/* ================= CONTAS A RECEBER ================= */

$totalReceber = ExSqlNET("
SELECT SUM(TotalItem) As Total 
FROM movimentoitem 
LEFT JOIN movimento on movimento.id = movimentoitem.ControleMovimento
WHERE movimento.idEmpresa = ?
AND movimento.Status in (0, 3)
", null, [$idEmpresa])[0] ?? [];


/* ================= METAS ================= */

$metaMensal = (float)($empresa['MetaMensal'] ?? 0);
$metaDiaria = (float)($empresa['MetaDiaria'] ?? 0);


/* ===== FATURAMENTO MÊS ===== */

$faturamentoMes = ExSqlNET("
    SELECT COALESCE(SUM(Valor),0) as Total
    FROM movimentocc
    WHERE idEmpresa = ?
    AND TipoMov = 'ENTRADA'
    AND Descricao = 'LUCRO VENDA PEDIDO'
    AND Data >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
    AND Data < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
", null, [$idEmpresa]);

$faturamentoMes = $faturamentoMes[0]['Total'] ?? 0;


/* ===== FATURAMENTO DIA ===== */


$dataHoje = date('Y-m-d');
// $dataHoje = date('Y-m-d', strtotime('-1 day')); //PARA TESTES

$faturamentoDia = ExSqlNET("
SELECT SUM(Valor) as Total FROM movimentocc
WHERE idEmpresa = ?
AND TipoMov = 'ENTRADA'
AND Descricao = 'LUCRO VENDA PEDIDO'
AND DATE(movimentocc.Data) = ?
", null, [$idEmpresa, $dataHoje])[0]['Total'] ?? 0;

/* ================= CÁLCULOS ================= */

$percMensal = $metaMensal > 0 ? ($faturamentoMes / $metaMensal) * 100 : 0;
$percMensal = min($percMensal, 100);
$faltaMensal = max($metaMensal - $faturamentoMes, 0);

$percDiaria = $metaDiaria > 0 ? ($faturamentoDia / $metaDiaria) * 100 : 0;
$percDiaria = min($percDiaria, 100);
$faltaDiaria = max($metaDiaria - $faturamentoDia, 0);


$naoVerFinanceiro = $_SESSION['usuario_config_NaoVerDadosFinanceiro'] ?? 0;

$idUser = $_SESSION['usuario_id'];

/* ================= LEMBRETES ================= */

$lembretes = ExSqlNET("
    SELECT *
    FROM movtolembrete
    WHERE idEmpresa = ?
    AND Concluido = 0
    AND idUser = ?
    AND DataLembrete <= CURDATE()
    ORDER BY DataLembrete ASC, id ASC
", null, [$idEmpresa, $idUser]);

/* ================= CONCLUIR LEMBRETE ================= */

if(isset($_GET['concluirLembrete'])){
    $idLembrete = (int)$_GET['concluirLembrete'];
    ExSqlNET("
        UPDATE movtolembrete
        SET 
            Concluido = 1,
            DataConclusao = NOW()
        WHERE idEmpresa = ?
        AND id = ?
    ", null, [
        $idEmpresa,
        $idLembrete
    ]);
    header("Location: Home");
    exit;
}

/* ================= FUNÇÕES ================= */

function formatarData($data) {
    if (!$data) return '-';
    return date('d/m/Y', strtotime($data));
}

$planoVencido = false;
if (!empty($empresa['ValidadePlano'])) {
    $planoVencido = strtotime($empresa['ValidadePlano']) < strtotime(date('Y-m-d'));
}

$diasRestantesPlano = 999;

if (!empty($empresa['ValidadePlano'])) {
    $diasRestantesPlano = (int)((strtotime($empresa['ValidadePlano']) - strtotime(date('Y-m-d'))) / 86400);
}

$listaEmpresas = ExSqlNET("
    SELECT id, Nome
    FROM empresa
    WHERE ValidadePlano >= CURDATE()
    ORDER BY Nome
");

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['acao'] ?? '') === 'trocarEmpresa') {

    ExSqlNET("
        UPDATE user
        SET idEmpresa = ?
        WHERE id = ?
    ", null, [
        $_POST['idEmpresa'],
        $_SESSION['usuario_id']
    ]);

    $retorno = ExSqlNET("SELECT id_Asaas FROM empresa WHERE id  = ?", null, [$_POST['idEmpresa']]);

    $_SESSION['idEmpresa'] = $_POST['idEmpresa'];
    $_SESSION['id_Asaas']  = $retorno[0]['id_Asaas'];

    $_SESSION['mensagem_sucesso'] = "Empresa de acesso alterada com sucesso.";

    header("Location: " . $_SERVER['REQUEST_URI']);
    exit;
}


$diasRestantesPlano = 999;

if (!empty($empresa['ValidadePlano'])) {
    $hoje = new DateTime();
    $validade = new DateTime($empresa['ValidadePlano']);
    $diasRestantesPlano = (int)$hoje->diff($validade)->format('%r%a');
}

?>
<?php $pageTitle = 'Início'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

    <!-- ── Banner da empresa ── -->
    <div class="empresa-banner">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap;">
            <div>
                <div class="empresa-banner-title">
                    <?= htmlspecialchars($empresa['Nome'] ?? 'Empresa') ?>
                </div>
                <div class="empresa-banner-sub">
                    Bem-vindo, <?= htmlspecialchars($_SESSION['usuario_nome'] ?? '') ?> &bull;
                    <?= htmlspecialchars($_SESSION['usuario_cargo'] ?? 'Usuário') ?>
                </div>
            </div>
            <div style="display:flex;align-items:center;gap:12px;">
                <?php if ($diasRestantesPlano <= 3): ?>
                <span class="badge badge-danger" style="font-size:12px;">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    Plano vence em <?= $diasRestantesPlano ?> dia(s)
                </span>
                <?php elseif (!$planoVencido): ?>
                <span class="badge badge-success">
                    <i class="fa-solid fa-circle-check"></i> Plano Ativo
                </span>
                <?php else: ?>
                <span class="badge badge-danger">Plano Vencido</span>
                <?php endif; ?>

                <div class="avatar avatar-md avatar-orange" style="font-size:17px;font-weight:800;">
                    <?= strtoupper(substr($_SESSION['usuario_nome'] ?? 'U', 0, 1)) ?>
                </div>
            </div>
        </div>

        <div class="empresa-banner-info">
            <div class="empresa-banner-item">
                <small>Documento</small>
                <strong><?= htmlspecialchars($empresa['Documento'] ?? '-') ?></strong>
            </div>
            <div class="empresa-banner-item">
                <small>Plano</small>
                <strong><?= htmlspecialchars($empresa['Plano'] ?? '-') ?></strong>
            </div>
            <div class="empresa-banner-item">
                <small>Validade</small>
                <strong><?= $empresa['ValidadePlano'] ? date('d/m/Y', strtotime($empresa['ValidadePlano'])) : '-' ?></strong>
            </div>
            <?php if ($diasRestantesPlano <= 3): ?>
            <div class="empresa-banner-item" style="border-color:rgba(255,255,255,.5);">
                <small>Renovar plano</small>
                <button class="btn btn-sm" onclick="pagarMensalidade()"
                        style="background:#fff;color:var(--accent-dark);border:none;margin-top:4px;animation:pulse 1.5s infinite;">
                    <i class="fa-solid fa-qrcode"></i> Pagar via PIX
                </button>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── Painel de novidades (visível para todos até 04/01) ── -->
    <?php
    $hojeMD  = date('m-d');
    $mostrarNovidades = ($hojeMD >= '11-01' || $hojeMD <= '01-04');
    $anoNovo = (int)date('n') >= 11 ? (int)date('Y') + 1 : (int)date('Y');
    if ($mostrarNovidades):
    ?>
    <section class="nov-hero fechado" id="painelNovidades">
        <div class="nov-hero-head" onclick="toggleNovidades()" role="button" title="Ver novidades">
            <div class="nov-hero-ico"><i class="fa-solid fa-gift"></i></div>
            <div class="nov-hero-tit">
                <h2>Novidades do AutoDoc <span class="nov-tag">4 novas</span></h2>
                <p class="nov-dica">Clique para ver o que chegou</p>
            </div>
            <span class="nov-toggle"><i class="fa-solid fa-chevron-down"></i></span>
        </div>
        <div class="nov-body">
            <div class="nov-grid">
                <div class="nov-item nov-destaque">
                    <div class="nov-ico"><i class="fa-solid fa-hand-holding-dollar"></i></div>
                    <h4>Comissões e metas</h4>
                    <p>Vendedores com % e meta mensal. Comissão calculada sozinha, com relatório.</p>
                    <?php if (!function_exists('podeAcessar') || podeAcessar('frmComissao.php')): ?><a href="/gerencial/Comissoes" class="nov-link">Abrir <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
                </div>
                <div class="nov-item">
                    <div class="nov-ico"><i class="fa-solid fa-table-columns"></i></div>
                    <h4>Colunas dos pedidos</h4>
                    <p>Escolha e ordene as colunas da lista no botão <b>Colunas</b>.</p>
                    <a href="/gerencial/Pedidos" class="nov-link">Abrir <i class="fa-solid fa-arrow-right"></i></a>
                </div>
                <div class="nov-item">
                    <div class="nov-ico"><i class="fa-solid fa-bullhorn"></i></div>
                    <h4>CRM</h4>
                    <p>E-mail <b>100% grátis</b> e WhatsApp pela <b>API oficial da Meta</b>.</p>
                    <?php if (!function_exists('podeAcessar') || podeAcessar('frmCrm.php')): ?><a href="/gerencial/CRM" class="nov-link">Abrir <i class="fa-solid fa-arrow-right"></i></a><?php endif; ?>
                </div>
                <div class="nov-item">
                    <div class="nov-ico"><i class="fa-solid fa-palette"></i></div>
                    <h4>Visual novo</h4>
                    <p>Telas redesenhadas e modo noturno.</p>
                </div>
            </div>
            <div class="novidades-festas">
                <div class="festas-ico"><i class="fa-solid fa-champagne-glasses"></i></div>
                <div><h4>Boas festas e um feliz <?= $anoNovo ?>!</h4><p>Obrigado por estar com a gente. — Equipe AutoDoc</p></div>
            </div>
        </div>
    </section>
    <script>
    function toggleNovidades(){ var p=document.getElementById('painelNovidades'); p.classList.toggle('fechado');
        p.querySelector('.nov-dica').textContent = p.classList.contains('fechado') ? 'Clique para ver o que chegou' : 'Clique para recolher'; }
    </script>
    <?php endif; ?>

    <?php if (!$naoVerFinanceiro): ?>

    <!-- ── KPI Cards ── -->
    <div class="grid-auto mb-6">

        <div class="kpi-card">
            <div class="kpi-icon orange"><i class="fa-solid fa-box-open"></i></div>
            <div>
                <div class="kpi-label">Serviços hoje</div>
                <div class="kpi-value"><?= $dadosItensHoje['Total'] ?? 0 ?></div>
                <div class="kpi-sub"><?= $dadosItensMes['Total'] ?? 0 ?> no mês</div>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon red"><i class="fa-solid fa-clock-rotate-left"></i></div>
            <div>
                <div class="kpi-label">Contas a Receber</div>
                <div class="kpi-value" style="font-size:20px;">
                    R$&nbsp;<?= number_format($totalReceber['Total'] ?? 0, 2, ',', '.') ?>
                </div>
                <div class="kpi-sub">Total em aberto</div>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon <?= ($saldo ?? 0) >= 0 ? 'green' : 'red' ?>">
                <i class="fa-solid fa-scale-balanced"></i>
            </div>
            <div>
                <div class="kpi-label">Saldo do Dia</div>
                <div class="kpi-value <?= ($saldo ?? 0) >= 0 ? 'text-success' : 'text-danger' ?>"
                     style="font-size:20px;">
                    R$&nbsp;<?= number_format($saldo ?? 0, 2, ',', '.') ?>
                </div>
                <div class="kpi-sub"><?= date('d/m/Y') ?></div>
            </div>
        </div>

        <div class="kpi-card">
            <div class="kpi-icon blue"><i class="fa-solid fa-chart-pie"></i></div>
            <div>
                <div class="kpi-label">Faturamento do Mês</div>
                <div class="kpi-value" style="font-size:20px;">
                    R$&nbsp;<?= number_format($faturamentoMes ?? 0, 2, ',', '.') ?>
                </div>
                <div class="kpi-sub"><?= number_format($percMensal, 0) ?>% da meta mensal</div>
            </div>
        </div>

    </div>

    <!-- ── Metas ── -->
    <div class="grid-auto-lg mb-6">

        <!-- Meta Mensal -->
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-trophy text-accent"></i> Meta Mensal</div>
                    <div class="card-subtitle">
                        R$&nbsp;<?= number_format($faturamentoMes, 2, ',', '.') ?>
                        de R$&nbsp;<?= number_format($metaMensal, 2, ',', '.') ?>
                    </div>
                </div>
                <div style="font-size:32px;font-weight:800;color:var(--accent);">
                    <?= number_format($percMensal, 0) ?>%
                </div>
            </div>
            <div class="progress">
                <div class="progress-bar" style="width:<?= $percMensal ?>%"></div>
            </div>
            <?php if ($faltaMensal > 0): ?>
            <div style="margin-top:10px;font-size:13px;color:var(--text-muted);">
                Faltam <strong style="color:var(--danger);">R$&nbsp;<?= number_format($faltaMensal, 2, ',', '.') ?></strong>
            </div>
            <?php else: ?>
            <div style="margin-top:10px;font-size:13px;font-weight:600;color:var(--success);">
                <i class="fa-solid fa-circle-check"></i> Meta mensal atingida!
            </div>
            <?php endif; ?>
        </div>

        <!-- Meta Diária -->
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title"><i class="fa-solid fa-sun text-success"></i> Meta Diária</div>
                    <div class="card-subtitle">
                        R$&nbsp;<?= number_format($faturamentoDia, 2, ',', '.') ?>
                        de R$&nbsp;<?= number_format($metaDiaria, 2, ',', '.') ?>
                    </div>
                </div>
                <div style="font-size:32px;font-weight:800;color:var(--success);">
                    <?= number_format($percDiaria, 0) ?>%
                </div>
            </div>
            <div class="progress">
                <div class="progress-bar green" style="width:<?= $percDiaria ?>%"></div>
            </div>
            <?php if ($faltaDiaria > 0): ?>
            <div style="margin-top:10px;font-size:13px;color:var(--text-muted);">
                Faltam <strong style="color:var(--danger);">R$&nbsp;<?= number_format($faltaDiaria, 2, ',', '.') ?></strong>
            </div>
            <?php else: ?>
            <div style="margin-top:10px;font-size:13px;font-weight:600;color:var(--success);">
                <i class="fa-solid fa-circle-check"></i> Meta diária atingida!
            </div>
            <?php endif; ?>
        </div>

    </div>

    <?php endif; ?>

    <!-- ── Lembretes ── -->
    <?php if (count($lembretes) > 0): ?>
    <div class="card mb-6">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-thumbtack text-accent"></i> Lembretes pendentes</div>
            <span class="badge badge-accent"><?= count($lembretes) ?></span>
        </div>
        <?php foreach ($lembretes as $lem): ?>
        <div class="reminder-item">
            <div style="flex:1;">
                <div class="reminder-title"><?= htmlspecialchars($lem['Titulo']) ?></div>
                <?php if (!empty($lem['Descricao'])): ?>
                <div class="reminder-desc"><?= htmlspecialchars($lem['Descricao']) ?></div>
                <?php endif; ?>
                <div class="reminder-date">
                    <i class="fa-regular fa-calendar"></i>
                    <?= date('d/m/Y', strtotime($lem['DataLembrete'])) ?>
                </div>
            </div>
            <a href="?concluirLembrete=<?= $lem['id'] ?>"
               onclick="return confirm('Concluir este lembrete?')"
               class="btn btn-success btn-sm btn-icon" title="Concluir">
                <i class="fa-solid fa-check"></i>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- ── Trocar empresa (AdminGeral) ── -->
    <?php if ($_SESSION['AdminGeral'] == 1): ?>
    <div class="card mb-6">
        <div class="card-header">
            <div class="card-title"><i class="fa-solid fa-building"></i> Empresa de acesso (Admin)</div>
        </div>
        <form method="post" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="acao" value="trocarEmpresa">
            <select name="idEmpresa" class="form-control" style="max-width:320px;">
                <option value=""></option>
                <?php foreach ($listaEmpresas as $e): ?>
                <option value="<?= $e['id'] ?>"
                    <?= $_SESSION['idEmpresa'] == $e['id'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($e['Nome']) ?>
                </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary">
                <i class="fa-solid fa-right-to-bracket"></i> Acessar
            </button>
        </form>
    </div>
    <?php endif; ?>

</div><!-- /page-content -->

<style>
.nov-hero{position:relative;margin-bottom:20px;border-radius:18px;border:1.5px solid var(--accent-border);background:var(--surface);overflow:hidden;box-shadow:0 18px 40px -28px var(--accent);}
.nov-hero-head{display:flex;gap:14px;align-items:center;padding:12px 18px;cursor:pointer;color:#fff;background:linear-gradient(120deg,#f97316 0%,#ea580c 60%,#c2410c 100%);position:relative;overflow:hidden;}
.nov-hero-head::after{content:'';position:absolute;right:-60px;top:-80px;width:240px;height:240px;border-radius:50%;background:rgba(255,255,255,.09);}
.nov-hero-ico{width:38px;height:38px;flex-shrink:0;border-radius:11px;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:17px;animation:novPulse 2.4s ease-in-out infinite;}
@keyframes novPulse{0%,100%{transform:translateY(0)}50%{transform:translateY(-3px)}}
.nov-hero-tit{flex:1;position:relative;z-index:1;}
.nov-hero-tit h2{font-size:16px;font-weight:800;margin:0;color:#fff;display:flex;align-items:center;gap:8px;}
.nov-hero-tit p{font-size:12px;opacity:.9;margin:0;}
.nov-tag{display:inline-flex;gap:6px;align-items:center;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;background:rgba(255,255,255,.22);padding:3px 10px;border-radius:999px;}
.nov-toggle{position:relative;z-index:1;width:32px;height:32px;border-radius:9px;display:flex;align-items:center;justify-content:center;border:1px solid rgba(255,255,255,.4);background:rgba(255,255,255,.15);color:#fff;cursor:pointer;}
.nov-toggle i{transition:transform .2s;}
.nov-hero.fechado .nov-body{display:none;}
.nov-hero:not(.fechado) .nov-toggle i{transform:rotate(180deg);}
.nov-body{padding:14px 18px 16px;}
.nov-tag{text-transform:none;letter-spacing:0;}
.nov-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;}
.nov-item{position:relative;padding:14px;border:1px solid var(--border);border-radius:14px;background:var(--surface-2);display:flex;flex-direction:column;gap:6px;}
.nov-item h4{font-size:14.5px;font-weight:800;color:var(--text);margin:4px 0 0;}
.nov-item p{font-size:12.8px;color:var(--text-muted);line-height:1.55;margin:0;}
.nov-item ul{list-style:none;padding:0;margin:4px 0 0;display:flex;flex-direction:column;gap:4px;font-size:12.5px;color:var(--text);}
.nov-item ul i{color:var(--success);margin-right:6px;}
.nov-destaque{border:1.5px solid var(--accent);background:linear-gradient(160deg,var(--accent-soft) 0%,var(--surface) 70%);}
.nov-ico{width:42px;height:42px;border-radius:12px;background:var(--accent-soft);color:var(--accent);border:1px solid var(--accent-border);display:flex;align-items:center;justify-content:center;font-size:18px;}
.nov-destaque .nov-ico{background:var(--accent);color:#fff;border-color:var(--accent);}
.nov-badge{position:absolute;top:12px;right:12px;font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;padding:2px 9px;border-radius:999px;background:var(--accent);color:#fff;}
.nov-link{display:inline-flex;gap:6px;align-items:center;margin-top:auto;padding-top:8px;font-size:12.8px;font-weight:800;color:var(--accent-dark);}
.nov-link:hover{text-decoration:underline;}
.novidades-festas h4{font-size:14px;font-weight:700;margin-bottom:4px;}
@media(max-width:1300px){.nov-grid{grid-template-columns:1fr 1fr;}}
@media(max-width:700px){.nov-grid{grid-template-columns:1fr;}.nov-hero-head{padding:14px;}}
.novidade-destaques{display:flex;flex-direction:column;gap:6px;margin-top:10px;}
.novidade-destaques .nd{display:flex;gap:8px;align-items:flex-start;font-size:12.5px;line-height:1.45;padding:7px 10px;border-radius:10px;color:var(--text);}
.novidade-destaques .nd i{margin-top:2px;}
.novidade-destaques .nd-mail{background:var(--accent-soft);border:1px solid var(--accent-border);}
.novidade-destaques .nd-mail i,.novidade-destaques .nd-mail b{color:var(--accent-dark);}
.novidade-destaques .nd-wa{background:var(--success-soft);border:1px solid var(--success-border);}
.novidade-destaques .nd-wa i,.novidade-destaques .nd-wa b{color:var(--success);}
.novidades-festas{display:flex;gap:16px;align-items:flex-start;margin-top:14px;padding:18px 20px;border-radius:var(--radius-md);color:#fff;
    background:linear-gradient(135deg,#f97316 0%,#ea580c 55%,#9a3412 100%);position:relative;overflow:hidden;}
.novidades-festas::after{content:'';position:absolute;right:-40px;top:-40px;width:160px;height:160px;border-radius:50%;background:rgba(255,255,255,.08);}
.novidades-festas h4{color:#fff;font-size:16px;}
.novidades-festas p{font-size:13.5px;line-height:1.6;opacity:.95;position:relative;z-index:1;}
.festas-ico{width:46px;height:46px;flex-shrink:0;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;font-size:20px;}
.festas-ass{display:block;margin-top:8px;font-size:12px;font-weight:700;opacity:.9;}
</style>

<?php require_once __DIR__ . '/../base/footer.php'; ?>

<!-- ── Modal PIX ── -->
<div id="modalPix" class="modal-backdrop" onclick="if(event.target===this)fecharModalPix()">
    <div class="modal-box pix-box" onclick="event.stopPropagation()">
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-brands fa-pix"></i></div>
            <div>
                <div class="modal-title">Pagamento via PIX</div>
                <div class="modal-subtitle">Escaneie o QR Code ou use o copia e cola para renovar</div>
            </div>
            <button type="button" class="modal-close" onclick="fecharModalPix()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="modal-body">
            <input type="hidden" name="id_Asaas" id="id_Asaas">
            <div class="pix-valor" id="valorPlanoPix">R$ 0,00</div>
            <div class="pix-qr" id="pixQrBox"><img id="imgQrCode" alt="QR Code PIX"></div>
            <div class="pix-copy">
                <span>PIX copia e cola</span>
                <code id="pixCopiaCola"></code>
                <button type="button" class="btn btn-outline btn-sm" id="btnCopiarPix" onclick="copiarPix()"><i class="fa-regular fa-copy"></i> Copiar</button>
            </div>
            <div class="pix-status" id="pixStatus">
                <i class="fa-solid fa-circle-notch fa-spin"></i> <span>Aguardando pagamento...</span>
                <span class="pix-tempo" title="Tempo restante"><i class="fa-regular fa-clock"></i> <span id="contadorPix">10:00</span></span>
            </div>
            <p class="pix-nota">Após o pagamento, o sistema é liberado automaticamente.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="fecharModalPix()">Cancelar</button>
        </div>
    </div>
</div>

<script>
let intervaloPagamento = null;
let contadorPagamento  = null;
let segundosPagamento  = 600;
let idCobrancaPix      = null;
let liberarSistema     = 1;
let empresa = <?= json_encode($empresa) ?>;

function atualizarContador(){
    let m = String(Math.floor(segundosPagamento/60)).padStart(2,'0');
    let s = String(segundosPagamento%60).padStart(2,'0');
    document.getElementById('contadorPix').innerHTML = m+':'+s;
}
function iniciarContadorPagamento(){
    clearInterval(contadorPagamento);
    segundosPagamento = 600;
    atualizarContador();
    contadorPagamento = setInterval(function(){
        segundosPagamento--;
        atualizarContador();
        if(segundosPagamento<=0){ clearInterval(contadorPagamento); alert('Tempo do pagamento expirou.'); fecharModalPix(); }
    },1000);
}
function gerarPagamento(){
    let dados = new FormData();
    for(let ch in empresa) dados.append(ch, empresa[ch]);
    dados.append('idPlano', empresa.idPlano);
    dados.append('totalUsuarios', empresa.LimiteUsuarios);
    fetch('ajax/ajaxGerarPagamentoPlano.php',{method:'POST',body:dados})
        .then(r=>r.json())
        .then(ret=>{
            if(!ret.sucesso){ alert('Erro ao gerar cobrança.'); return; }
            idCobrancaPix = ret.idCobranca;
            document.getElementById('valorPlanoPix').innerHTML = 'R$ '+ret.valor;
            preencherPix(ret);
            document.getElementById('id_Asaas').value = ret.id_Asaas;
            document.getElementById('modalPix').classList.add('show');
            iniciarConsultaPagamento();
            iniciarContadorPagamento();
        })
        .catch(e=>{ alert('Erro: '+e.message.substring(0,500)); });
}
function pagarMensalidade(){ gerarPagamento(); }

/* ── Modal PIX: copia e cola ── */
function preencherPix(ret) {
    var box = document.getElementById('pixQrBox');
    box.innerHTML = ret.qrCode
        ? '<img id="imgQrCode" alt="QR Code PIX" src="data:image/png;base64,' + ret.qrCode + '">'
        : '<span style="font-size:13px;color:var(--text-muted);">QR Code indisponível — use o copia e cola</span>';
    document.getElementById('pixCopiaCola').textContent = ret.copiaCola || '';
    var b = document.getElementById('btnCopiarPix');
    b.innerHTML = '<i class="fa-regular fa-copy"></i> Copiar';
    b.disabled = !ret.copiaCola;
    var st = document.getElementById('pixStatus');
    st.className = 'pix-status';
}
function copiarPix() {
    var txt = document.getElementById('pixCopiaCola').textContent.trim();
    if (!txt) return;
    var ok = function(){ document.getElementById('btnCopiarPix').innerHTML = '<i class="fa-solid fa-check"></i> Copiado'; };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(txt).then(ok);
    } else {
        var t = document.createElement('textarea'); t.value = txt; document.body.appendChild(t);
        t.select(); try { document.execCommand('copy'); ok(); } catch (e) {} document.body.removeChild(t);
    }
}
function pixConfirmado() {
    var st = document.getElementById('pixStatus');
    st.className = 'pix-status ok';
    st.innerHTML = '<i class="fa-solid fa-circle-check"></i> <span>Pagamento confirmado!</span>';
}

function iniciarConsultaPagamento(){
    intervaloPagamento = setInterval(function(){
        fetch('ajax/ajaxStatusPagamento.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'id='+encodeURIComponent(idCobrancaPix)})
            .then(r=>r.json())
            .then(ret=>{
                if(ret.status==='RECEIVED'||ret.status==='CONFIRMED'){
                    if(liberarSistema===1) fetch('ajax/ajaxStatusPagamento.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'id='+encodeURIComponent(idCobrancaPix)+'&liberarSistema=1'});
                    clearInterval(intervaloPagamento); clearInterval(contadorPagamento);
                    pixConfirmado();
                    idCobrancaPix = null;
                    setTimeout(function(){ window.location.href='Home'; }, 1200);
                }
            });
    },5000);
}
function fecharModalPix(){
    document.getElementById('modalPix').classList.remove('show');
    clearInterval(intervaloPagamento); clearInterval(contadorPagamento);
    if(idCobrancaPix) fetch('ajax/ajaxCancelarPagamento.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'id='+encodeURIComponent(idCobrancaPix)+'&naoExcluirCliente=1'});
}
</script>
</body>
</html>
