<?php 
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

include 'base/baseFuncoes.php'; 
require_once 'base/connection.php'; 
require_once 'base/ambiente.php';
require_once 'base/globals.php';
$config = $GLOBALS['global'];


ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$modoCadastro = isset($_GET['cadastro']);

$erro = '';
$sucesso = '';

$retornoContrato = ExSqlNet("SELECT ContratoSistema FROM config");
$retornoContrato = $retornoContrato[0];
$contratoLicenciamento = <<<HTML
{$retornoContrato['ContratoSistema']}
HTML;

/* ================= PLANOS ================= */

$sqlPlanos = "
    SELECT id, Nome, Valor, Periodo
    FROM planos
    WHERE Status = 1
    ORDER BY Valor ASC
";

$listaPlanos = ExSqlNET($sqlPlanos);

$planoVencido = false;
$empresa = [];
/* ================= LOGIN ================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$modoCadastro) {

    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    if ($email === '' || $senha === '') {
        $erro = 'Preencha todos os campos.';

    } else {
        if ($EM_MANUTENCAO == 1) {
            $erro = "⚠ Sistema temporariamente em manutenção. Tente novamente mais tarde.";
        } else {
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
            WHERE u.email = ?
              AND u.inativo = 0
            LIMIT 1
        ";

        $usuarios = ExSqlNET($sql, null, [$email]);

        if (empty($usuarios)) {
            $erro = 'E-mail ou senha inválidos.';
        } else {

            $usuario = $usuarios[0];

            if (!password_verify($senha, $usuario['senha'])) {
                $erro = 'E-mail ou senha inválidos.';
            } else {

                /* ===== VERIFICA STATUS ===== */

                if ($usuario['Status'] != 'ATIVA') { 
                    $erro = "Cadastro da empresa ainda não aprovado.";
                } else {

                    /* ===== VERIFICA VALIDADE ===== */

                    $dataHoje = date('Y-m-d');

                    // if (!empty($usuario['ValidadePlano']) &&
                    //     $usuario['ValidadePlano'] != '0000-00-00' &&
                    //     strtotime($usuario['ValidadePlano']) < strtotime($dataHoje)) {

                    //     $erro = "Plano contratado está VENCIDO. Entre em contato com o suporte.";

                    // } else {
                    $planoVencido = false;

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
                            empresa.LimiteUsuarios,
                            empresa.id_Asaas
                        FROM empresa
                        LEFT JOIN planos on planos.id = empresa.Plano
                        WHERE empresa.id = ?
                    ";
                    
                    $resultado = ExSqlNET($sqlEmpresa, null, [$usuario['idEmpresa']])[0] ?? null;
                    $empresa = $resultado;

                    if (!empty($usuario['ValidadePlano']) &&
                        $usuario['ValidadePlano'] != '0000-00-00' &&
                        strtotime($usuario['ValidadePlano']) < strtotime($dataHoje)) {

                        $planoVencido = true;
                        $erro = "Seu plano está vencido. Realize o pagamento via PIX para reativar seu acesso.";

                        if (!empty($usuario['idEmpresa'])) {
                            $_SESSION['idEmpresa'] = $usuario['idEmpresa'];
                        }
                        // Admin: renovação da empresa vencida sai por R$ 5,00 (ajaxGerarPagamentoPlano)
                        if ((int)$usuario['AdminGeral'] === 1) {
                            $_SESSION['renovacaoAdmin'] = (int)$usuario['idEmpresa'];
                        } else {
                            unset($_SESSION['renovacaoAdmin']);
                        }
 
                    } else {

                        /* ===== LOGIN OK ===== */
                        unset($_SESSION['renovacaoAdmin']);

                        $_SESSION['usuario_id']   = $usuario['id'];
                        $_SESSION['usuario_nome'] = $usuario['nome'];
                        $_SESSION['usuario_tipo'] = $usuario['tipo'];
                        // $_SESSION['AdminGeral'] = $usuario['AdminGeral'];
                        $_SESSION['AdminGeral'] = $usuario['AdminGeral'];

                        if ($usuario['AdminGeral'] == 1 && !empty($_POST['empresa_admin'])) {

                            $empresaAdmin = (int)$_POST['empresa_admin'];

                            $empresaExiste = ExSqlNET(
                                "SELECT id FROM empresa WHERE id = ? LIMIT 1",
                                null,
                                [$empresaAdmin]
                            );

                            if (!empty($empresaExiste)) {
                                $_SESSION['idEmpresa'] = $empresaAdmin;
                            } else {
                                $_SESSION['idEmpresa'] = $usuario['idEmpresa'];
                            }

                        } else {
                            $_SESSION['idEmpresa'] = $usuario['idEmpresa'];
                        }

                        // $_SESSION['idEmpresa'] = $usuario['idEmpresa'];
                        
                        $_SESSION['usuario_cargo'] = $usuario['Cargo'];
                        
                        $_SESSION['usuario_config_NaoVerDadosFinanceiro'] = $usuario['NaoVerDadosFinanceiro'];
                        
                        if ($usuario['EmpresaEmail'] == $usuario['UserEmail']){
                            $_SESSION['UserAdmin'] = 1;
                        }else{
                            $_SESSION['UserAdmin'] = 0;
                        }
                        
                        $_SESSION['empresa_limiteUsuarios'] = $usuario['LimiteUsuarios'];
                        $_SESSION['id_Asaas'] = $empresa['id_Asaas'];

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

                        if ($usuario['AdminGeral'] == 1 && empty($_POST['empresa_admin'])) {
                            $erro = "Informe o ID da empresa que deseja acessar.";
                        }
                        
                        header("Location: Home");
                        exit;
                    }
                }
            }
        }
        }
    }
}


