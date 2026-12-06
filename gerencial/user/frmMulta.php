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
$idUser = $_SESSION['usuario_id'];

$listaForcli = ExSqlNET(
    "SELECT Id, Nome, Documento
     FROM forcli
     WHERE Inativo = 0
       AND idEmpresa = ?
     ORDER BY Nome ASC
     LIMIT 50
     ",
    null,
    [$idEmpresa]
);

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

$id = $_GET['id'] ?? null;
$Alterando = false;
$dados = null;
$msgRetorno = '';
$tipoMsg = '';

if ($id) {
    $dadosBusca = ExSqlNET(
        "SELECT multa.*,
                c.Nome AS ClienteNome,
                c.Documento AS ClienteDocumento,
                u.Nome AS NomeUsuario
         FROM multa
         LEFT JOIN forcli c ON c.Id = multa.Forcli
         LEFT JOIN user u ON u.Id = multa.idUser
         WHERE multa.Id = ?
           AND multa.idEmpresa = ?",
        null,
        [$id, $idEmpresa]
    );

    $dados = $dadosBusca[0] ?? null;
    $Alterando = !empty($dados);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar'])) {

    $dadosCadastro = [
        'id' => $id,
        'DataCadastro' => !empty($_POST['data']) ? $_POST['data'] : null,
        'idEmpresa' => $idEmpresa,
        'Forcli' => $_POST['clienteId'] ?? 0,
        'SerieMulta' => trim($_POST['serieMulta'] ?? ''),
        'CodigoProcesso' => trim($_POST['codigoProcesso'] ?? ''),
        'OrgaoFiscalizador' => trim($_POST['orgaoFiscalizador'] ?? ''),
        'PlacaVeiculo' => strtoupper(trim($_POST['placaVeiculo'] ?? '')),
        'PlacasAdicionais' => strtoupper(trim($_POST['placasAdicionais'] ?? '')),
        'RegistroCNH' => trim($_POST['registroCNH'] ?? ''),
        'PrazoDefesa' => !empty($_POST['prazoDefesa']) ? $_POST['prazoDefesa'] : null,
        'AutoSuspensiva' => isset($_POST['autoSuspensiva']) ? 1 : 0,
        'RecursoMulta' => isset($_POST['recursoMulta']) ? 1 : 0,
        'StatusMulta' => (int)($_POST['statusMulta'] ?? 0),
        'Observacao' => trim($_POST['observacao'] ?? ''),
        'EnviarLembrete' => isset($_POST['lembrete']) ? 1 : 0,
        'idUser' => $idUser,
        'UserAlt' => $idUser
    ];

    try {

        if (empty($dadosCadastro['Forcli'])) {
            $_SESSION['mensagem_erro'] = 'Necessário selecionar um cliente!';
            $msgRetorno = $_SESSION['mensagem_erro'];
            $tipoMsg = "error";
            header('Location: Multa');
            exit;
        }

        if (empty($dadosCadastro['SerieMulta'])) {
            $_SESSION['mensagem_erro'] = 'Necessário informar a série da multa!';
            $msgRetorno = $_SESSION['mensagem_erro'];
            $tipoMsg = "error";
            header('Location: Multa' . ($id ? '?id=' . $id : ''));
            exit;
        }

        if (!$Alterando) {
            $retorno = Multa($dadosCadastro, 'CADASTRAR');
        } else {
            $retorno = Multa($dadosCadastro, 'ATUALIZAR');
        }

        if ($retorno === '') {
            $_SESSION['mensagem_sucesso'] = $Alterando
                ? 'Multa atualizada com sucesso!'
                : 'Multa cadastrada com sucesso!';

            $msgRetorno = $_SESSION['mensagem_sucesso'];
            $tipoMsg = "success";

            header('Location: Multas');
            exit;
        } else {
            $_SESSION['mensagem_erro'] = 'Erro ao salvar multa: ' . $retorno;
            $msgRetorno = $_SESSION['mensagem_erro'];
            $tipoMsg = "error";
        }

    } catch (Exception $e) {
        $_SESSION['mensagem_erro'] = 'Erro interno: ' . $e->getMessage();
        $msgRetorno = $_SESSION['mensagem_erro'];
        $tipoMsg = "error";
    }
}

// ========================= EXCLUIR MULTA =========================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['excluir']) && $Alterando) {

    $dadosExcluir = [
        'id'        => (int)$id,
        'idEmpresa' => (int)$idEmpresa,
        'UserAlt'   => (int)$idUser
    ];
    $retorno = Multa($dadosExcluir, "EXCLUIR");
    if ($retorno === "") {
        $_SESSION['mensagem_sucesso'] = "Multa excluída com sucesso!";
    } else {
        $_SESSION['mensagem_erro'] = "Erro ao excluir multa: " . $retorno;
    }
    header("Location: Multas");
    exit;
}

