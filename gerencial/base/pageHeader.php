<?php
/**
 * pageHeader.php — Cabeçalho HTML compartilhado com cache-busting dinâmico
 *
 * Uso: $pageTitle = 'Nome da Tela'; require_once __DIR__ . '/../base/pageHeader.php';
 */
$pageTitle = isset($pageTitle) && $pageTitle
    ? $pageTitle . ' — AutoDoc Gerencial'
    : 'AutoDoc Gerencial';

/* Cache-busting: força o browser a baixar o CSS toda vez que o arquivo mudar */
$_dsv = @filemtime(__DIR__.'/../css/design-system.css') ?: time();

/* Cache-Control: precisa ser enviado ANTES de qualquer HTML */
if (!headers_sent()) {
    header('Cache-Control: no-cache, must-revalidate');
    header('Pragma: no-cache');
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="/gerencial/img/favicon.png">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,300..900;1,14..32,300..900&display=swap" rel="stylesheet">

    <!-- Design System (versão = mtime do arquivo) -->
    <link rel="stylesheet" href="/gerencial/css/design-system.css?v=<?= $_dsv ?>">

    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <!-- Anti-FOUC dark mode: aplica tema ANTES do render -->
    <script>
    (function(){
        var t = localStorage.getItem('theme');
        if (t) document.documentElement.setAttribute('data-theme', t);
    })();
    </script>

    <!-- Auto-foco no campo de busca em telas de lista -->
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        /* Foca o primeiro input de busca visível que ainda esteja vazio.
           Funciona em todas as telas de lista sem precisar alterar cada arquivo. */
        var inp = document.querySelector(
            'input[name="busca"], input[name="q"], input[name="filtroNome"], ' +
            '.input-search input[type="search"], .input-search input[type="text"]'
        );
        if (inp && !inp.value && !inp.readOnly && !inp.disabled) {
            /* Pequeno delay para garantir que o sidebar já foi renderizado */
            setTimeout(function () { inp.focus(); }, 120);
        }
    });
    </script>
</head>
