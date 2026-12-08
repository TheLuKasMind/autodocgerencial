<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';
require_once  __DIR__ .'/../base/ambiente.php';

$ambiente = $DEBUG_LOCAL; 
$tokenValido = false;
$tokenExpiraEm = null;

require_once __DIR__ . '/../base/segredos.php';
$arquivoToken = arquivoTokenDrive();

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

<div class="page-content bk-page">

    <div class="page-header">
        <div class="page-header-left">
            <h1><i class="fa-solid fa-database" style="color:var(--accent);"></i> Backup do Sistema</h1>
            <p>Gere e envie backups completos do banco de dados para o Google Drive.</p>
        </div>
    </div>

    <?php if (isset($_SESSION['mensagem_erro'])): ?>
        <div class="alert alert-danger mb-4"><i class="fa-solid fa-circle-xmark"></i> <span><?= $_SESSION['mensagem_erro'] ?></span></div>
        <?php unset($_SESSION['mensagem_erro']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['mensagem_sucesso'])): ?>
        <div class="alert alert-success mb-4"><i class="fa-solid fa-circle-check"></i> <span><?= $_SESSION['mensagem_sucesso'] ?></span></div>
        <?php unset($_SESSION['mensagem_sucesso']); ?>
    <?php endif; ?>

    <div class="bk-grid">

        <!-- STATUS + O QUE INCLUI -->
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-brands fa-google-drive"></i></div>
                <div>
                    <h3>Google Drive</h3>
                    <p>Destino dos arquivos de backup</p>
                </div>
                <div class="sc-actions">
                    <?php if ($tokenValido): ?>
                        <span class="badge badge-success"><i class="fa-solid fa-circle-check"></i> Conectado</span>
                    <?php else: ?>
                        <span class="badge badge-danger"><i class="fa-solid fa-triangle-exclamation"></i> Desconectado</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="section-card-body">
                <?php if ($tokenValido): ?>
                    <div class="bk-status ok">
                        <i class="fa-solid fa-shield-halved"></i>
                        <div>
                            <strong>Autenticação válida</strong>
                            <?php if ($tokenExpiraEm): ?>
                                <span>Token válido até <?= date('d/m/Y \à\s H:i', $tokenExpiraEm) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="bk-status erro">
                        <i class="fa-solid fa-plug-circle-xmark"></i>
                        <div>
                            <strong>Google Drive não autenticado</strong>
                            <span>O token não existe ou expirou. Autentique para liberar o backup.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="bk-inclui-titulo">O backup inclui</div>
                <ul class="bk-inclui">
                    <li><i class="fa-solid fa-table-columns"></i> Estrutura completa das tabelas</li>
                    <li><i class="fa-solid fa-list"></i> Todos os registros do sistema</li>
                    <li><i class="fa-solid fa-file-code"></i> Arquivo SQL completo</li>
                    <li><i class="fa-solid fa-folder-tree"></i> Um arquivo SQL por tabela</li>
                    <li><i class="fa-solid fa-file-zipper"></i> Compactação automática em ZIP</li>
                </ul>
            </div>
        </div>

        <!-- GERAR -->
        <div class="section-card">
            <div class="section-card-header">
                <div class="sc-icon"><i class="fa-solid fa-cloud-arrow-up"></i></div>
                <div>
                    <h3>Gerar backup</h3>
                    <p>Cria o arquivo e envia automaticamente para o Drive</p>
                </div>
            </div>

            <form method="POST" id="formBackup">
                <div class="section-card-body">
                    <div class="form-group">
                        <label class="form-label" for="senha_backup">Senha de segurança</label>
                        <input class="form-control" type="password" name="senha_backup"
                            id="senha_backup" placeholder="Digite a senha do backup" required autocomplete="current-password">
                        <div class="form-hint">Necessária para confirmar a geração do backup.</div>
                    </div>

                    <!-- PROGRESSO (oculto até envio) -->
                    <div id="loadingBackup" class="bk-loading" style="display:none;">
                        <div class="bk-loading-txt"><i class="fa-solid fa-spinner fa-spin"></i> Gerando backup e enviando para o Google Drive... não feche esta página.</div>
                        <div class="bk-loading-bar"><div></div></div>
                    </div>
                </div>

                <input type="hidden" name="gerar_backup" value="1">

                <div class="section-card-footer">
                    <?php if (!$tokenValido):
                        $redirectUrl = $DEBUG_LOCAL == 1
                            ? 'http://localhost/auth.php'
                            : 'http://autodocoficial.com/auth.php';
                    ?>
                        <button type="button" class="btn btn-outline"
                            onclick="window.location.href='<?= $redirectUrl ?>'">
                            <i class="fa-brands fa-google"></i> Autenticar com Google Drive
                        </button>
                    <?php endif; ?>

                    <button type="submit" name="gerar_backup"
                        class="btn btn-primary" id="btnBackup"
                        <?= !$tokenValido ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-cloud-arrow-up"></i> Gerar e enviar backup
                    </button>
                </div>
            </form>
        </div>

    </div>

</div><!-- .page-content -->

<script>
document.getElementById('formBackup').addEventListener('submit', function () {
    document.getElementById('loadingBackup').style.display = 'block';
    const btn = document.getElementById('btnBackup');
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processando...';
});
</script>

<?php require_once __DIR__ . '/../base/footer.php'; ?>
</body>
</html>