?>
<?php $pageTitle = $Alterando ? 'Editar Multa' : 'Nova Multa'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmMulta.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmMulta.css') ?: time() ?>">
<body>
<?php include __DIR__ . '/../base/navbarUser.php'; ?>
<?php
    $statusList = [
        0 => 'Em Aberto', 1 => 'Defesa Enviada', 2 => 'Em Recurso', 3 => 'Deferida',
        4 => 'Indeferida', 5 => 'Finalizada', 6 => 'Elaboração de defesa', 7 => 'Defesa Enviada',
        8 => 'Elaboração de recurso', 9 => 'Recurso 1º instância enviado',
        10 => 'Recurso 2º instância enviado', 11 => 'Suspenso',
    ];
    $orgaos = ['Brigada Militar', 'PRF', 'DETRAN', 'DNIT', 'EPTC', 'Prefeitura', 'DAER', 'Outros'];
    $v = function ($k) use ($Alterando, $dados) { return $Alterando ? htmlspecialchars($dados[$k] ?? '') : ''; };
    $statusAtual = $Alterando ? (int)($dados['StatusMulta'] ?? 0) : 0;

    $msgRetorno = ''; $tipoMsg = '';
    if (isset($_SESSION['mensagem_sucesso'])) { $msgRetorno = $_SESSION['mensagem_sucesso']; $tipoMsg = 'success'; unset($_SESSION['mensagem_sucesso']); }
    if (isset($_SESSION['mensagem_erro']))    { $msgRetorno = $_SESSION['mensagem_erro'];    $tipoMsg = 'error';   unset($_SESSION['mensagem_erro']); }
?>

