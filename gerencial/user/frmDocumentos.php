<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once __DIR__ .'/../user/docModels/modelProcuracao.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: ../frmLogin.php");
    exit;
}

$msgRetorno = '';
$tipoMsg = '';

$clientes = ExSqlNET("
    SELECT id, Nome, Documento
    FROM forcli
    WHERE idEmpresa = ?
    AND Inativo = 0
    ORDER BY Nome
", null, [$_SESSION['idEmpresa']]);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gerarDocumento'])) {

    $tipoDocumento = $_POST['tipoDocumento'] ?? '';
    $clienteId = (int)($_POST['cliente_id'] ?? 0);

    if ($tipoDocumento == 'procuracao') { 

        if ($clienteId <= 0) {
            die('Cliente não informado.');
        }

        // ================= CLIENTE =================
        $dadosCliente = ExSqlNET(
        "SELECT Nome,Documento, Rua AS Endereco,NumeroEndereco,Bairro,Cidade,UF, Profissao,
            CASE 
                WHEN EstadoCivil = 1 THEN 'Solteiro(a)'
                WHEN EstadoCivil = 2 THEN 'Casado(a)'
                WHEN EstadoCivil = 3 THEN 'Divorciado(a)'
                WHEN EstadoCivil = 4 THEN 'Viúvo(a)'
                WHEN EstadoCivil = 5 THEN 'União estável'
            ELSE 'EstadoCivil Não informado'
            END AS EstadoCivil
            FROM forcli
            WHERE id = ? AND idEmpresa = ?",
            null,
            [$clienteId, $_SESSION['idEmpresa']]
        );

        if (!$dadosCliente) {
            die('Cliente não encontrado.');
        }

        $cliente = $dadosCliente[0];

        // ================= USUÁRIO LOGADO (OUTORGADO) =================
        $dadosUsuario = ExSqlNET(
            "SELECT Nome, Documento, Rua As Endereco, Bairro, NumeroEndereco, CEP, Cidade, UF, NumOab, Contato, LogoBase64,
            CASE 
                WHEN EstadoCivil = 1 THEN 'Solteiro(a)'
                WHEN EstadoCivil = 2 THEN 'Casado(a)'
                WHEN EstadoCivil = 3 THEN 'Divorciado(a)'
                WHEN EstadoCivil = 4 THEN 'Viúvo(a)'
                WHEN EstadoCivil = 5 THEN 'União estável'
                ELSE 'EstadoCivil Não informado'
            END AS EstadoCivil
            FROM user WHERE id = ?",
            null,
            [$_SESSION['usuario_id']]
        );

        if (!$dadosUsuario) {
            die('Usuário não encontrado.');
        }
        $usuario = $dadosUsuario[0];

        // ================= CLIENTE PDF =================
        
        $clientePdf = [
            'Nome' => $cliente['Nome'] ?? '',
            'CpfCnpj' => $cliente['Documento'] ?? '',
            'Profissao' => $cliente['Profissao'] ?? 'Profissão não informada',
            'EstadoCivil' => $cliente['EstadoCivil'] ?? '',
            'Endereco' => $cliente['Endereco'] ?? '',
            'Cidade' => $cliente['Cidade'] ?? 'Cidade não informada',
            'Bairro' => $cliente['Bairro'] ?? 'Bairro não informado',
            'NumeroEndereco' => $cliente['NumeroEndereco'] ?? 'Número Endereço não informado',
            'Estado' => $cliente['UF'] ?? 'UF não informada'
        ];

        // ================= OUTORGADO PDF =================

        $outorgadoPdf = [
            'Nome' => $usuario['Nome'] ?? '',
            'OAB' => $usuario['NumOab'] ?? '',
            'CPF' => $usuario['Documento'] ?? '',
            'Endereco' => $usuario['Endereco'] ?? '',
            'CEP' => $usuario['CEP'] ?? '',
            'EstadoCivil' => $usuario['EstadoCivil'] ?? '',
            'Cidade' => $usuario['Cidade'] ?? '',
            'Estado' => $usuario['Estado'] ?? '',
            'Bairro' => $usuario['Bairro'] ?? '',
            'NumeroEndereco' => $usuario['NumeroEndereco'] ?? '',
            'Contato' => $usuario['Contato'] ?? '',
            'LogoBase64' => $usuario['LogoBase64'] ?? ''
        ];

        // ================= GERAR PDF =================
        ModelProcuracao::gerarProcuracaoPDF($clientePdf, $outorgadoPdf);
        exit;

    } else {

    }
}
?>
<?php $pageTitle = 'Geração de Documentos'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmDocumentos.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmDocumentos.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<div class="page-content docs-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1>Geração de Documentos</h1>
            <p>Gere procurações e outros documentos em PDF com os dados do cliente e do seu cadastro.</p>
        </div>
        <div class="page-header-actions">
            <a href="/gerencial/Home" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
        </div>
    </div>

    <?php if ($msgRetorno): ?>
        <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?>">
            <i class="fa-solid fa-circle-info"></i> <span><?= htmlspecialchars($msgRetorno, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" target="_blank" id="formDocumentos">
        <input type="hidden" name="tipoDocumento" id="tipoDocumento" value="">

        <div class="docs-layout">
            <!-- 1. MODELO -->
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon">1</div>
                    <div><h3>Modelo do documento</h3><p>Escolha o tipo de documento a gerar</p></div>
                </div>
                <div class="section-card-body">
                    <div class="docs-models">
                        <button type="button" class="docs-model" data-tipo="procuracao" onclick="selecionarModelo('procuracao')">
                            <span class="docs-model-icon"><i class="fa-solid fa-file-signature"></i></span>
                            <span class="docs-model-text">
                                <strong>Procuração</strong>
                                <small>Outorga de poderes do cliente para você (outorgado) junto aos órgãos de trânsito.</small>
                            </span>
                            <i class="fa-solid fa-circle-check docs-model-check"></i>
                        </button>
                        <div class="docs-model is-disabled" aria-disabled="true">
                            <span class="docs-model-icon"><i class="fa-solid fa-file-contract"></i></span>
                            <span class="docs-model-text">
                                <strong>Contrato de honorários</strong>
                                <small>Em breve</small>
                            </span>
                        </div>
                        <div class="docs-model is-disabled" aria-disabled="true">
                            <span class="docs-model-icon"><i class="fa-solid fa-file-lines"></i></span>
                            <span class="docs-model-text">
                                <strong>Declaração</strong>
                                <small>Em breve</small>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. DADOS -->
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon">2</div>
                    <div><h3>Dados do documento</h3><p id="docsDadosSub">Selecione um modelo para continuar</p></div>
                </div>
                <div class="section-card-body">
                    <div id="camposDinamicos">
                        <div class="docs-placeholder">
                            <i class="fa-regular fa-hand-pointer"></i>
                            <span>Escolha um modelo ao lado para preencher os dados.</span>
                        </div>
                    </div>
                </div>
                <div class="section-card-footer">
                    <span class="docs-footer-hint"><i class="fa-solid fa-circle-info"></i> O PDF abre em uma nova aba.</span>
                    <button type="submit" name="gerarDocumento" id="btnGerar" class="btn btn-accent" disabled>
                        <i class="fa-solid fa-file-pdf"></i> Gerar documento PDF
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    const clientes = <?= json_encode($clientes ?? [], JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    const escH = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function selecionarModelo(tipo) {
        document.getElementById('tipoDocumento').value = tipo;
        document.querySelectorAll('.docs-model[data-tipo]').forEach(b => b.classList.toggle('is-active', b.dataset.tipo === tipo));
        atualizarCamposDocumento();
    }

    function atualizarCamposDocumento() {
        const tipo = document.getElementById('tipoDocumento').value;
        const container = document.getElementById('camposDinamicos');
        const sub = document.getElementById('docsDadosSub');

        if (tipo === 'procuracao') {
            sub.textContent = 'Procuração — informe o cliente outorgante';
            container.innerHTML = `
                <div class="fade-in">
                    <div class="form-group">
                        <label class="form-label">Cliente / Outorgante <span class="text-danger">*</span></label>
                        <input type="hidden" name="cliente_id" id="cliente_id">
                        <div class="ad-lookup">
                            <input type="text" id="cliente_nome" readonly placeholder="Clique para pesquisar..." onclick="abrirModal('cliente')">
                            <button type="button" title="Limpar" onclick="limparCliente()"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar cliente" onclick="abrirModal('cliente')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="docs-info">
                        <i class="fa-solid fa-lightbulb"></i>
                        <div>Os dados do <strong>outorgante</strong> (endereço, estado civil, profissão) vêm do cadastro do cliente, e os do <strong>outorgado</strong> vêm de <a href="/gerencial/MeuCadastro">Meu Cadastro</a>. Mantenha-os atualizados para um documento completo.</div>
                    </div>
                </div>`;
        } else {
            sub.textContent = 'Selecione um modelo para continuar';
            container.innerHTML = '';
        }
        atualizarBotao();
    }

    function atualizarBotao() {
        const tipo = document.getElementById('tipoDocumento').value;
        const cli = document.getElementById('cliente_id');
        document.getElementById('btnGerar').disabled = !(tipo && (!cli || cli.value));
    }

    function abrirModal(tipo) {
        if (tipo !== 'cliente') return;
        AdSearch.open({
            title: 'Selecionar cliente',
            subtitle: 'Cliente outorgante do documento',
            icon: 'fa-user',
            placeholder: 'Buscar por nome ou CPF/CNPJ...',
            items: clientes || [],
            columns: [
                { key: 'Nome', label: 'Cliente', main: true },
            ],
            subKey: 'Documento',
            searchKeys: ['Nome', 'Documento'],
            onSelect: c => selecionarCliente(c.id, c.Nome),
            allowClear: true,
            onClear: limparCliente,
            createLabel: 'Novo cliente',
            onCreate: () => window.open('/gerencial/Cliente', '_blank')
        });
    }

    function selecionarCliente(id, nome) {
        document.getElementById('cliente_id').value = id;
        document.getElementById('cliente_nome').value = nome || '';
        atualizarBotao();
    }
    function limparCliente() {
        const id = document.getElementById('cliente_id');
        if (!id) return;
        id.value = '';
        document.getElementById('cliente_nome').value = '';
        atualizarBotao();
    }
    function fecharModal() { AdSearch.close && AdSearch.close(); }

    document.getElementById('formDocumentos').addEventListener('submit', function(e) {
        const tipo = document.getElementById('tipoDocumento').value;
        const cli = document.getElementById('cliente_id');
        if (!tipo) { e.preventDefault(); alert('Selecione o modelo do documento.'); return; }
        if (cli && !cli.value) { e.preventDefault(); abrirModal('cliente'); return; }
        this.target = '_blank';
    });

    // pré-seleciona o único modelo disponível
    selecionarModelo('procuracao');
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
