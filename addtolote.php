<?php
require_once "config.php";
checkAuth();

// Verificar se o formulário foi enviado
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['addtolote'])) {
    // Verificar se há malotes selecionados
    if (isset($_POST['malotes_add']) && !empty($_POST['malotes_add'])) {
        $malotes_add = $_POST['malotes_add'];
        $loteid = intval($_GET['loteid']); // Sanitizar o ID do lote

        // Preparar a query para atualizar os malotes
        $sql = "UPDATE tblmalotes SET Lote = ? WHERE MaloteID = ?";
        if ($stmt = mysqli_prepare($link, $sql)) {
            // Associar os parâmetros e executar a query para cada malote
            foreach ($malotes_add as $malote_id) {
                $malote_id = intval($malote_id); // Sanitizar o ID do malote
                mysqli_stmt_bind_param($stmt, "ii", $loteid, $malote_id);
                if (mysqli_stmt_execute($stmt)) {
                    // Sucesso: malote adicionado ao lote
                    $_SESSION['mensagem'] = "Malote {$malote_id} adicionado ao lote com sucesso!";
                } else {
                    // Erro ao adicionar malote
                    $_SESSION['erro'] = "Erro ao adicionar malote {$malote_id}: " . mysqli_error($link);
                }
            }
            mysqli_stmt_close($stmt); // Fechar o statement
        } else {
            // Erro ao preparar a query
            $_SESSION['erro'] = "Erro ao preparar a query: " . mysqli_error($link);
        }
    } else {
        // Nenhum malote selecionado
        $_SESSION['erro'] = "Nenhum malote selecionado para adicionar.";
    }

    // Redirecionar de volta à página do lote
    header("Location: editarlote.php?loteid={$loteid}");
    exit; // Garantir que o script pare de ser executado após o redirecionamento
}
?>