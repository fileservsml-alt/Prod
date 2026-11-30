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

// Função para buscar clientes com paginação
function buscarClientes($link, $filtro = '', $estado = '', $pagina = 1, $por_pagina = 50) {
    $offset = ($pagina - 1) * $por_pagina;
    
    $where_conditions = [];
    $params = [];
    $types = "";
    
    if (!empty($filtro)) {
        $where_conditions[] = "(Codigo LIKE ? OR Nome LIKE ? OR Abreviado LIKE ? OR Certificado LIKE ?)";
        $search = "%$filtro%";
        $params = array_merge($params, [$search, $search, $search, $search]);
        $types .= "ssss";
    }
    
    if ($estado !== '' && $estado !== 'todos') {
        $where_conditions[] = "Estado = ?";
        $params[] = intval($estado);
        $types .= "i";
    }
    
    $where_clause = empty($where_conditions) ? "" : "WHERE " . implode(" AND ", $where_conditions);
    
    // Total de registros
    $count_sql = "SELECT COUNT(*) as total FROM tblclientes $where_clause";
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
    $sql = "SELECT * FROM tblclientes $where_clause ORDER BY Nome ASC LIMIT ? OFFSET ?";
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
    
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        try {
            // Validar campos obrigatórios
            if (empty($_POST['Codigo'])) {
                throw new Exception('Código do cliente é obrigatório');
            }
            if (empty($_POST['Nome'])) {
                throw new Exception('Nome do cliente é obrigatório');
            }
            
            // Verificar se o código já existe
            $check = $link->prepare("SELECT ClienteID FROM tblclientes WHERE Codigo = ?");
            $check->bind_param("s", $_POST['Codigo']);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Código de cliente já existe no sistema');
            }
            
            // Verificar se o nome já existe
            $check = $link->prepare("SELECT ClienteID FROM tblclientes WHERE Nome = ?");
            $check->bind_param("s", $_POST['Nome']);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Nome do cliente já existe no sistema');
            }
            
            $sql = "INSERT INTO tblclientes (Codigo, Nome, Abreviado, Certificado, Estado, Created_by, Created_at) 
                    VALUES (?, ?, ?, ?, 1, ?, NOW())";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("sssss", 
                $_POST['Codigo'],
                $_POST['Nome'],
                $_POST['Abreviado'],
                $_POST['Certificado'],
                $_SESSION['username']
            );
            
            if ($stmt->execute()) {
                $novoId = $stmt->insert_id;
                echo json_encode(['success' => true, 'message' => 'Cliente criado com sucesso!', 'id' => $novoId]);
            } else {
                throw new Exception($stmt->error);
            }
            
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        try {
            $id = $_POST['id'];
            
            // Validar campos obrigatórios
            if (empty($_POST['Codigo'])) {
                throw new Exception('Código do cliente é obrigatório');
            }
            if (empty($_POST['Nome'])) {
                throw new Exception('Nome do cliente é obrigatório');
            }
            
            // Verificar se o código já existe (excluindo o atual)
            $check = $link->prepare("SELECT ClienteID FROM tblclientes WHERE Codigo = ? AND ClienteID != ?");
            $check->bind_param("si", $_POST['Codigo'], $id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Código de cliente já existe em outro registro');
            }
            
            // Verificar se o nome já existe (excluindo o atual)
            $check = $link->prepare("SELECT ClienteID FROM tblclientes WHERE Nome = ? AND ClienteID != ?");
            $check->bind_param("si", $_POST['Nome'], $id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Nome do cliente já existe em outro registro');
            }
            
            $sql = "UPDATE tblclientes 
                    SET Codigo = ?, Nome = ?, Abreviado = ?, Certificado = ?, Edited_by = ?, Edited_at = NOW() 
                    WHERE ClienteID = ?";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("sssssi", 
                $_POST['Codigo'],
                $_POST['Nome'],
                $_POST['Abreviado'],
                $_POST['Certificado'],
                $_SESSION['username'],
                $id
            );
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Cliente atualizado com sucesso!']);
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
            
            // Verificar se o cliente tem locais de descarga associados
            $check = $link->prepare("SELECT COUNT(*) as total FROM tbldescargas WHERE Cliente = ? AND Estado = 1");
            $check->bind_param("i", $id);
            $check->execute();
            $result = $check->get_result();
            $total_descargas = $result->fetch_assoc()['total'];
            
            if ($total_descargas > 0) {
                // Desativar os locais de descarga também
                $update_descargas = $link->prepare("UPDATE tbldescargas SET Estado = 0, Edited_by = ?, Edited_at = NOW() WHERE Cliente = ?");
                $update_descargas->bind_param("si", $_SESSION['username'], $id);
                $update_descargas->execute();
            }
            
            $stmt = $link->prepare("UPDATE tblclientes SET Estado = 0, Canceled_by = ?, Canceled_at = NOW() WHERE ClienteID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Cliente desativado com sucesso!']);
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
            
            $stmt = $link->prepare("UPDATE tblclientes SET Estado = 1, Edited_by = ?, Edited_at = NOW() WHERE ClienteID = ?");
            $stmt->bind_param("si", $_SESSION['username'], $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Cliente reativado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'get_descargas') {
        try {
            $id = $_POST['id'];
            
            $sql = "SELECT DescargasID, Local FROM tbldescargas WHERE Cliente = ? AND Estado = 1 ORDER BY Local ASC";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $descargas = [];
            while ($row = $result->fetch_assoc()) {
                $descargas[] = $row;
            }
            
            echo json_encode(['success' => true, 'descargas' => $descargas]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'add_descarga') {
        try {
            $cliente_id = $_POST['cliente_id'];
            $local = trim($_POST['local']);
            
            if (empty($local)) {
                throw new Exception('O local de descarga não pode estar vazio');
            }
            
            // Verificar se já existe
            $check = $link->prepare("SELECT DescargasID FROM tbldescargas WHERE Cliente = ? AND Local = ? AND Estado = 1");
            $check->bind_param("is", $cliente_id, $local);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Este local de descarga já está cadastrado para este cliente');
            }
            
            $sql = "INSERT INTO tbldescargas (Local, Cliente, Estado, Created_by, Created_at) VALUES (?, ?, 1, ?, NOW())";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("sis", $local, $cliente_id, $_SESSION['username']);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Local de descarga adicionado com sucesso!']);
            } else {
                throw new Exception($stmt->error);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if (isset($_POST['action']) && $_POST['action'] === 'remove_descarga') {
        try {
            $descarga_id = $_POST['descarga_id'];
            
            $sql = "UPDATE tbldescargas SET Estado = 0, Edited_by = ?, Edited_at = NOW() WHERE DescargasID = ?";
            $stmt = $link->prepare($sql);
            $stmt->bind_param("si", $_SESSION['username'], $descarga_id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Local de descarga removido com sucesso!']);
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

// Buscar clientes com paginação
$resultado = buscarClientes($link, $filtro, $estado, $pagina, $registros_por_pagina);
$clientes = $resultado['dados'];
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
    <title>Gestão de Clientes</title>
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
            border-left: 4px solid #007bff;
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
        .badge-fsc {
            background-color: #1b4332;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-pefc {
            background-color: #2d6a4f;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-ambos {
            background: linear-gradient(135deg, #1b4332 0%, #2d6a4f 100%);
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-nenhum {
            background-color: #6c757d;
            color: white;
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
            background-color: #007bff;
            border-color: #007bff;
        }
        .modal-title i {
            margin-right: 8px;
        }
        .descarga-item {
            background: var(--superficie-2);
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 5px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .descarga-item span {
            flex: 1;
        }
        .btn-remove-descarga {
            margin-left: 10px;
        }
        .descarga-list {
            max-height: 300px;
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
                    <h2><i class="fas fa-users"></i> Gestão de Clientes</h2>
                    <p class="text-muted mb-0">Cadastro e gestão de clientes e seus locais de descarga</p>
                </div>
                <div>
                    <button class="btn btn-success btn-lg" id="btnNovoRegistro">
                        <i class="fas fa-plus-circle"></i> Novo Cliente
                    </button>
                </div>
            </div>
            
            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label">Buscar</label>
                        <input type="text" class="form-control" name="search" 
                               placeholder="Código, Nome, Abreviado ou Certificação..." 
                               value="<?php echo htmlspecialchars($filtro); ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Certificação</label>
                        <select class="form-select" name="certificado">
                            <option value="">Todos</option>
                            <option value="FSC" <?php echo isset($_GET['certificado']) && $_GET['certificado'] == 'FSC' ? 'selected' : ''; ?>>FSC</option>
                            <option value="PEFC" <?php echo isset($_GET['certificado']) && $_GET['certificado'] == 'PEFC' ? 'selected' : ''; ?>>PEFC</option>
                            <option value="AMBOS" <?php echo isset($_GET['certificado']) && $_GET['certificado'] == 'AMBOS' ? 'selected' : ''; ?>>Ambos</option>
                            <option value="NENHUM" <?php echo isset($_GET['certificado']) && $_GET['certificado'] == 'NENHUM' ? 'selected' : ''; ?>>Nenhum</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Estado</label>
                        <select class="form-select" name="estado">
                            <option value="1" <?php echo $estado == '1' ? 'selected' : ''; ?>>Ativos</option>
                            <option value="0" <?php echo $estado == '0' ? 'selected' : ''; ?>>Inativos</option>
                            <option value="todos" <?php echo $estado == 'todos' ? 'selected' : ''; ?>>Todos</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100 me-2">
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
                                <th>Código</th>
                                <th>Nome do Cliente</th>
                                <th>Abreviado</th>
                                <th>Certificação</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($clientes && $clientes->num_rows > 0): ?>
                                <?php while ($row = $clientes->fetch_assoc()): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($row['Codigo']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($row['Nome']); ?></td>
                                        <td><?php echo htmlspecialchars($row['Abreviado']); ?></td>
                                        <td>
                                            <?php 
                                            $certificado = $row['Certificado'] ?? 'NENHUM';
                                            switch($certificado):
                                                case 'FSC': ?>
                                                    <span class="badge-fsc"><i class="fas fa-certificate"></i> FSC</span>
                                                <?php break; ?>
                                                <?php case 'PEFC': ?>
                                                    <span class="badge-pefc"><i class="fas fa-certificate"></i> PEFC</span>
                                                <?php break; ?>
                                                <?php case 'AMBOS': ?>
                                                    <span class="badge-ambos"><i class="fas fa-certificate"></i> FSC + PEFC</span>
                                                <?php break; ?>
                                                <?php default: ?>
                                                    <span class="badge-nenhum"><i class="fas fa-times-circle"></i> Não Certificado</span>
                                            <?php endswitch; ?>
                                        </td>
                                        <td>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <span class="badge-active"><i class="fas fa-check-circle"></i> Ativo</span>
                                            <?php else: ?>
                                                <span class="badge-inactive"><i class="fas fa-times-circle"></i> Inativo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['ClienteID']; ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn btn-sm btn-info btn-descargas" data-id="<?php echo $row['ClienteID']; ?>" data-nome="<?php echo htmlspecialchars($row['Nome']); ?>">
                                                <i class="fas fa-map-marker-alt"></i>
                                            </button>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <button class="btn btn-sm btn-danger btn-delete" data-id="<?php echo $row['ClienteID']; ?>" data-nome="<?php echo htmlspecialchars($row['Nome']); ?>">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-success btn-reativar" data-id="<?php echo $row['ClienteID']; ?>">
                                                    <i class="fas fa-undo"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhum cliente encontrado.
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
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar Cliente</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit_id">
                        
                        <div class="form-section">
                            <h6><i class="fas fa-building"></i> Dados do Cliente</h6>
                            <div class="mb-3">
                                <label class="form-label">Código do Cliente *</label>
                                <input type="text" class="form-control" name="Codigo" id="edit_Codigo" required>
                                <small class="text-muted">Código único de identificação do cliente</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Nome do Cliente *</label>
                                <input type="text" class="form-control" name="Nome" id="edit_Nome" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Nome Abreviado</label>
                                <input type="text" class="form-control" name="Abreviado" id="edit_Abreviado">
                                <small class="text-muted">Nome abreviado para uso em relatórios</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Certificação *</label>
                                <select class="form-control" name="Certificado" id="edit_Certificado" required>
                                    <option value="NENHUM">Não Certificado</option>
                                    <option value="FSC">FSC</option>
                                    <option value="PEFC">PEFC</option>
                                    <option value="AMBOS">FSC + PEFC (Ambos)</option>
                                </select>
                                <small class="text-muted">Indica se o cliente recebe produtos certificados</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de Locais de Descarga -->
    <div class="modal fade" id="descargaModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-map-marker-alt"></i> Locais de Descarga</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6 id="clienteNomeDescarga"></h6>
                    <input type="hidden" id="clienteIdDescarga">
                    
                    <div class="mb-3">
                        <label class="form-label">Adicionar novo local</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="novaDescarga" placeholder="Ex: Porto de Lisboa, Terminal A...">
                            <button class="btn btn-primary" id="btnAddDescarga">
                                <i class="fas fa-plus"></i> Adicionar
                            </button>
                        </div>
                    </div>
                    
                    <hr>
                    <label class="form-label">Locais cadastrados</label>
                    <div id="descargaList" class="descarga-list">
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
    <div class="loading"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>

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
        $('#edit_Codigo').val('');
        $('#edit_Nome').val('');
        $('#edit_Abreviado').val('');
        $('#edit_Certificado').val('NENHUM');
        $('#editModal .modal-title').html('<i class="fas fa-plus-circle"></i> Novo Cliente');
        
        // Mudar action para create
        $('#editForm input[name="action"]').val('create');
    }
    
    function restaurarTituloModal() {
        $('#editModal .modal-title').html('<i class="fas fa-edit"></i> Editar Cliente');
        $('#editForm input[name="action"]').val('update');
    }
    
    function carregarDescargas(clienteId, clienteNome) {
        $('#clienteIdDescarga').val(clienteId);
        $('#clienteNomeDescarga').html(`<strong>${clienteNome}</strong>`);
        
        $.ajax({
            url: window.location.href,
            method: 'POST',
            data: { action: 'get_descargas', id: clienteId },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                if (response.success) {
                    if (response.descargas.length > 0) {
                        let html = '';
                        response.descargas.forEach(desc => {
                            html += `
                                <div class="descarga-item">
                                    <span><i class="fas fa-map-pin text-info"></i> ${escapeHtml(desc.Local)}</span>
                                    <button class="btn btn-sm btn-warning btn-remove-descarga" data-id="${desc.DescargasID}">
                                        <i class="fas fa-trash"></i> Remover
                                    </button>
                                </div>
                            `;
                        });
                        $('#descargaList').html(html);
                        
                        // Adicionar eventos aos botões de remover
                        $('.btn-remove-descarga').click(function() {
                            const descargaId = $(this).data('id');
                            removerDescarga(descargaId, clienteId);
                        });
                    } else {
                        $('#descargaList').html(`
                            <div class="alert alert-info text-center">
                                <i class="fas fa-info-circle"></i> Nenhum local de descarga cadastrado.
                            </div>
                        `);
                    }
                } else {
                    $('#descargaList').html(`
                        <div class="alert alert-danger text-center">
                            <i class="fas fa-exclamation-triangle"></i> ${response.message}
                        </div>
                    `);
                }
            },
            error: function() {
                $('#descargaList').html(`
                    <div class="alert alert-danger text-center">
                        <i class="fas fa-exclamation-triangle"></i> Erro ao carregar locais de descarga.
                    </div>
                `);
            }
        });
    }
    
    function removerDescarga(descargaId, clienteId) {
        if (confirm('Tem certeza que deseja remover este local de descarga?')) {
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'remove_descarga', descarga_id: descargaId },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        // Recarregar a lista
                        carregarDescargas(clienteId, $('#clienteNomeDescarga').text());
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    showToast('Erro!', 'Erro ao remover local de descarga.', 'danger');
                }
            });
        }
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
        
        // Botão Novo Registro
        $('#btnNovoRegistro').click(function() {
            limparModalNovo();
            $('#editModal').modal('show');
        });
        
        // Quando o modal for fechado, restaurar o título
        $('#editModal').on('hidden.bs.modal', function() {
            restaurarTituloModal();
        });
        
        // Botão de editar
        $('.btn-edit').click(function() {
            var id = $(this).data('id');
            
            $.ajax({
                url: 'get_cliente.php',
                method: 'GET',
                data: { id: id },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        $('#edit_id').val(data.dados.ClienteID);
                        $('#edit_Codigo').val(data.dados.Codigo);
                        $('#edit_Nome').val(data.dados.Nome);
                        $('#edit_Abreviado').val(data.dados.Abreviado);
                        $('#edit_Certificado').val(data.dados.Certificado || 'NENHUM');
                        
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
        
        // Botão de locais de descarga
        $('.btn-descargas').click(function() {
            var id = $(this).data('id');
            var nome = $(this).data('nome');
            carregarDescargas(id, nome);
            $('#descargaModal').modal('show');
        });
        
        // Adicionar descarga
        $('#btnAddDescarga').click(function() {
            const clienteId = $('#clienteIdDescarga').val();
            const local = $('#novaDescarga').val().trim();
            
            if (!local) {
                showToast('Atenção!', 'Informe o local de descarga', 'warning');
                return;
            }
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: { action: 'add_descarga', cliente_id: clienteId, local: local },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function(response) {
                    if (response.success) {
                        showToast('Sucesso!', response.message, 'success');
                        $('#novaDescarga').val('');
                        // Recarregar a lista
                        carregarDescargas(clienteId, $('#clienteNomeDescarga').text());
                    } else {
                        showToast('Erro!', response.message, 'danger');
                    }
                },
                error: function() {
                    showToast('Erro!', 'Erro ao adicionar local de descarga.', 'danger');
                }
            });
        });
        
        // Permitir adicionar com Enter
        $('#novaDescarga').keypress(function(e) {
            if (e.which === 13) {
                $('#btnAddDescarga').click();
            }
        });
        
        // Submeter edição/criação
        $('#editForm').submit(function(e) {
            e.preventDefault();
            
            // Validação
            const codigo = $('#edit_Codigo').val().trim();
            const nome = $('#edit_Nome').val().trim();
            const certificado = $('#edit_Certificado').val();
            
            if (!codigo) {
                showToast('Erro!', 'Código do cliente é obrigatório', 'danger');
                return false;
            }
            
            if (!nome) {
                showToast('Erro!', 'Nome do cliente é obrigatório', 'danger');
                return false;
            }
            
            if (!certificado) {
                showToast('Erro!', 'Certificação é obrigatória', 'danger');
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
        
        // Desativar cliente
        $('.btn-delete').click(function() {
            var id = $(this).data('id');
            var nome = $(this).data('nome');
            
            if (confirm(`Tem certeza que deseja desativar o cliente "${nome}"?\nOs locais de descarga também serão desativados.`)) {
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
                        showToast('Erro!', 'Erro ao desativar cliente.', 'danger');
                    }
                });
            }
        });
        
        // Reativar cliente
        $('.btn-reativar').click(function() {
            var id = $(this).data('id');
            
            if (confirm('Tem certeza que deseja reativar este cliente?')) {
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
                        showToast('Erro!', 'Erro ao reativar cliente.', 'danger');
                    }
                });
            }
        });
    });
    </script>
</body>
</html>