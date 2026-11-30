<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

if (!isset($_SESSION['username'])) {
    echo json_encode(['success' => false, 'message' => 'Não autorizado']);
    exit;
}

if (!isset($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID não fornecido']);
    exit;
}

$id = intval($_GET['id']);

try {
    if (!$link) {
        throw new Exception("Conexão com o banco de dados não disponível");
    }
    
    // Buscar documento pelo ID com JOIN na tabela de fornecedores
    // O campo de ligação é FornecedorID em ambas as tabelas
    $sql = "SELECT r.*, 
                   f.FornecedorID, 
                   f.Nome as FornecedorNome,
                   f.Codigo as FornecedorCodigo
            FROM tblrolaria r
            LEFT JOIN tblfornecedores f ON r.FornecedorID = f.FornecedorID
            WHERE r.ID = ?";
    
    $stmt = $link->prepare($sql);
    
    if (!$stmt) {
        throw new Exception("Erro ao preparar consulta: " . $link->error);
    }
    
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Documento não encontrado']);
        exit;
    }
    
    $documento = $result->fetch_assoc();
    
    // Garantir que campos existam
    $documento['Certificacao'] = $documento['Certificacao'] ?? "";
    $documento['Tipo_Certificacao'] = $documento['Tipo_Certificacao'] ?? 1;
    $documento['Perc_Alegacao'] = $documento['Perc_Alegacao'] ?? 0;
    $documento['FornecedorID'] = $documento['FornecedorID'] ?? null;
    $documento['FornecedorNome'] = $documento['FornecedorNome'] ?? "";
    $documento['FornecedorCodigo'] = $documento['FornecedorCodigo'] ?? "";
    
    // Formatar datas
    if ($documento['Data']) {
        $documento['Data'] = date('Y-m-d', strtotime($documento['Data']));
    }
    if (isset($documento['Data_Guia']) && $documento['Data_Guia']) {
        $documento['Data_Guia'] = date('Y-m-d', strtotime($documento['Data_Guia']));
    }
    if (isset($documento['Fatura']) && $documento['Fatura']) {
        $documento['Fatura'] = $documento['Fatura'];
    }
    
    // Garantir que valores numéricos sejam números
    $documento['Num_Talao'] = intval($documento['Num_Talao'] ?? 0);
    $documento['Tonelada'] = floatval($documento['Tonelada'] ?? 0);
    $documento['Preco_Tonelada'] = floatval($documento['Preco_Tonelada'] ?? 0);
    $documento['Transp_EUR'] = floatval($documento['Transp_EUR'] ?? 0);
    $documento['Preco_Ton_C_Transporte'] = floatval($documento['Preco_Ton_C_Transporte'] ?? 0);
    $documento['Total'] = floatval($documento['Total'] ?? 0);
    $documento['Total_c_transporte'] = floatval($documento['Total_c_transporte'] ?? 0);
    
    echo json_encode([
        'success' => true,
        'dados' => $documento
    ]);
    
} catch (Exception $e) {
    error_log("Erro: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}
?>