/* ================= CADASTRO ================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $modoCadastro) {

    global $dbGeralNET;

    $empresaNome = trim($_POST['empresaNome'] ?? '');
    $documento   = trim($_POST['documento'] ?? '');
    $telefone    = trim($_POST['telefone'] ?? '');

    // Padroniza CNPJ/CPF e telefone (mesmo formato dos cadastros existentes)
    $docDig = preg_replace('/\D/', '', $documento);
    if (strlen($docDig) === 11)      $documento = preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $docDig);
    elseif (strlen($docDig) === 14)  $documento = preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $docDig);
    $telDig = preg_replace('/\D/', '', $telefone);
    if (strlen($telDig) === 11)      $telefone = preg_replace('/(\d{2})(\d{5})(\d{4})/', '($1) $2-$3', $telDig);
    elseif (strlen($telDig) === 10)  $telefone = preg_replace('/(\d{2})(\d{4})(\d{4})/', '($1) $2-$3', $telDig);
    $emailEmp    = trim($_POST['emailEmpresa'] ?? '');
    $plano       = $_POST['plano'] ?? null;

    $nomeUser  = trim($_POST['nome'] ?? '');
    $emailUser = trim($_POST['email'] ?? '');
    $senhaUser = $_POST['senha'] ?? '';

    $ufEmpresa = trim($_POST['ufNome'] ?? '');
    $cidadeEmpresa = trim($_POST['cidadeNome'] ?? '');

    $id_Asaas = trim($_POST['id_Asaas'] ?? '');
    $cupomCodigo = cupomNormaliza($_POST['cupom'] ?? '');
    $cobrancaCadastro = null;
    if ($cupomCodigo !== '') {
        $rc = cupomValida($cupomCodigo);
        if (!$rc['ok']) $erro = $rc['mensagem'];
    } else {
        // Sem cupom: só cadastra com PIX pago e confirmado no Asaas
        $pix = $_SESSION['cadastroPix'] ?? null;
        if (empty($pix['idCobranca'])) {
            $erro = 'Pagamento não encontrado. Gere o PIX e conclua o pagamento para cadastrar.';
        } elseif ($DEBUG_LOCAL != 1) {
            $rp = Asaas_PagamentoStatus($pix['idCobranca']);
            $pg = $rp['body'] ?? [];
            if (!in_array($pg['status'] ?? '', ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true)) {
                $erro = 'O pagamento ainda não foi confirmado. Aguarde a confirmação do PIX.';
            } elseif (round((float)($pg['value'] ?? 0), 2) < $pix['valor'] || (!empty($pix['customer']) && ($pg['customer'] ?? '') !== $pix['customer'])) {
                $erro = 'Pagamento não confere com o plano escolhido. Contate o suporte.';
            }
        }
        if ($erro === '') pagamentoPlanoCriaTabela();
        if ($erro === '' && !empty(ExSqlNET("SELECT id FROM empresa_pagamento_plano WHERE idCobranca = ? LIMIT 1", null, [$pix['idCobranca']]))) {
            $erro = 'Este pagamento já foi usado em um cadastro.';
        }
        if ($erro === '') {
            $cobrancaCadastro = $pix;
            // plano, usuários e cliente Asaas valem o que foi PAGO, não o que veio no formulário
            $plano = $cobrancaCadastro['idPlano'];
            $_POST['totalUsuarios'] = $cobrancaCadastro['totalUsuarios'];
            if (!empty($cobrancaCadastro['customer'])) $id_Asaas = $cobrancaCadastro['customer'];
        }
    }

    $documentoVerificar = preg_replace('/\D/', '', $_POST['documento'] ?? '');
    if (!empty($documentoVerificar)) {

$sqlVerifica = "SELECT id FROM empresa WHERE REPLACE(REPLACE(REPLACE(REPLACE(documento,'.',''),'-',''),'/',''),' ','') = ? LIMIT 1";
        $existe = ExSqlNET($sqlVerifica, null, [$documentoVerificar]);

        if (!empty($existe)) {
            $erro = "Já existe uma empresa cadastrada com este CNPJ/CPF.";
        }
    }

    $emailVerificar = trim($_POST['emailEmpresa'] ?? '');
    if (!empty($emailVerificar)) {

        $sqlVerificaEmail = "SELECT id FROM empresa WHERE email = ? LIMIT 1";
        $existeEmail = ExSqlNET($sqlVerificaEmail, null, [$emailVerificar]);

        if (!empty($existeEmail)) {
            $erro = "Já existe uma empresa cadastrada com este e-mail.";
        }
    }

    if ($empresaNome == '' || $nomeUser == '' || $emailUser == '' || $senhaUser == '') {
        $erro = 'Preencha todos os campos obrigatórios.';
    } else {

        // Verifica documento duplicado
        if (!empty($documento)) {

$sqlVerifica = "SELECT id FROM empresa WHERE REPLACE(REPLACE(REPLACE(REPLACE(documento,'.',''),'-',''),'/',''),' ','') = ? LIMIT 1";
            $existe = ExSqlNET($sqlVerifica, null, [$documentoVerificar]);

            if (!empty($existe)) {
                $erro = "Já existe uma empresa cadastrada com este CNPJ/CPF.";
            }
        }

        // Só continua se não tiver erro
        if ($erro == '') {

            $senhaHash = password_hash($senhaUser, PASSWORD_DEFAULT);
            if ($cupomCodigo !== '') cupomCriaTabelas(); // DDL fora da transação
            else pagamentoPlanoCriaTabela();

            try {

                $dbGeralNET->beginTransaction();

                $validade = date('Y-m-d', strtotime('+1 month'));
                $cupomUsado = null;
                if ($cupomCodigo !== '') {
                    // revalida travando a linha (evita estourar o limite de usos com cadastros simultâneos)
                    $rc = cupomValida($cupomCodigo, true);
                    if (!$rc['ok']) throw new Exception($rc['mensagem']);
                    $cupomUsado = $rc['cupom'];
                    $validade = date('Y-m-d', strtotime('+' . (int)$cupomUsado['Dias'] . ' days'));
                }
                // $totalUsuariosEmpresa =  max(1, (int)($_POST['totalUsuarios'] ?? 1));
                $totalUsuariosEmpresa =  (int) $_POST['totalUsuarios'] ?? $config['limite_usuarios'];

                // INSERE EMPRESA
                $stmt = $dbGeralNET->prepare("
                    INSERT INTO empresa
                    (nome, documento, telefone, email, plano, status, limiteUsuarios, UF, Cidade, id_Asaas, ValidadePlano)
                    VALUES (?, ?, ?, ?, ?, 'ATIVA', ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $empresaNome,
                    $documento,
                    $telefone,
                    $emailEmp,
                    $plano,
                    $totalUsuariosEmpresa,
                    $ufEmpresa,
                    $cidadeEmpresa,
                    $id_Asaas,
                    $validade
                ]);

                $idEmpresa = $dbGeralNET->lastInsertId();

                if ($cobrancaCadastro) {
                    // marca a cobrança como usada (UNIQUE: não serve para outro cadastro nem para renovar)
                    $dbGeralNET->prepare("INSERT INTO empresa_pagamento_plano (idEmpresa, idCobranca, ValidadeAnterior, ValidadeNova, DataCad) VALUES (?, ?, NULL, ?, NOW())")
                        ->execute([$idEmpresa, $cobrancaCadastro['idCobranca'], $validade]);
                }
                if ($cupomUsado) {
                    $dbGeralNET->prepare("UPDATE cupom SET Usos = Usos + 1 WHERE id = ?")->execute([$cupomUsado['id']]);
                    $dbGeralNET->prepare("INSERT INTO cupom_uso (idCupom, idEmpresa, Codigo, Dias, DataUso) VALUES (?, ?, ?, ?, NOW())")
                        ->execute([$cupomUsado['id'], $idEmpresa, $cupomUsado['Codigo'], (int)$cupomUsado['Dias']]);
                }

                // INSERE USUÁRIO ADMIN
                $stmt = $dbGeralNET->prepare("
                    INSERT INTO user 
                    (nome, email, senha, tipo, idEmpresa, inativo)
                    VALUES (?, ?, ?, 2, ?, 0)
                ");

                $stmt->execute([
                    $nomeUser,
                    $emailUser,
                    $senhaHash,
                    $idEmpresa
                ]);

                $dbGeralNET->commit();
                unset($_SESSION['cadastroPix']);

                enviaEmailBoasVindas($emailUser);
                
                $_SESSION['usuario_id'] = $dbGeralNET->lastInsertId();
                $_SESSION['usuario_nome'] = $nomeUser;
                $_SESSION['usuario_tipo'] = 2;
                $_SESSION['idEmpresa'] = $idEmpresa;
                $_SESSION['UserAdmin'] = 1;
                $_SESSION['AdminGeral'] = 0;

                header("Location: Home");
                exit;

                // header("Location: Login?sucesso=1");
                // exit;

            } catch (Exception $e) {

                if ($dbGeralNET->inTransaction()) $dbGeralNET->rollBack();
                $erro = ($cupomCodigo !== '' && strpos($e->getMessage(), 'Cupom') === 0)
                    ? $e->getMessage()
                    : "Erro ao cadastrar, contato o adminstrador. Erro:" . $e;
            }
        }
    }
}


if (isset($_GET['sucesso'])) {
    $sucesso = "Cadastro realizado com sucesso! Sua solicitação será analisada e você receberá um e-mail quando for aprovado.";
}

$valorUsuarioAdicional = $config['valor_usuario_adicional'];

?>
<?php
/* ── Cache-busting ── */
/* Login: força o navegador a baixar CSS/imagens novos a cada abertura */
$_dsv = time();
header('Cache-Control: no-cache, must-revalidate');
header('Pragma: no-cache');
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Autodoc Gerencial — Login</title>
    <link rel="icon" type="image/png" href="img/favicon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,300..900;1,14..32,300..900&display=swap" rel="stylesheet">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="/gerencial/css/design-system.css?v=<?= $_dsv ?>">
    <script>(function(){var t=localStorage.getItem('theme');if(t)document.documentElement.setAttribute('data-theme',t);})();</script>
