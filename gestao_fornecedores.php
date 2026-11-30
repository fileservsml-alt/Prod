<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

// Verificar se o usuário está logado
if (!isset($_SESSION['username'])) {
    $_SESSION['username'] = 'Sistema';
}

// Configuração de paginação
$registros_por_pagina = isset($_GET['por_pagina']) 
    ? intval($_GET['por_pagina']) 
    : 20;

// Função para buscar fornecedores com paginação
function buscarFornecedores($link, $filtro = '', $estado = '', $pagina = 1, $por_pagina = 50) {
    $offset = ($pagina - 1) * $por_pagina;
    
    $where_conditions = [];
    $params = [];
    $types = "";
    
    if (!empty($filtro)) {
        $where_conditions[] = "(Codigo LIKE ? OR Nome LIKE ? OR NIF LIKE ? OR Pais LIKE ?)";
        $search = "%$filtro%";
        $params = array_merge($params, [$search, $search, $search, $search]);
        $types .= "ssss";
    }
    
    if ($estado !== '' && $estado !== 'todos') {
        $where_conditions[] = "Ativo = ?";
        $params[] = intval($estado);
        $types .= "i";
    }
    
    $where_clause = empty($where_conditions) ? "" : "WHERE " . implode(" AND ", $where_conditions);
    
    // Total de registros
    $count_sql = "SELECT COUNT(*) as total FROM tblfornecedores $where_clause";
    $total_registros = 0;
    
    if (count($params) > 0) {
        $count_stmt = $link->prepare($count_sql);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_registros = $count_stmt->get_result()->fetch_assoc()['total'];
        $count_stmt->close();
    } else {
        $result = $link->query($count_sql);
        $total_registros = $result->fetch_assoc()['total'];
    }
    
    // Query principal
    $sql = "SELECT * FROM tblfornecedores $where_clause ORDER BY Nome ASC LIMIT ? OFFSET ?";
    $params[] = $por_pagina;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return [
        'dados' => $stmt->get_result(),
        'total' => $total_registros,
        'pagina_atual' => $pagina,
        'total_paginas' => ceil($total_registros / $por_pagina),
        'por_pagina' => $por_pagina
    ];
}

