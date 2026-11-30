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

error_log("=== INÍCIO DA REQUISIÇÃO ===");
error_log("POST recebido: " . print_r($_POST, true));

// Configuração de paginação
$registros_por_pagina = isset($_GET['por_pagina']) ? intval($_GET['por_pagina']) : 20;

// ============================================
// FUNÇÃO PARA BUSCAR SALDOS DISPONÍVEIS (para o AJAX)
// ============================================

/**
 * Busca o saldo disponível para um produto e certificação específicos
 */
function buscarSaldoDisponivel($link, $produtoID, $certID) {
    $mapaProdutos = [
        1 => 'Madeira',
        2 => 'Serrim',
        3 => 'Estilha',
        4 => 'Casca'
    ];
    
    if (!isset($mapaProdutos[$produtoID])) {
        return ['cert' => 0, 'cont' => 0];
    }
    
    $nomeProduto = $mapaProdutos[$produtoID];
    $campoCert = "{$nomeProduto}CertDisponivel";
    $campoCont = "{$nomeProduto}ContDisponivel";
    
    $sql = "SELECT 
                COALESCE(SUM($campoCert), 0) as saldo_cert,
                COALESCE(SUM($campoCont), 0) as saldo_cont
            FROM tblcreditos 
            WHERE CertID = ? AND DataValidade >= CURDATE()";
    
    $stmt = $link->prepare($sql);
    $stmt->bind_param("i", $certID);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    
    return [
        'cert' => floatval($row['saldo_cert']),
        'cont' => floatval($row['saldo_cont'])
    ];
}

/**
 * Busca vendas com filtros e paginação
 */
