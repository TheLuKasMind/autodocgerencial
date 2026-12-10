<?php
/* navbarUser.php — Sidebar completa. CSS: /gerencial/css/design-system.css */

require_once  __DIR__ .'/../base/verificaPlano.php';
require_once  __DIR__ .'/../base/permissoes.php';
require_once  __DIR__ .'/../base/verificaAcessoTela.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['usuario_id'])) { header("Location: /gerencial/Login"); exit; }

$homeLink    = '/gerencial/Home';
$currentUrl  = $_GET['url'] ?? '';
$isAdmin     = isset($_SESSION['AdminGeral']) && $_SESSION['AdminGeral'] == 1;
$isUserAdmin = isset($_SESSION['usuario_tipo']) && $_SESSION['usuario_tipo'] == 2;

/* cache-busting: versão baseada no mtime do CSS */
$_dsv = @filemtime(__DIR__.'/../css/design-system.css') ?: time();

function navActive(array $routes, string $current): string {
    return in_array($current, $routes) ? 'active' : '';
}
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,300..900;1,14..32,300..900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="/gerencial/css/design-system.css?v=<?= $_dsv ?>">
<script src="/gerencial/base/adComponents.js?v=<?= @filemtime(__DIR__.'/adComponents.js') ?: time() ?>"></script>
<script>(function(){var t=localStorage.getItem('theme');if(t)document.documentElement.setAttribute('data-theme',t);})();</script>
<script>
/* Auto-foco no campo de busca em telas de lista (fallback para páginas sem pageHeader) */
document.addEventListener('DOMContentLoaded', function(){
    if (document.querySelector('input[name="busca"],input[name="q"],input[name="filtroNome"],.input-search input[type="search"],.input-search input[type="text"]')) return; // pageHeader já registrou
    var inp = document.querySelector('input[name="busca"],input[name="q"],input[name="filtroNome"],.input-search input[type="search"],.input-search input[type="text"]');
    if (inp && !inp.value && !inp.readOnly && !inp.disabled) setTimeout(function(){ inp.focus(); }, 150);
});
</script>

<style>
/* ── Busca no sidebar ── */
.sidebar-search{padding:10px 12px 2px;}
.sidebar-search-wrap{position:relative;}
.sidebar-search-wrap i{position:absolute;left:11px;top:50%;transform:translateY(-50%);font-size:12px;color:var(--nav-muted);pointer-events:none;}
#navSearchInput{width:100%;height:34px;padding:0 10px 0 32px;border:1px solid var(--nav-border);border-radius:var(--radius);background:var(--surface-2);color:var(--text);font-size:12.5px;font-family:inherit;outline:none;transition:border-color .15s,box-shadow .15s;}
#navSearchInput:focus{border-color:var(--accent);box-shadow:0 0 0 2px rgba(249,115,22,.15);}
#navSearchInput::placeholder{color:var(--nav-muted);}
.search-shortcut{position:absolute;right:9px;top:50%;transform:translateY(-50%);font-size:10px;color:var(--nav-muted);background:var(--surface-3);border:1px solid var(--border);border-radius:4px;padding:1px 5px;pointer-events:none;}
.sidebar-nav li.nav-hidden{display:none;}
.sidebar-section-label.section-hidden{display:none;}
.nav-no-results{padding:12px 22px;font-size:12px;color:var(--nav-muted);display:none;}
/* ── Toggle btn fixo na borda do sidebar ── */
.sidebar-toggle-btn{
    position:fixed;top:24px;
    width:24px;height:24px;
    display:flex;align-items:center;justify-content:center;
    background:var(--surface);border:1px solid var(--border);border-radius:50%;
    color:var(--text-muted);font-size:10px;cursor:pointer;
    box-shadow:var(--shadow-sm);z-index:5000;
    transition:color var(--transition),background var(--transition);
}
.sidebar-toggle-btn:hover{color:var(--accent);background:var(--accent-soft);}
</style>

<button class="mobile-menu-btn" onclick="openSidebar()" aria-label="Abrir menu">
    <span></span><span></span><span></span>
</button>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<!-- Botão colapsar — posição controlada por JS -->
<button class="sidebar-toggle-btn" id="sidebarToggleBtn" onclick="toggleSidebarDesktop()" title="Colapsar menu (Ctrl+B)">
    <i class="fa-solid fa-chevron-left" id="toggleIcon"></i>
</button>

