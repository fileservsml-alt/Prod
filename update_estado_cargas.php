<?php
require_once __DIR__ . '/config.php';
require_once 'config.php';
checkAuth();

// ============================================
// FUNÇÃO PARA REPOR ESTADO 7
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['repor_estado_7'])) {
    $cargasid = (int)$_POST['cargasid'];
    
    mysqli_begin_transaction($link);
    
    try {
        // 1. Atualizar a carga para estado 7, shipped_by = NULL, shipped_at = NULL
        $stmt_carga = $link->prepare("UPDATE tblcargas 
                                      SET Estado = 7, 
                                          shipped_by = NULL, 
                                          shipped_at = NULL,
                                          edited_by = ?,
                                          edited_at = NOW()
                                      WHERE CargasID = ?");
        $username = $_SESSION['username'] ?? 'Unknown User';
        $stmt_carga->bind_param("si", $username, $cargasid);
        $stmt_carga->execute();
        
        // 2. Atualizar todos os malotes da carga para estado 7, shipped_by = NULL, shipped_at = NULL
        $stmt_malotes = $link->prepare("UPDATE tblmalotes 
                                        SET Estado = 7, 
                                            shipped_by = NULL, 
                                            shipped_at = NULL,
                                            edited_by = ?,
                                            edited_at = NOW()
                                        WHERE Carga = ?");
        $stmt_malotes->bind_param("si", $username, $cargasid);
        $stmt_malotes->execute();
        
        // 3. Limpar também os campos de faturação da carga
        $stmt_fatura = $link->prepare("UPDATE tblcargas 
                                       SET Fact_at = NULL, 
                                           Fact_num = NULL
                                       WHERE CargasID = ?");
        $stmt_fatura->bind_param("i", $cargasid);
        $stmt_fatura->execute();
        
        // 4. Se existir venda associada, remover referência
        // Nota: Não vamos apagar a venda, apenas desassociar
        $stmt_venda = $link->prepare("UPDATE tblvendas 
                                      SET guia = NULL 
                                      WHERE guia = (SELECT Fact_num FROM tblcargas WHERE CargasID = ?)");
        $stmt_venda->bind_param("i", $cargasid);
        $stmt_venda->execute();
        
        mysqli_commit($link);
        
        $_SESSION['success_message'] = "Carga reposta para estado 7 com sucesso! Todos os malotes foram atualizados.";
        
    } catch (Exception $e) {
        mysqli_rollback($link);
        error_log("Erro ao repor estado 7: " . $e->getMessage());
        $_SESSION['error_message'] = "Erro ao repor estado 7: " . $e->getMessage();
    }
    
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// Configuração de paginação
$registos_por_pagina = isset($_GET['por_pagina']) ? intval($_GET['por_pagina']) : 20;

// Buscar volume total dos malotes de uma carga
function getVolumeMalotes($link, $cargasID) {
    $stmt = $link->prepare("
        SELECT 
            COUNT(*) as TotalMalotes,
            COALESCE(SUM(
                CAST(COALESCE(Part_num, 0) AS DECIMAL(15,3)) * 
                CAST(COALESCE(Part_length, 0) AS DECIMAL(15,3)) * 
                CAST(COALESCE(Part_width, 0) AS DECIMAL(15,3)) * 
                CAST(COALESCE(Part_thick, 0) AS DECIMAL(15,3)) +
                CAST(COALESCE(Trav_num, 0) AS DECIMAL(15,3)) * 
                CAST(COALESCE(Trav_length, 0) AS DECIMAL(15,3)) * 
                CAST(COALESCE(Trav_width, 0) AS DECIMAL(15,3)) * 
                CAST(COALESCE(Trav_thick, 0) AS DECIMAL(15,3))
            ), 0) / 1000000000.0 as VolumeTotal
        FROM tblmalotes 
        WHERE Carga = ? AND Estado != 0
    ");
    $stmt->bind_param("i", $cargasID);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    return [
        'volume' => floatval($row['VolumeTotal']),
        'total_malotes' => intval($row['TotalMalotes'])
    ];
}

function getMedidasMalotes($link, $cargasID) {
    $stmt = $link->prepare("
        SELECT UNIQUE medida_part 
        FROM tblmalotes 
        WHERE Carga = ? AND Estado != 0 
        AND medida_part IS NOT NULL 
        AND medida_part != ''
        ORDER BY Part_length, Part_width, Part_thick
    ");
    $stmt->bind_param("i", $cargasID);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $medidas = [];
    while ($row = $result->fetch_assoc()) {
        $medidas[] = $row['medida_part'];
    }
    
    return $medidas;
}

// Buscar dados de todos os clientes de uma vez
function fetchAllClients($link) {
    $result = $link->query("SELECT ClienteID, Nome, Certificado FROM tblclientes");
    $clients = [];
    while ($row = $result->fetch_assoc()) {
        $clients[$row['ClienteID']] = [
            'nome' => $row['Nome'],
            'certificado' => $row['Certificado']
        ];
    }
    return $clients;
}

// Função para obter o nome da certificação a partir do ID
function getCertificacaoNome($certificadoID) {
    $map = [
        1 => 'NENHUM',
        2 => 'FSC',
        3 => 'PEFC'
    ];
    
    return $map[$certificadoID] ?? 'NENHUM';
}

// Função para obter o badge de certificação
function getCertificacaoBadge($certificadoID) {
    switch ($certificadoID) {
        case 2:
            return '<span class="badge-fsc">FSC</span>';
        case 3:
            return '<span class="badge-pefc">PEFC</span>';
        default:
            return '<span class="badge-sem-cert">Não Certificada</span>';
    }
}

// Criar venda automaticamente
function criarVendaAutomatica($link, $cargasID, $carga, $clienteID, $volume, $fact_num, $certID) {
    try {
        $checkStmt = $link->prepare("SELECT VendaID FROM tblvendas WHERE guia = ?");
        $checkStmt->bind_param("s", $fact_num);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        
        if ($result->num_rows > 0) {
            error_log("Venda já existe para a guia/fatura: {$fact_num}");
            return "Venda já existe para esta fatura";
        }
        
        if ($volume <= 0) {
            throw new Exception("Volume total dos malotes é zero ou negativo para a carga: {$carga}");
        }
        
        $produtoID = 1;
        $alegacao = 100;
        $dataVenda = date('Y-m-d');
        $guia = $fact_num;
        $estado = 1;
        
        $stmt = $link->prepare("INSERT INTO tblvendas 
            (ProdutoID, CertID, Volume, Alegacao, DataVenda, guia, Cliente, Estado, Created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        
        $stmt->bind_param("iidssssi", 
            $produtoID, $certID, $volume, $alegacao, 
            $dataVenda, $guia, $clienteID, $estado
        );
        
        if (!$stmt->execute()) {
            throw new Exception("Erro ao criar venda: " . $stmt->error);
        }
        
        $vendaID = $stmt->insert_id;
        consumirCreditoVenda($link, $produtoID, $alegacao, $certID, $volume, $vendaID);
        
        error_log("Venda criada automaticamente para carga {$carga} - VendaID: {$vendaID}, Volume: {$volume} m³");
        return "Venda #{$vendaID} criada com sucesso! Volume: " . number_format($volume, 3, ',', '.') . " m³";
        
    } catch (Exception $e) {
        error_log("Erro ao criar venda automática: " . $e->getMessage());
        throw $e;
    }
}

function consumirCreditoVenda($link, $produtoID, $alegacao, $certID, $volume, $vendaID) {
    $mapaProdutos = [
        1 => 'Madeira', 2 => 'Serrim', 3 => 'Estilha', 4 => 'Casca'
    ];
    
    if (!isset($mapaProdutos[$produtoID])) {
        throw new Exception("Produto inválido: {$produtoID}");
    }
    
    $nomeProduto = $mapaProdutos[$produtoID];
    $volumeCert = $volume;
    
    $campoCertDisponivel = "{$nomeProduto}CertDisponivel";
    $sql = "SELECT CreditoID, {$campoCertDisponivel} as disponivel 
            FROM tblcreditos 
            WHERE CertID = ? AND {$campoCertDisponivel} > 0 AND DataValidade >= CURDATE() 
            ORDER BY DataCriacao ASC";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $certID);
    $stmt->execute();
    $res = $stmt->get_result();
    $volumeRestante = $volumeCert;
    
    if ($res->num_rows == 0 && $volumeCert > 0) {
        throw new Exception("Nenhum crédito disponível para consumir. Volume necessário: {$volumeCert} m³");
    }
    
    while (($row = $res->fetch_assoc()) && $volumeRestante > 0) {
        $disponivel = floatval($row['disponivel']);
        if ($disponivel > 0) {
            $usar = min($volumeRestante, $disponivel);
            
            $updateSql = "UPDATE tblcreditos SET {$campoCertDisponivel} = {$campoCertDisponivel} - ? WHERE CreditoID = ?";
            $updateStmt = $link->prepare($updateSql);
            $updateStmt->bind_param("di", $usar, $row['CreditoID']);
            $updateStmt->execute();
            
            $madeiraCert = ($nomeProduto == 'Madeira') ? $usar : 0;
            $serrimCert = ($nomeProduto == 'Serrim') ? $usar : 0;
            $estilhaCert = ($nomeProduto == 'Estilha') ? $usar : 0;
            $cascaCert = ($nomeProduto == 'Casca') ? $usar : 0;
            
            $movSql = "INSERT INTO tblmovimentos_credito (
                CreditoID, Tipo, Certificacao, VendaID, 
                MadeiraCert, SerrimCert, EstilhaCert, CascaCert,
                MadeiraCont, SerrimCont, EstilhaCont, CascaCont,
                DocumentoRef, DataMovimento
            ) VALUES (?, 'CONSUMO', ?, ?, ?, ?, ?, ?, 0, 0, 0, 0, ?, NOW())";
            
            $movStmt = $link->prepare($movSql);
            $ref = "VENDA AUTOMÁTICA - VendaID: {$vendaID}, Carga com " . number_format($volume, 3, ',', '.') . " m³";
            $movStmt->bind_param(
                "iiidddds",
                $row['CreditoID'], $certID, $vendaID,
                $madeiraCert, $serrimCert, $estilhaCert, $cascaCert,
                $ref
            );
            $movStmt->execute();
            
            $volumeRestante -= $usar;
        }
    }
    
    if ($volumeRestante > 0) {
        throw new Exception("Crédito insuficiente. Faltam " . number_format($volumeRestante, 3, ',', '.') . " m³");
    }
}

function buscarCargas($link, $search = '', $estado_filtro = '', $pagina = 1, $por_pagina = 20) {
    $offset = ($pagina - 1) * $por_pagina;
    
    $where_conditions = ["c.Estado BETWEEN 8 AND 9"];
    $params = [];
    $types = "";
    
    if (!empty($search)) {
        $where_conditions[] = "(c.Carga LIKE ? OR cl.Nome LIKE ? OR c.Fact_num LIKE ?)";
        $searchParam = "%$search%";
        $params = array_merge($params, [$searchParam, $searchParam, $searchParam]);
        $types .= "sss";
    }
    
    if ($estado_filtro !== '' && $estado_filtro !== 'todos') {
        $where_conditions[] = "c.Estado = ?";
        $params[] = intval($estado_filtro);
        $types .= "i";
    }
    
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
    
    $count_sql = "SELECT COUNT(*) as total 
                  FROM tblcargas c 
                  LEFT JOIN tblclientes cl ON c.Cliente = cl.ClienteID 
                  $where_clause";
    
    $total_registos = 0;
    if (count($params) > 0) {
        $count_stmt = $link->prepare($count_sql);
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total_registos = $count_stmt->get_result()->fetch_assoc()['total'];
        $count_stmt->close();
    } else {
        $result = $link->query($count_sql);
        $total_registos = $result->fetch_assoc()['total'];
    }
    
    // Query principal
    $sql = "SELECT c.CargasID, c.Carga, c.Cliente, c.Estado, c.Fact_at, c.Fact_num, c.Payed_at, c.peso,
                   c.Certificado as CertificadoCarga, c.shipped_at,
                   cl.Certificado as CertificadoCliente, cl.Nome as ClienteNome
            FROM tblcargas c
            LEFT JOIN tblclientes cl ON c.Cliente = cl.ClienteID
            $where_clause
            ORDER BY 
                CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(c.Carga, ' ', -1), '/', 1) AS UNSIGNED) DESC,
                CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(c.Carga, '/', -1), ' ', 1) AS UNSIGNED) DESC
            LIMIT ? OFFSET ?";
    
    $params[] = $por_pagina;
    $params[] = $offset;
    $types .= "ii";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    
    return [
        'dados' => $stmt->get_result(),
        'total' => $total_registos,
        'pagina_atual' => $pagina,
        'total_paginas' => ceil($total_registos / $por_pagina),
        'por_pagina' => $por_pagina
    ];
}

// Atualizar carga
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update'])) {
    $cargasid = (int)$_POST['cargasid'];
    $invoice_date = !empty($_POST['invoice_date']) ? $_POST['invoice_date'] : null;
    $invoice_number = !empty($_POST['invoice_number']) ? $_POST['invoice_number'] : null;
    $peso = !empty($_POST['peso']) ? (float)$_POST['peso'] : 0;
    
    $estado = ($invoice_date === null && $invoice_number === null) ? 8 : 9;
    
    $username = $_SESSION['username'] ?? 'Unknown User';
    $currentTime = date('Y-m-d H:i:s');

    mysqli_begin_transaction($link);
    
    try {
        $stmt = $link->prepare("UPDATE tblcargas 
                               SET Fact_at = ?, Fact_num = ?, peso = ?, Estado = ?, 
                                   edited_by = ?, edited_at = ? 
                               WHERE CargasID = ?");
        $stmt->bind_param("ssdsssi", $invoice_date, $invoice_number, $peso, $estado, 
                         $username, $currentTime, $cargasid);
        $stmt->execute();
        
        $stmt_malote = $link->prepare("UPDATE tblmalotes 
                                      SET Estado = ?, edited_by = ?, edited_at = ? 
                                      WHERE Carga = ?");
        $stmt_malote->bind_param("issi", $estado, $username, $currentTime, $cargasid);
        $stmt_malote->execute();
        
        $venda_message = '';
        
        if ($estado == 9 && !empty($invoice_number)) {
            // Buscar a certificação da própria carga e o cliente
            $cargaStmt = $link->prepare("
                SELECT c.Certificado as CertificadoCarga, c.Cliente, cl.Nome 
                FROM tblcargas c
                LEFT JOIN tblclientes cl ON c.Cliente = cl.ClienteID
                WHERE c.CargasID = ?
            ");
            $cargaStmt->bind_param("i", $cargasid);
            $cargaStmt->execute();
            $cargaResult = $cargaStmt->get_result();
            $cargaData = $cargaResult->fetch_assoc();
            
            // Verificar se a carga tem certificação (2 = FSC, 3 = PEFC)
            $certificadoCarga = $cargaData['CertificadoCarga'] ?? 1;
            
            if ($certificadoCarga == 2 || $certificadoCarga == 3) {
                // Usar o próprio ID da certificação da carga (2 ou 3)
                $volumeData = getVolumeMalotes($link, $cargasid);
                $volumeMalotes = $volumeData['volume'];

                if ($volumeMalotes > 0) {
                    $venda_message = criarVendaAutomatica(
                        $link, 
                        $cargasid, 
                        $_POST['carga_nome'] ?? "Carga #{$cargasid}", 
                        $cargaData['Cliente'], 
                        $volumeMalotes,
                        $invoice_number, 
                        $certificadoCarga
                    );
                }
            }
        }
        
        mysqli_commit($link);
        
        $successMsg = "Carga atualizada com sucesso!";
        if (!empty($venda_message)) {
            $successMsg .= " " . $venda_message;
        }
        
        $_SESSION['success_message'] = $successMsg;
        
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
        
    } catch (Exception $e) {
        mysqli_rollback($link);
        error_log("Erro ao atualizar carga: " . $e->getMessage());
        $error = "Erro ao atualizar carga: " . $e->getMessage();
    }
}

// Parâmetros de busca e paginação
$search = isset($_GET['search']) ? $_GET['search'] : '';
$estado_filtro = isset($_GET['estado']) ? $_GET['estado'] : 'todos';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;

$resultado = buscarCargas($link, $search, $estado_filtro, $pagina, $registos_por_pagina);
$cargas = $resultado['dados'];
$total_registos = $resultado['total'];
$total_paginas = $resultado['total_paginas'];
$pagina_atual = $resultado['pagina_atual'];

$clientes = fetchAllClients($link);

$success_message = $_SESSION['success_message'] ?? null;
unset($_SESSION['success_message']);

$error_message = $_SESSION['error_message'] ?? null;
unset($_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <?php include 'header.php'; ?>
    <title>Atualizar Cargas</title>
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
            padding: 10px 15px;
            border-radius: 5px;
            margin-bottom: 15px;
            font-size: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05);
        }
        .pagination {
            margin: 20px 0;
        }
        .pagination .page-link {
            padding: 8px 12px;
            color: #007bff;
        }
        .page-item.active .page-link {
            background-color: #007bff;
            border-color: #007bff;
            color: white;
        }
        .page-item.disabled .page-link {
            color: var(--texto-suave);
        }
        
        /* Badges */
        .badge-estado {
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 500;
        }
        .badge-enviada {
            background-color: rgb(218, 241, 9);
            color: #000;
        }
        .badge-faturada {
            background-color: rgb(61, 235, 18);
            color: #000;
        }
        .badge-fsc {
            background-color: #2d6a4f;
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
        }
        .badge-pefc {
            background-color: #1b4332;
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
        }
        .badge-ambos {
            background-color: #40916c;
            color: white;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
        }
        .badge-sem-cert {
            background-color: var(--superficie-2);
            color: var(--texto-suave);
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
        }
        
        /* Form controls na tabela */
        .table .form-control-sm {
            padding: 0.2rem 0.4rem;
            font-size: 0.8rem;
            height: auto;
            line-height: 1.2;
            min-width: 100px;
        }
        .table .btn-sm {
            padding: 0.2rem 0.5rem;
            font-size: 0.8rem;
        }
        
        /* Botão Repor Estado 7 */
        .btn-repor-estado {
            background-color: #ffc107;
            color: #000;
            border: 1px solid #ffc107;
        }
        .btn-repor-estado:hover {
            background-color: #e0a800;
            border-color: #e0a800;
            color: #000;
        }
        
        /* Loading */
        .loading-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(255,255,255,0.8);
            z-index: 9999;
            justify-content: center;
            align-items: center;
        }
        .loading-overlay.show {
            display: flex;
        }
        
        /* Alert info */
        .alert-info-custom {
            background: #e7f3ff;
            border-left: 4px solid #007bff;
            padding: 12px 15px;
            margin-top: 15px;
            border-radius: 5px;
            font-size: 13px;
        }
        
        /* Link da carga */
        .carga-link {
            color: #007bff;
            text-decoration: none;
            font-weight: 500;
        }
        .carga-link:hover {
            text-decoration: underline;
            color: #0056b3;
        }
        
        /* Volume text */
        .volume-text {
            font-size: 11px;
            color: var(--texto-suave);
            display: block;
            margin-top: 2px;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .main-container {
                padding: 10px;
            }
            .table {
                font-size: 11px;
            }
            .table th, .table td {
                padding: 6px;
            }
            .filtro-bar .row > div {
                margin-bottom: 10px;
            }
        }

        .volume-tooltip {
            cursor: help;
            border-bottom: 1px dashed var(--borda);
            display: inline-block;
        }

        /* Estilo para o tooltip */
        .tooltip-inner {
            max-width: 350px !important;
            text-align: left !important;
            background-color: #2c3e50 !important;
            padding: 10px 15px !important;
        }

        /* Para tooltips com muitas medidas */
        .tooltip.show {
            opacity: 1 !important;
        }

        .tooltip-inner {
            max-height: 300px !important;
            overflow-y: auto !important;
        }

        /* Scrollbar personalizada */
        .tooltip-inner::-webkit-scrollbar {
            width: 4px;
        }

        .tooltip-inner::-webkit-scrollbar-track {
            background: #34495e;
            border-radius: 2px;
        }

        .tooltip-inner::-webkit-scrollbar-thumb {
            background: #5d7a9a;
            border-radius: 2px;
        }
        
        /* Modal de confirmação */
        .modal-confirm {
            color: #856404;
        }
        .modal-confirm .modal-header {
            background-color: #fff3cd;
            border-bottom: 1px solid #ffc107;
        }
        .modal-confirm .modal-footer {
            border-top: 1px solid #ffc107;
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
                    <h2><i class="fas fa-truck"></i> Gestão de Cargas</h2>
                    <p class="text-muted mb-0">Atualização de estado e faturação de cargas</p>
                </div>
            </div>
             
            <?php if (isset($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close btn-sm" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label"><i class="fas fa-search"></i> Pesquisar</label>
                        <input type="text" class="form-control" name="search" 
                               placeholder="Carga, Cliente ou Fatura..." 
                               value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label"><i class="fas fa-filter"></i> Estado</label>
                        <select class="form-select" name="estado">
                            <option value="todos" <?= $estado_filtro == 'todos' ? 'selected' : '' ?>>Todos</option>
                            <option value="8" <?= $estado_filtro == '8' ? 'selected' : '' ?>>Enviada</option>
                            <option value="9" <?= $estado_filtro == '9' ? 'selected' : '' ?>>Faturada</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <a href="?pagina=1" class="btn btn-outline-secondary w-100">
                            <i class="fas fa-sync"></i> Limpar
                        </a>
                    </div>
                </form>
            </div>
            
            <!-- Informação de registos -->
            <div class="info-registos d-flex justify-content-between align-items-center">
                <div>
                    <i class="fas fa-chart-line"></i> 
                    Total de registos: <strong><?= number_format($total_registos, 0, ',', '.') ?></strong>
                    <?php if ($total_registos > 0): ?>
                        | Página <strong><?= $pagina_atual ?></strong> de <strong><?= $total_paginas ?></strong>
                    <?php endif; ?>
                </div>
                <div class="col-md-1 d-flex align-items-end">
                        <select id="porPagina" class="form-select form-select-sm">
                            <option value="20" <?= $registos_por_pagina == 20 ? 'selected' : '' ?>>20 por página</option>
                            <option value="50" <?= $registos_por_pagina == 50 ? 'selected' : '' ?>>50 por página</option>
                            <option value="100" <?= $registos_por_pagina == 100 ? 'selected' : '' ?>>100 por página</option>
                            <option value="200" <?= $registos_por_pagina == 200 ? 'selected' : '' ?>>200 por página</option>
                        </select>
                    </div>
            </div>
            
            <!-- Tabela de Cargas -->
            <?php if ($cargas->num_rows === 0): ?>
                <div class="alert alert-info text-center py-4">
                    <i class="fas fa-inbox fa-2x mb-2"></i><br>
                    Nenhuma carga encontrada.
                </div>
            <?php else: ?>
                <div class="table-container">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Carga</th>
                                    <th>Cliente</th>
                                    <th>Data</th>
                                    <th>Certificação</th>
                                    <th>Volume</th>
                                    <th>Peso (kg)</th>
                                    <th>Data Faturação</th>
                                    <th>Nº Fatura</th>
                                    <th>Estado</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $cargas->fetch_assoc()): 
                                    $clienteInfo = $clientes[$row['Cliente']] ?? ['nome' => 'Cliente não encontrado', 'certificado' => ''];
                                    $nomeCliente = $clienteInfo['nome'];
                                    
                                    // Usar o campo Certificado da carga (1, 2 ou 3)
                                    $certificadoCarga = $row['CertificadoCarga'] ?? 1;
                                    $certBadge = getCertificacaoBadge($certificadoCarga);
                                    $volumeData = getVolumeMalotes($link, $row['CargasID']);
                                    $volumeMalotes = $volumeData['volume'];
                                    $totalMalotes = $volumeData['total_malotes'];

                                    // Buscar medidas para o tooltip
                                    $medidasMalotes = getMedidasMalotes($link, $row['CargasID']);

                                    // Badge de estado
                                    $estadoBadge = '';
                                    if ($row['Estado'] == 8) {
                                        $estadoBadge = '<span class="badge-estado badge-enviada"><i class="fas fa-paper-plane"></i> Enviada</span>';
                                    } elseif ($row['Estado'] == 9) {
                                        $estadoBadge = '<span class="badge-estado badge-faturada"><i class="fas fa-check-circle"></i> Faturada</span>';
                                    }
                                    
                                    // Verificar se a carga está com estado 8 ou 9 (bloqueada para edição de malotes)
                                    $cargaBloqueada = ($row['Estado'] >= 8);
                                ?>
                                    <tr>
                                        <td>
                                            <a href="editarcarga.php?carga=<?= (int)$row['CargasID'] ?>" class="carga-link">
                                                <?= htmlspecialchars($row['Carga']) ?>
                                            </a>
                                        </td>
                                        <td><?= htmlspecialchars($nomeCliente) ?></td>
                                        <td>
                                            <?php if (!empty($row['shipped_at'])): ?>
                                                <?= date('d/m/Y', strtotime($row['shipped_at'])) ?>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $certBadge ?></td>
                                        <td class="text-end">
                                            <?php if ($volumeMalotes > 0): ?>
                                                <?php 
                                                // Preparar o conteúdo do tooltip
                                                $tooltipContent = '';
                                                if (!empty($medidasMalotes)) {
                                                    $tooltipContent = '<div style="text-align: left;">';
                                                    $tooltipContent .= '<strong>Medidas:</strong><br>';
                                                    foreach ($medidasMalotes as $index => $medida) {
                                                        $tooltipContent .= '• ' . htmlspecialchars($medida) . '<br>';
                                                    }
                                                    $tooltipContent .= '</div>';
                                                } else {
                                                    $tooltipContent = 'Sem medidas registadas';
                                                }
                                                ?>
                                                <span class="volume-tooltip" 
                                                    data-bs-toggle="tooltip" 
                                                    data-bs-html="true"
                                                    data-bs-placement="top"
                                                    title="<?= htmlspecialchars($tooltipContent) ?>">
                                                    <strong><?= number_format($volumeMalotes, 3, ',', '.') ?></strong> m³
                                                    <small class="text-muted">(<?= $totalMalotes ?> malotes)</small>
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <input type="number" 
                                                   step="0.01"
                                                   min="0"
                                                   class="form-control form-control-sm text-end" 
                                                   name="peso_<?= $row['CargasID'] ?>" 
                                                   value="<?= htmlspecialchars($row['peso'] ?? 0) ?>"
                                                   form="form_<?= $row['CargasID'] ?>"
                                                   style="width: 100px; display: inline-block;">
                                        </td>
                                        <td>
                                            <input type="date" 
                                                   class="form-control form-control-sm" 
                                                   name="invoice_date_<?= $row['CargasID'] ?>" 
                                                   value="<?= htmlspecialchars($row['Fact_at'] ?? '') ?>"
                                                   form="form_<?= $row['CargasID'] ?>"
                                                   style="width: 140px; display: inline-block;">
                                        </td>
                                        <td>
                                            <input type="text" 
                                                   class="form-control form-control-sm" 
                                                   name="invoice_number_<?= $row['CargasID'] ?>" 
                                                   value="<?= htmlspecialchars($row['Fact_num'] ?? '') ?>"
                                                   placeholder="Nº Fatura"
                                                   form="form_<?= $row['CargasID'] ?>"
                                                   style="width: 120px; display: inline-block;">
                                        </td>
                                        <td><?= $estadoBadge ?></td>
                                        <td>
                                            <div class="d-flex gap-1 flex-wrap">
                                                <!-- Formulário de Atualização -->
                                                <form method="post" 
                                                      id="form_<?= $row['CargasID'] ?>" 
                                                      style="display: inline;">
                                                    <input type="hidden" name="cargasid" 
                                                           value="<?= (int)$row['CargasID'] ?>">
                                                    <input type="hidden" name="carga_nome" 
                                                           value="<?= htmlspecialchars($row['Carga']) ?>">
                                                    <input type="hidden" name="invoice_date" 
                                                           id="invoice_date_<?= $row['CargasID'] ?>">
                                                    <input type="hidden" name="invoice_number" 
                                                           id="invoice_number_<?= $row['CargasID'] ?>">
                                                    <input type="hidden" name="peso" 
                                                           id="peso_<?= $row['CargasID'] ?>">
                                                    <button type="submit" 
                                                            class="btn btn-primary btn-sm" 
                                                            name="update"
                                                            onclick="return updateFormFields(<?= $row['CargasID'] ?>)">
                                                        <i class="fas fa-save"></i>
                                                    </button>
                                                </form>
                                                
                                                <!-- Botão Repor Estado 7 (só aparece para cargas com estado 8 ou 9) -->
                                                <?php if ($cargaBloqueada): ?>
                                                    <form method="post" 
                                                          style="display: inline;"
                                                          onsubmit="return confirmReporEstado(<?= $row['CargasID'] ?>, '<?= addslashes($row['Carga']) ?>')">
                                                        <input type="hidden" name="cargasid" value="<?= (int)$row['CargasID'] ?>">
                                                        <button type="submit" 
                                                                class="btn btn-warning btn-sm btn-repor-estado" 
                                                                name="repor_estado_7"
                                                                title="Repor carga para Pronta a Carregar (permitir edição de malotes)">
                                                            <i class="fas fa-undo"></i>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Paginação -->
                <?php if ($total_paginas > 1): ?>
                <nav aria-label="Navegação de páginas">
                    <ul class="pagination justify-content-center">
                        <li class="page-item <?= $pagina_atual == 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estado=<?= $estado_filtro ?>&pagina=1&por_pagina=<?= $registos_por_pagina ?>">
                                <i class="fas fa-angle-double-left"></i>
                            </a>
                        </li>
                        
                        <li class="page-item <?= $pagina_atual == 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estado=<?= $estado_filtro ?>&pagina=<?= $pagina_atual - 1 ?>&por_pagina=<?= $registos_por_pagina ?>">
                                <i class="fas fa-angle-left"></i>
                            </a>
                        </li>
                        
                        <?php
                        $inicio = max(1, $pagina_atual - 2);
                        $fim = min($total_paginas, $pagina_atual + 2);
                        
                        if ($inicio > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($search) . '&estado=' . $estado_filtro . '&pagina=1&por_pagina=' . $registos_por_pagina . '">1</a></li>';
                            if ($inicio > 2) {
                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                        }
                        
                        for ($i = $inicio; $i <= $fim; $i++) {
                            $active = $i == $pagina_atual ? 'active' : '';
                            echo '<li class="page-item ' . $active . '">
                                    <a class="page-link" href="?search=' . urlencode($search) . '&estado=' . $estado_filtro . '&pagina=' . $i . '&por_pagina=' . $registos_por_pagina . '">' . $i . '</a>
                                  </li>';
                        }
                        
                        if ($fim < $total_paginas) {
                            if ($fim < $total_paginas - 1) {
                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                            echo '<li class="page-item"><a class="page-link" href="?search=' . urlencode($search) . '&estado=' . $estado_filtro . '&pagina=' . $total_paginas . '&por_pagina=' . $registos_por_pagina . '">' . $total_paginas . '</a></li>';
                        }
                        ?>
                        
                        <li class="page-item <?= $pagina_atual == $total_paginas ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estado=<?= $estado_filtro ?>&pagina=<?= $pagina_atual + 1 ?>&por_pagina=<?= $registos_por_pagina ?>">
                                <i class="fas fa-angle-right"></i>
                            </a>
                        </li>
                        
                        <li class="page-item <?= $pagina_atual == $total_paginas ? 'disabled' : '' ?>">
                            <a class="page-link" href="?search=<?= urlencode($search) ?>&estado=<?= $estado_filtro ?>&pagina=<?= $total_paginas ?>&por_pagina=<?= $registos_por_pagina ?>">
                                <i class="fas fa-angle-double-right"></i>
                            </a>
                        </li>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Modal de Confirmação para Repor Estado 7 -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content modal-confirm">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Confirmar Reposição de Estado</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p><strong>Tem a certeza que deseja repor esta carga para o estado 7?</strong></p>
                    <p><strong>Carga:</strong> <span id="confirmCargaNome"></span></p>
                    <div class="alert alert-warning">
                        <i class="fas fa-info-circle"></i> Esta ação irá:
                        <ul class="mb-0 mt-1">
                            <li>Alterar o estado da carga para <strong>7</strong></li>
                            <li>Alterar o estado de <strong>TODOS os malotes</strong> da carga para <strong>7</strong></li>
                            <li>Limpar os campos <strong>shipped_by</strong> e <strong>shipped_at</strong> da carga e dos malotes</li>
                            <li>Limpar os campos de faturação da carga (Fact_at, Fact_num)</li>
                            <li>Permitir novamente a adição/remoção de malotes</li>
                        </ul>
                    </div>
                    <p class="text-danger"><strong>Esta operação não pode ser desfeita!</strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <form method="post" id="formReporEstado" style="display: inline;">
                        <input type="hidden" name="cargasid" id="reporCargasId">
                        <button type="submit" name="repor_estado_7" class="btn btn-warning">
                            <i class="fas fa-undo"></i> Confirmar Reposição
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <script>
    function updateFormFields(cargaId) {
        const dateInput = document.querySelector('[name="invoice_date_' + cargaId + '"]');
        const numberInput = document.querySelector('[name="invoice_number_' + cargaId + '"]');
        const pesoInput = document.querySelector('[name="peso_' + cargaId + '"]');
        
        if (!dateInput.value && !numberInput.value) {
            if (!confirm('Nenhum dado de faturação preenchido. A carga permanecerá como "Enviada". Continuar?')) {
                return false;
            }
        } else if (dateInput.value && numberInput.value) {
            if (!confirm('Confirmar faturação desta carga?\n\nSerá criada uma venda automaticamente se o cliente tiver certificação.')) {
                return false;
            }
        }
        
        document.getElementById('invoice_date_' + cargaId).value = dateInput.value;
        document.getElementById('invoice_number_' + cargaId).value = numberInput.value;
        document.getElementById('peso_' + cargaId).value = pesoInput.value;
        
        return true;
    }
    
    function confirmReporEstado(cargaId, cargaNome) {
        document.getElementById('confirmCargaNome').textContent = cargaNome;
        document.getElementById('reporCargasId').value = cargaId;
        
        var modal = new bootstrap.Modal(document.getElementById('confirmModal'));
        modal.show();
        
        return false;
    }
    
    document.getElementById('porPagina').addEventListener('change', function() {
        var porPagina = this.value;
        var url = new URL(window.location.href);
        url.searchParams.set('por_pagina', porPagina);
        url.searchParams.set('pagina', 1);
        window.location.href = url.toString();
    });
    
    // Auto-dismiss alerts after 5 seconds
    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.alert-dismissible');
        alerts.forEach(alert => {
            setTimeout(() => {
                const closeButton = alert.querySelector('.btn-close');
                if (closeButton) {
                    closeButton.click();
                }
            }, 5000);
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        // Inicializar todos os tooltips
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl, {
                html: true,
                container: 'body',
                trigger: 'hover focus',
                delay: { show: 300, hide: 100 }
            });
        });
    });
    </script>
</body>
</html>