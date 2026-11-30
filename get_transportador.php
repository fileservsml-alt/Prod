<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';

if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'message' => 'Não autorizado']);
    exit;
}

if (isset($_GET['id'])) {
    $id = intval($_GET['id']);
    
    $stmt = $link->prepare("SELECT TransporteID, Nome FROM tbltransportadores WHERE TransporteID = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        echo json_encode(['success' => true, 'dados' => $row]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Transportador não encontrado']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'ID não informado']);
}
?>