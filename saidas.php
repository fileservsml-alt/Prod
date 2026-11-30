<?php
require_once 'config.php';
checkAuth();

// Ativar exibição de erros para debug
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Buscar dados ANTES de qualquer processamento
$produtos = $link->query("SELECT * FROM tblprodutos");
if (!$produtos) {
    die("Erro na query de produtos: " . $link->error);
}
$todosProdutos = $produtos->fetch_all(MYSQLI_ASSOC);

$certs = $link->query("SELECT * FROM tblcertificacao WHERE CertID > 1"); // Só certificações FSC/PEFC
if (!$certs) {
    die("Erro na query de certificação: " . $link->error);
}
$todasCerts = $certs->fetch_all(MYSQLI_ASSOC);

$client = $link->query("SELECT * FROM tblclientes ORDER BY Nome");
if (!$client) {
    die("Erro na query de clientes: " . $link->error);
}
$todosClientes = $client->fetch_all(MYSQLI_ASSOC);

// Função para consumir créditos (com VendaID)
function consumirCredito($link, $produto, $alegacao, $certID, $volume, $vendaID = null) {
    // Validar parâmetros
    if ($volume <= 0) {
        throw new Exception("Volume deve ser maior que zero");
    }
    
    if ($alegacao < 0 || $alegacao > 100) {
        throw new Exception("Alegação deve estar entre 0 e 100");
    }
    
    // Mapeamento de produtos para os campos da tabela
    $mapaProdutos = [
        1 => 'Madeira',   // ProdutoID = 1
        2 => 'Serrim',    // ProdutoID = 2
        3 => 'Estilha',   // ProdutoID = 3
        4 => 'Casca'      // ProdutoID = 4
    ];
    
    if (!isset($mapaProdutos[$produto])) {
        throw new Exception("Produto inválido: {$produto}");
    }
    
    $nomeProduto = $mapaProdutos[$produto];
    
    // Calcular volumes baseado na alegação
    $percentualCert = $alegacao / 100;
    $percentualCont = 1 - $percentualCert;
    
    $volumeCert = $volume * $percentualCert;  // Volume certificado
    $volumeCont = $volume * $percentualCont;  // Volume controlado
    
    error_log("=== CONSUMO DE CRÉDITOS ===");
    error_log("VendaID: {$vendaID} | CertID: {$certID} | Produto: {$nomeProduto}");
    error_log("Volume total: {$volume} m³ | Alegação: {$alegacao}%");
    error_log("Volume Certificado: " . number_format($volumeCert, 3) . " m³");
    error_log("Volume Controlado: " . number_format($volumeCont, 3) . " m³");
    
    // 1. CONSUMIR CRÉDITOS CERTIFICADOS
    if ($volumeCert > 0) {
        $campoCertDisponivel = "{$nomeProduto}CertDisponivel";
        
        // Buscar créditos CERTIFICADOS disponíveis (FIFO)
        $sql = "SELECT CreditoID, {$campoCertDisponivel} as disponivel
                FROM tblcreditos
                WHERE CertID = ?
                  AND {$campoCertDisponivel} > 0
                  AND DataValidade >= CURDATE()
                ORDER BY DataCriacao ASC";
        
        $stmt = $link->prepare($sql);
        if (!$stmt) {
            throw new Exception("Erro na preparação da query: " . $link->error);
        }
        
        $stmt->bind_param("i", $certID);
        
        if (!$stmt->execute()) {
            throw new Exception("Erro na execução da query: " . $stmt->error);
        }
        
        $res = $stmt->get_result();
        $volumeCertRestante = $volumeCert;
        
        while ($row = $res->fetch_assoc()) {
            if ($volumeCertRestante <= 0) break;
            
            $disponivel = floatval($row['disponivel']);
            
            if ($disponivel > 0) {
                $usar = min($volumeCertRestante, $disponivel);
                
                // Atualizar crédito certificado
                $updateSql = "UPDATE tblcreditos 
                              SET {$campoCertDisponivel} = {$campoCertDisponivel} - ? 
                              WHERE CreditoID = ?";
                
                $updateStmt = $link->prepare($updateSql);
                $updateStmt->bind_param("di", $usar, $row['CreditoID']);
                
                if (!$updateStmt->execute()) {
                    throw new Exception("Erro ao atualizar crédito certificado: " . $updateStmt->error);
                }
                
                // Registrar movimento - MATERIAL CERTIFICADO com VendaID
                $movSql = "INSERT INTO tblmovimentos_credito 
                           (CreditoID, Tipo, Certificacao, VendaID,
                            MadeiraCert, SerrimCert, EstilhaCert, CascaCert,
                            MadeiraCont, SerrimCont, EstilhaCont, CascaCont,
                            DocumentoRef, DataMovimento)
                           VALUES (?, 'CONSUMO', ?, ?, ?, ?, ?, ?, 0, 0, 0, 0, ?, NOW())";
                
                $movStmt = $link->prepare($movSql);
                
                $ref = "VENDA - Material CERTIFICADO - Produto: {$nomeProduto}, Volume: {$usar} m³, Alegação: {$alegacao}%";
                
                $madeiraCert = ($nomeProduto == 'Madeira') ? $usar : 0;
                $serrimCert = ($nomeProduto == 'Serrim') ? $usar : 0;
                $estilhaCert = ($nomeProduto == 'Estilha') ? $usar : 0;
                $cascaCert = ($nomeProduto == 'Casca') ? $usar : 0;
                
                $movStmt->bind_param("iiidddds",
                    $row['CreditoID'],
                    $certID,
                    $vendaID,
                    $madeiraCert,
                    $serrimCert,
                    $estilhaCert,
                    $cascaCert,
                    $ref
                );
                
                if (!$movStmt->execute()) {
                    throw new Exception("Erro ao registrar movimento certificado: " . $movStmt->error);
                }
                
                $volumeCertRestante -= $usar;
                error_log("Consumido {$usar} m³ CERTIFICADO do crédito {$row['CreditoID']}");
            }
        }
        
        if ($volumeCertRestante > 0) {
            $consumido = $volumeCert - $volumeCertRestante;
            throw new Exception("Crédito CERTIFICADO insuficiente. Disponível: {$consumido} m³ de {$volumeCert} m³ solicitados.");
        }
    }
    
    // 2. CONSUMIR CRÉDITOS CONTROLADOS
    if ($volumeCont > 0) {
        $campoContDisponivel = "{$nomeProduto}ContDisponivel";
        
        // Buscar créditos CONTROLADOS disponíveis (FIFO) - MESMA certificação
        $sql = "SELECT CreditoID, {$campoContDisponivel} as disponivel
                FROM tblcreditos
                WHERE CertID = ?
                  AND {$campoContDisponivel} > 0
                  AND DataValidade >= CURDATE()
                ORDER BY DataCriacao ASC";
        
        $stmt = $link->prepare($sql);
        $stmt->bind_param("i", $certID);
        $stmt->execute();
        $res = $stmt->get_result();
        
        $volumeContRestante = $volumeCont;
        
        while ($row = $res->fetch_assoc()) {
            if ($volumeContRestante <= 0) break;
            
            $disponivel = floatval($row['disponivel']);
            
            if ($disponivel > 0) {
                $usar = min($volumeContRestante, $disponivel);
                
                // Atualizar crédito controlado
                $updateSql = "UPDATE tblcreditos 
                              SET {$campoContDisponivel} = {$campoContDisponivel} - ? 
                              WHERE CreditoID = ?";
                
                $updateStmt = $link->prepare($updateSql);
                $updateStmt->bind_param("di", $usar, $row['CreditoID']);
                
                if (!$updateStmt->execute()) {
                    throw new Exception("Erro ao atualizar crédito controlado: " . $updateStmt->error);
                }
                
                // Registrar movimento - MATERIAL CONTROLADO com VendaID
                $movSql = "INSERT INTO tblmovimentos_credito 
                           (CreditoID, Tipo, Certificacao, VendaID,
                            MadeiraCert, SerrimCert, EstilhaCert, CascaCert,
                            MadeiraCont, SerrimCont, EstilhaCont, CascaCont,
                            DocumentoRef, DataMovimento)
                           VALUES (?, 'CONSUMO', ?, ?, 0, 0, 0, 0, ?, ?, ?, ?, ?, NOW())";
                
                $movStmt = $link->prepare($movSql);
                
                $ref = "VENDA - Material CONTROLADO - Produto: {$nomeProduto}, Volume: {$usar} m³, Alegação: {$alegacao}%";
                
                $madeiraCont = ($nomeProduto == 'Madeira') ? $usar : 0;
                $serrimCont = ($nomeProduto == 'Serrim') ? $usar : 0;
                $estilhaCont = ($nomeProduto == 'Estilha') ? $usar : 0;
                $cascaCont = ($nomeProduto == 'Casca') ? $usar : 0;
                
                $movStmt->bind_param("iiidddds",
                    $row['CreditoID'],
                    $certID,
                    $vendaID,
                    $madeiraCont,
                    $serrimCont,
                    $estilhaCont,
                    $cascaCont,
                    $ref
                );
                
                if (!$movStmt->execute()) {
                    throw new Exception("Erro ao registrar movimento controlado: " . $movStmt->error);
                }
                
                $volumeContRestante -= $usar;
                error_log("Consumido {$usar} m³ CONTROLADO do crédito {$row['CreditoID']}");
            }
        }
        
        if ($volumeContRestante > 0) {
            $consumido = $volumeCont - $volumeContRestante;
            throw new Exception("Crédito CONTROLADO insuficiente. Disponível: {$consumido} m³ de {$volumeCont} m³ solicitados.");
        }
    }
    
    error_log("=== CONSUMO REALIZADO COM SUCESSO ===");
    return true;
}