<nav class="sidebar" id="sidebar">
    <div class="sidebar-scroll">

        <a href="<?= $homeLink ?>" class="sidebar-logo" aria-label="Início">
            <img src="/gerencial/img/logoo.png" alt="AutoDoc Gerencial">
        </a>

        <!-- ── Busca rápida ── -->
        <div class="sidebar-search">
            <div class="sidebar-search-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" id="navSearchInput"
                       placeholder="Buscar tela... (Ctrl+K)"
                       autocomplete="off"
                       oninput="filtrarMenu(this.value)">
                <span class="search-shortcut" id="searchShortcut">Ctrl+K</span>
            </div>
        </div>
        <div class="nav-no-results" id="navNoResults">
            <i class="fa-solid fa-face-thinking"></i> Nenhuma tela encontrada
        </div>

        <ul class="sidebar-nav" id="sidebarNav">

            <div class="sidebar-section-label" data-section="Operacional">Operacional</div>

            <?php if ($isAdmin || podeAcessar('frmHome.php')): ?>
            <li data-nav="início home inicial">
                <a href="/gerencial/Home" class="<?= navActive(['gerencial/Home',''], $currentUrl) ?>">
                    <i class="fa-solid fa-house"></i> Início</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmLancamentoLista.php')): ?>
            <li data-nav="pedidos vendas">
                <a href="/gerencial/Pedidos?limparFiltros=1" class="<?= navActive(['gerencial/Pedidos','gerencial/Pedido'], $currentUrl) ?>">
                    <i class="fa-solid fa-cart-shopping"></i> Pedidos e Vendas</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmMultaLista.php')): ?>
            <li data-nav="multas infrações">
                <a href="/gerencial/Multas?limparFiltros=1" class="<?= navActive(['gerencial/Multas','gerencial/Multa'], $currentUrl) ?>">
                    <i class="fa-solid fa-car-burst"></i> Multas</a></li>
            <?php endif; ?>

            <div class="sidebar-section-label" data-section="Financeiro">Financeiro</div>

            <?php if ($isAdmin || podeAcessar('frmBoletimCaixa.php')): ?>
            <li data-nav="boletim caixa">
                <a href="/gerencial/BoletimCaixa" class="<?= navActive(['gerencial/BoletimCaixa','gerencial/BoletimCaixa/Lancamento'], $currentUrl) ?>">
                    <i class="fa-solid fa-cash-register"></i> Boletim de Caixa</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmFinanceiro.php')): ?>
            <li data-nav="financeiro geral">
                <a href="/gerencial/Financeiro" class="<?= navActive(['gerencial/Financeiro'], $currentUrl) ?>">
                    <i class="fa-solid fa-chart-line"></i> Financeiro Geral</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmPatrimonio.php')): ?>
            <li data-nav="compras patrimônio estoque">
                <a href="/gerencial/Patrimonio" class="<?= navActive(['gerencial/Patrimonio'], $currentUrl) ?>">
                    <i class="fa-solid fa-boxes-stacked"></i> Compras e Patrimônio</a></li>
            <?php endif; ?>

            <div class="sidebar-section-label" data-section="Cadastros">Cadastros</div>

            <?php if ($isAdmin || podeAcessar('frmServProdLista.php')): ?>
            <li data-nav="produtos serviços">
                <a href="/gerencial/Produtos" class="<?= navActive(['gerencial/Produtos','gerencial/Produto'], $currentUrl) ?>">
                    <i class="fa-solid fa-box"></i> Produtos / Serviços</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmForcliLista.php')): ?>
            <li data-nav="clientes fornecedores cadastros">
                <a href="/gerencial/Clientes" class="<?= navActive(['gerencial/Clientes','gerencial/Cliente'], $currentUrl) ?>">
                    <i class="fa-solid fa-users"></i> Clientes / Fornecedores</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmGrupo.php')): ?>
            <li data-nav="grupos categorias">
                <a href="/gerencial/Grupos" class="<?= navActive(['gerencial/Grupos','gerencial/Grupo'], $currentUrl) ?>">
                    <i class="fa-solid fa-layer-group"></i> Grupos</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmDespesasLista.php')): ?>
            <li data-nav="despesas contas">
                <a href="/gerencial/Despesas" class="<?= navActive(['gerencial/Despesas','gerencial/Despesa'], $currentUrl) ?>">
                    <i class="fa-solid fa-file-invoice-dollar"></i> Despesas e Contas</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmLembrete.php')): ?>
            <li data-nav="lembretes notas">
                <a href="/gerencial/Lembretes" class="<?= navActive(['gerencial/Lembretes'], $currentUrl) ?>">
                    <i class="fa-solid fa-bell"></i> Lembretes</a></li>
            <?php endif; ?>

            <div class="sidebar-section-label" data-section="Sistema">Sistema</div>

            <?php if ($isAdmin || podeAcessar('frmForcliExtrato.php')): ?>
            <li data-nav="extrato clientes">
                <a href="/gerencial/Cliente/Extrato" class="<?= navActive(['gerencial/Cliente/Extrato'], $currentUrl) ?>">
                    <i class="fa-solid fa-file-contract"></i> Extrato Clientes</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmDocumentos.php')): ?>
            <li data-nav="documentos geração">
                <a href="/gerencial/Documentos" class="<?= navActive(['gerencial/Documentos'], $currentUrl) ?>">
                    <i class="fa-solid fa-file-signature"></i> Geração de Documentos</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmCrm.php')): ?>
            <li data-nav="crm whatsapp disparo mensagens email marketing">
                <a href="/gerencial/CRM" class="<?= navActive(['gerencial/CRM'], $currentUrl) ?>">
                    <i class="fa-brands fa-whatsapp"></i> CRM / Disparos
                    <span class="nav-badge">Novo</span></a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmComissao.php')): ?>
            <li data-nav="comissões comissao metas vendedores">
                <a href="/gerencial/Comissoes" class="<?= navActive(['gerencial/Comissoes'], $currentUrl) ?>">
                    <i class="fa-solid fa-hand-holding-dollar"></i> Comissões / Metas
                    <span class="nav-badge">Novo</span></a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmRel.php')): ?>
            <li data-nav="relatórios dashboards">
                <a href="/gerencial/Relatorios" class="<?= navActive(['gerencial/Relatorios'], $currentUrl) ?>">
                    <i class="fa-solid fa-chart-column"></i> Relatórios</a></li>
            <?php endif; ?>

            <?php if (($isAdmin || $isUserAdmin) && ($isAdmin || podeAcessar('frmUser.php'))): ?>
            <li data-nav="usuários permissões acessos">
                <a href="/gerencial/Usuarios" class="<?= navActive(['gerencial/Usuarios'], $currentUrl) ?>">
                    <i class="fa-solid fa-user-gear"></i> Usuários</a></li>
            <?php endif; ?>

            <?php if ($isAdmin): ?>
            <div class="sidebar-section-label" data-section="Admin">Admin</div>
            <li data-nav="gerencial admin painel"><a href="/gerencial/Gerencial" class="<?= navActive(['gerencial/Gerencial'], $currentUrl) ?>">
                <i class="fa-solid fa-gauge-high"></i> Gerencial</a></li>
            <li data-nav="planos assinatura"><a href="/gerencial/Planos" class="<?= navActive(['gerencial/Planos'], $currentUrl) ?>">
                <i class="fa-solid fa-credit-card"></i> Planos</a></li>
            <li data-nav="cupons acesso cadastro"><a href="/gerencial/Cupons" class="<?= navActive(['gerencial/Cupons'], $currentUrl) ?>">
                <i class="fa-solid fa-ticket"></i> Cupons</a></li>
            <li data-nav="backup banco dados"><a href="/gerencial/Backup" class="<?= navActive(['gerencial/Backup'], $currentUrl) ?>">
                <i class="fa-solid fa-database"></i> Backup</a></li>
            <?php endif; ?>

            <div class="sidebar-section-label" data-section="Minha Conta">Minha Conta</div>

            <?php if ($isAdmin || podeAcessar('frmMeuCadastro.php')): ?>
            <li data-nav="meu cadastro empresa dados"><a href="/gerencial/MeuCadastro" class="<?= navActive(['gerencial/MeuCadastro'], $currentUrl) ?>">
                <i class="fa-solid fa-building"></i> Meu Cadastro</a></li>
            <?php endif; ?>

            <?php if ($isAdmin || podeAcessar('frmConfig.php')): ?>
            <li data-nav="configurações ajustes"><a href="/gerencial/Configuracao" class="<?= navActive(['gerencial/Configuracao'], $currentUrl) ?>">
                <i class="fa-solid fa-gear"></i> Configurações</a></li>
            <?php endif; ?>

        </ul>

        <div class="sidebar-footer">
            <button class="dark-mode-toggle" id="darkModeToggle" onclick="toggleDarkMode()" type="button">
                <i class="fa-solid fa-moon" id="darkIcon"></i>
                <span class="toggle-label" id="darkLabel">Modo escuro</span>
                <span class="toggle-switch" id="darkSwitch"></span>
            </button>
            <a href="/gerencial/Login" class="sidebar-logout">
                <i class="fa-solid fa-right-from-bracket"></i> Sair do sistema
            </a>
        </div>

    </div>
