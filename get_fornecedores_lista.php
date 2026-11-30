<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';

header('Content-Type: application/json');

try {
    $sql = "SELECT fornecedorID, CodForn, NomeForn 
            FROM tblfornecedores 
            WHERE Ativo = 1 
            ORDER BY NomeForn ASC";
    $result = $link->query($sql);
    
    $fornecedores = [];
    while ($row = $result->fetch_assoc()) {
        $fornecedores[] = $row;
    }
    
    echo json_encode(['success' => true, 'fornecedores' => $fornecedores]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>