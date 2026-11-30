<?php
require_once "config.php";
checkAuth();

header('Content-Type: application/json');

// Receber dados JSON
$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['cargaId']) || !isset($input['malotesIds']) || empty($input['malotesIds'])) {
    echo json_encode([
        'success' => false,
        'message' => 'Dados inválidos.'
    ]);
    exit;
}

$cargaId = intval($input['cargaId']);
$malotesIds = array_map('intval', $input['malotesIds']);

// Verificar se a carga existe e tem estado = 1
$checkCarga = "SELECT CargasID FROM tblcargas WHERE CargasID = ? AND Estado = 1";
$stmt = $link->prepare($checkCarga);

if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Erro na preparação da consulta: ' . $link->error
    ]);
    exit;
}

$stmt->bind_param("i", $cargaId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Carga inválida ou não disponível.'
    ]);
    exit;
}
$stmt->close();

// Iniciar transação
$link->begin_transaction();

try {
    $errors = [];
    
    foreach ($malotesIds as $maloteId) {
        // Verificar se o malote existe e não está em outra carga
        $checkMalote = "SELECT MaloteID FROM tblmalotes WHERE MaloteID = ? AND Carga IS NULL";
        $stmt = $link->prepare($checkMalote);
        
        if (!$stmt) {
            throw new Exception('Erro na preparação da consulta de malote: ' . $link->error);
        }
        
        $stmt->bind_param("i", $maloteId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $errors[] = "Malote ID $maloteId não encontrado ou já está em uma carga.";
            $stmt->close();
            continue;
        }
        $stmt->close();
        
        // Atualizar o malote com a carga selecionada
        $updateMalote = "UPDATE tblmalotes SET Carga = ? WHERE MaloteID = ?";
        $stmt = $link->prepare($updateMalote);
        
        if (!$stmt) {
            throw new Exception('Erro na preparação da atualização: ' . $link->error);
        }
        
        $stmt->bind_param("ii", $cargaId, $maloteId);
        
        if (!$stmt->execute()) {
            $errors[] = "Erro ao atualizar malote ID $maloteId: " . $stmt->error;
        }
        $stmt->close();
    }
    
    if (!empty($errors)) {
        throw new Exception(implode("\n", $errors));
    }
    
    // Commit da transação
    $link->commit();
    
    echo json_encode([
        'success' => true,
        'message' => count($malotesIds) . ' malote(s) adicionado(s) com sucesso!'
    ]);
    
} catch (Exception $e) {
    // Rollback em caso de erro
    $link->rollback();
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}