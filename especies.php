<?php
require_once __DIR__ . '/config.php';
checkAuth();

if (!isset($_SESSION['username'])) {
    $_SESSION['username'] = 'Sistema';
}

// created_by / edited_by / canceled_by são varchar(11)
$utilizador = mb_substr($_SESSION['Nome'], 0, 11);
$pode_editar = podeVerPrecos(); // mesmo critério da página de rolaria; ajustar se necessário

// ---------------------------------------------------------------
// AJAX
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_SERVER['HTTP_X_REQUESTED_WITH'])
    && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {

    header('Content-Type: application/json');
    $action = $_POST['action'] ?? '';

    try {
        if (!$pode_editar) {
            throw new Exception('Sem permissão para esta operação');
        }

        if ($action === 'get') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $link->prepare("SELECT especieID, especie, contasCredito FROM tblespecies WHERE especieID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $dados = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$dados) {
                throw new Exception('Espécie não encontrada');
            }
            echo json_encode(['success' => true, 'dados' => $dados]);
            exit;
        }

        if ($action === 'create' || $action === 'update') {
            $especie = trim($_POST['especie'] ?? '');
            $contasCredito = (isset($_POST['contasCredito']) && $_POST['contasCredito'] == '1') ? 1 : 0;
            $id = (int)($_POST['id'] ?? 0);

            if ($especie === '') {
                throw new Exception('O nome da espécie é obrigatório');
            }
            if (mb_strlen($especie) > 30) {
                throw new Exception('O nome da espécie não pode ter mais de 30 caracteres');
            }

            // Duplicados (a collation general_ci ignora maiúsculas/minúsculas)
            $chk = $link->prepare("SELECT especieID FROM tblespecies WHERE especie = ? AND especieID <> ?");
            $chk->bind_param("si", $especie, $id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                throw new Exception('Já existe uma espécie com esse nome');
            }
            $chk->close();

            if ($action === 'create') {
                $stmt = $link->prepare("INSERT INTO tblespecies (especie, contasCredito, created_by, created_at)
                                        VALUES (?, ?, ?, NOW(3))");
                $stmt->bind_param("sis", $especie, $contasCredito, $utilizador);
                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }
                echo json_encode(['success' => true, 'message' => 'Espécie criada com sucesso!']);
            } else {
                if ($id <= 0) {
                    throw new Exception('ID inválido');
                }

                // Nome anterior, para propagar a alteração aos registos de rolaria
                $q = $link->prepare("SELECT especie FROM tblespecies WHERE especieID = ?");
                $q->bind_param("i", $id);
                $q->execute();
                $anterior = $q->get_result()->fetch_assoc();
                $q->close();
                if (!$anterior) {
                    throw new Exception('Espécie não encontrada');
                }

                $link->begin_transaction();
                try {
                    $stmt = $link->prepare("UPDATE tblespecies
                                            SET especie = ?, contasCredito = ?, edited_by = ?, edited_at = NOW(3)
                                            WHERE especieID = ?");
                    $stmt->bind_param("sisi", $especie, $contasCredito, $utilizador, $id);
                    if (!$stmt->execute()) {
                        throw new Exception($stmt->error);
                    }
                    $stmt->close();

                    // tblrolaria.Especie guarda o nome (texto): se o nome mudou, atualiza os registos
                    if ($anterior['especie'] !== $especie) {
                        $up = $link->prepare("UPDATE tblrolaria SET Especie = ? WHERE Especie = ?");
                        $up->bind_param("ss", $especie, $anterior['especie']);
                        if (!$up->execute()) {
                            throw new Exception($up->error);
                        }
                        $up->close();
                    }
                    $link->commit();
                } catch (Exception $e) {
                    $link->rollback();
                    throw $e;
                }
                echo json_encode(['success' => true, 'message' => 'Espécie atualizada com sucesso!']);
            }
            exit;
        }

        if ($action === 'cancelar') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $link->prepare("UPDATE tblespecies SET canceled_by = ?, canceled_at = NOW(3) WHERE especieID = ?");
            $stmt->bind_param("si", $utilizador, $id);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            echo json_encode(['success' => true, 'message' => 'Espécie desativada com sucesso!']);
            exit;
        }

        if ($action === 'reativar') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $link->prepare("UPDATE tblespecies
                                    SET canceled_by = NULL, canceled_at = NULL, edited_by = ?, edited_at = NOW(3)
                                    WHERE especieID = ?");
            $stmt->bind_param("si", $utilizador, $id);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            echo json_encode(['success' => true, 'message' => 'Espécie reativada com sucesso!']);
            exit;
        }

        throw new Exception('Ação inválida');

    } catch (Exception $e) {
        error_log("ERRO especies.php ({$action}): " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ---------------------------------------------------------------
// Listagem
// ---------------------------------------------------------------
$filtro = isset($_GET['search']) ? trim($_GET['search']) : '';
$estado = isset($_GET['estado']) ? $_GET['estado'] : '1';

$where = [];
$params = [];
$types = "";

if ($filtro !== '') {
    $where[] = "especie LIKE ?";
    $params[] = "%$filtro%";
    $types .= "s";
}
if ($estado === '1') {
    $where[] = "canceled_at IS NULL";
} elseif ($estado === '0') {
    $where[] = "canceled_at IS NOT NULL";
}

$sql = "SELECT especieID, especie, contasCredito, created_by, created_at, edited_by, edited_at, canceled_by, canceled_at
        FROM tblespecies"
     . (empty($where) ? "" : " WHERE " . implode(" AND ", $where))
     . " ORDER BY especie ASC";

$stmt = $link->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$especies = $stmt->get_result();
$total = $especies->num_rows;
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Espécies</title>
    <style>
        .filtro-bar {
            background: var(--superficie);
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .info-registos {
            background: var(--superficie);
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .badge-active { background-color: #28a745; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; }
        .badge-inactive { background-color: #dc3545; color: white; padding: 5px 10px; border-radius: 5px; font-size: 11px; }
        .loading {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 9999;
        }
        .toast-container { position: fixed; top: 20px; right: 20px; z-index: 9999; }
        tr.linha-cancelada { background-color: var(--superficie-2); color: var(--texto-suave); }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>

    <div class="main-container">
        <div class="container-fluid">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h2><i class="fas fa-tree"></i> Gestão de Espécies</h2>
                    <p class="text-muted mb-0">Espécies disponíveis para os registos de rolaria</p>
                </div>
                <div>
                    <?php if ($pode_editar): ?>
                    <button class="btn btn-success btn-lg" id="btnNovaEspecie">
                        <i class="fas fa-plus-circle"></i> Nova Espécie
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Procurar</label>
                        <input type="text" class="form-control" name="search" placeholder="Nome da espécie..."
                               value="<?php echo htmlspecialchars($filtro); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Estado</label>
                        <select class="form-select" name="estado">
                            <option value="1" <?php echo $estado == '1' ? 'selected' : ''; ?>>Ativas</option>
                            <option value="0" <?php echo $estado == '0' ? 'selected' : ''; ?>>Desativadas</option>
                            <option value="todos" <?php echo $estado == 'todos' ? 'selected' : ''; ?>>Todas</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Procurar</button>
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <a href="?estado=1" class="btn btn-secondary w-100" title="Limpar"><i class="fas fa-sync"></i></a>
                    </div>
                </form>
            </div>

            <div class="info-registos">
                <i class="fas fa-chart-line"></i> Total de espécies: <strong><?php echo $total; ?></strong>
            </div>

            <!-- Tabela -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Espécie</th>
                                <th class="text-center">Conta para créditos</th>
                                <th>Estado</th>
                                <th>Criada</th>
                                <th>Última edição</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($total > 0): ?>
                                <?php while ($row = $especies->fetch_assoc()): ?>
                                    <?php $cancelada = !empty($row['canceled_at']); ?>
                                    <tr class="<?php echo $cancelada ? 'linha-cancelada' : ''; ?>">
                                        <td><strong><i><?php echo htmlspecialchars($row['especie']); ?></i></strong></td>
                                        <td class="text-center">
                                            <?php if ($row['contasCredito']): ?>
                                                <span class="badge bg-success">Sim</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Não</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($cancelada): ?>
                                                <span class="badge-inactive" title="Desativada por <?php echo htmlspecialchars($row['canceled_by']); ?> em <?php echo date('d/m/Y H:i', strtotime($row['canceled_at'])); ?>">Desativada</span>
                                            <?php else: ?>
                                                <span class="badge-active">Ativa</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php echo $row['created_at'] ? date('d/m/Y H:i', strtotime($row['created_at'])) : '-'; ?>
                                            <small class="text-muted"><?php echo htmlspecialchars($row['created_by']); ?></small>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['edited_at'])): ?>
                                                <?php echo date('d/m/Y H:i', strtotime($row['edited_at'])); ?>
                                                <small class="text-muted"><?php echo htmlspecialchars($row['edited_by']); ?></small>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($pode_editar): ?>
                                                <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['especieID']; ?>" title="Editar">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <?php if (!$cancelada): ?>
                                                    <button class="btn btn-sm btn-danger btn-cancelar" data-id="<?php echo $row['especieID']; ?>" title="Desativar">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <button class="btn btn-sm btn-success btn-reativar" data-id="<?php echo $row['especieID']; ?>" title="Reativar">
                                                        <i class="fas fa-undo"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhuma espécie encontrada.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal criar/editar -->
    <div class="modal fade" id="especieModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-tree"></i> <span id="especieModalTitulo">Nova Espécie</span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="especieForm">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="esp_id">
                        <div class="mb-3">
                            <label class="form-label">Espécie *</label>
                            <input type="text" class="form-control" name="especie" id="esp_especie" maxlength="30" required>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="esp_contasCredito" name="contasCredito" value="1" checked>
                            <label class="form-check-label" for="esp_contasCredito">Conta para créditos</label>
                        </div>
                        <small class="text-muted">Alterar o nome atualiza também os registos de rolaria que usam esta espécie.</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="toast-container"></div>
    <div class="loading"><div class="spinner-border text-primary" style="width: 3rem; height: 3rem;"></div></div>

    <script>
    function showToast(title, message, type = 'success') {
        const bg = type === 'success' ? 'success' : (type === 'danger' ? 'danger' : 'warning');
        const toastHtml = `
            <div class="toast align-items-center text-white bg-${bg} border-0 show" role="alert">
                <div class="d-flex">
                    <div class="toast-body"><strong>${title}</strong><br>${message}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>`;
        $('.toast-container').append(toastHtml);
        const toast = $('.toast').last();
        setTimeout(() => toast.fadeOut(() => toast.remove()), 5000);
    }

    function postAjax(data, onSuccess) {
        $('.loading').show();
        $.ajax({
            url: window.location.pathname,
            method: 'POST',
            data: data,
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(response) {
                $('.loading').hide();
                if (response.success) {
                    onSuccess(response);
                } else {
                    showToast('Erro!', response.message, 'danger');
                }
            },
            error: function() {
                $('.loading').hide();
                showToast('Erro!', 'Erro de comunicação com o servidor.', 'danger');
            }
        });
    }

    $(document).ready(function() {
        $('#btnNovaEspecie').click(function() {
            $('#esp_id').val('');
            $('#esp_especie').val('');
            $('#esp_contasCredito').prop('checked', true);
            $('#especieModalTitulo').text('Nova Espécie');
            $('#especieModal').modal('show');
        });

        $('.btn-edit').click(function() {
            postAjax({ action: 'get', id: $(this).data('id') }, function(response) {
                $('#esp_id').val(response.dados.especieID);
                $('#esp_especie').val(response.dados.especie);
                $('#esp_contasCredito').prop('checked', response.dados.contasCredito == 1);
                $('#especieModalTitulo').text('Editar Espécie');
                $('#especieModal').modal('show');
            });
        });

        $('#especieForm').submit(function(e) {
            e.preventDefault();
            const id = $('#esp_id').val();
            postAjax({
                action: id ? 'update' : 'create',
                id: id,
                especie: $('#esp_especie').val(),
                contasCredito: $('#esp_contasCredito').is(':checked') ? 1 : 0
            }, function(response) {
                showToast('Sucesso!', response.message, 'success');
                $('#especieModal').modal('hide');
                setTimeout(() => location.reload(), 1000);
            });
        });

        $('.btn-cancelar').click(function() {
            if (confirm('Desativar esta espécie? Deixa de aparecer no dropdown, mas os registos existentes mantêm-na.')) {
                postAjax({ action: 'cancelar', id: $(this).data('id') }, function(response) {
                    showToast('Sucesso!', response.message, 'success');
                    setTimeout(() => location.reload(), 1000);
                });
            }
        });

        $('.btn-reativar').click(function() {
            if (confirm('Reativar esta espécie?')) {
                postAjax({ action: 'reativar', id: $(this).data('id') }, function(response) {
                    showToast('Sucesso!', response.message, 'success');
                    setTimeout(() => location.reload(), 1000);
                });
            }
        });
    });
    </script>
</body>
</html>