function buscarVendas($link, $filtros = [], $pagina = 1, $por_pagina = 20)
{
    $offset = ($pagina - 1) * $por_pagina;
    $where_conditions = [];
    $params = [];
    $types = "";

    // Aplicar filtros
    if (!empty($filtros['cliente_id'])) {
        $where_conditions[] = "v.Cliente = ?";
        $params[] = $filtros['cliente_id'];
        $types .= "i";
    }

    if (!empty($filtros['cliente_nome'])) {
        $where_conditions[] = "cl.Nome LIKE ?";
        $params[] = "%" . $filtros['cliente_nome'] . "%";
        $types .= "s";
    }

    if (!empty($filtros['data_inicio'])) {
        $where_conditions[] = "v.DataVenda >= ?";
        $params[] = $filtros['data_inicio'];
        $types .= "s";
    }

    if (!empty($filtros['data_fim'])) {
        $where_conditions[] = "v.DataVenda <= ?";
        $params[] = $filtros['data_fim'];
        $types .= "s";
    }

    if (!empty($filtros['cert_id'])) {
        $where_conditions[] = "v.CertID = ?";
        $params[] = $filtros['cert_id'];
        $types .= "i";
    }

    if (!empty($filtros['produto_id'])) {
        $where_conditions[] = "v.ProdutoID = ?";
        $params[] = $filtros['produto_id'];
        $types .= "i";
    }

    if (isset($filtros['estado']) && $filtros['estado'] !== 'todos') {
        $where_conditions[] = "v.Estado = ?";
        $params[] = intval($filtros['estado']);
        $types .= "i";
    } else {
        $where_conditions[] = "v.Estado = 1";
    }

    $where_clause = empty($where_conditions) ? "" : "WHERE " . implode(" AND ", $where_conditions);

    // Query principal
    $sql = "SELECT 
                v.VendaID, v.DataVenda, v.Volume, v.Alegacao, v.guia, v.Cliente,
                v.Created_at, v.Estado, v.ProdutoID, v.CertID,
                p.Nome as Produto, 
                c.Tipo as Certificacao, 
                cl.Nome as ClienteNome,
                (v.Volume * (v.Alegacao / 100)) as VolumeCertificado,
                (v.Volume * (1 - v.Alegacao / 100)) as VolumeControlado
            FROM tblvendas v
            JOIN tblprodutos p ON p.ProdutoID = v.ProdutoID
            JOIN tblcertificacao c ON c.CertID = v.CertID
            LEFT JOIN tblclientes cl ON cl.ClienteID = v.Cliente
            $where_clause
            ORDER BY v.DataVenda DESC, v.VendaID DESC
            LIMIT ? OFFSET ?";

    // Query de contagem
    $count_sql = "SELECT COUNT(*) as total 
                  FROM tblvendas v 
                  LEFT JOIN tblclientes cl ON cl.ClienteID = v.Cliente 
                  $where_clause";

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

/**
 * Devolve créditos de uma venda (quando edita ou anula)
 */
function devolverCreditos($link, $vendaID)
{
    // Buscar os movimentos de CONSUMO desta venda
    $stmt = $link->prepare("SELECT * FROM tblmovimentos_credito WHERE VendaID = ? AND Tipo = 'CONSUMO'");
    $stmt->bind_param("i", $vendaID);
    $stmt->execute();
    $movimentos = $stmt->get_result();

    if ($movimentos->num_rows === 0) {
        error_log("Nenhum movimento encontrado para a venda ID: {$vendaID}");
        return true;
    }

    while ($mov = $movimentos->fetch_assoc()) {
        // Devolver créditos para cada CreditoID
        if ($mov['MadeiraCert'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET MadeiraCertDisponivel = MadeiraCertDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['MadeiraCert'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['SerrimCert'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET SerrimCertDisponivel = SerrimCertDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['SerrimCert'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['EstilhaCert'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET EstilhaCertDisponivel = EstilhaCertDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['EstilhaCert'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['CascaCert'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET CascaCertDisponivel = CascaCertDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['CascaCert'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['MadeiraCont'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET MadeiraContDisponivel = MadeiraContDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['MadeiraCont'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['SerrimCont'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET SerrimContDisponivel = SerrimContDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['SerrimCont'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['EstilhaCont'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET EstilhaContDisponivel = EstilhaContDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['EstilhaCont'], $mov['CreditoID']);
            $update->execute();
        }

        if ($mov['CascaCont'] > 0) {
            $update = $link->prepare("UPDATE tblcreditos SET CascaContDisponivel = CascaContDisponivel + ? WHERE CreditoID = ?");
            $update->bind_param("di", $mov['CascaCont'], $mov['CreditoID']);
            $update->execute();
        }

        // Registar movimento de devolução
        $movSql = "INSERT INTO tblmovimentos_credito (
            CreditoID, Tipo, Certificacao, VendaID, 
            MadeiraCert, SerrimCert, EstilhaCert, CascaCert,
            MadeiraCont, SerrimCont, EstilhaCont, CascaCont,
            DocumentoRef, DataMovimento
        ) VALUES (?, 'DEVOLUCAO', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";

        $movStmt = $link->prepare($movSql);
        $ref = "Devolução da venda ID: {$vendaID}";
        
        $movStmt->bind_param(
            "iiidddddddds",
            $mov['CreditoID'], $mov['Certificacao'], $vendaID,
            $mov['MadeiraCert'], $mov['SerrimCert'], $mov['EstilhaCert'], $mov['CascaCert'],
            $mov['MadeiraCont'], $mov['SerrimCont'], $mov['EstilhaCont'], $mov['CascaCont'],
            $ref
        );
        $movStmt->execute();

        error_log("Devolvidos créditos da venda {$vendaID} - CreditoID: {$mov['CreditoID']}");
    }

    return true;
}

/**
 * Consome créditos de uma venda
 */
function consumirCredito($link, $produto, $alegacao, $certID, $volume, $vendaID = null)
{
    error_log("=== consumirCredito chamada ===");
    error_log("Produto: $produto, Alegacao: $alegacao, CertID: $certID, Volume: $volume, VendaID: $vendaID");

    // Validações
    if ($volume <= 0) {
        throw new Exception("Volume deve ser maior que zero");
    }

    if ($alegacao < 0 || $alegacao > 100) {
        throw new Exception("Alegação deve estar entre 0 e 100");
    }

    $mapaProdutos = [
        1 => 'Madeira',
        2 => 'Serrim',
        3 => 'Estilha',
        4 => 'Casca'
    ];

    if (!isset($mapaProdutos[$produto])) {
        throw new Exception("Produto inválido: {$produto}");
    }

    $nomeProduto = $mapaProdutos[$produto];
    $percentualCert = $alegacao / 100;
    $percentualCont = 1 - $percentualCert;
    $volumeCert = $volume * $percentualCert;
    $volumeCont = $volume * $percentualCont;

    error_log("NomeProduto: $nomeProduto, VolumeCert: $volumeCert, VolumeCont: $volumeCont");

    // Consumir créditos certificados
    if ($volumeCert > 0) {
        $campoCertDisponivel = "{$nomeProduto}CertDisponivel";
        $sql = "SELECT CreditoID, {$campoCertDisponivel} as disponivel 
                FROM tblcreditos 
                WHERE CertID = ? AND {$campoCertDisponivel} > 0 AND DataValidade >= CURDATE() 
                ORDER BY DataCriacao ASC";

        error_log("SQL Cert: " . $sql);
        $stmt = $link->prepare($sql);

        if (!$stmt) {
            throw new Exception("Erro na preparação da query Cert: " . $link->error);
        }

        $stmt->bind_param("i", $certID);

        if (!$stmt->execute()) {
            throw new Exception("Erro na execução da query Cert: " . $stmt->error);
        }

        $res = $stmt->get_result();
        $volumeCertRestante = $volumeCert;

        if ($res->num_rows == 0) {
            throw new Exception("Nenhum crédito CERTIFICADO disponível para CertID $certID");
        }

        while (($row = $res->fetch_assoc()) && $volumeCertRestante > 0) {
            $disponivel = floatval($row['disponivel']);
            if ($disponivel > 0) {
                $usar = min($volumeCertRestante, $disponivel);
                
                $updateSql = "UPDATE tblcreditos SET {$campoCertDisponivel} = {$campoCertDisponivel} - ? WHERE CreditoID = ?";
                $updateStmt = $link->prepare($updateSql);
                $updateStmt->bind_param("di", $usar, $row['CreditoID']);
                
                if (!$updateStmt->execute()) {
                    throw new Exception("Erro ao atualizar crédito: " . $updateStmt->error);
                }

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

                if (!$movStmt) {
                    throw new Exception("Erro na preparação do movimento: " . $link->error);
                }

                $ref = "VENDA - Produto: {$nomeProduto}, Volume: {$usar} m³, Alegação: {$alegacao}%";
                $movStmt->bind_param(
                    "iiidddds",
                    $row['CreditoID'], $certID, $vendaID,
                    $madeiraCert, $serrimCert, $estilhaCert, $cascaCert,
                    $ref
                );

                if (!$movStmt->execute()) {
                    throw new Exception("Erro ao registar movimento: " . $movStmt->error);
                }

                $volumeCertRestante -= $usar;
                error_log("Consumido {$usar} m³ CERTIFICADO do crédito {$row['CreditoID']}");
            }
        }

        if ($volumeCertRestante > 0) {
            throw new Exception("Crédito CERTIFICADO insuficiente. Faltam {$volumeCertRestante} m³");
        }
    }

    // Consumir créditos controlados
    if ($volumeCont > 0) {
        $campoContDisponivel = "{$nomeProduto}ContDisponivel";
        $sql = "SELECT CreditoID, {$campoContDisponivel} as disponivel 
                FROM tblcreditos 
                WHERE CertID = ? AND {$campoContDisponivel} > 0 AND DataValidade >= CURDATE() 
                ORDER BY DataCriacao ASC";

        error_log("SQL Cont: " . $sql);
        $stmt = $link->prepare($sql);

        if (!$stmt) {
            throw new Exception("Erro na preparação da query Cont: " . $link->error);
        }

        $stmt->bind_param("i", $certID);

        if (!$stmt->execute()) {
            throw new Exception("Erro na execução da query Cont: " . $stmt->error);
        }

        $res = $stmt->get_result();
        $volumeContRestante = $volumeCont;

        if ($res->num_rows == 0) {
            throw new Exception("Nenhum crédito CONTROLADO disponível para CertID $certID");
        }

        while (($row = $res->fetch_assoc()) && $volumeContRestante > 0) {
            $disponivel = floatval($row['disponivel']);
            if ($disponivel > 0) {
                $usar = min($volumeContRestante, $disponivel);
                
                $updateSql = "UPDATE tblcreditos SET {$campoContDisponivel} = {$campoContDisponivel} - ? WHERE CreditoID = ?";
                $updateStmt = $link->prepare($updateSql);
                $updateStmt->bind_param("di", $usar, $row['CreditoID']);
                
                if (!$updateStmt->execute()) {
                    throw new Exception("Erro ao atualizar crédito Cont: " . $updateStmt->error);
                }

                $madeiraCont = ($nomeProduto == 'Madeira') ? $usar : 0;
                $serrimCont = ($nomeProduto == 'Serrim') ? $usar : 0;
                $estilhaCont = ($nomeProduto == 'Estilha') ? $usar : 0;
                $cascaCont = ($nomeProduto == 'Casca') ? $usar : 0;

                $movSql = "INSERT INTO tblmovimentos_credito (
                    CreditoID, Tipo, Certificacao, VendaID,
                    MadeiraCert, SerrimCert, EstilhaCert, CascaCert,
                    MadeiraCont, SerrimCont, EstilhaCont, CascaCont,
                    DocumentoRef, DataMovimento
                ) VALUES (?, 'CONSUMO', ?, ?, 0, 0, 0, 0, ?, ?, ?, ?, ?, NOW())";

                $movStmt = $link->prepare($movSql);

                if (!$movStmt) {
                    throw new Exception("Erro na preparação do movimento Cont: " . $link->error);
                }

                $ref = "VENDA - Produto: {$nomeProduto}, Volume: {$usar} m³, Alegação: {$alegacao}%";
                $movStmt->bind_param(
                    "iiidddds",
                    $row['CreditoID'], $certID, $vendaID,
                    $madeiraCont, $serrimCont, $estilhaCont, $cascaCont,
                    $ref
                );

                if (!$movStmt->execute()) {
                    throw new Exception("Erro ao registar movimento Cont: " . $movStmt->error);
                }

                $volumeContRestante -= $usar;
                error_log("Consumido {$usar} m³ CONTROLADO do crédito {$row['CreditoID']}");
            }
        }

        if ($volumeContRestante > 0) {
            throw new Exception("Crédito CONTROLADO insuficiente. Faltam {$volumeContRestante} m³");
        }
    }

    error_log("=== CONSUMO REALIZADO COM SUCESSO ===");
    return true;
}

// ============================================
// Buscar dados para filtros e selects
// ============================================

// Buscar apenas clientes com certificação (FSC, PEFC ou AMBOS) e ativos
$clientes = $link->query("
    SELECT ClienteID, Nome, Certificado 
    FROM tblclientes 
    WHERE Estado = 1 
    AND Certificado IN ('FSC', 'PEFC', 'AMBOS')
    ORDER BY Nome
");
$todosClientes = $clientes ? $clientes->fetch_all(MYSQLI_ASSOC) : [];

$produtos = $link->query("SELECT ProdutoID, Nome FROM tblprodutos");
$todosProdutos = $produtos ? $produtos->fetch_all(MYSQLI_ASSOC) : [];

$certificacoes = $link->query("SELECT CertID, Tipo FROM tblcertificacao WHERE CertID > 1");
$todasCertificacoes = $certificacoes ? $certificacoes->fetch_all(MYSQLI_ASSOC) : [];

// ============================================
// Processar requisições AJAX
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    header('Content-Type: application/json');

    // Buscar saldo disponível (nova ação)
    if (isset($_POST['action']) && $_POST['action'] === 'get_saldo') {
        try {
            $produtoID = intval($_POST['produto_id']);
            $certID = intval($_POST['cert_id']);
            
            $saldo = buscarSaldoDisponivel($link, $produtoID, $certID);
            
            echo json_encode([
                'success' => true, 
                'saldo_cert' => $saldo['cert'],
                'saldo_cont' => $saldo['cont']
            ]);
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Criar nova venda
    if (isset($_POST['action']) && $_POST['action'] === 'create') {
        try {
            // Validação dos campos
            $camposObrigatorios = ['ProdutoID', 'CertID', 'Volume', 'DataVenda', 'ClienteID'];
            $missing = [];
            
            foreach ($camposObrigatorios as $campo) {
                if (empty($_POST[$campo])) {
                    $missing[] = $campo;
                }
            }
            
            if (!empty($missing)) {
                throw new Exception("Campos obrigatórios faltando: " . implode(', ', $missing));
            }
            
            $volume = floatval($_POST['Volume']);
            $alegacao = isset($_POST['Alegacao']) ? intval($_POST['Alegacao']) : 0;
            $produtoID = intval($_POST['ProdutoID']);
            $certID = intval($_POST['CertID']);
            $clienteID = intval($_POST['ClienteID']);
            $dataVenda = $_POST['DataVenda'];
            $guia = $_POST['guia'] ?? '';
            
            if ($volume <= 0) {
                throw new Exception("Volume deve ser maior que zero");
            }
            if ($alegacao < 0 || $alegacao > 100) {
                throw new Exception("Alegação deve estar entre 0 e 100");
            }
            if (!strtotime($dataVenda)) {
                throw new Exception("Data de venda inválida");
            }
            
            // Verificar se há saldo suficiente ANTES de processar
            $saldo = buscarSaldoDisponivel($link, $produtoID, $certID);
            $volumeCert = $volume * ($alegacao / 100);
            $volumeCont = $volume * (1 - $alegacao / 100);
            
            if ($volumeCert > $saldo['cert']) {
                throw new Exception("Saldo CERTIFICADO insuficiente! Disponível: " . number_format($saldo['cert'], 3, ',', '.') . " m³, Necessário: " . number_format($volumeCert, 3, ',', '.') . " m³");
            }
            
            if ($volumeCont > $saldo['cont']) {
                throw new Exception("Saldo CONTROLADO insuficiente! Disponível: " . number_format($saldo['cont'], 3, ',', '.') . " m³, Necessário: " . number_format($volumeCont, 3, ',', '.') . " m³");
            }
            
            $link->begin_transaction();
            
            // Registar a venda para obter o ID
            $stmt = $link->prepare("INSERT INTO tblvendas
                (ProdutoID, CertID, Volume, Alegacao, DataVenda, guia, Cliente, Estado, Created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW())");
            
            if (!$stmt) {
                throw new Exception("Erro na preparação da venda: " . $link->error);
            }
            
            $stmt->bind_param(
                "iidsssi",
                $produtoID,
                $certID,
                $volume,
                $alegacao,
                $dataVenda,
                $guia,
                $clienteID
            );
            
            if (!$stmt->execute()) {
                throw new Exception("Erro ao registar venda: " . $stmt->error);
            }
            
            $vendaId = $stmt->insert_id;
            
            // Consumir créditos com o VendaID
            consumirCredito($link, $produtoID, $alegacao, $certID, $volume, $vendaId);
            
            $link->commit();
            
            echo json_encode(['success' => true, 'message' => "Venda registada com sucesso! ID: {$vendaId}"]);
        } catch (Exception $e) {
            $link->rollback();
            error_log("Erro na criação da venda: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Anular venda
    if (isset($_POST['action']) && $_POST['action'] === 'anular') {
        try {
            $id = $_POST['id'];

            // Buscar dados da venda
            $stmt = $link->prepare("SELECT * FROM tblvendas WHERE VendaID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $venda = $stmt->get_result()->fetch_assoc();

            if (!$venda) {
                throw new Exception("Venda não encontrada");
            }

            if ($venda['Estado'] == 0) {
                throw new Exception("Venda já está anulada");
            }

            $link->begin_transaction();

            // Devolver créditos
            devolverCreditos($link, $id);

            // Marcar como anulada
            $update = $link->prepare("UPDATE tblvendas SET Estado = 0, Canceled_by = ?, Canceled_at = NOW() WHERE VendaID = ?");
            $update->bind_param("si", $_SESSION['username'], $id);
            $update->execute();

            $link->commit();

            echo json_encode(['success' => true, 'message' => 'Venda anulada e créditos devolvidos com sucesso!']);
        } catch (Exception $e) {
            $link->rollback();
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Buscar dados da venda para edição
    if (isset($_POST['action']) && $_POST['action'] === 'get_venda') {
        try {
            $id = $_POST['id'];
            
            $stmt = $link->prepare("SELECT VendaID, DataVenda, Cliente, ProdutoID, CertID, Alegacao, Volume, guia FROM tblvendas WHERE VendaID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $venda = $stmt->get_result()->fetch_assoc();
            
            if ($venda) {
                echo json_encode(['success' => true, 'dados' => $venda]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Venda não encontrada']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Editar venda completa
    if (isset($_POST['action']) && $_POST['action'] === 'update') {
        try {
            $id = $_POST['id'];
            $novoProdutoID = intval($_POST['ProdutoID']);
            $novaCertID = intval($_POST['CertID']);
            $novaAlegacao = intval($_POST['Alegacao']);
            $novoVolume = floatval($_POST['Volume']);
            $novaGuia = $_POST['guia'];
            $novaDataVenda = $_POST['DataVenda'];
            $novoClienteID = intval($_POST['ClienteID']);

            error_log("=== EDITANDO VENDA ID: $id ===");
            error_log("Novos valores: Produto=$novoProdutoID, Cert=$novaCertID, Alegacao=$novaAlegacao, Volume=$novoVolume, Data=$novaDataVenda, Cliente=$novoClienteID");

            // Buscar dados atuais da venda
            $stmt = $link->prepare("SELECT * FROM tblvendas WHERE VendaID = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $vendaAtual = $stmt->get_result()->fetch_assoc();

            if (!$vendaAtual) {
                throw new Exception("Venda não encontrada");
            }

            // Só recalcular créditos se algo relevante mudou
            $precisaRecalcularCreditos = (
                intval($vendaAtual['ProdutoID']) !== $novoProdutoID ||
                intval($vendaAtual['CertID']) !== $novaCertID ||
                intval($vendaAtual['Alegacao']) !== $novaAlegacao ||
                abs(floatval($vendaAtual['Volume']) - $novoVolume) > 0.0001
            );

            error_log("Precisa recalcular créditos? " . ($precisaRecalcularCreditos ? 'SIM' : 'NÃO'));

            if ($precisaRecalcularCreditos) {
                // Verificar saldo disponível para os novos valores
                $saldo = buscarSaldoDisponivel($link, $novoProdutoID, $novaCertID);
                $novoVolumeCert = $novoVolume * ($novaAlegacao / 100);
                $novoVolumeCont = $novoVolume * (1 - $novaAlegacao / 100);

                // Se produto/certificação não mudaram, o saldo atual já não inclui o que
                // esta venda tem reservado — temos de somar de volta antes de comparar,
                // porque só vamos devolver e reconsumir depois de validar.
                if (intval($vendaAtual['ProdutoID']) === $novoProdutoID && intval($vendaAtual['CertID']) === $novaCertID) {
                    $volumeCertAtual = floatval($vendaAtual['Volume']) * (floatval($vendaAtual['Alegacao']) / 100);
                    $volumeContAtual = floatval($vendaAtual['Volume']) * (1 - floatval($vendaAtual['Alegacao']) / 100);
                    $saldo['cert'] += $volumeCertAtual;
                    $saldo['cont'] += $volumeContAtual;
                }

                if ($novoVolumeCert > $saldo['cert']) {
                    throw new Exception("Saldo CERTIFICADO insuficiente! Disponível: " . number_format($saldo['cert'], 3, ',', '.') . " m³, Necessário: " . number_format($novoVolumeCert, 3, ',', '.') . " m³");
                }

                if ($novoVolumeCont > $saldo['cont']) {
                    throw new Exception("Saldo CONTROLADO insuficiente! Disponível: " . number_format($saldo['cont'], 3, ',', '.') . " m³, Necessário: " . number_format($novoVolumeCont, 3, ',', '.') . " m³");
                }
            }

            error_log("Venda atual: " . print_r($vendaAtual, true));

            $link->begin_transaction();

            if ($precisaRecalcularCreditos) {
                error_log("Devolvendo créditos da venda ID: $id");
                devolverCreditos($link, $id);

                error_log("Consumindo novos créditos");
                consumirCredito($link, $novoProdutoID, $novaAlegacao, $novaCertID, $novoVolume, $id);
            } else {
                error_log("Sem alteração em Produto/Cert/Alegação/Volume - a saltar devolução/consumo de créditos");
            }

            // Atualizar venda com todos os campos (isto acontece sempre)
            $update = $link->prepare("UPDATE tblvendas 
                SET ProdutoID = ?, CertID = ?, Alegacao = ?, Volume = ?, guia = ?, DataVenda = ?, Cliente = ?, 
                    Edited_by = ?, Edited_at = NOW() 
                WHERE VendaID = ?");
            
            $update->bind_param(
                "iiidssisi", 
                $novoProdutoID, 
                $novaCertID, 
                $novaAlegacao, 
                $novoVolume, 
                $novaGuia, 
                $novaDataVenda, 
                $novoClienteID, 
                $_SESSION['username'], 
                $id
            );

            if (!$update->execute()) {
                throw new Exception("Erro ao atualizar venda: " . $update->error);
            }

            $link->commit();
            error_log("=== EDIÇÃO CONCLUÍDA COM SUCESSO ===");
            echo json_encode(['success' => true, 'message' => 'Venda atualizada com sucesso!']);
        } catch (Exception $e) {
            $link->rollback();
            error_log("ERRO NA EDIÇÃO: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// ============================================
// Parâmetros de filtro
// ============================================

$filtro_cliente_id = isset($_GET['cliente_id']) ? intval($_GET['cliente_id']) : '';
$filtro_data_inicio = isset($_GET['data_inicio']) ? $_GET['data_inicio'] : '';
$filtro_data_fim = isset($_GET['data_fim']) ? $_GET['data_fim'] : '';
$filtro_cert = isset($_GET['cert_id']) ? intval($_GET['cert_id']) : '';
$filtro_produto = isset($_GET['produto_id']) ? intval($_GET['produto_id']) : '';
$filtro_estado = isset($_GET['estado']) ? $_GET['estado'] : '1';
$pagina = isset($_GET['pagina']) ? intval($_GET['pagina']) : 1;

$filtros = [
    'cliente_id' => $filtro_cliente_id,
    'data_inicio' => $filtro_data_inicio,
    'data_fim' => $filtro_data_fim,
    'cert_id' => $filtro_cert,
    'produto_id' => $filtro_produto,
    'estado' => $filtro_estado
];

$resultado = buscarVendas($link, $filtros, $pagina, $registros_por_pagina);
$vendas = $resultado['dados'];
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
    <title>Gestão de Vendas</title>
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
        .badge-fsc {
            background-color: #2d6a4f;
            color: white;
            padding: 5px 10px;
            border-radius: 5px;
            font-size: 11px;
        }
        .badge-pefc {
            background-color: #1b4332;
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
            max-width: 700px;
        }
        .preview-info {
            background: #e7f3ff;
            padding: 10px;
            border-radius: 5px;
            margin-top: 10px;
            font-size: 12px;
        }
        .info-movimentos {
            background: var(--superficie-2);
            border-left: 3px solid #17a2b8;
            padding: 8px;
            margin-top: 5px;
            font-size: 11px;
            cursor: pointer;
        }
        .info-movimentos:hover {
            background: var(--superficie-2);
        }
        .saldo-info {
            background: #d4edda;
            border-left: 4px solid #28a745;
            padding: 8px 12px;
            margin-top: 8px;
            border-radius: 5px;
            font-size: 13px;
        }
        .saldo-info i {
            color: #28a745;
        }
        .saldo-insuficiente {
            background: #f8d7da;
            border-left-color: #dc3545;
        }
        .saldo-insuficiente i {
            color: #dc3545;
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
                    <h2><i class="fas fa-shopping-cart"></i> Gestão de Vendas</h2>
                    <p class="text-muted mb-0">Consulta, criação, edição e anulação de vendas</p>
                </div>
                <?php if (podeVerPrecos()): ?>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createVendaModal">
                    <i class="fas fa-plus"></i> Nova Venda
                </button>
                <?php endif; ?>
            </div>

            <!-- Filtros -->
            <div class="filtro-bar">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">Cliente</label>
                        <select class="form-select" name="cliente_id">
                            <option value="">Todos os clientes</option>
                            <?php foreach ($todosClientes as $cli): ?>
                                <option value="<?= $cli['ClienteID'] ?>" <?= $filtro_cliente_id == $cli['ClienteID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cli['Nome']) ?>
                                    <?php if ($cli['Certificado'] == 'FSC'): ?>
                                        (FSC)
                                    <?php elseif ($cli['Certificado'] == 'PEFC'): ?>
                                        (PEFC)
                                    <?php elseif ($cli['Certificado'] == 'AMBOS'): ?>
                                        (FSC/PEFC)
                                    <?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Data Início</label>
                        <input type="date" class="form-control" name="data_inicio" value="<?= htmlspecialchars($filtro_data_inicio) ?>">
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Data Fim</label>
                        <input type="date" class="form-control" name="data_fim" value="<?= htmlspecialchars($filtro_data_fim) ?>">
                    </div>

                    <div class="col-md-1">
                        <label class="form-label">Certificação</label>
                        <select class="form-select" name="cert_id">
                            <option value="">Todas</option>
                            <?php foreach ($todasCertificacoes as $cert): ?>
                                <option value="<?= $cert['CertID'] ?>" <?= $filtro_cert == $cert['CertID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($cert['Tipo']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-1">
                        <label class="form-label">Produto</label>
                        <select class="form-select" name="produto_id">
                            <option value="">Todos</option>
                            <?php foreach ($todosProdutos as $prod): ?>
                                <option value="<?= $prod['ProdutoID'] ?>" <?= $filtro_produto == $prod['ProdutoID'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($prod['Nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-1">
                        <label class="form-label">Estado</label>
                        <select class="form-select" name="estado">
                            <option value="1" <?= $filtro_estado == '1' ? 'selected' : '' ?>>Ativas</option>
                            <option value="0" <?= $filtro_estado == '0' ? 'selected' : '' ?>>Anuladas</option>
                            <option value="todos" <?= $filtro_estado == 'todos' ? 'selected' : '' ?>>Todas</option>
                        </select>
                    </div>

                    <div class="col-md-1 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search"></i> Filtrar
                        </button>
                    </div>

                    <div class="col-md-1 d-flex align-items-end">
                        <a href="?estado=1" class="btn btn-secondary w-100">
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

            <!-- Tabela de Vendas -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Data</th>
                                <th>Cliente</th>
                                <th>Certificação</th>
                                <th>Produto</th>
                                <th>Alegação</th>
                                <th>Volume</th>
                                <th>Certificado</th>
                                <th>Controlado</th>
                                <th>Guia</th>
                                <th>Estado</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($vendas && $vendas->num_rows > 0): ?>
                                <?php while ($row = $vendas->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo date('d/m/Y', strtotime($row['DataVenda'])); ?></td>
                                        <td><?php echo htmlspecialchars($row['ClienteNome'] ?? '-'); ?></td>
                                        <td>
                                            <?php if ($row['Certificacao'] == 'FSC'): ?>
                                                <span class="badge-fsc">FSC</span>
                                            <?php elseif ($row['Certificacao'] == 'PEFC'): ?>
                                                <span class="badge-pefc">PEFC</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?= $row['Certificacao'] ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['Produto']); ?></td>
                                        <td class="text-center"><?php echo $row['Alegacao']; ?>%</td>
                                        <td class="text-end"><strong><?php echo number_format($row['Volume'], 3, ',', '.'); ?> m³</strong></td>
                                        <td class="text-end text-success"><?php echo number_format($row['VolumeCertificado'], 3, ',', '.'); ?> m³</td>
                                        <td class="text-end text-warning"><?php echo number_format($row['VolumeControlado'], 3, ',', '.'); ?> m³</td>
                                        <td><?php echo htmlspecialchars($row['guia'] ?? '-'); ?></td>
                                        <td>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <span class="badge-active"><i class="fas fa-check-circle"></i> Ativa</span>
                                            <?php else: ?>
                                                <span class="badge-inactive"><i class="fas fa-ban"></i> Anulada</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-primary btn-edit" data-id="<?php echo $row['VendaID']; ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <?php if (podeVerPrecos()): ?>
                                            <?php if ($row['Estado'] == 1): ?>
                                                <button class="btn btn-sm btn-danger btn-cancel" data-id="<?php echo $row['VendaID']; ?>">
                                                    <i class="fas fa-ban"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php endif; ?>
                                            <button class="btn btn-sm btn-info btn-movimentos" data-id="<?php echo $row['VendaID']; ?>">
                                                <i class="fas fa-history"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="11" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox fa-2x"></i><br>
                                        Nenhuma venda encontrada.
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

    <!-- Modal de Criação de Venda -->
    <div class="modal fade" id="createVendaModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-plus"></i> Registar Nova Venda</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="createForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="create">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Data Venda *</label>
                                <input type="date" name="DataVenda" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Certificação *</label>
                                <select name="CertID" class="form-select" required id="create_cert">
                                    <option value="">Selecione...</option>
                                    <?php foreach ($todasCertificacoes as $cert): ?>
                                        <option value="<?= $cert['CertID'] ?>"><?= htmlspecialchars($cert['Tipo']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Produto *</label>
                                <select name="ProdutoID" class="form-select" required id="create_produto">
                                    <option value="">Selecione...</option>
                                    <?php foreach ($todosProdutos as $prod): ?>
                                        <option value="<?= $prod['ProdutoID'] ?>"><?= htmlspecialchars($prod['Nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label class="form-label">% Alegação *</label>
                                <input type="number" step="1" min="0" max="100" name="Alegacao" class="form-control" id="create_alegacao" value="0" required>
                            </div>

                            <div class="col-md-3 mb-3">
                                <label class="form-label">Volume (m³) *</label>
                                <input type="number" step="0.001" name="Volume" class="form-control" placeholder="0.000" required id="create_volume">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Guia/Nota</label>
                                <input type="text" name="guia" class="form-control" placeholder="Nº Guia">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Cliente *</label>
                                <select name="ClienteID" class="form-select" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach ($todosClientes as $cli): ?>
                                        <option value="<?= $cli['ClienteID'] ?>">
                                            <?= htmlspecialchars($cli['Nome']) ?>
                                            <?php if ($cli['Certificado'] == 'FSC'): ?>
                                                (FSC)
                                            <?php elseif ($cli['Certificado'] == 'PEFC'): ?>
                                                (PEFC)
                                            <?php elseif ($cli['Certificado'] == 'AMBOS'): ?>
                                                (FSC/PEFC)
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Apenas clientes com certificação aparecem</small>
                            </div>
                        </div>

                        <!-- Área para mostrar o saldo disponível -->
                        <div id="saldoInfo" class="saldo-info" style="display: none;">
                            <i class="fas fa-chart-line"></i> <strong>Saldo Disponível:</strong><br>
                            <span id="saldoText"></span>
                        </div>

                        <div id="createPreview" class="preview-info" style="display: none;">
                            <strong>📊 Pré-visualização:</strong><br>
                            <span id="createPreviewText"></span>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Registar Venda</button>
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
                    <h5 class="modal-title"><i class="fas fa-edit"></i> Editar Venda</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form id="editForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="id" id="edit_id">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Data Venda *</label>
                                <input type="date" class="form-control" name="DataVenda" id="edit_data_venda" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Cliente *</label>
                                <select class="form-select" name="ClienteID" id="edit_cliente" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach ($todosClientes as $cli): ?>
                                        <option value="<?= $cli['ClienteID'] ?>">
                                            <?= htmlspecialchars($cli['Nome']) ?>
                                            <?php if ($cli['Certificado'] == 'FSC'): ?>
                                                (FSC)
                                            <?php elseif ($cli['Certificado'] == 'PEFC'): ?>
                                                (PEFC)
                                            <?php elseif ($cli['Certificado'] == 'AMBOS'): ?>
                                                (FSC/PEFC)
                                            <?php endif; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">Apenas aparecem clientes com certificação</small>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Certificação *</label>
                                <select class="form-select" name="CertID" id="edit_cert" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach ($todasCertificacoes as $cert): ?>
                                        <option value="<?= $cert['CertID'] ?>"><?= htmlspecialchars($cert['Tipo']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Produto *</label>
                                <select class="form-select" name="ProdutoID" id="edit_produto" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach ($todosProdutos as $prod): ?>
                                        <option value="<?= $prod['ProdutoID'] ?>"><?= htmlspecialchars($prod['Nome']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label">Alegação (%) *</label>
                                <input type="number" step="1" min="0" max="100" class="form-control" name="Alegacao" id="edit_alegacao" required>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label">Volume (m³) *</label>
                                <input type="number" step="0.001" class="form-control" name="Volume" id="edit_volume" required>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="form-label">Guia/Nota</label>
                                <input type="text" class="form-control" name="guia" id="edit_guia">
                            </div>
                        </div>

                        <!-- Área para mostrar o saldo disponível na edição -->
                        <div id="editSaldoInfo" class="saldo-info" style="display: none;">
                            <i class="fas fa-chart-line"></i> <strong>Saldo Disponível:</strong><br>
                            <span id="editSaldoText"></span>
                        </div>

                        <div id="previewAlteracao" class="preview-info" style="display: none;">
                            <strong>📊 Pré-visualização da alteração:</strong><br>
                            <span id="previewText"></span>
                            <small class="text-muted">Os créditos serão recalculados automaticamente.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <?php if (podeVerPrecos()): ?>
                        <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de Movimentos -->
    <div class="modal fade" id="movimentosModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title"><i class="fas fa-history"></i> Movimentos de Crédito da Venda</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="movimentosContent">
                        <div class="text-center p-4">Carregando...</div>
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
        // Mapeamento de nomes de produtos
        const produtoNomes = {
            1: 'Madeira',
            2: 'Serrim',
            3: 'Estilha',
            4: 'Casca'
        };

        // Função para buscar saldo disponível
        function buscarSaldo(produtoID, certID, callback) {
            if (!produtoID || !certID) {
                if (callback) callback(null);
                return;
            }
            
            $.ajax({
                url: window.location.href,
                method: 'POST',
                data: {
                    action: 'get_saldo',
                    produto_id: produtoID,
                    cert_id: certID
                },
                dataType: 'json',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                success: function(response) {
                    if (response.success) {
                        if (callback) callback(response);
                    } else {
                        if (callback) callback(null);
                    }
                },
                error: function() {
                    if (callback) callback(null);
                }
            });
        }

        // Função para atualizar exibição do saldo no modal de criação
        function atualizarSaldoCreate() {
            const produtoID = $('#create_produto').val();
            const certID = $('#create_cert').val();
            const volume = parseFloat($('#create_volume').val()) || 0;
            const alegacao = parseFloat($('#create_alegacao').val()) || 0;
            
            const volumeCert = volume * (alegacao / 100);
            const volumeCont = volume * (1 - alegacao / 100);
            
            if (produtoID && certID) {
                buscarSaldo(produtoID, certID, function(saldo) {
                    if (saldo && saldo.success) {
                        const produtoNome = produtoNomes[produtoID] || 'Produto';
                        const certNome = certID == '2' ? 'FSC' : (certID == '3' ? 'PEFC' : '');
                        
                        let html = `<strong>${produtoNome} - ${certNome}</strong><br>`;
                        html += `📦 Certificado: <strong>${saldo.saldo_cert.toFixed(3)} m³</strong><br>`;
                        html += `📦 Controlado: <strong>${saldo.saldo_cont.toFixed(3)} m³</strong>`;
                        
                        // Verificar se o volume inserido excede o saldo
                        let isInsufficient = false;
                        let warningHtml = '';
                        
                        if (volume > 0) {
                            if (volumeCert > saldo.saldo_cert) {
                                warningHtml += `<br><span class="text-danger">⚠️ Certificado insuficiente! Necessário: ${volumeCert.toFixed(3)} m³</span>`;
                                isInsufficient = true;
                            }
                            if (volumeCont > saldo.saldo_cont) {
                                warningHtml += `<br><span class="text-danger">⚠️ Controlado insuficiente! Necessário: ${volumeCont.toFixed(3)} m³</span>`;
                                isInsufficient = true;
                            }
                        }
                        
                        $('#saldoText').html(html + warningHtml);
                        $('#saldoInfo').show();
                        
                        if (isInsufficient) {
                            $('#saldoInfo').addClass('saldo-insuficiente');
                        } else {
                            $('#saldoInfo').removeClass('saldo-insuficiente');
                        }
                    } else {
                        $('#saldoInfo').hide();
                    }
                });
            } else {
                $('#saldoInfo').hide();
            }
        }

        // Função para atualizar exibição do saldo no modal de edição
        function atualizarSaldoEdit() {
            const produtoID = $('#edit_produto').val();
            const certID = $('#edit_cert').val();
            const volume = parseFloat($('#edit_volume').val()) || 0;
            const alegacao = parseFloat($('#edit_alegacao').val()) || 0;
            
            const volumeCert = volume * (alegacao / 100);
            const volumeCont = volume * (1 - alegacao / 100);
            
            if (produtoID && certID) {
                buscarSaldo(produtoID, certID, function(saldo) {
                    if (saldo && saldo.success) {
                        const produtoNome = produtoNomes[produtoID] || 'Produto';
                        const certNome = certID == '2' ? 'FSC' : (certID == '3' ? 'PEFC' : '');
                        
                        let html = `<strong>${produtoNome} - ${certNome}</strong><br>`;
                        html += `📦 Certificado: <strong>${saldo.saldo_cert.toFixed(3)} m³</strong><br>`;
                        html += `📦 Controlado: <strong>${saldo.saldo_cont.toFixed(3)} m³</strong>`;
                        
                        // Verificar se o volume inserido excede o saldo
                        let isInsufficient = false;
                        let warningHtml = '';
                        
                        if (volume > 0) {
                            if (volumeCert > saldo.saldo_cert) {
                                warningHtml += `<br><span class="text-danger">⚠️ Certificado insuficiente! Necessário: ${volumeCert.toFixed(3)} m³</span>`;
                                isInsufficient = true;
                            }
                            if (volumeCont > saldo.saldo_cont) {
                                warningHtml += `<br><span class="text-danger">⚠️ Controlado insuficiente! Necessário: ${volumeCont.toFixed(3)} m³</span>`;
                                isInsufficient = true;
                            }
                        }
                        
                        $('#editSaldoText').html(html + warningHtml);
                        $('#editSaldoInfo').show();
                        
                        if (isInsufficient) {
                            $('#editSaldoInfo').addClass('saldo-insuficiente');
                        } else {
                            $('#editSaldoInfo').removeClass('saldo-insuficiente');
                        }
                    } else {
                        $('#editSaldoInfo').hide();
                    }
                });
            } else {
                $('#editSaldoInfo').hide();
            }
        }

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

        function atualizarPreviewCreate() {
            const volume = parseFloat($('#create_volume').val()) || 0;
            const alegacao = parseFloat($('#create_alegacao').val()) || 0;
            const volumeCert = volume * (alegacao / 100);
            const volumeCont = volume * (1 - alegacao / 100);

            if (volume > 0) {
                $('#createPreviewText').html(`
                    Volume total: <strong>${volume.toFixed(3)} m³</strong> | Alegação: <strong>${alegacao}%</strong><br>
                    🟢 Certificado: ${volumeCert.toFixed(3)} m³<br>
                    🟡 Controlado: ${volumeCont.toFixed(3)} m³
                `);
                $('#createPreview').show();
            } else {
                $('#createPreview').hide();
            }
            
            // Atualizar saldo sempre que volume ou alegacao mudar
            atualizarSaldoCreate();
        }

        function atualizarPreviewEdit() {
            const volume = parseFloat($('#edit_volume').val()) || 0;
            const alegacao = parseFloat($('#edit_alegacao').val()) || 0;
            const volumeCert = volume * (alegacao / 100);
            const volumeCont = volume * (1 - alegacao / 100);

            if (volume > 0) {
                $('#previewText').html(`
                    Volume total: <strong>${volume.toFixed(3)} m³</strong> | Alegação: <strong>${alegacao}%</strong><br>
                    🟢 Certificado: ${volumeCert.toFixed(3)} m³<br>
                    🟡 Controlado: ${volumeCont.toFixed(3)} m³
                `);
                $('#previewAlteracao').show();
            } else {
                $('#previewAlteracao').hide();
            }
            
            // Atualizar saldo
            atualizarSaldoEdit();
        }

        function carregarMovimentos(vendaID) {
            $('#movimentosContent').html('<div class="text-center p-4">Carregando...</div>');
            $.ajax({
                url: 'get_movimentos_venda.php',
                method: 'GET',
                data: { venda_id: vendaID },
                dataType: 'json',
                success: function(data) {
                    if (data.success && data.movimentos.length > 0) {
                        let html = '<div class="table-responsive"><table class="table table-sm"><thead class="table-light">';
                        html += '<tr><th>Data</th><th>Tipo</th><th>Certificação</th><th>Madeira (CERT + CONT)</th><th>Serrim (CERT + CONT)</th><th>Estilha (CERT + CONT)</th><th>Casca (CERT + CONT)</th><th>Documento</th></tr></thead><tbody>';
                        
                        data.movimentos.forEach(function(mov) {
                            let tipoClass = mov.Tipo == 'CONSUMO' ? 'text-danger' : 'text-success';
                            html += `
                                <tr>
                                    <td>${mov.DataMovimento}</td>
                                    <td class="${tipoClass}"><strong>${mov.Tipo}</strong></td>
                                    <td>${mov.Certificacao || '-'}</td>
                                    <td class="text-end">${parseFloat(mov.MadeiraCert || 0).toFixed(3)} + ${parseFloat(mov.MadeiraCont || 0).toFixed(3)}</td>
                                    <td class="text-end">${parseFloat(mov.SerrimCert || 0).toFixed(3)} + ${parseFloat(mov.SerrimCont || 0).toFixed(3)}</td>
                                    <td class="text-end">${parseFloat(mov.EstilhaCert || 0).toFixed(3)} + ${parseFloat(mov.EstilhaCont || 0).toFixed(3)}</td>
                                    <td class="text-end">${parseFloat(mov.CascaCert || 0).toFixed(3)} + ${parseFloat(mov.CascaCont || 0).toFixed(3)}</td>
                                    <td><small>${mov.DocumentoRef || '-'}</small></td>
                                </tr>
                            `;
                        });
                        
                        html += '</tbody></table></div>';
                        $('#movimentosContent').html(html);
                    } else {
                        $('#movimentosContent').html('<div class="alert alert-info">Nenhum movimento de crédito encontrado para esta venda.</div>');
                    }
                },
                error: function() {
                    $('#movimentosContent').html('<div class="alert alert-danger">Erro ao carregar movimentos.</div>');
                }
            });
        }

        $(document).ready(function() {
            $('#porPagina').change(function() {
                var url = new URL(window.location.href);
                url.searchParams.set('por_pagina', $(this).val());
                url.searchParams.set('pagina', 1);
                window.location.href = url.toString();
            });

            // Eventos para atualizar saldo no modal de criação
            $('#create_produto, #create_cert, #create_volume, #create_alegacao').on('change input', function() {
                atualizarSaldoCreate();
            });

            // Preview da criação
            $('#create_volume, #create_alegacao').on('input', atualizarPreviewCreate);

            // Submissão do formulário de criação
            $('#createForm').submit(function(e) {
                e.preventDefault();

                const volume = parseFloat($('#create_volume').val());
                const alegacao = parseInt($('#create_alegacao').val());
                const certID = $('#create_cert').val();
                const produtoID = $('#create_produto').val();
                const clienteID = $('select[name="ClienteID"]').val();

                if (!certID || !produtoID || !clienteID) {
                    showToast('Erro!', 'Preencha todos os campos obrigatórios.', 'danger');
                    return false;
                }

                if (volume <= 0) {
                    showToast('Erro!', 'Volume deve ser maior que zero', 'danger');
                    return false;
                }

                if (alegacao < 0 || alegacao > 100) {
                    showToast('Erro!', 'Alegação deve estar entre 0 e 100', 'danger');
                    return false;
                }

                const volumeCert = volume * (alegacao / 100);
                const volumeCont = volume * (1 - alegacao / 100);
                const certNome = certID == '2' ? 'FSC' : (certID == '3' ? 'PEFC' : '');

                if (!confirm(`Confirmar venda:\n\nCertificação: ${certNome}\nVolume: ${volume.toFixed(3)} m³\nAlegação: ${alegacao}%\n\nMaterial Certificado: ${volumeCert.toFixed(3)} m³\nMaterial Controlado: ${volumeCont.toFixed(3)} m³\n\nContinuar?`)) {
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
                            $('#createVendaModal').modal('hide');
                            setTimeout(() => location.reload(), 1500);
                        } else {
                            showToast('Erro!', response.message, 'danger');
                        }
                    },
                    error: function(xhr) {
                        $('.loading').hide();
                        showToast('Erro!', 'Erro ao registar venda.', 'danger');
                    }
                });
            });

            // Edição - buscar dados da venda
            $('.btn-edit').click(function() {
                var id = $(this).data('id');
                
                $.ajax({
                    url: window.location.href,
                    method: 'POST',
                    data: { action: 'get_venda', id: id },
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    success: function(data) {
                        if (data.success) {
                            $('#edit_id').val(data.dados.VendaID);
                            $('#edit_data_venda').val(data.dados.DataVenda);
                            $('#edit_cliente').val(data.dados.Cliente);
                            $('#edit_produto').val(data.dados.ProdutoID);
                            $('#edit_cert').val(data.dados.CertID);
                            $('#edit_alegacao').val(data.dados.Alegacao);
                            $('#edit_volume').val(data.dados.Volume);
                            $('#edit_guia').val(data.dados.guia || '');
                            atualizarPreviewEdit();
                            $('#editModal').modal('show');
                        } else {
                            showToast('Erro!', data.message, 'danger');
                        }
                    },
                    error: function() {
                        showToast('Erro!', 'Erro ao carregar dados da venda.', 'danger');
                    }
                });
            });

            // Eventos para atualizar saldo no modal de edição
            $('#edit_produto, #edit_cert, #edit_volume, #edit_alegacao').on('change input', function() {
                atualizarSaldoEdit();
            });

            $('.btn-movimentos').click(function() {
                var vendaID = $(this).data('id');
                carregarMovimentos(vendaID);
                $('#movimentosModal').modal('show');
            });

            $('#edit_volume, #edit_alegacao').on('input', atualizarPreviewEdit);

            $('#editForm').submit(function(e) {
                e.preventDefault();

                const volume = parseFloat($('#edit_volume').val());
                const alegacao = parseInt($('#edit_alegacao').val());
                const dataVenda = $('#edit_data_venda').val();
                const clienteID = $('#edit_cliente').val();

                if (!dataVenda) {
                    showToast('Erro!', 'Data da venda é obrigatória', 'danger');
                    return false;
                }

                if (!clienteID) {
                    showToast('Erro!', 'Cliente é obrigatório', 'danger');
                    return false;
                }

                if (volume <= 0) {
                    showToast('Erro!', 'Volume deve ser maior que zero', 'danger');
                    return false;
                }

                if (alegacao < 0 || alegacao > 100) {
                    showToast('Erro!', 'Alegação deve estar entre 0 e 100', 'danger');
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

            $('.btn-cancel').click(function() {
                var id = $(this).data('id');

                if (confirm('Tem certeza que deseja anular esta venda? Os créditos serão devolvidos.')) {
                    $('.loading').show();

                    $.ajax({
                        url: window.location.href,
                        method: 'POST',
                        data: {
                            action: 'anular',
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
                            showToast('Erro!', 'Erro ao anular venda.', 'danger');
                        }
                    });
                }
            });
        });
    </script>
</body>
</html>