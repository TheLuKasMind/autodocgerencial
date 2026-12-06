<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once  __DIR__ .'/../base/ambiente.php';

$ambiente = $DEBUG_LOCAL; 
$tokenValido = false;
$tokenExpiraEm = null;

$arquivoToken = __DIR__ . '/token.json'; 

if (file_exists($arquivoToken)) {
    $token = json_decode(file_get_contents($arquivoToken), true);
    if (
        isset($token['access_token']) &&
        isset($token['created']) &&
        isset($token['expires_in'])
    ) {
        $tokenExpiraEm = $token['created'] + $token['expires_in'];
        if ($tokenExpiraEm > time()) {
            $tokenValido = true;
        }
    }
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

if (!isset($_SESSION['AdminGeral']) || $_SESSION['AdminGeral'] != 1) {
    header("Location: Login");
    exit;
}

$idEmpresa = $_SESSION['idEmpresa'] ?? 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gerar_backup'])) {

    try {

        $senhaHash = '$2y$10$IR3ZfjgRqA7ADQn9rGy8/OQqugD5gl7NzGJwxxtMKXB0nQtB/j8gS';

        $senhaDigitada = $_POST['senha_backup'] ?? '';

        if (!password_verify($senhaDigitada, $senhaHash)) {

            $_SESSION['mensagem_erro'] = 'Senha inválida.';
            header('Location: Backup');
            exit;
        }

        $pdo = $dbGeralNET;

        $dataBackup = date('Y-m-d_H-i-s');      

        $pastaTemp = __DIR__ . '/backups_temp/';

        if (!is_dir($pastaTemp)) {
            mkdir($pastaTemp, 0777, true);
        }

        $arquivoSql = $pastaTemp . "backup_{$dataBackup}.sql";

        $sqlDump = "";
        $sqlDump .= "-- BACKUP COMPLETO\n";
        $sqlDump .= "-- DATA: " . date('d/m/Y H:i:s') . "\n\n";

        // LISTA TABELAS
        $tabelas = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tabelas as $tabela) {

            $sqlDump .= "\n\n-- TABELA {$tabela}\n\n";

            // ESTRUTURA
            $createTable = $pdo->query("SHOW CREATE TABLE `$tabela`")->fetch();

            $sqlDump .= "DROP TABLE IF EXISTS `$tabela`;\n";
            $sqlDump .= $createTable['Create Table'] . ";\n\n";

            // DADOS
            $dados = $pdo->query("SELECT * FROM `$tabela`")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($dados as $linha) {

                $colunas = array_map(fn($c) => "`$c`", array_keys($linha));

                $valores = array_map(function ($valor) use ($pdo) {

                    if ($valor === null) {
                        return "NULL";
                    }

                    return $pdo->quote($valor);

                }, array_values($linha));

                $sqlDump .= "INSERT INTO `$tabela` (" .
                    implode(',', $colunas) .
                    ") VALUES (" .
                    implode(',', $valores) .
                    ");\n";
            }

            // SQL INDIVIDUAL DA TABELA
            $arquivoTabela = $pastaTemp . "{$tabela}.sql";

            $sqlTabela = "";
            $sqlTabela .= "-- TABELA {$tabela}\n\n";

            $sqlTabela .= "DROP TABLE IF EXISTS `$tabela`;\n";
            $sqlTabela .= $createTable['Create Table'] . ";\n\n";

            foreach ($dados as $linha) {

                $colunas = array_map(fn($c) => "`$c`", array_keys($linha));

                $valores = array_map(function ($valor) use ($pdo) {

                    if ($valor === null) {
                        return "NULL";
                    }

                    return $pdo->quote($valor);

                }, array_values($linha));

                $sqlTabela .= "INSERT INTO `$tabela` (" .
                    implode(',', $colunas) .
                    ") VALUES (" .
                    implode(',', $valores) .
                    ");\n";
            }

            file_put_contents($arquivoTabela, $sqlTabela);

        }

        // SALVA SQL
        file_put_contents($arquivoSql, $sqlDump);

        // ZIP
        $dataBackup = date('d_m_Y');

        $arquivoZip = $pastaTemp .
            "AutoDoc_Backup_{$dataBackup}.zip";

        if (!class_exists('ZipArchive')) {
            throw new Exception('ZipArchive não habilitado na hospedagem');
        }

        $zip = new ZipArchive();

        if ($zip->open($arquivoZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Erro ao criar ZIP');
        }

        // SQL
        $zip->addFile($arquivoSql, basename($arquivoSql));

        foreach (glob($pastaTemp . '*.sql') as $sqlTabela) {

            if (basename($sqlTabela) != basename($arquivoSql)) {

                $zip->addFile(
                    $sqlTabela,
                    'tabelas/' . basename($sqlTabela)
                );
            }
        }

        $zip->close();


        // LIMPA BUFFER
        if (ob_get_length()) {
            ob_end_clean();
        }

        //FAZ O ENVIO PRO DRIVE
        require_once 'googleDriveUpload.php';

        $resultado = enviarBackupGoogleDrive($arquivoZip);
        // echo '<pre>';
        // var_dump($resultado);
        // echo '</pre>';
        // exit;
        if ($resultado) {
            logBackup('Backup enviado com sucesso.');
            $_SESSION['mensagem_sucesso'] = '✅ Backup gerado e enviado para o Google Drive com sucesso.';
        } else {
            logBackup('Falha ao enviar backup.');
            $_SESSION['mensagem_erro'] = '❌ Falha ao enviar o backup para o Google Drive.';
        }

        // header('Location: Backup');
        // exit;

        /*
        // DOWNLOAD DESABILITADO
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . basename($arquivoZip) . '"');
        header('Content-Length: ' . filesize($arquivoZip));
        header('Pragma: public');
        readfile($arquivoZip);
        */

        // LIMPA TEMP
        @unlink($arquivoSql);

        foreach (glob($pastaTemp . '*.sql') as $sqlTabela) {

            if (basename($sqlTabela) != basename($arquivoSql)) {
                @unlink($sqlTabela);
            }
        }

        @unlink($arquivoZip);
        header('Location: Backup');
        exit;

    } catch (Exception $e) {

        echo "<pre>";
        echo "ERRO:\n";
        echo $e->getMessage();
        echo "</pre>";
        exit;
    }
}