<style>
/* ── Layout Login ── */
html,body{min-height:100vh;}
.login-wrap{
    min-height:100vh;
    display:grid;
    grid-template-columns:1fr 1fr;
}
.login-left{
    display:flex;
    flex-direction:column;
    justify-content:center;
    align-items:center;
    padding:60px 40px;
    background:var(--surface);
    border-right:1px solid var(--border);
}
.login-right{
    background:linear-gradient(145deg, var(--accent) 0%, var(--accent-dark) 55%, #7c2d12 100%);
    display:flex;
    flex-direction:column;
    justify-content:center;
    align-items:center;
    padding:60px 40px;
    color:#fff;
    position:relative;
    overflow:hidden;
}
.login-right::before{
    content:'';position:absolute;top:-80px;right:-80px;
    width:320px;height:320px;border-radius:50%;
    background:rgba(255,255,255,.07);pointer-events:none;
}
.login-right::after{
    content:'';position:absolute;bottom:-60px;left:-60px;
    width:220px;height:220px;border-radius:50%;
    background:rgba(255,255,255,.05);pointer-events:none;
}
.login-box{width:100%;max-width:400px;}
.login-logo{max-width:160px;height:80px;object-fit:contain;border-radius:12px;background:var(--surface);padding:8px;margin-bottom:32px;display:block;}
.login-title{font-size:26px;font-weight:800;color:var(--text);margin-bottom:6px;letter-spacing:-.5px;}
.login-sub{font-size:14px;color:var(--text-muted);margin-bottom:32px;}
.form-label-login{display:block;font-size:12px;font-weight:600;color:var(--text-muted);margin-bottom:6px;text-transform:uppercase;letter-spacing:.04em;}
.input-icon{position:relative;}
.input-icon i{position:absolute;left:13px;top:50%;transform:translateY(-50%);color:var(--text-subtle);font-size:14px;}
.input-icon .form-control{padding-left:38px;}
.input-icon .toggle-pw{left:auto;right:13px;cursor:pointer;font-size:13px;}
.btn-login{
    width:100%;height:46px;margin-top:4px;
    background:var(--accent);color:#fff;border:none;
    border-radius:var(--radius);font-size:15px;font-weight:700;
    cursor:pointer;transition:background .18s,transform .12s;
    display:flex;align-items:center;justify-content:center;gap:8px;
}
.btn-login:hover{background:var(--accent-dark);transform:translateY(-1px);}
.btn-login:active{transform:scale(.98);}
.link-login{font-size:13px;color:var(--accent);text-decoration:none;font-weight:600;}
.link-login:hover{text-decoration:underline;}
.divider-or{display:flex;align-items:center;gap:12px;margin:20px 0;color:var(--text-subtle);font-size:12px;}
.divider-or::before,.divider-or::after{content:'';flex:1;height:1px;background:var(--border);}
/* Feature list no painel direito */
.login-feat-title{font-size:28px;font-weight:800;line-height:1.2;margin-bottom:16px;position:relative;z-index:1;}
.login-feat-sub{font-size:15px;opacity:.85;margin-bottom:36px;position:relative;z-index:1;}
.login-feat-list{list-style:none;position:relative;z-index:1;}
.login-feat-list li{display:flex;align-items:center;gap:12px;padding:10px 0;font-size:14px;border-bottom:1px solid rgba(255,255,255,.12);}
.login-feat-list li:last-child{border-bottom:0;}
.login-feat-list i{width:20px;text-align:center;font-size:16px;opacity:.9;}
/* Tabs login/cadastro */
.login-tabs{display:flex;border-radius:var(--radius);background:var(--surface-2);padding:3px;margin-bottom:28px;}
.login-tab{flex:1;height:36px;border:none;border-radius:calc(var(--radius) - 2px);background:transparent;font-size:13px;font-weight:600;color:var(--text-muted);cursor:pointer;transition:.15s;}
.login-tab.active{background:var(--accent);color:#fff;}
/* Planos card seleção */
.plano-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:12px 0;}
.plano-card{
    padding:12px 14px;border:2px solid var(--border);border-radius:var(--radius);
    cursor:pointer;transition:border-color .15s,background .15s;text-align:center;
}
.plano-card:hover{border-color:var(--accent);}
.plano-card.selected{border-color:var(--accent);background:var(--accent-soft);}
.plano-card input{display:none;}
.plano-nome{font-size:13px;font-weight:700;color:var(--text);}
.plano-valor{font-size:18px;font-weight:800;color:var(--accent);}
.plano-periodo{font-size:11px;color:var(--text-muted);}
/* QR Code modal */
/* ── Slider de prints (painel direito) ── */
.lr-inner{width:100%;max-width:620px;position:relative;z-index:1;}
.login-right .login-feat-title{font-size:30px;letter-spacing:-.5px;}
.login-right .login-feat-sub{margin-bottom:26px;}
.lr-frame{border-radius:14px;overflow:hidden;background:#fff;box-shadow:0 30px 60px -12px rgba(67,20,7,.55),0 0 0 1px rgba(255,255,255,.25);transform:perspective(1600px) rotateY(-4deg) rotateX(2deg);transition:transform .6s ease;}
.lr-slider:hover .lr-frame{transform:perspective(1600px) rotateY(0) rotateX(0);}
.lr-frame-bar{height:30px;background:#f3f4f6;display:flex;align-items:center;gap:6px;padding:0 12px;border-bottom:1px solid #e5e7eb;}
.lr-frame-bar>span{width:10px;height:10px;border-radius:50%;background:#fca5a5;}
.lr-frame-bar>span:nth-child(2){background:#fcd34d;}.lr-frame-bar>span:nth-child(3){background:#86efac;}
.lr-url{margin-left:12px;flex:1;max-width:280px;height:18px;border-radius:6px;background:#fff;border:1px solid #e5e7eb;color:#6b7280;font-size:10px;display:flex;align-items:center;gap:6px;padding:0 8px;}
.lr-url i{font-size:9px;color:#16a34a;}
.lr-shots{position:relative;aspect-ratio:16/10;background:#eceff4;overflow:hidden;}
.lr-shot{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:top left;opacity:0;transform:scale(1.04);transition:opacity .8s ease,transform 6s ease;}
.lr-shot.active{opacity:1;transform:scale(1);}
.lr-captions{position:relative;min-height:64px;margin-top:22px;}
.lr-caption{position:absolute;inset:0;display:flex;gap:14px;align-items:center;opacity:0;transform:translateY(8px);transition:opacity .5s ease,transform .5s ease;pointer-events:none;}
.lr-caption.active{opacity:1;transform:none;}
.lr-cap-icon{width:44px;height:44px;flex-shrink:0;border-radius:12px;background:rgba(255,255,255,.16);border:1px solid rgba(255,255,255,.25);display:flex;align-items:center;justify-content:center;font-size:18px;}
.lr-cap-title{font-size:16px;font-weight:700;}
.lr-cap-text{font-size:13.5px;opacity:.85;margin-top:2px;}
.lr-nav{display:flex;align-items:center;gap:12px;margin-top:18px;}
.lr-arrow{width:34px;height:34px;border-radius:50%;border:1px solid rgba(255,255,255,.3);background:rgba(255,255,255,.1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;transition:background .15s;}
.lr-arrow:hover{background:rgba(255,255,255,.25);}
.lr-dots{display:flex;gap:6px;flex:1;}
.lr-dot{flex:1;height:4px;border:0;padding:0;border-radius:4px;background:rgba(255,255,255,.25);overflow:hidden;cursor:pointer;}
.lr-dot span{display:block;height:100%;width:0;background:#fff;border-radius:4px;}
.lr-dot.done span{width:100%;}
.lr-dot.active span{animation:lrProg var(--lr-dur,5.5s) linear forwards;}
.lr-slider.paused .lr-dot.active span{animation-play-state:paused;}
@keyframes lrProg{from{width:0}to{width:100%}}
.lr-foot{display:flex;gap:18px;flex-wrap:wrap;margin-top:26px;padding-top:18px;border-top:1px solid rgba(255,255,255,.18);font-size:12.5px;opacity:.85;}
.lr-foot i{margin-right:6px;}
@media(max-width:1100px){.login-right .login-feat-title{font-size:24px;}.lr-frame{transform:none;}}
@media(prefers-reduced-motion:reduce){.lr-shot,.lr-caption,.lr-frame{transition:none;}.lr-dot.active span{animation:none;width:100%;}}
/* ── Rodapé da página (largura total) ── */
.login-footer{background:#1c1917;color:#e7e5e4;border-top:4px solid var(--accent);}
.lf-inner{max-width:1200px;margin:0 auto;padding:28px 40px;display:flex;gap:28px;align-items:center;justify-content:space-between;flex-wrap:wrap;}
.lf-brand{display:flex;gap:14px;align-items:center;max-width:460px;}
.lf-logo{width:52px;height:52px;object-fit:contain;border-radius:12px;background:#fff;padding:5px;flex-shrink:0;}
.lf-name{font-size:16px;font-weight:800;color:#fff;}
.lf-text{font-size:12.5px;color:#a8a29e;margin-top:3px;line-height:1.5;}
.lf-contacts{display:flex;gap:10px;flex-wrap:wrap;}
.lf-btn{display:flex;align-items:center;gap:10px;padding:9px 16px 9px 12px;border-radius:12px;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#fff;text-decoration:none;font-size:13px;font-weight:600;transition:background .15s,border-color .15s,transform .15s;}
.lf-btn:hover{background:rgba(249,115,22,.15);border-color:var(--accent);transform:translateY(-1px);}
.lf-btn i{width:34px;height:34px;border-radius:9px;background:var(--accent);display:flex;align-items:center;justify-content:center;font-size:16px;}
.lf-btn.lf-wa i{background:#22c55e;}
.lf-btn small{display:block;font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:#a8a29e;}
.lf-bottom{border-top:1px solid rgba(255,255,255,.08);text-align:center;padding:12px 20px;font-size:12px;color:#78716c;}
.lf-float-wa{position:fixed;right:22px;bottom:22px;z-index:50;width:56px;height:56px;border-radius:50%;background:#22c55e;color:#fff;display:flex;align-items:center;justify-content:center;font-size:28px;box-shadow:0 10px 24px rgba(34,197,94,.45);transition:transform .15s;}
.lf-float-wa:hover{transform:scale(1.08);}
@media(max-width:768px){.lf-inner{padding:24px 20px;}.lf-contacts{width:100%;}.lf-btn{flex:1 1 100%;}}
@media(max-width:768px){
    .login-wrap{grid-template-columns:1fr;}
    .login-right{display:none;}
    .login-left{padding:40px 20px;}
}
</style>
</head>
<body>

<div class="login-wrap">

    <!-- ══ Painel esquerdo: formulário ══ -->
    <div class="login-left">
        <div class="login-box">

            <img src="img/logoo.png?v=<?= $_dsv ?>" class="login-logo" alt="AutoDoc Gerencial">

            <?php if ($erro): ?>
            <div class="alert alert-danger mb-4">
                <i class="fa-solid fa-circle-xmark"></i> <?= htmlspecialchars($erro) ?>
            </div>
            <?php endif; ?>
            <?php if ($sucesso): ?>
            <div class="alert alert-success mb-4">
                <i class="fa-solid fa-circle-check"></i> <?= htmlspecialchars($sucesso) ?>
            </div>
            <?php endif; ?>

            <!-- Tabs login / cadastro -->
            <div class="login-tabs">
                <button type="button" class="login-tab <?= !$modoCadastro ? 'active' : '' ?>"
                        onclick="trocarAba(false)">
                    <i class="fa-solid fa-right-to-bracket"></i> Entrar
                </button>
                <button type="button" class="login-tab <?= $modoCadastro ? 'active' : '' ?>"
                        onclick="trocarAba(true)">
                    <i class="fa-solid fa-building"></i> Cadastrar empresa
                </button>
            </div>

            <!-- ══ FORMULÁRIO LOGIN ══ -->
            <div id="painel-login" <?= $modoCadastro ? 'style="display:none"' : '' ?>>
                <div class="login-title">Bem-vindo de volta!</div>
                <div class="login-sub">Acesse seu painel gerencial</div>

                <form method="POST" action="?">
                    <div class="form-group">
                        <label class="form-label-login">E-mail</label>
                        <div class="input-icon">
                            <i class="fa-regular fa-envelope"></i>
                            <input type="email" name="email" class="form-control"
                                   placeholder="seuemail@empresa.com"
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                   autocomplete="email" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label-login">Senha</label>
                        <div class="input-icon">
                            <i class="fa-solid fa-lock"></i>
                            <input type="password" name="senha" id="senhaLogin" class="form-control"
                                   placeholder="••••••••" autocomplete="current-password" required>
                            <i class="fa-regular fa-eye toggle-pw" onclick="toggleSenha('senhaLogin',this)"></i>
                        </div>
                    </div>

                    <div style="text-align:right;margin-bottom:20px;">
                        <a href="#" class="link-login" onclick="abrirRecuperar(event)">Esqueceu a senha?</a>
                    </div>

                    <button type="submit" class="btn-login">
                        <i class="fa-solid fa-right-to-bracket"></i> Entrar no sistema
                    </button>
                </form>

                <div class="divider-or">ou</div>

                <div style="text-align:center;font-size:13px;color:var(--text-muted);">
                    Ainda não tem conta?
                    <a href="#" class="link-login" onclick="trocarAba(true)">Cadastre sua empresa</a>
                </div>
            </div><!-- /painel-login -->

            <!-- ══ FORMULÁRIO CADASTRO ══ -->
            <div id="painel-cadastro" <?= !$modoCadastro ? 'style="display:none"' : '' ?>>
                <div class="login-title">Cadastrar empresa</div>
                <div class="login-sub">Preencha os dados para criar sua conta</div>

                <form method="POST" action="?cadastro" id="formCadastro">

                    <div class="form-group">
                        <label class="form-label-login">Nome da empresa *</label>
                        <div class="input-icon">
                            <i class="fa-solid fa-building"></i>
                            <input type="text" name="empresaNome" class="form-control"
                                   placeholder="Despachante Silva Ltda"
                                   value="<?= htmlspecialchars($_POST['empresaNome'] ?? '') ?>" required>
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                        <div class="form-group">
                            <label class="form-label-login">CNPJ / CPF</label>
                            <input type="text" name="documento" id="cadDocumento" class="form-control"
                                   inputmode="numeric" maxlength="18" autocomplete="off"
                                   placeholder="00.000.000/0001-00"
                                   value="<?= htmlspecialchars($_POST['documento'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label-login">Telefone</label>
                            <input type="text" name="telefone" id="cadTelefone" class="form-control"
                                   inputmode="tel" maxlength="15" autocomplete="tel"
                                   placeholder="(51) 99999-9999"
                                   value="<?= htmlspecialchars($_POST['telefone'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label-login">E-mail da empresa *</label>
                        <div class="input-icon">
                            <i class="fa-regular fa-envelope"></i>
                            <input type="email" name="emailEmpresa" class="form-control"
                                   placeholder="contato@empresa.com"
                                   value="<?= htmlspecialchars($_POST['emailEmpresa'] ?? '') ?>" required>
                        </div>
                    </div>

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                        <div class="form-group">
                            <label class="form-label-login">UF</label>
                            <input type="text" name="ufNome" class="form-control" maxlength="2"
                                   style="text-transform:uppercase;" oninput="this.value=this.value.toUpperCase().replace(/[^A-Z]/g,'')"
                                   placeholder="RS"
                                   value="<?= htmlspecialchars($_POST['ufNome'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label-login">Cidade</label>
                            <input type="text" name="cidadeNome" class="form-control"
                                   placeholder="Venâncio Aires"
                                   value="<?= htmlspecialchars($_POST['cidadeNome'] ?? '') ?>">
                        </div>
                    </div>

                    <hr class="divider">

                    <div class="form-group">
                        <label class="form-label-login">Seu nome (responsável) *</label>
                        <div class="input-icon">
                            <i class="fa-solid fa-user"></i>
                            <input type="text" name="nome" class="form-control"
                                   placeholder="João Silva"
                                   value="<?= htmlspecialchars($_POST['nome'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label-login">E-mail de acesso *</label>
                        <div class="input-icon">
                            <i class="fa-regular fa-envelope"></i>
                            <input type="email" name="email" class="form-control"
                                   placeholder="joao@empresa.com"
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label-login">Senha *</label>
                        <div class="input-icon">
                            <i class="fa-solid fa-lock"></i>
                            <input type="password" name="senha" id="senhaCadastro" class="form-control"
                                   placeholder="Mínimo 6 caracteres" required>
                            <i class="fa-regular fa-eye toggle-pw" onclick="toggleSenha('senhaCadastro',this)"></i>
                        </div>
                    </div>

                    <hr class="divider">

                    <!-- Planos -->
                    <?php if (!empty($listaPlanos)): ?>
                    <div class="form-group">
                        <label class="form-label-login">Plano *</label>
                        <div class="plano-grid">
                            <?php foreach ($listaPlanos as $pl): ?>
                            <label class="plano-card" onclick="selecionarPlano(this, <?= $pl['id'] ?>)">
                                <input type="radio" name="plano" value="<?= $pl['id'] ?>">
                                <div class="plano-nome"><?= htmlspecialchars($pl['Nome']) ?></div>
                                <div class="plano-valor">R$ <?= number_format($pl['Valor'],2,',','.') ?></div>
                                <div class="plano-periodo"><?= htmlspecialchars($pl['Periodo'] ?? 'mês') ?></div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="form-label-login">Nº de usuários</label>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <input type="number" name="totalUsuarios" id="totalUsuarios"
                                   class="form-control" min="1" value="1" style="max-width:100px;"
                                   oninput="calcularValorTotal()">
                            <span style="font-size:12px;color:var(--text-muted);">
                                +R$ <?= number_format($valorUsuarioAdicional,2,',','.') ?>/usuário adicional
                            </span>
                        </div>
                    </div>

                    <input type="hidden" name="id_Asaas" id="id_Asaas_cad">

                    <!-- Cupom de acesso -->
                    <div class="form-group">
                        <label class="form-label-login">Cupom de acesso <span style="font-weight:400;color:var(--text-muted);">(opcional)</span></label>
                        <div style="display:flex;gap:8px;">
                            <div class="input-icon" style="flex:1;">
                                <i class="fa-solid fa-ticket"></i>
                                <input type="text" name="cupom" id="cupomCadastro" class="form-control" maxlength="40"
                                       placeholder="Tem um cupom? Digite aqui" style="text-transform:uppercase;"
                                       oninput="cupomAlterado()">
                            </div>
                            <button type="button" class="btn btn-outline" id="btnAplicarCupom" onclick="aplicarCupom()">Aplicar</button>
                        </div>
                        <div id="cupomMsg" style="font-size:12px;margin-top:6px;display:none;"></div>
                    </div>

                    <!-- Contrato -->
                    <div style="margin-bottom:16px;">
                        <label class="form-check" style="font-size:12px;color:var(--text-muted);cursor:pointer;">
                            <input type="checkbox" id="aceitarContrato" required
                                   style="width:16px;height:16px;accent-color:var(--primary);">
                            Li e aceito os
                            <a href="#" class="link-login" onclick="abrirContrato(event)">
                                Termos de Uso e Contrato de Licenciamento
                            </a>
                        </label>
                    </div>

                    <button type="button" class="btn-login" id="btnContinuarCadastro" onclick="iniciarPagamento()">
                        <i class="fa-solid fa-qrcode"></i> Continuar — Pagar via PIX
                    </button>

                    <!-- Botão submit oculto (ativado após pagamento) -->
                    <button type="submit" id="btnSubmitCadastro" style="display:none;">Enviar</button>

                </form>

                <div style="text-align:center;margin-top:16px;font-size:13px;color:var(--text-muted);">
                    Já tem conta?
                    <a href="#" class="link-login" onclick="trocarAba(false)">Entrar</a>
                </div>
            </div><!-- /painel-cadastro -->

        </div><!-- /login-box -->
    </div><!-- /login-left -->

    <!-- ══ Painel direito: marketing ══ -->
    <div class="login-right">
        <div class="lr-inner">
            <div class="login-feat-title">ERP completo para<br>despachantes profissionais</div>
            <div class="login-feat-sub">Pedidos, multas, financeiro e clientes em um único painel, de qualquer dispositivo.</div>

            <div class="lr-slider" id="lrSlider" aria-roledescription="carrossel">
                <div class="lr-frame">
                    <div class="lr-frame-bar"><span></span><span></span><span></span><div class="lr-url"><i class="fa-solid fa-lock"></i> autodocoficial.com/gerencial</div></div>
                    <div class="lr-shots">
<?php
$slides = [
    ['home',       'fa-gauge-high',      'Painel inicial',        'Metas, faturamento e contas a receber logo ao entrar.'],
    ['pedidos',    'fa-cart-shopping',   'Pedidos e vendas',      'Filtros completos, status de pagamento e lucro por pedido.'],
    ['multas',     'fa-car-burst',       'Controle de multas',    'Prazos de defesa, autossuspensivas e alertas por veículo.'],
    ['financeiro', 'fa-chart-line',      'Financeiro geral',      'Entradas, saídas e saldo do caixa em tempo real.'],
    ['relatorios', 'fa-chart-pie',       'Relatórios',            'Faturamento, metas, lucro e despesas com exportação em PDF.'],
    ['crm',        'fa-whatsapp',        'CRM e disparos',        'Mensagens em massa por WhatsApp e e-mail com modelos.'],
];
foreach ($slides as $i => $sl): ?>
                        <img src="/gerencial/img/slides/<?= $sl[0] ?>.webp?v=<?= $_dsv ?>" alt="<?= htmlspecialchars($sl[2]) ?>" class="lr-shot<?= $i === 0 ? ' active' : '' ?>" <?= $i === 0 ? '' : 'loading="lazy"' ?> width="1200" height="750">
<?php endforeach; ?>
                    </div>
                </div>

                <div class="lr-captions">
<?php foreach ($slides as $i => $sl): ?>
                    <div class="lr-caption<?= $i === 0 ? ' active' : '' ?>">
                        <div class="lr-cap-icon"><i class="<?= $sl[1] === 'fa-whatsapp' ? 'fa-brands' : 'fa-solid' ?> <?= $sl[1] ?>"></i></div>
                        <div><div class="lr-cap-title"><?= $sl[2] ?></div><div class="lr-cap-text"><?= $sl[3] ?></div></div>
                    </div>
<?php endforeach; ?>
                </div>

                <div class="lr-nav">
                    <button type="button" class="lr-arrow" data-dir="-1" aria-label="Anterior"><i class="fa-solid fa-chevron-left"></i></button>
                    <div class="lr-dots">
<?php foreach ($slides as $i => $sl): ?>
                        <button type="button" class="lr-dot<?= $i === 0 ? ' active' : '' ?>" data-i="<?= $i ?>" aria-label="<?= htmlspecialchars($sl[2]) ?>"><span></span></button>
<?php endforeach; ?>
                    </div>
                    <button type="button" class="lr-arrow" data-dir="1" aria-label="Próximo"><i class="fa-solid fa-chevron-right"></i></button>
                </div>
            </div>

            <div class="lr-foot">
                <span><i class="fa-solid fa-shield-halved"></i> Dados protegidos</span>
                <span><i class="fa-solid fa-users"></i> Multiusuário</span>
                <span><i class="fa-solid fa-moon"></i> Modo noturno</span>
            </div>
            </div>
        </div>
    </div><!-- /login-right -->

</div><!-- /login-wrap -->
<footer class="login-footer">
    <div class="lf-inner">
        <div class="lf-brand">
            <img src="img/logoo.png?v=<?= $_dsv ?>" alt="AutoDoc" class="lf-logo">
            <div>
                <div class="lf-name">AutoDoc Gerencial</div>
                <div class="lf-text">Sistema de gestão para despachantes de veículos — pedidos, multas, financeiro e clientes em um só lugar.</div>
            </div>
        </div>
        <div class="lf-contacts">
            <a class="lf-btn lf-wa" href="https://wa.me/5551995392177?text=Ol%C3%A1!%20Gostaria%20de%20saber%20mais%20sobre%20o%20AutoDoc%20Gerencial." target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i><span><small>WhatsApp</small>(51) 99539-2177</span></a>
            <a class="lf-btn" href="mailto:autodocva@gmail.com"><i class="fa-regular fa-envelope"></i><span><small>E-mail</small>autodocva@gmail.com</span></a>
            <a class="lf-btn" href="https://autodocoficial.com" target="_blank" rel="noopener"><i class="fa-solid fa-globe"></i><span><small>Site</small>autodocoficial.com</span></a>
        </div>
    </div>
    <div class="lf-bottom">&copy; <?= date('Y') ?> AutoDoc Gerencial. Todos os direitos reservados.</div>
</footer>
<a class="lf-float-wa" href="https://wa.me/5551995392177?text=Ol%C3%A1!%20Gostaria%20de%20saber%20mais%20sobre%20o%20AutoDoc%20Gerencial." target="_blank" rel="noopener" aria-label="Falar no WhatsApp"><i class="fa-brands fa-whatsapp"></i></a>
<script>
/* Slider de prints do painel direito */
(function(){
    var root=document.getElementById('lrSlider'); if(!root) return;
    var shots=root.querySelectorAll('.lr-shot'), caps=root.querySelectorAll('.lr-caption'), dots=root.querySelectorAll('.lr-dot');
    var i=0, n=shots.length, dur=3000, t=null, paused=false;
    root.style.setProperty('--lr-dur', dur+'ms');
    function go(k){
        i=(k+n)%n;
        [shots,caps].forEach(function(list){ list.forEach(function(el,j){ el.classList.toggle('active', j===i); }); });
        dots.forEach(function(d,j){ d.classList.remove('active'); d.classList.toggle('done', j<i); void d.offsetWidth; });
        dots[i].classList.add('active');
        schedule();
    }
    function schedule(){ clearTimeout(t); if(!paused) t=setTimeout(function(){ go(i+1); }, dur); }
    dots.forEach(function(d){ d.addEventListener('click', function(){ go(+d.getAttribute('data-i')); }); });
    root.querySelectorAll('.lr-arrow').forEach(function(b){ b.addEventListener('click', function(){ go(i + +b.getAttribute('data-dir')); }); });
    document.addEventListener('visibilitychange', function(){ if(document.hidden) clearTimeout(t); else schedule(); });
    shots.forEach(function(im){ if(im.loading==='lazy'){ var pre=new Image(); pre.src=im.src; } });
    schedule();
})();
</script>


<!-- ══ Loading: criando a empresa ══ -->
<div id="loadingCadastro" style="position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;flex-direction:column;gap:14px;background:rgba(15,15,20,.65);backdrop-filter:blur(2px);color:#fff;text-align:center;">
    <i class="fa-solid fa-circle-notch fa-spin" style="font-size:42px;color:var(--primary);"></i>
    <div style="font-size:17px;font-weight:600;">Criando sua empresa...</div>
    <div style="font-size:13px;opacity:.8;">Aguarde, você será levado ao sistema em instantes.</div>
</div>

<!-- ══ Modal PIX ══ -->
<div id="modalPix" class="modal-backdrop" onclick="if(event.target===this)fecharPix()">
    <div class="modal-box pix-box" onclick="event.stopPropagation()">
        <div class="modal-header">
            <div class="modal-icon"><i class="fa-brands fa-pix"></i></div>
            <div>
                <div class="modal-title">Pagamento via PIX</div>
                <div class="modal-subtitle">Escaneie o QR Code ou use o copia e cola para ativar sua conta</div>
            </div>
            <button type="button" class="modal-close" onclick="fecharPix()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="modal-body">
            <div class="pix-valor" id="qrValor">R$ 0,00</div>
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
            <p class="pix-nota">Após o pagamento, sua conta é ativada automaticamente.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="fecharPix()">Cancelar</button>
        </div>
    </div>
</div>

<!-- ══ Modal Contrato ══ -->
<div id="modalContrato" class="modal-backdrop" onclick="if(event.target===this)this.classList.remove('show')">
    <div class="modal-box modal-lg" style="max-height:80vh;overflow-y:auto;" onclick="event.stopPropagation()">
        <button class="modal-close" onclick="document.getElementById('modalContrato').classList.remove('show')">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <div class="modal-title" style="margin-bottom:16px;">Contrato de Licenciamento</div>
        <div style="font-size:13px;line-height:1.7;color:var(--text-muted);">
            <?= nl2br(htmlspecialchars($contratoLicenciamento)) ?>
        </div>
        <div class="modal-footer">
            <button class="btn btn-accent" onclick="aceitarContrato()">
                <i class="fa-solid fa-check"></i> Aceitar e fechar
            </button>
        </div>
    </div>
</div>

<script>
var listaPlanos    = <?= json_encode($listaPlanos) ?>;
var valUsuAdicional = <?= (float)$valorUsuarioAdicional ?>;
var planoSelecionado = null;
var idCobrancaPix   = null;
var intervPag       = null;
var intervContador  = null;
var seg             = 600;

/* ── Tabs ── */
function trocarAba(cadastro) {
    document.getElementById('painel-login').style.display    = cadastro ? 'none' : 'block';
    document.getElementById('painel-cadastro').style.display = cadastro ? 'block' : 'none';
    document.querySelectorAll('.login-tab').forEach(function(t,i){
        t.classList.toggle('active', cadastro ? i===1 : i===0);
    });
    history.replaceState(null,'', cadastro ? '?cadastro' : '?');
}

/* ── Planos ── */
function selecionarPlano(el, id) {
    document.querySelectorAll('.plano-card').forEach(function(c){ c.classList.remove('selected'); });
    el.classList.add('selected');
    el.querySelector('input[type=radio]').checked = true;
    planoSelecionado = id;
    calcularValorTotal();
}

function calcularValorTotal() {
    if (!planoSelecionado) return;
    var pl  = listaPlanos.find(function(p){ return p.id == planoSelecionado; });
    if (!pl) return;
    var nus = Math.max(1, parseInt(document.getElementById('totalUsuarios').value) || 1);
    var val = parseFloat(pl.Valor) + (nus - 1) * valUsuAdicional;
    // Could show a preview here
}

/* ── Senha toggle ── */
function toggleSenha(id, ic) {
    var inp = document.getElementById(id);
    var show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    ic.className = show ? 'fa-regular fa-eye-slash toggle-pw' : 'fa-regular fa-eye toggle-pw';
}

/* ── Contrato ── */
function abrirContrato(e) { e.preventDefault(); document.getElementById('modalContrato').classList.add('show'); }
function aceitarContrato() {
    document.getElementById('aceitarContrato').checked = true;
    document.getElementById('modalContrato').classList.remove('show');
}

/* ── Máscaras do cadastro: CNPJ/CPF e telefone ── */
function mascaraDocumento(v) {
    v = v.replace(/\D/g, '').slice(0, 14);
    if (v.length <= 11) {
        return v.replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    }
    return v.replace(/^(\d{2})(\d)/, '$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
            .replace(/\.(\d{3})(\d)/, '.$1/$2').replace(/(\d{4})(\d{1,2})$/, '$1-$2');
}
function mascaraTelefone(v) {
    v = v.replace(/\D/g, '').slice(0, 11);
    if (v.length <= 2)  return v.length ? '(' + v : '';
    if (v.length <= 6)  return '(' + v.slice(0, 2) + ') ' + v.slice(2);
    if (v.length <= 10) return '(' + v.slice(0, 2) + ') ' + v.slice(2, 6) + '-' + v.slice(6);
    return '(' + v.slice(0, 2) + ') ' + v.slice(2, 7) + '-' + v.slice(7);
}
['cadDocumento', 'cadTelefone'].forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    var fn = id === 'cadDocumento' ? mascaraDocumento : mascaraTelefone;
    el.addEventListener('input', function () { this.value = fn(this.value); });
    if (el.value) el.value = fn(el.value);
});

/* ── Pagamento PIX ── */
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

/* ── Loading ao criar a empresa (cupom ou PIX pago) ── */
function mostrarLoadingCadastro() {
    var m = document.getElementById('modalPix'); if (m) m.classList.remove('show');
    document.getElementById('loadingCadastro').style.display = 'flex';
}
window.addEventListener('pageshow', function(){ document.getElementById('loadingCadastro').style.display = 'none'; });

/* ── Cupom de acesso: cadastro sem PIX ── */
var cupomAplicado = null;
function cupomMsg(txt, ok) {
    var el = document.getElementById('cupomMsg');
    el.style.display = txt ? 'block' : 'none';
    el.style.color = ok ? 'var(--success, #16a34a)' : 'var(--danger, #dc2626)';
    el.innerHTML = txt ? '<i class="fa-solid ' + (ok ? 'fa-circle-check' : 'fa-circle-exclamation') + '"></i> <span>' + txt + '</span>' : '';
}
function atualizarBotaoCadastro() {
    var b = document.getElementById('btnContinuarCadastro');
    b.innerHTML = cupomAplicado
        ? '<i class="fa-solid fa-ticket"></i> Criar conta com cupom (' + cupomAplicado.dias + ' dias grátis)'
        : '<i class="fa-solid fa-qrcode"></i> Continuar — Pagar via PIX';
}
function cupomAlterado() {
    if (cupomAplicado) { cupomAplicado = null; atualizarBotaoCadastro(); }
    cupomMsg('', true);
}
function aplicarCupom() {
    var cod = document.getElementById('cupomCadastro').value.trim();
    if (!cod) { cupomMsg('Digite o cupom.', false); return; }
    var dados = new FormData(); dados.append('cupom', cod);
    fetch('ajax/ajaxValidarCupom.php', { method:'POST', body:dados })
        .then(function(r){ return r.json(); })
        .then(function(ret){
            if (!ret.ok) { cupomAplicado = null; atualizarBotaoCadastro(); cupomMsg(ret.mensagem || 'Cupom inválido.', false); return; }
            cupomAplicado = ret;
            document.getElementById('cupomCadastro').value = ret.codigo;
            cupomMsg('Cupom aplicado: acesso por ' + ret.dias + ' dias (até ' + ret.validade + '), sem pagamento agora.', true);
            atualizarBotaoCadastro();
        })
        .catch(function(){ cupomMsg('Erro ao validar o cupom.', false); });
}

function iniciarPagamento() {
    var form = document.getElementById('formCadastro');
    if (!form.checkValidity()) { form.reportValidity(); return; }
    if (!document.getElementById('aceitarContrato').checked) {
        alert('Aceite os Termos de Uso para continuar.'); return;
    }
    if (!planoSelecionado) { alert('Selecione um plano.'); return; }
    if (cupomAplicado) { mostrarLoadingCadastro(); document.getElementById('btnSubmitCadastro').click(); return; }
    document.getElementById('cupomCadastro').value = ''; // pagamento via PIX não leva cupom

    var dados = new FormData(form);
    dados.set('idPlano', planoSelecionado);
    dados.set('modo', 'cadastro');

    fetch('ajax/ajaxGerarPagamentoPlano.php', { method:'POST', body:dados })
        .then(function(r){ return r.json(); })
        .then(function(ret){
            if (!ret.sucesso) { alert('Erro ao gerar cobrança: ' + (ret.mensagem || '')); return; }
            idCobrancaPix = ret.idCobranca;
            document.getElementById('qrValor').textContent = 'R$ ' + ret.valor;
            preencherPix(ret);
            document.getElementById('id_Asaas_cad').value = ret.id_Asaas;
            document.getElementById('modalPix').classList.add('show');
            iniciarContador();
            iniciarConsulta();
        })
        .catch(function(e){ alert('Erro: ' + e.message); });
}

function iniciarContador() {
    clearInterval(intervContador); seg = 600;
    intervContador = setInterval(function(){
        seg--;
        var m=String(Math.floor(seg/60)).padStart(2,'0'), s=String(seg%60).padStart(2,'0');
        document.getElementById('contadorPix').textContent = m+':'+s;
        if (seg<=0) { clearInterval(intervContador); fecharPix(); alert('Tempo expirado.'); }
    }, 1000);
}

function iniciarConsulta() {
    clearInterval(intervPag);
    intervPag = setInterval(function(){
        fetch('ajax/ajaxStatusPagamento.php', {
            method:'POST',
            headers:{'Content-Type':'application/x-www-form-urlencoded'},
            body:'id='+encodeURIComponent(idCobrancaPix)
        }).then(function(r){ return r.json(); }).then(function(ret){
            if (ret.status==='RECEIVED'||ret.status==='CONFIRMED') {
                clearInterval(intervPag); clearInterval(intervContador);
                pixConfirmado();
                idCobrancaPix = null;
                setTimeout(function(){
                    mostrarLoadingCadastro();
                    document.getElementById('btnSubmitCadastro').click();
                }, 1200);
            }
        });
    }, 5000);
}

/* ── Plano vencido: gera o PIX da mensalidade automaticamente após o login ── */
<?php if ($planoVencido && !empty($empresa)): ?>
var empresaVencida = <?= json_encode([
    'idPlano' => $empresa['idPlano'] ?? '', 'totalUsuarios' => max(1, (int)($empresa['LimiteUsuarios'] ?? 1)),
    'id_Asaas' => $empresa['id_Asaas'] ?? '', 'nome' => $empresa['nome'] ?? '', 'documento' => $empresa['documento'] ?? '', 'email' => $empresa['email'] ?? '',
], JSON_UNESCAPED_UNICODE) ?>;
var planoNome = <?= json_encode(($empresa['Plano'] ?? '') ?: 'Plano AutoDoc', JSON_UNESCAPED_UNICODE) ?>;
function gerarPagamentoPlanoVencido() {
    var dados = new FormData();
    for (var k in empresaVencida) dados.append(k, empresaVencida[k]);
    fetch('ajax/ajaxGerarPagamentoPlano.php', { method:'POST', body:dados, credentials:'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(ret){
            if (!ret.sucesso) { alert('Não foi possível gerar o PIX: ' + (ret.mensagem || 'contate o suporte.')); return; }
            idCobrancaPix = ret.idCobranca;
            document.getElementById('qrValor').textContent = 'R$ ' + ret.valor;
            var sub = document.querySelector('#modalPix .modal-subtitle'); if (sub) sub.textContent = 'Renovação — ' + planoNome;
            preencherPix(ret);
            document.getElementById('modalPix').classList.add('show');
            iniciarContador();
            consultarPagamentoVencido();
        })
        .catch(function(e){ alert('Erro ao gerar o PIX: ' + e.message); });
}
function consultarPagamentoVencido() {
    clearInterval(intervPag);
    intervPag = setInterval(function(){
        fetch('ajax/ajaxStatusPagamento.php', { method:'POST', credentials:'same-origin',
            headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'id='+encodeURIComponent(idCobrancaPix) })
        .then(function(r){ return r.json(); }).then(function(ret){
            if (ret.status==='RECEIVED'||ret.status==='CONFIRMED') {
                clearInterval(intervPag); clearInterval(intervContador);
                // libera o plano (o servidor confere de novo o pagamento no Asaas)
                fetch('ajax/ajaxStatusPagamento.php', { method:'POST', credentials:'same-origin',
                    headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'id='+encodeURIComponent(idCobrancaPix)+'&liberarSistema=1' })
                .then(function(r){ return r.json(); })
                .then(function(lib){
                    if (lib.status !== 'true') {
                        alert('Pagamento recebido, mas houve erro ao liberar o acesso: ' + (lib.mensagem || '') + '\nEntre em contato com o suporte.');
                        return;
                    }
                    pixConfirmado(); idCobrancaPix = null;
                    setTimeout(function(){ document.getElementById('modalPix').classList.remove('show');
                        alert('Pagamento confirmado! Seu plano foi renovado' + (lib.validade ? ' até ' + lib.validade.split('-').reverse().join('/') : '') + '. Faça login novamente.'); location.href = 'Login'; }, 1200);
                })
                .catch(function(e){ alert('Pagamento recebido, mas houve erro ao liberar o acesso. Contate o suporte.'); });
            }
        }).catch(function(){});
    }, 5000);
}
document.addEventListener('DOMContentLoaded', function(){ setTimeout(gerarPagamentoPlanoVencido, 400); });
<?php endif; ?>

function fecharPix() {
    document.getElementById('modalPix').classList.remove('show');
    clearInterval(intervPag); clearInterval(intervContador);
    if (idCobrancaPix) {
        var idCanc = idCobrancaPix;
        // confere antes: nunca cancelar uma cobrança que já foi paga
        fetch('ajax/ajaxStatusPagamento.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'id='+encodeURIComponent(idCanc)})
        .then(function(r){ return r.json(); }).then(function(ret){
            if (ret.status==='RECEIVED'||ret.status==='CONFIRMED') {
                // pago (ex.: o tempo acabou logo depois do pagamento): libera em vez de cancelar
                if (typeof empresaVencida !== 'undefined') {
                    fetch('ajax/ajaxStatusPagamento.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'id='+encodeURIComponent(idCanc)+'&liberarSistema=1'})
                    .then(function(r){ return r.json(); }).then(function(lib){ if (lib.status==='true') { alert('Pagamento confirmado! Seu plano foi renovado. Faça login novamente.'); location.href='Login'; } });
                }
                return;
            }
            fetch('ajax/ajaxCancelarPagamento.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'id='+encodeURIComponent(idCanc)+'&naoExcluirCliente=1'});
        }).catch(function(){});
    }
}
</script>

<!-- ══ Modal Recuperar Senha ══ -->
<div id="modalRecuperar" class="modal-backdrop" onclick="if(event.target===this)fecharRecuperar()">
    <div class="modal-box" style="max-width:420px;" onclick="event.stopPropagation()">
        <button class="modal-close" onclick="fecharRecuperar()">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <div class="modal-header">
            <div class="modal-icon" style="background:var(--primary-soft);color:var(--primary);">
                <i class="fa-solid fa-key"></i>
            </div>
            <div>
                <div class="modal-title">Recuperar senha</div>
                <div class="modal-subtitle">Enviaremos um link para seu e-mail</div>
            </div>
        </div>

        <div id="recMsg" style="display:none;" class="alert mb-4"></div>

        <div id="recForm">
            <div class="form-group">
                <label class="form-label-login">E-mail cadastrado</label>
                <div class="input-icon">
                    <i class="fa-regular fa-envelope"></i>
                    <input type="email" id="recEmail" class="form-control"
                           placeholder="seuemail@empresa.com" autocomplete="email">
                </div>
            </div>
            <button type="button" class="btn-login" id="btnRecuperar" onclick="enviarRecuperacao()">
                <i class="fa-solid fa-paper-plane"></i> Enviar link de recuperação
            </button>
        </div>

        <div style="text-align:center;margin-top:16px;">
            <a href="#" class="link-login" onclick="fecharRecuperar()">
                <i class="fa-solid fa-arrow-left"></i> Voltar para o login
            </a>
        </div>
    </div>
</div>

<script>
function abrirRecuperar(e) {
    e.preventDefault();
    document.getElementById('modalRecuperar').classList.add('show');
    document.getElementById('recEmail').focus();
    document.getElementById('recMsg').style.display = 'none';
    document.getElementById('recForm').style.display = 'block';
}
function fecharRecuperar() {
    document.getElementById('modalRecuperar').classList.remove('show');
}
function enviarRecuperacao() {
    var email = document.getElementById('recEmail').value.trim();
    if (!email) { mostrarMsgRec('Informe seu e-mail.', false); return; }
    var btn = document.getElementById('btnRecuperar');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Enviando...';
    fetch('ajax/recuperarSenha.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'email=' + encodeURIComponent(email)
    })
    .then(function(r){ return r.json(); })
    .then(function(res){
        mostrarMsgRec(
            'Se este e-mail estiver cadastrado, você receberá um link em instantes.',
            true
        );
        document.getElementById('recForm').style.display = 'none';
    })
    .catch(function(){
        mostrarMsgRec('Erro ao enviar. Tente novamente.', false);
        btn.disabled = false;
        btn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Enviar link de recuperação';
    });
}
function mostrarMsgRec(msg, ok) {
    var el = document.getElementById('recMsg');
    el.className = 'alert ' + (ok ? 'alert-success' : 'alert-danger') + ' mb-4';
    el.textContent = msg;
    el.style.display = 'block';
}
</script>
</body>
</html>
