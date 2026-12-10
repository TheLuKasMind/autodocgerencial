<?php
require_once  __DIR__ .'/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';

$GLOBALS['EMAIL_SMTP'] = [
    'link_sistema' => 'autodocoficial.com',
    'host' => 'smtp.gmail.com',
    'porta' => 587,
    'usuario' => 'autodocva@gmail.com',
    'senha_app' => 'xxkr rfrx cqjz mtgu',
    'remetente_nome' => 'Autodoc Gerencial'
];

/* Chave para criptografar senhas/tokens salvos por empresa (config_empresa).
   NÃO ALTERE depois de em uso: as senhas já salvas deixariam de ser lidas. */
$GLOBALS['APP_CHAVE_CRIPTO'] = 'dacfda2ea78e57d766fd9c2aa948260be2f70b89a3d419c4d70b192237d23298';

/* Token de verificação do Webhook do WhatsApp (colocar o MESMO valor no painel da Meta) */
$GLOBALS['WHATS_WEBHOOK_TOKEN'] = 'autodoc_wh_d4db0c3d81ff08c7d4c7cd50';

/* Token do Webhook do Asaas (colocar o MESMO valor no campo "Token de autenticação" do webhook no painel do Asaas) */
$GLOBALS['ASAAS_WEBHOOK_TOKEN'] = 'autodoc_asaas_b91a0878b0f809f839a9baf0';

$config = ExSqlNET("
    SELECT *
    FROM config
    LIMIT 1
");
$asaasChave = $config[0]['AsaasApiKey'] ?? '';

$GLOBALS['global'] = [
    'limite_usuarios' => '1',  
    'valor_usuario_adicional' => '16.90',  
    'asaas_chave' => $asaasChave
];