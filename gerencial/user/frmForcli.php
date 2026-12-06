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

// ================= CONSULTA CEP AJAX =================
if (isset($_GET['consultarCepAjax'])) {

    $cep = $_GET['cep'] ?? '';

    $retorno = consultarCep($cep);

    header('Content-Type: application/json');
    echo json_encode($retorno);
    exit;
}

// ================= CONSULTA CNPJ AJAX =================
if (isset($_GET['consultarCnpjAjax'])) {
    $cnpj = $_GET['cnpj'] ?? '';
    
    // Função para consultar a API do CNPJ
    function buscarDadosCNPJ($cnpj) {
        $url = "https://open.cnpja.com/office/$cnpj";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        $response = curl_exec($ch);

        if(curl_errno($ch)) {
            $erro = curl_error($ch);
            curl_close($ch);
            return ['error' => $erro];
        }

        $data = json_decode($response, true);
        if(json_last_error() !== JSON_ERROR_NONE) {
            return ['error' => 'Erro ao decodificar JSON'];
        }
        return $data;
    }

    $retorno = buscarDadosCNPJ($cnpj);
    header('Content-Type: application/json');
    echo json_encode($retorno);
    exit;
}

$id = $_GET['id'] ?? null;

// ABRINDO ARQUIVO
// ?abrirArquivo=1&id=N          -> JSON (compatibilidade)
// ?abrirArquivo=1&id=N&raw=1    -> entrega o arquivo binário (inline) para abrir direto em nova aba
if (isset($_GET['abrirArquivo'])) {

    // descarta qualquer saída anterior (warnings/BOM) para não quebrar os headers
    while (ob_get_level() > 0) { ob_end_clean(); }

    $idArquivo = (int)($_GET['idArquivo'] ?? $_GET['id'] ?? 0);
    $idEmpresa = (int)($_SESSION['idEmpresa'] ?? 0);

    $arquivo = ExSqlNET("
        SELECT id, NomeArquivo, ArquivoBase64
        FROM arquivos
        WHERE id = ? AND idEmpresa = ?
    ", null, [$idArquivo, $idEmpresa]);

    if (!empty($_GET['raw'])) {
        $row = $arquivo[0] ?? null;
        if (!$row || empty($row['ArquivoBase64'])) {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<p style="font-family:sans-serif;padding:24px">Arquivo não encontrado.</p>';
            exit;
        }
        $conteudo = $row['ArquivoBase64'];
        $mime = 'application/octet-stream';
        if (preg_match('/^data:([^;,]+)?(;base64)?,/i', $conteudo, $m)) {
            if (!empty($m[1])) $mime = $m[1];
            $conteudo = substr($conteudo, strlen($m[0]));
        } elseif (preg_match('/\.pdf$/i', $row['NomeArquivo'] ?? '')) {
            $mime = 'application/pdf';
        }
        $bin = base64_decode($conteudo);
        if ($bin === false) { http_response_code(500); echo 'Arquivo corrompido.'; exit; }
        $nome = $row['NomeArquivo'] ?: ('arquivo_' . $idArquivo);
        $nomeAscii = preg_replace('/[^A-Za-z0-9._-]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nome) ?: 'arquivo');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($bin));
        header("Content-Disposition: inline; filename=\"{$nomeAscii}\"; filename*=UTF-8''" . rawurlencode($nome));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=0');
        echo $bin;
        exit;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(["rows" => $arquivo], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (isset($_GET['excluirArquivo'])) {

    header('Content-Type: application/json; charset=utf-8');

    try {

        $idArquivo = (int)($_GET['id'] ?? 0);
        $idEmpresa = (int)($_SESSION['idEmpresa'] ?? 0);

        if (!$idArquivo || !$idEmpresa) {
            throw new Exception("Parâmetros inválidos");
        }

        $stmt = $dbGeralNET->prepare("
            DELETE FROM arquivos 
            WHERE id = ? AND idEmpresa = ?
        ");

        $stmt->execute([$idArquivo, $idEmpresa]);

        echo json_encode([
            "success" => true,
            "deletedRows" => $stmt->rowCount()
        ]);
        exit;

    } catch (Throwable $e) {

        echo json_encode([
            "success" => false,
            "error" => $e->getMessage()
        ]);
        exit;
    }
}

if ($id) {
    $dados = ExSqlNET(
        "SELECT *,
        (
            SELECT IFNULL(SUM(mi.TotalItem),0)
            FROM movimentoitem mi
            INNER JOIN movimento m 
                ON m.id = mi.ControleMovimento
            WHERE(m.Forcli = forcli.id OR m.ForcliRepasse = forcli.id)
            AND m.idEmpresa = ".$idEmpresa."
            AND m.Status in(0, 3)
        ) AS TotalDevedor

         FROM forcli
         WHERE id = ?
           AND idEmpresa = ?",
        null,
        [$id, $_SESSION['idEmpresa']]
    );

    $dados = $dados[0] ?? null; // pega o registro
    $Alterando = true;

} else {
    $Alterando = false;
}


$arquivos = [];

if ($id) {

    $arquivos = ExSqlNET("
        SELECT id, Tipo, Descricao, NomeArquivo
        FROM arquivos
        WHERE idEmpresa = ? AND idForcli = ?
        ORDER BY id DESC
    ", null, [$_SESSION['idEmpresa'], $id]);
}

$msgRetorno =  '';
$tipoMsg = '';

// POST maior que post_max_size: o PHP descarta $_POST inteiro (documentos grandes em base64)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $_SESSION['mensagem_erro'] = 'Os arquivos enviados excedem o limite do servidor (' . ini_get('post_max_size') . '). Envie arquivos menores ou um de cada vez.';
    header('Location: ' . ($id ? 'Cliente?id=' . (int)$id : 'Clientes'));
    exit;
}

// Grava os documentos novos enviados em documentos_json; retorna lista de erros
function salvarDocumentosForcli($idForcli) {
    $erros = [];
    $documentos = json_decode($_POST['documentos_json'] ?? '[]', true);
    if (!is_array($documentos) || !$idForcli) return $erros;
    foreach ($documentos as $d) {
        if (!is_array($d) || empty($d['novo'])) continue; // ignora arquivos já gravados
        $tipo = $d['tipo'] ?? null;
        $nome = $d['nome'] ?? '';
        $base64 = $d['base64'] ?? null;
        if (!$tipo || !$nome || !$base64) { $erros[] = ($nome ?: 'Arquivo') . ': dados incompletos (tipo/arquivo)'; continue; }
        $ret = Arquivo([
            'idEmpresa'     => $_SESSION['idEmpresa'],
            'idForcli'      => $idForcli,
            'Tipo'          => $tipo,
            'Descricao'     => $d['descricao'] ?? '',
            'NomeArquivo'   => $nome,
            'ArquivoBase64' => $base64
        ], "CADASTRAR");
        if ($ret !== "") {
            error_log('frmForcli upload: ' . (is_object($ret) ? $ret->getMessage() : $ret));
            $erros[] = $nome . ': falha ao gravar';
        }
    }
    return $erros;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar']) || isset($_POST['excluir'])) {
    
    $dados = [];

    $dados['Tipo'] = $_POST['Tipo'] ?? null;
    switch ($dados['Tipo']) {
        case 1:
            $dados['Tipo'] =  1; //Despachante
            break;
        case 2:
            $dados['Tipo'] = 2; //Revenda
            break;
        case 3:
            $dados['Tipo'] = 3; //Fornecedor
            break;
        case 4:
            $dados['Tipo'] = 4; //Consumidor Final
            break;
        case 5:
            $dados['Tipo'] = 5; //Desmanche
            break;
    }

    $dados['idEmpresa'] = $_SESSION['idEmpresa']  ?? null;
    
    $dados['Inativo'] = (int)!empty($_POST['inativo']);

    $dados['Descricao'] = $_POST['Descricao'] ?? "";
    $dados['id'] = $id;
    $dados['Nome'] = $_POST['Nome'] ?? "";
    $dados['Documento'] = $_POST['Documento'] ?? "";
    $dados['RazaoSocial'] = $_POST['RazaoSocial'] ?? "";
    $dados['TipoDocumento'] = 0;
    $dados['Email'] = $_POST['Email'] ?? "";
    $dados['Telefone'] = $_POST['Telefone'] ?? "";
    $dados['DataCadastro'] = date('Y-m-d H:i:s');
    $dados['CEP'] = $_POST['CEP'] ?? "";
    $dados['UF'] = $_POST['UF'] ?? "";
    $dados['Bairro'] = $_POST['Bairro'] ?? "";
    $dados['Cidade'] = $_POST['Cidade'] ?? "";
    $dados['Rua'] = $_POST['Rua'] ?? "";
    $dados['NumeroEndereco'] = $_POST['NumeroEndereco'] ?? "";
    $dados['Obs'] = $_POST['Obs'] ?? "";
    
    $dados['Grupo'] = !empty($_POST['grupo']) ? (int)$_POST['grupo'] : 0;    
    $dados['Profissao'] = $_POST['Profissao'] ?? "";

    $dados['EstadoCivil'] = $_POST['EstadoCivil'] ?? 0;

    $dados['NumeroCNH'] = $_POST['NumeroCNH'] ?? "";

    $dados['DataNasc'] = null;
    if (!empty($_POST['DataNasc'])) {
        $data = DateTime::createFromFormat('d/m/Y', $_POST['DataNasc']);
        if ($data && $data->format('d/m/Y') === $_POST['DataNasc']) {
            $hoje = new DateTime();
            if ($data <= $hoje && $data->format('Y') >= 1900) {
                $dados['DataNasc'] = $data->format('Y-m-d');
            }
        }
    }

    if($Alterando == False){
        $dados['TotalDevedor'] = 0;
    }else{
        $total = ExSqlNET(
            "SELECT IFNULL(SUM(mi.TotalItem),0) As TotalDevedor
                FROM movimentoitem mi
                INNER JOIN movimento m 
                    ON m.id = mi.ControleMovimento
                WHERE m.Forcli = ".$id."
                AND m.idEmpresa = ".$idEmpresa."
                AND m.Status = 0",
            null
            );
        $total = $total[0] ?? [];
        $dados['TotalDevedor'] = $total['TotalDevedor'] ?? 0;
    }
    

    if ($Alterando === false){

        // VERIFICA SE JÁ EXISTE FORCLI COM MESMO CNPJ ATIVO
        $sqlExiste = " SELECT id, Nome FROM forcli WHERE idEmpresa = ?  AND Documento = ? AND Inativo = 0 LIMIT 1 ";
        $forcliExiste = ExSqlNET($sqlExiste, null,[$_SESSION['idEmpresa'],$dados['Documento']]);
        if (!empty($forcliExiste)) {
            $_SESSION['mensagem_erro'] = "Já existe um Cliente / Fornecedor ativo cadastrado com este Documento!";
            $tipoMsg = "error";
            header('Location: Clientes');
            exit;
        }

        $dados['Codigo'] = retornaProximoCod("forcli");
        $retorno = Forcli($dados, "CADASTRAR");

        if ($retorno === "") {

            // PEGANDO O ID DO FORCLI CADASTRADO AQUI NA HORA
            $result = ExSqlNET("SELECT id FROM forcli WHERE idEmpresa = ? AND Codigo = ? LIMIT 1
            ", null, [$_SESSION['idEmpresa'], $dados['Codigo']]);
            $dados['idForcli'] = $result[0]['id'] ?? null;

            $errosDocs = salvarDocumentosForcli($dados['idForcli']);
            if ($errosDocs) {
                $_SESSION['mensagem_erro'] = 'Cliente cadastrado, mas houve erro nos documentos: ' . implode('; ', $errosDocs);
            }

            $msgRetorno = "Cliente / Fornecedor cadastrado com sucesso!";
            $tipoMsg = "success";
            $_SESSION['mensagem_sucesso'] = $msgRetorno;
            header('Location: Clientes');
            exit;

        } else {
            $msgRetorno = "Erro ao cadastrar o Cliente / Fornecedor. Erro -> ". $retorno;
            $tipoMsg = "error";
            header('Location: Clientes');
            exit;
        }
    }else if ($Alterando === true && isset($_POST['salvar'])){

        $retorno = Forcli($dados, "ATUALIZAR");
        $errosDocs = salvarDocumentosForcli($dados['id']);
        if ($errosDocs) {
            $_SESSION['mensagem_erro'] = 'Houve erro ao gravar documentos: ' . implode('; ', $errosDocs);
        }

        if ($retorno === "") {
            $msgRetorno = "Cliente / Fornecedor atualizado com sucesso!";
            $tipoMsg = "success";
            $_SESSION['mensagem_sucesso'] = $msgRetorno;
            header('Location: Clientes');
            exit;
        } else {
            $msgRetorno = "Erro ao atualizar o Cliente / Fornecedor. Erro -> ". $retorno;
            $tipoMsg = "error";
            $_SESSION['mensagem_erro'] = $msgRetorno;
            header('Location: Clientes');
            exit;
        }

    }else if(isset($_POST['excluir'])){
        // exclui todos os arquivos do cliente ($d não existe aqui — antes gerava warning e quebrava o redirect)
        $dadosArquivo = ['idEmpresa' => $_SESSION['idEmpresa'], 'idForcli' => $dados['id']];
        Arquivo($dadosArquivo, "EXCLUIR");
        $retorno = Forcli($dados, "EXCLUIR");
        if ($retorno === "") {
            $msgRetorno = "Cliente / Fornecedor excluído com sucesso!";
            $_SESSION['mensagem_sucesso'] = $msgRetorno;
            $tipoMsg = "success";
            header('Location: Clientes');
            exit;
        } else {
            $msgRetorno = "Erro ao excluir o Cliente / Fornecedor. Erro -> ". $retorno;
            $tipoMsg = "error";
            $_SESSION['mensagem_erro'] = $msgRetorno;
            header('Location: Clientes');
            exit;
        }
    }

}

$nomeGrupo = '';
$grupos = ExSqlNET("SELECT Id, Nome FROM grupos WHERE idEmpresa = ? AND Tipo = 'C' ORDER BY Nome ", null, [$_SESSION['idEmpresa']]);
if (!empty($dados['Grupo'])) {
    $grupoSelecionado = ExSqlNET("SELECT Nome FROM grupos  WHERE Id = ? AND idEmpresa = ? ", null, [$dados['Grupo'], $_SESSION['idEmpresa']]);
    if ($grupoSelecionado) {
        $nomeGrupo = $grupoSelecionado[0]['Nome'];
    }
}
// mensagens vindas de redirect (ex.: limite de upload)
if (!empty($_SESSION['mensagem_erro']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $msgRetorno = $_SESSION['mensagem_erro'];
    $tipoMsg = 'error';
    unset($_SESSION['mensagem_erro']);
}
$postMaxBytes = (function ($v) { $v = trim((string)$v); $n = (float)$v; $u = strtolower(substr($v, -1));
    if ($u === 'g') $n *= 1024 * 1024 * 1024; elseif ($u === 'm') $n *= 1024 * 1024; elseif ($u === 'k') $n *= 1024; return (int)$n; })(ini_get('post_max_size'));
$hojeISO = date('Y-m-d');
$linkExtrato = $Alterando ? "Cliente/Extrato?cliente={$id}&dataInicial={$hojeISO}&dataFinal={$hojeISO}" : '';
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Cliente / Fornecedor - Autodoc</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/gerencial/img/favicon.png">
    <link rel="stylesheet" href="/gerencial/css/design-system.css?v=<?= @filemtime(__DIR__.'/../css/design-system.css') ?: time() ?>">
    <link rel="stylesheet" href="/gerencial/css/pages/frmForcli.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmForcli.css') ?: time() ?>">
    <script>(function(){var t=localStorage.getItem('theme');if(t)document.documentElement.setAttribute('data-theme',t);})();</script>
</head>
<body>

<?php include __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content forcli-page">
    <form method="post" id="formForcli">

        <div class="page-header">
            <div class="page-header-left">
                <h1><?= $Alterando ? 'Editar Cliente / Fornecedor' : 'Novo Cliente / Fornecedor' ?></h1>
                <p><?= $Alterando ? 'Atualize os dados cadastrais, endereço e documentos.' : 'Preencha os dados para cadastrar um novo cliente ou fornecedor.' ?></p>
            </div>
            <div class="page-header-actions">
                <a href="Clientes" class="btn btn-outline"><i class="fa-solid fa-arrow-left"></i> Voltar</a>
                <?php if ($Alterando): ?>
                    <a href="<?= $linkExtrato ?>" class="btn btn-outline"><i class="fa-solid fa-file-invoice-dollar"></i> Extrato</a>
                <?php endif; ?>
                <button type="submit" name="salvar" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> <?= $Alterando ? 'Atualizar' : 'Salvar' ?></button>
            </div>
        </div>

        <?php if ($msgRetorno): ?>
        <div class="alert <?= $tipoMsg === 'success' ? 'alert-success' : 'alert-danger' ?>">
            <i class="fa-solid <?= $tipoMsg === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
            <span><?= htmlspecialchars($msgRetorno) ?></span>
        </div>
        <?php endif;
        if ($tipoMsg === 'success') { $_POST = []; } ?>

        <?php if ($Alterando): ?>
        <div class="forcli-summary">
            <div class="forcli-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim($dados['Nome'] ?? '?'), 0, 1))) ?></div>
            <div class="forcli-summary-info">
                <strong><?= htmlspecialchars($dados['Nome'] ?? '') ?></strong>
                <span><?= htmlspecialchars(implode(' · ', array_filter([trim($dados['Documento'] ?? ''), $nomeGrupo ? 'Grupo ' . $nomeGrupo : '']))) ?: 'Sem documento informado' ?></span>
            </div>
            <div class="forcli-summary-badges">
                <?php if (!empty($dados['Inativo'])): ?>
                    <span class="badge badge-muted"><i class="fa-solid fa-ban"></i> Inativo</span>
                <?php else: ?>
                    <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Ativo</span>
                <?php endif; ?>
                <span class="badge badge-accent"><i class="fa-solid fa-paperclip"></i> <?= count($arquivos ?: []) ?> documento(s)</span>
            </div>
            <div class="forcli-summary-kpi <?= ((float)($dados['TotalDevedor'] ?? 0)) > 0 ? 'is-debt' : '' ?>">
                <span>Saldo em aberto</span>
                <strong>R$ <?= number_format((float)($dados['TotalDevedor'] ?? 0), 2, ',', '.') ?></strong>
            </div>
        </div>
        <?php endif; ?>

        <!-- DADOS PRINCIPAIS -->
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-id-card"></i></div>
                <div><h3>Dados principais</h3><p>Identificação, tipo e grupo do cadastro</p></div>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-4">
                        <label class="form-label">Documento (CPF / CNPJ) <span class="text-danger">*</span></label>
                        <input type="text" id="Documento" name="Documento" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['Documento'] ?? '') : '' ?>"
                            oninput="mascararDocumento(this)" placeholder="000.000.000-00">
                        <small class="forcli-hint"><i class="fa-solid fa-wand-magic-sparkles"></i> CNPJ preenche os dados automaticamente</small>
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label">Nome <span class="text-danger">*</span></label>
                        <input type="text" id="Nome" name="Nome" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['Nome'] ?? '') : '' ?>" placeholder="Nome completo ou fantasia">
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label">Razão social</label>
                        <input type="text" id="RazaoSocial" name="RazaoSocial" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['RazaoSocial'] ?? '') : '' ?>" placeholder="Razão social">
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label">Tipo de cliente</label>
                        <select name="Tipo" class="form-control">
                            <option value="1" <?= ($Alterando && $dados['Tipo'] == 1) ? 'selected' : '' ?>>Despachante</option>
                            <option value="2" <?= ($Alterando && $dados['Tipo'] == 2) ? 'selected' : '' ?>>Revenda</option>
                            <option value="3" <?= ($Alterando && $dados['Tipo'] == 3) ? 'selected' : '' ?>>Fornecedor</option>
                            <option value="4" <?= ($Alterando && $dados['Tipo'] == 4) ? 'selected' : '' ?>>Consumidor Final</option>
                            <option value="5" <?= ($Alterando && $dados['Tipo'] == 5) ? 'selected' : '' ?>>Desmanche</option>
                        </select>
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label">Grupo</label>
                        <input type="hidden" name="grupo" id="grupo_id" value="<?= htmlspecialchars((string)($dados['Grupo'] ?? '')) ?>">
                        <div class="ad-lookup">
                            <input type="text" id="grupo_nome" readonly value="<?= htmlspecialchars($nomeGrupo) ?>"
                                   placeholder="Clique para pesquisar..." onclick="abrirModal('grupo')">
                            <button type="button" title="Limpar" onclick="limparGrupo()"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar grupo" onclick="abrirModal('grupo')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label">Situação</label>
                        <label class="forcli-check">
                            <input type="checkbox" id="inativo" name="inativo" value="1" <?= ($Alterando && $dados['Inativo'] == 1) ? 'checked' : '' ?>>
                            <span>Cadastro <strong>inativo</strong><small>Não aparece nas pesquisas e seleções</small></span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <div class="forcli-two-cols">
            <!-- CONTATO -->
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-phone"></i></div>
                    <div><h3>Contato</h3><p>Telefone, e-mail e observações</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-6">
                            <label class="form-label">Telefone</label>
                            <input type="text" id="Telefone" name="Telefone" class="form-control"
                                value="<?= $Alterando ? htmlspecialchars($dados['Telefone'] ?? '') : '' ?>"
                                oninput="formatarTelefone(this)" placeholder="(00) 00000-0000">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label">E-mail</label>
                            <input type="email" id="Email" name="Email" class="form-control"
                                value="<?= $Alterando ? htmlspecialchars($dados['Email'] ?? '') : '' ?>" placeholder="email@exemplo.com">
                        </div>
                        <div class="form-group col-12">
                            <label class="form-label">Observações</label>
                            <textarea id="Obs" name="Obs" class="form-control" rows="4"
                                placeholder="Observações sobre o cliente..."><?= htmlspecialchars($dados['Obs'] ?? '') ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- DADOS ADICIONAIS -->
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-user-tag"></i></div>
                    <div><h3>Dados pessoais</h3><p>Usados em procurações e contratos</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-grid">
                        <div class="form-group col-6">
                            <label class="form-label">Estado civil</label>
                            <select name="EstadoCivil" id="EstadoCivil" class="form-control">
                                <option value="0">Selecione</option>
                                <option value="1" <?= ($Alterando && ($dados['EstadoCivil'] ?? '') == 1) ? 'selected' : '' ?>>Solteiro(a)</option>
                                <option value="2" <?= ($Alterando && ($dados['EstadoCivil'] ?? '') == 2) ? 'selected' : '' ?>>Casado(a)</option>
                                <option value="3" <?= ($Alterando && ($dados['EstadoCivil'] ?? '') == 3) ? 'selected' : '' ?>>Divorciado(a)</option>
                                <option value="4" <?= ($Alterando && ($dados['EstadoCivil'] ?? '') == 4) ? 'selected' : '' ?>>Viúvo(a)</option>
                                <option value="5" <?= ($Alterando && ($dados['EstadoCivil'] ?? '') == 5) ? 'selected' : '' ?>>União estável</option>
                            </select>
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label">Data de nascimento</label>
                            <input type="text" id="DataNasc" name="DataNasc" class="form-control" placeholder="dd/mm/aaaa" maxlength="10"
                                value="<?= $Alterando && !empty($dados['DataNasc']) ? date('d/m/Y', strtotime($dados['DataNasc'])) : '' ?>"
                                oninput="mascararData(this)">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label">Profissão</label>
                            <input type="text" id="Profissao" name="Profissao" class="form-control"
                                value="<?= $Alterando ? htmlspecialchars($dados['Profissao'] ?? '') : '' ?>" placeholder="Profissão">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label">Número CNH</label>
                            <input type="text" id="NumeroCNH" name="NumeroCNH" class="form-control"
                                value="<?= $Alterando ? htmlspecialchars($dados['NumeroCNH'] ?? '') : '' ?>" placeholder="Registro CNH">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ENDEREÇO -->
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-location-dot"></i></div>
                <div><h3>Endereço</h3><p>Informe o CEP para preencher automaticamente</p></div>
            </div>
            <div class="section-card-body">
                <div class="form-grid">
                    <div class="form-group col-2">
                        <label class="form-label">CEP</label>
                        <input type="text" id="CEP" name="CEP" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['CEP'] ?? '') : '' ?>" placeholder="00000-000" maxlength="9">
                    </div>
                    <div class="form-group col-8">
                        <label class="form-label">Rua / Logradouro</label>
                        <input type="text" id="Rua" name="Rua" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['Rua'] ?? '') : '' ?>" placeholder="Rua, Avenida...">
                    </div>
                    <div class="form-group col-2">
                        <label class="form-label">Número</label>
                        <input type="text" id="NumeroEndereco" name="NumeroEndereco" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['NumeroEndereco'] ?? '') : '' ?>" placeholder="Nº">
                    </div>
                    <div class="form-group col-4">
                        <label class="form-label">Bairro</label>
                        <input type="text" id="Bairro" name="Bairro" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['Bairro'] ?? '') : '' ?>" placeholder="Bairro">
                    </div>
                    <div class="form-group col-6">
                        <label class="form-label">Cidade</label>
                        <input type="text" id="Cidade" name="Cidade" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['Cidade'] ?? '') : '' ?>" placeholder="Cidade">
                    </div>
                    <div class="form-group col-2">
                        <label class="form-label">UF</label>
                        <input type="text" id="UF" name="UF" class="form-control"
                            value="<?= $Alterando ? htmlspecialchars($dados['UF'] ?? '') : '' ?>" placeholder="RS" maxlength="2" style="text-transform:uppercase;">
                    </div>
                </div>
            </div>
        </div>

        <!-- DOCUMENTOS -->
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-paperclip"></i></div>
                <div><h3>Documentos do cliente</h3><p>CNH, procurações, contratos e AITs. Novos arquivos são gravados ao salvar.</p></div>
                <div class="sc-actions"><span class="badge badge-accent" id="docCount">0</span></div>
            </div>
            <div class="section-card-body">
                <div class="forcli-upload">
                    <div class="form-grid">
                        <div class="form-group col-3">
                            <label class="form-label">Tipo <span class="text-danger">*</span></label>
                            <select id="docTipo" class="form-control">
                                <option value="">Selecione</option>
                                <option value="CNH">CNH</option>
                                <option value="PROCURACAO">Procuração</option>
                                <option value="HONORARIOS">Contrato de Honorários</option>
                                <option value="AIT">AIT</option>
                            </select>
                        </div>
                        <div class="form-group col-4">
                            <label class="form-label">Descrição</label>
                            <input type="text" id="docDescricao" class="form-control" placeholder="Descrição do documento">
                        </div>
                        <div class="form-group col-3">
                            <label class="form-label">Arquivo <span class="text-danger">*</span></label>
                            <label class="forcli-file" for="docArquivo">
                                <i class="fa-solid fa-cloud-arrow-up"></i>
                                <span id="docArquivoNome">Escolher arquivo...</span>
                            </label>
                            <input type="file" id="docArquivo" class="forcli-file-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx">
                        </div>
                        <div class="form-group col-2 forcli-upload-btn">
                            <button type="button" class="btn btn-accent" onclick="adicionarDocumento()"><i class="fa-solid fa-plus"></i> Adicionar</button>
                        </div>
                    </div>
                </div>

                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr><th style="width:170px">Tipo</th><th>Descrição</th><th>Arquivo</th><th style="width:110px">Situação</th><th style="width:100px;text-align:right">Ações</th></tr>
                        </thead>
                        <tbody id="gridDocumentos"></tbody>
                    </table>
                </div>
                <input type="hidden" name="documentos_json" id="documentos_json">
            </div>
        </div>

        <!-- AÇÕES -->
        <div class="section-card forcli-actions">
            <div class="section-card-footer">
                <a href="Clientes" class="btn btn-outline"><i class="fa-solid fa-list"></i> Listar clientes</a>
                <span class="forcli-spacer"></span>
                <?php if ($Alterando): ?>
                    <a href="<?= $linkExtrato ?>" class="btn btn-outline"><i class="fa-solid fa-file-invoice-dollar"></i> Extrato</a>
                    <button type="button" class="btn btn-danger" onclick="confirmarExclusao()"><i class="fa-solid fa-trash"></i> Excluir</button>
                    <button type="submit" name="excluir" id="btnExcluirReal" hidden></button>
                <?php endif; ?>
                <button type="submit" name="salvar" class="btn btn-accent"><i class="fa-solid fa-floppy-disk"></i> <?= $Alterando ? 'Atualizar' : 'Salvar' ?></button>
            </div>
        </div>

    </form>
