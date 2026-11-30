<?php
require_once "config.php";
checkAuth();

if (isset($_POST['post_order_ids']) && is_array($_POST['post_order_ids'])) {
    $post_order_ids = $_POST['post_order_ids'];
    
    // Atualizar a ordem de cada Carga
    foreach ($post_order_ids as $index => $carga_id) {
        $ordem = $index + 1; // Ordem começa em 1
        
        $sql = "UPDATE tblcargas SET Ordem = ? WHERE CargasID = ? AND Estado = 2";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "ii", $ordem, $carga_id);
        
        if (mysqli_stmt_execute($stmt)) {
            // Sucesso
        } else {
            error_log("Erro ao atualizar ordem da carga ID: $carga_id - " . mysqli_error($link));
        }
        
        mysqli_stmt_close($stmt);
    }
    
    echo "success";
} else {
    echo "error";
}
?>