<?php
// get_movimentos_venda.php
require_once 'config.php';
require_once __DIR__ . '/config.php';

header('Content-Type: application/json');

if (!isset($_GET['venda_id'])) {
    echo json_encode(['success' => false, 'message' => 'Venda ID não fornecido']);
    exit;
}

$vendaID = intval($_GET['venda_id']);

$stmt = $link->prepare("SELECT * FROM tblmovimentos_credito WHERE VendaID = ? ORDER BY DataMovimento DESC");
$stmt->bind_param("i", $vendaID);
$stmt->execute();
$result = $stmt->get_result();

$movimentos = [];
while ($row = $result->fetch_assoc()) {
    $row['DataMovimento'] = date('d/m/Y H:i:s', strtotime($row['DataMovimento']));
    $movimentos[] = $row;
}

echo json_encode([
    'success' => true,
    'movimentos' => $movimentos
]);
?>