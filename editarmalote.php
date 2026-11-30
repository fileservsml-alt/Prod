<?php
// Inicializa a sessão
require_once "config.php";
checkAuth();

// Validação dos parâmetros de entrada
$passaporte = filter_input(INPUT_GET, 'passaporte', FILTER_SANITIZE_STRING);
$comprimento = filter_input(INPUT_GET, 'comprimento', FILTER_VALIDATE_INT);
$largura = filter_input(INPUT_GET, 'largura', FILTER_VALIDATE_INT);
$espessura = filter_input(INPUT_GET, 'espessura', FILTER_VALIDATE_INT);
$data_inicio = filter_input(INPUT_GET, 'data_inicio', FILTER_DEFAULT);
$data_fim = filter_input(INPUT_GET, 'data_fim', FILTER_DEFAULT);

// Função para validar datas
function validarData($data) {
    $d = DateTime::createFromFormat('Y-m-d', $data);
    return $d && $d->format('Y-m-d') === $data;
}

// Validação das datas
$data_inicio = ($data_inicio && validarData($data_inicio)) ? $data_inicio : null;
$data_fim = ($data_fim && validarData($data_fim)) ? $data_fim : null;

// Verifica se data fim é maior que data início
if ($data_inicio && $data_fim && strtotime($data_fim) < strtotime($data_inicio)) {
    $_SESSION['error'] = "A data final deve ser maior ou igual à data inicial";
    header("Location: pesquisar_malotes.php");
    exit();
}

// Configuração de paginação
$limit = min(max(1, (int) ($_GET['limit'] ?? 10)), 100); // Limite máximo de 100 itens por página
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

// Construção dinâmica da query
$conditions = [];
$params = [];
$types = '';

if (!empty($passaporte)) {
    $conditions[] = "Passaporte LIKE CONCAT('%', ?, '%')";
    $params[] = $passaporte;
    $types .= 's';
}
if ($comprimento !== false && $comprimento !== null) {
    $conditions[] = "Part_length = ?";
    $params[] = $comprimento;
    $types .= 'd';
}
if ($largura !== false && $largura !== null) {
    $conditions[] = "Part_width = ?";
    $params[] = $largura;
    $types .= 'd';
}
if ($espessura !== false && $espessura !== null) {
    $conditions[] = "Part_thick = ?";
    $params[] = $espessura;
    $types .= 'd';
}
if ($data_inicio) {
    $conditions[] = "created_at >= ?";
    $params[] = $data_inicio;
    $types .= 's';
}
if ($data_fim) {
    $conditions[] = "created_at <= DATE_ADD(?, INTERVAL 1 DAY)";
    $params[] = $data_fim;
    $types .= 's';
}

// Query principal
$query = "SELECT * FROM tblmalotes";
$whereAdded = false;

// Caso 1: Apenas condições (sem anulados e sem despachados)
if (!isset($_GET['incluir_anulados']) && !isset($_GET['incluir_despachados'])) {
    $query .= " WHERE Estado != 0 AND Estado != 8";
    $whereAdded = true;
} 
// Caso 2: Condições + anulados (sem despachados)
elseif (isset($_GET['incluir_anulados']) && !isset($_GET['incluir_despachados'])) {
    $query .= " WHERE Estado != 8";
    $whereAdded = true;
}
// Caso 3: Condições + despachados (sem anulados)
elseif (!isset($_GET['incluir_anulados']) && isset($_GET['incluir_despachados'])) {
    $query .= " WHERE Estado != 0";
    $whereAdded = true;
}
// Caso 4: Condições + anulados + despachados (não precisa de WHERE inicial)

// Adiciona condições se existirem
if ($conditions) {
    if ($whereAdded) {
        $query .= " AND " . implode(" AND ", $conditions);
    } else {
        $query .= " WHERE " . implode(" AND ", $conditions);
    }
}

$query .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= 'ii';

// Executar a consulta
try {
    $stmt = $link->prepare($query);
    if (!$stmt) {
        throw new Exception("Erro na preparação da query: " . $link->error);
    }
    
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    $resultados = $result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    error_log($e->getMessage());
    $_SESSION['error'] = "Ocorreu um erro ao processar sua solicitação.";
    header("Location: pesquisar_malotes.php");
    exit();
}

// Função para obter dados da carga
function getCargaData($link, $cargaid) {
    if (empty($cargaid)) return '';
    
    $sql = "SELECT Carga FROM tblcargas WHERE CargasID = ?";
    $stmt = $link->prepare($sql);
    if (!$stmt) return '';
    
    $stmt->bind_param("i", $cargaid);
    $stmt->execute();
    $stmt->bind_result($carga);
    $stmt->fetch();
    $stmt->close();
    
    return $carga ? htmlspecialchars($carga) : '';
}

