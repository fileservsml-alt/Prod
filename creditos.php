<?php
/**
 * Script para criar movimentos de ENTRADA para créditos que não têm
 * 
 * Este script verifica todos os créditos em tblcreditos e cria
 * movimentos de ENTRADA na tblmovimentos_credito para os que não têm
 * 
 * Uso: php criar_movimentos_entrada.php
 * Ou via web: http://seudominio/criar_movimentos_entrada.php
 */

require_once 'config.php';

// Verificar autenticação
$isCLI = (php_sapi_name() === 'cli');

if (!$isCLI) {
    checkAuth();
    if (!isset($_SESSION['auth']) || $_SESSION['auth'] !== 1) {
        die('Acesso negado. Apenas administradores podem executar este script.');
    }
}

// ============================================
// FUNÇÃO PARA CRIAR MOVIMENTO DE ENTRADA
// ============================================

function criarMovimentoEntrada($link, $creditoID, $certID, $dataCriacao, $valores) {
    $madeiraCert = isset($valores['MadeiraCertTotal']) ? (float)$valores['MadeiraCertTotal'] : 0;
    $serrimCert = isset($valores['SerrimCertTotal']) ? (float)$valores['SerrimCertTotal'] : 0;
    $estilhaCert = isset($valores['EstilhaCertTotal']) ? (float)$valores['EstilhaCertTotal'] : 0;
    $cascaCert = isset($valores['CascaCertTotal']) ? (float)$valores['CascaCertTotal'] : 0;
    $madeiraCont = isset($valores['MadeiraContTotal']) ? (float)$valores['MadeiraContTotal'] : 0;
    $serrimCont = isset($valores['SerrimContTotal']) ? (float)$valores['SerrimContTotal'] : 0;
    $estilhaCont = isset($valores['EstilhaContTotal']) ? (float)$valores['EstilhaContTotal'] : 0;
    $cascaCont = isset($valores['CascaContTotal']) ? (float)$valores['CascaContTotal'] : 0;
    
    // Verificar se há valores para registar
    if ($madeiraCert == 0 && $serrimCert == 0 && $estilhaCert == 0 && $cascaCert == 0 &&
        $madeiraCont == 0 && $serrimCont == 0 && $estilhaCont == 0 && $cascaCont == 0) {
        return false;
    }
    
    // Verificar se já existe movimento de ENTRADA para este crédito
    $query_check = "
        SELECT MovimentoID 
        FROM tblmovimentos_credito 
        WHERE CreditoID = ? AND Tipo = 'ENTRADA'
        LIMIT 1
    ";
    $stmt_check = $link->prepare($query_check);
    $stmt_check->bind_param("i", $creditoID);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    
    if ($result_check->num_rows > 0) {
        // Já existe movimento, atualizar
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
            WHERE CreditoID = ? AND Tipo = 'ENTRADA'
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
            $dataCriacao,
            $creditoID
        );
        
        return $stmt->execute();
    } else {
        // Inserir novo movimento de ENTRADA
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
            ) VALUES (?, ?, 'ENTRADA', ?, ?, ?, ?, ?, ?, ?, ?, ?, 'CRIACAO_AUTOMATICA')
        ";
        
        $stmt = $link->prepare($query);
        $stmt->bind_param(
            "iidddddddds",
            $creditoID,
            $certID,
            $madeiraCert,
            $serrimCert,
            $estilhaCert,
            $cascaCert,
            $madeiraCont,
            $serrimCont,
            $estilhaCont,
            $cascaCont,
            $dataCriacao
        );
        
        return $stmt->execute();
    }
}

// ============================================
// PROCESSAR
// ============================================

