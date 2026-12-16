<?php
require_once __DIR__ . '/../base/connection.php';
require_once  __DIR__ .'/../base/baseFuncoes.php';
require_once  __DIR__ .'/../base/verificaPlano.php';

$idEmpresa = $_SESSION['idEmpresa'];

$listaForcli = ExSqlNET("SELECT Id, Nome, Documento FROM forcli WHERE Inativo = 0 AND idEmpresa = " .$idEmpresa. " ORDER BY Nome ASC LIMIT 50");
$listaServProd = ExSqlNET("SELECT Id, Codigo, Nome, ValorCusto, ValorVenda, SolicitaVeiculo FROM servprod WHERE Inativo = 0 AND idEmpresa = ". $idEmpresa. " ORDER BY Nome ASC LIMIT 50");

$produtosEncontrados = [];
$clientesEncontrados = [];

if (isset($_GET['buscar_clientes']) && $_GET['buscar_clientes'] == 1) {
    header('Content-Type: application/json');
    $termo = trim($_GET['q'] ?? '');
    $idEmpresa = $_SESSION['idEmpresa'];

    $sql = "SELECT Id, Nome, Documento 
            FROM forcli 
            WHERE idEmpresa = ? 
            AND Inativo = 0";
    
    $params = [$idEmpresa];

    if ($termo !== '') {
        $sql .= " AND (Nome LIKE ? OR Documento LIKE ?)";
        $params[] = "%$termo%";
        $params[] = "%$termo%";
    }

    $sql .= " ORDER BY Nome LIMIT 20";

    $clientesEncontrados = ExSqlNET($sql, null, $params);
    echo json_encode($clientesEncontrados ?: []);
    exit;
}

if (isset($_GET['buscar_produtos']) && $_GET['buscar_produtos'] == 1) {
    header('Content-Type: application/json');
    $termo = trim($_GET['q'] ?? '');
    $idEmpresa = $_SESSION['idEmpresa'];

    $sql = "SELECT Id, Codigo, Nome, ValorCusto, ValorVenda, SolicitaVeiculo 
            FROM servprod 
            WHERE idEmpresa = ? 
            AND Inativo = 0";
    
    $params = [$idEmpresa];

    if ($termo !== '') {
        $sql .= " AND (Nome LIKE ? OR Codigo LIKE ?)";
        $params[] = "%$termo%";
        $params[] = "%$termo%";
    }

    $sql .= " ORDER BY Nome LIMIT 20";

    $produtosEncontrados = ExSqlNET($sql, null, $params);
    echo json_encode($produtosEncontrados ?: []);
    exit;
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['usuario_id'])) {
    header("Location: Login");
    exit;
}

