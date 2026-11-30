<?php
/**
 * Script para processar TODAS as caducidades em atraso
 * A data do movimento de EXPIRACAO será a DataValidade do crédito
 */

require_once dirname(__DIR__) . '/config.php';

// Verificar se é execução por linha de comando ou via web
$isCLI = (php_sapi_name() === 'cli');

if (!$isCLI) {
    checkAuth();
    if (!isset($_SESSION['auth']) || $_SESSION['auth'] !== 1) {
        die('Acesso negado. Apenas administradores podem executar este script.');
    }
}

// Ativar exibição de erros
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ============================================
// FUNÇÃO PARA REGISTAR MOVIMENTO DE CADUCIDADE
// ============================================

function registarCaducidade($link, $creditoID, $certificacao, $dataValidade, $valores) {
    $madeiraCert = isset($valores['MadeiraCert']) ? (float)$valores['MadeiraCert'] : 0;
    $serrimCert = isset($valores['SerrimCert']) ? (float)$valores['SerrimCert'] : 0;
    $estilhaCert = isset($valores['EstilhaCert']) ? (float)$valores['EstilhaCert'] : 0;
    $cascaCert = isset($valores['CascaCert']) ? (float)$valores['CascaCert'] : 0;
    $madeiraCont = isset($valores['MadeiraCont']) ? (float)$valores['MadeiraCont'] : 0;
    $serrimCont = isset($valores['SerrimCont']) ? (float)$valores['SerrimCont'] : 0;
    $estilhaCont = isset($valores['EstilhaCont']) ? (float)$valores['EstilhaCont'] : 0;
    $cascaCont = isset($valores['CascaCont']) ? (float)$valores['CascaCont'] : 0;
    
    // Verificar se há valores para registar
    if ($madeiraCert == 0 && $serrimCert == 0 && $estilhaCert == 0 && $cascaCert == 0 &&
        $madeiraCont == 0 && $serrimCont == 0 && $estilhaCont == 0 && $cascaCont == 0) {
        return false;
    }
    
    // Verificar se já existe movimento de EXPIRACAO para este crédito
    $query_check = "
        SELECT MovimentoID 
        FROM tblmovimentos_credito 
        WHERE CreditoID = ? AND Tipo = 'EXPIRACAO'
        LIMIT 1
    ";
    $stmt_check = $link->prepare($query_check);
    $stmt_check->bind_param("i", $creditoID);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows > 0) {
        // Já existe movimento de caducidade, atualizar com a data correta
        $query_update = "
            UPDATE tblmovimentos_credito 
            SET 
                MadeiraCert = ?,
                SerrimCert = ?,
                EstilhaCert = ?,
                CascaCert = ?,
                MadeiraCont = ?,
                SerrimCont = ?,
                EstilhaCont = ?,
                CascaCont = ?,
                DataMovimento = ?
            WHERE CreditoID = ? AND Tipo = 'EXPIRACAO'
        ";
        
        $stmt = $link->prepare($query_update);
        $stmt->bind_param(
            "ddddddddsi",
            $madeiraCert,
            $serrimCert,
            $estilhaCert,
            $cascaCert,
            $madeiraCont,
            $serrimCont,
            $estilhaCont,
            $cascaCont,
            $dataValidade,
            $creditoID
        );
        
        return $stmt->execute();
    } else {
        // Inserir novo movimento de EXPIRACAO com a data de validade
        $query = "
            INSERT INTO tblmovimentos_credito (
                CreditoID,
                Certificacao,
                Tipo,
                MadeiraCert,
                SerrimCert,
                EstilhaCert,
                CascaCert,
                MadeiraCont,
                SerrimCont,
                EstilhaCont,
                CascaCont,
                DataMovimento,
                DocumentoRef
            ) VALUES (?, ?, 'EXPIRACAO', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CADUCIDADE_AUTOMATICA')
        ";
        
        $stmt = $link->prepare($query);
        $stmt->bind_param(
            "iidddddddds",
            $creditoID,
            $certificacao,
            $madeiraCert,
            $serrimCert,
            $estilhaCert,
            $cascaCert,
            $madeiraCont,
            $serrimCont,
            $estilhaCont,
            $cascaCont,
            $dataValidade
        );
        
        return $stmt->execute();
    }
}

// ============================================
// PROCESSAR TODAS AS CADUCIDADES COM DATA CORRETA
// ============================================

