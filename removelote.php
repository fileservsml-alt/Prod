<?php
require_once "config.php";
checkAuth();
require_once __DIR__ . '/config.php';

// Verificar se o usuário está logado, caso contrário, redirecionar para a página de login
if(!isset($_SESSION["loggedin"]) || $_SESSION["loggedin"] !== true){
    header("location: index.php");
    exit;
}

if (isset($_POST['removelote'])) {
    if (isset($_POST['malotes_remove'])) {
        $malotes_remove = $_POST['malotes_remove'];
        $loteid = $_GET['loteid'];

        foreach ($malotes_remove as $malote_id) {
            // Atualiza o malote para remover do lote
            $sql = "UPDATE tblmalotes SET Lote = 0 WHERE MaloteID = '{$malote_id}'";
            if (mysqli_query($link, $sql)) {
                echo "Malote {$malote_id} removido do lote com sucesso!";
            } else {
                echo "Erro ao remover malote: " . mysqli_error($link);
            }
        }
    } else {
        echo "Nenhum malote selecionado para remover.";
    }
    header("Location: editarlote.php?loteid={$loteid}"); // Redirecionar de volta à página do lote
}
?>