function processarEntradas($link) {
    $log = [];
    $erros = [];
    $totalCriados = 0;
    $totalAtualizados = 0;
    $totalIgnorados = 0;
    
    $log[] = "========================================";
    $log[] = "CRIAR MOVIMENTOS DE ENTRADA";
    $log[] = "Data de execução: " . date('d/m/Y H:i:s');
    $log[] = "========================================";
    
    // Buscar créditos que não têm movimento de ENTRADA
    $query = "
        SELECT 
            c.CreditoID,
            c.CertID,
            c.DataCriacao,
            c.DataValidade,
            c.MadeiraCertTotal,
            c.SerrimCertTotal,
            c.EstilhaCertTotal,
            c.CascaCertTotal,
            c.MadeiraContTotal,
            c.SerrimContTotal,
            c.EstilhaContTotal,
            c.CascaContTotal,
            COUNT(m.MovimentoID) as Movimentos
        FROM tblcreditos c
        LEFT JOIN tblmovimentos_credito m ON m.CreditoID = c.CreditoID AND m.Tipo = 'ENTRADA'
        GROUP BY c.CreditoID
        HAVING Movimentos = 0
        ORDER BY c.DataCriacao
    ";
    
    $result = $link->query($query);
    
    if (!$result) {
        $erros[] = "Erro na consulta: " . $link->error;
        return [
            'log' => $log,
            'erros' => $erros,
            'total' => 0
        ];
    }
    
    $totalRegistos = $result->num_rows;
    $log[] = "Encontrados $totalRegistos créditos sem movimento de ENTRADA";
    $log[] = "";
    
    if ($totalRegistos === 0) {
        $log[] = "Todos os créditos já têm movimento de ENTRADA.";
        return [
            'log' => $log,
            'erros' => $erros,
            'total' => 0
        ];
    }
    
    // Processar cada crédito
    $count = 0;
    while ($credito = $result->fetch_assoc()) {
        $count++;
        $creditoID = $credito['CreditoID'];
        $certID = $credito['CertID'];
        $dataCriacao = $credito['DataCriacao'];
        
        // Determinar nome da certificação
        if ($certID == 2) {
            $certNome = 'FSC';
        } elseif ($certID == 3) {
            $certNome = 'PEFC';
        } else {
            $certNome = 'Não Certificada';
        }
        
        // Valores totais
        $valores = [
            'MadeiraCertTotal' => (float)$credito['MadeiraCertTotal'],
            'SerrimCertTotal' => (float)$credito['SerrimCertTotal'],
            'EstilhaCertTotal' => (float)$credito['EstilhaCertTotal'],
            'CascaCertTotal' => (float)$credito['CascaCertTotal'],
            'MadeiraContTotal' => (float)$credito['MadeiraContTotal'],
            'SerrimContTotal' => (float)$credito['SerrimContTotal'],
            'EstilhaContTotal' => (float)$credito['EstilhaContTotal'],
            'CascaContTotal' => (float)$credito['CascaContTotal']
        ];
        
        // Calcular total para log
        $total = $valores['MadeiraCertTotal'] + $valores['SerrimCertTotal'] + 
                 $valores['EstilhaCertTotal'] + $valores['CascaCertTotal'] +
                 $valores['MadeiraContTotal'] + $valores['SerrimContTotal'] + 
                 $valores['EstilhaContTotal'] + $valores['CascaContTotal'];
        
        // Verificar se há valores
        if ($total == 0) {
            $log[] = "[$count/$totalRegistos] Crédito #$creditoID | $certNome | Data: " . 
                     date('d/m/Y', strtotime($dataCriacao)) . " | SEM VALORES - Ignorado";
            $totalIgnorados++;
            continue;
        }
        
        // Criar movimento de ENTRADA
        $success = criarMovimentoEntrada($link, $creditoID, $certID, $dataCriacao, $valores);
        
        if ($success) {
            $totalCriados++;
            $log[] = "[$count/$totalRegistos] Crédito #$creditoID | $certNome | Data: " . 
                     date('d/m/Y', strtotime($dataCriacao)) . " | Total: " . 
                     number_format($total, 3, ',', '.') . " m³ | ✅ CRIADO";
        } else {
            $erros[] = "Erro ao criar movimento para crédito #$creditoID: " . $link->error;
        }
    }
    
    // Resumo
    $log[] = "";
    $log[] = "========================================";
    $log[] = "RESUMO DO PROCESSAMENTO";
    $log[] = "========================================";
    $log[] = "Total de créditos processados: $totalRegistos";
    $log[] = "Movimentos de ENTRADA criados: $totalCriados";
    $log[] = "Créditos ignorados (sem valores): $totalIgnorados";
    $log[] = "Erros: " . count($erros);
    
    if (!empty($erros)) {
        $log[] = "";
        $log[] = "ERROS ENCONTRADOS:";
        foreach ($erros as $erro) {
            $log[] = "  ❌ $erro";
        }
    }
    
    $log[] = "========================================";
    $log[] = "PROCESSAMENTO CONCLUÍDO EM " . date('d/m/Y H:i:s');
    
    return [
        'log' => $log,
        'erros' => $erros,
        'total' => $totalCriados,
        'ignorados' => $totalIgnorados,
        'processados' => $totalRegistos
    ];
}

// ============================================
// EXECUTAR
// ============================================

$resultado = processarEntradas($link);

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
        <title>Criar Movimentos de Entrada</title>
        <?php include 'header.php'; ?>
        <style>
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
        </style>
    </head>
    <body>
    <?php include 'menu.php'; ?>
    
    <div class="container">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-plus-circle"></i> Criar Movimentos de Entrada</h5>
            </div>
            <div class="card-body">
                <div class="alert alert-<?= empty($resultado['erros']) ? 'success' : 'warning' ?>">
                    <i class="fas fa-<?= empty($resultado['erros']) ? 'check-circle' : 'exclamation-triangle' ?>"></i>
                    <?php if ($resultado['total'] > 0): ?>
                        <strong><?= $resultado['total'] ?></strong> movimentos de ENTRADA criados.
                        <br><small class="text-muted"><?= $resultado['ignorados'] ?> créditos ignorados (sem valores).</small>
                    <?php else: ?>
                        Nenhum movimento de ENTRADA foi criado. Todos os créditos já têm movimentos.
                    <?php endif; ?>
                </div>
                
                <!-- Log -->
                <div class="mt-4">
                    <h6><i class="fas fa-list"></i> Log Detalhado:</h6>
                    <div class="log-container">
                        <?php foreach ($resultado['log'] as $linha): 
                            $class = '';
                            if (strpos($linha, 'ERRO') !== false || strpos($linha, '❌') !== false) {
                                $class = 'error';
                            } elseif (strpos($linha, 'CRIADO') !== false || strpos($linha, '✅') !== false) {
                                $class = 'success';
                            } elseif (strpos($linha, 'INICIANDO') !== false || strpos($linha, 'RESUMO') !== false || strpos($linha, '===') !== false) {
                                $class = 'highlight';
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
                </div>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
}
?>