function processarTodasCaducidades($link) {
    $hoje = date('Y-m-d');
    
    // Inicializar arrays
    $balanco = [
        'transporte' => [],
        'creditos' => [],
        'vendas' => [],
        'caducidade' => [],
        'existencias' => []
    ];
    
    $totalProcessados = 0;
    $totalCreditos = 0;
    $totalValores = 0;
    $erros = [];
    $log = [];
    
    // Inicializar resumo com valores padrão
    $resumo = [
        'FSC' => ['cert' => 0, 'cont' => 0, 'creditos' => 0],
        'PEFC' => ['cert' => 0, 'cont' => 0, 'creditos' => 0],
        'NAO_CERT' => ['cert' => 0, 'cont' => 0, 'creditos' => 0]
    ];
    
    $log[] = "========================================";
    $log[] = "INICIANDO PROCESSAMENTO DE CADUCIDADES";
    $log[] = "Data de hoje: " . date('d/m/Y', strtotime($hoje));
    $log[] = "Processando créditos com validade < " . date('d/m/Y', strtotime($hoje));
    $log[] = "A data do movimento será a DataValidade do crédito";
    $log[] = "========================================";
    
    // 1. Buscar TODOS os créditos com DataValidade < data_atual
    //    e que ainda tenham valores disponíveis > 0
    $query = "
        SELECT 
            CreditoID,
            CertID,
            DataValidade,
            MadeiraCertDisponivel,
            SerrimCertDisponivel,
            EstilhaCertDisponivel,
            CascaCertDisponivel,
            MadeiraContDisponivel,
            SerrimContDisponivel,
            EstilhaContDisponivel,
            CascaContDisponivel
        FROM tblcreditos
        WHERE DataValidade < ?
        AND (
            MadeiraCertDisponivel > 0 OR 
            SerrimCertDisponivel > 0 OR 
            EstilhaCertDisponivel > 0 OR 
            CascaCertDisponivel > 0 OR
            MadeiraContDisponivel > 0 OR 
            SerrimContDisponivel > 0 OR 
            EstilhaContDisponivel > 0 OR 
            CascaContDisponivel > 0
        )
        ORDER BY CertID, DataValidade ASC
    ";
    
    $stmt = $link->prepare($query);
    $stmt->bind_param("s", $hoje);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $totalRegistos = $result->num_rows;
    $log[] = "Encontrados $totalRegistos créditos com valores disponíveis e validade expirada";
    $log[] = "";
    
    if ($totalRegistos === 0) {
        return [
            'mensagem' => 'Nenhum crédito com validade expirada encontrado.',
            'total' => 0,
            'creditos' => 0,
            'volume' => 0,
            'resumo' => $resumo,
            'erros' => $erros,
            'log' => $log
        ];
    }
    
    // 2. Processar cada crédito
    $count = 0;
    while ($credito = $result->fetch_assoc()) {
        $count++;
        $creditoID = $credito['CreditoID'];
        $certID = $credito['CertID'];
        $dataValidade = $credito['DataValidade'];
        
        // Determinar nome da certificação
        if ($certID == 2) {
            $certNome = 'FSC';
        } elseif ($certID == 3) {
            $certNome = 'PEFC';
        } else {
            $certNome = 'Não Certificada';
        }
        
        // Valores a caducar (os que estão disponíveis)
        $valores = [
            'MadeiraCert' => (float)$credito['MadeiraCertDisponivel'],
            'SerrimCert' => (float)$credito['SerrimCertDisponivel'],
            'EstilhaCert' => (float)$credito['EstilhaCertDisponivel'],
            'CascaCert' => (float)$credito['CascaCertDisponivel'],
            'MadeiraCont' => (float)$credito['MadeiraContDisponivel'],
            'SerrimCont' => (float)$credito['SerrimContDisponivel'],
            'EstilhaCont' => (float)$credito['EstilhaContDisponivel'],
            'CascaCont' => (float)$credito['CascaContDisponivel']
        ];
        
        // Calcular totais para resumo
        $totalCert = $valores['MadeiraCert'] + $valores['SerrimCert'] + $valores['EstilhaCert'] + $valores['CascaCert'];
        $totalCont = $valores['MadeiraCont'] + $valores['SerrimCont'] + $valores['EstilhaCont'] + $valores['CascaCont'];
        
        if ($certID == 2) {
            $resumo['FSC']['cert'] += $totalCert;
            $resumo['FSC']['cont'] += $totalCont;
            $resumo['FSC']['creditos']++;
        } elseif ($certID == 3) {
            $resumo['PEFC']['cert'] += $totalCert;
            $resumo['PEFC']['cont'] += $totalCont;
            $resumo['PEFC']['creditos']++;
        } else {
            $resumo['NAO_CERT']['cert'] += $totalCert;
            $resumo['NAO_CERT']['cont'] += $totalCont;
            $resumo['NAO_CERT']['creditos']++;
        }
        
        // Listar valores para log
        $valoresStr = [];
        foreach ($valores as $key => $val) {
            if ($val > 0) {
                $valoresStr[] = "$key: " . number_format($val, 3, ',', '.');
            }
        }
        
        $log[] = sprintf(
            "[%d/%d] Crédito #%d | %s | Validade: %s | %s",
            $count,
            $totalRegistos,
            $creditoID,
            $certNome,
            date('d/m/Y', strtotime($dataValidade)),
            implode(', ', $valoresStr)
        );
        
        // 3. Registar movimento de caducidade com a data de validade
        $success = registarCaducidade($link, $creditoID, $certID, $dataValidade, $valores);
        
        if (!$success) {
            $erros[] = "Erro ao registar caducidade para crédito #$creditoID: " . $link->error;
            continue;
        }
        
        $totalProcessados++;
        
        // 4. Atualizar os campos disponíveis para ZERO
        $query_update = "
            UPDATE tblcreditos 
            SET 
                MadeiraCertDisponivel = 0,
                SerrimCertDisponivel = 0,
                EstilhaCertDisponivel = 0,
                CascaCertDisponivel = 0,
                MadeiraContDisponivel = 0,
                SerrimContDisponivel = 0,
                EstilhaContDisponivel = 0,
                CascaContDisponivel = 0
            WHERE CreditoID = ?
        ";
        
        $stmt_update = $link->prepare($query_update);
        $stmt_update->bind_param("i", $creditoID);
        
        if (!$stmt_update->execute()) {
            $erros[] = "Erro ao atualizar crédito #$creditoID: " . $link->error;
            continue;
        }
        
        $totalCreditos++;
        $totalValores += ($totalCert + $totalCont);
    }
    
    // Resumo final
    $log[] = "";
    $log[] = "========================================";
    $log[] = "RESUMO DO PROCESSAMENTO";
    $log[] = "========================================";
    $log[] = "Total de créditos processados: $totalCreditos";
    $log[] = "Total de movimentos registados: $totalProcessados";
    $log[] = "Total de volume caducado: " . number_format($totalValores, 3, ',', '.') . " m³";
    $log[] = "";
    $log[] = "Por certificação:";
    $log[] = "  FSC: " . $resumo['FSC']['creditos'] . " créditos | " . 
             number_format($resumo['FSC']['cert'], 3, ',', '.') . " m³ cert | " . 
             number_format($resumo['FSC']['cont'], 3, ',', '.') . " m³ cont";
    $log[] = "  PEFC: " . $resumo['PEFC']['creditos'] . " créditos | " . 
             number_format($resumo['PEFC']['cert'], 3, ',', '.') . " m³ cert | " . 
             number_format($resumo['PEFC']['cont'], 3, ',', '.') . " m³ cont";
    $log[] = "  Não Certificada: " . $resumo['NAO_CERT']['creditos'] . " créditos | " . 
             number_format($resumo['NAO_CERT']['cert'], 3, ',', '.') . " m³ cert | " . 
             number_format($resumo['NAO_CERT']['cont'], 3, ',', '.') . " m³ cont";
    
    if (!empty($erros)) {
        $log[] = "";
        $log[] = "ERROS ENCONTRADOS: " . count($erros);
        foreach ($erros as $erro) {
            $log[] = "  ❌ $erro";
        }
    }
    
    $log[] = "========================================";
    $log[] = "PROCESSAMENTO CONCLUÍDO EM " . date('d/m/Y H:i:s');
    
    return [
        'mensagem' => "Processados $totalProcessados movimentos de caducidade para $totalCreditos créditos. " .
                      "Total de volume: " . number_format($totalValores, 3, ',', '.') . " m³",
        'total' => $totalProcessados,
        'creditos' => $totalCreditos,
        'volume' => $totalValores,
        'resumo' => $resumo,
        'erros' => $erros,
        'log' => $log
    ];
}

