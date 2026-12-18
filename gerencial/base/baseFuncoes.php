<?php
require_once 'connection.php'; 
require_once __DIR__ . '/../libs/mail/Exception.php';
require_once __DIR__ . '/../libs/mail/PHPMailer.php';
require_once __DIR__ . '/../libs/mail/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

date_default_timezone_set('America/Sao_Paulo');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

//=================PARA LOG DE ERROS=================
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// ATALHO PARA COMENTAR / DESCOMENTAR = CNTRL + ;
function ExSqlNET($sql, $conn = null, $params = [])
{
    // Se não vier conexão, usa conexão global
    if ($conn === null) {
        global $dbGeralNET;
        $conn = $dbGeralNET;
    }

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

//EXEMPLO DE -------------SELECT-------------
//$dados = ExSqlNET("SELECT * from User");

//PARA TESTE DO EXSQLNET
//echo "<pre>";
//print_r($dados);
//echo "</pre>";

// =====================================================================================================
function retornaProximoCod($tabela){ 
    global $dbGeralNET;

    $idEmpresa = (int) $_SESSION['idEmpresa'];

    $dados = ExSqlNET("SELECT MAX(Codigo) AS Codigo 
                       FROM {$tabela} 
                       WHERE idEmpresa = {$idEmpresa}");

    $dados = $dados[0] ?? null;

    if (!$dados || $dados['Codigo'] === null) {
        return 1;
    }

    $codigoAtual = (int) $dados['Codigo'];

    return $codigoAtual + 1;
}

// =====================================================================================================
function formataValorGravacao($valor){
    if (!empty($valor)) {
        // Remove R$, espaços normais, não-quebráveis e pontos de milhar
        $valor = str_replace(['R$', ' ', '.', "\xc2\xa0"], '', $valor);

        // Troca vírgula decimal por ponto
        $valor = str_replace(',', '.', $valor);

        // Converte para número float
        $valor = floatval($valor);
    } else {
        $valor = 0;
    }
    return $valor;
}

// =====================================================================================================
function Despesa($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){
        $sql = "INSERT INTO `tipodespesa` 
        (idEmpresa, Categoria, Acao, Inativo, Descricao, ValorBase, Codigo, Nome, DataAlt)
        VALUES (:idEmpresa, :Categoria, :Acao, :Inativo, :Descricao, :ValorBase, :Codigo, :Nome,:DataAlt)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Categoria' => $dados['Categoria'],
                ':Acao' => $dados['Acao'],
                ':Inativo' => $dados['Inativo'],
                ':Descricao' => $dados['Descricao'],
                ':ValorBase' => $dados['ValorBase'],
                ':Codigo' => $dados['Codigo'],
                ':Nome' => $dados['Nome'],
                ':DataAlt' => $dataAlt,
                ]
            );

            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){

        $sql = "UPDATE `tipodespesa`
        SET Categoria = :Categoria,
        Acao = :Acao,
        Inativo = :Inativo,
        Descricao = :Descricao,
        ValorBase = :ValorBase,
        Nome = :Nome,
        DataAlt = :DataAlt
        WHERE id = :Id AND idEmpresa = :idEmpresa";

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Categoria' => $dados['Categoria'],
                ':Acao' => $dados['Acao'],
                ':Inativo' => $dados['Inativo'],
                ':Descricao' => $dados['Descricao'],
                ':ValorBase' => $dados['ValorBase'],
                ':Nome' => $dados['Nome'],
                ':Id' => $dados['id'],
                ':DataAlt' => $dataAlt,
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){

        try {
            $sql = "DELETE FROM `tipodespesa` WHERE id = :Id AND idEmpresa = :idEmpresa";;

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
                return ""; 
        } catch (PDOException $e) {
            return $e; 
        }

    }
}

// =====================================================================================================
function Forcli($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');
    $dataCadastro = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

    $sql = "INSERT INTO forcli 
    (idEmpresa, Codigo, Nome, Documento, RazaoSocial, Tipo, TipoDocumento ,Inativo, Email,
    Telefone, DataCadastro, CEP, UF, Bairro, Cidade, Rua, NumeroEndereco, Obs, DataAlt, Grupo,
    EstadoCivil, Profissao, DataNasc, NumeroCNH)
    VALUES 
    (:idEmpresa, :Codigo, :Nome, :Documento, :RazaoSocial, :Tipo, :TipoDocumento,
     :Inativo, :Email, :Telefone, :DataCadastro, :CEP, :UF, :Bairro, :Cidade, 
     :Rua, :NumeroEndereco, :Obs, :DataAlt, :Grupo, :EstadoCivil,
     :Profissao, :DataNasc, :NumeroCNH)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Codigo' => $dados['Codigo'],
                ':Nome' => $dados['Nome'],
                ':Documento' => $dados['Documento'],
                ':RazaoSocial' => $dados['RazaoSocial'],
                ':Tipo' => $dados['Tipo'],
                ':TipoDocumento' => $dados['TipoDocumento'],
                ':Inativo' => $dados['Inativo'],
                ':Email' => $dados['Email'],
                ':Telefone' => $dados['Telefone'],
                ':DataCadastro' => $dados['DataCadastro'],
                ':CEP' => $dados['CEP'],
                ':UF' => $dados['UF'],
                ':Bairro' => $dados['Bairro'],
                ':Cidade' => $dados['Cidade'],
                ':Rua' => $dados['Rua'],
                ':NumeroEndereco' => $dados['NumeroEndereco'],
                ':Obs' => $dados['Obs'],
                ':Grupo' => $dados['Grupo'],
                ':EstadoCivil' => $dados['EstadoCivil'],
                ':Profissao' => $dados['Profissao'],
                ':DataNasc' => $dados['DataNasc'],
                ':NumeroCNH' => $dados['NumeroCNH'],
                ':DataAlt' => $dataAlt,
                ]
            );

            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){

        $sql = "UPDATE  `forcli` SET
            idEmpresa = :idEmpresa,
            Nome = :Nome ,
            Documento = :Documento , 
            RazaoSocial = :RazaoSocial ,
            Tipo = :Tipo ,
            TipoDocumento = :TipoDocumento ,
            Inativo = :Inativo ,
            Email = :Email ,
            Telefone = :Telefone , 
            DataCadastro = :DataCadastro , 
            CEP = :CEP , 
            UF = :UF , 
            Bairro = :Bairro , 
            Cidade = :Cidade ,
            Rua = :Rua , 
            NumeroEndereco = :NumeroEndereco ,
            Obs = :Obs ,
            Grupo = :Grupo ,
            EstadoCivil = :EstadoCivil,
            Profissao = :Profissao,
            DataNasc = :DataNasc,
            NumeroCNH = :NumeroCNH,
            DataAlt = :DataAlt
            WHERE id = :Id AND idEmpresa = :idEmpresa"; 

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Nome' => $dados['Nome'],
                ':Documento' => $dados['Documento'],
                ':RazaoSocial' => $dados['RazaoSocial'],
                ':Tipo' => $dados['Tipo'],
                ':TipoDocumento' => $dados['TipoDocumento'],
                ':Inativo' => $dados['Inativo'],
                ':Email' => $dados['Email'],
                ':Telefone' => $dados['Telefone'],
                ':DataCadastro' => $dataCadastro,
                ':CEP' => $dados['CEP'],
                ':UF' => $dados['UF'],
                ':Bairro' => $dados['Bairro'],
                ':Cidade' => $dados['Cidade'],
                ':Rua' => $dados['Rua'],
                ':NumeroEndereco' => $dados['NumeroEndereco'],
                ':Obs' => $dados['Obs'],
                ':Id'  => $dados['id'],
                ':idEmpresa' => $dados['idEmpresa'],
                ':Grupo' => $dados['Grupo'],
                ':EstadoCivil' => $dados['EstadoCivil'],
                ':Profissao' => $dados['Profissao'],
                ':DataNasc' => $dados['DataNasc'],
                ':NumeroCNH' => $dados['NumeroCNH'],
                ':DataAlt' => $dataAlt,
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){
        try {
            $sql = "DELETE FROM `forcli` WHERE id = :Id AND idEmpresa = :idEmpresa";;

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
            return ""; 
        } catch (PDOException $e) {
            return $e; 
        }
    }

}

// =====================================================================================================
function ServProd($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');
    $dataCadastro = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

        $sql = "INSERT INTO `servprod` 
        (idEmpresa, Codigo, Descricao, Inativo, Nome, Tipo, Unidade, ValorCusto, ValorVenda, DataAlt, SolicitaVeiculo, MetaMensal, Grupo)
        VALUES (:idEmpresa, :Codigo, :Descricao, :Inativo, :Nome, :Tipo, :Unidade, :ValorCusto,:ValorVenda,
        :DataAlt, :SolicitaVeiculo, :MetaMensal, :Grupo)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Codigo' => $dados['Codigo'],
                ':Descricao' => $dados['Descricao'],
                ':Inativo' => $dados['Inativo'],
                ':SolicitaVeiculo' => $dados['SolicitaVeiculo'],
                ':Nome' => $dados['Nome'],
                ':Tipo' => $dados['Tipo'],
                ':Unidade' => $dados['Unidade'],
                ':ValorCusto' => $dados['ValorCusto'],
                ':ValorVenda' => $dados['ValorVenda'],
                ':MetaMensal' => $dados['MetaMensal'],
                ':Grupo' => $dados['Grupo'],
                ':DataAlt' => $dataAlt,
                ]
            );
            $idGerado = $dbGeralNET->lastInsertId();
            $_SESSION['idGerado'] = $idGerado;
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){
        $sql = "UPDATE  `servprod` SET
            Descricao = :Descricao, 
            Inativo = :Inativo,
            Nome = :Nome,
            Tipo = :Tipo,
            Unidade = :Unidade,
            ValorCusto = :ValorCusto,
            ValorVenda = :ValorVenda, 
            DataAlt = :DataAlt,
            SolicitaVeiculo = :SolicitaVeiculo,
            MetaMensal = :MetaMensal,
            Grupo = :Grupo
            WHERE id = :Id AND idEmpresa = :idEmpresa"; 

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Descricao' => $dados['Descricao'],
                ':Inativo' => $dados['Inativo'],
                ':SolicitaVeiculo' => $dados['SolicitaVeiculo'],
                ':Nome' => $dados['Nome'],
                ':Tipo' => $dados['Tipo'],
                ':Unidade' => $dados['Unidade'],
                ':ValorCusto' => $dados['ValorCusto'],
                ':ValorVenda' => $dados['ValorVenda'],
                ':MetaMensal' => $dados['MetaMensal'],
                ':Grupo' => $dados['Grupo'],
                ':Id' =>$dados['id'],
                ':DataAlt' => $dataAlt,
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){
        try {
            $sql = "DELETE FROM `servprod` WHERE id = :Id AND idEmpresa = :idEmpresa";;

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
                return ""; 
        } catch (PDOException $e) {
            return $e; 
        }
    }

}

function ServProdCusto($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

        $sql = "INSERT INTO `servprodcusto` 
        (idEmpresa, Data, ServProd, Unidade, ValorCusto, ValorVenda, DataAlt)
        VALUES (:idEmpresa, :Data, :ServProd, :Unidade, :ValorCusto, :ValorVenda, :DataAlt)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Data' => $dataAlt,
                ':ServProd' => $dados['ServProd'],
                ':Unidade' => $dados['Unidade'],
                ':ValorCusto' => $dados['ValorCusto'],
                ':ValorVenda' => $dados['ValorVenda'],
                ':DataAlt' => $dataAlt,
                ]
            );
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){
        $sql = "UPDATE  `servprodcusto` SET
            idEmpresa = :idEmpresa,
            Data = :Data,
            ServProd = :ServProd,
            Unidade = :Unidade,
            ValorCusto = :ValorCusto, 
            ValorVenda = :ValorVenda, 
            DataAlt = :DataAlt
            WHERE id = :Id AND idEmpresa = :idEmpresa"; 

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Data' => $dataAlt,
                ':ServProd' => $dados['ServProd'],
                ':Unidade' => $dados['Unidade'],
                ':ValorCusto' => $dados['ValorCusto'],
                ':ValorVenda' => $dados['ValorVenda'],
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
                ':DataAlt' => $dataAlt,
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){
        try {
            $sql = "DELETE FROM `servprodcusto` WHERE servprod = :servprod AND idEmpresa = :idEmpresa";;

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':servprod' =>$dados['servprod'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
                return ""; 
        } catch (PDOException $e) {
            return $e; 
        }
    }

}

// =====================================================================================================
function Movimento($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');
    $dataCadastro = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

        $sql = "INSERT INTO `movimento` 
        (idEmpresa, Forcli, ForcliRepasse, Data, Status, CondPgto, CorVeiculo, ModeloVeiculo,
        PlacaVeiculo, DataAlt, DataPgto, Obs, idUser, StatusProcesso, idVendedor, ComissaoValor, ComissaoPerc)
        VALUES (:idEmpresa, :Forcli, :ForcliRepasse, :Data, :Status, :CondPgto, :CorVeiculo, 
        :ModeloVeiculo, :PlacaVeiculo, :DataAlt, :DataPgto, :Obs, :idUser, :StatusProcesso, :idVendedor, :ComissaoValor, :ComissaoPerc)";
        comissaoMigracao();

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Forcli' => $dados['Forcli'],
                ':ForcliRepasse' => $dados['ForcliRepasse'],
                ':Data' => $dados['Data'],
                ':Status' => $dados['Status'],
                ':CondPgto' => $dados['CondPgto'],
                ':CorVeiculo' => $dados['CorVeiculo'],
                ':ModeloVeiculo' => $dados['ModeloVeiculo'],
                ':PlacaVeiculo' => $dados['PlacaVeiculo'],
                ':DataAlt' => $dataAlt,
                ':DataPgto' => $dados['DataPgto'],
                ':Obs' => $dados['Obs'],
                ':idUser' => $dados['idUser'],
                ':StatusProcesso' => $dados['StatusProcesso'],
                ':idVendedor' => !empty($dados['idVendedor']) ? (int)$dados['idVendedor'] : null,
                ':ComissaoValor' => (isset($dados['ComissaoValor']) && $dados['ComissaoValor'] !== '' && $dados['ComissaoValor'] !== null) ? (float)$dados['ComissaoValor'] : null,
                ':ComissaoPerc' => (isset($dados['ComissaoPerc']) && $dados['ComissaoPerc'] !== '' && $dados['ComissaoPerc'] !== null && (isset($dados['ComissaoValor']) && $dados['ComissaoValor'] !== null)) ? (float)$dados['ComissaoPerc'] : null,
                ]
            );
            $idGerado = $dbGeralNET->lastInsertId();
            $_SESSION['idGerado'] = $idGerado;
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){
        $sql = "UPDATE  `movimento` SET
            Forcli = :Forcli, 
            ForcliRepasse = :ForcliRepasse,
            Data = :Data,
            Status = :Status,
            CondPgto = :CondPgto,
            CorVeiculo = :CorVeiculo,
            ModeloVeiculo = :ModeloVeiculo, 
            PlacaVeiculo = :PlacaVeiculo,
            DataAlt = :DataAlt,
            DataPgto = :DataPgto,
            Obs = :Obs,
            idUser = :idUser,
            StatusProcesso = :StatusProcesso,
            idVendedor = :idVendedor,
            ComissaoValor = :ComissaoValor,
            ComissaoPerc = :ComissaoPerc
            WHERE id = :Id AND idEmpresa = :idEmpresa";
        comissaoMigracao(); 

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Id'  => $dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Forcli' => $dados['Forcli'],
                ':ForcliRepasse' => $dados['ForcliRepasse'],
                ':Data' => $dados['Data'],
                ':Status' => $dados['Status'],
                ':CondPgto' => $dados['CondPgto'],
                ':CorVeiculo' => $dados['CorVeiculo'],
                ':ModeloVeiculo' => $dados['ModeloVeiculo'],
                ':PlacaVeiculo' => $dados['PlacaVeiculo'],
                ':DataAlt' => $dataAlt,
                ':DataPgto' => $dados['DataPgto'],
                ':Obs' => $dados['Obs'],
                ':idUser' => $dados['idUser'],
                ':StatusProcesso' => $dados['StatusProcesso'],
                ':idVendedor' => !empty($dados['idVendedor']) ? (int)$dados['idVendedor'] : null,
                ':ComissaoValor' => (isset($dados['ComissaoValor']) && $dados['ComissaoValor'] !== '' && $dados['ComissaoValor'] !== null) ? (float)$dados['ComissaoValor'] : null,
                ':ComissaoPerc' => (isset($dados['ComissaoPerc']) && $dados['ComissaoPerc'] !== '' && $dados['ComissaoPerc'] !== null && (isset($dados['ComissaoValor']) && $dados['ComissaoValor'] !== null)) ? (float)$dados['ComissaoPerc'] : null,
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){
        try {
            $sql = "DELETE FROM `movimento` WHERE id = :Id AND idEmpresa = :idEmpresa";
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
                return ""; 
        } catch (PDOException $e) {
            return $e; 
        }
    }

}

// =====================================================================================================
function MovimentoItem($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');
    $dataCadastro = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

        $sql = "INSERT INTO `movimentoitem` 
        (ControleMovimento, idEmpresa, Descricao, DataAlt, Qtd, ServProd, TotalItem, Valor, ValorCusto)
        VALUES (:ControleMovimento, :idEmpresa, :Descricao, :DataAlt, :Qtd, :ServProd, 
        :TotalItem, :Valor, :ValorCusto)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':ControleMovimento' => $dados['ControleMovimento'],
                ':Descricao' => $dados['Descricao'],
                ':Qtd' => $dados['Qtd'],
                ':ServProd' => $dados['ServProd'],
                ':TotalItem' => $dados['TotalItem'],
                ':Valor' => $dados['Valor'],
                ':DataAlt' => $dataAlt,
                ':ValorCusto' => $dados['ValorCusto'],
                ]
            );
            $idGerado = $dbGeralNET->lastInsertId();
            $_SESSION['idGerado'] = $idGerado;
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){
        $sql = "UPDATE  `movimentoitem` SET
            ControleMovimento = :ControleMovimento, 
            Descricao = :Descricao,
            Qtd = :Qtd,
            ServProd = :ServProd,
            TotalItem = :TotalItem,
            Valor = :Valor,
            DataAlt = :DataAlt,
            ValorCusto = :ValorCusto
            WHERE id = :Id AND idEmpresa = :idEmpresa"; 

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':ControleMovimento' => $dados['ControleMovimento'],
                ':Descricao' => $dados['Descricao'],
                ':Qtd' => $dados['Qtd'],
                ':ServProd' => $dados['ServProd'],
                ':TotalItem' => $dados['TotalItem'],
                ':Valor' => $dados['Valor'],
                ':DataAlt' => $dataAlt,
                ':ValorCusto' => $dados['ValorCusto'],
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){
        try {
            $sql = "DELETE FROM `movimentoitem` WHERE ControleMovimento = :Id AND idEmpresa = :idEmpresa";;

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
                return ""; 
        } catch (PDOException $e) {
            return $e; 
        }
    }

}

// =====================================================================================================
function MovimentoCC($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');
    $dataCadastro = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

        $sql = "INSERT INTO `movimentocc` 
        (idEmpresa, TipoDespesa, Descricao, Valor, Data, idForcli,
        idServProd, DataPgto, ValorPgto, UserAlt, TipoMov, CaixaGeral, ControleOrigem,
        DataAlt, idUser)
        VALUES (:idEmpresa, :TipoDespesa, :Descricao, :Valor, :Data, :idForcli,
        :idServProd, :DataPgto, :ValorPgto, :UserAlt, :TipoMov, :CaixaGeral, :ControleOrigem,
        :DataAlt, :idUser)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa' => $dados['idEmpresa'],
                ':TipoDespesa' => $dados['TipoDespesa'],
                ':Descricao' => $dados['Descricao'],
                ':Valor' => $dados['Valor'],
                ':Data' => $dados['Data'],
                ':idForcli' => $dados['idForcli'],
                ':idServProd' => $dados['idServProd'],
                ':DataPgto' => $dados['DataPgto'], 
                ':ValorPgto' => $dados['ValorPgto'],
                ':UserAlt' => $dados['UserAlt'],
                ':TipoMov' => $dados['TipoMov'],
                ':CaixaGeral' => $dados['CaixaGeral'],
                ':ControleOrigem' => $dados['ControleOrigem'],
                ':DataAlt' => $dataAlt,
                ':idUser' => $dados['idUser'],
                ]
            );
            $idGerado = $dbGeralNET->lastInsertId();
            
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){
        $sql = "UPDATE  `movimentocc` SET
            idEmpresa = :idEmpresa,
            TipoDespesa = :TipoDespesa,
            Descricao = :Descricao,
            Valor = :Valor,
            Data = :Data,
            idForcli = :idForcli,
            Controle = :Controle,                  
            idServProd = :idServProd,
            DataPgto = :DataPgto,
            ValorPgto = :ValorPgto,
            UserAlt = :UserAlt,
            TipoMov = :TipoMov,
            CaixaGeral = :CaixaGeral,
            ControleOrigem = :ControleOrigem,
            DataAlt = :DataAlt,
            idUser = :idUser
            WHERE Controle = :Controle AND idEmpresa = :idEmpresa"; 

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':idEmpresa' => $dados['idEmpresa'],
                ':TipoDespesa' => $dados['TipoDespesa'],
                ':Descricao' => $dados['Descricao'],
                ':Valor' => $dados['Valor'],
                ':Data' => $dados['Data'],
                ':idForcli' => $dados['idForcli'],
                ':Controle' => $dados['Controle'],
                ':idServProd' => $dados['idServProd'],
                ':DataPgto' => $dados['DataPgto'], 
                ':ValorPgto' => $dados['ValorPgto'],
                ':UserAlt' => $dados['UserAlt'],
                ':TipoMov' => $dados['TipoMov'],
                ':CaixaGeral' => $dados['CaixaGeral'],
                ':ControleOrigem' => $dados['ControleOrigem'],
                ':DataAlt' => $dataAlt,
                ':idUser' => $dados['idUser'],
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){
        try {
            $sql = "DELETE FROM `movimentocc` WHERE ControleOrigem = :Controle AND idEmpresa = :idEmpresa";

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Controle' =>$dados['ControleOrigem'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
            return ""; 
        } catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIRCONTROLE"){
        try {
            //  $sql = "DELETE FROM `movimentocc` WHERE Controle = :Controle AND idEmpresa = :idEmpresa";

            // $sql = "DELETE FROM `movimentocc` WHERE Controle = :Controle AND idEmpresa = :idEmpresa";
     
            // $stmt = $dbGeralNET->prepare($sql);

            // $stmt->execute([
            //     ':Controle' =>$dados['Controle'],
            //     ':idEmpresa'  => $dados['idEmpresa'],
            // ]);

            // return ""; 
            
            $ids = $dados['Controle'];
            
            if (!is_array($ids)) {
                $ids = [$ids];
            }
            
            $params = [
                ':idEmpresa' => $dados['idEmpresa']
            ];
            
            $placeholders = [];
            
            foreach ($ids as $i => $id) {
            
                $ph = ":Controle$i";
            
                $placeholders[] = $ph;
            
                $params[$ph] = $id;
            }
            
            $sql = "DELETE FROM movimentocc 
                    WHERE Controle IN (" . implode(',', $placeholders) . ")
                    AND idEmpresa = :idEmpresa";
            
            $stmt = $dbGeralNET->prepare($sql);
            
            $stmt->execute($params);
            
            return "";

        } catch (PDOException $e) {
            return $e; 
        }
    }
}