// Contagem total para paginação
$countQuery = "SELECT COUNT(*) FROM tblmalotes";
$whereAdded = false;

// Mesma lógica da query principal
if (!isset($_GET['incluir_anulados']) && !isset($_GET['incluir_despachados'])) {
    $countQuery .= " WHERE Estado != 0 AND Estado != 8";
    $whereAdded = true;
} 
elseif (isset($_GET['incluir_anulados']) && !isset($_GET['incluir_despachados'])) {
    $countQuery .= " WHERE Estado != 8";
    $whereAdded = true;
}
elseif (!isset($_GET['incluir_anulados']) && isset($_GET['incluir_despachados'])) {
    $countQuery .= " WHERE Estado != 0";
    $whereAdded = true;
}

if ($conditions) {
    if ($whereAdded) {
        $countQuery .= " AND " . implode(" AND ", $conditions);
    } else {
        $countQuery .= " WHERE " . implode(" AND ", $conditions);
    }
}

try {
    $countStmt = $link->prepare($countQuery);
    if ($countStmt) {
        $countParams = array_slice($params, 0, -2);
        $countTypes = substr($types, 0, -2);
        if (!empty($countParams)) {
            $countStmt->bind_param($countTypes, ...$countParams);
        }
        $countStmt->execute();
        $countStmt->bind_result($totalRegistros);
        $countStmt->fetch();
        $countStmt->close();
    }
} catch (Exception $e) {
    error_log($e->getMessage());
    $totalRegistros = 0;
}

// Cálculo do total de páginas
$totalPaginas = ceil($totalRegistros / $limit);

$queryParams = $_GET;
unset($queryParams['page']);
$queryString = http_build_query($queryParams);
?>

<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <style>
        .pagination a, .pagination span {
            margin: 0 3px;
            padding: 6px 12px;
            text-decoration: none;
            border-radius: 4px;
        }
        .pagination .current {
            font-weight: bold;
            color: white;
            background-color: #007BFF;
        }
        .anulado {
            background-color: #ffcccc;
            color: #cc0000;
        }
        .anulado td {
            background-color: #ffcccc;
            color: #cc0000;
            font-style: italic;
        }
        .filter-info {
            background-color: var(--superficie-2);
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 5px;
        }
    </style>
