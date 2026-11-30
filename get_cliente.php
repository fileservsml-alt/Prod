<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

header('Content-Type: application/json');

if (!isset($_GET['id']) || empty($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID do cliente não informado']);
    exit;
}

$id = intval($_GET['id']);

$sql = "SELECT ClienteID, Codigo, Nome, Abreviado, Certificado FROM tblclientes WHERE ClienteID = ?";
$stmt = mysqli_prepare($link, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($row = mysqli_fetch_assoc($result)) {
    echo json_encode(['success' => true, 'dados' => $row]);
} else {
    echo json_encode(['success' => false, 'message' => 'Cliente não encontrado']);
}
?>