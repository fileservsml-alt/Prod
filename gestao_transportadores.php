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

// Função para buscar transportadores com paginação
function buscarTransportadores($link, $filtro = '', $pagina = 1, $por_pagina = 50) {
    $offset = ($pagina - 1) * $por_pagina;
    
    $where_conditions = [];
    $params = [];
    $types = "";
    
    if (!empty($filtro)) {
        $where_conditions[] = "(Nome LIKE ?)";
        $search = "%$filtro%";
        $params = array_merge($params, [$search]);
        $types .= "s";
    }
    
    $where_clause = empty($where_conditions) ? "" : "WHERE " . implode(" AND ", $where_conditions);
    
    // Total de registros
    $count_sql = "SELECT COUNT(*) as total FROM tbltransportadores $where_clause";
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
    $sql = "SELECT * FROM tbltransportadores $where_clause ORDER BY Nome ASC LIMIT ? OFFSET ?";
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
            if (empty($_POST['Nome'])) {
                throw new Exception('Nome do transportador é obrigatório');
            }
            
            // Verificar se o nome já existe
            $check = $link->prepare("SELECT TransporteID FROM tbltransportadores WHERE Nome = ?");
            $check->bind_param("s", $_POST['Nome']);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Nome do transportador já existe no sistema');
            }
            
            $sql = "INSERT INTO tbltransportadores (Nome, created_by, created_at) 
                    VALUES (?, ?, NOW())";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("ss", 
                $_POST['Nome'],
                $_SESSION['username']
            );
            
            if ($stmt->execute()) {
                $novoId = $stmt->insert_id;
                echo json_encode(['success' => true, 'message' => 'Transportador criado com sucesso!', 'id' => $novoId]);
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
            if (empty($_POST['Nome'])) {
                throw new Exception('Nome do transportador é obrigatório');
            }
            
            // Verificar se o nome já existe (excluindo o atual)
            $check = $link->prepare("SELECT TransporteID FROM tbltransportadores WHERE Nome = ? AND TransporteID != ?");
            $check->bind_param("si", $_POST['Nome'], $id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception('Nome do transportador já existe em outro registro');
            }
            
            $sql = "UPDATE tbltransportadores 
                    SET Nome = ?, edited_by = ?, edited_at = NOW() 
                    WHERE TransporteID = ?";
            
            $stmt = $link->prepare($sql);
            $stmt->bind_param("ssi", 
                $_POST['Nome'],
                $_SESSION['username'],
                $id
            );
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Transportador atualizado com sucesso!']);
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
            
            // Verificar se o transportador tem alguma associação (opcional)
            // Adicione aqui verificações com outras tabelas se necessário
            
            $stmt = $link->prepare("DELETE FROM tbltransportadores WHERE TransporteID = ?");
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Transportador excluído com sucesso!']);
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
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;

// Buscar transportadores com paginação
$resultado = buscarTransportadores($link, $filtro, $pagina, $registros_por_pagina);
$transportadores = $resultado['dados'];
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
    <title>Gestão de Transportadores</title>
    <style>
        .table-wrapper {
            text-align: center;
        }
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
        .badge-info {
            background-color: #17a2b8;
            color: white;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 11px;
        }
            .table-container { display: inline-block; width: auto; min-width: 25%; max-width: 50%; margin: 0 auto; }
        .table-container .table { width: auto; min-width: 100%; }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    
    <div class="main-container">
        <div class="container-fluid">
            <!-- Cabeçalho -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="fas fa-truck"></i> Gestão de Transportadores</h2>
                    <p class="text-muted mb-0">Cadastro e gestão de empresas transportadoras</p>
                </div>
                <div>
                    <button class="btn btn-success btn-lg" id="btnNovoRegistro">
                        <i class="fas fa-plus-circle"></i> Novo Transportador
                    </button>
                </div>
            </div>
            
            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label">Buscar Transportador</label>
                        <input type="text" class="form-control" name="search" 
                               placeholder="Nome do transportador..." 
                               value="<?php echo htmlspecialchars($filtro); ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-success w-100 me-2">
                            <i class="fas fa-search"></i> Buscar
                        </button>
                        <a href="?pagina=1" class="btn btn-secondary w-100">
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
             <div class="text-center">
                <div class="table-container" style="display: inline-block; width: auto;">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Nome do Transportador</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($transportadores && $transportadores->num_rows > 0): ?>
                                    <?php while ($row = $transportadores->fetch_assoc()): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($row['Nome']); ?></strong></td>
                                            <td>
                                                <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['TransporteID']; ?>">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <button class="btn btn-sm btn-danger btn-delete" data-id="<?php echo $row['TransporteID']; ?>" data-nome="<?php echo htmlspecialchars($row['Nome']); ?>">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">
                                            <i class="fas fa-inbox fa-2x"></i><br>
                                            Nenhum transportador encontrado.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Paginação -->
            <?php if ($total_paginas > 1): ?>
            <nav aria-label="Navegação de páginas">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&pagina=1">
                            <i class="fas fa-angle-double-left"></i>
                        </a>
                    </li>
                    
                    <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&pagina=<?php echo $pagina_atual - 1; ?>">
                            <i class="fas fa-angle-left"></i>
                        </a>
                    </li>
                    
                    <?php
                    $inicio = max(1, $pagina_atual - 2);
                    $fim = min($total_paginas, $pagina_atual + 2);
                    
                    if ($inicio > 1) {
                        echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($filtro) . '&pagina=1">1</a></li>';
                        if ($inicio > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }
                    
                    for ($i = $inicio; $i <= $fim; $i++) {
                        $active = $i == $pagina_atual ? 'active' : '';
                        echo '<li class="page-item ' . $active . '">
                                <a class="page-link" href="?search=' . urlencode($filtro) . '&pagina=' . $i . '">' . $i . '</a>
                              </li>';
                    }
                    
                    if ($fim < $total_paginas) {
                        if ($fim < $total_paginas - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($filtro) . '&pagina=' . $total_paginas . '">' . $total_paginas . '</a></li>';
                    }
                    ?>
                    
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&pagina=<?php echo $pagina_atual + 1; ?>">
                            <i class="fas fa-angle-right"></i>
                        </a>
                    </li>
                    
                    <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?search=<?php echo urlencode($filtro); ?>&pagina=<?php echo $total_paginas; ?>">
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
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar Transportador</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit_id">
                        
                        <div class="form-section">
                            <h6><i class="fas fa-truck"></i> Dados do Transportador</h6>
                            <div class="mb-3">
                                <label class="form-label">Nome do Transportador *</label>
                                <input type="text" class="form-control" name="Nome" id="edit_Nome" required 
                                       placeholder="Ex: Transportadora XPTO Ltda">
                                <small class="text-muted">Nome completo da empresa transportadora</small>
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
        $('#edit_Nome').val('');
        $('#editModal .modal-title').html('<i class="fas fa-plus-circle"></i> Novo Transportador');
        
        // Mudar action para create
        $('#editForm input[name="action"]').val('create');
    }
    
    function restaurarTituloModal() {
        $('#editModal .modal-title').html('<i class="fas fa-edit"></i> Editar Transportador');
        $('#editForm input[name="action"]').val('update');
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
        
        // Botão de editar - Buscar dados via AJAX
        $('.btn-edit').click(function() {
            var id = $(this).data('id');
            
            $.ajax({
                url: 'get_transportador.php',
                method: 'GET',
                data: { id: id },
                dataType: 'json',
                success: function(data) {
                    if (data.success) {
                        $('#edit_id').val(data.dados.TransporteID);
                        $('#edit_Nome').val(data.dados.Nome);
                        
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
        
        // Submeter edição/criação
        $('#editForm').submit(function(e) {
            e.preventDefault();
            
            // Validação
            const nome = $('#edit_Nome').val().trim();
            
            if (!nome) {
                showToast('Erro!', 'Nome do transportador é obrigatório', 'danger');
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
        
        // Excluir transportador
        $('.btn-delete').click(function() {
            var id = $(this).data('id');
            var nome = $(this).data('nome');
            
            if (confirm(`Tem certeza que deseja excluir o transportador "${nome}"?\nEsta ação não poderá ser desfeita.`)) {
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
                        showToast('Erro!', 'Erro ao excluir transportador.', 'danger');
                    }
                });
            }
        });
    });
    </script>
</body>
</html>