?>

<?php $pageTitle = 'Backup'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<link rel="stylesheet" href="/gerencial/css/pages/frmBackup.css?v=<?= @filemtime(__DIR__.'/../css/pages/frmBackup.css') ?: time() ?>">
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<div class="page-content">

    <div class="page-header">
        <div>
            <h1 class="page-title">Backup do Sistema</h1>
            <p class="page-subtitle">Gere e envie backups completos para o Google Drive.</p>
        </div>
    </div>

    <?php if (isset($_SESSION['mensagem_erro'])): ?>
        <div class="alert error"><?= $_SESSION['mensagem_erro'] ?></div>
        <?php unset($_SESSION['mensagem_erro']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['mensagem_sucesso'])): ?>
        <div class="alert success"><?= $_SESSION['mensagem_sucesso'] ?></div>
        <?php unset($_SESSION['mensagem_sucesso']); ?>
    <?php endif; ?>

    <div class="backup-wrapper">
        <div class="card backup-card">

            <div class="backup-icon">💾</div>

            <h2 class="backup-title">Backup Completo do Sistema</h2>

            <p class="backup-desc">
                Gere um backup completo do banco de dados do sistema.
                O backup será gerado e enviado automaticamente para o Google Drive.
            </p>

            <div class="backup-info">
                <strong>O backup irá incluir:</strong>
                <ul>
                    <li>Estrutura completa das tabelas</li>
                    <li>Todos os registros do sistema</li>
                    <li>Arquivo SQL completo</li>
                    <li>Arquivos CSV separados por tabela</li>
                    <li>Compactação automática em ZIP</li>
                </ul>
            </div>

            <!-- STATUS GOOGLE DRIVE -->
            <?php if ($tokenValido): ?>
                <div class="alert success">
                    ✅ Google Drive autenticado
                    <?php if ($tokenExpiraEm): ?>
                        <br><small>Token válido até: <?= date('d/m/Y H:i:s', $tokenExpiraEm) ?></small>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="alert error">
                    ⚠️ Google Drive não autenticado ou token expirado.
                </div>
            <?php endif; ?>

            <form method="POST" id="formBackup">

                <!-- PROGRESSO (oculto até envio) -->
                <div id="loadingBackup" style="display:none; margin-top:20px;">
                    <div style="font-weight:600; color:var(--accent);">
                        ⏳ Gerando backup e enviando para o Google Drive...
                    </div>
                    <div style="margin-top:12px; height:10px; background:var(--border); border-radius:20px; overflow:hidden;">
                        <div style="height:100%; width:100%; background:linear-gradient(90deg, var(--accent), #ea580c); animation:loadingMove 1s linear infinite;"></div>
                    </div>
                </div>

                <!-- SENHA -->
                <div class="form-group" style="margin-top:20px; text-align:left;">
                    <label class="form-label" for="senha_backup">Senha de Segurança</label>
                    <input class="form-control" type="password" name="senha_backup"
                        id="senha_backup" placeholder="Digite a senha do backup" required>
                </div>

                <input type="hidden" name="gerar_backup" value="1">

                <?php if (!$tokenValido):
                    $redirectUrl = $DEBUG_LOCAL == 1
                        ? 'http://localhost/auth.php'
                        : 'http://autodocoficial.com/auth.php';
                ?>
                    <button type="button" class="btn btn-auth"
                        onclick="window.location.href='<?= $redirectUrl ?>'">
                        🔐 Autenticar com Google Drive
                    </button>
                <?php endif; ?>

                <button type="submit" name="gerar_backup"
                    class="btn btn-backup" id="btnBackup"
                    <?= !$tokenValido ? 'disabled' : '' ?>>
                    ☁️ Gerar e Enviar Backup
                </button>

            </form>
        </div>
    </div>

</div><!-- .page-content -->

<script>
document.getElementById('formBackup').addEventListener('submit', function () {
    document.getElementById('loadingBackup').style.display = 'block';
    const btn = document.getElementById('btnBackup');
    btn.disabled = true;
    btn.innerHTML = '⏳ Processando...';
});
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