</head>
<body>
    <?php include "menu.php"; ?>
    <div class="container">
        <h1 class="mb-4">Pesquisar Malotes</h1>

        <!-- Mostrar mensagens de erro/sucesso -->
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger"><?= $_SESSION['error'] ?></div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- Formulário de Pesquisa -->
        <form method="get" action="">
            <div class="row g-3">
                <div class="col-md-1">
                    <label><b>Passaporte</b></label>
                    <input type="text" class="form-control" name="passaporte" placeholder="Passaporte" value="<?= htmlspecialchars($_GET['passaporte'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label><b>Comprimento</b></label>
                    <input type="number" class="form-control" name="comprimento" placeholder="Comprimento" value="<?= htmlspecialchars($_GET['comprimento'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label><b>Largura</b></label>
                    <input type="number" class="form-control" name="largura" placeholder="Largura" value="<?= htmlspecialchars($_GET['largura'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label><b>Espessura</b></label>
                    <input type="number" class="form-control" name="espessura" placeholder="Espessura" value="<?= htmlspecialchars($_GET['espessura'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label><b>Data inicio</b></label>
                    <input type="date" class="form-control" name="data_inicio" value="<?= htmlspecialchars($_GET['data_inicio'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label><b>Data fim</b></label>
                    <input type="date" class="form-control" name="data_fim" value="<?= htmlspecialchars($_GET['data_fim'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <br>
                    <input type="checkbox" name="incluir_anulados" id="incluir_anulados" <?= (isset($_GET['incluir_anulados'])) ? 'checked' : '' ?>>
                    <label for="incluir_anulados">Incluir anulados</label>
                </div>
                <div class="col-md-2">
                    <br>
                    <input type="checkbox" name="incluir_despachados" id="incluir_despachados" <?= (isset($_GET['incluir_despachados'])) ? 'checked' : '' ?>>
                    <label for="incluir_despachados">Incluir despachados</label>
                </div>
                <div class="col-md-2 justify-content-between">
                    <br>
                    <button type="submit" class="btn btn-primary">Pesquisar</button>
                    <a href="?" class="btn btn-secondary">Limpar</a>
                </div>
            </div>
        </form>

        <hr>

        <!-- Informações sobre os filtros aplicados -->
        <?php if ($_GET): ?>
            <div class="filter-info">
                <strong>Filtros aplicados:</strong>
                <?php 
                $filters = [];
                if (!empty($_GET['passaporte'])) $filters[] = "Passaporte: " . htmlspecialchars($_GET['passaporte']);
                if (!empty($_GET['comprimento'])) $filters[] = "Comprimento: " . htmlspecialchars($_GET['comprimento']);
                if (!empty($_GET['largura'])) $filters[] = "Largura: " . htmlspecialchars($_GET['largura']);
                if (!empty($_GET['espessura'])) $filters[] = "Espessura: " . htmlspecialchars($_GET['espessura']);
                if (!empty($_GET['data_inicio'])) $filters[] = "Data início: " . htmlspecialchars($_GET['data_inicio']);
                if (!empty($_GET['data_fim'])) $filters[] = "Data fim: " . htmlspecialchars($_GET['data_fim']);
                if (isset($_GET['incluir_anulados'])) $filters[] = "Incluindo anulados";
                if (isset($_GET['incluir_despachados'])) $filters[] = "Incluindo despachados";
                
                echo implode(" | ", $filters);
                ?>
                <br>
                <strong>Total encontrado:</strong> <?= $totalRegistros ?> malote(s)
            </div>
        <?php endif; ?>

        <?php if ($resultados): ?>
            <div class="table-responsive">
                <table class="table text-center">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="select-all"></th>
                            <th>Passaporte</th>
                            <th>Madeira</th>
                            <th>Travamentos</th>
                            <th>Carga</th>
                            <th>Observações</th>
                            <th>Data de criação</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resultados as $row): 
                            $carga = getCargaData($link, $row['Carga']);
                            $isAnulado = ($row['Estado'] == 0);
                        ?>
                            <tr class="<?= $isAnulado ? 'anulado' : '' ?>">
                                <td><input type="checkbox" class="select-item" name="selecionados[]" value="<?= $row['MaloteID'] ?>"></td>
                                <td><?= htmlspecialchars($row['Passaporte']) ?></td>
                                <td><?= htmlspecialchars($row['Partsize']) ?></td>
                                <td><?= htmlspecialchars($row['Travsize']) ?></td>
                                <td><a href="editarcarga.php?carga=<?php echo htmlspecialchars($row['Carga'], ENT_QUOTES, 'UTF-8'); ?>"><?= $carga ?></td>
                                <td><?= htmlspecialchars($row['Obs']) ?></td>
                                <td><?= htmlspecialchars($row['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <form id="edit-form" method="POST" action="editar.php">
                <input type="hidden" name="ids" id="selected-ids">
                <button type="submit" class="btn btn-warning mt-2">Editar Selecionados</button>
            </form>

            <!-- Paginação -->
            <nav class="pagination justify-content-center mt-4">
                <?php 
                $range = 2; // Quantidade de páginas ao redor da atual
                $start = max(1, $page - $range);
                $end = min($totalPaginas, $page + $range);
                ?>

                <?php if ($page > 1): ?>
                    <a href="?<?= $queryString ?>&page=1" class="page-link">Primeira</a>
                    <a href="?<?= $queryString ?>&page=<?= $page - 1 ?>" class="page-link">Anterior</a>
                <?php endif; ?>

                <?php for ($i = $start; $i <= $end; $i++): ?>
                    <?php if ($i == $page): ?>
                        <span class="current page-link"><?= $i ?></span>
                    <?php else: ?>
                        <a href="?<?= $queryString ?>&page=<?= $i ?>" class="page-link"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($page < $totalPaginas): ?>
                    <a href="?<?= $queryString ?>&page=<?= $page + 1 ?>" class="page-link">Próxima</a>
                    <a href="?<?= $queryString ?>&page=<?= $totalPaginas ?>" class="page-link">Última</a>
                <?php endif; ?>
            </nav>
        <?php else: ?>
            <p class="text-center mt-4">Nenhum resultado encontrado para os critérios de pesquisa fornecidos.</p>
        <?php endif; ?>
    </div>
    <script>
    // Selecionar/deselecionar todos os checkboxes
    document.getElementById("select-all").addEventListener("change", function() {
        document.querySelectorAll(".select-item").forEach(checkbox => {
            checkbox.checked = this.checked;
        });
    });

    // Verificar se todos estão selecionados para atualizar o checkbox "Selecionar todos"
    document.querySelectorAll(".select-item").forEach(checkbox => {
        checkbox.addEventListener("change", function() {
            const allChecked = [...document.querySelectorAll(".select-item")].every(cb => cb.checked);
            document.getElementById("select-all").checked = allChecked;
        });
    });

    // Envio do formulário de edição
    document.getElementById("edit-form").addEventListener("submit", function(event) {
        let selected = [];
        document.querySelectorAll(".select-item:checked").forEach((checkbox) => {
            selected.push(checkbox.value);
        });

        if (selected.length === 0) {
            event.preventDefault();
            alert("Selecione ao menos um item para editar.");
        } else {
            document.getElementById("selected-ids").value = selected.join(",");
        }
    });
    </script>
</body>
</html>