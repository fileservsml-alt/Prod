<?php
include('config.php');
checkAuth();

$post_order_ids = isset($_POST["post_order_ids"]) ? $_POST["post_order_ids"] : [];

if(count($post_order_ids) > 0){
    for($order_no = 0; $order_no < count($post_order_ids); $order_no++){
        // ALTERADO: atualizar tblcargas em vez de tblnprod
        $query = "UPDATE tblcargas SET Ordem = '".($order_no+1)."' WHERE CargasID = '".$post_order_ids[$order_no]."' AND Estado = 2";
        mysqli_query($link, $query);
    }
    echo true; 
} else {
    echo false; 
}
?>