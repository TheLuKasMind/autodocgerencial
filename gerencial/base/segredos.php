<?php
/**
 * segredos.php — local dos arquivos sensíveis do Google Drive (credenciais OAuth e token).
 *
 * Ficam FORA da pasta pública do site (public_html), para não poderem ser baixados pela web:
 *   servidor: /home/luca5858/autodoc_privado/
 *   local:    <pasta acima do repositório>/autodoc_privado/
 * Se ainda estiverem na pasta antiga (gerencial/admin), são movidos automaticamente.
 */

function caminhoSegredos(): string
{
    static $dir = null;
    if ($dir !== null) return $dir;

    // gerencial/base -> gerencial -> public_html (raiz do site) -> pasta acima (privada)
    $dir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'autodoc_privado';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);

    if (!is_dir($dir) || !is_writable($dir)) {
        // fallback: pasta protegida dentro do projeto (bloqueada pelo .htaccess)
        $dir = __DIR__ . DIRECTORY_SEPARATOR . 'privado';
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }

    // migra arquivos da pasta antiga (pública)
    $antigo = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'admin' . DIRECTORY_SEPARATOR;
    foreach (['token.json', 'oauth-credentials.json'] as $arq) {
        $novo = $dir . DIRECTORY_SEPARATOR . $arq;
        if (is_file($antigo . $arq)) {
            if (!is_file($novo)) @copy($antigo . $arq, $novo);
            if (is_file($novo)) @unlink($antigo . $arq);
        }
    }
    return $dir;
}

function arquivoTokenDrive(): string
{
    return caminhoSegredos() . DIRECTORY_SEPARATOR . 'token.json';
}

function arquivoCredenciaisDrive(): string
{
    return caminhoSegredos() . DIRECTORY_SEPARATOR . 'oauth-credentials.json';
}

/** Grava o token com permissão restrita */
function salvaTokenDrive($token): void
{
    $arq = arquivoTokenDrive();
    file_put_contents($arq, is_string($token) ? $token : json_encode($token, JSON_PRETTY_PRINT));
    @chmod($arq, 0600);
}
