<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

header('Content-Type: application/json');

if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID não fornecido']);
    exit;
}

$id = intval($_GET['id']);

$sql = "SELECT * FROM tblfornecedores WHERE fornecedorID = ?";
$stmt = $link->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($row = $result->fetch_assoc()) {
    echo json_encode(['success' => true, 'dados' => $row]);
} else {
    echo json_encode(['success' => false, 'message' => 'Fornecedor não encontrado']);
}