// Processar requisições AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');
    
    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        try {
            $id = $_POST['id'];
            
            // Validar campos obrigatórios
            if (empty($_POST['CodForn'])) {
                throw new Exception('Código do fornecedor é obrigatório');
            }
            if (empty($_POST['NomeForn'])) {
                throw new Exception('Nome do fornecedor é obrigatório');
            }
            
            $sql = "UPDATE tblfornecedores 
                    SET CodForn = ?, NomeForn = ?, edited_by = ?, edited_at = NOW(3) 
                    WHERE fornecedorID = ?";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("sssi", 
                $_POST['CodForn'],
                $_POST['NomeForn'],
                $_SESSION['username'],
                $id
            );
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Fornecedor atualizado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        try {
            $id = $_POST['id'];
            
            // Verificar se o fornecedor tem documentos associados
            $check = $link->prepare("SELECT COUNT(*) as total FROM tblrolaria WHERE fornecedor = ?");
            $check->bind_param("i", $id);
            $check->execute();
            $result = $check->get_result();
            $total_documentos = $result->fetch_assoc()['total'];
            
            if ($total_documentos > 0) {
                throw new Exception('Não é possível desativar este fornecedor pois existem ' . $total_documentos . ' documento(s) associado(s) a ele.');
            }
            
            $stmt = $link->prepare("UPDATE tblfornecedores SET Ativo = 0, edited_by = ?, edited_at = NOW(3) WHERE FornecedorID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Fornecedor desativado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'reativar') {
        try {
            $id = $_POST['id'];
            
            $stmt = $link->prepare("UPDATE tblfornecedores SET Ativo = 1, edited_by = ?, edited_at = NOW(3) WHERE FornecedorID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Fornecedor reativado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'get_documentos') {
        try {
            $id = $_POST['id'];
            
            $sql = "SELECT ID, Num_Talao, Data, Produto, Tipo_Certificacao, Tonelada 
                    FROM tblrolaria 
                    WHERE fornecedor = ? 
                    ORDER BY Data DESC 
                    LIMIT 50";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $documentos = [];
            while ($row = $result->fetch_assoc()) {
                $documentos[] = $row;
            }
            
            echo json_encode(['success' => true, 'documentos' => $documentos]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'converter') {
        try {
            $id = $_POST['id'];
            $novoCodigo = trim($_POST['novoCodigo']);
            $novoNome = trim($_POST['novoNome']);
            
            if (empty($novoCodigo)) {
                throw new Exception('Novo código é obrigatório');
            }
            if (empty($novoNome)) {
                throw new Exception('Novo nome é obrigatório');
            }
            
            $sql = "UPDATE tblfornecedores 
                    SET Codigo = ?, Nome = ?, edited_by = ?, edited_at = NOW(3) 
                    WHERE fornecedorID = ?";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("sssi", $novoCodigo, $novoNome, $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Fornecedor convertido com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// Parâmetros de busca e paginação
$filtro = isset($_GET['search']) ? $_GET['search'] : '';
$estado = isset($_GET['estado']) ? $_GET['estado'] : '1';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;

// Buscar fornecedores com paginação
$resultado = buscarFornecedores($link, $filtro, $estado, $pagina, $registros_por_pagina);
$fornecedores = $resultado['dados'];
$total_registros = $resultado['total'];
$total_paginas = $resultado['total_paginas'];
$pagina_atual = $resultado['pagina_atual'];
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Fornecedores</title>
    <style>
        .modal-lg { max-width: 800px; }
        .form-section {
            background: var(--superficie-2);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        .form-section h6 {
            color: var(--texto);
            margin-bottom: 15px;
            border-left: 4px solid #28a745;
            padding-left: 10px;
        }
        .badge-active {
            background-color: #28a745;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-inactive {
            background-color: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-convertido {
            background-color: #17a2b8;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-pendente {
            background-color: #ffc107;
            color: #212529;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .filtro-bar {
            background: var(--superficie);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .loading {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
        }
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
        }
        .pagination {
            margin: 20px 0;
        }
        .pagination .page-link {
            padding: 8px 12px;
        }
        .info-registros {
            background: var(--superficie);
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .page-item.active .page-link {
            background-color: #28a745;
            border-color: #28a745;
        }
        .modal-title i {
            margin-right: 8px;
        }
        .documento-item {
            background: var(--superficie-2);
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
            border-left: 4px solid #28a745;
        }
        .documento-item small {
            color: var(--texto-suave);
        }
        .documento-list {
            max-height: 400px;
            overflow-y: auto;
        }
        .status-conversao {
            font-size: 12px;
        }
        .card-info {
            background: #e8f5e9;
            border-radius: 8px;
            padding: 10px 15px;
            margin-bottom: 15px;
        }
        .card-info i {
            color: #28a745;
        }
        .btn-converter {
            background: #17a2b8;
            color: white;
            border: none;
        }
        .btn-converter:hover {
            background: #138496;
            color: white;
        }
        .badge-fsc {
            background-color: #1b4332;
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .badge-pefc {
            background-color: #2d6a4f;
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .badge-ambos {
            background: linear-gradient(135deg, #1b4332 0%, #2d6a4f 100%);
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .badge-nenhum {
            background-color: #6c757d;
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 10px;
        }
        .documento-item {
            background: var(--superficie-2);
            padding: 12px 15px;
            margin-bottom: 10px;
            border-radius: 5px;
            border-left: 4px solid #28a745;
        }
        .documento-item small {
            color: var(--texto-suave);
        }
        .documento-item .badge {
            font-size: 11px;
        }
        .documento-list {
            max-height: 400px;
            overflow-y: auto;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    
    <div class="main-container">
        <div class="container-fluid">
            <!-- Cabeçalho -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="fas fa-truck"></i> Gestão de Fornecedores</h2>
                </div>
            </div>
            
            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">Buscar</label>
                        <input type="text" class="form-control" name="search" 
                               placeholder="Código Importado, Nome Importado, Código Convertido ou Nome Convertido..." 
                               value="<?php echo htmlspecialchars($filtro); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Estado</label>
                        <select class="form-select" name="estado">
                            <option value="1" <?php echo $estado == '1' ? 'selected' : ''; ?>>Ativos</option>
                            <option value="0" <?php echo $estado == '0' ? 'selected' : ''; ?>>Inativos</option>
                            <option value="todos" <?php echo $estado == 'todos' ? 'selected' : ''; ?>>Todos</option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-success w-100 me-2">
                            <i class="fas fa-search"></i> Buscar
                        </button>
                        <a href="?estado=1&pagina=1" class="btn btn-secondary w-100">
                            <i class="fas fa-sync"></i> Limpar
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Informação de registros -->
            <div class="info-registros d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-chart-line"></i> 
                    Total de registros: <strong><?php echo number_format($total_registros, 0, ',', '.'); ?></strong>
                    <?php if ($total_registros > 0): ?>
                        | Mostrando página <strong><?php echo $pagina_atual; ?></strong> de <strong><?php echo $total_paginas; ?></strong>
                        | <strong><?php echo $registros_por_pagina; ?></strong> registros por página
                    <?php endif; ?>
                </div>
                <div>
                    <select id="porPagina" class="form-select form-select-sm" style="width: auto; display: inline-block;">
                        <option value="20" <?php echo $registros_por_pagina == 20 ? 'selected' : ''; ?>>20 por página</option>
                        <option value="50" <?php echo $registros_por_pagina == 50 ? 'selected' : ''; ?>>50 por página</option>
                        <option value="100" <?php echo $registros_por_pagina == 100 ? 'selected' : ''; ?>>100 por página</option>
                        <option value="200" <?php echo $registros_por_pagina == 200 ? 'selected' : ''; ?>>200 por página</option>
                    </select>
                </div>
            </div>
            
            <!-- Tabela de Dados -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Código Importado</th>
                                <th>Nome Importado</th>
                                <th>Código Convertido</th>
                                <th>Nome Convertido</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($fornecedores && $fornecedores->num_rows > 0): ?>
                                <?php while ($row = $fornecedores->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['CodFornImp']); ?></span></td>
                                        <td><?php echo htmlspecialchars($row['NomeFornImp']); ?></td>
                                        <td><strong><?php echo htmlspecialchars($row['CodForn']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($row['NomeForn']); ?></td>
                                        <td>
                                            <?php if ($row['Ativo'] == 1): ?>
                                                <span class="badge-active"><i class="fas fa-check-circle"></i> Ativo</span>
                                            <?php else: ?>
                                                <span class="badge-inactive"><i class="fas fa-times-circle"></i> Inativo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['fornecedorID']; ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-info btn-documentos" data-id="<?php echo $row['fornecedorID']; ?>" 
                                                    data-nome="<?php echo htmlspecialchars($row['NomeForn']); ?>">
                                                <i class="fas fa-file-alt"></i>
                                            </button>
                                            <?php if ($row['Ativo'] == 1): ?>
                                                <button class="btn btn-sm btn-danger btn-delete" data-id="<?php echo $row['fornecedorID']; ?>" 
                                                        data-nome="<?php echo htmlspecialchars($row['NomeForn']); ?>">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-success btn-reativar" data-id="<?php echo $row['fornecedorID']; ?>">
                                                    <i class="fas fa-undo"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhum fornecedor encontrado.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Paginação -->
            <?php if ($total_paginas > 1): ?>
            <nav aria-label="Navegação de páginas">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&estado=<?php echo $estado; ?>&pagina=1">
                            <i class="fas fa-angle-double-left"></i>
                        </a>
                    </li>
                    
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&estado=<?php echo $estado; ?>&pagina=<?php echo $pagina_atual - 1; ?>">
                            <i class="fas fa-angle-left"></i>
                        </a>
                    </li>
                    
                    <?php
                    $inicio = max(1, $pagina_atual - 2);
                    $fim = min($total_paginas, $pagina_atual + 2);
                    
                    if ($inicio > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($filtro) . '&estado=' . $estado . '&pagina=1">1</a></li>';
                        if ($inicio > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }
                    
                    for ($i = $inicio; $i <= $fim; $i++) {
                        $active = $i == $pagina_atual ? 'active' : '';
                        echo '<li class="page-item ' . $active . '">
                                <a class="page-link" href="?search=' . urlencode($filtro) . '&estado=' . $estado . '&pagina=' . $i . '">' . $i . '</a>
                              </li>';
                    }
                    
                    if ($fim < $total_paginas) {
                        if ($fim < $total_paginas - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($filtro) . '&estado=' . $estado . '&pagina=' . $total_paginas . '">' . $total_paginas . '</a></li>';
                    }
                    ?>
                    
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&estado=<?php echo $estado; ?>&pagina=<?php echo $pagina_atual + 1; ?>">
                            <i class="fas fa-angle-right"></i>
                        </a>
                    </li>
                    
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&estado=<?php echo $estado; ?>&pagina=<?php echo $total_paginas; ?>">
                            <i class="fas fa-angle-double-right"></i>
                        </a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal de Edição/Criação -->
    <div class="modal fade" id="editModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar Fornecedor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit_id">
                        
                        <div class="form-section">
                            <h6><i class="fas fa-building"></i> Dados do Fornecedor</h6>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle"></i> 
                                <strong>Campos Importados:</strong> Estes campos são preenchidos automaticamente na importação.
                                <br>
                                <strong>Campos Convertidos:</strong> Utilize estes campos para converter o código/nome do fornecedor.
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Código Importado</label>
                                        <input type="text" class="form-control" id="edit_CodFornImp" readonly disabled>
                                        <small class="text-muted">Valor original da importação</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Nome Importado</label>
                                        <input type="text" class="form-control" id="edit_NomeFornImp" readonly disabled>
                                        <small class="text-muted">Valor original da importação</small>
                                    </div>
                                </div>
                            </div>
                            <hr>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Código Convertido *</label>
                                        <input type="text" class="form-control" name="CodForn" id="edit_CodForn" required>
                                        <small class="text-muted">Código final do fornecedor</small>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Nome Convertido *</label>
                                        <input type="text" class="form-control" name="NomeForn" id="edit_NomeForn" required>
                                        <small class="text-muted">Nome final do fornecedor</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success">Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de Conversão -->
    <div class="modal fade" id="converterModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-exchange-alt"></i> Converter Fornecedor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="converterForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="converter">
                        <input type="hidden" name="id" id="converter_id">
                        
                        <div class="card-info">
                            <i class="fas fa-info-circle"></i> 
                            <strong>Dados Originais (Importados)</strong><br>
                            <span id="converter_original"></span>
                        </div>
                        
                        <div class="form-section">
                            <h6><i class="fas fa-edit"></i> Novos Dados (Convertidos)</h6>
                            <div class="mb-3">
                                <label class="form-label">Novo Código *</label>
                                <input type="text" class="form-control" name="novoCodigo" id="converter_CodForn" required>
                                <small class="text-muted">Digite o novo código para o fornecedor</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Novo Nome *</label>
                                <input type="text" class="form-control" name="novoNome" id="converter_NomeForn" required>
                                <small class="text-muted">Digite o novo nome para o fornecedor</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-info">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de Documentos -->
    <div class="modal fade" id="documentosModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-file-alt"></i> Documentos do Fornecedor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6 id="fornecedorNomeDocumentos"></h6>
                    <input type="hidden" id="fornecedorIdDocumentos">
                    
                    <hr>
                    <div id="documentosList" class="documento-list">
                        <div class="text-center text-muted py-3">
                            <i class="fas fa-spinner fa-spin"></i> Carregando...
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <div class="toast-container"></div>
    <div class="loading"><div class="spinner-border text-success" style="width: 3rem; height: 3rem;"></div></div>

    <script>
    function showToast(title, message, type = 'success') {
        const toastHtml = `
            <div class="toast align-items-center text-white bg-${type === 'success' ? 'success' : type === 'danger' ? 'danger' : 'warning'} border-0 show" role="alert">
                <div class="d-flex">
                    <div class="toast-body">
                        <strong>${title}</strong><br>
                        ${message}
                    </div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>
        `;
        $('.toast-container').append(toastHtml);
        const toast = $('.toast').last();
        setTimeout(() => {
            toast.fadeOut(() => toast.remove());
        }, 5000);
    }
    
    function limparModalNovo() {
        $('#edit_id').val('');
        $('#edit_CodFornImp').val('').prop('disabled', true);
        $('#edit_NomeFornImp').val('').prop('disabled', true);
        $('#edit_CodForn').val('').prop('required', true);
        $('#edit_NomeForn').val('').prop('required', true);
        $('#editModal .modal-title').html('<i class="fas fa-plus-circle"></i> Novo Fornecedor');
        
        // Mudar action para create
        $('#editForm input[name="action"]').val('create');
    }
    
    function restaurarTituloModal() {
        $('#editModal .modal-title').html('<i class="fas fa-edit"></i> Editar Fornecedor');
        $('#editForm input[name="action"]').val('update');
    }
    
    function carregarDocumentos(fornecedorId, fornecedorNome) {
        $('#fornecedorIdDocumentos').val(fornecedorId);
        $('#fornecedorNomeDocumentos').html(`<strong>${fornecedorNome}</strong>`);
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: { action: 'get_documentos', id: fornecedorId },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                if (response.success) {
                    if (response.documentos && response.documentos.length > 0) {
                        let html = '';
                        response.documentos.forEach(doc => {
                            // Formatar a data
                            let dataFormatada = '-';
                            if (doc.Data) {
                                const data = new Date(doc.Data);
                                dataFormatada = data.toLocaleDateString('pt-PT') + ' ' + 
                                            data.toLocaleTimeString('pt-PT', {hour: '2-digit', minute: '2-digit'});
                            }
                            
                            // Badge de certificação
                            let badgeCert = '';
                            switch(doc.Tipo_Certificacao) {
                                case 'FSC':
                                    badgeCert = '<span class="badge-fsc"><i class="fas fa-certificate"></i> FSC</span>';
                                    break;
                                case 'PEFC':
                                    badgeCert = '<span class="badge-pefc"><i class="fas fa-certificate"></i> PEFC</span>';
                                    break;
                                case 'AMBOS':
                                    badgeCert = '<span class="badge-ambos"><i class="fas fa-certificate"></i> FSC+PEFC</span>';
                                    break;
                                default:
                                    badgeCert = '<span class="badge-nenhum"><i class="fas fa-times-circle"></i> Não Certificado</span>';
                            }
                            
                            html += `
                                <div class="documento-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong>${escapeHtml(doc.Num_Talao)}</strong>
                                            <br>
                                            <small>
                                                <i class="fas fa-calendar"></i> ${dataFormatada} |
                                                <i class="fas fa-box"></i> ${escapeHtml(doc.Produto)} |
                                                ${badgeCert}
                                            </small>
                                        </div>
                                        <span class="badge bg-secondary">${doc.Tonelada ? doc.Tonelada + ' t' : '-'}</span>
                                    </div>
                                </div>
                            `;
                        });
                        $('#documentosList').html(html);
                    } else {
                        $('#documentosList').html(`
                            <div class="alert alert-info text-center">
                                <i class="fas fa-info-circle"></i> Nenhum documento encontrado para este fornecedor.
                            </div>
                        `);
                    }
                } else {
                    $('#documentosList').html(`
                        <div class="alert alert-danger text-center">
                            <i class="fas fa-exclamation-triangle"></i> ${response.message}
                        </div>
                    `);
                }
            },
            error: function() {
                $('#documentosList').html(`
                    <div class="alert alert-danger text-center">
                        <i class="fas fa-exclamation-triangle"></i> Erro ao carregar documentos.
                    </div>
                `);
            }
        });
    }
    
    function formatDate(dateString) {
        if (!dateString) return '-';
        const date = new Date(dateString);
        return date.toLocaleDateString('pt-PT') + ' ' + date.toLocaleTimeString('pt-PT', {hour: '2-digit', minute: '2-digit'});
    }
    
    function escapeHtml(text) {
        if (!text) return '';
        return text
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    $(document).ready(function() {
        // Mudar quantidade de registros por página
        $('#porPagina').change(function() {
            var porPagina = $(this).val();
            var url = new URL(window.location.href);
            url.searchParams.set('por_pagina', porPagina);
            url.searchParams.set('pagina', 1);
            window.location.href = url.toString();
        });
        
        // Quando o modal for fechado, restaurar o título
        $('#editModal').on('hidden.bs.modal', function() {
            restaurarTituloModal();
        });
        
        // Botão de editar
        $('.btn-edit').click(function() {
            var id = $(this).data('id');
            
            $.ajax({
                url: 'get_fornecedor.php',
                method: 'GET',
                data: { id: id },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        $('#edit_id').val(data.dados.fornecedorID);
                        $('#edit_CodFornImp').val(data.dados.CodFornImp).prop('disabled', true);
                        $('#edit_NomeFornImp').val(data.dados.NomeFornImp).prop('disabled', true);
                        $('#edit_CodForn').val(data.dados.CodForn);
                        $('#edit_NomeForn').val(data.dados.NomeForn);
                        
                        $('#editModal').modal('show');
                    } else {
                        showToast('Erro!', 'Não foi possível carregar os dados.', 'danger');
                    }
                },
                error: function() {
                    showToast('Erro!', 'Erro ao carregar dados.', 'danger');
                }
            });
        });
        
        // Botão de conversão
        $('.btn-converter-fornecedor').click(function() {
            var id = $(this).data('id');
            var codigo = $(this).data('codigo');
            var nome = $(this).data('nome');
            
            $('#converter_id').val(id);
            $('#converter_original').html(
                `<strong>Código:</strong> ${escapeHtml(codigo)}<br>
                 <strong>Nome:</strong> ${escapeHtml(nome)}`
            );
            $('#converter_CodForn').val(codigo);
            $('#converter_NomeForn').val(nome);
            
            $('#converterModal').modal('show');
        });
        
        // Submeter conversão
        $('#converterForm').submit(function(e) {
            e.preventDefault();
            
            const novoCodigo = $('#converter_CodForn').val().trim();
            const novoNome = $('#converter_NomeForn').val().trim();
            
            if (!novoCodigo) {
                showToast('Erro!', 'Novo código é obrigatório', 'danger');
                return false;
            }
            
            if (!novoNome) {
                showToast('Erro!', 'Novo nome é obrigatório', 'danger');
                return false;
            }
            
            $('.loading').show();
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: $(this).serialize(),
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        $('#converterModal').modal('hide');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao converter fornecedor.', 'danger');
                }
            });
        });
        
        // Botão de documentos
        $('.btn-documentos').click(function() {
            var id = $(this).data('id');
            var nome = $(this).data('nome');
            carregarDocumentos(id, nome);
            $('#documentosModal').modal('show');
        });
        
        // Submeter edição/criação
        $('#editForm').submit(function(e) {
            e.preventDefault();
            
            // Validação
            const codigo = $('#edit_CodForn').val().trim();
            const nome = $('#edit_NomeForn').val().trim();
            
            if (!codigo) {
                showToast('Erro!', 'Código do fornecedor é obrigatório', 'danger');
                return false;
            }
            
            if (!nome) {
                showToast('Erro!', 'Nome do fornecedor é obrigatório', 'danger');
                return false;
            }
            
            $('.loading').show();
            
            // Determinar se é criação ou edição
            const id = $('#edit_id').val();
            let action = $('#editForm input[name="action"]').val();
            
            if (!id || id === '') {
                action = 'create';
            }
            
            // Adicionar action ao formulário
            const formData = $(this).serialize() + '&action=' + action;
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: formData,
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    $('.loading').hide();
                    
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        $('#editModal').modal('hide');
                        setTimeout(() => location.reload(), 1500);
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    $('.loading').hide();
                    showToast('Erro!', 'Erro ao salvar as alterações.', 'danger');
                }
            });
        });
        
        // Desativar fornecedor
        $('.btn-delete').click(function() {
            var id = $(this).data('id');
            var nome = $(this).data('nome');
            
            if (confirm(`Tem certeza que deseja desativar o fornecedor "${nome}"?`)) {
                $('.loading').show();
                
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: { action: 'delete', id: id },
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    success: function(response) {
                        $('.loading').hide();
                        if (response.success) {
                            showToast('Sucesso!', response.message, 'success');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            showToast('Erro!', response.message, 'danger');
                        }
                    },
                    error: function() {
                        $('.loading').hide();
                        showToast('Erro!', 'Erro ao desativar fornecedor.', 'danger');
                    }
                });
            }
        });
        
        // Reativar fornecedor
        $('.btn-reativar').click(function() {
            var id = $(this).data('id');
            
            if (confirm('Tem certeza que deseja reativar este fornecedor?')) {
                $('.loading').show();
                
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: { action: 'reativar', id: id },
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    success: function(response) {
                        $('.loading').hide();
                        if (response.success) {
                            showToast('Sucesso!', response.message, 'success');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            showToast('Erro!', response.message, 'danger');
                        }
                    },
                    error: function() {
                        $('.loading').hide();
                        showToast('Erro!', 'Erro ao reativar fornecedor.', 'danger');
                    }
                });
            }
        });
    });
    </script>
</body>
</html>