</div>

<script>
    const grupos = <?= json_encode($grupos ?? [], JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    let arquivos  = <?= json_encode($arquivos ?? [], JSON_INVALID_UTF8_SUBSTITUTE) ?>;
    let documentos = arquivos.slice();
    const POST_MAX_BYTES = <?= (int)$postMaxBytes ?>;
    const TIPOS_DOC = { CNH: 'CNH', PROCURACAO: 'Procuração', HONORARIOS: 'Contrato de Honorários', AIT: 'AIT' };
    const escH = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    // ── GRUPO (AdSearch) ───────────────────────────────────
    function limparGrupo() {
        document.getElementById('grupo_id').value = 0;
        document.getElementById('grupo_nome').value = '';
    }
    function abrirModal(tipo) {
        if (tipo !== 'grupo') return;
        AdSearch.open({
            title: 'Selecionar grupo',
            subtitle: 'Grupos de clientes cadastrados',
            icon: 'fa-layer-group',
            placeholder: 'Buscar grupo...',
            items: grupos || [],
            columns: [{ key: 'Nome', label: 'Grupo', main: true }],
            searchKeys: ['Nome'],
            onSelect: g => {
                document.getElementById('grupo_id').value = g.Id;
                document.getElementById('grupo_nome').value = g.Nome || '';
            },
            allowClear: true,
            onClear: limparGrupo
        });
    }

    // ── EXCLUSÃO DO CADASTRO ───────────────────────────────
    function confirmarExclusao() {
        AdConfirm.open({
            title: 'Excluir cliente / fornecedor?',
            message: 'Esta ação não pode ser desfeita. Os documentos anexados também serão excluídos.',
            details: [['Nome', document.getElementById('Nome').value], ['Documento', document.getElementById('Documento').value]],
            confirmText: 'Excluir',
            variant: 'danger',
            onConfirm: () => document.getElementById('btnExcluirReal').click()
        });
    }

    // ── MÁSCARAS ───────────────────────────────────────────
    function mascararDocumento(campo) {
        let valor = campo.value.replace(/\D/g, '');
        if (valor.length <= 11) {
            valor = valor.replace(/(\d{3})(\d)/, "$1.$2");
            valor = valor.replace(/(\d{3})(\d)/, "$1.$2");
            valor = valor.replace(/(\d{3})(\d{1,2})$/, "$1-$2");
        } else {
            valor = valor.replace(/^(\d{2})(\d)/, "$1.$2");
            valor = valor.replace(/^(\d{2})\.(\d{3})(\d)/, "$1.$2.$3");
            valor = valor.replace(/\.(\d{3})(\d)/, ".$1/$2");
            valor = valor.replace(/(\d{4})(\d)/, "$1-$2");
        }
        campo.value = valor;
    }
    function formatarTelefone(input) {
        let telefone = input.value.replace(/\D/g, '');
        if (telefone.length > 11) telefone = telefone.slice(0, 11);
        if (telefone.length > 10)      telefone = telefone.replace(/^(\d{2})(\d{5})(\d{0,4})/, "($1) $2-$3");
        else if (telefone.length > 6)  telefone = telefone.replace(/^(\d{2})(\d{4})(\d{0,4})/, "($1) $2-$3");
        else if (telefone.length > 2)  telefone = telefone.replace(/^(\d{2})(\d{0,5})/, "($1) $2");
        else                           telefone = telefone.replace(/^(\d*)/, "($1");
        input.value = telefone;
    }
    function mascararData(campo) {
        let v = campo.value.replace(/\D/g, '');
        if (v.length > 2) v = v.replace(/^(\d{2})(\d)/, '$1/$2');
        if (v.length > 5) v = v.replace(/^(\d{2})\/(\d{2})(\d)/, '$1/$2/$3');
        campo.value = v;
    }

    // ── CEP ────────────────────────────────────────────────
    document.getElementById('CEP').addEventListener('input', function(e) {
        let v = e.target.value.replace(/\D/g, '');
        if (v.length > 5) v = v.slice(0, 5) + '-' + v.slice(5, 8);
        e.target.value = v;
    });
    document.getElementById('CEP').addEventListener('blur', function () {
        let cep = this.value.replace(/\D/g, '');
        if (cep.length !== 8) return;
        fetch(`?consultarCepAjax=1&cep=${cep}`)
            .then(response => response.json())
            .then(data => {
                if (data.status_code === 200) {
                    document.getElementById('Rua').value    = data.body.street       || '';
                    document.getElementById('Bairro').value = data.body.neighborhood || '';
                    document.getElementById('Cidade').value = data.body.city         || '';
                    document.getElementById('UF').value     = data.body.state        || '';
                } else {
                    alert('CEP não encontrado.');
                }
            })
            .catch(() => alert('Erro ao consultar CEP.'));
    });

    // ── CNPJ ───────────────────────────────────────────────
    document.getElementById('Documento').addEventListener('blur', () => consultarCNPJ(false));
    document.getElementById('Documento').addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { e.preventDefault(); consultarCNPJ(true); }
    });
    function focarProximoCampo(campo) {
        let els = Array.from(document.querySelectorAll('#formForcli input:not([type=hidden]), #formForcli select, #formForcli textarea'));
        let idx = els.indexOf(campo);
        if (idx >= 0 && els[idx + 1]) els[idx + 1].focus();
    }
    function consultarCNPJ(focarProximo = false) {
        let campo = document.getElementById('Documento');
        let cnpj  = campo.value.replace(/\D/g, '');
        if (cnpj.length !== 14) { if (focarProximo) focarProximoCampo(campo); return; }
        fetch(`?consultarCnpjAjax=1&cnpj=${cnpj}`)
            .then(res => res.json())
            .then(data => {
                if (data.error) { alert('Erro ao consultar CNPJ: ' + data.error); if (focarProximo) focarProximoCampo(campo); return; }
                const set = (id, val) => { const el = document.getElementById(id); if (!el.value) el.value = val || ''; };
                set('RazaoSocial', data.company?.name);
                set('Nome', data.alias || data.company?.name);
                set('Email', data.emails?.[0]?.address);
                const tel = document.getElementById('Telefone');
                if (!tel.value) { let phone = data.phones?.[0]; if (phone) { tel.value = (phone.area || '') + (phone.number || ''); formatarTelefone(tel); } }
                set('Rua', data.address?.street);
                set('NumeroEndereco', data.address?.number);
                set('Bairro', data.address?.district);
                set('Cidade', data.address?.city);
                set('UF', data.address?.state);
                if (focarProximo) setTimeout(() => focarProximoCampo(campo), 50);
            })
            .catch(err => { console.error(err); alert('Erro ao consultar CNPJ.'); if (focarProximo) focarProximoCampo(campo); });
    }

    // ── DATA NASCIMENTO ────────────────────────────────────
    document.getElementById('DataNasc').addEventListener('change', function () {
        const p = this.value.split('/');
        if (p.length !== 3 || p[2].length !== 4) return;
        const data = new Date(+p[2], +p[1] - 1, +p[0]);
        const hoje = new Date(); hoje.setHours(0, 0, 0, 0);
        if (isNaN(data) || data > hoje || data.getFullYear() < 1900) { alert('Data de nascimento inválida.'); this.value = ''; }
    });

    // ── DOCUMENTOS ─────────────────────────────────────────
    document.getElementById('docArquivo').addEventListener('change', function () {
        const f = this.files[0];
        document.getElementById('docArquivoNome').textContent = f ? f.name : 'Escolher arquivo...';
        this.closest('.form-group').querySelector('.forcli-file').classList.toggle('has-file', !!f);
    });

    function tamanhoNovos() {
        return documentos.filter(d => d.novo).reduce((s, d) => s + (d.base64 ? d.base64.length : 0), 0);
    }
    function fmtBytes(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

    function adicionarDocumento() {
        const tipo      = document.getElementById('docTipo').value;
        const descricao = document.getElementById('docDescricao').value;
        const fileInput = document.getElementById('docArquivo');
        if (!tipo) { alert('Selecione o tipo do documento.'); document.getElementById('docTipo').focus(); return; }
        if (!fileInput.files[0]) { alert('Selecione um arquivo.'); return; }
        const file = fileInput.files[0];
        // base64 aumenta ~37%; o POST inteiro precisa caber no post_max_size do servidor
        const estimado = tamanhoNovos() + Math.ceil(file.size * 1.37) + 200000;
        if (POST_MAX_BYTES > 0 && estimado > POST_MAX_BYTES) {
            alert('Arquivo grande demais para envio (' + fmtBytes(file.size) + '). Limite total do servidor: ' + fmtBytes(POST_MAX_BYTES / 1.37) + '. Salve os documentos já adicionados antes de anexar outro, ou reduza o arquivo.');
            return;
        }
        const reader = new FileReader();
        reader.onload = function(e) {
            documentos.push({ tipo, descricao, nome: file.name, base64: e.target.result, tamanho: file.size, novo: true });
            renderDocumentos();
            document.getElementById('docTipo').value = '';
            document.getElementById('docDescricao').value = '';
            fileInput.value = '';
            fileInput.dispatchEvent(new Event('change'));
        };
        reader.onerror = () => alert('Não foi possível ler o arquivo selecionado.');
        reader.readAsDataURL(file);
    }

    function iconeArquivo(nome) {
        const ext = (nome.split('.').pop() || '').toLowerCase();
        if (ext === 'pdf') return 'fa-file-pdf';
        if (['jpg','jpeg','png','webp','gif'].includes(ext)) return 'fa-file-image';
        if (['doc','docx'].includes(ext)) return 'fa-file-word';
        return 'fa-file';
    }

    function renderDocumentos() {
        const tbody = document.getElementById('gridDocumentos');
        document.getElementById('docCount').textContent = documentos.length + (documentos.length === 1 ? ' arquivo' : ' arquivos');
        if (!documentos.length) {
            tbody.innerHTML = `<tr><td colspan="5"><div class="forcli-empty"><i class="fa-regular fa-folder-open"></i><span>Nenhum documento anexado</span></div></td></tr>`;
            return;
        }
        tbody.innerHTML = documentos.map((d, index) => {
            const nome = d.nome || d.NomeArquivo || '';
            const tipo = d.tipo || d.Tipo || '';
            const desc = d.descricao || d.Descricao || '';
            const salvo = !!d.id;
            return `
                <tr>
                    <td><span class="badge badge-accent">${escH(TIPOS_DOC[tipo] || tipo)}</span></td>
                    <td>${desc ? escH(desc) : '<span class="text-muted">—</span>'}</td>
                    <td class="forcli-filename" title="${escH(nome)}"><i class="fa-solid ${iconeArquivo(nome)}"></i> ${escH(nome)}${d.tamanho ? ` <small>(${fmtBytes(d.tamanho)})</small>` : ''}</td>
                    <td>${salvo ? '<span class="badge badge-success">Salvo</span>' : '<span class="badge badge-warning">Pendente</span>'}</td>
                    <td style="text-align:right;white-space:nowrap">
                        ${salvo ? `<a class="btn-row" href="${urlArquivo(d.id)}" target="_blank" rel="noopener" title="Abrir / visualizar"><i class="fa-solid fa-eye"></i></a>` : ''}
                        <button type="button" class="btn-row danger" onclick="removerDoc(${index})" title="${salvo ? 'Excluir documento' : 'Remover'}"><i class="fa-solid fa-trash"></i></button>
                    </td>
                </tr>`;
        }).join('');
    }

    function urlArquivo(id) {
        return `/gerencial/Cliente?abrirArquivo=1&raw=1&id=${encodeURIComponent(id)}`;
    }
    // mantido por compatibilidade: abre direto em nova aba (sem fetch → sem bloqueio de pop-up)
    function abrirArquivo(id) { window.open(urlArquivo(id), '_blank'); }

    function removerDoc(i) {
        const doc = documentos[i];
        if (!doc) return;
        if (!doc.id) { documentos.splice(i, 1); renderDocumentos(); return; }
        AdConfirm.open({
            title: 'Excluir documento?',
            message: 'O arquivo será removido definitivamente do cadastro.',
            details: [['Tipo', TIPOS_DOC[doc.Tipo] || doc.Tipo || ''], ['Arquivo', doc.NomeArquivo || '']],
            confirmText: 'Excluir',
            variant: 'danger',
            onConfirm: () => excluirArquivo(doc.id, true)
        });
    }

    function excluirArquivo(id, confirmado = false) {
        if (!confirmado) {
            const i = documentos.findIndex(d => d.id == id);
            if (i >= 0) removerDoc(i);
            return;
        }
        fetch(`/gerencial/Cliente?excluirArquivo=1&id=${encodeURIComponent(id)}`)
            .then(res => res.text())
            .then(text => {
                let data;
                try { data = JSON.parse(text); }
                catch (e) { console.error('Resposta inválida:', text); alert('Erro no servidor ao excluir arquivo.'); return; }
                if (data.success) {
                    arquivos   = arquivos.filter(a => a.id != id);
                    documentos = documentos.filter(a => a.id != id);
                    renderDocumentos();
                } else {
                    alert(data.error || 'Erro ao excluir arquivo');
                }
            })
            .catch(err => { console.error(err); alert('Erro ao excluir arquivo'); });
    }

    document.getElementById('formForcli').addEventListener('submit', function (e) {
        const documentosFinal = documentos.filter(d => d.novo).map(d => ({
            tipo: d.tipo, descricao: d.descricao || '', nome: d.nome, base64: d.base64, novo: true
        }));
        document.getElementById('documentos_json').value = JSON.stringify(documentosFinal);
    });

    renderDocumentos();
</script>
<?php if (empty($Alterando)): ?>
<script>
/* Foco inicial no cadastro novo */
window.addEventListener('load', function () {
    setTimeout(function () { var el = document.getElementById('Documento'); if (el) { el.focus(); if (el.select) el.select(); } }, 150);
});
</script>
<?php endif; ?>
</body>
</html>