$msg = '';
$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validação dos campos
    $camposObrigatorios = ['ProdutoID', 'CertID', 'Volume', 'DataVenda', 'ClienteID'];
    $missing = [];
    
    foreach ($camposObrigatorios as $campo) {
        if (empty($_POST[$campo])) {
            $missing[] = $campo;
        }
    }
    
    if (!empty($missing)) {
        $erro = "Campos obrigatórios faltando: " . implode(', ', $missing);
    } else {
        $volume = floatval($_POST['Volume']);
        $alegacao = isset($_POST['Alegacao']) ? intval($_POST['Alegacao']) : 0;
        $produtoID = intval($_POST['ProdutoID']);
        $certID = intval($_POST['CertID']);
        $clienteID = intval($_POST['ClienteID']);
        
        if ($volume <= 0) {
            $erro = "Volume deve ser maior que zero";
        } elseif ($alegacao < 0 || $alegacao > 100) {
            $erro = "Alegação deve estar entre 0 e 100";
        } elseif (!strtotime($_POST['DataVenda'])) {
            $erro = "Data de venda inválida";
        } else {
            $link->begin_transaction();
            
            try {
                // Calcular volumes
                $volumeCert = $volume * ($alegacao / 100);
                $volumeCont = $volume * (1 - $alegacao / 100);
                
                // PRIMEIRO: Registrar a venda para obter o ID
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
                    $_POST['DataVenda'],
                    $_POST['guia'],
                    $clienteID
                );
                
                if (!$stmt->execute()) {
                    throw new Exception("Erro ao registrar venda: " . $stmt->error);
                }
                
                $vendaId = $stmt->insert_id;
                
                // SEGUNDO: Consumir créditos com o VendaID
                consumirCredito($link, $produtoID, $alegacao, $certID, $volume, $vendaId);
                
                $link->commit();
                
                // Buscar nome da certificação
                $certNome = "";
                foreach($todasCerts as $c) {
                    if($c['CertID'] == $certID) {
                        $certNome = $c['Tipo'];
                        break;
                    }
                }
                
                // Buscar nome do cliente
                $clienteNome = "";
                foreach($todosClientes as $cli) {
                    if($cli['ClienteID'] == $clienteID) {
                        $clienteNome = $cli['Nome'];
                        break;
                    }
                }
                
                $msg = "✅ Venda registada com sucesso! ID: {$vendaId}<br><br>";
                $msg .= "<strong>Detalhes da venda:</strong><br>";
                $msg .= "Cliente: {$clienteNome}<br>";
                $msg .= "Certificação: {$certNome}<br>";
                $msg .= "Volume total: " . number_format($volume, 3, ',', '.') . " m³<br>";
                $msg .= "Alegação: {$alegacao}%<br>";
                $msg .= "Volume Certificado ({$certNome}): " . number_format($volumeCert, 3, ',', '.') . " m³<br>";
                $msg .= "Volume Controlado ({$certNome}): " . number_format($volumeCont, 3, ',', '.') . " m³";
                
                // Limpar POST
                $_POST = [];
                
            } catch (Exception $e) {
                $link->rollback();
                $erro = "❌ Erro ao processar venda: " . $e->getMessage();
                error_log("Erro na venda: " . $e->getMessage());
            }
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Saídas - Registro de Vendas</title>
    <?php include 'header.php'; ?>
    <style>
        .container { max-width: 1200px; }
        .form-label { font-weight: 500; }
        .alert { margin-top: 20px; }
        .info-volume {
            background: var(--superficie-2);
            padding: 10px;
            border-radius: 5px;
            font-size: 12px;
        }
        .info-box {
            background: #d1ecf1;
            border-left: 4px solid #17a2b8;
            padding: 10px;
            margin-top: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
    </style>
</head>
<body>
<?php include 'menu.php'; ?>

<div class="container">
    <div class="card shadow">
        <div class="card-header text-white">
            <h4 class="mb-0"><i class="fas fa-shopping-cart"></i> Registrar Venda/Saída</h4>
        </div>
        <div class="card-body">
            <?php if($msg): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= $msg ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <?php if($erro): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($erro) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
            
            <form method="POST" class="row g-3" id="vendaForm">
                <div class="col-md-3">
                    <label class="form-label">Data Venda *</label>
                    <input type="date" name="DataVenda" class="form-control" 
                           value="<?= htmlspecialchars($_POST['DataVenda'] ?? date('Y-m-d')) ?>" required>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Certificação *</label>
                    <select name="CertID" class="form-select" required id="certSelect">
                        <option value="">Selecione...</option>
                        <?php foreach($todasCerts as $c): ?>
                            <option value="<?= $c['CertID'] ?>" 
                                <?= (isset($_POST['CertID']) && $_POST['CertID'] == $c['CertID']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['Tipo']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Produto *</label>
                    <select name="ProdutoID" class="form-select" required id="produtoSelect">
                        <option value="">Selecione...</option>
                        <?php foreach($todosProdutos as $p): ?>
                            <option value="<?= $p['ProdutoID'] ?>"
                                <?= (isset($_POST['ProdutoID']) && $_POST['ProdutoID'] == $p['ProdutoID']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['Nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-2">
                    <label class="form-label">% Alegação *</label>
                    <input type="number" step="1" min="0" max="100" name="Alegacao" 
                           class="form-control" placeholder="%" id="alegacaoInput" required
                           value="<?= htmlspecialchars($_POST['Alegacao'] ?? 0) ?>">
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Volume (m³) *</label>
                    <input type="number" step="0.001" name="Volume" class="form-control" 
                           placeholder="0.000" required id="volumeInput"
                           value="<?= htmlspecialchars($_POST['Volume'] ?? '') ?>">
                </div>
                
                <div class="col-md-12" id="previewVolume" style="display: none;">
                    <div class="info-volume">
                        <small>
                            <strong>📊 Pré-visualização:</strong><br>
                            <span id="previewText">Calculando...</span>
                        </small>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Guia/Nota</label>
                    <input type="text" name="guia" class="form-control" 
                           placeholder="Nº Guia" value="<?= htmlspecialchars($_POST['guia'] ?? '') ?>">
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Cliente *</label>
                    <select name="ClienteID" class="form-select" required>
                        <option value="">Selecione...</option>
                        <?php foreach($todosClientes as $cli): ?>
                            <option value="<?= $cli['ClienteID'] ?>"
                                <?= (isset($_POST['ClienteID']) && $_POST['ClienteID'] == $cli['ClienteID']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($cli['Nome']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-12">
                    <hr>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Registrar Venda
                    </button>
                    <button type="reset" class="btn btn-secondary">
                        <i class="fas fa-eraser"></i> Limpar
                    </button>
                    <a href="gestao_vendas.php" class="btn btn-info">
                        <i class="fas fa-list"></i> Ver Vendas
                    </a>
                </div>
            </form>
        </div>
    </div>
    
    <div class="info-box mt-3">
        <h6><i class="fas fa-info-circle"></i> Como funciona o consumo de créditos?</h6>
        <p class="mb-0 small">
            <strong>Exemplo:</strong> Venda FSC, 100m³, alegação 75%<br>
            → <strong>75 m³</strong> consumidos como MATERIAL CERTIFICADO FSC<br>
            → <strong>25 m³</strong> consumidos como MATERIAL CONTROLADO FSC<br>
            Ambos da MESMA certificação!<br>
            <small>Cada venda fica registada com um ID único para rastreabilidade nos movimentos de crédito.</small>
        </p>
    </div>
</div>

<script>
function atualizarPreview() {
    const certID = document.getElementById('certSelect')?.value;
    const volume = parseFloat(document.getElementById('volumeInput')?.value) || 0;
    const alegacao = parseFloat(document.getElementById('alegacaoInput')?.value) || 0;
    
    const previewDiv = document.getElementById('previewVolume');
    const previewText = document.getElementById('previewText');
    
    if (volume > 0 && certID) {
        const volumeCert = volume * (alegacao / 100);
        const volumeCont = volume * (1 - alegacao / 100);
        const certNome = certID == '2' ? 'FSC' : (certID == '3' ? 'PEFC' : '');
        
        previewText.innerHTML = `
            Volume total: <strong>${volume.toFixed(3)} m³</strong> | Alegação: <strong>${alegacao}%</strong><br>
            🟢 Certificado ${certNome}: ${volumeCert.toFixed(3)} m³ (${alegacao}%)<br>
            🟡 Controlado ${certNome}: ${volumeCont.toFixed(3)} m³ (${100-alegacao}%)
        `;
        previewDiv.style.display = 'block';
    } else {
        previewDiv.style.display = 'none';
    }
}

document.getElementById('certSelect')?.addEventListener('change', atualizarPreview);
document.getElementById('volumeInput')?.addEventListener('input', atualizarPreview);
document.getElementById('alegacaoInput')?.addEventListener('input', atualizarPreview);

document.getElementById('vendaForm')?.addEventListener('submit', function(e) {
    const certID = document.getElementById('certSelect')?.value;
    const alegacao = parseFloat(document.getElementById('alegacaoInput')?.value) || 0;
    const volume = parseFloat(document.getElementById('volumeInput')?.value) || 0;
    const produto = document.getElementById('produtoSelect')?.value;
    const cliente = document.querySelector('select[name="ClienteID"]')?.value;
    
    if (!certID || !produto || volume <= 0 || !cliente) {
        e.preventDefault();
        alert('Por favor, preencha todos os campos obrigatórios.');
        return false;
    }
    
    if (alegacao < 0 || alegacao > 100) {
        e.preventDefault();
        alert('Alegação deve estar entre 0 e 100%.');
        return false;
    }
    
    const volumeCert = volume * (alegacao / 100);
    const volumeCont = volume * (1 - alegacao / 100);
    const certNome = certID == '2' ? 'FSC' : 'PEFC';
    
    const clienteNome = document.querySelector('select[name="ClienteID"] option:checked')?.text || '';
    
    return confirm(`Confirmar venda:\n\nCliente: ${clienteNome}\nCertificação: ${certNome}\nVolume: ${volume.toFixed(3)} m³\nAlegação: ${alegacao}%\n\nMaterial Certificado: ${volumeCert.toFixed(3)} m³\nMaterial Controlado: ${volumeCont.toFixed(3)} m³\n\nContinuar?`);
});

atualizarPreview();
</script>

</body>
</html>