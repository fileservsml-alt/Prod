<?php
require_once "config.php";
checkAuth();

// Check if post_order_ids is set
if (isset($_POST['post_order_ids']) && is_array($_POST['post_order_ids'])) {
    $post_order_ids = $_POST['post_order_ids'];

    $link->begin_transaction();
    try {
        // Update each record with the new order
        foreach ($post_order_ids as $order => $id) {
            $stmt = $link->prepare("UPDATE tblmalotes SET Ordem = ? WHERE MaloteID = ?");
            $stmt->bind_param("ii", $order, $id);
            $stmt->execute();
        }
        $link->commit();
    } catch (Exception $e) {
        $link->rollback();
        echo json_encode(['error' => 'Erro ao atualizar ordem.']);
    }
} else {
    echo json_encode(['error' => 'Dados inválidos.']);
}
?>