// ============================================
// EXECUTAR
// ============================================

$resultado = processarTodasCaducidades($link);

// ============================================
// OUTPUT
// ============================================

if ($isCLI) {
    foreach ($resultado['log'] as $linha) {
        echo $linha . "\n";
    }
} else {
    ?>
    <!DOCTYPE html>
    <html lang="pt">
    <head>
        <title>Processar Caducidades</title>
        <?php include 'header.php'; ?>
        <style>
            body { background-color: #f0f2f5; }
            .container { max-width: 900px; margin-top: 30px; }
            .card { border-radius: 15px; box-shadow: 0 2px 10px rgba(0,0,0,0.08); }
            .card-header { 
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                border-radius: 15px 15px 0 0 !important;
            }
            .log-container {
                max-height: 500px;
                overflow-y: auto;
                background: #1e1e1e;
                color: #d4d4d4;
                padding: 15px;
                border-radius: 8px;
                font-family: 'Courier New', monospace;
                font-size: 0.8rem;
                line-height: 1.6;
            }
            .log-container .log-line { padding: 2px 0; border-bottom: 1px solid #2d2d2d; }
            .log-container .log-line:last-child { border-bottom: none; }
            .log-container .highlight { color: #4ec9b0; }
            .log-container .error { color: #f48771; }
            .log-container .success { color: #6a9955; }
            .resumo-card {
                background: #f8f9fa;
                border-radius: 10px;
                padding: 15px;
                margin: 5px 0;
            }
            .resumo-card .numero { font-size: 1.5rem; font-weight: bold; }
            .resumo-card .label { font-size: 0.85rem; color: #6c757d; }
            .resumo-fsc { border-left: 4px solid #2d6a4f; }
            .resumo-pefc { border-left: 4px solid #1b4332; }
            .resumo-nao-cert { border-left: 4px solid #6c757d; }
        </style>
    </head>
    <body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-clock"></i> Processar Caducidades (com data correta)</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-<?= empty($resultado['erros']) ? 'success' : 'warning' ?>">
                    <i class="fas fa-<?= empty($resultado['erros']) ? 'check-circle' : 'exclamation-triangle' ?>"></i>
                    <?= $resultado['mensagem'] ?>
                </div>
                
                <!-- Resumo -->
                <div class="row mt-3">
                    <div class="col-md-3">
                        <div class="resumo-card">
                            <div class="numero"><?= $resultado['creditos'] ?? 0 ?></div>
                            <div class="label">Créditos Processados</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="resumo-card">
                            <div class="numero"><?= $resultado['total'] ?? 0 ?></div>
                            <div class="label">Movimentos Registados</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="resumo-card">
                            <div class="numero"><?= number_format($resultado['volume'] ?? 0, 3, ',', '.') ?></div>
                            <div class="label">Volume Caducado (m³)</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="resumo-card">
                            <div class="numero"><?= count($resultado['erros'] ?? []) ?></div>
                            <div class="label">Erros</div>
                        </div>
                    </div>
                </div>
                
                <!-- Resumo por certificação -->
                <?php if (isset($resultado['resumo']) && !empty($resultado['resumo'])): ?>
                <div class="row mt-3">
                    <div class="col-md-4">
                        <div class="resumo-card resumo-fsc">
                            <strong>FSC</strong>
                            <div><?= $resultado['resumo']['FSC']['creditos'] ?? 0 ?> créditos</div>
                            <div class="text-success">Cert: <?= number_format($resultado['resumo']['FSC']['cert'] ?? 0, 3, ',', '.') ?> m³</div>
                            <div class="text-warning">Cont: <?= number_format($resultado['resumo']['FSC']['cont'] ?? 0, 3, ',', '.') ?> m³</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="resumo-card resumo-pefc">
                            <strong>PEFC</strong>
                            <div><?= $resultado['resumo']['PEFC']['creditos'] ?? 0 ?> créditos</div>
                            <div class="text-success">Cert: <?= number_format($resultado['resumo']['PEFC']['cert'] ?? 0, 3, ',', '.') ?> m³</div>
                            <div class="text-warning">Cont: <?= number_format($resultado['resumo']['PEFC']['cont'] ?? 0, 3, ',', '.') ?> m³</div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="resumo-card resumo-nao-cert">
                            <strong>Não Certificada</strong>
                            <div><?= $resultado['resumo']['NAO_CERT']['creditos'] ?? 0 ?> créditos</div>
                            <div class="text-success">Cert: <?= number_format($resultado['resumo']['NAO_CERT']['cert'] ?? 0, 3, ',', '.') ?> m³</div>
                            <div class="text-warning">Cont: <?= number_format($resultado['resumo']['NAO_CERT']['cont'] ?? 0, 3, ',', '.') ?> m³</div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Log -->
                <div class="mt-4">
                    <h6><i class="fas fa-list"></i> Log Detalhado:</h6>
                    <div class="log-container">
                        <?php foreach ($resultado['log'] as $linha): 
                            $class = '';
                            if (strpos($linha, 'ERRO') !== false || strpos($linha, '❌') !== false) {
                                $class = 'error';
                            } elseif (strpos($linha, 'INICIANDO') !== false || strpos($linha, 'RESUMO') !== false || strpos($linha, '===') !== false) {
                                $class = 'highlight';
                            } elseif (strpos($linha, 'SUCESSO') !== false) {
                                $class = 'success';
                            }
                        ?>
                            <div class="log-line <?= $class ?>"><?= htmlspecialchars($linha) ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Botões -->
                <div class="mt-4">
                    <a href="balanco_cert.php" class="btn btn-primary">
                        <i class="fas fa-arrow-left"></i> Voltar ao Balanço
                    </a>
                    <a href="cron_caducidade.php" class="btn btn-outline-secondary">
                        <i class="fas fa-redo"></i> Executar Novamente
                    </a>
                </div>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
}
?>