</nav>

<script>
/* ═══════════════════════════════════════
   Largura atual do sidebar
   ═══════════════════════════════════════ */
var NAV_W = 258; // px quando expandido

/* ── Posiciona botão toggle corretamente ── */
function posicionarToggle(collapsed) {
    var btn = document.getElementById('sidebarToggleBtn');
    if (!btn) return;
    if (window.innerWidth <= 768) { btn.style.display = 'none'; return; }
    btn.style.display = '';
    btn.style.left = collapsed ? '12px' : (NAV_W - 12) + 'px';
}

/* ── Mobile ── */
function openSidebar() {
    document.getElementById('sidebar').classList.add('open');
    document.getElementById('sidebarOverlay').classList.add('show');
}
function closeSidebar() {
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('show');
}

/* ── Desktop collapse ── */
function toggleSidebarDesktop() {
    var sb = document.getElementById('sidebar');
    var ic = document.getElementById('toggleIcon');
    sb.classList.toggle('collapsed');
    var col = sb.classList.contains('collapsed');
    document.querySelectorAll('.content,.page-content').forEach(function(c){ c.classList.toggle('expanded', col); });
    /* Sincroniza footer */
    var ft = document.getElementById('dsFooter');
    if (ft) ft.classList.toggle('expanded', col);
    ic.className = col ? 'fa-solid fa-chevron-right' : 'fa-solid fa-chevron-left';
    localStorage.setItem('sidebarCollapsed', col);
    posicionarToggle(col);
}

