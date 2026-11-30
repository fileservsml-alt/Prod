<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'message' => 'Não autorizado']);
    exit;
}

try {
    $sql = "SELECT FornecedorID, Nome, Codigo 
            FROM tblfornecedores 
            WHERE Ativo = 1 
            ORDER BY Nome ASC";
    
    $result = $link->query($sql);
    
    $fornecedores = [];
    while ($row = $result->fetch_assoc()) {
        $fornecedores[] = $row;
    }
    
    echo json_encode([
        'success' => true,
        'fornecedores' => $fornecedores
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>