/* ── Enviar pedido por WhatsApp ou e-mail (registra no CRM + PDF do pedido) ── */
if (in_array($_POST['acao'] ?? '', ['whatsPedido', 'emailPedido'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $idE = (int)$_SESSION['idEmpresa']; $idU = (int)$_SESSION['usuario_id']; $idM = (int)($_POST['id'] ?? 0);
        $r = ($_POST['acao'] === 'whatsPedido')
            ? pedidoEnviaWhats($idE, $idU, $idM, $_POST['mensagem'] ?? '', !empty($_POST['anexarPdf']), $_POST['destino'] ?? '')
            : pedidoEnviaEmail($idE, $idU, $idM, $_POST['assunto'] ?? '', $_POST['mensagem'] ?? '', !empty($_POST['anexarPdf']), $_POST['destino'] ?? '');
    } catch (\Throwable $e) { $r = ['ok' => false, 'erro' => 'Erro: ' . $e->getMessage()]; }
    echo json_encode($r, JSON_UNESCAPED_UNICODE); exit;
}

$id = $_GET['id'] ?? null;

/* Vendedores (comissão) */
comissaoMigracao();
$listaVendedores = vendedoresLista($_SESSION['idEmpresa']);
$vendedorPadrao  = vendedorDoUsuario($_SESSION['idEmpresa'], $_SESSION['usuario_id']);

if ($id) {
    $dados = ExSqlNET(
        "SELECT *,
        movimento.Id As idMovimento,
        c.Nome As ForcliNome,
        c.id As ForcliId,
        c.Documento As ForcliDoc,
        p.Nome As PagadorNome,
        p.id As PagadorId,
        p.Documento As PagadorDoc,
        movimento.Obs,
        user.id As idUser,
        user.Nome as NomeUsuario,
        movimento.DataAlt As DataAltPedido,
        vd.Nome As VendedorNome
        
         FROM movimento
         LEFT JOIN vendedor vd on vd.id = movimento.idVendedor AND vd.idEmpresa = movimento.idEmpresa
         LEFT JOIN forcli c on c.id = movimento.Forcli
         LEFT JOIN forcli p on p.id = movimento.ForcliRepasse
         LEFT JOIN user on user.id = movimento.idUser
         WHERE movimento.id = ?
           AND movimento.idEmpresa = ?",
        null,
        [$id, $_SESSION['idEmpresa']]
    );

    $dados = $dados[0] ?? null; // pega o registro
    $Alterando = true;

    $dadosItens = ExSqlNET(
        "SELECT *
         FROM movimentoitem
         WHERE ControleMovimento = ?
           AND idEmpresa = ?",
        null,
        [$dados['idMovimento'], $_SESSION['idEmpresa']]
    );

} else {
    $Alterando = false;
}

/* Envio do pedido (WhatsApp / e-mail): só com pedido salvo e o canal configurado no CRM */
$waPedidoOk = false; $emPedidoOk = false; $envModelos = ['whatsapp' => [], 'email' => []]; $waVars = []; $waTelefone = ''; $emDestino = '';
if ($Alterando && !empty($dados)) {
    try {
        $cfgEnv = configEmpresa($_SESSION['idEmpresa']);
        $waPedidoOk = whatsEmpresaConfigurado($cfgEnv);
        $emPedidoOk = emailEmpresaConfigurado($cfgEnv);
        if ($waPedidoOk || $emPedidoOk) {
            foreach (ExSqlNET("SELECT id, Nome, Canal, Assunto, Mensagem FROM crm_modelos
                                WHERE (idEmpresa=? OR ModeloSistema=1 OR Publico=1) AND Inativo=0
                                ORDER BY (idEmpresa=?) DESC, Nome", null, [$_SESSION['idEmpresa'], $_SESSION['idEmpresa']]) as $m) {
                $item = ['id' => (int)$m['id'], 'nome' => trim($m['Nome']), 'assunto' => (string)$m['Assunto'], 'msg' => (string)$m['Mensagem']];
                if (in_array($m['Canal'], ['whatsapp', 'ambos'], true)) $envModelos['whatsapp'][] = $item;
                if (in_array($m['Canal'], ['email', 'ambos'], true))    $envModelos['email'][]    = $item;
            }
            $pv  = pedidoVariaveis($_SESSION['idEmpresa'], $dados['idMovimento']);
            $cli = crmDadosClientes($_SESSION['idEmpresa'], [(int)$dados['ForcliId']])[(int)$dados['ForcliId']] ?? [];
            $emp = ExSqlNET("SELECT Nome FROM empresa WHERE id=?", null, [$_SESSION['idEmpresa']])[0]['Nome'] ?? '';
            $waTelefone = (string)($cli['Telefone'] ?? '');
            $emDestino  = (string)($cli['Email'] ?? '');
            $waVars = ($pv['mapa'] ?? []) + [
                '{{nome}}' => (string)($cli['Nome'] ?? ''), '{{primeiro_nome}}' => trim(explode(' ', trim($cli['Nome'] ?? ''))[0] ?? ''),
                '{{empresa}}' => (string)$emp, '{{documento}}' => (string)($cli['Documento'] ?? ''),
                '{{telefone}}' => $waTelefone, '{{email}}' => $emDestino,
            ];
        }
    } catch (\Throwable $e) { $waPedidoOk = $emPedidoOk = false; }
}

$msgRetorno =  '';
$tipoMsg = '';

$dadosCadastro = [];
$dadosCadastro['Data'] = $_POST['data'] ?? null;; 
$dadosCadastro['Status'] = $_POST['statusPedido'] ?? null;; 
$dadosCadastro['CondPgto'] = $_POST['CondPgto'] ?? ($_POST['condPgto'] ?? null); 
$dadosCadastro['Forcli'] = $_POST['clienteId'] ?? null;; 

// $dadosCadastro['ForcliRepasse'] = $_POST['pagadorId'] ?? 0;; 
$dadosCadastro['ForcliRepasse'] = !empty($_POST['pagadorId']) 
    ? (int) $_POST['pagadorId'] 
    : 0;
    

$dadosCadastro['PlacaVeiculo'] = $_POST['veiculo_placa'] ?? null;; 
$dadosCadastro['ModeloVeiculo'] = $_POST['veiculo_modelo'] ?? null;; 
$dadosCadastro['CorVeiculo'] = $_POST['veiculo_cor'] ?? null;; 
$dadosCadastro['id'] = $id;
$dadosCadastro['idEmpresa'] = $_SESSION['idEmpresa']  ?? null;

// $dadosCadastro['DataPgto'] = $_POST['dataPgto'] ?? null;
// $dadosCadastro['DataPgto'] = (!empty($_POST['dataPgto']) && $_POST['statusPedido'] == 1)
//     ? $_POST['dataPgto']
//     : null;

if ($dadosCadastro['Status'] == 1) {

    if (!empty($_POST['dataPgto'])) {
        $dadosCadastro['DataPgto'] = $_POST['dataPgto'];
    } else {
        $dadosCadastro['DataPgto'] = date('Y-m-d H:i:s');
    }

} else {
    $dadosCadastro['DataPgto'] = null;
}

    
$dadosCadastro['Obs'] = $_POST['obs'] ?? " ";
$dadosCadastro['idUser'] = $_SESSION['usuario_id']  ?? 0;
$dadosCadastro['StatusProcesso'] = $_POST['statusProcesso'] ?? null;; 
$dadosCadastro['idVendedor'] = (int)($_POST['vendedorId'] ?? 0) ?: null;
$__cv = trim((string)($_POST['comissaoValor'] ?? ''));
$__cp = trim((string)($_POST['comissaoPerc'] ?? ''));
$dadosCadastro['ComissaoValor'] = $__cv === '' ? null : round((float)$__cv, 2);          // enviado em formato 123.45
$dadosCadastro['ComissaoPerc']  = ($__cv === '' || $__cp === '') ? null : round((float)$__cp, 2);
if ($dadosCadastro['idVendedor'] && !in_array($dadosCadastro['idVendedor'], array_map('intval', array_column(vendedoresLista($_SESSION['idEmpresa'], false), 'id')), true)) {
    $dadosCadastro['idVendedor'] = null;   // vendedor de outra empresa: ignora
}

// if (!empty($dadosCadastro['DataPgto'])) {

//     if (strlen($dadosCadastro['DataPgto']) == 10) {
//         $dadosCadastro['DataPgto'] .= ' ' . date('H:i:s');
//     }

// } else {
//     $dadosCadastro['DataPgto'] = date('Y-m-d H:i:s');
// }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['salvar']) || isset($_POST['excluir'])) {
 
    try {
        
        if($dadosCadastro['Forcli'] == ""){
          $_SESSION['mensagem_erro'] = "Necessário informar cliente no pedido!";
            header('Location: Pedidos');
            exit;
        }
        
        if ($Alterando === false){ //CADASTRANDO
            unset($_SESSION['idGerado']);
            $retorno = Movimento($dadosCadastro, "CADASTRAR");
            if ($retorno !== "" || empty($_SESSION['idGerado'])) {
                $_SESSION['mensagem_erro'] = "Erro ao cadastrar o pedido. Erro -> " . ($retorno instanceof Throwable ? $retorno->getMessage() : $retorno);
                header('Location: Pedido');
                exit;
            }
            $itens = json_decode($_POST['itens'] ?? '[]', true);
            $idGerado = $_SESSION['idGerado'];
            // file_put_contents(__DIR__ . '/../logs/frmLancamentoCadastrar.txt', print_r($itens , true) . "\n", FILE_APPEND);
            $retornoItens = "";
    
            // Se existir itens
            if (!empty($itens)) {

                foreach ($itens as $item) {

                    $dadosItem = [
                        'ControleMovimento' => $idGerado,
                        'ServProd' => $item['idProduto'],
                        'Descricao' => $item['descricao'],
                        'Qtd' => $item['qtd'],
                        'Valor' => $item['valor'],
                        'ValorCusto' => $item['valorCusto'],
                        'TotalItem' => $item['total'],
                        'idEmpresa' => $_SESSION['idEmpresa']
                    ];

                    $retornoItens = MovimentoItem($dadosItem, "CADASTRAR");

                    if ($retornoItens != "") {
                        $msgRetorno = "Erro ao cadastrar o Item do Movimento. Erro -> " . $retornoItens;
                        $_SESSION['mensagem_erro'] = $msgRetorno;
                        header('Location: Pedido');
                        exit;
                    }
                }
            }

            $dadosCadastro['ControleOrigem'] = $idGerado;
            $dadosCadastro['Descricao'] = "LUCRO VENDA PEDIDO";
    
            $SomaItens = ExSqlNET(
                "SELECT SUM(TotalItem) AS Total FROM movimentoitem 
                where ControleMovimento = ".$idGerado." AND idEmpresa = ".$idEmpresa,
            null);
            
            $SomaCusto = ExSqlNET(
                "SELECT SUM(ValorCusto * Qtd) AS Total 
                 FROM movimentoitem
                 WHERE idEmpresa = ?
                 AND ControleMovimento = ?",
            null,
            [$idEmpresa, $idGerado]
            );
            
            $SomaCusto = $SomaCusto[0] ?? null; 
            $SomaItens = $SomaItens[0] ?? null; 

            $retornoCC = "";
            if(($SomaItens['Total'] ?? 0) > 0){ //Só cadastra se tiver valor nos itens

              //  if($dadosCadastro['Status'] == 1 ){  // SE JÁ FOI PAGO
              
                    $dadosCadastro['Valor'] = $SomaItens['Total'] ?? 0;
                     $dadosCadastro['Valor'] =  $dadosCadastro['Valor'] - $SomaCusto['Total'] ?? 0;
                     
                    $dadosCadastro['ValorPgto'] = $SomaItens['Total'] ?? 0;
                    $dadosCadastro['ValorPgto'] =  $dadosCadastro['ValorPgto'] - $SomaCusto['Total'] ?? 0;
                    
                    // $dadosCadastro['Valor'] = $SomaItens['Total'] ?? 0;
                    // $dadosCadastro['ValorPgto'] = $SomaItens['Total'] ?? 0;

                    //$dadosCadastro['DataPgto'] = $dadosCadastro['Data'];
                    // $dadosCadastro['DataPgto']  = $dadosCadastro['DataPgto']  . ' ' . date('H:i:s');

                    $dadosCadastro['Data'] = date('Y-m-d H:i:s');
                    $dadosCadastro['UserAlt'] = $_SESSION['usuario_id'];
                    $dadosCadastro['TipoMov'] = "ENTRADA";
                    $dadosCadastro['CaixaGeral'] = 0;
                    $dadosCadastro['TipoDespesa'] = 1;
                    $dadosCadastro['idForcli'] = 0;
                    $dadosCadastro['idServProd'] = 0;

                    $dadosCadastro['idUser'] = $_SESSION['usuario_id']  ?? 0;

                    // if ($_POST['statusPedido'] != 3 && $_POST['statusPedido'] != 2 &&
                    //     $_POST['statusPedido'] != 4){
                            
                        if ($_POST['statusPedido'] != 3 && 
                        $_POST['statusPedido'] != 4){
                            
                        
                        $retornoCC = MovimentoCC($dadosCadastro, "CADASTRAR");
                    }//DÉBITO E ORÇAMENTO E DÉBITO PAGO
                    
                    
               // }
            }

            if ($retornoCC === "") {
                $tipoMsg = "success";
                $msgRetorno = "Movimento cadastrado com sucesso!";        
            }else{
                $tipoMsg = "error";
                $msgRetorno = "Erro ao cadastrar movimento CONTA CORRENTE, contate o administrador! Erro -> " . $retornoCC;
                $_SESSION['mensagem_erro'] = $msgRetorno;
                header('Location: Pedidos');
                exit;
            }

            // Comissão do vendedor como saída no boletim de caixa (se o vendedor tiver tipo de despesa)
            $erroCom = comissaoLancaCaixa($idEmpresa, $idGerado, $_SESSION['usuario_id'] ?? 0, isset($_POST['comissaoCaixa']) && $_POST['comissaoCaixa'] !== '' ? (float)$_POST['comissaoCaixa'] : null);
            if ($erroCom !== "") $_SESSION['mensagem_erro'] = "Pedido salvo, mas houve erro ao lançar a comissão no caixa: " . $erroCom;

            // Se chegou aqui → sucesso
            if ($retorno === "") {

                $_SESSION['mensagem_sucesso'] = "Movimento cadastrado com sucesso!";
                header('Location: Pedidos');
                exit;

            } else {

                $_SESSION['mensagem_erro'] = "Erro ao cadastrar Movimento -> " . $retorno;
            }
            
            if ($retornoItens === "" ) {
                $msgRetorno = "Movimento cadastrado com sucesso!";
                $tipoMsg = "success";
                $_SESSION['mensagem_sucesso'] = $msgRetorno;
                header('Location: Pedidos');
                exit;

            } else {
                // $msgRetorno = "Erro ao cadastrar o Movimento. Erro -> ". $retornoItens . $retorno;
                $tipoMsg = "error";
                $_SESSION['mensagem_erro'] = $msgRetorno;
            }

        }else if ($Alterando === true && isset($_POST['salvar'])){ //ALTERANDO
                
            $dadosCadastro['id'] = $id;
            $dadosCadastro['idEmpresa'] = $_SESSION['idEmpresa'];
            
            $retorno = Movimento($dadosCadastro, "ATUALIZAR");
            $retornoItensExcluir = MovimentoItem($dadosCadastro, "EXCLUIR");
            
            $dadosCadastro['ControleOrigem'] = $id;
            $retornoCC = MovimentoCC($dadosCadastro, "EXCLUIR");

            $itens = json_decode($_POST['itens'] ?? '[]', true);
            // $idGerado = $_SESSION['idGerado'];

            // file_put_contents(__DIR__ . '/../logs/frmLancamentoAtualizar.txt', print_r($dadosCadastro , true) . "\n", FILE_APPEND);

            // Se existir itens
            if (!empty($itens)) {

                foreach ($itens as $item) {

                    $dadosItem = [
                        'ControleMovimento' => $id,
                        'ServProd' => $item['idProduto'],
                        'Descricao' => $item['descricao'],
                        'Qtd' => $item['qtd'],
                        'ValorCusto' => $item['valorCusto'],
                        'Valor' => $item['valor'],
                        'TotalItem' => $item['total'],
                        'idEmpresa' => $_SESSION['idEmpresa']
                    ];

                    $retornoItens = MovimentoItem($dadosItem, "CADASTRAR");

                    if ($retornoItens != "") {
                        $msgRetorno = "Erro ao cadastrar o Item do Movimento. Erro -> " . $retornoItens;
                        $_SESSION['mensagem_erro'] = $msgRetorno;
                        header('Location: Pedidos');
                        exit;
                    }
                }
            }

            $dadosCadastro['ControleOrigem'] = $id;
            $dadosCadastro['Descricao'] = "LUCRO VENDA PEDIDO";
    
            $SomaItens = ExSqlNET(
                "SELECT SUM(TotalItem) AS Total FROM movimentoitem 
                where ControleMovimento = ".$id." AND idEmpresa = ".$idEmpresa,
            null);

            $SomaCusto = ExSqlNET(
                "SELECT SUM(ValorCusto * Qtd) AS Total 
                 FROM movimentoitem
                 WHERE idEmpresa = ?
                 AND ControleMovimento = ?",
            null,
            [$idEmpresa, $id]
            );
            
            $SomaItens = $SomaItens[0] ?? null;
            $SomaCusto = $SomaCusto[0] ?? null; 

            $retornoCC = "";
            if(($SomaItens['Total'] ?? 0) > 0){ //Só grava movimento conta corrente se valor dos itens for > 0

                // if($dadosCadastro['Status'] == 1 ){  // SE ESTÁ COMO PAGO
                   
                    $dadosCadastro['Valor'] = $SomaItens['Total'] ?? 0;
                     $dadosCadastro['Valor'] =  $dadosCadastro['Valor'] - $SomaCusto['Total'] ?? 0;
                     
                    $dadosCadastro['ValorPgto'] = $SomaItens['Total'] ?? 0;
                    $dadosCadastro['ValorPgto'] =  $dadosCadastro['ValorPgto'] - $SomaCusto['Total'] ?? 0;
                   
                   
                    // $dadosCadastro['Valor'] = $SomaItens['Total'] ?? 0;
                    // $dadosCadastro['ValorPgto'] = $SomaItens['Total'] ?? 0;

                    //$dadosCadastro['DataPgto'] = $dadosCadastro['Data'];
                    // $dadosCadastro['DataPgto']  = $dadosCadastro['DataPgto']  . ' ' . date('H:i:s');
                    // $dadosCadastro['Data'] = date('Y-m-d H:i:s');
                    $dadosCadastro['Data'] = $dadosCadastro['Data'] . ' ' . date('H:i:s');
                    
                    $dadosCadastro['UserAlt'] = $_SESSION['usuario_id'];
                    $dadosCadastro['TipoMov'] = "ENTRADA";
                    $dadosCadastro['CaixaGeral'] = 0;
                    $dadosCadastro['TipoDespesa'] = 1;
                    $dadosCadastro['idForcli'] = 0;
                    $dadosCadastro['idServProd'] = 0;
                    
                    // if ($_POST['statusPedido'] != 3 && $_POST['statusPedido'] != 2 &&
                    //     $_POST['statusPedido'] != 4){
                        if ($_POST['statusPedido'] != 3 &&
                        $_POST['statusPedido'] != 4){
                            
                        $retornoCC = MovimentoCC($dadosCadastro, "CADASTRAR");
                    }//DÉBITO E ORÇAMENTO
                    
                // }

            }

            // Comissão do vendedor como saída no boletim de caixa (o EXCLUIR acima já removeu a anterior)
            $erroCom = comissaoLancaCaixa($idEmpresa, $id, $_SESSION['usuario_id'] ?? 0, isset($_POST['comissaoCaixa']) && $_POST['comissaoCaixa'] !== '' ? (float)$_POST['comissaoCaixa'] : null);
            if ($erroCom !== "") $_SESSION['mensagem_erro'] = "Pedido salvo, mas houve erro ao lançar a comissão no caixa: " . $erroCom;

            if ($retorno === "") {

                $_SESSION['mensagem_sucesso'] = "Movimento atualizado com sucesso!";
                header('Location: Pedidos');
                exit;

            } else {
                unset($_SESSION['mensagem_sucesso']);
                $tipoMsg = "error";
                $_SESSION['mensagem_erro'] = "Erro ao atualizar Movimento-> " . $retorno;
                header('Location: Pedidos');
                exit;
            }
            
            if ($retornoItens === "" && $retorno === "" && $retornoCC === "") {
                $msgRetorno = "Movimento atualizado com sucesso!" . $retorno ;
                $tipoMsg = "success";
                $_SESSION['mensagem_sucesso'] = $msgRetorno;
                header('Location: Pedidos');
                exit;

            } else {
                $tipoMsg = "error";
                unset($_SESSION['mensagem_sucesso']);
                $_SESSION['mensagem_erro'] = $msgRetorno;
            }

        }else if(isset($_POST['excluir'])){ //EXCLUINDO 
            $dadosCadastro['ControleOrigem'] = $id;
            $retorno = Movimento($dadosCadastro, "EXCLUIR");
            $retornoItens = MovimentoItem($dadosCadastro, "EXCLUIR");
            $retornoCC = MovimentoCC($dadosCadastro, "EXCLUIR");

            if ($retorno === "" && $retornoItens === "" && $retornoCC === "") {
                $msgRetorno = "Movimento excluído com sucesso!";
                $_SESSION['mensagem_sucesso'] = $msgRetorno;
                $tipoMsg = "success";
                header('Location: Pedidos');
                exit;
            } else {
                $msgRetorno = "Erro ao excluir o Movimento. Erro -> ". $retorno. $retornoItens;
                $tipoMsg = "error";
            }
        }
    } catch (Exception $e) {

        $msgRetorno = "Erro: " . $e->getMessage();
        $tipoMsg = "error";
        $_SESSION['mensagem_+'] = $msgRetorno;
    }
}

?>

<?php $pageTitle = $Alterando ? 'Editar Pedido #'.$dados['Codigo'] : 'Novo Pedido'; require_once __DIR__ . '/../base/pageHeader.php'; ?>
<body>
<?php require_once __DIR__ . '/../base/navbarUser.php'; ?>

<style>
/* ── frmLancamento — estilos específicos ─────────────────── */
.tabela-itens { width:100%; border-collapse:collapse; }
.tabela-itens th { padding:10px 12px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:var(--text-muted); background:var(--surface-2); border-bottom:2px solid var(--border); text-align:left; }
.tabela-itens td { padding:10px 12px; border-bottom:1px solid var(--border); vertical-align:middle; font-size:13px; }
.tabela-itens tbody tr:hover { background:var(--surface-2); }
.tabela-itens input[type="text"], .tabela-itens input[type="number"] { background:transparent; border:1px solid var(--border); border-radius:var(--radius-sm); padding:4px 8px; width:90px; font-size:13px; color:var(--text); }
.tabela-itens input:focus { outline:none; border-color:var(--accent); }
.total-geral-row { background:var(--surface-2); }
.total-geral-row td { font-weight:700; border-top:2px solid var(--border); }
.badge-status-pedido { font-size:13px; padding:4px 12px; }
/* Campo cliente/pagador */
.ad-lookup > input { cursor:pointer; }
.ped-grid-pessoas { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:14px; }
.ped-grid-pessoas > *, .ped-grid-pessoas .ad-lookup { min-width:0; }
.ped-com { margin-top:14px; padding:12px; border:1px solid var(--accent-border); border-radius:12px; background:var(--accent-soft); }
.ped-com-top { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px; }
.ped-com-top > span { font-size:12.5px; font-weight:700; color:var(--text); }
.ped-com-top > span i { color:var(--accent); }
.ped-com-seg { display:flex; border:1px solid var(--border); border-radius:8px; overflow:hidden; background:var(--surface); }
.ped-com-seg button { border:0; background:transparent; padding:4px 12px; font:inherit; font-size:12px; font-weight:800; color:var(--text-muted); cursor:pointer; }
.ped-com-seg button.on { background:var(--accent); color:#fff; }
.ped-com-info { font-size:11.5px; color:var(--text-muted); margin-top:6px; line-height:1.45; }
.ped-com-info b { color:var(--text); }
.ped-com-info a { color:var(--accent-dark); font-weight:700; cursor:pointer; }
.ped-com.manual { border-color:var(--accent); }
.ped-com-linha { display:flex; align-items:center; gap:8px; }
.ped-com-eq { font-size:11px; color:var(--text-muted); }
.ped-com-conv { flex:1; min-width:0; height:38px; display:flex; align-items:center; justify-content:flex-end; padding:0 10px; border-radius:8px;
    background:var(--surface); border:1px dashed var(--accent-border); font-size:15px; font-weight:800; color:var(--accent-dark); white-space:nowrap; }
.ped-com.off { opacity:.6; }
.ped-com-in { position:relative; flex:1; min-width:0; }
.ped-com-in span { position:absolute; left:10px; top:50%; transform:translateY(-50%); font-size:12px; font-weight:700; color:var(--text-muted); }
.ped-com-in input { width:100%; height:38px; padding:0 10px 0 34px; border:1px solid var(--border); border-radius:var(--radius-sm,8px); background:var(--surface); color:var(--text); font:inherit; font-size:13px; text-align:right; }
.ped-com-in input:focus { outline:none; border-color:var(--accent); box-shadow:0 0 0 3px var(--accent-soft); }
.ped-com-in input::placeholder { text-align:left; font-size:12px; }
.ped-grid-pessoas .ad-lookup > input { min-width:0; width:100%; }
@media (max-width: 1000px) { .ped-grid-pessoas { grid-template-columns:repeat(2, minmax(0,1fr)); } }
@media (max-width: 640px)  { .ped-grid-pessoas { grid-template-columns:1fr; } }
/* Veículo card — aparece condicionalmente */
#dadosVeiculo { transition:all .2s; }
/* ── Visual do cadastro (cards com cabeçalho tingido, laranja) ── */
.pedido-layout { display:grid; grid-template-columns:minmax(0,1fr) 330px; gap:20px; align-items:start; }
.pedido-side { position:sticky; top:24px; }
@media (max-width: 1100px) { .pedido-layout { grid-template-columns:1fr; } .pedido-side { position:static; } }
.pedido-form .card { padding:0; overflow:hidden; border:1px solid var(--border); box-shadow:var(--shadow-sm); border-radius:var(--radius-md); background:var(--surface); }
.pedido-form .card > .card-header { margin:0; padding:14px 20px; background:var(--header-tint, var(--accent-soft)); border-bottom:1px solid var(--accent-border); display:flex; align-items:center; justify-content:space-between; gap:10px; }
.pedido-form .card > .card-header .card-title { font-size:14px; font-weight:700; color:var(--text); display:flex; align-items:center; gap:10px; margin:0; }
.pedido-form .card > .card-header .card-title i { width:30px; height:30px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center; background:var(--accent); color:#fff !important; font-size:13px; box-shadow:0 4px 10px -4px var(--accent); }
.pedido-form .card > :not(.card-header) { margin:18px 20px; }
.pedido-form .card > textarea { width:calc(100% - 40px); }
.pedido-form .card > div[style*="overflow-x"] { margin:0; }
.pedido-form .card > div[style*="text-align:right"] { margin:0; padding:14px 20px !important; background:var(--surface-2); border-top:1px solid var(--border) !important; }
.tabela-itens th { background:var(--surface-2); }
.tabela-itens th:first-child, .tabela-itens td:first-child { padding-left:20px; }
.itens-vazio { display:none; padding:30px 20px; text-align:center; color:var(--text-muted); font-size:13px; }
.itens-vazio i { display:block; font-size:28px; color:var(--accent); opacity:.55; margin-bottom:8px; }
#tabelaItens:not(:has(tbody tr)) + .itens-vazio { display:block; }
.pedido-form .card > .btn-block { width:calc(100% - 40px); }
.resumo-card > .card-header { background:var(--brand-grad, var(--accent)) !important; border-bottom:0 !important; }
.resumo-card > .card-header .card-title { color:#fff !important; }
.resumo-card > .card-header .card-title i { background:rgba(255,255,255,.22) !important; box-shadow:none !important; }
.resumo-card #resumoTotal { font-size:30px !important; letter-spacing:-.02em; }
.pedido-form .form-label { font-weight:600; }
.btn-remover { width:32px; height:32px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; border:1px solid var(--border); background:var(--surface); color:var(--text-muted); cursor:pointer; transition:var(--transition); }
.btn-remover:hover { background:var(--danger-soft); color:var(--danger); border-color:var(--danger-border); }
.tabela-itens .linhaTotal { font-weight:700; color:var(--text); }
</style>

<div class="page-content">

    <!-- ── Page header ── -->
    <div class="page-header">
        <div class="page-header-left">
            <?php if ($Alterando): ?>
            <h1>
                <i class="fa-solid fa-cart-shopping" style="color:var(--accent);"></i>
                Pedido #<?= $dados['Codigo'] ?>
            </h1>
            <p>
                <?php if (!empty($dados['NomeUsuario'])): ?>
                <i class="fa-regular fa-user"></i>
                <?= htmlspecialchars($dados['NomeUsuario']) ?> &bull;
                <?= date('d/m/Y H:i', strtotime($dados['DataAltPedido'])) ?>
                <?php endif; ?>
            </p>
            <?php else: ?>
            <h1><i class="fa-solid fa-plus" style="color:var(--accent);"></i> Novo Pedido</h1>
            <p>Registre um novo pedido de serviço ou venda</p>
            <?php endif; ?>
        </div>
        <div class="page-header-actions">
            <a href="Pedidos" class="btn btn-outline">
                <i class="fa-solid fa-arrow-left"></i> Voltar
            </a>
            <?php if ($Alterando): ?>
            <a href="Pedido/Imprimir?id=<?= $id ?>" target="_blank" class="btn btn-outline">
                <i class="fa-solid fa-print"></i> Gerar PDF
            </a>
            <?php endif; /* botões de envio: visíveis também no cadastro, desabilitados até salvar */ ?>
            <button type="button" <?= $Alterando ? '' : 'disabled title="Salve o pedido para poder enviar"' ?> class="btn btn-email-ped" onclick="abrirEnvioPedido('email')">
                <i class="fa-solid fa-envelope"></i> Enviar por e-mail
            </button>
            <button type="button" <?= $Alterando ? '' : 'disabled title="Salve o pedido para poder enviar"' ?> class="btn btn-whats" onclick="abrirEnvioPedido('whatsapp')">
                <i class="fa-brands fa-whatsapp"></i> Enviar por WhatsApp
            </button>
            <?php if ($Alterando): ?>
            <button type="button" class="btn btn-danger" onclick="confirmarExclusaoPedido()">
                <i class="fa-solid fa-trash"></i> Excluir
            </button>
            <?php endif; ?>
            <button type="submit" form="formPedido" name="salvar" class="btn btn-accent" onclick="return prepararEnvio()">
                <i class="fa-solid fa-floppy-disk"></i> Salvar Pedido
            </button>
        </div>
    </div>

    <!-- ── Alertas ── -->
    <?php if ($msgRetorno): ?>
    <div class="alert alert-<?= $tipoMsg === 'success' ? 'success' : 'danger' ?> mb-4">
        <i class="fa-solid fa-<?= $tipoMsg === 'success' ? 'circle-check' : 'circle-xmark' ?>"></i>
        <?= htmlspecialchars($msgRetorno) ?>
    </div>
    <?php endif; ?>

    <form method="post" id="formPedido" class="pedido-form">
    <input type="hidden" name="itens" id="itens">
    <?php if ($Alterando): ?><input type="hidden" name="excluir" id="flagExcluir" value="1" disabled><?php endif; ?>

    <!-- ── Layout 2 colunas: form esq + resumo dir ── -->
    <div class="pedido-layout">

        <!-- Coluna esquerda: dados + itens -->
        <div>

            <!-- Card 1: Dados do Pedido -->
            <div class="card mb-4">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-clipboard-list text-accent"></i> Dados do Pedido</div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;">
                    <div class="form-group mb-0">
                        <label class="form-label">Data</label>
                        <input type="date" name="data" id="data" class="form-control"
                               value="<?= $Alterando ? date('Y-m-d', strtotime($dados['Data'])) : date('Y-m-d') ?>">
                    </div>
                    <div class="form-group mb-0" id="dataPagamentoContainer">
                        <label class="form-label">Data Pagamento</label>
                        <input type="date" name="dataPgto" id="dataPgto" class="form-control"
                               value="<?= $Alterando && !empty($dados['DataPgto']) ? date('Y-m-d', strtotime($dados['DataPgto'])) : '' ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Status</label>
                        <select id="statusPedido" name="statusPedido" class="form-control" onchange="atualizarStatus()">
                            <option value="1" <?= $Alterando && $dados['Status']==1 ? 'selected' : '' ?>>Pago</option>
                            <option value="0" <?= !$Alterando || $dados['Status']==0 ? 'selected' : '' ?>>Em Aberto</option>
                            <option value="2" <?= $Alterando && $dados['Status']==2 ? 'selected' : '' ?>>Orçamento</option>
                            <option value="3" <?= $Alterando && $dados['Status']==3 ? 'selected' : '' ?>>Débito</option>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Cond. Pagamento</label>
                        <select name="CondPgto" id="condPgto" class="form-control">
                            <option value="1" <?= $Alterando && $dados['CondPgto']==1 ? 'selected' : '' ?>>Dinheiro</option>
                            <option value="2" <?= $Alterando && $dados['CondPgto']==2 ? 'selected' : '' ?>>Pix</option>
                            <option value="3" <?= $Alterando && $dados['CondPgto']==3 ? 'selected' : '' ?>>Cartão Crédito</option>
                            <option value="4" <?= $Alterando && $dados['CondPgto']==4 ? 'selected' : '' ?>>Cartão Débito</option>
                            <option value="5" <?= $Alterando && $dados['CondPgto']==5 ? 'selected' : '' ?>>Cheque</option>
                            <option value="6" <?= $Alterando && $dados['CondPgto']==6 ? 'selected' : '' ?>>30 Dias</option>
                            <option value="7" <?= $Alterando && $dados['CondPgto']==7 ? 'selected' : '' ?>>60 Dias</option>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Processo</label>
                        <select id="statusProcesso" name="statusProcesso" class="form-control">
                            <option value="0" <?= $Alterando && $dados['StatusProcesso']==0 ? 'selected' : '' ?>>—</option>
                            <option value="1" <?= $Alterando && $dados['StatusProcesso']==1 ? 'selected' : '' ?>>Em Andamento</option>
                            <option value="2" <?= $Alterando && $dados['StatusProcesso']==2 ? 'selected' : '' ?>>Concluído</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Card 2: Cliente + Pagador -->
            <div class="card mb-4">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-user text-accent"></i> Cliente, Responsável e Vendedor</div>
                </div>
                <div class="ped-grid-pessoas">
                    <div class="form-group mb-0">
                        <label class="form-label">Cliente *</label>
                        <input type="hidden" id="clienteId" name="clienteId"
                               value="<?= $Alterando ? ($dados['ForcliId'] ?? '') : '' ?>">
                        <input type="hidden" id="clienteDoc" name="clienteDoc">
                        <div class="ad-lookup">
                            <input type="text" id="clienteNome" name="clienteNome"
                                   value="<?= $Alterando ? htmlspecialchars($dados['ForcliNome'] ?? '') : '' ?>"
                                   placeholder="Clique para pesquisar..." onclick="abrirModal('cliente')" readonly>
                            <button type="button" title="Limpar" onclick="limparLookup('cliente')"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModal('cliente')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <div class="form-group mb-0 responsavel-box" id="responsavelBox">
                        <label class="form-label">Responsável pela Dívida</label>
                        <input type="hidden" id="pagadorId" name="pagadorId"
                               value="<?= $Alterando ? ($dados['PagadorId'] ?? '') : '' ?>">
                        <div class="ad-lookup">
                            <input type="text" id="pagadorNome" name="pagadorNome"
                                   value="<?= $Alterando ? htmlspecialchars($dados['PagadorNome'] ?? '') : '' ?>"
                                   placeholder="Mesmo que cliente" onclick="abrirModal('pagador')" readonly>
                            <button type="button" title="Limpar" onclick="limparLookup('pagador')"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="abrirModal('pagador')"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>
                    </div>
                    <?php
                        $vendIdAtual   = $Alterando ? (int)($dados['idVendedor'] ?? 0) : (int)($vendedorPadrao['id'] ?? 0);
                        $vendNomeAtual = $Alterando ? ($dados['VendedorNome'] ?? '') : ($vendedorPadrao['Nome'] ?? '');
                    ?>
                    <div class="form-group mb-0">
                        <label class="form-label"><i class="fa-solid fa-user-tie"></i> Vendedor</label>
                        <input type="hidden" id="vendedorId" name="vendedorId" value="<?= $vendIdAtual ?: '' ?>">
                        <div class="ad-lookup">
                            <input type="text" id="vendedorNome" value="<?= htmlspecialchars($vendNomeAtual) ?>"
                                   placeholder="<?= $listaVendedores ? 'Clique para escolher...' : 'Nenhum vendedor cadastrado' ?>" onclick="pesquisarVendedor()" readonly>
                            <button type="button" title="Limpar" onclick="document.getElementById('vendedorId').value='';document.getElementById('vendedorNome').value='';comAtualiza();"><i class="fa-solid fa-xmark"></i></button>
                            <button type="button" class="ad-lookup-search" title="Pesquisar" onclick="pesquisarVendedor()"><i class="fa-solid fa-magnifying-glass"></i></button>
                        </div>

                    </div>
                </div>
            </div>

            <!-- Card 3: Itens / Serviços -->
            <div class="card mb-4">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-box text-accent"></i> Produtos / Serviços</div>
                    <button type="button" class="btn btn-accent btn-sm" onclick="abrirModal('produto')">
                        <i class="fa-solid fa-plus"></i> Adicionar
                    </button>
                </div>
                <div style="overflow-x:auto;">
                    <table class="tabela-itens" id="tabelaItens" name="tabelaItens">
                        <thead>
                            <tr>
                                <th>Descrição</th>
                                <th style="width:70px;">Qtd</th>
                                <th style="width:120px;">Custo</th>
                                <th style="width:120px;">Venda</th>
                                <th style="width:110px;">Total</th>
                                <th style="width:40px;"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                    <div class="itens-vazio"><i class="fa-solid fa-box-open"></i>Nenhum item adicionado — clique em <strong>Adicionar</strong> para incluir produtos ou serviços.</div>
                </div>
                <div style="text-align:right;padding:12px 0 0;border-top:2px solid var(--border);margin-top:4px;">
                    <span style="font-size:13px;color:var(--text-muted);">Total Geral:</span>
                    <span id="totalGeral" style="font-size:22px;font-weight:800;color:var(--accent);margin-left:8px;">R$ 0,00</span>
                </div>
            </div>

            <!-- Card 4: Veículo (aparece quando produto exige) -->
            <div id="dadosVeiculo" class="card mb-4" style="display:none;">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-car text-accent"></i> Dados do Veículo</div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;">
                    <div class="form-group mb-0" style="grid-column:span 1;">
                        <label class="form-label">Modelo</label>
                        <input type="text" id="veiculo_modelo" name="veiculo_modelo" class="form-control"
                               placeholder="Ex: GOL, CORSA, CIVIC"
                               value="<?= $Alterando ? htmlspecialchars($dados['ModeloVeiculo'] ?? '') : '' ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Cor</label>
                        <select name="veiculo_cor" id="veiculo_cor" class="form-control">
                            <option value="">—</option>
                            <?php foreach (['Amarelo','Azul','Bege','Branco','Cinza','Prata','Preto','Verde','Vermelho','Laranja','Roxo'] as $cor): ?>
                            <option value="<?= $cor ?>" <?= $Alterando && $dados['CorVeiculo']==$cor ? 'selected' : '' ?>>
                                <?= strtoupper($cor) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group mb-0">
                        <label class="form-label">Placa</label>
                        <input type="text" id="veiculo_placa" name="veiculo_placa" class="form-control"
                               placeholder="ABC1D23" style="text-transform:uppercase;"
                               value="<?= $Alterando ? htmlspecialchars($dados['PlacaVeiculo'] ?? '') : '' ?>">
                    </div>
                </div>
            </div>

            <!-- Card 5: Observação -->
            <div class="card mb-4">
                <div class="card-header">
                    <div class="card-title"><i class="fa-regular fa-comment-dots text-accent"></i> Observação</div>
                </div>
                <textarea name="obs" id="obs" rows="3" class="form-control"
                          placeholder="Observações internas sobre este pedido..."><?= $Alterando ? htmlspecialchars($dados['Obs'] ?? '') : '' ?></textarea>
            </div>

        </div><!-- /coluna esquerda -->

        <!-- Coluna direita: resumo financeiro -->
        <div class="pedido-side">
            <div class="card resumo-card">
                <div class="card-header">
                    <div class="card-title"><i class="fa-solid fa-chart-pie text-accent"></i> Resumo</div>
                </div>

                <?php if ($Alterando): ?>
                <div style="margin-bottom:16px;">
                    <div class="kpi-label">Status atual</div>
                    <div style="margin-top:6px;">
                        <?php
                        $sBadge = match((int)$dados['Status']) {
                            1 => ['badge-success','Pago'],
                            2 => ['badge-primary','Orçamento'],
                            3 => ['badge-warning','Débito'],
                            4 => ['badge-muted','Débito Pago'],
                            default => ['badge-warning','Em Aberto'],
                        };
                        ?>
                        <span class="badge badge-status-pedido <?= $sBadge[0] ?>"><?= $sBadge[1] ?></span>
                    </div>
                </div>
                <hr class="divider">
                <?php endif; ?>

                <div style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">Total do pedido</div>
                <div id="resumoTotal" style="font-size:28px;font-weight:800;color:var(--accent);">R$ 0,00</div>

                <?php
                    $comPercIni = ($Alterando && isset($dados['ComissaoPerc']) && $dados['ComissaoPerc'] !== null) ? (float)$dados['ComissaoPerc'] : null;
                    $comValIni  = ($Alterando && isset($dados['ComissaoValor']) && $dados['ComissaoValor'] !== null) ? (float)$dados['ComissaoValor'] : null;
                ?>
                <div class="ped-com" id="pedCom">
                    <div class="ped-com-top">
                        <span><i class="fa-solid fa-hand-holding-dollar"></i> Comissão do vendedor</span>
                        <div class="ped-com-seg">
                            <button type="button" data-t="perc" onclick="comTipo('perc')">%</button>
                            <button type="button" data-t="reais" onclick="comTipo('reais')">R$</button>
                        </div>
                    </div>
                    <div class="ped-com-linha">
                        <div class="ped-com-in"><span id="comPrefixo">%</span>
                            <input type="text" id="comEntrada" inputmode="decimal" autocomplete="off" oninput="comDigitou()">
                        </div>
                        <i class="fa-solid fa-equals ped-com-eq"></i>
                        <div class="ped-com-conv" id="comConv">—</div>
                    </div>
                    <div class="ped-com-info" id="comInfo"></div>
                    <input type="hidden" name="comissaoValor" id="comissaoValor">
                    <input type="hidden" name="comissaoPerc" id="comissaoPerc">
                    <input type="hidden" name="comissaoCaixa" id="comissaoCaixa"><!-- R$ exibido no campo: é o que vai para o boletim de caixa -->
                </div>

                <div style="margin-top:16px;padding-top:14px;border-top:1px solid var(--border);">
                    <div style="font-size:12px;color:var(--text-muted);margin-bottom:4px;">Itens adicionados</div>
                    <div id="resumoItens" style="font-size:20px;font-weight:700;color:var(--text);">0</div>
                </div>

                <hr class="divider">

                <button type="submit" form="formPedido" name="salvar" class="btn btn-accent btn-block btn-lg"
                        onclick="return prepararEnvio()" style="margin-bottom:10px;">
                    <i class="fa-solid fa-floppy-disk"></i> Salvar Pedido
                </button>
                <?php if ($Alterando): ?>
                <a href="Pedido/Imprimir?id=<?= $id ?>" target="_blank" class="btn btn-outline btn-block">
                    <i class="fa-solid fa-print"></i> Gerar PDF
                </a>
                <?php endif; /* botões de envio: visíveis também no cadastro, desabilitados até salvar */ ?>
                <button type="button" <?= $Alterando ? '' : 'disabled title="Salve o pedido para poder enviar"' ?> class="btn btn-block btn-whats btn-whats-destaque" style="margin-top:8px;" onclick="abrirEnvioPedido('whatsapp')">
                    <i class="fa-brands fa-whatsapp"></i> Enviar pedido no WhatsApp
                </button>
                <button type="button" <?= $Alterando ? '' : 'disabled title="Salve o pedido para poder enviar"' ?> class="btn btn-block btn-email-ped" style="margin-top:8px;" onclick="abrirEnvioPedido('email')">
                    <i class="fa-solid fa-envelope"></i> Enviar por e-mail
                </button>
            </div>
        </div><!-- /coluna direita -->

    </div><!-- /grid 2 colunas -->
    </form>

</div><!-- /page-content -->

<?php require_once __DIR__ . '/../base/footer.php'; ?>

<script>
        // const clientes = <?= json_encode($listaForcli) ?>;
        // const produtos = <?= json_encode($listaServProd) ?>;
        const clientes = <?= json_encode($clientesEncontrados) ?>;
        const produtos = <?= json_encode($produtosEncontrados) ?>;

        let tipoModal = '';

    function prepararEnvio() {

        if (!validarPedido()) return false;

        let itens = [];

        document.querySelectorAll('#tabelaItens tbody tr').forEach(tr => {

            let nome = tr.children[0].innerText;
            let qtd = tr.querySelector('.qtd').value;
            let valorCustoTexto = tr.querySelector('.valorCustoItem').value;
            let valorCusto = moedaParaNumero(valorCustoTexto);
            let valorTexto = tr.querySelector('.valorItem').value;
            let valor = moedaParaNumero(valorTexto);
            let totalTexto = tr.querySelector('.linhaTotal').innerText;
            let total = moedaParaNumero(totalTexto);
            let itemId = tr.dataset.itemId || 0;
            let produtoId = tr.dataset.produtoId || 0;

            itens.push({
                idProduto: produtoId,
                id: itemId,
                descricao: nome,
                qtd: qtd,
                valorCusto: valorCusto,
                valor: valor,
                total: total,
                solicitaVeiculo: tr.dataset.veiculo || 0
            });

        });

        document.getElementById('itens').value = JSON.stringify(itens);

        return true;
    }
    
    function fmtBRL(v) {
        return 'R$ ' + (parseFloat(v) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function abrirModal(tipo) {
        tipoModal = tipo;
        if (tipo === 'produto') {
            AdSearch.open({
                title: 'Selecionar Produto / Serviço',
                subtitle: 'Digite para filtrar pelo nome ou código',
                icon: 'fa-box',
                placeholder: 'Buscar produto ou serviço...',
                avatar: false,
                source: function (termo) {
                    return fetch('Pedido?buscar_produtos=1&q=' + encodeURIComponent((termo || '').toLowerCase()))
                        .then(function (r) { return r.json(); })
                        .then(function (d) { return Array.isArray(d) ? d : []; });
                },
                columns: [
                    { key: 'Nome', label: 'Produto / Serviço', main: true },
                    { key: 'SolicitaVeiculo', label: 'Veículo', width: '90px', align: 'center',
                      render: function (v) { return parseInt(v || 0) ? '<span class="badge badge-accent"><i class="fa-solid fa-car"></i></span>' : ''; } },
                    { key: 'ValorVenda', label: 'Valor', width: '130px', align: 'right',
                      render: function (v) { return '<strong>' + fmtBRL(v) + '</strong>'; } }
                ],
                subKey: 'Codigo',
                searchKeys: ['Nome', 'Codigo'],
                onSelect: function (p) {
                    selecionarProduto(p.Id, p.Codigo || '', p.Nome || '',
                        parseFloat(p.ValorCusto ?? 0), parseFloat(p.ValorVenda ?? 0), parseInt(p.SolicitaVeiculo ?? 0));
                }
            });
            return;
        }
        AdSearch.open({
            title: tipo === 'cliente' ? 'Selecionar Cliente' : 'Selecionar Responsável pela Dívida',
            subtitle: 'Digite para filtrar pelo nome ou documento',
            icon: tipo === 'cliente' ? 'fa-user' : 'fa-hand-holding-dollar',
            placeholder: 'Buscar por nome ou CPF/CNPJ...',
            source: function (termo) {
                return fetch('Pedido?buscar_clientes=1&q=' + encodeURIComponent((termo || '').toLowerCase()))
                    .then(function (r) { return r.json(); })
                    .then(function (d) { return Array.isArray(d) ? d : []; });
            },
            columns: [
                { key: 'Nome', label: 'Nome', main: true },
                { key: 'Documento', label: 'CPF/CNPJ', width: '170px' }
            ],
            searchKeys: ['Nome', 'Documento'],
            onSelect: function (c) { selecionarCliente(c.Id != null ? c.Id : c.id, c.Nome || ''); }
        });
    }

    function fecharModal() { if (window.AdSearch) AdSearch.close(); }

    var vendedoresData = <?= json_encode(array_map(function($v){ return ['id'=>(int)$v['id'],'Nome'=>$v['Nome'],'Perc'=>number_format((float)$v['PercComissao'],2,',','.').'%','PercNum'=>(float)$v['PercComissao']]; }, $listaVendedores)) ?>;
    /* ── Comissão do pedido: em % ou R$. Automática (% do vendedor) até o usuário alterar ── */
var COM = { tipo: <?= ($comValIni !== null && $comPercIni === null) ? "'reais'" : "'perc'" ?>, manual: <?= $comValIni !== null ? 'true' : 'false' ?>,
            percIni: <?= $comPercIni !== null ? json_encode($comPercIni) : 'null' ?>, valIni: <?= $comValIni !== null ? json_encode($comValIni) : 'null' ?> };
function comNum(v){ v=String(v||'').trim(); if(!v) return null; v=v.replace(/\./g,'').replace(',','.'); var n=parseFloat(v); return isNaN(n)?null:n; }
function comFmt(n,c){ return Number(n||0).toLocaleString('pt-BR',{minimumFractionDigits:c===undefined?2:c,maximumFractionDigits:2}); }
function comTotal(){ var t=document.getElementById('totalGeral'); return comNum((t?t.innerText:'').replace(/[^\d,.-]/g,'')) || 0; }
function comVendedor(){ var id=parseInt(document.getElementById('vendedorId').value||0); return vendedoresData.find(function(v){ return v.id===id; }) || null; }
function comTipo(t){
    var e=document.getElementById('comEntrada'), tot=comTotal(), atual=comNum(e.value);
    if(t===COM.tipo) return;
    if(atual!==null){ // converte o valor digitado para o outro formato
        if(t==='reais') e.value=comFmt(tot*atual/100); else e.value=tot>0?comFmt(atual/tot*100).replace(/,00$/,''):'';
    }
    COM.tipo=t; comAtualiza(true);
}
function comDigitou(){
    var e=document.getElementById('comEntrada');
    if(COM.tipo==='reais'){ var d=e.value.replace(/\D/g,'').replace(/^0+(?=\d)/,'').slice(0,11); if(d){ while(d.length<3) d='0'+d; e.value=d.slice(0,-2).replace(/\B(?=(\d{3})+(?!\d))/g,'.')+','+d.slice(-2);} else e.value=''; }
    else { var v=e.value.replace(/\./g,',').replace(/[^\d,]/g,''), p=v.split(','); v=p[0].slice(0,3)+(p.length>1?','+p.slice(1).join('').slice(0,2):''); if(comNum(v)>100) v='100'; e.value=v; }
    COM.manual = true;   // apagou o campo = sem comissão (não volta para a automática sozinho)
    comAtualiza(true);
}
function comVoltarAuto(){ COM.manual=false; COM.tipo='perc'; document.getElementById('comEntrada').value=''; comAtualiza(); }
function comAtualiza(digitando){
    var box=document.getElementById('pedCom'); if(!box) return;
    var e=document.getElementById('comEntrada'), info=document.getElementById('comInfo'), tot=comTotal(), v=comVendedor();
    box.querySelectorAll('.ped-com-seg button').forEach(function(b){ b.classList.toggle('on', b.dataset.t===COM.tipo); });
    document.getElementById('comPrefixo').textContent = COM.tipo==='reais' ? 'R$' : '%';
    e.disabled = !v; box.classList.toggle('off', !v); box.classList.toggle('manual', COM.manual && !!v);
    if(!v){ document.getElementById('comConv').textContent='—'; e.value=''; info.innerHTML='Escolha o vendedor para informar a comissão.'; document.getElementById('comissaoValor').value=''; document.getElementById('comissaoPerc').value=''; document.getElementById('comissaoCaixa').value=''; return; }
    if(!COM.manual && !digitando){ // sugere o % do cadastro do vendedor
        e.value = COM.tipo==='perc' ? comFmt(v.PercNum).replace(/,00$/,'') : comFmt(tot*v.PercNum/100);
    }
    var n=comNum(e.value), reais=null, perc=null;
    if(n!==null){ if(COM.tipo==='reais'){ reais=n; perc=tot>0?n/tot*100:null; } else { perc=n; reais=Math.round(tot*n)/100; } }
    // mostra sempre o valor convertido: digitou % -> R$; digitou R$ -> %
    document.getElementById('comConv').textContent = n===null ? '—' :
        (COM.tipo==='perc' ? 'R$ '+comFmt(reais) : (perc!==null ? comFmt(perc)+'%' : 'sem itens'));
    if(!COM.manual){
        info.innerHTML='Automática pelo cadastro do vendedor (usa o % da meta se ele bater).';
        document.getElementById('comissaoValor').value=''; document.getElementById('comissaoPerc').value='';
    } else {
        info.innerHTML = 'Valor manual. <a onclick="comVoltarAuto()">Usar automática</a>';
        document.getElementById('comissaoValor').value = reais!==null ? reais.toFixed(2) : '0.00';
        document.getElementById('comissaoPerc').value  = (COM.tipo==='perc' && perc!==null) ? perc.toFixed(2) : '';
        if(n===null) info.innerHTML = 'Sem comissão neste pedido (nada será lançado no caixa). <a onclick="comVoltarAuto()">Usar automática</a>';
    }
    document.getElementById('comissaoCaixa').value = reais!==null ? reais.toFixed(2) : '0.00';
}
document.addEventListener('DOMContentLoaded', function(){
    var e=document.getElementById('comEntrada'); if(!e) return;
    if(COM.manual) e.value = COM.tipo==='perc' ? comFmt(COM.percIni).replace(/,00$/,'') : comFmt(COM.valIni);
    var t=document.getElementById('totalGeral'); if(t) new MutationObserver(function(){ comAtualiza(); }).observe(t,{childList:true,characterData:true,subtree:true});
    ['vendedorNome'].forEach(function(id){ var x=document.getElementById(id); if(x) new MutationObserver(function(){ comAtualiza(); }).observe(x,{attributes:true}); });
    setTimeout(comAtualiza, 300);
});
function pesquisarVendedor() {
        if (!vendedoresData.length) {
            AdConfirm.open({ variant:'accent', icon:'fa-user-tie', title:'Nenhum vendedor cadastrado',
                message:'Cadastre os vendedores na tela Comissões / Metas para vinculá-los aos pedidos.',
                confirmText:'Cadastrar vendedores', cancelText:'Agora não',
                onConfirm:function(){ window.location.href='/gerencial/Comissoes?aba=vendedores'; } });
            return;
        }
        AdSearch.open({
            title: 'Selecionar vendedor', subtitle: 'A comissão do pedido vai para este vendedor', icon: 'fa-user-tie',
            placeholder: 'Buscar vendedor...', items: vendedoresData,
            columns: [{ key: 'Nome', label: 'Vendedor', main: true }, { key: 'Perc', label: 'Comissão', width: '110px' }],
            searchKeys: ['Nome'],
            onSelect: function (v) { document.getElementById('vendedorId').value = v.id; document.getElementById('vendedorNome').value = v.Nome; comAtualiza(); }
        });
    }

    function limparLookup(tipo) {
        if (tipo === 'cliente') {
            document.getElementById('clienteId').value = '';
            document.getElementById('clienteNome').value = '';
        } else {
            document.getElementById('pagadorId').value = '';
            document.getElementById('pagadorNome').value = '';
        }
    }

    function verificarVeiculoObrigatorio() {

        let linhas = document.querySelectorAll('#tabelaItens tbody tr');

        let precisaVeiculo = false;

        linhas.forEach(linha => {
            if (linha.dataset.veiculo == "1") {
                precisaVeiculo = true;
            }
        });

        let box = document.getElementById('dadosVeiculo');

        if (precisaVeiculo) {
            box.style.display = 'block';
        } else {
            box.style.display = 'none';
        }
    }

    function selecionarCliente(id, nome) {
        if (tipoModal === 'cliente') {
            document.getElementById('clienteId').value = id;
            document.getElementById('clienteNome').value = nome;

            const status = document.getElementById('statusPedido').value;
            if (status === '0') {
                document.getElementById('pagadorId').value = id;
                document.getElementById('pagadorNome').value = nome;

                document.getElementById('responsavelBox').style.display = 'block';
            }

        } else { // pagador
            document.getElementById('pagadorId').value = id;
            document.getElementById('pagadorNome').value = nome;
        }

        fecharModal();
    }

    function selecionarProduto(id, codigo, nome, valorCusto, valor, solicitaVeiculo) {

        let tbody = document.querySelector('#tabelaItens tbody');
        let linha = `
        <tr 
            data-produto-id="${id}" 
            data-item-id="0" 
            data-veiculo="${solicitaVeiculo}"
        >

            <td>${nome}</td>

            <td>
                <input type="number"
                    class="qtd"
                    value="1"
                    min="1"
                    onchange="atualizarLinha(this)">
            </td>

            <td>
                <input type="text"
                    class="valorCustoItem"
                    value="${formatarMoeda(valorCusto)}"
                    oninput="mascaraMoeda(this)"
                    onchange="atualizarLinha(this)">
            </td>
            
            <td>
                <input type="text"
                    class="valorItem"
                    value="${formatarMoeda(valor)}"
                    oninput="mascaraMoeda(this)"
                    onchange="atualizarLinha(this)">
            </td>

            <td class="linhaTotal">
                ${formatarMoeda(valor)}
            </td>

            <td>
                <button class="btn-remover" type="button"
                    onclick="removerLinha(this)" title="Remover item"><i class="fa-solid fa-trash-can"></i></button>
            </td>

        </tr>`;


        //tbody.innerHTML += linha;
        tbody.insertAdjacentHTML('beforeend', linha);

        calcularTotal();
        verificarVeiculoObrigatorio();
        fecharModal();
    }

    function moedaParaNumero(valor) {
        if (!valor) return 0;

        return parseFloat(
            valor
                .replace(/\s/g, '')
                .replace(/\./g, '')
                .replace(',', '.')
        ) || 0;
    }


    function mascaraMoeda(campo) {

        let valor = campo.value.replace(/\D/g, '');

        if (valor === '') {
            campo.value = '0,00';
            return;
        }

        valor = (parseInt(valor) / 100).toFixed(2) + '';
        valor = valor.replace('.', ',');
        valor = valor.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        campo.value = valor;
    }

    function atualizarLinha(input) {

        let linha = input.closest('tr');
        let qtd = parseFloat(linha.querySelector('.qtd').value) || 0;
        let valorCustoTexto = linha.querySelector('.valorCustoItem').value;
        let valorCusto = moedaParaNumero(valorCustoTexto);
        let valorTexto = linha.querySelector('.valorItem').value;
        let valor = moedaParaNumero(valorTexto);
        let total = qtd * valor;

        linha.querySelector('.linhaTotal').innerText =
            total.toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });

        calcularTotal();
    }


    function removerLinha(btn) {
        btn.closest('tr').remove();
        calcularTotal();
        verificarVeiculoObrigatorio();
    }

    function validarPedido() {

        let box = document.getElementById('dadosVeiculo');

        if (box.style.display === 'block') {

            let modelo = document.querySelector('[name="veiculo_modelo"]').value;
            let placa = document.querySelector('[name="veiculo_placa"]').value;

        }

        return true;
    }

    function calcularTotal() {

        let totalGeral = 0;

        document.querySelectorAll('.linhaTotal').forEach(td => {

            let valorTexto = td.innerText;

            let valor = parseFloat(
                valorTexto
                    .replace(/\./g, '')  
                    .replace(',', '.')  
            ) || 0;

            totalGeral += valor;
        });

        document.getElementById('totalGeral').innerText =
            totalGeral.toLocaleString('pt-BR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });

        // Atualiza o card de resumo lateral
        var rt = document.getElementById('resumoTotal');
        if (rt) rt.innerText = 'R$ ' + totalGeral.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        var ri = document.getElementById('resumoItens');
        if (ri) ri.innerText = document.querySelectorAll('#tabelaItens tbody tr').length;
    }


    document.getElementById('statusPedido').addEventListener('change', function() {

        let status = this.value;
        let box = document.getElementById('responsavelBox');
        let pagadorId = document.getElementById('pagadorId').value;
        let alterando = <?= $Alterando ? 'true' : 'false' ?>;

        let dataPagamentoContainer = document.getElementById('dataPagamentoContainer');

        if (status === '0') {

            box.style.display = 'block';

 
            if (!pagadorId) {
                let clienteId = document.getElementById('clienteId').value;
                let clienteNome = document.getElementById('clienteNome').value;

                if (clienteId && clienteNome) {
                    document.getElementById('pagadorId').value = clienteId;
                    document.getElementById('pagadorNome').value = clienteNome;
                }
            }

            dataPagamentoContainer.style.display = 'none';
            document.getElementById('dataPgto').value = '';

        } else if (status === '1') {
          
            dataPagamentoContainer.style.display = 'block';

            if (pagadorId) {
                box.style.display = 'block';
            } else {
                box.style.display = 'none';
                document.getElementById('pagadorId').value = '';
                document.getElementById('pagadorNome').value = '';
            }

        } else {

            box.style.display = 'none';
            document.getElementById('pagadorId').value = '';
            document.getElementById('pagadorNome').value = '';
            dataPagamentoContainer.style.display = 'none';
            document.getElementById('dataPgto').value = '';
        }

    });

    function formatarCampoMoeda(campo) {

        let valor = campo.value;
        valor = valor.replace(/[^\d,]/g, '');
        let numero = parseFloat(valor.replace(',', '.'));
        if (isNaN(numero)) numero = 0;

        campo.value = numero.toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }


    function formatarMoeda(valor) {
        return parseFloat(valor).toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function adicionarItemExistente(idProduto, nome, qtd, valorCusto, valor, solicitaVeiculo, idItemBanco = 0) {

        let tbody = document.querySelector('#tabelaItens tbody');

        let total = qtd * valor;

        let linha = `
            <tr 
                data-produto-id="${idProduto}" 
                data-item-id="${idItemBanco}" 
                data-veiculo="${solicitaVeiculo || 0}"
            >

                <td>${nome}</td>

                <td>
                    <input type="number"
                        class="qtd"
                        value="${qtd}"
                        min="1"
                        onchange="atualizarLinha(this)">
                </td>

                <td>
                    <input type="text"
                        class="valorCustoItem"
                        value="${formatarMoeda(valorCusto)}"
                        oninput="mascaraMoeda(this)"
                        onchange="atualizarLinha(this)">
                </td>


                <td>
                    <input type="text"
                        class="valorItem"
                        value="${formatarMoeda(valor)}"
                        oninput="mascaraMoeda(this)"
                        onchange="atualizarLinha(this)">
                </td>

                <td class="linhaTotal">
                    ${formatarMoeda(total)}
                </td>

                <td>
                    <button class="btn-remover"
                        type="button"
                        onclick="removerLinha(this)" title="Remover item"><i class="fa-solid fa-trash-can"></i></button>
                </td>
            </tr>`;

        tbody.insertAdjacentHTML('beforeend', linha);
    }

    const itensExistentes = <?= json_encode($dadosItens ?? []) ?>;

    document.addEventListener("DOMContentLoaded", function() {

        const statusSelect = document.getElementById('statusPedido');
        const box = document.getElementById('responsavelBox');

        if (!statusSelect || !box) {
            console.log("Elemento não encontrado");
            return;
        }

        function atualizarResponsavel() {

            let status = statusSelect.value;
            let pagadorId = document.getElementById('pagadorId').value;
            let alterando = <?= $Alterando ? 'true' : 'false' ?>;

            if (status === '0') {
                box.style.display = 'block';
            } else {
                if (alterando && pagadorId) {
                    box.style.display = 'block';
                } else {
                    box.style.display = 'none';
                }
            }
        }
     
        atualizarResponsavel();

        // ===== CARREGAR ITENS EXISTENTES =====
        if (itensExistentes && itensExistentes.length > 0) {

            itensExistentes.forEach(item => {

                adicionarItemExistente(
                    item.ServProd || item.IdServProd || 0,   // id produto (ajuste se nome diferente)
                    item.Descricao || item.Nome || '',      // nome
                    parseFloat(item.Qtd || 1),              // quantidade
                    parseFloat(item.ValorCusto || item.ValorCusto || 0), // valorCusto
                    parseFloat(item.ValorUnitario || item.Valor || 0), // valor
                    item.SolicitaVeiculo || 0               // flag veículo
                );

            });

            calcularTotal();
            verificarVeiculoObrigatorio();
        }

        // ===== MOSTRAR VEÍCULO SE JÁ EXISTIR DADOS =====
        const modelo = document.getElementById('veiculo_modelo').value;
        const placa = document.getElementById('veiculo_placa').value;

        if (modelo || placa) {
            document.getElementById('dadosVeiculo').style.display = 'block';
        }

    });
    
    const dataPagamentoContainer = document.getElementById('dataPagamentoContainer');

    function atualizarStatus() {
        
        let statusSelect = document.getElementById('statusPedido');
        let status = statusSelect.value;
    
        let box = document.getElementById('responsavelBox');
        let pagadorIdEl = document.getElementById('pagadorId');
        let pagadorNomeEl = document.getElementById('pagadorNome');
        let dataPagamentoContainer = document.getElementById('dataPagamentoContainer');
        let dataPgto = document.getElementById('dataPgto');
    
        let pagadorId = pagadorIdEl.value;
    
        if (status === '0') { 
            box.style.display = 'block';
    
            dataPagamentoContainer.style.display = 'none';
            dataPgto.value = '';
            dataPgto.removeAttribute('required');
    
            if (!pagadorId) {
                let clienteId = document.getElementById('clienteId').value;
                let clienteNome = document.getElementById('clienteNome').value;
    
                if (clienteId && clienteNome) {
                    pagadorIdEl.value = clienteId;
                    pagadorNomeEl.value = clienteNome;
                }
            }
    
        } else if (status === '1') { 
    
            dataPagamentoContainer.style.display = 'block';
            dataPgto.setAttribute('required', 'required');
    
            if (pagadorId) {
                box.style.display = 'block';
            } else {
                box.style.display = 'none';
                pagadorIdEl.value = '';
                pagadorNomeEl.value = '';
            }
    
        } else {
    
            box.style.display = 'none';
            pagadorIdEl.value = '';
            pagadorNomeEl.value = '';
    
            dataPagamentoContainer.style.display = 'none';
            dataPgto.value = '';
            dataPgto.removeAttribute('required');
        }
    }

    window.addEventListener('DOMContentLoaded', atualizarStatus);

    function confirmarExclusaoPedido() {
        AdConfirm.open({
            title: 'Excluir pedido?',
            message: 'Esta ação não pode ser desfeita.',
            details: [['Pedido', '#<?= $Alterando ? (int)$dados['Codigo'] : '' ?>'], ['Cliente', document.getElementById('clienteNome').value || '—'], ['Total', document.getElementById('totalGeral').innerText]],
            confirmText: 'Excluir',
            variant: 'danger',
            onConfirm: function () {
                var f = document.getElementById('flagExcluir');
                if (f) f.disabled = false;
                document.getElementById('formPedido').submit();
            }
        });
    }

</script>


<!-- Estilo dos botões de envio aqui na própria página: não depende de cache do CSS -->
<style>
    .btn.btn-whats { background:#25D366; border:1px solid #25D366; color:#fff; font-weight:700; box-shadow:0 4px 14px rgba(37,211,102,.35); }
    .btn.btn-whats i { color:#fff; font-size:1.15em; }
    .btn.btn-whats:hover, .btn.btn-whats:focus { background:#1EBE5A; border-color:#1EBE5A; color:#fff; box-shadow:0 6px 18px rgba(37,211,102,.45); }
    .btn.btn-whats:disabled, .btn.btn-email-ped:disabled { opacity:.55; cursor:not-allowed; box-shadow:none; animation:none; }
    .btn-whats-destaque { padding-top:12px; padding-bottom:12px; font-size:15px; animation: waPulse 2.4s ease-out 3; }
    @keyframes waPulse { 0%{box-shadow:0 0 0 0 rgba(37,211,102,.55);} 70%{box-shadow:0 0 0 12px rgba(37,211,102,0);} 100%{box-shadow:0 0 0 0 rgba(37,211,102,0);} }
    .btn.btn-email-ped { background:var(--surface); border:1px solid var(--border); color:var(--text); }
    .btn.btn-email-ped i { color:var(--accent); }
    .btn.btn-email-ped:hover { border-color:var(--accent); background:var(--primary-soft); color:var(--text); }
    #envPedidoModal .modal-icon.wa, #envPedCfgModal .modal-icon.wa { background:#25D366; color:#fff; }
    .env-ped-grid { display:grid; grid-template-columns:1fr 240px; gap:12px; }
    .env-ped-check { display:flex; align-items:center; gap:8px; margin-top:12px; font-weight:600; cursor:pointer; }
    .env-ped-check i { color:var(--danger,#dc2626); }
    .env-ped-info { margin-top:12px; font-size:13px; }
    #envPedMsg { font-family:inherit; resize:vertical; }
    .env-ped-ret { display:none; margin-top:14px; padding:12px 14px; border-radius:10px; font-size:13px; font-weight:600; border:1px solid; }
    .env-ped-ret.ok { display:block; background:var(--success-soft); color:var(--success); border-color:var(--success-border); }
    .env-ped-ret.err { display:block; background:var(--danger-soft); color:var(--danger); border-color:var(--danger-border); }
    .env-ped-ret a { color:inherit; text-decoration:underline; }
    @media (max-width:640px){ .env-ped-grid{ grid-template-columns:1fr; } }
</style>
<?php if ($Alterando && !empty($dados)): ?>

<!-- ══ Modal: canal de envio ainda não configurado ══ -->
<div class="modal-backdrop" id="envPedCfgModal">
    <div class="modal-box">
        <button type="button" class="modal-close" onclick="AdModal.close('envPedCfgModal')"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon" id="envCfgIcone"><i class="fa-brands fa-whatsapp"></i></div>
            <div><div class="modal-title" id="envCfgTitulo">Configure o WhatsApp</div>
                 <div class="modal-subtitle">Falta só um passo para enviar pedidos aos seus clientes</div></div>
        </div>
        <div class="modal-body">
            <p id="envCfgTexto" style="margin:0 0 12px;"></p>
            <div class="alert alert-info env-ped-info"><i class="fa-solid fa-headset"></i>
                <span>Precisa de ajuda? Fale com o suporte AutoDoc:
                    <a href="https://wa.me/5551995392177" target="_blank"><b>WhatsApp (51) 99539-2177</b></a> ou
                    <a href="mailto:autodocva@gmail.com"><b>autodocva@gmail.com</b></a>.</span></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="AdModal.close('envPedCfgModal')">Fechar</button>
            <a href="CRM" class="btn btn-accent" id="envCfgBtn"><i class="fa-solid fa-gear"></i> Configurar agora</a>
        </div>
    </div>
</div>

<!-- ══ Modal: enviar pedido (WhatsApp ou e-mail) ══ -->
<div class="modal-backdrop" id="envPedidoModal">
    <div class="modal-box modal-lg">
        <button type="button" class="modal-close" onclick="AdModal.close('envPedidoModal')"><i class="fa-solid fa-xmark"></i></button>
        <div class="modal-header">
            <div class="modal-icon" id="envPedIcone"><i class="fa-brands fa-whatsapp"></i></div>
            <div><div class="modal-title" id="envPedTitulo">Enviar pedido por WhatsApp</div>
                 <div class="modal-subtitle">Pedido nº <?= (int)$dados['idMovimento'] ?> · <?= htmlspecialchars($dados['ForcliNome'] ?? '') ?></div></div>
        </div>
        <div class="modal-body">
            <div class="env-ped-grid">
                <div>
                    <label class="form-label">Modelo do CRM</label>
                    <select class="form-control" id="envPedModelo" onchange="envPedAplicaModelo()"></select>
                </div>
                <div>
                    <label class="form-label" id="envPedDestinoLbl">WhatsApp do cliente</label>
                    <input type="text" class="form-control" id="envPedDestino">
                </div>
            </div>
            <div id="envPedAssuntoBox" style="display:none;margin-top:12px;">
                <label class="form-label">Assunto</label>
                <input type="text" class="form-control" id="envPedAssunto">
            </div>
            <label class="form-label" style="margin-top:12px;">Mensagem</label>
            <textarea class="form-control" id="envPedMsg" rows="9"></textarea>
            <div class="form-hint">Variáveis do pedido: {{pedido}}, {{data_pedido}}, {{total}}, {{itens}}, {{placa}}, {{veiculo}}, {{status_pedido}} · do cliente: {{primeiro_nome}}, {{nome}}, {{empresa}}</div>
            <label class="env-ped-check"><input type="checkbox" id="envPedPdf" checked> <i class="fa-solid fa-file-pdf"></i> Anexar o PDF do pedido</label>
            <div class="alert alert-info env-ped-info"><i class="fa-solid fa-circle-info"></i> <span id="envPedInfo"></span></div>
            <div class="env-ped-ret" id="envPedRet"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="AdModal.close('envPedidoModal')">Cancelar</button>
            <button type="button" class="btn btn-whats" id="envPedBtn" onclick="enviarPedido()"><i class="fa-brands fa-whatsapp"></i> Enviar</button>
        </div>
    </div>
</div>
<script>
    var ENV_PED = {
        modelos: <?= json_encode($envModelos, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
        vars:    <?= json_encode($waVars, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
        destino: { whatsapp: <?= json_encode($waTelefone, JSON_HEX_TAG) ?>, email: <?= json_encode($emDestino, JSON_HEX_TAG) ?> },
        padrao: {
            whatsapp: { assunto: '', msg: 'Olá {{primeiro_nome}}! Segue o seu pedido nº {{pedido}} de {{data_pedido}}:\n\n{{itens}}\n\n*Total: {{total}}*\n\nQualquer dúvida, é só responder esta mensagem. Equipe {{empresa}}.' },
            email:    { assunto: 'Pedido nº {{pedido}} — {{empresa}}', msg: 'Olá {{primeiro_nome}}!\n\nSegue o seu pedido nº {{pedido}} de {{data_pedido}}:\n\n{{itens}}\n\nTotal: {{total}}\n\nO PDF do pedido está em anexo. Qualquer dúvida, é só responder este e-mail.\n\nAtenciosamente,\nEquipe {{empresa}}' }
        },
        ok: { whatsapp: <?= $waPedidoOk ? 'true' : 'false' ?>, email: <?= $emPedidoOk ? 'true' : 'false' ?> },
        canal: 'whatsapp', estado: {}
    };
    function envPedRender(t){ return String(t||'').replace(/\{\{\s*([a-z_]+)\s*\}\}/gi, function(m,k){ var v=ENV_PED.vars['{{'+k.toLowerCase()+'}}']; return v!=null?v:m; }); }
    function envPedAplicaModelo(){
        var c=ENV_PED.canal, id=document.getElementById('envPedModelo').value, m=null;
        (ENV_PED.modelos[c]||[]).forEach(function(x){ if(String(x.id)===id) m=x; });
        var base = m ? {assunto:m.assunto, msg:m.msg} : ENV_PED.padrao[c];
        document.getElementById('envPedMsg').value = envPedRender(base.msg);
        document.getElementById('envPedAssunto').value = envPedRender(base.assunto || ENV_PED.padrao.email.assunto);
    }
    function abrirEnvioPedido(canal){
        var wa = canal==='whatsapp', $=function(i){return document.getElementById(i);};
        if (!ENV_PED.ok[canal]) {
            $('envCfgTitulo').textContent = wa ? 'Configure o WhatsApp' : 'Configure o e-mail';
            $('envCfgIcone').className = 'modal-icon' + (wa ? ' wa' : '');
            $('envCfgIcone').innerHTML = wa ? '<i class="fa-brands fa-whatsapp"></i>' : '<i class="fa-solid fa-envelope"></i>';
            $('envCfgTexto').textContent = wa
                ? 'Para enviar o pedido com o PDF direto no WhatsApp do cliente, conecte o WhatsApp da sua empresa em CRM → Configurações → WhatsApp.'
                : 'Para enviar o pedido com o PDF por e-mail, configure o e-mail da sua empresa em CRM → Configurações → E-mail.';
            $('envCfgBtn').href = 'CRM?config=' + (wa ? 'whats' : 'email');
            AdModal.open('envPedCfgModal');
            return;
        }
        ENV_PED.canal = canal;
        $('envPedTitulo').textContent = wa ? 'Enviar pedido por WhatsApp' : 'Enviar pedido por e-mail';
        $('envPedIcone').className = 'modal-icon' + (wa ? ' wa' : '');
        $('envPedIcone').innerHTML = wa ? '<i class="fa-brands fa-whatsapp"></i>' : '<i class="fa-solid fa-envelope"></i>';
        $('envPedDestinoLbl').textContent = wa ? 'WhatsApp do cliente' : 'E-mail do cliente';
        $('envPedDestino').placeholder = wa ? '(00) 00000-0000' : 'cliente@email.com';
        $('envPedDestino').type = wa ? 'text' : 'email';
        $('envPedDestino').value = ENV_PED.destino[canal] || '';
        $('envPedAssuntoBox').style.display = wa ? 'none' : '';
        $('envPedInfo').textContent = wa
            ? 'Mensagem livre: a Meta só entrega se o cliente conversou com a empresa nas últimas 24h. O envio fica registrado no CRM → Histórico de Envios.'
            : 'O e-mail sai pela conta configurada no CRM, com o PDF em anexo. O envio fica registrado no CRM → Histórico de Envios.';
        $('envPedBtn').className = wa ? 'btn btn-whats' : 'btn btn-accent';
        $('envPedBtn').innerHTML = wa ? '<i class="fa-brands fa-whatsapp"></i> Enviar' : '<i class="fa-solid fa-paper-plane"></i> Enviar';
        var sel=$('envPedModelo'), h='<option value="">— Mensagem padrão do pedido —</option>';
        (ENV_PED.modelos[canal]||[]).forEach(function(m){ h+='<option value="'+m.id+'">'+AdSearch.esc(m.nome)+'</option>'; });
        sel.innerHTML=h; sel.value='';
        envPedAplicaModelo();
        $('envPedRet').className='env-ped-ret'; $('envPedRet').textContent='';
        AdModal.open('envPedidoModal');
        setTimeout(function(){ $('envPedMsg').focus(); }, 50);
    }
    function enviarPedido(){
        var $=function(i){return document.getElementById(i);}, btn=$('envPedBtn'), box=$('envPedRet'), wa=ENV_PED.canal==='whatsapp';
        var fd=new FormData();
        fd.append('acao', wa ? 'whatsPedido' : 'emailPedido'); fd.append('id','<?= (int)$dados['idMovimento'] ?>');
        fd.append('mensagem',$('envPedMsg').value); fd.append('assunto',$('envPedAssunto').value);
        fd.append('destino',$('envPedDestino').value);
        if($('envPedPdf').checked) fd.append('anexarPdf','1');
        var txt=btn.innerHTML; btn.disabled=true; btn.innerHTML='<i class="fa-solid fa-circle-notch fa-spin"></i> Enviando...';
        box.className='env-ped-ret'; box.textContent='';
        fetch(location.href,{method:'POST',body:fd,credentials:'same-origin'})
            .then(function(r){ if(/\/Login/i.test(r.url)) throw new Error('Sua sessão expirou. Entre novamente no sistema.'); return r.json(); })
            .then(function(r){
                btn.disabled=false; btn.innerHTML=txt;
                var ok=r.ok && !r.aviso;
                box.className='env-ped-ret '+(ok?'ok':'err');
                var msg=r.ok ? ('Enviado para '+r.destino+'. '+(r.aviso||'Acompanhe no CRM → Histórico de Envios.')) : r.erro;
                box.innerHTML='<i class="fa-solid '+(ok?'fa-circle-check':'fa-circle-xmark')+'"></i> '+AdSearch.esc(msg)
                    +(r.idLote?' <a href="CRM?aba=historico&lote='+r.idLote+'" target="_blank">Ver no histórico</a>':'');
            })
            .catch(function(e){ btn.disabled=false; btn.innerHTML=txt; box.className='env-ped-ret err'; box.textContent='Erro de comunicação: '+e.message; });
    }
</script>
<?php endif; ?>

</body>

</html>