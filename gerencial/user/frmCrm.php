<?php
/* frmCrm.php — CRM: Disparos em Massa + Modelos de Mensagem
   Multi-tenant filtrado por $_SESSION['idEmpresa']
*/
require_once __DIR__ . '/../base/connection.php';
require_once __DIR__ . '/../base/baseFuncoes.php';
require_once __DIR__ . '/../base/verificaPlano.php';

if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['usuario_id'])) { header("Location: Login"); exit; }
/* Permissão de acesso à tela (antes de qualquer ação/AJAX) */
require_once __DIR__ . '/../base/verificaAcessoTela.php';

$idEmpresa  = (int)($_SESSION['idEmpresa'] ?? 0);
$idUser     = (int)($_SESSION['usuario_id'] ?? 0);
$isAdminGeral = isset($_SESSION['AdminGeral']) && $_SESSION['AdminGeral'] == 1;
$msgRetorno = ''; $tipoMsg = '';

/* ── Auto-bootstrap: cria tabela se não existir ── */
global $dbGeralNET;
$dbGeralNET->exec("
    CREATE TABLE IF NOT EXISTS `crm_modelos` (
      `id` int NOT NULL AUTO_INCREMENT,
      `idEmpresa` int DEFAULT NULL,
      `idUserCadastro` int DEFAULT NULL,
      `Nome` varchar(200) NOT NULL,
      `Canal` enum('whatsapp','email','ambos') NOT NULL DEFAULT 'whatsapp',
      `Assunto` varchar(300) DEFAULT NULL,
      `Mensagem` text NOT NULL,
      `Publico` tinyint(1) NOT NULL DEFAULT '0',
      `ModeloSistema` tinyint(1) NOT NULL DEFAULT '0',
      `Inativo` tinyint(1) NOT NULL DEFAULT '0',
      `DataCadastro` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `DataAlt` datetime DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_idEmpresa` (`idEmpresa`),
      KEY `idx_Canal` (`Canal`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
");

/* Modelos padrão do sistema — inseridos apenas uma vez */
$totalMod = (int)$dbGeralNET->query("SELECT COUNT(*) FROM crm_modelos WHERE ModeloSistema=1")->fetchColumn();
if ($totalMod === 0) {
    $stm = $dbGeralNET->prepare(
        "INSERT INTO crm_modelos (idEmpresa,idUserCadastro,Nome,Canal,Assunto,Mensagem,Publico,ModeloSistema,Inativo)
         VALUES (NULL,NULL,?,?,?,?,1,1,0)"
    );
    /* Modelos específicos para despachantes de veículos */
    $stm->execute(['Feliz Aniversario', 'whatsapp', null,
        "Feliz Aniversario, {{nome}}!\n\nA equipe da {{empresa}} deseja a voce um dia incrivel, cheio de alegrias e realizacoes. Qualquer servico de despachante, pode contar conosco!"]);
    $stm->execute(['Documento Pronto para Retirada', 'whatsapp', null,
        "Ola, {{nome}}!\n\nSeu documento referente ao veiculo {{placa}} esta pronto e disponivel para retirada.\n\nHorario de atendimento: [horario]. Qualquer duvida, fale conosco.\n\nAtt, {{empresa}}"]);
    $stm->execute(['Documentacao Pendente', 'whatsapp', null,
        "Ola, {{nome}}!\n\nIdentificamos que ainda faltam documentos para concluir o processo do veiculo {{placa}}.\n\nPor favor, entre em contato o quanto antes para nao atrasar o prazo.\n\n{{empresa}}"]);
    $stm->execute(['Cobranca de Servico em Aberto', 'whatsapp', null,
        "Ola, {{nome}}!\n\nPassando para lembrar que temos um servico em aberto no valor de R$ {{valor}} referente ao veiculo {{placa}}.\n\nSe ja realizou o pagamento, desconsidere esta mensagem. Qualquer duvida, fale conosco.\n\n{{empresa}}"]);
    $stm->execute(['Transferencia Concluida', 'whatsapp', null,
        "Ola, {{nome}}!\n\nInformamos que a transferencia do veiculo {{placa}} foi concluida com sucesso.\n\nO documento ja esta disponivel para retirada. Qualquer duvida, estamos a disposicao.\n\nAtt, {{empresa}}"]);
    $stm->execute(['Licenciamento Vencendo', 'whatsapp', null,
        "Ola, {{nome}}!\n\nAtenção: o licenciamento do veiculo {{placa}} vence em breve.\n\nEntre em contato para regularizar antes do prazo e evitar multas.\n\n{{empresa}}"]);
    $stm->execute(['Sem Movimento - Reativacao', 'whatsapp', null,
        "Ola, {{nome}}!\n\nFaz algum tempo que nao realizamos servicos para o veiculo {{placa}}. Estamos com novidades e gostaríamos de retomar nosso atendimento.\n\nSempre que precisar, estamos aqui!\n\n{{empresa}}"]);
    $stm->execute(['E-mail Cobranca', 'email', 'Aviso de pendencia financeira - {{empresa}}',
        "Prezado(a) {{nome}},\n\nIdentificamos um valor pendente de R$ {{valor}} referente aos servicos de despachante para o veiculo {{placa}}.\n\nSolicitamos a regularizacao do pagamento ate {{data}}.\n\nQualquer duvida, responda este e-mail.\n\nAtenciosamente,\nEquipe {{empresa}}"]);
    $stm->execute(['E-mail Boas-Vindas', 'email', 'Bem-vindo(a) a {{empresa}}!',
        "Ola, {{nome}}!\n\nFicamos felizes em ter voce como cliente da {{empresa}}.\n\nEstamos a disposicao para todos os seus servicos de despachante: transferencias, licenciamentos, IPVA, vistorias, regularizacoes e muito mais.\n\nSempre que precisar, pode contar conosco!\n\nAtenciosamente,\nEquipe {{empresa}}"]);
}

/* ══════════════════════════════════════════════════════
   AÇÕES DE MODELOS
   ══════════════════════════════════════════════════════ */
$acao = $_POST['acao'] ?? $_GET['acao'] ?? '';

if ($acao === 'salvarModelo') {
    $idMod   = (int)($_POST['idModelo'] ?? 0);
    $nome    = trim($_POST['nomeModelo'] ?? '');
    $canal   = $_POST['canalModelo']    ?? 'whatsapp';
    $assunto = trim($_POST['assuntoModelo'] ?? '');
    $msg     = trim($_POST['mensagemModelo'] ?? '');
    $publico = isset($_POST['publicoModelo']) ? 1 : 0;
    $waTpl   = trim($_POST['whatsTemplateModelo'] ?? '');
    $waIdi   = trim($_POST['whatsIdiomaModelo'] ?? '') ?: null;
    $waPrm   = $waTpl !== '' ? json_encode(json_decode($_POST['whatsParamsModelo'] ?? '[]', true) ?: [], JSON_UNESCAPED_UNICODE) : null;
    if ($msg === '' && $waTpl !== '') $msg = '[template ' . $waTpl . ']';

    if ($nome === '' || ($msg === '' && $waTpl === '')) {
        $msgRetorno = 'Informe o nome e a mensagem.'; $tipoMsg = 'danger';
    } else {
        if ($idMod > 0) {
            // Admin pode editar modelos do sistema; empresa só edita os próprios
            if ($isAdminGeral) {
                ExSqlNET("UPDATE crm_modelos SET Nome=?,Canal=?,Assunto=?,Mensagem=?,Publico=?,WhatsTemplate=?,WhatsIdioma=?,WhatsParams=?
                          WHERE id=?",
                    null, [$nome,$canal,$assunto,$msg,$publico,$waTpl ?: null,$waIdi,$waPrm,$idMod]);
            } else {
                ExSqlNET("UPDATE crm_modelos SET Nome=?,Canal=?,Assunto=?,Mensagem=?,Publico=?,WhatsTemplate=?,WhatsIdioma=?,WhatsParams=?
                          WHERE id=? AND idEmpresa=? AND ModeloSistema=0",
                    null, [$nome,$canal,$assunto,$msg,$publico,$waTpl ?: null,$waIdi,$waPrm,$idMod,$idEmpresa]);
            }
            // Redirect para limpar o estado de edição
            header("Location: ?url=gerencial/CRM&aba=modelos&ok=atualizado");
            exit;
        } else {
            ExSqlNET("INSERT INTO crm_modelos (idEmpresa,idUserCadastro,Nome,Canal,Assunto,Mensagem,Publico,ModeloSistema,Inativo,WhatsTemplate,WhatsIdioma,WhatsParams)
                      VALUES (?,?,?,?,?,?,?,0,0,?,?,?)",
                null, [$idEmpresa,$idUser,$nome,$canal,$assunto,$msg,$publico,$waTpl ?: null,$waIdi,$waPrm]);
            // Redirect para limpar o formulário
            header("Location: ?url=gerencial/CRM&aba=modelos&ok=criado");
            exit;
        }
    }
}

if ($acao === 'excluirModelo') {
    $idMod = (int)($_POST['idModelo'] ?? 0);
    ExSqlNET("UPDATE crm_modelos SET Inativo=1 WHERE id=? AND idEmpresa=? AND ModeloSistema=0",
        null, [$idMod, $idEmpresa]);
    $msgRetorno = 'Modelo removido.'; $tipoMsg = 'success';
}

/* ── Configurações do CRM (e-mail / WhatsApp) por empresa — tabela config_empresa ── */
whatsMigracao();   /* colunas da integração WhatsApp (idempotente) */
crmCreditosMigracao();

/* ── Templates da Meta a partir dos modelos ── */
if (in_array($acao, ['previewModeloMeta', 'enviarModeloMeta', 'atualizarStatusMeta'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($acao === 'previewModeloMeta') {
            $mod = ExSqlNET("SELECT Mensagem FROM crm_modelos WHERE id=?", null, [(int)($_POST['idModelo'] ?? 0)])[0] ?? null;
            echo json_encode($mod ? whatsConverteModelo($mod['Mensagem']) : ['ok' => false, 'erro' => 'Modelo não encontrado']); exit;
        }
        if ($acao === 'enviarModeloMeta') {
            echo json_encode(crmEnviaModeloMeta((int)$_SESSION['idEmpresa'], (int)$_SESSION['usuario_id'], (int)($_POST['idModelo'] ?? 0), $_POST['categoria'] ?? '')); exit;
        }
        if ($acao === 'atualizarStatusMeta') { echo json_encode(crmAtualizaStatusModelosMeta((int)$_SESSION['idEmpresa'])); exit; }
    } catch (\Throwable $e) { echo json_encode(['ok' => false, 'erro' => 'Erro: ' . $e->getMessage()]); exit; }
}

/* ── Créditos (recarga PIX via Asaas) ── */
if (in_array($acao, ['gerarRecarga', 'verificarRecarga', 'cancelarRecarga', 'reabrirRecarga'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    $idEmpresaC = (int)$_SESSION['idEmpresa'];
    try {
        if ($acao === 'gerarRecarga') {
            $v = (float)str_replace(',', '.', str_replace('.', '', $_POST['valor'] ?? '0'));
            if (strpos($_POST['valor'] ?? '', ',') === false) $v = (float)($_POST['valor'] ?? 0);
            echo json_encode(crmGeraRecarga($idEmpresaC, (int)$_SESSION['usuario_id'], $v)); exit;
        }
        if ($acao === 'reabrirRecarga') {
            $m = ExSqlNET("SELECT * FROM crm_creditos_mov WHERE id=? AND idEmpresa=? AND Tipo='RECARGA' AND Status='PENDENTE'", null, [(int)$_POST['idMov'], $idEmpresaC])[0] ?? null;
            if (!$m || !$m['CobrancaId']) { echo json_encode(['ok' => false, 'erro' => 'Recarga não está pendente.']); exit; }
            $qr = Asaas_CobrancaQrCode($m['CobrancaId']);
            echo json_encode(['ok' => true, 'idMov' => (int)$m['id'], 'valor' => (float)$m['Valor'],
                              'qrCode' => $qr['body']['encodedImage'] ?? '', 'copiaCola' => $qr['body']['payload'] ?? $m['PixCopiaCola']]); exit;
        }
        if ($acao === 'verificarRecarga') { echo json_encode(crmVerificaRecarga($idEmpresaC, (int)$_POST['idMov'])); exit; }
        if ($acao === 'cancelarRecarga')  { echo json_encode(crmCancelaRecarga($idEmpresaC, (int)$_POST['idMov'])); exit; }
    } catch (\Throwable $e) {
        echo json_encode(['ok' => false, 'erro' => 'Erro: ' . $e->getMessage()]); exit;
    }
}
if (in_array($acao, ['salvarConfigEmail', 'salvarConfigWhats', 'testarEmail', 'boasVindasVisto', 'listarTemplates'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($acao === 'boasVindasVisto') {
            salvaConfigEmpresa($idEmpresa, ['CrmBoasVindasVisto' => 1], $idUser);
            echo json_encode(['ok' => true]); exit;
        }
        if ($acao === 'salvarConfigEmail' || $acao === 'testarEmail') {
            $email = trim($_POST['EmailRemetente'] ?? '');
            $resp  = trim($_POST['EmailResponderPara'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['ok' => false, 'erro' => 'Informe um e-mail remetente válido.']); exit; }
            if ($resp !== '' && !filter_var($resp, FILTER_VALIDATE_EMAIL)) { echo json_encode(['ok' => false, 'erro' => 'O e-mail de "responder para" é inválido.']); exit; }
            $seg = ($_POST['EmailSmtpSeguranca'] ?? 'tls') === 'ssl' ? 'ssl' : 'tls';
            $dadosCfg = [
                'EmailRemetente'     => $email,
                'EmailNomeRemetente' => trim($_POST['EmailNomeRemetente'] ?? ''),
                'EmailSmtpHost'      => trim($_POST['EmailSmtpHost'] ?? '') ?: 'smtp.gmail.com',
                'EmailSmtpPorta'     => (int)($_POST['EmailSmtpPorta'] ?? 0) ?: ($seg === 'ssl' ? 465 : 587),
                'EmailSmtpSeguranca' => $seg,
                'EmailSmtpUsuario'   => trim($_POST['EmailSmtpUsuario'] ?? '') ?: $email,
                'EmailSmtpSenha'     => preg_replace('/\s+/', '', $_POST['EmailSmtpSenha'] ?? ''),
                'EmailResponderPara' => $resp,
                'EmailAtivo'         => 1,
                'CrmBoasVindasVisto' => 1,
            ];
            $atual = configEmpresa($idEmpresa);
            if ($dadosCfg['EmailSmtpSenha'] === '' && empty($atual['EmailSmtpSenha'])) {
                echo json_encode(['ok' => false, 'erro' => 'Informe a senha de app (App Password) do e-mail.']); exit;
            }
            /* Testa a conexão antes de salvar */
            $cfgTeste = array_merge($atual, $dadosCfg);
            if ($dadosCfg['EmailSmtpSenha'] === '') $cfgTeste['EmailSmtpSenha'] = $atual['EmailSmtpSenha'];
            $mailer = criaMailerEmpresa($cfgTeste);
            $r = enviaEmailGenerico($email, 'Teste de configuração — CRM AutoDoc',
                emailLayoutPadrao($dadosCfg['EmailNomeRemetente'] ?: 'AutoDoc Gerencial',
                    "Tudo certo!\n\nEste e-mail confirma que o envio de mensagens do CRM do AutoDoc está configurado corretamente para {$email}.\n\nEnviado em " . date('d/m/Y H:i')),
                ['mailer' => $mailer]);
            if (!$r['ok']) {
                $dica = (stripos($r['erro'], 'authenticate') !== false || stripos($r['erro'], 'Username and Password') !== false)
                    ? ' Verifique o e-mail e a senha de app. No Gmail é preciso usar uma "Senha de app", não a senha normal.' : '';
                echo json_encode(['ok' => false, 'erro' => 'Não foi possível enviar com esses dados: ' . $r['erro'] . $dica]); exit;
            }
            $dadosCfg['EmailTestadoEm'] = date('Y-m-d H:i:s');
            salvaConfigEmpresa($idEmpresa, $dadosCfg, $idUser);
            echo json_encode(['ok' => true, 'msg' => "Configuração salva! Enviamos um e-mail de teste para {$email}."]); exit;
        }
        if ($acao === 'listarTemplates') {
            $cfgL = configEmpresa($idEmpresa);
            if (!whatsEmpresaConfigurado($cfgL)) { echo json_encode(['ok' => false, 'naoConfigurado' => 'whatsapp', 'erro' => 'WhatsApp não configurado.']); exit; }
            echo json_encode(whatsListaTemplates($cfgL)); exit;
        }
        if ($acao === 'salvarConfigWhats') {
            $num = preg_replace('/\D/', '', $_POST['WhatsNumero'] ?? '');
            $pid = preg_replace('/\D/', '', $_POST['WhatsPhoneNumberId'] ?? '');
            $waba= preg_replace('/\D/', '', $_POST['WhatsBusinessId'] ?? '');
            $tok = trim($_POST['WhatsToken'] ?? '');
            $sec = trim($_POST['WhatsAppSecret'] ?? '');
            $atual = configEmpresa($idEmpresa);
            if (strlen($num) < 10)  { echo json_encode(['ok' => false, 'erro' => 'Informe o número do WhatsApp com DDD.']); exit; }
            if ($pid === '')        { echo json_encode(['ok' => false, 'erro' => 'Informe o Phone Number ID (Meta).']); exit; }
            if ($waba === '')       { echo json_encode(['ok' => false, 'erro' => 'Informe o WhatsApp Business Account ID (necessário para listar os templates).']); exit; }
            if ($tok === '' && empty($atual['WhatsToken'])) { echo json_encode(['ok' => false, 'erro' => 'Informe o token de acesso.']); exit; }

            /* Testa na Meta antes de ativar */
            $cfgT = array_merge($atual, ['WhatsPhoneNumberId' => $pid, 'WhatsBusinessId' => $waba, 'WhatsToken' => $tok ?: $atual['WhatsToken']]);
            $t = whatsTestaConexao($cfgT);
            if (!$t['ok']) { echo json_encode(['ok' => false, 'erro' => 'A Meta recusou os dados: ' . $t['erro']]); exit; }
            $tpl = whatsListaTemplates($cfgT);
            if (!$tpl['ok']) { echo json_encode(['ok' => false, 'erro' => 'Número OK, mas não foi possível ler os templates: ' . $tpl['erro']]); exit; }

            salvaConfigEmpresa($idEmpresa, [
                'WhatsProvedor' => 'meta', 'WhatsNumero' => $num, 'WhatsPhoneNumberId' => $pid,
                'WhatsBusinessId' => $waba, 'WhatsToken' => $tok, 'WhatsAppSecret' => $sec,
                'WhatsAtivo' => 1, 'CrmBoasVindasVisto' => 1,
                'WhatsTestadoEm' => date('Y-m-d H:i:s'), 'WhatsNomeVerificado' => $t['nome'],
            ], $idUser);
            $qtd = count($tpl['templates']);
            echo json_encode(['ok' => true, 'msg' => "Conectado ao número {$t['numero']} ({$t['nome']}). {$qtd} template(s) aprovado(s) encontrado(s)."]); exit;
        }
    } catch (\Throwable $e) {
        echo json_encode(['ok' => false, 'erro' => $e->getMessage()]); exit;
    }
}
$cfgEmp   = configEmpresa($idEmpresa);
$emailOk  = emailEmpresaConfigurado($cfgEmp);
$whatsOk  = whatsEmpresaConfigurado($cfgEmp);

/* Créditos de WhatsApp */
if ($acao === '') { try { crmVerificaRecargasPendentes((int)$_SESSION['idEmpresa']); } catch (\Throwable $e) {} }
$saldoCred   = crmSaldoCreditos((int)$_SESSION['idEmpresa']);
$modelosMeta = crmModelosMetaEmpresa((int)$_SESSION['idEmpresa']);
$metaPendentes = count(array_filter($modelosMeta, fn($x) => $x['Status'] === 'PENDING'));
$precosWa    = crmPrecosWhats();
$extratoCred = crmExtratoCreditos((int)$_SESSION['idEmpresa']);
$recPend     = array_values(array_filter($extratoCred, fn($m) => $m['Tipo'] === 'RECARGA' && $m['Status'] === 'PENDENTE'));
$gastoMes    = (float)(ExSqlNET("SELECT COALESCE(-SUM(Valor),0) g FROM crm_creditos_mov WHERE idEmpresa=? AND Tipo IN ('CONSUMO','ESTORNO') AND Status='OK'
                                 AND DataCadastro >= DATE_FORMAT(NOW(),'%Y-%m-01')", null, [(int)$_SESSION['idEmpresa']])[0]['g'] ?? 0);
$msgsMes     = (int)(ExSqlNET("SELECT COALESCE(SUM(CASE WHEN Tipo='CONSUMO' THEN Qtd ELSE -Qtd END),0) q FROM crm_creditos_mov WHERE idEmpresa=? AND Tipo IN ('CONSUMO','ESTORNO') AND Status='OK'
                                 AND DataCadastro >= DATE_FORMAT(NOW(),'%Y-%m-01')", null, [(int)$_SESSION['idEmpresa']])[0]['q'] ?? 0);
function brl($v){ return 'R$ ' . number_format((float)$v, 2, ',', '.'); }
$crmPrimeiroAcesso = empty($cfgEmp['CrmBoasVindasVisto']);
$WHATS_SUPORTE = '5551995392177';

/* ── Envio em massa (AJAX, em lotes, com LOG) — funções em baseFuncoes.php ── */
$resultadoEnvio = null;
if ($acao === 'criarLote' || $acao === 'processarLote') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($acao === 'criarLote') {
            $r = crmCriaLote($idEmpresa, $idUser, $_POST['ids'] ?? [], [
                'canal'    => $_POST['canal']    ?? 'email',
                'idModelo' => (int)($_POST['idModelo'] ?? 0),
                'assunto'  => $_POST['assunto']  ?? '',
                'mensagem' => $_POST['mensagem'] ?? '',
                'whatsTemplate' => $_POST['whatsTemplate'] ?? '',
                'whatsIdioma'   => $_POST['whatsIdioma'] ?? '',
                'whatsParams'   => json_decode($_POST['whatsParams'] ?? '[]', true) ?: [],
            ]);
        } else {
            $r = crmProcessaLote($idEmpresa, (int)($_POST['idLote'] ?? 0), 10);
        }
    } catch (\Throwable $e) {
        $r = ['ok' => false, 'erro' => $e->getMessage()];
    }
    echo json_encode($r);
    exit;
}

/* ── Histórico de disparos (LOG) ── */
crmCriaTabelasLog();
$histLotes = ExSqlNET("SELECT l.*, u.nome AS Usuario FROM crm_lotes l LEFT JOIN user u ON u.id = l.idUser
                        WHERE l.idEmpresa=? ORDER BY l.id DESC LIMIT 50", null, [$idEmpresa]);
$loteSel = (int)($_GET['lote'] ?? 0);
$histStatus = $_GET['status'] ?? '';
$loteAtual = null; $loteItens = [];
if ($loteSel > 0) {
    $loteAtual = ExSqlNET("SELECT l.*, u.nome AS Usuario FROM crm_lotes l LEFT JOIN user u ON u.id = l.idUser
                           WHERE l.id=? AND l.idEmpresa=?", null, [$loteSel, $idEmpresa])[0] ?? null;
    if ($loteAtual) {
        $sqlIt = "SELECT * FROM crm_lote_itens WHERE idLote=? AND idEmpresa=?";
        $parIt = [$loteSel, $idEmpresa];
        if ($histStatus !== '') { $sqlIt .= " AND Status=?"; $parIt[] = $histStatus; }
        $loteItens = ExSqlNET($sqlIt . " ORDER BY FIELD(Status,'FALHA','INVALIDO','SEM_CONTATO','PENDENTE_API','PENDENTE','AGUARDANDO','ENVIADO'), NomeCliente", null, $parIt);
    }
}
$statusInfo = [
    'ENVIADO'      => ['Enviado',          'badge-success', 'fa-circle-check'],
    'FALHA'        => ['Falhou',           'badge-danger',  'fa-circle-xmark'],
    'INVALIDO'     => ['Inválido',         'badge-warning', 'fa-triangle-exclamation'],
    'SEM_CONTATO'  => ['Sem contato',      'badge-muted',   'fa-user-slash'],
    'PENDENTE'     => ['Na fila',          'badge-accent',  'fa-clock'],
    'PENDENTE_API' => ['WhatsApp pendente','badge-muted',   'fa-plug-circle-xmark'],
    'AGUARDANDO'   => ['Aguardando cliente','badge-accent', 'fa-hourglass-half'],
    'ENVIANDO'     => ['Enviando',         'badge-accent',  'fa-paper-plane'],
];

/* ══════════════════════════════════════════════════════
   DADOS — FILTROS AVANÇADOS
   ══════════════════════════════════════════════════════ */
$busca            = trim($_GET['busca']       ?? '');
$tipofiltro       = $_GET['tipo']             ?? '';
$abaAtiva         = $_GET['aba']              ?? 'disparos';
$filtroAniversario= (int)($_GET['aniversario']?? 0);  // mes 1-12
$filtroComPedido  = $_GET['comPedido']        ?? '';  // '1'=sim, '0'=nao, ''=todos
$filtroSemMovDias = (int)($_GET['semMovDias'] ?? 0);  // 0=desligado, 30/60/90...
$filtroGrupo      = (int)($_GET['grupo']      ?? 0);
$filtroInativo    = $_GET['inativo']          ?? '0'; // '0'=ativos, '1'=inativos, ''=todos

/* Grupos da empresa para o filtro */
$listaGrupos = ExSqlNET("SELECT Id, Nome FROM grupos WHERE idEmpresa=? AND (Inativo IS NULL OR Inativo=0) ORDER BY Nome", null, [$idEmpresa]);

/* Monta WHERE */
$where = "WHERE forcli.idEmpresa = $idEmpresa";

/* Status ativo/inativo */
if ($filtroInativo === '1')       $where .= " AND forcli.Inativo = 1";
elseif ($filtroInativo === '0')   $where .= " AND forcli.Inativo = 0";
/* '' = todos */

/* Busca texto */
if ($busca !== '') {
    $bSQL = addslashes($busca);
    $where .= " AND (forcli.Nome LIKE '%$bSQL%' OR forcli.Documento LIKE '%$bSQL%' OR forcli.Telefone LIKE '%$bSQL%')";
}

/* Tipo */
if ($tipofiltro !== '' && $tipofiltro !== '0') $where .= " AND forcli.Tipo=".(int)$tipofiltro;

/* Grupo */
if ($filtroGrupo > 0) $where .= " AND forcli.Grupo = $filtroGrupo";

/* Aniversariantes do mês */
if ($filtroAniversario >= 1 && $filtroAniversario <= 12)
    $where .= " AND forcli.DataNasc > '1900-01-01' AND MONTH(forcli.DataNasc) = $filtroAniversario";

/* Com pedido em aberto (Status 0=Em Aberto, 3=Débito) */
if ($filtroComPedido === '1') {
    $where .= " AND EXISTS (SELECT 1 FROM movimento m WHERE m.Forcli=forcli.id AND m.idEmpresa=$idEmpresa AND m.Status IN (0,3))";
} elseif ($filtroComPedido === '0') {
    $where .= " AND NOT EXISTS (SELECT 1 FROM movimento m WHERE m.Forcli=forcli.id AND m.idEmpresa=$idEmpresa AND m.Status IN (0,3))";
}

/* Sem movimento há X dias */
if ($filtroSemMovDias > 0) {
    $where .= " AND NOT EXISTS (SELECT 1 FROM movimento m WHERE m.Forcli=forcli.id AND m.idEmpresa=$idEmpresa AND m.Data >= DATE_SUB(NOW(), INTERVAL $filtroSemMovDias DAY))";
}

$clientes = ExSqlNET("
    SELECT forcli.id, forcli.Nome, forcli.Documento, forcli.Telefone, forcli.Email, forcli.Tipo, DATE_FORMAT(NULLIF(forcli.DataNasc,'0000-00-00'),'%Y-%m-%d') AS DataNasc,
        CASE forcli.Tipo
            WHEN 1 THEN 'Despachante' WHEN 2 THEN 'Revenda' WHEN 3 THEN 'Fornecedor'
            WHEN 4 THEN 'Consumidor Final' WHEN 5 THEN 'Desmanche'
        END AS TipoLiteral,
        g.Nome AS GrupoNome
    FROM forcli
    LEFT JOIN grupos g ON g.Id = forcli.Grupo
    $where
    ORDER BY forcli.Nome ASC
");
$totalClientes = count($clientes);

/* ── Modelos: próprios da empresa + sistema ── */
$modelos = ExSqlNET("
    SELECT * FROM crm_modelos
    WHERE (idEmpresa=? OR ModeloSistema=1) AND Inativo=0
    ORDER BY ModeloSistema DESC, Nome ASC
", null, [$idEmpresa]);

/* Modelo em edição */
$modeloEdit = null;
if (!empty($_GET['editarModelo'])) {
    $editId = (int)$_GET['editarModelo'];
    if ($isAdminGeral) {
        $res = ExSqlNET("SELECT * FROM crm_modelos WHERE id=?", null, [$editId]);
    } else {
        $res = ExSqlNET("SELECT * FROM crm_modelos WHERE id=? AND idEmpresa=? AND ModeloSistema=0",
            null, [$editId, $idEmpresa]);
    }
    if ($res) { $modeloEdit = $res[0]; $abaAtiva = 'modelos'; }
}

$meses = ['','Janeiro','Fevereiro','Marco','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];

$_dsv = @filemtime(__DIR__.'/../css/design-system.css') ?: time();
$pageTitle = 'CRM / Disparos';
require_once __DIR__ . '/../base/pageHeader.php';
?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmCrm.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmCrm.css') ?: time() ?>">
<?php
/* Quem já recebeu mensagem HOJE (log do CRM) */
$recebeuHoje = [];
foreach (ExSqlNET("SELECT idForcli, Canal, MAX(i.DataEnvio) AS Ultimo
                     FROM crm_lote_itens i JOIN crm_lotes l ON l.id = i.idLote
                    WHERE i.idEmpresa=? AND i.Status='ENVIADO' AND i.DataEnvio >= CURDATE()
                    GROUP BY idForcli, Canal", null, [$idEmpresa]) as $__r) {
    $recebeuHoje[(int)$__r['idForcli']][$__r['Canal']] = date('H:i', strtotime($__r['Ultimo']));
}
/* Indicadores (somente exibição) */
$kpiWa = 0; $kpiEmail = 0;
foreach ($clientes as $__c) {
    if (!empty(trim($__c['Telefone'] ?? ''))) $kpiWa++;
    if (!empty(trim($__c['Email'] ?? '')) && strpos($__c['Email'],'@')!==false) $kpiEmail++;
}
$grupoNomeSel = '';
if ($filtroGrupo > 0 && !empty($listaGrupos)) {
    foreach ($listaGrupos as $g) if ($g['Id']==$filtroGrupo) $grupoNomeSel = $g['Nome'];
}
?>

<div class="page-content crm-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-bullhorn"></i> CRM / Disparos</h1>
            <p>Envie mensagens em massa e gerencie modelos para seus clientes.</p>
        </div>
        <div class="page-header-actions">
            <div class="crm-cfg-status">
                <span class="crm-cfg-pill <?= $emailOk?'on':'off' ?>" title="<?= $emailOk?'E-mail configurado':'E-mail não configurado' ?>"><i class="fa-solid fa-envelope"></i> <?= $emailOk?'E-mail ativo':'E-mail pendente' ?></span>
                <a href="?url=gerencial/CRM&aba=creditos" class="crm-cfg-pill crm-saldo-pill <?= $saldoCred > 0 ? 'on' : 'off' ?>" title="Saldo de créditos para WhatsApp"><i class="fa-solid fa-coins"></i> <?= brl($saldoCred) ?></a>
                <span class="crm-cfg-pill <?= $whatsOk?'on':'off' ?>" title="<?= $whatsOk?'WhatsApp configurado':'WhatsApp não configurado' ?>"><i class="fa-brands fa-whatsapp"></i> <?= $whatsOk?'WhatsApp ativo':'WhatsApp pendente' ?></span>
            </div>
            <button type="button" class="btn btn-outline" onclick="abrirConfig('email')">
                <i class="fa-solid fa-gear"></i> Configurações
            </button>
            <a href="?url=gerencial/CRM&aba=modelos" class="btn btn-outline">
                <i class="fa-solid fa-plus"></i> Novo modelo
            </a>
        </div>
    </div>

    <?php if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg ?> mb-4">
        <i class="fa-solid fa-<?= $tipoMsg==='success'?'circle-check':'circle-xmark' ?>"></i>
        <?= htmlspecialchars($msgRetorno) ?>
    </div>
    <?php endif; ?>
    <?php if ($resultadoEnvio): ?>
    <div class="alert alert-<?= $resultadoEnvio['tipo'] ?> mb-4">
        <i class="fa-solid fa-<?= $resultadoEnvio['tipo']==='success'?'circle-check':'circle-xmark' ?>"></i>
        <?= htmlspecialchars($resultadoEnvio['msg']) ?>
    </div>
    <?php endif; ?>

    <!-- KPIs -->
    <div class="crm-kpis">
        <div class="kpi-card"><div class="kpi-icon orange"><i class="fa-solid fa-users"></i></div><div><div class="kpi-label">Contatos filtrados</div><div class="kpi-value"><?= number_format($totalClientes, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon green"><i class="fa-brands fa-whatsapp"></i></div><div><div class="kpi-label">Com WhatsApp</div><div class="kpi-value"><?= number_format($kpiWa, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon info"><i class="fa-solid fa-envelope"></i></div><div><div class="kpi-label">Com e-mail</div><div class="kpi-value"><?= number_format($kpiEmail, 0, ',', '.') ?></div></div></div>
        <div class="kpi-card"><div class="kpi-icon red"><i class="fa-solid fa-rectangle-list"></i></div><div><div class="kpi-label">Modelos disponíveis</div><div class="kpi-value"><?= count($modelos) ?></div></div></div>
    </div>

    <!-- Tabs -->
    <div class="crm-tabs" role="tablist">
        <button type="button" class="crm-tab <?= $abaAtiva==='disparos'?'active':'' ?>" data-aba="disparos" onclick="trocarAba('disparos')">
            <i class="fa-solid fa-paper-plane"></i> Disparos em Massa
        </button>
        <button type="button" class="crm-tab <?= $abaAtiva==='modelos'?'active':'' ?>" data-aba="modelos" onclick="trocarAba('modelos')">
            <i class="fa-solid fa-rectangle-list"></i> Modelos de Mensagem
            <span class="crm-tab-count"><?= count($modelos) ?></span>
        </button>
        <button type="button" class="crm-tab <?= $abaAtiva==='historico'?'active':'' ?>" data-aba="historico" onclick="trocarAba('historico')">
            <i class="fa-solid fa-clock-rotate-left"></i> Histórico de Envios
            <span class="crm-tab-count"><?= count($histLotes) ?></span>
        </button>
        <button type="button" class="crm-tab <?= $abaAtiva==='creditos'?'active':'' ?>" data-aba="creditos" onclick="trocarAba('creditos')">
            <i class="fa-solid fa-coins"></i> Créditos
            <span class="crm-tab-count"><?= brl($saldoCred) ?></span>
        </button>
    </div>

    <!-- ══ ABA DISPAROS ══════════════════════════════ -->
    <div class="crm-pane <?= $abaAtiva==='disparos'?'active':'' ?>" id="pane-disparos">

        <!-- Filtros (sempre visíveis) -->
        <form method="GET" id="formFiltro">
            <input type="hidden" name="url" value="gerencial/CRM">
            <input type="hidden" name="aba" value="disparos">
            <div class="filter-bar crm-filter-bar">
                <div class="form-group crm-f-busca">
                    <label class="form-label">Buscar</label>
                    <div class="input-search">
                        <i class="fa-solid fa-magnifying-glass search-icon"></i>
                        <input type="search" name="busca" class="form-control"
                               value="<?= htmlspecialchars($busca) ?>"
                               placeholder="Nome, documento ou telefone...">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Tipo</label>
                    <select name="tipo" class="form-control">
                        <option value="">Todos</option>
                        <option value="1" <?= $tipofiltro=='1'?'selected':'' ?>>Despachante</option>
                        <option value="2" <?= $tipofiltro=='2'?'selected':'' ?>>Revenda</option>
                        <option value="3" <?= $tipofiltro=='3'?'selected':'' ?>>Fornecedor</option>
                        <option value="4" <?= $tipofiltro=='4'?'selected':'' ?>>Consumidor Final</option>
                        <option value="5" <?= $tipofiltro=='5'?'selected':'' ?>>Desmanche</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Status</label>
                    <select name="inativo" class="form-control">
                        <option value="0" <?= $filtroInativo==='0'?'selected':'' ?>>Apenas Ativos</option>
                        <option value="1" <?= $filtroInativo==='1'?'selected':'' ?>>Apenas Inativos</option>
                        <option value=""  <?= $filtroInativo===''?'selected':'' ?>>Todos</option>
                    </select>
                </div>
                <?php if (!empty($listaGrupos)): ?>
                <div class="form-group">
                    <label class="form-label">Grupo</label>
                    <div class="ad-lookup">
                        <input type="text" id="grupoFiltroNome" readonly placeholder="Qualquer grupo"
                               value="<?= htmlspecialchars($grupoNomeSel) ?>" onclick="pesquisarGrupo()">
                        <input type="hidden" name="grupo" id="grupoFiltro" value="<?= (int)$filtroGrupo ?>">
                        <button type="button" title="Limpar" onclick="limparGrupo()"><i class="fa-solid fa-xmark"></i></button>
                        <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarGrupo()"><i class="fa-solid fa-magnifying-glass"></i></button>
                    </div>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label class="form-label">Aniversariantes do mês</label>
                    <select name="aniversario" class="form-control">
                        <option value="0">Não filtrar</option>
                        <?php for ($m=1;$m<=12;$m++): ?>
                        <option value="<?= $m ?>" <?= $filtroAniversario==$m?'selected':'' ?>><?= $meses[$m] ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Pedidos em aberto</label>
                    <select name="comPedido" class="form-control">
                        <option value="" <?= $filtroComPedido===''?'selected':'' ?>>Todos</option>
                        <option value="1" <?= $filtroComPedido==='1'?'selected':'' ?>>Com pedido aberto</option>
                        <option value="0" <?= $filtroComPedido==='0'?'selected':'' ?>>Sem pedido aberto</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Sem movimentação há</label>
                    <select name="semMovDias" class="form-control">
                        <option value="0" <?= $filtroSemMovDias==0?'selected':'' ?>>Não filtrar</option>
                        <option value="30"  <?= $filtroSemMovDias==30?'selected':'' ?>>30 dias</option>
                        <option value="60"  <?= $filtroSemMovDias==60?'selected':'' ?>>60 dias</option>
                        <option value="90"  <?= $filtroSemMovDias==90?'selected':'' ?>>90 dias</option>
                        <option value="180" <?= $filtroSemMovDias==180?'selected':'' ?>>6 meses</option>
                        <option value="365" <?= $filtroSemMovDias==365?'selected':'' ?>>1 ano</option>
                    </select>
                </div>
                <div class="filter-actions">
                    <a href="?url=gerencial/CRM&aba=disparos" class="btn btn-outline" title="Limpar filtros">
                        <i class="fa-solid fa-rotate-left"></i> Limpar
                    </a>
                    <button type="submit" class="btn btn-accent">
                        <i class="fa-solid fa-filter"></i> Filtrar
                    </button>
                </div>
                <?php
                $tagsAtivas = [];
                if ($filtroAniversario > 0) $tagsAtivas[] = 'Aniversario: '.$meses[$filtroAniversario];
                if ($filtroComPedido==='1')  $tagsAtivas[] = 'Com pedido aberto';
                if ($filtroComPedido==='0')  $tagsAtivas[] = 'Sem pedido aberto';
                if ($filtroSemMovDias > 0)   $tagsAtivas[] = "Sem mov. ha {$filtroSemMovDias} dias";
                if ($filtroGrupo > 0 && !empty($listaGrupos)) {
                    foreach ($listaGrupos as $g) if ($g['Id']==$filtroGrupo) $tagsAtivas[]='Grupo: '.$g['Nome'];
                }
                if ($filtroInativo==='1')    $tagsAtivas[] = 'Apenas inativos';
                if ($busca !== '')           $tagsAtivas[] = "Busca: \"$busca\"";
                if ($tipofiltro !== '')      $tagsAtivas[] = "Tipo: $tipofiltro";
                ?>
                <?php if (!empty($tagsAtivas)): ?>
                <div class="crm-tags">
                    <?php foreach ($tagsAtivas as $tag): ?>
                    <span class="tag-filtro-ativo"><i class="fa-solid fa-tag"></i> <?= htmlspecialchars($tag) ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </form>

        <div class="crm-layout">

            <!-- Coluna esquerda: contatos -->
            <div class="section-card crm-contatos">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-address-book"></i></div>
                    <div>
                        <h3>Contatos</h3>
                        <p><?= $totalClientes ?> contato<?= $totalClientes!=1?'s':'' ?> encontrado<?= $totalClientes!=1?'s':'' ?></p>
                    </div>
                    <div class="sc-actions">
                        <span id="contSel" class="badge badge-accent crm-contsel" style="display:none;">
                            <i class="fa-solid fa-check"></i> <span id="numSel">0</span> selecionados
                        </span>
                        <button type="button" class="btn btn-outline btn-sm" onclick="selecionarTodos(true)">
                            <i class="fa-solid fa-check-double"></i> Todos
                        </button>
                        <button type="button" class="btn btn-outline btn-sm" onclick="selecionarTodos(false)">
                            <i class="fa-solid fa-xmark"></i> Nenhum
                        </button>
                    </div>
                </div>
                <form method="POST" id="formEnvio">
                    <input type="hidden" name="acao"     value="enviar">
                    <input type="hidden" name="canal"    id="iCanal"    value="whatsapp">
                    <input type="hidden" name="mensagem" id="iMensagem">
                    <input type="hidden" name="assunto"  id="iAssunto">
                    <input type="hidden" name="idModelo" id="iModelo" value="0">
                    <div class="table-wrapper crm-table-wrapper">
                    <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="crm-col-chk">
                                    <input type="checkbox" id="checkAll" class="crm-chk" onchange="selecionarTodos(this.checked)">
                                </th>
                                <th>Nome</th>
                                <th class="text-center" title="Mensagens enviadas hoje pelo CRM">Hoje</th>
                                <th>Telefone</th>
                                <th>E-mail</th>
                                <th>Tipo</th>
                                <th>Grupo</th>
                                <th>Nasc.</th>
                                <th class="text-center">WA</th>
                                <th class="text-center">Email</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!empty($clientes)): ?>
                            <?php foreach ($clientes as $cli): ?>
                            <?php
                                $fOk = !empty(trim($cli['Telefone'] ?? ''));
                                $eOk = !empty(trim($cli['Email'] ?? '')) && strpos($cli['Email'],'@')!==false;
                                $nascFormatado = (!empty($cli['DataNasc']) && $cli['DataNasc'] != '0000-00-00')
                                    ? date('d/m', strtotime($cli['DataNasc'])) : '-';
                            ?>
                            <tr>
                                <td><input type="checkbox" name="ids[]" value="<?= $cli['id'] ?>" data-hoje="<?= htmlspecialchars(implode(',', array_keys($recebeuHoje[(int)$cli['id']] ?? []))) ?>"
                                           class="chk crm-chk" onchange="atualizar()"></td>
                                <td class="crm-nome"><?= htmlspecialchars($cli['Nome']) ?></td>
                                <td class="text-center crm-hoje">
                                    <?php $rh = $recebeuHoje[(int)$cli['id']] ?? []; ?>
                                    <?php if ($rh): ?>
                                        <?php if (isset($rh['whatsapp'])): ?><span class="crm-hoje-tag wa" title="WhatsApp enviado hoje às <?= $rh['whatsapp'] ?>"><i class="fa-brands fa-whatsapp"></i> <?= $rh['whatsapp'] ?></span><?php endif; ?>
                                        <?php if (isset($rh['email'])): ?><span class="crm-hoje-tag mail" title="E-mail enviado hoje às <?= $rh['email'] ?>"><i class="fa-solid fa-envelope"></i> <?= $rh['email'] ?></span><?php endif; ?>
                                    <?php else: ?><span class="crm-ok off" title="Nenhuma mensagem hoje">-</span><?php endif; ?>
                                </td>
                                <td class="muted crm-nowrap"><?= htmlspecialchars($cli['Telefone'] ?? '-') ?></td>
                                <td class="muted crm-email"><?= htmlspecialchars($cli['Email'] ?? '-') ?></td>
                                <td><span class="badge <?= in_array($cli['Tipo'],[1,2])?'badge-accent':'badge-muted' ?>">
                                    <?= htmlspecialchars($cli['TipoLiteral']) ?></span></td>
                                <td class="muted crm-small"><?= htmlspecialchars($cli['GrupoNome'] ?? '-') ?></td>
                                <td class="muted crm-small"><?= $nascFormatado ?></td>
                                <td class="text-center">
                                    <?= $fOk ? '<span class="crm-ok wa" title="Possui telefone"><i class="fa-brands fa-whatsapp"></i></span>' : '<span class="crm-ok off">-</span>' ?></td>
                                <td class="text-center">
                                    <?= $eOk ? '<span class="crm-ok mail" title="Possui e-mail"><i class="fa-solid fa-envelope"></i></span>' : '<span class="crm-ok off">-</span>' ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="10"><div class="empty-state">
                                <i class="fa-solid fa-users-slash"></i>
                                <h3>Nenhum contato encontrado</h3>
                                <p>Ajuste os filtros ou cadastre clientes.</p>
                            </div></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                    </div>
                    </div>
                </form>
            </div><!-- /coluna esquerda -->

            <!-- Coluna direita: composição -->
            <div class="crm-side">
            <div class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-pen-to-square"></i></div>
                    <div><h3>Compor Mensagem</h3><p>Canal, modelo e texto do disparo</p></div>
                </div>
                <div class="section-card-body">
                    <div class="form-group">
                        <label class="form-label">Canal</label>
                        <div class="crm-canais">
                            <label class="crm-canal">
                                <input type="radio" name="cUI" value="whatsapp" checked onchange="setCanal('whatsapp')">
                                <i class="fa-brands fa-whatsapp"></i>
                                <span>WhatsApp</span>
                            </label>
                            <label class="crm-canal">
                                <input type="radio" name="cUI" value="email" onchange="setCanal('email')">
                                <i class="fa-solid fa-envelope"></i>
                                <span>E-mail</span>
                            </label>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Usar modelo</label>
                        <div class="ad-lookup">
                            <input type="text" id="modeloSelNome" readonly placeholder="Clique para escolher um modelo..." onclick="pesquisarModelo()">
                            <button type="button" title="Limpar" onclick="document.getElementById('modeloSelNome').value='';document.getElementById('iModelo').value='0';"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarModelo()"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="crm-wa-box" id="campoWaTemplate">
                        <div class="crm-wa-head">
                            <i class="fa-brands fa-whatsapp"></i>
                            <div><b>Template aprovado pela Meta</b><span>Opcional — sem template, sua mensagem vai como texto</span></div>
                        </div>
                        <div class="ad-lookup">
                            <input type="text" id="waTplNome" readonly placeholder="Clique para escolher um template aprovado..." onclick="pesquisarTemplate('envio')">
                            <button type="button" title="Limpar" onclick="limparTemplate('envio')"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarTemplate('envio')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                        <div id="waTplParams-envio" class="crm-wa-params"></div>
                        <input type="checkbox" id="waTextoLivre" hidden>
                        <div class="crm-wa-livre" style="font-size:12.5px;color:var(--text-muted);line-height:1.45;">
                            <i class="fa-solid fa-wand-magic-sparkles" style="color:var(--accent);"></i>
                            Sem template, é só escrever: se o cliente não falou com você nas últimas 24h, o sistema envia
                            antes um pedido de confirmação com o nome da sua empresa e entrega a sua mensagem
                            <b>automaticamente</b> quando ele responder.
                        </div>
                    </div>
                    <div class="form-group" id="campoAssunto" style="display:none;">
                        <label class="form-label">Assunto</label>
                        <input type="text" id="txtAssunto" class="form-control" placeholder="Assunto do e-mail...">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Mensagem</label>
                        <textarea id="txtMsg" class="form-control" rows="7"
                                  placeholder="Mensagem... use {{nome}}, {{placa}}, {{valor}}, {{data}}, {{empresa}}"
                                  oninput="atualizarPreview()"></textarea>
                        <div class="crm-vars">
                            <?php foreach (['{{nome}}','{{empresa}}','{{placa}}','{{valor}}','{{data}}','{{documento}}'] as $v): ?>
                            <span class="var-chip" onclick="inserirVar('<?= $v ?>')"><?= $v ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div id="previewWa" class="form-group">
                        <label class="form-label">Prévia WhatsApp</label>
                        <div class="crm-preview-wrap">
                            <div id="previewTxt" class="crm-preview"><span class="crm-preview-empty">Sua mensagem aqui...</span></div>
                        </div>
                    </div>
                    <div class="crm-resumo">
                        <div><span>Destinatários</span><strong id="resumoN">0</strong></div>
                        <div><span>Canal</span><strong id="resumoC">WhatsApp</strong></div>
                    </div>
                    <div class="crm-custo" id="crmCusto">
                        <div class="crm-custo-row"><span>Preço por mensagem</span><strong id="custoUnit">—</strong></div>
                        <div class="crm-custo-row"><span>Custo estimado</span><strong id="custoTotal">—</strong></div>
                        <div class="crm-custo-row"><span>Seu saldo</span><strong id="custoSaldo"><?= brl($saldoCred) ?></strong></div>
                        <div class="crm-custo-aviso" id="custoAviso" style="display:none;"><i class="fa-solid fa-triangle-exclamation"></i> <span>Saldo insuficiente.</span> <a href="?url=gerencial/CRM&aba=creditos">Recarregar</a></div>
                    </div>
                    <div class="crm-hint">
                        <i class="fa-solid fa-circle-info"></i>
                        <span>Os envios saem pelo e-mail/WhatsApp configurado em <a href="#" onclick="abrirConfig('email');return false;"><b>Configurações</b></a>. Cada envio fica registrado na aba <b>Histórico</b>.</span>
                    </div>
                </div>
                <div class="section-card-footer">
                    <button type="button" class="btn btn-accent btn-block" onclick="confirmar()">
                        <i class="fa-solid fa-paper-plane"></i> Enviar para selecionados
                    </button>
                </div>
            </div>
            </div>

        </div>
    </div><!-- /pane-disparos -->

    <!-- ══ ABA MODELOS ══════════════════════════════ -->
    <div class="crm-pane <?= $abaAtiva==='modelos'?'active':'' ?>" id="pane-modelos">
    <div class="crm-modelos-layout">

        <!-- Lista modelos -->
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-rectangle-list"></i></div>
                <div>
                    <h3>Modelos Disponíveis</h3>
                    <p>Modelos [Sistema] são padrões para todas as empresas. Os seus são privados.</p>
                </div>
                <div class="sc-actions">
                    <a href="?url=gerencial/CRM&aba=modelos" class="btn btn-accent btn-sm">
                        <i class="fa-solid fa-plus"></i> Novo
                    </a>
                </div>
            </div>
            <div class="section-card-body crm-modelos-list">
            <?php if (empty($modelos)): ?>
            <div class="empty-state">
                <i class="fa-solid fa-rectangle-list"></i>
                <h3>Nenhum modelo cadastrado</h3>
            </div>
            <?php else: ?>
            <?php foreach ($modelos as $m): ?>
            <div class="modelo-card <?= ($modeloEdit && $modeloEdit['id']==$m['id'])?'editing':'' ?>">
                <div class="modelo-card-header">
                    <div class="modelo-ico <?= $m['Canal']==='email'?'mail':($m['Canal']==='whatsapp'?'wa':'') ?>">
                        <i class="<?= $m['Canal']==='email'?'fa-solid fa-envelope':($m['Canal']==='whatsapp'?'fa-brands fa-whatsapp':'fa-solid fa-comments') ?>"></i>
                    </div>
                    <div class="modelo-info">
                        <div class="modelo-nome"><?= htmlspecialchars($m['Nome']) ?></div>
                        <div class="modelo-badges">
                            <?php if ($m['ModeloSistema']): ?>
                            <span class="badge badge-accent">Sistema</span>
                            <?php else: ?>
                            <span class="badge badge-muted">Meu modelo</span>
                            <?php endif; ?>
                            <span class="badge <?= $m['Canal']==='whatsapp'?'badge-success':'badge-muted' ?>">
                                <?= strtoupper($m['Canal']) ?>
                            </span>
                            <?php if ($m['Publico'] && !$m['ModeloSistema']): ?>
                            <span class="badge badge-muted">Público</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="modelo-acoes">
                        <button type="button" class="btn-row" onclick="usarModeloById(<?= $m['id'] ?>, true)" title="Usar no disparo">
                            <i class="fa-solid fa-paper-plane"></i>
                        </button>
                        <?php if (!$m['ModeloSistema'] || $isAdminGeral): ?>
                        <a href="?url=gerencial/CRM&aba=modelos&editarModelo=<?= $m['id'] ?>" class="btn-row" title="Editar">
                            <i class="fa-solid fa-pen"></i>
                        </a>
                        <form method="POST" class="crm-inline-form"
                              onsubmit="return confirmarExclusaoModelo(this, <?= htmlspecialchars(json_encode($m['Nome']), ENT_QUOTES) ?>)">
                            <input type="hidden" name="acao"     value="excluirModelo">
                            <input type="hidden" name="idModelo" value="<?= $m['id'] ?>">
                            <button type="submit" class="btn-row danger" title="Remover">
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($m['Assunto'])): ?>
                <div class="modelo-assunto"><i class="fa-solid fa-envelope"></i> <?= htmlspecialchars($m['Assunto']) ?></div>
                <?php endif; ?>
                <div class="modelo-preview"><?= htmlspecialchars($m['Mensagem']) ?></div>
                <?php if ($m['Canal'] !== 'email'):
                    $mm = $modelosMeta[(int)$m['id']] ?? null;
                    $stMeta = $mm['Status'] ?? '';
                    $stInfo = ['APPROVED'=>['Aprovado pela Meta','ok','fa-circle-check'],'PENDING'=>['Em análise pela Meta','pend','fa-hourglass-half'],
                               'REJECTED'=>['Rejeitado pela Meta','err','fa-circle-xmark'],'PAUSED'=>['Pausado pela Meta','err','fa-circle-pause'],
                               'DISABLED'=>['Desativado pela Meta','err','fa-ban'],'DELETED'=>['Removido da conta Meta','err','fa-trash']][$stMeta] ?? ['Ainda não enviado à Meta','none','fa-cloud-arrow-up']; ?>
                <div class="modelo-meta <?= $stInfo[1] ?>">
                    <div class="modelo-meta-st">
                        <i class="fa-solid <?= $stInfo[2] ?>"></i>
                        <div>
                            <b><?= $stInfo[0] ?></b>
                            <span><?php if ($mm): ?><?= $mm['Categoria']==='UTILITY'?'Utilidade':($mm['Categoria']==='MARKETING'?'Marketing':htmlspecialchars($mm['Categoria'])) ?> · <?= htmlspecialchars($mm['NomeTemplate']) ?><?php if ($stMeta==='REJECTED' && $mm['Motivo']): ?> · <?= htmlspecialchars($mm['Motivo']) ?><?php endif; ?>
                            <?php else: ?>Envie para usar este modelo no WhatsApp<?php endif; ?></span>
                        </div>
                    </div>
                    <?php if ($stMeta !== 'APPROVED' && $stMeta !== 'PENDING'): ?>
                    <button type="button" class="btn btn-sm <?= $stMeta ? 'btn-outline' : 'btn-accent' ?>" onclick="abrirEnvioMeta(<?= (int)$m['id'] ?>, <?= htmlspecialchars(json_encode($m['Nome']), ENT_QUOTES) ?>)">
                        <i class="fa-brands fa-meta"></i> <?= $stMeta ? 'Reenviar' : 'Enviar para aprovação' ?></button>
                    <?php elseif ($stMeta === 'PENDING'): ?>
                    <button type="button" class="btn btn-sm btn-outline" onclick="atualizarStatusMeta(this)"><i class="fa-solid fa-rotate"></i> Atualizar</button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
            </div>
        </div>

        <!-- Form criar/editar -->
        <div class="crm-side">
            <form method="POST" class="section-card">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid <?= $modeloEdit ? 'fa-pen' : 'fa-plus' ?>"></i></div>
                    <div>
                        <h3><?= $modeloEdit ? 'Editar Modelo' : 'Novo Modelo' ?></h3>
                        <p><?= $modeloEdit ? htmlspecialchars($modeloEdit['Nome']) : 'Crie um texto reutilizável para os disparos' ?></p>
                    </div>
                </div>
                <div class="section-card-body">
                    <input type="hidden" name="acao"     value="salvarModelo">
                    <input type="hidden" name="idModelo" value="<?= $modeloEdit ? $modeloEdit['id'] : 0 ?>">
                    <div class="form-grid">
                        <div class="form-group col-12">
                            <label class="form-label">Nome do modelo <span class="req">*</span></label>
                            <input type="text" name="nomeModelo" class="form-control" required
                                   placeholder="Ex: Documento Pronto"
                                   value="<?= htmlspecialchars($modeloEdit['Nome'] ?? '') ?>">
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label">Canal <span class="req">*</span></label>
                            <select name="canalModelo" class="form-control" id="canalForm" onchange="toggleAssunto(this.value)">
                                <option value="whatsapp" <?= ($modeloEdit['Canal']??'whatsapp')==='whatsapp'?'selected':'' ?>>WhatsApp</option>
                                <option value="email"    <?= ($modeloEdit['Canal']??'')==='email'?'selected':'' ?>>E-mail</option>
                                <option value="ambos"    <?= ($modeloEdit['Canal']??'')==='ambos'?'selected':'' ?>>Ambos</option>
                            </select>
                        </div>
                        <div class="form-group col-6">
                            <label class="form-label">Visibilidade</label>
                            <label class="form-check crm-check">
                                <input type="checkbox" name="publicoModelo" value="1"
                                       <?= !empty($modeloEdit['Publico']) ? 'checked' : '' ?>>
                                <span>Público (outras empresas)</span>
                            </label>
                        </div>
                        <div class="form-group col-12" id="assuntoForm">
                            <label class="form-label"><i class="fa-solid fa-envelope"></i> Assunto do e-mail</label>
                            <input type="text" name="assuntoModelo" id="txtAssuntoForm" class="form-control" maxlength="300"
                                   placeholder="Ex.: Seu documento está pronto — {{empresa}}"
                                   value="<?= htmlspecialchars($modeloEdit['Assunto'] ?? '') ?>">
                            <div class="form-hint">Usado quando o modelo for enviado por e-mail. Aceita variáveis como {{nome}} e {{empresa}}.</div>
                        </div>
                        <div class="form-group col-12">
                            <label class="form-label"><i class="fa-brands fa-whatsapp"></i> Template do WhatsApp (Meta)</label>
                            <div class="ad-lookup">
                                <input type="text" id="waTplNomeModelo" readonly placeholder="Opcional — vincule um template aprovado" value="<?= htmlspecialchars($modeloEdit['WhatsTemplate'] ?? '') ?>" onclick="pesquisarTemplate('modelo')">
                                <button type="button" title="Limpar" onclick="limparTemplate('modelo')"><i class="fa-solid fa-xmark"></i></button>
                                <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarTemplate('modelo')"><i class="fa-solid fa-magnifying-glass"></i></button>
                            </div>
                            <input type="hidden" name="whatsTemplateModelo" id="waTplModelo" value="<?= htmlspecialchars($modeloEdit['WhatsTemplate'] ?? '') ?>">
                            <input type="hidden" name="whatsIdiomaModelo" id="waIdiomaModelo" value="<?= htmlspecialchars($modeloEdit['WhatsIdioma'] ?? '') ?>">
                            <input type="hidden" name="whatsParamsModelo" id="waParamsModelo" value="<?= htmlspecialchars($modeloEdit['WhatsParams'] ?? '[]') ?>">
                            <div id="waTplParams-modelo" class="crm-wa-params"></div>
                            <div class="form-hint">Para disparos por WhatsApp a Meta exige um template aprovado. Os templates são criados no WhatsApp Manager da Meta.</div>
                        </div>
                        <div class="form-group col-12">
                            <label class="form-label">Mensagem <span class="req">*</span></label>
                            <textarea name="mensagemModelo" id="txtMsgForm" class="form-control" rows="8"
                                      placeholder="{{nome}}, {{empresa}}, {{placa}}, {{valor}}, {{data}}, {{documento}}"><?= htmlspecialchars($modeloEdit['Mensagem'] ?? '') ?></textarea>
                            <div class="crm-vars">
                                <?php foreach (['{{nome}}','{{empresa}}','{{placa}}','{{valor}}','{{data}}','{{documento}}'] as $v): ?>
                                <span class="var-chip" onclick="inserirVarForm('<?= $v ?>')"><?= $v ?></span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="section-card-footer">
                    <?php if ($modeloEdit): ?>
                    <a href="?url=gerencial/CRM&aba=modelos" class="btn btn-outline">
                        <i class="fa-solid fa-xmark"></i> Cancelar
                    </a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-accent">
                        <i class="fa-solid fa-floppy-disk"></i>
                        <?= $modeloEdit ? 'Salvar alterações' : 'Criar modelo' ?>
                    </button>
                </div>
            </form>
        </div>

    </div>
    </div><!-- /pane-modelos -->

    <!-- ══ ABA HISTÓRICO (LOG) ══════════════════════════════ -->
    <div class="crm-pane <?= $abaAtiva==='historico'?'active':'' ?>" id="pane-historico">
    <div class="crm-hist-layout">

        <div class="section-card crm-hist-lotes">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div><h3>Disparos realizados</h3><p>Últimos 50 lotes enviados por esta empresa</p></div>
            </div>
            <div class="crm-lote-list">
            <?php if (empty($histLotes)): ?>
                <div class="empty-state"><i class="fa-solid fa-inbox"></i><h3>Nenhum disparo ainda</h3><p>Os envios aparecerão aqui com o resultado de cada cliente.</p></div>
            <?php else: foreach ($histLotes as $l):
                $pct = $l['Total'] > 0 ? round($l['Enviados'] * 100 / $l['Total']) : 0; ?>
                <a href="?url=gerencial/CRM&aba=historico&lote=<?= $l['id'] ?>" class="crm-lote <?= $loteSel==$l['id']?'active':'' ?>">
                    <div class="crm-lote-ico <?= $l['Canal']==='email'?'mail':'wa' ?>"><i class="<?= $l['Canal']==='email'?'fa-solid fa-envelope':'fa-brands fa-whatsapp' ?>"></i></div>
                    <div class="crm-lote-info">
                        <div class="crm-lote-tit">#<?= $l['id'] ?> · <?= htmlspecialchars($l['NomeModelo'] ?: ($l['Assunto'] ?: mb_strimwidth($l['Mensagem'], 0, 40, '…'))) ?></div>
                        <div class="crm-lote-sub"><?= date('d/m/Y H:i', strtotime($l['DataInicio'])) ?> · <?= htmlspecialchars($l['Usuario'] ?? '-') ?><?php if ($l['Canal']==='whatsapp' && (float)($l['CustoTotal'] ?? 0) > 0): ?> · <span class="crm-lote-custo"><?= brl($l['CustoTotal']) ?></span><?php endif; ?></div>
                        <div class="crm-lote-bar"><span style="width:<?= $pct ?>%"></span></div>
                    </div>
                    <div class="crm-lote-nums">
                        <span class="ok" title="Enviados"><i class="fa-solid fa-check"></i> <?= (int)$l['Enviados'] ?></span>
                        <span class="err" title="Falhas / inválidos / sem contato"><i class="fa-solid fa-xmark"></i> <?= (int)$l['Falhas'] + (int)$l['Invalidos'] + (int)$l['SemContato'] ?></span>
                        <?php if (empty($l['DataFim'])): ?><span class="run" title="Em andamento"><i class="fa-solid fa-spinner fa-spin"></i></span><?php endif; ?>
                    </div>
                </a>
            <?php endforeach; endif; ?>
            </div>
        </div>

        <div class="section-card">
        <?php if (!$loteAtual): ?>
            <div class="section-card-body">
                <div class="empty-state"><i class="fa-solid fa-hand-pointer"></i><h3>Selecione um disparo</h3><p>Veja quem recebeu, quem falhou, e-mails inválidos e clientes sem contato.</p></div>
            </div>
        <?php else:
            $L = $loteAtual; ?>
            <div class="section-card-header">
                <div class="sc-icon"><i class="<?= $L['Canal']==='email'?'fa-solid fa-envelope':'fa-brands fa-whatsapp' ?>"></i></div>
                <div>
                    <h3>Disparo #<?= $L['id'] ?> — <?= $L['Canal']==='email'?'E-mail':'WhatsApp' ?></h3>
                    <p>Iniciado em <?= date('d/m/Y H:i:s', strtotime($L['DataInicio'])) ?>
                       <?= $L['DataFim'] ? ' · concluído em '.date('d/m/Y H:i:s', strtotime($L['DataFim'])) : ' · em andamento' ?>
                       · por <?= htmlspecialchars($L['Usuario'] ?? '-') ?>
                       <?php if ($L['Canal']==='whatsapp' && isset($L['CustoTotal'])): ?> · <b>créditos gastos: <?= brl($L['CustoTotal']) ?></b><?php endif; ?></p>
                </div>
                <?php if (empty($L['DataFim'])): ?>
                <div class="sc-actions"><button type="button" class="btn btn-accent btn-sm" onclick="retomarLote(<?= $L['id'] ?>)"><i class="fa-solid fa-play"></i> Continuar envio</button></div>
                <?php endif; ?>
            </div>
            <div class="section-card-body">
                <div class="crm-hist-kpis">
                    <?php
                    $kp = [['', 'Total', $L['Total'], 'fa-users', ''],
                           ['ENVIADO', 'Enviados', $L['Enviados'], 'fa-circle-check', 'ok'],
                           ['FALHA', 'Falhas', $L['Falhas'], 'fa-circle-xmark', 'err'],
                           ['INVALIDO', 'Inválidos', $L['Invalidos'], 'fa-triangle-exclamation', 'warn'],
                           ['SEM_CONTATO', 'Sem contato', $L['SemContato'], 'fa-user-slash', 'mut']];
                    foreach ($kp as $k): ?>
                    <a class="crm-hk <?= $k[4] ?> <?= $histStatus===$k[0]?'active':'' ?>" href="?url=gerencial/CRM&aba=historico&lote=<?= $L['id'] ?>&status=<?= $k[0] ?>">
                        <i class="fa-solid <?= $k[3] ?>"></i><div><strong><?= (int)$k[2] ?></strong><span><?= $k[1] ?></span></div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <div class="crm-hist-msg">
                    <?php if ($L['Assunto']): ?><div><span>Assunto</span><strong><?= htmlspecialchars($L['Assunto']) ?></strong></div><?php endif; ?>
                    <div><span>Mensagem</span><p><?= nl2br(htmlspecialchars($L['Mensagem'])) ?></p></div>
                </div>
            </div>
            <div class="table-wrapper crm-hist-table">
                <div class="table-scroll">
                <table class="data-table">
                    <thead><tr><th>Cliente</th><th>Destino</th><th>Status</th><?php if ($L['Canal']==='whatsapp'): ?><th>Entrega</th><?php endif; ?><th>Detalhe</th><th>Horário</th></tr></thead>
                    <tbody>
                    <?php if (!$loteItens): ?>
                        <tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-filter-circle-xmark"></i><h3>Nenhum registro neste filtro</h3></div></td></tr>
                    <?php else: foreach ($loteItens as $it):
                        $si = $statusInfo[$it['Status']] ?? [$it['Status'], 'badge-muted', 'fa-circle']; ?>
                        <tr>
                            <td class="crm-nome"><?= htmlspecialchars($it['NomeCliente'] ?? ('#'.$it['idForcli'])) ?></td>
                            <td class="muted crm-email"><?= htmlspecialchars($it['Destino'] ?: '—') ?></td>
                            <td><span class="badge <?= $si[1] ?>"><i class="fa-solid <?= $si[2] ?>"></i> <?= $si[0] ?></span></td>
                            <?php if ($L['Canal']==='whatsapp'):
                                $ent = ['sent'=>['Enviada','badge-muted','fa-check'],'delivered'=>['Entregue','badge-accent','fa-check-double'],
                                        'read'=>['Lida','badge-success','fa-eye'],'failed'=>['Falhou','badge-danger','fa-xmark']][$it['Entrega'] ?? ''] ?? null; ?>
                            <td><?php if ($ent): ?><span class="badge <?= $ent[1] ?>" title="<?= !empty($it['DataEntrega']) ? date('d/m/Y H:i', strtotime($it['DataEntrega'])) : '' ?>"><i class="fa-solid <?= $ent[2] ?>"></i> <?= $ent[0] ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
                            <?php endif; ?>
                            <?php $det = $it['Erro'] ?? ($it['Status']==='ENVIADO' ? ($L['Canal']==='whatsapp' ? 'Aceita pela Meta' : 'Entregue ao servidor de e-mail') : ''); ?>
                            <td class="muted crm-detalhe" title="<?= htmlspecialchars($det) ?>"><?= htmlspecialchars($det) ?></td>
                            <td class="muted crm-nowrap"><?= date('d/m/Y H:i:s', strtotime($it['DataEnvio'])) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
                </div>
            </div>
        <?php endif; ?>
        </div>

    </div>
    </div><!-- /pane-historico -->
    <!-- ══ ABA CRÉDITOS ══════════════════════════════ -->
    <div class="crm-pane <?= $abaAtiva==='creditos'?'active':'' ?>" id="pane-creditos">
        <div class="crm-oficial">
            <div class="crm-oficial-ico"><i class="fa-solid fa-shield-halved"></i></div>
            <div class="crm-oficial-txt">
                <div class="crm-oficial-tag"><i class="fa-brands fa-meta"></i> API OFICIAL DO WHATSAPP BUSINESS</div>
                <h3>Envios pela API oficial da Meta: seu número protegido</h3>
                <p>Nada de robôs, extensões ou "WhatsApp Web" automatizado, que são a principal causa de bloqueio de números. Aqui as mensagens saem pela própria Meta, com templates aprovados por ela.</p>
            </div>
            <ul class="crm-oficial-lista">
                <li><i class="fa-solid fa-circle-check"></i> Sem risco de banimento por ferramenta não oficial</li>
                <li><i class="fa-solid fa-circle-check"></i> Mensagens aprovadas pela Meta, longe da caixa de spam</li>
                <li><i class="fa-solid fa-circle-check"></i> Selo de empresa, entrega e leitura confirmadas</li>
            </ul>
        </div>
        <div class="crm-email-gratis">
            <div class="crm-email-gratis-ico"><i class="fa-solid fa-envelope-open-text"></i></div>
            <div>
                <h3>Envios por e-mail são 100% gratuitos</h3>
                <p>Disparos por e-mail não consomem créditos, sem limite de mensagens no AutoDoc. Eles saem pelo e-mail configurado da sua empresa.</p>
            </div>
            <span class="crm-email-gratis-tag">R$ 0,00</span>
        </div>
        <div class="crm-cred-top">
            <div class="crm-saldo-card">
                <div class="crm-saldo-lbl"><i class="fa-solid fa-coins"></i> Saldo disponível</div>
                <div class="crm-saldo-val" id="saldoGrande"><?= brl($saldoCred) ?></div>
                <div class="crm-saldo-sub">
                    ≈ <b><?= $precosWa['MARKETING'] > 0 ? number_format(floor($saldoCred / $precosWa['MARKETING']), 0, ',', '.') : '—' ?></b> mensagens de marketing
                    · <b><?= $precosWa['UTILITY'] > 0 ? number_format(floor($saldoCred / $precosWa['UTILITY']), 0, ',', '.') : '—' ?></b> de utilidade
                </div>
                <div class="crm-saldo-mes">
                    <div><span>Gasto no mês</span><strong><?= brl($gastoMes) ?></strong></div>
                    <div><span>Mensagens no mês</span><strong><?= number_format($msgsMes, 0, ',', '.') ?></strong></div>
                </div>
            </div>

            <div class="section-card crm-recarga">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-brands fa-pix"></i></div>
                    <div><h3>Recarregar créditos</h3><p>Pagamento via PIX — o saldo entra automaticamente após a confirmação</p></div>
                </div>
                <div class="section-card-body">
                    <div class="crm-rec-opcoes">
                        <?php foreach ([20, 50, 100, 200, 500] as $i => $v): ?>
                        <button type="button" class="crm-rec-op <?= $i===1?'active':'' ?>" data-v="<?= $v ?>" onclick="selValorRecarga(this)">
                            <strong><?= brl($v) ?></strong>
                            <span>≈ <?= $precosWa['MARKETING'] > 0 ? number_format(floor($v / $precosWa['MARKETING']), 0, ',', '.') : '—' ?> msgs</span>
                        </button>
                        <?php endforeach; ?>
                        <div class="crm-rec-op crm-rec-outro">
                            <span>Outro valor</span>
                            <input type="text" id="recOutro" inputmode="decimal" placeholder="R$ 0,00" oninput="selValorRecarga(null)">
                        </div>
                    </div>
                    <div class="crm-hint"><i class="fa-solid fa-circle-info"></i>
                        <span>Recarga mínima de <?= brl($precosWa['recargaMinima']) ?>. Os créditos não expiram e só são descontados por mensagem <b>aceita</b> pela Meta; se a Meta informar que não entregou, o valor volta para o saldo.</span></div>
                </div>
                <div class="section-card-footer">
                    <button type="button" class="btn btn-accent" onclick="gerarRecarga()"><i class="fa-brands fa-pix"></i> Gerar PIX de <span id="recValorTxt"><?= brl(50) ?></span></button>
                </div>
            </div>

            <div class="section-card crm-tabela-precos">
                <div class="section-card-header">
                    <div class="sc-icon"><i class="fa-solid fa-tags"></i></div>
                    <div><h3>Preço por mensagem</h3><p>Valor descontado do saldo a cada WhatsApp enviado</p></div>
                </div>
                <div class="section-card-body">
                    <div class="crm-preco"><div><b>Marketing</b><span>Promoções, avisos gerais, boas festas</span></div><strong><?= 'R$ ' . number_format($precosWa['MARKETING'], 2, ',', '.') ?></strong></div>
                    <div class="crm-preco"><div><b>Utilidade</b><span>Documento pronto, vencimentos, cobranças</span></div><strong><?= 'R$ ' . number_format($precosWa['UTILITY'], 2, ',', '.') ?></strong></div>
                    <div class="crm-preco"><div><b>Resposta (24h)</b><span>Texto livre para quem falou com você</span></div><strong>Grátis</strong></div>
                    <div class="crm-preco"><div><b>E-mail</b><span>Qualquer disparo por e-mail</span></div><strong class="crm-gratis">100% grátis</strong></div>
                </div>
            </div>
        </div>

        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-receipt"></i></div>
                <div><h3>Extrato de créditos</h3><p>Recargas e consumo por disparo</p></div>
            </div>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead><tr><th>Data</th><th>Movimento</th><th>Descrição</th><th class="text-right">Mensagens</th><th>Status</th><th class="text-right">Valor</th><th></th></tr></thead>
                    <tbody>
                    <?php if (!$extratoCred): ?>
                        <tr><td colspan="7"><div class="empty-state"><i class="fa-solid fa-coins"></i><h3>Nenhuma movimentação</h3><p>Faça sua primeira recarga para enviar mensagens por WhatsApp.</p></div></td></tr>
                    <?php else: foreach ($extratoCred as $m):
                        $tp = ['RECARGA'=>['Recarga','badge-success','fa-arrow-down'],'CONSUMO'=>['Consumo','badge-accent','fa-paper-plane'],
                               'ESTORNO'=>['Estorno','badge-info','fa-rotate-left'],'AJUSTE'=>['Ajuste','badge-muted','fa-sliders']][$m['Tipo']] ?? [$m['Tipo'],'badge-muted','fa-circle'];
                        $stt = ['OK'=>['Confirmado','badge-success'],'PENDENTE'=>['Aguardando pagamento','badge-warning'],'CANCELADO'=>['Cancelado','badge-muted']][$m['Status']] ?? [$m['Status'],'badge-muted'];
                        $desc = $m['Tipo']==='RECARGA' ? 'PIX' . ($m['CobrancaId'] ? ' · ' . $m['CobrancaId'] : '')
                              : ($m['idLote'] ? 'Disparo #' . $m['idLote'] . ($m['NomeModelo'] ? ' · ' . $m['NomeModelo'] : ($m['WhatsTemplate'] ? ' · ' . $m['WhatsTemplate'] : '')) : ($m['Descricao'] ?? '')); ?>
                        <tr class="<?= $m['Status']==='CANCELADO' ? 'crm-row-cancel' : '' ?>">
                            <td class="nowrap"><?= date('d/m/Y H:i', strtotime($m['DataCadastro'])) ?></td>
                            <td><span class="badge <?= $tp[1] ?>"><i class="fa-solid <?= $tp[2] ?>"></i> <?= $tp[0] ?></span></td>
                            <td><?php if ($m['idLote']): ?><a href="?url=gerencial/CRM&aba=historico&lote=<?= (int)$m['idLote'] ?>"><?= htmlspecialchars($desc) ?></a><?php else: ?><?= htmlspecialchars($desc) ?><?php endif; ?></td>
                            <td class="text-right"><?= $m['Tipo']==='RECARGA' ? '—' : number_format((int)$m['Qtd'], 0, ',', '.') ?></td>
                            <td><span class="badge <?= $stt[1] ?>"><?= $stt[0] ?></span></td>
                            <td class="text-right nowrap crm-valor <?= (float)$m['Valor'] >= 0 ? 'pos' : 'neg' ?>"><?= ((float)$m['Valor'] >= 0 ? '+ ' : '− ') . brl(abs((float)$m['Valor'])) ?></td>
                            <td class="nowrap text-right">
                                <?php if ($m['Tipo']==='RECARGA' && $m['Status']==='PENDENTE'): ?>
                                <button type="button" class="btn btn-outline btn-sm" onclick="reabrirRecarga(<?= (int)$m['id'] ?>)"><i class="fa-solid fa-qrcode"></i> Pagar</button>
                                <button type="button" class="btn-row danger" title="Cancelar" onclick="cancelarRecarga(<?= (int)$m['id'] ?>)"><i class="fa-solid fa-xmark"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div><!-- /pane-creditos -->

</div><!-- /page-content -->

<datalist id="waVarsList"><option value="{{nome}}"><option value="{{primeiro_nome}}"><option value="{{empresa}}"><option value="{{placa}}"><option value="{{valor}}"><option value="{{data}}"><option value="{{documento}}"></datalist>

<!-- ══ Modal: Enviar modelo para aprovação da Meta ══ -->
<div class="modal-backdrop" id="crmMetaModal">
    <div class="modal-box crm-meta-box">
        <button type="button" class="modal-close" onclick="AdModal.close('crmMetaModal')"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-brands fa-meta"></i></div>
            <div><div class="modal-title">Enviar para aprovação da Meta</div>
                 <div class="modal-subtitle" id="metaModNome"></div></div>
        </div>
        <div class="modal-body">
            <div id="metaConv"><i class="fa-solid fa-circle-notch fa-spin"></i> Convertendo...</div>
            <label class="form-label" style="margin-top:14px;">Categoria</label>
            <div class="crm-meta-cats">
                <label class="crm-meta-cat"><input type="radio" name="metaCat" value="UTILITY" checked>
                    <div><b><i class="fa-solid fa-file-circle-check"></i> Utilidade</b><span>Aviso ligado a um serviço do cliente (documento pronto, vencimento, cobrança) · R$ <?= number_format($precosWa['UTILITY'], 2, ',', '.') ?>/msg</span></div></label>
                <label class="crm-meta-cat"><input type="radio" name="metaCat" value="MARKETING">
                    <div><b><i class="fa-solid fa-bullhorn"></i> Marketing</b><span>Promoção, datas comemorativas, convite · R$ <?= number_format($precosWa['MARKETING'], 2, ',', '.') ?>/msg</span></div></label>
            </div>
            <div class="crm-cfg-msg" id="metaMsg"></div>
        </div>
        <div class="modal-footer">
            <a href="#" class="btn btn-ghost" onclick="AdModal.close('crmMetaModal');abrirConfig('manual');return false;"><i class="fa-solid fa-book-open"></i> Manual</a>
            <button type="button" class="btn btn-outline" onclick="AdModal.close('crmMetaModal')">Cancelar</button>
            <button type="button" class="btn btn-accent" id="metaBtnEnviar" onclick="enviarModeloMeta()"><i class="fa-solid fa-cloud-arrow-up"></i> Enviar para aprovação</button>
        </div>
    </div>
</div>

<!-- ══ Modal: PIX de recarga ══ -->
<div class="modal-backdrop" id="crmPixModal">
    <div class="modal-box crm-pix-box">
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-brands fa-pix"></i></div>
            <div><div class="modal-title">Recarga de <span id="pixValor"></span></div>
                 <div class="modal-subtitle">Pague com o app do seu banco. O saldo é liberado sozinho.</div></div>
            <button type="button" class="modal-close" onclick="fecharPix()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="modal-body">
            <div class="crm-pix-qr" id="pixQr"><i class="fa-solid fa-circle-notch fa-spin"></i></div>
            <div class="crm-copy crm-pix-copia"><span>PIX copia e cola</span><code id="pixCopia"></code>
                <button type="button" class="btn btn-outline btn-sm" onclick="copiar('pixCopia');this.innerHTML='<i class=&quot;fa-solid fa-check&quot;></i> Copiado'"><i class="fa-regular fa-copy"></i> Copiar</button></div>
            <div class="crm-pix-status" id="pixStatus"><i class="fa-solid fa-circle-notch fa-spin"></i> Aguardando pagamento...</div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" onclick="cancelarRecarga(pixAtual.idMov)">Cancelar recarga</button>
            <button type="button" class="btn btn-outline" onclick="fecharPix()">Pagar depois</button>
            <button type="button" class="btn btn-accent" onclick="checarPix(true)"><i class="fa-solid fa-rotate"></i> Já paguei</button>
        </div>
    </div>
</div>

<!-- ══ Modal: Configurações do CRM ══ -->
<div class="modal-backdrop" id="crmCfgModal" onclick="if(event.target===this)AdModal.close('crmCfgModal')">
    <div class="modal-box modal-lg crm-cfg-box">
        <button type="button" class="modal-close" onclick="AdModal.close('crmCfgModal')"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-solid fa-gear"></i></div>
            <div><div class="modal-title">Configurações do CRM</div>
                 <div class="modal-subtitle">Dados de envio usados nos disparos desta empresa</div></div>
        </div>

        <div class="crm-cfg-tabs">
            <button type="button" class="crm-cfg-tab active" data-cfg="email" onclick="cfgAba('email')"><i class="fa-solid fa-envelope"></i> E-mail <span class="crm-cfg-dot <?= $emailOk?'on':'' ?>"></span></button>
            <button type="button" class="crm-cfg-tab" data-cfg="whats" onclick="cfgAba('whats')"><i class="fa-brands fa-whatsapp"></i> WhatsApp <span class="crm-cfg-dot <?= $whatsOk?'on':'' ?>"></span></button>
            <button type="button" class="crm-cfg-tab" data-cfg="manual" onclick="cfgAba('manual')"><i class="fa-solid fa-book-open"></i> Manual do WhatsApp</button>
        </div>

        <!-- E-mail -->
        <form class="crm-cfg-pane active" id="cfgPane-email" onsubmit="salvarCfg(event,'salvarConfigEmail')">
            <div class="crm-cfg-presets">
                <span>Servidor:</span>
                <button type="button" class="chip-preset" onclick="presetSmtp('smtp.gmail.com',587,'tls')"><i class="fa-brands fa-google"></i> Gmail</button>
                <button type="button" class="chip-preset" onclick="presetSmtp('smtp.office365.com',587,'tls')"><i class="fa-brands fa-microsoft"></i> Outlook / Hotmail</button>
                <button type="button" class="chip-preset" onclick="presetSmtp('',465,'ssl')"><i class="fa-solid fa-server"></i> E-mail da hospedagem</button>
            </div>
            <div class="form-grid">
                <div class="form-group col-6">
                    <label class="form-label">E-mail remetente *</label>
                    <input type="email" name="EmailRemetente" class="form-control" required placeholder="contato@suaempresa.com.br" value="<?= htmlspecialchars($cfgEmp['EmailRemetente'] ?? '') ?>">
                </div>
                <div class="form-group col-6">
                    <label class="form-label">Nome exibido</label>
                    <input type="text" name="EmailNomeRemetente" class="form-control" placeholder="Ex.: Despachante Silva" value="<?= htmlspecialchars($cfgEmp['EmailNomeRemetente'] ?? '') ?>">
                </div>
                <div class="form-group col-6">
                    <label class="form-label">Senha de app (App Password) *</label>
                    <div class="crm-pw">
                        <input type="password" name="EmailSmtpSenha" id="cfgSenha" class="form-control" autocomplete="new-password"
                               placeholder="<?= !empty($cfgEmp['EmailSmtpSenha']) ? '•••••••••• (salva — deixe vazio para manter)' : 'Cole aqui a senha de app' ?>">
                        <button type="button" onclick="var i=document.getElementById('cfgSenha');i.type=i.type==='password'?'text':'password';"><i class="fa-regular fa-eye"></i></button>
                    </div>
                    <div class="form-hint">No Gmail: <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">gerar senha de app</a> (exige verificação em 2 etapas ativa).</div>
                </div>
                <div class="form-group col-6">
                    <label class="form-label">Responder para</label>
                    <input type="email" name="EmailResponderPara" class="form-control" placeholder="Opcional — onde chegam as respostas" value="<?= htmlspecialchars($cfgEmp['EmailResponderPara'] ?? '') ?>">
                </div>
            </div>
            <details class="crm-cfg-avancado" <?= (!empty($cfgEmp['EmailSmtpHost']) && $cfgEmp['EmailSmtpHost']!=='smtp.gmail.com')?'open':'' ?>>
                <summary><i class="fa-solid fa-sliders"></i> Configuração avançada (servidor SMTP)</summary>
                <div class="form-grid">
                    <div class="form-group col-6"><label class="form-label">Servidor SMTP</label>
                        <input type="text" name="EmailSmtpHost" id="cfgHost" class="form-control" value="<?= htmlspecialchars($cfgEmp['EmailSmtpHost'] ?? 'smtp.gmail.com') ?>"></div>
                    <div class="form-group col-3"><label class="form-label">Porta</label>
                        <input type="number" name="EmailSmtpPorta" id="cfgPorta" class="form-control" value="<?= (int)($cfgEmp['EmailSmtpPorta'] ?? 587) ?>"></div>
                    <div class="form-group col-3"><label class="form-label">Segurança</label>
                        <select name="EmailSmtpSeguranca" id="cfgSeg" class="form-control">
                            <option value="tls" <?= ($cfgEmp['EmailSmtpSeguranca'] ?? 'tls')==='tls'?'selected':'' ?>>TLS (587)</option>
                            <option value="ssl" <?= ($cfgEmp['EmailSmtpSeguranca'] ?? '')==='ssl'?'selected':'' ?>>SSL (465)</option>
                        </select></div>
                    <div class="form-group col-12"><label class="form-label">Usuário SMTP</label>
                        <input type="text" name="EmailSmtpUsuario" class="form-control" placeholder="Normalmente é o próprio e-mail" value="<?= htmlspecialchars($cfgEmp['EmailSmtpUsuario'] ?? '') ?>"></div>
                </div>
            </details>
            <?php if (!empty($cfgEmp['EmailTestadoEm'])): ?>
            <div class="crm-cfg-ok"><i class="fa-solid fa-circle-check"></i> Último teste com sucesso em <?= date('d/m/Y H:i', strtotime($cfgEmp['EmailTestadoEm'])) ?></div>
            <?php endif; ?>
            <div class="crm-cfg-msg" id="cfgMsg-email"></div>
            <div class="modal-footer">
                <a class="btn btn-ghost crm-cfg-ajuda" href="https://wa.me/<?= $WHATS_SUPORTE ?>?text=Ol%C3%A1!%20Preciso%20de%20ajuda%20para%20configurar%20o%20e-mail%20do%20CRM%20no%20AutoDoc." target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Precisa de ajuda?</a>
                <button type="button" class="btn btn-outline" onclick="AdModal.close('crmCfgModal')">Fechar</button>
                <button type="submit" class="btn btn-accent"><i class="fa-solid fa-paper-plane"></i> Testar e salvar</button>
            </div>
        </form>

        <!-- WhatsApp -->
        <form class="crm-cfg-pane" id="cfgPane-whats" onsubmit="salvarCfg(event,'salvarConfigWhats')">
            <div class="alert alert-info crm-cfg-aviso"><i class="fa-brands fa-meta"></i>
                <div>Envio pela <b>API oficial do WhatsApp Business (Meta)</b>. Os dados abaixo ficam no painel <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com</a> → seu App → WhatsApp → Configuração da API. As mensagens de template são <b>cobradas pela Meta</b> na forma de pagamento da sua conta WhatsApp Business.</div></div>
            <a href="#" class="crm-manual-link" onclick="cfgAba('manual');return false;"><i class="fa-solid fa-book-open"></i> Primeira vez? Leia o <b>Manual do WhatsApp</b>: conta na Meta, templates, variáveis e custos.</a>
            <?php if (!empty($cfgEmp['WhatsTestadoEm'])): ?>
            <div class="crm-cfg-ok"><i class="fa-solid fa-circle-check"></i> Conectado: <?= htmlspecialchars($cfgEmp['WhatsNomeVerificado'] ?? '') ?> — testado em <?= date('d/m/Y H:i', strtotime($cfgEmp['WhatsTestadoEm'])) ?></div>
            <?php endif; ?>
            <div class="form-grid">
                <div class="form-group col-6"><label class="form-label">Número do WhatsApp (com DDD) *</label>
                    <input type="text" name="WhatsNumero" class="form-control" placeholder="(51) 99999-9999" value="<?= htmlspecialchars($cfgEmp['WhatsNumero'] ?? '') ?>"></div>
                <div class="form-group col-6"><label class="form-label">Phone Number ID *</label>
                    <input type="text" name="WhatsPhoneNumberId" class="form-control" placeholder="Ex.: 123456789012345" value="<?= htmlspecialchars($cfgEmp['WhatsPhoneNumberId'] ?? '') ?>"></div>
                <div class="form-group col-6"><label class="form-label">WhatsApp Business Account ID *</label>
                    <input type="text" name="WhatsBusinessId" class="form-control" placeholder="Ex.: 102345678901234" value="<?= htmlspecialchars($cfgEmp['WhatsBusinessId'] ?? '') ?>"></div>
                <div class="form-group col-6"><label class="form-label">Token de acesso (permanente) *</label>
                    <input type="password" name="WhatsToken" class="form-control" autocomplete="new-password"
                           placeholder="<?= !empty($cfgEmp['WhatsToken']) ? '•••••••••• (salvo — deixe vazio para manter)' : 'EAAG...' ?>"></div>
            </div>
            <details class="crm-cfg-avancado">
                <summary><i class="fa-solid fa-satellite-dish"></i> Status de entrega (Webhook) — opcional</summary>
                <p class="crm-cfg-p">Para ver no Histórico se a mensagem foi <b>entregue</b> e <b>lida</b>, cadastre no seu App da Meta (WhatsApp → Configuração → Webhook) e assine o campo <code>messages</code>:</p>
                <div class="crm-copy"><span>URL de retorno</span><code id="whUrl">https://autodocoficial.com/gerencial/whatsWebhook.php</code><button type="button" class="btn-row" onclick="copiar('whUrl')" title="Copiar"><i class="fa-regular fa-copy"></i></button></div>
                <div class="crm-copy"><span>Token de verificação</span><code id="whTok"><?php require_once __DIR__ . '/../base/globals.php'; echo htmlspecialchars($GLOBALS['WHATS_WEBHOOK_TOKEN'] ?? ''); ?></code><button type="button" class="btn-row" onclick="copiar('whTok')" title="Copiar"><i class="fa-regular fa-copy"></i></button></div>
                <div class="form-group" style="margin-top:12px;"><label class="form-label">Chave secreta do App (App Secret)</label>
                    <input type="password" name="WhatsAppSecret" class="form-control" autocomplete="new-password"
                           placeholder="<?= !empty($cfgEmp['WhatsAppSecret']) ? '•••••••••• (salva)' : 'Opcional — valida que os avisos vêm da Meta' ?>"></div>
            </details>
            <div class="crm-cfg-msg" id="cfgMsg-whats"></div>
            <div class="modal-footer">
                <a class="btn btn-ghost crm-cfg-ajuda" href="https://wa.me/<?= $WHATS_SUPORTE ?>?text=Ol%C3%A1!%20Preciso%20de%20ajuda%20para%20configurar%20o%20WhatsApp%20do%20CRM%20no%20AutoDoc." target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Precisa de ajuda?</a>
                <button type="button" class="btn btn-outline" onclick="AdModal.close('crmCfgModal')">Fechar</button>
                <button type="submit" class="btn btn-accent"><i class="fa-solid fa-plug-circle-check"></i> Testar e salvar</button>
            </div>
        </form>
        <!-- Manual do WhatsApp -->
        <div class="crm-cfg-pane" id="cfgPane-manual">
            <div class="crm-manual">
                <nav class="crm-manual-idx">
                    <a href="#man-1">1. Como funciona</a><a href="#man-2">2. Criar a conta na Meta</a><a href="#man-3">3. Templates</a>
                    <a href="#man-4">4. Variáveis do sistema</a><a href="#man-5">5. Enviar para aprovação</a><a href="#man-6">6. Disparar</a>
                    <a href="#man-7">7. Créditos e custos</a><a href="#man-8">8. Boas práticas</a>
                </nav>
                <div class="crm-manual-body">
                    <section id="man-1">
                        <h4><span>1</span> Como funciona</h4>
                        <p>O AutoDoc envia WhatsApp pela <b>API oficial do WhatsApp Business (Meta)</b>. As mensagens saem do número da sua empresa, com nome verificado, sem robôs nem WhatsApp Web, e sem risco de banimento por ferramenta não oficial.</p>
                        <div class="crm-manual-regra"><i class="fa-solid fa-scale-balanced"></i><div><b>Regra principal da Meta:</b> para <u>iniciar</u> uma conversa, a empresa só pode mandar um <b>template aprovado</b>. Texto livre só funciona para quem mandou mensagem ao seu número nas últimas <b>24 horas</b>.</div></div>
                    </section>
                    <section id="man-2">
                        <h4><span>2</span> Criar a conta na Meta (uma única vez)</h4>
                        <ol>
                            <li>Acesse <a href="https://developers.facebook.com" target="_blank" rel="noopener">developers.facebook.com</a> → <b>Meus apps → Criar app</b> → tipo <b>Empresa</b>.</li>
                            <li>Adicione o produto <b>WhatsApp</b> e cadastre um número que <u>não esteja em uso</u> no aplicativo do WhatsApp.</li>
                            <li>No <b>WhatsApp Manager → Configurações de pagamento</b>, adicione um cartão (a Meta exige).</li>
                            <li>Em <b>Configurações do negócio → Usuários do sistema</b>, gere um <b>token permanente</b> com as permissões <code>whatsapp_business_messaging</code> e <code>whatsapp_business_management</code>.</li>
                            <li>Copie o <b>Phone Number ID</b> e o <b>WhatsApp Business Account ID</b> (tela "Configuração da API") e cole na aba <a href="#" onclick="cfgAba('whats');return false;">WhatsApp</a> → <b>Testar e salvar</b>.</li>
                        </ol>
                    </section>
                    <section id="man-3">
                        <h4><span>3</span> O que é um template</h4>
                        <p>É um texto <b>pré-aprovado pela Meta</b> com lacunas que são preenchidas para cada cliente. No AutoDoc você <b>não precisa criar nada na Meta</b>: escreve o modelo normalmente na aba <b>Modelos de Mensagem</b> e clica em <b>Enviar para aprovação</b>. O sistema converte e envia para você.</p>
                        <div class="crm-manual-cats">
                            <div><b><i class="fa-solid fa-file-circle-check"></i> Utilidade</b><span>Ligado a um serviço do cliente: documento pronto, vencimento de licenciamento/IPVA, valor em aberto. <b>Mais barato.</b></span></div>
                            <div><b><i class="fa-solid fa-bullhorn"></i> Marketing</b><span>Promoções, boas festas, "volte a nos visitar". Se um texto promocional for marcado como Utilidade, a Meta muda a categoria ou rejeita.</span></div>
                        </div>
                    </section>
                    <section id="man-4">
                        <h4><span>4</span> Variáveis do sistema</h4>
                        <p>Use as mesmas variáveis do e-mail. Ao enviar para a Meta, cada uma vira <code>{{1}}</code>, <code>{{2}}</code>... na ordem em que aparecem, e no disparo o AutoDoc coloca o dado de cada cliente.</p>
                        <table class="crm-manual-vars">
                            <tr><td><code>{{primeiro_nome}}</code></td><td>Primeiro nome do cliente</td><td>João</td></tr>
                            <tr><td><code>{{nome}}</code></td><td>Nome completo</td><td>João da Silva</td></tr>
                            <tr><td><code>{{placa}}</code></td><td>Última placa movimentada</td><td>ABC1D23</td></tr>
                            <tr><td><code>{{valor}}</code></td><td>Valor em aberto</td><td>150,00</td></tr>
                            <tr><td><code>{{empresa}}</code></td><td>Nome da sua empresa</td><td>Despachante Modelo</td></tr>
                            <tr><td><code>{{data}}</code></td><td>Data do envio</td><td><?= date('d/m/Y') ?></td></tr>
                            <tr><td><code>{{documento}}</code></td><td>CPF/CNPJ do cliente</td><td>123.456.789-00</td></tr>
                        </table>
                        <div class="crm-manual-exemplo">
                            <div><span>Você escreve no AutoDoc</span><p>Olá {{primeiro_nome}}! O documento do veículo {{placa}} já está pronto para retirada. Equipe {{empresa}}, obrigado!</p></div>
                            <i class="fa-solid fa-arrow-right"></i>
                            <div><span>Vai para a Meta</span><p>Olá {{1}}! O documento do veículo {{2}} já está pronto para retirada. Equipe {{3}}, obrigado!</p></div>
                            <i class="fa-solid fa-arrow-right"></i>
                            <div><span>O cliente recebe</span><p>Olá João! O documento do veículo ABC1D23 já está pronto para retirada. Equipe Despachante Modelo, obrigado!</p></div>
                        </div>
                        <div class="crm-manual-regra warn"><i class="fa-solid fa-triangle-exclamation"></i><div><b>Regras da Meta para aprovar:</b> o texto não pode <u>começar nem terminar</u> com uma variável; não coloque duas variáveis <u>seguidas</u>; tenha mais texto que variáveis; máximo de 1024 caracteres; evite links encurtados e CAIXA ALTA excessiva. O AutoDoc confere isso antes de enviar.</div></div>
                    </section>
                    <section id="man-5">
                        <h4><span>5</span> Enviar para aprovação</h4>
                        <ol>
                            <li>Na aba <b>Modelos de Mensagem</b>, crie o modelo com canal WhatsApp ou Ambos.</li>
                            <li>No cartão do modelo, clique em <b>Enviar para aprovação</b>, confira a conversão e escolha a categoria.</li>
                            <li>O status fica <span class="crm-st pend">Em análise</span> — normalmente de alguns minutos a algumas horas. O AutoDoc consulta a Meta sozinho ao abrir os modelos.</li>
                            <li><span class="crm-st ok">Aprovado</span>: o modelo já pode ser usado no disparo. <span class="crm-st err">Rejeitado</span>: o motivo aparece no cartão; ajuste o texto e clique em <b>Reenviar</b>.</li>
                        </ol>
                        <p class="crm-manual-obs">Alterou o texto de um modelo aprovado? Ele precisa ser enviado de novo (a Meta aprova o texto exato).</p>
                    </section>
                    <section id="man-6">
                        <h4><span>6</span> Disparar</h4>
                        <p>Em <b>Disparos em Massa</b>: selecione os clientes, canal <b>WhatsApp</b>, escolha o modelo (o template aprovado e as variáveis vêm preenchidos), confira o <b>custo estimado</b> e envie. O resultado de cada cliente — enviada, entregue, lida ou falha — fica no <b>Histórico</b>.</p>
                    </section>
                    <section id="man-7">
                        <h4><span>7</span> Créditos e custos</h4>
                        <p>Cada template enviado consome créditos (aba <b>Créditos</b>, recarga via PIX): <b>Utilidade R$ <?= number_format($precosWa['UTILITY'], 2, ',', '.') ?></b> e <b>Marketing R$ <?= number_format($precosWa['MARKETING'], 2, ',', '.') ?></b> por mensagem. Só é cobrado o que a Meta aceitar; se ela informar que não entregou, o valor volta. Respostas em até 24h e <b>e-mails são gratuitos</b>.</p>
                    </section>
                    <section id="man-8">
                        <h4><span>8</span> Boas práticas (protegem seu número)</h4>
                        <ul>
                            <li>Envie só para clientes que conhecem sua empresa — denúncias de spam derrubam a qualidade do número.</li>
                            <li>Prefira <b>Utilidade</b> com informação útil e personalizada (placa, valor, prazo).</li>
                            <li>Evite disparar o mesmo marketing várias vezes por semana para as mesmas pessoas.</li>
                            <li>Coloque o nome da empresa na mensagem e responda quem retornar.</li>
                        </ul>
                        <a class="btn btn-outline btn-sm" href="https://wa.me/<?= $WHATS_SUPORTE ?>?text=Ol%C3%A1!%20Preciso%20de%20ajuda%20com%20o%20WhatsApp%20do%20CRM." target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Dúvidas? Fale com o suporte</a>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ══ Modal: primeiro acesso ao CRM ══ -->
<div class="modal-backdrop" id="crmBemVindo">
    <div class="modal-box crm-welcome">
        <div class="crm-welcome-hero"><i class="fa-solid fa-bullhorn"></i></div>
        <h2>Bem-vindo ao CRM do AutoDoc!</h2>
        <p>Aqui você envia mensagens em lote para seus clientes por <b>e-mail</b> e <b>WhatsApp</b>, usando modelos prontos e acompanhando quem recebeu.</p>
        <div class="crm-welcome-steps">
            <div><span>1</span> <p>Clique em <b>Configurações</b> e informe o e-mail que fará os envios e a <b>senha de app</b>.</p></div>
            <div><span>2</span> <p>Escolha os clientes, um modelo de mensagem e clique em <b>Enviar</b>.</p></div>
            <div><span>3</span> <p>Acompanhe o resultado na aba <b>Histórico de Envios</b>.</p></div>
        </div>
        <a class="crm-welcome-help" href="https://wa.me/<?= $WHATS_SUPORTE ?>?text=Ol%C3%A1!%20Preciso%20de%20ajuda%20para%20configurar%20o%20CRM%20do%20AutoDoc." target="_blank" rel="noopener">
            <i class="fa-brands fa-whatsapp"></i>
            <div><b>Ficou com dúvida ou não conseguiu configurar?</b><span>Fale com o suporte no WhatsApp: (51) 99539-2177</span></div>
        </a>
        <div class="crm-welcome-actions">
            <button type="button" class="btn btn-outline" onclick="fecharBemVindo(false)">Fazer depois</button>
            <button type="button" class="btn btn-accent" onclick="fecharBemVindo(true)"><i class="fa-solid fa-gear"></i> Configurar agora</button>
        </div>
    </div>
</div>

<!-- Modal de progresso do disparo -->
<div class="modal-backdrop" id="crmProgModal">
    <div class="modal-box crm-prog-box">
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-solid fa-paper-plane"></i></div>
            <div><div class="modal-title" id="crmProgTit">Enviando mensagens...</div>
                 <div class="modal-subtitle">Não feche esta página até terminar.</div></div>
        </div>
        <div class="progress crm-prog"><div class="progress-bar" id="crmProgBar" style="width:0%"></div></div>
        <div class="crm-prog-txt" id="crmProgTxt"></div>
        <div class="crm-prog-grid">
            <div class="ok"><strong id="crmProgEnv">0</strong><span>Enviados</span></div>
            <div class="err"><strong id="crmProgFal">0</strong><span>Falhas</span></div>
            <div class="warn"><strong id="crmProgInv">0</strong><span>Inválidos</span></div>
            <div class="mut"><strong id="crmProgSem">0</strong><span>Sem contato</span></div>
        </div>
        <div class="crm-prog-custo" id="crmProgCusto" style="display:none;"><i class="fa-solid fa-coins"></i> Créditos gastos: <b id="crmProgGasto">R$ 0,00</b> · saldo: <b id="crmProgSaldo">—</b></div>
        <div class="alert alert-danger crm-prog-erro" id="crmProgErro" style="display:none;"><i class="fa-solid fa-circle-xmark"></i><span></span></div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" id="crmProgParar" onclick="crmProgresso.cancelado=true;this.disabled=true;this.textContent='Pausando...';">
                <i class="fa-solid fa-pause"></i> Pausar</button>
            <button type="button" class="btn btn-accent" id="crmProgVer" onclick="crmProgresso.verLog()" style="display:none;">
                <i class="fa-solid fa-list-check"></i> Ver log do envio</button>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
/* Dados dos modelos para JS */
var modelosData = <?= json_encode(array_map(function($m) use ($modelosMeta){ $mm=$modelosMeta[(int)$m['id']]??null; if($mm && $mm['Status']==='APPROVED'){ $m['WhatsTemplate']=$mm['NomeTemplate']; $m['WhatsIdioma']=$mm['Idioma']; $m['WhatsParams']=$mm['Params']; }
    return ['id'=>(int)$m['id'],'nome'=>$m['Nome'],'sistema'=>(int)$m['ModeloSistema'],'canal'=>$m['Canal'],'assunto'=>$m['Assunto']??'','mensagem'=>$m['Mensagem'],'waTpl'=>$m['WhatsTemplate']??'','waIdioma'=>$m['WhatsIdioma']??'','waParams'=>json_decode($m['WhatsParams']??'[]',true)?:[]];
}, $modelos)) ?>;

/* ── Tabs ── */
function trocarAba(aba){
    document.querySelectorAll('.crm-pane').forEach(function(p){p.classList.remove('active');});
    document.querySelectorAll('.crm-tab').forEach(function(t){t.classList.remove('active');});
    document.getElementById('pane-'+aba).classList.add('active');
    var t=document.querySelector('.crm-tab[data-aba="'+aba+'"]'); if(t) t.classList.add('active');
    if(aba!=='historico') history.replaceState(null,'','?url=gerencial/CRM&aba='+aba);
}

/* ── Disparos ── */
var canalAtual = 'whatsapp';
/* ── Templates: envio para aprovação ── */
var metaModeloAtual=0;
function abrirEnvioMeta(id, nome){
    if(!CRM_CFG.whats){ avisoNaoConfigurado('whatsapp'); return; }
    metaModeloAtual=id;
    document.getElementById('metaModNome').textContent=nome;
    document.getElementById('metaMsg').className='crm-cfg-msg'; document.getElementById('metaMsg').textContent='';
    var box=document.getElementById('metaConv'), btn=document.getElementById('metaBtnEnviar');
    box.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Convertendo...'; btn.disabled=true;
    AdModal.open('crmMetaModal');
    var fd=new FormData(); fd.append('acao','previewModeloMeta'); fd.append('idModelo',id);
    crmPost(fd).then(function(r){
        if(!r.ok){ box.innerHTML='<div class="alert alert-danger"><i class="fa-solid fa-circle-xmark"></i><div><b>Ajuste o texto antes de enviar:</b> '+AdSearch.esc(r.erro)+'</div></div>'; return; }
        var h='<label class="form-label">Texto que vai para a Meta</label><div class="crm-wa-corpo">'+AdSearch.esc(r.corpo).replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g,'<mark>{{$1}}</mark>').replace(/\n/g,'<br>')+'</div>';
        if(r.params.length){
            h+='<div class="crm-meta-map">';
            r.params.forEach(function(p,i){ h+='<div><mark>{{'+(i+1)+'}}</mark><i class="fa-solid fa-arrow-right"></i><code>'+AdSearch.esc(p)+'</code><span>ex.: '+AdSearch.esc(r.exemplos[i])+'</span></div>'; });
            h+='</div>';
        } else h+='<div class="form-hint">Este modelo não tem variáveis: todos receberão o mesmo texto.</div>';
        box.innerHTML=h; btn.disabled=false;
    }).catch(function(e){ box.textContent='Erro: '+e.message; });
}
function enviarModeloMeta(){
    var btn=document.getElementById('metaBtnEnviar'), msg=document.getElementById('metaMsg'), txt=btn.innerHTML;
    var cat=(document.querySelector('input[name=metaCat]:checked')||{}).value;
    btn.disabled=true; btn.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Enviando...';
    var fd=new FormData(); fd.append('acao','enviarModeloMeta'); fd.append('idModelo',metaModeloAtual); fd.append('categoria',cat);
    crmPost(fd).then(function(r){
        btn.disabled=false; btn.innerHTML=txt;
        msg.className='crm-cfg-msg '+(r.ok?'ok':'err');
        msg.innerHTML='<i class="fa-solid '+(r.ok?'fa-circle-check':'fa-circle-xmark')+'"></i> '+AdSearch.esc(r.ok?('Enviado! Template "'+r.nome+'" está '+(r.status==='APPROVED'?'aprovado':'em análise pela Meta')+'. Você pode fechar; o status atualiza sozinho.'):r.erro);
        if(r.ok) setTimeout(function(){ location.href='?url=gerencial/CRM&aba=modelos'; }, 2200);
    }).catch(function(e){ btn.disabled=false; btn.innerHTML=txt; msg.className='crm-cfg-msg err'; msg.textContent=e.message; });
}
function atualizarStatusMeta(btn){
    if(btn){ btn.disabled=true; btn.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i>'; }
    var fd=new FormData(); fd.append('acao','atualizarStatusMeta');
    return crmPost(fd).then(function(r){
        if(r.ok && r.alterados>0) location.href='?url=gerencial/CRM&aba=modelos';
        else if(btn){ btn.disabled=false; btn.innerHTML='<i class="fa-solid fa-rotate"></i> Atualizar'; if(!r.ok) crmAviso('Meta', r.erro); }
    });
}
/* consulta a Meta sozinho quando há templates em análise */
document.addEventListener('DOMContentLoaded', function(){ if(<?= $metaPendentes ?> > 0 && CRM_CFG.whats) atualizarStatusMeta(null); });

/* ── Créditos ── */
var CRM_CRED = { saldo: <?= json_encode($saldoCred) ?>, precos: <?= json_encode(['MARKETING'=>$precosWa['MARKETING'],'UTILITY'=>$precosWa['UTILITY'],'AUTHENTICATION'=>$precosWa['AUTHENTICATION']]) ?>, minimo: <?= json_encode($precosWa['recargaMinima']) ?> };
function brl(v){ return 'R$ '+Number(v||0).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}); }
function precoAtual(){
    if(canalAtual!=='whatsapp') return null;
    if(!waSel.envio) return 0;
    return CRM_CRED.precos[waSel.envio.categoria] != null ? CRM_CRED.precos[waSel.envio.categoria] : CRM_CRED.precos.MARKETING;
}
function qtdComWhats(){ var q=0; document.querySelectorAll('.chk:checked').forEach(function(c){ var tr=c.closest('tr'); if(tr && tr.querySelector('.crm-ok.wa')) q++; }); return q; }
function atualizarCusto(){
    var box=document.getElementById('crmCusto'); if(!box) return;
    box.style.display = canalAtual==='whatsapp' ? '' : 'none';
    var p=precoAtual(), q=qtdComWhats();
    document.getElementById('custoUnit').textContent = p===null ? 'escolha o template' : (p===0 ? 'Grátis (24h)' : brl(p)+(waSel.envio?' · '+(waSel.envio.categoria==='UTILITY'?'utilidade':waSel.envio.categoria==='MARKETING'?'marketing':waSel.envio.categoria.toLowerCase()):''));
    var tot = p ? p*q : 0;
    document.getElementById('custoTotal').textContent = p===null ? '—' : brl(tot)+' ('+q+' msg)';
    document.getElementById('custoSaldo').textContent = brl(CRM_CRED.saldo);
    document.getElementById('custoAviso').style.display = (p && tot > CRM_CRED.saldo + 0.0001) ? 'flex' : 'none';
}
document.addEventListener('change', function(e){ if(e.target.classList && (e.target.classList.contains('chk') || e.target.id==='checkAll' || e.target.id==='waTextoLivre')) setTimeout(atualizarCusto,0); });
document.addEventListener('DOMContentLoaded', atualizarCusto);

var valorRecarga=50, pixAtual={idMov:0,timer:null};
function selValorRecarga(btn){
    document.querySelectorAll('.crm-rec-op').forEach(function(b){ b.classList.remove('active'); });
    if(btn){ btn.classList.add('active'); valorRecarga=+btn.dataset.v; document.getElementById('recOutro').value=''; }
    else { document.querySelector('.crm-rec-outro').classList.add('active');
           valorRecarga=parseFloat((document.getElementById('recOutro').value||'').replace(/[^\d,\.]/g,'').replace(/\./g,'').replace(',','.'))||0; }
    document.getElementById('recValorTxt').textContent=brl(valorRecarga);
}
function gerarRecarga(){
    if(valorRecarga < CRM_CRED.minimo){ crmAviso('Valor inválido','A recarga mínima é de '+brl(CRM_CRED.minimo)+'.'); return; }
    var fd=new FormData(); fd.append('acao','gerarRecarga'); fd.append('valor', String(valorRecarga));
    abrirPixCarregando(valorRecarga);
    crmPost(fd).then(mostrarPix).catch(function(e){ AdModal.close('crmPixModal'); crmAviso('Erro','Falha de comunicação: '+e.message); });
}
function reabrirRecarga(id){
    var fd=new FormData(); fd.append('acao','reabrirRecarga'); fd.append('idMov',id);
    abrirPixCarregando(0);
    crmPost(fd).then(mostrarPix).catch(function(e){ AdModal.close('crmPixModal'); crmAviso('Erro',e.message); });
}
function abrirPixCarregando(v){
    document.getElementById('pixValor').textContent=v?brl(v):'...';
    document.getElementById('pixQr').innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i>';
    document.getElementById('pixCopia').textContent='';
    document.getElementById('pixStatus').className='crm-pix-status';
    document.getElementById('pixStatus').innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Gerando PIX...';
    AdModal.open('crmPixModal');
}
function mostrarPix(r){
    if(!r.ok){ AdModal.close('crmPixModal'); crmAviso('Não foi possível gerar o PIX', r.erro||'Tente novamente.'); return; }
    pixAtual.idMov=r.idMov;
    document.getElementById('pixValor').textContent=brl(r.valor);
    document.getElementById('pixQr').innerHTML = r.qrCode ? '<img alt="QR Code PIX" src="data:image/png;base64,'+r.qrCode+'">' : '<span class="muted">QR Code indisponível — use o copia e cola</span>';
    document.getElementById('pixCopia').textContent=r.copiaCola||'';
    document.getElementById('pixStatus').innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Aguardando pagamento...';
    clearInterval(pixAtual.timer); pixAtual.timer=setInterval(function(){ checarPix(false); }, 5000);
}
function checarPix(manual){
    if(!pixAtual.idMov) return;
    var fd=new FormData(); fd.append('acao','verificarRecarga'); fd.append('idMov',pixAtual.idMov);
    crmPost(fd).then(function(r){
        if(!r.ok) return;
        var st=document.getElementById('pixStatus');
        if(r.status==='PAGO'){
            clearInterval(pixAtual.timer);
            st.className='crm-pix-status ok';
            st.innerHTML='<i class="fa-solid fa-circle-check"></i> Pagamento confirmado! Novo saldo: <b>'+brl(r.saldo)+'</b>';
            setTimeout(function(){ location.href='?url=gerencial/CRM&aba=creditos'; }, 2200);
        } else if(r.status==='CANCELADO'){
            clearInterval(pixAtual.timer); st.className='crm-pix-status err'; st.innerHTML='<i class="fa-solid fa-circle-xmark"></i> Cobrança cancelada ou expirada.';
        } else if(manual){
            st.innerHTML='<i class="fa-solid fa-hourglass-half"></i> Ainda não recebemos a confirmação. Pode levar alguns segundos após o pagamento.';
        }
    });
}
function fecharPix(){ clearInterval(pixAtual.timer); AdModal.close('crmPixModal'); location.href='?url=gerencial/CRM&aba=creditos'; }
function cancelarRecarga(id){
    AdConfirm.open({ variant:'danger', icon:'fa-xmark', title:'Cancelar recarga?', message:'O PIX gerado deixará de valer. Se você já pagou, NÃO cancele — aguarde a confirmação.',
        confirmText:'Cancelar recarga', cancelText:'Voltar',
        onConfirm:function(){ var fd=new FormData(); fd.append('acao','cancelarRecarga'); fd.append('idMov',id);
            crmPost(fd).then(function(r){ if(!r.ok){ crmAviso('Atenção', r.erro); return; } clearInterval(pixAtual.timer); location.href='?url=gerencial/CRM&aba=creditos'; }); } });
}

function setCanal(c){
    canalAtual=c;
    document.getElementById('iCanal').value=c;
    document.getElementById('resumoC').textContent=c==='email'?'E-mail':'WhatsApp';
    document.getElementById('campoAssunto').style.display=c==='email'?'block':'none';
    document.getElementById('previewWa').style.display=c==='whatsapp'?'block':'none';
    document.getElementById('campoWaTemplate').style.display=c==='whatsapp'?'block':'none';
    atualizarCusto();
}
function atualizar(){
    var n=document.querySelectorAll('.chk:checked').length;
    document.getElementById('numSel').textContent=n;
    document.getElementById('resumoN').textContent=n;
    if(typeof atualizarCusto==='function') atualizarCusto();
    document.getElementById('contSel').style.display=n>0?'block':'none';
    var total=document.querySelectorAll('.chk').length;
    document.getElementById('checkAll').indeterminate=n>0&&n<total;
    document.getElementById('checkAll').checked=n===total;
}
function selecionarTodos(v){
    document.querySelectorAll('.chk').forEach(function(c){c.checked=v;});
    document.getElementById('checkAll').checked=v;
    atualizar();
}
function atualizarPreview(){
    var txt=document.getElementById('txtMsg').value||'';
    var el=document.getElementById('previewTxt');
    el.innerHTML=txt
        ?txt.replace(/\{\{nome\}\}/g,'<strong>Joao Silva</strong>').replace(/\n/g,'<br>')
        :'<span class="crm-preview-empty">Sua mensagem aqui...</span>';
}
function inserirVar(v){
    var el=document.getElementById('txtMsg');
    var s=el.selectionStart,e=el.selectionEnd;
    el.value=el.value.substring(0,s)+v+el.value.substring(e);
    el.selectionStart=el.selectionEnd=s+v.length;el.focus();atualizarPreview();
}

/* ── Usar modelo (funciona de ambas as abas) ── */
function usarModeloById(id, irParaDisparo){
    if (!id) return;
    var m=modelosData.find(function(x){return x.id==id;});
    if (!m) return;
    document.getElementById('iModelo').value=m.id;
    if(m.waTpl && CRM_CFG.whats){ carregarTemplates().then(function(l){ var t=l.find(function(x){return x.nome===m.waTpl;}); if(t) aplicarTemplate('envio', t, m.waParams); }); }
    document.getElementById('modeloSelNome').value=m.nome;
    document.getElementById('txtMsg').value=m.mensagem;
    document.getElementById('txtAssunto').value=m.assunto||'';
    if(m.canal==='email'){
        document.querySelector('input[name="cUI"][value="email"]').checked=true;
        setCanal('email');
    } else {
        document.querySelector('input[name="cUI"][value="whatsapp"]').checked=true;
        setCanal('whatsapp');
    }
    atualizarPreview();
    if(irParaDisparo) trocarAba('disparos');
}
function crmAviso(titulo,msg){
    AdConfirm.open({variant:'warning',icon:'fa-triangle-exclamation',title:titulo,message:msg,cancelText:'Fechar',confirmText:'OK'});
}
function confirmar(){
    var chks=document.querySelectorAll('.chk:checked'), n=chks.length;
    if(n===0){crmAviso('Nenhum contato','Selecione ao menos um contato.');return;}
    var msg=document.getElementById('txtMsg').value.trim();
    if(!msg && !(canalAtual==='whatsapp' && waSel.envio)){crmAviso('Mensagem vazia','Digite a mensagem ou escolha um modelo.');return;}
    if(canalAtual==='email' && !CRM_CFG.email){ avisoNaoConfigurado('email'); return; }
    if(canalAtual==='whatsapp' && !CRM_CFG.whats){ avisoNaoConfigurado('whatsapp'); return; }
    var waLivre = canalAtual==='whatsapp' && !waSel.envio;
    if(canalAtual==='whatsapp' && waSel.envio && paramsEnvio().some(function(v){return !v.trim();})){ crmAviso('Variáveis do template','Preencha todas as variáveis do template.'); return; }
    var assunto=document.getElementById('txtAssunto').value.trim();
    if(canalAtual==='email' && !assunto){crmAviso('Assunto vazio','Informe o assunto do e-mail.');return;}
    var semContato=0;
    chks.forEach(function(c){ var tr=c.closest('tr'); if(tr && !tr.querySelector(canalAtual==='email'?'.crm-ok.mail':'.crm-ok.wa')) semContato++; });
    var det=[['Destinatários', String(n)],['Canal', canalAtual==='email'?'E-mail':'WhatsApp']];
    if(semContato) det.push(['Sem '+(canalAtual==='email'?'e-mail':'telefone'), semContato+' (serão registrados no log)']);
    var jaHoje=0; chks.forEach(function(c){ if((c.dataset.hoje||'').split(',').indexOf(canalAtual)>=0) jaHoje++; });
    if(jaHoje) det.push(['Já receberam hoje', jaHoje+' cliente(s) por '+(canalAtual==='email'?'e-mail':'WhatsApp')]);
    if(canalAtual==='whatsapp'){
        var pu=precoAtual(), qw=qtdComWhats(), ct=(pu||0)*qw;
        if(pu && ct > CRM_CRED.saldo + 0.0001){ semCreditoAviso(ct, CRM_CRED.saldo); return; }
        det.push(['Créditos a gastar', pu ? brl(ct)+' ('+qw+' × '+brl(pu)+')' : 'Grátis p/ quem falou com você em 24h; demais: '+brl(CRM_CRED.precos.MARKETING||0)+' pela confirmação']);
        det.push(['Saldo após o envio', brl(CRM_CRED.saldo - ct)]);
    }
    AdConfirm.open({
        variant:'accent', icon:'fa-paper-plane',
        title:'Confirmar disparo?',
        message: canalAtual==='email' ? 'Os e-mails serão enviados agora, um por cliente, e o resultado ficará no Histórico.'
               : (waSel.envio
                    ? 'Será enviado o template "'+waSel.envio.nome+'" pela API oficial da Meta. Cada mensagem é cobrada pela Meta.'
                    : 'Quem falou com você nas últimas 24h recebe na hora. Os demais recebem um pedido de confirmação e a sua mensagem é entregue automaticamente quando responderem.'),
        details:det, confirmText:'Enviar agora',
        onConfirm:function(){
            var fd=new FormData();
            fd.append('acao','criarLote'); fd.append('canal',canalAtual);
            fd.append('mensagem',msg); fd.append('assunto',assunto);
            fd.append('idModelo',document.getElementById('iModelo').value||'0');
            if(canalAtual==='whatsapp' && waSel.envio){
                fd.append('whatsTemplate',waSel.envio.nome); fd.append('whatsIdioma',waSel.envio.idioma);
                fd.append('whatsParams',JSON.stringify(paramsEnvio()));
            }
            chks.forEach(function(c){ fd.append('ids[]',c.value); });
            crmProgresso.abrir(n);
            crmPost(fd).then(function(r){
                if(!r.ok){
                    if(r.naoConfigurado){ AdModal.close('crmProgModal'); avisoNaoConfigurado(r.naoConfigurado); return; }
                    if(r.semCredito){ AdModal.close('crmProgModal'); semCreditoAviso(r.necessario, r.saldo); return; }
                    crmProgresso.erro(r.erro||'Falha ao criar o disparo.'); return;
                }
                crmProgresso.idLote=r.idLote;
                processar(r.idLote);
            }).catch(function(e){ crmProgresso.erro('Erro de comunicação: '+e.message); });
        }
    });
}
/* ── Configurações / primeiro acesso ── */
var CRM_CFG = { email: <?= $emailOk ? 'true' : 'false' ?>, whats: <?= $whatsOk ? 'true' : 'false' ?>, primeiro: <?= $crmPrimeiroAcesso ? 'true' : 'false' ?> };
function abrirConfig(aba){ cfgAba(aba||'email'); AdModal.open('crmCfgModal'); }
function cfgAba(a){
    document.querySelectorAll('.crm-cfg-tab').forEach(function(t){ t.classList.toggle('active', t.dataset.cfg===a); });
    document.querySelectorAll('.crm-cfg-pane').forEach(function(p){ p.classList.toggle('active', p.id==='cfgPane-'+a); });
}
function presetSmtp(host,porta,seg){
    document.querySelector('#cfgPane-email .crm-cfg-avancado').open = !host;
    document.getElementById('cfgHost').value=host; document.getElementById('cfgPorta').value=porta; document.getElementById('cfgSeg').value=seg;
    if(!host) document.getElementById('cfgHost').focus();
}
function salvarCfg(ev, acao){
    ev.preventDefault();
    var form=ev.target, btn=form.querySelector('button[type=submit]'), box=form.querySelector('.crm-cfg-msg');
    var fd=new FormData(form); fd.append('acao',acao);
    var txt=btn.innerHTML; btn.disabled=true; btn.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> '+(acao==='salvarConfigEmail'?'Testando conexão...':'Salvando...');
    box.className='crm-cfg-msg'; box.textContent='';
    crmPost(fd).then(function(r){
        btn.disabled=false; btn.innerHTML=txt;
        box.className='crm-cfg-msg '+(r.ok?'ok':'err');
        box.innerHTML='<i class="fa-solid '+(r.ok?'fa-circle-check':'fa-circle-xmark')+'"></i> '+AdSearch.esc(r.ok?r.msg:r.erro);
        if(r.ok){ setTimeout(function(){ location.href='?url=gerencial/CRM&aba=disparos'; }, 1600); }
    }).catch(function(e){ btn.disabled=false; btn.innerHTML=txt; box.className='crm-cfg-msg err'; box.textContent='Erro de comunicação: '+e.message; });
}
function semCreditoAviso(necessario, saldo){
    AdConfirm.open({ variant:'accent', icon:'fa-coins', title:'Créditos insuficientes',
        message:'Este disparo custa '+brl(necessario)+' e seu saldo é '+brl(saldo)+'. Recarregue via PIX para continuar.',
        cancelText:'Agora não', confirmText:'Recarregar créditos',
        onConfirm:function(){ location.href='?url=gerencial/CRM&aba=creditos'; } });
}
function avisoNaoConfigurado(canal){
    var email = canal==='email';
    AdConfirm.open({
        variant:'accent', icon: email?'fa-envelope':'fa-whatsapp',
        title: email ? 'Configure o envio de e-mail' : 'WhatsApp não configurado',
        message: email
            ? 'Antes de enviar, informe nas Configurações do CRM o e-mail que fará os envios e a senha de app. Dúvidas? Suporte no WhatsApp (51) 99539-2177.'
            : 'Para enviar por WhatsApp é preciso configurar a API oficial do WhatsApp Business. Dúvidas? Suporte no WhatsApp (51) 99539-2177.',
        cancelText:'Agora não', confirmText:'Abrir configurações',
        onConfirm:function(){ abrirConfig(email?'email':'whats'); }
    });
}
function fecharBemVindo(configurar){
    AdModal.close('crmBemVindo');
    var fd=new FormData(); fd.append('acao','boasVindasVisto'); crmPost(fd).catch(function(){});
    if(configurar) abrirConfig('email');
}
document.addEventListener('DOMContentLoaded', function(){ if(CRM_CFG.primeiro) AdModal.open('crmBemVindo'); });

/* ── WhatsApp: templates aprovados (Meta) ── */
var waTemplatesCache=null, waSel={envio:null, modelo:null};
var WA_VARS=['{{nome}}','{{primeiro_nome}}','{{empresa}}','{{placa}}','{{valor}}','{{data}}','{{documento}}'];
function carregarTemplates(){
    if(waTemplatesCache) return Promise.resolve(waTemplatesCache);
    var fd=new FormData(); fd.append('acao','listarTemplates');
    return crmPost(fd).then(function(r){
        if(!r.ok){ if(r.naoConfigurado){ avisoNaoConfigurado('whatsapp'); return []; } crmAviso('Templates do WhatsApp', r.erro||'Não foi possível listar os templates.'); return []; }
        waTemplatesCache=r.templates; return r.templates;
    });
}
function pesquisarTemplate(alvo){
    if(!CRM_CFG.whats){ avisoNaoConfigurado('whatsapp'); return; }
    AdSearch.open({
        title:'Templates aprovados', subtitle:'Modelos de mensagem aprovados no WhatsApp Manager da Meta', icon:'fa-comment-dots',
        source:function(termo){ return carregarTemplates().then(function(l){ termo=(termo||'').toLowerCase();
            return l.filter(function(t){ return !termo || (t.nome+' '+t.corpo).toLowerCase().indexOf(termo)>=0; })
                    .map(function(t){ return Object.assign({}, t, {cat:(t.categoria==='MARKETING'?'Marketing':t.categoria==='UTILITY'?'Utilidade':t.categoria), vars:t.qtdParams+' var.', av:t.suportado?'':'Não suportado'}); }); }); },
        subKey:'corpo', avatar:false,
        columns:[{key:'nome',label:'Template',main:true},{key:'idioma',label:'Idioma',width:'80px'},{key:'cat',label:'Categoria',width:'110px'},{key:'vars',label:'Variáveis',width:'90px'}],
        onSelect:function(t){
            if(!t.suportado){ crmAviso('Template não suportado','Este template tem cabeçalho com mídia/variável ou botão com variável. Use um template só com texto no corpo.'); return; }
            aplicarTemplate(alvo, t, null);
        }
    });
}
/* Sugere a variável de cada {{n}} pelo texto que vem antes ("Somos a {{1}}" = empresa que envia) */
function sugereVarTemplate(t,i){
    var c=t.corpo||'', rot=(t.nomesParams&&t.nomesParams[i-1])||String(i);
    if(/empresa|loja|despachante/i.test(rot)) return '{{empresa}}';
    if(/nome|cliente/i.test(rot)) return '{{primeiro_nome}}';
    var p=c.indexOf('{{'+rot+'}}'); var antes=p>=0?c.slice(Math.max(0,p-40),p):'';
    if(/(somos|aqui [ée]|equipe|atenciosamente|da empresa|do despachante)\s*(a|o|da|do)?\s*$/i.test(antes)) return '{{empresa}}';
    if(/(ol[áa]|oi|prezad[oa]|bom dia|boa tarde|boa noite)[,!]?\s*$/i.test(antes)) return '{{primeiro_nome}}';
    return '';
}
function aplicarTemplate(alvo, t, valores){
    waSel[alvo]=t;
    var nomeEl=document.getElementById(alvo==='envio'?'waTplNome':'waTplNomeModelo'); if(nomeEl) nomeEl.value=t.nome+' ('+t.idioma+')';
    if(alvo==='modelo'){ document.getElementById('waTplModelo').value=t.nome; document.getElementById('waIdiomaModelo').value=t.idioma; }
    var box=document.getElementById('waTplParams-'+alvo), html='';
    if(t.corpo) html+='<div class="crm-wa-corpo">'+AdSearch.esc(t.corpo).replace(/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/g,'<mark>{{$1}}</mark>').replace(/\n/g,'<br>')+'</div>';
    for(var i=1;i<=t.qtdParams;i++){
        var v=(valores&&valores[i-1]!=null)?valores[i-1]:sugereVarTemplate(t,i);
        var rot=(t.nomesParams&&t.nomesParams[i-1])||i;
        html+='<div class="crm-wa-param"><span>{{'+rot+'}}</span><input type="text" class="form-control" data-alvo="'+alvo+'" value="'+AdSearch.esc(v)+'" placeholder="Variável ou texto fixo" list="waVarsList" oninput="syncParams(\''+alvo+'\')"></div>';
    }
    if(t.qtdParams) html+='<div class="form-hint">Use variáveis do cliente ('+WA_VARS.join(', ')+') ou texto fixo.</div>';
    box.innerHTML=html; syncParams(alvo);
    if(alvo==='envio'){ document.getElementById('waTextoLivre').checked=false; toggleTextoLivre(); atualizarCusto(); }
}
function syncParams(alvo){
    if(alvo!=='modelo') return;
    var vals=[].map.call(document.querySelectorAll('#waTplParams-modelo input'),function(i){return i.value;});
    document.getElementById('waParamsModelo').value=JSON.stringify(vals);
}
function limparTemplate(alvo){
    waSel[alvo]=null; document.getElementById('waTplParams-'+alvo).innerHTML='';
    if(alvo==='envio'){ document.getElementById('waTplNome').value=''; atualizarCusto(); }
    else { ['waTplNomeModelo','waTplModelo','waIdiomaModelo'].forEach(function(id){document.getElementById(id).value='';}); document.getElementById('waParamsModelo').value='[]'; }
}
function paramsEnvio(){ return [].map.call(document.querySelectorAll('#waTplParams-envio input'),function(i){return i.value;}); }
function toggleTextoLivre(){
    var livre=document.getElementById('waTextoLivre').checked;
    document.getElementById('campoWaTemplate').classList.toggle('livre', livre);
}
function copiar(id){ navigator.clipboard.writeText(document.getElementById(id).textContent.trim()); }
/* carrega o template salvo no modelo em edição */
document.addEventListener('DOMContentLoaded', function(){
    var nm=document.getElementById('waTplModelo');
    if(nm && nm.value && CRM_CFG.whats){
        var vals=JSON.parse(document.getElementById('waParamsModelo').value||'[]');
        carregarTemplates().then(function(l){ var t=l.find(function(x){return x.nome===nm.value;}); if(t) aplicarTemplate('modelo', t, vals); });
    }
});

function crmPost(fd){
    return fetch('?url=gerencial/CRM',{method:'POST',body:fd,credentials:'same-origin'}).then(function(r){return r.json();});
}
function processar(idLote){
    var fd=new FormData(); fd.append('acao','processarLote'); fd.append('idLote',idLote);
    crmPost(fd).then(function(r){
        if(!r.ok){ crmProgresso.erro(r.erro||'Falha no envio.'); return; }
        crmProgresso.atualizar(r);
        if(r.restantes>0 && !crmProgresso.cancelado && !r.semCredito) processar(idLote); else crmProgresso.fim(r);
    }).catch(function(e){ crmProgresso.erro('Conexão interrompida ('+e.message+'). Use "Continuar envio" no Histórico.'); });
}
function retomarLote(id){ crmProgresso.abrir(0); crmProgresso.idLote=id; processar(id); }

/* ── Modal de progresso do disparo ── */
var crmProgresso={
    idLote:0, cancelado:false,
    abrir:function(n){
        this.cancelado=false;
        document.getElementById('crmProgTit').textContent='Enviando mensagens...';
        document.getElementById('crmProgBar').style.width='0%';
        document.getElementById('crmProgTxt').textContent=n?('Preparando '+n+' destinatário(s)...'):'Retomando envio...';
        ['Env','Fal','Inv','Sem'].forEach(function(k){document.getElementById('crmProg'+k).textContent='0';});
        document.getElementById('crmProgErro').style.display='none';
        document.getElementById('crmProgCusto').style.display='none';
        var bp=document.getElementById('crmProgParar'); bp.style.display=''; bp.disabled=false; bp.innerHTML='<i class="fa-solid fa-pause"></i> Pausar';
        document.getElementById('crmProgVer').style.display='none';
        AdModal.open('crmProgModal');
    },
    atualizar:function(r){
        var feitos=r.total-r.restantes, pct=r.total?Math.round(feitos*100/r.total):100;
        document.getElementById('crmProgBar').style.width=pct+'%';
        document.getElementById('crmProgTxt').textContent=feitos+' de '+r.total+' processados ('+pct+'%)';
        document.getElementById('crmProgEnv').textContent=r.enviados;
        document.getElementById('crmProgFal').textContent=r.falhas+(r.pendenteApi||0);
        document.getElementById('crmProgInv').textContent=r.invalidos;
        document.getElementById('crmProgSem').textContent=r.semContato;
        if(r.custo!=null){ document.getElementById('crmProgCusto').style.display='flex';
            document.getElementById('crmProgGasto').textContent=brl(r.custo); document.getElementById('crmProgSaldo').textContent=brl(r.saldo); CRM_CRED.saldo=r.saldo; }
    },
    fim:function(r){
        document.getElementById('crmProgTit').textContent=this.cancelado?'Envio pausado':'Disparo concluído';
        if(r && r.aguardando>0){
            document.getElementById('crmProgEnv').textContent=(r.enviados||0)+r.aguardando;
            document.getElementById('crmProgTxt').innerHTML='<i class="fa-solid fa-hourglass-half" style="color:var(--accent)"></i> '
                + r.aguardando+' cliente(s) não falavam com você há mais de 24h: enviamos um pedido de confirmação e a sua mensagem será entregue automaticamente assim que responderem.';
        }
        document.getElementById('crmProgParar').style.display='none';
        document.getElementById('crmProgVer').style.display='';
        if(r && r.semCredito) this.erro('Seus créditos acabaram durante o envio. Recarregue na aba Créditos e use "Continuar envio" no Histórico.');
    },
    erro:function(msg){
        var e=document.getElementById('crmProgErro'); e.style.display='flex'; e.querySelector('span').textContent=msg;
        document.getElementById('crmProgParar').style.display='none';
        document.getElementById('crmProgVer').style.display=this.idLote?'':'none';
    },
    verLog:function(){ location.href='?url=gerencial/CRM&aba=historico&lote='+this.idLote; }
};
/* ── Pesquisas (AdSearch) ── */
var gruposData = <?= json_encode(array_map(function($g){ return ['id'=>(int)$g['Id'],'nome'=>$g['Nome']]; }, $listaGrupos ?: [])) ?>;
function pesquisarGrupo(){
    AdSearch.open({
        title:'Pesquisar grupo', subtitle:'Filtrar contatos por grupo', icon:'fa-layer-group',
        items:gruposData, columns:[{key:'nome',label:'Grupo',main:true}],
        onSelect:function(g){
            document.getElementById('grupoFiltro').value=g.id;
            document.getElementById('grupoFiltroNome').value=g.nome;
        }
    });
}
function limparGrupo(){
    document.getElementById('grupoFiltro').value='0';
    document.getElementById('grupoFiltroNome').value='';
}
function pesquisarModelo(){
    AdSearch.open({
        title:'Usar modelo', subtitle:'Escolha um modelo de mensagem', icon:'fa-rectangle-list',
        items:modelosData.map(function(m){ return {id:m.id,nome:m.nome,canal:(m.canal||'').toUpperCase(),origem:m.sistema?'Sistema':'Meu modelo'}; }),
        searchKeys:['nome','canal','origem'],
        columns:[{key:'nome',label:'Modelo',main:true},{key:'canal',label:'Canal'},{key:'origem',label:'Origem'}],
        onSelect:function(m){ usarModeloById(m.id); }
    });
}
function confirmarExclusaoModelo(form, nome){
    if(form.dataset.ok==='1') return true;
    AdConfirm.open({
        title:'Remover modelo?', message:'Esta ação não poderá ser desfeita.',
        details:[['Modelo', nome]], confirmText:'Remover',
        onConfirm:function(){ form.dataset.ok='1'; form.submit(); }
    });
    return false;
}

/* ── Modelos form ── */
function toggleAssunto(canal){ /* assunto sempre visível: usado quando o modelo for enviado por e-mail */ }
function inserirVarForm(v){
    var el=document.getElementById('txtMsgForm');
    var s=el.selectionStart,e=el.selectionEnd;
    el.value=el.value.substring(0,s)+v+el.value.substring(e);
    el.selectionStart=el.selectionEnd=s+v.length;el.focus();
}

/* Link direto para as configurações (ex.: vindo do pedido): CRM?config=whats|email */
(function(){ var c=new URLSearchParams(location.search).get('config'); if(c==='whats'||c==='email'){ window.addEventListener('load',function(){ abrirConfig(c); }); } })();
</script>
</body>
</html>
