<?php

require_once '../base/connection.php';
require_once '../base/baseFuncoes.php';

$msg = "";
$sucesso = false;

/* =========================
   TOKEN
========================= */

$token = $_GET['token'] ?? $_POST['token'] ?? '';

if(!$token){
    die("Token inválido.");
}

/* =========================
   VERIFICA TOKEN
========================= */

$user = ExSqlNET("
    SELECT id
    FROM user
    WHERE tokenRecuperar = ?
    AND tokenExpira > NOW()
    LIMIT 1
", null, [$token]);

$user = $user[0] ?? null;

if(!$user){
    die("Token inválido ou expirado.");
}

/* =========================
   SALVAR NOVA SENHA
========================= */

if($_SERVER['REQUEST_METHOD'] === 'POST'){

    $senha = $_POST['senha'] ?? '';

    if(strlen($senha) < 4){

        $msg = "Senha muito curta.";

    }else{

        $senhaHash = password_hash($senha, PASSWORD_DEFAULT);

        ExSqlNET("
            UPDATE user
            SET senha = ?,
                tokenRecuperar = NULL,
                tokenExpira = NULL
            WHERE id = ?
        ", null, [$senhaHash, $user['id']]);

        $msg = "Senha atualizada com sucesso. Redirecionando para o login...";
        $sucesso = true;
    }
}

?>

<!DOCTYPE html>
<html>
<head>

<meta charset="utf-8">
<title>Redefinir senha</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/design-system.css?v=2">
<link rel="icon" href="../img/favicon.png">
    
<?php if($sucesso): ?>
<meta http-equiv="refresh" content="3;url=../Login">
<?php endif; ?>




</head>

<body style="background:var(--bg);display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;">

<div style="background:var(--surface);border:1px solid var(--border);border-radius:var(--radius-xl);padding:36px;width:100%;max-width:420px;box-shadow:var(--shadow-lg);">

    <div style="text-align:center;margin-bottom:28px;">
        <div style="width:60px;height:60px;background:var(--accent-soft);border-radius:var(--radius-md);display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:26px;color:var(--accent);">
            &#128273;
        </div>
        <h2 style="font-size:22px;font-weight:800;color:var(--text);margin-bottom:6px;">Redefinir senha</h2>
        <p style="font-size:13px;color:var(--text-muted);">Digite sua nova senha de acesso</p>
    </div>

    <?php if($msg): ?>
    <div style="padding:12px 16px;border-radius:var(--radius);margin-bottom:20px;font-size:13px;
                background:<?= $sucesso ? 'var(--success-soft)' : 'var(--danger-soft)' ?>;
                color:<?= $sucesso ? 'var(--success)' : 'var(--danger)' ?>;
                border:1px solid <?= $sucesso ? 'var(--success-border)' : 'var(--danger-border)' ?>;">
        <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>

    <?php if(!$sucesso): ?>
    <form method="POST">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
        <div style="margin-bottom:16px;">
            <label style="display:block;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--text-muted);margin-bottom:6px;">Nova senha</label>
            <input type="password" name="senha" placeholder="Mínimo 4 caracteres" required
                   style="width:100%;height:42px;padding:0 13px;border:1px solid var(--border);border-radius:var(--radius);font-size:14px;background:var(--surface);color:var(--text);font-family:inherit;outline:none;box-sizing:border-box;">
        </div>
        <button type="submit"
                style="width:100%;height:46px;background:var(--accent);color:#fff;border:none;border-radius:var(--radius);font-size:15px;font-weight:700;cursor:pointer;font-family:inherit;">
            Salvar nova senha
        </button>
    </form>
    <?php endif; ?>

    <div style="text-align:center;margin-top:20px;">
        <a href="../Login" style="font-size:13px;color:var(--accent);text-decoration:none;font-weight:600;">
            &#8592; Voltar ao login
        </a>
    </div>
</div>

</body>
</html>