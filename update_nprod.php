<?php
require_once "config.php";
checkAuth();

if (isset($_POST['post_order_ids']) && is_array($_POST['post_order_ids'])) {
    $post_order_ids = $_POST['post_order_ids'];
    
    // Atualizar a ordem de cada Nprod (todas, não apenas estado 1)
    foreach ($post_order_ids as $index => $nprod_id) {
        $ordem = $index + 1; // Ordem começa em 1
        
        $sql = "UPDATE tblnprod SET Ordem = ? WHERE NprodID = ?";
        $stmt = mysqli_prepare($link, $sql);
        mysqli_stmt_bind_param($stmt, "ii", $ordem, $nprod_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    
    echo "success";
} else {
    echo "error";
}
?>