// =================================GRUPOS=======================================================
function Grupo($dados, $acao){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){
        $sql = "INSERT INTO `grupos` 
        (idEmpresa, Nome, Tipo, Inativo, DataCadastro)
        VALUES (:idEmpresa, :Nome, :Tipo, :Inativo, :DataCadastro)";

        try {

            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Nome' => $dados['Nome'],
                ':Tipo' => $dados['Tipo'],
                ':Inativo' => $dados['Inativo'],
                ':DataCadastro' => $dataAlt,
                ]
            );

            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "ATUALIZAR"){

        $sql = "UPDATE `grupos`
        SET Nome = :Nome,
        Tipo = :Tipo,
        Inativo = :Inativo
        WHERE id = :Id AND idEmpresa = :idEmpresa";

        try {
            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':idEmpresa'  => $dados['idEmpresa'],
                ':Nome' => $dados['Nome'],
                ':Tipo' => $dados['Tipo'],
                ':Inativo' => $dados['Inativo'],
                ':Id' => $dados['id'],
            ]);
            return ""; 
        }catch (PDOException $e) {
            return $e; 
        }
    }else if($acao === "EXCLUIR"){

        try {
            $sql = "DELETE FROM `grupos` WHERE id = :Id AND idEmpresa = :idEmpresa";;

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':Id' =>$dados['id'],
                ':idEmpresa'  => $dados['idEmpresa'],
            ]);

            //echo $stmt->rowCount();
                return ""; 
        } catch (PDOException $e) {
            return $e; 
        }

    }
}

//=============================EMAIL - CADASTRO APROVADO=============================
function enviaEmailCadastroAprovado($emailRecebe) { 
    // $nomeSistema = "Autodoc";
    // $linkSistema = "http://localhost/autodocgerencial/index.php";
    // $nomeEnvia = "Autodoc";
    // $emailEnvia = "lucasbugatib0@gmail.com";
    // $senhaApp = "bcss fsze wihz iauz";

    require_once __DIR__ . '/globals.php';

    $config = $GLOBALS['EMAIL_SMTP'];

    $nomeSistema = $config['remetente_nome'];
    $linkSistema = $config['link_sistema'];
    $nomeEnvia = $config['remetente_nome'];
    $emailEnvia = $config['usuario'];
    $senhaApp = $config['senha_app'];

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->Encoding = 'base64';
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $emailEnvia;
        $mail->Password   = $senhaApp;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom($emailEnvia, $nomeEnvia);
        $mail->addAddress($emailRecebe);

        $msg = "
        <div style='font-family: Arial, sans-serif; background-color: #f9f9f9; padding: 30px; border-radius: 10px;'>
            <div style='background-color: #ffffff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1);'>
                
                <h2 style='color:#ff6600; text-align:center;'>
                    ✅ Cadastro Aprovado!
                </h2>

                <p style='font-size:16px; color:#333; text-align:center;'>
                    Parabéns! O cadastro da sua <strong style='color:#ff6600;'>empresa foi aprovado</strong> com sucesso.
                </p>

                <p style='font-size:16px; color:#555; text-align:center;'>
                    Seu acesso já está liberado e você pode entrar no sistema normalmente.
                </p>

                <div style='text-align:center; margin-top:25px;'>
                    <a href='".$linkSistema."' 
                        style='background-color:#ff6600; color:#fff; text-decoration:none; 
                               padding:12px 25px; border-radius:6px; font-weight:bold;'>
                        Acessar o Sistema
                    </a>
                </div>

                <p style='font-size:13px; color:#777; text-align:center; margin-top:30px;'>
                    Sistema <strong>".$nomeSistema."</strong> 🚗
                </p>

            </div>
        </div>
        ";

        $mail->isHTML(true);
        $mail->Subject = 'CADASTRO DA EMPRESA APROVADO!';
        $mail->Body = $msg;
        $mail->send();
        return true;

    } catch (Exception $e) {
        file_put_contents( '../logs/erro_email_CadastroAprovado.txt', "Erro: {$mail->ErrorInfo}");
        return false;
    }
}

//=============================EMAIL - BOAS-VINDAS=============================
function enviaEmailBoasVindas($emailRecebe) { 

    require_once __DIR__ . '/globals.php';

    $config = $GLOBALS['EMAIL_SMTP'];

    $nomeSistema = $config['remetente_nome'];
    $linkSistema = $config['link_sistema'];
    $nomeEnvia = $config['remetente_nome'];
    $emailEnvia = $config['usuario'];
    $senhaApp = $config['senha_app'];

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->Encoding = 'base64';

    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $emailEnvia;
        $mail->Password   = $senhaApp;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom($emailEnvia, $nomeEnvia);
        $mail->addAddress($emailRecebe);

        // Anexa o manual (altere o caminho conforme necessário)
        $caminhoManual = __DIR__ . '/Manual_AutoDoc.pdf';
        if (file_exists($caminhoManual)) {
            $mail->addAttachment($caminhoManual, 'Manual_AutoDoc.pdf');
        }

        $msg = "
        <div style='font-family: Arial, sans-serif; background-color: #f9f9f9; padding: 30px; border-radius: 10px;'>
            <div style='background-color: #ffffff; padding: 25px; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1);'>

                <h2 style='color:#ff6600; text-align:center;'>
                    🚗 Seja bem-vindo(a) ao Sistema AutoDoc!
                </h2>

                <p style='font-size:16px; color:#333; text-align:center;'>
                    Prezado(a),
                </p>

                <p style='font-size:16px; color:#555; text-align:center;'>
                    Seja bem-vindo(a) ao <strong style='color:#ff6600;'>Sistema AutoDoc</strong>.
                </p>

                <p style='font-size:16px; color:#555; text-align:center;'>
                    Agradecemos pela confiança em nossa plataforma.
                </p>

                <p style='font-size:16px; color:#555; text-align:center;'>
                    Em anexo encaminhamos o <strong>Manual de Utilização do Sistema</strong>.
                </p>

                <div style='text-align:center; margin-top:25px;'>
                    <a href='".$linkSistema."'
                        style='background-color:#ff6600; color:#fff; text-decoration:none;
                               padding:12px 25px; border-radius:6px; font-weight:bold;'>
                        Acessar o Sistema
                    </a>
                </div>

                <p style='font-size:16px; color:#555; text-align:center; margin-top:25px;'>
                    Caso necessite de qualquer auxílio, nossa equipe estará à disposição pelo
                    <strong>WhatsApp (51) 99539-2177</strong>.
                </p>

                <p style='font-size:16px; color:#333; text-align:center; margin-top:30px;'>
                    Atenciosamente,<br>
                    <strong>Equipe AutoDoc</strong>
                </p>

                <p style='font-size:13px; color:#777; text-align:center; margin-top:30px;'>
                    Sistema <strong>".$nomeSistema."</strong> 🚗
                </p>

            </div>
        </div>
        ";

        $mail->isHTML(true);
        $mail->Subject = 'Seja bem-vindo(a) ao Sistema AutoDoc!';
        $mail->Body = $msg;
        $mail->send();

        return true;

    } catch (Exception $e) {
        file_put_contents('logs/erro_email_BoasVindas.txt', "Erro: {$mail->ErrorInfo}");
        return false;
    }
}

//-----------------------------BRASIL API----------------------
//============================CONSULTAR CEP====================
function consultarCep($cep) {
    // Remove caracteres não numéricos
    $cep = preg_replace('/\D/', '', $cep);
    global $ambiente;
    
    if (strlen($cep) !== 8) {
        return [
            'status_code' => 400,
            'body' => ['erro' => 'CEP inválido. Deve conter exatamente 8 dígitos numéricos.']
        ];
    }

    $url = "https://brasilapi.com.br/api/cep/v2/{$cep}";

    $headers = [
        'Accept: application/json'
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'GET');

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    // if ($ambiente == 1) {
    //     curl_setopt($ch, CURLOPT_SSLCERT, $pfxPath);
    //     curl_setopt($ch, CURLOPT_SSLCERTTYPE, "P12"); 
    //     curl_setopt($ch, CURLOPT_SSLCERTPASSWD, $certificadoSenhaAPI);
    // }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);
        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);

    $body = json_decode($response, true);

    if ($httpCode !== 200 || !$body) {
        return [
            'status_code' => $httpCode,
            'body' => ['erro' => 'CEP não encontrado ou resposta inválida.']
        ];
    }

    return [
        'status_code' => $httpCode,
        'body' => $body
    ];
}

//============================ENVIA EMAIL RECUPERA SENHA====================
function enviarRecuperacaoSenha($email)
{
    global $dbGeralNET;

    require_once __DIR__ . '/globals.php';


    $smtp = $GLOBALS['EMAIL_SMTP'];

    $sql = "SELECT id, nome, email FROM user WHERE email = ? AND inativo = 0 LIMIT 1";
    $res = ExSqlNET($sql, null, [$email]);

    if (empty($res)) {
        return true;
    }

    $user = $res[0];

    $token = bin2hex(random_bytes(32));
    $expira = date('Y-m-d H:i:s', strtotime('+1 hour'));

    $stmt = $dbGeralNET->prepare("
        UPDATE user
        SET tokenRecuperar = ?, tokenExpira = ?
        WHERE id = ?
    ");

    $stmt->execute([$token, $expira, $user['id']]);

    $link = "https://".$smtp['link_sistema']."/gerencial/base/frmRecuperaSenha.php?token=".$token;

    $assunto = "Recuperação de senha";

    $mensagem = "
        <div style='background:#f5f5f5;padding:40px 0;font-family:Arial,Helvetica,sans-serif;'>
        
        <table align='center' width='100%' cellpadding='0' cellspacing='0' style='max-width:500px;background:white;border-radius:8px;overflow:hidden;'>
        
        <tr>
        <td style='background:#f97316;color:white;padding:20px;text-align:center;font-size:20px;font-weight:bold;'>
        Recuperação de senha
        </td>
        </tr>
        
        <tr>
        <td style='padding:30px;color:#333;font-size:15px;line-height:1.6;'>
        
        Olá <strong>{$user['nome']}</strong>,<br><br>
        
        Recebemos uma solicitação para redefinir sua senha.<br>
        Clique no botão abaixo para criar uma nova senha:
        
        <br><br>
        
        <div style='text-align:center;'>
        
        <a href='{$link}' 
        style='
        background:#f97316;
        color:white;
        padding:14px 26px;
        text-decoration:none;
        border-radius:6px;
        font-weight:bold;
        display:inline-block;
        '>
        Redefinir senha
        </a>
        
        </div>
        
        <br><br>
        
        Se você não solicitou essa alteração, pode ignorar este e-mail com segurança.
        
        <br><br>
        
        <span style='color:#777;font-size:13px;'>
        Este link expira automaticamente por segurança.
        </span>
        
        </td>
        </tr>
        
        <tr>
        <td style='background:#fafafa;padding:15px;text-align:center;font-size:12px;color:#999;'>
        
        © ".date('Y')." {$smtp['remetente_nome']}
        
        </td>
        </tr>
        
        </table>
        
        </div>
    ";

    $mail = new PHPMailer(true);
    $mail->CharSet = 'UTF-8';
    $mail->Encoding = 'base64';
    
    try {

        $mail->isSMTP();
        $mail->Host       = $smtp['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtp['usuario'];
        $mail->Password   = $smtp['senha_app'];
        $mail->SMTPSecure = 'tls';
        $mail->Port       = $smtp['porta'];

        $mail->setFrom($smtp['usuario'], $smtp['remetente_nome']);
        $mail->addAddress($user['email'], $user['nome']);

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $mensagem;

        $mail->send();

    } catch (Exception $e) {
        error_log("Erro ao enviar email: ".$mail->ErrorInfo);
    }

    return true;
}

// ==========================================================================================
function Arquivo($dados, $acao){ // CADASTRAR | ATUALIZAR | EXCLUIR

    global $dbGeralNET;
    $dataAlt = date('Y-m-d H:i:s');

    if($acao === "CADASTRAR"){

        $sql = "INSERT INTO arquivos 
        (idEmpresa, idForcli, Tipo, Descricao, NomeArquivo, ArquivoBase64, DataCadastro)
        VALUES 
        (:idEmpresa, :idForcli, :Tipo, :Descricao, :NomeArquivo, :ArquivoBase64, :DataCadastro)";

        try {
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa' => $dados['idEmpresa'],
                ':idForcli' => $dados['idForcli'],
                ':Tipo' => $dados['Tipo'],
                ':Descricao' => $dados['Descricao'],
                ':NomeArquivo' => $dados['NomeArquivo'],
                ':ArquivoBase64' => $dados['ArquivoBase64'],
                ':DataCadastro' => $dataAlt
            ]);

            $idGerado = $dbGeralNET->lastInsertId();
            $_SESSION['idArquivo'] = $idGerado;

            return "";

        } catch (PDOException $e) {
            return $e;
        }
    }

    else if($acao === "ATUALIZAR"){

        $sql = "UPDATE arquivos SET
            Tipo = :Tipo,
            Descricao = :Descricao,
            NomeArquivo = :NomeArquivo,
            ArquivoBase64 = :ArquivoBase64
        WHERE id = :id AND idEmpresa = :idEmpresa";

        try {
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':id' => $dados['id'],
                ':idEmpresa' => $dados['idEmpresa'],
                ':Tipo' => $dados['Tipo'],
                ':Descricao' => $dados['Descricao'],
                ':NomeArquivo' => $dados['NomeArquivo'],
                ':ArquivoBase64' => $dados['ArquivoBase64']
            ]);

            return "";

        } catch (PDOException $e) {
            return $e;
        }
    }
    else if($acao === "EXCLUIR"){

        try {
            $sql = "DELETE FROM arquivos WHERE idForcli = :id AND idEmpresa = :idEmpresa";
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':id' => $dados['idForcli'],
                ':idEmpresa' => $dados['idEmpresa']
            ]);
            return "";

        } catch (PDOException $e) {
            return $e;
        }
    }
}

// ==========================================================================================
// USER CADASTRO | ATUALIZAR
function MeuCadastro($dados, $acao){ // ATUALIZAR

    global $dbGeralNET;

    if($acao === "ATUALIZAR"){

        $sql = "UPDATE user SET
            EstadoCivil = :EstadoCivil,
            NumOab = :NumOab,
            Rua = :Rua,
            NumeroEndereco = :NumeroEndereco,
            Cidade = :Cidade,
            UF = :UF,
            CEP = :CEP,
            LogoBase64 = :LogoBase64,
            Contato = :Contato,
            Documento = :Documento,
            Bairro = :Bairro
        WHERE id = :id";

        try {

            $stmt = $dbGeralNET->prepare($sql);

            $stmt->execute([
                ':id' => $dados['id'],
                ':EstadoCivil' => $dados['EstadoCivil'],
                ':NumOab' => $dados['NumOab'],
                ':Rua' => $dados['Rua'],
                ':NumeroEndereco' => $dados['NumeroEndereco'],
                ':Cidade' => $dados['Cidade'],
                ':UF' => $dados['UF'],
                ':CEP' => $dados['CEP'],
                ':LogoBase64' => $dados['LogoBase64'],
                ':Contato' => $dados['Contato'],
                ':Documento' => $dados['Documento'],
                ':Bairro' => $dados['Bairro']
            ]);

            return "";

        } catch (PDOException $e) {

            return $e;
        }
    }

    return "Ação inválida.";
}

// ==================================MULTA===================================================
function Multa($dados, $acao){

    global $dbGeralNET;

    if($acao === "CADASTRAR"){
        $sql = "INSERT INTO multa (idEmpresa, Forcli, SerieMulta, CodigoProcesso, OrgaoFiscalizador,
            PlacaVeiculo, PlacasAdicionais, RegistroCNH, PrazoDefesa, AutoSuspensiva, RecursoMulta,
            StatusMulta, Observacao, EnviarLembrete, idUser, UserAlt, DataCadastro, DataAlt
        ) VALUES (
            :idEmpresa, :Forcli, :SerieMulta, :CodigoProcesso, :OrgaoFiscalizador,
            :PlacaVeiculo, :PlacasAdicionais, :RegistroCNH, :PrazoDefesa, :AutoSuspensiva,
            :RecursoMulta, :StatusMulta, :Observacao, :EnviarLembrete, :idUser,
            :UserAlt, :DataCadastro, NOW()
        )";

        try {
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'         => $dados['idEmpresa'],
                ':Forcli'            => $dados['Forcli'],
                ':SerieMulta'        => $dados['SerieMulta'],
                ':CodigoProcesso'    => $dados['CodigoProcesso'],
                ':OrgaoFiscalizador' => $dados['OrgaoFiscalizador'],
                ':PlacaVeiculo'      => $dados['PlacaVeiculo'],
                ':PlacasAdicionais'  => $dados['PlacasAdicionais'],
                ':RegistroCNH'       => $dados['RegistroCNH'],
                ':PrazoDefesa'       => $dados['PrazoDefesa'],
                ':AutoSuspensiva'    => $dados['AutoSuspensiva'],
                ':RecursoMulta'      => $dados['RecursoMulta'],
                ':StatusMulta'       => $dados['StatusMulta'],
                ':Observacao'        => $dados['Observacao'],
                ':EnviarLembrete'   => $dados['EnviarLembrete'],
                ':idUser'            => $dados['idUser'],
                ':UserAlt'           => $dados['UserAlt'],
                ':DataCadastro'       => $dados['DataCadastro'],
            ]);
            // return $dbGeralNET->lastInsertId();
            return "";
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    if($acao === "ATUALIZAR"){

        $sql = "UPDATE multa SET
            Forcli = :Forcli,
            SerieMulta = :SerieMulta,
            CodigoProcesso = :CodigoProcesso,
            OrgaoFiscalizador = :OrgaoFiscalizador,
            PlacaVeiculo = :PlacaVeiculo,
            PlacasAdicionais = :PlacasAdicionais,
            RegistroCNH = :RegistroCNH,
            PrazoDefesa = :PrazoDefesa,
            AutoSuspensiva = :AutoSuspensiva,
            RecursoMulta = :RecursoMulta,
            StatusMulta = :StatusMulta,
            Observacao = :Observacao,
            EnviarLembrete = :EnviarLembrete,
            UserAlt = :UserAlt,
            DataCadastro = :DataCadastro,
            DataAlt = NOW()
        WHERE id = :id
        AND idEmpresa = :idEmpresa";

        try {
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':id'                => $dados['id'],
                ':idEmpresa'         => $dados['idEmpresa'],
                ':Forcli'            => $dados['Forcli'],
                ':SerieMulta'        => $dados['SerieMulta'],
                ':CodigoProcesso'    => $dados['CodigoProcesso'],
                ':OrgaoFiscalizador' => $dados['OrgaoFiscalizador'],
                ':PlacaVeiculo'      => $dados['PlacaVeiculo'],
                ':PlacasAdicionais'  => $dados['PlacasAdicionais'],
                ':RegistroCNH'       => $dados['RegistroCNH'],
                ':PrazoDefesa'       => $dados['PrazoDefesa'],
                ':AutoSuspensiva'    => $dados['AutoSuspensiva'],
                ':RecursoMulta'      => $dados['RecursoMulta'],
                ':StatusMulta'       => $dados['StatusMulta'],
                ':Observacao'        => $dados['Observacao'],
                ':EnviarLembrete'   => $dados['EnviarLembrete'],
                ':UserAlt'           => $dados['UserAlt'],
                ':DataCadastro'       => $dados['DataCadastro'],
            ]);
            return "";
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }
       
    if($acao === "EXCLUIR"){
        $sql = "DELETE FROM multa WHERE id = :id AND idEmpresa = :idEmpresa";
        try {
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':id'        => $dados['id'],
                ':idEmpresa' => $dados['idEmpresa']
            ]);
            return "";
        } catch (PDOException $e) {
            return $e->getMessage();
        }
    }

    return "Ação inválida.";
}

// =================================EXCLUIR EMPRESA=======================================================
function ExcluirEmpresa($idEmpresa){ //1 = CADASTRAR, 2 = ATUALIZAR, 3 = EXCLUIR
    global $dbGeralNET;

    // arquivos
    // forcli
    // grupos
    // movimento
    // movimentocc
    // movimentoitem
    // movtolembrete
    // multa
    // patrimonio
    // servprod
    // servprodcusto
    // tipodespesa
    // user
    // userpermissoes
    // empresa

    try{
        $sql = "DELETE FROM arquivos WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);
        
        $sql = "DELETE FROM forcli WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM grupos WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);
        
        $sql = "DELETE FROM movimento WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM movimentocc WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM movimentoitem WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM movtolembrete WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM multa WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM patrimonio WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM servprod WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM servprodcusto WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);
        
        $sql = "DELETE FROM tipodespesa WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM user WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM userpermissoes WHERE idEmpresa = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        $sql = "DELETE FROM empresa WHERE id = :idEmpresa";
        $stmt = $dbGeralNET->prepare($sql);
        $stmt->execute([
            ':idEmpresa' => $idEmpresa
        ]);

        return "";
    }catch(PDOException $e){
        return $e->getMessage();
    }

}

function Lembrete($dados, $acao){

    global $dbGeralNET;

    if($acao === "CADASTRAR"){
        $sql = "INSERT INTO movtolembrete (idEmpresa,Titulo,Descricao,DataLembrete,
            Concluido,DataCadastro, idUser
        ) VALUES (:idEmpresa,:Titulo,:Descricao,:DataLembrete,
            :Concluido, NOW(), :idUser
        )";
        try{
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':idEmpresa'    => $dados['idEmpresa'],
                ':Titulo'       => $dados['Titulo'],
                ':Descricao'    => $dados['Descricao'],
                ':DataLembrete' => $dados['DataLembrete'],
                ':Concluido'    => $dados['Concluido'],
                ':idUser' => $dados['idUser']
            ]);
            return "";
        }catch(PDOException $e){
            return $e->getMessage();
        }
    }

    if($acao === "ATUALIZAR"){
        $sql = "UPDATE movtolembrete SET
            Titulo = :Titulo,
            Descricao = :Descricao,
            DataLembrete = :DataLembrete,
            Concluido = :Concluido
        WHERE id = :id
        AND idEmpresa = :idEmpresa
        AND idUser = :idUser";

        try{
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':id'            => $dados['id'],
                ':idEmpresa'     => $dados['idEmpresa'],
                ':Titulo'        => $dados['Titulo'],
                ':Descricao'     => $dados['Descricao'],
                ':DataLembrete'  => $dados['DataLembrete'],
                ':Concluido'     => $dados['Concluido'],
                ':idUser' => $dados['idUser'],
            ]);
            return "";
        }catch(PDOException $e){
            return $e->getMessage();
        }
    }

    if($acao === "EXCLUIR"){
        $sql = "DELETE FROM movtolembrete WHERE id = :id AND idEmpresa = :idEmpresa";
        try{
            $stmt = $dbGeralNET->prepare($sql);
            $stmt->execute([
                ':id'        => $dados['id'],
                ':idEmpresa' => $dados['idEmpresa']
            ]);
            return "";
        }catch(PDOException $e){
            return $e->getMessage();
        }
    }
    return "Ação inválida.";
}






