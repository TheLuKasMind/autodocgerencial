<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'connection.php';
require_once 'ambiente.php';

if ($EM_MANUTENCAO == 1) {

    if (
        !isset($_SESSION['AdminGeral']) ||
        $_SESSION['AdminGeral'] != 1
    ) {

        if ($currentPage != 'frmLogin.php' && $currentPage != 'Login') {

            header("Location: Login?manutencao=1");
            exit;
        }
    }
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

$currentPage = basename($_SERVER['PHP_SELF']);

/* Com o roteamento do .htaccess, PHP_SELF é sempre index.php. Descobre a tela real
   pelo primeiro arquivo de tela (user/ ou admin/) incluído pelo index.php. */
if ($currentPage === 'index.php') {
    foreach (get_included_files() as $__arq) {
        $__arq = str_replace(chr(92), '/', $__arq);
        if (preg_match('~/gerencial/(user|admin)/(frm[^/]+\.php)$~i', $__arq, $__m)) {
            $currentPage = $__m[2];
            break;
        }
    }
}

$idUsuario = $_SESSION['usuario_id'];
$idEmpresa = $_SESSION['idEmpresa'];

if (isset($_SESSION['AdminGeral']) && $_SESSION['AdminGeral'] == 1) {
    return;
}


$paginasLivres = [
    'frmHome.php',
    'frmMeuCadastro.php'
];

$mapaPermissoes = [

    'frmLancamento.php' => 'frmLancamentoLista.php',

    'frmMulta.php' => 'frmMultaLista.php',

    'frmBoletimCaixaLcto.php' => 'frmBoletimCaixa.php',

    'frmGruposLista.php' => 'frmGrupo.php',

    'frmServProd.php' => 'frmServProdLista.php',

    'frmForcli.php' => 'frmForcliLista.php',

    'frmDespesas.php' => 'frmDespesasLista.php'
];

/* Páginas aceitas: a própria tela OU a tela "mãe" (ex.: cadastro aceita permissão da lista) */
$paginasAceitas = [$currentPage];
if (isset($mapaPermissoes[$currentPage])) {
    $paginasAceitas[] = $mapaPermissoes[$currentPage];
    $currentPage = $mapaPermissoes[$currentPage];
}

if (in_array($currentPage, $paginasLivres)) {
    return;
}

$sqlTotal = "SELECT COUNT(*) AS total FROM userpermissoes WHERE idEmpresa = ? AND idUsuario = ?";

$totalPermissoes = ExSqlNET($sqlTotal, null,
    [
        $idEmpresa,
        $idUsuario
    ]
);

if ($currentPage == "index.php"){
    $currentPage = 'frmHome.php';
    $paginasAceitas = ['frmHome.php'];
}

if (($totalPermissoes[0]['total'] ?? 0) > 0) {

    $paginasAceitas = array_values(array_unique($paginasAceitas));
    $inPag = implode(',', array_fill(0, count($paginasAceitas), '?'));
    $sql = "SELECT 1 FROM userpermissoes WHERE idEmpresa = ? AND idUsuario = ? AND (pagina IN ($inPag) OR pagina = 'index.php')  LIMIT 1";
    $permissao = ExSqlNET($sql,null, array_merge([$idEmpresa, $idUsuario], $paginasAceitas));

    if (empty($permissao)) {
        echo "
        <script>
            alert('Você não possui acesso a esta tela!.');
            window.location.href='/gerencial/Home';
        </script>
        ";
        exit;
    }
}

function podeAcessar($pagina){
    if (
        isset($_SESSION['AdminGeral']) &&
        $_SESSION['AdminGeral'] == 1
    ){
        return true;
    }
    if (
        !isset($_SESSION['permissoes']) ||
        empty($_SESSION['permissoes'])
    ){
        return true;
    }

    return in_array($pagina, $_SESSION['permissoes']);
}
?>