/* ── Dark mode ── */
function applyTheme(dark) {
    document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
    var ic=document.getElementById('darkIcon'),lb=document.getElementById('darkLabel');
    if(ic) ic.className    = dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
    if(lb) lb.textContent  = dark ? 'Modo claro' : 'Modo escuro';
    localStorage.setItem('theme', dark ? 'dark' : 'light');
}
function toggleDarkMode(){applyTheme(document.documentElement.getAttribute('data-theme')!=='dark');}

/* ── Busca no menu ── */
function filtrarMenu(q) {
    q = q.trim().toLowerCase();
    var items   = document.querySelectorAll('#sidebarNav > li[data-nav]');
    var labels  = document.querySelectorAll('#sidebarNav .sidebar-section-label');
    var noRes   = document.getElementById('navNoResults');
    var shortcut= document.getElementById('searchShortcut');
    if (shortcut) shortcut.style.display = q ? 'none' : '';
    var algum = false;

    if (!q) {
        items.forEach(function(li){ li.classList.remove('nav-hidden'); });
        labels.forEach(function(d){ d.classList.remove('section-hidden'); });
        noRes.style.display = 'none';
        return;
    }

    /* Esconde tudo e mostra apenas matches */
    labels.forEach(function(d){ d.classList.add('section-hidden'); });
    items.forEach(function(li){
        var txt  = (li.getAttribute('data-nav') || '') + ' ' + (li.textContent || '');
        var match = txt.toLowerCase().indexOf(q) !== -1;
        li.classList.toggle('nav-hidden', !match);
        if (match) {
            algum = true;
            /* Mostra a seção pai */
            var prev = li.previousElementSibling;
            while (prev) {
                if (prev.classList.contains('sidebar-section-label')) {
                    prev.classList.remove('section-hidden'); break;
                }
                prev = prev.previousElementSibling;
            }
        }
    });
    noRes.style.display = algum ? 'none' : 'block';
}

/* ── Auto-scroll para item ativo ── */
(function(){
    var active = document.querySelector('.sidebar-nav a.active');
    var scroll = document.querySelector('.sidebar-scroll');
    if (!active || !scroll) return;
    if (active.href && active.href.indexOf('/Home') !== -1) return;
    setTimeout(function(){
        scroll.scrollTo({ top: active.offsetTop - scroll.offsetTop - 120, behavior:'smooth' });
    }, 280);
})();

/* ── Atalhos de teclado ── */
document.addEventListener('keydown', function(e) {
    /* Ctrl+K ou Ctrl+B */
    if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
        e.preventDefault();
        var inp = document.getElementById('navSearchInput');
        if (inp) { inp.focus(); inp.select(); }
    }
    if ((e.ctrlKey || e.metaKey) && e.key === 'b') {
        e.preventDefault();
        toggleSidebarDesktop();
    }
    if (e.key === 'Escape') {
        var inp = document.getElementById('navSearchInput');
        if (inp && document.activeElement === inp) {
            inp.value = ''; filtrarMenu(''); inp.blur();
        }
    }
});

/* ── Init ── */
(function(){
    var col = localStorage.getItem('sidebarCollapsed') === 'true';
    if (col) {
        var sb = document.getElementById('sidebar');
        var ic = document.getElementById('toggleIcon');
        if (sb) sb.classList.add('collapsed');
        if (ic) ic.className = 'fa-solid fa-chevron-right';
        document.querySelectorAll('.content,.page-content').forEach(function(c){ c.classList.add('expanded'); });
    }
    posicionarToggle(col);
    applyTheme(localStorage.getItem('theme') === 'dark');

    /* Atualiza posição do botão ao redimensionar */
    window.addEventListener('resize', function(){
        posicionarToggle(document.getElementById('sidebar').classList.contains('collapsed'));
    });
})();
</script>