// //-----------------------------ASAAS----------------------
// //============================GERA QR CODE DINÂMICO====================
// function GeraQrCodePagamento($description, $value, $allowsMultiplePayments, $externalReference)
// {
//     $baseUrl = "https://api.asaas.com";
//     $url = $baseUrl . "/v3/pix/qrCodes/static";
//     $chaveAPI = '$aact_prod_000MzkwODA2MWY2OGM3MWRlMDU2NWM3MzJlNzZmNGZhZGY6OmFjMDVhNDYxLWU0MTYtNDQ1Yi1hMmQxLTg5OTBhYjkzNzUzZjo6JGFhY2hfNGY4ZjRmNDMtMjM3OC00ZjdiLWI0MGYtODBiNGM0Yjk0NTY3';

//     $expirationDate = date('Y-m-d H:i:s', strtotime('+1 day'));

//     $body = [
//         "description" => $description,
//         "value" => $value,
//         "format" => "ALL",
//         "expirationDate" => $expirationDate,
//         "allowsMultiplePayments" => $allowsMultiplePayments,
//         "externalReference" => $externalReference
//     ];

//     $headers = [
//         "accept: application/json",
//         "content-type: application/json",
//         "access_token: ".$chaveAPI,
//         "User-Agent: AutodocBrasil/1.0"
//     ];

//     $ch = curl_init($url);

//     curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
//     curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
//     curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
//     curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

//     curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
//     curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

//     $response = curl_exec($ch);
//     $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

//     if (curl_errno($ch)) {
//         $erro = curl_error($ch);
//         curl_close($ch);

//         return [
//             'status_code' => 0,
//             'body' => ['erro' => $erro]
//         ];
//     }

//     curl_close($ch);

//     return [
//         'status_code' => $httpCode,
//         'body' => json_decode($response, true)
//     ];
// }


//-----------------------------ASAAS----------------------
//============================CRIA COBRANÇA====================
function GeraQrCodePagamento($description, $value, $allowsMultiplePayments, $externalReference)
{
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/pix/qrCodes/static";
    $chaveAPI = '$aact_prod_000MzkwODA2MWY2OGM3MWRlMDU2NWM3MzJlNzZmNGZhZGY6OmFjMDVhNDYxLWU0MTYtNDQ1Yi1hMmQxLTg5OTBhYjkzNzUzZjo6JGFhY2hfNGY4ZjRmNDMtMjM3OC00ZjdiLWI0MGYtODBiNGM0Yjk0NTY3';

    $expirationDate = date('Y-m-d H:i:s', strtotime('+1 day'));

    $body = [
        "description" => $description,
        "value" => $value,
        "format" => "ALL",
        "expirationDate" => $expirationDate,
        "allowsMultiplePayments" => $allowsMultiplePayments,
        "externalReference" => $externalReference
    ];

    $headers = [
        "accept: application/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);

    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}

//-----------------------------ASAAS----------------------
//============================CRIA CLIENTE====================
function Asaas_CriaCliente($nome, $documento, $email)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['global'];

    $chaveAPI = $config['asaas_chave'];
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/customers";

    $body = [
        "name" =>  $nome,
        "cpfCnpj" => preg_replace('/\D/', '', $documento),
        "email" =>  $email,
        "notificationDisabled" =>  false
    ];

    $headers = [
        "accept: application/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);

    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}

//============================CRIA COBRANÇA====================
function Asaas_CriaCobranca($cliente_id, $valor, $tipoCobranca, $descricao = "PAGAMENTO MENSALIDADE AUTODOC", $referenciaExterna = null)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['global'];

    $chaveAPI = $config['asaas_chave'];
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/payments";
    $expirationDate = date('Y-m-d H:i:s', strtotime('+1 day'));

    $body = [
        "customer"=> $cliente_id,
        "billingType"=> $tipoCobranca,
        "value"=>  $valor,
        "dueDate"=> $expirationDate,
        "description"=> $descricao,
        "postalService"=>  false
    ];
    if ($referenciaExterna) $body["externalReference"] = $referenciaExterna;

    $headers = [
        "accept: application/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);

    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}

//============================OBTER QR CODE COBRANÇA====================
function Asaas_CobrancaQrCode($id_cobranca)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['global'];

    $chaveAPI = $config['asaas_chave'];
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/payments/".$id_cobranca."/pixQrCode";

    $headers = [
        "accept: application/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);

    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}

//============================OBTER STATUS PAGAMENTO===================
function Asaas_PagamentoStatus($id_cobranca)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['global'];

    $chaveAPI = $config['asaas_chave'];
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/payments/".$id_cobranca;

    $headers = [
        "accept: applic ation/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "GET");

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);
    
    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}

//============================EXCLUIR COBRANÇA===================
function Asaas_ExcluirCobranca($id_cobranca)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['global'];

    $chaveAPI = $config['asaas_chave'];
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/payments/".$id_cobranca;

    $headers = [
        "accept: application/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);
    
    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}

//============================Excluir Cliente===================
function Asaas_ExcluirCliente($id)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['global'];

    $chaveAPI = $config['asaas_chave'];
    $baseUrl = "https://api.asaas.com";
    $url = $baseUrl . "/v3/customers/".$id;

    $headers = [
        "accept: application/json",
        "content-type: application/json",
        "access_token: ".$chaveAPI,
        "User-Agent: AutodocBrasil/1.0"
    ];

    $ch = curl_init($url);

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");

    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $erro = curl_error($ch);
        curl_close($ch);

        return [
            'status_code' => 0,
            'body' => ['erro' => $erro]
        ];
    }

    curl_close($ch);
    
    return [
        'status_code' => $httpCode,
        'body' => json_decode($response, true)
    ];
}
function pagamentoPlanoCriaTabela()
{
    global $dbGeralNET;
    static $ok = false;
    if ($ok) return;
        $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS empresa_pagamento_plano (
            id INT AUTO_INCREMENT PRIMARY KEY,
            idEmpresa INT NOT NULL,
            idCobranca VARCHAR(60) NOT NULL,
            ValidadeAnterior DATE NULL,
            ValidadeNova DATE NOT NULL,
            DataCad DATETIME NOT NULL,
            UNIQUE KEY uk_cobranca (idCobranca)
        )");
    $ok = true;
}

function LiberarSistema($idEmpresa, $idCobranca = null)
{
    global $dbGeralNET;
    $idEmpresa = (int)$idEmpresa;
    if ($idEmpresa <= 0) return "Empresa não informada";

    try {
        // Evita somar 2x a mesma cobrança (polling + webhook / várias abas)
        pagamentoPlanoCriaTabela();
        if ($idCobranca) {
            $ja = ExSqlNET("SELECT id FROM empresa_pagamento_plano WHERE idCobranca = ? LIMIT 1", null, [$idCobranca]);
            if (!empty($ja)) return ""; // já liberado
        }

        $emp = ExSqlNET("SELECT e.ValidadePlano, p.Periodo FROM empresa e LEFT JOIN planos p ON p.id = e.Plano WHERE e.id = ? LIMIT 1", null, [$idEmpresa]);
        if (empty($emp)) return "Empresa não encontrada";
        $atual = $emp[0]['ValidadePlano'] ?? null;

        // Base = a maior entre hoje e a validade atual (quem paga adiantado não perde dias)
        $hoje = date('Y-m-d');
        $base = (!empty($atual) && $atual !== '0000-00-00' && $atual > $hoje) ? $atual : $hoje;

        switch (strtoupper((string)($emp[0]['Periodo'] ?? 'MENSAL'))) {
            case 'TRIMESTRAL': $inc = '+3 months'; break;
            case 'ANUAL':      $inc = '+1 year';   break;
            default:           $inc = '+1 month';
        }
        $validade = date('Y-m-d', strtotime($base . ' ' . $inc));

        $dbGeralNET->beginTransaction();
        if ($idCobranca) {
            $ins = $dbGeralNET->prepare("INSERT INTO empresa_pagamento_plano (idEmpresa, idCobranca, ValidadeAnterior, ValidadeNova, DataCad) VALUES (?, ?, ?, ?, NOW())");
            $ins->execute([$idEmpresa, $idCobranca, ($atual && $atual !== '0000-00-00') ? $atual : null, $validade]);
        }
        $stmt = $dbGeralNET->prepare("UPDATE empresa SET ValidadePlano = :ValidadePlano WHERE id = :idEmpresa");
        $stmt->execute([':ValidadePlano' => $validade, ':idEmpresa' => $idEmpresa]);
        $dbGeralNET->commit();
        return "";
    } catch (Throwable $e) {
        if ($dbGeralNET && $dbGeralNET->inTransaction()) $dbGeralNET->rollBack();
        // corrida: outra requisição já gravou esta cobrança
        if ($e instanceof PDOException && $e->getCode() == '23000') return "";
        return $e->getMessage();
    }
}

//=====================================================================
//  CUPONS DE ACESSO (cadastro sem PIX, acesso por X dias)
//=====================================================================
function cupomCriaTabelas()
{
    global $dbGeralNET;
    static $ok = false;
    if ($ok) return;
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS cupom (
        id INT AUTO_INCREMENT PRIMARY KEY,
        Codigo VARCHAR(40) NOT NULL,
        Dias INT NOT NULL,
        LimiteUsos INT NULL,
        Usos INT NOT NULL DEFAULT 0,
        ValidoAte DATE NULL,
        Ativo TINYINT(1) NOT NULL DEFAULT 1,
        Descricao VARCHAR(150) NULL,
        DataCad DATETIME NOT NULL,
        UNIQUE KEY uk_codigo (Codigo)
    )");
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS cupom_uso (
        id INT AUTO_INCREMENT PRIMARY KEY,
        idCupom INT NOT NULL,
        idEmpresa INT NOT NULL,
        Codigo VARCHAR(40) NOT NULL,
        Dias INT NOT NULL,
        DataUso DATETIME NOT NULL,
        KEY ix_cupom (idCupom)
    )");
    $ok = true;
}

function cupomNormaliza($codigo)
{
    return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$codigo));
}

/** Retorna ['ok'=>true,'cupom'=>[...]] ou ['ok'=>false,'mensagem'=>'...']. $travar = SELECT ... FOR UPDATE (usar dentro de transação) */
function cupomValida($codigo, $travar = false)
{
    cupomCriaTabelas();
    $codigo = cupomNormaliza($codigo);
    if ($codigo === '') return ['ok' => false, 'mensagem' => 'Informe o cupom.'];
    $c = ExSqlNET("SELECT * FROM cupom WHERE Codigo = ? LIMIT 1" . ($travar ? " FOR UPDATE" : ""), null, [$codigo]);
    if (empty($c)) return ['ok' => false, 'mensagem' => 'Cupom inválido.'];
    $c = $c[0];
    if ((int)$c['Ativo'] !== 1) return ['ok' => false, 'mensagem' => 'Cupom inativo.'];
    if (!empty($c['ValidoAte']) && $c['ValidoAte'] < date('Y-m-d')) return ['ok' => false, 'mensagem' => 'Cupom expirado.'];
    if ($c['LimiteUsos'] !== null && $c['LimiteUsos'] !== '' && (int)$c['Usos'] >= (int)$c['LimiteUsos']) return ['ok' => false, 'mensagem' => 'Cupom esgotado.'];
    $c['Dias'] = max(1, min(30, (int)$c['Dias']));
    return ['ok' => true, 'cupom' => $c];
}

//=====================================================================
//  E-MAIL GENÉRICO + CRM (disparo em lote com LOG)
//=====================================================================

/**
 * Envia um e-mail usando o SMTP configurado em globals.php (PHPMailer).
 *
 * $opcoes (todas opcionais):
 *   'nomeRemetente' => nome exibido no "De"           (padrão: remetente_nome do globals)
 *   'responderPara' => e-mail para o "Responder a"
 *   'responderNome' => nome do "Responder a"
 *   'textoPuro'     => versão texto (AltBody)
 *   'anexos'        => [caminho => nomeArquivo, ...]
 *   'mailer'        => instância PHPMailer já conectada (reuso em lote, SMTPKeepAlive)
 *
 * Retorna ['ok' => bool, 'erro' => string]
 */
function enviaEmailGenerico($emailPara, $assunto, $html, $opcoes = [])
{
    $emailPara = trim((string)$emailPara);
    if ($emailPara === '') {
        return ['ok' => false, 'erro' => 'E-mail não informado'];
    }
    if (!filter_var($emailPara, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'erro' => 'E-mail inválido'];
    }

    $mail = $opcoes['mailer'] ?? criaMailerSmtp($opcoes['nomeRemetente'] ?? null);
    if (!$mail) {
        return ['ok' => false, 'erro' => 'Configuração SMTP indisponível'];
    }

    try {
        $mail->clearAddresses();
        $mail->clearReplyTos();
        $mail->clearAttachments();

        if (!empty($opcoes['nomeRemetente'])) {
            $mail->FromName = $opcoes['nomeRemetente'];
        }
        $mail->addAddress($emailPara);
        if (!empty($opcoes['responderPara']) && filter_var($opcoes['responderPara'], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($opcoes['responderPara'], $opcoes['responderNome'] ?? '');
        }
        foreach (($opcoes['anexos'] ?? []) as $caminho => $nomeArq) {
            if (is_file($caminho)) $mail->addAttachment($caminho, $nomeArq);
        }

        $mail->isHTML(true);
        $mail->Subject = $assunto;
        $mail->Body    = $html;
        $mail->AltBody = $opcoes['textoPuro'] ?? trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $html)), ENT_QUOTES, 'UTF-8'));

        $mail->send();
        return ['ok' => true, 'erro' => ''];
    } catch (\Throwable $e) {
        $erro = $mail->ErrorInfo ?: $e->getMessage();
        // conexão SMTP pode ter caído no meio do lote — reabre na próxima
        if (isset($opcoes['mailer'])) { try { $mail->getSMTPInstance()->reset(); } catch (\Throwable $x) {} }
        return ['ok' => false, 'erro' => $erro];
    }
}