<div class="page-content multa-page">

    <!-- CABEÇALHO -->
    <div class="multa-hero">
        <div class="multa-hero-icon"><i class="fa-solid fa-file-invoice"></i></div>
        <div class="multa-hero-text">
            <h1><?= $Alterando ? 'Editar Multa' : 'Cadastro de Multa' ?></h1>
            <p>
                <?php if ($Alterando): ?>
                    Série <strong><?= $v('SerieMulta') ?: '—' ?></strong>
                    <?php if (!empty($dados['NomeUsuario'])): ?>
                        &nbsp;·&nbsp; <i class="fa-regular fa-user"></i> <?= htmlspecialchars($dados['NomeUsuario']) ?>
                        <?= !empty($dados['DataAlt']) ? ' · ' . date('d/m/Y H:i', strtotime($dados['DataAlt'])) : '' ?>
                    <?php endif; ?>
                <?php else: ?>
                    Preencha os dados da autuação para registrar uma nova multa.
                <?php endif; ?>
            </p>
        </div>
        <div class="multa-hero-actions">
            <?php if ($Alterando): ?>
                <span class="multa-status-pill"><i class="fa-solid fa-circle"></i> <?= $statusList[$statusAtual] ?? '' ?></span>
            <?php endif; ?>
            <a href="Multas" class="btn btn-hero"><i class="fa-solid fa-arrow-left"></i> Voltar para lista</a>
        </div>
    </div>

    <?php if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?>">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'triangle-exclamation' ?>"></i>
        <?= htmlspecialchars($msgRetorno) ?>
    </div>
    <?php endif; ?>

    <form method="post" id="formMulta">
        <input type="hidden" name="excluir" id="flagExcluir" disabled value="1">

        <div class="multa-layout">

            <!-- COLUNA PRINCIPAL -->
            <div class="multa-main">

                <!-- CLIENTE -->
                <div class="section-card">
                    <div class="section-card-header">
                        <div class="sc-icon"><i class="fa-solid fa-user"></i></div>
                        <div><h3>Cliente</h3><p>Quem recebeu a autuação</p></div>
                    </div>
                    <div class="section-card-body">
                        <div class="form-group">
                            <label class="form-label">Cliente <span class="req">*</span></label>
                            <div class="ad-lookup">
                                <input type="text" id="clienteNome" readonly placeholder="Clique para pesquisar um cliente..."
                                       value="<?= $v('ClienteNome') ?>" onclick="buscarCliente()">
                                <input type="hidden" name="clienteId" id="clienteId" value="<?= $Alterando ? (int)($dados['Forcli'] ?? 0) ?: '' : '' ?>">
                                <button type="button" title="Limpar" onclick="limparCliente()"><i class="fa-solid fa-xmark"></i></button>
                                <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="buscarCliente()"><i class="fa-solid fa-magnifying-glass"></i></button>
                            </div>
                            <div class="multa-cli-doc" id="clienteDoc"><?= $Alterando && !empty($dados['ClienteDocumento']) ? '<i class="fa-regular fa-id-card"></i> ' . htmlspecialchars($dados['ClienteDocumento']) : '' ?></div>
                        </div>
                    </div>
                </div>

                <!-- DADOS DA AUTUAÇÃO -->
                <div class="section-card">
                    <div class="section-card-header">
                        <div class="sc-icon"><i class="fa-solid fa-clipboard-list"></i></div>
                        <div><h3>Dados da Autuação</h3><p>Identificação da multa e do processo</p></div>
                    </div>
                    <div class="section-card-body">
                        <div class="form-grid">
                            <div class="form-group col-4">
                                <label class="form-label">Data</label>
                                <input type="date" name="data" class="form-control"
                                       value="<?= $Alterando && !empty($dados['DataCadastro']) ? date('Y-m-d', strtotime($dados['DataCadastro'])) : date('Y-m-d') ?>">
                            </div>
                            <div class="form-group col-4">
                                <label class="form-label">Série da Multa <span class="req">*</span></label>
                                <input type="text" name="serieMulta" class="form-control" required placeholder="Ex.: A123456789" value="<?= $v('SerieMulta') ?>">
                            </div>
                            <div class="form-group col-4">
                                <label class="form-label">Número do Processo</label>
                                <input type="text" name="codigoProcesso" class="form-control" placeholder="Nº do processo" value="<?= $v('CodigoProcesso') ?>">
                            </div>
                            <div class="form-group col-6">
                                <label class="form-label">Órgão Fiscalizador</label>
                                <select name="orgaoFiscalizador" class="form-control">
                                    <option value="">Selecione</option>
                                    <?php foreach ($orgaos as $o): ?>
                                        <option value="<?= $o ?>" <?= ($Alterando && ($dados['OrgaoFiscalizador'] ?? '') === $o) ? 'selected' : '' ?>><?= $o ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group col-6">
                                <label class="form-label">Registro CNH</label>
                                <input type="text" name="registroCNH" class="form-control" placeholder="Nº da CNH do condutor" value="<?= $v('RegistroCNH') ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- VEÍCULO -->
                <div class="section-card">
                    <div class="section-card-header">
                        <div class="sc-icon"><i class="fa-solid fa-car"></i></div>
                        <div><h3>Veículo</h3><p>Placas envolvidas na autuação</p></div>
                    </div>
                    <div class="section-card-body">
                        <div class="form-grid">
                            <div class="form-group col-4">
                                <label class="form-label">Placa Principal</label>
                                <input type="text" name="placaVeiculo" class="form-control input-placa" maxlength="10" placeholder="AAA0A00" value="<?= $v('PlacaVeiculo') ?>">
                            </div>
                            <div class="form-group col-8">
                                <label class="form-label">Placas Adicionais</label>
                                <input type="text" name="placasAdicionais" class="form-control input-upper" placeholder="AAA0A00, BBB1B11" value="<?= $v('PlacasAdicionais') ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- OBSERVAÇÃO -->
                <div class="section-card">
                    <div class="section-card-header">
                        <div class="sc-icon"><i class="fa-solid fa-comment-dots"></i></div>
                        <div><h3>Observação</h3><p>Anotações internas sobre a multa</p></div>
                    </div>
                    <div class="section-card-body">
                        <textarea name="observacao" class="form-control" rows="5" placeholder="Observações sobre a multa..."><?= $v('Observacao') ?></textarea>
                    </div>
                </div>
            </div>

            <!-- COLUNA LATERAL -->
            <aside class="multa-side">
                <div class="section-card">
                    <div class="section-card-header">
                        <div class="sc-icon"><i class="fa-solid fa-scale-balanced"></i></div>
                        <div><h3>Situação</h3><p>Prazo e andamento</p></div>
                    </div>
                    <div class="section-card-body">
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select name="statusMulta" class="form-control">
                                <?php foreach ($statusList as $val => $nome): ?>
                                    <option value="<?= $val ?>" <?= $statusAtual === $val ? 'selected' : '' ?>><?= $nome ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Prazo de Defesa</label>
                            <input type="date" name="prazoDefesa" id="prazoDefesa" class="form-control"
                                   value="<?= $Alterando && !empty($dados['PrazoDefesa']) ? date('Y-m-d', strtotime($dados['PrazoDefesa'])) : '' ?>">
                            <div class="multa-prazo" id="prazoInfo"></div>
                        </div>

                        <div class="multa-toggles">
                            <label class="multa-toggle">
                                <input type="checkbox" name="autoSuspensiva" id="autoSuspensiva" <?= $Alterando && !empty($dados['AutoSuspensiva']) ? 'checked' : '' ?>>
                                <span class="mt-box"><i class="fa-solid fa-check"></i></span>
                                <span class="mt-text"><strong>Autossuspensiva</strong><small>Suspende o direito de dirigir</small></span>
                            </label>
                            <label class="multa-toggle">
                                <input type="checkbox" name="recursoMulta" <?= $Alterando && !empty($dados['RecursoMulta']) ? 'checked' : '' ?>>
                                <span class="mt-box"><i class="fa-solid fa-check"></i></span>
                                <span class="mt-text"><strong>Recurso de Multa</strong><small>Há recurso em andamento</small></span>
                            </label>
                            <label class="multa-toggle">
                                <input type="checkbox" name="lembrete" <?= $Alterando && !empty($dados['EnviarLembrete']) ? 'checked' : '' ?>>
                                <span class="mt-box"><i class="fa-solid fa-check"></i></span>
                                <span class="mt-text"><strong>Ativar Lembrete</strong><small>Avisar antes do prazo</small></span>
                            </label>
                        </div>

                        <div class="multa-alerta" id="alertaAuto">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            Multa autossuspensiva — atenção redobrada ao prazo de defesa.
                        </div>
                    </div>
                </div>
            </aside>
        </div>

        <!-- AÇÕES -->
        <div class="multa-actions">
            <a href="Multas" class="btn btn-outline"><i class="fa-solid fa-list"></i> Listar Multas</a>
            <div class="multa-actions-right">
                <?php if ($Alterando): ?>
                    <button type="button" class="btn btn-danger-outline" onclick="excluirMulta()"><i class="fa-solid fa-trash"></i> Excluir</button>
                    <button type="button" class="btn btn-outline" onclick="window.open('Multa/Imprimir?id=<?= (int)$id ?>', '_blank')"><i class="fa-solid fa-print"></i> Gerar PDF</button>
                <?php endif; ?>
                <button type="submit" name="salvar" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> <?= $Alterando ? 'Salvar Alterações' : 'Salvar Multa' ?></button>
            </div>
        </div>
    </form>
