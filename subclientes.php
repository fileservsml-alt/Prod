<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Verificar se o usuário está logado
if (!isset($_SESSION['username'])) {
    $_SESSION['username'] = 'Sistema';
}

error_log("=== INÍCIO DA REQUISIÇÃO SUBCLIENTES ===");
error_log("POST recebido: " . print_r($_POST, true));

// Configuração de paginação
$registros_por_pagina = isset($_GET['por_pagina']) ? intval($_GET['por_pagina']) : 20;

/**
 * Busca subclientes com filtros e paginação
 */
function buscarSubclientes($link, $filtros = [], $pagina = 1, $por_pagina = 20)
{
    $offset = ($pagina - 1) * $por_pagina;
    $where_conditions = ["Estado = 1"];
    $params = [];
    $types = "";

    // Aplicar filtros
    if (!empty($filtros['codigo'])) {
        $where_conditions[] = "Codigo LIKE ?";
        $params[] = "%" . $filtros['codigo'] . "%";
        $types .= "s";
    }

    if (!empty($filtros['nome'])) {
        $where_conditions[] = "Nome LIKE ?";
        $params[] = "%" . $filtros['nome'] . "%";
        $types .= "s";
    }

    if (isset($filtros['estado']) && $filtros['estado'] !== 'todos') {
        $where_conditions = array_filter($where_conditions, function($cond) {
            return strpos($cond, "Estado = 1") === false;
        });
        $where_conditions[] = "Estado = ?";
        $params[] = intval($filtros['estado']);
        $types .= "i";
    }

    $where_clause = empty($where_conditions) ? "" : "WHERE " . implode(" AND ", $where_conditions);

    // Query principal
    $sql = "SELECT 
                subclienteID, Codigo, Nome, Estado, 
                Created_by, Created_at, Edited_by, Edited_at, Canceled_by, Canceled_at
            FROM tblclientes_subprodutos
            $where_clause
            ORDER BY Codigo ASC
            LIMIT ? OFFSET ?";

    // Query de contagem
    $count_sql = "SELECT COUNT(*) as total FROM tblclientes_subprodutos $where_clause";

    // Executar contagem
    $total_registros = 0;
    if (count($params) > 0) {
        $count_stmt = $link->prepare($count_sql);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_registros = $count_stmt->get_result()->fetch_assoc()['total'];
        $count_stmt->close();
        $params[] = $por_pagina;
        $params[] = $offset;
        $types .= "ii";
    } else {
        $result = $link->query($count_sql);
        $total_registros = $result->fetch_assoc()['total'];
        $params = [$por_pagina, $offset];
        $types = "ii";
    }

    // Executar query principal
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

// ============================================
// Buscar dados para filtros
// ============================================

// Buscar todos os subclientes ativos para o select
$subclientesAtivos = $link->query("SELECT subclienteID, Codigo, Nome FROM tblclientes_subprodutos WHERE Estado = 1 ORDER BY Codigo");
$todosSubclientes = $subclientesAtivos ? $subclientesAtivos->fetch_all(MYSQLI_ASSOC) : [];

// ============================================
// Processar requisições AJAX
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');

    // Criar novo subcliente
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        try {
            // Validação dos campos
            $codigo = trim($_POST['Codigo'] ?? '');
            $nome = trim($_POST['Nome'] ?? '');
            
            if (empty($codigo)) {
                throw new Exception("Código é obrigatório");
            }
            if (strlen($codigo) > 5) {
                throw new Exception("Código não pode ter mais que 5 caracteres");
            }
            if (empty($nome)) {
                throw new Exception("Nome é obrigatório");
            }
            if (strlen($nome) > 20) {
                throw new Exception("Nome não pode ter mais que 20 caracteres");
            }
            
            // Verificar se código já existe
            $check = $link->prepare("SELECT subclienteID FROM tblclientes_subprodutos WHERE Codigo = ?");
            $check->bind_param("s", $codigo);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception("Código '{$codigo}' já está em uso");
            }
            
            $link->begin_transaction();
            
            $stmt = $link->prepare("INSERT INTO tblclientes_subprodutos 
                (Codigo, Nome, Estado, Created_by, Created_at, Edited_by, Edited_at)
                VALUES (?, ?, 1, ?, NOW(), ?, NOW())");
            
            if (!$stmt) {
                throw new Exception("Erro na preparação: " . $link->error);
            }
            
            $stmt->bind_param("ssss", $codigo, $nome, $_SESSION['username'], $_SESSION['username']);
            
            if (!$stmt->execute()) {
                throw new Exception("Erro ao criar subcliente: " . $stmt->error);
            }
            
            $subclienteId = $stmt->insert_id;
            
            $link->commit();
            
            echo json_encode(['success' => true, 'message' => "Subcliente criado com sucesso! ID: {$subclienteId}"]);
        } catch (Exception $e) {
            $link->rollback();
            error_log("Erro na criação do subcliente: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Cancelar subcliente (soft delete)
    if (isset($_POST['action']) && $_POST['action'] === 'cancel') {
        try {
            $id = intval($_POST['id']);
            
            // Buscar dados do subcliente
            $stmt = $link->prepare("SELECT * FROM tblclientes_subprodutos WHERE subclienteID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $subcliente = $stmt->get_result()->fetch_assoc();
            
            if (!$subcliente) {
                throw new Exception("Subcliente não encontrado");
            }
            
            if ($subcliente['Estado'] == 0) {
                throw new Exception("Subcliente já está cancelado");
            }
            
            $link->begin_transaction();
            
            // Marcar como cancelado
            $update = $link->prepare("UPDATE tblclientes_subprodutos SET Estado = 0, Canceled_by = ?, Canceled_at = NOW() WHERE subclienteID = ?");
            $update->bind_param("si", $_SESSION['username'], $id);
            
            if (!$update->execute()) {
                throw new Exception("Erro ao cancelar subcliente: " . $update->error);
            }
            
            $link->commit();
            
            echo json_encode(['success' => true, 'message' => 'Subcliente cancelado com sucesso!']);
        } catch (Exception $e) {
            $link->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Editar subcliente
    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        try {
            $id = intval($_POST['id']);
            $novoCodigo = trim($_POST['Codigo']);
            $novoNome = trim($_POST['Nome']);
            
            if (empty($novoCodigo)) {
                throw new Exception("Código é obrigatório");
            }
            if (strlen($novoCodigo) > 5) {
                throw new Exception("Código não pode ter mais que 5 caracteres");
            }
            if (empty($novoNome)) {
                throw new Exception("Nome é obrigatório");
            }
            if (strlen($novoNome) > 20) {
                throw new Exception("Nome não pode ter mais que 20 caracteres");
            }
            
            // Verificar se código já existe (excluindo o próprio)
            $check = $link->prepare("SELECT subclienteID FROM tblclientes_subprodutos WHERE Codigo = ? AND subclienteID != ?");
            $check->bind_param("si", $novoCodigo, $id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                throw new Exception("Código '{$novoCodigo}' já está em uso");
            }
            
            // Buscar dados atuais
            $stmt = $link->prepare("SELECT * FROM tblclientes_subprodutos WHERE subclienteID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $subclienteAtual = $stmt->get_result()->fetch_assoc();
            
            if (!$subclienteAtual) {
                throw new Exception("Subcliente não encontrado");
            }
            
            $link->begin_transaction();
            
            // Atualizar subcliente
            $update = $link->prepare("UPDATE tblclientes_subprodutos SET Codigo = ?, Nome = ?, Edited_by = ?, Edited_at = NOW() WHERE subclienteID = ?");
            $update->bind_param("sssi", $novoCodigo, $novoNome, $_SESSION['username'], $id);
            
            if (!$update->execute()) {
                throw new Exception("Erro ao atualizar subcliente: " . $update->error);
            }
            
            $link->commit();
            
            echo json_encode(['success' => true, 'message' => 'Subcliente atualizado com sucesso!']);
        } catch (Exception $e) {
            $link->rollback();
            error_log("ERRO NA EDIÇÃO: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    // Buscar subcliente específico para edição
    if (isset($_POST['action']) && $_POST['action'] === 'get') {
        try {
            $id = intval($_POST['id']);
            
            $stmt = $link->prepare("SELECT subclienteID, Codigo, Nome, Estado FROM tblclientes_subprodutos WHERE subclienteID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $subcliente = $stmt->get_result()->fetch_assoc();
            
            if ($subcliente) {
                echo json_encode(['success' => true, 'data' => $subcliente]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Subcliente não encontrado']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// ============================================
// Parâmetros de filtro
// ============================================

$filtro_codigo = isset($_GET['codigo']) ? $_GET['codigo'] : '';
$filtro_nome = isset($_GET['nome']) ? $_GET['nome'] : '';
$filtro_estado = isset($_GET['estado']) ? $_GET['estado'] : '1';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;

$filtros = [
    'codigo' => $filtro_codigo,
    'nome' => $filtro_nome,
    'estado' => $filtro_estado
];

$resultado = buscarSubclientes($link, $filtros, $pagina, $registros_por_pagina);
$subclientes = $resultado['dados'];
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
    <title>Gestão de Clientes de Sub-produtos</title>
    <style>
        .filtro-bar {
            background: var(--superficie);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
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
        .modal-lg {
            max-width: 500px;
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
                    <h2><i class="fas fa-users"></i> Gestão de Clientes de Sub-produtos</h2>
                    <p class="text-muted mb-0">Consulta, criação, edição e cancelamento de clientes de sub-produtos</p>
                </div>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createSubclienteModal">
                    <i class="fas fa-plus"></i> Novo Cliente de Sub-produtos
                </button>
            </div>

            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Código</label>
                        <input type="text" class="form-control" name="codigo" placeholder="Código" value="<?= htmlspecialchars($filtro_codigo) ?>">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Nome</label>
                        <input type="text" class="form-control" name="nome" placeholder="Nome" value="<?= htmlspecialchars($filtro_nome) ?>">
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Estado</label>
                        <select class="form-select" name="estado">
                            <option value="1" <?= $filtro_estado == '1' ? 'selected' : '' ?>>Ativos</option>
                            <option value="0" <?= $filtro_estado == '0' ? 'selected' : '' ?>>Cancelados</option>
                            <option value="todos" <?= $filtro_estado == 'todos' ? 'selected' : '' ?>>Todos</option>
                        </select>
                    </div>

                    <div class="col-md-3 d-flex align-items-end gap-2">
                        <button type="submit" class="btn btn-primary w-50">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                        <a href="?estado=1" class="btn btn-secondary w-50">
                            <i class="fas fa-sync"></i> Limpar
                        </a>
                    </div>
                </form>
            </div>

            <!-- Informação de registros -->
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <i class="fas fa-chart-line"></i> Total de registros: <strong><?php echo number_format($total_registros, 0, ',', '.'); ?></strong>
                    <?php if ($total_registros > 0): ?>
                        | Página <strong><?php echo $pagina_atual; ?></strong> de <strong><?php echo $total_paginas; ?></strong>
                    <?php endif; ?>
                </div>
                <div>
                    <select id="porPagina" class="form-select form-select-sm" style="width: auto;">
                        <option value="20" <?php echo $registros_por_pagina == 20 ? 'selected' : ''; ?>>20 por página</option>
                        <option value="50" <?php echo $registros_por_pagina == 50 ? 'selected' : ''; ?>>50 por página</option>
                        <option value="100" <?php echo $registros_por_pagina == 100 ? 'selected' : ''; ?>>100 por página</option>
                        <option value="200" <?php echo $registros_por_pagina == 200 ? 'selected' : ''; ?>>200 por página</option>
                    </select>
                </div>
            </div>

            <!-- Tabela de Subclientes -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Nome</th>
                                <th>Estado</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($subclientes && $subclientes->num_rows > 0): ?>
                                <?php while ($row = $subclientes->fetch_assoc()): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($row['Codigo']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($row['Nome']); ?></td>
                                        <td>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <span class="badge-active"><i class="fas fa-check-circle"></i> Ativo</span>
                                            <?php else: ?>
                                                <span class="badge-inactive"><i class="fas fa-ban"></i> Cancelado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-primary btn-edit" 
                                                    data-id="<?php echo $row['subclienteID']; ?>"
                                                    data-codigo="<?php echo htmlspecialchars($row['Codigo']); ?>"
                                                    data-nome="<?php echo htmlspecialchars($row['Nome']); ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <button class="btn btn-sm btn-danger btn-cancel" data-id="<?php echo $row['subclienteID']; ?>" data-nome="<?php echo htmlspecialchars($row['Nome']); ?>">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhum subcliente encontrado.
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
                    <ul class="pagination justify-content-center mt-3">
                        <?php
                        $query_params = $_GET;
                        unset($query_params['pagina']);
                        $base_url = '?' . http_build_query($query_params);
                        ?>
                        <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?= $base_url ?>&pagina=1"><i class="fas fa-angle-double-left"></i></a>
                        </li>
                        <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?= $base_url ?>&pagina=<?php echo $pagina_atual - 1; ?>"><i class="fas fa-angle-left"></i></a>
                        </li>
                        <?php for ($i = max(1, $pagina_atual - 2); $i <= min($total_paginas, $pagina_atual + 2); $i++): ?>
                            <li class="page-item <?php echo $i == $pagina_atual ? 'active' : ''; ?>">
                                <a class="page-link" href="<?= $base_url ?>&pagina=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?= $base_url ?>&pagina=<?php echo $pagina_atual + 1; ?>"><i class="fas fa-angle-right"></i></a>
                        </li>
                        <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                            <a class="page-link" href="<?= $base_url ?>&pagina=<?php echo $total_paginas; ?>"><i class="fas fa-angle-double-right"></i></a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modal de Criação de Subcliente -->
    <div class="modal fade" id="createSubclienteModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-plus"></i> Novo Cliente</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="createForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Código *</label>
                                <input type="text" name="Codigo" class="form-control" maxlength="5" placeholder="Ex: SUB01" required>
                                <small class="text-muted">Máximo 5 caracteres</small>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nome *</label>
                                <input type="text" name="Nome" class="form-control" maxlength="20" placeholder="Nome do subcliente" required>
                                <small class="text-muted">Máximo 20 caracteres</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Criar Cliente</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de Edição -->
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
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Código *</label>
                                <input type="text" class="form-control" name="Codigo" id="edit_codigo" maxlength="5" required>
                                <small class="text-muted">Máximo 5 caracteres</small>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Nome *</label>
                                <input type="text" class="form-control" name="Nome" id="edit_nome" maxlength="20" required>
                                <small class="text-muted">Máximo 20 caracteres</small>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="toast-container"></div>
    <div class="loading"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>

    <script>
        function showToast(title, message, type = 'success') {
            const toastHtml = `
                <div class="toast align-items-center text-white bg-${type === 'success' ? 'success' : 'danger'} border-0 show" role="alert">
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
            setTimeout(() => toast.fadeOut(() => toast.remove()), 5000);
        }

        $(document).ready(function() {
            $('#porPagina').change(function() {
                var url = new URL(window.location.href);
                url.searchParams.set('por_pagina', $(this).val());
                url.searchParams.set('pagina', 1);
                window.location.href = url.toString();
            });

            // Submissão do formulário de criação
            $('#createForm').submit(function(e) {
                e.preventDefault();

                const codigo = $('input[name="Codigo"]').val().trim();
                const nome = $('input[name="Nome"]').val().trim();

                if (!codigo) {
                    showToast('Erro!', 'Código é obrigatório.', 'danger');
                    return false;
                }

                if (codigo.length > 5) {
                    showToast('Erro!', 'Código não pode ter mais que 5 caracteres.', 'danger');
                    return false;
                }

                if (!nome) {
                    showToast('Erro!', 'Nome é obrigatório.', 'danger');
                    return false;
                }

                if (nome.length > 20) {
                    showToast('Erro!', 'Nome não pode ter mais que 20 caracteres.', 'danger');
                    return false;
                }

                if (!confirm(`Confirmar criação do subcliente:\n\nCódigo: ${codigo}\nNome: ${nome}\n\nContinuar?`)) {
                    return false;
                }

                $('.loading').show();

                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    success: function(response) {
                        $('.loading').hide();
                        if (response.success) {
                            showToast('Sucesso!', response.message, 'success');
                            $('#createSubclienteModal').modal('hide');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            showToast('Erro!', response.message, 'danger');
                        }
                    },
                    error: function(xhr) {
                        $('.loading').hide();
                        showToast('Erro!', 'Erro ao criar subcliente.', 'danger');
                    }
                });
            });

            // Edição - Carregar dados
            $('.btn-edit').click(function() {
                $('#edit_id').val($(this).data('id'));
                $('#edit_codigo').val($(this).data('codigo'));
                $('#edit_nome').val($(this).data('nome'));
                $('#editModal').modal('show');
            });

            // Submissão do formulário de edição
            $('#editForm').submit(function(e) {
                e.preventDefault();

                const id = $('#edit_id').val();
                const codigo = $('#edit_codigo').val().trim();
                const nome = $('#edit_nome').val().trim();

                if (!codigo) {
                    showToast('Erro!', 'Código é obrigatório.', 'danger');
                    return false;
                }

                if (codigo.length > 5) {
                    showToast('Erro!', 'Código não pode ter mais que 5 caracteres.', 'danger');
                    return false;
                }

                if (!nome) {
                    showToast('Erro!', 'Nome é obrigatório.', 'danger');
                    return false;
                }

                if (nome.length > 20) {
                    showToast('Erro!', 'Nome não pode ter mais que 20 caracteres.', 'danger');
                    return false;
                }

                if (!confirm(`Confirmar alteração do subcliente?\n\nCódigo: ${codigo}\nNome: ${nome}\n\nContinuar?`)) {
                    return false;
                }

                $('.loading').show();

                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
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
                    error: function(xhr) {
                        $('.loading').hide();
                        showToast('Erro!', 'Erro ao salvar alterações.', 'danger');
                    }
                });
            });

            // Cancelar subcliente
            $('.btn-cancel').click(function() {
                var id = $(this).data('id');
                var nome = $(this).data('nome');

                if (confirm(`Tem certeza que deseja cancelar o subcliente "${nome}"?\n\nEsta ação não poderá ser desfeita.`)) {
                    $('.loading').show();

                    $.ajax({
                        url: window.location.href,
                        method: 'POST',
                        data: {
                            action: 'cancel',
                            id: id
                        },
                        dataType: 'json',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        },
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
                            showToast('Erro!', 'Erro ao cancelar subcliente.', 'danger');
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>