/** Cria um PHPMailer já configurado com o SMTP do globals.php */
function criaMailerSmtp($nomeRemetente = null, $manterConexao = false)
{
    require_once __DIR__ . '/globals.php';
    $config = $GLOBALS['EMAIL_SMTP'] ?? null;
    if (!$config || empty($config['usuario']) || empty($config['senha_app'])) {
        return null;
    }

    $mail = new PHPMailer(true);
    $mail->CharSet  = 'UTF-8';
    $mail->Encoding = 'base64';
    $mail->isSMTP();
    $mail->Host       = $config['host'] ?? 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $config['usuario'];
    $mail->Password   = $config['senha_app'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = (int)($config['porta'] ?? 587);
    $mail->Timeout    = 20;
    $mail->SMTPKeepAlive = $manterConexao;
    $mail->setFrom($config['usuario'], $nomeRemetente ?: ($config['remetente_nome'] ?? 'AutoDoc'));
    return $mail;
}

/** Layout HTML padrão (laranja) para e-mails enviados pelo sistema/CRM */
function emailLayoutPadrao($tituloEmpresa, $corpoTexto, $rodape = '')
{
    $corpo = nl2br(htmlspecialchars($corpoTexto, ENT_QUOTES, 'UTF-8'));
    // links clicáveis
    $corpo = preg_replace('~(https?://[^\s<]+)~i', '<a href="$1" style="color:#ea580c;">$1</a>', $corpo);
    $tit   = htmlspecialchars($tituloEmpresa, ENT_QUOTES, 'UTF-8');
    $rod   = $rodape !== '' ? $rodape : 'Mensagem enviada por ' . $tit . ' através do AutoDoc Gerencial.';

    return "
    <div style='margin:0;padding:24px 12px;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;'>
      <table role='presentation' width='100%' cellpadding='0' cellspacing='0' style='max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;'>
        <tr><td style='background:#f97316;background:linear-gradient(135deg,#f97316,#ea580c);padding:20px 28px;color:#ffffff;font-size:20px;font-weight:bold;'>{$tit}</td></tr>
        <tr><td style='padding:28px;color:#1f2937;font-size:15px;line-height:1.65;'>{$corpo}</td></tr>
        <tr><td style='padding:16px 28px;background:#fff7ed;border-top:1px solid #fed7aa;color:#9a3412;font-size:12px;'>{$rod}</td></tr>
      </table>
    </div>";
}

/** Cria as tabelas de LOG do CRM (idempotente) */
function crmCriaTabelasLog()
{
    global $dbGeralNET;
    static $feito = false;
    if ($feito) return;
    $dbGeralNET->exec("
        CREATE TABLE IF NOT EXISTS `crm_lotes` (
          `id` int NOT NULL AUTO_INCREMENT,
          `idEmpresa` int NOT NULL,
          `idUser` int DEFAULT NULL,
          `Canal` varchar(20) NOT NULL,
          `idModelo` int DEFAULT NULL,
          `NomeModelo` varchar(200) DEFAULT NULL,
          `Assunto` varchar(300) DEFAULT NULL,
          `Mensagem` text,
          `Total` int NOT NULL DEFAULT 0,
          `Enviados` int NOT NULL DEFAULT 0,
          `Falhas` int NOT NULL DEFAULT 0,
          `Invalidos` int NOT NULL DEFAULT 0,
          `SemContato` int NOT NULL DEFAULT 0,
          `DataInicio` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `DataFim` datetime DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_empresa_data` (`idEmpresa`,`DataInicio`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $dbGeralNET->exec("
        CREATE TABLE IF NOT EXISTS `crm_lote_itens` (
          `id` int NOT NULL AUTO_INCREMENT,
          `idLote` int NOT NULL,
          `idEmpresa` int NOT NULL,
          `idForcli` int DEFAULT NULL,
          `NomeCliente` varchar(200) DEFAULT NULL,
          `Destino` varchar(200) DEFAULT NULL,
          `Status` varchar(20) NOT NULL,
          `Erro` varchar(500) DEFAULT NULL,
          `DataEnvio` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_lote` (`idLote`),
          KEY `idx_empresa_cliente` (`idEmpresa`,`idForcli`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $feito = true;
}

/**
 * Substitui as variáveis {{nome}}, {{empresa}}, {{placa}}, {{valor}}, {{data}},
 * {{documento}}, {{telefone}}, {{email}} pelos dados do cliente.
 */
function crmAplicaVariaveis($texto, $cliente, $empresa)
{
    $primeiroNome = trim(explode(' ', trim($cliente['Nome'] ?? ''))[0] ?? '');
    $mapa = [
        '{{nome}}'         => $cliente['Nome'] ?? '',
        '{{primeiro_nome}}'=> $primeiroNome,
        '{{empresa}}'      => $empresa['Nome'] ?? '',
        '{{placa}}'        => $cliente['UltimaPlaca'] ?? '',
        '{{valor}}'        => number_format((float)($cliente['ValorAberto'] ?? 0), 2, ',', '.'),
        '{{data}}'         => date('d/m/Y'),
        '{{documento}}'    => $cliente['Documento'] ?? '',
        '{{telefone}}'     => $cliente['Telefone'] ?? '',
        '{{email}}'        => $cliente['Email'] ?? '',
    ];
    return strtr((string)$texto, $mapa);
}

/** Busca dados do cliente usados nas variáveis (última placa, valor em aberto) */
function crmDadosClientes($idEmpresa, array $ids)
{
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = ExSqlNET("
        SELECT f.id, f.Nome, f.Documento, f.Telefone, f.Email,
               (SELECT m.PlacaVeiculo FROM movimento m
                 WHERE m.Forcli=f.id AND m.idEmpresa=f.idEmpresa AND m.PlacaVeiculo<>''
                 ORDER BY m.Data DESC, m.id DESC LIMIT 1) AS UltimaPlaca,
               (SELECT COALESCE(SUM(mi.TotalItem),0) FROM movimento m
                  JOIN movimentoitem mi ON mi.ControleMovimento=m.id AND mi.idEmpresa=m.idEmpresa
                 WHERE m.Forcli=f.id AND m.idEmpresa=f.idEmpresa AND m.Status IN (0,3)) AS ValorAberto
          FROM forcli f
         WHERE f.idEmpresa=? AND f.id IN ($in)", null, array_merge([(int)$idEmpresa], $ids));
    $out = [];
    foreach ($rows as $r) $out[(int)$r['id']] = $r;
    return $out;
}

/**
 * 1) Cria o LOTE de disparo do CRM. A tela só passa os clientes e o modelo (ou o texto).
 *
 * $dados:
 *   'canal'     => 'email' | 'whatsapp'
 *   'idModelo'  => id do crm_modelos (opcional — usa Assunto/Mensagem do modelo)
 *   'assunto'   => assunto (sobrepõe o do modelo, se informado)
 *   'mensagem'  => mensagem (sobrepõe a do modelo, se informada)
 *
 * Cada cliente vira um item em crm_lote_itens. Quem não tem contato / tem contato
 * inválido já é registrado na hora (SEM_CONTATO / INVALIDO); os demais ficam PENDENTE.
 * Retorna ['ok'=>true,'idLote'=>N,'total'=>N,'pendentes'=>N] ou ['ok'=>false,'erro'=>...]
 */
function crmCriaLote($idEmpresa, $idUser, array $idsClientes, array $dados)
{
    global $dbGeralNET;
    crmCriaTabelasLog();

    $idEmpresa = (int)$idEmpresa;
    $canal     = ($dados['canal'] ?? 'email') === 'whatsapp' ? 'whatsapp' : 'email';
    $ids       = array_values(array_unique(array_filter(array_map('intval', $idsClientes))));
    if (!$ids) return ['ok' => false, 'erro' => 'Selecione ao menos um cliente.'];

    $modelo = null;
    if (!empty($dados['idModelo'])) {
        $r = ExSqlNET("SELECT * FROM crm_modelos WHERE id=? AND (idEmpresa=? OR ModeloSistema=1 OR Publico=1) AND Inativo=0",
                      null, [(int)$dados['idModelo'], $idEmpresa]);
        $modelo = $r[0] ?? null;
    }
    $assunto  = trim($dados['assunto']  ?? '') !== '' ? trim($dados['assunto'])  : trim($modelo['Assunto']  ?? '');
    $mensagem = trim($dados['mensagem'] ?? '') !== '' ? trim($dados['mensagem']) : trim($modelo['Mensagem'] ?? '');
    $cfgEmp = configEmpresa($idEmpresa);
    if ($mensagem === '' && !($canal === 'whatsapp' && (trim($dados['whatsTemplate'] ?? '') !== '' || trim($modelo['WhatsTemplate'] ?? '') !== ''))) {
        return ['ok' => false, 'erro' => 'Digite a mensagem ou escolha um modelo.'];
    }
    if ($canal === 'email' && !emailEmpresaConfigurado($cfgEmp)) {
        return ['ok' => false, 'naoConfigurado' => 'email', 'erro' => 'O envio de e-mail ainda não foi configurado. Acesse Configurações do CRM.'];
    }
    if ($canal === 'email' && $assunto === '') $assunto = 'Mensagem de {{empresa}}';

    /* WhatsApp: template aprovado (padrão) ou texto livre (só janela de 24h) */
    $waModo = null; $waTpl = null; $waIdioma = null; $waParams = null;
    if ($canal === 'whatsapp') {
        whatsMigracao();
        if (!whatsEmpresaConfigurado($cfgEmp)) {
            return ['ok' => false, 'naoConfigurado' => 'whatsapp', 'erro' => 'O WhatsApp ainda não foi configurado. Acesse Configurações do CRM.'];
        }
        $waTpl = trim($dados['whatsTemplate'] ?? '') ?: trim($modelo['WhatsTemplate'] ?? '');
        if ($waTpl !== '') {
            $waModo   = 'template';
            $waIdioma = trim($dados['whatsIdioma'] ?? '') ?: (trim($modelo['WhatsIdioma'] ?? '') ?: 'pt_BR');
            $prm = $dados['whatsParams'] ?? ($modelo['WhatsParams'] ?? '[]');
            $prm = is_array($prm) ? $prm : (json_decode((string)$prm, true) ?: []);
            $waParams = json_encode(array_values(array_map('strval', $prm)), JSON_UNESCAPED_UNICODE);
            if ($mensagem === '') $mensagem = '[template ' . $waTpl . ']';
        } else {
            $waModo = 'texto';
        }
    }
    /* Créditos: descobre a categoria do template na Meta e confere o saldo */
    $waCategoria = null; $precoUnit = 0.0;
    if ($canal === 'whatsapp') {
        crmCreditosMigracao();
        if ($waModo === 'template') {
            $lt = whatsListaTemplates($cfgEmp);
            if (!$lt['ok']) return ['ok' => false, 'erro' => 'Não foi possível validar o template na Meta: ' . $lt['erro']];
            foreach ($lt['templates'] as $t) if ($t['nome'] === $waTpl && $t['idioma'] === $waIdioma) { $waCategoria = $t['categoria']; break; }
            if (!$waCategoria) return ['ok' => false, 'erro' => "O template \"$waTpl\" ($waIdioma) não está aprovado na sua conta da Meta."];
        }
        $precoUnit = crmPrecoMensagem($waModo === 'template' ? $waCategoria : '');
    }

    $clientes = crmDadosClientes($idEmpresa, $ids);

    if ($canal === 'whatsapp' && $precoUnit > 0) {
        $validos = 0;
        foreach ($clientes as $cli) if (whatsNormalizaNumero($cli['Telefone'] ?? '') !== '') $validos++;
        $necessario = round($validos * $precoUnit, 2);
        $saldo = crmSaldoCreditos($idEmpresa);
        if ($saldo + 0.0001 < $necessario) {
            return ['ok' => false, 'semCredito' => true, 'saldo' => $saldo, 'necessario' => $necessario, 'qtd' => $validos, 'preco' => $precoUnit,
                    'erro' => 'Créditos insuficientes: este disparo custa R$ ' . number_format($necessario, 2, ',', '.') .
                              " ($validos mensagens) e seu saldo é R$ " . number_format($saldo, 2, ',', '.') . '.'];
        }
    }
    $dbGeralNET->prepare("INSERT INTO crm_lotes (idEmpresa,idUser,Canal,idModelo,NomeModelo,Assunto,Mensagem,Total" . ($waModo ? ",WhatsModo,WhatsTemplate,WhatsIdioma,WhatsParams,WhatsCategoria,PrecoUnit" : "") . ")
                          VALUES (?,?,?,?,?,?,?,?" . ($waModo ? ",?,?,?,?,?,?" : "") . ")")
        ->execute(array_merge([$idEmpresa, (int)$idUser, $canal, $modelo['id'] ?? null, $modelo['Nome'] ?? null, $assunto, $mensagem, count($ids)],
                              $waModo ? [$waModo, $waTpl ?: null, $waIdioma, $waParams, $waCategoria, $precoUnit] : []));
    $idLote = (int)$dbGeralNET->lastInsertId();

    $st = $dbGeralNET->prepare("INSERT INTO crm_lote_itens (idLote,idEmpresa,idForcli,NomeCliente,Destino,Status,Erro,DataEnvio)
                                VALUES (?,?,?,?,?,?,?,?)");
    $pend = 0;
    foreach ($ids as $idCli) {
        $cli = $clientes[$idCli] ?? null;
        $agora = date('Y-m-d H:i:s');
        if (!$cli) { $st->execute([$idLote, $idEmpresa, $idCli, null, '', 'FALHA', 'Cliente não encontrado', $agora]); continue; }

        if ($canal === 'email') {
            $dest = trim((string)$cli['Email']);
            if ($dest === '')                                  { $stt = 'SEM_CONTATO'; $erro = 'Cliente sem e-mail cadastrado'; }
            elseif (!filter_var($dest, FILTER_VALIDATE_EMAIL)) { $stt = 'INVALIDO';    $erro = 'Formato de e-mail inválido'; }
            else                                               { $stt = 'PENDENTE';    $erro = null; }
        } else {
            $tel  = trim((string)$cli['Telefone']);
            $dest = whatsNormalizaNumero($tel);
            if ($tel === '')             { $stt = 'SEM_CONTATO'; $erro = 'Cliente sem telefone cadastrado'; $dest = ''; }
            elseif ($dest === '')        { $stt = 'INVALIDO';    $erro = 'Telefone inválido/incompleto: ' . $tel; $dest = $tel; }
            else                         { $stt = 'PENDENTE';    $erro = null; }
        }
        if ($stt === 'PENDENTE') $pend++;
        $st->execute([$idLote, $idEmpresa, $idCli, $cli['Nome'], $dest, $stt, $erro, $agora]);
    }
    crmAtualizaTotaisLote($idLote);
    return ['ok' => true, 'idLote' => $idLote, 'total' => count($ids), 'pendentes' => $pend];
}

/**
 * 2) Processa os itens PENDENTES de um lote (em blocos, para não estourar o tempo
 *    do servidor). Chame repetidamente até 'restantes' = 0.
 */
function crmProcessaLote($idEmpresa, $idLote, $limite = 15)
{
    global $dbGeralNET;
    crmCriaTabelasLog();
    @set_time_limit(120);

    $lote = ExSqlNET("SELECT * FROM crm_lotes WHERE id=? AND idEmpresa=?", null, [(int)$idLote, (int)$idEmpresa])[0] ?? null;
    if (!$lote) return ['ok' => false, 'erro' => 'Lote não encontrado'];

    $itens = ExSqlNET("SELECT * FROM crm_lote_itens WHERE idLote=? AND Status='PENDENTE' ORDER BY id LIMIT " . (int)$limite,
                      null, [(int)$idLote]);
    if ($itens) {
        $empresa  = ExSqlNET("SELECT id, Nome, Email, Telefone FROM empresa WHERE id=?", null, [(int)$idEmpresa])[0] ?? ['Nome' => 'AutoDoc'];
        $clientes = crmDadosClientes($idEmpresa, array_map(fn($i) => (int)$i['idForcli'], $itens));
        $cfgEmp   = configEmpresa($idEmpresa);
        $ehWhats  = ($lote['Canal'] === 'whatsapp');
        $mailer   = (!$ehWhats && emailEmpresaConfigurado($cfgEmp)) ? criaMailerEmpresa($cfgEmp, true) : null;
        if ($ehWhats) whatsMigracao();
        $waParams = json_decode($lote['WhatsParams'] ?? '[]', true) ?: [];
        $upWa = $ehWhats ? $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status=?, Erro=?, DataEnvio=?, MsgId=?, Entrega=? WHERE id=?") : null;
        $nomeRem  = ($cfgEmp['EmailNomeRemetente'] ?? '') ?: ($empresa['Nome'] ?? null);
        $respPara = ($cfgEmp['EmailResponderPara'] ?? '') ?: ($empresa['Email'] ?? '');
        $up = $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status=?, Erro=?, DataEnvio=? WHERE id=?");

        foreach ($itens as $it) {
            $cli = $clientes[(int)$it['idForcli']] ?? null;
            if (!$cli)    { $up->execute(['FALHA', 'Cliente não encontrado', date('Y-m-d H:i:s'), $it['id']]); continue; }

            if ($ehWhats) {
                if (!whatsEmpresaConfigurado($cfgEmp)) { $up->execute(['FALHA', 'WhatsApp da empresa não configurado no CRM', date('Y-m-d H:i:s'), $it['id']]); continue; }
                $preco = (float)($lote['PrecoUnit'] ?? 0);
                if ($preco > 0 && crmSaldoCreditos($idEmpresa) + 0.0001 < $preco) {
                    $semCredito = true;   // itens ficam PENDENTES: após recarregar, "Continuar envio" retoma
                    break;
                }
                if (($lote['WhatsModo'] ?? '') === 'template') {
                    $params = array_map(fn($p) => crmAplicaVariaveis($p, $cli, $empresa), $waParams);
                    $r = whatsEnviaTemplate($cfgEmp, $it['Destino'], $lote['WhatsTemplate'], $lote['WhatsIdioma'] ?: 'pt_BR', $params);
                } else {
                    // Texto livre: se a conversa (janela de 24h) não está aberta, pede confirmação ao cliente
                    // com o template de convite e entrega a mensagem quando ele responder (webhook).
                    $r = whatsJanelaAberta($idEmpresa, $it['Destino'])
                        ? whatsEnviaTexto($cfgEmp, $it['Destino'], crmAplicaVariaveis($lote['Mensagem'], $cli, $empresa))
                        : ['ok' => false, 'codigo' => 131047, 'erro' => 'Fora da janela de 24h'];
                    if (!$r['ok'] && (int)($r['codigo'] ?? 0) === 131047) {
                        $c = crmWhatsPedeConfirmacao($idEmpresa, $cfgEmp, $empresa, $it, $idLote);
                        if ($c['semCredito'] ?? false) { $semCredito = true; break; }
                        if ($c['ok']) { usleep(60000); continue; }
                        $r = ['ok' => false, 'erro' => $c['erro'], 'codigo' => $c['codigo'] ?? 0];
                    }
                }
                if ($r['ok']) {
                    $upWa->execute(['ENVIADO', null, date('Y-m-d H:i:s'), $r['msgId'], 'sent', $it['id']]);
                    crmDebitaMensagem($idEmpresa, $idLote, $it['id'], $preco);
                } else {
                    $stt = whatsErroNumeroInvalido($r['codigo'] ?? 0) ? 'INVALIDO' : 'FALHA';
                    $upWa->execute([$stt, mb_substr($r['erro'], 0, 480), date('Y-m-d H:i:s'), null, null, $it['id']]);
                    // erros que valem para o lote todo: interrompe para não repetir N vezes
                    if (in_array((int)($r['codigo'] ?? 0), [190, 10, 200, 131042, 131031, 132001, 132000, 133010, 368], true)) {
                        $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status='FALHA', Erro=? WHERE idLote=? AND Status='PENDENTE'")
                            ->execute([mb_substr('Lote interrompido: ' . $r['erro'], 0, 480), (int)$idLote]);
                        break;
                    }
                }
                usleep(60000);
                continue;
            }

            if (!$mailer) { $up->execute(['FALHA', 'E-mail da empresa não configurado no CRM', date('Y-m-d H:i:s'), $it['id']]); continue; }

            $assunto = crmAplicaVariaveis($lote['Assunto'], $cli, $empresa);
            $texto   = crmAplicaVariaveis($lote['Mensagem'], $cli, $empresa);
            $r = enviaEmailGenerico($it['Destino'], $assunto, emailLayoutPadrao($empresa['Nome'] ?? 'AutoDoc', $texto), [
                'mailer'        => $mailer,
                'nomeRemetente' => $nomeRem,
                'responderPara' => $respPara,
                'responderNome' => $empresa['Nome'] ?? '',
                'textoPuro'     => $texto,
                'anexos'        => $GLOBALS['CRM_ANEXOS_LOTE'][(int)$idLote] ?? [],   // ex.: PDF do pedido (pedidoEnviaEmail)
            ]);
            if ($r['ok']) {
                $up->execute(['ENVIADO', null, date('Y-m-d H:i:s'), $it['id']]);
            } else {
                $stt = (stripos($r['erro'], 'recipient') !== false || stripos($r['erro'], 'Invalid address') !== false) ? 'INVALIDO' : 'FALHA';
                $up->execute([$stt, mb_substr($r['erro'], 0, 480), date('Y-m-d H:i:s'), $it['id']]);
            }
            usleep(150000); // evita bloqueio por excesso de envios no Gmail
        }
        if ($mailer) { try { $mailer->smtpClose(); } catch (\Throwable $e) {} }
    }

    $tot = crmAtualizaTotaisLote($idLote);
    $extra = ['idLote' => (int)$idLote];
    if (($lote['Canal'] ?? '') === 'whatsapp') {
        crmCreditosMigracao();
        $extra['custo'] = round((float)(ExSqlNET("SELECT CustoTotal FROM crm_lotes WHERE id=?", null, [(int)$idLote])[0]['CustoTotal'] ?? 0), 2);
        $extra['saldo'] = crmSaldoCreditos($idEmpresa);
        if (!empty($semCredito)) $extra['semCredito'] = true;
    }
    return ['ok' => true] + $extra + $tot;
}

/** Recalcula os contadores do lote e devolve o progresso */
function crmAtualizaTotaisLote($idLote)
{
    global $dbGeralNET;
    $c = ['ENVIADO' => 0, 'FALHA' => 0, 'INVALIDO' => 0, 'SEM_CONTATO' => 0, 'PENDENTE' => 0, 'PENDENTE_API' => 0, 'AGUARDANDO' => 0];
    foreach (ExSqlNET("SELECT Status, COUNT(*) n FROM crm_lote_itens WHERE idLote=? GROUP BY Status", null, [(int)$idLote]) as $r) {
        $c[$r['Status']] = (int)$r['n'];
    }
    $total = array_sum($c);
    $dbGeralNET->prepare("UPDATE crm_lotes SET Total=?, Enviados=?, Falhas=?, Invalidos=?, SemContato=?,
                          DataFim = IF(?=0, NOW(), NULL) WHERE id=?")
        ->execute([$total, $c['ENVIADO'], $c['FALHA'] + $c['PENDENTE_API'], $c['INVALIDO'], $c['SEM_CONTATO'], $c['PENDENTE'], (int)$idLote]);
    return [
        'total' => $total, 'enviados' => $c['ENVIADO'], 'falhas' => $c['FALHA'], 'invalidos' => $c['INVALIDO'],
        'semContato' => $c['SEM_CONTATO'], 'pendenteApi' => $c['PENDENTE_API'], 'restantes' => $c['PENDENTE'],
        'aguardando' => $c['AGUARDANDO'],
    ];
}

/** Atalho: cria e processa o lote inteiro de uma vez (uso em rotinas/cron) */
function crmEnviaLote($idEmpresa, $idUser, array $idsClientes, array $dados)
{
    $r = crmCriaLote($idEmpresa, $idUser, $idsClientes, $dados);
    if (!$r['ok']) return $r;
    @set_time_limit(0);
    do { $p = crmProcessaLote($idEmpresa, $r['idLote'], 25); } while ($p['ok'] && $p['restantes'] > 0);
    return $p;
}

//=====================================================================
//  CONFIGURAÇÃO POR EMPRESA (e-mail / WhatsApp do CRM) — tabela config_empresa
//  (a tabela `config` é global, de uma linha só; por isso uma tabela própria por idEmpresa)
//=====================================================================
function configEmpresaCriaTabela()
{
    global $dbGeralNET;
    static $feito = false;
    if ($feito) return;
    $dbGeralNET->exec("
        CREATE TABLE IF NOT EXISTS `config_empresa` (
          `idEmpresa` int NOT NULL,
          `EmailRemetente` varchar(200) DEFAULT NULL,
          `EmailNomeRemetente` varchar(200) DEFAULT NULL,
          `EmailSmtpHost` varchar(200) DEFAULT 'smtp.gmail.com',
          `EmailSmtpPorta` int DEFAULT 587,
          `EmailSmtpSeguranca` varchar(10) DEFAULT 'tls',
          `EmailSmtpUsuario` varchar(200) DEFAULT NULL,
          `EmailSmtpSenha` text,
          `EmailResponderPara` varchar(200) DEFAULT NULL,
          `EmailAtivo` tinyint(1) NOT NULL DEFAULT 0,
          `EmailTestadoEm` datetime DEFAULT NULL,
          `WhatsProvedor` varchar(30) DEFAULT 'meta',
          `WhatsNumero` varchar(30) DEFAULT NULL,
          `WhatsPhoneNumberId` varchar(100) DEFAULT NULL,
          `WhatsBusinessId` varchar(100) DEFAULT NULL,
          `WhatsToken` text,
          `WhatsAtivo` tinyint(1) NOT NULL DEFAULT 0,
          `CrmBoasVindasVisto` tinyint(1) NOT NULL DEFAULT 0,
          `DataAlt` datetime DEFAULT NULL,
          `idUserAlt` int DEFAULT NULL,
          PRIMARY KEY (`idEmpresa`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $feito = true;
}

/** Criptografa/descriptografa segredos (senha SMTP, token WhatsApp) com AES-256 */
function cfgCripto($texto)
{
    if ($texto === null || $texto === '') return '';
    require_once __DIR__ . '/globals.php';
    $chave = hash('sha256', $GLOBALS['APP_CHAVE_CRIPTO'] ?? 'autodoc', true);
    $iv = random_bytes(16);
    return 'enc:' . base64_encode($iv . openssl_encrypt($texto, 'AES-256-CBC', $chave, OPENSSL_RAW_DATA, $iv));
}
function cfgDescripto($valor)
{
    if (!$valor) return '';
    if (strpos($valor, 'enc:') !== 0) return $valor;
    require_once __DIR__ . '/globals.php';
    $chave = hash('sha256', $GLOBALS['APP_CHAVE_CRIPTO'] ?? 'autodoc', true);
    $bin = base64_decode(substr($valor, 4));
    $r = openssl_decrypt(substr($bin, 16), 'AES-256-CBC', $chave, OPENSSL_RAW_DATA, substr($bin, 0, 16));
    return $r === false ? '' : $r;
}

/** Lê a configuração da empresa (segredos já descriptografados). Retorna array (vazio se não existir) */
function configEmpresa($idEmpresa)
{
    configEmpresaCriaTabela();
    $r = ExSqlNET("SELECT * FROM config_empresa WHERE idEmpresa=?", null, [(int)$idEmpresa])[0] ?? [];
    if ($r) {
        $r['EmailSmtpSenha'] = cfgDescripto($r['EmailSmtpSenha'] ?? '');
        $r['WhatsToken']     = cfgDescripto($r['WhatsToken'] ?? '');
        $r['WhatsAppSecret'] = cfgDescripto($r['WhatsAppSecret'] ?? '');
    }
    return $r;
}

/** Salva campos da configuração da empresa (upsert). Segredos vazios mantêm o valor atual. */
function salvaConfigEmpresa($idEmpresa, array $campos, $idUser = null)
{
    global $dbGeralNET;
    configEmpresaCriaTabela();
    $permitidos = ['EmailRemetente','EmailNomeRemetente','EmailSmtpHost','EmailSmtpPorta','EmailSmtpSeguranca','EmailSmtpUsuario',
                   'EmailSmtpSenha','EmailResponderPara','EmailAtivo','EmailTestadoEm','WhatsProvedor','WhatsNumero',
                   'WhatsPhoneNumberId','WhatsBusinessId','WhatsToken','WhatsAtivo','CrmBoasVindasVisto',
                   'WhatsTestadoEm','WhatsNomeVerificado','WhatsAppSecret'];
    $dados = [];
    foreach ($campos as $k => $v) {
        if (!in_array($k, $permitidos, true)) continue;
        if (in_array($k, ['EmailSmtpSenha', 'WhatsToken', 'WhatsAppSecret'], true)) {
            if ($v === null || $v === '') continue;          // não apaga segredo existente
            $v = cfgCripto($v);
        }
        $dados[$k] = $v;
    }
    $dados['DataAlt'] = date('Y-m-d H:i:s');
    $dados['idUserAlt'] = $idUser;
    $cols = array_keys($dados);
    $sql = "INSERT INTO config_empresa (idEmpresa," . implode(',', $cols) . ") VALUES (?" . str_repeat(',?', count($cols)) . ")
            ON DUPLICATE KEY UPDATE " . implode(',', array_map(fn($c) => "$c=VALUES($c)", $cols));
    $dbGeralNET->prepare($sql)->execute(array_merge([(int)$idEmpresa], array_values($dados)));
}

/** true se a empresa configurou o e-mail do CRM */
function emailEmpresaConfigurado($cfg)
{
    return !empty($cfg['EmailAtivo']) && !empty($cfg['EmailSmtpHost'])
        && !empty($cfg['EmailSmtpUsuario'] ?: $cfg['EmailRemetente']) && !empty($cfg['EmailSmtpSenha']);
}
/** true se a empresa configurou o WhatsApp do CRM */
function whatsEmpresaConfigurado($cfg)
{
    return !empty($cfg['WhatsAtivo']) && !empty($cfg['WhatsPhoneNumberId']) && !empty($cfg['WhatsToken']);
}

/** Cria um PHPMailer com o SMTP da EMPRESA (null se não configurado) */
function criaMailerEmpresa($cfg, $manterConexao = false)
{
    if (!$cfg || empty($cfg['EmailSmtpHost']) || empty($cfg['EmailSmtpSenha'])) return null;
    $mail = new PHPMailer(true);
    $mail->CharSet  = 'UTF-8';
    $mail->Encoding = 'base64';
    $mail->isSMTP();
    $mail->Host       = $cfg['EmailSmtpHost'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $cfg['EmailSmtpUsuario'] ?: $cfg['EmailRemetente'];
    $mail->Password   = $cfg['EmailSmtpSenha'];
    $mail->SMTPSecure = ($cfg['EmailSmtpSeguranca'] ?? 'tls') === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = (int)($cfg['EmailSmtpPorta'] ?: 587);
    $mail->Timeout    = 20;
    $mail->SMTPKeepAlive = $manterConexao;
    $mail->setFrom($cfg['EmailRemetente'] ?: $mail->Username, $cfg['EmailNomeRemetente'] ?: '');
    return $mail;
}

//=====================================================================
//  WHATSAPP — API OFICIAL DA META (WhatsApp Business Cloud API)
//  Documentação: https://developers.facebook.com/docs/whatsapp/cloud-api
//
//  Regra importante da Meta: a EMPRESA só pode iniciar conversa com um
//  TEMPLATE APROVADO. Texto livre só funciona se o cliente mandou mensagem
//  para o número nas últimas 24h. Por isso o disparo em lote usa template.
//=====================================================================
const WHATS_GRAPH_VERSAO = 'v21.0';

/** Adiciona coluna se não existir (migração leve, idempotente) */
function dbAddColunaSeFaltar($tabela, $coluna, $definicao)
{
    global $dbGeralNET;
    $st = $dbGeralNET->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?");
    $st->execute([$tabela, $coluna]);
    if (!(int)$st->fetchColumn()) {
        $dbGeralNET->exec("ALTER TABLE `$tabela` ADD COLUMN `$coluna` $definicao");
    }
}

/** Colunas extras usadas pela integração do WhatsApp (idempotente) */
function whatsMigracao()
{
    static $feito = false;
    if ($feito) return;
    crmCriaTabelasLog();
    configEmpresaCriaTabela();
    dbAddColunaSeFaltar('crm_lotes', 'WhatsModo', "varchar(10) DEFAULT NULL");            // template | texto
    dbAddColunaSeFaltar('crm_lotes', 'WhatsTemplate', "varchar(200) DEFAULT NULL");
    dbAddColunaSeFaltar('crm_lotes', 'WhatsIdioma', "varchar(20) DEFAULT NULL");
    dbAddColunaSeFaltar('crm_lotes', 'WhatsParams', "text");                               // JSON: ["{{nome}}","{{placa}}"]
    dbAddColunaSeFaltar('crm_lote_itens', 'MsgId', "varchar(120) DEFAULT NULL");           // wamid retornado pela Meta
    dbAddColunaSeFaltar('crm_lote_itens', 'Entrega', "varchar(20) DEFAULT NULL");          // sent | delivered | read | failed
    dbAddColunaSeFaltar('crm_lote_itens', 'DataEntrega', "datetime DEFAULT NULL");
    dbAddColunaSeFaltar('crm_modelos', 'WhatsTemplate', "varchar(200) DEFAULT NULL");
    dbAddColunaSeFaltar('crm_modelos', 'WhatsIdioma', "varchar(20) DEFAULT NULL");
    dbAddColunaSeFaltar('crm_modelos', 'WhatsParams', "text");
    dbAddColunaSeFaltar('config_empresa', 'WhatsTestadoEm', "datetime DEFAULT NULL");
    dbAddColunaSeFaltar('config_empresa', 'WhatsNomeVerificado', "varchar(200) DEFAULT NULL");
    dbAddColunaSeFaltar('config_empresa', 'WhatsAppSecret', "text");
    dbAddColunaSeFaltar('config_empresa', 'WhatsTemplateConfirmacao', "varchar(200) DEFAULT NULL");  // template usado para abrir a conversa
    dbAddColunaSeFaltar('crm_lote_itens', 'Pendente', "text");             // JSON do que falta entregar (ex.: PDF) quando o cliente responder
    global $dbGeralNET;
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS crm_whats_janela (
        idEmpresa INT NOT NULL,
        Numero VARCHAR(30) NOT NULL,
        UltimaRecebida DATETIME NOT NULL,
        PRIMARY KEY (idEmpresa, Numero)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    try { $dbGeralNET->exec("CREATE INDEX idx_msgid ON crm_lote_itens (MsgId)"); } catch (\Throwable $e) {}
    $feito = true;
}

/**
 * Chamada genérica à Graph API.
 * Retorna ['ok'=>bool, 'http'=>int, 'dados'=>array, 'erro'=>string, 'codigo'=>int]
 */
function whatsApi($cfg, $metodo, $caminho, $corpo = null, $query = [])
{
    $token = $cfg['WhatsToken'] ?? '';
    if ($token === '') return ['ok' => false, 'http' => 0, 'dados' => [], 'erro' => 'Token do WhatsApp não configurado', 'codigo' => 0];

    $url = 'https://graph.facebook.com/' . WHATS_GRAPH_VERSAO . '/' . ltrim($caminho, '/');
    if ($query) $url .= '?' . http_build_query($query);

    $ch = curl_init($url);
    $headers = ['Authorization: Bearer ' . $token];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST  => strtoupper($metodo),
    ]);
    if ($corpo !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $resp = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errC = curl_error($ch);
    curl_close($ch);

    if ($resp === false) return ['ok' => false, 'http' => 0, 'dados' => [], 'erro' => 'Falha de conexão com a Meta: ' . $errC, 'codigo' => 0];
    $dados = json_decode($resp, true) ?: [];
    if ($http >= 200 && $http < 300 && empty($dados['error'])) {
        return ['ok' => true, 'http' => $http, 'dados' => $dados, 'erro' => '', 'codigo' => 0];
    }
    $e = $dados['error'] ?? [];
    $codigo = (int)($e['code'] ?? 0);
    $msg = trim(($e['error_user_msg'] ?? '') ?: (($e['error_data']['details'] ?? '') ?: ($e['message'] ?? "HTTP $http")));
    return ['ok' => false, 'http' => $http, 'dados' => $dados, 'erro' => whatsTraduzErro($codigo, $msg), 'codigo' => $codigo];
}

/** Mensagens de erro da Meta em português (códigos mais comuns) */
function whatsTraduzErro($codigo, $msgOriginal)
{
    $mapa = [
        190    => 'Token de acesso inválido ou expirado. Gere um token permanente (usuário do sistema) na Meta.',
        10     => 'Permissão negada. O token precisa das permissões whatsapp_business_messaging e whatsapp_business_management.',
        200    => 'Permissão negada para este número/conta.',
        100    => 'Parâmetro inválido enviado à Meta.',
        131030 => 'Número de destino não está na lista de teste (conta em modo de teste da Meta).',
        131026 => 'Mensagem não entregue: o número não tem WhatsApp ou não pode receber mensagens.',
        131047 => 'Fora da janela de 24h: para iniciar conversa é preciso usar um template aprovado.',
        131048 => 'Envio limitado por spam/qualidade. Reduza o volume e revise o conteúdo.',
        131049 => 'A Meta não entregou para manter o engajamento saudável (limite de marketing por usuário).',
        131056 => 'Muitas mensagens para o mesmo número em pouco tempo.',
        131042 => 'Problema de pagamento na conta do WhatsApp Business (adicione/regularize a forma de pagamento na Meta).',
        131031 => 'Conta do WhatsApp Business bloqueada/restrita pela Meta.',
        132000 => 'Quantidade de variáveis diferente da exigida pelo template.',
        132001 => 'Template não existe ou não está aprovado neste idioma.',
        132005 => 'Texto do template ficou grande demais após preencher as variáveis.',
        132007 => 'Conteúdo viola a política de templates da Meta.',
        132012 => 'Formato das variáveis do template inválido.',
        133010 => 'Número de telefone não registrado na Cloud API.',
        130429 => 'Limite de envio por segundo atingido. Tente novamente em instantes.',
        80007  => 'Limite de chamadas da conta atingido. Aguarde e tente novamente.',
        368    => 'Conta temporariamente bloqueada por violação de política.',
    ];
    $base = $mapa[$codigo] ?? '';
    return $base !== '' ? "$base (Meta #$codigo)" : ($msgOriginal . ($codigo ? " (Meta #$codigo)" : ''));
}

/** true se o erro significa que o NÚMERO é o problema (vira status INVALIDO no log) */
function whatsErroNumeroInvalido($codigo)
{
    return in_array((int)$codigo, [131026, 131030], true);
}

/**
 * Normaliza telefone brasileiro para o formato da Meta (E.164 sem +): 55 + DDD + número.
 * Retorna '' se não for possível.
 */
function whatsNormalizaNumero($telefone)
{
    $n = preg_replace('/\D/', '', (string)$telefone);
    $n = ltrim($n, '0');
    if ($n === '') return '';
    if (strlen($n) >= 12 && substr($n, 0, 2) === '55') {
        // já tem DDI
    } elseif (strlen($n) === 10 || strlen($n) === 11) {
        $n = '55' . $n;
    } else {
        return strlen($n) >= 12 ? $n : '';   // número internacional ou incompleto
    }
    // celular sem o 9 (55 + DDD + 8 dígitos começando com 6-9) → acrescenta o 9
    if (strlen($n) === 12 && preg_match('/^55\d{2}[6-9]/', $n)) {
        $n = substr($n, 0, 4) . '9' . substr($n, 4);
    }
    return (strlen($n) === 12 || strlen($n) === 13) ? $n : '';
}

/** Testa a conexão: lê o número cadastrado na Meta. Retorna ok + nome verificado/qualidade */
function whatsTestaConexao($cfg)
{
    $r = whatsApi($cfg, 'GET', $cfg['WhatsPhoneNumberId'] ?? '', null,
                  ['fields' => 'display_phone_number,verified_name,quality_rating,code_verification_status']);
    if (!$r['ok']) return $r;
    $d = $r['dados'];
    return ['ok' => true, 'numero' => $d['display_phone_number'] ?? '', 'nome' => $d['verified_name'] ?? '',
            'qualidade' => $d['quality_rating'] ?? '', 'erro' => ''];
}

/**
 * Lista os templates APROVADOS da conta (WhatsApp Business Account ID obrigatório).
 * Retorna ['ok'=>true,'templates'=>[['nome','idioma','categoria','corpo','qtdParams','cabecalho'],...]]
 */
function whatsListaTemplates($cfg)
{
    if (empty($cfg['WhatsBusinessId'])) {
        return ['ok' => false, 'erro' => 'Informe o WhatsApp Business Account ID nas Configurações para listar os templates.'];
    }
    $lista = []; $after = null; $voltas = 0;
    do {
        $q = ['fields' => 'name,language,status,category,components,parameter_format', 'limit' => 100];
        if ($after) $q['after'] = $after;
        $r = whatsApi($cfg, 'GET', $cfg['WhatsBusinessId'] . '/message_templates', null, $q);
        if (!$r['ok']) return $r;
        foreach ($r['dados']['data'] ?? [] as $t) {
            if (($t['status'] ?? '') !== 'APPROVED') continue;
            $corpo = ''; $cab = ''; $cabTipo = ''; $botoesVar = false;
            foreach ($t['components'] ?? [] as $c) {
                if (($c['type'] ?? '') === 'BODY')   $corpo = $c['text'] ?? '';
                if (($c['type'] ?? '') === 'HEADER') { $cabTipo = $c['format'] ?? ''; $cab = $c['text'] ?? ''; }
                if (($c['type'] ?? '') === 'BUTTONS') {
                    foreach ($c['buttons'] ?? [] as $b) if (!empty($b['url']) && strpos($b['url'], '{{') !== false) $botoesVar = true;
                }
            }
            // variáveis podem ser posicionais {{1}} ou nomeadas {{nome_cliente}}
            preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $corpo, $m);
            $vars    = array_values(array_unique($m[1]));
            $nomeado = (strtoupper($t['parameter_format'] ?? '') === 'NAMED')
                       || ($vars && !ctype_digit((string)$vars[0]));
            $lista[] = [
                'nome'       => $t['name'],
                'idioma'     => $t['language'] ?? 'pt_BR',
                'categoria'  => $t['category'] ?? '',
                'corpo'      => $corpo,
                'formato'    => $nomeado ? 'NAMED' : 'POSITIONAL',
                'nomesParams'=> $nomeado ? $vars : [],
                'qtdParams'  => $nomeado ? count($vars) : ($vars ? max(array_map('intval', $vars)) : 0),
                'cabecalho'  => $cab,
                'cabTipo'    => $cabTipo,
                'suportado'  => !in_array($cabTipo, ['IMAGE', 'VIDEO', 'DOCUMENT'], true) && strpos($cab, '{{') === false && !$botoesVar,
            ];
        }
        $after = $r['dados']['paging']['cursors']['after'] ?? null;
        $temMais = !empty($r['dados']['paging']['next']);
    } while ($temMais && $after && ++$voltas < 10);
    return ['ok' => true, 'templates' => $lista];
}

/** Envia mensagem de TEXTO livre (só entrega se o cliente falou com você nas últimas 24h) */
function whatsEnviaTexto($cfg, $numero, $texto)
{
    $num = whatsNormalizaNumero($numero);
    if ($num === '') return ['ok' => false, 'erro' => 'Número de telefone inválido', 'codigo' => 131026];
    $r = whatsApi($cfg, 'POST', $cfg['WhatsPhoneNumberId'] . '/messages', [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $num,
        'type'              => 'text',
        'text'              => ['preview_url' => true, 'body' => mb_substr($texto, 0, 4096)],
    ]);
    return $r['ok'] ? ['ok' => true, 'msgId' => $r['dados']['messages'][0]['id'] ?? '', 'erro' => '']
                    : ['ok' => false, 'erro' => $r['erro'], 'codigo' => $r['codigo']];
}

/** Dados de um template aprovado (formato/variáveis), com cache por requisição */
function whatsInfoTemplate($cfg, $template, $idioma = 'pt_BR')
{
    static $cache = [];
    $k = ($cfg['WhatsBusinessId'] ?? '') . '|';
    if (!isset($cache[$k])) {
        $r = whatsListaTemplates($cfg);
        $cache[$k] = $r['ok'] ? $r['templates'] : [];
    }
    $achou = null;
    foreach ($cache[$k] as $t) {
        if ($t['nome'] !== $template) continue;
        if ($t['idioma'] === $idioma) return $t;
        $achou = $achou ?: $t;
    }
    return $achou;
}

/**
 * Envia um TEMPLATE aprovado.
 * $parametros = ['João', 'ABC1D23', ...] na ordem de {{1}}, {{2}}...
 */
function whatsEnviaTemplate($cfg, $numero, $template, $idioma = 'pt_BR', array $parametros = [])
{
    $num = whatsNormalizaNumero($numero);
    if ($num === '') return ['ok' => false, 'erro' => 'Número de telefone inválido', 'codigo' => 131026];
    $tpl = ['name' => $template, 'language' => ['code' => $idioma ?: 'pt_BR']];

    // Ajusta os parâmetros ao formato REAL do template (evita Meta #132012 / #132000)
    $info = whatsInfoTemplate($cfg, $template, $idioma ?: 'pt_BR');
    $parametros = array_values($parametros);
    if ($info) {
        $qtd = (int)$info['qtdParams'];
        $parametros = array_slice(array_pad($parametros, $qtd, '-'), 0, $qtd);
    }
    if ($parametros) {
        $nomes = ($info && $info['formato'] === 'NAMED') ? $info['nomesParams'] : [];
        $lst = [];
        foreach ($parametros as $i => $v) {
            // a Meta não aceita quebra de linha/tab nem 4+ espaços seguidos dentro da variável
            $v = trim(preg_replace('/\s{2,}|[
\n\t]+/', ' ', (string)$v));
            $p = ['type' => 'text', 'text' => $v !== '' ? mb_substr($v, 0, 1000) : '-'];
            if (isset($nomes[$i])) $p['parameter_name'] = $nomes[$i];
            $lst[] = $p;
        }
        $tpl['components'] = [['type' => 'body', 'parameters' => $lst]];
    }
    $r = whatsApi($cfg, 'POST', $cfg['WhatsPhoneNumberId'] . '/messages', [
        'messaging_product' => 'whatsapp',
        'recipient_type'    => 'individual',
        'to'                => $num,
        'type'              => 'template',
        'template'          => $tpl,
    ]);
    return $r['ok'] ? ['ok' => true, 'msgId' => $r['dados']['messages'][0]['id'] ?? '', 'erro' => '']
                    : ['ok' => false, 'erro' => $r['erro'], 'codigo' => $r['codigo']];
}

/**
 * Processa o JSON recebido no webhook da Meta: atualiza a ENTREGA (sent/delivered/read/failed)
 * de cada mensagem enviada pelo CRM. Chamado por /gerencial/whatsWebhook.php
 */
function whatsProcessaWebhook(array $payload)
{
    global $dbGeralNET;
    whatsMigracao();
    $atualizados = 0;
    $ordem = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
    foreach ($payload['entry'] ?? [] as $entry) {
        foreach ($entry['changes'] ?? [] as $ch) {
            // Mensagens RECEBIDAS: abrem a janela de 24h e liberam o que estava aguardando confirmação
            if (!empty($ch['value']['messages'])) {
                $pid = $ch['value']['metadata']['phone_number_id'] ?? '';
                $emp = $pid !== '' ? (ExSqlNET("SELECT idEmpresa FROM config_empresa WHERE WhatsPhoneNumberId=? LIMIT 1", null, [$pid])[0]['idEmpresa'] ?? 0) : 0;
                foreach ($ch['value']['messages'] as $m) {
                    $de = whatsNormalizaNumero($m['from'] ?? '');
                    if (!$emp || $de === '') continue;
                    $dbGeralNET->prepare("INSERT INTO crm_whats_janela (idEmpresa, Numero, UltimaRecebida) VALUES (?,?,NOW())
                                          ON DUPLICATE KEY UPDATE UltimaRecebida=NOW()")->execute([(int)$emp, $de]);
                    $atualizados += crmWhatsEntregaPendentes((int)$emp, $de);
                }
            }
            foreach ($ch['value']['statuses'] ?? [] as $st) {
                $id = $st['id'] ?? ''; $status = $st['status'] ?? '';
                if ($id === '' || !isset($ordem[$status])) continue;
                $quando = !empty($st['timestamp']) ? date('Y-m-d H:i:s', (int)$st['timestamp']) : date('Y-m-d H:i:s');
                $item = ExSqlNET("SELECT id, Entrega FROM crm_lote_itens WHERE MsgId=? LIMIT 1", null, [$id])[0] ?? null;
                if (!$item) continue;
                // não "volta" status (ex.: read chegou antes de delivered)
                if ($status !== 'failed' && ($ordem[$item['Entrega'] ?? ''] ?? 0) >= $ordem[$status]) continue;
                if ($status === 'failed') {
                    $e = $st['errors'][0] ?? [];
                    $msg = whatsTraduzErro((int)($e['code'] ?? 0), $e['error_data']['details'] ?? ($e['title'] ?? 'Falha na entrega'));
                    $novo = whatsErroNumeroInvalido($e['code'] ?? 0) ? 'INVALIDO' : 'FALHA';
                    $dbGeralNET->prepare("UPDATE crm_lote_itens SET Entrega='failed', DataEntrega=?, Status=?, Erro=? WHERE id=?")
                        ->execute([$quando, $novo, mb_substr($msg, 0, 480), $item['id']]);
                    $lote = ExSqlNET("SELECT idLote FROM crm_lote_itens WHERE id=?", null, [$item['id']])[0]['idLote'] ?? 0;
                    if ($lote) crmAtualizaTotaisLote($lote);
                    crmEstornaMensagem($item['id']);   // não entregue = devolve o crédito
                } else {
                    $dbGeralNET->prepare("UPDATE crm_lote_itens SET Entrega=?, DataEntrega=? WHERE id=?")
                        ->execute([$status, $quando, $item['id']]);
                }
                $atualizados++;
            }
        }
    }
    return $atualizados;
}

//=====================================================================
//  CRÉDITOS DO CRM (WhatsApp) — pré-pago por empresa
//  A Meta cobra a NOSSA conta por mensagem de template; a empresa compra
//  créditos (R$) via PIX Asaas e cada mensagem enviada debita
//  custoMeta × (1 + margem%). Preços ficam na tabela global `config`.
//=====================================================================

/** A conversa com o número está aberta (cliente mandou mensagem nas últimas 24h)? */
function whatsJanelaAberta($idEmpresa, $numero)
{
    whatsMigracao();
    $num = whatsNormalizaNumero($numero);
    if ($num === '') return false;
    return (bool)(ExSqlNET("SELECT 1 FROM crm_whats_janela WHERE idEmpresa=? AND Numero=? AND UltimaRecebida > NOW() - INTERVAL 23 HOUR",
                           null, [(int)$idEmpresa, $num])[0] ?? null);
}

/** Template usado para pedir a confirmação do cliente (abre a conversa). Padrão: convite_atualizacoes */
function whatsTemplateConfirmacao($cfg)
{
    $pref = array_filter([trim($cfg['WhatsTemplateConfirmacao'] ?? ''), 'convite_atualizacoes', 'aviso_atendimento']);
    foreach ($pref as $nome) {
        $t = whatsInfoTemplate($cfg, $nome, 'pt_BR');
        if ($t) return $t;
    }
    return null;
}

/**
 * Texto livre fora da janela de 24h: envia o template de confirmação (com o nome da empresa)
 * e deixa o item AGUARDANDO. Quando o cliente responder, crmWhatsEntregaPendentes() entrega a mensagem.
 */
function crmWhatsPedeConfirmacao($idEmpresa, $cfg, $empresa, $item, $idLote, array $pendente = [])
{
    global $dbGeralNET;
    $tpl = whatsTemplateConfirmacao($cfg);
    if (!$tpl) return ['ok' => false, 'codigo' => 131047,
                       'erro' => 'O cliente não falou com você nas últimas 24h e não há template de confirmação aprovado (ex.: convite_atualizacoes).'];
    $preco = crmPrecoMensagem($tpl['categoria'] ?? 'MARKETING');
    if ($preco > 0 && crmSaldoCreditos($idEmpresa) + 0.0001 < $preco) return ['ok' => false, 'semCredito' => true, 'erro' => 'Créditos insuficientes'];
    $nomeEmp = trim(($cfg['WhatsNomeVerificado'] ?? '') ?: ($empresa['Nome'] ?? '')) ?: 'nossa empresa';
    $nomeEmp = trim($empresa['Nome'] ?? '') ?: $nomeEmp;
    $params = (int)($tpl['qtdParams'] ?? 0) > 0 ? [$nomeEmp] : [];
    $r = whatsEnviaTemplate($cfg, $item['Destino'], $tpl['nome'], $tpl['idioma'] ?: 'pt_BR', $params);
    if (!$r['ok']) return $r;
    $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status='AGUARDANDO', Erro=?, DataEnvio=?, MsgId=?, Entrega='sent', Pendente=? WHERE id=?")
        ->execute(['Aguardando o cliente responder a confirmação — a mensagem será entregue automaticamente',
                   date('Y-m-d H:i:s'), $r['msgId'], $pendente ? json_encode($pendente, JSON_UNESCAPED_UNICODE) : null, (int)$item['id']]);
    crmDebitaMensagem($idEmpresa, $idLote, $item['id'], $preco);
    return ['ok' => true, 'aguardando' => true];
}

/** O cliente respondeu: entrega as mensagens (e PDFs) que estavam AGUARDANDO para esse número */
function crmWhatsEntregaPendentes($idEmpresa, $numero)
{
    global $dbGeralNET;
    $itens = ExSqlNET("SELECT i.*, l.Mensagem FROM crm_lote_itens i JOIN crm_lotes l ON l.id = i.idLote
                       WHERE i.idEmpresa=? AND i.Destino=? AND i.Status='AGUARDANDO' AND i.DataEnvio > NOW() - INTERVAL 30 DAY
                       ORDER BY i.id", null, [(int)$idEmpresa, $numero]);
    if (!$itens) return 0;
    $cfg = configEmpresa($idEmpresa);
    $empresa = ExSqlNET("SELECT id, Nome, Email, Telefone FROM empresa WHERE id=?", null, [(int)$idEmpresa])[0] ?? ['Nome' => 'AutoDoc'];
    $clientes = crmDadosClientes($idEmpresa, array_map(fn($i) => (int)$i['idForcli'], $itens));
    $n = 0;
    foreach ($itens as $it) {
        // trava o item (evita envio duplicado se a Meta reenviar o webhook)
        $tr = $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status='ENVIANDO' WHERE id=? AND Status='AGUARDANDO'");
        $tr->execute([(int)$it['id']]);
        if ($tr->rowCount() !== 1) continue;
        $cli = $clientes[(int)$it['idForcli']] ?? ['Nome' => $it['NomeCliente']];
        $r = whatsEnviaTexto($cfg, $numero, crmAplicaVariaveis($it['Mensagem'], $cli, $empresa));
        if ($r['ok']) {
            $erro = null;
            $pend = json_decode($it['Pendente'] ?? '', true) ?: [];
            if (!empty($pend['pdf']) && is_file($pend['pdf'])) {
                $d = whatsEnviaDocumento($cfg, $numero, file_get_contents($pend['pdf']), $pend['nomePdf'] ?? 'Pedido.pdf');
                if (!$d['ok']) $erro = mb_substr('PDF não enviado: ' . $d['erro'], 0, 480);
                @unlink($pend['pdf']);
            }
            $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status='ENVIADO', Erro=?, DataEnvio=?, MsgId=?, Entrega='sent', Pendente=NULL WHERE id=?")
                ->execute([$erro, date('Y-m-d H:i:s'), $r['msgId'], (int)$it['id']]);
        } else {
            $dbGeralNET->prepare("UPDATE crm_lote_itens SET Status='FALHA', Erro=?, DataEnvio=? WHERE id=?")
                ->execute([mb_substr($r['erro'], 0, 480), date('Y-m-d H:i:s'), (int)$it['id']]);
        }
        crmAtualizaTotaisLote($it['idLote']);
        $n++;
    }
    return $n;
}

/** Tabelas/colunas dos créditos (idempotente) */
function crmCreditosMigracao()
{
    static $feito = false;
    if ($feito) return;
    global $dbGeralNET;
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS crm_creditos_mov (
        id INT AUTO_INCREMENT PRIMARY KEY,
        idEmpresa INT NOT NULL,
        idUser INT NULL,
        Tipo VARCHAR(12) NOT NULL,                 -- RECARGA | CONSUMO | ESTORNO | AJUSTE
        Status VARCHAR(12) NOT NULL DEFAULT 'OK',  -- OK | PENDENTE | CANCELADO
        Valor DECIMAL(12,4) NOT NULL,              -- + entra / - sai (R$)
        Qtd INT NULL,                              -- nº de mensagens (consumo)
        idLote INT NULL,
        idLoteItem INT NULL,
        CobrancaId VARCHAR(60) NULL,               -- id da cobrança no Asaas
        PixCopiaCola TEXT NULL,
        Descricao VARCHAR(255) NULL,
        DataCadastro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        DataConfirmacao DATETIME NULL,
        KEY idx_emp (idEmpresa, Status),
        KEY idx_cob (CobrancaId),
        KEY idx_item (idLoteItem)
    ) DEFAULT CHARSET=utf8");
    dbAddColunaSeFaltar('config', 'WhatsCustoMarketing', "decimal(10,4) NOT NULL DEFAULT 0.3500");  // R$ que a Meta cobra (marketing)
    dbAddColunaSeFaltar('config', 'WhatsCustoUtilidade', "decimal(10,4) NOT NULL DEFAULT 0.0500");  // R$ (utilidade/autenticação)
    dbAddColunaSeFaltar('config', 'WhatsMargemCredito', "decimal(6,2) NOT NULL DEFAULT 50.00");    // % de lucro
    dbAddColunaSeFaltar('config', 'CreditoRecargaMinima', "decimal(10,2) NOT NULL DEFAULT 20.00");
    dbAddColunaSeFaltar('crm_lotes', 'WhatsCategoria', "varchar(20) DEFAULT NULL");
    dbAddColunaSeFaltar('crm_lotes', 'PrecoUnit', "decimal(10,4) DEFAULT NULL");
    dbAddColunaSeFaltar('crm_lotes', 'CustoTotal', "decimal(12,4) NOT NULL DEFAULT 0");
    $feito = true;
}

/** Tabela de preços (já com a margem) */
function crmPrecosWhats()
{
    crmCreditosMigracao();
    $c = ExSqlNET("SELECT WhatsCustoMarketing, WhatsCustoUtilidade, WhatsMargemCredito, CreditoRecargaMinima FROM config LIMIT 1")[0] ?? [];
    $m = 1 + ((float)($c['WhatsMargemCredito'] ?? 50)) / 100;
    return [
        // arredonda para cima no centavo: o cliente vê exatamente o que é descontado
        'MARKETING'      => ceil(round((float)($c['WhatsCustoMarketing'] ?? 0.35) * $m * 100, 4)) / 100,
        'UTILITY'        => ceil(round((float)($c['WhatsCustoUtilidade'] ?? 0.05) * $m * 100, 4)) / 100,
        'AUTHENTICATION' => ceil(round((float)($c['WhatsCustoUtilidade'] ?? 0.05) * $m * 100, 4)) / 100,
        'TEXTO'          => 0.0,   // texto livre dentro da janela de 24h: a Meta não cobra
        'margem'         => (float)($c['WhatsMargemCredito'] ?? 50),
        'recargaMinima'  => (float)($c['CreditoRecargaMinima'] ?? 20),
    ];
}

/** Preço por mensagem para uma categoria de template ('' = texto livre) */
function crmPrecoMensagem($categoria)
{
    $p = crmPrecosWhats();
    if ($categoria === '' || $categoria === null) return $p['TEXTO'];
    return $p[strtoupper($categoria)] ?? $p['MARKETING'];
}

/** Saldo disponível da empresa (R$) */
function crmSaldoCreditos($idEmpresa)
{
    crmCreditosMigracao();
    return round((float)(ExSqlNET("SELECT COALESCE(SUM(Valor),0) s FROM crm_creditos_mov WHERE idEmpresa=? AND Status='OK'",
                                 null, [(int)$idEmpresa])[0]['s'] ?? 0), 2);
}

/** Lançamento genérico no extrato de créditos */
function crmLancaCredito($idEmpresa, $tipo, $valor, array $extra = [])
{
    global $dbGeralNET;
    crmCreditosMigracao();
    $dbGeralNET->prepare("INSERT INTO crm_creditos_mov (idEmpresa,idUser,Tipo,Status,Valor,Qtd,idLote,idLoteItem,CobrancaId,PixCopiaCola,Descricao,DataConfirmacao)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")
        ->execute([(int)$idEmpresa, $extra['idUser'] ?? null, $tipo, $extra['status'] ?? 'OK', round($valor, 4),
                   $extra['qtd'] ?? null, $extra['idLote'] ?? null, $extra['idLoteItem'] ?? null, $extra['cobrancaId'] ?? null,
                   $extra['pix'] ?? null, mb_substr($extra['descricao'] ?? '', 0, 250),
                   ($extra['status'] ?? 'OK') === 'OK' ? date('Y-m-d H:i:s') : null]);
    return (int)$dbGeralNET->lastInsertId();
}

/** Debita 1 mensagem enviada (vinculada ao item do lote) */
function crmDebitaMensagem($idEmpresa, $idLote, $idItem, $preco)
{
    global $dbGeralNET;
    if ($preco <= 0) return;
    crmLancaCredito($idEmpresa, 'CONSUMO', -$preco, ['qtd' => 1, 'idLote' => $idLote, 'idLoteItem' => $idItem,
                    'descricao' => 'Mensagem WhatsApp']);
    $dbGeralNET->prepare("UPDATE crm_lotes SET CustoTotal = CustoTotal + ? WHERE id=?")->execute([$preco, (int)$idLote]);
}

/** Estorna o débito de um item que a Meta reportou como FALHA (webhook) */
function crmEstornaMensagem($idItem)
{
    global $dbGeralNET;
    crmCreditosMigracao();
    $deb = ExSqlNET("SELECT * FROM crm_creditos_mov WHERE idLoteItem=? AND Tipo='CONSUMO' AND Status='OK' LIMIT 1", null, [(int)$idItem])[0] ?? null;
    if (!$deb) return;
    if (ExSqlNET("SELECT 1 FROM crm_creditos_mov WHERE idLoteItem=? AND Tipo='ESTORNO' LIMIT 1", null, [(int)$idItem])) return;
    crmLancaCredito($deb['idEmpresa'], 'ESTORNO', -(float)$deb['Valor'], ['qtd' => 1, 'idLote' => $deb['idLote'],
                    'idLoteItem' => $idItem, 'descricao' => 'Estorno: mensagem não entregue']);
    $dbGeralNET->prepare("UPDATE crm_lotes SET CustoTotal = GREATEST(0, CustoTotal - ?) WHERE id=?")->execute([-(float)$deb['Valor'], (int)$deb['idLote']]);
}

/**
 * Gera uma recarga via PIX no Asaas.
 * Retorna ['ok','idMov','cobrancaId','qrCode'(base64),'copiaCola','valor']
 */
function crmGeraRecarga($idEmpresa, $idUser, $valor)
{
    global $dbGeralNET;
    crmCreditosMigracao();
    $precos = crmPrecosWhats();
    $valor = round((float)$valor, 2);
    if ($valor < $precos['recargaMinima']) {
        return ['ok' => false, 'erro' => 'Valor mínimo de recarga: R$ ' . number_format($precos['recargaMinima'], 2, ',', '.')];
    }
    if ($valor > 5000) return ['ok' => false, 'erro' => 'Valor máximo por recarga: R$ 5.000,00'];

    $emp = ExSqlNET("SELECT id, Nome, Documento, Email, id_Asaas FROM empresa WHERE id=?", null, [(int)$idEmpresa])[0] ?? null;
    if (!$emp) return ['ok' => false, 'erro' => 'Empresa não encontrada'];

    $cliAsaas = trim((string)$emp['id_Asaas']);
    $tentativa = 0;
    novoCliente:
    if ($cliAsaas === '') {
        $doc = preg_replace('/\D/', '', (string)$emp['Documento']);
        if (strlen($doc) !== 11 && strlen($doc) !== 14) {
            return ['ok' => false, 'erro' => 'Cadastre o CPF/CNPJ da empresa em "Meu Cadastro" para gerar o PIX.'];
        }
        $c = Asaas_CriaCliente($emp['Nome'], $doc, $emp['Email']);
        $cliAsaas = $c['body']['id'] ?? '';
        if ($cliAsaas === '') return ['ok' => false, 'erro' => 'Asaas: ' . ($c['body']['errors'][0]['description'] ?? 'não foi possível cadastrar o cliente')];
        ExSqlNET("UPDATE empresa SET id_Asaas=? WHERE id=?", null, [$cliAsaas, (int)$idEmpresa]);
    }

    $idMov = crmLancaCredito($idEmpresa, 'RECARGA', $valor, ['idUser' => $idUser, 'status' => 'PENDENTE',
                             'descricao' => 'Recarga de créditos (PIX)']);
    $cob = Asaas_CriaCobranca($cliAsaas, $valor, 'PIX', 'AUTODOC - CREDITOS CRM WHATSAPP', 'crmcred_' . $idMov);
    $cobId = $cob['body']['id'] ?? '';
    /* cliente do Asaas removido/inválido: recria uma vez e tenta de novo */
    $errCob = $cob['body']['errors'][0] ?? [];
    if ($cobId === '' && $tentativa === 0 && (($errCob['code'] ?? '') === 'invalid_customer'
            || stripos($errCob['description'] ?? '', 'removido') !== false || stripos($errCob['description'] ?? '', 'cliente') !== false)) {
        $dbGeralNET->prepare("DELETE FROM crm_creditos_mov WHERE id=? AND Status='PENDENTE' AND CobrancaId IS NULL")->execute([$idMov]);
        $cliAsaas = ''; $tentativa = 1;
        goto novoCliente;
    }
    if ($cobId === '') {
        $dbGeralNET->prepare("UPDATE crm_creditos_mov SET Status='CANCELADO', Descricao=? WHERE id=?")
            ->execute(['Falha ao gerar PIX', $idMov]);
        return ['ok' => false, 'erro' => 'Asaas: ' . ($cob['body']['errors'][0]['description'] ?? ($cob['body']['erro'] ?? 'falha ao gerar a cobrança'))];
    }
    $qr = Asaas_CobrancaQrCode($cobId);
    $dbGeralNET->prepare("UPDATE crm_creditos_mov SET CobrancaId=?, PixCopiaCola=? WHERE id=?")
        ->execute([$cobId, $qr['body']['payload'] ?? null, $idMov]);
    return ['ok' => true, 'idMov' => $idMov, 'cobrancaId' => $cobId, 'valor' => $valor,
            'qrCode' => $qr['body']['encodedImage'] ?? '', 'copiaCola' => $qr['body']['payload'] ?? ''];
}

/**
 * Consulta no Asaas e CONFIRMA a recarga se paga (idempotente).
 * Retorna ['ok','status'=>'PAGO'|'PENDENTE'|'CANCELADO','saldo']
 */
function crmVerificaRecarga($idEmpresa, $idMov)
{
    global $dbGeralNET;
    crmCreditosMigracao();
    $m = ExSqlNET("SELECT * FROM crm_creditos_mov WHERE id=? AND idEmpresa=? AND Tipo='RECARGA'", null, [(int)$idMov, (int)$idEmpresa])[0] ?? null;
    if (!$m) return ['ok' => false, 'erro' => 'Recarga não encontrada'];
    if ($m['Status'] === 'OK')        return ['ok' => true, 'status' => 'PAGO', 'saldo' => crmSaldoCreditos($idEmpresa)];
    if ($m['Status'] === 'CANCELADO') return ['ok' => true, 'status' => 'CANCELADO', 'saldo' => crmSaldoCreditos($idEmpresa)];
    if (empty($m['CobrancaId']))      return ['ok' => true, 'status' => 'PENDENTE', 'saldo' => crmSaldoCreditos($idEmpresa)];

    $r = Asaas_PagamentoStatus($m['CobrancaId']);
    $st = $r['body']['status'] ?? '';
    if (in_array($st, ['RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH'], true)) {
        $upd = $dbGeralNET->prepare("UPDATE crm_creditos_mov SET Status='OK', DataConfirmacao=NOW() WHERE id=? AND Status='PENDENTE'");
        $upd->execute([(int)$idMov]);
        return ['ok' => true, 'status' => 'PAGO', 'saldo' => crmSaldoCreditos($idEmpresa)];
    }
    if (in_array($st, ['REFUNDED', 'DELETED', 'OVERDUE', 'REFUND_REQUESTED', 'CHARGEBACK_REQUESTED'], true) || !empty($r['body']['deleted'])) {
        $dbGeralNET->prepare("UPDATE crm_creditos_mov SET Status='CANCELADO' WHERE id=? AND Status='PENDENTE'")->execute([(int)$idMov]);
        return ['ok' => true, 'status' => 'CANCELADO', 'saldo' => crmSaldoCreditos($idEmpresa)];
    }
    return ['ok' => true, 'status' => 'PENDENTE', 'saldo' => crmSaldoCreditos($idEmpresa)];
}

/** Confere todas as recargas pendentes da empresa (chamado ao abrir o CRM) */
function crmVerificaRecargasPendentes($idEmpresa)
{
    crmCreditosMigracao();
    foreach (ExSqlNET("SELECT id FROM crm_creditos_mov WHERE idEmpresa=? AND Tipo='RECARGA' AND Status='PENDENTE'
                       AND CobrancaId IS NOT NULL AND DataCadastro > DATE_SUB(NOW(), INTERVAL 3 DAY)", null, [(int)$idEmpresa]) as $m) {
        try { crmVerificaRecarga($idEmpresa, $m['id']); } catch (\Throwable $e) {}
    }
}

/** Cancela uma recarga pendente (apaga a cobrança no Asaas) */
function crmCancelaRecarga($idEmpresa, $idMov)
{
    global $dbGeralNET;
    $m = ExSqlNET("SELECT * FROM crm_creditos_mov WHERE id=? AND idEmpresa=? AND Tipo='RECARGA' AND Status='PENDENTE'", null, [(int)$idMov, (int)$idEmpresa])[0] ?? null;
    if (!$m) return ['ok' => false, 'erro' => 'Recarga não está pendente'];
    $v = crmVerificaRecarga($idEmpresa, $idMov);           // pode ter sido paga agora
    if (($v['status'] ?? '') === 'PAGO') return ['ok' => false, 'erro' => 'Esta recarga já foi paga e creditada.'];
    if (!empty($m['CobrancaId'])) Asaas_ExcluirCobranca($m['CobrancaId']);
    $dbGeralNET->prepare("UPDATE crm_creditos_mov SET Status='CANCELADO' WHERE id=? AND Status='PENDENTE'")->execute([(int)$idMov]);
    return ['ok' => true];
}

/** Extrato (últimos lançamentos) — consumos agrupados por lote */
function crmExtratoCreditos($idEmpresa, $limite = 60)
{
    crmCreditosMigracao();
    return ExSqlNET("
        SELECT * FROM (
            SELECT MIN(m.id) id, m.Tipo, m.Status, SUM(m.Valor) Valor, SUM(COALESCE(m.Qtd,0)) Qtd, m.idLote,
                   MAX(m.CobrancaId) CobrancaId, MAX(m.Descricao) Descricao, MIN(m.DataCadastro) DataCadastro,
                   MAX(m.DataConfirmacao) DataConfirmacao, MAX(l.NomeModelo) NomeModelo, MAX(l.WhatsTemplate) WhatsTemplate
            FROM crm_creditos_mov m
            LEFT JOIN crm_lotes l ON l.id = m.idLote
            WHERE m.idEmpresa = ?
            GROUP BY CASE WHEN m.Tipo IN ('CONSUMO','ESTORNO') THEN CONCAT(m.Tipo,'-',m.idLote) ELSE CONCAT('M',m.id) END,
                     m.Tipo, m.Status, m.idLote
        ) x ORDER BY DataCadastro DESC LIMIT " . (int)$limite, null, [(int)$idEmpresa]);
}

//=====================================================================
//  TEMPLATES DA META A PARTIR DOS MODELOS DO CRM
//  Converte {{nome}}, {{placa}}... em {{1}}, {{2}}..., envia para aprovação
//  e acompanha o status POR EMPRESA (cada empresa tem a própria conta Meta).
//=====================================================================
function crmModeloMetaCriaTabela()
{
    static $feito = false;
    if ($feito) return;
    global $dbGeralNET;
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS crm_modelo_meta (
        id INT AUTO_INCREMENT PRIMARY KEY,
        idEmpresa INT NOT NULL,
        idModelo INT NOT NULL,
        NomeTemplate VARCHAR(200) NOT NULL,
        Idioma VARCHAR(20) NOT NULL DEFAULT 'pt_BR',
        Categoria VARCHAR(20) NOT NULL,
        Corpo TEXT,
        Params TEXT,                         -- JSON: ['{{primeiro_nome}}','{{placa}}']
        Status VARCHAR(20) NOT NULL DEFAULT 'PENDING',  -- PENDING | APPROVED | REJECTED | PAUSED | DISABLED
        Motivo VARCHAR(255) NULL,
        TemplateId VARCHAR(60) NULL,
        idUser INT NULL,
        DataEnvio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        DataStatus DATETIME NULL,
        UNIQUE KEY uk_emp_mod (idEmpresa, idModelo)
    ) DEFAULT CHARSET=utf8");
    $feito = true;
}

/** Exemplos usados na aprovação (a Meta exige um exemplo por variável) */
function crmExemploVariavel($var)
{
    $ex = ['{{nome}}' => 'João da Silva', '{{primeiro_nome}}' => 'João', '{{empresa}}' => 'Despachante Modelo',
           '{{placa}}' => 'ABC1D23', '{{valor}}' => '150,00', '{{data}}' => date('d/m/Y'),
           '{{documento}}' => '123.456.789-00', '{{telefone}}' => '(51) 99999-9999', '{{email}}' => 'joao@email.com'];
    return $ex[$var] ?? 'exemplo';
}

/**
 * Converte o texto do modelo do CRM para o formato da Meta.
 * "Olá {{primeiro_nome}}, placa {{placa}}" → corpo "Olá {{1}}, placa {{2}}", params ['{{primeiro_nome}}','{{placa}}']
 * Retorna ['ok','corpo','params','exemplos','erro']
 */
function whatsConverteModelo($texto)
{
    $texto = trim(str_replace("\r\n", "\n", (string)$texto));
    $validas = ['{{nome}}','{{primeiro_nome}}','{{empresa}}','{{placa}}','{{valor}}','{{data}}','{{documento}}','{{telefone}}','{{email}}'];
    $params = []; $erroVar = null;
    $corpo = preg_replace_callback('/\{\{\s*([a-z_]+)\s*\}\}/i', function ($m) use (&$params, $validas, &$erroVar) {
        $v = '{{' . strtolower($m[1]) . '}}';
        if (!in_array($v, $validas, true)) { $erroVar = $v; return $m[0]; }
        $params[] = $v;                       // a Meta numera cada ocorrência em sequência
        return '{{' . count($params) . '}}';
    }, $texto);
    if ($erroVar) return ['ok' => false, 'erro' => "Variável desconhecida: $erroVar"];
    if ($corpo === '') return ['ok' => false, 'erro' => 'O modelo está sem texto.'];
    if (mb_strlen($corpo) > 1024) return ['ok' => false, 'erro' => 'A Meta aceita no máximo 1024 caracteres no corpo do template.'];
    if (preg_match('/^\{\{\d+\}\}/', $corpo) || preg_match('/\{\{\d+\}\}[\s\.\!\?]*$/u', $corpo)) {
        return ['ok' => false, 'erro' => 'A Meta não aceita o texto começando ou terminando com uma variável. Coloque uma palavra antes/depois (ex.: "Olá {{primeiro_nome}}" ... "Obrigado!").'];
    }
    if (preg_match('/\{\{\d+\}\}\s*\{\{\d+\}\}/', $corpo)) {
        return ['ok' => false, 'erro' => 'Duas variáveis seguidas não são aceitas pela Meta. Separe-as com algum texto.'];
    }
    if (preg_match('/\n{3,}/', $corpo)) $corpo = preg_replace('/\n{3,}/', "\n\n", $corpo);
    $semVars = trim(preg_replace('/\{\{\d+\}\}/', '', $corpo));
    if ($params && mb_strlen($semVars) < count($params) * 8) {
        return ['ok' => false, 'erro' => 'Texto curto demais para a quantidade de variáveis. A Meta rejeita modelos com mais variáveis do que texto.'];
    }
    return ['ok' => true, 'corpo' => $corpo, 'params' => $params, 'exemplos' => array_map('crmExemploVariavel', $params), 'erro' => ''];
}

/** Nome técnico do template: minúsculas, sem acento, com _ */
function whatsNomeTemplate($nome)
{
    $n = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string)$nome);
    $n = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $n));
    $n = trim($n, '_');
    return substr($n !== '' ? $n : 'modelo', 0, 60);
}

/** Cria o template na conta da Meta (vai para análise) */
function whatsCriaTemplate($cfg, $nome, $categoria, $idioma, $corpo, array $exemplos)
{
    if (empty($cfg['WhatsBusinessId'])) return ['ok' => false, 'erro' => 'WhatsApp Business Account ID não configurado.'];
    $body = ['type' => 'BODY', 'text' => $corpo];
    if ($exemplos) $body['example'] = ['body_text' => [array_values($exemplos)]];
    $r = whatsApi($cfg, 'POST', $cfg['WhatsBusinessId'] . '/message_templates', [
        'name'       => $nome,
        'language'   => $idioma ?: 'pt_BR',
        'category'   => strtoupper($categoria),
        'components' => [$body],
    ]);
    if (!$r['ok']) return ['ok' => false, 'erro' => $r['erro'], 'codigo' => $r['codigo']];
    return ['ok' => true, 'id' => $r['dados']['id'] ?? '', 'status' => $r['dados']['status'] ?? 'PENDING',
            'categoria' => $r['dados']['category'] ?? strtoupper($categoria)];
}

/** Status de TODOS os templates da conta: ['nome|idioma' => ['status','motivo','categoria','id']] */
function whatsStatusTemplates($cfg)
{
    if (empty($cfg['WhatsBusinessId'])) return ['ok' => false, 'erro' => 'WhatsApp Business Account ID não configurado.'];
    $mapa = []; $after = null; $voltas = 0;
    do {
        $q = ['fields' => 'id,name,language,status,category,rejected_reason', 'limit' => 100];
        if ($after) $q['after'] = $after;
        $r = whatsApi($cfg, 'GET', $cfg['WhatsBusinessId'] . '/message_templates', null, $q);
        if (!$r['ok']) return $r;
        foreach ($r['dados']['data'] ?? [] as $t) {
            $mapa[$t['name'] . '|' . ($t['language'] ?? '')] = ['status' => $t['status'] ?? '', 'motivo' => $t['rejected_reason'] ?? '',
                                                                 'categoria' => $t['category'] ?? '', 'id' => $t['id'] ?? ''];
        }
        $after = $r['dados']['paging']['cursors']['after'] ?? null;
        $temMais = !empty($r['dados']['paging']['next']);
    } while ($temMais && $after && ++$voltas < 10);
    return ['ok' => true, 'templates' => $mapa];
}

/** Motivos de rejeição em português */
function whatsMotivoRejeicao($m)
{
    $t = ['ABUSIVE_CONTENT' => 'Conteúdo considerado abusivo', 'INCORRECT_CATEGORY' => 'Categoria incorreta (ex.: texto promocional marcado como Utilidade)',
          'INVALID_FORMAT' => 'Formato inválido (variáveis, emojis ou formatação)', 'SCAM' => 'Considerado golpe/enganoso',
          'PROMOTIONAL' => 'Conteúdo promocional em categoria não-marketing', 'TAG_CONTENT_MISMATCH' => 'Conteúdo não corresponde à categoria',
          'NONE' => '', '' => ''];
    return $t[$m] ?? $m;
}

/** Envia um modelo do CRM para aprovação da Meta (por empresa) */
function crmEnviaModeloMeta($idEmpresa, $idUser, $idModelo, $categoria)
{
    global $dbGeralNET;
    whatsMigracao(); crmModeloMetaCriaTabela();
    $cfg = configEmpresa($idEmpresa);
    if (!whatsEmpresaConfigurado($cfg)) return ['ok' => false, 'naoConfigurado' => 'whatsapp', 'erro' => 'Configure o WhatsApp antes.'];
    if (!in_array(strtoupper($categoria), ['UTILITY', 'MARKETING'], true)) return ['ok' => false, 'erro' => 'Escolha a categoria.'];
    $mod = ExSqlNET("SELECT * FROM crm_modelos WHERE id=? AND Inativo=0 AND (idEmpresa=? OR ModeloSistema=1 OR Publico=1)", null, [(int)$idModelo, (int)$idEmpresa])[0] ?? null;
    if (!$mod) return ['ok' => false, 'erro' => 'Modelo não encontrado.'];
    $conv = whatsConverteModelo($mod['Mensagem']);
    if (!$conv['ok']) return $conv;

    $atual = ExSqlNET("SELECT * FROM crm_modelo_meta WHERE idEmpresa=? AND idModelo=?", null, [(int)$idEmpresa, (int)$idModelo])[0] ?? null;
    if ($atual && in_array($atual['Status'], ['PENDING', 'APPROVED'], true) && $atual['Corpo'] === $conv['corpo']) {
        return ['ok' => false, 'erro' => $atual['Status'] === 'APPROVED' ? 'Este modelo já está aprovado pela Meta.' : 'Este modelo já está em análise pela Meta.'];
    }
    // a Meta não deixa reaproveitar o nome por ~30 dias após excluir; texto novo = nome novo
    $nome = whatsNomeTemplate($mod['Nome']) . ($atual ? '_v' . date('ymdHi') : '');
    $r = whatsCriaTemplate($cfg, $nome, $categoria, 'pt_BR', $conv['corpo'], $conv['exemplos']);
    if (!$r['ok'] && stripos($r['erro'], 'already') !== false) {
        $nome = whatsNomeTemplate($mod['Nome']) . '_' . date('ymdHi');
        $r = whatsCriaTemplate($cfg, $nome, $categoria, 'pt_BR', $conv['corpo'], $conv['exemplos']);
    }
    if (!$r['ok']) return ['ok' => false, 'erro' => 'A Meta recusou o envio: ' . $r['erro']];

    $dbGeralNET->prepare("INSERT INTO crm_modelo_meta (idEmpresa,idModelo,NomeTemplate,Idioma,Categoria,Corpo,Params,Status,Motivo,TemplateId,idUser,DataEnvio,DataStatus)
                          VALUES (?,?,?,?,?,?,?,?,NULL,?,?,NOW(),NOW())
                          ON DUPLICATE KEY UPDATE NomeTemplate=VALUES(NomeTemplate), Idioma=VALUES(Idioma), Categoria=VALUES(Categoria), Corpo=VALUES(Corpo),
                          Params=VALUES(Params), Status=VALUES(Status), Motivo=NULL, TemplateId=VALUES(TemplateId), idUser=VALUES(idUser), DataEnvio=NOW(), DataStatus=NOW()")
        ->execute([(int)$idEmpresa, (int)$idModelo, $nome, 'pt_BR', $r['categoria'], $conv['corpo'],
                   json_encode($conv['params'], JSON_UNESCAPED_UNICODE), $r['status'], $r['id'], (int)$idUser]);
    return ['ok' => true, 'status' => $r['status'], 'nome' => $nome, 'corpo' => $conv['corpo']];
}

/** Atualiza na Meta o status dos templates enviados pela empresa */
function crmAtualizaStatusModelosMeta($idEmpresa)
{
    global $dbGeralNET;
    crmModeloMetaCriaTabela();
    $cfg = configEmpresa($idEmpresa);
    if (!whatsEmpresaConfigurado($cfg)) return ['ok' => false, 'erro' => 'WhatsApp não configurado'];
    $lista = ExSqlNET("SELECT * FROM crm_modelo_meta WHERE idEmpresa=?", null, [(int)$idEmpresa]);
    if (!$lista) return ['ok' => true, 'alterados' => 0];
    $st = whatsStatusTemplates($cfg);
    if (!$st['ok']) return $st;
    $alt = 0;
    foreach ($lista as $l) {
        $t = $st['templates'][$l['NomeTemplate'] . '|' . $l['Idioma']] ?? null;
        $novo = $t ? $t['status'] : 'DELETED';
        $mot  = $t ? whatsMotivoRejeicao($t['motivo']) : 'Template não encontrado na conta da Meta';
        if ($novo !== $l['Status'] || ($t && $t['categoria'] && $t['categoria'] !== $l['Categoria'])) {
            $dbGeralNET->prepare("UPDATE crm_modelo_meta SET Status=?, Motivo=?, Categoria=COALESCE(?,Categoria), DataStatus=NOW() WHERE id=?")
                ->execute([$novo, $mot ?: null, $t['categoria'] ?? null, $l['id']]);
            $alt++;
        }
    }
    return ['ok' => true, 'alterados' => $alt];
}

/** Templates enviados pela empresa, indexados por idModelo */
function crmModelosMetaEmpresa($idEmpresa)
{
    crmModeloMetaCriaTabela();
    $r = [];
    foreach (ExSqlNET("SELECT * FROM crm_modelo_meta WHERE idEmpresa=?", null, [(int)$idEmpresa]) as $l) $r[(int)$l['idModelo']] = $l;
    return $r;
}

//=====================================================================
//  VENDEDORES / METAS / COMISSÃO
//  Regras (combinadas com o cliente):
//   - comissão sobre o VALOR TOTAL do pedido (soma dos itens);
//   - entram os pedidos cujos status estão marcados na configuração da
//     empresa (padrão: Em Aberto, Pago, Débito e Débito Pago — orçamento não);
//   - pedido excluído/cancelado sai sozinho: o cálculo é feito na hora;
//   - meta mensal por vendedor; ao atingir a meta pode valer outro %.
//=====================================================================
const COMISSAO_STATUS_NOMES = [0 => 'Em Aberto', 1 => 'Pago', 2 => 'Orçamento', 3 => 'Débito', 4 => 'Débito Pago'];

/* ================= PREFERÊNCIAS POR USUÁRIO ================= */
function userPrefTabela()
{
    static $ok = false; if ($ok) return; $ok = true;
    global $dbGeralNET;
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS user_pref (
        idUser INT NOT NULL, Chave VARCHAR(60) NOT NULL, Valor TEXT NULL, DataAlt DATETIME NULL,
        PRIMARY KEY (idUser, Chave)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
}
function userPref($idUser, $chave, $padrao = null)
{
    userPrefTabela();
    $r = ExSqlNET("SELECT Valor FROM user_pref WHERE idUser=? AND Chave=?", null, [(int)$idUser, $chave]);
    return $r ? $r[0]['Valor'] : $padrao;
}
function salvaUserPref($idUser, $chave, $valor)
{
    userPrefTabela();
    global $dbGeralNET;
    if ($valor === null) {
        $dbGeralNET->prepare("DELETE FROM user_pref WHERE idUser=? AND Chave=?")->execute([(int)$idUser, $chave]);
        return true;
    }
    return $dbGeralNET->prepare("INSERT INTO user_pref (idUser, Chave, Valor, DataAlt) VALUES (?,?,?,NOW())
        ON DUPLICATE KEY UPDATE Valor=VALUES(Valor), DataAlt=NOW()")->execute([(int)$idUser, $chave, (string)$valor]);
}

function comissaoMigracao()
{
    static $feito = false;
    if ($feito) return;
    global $dbGeralNET;
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS vendedor (
        id INT AUTO_INCREMENT PRIMARY KEY,
        idEmpresa INT NOT NULL,
        Nome VARCHAR(150) NOT NULL,
        Documento VARCHAR(20) NULL,
        Telefone VARCHAR(30) NULL,
        Email VARCHAR(150) NULL,
        PercComissao DECIMAL(6,2) NOT NULL DEFAULT 0,
        MetaMensal DECIMAL(12,2) NOT NULL DEFAULT 0,
        PercComissaoMeta DECIMAL(6,2) NULL,
        idUser INT NULL,
        Obs VARCHAR(500) NULL,
        Inativo TINYINT NOT NULL DEFAULT 0,
        DataCadastro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_emp (idEmpresa, Inativo)
    ) DEFAULT CHARSET=utf8");
    $dbGeralNET->exec("CREATE TABLE IF NOT EXISTS vendedor_meta (
        id INT AUTO_INCREMENT PRIMARY KEY,
        idEmpresa INT NOT NULL,
        idVendedor INT NOT NULL,
        Ano SMALLINT NOT NULL,
        Mes TINYINT NOT NULL,
        ValorMeta DECIMAL(12,2) NOT NULL DEFAULT 0,
        PercComissao DECIMAL(6,2) NULL,
        PercComissaoMeta DECIMAL(6,2) NULL,
        UNIQUE KEY uk_vend_mes (idVendedor, Ano, Mes),
        KEY idx_emp (idEmpresa, Ano, Mes)
    ) DEFAULT CHARSET=utf8");
    dbAddColunaSeFaltar('movimento', 'idVendedor', "INT NULL DEFAULT NULL");
    // valor de comissão informado manualmente no pedido (NULL = calcula pelo % do vendedor)
    dbAddColunaSeFaltar('movimento', 'ComissaoValor', "DECIMAL(12,2) NULL DEFAULT NULL");
    // quando a comissão manual foi informada em %, guarda o % (o valor em R$ fica em ComissaoValor)
    dbAddColunaSeFaltar('movimento', 'ComissaoPerc', "DECIMAL(6,2) NULL DEFAULT NULL");
    // tipo de despesa usado para lançar a comissão como saída no boletim de caixa (NULL = não lança)
    dbAddColunaSeFaltar('vendedor', 'idTipoDespesa', "INT NULL DEFAULT NULL");
    try { $dbGeralNET->exec("CREATE INDEX idx_mov_vendedor ON movimento (idEmpresa, idVendedor)"); } catch (\Throwable $e) {}
    configEmpresaCriaTabela();
    dbAddColunaSeFaltar('config_empresa', 'ComissaoStatus', "VARCHAR(30) NOT NULL DEFAULT '0,1,3,4'");
    dbAddColunaSeFaltar('config_empresa', 'ComissaoDataBase', "VARCHAR(10) NOT NULL DEFAULT 'Data'");
    $feito = true;
}

/** Configuração de comissão: ['status'=>[0,1,3,4], 'dataBase'=>'Data'|'DataPgto'] */
function comissaoConfig($idEmpresa)
{
    comissaoMigracao();
    $r = ExSqlNET("SELECT ComissaoStatus, ComissaoDataBase FROM config_empresa WHERE idEmpresa=?", null, [(int)$idEmpresa])[0] ?? null;
    if (!$r) return ['status' => [0, 1, 3, 4], 'dataBase' => 'Data'];
    $st = trim((string)$r['ComissaoStatus']);
    $lista = $st === '' ? [] : array_values(array_filter(array_map('intval', explode(',', $st)), fn($v) => isset(COMISSAO_STATUS_NOMES[$v])));
    return ['status' => $lista, 'dataBase' => ($r['ComissaoDataBase'] === 'DataPgto' ? 'DataPgto' : 'Data')];
}

function comissaoSalvaConfig($idEmpresa, array $status, $dataBase)
{
    global $dbGeralNET;
    comissaoMigracao();
    $status = array_values(array_unique(array_filter(array_map('intval', $status), fn($v) => isset(COMISSAO_STATUS_NOMES[$v]))));
    sort($status);
    $dataBase = $dataBase === 'DataPgto' ? 'DataPgto' : 'Data';
    $dbGeralNET->prepare("INSERT INTO config_empresa (idEmpresa, ComissaoStatus, ComissaoDataBase) VALUES (?,?,?)
                          ON DUPLICATE KEY UPDATE ComissaoStatus=VALUES(ComissaoStatus), ComissaoDataBase=VALUES(ComissaoDataBase)")
        ->execute([(int)$idEmpresa, implode(',', $status), $dataBase]);
}

function vendedoresLista($idEmpresa, $somenteAtivos = true)
{
    comissaoMigracao();
    return ExSqlNET("SELECT v.*, u.Nome AS UsuarioNome, td.Descricao AS TipoDespesaNome FROM vendedor v LEFT JOIN user u ON u.id = v.idUser LEFT JOIN tipodespesa td ON td.id = v.idTipoDespesa AND td.idEmpresa = v.idEmpresa
                     WHERE v.idEmpresa=? " . ($somenteAtivos ? "AND v.Inativo=0" : "") . " ORDER BY v.Inativo, v.Nome", null, [(int)$idEmpresa]);
}

/** Vendedor vinculado ao usuário logado (pré-preenche o pedido) */
function vendedorDoUsuario($idEmpresa, $idUser)
{
    comissaoMigracao();
    return ExSqlNET("SELECT id, Nome FROM vendedor WHERE idEmpresa=? AND idUser=? AND Inativo=0 LIMIT 1", null, [(int)$idEmpresa, (int)$idUser])[0] ?? null;
}

/** Converte "1.234,56" / "1234.56" / "12,5" em float (null se vazio) */
function comissaoNum($v)
{
    $v = trim((string)$v);
    if ($v === '') return null;
    if (strpos($v, ',') !== false) $v = str_replace(',', '.', str_replace('.', '', $v));
    return (float)$v;
}

function vendedorSalva($idEmpresa, array $d)
{
    global $dbGeralNET;
    comissaoMigracao();
    $nome = trim($d['Nome'] ?? '');
    if ($nome === '') return ['ok' => false, 'erro' => 'Informe o nome do vendedor.'];
    $perc = comissaoNum($d['PercComissao'] ?? '') ?? 0;
    $percMeta = comissaoNum($d['PercComissaoMeta'] ?? '');
    if ($perc < 0 || $perc > 100 || ($percMeta !== null && ($percMeta < 0 || $percMeta > 100))) return ['ok' => false, 'erro' => 'O percentual de comissão deve ficar entre 0 e 100.'];
    $meta = comissaoNum($d['MetaMensal'] ?? '') ?? 0;
    if ($meta < 0) return ['ok' => false, 'erro' => 'Meta inválida.'];
    $idUser = (int)($d['idUser'] ?? 0) ?: null;
    if ($idUser) {
        $dono = ExSqlNET("SELECT id FROM vendedor WHERE idEmpresa=? AND idUser=? AND id<>? AND Inativo=0", null, [(int)$idEmpresa, $idUser, (int)($d['id'] ?? 0)]);
        if ($dono) return ['ok' => false, 'erro' => 'Este usuário já está vinculado a outro vendedor.'];
    }
    $idTipoDesp = (int)($d['idTipoDespesa'] ?? 0) ?: null;
    if ($idTipoDesp && !ExSqlNET("SELECT id FROM tipodespesa WHERE id=? AND idEmpresa=?", null, [$idTipoDesp, (int)$idEmpresa])) $idTipoDesp = null;
    $campos = [$nome, trim($d['Documento'] ?? '') ?: null, trim($d['Telefone'] ?? '') ?: null, trim($d['Email'] ?? '') ?: null,
               $perc, $meta, $percMeta, $idUser, trim($d['Obs'] ?? '') ?: null, !empty($d['Inativo']) ? 1 : 0, $idTipoDesp];
    if (!empty($d['id'])) {
        $dbGeralNET->prepare("UPDATE vendedor SET Nome=?, Documento=?, Telefone=?, Email=?, PercComissao=?, MetaMensal=?, PercComissaoMeta=?, idUser=?, Obs=?, Inativo=?, idTipoDespesa=?
                              WHERE id=? AND idEmpresa=?")->execute(array_merge($campos, [(int)$d['id'], (int)$idEmpresa]));
        return ['ok' => true, 'id' => (int)$d['id']];
    }
    $dbGeralNET->prepare("INSERT INTO vendedor (Nome, Documento, Telefone, Email, PercComissao, MetaMensal, PercComissaoMeta, idUser, Obs, Inativo, idTipoDespesa, idEmpresa)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?)")->execute(array_merge($campos, [(int)$idEmpresa]));
    return ['ok' => true, 'id' => (int)$dbGeralNET->lastInsertId()];
}

/** Exclui vendedor; se tiver pedidos, apenas inativa (mantém histórico) */
function vendedorExclui($idEmpresa, $id)
{
    global $dbGeralNET;
    comissaoMigracao();
    $usado = (int)(ExSqlNET("SELECT COUNT(*) n FROM movimento WHERE idEmpresa=? AND idVendedor=?", null, [(int)$idEmpresa, (int)$id])[0]['n'] ?? 0);
    if ($usado > 0) {
        $dbGeralNET->prepare("UPDATE vendedor SET Inativo=1 WHERE id=? AND idEmpresa=?")->execute([(int)$id, (int)$idEmpresa]);
        return ['ok' => true, 'inativado' => true, 'msg' => "O vendedor possui $usado pedido(s) e foi inativado para manter o histórico."];
    }
    $dbGeralNET->prepare("DELETE FROM vendedor_meta WHERE idVendedor=? AND idEmpresa=?")->execute([(int)$id, (int)$idEmpresa]);
    $dbGeralNET->prepare("DELETE FROM vendedor WHERE id=? AND idEmpresa=?")->execute([(int)$id, (int)$idEmpresa]);
    return ['ok' => true, 'inativado' => false, 'msg' => 'Vendedor excluído.'];
}

/** Metas do mês: $linhas = [idVendedor => ['ValorMeta','PercComissao','PercComissaoMeta']] */
function vendedorSalvaMetas($idEmpresa, $ano, $mes, array $linhas)
{
    global $dbGeralNET;
    comissaoMigracao();
    $validos = array_map('intval', array_column(vendedoresLista($idEmpresa, false), 'id'));
    $st = $dbGeralNET->prepare("INSERT INTO vendedor_meta (idEmpresa,idVendedor,Ano,Mes,ValorMeta,PercComissao,PercComissaoMeta) VALUES (?,?,?,?,?,?,?)
                                ON DUPLICATE KEY UPDATE ValorMeta=VALUES(ValorMeta), PercComissao=VALUES(PercComissao), PercComissaoMeta=VALUES(PercComissaoMeta)");
    foreach ($linhas as $idV => $l) {
        if (!in_array((int)$idV, $validos, true)) continue;
        $st->execute([(int)$idEmpresa, (int)$idV, (int)$ano, (int)$mes, comissaoNum($l['ValorMeta'] ?? '') ?? 0,
                      comissaoNum($l['PercComissao'] ?? ''), comissaoNum($l['PercComissaoMeta'] ?? '')]);
    }
    return ['ok' => true];
}

/** WHERE dos pedidos que entram na comissão (alias m = movimento) */
function comissaoWherePedidos($idEmpresa, $dataIni, $dataFim, &$params)
{
    $cfg = comissaoConfig($idEmpresa);
    $status = $cfg['status'] ?: [-99];
    $campoData = $cfg['dataBase'] === 'DataPgto' ? 'm.DataPgto' : 'm.Data';
    $params = array_merge([(int)$idEmpresa], $status, [$dataIni, $dataFim]);
    return "m.idEmpresa = ? AND m.Status IN (" . implode(',', array_fill(0, count($status), '?')) . ") AND DATE($campoData) BETWEEN ? AND ?";
}

/** Resumo do mês: uma linha por vendedor com total, meta, % atingido, % aplicado e comissão */
function comissaoResumoMes($idEmpresa, $ano, $mes, $idVendedor = 0)
{
    comissaoMigracao();
    $ini = sprintf('%04d-%02d-01', $ano, $mes);
    $fim = date('Y-m-t', strtotime($ini));
    $where = comissaoWherePedidos($idEmpresa, $ini, $fim, $p);
    $vendas = [];
    foreach (ExSqlNET("SELECT x.idVendedor, COUNT(*) pedidos, SUM(x.tot) total,
                              SUM(CASE WHEN x.ComissaoValor IS NULL THEN x.tot ELSE 0 END) totalAuto,
                              SUM(COALESCE(x.ComissaoValor,0)) comManual, SUM(x.ComissaoValor IS NOT NULL) qtdManual
                       FROM (SELECT m.idVendedor, m.ComissaoValor,
                                    COALESCE((SELECT SUM(mi.TotalItem) FROM movimentoitem mi WHERE mi.ControleMovimento = m.id),0) tot
                             FROM movimento m WHERE $where AND m.idVendedor IS NOT NULL) x
                       GROUP BY x.idVendedor", null, $p) as $v) {
        $vendas[(int)$v['idVendedor']] = $v;
    }
    $metas = [];
    foreach (ExSqlNET("SELECT * FROM vendedor_meta WHERE idEmpresa=? AND Ano=? AND Mes=?", null, [(int)$idEmpresa, (int)$ano, (int)$mes]) as $m) $metas[(int)$m['idVendedor']] = $m;

    $linhas = [];
    foreach (vendedoresLista($idEmpresa, false) as $v) {
        $id = (int)$v['id'];
        if ($idVendedor && $id !== (int)$idVendedor) continue;
        if ($v['Inativo'] && empty($vendas[$id])) continue;
        $mm = $metas[$id] ?? null;
        $meta     = $mm ? (float)$mm['ValorMeta'] : (float)$v['MetaMensal'];
        $percBase = ($mm && $mm['PercComissao'] !== null) ? (float)$mm['PercComissao'] : (float)$v['PercComissao'];
        $percMeta = ($mm && $mm['PercComissaoMeta'] !== null) ? (float)$mm['PercComissaoMeta'] : ($v['PercComissaoMeta'] !== null ? (float)$v['PercComissaoMeta'] : null);
        $total    = (float)($vendas[$id]['total'] ?? 0);
        $bateu    = $meta > 0 && $total >= $meta;
        $percApl  = ($bateu && $percMeta !== null) ? $percMeta : $percBase;
        $linhas[] = [
            'id' => $id, 'Nome' => $v['Nome'], 'Inativo' => (int)$v['Inativo'],
            'pedidos' => (int)($vendas[$id]['pedidos'] ?? 0), 'total' => $total,
            'meta' => $meta, 'percMeta' => $meta > 0 ? $total / $meta * 100 : null, 'falta' => max(0, $meta - $total),
            'bateuMeta' => $bateu, 'percBase' => $percBase, 'percAcimaMeta' => $percMeta, 'percAplicado' => $percApl,
            // pedidos com comissão manual entram com o valor informado; os demais pelo % aplicado
            'comissao' => round((float)($vendas[$id]['totalAuto'] ?? 0) * $percApl / 100 + (float)($vendas[$id]['comManual'] ?? 0), 2),
            'qtdManual' => (int)($vendas[$id]['qtdManual'] ?? 0), 'metaPersonalizada' => (bool)$mm,
        ];
    }
    usort($linhas, fn($a, $b) => $b['total'] <=> $a['total']);
    $sem = ExSqlNET("SELECT COUNT(*) pedidos, SUM(COALESCE((SELECT SUM(mi.TotalItem) FROM movimentoitem mi WHERE mi.ControleMovimento = m.id),0)) total
                     FROM movimento m WHERE $where AND m.idVendedor IS NULL", null, $p)[0] ?? [];
    return ['linhas' => $linhas, 'semVendedor' => ['pedidos' => (int)($sem['pedidos'] ?? 0), 'total' => (float)($sem['total'] ?? 0)],
            'inicio' => $ini, 'fim' => $fim];
}

/** Pedidos que compõem a comissão de um vendedor no mês */
function comissaoPedidosVendedor($idEmpresa, $ano, $mes, $idVendedor)
{
    comissaoMigracao();
    $ini = sprintf('%04d-%02d-01', $ano, $mes);
    $fim = date('Y-m-t', strtotime($ini));
    $where = comissaoWherePedidos($idEmpresa, $ini, $fim, $p);
    $p[] = (int)$idVendedor;
    return ExSqlNET("SELECT m.id, m.Data, m.DataPgto, m.Status, m.PlacaVeiculo, m.ComissaoValor, f.Nome AS Cliente,
                            COALESCE((SELECT SUM(mi.TotalItem) FROM movimentoitem mi WHERE mi.ControleMovimento = m.id),0) AS Total
                     FROM movimento m LEFT JOIN forcli f ON f.id = m.Forcli
                     WHERE $where AND m.idVendedor = ? ORDER BY m.Data DESC, m.id DESC", null, $p);
}

/**
 * Lança a comissão do pedido como SAÍDA no boletim de caixa (movimentocc), vinculada ao pedido (ControleOrigem).
 * Só lança se o vendedor do pedido tiver tipo de despesa configurado e o status do pedido entrar na comissão.
 * Chamar DEPOIS de MovimentoCC(...,"EXCLUIR") na alteração — o EXCLUIR já remove o lançamento anterior.
 * Retorna "" em caso de sucesso/nada a fazer, ou a mensagem de erro.
 */
function comissaoLancaCaixa($idEmpresa, $idPedido, $idUser, $valorCampo = null)
{
    comissaoMigracao();
    $ped = ExSqlNET("SELECT m.id, m.Data, m.DataPgto, m.Status, m.idVendedor, m.ComissaoValor, v.Nome AS Vendedor, v.idTipoDespesa,
                            COALESCE((SELECT SUM(mi.TotalItem) FROM movimentoitem mi WHERE mi.ControleMovimento = m.id),0) AS Total
                     FROM movimento m JOIN vendedor v ON v.id = m.idVendedor AND v.idEmpresa = m.idEmpresa
                     WHERE m.id = ? AND m.idEmpresa = ?", null, [(int)$idPedido, (int)$idEmpresa])[0] ?? null;
    if (!$ped || empty($ped['idTipoDespesa'])) return "";
    $cfg = comissaoConfig($idEmpresa);
    if (!in_array((int)$ped['Status'], array_map('intval', $cfg['status']), true)) return "";

    if ($valorCampo !== null) {
        $valor = (float)$valorCampo;          // valor do campo Comissão da tela (vazio/zero = não lança)
    } elseif ($ped['ComissaoValor'] !== null) {
        $valor = (float)$ped['ComissaoValor'];
    } else {
        // % do mês do pedido (considera a meta já atingida até este pedido)
        $dataRef = ($cfg['dataBase'] === 'DataPgto' && !empty($ped['DataPgto'])) ? $ped['DataPgto'] : $ped['Data'];
        $res = comissaoResumoMes($idEmpresa, (int)date('Y', strtotime($dataRef)), (int)date('n', strtotime($dataRef)), (int)$ped['idVendedor']);
        $perc = (float)($res['linhas'][0]['percAplicado'] ?? 0);
        $valor = (float)$ped['Total'] * $perc / 100;
    }
    $valor = round($valor, 2);
    if ($valor <= 0) return "";

    $data = date('Y-m-d', strtotime($ped['Data'])) . ' ' . date('H:i:s');
    $r = MovimentoCC([
        'idEmpresa' => (int)$idEmpresa, 'TipoDespesa' => (int)$ped['idTipoDespesa'],
        'Descricao' => 'COMISSÃO ' . mb_strtoupper($ped['Vendedor'], 'UTF-8') . ' - PEDIDO ' . $ped['id'],
        'Valor' => $valor, 'Data' => $data, 'idForcli' => 0, 'idServProd' => 0,
        'DataPgto' => $data, 'ValorPgto' => $valor, 'UserAlt' => (int)$idUser, 'TipoMov' => 'SAIDA',
        'CaixaGeral' => 0, 'ControleOrigem' => (int)$ped['id'], 'idUser' => (int)$idUser,
    ], "CADASTRAR");
    return $r === "" ? "" : ($r instanceof Throwable ? $r->getMessage() : (string)$r);
}

/**
 * Comissão por período livre (data inicial/final).
 * O % aplicado a cada pedido é o do mês do pedido (meta batida no mês inteiro ou não).
 * Retorna ['linhas' => [...mesmo formato do resumo mensal], 'pedidos' => [... com Comissao e PercAplicado],
 *          'semVendedor' => [...], 'inicio', 'fim']
 */
function comissaoPeriodo($idEmpresa, $ini, $fim, $idVendedor = 0)
{
    comissaoMigracao();
    if ($fim < $ini) { $t = $ini; $ini = $fim; $fim = $t; }
    $cfg = comissaoConfig($idEmpresa);
    $campoData = $cfg['dataBase'] === 'DataPgto' ? 'm.DataPgto' : 'm.Data';

    // resumo de cada mês do período (define meta e % aplicado por vendedor/mês)
    $resumos = []; $mesesQtd = 0;
    for ($d = date('Y-m-01', strtotime($ini)); $d <= $fim; $d = date('Y-m-01', strtotime($d . ' +1 month'))) {
        $mesesQtd++;
        $r = comissaoResumoMes($idEmpresa, (int)date('Y', strtotime($d)), (int)date('n', strtotime($d)), 0);
        foreach ($r['linhas'] as $l) $resumos[substr($d, 0, 7)][$l['id']] = $l;
    }

    $where = comissaoWherePedidos($idEmpresa, $ini, $fim, $p);
    $sqlVend = '';
    if ($idVendedor) { $sqlVend = ' AND m.idVendedor = ?'; $p[] = (int)$idVendedor; }
    $pedidos = ExSqlNET("SELECT m.id, m.Data, m.DataPgto, m.Status, m.PlacaVeiculo, m.ComissaoValor, m.idVendedor, f.Nome AS Cliente,
                                DATE_FORMAT($campoData, '%Y-%m') AS Ref,
                                COALESCE((SELECT SUM(mi.TotalItem) FROM movimentoitem mi WHERE mi.ControleMovimento = m.id),0) AS Total
                         FROM movimento m LEFT JOIN forcli f ON f.id = m.Forcli
                         WHERE $where AND m.idVendedor IS NOT NULL $sqlVend
                         ORDER BY m.Data DESC, m.id DESC", null, $p) ?: [];

    $agg = [];
    foreach ($pedidos as &$pd) {
        $idV  = (int)$pd['idVendedor'];
        $perc = (float)($resumos[$pd['Ref']][$idV]['percAplicado'] ?? 0);
        $manual = $pd['ComissaoValor'] !== null;
        $pd['PercAplicado'] = $manual ? null : $perc;
        $pd['Comissao'] = $manual ? round((float)$pd['ComissaoValor'], 2) : round((float)$pd['Total'] * $perc / 100, 2);
        $agg[$idV]['pedidos'] = ($agg[$idV]['pedidos'] ?? 0) + 1;
        $agg[$idV]['total']   = ($agg[$idV]['total'] ?? 0) + (float)$pd['Total'];
        $agg[$idV]['comissao'] = ($agg[$idV]['comissao'] ?? 0) + $pd['Comissao'];
        $agg[$idV]['qtdManual'] = ($agg[$idV]['qtdManual'] ?? 0) + ($manual ? 1 : 0);
    }
    unset($pd);

    $linhas = [];
    foreach (vendedoresLista($idEmpresa, false) as $v) {
        $id = (int)$v['id'];
        if ($idVendedor && $id !== (int)$idVendedor) continue;
        if ($v['Inativo'] && empty($agg[$id])) continue;
        $meta = 0; $percs = [];
        foreach ($resumos as $mesRes) {
            if (!isset($mesRes[$id])) continue;
            $meta += $mesRes[$id]['meta'];
            $percs[] = $mesRes[$id]['percAplicado'];
        }
        $total = (float)($agg[$id]['total'] ?? 0);
        $com   = round((float)($agg[$id]['comissao'] ?? 0), 2);
        $percApl = count(array_unique($percs)) === 1 ? (float)$percs[0] : ($total > 0 ? $com / $total * 100 : 0);
        $linhas[] = [
            'id' => $id, 'Nome' => $v['Nome'], 'Inativo' => (int)$v['Inativo'],
            'pedidos' => (int)($agg[$id]['pedidos'] ?? 0), 'total' => $total,
            'meta' => $meta, 'percMeta' => $meta > 0 ? $total / $meta * 100 : null, 'falta' => max(0, $meta - $total),
            'bateuMeta' => $meta > 0 && $total >= $meta, 'percAplicado' => $percApl,
            'comissao' => $com, 'qtdManual' => (int)($agg[$id]['qtdManual'] ?? 0), 'meses' => $mesesQtd,
        ];
    }
    usort($linhas, fn($a, $b) => $b['total'] <=> $a['total']);

    $where = comissaoWherePedidos($idEmpresa, $ini, $fim, $p2);
    $sem = ExSqlNET("SELECT COUNT(*) pedidos, SUM(COALESCE((SELECT SUM(mi.TotalItem) FROM movimentoitem mi WHERE mi.ControleMovimento = m.id),0)) total
                     FROM movimento m WHERE $where AND m.idVendedor IS NULL", null, $p2)[0] ?? [];
    return ['linhas' => $linhas, 'pedidos' => $pedidos,
            'semVendedor' => ['pedidos' => (int)($sem['pedidos'] ?? 0), 'total' => (float)($sem['total'] ?? 0)],
            'inicio' => $ini, 'fim' => $fim];
}

/* ══════════════ WhatsApp: envio de documento (PDF) ══════════════ */

/** Sobe um arquivo para a Meta (/media) e devolve o id da mídia */
function whatsSobeMidia($cfg, $bytes, $nomeArquivo, $mime = 'application/pdf')
{
    $token = $cfg['WhatsToken'] ?? '';
    if ($token === '') return ['ok' => false, 'erro' => 'Token do WhatsApp não configurado', 'codigo' => 0];
    $tmp = tempnam(sys_get_temp_dir(), 'wam');
    file_put_contents($tmp, $bytes);
    $ch = curl_init('https://graph.facebook.com/' . WHATS_GRAPH_VERSAO . '/' . $cfg['WhatsPhoneNumberId'] . '/media');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        CURLOPT_POSTFIELDS     => ['messaging_product' => 'whatsapp', 'type' => $mime,
                                   'file' => new CURLFile($tmp, $mime, $nomeArquivo)],
    ]);
    $resp = curl_exec($ch); $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $errC = curl_error($ch); curl_close($ch);
    @unlink($tmp);
    if ($resp === false) return ['ok' => false, 'erro' => 'Falha de conexão com a Meta: ' . $errC, 'codigo' => 0];
    $d = json_decode($resp, true) ?: [];
    if ($http >= 200 && $http < 300 && !empty($d['id'])) return ['ok' => true, 'id' => $d['id']];
    $e = $d['error'] ?? []; $cod = (int)($e['code'] ?? 0);
    return ['ok' => false, 'erro' => whatsTraduzErro($cod, $e['message'] ?? "HTTP $http"), 'codigo' => $cod];
}

/** Envia um documento (PDF) — mensagem livre: só dentro da janela de 24h da conversa */
function whatsEnviaDocumento($cfg, $numero, $bytes, $nomeArquivo, $legenda = '')
{
    $num = whatsNormalizaNumero($numero);
    if ($num === '') return ['ok' => false, 'erro' => 'Número de telefone inválido', 'codigo' => 131026];
    $m = whatsSobeMidia($cfg, $bytes, $nomeArquivo);
    if (!$m['ok']) return $m;
    $doc = ['id' => $m['id'], 'filename' => $nomeArquivo];
    if ($legenda !== '') $doc['caption'] = mb_substr($legenda, 0, 1024);
    $r = whatsApi($cfg, 'POST', $cfg['WhatsPhoneNumberId'] . '/messages', [
        'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $num,
        'type' => 'document', 'document' => $doc,
    ]);
    return $r['ok'] ? ['ok' => true, 'msgId' => $r['dados']['messages'][0]['id'] ?? '', 'erro' => '']
                    : ['ok' => false, 'erro' => $r['erro'], 'codigo' => $r['codigo']];
}

/* ══════════════ Pedido → WhatsApp (tela frmLancamento) ══════════════ */

/** Variáveis do pedido para os modelos do CRM: {{pedido}}, {{data_pedido}}, {{total}}, {{itens}}, {{placa}}, {{veiculo}}, {{status_pedido}} */
function pedidoVariaveis($idEmpresa, $idMov)
{
    $m = ExSqlNET("SELECT * FROM movimento WHERE id=? AND idEmpresa=?", null, [(int)$idMov, (int)$idEmpresa])[0] ?? null;
    if (!$m) return null;
    $itens = ExSqlNET("SELECT Descricao, Qtd, TotalItem FROM movimentoitem WHERE ControleMovimento=? AND idEmpresa=? ORDER BY id",
                      null, [(int)$idMov, (int)$idEmpresa]);
    $total = 0; $linhas = [];
    foreach ($itens as $i) {
        $total += (float)$i['TotalItem'];
        $q = (float)$i['Qtd'];
        $linhas[] = '• ' . trim($i['Descricao']) . ($q != 1 ? ' (x' . rtrim(rtrim(number_format($q, 2, ',', ''), '0'), ',') . ')' : '')
                  . ' — R$ ' . number_format((float)$i['TotalItem'], 2, ',', '.');
    }
    $status = [0 => 'Em aberto', 1 => 'Pago', 2 => 'Orçamento', 3 => 'Débito', 4 => 'Débito pago'][(int)$m['Status']] ?? '';
    $veic = trim(($m['ModeloVeiculo'] ?? '') . ' ' . ($m['CorVeiculo'] ?? ''));
    return [
        'movimento' => $m,
        'mapa' => [
            '{{pedido}}'        => (string)$m['id'],
            '{{data_pedido}}'   => $m['Data'] ? date('d/m/Y', strtotime($m['Data'])) : '',
            '{{total}}'         => 'R$ ' . number_format($total, 2, ',', '.'),
            '{{itens}}'         => implode("\n", $linhas),
            '{{placa}}'         => (string)($m['PlacaVeiculo'] ?? ''),
            '{{veiculo}}'       => $veic,
            '{{status_pedido}}' => $status,
        ],
    ];
}

/** Gera o PDF do pedido (o mesmo do botão "Gerar PDF") em memória: ['bytes','nome'] ou null */
function pedidoPdfBytes($idMov)
{
    $GLOBALS['PEDIDO_PDF_RETORNAR'] = 1; $GLOBALS['PEDIDO_PDF_BYTES'] = null;
    $bkp = $_GET['id'] ?? null; $_GET['id'] = (int)$idMov;
    try { (function () { include __DIR__ . '/../user/frmLancamentoImprimir.php'; })(); }
    finally { $_GET['id'] = $bkp; unset($GLOBALS['PEDIDO_PDF_RETORNAR']); }
    if (empty($GLOBALS['PEDIDO_PDF_BYTES'])) return null;
    return ['bytes' => $GLOBALS['PEDIDO_PDF_BYTES'], 'nome' => $GLOBALS['PEDIDO_PDF_NOME'] ?? ('Pedido_' . (int)$idMov . '.pdf')];
}

/**
 * Envia o pedido por e-mail (mesmo fluxo do WhatsApp): registra no CRM e anexa o PDF do pedido.
 */
function pedidoEnviaEmail($idEmpresa, $idUser, $idMov, $assunto, $mensagem, $anexarPdf, $email = '')
{
    global $dbGeralNET;
    $cfg = configEmpresa($idEmpresa);
    if (!emailEmpresaConfigurado($cfg)) return ['ok' => false, 'erro' => 'O e-mail não está configurado. Configure em CRM → Configurações.'];
    $pv = pedidoVariaveis($idEmpresa, $idMov);
    if (!$pv) return ['ok' => false, 'erro' => 'Pedido não encontrado.'];
    $idCli = (int)$pv['movimento']['Forcli'];
    if (!$idCli) return ['ok' => false, 'erro' => 'O pedido não tem cliente.'];
    $mensagem = trim(strtr((string)$mensagem, $pv['mapa']));
    $assunto  = trim(strtr((string)$assunto, $pv['mapa'])) ?: ('Pedido nº ' . (int)$idMov . ' — {{empresa}}');
    if ($mensagem === '') return ['ok' => false, 'erro' => 'Escreva a mensagem.'];
    $email = trim((string)$email);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'erro' => 'E-mail de destino inválido.'];

    $r = crmCriaLote($idEmpresa, $idUser, [$idCli], ['canal' => 'email', 'assunto' => $assunto, 'mensagem' => $mensagem]);
    if (!$r['ok']) return $r;
    $idLote = (int)$r['idLote'];
    if ($email !== '') {
        $dbGeralNET->prepare("UPDATE crm_lote_itens SET Destino=?, Status='PENDENTE', Erro=NULL WHERE idLote=?")->execute([$email, $idLote]);
        crmAtualizaTotaisLote($idLote);
    }
    $tmp = null; $aviso = '';
    if ($anexarPdf) {
        $pdf = pedidoPdfBytes($idMov);
        if ($pdf) {
            $tmp = tempnam(sys_get_temp_dir(), 'ped');
            file_put_contents($tmp, $pdf['bytes']);
            $GLOBALS['CRM_ANEXOS_LOTE'][$idLote] = [$tmp => $pdf['nome']];
        } else $aviso = 'Não foi possível gerar o PDF; o e-mail foi sem anexo.';
    }
    try { crmProcessaLote($idEmpresa, $idLote, 1); }
    finally { if ($tmp) @unlink($tmp); unset($GLOBALS['CRM_ANEXOS_LOTE'][$idLote]); }
    $it = ExSqlNET("SELECT * FROM crm_lote_itens WHERE idLote=? LIMIT 1", null, [$idLote])[0] ?? [];
    if (($it['Status'] ?? '') !== 'ENVIADO') return ['ok' => false, 'idLote' => $idLote, 'erro' => $it['Erro'] ?: 'Não foi possível enviar.'];
    return ['ok' => true, 'idLote' => $idLote, 'destino' => $it['Destino'], 'aviso' => $aviso];
}

/**
 * Envia o pedido por WhatsApp e registra no CRM (aparece no Histórico de Envios).
 * Mensagem livre (texto + PDF): a Meta só entrega se o cliente falou com a empresa nas últimas 24h.
 */
function pedidoEnviaWhats($idEmpresa, $idUser, $idMov, $mensagem, $anexarPdf, $telefone = '')
{
    global $dbGeralNET;
    $cfg = configEmpresa($idEmpresa);
    if (!whatsEmpresaConfigurado($cfg)) return ['ok' => false, 'erro' => 'O WhatsApp não está configurado. Configure em CRM → Configurações.'];
    $pv = pedidoVariaveis($idEmpresa, $idMov);
    if (!$pv) return ['ok' => false, 'erro' => 'Pedido não encontrado.'];
    $idCli = (int)$pv['movimento']['Forcli'];
    if (!$idCli) return ['ok' => false, 'erro' => 'O pedido não tem cliente.'];
    $mensagem = trim(strtr((string)$mensagem, $pv['mapa']));
    if ($mensagem === '') return ['ok' => false, 'erro' => 'Escreva a mensagem.'];

    $r = crmCriaLote($idEmpresa, $idUser, [$idCli], ['canal' => 'whatsapp', 'mensagem' => $mensagem]);
    if (!$r['ok']) return $r;
    $idLote = (int)$r['idLote'];
    $dbGeralNET->prepare("UPDATE crm_lotes SET Assunto=? WHERE id=?")->execute(['Pedido nº ' . (int)$idMov, $idLote]);

    $tel = whatsNormalizaNumero($telefone);
    if ($tel !== '') {   // número digitado na tela (sobrepõe o do cadastro)
        $dbGeralNET->prepare("UPDATE crm_lote_itens SET Destino=?, Status='PENDENTE', Erro=NULL WHERE idLote=?")->execute([$tel, $idLote]);
        crmAtualizaTotaisLote($idLote);
    }
    $p = crmProcessaLote($idEmpresa, $idLote, 1);
    $it = ExSqlNET("SELECT * FROM crm_lote_itens WHERE idLote=? LIMIT 1", null, [$idLote])[0] ?? [];
    if (($it['Status'] ?? '') === 'AGUARDANDO') {
        // cliente fora da janela de 24h: foi enviado o pedido de confirmação; o PDF fica guardado até ele responder
        if ($anexarPdf && ($pdf = pedidoPdfBytes($idMov))) {
            $dir = __DIR__ . '/../logs/whats_pendentes';
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            $arq = $dir . '/item_' . (int)$it['id'] . '_' . bin2hex(random_bytes(6)) . '.pdf';
            if (@file_put_contents($arq, $pdf['bytes']) !== false) {
                $dbGeralNET->prepare("UPDATE crm_lote_itens SET Pendente=? WHERE id=?")
                    ->execute([json_encode(['pdf' => $arq, 'nomePdf' => $pdf['nome']], JSON_UNESCAPED_UNICODE), $it['id']]);
            }
        }
        return ['ok' => true, 'idLote' => $idLote, 'destino' => $it['Destino'], 'aguardando' => true,
                'aviso' => 'O cliente ainda não tinha conversa aberta com você. Enviamos uma mensagem pedindo confirmação; '
                         . 'assim que ele responder, o pedido' . ($anexarPdf ? ' e o PDF serão entregues' : ' será entregue') . ' automaticamente.'];
    }
    if (($it['Status'] ?? '') !== 'ENVIADO') {
        return ['ok' => false, 'idLote' => $idLote, 'semCredito' => !empty($p['semCredito']),
                'erro' => !empty($p['semCredito']) ? 'Créditos de WhatsApp insuficientes. Recarregue no CRM → Créditos.'
                                                    : ($it['Erro'] ?: 'Não foi possível enviar.')];
    }
    $aviso = '';
    if ($anexarPdf) {
        $pdf = pedidoPdfBytes($idMov);
        $d = $pdf ? whatsEnviaDocumento($cfg, $it['Destino'], $pdf['bytes'], $pdf['nome']) : ['ok' => false, 'erro' => 'Não foi possível gerar o PDF do pedido.'];
        if (!$d['ok']) {
            $aviso = 'A mensagem foi enviada, mas o PDF não: ' . $d['erro'];
            $dbGeralNET->prepare("UPDATE crm_lote_itens SET Erro=? WHERE id=?")->execute([mb_substr('PDF não enviado: ' . $d['erro'], 0, 480), $it['id']]);
        }
    }
    return ['ok' => true, 'idLote' => $idLote, 'destino' => $it['Destino'], 'aviso' => $aviso];
}


?>