</div>

<script>
function buscarCliente() {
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
            document.getElementById('clienteId').value   = c.Id;
            document.getElementById('clienteNome').value = c.Nome || '';
            document.getElementById('clienteDoc').innerHTML = c.Documento ? '<i class="fa-regular fa-id-card"></i> ' + String(c.Documento).replace(/</g, '&lt;') : '';
        },
        allowClear: true,
        onClear: limparCliente
    });
}
function limparCliente() {
    document.getElementById('clienteId').value = '';
    document.getElementById('clienteNome').value = '';
    document.getElementById('clienteDoc').innerHTML = '';
}
function excluirMulta() {
    AdConfirm.open({
        title: 'Excluir multa?',
        message: 'Esta ação não pode ser desfeita.',
        details: [['Série', <?= json_encode($Alterando ? ($dados['SerieMulta'] ?? '') : '') ?>], ['Cliente', <?= json_encode($Alterando ? ($dados['ClienteNome'] ?? '') : '') ?>]],
        confirmText: 'Excluir', variant: 'danger',
        onConfirm: () => {
            const f = document.getElementById('formMulta');
            document.getElementById('flagExcluir').disabled = false;
            f.noValidate = true;
            f.submit();
        }
    });
}
document.getElementById('formMulta').addEventListener('submit', function (e) {
    if (document.getElementById('flagExcluir').disabled && !document.getElementById('clienteId').value) {
        e.preventDefault();
        buscarCliente();
    }
});
(function () {
    const auto = document.getElementById('autoSuspensiva');
    const alerta = document.getElementById('alertaAuto');
    const sync = () => alerta.style.display = auto.checked ? 'flex' : 'none';
    auto.addEventListener('change', sync); sync();

    const prazo = document.getElementById('prazoDefesa');
    const info = document.getElementById('prazoInfo');
    const upd = () => {
        info.className = 'multa-prazo'; info.textContent = '';
        if (!prazo.value) return;
        const hoje = new Date(); hoje.setHours(0,0,0,0);
        const d = new Date(prazo.value + 'T00:00:00');
        const dias = Math.round((d - hoje) / 86400000);
        if (dias < 0)        { info.classList.add('vencido'); info.textContent = 'Prazo vencido há ' + (-dias) + ' dia(s)'; }
        else if (dias === 0) { info.classList.add('urgente'); info.textContent = 'Prazo vence hoje'; }
        else if (dias <= 7)  { info.classList.add('urgente'); info.textContent = 'Faltam ' + dias + ' dia(s)'; }
        else                 { info.classList.add('ok');      info.textContent = 'Faltam ' + dias + ' dias'; }
    };
    prazo.addEventListener('change', upd); upd();

    document.querySelectorAll('.input-placa, .input-upper').forEach(i => i.addEventListener('input', () => { i.value = i.value.toUpperCase(); }));
})();
</script>
<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
